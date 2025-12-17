<?php
/**
 * RentalManager.php - Gestión de Rentas/Salidas de Vehículos
 * 
 * Maneja las operaciones CRUD para las rentas del sistema.
 * Cada renta está asociada a un vehículo y un área.
 * 
 * Estados de renta:
 * - in_progress: Salida activa, vehículo en uso
 * - returned: Vehículo devuelto, renta cerrada
 * - cancelled: Renta cancelada
 * - overdue: Renta vencida (tiempo estimado superado)
 */

class RentalManager
{
    private JsonHandler $jsonHandler;
    private string $dataFile = 'rentals';
    private ?AuditManager $auditManager = null;
    
    /**
     * Constructor
     */
    public function __construct()
    {
        $this->jsonHandler = new JsonHandler();
        $this->jsonHandler->createIfNotExists($this->dataFile);
        $this->auditManager = new AuditManager();
    }
    
    /**
     * Obtener estados de renta con etiquetas y colores
     * @return array Estados disponibles
     */
    public static function getRentalStatuses(): array
    {
        return [
            'in_progress' => [
                'label' => 'En Progreso',
                'color' => 'warning',
                'icon' => 'car-front-fill'
            ],
            'returned' => [
                'label' => 'Devuelto',
                'color' => 'success',
                'icon' => 'check-circle-fill'
            ],
            'cancelled' => [
                'label' => 'Cancelado',
                'color' => 'secondary',
                'icon' => 'x-circle-fill'
            ],
            'overdue' => [
                'label' => 'Vencido',
                'color' => 'danger',
                'icon' => 'exclamation-triangle-fill'
            ]
        ];
    }
    
    /**
     * Obtener niveles de combustible
     * @return array Niveles disponibles
     */
    public static function getFuelLevels(): array
    {
        return [
            'empty' => 'Vacío',
            '1/4' => '1/4',
            '1/2' => '1/2',
            '3/4' => '3/4',
            'full' => 'Lleno'
        ];
    }
    
    /**
     * Obtener tipos de salida disponibles
     * @return array Tipos de salida
     */
    public static function getTripTypes(): array
    {
        return [
            'rental' => [
                'label' => 'Renta',
                'color' => 'success',
                'icon' => 'cash-stack',
                'description' => 'Alquiler a cliente externo'
            ],
            'errand' => [
                'label' => 'Diligencia',
                'color' => 'info',
                'icon' => 'signpost-2',
                'description' => 'Uso interno para gestiones'
            ],
            'other' => [
                'label' => 'Otro',
                'color' => 'secondary',
                'icon' => 'three-dots',
                'description' => 'Otros usos'
            ]
        ];
    }
    
    /**
     * Obtener condiciones del vehículo
     * @return array Condiciones disponibles
     */
    public static function getVehicleConditions(): array
    {
        return [
            'excellent' => 'Excelente',
            'good' => 'Bueno',
            'fair' => 'Regular',
            'poor' => 'Malo'
        ];
    }
    
    /**
     * Obtener todas las rentas
     * @param bool $onlyActive Solo rentas activas (no eliminadas)
     * @return array Lista de rentas
     */
    public function getAll(bool $onlyActive = true): array
    {
        $rentals = $this->jsonHandler->read($this->dataFile) ?: [];
        
        if ($onlyActive) {
            $rentals = array_filter($rentals, fn($r) => !($r['deleted'] ?? false));
        }
        
        // Ordenar por fecha de salida descendente
        usort($rentals, function($a, $b) {
            return strtotime($b['departure_datetime'] ?? $b['created_at']) 
                 - strtotime($a['departure_datetime'] ?? $a['created_at']);
        });
        
        return array_values($rentals);
    }
    
    /**
     * Obtener renta por ID
     * @param string $id ID de la renta
     * @return array|null Datos de la renta o null
     */
    public function getById(string $id): ?array
    {
        $rental = $this->jsonHandler->findById($this->dataFile, $id);
        
        if ($rental && !($rental['deleted'] ?? false)) {
            return $rental;
        }
        
        return null;
    }
    
    /**
     * Obtener rentas por vehículo
     * @param string $vehicleId ID del vehículo
     * @param string|null $status Filtrar por estado
     * @return array Lista de rentas del vehículo
     */
    public function getByVehicle(string $vehicleId, ?string $status = null): array
    {
        $rentals = $this->getAll();
        
        $filtered = array_filter($rentals, function($r) use ($vehicleId, $status) {
            if (($r['vehicle_id'] ?? '') !== $vehicleId) {
                return false;
            }
            if ($status !== null && ($r['status'] ?? '') !== $status) {
                return false;
            }
            return true;
        });
        
        return array_values($filtered);
    }
    
    /**
     * Obtener rentas por área
     * @param string $areaId ID del área
     * @param string|null $status Filtrar por estado
     * @return array Lista de rentas del área
     */
    public function getByArea(string $areaId, ?string $status = null): array
    {
        $rentals = $this->getAll();
        
        $filtered = array_filter($rentals, function($r) use ($areaId, $status) {
            if (($r['area_id'] ?? '') !== $areaId) {
                return false;
            }
            if ($status !== null && ($r['status'] ?? '') !== $status) {
                return false;
            }
            return true;
        });
        
        return array_values($filtered);
    }
    
    /**
     * Obtener rentas por múltiples IDs de vehículos
     * @param array $vehicleIds IDs de vehículos
     * @param string|null $status Filtrar por estado
     * @return array Lista de rentas
     */
    public function getByVehicleIds(array $vehicleIds, ?string $status = null): array
    {
        $rentals = $this->getAll();
        
        $filtered = array_filter($rentals, function($r) use ($vehicleIds, $status) {
            if (!in_array($r['vehicle_id'] ?? '', $vehicleIds)) {
                return false;
            }
            if ($status !== null && ($r['status'] ?? '') !== $status) {
                return false;
            }
            return true;
        });
        
        return array_values($filtered);
    }
    
    /**
     * Verificar si un vehículo tiene una renta activa
     * @param string $vehicleId ID del vehículo
     * @return array|null Renta activa o null
     */
    public function getActiveRental(string $vehicleId): ?array
    {
        $rentals = $this->getByVehicle($vehicleId, 'in_progress');
        return !empty($rentals) ? $rentals[0] : null;
    }
    
    /**
     * Crear nueva renta/salida
     * @param array $data Datos de la renta
     * @return array Resultado de la operación
     */
    public function create(array $data): array
    {
        // Validar campos requeridos básicos
        $required = ['vehicle_id', 'area_id', 'departure_datetime', 'departure_odometer'];
        foreach ($required as $field) {
            if (empty($data[$field]) && $data[$field] !== 0) {
                return ['success' => false, 'message' => "El campo '{$field}' es requerido"];
            }
        }
        
        // Determinar tipo de salida
        $tripType = $data['trip_type'] ?? 'rental';
        
        // Validar campos según tipo de salida
        if ($tripType === 'rental') {
            if (empty($data['client']['name'] ?? $data['client_name'] ?? '')) {
                return ['success' => false, 'message' => 'El nombre del cliente es requerido para rentas'];
            }
        } else {
            if (empty($data['internal']['responsible'] ?? $data['assigned_to'] ?? '')) {
                return ['success' => false, 'message' => 'El responsable es requerido para diligencias'];
            }
        }
        
        // Verificar que el vehículo existe y está disponible
        $vehicleManager = new VehicleManager();
        $vehicle = $vehicleManager->getById($data['vehicle_id']);
        
        if (!$vehicle) {
            return ['success' => false, 'message' => 'Vehículo no encontrado'];
        }
        
        if ($vehicle['status'] !== 'available') {
            $statusLabels = VehicleManager::getVehicleStatuses();
            $currentStatus = $statusLabels[$vehicle['status']]['label'] ?? $vehicle['status'];
            return [
                'success' => false, 
                'message' => "El vehículo no está disponible. Estado actual: {$currentStatus}"
            ];
        }
        
        // Verificar que no tenga renta activa
        $activeRental = $this->getActiveRental($data['vehicle_id']);
        if ($activeRental) {
            return ['success' => false, 'message' => 'El vehículo ya tiene una salida activa'];
        }
        
        // Verificar que no tenga mantenimiento activo (validación cruzada)
        $maintenanceManager = new MaintenanceManager();
        if ($maintenanceManager->vehicleHasActiveMaintenance($data['vehicle_id'])) {
            return [
                'success' => false, 
                'message' => 'El vehículo tiene un mantenimiento activo. Debe completarse antes de crear salida.'
            ];
        }
        
        // Generar ID único
        $id = 'rental_' . substr(uniqid(), -6);
        
        // Determinar assigned_to según tipo
        $assignedTo = '';
        if ($tripType === 'rental') {
            $assignedTo = trim($data['client']['name'] ?? $data['client_name'] ?? '');
        } else {
            $assignedTo = trim($data['internal']['responsible'] ?? $data['assigned_to'] ?? '');
        }
        
        // Crear registro de renta
        $rental = [
            'id' => $id,
            'trip_type' => $tripType,
            'vehicle_id' => $data['vehicle_id'],
            'area_id' => $data['area_id'],
            'created_by' => $data['created_by'] ?? $_SESSION['user_id'] ?? '',
            'assigned_to' => $assignedTo,
            
            // Datos de salida
            'departure' => [
                'datetime' => $data['departure_datetime'],
                'odometer' => (int) $data['departure_odometer'],
                'fuel_level' => $data['fuel_start'] ?? 'full',
                'vehicle_condition' => $data['vehicle_condition_start'] ?? 'good',
                'notes' => trim($data['notes_checkout'] ?? $data['notes'] ?? '')
            ],
            
            // Datos de retorno (se llenan en check-in)
            'return' => null,
            
            'status' => 'in_progress',
            'created_at' => date('c'),
            'updated_at' => date('c')
        ];
        
        // Agregar datos específicos según tipo de salida
        if ($tripType === 'rental') {
            $rental['client'] = [
                'name' => trim($data['client']['name'] ?? $data['client_name'] ?? ''),
                'phone' => trim($data['client']['phone'] ?? $data['client_phone'] ?? ''),
                'email' => trim($data['client']['email'] ?? $data['client_email'] ?? ''),
                'document' => trim($data['client']['document'] ?? $data['client_document'] ?? '')
            ];
            $rental['financials'] = [
                'rate_per_km' => (float) ($data['rate_per_km'] ?? 0),
                'rental_cost' => 0,
                'additional_charges' => 0,
                'additional_charges_desc' => '',
                'discounts' => 0,
                'discounts_desc' => '',
                'total_cost' => 0
            ];
            // Para rentas: destino y propósito por defecto
            $rental['internal'] = [
                'responsible' => trim($data['client']['name'] ?? $data['client_name'] ?? ''),
                'destination' => trim($data['internal']['destination'] ?? 'Renta'),
                'purpose' => trim($data['internal']['purpose'] ?? 'Rentado'),
                'description' => ''
            ];
        } else {
            $rental['internal'] = [
                'responsible' => trim($data['internal']['responsible'] ?? $data['assigned_to'] ?? ''),
                'destination' => trim($data['internal']['destination'] ?? $data['destination'] ?? ''),
                'purpose' => trim($data['internal']['purpose'] ?? $data['purpose'] ?? ''),
                'description' => trim($data['internal']['description'] ?? $data['trip_description'] ?? '')
            ];
            $rental['expenses'] = [];
        }
        
        // Datos legacy para compatibilidad
        $rental['departure_datetime'] = $rental['departure']['datetime'];
        $rental['departure_odometer'] = $rental['departure']['odometer'];
        $rental['fuel_start'] = $rental['departure']['fuel_level'];
        $rental['vehicle_condition_start'] = $rental['departure']['vehicle_condition'];
        $rental['notes'] = $rental['departure']['notes'];
        // Ahora siempre hay internal, así que podemos acceder directamente
        $rental['destination'] = $rental['internal']['destination'] ?? '';
        $rental['purpose'] = $rental['internal']['purpose'] ?? '';
        
        // Guardar renta
        if ($this->jsonHandler->append($this->dataFile, $rental)) {
            // Cambiar estado del vehículo a 'rented'
            $vehicleManager->changeStatus($data['vehicle_id'], 'rented');
            
            // Registrar en auditoría con información del vehículo
            $userId = $_SESSION['user_id'] ?? 'system';
            $this->auditManager->log(
                AuditManager::OPERATION_RENTAL_CREATE,
                $userId,
                [
                    'trip_type' => $tripType,
                    'vehicle_id' => $data['vehicle_id'],
                    'plate' => $vehicle['plate'] ?? null,
                    'vehicle_brand' => $vehicle['brand'] ?? null,
                    'vehicle_model' => $vehicle['model'] ?? null,
                    'area_id' => $data['area_id'] ?? null,
                    'departure_datetime' => $rental['departure']['datetime'],
                    'departure_odometer' => $rental['departure']['odometer'],
                    'destination' => $rental['internal']['destination'] ?? '',
                    'responsible' => $rental['internal']['responsible'] ?? ($rental['client']['name'] ?? '')
                ],
                $rental['id']
            );
            
            return [
                'success' => true,
                'message' => 'Salida registrada exitosamente',
                'rental' => $rental
            ];
        }
        
        return ['success' => false, 'message' => 'Error al guardar la salida'];
    }
    
    /**
     * Actualizar renta existente
     * @param string $id ID de la renta
     * @param array $data Datos a actualizar
     * @return array Resultado de la operación
     */
    public function update(string $id, array $data): array
    {
        $rental = $this->getById($id);
        
        if (!$rental) {
            return ['success' => false, 'message' => 'Renta no encontrada'];
        }
        
        // Solo permitir edición si está en progreso
        if ($rental['status'] !== 'in_progress') {
            return ['success' => false, 'message' => 'Solo se pueden editar rentas en progreso'];
        }
        
        $updates = [];
        $tripType = $rental['trip_type'] ?? 'rental';
        
        // Actualizar datos de cliente si es tipo renta
        if ($tripType === 'rental') {
            if (isset($data['client']) || isset($data['client_name'])) {
                $updates['client'] = [
                    'name' => trim($data['client']['name'] ?? $data['client_name'] ?? $rental['client']['name'] ?? ''),
                    'phone' => trim($data['client']['phone'] ?? $data['client_phone'] ?? $rental['client']['phone'] ?? ''),
                    'email' => trim($data['client']['email'] ?? $data['client_email'] ?? $rental['client']['email'] ?? ''),
                    'document' => trim($data['client']['document'] ?? $data['client_document'] ?? $rental['client']['document'] ?? '')
                ];
                $updates['assigned_to'] = $updates['client']['name'];
            }
            
            // Actualizar tarifa por km
            if (isset($data['rate_per_km'])) {
                $updates['financials'] = $rental['financials'] ?? [];
                $updates['financials']['rate_per_km'] = (float) $data['rate_per_km'];
            }
        } else {
            // Actualizar datos internos para diligencia/otro
            if (isset($data['internal']) || isset($data['responsible_name'])) {
                $updates['internal'] = [
                    'responsible' => trim($data['internal']['responsible'] ?? $data['responsible_name'] ?? $rental['internal']['responsible'] ?? ''),
                    'destination' => trim($data['internal']['destination'] ?? $data['destination'] ?? $rental['internal']['destination'] ?? ''),
                    'purpose' => trim($data['internal']['purpose'] ?? $data['purpose'] ?? $rental['internal']['purpose'] ?? ''),
                    'description' => trim($data['internal']['description'] ?? $data['trip_description'] ?? $rental['internal']['description'] ?? '')
                ];
                $updates['assigned_to'] = $updates['internal']['responsible'];
                // Actualizar campos legacy
                $updates['destination'] = $updates['internal']['destination'];
                $updates['purpose'] = $updates['internal']['purpose'];
            }
        }
        
        // Campos simples editables
        $editableFields = ['expected_return', 'notes', 'notes_checkout'];
        foreach ($editableFields as $field) {
            if (isset($data[$field])) {
                $updates[$field] = is_string($data[$field]) ? trim($data[$field]) : $data[$field];
            }
        }
        
        // Actualizar datos de salida si se proporcionan
        if (isset($data['departure_datetime']) || isset($data['fuel_start']) || isset($data['vehicle_condition_start'])) {
            $updates['departure'] = $rental['departure'] ?? [];
            
            if (isset($data['departure_datetime'])) {
                $updates['departure']['datetime'] = $data['departure_datetime'];
                $updates['departure_datetime'] = $data['departure_datetime']; // Legacy
            }
            if (isset($data['fuel_start'])) {
                $updates['departure']['fuel_level'] = $data['fuel_start'];
                $updates['fuel_start'] = $data['fuel_start']; // Legacy
            }
            if (isset($data['vehicle_condition_start'])) {
                $updates['departure']['vehicle_condition'] = $data['vehicle_condition_start'];
                $updates['vehicle_condition_start'] = $data['vehicle_condition_start']; // Legacy
            }
            if (isset($data['notes_checkout'])) {
                $updates['departure']['notes'] = $data['notes_checkout'];
            }
        }
        
        if (empty($updates)) {
            return ['success' => false, 'message' => 'No hay cambios para guardar'];
        }
        
        $updates['updated_at'] = date('c');
        
        // Obtener información del vehículo para la auditoría
        $vehicleManager = new VehicleManager();
        $vehicle = $vehicleManager->getById($rental['vehicle_id']);
        
        if ($this->jsonHandler->update($this->dataFile, $id, $updates)) {
            // Registrar en auditoría con información del vehículo
            $userId = $_SESSION['user_id'] ?? 'system';
            $this->auditManager->log(
                AuditManager::OPERATION_RENTAL_UPDATE,
                $userId,
                [
                    'trip_type' => $rental['trip_type'] ?? 'unknown',
                    'vehicle_id' => $rental['vehicle_id'] ?? '',
                    'plate' => $vehicle['plate'] ?? null,
                    'vehicle_brand' => $vehicle['brand'] ?? null,
                    'vehicle_model' => $vehicle['model'] ?? null,
                    'changes' => array_keys($updates)
                ],
                $id
            );
            
            return [
                'success' => true,
                'message' => 'Renta actualizada exitosamente',
                'rental' => array_merge($rental, $updates)
            ];
        }
        
        return ['success' => false, 'message' => 'Error al actualizar la renta'];
    }
    
    /**
     * Registrar retorno de vehículo (check-in)
     * @param string $id ID de la renta
     * @param array $data Datos del retorno
     * @return array Resultado de la operación
     */
    public function checkin(string $id, array $data): array
    {
        $rental = $this->getById($id);
        
        if (!$rental) {
            return ['success' => false, 'message' => 'Renta no encontrada'];
        }
        
        if ($rental['status'] !== 'in_progress') {
            return ['success' => false, 'message' => 'Esta renta ya no está activa'];
        }
        
        // Validar campos requeridos
        if (empty($data['return_datetime'])) {
            return ['success' => false, 'message' => 'La fecha/hora de retorno es requerida'];
        }
        
        if (!isset($data['return_odometer']) || $data['return_odometer'] === '') {
            return ['success' => false, 'message' => 'El kilometraje de retorno es requerido'];
        }
        
        $returnOdometer = (int) $data['return_odometer'];
        $departureOdometer = $rental['departure']['odometer'] ?? $rental['departure_odometer'] ?? 0;
        
        // Validar que el kilometraje de retorno sea mayor o igual al de salida
        if ($returnOdometer < $departureOdometer) {
            return [
                'success' => false, 
                'message' => "El kilometraje de retorno ({$returnOdometer} km) no puede ser menor al de salida ({$departureOdometer} km)"
            ];
        }
        
        // Determinar estado del vehículo después del retorno
        $vehicleStatus = 'available';
        if (isset($data['needs_maintenance']) && $data['needs_maintenance']) {
            $vehicleStatus = 'maintenance';
        }
        
        // Calcular costos
        $tripType = $rental['trip_type'] ?? 'rental';
        $kmTraveled = $returnOdometer - $departureOdometer;
        $ratePerKm = (float) ($rental['financials']['rate_per_km'] ?? $data['rate_per_km'] ?? 0);
        $rentalCost = $kmTraveled * $ratePerKm;
        $additionalCharges = (float) ($data['additional_charges'] ?? 0);
        $discounts = (float) ($data['discounts'] ?? 0);
        
        // Actualizar registro de retorno
        $returnData = [
            'datetime' => $data['return_datetime'],
            'odometer' => $returnOdometer,
            'fuel_level' => $data['fuel_end'] ?? null,
            'vehicle_condition' => $data['vehicle_condition_end'] ?? 'good',
            'notes' => trim($data['return_notes'] ?? '')
        ];
        
        // Actualizar renta
        $updates = [
            'return' => $returnData,
            // Datos legacy para compatibilidad
            'return_datetime' => $returnData['datetime'],
            'return_odometer' => $returnData['odometer'],
            'fuel_end' => $returnData['fuel_level'],
            'vehicle_condition_end' => $returnData['vehicle_condition'],
            'return_notes' => $returnData['notes'],
            'status' => 'returned',
            'updated_at' => date('c')
        ];
        
        // Actualizar financials si es renta
        if ($tripType === 'rental') {
            $totalCost = $rentalCost + $additionalCharges - $discounts;
            $updates['financials'] = [
                'rate_per_km' => $ratePerKm,
                'rental_cost' => $rentalCost,
                'additional_charges' => $additionalCharges,
                'additional_charges_desc' => trim($data['additional_charges_desc'] ?? ''),
                'discounts' => $discounts,
                'discounts_desc' => trim($data['discounts_desc'] ?? ''),
                'total_cost' => $totalCost
            ];
        } else {
            // Gastos para diligencias
            $expenses = $data['expenses'] ?? [];
            $totalExpenses = 0;
            
            if (is_array($expenses)) {
                foreach ($expenses as $expense) {
                    $totalExpenses += (float) ($expense['amount'] ?? 0);
                }
            }
            
            $updates['expenses'] = $expenses;
            $updates['total_expenses'] = $totalExpenses;
        }
        
        if ($this->jsonHandler->update($this->dataFile, $id, $updates)) {
            // Actualizar vehículo: estado y kilometraje
            $vehicleManager = new VehicleManager();
            $vehicleManager->changeStatus($rental['vehicle_id'], $vehicleStatus);
            $vehicleManager->updateMileage($rental['vehicle_id'], $returnOdometer);
            
            // Obtener información del vehículo para la auditoría
            $vehicle = $vehicleManager->getById($rental['vehicle_id']);
            
            // Registrar en auditoría (operación crítica)
            $userId = $_SESSION['user_id'] ?? 'system';
            $this->auditManager->log(
                AuditManager::OPERATION_RENTAL_CHECKIN,
                $userId,
                [
                    'trip_type' => $rental['trip_type'] ?? 'unknown',
                    'vehicle_id' => $rental['vehicle_id'],
                    'plate' => $vehicle['plate'] ?? null,
                    'vehicle_brand' => $vehicle['brand'] ?? null,
                    'vehicle_model' => $vehicle['model'] ?? null,
                    'return_datetime' => $data['return_datetime'],
                    'return_odometer' => $returnOdometer,
                    'km_traveled' => $kmTraveled,
                    'total_cost' => $updates['financials']['total_cost'] ?? 0,
                    'total_expenses' => $totalExpenses ?? 0,
                    'needs_maintenance' => ($data['needs_maintenance'] ?? false),
                    'vehicle_status' => $vehicleStatus
                ],
                $id
            );
            
            return [
                'success' => true,
                'message' => 'Retorno registrado exitosamente',
                'rental' => array_merge($rental, $updates),
                'vehicle_status' => $vehicleStatus
            ];
        }
        
        return ['success' => false, 'message' => 'Error al registrar el retorno'];
    }
    
    /**
     * Cancelar renta
     * @param string $id ID de la renta
     * @param string $reason Motivo de cancelación
     * @return array Resultado de la operación
     */
    public function cancel(string $id, string $reason = ''): array
    {
        $rental = $this->getById($id);
        
        if (!$rental) {
            return ['success' => false, 'message' => 'Renta no encontrada'];
        }
        
        if ($rental['status'] !== 'in_progress') {
            return ['success' => false, 'message' => 'Solo se pueden cancelar rentas en progreso'];
        }
        
        $updates = [
            'status' => 'cancelled',
            'cancellation_reason' => trim($reason),
            'cancelled_at' => date('c'),
            'cancelled_by' => $_SESSION['user_id'] ?? '',
            'updated_at' => date('c')
        ];
        
        if ($this->jsonHandler->update($this->dataFile, $id, $updates)) {
            // Restaurar estado del vehículo a disponible
            $vehicleManager = new VehicleManager();
            $vehicleManager->changeStatus($rental['vehicle_id'], 'available');
            
            return [
                'success' => true,
                'message' => 'Renta cancelada exitosamente',
                'rental' => array_merge($rental, $updates)
            ];
        }
        
        return ['success' => false, 'message' => 'Error al cancelar la renta'];
    }
    
    /**
     * Obtener estadísticas de rentas
     * @param array $vehicleIds IDs de vehículos a considerar
     * @return array Estadísticas
     */
    public function getStats(array $vehicleIds = []): array
    {
        $rentals = empty($vehicleIds) 
            ? $this->getAll() 
            : $this->getByVehicleIds($vehicleIds);
        
        $stats = [
            'total' => count($rentals),
            'in_progress' => 0,
            'returned' => 0,
            'cancelled' => 0,
            'overdue' => 0,
            'total_km' => 0,
            'this_month' => 0
        ];
        
        $currentMonth = date('Y-m');
        
        foreach ($rentals as $rental) {
            $status = $rental['status'] ?? 'in_progress';
            if (isset($stats[$status])) {
                $stats[$status]++;
            }
            
            // Calcular kilómetros recorridos
            $returnOdometer = $rental['return_odometer'] ?? null;
            $departureOdometer = $rental['departure_odometer'] ?? null;
            if ($returnOdometer && $departureOdometer) {
                $stats['total_km'] += ($returnOdometer - $departureOdometer);
            }
            
            // Rentas de este mes
            $rentalMonth = date('Y-m', strtotime($rental['departure_datetime'] ?? $rental['created_at']));
            if ($rentalMonth === $currentMonth) {
                $stats['this_month']++;
            }
        }
        
        return $stats;
    }
    
    /**
     * Verificar rentas vencidas y marcarlas
     * @return int Número de rentas marcadas como vencidas
     */
    public function checkOverdueRentals(): int
    {
        $rentals = $this->getAll();
        $count = 0;
        $now = time();
        
        foreach ($rentals as $rental) {
            if ($rental['status'] !== 'in_progress') {
                continue;
            }
            
            // Verificar si tiene fecha de retorno esperada y ya pasó
            if (!empty($rental['expected_return'])) {
                $expectedTime = strtotime($rental['expected_return']);
                if ($expectedTime && $now > $expectedTime) {
                    $this->jsonHandler->update($this->dataFile, $rental['id'], [
                        'status' => 'overdue',
                        'updated_at' => date('c')
                    ]);
                    $count++;
                }
            }
        }
        
        return $count;
    }
    
    /**
     * Obtener historial de rentas por vehículo para reportes
     * @param string $vehicleId ID del vehículo
     * @param string|null $startDate Fecha inicial (YYYY-MM-DD)
     * @param string|null $endDate Fecha final (YYYY-MM-DD)
     * @return array Lista de rentas con datos enriquecidos
     */
    public function getVehicleHistory(string $vehicleId, ?string $startDate = null, ?string $endDate = null): array
    {
        $rentals = $this->getByVehicle($vehicleId);
        
        // Filtrar por fecha si se proporcionan
        if ($startDate || $endDate) {
            $rentals = array_filter($rentals, function($r) use ($startDate, $endDate) {
                $date = date('Y-m-d', strtotime($r['departure_datetime'] ?? $r['created_at']));
                if ($startDate && $date < $startDate) return false;
                if ($endDate && $date > $endDate) return false;
                return true;
            });
        }
        
        // Enriquecer con datos calculados
        return array_map(function($r) {
            $r['km_traveled'] = 0;
            if ($r['return_odometer'] && $r['departure_odometer']) {
                $r['km_traveled'] = $r['return_odometer'] - $r['departure_odometer'];
            }
            
            $r['duration_hours'] = null;
            if ($r['return_datetime'] && $r['departure_datetime']) {
                $diff = strtotime($r['return_datetime']) - strtotime($r['departure_datetime']);
                $r['duration_hours'] = round($diff / 3600, 1);
            }
            
            return $r;
        }, array_values($rentals));
    }
    
    /**
     * Eliminar renta (soft delete)
     * @param string $id ID de la renta
     * @return array Resultado de la operación
     */
    public function delete(string $id): array
    {
        $rental = $this->getById($id);
        
        if (!$rental) {
            return ['success' => false, 'message' => 'Renta no encontrada'];
        }
        
        // No eliminar si está en progreso
        if ($rental['status'] === 'in_progress') {
            return ['success' => false, 'message' => 'No se puede eliminar una renta activa. Cancélela primero.'];
        }
        
        $updates = [
            'deleted' => true,
            'deleted_at' => date('c'),
            'deleted_by' => $_SESSION['user_id'] ?? '',
            'updated_at' => date('c')
        ];
        
        if ($this->jsonHandler->update($this->dataFile, $id, $updates)) {
            // Obtener información del vehículo para la auditoría
            $vehicleManager = new VehicleManager();
            $vehicle = $vehicleManager->getById($rental['vehicle_id']);
            
            // Registrar en auditoría con información del vehículo
            $userId = $_SESSION['user_id'] ?? 'system';
            $this->auditManager->log(
                AuditManager::OPERATION_RENTAL_DELETE,
                $userId,
                [
                    'trip_type' => $rental['trip_type'] ?? 'unknown',
                    'vehicle_id' => $rental['vehicle_id'] ?? '',
                    'plate' => $vehicle['plate'] ?? null,
                    'vehicle_brand' => $vehicle['brand'] ?? null,
                    'vehicle_model' => $vehicle['model'] ?? null,
                    'status_before_delete' => $rental['status'] ?? ''
                ],
                $id
            );
            
            return ['success' => true, 'message' => 'Renta eliminada exitosamente'];
        }
        
        return ['success' => false, 'message' => 'Error al eliminar la renta'];
    }
}
