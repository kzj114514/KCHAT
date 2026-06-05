<?php

class PerformanceLogger {
    private $logFile;
    private $enabled;
    private $startTime;
    private $queries = [];
    
    public function __construct($logFile = 'logs/performance.log', $enabled = true) {
        $this->logFile = $logFile;
        $this->enabled = $enabled;
        $this->startTime = microtime(true);
        
        $logDir = dirname($logFile);
        if (!file_exists($logDir)) {
            mkdir($logDir, 0777, true);
        }
    }
    
    public function startQuery($queryName) {
        if (!$this->enabled) return;
        $this->queries[$queryName] = [
            'start' => microtime(true),
            'end' => null,
            'duration' => null
        ];
    }
    
    public function endQuery($queryName) {
        if (!$this->enabled || !isset($this->queries[$queryName])) return;
        $this->queries[$queryName]['end'] = microtime(true);
        $this->queries[$queryName]['duration'] = $this->queries[$queryName]['end'] - $this->queries[$queryName]['start'];
    }
    
    public function log($message, $context = []) {
        if (!$this->enabled) return;
        
        $totalTime = microtime(true) - $this->startTime;
        $logData = [
            'timestamp' => date('Y-m-d H:i:s'),
            'message' => $message,
            'total_duration_ms' => round($totalTime * 1000, 2),
            'queries' => $this->queries,
            'context' => $context,
            'request_uri' => $_SERVER['REQUEST_URI'] ?? 'CLI',
            'remote_addr' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
        ];
        
        $logLine = json_encode($logData, JSON_UNESCAPED_UNICODE) . "\n";
        file_put_contents($this->logFile, $logLine, FILE_APPEND | LOCK_EX);
        
        $this->queries = [];
        $this->startTime = microtime(true);
    }
    
    public function getQuerySummary() {
        $summary = [];
        foreach ($this->queries as $name => $data) {
            if ($data['duration'] !== null) {
                $summary[$name] = round($data['duration'] * 1000, 2) . 'ms';
            }
        }
        return $summary;
    }
}
