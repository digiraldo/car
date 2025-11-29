<?php
/**
 * Auth - Clase para gestión de autenticación
 * 
 * Maneja login, logout, verificación de sesiones y gestión de usuarios.
 * 
 * @package CarTracker
 * @version 1.0.0
 */

class Auth
{
    /**
     * Instancia del manejador JSON
     */
    private JsonHandler $jsonHandler;

    /**
     * Archivo de usuarios
     */
    private string $usersFile = 'users';

    /**
     * Usuario actual en sesión
     */
    private ?array $currentUser = null;

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->jsonHandler = new JsonHandler();
        $this->initSession();
        $this->loadCurrentUser();
    }

    /**
     * Inicializa la sesión PHP
     */
    private function initSession(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_name(SESSION_NAME);
            session_set_cookie_params(SESSION_COOKIE_PARAMS);
            session_start();
        }
    }

    /**
     * Carga el usuario actual desde la sesión
     */
    private function loadCurrentUser(): void
    {
        if (isset($_SESSION['user']['id'])) {
            $this->currentUser = $_SESSION['user'];
        }
    }

    /**
     * Intenta autenticar un usuario
     * 
     * @param string $username Nombre de usuario o email
     * @param string $password Contraseña en texto plano
     * @return array Resultado con 'success' y 'message'
     */
    public function login(string $username, string $password): array
    {
        // Sanitizar entrada
        $username = trim(strtolower($username));

        if (empty($username) || empty($password)) {
            return [
                'success' => false,
                'message' => 'Usuario y contraseña son requeridos.'
            ];
        }

        // Buscar usuario por username o email
        $users = $this->jsonHandler->read($this->usersFile);
        $user = null;

        foreach ($users as $u) {
            if (
                strtolower($u['username']) === $username || 
                strtolower($u['email']) === $username
            ) {
                $user = $u;
                break;
            }
        }

        // Verificar si existe el usuario
        if ($user === null) {
            // Delay para prevenir timing attacks
            password_verify($password, '$2y$10$dummyhashdummyhashdummyhashdum');
            return [
                'success' => false,
                'message' => 'Credenciales incorrectas.'
            ];
        }

        // Verificar estado del usuario
        if ($user['status'] !== 'active') {
            return [
                'success' => false,
                'message' => 'Esta cuenta está desactivada.'
            ];
        }

        // Verificar contraseña
        if (!password_verify($password, $user['password'])) {
            return [
                'success' => false,
                'message' => 'Credenciales incorrectas.'
            ];
        }

        // Actualizar último login
        $this->jsonHandler->update($this->usersFile, $user['id'], [
            'last_login' => date('Y-m-d H:i:s')
        ]);

        // Crear sesión
        $this->createSession($user);

        return [
            'success' => true,
            'message' => 'Bienvenido, ' . $user['name'] . '.',
            'user' => $this->getSafeUserData($user)
        ];
    }

    /**
     * Cierra la sesión del usuario
     * 
     * @return array Resultado de la operación
     */
    public function logout(): array
    {
        // Limpiar datos de sesión
        $_SESSION = [];

        // Destruir cookie de sesión
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }

        // Destruir sesión
        session_destroy();

        $this->currentUser = null;

        return [
            'success' => true,
            'message' => 'Sesión cerrada correctamente.'
        ];
    }

    /**
     * Verifica si hay un usuario autenticado
     * 
     * @return bool True si está autenticado
     */
    public function isAuthenticated(): bool
    {
        return $this->currentUser !== null && 
               isset($_SESSION['user']['id']) &&
               $this->validateSession();
    }

    /**
     * Valida que la sesión sea válida y no haya expirado
     * 
     * @return bool True si la sesión es válida
     */
    private function validateSession(): bool
    {
        // Verificar tiempo de última actividad
        if (isset($_SESSION['last_activity'])) {
            $inactiveTime = time() - $_SESSION['last_activity'];
            if ($inactiveTime > SESSION_LIFETIME) {
                $this->logout();
                return false;
            }
        }

        // Actualizar tiempo de última actividad
        $_SESSION['last_activity'] = time();

        // Regenerar ID de sesión periódicamente (cada 30 minutos)
        if (!isset($_SESSION['created'])) {
            $_SESSION['created'] = time();
        } elseif (time() - $_SESSION['created'] > 1800) {
            session_regenerate_id(true);
            $_SESSION['created'] = time();
        }

        return true;
    }

    /**
     * Obtiene el usuario actual
     * 
     * @return array|null Datos del usuario o null
     */
    public function getCurrentUser(): ?array
    {
        return $this->currentUser;
    }

    /**
     * Obtiene el ID del usuario actual
     * 
     * @return string|null ID del usuario o null
     */
    public function getUserId(): ?string
    {
        return $this->currentUser['id'] ?? null;
    }

    /**
     * Obtiene el rol del usuario actual
     * 
     * @return string|null Rol del usuario o null
     */
    public function getUserRole(): ?string
    {
        return $this->currentUser['role'] ?? null;
    }

    /**
     * Verifica si el usuario tiene un rol específico
     * 
     * @param string|array $roles Rol o roles a verificar
     * @return bool True si tiene el rol
     */
    public function hasRole(string|array $roles): bool
    {
        if (!$this->isAuthenticated()) {
            return false;
        }

        $roles = is_array($roles) ? $roles : [$roles];
        return in_array($this->currentUser['role'], $roles);
    }

    /**
     * Verifica si el usuario tiene permiso para una acción
     * 
     * @param string $permission Permiso a verificar
     * @return bool True si tiene el permiso
     */
    public function hasPermission(string $permission): bool
    {
        if (!$this->isAuthenticated()) {
            return false;
        }

        $allowedRoles = PERMISSIONS[$permission] ?? [];
        return in_array($this->currentUser['role'], $allowedRoles);
    }

    /**
     * Verifica si el usuario es Owner
     * 
     * @return bool True si es Owner
     */
    public function isOwner(): bool
    {
        return $this->hasRole('owner');
    }

    /**
     * Verifica si el usuario es Admin o superior
     * 
     * @return bool True si es Admin o Owner
     */
    public function isAdmin(): bool
    {
        return $this->hasRole(['owner', 'admin']);
    }

    /**
     * Crea la sesión del usuario
     * 
     * @param array $user Datos del usuario
     */
    private function createSession(array $user): void
    {
        // Regenerar ID de sesión por seguridad
        session_regenerate_id(true);

        // Guardar datos seguros en sesión
        $_SESSION['user'] = $this->getSafeUserData($user);
        $_SESSION['last_activity'] = time();
        $_SESSION['created'] = time();
        $_SESSION['ip'] = $_SERVER['REMOTE_ADDR'] ?? '';
        $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'] ?? '';

        $this->currentUser = $_SESSION['user'];
    }

    /**
     * Obtiene datos seguros del usuario (sin contraseña)
     * 
     * @param array $user Datos completos del usuario
     * @return array Datos seguros
     */
    private function getSafeUserData(array $user): array
    {
        return [
            'id' => $user['id'],
            'username' => $user['username'],
            'email' => $user['email'],
            'name' => $user['name'],
            'role' => $user['role'],
            'avatar' => $user['avatar'] ?? null
        ];
    }

    /**
     * Cambia la contraseña del usuario actual
     * 
     * @param string $currentPassword Contraseña actual
     * @param string $newPassword Nueva contraseña
     * @return array Resultado de la operación
     */
    public function changePassword(string $currentPassword, string $newPassword): array
    {
        if (!$this->isAuthenticated()) {
            return [
                'success' => false,
                'message' => 'No hay sesión activa.'
            ];
        }

        // Obtener usuario completo
        $user = $this->jsonHandler->findById($this->usersFile, $this->currentUser['id']);

        if (!$user) {
            return [
                'success' => false,
                'message' => 'Usuario no encontrado.'
            ];
        }

        // Verificar contraseña actual
        if (!password_verify($currentPassword, $user['password'])) {
            return [
                'success' => false,
                'message' => 'La contraseña actual es incorrecta.'
            ];
        }

        // Validar nueva contraseña
        if (strlen($newPassword) < 6) {
            return [
                'success' => false,
                'message' => 'La nueva contraseña debe tener al menos 6 caracteres.'
            ];
        }

        // Actualizar contraseña
        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
        $updated = $this->jsonHandler->update($this->usersFile, $this->currentUser['id'], [
            'password' => $hashedPassword
        ]);

        if (!$updated) {
            return [
                'success' => false,
                'message' => 'Error al actualizar la contraseña.'
            ];
        }

        return [
            'success' => true,
            'message' => 'Contraseña actualizada correctamente.'
        ];
    }

    /**
     * Actualiza el perfil del usuario actual
     * 
     * @param array $data Datos a actualizar (name, email, phone)
     * @return array Resultado de la operación
     */
    public function updateProfile(array $data): array
    {
        if (!$this->isAuthenticated()) {
            return [
                'success' => false,
                'message' => 'No hay sesión activa.'
            ];
        }

        // Filtrar solo campos permitidos
        $allowedFields = ['name', 'email', 'phone', 'avatar'];
        $updateData = array_intersect_key($data, array_flip($allowedFields));

        // Validar email si se proporciona
        if (isset($updateData['email'])) {
            if (!filter_var($updateData['email'], FILTER_VALIDATE_EMAIL)) {
                return [
                    'success' => false,
                    'message' => 'El email no es válido.'
                ];
            }

            // Verificar que el email no esté en uso por otro usuario
            $users = $this->jsonHandler->read($this->usersFile);
            foreach ($users as $u) {
                if ($u['id'] !== $this->currentUser['id'] && 
                    strtolower($u['email']) === strtolower($updateData['email'])) {
                    return [
                        'success' => false,
                        'message' => 'El email ya está en uso.'
                    ];
                }
            }
        }

        // Actualizar datos
        $updated = $this->jsonHandler->update($this->usersFile, $this->currentUser['id'], $updateData);

        if (!$updated) {
            return [
                'success' => false,
                'message' => 'Error al actualizar el perfil.'
            ];
        }

        // Actualizar sesión con los nuevos datos
        $user = $this->jsonHandler->findById($this->usersFile, $this->currentUser['id']);
        $_SESSION['user'] = $this->getSafeUserData($user);
        $this->currentUser = $_SESSION['user'];

        return [
            'success' => true,
            'message' => 'Perfil actualizado correctamente.',
            'user' => $this->currentUser
        ];
    }

    /**
     * Requiere autenticación - redirige si no está autenticado
     * 
     * @param string $redirectUrl URL de redirección si no está autenticado
     */
    public function requireAuth(string $redirectUrl = '/login.php'): void
    {
        if (!$this->isAuthenticated()) {
            $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? '';
            header('Location: ' . BASE_URL . $redirectUrl);
            exit;
        }
    }

    /**
     * Requiere un rol específico - redirige si no tiene el rol
     * 
     * @param string|array $roles Roles permitidos
     * @param string $redirectUrl URL de redirección si no tiene el rol
     */
    public function requireRole(string|array $roles, string $redirectUrl = '/dashboard.php'): void
    {
        $this->requireAuth();

        if (!$this->hasRole($roles)) {
            setFlashMessage('error', 'No tienes permisos para acceder a esta sección.');
            header('Location: ' . BASE_URL . $redirectUrl);
            exit;
        }
    }

    /**
     * Requiere un permiso específico
     * 
     * @param string $permission Permiso requerido
     * @param string $redirectUrl URL de redirección
     */
    public function requirePermission(string $permission, string $redirectUrl = '/dashboard.php'): void
    {
        $this->requireAuth();

        if (!$this->hasPermission($permission)) {
            setFlashMessage('error', 'No tienes permisos para realizar esta acción.');
            header('Location: ' . BASE_URL . $redirectUrl);
            exit;
        }
    }
}
