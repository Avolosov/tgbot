<?php

class TelegramBot {
    private $botToken;
    private $baseUrl;
    
    public function __construct($botToken) {
        $this->botToken = $botToken;
        $this->baseUrl = "https://api.telegram.org/bot" . $botToken . "/";
    }
    
    public function sendMessage($chatId, $text, $replyMarkup = null) {
        $data = [
            'chat_id' => $chatId,
            'text' => $text,
            'parse_mode' => 'HTML'
        ];
        
        if ($replyMarkup) {
            $data['reply_markup'] = json_encode($replyMarkup);
        }
        
        return $this->makeRequest('sendMessage', $data);
    }
    
    public function getFile($fileId) {
        return $this->makeRequest('getFile', ['file_id' => $fileId]);
    }
    
    public function downloadFile($filePath, $savePath) {
        try {
            $fileUrl = "https://api.telegram.org/file/bot" . $this->botToken . "/" . $filePath;
            
            // Создаем директорию если её нет
            $directory = dirname($savePath);
            if (!is_dir($directory)) {
                mkdir($directory, 0755, true);
            }
            
            // Открываем файл для записи
            $fp = fopen($savePath, 'w+');
            if (!$fp) {
                throw new Exception("Не удалось создать файл: " . $savePath);
            }
            
            // Инициализируем CURL
            $ch = curl_init();
            
            // Устанавливаем опции CURL
            curl_setopt_array($ch, [
                CURLOPT_URL => $fileUrl,
                CURLOPT_FILE => $fp,                    // Записываем прямо в файл
                CURLOPT_FOLLOWLOCATION => true,         // Следуем редиректам
                CURLOPT_TIMEOUT => 300,                 // Увеличенный timeout для больших файлов
                CURLOPT_CONNECTTIMEOUT => 30,           // Timeout соединения
                CURLOPT_SSL_VERIFYPEER => true,         // Проверяем SSL
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_USERAGENT => 'TelegramBot/1.0', // User Agent
                CURLOPT_MAXREDIRS => 5,                 // Максимум редиректов
                CURLOPT_BUFFERSIZE => 8192,             // Размер буфера
                CURLOPT_NOPROGRESS => false,            // Включаем прогресс
                CURLOPT_PROGRESSFUNCTION => function($resource, $download_size, $downloaded, $upload_size, $uploaded) {
                    // Callback для прогресса - простая проверка
                    if ($download_size > 0) {
                        $percent = round(($downloaded / $download_size) * 100, 2);
                        error_log("Загружено: {$percent}%");
                    }
                    return 0; // Возвращаем 0 для продолжения загрузки
                }
            ]);
            
            // Выполняем запрос
            $result = curl_exec($ch);
            
            // Проверяем на ошибки
            if ($result === false) {
                $error = curl_error($ch);
                $errno = curl_errno($ch);
                curl_close($ch);
                fclose($fp);
                unlink($savePath); // Удаляем неполный файл
                throw new Exception("CURL Error #{$errno}: {$error}");
            }
            
            // Проверяем HTTP код ответа
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($httpCode !== 200) {
                curl_close($ch);
                fclose($fp);
                unlink($savePath); // Удаляем неполный файл
                throw new Exception("HTTP Error: {$httpCode}");
            }
            
            // Получаем информацию о загрузке
            $downloadSize = curl_getinfo($ch, CURLINFO_SIZE_DOWNLOAD);
            
            curl_close($ch);
            fclose($fp);
            
            // Проверяем размер файла
            if ($downloadSize === 0 || !file_exists($savePath) || filesize($savePath) === 0) {
                if (file_exists($savePath)) {
                    unlink($savePath);
                }
                throw new Exception("Файл не был загружен или имеет нулевой размер");
            }
            
            error_log("Файл успешно загружен: {$savePath}, размер: " . filesize($savePath) . " байт");
            return true;
            
        } catch (Exception $e) {
            error_log("Ошибка загрузки файла: " . $e->getMessage());
            throw $e;
        }
    }
    
    // Альтернативный метод загрузки через file_get_contents (для небольших файлов)
    public function downloadFileSimple($filePath, $savePath) {
        try {
            $fileUrl = "https://api.telegram.org/file/bot" . $this->botToken . "/" . $filePath;
            
            // Создаем директорию если её нет
            $directory = dirname($savePath);
            if (!is_dir($directory)) {
                mkdir($directory, 0755, true);
            }
            
            // Создаем контекст для file_get_contents
            $context = stream_context_create([
                'http' => [
                    'timeout' => 60,
                    'user_agent' => 'TelegramBot/1.0'
                ]
            ]);
            
            // Загружаем файл
            $fileContent = file_get_contents($fileUrl, false, $context);
            
            if ($fileContent === false) {
                throw new Exception("Не удалось загрузить файл с URL: " . $fileUrl);
            }
            
            // Сохраняем файл
            $result = file_put_contents($savePath, $fileContent);
            
            if ($result === false) {
                throw new Exception("Не удалось сохранить файл: " . $savePath);
            }
            
            error_log("Файл успешно загружен (simple): {$savePath}, размер: " . strlen($fileContent) . " байт");
            return true;
            
        } catch (Exception $e) {
            error_log("Ошибка загрузки файла (simple): " . $e->getMessage());
            throw $e;
        }
    }
    
    public function answerCallbackQuery($callbackQueryId, $text = '', $showAlert = false) {
        $data = [
            'callback_query_id' => $callbackQueryId,
            'text' => $text,
            'show_alert' => $showAlert
        ];
        
        return $this->makeRequest('answerCallbackQuery', $data);
    }
    
    private function makeRequest($method, $data = []) {
        $url = $this->baseUrl . $method;
        
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($data),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/x-www-form-urlencoded'
            ]
        ]);
        
        $result = curl_exec($ch);
        
        if ($result === false) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new Exception("CURL Error: " . $error);
        }
        
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode !== 200) {
            throw new Exception("HTTP Error: " . $httpCode);
        }
        
        $decoded = json_decode($result, true);
        
        if (!$decoded['ok']) {
            throw new Exception("Telegram API Error: " . $decoded['description']);
        }
        
        return $decoded['result'];
    }
}
?>
