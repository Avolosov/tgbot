<?php
class FileService {
    private $bot;
    private $config;
    
    public function __construct($bot, $config) {
        $this->bot = $bot;
        $this->config = $config;
    }
    
    public function processMediaFile($message) {
        Logger::info("Начинаем обработку медиафайла");
        
        $fileInfo = $this->extractFileInfo($message);
        if (!$fileInfo) {
            throw new Exception("Не удалось получить информацию о файле");
        }
        
        Logger::debug("Информация о файле", $fileInfo);
        
        // Получаем файл из Telegram
        $telegramFileInfo = $this->bot->getFile($fileInfo['file_id']);
        $fileSize = $telegramFileInfo['file_size'] ?? $fileInfo['file_size'] ?? 0;
        
        // Проверяем размер
        if ($fileSize > 20 * 1024 * 1024) {
            throw new Exception("Файл слишком большой (максимум 20MB)");
        }
        
        // Формируем путь сохранения
        $fileName = $this->sanitizeFileName($fileInfo['file_name']);
        $uniqueFileName = time() . '_' . rand(1000, 9999) . '_' . $fileName;
        $savePath = $this->getUploadsDir() . '/' . $uniqueFileName;
        
        Logger::debug("Пути файла", [
            'original_name' => $fileInfo['file_name'],
            'clean_name' => $fileName,
            'unique_name' => $uniqueFileName,
            'save_path' => $savePath
        ]);
        
        // Скачиваем файл
        $this->downloadFile($telegramFileInfo['file_path'], $savePath, $fileSize);
        
        // Создаем публичную ссылку
        $publicUrl = $this->createPublicUrl($uniqueFileName);
        
        $result = [
            'local_path' => $savePath,
            'public_url' => $publicUrl,
            'file_name' => $fileName,
            'unique_name' => $uniqueFileName,
            'size' => filesize($savePath),
            'mime_type' => $fileInfo['mime_type']
        ];
        
        Logger::info("Файл успешно обработан", $result);
        
        return $result;
    }
    
    private function downloadFile($filePath, $savePath, $fileSize) {
        try {
            $this->bot->downloadFile($filePath, $savePath);
        } catch (Exception $e) {
            // Пробуем альтернативный метод для небольших файлов
            if ($fileSize <= 10 * 1024 * 1024) {
                Logger::debug("Пробуем альтернативный метод загрузки");
                $this->bot->downloadFileSimple($filePath, $savePath);
            } else {
                throw $e;
            }
        }
        
        // Проверяем результат
        if (!file_exists($savePath) || filesize($savePath) === 0) {
            throw new Exception("Файл не был сохранен корректно");
        }
    }
    
    private function extractFileInfo($message) {
        if (isset($message['document'])) {
            return [
                'file_id' => $message['document']['file_id'],
                'file_name' => $message['document']['file_name'] ?? 'document',
                'file_size' => $message['document']['file_size'] ?? 0,
                'mime_type' => $message['document']['mime_type'] ?? 'application/octet-stream'
            ];
        } elseif (isset($message['photo'])) {
            $photo = end($message['photo']);
            return [
                'file_id' => $photo['file_id'],
                'file_name' => 'photo_' . time() . '.jpg',
                'file_size' => $photo['file_size'] ?? 0,
                'mime_type' => 'image/jpeg'
            ];
        } elseif (isset($message['video'])) {
            return [
                'file_id' => $message['video']['file_id'],
                'file_name' => 'video_' . time() . '.mp4',
                'file_size' => $message['video']['file_size'] ?? 0,
                'mime_type' => $message['video']['mime_type'] ?? 'video/mp4'
            ];
        } elseif (isset($message['audio'])) {
            return [
                'file_id' => $message['audio']['file_id'],
                'file_name' => $message['audio']['file_name'] ?? 'audio_' . time() . '.mp3',
                'file_size' => $message['audio']['file_size'] ?? 0,
                'mime_type' => $message['audio']['mime_type'] ?? 'audio/mpeg'
            ];
        } elseif (isset($message['voice'])) {
            return [
                'file_id' => $message['voice']['file_id'],
                'file_name' => 'voice_' . time() . '.ogg',
                'file_size' => $message['voice']['file_size'] ?? 0,
                'mime_type' => 'audio/ogg'
            ];
        } elseif (isset($message['video_note'])) {
            return [
                'file_id' => $message['video_note']['file_id'],
                'file_name' => 'video_note_' . time() . '.mp4',
                'file_size' => $message['video_note']['file_size'] ?? 0,
                'mime_type' => 'video/mp4'
            ];
        }
        
        return null;
    }
    
    private function sanitizeFileName($fileName) {
        if (empty($fileName)) return 'file';
        
        $fileName = preg_replace('/[^\w\-_\.\s]/', '_', $fileName);
        $fileName = str_replace(' ', '_', $fileName);
        $fileName = preg_replace('/[_\.]{2,}/', '_', $fileName);
        $fileName = trim($fileName, '_.');
        
        if (empty($fileName)) return 'file';
        
        if (strlen($fileName) > 50) {
            $extension = pathinfo($fileName, PATHINFO_EXTENSION);
            $name = pathinfo($fileName, PATHINFO_FILENAME);
            $fileName = substr($name, 0, 40);
            if ($extension) $fileName .= '.' . $extension;
        }
        
        return $fileName;
    }
    
    private function getUploadsDir() {
        $dir = $this->config['files_directory'] ?? './uploads';
        
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        
        return rtrim($dir, '/\\');
    }
    
    private function createPublicUrl($fileName) {
        $baseUrl = rtrim($this->config['base_url'] ?? '', '/');
        return $baseUrl . '/uploads/' . $fileName;
    }
}