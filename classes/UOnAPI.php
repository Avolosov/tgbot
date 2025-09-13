<?php

class UOnAPI {
    private $apiKey;
    private $baseUrl;
    
    public function __construct($apiKey) {
        $this->apiKey = $apiKey;
        $this->baseUrl = "https://api.u-on.ru/{$apiKey}";
    }
    
    /**
     * Создание лида/обращения в U-ON CRM
     * ВАЖНО: Одно из полей контакта ОБЯЗАТЕЛЬНО (телефон, email, telegram и т.д.)
     */
    public function createLead($leadData) {
        $url = $this->baseUrl . '/lead/create.json';
        
        // Парсим имя клиента
        $fullName = $leadData['name'] ?? '';
        $nameParts = explode(' ', trim($fullName), 3);
        $firstName = $nameParts[0] ?? '';
        $lastName = $nameParts[1] ?? '';
        $middleName = $nameParts[2] ?? '';
        
        $data = [
            // Основная информация о лиде
            'r_dat' => date('Y-m-d H:i:s'), // Дата создания
            'r_u_id' => $leadData['manager_id'] ?? null, // ID менеджера
            'r_cl_id' => $leadData['client_id'] ?? null, // ID клиента (если уже создан)
            'r_co_id' => $leadData['office_id'] ?? null, // ID офиса
            'status_id' => $leadData['status_id'] ?? null, // ID статуса
            'source' => $leadData['source'] ?? 'Telegram Bot', // Источник заявки
            'note' => $leadData['note'] ?? '', // Примечание к лиду
            
            // Информация о клиенте (ОБЯЗАТЕЛЬНО хотя бы одно поле контакта)
            'u_name' => $firstName,
            'u_surname' => $lastName,
            'u_sname' => $middleName,
            'u_phone' => $leadData['phone'] ?? '',
            'u_phone_mobile' => $leadData['phone_mobile'] ?? '',
            'u_email' => $leadData['email'] ?? '',
            'u_telegram' => $leadData['telegram'] ?? '', // ОБЯЗАТЕЛЬНОЕ для Telegram бота
            'u_note' => $leadData['client_note'] ?? '',
            
            // Пожелания клиента (опционально)
            'requirements_note' => $leadData['text'] ?? '', // Текст сообщения клиента
            'budget' => $leadData['budget'] ?? null,
            'tourist_count' => $leadData['adult_count'] ?? null,
            'tourist_child_count' => $leadData['child_count'] ?? null,
            
            // UTM метки (если нужны)
            'utm_source' => 'telegram',
            'utm_medium' => 'bot',
            'utm_campaign' => 'telegram_bot',
            
            // Настройки уведомлений
            'ignore_actions_and_reminders' => 0, // Создавать автоматические напоминания
            'ignore_tourist_notification' => 1, // НЕ уведомлять туриста (у него нет email)
            'ignore_manager_notification' => 0, // Уведомлять менеджера
        ];
        
        // Удаляем пустые значения (кроме важных полей)
        $data = array_filter($data, function($value, $key) {
            $keepEmpty = ['r_cl_id', 'status_id', 'r_u_id', 'r_co_id', 'budget', 'tourist_count'];
            return in_array($key, $keepEmpty) || !empty($value) || $value === 0;
        }, ARRAY_FILTER_USE_BOTH);
        
        $this->logApiRequest('createLead', $url, $data);
        
        return $this->makeRequest($url, $data);
    }
    
    /**
     * Создание клиента/туриста (опционально, если нужен отдельный клиент)
     */
    public function createClient($clientData) {
        $url = $this->baseUrl . '/user/create.json';
        
        // Парсим имя
        $fullName = $clientData['name'] ?? '';
        $nameParts = explode(' ', trim($fullName), 3);
        $firstName = $nameParts[0] ?? '';
        $lastName = $nameParts[1] ?? '';
        $middleName = $nameParts[2] ?? '';
        
        $data = [
            'u_type' => 1, // 1 - физ.лицо
            'u_name' => $firstName,
            'u_surname' => $lastName,
            'u_sname' => $middleName,
            'u_phone' => $clientData['phone'] ?? '',
            'u_email' => $clientData['email'] ?? '',
            'u_telegram' => $clientData['telegram'] ?? '',
            'u_note' => $clientData['note'] ?? '',
            'u_manager_id' => $clientData['manager_id'] ?? null,
            'u_office_id' => $clientData['office_id'] ?? null,
        ];
        
        // Удаляем пустые значения
        $data = array_filter($data, function($value, $key) {
            return !empty($value) || $value === 0 || in_array($key, ['u_manager_id', 'u_office_id']);
        }, ARRAY_FILTER_USE_BOTH);
        
        $this->logApiRequest('createClient', $url, $data);
        
        return $this->makeRequest($url, $data);
    }
    
    /**
     * Добавление комментария к заявке (нужно найти правильный endpoint)
     */
    public function createComment($commentData) {
        // Возможные варианты URL для комментариев:
        $url = $this->baseUrl . '/lead-action/create.json'; // или /request-action/create.json
        
        $data = [
            'r_id' => $commentData['r_id'], // ID лида
            'ra_text' => $commentData['text'], // Текст комментария
            'ra_type_id' => $commentData['action_type_id'] ?? 1, // Тип действия
            'ra_datetime' => date('Y-m-d H:i:s')
        ];
        
        $this->logApiRequest('createComment', $url, $data);
        
        return $this->makeRequest($url, $data);
    }
    
    /**
     * Загрузка файла к заявке
     */
    public function uploadFile($requestId, $filePath, $fileName = null) {
        $url = $this->baseUrl . '/lead-file/create.json'; // или /request-file/create.json
        
        if (!file_exists($filePath)) {
            throw new Exception("Файл не найден: " . $filePath);
        }
        
        $fileName = $fileName ?: basename($filePath);
        
        $data = [
            'r_id' => $requestId,
            'rf_name' => $fileName,
            'rf_file' => new CURLFile($filePath, mime_content_type($filePath), $fileName)
        ];
        
        $this->logApiRequest('uploadFile', $url, ['r_id' => $requestId, 'rf_name' => $fileName]);
        
        return $this->makeRequest($url, $data, true);
    }
    
    private function makeRequest($url, $data = [], $isMultipart = false, $method = 'POST') {
        $ch = curl_init();
        
        $curlOptions = [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => false,
        ];
        
        if ($method === 'POST') {
            $curlOptions[CURLOPT_POST] = true;
            
            if ($isMultipart) {
                $curlOptions[CURLOPT_POSTFIELDS] = $data;
            } else {
                $curlOptions[CURLOPT_POSTFIELDS] = http_build_query($data);
                $curlOptions[CURLOPT_HTTPHEADER] = ['Content-Type: application/x-www-form-urlencoded'];
            }
        }
        
        curl_setopt_array($ch, $curlOptions);
        
        $result = curl_exec($ch);
        
        if ($result === false) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new Exception("CURL Error: " . $error);
        }
        
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode !== 200) {
            throw new Exception("HTTP Error: " . $httpCode . ". Response: " . $result);
        }
        
        $decoded = json_decode($result, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception("JSON Error: " . json_last_error_msg() . ". Response: " . $result);
        }
        
        $this->logApiResponse($decoded);
        
        return $decoded;
    }
    
    private function logApiRequest($method, $url, $data) {
        $logEntry = [
            'timestamp' => date('Y-m-d H:i:s'),
            'method' => $method,
            'url' => $url,
            'data' => $data
        ];
        
        error_log("U-ON API REQUEST: " . json_encode($logEntry, JSON_UNESCAPED_UNICODE));
    }
    
    private function logApiResponse($response) {
        $logEntry = [
            'timestamp' => date('Y-m-d H:i:s'),
            'response' => $response
        ];
        
        error_log("U-ON API RESPONSE: " . json_encode($logEntry, JSON_UNESCAPED_UNICODE));
    }
}
?>
