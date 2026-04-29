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
            'maintenance' => [
                'label' => 'Mantenimiento',
                'color' => 'warning',
                'icon' => 'tools',
                'description' => 'Mantenimiento o reparación del vehículo'
            ]
        ];
    }
    
    /**
     * Obtener subtipos de mantenimiento
     * @return array Subtipos de mantenimiento
     */
    public static function getMaintenanceSubtypes(): array
    {
        return [
            'preventive' => [
                'label' => 'Preventivo',
                'color' => 'primary',
                'icon' => 'calendar-check',
                'description' => 'Mantenimiento programado'
            ],
            'corrective' => [
                'label' => 'Correctivo',
                'color' => 'danger',
                'icon' => 'wrench-adjustable',
                'description' => 'Reparación por falla'
            ],
            'inspection' => [
                'label' => 'Inspección',
                'color' => 'info',
                'icon' => 'clipboard-check',
                'description' => 'Revisión técnica'
            ]
        ];
    }
    
    /**
     * Obtener prioridades de mantenimiento
     * @return array Prioridades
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
     * Convertir fecha flexible a timestamp.
     * Prioriza formatos dd/MM/yyyy y variantes con hora.
     */
    public static function parseDateToTimestamp(?string $value): int
    {
        if ($value === null || trim($value) === '') {
            return 0;
        }

        $value = trim($value);

        $formats = [
            'd/m/Y H:i:s',
            'd/m/Y H:i',
            'd/m/Y',
            'd-m-Y H:i:s',
            'd-m-Y H:i',
            'd-m-Y'
        ];

        foreach ($formats as $format) {
            $dt = DateTime::createFromFormat($format, $value);
            if ($dt instanceof DateTime) {
                return $dt->getTimestamp();
            }
        }

        $timestamp = strtotime($value);
        return $timestamp !== false ? $timestamp : 0;
    }

    /**
     * Obtener timestamp de salida priorizando departure.datetime.
     */
    public static function getDepartureTimestamp(array $rental): int
    {
        $departure = $rental['departure']['datetime'] ?? ($rental['departure_datetime'] ?? ($rental['created_at'] ?? ''));
        return self::parseDateToTimestamp($departure);
    }

    /**
     * Formatear fecha flexible para mostrar en UI.
     */
    public static function formatDateForDisplay(?string $value, string $format = 'd/m/Y H:i'): string
    {
        $timestamp = self::parseDateToTimestamp($value);
        return $timestamp > 0 ? date($format, $timestamp) : '-';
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
            $aDate = self::getDepartureTimestamp($a);
            $bDate = self::getDepartureTimestamp($b);
            return $bDate <=> $aDate;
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
     * Obtener rentas por tipo de salida
     * @param string $tripType Tipo de salida (rental, errand, maintenance, other)
     * @param string|null $status Filtrar por estado
     * @return array Lista de rentas del tipo especificado
     */
    public function getByTripType(string $tripType, ?string $status = null): array
    {
        $rentals = $this->getAll();
        
        $filtered = array_filter($rentals, function($r) use ($tripType, $status) {
            if (($r['trip_type'] ?? '') !== $tripType) {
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
        if ($tripType === 'other') {
            $tripType = 'errand';
        }
        
        // Validar campos según tipo de salida
        if ($tripType === 'rental') {
            if (empty($data['client']['name'] ?? $data['client_name'] ?? '')) {
                return ['success' => false, 'message' => 'El nombre del cliente es requerido para rentas'];
            }
        } elseif ($tripType === 'maintenance') {
            if (empty($data['maintenance']['description'] ?? $data['maintenance_description'] ?? '')) {
                return ['success' => false, 'message' => 'La descripción del mantenimiento es requerida'];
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

        // Regla opcional: bloquear nuevas rentas si el vehículo tiene mantenimiento por km vencido.
        if ($tripType === 'rental') {
            $tripConfigManager = new TripConfigManager();
            if ($tripConfigManager->blockRentalsOnOverdueMaintenanceKm()) {
                $vehicleMileage = (int)($vehicle['mileage'] ?? 0);
                $overdueInfo = $this->getOverdueMileageMaintenanceInfo($data['vehicle_id'], $vehicleMileage);

                if ($overdueInfo !== null) {
                    $maxKm = number_format((int)$overdueInfo['due_max_odometer']);
                    $currentKm = number_format($vehicleMileage);

                    return [
                        'success' => false,
                        'message' => "No se puede registrar la renta: el vehículo tiene mantenimiento por kilometraje vencido (actual {$currentKm} km, límite {$maxKm} km)."
                    ];
                }
            }
        }
        
        // Verificar que no tenga renta activa
        $activeRental = $this->getActiveRental($data['vehicle_id']);
        if ($activeRental) {
            return ['success' => false, 'message' => 'El vehículo ya tiene una salida activa'];
        }
        
        // Generar ID único
        $id = 'rental_' . substr(uniqid(), -6);
        
        // Determinar assigned_to según tipo
        $assignedTo = '';
        if ($tripType === 'rental') {
            $assignedTo = trim($data['client']['name'] ?? $data['client_name'] ?? '');
        } elseif ($tripType === 'maintenance') {
            $assignedTo = trim($data['maintenance']['provider'] ?? $data['maintenance_provider'] ?? 'Taller');
        } else {
            $assignedTo = trim($data['internal']['responsible'] ?? $data['assigned_to'] ?? '');
        }
        
        // Crear registro de renta/salida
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
        } elseif ($tripType === 'maintenance') {
            // Datos específicos de mantenimiento
            $rental['maintenance'] = [
                'subtype' => $data['maintenance']['subtype'] ?? $data['maintenance_subtype'] ?? 'corrective',
                'priority' => $data['maintenance']['priority'] ?? $data['maintenance_priority'] ?? 'medium',
                'description' => trim($data['maintenance']['description'] ?? $data['maintenance_description'] ?? ''),
                'provider' => trim($data['maintenance']['provider'] ?? $data['maintenance_provider'] ?? ''),
                'contact' => trim($data['maintenance']['contact'] ?? $data['maintenance_contact'] ?? ''),
                'estimated_cost' => (float) ($data['maintenance']['estimated_cost'] ?? $data['maintenance_estimated_cost'] ?? 0),
                'next_service_interval_km_min' => isset($data['maintenance']['next_service_interval_km_min'])
                    ? (int)$data['maintenance']['next_service_interval_km_min']
                    : (isset($data['maintenance_next_service_interval_min_km']) && $data['maintenance_next_service_interval_min_km'] !== ''
                        ? (int)$data['maintenance_next_service_interval_min_km']
                        : null),
                'next_service_interval_km_max' => isset($data['maintenance']['next_service_interval_km_max'])
                    ? (int)$data['maintenance']['next_service_interval_km_max']
                    : (isset($data['maintenance_next_service_interval_max_km']) && $data['maintenance_next_service_interval_max_km'] !== ''
                        ? (int)$data['maintenance_next_service_interval_max_km']
                        : null),
                'next_service_due_odometer_min' => null,
                'next_service_due_odometer_max' => null,
                'actual_cost' => null,
                'completion_notes' => '',
                'attachments' => []
            ];
            $rental['internal'] = [
                'responsible' => trim($data['maintenance']['provider'] ?? $data['maintenance_provider'] ?? 'Taller'),
                'destination' => 'Taller/Servicio',
                'purpose' => 'Mantenimiento',
                'description' => trim($data['maintenance']['description'] ?? $data['maintenance_description'] ?? '')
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
            // Cambiar estado del vehículo según tipo de salida
            $vehicleStatus = ($tripType === 'maintenance') ? 'maintenance' : 'rented';
            $vehicleManager->changeStatus($data['vehicle_id'], $vehicleStatus);
            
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
                    'responsible' => $rental['internal']['responsible'] ?? ($rental['client']['name'] ?? ''),
                    'maintenance_subtype' => $rental['maintenance']['subtype'] ?? null,
                    'maintenance_priority' => $rental['maintenance']['priority'] ?? null
                ],
                $rental['id']
            );
            
            return [
                'success' => true,
                'message' => ($tripType === 'maintenance') ? 'Mantenimiento registrado exitosamente' : 'Salida registrada exitosamente',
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
    public function update(string $id, array $data, bool $bypassStatusCheck = false): array
    {
        $rental = $this->getById($id);
        
        if (!$rental) {
            return ['success' => false, 'message' => 'Renta no encontrada'];
        }
        
        // Solo permitir edición si está en progreso (salvo que sea admin/owner)
        if (!$bypassStatusCheck && $rental['status'] !== 'in_progress') {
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
        } elseif ($tripType === 'maintenance') {
            // Actualizar datos de mantenimiento
            if (isset($data['maintenance']) || isset($data['maintenance_description'])) {
                $updates['maintenance'] = $rental['maintenance'] ?? [];
                if (isset($data['maintenance']['subtype']) || isset($data['maintenance_subtype'])) {
                    $updates['maintenance']['subtype'] = $data['maintenance']['subtype'] ?? $data['maintenance_subtype'];
                }
                if (isset($data['maintenance']['priority']) || isset($data['maintenance_priority'])) {
                    $updates['maintenance']['priority'] = $data['maintenance']['priority'] ?? $data['maintenance_priority'];
                }
                if (isset($data['maintenance']['description']) || isset($data['maintenance_description'])) {
                    $updates['maintenance']['description'] = trim($data['maintenance']['description'] ?? $data['maintenance_description'] ?? $rental['maintenance']['description'] ?? '');
                }
                if (isset($data['maintenance']['provider']) || isset($data['maintenance_provider'])) {
                    $updates['maintenance']['provider'] = trim($data['maintenance']['provider'] ?? $data['maintenance_provider'] ?? $rental['maintenance']['provider'] ?? '');
                    $updates['assigned_to'] = $updates['maintenance']['provider'];
                }
                if (isset($data['maintenance']['contact']) || isset($data['maintenance_contact'])) {
                    $updates['maintenance']['contact'] = trim($data['maintenance']['contact'] ?? $data['maintenance_contact'] ?? $rental['maintenance']['contact'] ?? '');
                }
                if (isset($data['maintenance']['estimated_cost']) || isset($data['maintenance_estimated_cost'])) {
                    $updates['maintenance']['estimated_cost'] = (float) ($data['maintenance']['estimated_cost'] ?? $data['maintenance_estimated_cost'] ?? 0);
                }
                if (isset($data['maintenance']['next_service_interval_km_min']) || isset($data['maintenance_next_service_interval_min_km'])) {
                    $value = $data['maintenance']['next_service_interval_km_min'] ?? $data['maintenance_next_service_interval_min_km'];
                    $updates['maintenance']['next_service_interval_km_min'] = ($value === '' || $value === null) ? null : (int)$value;
                }
                if (isset($data['maintenance']['next_service_interval_km_max']) || isset($data['maintenance_next_service_interval_max_km'])) {
                    $value = $data['maintenance']['next_service_interval_km_max'] ?? $data['maintenance_next_service_interval_max_km'];
                    $updates['maintenance']['next_service_interval_km_max'] = ($value === '' || $value === null) ? null : (int)$value;
                }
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
        if (isset($data['departure_datetime']) || isset($data['departure_odometer']) || isset($data['fuel_start']) || isset($data['vehicle_condition_start'])) {
            $updates['departure'] = $rental['departure'] ?? [];
            
            if (isset($data['departure_datetime'])) {
                $updates['departure']['datetime'] = $data['departure_datetime'];
                $updates['departure_datetime'] = $data['departure_datetime']; // Legacy
            }
            // Odómetro de salida solo editable por admin/owner (bypass)
            if ($bypassStatusCheck && isset($data['departure_odometer']) && $data['departure_odometer'] !== '') {
                $updates['departure']['odometer'] = (int) $data['departure_odometer'];
                $updates['departure_odometer'] = (int) $data['departure_odometer']; // Legacy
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

        // Para registros cerrados (bypass): también permite actualizar datos de retorno y km del próximo servicio
        if ($bypassStatusCheck && $rental['status'] === 'returned') {
            // Actualizar datos de retorno
            if (isset($data['return_odometer']) && $data['return_odometer'] !== '') {
                $updates['return'] = $rental['return'] ?? [];
                $updates['return']['odometer'] = (int) $data['return_odometer'];
                $updates['return_odometer'] = (int) $data['return_odometer']; // Legacy
            }
            if (isset($data['return_datetime']) && $data['return_datetime'] !== '') {
                $updates['return'] = $updates['return'] ?? ($rental['return'] ?? []);
                $updates['return']['datetime'] = $data['return_datetime'];
                $updates['return_datetime'] = $data['return_datetime']; // Legacy
            }
            if (isset($data['fuel_end'])) {
                $updates['return'] = $updates['return'] ?? ($rental['return'] ?? []);
                $updates['return']['fuel_level'] = $data['fuel_end'];
            }
            if (isset($data['vehicle_condition_end'])) {
                $updates['return'] = $updates['return'] ?? ($rental['return'] ?? []);
                $updates['return']['vehicle_condition'] = $data['vehicle_condition_end'];
            }
            if (isset($data['return_notes'])) {
                $updates['return'] = $updates['return'] ?? ($rental['return'] ?? []);
                $updates['return']['notes'] = trim($data['return_notes']);
            }
            // Recalcular km del próximo servicio en mantenimientos retornados.
            // Debe ocurrir tanto si se cambia el odómetro de retorno como si solo se edita el intervalo.
            if (($rental['trip_type'] ?? '') === 'maintenance') {
                $mnt = $updates['maintenance'] ?? $rental['maintenance'] ?? [];
                $intervalMinRaw = $mnt['next_service_interval_km_min'] ?? null;
                $intervalMaxRaw = $mnt['next_service_interval_km_max'] ?? null;
                $intervalMin = ($intervalMinRaw === '' || $intervalMinRaw === null) ? null : (int)$intervalMinRaw;
                $intervalMax = ($intervalMaxRaw === '' || $intervalMaxRaw === null) ? null : (int)$intervalMaxRaw;

                $retOdoRaw = $updates['return']['odometer']
                    ?? ($rental['return']['odometer'] ?? $rental['return_odometer'] ?? null);

                if ($retOdoRaw !== null && $retOdoRaw !== '' && ($intervalMin !== null || $intervalMax !== null)) {
                    $retOdo = (int)$retOdoRaw;
                    $updates['maintenance'] = $mnt;
                    $updates['maintenance']['next_service_due_odometer_min'] = $intervalMin !== null ? ($retOdo + $intervalMin) : null;
                    $updates['maintenance']['next_service_due_odometer_max'] = $intervalMax !== null ? ($retOdo + $intervalMax) : null;
                } elseif ($intervalMin === null && $intervalMax === null) {
                    // Si se borran intervalos, limpiar también due odometer para evitar alertas obsoletas.
                    $updates['maintenance'] = $mnt;
                    $updates['maintenance']['next_service_due_odometer_min'] = null;
                    $updates['maintenance']['next_service_due_odometer_max'] = null;
                }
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
        } elseif ($tripType === 'maintenance') {
            // Actualizar datos de mantenimiento al completar
            $updates['maintenance'] = $rental['maintenance'] ?? [];
            $updates['maintenance']['actual_cost'] = (float) ($data['maintenance_actual_cost'] ?? $data['actual_cost'] ?? 0);
            $updates['maintenance']['completion_notes'] = trim($data['maintenance_completion_notes'] ?? $data['completion_notes'] ?? '');
            $updates['maintenance']['completed_at'] = date('c');

            $nextIntervalMin = $data['maintenance_next_service_interval_min_km']
                ?? $updates['maintenance']['next_service_interval_km_min']
                ?? null;
            $nextIntervalMax = $data['maintenance_next_service_interval_max_km']
                ?? $updates['maintenance']['next_service_interval_km_max']
                ?? null;

            $nextIntervalMin = ($nextIntervalMin === '' || $nextIntervalMin === null) ? null : (int)$nextIntervalMin;
            $nextIntervalMax = ($nextIntervalMax === '' || $nextIntervalMax === null) ? null : (int)$nextIntervalMax;

            if ($nextIntervalMin !== null && $nextIntervalMax !== null && $nextIntervalMax < $nextIntervalMin) {
                [$nextIntervalMin, $nextIntervalMax] = [$nextIntervalMax, $nextIntervalMin];
            }

            $updates['maintenance']['next_service_interval_km_min'] = $nextIntervalMin;
            $updates['maintenance']['next_service_interval_km_max'] = $nextIntervalMax;

            $updates['maintenance']['next_service_due_odometer_min'] = $nextIntervalMin !== null
                ? $returnOdometer + $nextIntervalMin
                : null;
            $updates['maintenance']['next_service_due_odometer_max'] = $nextIntervalMax !== null
                ? $returnOdometer + $nextIntervalMax
                : null;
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

    /**
     * Agregar adjunto a un mantenimiento unificado (trip_type = maintenance).
     * Permite adjuntar incluso si ya está retornado/cerrado.
     */
    public function addMaintenanceAttachment(string $id, array $attachmentData): array
    {
        $rental = $this->getById($id);

        if (!$rental) {
            return ['success' => false, 'message' => 'Mantenimiento no encontrado'];
        }

        if (($rental['trip_type'] ?? '') !== 'maintenance') {
            return ['success' => false, 'message' => 'La salida indicada no es de tipo mantenimiento'];
        }

        $maintenance = $rental['maintenance'] ?? [];
        $attachments = $maintenance['attachments'] ?? [];
        if (!is_array($attachments)) {
            $attachments = [];
        }

        $attachments[] = $attachmentData;
        $maintenance['attachments'] = $attachments;

        $updates = [
            'maintenance' => $maintenance,
            'updated_at' => date('c')
        ];

        if ($this->jsonHandler->update($this->dataFile, $id, $updates)) {
            $vehicleManager = new VehicleManager();
            $vehicle = $vehicleManager->getById($rental['vehicle_id']);

            $userId = $_SESSION['user_id'] ?? 'system';
            $this->auditManager->log(
                AuditManager::OPERATION_MAINTENANCE_UPDATE,
                $userId,
                [
                    'trip_type' => 'maintenance',
                    'vehicle_id' => $rental['vehicle_id'] ?? '',
                    'plate' => $vehicle['plate'] ?? null,
                    'vehicle_brand' => $vehicle['brand'] ?? null,
                    'vehicle_model' => $vehicle['model'] ?? null,
                    'changes' => ['maintenance.attachments']
                ],
                $id
            );

            return ['success' => true, 'message' => 'Adjunto agregado exitosamente'];
        }

        return ['success' => false, 'message' => 'Error al agregar adjunto'];
    }

    /**
     * Eliminar adjunto de un mantenimiento unificado (trip_type = maintenance).
     */
    public function removeMaintenanceAttachment(string $id, string $attachmentPath): array
    {
        $rental = $this->getById($id);

        if (!$rental) {
            return ['success' => false, 'message' => 'Mantenimiento no encontrado'];
        }

        if (($rental['trip_type'] ?? '') !== 'maintenance') {
            return ['success' => false, 'message' => 'La salida indicada no es de tipo mantenimiento'];
        }

        $maintenance = $rental['maintenance'] ?? [];
        $attachments = $maintenance['attachments'] ?? [];
        if (!is_array($attachments)) {
            $attachments = [];
        }

        $found = false;
        $filtered = [];
        foreach ($attachments as $att) {
            $path = is_array($att) ? ($att['path'] ?? '') : (string)$att;
            if ($path === $attachmentPath) {
                $found = true;
                continue;
            }
            $filtered[] = $att;
        }

        if (!$found) {
            return ['success' => false, 'message' => 'Adjunto no encontrado'];
        }

        $maintenance['attachments'] = array_values($filtered);

        $updates = [
            'maintenance' => $maintenance,
            'updated_at' => date('c')
        ];

        if ($this->jsonHandler->update($this->dataFile, $id, $updates)) {
            $vehicleManager = new VehicleManager();
            $vehicle = $vehicleManager->getById($rental['vehicle_id']);

            $userId = $_SESSION['user_id'] ?? 'system';
            $this->auditManager->log(
                AuditManager::OPERATION_MAINTENANCE_UPDATE,
                $userId,
                [
                    'trip_type' => 'maintenance',
                    'vehicle_id' => $rental['vehicle_id'] ?? '',
                    'plate' => $vehicle['plate'] ?? null,
                    'vehicle_brand' => $vehicle['brand'] ?? null,
                    'vehicle_model' => $vehicle['model'] ?? null,
                    'changes' => ['maintenance.attachments.remove']
                ],
                $id
            );

            return ['success' => true, 'message' => 'Adjunto eliminado exitosamente'];
        }

        return ['success' => false, 'message' => 'Error al eliminar adjunto'];
    }

    /**
     * Retorna información del último mantenimiento por km vencido para un vehículo o null si no aplica.
     */
    private function getOverdueMileageMaintenanceInfo(string $vehicleId, int $currentMileage): ?array
    {
        $vehicleOperations = $this->getByVehicle($vehicleId);
        $maintenanceOps = array_filter($vehicleOperations, function($op) {
            return ($op['trip_type'] ?? '') === 'maintenance' && ($op['status'] ?? '') === 'returned';
        });

        if (empty($maintenanceOps)) {
            return null;
        }

        usort($maintenanceOps, function($a, $b) {
            $aDate = strtotime($a['return']['datetime'] ?? $a['return_datetime'] ?? $a['updated_at'] ?? '1970-01-01');
            $bDate = strtotime($b['return']['datetime'] ?? $b['return_datetime'] ?? $b['updated_at'] ?? '1970-01-01');
            return $bDate <=> $aDate;
        });

        foreach ($maintenanceOps as $op) {
            $dueMax = $op['maintenance']['next_service_due_odometer_max'] ?? null;
            if ($dueMax === null || $dueMax === '') {
                continue;
            }

            $dueMax = (int)$dueMax;
            if ($currentMileage >= $dueMax) {
                return [
                    'maintenance_id' => $op['id'] ?? null,
                    'due_max_odometer' => $dueMax
                ];
            }
        }

        return null;
    }
}
