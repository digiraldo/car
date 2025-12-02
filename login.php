<?php
/**
 * login.php - Página de inicio de sesión
 * 
 * Incluye la detección de primera ejecución y
 * el setup del usuario Owner inicial.
 */
require_once __DIR__ . '/config.php';

// Si ya está autenticado, redirigir a select-area
$authManager = new AuthManager();
if ($authManager->isAuthenticated()) {
    redirect(BASE_URL . '/select-area.php');
}

// Verificar si hay usuarios registrados
$hasUsers = $authManager->hasUsers();

$error = '';
$setupError = '';
$success = '';

// Procesar creación de Owner (setup inicial)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'setup') {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $setupError = 'Token de seguridad inválido. Recarga la página e intenta nuevamente.';
    } else {
        // Validar datos
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        $fullName = trim($_POST['full_name'] ?? '');
        
        $errors = [];
        
        if (empty($username) || strlen($username) < 3) {
            $errors[] = 'El nombre de usuario debe tener al menos 3 caracteres';
        }
        
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
            $errors[] = 'El nombre de usuario solo puede contener letras, números y guiones bajos';
        }
        
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Ingresa un email válido';
        }
        
        if (empty($password) || strlen($password) < 6) {
            $errors[] = 'La contraseña debe tener al menos 6 caracteres';
        }
        
        if ($password !== $confirmPassword) {
            $errors[] = 'Las contraseñas no coinciden';
        }
        
        // Procesar imagen de perfil si se subió
        $profileImagePath = null;
        if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
            $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $maxSize = 2 * 1024 * 1024; // 2MB
            
            $fileType = mime_content_type($_FILES['profile_image']['tmp_name']);
            $fileSize = $_FILES['profile_image']['size'];
            
            if (!in_array($fileType, $allowedTypes)) {
                $errors[] = 'Tipo de imagen no permitido. Usa JPG, PNG, GIF o WebP';
            } elseif ($fileSize > $maxSize) {
                $errors[] = 'La imagen no debe superar 2MB';
            } else {
                // Crear directorio si no existe
                $uploadDir = ROOT_PATH . '/uploads/profiles/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                
                // Generar nombre único para el archivo
                $extension = strtolower(pathinfo($_FILES['profile_image']['name'], PATHINFO_EXTENSION));
                $tempFilename = 'owner_' . uniqid() . '.' . $extension;
                $destination = $uploadDir . $tempFilename;
                
                if (move_uploaded_file($_FILES['profile_image']['tmp_name'], $destination)) {
                    $profileImagePath = 'uploads/profiles/' . $tempFilename;
                } else {
                    $errors[] = 'Error al subir la imagen. Intenta nuevamente';
                }
            }
        }
        
        if (empty($errors)) {
            // Crear usuario Owner
            $result = $authManager->createOwner([
                'username' => $username,
                'email' => $email,
                'password' => $password,
                'full_name' => $fullName,
                'profile_image' => $profileImagePath
            ]);
            
            if ($result['success']) {
                // Renombrar imagen con el ID del usuario si se subió
                if ($profileImagePath && isset($result['user']['id'])) {
                    $userId = $result['user']['id'];
                    $extension = pathinfo($profileImagePath, PATHINFO_EXTENSION);
                    $newFilename = $userId . '.' . $extension;
                    $newPath = ROOT_PATH . '/uploads/profiles/' . $newFilename;
                    $oldPath = ROOT_PATH . '/' . $profileImagePath;
                    
                    if (rename($oldPath, $newPath)) {
                        // Actualizar la ruta en el usuario
                        $authManager->updateUser($userId, ['profile_image' => 'uploads/profiles/' . $newFilename]);
                    }
                }
                
                setFlashMessage('success', '¡Usuario Owner creado exitosamente! Ahora puedes iniciar sesión.');
                redirect(BASE_URL . '/login.php');
            } else {
                // Si falló la creación, eliminar la imagen subida
                if ($profileImagePath && file_exists(ROOT_PATH . '/' . $profileImagePath)) {
                    unlink(ROOT_PATH . '/' . $profileImagePath);
                }
                $setupError = $result['message'];
            }
        } else {
            // Si hay errores de validación, eliminar la imagen subida
            if ($profileImagePath && file_exists(ROOT_PATH . '/' . $profileImagePath)) {
                unlink(ROOT_PATH . '/' . $profileImagePath);
            }
            $setupError = implode('<br>', $errors);
        }
    }
}

// Procesar login normal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'login') {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Token de seguridad inválido. Recarga la página e intenta nuevamente.';
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $redirectTo = $_POST['redirect'] ?? '';
        
        if (empty($username) || empty($password)) {
            $error = 'Por favor, completa todos los campos';
        } else {
            $result = $authManager->login($username, $password);
            
            if ($result['success']) {
                // Si hay redirect personalizado (ej: desde QR), usarlo
                if (!empty($redirectTo) && strpos($redirectTo, BASE_URL) === 0) {
                    redirect($redirectTo);
                } else {
                    // Verificar si necesita seleccionar área
                    redirect(BASE_URL . '/select-area.php');
                }
            } else {
                $error = $result['message'];
            }
        }
    }
}

// Obtener mensajes flash
$flashMessages = getFlashMessages();

$pageTitle = 'Iniciar Sesión';
?>
<!DOCTYPE html>
<html lang="es" data-bs-theme="<?= $_COOKIE['theme'] ?? 'light' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?> - <?= APP_NAME ?></title>
    
    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="<?= BASE_URL ?>/favicon.ico">
    <link rel="shortcut icon" type="image/x-icon" href="<?= BASE_URL ?>/favicon.ico">
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
    
    <style>
        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, var(--primary-gradient-start, #667eea), var(--primary-gradient-end, #764ba2));
        }
        
        .login-container {
            width: 100%;
            max-width: 420px;
            padding: 2rem;
        }
        
        .login-card {
            background: white;
            border-radius: 1rem;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2);
            overflow: hidden;
        }
        
        .login-header {
            background: linear-gradient(135deg, var(--primary-gradient-start, #667eea), var(--primary-gradient-end, #764ba2));
            color: white;
            padding: 2rem;
            text-align: center;
        }
        
        .login-header h1 {
            font-size: 1.5rem;
            margin-bottom: 0.5rem;
        }
        
        .login-header .logo-icon {
            font-size: 3rem;
            margin-bottom: 0.5rem;
        }
        
        .login-body {
            padding: 2rem;
        }
        
        .form-control:focus {
            border-color: var(--primary-gradient-start, #667eea);
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        }
        
        .btn-login {
            background: linear-gradient(135deg, var(--primary-gradient-start, #667eea), var(--primary-gradient-end, #764ba2));
            border: none;
            color: white;
            padding: 0.75rem 1.5rem;
            font-weight: 600;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
            color: white;
        }
        
        .input-group-text {
            background-color: #f8f9fa;
            border-right: none;
        }
        
        .form-control {
            border-left: none;
        }
        
        .input-group .form-control:focus {
            border-left: none;
        }
        
        .input-group:focus-within .input-group-text {
            border-color: var(--primary-gradient-start, #667eea);
        }
        
        .password-toggle {
            cursor: pointer;
            border-left: none;
        }
        
        .password-toggle:hover {
            background-color: #e9ecef;
        }
        
        /* Estilos para el preview de imagen de perfil */
        .profile-preview-container {
            display: flex;
            justify-content: center;
        }
        
        .profile-preview {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea, #764ba2);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 3rem;
            overflow: hidden;
            border: 4px solid #e9ecef;
            transition: all 0.3s ease;
        }
        
        .profile-preview:hover {
            border-color: #667eea;
        }
        
        .profile-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .profile-image-upload .btn {
            margin: 0 2px;
        }
        
        /* =====================================================
           TEMA OSCURO / DARK MODE - Login
           ===================================================== */
        
        [data-bs-theme="dark"] body {
            background: linear-gradient(135deg, #1a1d3a, #2d1f47);
        }
        
        [data-bs-theme="dark"] .login-card {
            background: var(--bs-body-bg);
            border: 1px solid var(--bs-border-color);
        }
        
        [data-bs-theme="dark"] .login-body {
            background: var(--bs-body-bg);
        }
        
        [data-bs-theme="dark"] .form-label {
            color: var(--bs-body-color);
        }
        
        [data-bs-theme="dark"] .input-group-text {
            background-color: var(--bs-tertiary-bg);
            border-color: var(--bs-border-color);
            color: var(--bs-body-color);
        }
        
        [data-bs-theme="dark"] .form-control {
            background-color: var(--bs-body-bg);
            border-color: var(--bs-border-color);
            color: var(--bs-body-color);
        }
        
        [data-bs-theme="dark"] .form-control::placeholder {
            color: var(--bs-secondary-color);
        }
        
        [data-bs-theme="dark"] .password-toggle:hover {
            background-color: var(--bs-tertiary-bg);
        }
        
        [data-bs-theme="dark"] .profile-preview {
            border-color: var(--bs-border-color);
        }
        
        [data-bs-theme="dark"] .profile-preview:hover {
            border-color: #8da9ff;
        }
        
        [data-bs-theme="dark"] .modal-content {
            background-color: var(--bs-body-bg);
            border-color: var(--bs-border-color);
        }
        
        [data-bs-theme="dark"] .modal-header {
            border-bottom-color: var(--bs-border-color);
        }
        
        [data-bs-theme="dark"] .modal-footer {
            border-top-color: var(--bs-border-color);
        }
        
        [data-bs-theme="dark"] .alert-info {
            background-color: rgba(23, 162, 184, 0.2);
            color: #6edff6;
            border-color: rgba(23, 162, 184, 0.3);
        }
        
        /* Botón toggle tema */
        .theme-toggle-login {
            position: fixed;
            top: 1rem;
            right: 1rem;
            width: 44px;
            height: 44px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.2);
            border: none;
            color: white;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            transition: all 0.3s ease;
            z-index: 1000;
        }
        
        .theme-toggle-login:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: scale(1.1);
        }
        
        [data-bs-theme="dark"] .theme-toggle-login {
            background: rgba(0, 0, 0, 0.3);
        }
        
        [data-bs-theme="dark"] .theme-toggle-login:hover {
            background: rgba(0, 0, 0, 0.5);
        }
    </style>
</head>
<body>
    <!-- Botón toggle tema -->
    <button class="theme-toggle-login" onclick="toggleTheme()" title="Cambiar tema">
        <i class="bi bi-sun-fill" id="themeIconLight"></i>
        <i class="bi bi-moon-fill d-none" id="themeIconDark"></i>
    </button>
    
    <div class="login-container">
        <!-- Mensajes Flash -->
        <?php foreach ($flashMessages as $flash): ?>
        <div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : $flash['type'] ?> alert-dismissible fade show mb-3" role="alert">
            <?= htmlspecialchars($flash['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endforeach; ?>
        
        <div class="login-card">
            <div class="login-header">
                <i class="bi bi-car-front logo-icon d-block"></i>
                <h1><?= APP_NAME ?></h1>
                <p class="mb-0 opacity-75">Sistema de Gestión Vehicular</p>
            </div>
            
            <div class="login-body">
                <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="bi bi-exclamation-triangle me-2"></i><?= htmlspecialchars($error) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>
                
                <form method="POST" action="" autocomplete="off">
                    <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                    <input type="hidden" name="action" value="login">
                    
                    <div class="mb-3">
                        <label for="username" class="form-label">Usuario o Email</label>
                        <div class="input-group">
                            <span class="input-group-text">
                                <i class="bi bi-person"></i>
                            </span>
                            <input type="text" class="form-control" id="username" name="username" 
                                   placeholder="Ingresa tu usuario o email"
                                   value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                                   required autofocus>
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <label for="password" class="form-label">Contraseña</label>
                        <div class="input-group">
                            <span class="input-group-text">
                                <i class="bi bi-lock"></i>
                            </span>
                            <input type="password" class="form-control" id="password" name="password" 
                                   placeholder="Ingresa tu contraseña" required>
                            <span class="input-group-text password-toggle" onclick="togglePassword('password', this)">
                                <i class="bi bi-eye"></i>
                            </span>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-login w-100">
                        <i class="bi bi-box-arrow-in-right me-2"></i>Iniciar Sesión
                    </button>
                </form>
            </div>
        </div>
        
        <p class="text-center text-white mt-4 mb-0">
            <small>
                Hecho con <i class="fas fa-heart text-danger"></i> por 
                <a href="https://github.com/digiraldo" target="_blank" class="text-white">
                    <i class="fab fa-github me-1"></i>DiGiraldo
                </a>
            </small>
        </p>
    </div>
    
    <!-- Modal Setup Inicial - Se muestra cuando no hay usuarios -->
    <?php if (!$hasUsers): ?>
    <div class="modal fade" id="setupModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header" style="background: linear-gradient(135deg, #667eea, #764ba2); color: white;">
                    <h5 class="modal-title">
                        <i class="bi bi-gear-fill me-2"></i>Configuración Inicial
                    </h5>
                </div>
                <form method="POST" action="" autocomplete="off" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                    <input type="hidden" name="action" value="setup">
                    
                    <div class="modal-body">
                        <div class="alert alert-info">
                            <i class="bi bi-info-circle me-2"></i>
                            <strong>¡Bienvenido a <?= APP_NAME ?>!</strong><br>
                            No se encontraron usuarios. Crea el usuario administrador principal (Owner) para comenzar.
                        </div>
                        
                        <?php if ($setupError): ?>
                        <div class="alert alert-danger">
                            <i class="bi bi-exclamation-triangle me-2"></i><?= $setupError ?>
                        </div>
                        <?php endif; ?>
                        
                        <div class="row">
                            <!-- Columna izquierda: Imagen de perfil -->
                            <div class="col-md-4 text-center mb-3">
                                <label class="form-label d-block">Imagen de Perfil</label>
                                <div class="profile-image-upload">
                                    <div class="profile-preview-container mb-2">
                                        <div id="profilePreview" class="profile-preview">
                                            <i class="bi bi-person-fill"></i>
                                        </div>
                                    </div>
                                    <input type="file" class="d-none" id="setup_profile_image" name="profile_image" 
                                           accept="image/jpeg,image/png,image/gif,image/webp">
                                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="document.getElementById('setup_profile_image').click()">
                                        <i class="bi bi-camera me-1"></i>Seleccionar
                                    </button>
                                    <button type="button" class="btn btn-outline-danger btn-sm d-none" id="removeImageBtn" onclick="removeProfileImage()">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </div>
                                <small class="text-muted d-block mt-1">JPG, PNG, GIF o WebP. Máx 2MB</small>
                            </div>
                            
                            <!-- Columna derecha: Datos del usuario -->
                            <div class="col-md-8">
                                <div class="mb-3">
                                    <label for="setup_full_name" class="form-label">Nombre Completo</label>
                                    <input type="text" class="form-control" id="setup_full_name" name="full_name" 
                                           value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>"
                                           placeholder="Ej: Juan Pérez García">
                                    <small class="text-muted">Opcional, pero recomendado</small>
                                </div>
                        
                                <div class="mb-3">
                                    <label for="setup_username" class="form-label">
                                        Nombre de Usuario <span class="text-danger">*</span>
                                    </label>
                                    <input type="text" class="form-control" id="setup_username" name="username" required
                                           value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                                           placeholder="Ej: admin" minlength="3" pattern="[a-zA-Z0-9_]+">
                                    <small class="text-muted">Mínimo 3 caracteres. Solo letras, números y guiones bajos.</small>
                                </div>
                        
                                <div class="mb-3">
                                    <label for="setup_email" class="form-label">
                                        Email <span class="text-danger">*</span>
                                    </label>
                                    <input type="email" class="form-control" id="setup_email" name="email" required
                                           value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                                           placeholder="admin@example.com">
                                </div>
                        
                                <div class="mb-3">
                                    <label for="setup_password" class="form-label">
                                        Contraseña <span class="text-danger">*</span>
                                    </label>
                                    <div class="input-group">
                                        <input type="password" class="form-control" id="setup_password" name="password" required
                                               placeholder="Mínimo 6 caracteres" minlength="6">
                                        <button class="btn btn-outline-secondary" type="button" 
                                                onclick="togglePassword('setup_password', this)">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                    </div>
                                </div>
                        
                                <div class="mb-3">
                                    <label for="setup_confirm_password" class="form-label">
                                        Confirmar Contraseña <span class="text-danger">*</span>
                                    </label>
                                    <div class="input-group">
                                        <input type="password" class="form-control" id="setup_confirm_password" name="confirm_password" required
                                               placeholder="Repite la contraseña">
                                        <button class="btn btn-outline-secondary" type="button" 
                                                onclick="togglePassword('setup_confirm_password', this)">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-person-plus me-2"></i>Crear Usuario Owner
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Bootstrap JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
    // Mostrar modal de setup automáticamente si no hay usuarios
    document.addEventListener('DOMContentLoaded', function() {
        <?php if (!$hasUsers): ?>
        const setupModal = new bootstrap.Modal(document.getElementById('setupModal'));
        setupModal.show();
        <?php endif; ?>
    });
    
    // Toggle visibilidad de contraseña
    function togglePassword(inputId, button) {
        const input = document.getElementById(inputId);
        const icon = button.querySelector('i');
        
        if (input.type === 'password') {
            input.type = 'text';
            icon.classList.remove('bi-eye');
            icon.classList.add('bi-eye-slash');
        } else {
            input.type = 'password';
            icon.classList.remove('bi-eye-slash');
            icon.classList.add('bi-eye');
        }
    }
    
    // Validación de confirmación de contraseña
    document.getElementById('setup_confirm_password')?.addEventListener('input', function() {
        const password = document.getElementById('setup_password').value;
        const confirmPassword = this.value;
        
        if (password !== confirmPassword) {
            this.setCustomValidity('Las contraseñas no coinciden');
        } else {
            this.setCustomValidity('');
        }
    });
    
    // Preview de imagen de perfil
    document.getElementById('setup_profile_image')?.addEventListener('change', function(e) {
        const file = e.target.files[0];
        const preview = document.getElementById('profilePreview');
        const removeBtn = document.getElementById('removeImageBtn');
        
        if (file) {
            // Validar tipo de archivo
            const allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            if (!allowedTypes.includes(file.type)) {
                alert('Tipo de archivo no permitido. Usa JPG, PNG, GIF o WebP');
                this.value = '';
                return;
            }
            
            // Validar tamaño (2MB)
            if (file.size > 2 * 1024 * 1024) {
                alert('La imagen no debe superar 2MB');
                this.value = '';
                return;
            }
            
            // Mostrar preview
            const reader = new FileReader();
            reader.onload = function(e) {
                preview.innerHTML = '<img src="' + e.target.result + '" alt="Preview">';
                removeBtn.classList.remove('d-none');
            };
            reader.readAsDataURL(file);
        }
    });
    
    // Remover imagen seleccionada
    function removeProfileImage() {
        const input = document.getElementById('setup_profile_image');
        const preview = document.getElementById('profilePreview');
        const removeBtn = document.getElementById('removeImageBtn');
        
        input.value = '';
        preview.innerHTML = '<i class="bi bi-person-fill"></i>';
        removeBtn.classList.add('d-none');
    }
    
    // =====================================================
    // TEMA CLARO/OSCURO - Bootstrap 5.3
    // =====================================================
    
    function getCurrentTheme() {
        return document.documentElement.getAttribute('data-bs-theme') || 'light';
    }
    
    function setTheme(theme) {
        document.documentElement.setAttribute('data-bs-theme', theme);
        const d = new Date();
        d.setTime(d.getTime() + (365 * 24 * 60 * 60 * 1000));
        document.cookie = `theme=${theme};expires=${d.toUTCString()};path=/`;
        updateThemeIcons(theme);
    }
    
    function toggleTheme() {
        const currentTheme = getCurrentTheme();
        const newTheme = currentTheme === 'light' ? 'dark' : 'light';
        setTheme(newTheme);
    }
    
    function updateThemeIcons(theme) {
        const lightIcon = document.getElementById('themeIconLight');
        const darkIcon = document.getElementById('themeIconDark');
        
        if (lightIcon && darkIcon) {
            if (theme === 'dark') {
                lightIcon.classList.add('d-none');
                darkIcon.classList.remove('d-none');
            } else {
                lightIcon.classList.remove('d-none');
                darkIcon.classList.add('d-none');
            }
        }
    }
    
    // Inicializar tema al cargar
    document.addEventListener('DOMContentLoaded', function() {
        const themeCookie = document.cookie.split('; ').find(row => row.startsWith('theme='));
        if (themeCookie) {
            const theme = themeCookie.split('=')[1];
            updateThemeIcons(theme);
        } else if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
            setTheme('dark');
        }
    });
    </script>
</body>
</html>
