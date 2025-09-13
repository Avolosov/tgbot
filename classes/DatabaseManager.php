<?php
class DatabaseManager {
    public $pdo;
    
    public function __construct($config) {
        $dsn = "mysql:host={$config['host']};dbname={$config['name']};charset={$config['charset']}";
        
        $this->pdo = new PDO($dsn, $config['user'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    
    public function getOrCreateUser($telegramId, $chatId, $userData) {
        $stmt = $this->pdo->prepare("
            SELECT * FROM users WHERE telegram_id = ?
        ");
        $stmt->execute([$telegramId]);
        $user = $stmt->fetch();
        
        if (!$user) {
            $stmt = $this->pdo->prepare("
                INSERT INTO users (telegram_id, chat_id, username, first_name, last_name) 
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $telegramId,
                $chatId,
                $userData['username'] ?? null,
                $userData['first_name'] ?? null,
                $userData['last_name'] ?? null
            ]);
            
            return $this->getOrCreateUser($telegramId, $chatId, $userData);
        }
        
        return $user;
    }
    
    public function getActiveUserRequest($userId) {
        $stmt = $this->pdo->prepare("
            SELECT * FROM active_requests 
            WHERE user_id = ? AND status = 'active' 
            ORDER BY created_at DESC 
            LIMIT 1
        ");
        $stmt->execute([$userId]);
        return $stmt->fetch();
    }
    
    public function createActiveRequest($userId, $crmRequestId) {
        $stmt = $this->pdo->prepare("
            INSERT INTO active_requests (user_id, crm_request_id) 
            VALUES (?, ?)
        ");
        return $stmt->execute([$userId, $crmRequestId]);
    }
    
    public function closeActiveRequest($userId, $crmRequestId = null) {
        $sql = "UPDATE active_requests SET status = 'closed', closed_at = NOW() WHERE user_id = ? AND status = 'active'";
        $params = [$userId];
        
        if ($crmRequestId) {
            $sql .= " AND crm_request_id = ?";
            $params[] = $crmRequestId;
        }
        
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($params);
    }
    
    public function saveUploadedFile($requestId, $fileData) {
        $stmt = $this->pdo->prepare("
            INSERT INTO uploaded_files (request_id, original_name, saved_name, file_path, file_size, mime_type, crm_file_id) 
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        return $stmt->execute([
            $requestId,
            $fileData['original_name'],
            $fileData['saved_name'],
            $fileData['file_path'],
            $fileData['file_size'],
            $fileData['mime_type'],
            $fileData['crm_file_id'] ?? null
        ]);
    }
    
    public function logAction($userId, $actionType, $description, $requestId = null) {
        $stmt = $this->pdo->prepare("
            INSERT INTO action_logs (user_id, action_type, description, request_id) 
            VALUES (?, ?, ?, ?)
        ");
        return $stmt->execute([$userId, $actionType, $description, $requestId]);
    }
    
    public function updateUserPhone($telegramId, $phone) {
        $stmt = $this->pdo->prepare("
            UPDATE users SET phone = ? WHERE telegram_id = ?
        ");
        return $stmt->execute([$phone, $telegramId]);
    }
    
    public function updateUserEmail($telegramId, $email) {
        $stmt = $this->pdo->prepare("
            UPDATE users SET email = ? WHERE telegram_id = ?
        ");
        return $stmt->execute([$email, $telegramId]);
    }
    
    public function updateUserCrmId($telegramId, $crmClientId) {
        $stmt = $this->pdo->prepare("
            UPDATE users SET crm_client_id = ? WHERE telegram_id = ?
        ");
        return $stmt->execute([$crmClientId, $telegramId]);
    }
    
    public function getUserByTelegramId($telegramId) {
        $stmt = $this->pdo->prepare("
            SELECT * FROM users WHERE telegram_id = ?
        ");
        $stmt->execute([$telegramId]);
        return $stmt->fetch();
    }
    
    public function saveMessageSync($telegramMessageId, $crmRequestId, $userId, $direction) {
        $stmt = $this->pdo->prepare("
            INSERT INTO message_sync (telegram_message_id, crm_request_id, user_id, direction) 
            VALUES (?, ?, ?, ?)
        ");
        return $stmt->execute([$telegramMessageId, $crmRequestId, $userId, $direction]);
    }
    
    public function saveDelayedMessage($userId, $message) {
        $stmt = $this->pdo->prepare("
            INSERT INTO action_logs (user_id, action_type, description) 
            VALUES (?, 'delayed_message', ?)
        ");
        return $stmt->execute([$userId, $message]);
    }
    
    public function getDelayedMessages($userId) {
        $stmt = $this->pdo->prepare("
            SELECT description FROM action_logs 
            WHERE user_id = ? AND action_type = 'delayed_message' 
            ORDER BY created_at ASC
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
    
    public function clearDelayedMessages($userId) {
        $stmt = $this->pdo->prepare("
            DELETE FROM action_logs 
            WHERE user_id = ? AND action_type = 'delayed_message'
        ");
        return $stmt->execute([$userId]);
    }
    
    public function getTelegramUserByCrmId($crmUserId) {
        $stmt = $this->pdo->prepare("
            SELECT telegram_id, chat_id 
            FROM users 
            WHERE crm_client_id = ?
        ");
        $stmt->execute([$crmUserId]);
        return $stmt->fetch();
    }
    
    public function getUsersByRequestId($requestId) {
        $stmt = $this->pdo->prepare("
            SELECT u.chat_id, u.telegram_id 
            FROM users u 
            JOIN active_requests ar ON u.id = ar.user_id 
            WHERE ar.crm_request_id = ?
        ");
        $stmt->execute([$requestId]);
        return $stmt->fetchAll();
    }
}
?>
