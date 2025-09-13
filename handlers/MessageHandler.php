<?php
class MessageHandler {
    private $bot;
    private $leadService;
    private $commentService;
    private $db;
    
    public function __construct($bot, $leadService, $commentService, $db) {
        $this->bot = $bot;
        $this->leadService = $leadService;
        $this->commentService = $commentService;
        $this->db = $db;
    }
    
    public function handleTextMessage($message, $chatId, $userId, $userName) {
        $text = $message['text'];
        
        Logger::info("Обработка текстового сообщения", [
            'chat_id' => $chatId,
            'user_id' => $userId,
            'text_length' => strlen($text)
        ]);
        
        try {
            $activeRequest = $this->leadService->getActiveRequest($userId);
            
            if ($activeRequest) {
                // Добавляем комментарий к существующей заявке
                $this->commentService->addComment($activeRequest['crm_request_id'], $text, $userName);
                
                // Сохраняем синхронизацию сообщения
                $user = $this->db->getUserByTelegramId($userId);
                $this->db->saveMessageSync($message['message_id'], $activeRequest['crm_request_id'], $user['id'], 'to_crm');
                
                $keyboard = [
                    'inline_keyboard' => [
                        [
                            ['text' => '✅ Завершить обращение', 'callback_data' => 'close_request_' . $activeRequest['crm_request_id']],
                            ['text' => '👤 Связаться с менеджером', 'callback_data' => 'call_manager_' . $activeRequest['crm_request_id']]
                        ]
                    ]
                ];
                
                $this->bot->sendMessage($chatId, 
                    "✅ Сообщение добавлено к заявке #{$activeRequest['crm_request_id']}\n\n" .
                    "💬 <b>Ваше сообщение:</b>\n{$text}\n\n" .
                    "📞 Менеджер получит уведомление и сможет ответить вам.",
                    $keyboard
                );
                
            } else {
                // Создаем новый лид
                $telegramUser = [
                    'id' => $userId,
                    'first_name' => $message['from']['first_name'] ?? '',
                    'last_name' => $message['from']['last_name'] ?? '',
                    'username' => $message['from']['username'] ?? ''
                ];
                
                $leadResult = $this->leadService->createLead($text, $telegramUser, $chatId);
                
                if ($leadResult['success']) {
                    // Сохраняем синхронизацию сообщения
                    $this->db->saveMessageSync($message['message_id'], $leadResult['lead_id'], $leadResult['user']['id'], 'to_crm');
                    
                    $keyboard = [
                        'inline_keyboard' => [
                            [
                                ['text' => '✅ Завершить обращение', 'callback_data' => 'close_request_' . $leadResult['lead_id']],
                                ['text' => '📎 Прикрепить файл', 'callback_data' => 'attach_file_' . $leadResult['lead_id']]
                            ],
                            [
                                ['text' => '👤 Связаться с менеджером', 'callback_data' => 'call_manager_' . $leadResult['lead_id']],
                                ['text' => '📋 Статус заявки', 'callback_data' => 'request_status_' . $leadResult['lead_id']]
                            ]
                        ]
                    ];
                    
                    $this->bot->sendMessage($chatId,
                        "✅ Создано новое обращение #{$leadResult['lead_id']}\n\n" .
                        "💬 <b>Ваше сообщение:</b>\n{$text}\n\n" .
                        "👤 Менеджер получил уведомление и скоро свяжется с вами.\n" .
                        "📋 Можете продолжить переписку или прикрепить файлы к этому обращению.",
                        $keyboard
                    );
                }
            }
            
        } catch (Exception $e) {
            Logger::error("Ошибка обработки текстового сообщения", [
                'error' => $e->getMessage(),
                'chat_id' => $chatId,
                'user_id' => $userId
            ]);
            
            $this->bot->sendMessage($chatId, 
                "❌ Ошибка при обработке сообщения: " . $e->getMessage()
            );
        }
    }
}