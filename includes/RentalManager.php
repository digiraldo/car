<?php
/**
 * CarTracker - Gestor de Rentas
 * 
 * Maneja el CRUD de rentas con lógica de Check-out y Check-in
 * 
 * @package CarTracker
 * @version 1.0.0
 */

class RentalManager
{
    private JsonHandler $jsonHandler;
    private string $dataFile;
    private VehicleManager $vehicleManager;
    
    /**
     * Estados de renta
     */
    public const STATUSES = [
        'active' => [
            'name' => 'En Uso',
            'color' => 'primary',
            'icon' => 'key'
        ],
        'completed' => [
            'name' => 'Completada',
            'color' => 'success',
            'icon' => 'check-circle'
        ],
        'cancelled' => [
            'name' => 'Cancelada',
            'color' => 'danger',
            'icon' => 'x-circle'
        ]
    ];
    
    /**
     * Tipos de salida
     */
    public const TRIP_TYPES = [
        'rental' => [
            'name' => 'Renta',
            'color' => 'success',
            'icon' => 'cash',
            'requires_client' => true,
            'generates_income' => true
        ],
        'delivery' => [
            'name' => 'Entrega/Recogida',
            'color' => 'info',
            'icon' => 'truck',
            'requires_client' => false,
            'generates_income' => false
        ],
        'shopping' => [
            'name' => 'Compras',
            'color' => 'warning',
            'icon' => 'cart',
            'requires_client' => false,
            'generates_income' => false
        ],
        'errand' => [
            'name' => 'Diligencia',
            'color' => 'secondary',
            'icon' => 'signpost',
            'requires_client' => false,
            'generates_income' => false
        ],
        'personal' => [
            'name' => 'Uso Personal',
            'color' => 'dark',
            'icon' => 'person',
            'requires_client' => false,
            'generates_income' => false
        ],
        'other' => [
            'name' => 'Otro',
            'color' => 'light',
            'icon' => 'three-dots',
            'requires_client' => false,
            'generates_income' => false
        ]
    ];
    
    public function __construct()
    {
        $this->jsonHandler = new JsonHandler();
        $this->dataFile = DATA_PATH . '/rentals.json';
        $this->vehicleManager = new VehicleManager();
        
        // Inicializar archivo si no existe
        if (!file_exists($this->dataFile)) {
            $this->jsonHandler->write($this->dataFile, []);
        }
    }
    
    /**
     * Obtener todas las rentas
     */
    public function getAll(array $filters = []): array
    {
        $rentals = $this->jsonHandler->read($this->dataFile) ?: [];
        
        // Aplicar filtros
        if (!empty($filters['vehicle_id'])) {
            $rentals = array_filter($rentals, fn($r) => $r['vehicle_id'] === $filters['vehicle_id']);
        }
        
        if (!empty($filters['status'])) {
            $rentals = array_filter($rentals, fn($r) => $r['status'] === $filters['status']);
        }
        
        if (!empty($filters['client_name'])) {
            $search = strtolower($filters['client_name']);
            $rentals = array_filter($rentals, fn($r) => 
                strpos(strtolower($r['client_name'] ?? ''), $search) !== false
            );
        }
        
        if (!empty($filters['date_from'])) {
            $rentals = array_filter($rentals, fn($r) => $r['checkout_date'] >= $filters['date_from']);
        }
        
        if (!empty($filters['date_to'])) {
            $rentals = array_filter($rentals, fn($r) => $r['checkout_date'] <= $filters['date_to']);
        }
        
        // Ordenar por fecha de salida descendente
        usort($rentals, fn($a, $b) => strtotime($b['checkout_date'] . ' ' . ($b['checkout_time'] ?? '00:00')) 
                                    - strtotime($a['checkout_date'] . ' ' . ($a['checkout_time'] ?? '00:00')));
        
        return array_values($rentals);
    }
    
    /**
     * Obtener renta por ID
     */
    public function getById(string $id): ?array
    {
        $rentals = $this->jsonHandler->read($this->dataFile) ?: [];
        
        foreach ($rentals as $rental) {
            if ($rental['id'] === $id) {
                return $rental;
            }
        }
        
        return null;
    }
    
    /**
     * Obtener renta activa de un vehículo
     */
    public function getActiveByVehicleId(string $vehicleId): ?array
    {
        $rentals = $this->getAll(['vehicle_id' => $vehicleId, 'status' => 'active']);
        return !empty($rentals) ? $rentals[0] : null;
    }
    
    /**
     * Obtener historial de rentas de un vehículo
     */
    public function getByVehicleId(string $vehicleId): array
    {
        return $this->getAll(['vehicle_id' => $vehicleId]);
    }
    
    /**
     * Check-out: Registrar salida del vehículo
     */
    public function checkout(array $data): array
    {
        // Validaciones
        if (empty($data['vehicle_id'])) {
            return ['success' => false, 'message' => 'Debe seleccionar un vehículo'];
        }
        
        // Verificar que el vehículo existe y está disponible
        $vehicle = $this->vehicleManager->getById($data['vehicle_id']);
        if (!$vehicle) {
            return ['success' => false, 'message' => 'El vehículo no existe'];
        }
        
        if ($vehicle['status'] !== 'available') {
            $statusName = VEHICLE_STATES[$vehicle['status']]['name'] ?? $vehicle['status'];
            return ['success' => false, 'message' => "El vehículo no está disponible. Estado actual: {$statusName}"];
        }
        
        // Determinar tipo de viaje
        $tripType = $data['trip_type'] ?? 'rental';
        if (!isset(self::TRIP_TYPES[$tripType])) {
            $tripType = 'rental';
        }
        
        $tripTypeInfo = self::TRIP_TYPES[$tripType];
        
        // Validar cliente solo si es renta
        if ($tripTypeInfo['requires_client'] && empty($data['client_name'])) {
            return ['success' => false, 'message' => 'El nombre del cliente es requerido para rentas'];
        }
        
        $kmInitial = (int)($data['km_initial'] ?? $vehicle['mileage']);
        
        // Validar que el km inicial no sea menor al actual del vehículo
        if ($kmInitial < $vehicle['mileage']) {
            return [
                'success' => false, 
                'message' => "El kilometraje inicial ({$kmInitial} km) no puede ser menor al actual del vehículo ({$vehicle['mileage']} km)"
            ];
        }
        
        $rentals = $this->jsonHandler->read($this->dataFile) ?: [];
        
        // Para uso interno, usar datos del usuario o descripción
        $clientName = trim($data['client_name'] ?? '');
        if (!$tripTypeInfo['requires_client'] && empty($clientName)) {
            $clientName = $tripTypeInfo['name'] . ' - ' . ($_SESSION['user']['name'] ?? 'Sistema');
        }
        
        $newRental = [
            'id' => 'rnt_' . uniqid(),
            'vehicle_id' => $data['vehicle_id'],
            'status' => 'active',
            'trip_type' => $tripType,
            
            // Datos del cliente/responsable
            'client_name' => $clientName,
            'client_phone' => trim($data['client_phone'] ?? ''),
            'client_email' => trim($data['client_email'] ?? ''),
            'client_document' => trim($data['client_document'] ?? ''),
            
            // Check-out
            'checkout_date' => $data['checkout_date'] ?? date('Y-m-d'),
            'checkout_time' => $data['checkout_time'] ?? date('H:i'),
            'km_initial' => $kmInitial,
            'rate_per_km' => $tripTypeInfo['generates_income'] ? (float)($data['rate_per_km'] ?? $vehicle['rate_per_km'] ?? 0) : 0,
            
            // Check-in (se llena al retornar)
            'checkin_date' => null,
            'checkin_time' => null,
            'km_final' => null,
            'km_traveled' => null,
            
            // Financiero (se calcula al retornar)
            'rental_cost' => null,
            'additional_charges' => 0,
            'additional_charges_description' => '',
            'discounts' => 0,
            'discounts_description' => '',
            'total_amount' => null,
            
            // Destino/Propósito (para uso interno)
            'destination' => trim($data['destination'] ?? ''),
            'purpose' => trim($data['purpose'] ?? ''),
            
            // Notas
            'notes_checkout' => trim($data['notes'] ?? ''),
            'notes_checkin' => '',
            
            // Auditoría
            'created_by' => $_SESSION['user_id'] ?? null,
            'checked_in_by' => null,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ];
        
        $rentals[] = $newRental;
        
        if (!$this->jsonHandler->write($this->dataFile, $rentals)) {
            return ['success' => false, 'message' => 'Error al guardar la salida'];
        }
        
        // Cambiar estado del vehículo a "En Renta/Uso"
        $this->vehicleManager->changeStatus($data['vehicle_id'], 'rented');
        
        // Actualizar kilometraje si es mayor
        if ($kmInitial > $vehicle['mileage']) {
            $this->vehicleManager->updateMileage($data['vehicle_id'], $kmInitial);
        }
        
        $message = $tripType === 'rental' 
            ? 'Check-out registrado correctamente. Vehículo ahora en renta.'
            : 'Salida registrada correctamente. Vehículo en uso.';
        
        return [
            'success' => true, 
            'message' => $message,
            'rental' => $newRental
        ];
    }
    
    /**
     * Check-in: Registrar retorno del vehículo
     */
    public function checkin(string $id, array $data): array
    {
        $rentals = $this->jsonHandler->read($this->dataFile) ?: [];
        $index = null;
        $rental = null;
        
        foreach ($rentals as $i => $r) {
            if ($r['id'] === $id) {
                $index = $i;
                $rental = $r;
                break;
            }
        }
        
        if ($index === null) {
            return ['success' => false, 'message' => 'Renta no encontrada'];
        }
        
        if ($rental['status'] !== 'active') {
            return ['success' => false, 'message' => 'Esta renta ya no está activa'];
        }
        
        $kmFinal = (int)($data['km_final'] ?? 0);
        
        // Validar km final
        if ($kmFinal < $rental['km_initial']) {
            return [
                'success' => false, 
                'message' => "El kilometraje final ({$kmFinal} km) no puede ser menor al inicial ({$rental['km_initial']} km)"
            ];
        }
        
        // Calcular kilometraje recorrido
        $kmTraveled = $kmFinal - $rental['km_initial'];
        
        // Calcular costo de renta
        $ratePerKm = $rental['rate_per_km'] ?? 0;
        $rentalCost = $kmTraveled * $ratePerKm;
        
        // Aportes adicionales (positivo)
        $additionalCharges = max(0, (float)($data['additional_charges'] ?? 0));
        $additionalChargesDesc = trim($data['additional_charges_description'] ?? '');
        
        // Gastos a reembolsar / Descuentos (positivo, se resta del total)
        $discounts = max(0, (float)($data['discounts'] ?? 0));
        $discountsDesc = trim($data['discounts_description'] ?? '');
        
        // Total a pagar
        $totalAmount = $rentalCost + $additionalCharges - $discounts;
        
        // Actualizar renta
        $rentals[$index]['status'] = 'completed';
        $rentals[$index]['checkin_date'] = $data['checkin_date'] ?? date('Y-m-d');
        $rentals[$index]['checkin_time'] = $data['checkin_time'] ?? date('H:i');
        $rentals[$index]['km_final'] = $kmFinal;
        $rentals[$index]['km_traveled'] = $kmTraveled;
        $rentals[$index]['rental_cost'] = round($rentalCost, 2);
        $rentals[$index]['additional_charges'] = $additionalCharges;
        $rentals[$index]['additional_charges_description'] = $additionalChargesDesc;
        $rentals[$index]['discounts'] = $discounts;
        $rentals[$index]['discounts_description'] = $discountsDesc;
        $rentals[$index]['total_amount'] = round($totalAmount, 2);
        $rentals[$index]['notes_checkin'] = trim($data['notes'] ?? '');
        $rentals[$index]['checked_in_by'] = $_SESSION['user_id'] ?? null;
        $rentals[$index]['updated_at'] = date('Y-m-d H:i:s');
        
        if (!$this->jsonHandler->write($this->dataFile, $rentals)) {
            return ['success' => false, 'message' => 'Error al guardar el check-in'];
        }
        
        // Actualizar vehículo: kilometraje y estado
        $this->vehicleManager->updateMileage($rental['vehicle_id'], $kmFinal);
        $this->vehicleManager->changeStatus($rental['vehicle_id'], 'available');
        
        return [
            'success' => true, 
            'message' => 'Check-in completado. Vehículo disponible nuevamente.',
            'rental' => $rentals[$index],
            'summary' => [
                'km_traveled' => $kmTraveled,
                'rate_per_km' => $ratePerKm,
                'rental_cost' => $rentalCost,
                'additional_charges' => $additionalCharges,
                'discounts' => $discounts,
                'total_amount' => $totalAmount
            ]
        ];
    }
    
    /**
     * Cancelar renta activa
     */
    public function cancel(string $id, string $reason = ''): array
    {
        $rentals = $this->jsonHandler->read($this->dataFile) ?: [];
        $index = null;
        $rental = null;
        
        foreach ($rentals as $i => $r) {
            if ($r['id'] === $id) {
                $index = $i;
                $rental = $r;
                break;
            }
        }
        
        if ($index === null) {
            return ['success' => false, 'message' => 'Renta no encontrada'];
        }
        
        if ($rental['status'] !== 'active') {
            return ['success' => false, 'message' => 'Solo se pueden cancelar rentas activas'];
        }
        
        $rentals[$index]['status'] = 'cancelled';
        $rentals[$index]['notes_checkin'] = 'CANCELADA: ' . $reason;
        $rentals[$index]['updated_at'] = date('Y-m-d H:i:s');
        
        if (!$this->jsonHandler->write($this->dataFile, $rentals)) {
            return ['success' => false, 'message' => 'Error al cancelar la renta'];
        }
        
        // Restaurar estado del vehículo
        $this->vehicleManager->changeStatus($rental['vehicle_id'], 'available');
        
        return [
            'success' => true, 
            'message' => 'Renta cancelada. Vehículo disponible nuevamente.'
        ];
    }
    
    /**
     * Actualizar datos de renta (solo ciertos campos)
     */
    public function update(string $id, array $data): array
    {
        $rentals = $this->jsonHandler->read($this->dataFile) ?: [];
        $index = null;
        
        foreach ($rentals as $i => $r) {
            if ($r['id'] === $id) {
                $index = $i;
                break;
            }
        }
        
        if ($index === null) {
            return ['success' => false, 'message' => 'Renta no encontrada'];
        }
        
        // Solo permitir actualizar ciertos campos
        $updatableFields = [
            'client_name', 'client_phone', 'client_email', 'client_document',
            'notes_checkout', 'rate_per_km'
        ];
        
        foreach ($updatableFields as $field) {
            if (isset($data[$field])) {
                $rentals[$index][$field] = is_string($data[$field]) ? trim($data[$field]) : $data[$field];
            }
        }
        
        $rentals[$index]['updated_at'] = date('Y-m-d H:i:s');
        
        if (!$this->jsonHandler->write($this->dataFile, $rentals)) {
            return ['success' => false, 'message' => 'Error al actualizar la renta'];
        }
        
        return [
            'success' => true, 
            'message' => 'Renta actualizada correctamente',
            'rental' => $rentals[$index]
        ];
    }
    
    /**
     * Eliminar renta (solo completadas o canceladas)
     */
    public function delete(string $id): array
    {
        $rentals = $this->jsonHandler->read($this->dataFile) ?: [];
        $index = null;
        $rental = null;
        
        foreach ($rentals as $i => $r) {
            if ($r['id'] === $id) {
                $index = $i;
                $rental = $r;
                break;
            }
        }
        
        if ($index === null) {
            return ['success' => false, 'message' => 'Renta no encontrada'];
        }
        
        if ($rental['status'] === 'active') {
            return ['success' => false, 'message' => 'No se puede eliminar una renta activa. Cancélela primero.'];
        }
        
        array_splice($rentals, $index, 1);
        
        if (!$this->jsonHandler->write($this->dataFile, $rentals)) {
            return ['success' => false, 'message' => 'Error al eliminar la renta'];
        }
        
        return ['success' => true, 'message' => 'Renta eliminada correctamente'];
    }
    
    /**
     * Obtener estadísticas generales
     */
    public function getStatistics(): array
    {
        $rentals = $this->getAll();
        
        $stats = [
            'total' => count($rentals),
            'by_status' => [],
            'total_revenue' => 0,
            'total_km' => 0,
            'average_rental' => 0,
            'monthly_revenue' => [],
            'recent' => array_slice($rentals, 0, 5)
        ];
        
        // Inicializar contadores
        foreach (self::STATUSES as $status => $info) {
            $stats['by_status'][$status] = 0;
        }
        
        // Últimos 6 meses
        for ($i = 5; $i >= 0; $i--) {
            $month = date('Y-m', strtotime("-{$i} months"));
            $stats['monthly_revenue'][$month] = 0;
        }
        
        $completedCount = 0;
        
        foreach ($rentals as $r) {
            if (isset($stats['by_status'][$r['status']])) {
                $stats['by_status'][$r['status']]++;
            }
            
            if ($r['status'] === 'completed') {
                $stats['total_revenue'] += $r['total_amount'] ?? 0;
                $stats['total_km'] += $r['km_traveled'] ?? 0;
                $completedCount++;
                
                $month = substr($r['checkin_date'] ?? $r['checkout_date'], 0, 7);
                if (isset($stats['monthly_revenue'][$month])) {
                    $stats['monthly_revenue'][$month] += $r['total_amount'] ?? 0;
                }
            }
        }
        
        if ($completedCount > 0) {
            $stats['average_rental'] = $stats['total_revenue'] / $completedCount;
        }
        
        return $stats;
    }
    
    /**
     * Obtener ingresos por vehículo
     */
    public function getRevenueByVehicle(string $vehicleId): array
    {
        $rentals = $this->getByVehicleId($vehicleId);
        
        $totals = [
            'count' => 0,
            'completed' => 0,
            'total_revenue' => 0,
            'total_km' => 0,
            'average_revenue' => 0
        ];
        
        foreach ($rentals as $r) {
            $totals['count']++;
            
            if ($r['status'] === 'completed') {
                $totals['completed']++;
                $totals['total_revenue'] += $r['total_amount'] ?? 0;
                $totals['total_km'] += $r['km_traveled'] ?? 0;
            }
        }
        
        if ($totals['completed'] > 0) {
            $totals['average_revenue'] = $totals['total_revenue'] / $totals['completed'];
        }
        
        return $totals;
    }
    
    /**
     * Calcular vista previa del costo (para mostrar antes del check-in)
     */
    public function calculatePreview(string $rentalId, int $kmFinal): array
    {
        $rental = $this->getById($rentalId);
        
        if (!$rental) {
            return ['success' => false, 'message' => 'Renta no encontrada'];
        }
        
        if ($kmFinal < $rental['km_initial']) {
            return [
                'success' => false, 
                'message' => 'El kilometraje final no puede ser menor al inicial'
            ];
        }
        
        $kmTraveled = $kmFinal - $rental['km_initial'];
        $rentalCost = $kmTraveled * ($rental['rate_per_km'] ?? 0);
        
        return [
            'success' => true,
            'km_initial' => $rental['km_initial'],
            'km_final' => $kmFinal,
            'km_traveled' => $kmTraveled,
            'rate_per_km' => $rental['rate_per_km'],
            'rental_cost' => round($rentalCost, 2)
        ];
    }
    
    /**
     * Obtener rentas activas (vehículos actualmente en renta)
     */
    public function getActiveRentals(): array
    {
        return $this->getAll(['status' => 'active']);
    }
}
