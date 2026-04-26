<?php
require 'vendor/autoload.php'; // PHPMailer via Composer

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

class EmailSender {
    private $conn;
    private $mail;
    
    public function __construct($conn) {
        $this->conn = $conn;
        $this->setupMailer();
    }
    
    private function setupMailer() {
        $this->mail = new PHPMailer(true);
        $this->mail->isSMTP();
        $this->mail->Host = 'smtp.gmail.com';
        $this->mail->SMTPAuth = true;
        $this->mail->Username = 'your_email@gmail.com'; // Your email
        $this->mail->Password = 'your_app_password'; // App password
        $this->mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $this->mail->Port = 587;
        $this->mail->setFrom('noreply@seva.com', 'SeVa Food Donation');
    }
    
    public function processEmailQueue() {
        $sql = "SELECT * FROM email_queue WHERE status = 'pending' AND retry_count < 3 ORDER BY created_at ASC LIMIT 10";
        $result = mysqli_query($this->conn, $sql);
        
        while($email = mysqli_fetch_assoc($result)) {
            $sent = $this->sendEmail($email);
            
            if($sent) {
                $update = "UPDATE email_queue SET status = 'sent', sent_at = NOW() WHERE email_id = {$email['email_id']}";
            } else {
                $update = "UPDATE email_queue SET retry_count = retry_count + 1, 
                           status = CASE WHEN retry_count >= 2 THEN 'failed' ELSE 'pending' END 
                           WHERE email_id = {$email['email_id']}";
            }
            mysqli_query($this->conn, $update);
        }
    }
    
    private function sendEmail($email) {
        try {
            $this->mail->clearAddresses();
            $this->mail->addAddress($email['to_email'], $email['to_name']);
            $this->mail->Subject = $email['subject'];
            $this->mail->isHTML(true);
            $this->mail->Body = $this->formatEmailBody($email['body']);
            $this->mail->AltBody = strip_tags($email['body']);
            
            return $this->mail->send();
        } catch(Exception $e) {
            error_log("Email failed: " . $this->mail->ErrorInfo);
            return false;
        }
    }
    
    private function formatEmailBody($message) {
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <style>
                body { font-family: 'Segoe UI', sans-serif; background: #f4f7f2; }
                .container { max-width: 600px; margin: 0 auto; background: white; border-radius: 10px; overflow: hidden; }
                .header { background: linear-gradient(135deg, #0b4f3a, #2c9e63); color: white; padding: 20px; text-align: center; }
                .content { padding: 30px; }
                .footer { background: #f8f9fa; padding: 15px; text-align: center; font-size: 12px; color: #718096; }
                .button { background: #2c9e63; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; display: inline-block; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h2>SeVa Food Donation</h2>
                </div>
                <div class='content'>
                    " . nl2br(htmlspecialchars($message)) . "
                </div>
                <div class='footer'>
                    <p>This is an automated message from SeVa Food Donation Platform.</p>
                    <p>© 2024 SeVa - Serving Communities</p>
                </div>
            </div>
        </body>
        </html>
        ";
    }
}

// Run the queue processor (can be set as cron job)
if(php_sapi_name() === 'cli') {
    $emailSender = new EmailSender($conn);
    $emailSender->processEmailQueue();
    echo "Email queue processed\n";
}
?>
