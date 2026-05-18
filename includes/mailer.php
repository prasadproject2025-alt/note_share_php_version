<?php
/**
 * Gmail SMTP Email Sender using PHPMailer
 */

require_once __DIR__ . '/../vendor/phpmailer/phpmailer/src/PHPMailer.php';
require_once __DIR__ . '/../vendor/phpmailer/phpmailer/src/SMTP.php';
require_once __DIR__ . '/../vendor/phpmailer/phpmailer/src/Exception.php';
require_once 'env.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\SMTP;

class GmailMailer {
    private $smtp_host;
    private $smtp_port;
    private $username;
    private $password;
    private $from_email;
    private $from_name;

    public function __construct($config = []) {
        $this->smtp_host = $config['host'] ?? getenv('SMTP_HOST') ?: 'smtp.gmail.com';
        $this->smtp_port = $config['port'] ?? getenv('SMTP_PORT') ?: 587;
        $this->username = $config['username'] ?? getenv('GMAIL_USERNAME') ?: '';
        $this->password = $config['password'] ?? getenv('GMAIL_APP_PASSWORD') ?: '';
        $this->from_email = $config['from_email'] ?? getenv('FROM_EMAIL') ?: '';
        $this->from_name = $config['from_name'] ?? getenv('FROM_NAME') ?: 'NoteShare';
    }

    public function send($to, $subject, $message, $headers = []) {
        // Check if credentials are configured
        if (empty($this->username) || empty($this->password) || empty($this->from_email)) {
            $error_msg = 'SMTP credentials not configured. Please set GMAIL_USERNAME, GMAIL_APP_PASSWORD, and FROM_EMAIL in .env file.';
            $this->logEmail($to, $subject, $message, 'FAILED - ' . $error_msg);
            error_log("GmailMailer Error: " . $error_msg);
            return false;
        }

        // Try actual SMTP sending with PHPMailer
        $mail = new PHPMailer(true);

        try {
            // Disable debug output for production (set to 0)
            // Enable only for troubleshooting (SMTP::DEBUG_SERVER)
            $mail->SMTPDebug = 0;
            $mail->Debugoutput = function($str, $level) {
                error_log("SMTP Debug [{$level}]: {$str}");
            };

            // Server settings
            $mail->isSMTP();
            $mail->Host = $this->smtp_host;
            $mail->SMTPAuth = true;
            $mail->Username = $this->username;
            $mail->Password = $this->password;
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = $this->smtp_port;

            // Timeouts to prevent hanging
            $mail->Timeout = 30;
            $mail->SMTPKeepAlive = false;

            // Recipients
            $mail->setFrom($this->from_email, $this->from_name);
            $mail->addAddress($to);

            // Content
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $message;

            // Add additional headers
            foreach ($headers as $key => $value) {
                $mail->addCustomHeader($key, $value);
            }

            $result = $mail->send();

            if ($result) {
                $this->logEmail($to, $subject, $message, 'SUCCESS - Email sent via SMTP');
                return true;
            } else {
                $this->logEmail($to, $subject, $message, 'FAILED - Send returned false');
                return false;
            }

        } catch (Exception $e) {
            $error_msg = $mail->ErrorInfo ?: $e->getMessage();
            $this->logEmail($to, $subject, $message, 'EXCEPTION - ' . $error_msg);

            // Log to PHP error log as well
            error_log("PHPMailer Exception: " . $error_msg);

            // Return false on exception so we can detect email sending failures
            return false;
        }
    }

    private function logEmail($to, $subject, $message, $status) {
        $log_file = __DIR__ . '/../logs/email_log.txt';
        $log_dir = dirname($log_file);
        if (!is_dir($log_dir)) {
            mkdir($log_dir, 0755, true);
        }

        $log_entry = date('Y-m-d H:i:s') . " - {$status} - Email to: {$to}\nSubject: {$subject}\nMessage: {$message}\n---\n";
        file_put_contents($log_file, $log_entry, FILE_APPEND);
    }

    public function sendOTP($to, $otp) {
        $subject = 'NoteShare - Your OTP for Account Verification';

        $message = "
        <html>
        <head>
            <title>NoteShare OTP</title>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .otp-code { font-size: 32px; font-weight: bold; color: #007bff; text-align: center; padding: 20px; background: #f8f9fa; border-radius: 5px; margin: 20px 0; }
                .footer { margin-top: 30px; padding-top: 20px; border-top: 1px solid #eee; font-size: 12px; color: #666; }
            </style>
        </head>
        <body>
            <div class='container'>
                <h2>Welcome to NoteShare!</h2>
                <p>Your One-Time Password (OTP) for account verification is:</p>
                <div class='otp-code'>{$otp}</div>
                <p>This OTP will expire in 5 minutes.</p>
                <p>If you didn't request this OTP, please ignore this email.</p>

                <div class='footer'>
                    <p>Best regards,<br>NoteShare Team</p>
                    <p><small>This is an automated message. Please do not reply to this email.</small></p>
                </div>
            </div>
        </body>
        </html>
        ";

        return $this->send($to, $subject, $message);
    }
}
?>