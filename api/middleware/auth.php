<?php
/**
 * LA GÓTICA - Auth Middleware
 * Verificación de JWT y roles
 */

/**
 * Obtener el token JWT del header Authorization
 */
function getBearerToken(): ?string {
    $headers = getallheaders();
    $auth = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    
    if (preg_match('/Bearer\s+(.+)$/i', $auth, $matches)) {
        return $matches[1];
    }
    
    return null;
}

/**
 * Middleware: Requiere autenticación
 */
function requireAuth(): array {
    $token = getBearerToken();
    
    if (!$token) {
        Response::error('Token de autenticación requerido', 401);
    }
    
    $payload = Security::validateJWT($token);
    
    if (!$payload) {
        Response::error('Token inválido o expirado', 401);
    }
    
    return $payload;
}

/**
 * Middleware: Requiere rol específico
 */
function requireRole(string $role): array {
    $user = requireAuth();
    
    if (!isset($user['rol']) || $user['rol'] !== $role) {
        Response::error('Acceso no autorizado. Se requiere rol: ' . $role, 403);
    }
    
    return $user;
}

/**
 * Middleware: Requiere rol de administrador
 */
function requireAdmin(): array {
    return requireRole('admin');
}

/**
 * Middleware: Verificar CSRF token en mutaciones
 * NOTA: En API con JWT (Authorization header), CSRF no aplica
 * porque el token no va en cookies. Solo se valida si viene explícitamente.
 */
function requireCsrf(): void {
    // Con JWT en header Authorization, CSRF no es necesario
    // El token JWT ya protege contra CSRF al no ir en cookie
    $headers = getallheaders();
    $auth = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    
    if (!empty($auth) && str_starts_with($auth, 'Bearer ')) {
        return; // JWT presente, CSRF no aplica
    }
    
    // Si no hay JWT (ej: formularios tradicionales), validar CSRF
    if ($_SERVER['REQUEST_METHOD'] === 'POST' || 
        $_SERVER['REQUEST_METHOD'] === 'PUT' || 
        $_SERVER['REQUEST_METHOD'] === 'DELETE') {
        
        if (!Validator::validateCsrfInput()) {
            Response::error('Token CSRF inválido', 403);
        }
    }
}

/**
 * Registrar acción en auditoría
 */
function auditLog(string $accion, string $entidad, ?string $entidadId = null, array $detalle = []): void {
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("
            INSERT INTO auditoria (usuario_id, accion, entidad, entidad_id, detalle, ip_address, user_agent)
            VALUES (:usuario_id, :accion, :entidad, :entidad_id, :detalle, :ip_address, :user_agent)
        ");
        
        $stmt->execute([
            ':usuario_id' => $_SERVER['CURRENT_USER_ID'] ?? null,
            ':accion'     => $accion,
            ':entidad'    => $entidad,
            ':entidad_id' => $entidadId,
            ':detalle'    => json_encode($detalle, JSON_UNESCAPED_UNICODE),
            ':ip_address' => Security::getClientIP(),
            ':user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? ''
        ]);
    } catch (Exception $e) {
        // No interrumpir la operación si falla el log de auditoría
        error_log("Error en auditoría: " . $e->getMessage());
    }
}
