<?php
/**
 * Send an email through Sendmail from a POST HTTP request.
 */

$config = include('./src/config.php');
require_once("./src/utils.php");

// Credentials come from .env: say so plainly instead of failing at SMTP time.
$missing = env_missing(['SMTP_HOST', 'SMTP_USER', 'SMTP_PASS', 'ORIGINS', 'MAIL_TO']);
if ($missing) {
    http_response_code(500);
    exit('<p>Server configuration is incomplete: ' . implode(', ', $missing)
         . ' missing from .env. Please report it.</p>');
}

require 'libs/PHPMailer/src/Exception.php';
require 'libs/PHPMailer/src/PHPMailer.php';
require 'libs/PHPMailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// The address param is a honeypot : should be empty if human user. Only bots will fill it like idiots.
// The return_to address should be set so the user doesn't end on our messaging page.

if (!authorize($config) || empty($_POST) || !empty($_POST['address'])) {
    http_response_code(403);
    die();
}

// `return_to` (the redirect target) is optional. When it is omitted, fall
// back to the page the form was submitted from (HTTP_REFERER).
// An optional override can be set via the REDIRECT_URL key in .env (loaded into $config['redirect_url']).
// If REDIRECT_URL is set, it takes precedence over the form value (which comes from JavaScript = current page).
if (!empty($config['redirect_url'])) {
    $_POST['return_to'] = $config['redirect_url'];
} elseif (empty($_POST['return_to']) && !empty($_SERVER['HTTP_REFERER'])) {
    $_POST['return_to'] = strtok($_SERVER['HTTP_REFERER'], '#');
}
?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>Sending an email</title>
<meta name="robots" content="noindex,nofollow">
</head>
<body>
<div style="display: flex; flex-basis: row; width: 500px; margin: 0 auto; align-items: center; height: 100vh; justify-content: center; font-size: 1.5em;">
<div>
<?php
$errors = [];
//print_r($_POST);
//print_r($_SERVER);

// Unpack query strings from request
if (empty($_POST['name']))    $errors[] = 'Name is empty';
if (empty($_POST['subject'])) $errors[] = 'Subject is empty';
if (empty($_POST['message'])) $errors[] = 'Message is empty';
if (empty($_POST['email']))   $errors[] = 'Email is empty';
else
{
    $email_domain = explode("@", $_POST['email'])[1];
    // Check that :
    // 1. the DNS resolves the domain of the email address (aka domain exists),
    // 2. the DNS entry has MX records (aka a mailserver is configured there).
    // 3. the email address exists -> impossible, we will know when sending the email, if it bounces.
    if (!filter_var($_POST['email'], FILTER_VALIDATE_EMAIL) || !checkdnsrr($email_domain) || !getmxrr($email_domain, $hosts))
        $errors[] = 'Email is invalid';
}

// The following are queried from server (PHP) at ./user-agent.php, then added to the hidden HTML forms by our Javascript,
// then passed-on to here through POST params.
// Using the same methods as in user-agent.php, we check consistency of fields, meaning that
// we got the request from an user-agent supporting JS, which discards lots of bots.
if (empty($_POST['ip']) || $_POST['ip'] != get_ip($config))
    $errors[] = 'Public IP is invalid';

if (empty($_POST['os']) || $_POST['os'] != getOS())
    $errors[] = 'OS is invalid';

if (empty($_POST['browser']) || $_POST['browser'] != getBrowser())
    $errors[] = 'Browser is invalid';

if (empty($_POST['lang']) || $_POST['lang'] != get_lang())
    $errors[] = 'Lang is invalid';

if (empty($_POST['return_to']) ||
    strtok($_POST['return_to'], '#')[0] != strtok($_SERVER['HTTP_REFERER'], '#')[0]) {
    // Allow the redirect if it matches the configured REDIRECT_URL from .env
    if (!empty($config['redirect_url']) &&
        strtok($_POST['return_to'], '#')[0] === strtok($config['redirect_url'], '#')[0]) {
        // OK — admin-configured redirect target
    } else {
        // Remove anchors from return_to before comparing to HTTP_REFERER
        $errors[] = 'Origin is invalid';
    }
}

/* Not supported by some browsers - needs investigation
if (empty($_POST['localip']))
    $errors[] = 'Local IP is invalid';
*/

if (empty($_POST['template']))
    $errors[] = 'Email template is not set';

if (!isset($config['templates'][$_POST['template']]))
    $errors[] = 'Email template is not configured';

if(!file_exists('./templates/' . $_POST['template'] . '.php'))
    $errors[] = 'Email template does not exist';

// Without this, PHPMailer reports success while the message goes nowhere.
elseif (empty(array_filter($config['templates'][$_POST['template']]['receipients'] ?? [])))
    $errors[] = 'Email template has no recipient';

if (!empty($errors))
{
    $allErrors = join('<br/>', $errors);
    $errorMessage = "<p style='color: red;'>{$allErrors}</p>";
    echo $errorMessage;
}
else
{
    try
    {
        $mail = new PHPMailer(true);
        $template = $config['templates'][$_POST['template']];

        $mail->setLanguage($template['lang']);

        // Server settings
        $mail->SMTPDebug = $config['debug'];                    // Enable verbose debug output : set to 1 or 2
        $mail->isSMTP();                                        // Send using SMTP
        $mail->Host       = $config['mailer']['host'];          // Set the SMTP server to send through
        $mail->SMTPAuth   = true;                               // Enable SMTP authentication
        $mail->Username   = $config['mailer']['username'];      // SMTP username
        $mail->Password   = $config['mailer']['password'];      // SMTP password
        $mail->SMTPSecure = 'tls';                              // Enable implicit TLS encryption
        $mail->Port       = $config['mailer']['port'];          // TCP port to connect to; use 587 if you have set `SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS`
        $mail->CharSet    = "UTF-8";
        $mail->SMTPAutoTLS = true;

        // Recipients
        $mail->setFrom($mail->Username, $template['from_name'] ?? 'NO-REPLY [S:IT]');  // "From" address needs to be on the DKIM sending domain for authentication.
        $mail->addReplyTo($_POST['email'], $_POST['name']);     // Reply to the actual sender's address.
        $mail->addCC($_POST['email'], $_POST['name']);          // Send a copy of the email to the sender, for achival purposes.

        // Add the actual receipient(s) of the email
        foreach ($template['receipients'] as $name => $addr)
            $mail->addAddress($addr, $name);

        // $mail->addBCC('bcc@example.com');

        $mail->Sender        = $mail->Username;                 // Address that will collect bounces
        $mail->DKIM_domain   = $mail->Host;
        $mail->DKIM_identity = $mail->Username;

        // Attachments
        //$mail->addAttachment('/var/tmp/file.tar.gz');         // Add attachments
        //$mail->addAttachment('/tmp/image.jpg', 'new.jpg');    // Optional name

        // Content
        $subject_template = $template['subject_prepend'] ?? '[CONTACT - {name}] {subject}';
        $mail->Subject = str_replace(
            ['{name}', '{email}', '{subject}', '{interest}'],
            [$_POST['name'], $_POST['email'], $_POST['subject'], $_POST['interest']],
            $subject_template
        );

        // Fetch the proper template function. We checked for its validity above.
        require_once('./templates/' . $_POST['template'] . '.php');
        $mail->Body = email_body($mail, $config);

        // Finalize
        $mail->send();
        echo $template['confirmation'];

        // Redirect after success. PHP header() cannot be used here because
        // output has already been sent, so we use a client-side redirect.
        // `return_to` is optional; it defaults to the referring page or REDIRECT_URL (see above).
        $return_to_html = htmlspecialchars($_POST['return_to'], ENT_QUOTES, 'UTF-8');
        $return_to_js   = json_encode($_POST['return_to']);

        echo "<p>You will be redirected in 10 seconds…</p>";

        // Primary redirect: meta refresh also works when JavaScript is disabled.
        echo "<meta http-equiv=\"refresh\" content=\"10;url=$return_to_html\">";

        // Fallback link. Hidden by default and only revealed if the automatic
        // redirect did not work (e.g. it was blocked or the target is invalid).
        echo "<div id=\"redirect-failed\" style=\"display:none;margin-top:1.5em;padding:1em;border:1px solid #ccc;background:#f9f9f9;\">";
        echo "<p><strong>Redirect failed!</strong></p>";
        echo "<p>Please use the following link to return:</p>";
        echo "<p><a href=\"$return_to_html\">$return_to_html</a></p>";
        echo "</div>";

        // JavaScript redirect after 10 s, then reveal the fallback link if
        // the browser is still on this page.
        echo "<script>";
        echo "setTimeout(function(){ window.location.href = $return_to_js; }, 10000);";
        echo "setTimeout(function(){ var el = document.getElementById('redirect-failed'); if (el) { el.style.display = 'block'; } }, 11000);";
        echo "</script>";
    }
    catch (Exception $e)
    {
        echo "<p>Message could not be sent. Mailer Error: {$mail->ErrorInfo}</p>";
    }
}
?>
</div>
</div>
</body>
</html>
