<?php
/**
 * CarTracker - Perfil de Usuario
 * 
 * @package CarTracker
 * @version 1.0.0
 */

require_once __DIR__ . '/config.php';

// Verificar autenticación
Middleware::requireAuth();

$auth = new Auth();
$currentUser = $auth->getCurrentUser();

$success = '';
$error = '';

// Procesar actualización de perfil
if (Middleware::isPost()) {
    Middleware::requireCsrf();
    
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update_profile') {
        $result = $auth->updateProfile([
            'name' => $_POST['name'] ?? '',
            'email' => $_POST['email'] ?? '',
            'phone' => $_POST['phone'] ?? ''
        ]);
        
        if ($result['success']) {
            $success = $result['message'];
            $currentUser = $auth->getCurrentUser();
        } else {
            $error = $result['message'];
        }
    }
    
    if ($action === 'change_password') {
        $result = $auth->changePassword(
            $_POST['current_password'] ?? '',
            $_POST['new_password'] ?? ''
        );
        
        if ($_POST['new_password'] !== $_POST['confirm_password']) {
            $error = 'Las contraseñas no coinciden.';
        } elseif ($result['success']) {
            $success = $result['message'];
        } else {
            $error = $result['message'];
        }
    }
}

// Obtener datos completos del usuario
$jsonHandler = new JsonHandler();
$userData = $jsonHandler->findById('users', $currentUser['id']);

$pageTitle = 'Mi Perfil';
include __DIR__ . '/views/layout/header.php';
?>

<!-- Page Header -->
<div class="page-header">
    <h1 class="page-title">Mi Perfil</h1>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/dashboard.php">Dashboard</a></li>
            <li class="breadcrumb-item active">Mi Perfil</li>
        </ol>
    </nav>
</div>

<!-- Alerts -->
<?php if ($success): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <i class="bi bi-check-circle me-2"></i><?= htmlspecialchars($success) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <i class="bi bi-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="row g-4">
    <!-- Profile Card -->
    <div class="col-lg-4">
        <div class="card">
            <div class="card-body text-center">
                <div class="user-avatar mx-auto mb-3" style="width: 100px; height: 100px; font-size: 2.5rem;">
                    <?= strtoupper(substr($currentUser['name'] ?? 'U', 0, 1)) ?>
                </div>
                <h4 class="mb-1"><?= htmlspecialchars($currentUser['name'] ?? '') ?></h4>
                <p class="text-muted mb-2"><?= htmlspecialchars($currentUser['email'] ?? '') ?></p>
                <span class="badge bg-<?= ROLES[$currentUser['role']]['level'] >= 100 ? 'danger' : (ROLES[$currentUser['role']]['level'] >= 50 ? 'warning' : 'secondary') ?>">
                    <?= ROLES[$currentUser['role']]['name'] ?? 'Usuario' ?>
                </span>
                
                <hr class="my-4">
                
                <div class="text-start">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Usuario</span>
                        <span>@<?= htmlspecialchars($userData['username'] ?? '') ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Teléfono</span>
                        <span><?= htmlspecialchars($userData['phone'] ?? 'No especificado') ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Último acceso</span>
                        <span>
                            <?= $userData['last_login'] ? date('d/m/Y H:i', strtotime($userData['last_login'])) : 'Primera vez' ?>
                        </span>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span class="text-muted">Miembro desde</span>
                        <span><?= date('d/m/Y', strtotime($userData['created_at'] ?? 'now')) ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Edit Profile -->
    <div class="col-lg-8">
        <!-- Update Profile Form -->
        <div class="card mb-4">
            <div class="card-header bg-transparent">
                <h5 class="card-title mb-0">
                    <i class="bi bi-person-gear me-2"></i>
                    Información Personal
                </h5>
            </div>
            <div class="card-body">
                <form method="POST" action="">
                    <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                    <input type="hidden" name="action" value="update_profile">
                    
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="name" class="form-label">Nombre Completo</label>
                            <input type="text" 
                                   class="form-control" 
                                   id="name" 
                                   name="name" 
                                   value="<?= htmlspecialchars($userData['name'] ?? '') ?>"
                                   required>
                        </div>
                        
                        <div class="col-md-6">
                            <label for="email" class="form-label">Email</label>
                            <input type="email" 
                                   class="form-control" 
                                   id="email" 
                                   name="email" 
                                   value="<?= htmlspecialchars($userData['email'] ?? '') ?>"
                                   required>
                        </div>
                        
                        <div class="col-md-6">
                            <label for="phone" class="form-label">Teléfono</label>
                            <input type="tel" 
                                   class="form-control" 
                                   id="phone" 
                                   name="phone" 
                                   value="<?= htmlspecialchars($userData['phone'] ?? '') ?>">
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Username</label>
                            <input type="text" 
                                   class="form-control" 
                                   value="@<?= htmlspecialchars($userData['username'] ?? '') ?>"
                                   disabled>
                            <small class="text-muted">El username no se puede cambiar</small>
                        </div>
                    </div>
                    
                    <div class="mt-4">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check-lg me-2"></i>Guardar Cambios
                        </button>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Change Password Form -->
        <div class="card">
            <div class="card-header bg-transparent">
                <h5 class="card-title mb-0">
                    <i class="bi bi-shield-lock me-2"></i>
                    Cambiar Contraseña
                </h5>
            </div>
            <div class="card-body">
                <form method="POST" action="">
                    <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                    <input type="hidden" name="action" value="change_password">
                    
                    <div class="row g-3">
                        <div class="col-md-12">
                            <label for="current_password" class="form-label">Contraseña Actual</label>
                            <input type="password" 
                                   class="form-control" 
                                   id="current_password" 
                                   name="current_password"
                                   required>
                        </div>
                        
                        <div class="col-md-6">
                            <label for="new_password" class="form-label">Nueva Contraseña</label>
                            <input type="password" 
                                   class="form-control" 
                                   id="new_password" 
                                   name="new_password"
                                   minlength="6"
                                   required>
                            <small class="text-muted">Mínimo 6 caracteres</small>
                        </div>
                        
                        <div class="col-md-6">
                            <label for="confirm_password" class="form-label">Confirmar Contraseña</label>
                            <input type="password" 
                                   class="form-control" 
                                   id="confirm_password" 
                                   name="confirm_password"
                                   minlength="6"
                                   required>
                        </div>
                    </div>
                    
                    <div class="mt-4">
                        <button type="submit" class="btn btn-warning">
                            <i class="bi bi-key me-2"></i>Cambiar Contraseña
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/views/layout/footer.php'; ?>
