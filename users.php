<?php
/**
 * CarTracker - Gestión de Usuarios
 * 
 * Solo accesible para usuarios con rol Owner
 * 
 * @package CarTracker
 * @version 1.0.0
 */

require_once __DIR__ . '/config.php';

// Verificar autenticación y rol Owner
Middleware::requireOwner();

$auth = new Auth();
$userManager = new UserManager();

$success = '';
$error = '';

// Procesar acciones POST
if (Middleware::isPost()) {
    Middleware::requireCsrf();
    
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'create':
            $result = $userManager->create([
                'username' => $_POST['username'] ?? '',
                'email' => $_POST['email'] ?? '',
                'password' => $_POST['password'] ?? '',
                'name' => $_POST['name'] ?? '',
                'role' => $_POST['role'] ?? 'editor',
                'phone' => $_POST['phone'] ?? '',
                'status' => $_POST['status'] ?? 'active'
            ]);
            
            if ($result['success']) {
                setFlashMessage('success', $result['message']);
                header('Location: ' . BASE_URL . '/users.php');
                exit;
            } else {
                $error = $result['message'];
            }
            break;
            
        case 'update':
            $id = $_POST['user_id'] ?? '';
            $data = [
                'name' => $_POST['name'] ?? '',
                'email' => $_POST['email'] ?? '',
                'role' => $_POST['role'] ?? '',
                'phone' => $_POST['phone'] ?? '',
                'status' => $_POST['status'] ?? ''
            ];
            
            // Solo incluir password si se proporcionó
            if (!empty($_POST['password'])) {
                $data['password'] = $_POST['password'];
            }
            
            $result = $userManager->update($id, $data);
            
            if ($result['success']) {
                setFlashMessage('success', $result['message']);
                header('Location: ' . BASE_URL . '/users.php');
                exit;
            } else {
                $error = $result['message'];
            }
            break;
            
        case 'delete':
            $id = $_POST['user_id'] ?? '';
            $result = $userManager->delete($id, $auth->getUserId());
            
            if ($result['success']) {
                setFlashMessage('success', $result['message']);
            } else {
                setFlashMessage('error', $result['message']);
            }
            
            header('Location: ' . BASE_URL . '/users.php');
            exit;
            break;
    }
}

// Obtener todos los usuarios
$users = $userManager->getAll();
$countByRole = $userManager->countByRole();

$pageTitle = 'Gestión de Usuarios';
include __DIR__ . '/views/layout/header.php';
?>

<!-- Page Header -->
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
    <div>
        <h1 class="page-title">Gestión de Usuarios</h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item active">Usuarios</li>
            </ol>
        </nav>
    </div>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#userModal">
        <i class="bi bi-person-plus me-2"></i>Nuevo Usuario
    </button>
</div>

<!-- Error Alert -->
<?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <i class="bi bi-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- Statistics Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="card stat-card primary">
            <div class="card-body py-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-0 small">Total</p>
                        <h4 class="mb-0"><?= count($users) ?></h4>
                    </div>
                    <i class="bi bi-people fs-3 text-primary opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card stat-card danger">
            <div class="card-body py-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-0 small">Owners</p>
                        <h4 class="mb-0"><?= $countByRole['owner'] ?? 0 ?></h4>
                    </div>
                    <i class="bi bi-shield-check fs-3 text-danger opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card stat-card warning">
            <div class="card-body py-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-0 small">Admins</p>
                        <h4 class="mb-0"><?= $countByRole['admin'] ?? 0 ?></h4>
                    </div>
                    <i class="bi bi-person-badge fs-3 text-warning opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card stat-card secondary">
            <div class="card-body py-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-0 small">Editors</p>
                        <h4 class="mb-0"><?= $countByRole['editor'] ?? 0 ?></h4>
                    </div>
                    <i class="bi bi-person fs-3 text-secondary opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Users Table -->
<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover" id="usersTable">
                <thead>
                    <tr>
                        <th>Usuario</th>
                        <th>Email</th>
                        <th>Rol</th>
                        <th>Estado</th>
                        <th>Último Acceso</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center">
                                    <div class="user-avatar me-2" style="width: 36px; height: 36px; font-size: 0.9rem;">
                                        <?= strtoupper(substr($user['name'] ?? 'U', 0, 1)) ?>
                                    </div>
                                    <div>
                                        <div class="fw-semibold"><?= htmlspecialchars($user['name'] ?? '') ?></div>
                                        <small class="text-muted">@<?= htmlspecialchars($user['username'] ?? '') ?></small>
                                    </div>
                                </div>
                            </td>
                            <td><?= htmlspecialchars($user['email'] ?? '') ?></td>
                            <td>
                                <?php
                                $role = $user['role'] ?? 'editor';
                                $roleInfo = ROLES[$role] ?? ['name' => 'N/A', 'level' => 0];
                                $roleBadge = $roleInfo['level'] >= 100 ? 'danger' : ($roleInfo['level'] >= 50 ? 'warning' : 'secondary');
                                ?>
                                <span class="badge bg-<?= $roleBadge ?>"><?= $roleInfo['name'] ?></span>
                            </td>
                            <td>
                                <?php if (($user['status'] ?? '') === 'active'): ?>
                                    <span class="badge bg-success">Activo</span>
                                <?php else: ?>
                                    <span class="badge bg-danger">Inactivo</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($user['last_login'])): ?>
                                    <small><?= date('d/m/Y H:i', strtotime($user['last_login'])) ?></small>
                                <?php else: ?>
                                    <small class="text-muted">Nunca</small>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <button type="button" 
                                        class="btn btn-sm btn-outline-primary me-1" 
                                        onclick="editUser(<?= htmlspecialchars(json_encode($user)) ?>)"
                                        title="Editar">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <?php if ($user['id'] !== $auth->getUserId()): ?>
                                    <button type="button" 
                                            class="btn btn-sm btn-outline-danger" 
                                            onclick="deleteUser('<?= $user['id'] ?>', '<?= htmlspecialchars($user['name']) ?>')"
                                            title="Eliminar">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- User Modal (Create/Edit) -->
<div class="modal fade" id="userModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST" action="" id="userForm">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                <input type="hidden" name="action" id="formAction" value="create">
                <input type="hidden" name="user_id" id="userId" value="">
                
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">
                        <i class="bi bi-person-plus me-2"></i>Nuevo Usuario
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="username" class="form-label">Username <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text">@</span>
                                <input type="text" 
                                       class="form-control" 
                                       id="username" 
                                       name="username" 
                                       pattern="[a-z0-9_]{3,30}"
                                       required>
                            </div>
                            <small class="text-muted">Letras minúsculas, números y guiones bajos</small>
                        </div>
                        
                        <div class="col-md-6">
                            <label for="name" class="form-label">Nombre Completo <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="name" name="name" required>
                        </div>
                        
                        <div class="col-md-6">
                            <label for="email" class="form-label">Email <span class="text-danger">*</span></label>
                            <input type="email" class="form-control" id="email" name="email" required>
                        </div>
                        
                        <div class="col-md-6">
                            <label for="phone" class="form-label">Teléfono</label>
                            <input type="tel" class="form-control" id="phone" name="phone">
                        </div>
                        
                        <div class="col-md-6">
                            <label for="role" class="form-label">Rol <span class="text-danger">*</span></label>
                            <select class="form-select" id="role" name="role" required>
                                <?php foreach (ROLES as $roleKey => $roleData): ?>
                                    <option value="<?= $roleKey ?>"><?= $roleData['name'] ?> - <?= $roleData['description'] ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-6">
                            <label for="status" class="form-label">Estado <span class="text-danger">*</span></label>
                            <select class="form-select" id="status" name="status" required>
                                <option value="active">Activo</option>
                                <option value="inactive">Inactivo</option>
                            </select>
                        </div>
                        
                        <div class="col-md-6">
                            <label for="password" class="form-label">
                                Contraseña <span class="text-danger" id="passwordRequired">*</span>
                            </label>
                            <input type="password" 
                                   class="form-control" 
                                   id="password" 
                                   name="password" 
                                   minlength="6">
                            <small class="text-muted" id="passwordHelp">Mínimo 6 caracteres</small>
                        </div>
                        
                        <div class="col-md-6">
                            <label for="confirm_password" class="form-label">
                                Confirmar Contraseña <span class="text-danger" id="confirmRequired">*</span>
                            </label>
                            <input type="password" 
                                   class="form-control" 
                                   id="confirm_password" 
                                   minlength="6">
                        </div>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="submitBtn">
                        <i class="bi bi-check-lg me-2"></i>Guardar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="user_id" id="deleteUserId" value="">
                
                <div class="modal-header">
                    <h5 class="modal-title text-danger">
                        <i class="bi bi-exclamation-triangle me-2"></i>Eliminar Usuario
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <p>¿Estás seguro de que deseas eliminar al usuario <strong id="deleteUserName"></strong>?</p>
                    <p class="text-danger mb-0">
                        <i class="bi bi-exclamation-circle me-1"></i>
                        Esta acción no se puede deshacer.
                    </p>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-danger">
                        <i class="bi bi-trash me-2"></i>Eliminar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
$extraScripts = <<<HTML
<script>
    // Initialize DataTable
    $(document).ready(function() {
        $('#usersTable').DataTable({
            order: [[4, 'desc']],
            columnDefs: [
                { orderable: false, targets: -1 }
            ]
        });
    });
    
    const userModal = new bootstrap.Modal(document.getElementById('userModal'));
    const deleteModal = new bootstrap.Modal(document.getElementById('deleteModal'));
    
    // Reset modal for new user
    document.getElementById('userModal').addEventListener('show.bs.modal', function(e) {
        if (!e.relatedTarget) return; // Skip if triggered programmatically
        
        document.getElementById('userForm').reset();
        document.getElementById('formAction').value = 'create';
        document.getElementById('userId').value = '';
        document.getElementById('modalTitle').innerHTML = '<i class="bi bi-person-plus me-2"></i>Nuevo Usuario';
        document.getElementById('username').disabled = false;
        document.getElementById('password').required = true;
        document.getElementById('confirm_password').required = true;
        document.getElementById('passwordRequired').style.display = 'inline';
        document.getElementById('confirmRequired').style.display = 'inline';
        document.getElementById('passwordHelp').textContent = 'Mínimo 6 caracteres';
    });
    
    // Edit user function
    function editUser(user) {
        document.getElementById('formAction').value = 'update';
        document.getElementById('userId').value = user.id;
        document.getElementById('modalTitle').innerHTML = '<i class="bi bi-pencil me-2"></i>Editar Usuario';
        
        document.getElementById('username').value = user.username;
        document.getElementById('username').disabled = true;
        document.getElementById('name').value = user.name;
        document.getElementById('email').value = user.email;
        document.getElementById('phone').value = user.phone || '';
        document.getElementById('role').value = user.role;
        document.getElementById('status').value = user.status;
        document.getElementById('password').value = '';
        document.getElementById('confirm_password').value = '';
        
        // Password optional when editing
        document.getElementById('password').required = false;
        document.getElementById('confirm_password').required = false;
        document.getElementById('passwordRequired').style.display = 'none';
        document.getElementById('confirmRequired').style.display = 'none';
        document.getElementById('passwordHelp').textContent = 'Dejar vacío para mantener la actual';
        
        userModal.show();
    }
    
    // Delete user function
    function deleteUser(id, name) {
        document.getElementById('deleteUserId').value = id;
        document.getElementById('deleteUserName').textContent = name;
        deleteModal.show();
    }
    
    // Validate password confirmation
    document.getElementById('userForm').addEventListener('submit', function(e) {
        const password = document.getElementById('password').value;
        const confirm = document.getElementById('confirm_password').value;
        
        if (password && password !== confirm) {
            e.preventDefault();
            alert('Las contraseñas no coinciden');
        }
    });
</script>
HTML;

include __DIR__ . '/views/layout/footer.php';
?>
