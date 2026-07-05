<?php

class Cache {
    private $cacheDir;
    private $defaultTtl;
    private $memoryCache = [];
    private $memoryCacheMaxSize = 100;
    
    public function __construct($cacheDir = 'cache/', $defaultTtl = 300) {
        $this->cacheDir = $cacheDir;
        $this->defaultTtl = $defaultTtl;
        
        if (!file_exists($this->cacheDir)) {
            mkdir($this->cacheDir, 0755, true);
        }
    }
    
    private function getCachePath($key) {
        $safeKey = md5($key);
        return $this->cacheDir . $safeKey . '.cache';
    }
    
    private function getFromMemory($key) {
        if (!isset($this->memoryCache[$key])) {
            return null;
        }
        $data = $this->memoryCache[$key];
        if ($data['expires'] < time()) {
            unset($this->memoryCache[$key]);
            return null;
        }
        return $data['value'];
    }
    
    private function setToMemory($key, $value, $ttl) {
        if (count($this->memoryCache) >= $this->memoryCacheMaxSize) {
            reset($this->memoryCache);
            $firstKey = key($this->memoryCache);
            unset($this->memoryCache[$firstKey]);
        }
        $this->memoryCache[$key] = [
            'expires' => time() + $ttl,
            'value' => $value
        ];
    }
    
    public function get($key) {
        $memoryValue = $this->getFromMemory($key);
        if ($memoryValue !== null) {
            return $memoryValue;
        }
        
        $cachePath = $this->getCachePath($key);
        
        if (!file_exists($cachePath)) {
            return null;
        }
        
        $raw = @file_get_contents($cachePath);
        if ($raw === false) {
            return null;
        }
        
        $data = json_decode($raw, true);
        
        if ($data === null || !isset($data['expires']) || $data['expires'] < time()) {
            @unlink($cachePath);
            return null;
        }
        
        $this->setToMemory($key, $data['value'], $data['expires'] - time());
        
        return $data['value'];
    }
    
    public function set($key, $value, $ttl = null) {
        if ($ttl === null) {
            $ttl = $this->defaultTtl;
        }
        
        $this->setToMemory($key, $value, $ttl);
        
        $cachePath = $this->getCachePath($key);
        $data = [
            'expires' => time() + $ttl,
            'value' => $value
        ];
        
        return @file_put_contents($cachePath, json_encode($data), LOCK_EX) !== false;
    }
    
    public function delete($key) {
        unset($this->memoryCache[$key]);
        
        $cachePath = $this->getCachePath($key);
        if (file_exists($cachePath)) {
            return @unlink($cachePath);
        }
        return true;
    }
    
    public function clear() {
        $this->memoryCache = [];
        
        $files = glob($this->cacheDir . '*.cache');
        if ($files === false) {
            return false;
        }
        foreach ($files as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        return true;
    }
    
    public function remember($key, $callback, $ttl = null) {
        $value = $this->get($key);
        if ($value !== null) {
            return $value;
        }
        
        $value = $callback();
        $this->set($key, $value, $ttl);
        return $value;
    }
    
    public function increment($key, $step = 1, $ttl = null) {
        $current = (int)$this->get($key);
        $newValue = $current + $step;
        $this->set($key, $newValue, $ttl);
        return $newValue;
    }
}
