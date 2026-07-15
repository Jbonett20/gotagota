<?php
/**
 * LA GÓTICA - LoancardsController
 * CRUD de cartulinas de préstamo
 */

class LoancardsController {
    
    /**
     * GET /api/loan-cards
     * Lista de cartulinas con filtros
     */
    public function index(): void {
        $user = requireAuth();
        
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = min(50, max(1, (int)($_GET['per_page'] ?? 10)));
        $clienteId = trim($_GET['cliente_id'] ?? '');
        $estado = $_GET['estado'] ?? ''; // activa, pagada, inactiva
        $fechaInicio = $_GET['fecha_inicio'] ?? '';
        $fechaFin = $_GET['fecha_fin'] ?? '';
        
        try {
            $pdo = getDBConnection();
            
            $where = "WHERE 1=1";
            $params = [];
            
            // Si es cobrador, solo ve cartulinas de sus clientes
            if ($user['rol'] === 'collector') {
                $where .= " AND cl.cobrador_id = :user_id";
                $params[':user_id'] = $user['sub'];
            }
            
            if ($clienteId !== '') {
                $where .= " AND c.cliente_id = :cliente_id";
                $params[':cliente_id'] = $clienteId;
            }
            
            if ($estado !== '') {
                $where .= " AND c.estado = :estado";
                $params[':estado'] = $estado;
            }
            
            if ($fechaInicio !== '') {
                $where .= " AND c.fecha_inicio >= :fecha_inicio";
                $params[':fecha_inicio'] = $fechaInicio;
            }
            
            if ($fechaFin !== '') {
                $where .= " AND c.fecha_inicio <= :fecha_fin";
                $params[':fecha_fin'] = $fechaFin;
            }
            
            // Total
            $countStmt = $pdo->prepare("
                SELECT COUNT(*) as total 
                FROM cartulinas c
                INNER JOIN clientes cl ON c.cliente_id = cl.id
                $where
            ");
            $countStmt->execute($params);
            $total = (int)$countStmt->fetch()['total'];
            
            // Datos
            $offset = ($page - 1) * $perPage;
            $stmt = $pdo->prepare("
                SELECT 
                    c.id, c.cliente_id, c.monto_inicial, c.interes_porcentaje,
                    c.frecuencia, c.saldo_actual, c.fecha_inicio, c.fecha_fin,
                    c.estado, c.created_at,
                    cl.nombre as cliente_nombre, cl.identificacion as cliente_identificacion,
                    u.nombre as cobrador_nombre,
                    (SELECT COUNT(*) FROM cuotas WHERE cartulina_id = c.id) as num_cuotas,
                    (SELECT COUNT(*) FROM cuotas WHERE cartulina_id = c.id AND estado = 'pagada') as cuotas_pagadas,
                    (SELECT COUNT(*) FROM cuotas WHERE cartulina_id = c.id AND estado = 'atrasada') as cuotas_atrasadas
                FROM cartulinas c
                INNER JOIN clientes cl ON c.cliente_id = cl.id
                LEFT JOIN usuarios u ON cl.cobrador_id = u.id
                $where
                ORDER BY c.created_at DESC
                LIMIT :limit OFFSET :offset
            ");
            
            foreach ($params as $key => $val) {
                $stmt->bindValue($key, $val);
            }
            $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            
            $cards = $stmt->fetchAll();
            
            // Agregar monto pagado a cada cartulina
            if (count($cards) > 0) {
                $ids = array_column($cards, 'id');
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                
                $payStmt = $pdo->prepare("
                    SELECT cartulina_id, COALESCE(SUM(monto), 0) as total_pagado
                    FROM abonos 
                    WHERE cartulina_id IN ($placeholders) AND sync_status = 'synced'
                    GROUP BY cartulina_id
                ");
                $payStmt->execute($ids);
                $payData = $payStmt->fetchAll(PDO::FETCH_KEY_PAIR);
                
                foreach ($cards as &$card) {
                    $pagado = (float)($payData[$card['id']] ?? 0);
                    $card['total_pagado'] = $pagado;
                    $card['progreso'] = $card['monto_inicial'] > 0 
                        ? round(($pagado / $card['monto_inicial']) * 100, 1) 
                        : 0;
                }
            }
            
            Response::paginated($cards, $total, $page, $perPage);
            
        } catch (PDOException $e) {
            error_log("Error en loancards.index: " . $e->getMessage());
            Response::error('Error al obtener cartulinas', 500);
        }
    }
    
    /**
     * POST /api/loan-cards
     * Crear una nueva cartulina de préstamo
     */
    public function store(): void {
        requireAuth();
        requireCsrf();
        
        $input = json_decode(file_get_contents('php://input'), true);
        
        $validator = new Validator();
        if (!$validator->validate($input ?? [], [
            'cliente_id'         => 'required|uuid',
            'monto_inicial'      => 'required|numeric|min:1',
            'interes_porcentaje' => 'required|numeric|min:0',
            'frecuencia'         => 'required|in:diario,semanal,quincenal,mensual',
            'fecha_inicio'       => 'required|date',
            'num_cuotas'         => 'numeric|min:1'
        ])) {
            Response::error('Datos inválidos', 422, $validator->getErrors());
        }
        
        try {
            $pdo = getDBConnection();
            $user = requireAuth(); // Re-obtener para usar $user
            
            // Verificar que el cliente existe y está activo
            $whereExtra = '';
            $params = [':cliente_id' => $input['cliente_id']];
            
            if ($user['rol'] === 'collector') {
                $whereExtra = " AND cobrador_id = :user_id";
                $params[':user_id'] = $user['sub'];
            }
            
            $stmt = $pdo->prepare("SELECT id, nombre FROM clientes WHERE id = :cliente_id AND activo = 1 $whereExtra LIMIT 1");
            $stmt->execute($params);
            $cliente = $stmt->fetch();
            
            if (!$cliente) {
                Response::error('Cliente no encontrado o inactivo', 404);
            }
            
            $id = Security::generateUUID();
            $montoInicial = (float)$input['monto_inicial'];
            $interes = (float)$input['interes_porcentaje'];
            $frecuencia = $input['frecuencia'];
            $fechaInicio = $input['fecha_inicio'];
            
            // Número de cuotas: usar el enviado o calcular default según frecuencia
            $numCuotas = isset($input['num_cuotas']) ? (int)$input['num_cuotas'] : match($frecuencia) {
                'diario' => 30, 'semanal' => 4, 'quincenal' => 2, 'mensual' => 1, default => 1
            };
            
            $stmt = $pdo->prepare("
                INSERT INTO cartulinas 
                    (id, cliente_id, monto_inicial, interes_porcentaje, frecuencia, 
                     saldo_actual, fecha_inicio, estado)
                VALUES 
                    (:id, :cliente_id, :monto_inicial, :interes_porcentaje, :frecuencia,
                     :saldo_actual, :fecha_inicio, 'activa')
            ");
            
            $stmt->execute([
                ':id'                 => $id,
                ':cliente_id'         => $input['cliente_id'],
                ':monto_inicial'      => $montoInicial,
                ':interes_porcentaje' => $interes,
                ':frecuencia'         => $frecuencia,
                ':saldo_actual'       => $montoInicial,
                ':fecha_inicio'       => $fechaInicio
            ]);
            
            // Generar cuotas automáticamente con el número elegido
            $this->generarCuotas($pdo, $id, $montoInicial, $interes, $frecuencia, $fechaInicio, $numCuotas);
            
            auditLog('CREATE', 'cartulinas', $id, [
                'cliente_id'         => $input['cliente_id'],
                'monto_inicial'      => $montoInicial,
                'interes_porcentaje' => $input['interes_porcentaje'],
                'frecuencia'         => $input['frecuencia'],
                'accion'             => 'cartulina_creada'
            ]);
            
            $montoTotal = $montoInicial + ($montoInicial * $interes / 100);
            
            Response::success([
                'id'                 => $id,
                'cliente_id'         => $input['cliente_id'],
                'cliente_nombre'     => $cliente['nombre'],
                'monto_inicial'      => $montoInicial,
                'interes_porcentaje' => $interes,
                'frecuencia'         => $frecuencia,
                'num_cuotas'         => $numCuotas,
                'monto_por_cuota'    => round($montoTotal / $numCuotas, 2),
                'monto_total_pagar'  => round($montoTotal, 2),
                'saldo_actual'       => $montoInicial,
                'estado'             => 'activa'
            ], 'Cartulina creada exitosamente', 201);
            
        } catch (PDOException $e) {
            error_log("Error en loancards.store: " . $e->getMessage());
            Response::error('Error al crear cartulina', 500);
        }
    }
    
    /**
     * GET /api/loan-cards/{id}
     * Detalle de una cartulina con historial de abonos
     */
    public function show(string $id): void {
        $user = requireAuth();
        
        try {
            $pdo = getDBConnection();
            
            $whereExtra = '';
            $params = [':id' => $id];
            
            if ($user['rol'] === 'collector') {
                $whereExtra = " AND cl.cobrador_id = :user_id";
                $params[':user_id'] = $user['sub'];
            }
            
            $stmt = $pdo->prepare("
                SELECT 
                    c.id, c.cliente_id, c.monto_inicial, c.interes_porcentaje,
                    c.frecuencia, c.saldo_actual, c.fecha_inicio, c.fecha_fin,
                    c.estado, c.created_at, c.updated_at,
                    cl.nombre as cliente_nombre, cl.identificacion as cliente_identificacion,
                    cl.telefono as cliente_telefono,
                    u.nombre as cobrador_nombre,
                    (SELECT COUNT(*) FROM cuotas WHERE cartulina_id = c.id) as num_cuotas
                FROM cartulinas c
                INNER JOIN clientes cl ON c.cliente_id = cl.id
                LEFT JOIN usuarios u ON cl.cobrador_id = u.id
                WHERE c.id = :id $whereExtra
                LIMIT 1
            ");
            $stmt->execute($params);
            $card = $stmt->fetch();
            
            if (!$card) {
                Response::error('Cartulina no encontrada', 404);
            }
            
            // Obtener abonos
            $stmt = $pdo->prepare("
                SELECT a.id, a.monto, a.saldo_antes, a.saldo_despues, 
                       a.fecha_pago, a.hora_pago, a.observaciones, a.created_at,
                       u.nombre as cobrador_nombre
                FROM abonos a
                LEFT JOIN usuarios u ON a.cobrador_id = u.id
                WHERE a.cartulina_id = :cartulina_id
                ORDER BY a.fecha_pago DESC, a.hora_pago DESC
            ");
            $stmt->execute([':cartulina_id' => $id]);
            $abonos = $stmt->fetchAll();
            
            // Totales
            $totalPagado = 0;
            foreach ($abonos as $a) {
                $totalPagado += (float)$a['monto'];
            }
            
            $card['abonos'] = $abonos;
            $card['total_pagado'] = $totalPagado;
            $card['progreso'] = $card['monto_inicial'] > 0 
                ? round(($totalPagado / $card['monto_inicial']) * 100, 1) 
                : 0;
            
            // Calcular monto por cuota
            $numCuotas = (int)($card['num_cuotas'] ?? 1);
            $montoTotal = (float)$card['monto_inicial'] + ((float)$card['monto_inicial'] * (float)$card['interes_porcentaje'] / 100);
            $card['monto_por_cuota'] = round($montoTotal / max($numCuotas, 1), 2);
            $card['monto_total_pagar'] = round($montoTotal, 2);
            
            Response::success($card);
            
        } catch (PDOException $e) {
            error_log("Error en loancards.show: " . $e->getMessage());
            Response::error('Error al obtener cartulina', 500);
        }
    }
    
    /**
     * PUT /api/loan-cards/{id}
     * Editar una cartulina (solo si está activa)
     */
    public function update(string $id): void {
        requireAuth();
        requireCsrf();
        
        $input = json_decode(file_get_contents('php://input'), true);
        
        $validator = new Validator();
        if (!$validator->validate($input ?? [], [
            'monto_inicial'      => 'numeric|min:1',
            'interes_porcentaje' => 'numeric|min:0',
            'frecuencia'         => 'in:diario,semanal,quincenal,mensual',
            'fecha_inicio'       => 'date'
        ])) {
            Response::error('Datos inválidos', 422, $validator->getErrors());
        }
        
        try {
            $pdo = getDBConnection();
            
            // Verificar que existe y está activa
            $stmt = $pdo->prepare("
                SELECT c.*, cl.nombre as cliente_nombre 
                FROM cartulinas c
                INNER JOIN clientes cl ON c.cliente_id = cl.id
                WHERE c.id = :id AND c.estado = 'activa'
                LIMIT 1
            ");
            $stmt->execute([':id' => $id]);
            $old = $stmt->fetch();
            
            if (!$old) {
                Response::error('Cartulina no encontrada o no está activa', 404);
            }
            
            $updates = [];
            $detalleCambios = [];
            
            // Solo permitir editar ciertos campos mientras está activa
            if (isset($input['interes_porcentaje'])) {
                $updates['interes_porcentaje'] = (float)$input['interes_porcentaje'];
                $detalleCambios['interes_porcentaje'] = [
                    'antes' => $old['interes_porcentaje'],
                    'despues' => $updates['interes_porcentaje']
                ];
            }
            
            if (isset($input['frecuencia'])) {
                $updates['frecuencia'] = $input['frecuencia'];
                $detalleCambios['frecuencia'] = [
                    'antes' => $old['frecuencia'],
                    'despues' => $updates['frecuencia']
                ];
            }
            
            if (isset($input['fecha_fin'])) {
                $updates['fecha_fin'] = $input['fecha_fin'];
            }
            
            if (empty($updates)) {
                Response::error('No hay campos válidos para actualizar', 422);
            }
            
            $sql = "UPDATE cartulinas SET ";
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
            
            auditLog('UPDATE', 'cartulinas', $id, $detalleCambios);
            
            Response::success([
                'id' => $id,
                'updates' => $updates
            ], 'Cartulina actualizada exitosamente');
            
        } catch (PDOException $e) {
            error_log("Error en loancards.update: " . $e->getMessage());
            Response::error('Error al actualizar cartulina', 500);
        }
    }
    
    /**
     * PUT /api/loan-cards/{id}/deactivate
     * Desactivar una cartulina
     */
    public function deactivate(string $id): void {
        requireAuth();
        requireCsrf();
        
        try {
            $pdo = getDBConnection();
            
            $stmt = $pdo->prepare("
                SELECT c.*, cl.nombre as cliente_nombre 
                FROM cartulinas c
                INNER JOIN clientes cl ON c.cliente_id = cl.id
                WHERE c.id = :id AND c.estado = 'activa'
                LIMIT 1
            ");
            $stmt->execute([':id' => $id]);
            $card = $stmt->fetch();
            
            if (!$card) {
                Response::error('Cartulina no encontrada o ya está inactiva/pagada', 404);
            }
            
            $stmt = $pdo->prepare("UPDATE cartulinas SET estado = 'inactiva' WHERE id = :id");
            $stmt->execute([':id' => $id]);
            
            auditLog('UPDATE', 'cartulinas', $id, [
                'accion'   => 'cartulina_desactivada',
                'estado_anterior' => 'activa',
                'nuevo_estado'    => 'inactiva',
                'cliente'  => $card['cliente_nombre'],
                'saldo'    => $card['saldo_actual']
            ]);
            
            Response::success([
                'id'     => $id,
                'estado' => 'inactiva',
                'saldo_actual' => $card['saldo_actual']
            ], 'Cartulina desactivada exitosamente');
            
        } catch (PDOException $e) {
            error_log("Error en loancards.deactivate: " . $e->getMessage());
            Response::error('Error al desactivar cartulina', 500);
        }
    }
    
    /**
     * Generar cuotas individuales al crear una cartulina
     */
    private function generarCuotas(PDO $pdo, string $cartulinaId, float $monto, float $interes, string $frecuencia, string $fechaInicio, int $numCuotas = 30): void {
        // Monto total con interés
        $montoTotal = $monto + ($monto * $interes / 100);
        $montoPorCuota = round($montoTotal / $numCuotas, 2);
        $fecha = new DateTime($fechaInicio);
        $ultimaFecha = '';
        
        $stmt = $pdo->prepare("
            INSERT INTO cuotas (id, cartulina_id, numero_cuota, fecha_programada, monto_cuota, estado)
            VALUES (:id, :cartulina_id, :numero, :fecha, :monto, 'pendiente')
        ");
        
        for ($i = 1; $i <= $numCuotas; $i++) {
            $fechaStr = $fecha->format('Y-m-d');
            $ultimaFecha = $fechaStr;
            
            $stmt->execute([
                ':id'             => Security::generateUUID(),
                ':cartulina_id'   => $cartulinaId,
                ':numero'         => $i,
                ':fecha'          => $fechaStr,
                ':monto'          => $montoPorCuota
            ]);
            
            // Avanzar fecha según frecuencia
            match($frecuencia) {
                'diario' => $fecha->modify('+1 day'),
                'semanal' => $fecha->modify('+7 days'),
                'quincenal' => $fecha->modify('+15 days'),
                'mensual' => $fecha->modify('+1 month'),
                default => $fecha->modify('+1 day')
            };
            
            // Omitir domingos para frecuencia diaria
            if ($frecuencia === 'diario' && $fecha->format('N') == 7) {
                $fecha->modify('+1 day');
            }
        }
        
        // Actualizar fecha_fin de la cartulina con la última cuota
        if ($ultimaFecha) {
            $stmtUpd = $pdo->prepare("UPDATE cartulinas SET fecha_fin = :fin WHERE id = :id");
            $stmtUpd->execute([':fin' => $ultimaFecha, ':id' => $cartulinaId]);
        }
    }
    
    /**
     * GET /api/loan-cards/{id}/cuotas
     * Listar cuotas de una cartulina
     */
    public function cuotas(string $id): void {
        requireAuth();
        
        try {
            $pdo = getDBConnection();
            
            // Actualizar estado de cuotas vencidas
            $stmt = $pdo->prepare("
                UPDATE cuotas SET estado = 'atrasada' 
                WHERE cartulina_id = :id AND estado = 'pendiente' AND fecha_programada < CURDATE()
            ");
            $stmt->execute([':id' => $id]);
            
            // Obtener cuotas
            $stmt = $pdo->prepare("
                SELECT id, numero_cuota, fecha_programada, monto_cuota, estado, 
                       abono_id, fecha_pago_real, created_at
                FROM cuotas 
                WHERE cartulina_id = :cartulina_id
                ORDER BY numero_cuota ASC
            ");
            $stmt->execute([':cartulina_id' => $id]);
            $cuotas = $stmt->fetchAll();
            
            // Resumen (mapear estados a claves del resumen)
            $mapa = ['pagada' => 'pagadas', 'pendiente' => 'pendientes', 'atrasada' => 'atrasadas'];
            $resumen = ['pagadas' => 0, 'pendientes' => 0, 'atrasadas' => 0, 'total' => count($cuotas)];
            foreach ($cuotas as $c) {
                $clave = $mapa[$c['estado']] ?? 'pendientes';
                $resumen[$clave]++;
            }
            
            Response::success([
                'cuotas'  => $cuotas,
                'resumen' => $resumen
            ]);
            
        } catch (PDOException $e) {
            error_log("Error en loancards.cuotas: " . $e->getMessage());
            Response::error('Error al obtener cuotas', 500);
        }
    }
}
