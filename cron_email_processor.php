<?php
// Set this to run every minute via cron
// * * * * * php /path/to/cron_email_processor.php

include "db.php";
include "email_sender.php";

$emailSender = new EmailSender($conn);
$emailSender->processEmailQueue();

echo "[" . date('Y-m-d H:i:s') . "] Email queue processed\n";
?>
