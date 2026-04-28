<?php
/**
 * api/users.php - API para gestión de usuarios
 * 
 * Jerarquía de Permisos:
 * - Owner: acceso total, puede crear Primary Admin, Admin, Editor
 * - Primary Admin: puede crear Admin y Editor en sus áreas
 * - Admin: puede crear solo Editor en sus áreas
 * - Editor: NO puede acceder a gestión de usuarios
 * 
 * Endpoints:
 * - GET:  ?action=list          → Listar usuarios (según rol contextual)
 * - GET:  ?action=get&id=xxx    → Obtener usuario específico
 * - POST: action=create         → Crear usuario (según permisos)
 * - POST: action=update         → Actualizar usuario (según permisos o propio perfil)
 * - POST: action=delete         → Desactivar usuario (Owner o según permisos)
 * - POST: action=activate       → Reactivar usuario (Owner o según permisos)
 * - POST: action=change_password → Cambiar contraseña (según permisos o propio)
 * - POST: action=upload_image   → Subir imagen de perfil
 * - POST: action=remove_image   → Remover imagen de perfil
 * - GET:  ?action=me            → Obtener datos del usuario actual
 */

require_once __DIR__ . '/../config.php';

// Verificar autenticación
Middleware::apiRequireAuth();

$authManager = new AuthManager();
$auditManager = new AuditManager();

// Determinar método y acción
$method = $_SERVER['REQUEST_METHOD'];
$input = [];

if ($method === 'POST') {
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    
    if (strpos($contentType, 'application/json') !== false) {
        $input = json_decode(file_get_contents('php://input'), true) ?? [];
    } else {
        $input = $_POST;
    }
}

$action = $input['action'] ?? $_GET['action'] ?? '';

switch ($action) {
    // ==========================================
    // OBTENER USUARIO ACTUAL (ME)
    // ==========================================
    case 'me':
        $userId = $_SESSION['user_id'];
        $user = $authManager->getUserById($userId);
        
        if (!$user) {
            jsonResponse(['success' => false, 'message' => 'Usuario no encontrado'], 404);
        }
        
        // Remover contraseña
        unset($user['password']);
        
        // Agregar áreas asignadas (incluir primary_admins)
        $areaManager = new AreaManager();
        $allAreas = $areaManager->getAll();
        $userAreas = [];
        
        foreach ($allAreas as $area) {
            if (in_array($userId, $area['primary_admins'] ?? [])) {
                $userAreas[] = ['id' => $area['id'], 'name' => $area['name'], 'role' => 'primary_admin'];
            } elseif (in_array($userId, $area['admins'] ?? [])) {
                $userAreas[] = ['id' => $area['id'], 'name' => $area['name'], 'role' => 'admin'];
            } elseif (in_array($userId, $area['editors'] ?? [])) {
                $userAreas[] = ['id' => $area['id'], 'name' => $area['name'], 'role' => 'editor'];
            }
        }
        
        $user['assigned_areas'] = $userAreas;
        
        jsonResponse([
            'success' => true,
            'user' => $user
        ]);
        break;
    
    // ==========================================
    // LISTAR USUARIOS (según rol contextual)
    // ==========================================
    case 'list':
        $isOwner = Middleware::isOwner();
        $canManageUsers = Middleware::canManageUsers();
        $contextualRole = Middleware::getUserRoleInSelectedArea();
        
        // Filtro por rol específico (ej: ?role=driver)
        $roleFilter = $_GET['role'] ?? '';
        
        // Editor NO puede listar usuarios (excepto filtro por conductor para asignación de vehículos)
        if (!$canManageUsers && $roleFilter !== 'driver') {
            jsonResponse(['success' => false, 'message' => 'No tienes permiso para listar usuarios'], 403);
        }
        
        $includeInactive = isset($_GET['include_inactive']) && $_GET['include_inactive'] === '1';
        
        $users = $authManager->getAllUsers($includeInactive);
        
        // Aplicar filtro por rol si se especifica
        if (!empty($roleFilter)) {
            $users = array_filter($users, function($user) use ($roleFilter) {
                return ($user['role'] ?? '') === $roleFilter;
            });
            $users = array_values($users);
        }
        
        // Remover contraseñas y agregar info de áreas
        $areaManager = new AreaManager();
        $allAreas = $areaManager->getAll();
        $selectedAreaId = $_SESSION['selected_area_id'] ?? null;
        
        // Filtrar usuarios según rol contextual (excepto si hay filtro por rol)
        if (!$isOwner && $selectedAreaId && empty($roleFilter)) {
            $area = $areaManager->getById($selectedAreaId);
            $filteredUsers = [];
            
            foreach ($users as $user) {
                // Nunca mostrar owners a no-owners
                if ($user['role'] === 'owner') {
                    continue;
                }
                
                if ($contextualRole === 'admin') {
                    // Admin solo puede ver Editors de su área
                    if ($area && in_array($user['id'], $area['editors'] ?? [])) {
                        $filteredUsers[] = $user;
                    }
                } else if ($contextualRole === 'primary_admin') {
                    // Primary Admin puede ver Admin y Editor de su área
                    if ($area && (
                        in_array($user['id'], $area['admins'] ?? []) ||
                        in_array($user['id'], $area['editors'] ?? [])
                    )) {
                        $filteredUsers[] = $user;
                    }
                }
            }
            $users = $filteredUsers;
        }
        
        // Para conductores, agregar información del vehículo asignado
        $vehicleManager = null;
        if ($roleFilter === 'driver') {
            $vehicleManager = new VehicleManager();
        }
        
        foreach ($users as &$user) {
            unset($user['password']);
            
            // Agregar áreas asignadas (incluir primary_admins)
            $userAreas = [];
            foreach ($allAreas as $area) {
                if (in_array($user['id'], $area['primary_admins'] ?? [])) {
                    $userAreas[] = ['id' => $area['id'], 'name' => $area['name'], 'role' => 'primary_admin'];
                } elseif (in_array($user['id'], $area['admins'] ?? [])) {
                    $userAreas[] = ['id' => $area['id'], 'name' => $area['name'], 'role' => 'admin'];
                } elseif (in_array($user['id'], $area['editors'] ?? [])) {
                    $userAreas[] = ['id' => $area['id'], 'name' => $area['name'], 'role' => 'editor'];
                }
            }
            $user['assigned_areas'] = $userAreas;
            
            // Agregar vehículo asignado si es conductor
            if ($roleFilter === 'driver' && $vehicleManager) {
                $assignedVehicle = $vehicleManager->getVehicleByDriver($user['id']);
                $user['assigned_vehicle_id'] = $assignedVehicle ? $assignedVehicle['id'] : null;
                $user['assigned_vehicle'] = $assignedVehicle ? [
                    'id' => $assignedVehicle['id'],
                    'plate' => $assignedVehicle['plate'],
                    'brand' => $assignedVehicle['brand'],
                    'model' => $assignedVehicle['model']
                ] : null;
            }
        }
        
        jsonResponse([
            'success' => true,
            'users' => array_values($users),
            'total' => count($users)
        ]);
        break;
    
    // ==========================================
    // OBTENER USUARIO ESPECÍFICO
    // ==========================================
    case 'get':
        $userId = $_GET['id'] ?? $input['id'] ?? '';
        
        if (empty($userId)) {
            jsonResponse(['success' => false, 'message' => 'ID de usuario requerido'], 400);
        }
        
        // Owner puede ver cualquier usuario, Primary Admin puede ver usuarios de sus áreas
        // Usuarios pueden ver su propio perfil
        $isOwner = Middleware::isOwner();
        $isSelf = $userId === $_SESSION['user_id'];
        $canView = $isOwner || $isSelf;
        
        if (!$canView && Middleware::canCreateUsers()) {
            // Verificar si el usuario está en alguna de las áreas del Primary Admin
            $primaryAdminAreas = Middleware::getAreasForUserCreation();
            $primaryAdminAreaIds = array_column($primaryAdminAreas, 'id');
            $areaManager = new AreaManager();
            
            foreach ($primaryAdminAreaIds as $areaId) {
                $area = $areaManager->getById($areaId);
                if ($area && (
                    in_array($userId, $area['primary_admins'] ?? []) ||
                    in_array($userId, $area['admins'] ?? []) ||
                    in_array($userId, $area['editors'] ?? [])
                )) {
                    $canView = true;
                    break;
                }
            }
        }
        
        if (!$canView) {
            jsonResponse(['success' => false, 'message' => 'No tienes permiso para ver este usuario'], 403);
        }
        
        $user = $authManager->getUserById($userId);
        
        if (!$user) {
            jsonResponse(['success' => false, 'message' => 'Usuario no encontrado'], 404);
        }
        
        // Primary Admin no puede ver datos de owners
        if (!$isOwner && $user['role'] === 'owner') {
            jsonResponse(['success' => false, 'message' => 'No tienes permiso para ver este usuario'], 403);
        }
        
        // Remover contraseña
        unset($user['password']);
        
        // Agregar áreas asignadas (incluir primary_admins)
        if (!isset($areaManager)) {
            $areaManager = new AreaManager();
        }
        $allAreas = $areaManager->getAll();
        $userAreas = [];
        
        foreach ($allAreas as $area) {
            if (in_array($userId, $area['primary_admins'] ?? [])) {
                $userAreas[] = ['id' => $area['id'], 'name' => $area['name'], 'role' => 'primary_admin', 'color' => $area['color'] ?? '#6c757d'];
            } elseif (in_array($userId, $area['admins'] ?? [])) {
                $userAreas[] = ['id' => $area['id'], 'name' => $area['name'], 'role' => 'admin', 'color' => $area['color'] ?? '#6c757d'];
            } elseif (in_array($userId, $area['editors'] ?? [])) {
                $userAreas[] = ['id' => $area['id'], 'name' => $area['name'], 'role' => 'editor', 'color' => $area['color'] ?? '#6c757d'];
            }
        }
        $user['assigned_areas'] = $userAreas;
        
        jsonResponse([
            'success' => true,
            'user' => $user
        ]);
        break;
    
    // ==========================================
    // CREAR USUARIO (según rol contextual)
    // ==========================================
    case 'create':
        $isOwner = Middleware::isOwner();
        $canCreateUsers = Middleware::canCreateUsers();
        $contextualRole = Middleware::getUserRoleInSelectedArea();
        $allowedRoles = Middleware::getAllowedRolesToCreate();
        
        // Editor NO puede crear usuarios
        if (!$canCreateUsers || empty($allowedRoles)) {
            jsonResponse(['success' => false, 'message' => 'No tienes permiso para crear usuarios'], 403);
        }
        
        // Validar CSRF
        $csrfToken = $input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!validateCsrfToken($csrfToken)) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        // Validar datos requeridos
        $username = trim($input['username'] ?? '');
        $email = trim($input['email'] ?? '');
        $password = $input['password'] ?? '';
        $role = $input['role'] ?? '';
        // Convertir 'none' a vacío (rol base ninguno)
        if ($role === 'none') {
            $role = '';
        }
        $fullName = trim($input['full_name'] ?? '');
        $phone = trim($input['phone'] ?? '');
        
        // Validaciones
        $errors = [];
        
        if (empty($username) || strlen($username) < 3) {
            $errors[] = 'El nombre de usuario debe tener al menos 3 caracteres';
        }
        
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
            $errors[] = 'El nombre de usuario solo puede contener letras, números y guiones bajos';
        }
        
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Email inválido';
        }
        
        if (empty($password) || strlen($password) < 6) {
            $errors[] = 'La contraseña debe tener al menos 6 caracteres';
        }
        
        // Validar rol base (vacío, driver, owner son válidos)
        // Los roles contextuales (primary_admin, admin, editor) se asignan por área
        $validBaseRoles = ['', 'driver', 'owner'];
        if (!empty($role) && !in_array($role, $validBaseRoles)) {
            // Si no es un rol base, verificar si puede crear ese rol contextual
            if (!in_array($role, $allowedRoles)) {
                $roleLabels = [
                    'primary_admin' => 'Admin Principal',
                    'admin' => 'Administrador', 
                    'editor' => 'Editor',
                    'driver' => 'Conductor'
                ];
                $allowedLabels = array_map(fn($r) => $roleLabels[$r] ?? $r, $allowedRoles);
                $errors[] = 'Solo puedes crear usuarios con rol: ' . implode(', ', $allowedLabels);
            }
        }
        
        // Solo owner puede crear otros owners
        if ($role === 'owner' && !Middleware::isOwner()) {
            $errors[] = 'Solo el propietario puede crear otros propietarios';
        }
        
        // Verificar que username y email no existan
        if ($authManager->getUserByUsername($username)) {
            $errors[] = 'El nombre de usuario ya está en uso';
        }
        
        $existingUsers = $authManager->getAllUsers(true);
        foreach ($existingUsers as $existingUser) {
            if (strtolower($existingUser['email']) === strtolower($email)) {
                $errors[] = 'El email ya está registrado';
                break;
            }
        }
        
        if (!empty($errors)) {
            jsonResponse(['success' => false, 'message' => implode('. ', $errors)], 400);
        }
        
        // Crear usuario
        $userData = [
            'username' => strtolower($username),
            'email' => strtolower($email),
            'password' => $password,
            'role' => $role,
            'full_name' => $fullName,
            'phone' => $phone,
            'profile_image' => null,
            'active' => true
        ];
        
        $result = $authManager->createUser($userData);
        
        if ($result['success']) {
            // Remover contraseña de la respuesta
            unset($result['user']['password']);
            
            // Procesar asignaciones de áreas
            $areaAssignments = $input['area_assignments'] ?? [];
            $areaManager = new AreaManager();
            $newUserId = $result['user']['id'];
            
            // Si no es Owner, obtener áreas permitidas para asignación
            $allowedAreaIds = [];
            if (!$isOwner) {
                $allowedAreas = Middleware::getAreasForUserCreation();
                $allowedAreaIds = array_column($allowedAreas, 'id');
                
                // Si no hay asignaciones enviadas, asignar automáticamente al área actual
                if (empty($areaAssignments) && !empty($allowedAreaIds)) {
                    $selectedAreaId = $_SESSION['selected_area_id'] ?? null;
                    if ($selectedAreaId && in_array($selectedAreaId, $allowedAreaIds)) {
                        $areaAssignments = [
                            ['area_id' => $selectedAreaId, 'role' => $role]
                        ];
                    }
                }
            }
            
            if (!empty($areaAssignments)) {
                foreach ($areaAssignments as $assignment) {
                    $areaId = $assignment['area_id'] ?? '';
                    $areaRole = $assignment['role'] ?? 'editor';
                    
                    if (!empty($areaId)) {
                        // Validar que solo asigne a áreas permitidas
                        if (!$isOwner && !in_array($areaId, $allowedAreaIds)) {
                            continue; // Saltar áreas no permitidas
                        }
                        
                        // Validar rol según quien crea
                        // Admin solo puede crear Editor
                        if ($contextualRole === 'admin' && $areaRole !== 'editor') {
                            $areaRole = 'editor';
                        }
                        // Primary Admin no puede asignar primary_admin
                        if ($contextualRole === 'primary_admin' && $areaRole === 'primary_admin') {
                            $areaRole = 'admin';
                        }
                        
                        switch ($areaRole) {
                            case 'primary_admin':
                                $areaManager->addPrimaryAdmin($areaId, $newUserId);
                                break;
                            case 'admin':
                                $areaManager->addAdmin($areaId, $newUserId);
                                break;
                            case 'editor':
                            default:
                                $areaManager->addEditor($areaId, $newUserId);
                                break;
                        }
                    }
                }
            }
            
            jsonResponse([
                'success' => true,
                'message' => 'Usuario creado exitosamente',
                'user' => $result['user']
            ]);
        } else {
            jsonResponse(['success' => false, 'message' => $result['message']], 400);
        }
        break;
    
    // ==========================================
    // ACTUALIZAR USUARIO
    // ==========================================
    case 'update':
        // Validar CSRF
        $csrfToken = $input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!validateCsrfToken($csrfToken)) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        $userId = $input['id'] ?? '';
        if (empty($userId)) {
            jsonResponse(['success' => false, 'message' => 'ID de usuario requerido'], 400);
        }
        
        // Owner puede editar cualquier usuario
        // Primary Admin puede editar usuarios de sus áreas (excepto owners)
        // Usuarios pueden editar su propio perfil
        $isOwner = Middleware::isOwner();
        $isSelf = $userId === $_SESSION['user_id'];
        $canEdit = $isOwner || $isSelf;
        $isPrimaryAdmin = false;
        
        if (!$canEdit && Middleware::canCreateUsers()) {
            // Verificar si el usuario está en alguna de las áreas del Primary Admin
            $primaryAdminAreas = Middleware::getAreasForUserCreation();
            $primaryAdminAreaIds = array_column($primaryAdminAreas, 'id');
            $areaManager = new AreaManager();
            
            foreach ($primaryAdminAreaIds as $areaId) {
                $area = $areaManager->getById($areaId);
                if ($area && (
                    in_array($userId, $area['primary_admins'] ?? []) ||
                    in_array($userId, $area['admins'] ?? []) ||
                    in_array($userId, $area['editors'] ?? [])
                )) {
                    $canEdit = true;
                    $isPrimaryAdmin = true;
                    break;
                }
            }
        }
        
        if (!$canEdit) {
            jsonResponse(['success' => false, 'message' => 'No tienes permiso para editar este usuario'], 403);
        }
        
        $user = $authManager->getUserById($userId);
        if (!$user) {
            jsonResponse(['success' => false, 'message' => 'Usuario no encontrado'], 404);
        }
        
        // Primary Admin no puede editar owners
        if ($isPrimaryAdmin && $user['role'] === 'owner') {
            jsonResponse(['success' => false, 'message' => 'No tienes permiso para editar este usuario'], 403);
        }
        
        // Preparar datos de actualización
        $updateData = [];
        $errors = [];
        
        // Full name
        if (isset($input['full_name'])) {
            $updateData['full_name'] = trim($input['full_name']);
        }
        
        // Phone
        if (isset($input['phone'])) {
            $updateData['phone'] = trim($input['phone']);
        }
        
        // Email - verificar que no exista
        if (isset($input['email']) && $input['email'] !== $user['email']) {
            $newEmail = strtolower(trim($input['email']));
            
            if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Email inválido';
            } else {
                $existingUsers = $authManager->getAllUsers(true);
                foreach ($existingUsers as $existingUser) {
                    if ($existingUser['id'] !== $userId && strtolower($existingUser['email']) === $newEmail) {
                        $errors[] = 'El email ya está registrado';
                        break;
                    }
                }
                if (empty($errors)) {
                    $updateData['email'] = $newEmail;
                }
            }
        }
        
        // Username - solo Owner puede cambiar (verificar que no exista)
        if ($isOwner && isset($input['username']) && $input['username'] !== $user['username']) {
            $newUsername = strtolower(trim($input['username']));
            
            if (strlen($newUsername) < 3) {
                $errors[] = 'El nombre de usuario debe tener al menos 3 caracteres';
            } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $newUsername)) {
                $errors[] = 'El nombre de usuario solo puede contener letras, números y guiones bajos';
            } elseif ($authManager->getUserByUsername($newUsername)) {
                $errors[] = 'El nombre de usuario ya está en uso';
            } else {
                $updateData['username'] = $newUsername;
            }
        }
        
        // Role - solo Owner puede cambiar roles base y no puede cambiar el rol del único Owner
        if ($isOwner && isset($input['role'])) {
            $newRole = $input['role'];
            // Convertir 'none' a vacío
            if ($newRole === 'none') {
                $newRole = '';
            }
            
            if ($newRole !== ($user['role'] ?? '')) {
                // No permitir cambiar el rol del usuario Owner principal
                if ($user['role'] === 'owner') {
                    $errors[] = 'No se puede cambiar el rol del usuario Owner';
                } else {
                    // Roles base válidos: vacío (ninguno), driver, owner
                    $validBaseRoles = ['', 'driver', 'owner'];
                    if (!in_array($newRole, $validBaseRoles)) {
                        $errors[] = 'Rol base inválido. Use: Ninguno, Conductor u Owner';
                    } else {
                        $updateData['role'] = $newRole;
                    }
                }
            }
        }
        
        // Active - solo Owner puede cambiar
        if ($isOwner && isset($input['active']) && !$isSelf) {
            // No permitir desactivar el Owner principal
            if ($user['role'] === 'owner') {
                $errors[] = 'No se puede desactivar el usuario Owner';
            } else {
                $updateData['active'] = (bool)$input['active'];
            }
        }

        // Cambio de contraseña dentro del modal de edición (solo Owner)
        $passwordChangedByOwner = false;
        $newPassword = trim((string)($input['new_password'] ?? ''));
        $confirmPassword = trim((string)($input['confirm_password'] ?? ''));
        $hasPasswordRequest = ($newPassword !== '' || $confirmPassword !== '');

        if ($hasPasswordRequest) {
            if (!$isOwner) {
                $errors[] = 'Solo Owner puede cambiar la contraseña desde edición de usuario';
            } elseif (strlen($newPassword) < 6) {
                $errors[] = 'La nueva contraseña debe tener al menos 6 caracteres';
            } elseif ($newPassword !== $confirmPassword) {
                $errors[] = 'Las contraseñas no coinciden';
            } else {
                $updateData['password'] = $newPassword;
                $passwordChangedByOwner = true;
            }
        }
        
        if (!empty($errors)) {
            jsonResponse(['success' => false, 'message' => implode('. ', $errors)], 400);
        }
        
        // Procesar asignaciones de áreas (Owner o Primary Admin, excepto si el usuario es Owner)
        $areaAssignments = $input['area_assignments'] ?? null;
        $areasUpdated = false;
        
        if ($areaAssignments !== null && $user['role'] !== 'owner' && ($isOwner || $isPrimaryAdmin)) {
            if (!isset($areaManager)) {
                $areaManager = new AreaManager();
            }
            
            // Si es Primary Admin, obtener áreas permitidas
            $allowedAreaIds = [];
            if ($isPrimaryAdmin && !$isOwner) {
                if (!isset($primaryAdminAreaIds)) {
                    $primaryAdminAreas = Middleware::getAreasForUserCreation();
                    $primaryAdminAreaIds = array_column($primaryAdminAreas, 'id');
                }
                $allowedAreaIds = $primaryAdminAreaIds;
            }
            
            if ($isOwner) {
                // Owner: eliminar de todas las áreas y reasignar
                $areaManager->removeUserFromAllAreas($userId);
            } else {
                // Primary Admin: solo eliminar de sus áreas
                foreach ($allowedAreaIds as $areaId) {
                    $areaManager->removeUserFromArea($areaId, $userId);
                }
            }
            
            // Agregar las nuevas asignaciones
            foreach ($areaAssignments as $assignment) {
                $areaId = $assignment['area_id'] ?? '';
                $areaRole = $assignment['role'] ?? 'editor';
                
                if (!empty($areaId)) {
                    // Validar que Primary Admin solo asigne a sus áreas
                    if (!$isOwner && !in_array($areaId, $allowedAreaIds)) {
                        continue; // Saltar áreas no permitidas
                    }
                    
                    // Primary Admin no puede asignar primary_admin
                    if (!$isOwner && $areaRole === 'primary_admin') {
                        $areaRole = 'admin'; // Degradar a admin
                    }
                    
                    switch ($areaRole) {
                        case 'primary_admin':
                            $areaManager->addPrimaryAdmin($areaId, $userId);
                            break;
                        case 'admin':
                            $areaManager->addAdmin($areaId, $userId);
                            break;
                        case 'editor':
                        default:
                            $areaManager->addEditor($areaId, $userId);
                            break;
                    }
                }
            }
            
            $areasUpdated = true;
        }
        
        // Si solo se actualizaron áreas y no hay otros datos
        if (empty($updateData) && !$areasUpdated) {
            jsonResponse(['success' => false, 'message' => 'No hay datos para actualizar'], 400);
        }
        
        // Si hay datos para actualizar en el usuario
        if (!empty($updateData)) {
            $result = $authManager->updateUser($userId, $updateData);
            
            if (!$result['success']) {
                jsonResponse(['success' => false, 'message' => $result['message']], 400);
            }
        }
        
        $updatedUser = $authManager->getUserById($userId);
        unset($updatedUser['password']);
        
        // Agregar áreas asignadas a la respuesta
        $areaManager = $areaManager ?? new AreaManager();
        $allAreas = $areaManager->getAll();
        $userAreas = [];
        
        foreach ($allAreas as $area) {
            if (in_array($userId, $area['primary_admins'] ?? [])) {
                $userAreas[] = ['id' => $area['id'], 'name' => $area['name'], 'role' => 'primary_admin'];
            } elseif (in_array($userId, $area['admins'] ?? [])) {
                $userAreas[] = ['id' => $area['id'], 'name' => $area['name'], 'role' => 'admin'];
            } elseif (in_array($userId, $area['editors'] ?? [])) {
                $userAreas[] = ['id' => $area['id'], 'name' => $area['name'], 'role' => 'editor'];
            }
        }
        $updatedUser['assigned_areas'] = $userAreas;
        
        // Actualizar datos de sesión si es el usuario actual
        if ($isSelf) {
            if (isset($updateData['full_name'])) {
                $_SESSION['full_name'] = $updateData['full_name'];
            }
            if (isset($updateData['email'])) {
                $_SESSION['email'] = $updateData['email'];
            }
        }

        if ($passwordChangedByOwner) {
            $auditManager->log(
                AuditManager::OPERATION_USER_UPDATE,
                $_SESSION['user_id'],
                [
                    'event' => 'owner_password_reset',
                    'source' => $input['password_change_source'] ?? 'edit_user',
                    'changed_user_id' => $userId,
                    'changed_username' => $updatedUser['username'] ?? ($user['username'] ?? ''),
                    'owner_user_id' => $_SESSION['user_id'],
                    'owner_username' => $_SESSION['username'] ?? ''
                ],
                $userId
            );
        }
        
        jsonResponse([
            'success' => true,
            'message' => 'Usuario actualizado exitosamente',
            'user' => $updatedUser
        ]);
        break;
    
    // ==========================================
    // DESACTIVAR USUARIO (solo Owner)
    // ==========================================
    case 'delete':
        Middleware::apiRequireRole('owner');
        
        // Validar CSRF
        $csrfToken = $input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!validateCsrfToken($csrfToken)) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        $userId = $input['id'] ?? '';
        if (empty($userId)) {
            jsonResponse(['success' => false, 'message' => 'ID de usuario requerido'], 400);
        }
        
        // No permitir eliminar el usuario actual
        if ($userId === $_SESSION['user_id']) {
            jsonResponse(['success' => false, 'message' => 'No puedes eliminar tu propio usuario'], 400);
        }
        
        $user = $authManager->getUserById($userId);
        if (!$user) {
            jsonResponse(['success' => false, 'message' => 'Usuario no encontrado'], 404);
        }
        
        // No permitir eliminar el Owner
        if ($user['role'] === 'owner') {
            jsonResponse(['success' => false, 'message' => 'No se puede eliminar el usuario Owner'], 400);
        }
        
        // Usar soft delete (desactivar) por defecto
        $permanent = isset($input['permanent']) && $input['permanent'] === true;
        
        if ($permanent) {
            // Eliminar imagen de perfil si existe
            if (!empty($user['profile_image']) && file_exists(ROOT_PATH . '/' . $user['profile_image'])) {
                @unlink(ROOT_PATH . '/' . $user['profile_image']);
            }
            
            // Eliminar de todas las áreas (incluir primary_admins)
            $areaManager = new AreaManager();
            $areaManager->removeUserFromAllAreas($userId);
            
            $result = $authManager->deleteUser($userId, true);
        } else {
            $result = $authManager->deleteUser($userId, false);
        }
        
        if ($result['success']) {
            jsonResponse([
                'success' => true,
                'message' => $permanent ? 'Usuario eliminado permanentemente' : 'Usuario desactivado exitosamente'
            ]);
        } else {
            jsonResponse(['success' => false, 'message' => $result['message']], 400);
        }
        break;
    
    // ==========================================
    // REACTIVAR USUARIO (solo Owner)
    // ==========================================
    case 'activate':
        Middleware::apiRequireRole('owner');
        
        // Validar CSRF
        $csrfToken = $input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!validateCsrfToken($csrfToken)) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        $userId = $input['id'] ?? '';
        if (empty($userId)) {
            jsonResponse(['success' => false, 'message' => 'ID de usuario requerido'], 400);
        }
        
        $user = $authManager->getUserById($userId);
        if (!$user) {
            jsonResponse(['success' => false, 'message' => 'Usuario no encontrado'], 404);
        }
        
        $result = $authManager->updateUser($userId, ['active' => true]);
        
        if ($result['success']) {
            jsonResponse([
                'success' => true,
                'message' => 'Usuario reactivado exitosamente'
            ]);
        } else {
            jsonResponse(['success' => false, 'message' => $result['message']], 400);
        }
        break;
    
    // ==========================================
    // CAMBIAR CONTRASEÑA
    // ==========================================
    case 'change_password':
        // Validar CSRF
        $csrfToken = $input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!validateCsrfToken($csrfToken)) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        $userId = $input['id'] ?? $_SESSION['user_id'];
        
        // Solo Owner puede cambiar contraseña de otros usuarios
        $isOwner = Middleware::isOwner();
        $isSelf = $userId === $_SESSION['user_id'];
        
        if (!$isOwner && !$isSelf) {
            jsonResponse(['success' => false, 'message' => 'No tienes permiso para cambiar esta contraseña'], 403);
        }
        
        $user = $authManager->getUserById($userId);
        if (!$user) {
            jsonResponse(['success' => false, 'message' => 'Usuario no encontrado'], 404);
        }
        
        $currentPassword = $input['current_password'] ?? '';
        $newPassword = $input['new_password'] ?? '';
        $confirmPassword = $input['confirm_password'] ?? '';
        
        // Si es el propio usuario, validar contraseña actual
        if ($isSelf && !$isOwner) {
            if (empty($currentPassword) || !$authManager->verifyPassword($userId, $currentPassword)) {
                jsonResponse(['success' => false, 'message' => 'La contraseña actual es incorrecta'], 400);
            }
        }
        
        // Validar nueva contraseña
        if (empty($newPassword) || strlen($newPassword) < 6) {
            jsonResponse(['success' => false, 'message' => 'La nueva contraseña debe tener al menos 6 caracteres'], 400);
        }
        
        if ($newPassword !== $confirmPassword) {
            jsonResponse(['success' => false, 'message' => 'Las contraseñas no coinciden'], 400);
        }
        
        $result = $authManager->changePassword($userId, $newPassword);
        
        if ($result['success']) {
            // Auditoría para trazabilidad cuando Owner da soporte a otro usuario
            if ($isOwner && !$isSelf) {
                $auditManager->log(
                    AuditManager::OPERATION_USER_UPDATE,
                    $_SESSION['user_id'],
                    [
                        'event' => 'owner_password_reset',
                        'source' => $input['password_change_source'] ?? 'password_modal',
                        'changed_user_id' => $userId,
                        'changed_username' => $user['username'] ?? '',
                        'owner_user_id' => $_SESSION['user_id'],
                        'owner_username' => $_SESSION['username'] ?? ''
                    ],
                    $userId
                );
            }

            jsonResponse([
                'success' => true,
                'message' => 'Contraseña actualizada exitosamente'
            ]);
        } else {
            jsonResponse(['success' => false, 'message' => $result['message']], 400);
        }
        break;
    
    // ==========================================
    // SUBIR IMAGEN DE PERFIL
    // ==========================================
    case 'upload_image':
        // Validar CSRF
        $csrfToken = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!validateCsrfToken($csrfToken)) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        $userId = $_POST['id'] ?? $_SESSION['user_id'];
        
        // Solo Owner puede subir imagen de otros usuarios
        $isOwner = Middleware::isOwner();
        $isSelf = $userId === $_SESSION['user_id'];
        
        if (!$isOwner && !$isSelf) {
            jsonResponse(['success' => false, 'message' => 'No tienes permiso para cambiar esta imagen'], 403);
        }
        
        $user = $authManager->getUserById($userId);
        if (!$user) {
            jsonResponse(['success' => false, 'message' => 'Usuario no encontrado'], 404);
        }
        
        // Verificar que se subió un archivo
        if (!isset($_FILES['profile_image']) || $_FILES['profile_image']['error'] !== UPLOAD_ERR_OK) {
            $uploadErrors = [
                UPLOAD_ERR_INI_SIZE => 'El archivo excede el tamaño máximo permitido por el servidor',
                UPLOAD_ERR_FORM_SIZE => 'El archivo excede el tamaño máximo permitido',
                UPLOAD_ERR_PARTIAL => 'El archivo se subió parcialmente',
                UPLOAD_ERR_NO_FILE => 'No se seleccionó ningún archivo',
                UPLOAD_ERR_NO_TMP_DIR => 'Error del servidor: falta carpeta temporal',
                UPLOAD_ERR_CANT_WRITE => 'Error del servidor: no se puede escribir',
                UPLOAD_ERR_EXTENSION => 'Una extensión de PHP detuvo la subida'
            ];
            $error = $uploadErrors[$_FILES['profile_image']['error'] ?? 0] ?? 'Error desconocido al subir archivo';
            jsonResponse(['success' => false, 'message' => $error], 400);
        }
        
        // Validar tipo de archivo
        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $fileType = mime_content_type($_FILES['profile_image']['tmp_name']);
        
        if (!in_array($fileType, $allowedTypes)) {
            jsonResponse(['success' => false, 'message' => 'Tipo de archivo no permitido. Usa JPG, PNG, GIF o WebP'], 400);
        }
        
        // Validar tamaño (máx 2MB)
        $maxSize = 2 * 1024 * 1024;
        if ($_FILES['profile_image']['size'] > $maxSize) {
            jsonResponse(['success' => false, 'message' => 'El archivo no debe superar 2MB'], 400);
        }
        
        // Crear directorio si no existe
        $uploadDir = ROOT_PATH . '/uploads/profiles/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        // Eliminar imagen anterior si existe
        if (!empty($user['profile_image']) && file_exists(ROOT_PATH . '/' . $user['profile_image'])) {
            @unlink(ROOT_PATH . '/' . $user['profile_image']);
        }
        
        // Generar nombre de archivo
        $extension = strtolower(pathinfo($_FILES['profile_image']['name'], PATHINFO_EXTENSION));
        $filename = $userId . '.' . $extension;
        $destination = $uploadDir . $filename;
        $relativePath = 'uploads/profiles/' . $filename;
        
        // Mover archivo
        if (move_uploaded_file($_FILES['profile_image']['tmp_name'], $destination)) {
            // Actualizar usuario con la ruta de la imagen
            $result = $authManager->updateUser($userId, ['profile_image' => $relativePath]);
            
            if ($result['success']) {
                // Actualizar sesión si es el usuario actual
                if ($isSelf) {
                    $_SESSION['profile_image'] = $relativePath;
                }
                
                jsonResponse([
                    'success' => true,
                    'message' => 'Imagen de perfil subida exitosamente',
                    'profile_image' => $relativePath,
                    'profile_image_url' => BASE_URL . '/' . $relativePath . '?t=' . time()
                ]);
            } else {
                // Si falla la actualización, eliminar el archivo
                @unlink($destination);
                jsonResponse(['success' => false, 'message' => 'Error al actualizar el usuario'], 500);
            }
        } else {
            jsonResponse(['success' => false, 'message' => 'Error al guardar el archivo'], 500);
        }
        break;
    
    // ==========================================
    // REMOVER IMAGEN DE PERFIL
    // ==========================================
    case 'remove_image':
        // Validar CSRF
        $csrfToken = $input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!validateCsrfToken($csrfToken)) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        $userId = $input['id'] ?? $_SESSION['user_id'];
        
        // Solo Owner puede remover imagen de otros usuarios
        $isOwner = Middleware::isOwner();
        $isSelf = $userId === $_SESSION['user_id'];
        
        if (!$isOwner && !$isSelf) {
            jsonResponse(['success' => false, 'message' => 'No tienes permiso para cambiar esta imagen'], 403);
        }
        
        $user = $authManager->getUserById($userId);
        if (!$user) {
            jsonResponse(['success' => false, 'message' => 'Usuario no encontrado'], 404);
        }
        
        // Eliminar archivo si existe
        if (!empty($user['profile_image']) && file_exists(ROOT_PATH . '/' . $user['profile_image'])) {
            @unlink(ROOT_PATH . '/' . $user['profile_image']);
        }
        
        // Actualizar usuario
        $result = $authManager->updateUser($userId, ['profile_image' => null]);
        
        if ($result['success']) {
            // Actualizar sesión si es el usuario actual
            if ($isSelf) {
                $_SESSION['profile_image'] = null;
            }
            
            jsonResponse([
                'success' => true,
                'message' => 'Imagen de perfil eliminada exitosamente'
            ]);
        } else {
            jsonResponse(['success' => false, 'message' => 'Error al actualizar el usuario'], 500);
        }
        break;
    
    // ==========================================
    // OBTENER USUARIOS DISPONIBLES PARA ÁREA
    // (usuarios no asignados al área especificada)
    // ==========================================
    case 'available_for_area':
        $canManageUsers = Middleware::canManageUsers();
        
        if (!$canManageUsers) {
            jsonResponse(['success' => false, 'message' => 'No tienes permiso para gestionar usuarios'], 403);
        }
        
        $areaId = $_GET['area_id'] ?? '';
        if (empty($areaId)) {
            jsonResponse(['success' => false, 'message' => 'ID de área requerido'], 400);
        }
        
        $areaManager = new AreaManager();
        $area = $areaManager->getById($areaId);
        
        if (!$area) {
            jsonResponse(['success' => false, 'message' => 'Área no encontrada'], 404);
        }
        
        $isOwner = Middleware::isOwner();
        $contextualRole = Middleware::getUserRoleInSelectedArea();
        
        // Verificar que el usuario tiene acceso a esta área
        if (!$isOwner) {
            $userAreasForCreation = Middleware::getAreasForUserCreation();
            $allowedAreaIds = array_column($userAreasForCreation, 'id');
            
            if (!in_array($areaId, $allowedAreaIds)) {
                jsonResponse(['success' => false, 'message' => 'No tienes permiso para gestionar esta área'], 403);
            }
        }
        
        // Obtener todos los usuarios activos
        $allUsers = $authManager->getAllUsers(false); // solo activos
        
        // IDs de usuarios ya asignados al área
        $assignedUserIds = array_merge(
            $area['primary_admins'] ?? [],
            $area['admins'] ?? [],
            $area['editors'] ?? []
        );
        
        // Filtrar usuarios disponibles (no asignados al área y no son owners)
        $availableUsers = [];
        
        foreach ($allUsers as $user) {
            // Excluir owners - no se pueden asignar a áreas desde este flujo
            if ($user['role'] === 'owner') {
                continue;
            }
            
            // Excluir usuarios ya asignados al área
            if (in_array($user['id'], $assignedUserIds)) {
                continue;
            }
            
            // Remover contraseña
            unset($user['password']);
            
            // Agregar áreas actuales del usuario
            $allAreas = $areaManager->getAll();
            $userAreas = [];
            
            foreach ($allAreas as $a) {
                if (in_array($user['id'], $a['primary_admins'] ?? [])) {
                    $userAreas[] = ['id' => $a['id'], 'name' => $a['name'], 'role' => 'primary_admin'];
                } elseif (in_array($user['id'], $a['admins'] ?? [])) {
                    $userAreas[] = ['id' => $a['id'], 'name' => $a['name'], 'role' => 'admin'];
                } elseif (in_array($user['id'], $a['editors'] ?? [])) {
                    $userAreas[] = ['id' => $a['id'], 'name' => $a['name'], 'role' => 'editor'];
                }
            }
            $user['assigned_areas'] = $userAreas;
            
            $availableUsers[] = $user;
        }
        
        jsonResponse([
            'success' => true,
            'users' => $availableUsers,
            'total' => count($availableUsers),
            'area' => [
                'id' => $area['id'],
                'name' => $area['name']
            ]
        ]);
        break;
    
    // ==========================================
    // ASIGNAR USUARIO EXISTENTE A ÁREA
    // ==========================================
    case 'assign_to_area':
        $canManageUsers = Middleware::canManageUsers();
        
        if (!$canManageUsers) {
            jsonResponse(['success' => false, 'message' => 'No tienes permiso para gestionar usuarios'], 403);
        }
        
        // Validar CSRF
        $csrfToken = $input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!validateCsrfToken($csrfToken)) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        // Obtener datos
        $userId = $input['user_id'] ?? '';
        $areaId = $input['area_id'] ?? '';
        $role = $input['role'] ?? 'editor';
        
        // Validaciones
        if (empty($userId)) {
            jsonResponse(['success' => false, 'message' => 'ID de usuario requerido'], 400);
        }
        
        if (empty($areaId)) {
            jsonResponse(['success' => false, 'message' => 'ID de área requerido'], 400);
        }
        
        // Verificar que el usuario existe y está activo
        $user = $authManager->getUserById($userId);
        if (!$user) {
            jsonResponse(['success' => false, 'message' => 'Usuario no encontrado'], 404);
        }
        
        if (!($user['active'] ?? true)) {
            jsonResponse(['success' => false, 'message' => 'No se puede asignar un usuario inactivo'], 400);
        }
        
        // No se pueden asignar owners a áreas
        if ($user['role'] === 'owner') {
            jsonResponse(['success' => false, 'message' => 'No se pueden asignar propietarios a áreas'], 400);
        }
        
        $areaManager = new AreaManager();
        $area = $areaManager->getById($areaId);
        
        if (!$area) {
            jsonResponse(['success' => false, 'message' => 'Área no encontrada'], 404);
        }
        
        $isOwner = Middleware::isOwner();
        $contextualRole = Middleware::getUserRoleInSelectedArea();
        $allowedContextualRoles = Middleware::getAllowedContextualRoles();
        
        // Verificar que el usuario tiene acceso a esta área
        if (!$isOwner) {
            $userAreasForCreation = Middleware::getAreasForUserCreation();
            $allowedAreaIds = array_column($userAreasForCreation, 'id');
            
            if (!in_array($areaId, $allowedAreaIds)) {
                jsonResponse(['success' => false, 'message' => 'No tienes permiso para gestionar esta área'], 403);
            }
        }
        
        // Validar que el rol contextual está permitido
        if (!in_array($role, $allowedContextualRoles)) {
            $roleLabels = [
                'primary_admin' => 'Admin Principal',
                'admin' => 'Administrador', 
                'editor' => 'Editor'
            ];
            $allowedLabels = array_map(fn($r) => $roleLabels[$r] ?? $r, $allowedContextualRoles);
            jsonResponse(['success' => false, 'message' => 'Solo puedes asignar usuarios con rol: ' . implode(', ', $allowedLabels)], 403);
        }
        
        // Verificar que el usuario no esté ya asignado al área
        $assignedUserIds = array_merge(
            $area['primary_admins'] ?? [],
            $area['admins'] ?? [],
            $area['editors'] ?? []
        );
        
        if (in_array($userId, $assignedUserIds)) {
            jsonResponse(['success' => false, 'message' => 'El usuario ya está asignado a esta área'], 400);
        }
        
        // Asignar el usuario al área con el rol especificado
        $assignResult = false;
        $roleLabel = '';
        
        switch ($role) {
            case 'primary_admin':
                $assignResult = $areaManager->addPrimaryAdmin($areaId, $userId);
                $roleLabel = 'Admin Principal';
                break;
            case 'admin':
                $assignResult = $areaManager->addAdmin($areaId, $userId);
                $roleLabel = 'Administrador';
                break;
            case 'editor':
            default:
                $assignResult = $areaManager->addEditor($areaId, $userId);
                $roleLabel = 'Editor';
                break;
        }
        
        if ($assignResult) {
            $displayName = $user['full_name'] ?: $user['username'];
            jsonResponse([
                'success' => true,
                'message' => "Usuario '{$displayName}' asignado como {$roleLabel} en '{$area['name']}'",
                'user_id' => $userId,
                'area_id' => $areaId,
                'role' => $role
            ]);
        } else {
            jsonResponse(['success' => false, 'message' => 'Error al asignar usuario al área'], 500);
        }
        break;
    
    // ==========================================
    // ACCIÓN NO VÁLIDA
    // ==========================================
    default:
        jsonResponse([
            'success' => false, 
            'message' => 'Acción no válida',
            'available_actions' => ['me', 'list', 'get', 'create', 'update', 'delete', 'activate', 'change_password', 'upload_image', 'remove_image', 'available_for_area', 'assign_to_area']
        ], 400);
}
