<?php
/**
 * CarTracker - Gestor de Mantenimientos
 * 
 * Maneja el CRUD de mantenimientos y reparaciones de vehículos
 * 
 * @package CarTracker
 * @version 1.0.0
 */

class MaintenanceManager
{
    private JsonHandler $jsonHandler;
    private string $dataFile;
    private VehicleManager $vehicleManager;
    
    /**
     * Tipos de mantenimiento disponibles
     */
    public const TYPES = [
        'preventive' => [
            'name' => 'Preventivo',
            'icon' => 'shield-check',
            'color' => 'primary'
        ],
        'corrective' => [
            'name' => 'Correctivo',
            'icon' => 'wrench',
            'color' => 'warning'
        ],
        'emergency' => [
            'name' => 'Emergencia',
            'icon' => 'exclamation-triangle',
            'color' => 'danger'
        ],
        'inspection' => [
            'name' => 'Inspección',
            'icon' => 'search',
            'color' => 'info'
        ],
        'upgrade' => [
            'name' => 'Mejora',
            'icon' => 'arrow-up-circle',
            'color' => 'success'
        ]
    ];
    
    /**
     * Estados de mantenimiento
     */
    public const STATUSES = [
        'pending' => [
            'name' => 'Pendiente',
            'color' => 'secondary'
        ],
        'in_progress' => [
            'name' => 'En Proceso',
            'color' => 'warning'
        ],
        'completed' => [
            'name' => 'Completado',
            'color' => 'success'
        ],
        'cancelled' => [
            'name' => 'Cancelado',
            'color' => 'danger'
        ]
    ];
    
    public function __construct()
    {
        $this->jsonHandler = new JsonHandler();
        $this->dataFile = DATA_PATH . '/maintenances.json';
        $this->vehicleManager = new VehicleManager();
        
        // Inicializar archivo si no existe
        if (!file_exists($this->dataFile)) {
            $this->jsonHandler->write($this->dataFile, []);
        }
    }
    
    /**
     * Obtener todos los mantenimientos
     */
    public function getAll(array $filters = []): array
    {
        $maintenances = $this->jsonHandler->read($this->dataFile) ?: [];
        
        // Aplicar filtros
        if (!empty($filters['vehicle_id'])) {
            $maintenances = array_filter($maintenances, fn($m) => $m['vehicle_id'] === $filters['vehicle_id']);
        }
        
        if (!empty($filters['type'])) {
            $maintenances = array_filter($maintenances, fn($m) => $m['type'] === $filters['type']);
        }
        
        if (!empty($filters['status'])) {
            $maintenances = array_filter($maintenances, fn($m) => $m['status'] === $filters['status']);
        }
        
        if (!empty($filters['date_from'])) {
            $maintenances = array_filter($maintenances, fn($m) => $m['date'] >= $filters['date_from']);
        }
        
        if (!empty($filters['date_to'])) {
            $maintenances = array_filter($maintenances, fn($m) => $m['date'] <= $filters['date_to']);
        }
        
        // Ordenar por fecha descendente por defecto
        usort($maintenances, fn($a, $b) => strtotime($b['date']) - strtotime($a['date']));
        
        return array_values($maintenances);
    }
    
    /**
     * Obtener mantenimiento por ID
     */
    public function getById(string $id): ?array
    {
        $maintenances = $this->jsonHandler->read($this->dataFile) ?: [];
        
        foreach ($maintenances as $maintenance) {
            if ($maintenance['id'] === $id) {
                return $maintenance;
            }
        }
        
        return null;
    }
    
    /**
     * Obtener historial de mantenimientos de un vehículo
     */
    public function getByVehicleId(string $vehicleId): array
    {
        return $this->getAll(['vehicle_id' => $vehicleId]);
    }
    
    /**
     * Crear nuevo mantenimiento
     */
    public function create(array $data): array
    {
        // Validaciones
        if (empty($data['vehicle_id'])) {
            return ['success' => false, 'message' => 'Debe seleccionar un vehículo'];
        }
        
        // Verificar que el vehículo existe
        $vehicle = $this->vehicleManager->getById($data['vehicle_id']);
        if (!$vehicle) {
            return ['success' => false, 'message' => 'El vehículo no existe'];
        }
        
        if (empty($data['type']) || !isset(self::TYPES[$data['type']])) {
            return ['success' => false, 'message' => 'Tipo de mantenimiento no válido'];
        }
        
        if (empty($data['description'])) {
            return ['success' => false, 'message' => 'La descripción es requerida'];
        }
        
        $mileage = (int)($data['mileage'] ?? 0);
        
        // Validar que el kilometraje sea >= al actual del vehículo
        if ($mileage > 0 && $mileage < $vehicle['mileage']) {
            return [
                'success' => false, 
                'message' => "El kilometraje del mantenimiento ({$mileage} km) no puede ser menor al actual del vehículo ({$vehicle['mileage']} km)"
            ];
        }
        
        $cost = (float)($data['cost'] ?? 0);
        if ($cost < 0) {
            return ['success' => false, 'message' => 'El costo no puede ser negativo'];
        }
        
        $maintenances = $this->jsonHandler->read($this->dataFile) ?: [];
        
        $newMaintenance = [
            'id' => 'mnt_' . uniqid(),
            'vehicle_id' => $data['vehicle_id'],
            'type' => $data['type'],
            'status' => $data['status'] ?? 'pending',
            'description' => trim($data['description']),
            'details' => trim($data['details'] ?? ''),
            'mileage' => $mileage ?: $vehicle['mileage'],
            'cost' => $cost,
            'labor_cost' => (float)($data['labor_cost'] ?? 0),
            'parts_cost' => (float)($data['parts_cost'] ?? 0),
            'date' => $data['date'] ?? date('Y-m-d'),
            'scheduled_date' => $data['scheduled_date'] ?? null,
            'completed_date' => ($data['status'] ?? 'pending') === 'completed' ? date('Y-m-d') : null,
            'provider' => trim($data['provider'] ?? ''),
            'invoice_number' => trim($data['invoice_number'] ?? ''),
            'notes' => trim($data['notes'] ?? ''),
            'created_by' => $_SESSION['user_id'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ];
        
        // Calcular costo total
        $newMaintenance['total_cost'] = $newMaintenance['cost'] + $newMaintenance['labor_cost'] + $newMaintenance['parts_cost'];
        
        $maintenances[] = $newMaintenance;
        
        if (!$this->jsonHandler->write($this->dataFile, $maintenances)) {
            return ['success' => false, 'message' => 'Error al guardar el mantenimiento'];
        }
        
        // Si el mantenimiento está en proceso, cambiar estado del vehículo
        if ($newMaintenance['status'] === 'in_progress') {
            $this->vehicleManager->changeStatus($data['vehicle_id'], 'maintenance');
        }
        
        // Actualizar kilometraje del vehículo si es mayor
        if ($mileage > $vehicle['mileage']) {
            $this->vehicleManager->updateMileage($data['vehicle_id'], $mileage);
        }
        
        return [
            'success' => true, 
            'message' => 'Mantenimiento registrado correctamente',
            'maintenance' => $newMaintenance
        ];
    }
    
    /**
     * Actualizar mantenimiento
     */
    public function update(string $id, array $data): array
    {
        $maintenances = $this->jsonHandler->read($this->dataFile) ?: [];
        $index = null;
        $currentMaintenance = null;
        
        foreach ($maintenances as $i => $m) {
            if ($m['id'] === $id) {
                $index = $i;
                $currentMaintenance = $m;
                break;
            }
        }
        
        if ($index === null) {
            return ['success' => false, 'message' => 'Mantenimiento no encontrado'];
        }
        
        // Validaciones
        if (isset($data['type']) && !isset(self::TYPES[$data['type']])) {
            return ['success' => false, 'message' => 'Tipo de mantenimiento no válido'];
        }
        
        if (isset($data['status']) && !isset(self::STATUSES[$data['status']])) {
            return ['success' => false, 'message' => 'Estado no válido'];
        }
        
        // Obtener vehículo para validaciones
        $vehicle = $this->vehicleManager->getById($currentMaintenance['vehicle_id']);
        
        if (isset($data['mileage'])) {
            $mileage = (int)$data['mileage'];
            // Nota: El kilometraje del vehículo puede haber aumentado después del registro
            // por lo que solo validamos contra el valor original del mantenimiento
            if ($mileage < 0) {
                return ['success' => false, 'message' => 'El kilometraje no puede ser negativo'];
            }
        }
        
        if (isset($data['cost']) && (float)$data['cost'] < 0) {
            return ['success' => false, 'message' => 'El costo no puede ser negativo'];
        }
        
        // Actualizar campos
        $updatableFields = [
            'type', 'status', 'description', 'details', 'mileage', 
            'cost', 'labor_cost', 'parts_cost', 'date', 'scheduled_date',
            'provider', 'invoice_number', 'notes'
        ];
        
        foreach ($updatableFields as $field) {
            if (isset($data[$field])) {
                $maintenances[$index][$field] = is_string($data[$field]) ? trim($data[$field]) : $data[$field];
            }
        }
        
        // Recalcular costo total
        $maintenances[$index]['total_cost'] = 
            ($maintenances[$index]['cost'] ?? 0) + 
            ($maintenances[$index]['labor_cost'] ?? 0) + 
            ($maintenances[$index]['parts_cost'] ?? 0);
        
        // Actualizar fecha de completado si cambia a completado
        if (isset($data['status']) && $data['status'] === 'completed' && $currentMaintenance['status'] !== 'completed') {
            $maintenances[$index]['completed_date'] = date('Y-m-d');
            
            // Si el vehículo está en mantenimiento, verificar si hay otros mantenimientos activos
            if ($vehicle && $vehicle['status'] === 'maintenance') {
                $activeMaintenances = array_filter($maintenances, function($m) use ($id, $currentMaintenance) {
                    return $m['id'] !== $id 
                        && $m['vehicle_id'] === $currentMaintenance['vehicle_id']
                        && in_array($m['status'], ['pending', 'in_progress']);
                });
                
                if (empty($activeMaintenances)) {
                    $this->vehicleManager->changeStatus($currentMaintenance['vehicle_id'], 'available');
                }
            }
        }
        
        // Si se pone en proceso, cambiar estado del vehículo
        if (isset($data['status']) && $data['status'] === 'in_progress' && $currentMaintenance['status'] !== 'in_progress') {
            $this->vehicleManager->changeStatus($currentMaintenance['vehicle_id'], 'maintenance');
        }
        
        $maintenances[$index]['updated_at'] = date('Y-m-d H:i:s');
        
        if (!$this->jsonHandler->write($this->dataFile, $maintenances)) {
            return ['success' => false, 'message' => 'Error al actualizar el mantenimiento'];
        }
        
        return [
            'success' => true, 
            'message' => 'Mantenimiento actualizado correctamente',
            'maintenance' => $maintenances[$index]
        ];
    }
    
    /**
     * Eliminar mantenimiento
     */
    public function delete(string $id): array
    {
        $maintenances = $this->jsonHandler->read($this->dataFile) ?: [];
        $index = null;
        $maintenance = null;
        
        foreach ($maintenances as $i => $m) {
            if ($m['id'] === $id) {
                $index = $i;
                $maintenance = $m;
                break;
            }
        }
        
        if ($index === null) {
            return ['success' => false, 'message' => 'Mantenimiento no encontrado'];
        }
        
        // Si está en proceso, verificar estado del vehículo
        if ($maintenance['status'] === 'in_progress') {
            $otherActive = array_filter($maintenances, function($m) use ($id, $maintenance) {
                return $m['id'] !== $id 
                    && $m['vehicle_id'] === $maintenance['vehicle_id']
                    && in_array($m['status'], ['pending', 'in_progress']);
            });
            
            if (empty($otherActive)) {
                $vehicle = $this->vehicleManager->getById($maintenance['vehicle_id']);
                if ($vehicle && $vehicle['status'] === 'maintenance') {
                    $this->vehicleManager->changeStatus($maintenance['vehicle_id'], 'available');
                }
            }
        }
        
        array_splice($maintenances, $index, 1);
        
        if (!$this->jsonHandler->write($this->dataFile, $maintenances)) {
            return ['success' => false, 'message' => 'Error al eliminar el mantenimiento'];
        }
        
        return ['success' => true, 'message' => 'Mantenimiento eliminado correctamente'];
    }
    
    /**
     * Calcular costos acumulados por vehículo
     */
    public function getTotalCostByVehicle(string $vehicleId): array
    {
        $maintenances = $this->getByVehicleId($vehicleId);
        
        $totals = [
            'count' => 0,
            'cost' => 0,
            'labor_cost' => 0,
            'parts_cost' => 0,
            'total_cost' => 0,
            'by_type' => [],
            'by_status' => []
        ];
        
        foreach (self::TYPES as $type => $info) {
            $totals['by_type'][$type] = ['count' => 0, 'cost' => 0];
        }
        
        foreach (self::STATUSES as $status => $info) {
            $totals['by_status'][$status] = ['count' => 0, 'cost' => 0];
        }
        
        foreach ($maintenances as $m) {
            // Solo sumar costos de mantenimientos completados
            if ($m['status'] === 'completed') {
                $totals['cost'] += $m['cost'] ?? 0;
                $totals['labor_cost'] += $m['labor_cost'] ?? 0;
                $totals['parts_cost'] += $m['parts_cost'] ?? 0;
                $totals['total_cost'] += $m['total_cost'] ?? 0;
            }
            
            $totals['count']++;
            
            if (isset($totals['by_type'][$m['type']])) {
                $totals['by_type'][$m['type']]['count']++;
                if ($m['status'] === 'completed') {
                    $totals['by_type'][$m['type']]['cost'] += $m['total_cost'] ?? 0;
                }
            }
            
            if (isset($totals['by_status'][$m['status']])) {
                $totals['by_status'][$m['status']]['count']++;
                $totals['by_status'][$m['status']]['cost'] += $m['total_cost'] ?? 0;
            }
        }
        
        return $totals;
    }
    
    /**
     * Obtener estadísticas generales
     */
    public function getStatistics(): array
    {
        $maintenances = $this->getAll();
        
        $stats = [
            'total' => count($maintenances),
            'by_status' => [],
            'by_type' => [],
            'total_cost' => 0,
            'monthly_cost' => [],
            'recent' => array_slice($maintenances, 0, 5)
        ];
        
        // Inicializar contadores
        foreach (self::STATUSES as $status => $info) {
            $stats['by_status'][$status] = 0;
        }
        
        foreach (self::TYPES as $type => $info) {
            $stats['by_type'][$type] = 0;
        }
        
        // Últimos 6 meses
        for ($i = 5; $i >= 0; $i--) {
            $month = date('Y-m', strtotime("-{$i} months"));
            $stats['monthly_cost'][$month] = 0;
        }
        
        foreach ($maintenances as $m) {
            if (isset($stats['by_status'][$m['status']])) {
                $stats['by_status'][$m['status']]++;
            }
            
            if (isset($stats['by_type'][$m['type']])) {
                $stats['by_type'][$m['type']]++;
            }
            
            if ($m['status'] === 'completed') {
                $stats['total_cost'] += $m['total_cost'] ?? 0;
                
                $month = substr($m['date'], 0, 7);
                if (isset($stats['monthly_cost'][$month])) {
                    $stats['monthly_cost'][$month] += $m['total_cost'] ?? 0;
                }
            }
        }
        
        return $stats;
    }
    
    /**
     * Obtener mantenimientos pendientes (alertas)
     */
    public function getPendingAlerts(): array
    {
        $maintenances = $this->getAll(['status' => 'pending']);
        $alerts = [];
        
        foreach ($maintenances as $m) {
            if (!empty($m['scheduled_date']) && $m['scheduled_date'] <= date('Y-m-d', strtotime('+7 days'))) {
                $vehicle = $this->vehicleManager->getById($m['vehicle_id']);
                $alerts[] = [
                    'maintenance' => $m,
                    'vehicle' => $vehicle,
                    'days_until' => (strtotime($m['scheduled_date']) - time()) / 86400,
                    'overdue' => $m['scheduled_date'] < date('Y-m-d')
                ];
            }
        }
        
        // Ordenar por fecha programada
        usort($alerts, fn($a, $b) => strcmp($a['maintenance']['scheduled_date'], $b['maintenance']['scheduled_date']));
        
        return $alerts;
    }
    
    /**
     * Obtener próximos mantenimientos programados por kilometraje
     */
    public function getUpcomingByMileage(): array
    {
        $vehicles = $this->vehicleManager->getAll();
        $alerts = [];
        
        foreach ($vehicles as $vehicle) {
            if (!empty($vehicle['next_service_mileage']) && $vehicle['next_service_mileage'] > 0) {
                $remaining = $vehicle['next_service_mileage'] - $vehicle['mileage'];
                
                if ($remaining <= 1000) { // Alerta si faltan menos de 1000 km
                    $alerts[] = [
                        'vehicle' => $vehicle,
                        'next_service_mileage' => $vehicle['next_service_mileage'],
                        'current_mileage' => $vehicle['mileage'],
                        'remaining' => $remaining,
                        'overdue' => $remaining <= 0
                    ];
                }
            }
        }
        
        // Ordenar por km restantes (menor primero)
        usort($alerts, fn($a, $b) => $a['remaining'] - $b['remaining']);
        
        return $alerts;
    }
    
    /**
     * Completar mantenimiento rápidamente
     */
    public function complete(string $id, ?float $finalCost = null): array
    {
        $data = ['status' => 'completed'];
        
        if ($finalCost !== null) {
            $data['cost'] = $finalCost;
        }
        
        return $this->update($id, $data);
    }
    
    /**
     * Cancelar mantenimiento
     */
    public function cancel(string $id, string $reason = ''): array
    {
        return $this->update($id, [
            'status' => 'cancelled',
            'notes' => $reason
        ]);
    }
}
