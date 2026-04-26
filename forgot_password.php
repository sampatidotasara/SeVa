<?php
session_start();
include "db.php";

$message = '';
$error = '';

if($_SERVER["REQUEST_METHOD"] == "POST"){
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $role = mysqli_real_escape_string($conn, $_POST['role']);
    
    // Check which table to search based on role
    switch($role) {
        case 'donor':
            $table = 'donor';
            $redirect = 'donor_login.html';
            break;
        case 'ngo':
            $table = 'ngo';
            $redirect = 'ngo_login.html';
            break;
        case 'delivery':
            $table = 'delivery_personnel';
            $redirect = 'delivery_login.html';
            break;
        case 'admin':
            $table = 'admin';
            $redirect = 'admin_login.html';
            break;
        default:
            $error = 'Invalid role selected';
    }
    
    if(empty($error)) {
        // Check if email exists
        $check_sql = "SELECT * FROM $table WHERE email = '$email'";
        $check_result = mysqli_query($conn, $check_sql);
        
        if(mysqli_num_rows($check_result) == 1) {
            $user = mysqli_fetch_assoc($check_result);
            
            // Generate reset token
            $token = bin2hex(random_bytes(32));
            $expiry = date('Y-m-d H:i:s', strtotime('+1 hour'));
            
            // Store token in database
            $update_sql = "UPDATE $table SET reset_token = '$token', reset_expiry = '$expiry' WHERE email = '$email'";
            
            if(mysqli_query($conn, $update_sql)) {
                // Send email (in production, use PHPMailer or similar)
                $reset_link = "http://" . $_SERVER['HTTP_HOST'] . "/reset_password.php?token=" . $token . "&role=" . $role;
                
                // For demo purposes, we'll show the link
                $message = "Password reset link has been sent to your email. <br> 
                           (Demo only: <a href='$reset_link'>Click here to reset password</a>)";
            } else {
                $error = "Database error. Please try again.";
            }
        } else {
            $error = "Email not found in our records.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SeVa - Forgot Password</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Roboto, system-ui, sans-serif;
        }

        body {
            background: #f4f7f2;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .forgot-container {
            width: 500px;
            background: white;
            border-radius: 20px;
            padding: 40px;
            box-shadow: 0 30px 60px rgba(0,0,0,0.15);
            animation: slideUp 0.5s ease-out;
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .header {
            text-align: center;
            margin-bottom: 30px;
        }

        .header i {
            font-size: 60px;
            color: #2c9e63;
            margin-bottom: 15px;
        }

        .header h1 {
            color: #0b4f3a;
            font-size: 2rem;
            margin-bottom: 10px;
        }

        .header p {
            color: #718096;
        }

        .form-group {
            margin-bottom: 25px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #0b4f3a;
            font-weight: 500;
        }

        .input-box {
            display: flex;
            align-items: center;
            background: #f9f9f9;
            padding: 12px 15px;
            border-radius: 8px;
            border: 2px solid #e2e8f0;
            transition: 0.3s;
        }

        .input-box:focus-within {
            border-color: #2c9e63;
            box-shadow: 0 0 0 3px rgba(44,158,99,0.1);
            background: white;
        }

        .input-box i {
            margin-right: 12px;
            color: #2c9e63;
            width: 20px;
        }

        .input-box input, .input-box select {
            border: none;
            outline: none;
            width: 100%;
            background: transparent;
            font-size: 1rem;
        }

        .input-box select {
            cursor: pointer;
        }

        .reset-btn {
            width: 100%;
            padding: 14px;
            border: none;
            background: #2c9e63;
            color: white;
            border-radius: 8px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: 0.3s;
        }

        .reset-btn:hover {
            background: #0b4f3a;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(44,158,99,0.3);
        }

        .message {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .success {
            background: #d4edda;
            color: #155724;
            border-left: 4px solid #155724;
        }

        .error {
            background: #f8d7da;
            color: #721c24;
            border-left: 4px solid #721c24;
        }

        .back-link {
            text-align: center;
            margin-top: 25px;
        }

        .back-link a {
            color: #718096;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: 0.3s;
        }

        .back-link a:hover {
            color: #2c9e63;
        }

        .info-text {
            background: #e8f5e9;
            padding: 15px;
            border-radius: 8px;
            margin-top: 20px;
            font-size: 0.9rem;
            color: #0b4f3a;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .info-text i {
            font-size: 1.2rem;
        }
    </style>
</head>
<body>
    <div class="forgot-container">
        <div class="header">
            <i class="fas fa-key"></i>
            <h1>Forgot Password?</h1>
            <p>No worries! We'll help you reset it.</p>
        </div>

        <?php if($message): ?>
            <div class="message success"><?php echo $message; ?></div>
        <?php endif; ?>

        <?php if($error): ?>
            <div class="message error"><?php echo $error; ?></div>
        <?php endif; ?>

        <form method="POST" action="forgot_password.php">
            <div class="form-group">
                <label>Select Account Type</label>
                <div class="input-box">
                    <i class="fas fa-user-tag"></i>
                    <select name="role" required>
                        <option value="" disabled selected>Choose your role</option>
                        <option value="donor">Donor</option>
                        <option value="ngo">NGO</option>
                        <option value="delivery">Delivery Partner</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label>Email Address</label>
                <div class="input-box">
                    <i class="fas fa-envelope"></i>
                    <input type="email" name="email" placeholder="Enter your registered email" required>
                </div>
            </div>

            <button type="submit" class="reset-btn">
                <i class="fas fa-paper-plane"></i> Send Reset Link
            </button>

            <div class="back-link">
                <a href="javascript:history.back()">
                    <i class="fas fa-arrow-left"></i> Back to Login
                </a>
            </div>
        </form>

        <div class="info-text">
            <i class="fas fa-info-circle"></i>
            <span>You'll receive a password reset link via email if your account exists.</span>
        </div>
    </div>
</body>
</html>
