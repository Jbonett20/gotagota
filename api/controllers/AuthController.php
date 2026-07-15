<?php
/**
 * LA GÓTICA - AuthController
 * Manejo de autenticación: login, logout, perfil
 */

class AuthController {
    
    /**
     * POST /api/auth/login
     * Inicio de sesión con rate limiting
     */
    public function login(): void {
        $input = json_decode(file_get_contents('php://input'), true);
        
        // Validar campos requeridos
        $validator = new Validator();
        if (!$validator->validate($input ?? [], [
            'email'    => 'required|email',
            'password' => 'required|min:6'
        ])) {
            Response::error('Datos inválidos', 422, $validator->getErrors());
        }
        
        $email = strtolower(trim($input['email']));
        $password = $input['password'];
        
        // Rate limiting por IP + email
        $rateLimitKey = Security::getClientIP() . '_' . $email;
        if (!Security::checkLoginRateLimit($rateLimitKey)) {
            Response::error(
                'Demasiados intentos. Intente nuevamente en ' . LOGIN_BLOCK_MINUTES . ' minutos.',
                429
            );
        }
        
        try {
            $pdo = getDBConnection();
            
            // Buscar usuario por email (prepared statement)
            $stmt = $pdo->prepare("
                SELECT id, nombre, email, password_hash, rol, activo 
                FROM usuarios 
                WHERE email = :email 
                LIMIT 1
            ");
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();
            
            // Verificar si existe el usuario
            if (!$user) {
                auditLog('LOGIN_FAILED', 'usuarios', null, [
                    'email' => $email,
                    'motivo' => 'usuario_no_encontrado'
                ]);
                Response::error('Credenciales inválidas', 401);
            }
            
            // Verificar si está activo
            if (!$user['activo']) {
                auditLog('LOGIN_FAILED', 'usuarios', $user['id'], [
                    'email' => $email,
                    'motivo' => 'usuario_inactivo'
                ]);
                Response::error('Usuario desactivado. Contacte al administrador.', 401);
            }
            
            // Verificar contraseña
            if (!Security::verifyPassword($password, $user['password_hash'])) {
                auditLog('LOGIN_FAILED', 'usuarios', $user['id'], [
                    'email' => $email,
                    'motivo' => 'contraseña_incorrecta'
                ]);
                Response::error('Credenciales inválidas', 401);
            }
            
            // Login exitoso - limpiar rate limiting
            Security::clearLoginRateLimit($rateLimitKey);
            
            // Actualizar último acceso
            $stmt = $pdo->prepare("UPDATE usuarios SET ultimo_acceso = NOW() WHERE id = :id");
            $stmt->execute([':id' => $user['id']]);
            
            // Generar JWT
            $token = Security::generateJWT([
                'sub'   => $user['id'],
                'email' => $user['email'],
                'nombre' => $user['nombre'],
                'rol'   => $user['rol']
            ]);
            
            // Registrar en auditoría
            auditLog('LOGIN', 'usuarios', $user['id'], [
                'email' => $email,
                'rol' => $user['rol']
            ]);
            
            // Establecer usuario actual para auditoría
            $_SERVER['CURRENT_USER_ID'] = $user['id'];
            
            // Responder
            Response::success([
                'token'      => $token,
                'token_type' => 'Bearer',
                'expires_in' => JWT_EXPIRATION,
                'user'       => [
                    'id'     => $user['id'],
                    'nombre' => $user['nombre'],
                    'email'  => $user['email'],
                    'rol'    => $user['rol']
                ]
            ], 'Inicio de sesión exitoso');
            
        } catch (PDOException $e) {
            error_log("Error en login: " . $e->getMessage());
            Response::error('Error interno del servidor', 500);
        }
    }
    
    /**
     * POST /api/auth/logout
     * Cierre de sesión
     */
    public function logout(): void {
        $user = requireAuth();
        
        // Registrar en auditoría
        auditLog('LOGOUT', 'usuarios', $user['sub'], [
            'email' => $user['email']
        ]);
        
        Response::success([], 'Sesión cerrada exitosamente');
    }
    
    /**
     * GET /api/auth/me
     * Obtener datos del usuario autenticado
     */
    public function me(): void {
        $user = requireAuth();
        
        try {
            $pdo = getDBConnection();
            $stmt = $pdo->prepare("
                SELECT id, nombre, email, rol, telefono, activo, ultimo_acceso, created_at
                FROM usuarios 
                WHERE id = :id 
                LIMIT 1
            ");
            $stmt->execute([':id' => $user['sub']]);
            $userData = $stmt->fetch();
            
            if (!$userData) {
                Response::error('Usuario no encontrado', 404);
            }
            
            Response::success([
                'user' => $userData
            ]);
            
        } catch (PDOException $e) {
            error_log("Error en me: " . $e->getMessage());
            Response::error('Error interno del servidor', 500);
        }
    }
}
