<?php
/**
 * AreaManager.php - Gestión de Áreas Organizacionales
 * 
 * Maneja las operaciones CRUD para las áreas del sistema.
 * Cada área tiene sus propios vehículos, administradores y editores.
 */

class AreaManager
{
    private JsonHandler $jsonHandler;
    private string $dataFile = 'areas';
    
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
     * Obtener todas las áreas
     * @param bool $onlyActive Solo áreas activas
     * @return array Lista de áreas
     */
    public function getAll(bool $onlyActive = false): array
    {
        $areas = $this->jsonHandler->read($this->dataFile) ?: [];
        
        if ($onlyActive) {
            $areas = array_filter($areas, fn($area) => $area['active'] ?? true);
        }
        
        return array_values($areas);
    }
    
    /**
     * Obtener área por ID
     * @param string $id ID del área
     * @return array|null Datos del área o null
     */
    public function getById(string $id): ?array
    {
        return $this->jsonHandler->findById($this->dataFile, $id);
    }
    
    /**
     * Obtener el área a la que pertenece un vehículo
     * @param string $vehicleId ID del vehículo
     * @return array|null Datos del área o null
     */
    public function getAreaByVehicle(string $vehicleId): ?array
    {
        $areas = $this->getAll();
        
        foreach ($areas as $area) {
            if (in_array($vehicleId, $area['vehicles'] ?? [])) {
                return $area;
            }
        }
        
        return null;
    }
    
    /**
     * Obtener áreas donde el usuario es Admin Principal
     * @param string $userId ID del usuario
     * @return array Lista de áreas
     */
    public function getAreasAsPrimaryAdmin(string $userId): array
    {
        $areas = $this->getAll(true);
        
        return array_values(array_filter($areas, function($area) use ($userId) {
            return in_array($userId, $area['primary_admins'] ?? []);
        }));
    }
    
    /**
     * Verificar si el usuario es Admin Principal de un área
     * @param string $areaId ID del área
     * @param string $userId ID del usuario
     * @return bool
     */
    public function isPrimaryAdmin(string $areaId, string $userId): bool
    {
        $area = $this->getById($areaId);
        if (!$area) return false;
        return in_array($userId, $area['primary_admins'] ?? []);
    }
    
    /**
     * Obtener áreas donde el usuario es admin (regular o principal)
     * @param string $userId ID del usuario
     * @return array Lista de áreas
     */
    public function getAreasAsAdmin(string $userId): array
    {
        $areas = $this->getAll(true);
        
        return array_values(array_filter($areas, function($area) use ($userId) {
            return in_array($userId, $area['admins'] ?? []) ||
                   in_array($userId, $area['primary_admins'] ?? []);
        }));
    }
    
    /**
     * Obtener áreas donde el usuario es editor
     * @param string $userId ID del usuario
     * @return array Lista de áreas
     */
    public function getAreasAsEditor(string $userId): array
    {
        $areas = $this->getAll(true);
        
        return array_values(array_filter($areas, function($area) use ($userId) {
            return in_array($userId, $area['editors'] ?? []);
        }));
    }
    
    /**
     * Obtener todas las áreas donde el usuario tiene acceso (admin principal, admin o editor)
     * @param string $userId ID del usuario
     * @return array Lista de áreas
     */
    public function getAreasForUser(string $userId): array
    {
        $areas = $this->getAll(true);
        
        return array_values(array_filter($areas, function($area) use ($userId) {
            return in_array($userId, $area['primary_admins'] ?? []) ||
                   in_array($userId, $area['admins'] ?? []) || 
                   in_array($userId, $area['editors'] ?? []);
        }));
    }
    
    /**
     * Crear nueva área
     * @param array $data Datos del área
     * @return array Resultado de la operación
     */
    public function create(array $data): array
    {
        // Validar datos requeridos
        if (empty(trim($data['name'] ?? ''))) {
            return ['success' => false, 'message' => 'El nombre del área es requerido'];
        }
        
        // Verificar nombre único
        $existingAreas = $this->getAll();
        foreach ($existingAreas as $area) {
            if (strtolower(trim($area['name'])) === strtolower(trim($data['name']))) {
                return ['success' => false, 'message' => 'Ya existe un área con ese nombre'];
            }
        }
        
        $newArea = [
            'id' => generateId('area'),
            'name' => trim($data['name']),
            'description' => trim($data['description'] ?? ''),
            'primary_admins' => $data['primary_admins'] ?? [],
            'admins' => $data['admins'] ?? [],
            'editors' => $data['editors'] ?? [],
            'vehicles' => $data['vehicles'] ?? [],
            'color' => $data['color'] ?? '#667eea',
            'logo' => $data['logo'] ?? null,
            'website' => trim($data['website'] ?? ''),
            'created_at' => date('c'),
            'updated_at' => date('c'),
            'active' => true
        ];
        
        if ($this->jsonHandler->append($this->dataFile, $newArea)) {
            return [
                'success' => true, 
                'message' => 'Área creada exitosamente', 
                'area' => $newArea
            ];
        }
        
        return ['success' => false, 'message' => 'Error al crear el área'];
    }
    
    /**
     * Actualizar área existente
     * @param string $id ID del área
     * @param array $data Datos a actualizar
     * @return array Resultado de la operación
     */
    public function update(string $id, array $data): array
    {
        $area = $this->getById($id);
        
        if (!$area) {
            return ['success' => false, 'message' => 'Área no encontrada'];
        }
        
        // Si se cambia el nombre, verificar unicidad
        if (isset($data['name']) && strtolower(trim($data['name'])) !== strtolower(trim($area['name']))) {
            $existingAreas = $this->getAll();
            foreach ($existingAreas as $existingArea) {
                if ($existingArea['id'] !== $id && 
                    strtolower(trim($existingArea['name'])) === strtolower(trim($data['name']))) {
                    return ['success' => false, 'message' => 'Ya existe un área con ese nombre'];
                }
            }
        }
        
        // Preparar actualizaciones
        $updates = [];
        
        if (isset($data['name'])) {
            $updates['name'] = trim($data['name']);
        }
        if (isset($data['description'])) {
            $updates['description'] = trim($data['description']);
        }
        if (isset($data['primary_admins'])) {
            $updates['primary_admins'] = $data['primary_admins'];
        }
        if (isset($data['admins'])) {
            $updates['admins'] = $data['admins'];
        }
        if (isset($data['editors'])) {
            $updates['editors'] = $data['editors'];
        }
        if (isset($data['vehicles'])) {
            $updates['vehicles'] = $data['vehicles'];
        }
        if (isset($data['color'])) {
            $updates['color'] = $data['color'];
        }
        if (array_key_exists('logo', $data)) {
            $updates['logo'] = $data['logo'];
        }
        if (isset($data['website'])) {
            $updates['website'] = trim($data['website']);
        }
        if (isset($data['active'])) {
            $updates['active'] = (bool)$data['active'];
        }
        
        $updates['updated_at'] = date('c');
        
        if ($this->jsonHandler->update($this->dataFile, $id, $updates)) {
            return ['success' => true, 'message' => 'Área actualizada exitosamente'];
        }
        
        return ['success' => false, 'message' => 'Error al actualizar el área'];
    }
    
    /**
     * Eliminar área (soft delete - desactivar)
     * @param string $id ID del área
     * @return array Resultado de la operación
     */
    public function delete(string $id): array
    {
        $area = $this->getById($id);
        
        if (!$area) {
            return ['success' => false, 'message' => 'Área no encontrada'];
        }
        
        // Verificar si tiene vehículos asignados
        if (!empty($area['vehicles'])) {
            return [
                'success' => false, 
                'message' => 'No se puede eliminar el área porque tiene vehículos asignados'
            ];
        }
        
        // Soft delete
        if ($this->jsonHandler->update($this->dataFile, $id, ['active' => false, 'deleted_at' => date('c')])) {
            return ['success' => true, 'message' => 'Área eliminada exitosamente'];
        }
        
        return ['success' => false, 'message' => 'Error al eliminar el área'];
    }
    
    /**
     * Eliminar área permanentemente (hard delete)
     * @param string $id ID del área
     * @return array Resultado de la operación
     */
    public function hardDelete(string $id): array
    {
        $area = $this->getById($id);
        
        if (!$area) {
            return ['success' => false, 'message' => 'Área no encontrada'];
        }
        
        if ($this->jsonHandler->delete($this->dataFile, $id)) {
            return ['success' => true, 'message' => 'Área eliminada permanentemente'];
        }
        
        return ['success' => false, 'message' => 'Error al eliminar el área'];
    }
    
    /**
     * Asignar vehículo a un área
     * @param string $areaId ID del área
     * @param string $vehicleId ID del vehículo
     * @return array Resultado de la operación
     */
    public function assignVehicle(string $areaId, string $vehicleId): array
    {
        $area = $this->getById($areaId);
        
        if (!$area) {
            return ['success' => false, 'message' => 'Área no encontrada'];
        }
        
        // Primero remover el vehículo de cualquier área anterior
        $this->unassignVehicle($vehicleId);
        
        // Obtener área actualizada
        $area = $this->getById($areaId);
        $vehicles = $area['vehicles'] ?? [];
        
        if (!in_array($vehicleId, $vehicles)) {
            $vehicles[] = $vehicleId;
        }
        
        if ($this->jsonHandler->update($this->dataFile, $areaId, ['vehicles' => $vehicles, 'updated_at' => date('c')])) {
            return ['success' => true, 'message' => 'Vehículo asignado al área'];
        }
        
        return ['success' => false, 'message' => 'Error al asignar vehículo'];
    }
    
    /**
     * Desasignar vehículo de todas las áreas
     * @param string $vehicleId ID del vehículo
     * @return bool
     */
    public function unassignVehicle(string $vehicleId): bool
    {
        $areas = $this->getAll();
        $modified = false;
        
        foreach ($areas as $area) {
            $vehicles = $area['vehicles'] ?? [];
            $key = array_search($vehicleId, $vehicles);
            
            if ($key !== false) {
                unset($vehicles[$key]);
                $vehicles = array_values($vehicles);
                $this->jsonHandler->update($this->dataFile, $area['id'], [
                    'vehicles' => $vehicles,
                    'updated_at' => date('c')
                ]);
                $modified = true;
            }
        }
        
        return $modified;
    }
    
    /**
     * Agregar Admin Principal a un área
     * @param string $areaId ID del área
     * @param string $userId ID del usuario
     * @return array Resultado de la operación
     */
    public function addPrimaryAdmin(string $areaId, string $userId): array
    {
        $area = $this->getById($areaId);
        
        if (!$area) {
            return ['success' => false, 'message' => 'Área no encontrada'];
        }
        
        $primaryAdmins = $area['primary_admins'] ?? [];
        
        if (in_array($userId, $primaryAdmins)) {
            return ['success' => true, 'message' => 'El usuario ya es Admin Principal del área'];
        }
        
        $primaryAdmins[] = $userId;
        
        // Remover de admins regulares si estaba
        $admins = array_diff($area['admins'] ?? [], [$userId]);
        // Remover de editores si estaba
        $editors = array_diff($area['editors'] ?? [], [$userId]);
        
        if ($this->jsonHandler->update($this->dataFile, $areaId, [
            'primary_admins' => $primaryAdmins,
            'admins' => array_values($admins),
            'editors' => array_values($editors),
            'updated_at' => date('c')
        ])) {
            return ['success' => true, 'message' => 'Admin Principal agregado al área'];
        }
        
        return ['success' => false, 'message' => 'Error al agregar Admin Principal'];
    }
    
    /**
     * Remover Admin Principal de un área
     * @param string $areaId ID del área
     * @param string $userId ID del usuario
     * @return array Resultado de la operación
     */
    public function removePrimaryAdmin(string $areaId, string $userId): array
    {
        $area = $this->getById($areaId);
        
        if (!$area) {
            return ['success' => false, 'message' => 'Área no encontrada'];
        }
        
        $primaryAdmins = array_diff($area['primary_admins'] ?? [], [$userId]);
        
        if ($this->jsonHandler->update($this->dataFile, $areaId, [
            'primary_admins' => array_values($primaryAdmins),
            'updated_at' => date('c')
        ])) {
            return ['success' => true, 'message' => 'Admin Principal removido del área'];
        }
        
        return ['success' => false, 'message' => 'Error al remover Admin Principal'];
    }
    
    /**
     * Agregar admin regular a un área
     * @param string $areaId ID del área
     * @param string $userId ID del usuario
     * @return array Resultado de la operación
     */
    public function addAdmin(string $areaId, string $userId): array
    {
        $area = $this->getById($areaId);
        
        if (!$area) {
            return ['success' => false, 'message' => 'Área no encontrada'];
        }
        
        // No agregar si ya es Admin Principal
        if (in_array($userId, $area['primary_admins'] ?? [])) {
            return ['success' => true, 'message' => 'El usuario ya es Admin Principal del área'];
        }
        
        $admins = $area['admins'] ?? [];
        
        if (in_array($userId, $admins)) {
            return ['success' => true, 'message' => 'El usuario ya es admin del área'];
        }
        
        $admins[] = $userId;
        
        // Remover de editores si estaba
        $editors = array_diff($area['editors'] ?? [], [$userId]);
        
        if ($this->jsonHandler->update($this->dataFile, $areaId, [
            'admins' => $admins,
            'editors' => array_values($editors),
            'updated_at' => date('c')
        ])) {
            return ['success' => true, 'message' => 'Admin agregado al área'];
        }
        
        return ['success' => false, 'message' => 'Error al agregar admin'];
    }
    
    /**
     * Remover admin de un área
     * @param string $areaId ID del área
     * @param string $userId ID del usuario
     * @return array Resultado de la operación
     */
    public function removeAdmin(string $areaId, string $userId): array
    {
        $area = $this->getById($areaId);
        
        if (!$area) {
            return ['success' => false, 'message' => 'Área no encontrada'];
        }
        
        $admins = array_diff($area['admins'] ?? [], [$userId]);
        
        if ($this->jsonHandler->update($this->dataFile, $areaId, [
            'admins' => array_values($admins),
            'updated_at' => date('c')
        ])) {
            return ['success' => true, 'message' => 'Admin removido del área'];
        }
        
        return ['success' => false, 'message' => 'Error al remover admin'];
    }
    
    /**
     * Agregar editor a un área
     * @param string $areaId ID del área
     * @param string $userId ID del usuario
     * @return array Resultado de la operación
     */
    public function addEditor(string $areaId, string $userId): array
    {
        $area = $this->getById($areaId);
        
        if (!$area) {
            return ['success' => false, 'message' => 'Área no encontrada'];
        }
        
        // No agregar si ya es Admin Principal o Admin
        if (in_array($userId, $area['primary_admins'] ?? []) || 
            in_array($userId, $area['admins'] ?? [])) {
            return ['success' => false, 'message' => 'El usuario ya es admin del área'];
        }
        
        $editors = $area['editors'] ?? [];
        
        if (in_array($userId, $editors)) {
            return ['success' => true, 'message' => 'El usuario ya es editor del área'];
        }
        
        $editors[] = $userId;
        
        if ($this->jsonHandler->update($this->dataFile, $areaId, [
            'editors' => $editors,
            'updated_at' => date('c')
        ])) {
            return ['success' => true, 'message' => 'Editor agregado al área'];
        }
        
        return ['success' => false, 'message' => 'Error al agregar editor'];
    }
    
    /**
     * Remover editor de un área
     * @param string $areaId ID del área
     * @param string $userId ID del usuario
     * @return array Resultado de la operación
     */
    public function removeEditor(string $areaId, string $userId): array
    {
        $area = $this->getById($areaId);
        
        if (!$area) {
            return ['success' => false, 'message' => 'Área no encontrada'];
        }
        
        $editors = array_diff($area['editors'] ?? [], [$userId]);
        
        if ($this->jsonHandler->update($this->dataFile, $areaId, [
            'editors' => array_values($editors),
            'updated_at' => date('c')
        ])) {
            return ['success' => true, 'message' => 'Editor removido del área'];
        }
        
        return ['success' => false, 'message' => 'Error al remover editor'];
    }
    
    /**
     * Remover usuario de un área específica (admin principal, admin y editor)
     * @param string $areaId ID del área
     * @param string $userId ID del usuario
     * @return bool
     */
    public function removeUserFromArea(string $areaId, string $userId): bool
    {
        $area = $this->getById($areaId);
        
        if (!$area) {
            return false;
        }
        
        $primaryAdmins = array_diff($area['primary_admins'] ?? [], [$userId]);
        $admins = array_diff($area['admins'] ?? [], [$userId]);
        $editors = array_diff($area['editors'] ?? [], [$userId]);
        
        return $this->jsonHandler->update($this->dataFile, $areaId, [
            'primary_admins' => array_values($primaryAdmins),
            'admins' => array_values($admins),
            'editors' => array_values($editors),
            'updated_at' => date('c')
        ]);
    }
    
    /**
     * Remover usuario de todas las áreas (admin principal, admin y editor)
     * @param string $userId ID del usuario
     * @return bool
     */
    public function removeUserFromAllAreas(string $userId): bool
    {
        $areas = $this->getAll();
        
        foreach ($areas as $area) {
            $primaryAdmins = array_diff($area['primary_admins'] ?? [], [$userId]);
            $admins = array_diff($area['admins'] ?? [], [$userId]);
            $editors = array_diff($area['editors'] ?? [], [$userId]);
            
            $this->jsonHandler->update($this->dataFile, $area['id'], [
                'primary_admins' => array_values($primaryAdmins),
                'admins' => array_values($admins),
                'editors' => array_values($editors),
                'updated_at' => date('c')
            ]);
        }
        
        return true;
    }
    
    /**
     * Obtener estadísticas de un área
     * @param string $areaId ID del área
     * @return array Estadísticas
     */
    public function getAreaStats(string $areaId): array
    {
        $area = $this->getById($areaId);
        
        if (!$area) {
            return [];
        }
        
        $totalPrimaryAdmins = count($area['primary_admins'] ?? []);
        $totalAdmins = count($area['admins'] ?? []);
        $totalEditors = count($area['editors'] ?? []);
        
        return [
            'total_vehicles' => count($area['vehicles'] ?? []),
            'total_primary_admins' => $totalPrimaryAdmins,
            'total_admins' => $totalAdmins,
            'total_editors' => $totalEditors,
            'total_users' => $totalPrimaryAdmins + $totalAdmins + $totalEditors
        ];
    }
    
    /**
     * Obtener vehículos de un área
     * @param string $areaId ID del área
     * @return array Lista de IDs de vehículos
     */
    public function getVehicleIds(string $areaId): array
    {
        $area = $this->getById($areaId);
        return $area['vehicles'] ?? [];
    }
    
    /**
     * Verificar si un usuario tiene acceso a un área
     * @param string $areaId ID del área
     * @param string $userId ID del usuario
     * @param string $role Rol mínimo requerido ('admin' o 'editor')
     * @return bool
     */
    public function userHasAccess(string $areaId, string $userId, string $role = 'editor'): bool
    {
        $area = $this->getById($areaId);
        
        if (!$area || !($area['active'] ?? true)) {
            return false;
        }
        
        // Es Admin Principal
        if (in_array($userId, $area['primary_admins'] ?? [])) {
            return true;
        }
        
        // Es admin regular
        if (in_array($userId, $area['admins'] ?? [])) {
            return true;
        }
        
        // Es editor (solo si se requiere editor)
        if ($role === 'editor' && in_array($userId, $area['editors'] ?? [])) {
            return true;
        }
        
        return false;
    }
    
    /**
     * Obtener el rol del usuario en un área específica
     * @param string $areaId ID del área
     * @param string $userId ID del usuario
     * @return string|null 'primary_admin', 'admin', 'editor' o null
     */
    public function getUserRoleInArea(string $areaId, string $userId): ?string
    {
        $area = $this->getById($areaId);
        
        if (!$area) {
            return null;
        }
        
        if (in_array($userId, $area['primary_admins'] ?? [])) {
            return 'primary_admin';
        }
        
        if (in_array($userId, $area['admins'] ?? [])) {
            return 'admin';
        }
        
        if (in_array($userId, $area['editors'] ?? [])) {
            return 'editor';
        }
        
        return null;
    }
}
