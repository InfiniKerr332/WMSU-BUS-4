<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../vendor/autoload.php';

// Gmail SMTP Configuration
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_SECURE', 'tls');
define('SMTP_USERNAME', 'kerrzaragoza43@gmail.com');
define('SMTP_PASSWORD', 'pefg egpe iwyj lcno');
define('SMTP_FROM_EMAIL', 'kerrzaragoza43@gmail.com');
define('SMTP_FROM_NAME', 'WMSU Bus Reserve System');

// Helper: Extract first name from full name
function get_first_name($full_name) {
    $parts = explode(' ', trim($full_name));
    return $parts[0];
}

function send_email_phpmailer($to, $subject, $message, $fromName = null) {
    $mail = new PHPMailer(true);
    
    try {
        // Server settings
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->SMTPAuth = true;
        $mail->Username = SMTP_USERNAME;
        $mail->Password = SMTP_PASSWORD;
        $mail->SMTPSecure = SMTP_SECURE;
        $mail->Port = SMTP_PORT;
        
        $mail->SMTPOptions = array(
            'ssl' => array(
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true
            )
        );
        
        $mail->SMTPDebug = 0;
        
        // Recipients
        $mail->setFrom(SMTP_FROM_EMAIL, $fromName ?: SMTP_FROM_NAME);
        $mail->addAddress($to);
        $mail->addReplyTo(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
        
        // Content
        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';
        $mail->Subject = $subject;
        $mail->Body = get_simple_email_template($message);
        $mail->AltBody = strip_tags($message);
        
        $mail->send();
        log_email($to, $subject, 'sent', null);
        return true;
        
    } catch (Exception $e) {
        log_email($to, $subject, 'failed', $mail->ErrorInfo);
        error_log("PHPMailer Error: {$mail->ErrorInfo}");
        return false;
    }
}

// FIXED: Simple, Clean Email Template (Like Image 4)
function get_simple_email_template($content) {
    $logo_url = SITE_URL . 'images/wmsu.png';
    
    return '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f5f5f5;
            margin: 0;
            padding: 0;
        }
        .email-container {
            max-width: 600px;
            margin: 30px auto;
            background: #ffffff;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .email-header {
            background: #800000;
            color: #ffffff;
            padding: 30px 20px;
            text-align: center;
        }
        .email-header img {
            width: 80px;
            height: 80px;
            margin-bottom: 15px;
        }
        .email-header h1 {
            margin: 0;
            font-size: 22px;
            font-weight: 600;
        }
        .email-header p {
            margin: 5px 0 0 0;
            font-size: 13px;
            opacity: 0.9;
        }
        .email-body {
            padding: 30px;
            color: #333;
            line-height: 1.6;
        }
        .email-footer {
            background: #2c2c2c;
            color: #ffffff;
            padding: 20px;
            text-align: center;
            font-size: 12px;
        }
        .email-footer p {
            margin: 5px 0;
            color: #ccc;
        }
        .button {
            display: inline-block;
            padding: 14px 35px;
            background: #800000;
            color: #ffffff !important;
            text-decoration: none;
            border-radius: 5px;
            margin: 15px 0;
            font-weight: 600;
        }
        .note {
            background: #fff3cd;
            padding: 12px;
            border-radius: 5px;
            margin: 15px 0;
            color: #856404;
            font-size: 13px;
        }
    </style>
</head>
<body>
    <div class="email-container">
        <div class="email-header">
            <img src="' . $logo_url . '" alt="WMSU Logo">
            <h1>WMSU Bus Reserve System</h1>
            <p>Western Mindanao State University</p>
        </div>
        <div class="email-body">
            ' . $content . '
        </div>
        <div class="email-footer">
            <p><strong>Western Mindanao State University</strong></p>
            <p>Normal Road, Baliwasan, Zamboanga City, Philippines 7000</p>
            <p style="margin-top: 15px;">© ' . date('Y') . ' WMSU. All rights reserved.</p>
        </div>
    </div>
</body>
</html>';
}

function log_email($recipient, $subject, $status, $error = null) {
    try {
        require_once __DIR__ . '/database.php';
        $db = new Database();
        $conn = $db->connect();
        
        $stmt = $conn->prepare("INSERT INTO email_logs (recipient, subject, status, error_message, created_at) VALUES (?, ?, ?, ?, NOW())");
        $stmt->execute([$recipient, $subject, $status, $error]);
    } catch (Exception $e) {
        error_log("Email log failed: " . $e->getMessage());
    }
}

// Main send_email function
function send_email($to, $subject, $message, $fromName = null) {
    return send_email_phpmailer($to, $subject, $message, $fromName);
}