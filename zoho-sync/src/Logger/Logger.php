<?php
/**
 * Logger Class
 */

namespace ZohoSync\Logger;

use Exception;

class Logger
{
    private $logFile;
    private $logLevel;
    private $maxSize;
    private $maxFiles;

    public function __construct($logFile, $logLevel = 'INFO', $maxSize = '10MB', $maxFiles = 5)
    {
        $this->logFile = $logFile;
        $this->logLevel = $logLevel;
        $this->maxSize = $this->parseSize($maxSize);
        $this->maxFiles = $maxFiles;
        
        // Create log directory if it doesn't exist
        $logDir = dirname($this->logFile);
        if (!is_dir($logDir)) {
            mkdir($logDir, 0755, true);
        }
    }

    public function debug($message, $context = [])
    {
        $this->log('DEBUG', $message, $context);
    }

    public function info($message, $context = [])
    {
        $this->log('INFO', $message, $context);
    }

    public function warning($message, $context = [])
    {
        $this->log('WARNING', $message, $context);
    }

    public function error($message, $context = [])
    {
        $this->log('ERROR', $message, $context);
    }

    public function log($level, $message, $context = [])
    {
        $levels = ['DEBUG' => 0, 'INFO' => 1, 'WARNING' => 2, 'ERROR' => 3];
        $currentLevel = $levels[$this->logLevel] ?? 1;
        $messageLevel = $levels[$level] ?? 1;

        if ($messageLevel >= $currentLevel) {
            $timestamp = date('Y-m-d H:i:s');
            $contextStr = !empty($context) ? ' ' . json_encode($context) : '';
            $logEntry = "[$timestamp] [$level] $message$contextStr" . PHP_EOL;
            
            file_put_contents($this->logFile, $logEntry, FILE_APPEND | LOCK_EX);
            
            // Rotate log if it exceeds max size
            $this->rotateLogIfNeeded();
        }
    }

    private function rotateLogIfNeeded()
    {
        if (file_exists($this->logFile) && filesize($this->logFile) > $this->maxSize) {
            $this->rotateLog();
        }
    }

    private function rotateLog()
    {
        // Rotate existing log files
        for ($i = $this->maxFiles - 1; $i > 0; $i--) {
            $oldFile = $this->logFile . '.' . $i;
            $newFile = $this->logFile . '.' . ($i + 1);
            
            if (file_exists($oldFile)) {
                if ($i === $this->maxFiles - 1) {
                    unlink($oldFile); // Delete oldest log
                } else {
                    rename($oldFile, $newFile);
                }
            }
        }
        
        // Move current log to .1
        if (file_exists($this->logFile)) {
            rename($this->logFile, $this->logFile . '.1');
        }
    }

    private function parseSize($size)
    {
        $units = ['B' => 1, 'KB' => 1024, 'MB' => 1024 * 1024, 'GB' => 1024 * 1024 * 1024];
        $size = strtoupper(trim($size));
        
        foreach ($units as $unit => $multiplier) {
            if (strpos($size, $unit) !== false) {
                $number = (float) str_replace($unit, '', $size);
                return $number * $multiplier;
            }
        }
        
        return 10 * 1024 * 1024; // Default 10MB
    }

    public function getLogFile()
    {
        return $this->logFile;
    }

    public function setLogLevel($level)
    {
        $this->logLevel = $level;
    }

    public function getLogLevel()
    {
        return $this->logLevel;
    }
}


