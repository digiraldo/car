<?php
/**
 * VehicleManager.php - Gestión de Vehículos por Áreas
 * 
 * Maneja las operaciones CRUD para los vehículos del sistema.
 * Cada vehículo está asociado a un área organizacional.
 * 
 * Estructura del vehículo:
 * - id: Identificador único
 * - plate: Placa del vehículo (única)
 * - brand: Marca
 * - model: Modelo
 * - year: Año
 * - color: Color del vehículo
 * - type: Tipo (sedan, suv, pickup, van, motorcycle)
 * - vin: Número de identificación del vehículo
 * - status: Estado (available, rented, maintenance)
 * - mileage: Kilometraje actual
 * - rate_per_km: Tarifa por kilómetro
 * - fuel_type: Tipo de combustible
 * - transmission: Tipo de transmisión
 * - area_id: ID del área a la que pertenece
 * - photos: Array de rutas a las fotos
 * - notes: Notas adicionales
 * - created_at: Fecha de creación
 * - updated_at: Fecha de última actualización
 */

class VehicleManager
{
    private JsonHandler $jsonHandler;
    private string $dataFile = 'vehicles';
    
    /**
     * Constructor
     */
    public function __construct()
    {
        $this->jsonHandler = new JsonHandler();
        // Asegurar que el archivo existe
        $this->jsonHandler->createIfNotExists($this->dataFile);
    }
    
    /**
     * Obtener todos los vehículos
     * @param bool $onlyActive Solo vehículos activos (no eliminados)
     * @return array Lista de vehículos
     */
    public function getAll(bool $onlyActive = true): array
    {
        $vehicles = $this->jsonHandler->read($this->dataFile) ?: [];
        
        if ($onlyActive) {
            $vehicles = array_filter($vehicles, fn($v) => !($v['deleted'] ?? false));
        }
        
        return array_values($vehicles);
    }
    
    /**
     * Obtener vehículo por ID
     * @param string $id ID del vehículo
     * @return array|null Datos del vehículo o null
     */
    public function getById(string $id): ?array
    {
        $vehicle = $this->jsonHandler->findById($this->dataFile, $id);
        
        if ($vehicle && !($vehicle['deleted'] ?? false)) {
            return $vehicle;
        }
        
        return null;
    }
    
    /**
     * Obtener vehículo por placa
     * @param string $plate Placa del vehículo
     * @return array|null Datos del vehículo o null
     */
    public function getByPlate(string $plate): ?array
    {
        $vehicles = $this->getAll();
        
        foreach ($vehicles as $vehicle) {
            if (strtoupper(trim($vehicle['plate'] ?? '')) === strtoupper(trim($plate))) {
                return $vehicle;
            }
        }
        
        return null;
    }
    
    /**
     * Obtener vehículos por área
     * @param string $areaId ID del área
     * @return array Lista de vehículos del área
     */
    public function getByArea(string $areaId): array
    {
        $vehicles = $this->getAll();
        
        return array_values(array_filter($vehicles, function($v) use ($areaId) {
            return ($v['area_id'] ?? '') === $areaId;
        }));
    }
    
    /**
     * Obtener vehículos por IDs
     * @param array $ids Array de IDs de vehículos
     * @return array Lista de vehículos
     */
    public function getByIds(array $ids): array
    {
        $vehicles = $this->getAll();
        
        return array_values(array_filter($vehicles, function($v) use ($ids) {
            return in_array($v['id'] ?? '', $ids);
        }));
    }
    
    /**
     * Obtener vehículos por estado
     * @param string $status Estado del vehículo
     * @return array Lista de vehículos
     */
    public function getByStatus(string $status): array
    {
        $vehicles = $this->getAll();
        
        return array_values(array_filter($vehicles, function($v) use ($status) {
            return ($v['status'] ?? '') === $status;
        }));
    }
    
    /**
     * Obtener vehículos disponibles
     * @param string|null $areaId Filtrar por área (opcional)
     * @return array Lista de vehículos disponibles
     */
    public function getAvailable(?string $areaId = null): array
    {
        $vehicles = $this->getByStatus('available');
        
        if ($areaId) {
            $vehicles = array_filter($vehicles, fn($v) => ($v['area_id'] ?? '') === $areaId);
        }
        
        return array_values($vehicles);
    }
    
    /**
     * Crear nuevo vehículo
     * @param array $data Datos del vehículo
     * @return array Resultado de la operación
     */
    public function create(array $data): array
    {
        // Validar datos requeridos
        if (empty(trim($data['plate'] ?? ''))) {
            return ['success' => false, 'message' => 'La placa es requerida'];
        }
        
        if (empty(trim($data['brand'] ?? ''))) {
            return ['success' => false, 'message' => 'La marca es requerida'];
        }
        
        if (empty(trim($data['model'] ?? ''))) {
            return ['success' => false, 'message' => 'El modelo es requerido'];
        }
        
        // Verificar placa única
        $existingVehicle = $this->getByPlate($data['plate']);
        if ($existingVehicle) {
            return ['success' => false, 'message' => 'Ya existe un vehículo con esa placa'];
        }
        
        $vehicleId = generateId('vehicle');
        
        $newVehicle = [
            'id' => $vehicleId,
            'plate' => strtoupper(trim($data['plate'])),
            'brand' => trim($data['brand']),
            'model' => trim($data['model']),
            'year' => (int)($data['year'] ?? date('Y')),
            'color' => trim($data['color'] ?? ''),
            'type' => $data['type'] ?? 'sedan',
            'vin' => trim($data['vin'] ?? ''),
            'status' => 'available',
            'mileage' => (int)($data['mileage'] ?? 0),
            'rate_per_km' => (float)($data['rate_per_km'] ?? 0),
            'fuel_type' => $data['fuel_type'] ?? 'gasoline',
            'transmission' => $data['transmission'] ?? 'manual',
            'area_id' => $data['area_id'] ?? null,
            'photos' => $data['photos'] ?? [],
            'notes' => trim($data['notes'] ?? ''),
            'created_at' => date('c'),
            'updated_at' => date('c'),
            'deleted' => false
        ];
        
        if ($this->jsonHandler->append($this->dataFile, $newVehicle)) {
            // Si hay area_id, asignar el vehículo al área
            if (!empty($data['area_id'])) {
                $areaManager = new AreaManager();
                $areaManager->assignVehicle($data['area_id'], $vehicleId);
            }
            
            return [
                'success' => true, 
                'message' => 'Vehículo creado exitosamente', 
                'vehicle' => $newVehicle
            ];
        }
        
        return ['success' => false, 'message' => 'Error al crear el vehículo'];
    }
    
    /**
     * Actualizar vehículo existente
     * @param string $id ID del vehículo
     * @param array $data Datos a actualizar
     * @return array Resultado de la operación
     */
    public function update(string $id, array $data): array
    {
        $vehicle = $this->getById($id);
        
        if (!$vehicle) {
            return ['success' => false, 'message' => 'Vehículo no encontrado'];
        }
        
        // Si se cambia la placa, verificar unicidad
        if (isset($data['plate']) && strtoupper(trim($data['plate'])) !== strtoupper(trim($vehicle['plate']))) {
            $existingVehicle = $this->getByPlate($data['plate']);
            if ($existingVehicle && $existingVehicle['id'] !== $id) {
                return ['success' => false, 'message' => 'Ya existe un vehículo con esa placa'];
            }
        }
        
        // Preparar actualizaciones
        $updates = [];
        
        if (isset($data['plate'])) {
            $updates['plate'] = strtoupper(trim($data['plate']));
        }
        if (isset($data['brand'])) {
            $updates['brand'] = trim($data['brand']);
        }
        if (isset($data['model'])) {
            $updates['model'] = trim($data['model']);
        }
        if (isset($data['year'])) {
            $updates['year'] = (int)$data['year'];
        }
        if (isset($data['color'])) {
            $updates['color'] = trim($data['color']);
        }
        if (isset($data['type'])) {
            $updates['type'] = $data['type'];
        }
        if (isset($data['vin'])) {
            $updates['vin'] = trim($data['vin']);
        }
        if (isset($data['status'])) {
            $updates['status'] = $data['status'];
        }
        if (isset($data['mileage'])) {
            $updates['mileage'] = (int)$data['mileage'];
        }
        if (isset($data['rate_per_km'])) {
            $updates['rate_per_km'] = (float)$data['rate_per_km'];
        }
        if (isset($data['fuel_type'])) {
            $updates['fuel_type'] = $data['fuel_type'];
        }
        if (isset($data['transmission'])) {
            $updates['transmission'] = $data['transmission'];
        }
        if (array_key_exists('area_id', $data)) {
            $oldAreaId = $vehicle['area_id'] ?? null;
            $newAreaId = $data['area_id'] ?: null;
            
            // Si cambia el área, actualizar asignaciones
            if ($oldAreaId !== $newAreaId) {
                $areaManager = new AreaManager();
                
                // Desasignar del área anterior
                $areaManager->unassignVehicle($id);
                
                // Asignar al nueva área
                if ($newAreaId) {
                    $areaManager->assignVehicle($newAreaId, $id);
                }
            }
            
            $updates['area_id'] = $newAreaId;
        }
        if (isset($data['photos'])) {
            $updates['photos'] = $data['photos'];
        }
        if (isset($data['notes'])) {
            $updates['notes'] = trim($data['notes']);
        }
        
        $updates['updated_at'] = date('c');
        
        if ($this->jsonHandler->update($this->dataFile, $id, $updates)) {
            return ['success' => true, 'message' => 'Vehículo actualizado exitosamente'];
        }
        
        return ['success' => false, 'message' => 'Error al actualizar el vehículo'];
    }
    
    /**
     * Eliminar vehículo (soft delete)
     * @param string $id ID del vehículo
     * @return array Resultado de la operación
     */
    public function delete(string $id): array
    {
        $vehicle = $this->getById($id);
        
        if (!$vehicle) {
            return ['success' => false, 'message' => 'Vehículo no encontrado'];
        }
        
        // Verificar si el vehículo está en uso
        if (($vehicle['status'] ?? 'available') === 'rented') {
            return [
                'success' => false, 
                'message' => 'No se puede eliminar un vehículo que está en uso'
            ];
        }
        
        // Desasignar del área
        if (!empty($vehicle['area_id'])) {
            $areaManager = new AreaManager();
            $areaManager->unassignVehicle($id);
        }
        
        // Soft delete
        if ($this->jsonHandler->update($this->dataFile, $id, [
            'deleted' => true,
            'deleted_at' => date('c'),
            'area_id' => null
        ])) {
            return ['success' => true, 'message' => 'Vehículo eliminado exitosamente'];
        }
        
        return ['success' => false, 'message' => 'Error al eliminar el vehículo'];
    }
    
    /**
     * Eliminar vehículo permanentemente (hard delete)
     * @param string $id ID del vehículo
     * @return array Resultado de la operación
     */
    public function hardDelete(string $id): array
    {
        $vehicle = $this->jsonHandler->findById($this->dataFile, $id);
        
        if (!$vehicle) {
            return ['success' => false, 'message' => 'Vehículo no encontrado'];
        }
        
        // Eliminar fotos asociadas
        foreach ($vehicle['photos'] ?? [] as $photo) {
            $photoPath = ROOT_PATH . '/' . $photo;
            if (file_exists($photoPath)) {
                unlink($photoPath);
            }
        }
        
        if ($this->jsonHandler->delete($this->dataFile, $id)) {
            return ['success' => true, 'message' => 'Vehículo eliminado permanentemente'];
        }
        
        return ['success' => false, 'message' => 'Error al eliminar el vehículo'];
    }
    
    /**
     * Cambiar estado del vehículo
     * @param string $id ID del vehículo
     * @param string $status Nuevo estado
     * @return array Resultado de la operación
     */
    public function changeStatus(string $id, string $status): array
    {
        $validStatuses = ['available', 'rented', 'maintenance', 'unavailable'];
        
        if (!in_array($status, $validStatuses)) {
            return ['success' => false, 'message' => 'Estado no válido'];
        }
        
        // Para cambiar a unavailable usar markUnavailable() en su lugar
        if ($status === 'unavailable') {
            return ['success' => false, 'message' => 'Use la función de dar de baja para cambiar a no disponible'];
        }
        
        $vehicle = $this->getById($id);
        if ($vehicle && $vehicle['status'] === 'unavailable') {
            return ['success' => false, 'message' => 'Este vehículo está dado de baja. Use la función de restaurar primero.'];
        }
        
        return $this->update($id, ['status' => $status]);
    }
    
    /**
     * Actualizar kilometraje
     * @param string $id ID del vehículo
     * @param int $mileage Nuevo kilometraje
     * @return array Resultado de la operación
     */
    public function updateMileage(string $id, int $mileage): array
    {
        $vehicle = $this->getById($id);
        
        if (!$vehicle) {
            return ['success' => false, 'message' => 'Vehículo no encontrado'];
        }
        
        if ($mileage < ($vehicle['mileage'] ?? 0)) {
            return ['success' => false, 'message' => 'El kilometraje no puede ser menor al actual'];
        }
        
        return $this->update($id, ['mileage' => $mileage]);
    }
    
    /**
     * Agregar foto al vehículo
     * @param string $id ID del vehículo
     * @param string $photoPath Ruta de la foto
     * @return array Resultado de la operación
     */
    public function addPhoto(string $id, string $photoPath): array
    {
        $vehicle = $this->getById($id);
        
        if (!$vehicle) {
            return ['success' => false, 'message' => 'Vehículo no encontrado'];
        }
        
        $photos = $vehicle['photos'] ?? [];
        
        if (count($photos) >= 5) {
            return ['success' => false, 'message' => 'El vehículo ya tiene el máximo de fotos (5)'];
        }
        
        $photos[] = $photoPath;
        
        return $this->update($id, ['photos' => $photos]);
    }
    
    /**
     * Eliminar foto del vehículo
     * @param string $id ID del vehículo
     * @param string $photoPath Ruta de la foto a eliminar
     * @return array Resultado de la operación
     */
    public function removePhoto(string $id, string $photoPath): array
    {
        $vehicle = $this->getById($id);
        
        if (!$vehicle) {
            return ['success' => false, 'message' => 'Vehículo no encontrado'];
        }
        
        $photos = $vehicle['photos'] ?? [];
        $key = array_search($photoPath, $photos);
        
        if ($key === false) {
            return ['success' => false, 'message' => 'Foto no encontrada'];
        }
        
        // Eliminar archivo físico
        $fullPath = ROOT_PATH . '/' . $photoPath;
        if (file_exists($fullPath)) {
            unlink($fullPath);
        }
        
        unset($photos[$key]);
        $photos = array_values($photos);
        
        return $this->update($id, ['photos' => $photos]);
    }
    
    /**
     * Obtener estadísticas de vehículos
     * @param array|null $vehicleIds IDs de vehículos a considerar (null para todos)
     * @return array Estadísticas
     */
    public function getStats(?array $vehicleIds = null): array
    {
        if ($vehicleIds !== null) {
            $vehicles = $this->getByIds($vehicleIds);
        } else {
            $vehicles = $this->getAll();
        }
        
        $stats = [
            'total' => count($vehicles),
            'available' => 0,
            'rented' => 0,
            'maintenance' => 0,
            'unavailable' => 0,
            'by_type' => [],
            'by_fuel' => [],
            'total_mileage' => 0
        ];
        
        foreach ($vehicles as $vehicle) {
            $status = $vehicle['status'] ?? 'available';
            $stats[$status] = ($stats[$status] ?? 0) + 1;
            
            // Por tipo
            $type = $vehicle['type'] ?? 'other';
            $stats['by_type'][$type] = ($stats['by_type'][$type] ?? 0) + 1;
            
            // Por combustible
            $fuel = $vehicle['fuel_type'] ?? 'gasoline';
            $stats['by_fuel'][$fuel] = ($stats['by_fuel'][$fuel] ?? 0) + 1;
            
            // Kilometraje total
            $stats['total_mileage'] += $vehicle['mileage'] ?? 0;
        }
        
        return $stats;
    }
    
    /**
     * Buscar vehículos
     * @param string $query Término de búsqueda
     * @param array|null $vehicleIds IDs para filtrar (opcional)
     * @return array Vehículos encontrados
     */
    public function search(string $query, ?array $vehicleIds = null): array
    {
        $query = strtolower(trim($query));
        
        if ($vehicleIds !== null) {
            $vehicles = $this->getByIds($vehicleIds);
        } else {
            $vehicles = $this->getAll();
        }
        
        return array_values(array_filter($vehicles, function($v) use ($query) {
            return strpos(strtolower($v['plate'] ?? ''), $query) !== false ||
                   strpos(strtolower($v['brand'] ?? ''), $query) !== false ||
                   strpos(strtolower($v['model'] ?? ''), $query) !== false ||
                   strpos(strtolower($v['color'] ?? ''), $query) !== false ||
                   strpos(strtolower($v['vin'] ?? ''), $query) !== false;
        }));
    }
    
    /**
     * Obtener tipos de vehículos disponibles
     * @return array Lista de tipos
     */
    public static function getVehicleTypes(): array
    {
        return [
            'sedan' => 'Sedán',
            'suv' => 'SUV',
            'pickup' => 'Pick-up',
            'van' => 'Van / Furgoneta',
            'hatchback' => 'Hatchback',
            'coupe' => 'Coupé',
            'wagon' => 'Station Wagon',
            'motorcycle' => 'Motocicleta',
            'truck' => 'Camión',
            'bus' => 'Bus / Minibús',
            'other' => 'Otro'
        ];
    }
    
    /**
     * Obtener tipos de combustible disponibles
     * @return array Lista de tipos de combustible
     */
    public static function getFuelTypes(): array
    {
        return [
            'gasoline' => 'Gasolina',
            'diesel' => 'Diésel',
            'electric' => 'Eléctrico',
            'hybrid' => 'Híbrido',
            'gas' => 'Gas (GLP/GNV)',
            'other' => 'Otro'
        ];
    }
    
    /**
     * Obtener tipos de transmisión disponibles
     * @return array Lista de tipos de transmisión
     */
    public static function getTransmissionTypes(): array
    {
        return [
            'manual' => 'Manual',
            'automatic' => 'Automática',
            'cvt' => 'CVT',
            'dct' => 'Doble embrague (DCT)'
        ];
    }
    
    /**
     * Obtener estados de vehículo disponibles
     * @return array Lista de estados
     */
    public static function getVehicleStatuses(): array
    {
        return [
            'available' => ['label' => 'Disponible', 'color' => 'success', 'icon' => 'check-circle'],
            'rented' => ['label' => 'En Uso', 'color' => 'warning', 'icon' => 'key'],
            'maintenance' => ['label' => 'Mantenimiento', 'color' => 'danger', 'icon' => 'tools'],
            'unavailable' => ['label' => 'No Disponible', 'color' => 'secondary', 'icon' => 'x-circle']
        ];
    }
    
    /**
     * Obtener motivos de baja disponibles
     * @return array Lista de motivos
     */
    public static function getUnavailableReasons(): array
    {
        return [
            'sold' => 'Vendido',
            'accident' => 'Siniestro/Accidente',
            'obsolete' => 'Obsoleto/Fin de vida útil',
            'donated' => 'Donado',
            'transferred_external' => 'Transferido a otra organización',
            'other' => 'Otro motivo'
        ];
    }
    
    /**
     * Marcar vehículo como no disponible (dar de baja)
     * @param string $id ID del vehículo
     * @param string $reason Motivo de baja
     * @param string $notes Notas adicionales
     * @param int|null $finalMileage Kilometraje final (opcional)
     * @param string $markedBy ID del usuario que da de baja
     * @return array Resultado de la operación
     */
    public function markUnavailable(string $id, string $reason, string $notes = '', ?int $finalMileage = null, string $markedBy = ''): array
    {
        $vehicle = $this->getById($id);
        
        if (!$vehicle) {
            return ['success' => false, 'message' => 'Vehículo no encontrado'];
        }
        
        // Verificar que no esté en uso o mantenimiento activo
        if ($vehicle['status'] === 'rented') {
            return ['success' => false, 'message' => 'No se puede dar de baja un vehículo que está en uso'];
        }
        
        if ($vehicle['status'] === 'maintenance') {
            return ['success' => false, 'message' => 'No se puede dar de baja un vehículo en mantenimiento. Primero complete el mantenimiento.'];
        }
        
        // Validar motivo
        $validReasons = array_keys(self::getUnavailableReasons());
        if (!in_array($reason, $validReasons)) {
            return ['success' => false, 'message' => 'Motivo de baja no válido'];
        }
        
        // Preparar información de baja
        $unavailableInfo = [
            'reason' => $reason,
            'reason_label' => self::getUnavailableReasons()[$reason],
            'date' => date('Y-m-d'),
            'final_mileage' => $finalMileage ?? $vehicle['mileage'] ?? 0,
            'notes' => trim($notes),
            'marked_by' => $markedBy,
            'marked_at' => date('c')
        ];
        
        // Actualizar vehículo
        $updates = [
            'status' => 'unavailable',
            'unavailable_info' => $unavailableInfo,
            'updated_at' => date('c')
        ];
        
        // Actualizar kilometraje final si se proporcionó
        if ($finalMileage !== null && $finalMileage >= ($vehicle['mileage'] ?? 0)) {
            $updates['mileage'] = $finalMileage;
        }
        
        if ($this->jsonHandler->update($this->dataFile, $id, $updates)) {
            return [
                'success' => true, 
                'message' => 'Vehículo dado de baja exitosamente',
                'vehicle_id' => $id
            ];
        }
        
        return ['success' => false, 'message' => 'Error al dar de baja el vehículo'];
    }
    
    /**
     * Restaurar vehículo dado de baja
     * @param string $id ID del vehículo
     * @return array Resultado de la operación
     */
    public function restore(string $id): array
    {
        $vehicle = $this->getById($id);
        
        if (!$vehicle) {
            return ['success' => false, 'message' => 'Vehículo no encontrado'];
        }
        
        if ($vehicle['status'] !== 'unavailable') {
            return ['success' => false, 'message' => 'El vehículo no está dado de baja'];
        }
        
        // Restaurar a disponible y limpiar información de baja
        $updates = [
            'status' => 'available',
            'unavailable_info' => null,
            'updated_at' => date('c')
        ];
        
        if ($this->jsonHandler->update($this->dataFile, $id, $updates)) {
            return [
                'success' => true, 
                'message' => 'Vehículo restaurado exitosamente',
                'vehicle_id' => $id
            ];
        }
        
        return ['success' => false, 'message' => 'Error al restaurar el vehículo'];
    }
    
    /**
     * Transferir vehículo a otra área
     * @param string $id ID del vehículo
     * @param string $targetAreaId ID del área destino
     * @param string $reason Motivo de la transferencia
     * @param string $transferredBy ID del usuario que realiza la transferencia
     * @return array Resultado de la operación
     */
    public function transfer(string $id, string $targetAreaId, string $reason = '', string $transferredBy = ''): array
    {
        $vehicle = $this->getById($id);
        
        if (!$vehicle) {
            return ['success' => false, 'message' => 'Vehículo no encontrado'];
        }
        
        // Solo se pueden transferir vehículos disponibles
        if ($vehicle['status'] !== 'available') {
            $statusLabels = self::getVehicleStatuses();
            $currentStatus = $statusLabels[$vehicle['status']]['label'] ?? $vehicle['status'];
            return [
                'success' => false, 
                'message' => "Solo se pueden transferir vehículos disponibles. Estado actual: {$currentStatus}"
            ];
        }
        
        $areaManager = new AreaManager();
        
        // Verificar área destino
        $targetArea = $areaManager->getById($targetAreaId);
        if (!$targetArea) {
            return ['success' => false, 'message' => 'Área destino no encontrada'];
        }
        
        // Verificar que no sea la misma área
        $sourceAreaId = $vehicle['area_id'] ?? null;
        if ($sourceAreaId === $targetAreaId) {
            return ['success' => false, 'message' => 'El vehículo ya está en esa área'];
        }
        
        // Obtener información del área origen
        $sourceArea = $sourceAreaId ? $areaManager->getById($sourceAreaId) : null;
        $sourceAreaName = $sourceArea ? $sourceArea['name'] : 'Sin asignar';
        $sourceAreaColor = $sourceArea ? ($sourceArea['color'] ?? '#6c757d') : '#6c757d';
        
        // Crear registro de transferencia
        $transferRecord = [
            'from_area_id' => $sourceAreaId,
            'from_area_name' => $sourceAreaName,
            'from_area_color' => $sourceAreaColor,
            'to_area_id' => $targetAreaId,
            'to_area_name' => $targetArea['name'],
            'to_area_color' => $targetArea['color'] ?? '#6c757d',
            'transferred_by' => $transferredBy,
            'transferred_at' => date('c'),
            'reason' => trim($reason)
        ];
        
        // Obtener historial existente o crear nuevo
        $transferHistory = $vehicle['transfer_history'] ?? [];
        $transferHistory[] = $transferRecord;
        
        // Actualizar vehículo
        $updates = [
            'area_id' => $targetAreaId,
            'transfer_history' => $transferHistory,
            'updated_at' => date('c')
        ];
        
        if ($this->jsonHandler->update($this->dataFile, $id, $updates)) {
            // Actualizar asignaciones en áreas
            if ($sourceAreaId) {
                $areaManager->unassignVehicle($id);
            }
            $areaManager->assignVehicle($targetAreaId, $id);
            
            return [
                'success' => true, 
                'message' => "Vehículo transferido a {$targetArea['name']}",
                'vehicle_id' => $id,
                'from_area' => $sourceAreaName,
                'to_area' => $targetArea['name']
            ];
        }
        
        return ['success' => false, 'message' => 'Error al transferir el vehículo'];
    }
    
    // =====================================================
    // MÉTODOS PARA CONDUCTOR (DRIVER)
    // =====================================================
    
    /**
     * Asignar un conductor a un vehículo
     * @param string $vehicleId ID del vehículo
     * @param string $driverId ID del usuario conductor
     * @return array Resultado de la operación
     */
    public function assignDriver(string $vehicleId, string $driverId): array
    {
        $vehicle = $this->getById($vehicleId);
        if (!$vehicle) {
            return ['success' => false, 'message' => 'Vehículo no encontrado'];
        }
        
        // Verificar que el driver existe y tiene rol driver
        $authManager = new AuthManager();
        $driver = $authManager->getUserById($driverId);
        
        if (!$driver) {
            return ['success' => false, 'message' => 'Conductor no encontrado'];
        }
        
        if ($driver['role'] !== 'driver') {
            return ['success' => false, 'message' => 'El usuario no tiene rol de conductor'];
        }
        
        // Verificar que el driver no esté asignado a otro vehículo
        $existingVehicle = $this->getVehicleByDriver($driverId);
        if ($existingVehicle && $existingVehicle['id'] !== $vehicleId) {
            return [
                'success' => false, 
                'message' => "El conductor ya está asignado al vehículo {$existingVehicle['plate']}"
            ];
        }
        
        // Asignar conductor
        $updates = [
            'assigned_driver_id' => $driverId,
            'updated_at' => date('c')
        ];
        
        if ($this->jsonHandler->update($this->dataFile, $vehicleId, $updates)) {
            return [
                'success' => true,
                'message' => 'Conductor asignado exitosamente'
            ];
        }
        
        return ['success' => false, 'message' => 'Error al asignar conductor'];
    }
    
    /**
     * Quitar conductor de un vehículo
     * @param string $vehicleId ID del vehículo
     * @return array Resultado de la operación
     */
    public function unassignDriver(string $vehicleId): array
    {
        $vehicle = $this->getById($vehicleId);
        if (!$vehicle) {
            return ['success' => false, 'message' => 'Vehículo no encontrado'];
        }
        
        $updates = [
            'assigned_driver_id' => null,
            'updated_at' => date('c')
        ];
        
        if ($this->jsonHandler->update($this->dataFile, $vehicleId, $updates)) {
            return [
                'success' => true,
                'message' => 'Conductor desasignado exitosamente'
            ];
        }
        
        return ['success' => false, 'message' => 'Error al desasignar conductor'];
    }
    
    /**
     * Obtener vehículo asignado a un conductor
     * @param string $driverId ID del conductor
     * @return array|null Vehículo o null
     */
    public function getVehicleByDriver(string $driverId): ?array
    {
        $vehicles = $this->getAll();
        
        foreach ($vehicles as $vehicle) {
            if (($vehicle['assigned_driver_id'] ?? '') === $driverId) {
                return $vehicle;
            }
        }
        
        return null;
    }
    
    /**
     * Generar código QR único para un vehículo
     * @param string $vehicleId ID del vehículo
     * @return array Resultado con el token QR
     */
    public function generateQRToken(string $vehicleId): array
    {
        $vehicle = $this->getById($vehicleId);
        if (!$vehicle) {
            return ['success' => false, 'message' => 'Vehículo no encontrado'];
        }
        
        // Generar token único
        $token = bin2hex(random_bytes(16));
        
        $updates = [
            'qr_token' => $token,
            'qr_generated_at' => date('c'),
            'updated_at' => date('c')
        ];
        
        if ($this->jsonHandler->update($this->dataFile, $vehicleId, $updates)) {
            // Construir URL del QR
            $qrUrl = BASE_URL . "/driver-checkout.php?v={$vehicleId}&token={$token}";
            
            return [
                'success' => true,
                'message' => 'Código QR generado exitosamente',
                'token' => $token,
                'url' => $qrUrl
            ];
        }
        
        return ['success' => false, 'message' => 'Error al generar código QR'];
    }
    
    /**
     * Invalidar código QR de un vehículo
     * @param string $vehicleId ID del vehículo
     * @return array Resultado de la operación
     */
    public function invalidateQRToken(string $vehicleId): array
    {
        $vehicle = $this->getById($vehicleId);
        if (!$vehicle) {
            return ['success' => false, 'message' => 'Vehículo no encontrado'];
        }
        
        $updates = [
            'qr_token' => null,
            'qr_generated_at' => null,
            'updated_at' => date('c')
        ];
        
        if ($this->jsonHandler->update($this->dataFile, $vehicleId, $updates)) {
            return [
                'success' => true,
                'message' => 'Código QR invalidado'
            ];
        }
        
        return ['success' => false, 'message' => 'Error al invalidar código QR'];
    }
    
    /**
     * Validar token QR de un vehículo
     * @param string $vehicleId ID del vehículo
     * @param string $token Token a validar
     * @return bool True si es válido
     */
    public function validateQRToken(string $vehicleId, string $token): bool
    {
        $vehicle = $this->getById($vehicleId);
        
        if (!$vehicle) {
            return false;
        }
        
        return ($vehicle['qr_token'] ?? '') === $token && !empty($token);
    }
    
    /**
     * Obtener información del conductor asignado a un vehículo
     * @param string $vehicleId ID del vehículo
     * @return array|null Datos del conductor o null
     */
    public function getAssignedDriver(string $vehicleId): ?array
    {
        $vehicle = $this->getById($vehicleId);
        
        if (!$vehicle || empty($vehicle['assigned_driver_id'])) {
            return null;
        }
        
        $authManager = new AuthManager();
        return $authManager->getUserById($vehicle['assigned_driver_id']);
    }
}
