<?php
/**
 * MaintenanceManager.php - Gestión de Mantenimientos de Vehículos
 * 
 * Maneja las operaciones CRUD para los mantenimientos del sistema.
 * Cada mantenimiento está asociado a un vehículo y un área.
 * 
 * Tipos de mantenimiento:
 * - preventive: Mantenimiento preventivo programado
 * - corrective: Mantenimiento correctivo por falla
 * - inspection: Inspección técnica o revisión
 * 
 * Estados de mantenimiento:
 * - scheduled: Programado, pendiente de iniciar
 * - in_progress: En progreso, vehículo en taller
 * - completed: Completado
 * - cancelled: Cancelado
 */

class MaintenanceManager
{
    private JsonHandler $jsonHandler;
    private string $dataFile = 'maintenances';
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
     * Obtener tipos de mantenimiento con etiquetas y colores
     * @return array Tipos disponibles
     */
    public static function getMaintenanceTypes(): array
    {
        return [
            'preventive' => [
                'label' => 'Preventivo',
                'color' => 'primary',
                'icon' => 'calendar-check',
                'description' => 'Mantenimiento programado para prevenir fallas'
            ],
            'corrective' => [
                'label' => 'Correctivo',
                'color' => 'danger',
                'icon' => 'tools',
                'description' => 'Reparación por falla o daño detectado'
            ],
            'inspection' => [
                'label' => 'Inspección',
                'color' => 'info',
                'icon' => 'clipboard-check',
                'description' => 'Revisión técnica o inspección general'
            ]
        ];
    }
    
    /**
     * Obtener estados de mantenimiento con etiquetas y colores
     * @return array Estados disponibles
     */
    public static function getMaintenanceStatuses(): array
    {
        return [
            'scheduled' => [
                'label' => 'Programado',
                'color' => 'secondary',
                'icon' => 'calendar-event'
            ],
            'in_progress' => [
                'label' => 'En Progreso',
                'color' => 'warning',
                'icon' => 'gear-wide-connected'
            ],
            'completed' => [
                'label' => 'Completado',
                'color' => 'success',
                'icon' => 'check-circle-fill'
            ],
            'cancelled' => [
                'label' => 'Cancelado',
                'color' => 'dark',
                'icon' => 'x-circle-fill'
            ]
        ];
    }
    
    /**
     * Obtener prioridades de mantenimiento
     * @return array Prioridades disponibles
     */
    public static function getMaintenancePriorities(): array
    {
        return [
            'low' => [
                'label' => 'Baja',
                'color' => 'secondary',
                'icon' => 'arrow-down'
            ],
            'medium' => [
                'label' => 'Media',
                'color' => 'warning',
                'icon' => 'dash'
            ],
            'high' => [
                'label' => 'Alta',
                'color' => 'danger',
                'icon' => 'arrow-up'
            ],
            'urgent' => [
                'label' => 'Urgente',
                'color' => 'danger',
                'icon' => 'exclamation-triangle-fill'
            ]
        ];
    }
    
    /**
     * Obtener todos los mantenimientos
     * @param bool $onlyActive Solo mantenimientos activos (no eliminados)
     * @return array Lista de mantenimientos
     */
    public function getAll(bool $onlyActive = true): array
    {
        $maintenances = $this->jsonHandler->read($this->dataFile) ?: [];
        
        if ($onlyActive) {
            $maintenances = array_filter($maintenances, fn($m) => !($m['deleted'] ?? false));
        }
        
        // Ordenar por fecha programada descendente
        usort($maintenances, function($a, $b) {
            return strtotime($b['scheduled_date'] ?? $b['created_at']) 
                 - strtotime($a['scheduled_date'] ?? $a['created_at']);
        });
        
        return array_values($maintenances);
    }
    
    /**
     * Obtener mantenimiento por ID
     * @param string $id ID del mantenimiento
     * @return array|null Datos del mantenimiento o null
     */
    public function getById(string $id): ?array
    {
        $maintenance = $this->jsonHandler->findById($this->dataFile, $id);
        
        if ($maintenance && !($maintenance['deleted'] ?? false)) {
            return $maintenance;
        }
        
        return null;
    }
    
    /**
     * Obtener mantenimientos por área
     * @param string $areaId ID del área
     * @return array Lista de mantenimientos del área
     */
    public function getByArea(string $areaId): array
    {
        $maintenances = $this->getAll();
        
        return array_values(array_filter($maintenances, function($m) use ($areaId) {
            return ($m['area_id'] ?? '') === $areaId;
        }));
    }
    
    /**
     * Obtener mantenimientos por vehículo
     * @param string $vehicleId ID del vehículo
     * @return array Lista de mantenimientos del vehículo
     */
    public function getByVehicle(string $vehicleId): array
    {
        $maintenances = $this->getAll();
        
        return array_values(array_filter($maintenances, function($m) use ($vehicleId) {
            return ($m['vehicle_id'] ?? '') === $vehicleId;
        }));
    }
    
    /**
     * Obtener mantenimientos por IDs de vehículos
     * @param array $vehicleIds Array de IDs de vehículos
     * @return array Lista de mantenimientos
     */
    public function getByVehicleIds(array $vehicleIds): array
    {
        $maintenances = $this->getAll();
        
        return array_values(array_filter($maintenances, function($m) use ($vehicleIds) {
            return in_array($m['vehicle_id'] ?? '', $vehicleIds);
        }));
    }
    
    /**
     * Obtener mantenimientos por estado
     * @param string|array $status Estado(s) del mantenimiento
     * @return array Lista de mantenimientos
     */
    public function getByStatus(string|array $status): array
    {
        $maintenances = $this->getAll();
        $statuses = is_array($status) ? $status : [$status];
        
        return array_values(array_filter($maintenances, function($m) use ($statuses) {
            return in_array($m['status'] ?? '', $statuses);
        }));
    }
    
    /**
     * Obtener mantenimientos por tipo
     * @param string $type Tipo del mantenimiento
     * @return array Lista de mantenimientos
     */
    public function getByType(string $type): array
    {
        $maintenances = $this->getAll();
        
        return array_values(array_filter($maintenances, function($m) use ($type) {
            return ($m['type'] ?? '') === $type;
        }));
    }
    
    /**
     * Obtener mantenimientos pendientes (programados o en progreso)
     * @param string|null $areaId Filtrar por área (opcional)
     * @return array Lista de mantenimientos pendientes
     */
    public function getPending(?string $areaId = null): array
    {
        $maintenances = $this->getByStatus(['scheduled', 'in_progress']);
        
        if ($areaId) {
            $maintenances = array_filter($maintenances, fn($m) => ($m['area_id'] ?? '') === $areaId);
        }
        
        // Ordenar por prioridad y fecha
        usort($maintenances, function($a, $b) {
            $priorityOrder = ['urgent' => 1, 'high' => 2, 'medium' => 3, 'low' => 4];
            $aPriority = $priorityOrder[$a['priority'] ?? 'medium'] ?? 3;
            $bPriority = $priorityOrder[$b['priority'] ?? 'medium'] ?? 3;
            
            if ($aPriority !== $bPriority) {
                return $aPriority - $bPriority;
            }
            
            return strtotime($a['scheduled_date'] ?? '') - strtotime($b['scheduled_date'] ?? '');
        });
        
        return array_values($maintenances);
    }
    
    /**
     * Obtener mantenimientos programados para esta semana
     * @param string|null $areaId Filtrar por área (opcional)
     * @return array Lista de mantenimientos
     */
    public function getScheduledThisWeek(?string $areaId = null): array
    {
        $maintenances = $this->getByStatus('scheduled');
        
        $weekStart = date('Y-m-d', strtotime('monday this week'));
        $weekEnd = date('Y-m-d', strtotime('sunday this week'));
        
        $maintenances = array_filter($maintenances, function($m) use ($weekStart, $weekEnd) {
            $date = $m['scheduled_date'] ?? '';
            return $date >= $weekStart && $date <= $weekEnd;
        });
        
        if ($areaId) {
            $maintenances = array_filter($maintenances, fn($m) => ($m['area_id'] ?? '') === $areaId);
        }
        
        return array_values($maintenances);
    }
    
    /**
     * Obtener mantenimientos vencidos (programados con fecha pasada)
     * @param string|null $areaId Filtrar por área (opcional)
     * @return array Lista de mantenimientos vencidos
     */
    public function getOverdue(?string $areaId = null): array
    {
        $maintenances = $this->getByStatus('scheduled');
        $today = date('Y-m-d');
        
        $maintenances = array_filter($maintenances, function($m) use ($today) {
            $date = $m['scheduled_date'] ?? '';
            return $date < $today;
        });
        
        if ($areaId) {
            $maintenances = array_filter($maintenances, fn($m) => ($m['area_id'] ?? '') === $areaId);
        }
        
        return array_values($maintenances);
    }
    
    /**
     * Crear nuevo mantenimiento
     * @param array $data Datos del mantenimiento
     * @return array Resultado de la operación
     */
    public function create(array $data): array
    {
        // Validar datos requeridos
        if (empty($data['vehicle_id'] ?? '')) {
            return ['success' => false, 'message' => 'El vehículo es requerido'];
        }
        
        if (empty($data['type'] ?? '')) {
            return ['success' => false, 'message' => 'El tipo de mantenimiento es requerido'];
        }
        
        if (empty($data['description'] ?? '')) {
            return ['success' => false, 'message' => 'La descripción es requerida'];
        }
        
        if (empty($data['scheduled_date'] ?? '')) {
            return ['success' => false, 'message' => 'La fecha programada es requerida'];
        }
        
        // Verificar que el vehículo existe
        $vehicleManager = new VehicleManager();
        $vehicle = $vehicleManager->getById($data['vehicle_id']);
        
        if (!$vehicle) {
            return ['success' => false, 'message' => 'Vehículo no encontrado'];
        }
        
        // Verificar que el vehículo no tenga una renta activa (validación cruzada)
        $rentalManager = new RentalManager();
        $activeRental = $rentalManager->getActiveRental($data['vehicle_id']);
        if ($activeRental) {
            return [
                'success' => false, 
                'message' => 'El vehículo tiene una salida activa. Debe completarse antes de crear mantenimiento.'
            ];
        }
        
        // Verificar que el vehículo no esté ya en mantenimiento (si se quiere iniciar de inmediato)
        if (($data['status'] ?? 'scheduled') === 'in_progress') {
            if ($vehicle['status'] === 'maintenance') {
                return ['success' => false, 'message' => 'El vehículo ya está en mantenimiento'];
            }
            if ($vehicle['status'] === 'rented') {
                return ['success' => false, 'message' => 'El vehículo está en uso (rentado/salida activa)'];
            }
        }
        
        $maintenanceId = generateId('mnt');
        
        $newMaintenance = [
            'id' => $maintenanceId,
            'vehicle_id' => $data['vehicle_id'],
            'area_id' => $vehicle['area_id'] ?? $data['area_id'] ?? null,
            'type' => $data['type'],
            'status' => $data['status'] ?? 'scheduled',
            'priority' => $data['priority'] ?? 'medium',
            'description' => trim($data['description']),
            'scheduled_date' => $data['scheduled_date'],
            'estimated_duration' => $data['estimated_duration'] ?? null,
            'started_at' => null,
            'completed_at' => null,
            'estimated_cost' => (float)($data['estimated_cost'] ?? 0),
            'actual_cost' => null,
            'provider' => trim($data['provider'] ?? ''),
            'contact' => trim($data['contact'] ?? ''),
            'odometer_start' => null,
            'odometer_end' => null,
            'notes' => trim($data['notes'] ?? ''),
            'completion_notes' => null,
            'attachments' => [],
            'created_by' => $_SESSION['user_id'] ?? null,
            'created_at' => date('c'),
            'updated_at' => date('c'),
            'deleted' => false
        ];
        
        // Si se inicia directamente, registrar fecha y cambiar estado del vehículo
        if ($newMaintenance['status'] === 'in_progress') {
            $newMaintenance['started_at'] = date('c');
            $newMaintenance['odometer_start'] = $vehicle['mileage'] ?? 0;
            $vehicleManager->changeStatus($data['vehicle_id'], 'maintenance');
        }
        
        if ($this->jsonHandler->append($this->dataFile, $newMaintenance)) {
            // Registrar en auditoría con información del vehículo
            $userId = $_SESSION['user_id'] ?? 'system';
            $this->auditManager->log(
                AuditManager::OPERATION_MAINTENANCE_CREATE,
                $userId,
                [
                    'type' => $newMaintenance['type'],
                    'vehicle_id' => $data['vehicle_id'],
                    'plate' => $vehicle['plate'] ?? null,
                    'vehicle_brand' => $vehicle['brand'] ?? null,
                    'vehicle_model' => $vehicle['model'] ?? null,
                    'area_id' => $newMaintenance['area_id'] ?? null,
                    'scheduled_date' => $newMaintenance['scheduled_date'],
                    'status' => $newMaintenance['status'],
                    'estimated_cost' => $newMaintenance['estimated_cost'],
                    'description' => $newMaintenance['description']
                ],
                $newMaintenance['id']
            );
            
            return [
                'success' => true, 
                'message' => 'Mantenimiento creado exitosamente', 
                'maintenance' => $newMaintenance
            ];
        }
        
        return ['success' => false, 'message' => 'Error al crear el mantenimiento'];
    }
    
    /**
     * Actualizar mantenimiento existente
     * @param string $id ID del mantenimiento
     * @param array $data Datos a actualizar
     * @return array Resultado de la operación
     */
    public function update(string $id, array $data): array
    {
        $maintenance = $this->getById($id);
        
        if (!$maintenance) {
            return ['success' => false, 'message' => 'Mantenimiento no encontrado'];
        }
        
        // Preparar actualizaciones
        $updates = [];
        
        if (isset($data['type'])) {
            $updates['type'] = $data['type'];
        }
        if (isset($data['status'])) {
            $updates['status'] = $data['status'];
        }
        if (isset($data['priority'])) {
            $updates['priority'] = $data['priority'];
        }
        if (isset($data['description'])) {
            $updates['description'] = trim($data['description']);
        }
        if (isset($data['scheduled_date'])) {
            $updates['scheduled_date'] = $data['scheduled_date'];
        }
        if (isset($data['estimated_duration'])) {
            $updates['estimated_duration'] = $data['estimated_duration'];
        }
        if (isset($data['started_at'])) {
            $updates['started_at'] = $data['started_at'];
        }
        if (isset($data['completed_at'])) {
            $updates['completed_at'] = $data['completed_at'];
        }
        if (isset($data['estimated_cost'])) {
            $updates['estimated_cost'] = (float)$data['estimated_cost'];
        }
        if (isset($data['actual_cost'])) {
            $updates['actual_cost'] = (float)$data['actual_cost'];
        }
        if (isset($data['provider'])) {
            $updates['provider'] = trim($data['provider']);
        }
        if (isset($data['contact'])) {
            $updates['contact'] = trim($data['contact']);
        }
        if (isset($data['odometer_start'])) {
            $updates['odometer_start'] = (int)$data['odometer_start'];
        }
        if (isset($data['odometer_end'])) {
            $updates['odometer_end'] = (int)$data['odometer_end'];
        }
        if (isset($data['notes'])) {
            $updates['notes'] = trim($data['notes']);
        }
        if (isset($data['completion_notes'])) {
            $updates['completion_notes'] = trim($data['completion_notes']);
        }
        if (isset($data['attachments'])) {
            $updates['attachments'] = $data['attachments'];
        }
        
        $updates['updated_at'] = date('c');
        
        // Obtener información del vehículo para la auditoría
        $vehicleManager = new VehicleManager();
        $vehicle = $vehicleManager->getById($maintenance['vehicle_id']);
        
        if ($this->jsonHandler->update($this->dataFile, $id, $updates)) {
            // Registrar en auditoría con información del vehículo
            $userId = $_SESSION['user_id'] ?? 'system';
            $this->auditManager->log(
                AuditManager::OPERATION_MAINTENANCE_UPDATE,
                $userId,
                [
                    'type' => $maintenance['type'] ?? 'unknown',
                    'vehicle_id' => $maintenance['vehicle_id'] ?? '',
                    'plate' => $vehicle['plate'] ?? null,
                    'vehicle_brand' => $vehicle['brand'] ?? null,
                    'vehicle_model' => $vehicle['model'] ?? null,
                    'changes' => array_keys($updates)
                ],
                $id
            );
            
            return [
                'success' => true, 
                'message' => 'Mantenimiento actualizado exitosamente',
                'maintenance' => array_merge($maintenance, $updates)
            ];
        }
        
        return ['success' => false, 'message' => 'Error al actualizar el mantenimiento'];
    }
    
    /**
     * Iniciar mantenimiento (cambiar a in_progress)
     * @param string $id ID del mantenimiento
     * @return array Resultado de la operación
     */
    public function start(string $id): array
    {
        $maintenance = $this->getById($id);
        
        if (!$maintenance) {
            return ['success' => false, 'message' => 'Mantenimiento no encontrado'];
        }
        
        if ($maintenance['status'] !== 'scheduled') {
            return ['success' => false, 'message' => 'Solo se pueden iniciar mantenimientos programados'];
        }
        
        // Verificar que el vehículo esté disponible
        $vehicleManager = new VehicleManager();
        $vehicle = $vehicleManager->getById($maintenance['vehicle_id']);
        
        if (!$vehicle) {
            return ['success' => false, 'message' => 'Vehículo no encontrado'];
        }
        
        // Verificar que el vehículo no tenga una renta activa (validación cruzada)
        $rentalManager = new RentalManager();
        $activeRental = $rentalManager->getActiveRental($maintenance['vehicle_id']);
        if ($activeRental) {
            return [
                'success' => false, 
                'message' => 'El vehículo tiene una salida activa. Debe completarse antes de iniciar mantenimiento.'
            ];
        }
        
        if ($vehicle['status'] === 'maintenance') {
            return ['success' => false, 'message' => 'El vehículo ya está en mantenimiento'];
        }
        
        if ($vehicle['status'] === 'rented') {
            return ['success' => false, 'message' => 'El vehículo está en uso (rentado/salida activa)'];
        }
        
        // Actualizar mantenimiento
        $result = $this->update($id, [
            'status' => 'in_progress',
            'started_at' => date('c'),
            'odometer_start' => $vehicle['mileage'] ?? 0
        ]);
        
        if ($result['success']) {
            // Cambiar estado del vehículo
            $vehicleManager->changeStatus($maintenance['vehicle_id'], 'maintenance');
            $result['message'] = 'Mantenimiento iniciado. Vehículo marcado como "En Mantenimiento"';
        }
        
        return $result;
    }
    
    /**
     * Completar mantenimiento
     * @param string $id ID del mantenimiento
     * @param array $data Datos de finalización
     * @return array Resultado de la operación
     */
    public function complete(string $id, array $data): array
    {
        $maintenance = $this->getById($id);
        
        if (!$maintenance) {
            return ['success' => false, 'message' => 'Mantenimiento no encontrado'];
        }
        
        if ($maintenance['status'] !== 'in_progress' && $maintenance['status'] !== 'scheduled') {
            return ['success' => false, 'message' => 'Este mantenimiento no puede ser completado'];
        }
        
        // Validar kilometraje final si se proporciona
        $odometerEnd = $data['odometer_end'] ?? null;
        if ($odometerEnd !== null) {
            $odometerStart = $maintenance['odometer_start'] ?? 0;
            if ((int)$odometerEnd < $odometerStart) {
                return ['success' => false, 'message' => 'El kilometraje final no puede ser menor al inicial'];
            }
        }
        
        // Actualizar mantenimiento
        $updates = [
            'status' => 'completed',
            'completed_at' => date('c'),
            'actual_cost' => isset($data['actual_cost']) ? (float)$data['actual_cost'] : $maintenance['estimated_cost'],
            'completion_notes' => trim($data['completion_notes'] ?? ''),
        ];
        
        if ($odometerEnd !== null) {
            $updates['odometer_end'] = (int)$odometerEnd;
        }
        
        // Si no se había iniciado, registrar inicio también
        if ($maintenance['status'] === 'scheduled') {
            $updates['started_at'] = $maintenance['completed_at'] ?? date('c');
        }
        
        $result = $this->update($id, $updates);
        
        if ($result['success']) {
            // Restaurar estado del vehículo y actualizar kilometraje
            $vehicleManager = new VehicleManager();
            $vehicleManager->changeStatus($maintenance['vehicle_id'], 'available');
            
            // Actualizar kilometraje del vehículo si se proporcionó
            if ($odometerEnd !== null) {
                $vehicleManager->updateMileage($maintenance['vehicle_id'], (int)$odometerEnd);
            }
            
            $result['message'] = 'Mantenimiento completado. Vehículo disponible nuevamente';
        }
        
        return $result;
    }
    
    /**
     * Cancelar mantenimiento
     * @param string $id ID del mantenimiento
     * @param string $reason Motivo de cancelación
     * @return array Resultado de la operación
     */
    public function cancel(string $id, string $reason = ''): array
    {
        $maintenance = $this->getById($id);
        
        if (!$maintenance) {
            return ['success' => false, 'message' => 'Mantenimiento no encontrado'];
        }
        
        if ($maintenance['status'] === 'completed') {
            return ['success' => false, 'message' => 'No se puede cancelar un mantenimiento completado'];
        }
        
        if ($maintenance['status'] === 'cancelled') {
            return ['success' => false, 'message' => 'El mantenimiento ya está cancelado'];
        }
        
        // Si estaba en progreso, restaurar estado del vehículo
        $wasInProgress = $maintenance['status'] === 'in_progress';
        
        $result = $this->update($id, [
            'status' => 'cancelled',
            'completion_notes' => 'CANCELADO: ' . trim($reason)
        ]);
        
        if ($result['success'] && $wasInProgress) {
            $vehicleManager = new VehicleManager();
            $vehicleManager->changeStatus($maintenance['vehicle_id'], 'available');
            $result['message'] = 'Mantenimiento cancelado. Vehículo disponible nuevamente';
        }
        
        return $result;
    }
    
    /**
     * Eliminar mantenimiento (soft delete)
     * @param string $id ID del mantenimiento
     * @return array Resultado de la operación
     */
    public function delete(string $id): array
    {
        $maintenance = $this->getById($id);
        
        if (!$maintenance) {
            return ['success' => false, 'message' => 'Mantenimiento no encontrado'];
        }
        
        // No permitir eliminar si está en progreso
        if ($maintenance['status'] === 'in_progress') {
            return ['success' => false, 'message' => 'No se puede eliminar un mantenimiento en progreso'];
        }
        
        if ($this->jsonHandler->update($this->dataFile, $id, [
            'deleted' => true,
            'updated_at' => date('c')
        ])) {
            // Obtener información del vehículo para la auditoría
            $vehicleManager = new VehicleManager();
            $vehicle = $vehicleManager->getById($maintenance['vehicle_id']);
            
            // Registrar en auditoría con información del vehículo
            $userId = $_SESSION['user_id'] ?? 'system';
            $this->auditManager->log(
                AuditManager::OPERATION_MAINTENANCE_DELETE,
                $userId,
                [
                    'type' => $maintenance['type'] ?? 'unknown',
                    'vehicle_id' => $maintenance['vehicle_id'] ?? '',
                    'plate' => $vehicle['plate'] ?? null,
                    'vehicle_brand' => $vehicle['brand'] ?? null,
                    'vehicle_model' => $vehicle['model'] ?? null,
                    'status_before_delete' => $maintenance['status'] ?? '',
                    'description' => $maintenance['description'] ?? ''
                ],
                $id
            );
            
            return ['success' => true, 'message' => 'Mantenimiento eliminado exitosamente'];
        }
        
        return ['success' => false, 'message' => 'Error al eliminar el mantenimiento'];
    }
    
    /**
     * Agregar archivo adjunto al mantenimiento
     * @param string $id ID del mantenimiento
     * @param array $attachmentData Datos del adjunto
     * @return array Resultado de la operación
     */
    public function addAttachment(string $id, array $attachmentData): array
    {
        $maintenance = $this->getById($id);
        
        if (!$maintenance) {
            return ['success' => false, 'message' => 'Mantenimiento no encontrado'];
        }
        
        $attachments = $maintenance['attachments'] ?? [];
        $attachments[] = $attachmentData;
        
        return $this->update($id, ['attachments' => $attachments]);
    }
    
    /**
     * Eliminar archivo adjunto del mantenimiento
     * @param string $id ID del mantenimiento
     * @param string $attachmentPath Ruta del adjunto a eliminar
     * @return array Resultado de la operación
     */
    public function removeAttachment(string $id, string $attachmentPath): array
    {
        $maintenance = $this->getById($id);
        
        if (!$maintenance) {
            return ['success' => false, 'message' => 'Mantenimiento no encontrado'];
        }
        
        $attachments = $maintenance['attachments'] ?? [];
        $attachments = array_filter($attachments, fn($att) => ($att['path'] ?? $att) !== $attachmentPath);
        $attachments = array_values($attachments); // Re-indexar
        
        return $this->update($id, ['attachments' => $attachments]);
    }
    
    /**
     * Obtener estadísticas de mantenimientos
     * @param array|null $vehicleIds Filtrar por IDs de vehículos (opcional)
     * @param string|null $areaId Filtrar por área (opcional)
     * @return array Estadísticas
     */
    public function getStats(?array $vehicleIds = null, ?string $areaId = null): array
    {
        $maintenances = $this->getAll();
        
        // Filtrar por vehículos si se especifica
        if ($vehicleIds !== null) {
            $maintenances = array_filter($maintenances, fn($m) => in_array($m['vehicle_id'] ?? '', $vehicleIds));
        }
        
        // Filtrar por área si se especifica
        if ($areaId !== null) {
            $maintenances = array_filter($maintenances, fn($m) => ($m['area_id'] ?? '') === $areaId);
        }
        
        $maintenances = array_values($maintenances);
        
        // Contar por estado
        $byStatus = [
            'scheduled' => 0,
            'in_progress' => 0,
            'completed' => 0,
            'cancelled' => 0
        ];
        
        // Contar por tipo
        $byType = [
            'preventive' => 0,
            'corrective' => 0,
            'inspection' => 0
        ];
        
        // Costos
        $totalEstimatedCost = 0;
        $totalActualCost = 0;
        $completedCount = 0;
        
        // Esta semana y vencidos
        $weekStart = date('Y-m-d', strtotime('monday this week'));
        $weekEnd = date('Y-m-d', strtotime('sunday this week'));
        $today = date('Y-m-d');
        $scheduledThisWeek = 0;
        $overdueCount = 0;
        
        foreach ($maintenances as $m) {
            $status = $m['status'] ?? 'scheduled';
            $type = $m['type'] ?? 'preventive';
            
            if (isset($byStatus[$status])) {
                $byStatus[$status]++;
            }
            
            if (isset($byType[$type])) {
                $byType[$type]++;
            }
            
            $totalEstimatedCost += (float)($m['estimated_cost'] ?? 0);
            
            if ($status === 'completed') {
                $totalActualCost += (float)($m['actual_cost'] ?? $m['estimated_cost'] ?? 0);
                $completedCount++;
            }
            
            // Esta semana
            $scheduledDate = $m['scheduled_date'] ?? '';
            if ($status === 'scheduled') {
                if ($scheduledDate >= $weekStart && $scheduledDate <= $weekEnd) {
                    $scheduledThisWeek++;
                }
                if ($scheduledDate < $today) {
                    $overdueCount++;
                }
            }
        }
        
        return [
            'total' => count($maintenances),
            'by_status' => $byStatus,
            'by_type' => $byType,
            'pending' => $byStatus['scheduled'] + $byStatus['in_progress'],
            'scheduled_this_week' => $scheduledThisWeek,
            'overdue' => $overdueCount,
            'costs' => [
                'total_estimated' => $totalEstimatedCost,
                'total_actual' => $totalActualCost,
                'average_actual' => $completedCount > 0 ? round($totalActualCost / $completedCount, 2) : 0
            ]
        ];
    }
    
    /**
     * Obtener historial de mantenimientos de un vehículo
     * @param string $vehicleId ID del vehículo
     * @param int $limit Límite de resultados (0 = sin límite)
     * @return array Lista de mantenimientos
     */
    public function getVehicleHistory(string $vehicleId, int $limit = 0): array
    {
        $maintenances = $this->getByVehicle($vehicleId);
        
        // Ordenar por fecha de creación descendente
        usort($maintenances, function($a, $b) {
            return strtotime($b['created_at'] ?? '') - strtotime($a['created_at'] ?? '');
        });
        
        if ($limit > 0) {
            $maintenances = array_slice($maintenances, 0, $limit);
        }
        
        return $maintenances;
    }
    
    /**
     * Verificar si un vehículo tiene mantenimiento activo
     * @param string $vehicleId ID del vehículo
     * @return bool
     */
    public function vehicleHasActiveMaintenance(string $vehicleId): bool
    {
        $maintenances = $this->getByVehicle($vehicleId);
        
        foreach ($maintenances as $m) {
            if ($m['status'] === 'in_progress') {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Obtener el mantenimiento activo de un vehículo
     * @param string $vehicleId ID del vehículo
     * @return array|null Mantenimiento activo o null
     */
    public function getActiveMaintenanceForVehicle(string $vehicleId): ?array
    {
        $maintenances = $this->getByVehicle($vehicleId);
        
        foreach ($maintenances as $m) {
            if ($m['status'] === 'in_progress') {
                return $m;
            }
        }
        
        return null;
    }
    
    /**
     * Buscar mantenimientos
     * @param array $filters Filtros de búsqueda
     * @return array Lista de mantenimientos filtrados
     */
    public function search(array $filters): array
    {
        $maintenances = $this->getAll();
        
        // Filtrar por área
        if (!empty($filters['area_id'])) {
            $maintenances = array_filter($maintenances, fn($m) => ($m['area_id'] ?? '') === $filters['area_id']);
        }
        
        // Filtrar por vehículo
        if (!empty($filters['vehicle_id'])) {
            $maintenances = array_filter($maintenances, fn($m) => ($m['vehicle_id'] ?? '') === $filters['vehicle_id']);
        }
        
        // Filtrar por IDs de vehículos (múltiples)
        if (!empty($filters['vehicle_ids'])) {
            $maintenances = array_filter($maintenances, fn($m) => in_array($m['vehicle_id'] ?? '', $filters['vehicle_ids']));
        }
        
        // Filtrar por tipo
        if (!empty($filters['type'])) {
            $maintenances = array_filter($maintenances, fn($m) => ($m['type'] ?? '') === $filters['type']);
        }
        
        // Filtrar por estado
        if (!empty($filters['status'])) {
            $statuses = is_array($filters['status']) ? $filters['status'] : [$filters['status']];
            $maintenances = array_filter($maintenances, fn($m) => in_array($m['status'] ?? '', $statuses));
        }
        
        // Filtrar por prioridad
        if (!empty($filters['priority'])) {
            $maintenances = array_filter($maintenances, fn($m) => ($m['priority'] ?? '') === $filters['priority']);
        }
        
        // Filtrar por rango de fechas
        if (!empty($filters['date_from'])) {
            $maintenances = array_filter($maintenances, function($m) use ($filters) {
                $date = $m['scheduled_date'] ?? '';
                return $date >= $filters['date_from'];
            });
        }
        
        if (!empty($filters['date_to'])) {
            $maintenances = array_filter($maintenances, function($m) use ($filters) {
                $date = $m['scheduled_date'] ?? '';
                return $date <= $filters['date_to'];
            });
        }
        
        // Filtrar por texto en descripción o proveedor
        if (!empty($filters['search'])) {
            $searchTerm = strtolower($filters['search']);
            $maintenances = array_filter($maintenances, function($m) use ($searchTerm) {
                return str_contains(strtolower($m['description'] ?? ''), $searchTerm) ||
                       str_contains(strtolower($m['provider'] ?? ''), $searchTerm) ||
                       str_contains(strtolower($m['notes'] ?? ''), $searchTerm);
            });
        }
        
        return array_values($maintenances);
    }
    
    /**
     * Obtener el último odómetro registrado de un vehículo
     * Busca en mantenimientos completados y rentas completadas
     * @param string $vehicleId ID del vehículo
     * @return array Información del último odómetro
     */
    public function getLastOdometerForVehicle(string $vehicleId): array
    {
        $lastOdometer = 0;
        $source = 'vehicle';
        $sourceDate = null;
        
        // Obtener kilometraje del vehículo (base)
        $vehicleManager = new VehicleManager();
        $vehicle = $vehicleManager->getById($vehicleId);
        
        if ($vehicle) {
            $lastOdometer = (int)($vehicle['mileage'] ?? 0);
            $source = 'vehicle';
            $sourceDate = $vehicle['updated_at'] ?? null;
        }
        
        // Buscar en mantenimientos completados
        $maintenances = $this->getByVehicle($vehicleId);
        foreach ($maintenances as $m) {
            if (($m['status'] === 'completed' || $m['status'] === 'in_progress') && !empty($m['odometer_end'])) {
                $odometerEnd = (int)$m['odometer_end'];
                if ($odometerEnd > $lastOdometer) {
                    $lastOdometer = $odometerEnd;
                    $source = 'maintenance';
                    $sourceDate = $m['completed_at'] ?? $m['started_at'] ?? null;
                }
            }
            // También revisar odometer_start si está en progreso
            if ($m['status'] === 'in_progress' && !empty($m['odometer_start'])) {
                $odometerStart = (int)$m['odometer_start'];
                if ($odometerStart > $lastOdometer) {
                    $lastOdometer = $odometerStart;
                    $source = 'maintenance';
                    $sourceDate = $m['started_at'] ?? null;
                }
            }
        }
        
        // Buscar en rentas completadas
        $rentalManager = new RentalManager();
        $rentals = $rentalManager->getByVehicle($vehicleId);
        foreach ($rentals as $r) {
            if ($r['status'] === 'completed' && !empty($r['return']['odometer'])) {
                $returnOdometer = (int)$r['return']['odometer'];
                if ($returnOdometer > $lastOdometer) {
                    $lastOdometer = $returnOdometer;
                    $source = 'rental';
                    $sourceDate = $r['return']['datetime'] ?? null;
                }
            }
            // También revisar odometer de salida para rentas en progreso
            if ($r['status'] === 'in_progress' && !empty($r['departure']['odometer'])) {
                $departureOdometer = (int)$r['departure']['odometer'];
                if ($departureOdometer > $lastOdometer) {
                    $lastOdometer = $departureOdometer;
                    $source = 'rental';
                    $sourceDate = $r['departure']['datetime'] ?? null;
                }
            }
        }
        
        return [
            'odometer' => $lastOdometer,
            'source' => $source,
            'source_date' => $sourceDate,
            'vehicle_id' => $vehicleId
        ];
    }
}
