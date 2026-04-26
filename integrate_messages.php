<?php
// Add at the top of your dashboard files
include "message_handler.php";
include "event_triggers.php";

// Initialize message handler
$messageHandler = new MessageHandler($conn);
$unreadCount = $messageHandler->getUnreadCount($user_type, $user_id);

// Add to your existing HTML (in the navbar)
?>
<!-- Add notification bell to navbar -->
<div class="notification-bell" onclick="toggleNotifications()">
    <i class="fas fa-bell"></i>
    <?php if($unreadCount > 0): ?>
        <span class="notification-count"><?php echo $unreadCount; ?></span>
    <?php endif; ?>
</div>

<?php
// Add messages panel to your dashboard
echo displayMessages($user_type, $user_id, $conn);
?>

<script>
function toggleNotifications() {
    const messagesList = document.getElementById('messagesList');
    if(messagesList) {
        messagesList.style.display = messagesList.style.display === 'none' ? 'block' : 'none';
    }
}

// Auto-refresh messages every 30 seconds
setInterval(function() {
    fetch('get_unread_count.php')
        .then(response => response.json())
        .then(data => {
            const count = document.querySelector('.notification-count');
            if(data.count > 0) {
                if(count) count.textContent = data.count;
                else {
                    const bell = document.querySelector('.notification-bell');
                    bell.innerHTML += '<span class="notification-count">' + data.count + '</span>';
                }
            } else if(count) {
                count.remove();
            }
        });
}, 30000);
</script>

<style>
.notification-bell {
    position: relative;
    cursor: pointer;
    font-size: 1.2rem;
    color: #2c9e63;
}
.notification-count {
    position: absolute;
    top: -8px;
    right: -8px;
    background: #f44336;
    color: white;
    font-size: 10px;
    padding: 2px 5px;
    border-radius: 50%;
    min-width: 18px;
    text-align: center;
}
</style>
