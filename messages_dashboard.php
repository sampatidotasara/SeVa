<?php
// Include this in your dashboard files (donor, ngo, delivery)

function displayMessages($user_type, $user_id, $conn) {
    $messageHandler = new MessageHandler($conn);
    $messages = $messageHandler->getUserMessages($user_type, $user_id);
    $unread_count = $messageHandler->getUnreadCount($user_type, $user_id);
    
    $html = '
    <div class="messages-panel">
        <div class="messages-header">
            <h3><i class="fas fa-envelope"></i> Messages 
                <span class="badge">' . $unread_count . ' unread</span>
            </h3>
            <button class="toggle-messages" onclick="toggleMessages()">
                <i class="fas fa-chevron-down"></i>
            </button>
        </div>
        <div class="messages-list" id="messagesList" style="display: none;">
    ';
    
    if(mysqli_num_rows($messages) > 0) {
        while($msg = mysqli_fetch_assoc($messages)) {
            $priority_class = $msg['priority'] == 'urgent' ? 'urgent' : ($msg['priority'] == 'high' ? 'high' : 'normal');
            $status_class = $msg['status'] == 'read' ? 'read' : 'unread';
            
            $html .= '
            <div class="message-item ' . $priority_class . ' ' . $status_class . '" onclick="viewMessage(' . $msg['message_id'] . ')">
                <div class="message-icon">
                    <i class="fas ' . $this->getIconForType($msg['message_type']) . '"></i>
                </div>
                <div class="message-content">
                    <div class="message-subject">' . htmlspecialchars($msg['subject']) . '</div>
                    <div class="message-preview">' . htmlspecialchars(substr($msg['message'], 0, 100)) . '...</div>
                    <div class="message-meta">
                        <span>From: ' . htmlspecialchars($msg['sender_name']) . '</span>
                        <span>' . date('d M Y, h:i A', strtotime($msg['created_at'])) . '</span>
                    </div>
                </div>
            </div>
            ';
        }
    } else {
        $html .= '<div class="no-messages">No messages yet</div>';
    }
    
    $html .= '
        </div>
    </div>
    
    <style>
        .messages-panel {
            background: white;
            border-radius: 15px;
            margin-bottom: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            overflow: hidden;
        }
        .messages-header {
            padding: 15px 20px;
            background: #f8f9fa;
            border-bottom: 1px solid #eee;
            display: flex;
            justify-content: space-between;
            align-items: center;
            cursor: pointer;
        }
        .messages-header h3 {
            margin: 0;
            color: #0b4f3a;
        }
        .badge {
            background: #FF9800;
            color: white;
            padding: 2px 8px;
            border-radius: 20px;
            font-size: 12px;
            margin-left: 10px;
        }
        .toggle-messages {
            background: none;
            border: none;
            cursor: pointer;
            color: #2c9e63;
            font-size: 16px;
        }
        .messages-list {
            max-height: 400px;
            overflow-y: auto;
        }
        .message-item {
            padding: 15px 20px;
            border-bottom: 1px solid #eee;
            cursor: pointer;
            transition: background 0.3s;
            display: flex;
            gap: 15px;
        }
        .message-item:hover {
            background: #f8f9fa;
        }
        .message-item.unread {
            background: #e8f5e9;
        }
        .message-item.urgent {
            border-left: 4px solid #f44336;
        }
        .message-item.high {
            border-left: 4px solid #FF9800;
        }
        .message-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #e8f5e9;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #2c9e63;
        }
        .message-content {
            flex: 1;
        }
        .message-subject {
            font-weight: 600;
            color: #0b4f3a;
            margin-bottom: 5px;
        }
        .message-preview {
            font-size: 13px;
            color: #718096;
            margin-bottom: 5px;
        }
        .message-meta {
            font-size: 11px;
            color: #999;
            display: flex;
            gap: 15px;
        }
        .no-messages {
            padding: 40px;
            text-align: center;
            color: #718096;
        }
    </style>
    
    <script>
        function toggleMessages() {
            const list = document.getElementById("messagesList");
            if(list.style.display === "none") {
                list.style.display = "block";
            } else {
                list.style.display = "none";
            }
        }
        
        function viewMessage(messageId) {
            // Mark as read via AJAX
            fetch("mark_message_read.php", {
                method: "POST",
                headers: {"Content-Type": "application/x-www-form-urlencoded"},
                body: "message_id=" + messageId
            }).then(() => {
                // Show message details in modal
                showMessageModal(messageId);
            });
        }
        
        function showMessageModal(messageId) {
            // Implement modal display
            alert("View message functionality - implement modal");
        }
    </script>
    ';
    
    return $html;
}
?>
