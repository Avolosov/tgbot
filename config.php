<?php
return [
    // Настройки Telegram Bot
    'telegram_bot_token' => '299304223:AAHGJZnGQhkHebhWNHQmi67I9fCoVfcpu7w',
    
    // Настройки U-ON CRM API
'uon_api_key' => 'S1Kf6r1YMb7zpD6Co4Cu1757594575',
'uon_base_url' => 'https://api.u-on.ru/',
'uon_format' => 'json',

// Endpoints (без ключа!)
'uon_endpoints' => [
    'lead_create' => 'lead/create',
    'request_create' => 'request/create', 
    'file_create' => 'request-file/create',
    'action_create' => 'request-action/create'
],

    
    // ID источника "Telegram" в CRM (нужно создать в CRM)
    'telegram_source_id' => 25,
    
    // ID менеджера по умолчанию
    'default_manager_id' => 1,
    'default_office_id' => 1,   // ID офиса в U-ON  
'default_status_id' => 1,   // ID статуса лида
    
    // Директории для файлов и логов
    'files_directory' => __DIR__ . '/uploads',
    'log_directory' => __DIR__ . '/logs',
    
    // Базовый URL для доступа к файлам
    'base_url' => 'https://anexagency.online/tgbot/',
    
    // Chat ID администратора для уведомлений
    'admin_chat_id' => 'YOUR_ADMIN_CHAT_ID',
    
    // Настройки базы данных (для хранения связей пользователь-заявка)
    'database' => [
        'host' => 'localhost',
        'name' => 'tgbot',
        'user' => 'tgbot',
        'password' => 'Pyramisa2604@',
        'charset' => 'utf8mb4'
    ]
];
?>
