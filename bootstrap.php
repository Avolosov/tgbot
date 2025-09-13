<?php
// Базовая директория проекта
define('BASE_DIR', __DIR__);

// Автозагрузчик классов
spl_autoload_register(function ($className) {
    $paths = [
        BASE_DIR . '/classes/' . $className . '.php',
        BASE_DIR . '/services/' . $className . '.php',
        BASE_DIR . '/utils/' . $className . '.php',
        BASE_DIR . '/handlers/' . $className . '.php',
    ];
    
    foreach ($paths as $path) {
        if (file_exists($path)) {
            require_once $path;
            return;
        }
    }
});

// Подключаем конфигурацию
if (file_exists(BASE_DIR . '/config.php')) {
    $GLOBALS['config'] = require BASE_DIR . '/config.php';
}

// Инициализация основных объектов
if (isset($GLOBALS['config'])) {
    try {
        // Создаем UOnAPI
        $GLOBALS['uonApi'] = new UOnAPI($GLOBALS['config']['uon_api_key']);
        
        // Создаем DatabaseManager
        $GLOBALS['db'] = new DatabaseManager($GLOBALS['config']['database']);
        
        // Создаем TelegramBot
        $GLOBALS['bot'] = new TelegramBot($GLOBALS['config']['telegram_bot_token']);
        
        // Создаем сервисы с правильными зависимостями
        $GLOBALS['leadService'] = new LeadService($GLOBALS['uonApi'], $GLOBALS['db'], $GLOBALS['config']);
        $GLOBALS['commentService'] = new CommentService($GLOBALS['uonApi'], $GLOBALS['db'], $GLOBALS['config']);
        $GLOBALS['fileService'] = new FileService($GLOBALS['uonApi'], $GLOBALS['db'], $GLOBALS['config']);
        
        // Создаем MessageHandler с правильными параметрами
        $GLOBALS['messageHandler'] = new MessageHandler($GLOBALS['bot'], $GLOBALS['leadService'], $GLOBALS['commentService'], $GLOBALS['db']);
        
    } catch (Exception $e) {
        // Логируем ошибку инициализации
        error_log("Bootstrap error: " . $e->getMessage());
        if (class_exists('Logger')) {
            Logger::error("Ошибка инициализации bootstrap", ['error' => $e->getMessage()]);
        }
    }
}
?>
