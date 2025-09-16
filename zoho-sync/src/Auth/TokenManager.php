<?php
/**
 * Token Manager Class
 * Handles OAuth token refresh for Zoho API
 */

namespace ZohoSync\Auth;

use Exception;

class TokenManager
{
    private $config;
    private $logger;
    private $tokenFile;

    public function __construct($config, $logger)
    {
        $this->config = $config;
        $this->logger = $logger;
        $this->tokenFile = 'tokens/oauth_token.json';
        
        // Create tokens directory if it doesn't exist
        $tokenDir = dirname($this->tokenFile);
        if (!is_dir($tokenDir)) {
            mkdir($tokenDir, 0755, true);
        }
    }

    public function getValidToken()
    {
        $token = $this->loadToken();
        
        if (!$token || $this->isTokenExpired($token)) {
            $this->logger->info("Token expired or not found, refreshing...");
            $token = $this->refreshToken();
        }
        
        return $token['access_token'];
    }

    private function loadToken()
    {
        if (!file_exists($this->tokenFile)) {
            return null;
        }
        
        $content = file_get_contents($this->tokenFile);
        $token = json_decode($content, true);
        
        if (!$token || !isset($token['access_token'])) {
            return null;
        }
        
        return $token;
    }

    private function saveToken($token)
    {
        file_put_contents($this->tokenFile, json_encode($token, JSON_PRETTY_PRINT), LOCK_EX);
    }

    private function isTokenExpired($token)
    {
        if (!isset($token['expires_at'])) {
            return true;
        }
        
        $expiresAt = strtotime($token['expires_at']);
        $now = time();
        
        // Refresh token 5 minutes before expiry
        return ($expiresAt - $now) < 300;
    }

    private function refreshToken()
    {
        $url = $this->config['endpoints']['token'];
        
        $data = [
            'refresh_token' => $this->config['refresh_token'],
            'client_id' => $this->config['client_id'],
            'client_secret' => $this->config['client_secret'],
            'grant_type' => 'refresh_token'
        ];

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($data),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/x-www-form-urlencoded',
                'Cookie: iamcsr=e5bfdd02-77c6-4229-93ec-be2a73cccfe9; zalb_b266a5bf57=9f371135a524e2d1f51eb9f41fa26c60'
            ],
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => true
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new Exception("cURL error: $error");
        }

        if ($httpCode !== 200) {
            throw new Exception("Token refresh failed: HTTP $httpCode - $response");
        }

        $tokenData = json_decode($response, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception("JSON decode error: " . json_last_error_msg());
        }

        if (!isset($tokenData['access_token'])) {
            throw new Exception("No access token in response: " . $response);
        }

        // Calculate expiry time
        $expiresIn = $tokenData['expires_in'] ?? 3600; // Default 1 hour
        $expiresAt = date('Y-m-d H:i:s', time() + $expiresIn);
        
        $token = [
            'access_token' => $tokenData['access_token'],
            'expires_at' => $expiresAt,
            'expires_in' => $expiresIn,
            'token_type' => $tokenData['token_type'] ?? 'Bearer',
            'scope' => $tokenData['scope'] ?? '',
            'refreshed_at' => date('Y-m-d H:i:s')
        ];

        $this->saveToken($token);
        $this->logger->info("Token refreshed successfully", [
            'expires_at' => $expiresAt,
            'expires_in' => $expiresIn
        ]);

        return $token;
    }

    public function getTokenInfo()
    {
        $token = $this->loadToken();
        
        if (!$token) {
            return null;
        }
        
        return [
            'access_token' => substr($token['access_token'], 0, 20) . '...',
            'expires_at' => $token['expires_at'],
            'expires_in' => $token['expires_in'],
            'refreshed_at' => $token['refreshed_at']
        ];
    }
}


