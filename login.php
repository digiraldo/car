<?php
/**
 * CarTracker - Página de Login
 * 
 * @package CarTracker
 * @version 1.0.0
 */

require_once __DIR__ . '/config.php';

// Redirigir si ya está autenticado
Middleware::requireGuest();

$error = '';
$success = '';

// Cargar configuración del sistema para colores
$_jsonHandler = new JsonHandler();
$_sysSettings = $_jsonHandler->read('settings');

// Paleta de colores
$_colorPalettes = [
    'purple' => ['primary' => '#667eea', 'secondary' => '#764ba2'],
    'blue' => ['primary' => '#0061f2', 'secondary' => '#00b4db'],
    'green' => ['primary' => '#00b09b', 'secondary' => '#96c93d'],
    'red' => ['primary' => '#eb3349', 'secondary' => '#f45c43'],
    'orange' => ['primary' => '#f7971e', 'secondary' => '#ffd200'],
    'teal' => ['primary' => '#11998e', 'secondary' => '#38ef7d'],
    'pink' => ['primary' => '#ec008c', 'secondary' => '#fc6767'],
    'dark' => ['primary' => '#434343', 'secondary' => '#000000'],
    'indigo' => ['primary' => '#4b6cb7', 'secondary' => '#182848'],
    'cyan' => ['primary' => '#00d2ff', 'secondary' => '#3a7bd5'],
];

$_selectedPalette = $_sysSettings['appearance']['color_palette'] ?? 'purple';
$_primaryColor = $_colorPalettes[$_selectedPalette]['primary'] ?? '#667eea';
$_secondaryColor = $_colorPalettes[$_selectedPalette]['secondary'] ?? '#764ba2';
$_companyName = $_sysSettings['company']['name'] ?? APP_INFO['name'];
$_companySlogan = $_sysSettings['company']['slogan'] ?? APP_INFO['description'];

// Procesar formulario de login
if (Middleware::isPost()) {
    // Verificar CSRF
    if (!Middleware::verifyCsrf()) {
        $error = 'Token de seguridad inválido. Recarga la página.';
    } else {
        $username = $_POST['username'] ?? '';
        $password = $_POST['password'] ?? '';
        
        // Rate limiting
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        if (!Middleware::checkRateLimit($ip, 5, 300)) {
            $error = 'Demasiados intentos fallidos. Espera 5 minutos.';
        } else {
            $auth = new Auth();
            $result = $auth->login($username, $password);
            
            if ($result['success']) {
                Middleware::resetRateLimit($ip);
                
                // Redirigir a la página solicitada o al dashboard
                $redirectUrl = $_SESSION['redirect_after_login'] ?? '/dashboard.php';
                unset($_SESSION['redirect_after_login']);
                
                header('Location: ' . BASE_URL . $redirectUrl);
                exit;
            } else {
                $error = $result['message'];
            }
        }
    }
}

// Obtener mensajes flash
$flashMessages = getFlashMessages();
?>
<!DOCTYPE html>
<html lang="es" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar Sesión - <?= htmlspecialchars($_companyName) ?></title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    
    <style>
        :root {
            --gradient-start: <?= $_primaryColor ?>;
            --gradient-end: <?= $_secondaryColor ?>;
        }
        
        body {
            background: linear-gradient(135deg, var(--gradient-start) 0%, var(--gradient-end) 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        .login-container {
            width: 100%;
            max-width: 420px;
        }
        
        .login-card {
            background: white;
            border-radius: 20px;
            padding: 2.5rem;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
        }
        
        [data-bs-theme="dark"] .login-card {
            background: #1a1d21;
        }
        
        .login-logo {
            text-align: center;
            margin-bottom: 2rem;
        }
        
        .login-logo i {
            font-size: 3.5rem;
            color: var(--gradient-start);
        }
        
        .login-logo h1 {
            font-size: 1.75rem;
            font-weight: 700;
            margin-top: 0.5rem;
            margin-bottom: 0.25rem;
        }
        
        .login-logo p {
            color: #6c757d;
            font-size: 0.9rem;
        }
        
        .form-floating > label {
            padding-left: 1rem;
        }
        
        .form-floating > .form-control {
            padding-left: 1rem;
            border-radius: 10px;
        }
        
        .btn-login {
            background: linear-gradient(135deg, var(--gradient-start) 0%, var(--gradient-end) 100%);
            border: none;
            border-radius: 10px;
            padding: 12px;
            font-weight: 600;
            font-size: 1rem;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
        }
        
        .theme-toggle {
            position: fixed;
            top: 20px;
            right: 20px;
            background: rgba(255,255,255,0.2);
            border: none;
            border-radius: 50%;
            width: 45px;
            height: 45px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            cursor: pointer;
            transition: background 0.3s;
        }
        
        .theme-toggle:hover {
            background: rgba(255,255,255,0.3);
        }
        
        .password-toggle {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #6c757d;
            cursor: pointer;
            padding: 5px;
            z-index: 10;
        }
        
        .password-toggle:hover {
            color: var(--gradient-start);
        }
        
        .input-group-password {
            position: relative;
        }
        
        .input-group-password .form-control {
            padding-right: 45px;
        }
    </style>
</head>
<body>
    <!-- Theme Toggle Button -->
    <button type="button" class="theme-toggle" id="themeToggle" title="Cambiar tema">
        <i class="bi bi-moon-fill" id="themeIcon"></i>
    </button>

    <div class="login-container">
        <div class="login-card">
            <!-- Logo -->
            <div class="login-logo">
                <i class="bi bi-car-front"></i>
                <h1><?= htmlspecialchars($_companyName) ?></h1>
                <p><?= htmlspecialchars($_companySlogan) ?></p>
            </div>
            
            <!-- Flash Messages -->
            <?php foreach ($flashMessages as $msg): ?>
                <div class="alert alert-<?= $msg['type'] === 'error' ? 'danger' : $msg['type'] ?> alert-dismissible fade show" role="alert">
                    <?= htmlspecialchars($msg['message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endforeach; ?>
            
            <!-- Error Message -->
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="bi bi-exclamation-circle me-2"></i>
                    <?= htmlspecialchars($error) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <!-- Login Form -->
            <form method="POST" action="" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                
                <div class="form-floating mb-3">
                    <input type="text" 
                           class="form-control" 
                           id="username" 
                           name="username" 
                           placeholder="Usuario o Email"
                           value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                           required 
                           autofocus>
                    <label for="username">
                        <i class="bi bi-person me-2"></i>Usuario o Email
                    </label>
                </div>
                
                <div class="form-floating mb-4 input-group-password">
                    <input type="password" 
                           class="form-control" 
                           id="password" 
                           name="password" 
                           placeholder="Contraseña"
                           required>
                    <label for="password">
                        <i class="bi bi-lock me-2"></i>Contraseña
                    </label>
                    <button type="button" class="password-toggle" id="togglePassword">
                        <i class="bi bi-eye" id="toggleIcon"></i>
                    </button>
                </div>
                
                <div class="d-grid">
                    <button type="submit" class="btn btn-primary btn-login">
                        <i class="bi bi-box-arrow-in-right me-2"></i>
                        Iniciar Sesión
                    </button>
                </div>
            </form>
            
            <!-- Versión del sistema -->
        </div>
        
        <!-- Footer -->
        <p class="text-center text-white mt-4 mb-0 opacity-75">
            <small>&copy; <?= APP_INFO['year'] ?> <?= APP_INFO['name'] ?> v<?= APP_INFO['version'] ?></small>
        </p>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Toggle Password Visibility
        document.getElementById('togglePassword').addEventListener('click', function() {
            const passwordInput = document.getElementById('password');
            const toggleIcon = document.getElementById('toggleIcon');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleIcon.classList.remove('bi-eye');
                toggleIcon.classList.add('bi-eye-slash');
            } else {
                passwordInput.type = 'password';
                toggleIcon.classList.remove('bi-eye-slash');
                toggleIcon.classList.add('bi-eye');
            }
        });
        
        // Theme Toggle
        const themeToggle = document.getElementById('themeToggle');
        const themeIcon = document.getElementById('themeIcon');
        const html = document.documentElement;
        
        // Check for saved theme preference
        const savedTheme = localStorage.getItem('theme') || 'light';
        html.setAttribute('data-bs-theme', savedTheme);
        updateThemeIcon(savedTheme);
        
        themeToggle.addEventListener('click', function() {
            const currentTheme = html.getAttribute('data-bs-theme');
            const newTheme = currentTheme === 'light' ? 'dark' : 'light';
            
            html.setAttribute('data-bs-theme', newTheme);
            localStorage.setItem('theme', newTheme);
            updateThemeIcon(newTheme);
        });
        
        function updateThemeIcon(theme) {
            if (theme === 'dark') {
                themeIcon.classList.remove('bi-moon-fill');
                themeIcon.classList.add('bi-sun-fill');
            } else {
                themeIcon.classList.remove('bi-sun-fill');
                themeIcon.classList.add('bi-moon-fill');
            }
        }
    </script>
</body>
</html>
