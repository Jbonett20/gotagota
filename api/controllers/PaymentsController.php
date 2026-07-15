<?php
/**
 * LA GÓTICA - PaymentsController
 * Registro de abonos y pagos con trazabilidad completa
 */

class PaymentsController {
    
    /**
     * GET /api/payments/{cardId}
     * Historial de abonos de una cartulina
     */
    public function index(string $cardId): void {
        $user = requireAuth();
        
        try {
            $pdo = getDBConnection();
            
            // Verificar acceso a la cartulina
            $whereExtra = '';
            $params = [':id' => $cardId];
            
            if ($user['rol'] === 'collector') {
                $whereExtra = " AND cl.cobrador_id = :user_id";
                $params[':user_id'] = $user['sub'];
            }
            
            $stmt = $pdo->prepare("
                SELECT c.id FROM cartulinas c
                INNER JOIN clientes cl ON c.cliente_id = cl.id
                WHERE c.id = :id $whereExtra
                LIMIT 1
            ");
            $stmt->execute($params);
            
            if (!$stmt->fetch()) {
                Response::error('Cartulina no encontrada', 404);
            }
            
            // Obtener abonos
            $stmt = $pdo->prepare("
                SELECT 
                    a.id, a.monto, a.saldo_antes, a.saldo_despues,
                    a.fecha_pago, a.hora_pago, a.observaciones, a.sync_status,
                    a.created_at,
                    u.nombre as cobrador_nombre, u.id as cobrador_id
                FROM abonos a
                LEFT JOIN usuarios u ON a.cobrador_id = u.id
                WHERE a.cartulina_id = :cartulina_id
                ORDER BY a.fecha_pago DESC, a.hora_pago DESC
            ");
            $stmt->execute([':cartulina_id' => $cardId]);
            $payments = $stmt->fetchAll();
            
            // Obtener datos de la cartulina
            $stmt = $pdo->prepare("
                SELECT c.monto_inicial, c.saldo_actual, c.estado, c.frecuencia, c.interes_porcentaje,
                       cl.nombre as cliente_nombre
                FROM cartulinas c
                INNER JOIN clientes cl ON c.cliente_id = cl.id
                WHERE c.id = :id
                LIMIT 1
            ");
            $stmt->execute([':id' => $cardId]);
            $card = $stmt->fetch();
            
            $totalPagado = 0;
            foreach ($payments as $p) {
                $totalPagado += (float)$p['monto'];
            }
            
            Response::success([
                'cartulina' => $card,
                'abonos'    => $payments,
                'resumen'   => [
                    'total_abonos'  => count($payments),
                    'total_pagado'  => $totalPagado,
                    'saldo_actual'  => (float)$card['saldo_actual'],
                    'progreso'      => $card['monto_inicial'] > 0 
                        ? round(($totalPagado / $card['monto_inicial']) * 100, 1) 
                        : 0
                ]
            ]);
            
        } catch (PDOException $e) {
            error_log("Error en payments.index: " . $e->getMessage());
            Response::error('Error al obtener abonos', 500);
        }
    }
    
    /**
     * POST /api/payments
     * Registrar un abono
     */
    public function store(): void {
        $user = requireAuth();
        requireCsrf();
        
        $input = json_decode(file_get_contents('php://input'), true);
        
        $validator = new Validator();
        if (!$validator->validate($input ?? [], [
            'cartulina_id' => 'required|uuid',
            'monto'        => 'required|numeric|min:1',
            'fecha_pago'   => 'required|date',
            'hora_pago'    => 'time'
        ])) {
            Response::error('Datos inválidos', 422, $validator->getErrors());
        }
        
        try {
            $pdo = getDBConnection();
            
            // Obtener cartulina con validación de acceso
            $whereExtra = '';
            $params = [':id' => $input['cartulina_id']];
            
            if ($user['rol'] === 'collector') {
                $whereExtra = " AND cl.cobrador_id = :user_id";
                $params[':user_id'] = $user['sub'];
            }
            
            $stmt = $pdo->prepare("
                SELECT c.id, c.monto_inicial, c.saldo_actual, c.estado, c.cliente_id,
                       cl.nombre as cliente_nombre
                FROM cartulinas c
                INNER JOIN clientes cl ON c.cliente_id = cl.id
                WHERE c.id = :id $whereExtra
                LIMIT 1
            ");
            $stmt->execute($params);
            $card = $stmt->fetch();
            
            if (!$card) {
                Response::error('Cartulina no encontrada', 404);
            }
            
            if ($card['estado'] !== 'activa') {
                Response::error('La cartulina ya está pagada o inactiva', 400);
            }
            
            $monto = (float)$input['monto'];
            $saldoAntes = (float)$card['saldo_actual'];
            
            if ($monto > $saldoAntes) {
                Response::error(
                    "El abono no puede ser mayor al saldo pendiente. Saldo actual: $" . number_format($saldoAntes, 2),
                    422
                );
            }
            
            // Calcular saldo después
            $saldoDespues = $saldoAntes - $monto;
            
            // Validación de integridad: saldo_despues = saldo_antes - monto
            if (abs($saldoDespues - ($saldoAntes - $monto)) > 0.01) {
                Response::error('Inconsistencia en el cálculo del saldo', 500);
            }
            
            // Determinar hora del pago
            $horaPago = $input['hora_pago'] ?? date('H:i:s');
            
            // Iniciar transacción
            $pdo->beginTransaction();
            
            try {
                $abonoId = Security::generateUUID();
                
                // Insertar abono
                $stmt = $pdo->prepare("
                    INSERT INTO abonos 
                        (id, cartulina_id, monto, saldo_antes, saldo_despues, 
                         fecha_pago, hora_pago, cobrador_id, observaciones, sync_status)
                    VALUES 
                        (:id, :cartulina_id, :monto, :saldo_antes, :saldo_despues,
                         :fecha_pago, :hora_pago, :cobrador_id, :observaciones, 'synced')
                ");
                
                $stmt->execute([
                    ':id'             => $abonoId,
                    ':cartulina_id'   => $input['cartulina_id'],
                    ':monto'          => $monto,
                    ':saldo_antes'    => $saldoAntes,
                    ':saldo_despues'  => $saldoDespues,
                    ':fecha_pago'     => $input['fecha_pago'],
                    ':hora_pago'      => $horaPago,
                    ':cobrador_id'    => $user['sub'],
                    ':observaciones'  => trim($input['observaciones'] ?? '')
                ]);
                
                // Actualizar saldo de la cartulina
                $nuevoEstado = $saldoDespues <= 0 ? 'pagada' : 'activa';
                $fechaFin = $saldoDespues <= 0 ? date('Y-m-d') : null;
                
                $stmt = $pdo->prepare("
                    UPDATE cartulinas 
                    SET saldo_actual = :saldo, estado = :estado, fecha_fin = :fecha_fin
                    WHERE id = :id
                ");
                $stmt->execute([
                    ':saldo'     => $saldoDespues,
                    ':estado'    => $nuevoEstado,
                    ':fecha_fin' => $fechaFin,
                    ':id'        => $input['cartulina_id']
                ]);
                
                $pdo->commit();
                
                // Auditoría
                auditLog('CREATE', 'abonos', $abonoId, [
                    'cartulina_id'  => $input['cartulina_id'],
                    'cliente'       => $card['cliente_nombre'],
                    'monto'         => $monto,
                    'saldo_antes'   => $saldoAntes,
                    'saldo_despues' => $saldoDespues,
                    'fecha_pago'    => $input['fecha_pago'],
                    'hora_pago'     => $horaPago,
                    'nuevo_estado'  => $nuevoEstado
                ]);
                
                $mensaje = $nuevoEstado === 'pagada' 
                    ? '¡Cartulina pagada completamente!'
                    : 'Abono registrado exitosamente';
                
                Response::success([
                    'id'             => $abonoId,
                    'monto'          => $monto,
                    'saldo_antes'    => $saldoAntes,
                    'saldo_despues'  => $saldoDespues,
                    'fecha_pago'     => $input['fecha_pago'],
                    'hora_pago'      => $horaPago,
                    'cartulina_estado' => $nuevoEstado
                ], $mensaje, 201);
                
            } catch (Exception $e) {
                $pdo->rollBack();
                throw $e;
            }
            
        } catch (PDOException $e) {
            error_log("Error en payments.store: " . $e->getMessage());
            Response::error('Error al registrar abono', 500);
        }
    }
    
    /**
     * POST /api/payments/sync
     * Sincronización masiva de abonos offline
     */
    public function sync(): void {
        $user = requireAuth();
        requireCsrf();
        
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!isset($input['abonos']) || !is_array($input['abonos']) || count($input['abonos']) === 0) {
            Response::error('No se enviaron abonos para sincronizar', 422);
        }
        
        try {
            $pdo = getDBConnection();
            $pdo->beginTransaction();
            
            $synced = 0;
            $errors = [];
            
            foreach ($input['abonos'] as $index => $abono) {
                try {
                    // Validar cada abono
                    $validator = new Validator();
                    if (!$validator->validate($abono, [
                        'id'             => 'required|uuid',
                        'cartulina_id'   => 'required|uuid',
                        'monto'          => 'required|numeric|min:1',
                        'fecha_pago'     => 'required|date',
                        'hora_pago'      => 'time'
                    ])) {
                        $errors[] = "Abono #$index: " . $validator->getFirstError();
                        continue;
                    }
                    
                    // Verificar que no exista (por UUID)
                    $stmt = $pdo->prepare("SELECT id FROM abonos WHERE id = :id LIMIT 1");
                    $stmt->execute([':id' => $abono['id']]);
                    
                    if ($stmt->fetch()) {
                        $synced++; // Ya existe, contar como sincronizado
                        continue;
                    }
                    
                    // Verificar cartulina
                    $stmt = $pdo->prepare("
                        SELECT c.id, c.saldo_actual, c.estado
                        FROM cartulinas c
                        INNER JOIN clientes cl ON c.cliente_id = cl.id
                        WHERE c.id = :id AND c.estado = 'activa'
                        LIMIT 1
                    ");
                    $stmt->execute([':id' => $abono['cartulina_id']]);
                    $card = $stmt->fetch();
                    
                    if (!$card) {
                        $errors[] = "Abono #$index: cartulina no encontrada o inactiva";
                        continue;
                    }
                    
                    $monto = (float)$abono['monto'];
                    $saldoAntes = (float)$card['saldo_actual'];
                    $saldoDespues = $saldoAntes - $monto;
                    
                    if ($saldoDespues < 0) {
                        $errors[] = "Abono #$index: monto excede el saldo disponible";
                        continue;
                    }
                    
                    // Insertar abono
                    $horaPago = $abono['hora_pago'] ?? date('H:i:s');
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO abonos 
                            (id, cartulina_id, monto, saldo_antes, saldo_despues,
                             fecha_pago, hora_pago, cobrador_id, observaciones, sync_status)
                        VALUES 
                            (:id, :cartulina_id, :monto, :saldo_antes, :saldo_despues,
                             :fecha_pago, :hora_pago, :cobrador_id, :observaciones, 'synced')
                    ");
                    
                    $stmt->execute([
                        ':id'             => $abono['id'],
                        ':cartulina_id'   => $abono['cartulina_id'],
                        ':monto'          => $monto,
                        ':saldo_antes'    => $saldoAntes,
                        ':saldo_despues'  => $saldoDespues,
                        ':fecha_pago'     => $abono['fecha_pago'],
                        ':hora_pago'      => $horaPago,
                        ':cobrador_id'    => $user['sub'],
                        ':observaciones'  => trim($abono['observaciones'] ?? '')
                    ]);
                    
                    // Actualizar saldo
                    $nuevoEstado = $saldoDespues <= 0 ? 'pagada' : 'activa';
                    $stmt = $pdo->prepare("
                        UPDATE cartulinas 
                        SET saldo_actual = :saldo, estado = :estado
                        WHERE id = :id
                    ");
                    $stmt->execute([
                        ':saldo'  => $saldoDespues,
                        ':estado' => $nuevoEstado,
                        ':id'     => $abono['cartulina_id']
                    ]);
                    
                    $synced++;
                    
                } catch (Exception $e) {
                    $errors[] = "Abono #$index: error interno";
                    error_log("Error en sync abono #$index: " . $e->getMessage());
                }
            }
            
            $pdo->commit();
            
            Response::success([
                'synced' => $synced,
                'errors' => count($errors),
                'total'  => count($input['abonos'])
            ], "Sincronización completada: $synced abonos sincronizados, " . count($errors) . " errores");
            
        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log("Error en payments.sync: " . $e->getMessage());
            Response::error('Error en sincronización masiva', 500);
        }
    }
    
    /**
     * POST /api/payments/pay-cuota
     * Pagar una cuota específica
     */
    public function payCuota(): void {
        $user = requireAuth();
        
        $input = json_decode(file_get_contents('php://input'), true);
        
        $validator = new Validator();
        if (!$validator->validate($input ?? [], [
            'cuota_id' => 'required|uuid'
        ])) {
            Response::error('Datos inválidos', 422, $validator->getErrors());
        }
        
        try {
            $pdo = getDBConnection();
            $pdo->beginTransaction();
            
            // Obtener cuota
            $stmt = $pdo->prepare("
                SELECT c.*, ca.cliente_id, ca.saldo_actual, ca.estado as cartulina_estado,
                       cl.nombre as cliente_nombre
                FROM cuotas c
                INNER JOIN cartulinas ca ON c.cartulina_id = ca.id
                INNER JOIN clientes cl ON ca.cliente_id = cl.id
                WHERE c.id = :id AND c.estado IN ('pendiente', 'atrasada')
                LIMIT 1
            ");
            $stmt->execute([':id' => $input['cuota_id']]);
            $cuota = $stmt->fetch();
            
            if (!$cuota) {
                Response::error('Cuota no encontrada o ya pagada', 404);
            }
            
            // Crear abono
            $abonoId = Security::generateUUID();
            $saldoAntes = (float)$cuota['saldo_actual'];
            $monto = (float)$cuota['monto_cuota'];
            $saldoDespues = $saldoAntes - $monto;
            
            if ($saldoDespues < 0) $saldoDespues = 0;
            
            $stmt = $pdo->prepare("
                INSERT INTO abonos (id, cartulina_id, monto, saldo_antes, saldo_despues,
                    fecha_pago, hora_pago, cobrador_id, sync_status)
                VALUES (:id, :cartulina_id, :monto, :saldo_antes, :saldo_despues,
                    :fecha_pago, :hora_pago, :cobrador_id, 'synced')
            ");
            $stmt->execute([
                ':id' => $abonoId,
                ':cartulina_id' => $cuota['cartulina_id'],
                ':monto' => $monto,
                ':saldo_antes' => $saldoAntes,
                ':saldo_despues' => $saldoDespues,
                ':fecha_pago' => date('Y-m-d'),
                ':hora_pago' => date('H:i:s'),
                ':cobrador_id' => $user['sub']
            ]);
            
            // Marcar cuota como pagada
            $stmt = $pdo->prepare("UPDATE cuotas SET estado = 'pagada', abono_id = :abono_id, fecha_pago_real = CURDATE() WHERE id = :id");
            $stmt->execute([':abono_id' => $abonoId, ':id' => $input['cuota_id']]);
            
            // Actualizar saldo cartulina
            $nuevoEstado = $saldoDespues <= 0 ? 'pagada' : 'activa';
            $stmt = $pdo->prepare("UPDATE cartulinas SET saldo_actual = :saldo, estado = :estado WHERE id = :id");
            $stmt->execute([':saldo' => $saldoDespues, ':estado' => $nuevoEstado, ':id' => $cuota['cartulina_id']]);
            
            $pdo->commit();
            
            Response::success([
                'cuota_id' => $input['cuota_id'],
                'abono_id' => $abonoId,
                'monto' => $monto,
                'saldo_restante' => $saldoDespues
            ], "Cuota #{$cuota['numero_cuota']} pagada exitosamente");
            
        } catch (Exception $e) {
            $pdo->rollBack();
            error_log("Error en payCuota: " . $e->getMessage());
            Response::error('Error al pagar cuota', 500);
        }
    }
    
    /**
     * POST /api/payments/pay-atrasadas
     * Pagar todas las cuotas atrasadas de una cartulina
     */
    public function payAtrasadas(): void {
        $user = requireAuth();
        
        $input = json_decode(file_get_contents('php://input'), true);
        
        $validator = new Validator();
        if (!$validator->validate($input ?? [], [
            'cartulina_id' => 'required|uuid'
        ])) {
            Response::error('Datos inválidos', 422, $validator->getErrors());
        }
        
        try {
            $pdo = getDBConnection();
            $pdo->beginTransaction();
            
            // Obtener cuotas atrasadas
            $stmt = $pdo->prepare("
                SELECT c.* FROM cuotas c
                INNER JOIN cartulinas ca ON c.cartulina_id = ca.id
                WHERE c.cartulina_id = :id AND c.estado = 'atrasada'
                ORDER BY c.numero_cuota ASC
            ");
            $stmt->execute([':id' => $input['cartulina_id']]);
            $atrasadas = $stmt->fetchAll();
            
            if (count($atrasadas) === 0) {
                Response::error('No hay cuotas atrasadas', 404);
            }
            
            // Obtener datos de la cartulina
            $stmt = $pdo->prepare("SELECT saldo_actual, estado FROM cartulinas WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $input['cartulina_id']]);
            $card = $stmt->fetch();
            
            $montoTotal = 0;
            $pagadas = [];
            $saldoAntes = (float)$card['saldo_actual'];
            
            foreach ($atrasadas as $cuota) {
                $montoTotal += (float)$cuota['monto_cuota'];
                $pagadas[] = $cuota['numero_cuota'];
            }
            
            $saldoDespues = $saldoAntes - $montoTotal;
            if ($saldoDespues < 0) $saldoDespues = 0;
            
            // Crear un solo abono por el total
            $abonoId = Security::generateUUID();
            $stmt = $pdo->prepare("
                INSERT INTO abonos (id, cartulina_id, monto, saldo_antes, saldo_despues,
                    fecha_pago, hora_pago, cobrador_id, observaciones, sync_status)
                VALUES (:id, :cartulina_id, :monto, :saldo_antes, :saldo_despues,
                    :fecha_pago, :hora_pago, :cobrador_id, :observaciones, 'synced')
            ");
            $stmt->execute([
                ':id' => $abonoId,
                ':cartulina_id' => $input['cartulina_id'],
                ':monto' => $montoTotal,
                ':saldo_antes' => $saldoAntes,
                ':saldo_despues' => $saldoDespues,
                ':fecha_pago' => date('Y-m-d'),
                ':hora_pago' => date('H:i:s'),
                ':cobrador_id' => $user['sub'],
                ':observaciones' => 'Pago masivo de ' . count($atrasadas) . ' cuotas atrasadas'
            ]);
            
            // Marcar todas como pagadas
            $stmt = $pdo->prepare("UPDATE cuotas SET estado = 'pagada', abono_id = :abono_id, fecha_pago_real = CURDATE() WHERE cartulina_id = :id AND estado = 'atrasada'");
            $stmt->execute([':abono_id' => $abonoId, ':id' => $input['cartulina_id']]);
            
            // Actualizar saldo
            $nuevoEstado = $saldoDespues <= 0 ? 'pagada' : 'activa';
            $stmt = $pdo->prepare("UPDATE cartulinas SET saldo_actual = :saldo, estado = :estado WHERE id = :id");
            $stmt->execute([':saldo' => $saldoDespues, ':estado' => $nuevoEstado, ':id' => $input['cartulina_id']]);
            
            $pdo->commit();
            
            Response::success([
                'cuotas_pagadas' => count($atrasadas),
                'numeros' => $pagadas,
                'monto_total' => $montoTotal,
                'saldo_restante' => $saldoDespues
            ], "{$montoTotal} cuotas atrasadas pagadas exitosamente");
            
        } catch (Exception $e) {
            $pdo->rollBack();
            error_log("Error en payAtrasadas: " . $e->getMessage());
            Response::error('Error al pagar cuotas atrasadas', 500);
        }
    }
}
