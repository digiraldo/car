<?php
/**
 * AuthManager.php - Gestión de Autenticación y Usuarios
 * 
 * Maneja el login, logout, creación de usuarios y
 * gestión del usuario Owner inicial.
 */

class AuthManager
{
    private JsonHandler $jsonHandler;
    private string $dataFile = 'users';
    
    /**
     * Constructor
     */
    public function __construct()
    {
        $this->jsonHandler = new JsonHandler();
    }
    
    /**
     * Verificar si hay usuarios registrados en el sistema
     * @return bool True si existe al menos un usuario
     */
    public function hasUsers(): bool
    {
        $users = $this->jsonHandler->read($this->dataFile);
        return $users !== null && !empty($users);
    }
    
    /**
     * Crear el usuario Owner inicial (solo si no hay usuarios)
     * Este método solo funciona cuando el sistema está vacío.
     * 
     * @param array $data Datos del usuario Owner
     * @return array Resultado de la operación
     */
    public function createOwner(array $data): array
    {
        // Verificar que no existan usuarios (seguridad adicional)
        if ($this->hasUsers()) {
            return [
                'success' => false, 
                'message' => 'Ya existe un usuario Owner en el sistema'
            ];
        }
        
        // Validar datos requeridos
        if (empty($data['username']) || empty($data['email']) || empty($data['password'])) {
            return [
                'success' => false, 
                'message' => 'Datos incompletos. Se requiere usuario, email y contraseña.'
            ];
        }
        
        // Validar formato de email
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            return [
                'success' => false,
                'message' => 'El formato del email no es válido'
            ];
        }
        
        // Validar longitud de contraseña
        if (strlen($data['password']) < 6) {
            return [
                'success' => false,
                'message' => 'La contraseña debe tener al menos 6 caracteres'
            ];
        }
        
        // Crear estructura del usuario Owner
        $newUser = [
            'id' => generateId('user'),
            'username' => strtolower(trim($data['username'])),
            'email' => strtolower(trim($data['email'])),
            'password' => password_hash($data['password'], PASSWORD_DEFAULT),
            'role' => 'owner', // El primer usuario SIEMPRE es Owner
            'full_name' => trim($data['full_name'] ?? ''),
            'phone' => '',
            'profile_image' => $data['profile_image'] ?? null,
            'active' => true,
            'created_at' => date('c'),
            'last_login' => null
        ];
        
        // Guardar el usuario
        if ($this->jsonHandler->write($this->dataFile, [$newUser])) {
            return [
                'success' => true, 
                'message' => 'Usuario Owner creado exitosamente',
                'user' => $this->sanitizeUser($newUser)
            ];
        }
        
        return [
            'success' => false, 
            'message' => 'Error al guardar el usuario en el sistema'
        ];
    }
    
    /**
     * Iniciar sesión
     * 
     * @param string $username Nombre de usuario o email
     * @param string $password Contraseña
     * @return array Resultado del login
     */
    public function login(string $username, string $password): array
    {
        $users = $this->jsonHandler->read($this->dataFile) ?? [];
        $username = strtolower(trim($username));
        
        // Buscar usuario por username o email
        $user = null;
        foreach ($users as $u) {
            if ($u['username'] === $username || $u['email'] === $username) {
                $user = $u;
                break;
            }
        }
        
        // Usuario no encontrado
        if (!$user) {
            return [
                'success' => false,
                'message' => 'Credenciales incorrectas'
            ];
        }
        
        // Usuario inactivo
        if (!($user['active'] ?? true)) {
            return [
                'success' => false,
                'message' => 'Tu cuenta está desactivada. Contacta al administrador.'
            ];
        }
        
        // Verificar contraseña
        if (!password_verify($password, $user['password'])) {
            return [
                'success' => false,
                'message' => 'Credenciales incorrectas'
            ];
        }
        
        // Actualizar último login
        $this->updateLastLogin($user['id']);
        
        // Establecer sesión
        $this->setSession($user);
        
        return [
            'success' => true,
            'message' => 'Inicio de sesión exitoso',
            'user' => $this->sanitizeUser($user)
        ];
    }
    
    /**
     * Cerrar sesión
     */
    public function logout(): void
    {
        // Limpiar todas las variables de sesión
        $_SESSION = [];
        
        // Destruir la cookie de sesión
        if (isset($_COOKIE[session_name()])) {
            setcookie(session_name(), '', time() - 3600, '/');
        }
        
        // Destruir la sesión
        session_destroy();
    }
    
    /**
     * Verificar si el usuario está autenticado
     * @return bool
     */
    public function isAuthenticated(): bool
    {
        return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
    }
    
    /**
     * Obtener el usuario actual de la sesión
     * @return array|null
     */
    public function getCurrentUser(): ?array
    {
        if (!$this->isAuthenticated()) {
            return null;
        }
        
        return $this->getUserById($_SESSION['user_id']);
    }
    
    /**
     * Obtener usuario por ID
     * @param string $id
     * @return array|null
     */
    public function getUserById(string $id): ?array
    {
        $user = $this->jsonHandler->findById($this->dataFile, $id);
        return $user ? $this->sanitizeUser($user) : null;
    }
    
    /**
     * Obtener usuario por username
     * @param string $username
     * @return array|null
     */
    public function getUserByUsername(string $username): ?array
    {
        $users = $this->jsonHandler->read($this->dataFile) ?? [];
        $username = strtolower(trim($username));
        
        foreach ($users as $user) {
            if ($user['username'] === $username) {
                return $this->sanitizeUser($user);
            }
        }
        
        return null;
    }
    
    /**
     * Obtener todos los usuarios
     * @param bool $includeInactive Si es true, incluye usuarios inactivos
     * @return array
     */
    public function getAllUsers(bool $includeInactive = false): array
    {
        $users = $this->jsonHandler->read($this->dataFile) ?? [];
        
        if (!$includeInactive) {
            $users = array_filter($users, function($user) {
                return $user['active'] ?? true;
            });
        }
        
        return array_map([$this, 'sanitizeUser'], array_values($users));
    }
    
    /**
     * Alias de getAllUsers para compatibilidad
     * @return array
     */
    public function getAll(): array
    {
        return $this->getAllUsers();
    }
    
    /**
     * Crear nuevo usuario (solo Owner puede hacerlo)
     * 
     * @param array $data Datos del usuario
     * @return array Resultado
     */
    public function createUser(array $data): array
    {
        // Validar datos requeridos
        if (empty($data['username']) || empty($data['email']) || empty($data['password'])) {
            return [
                'success' => false,
                'message' => 'Datos incompletos'
            ];
        }
        
        // Verificar que el username no exista
        if ($this->getUserByUsername($data['username'])) {
            return [
                'success' => false,
                'message' => 'El nombre de usuario ya existe'
            ];
        }
        
        // Verificar que el email no exista
        $users = $this->jsonHandler->read($this->dataFile) ?? [];
        $emailExists = false;
        foreach ($users as $u) {
            if ($u['email'] === strtolower(trim($data['email']))) {
                $emailExists = true;
                break;
            }
        }
        
        if ($emailExists) {
            return [
                'success' => false,
                'message' => 'El email ya está registrado'
            ];
        }
        
        // El rol no puede ser 'owner' a menos que sea el primer usuario
        $role = $data['role'] ?? 'editor';
        if ($role === 'owner' && $this->hasUsers()) {
            $role = 'admin'; // Degradar a admin si ya existe un owner
        }
        
        $newUser = [
            'id' => generateId('user'),
            'username' => strtolower(trim($data['username'])),
            'email' => strtolower(trim($data['email'])),
            'password' => password_hash($data['password'], PASSWORD_DEFAULT),
            'role' => $role,
            'full_name' => trim($data['full_name'] ?? ''),
            'phone' => trim($data['phone'] ?? ''),
            'profile_image' => null,
            'active' => $data['active'] ?? true,
            'created_at' => date('c'),
            'last_login' => null
        ];
        
        $users[] = $newUser;
        
        if ($this->jsonHandler->write($this->dataFile, $users)) {
            return [
                'success' => true,
                'message' => 'Usuario creado exitosamente',
                'user' => $this->sanitizeUser($newUser)
            ];
        }
        
        return [
            'success' => false,
            'message' => 'Error al crear el usuario'
        ];
    }
    
    /**
     * Actualizar usuario
     * 
     * @param string $id ID del usuario
     * @param array $data Datos a actualizar
     * @return array Resultado
     */
    public function updateUser(string $id, array $data): array
    {
        $users = $this->jsonHandler->read($this->dataFile) ?? [];
        $index = null;
        
        foreach ($users as $i => $user) {
            if ($user['id'] === $id) {
                $index = $i;
                break;
            }
        }
        
        if ($index === null) {
            return [
                'success' => false,
                'message' => 'Usuario no encontrado'
            ];
        }
        
        // Actualizar campos permitidos
        if (isset($data['full_name'])) {
            $users[$index]['full_name'] = trim($data['full_name']);
        }
        if (isset($data['phone'])) {
            $users[$index]['phone'] = trim($data['phone']);
        }
        if (isset($data['email'])) {
            $users[$index]['email'] = strtolower(trim($data['email']));
        }
        if (isset($data['active'])) {
            $users[$index]['active'] = (bool) $data['active'];
        }
        if (isset($data['profile_image'])) {
            $users[$index]['profile_image'] = $data['profile_image'];
        }
        if (isset($data['role']) && $users[$index]['role'] !== 'owner') {
            // No se puede cambiar el rol del Owner
            $users[$index]['role'] = $data['role'];
        }
        
        // Si se proporciona nueva contraseña
        if (!empty($data['password'])) {
            $users[$index]['password'] = password_hash($data['password'], PASSWORD_DEFAULT);
        }
        
        $users[$index]['updated_at'] = date('c');
        
        if ($this->jsonHandler->write($this->dataFile, $users)) {
            return [
                'success' => true,
                'message' => 'Usuario actualizado exitosamente'
            ];
        }
        
        return [
            'success' => false,
            'message' => 'Error al actualizar el usuario'
        ];
    }
    
    /**
     * Eliminar usuario (soft delete o hard delete)
     * 
     * @param string $id ID del usuario
     * @param bool $permanent Si es true, elimina permanentemente
     * @return array Resultado
     */
    public function deleteUser(string $id, bool $permanent = false): array
    {
        $users = $this->jsonHandler->read($this->dataFile) ?? [];
        
        foreach ($users as $index => &$user) {
            if ($user['id'] === $id) {
                // No se puede eliminar al Owner
                if ($user['role'] === 'owner') {
                    return [
                        'success' => false,
                        'message' => 'No se puede eliminar al usuario Owner'
                    ];
                }
                
                if ($permanent) {
                    // Eliminación permanente
                    array_splice($users, $index, 1);
                } else {
                    // Soft delete
                    $user['active'] = false;
                    $user['deleted_at'] = date('c');
                }
                
                if ($this->jsonHandler->write($this->dataFile, $users)) {
                    return [
                        'success' => true,
                        'message' => $permanent ? 'Usuario eliminado permanentemente' : 'Usuario desactivado exitosamente'
                    ];
                }
                
                return [
                    'success' => false,
                    'message' => 'Error al eliminar el usuario'
                ];
            }
        }
        
        return [
            'success' => false,
            'message' => 'Usuario no encontrado'
        ];
    }
    
    /**
     * Actualizar último login del usuario
     * @param string $userId
     */
    private function updateLastLogin(string $userId): void
    {
        $users = $this->jsonHandler->read($this->dataFile) ?? [];
        
        foreach ($users as &$user) {
            if ($user['id'] === $userId) {
                $user['last_login'] = date('c');
                break;
            }
        }
        
        $this->jsonHandler->write($this->dataFile, $users);
    }
    
    /**
     * Establecer datos de sesión del usuario
     * @param array $user
     */
    private function setSession(array $user): void
    {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['full_name'] = $user['full_name'] ?? $user['username'];
        $_SESSION['profile_image'] = $user['profile_image'] ?? null;
        $_SESSION['email'] = $user['email'];
        
        // Regenerar ID de sesión por seguridad
        session_regenerate_id(true);
    }
    
    /**
     * Remover información sensible del usuario
     * @param array $user
     * @return array Usuario sin datos sensibles
     */
    private function sanitizeUser(array $user): array
    {
        unset($user['password']);
        return $user;
    }
    
    /**
     * Verificar si la contraseña actual es correcta
     * @param string $userId
     * @param string $password
     * @return bool
     */
    public function verifyPassword(string $userId, string $password): bool
    {
        $user = $this->jsonHandler->findById($this->dataFile, $userId);
        
        if (!$user) {
            return false;
        }
        
        return password_verify($password, $user['password']);
    }
    
    /**
     * Cambiar contraseña del usuario
     * @param string $userId
     * @param string $newPassword
     * @return array
     */
    public function changePassword(string $userId, string $newPassword): array
    {
        if (strlen($newPassword) < 6) {
            return [
                'success' => false,
                'message' => 'La contraseña debe tener al menos 6 caracteres'
            ];
        }
        
        return $this->updateUser($userId, ['password' => $newPassword]);
    }
}
