<?php
class Logger {
    private static $logDir;
    
    public static function init($logDirectory) {
        self::$logDir = $logDirectory;
        if (!is_dir(self::$logDir)) {
            mkdir(self::$logDir, 0755, true);
        }
    }
    
    public static function info($message, $context = []) {
        self::writeLog('INFO', $message, $context);
    }
    
    public static function error($message, $context = []) {
        self::writeLog('ERROR', $message, $context);
    }
    
    public static function debug($message, $context = []) {
        self::writeLog('DEBUG', $message, $context);
    }
    
    public static function apiRequest($method, $url, $data = []) {
        self::writeLog('API_REQUEST', "[$method] $url", $data);
    }
    
    public static function apiResponse($method, $response) {
        self::writeLog('API_RESPONSE', "[$method]", $response);
    }
    
    private static function writeLog($level, $message, $context = []) {
        if (!self::$logDir) return;
        
        $timestamp = date('Y-m-d H:i:s');
        $logEntry = "[$timestamp] [$level] $message";
        
        if (!empty($context)) {
            $logEntry .= ' | Context: ' . json_encode($context, JSON_UNESCAPED_UNICODE);
        }
        
        $logEntry .= "\n";
        
        $logFile = self::$logDir . '/' . strtolower($level) . '.log';
        file_put_contents($logFile, $logEntry, FILE_APPEND | LOCK_EX);
        
        if ($level === 'ERROR') {
            error_log("TelegramBot ERROR: $message");
        }
    }
}
