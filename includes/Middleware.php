<?php
/**
 * Middleware - Clase para verificación de acceso y permisos
 * 
 * Proporciona métodos estáticos para verificar autenticación y roles
 * antes de acceder a páginas o ejecutar acciones.
 * 
 * @package CarTracker
 * @version 1.0.0
 */

class Middleware
{
    /**
     * Instancia de Auth (singleton)
     */
    private static ?Auth $auth = null;

    /**
     * Obtiene la instancia de Auth
     * 
     * @return Auth
     */
    private static function getAuth(): Auth
    {
        if (self::$auth === null) {
            self::$auth = new Auth();
        }
        return self::$auth;
    }

    /**
     * Verifica autenticación y redirige si no está autenticado
     * 
     * @param string $redirectUrl URL de redirección (default: login.php)
     */
    public static function requireAuth(string $redirectUrl = '/login.php'): void
    {
        $auth = self::getAuth();
        
        if (!$auth->isAuthenticated()) {
            $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? '';
            setFlashMessage('warning', 'Debes iniciar sesión para acceder a esta página.');
            header('Location: ' . BASE_URL . $redirectUrl);
            exit;
        }
    }

    /**
     * Verifica que el usuario NO esté autenticado (para páginas de login)
     * 
     * @param string $redirectUrl URL de redirección si está autenticado
     */
    public static function requireGuest(string $redirectUrl = '/dashboard.php'): void
    {
        $auth = self::getAuth();
        
        if ($auth->isAuthenticated()) {
            header('Location: ' . BASE_URL . $redirectUrl);
            exit;
        }
    }

    /**
     * Verifica que el usuario tenga uno de los roles especificados
     * 
     * @param string|array $roles Rol o roles permitidos
     * @param string $redirectUrl URL de redirección si no tiene el rol
     */
    public static function requireRole(string|array $roles, string $redirectUrl = '/dashboard.php'): void
    {
        self::requireAuth();
        
        $auth = self::getAuth();
        
        if (!$auth->hasRole($roles)) {
            setFlashMessage('error', 'No tienes permisos para acceder a esta sección.');
            header('Location: ' . BASE_URL . $redirectUrl);
            exit;
        }
    }

    /**
     * Verifica que el usuario sea Owner
     * 
     * @param string $redirectUrl URL de redirección
     */
    public static function requireOwner(string $redirectUrl = '/dashboard.php'): void
    {
        self::requireRole('owner', $redirectUrl);
    }

    /**
     * Verifica que el usuario sea Admin o superior
     * 
     * @param string $redirectUrl URL de redirección
     */
    public static function requireAdmin(string $redirectUrl = '/dashboard.php'): void
    {
        self::requireRole(['owner', 'admin'], $redirectUrl);
    }

    /**
     * Verifica que el usuario tenga un permiso específico
     * 
     * @param string $permission Permiso requerido
     * @param string $redirectUrl URL de redirección
     */
    public static function requirePermission(string $permission, string $redirectUrl = '/dashboard.php'): void
    {
        self::requireAuth();
        
        $auth = self::getAuth();
        
        if (!$auth->hasPermission($permission)) {
            setFlashMessage('error', 'No tienes permisos para realizar esta acción.');
            header('Location: ' . BASE_URL . $redirectUrl);
            exit;
        }
    }

    /**
     * Verifica el token CSRF
     * 
     * @param string|null $token Token a verificar (si es null, lo busca en POST)
     * @return bool True si es válido
     */
    public static function verifyCsrf(?string $token = null): bool
    {
        $token = $token ?? ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        return validateCsrfToken($token);
    }

    /**
     * Requiere un token CSRF válido
     * 
     * @param string|null $token Token a verificar
     */
    public static function requireCsrf(?string $token = null): void
    {
        if (!self::verifyCsrf($token)) {
            http_response_code(403);
            if (self::isAjaxRequest()) {
                jsonResponse([
                    'success' => false,
                    'message' => 'Token de seguridad inválido. Recarga la página e intenta de nuevo.'
                ], 403);
            } else {
                setFlashMessage('error', 'Token de seguridad inválido. Recarga la página e intenta de nuevo.');
                header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? BASE_URL));
                exit;
            }
        }
    }

    /**
     * Verifica si la petición es AJAX
     * 
     * @return bool True si es AJAX
     */
    public static function isAjaxRequest(): bool
    {
        return !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
               strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    }

    /**
     * Verifica si la petición es POST
     * 
     * @return bool True si es POST
     */
    public static function isPost(): bool
    {
        return $_SERVER['REQUEST_METHOD'] === 'POST';
    }

    /**
     * Verifica si la petición es GET
     * 
     * @return bool True si es GET
     */
    public static function isGet(): bool
    {
        return $_SERVER['REQUEST_METHOD'] === 'GET';
    }

    /**
     * Requiere método POST
     */
    public static function requirePost(): void
    {
        if (!self::isPost()) {
            http_response_code(405);
            if (self::isAjaxRequest()) {
                jsonResponse([
                    'success' => false,
                    'message' => 'Método no permitido.'
                ], 405);
            } else {
                setFlashMessage('error', 'Método no permitido.');
                header('Location: ' . BASE_URL);
                exit;
            }
        }
    }

    /**
     * Verifica autenticación para API (retorna JSON en vez de redirigir)
     * 
     * @return Auth Instancia de Auth si está autenticado
     */
    public static function apiRequireAuth(): Auth
    {
        $auth = self::getAuth();
        
        if (!$auth->isAuthenticated()) {
            jsonResponse([
                'success' => false,
                'message' => 'No autorizado. Inicia sesión para continuar.',
                'code' => 'UNAUTHORIZED'
            ], 401);
        }

        return $auth;
    }

    /**
     * Verifica rol para API
     * 
     * @param string|array $roles Roles permitidos
     * @return Auth Instancia de Auth si tiene el rol
     */
    public static function apiRequireRole(string|array $roles): Auth
    {
        $auth = self::apiRequireAuth();
        
        if (!$auth->hasRole($roles)) {
            jsonResponse([
                'success' => false,
                'message' => 'No tienes permisos para realizar esta acción.',
                'code' => 'FORBIDDEN'
            ], 403);
        }

        return $auth;
    }

    /**
     * Verifica permiso para API
     * 
     * @param string $permission Permiso requerido
     * @return Auth Instancia de Auth si tiene el permiso
     */
    public static function apiRequirePermission(string $permission): Auth
    {
        $auth = self::apiRequireAuth();
        
        if (!$auth->hasPermission($permission)) {
            jsonResponse([
                'success' => false,
                'message' => 'No tienes permisos para realizar esta acción.',
                'code' => 'FORBIDDEN'
            ], 403);
        }

        return $auth;
    }

    /**
     * Obtiene el usuario autenticado actual
     * 
     * @return array|null Datos del usuario o null
     */
    public static function getUser(): ?array
    {
        return self::getAuth()->getCurrentUser();
    }

    /**
     * Verifica si el usuario tiene un rol específico
     * 
     * @param string|array $roles Roles a verificar
     * @return bool True si tiene el rol
     */
    public static function hasRole(string|array $roles): bool
    {
        return self::getAuth()->hasRole($roles);
    }

    /**
     * Verifica si el usuario tiene un permiso específico
     * 
     * @param string $permission Permiso a verificar
     * @return bool True si tiene el permiso
     */
    public static function hasPermission(string $permission): bool
    {
        return self::getAuth()->hasPermission($permission);
    }

    /**
     * Limpia la tasa de intentos de login (rate limiting básico)
     * 
     * @param string $identifier Identificador (IP o username)
     * @param int $maxAttempts Máximo de intentos permitidos
     * @param int $timeWindow Ventana de tiempo en segundos
     * @return bool True si se permite el intento
     */
    public static function checkRateLimit(string $identifier, int $maxAttempts = 5, int $timeWindow = 300): bool
    {
        $key = 'rate_limit_' . md5($identifier);
        
        if (!isset($_SESSION[$key])) {
            $_SESSION[$key] = [
                'attempts' => 0,
                'first_attempt' => time()
            ];
        }

        $data = &$_SESSION[$key];

        // Resetear si la ventana de tiempo ha pasado
        if (time() - $data['first_attempt'] > $timeWindow) {
            $data['attempts'] = 0;
            $data['first_attempt'] = time();
        }

        // Verificar límite
        if ($data['attempts'] >= $maxAttempts) {
            return false;
        }

        $data['attempts']++;
        return true;
    }

    /**
     * Resetea el contador de rate limiting
     * 
     * @param string $identifier Identificador
     */
    public static function resetRateLimit(string $identifier): void
    {
        $key = 'rate_limit_' . md5($identifier);
        unset($_SESSION[$key]);
    }
}
