<?php
/**
 * LA GÓTICA - CollectorsController
 * CRUD de cobradores (solo administrador)
 */

class CollectorsController {
    
    /**
     * GET /api/collectors
     * Lista paginada de cobradores con búsqueda
     */
    public function index(): void {
        requireAdmin();
        
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = min(50, max(1, (int)($_GET['per_page'] ?? 10)));
        $search = trim($_GET['search'] ?? '');
        $status = $_GET['status'] ?? ''; // activo, inactivo, o vacío = todos
        
        try {
            $pdo = getDBConnection();
            
            $where = "WHERE rol = 'collector'";
            $params = [];
            
            if ($search !== '') {
                $where .= " AND (nombre LIKE :search OR email LIKE :search2)";
                $params[':search'] = "%$search%";
                $params[':search2'] = "%$search%";
            }
            
            if ($status === 'activo') {
                $where .= " AND activo = 1";
            } elseif ($status === 'inactivo') {
                $where .= " AND activo = 0";
            }
            
            // Total de registros
            $countStmt = $pdo->prepare("SELECT COUNT(*) as total FROM usuarios $where");
            $countStmt->execute($params);
            $total = (int)$countStmt->fetch()['total'];
            
            // Paginación
            $offset = ($page - 1) * $perPage;
            $stmt = $pdo->prepare("
                SELECT id, nombre, email, rol, telefono, direccion, activo, ultimo_acceso, created_at
                FROM usuarios 
                $where 
                ORDER BY created_at DESC 
                LIMIT :limit OFFSET :offset
            ");
            
            foreach ($params as $key => $val) {
                $stmt->bindValue($key, $val);
            }
            $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            
            $collectors = $stmt->fetchAll();
            
            // Obtener conteo de clientes por cobrador
            if (count($collectors) > 0) {
                $ids = array_column($collectors, 'id');
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                
                $clientStmt = $pdo->prepare("
                    SELECT cobrador_id, COUNT(*) as total_clientes
                    FROM clientes 
                    WHERE cobrador_id IN ($placeholders) AND activo = 1
                    GROUP BY cobrador_id
                ");
                $clientStmt->execute($ids);
                $clientCounts = $clientStmt->fetchAll(PDO::FETCH_KEY_PAIR);
                
                foreach ($collectors as &$collector) {
                    $collector['total_clientes'] = (int)($clientCounts[$collector['id']] ?? 0);
                }
            }
            
            Response::paginated($collectors, $total, $page, $perPage);
            
        } catch (PDOException $e) {
            error_log("Error en collectors.index: " . $e->getMessage());
            Response::error('Error al obtener cobradores', 500);
        }
    }
    
    /**
     * POST /api/collectors
     * Crear un nuevo cobrador
     */
    public function store(): void {
        requireAdmin();
        requireCsrf();
        
        $input = json_decode(file_get_contents('php://input'), true);
        
        // Validar datos
        $validator = new Validator();
        if (!$validator->validate($input ?? [], [
            'nombre'   => 'required|min:3|max:100',
            'email'    => 'required|email',
            'password' => 'required|min:6',
            'telefono' => 'max:20'
        ])) {
            Response::error('Datos inválidos', 422, $validator->getErrors());
        }
        
        $email = strtolower(trim($input['email']));
        
        try {
            $pdo = getDBConnection();
            
            // Verificar email único
            $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE email = :email LIMIT 1");
            $stmt->execute([':email' => $email]);
            
            if ($stmt->fetch()) {
                Response::error('El email ya está registrado', 409);
            }
            
            // Crear cobrador
            $id = Security::generateUUID();
            $stmt = $pdo->prepare("
                INSERT INTO usuarios (id, nombre, email, password_hash, rol, telefono, direccion)
                VALUES (:id, :nombre, :email, :password_hash, 'collector', :telefono, :direccion)
            ");
            
            $stmt->execute([
                ':id'            => $id,
                ':nombre'        => trim($input['nombre']),
                ':email'         => $email,
                ':password_hash' => Security::hashPassword($input['password']),
                ':telefono'      => trim($input['telefono'] ?? ''),
                ':direccion'     => trim($input['direccion'] ?? '')
            ]);
            
            // Auditoría
            auditLog('CREATE', 'usuarios', $id, [
                'nombre'   => trim($input['nombre']),
                'email'    => $email,
                'rol'      => 'collector',
                'accion'   => 'cobrador_creado'
            ]);
            
            Response::success([
                'id'       => $id,
                'nombre'   => trim($input['nombre']),
                'email'    => $email,
                'rol'      => 'collector'
            ], 'Cobrador creado exitosamente', 201);
            
        } catch (PDOException $e) {
            error_log("Error en collectors.store: " . $e->getMessage());
            Response::error('Error al crear cobrador', 500);
        }
    }
    
    /**
     * GET /api/collectors/{id}
     * Detalle de un cobrador con estadísticas
     */
    public function show(string $id): void {
        requireAdmin();
        
        try {
            $pdo = getDBConnection();
            
            $stmt = $pdo->prepare("
                SELECT id, nombre, email, rol, telefono, direccion, activo, ultimo_acceso, created_at, updated_at
                FROM usuarios 
                WHERE id = :id AND rol = 'collector'
                LIMIT 1
            ");
            $stmt->execute([':id' => $id]);
            $collector = $stmt->fetch();
            
            if (!$collector) {
                Response::error('Cobrador no encontrado', 404);
            }
            
            // Estadísticas del cobrador
            $stats = [];
            
            // Total clientes activos
            $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM clientes WHERE cobrador_id = :id AND activo = 1");
            $stmt->execute([':id' => $id]);
            $stats['total_clientes'] = (int)$stmt->fetch()['total'];
            
            // Total cartulinas activas de sus clientes
            $stmt = $pdo->prepare("
                SELECT COUNT(*) as total FROM cartulinas c
                INNER JOIN clientes cl ON c.cliente_id = cl.id
                WHERE cl.cobrador_id = :id AND c.estado = 'activa'
            ");
            $stmt->execute([':id' => $id]);
            $stats['cartulinas_activas'] = (int)$stmt->fetch()['total'];
            
            // Monto total prestado
            $stmt = $pdo->prepare("
                SELECT COALESCE(SUM(c.monto_inicial), 0) as total FROM cartulinas c
                INNER JOIN clientes cl ON c.cliente_id = cl.id
                WHERE cl.cobrador_id = :id
            ");
            $stmt->execute([':id' => $id]);
            $stats['monto_total_prestado'] = (float)$stmt->fetch()['total'];
            
            // Monto total recuperado (abonos)
            $stmt = $pdo->prepare("
                SELECT COALESCE(SUM(a.monto), 0) as total FROM abonos a
                INNER JOIN cartulinas c ON a.cartulina_id = c.id
                INNER JOIN clientes cl ON c.cliente_id = cl.id
                WHERE cl.cobrador_id = :id AND a.sync_status = 'synced'
            ");
            $stmt->execute([':id' => $id]);
            $stats['monto_total_recuperado'] = (float)$stmt->fetch()['total'];
            
            $collector['estadisticas'] = $stats;
            
            Response::success($collector);
            
        } catch (PDOException $e) {
            error_log("Error en collectors.show: " . $e->getMessage());
            Response::error('Error al obtener cobrador', 500);
        }
    }
    
    /**
     * PUT /api/collectors/{id}
     * Editar un cobrador
     */
    public function update(string $id): void {
        requireAdmin();
        requireCsrf();
        
        $input = json_decode(file_get_contents('php://input'), true);
        
        $validator = new Validator();
        if (!$validator->validate($input ?? [], [
            'nombre'   => 'required|min:3|max:100',
            'email'    => 'required|email',
            'telefono' => 'max:20'
        ])) {
            Response::error('Datos inválidos', 422, $validator->getErrors());
        }
        
        $email = strtolower(trim($input['email']));
        
        try {
            $pdo = getDBConnection();
            
            // Verificar que existe
            $stmt = $pdo->prepare("SELECT id, nombre, email FROM usuarios WHERE id = :id AND rol = 'collector' LIMIT 1");
            $stmt->execute([':id' => $id]);
            $old = $stmt->fetch();
            
            if (!$old) {
                Response::error('Cobrador no encontrado', 404);
            }
            
            // Verificar email único (excluyendo este usuario)
            $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE email = :email AND id != :id LIMIT 1");
            $stmt->execute([':email' => $email, ':id' => $id]);
            if ($stmt->fetch()) {
                Response::error('El email ya está registrado por otro usuario', 409);
            }
            
            $detalleAntes = [
                'nombre' => $old['nombre'],
                'email'  => $old['email']
            ];
            
            // Construir UPDATE dinámico
            $updates = [
                'nombre'    => trim($input['nombre']),
                'email'     => $email,
                'telefono'  => trim($input['telefono'] ?? ''),
                'direccion' => trim($input['direccion'] ?? '')
            ];
            
            // Si se envía nueva contraseña
            if (!empty($input['password'])) {
                $updates['password_hash'] = Security::hashPassword($input['password']);
            }
            
            $sql = "UPDATE usuarios SET ";
            $sets = [];
            $params = [];
            
            foreach ($updates as $col => $val) {
                $sets[] = "$col = :$col";
                $params[":$col"] = $val;
            }
            
            $params[':id'] = $id;
            $sql .= implode(', ', $sets) . " WHERE id = :id";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            
            // Auditoría
            auditLog('UPDATE', 'usuarios', $id, [
                'antes'  => $detalleAntes,
                'despues' => [
                    'nombre' => trim($input['nombre']),
                    'email'  => $email
                ],
                'cambio_password' => !empty($input['password'])
            ]);
            
            Response::success([
                'id'       => $id,
                'nombre'   => trim($input['nombre']),
                'email'    => $email
            ], 'Cobrador actualizado exitosamente');
            
        } catch (PDOException $e) {
            error_log("Error en collectors.update: " . $e->getMessage());
            Response::error('Error al actualizar cobrador', 500);
        }
    }
    
    /**
     * DELETE /api/collectors/{id}
     * Desactivar cobrador (borrado lógico)
     */
    public function destroy(string $id): void {
        requireAdmin();
        requireCsrf();
        
        try {
            $pdo = getDBConnection();
            
            // Verificar que existe
            $stmt = $pdo->prepare("SELECT id, nombre, email FROM usuarios WHERE id = :id AND rol = 'collector' LIMIT 1");
            $stmt->execute([':id' => $id]);
            $collector = $stmt->fetch();
            
            if (!$collector) {
                Response::error('Cobrador no encontrado', 404);
            }
            
            // Verificar si tiene clientes activos
            $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM clientes WHERE cobrador_id = :id AND activo = 1");
            $stmt->execute([':id' => $id]);
            $clientesActivos = (int)$stmt->fetch()['total'];
            
            if ($clientesActivos > 0) {
                Response::error(
                    "No se puede desactivar el cobrador porque tiene $clientesActivos cliente(s) activo(s). Reasigne los clientes primero.",
                    409
                );
            }
            
            // Desactivar (borrado lógico)
            $stmt = $pdo->prepare("UPDATE usuarios SET activo = 0 WHERE id = :id");
            $stmt->execute([':id' => $id]);
            
            // Auditoría
            auditLog('DELETE', 'usuarios', $id, [
                'nombre' => $collector['nombre'],
                'email'  => $collector['email'],
                'accion' => 'cobrador_desactivado'
            ]);
            
            Response::success([], 'Cobrador desactivado exitosamente');
            
        } catch (PDOException $e) {
            error_log("Error en collectors.destroy: " . $e->getMessage());
            Response::error('Error al desactivar cobrador', 500);
        }
    }
}
