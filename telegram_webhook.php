<?php
// Подключаем автозагрузчик
require_once 'bootstrap.php';

class TelegramWebhookHandler {
    private $bot;
    private $crm;
    private $db;
    private $config;
    
    // Сервисы
    private $leadService;
    private $commentService;
    private $fileService;
    private $messageHandler;
    
    public function __construct() {
        // Получаем конфигурацию
        $this->config = $GLOBALS['config'];
        
        // Инициализируем логгер
        Logger::init($this->config['log_directory']);
        
        // Инициализируем основные классы
        $this->bot = new TelegramBot($this->config['telegram_bot_token']);
        $this->crm = new UOnAPI($this->config['uon_api_key']);
        $this->db = new DatabaseManager($this->config['database']);
        
        // Инициализируем сервисы
        $this->leadService = new LeadService($this->crm, $this->db, $this->config);
        $this->commentService = new CommentService($this->crm);
        $this->fileService = new FileService($this->bot, $this->config);
        $this->messageHandler = new MessageHandler($this->bot, $this->leadService, $this->commentService, $this->db);
        
        Logger::info("Webhook handler инициализирован");
    }
    
    public function handleWebhook() {
        $input = file_get_contents('php://input');
        $update = json_decode($input, true);
        
        if (!$update) {
            Logger::error("Получен некорректный JSON", ['input' => $input]);
            return;
        }
        
        Logger::debug("Получен webhook", $update);
        
        try {
            if (isset($update['message'])) {
                $this->handleMessage($update['message']);
            } elseif (isset($update['callback_query'])) {
                $this->handleCallbackQuery($update['callback_query']);
            } else {
                Logger::debug("Неизвестный тип обновления", $update);
            }
        } catch (Exception $e) {
            Logger::error("Критическая ошибка в webhook", [
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            
            // Пытаемся отправить сообщение об ошибке пользователю
            if (isset($update['message']['chat']['id'])) {
                $this->bot->sendMessage(
                    $update['message']['chat']['id'],
                    '❌ Произошла ошибка при обработке сообщения. Попробуйте позже.'
                );
            }
        }
    }
    
    private function handleMessage($message) {
        $chatId = $message['chat']['id'];
        $userId = $message['from']['id'];
        $userName = $this->getUserName($message['from']);
        
        Logger::info("Обработка сообщения", [
            'chat_id' => $chatId,
            'user_id' => $userId,
            'user_name' => $userName,
            'message_type' => $this->getMessageType($message)
        ]);
        
        // Обработка команд
        if (isset($message['text']) && strpos($message['text'], '/') === 0) {
            $this->handleCommand($message['text'], $chatId, $userId);
            return;
        }
        
        // Обработка текстовых сообщений
        if (isset($message['text'])) {
            $this->messageHandler->handleTextMessage($message, $chatId, $userId, $userName);
            return;
        }
        
        // Обработка медиафайлов
        if ($this->isMediaMessage($message)) {
            $this->handleMediaMessage($message, $chatId, $userId, $userName);
            return;
        }
        
        // Неподдерживаемый тип сообщения
        Logger::debug("Неподдерживаемый тип сообщения", $message);
        $this->bot->sendMessage($chatId, 
            "ℹ️ Этот тип сообщения не поддерживается. Отправьте текст или файл."
        );
    }
    
    private function handleMediaMessage($message, $chatId, $userId, $userName) {
        Logger::info("Обработка медиафайла", [
            'chat_id' => $chatId,
            'user_id' => $userId,
            'media_type' => $this->getMessageType($message)
        ]);
        
        try {
            // Получаем активное обращение или создаем новое
            $activeRequest = $this->leadService->getActiveRequest($userId);
            
            if (!$activeRequest) {
                // Создаем новый лид для файла
                $caption = $message['caption'] ?? 'Прикрепленный файл';
                
                $telegramUser = [
                    'id' => $userId,
                    'first_name' => $message['from']['first_name'] ?? '',
                    'last_name' => $message['from']['last_name'] ?? '',
                    'username' => $message['from']['username'] ?? ''
                ];
                
                $leadResult = $this->leadService->createLead($caption, $telegramUser, $chatId);
                
                if ($leadResult['success']) {
                    $activeRequest = ['crm_request_id' => $leadResult['lead_id']];
                } else {
                    throw new Exception("Не удалось создать лид для файла");
                }
            }
            
            // Обрабатываем файл
            $fileResult = $this->fileService->processMediaFile($message);
            
            // Добавляем комментарий о файле в CRM
            $this->commentService->addFileComment(
                $activeRequest['crm_request_id'],
                $fileResult['file_name'],
                $fileResult['public_url'],
                $fileResult['size'],
                $message['caption'] ?? null
            );
            
            // Пытаемся загрузить файл в CRM (если API поддерживает)
            try {
                $this->crm->uploadFile(
                    $activeRequest['crm_request_id'],
                    $fileResult['local_path'],
                    $fileResult['file_name']
                );
                Logger::info("Файл загружен в CRM", ['request_id' => $activeRequest['crm_request_id']]);
            } catch (Exception $e) {
                Logger::error("Не удалось загрузить файл в CRM", ['error' => $e->getMessage()]);
                // Продолжаем работу - файл все равно доступен по ссылке
            }
            
            // Отправляем подтверждение пользователю
            $keyboard = [
                'inline_keyboard' => [
                    [
                        ['text' => '👀 Открыть файл', 'url' => $fileResult['public_url']],
                        ['text' => '✅ Завершить обращение', 'callback_data' => 'close_request_' . $activeRequest['crm_request_id']]
                    ]
                ]
            ];
            
            $this->bot->sendMessage($chatId,
                "✅ Файл успешно прикреплен к заявке #{$activeRequest['crm_request_id']}\n\n" .
                "📁 <b>Файл:</b> {$fileResult['file_name']}\n" .
                "📏 <b>Размер:</b> " . $this->formatFileSize($fileResult['size']) . "\n" .
                "🔗 <b>Ссылка:</b> {$fileResult['public_url']}",
                $keyboard
            );
            
        } catch (Exception $e) {
            Logger::error("Ошибка обработки медиафайла", [
                'error' => $e->getMessage(),
                'chat_id' => $chatId,
                'user_id' => $userId
            ]);
            
            $this->bot->sendMessage($chatId, 
                "❌ Ошибка при обработке файла: " . $e->getMessage() . "\n\n" .
                "Попробуйте отправить файл еще раз или обратитесь к менеджеру."
            );
        }
    }
    
    private function handleCommand($command, $chatId, $userId) {
        Logger::info("Обработка команды", [
            'command' => $command,
            'chat_id' => $chatId,
            'user_id' => $userId
        ]);
        
        switch ($command) {
            case '/start':
                $this->sendWelcomeMessage($chatId);
                break;
                
            case '/help':
                $this->sendHelpMessage($chatId);
                break;
                
            case '/status':
                $this->sendUserStatus($chatId, $userId);
                break;
                
            case '/close':
                $this->closeActiveRequest($chatId, $userId);
                break;
                
            default:
                $this->bot->sendMessage($chatId, 
                    "❓ Неизвестная команда. Используйте /help для получения справки."
                );
        }
    }
    
    private function handleCallbackQuery($callbackQuery) {
        $chatId = $callbackQuery['message']['chat']['id'];
        $userId = $callbackQuery['from']['id'];
        $data = $callbackQuery['data'];
        
        Logger::info("Обработка callback", [
            'data' => $data,
            'chat_id' => $chatId,
            'user_id' => $userId
        ]);
        
        try {
            if (strpos($data, 'close_request_') === 0) {
                $requestId = str_replace('close_request_', '', $data);
                $this->closeUserRequest($chatId, $userId, $requestId);
                
            } elseif (strpos($data, 'attach_file_') === 0) {
                $this->bot->sendMessage($chatId, 
                    "📎 Отправьте файл, который хотите прикрепить к заявке"
                );
                
            } elseif (strpos($data, 'call_manager_') === 0) {
                $requestId = str_replace('call_manager_', '', $data);
                $this->requestManagerCall($chatId, $userId, $requestId);
                
            } elseif (strpos($data, 'request_status_') === 0) {
                $requestId = str_replace('request_status_', '', $data);
                $this->showRequestStatus($chatId, $userId, $requestId);
            }
            
        } catch (Exception $e) {
            Logger::error("Ошибка обработки callback", [
                'error' => $e->getMessage(),
                'data' => $data
            ]);
            
            $this->bot->sendMessage($chatId, 
                "❌ Произошла ошибка при обработке действия."
            );
        }
        
        // Подтверждаем callback
        $this->bot->answerCallbackQuery($callbackQuery['id']);
    }
    
    private function requestManagerCall($chatId, $userId, $requestId) {
        try {
            $user = $this->db->getUserByTelegramId($userId);
            
            if ($user) {
                $this->commentService->addCallRequestComment($requestId, $user);
            }
            
            $this->bot->sendMessage($chatId,
                "📞 Запрос на связь отправлен менеджеру!\n\n" .
                "⏰ Менеджер свяжется с вами в ближайшее время."
            );
            
        } catch (Exception $e) {
            Logger::error("Ошибка запроса звонка", ['error' => $e->getMessage()]);
            $this->bot->sendMessage($chatId, 
                "❌ Ошибка при отправке запроса: " . $e->getMessage()
            );
        }
    }
    
    private function showRequestStatus($chatId, $userId, $requestId) {
        $this->bot->sendMessage($chatId,
            "📋 <b>Статус заявки #{$requestId}</b>\n\n" .
            "🏷 <b>Статус:</b> В обработке\n" .
            "👤 <b>Менеджер:</b> Назначен\n" .
            "📅 <b>Создана:</b> " . date('d.m.Y H:i') . "\n\n" .
            "💬 Можете продолжить переписку - менеджер получит все сообщения."
        );
    }
    
    private function closeUserRequest($chatId, $userId, $requestId) {
        try {
            $result = $this->leadService->closeRequest($userId, $requestId);
            
            if ($result) {
                $this->bot->sendMessage($chatId, 
                    "✅ Обращение #{$requestId} завершено. Спасибо за обращение!\n\n" .
                    "📝 Для создания нового обращения просто отправьте сообщение."
                );
            } else {
                $this->bot->sendMessage($chatId, 
                    "❌ Не удалось закрыть обращение. Попробуйте позже."
                );
            }
        } catch (Exception $e) {
            Logger::error("Ошибка закрытия обращения", ['error' => $e->getMessage()]);
            $this->bot->sendMessage($chatId, 
                "❌ Ошибка при закрытии обращения: " . $e->getMessage()
            );
        }
    }
    
    private function closeActiveRequest($chatId, $userId) {
        $activeRequest = $this->leadService->getActiveRequest($userId);
        
        if ($activeRequest) {
            $this->closeUserRequest($chatId, $userId, $activeRequest['crm_request_id']);
        } else {
            $this->bot->sendMessage($chatId, 
                "📋 У вас нет активных обращений для закрытия."
            );
        }
    }
    
    private function sendWelcomeMessage($chatId) {
        $message = "👋 Добро пожаловать!\n\n";
        $message .= "Я бот для связи с нашей CRM системой.\n";
        $message .= "Просто отправьте сообщение, и я создам обращение.\n\n";
        $message .= "📎 Также вы можете прикреплять файлы к обращениям.\n\n";
        $message .= "Используйте /help для получения справки.";
        
        $this->bot->sendMessage($chatId, $message);
    }
    
    private function sendHelpMessage($chatId) {
        $message = "📋 <b>Доступные команды:</b>\n\n";
        $message .= "/start - Приветствие\n";
        $message .= "/help - Эта справка\n";
        $message .= "/status - Статус активных обращений\n";
        $message .= "/close - Закрыть активное обращение\n\n";
        $message .= "💬 Просто отправьте сообщение для создания обращения\n";
        $message .= "📎 Прикрепляйте файлы для добавления к обращению";
        
        $this->bot->sendMessage($chatId, $message);
    }
    
    private function sendUserStatus($chatId, $userId) {
        $activeRequest = $this->leadService->getActiveRequest($userId);
        
        if ($activeRequest) {
            $message = "📋 У вас есть активное обращение:\n\n";
            $message .= "🆔 Номер: #{$activeRequest['crm_request_id']}\n";
            $message .= "📅 Создано: " . date('d.m.Y H:i', strtotime($activeRequest['created_at']));
            
            $keyboard = [
                'inline_keyboard' => [
                    [['text' => '✅ Завершить', 'callback_data' => 'close_request_' . $activeRequest['crm_request_id']]]
                ]
            ];
            
            $this->bot->sendMessage($chatId, $message, $keyboard);
        } else {
            $this->bot->sendMessage($chatId, 
                "📋 У вас нет активных обращений.\n\n" .
                "Отправьте сообщение для создания нового обращения."
            );
        }
    }
    
    // Вспомогательные методы
    private function isMediaMessage($message) {
        return isset($message['document']) || isset($message['photo']) || 
               isset($message['video']) || isset($message['audio']) ||
               isset($message['voice']) || isset($message['video_note']);
    }
    
    private function getMessageType($message) {
        if (isset($message['text'])) return 'text';
        if (isset($message['document'])) return 'document';
        if (isset($message['photo'])) return 'photo';
        if (isset($message['video'])) return 'video';
        if (isset($message['audio'])) return 'audio';
        if (isset($message['voice'])) return 'voice';
        if (isset($message['video_note'])) return 'video_note';
        return 'unknown';
    }
    
    private function getUserName($from) {
        $name = '';
        if (isset($from['first_name'])) {
            $name .= $from['first_name'];
        }
        if (isset($from['last_name'])) {
            $name .= ' ' . $from['last_name'];
        }
        if (!$name && isset($from['username'])) {
            $name = '@' . $from['username'];
        }
        
        return $name ?: 'Пользователь';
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

// Запускаем обработчик
try {
    $handler = new TelegramWebhookHandler();
    $handler->handleWebhook();
} catch (Exception $e) {
    error_log("FATAL ERROR in telegram_webhook.php: " . $e->getMessage());
    
    // Логируем в файл если возможно
    if (defined('BASE_DIR')) {
        $logDir = BASE_DIR . '/logs';
        if (!is_dir($logDir)) mkdir($logDir, 0755, true);
        file_put_contents($logDir . '/fatal_errors.log', 
            date('Y-m-d H:i:s') . " FATAL: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine() . "\n", 
            FILE_APPEND | LOCK_EX
        );
    }
}
