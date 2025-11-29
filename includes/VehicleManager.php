<?php
/**
 * VehicleManager - Clase para gestión de vehículos
 * 
 * Maneja todas las operaciones CRUD de vehículos y control de kilometraje.
 * 
 * @package CarTracker
 * @version 1.0.0
 */

class VehicleManager
{
    /**
     * Instancia del manejador JSON
     */
    private JsonHandler $jsonHandler;

    /**
     * Archivo de vehículos
     */
    private string $vehiclesFile = 'vehicles';

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->jsonHandler = new JsonHandler();
    }

    /**
     * Obtiene todos los vehículos
     * 
     * @param array $filters Filtros opcionales (status, brand, year, etc.)
     * @return array Lista de vehículos
     */
    public function getAll(array $filters = []): array
    {
        $vehicles = $this->jsonHandler->read($this->vehiclesFile);

        if (empty($filters)) {
            return $vehicles;
        }

        return array_values(array_filter($vehicles, function($vehicle) use ($filters) {
            foreach ($filters as $key => $value) {
                if ($value === '' || $value === null) continue;
                
                if (!isset($vehicle[$key])) return false;
                
                // Búsqueda parcial para strings
                if (is_string($value) && is_string($vehicle[$key])) {
                    if (stripos($vehicle[$key], $value) === false) return false;
                } else {
                    if ($vehicle[$key] != $value) return false;
                }
            }
            return true;
        }));
    }

    /**
     * Obtiene un vehículo por ID
     * 
     * @param string $id ID del vehículo
     * @return array|null Vehículo o null
     */
    public function getById(string $id): ?array
    {
        return $this->jsonHandler->findById($this->vehiclesFile, $id);
    }

    /**
     * Obtiene un vehículo por placa
     * 
     * @param string $plate Placa del vehículo
     * @return array|null Vehículo o null
     */
    public function getByPlate(string $plate): ?array
    {
        $vehicles = $this->jsonHandler->findBy($this->vehiclesFile, ['plate' => strtoupper($plate)]);
        return !empty($vehicles) ? $vehicles[0] : null;
    }

    /**
     * Crea un nuevo vehículo
     * 
     * @param array $data Datos del vehículo
     * @return array Resultado con 'success', 'message' y 'vehicle'
     */
    public function create(array $data): array
    {
        // Validar campos requeridos
        $required = ['plate', 'brand', 'model', 'year', 'color'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                return [
                    'success' => false,
                    'message' => "El campo '{$field}' es requerido."
                ];
            }
        }

        // Normalizar placa
        $plate = strtoupper(trim($data['plate']));

        // Validar formato de placa (alfanumérico, guiones permitidos)
        if (!preg_match('/^[A-Z0-9\-]{4,10}$/', $plate)) {
            return [
                'success' => false,
                'message' => 'El formato de la placa no es válido.'
            ];
        }

        // Verificar que la placa no exista
        if ($this->getByPlate($plate)) {
            return [
                'success' => false,
                'message' => 'Ya existe un vehículo con esta placa.'
            ];
        }

        // Validar año
        $year = intval($data['year']);
        $currentYear = intval(date('Y'));
        if ($year < 1900 || $year > $currentYear + 1) {
            return [
                'success' => false,
                'message' => 'El año del vehículo no es válido.'
            ];
        }

        // Validar kilometraje
        $mileage = floatval($data['mileage'] ?? 0);
        if ($mileage < 0) {
            return [
                'success' => false,
                'message' => 'El kilometraje no puede ser negativo.'
            ];
        }

        // Validar tarifa por km
        $ratePerKm = floatval($data['rate_per_km'] ?? 0);
        if ($ratePerKm < 0) {
            return [
                'success' => false,
                'message' => 'La tarifa por km no puede ser negativa.'
            ];
        }

        // Crear vehículo
        $newVehicle = [
            'id' => $this->jsonHandler->generateId('veh_'),
            'plate' => $plate,
            'brand' => sanitize($data['brand']),
            'model' => sanitize($data['model']),
            'year' => $year,
            'color' => sanitize($data['color']),
            'vin' => strtoupper(sanitize($data['vin'] ?? '')),
            'fuel_type' => $data['fuel_type'] ?? 'gasoline',
            'transmission' => $data['transmission'] ?? 'manual',
            'mileage' => $mileage,
            'rate_per_km' => $ratePerKm,
            'status' => $data['status'] ?? 'available',
            'description' => sanitize($data['description'] ?? ''),
            'photos' => [],
            'documents' => [],
            'insurance_expiry' => $data['insurance_expiry'] ?? null,
            'last_service_date' => $data['last_service_date'] ?? null,
            'next_service_mileage' => floatval($data['next_service_mileage'] ?? 0),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ];

        // Guardar vehículo
        $success = $this->jsonHandler->append($this->vehiclesFile, $newVehicle);

        if (!$success) {
            return [
                'success' => false,
                'message' => 'Error al crear el vehículo.'
            ];
        }

        return [
            'success' => true,
            'message' => 'Vehículo creado correctamente.',
            'vehicle' => $newVehicle
        ];
    }

    /**
     * Actualiza un vehículo existente
     * 
     * @param string $id ID del vehículo
     * @param array $data Datos a actualizar
     * @return array Resultado de la operación
     */
    public function update(string $id, array $data): array
    {
        // Verificar que el vehículo existe
        $vehicle = $this->getById($id);
        if (!$vehicle) {
            return [
                'success' => false,
                'message' => 'Vehículo no encontrado.'
            ];
        }

        // Preparar datos de actualización
        $updateData = [];

        // Campos que se pueden actualizar
        $allowedFields = [
            'brand', 'model', 'year', 'color', 'vin', 'fuel_type', 
            'transmission', 'rate_per_km', 'status', 'description',
            'insurance_expiry', 'last_service_date', 'next_service_mileage'
        ];

        foreach ($allowedFields as $field) {
            if (isset($data[$field])) {
                if (in_array($field, ['brand', 'model', 'color', 'description'])) {
                    $updateData[$field] = sanitize($data[$field]);
                } elseif ($field === 'vin') {
                    $updateData[$field] = strtoupper(sanitize($data[$field]));
                } elseif (in_array($field, ['year', 'mileage', 'rate_per_km', 'next_service_mileage'])) {
                    $updateData[$field] = floatval($data[$field]);
                } else {
                    $updateData[$field] = $data[$field];
                }
            }
        }

        // Validar estado
        if (isset($updateData['status'])) {
            $validStatuses = array_keys(VEHICLE_STATES);
            if (!in_array($updateData['status'], $validStatuses)) {
                return [
                    'success' => false,
                    'message' => 'Estado de vehículo no válido.'
                ];
            }
        }

        // Si no hay nada que actualizar
        if (empty($updateData)) {
            return [
                'success' => false,
                'message' => 'No hay datos para actualizar.'
            ];
        }

        // Realizar actualización
        $success = $this->jsonHandler->update($this->vehiclesFile, $id, $updateData);

        if (!$success) {
            return [
                'success' => false,
                'message' => 'Error al actualizar el vehículo.'
            ];
        }

        return [
            'success' => true,
            'message' => 'Vehículo actualizado correctamente.'
        ];
    }

    /**
     * Elimina un vehículo
     * 
     * @param string $id ID del vehículo
     * @return array Resultado de la operación
     */
    public function delete(string $id): array
    {
        // Verificar que el vehículo existe
        $vehicle = $this->getById($id);
        if (!$vehicle) {
            return [
                'success' => false,
                'message' => 'Vehículo no encontrado.'
            ];
        }

        // Verificar que no esté en renta
        if ($vehicle['status'] === 'rented') {
            return [
                'success' => false,
                'message' => 'No se puede eliminar un vehículo que está en renta.'
            ];
        }

        // Eliminar fotos asociadas
        if (!empty($vehicle['photos'])) {
            foreach ($vehicle['photos'] as $photo) {
                $photoPath = UPLOADS_PATH . '/' . $photo;
                if (file_exists($photoPath)) {
                    unlink($photoPath);
                }
            }
        }

        // Eliminar vehículo
        $success = $this->jsonHandler->delete($this->vehiclesFile, $id);

        if (!$success) {
            return [
                'success' => false,
                'message' => 'Error al eliminar el vehículo.'
            ];
        }

        return [
            'success' => true,
            'message' => 'Vehículo eliminado correctamente.'
        ];
    }

    /**
     * Actualiza el kilometraje de un vehículo
     * 
     * @param string $id ID del vehículo
     * @param float $newMileage Nuevo kilometraje
     * @param bool $allowDecrease Permitir disminución (default: false)
     * @return array Resultado de la operación
     */
    public function updateMileage(string $id, float $newMileage, bool $allowDecrease = false): array
    {
        $vehicle = $this->getById($id);
        if (!$vehicle) {
            return [
                'success' => false,
                'message' => 'Vehículo no encontrado.'
            ];
        }

        $currentMileage = floatval($vehicle['mileage'] ?? 0);

        if ($newMileage < 0) {
            return [
                'success' => false,
                'message' => 'El kilometraje no puede ser negativo.'
            ];
        }

        if (!$allowDecrease && $newMileage < $currentMileage) {
            return [
                'success' => false,
                'message' => 'El nuevo kilometraje no puede ser menor al actual (' . number_format($currentMileage, 0) . ' km).'
            ];
        }

        $success = $this->jsonHandler->update($this->vehiclesFile, $id, [
            'mileage' => $newMileage
        ]);

        if (!$success) {
            return [
                'success' => false,
                'message' => 'Error al actualizar el kilometraje.'
            ];
        }

        return [
            'success' => true,
            'message' => 'Kilometraje actualizado correctamente.',
            'previous_mileage' => $currentMileage,
            'new_mileage' => $newMileage
        ];
    }

    /**
     * Cambia el estado de un vehículo
     * 
     * @param string $id ID del vehículo
     * @param string $newStatus Nuevo estado
     * @return array Resultado de la operación
     */
    public function changeStatus(string $id, string $newStatus): array
    {
        $validStatuses = array_keys(VEHICLE_STATES);
        
        if (!in_array($newStatus, $validStatuses)) {
            return [
                'success' => false,
                'message' => 'Estado no válido.'
            ];
        }

        $vehicle = $this->getById($id);
        if (!$vehicle) {
            return [
                'success' => false,
                'message' => 'Vehículo no encontrado.'
            ];
        }

        $currentStatus = $vehicle['status'] ?? 'available';

        // Validar transiciones de estado
        if ($currentStatus === 'rented' && $newStatus !== 'available' && $newStatus !== 'maintenance') {
            return [
                'success' => false,
                'message' => 'Un vehículo en renta solo puede pasar a disponible o mantenimiento.'
            ];
        }

        $success = $this->jsonHandler->update($this->vehiclesFile, $id, [
            'status' => $newStatus
        ]);

        if (!$success) {
            return [
                'success' => false,
                'message' => 'Error al cambiar el estado.'
            ];
        }

        return [
            'success' => true,
            'message' => 'Estado actualizado correctamente.',
            'previous_status' => $currentStatus,
            'new_status' => $newStatus
        ];
    }

    /**
     * Agrega una foto al vehículo
     * 
     * @param string $id ID del vehículo
     * @param string $photoFilename Nombre del archivo de foto
     * @return array Resultado de la operación
     */
    public function addPhoto(string $id, string $photoFilename): array
    {
        $vehicle = $this->getById($id);
        if (!$vehicle) {
            return [
                'success' => false,
                'message' => 'Vehículo no encontrado.'
            ];
        }

        $photos = $vehicle['photos'] ?? [];
        $photos[] = $photoFilename;

        $success = $this->jsonHandler->update($this->vehiclesFile, $id, [
            'photos' => $photos
        ]);

        if (!$success) {
            return [
                'success' => false,
                'message' => 'Error al agregar la foto.'
            ];
        }

        return [
            'success' => true,
            'message' => 'Foto agregada correctamente.',
            'photo' => $photoFilename
        ];
    }

    /**
     * Elimina una foto del vehículo
     * 
     * @param string $id ID del vehículo
     * @param string $photoFilename Nombre del archivo de foto
     * @return array Resultado de la operación
     */
    public function removePhoto(string $id, string $photoFilename): array
    {
        $vehicle = $this->getById($id);
        if (!$vehicle) {
            return [
                'success' => false,
                'message' => 'Vehículo no encontrado.'
            ];
        }

        $photos = $vehicle['photos'] ?? [];
        $key = array_search($photoFilename, $photos);

        if ($key === false) {
            return [
                'success' => false,
                'message' => 'Foto no encontrada.'
            ];
        }

        // Eliminar archivo físico
        $photoPath = UPLOADS_PATH . '/' . $photoFilename;
        if (file_exists($photoPath)) {
            unlink($photoPath);
        }

        // Actualizar array de fotos
        unset($photos[$key]);
        $photos = array_values($photos);

        $success = $this->jsonHandler->update($this->vehiclesFile, $id, [
            'photos' => $photos
        ]);

        if (!$success) {
            return [
                'success' => false,
                'message' => 'Error al eliminar la foto.'
            ];
        }

        return [
            'success' => true,
            'message' => 'Foto eliminada correctamente.'
        ];
    }

    /**
     * Obtiene vehículos disponibles para renta
     * 
     * @return array Vehículos disponibles
     */
    public function getAvailable(): array
    {
        return $this->getAll(['status' => 'available']);
    }

    /**
     * Obtiene vehículos en renta
     * 
     * @return array Vehículos en renta
     */
    public function getRented(): array
    {
        return $this->getAll(['status' => 'rented']);
    }

    /**
     * Obtiene vehículos en mantenimiento
     * 
     * @return array Vehículos en mantenimiento
     */
    public function getInMaintenance(): array
    {
        return $this->getAll(['status' => 'maintenance']);
    }

    /**
     * Cuenta vehículos por estado
     * 
     * @return array Conteo por estado
     */
    public function countByStatus(): array
    {
        $vehicles = $this->jsonHandler->read($this->vehiclesFile);
        $counts = [];

        foreach (array_keys(VEHICLE_STATES) as $status) {
            $counts[$status] = 0;
        }

        foreach ($vehicles as $vehicle) {
            $status = $vehicle['status'] ?? 'available';
            if (isset($counts[$status])) {
                $counts[$status]++;
            }
        }

        return $counts;
    }

    /**
     * Cuenta el total de vehículos
     * 
     * @return int Total de vehículos
     */
    public function count(): int
    {
        return $this->jsonHandler->count($this->vehiclesFile);
    }

    /**
     * Busca vehículos por término
     * 
     * @param string $query Término de búsqueda
     * @return array Vehículos encontrados
     */
    public function search(string $query): array
    {
        $query = strtolower(trim($query));
        $vehicles = $this->jsonHandler->read($this->vehiclesFile);

        return array_values(array_filter($vehicles, function($vehicle) use ($query) {
            return str_contains(strtolower($vehicle['plate'] ?? ''), $query) ||
                   str_contains(strtolower($vehicle['brand'] ?? ''), $query) ||
                   str_contains(strtolower($vehicle['model'] ?? ''), $query) ||
                   str_contains(strtolower($vehicle['color'] ?? ''), $query) ||
                   str_contains(strtolower($vehicle['vin'] ?? ''), $query);
        }));
    }

    /**
     * Obtiene estadísticas de la flota
     * 
     * @return array Estadísticas
     */
    public function getStatistics(): array
    {
        $vehicles = $this->jsonHandler->read($this->vehiclesFile);
        
        $stats = [
            'total' => count($vehicles),
            'by_status' => $this->countByStatus(),
            'total_mileage' => 0,
            'avg_mileage' => 0,
            'by_brand' => [],
            'by_fuel_type' => [],
            'by_year' => []
        ];

        foreach ($vehicles as $vehicle) {
            $stats['total_mileage'] += floatval($vehicle['mileage'] ?? 0);
            
            // Por marca
            $brand = $vehicle['brand'] ?? 'Desconocido';
            $stats['by_brand'][$brand] = ($stats['by_brand'][$brand] ?? 0) + 1;
            
            // Por tipo de combustible
            $fuel = $vehicle['fuel_type'] ?? 'gasoline';
            $stats['by_fuel_type'][$fuel] = ($stats['by_fuel_type'][$fuel] ?? 0) + 1;
            
            // Por año
            $year = $vehicle['year'] ?? 'Desconocido';
            $stats['by_year'][$year] = ($stats['by_year'][$year] ?? 0) + 1;
        }

        if ($stats['total'] > 0) {
            $stats['avg_mileage'] = $stats['total_mileage'] / $stats['total'];
        }

        return $stats;
    }
}
