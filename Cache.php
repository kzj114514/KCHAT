<?php

class Cache {
    private $cacheDir;
    private $defaultTtl;
    
    public function __construct($cacheDir = 'cache/', $defaultTtl = 300) {
        $this->cacheDir = $cacheDir;
        $this->defaultTtl = $defaultTtl;
        
        if (!file_exists($this->cacheDir)) {
            mkdir($this->cacheDir, 0777, true);
        }
    }
    
    private function getCachePath($key) {
        $safeKey = md5($key);
        return $this->cacheDir . $safeKey . '.cache';
    }
    
    public function get($key) {
        $cachePath = $this->getCachePath($key);
        
        if (!file_exists($cachePath)) {
            return null;
        }
        
        $data = json_decode(file_get_contents($cachePath), true);
        
        if ($data['expires'] < time()) {
            unlink($cachePath);
            return null;
        }
        
        return $data['value'];
    }
    
    public function set($key, $value, $ttl = null) {
        if ($ttl === null) {
            $ttl = $this->defaultTtl;
        }
        
        $cachePath = $this->getCachePath($key);
        $data = [
            'expires' => time() + $ttl,
            'value' => $value
        ];
        
        return file_put_contents($cachePath, json_encode($data), LOCK_EX) !== false;
    }
    
    public function delete($key) {
        $cachePath = $this->getCachePath($key);
        if (file_exists($cachePath)) {
            return unlink($cachePath);
        }
        return true;
    }
    
    public function clear() {
        $files = glob($this->cacheDir . '*.cache');
        foreach ($files as $file) {
            if (is_file($file)) {
                unlink($file);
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
}
