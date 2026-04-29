<?php
/**
 * ReportManager.php - Gestión de Reportes y Exportaciones
 * 
 * Genera reportes consolidados de rentas, mantenimientos, costos y kilometraje.
 * Soporta exportación a CSV y HTML para impresión.
 * 
 * Tipos de reportes:
 * - rentals: Reporte de salidas/rentas
 * - maintenances: Reporte de mantenimientos
 * - costs: Reporte de costos consolidados
 * - mileage: Reporte de kilometraje
 * - vehicles: Reporte de estado de vehículos
 * - summary: Reporte resumen ejecutivo
 */

class ReportManager
{
    private JsonHandler $jsonHandler;
    private VehicleManager $vehicleManager;
    private RentalManager $rentalManager;
    private AreaManager $areaManager;
    
    /**
     * Constructor
     */
    public function __construct()
    {
        $this->jsonHandler = new JsonHandler();
        $this->vehicleManager = new VehicleManager();
        $this->rentalManager = new RentalManager();
        $this->areaManager = new AreaManager();
    }

    /**
     * Convertir fecha flexible a timestamp (incluye dd/MM/yyyy con hora).
     */
    private function parseDateToTimestamp(?string $value): int
    {
        return RentalManager::parseDateToTimestamp($value);
    }

    /**
     * Obtener timestamp de salida priorizando departure.datetime.
     */
    private function getDepartureTimestamp(array $record): int
    {
        $raw = $record['departure']['datetime'] ?? ($record['departure_datetime'] ?? ($record['created_at'] ?? ''));
        return $this->parseDateToTimestamp($raw);
    }

    /**
     * Obtener fecha Y-m-d desde salida para comparar rangos.
     */
    private function getDepartureDateYmd(array $record): string
    {
        $timestamp = $this->getDepartureTimestamp($record);
        return $timestamp > 0 ? date('Y-m-d', $timestamp) : '';
    }
    
    /**
     * Obtener tipos de reportes disponibles
     */
    public static function getReportTypes(): array
    {
        return [
            'rentals' => [
                'label' => 'Salidas y Rentas',
                'icon' => 'bi-key',
                'description' => 'Historial de salidas, rentas y diligencias'
            ],
            'maintenances' => [
                'label' => 'Mantenimientos',
                'icon' => 'bi-tools',
                'description' => 'Registro de mantenimientos preventivos y correctivos'
            ],
            'costs' => [
                'label' => 'Costos Consolidados',
                'icon' => 'bi-currency-dollar',
                'description' => 'Análisis de costos por vehículo y área'
            ],
            'mileage' => [
                'label' => 'Kilometraje',
                'icon' => 'bi-speedometer2',
                'description' => 'Reporte de kilometraje recorrido por vehículo'
            ],
            'vehicles' => [
                'label' => 'Estado de Vehículos',
                'icon' => 'bi-car-front',
                'description' => 'Estado actual y estadísticas de la flota'
            ],
            'summary' => [
                'label' => 'Resumen Ejecutivo',
                'icon' => 'bi-graph-up',
                'description' => 'Resumen general con métricas clave'
            ]
        ];
    }
    
    /**
     * Generar reporte según tipo y filtros
     */
    public function generateReport(string $type, array $filters = []): array
    {
        // Validar fechas
        $startDate = $filters['start_date'] ?? date('Y-m-01'); // Primer día del mes
        $endDate = $filters['end_date'] ?? date('Y-m-d'); // Hoy
        $areaIds = $filters['area_ids'] ?? [];
        $vehicleIds = $filters['vehicle_ids'] ?? [];
        
        switch ($type) {
            case 'rentals':
                return $this->generateRentalsReport($startDate, $endDate, $areaIds, $vehicleIds);
            case 'maintenances':
                return $this->generateMaintenancesReport($startDate, $endDate, $areaIds, $vehicleIds);
            case 'costs':
                return $this->generateCostsReport($startDate, $endDate, $areaIds, $vehicleIds);
            case 'mileage':
                return $this->generateMileageReport($startDate, $endDate, $areaIds, $vehicleIds);
            case 'vehicles':
                return $this->generateVehiclesReport($areaIds, $vehicleIds);
            case 'summary':
                return $this->generateSummaryReport($startDate, $endDate, $areaIds, $vehicleIds);
            default:
                throw new Exception("Tipo de reporte no válido: $type");
        }
    }
    
    /**
     * Reporte de Salidas y Rentas
     */
    private function generateRentalsReport(string $startDate, string $endDate, array $areaIds, array $vehicleIds): array
    {
        $rentals = $this->rentalManager->getAll(false); // Incluir todas (activas e inactivas)
        $vehicles = $this->vehicleManager->getAll(false);
        $areas = $this->areaManager->getAll();
        
        // Crear mapas para búsqueda rápida
        $vehicleMap = array_column($vehicles, null, 'id');
        $areaMap = array_column($areas, null, 'id');
        
        // Filtrar por fechas y criterios
        $filteredRentals = array_filter($rentals, function($rental) use ($startDate, $endDate, $areaIds, $vehicleIds, $vehicleMap) {
            // Filtrar por fecha
            $rentalDate = $this->getDepartureDateYmd($rental);
            if ($rentalDate < $startDate || $rentalDate > $endDate) {
                return false;
            }
            
            // Filtrar por área
            if (!empty($areaIds)) {
                $vehicleAreaId = $vehicleMap[$rental['vehicle_id']]['area_id'] ?? null;
                if (!in_array($vehicleAreaId, $areaIds)) {
                    return false;
                }
            }
            
            // Filtrar por vehículo
            if (!empty($vehicleIds) && !in_array($rental['vehicle_id'], $vehicleIds)) {
                return false;
            }
            
            return true;
        });
        
        // Procesar datos para el reporte
        $data = [];
        $totals = [
            'count' => 0,
            'km_total' => 0,
            'revenue' => 0,
            'expenses' => 0,
            'by_type' => ['rental' => 0, 'errand' => 0, 'maintenance' => 0, 'other' => 0],
            'by_status' => ['active' => 0, 'in_progress' => 0, 'returned' => 0, 'cancelled' => 0]
        ];
        
        foreach ($filteredRentals as $rental) {
            $vehicle = $vehicleMap[$rental['vehicle_id']] ?? null;
            $area = $vehicle ? ($areaMap[$vehicle['area_id']] ?? null) : null;
            
            $kmTraveled = 0;
            $totalAmount = 0;
            
            if ($rental['status'] === 'returned') {
                $kmTraveled = ($rental['return']['odometer'] ?? 0) - ($rental['departure']['odometer'] ?? 0);
                $totalAmount = $rental['return']['total_amount'] ?? 0;
            }

            $departureRaw = $rental['departure']['datetime'] ?? ($rental['departure_datetime'] ?? '');
            $departureTs = $this->parseDateToTimestamp($departureRaw);
            
            $data[] = [
                'id' => $rental['id'],
                'date' => $departureTs > 0 ? date('d/m/Y H:i', $departureTs) : '-',
                'date_order' => $departureTs,
                'vehicle' => $vehicle ? ($vehicle['brand'] . ' ' . $vehicle['model']) : 'N/A',
                'plate' => $vehicle['plate'] ?? 'N/A',
                'area' => $area['name'] ?? 'Sin área',
                'trip_type' => $rental['trip_type'] ?? 'other',
                'trip_type_label' => $this->getTripTypeLabel($rental['trip_type'] ?? 'other'),
                'client' => $rental['client']['name'] ?? $rental['internal']['responsible'] ?? 'N/A',
                'destination' => $rental['internal']['destination'] ?? $rental['destination'] ?? '-',
                'km_start' => $rental['departure']['odometer'] ?? 0,
                'km_end' => $rental['return']['odometer'] ?? 0,
                'km_traveled' => $kmTraveled,
                'rate' => $rental['departure']['rate_per_km'] ?? 0,
                'total' => $totalAmount,
                'status' => $rental['status'] ?? 'in_progress',
                'status_label' => $this->getStatusLabel($rental['status'] ?? 'in_progress')
            ];
            
            // Acumular totales
            $tripType = $rental['trip_type'] ?? 'other';
            if (!isset($totals['by_type'][$tripType])) {
                $totals['by_type'][$tripType] = 0;
            }

            $status = $rental['status'] ?? 'in_progress';
            if (!isset($totals['by_status'][$status])) {
                $totals['by_status'][$status] = 0;
            }

            $totals['count']++;
            $totals['km_total'] += $kmTraveled;
            $totals['revenue'] += $totalAmount;
            $totals['by_type'][$tripType]++;
            $totals['by_status'][$status]++;
        }

        usort($data, fn($a, $b) => (($b['date_order'] ?? 0) <=> ($a['date_order'] ?? 0)));
        
        return [
            'type' => 'rentals',
            'title' => 'Reporte de Salidas y Rentas',
            'period' => "$startDate al $endDate",
            'generated_at' => date('Y-m-d H:i:s'),
            'data' => $data,
            'totals' => $totals,
            'columns' => [
                'date' => 'Fecha',
                'plate' => 'Placa',
                'vehicle' => 'Vehículo',
                'area' => 'Área',
                'trip_type_label' => 'Tipo',
                'client' => 'Cliente/Responsable',
                'destination' => 'Destino',
                'km_traveled' => 'Km Recorridos',
                'total' => 'Total',
                'status_label' => 'Estado'
            ]
        ];
    }
    
    /**
     * Reporte de Mantenimientos (Sistema Unificado)
     * Ahora lee del archivo rentals.json filtrando trip_type='maintenance'
     */
    private function generateMaintenancesReport(string $startDate, string $endDate, array $areaIds, array $vehicleIds): array
    {
        // Leer del sistema unificado de rentas
        $allRentals = $this->jsonHandler->read('rentals') ?? [];
        // Filtrar solo mantenimientos
        $maintenances = array_filter($allRentals, fn($r) => ($r['trip_type'] ?? '') === 'maintenance');
        
        $vehicles = $this->vehicleManager->getAll(false);
        $areas = $this->areaManager->getAll();
        
        $vehicleMap = array_column($vehicles, null, 'id');
        $areaMap = array_column($areas, null, 'id');
        
        // Filtrar mantenimientos
        $filtered = array_filter($maintenances, function($m) use ($startDate, $endDate, $areaIds, $vehicleIds, $vehicleMap) {
            // Usar fecha de salida como fecha del mantenimiento
            $mDate = $this->getDepartureDateYmd($m);
            if ($mDate < $startDate || $mDate > $endDate) {
                return false;
            }
            
            // Excluir eliminados
            if ($m['deleted'] ?? false) {
                return false;
            }
            
            if (!empty($areaIds)) {
                $vehicleAreaId = $vehicleMap[$m['vehicle_id']]['area_id'] ?? null;
                if (!in_array($vehicleAreaId, $areaIds)) {
                    return false;
                }
            }
            
            if (!empty($vehicleIds) && !in_array($m['vehicle_id'], $vehicleIds)) {
                return false;
            }
            
            return true;
        });
        
        $data = [];
        $totals = [
            'count' => 0,
            'total_cost' => 0,
            'total_estimated_cost' => 0,
            'total_actual_cost' => 0,
            'by_type' => ['preventive' => 0, 'corrective' => 0, 'inspection' => 0],
            'by_status' => ['scheduled' => 0, 'in_progress' => 0, 'completed' => 0, 'cancelled' => 0],
            'by_priority' => ['low' => 0, 'medium' => 0, 'high' => 0, 'urgent' => 0]
        ];
        
        foreach ($filtered as $m) {
            $vehicle = $vehicleMap[$m['vehicle_id']] ?? null;
            $area = $vehicle ? ($areaMap[$vehicle['area_id']] ?? null) : null;
            
            // Adaptar campos del sistema unificado
            $maintenance = $m['maintenance'] ?? [];
            $estimatedCost = (float)($maintenance['estimated_cost'] ?? 0);
            $actualCost = (float)($maintenance['actual_cost'] ?? 0);
            
            // Mapear status: active -> in_progress, returned -> completed
            $statusMap = ['active' => 'in_progress', 'returned' => 'completed', 'cancelled' => 'cancelled'];
            $status = $statusMap[$m['status'] ?? 'active'] ?? 'in_progress';
            $type = $maintenance['subtype'] ?? 'corrective';
            $priority = $maintenance['priority'] ?? 'medium';
            $departureTs = $this->getDepartureTimestamp($m);
            $returnTs = $this->parseDateToTimestamp($m['return']['datetime'] ?? ($m['return_datetime'] ?? ''));
            
            $data[] = [
                'id' => $m['id'],
                'scheduled_date' => $departureTs > 0 ? date('d/m/Y H:i', $departureTs) : '-',
                'completed_at' => $returnTs > 0 ? date('d/m/Y H:i', $returnTs) : '-',
                'scheduled_date_order' => $departureTs,
                'vehicle' => $vehicle ? ($vehicle['brand'] . ' ' . $vehicle['model']) : 'N/A',
                'plate' => $vehicle['plate'] ?? 'N/A',
                'area' => $area['name'] ?? 'Sin área',
                'type' => $type,
                'type_label' => $this->getMaintenanceTypeLabel($type),
                'priority' => $priority,
                'priority_label' => $this->getMaintenancePriorityLabel($priority),
                'description' => $maintenance['description'] ?? 'Sin descripción',
                'odometer_start' => $m['departure']['odometer'] ?? 0,
                'odometer_end' => $m['return']['odometer'] ?? 0,
                'estimated_cost' => $estimatedCost,
                'actual_cost' => $actualCost,
                'provider' => $maintenance['provider'] ?? '-',
                'status' => $status,
                'status_label' => $this->getMaintenanceStatusLabel($status)
            ];
            
            $totals['count']++;
            $totals['total_estimated_cost'] += $estimatedCost;
            $totals['total_actual_cost'] += ($status === 'completed') ? $actualCost : 0;
            $totals['total_cost'] += ($status === 'completed') ? ($actualCost > 0 ? $actualCost : $estimatedCost) : 0;
            
            if (isset($totals['by_type'][$type])) {
                $totals['by_type'][$type]++;
            }
            if (isset($totals['by_status'][$status])) {
                $totals['by_status'][$status]++;
            }
            if (isset($totals['by_priority'][$priority])) {
                $totals['by_priority'][$priority]++;
            }
        }

        usort($data, fn($a, $b) => (($b['scheduled_date_order'] ?? 0) <=> ($a['scheduled_date_order'] ?? 0)));
        
        return [
            'type' => 'maintenances',
            'title' => 'Reporte de Mantenimientos',
            'period' => "$startDate al $endDate",
            'generated_at' => date('Y-m-d H:i:s'),
            'data' => $data,
            'totals' => $totals,
            'columns' => [
                'scheduled_date' => 'Fecha Programada',
                'completed_at' => 'Fecha Completado',
                'plate' => 'Placa',
                'vehicle' => 'Vehículo',
                'area' => 'Área',
                'type_label' => 'Tipo',
                'priority_label' => 'Prioridad',
                'description' => 'Descripción',
                'estimated_cost' => 'Costo Est.',
                'actual_cost' => 'Costo Real',
                'provider' => 'Proveedor',
                'status_label' => 'Estado'
            ]
        ];
    }
    
    /**
     * Reporte de Costos Consolidados
     */
    private function generateCostsReport(string $startDate, string $endDate, array $areaIds, array $vehicleIds): array
    {
        $rentals = $this->rentalManager->getAll(false);
        // Usar sistema unificado para mantenimientos
        $maintenances = array_filter($rentals, fn($r) => ($r['trip_type'] ?? '') === 'maintenance');
        $vehicles = $this->vehicleManager->getAll(false);
        $areas = $this->areaManager->getAll();
        
        $vehicleMap = array_column($vehicles, null, 'id');
        $areaMap = array_column($areas, null, 'id');
        
        // Agrupar costos por vehículo
        $costsByVehicle = [];
        
        // Procesar rentas (ingresos y gastos de viaje), excluyendo mantenimientos
        foreach ($rentals as $rental) {
            if (($rental['trip_type'] ?? '') === 'maintenance') continue; // Mantenimientos se procesan aparte
            
            $rentalDate = $this->getDepartureDateYmd($rental);
            if ($rentalDate < $startDate || $rentalDate > $endDate) continue;
            
            $vehicleId = $rental['vehicle_id'];
            if (!empty($vehicleIds) && !in_array($vehicleId, $vehicleIds)) continue;
            
            $vehicle = $vehicleMap[$vehicleId] ?? null;
            if (!$vehicle) continue;
            
            if (!empty($areaIds) && !in_array($vehicle['area_id'], $areaIds)) continue;
            
            if (!isset($costsByVehicle[$vehicleId])) {
                $costsByVehicle[$vehicleId] = [
                    'vehicle_id' => $vehicleId,
                    'plate' => $vehicle['plate'],
                    'vehicle' => $vehicle['brand'] . ' ' . $vehicle['model'],
                    'area' => $areaMap[$vehicle['area_id']]['name'] ?? 'Sin área',
                    'rental_income' => 0,
                    'trip_expenses' => 0,
                    'maintenance_cost' => 0,
                    'trips_count' => 0
                ];
            }
            
            if ($rental['status'] === 'returned') {
                $costsByVehicle[$vehicleId]['rental_income'] += $rental['return']['total_amount'] ?? 0;
                $costsByVehicle[$vehicleId]['trip_expenses'] += $rental['return']['total_expenses'] ?? 0;
            }
            $costsByVehicle[$vehicleId]['trips_count']++;
        }
        
        // Procesar mantenimientos (gastos) - solo los completados (status='returned')
        foreach ($maintenances as $m) {
            // Excluir eliminados y no completados
            if ($m['deleted'] ?? false) continue;
            if (($m['status'] ?? '') !== 'returned') continue;
            
            $mDate = substr($m['return']['datetime'] ?? $m['departure']['datetime'] ?? $m['created_at'] ?? '', 0, 10);
            if ($mDate < $startDate || $mDate > $endDate) continue;
            
            $vehicleId = $m['vehicle_id'];
            if (!empty($vehicleIds) && !in_array($vehicleId, $vehicleIds)) continue;
            
            $vehicle = $vehicleMap[$vehicleId] ?? null;
            if (!$vehicle) continue;
            
            if (!empty($areaIds) && !in_array($vehicle['area_id'], $areaIds)) continue;
            
            if (!isset($costsByVehicle[$vehicleId])) {
                $costsByVehicle[$vehicleId] = [
                    'vehicle_id' => $vehicleId,
                    'plate' => $vehicle['plate'],
                    'vehicle' => $vehicle['brand'] . ' ' . $vehicle['model'],
                    'area' => $areaMap[$vehicle['area_id']]['name'] ?? 'Sin área',
                    'rental_income' => 0,
                    'trip_expenses' => 0,
                    'maintenance_cost' => 0,
                    'trips_count' => 0,
                    'maintenances_count' => 0
                ];
            }
            
            // Usar actual_cost si existe, si no estimated_cost
            $maintenance = $m['maintenance'] ?? [];
            $maintenanceCost = (float)($maintenance['actual_cost'] ?? $maintenance['estimated_cost'] ?? 0);
            $costsByVehicle[$vehicleId]['maintenance_cost'] += $maintenanceCost;
            $costsByVehicle[$vehicleId]['maintenances_count'] = ($costsByVehicle[$vehicleId]['maintenances_count'] ?? 0) + 1;
        }
        
        // Calcular balance neto
        $data = [];
        $totals = [
            'total_income' => 0,
            'total_trip_expenses' => 0,
            'total_maintenance' => 0,
            'net_balance' => 0,
            'vehicles_count' => count($costsByVehicle)
        ];
        
        foreach ($costsByVehicle as $vc) {
            $netBalance = $vc['rental_income'] - $vc['trip_expenses'] - $vc['maintenance_cost'];
            $data[] = [
                'plate' => $vc['plate'],
                'vehicle' => $vc['vehicle'],
                'area' => $vc['area'],
                'trips_count' => $vc['trips_count'],
                'rental_income' => $vc['rental_income'],
                'trip_expenses' => $vc['trip_expenses'],
                'maintenance_cost' => $vc['maintenance_cost'],
                'net_balance' => $netBalance
            ];
            
            $totals['total_income'] += $vc['rental_income'];
            $totals['total_trip_expenses'] += $vc['trip_expenses'];
            $totals['total_maintenance'] += $vc['maintenance_cost'];
        }
        
        $totals['net_balance'] = $totals['total_income'] - $totals['total_trip_expenses'] - $totals['total_maintenance'];
        
        return [
            'type' => 'costs',
            'title' => 'Reporte de Costos Consolidados',
            'period' => "$startDate al $endDate",
            'generated_at' => date('Y-m-d H:i:s'),
            'data' => $data,
            'totals' => $totals,
            'columns' => [
                'plate' => 'Placa',
                'vehicle' => 'Vehículo',
                'area' => 'Área',
                'trips_count' => 'Viajes',
                'rental_income' => 'Ingresos Rentas',
                'trip_expenses' => 'Gastos Viaje',
                'maintenance_cost' => 'Mantenimientos',
                'net_balance' => 'Balance Neto'
            ]
        ];
    }
    
    /**
     * Reporte de Kilometraje
     */
    private function generateMileageReport(string $startDate, string $endDate, array $areaIds, array $vehicleIds): array
    {
        $rentals = $this->rentalManager->getAll(false);
        $vehicles = $this->vehicleManager->getAll(false);
        $areas = $this->areaManager->getAll();
        
        $vehicleMap = array_column($vehicles, null, 'id');
        $areaMap = array_column($areas, null, 'id');
        
        // Agrupar kilometraje por vehículo
        $mileageByVehicle = [];
        
        foreach ($rentals as $rental) {
            $rentalDate = $this->getDepartureDateYmd($rental);
            if ($rentalDate < $startDate || $rentalDate > $endDate) continue;
            if ($rental['status'] !== 'returned') continue;
            
            $vehicleId = $rental['vehicle_id'];
            if (!empty($vehicleIds) && !in_array($vehicleId, $vehicleIds)) continue;
            
            $vehicle = $vehicleMap[$vehicleId] ?? null;
            if (!$vehicle) continue;
            
            if (!empty($areaIds) && !in_array($vehicle['area_id'], $areaIds)) continue;
            
            $kmTraveled = ($rental['return']['odometer'] ?? 0) - ($rental['departure']['odometer'] ?? 0);
            
            if (!isset($mileageByVehicle[$vehicleId])) {
                $mileageByVehicle[$vehicleId] = [
                    'plate' => $vehicle['plate'],
                    'vehicle' => $vehicle['brand'] . ' ' . $vehicle['model'],
                    'area' => $areaMap[$vehicle['area_id']]['name'] ?? 'Sin área',
                    'current_mileage' => $vehicle['mileage'] ?? 0,
                    'trips_count' => 0,
                    'km_traveled' => 0,
                    'km_rental' => 0,
                    'km_errand' => 0,
                    'km_other' => 0
                ];
            }
            
            $mileageByVehicle[$vehicleId]['trips_count']++;
            $mileageByVehicle[$vehicleId]['km_traveled'] += $kmTraveled;
            
            $tripType = $rental['trip_type'] ?? 'other';
            if ($tripType === 'rental') {
                $mileageByVehicle[$vehicleId]['km_rental'] += $kmTraveled;
            } elseif ($tripType === 'errand') {
                $mileageByVehicle[$vehicleId]['km_errand'] += $kmTraveled;
            } else {
                $mileageByVehicle[$vehicleId]['km_other'] += $kmTraveled;
            }
        }
        
        $data = array_values($mileageByVehicle);
        $totals = [
            'vehicles_count' => count($data),
            'total_trips' => array_sum(array_column($data, 'trips_count')),
            'total_km' => array_sum(array_column($data, 'km_traveled')),
            'total_km_rental' => array_sum(array_column($data, 'km_rental')),
            'total_km_errand' => array_sum(array_column($data, 'km_errand')),
            'total_km_other' => array_sum(array_column($data, 'km_other'))
        ];
        
        return [
            'type' => 'mileage',
            'title' => 'Reporte de Kilometraje',
            'period' => "$startDate al $endDate",
            'generated_at' => date('Y-m-d H:i:s'),
            'data' => $data,
            'totals' => $totals,
            'columns' => [
                'plate' => 'Placa',
                'vehicle' => 'Vehículo',
                'area' => 'Área',
                'current_mileage' => 'Km Actual',
                'trips_count' => 'Viajes',
                'km_traveled' => 'Km Total',
                'km_rental' => 'Km Rentas',
                'km_errand' => 'Km Diligencias',
                'km_other' => 'Km Otros'
            ]
        ];
    }
    
    /**
     * Reporte de Estado de Vehículos
     */
    private function generateVehiclesReport(array $areaIds, array $vehicleIds): array
    {
        $vehicles = $this->vehicleManager->getAll(false);
        $areas = $this->areaManager->getAll();
        $rentals = $this->rentalManager->getAll(false);
        // Usar sistema unificado para mantenimientos
        $maintenances = array_filter($rentals, fn($r) => ($r['trip_type'] ?? '') === 'maintenance');
        
        $areaMap = array_column($areas, null, 'id');
        
        // Contar rentas (excluyendo mantenimientos) y mantenimientos por vehículo
        $rentalCounts = [];
        $maintenanceCounts = [];
        
        foreach ($rentals as $r) {
            if (($r['trip_type'] ?? '') === 'maintenance') continue;
            $vid = $r['vehicle_id'];
            $rentalCounts[$vid] = ($rentalCounts[$vid] ?? 0) + 1;
        }
        
        foreach ($maintenances as $m) {
            $vid = $m['vehicle_id'];
            $maintenanceCounts[$vid] = ($maintenanceCounts[$vid] ?? 0) + 1;
        }
        
        $data = [];
        $totals = [
            'total' => 0,
            'available' => 0,
            'rented' => 0,
            'maintenance' => 0,
            'unavailable' => 0
        ];
        
        foreach ($vehicles as $v) {
            if (($v['deleted'] ?? false)) continue;
            
            if (!empty($areaIds) && !in_array($v['area_id'], $areaIds)) continue;
            if (!empty($vehicleIds) && !in_array($v['id'], $vehicleIds)) continue;
            
            $area = $areaMap[$v['area_id']] ?? null;
            $status = $v['status'] ?? 'available';
            
            $data[] = [
                'plate' => $v['plate'],
                'vehicle' => $v['brand'] . ' ' . $v['model'],
                'year' => $v['year'] ?? '-',
                'type' => $v['type'] ?? 'sedan',
                'area' => $area['name'] ?? 'Sin área',
                'status' => $status,
                'status_label' => $this->getVehicleStatusLabel($status),
                'mileage' => $v['mileage'] ?? 0,
                'rate_per_km' => $v['rate_per_km'] ?? 0,
                'rentals_count' => $rentalCounts[$v['id']] ?? 0,
                'maintenances_count' => $maintenanceCounts[$v['id']] ?? 0
            ];
            
            $totals['total']++;
            $totals[$status] = ($totals[$status] ?? 0) + 1;
        }
        
        return [
            'type' => 'vehicles',
            'title' => 'Reporte de Estado de Vehículos',
            'period' => 'Actual',
            'generated_at' => date('Y-m-d H:i:s'),
            'data' => $data,
            'totals' => $totals,
            'columns' => [
                'plate' => 'Placa',
                'vehicle' => 'Vehículo',
                'year' => 'Año',
                'area' => 'Área',
                'status_label' => 'Estado',
                'mileage' => 'Kilometraje',
                'rate_per_km' => 'Tarifa/Km',
                'rentals_count' => 'Total Rentas',
                'maintenances_count' => 'Total Mant.'
            ]
        ];
    }
    
    /**
     * Reporte Resumen Ejecutivo
     */
    private function generateSummaryReport(string $startDate, string $endDate, array $areaIds, array $vehicleIds): array
    {
        // Obtener datos de otros reportes
        $rentalsReport = $this->generateRentalsReport($startDate, $endDate, $areaIds, $vehicleIds);
        $maintenancesReport = $this->generateMaintenancesReport($startDate, $endDate, $areaIds, $vehicleIds);
        $costsReport = $this->generateCostsReport($startDate, $endDate, $areaIds, $vehicleIds);
        $vehiclesReport = $this->generateVehiclesReport($areaIds, $vehicleIds);
        
        $summary = [
            'fleet' => [
                'total_vehicles' => $vehiclesReport['totals']['total'],
                'available' => $vehiclesReport['totals']['available'],
                'rented' => $vehiclesReport['totals']['rented'],
                'maintenance' => $vehiclesReport['totals']['maintenance'],
                'unavailable' => $vehiclesReport['totals']['unavailable'] ?? 0
            ],
            'operations' => [
                'total_trips' => $rentalsReport['totals']['count'],
                'rentals' => $rentalsReport['totals']['by_type']['rental'] ?? 0,
                'errands' => $rentalsReport['totals']['by_type']['errand'] ?? 0,
                'maintenances' => $rentalsReport['totals']['by_type']['maintenance'] ?? 0,
                'other' => $rentalsReport['totals']['by_type']['other'] ?? 0,
                'completed' => $rentalsReport['totals']['by_status']['returned'] ?? 0,
                'in_progress' => ($rentalsReport['totals']['by_status']['in_progress'] ?? 0) + ($rentalsReport['totals']['by_status']['active'] ?? 0),
                'cancelled' => $rentalsReport['totals']['by_status']['cancelled'] ?? 0
            ],
            'financial' => [
                'total_income' => $costsReport['totals']['total_income'],
                'trip_expenses' => $costsReport['totals']['total_trip_expenses'],
                'maintenance_costs' => $costsReport['totals']['total_maintenance'],
                'net_balance' => $costsReport['totals']['net_balance']
            ],
            'mileage' => [
                'total_km' => $rentalsReport['totals']['km_total']
            ],
            'maintenance' => [
                'total_events' => $maintenancesReport['totals']['count'],
                'total_cost' => $maintenancesReport['totals']['total_cost'],
                'preventive' => $maintenancesReport['totals']['by_type']['preventive'],
                'corrective' => $maintenancesReport['totals']['by_type']['corrective'],
                'emergency' => $maintenancesReport['totals']['by_type']['emergency'] ?? 0
            ]
        ];
        
        return [
            'type' => 'summary',
            'title' => 'Resumen Ejecutivo',
            'period' => "$startDate al $endDate",
            'generated_at' => date('Y-m-d H:i:s'),
            'data' => [],
            'summary' => $summary,
            'totals' => []
        ];
    }
    
    /**
     * Exportar a CSV
     */
    public function exportToCsv(array $report): string
    {
        $output = fopen('php://temp', 'r+');
        
        // Encabezado del reporte
        fputcsv($output, [$report['title']]);
        fputcsv($output, ['Período: ' . $report['period']]);
        fputcsv($output, ['Generado: ' . $report['generated_at']]);
        fputcsv($output, []); // Línea vacía
        
        // Encabezados de columnas
        if (!empty($report['columns'])) {
            fputcsv($output, array_values($report['columns']));
        }
        
        // Datos
        foreach ($report['data'] as $row) {
            $csvRow = [];
            foreach (array_keys($report['columns']) as $key) {
                $value = $row[$key] ?? '';
                // Formatear números
                if (
                    is_numeric($value) && (
                        strpos($key, 'cost') !== false ||
                        strpos($key, 'income') !== false ||
                        strpos($key, 'balance') !== false ||
                        strpos($key, 'total') !== false ||
                        strpos($key, 'rate') !== false
                    )
                ) {
                    $value = number_format($value, 2);
                }
                $csvRow[] = $value;
            }
            fputcsv($output, $csvRow);
        }
        
        // Totales
        fputcsv($output, []); // Línea vacía
        fputcsv($output, ['=== TOTALES ===']);
        if (!empty($report['totals'])) {
            foreach ($report['totals'] as $key => $value) {
                if (is_array($value)) {
                    foreach ($value as $subKey => $subValue) {
                        fputcsv($output, [ucfirst($key) . ' - ' . ucfirst($subKey), $subValue]);
                    }
                } else {
                    fputcsv($output, [ucfirst(str_replace('_', ' ', $key)), $value]);
                }
            }
        }
        
        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);
        
        return $csv;
    }
    
    /**
     * Registrar exportación en log
     */
    public function logExport(string $userId, string $reportType, string $format): void
    {
        $log = $this->jsonHandler->read('reports_log') ?? [];
        
        $log[] = [
            'id' => 'log_' . uniqid(),
            'user_id' => $userId,
            'report_type' => $reportType,
            'format' => $format,
            'timestamp' => date('Y-m-d H:i:s')
        ];
        
        // Mantener solo los últimos 100 registros
        if (count($log) > 100) {
            $log = array_slice($log, -100);
        }
        
        $this->jsonHandler->write('reports_log', $log);
    }
    
    // === Helpers ===
    
    private function getTripTypeLabel(string $type): string
    {
        $labels = [
            'rental' => 'Renta',
            'errand' => 'Diligencia',
            'maintenance' => 'Mantenimiento',
            'other' => 'Otro'
        ];
        return $labels[$type] ?? $type;
    }
    
    private function getStatusLabel(string $status): string
    {
        $labels = [
            'active' => 'En progreso',
            'in_progress' => 'En progreso',
            'returned' => 'Completado',
            'cancelled' => 'Cancelado',
            'overdue' => 'Vencido'
        ];
        return $labels[$status] ?? $status;
    }
    
    private function getMaintenanceTypeLabel(string $type): string
    {
        $labels = [
            'preventive' => 'Preventivo',
            'corrective' => 'Correctivo',
            'inspection' => 'Inspección',
            'emergency' => 'Emergencia'
        ];
        return $labels[$type] ?? $type;
    }
    
    private function getMaintenancePriorityLabel(string $priority): string
    {
        $labels = [
            'low' => 'Baja',
            'medium' => 'Media',
            'high' => 'Alta',
            'urgent' => 'Urgente'
        ];
        return $labels[$priority] ?? $priority;
    }
    
    private function getMaintenanceStatusLabel(string $status): string
    {
        $labels = [
            'scheduled' => 'Programado',
            'in_progress' => 'En Progreso',
            'completed' => 'Completado',
            'cancelled' => 'Cancelado'
        ];
        return $labels[$status] ?? $status;
    }
    
    private function getVehicleStatusLabel(string $status): string
    {
        $labels = [
            'available' => 'Disponible',
            'rented' => 'En uso',
            'maintenance' => 'Mantenimiento',
            'unavailable' => 'No disponible'
        ];
        return $labels[$status] ?? $status;
    }
}
