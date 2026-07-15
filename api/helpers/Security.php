<?php
/**
 * LA GÓTICA - Security Helper
 * Manejo de JWT, hashing, UUID, escapes y sanitización
 */

class Security {
    
    // ============================================================
    // UUID v4
    // ============================================================
    
    /**
     * Generar un UUID v4 (versión 4 - aleatorio)
     */
    public static function generateUUID(): string {
        $data = random_bytes(16);
        
        // Versión 4
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
        // Variante RFC 4122
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
        
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
    
    // ============================================================
    // Hashing de contraseñas (BCRYPT)
    // ============================================================
    
    /**
     * Hashear una contraseña con BCRYPT
     */
    public static function hashPassword(string $password): string {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }
    
    /**
     * Verificar contraseña contra su hash
     */
    public static function verifyPassword(string $password, string $hash): bool {
        return password_verify($password, $hash);
    }
    
    // ============================================================
    // JWT
    // ============================================================
    
    /**
     * Generar token JWT
     */
    public static function generateJWT(array $payload): string {
        $header = self::base64UrlEncode(json_encode([
            'typ' => 'JWT',
            'alg' => JWT_ALGORITHM
        ]));
        
        $payload['iat'] = time();
        $payload['exp'] = time() + JWT_EXPIRATION;
        
        $payloadEncoded = self::base64UrlEncode(json_encode($payload));
        $signature = self::base64UrlEncode(
            hash_hmac('sha256', "$header.$payloadEncoded", JWT_SECRET, true)
        );
        
        return "$header.$payloadEncoded.$signature";
    }
    
    /**
     * Validar y decodificar token JWT
     */
    public static function validateJWT(string $token): ?array {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }
        
        [$header, $payload, $signature] = $parts;
        
        // Verificar firma
        $expectedSignature = self::base64UrlEncode(
            hash_hmac('sha256', "$header.$payload", JWT_SECRET, true)
        );
        
        if (!hash_equals($expectedSignature, $signature)) {
            return null;
        }
        
        $data = json_decode(self::base64UrlDecode($payload), true);
        
        // Verificar expiración
        if (!isset($data['exp']) || $data['exp'] < time()) {
            return null;
        }
        
        return $data;
    }
    
    // ============================================================
    // Sanitización y escapes
    // ============================================================
    
    /**
     * Escapar output para HTML (XSS prevention)
     */
    public static function escapeHtml(string $value): string {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8', false);
    }
    
    /**
     * Sanitizar un string para evitar XSS
     */
    public static function sanitizeString(string $value): string {
        $value = trim($value);
        $value = strip_tags($value);
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8', false);
    }
    
    /**
     * Limpiar array de entrada recursivamente
     */
    public static function sanitizeArray(array $data): array {
        $sanitized = [];
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $sanitized[$key] = self::sanitizeString($value);
            } elseif (is_array($value)) {
                $sanitized[$key] = self::sanitizeArray($value);
            } else {
                $sanitized[$key] = $value;
            }
        }
        return $sanitized;
    }
    
    // ============================================================
    // CSRF Token
    // ============================================================
    
    /**
     * Generar token CSRF
     */
    public static function generateCsrfToken(): string {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        $token = bin2hex(random_bytes(32));
        $_SESSION['csrf_token'] = $token;
        $_SESSION['csrf_token_time'] = time();
        
        return $token;
    }
    
    /**
     * Validar token CSRF
     */
    public static function validateCsrfToken(string $token): bool {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        if (!isset($_SESSION['csrf_token'])) {
            return false;
        }
        
        // Token expira después de 2 horas
        if (time() - $_SESSION['csrf_token_time'] > 7200) {
            unset($_SESSION['csrf_token']);
            return false;
        }
        
        return hash_equals($_SESSION['csrf_token'], $token);
    }
    
    // ============================================================
    // Rate Limiting
    // ============================================================
    
    /**
     * Verificar rate limiting para login
     */
    public static function checkLoginRateLimit(string $identifier): bool {
        $file = dirname(__DIR__, 2) . '/logs/rate_limit_' . md5($identifier) . '.tmp';
        
        $attempts = [];
        if (file_exists($file)) {
            $attempts = json_decode(file_get_contents($file), true) ?? [];
        }
        
        // Limpiar intentos antiguos (mayores a 15 min)
        $attempts = array_filter($attempts, function($timestamp) {
            return $timestamp > (time() - (LOGIN_BLOCK_MINUTES * 60));
        });
        
        if (count($attempts) >= LOGIN_MAX_ATTEMPTS) {
            return false; // Bloqueado
        }
        
        $attempts[] = time();
        file_put_contents($file, json_encode($attempts));
        
        return true; // Permitido
    }
    
    /**
     * Limpiar rate limiting después de login exitoso
     */
    public static function clearLoginRateLimit(string $identifier): void {
        $file = dirname(__DIR__, 2) . '/logs/rate_limit_' . md5($identifier) . '.tmp';
        if (file_exists($file)) {
            unlink($file);
        }
    }
    
    // ============================================================
    // Obtener IP del cliente
    // ============================================================
    
    public static function getClientIP(): string {
        $headers = ['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR', 'HTTP_CLIENT_IP'];
        
        foreach ($headers as $header) {
            if (!empty($_SERVER[$header])) {
                $ip = explode(',', $_SERVER[$header])[0];
                if (filter_var(trim($ip), FILTER_VALIDATE_IP)) {
                    return trim($ip);
                }
            }
        }
        
        return '0.0.0.0';
    }
    
    // ============================================================
    // Utilitarios Base64 URL-Safe
    // ============================================================
    
    private static function base64UrlEncode(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
    
    private static function base64UrlDecode(string $data): string {
        return base64_decode(strtr($data, '-_', '+/'));
    }
}
