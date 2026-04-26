<?php
session_start();
include "db.php";

$message = '';
$error = '';

// Get token and role from URL
$token = isset($_GET['token']) ? $_GET['token'] : '';
$role = isset($_GET['role']) ? $_GET['role'] : '';

if(empty($token) || empty($role)) {
    header("Location: forgot_password.php");
    exit();
}

// Verify token
switch($role) {
    case 'donor': $table = 'donor'; break;
    case 'ngo': $table = 'ngo'; break;
    case 'delivery': $table = 'delivery_personnel'; break;
    case 'admin': $table = 'admin'; break;
    default: header("Location: forgot_password.php"); exit();
}

$check_sql = "SELECT * FROM $table WHERE reset_token = '$token' AND reset_expiry > NOW()";
$check_result = mysqli_query($conn, $check_sql);

if(mysqli_num_rows($check_result) == 0) {
    $error = "Invalid or expired reset link.";
}

if($_SERVER["REQUEST_METHOD"] == "POST" && empty($error)){
    $password = $_POST['password'];
    $confirm = $_POST['confirm_password'];
    
    if($password != $confirm) {
        $error = "Passwords do not match!";
    } elseif(strlen($password) < 6) {
        $error = "Password must be at least 6 characters long!";
    } else {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        
        $update_sql = "UPDATE $table SET password = '$hash', reset_token = NULL, reset_expiry = NULL WHERE reset_token = '$token'";
        
        if(mysqli_query($conn, $update_sql)) {
            $message = "Password reset successful! Redirecting to login...";
            echo "<script>
                setTimeout(function() {
                    window.location.href = '" . $role . "_login.html';
                }, 3000);
            </script>";
        } else {
            $error = "Database error. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SeVa - Reset Password</title>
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

        .reset-container {
            width: 450px;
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

        .form-group {
            margin-bottom: 20px;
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

        .input-box input {
            border: none;
            outline: none;
            width: 100%;
            background: transparent;
            font-size: 1rem;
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
            margin-top: 20px;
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

        .password-strength {
            margin-top: 5px;
            font-size: 0.85rem;
        }

        .strength-bar {
            height: 5px;
            background: #e2e8f0;
            border-radius: 5px;
            margin-top: 5px;
        }

        .strength-bar span {
            display: block;
            height: 100%;
            border-radius: 5px;
            transition: width 0.3s;
        }
    </style>
</head>
<body>
    <div class="reset-container">
        <div class="header">
            <i class="fas fa-lock-open"></i>
            <h1>Set New Password</h1>
            <p>Enter your new password below</p>
        </div>

        <?php if($message): ?>
            <div class="message success"><?php echo $message; ?></div>
        <?php endif; ?>

        <?php if($error): ?>
            <div class="message error"><?php echo $error; ?></div>
        <?php endif; ?>

        <?php if(empty($error) && empty($message)): ?>
        <form method="POST" action="reset_password.php?token=<?php echo $token; ?>&role=<?php echo $role; ?>" id="resetForm">
            <div class="form-group">
                <label>New Password</label>
                <div class="input-box">
                    <i class="fas fa-lock"></i>
                    <input type="password" name="password" id="password" placeholder="Enter new password" required minlength="6">
                </div>
                <div class="password-strength">
                    <div class="strength-bar">
                        <span id="strengthBar" style="width: 0%;"></span>
                    </div>
                </div>
            </div>

            <div class="form-group">
                <label>Confirm Password</label>
                <div class="input-box">
                    <i class="fas fa-lock"></i>
                    <input type="password" name="confirm_password" id="confirm_password" placeholder="Confirm new password" required>
                </div>
            </div>

            <button type="submit" class="reset-btn">
                <i class="fas fa-save"></i> Reset Password
            </button>
        </form>
        <?php endif; ?>
    </div>

    <script>
        // Password strength indicator
        const password = document.getElementById('password');
        const strengthBar = document.getElementById('strengthBar');
        
        password.addEventListener('input', function() {
            const val = this.value;
            let strength = 0;
            
            if(val.match(/[a-z]+/)) strength += 25;
            if(val.match(/[A-Z]+/)) strength += 25;
            if(val.match(/[0-9]+/)) strength += 25;
            if(val.match(/[$@#&!]+/)) strength += 25;
            
            strengthBar.style.width = strength + '%';
            
            if(strength <= 25) {
                strengthBar.style.background = '#e27c3d';
            } else if(strength <= 50) {
                strengthBar.style.background = '#fbbf24';
            } else if(strength <= 75) {
                strengthBar.style.background = '#2c9e63';
            } else {
                strengthBar.style.background = '#0b4f3a';
            }
        });

        // Form validation
        document.getElementById('resetForm').addEventListener('submit', function(e) {
            const password = document.getElementById('password').value;
            const confirm = document.getElementById('confirm_password').value;
            
            if(password !== confirm) {
                e.preventDefault();
                alert('❌ Passwords do not match!');
            }
        });
    </script>
</body>
</html>
