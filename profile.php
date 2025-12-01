<?php
/**
 * profile.php - Mi Perfil
 * 
 * Página para que los usuarios vean y editen su propio perfil.
 * Accesible para cualquier usuario autenticado.
 */

require_once __DIR__ . '/config.php';

// Verificar autenticación
Middleware::requireAuth();

$pageTitle = 'Mi Perfil';

// Obtener datos del usuario actual
$authManager = new AuthManager();
$userId = $_SESSION['user_id'];
$user = $authManager->getUserById($userId);

if (!$user) {
    setFlashMessage('error', 'Error al cargar tu perfil');
    header('Location: ' . BASE_URL . '/dashboard.php');
    exit;
}

// Obtener áreas asignadas con roles contextuales
$userAreas = Middleware::getUserAreaAssignments($userId);

require_once ROOT_PATH . '/views/layout/header.php';
?>

<div class="container-fluid">
    <!-- Encabezado -->
    <div class="mb-4">
        <h1 class="h3 mb-0">
            <i class="bi bi-person-circle me-2"></i>Mi Perfil
        </h1>
        <p class="text-muted mb-0">Visualiza y edita tu información personal</p>
    </div>
    
    <!-- Alertas dinámicas -->
    <div id="alertContainer"></div>
    
    <!-- Alertas de flash -->
    <?php $flashMessages = getFlashMessages(); ?>
    <?php foreach ($flashMessages as $flashMessage): ?>
    <div class="alert alert-<?= $flashMessage['type'] === 'error' ? 'danger' : $flashMessage['type'] ?> alert-dismissible fade show">
        <i class="bi bi-<?= $flashMessage['type'] === 'success' ? 'check-circle' : 'exclamation-triangle' ?> me-2"></i>
        <?= htmlspecialchars($flashMessage['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endforeach; ?>
    
    <div class="row">
        <!-- Columna izquierda: Tarjeta de perfil -->
        <div class="col-lg-4 mb-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body text-center pt-5">
                    <!-- Avatar -->
                    <div class="position-relative d-inline-block mb-4">
                        <?php if (!empty($user['profile_image']) && file_exists(ROOT_PATH . '/' . $user['profile_image'])): ?>
                            <img src="<?= BASE_URL ?>/<?= htmlspecialchars($user['profile_image']) ?>?t=<?= time() ?>" 
                                 alt="<?= htmlspecialchars($user['full_name'] ?? $user['username']) ?>" 
                                 class="profile-avatar"
                                 id="currentAvatar">
                        <?php else: ?>
                            <div class="profile-avatar-initial" id="currentAvatarInitial">
                                <?= strtoupper(substr($user['username'], 0, 1)) ?>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Botón de cambiar foto -->
                        <button type="button" class="btn btn-primary btn-sm rounded-circle position-absolute"
                                style="bottom: 5px; right: 5px; width: 36px; height: 36px;"
                                onclick="document.getElementById('avatarInput').click()"
                                title="Cambiar foto">
                            <i class="bi bi-camera-fill"></i>
                        </button>
                        <input type="file" id="avatarInput" class="d-none" 
                               accept="image/jpeg,image/png,image/gif,image/webp">
                    </div>
                    
                    <h4 class="mb-1"><?= htmlspecialchars($user['full_name'] ?? $user['username']) ?></h4>
                    <p class="text-muted mb-2">@<?= htmlspecialchars($user['username']) ?></p>
                    
                    <!-- Rol badge (contextual según área actual) -->
                    <?php
                    // Obtener el rol contextual del usuario en el área actual
                    $contextualRole = Middleware::getCurrentAreaRole() ?? $user['role'];
                    $roleBadges = [
                        'owner' => ['bg' => 'danger', 'icon' => 'shield-fill', 'text' => 'Super Admin'],
                        'primary_admin' => ['bg' => 'warning', 'icon' => 'star-fill', 'text' => 'Admin Principal'],
                        'admin' => ['bg' => 'success', 'icon' => 'shield-check', 'text' => 'Administrador'],
                        'editor' => ['bg' => 'info', 'icon' => 'pencil-square', 'text' => 'Editor']
                    ];
                    $badge = $roleBadges[$contextualRole] ?? ['bg' => 'secondary', 'icon' => 'person', 'text' => ucfirst($contextualRole)];
                    ?>
                    <span class="badge bg-<?= $badge['bg'] ?> mb-3">
                        <i class="bi bi-<?= $badge['icon'] ?> me-1"></i><?= $badge['text'] ?>
                    </span>
                    <?php if ($contextualRole !== $user['role'] && $user['role'] !== 'owner'): ?>
                    <div class="small text-muted mb-3">
                        <i class="bi bi-info-circle me-1"></i>
                        Rol en el área actual
                    </div>
                    <?php endif; ?>
                    
                    <hr>
                    
                    <!-- Info de contacto -->
                    <div class="text-start">
                        <p class="mb-2">
                            <i class="bi bi-envelope text-primary me-2"></i>
                            <?= htmlspecialchars($user['email']) ?>
                        </p>
                        <?php if (!empty($user['phone'])): ?>
                        <p class="mb-2">
                            <i class="bi bi-telephone text-primary me-2"></i>
                            <?= htmlspecialchars($user['phone']) ?>
                        </p>
                        <?php endif; ?>
                        <p class="mb-2">
                            <i class="bi bi-calendar-event text-primary me-2"></i>
                            Miembro desde: <?= date('d/m/Y', strtotime($user['created_at'])) ?>
                        </p>
                        <?php if (!empty($user['last_login'])): ?>
                        <p class="mb-0">
                            <i class="bi bi-clock text-primary me-2"></i>
                            Último acceso: <?= date('d/m/Y H:i', strtotime($user['last_login'])) ?>
                        </p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Columna derecha: Formularios -->
        <div class="col-lg-8">
            <!-- Información Personal -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-transparent">
                    <h5 class="mb-0">
                        <i class="bi bi-person me-2"></i>Información Personal
                    </h5>
                </div>
                <div class="card-body">
                    <form id="profileForm">
                        <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                        <input type="hidden" name="id" value="<?= $userId ?>">
                        <input type="hidden" name="action" value="update">
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="fullName" class="form-label">Nombre Completo</label>
                                <input type="text" class="form-control" id="fullName" name="full_name" 
                                       value="<?= htmlspecialchars($user['full_name'] ?? '') ?>"
                                       placeholder="Ej: Juan Pérez García">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="email" class="form-label">Email</label>
                                <input type="email" class="form-control" id="email" name="email" 
                                       value="<?= htmlspecialchars($user['email']) ?>" required>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="username" class="form-label">Nombre de Usuario</label>
                                <div class="input-group">
                                    <span class="input-group-text">@</span>
                                    <input type="text" class="form-control" id="username" 
                                           value="<?= htmlspecialchars($user['username']) ?>" readonly
                                           title="El nombre de usuario no se puede cambiar">
                                </div>
                                <small class="text-muted">El nombre de usuario no se puede modificar</small>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="phone" class="form-label">Teléfono</label>
                                <input type="tel" class="form-control" id="phone" name="phone" 
                                       value="<?= htmlspecialchars($user['phone'] ?? '') ?>"
                                       placeholder="+52 555 123 4567">
                            </div>
                        </div>
                        
                        <div class="text-end">
                            <button type="submit" class="btn btn-primary" id="saveProfileBtn">
                                <i class="bi bi-check-lg me-1"></i>Guardar Cambios
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Cambiar Contraseña -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-transparent">
                    <h5 class="mb-0">
                        <i class="bi bi-key me-2"></i>Cambiar Contraseña
                    </h5>
                </div>
                <div class="card-body">
                    <form id="passwordForm">
                        <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                        <input type="hidden" name="id" value="<?= $userId ?>">
                        <input type="hidden" name="action" value="change_password">
                        
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label for="currentPassword" class="form-label">Contraseña Actual</label>
                                <div class="input-group">
                                    <input type="password" class="form-control" id="currentPassword" 
                                           name="current_password" required>
                                    <button class="btn btn-outline-secondary" type="button" 
                                            onclick="togglePassword('currentPassword')">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label for="newPassword" class="form-label">Nueva Contraseña</label>
                                <div class="input-group">
                                    <input type="password" class="form-control" id="newPassword" 
                                           name="new_password" required minlength="6">
                                    <button class="btn btn-outline-secondary" type="button" 
                                            onclick="togglePassword('newPassword')">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </div>
                                <small class="text-muted">Mínimo 6 caracteres</small>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label for="confirmPassword" class="form-label">Confirmar Contraseña</label>
                                <div class="input-group">
                                    <input type="password" class="form-control" id="confirmPassword" 
                                           name="confirm_password" required minlength="6">
                                    <button class="btn btn-outline-secondary" type="button" 
                                            onclick="togglePassword('confirmPassword')">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                        
                        <div class="text-end">
                            <button type="submit" class="btn btn-warning" id="changePasswordBtn">
                                <i class="bi bi-key me-1"></i>Cambiar Contraseña
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Áreas Asignadas -->
            <?php if ($user['role'] !== 'owner'): ?>
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-transparent">
                    <h5 class="mb-0">
                        <i class="bi bi-building me-2"></i>Mis Áreas y Roles
                    </h5>
                </div>
                <div class="card-body">
                    <?php if (empty($userAreas)): ?>
                        <div class="text-center py-4">
                            <i class="bi bi-building fs-1 text-muted mb-2 d-block"></i>
                            <p class="text-muted mb-0">No tienes áreas asignadas actualmente.</p>
                            <small class="text-muted">Contacta al administrador para que te asigne a un área.</small>
                        </div>
                    <?php else: ?>
                        <div class="row g-3">
                            <?php foreach ($userAreas as $area): ?>
                            <?php
                            $areaBadge = $roleBadges[$area['role']] ?? ['bg' => 'secondary', 'icon' => 'person'];
                            ?>
                            <div class="col-md-6">
                                <div class="d-flex align-items-center p-3 rounded" 
                                     style="background-color: <?= htmlspecialchars($area['color']) ?>15;">
                                    <div class="area-badge me-3" 
                                         style="background-color: <?= htmlspecialchars($area['color']) ?>; width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white;">
                                        <i class="bi bi-building"></i>
                                    </div>
                                    <div class="flex-grow-1">
                                        <div class="fw-semibold"><?= htmlspecialchars($area['name']) ?></div>
                                        <span class="badge bg-<?= $areaBadge['bg'] ?> bg-opacity-75">
                                            <i class="bi bi-<?= $areaBadge['icon'] ?> me-1"></i>
                                            <?= htmlspecialchars($area['role_name']) ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php else: ?>
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-transparent">
                    <h5 class="mb-0">
                        <i class="bi bi-building me-2"></i>Acceso a Áreas
                    </h5>
                </div>
                <div class="card-body">
                    <div class="d-flex align-items-center p-3 rounded bg-danger bg-opacity-10">
                        <div class="me-3" style="width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background-color: var(--bs-danger); color: white;">
                            <i class="bi bi-globe"></i>
                        </div>
                        <div>
                            <div class="fw-semibold">Acceso Total</div>
                            <small class="text-muted">Como Owner, tienes acceso a todas las áreas del sistema.</small>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
/* Avatar de perfil */
.profile-avatar {
    width: 150px;
    height: 150px;
    border-radius: 50%;
    object-fit: cover;
    border: 4px solid #e9ecef;
}

.profile-avatar-initial {
    width: 150px;
    height: 150px;
    border-radius: 50%;
    background: linear-gradient(135deg, #667eea, #764ba2);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 4rem;
    font-weight: bold;
    border: 4px solid #e9ecef;
}

/* =====================================================
   TEMA OSCURO / DARK MODE - Profile.php
   ===================================================== */

[data-bs-theme="dark"] .profile-avatar,
[data-bs-theme="dark"] .profile-avatar-initial {
    border-color: var(--bs-border-color);
}

[data-bs-theme="dark"] .card {
    border: 1px solid var(--bs-border-color);
}

[data-bs-theme="dark"] .input-group-text {
    background-color: var(--bs-tertiary-bg);
    border-color: var(--bs-border-color);
}

[data-bs-theme="dark"] .btn-outline-secondary {
    color: var(--bs-body-color);
    border-color: var(--bs-border-color);
}

[data-bs-theme="dark"] .btn-outline-secondary:hover {
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-body-color);
}

[data-bs-theme="dark"] .form-control:read-only {
    background-color: var(--bs-tertiary-bg);
}

[data-bs-theme="dark"] .bg-danger.bg-opacity-10 {
    background-color: rgba(220, 53, 69, 0.15) !important;
}
</style>

<script>
const baseUrl = '<?= BASE_URL ?>';
const csrfToken = '<?= generateCsrfToken() ?>';

document.addEventListener('DOMContentLoaded', function() {
    // Formulario de perfil
    document.getElementById('profileForm')?.addEventListener('submit', async function(e) {
        e.preventDefault();
        await saveProfile();
    });
    
    // Formulario de contraseña
    document.getElementById('passwordForm')?.addEventListener('submit', async function(e) {
        e.preventDefault();
        await changePassword();
    });
    
    // Cambio de avatar
    document.getElementById('avatarInput')?.addEventListener('change', async function(e) {
        const file = e.target.files[0];
        if (file) {
            await uploadAvatar(file);
        }
    });
});

function togglePassword(inputId) {
    const input = document.getElementById(inputId);
    const icon = input.nextElementSibling?.querySelector('i');
    
    if (input.type === 'password') {
        input.type = 'text';
        if (icon) {
            icon.classList.remove('bi-eye');
            icon.classList.add('bi-eye-slash');
        }
    } else {
        input.type = 'password';
        if (icon) {
            icon.classList.remove('bi-eye-slash');
            icon.classList.add('bi-eye');
        }
    }
}

async function saveProfile() {
    const btn = document.getElementById('saveProfileBtn');
    const originalText = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Guardando...';
    
    try {
        const formData = {
            action: 'update',
            csrf_token: csrfToken,
            id: '<?= $userId ?>',
            full_name: document.getElementById('fullName').value,
            email: document.getElementById('email').value,
            phone: document.getElementById('phone').value
        };
        
        const response = await fetch(`${baseUrl}/api/users.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify(formData)
        });
        
        const data = await response.json();
        
        if (data.success) {
            showAlert('Perfil actualizado exitosamente', 'success');
            
            // Actualizar nombre en la página
            const newName = document.getElementById('fullName').value || '<?= htmlspecialchars($user['username']) ?>';
            document.querySelector('.col-lg-4 h4')?.textContent && 
                (document.querySelector('.col-lg-4 h4').textContent = newName);
        } else {
            showAlert(data.message || 'Error al actualizar el perfil', 'danger');
        }
    } catch (error) {
        console.error('Error:', error);
        showAlert('Error al actualizar el perfil', 'danger');
    } finally {
        btn.disabled = false;
        btn.innerHTML = originalText;
    }
}

async function changePassword() {
    const newPassword = document.getElementById('newPassword').value;
    const confirmPassword = document.getElementById('confirmPassword').value;
    
    if (newPassword !== confirmPassword) {
        showAlert('Las contraseñas no coinciden', 'danger');
        return;
    }
    
    const btn = document.getElementById('changePasswordBtn');
    const originalText = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Cambiando...';
    
    try {
        const formData = {
            action: 'change_password',
            csrf_token: csrfToken,
            id: '<?= $userId ?>',
            current_password: document.getElementById('currentPassword').value,
            new_password: newPassword,
            confirm_password: confirmPassword
        };
        
        const response = await fetch(`${baseUrl}/api/users.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify(formData)
        });
        
        const data = await response.json();
        
        if (data.success) {
            showAlert('Contraseña actualizada exitosamente', 'success');
            document.getElementById('passwordForm').reset();
        } else {
            showAlert(data.message || 'Error al cambiar la contraseña', 'danger');
        }
    } catch (error) {
        console.error('Error:', error);
        showAlert('Error al cambiar la contraseña', 'danger');
    } finally {
        btn.disabled = false;
        btn.innerHTML = originalText;
    }
}

async function uploadAvatar(file) {
    // Validar tipo
    const allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    if (!allowedTypes.includes(file.type)) {
        showAlert('Tipo de archivo no permitido. Usa JPG, PNG, GIF o WebP.', 'danger');
        return;
    }
    
    // Validar tamaño
    if (file.size > 2 * 1024 * 1024) {
        showAlert('La imagen no debe superar 2MB', 'danger');
        return;
    }
    
    const formData = new FormData();
    formData.append('action', 'upload_image');
    formData.append('csrf_token', csrfToken);
    formData.append('id', '<?= $userId ?>');
    formData.append('profile_image', file);
    
    try {
        showAlert('Subiendo imagen...', 'info');
        
        const response = await fetch(`${baseUrl}/api/users.php`, {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        
        if (data.success) {
            showAlert('Imagen de perfil actualizada exitosamente', 'success');
            
            // Actualizar preview
            const avatarContainer = document.querySelector('.position-relative.d-inline-block');
            const currentAvatar = document.getElementById('currentAvatar');
            const currentInitial = document.getElementById('currentAvatarInitial');
            
            if (currentInitial) {
                currentInitial.remove();
            }
            
            if (currentAvatar) {
                currentAvatar.src = data.profile_image_url;
            } else {
                const newImg = document.createElement('img');
                newImg.id = 'currentAvatar';
                newImg.src = data.profile_image_url;
                newImg.alt = 'Avatar';
                newImg.className = 'profile-avatar';
                avatarContainer.insertBefore(newImg, avatarContainer.firstChild);
            }
            
            // Actualizar avatar en el header si existe
            const headerAvatar = document.querySelector('.top-navbar .rounded-circle');
            if (headerAvatar && headerAvatar.tagName === 'IMG') {
                headerAvatar.src = data.profile_image_url;
            }
        } else {
            showAlert(data.message || 'Error al subir la imagen', 'danger');
        }
    } catch (error) {
        console.error('Error:', error);
        showAlert('Error al subir la imagen', 'danger');
    }
    
    // Limpiar input
    document.getElementById('avatarInput').value = '';
}

function showAlert(message, type = 'info') {
    const container = document.getElementById('alertContainer');
    container.innerHTML = '';
    
    const alert = document.createElement('div');
    alert.className = `alert alert-${type} alert-dismissible fade show`;
    alert.innerHTML = `
        <i class="bi bi-${type === 'success' ? 'check-circle' : type === 'danger' ? 'exclamation-triangle' : 'info-circle'} me-2"></i>
        ${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;
    
    container.appendChild(alert);
    
    if (type !== 'info') {
        setTimeout(() => alert.remove(), 5000);
    }
}
</script>

<?php require_once ROOT_PATH . '/views/layout/footer.php'; ?>
