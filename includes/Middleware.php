<?php
/**
 * Middleware.php - Sistema RBAC por Áreas
 * 
 * Sistema de control de acceso basado en roles (RBAC)
 * con soporte para áreas organizacionales.
 * 
 * Jerarquía de Roles (de mayor a menor):
 * - Owner: Super administrador con acceso total al sistema
 * - Primary Admin (Admin Principal): Administrador principal de área, puede crear Admin y Editor
 * - Admin: Administrador de área, puede crear Editor
 * - Editor: Usuario básico, solo registra operaciones, NO puede gestionar usuarios
 * 
 * Permisos de Gestión de Usuarios:
 * - Owner → puede crear/editar: Primary Admin, Admin, Editor
 * - Primary Admin → puede crear/editar: Admin, Editor (solo en sus áreas)
 * - Admin → puede crear/editar: Editor (solo en sus áreas)
 * - Editor → NO puede gestionar usuarios
 */

class Middleware
{
    /**
     * Verificar si el usuario está autenticado
     * Redirige a login si no está autenticado
     */
    public static function requireAuth(): void
    {
        if (!isset($_SESSION['user_id'])) {
            if (self::isAjaxRequest()) {
                jsonResponse(['success' => false, 'message' => 'No autenticado'], 401);
            }
            header('Location: ' . BASE_URL . '/login.php');
            exit;
        }
    }
    
    /**
     * Verificar si el usuario tiene uno de los roles especificados
     * @param array|string $roles Rol o array de roles permitidos
     */
    public static function requireRole(array|string $roles): void
    {
        self::requireAuth();
        
        $roles = is_array($roles) ? $roles : [$roles];
        $userRole = $_SESSION['user_role'] ?? '';
        
        if (!in_array($userRole, $roles)) {
            if (self::isAjaxRequest()) {
                jsonResponse(['success' => false, 'message' => 'No tienes permisos para esta acción'], 403);
            }
            http_response_code(403);
            setFlashMessage('error', 'No tienes permisos para acceder a esta sección');
            header('Location: ' . BASE_URL . '/dashboard.php');
            exit;
        }
    }
    
    /**
     * Verificar si el usuario actual es Owner
     * @return bool
     */
    public static function isOwner(): bool
    {
        return isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'owner';
    }
    
    /**
     * Verificar si el usuario puede gestionar usuarios (ver página de usuarios)
     * Owner, Primary Admin y Admin pueden gestionar usuarios
     * Editor NO puede
     * @return bool
     */
    public static function canManageUsers(): bool
    {
        if (!isset($_SESSION['user_id'])) {
            return false;
        }
        
        // Owner siempre puede
        if (self::isOwner()) {
            return true;
        }
        
        // Verificar rol contextual en el área seleccionada
        $contextualRole = self::getUserRoleInSelectedArea();
        
        // Editor NO puede gestionar usuarios
        if ($contextualRole === 'editor' || $contextualRole === 'none') {
            return false;
        }
        
        // Primary Admin y Admin pueden
        return in_array($contextualRole, ['primary_admin', 'admin']);
    }
    
    /**
     * Verificar si el usuario puede crear usuarios
     * Owner siempre puede, Primary Admin y Admin pueden en sus áreas
     * @return bool
     */
    public static function canCreateUsers(): bool
    {
        if (!isset($_SESSION['user_id'])) {
            return false;
        }
        
        // Owner siempre puede
        if (self::isOwner()) {
            return true;
        }
        
        // Verificar rol contextual en el área seleccionada
        $contextualRole = self::getUserRoleInSelectedArea();
        
        // Primary Admin y Admin pueden crear usuarios
        return in_array($contextualRole, ['primary_admin', 'admin']);
    }
    
    /**
     * Obtener los roles que el usuario puede asignar al crear usuarios
     * @return array Lista de roles permitidos
     */
    public static function getAllowedRolesToCreate(): array
    {
        if (!isset($_SESSION['user_id'])) {
            return [];
        }
        
        // Owner puede crear cualquier rol excepto owner
        if (self::isOwner()) {
            return ['primary_admin', 'admin', 'editor', 'driver'];
        }
        
        $contextualRole = self::getUserRoleInSelectedArea();
        
        // Primary Admin puede crear Admin, Editor y Driver
        if ($contextualRole === 'primary_admin') {
            return ['admin', 'editor', 'driver'];
        }
        
        // Admin solo puede crear Editor y Driver
        if ($contextualRole === 'admin') {
            return ['editor', 'driver'];
        }
        
        // Editor no puede crear usuarios
        return [];
    }
    
    /**
     * Obtener los roles CONTEXTUALES que el usuario puede asignar por área
     * Estos son diferentes de los roles base (owner, driver)
     * @return array Lista de roles contextuales permitidos
     */
    public static function getAllowedContextualRoles(): array
    {
        if (!isset($_SESSION['user_id'])) {
            return [];
        }
        
        // Owner puede asignar cualquier rol contextual
        if (self::isOwner()) {
            return ['primary_admin', 'admin', 'editor'];
        }
        
        $contextualRole = self::getUserRoleInSelectedArea();
        
        // Primary Admin puede asignar Admin y Editor
        if ($contextualRole === 'primary_admin') {
            return ['admin', 'editor'];
        }
        
        // Admin solo puede asignar Editor
        if ($contextualRole === 'admin') {
            return ['editor'];
        }
        
        // Editor no puede asignar roles
        return [];
    }
    
    /**
     * Verificar si el usuario puede editar a otro usuario específico
     * @param string $targetUserId ID del usuario a editar
     * @param string $targetRole Rol del usuario a editar
     * @return bool
     */
    public static function canEditUser(string $targetUserId, string $targetRole): bool
    {
        if (!isset($_SESSION['user_id'])) {
            return false;
        }
        
        // Usuario puede editar su propio perfil (datos básicos)
        if ($targetUserId === $_SESSION['user_id']) {
            return true;
        }
        
        // Owner puede editar cualquier usuario excepto otros owners
        if (self::isOwner()) {
            return $targetRole !== 'owner';
        }
        
        $contextualRole = self::getUserRoleInSelectedArea();
        
        // Primary Admin puede editar Admin y Editor de sus áreas
        if ($contextualRole === 'primary_admin') {
            return in_array($targetRole, ['admin', 'editor']);
        }
        
        // Admin puede editar Editor de sus áreas
        if ($contextualRole === 'admin') {
            return $targetRole === 'editor';
        }
        
        // Editor no puede editar otros usuarios
        return false;
    }
    
    /**
     * Verificar si el usuario es Admin Principal de un área específica
     * @param string $areaId ID del área
     * @return bool
     */
    public static function isPrimaryAdmin(string $areaId): bool
    {
        if (!isset($_SESSION['user_id'])) {
            return false;
        }
        
        if (self::isOwner()) {
            return true;
        }
        
        $areaManager = new AreaManager();
        return $areaManager->isPrimaryAdmin($areaId, $_SESSION['user_id']);
    }
    
    /**
     * Obtener las áreas donde el usuario puede crear usuarios
     * Basado en el rol contextual del área seleccionada
     * @return array Lista de áreas
     */
    public static function getAreasForUserCreation(): array
    {
        if (!isset($_SESSION['user_id'])) {
            return [];
        }
        
        $areaManager = new AreaManager();
        
        if (self::isOwner()) {
            return $areaManager->getAll(true);
        }
        
        // Para usuarios no-Owner, devolver solo el área actualmente seleccionada
        // si tienen permisos de creación en ella
        $selectedAreaId = $_SESSION['selected_area_id'] ?? null;
        
        if (!$selectedAreaId) {
            return [];
        }
        
        $contextualRole = self::getUserRoleInSelectedArea();
        
        // Solo Primary Admin y Admin pueden crear usuarios
        if (!in_array($contextualRole, ['primary_admin', 'admin'])) {
            return [];
        }
        
        $area = $areaManager->getById($selectedAreaId);
        return $area ? [$area] : [];
    }
    
    /**
     * Verificar si el usuario tiene acceso a un área específica
     * @param string $areaId ID del área
     * @param string $requiredRole Rol mínimo requerido ('admin' o 'editor')
     * @return bool
     */
    public static function requireAreaAccess(string $areaId, string $requiredRole = 'editor'): bool
    {
        if (!isset($_SESSION['user_id'])) {
            return false;
        }
        
        $userId = $_SESSION['user_id'];
        $userRole = $_SESSION['user_role'];
        
        // Owner tiene acceso a todo
        if ($userRole === 'owner') {
            return true;
        }
        
        $areaManager = new AreaManager();
        $area = $areaManager->getById($areaId);
        
        if (!$area || !($area['active'] ?? true)) {
            return false;
        }
        
        // Verificar si es Admin Principal del área
        if (in_array($userId, $area['primary_admins'] ?? [])) {
            return true;
        }
        
        // Verificar si es admin del área
        if (in_array($userId, $area['admins'] ?? [])) {
            return true;
        }
        
        // Verificar si es editor del área (solo si el rol requerido es editor)
        if ($requiredRole === 'editor' && in_array($userId, $area['editors'] ?? [])) {
            return true;
        }
        
        return false;
    }
    
    /**
     * Verificar si el usuario es admin de un área específica
     * @param string $areaId ID del área
     * @return bool
     */
    public static function isAreaAdmin(string $areaId): bool
    {
        if (!isset($_SESSION['user_id'])) {
            return false;
        }
        
        // Owner es admin de todas las áreas
        if (self::isOwner()) {
            return true;
        }
        
        $areaManager = new AreaManager();
        $area = $areaManager->getById($areaId);
        
        if (!$area) {
            return false;
        }
        
        $userId = $_SESSION['user_id'];
        
        // Es Admin Principal o Admin regular
        return in_array($userId, $area['primary_admins'] ?? []) ||
               in_array($userId, $area['admins'] ?? []);
    }
    
    /**
     * Verificar si el usuario tiene acceso a un vehículo específico
     * @param string $vehicleId ID del vehículo
     * @param string $requiredRole Rol mínimo requerido
     * @return bool
     */
    public static function requireVehicleAccess(string $vehicleId, string $requiredRole = 'editor'): bool
    {
        if (!isset($_SESSION['user_id'])) {
            return false;
        }
        
        $userRole = $_SESSION['user_role'];
        
        // Owner tiene acceso a todo
        if ($userRole === 'owner') {
            return true;
        }
        
        // Buscar en qué área está el vehículo
        $areaManager = new AreaManager();
        $area = $areaManager->getAreaByVehicle($vehicleId);
        
        if (!$area) {
            return false;
        }
        
        return self::requireAreaAccess($area['id'], $requiredRole);
    }
    
    /**
     * Obtener todas las áreas a las que el usuario tiene acceso
     * @param string $requiredRole Rol mínimo requerido ('admin' o 'editor')
     * @return array Lista de áreas accesibles
     */
    public static function getUserAreas(string $requiredRole = 'editor'): array
    {
        if (!isset($_SESSION['user_id'])) {
            return [];
        }
        
        $userId = $_SESSION['user_id'];
        $userRole = $_SESSION['user_role'];
        
        $areaManager = new AreaManager();
        $allAreas = $areaManager->getAll();
        
        // Filtrar solo áreas activas
        $allAreas = array_filter($allAreas, fn($area) => $area['active'] ?? true);
        
        // Owner ve todas las áreas
        if ($userRole === 'owner') {
            return array_values($allAreas);
        }
        
        $accessibleAreas = [];
        
        foreach ($allAreas as $area) {
            // Es Admin Principal del área
            if (in_array($userId, $area['primary_admins'] ?? [])) {
                $accessibleAreas[] = $area;
                continue;
            }
            
            // Es admin del área
            if (in_array($userId, $area['admins'] ?? [])) {
                $accessibleAreas[] = $area;
                continue;
            }
            
            // Es editor del área (si solo se requiere rol editor)
            if ($requiredRole === 'editor' && in_array($userId, $area['editors'] ?? [])) {
                $accessibleAreas[] = $area;
            }
        }
        
        return $accessibleAreas;
    }
    
    /**
     * Obtener las áreas donde el usuario es admin
     * @return array Lista de áreas donde es admin
     */
    public static function getUserAdminAreas(): array
    {
        return self::getUserAreas('admin');
    }
    
    /**
     * Obtener todos los vehículos a los que el usuario tiene acceso
     * @return array Lista de IDs de vehículos accesibles
     */
    public static function getUserVehicleIds(): array
    {
        $vehicleIds = [];
        
        // Para drivers, incluir su vehículo asignado
        if (self::isDriver()) {
            $driverVehicle = self::getDriverVehicle();
            if ($driverVehicle) {
                $vehicleIds[] = $driverVehicle['id'];
            }
        }
        
        // Obtener vehículos de las áreas del usuario
        $areas = self::getUserAreas();
        foreach ($areas as $area) {
            $vehicleIds = array_merge($vehicleIds, $area['vehicles'] ?? []);
        }
        
        return array_unique($vehicleIds);
    }
    
    /**
     * Obtener los vehículos del área actualmente seleccionada
     * @return array Lista de IDs de vehículos
     */
    public static function getSelectedAreaVehicleIds(): array
    {
        $selectedAreaId = $_SESSION['selected_area_id'] ?? null;
        
        if (!$selectedAreaId) {
            // Si no hay área seleccionada, retornar todos los vehículos accesibles
            return self::getUserVehicleIds();
        }
        
        $areaManager = new AreaManager();
        $area = $areaManager->getById($selectedAreaId);
        
        return $area['vehicles'] ?? [];
    }
    
    /**
     * Verificar si el usuario tiene un área seleccionada
     * Redirige a select-area.php si no tiene área seleccionada y no es owner
     */
    public static function requireAreaSelection(): void
    {
        self::requireAuth();
        
        $selectedAreaId = $_SESSION['selected_area_id'] ?? null;
        
        // Owner puede ver todo sin seleccionar área
        if (self::isOwner()) {
            return;
        }
        
        if (!$selectedAreaId) {
            $userAreas = self::getUserAreas();
            
            // Si solo tiene una área, seleccionarla automáticamente
            if (count($userAreas) === 1) {
                $_SESSION['selected_area_id'] = $userAreas[0]['id'];
                return;
            }
            
            // Si tiene múltiples áreas, redirigir a selección
            if (count($userAreas) > 1) {
                header('Location: ' . BASE_URL . '/select-area.php');
                exit;
            }
            
            // Si no tiene áreas, cerrar sesión y mostrar error
            setFlashMessage('error', 'No tienes acceso a ningún área. Contacta al administrador.');
            session_destroy();
            header('Location: ' . BASE_URL . '/login.php');
            exit;
        }
        
        // Verificar que aún tiene acceso al área seleccionada
        if (!self::requireAreaAccess($selectedAreaId)) {
            unset($_SESSION['selected_area_id']);
            header('Location: ' . BASE_URL . '/select-area.php');
            exit;
        }
    }
    
    /**
     * Obtener información del área seleccionada actualmente
     * @return array|null Datos del área o null
     */
    public static function getSelectedArea(): ?array
    {
        $selectedAreaId = $_SESSION['selected_area_id'] ?? null;
        
        if (!$selectedAreaId) {
            return null;
        }
        
        $areaManager = new AreaManager();
        return $areaManager->getById($selectedAreaId);
    }
    
    /**
     * Verificar CSRF token
     * @param array|null $jsonInput Input JSON ya parseado (opcional)
     */
    public static function requireCsrf(?array $jsonInput = null): void
    {
        // Buscar token en diferentes fuentes
        $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        
        // Si no está en POST, buscar en el input JSON proporcionado o leerlo
        if (empty($token)) {
            if ($jsonInput !== null) {
                $token = $jsonInput['csrf_token'] ?? '';
            } else {
                $input = json_decode(file_get_contents('php://input'), true);
                $token = $input['csrf_token'] ?? '';
            }
        }
        
        if (!validateCsrfToken($token)) {
            http_response_code(403);
            if (self::isAjaxRequest()) {
                jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
            }
            die('Token CSRF inválido');
        }
    }
    
    /**
     * Middleware para APIs - requiere autenticación
     */
    public static function apiRequireAuth(): void
    {
        if (!isset($_SESSION['user_id'])) {
            jsonResponse(['success' => false, 'message' => 'No autenticado'], 401);
        }
    }
    
    /**
     * Middleware para APIs - requiere rol específico
     * @param array|string $roles Roles permitidos
     */
    public static function apiRequireRole(array|string $roles): void
    {
        self::apiRequireAuth();
        
        $roles = is_array($roles) ? $roles : [$roles];
        $userRole = $_SESSION['user_role'] ?? '';
        
        if (!in_array($userRole, $roles)) {
            jsonResponse(['success' => false, 'message' => 'No tienes permisos para esta acción'], 403);
        }
    }
    
    /**
     * Middleware para APIs - requiere acceso al área
     * @param string $areaId ID del área
     * @param string $requiredRole Rol mínimo requerido
     */
    public static function apiRequireAreaAccess(string $areaId, string $requiredRole = 'editor'): void
    {
        self::apiRequireAuth();
        
        if (!self::requireAreaAccess($areaId, $requiredRole)) {
            jsonResponse(['success' => false, 'message' => 'No tienes acceso a esta área'], 403);
        }
    }
    
    /**
     * Middleware para APIs - requiere acceso al vehículo
     * @param string $vehicleId ID del vehículo
     * @param string $requiredRole Rol mínimo requerido
     */
    public static function apiRequireVehicleAccess(string $vehicleId, string $requiredRole = 'editor'): void
    {
        self::apiRequireAuth();
        
        if (!self::requireVehicleAccess($vehicleId, $requiredRole)) {
            jsonResponse(['success' => false, 'message' => 'No tienes acceso a este vehículo'], 403);
        }
    }
    
    /**
     * Verificar si es una petición AJAX
     * @return bool
     */
    private static function isAjaxRequest(): bool
    {
        return !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
               strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    }
    
    /**
     * Obtener el rol del usuario actual (rol global)
     * @return string|null
     */
    public static function getUserRole(): ?string
    {
        return $_SESSION['user_role'] ?? null;
    }
    
    /**
     * Obtener el rol del usuario en un área específica
     * @param string $areaId ID del área
     * @param string|null $userId ID del usuario (opcional, usa el actual)
     * @return string|null 'owner', 'primary_admin', 'admin', 'editor' o null si no tiene acceso
     */
    public static function getUserRoleInArea(string $areaId, ?string $userId = null): ?string
    {
        $userId = $userId ?? $_SESSION['user_id'] ?? null;
        
        if (!$userId) {
            return null;
        }
        
        $userRole = $_SESSION['user_role'] ?? null;
        
        // Owner siempre tiene rol 'owner' en todas las áreas
        if ($userRole === 'owner') {
            return 'owner';
        }
        
        $areaManager = new AreaManager();
        $area = $areaManager->getById($areaId);
        
        if (!$area || !($area['active'] ?? true)) {
            return null;
        }
        
        // Verificar en orden de prioridad: Primary Admin > Admin > Editor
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
    
    /**
     * Obtener el rol del usuario en el área actualmente seleccionada
     * @return string 'owner', 'primary_admin', 'admin', 'editor' o 'none'
     */
    public static function getUserRoleInSelectedArea(): string
    {
        $selectedAreaId = $_SESSION['selected_area_id'] ?? null;
        
        // Si el usuario es Owner, siempre es owner
        if (self::isOwner()) {
            return 'owner';
        }
        
        // Si no hay área seleccionada
        if (!$selectedAreaId) {
            return 'none';
        }
        
        return self::getUserRoleInArea($selectedAreaId) ?? 'none';
    }
    
    /**
     * Alias de getUserRoleInSelectedArea para compatibilidad
     * @return string|null 'owner', 'primary_admin', 'admin', 'editor' o null
     */
    public static function getCurrentAreaRole(): ?string
    {
        $role = self::getUserRoleInSelectedArea();
        return $role === 'none' ? null : $role;
    }
    
    /**
     * Obtener el nombre legible del rol contextual
     * @param string|null $role Rol a convertir
     * @return string Nombre del rol
     */
    public static function getRoleName(?string $role): string
    {
        $roleNames = [
            'owner' => 'Super Admin',
            'primary_admin' => 'Admin Principal',
            'admin' => 'Administrador',
            'editor' => 'Editor'
        ];
        
        return $roleNames[$role] ?? 'Usuario';
    }
    
    /**
     * Obtener todas las asignaciones de áreas del usuario con sus roles
     * @param string|null $userId ID del usuario (opcional)
     * @return array Lista de áreas con rol del usuario
     */
    public static function getUserAreaAssignments(?string $userId = null): array
    {
        $userId = $userId ?? $_SESSION['user_id'] ?? null;
        
        if (!$userId) {
            return [];
        }
        
        $userRole = $_SESSION['user_role'] ?? null;
        $areaManager = new AreaManager();
        $allAreas = $areaManager->getAll();
        
        // Filtrar solo áreas activas
        $allAreas = array_filter($allAreas, fn($area) => $area['active'] ?? true);
        
        // Owner tiene acceso a todas las áreas con rol 'owner'
        if ($userRole === 'owner') {
            return array_map(function($area) {
                return [
                    'id' => $area['id'],
                    'name' => $area['name'],
                    'color' => $area['color'],
                    'logo' => $area['logo'] ?? null,
                    'role' => 'owner',
                    'role_name' => 'Super Admin'
                ];
            }, array_values($allAreas));
        }
        
        $assignments = [];
        
        foreach ($allAreas as $area) {
            $areaRole = null;
            
            if (in_array($userId, $area['primary_admins'] ?? [])) {
                $areaRole = 'primary_admin';
            } elseif (in_array($userId, $area['admins'] ?? [])) {
                $areaRole = 'admin';
            } elseif (in_array($userId, $area['editors'] ?? [])) {
                $areaRole = 'editor';
            }
            
            if ($areaRole) {
                $assignments[] = [
                    'id' => $area['id'],
                    'name' => $area['name'],
                    'color' => $area['color'],
                    'logo' => $area['logo'] ?? null,
                    'role' => $areaRole,
                    'role_name' => self::getRoleName($areaRole)
                ];
            }
        }
        
        return $assignments;
    }
    
    /**
     * Obtener el ID del usuario actual
     * @return string|null
     */
    public static function getUserId(): ?string
    {
        return $_SESSION['user_id'] ?? null;
    }
    
    /**
     * Verificar si el usuario puede realizar una acción específica
     * @param string $action Acción a verificar
     * @param string|null $areaId ID del área (opcional)
     * @return bool
     */
    public static function can(string $action, ?string $areaId = null): bool
    {
        $userRole = self::getUserRole();
        
        if (!$userRole) {
            return false;
        }
        
        // Definir matriz de permisos
        $permissions = [
            'manage_areas' => ['owner'],
            'create_users' => ['owner'],  // Para crear cualquier usuario
            'create_area_users' => ['owner', 'admin'],  // Para crear usuarios en áreas (admin = primary_admin)
            'manage_settings' => ['owner'],
            'create_backups' => ['owner'],
            'view_all_areas' => ['owner'],
            'assign_users_to_area' => ['owner', 'admin'],  // admin = primary_admin para su área
            'create_vehicles' => ['owner', 'admin'],
            'edit_vehicles' => ['owner', 'admin'],
            'delete_vehicles' => ['owner', 'admin'],
            'complete_maintenances' => ['owner', 'admin'],
            'view_reports' => ['owner', 'admin', 'primary_admin'],
            'register_rentals' => ['owner', 'admin', 'editor'],
            'checkin_returns' => ['owner', 'admin', 'editor'],
            'register_maintenances' => ['owner', 'admin', 'editor'],
            'view_dashboard' => ['owner', 'admin', 'editor'],
            'view_vehicles' => ['owner', 'admin', 'editor'],
        ];
        
        if (!isset($permissions[$action])) {
            return false;
        }
        
        $allowedRoles = $permissions[$action];
        
        // Verificar rol global
        if (!in_array($userRole, $allowedRoles)) {
            return false;
        }
        
        // Verificaciones especiales para acciones que requieren ser Primary Admin
        if ($action === 'create_area_users' || $action === 'assign_users_to_area') {
            if ($userRole !== 'owner' && $areaId) {
                return self::isPrimaryAdmin($areaId);
            }
        }
        
        // Si se requiere verificar área específica
        if ($areaId && $userRole !== 'owner') {
            // Para admin, verificar que es admin del área
            if (in_array('admin', $allowedRoles) && !in_array('editor', $allowedRoles)) {
                return self::isAreaAdmin($areaId);
            }
            // Para editor, verificar acceso al área
            return self::requireAreaAccess($areaId);
        }
        
        return true;
    }
    
    /**
     * Verificar si el usuario puede gestionar rentas (crear, ver)
     * Owner, Primary Admin, Admin, Editor pueden gestionar rentas
     * @param string|null $areaId ID del área
     * @return bool
     */
    public static function canManageRentals(?string $areaId = null): bool
    {
        return self::can('register_rentals', $areaId);
    }
    
    /**
     * Verificar si el usuario puede editar una renta
     * Owner, Primary Admin, Admin pueden editar cualquier renta
     * Editor solo puede editar sus propias rentas
     * @param string $areaId ID del área de la renta
     * @param string $createdBy ID del usuario que creó la renta
     * @return bool
     */
    public static function canEditRental(string $areaId, string $createdBy): bool
    {
        $userRole = self::getUserRole();
        $userId = self::getUserId();
        
        if (!$userRole || !$userId) {
            return false;
        }
        
        // Owner puede editar todo
        if ($userRole === 'owner') {
            return true;
        }
        
        // Verificar acceso al área
        if (!self::requireAreaAccess($areaId)) {
            return false;
        }
        
        // Admin puede editar cualquier renta de su área
        if (self::isAreaAdmin($areaId)) {
            return true;
        }
        
        // Editor solo puede editar sus propias rentas
        return $userId === $createdBy;
    }
    
    /**
     * Verificar si el usuario puede hacer check-in de una renta
     * Owner, Primary Admin, Admin pueden hacer check-in de cualquier renta
     * Editor solo puede hacer check-in de sus propias rentas
     * @param string $areaId ID del área de la renta
     * @param string $createdBy ID del usuario que creó la renta
     * @return bool
     */
    public static function canCheckinRental(string $areaId, string $createdBy): bool
    {
        // Misma lógica que editar
        return self::canEditRental($areaId, $createdBy);
    }
    
    /**
     * Verificar si el usuario puede cancelar una renta
     * Solo Owner, Primary Admin, Admin pueden cancelar rentas
     * @param string $areaId ID del área de la renta
     * @return bool
     */
    public static function canCancelRental(string $areaId): bool
    {
        $userRole = self::getUserRole();
        
        if (!$userRole) {
            return false;
        }
        
        // Owner puede cancelar cualquier renta
        if ($userRole === 'owner') {
            return true;
        }
        
        // Solo admins del área pueden cancelar
        return self::isAreaAdmin($areaId);
    }
    
    // =====================================================
    // MÉTODOS PARA GESTIÓN DE MANTENIMIENTOS
    // =====================================================
    
    /**
     * Verificar si el usuario puede gestionar mantenimientos
     * Owner, Primary Admin, Admin pueden gestionar; Editor solo puede ver
     * @return bool
     */
    public static function canManageMaintenances(): bool
    {
        if (!isset($_SESSION['user_id'])) {
            return false;
        }
        
        // Owner siempre puede
        if (self::isOwner()) {
            return true;
        }
        
        // Verificar rol contextual en el área seleccionada
        $contextualRole = self::getUserRoleInSelectedArea();
        
        // Primary Admin, Admin pueden gestionar
        return in_array($contextualRole, ['primary_admin', 'admin']);
    }
    
    /**
     * Verificar si el usuario puede crear mantenimientos
     * @return bool
     */
    public static function canCreateMaintenances(): bool
    {
        return self::canManageMaintenances();
    }
    
    /**
     * Verificar si el usuario puede editar un mantenimiento específico
     * Owner puede editar cualquiera, Admin puede en su área, Editor solo los propios
     * @param string $areaId ID del área del mantenimiento
     * @param string $createdBy ID del usuario que creó el mantenimiento
     * @return bool
     */
    public static function canEditMaintenance(string $areaId, string $createdBy): bool
    {
        $userRole = $_SESSION['user_role'] ?? '';
        $userId = self::getUserId();
        
        if (!$userRole || !$userId) {
            return false;
        }
        
        // Owner puede editar cualquier mantenimiento
        if ($userRole === 'owner') {
            return true;
        }
        
        // Verificar acceso al área
        if (!self::requireAreaAccess($areaId)) {
            return false;
        }
        
        // Admin puede editar cualquier mantenimiento de su área
        if (self::isAreaAdmin($areaId)) {
            return true;
        }
        
        // Editor solo puede editar sus propios mantenimientos
        // (si allow_editor_maintenance está habilitado en settings)
        $settingsFile = ROOT_PATH . '/data/settings.json';
        $settings = file_exists($settingsFile) ? json_decode(file_get_contents($settingsFile), true) : [];
        $allowEditorMaintenance = $settings['allow_editor_maintenance'] ?? false;
        
        if ($allowEditorMaintenance && $userId === $createdBy) {
            return true;
        }
        
        return false;
    }
    
    /**
     * Verificar si el usuario puede eliminar adjuntos de mantenimiento
     * Solo Owner, Primary Admin y Admin pueden eliminar
     * @param string $areaId ID del área del mantenimiento
     * @return bool
     */
    public static function canDeleteAttachment(string $areaId): bool
    {
        $userRole = $_SESSION['user_role'] ?? '';
        
        if (!$userRole) {
            return false;
        }
        
        // Owner puede eliminar cualquier adjunto
        if ($userRole === 'owner') {
            return true;
        }
        
        // Verificar acceso al área
        if (!self::requireAreaAccess($areaId)) {
            return false;
        }
        
        // Admin puede eliminar adjuntos en su área
        return self::isAreaAdmin($areaId);
    }
    
    /**
     * Verificar si el usuario puede completar/cancelar mantenimientos
     * @param string $areaId ID del área del mantenimiento
     * @return bool
     */
    public static function canCloseMaintenances(string $areaId): bool
    {
        $userRole = $_SESSION['user_role'] ?? '';
        
        // Owner puede cerrar cualquier mantenimiento
        if ($userRole === 'owner') {
            return true;
        }
        
        // Solo admins del área pueden cerrar
        return self::isAreaAdmin($areaId);
    }
    
    // =====================================================
    // MÉTODOS PARA ROL DRIVER (CONDUCTOR)
    // =====================================================
    
    /**
     * Verificar si el usuario actual es un Driver
     * @return bool
     */
    public static function isDriver(): bool
    {
        return isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'driver';
    }
    
    /**
     * Verificar si el driver tiene acceso al vehículo especificado
     * @param string $vehicleId ID del vehículo
     * @return bool
     */
    public static function isDriverForVehicle(string $vehicleId): bool
    {
        if (!self::isDriver()) {
            return false;
        }
        
        $userId = self::getUserId();
        if (!$userId) {
            return false;
        }
        
        // Verificar que el vehículo está asignado a este conductor
        $vehicleManager = new VehicleManager();
        $vehicle = $vehicleManager->getById($vehicleId);
        
        return $vehicle && ($vehicle['assigned_driver_id'] ?? '') === $userId;
    }
    
    /**
     * Obtener el vehículo asignado al driver actual
     * @return array|null Datos del vehículo o null
     */
    public static function getDriverVehicle(): ?array
    {
        if (!self::isDriver()) {
            return null;
        }
        
        $userId = self::getUserId();
        if (!$userId) {
            return null;
        }
        
        $vehicleManager = new VehicleManager();
        $vehicles = $vehicleManager->getAll();
        
        foreach ($vehicles as $vehicle) {
            if (($vehicle['assigned_driver_id'] ?? '') === $userId) {
                return $vehicle;
            }
        }
        
        return null;
    }
    
    /**
     * Verificar si el driver puede crear una salida en su vehículo
     * @param string $vehicleId ID del vehículo
     * @return bool
     */
    public static function canDriverCheckout(string $vehicleId): bool
    {
        if (!self::isDriverForVehicle($vehicleId)) {
            return false;
        }
        
        $vehicleManager = new VehicleManager();
        $vehicle = $vehicleManager->getById($vehicleId);
        
        // Solo puede salir si el vehículo está disponible
        return $vehicle && $vehicle['status'] === 'available';
    }
    
    /**
     * Verificar si el driver puede registrar retorno de una salida
     * @param string $rentalId ID de la renta
     * @return bool
     */
    public static function canDriverCheckin(string $rentalId): bool
    {
        if (!self::isDriver()) {
            return false;
        }
        
        $userId = self::getUserId();
        $rentalManager = new RentalManager();
        $rental = $rentalManager->getById($rentalId);
        
        if (!$rental) {
            return false;
        }
        
        // El driver solo puede cerrar sus propias salidas activas
        return $rental['created_by'] === $userId && $rental['status'] === 'in_progress';
    }
    
    /**
     * Verificar acceso a la página de driver (driver-checkout.php)
     * Requiere ser driver o tener token QR válido
     * @param string|null $vehicleId ID del vehículo
     * @param string|null $qrToken Token del QR
     * @return bool
     */
    public static function canAccessDriverPage(?string $vehicleId = null, ?string $qrToken = null): bool
    {
        // Si es driver con vehículo asignado
        if (self::isDriver() && $vehicleId && self::isDriverForVehicle($vehicleId)) {
            return true;
        }
        
        // Si tiene token QR válido
        if ($vehicleId && $qrToken) {
            $vehicleManager = new VehicleManager();
            $vehicle = $vehicleManager->getById($vehicleId);
            
            if ($vehicle && ($vehicle['qr_token'] ?? '') === $qrToken) {
                return true;
            }
        }
        
        return false;
    }
}
