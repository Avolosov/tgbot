<?php
class LeadService {
    private $crm;
    private $db;
    private $config;
    
    public function __construct($crm, $db, $config) {
        $this->crm = $crm;
        $this->db = $db;
        $this->config = $config;
    }
    
    public function getActiveRequest($userId) {
        Logger::debug("Поиск активного обращения", ['user_id' => $userId]);
        
        $user = $this->db->getUserByTelegramId($userId);
        if (!$user) {
            Logger::debug("Пользователь не найден в БД", ['telegram_id' => $userId]);
            return null;
        }
        
        $activeRequest = $this->db->getActiveUserRequest($user['id']);
        
        Logger::debug("Результат поиска активного обращения", [
            'user_id' => $user['id'],
            'active_request' => $activeRequest ? $activeRequest['crm_request_id'] : null
        ]);
        
        return $activeRequest;
    }
    
    public function createLead($text, $telegramUser, $chatId) {
        Logger::info("Начинаем создание лида", [
            'telegram_id' => $telegramUser['id'],
            'chat_id' => $chatId,
            'text_length' => strlen($text)
        ]);
        
        try {
            $user = $this->db->getOrCreateUser(
                $telegramUser['id'], 
                $chatId, 
                $telegramUser
            );
            
            Logger::debug("Пользователь получен/создан", [
                'db_user_id' => $user['id'],
                'telegram_id' => $user['telegram_id']
            ]);
            
            $leadData = $this->prepareLeidData($text, $user, $chatId);
            Logger::debug("Данные лида подготовлены", $leadData);
            
            $crmResult = $this->crm->createLead($leadData);
            
            if ($crmResult && isset($crmResult['id'])) {
                $this->db->createActiveRequest($user['id'], $crmResult['id']);
                
                Logger::info("Лид успешно создан", [
                    'lead_id' => $crmResult['id'],
                    'user_id' => $user['id'],
                    'telegram_id' => $telegramUser['id']
                ]);
                
                return [
                    'success' => true,
                    'lead_id' => $crmResult['id'],
                    'user' => $user,
                    'crm_result' => $crmResult
                ];
            } else {
                Logger::error("CRM вернул неожиданный результат", ['result' => $crmResult]);
                throw new Exception("CRM не вернул ID лида");
            }
            
        } catch (Exception $e) {
            Logger::error("Ошибка создания лида", [
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'telegram_id' => $telegramUser['id']
            ]);
            throw $e;
        }
    }
    
    public function closeRequest($userId, $requestId) {
        Logger::info("Закрытие обращения", [
            'telegram_id' => $userId,
            'request_id' => $requestId
        ]);
        
        $user = $this->db->getUserByTelegramId($userId);
        if (!$user) {
            Logger::error("Пользователь не найден при закрытии обращения", ['telegram_id' => $userId]);
            return false;
        }
        
        $result = $this->db->closeActiveRequest($user['id'], $requestId);
        
        Logger::info("Результат закрытия обращения", [
            'success' => $result,
            'user_id' => $user['id'],
            'request_id' => $requestId
        ]);
        
        return $result;
    }
    
    private function prepareLeidData($text, $user, $chatId) {
        return [
            'name' => $this->getUserDisplayName($user),
            'telegram' => '@' . ($user['username'] ?? $user['telegram_id']),
            'text' => $text,
            'manager_id' => $this->config['default_manager_id'] ?? null,
            'office_id' => $this->config['default_office_id'] ?? null,
            'status_id' => $this->config['default_status_id'] ?? null,
            'source' => 'Telegram Bot',
            'note' => $this->buildNoteText($user, $chatId),
            'client_note' => "Telegram: {$user['first_name']} {$user['last_name']}"
        ];
    }
    
    private function buildNoteText($user, $chatId) {
        return "Обращение из Telegram Bot\n" .
               "User ID: {$user['telegram_id']}\n" .
               "Chat ID: {$chatId}\n" .
               "Username: @{$user['username']}\n" .
               "First Name: {$user['first_name']}\n" .
               "Last Name: {$user['last_name']}\n" .
               "Создан: " . date('Y-m-d H:i:s');
    }
    
    private function getUserDisplayName($user) {
        $name = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
        return $name ?: ($user['username'] ? '@' . $user['username'] : 'Пользователь');
    }
}
