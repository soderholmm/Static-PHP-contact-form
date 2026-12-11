<?php
/**
 * Email template(s).
 *
 * Params:
 *    $email: the `PHPMailer()` instance (email object) being written to.
 *            Use it for example to set `$mail->isHTML(true);`
 *    $config: your configuration dictionnary. Access anything you like from there.
 *
 * Note :
 *    The POST parameters are a global array variable, you can access everything from
 *    template functions through `$_POST`. Same with `$_SERVER`.
 *
 * Return:
 *    The email body.
 */

 function email_body($mail, $config)
 {
  /* Mix and match $_POST and $_SERVER params to create the email body */

  // We use plain text body
  $mail->isHTML(false);

  // Typical email values
  $name = $_POST['name'];
  $email = $_POST['email'];
  $subject = $_POST['subject'];
  $message = $_POST['message'];

  // Interest selected in the contact form, shown before the message.
  $interest = $_POST['interest'] ?? '';
  if (!empty($interest)) {
      $message = "Interest: " . $interest . "\r\n\r\n" . $message;
  }

  $message .= "\r\n\r\n" . $name . "\r\n" . $email;

  // Separator
  $message .= "\r\n\r\n---";

  // Build the signature line, skipping empty fields so we don't show
  // dangling backticks or mDNS placeholder names.
  $sent_parts = array();
  $sent_parts[] = 'Sent by ' . $_POST['ip'];
  if (!empty($_POST['localip']) && $_POST['localip'] !== '0.0.0.0' && !str_contains($_POST['localip'], '.local')) {
      $sent_parts[] = 'at ' . $_POST['localip'];
  }
  if (!empty($_POST['utm'])) {
      $sent_parts[] = 'from ' . $_POST['utm'];
  }
  if (!empty($_SERVER['HTTP_REFERER'])) {
      $sent_parts[] = 'through ' . $_SERVER['HTTP_REFERER'];
  }
  $message .= "\r\n" . implode(' ', $sent_parts);

  // Country and ISP are only shown when non-empty.
  $info_parts = array();
  if (!empty($_POST['country'])) {
      $info_parts[] = 'Country: ' . $_POST['country'];
  }
  if (!empty($_POST['isp'])) {
      $info_parts[] = 'ISP: ' . $_POST['isp'];
  }
  $info_parts[] = 'OS: ' . $_POST['os'];
  $info_parts[] = 'Browser: ' . $_POST['browser'];
  $info_parts[] = 'Language: ' . $_POST['lang'];
  $message .= "\r\n" . implode(' / ', $info_parts);

  return $message;
 }
