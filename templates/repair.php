<?php
/**
 * Email template for repair requests.
 */

function email_body($mail, $config)
{
    // We use plain text body
    $mail->isHTML(false);

    // Typical email values
    $name = $_POST['name'];
    $email = $_POST['email'];
    $subject = $_POST['subject'];
    $message = $_POST['message'];

    // Repair-specific fields
    $phone = $_POST['phone'] ?? '';
    $device = $_POST['device'] ?? '';
    $lock_type = $_POST['lock_type'] ?? '';

    // Build the message body with repair details at the top
    $repair_info = "Repair request\r\n";
    if (!empty($device)) {
        $repair_info .= "Device: " . $device . "\r\n";
    }
    if (!empty($phone)) {
        $repair_info .= "Phone: " . $phone . "\r\n";
    }
    if (!empty($lock_type)) {
        $repair_info .= "Lock type: " . $lock_type . "\r\n";
    }

    $repair_info .= "\r\n";

    // Add the customer's description
    $message = $repair_info . $message;

    // Add contact details at the bottom
    $message .= "\r\n\r\n" . $name . "\r\n" . $email;

    // Separator
    $message .= "\r\n\r\n---";

    // Build the signature line, skipping empty fields (same as default)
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

    // Country and ISP are only shown when non-empty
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