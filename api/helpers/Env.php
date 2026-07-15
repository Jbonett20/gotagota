<?php
/**
 * LA GÓTICA - Load .env file
 * Carga variables de entorno desde el archivo .env
 */
function loadEnv(string $path): void {
    if (!file_exists($path)) {
        error_log("Archivo .env no encontrado en: $path");
        return;
    }
    
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    
    foreach ($lines as $line) {
        $line = trim($line);
        
        // Ignorar comentarios
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        
        // Separar clave=valor
        $parts = explode('=', $line, 2);
        if (count($parts) !== 2) {
            continue;
        }
        
        $key = trim($parts[0]);
        $value = trim($parts[1]);
        
        // Quitar comillas si existen
        if ((str_starts_with($value, '"') && str_ends_with($value, '"')) ||
            (str_starts_with($value, "'") && str_ends_with($value, "'"))) {
            $value = substr($value, 1, -1);
        }
        
        // Si getenv ya tiene un valor, no sobreescribir (seguridad)
        if (getenv($key) === false) {
            putenv("$key=$value");
            $_ENV[$key] = $value;
        }
    }
}

// Cargar .env automáticamente
$envPath = dirname(__DIR__) . '/.env';
loadEnv($envPath);
