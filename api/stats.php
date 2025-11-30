<?php
/**
 * CarTracker - API de Estadísticas
 * 
 * Endpoints:
 *   GET  ?action=summary             - Resumen general
 *   GET  ?action=monthly             - Datos mensuales (últimos 12 meses)
 *   GET  ?action=vehicles            - Estadísticas de vehículos
 *   GET  ?action=rentals             - Estadísticas de rentas
 *   GET  ?action=maintenances        - Estadísticas de mantenimientos
 *   GET  ?action=financial           - Resumen financiero
 *   GET  ?action=export&type={type}  - Exportar datos (CSV)
 * 
 * @package CarTracker
 * @version 1.0.0
 */

require_once __DIR__ . '/../config.php';

header('Content-Type: application/json; charset=utf-8');

// Verificar autenticación
Middleware::apiRequireAuth();

$jsonHandler = new JsonHandler();
$action = $_GET['action'] ?? 'summary';

try {
    // Cargar todos los datos
    $vehicles = $jsonHandler->read('vehicles');
    $rentals = $jsonHandler->read('rentals');
    $maintenances = $jsonHandler->read('maintenances');
    
    switch ($action) {
        case 'summary':
            jsonResponse(getSummaryStats($vehicles, $rentals, $maintenances));
            break;
            
        case 'monthly':
            jsonResponse(getMonthlyStats($rentals, $maintenances));
            break;
            
        case 'vehicles':
            jsonResponse(getVehicleStats($vehicles, $rentals, $maintenances));
            break;
            
        case 'rentals':
            jsonResponse(getRentalStats($rentals));
            break;
            
        case 'maintenances':
            jsonResponse(getMaintenanceStats($maintenances));
            break;
            
        case 'financial':
            jsonResponse(getFinancialStats($rentals, $maintenances));
            break;
            
        case 'export':
            $type = $_GET['type'] ?? 'rentals';
            exportToCSV($type, $vehicles, $rentals, $maintenances);
            break;
            
        default:
            jsonResponse(['success' => false, 'message' => 'Acción no válida'], 400);
    }
    
} catch (Exception $e) {
    jsonResponse(['success' => false, 'message' => $e->getMessage()], 500);
}

/**
 * Obtener estadísticas resumen
 */
function getSummaryStats(array $vehicles, array $rentals, array $maintenances): array
{
    // Vehículos por estado
    $vehiclesByStatus = [
        'available' => 0,
        'rented' => 0,
        'maintenance' => 0,
        'unavailable' => 0
    ];
    
    foreach ($vehicles as $v) {
        $status = $v['status'] ?? 'unavailable';
        if (isset($vehiclesByStatus[$status])) {
            $vehiclesByStatus[$status]++;
        }
    }
    
    // Ingresos totales
    $totalIncome = 0;
    $completedRentals = 0;
    $activeRentals = 0;
    $pendingRentals = 0;
    
    foreach ($rentals as $r) {
        $status = $r['status'] ?? '';
        
        if ($status === 'completed') {
            $totalIncome += floatval($r['total_amount'] ?? 0);
            $completedRentals++;
        } elseif ($status === 'active') {
            $activeRentals++;
        } elseif ($status === 'pending') {
            $pendingRentals++;
        }
    }
    
    // Gastos de mantenimiento
    $totalMaintenanceCost = 0;
    $completedMaintenances = 0;
    $pendingMaintenances = 0;
    
    foreach ($maintenances as $m) {
        $status = $m['status'] ?? 'completed';
        
        if ($status === 'completed') {
            $totalMaintenanceCost += floatval($m['total_cost'] ?? $m['cost'] ?? 0);
            $completedMaintenances++;
        } elseif (in_array($status, ['pending', 'in_progress'])) {
            $pendingMaintenances++;
        }
    }
    
    // Ingresos del mes actual
    $currentMonth = date('Y-m');
    $monthlyIncome = 0;
    $monthlyCost = 0;
    
    foreach ($rentals as $r) {
        if (($r['status'] ?? '') === 'completed') {
            $rentalMonth = substr($r['checkin_date'] ?? '', 0, 7);
            if ($rentalMonth === $currentMonth) {
                $monthlyIncome += floatval($r['total_amount'] ?? 0);
            }
        }
    }
    
    foreach ($maintenances as $m) {
        if (($m['status'] ?? 'completed') === 'completed') {
            $maintenanceMonth = substr($m['date'] ?? '', 0, 7);
            if ($maintenanceMonth === $currentMonth) {
                $monthlyCost += floatval($m['total_cost'] ?? $m['cost'] ?? 0);
            }
        }
    }
    
    // Kilómetros totales de la flota
    $totalMileage = array_sum(array_column($vehicles, 'current_mileage'));
    
    return [
        'success' => true,
        'data' => [
            'vehicles' => [
                'total' => count($vehicles),
                'by_status' => $vehiclesByStatus,
                'total_mileage' => $totalMileage
            ],
            'rentals' => [
                'total' => count($rentals),
                'completed' => $completedRentals,
                'active' => $activeRentals,
                'pending' => $pendingRentals
            ],
            'maintenances' => [
                'total' => count($maintenances),
                'completed' => $completedMaintenances,
                'pending' => $pendingMaintenances
            ],
            'financial' => [
                'total_income' => $totalIncome,
                'total_expenses' => $totalMaintenanceCost,
                'balance' => $totalIncome - $totalMaintenanceCost,
                'monthly_income' => $monthlyIncome,
                'monthly_expenses' => $monthlyCost,
                'monthly_balance' => $monthlyIncome - $monthlyCost
            ]
        ]
    ];
}

/**
 * Obtener estadísticas mensuales (últimos 12 meses)
 */
function getMonthlyStats(array $rentals, array $maintenances): array
{
    $months = [];
    $monthlyData = [];
    
    // Nombres de meses en español
    $monthNames = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
    
    // Generar últimos 12 meses
    for ($i = 11; $i >= 0; $i--) {
        $month = date('Y-m', strtotime("-$i months"));
        $timestamp = strtotime($month . '-01');
        $monthIndex = intval(date('n', $timestamp)) - 1;
        $label = $monthNames[$monthIndex] . ' ' . date('Y', $timestamp);
        
        $months[] = $month;
        $monthlyData[$month] = [
            'month' => $month,
            'label' => $label,
            'income' => 0,
            'expenses' => 0,
            'rentals_count' => 0,
            'maintenances_count' => 0,
            'km_traveled' => 0
        ];
    }
    
    // Procesar rentas
    foreach ($rentals as $r) {
        if (($r['status'] ?? '') !== 'completed') continue;
        
        $month = substr($r['checkin_date'] ?? '', 0, 7);
        if (isset($monthlyData[$month])) {
            $monthlyData[$month]['income'] += floatval($r['total_amount'] ?? 0);
            $monthlyData[$month]['rentals_count']++;
            $monthlyData[$month]['km_traveled'] += intval($r['km_traveled'] ?? 0);
        }
    }
    
    // Procesar mantenimientos
    foreach ($maintenances as $m) {
        if (($m['status'] ?? 'completed') !== 'completed') continue;
        
        $month = substr($m['date'] ?? '', 0, 7);
        if (isset($monthlyData[$month])) {
            $monthlyData[$month]['expenses'] += floatval($m['total_cost'] ?? $m['cost'] ?? 0);
            $monthlyData[$month]['maintenances_count']++;
        }
    }
    
    // Calcular balance y formato para gráficas
    $labels = [];
    $incomeData = [];
    $expensesData = [];
    $balanceData = [];
    $rentalsCountData = [];
    
    foreach ($months as $month) {
        $data = $monthlyData[$month];
        $data['balance'] = $data['income'] - $data['expenses'];
        
        // Para formato español del mes
        $timestamp = strtotime($month . '-01');
        $monthNames = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
        $monthIndex = intval(date('n', $timestamp)) - 1;
        $labels[] = $monthNames[$monthIndex] . ' ' . date('y', $timestamp);
        
        $incomeData[] = round($data['income'], 2);
        $expensesData[] = round($data['expenses'], 2);
        $balanceData[] = round($data['balance'], 2);
        $rentalsCountData[] = $data['rentals_count'];
        
        $monthlyData[$month] = $data;
    }
    
    return [
        'success' => true,
        'data' => [
            'months' => array_values($monthlyData),
            'chart' => [
                'labels' => $labels,
                'income' => $incomeData,
                'expenses' => $expensesData,
                'balance' => $balanceData,
                'rentals_count' => $rentalsCountData
            ]
        ]
    ];
}

/**
 * Obtener estadísticas de vehículos
 */
function getVehicleStats(array $vehicles, array $rentals, array $maintenances): array
{
    $vehicleStats = [];
    
    foreach ($vehicles as $v) {
        $vehicleId = $v['id'];
        
        // Rentas del vehículo
        $vehicleRentals = array_filter($rentals, fn($r) => ($r['vehicle_id'] ?? '') === $vehicleId);
        $completedRentals = array_filter($vehicleRentals, fn($r) => ($r['status'] ?? '') === 'completed');
        
        $totalIncome = array_sum(array_map(fn($r) => floatval($r['total_amount'] ?? 0), $completedRentals));
        $totalKm = array_sum(array_map(fn($r) => intval($r['km_traveled'] ?? 0), $completedRentals));
        
        // Mantenimientos del vehículo
        $vehicleMaintenances = array_filter($maintenances, fn($m) => ($m['vehicle_id'] ?? '') === $vehicleId);
        $completedMaint = array_filter($vehicleMaintenances, fn($m) => ($m['status'] ?? 'completed') === 'completed');
        
        $totalCost = array_sum(array_map(fn($m) => floatval($m['total_cost'] ?? $m['cost'] ?? 0), $completedMaint));
        
        $vehicleStats[] = [
            'id' => $vehicleId,
            'plate' => $v['plate'] ?? 'N/A',
            'name' => ($v['brand'] ?? '') . ' ' . ($v['model'] ?? ''),
            'status' => $v['status'] ?? 'unavailable',
            'current_mileage' => $v['current_mileage'] ?? 0,
            'rate_per_km' => $v['rate_per_km'] ?? 0,
            'rentals_count' => count($completedRentals),
            'total_income' => $totalIncome,
            'total_km_rented' => $totalKm,
            'maintenances_count' => count($completedMaint),
            'total_maintenance_cost' => $totalCost,
            'profit' => $totalIncome - $totalCost
        ];
    }
    
    // Ordenar por ganancia
    usort($vehicleStats, fn($a, $b) => $b['profit'] <=> $a['profit']);
    
    // Top 5 vehículos más rentables
    $topVehicles = array_slice($vehicleStats, 0, 5);
    
    // Por tipo/marca
    $byBrand = [];
    foreach ($vehicles as $v) {
        $brand = $v['brand'] ?? 'Otro';
        if (!isset($byBrand[$brand])) {
            $byBrand[$brand] = 0;
        }
        $byBrand[$brand]++;
    }
    
    return [
        'success' => true,
        'data' => [
            'vehicles' => $vehicleStats,
            'top_profitable' => $topVehicles,
            'by_brand' => $byBrand
        ]
    ];
}

/**
 * Obtener estadísticas de rentas
 */
function getRentalStats(array $rentals): array
{
    $byStatus = [
        'pending' => 0,
        'active' => 0,
        'completed' => 0,
        'cancelled' => 0
    ];
    
    $totalKm = 0;
    $totalAmount = 0;
    $avgRentalDuration = 0;
    $durations = [];
    
    foreach ($rentals as $r) {
        $status = $r['status'] ?? 'pending';
        if (isset($byStatus[$status])) {
            $byStatus[$status]++;
        }
        
        if ($status === 'completed') {
            $totalKm += intval($r['km_traveled'] ?? 0);
            $totalAmount += floatval($r['total_amount'] ?? 0);
            
            // Calcular duración
            if (!empty($r['checkout_date']) && !empty($r['checkin_date'])) {
                $start = new DateTime($r['checkout_date']);
                $end = new DateTime($r['checkin_date']);
                $durations[] = $start->diff($end)->days + 1;
            }
        }
    }
    
    if (!empty($durations)) {
        $avgRentalDuration = round(array_sum($durations) / count($durations), 1);
    }
    
    // Rentas por día de la semana
    $byDayOfWeek = array_fill(0, 7, 0);
    $dayNames = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
    
    foreach ($rentals as $r) {
        if (!empty($r['checkout_date'])) {
            $dayOfWeek = date('w', strtotime($r['checkout_date']));
            $byDayOfWeek[$dayOfWeek]++;
        }
    }
    
    return [
        'success' => true,
        'data' => [
            'total' => count($rentals),
            'by_status' => $byStatus,
            'total_km' => $totalKm,
            'total_amount' => $totalAmount,
            'avg_amount' => $byStatus['completed'] > 0 ? round($totalAmount / $byStatus['completed'], 2) : 0,
            'avg_km' => $byStatus['completed'] > 0 ? round($totalKm / $byStatus['completed']) : 0,
            'avg_duration_days' => $avgRentalDuration,
            'by_day_of_week' => [
                'labels' => $dayNames,
                'data' => $byDayOfWeek
            ]
        ]
    ];
}

/**
 * Obtener estadísticas de mantenimientos
 */
function getMaintenanceStats(array $maintenances): array
{
    $byType = [];
    $byStatus = [
        'pending' => 0,
        'in_progress' => 0,
        'completed' => 0,
        'cancelled' => 0
    ];
    
    $totalCost = 0;
    $costByType = [];
    
    // Tipos de mantenimiento
    $types = [
        'preventive' => 'Preventivo',
        'corrective' => 'Correctivo',
        'emergency' => 'Emergencia',
        'inspection' => 'Inspección',
        'upgrade' => 'Mejora'
    ];
    
    foreach ($types as $key => $name) {
        $byType[$key] = 0;
        $costByType[$key] = 0;
    }
    
    foreach ($maintenances as $m) {
        $type = $m['type'] ?? 'preventive';
        $status = $m['status'] ?? 'completed';
        $cost = floatval($m['total_cost'] ?? $m['cost'] ?? 0);
        
        if (isset($byType[$type])) {
            $byType[$type]++;
            $costByType[$type] += $cost;
        }
        
        if (isset($byStatus[$status])) {
            $byStatus[$status]++;
        }
        
        if ($status === 'completed') {
            $totalCost += $cost;
        }
    }
    
    return [
        'success' => true,
        'data' => [
            'total' => count($maintenances),
            'by_type' => $byType,
            'by_status' => $byStatus,
            'total_cost' => $totalCost,
            'cost_by_type' => $costByType,
            'avg_cost' => $byStatus['completed'] > 0 ? round($totalCost / $byStatus['completed'], 2) : 0,
            'type_labels' => array_values($types)
        ]
    ];
}

/**
 * Obtener estadísticas financieras detalladas
 */
function getFinancialStats(array $rentals, array $maintenances): array
{
    $currentYear = date('Y');
    $lastYear = $currentYear - 1;
    
    $yearlyData = [
        $lastYear => ['income' => 0, 'expenses' => 0],
        $currentYear => ['income' => 0, 'expenses' => 0]
    ];
    
    foreach ($rentals as $r) {
        if (($r['status'] ?? '') !== 'completed') continue;
        
        $year = substr($r['checkin_date'] ?? '', 0, 4);
        if (isset($yearlyData[$year])) {
            $yearlyData[$year]['income'] += floatval($r['total_amount'] ?? 0);
        }
    }
    
    foreach ($maintenances as $m) {
        if (($m['status'] ?? 'completed') !== 'completed') continue;
        
        $year = substr($m['date'] ?? '', 0, 4);
        if (isset($yearlyData[$year])) {
            $yearlyData[$year]['expenses'] += floatval($m['total_cost'] ?? $m['cost'] ?? 0);
        }
    }
    
    // Calcular crecimiento
    $incomeGrowth = 0;
    $expenseGrowth = 0;
    
    if ($yearlyData[$lastYear]['income'] > 0) {
        $incomeGrowth = round((($yearlyData[$currentYear]['income'] - $yearlyData[$lastYear]['income']) / $yearlyData[$lastYear]['income']) * 100, 1);
    }
    
    if ($yearlyData[$lastYear]['expenses'] > 0) {
        $expenseGrowth = round((($yearlyData[$currentYear]['expenses'] - $yearlyData[$lastYear]['expenses']) / $yearlyData[$lastYear]['expenses']) * 100, 1);
    }
    
    return [
        'success' => true,
        'data' => [
            'yearly' => $yearlyData,
            'current_year' => $currentYear,
            'income_growth' => $incomeGrowth,
            'expense_growth' => $expenseGrowth,
            'total_income' => $yearlyData[$currentYear]['income'],
            'total_expenses' => $yearlyData[$currentYear]['expenses'],
            'profit' => $yearlyData[$currentYear]['income'] - $yearlyData[$currentYear]['expenses'],
            'profit_margin' => $yearlyData[$currentYear]['income'] > 0 
                ? round((($yearlyData[$currentYear]['income'] - $yearlyData[$currentYear]['expenses']) / $yearlyData[$currentYear]['income']) * 100, 1) 
                : 0
        ]
    ];
}

/**
 * Exportar datos a CSV
 */
function exportToCSV(string $type, array $vehicles, array $rentals, array $maintenances): void
{
    $filename = $type . '_' . date('Y-m-d_His') . '.csv';
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    $output = fopen('php://output', 'w');
    
    // BOM para UTF-8
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
    
    switch ($type) {
        case 'vehicles':
            fputcsv($output, ['Placa', 'Marca', 'Modelo', 'Año', 'Estado', 'Kilometraje', 'Tarifa/Km']);
            foreach ($vehicles as $v) {
                fputcsv($output, [
                    $v['plate'] ?? '',
                    $v['brand'] ?? '',
                    $v['model'] ?? '',
                    $v['year'] ?? '',
                    $v['status'] ?? '',
                    $v['current_mileage'] ?? 0,
                    $v['rate_per_km'] ?? 0
                ]);
            }
            break;
            
        case 'rentals':
            fputcsv($output, ['ID', 'Vehículo', 'Cliente', 'Fecha Salida', 'Fecha Retorno', 'Km Inicial', 'Km Final', 'Km Recorridos', 'Total', 'Estado']);
            foreach ($rentals as $r) {
                fputcsv($output, [
                    $r['id'] ?? '',
                    $r['vehicle_id'] ?? '',
                    $r['client_name'] ?? '',
                    $r['checkout_date'] ?? '',
                    $r['checkin_date'] ?? '',
                    $r['km_initial'] ?? 0,
                    $r['km_final'] ?? 0,
                    $r['km_traveled'] ?? 0,
                    $r['total_amount'] ?? 0,
                    $r['status'] ?? ''
                ]);
            }
            break;
            
        case 'maintenances':
            fputcsv($output, ['ID', 'Vehículo', 'Tipo', 'Descripción', 'Fecha', 'Kilometraje', 'Costo Total', 'Estado']);
            foreach ($maintenances as $m) {
                fputcsv($output, [
                    $m['id'] ?? '',
                    $m['vehicle_id'] ?? '',
                    $m['type'] ?? '',
                    $m['description'] ?? '',
                    $m['date'] ?? '',
                    $m['mileage'] ?? 0,
                    $m['total_cost'] ?? $m['cost'] ?? 0,
                    $m['status'] ?? ''
                ]);
            }
            break;
            
        case 'financial':
            fputcsv($output, ['Mes', 'Ingresos', 'Gastos', 'Balance']);
            
            // Últimos 12 meses
            for ($i = 11; $i >= 0; $i--) {
                $month = date('Y-m', strtotime("-$i months"));
                $income = 0;
                $expenses = 0;
                
                foreach ($rentals as $r) {
                    if (($r['status'] ?? '') === 'completed') {
                        if (substr($r['checkin_date'] ?? '', 0, 7) === $month) {
                            $income += floatval($r['total_amount'] ?? 0);
                        }
                    }
                }
                
                foreach ($maintenances as $m) {
                    if (($m['status'] ?? 'completed') === 'completed') {
                        if (substr($m['date'] ?? '', 0, 7) === $month) {
                            $expenses += floatval($m['total_cost'] ?? $m['cost'] ?? 0);
                        }
                    }
                }
                
                fputcsv($output, [$month, $income, $expenses, $income - $expenses]);
            }
            break;
    }
    
    fclose($output);
    exit;
}
