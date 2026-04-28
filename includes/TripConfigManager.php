<?php
/**
 * TripConfigManager.php - Gestión de Configuración de Salidas
 * 
 * Administra los destinos, propósitos y gastos predefinidos
 * para salidas tipo "Diligencia" y "Otro".
 */

class TripConfigManager
{
    private string $configFile;
    private array $defaultConfig = [
        'destinations' => [],
        'purposes' => [],
        'vehicle_expenses' => [],
        'allow_custom_destination' => true,
        'allow_custom_purpose' => true,
        'block_rentals_on_overdue_maintenance_km' => false,
        'notifications_email_enabled' => false,
        'notifications_email_recipient' => '',
        'notifications_email_events' => 'maintenance_overdue_km',
        'notifications_wp_postsmtp_endpoint' => '',
        'notifications_wp_postsmtp_token' => '',
        'notifications_allow_self_signed_ssl' => false
    ];

    public function __construct()
    {
        $this->configFile = ROOT_PATH . '/data/trip_config.json';
        $this->ensureConfigExists();
    }

    /**
     * Asegurar que el archivo de configuración existe
     */
    private function ensureConfigExists(): void
    {
        if (!file_exists($this->configFile)) {
            $this->saveConfig($this->defaultConfig);
        }
    }

    /**
     * Obtener toda la configuración
     */
    public function getConfig(): array
    {
        $content = file_get_contents($this->configFile);
        $config = json_decode($content, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            return $this->defaultConfig;
        }
        
        return array_merge($this->defaultConfig, $config);
    }

    /**
     * Guardar configuración
     */
    private function saveConfig(array $config): bool
    {
        $json = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        return file_put_contents($this->configFile, $json, LOCK_EX) !== false;
    }

    /**
     * Obtener lista de destinos
     */
    public function getDestinations(): array
    {
        $config = $this->getConfig();
        return $config['destinations'] ?? [];
    }

    /**
     * Obtener lista de propósitos
     */
    public function getPurposes(): array
    {
        $config = $this->getConfig();
        return $config['purposes'] ?? [];
    }

    /**
     * Obtener lista de tipos de gastos de vehículo
     */
    public function getVehicleExpenses(): array
    {
        $config = $this->getConfig();
        return $config['vehicle_expenses'] ?? [];
    }

    /**
     * Verificar si se permiten destinos personalizados
     */
    public function allowCustomDestination(): bool
    {
        $config = $this->getConfig();
        return $config['allow_custom_destination'] ?? true;
    }

    /**
     * Verificar si se permiten propósitos personalizados
     */
    public function allowCustomPurpose(): bool
    {
        $config = $this->getConfig();
        return $config['allow_custom_purpose'] ?? true;
    }

    /**
     * Verificar si se bloquean nuevas rentas con mantenimiento por km vencido
     */
    public function blockRentalsOnOverdueMaintenanceKm(): bool
    {
        $config = $this->getConfig();
        return (bool)($config['block_rentals_on_overdue_maintenance_km'] ?? false);
    }

    /**
     * Agregar un destino
     */
    public function addDestination(string $destination): array
    {
        $destination = trim($destination);
        
        if (empty($destination)) {
            return ['success' => false, 'message' => 'El destino no puede estar vacío'];
        }
        
        $config = $this->getConfig();
        
        if (in_array($destination, $config['destinations'])) {
            return ['success' => false, 'message' => 'El destino ya existe'];
        }
        
        $config['destinations'][] = $destination;
        
        if ($this->saveConfig($config)) {
            return ['success' => true, 'message' => 'Destino agregado correctamente'];
        }
        
        return ['success' => false, 'message' => 'Error al guardar la configuración'];
    }

    /**
     * Eliminar un destino
     */
    public function removeDestination(string $destination): array
    {
        $config = $this->getConfig();
        
        $key = array_search($destination, $config['destinations']);
        
        if ($key === false) {
            return ['success' => false, 'message' => 'Destino no encontrado'];
        }
        
        unset($config['destinations'][$key]);
        $config['destinations'] = array_values($config['destinations']);
        
        if ($this->saveConfig($config)) {
            return ['success' => true, 'message' => 'Destino eliminado correctamente'];
        }
        
        return ['success' => false, 'message' => 'Error al guardar la configuración'];
    }

    /**
     * Agregar un propósito
     */
    public function addPurpose(string $purpose): array
    {
        $purpose = trim($purpose);
        
        if (empty($purpose)) {
            return ['success' => false, 'message' => 'El propósito no puede estar vacío'];
        }
        
        $config = $this->getConfig();
        
        if (in_array($purpose, $config['purposes'])) {
            return ['success' => false, 'message' => 'El propósito ya existe'];
        }
        
        $config['purposes'][] = $purpose;
        
        if ($this->saveConfig($config)) {
            return ['success' => true, 'message' => 'Propósito agregado correctamente'];
        }
        
        return ['success' => false, 'message' => 'Error al guardar la configuración'];
    }

    /**
     * Eliminar un propósito
     */
    public function removePurpose(string $purpose): array
    {
        $config = $this->getConfig();
        
        $key = array_search($purpose, $config['purposes']);
        
        if ($key === false) {
            return ['success' => false, 'message' => 'Propósito no encontrado'];
        }
        
        unset($config['purposes'][$key]);
        $config['purposes'] = array_values($config['purposes']);
        
        if ($this->saveConfig($config)) {
            return ['success' => true, 'message' => 'Propósito eliminado correctamente'];
        }
        
        return ['success' => false, 'message' => 'Error al guardar la configuración'];
    }

    /**
     * Agregar un tipo de gasto
     */
    public function addVehicleExpense(string $expense): array
    {
        $expense = trim($expense);
        
        if (empty($expense)) {
            return ['success' => false, 'message' => 'El tipo de gasto no puede estar vacío'];
        }
        
        $config = $this->getConfig();
        
        if (in_array($expense, $config['vehicle_expenses'])) {
            return ['success' => false, 'message' => 'El tipo de gasto ya existe'];
        }
        
        $config['vehicle_expenses'][] = $expense;
        
        if ($this->saveConfig($config)) {
            return ['success' => true, 'message' => 'Tipo de gasto agregado correctamente'];
        }
        
        return ['success' => false, 'message' => 'Error al guardar la configuración'];
    }

    /**
     * Eliminar un tipo de gasto
     */
    public function removeVehicleExpense(string $expense): array
    {
        $config = $this->getConfig();
        
        $key = array_search($expense, $config['vehicle_expenses']);
        
        if ($key === false) {
            return ['success' => false, 'message' => 'Tipo de gasto no encontrado'];
        }
        
        unset($config['vehicle_expenses'][$key]);
        $config['vehicle_expenses'] = array_values($config['vehicle_expenses']);
        
        if ($this->saveConfig($config)) {
            return ['success' => true, 'message' => 'Tipo de gasto eliminado correctamente'];
        }
        
        return ['success' => false, 'message' => 'Error al guardar la configuración'];
    }

    /**
     * Actualizar toda la configuración
     */
    public function updateConfig(array $newConfig): array
    {
        $config = $this->getConfig();
        
        // Validar y actualizar destinos
        if (isset($newConfig['destinations']) && is_array($newConfig['destinations'])) {
            $config['destinations'] = array_values(array_filter(array_map('trim', $newConfig['destinations'])));
        }
        
        // Validar y actualizar propósitos
        if (isset($newConfig['purposes']) && is_array($newConfig['purposes'])) {
            $config['purposes'] = array_values(array_filter(array_map('trim', $newConfig['purposes'])));
        }
        
        // Validar y actualizar gastos
        if (isset($newConfig['vehicle_expenses']) && is_array($newConfig['vehicle_expenses'])) {
            $config['vehicle_expenses'] = array_values(array_filter(array_map('trim', $newConfig['vehicle_expenses'])));
        }
        
        // Actualizar flags
        if (isset($newConfig['allow_custom_destination'])) {
            $config['allow_custom_destination'] = (bool) $newConfig['allow_custom_destination'];
        }
        
        if (isset($newConfig['allow_custom_purpose'])) {
            $config['allow_custom_purpose'] = (bool) $newConfig['allow_custom_purpose'];
        }

        if (isset($newConfig['block_rentals_on_overdue_maintenance_km'])) {
            $config['block_rentals_on_overdue_maintenance_km'] = (bool) $newConfig['block_rentals_on_overdue_maintenance_km'];
        }

        if (isset($newConfig['notifications_email_enabled'])) {
            $config['notifications_email_enabled'] = (bool) $newConfig['notifications_email_enabled'];
        }

        if (isset($newConfig['notifications_email_recipient'])) {
            $config['notifications_email_recipient'] = trim((string)$newConfig['notifications_email_recipient']);
        }

        if (isset($newConfig['notifications_email_events'])) {
            $config['notifications_email_events'] = trim((string)$newConfig['notifications_email_events']);
        }

        if (isset($newConfig['notifications_wp_postsmtp_endpoint'])) {
            $config['notifications_wp_postsmtp_endpoint'] = trim((string)$newConfig['notifications_wp_postsmtp_endpoint']);
        }

        if (isset($newConfig['notifications_wp_postsmtp_token'])) {
            $config['notifications_wp_postsmtp_token'] = trim((string)$newConfig['notifications_wp_postsmtp_token']);
        }

        if (isset($newConfig['notifications_allow_self_signed_ssl'])) {
            $config['notifications_allow_self_signed_ssl'] = (bool) $newConfig['notifications_allow_self_signed_ssl'];
        }
        
        if ($this->saveConfig($config)) {
            return ['success' => true, 'message' => 'Configuración actualizada correctamente', 'config' => $config];
        }
        
        return ['success' => false, 'message' => 'Error al guardar la configuración'];
    }

    /**
     * Reordenar destinos
     */
    public function reorderDestinations(array $destinations): array
    {
        $config = $this->getConfig();
        $config['destinations'] = array_values($destinations);
        
        if ($this->saveConfig($config)) {
            return ['success' => true, 'message' => 'Destinos reordenados correctamente'];
        }
        
        return ['success' => false, 'message' => 'Error al guardar la configuración'];
    }

    /**
     * Reordenar propósitos
     */
    public function reorderPurposes(array $purposes): array
    {
        $config = $this->getConfig();
        $config['purposes'] = array_values($purposes);
        
        if ($this->saveConfig($config)) {
            return ['success' => true, 'message' => 'Propósitos reordenados correctamente'];
        }
        
        return ['success' => false, 'message' => 'Error al guardar la configuración'];
    }
}
