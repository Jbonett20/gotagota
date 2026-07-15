<?php
/**
 * LA GÓTICA - ReportsController
 * Reportes, estadísticas y gráficas del sistema
 */

class ReportsController {
    
    /**
     * GET /api/reports/dashboard
     * Métricas generales para el dashboard principal
     */
    public function dashboard(): void {
        requireAdmin();
        
        try {
            $pdo = getDBConnection();
            $data = [];
            
            // Totals generales
            $data['totals'] = [];
            
            $stmt = $pdo->query("SELECT COUNT(*) as total FROM usuarios WHERE rol = 'collector' AND activo = 1");
            $data['totals']['cobradores_activos'] = (int)$stmt->fetch()['total'];
            
            $stmt = $pdo->query("SELECT COUNT(*) as total FROM clientes WHERE activo = 1");
            $data['totals']['clientes_activos'] = (int)$stmt->fetch()['total'];
            
            $stmt = $pdo->query("SELECT COUNT(*) as total, COALESCE(SUM(saldo_actual), 0) as saldo FROM cartulinas WHERE estado = 'activa'");
            $row = $stmt->fetch();
            $data['totals']['cartulinas_activas'] = (int)$row['total'];
            $data['totals']['saldo_pendiente_total'] = (float)$row['saldo'];
            
            $stmt = $pdo->query("SELECT COALESCE(SUM(monto_inicial), 0) as total FROM cartulinas");
            $data['totals']['monto_total_prestado'] = (float)$stmt->fetch()['total'];
            
            $stmt = $pdo->query("SELECT COALESCE(SUM(monto), 0) as total FROM abonos WHERE sync_status = 'synced'");
            $data['totals']['monto_total_recuperado'] = (float)$stmt->fetch()['total'];
            
            // Gráfica: Ingresos vs Prestado por mes (últimos 6 meses)
            $data['chart_ingresos'] = [];
            for ($i = 5; $i >= 0; $i--) {
                $mes = date('Y-m', strtotime("- $i months"));
                $mesInicio = "$mes-01";
                $mesFin = date('Y-m-t', strtotime($mesInicio));
                
                $stmt = $pdo->prepare("SELECT COALESCE(SUM(monto_inicial), 0) as total FROM cartulinas WHERE created_at BETWEEN :ini AND :fin");
                $stmt->execute([':ini' => $mesInicio, ':fin' => $mesFin . ' 23:59:59']);
                $prestado = (float)$stmt->fetch()['total'];
                
                $stmt = $pdo->prepare("SELECT COALESCE(SUM(monto), 0) as total FROM abonos WHERE created_at BETWEEN :ini AND :fin AND sync_status = 'synced'");
                $stmt->execute([':ini' => $mesInicio, ':fin' => $mesFin . ' 23:59:59']);
                $recuperado = (float)$stmt->fetch()['total'];
                
                $data['chart_ingresos'][] = [
                    'mes'       => $mes,
                    'prestado'  => $prestado,
                    'recuperado' => $recuperado
                ];
            }
            
            // Últimos abonos registrados
            $stmt = $pdo->query("
                SELECT a.monto, a.fecha_pago, a.hora_pago, a.saldo_despues,
                       c.id as cartulina_id, cl.nombre as cliente_nombre,
                       u.nombre as cobrador_nombre
                FROM abonos a
                INNER JOIN cartulinas c ON a.cartulina_id = c.id
                INNER JOIN clientes cl ON c.cliente_id = cl.id
                LEFT JOIN usuarios u ON a.cobrador_id = u.id
                WHERE a.sync_status = 'synced'
                ORDER BY a.created_at DESC
                LIMIT 10
            ");
            $data['ultimos_abonos'] = $stmt->fetchAll();
            
            // Cartulinas por estado
            $stmt = $pdo->query("
                SELECT estado, COUNT(*) as total, COALESCE(SUM(saldo_actual), 0) as monto
                FROM cartulinas
                GROUP BY estado
            ");
            $data['cartulinas_por_estado'] = $stmt->fetchAll();
            
            Response::success($data);
            
        } catch (PDOException $e) {
            error_log("Error en reports.dashboard: " . $e->getMessage());
            Response::error('Error al obtener métricas del dashboard', 500);
        }
    }
    
    /**
     * GET /api/reports/collector/{id}
     * Reporte detallado de un cobrador
     */
    public function byCollector(string $id): void {
        requireAdmin();
        
        $fechaInicio = $_GET['fecha_inicio'] ?? date('Y-m-d', strtotime('-30 days'));
        $fechaFin = $_GET['fecha_fin'] ?? date('Y-m-d');
        
        try {
            $pdo = getDBConnection();
            
            // Verificar cobrador
            $stmt = $pdo->prepare("SELECT id, nombre, email, telefono, created_at FROM usuarios WHERE id = :id AND rol = 'collector' LIMIT 1");
            $stmt->execute([':id' => $id]);
            $collector = $stmt->fetch();
            
            if (!$collector) {
                Response::error('Cobrador no encontrado', 404);
            }
            
            // Clientes del cobrador
            $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM clientes WHERE cobrador_id = :id AND activo = 1");
            $stmt->execute([':id' => $id]);
            $collector['total_clientes'] = (int)$stmt->fetch()['total'];
            
            // Cartulinas activas
            $stmt = $pdo->prepare("
                SELECT COUNT(*) as total, COALESCE(SUM(c.saldo_actual), 0) as saldo
                FROM cartulinas c
                INNER JOIN clientes cl ON c.cliente_id = cl.id
                WHERE cl.cobrador_id = :id AND c.estado = 'activa'
            ");
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch();
            $collector['cartulinas_activas'] = (int)$row['total'];
            $collector['saldo_pendiente'] = (float)$row['saldo'];
            
            // Montos en el período
            $stmt = $pdo->prepare("
                SELECT COALESCE(SUM(c.monto_inicial), 0) as total
                FROM cartulinas c
                INNER JOIN clientes cl ON c.cliente_id = cl.id
                WHERE cl.cobrador_id = :id AND c.created_at BETWEEN :ini AND :fin
            ");
            $stmt->execute([':id' => $id, ':ini' => $fechaInicio, ':fin' => $fechaFin . ' 23:59:59']);
            $collector['prestado_periodo'] = (float)$stmt->fetch()['total'];
            
            $stmt = $pdo->prepare("
                SELECT COALESCE(SUM(a.monto), 0) as total
                FROM abonos a
                INNER JOIN cartulinas c ON a.cartulina_id = c.id
                INNER JOIN clientes cl ON c.cliente_id = cl.id
                WHERE cl.cobrador_id = :id AND a.created_at BETWEEN :ini AND :fin AND a.sync_status = 'synced'
            ");
            $stmt->execute([':id' => $id, ':ini' => $fechaInicio, ':fin' => $fechaFin . ' 23:59:59']);
            $collector['recuperado_periodo'] = (float)$stmt->fetch()['total'];
            
            // Gráfica mensual del cobrador (últimos 6 meses)
            $collector['chart_mensual'] = [];
            for ($i = 5; $i >= 0; $i--) {
                $mes = date('Y-m', strtotime("- $i months"));
                $mesInicio = "$mes-01";
                $mesFin = date('Y-m-t', strtotime($mesInicio));
                
                $stmt = $pdo->prepare("
                    SELECT COALESCE(SUM(c.monto_inicial), 0) as total
                    FROM cartulinas c INNER JOIN clientes cl ON c.cliente_id = cl.id
                    WHERE cl.cobrador_id = :id AND c.created_at BETWEEN :ini AND :fin
                ");
                $stmt->execute([':id' => $id, ':ini' => $mesInicio, ':fin' => $mesFin . ' 23:59:59']);
                $prestado = (float)$stmt->fetch()['total'];
                
                $stmt = $pdo->prepare("
                    SELECT COALESCE(SUM(a.monto), 0) as total
                    FROM abonos a INNER JOIN cartulinas c ON a.cartulina_id = c.id
                    INNER JOIN clientes cl ON c.cliente_id = cl.id
                    WHERE cl.cobrador_id = :id AND a.created_at BETWEEN :ini AND :fin AND a.sync_status = 'synced'
                ");
                $stmt->execute([':id' => $id, ':ini' => $mesInicio, ':fin' => $mesFin . ' 23:59:59']);
                $recuperado = (float)$stmt->fetch()['total'];
                
                $collector['chart_mensual'][] = [
                    'mes' => $mes, 'prestado' => $prestado, 'recuperado' => $recuperado
                ];
            }
            
            // Últimos abonos registrados por este cobrador
            $stmt = $pdo->prepare("
                SELECT a.monto, a.fecha_pago, a.saldo_despues, cl.nombre as cliente_nombre
                FROM abonos a
                INNER JOIN cartulinas c ON a.cartulina_id = c.id
                INNER JOIN clientes cl ON c.cliente_id = cl.id
                WHERE a.cobrador_id = :id
                ORDER BY a.created_at DESC LIMIT 10
            ");
            $stmt->execute([':id' => $id]);
            $collector['ultimos_abonos'] = $stmt->fetchAll();
            
            Response::success($collector);
            
        } catch (PDOException $e) {
            error_log("Error en reports.byCollector: " . $e->getMessage());
            Response::error('Error al obtener reporte del cobrador', 500);
        }
    }
    
    /**
     * GET /api/reports/client/{id}
     * Reporte detallado de un cliente
     */
    public function byClient(string $id): void {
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
                SELECT cl.*, u.nombre as cobrador_nombre, u.email as cobrador_email
                FROM clientes cl
                LEFT JOIN usuarios u ON cl.cobrador_id = u.id
                WHERE cl.id = :id $whereExtra LIMIT 1
            ");
            $stmt->execute($params);
            $client = $stmt->fetch();
            
            if (!$client) {
                Response::error('Cliente no encontrado', 404);
            }
            
            // Cartulinas del cliente
            $stmt = $pdo->prepare("
                SELECT c.*, 
                    (SELECT COALESCE(SUM(a.monto), 0) FROM abonos a WHERE a.cartulina_id = c.id AND a.sync_status = 'synced') as total_pagado
                FROM cartulinas c
                WHERE c.cliente_id = :cliente_id
                ORDER BY c.created_at DESC
            ");
            $stmt->execute([':cliente_id' => $id]);
            $client['cartulinas'] = $stmt->fetchAll();
            
            // Totales
            $totalPrestado = 0;
            $totalPagado = 0;
            $saldoPendiente = 0;
            
            foreach ($client['cartulinas'] as $c) {
                $totalPrestado += (float)$c['monto_inicial'];
                $totalPagado += (float)$c['total_pagado'];
                if ($c['estado'] === 'activa') {
                    $saldoPendiente += (float)$c['saldo_actual'];
                }
            }
            
            $client['resumen'] = [
                'total_prestado'  => $totalPrestado,
                'total_pagado'    => $totalPagado,
                'saldo_pendiente' => $saldoPendiente,
                'cumplimiento'    => $totalPrestado > 0 ? round(($totalPagado / $totalPrestado) * 100, 1) : 0
            ];
            
            // Historial de abonos (para gráfica de línea)
            $stmt = $pdo->prepare("
                SELECT a.monto, a.fecha_pago, a.saldo_despues, a.created_at
                FROM abonos a
                INNER JOIN cartulinas c ON a.cartulina_id = c.id
                WHERE c.cliente_id = :cliente_id AND a.sync_status = 'synced'
                ORDER BY a.fecha_pago ASC, a.hora_pago ASC
            ");
            $stmt->execute([':cliente_id' => $id]);
            $client['historial_abonos'] = $stmt->fetchAll();
            
            Response::success($client);
            
        } catch (PDOException $e) {
            error_log("Error en reports.byClient: " . $e->getMessage());
            Response::error('Error al obtener reporte del cliente', 500);
        }
    }
    
    /**
     * GET /api/reports/general
     * Reportes generales del sistema
     */
    public function general(): void {
        requireAdmin();
        
        $fechaInicio = $_GET['fecha_inicio'] ?? date('Y-m-d', strtotime('-30 days'));
        $fechaFin = $_GET['fecha_fin'] ?? date('Y-m-d');
        
        try {
            $pdo = getDBConnection();
            $data = [];
            
            // Préstamos activos
            $stmt = $pdo->query("
                SELECT COUNT(*) as total, COALESCE(SUM(saldo_actual), 0) as monto,
                       AVG(interes_porcentaje) as interes_promedio
                FROM cartulinas WHERE estado = 'activa'
            ");
            $data['prestamos_activos'] = $stmt->fetch();
            
            // Cartulinas pagadas en el período
            $stmt = $pdo->prepare("
                SELECT COUNT(*) as total, COALESCE(SUM(monto_inicial), 0) as monto
                FROM cartulinas 
                WHERE estado = 'pagada' AND updated_at BETWEEN :ini AND :fin
            ");
            $stmt->execute([':ini' => $fechaInicio, ':fin' => $fechaFin . ' 23:59:59']);
            $data['pagadas_periodo'] = $stmt->fetch();
            
            // Morosidad: cartulinas activas con saldo > 80% del monto inicial (poco pagadas)
            $stmt = $pdo->query("
                SELECT COUNT(*) as total, COALESCE(SUM(saldo_actual), 0) as monto
                FROM cartulinas 
                WHERE estado = 'activa' AND saldo_actual > monto_inicial * 0.8
            ");
            $data['morosidad'] = $stmt->fetch();
            
            // Recuperación por frecuencia
            $stmt = $pdo->query("
                SELECT frecuencia, COUNT(*) as total, COALESCE(SUM(saldo_actual), 0) as saldo_pendiente
                FROM cartulinas WHERE estado = 'activa'
                GROUP BY frecuencia
            ");
            $data['por_frecuencia'] = $stmt->fetchAll();
            
            // Top cobradores por recuperación
            $stmt = $pdo->prepare("
                SELECT u.nombre, u.email,
                       COUNT(DISTINCT cl.id) as clientes,
                       COALESCE(SUM(a.monto), 0) as total_recuperado
                FROM usuarios u
                LEFT JOIN clientes cl ON cl.cobrador_id = u.id AND cl.activo = 1
                LEFT JOIN cartulinas c ON c.cliente_id = cl.id
                LEFT JOIN abonos a ON a.cartulina_id = c.id AND a.created_at BETWEEN :ini AND :fin AND a.sync_status = 'synced'
                WHERE u.rol = 'collector' AND u.activo = 1
                GROUP BY u.id, u.nombre, u.email
                ORDER BY total_recuperado DESC
                LIMIT 5
            ");
            $stmt->execute([':ini' => $fechaInicio, ':fin' => $fechaFin . ' 23:59:59']);
            $data['top_cobradores'] = $stmt->fetchAll();
            
            // Tendencia mensual (últimos 12 meses)
            $data['tendencia_mensual'] = [];
            for ($i = 11; $i >= 0; $i--) {
                $mes = date('Y-m', strtotime("- $i months"));
                $mesInicio = "$mes-01";
                $mesFin = date('Y-m-t', strtotime($mesInicio));
                
                $stmt = $pdo->prepare("
                    SELECT COALESCE(SUM(monto_inicial), 0) as prestado,
                           (SELECT COALESCE(SUM(monto), 0) FROM abonos WHERE created_at BETWEEN :ini2 AND :fin2 AND sync_status = 'synced') as recuperado
                    FROM cartulinas WHERE created_at BETWEEN :ini AND :fin
                ");
                $stmt->execute([
                    ':ini' => $mesInicio, ':fin' => $mesFin . ' 23:59:59',
                    ':ini2' => $mesInicio, ':fin2' => $mesFin . ' 23:59:59'
                ]);
                $row = $stmt->fetch();
                
                $data['tendencia_mensual'][] = [
                    'mes' => $mes, 'prestado' => (float)$row['prestado'], 'recuperado' => (float)$row['recuperado']
                ];
            }
            
            Response::success($data);
            
        } catch (PDOException $e) {
            error_log("Error en reports.general: " . $e->getMessage());
            Response::error('Error al obtener reportes generales', 500);
        }
    }
    
    /**
     * GET /api/reports/export
     * Exportar reportes a CSV
     */
    public function export(): void {
        requireAdmin();
        
        $tipo = $_GET['tipo'] ?? 'general';
        $fechaInicio = $_GET['fecha_inicio'] ?? date('Y-m-d', strtotime('-30 days'));
        $fechaFin = $_GET['fecha_fin'] ?? date('Y-m-d');
        
        try {
            $pdo = getDBConnection();
            
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="reporte_' . $tipo . '_' . date('Y-m-d') . '.csv"');
            
            $output = fopen('php://output', 'w');
            
            // BOM UTF-8 para Excel
            fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
            
            // Usar ; como separador para Excel español
            $delimiter = ';';
            $enclosure = '"';
            
            if ($tipo === 'cobradores') {
                fputcsv($output, ['Cobrador', 'Email', 'Clientes', 'Cartulinas Activas', 'Prestado', 'Recuperado', 'Saldo Pendiente'], $delimiter, $enclosure);
                
                $stmt = $pdo->query("
                    SELECT u.nombre, u.email,
                           (SELECT COUNT(*) FROM clientes WHERE cobrador_id = u.id AND activo = 1) as clientes,
                           (SELECT COUNT(*) FROM cartulinas c INNER JOIN clientes cl ON c.cliente_id = cl.id WHERE cl.cobrador_id = u.id AND c.estado = 'activa') as cartulinas,
                           (SELECT COALESCE(SUM(c.monto_inicial), 0) FROM cartulinas c INNER JOIN clientes cl ON c.cliente_id = cl.id WHERE cl.cobrador_id = u.id) as prestado,
                           (SELECT COALESCE(SUM(a.monto), 0) FROM abonos a INNER JOIN cartulinas c ON a.cartulina_id = c.id INNER JOIN clientes cl ON c.cliente_id = cl.id WHERE cl.cobrador_id = u.id AND a.sync_status = 'synced') as recuperado,
                           (SELECT COALESCE(SUM(c.saldo_actual), 0) FROM cartulinas c INNER JOIN clientes cl ON c.cliente_id = cl.id WHERE cl.cobrador_id = u.id AND c.estado = 'activa') as pendiente
                    FROM usuarios u WHERE u.rol = 'collector' AND u.activo = 1
                    ORDER BY recuperado DESC
                ");
                
                while ($row = $stmt->fetch()) {
                    fputcsv($output, [
                        $row['nombre'], $row['email'],
                        (int)$row['clientes'], (int)$row['cartulinas'],
                        number_format($row['prestado'], 2, '.', ''),
                        number_format($row['recuperado'], 2, '.', ''),
                        number_format($row['pendiente'], 2, '.', '')
                    ], $delimiter, $enclosure);
                }
                
            } elseif ($tipo === 'clientes') {
                fputcsv($output, ['Cliente', 'Identificación', 'Teléfono', 'Cobrador', 'Total Prestado', 'Total Pagado', 'Saldo Pendiente'], $delimiter, $enclosure);
                
                $stmt = $pdo->query("
                    SELECT cl.nombre, cl.identificacion, cl.telefono, u.nombre as cobrador,
                           (SELECT COALESCE(SUM(monto_inicial), 0) FROM cartulinas WHERE cliente_id = cl.id) as prestado,
                           (SELECT COALESCE(SUM(a.monto), 0) FROM abonos a INNER JOIN cartulinas c ON a.cartulina_id = c.id WHERE c.cliente_id = cl.id AND a.sync_status = 'synced') as pagado,
                           (SELECT COALESCE(SUM(saldo_actual), 0) FROM cartulinas WHERE cliente_id = cl.id AND estado = 'activa') as pendiente
                    FROM clientes cl
                    LEFT JOIN usuarios u ON cl.cobrador_id = u.id
                    WHERE cl.activo = 1
                    ORDER BY prestado DESC
                ");
                
                while ($row = $stmt->fetch()) {
                    fputcsv($output, [
                        $row['nombre'], $row['identificacion'], $row['telefono'], $row['cobrador'],
                        number_format($row['prestado'], 2, '.', ''),
                        number_format($row['pagado'], 2, '.', ''),
                        number_format($row['pendiente'], 2, '.', '')
                    ], $delimiter, $enclosure);
                }
                
            } else {
                // General
                fputcsv($output, ['Métrica', 'Valor'], $delimiter, $enclosure);
                
                $stmt = $pdo->query("SELECT COUNT(*) as total FROM clientes WHERE activo = 1");
                fputcsv($output, ['Total Clientes Activos', $stmt->fetch()['total']], $delimiter, $enclosure);
                
                $stmt = $pdo->query("SELECT COUNT(*) as total, COALESCE(SUM(saldo_actual), 0) as monto FROM cartulinas WHERE estado = 'activa'");
                $row = $stmt->fetch();
                fputcsv($output, ['Cartulinas Activas', $row['total']], $delimiter, $enclosure);
                fputcsv($output, ['Saldo Pendiente Total', number_format($row['monto'], 2, '.', '')], $delimiter, $enclosure);
                
                $stmt = $pdo->query("SELECT COALESCE(SUM(monto), 0) as total FROM abonos WHERE sync_status = 'synced'");
                fputcsv($output, ['Total Recuperado', number_format($stmt->fetch()['total'], 2, '.', '')], $delimiter, $enclosure);
                
                fputcsv($output, [], $delimiter, $enclosure);
                fputcsv($output, ['Fecha de exportación', date('Y-m-d H:i:s')], $delimiter, $enclosure);
                fputcsv($output, ['Período', "$fechaInicio a $fechaFin"], $delimiter, $enclosure);
            }
            
            fclose($output);
            exit;
            
        } catch (Exception $e) {
            error_log("Error en reports.export: " . $e->getMessage());
            Response::error('Error al exportar reporte', 500);
        }
    }
}
