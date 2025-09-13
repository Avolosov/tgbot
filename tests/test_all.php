<?php
require_once '../bootstrap.php';

echo "🚀 Запуск тестов с bootstrap.php...\n\n";

// Инициализация
$config = $GLOBALS['config'];
Logger::init($config['log_directory']);

echo "✅ Bootstrap загружен\n";
echo "✅ Logger инициализирован\n\n";

// Тест 1: Logger
echo "🔍 Тест 1: Логирование\n";
Logger::info("Тестовое сообщение", ['test' => true]);
Logger::error("Тестовая ошибка", ['error_code' => 123]);
echo "✅ Логи записаны\n\n";

// Тест 2: LeadService 
echo "🔍 Тест 2: LeadService\n";
try {
    $crm = new UOnAPI($config['uon_api_key']);
    $db = new DatabaseManager($config['database']);
    $leadService = new LeadService($crm, $db, $config);
    
    echo "✅ LeadService создан\n";
    
    $result = $leadService->getActiveRequest(999999);
    echo "✅ getActiveRequest выполнен: " . ($result ? "найдено" : "не найдено") . "\n";
    
} catch (Exception $e) {
    echo "❌ Ошибка LeadService: " . $e->getMessage() . "\n";
}

echo "\n🔍 Тест 3: CommentService\n";
try {
    $commentService = new CommentService($crm);
    echo "✅ CommentService создан\n";
    
    $result = $commentService->addComment(20667, "Тестовый комментарий", "Тестер");
    echo "✅ addComment выполнен\n";
    
} catch (Exception $e) {
    echo "❌ Ошибка CommentService: " . $e->getMessage() . "\n";
}

echo "\n🎉 Все тесты завершены!\n";
echo "📋 Проверьте логи в директории logs/\n";
