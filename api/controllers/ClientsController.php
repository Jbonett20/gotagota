<?php
/**
 * LA GÓTICA - ClientsController
 * CRUD de clientes (admin y cobrador con restricciones)
 */

class ClientsController {
    
    /**
     * GET /api/clients
     * Lista paginada de clientes con filtros
     */
    public function index(): void {
        $user = requireAuth();
        
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = min(50, max(1, (int)($_GET['per_page'] ?? 10)));
        $search = trim($_GET['search'] ?? '');
        $cobradorId = trim($_GET['cobrador_id'] ?? '');
        $status = $_GET['status'] ?? '';
        
        try {
            $pdo = getDBConnection();
            
            $where = "WHERE 1=1";
            $params = [];
            
            // Si es cobrador, solo ve sus clientes
            if ($user['rol'] === 'collector') {
                $where .= " AND cl.cobrador_id = :user_id";
                $params[':user_id'] = $user['sub'];
            } elseif ($cobradorId !== '') {
                $where .= " AND cl.cobrador_id = :cobrador_id";
                $params[':cobrador_id'] = $cobradorId;
            }
            
            if ($search !== '') {
                $where .= " AND (cl.nombre LIKE :search OR cl.identificacion LIKE :search2 OR cl.telefono LIKE :search3)";
                $params[':search'] = "%$search%";
                $params[':search2'] = "%$search%";
                $params[':search3'] = "%$search%";
            }
            
            if ($status === 'activo') {
                $where .= " AND cl.activo = 1";
            } elseif ($status === 'inactivo') {
                $where .= " AND cl.activo = 0";
            }
            
            // Total
            $countStmt = $pdo->prepare("SELECT COUNT(*) as total FROM clientes cl $where");
            $countStmt->execute($params);
            $total = (int)$countStmt->fetch()['total'];
            
            // Datos paginados
            $offset = ($page - 1) * $perPage;
            $stmt = $pdo->prepare("
                SELECT 
                    cl.id, cl.nombre, cl.telefono, cl.direccion, cl.identificacion,
                    cl.cobrador_id, cl.activo, cl.created_at,
                    u.nombre as cobrador_nombre
                FROM clientes cl
                LEFT JOIN usuarios u ON cl.cobrador_id = u.id
                $where
                ORDER BY cl.created_at DESC
                LIMIT :limit OFFSET :offset
            ");
            
            foreach ($params as $key => $val) {
                $stmt->bindValue($key, $val);
            }
            $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            
            $clients = $stmt->fetchAll();
            
            Response::paginated($clients, $total, $page, $perPage);
            
        } catch (PDOException $e) {
            error_log("Error en clients.index: " . $e->getMessage());
            Response::error('Error al obtener clientes', 500);
        }
    }
    
    /**
     * POST /api/clients
     * Crear un nuevo cliente
     */
    public function store(): void {
        $user = requireAuth();
        requireCsrf();
        
        $input = json_decode(file_get_contents('php://input'), true);
        
        $validator = new Validator();
        if (!$validator->validate($input ?? [], [
            'nombre'         => 'required|min:2|max:100',
            'identificacion' => 'required|digits|max:20',
            'telefono'       => 'max:20',
            'cobrador_id'    => 'required|uuid'
        ])) {
            Response::error('Datos inválidos', 422, $validator->getErrors());
        }
        
        // Si es cobrador, solo puede asignar clientes a sí mismo
        $cobradorId = $input['cobrador_id'];
        if ($user['rol'] === 'collector') {
            $cobradorId = $user['sub'];
        }
        
        try {
            $pdo = getDBConnection();
            
            // Verificar identificacion única
            $stmt = $pdo->prepare("SELECT id FROM clientes WHERE identificacion = :idn AND activo = 1 LIMIT 1");
            $stmt->execute([':idn' => trim($input['identificacion'])]);
            if ($stmt->fetch()) {
                Response::error('La identificación ya está registrada por otro cliente', 409);
            }
            
            // Verificar que el cobrador existe y está activo
            $stmt = $pdo->prepare("SELECT id, nombre FROM usuarios WHERE id = :id AND rol = 'collector' AND activo = 1 LIMIT 1");
            $stmt->execute([':id' => $cobradorId]);
            if (!$stmt->fetch()) {
                Response::error('Cobrador no encontrado o inactivo', 404);
            }
            
            // Generar UUID del lado del servidor
            $id = Security::generateUUID();
            
            $stmt = $pdo->prepare("
                INSERT INTO clientes (id, nombre, telefono, direccion, identificacion, cobrador_id)
                VALUES (:id, :nombre, :telefono, :direccion, :identificacion, :cobrador_id)
            ");
            
            $stmt->execute([
                ':id'             => $id,
                ':nombre'         => trim($input['nombre']),
                ':telefono'       => trim($input['telefono'] ?? ''),
                ':direccion'      => trim($input['direccion'] ?? ''),
                ':identificacion' => trim($input['identificacion']),
                ':cobrador_id'    => $cobradorId
            ]);
            
            auditLog('CREATE', 'clientes', $id, [
                'nombre'      => trim($input['nombre']),
                'cobrador_id' => $cobradorId,
                'accion'      => 'cliente_creado'
            ]);
            
            Response::success([
                'id'          => $id,
                'nombre'      => trim($input['nombre']),
                'cobrador_id' => $cobradorId
            ], 'Cliente creado exitosamente', 201);
            
        } catch (PDOException $e) {
            error_log("Error en clients.store: " . $e->getMessage());
            Response::error('Error al crear cliente', 500);
        }
    }
    
    /**
     * GET /api/clients/{id}
     * Detalle de un cliente con sus cartulinas
     */
    public function show(string $id): void {
        $user = requireAuth();
        
        try {
            $pdo = getDBConnection();
            
            $whereExtra = '';
            $params = [':id' => $id];
            
            // Si es cobrador, solo puede ver sus clientes
            if ($user['rol'] === 'collector') {
                $whereExtra = " AND cl.cobrador_id = :user_id";
                $params[':user_id'] = $user['sub'];
            }
            
            $stmt = $pdo->prepare("
                SELECT 
                    cl.id, cl.nombre, cl.telefono, cl.direccion, cl.identificacion,
                    cl.cobrador_id, cl.activo, cl.created_at, cl.updated_at,
                    u.nombre as cobrador_nombre, u.email as cobrador_email
                FROM clientes cl
                LEFT JOIN usuarios u ON cl.cobrador_id = u.id
                WHERE cl.id = :id $whereExtra
                LIMIT 1
            ");
            $stmt->execute($params);
            $client = $stmt->fetch();
            
            if (!$client) {
                Response::error('Cliente no encontrado', 404);
            }
            
            // Obtener cartulinas del cliente
            $stmt = $pdo->prepare("
                SELECT id, monto_inicial, interes_porcentaje, frecuencia,
                       saldo_actual, fecha_inicio, fecha_fin, estado, created_at
                FROM cartulinas
                WHERE cliente_id = :cliente_id
                ORDER BY created_at DESC
            ");
            $stmt->execute([':cliente_id' => $id]);
            $cartulinas = $stmt->fetchAll();
            
            // Resumen de totales
            $totalPrestado = 0;
            $totalPendiente = 0;
            $cartulinasActivas = 0;
            
            foreach ($cartulinas as &$card) {
                $totalPrestado += (float)$card['monto_inicial'];
                if ($card['estado'] === 'activa') {
                    $totalPendiente += (float)$card['saldo_actual'];
                    $cartulinasActivas++;
                }
            }
            
            $client['cartulinas'] = $cartulinas;
            $client['resumen'] = [
                'total_cartulinas'   => count($cartulinas),
                'cartulinas_activas' => $cartulinasActivas,
                'total_prestado'     => $totalPrestado,
                'total_pendiente'    => $totalPendiente
            ];
            
            Response::success($client);
            
        } catch (PDOException $e) {
            error_log("Error en clients.show: " . $e->getMessage());
            Response::error('Error al obtener cliente', 500);
        }
    }
    
    /**
     * PUT /api/clients/{id}
     * Editar un cliente
     */
    public function update(string $id): void {
        $user = requireAuth();
        requireCsrf();
        
        $input = json_decode(file_get_contents('php://input'), true);
        
        $validator = new Validator();
        if (!$validator->validate($input ?? [], [
            'nombre'         => 'required|min:2|max:100',
            'identificacion' => 'required|digits|max:20',
            'telefono'       => 'max:20'
        ])) {
            Response::error('Datos inválidos', 422, $validator->getErrors());
        }
        
        try {
            $pdo = getDBConnection();
            
            // Verificar que el cliente existe
            $whereExtra = '';
            $params = [':id' => $id];
            
            if ($user['rol'] === 'collector') {
                $whereExtra = " AND cobrador_id = :user_id";
                $params[':user_id'] = $user['sub'];
            }
            
            $stmt = $pdo->prepare("SELECT id, nombre, cobrador_id FROM clientes WHERE id = :id $whereExtra LIMIT 1");
            $stmt->execute($params);
            $old = $stmt->fetch();
            
            if (!$old) {
                Response::error('Cliente no encontrado', 404);
            }
            
            // Verificar identificacion única (excluyendo este cliente)
            $stmt = $pdo->prepare("SELECT id FROM clientes WHERE identificacion = :idn AND id != :id AND activo = 1 LIMIT 1");
            $stmt->execute([':idn' => trim($input['identificacion']), ':id' => $id]);
            if ($stmt->fetch()) {
                Response::error('La identificación ya está registrada por otro cliente', 409);
            }
            
            $detalleAntes = [
                'nombre' => $old['nombre'],
                'cobrador_id' => $old['cobrador_id']
            ];
            
            // Actualizar datos
            $updates = [
                'nombre'         => trim($input['nombre']),
                'telefono'       => trim($input['telefono'] ?? ''),
                'direccion'      => trim($input['direccion'] ?? ''),
                'identificacion' => trim($input['identificacion'])
            ];
            
            // Solo admin puede reasignar cobrador
            if ($user['rol'] === 'admin' && isset($input['cobrador_id'])) {
                // Verificar que el nuevo cobrador existe
                $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE id = :id AND rol = 'collector' AND activo = 1 LIMIT 1");
                $stmt->execute([':id' => $input['cobrador_id']]);
                if ($stmt->fetch()) {
                    $updates['cobrador_id'] = $input['cobrador_id'];
                }
            }
            
            $sql = "UPDATE clientes SET ";
            $sets = [];
            $updateParams = [];
            
            foreach ($updates as $col => $val) {
                $sets[] = "$col = :$col";
                $updateParams[":$col"] = $val;
            }
            
            $updateParams[':id'] = $id;
            $sql .= implode(', ', $sets) . " WHERE id = :id";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($updateParams);
            
            auditLog('UPDATE', 'clientes', $id, [
                'antes'  => $detalleAntes,
                'despues' => $updates
            ]);
            
            Response::success([
                'id'     => $id,
                'nombre' => trim($input['nombre'])
            ], 'Cliente actualizado exitosamente');
            
        } catch (PDOException $e) {
            error_log("Error en clients.update: " . $e->getMessage());
            Response::error('Error al actualizar cliente', 500);
        }
    }
    
    /**
     * DELETE /api/clients/{id}
     * Desactivar un cliente (borrado lógico)
     */
    public function destroy(string $id): void {
        $user = requireAdmin();
        requireCsrf();
        
        try {
            $pdo = getDBConnection();
            
            $stmt = $pdo->prepare("SELECT id, nombre FROM clientes WHERE id = :id AND activo = 1 LIMIT 1");
            $stmt->execute([':id' => $id]);
            $client = $stmt->fetch();
            
            if (!$client) {
                Response::error('Cliente no encontrado o ya inactivo', 404);
            }
            
            // Verificar si tiene cartulinas activas
            $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM cartulinas WHERE cliente_id = :id AND estado = 'activa'");
            $stmt->execute([':id' => $id]);
            $cartulinasActivas = (int)$stmt->fetch()['total'];
            
            if ($cartulinasActivas > 0) {
                Response::error(
                    "No se puede desactivar el cliente porque tiene $cartulinasActivas cartulina(s) activa(s). Finalice las cartulinas primero.",
                    409
                );
            }
            
            $stmt = $pdo->prepare("UPDATE clientes SET activo = 0 WHERE id = :id");
            $stmt->execute([':id' => $id]);
            
            auditLog('DELETE', 'clientes', $id, [
                'nombre' => $client['nombre'],
                'accion' => 'cliente_desactivado'
            ]);
            
            Response::success([], 'Cliente desactivado exitosamente');
            
        } catch (PDOException $e) {
            error_log("Error en clients.destroy: " . $e->getMessage());
            Response::error('Error al desactivar cliente', 500);
        }
    }
    
    /**
     * GET /api/clients/by-collector/{collectorId}
     * Clientes de un cobrador específico
     */
    public function byCollector(string $collectorId): void {
        $user = requireAuth();
        
        // Si es cobrador, solo puede ver sus propios clientes
        if ($user['rol'] === 'collector' && $user['sub'] !== $collectorId) {
            Response::error('Acceso no autorizado', 403);
        }
        
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = min(50, max(1, (int)($_GET['per_page'] ?? 10)));
        $search = trim($_GET['search'] ?? '');
        
        try {
            $pdo = getDBConnection();
            
            $where = "WHERE cl.cobrador_id = :collector_id";
            $params = [':collector_id' => $collectorId];
            
            if ($search !== '') {
                $where .= " AND (cl.nombre LIKE :search OR cl.identificacion LIKE :search2)";
                $params[':search'] = "%$search%";
                $params[':search2'] = "%$search%";
            }
            
            // Solo activos para cobradores
            if ($user['rol'] === 'collector') {
                $where .= " AND cl.activo = 1";
            }
            
            $countStmt = $pdo->prepare("SELECT COUNT(*) as total FROM clientes cl $where");
            $countStmt->execute($params);
            $total = (int)$countStmt->fetch()['total'];
            
            $offset = ($page - 1) * $perPage;
            $stmt = $pdo->prepare("
                SELECT cl.id, cl.nombre, cl.telefono, cl.identificacion, cl.activo, cl.created_at
                FROM clientes cl
                $where
                ORDER BY cl.nombre ASC
                LIMIT :limit OFFSET :offset
            ");
            
            foreach ($params as $key => $val) {
                $stmt->bindValue($key, $val);
            }
            $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            
            $clients = $stmt->fetchAll();
            
            // Agregar conteo de cartulinas activas
            if (count($clients) > 0) {
                $ids = array_column($clients, 'id');
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                
                $cardStmt = $pdo->prepare("
                    SELECT cliente_id, COUNT(*) as total, COALESCE(SUM(saldo_actual), 0) as saldo_pendiente
                    FROM cartulinas 
                    WHERE cliente_id IN ($placeholders) AND estado = 'activa'
                    GROUP BY cliente_id
                ");
                $cardStmt->execute($ids);
                $cardData = $cardStmt->fetchAll(PDO::FETCH_ASSOC);
                
                $cardMap = [];
                foreach ($cardData as $cd) {
                    $cardMap[$cd['cliente_id']] = $cd;
                }
                
                foreach ($clients as &$client) {
                    $client['cartulinas_activas'] = (int)($cardMap[$client['id']]['total'] ?? 0);
                    $client['saldo_pendiente'] = (float)($cardMap[$client['id']]['saldo_pendiente'] ?? 0);
                }
            }
            
            Response::paginated($clients, $total, $page, $perPage);
            
        } catch (PDOException $e) {
            error_log("Error en clients.byCollector: " . $e->getMessage());
            Response::error('Error al obtener clientes del cobrador', 500);
        }
    }
}
