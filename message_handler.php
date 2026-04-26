<?php
// Prevent multiple declarations
if(!class_exists('MessageHandler')) {

class MessageHandler {
    private $conn;
    
    public function __construct($conn) {
        $this->conn = $conn;
        // Set character set to avoid collation issues
        mysqli_set_charset($this->conn, "utf8mb4");
    }
    
    public function sendMessage($data) {
        // Escape strings to avoid collation issues
        $sender_type = mysqli_real_escape_string($this->conn, $data['sender_type']);
        $sender_id = intval($data['sender_id']);
        $receiver_type = mysqli_real_escape_string($this->conn, $data['receiver_type']);
        $receiver_id = intval($data['receiver_id']);
        $subject = mysqli_real_escape_string($this->conn, $data['subject']);
        $message = mysqli_real_escape_string($this->conn, $data['message']);
        
        $sql = "INSERT INTO messages (sender_type, sender_id, receiver_type, receiver_id, subject, message, is_read, created_at) 
                VALUES ('$sender_type', $sender_id, '$receiver_type', $receiver_id, '$subject', '$message', 0, NOW())";
        
        if(mysqli_query($this->conn, $sql)) {
            $message_id = mysqli_insert_id($this->conn);
            $this->createNotification($data, $message_id);
            return $message_id;
        }
        return false;
    }
    
    private function createNotification($data, $message_id) {
        $sender_name = $this->getSenderName($data['sender_type'], $data['sender_id']);
        $title = "New Message from " . $sender_name;
        $notification_message = "You have received a new message: " . substr($data['subject'], 0, 50);
        
        $user_type = mysqli_real_escape_string($this->conn, $data['receiver_type']);
        $user_id = intval($data['receiver_id']);
        $title_escaped = mysqli_real_escape_string($this->conn, $title);
        $message_escaped = mysqli_real_escape_string($this->conn, $notification_message);
        
        $sql = "INSERT INTO notifications (user_type, user_id, title, message, is_read, related_id, created_at) 
                VALUES ('$user_type', $user_id, '$title_escaped', '$message_escaped', 0, $message_id, NOW())";
        
        mysqli_query($this->conn, $sql);
    }
    
    private function getSenderName($sender_type, $sender_id) {
        if($sender_type == 'donor') {
            $result = mysqli_query($this->conn, "SELECT name FROM donor WHERE donor_id = $sender_id");
        } elseif($sender_type == 'ngo') {
            $result = mysqli_query($this->conn, "SELECT name FROM ngo WHERE ngo_id = $sender_id");
        } elseif($sender_type == 'delivery') {
            $result = mysqli_query($this->conn, "SELECT name FROM delivery_personnel WHERE delivery_id = $sender_id");
        } else {
            return 'System';
        }
        
        if($row = mysqli_fetch_assoc($result)) {
            return $row['name'];
        }
        return 'User';
    }
    
    public function getUserMessages($user_type, $user_id, $limit = 50) {
        $user_type_escaped = mysqli_real_escape_string($this->conn, $user_type);
        $user_id = intval($user_id);
        $limit = intval($limit);
        
        $sql = "SELECT m.*, 
                CASE 
                    WHEN m.sender_type = 'donor' THEN d.name
                    WHEN m.sender_type = 'ngo' THEN n.name
                    WHEN m.sender_type = 'delivery' THEN dp.name
                    ELSE 'System'
                END as sender_name
                FROM messages m
                LEFT JOIN donor d ON m.sender_type = 'donor' AND m.sender_id = d.donor_id
                LEFT JOIN ngo n ON m.sender_type = 'ngo' AND m.sender_id = n.ngo_id
                LEFT JOIN delivery_personnel dp ON m.sender_type = 'delivery' AND m.sender_id = dp.delivery_id
                WHERE m.receiver_type = '$user_type_escaped' AND m.receiver_id = $user_id
                ORDER BY m.created_at DESC
                LIMIT $limit";
        
        return mysqli_query($this->conn, $sql);
    }
    
    public function getSentMessages($user_type, $user_id, $limit = 50) {
        $user_type_escaped = mysqli_real_escape_string($this->conn, $user_type);
        $user_id = intval($user_id);
        $limit = intval($limit);
        
        $sql = "SELECT m.*, 
                CASE 
                    WHEN m.receiver_type = 'donor' THEN d.name
                    WHEN m.receiver_type = 'ngo' THEN n.name
                    WHEN m.receiver_type = 'delivery' THEN dp.name
                    ELSE 'System'
                END as receiver_name
                FROM messages m
                LEFT JOIN donor d ON m.receiver_type = 'donor' AND m.receiver_id = d.donor_id
                LEFT JOIN ngo n ON m.receiver_type = 'ngo' AND m.receiver_id = n.ngo_id
                LEFT JOIN delivery_personnel dp ON m.receiver_type = 'delivery' AND m.receiver_id = dp.delivery_id
                WHERE m.sender_type = '$user_type_escaped' AND m.sender_id = $user_id
                ORDER BY m.created_at DESC
                LIMIT $limit";
        
        return mysqli_query($this->conn, $sql);
    }
    
    public function getUnreadCount($user_type, $user_id) {
        $user_type_escaped = mysqli_real_escape_string($this->conn, $user_type);
        $user_id = intval($user_id);
        
        $sql = "SELECT COUNT(*) as count FROM messages 
                WHERE receiver_type = '$user_type_escaped' AND receiver_id = $user_id AND is_read = 0";
        
        $result = mysqli_query($this->conn, $sql);
        $row = mysqli_fetch_assoc($result);
        return $row['count'];
    }
    
    public function getNotifications($user_type, $user_id, $limit = 10) {
        $user_type_escaped = mysqli_real_escape_string($this->conn, $user_type);
        $user_id = intval($user_id);
        $limit = intval($limit);
        
        $sql = "SELECT * FROM notifications 
                WHERE user_type = '$user_type_escaped' AND user_id = $user_id 
                ORDER BY created_at DESC LIMIT $limit";
        
        return mysqli_query($this->conn, $sql);
    }
    
    public function markAsRead($message_id, $user_type, $user_id) {
        $message_id = intval($message_id);
        $user_type_escaped = mysqli_real_escape_string($this->conn, $user_type);
        $user_id = intval($user_id);
        
        $sql = "UPDATE messages SET is_read = 1, read_at = NOW() 
                WHERE message_id = $message_id AND receiver_type = '$user_type_escaped' AND receiver_id = $user_id";
        
        return mysqli_query($this->conn, $sql);
    }
    
    public function markNotificationAsRead($notification_id, $user_type, $user_id) {
        $notification_id = intval($notification_id);
        $user_type_escaped = mysqli_real_escape_string($this->conn, $user_type);
        $user_id = intval($user_id);
        
        $sql = "UPDATE notifications SET is_read = 1 
                WHERE notification_id = $notification_id AND user_type = '$user_type_escaped' AND user_id = $user_id";
        
        return mysqli_query($this->conn, $sql);
    }
}

} // End of class_exists check
?>
