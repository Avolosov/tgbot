<?php
class CommentService {
    private $crm;
    
    public function __construct($crm) {
        $this->crm = $crm;
    }
    
    public function addComment($requestId, $text, $userName) {
        Logger::debug("Добавление комментария", [
            'request_id' => $requestId,
            'user_name' => $userName,
            'text_length' => strlen($text)
        ]);
        
        try {
            $commentData = [
                'r_id' => $requestId,
                'text' => "💬 {$userName}: {$text}",
                'action_type_id' => 1,
            ];
            
            $result = $this->crm->createComment($commentData);
            
            Logger::info("Комментарий добавлен", [
                'request_id' => $requestId,
                'success' => isset($result['success']) ? $result['success'] : true
            ]);
            
            return $result;
            
        } catch (Exception $e) {
            Logger::error("Ошибка добавления комментария", [
                'request_id' => $requestId,
                'error' => $e->getMessage(),
                'user_name' => $userName
            ]);
            
            return [
                'success' => false, 
                'error' => $e->getMessage(),
                'fallback' => true
            ];
        }
    }
    
    public function addSystemComment($requestId, $text) {
        return $this->addComment($requestId, $text, 'Система');
    }
    
    public function addFileComment($requestId, $fileName, $fileUrl, $fileSize, $caption = null) {
        $comment = "📎 Прикреплен файл: {$fileName}\n";
        $comment .= "🔗 Ссылка: {$fileUrl}\n";
        $comment .= "📏 Размер: " . $this->formatFileSize($fileSize);
        
        if ($caption) {
            $comment .= "\n💬 Комментарий: {$caption}";
        }
        
        return $this->addSystemComment($requestId, $comment);
    }
    
    private function formatFileSize($bytes) {
        if ($bytes >= 1024 * 1024 * 1024) {
            return round($bytes / (1024 * 1024 * 1024), 2) . ' GB';
        } elseif ($bytes >= 1024 * 1024) {
            return round($bytes / (1024 * 1024), 2) . ' MB';
        } elseif ($bytes >= 1024) {
            return round($bytes / 1024, 2) . ' KB';
        } else {
            return $bytes . ' B';
        }
    }
}
