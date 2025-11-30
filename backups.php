<?php
/**
 * CarTracker - Gestión de Backups
 * 
 * Solo accesible para usuarios con rol Owner
 * 
 * @package CarTracker
 * @version 1.0.0
 */

require_once __DIR__ . '/config.php';

// Verificar autenticación y permisos
Middleware::requireAuth();
Middleware::requireOwner();

$backupManager = new BackupManager();
$pageTitle = 'Backups del Sistema';

$error = '';
$success = '';

// Procesar acciones POST
if (Middleware::isPost()) {
    Middleware::requireCsrf();
    
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'create':
            $description = sanitize($_POST['description'] ?? '');
            $result = $backupManager->createBackup($description);
            
            if ($result['success']) {
                $success = $result['message'] . ' (' . $backupManager->formatFileSize($result['size'] ?? 0) . ')';
            } else {
                $error = $result['message'];
            }
            break;
            
        case 'delete':
            $filename = sanitize($_POST['filename'] ?? '');
            $result = $backupManager->deleteBackup($filename);
            
            if ($result['success']) {
                $success = $result['message'];
            } else {
                $error = $result['message'];
            }
            break;
            
        case 'restore':
            $filename = sanitize($_POST['filename'] ?? '');
            $includeUploads = isset($_POST['include_uploads']);
            $result = $backupManager->restoreBackup($filename, $includeUploads);
            
            if ($result['success']) {
                $success = $result['message'];
            } else {
                $error = $result['message'];
            }
            break;
    }
}

// Procesar descargas GET
if (Middleware::isGet() && isset($_GET['download'])) {
    try {
        $filename = sanitize($_GET['download']);
        $backupManager->downloadBackup($filename);
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Obtener lista de backups
$backups = $backupManager->listBackups();
$backupsInfo = $backupManager->getBackupsSize();
$systemInfo = $backupManager->getSystemInfo();

include __DIR__ . '/views/layout/header.php';
?>

<!-- Page Header -->
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
    <div>
        <h1 class="page-title">
            <i class="bi bi-cloud-download me-2 text-primary"></i>
            Backups del Sistema
        </h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item active">Backups</li>
            </ol>
        </nav>
    </div>
    <div>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createBackupModal">
            <i class="bi bi-plus-lg me-1"></i>Crear Backup
        </button>
    </div>
</div>

<!-- Alerts -->
<?php if ($error): ?>
<div class="alert alert-danger alert-dismissible fade show" role="alert">
    <i class="bi bi-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<?php if ($success): ?>
<div class="alert alert-success alert-dismissible fade show" role="alert">
    <i class="bi bi-check-circle me-2"></i><?= htmlspecialchars($success) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<!-- Stats Cards -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-lg-3">
        <div class="card stat-card primary h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="text-muted mb-1 small">Total Backups</p>
                        <h3 class="mb-0 fw-bold"><?= $backupsInfo['count'] ?></h3>
                    </div>
                    <div class="stat-icon primary">
                        <i class="bi bi-archive"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="card stat-card info h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="text-muted mb-1 small">Espacio Usado</p>
                        <h3 class="mb-0 fw-bold"><?= $backupsInfo['total_formatted'] ?></h3>
                    </div>
                    <div class="stat-icon info">
                        <i class="bi bi-hdd"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="card stat-card success h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="text-muted mb-1 small">Espacio Libre</p>
                        <h3 class="mb-0 fw-bold"><?= $systemInfo['disk_free_space'] ?></h3>
                    </div>
                    <div class="stat-icon success">
                        <i class="bi bi-disc"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="card stat-card <?= $systemInfo['zip_available'] ? 'success' : 'danger' ?> h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="text-muted mb-1 small">Estado ZIP</p>
                        <h3 class="mb-0 fw-bold"><?= $systemInfo['zip_available'] ? 'OK' : 'No disponible' ?></h3>
                    </div>
                    <div class="stat-icon <?= $systemInfo['zip_available'] ? 'success' : 'danger' ?>">
                        <i class="bi bi-<?= $systemInfo['zip_available'] ? 'check-circle' : 'x-circle' ?>"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Backups List -->
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header bg-transparent border-0">
                <h5 class="card-title mb-0">
                    <i class="bi bi-archive me-2 text-primary"></i>
                    Lista de Backups
                </h5>
            </div>
            <div class="card-body p-0">
                <?php if (empty($backups)): ?>
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-archive display-4"></i>
                        <p class="mt-3 mb-0">No hay backups disponibles</p>
                        <p class="small">Crea tu primer backup para proteger tus datos</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Archivo</th>
                                    <th>Tamaño</th>
                                    <th>Fecha</th>
                                    <th>Creado por</th>
                                    <th class="text-end">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($backups as $backup): ?>
                                    <tr>
                                        <td>
                                            <div>
                                                <i class="bi bi-file-earmark-zip text-warning me-2"></i>
                                                <strong><?= htmlspecialchars($backup['filename']) ?></strong>
                                            </div>
                                            <?php if ($backup['description']): ?>
                                                <small class="text-muted"><?= htmlspecialchars($backup['description']) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= $backup['size_formatted'] ?></td>
                                        <td>
                                            <small><?= date('d/m/Y H:i', strtotime($backup['created_at'])) ?></small>
                                        </td>
                                        <td>
                                            <span class="badge bg-secondary"><?= htmlspecialchars($backup['created_by']) ?></span>
                                        </td>
                                        <td class="text-end">
                                            <div class="btn-group btn-group-sm">
                                                <a href="<?= BASE_URL ?>/backups.php?download=<?= urlencode($backup['filename']) ?>" 
                                                   class="btn btn-outline-success" title="Descargar">
                                                    <i class="bi bi-download"></i>
                                                </a>
                                                <button type="button" class="btn btn-outline-primary" 
                                                        onclick="confirmRestore('<?= htmlspecialchars($backup['filename']) ?>')" 
                                                        title="Restaurar">
                                                    <i class="bi bi-arrow-counterclockwise"></i>
                                                </button>
                                                <button type="button" class="btn btn-outline-danger" 
                                                        onclick="confirmDelete('<?= htmlspecialchars($backup['filename']) ?>')" 
                                                        title="Eliminar">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- System Info -->
    <div class="col-lg-4">
        <div class="card mb-4">
            <div class="card-header bg-transparent border-0">
                <h5 class="card-title mb-0">
                    <i class="bi bi-info-circle me-2 text-info"></i>
                    Información del Sistema
                </h5>
            </div>
            <div class="card-body">
                <div class="list-group list-group-flush">
                    <div class="list-group-item px-0 d-flex justify-content-between">
                        <span class="text-muted">PHP Version</span>
                        <span class="badge bg-primary"><?= $systemInfo['php_version'] ?></span>
                    </div>
                    <div class="list-group-item px-0 d-flex justify-content-between">
                        <span class="text-muted">ZIP Extension</span>
                        <span class="badge bg-<?= $systemInfo['zip_available'] ? 'success' : 'danger' ?>">
                            <?= $systemInfo['zip_available'] ? 'Disponible' : 'No disponible' ?>
                        </span>
                    </div>
                    <div class="list-group-item px-0 d-flex justify-content-between">
                        <span class="text-muted">Data Writable</span>
                        <span class="badge bg-<?= $systemInfo['data_writable'] ? 'success' : 'danger' ?>">
                            <?= $systemInfo['data_writable'] ? 'Sí' : 'No' ?>
                        </span>
                    </div>
                    <div class="list-group-item px-0 d-flex justify-content-between">
                        <span class="text-muted">Uploads Writable</span>
                        <span class="badge bg-<?= $systemInfo['uploads_writable'] ? 'success' : 'danger' ?>">
                            <?= $systemInfo['uploads_writable'] ? 'Sí' : 'No' ?>
                        </span>
                    </div>
                    <div class="list-group-item px-0 d-flex justify-content-between">
                        <span class="text-muted">Memory Limit</span>
                        <code><?= $systemInfo['memory_limit'] ?></code>
                    </div>
                    <div class="list-group-item px-0 d-flex justify-content-between">
                        <span class="text-muted">Max Upload</span>
                        <code><?= $systemInfo['upload_max_filesize'] ?></code>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Tips -->
        <div class="card">
            <div class="card-header bg-transparent border-0">
                <h5 class="card-title mb-0">
                    <i class="bi bi-lightbulb me-2 text-warning"></i>
                    Consejos
                </h5>
            </div>
            <div class="card-body">
                <ul class="small mb-0">
                    <li class="mb-2">Realiza backups regularmente para proteger tus datos.</li>
                    <li class="mb-2">El sistema mantiene automáticamente los últimos 10 backups.</li>
                    <li class="mb-2">Descarga los backups importantes a un lugar seguro.</li>
                    <li class="mb-2">Antes de restaurar, se crea un backup automático.</li>
                    <li>Los backups incluyen todos los datos JSON y archivos subidos.</li>
                </ul>
            </div>
        </div>
    </div>
</div>

<!-- Create Backup Modal -->
<div class="modal fade" id="createBackupModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                <input type="hidden" name="action" value="create">
                
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-plus-circle me-2 text-primary"></i>
                        Crear Nuevo Backup
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Descripción (opcional)</label>
                        <input type="text" class="form-control" name="description" 
                               placeholder="Ej: Backup antes de actualización">
                        <div class="form-text">Una descripción ayuda a identificar el backup más tarde.</div>
                    </div>
                    
                    <div class="alert alert-info mb-0">
                        <i class="bi bi-info-circle me-2"></i>
                        <strong>El backup incluirá:</strong>
                        <ul class="mb-0 mt-2">
                            <li>Todos los datos del sistema (usuarios, vehículos, rentas, mantenimientos)</li>
                            <li>Archivos e imágenes subidas</li>
                            <li>Metadatos del backup</li>
                        </ul>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-archive me-1"></i>Crear Backup
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Backup Modal -->
<div class="modal fade" id="deleteBackupModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="filename" id="deleteFilename">
                
                <div class="modal-header">
                    <h5 class="modal-title text-danger">
                        <i class="bi bi-exclamation-triangle me-2"></i>
                        Eliminar Backup
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <p>¿Estás seguro de que deseas eliminar este backup?</p>
                    <p class="fw-bold text-center" id="deleteFilenameDisplay"></p>
                    <div class="alert alert-warning mb-0">
                        <i class="bi bi-exclamation-triangle me-2"></i>
                        Esta acción no se puede deshacer.
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-danger">
                        <i class="bi bi-trash me-1"></i>Eliminar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Restore Backup Modal -->
<div class="modal fade" id="restoreBackupModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                <input type="hidden" name="action" value="restore">
                <input type="hidden" name="filename" id="restoreFilename">
                
                <div class="modal-header">
                    <h5 class="modal-title text-warning">
                        <i class="bi bi-arrow-counterclockwise me-2"></i>
                        Restaurar Backup
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <p>¿Estás seguro de que deseas restaurar este backup?</p>
                    <p class="fw-bold text-center" id="restoreFilenameDisplay"></p>
                    
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="include_uploads" id="includeUploads">
                        <label class="form-check-label" for="includeUploads">
                            Incluir archivos subidos (imágenes)
                        </label>
                    </div>
                    
                    <div class="alert alert-warning mb-0">
                        <i class="bi bi-exclamation-triangle me-2"></i>
                        <strong>Advertencia:</strong> Esta acción reemplazará todos los datos actuales. 
                        Se creará un backup automático antes de restaurar.
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-warning">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>Restaurar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
$extraScripts = <<<HTML
<script>
    const deleteModal = new bootstrap.Modal(document.getElementById('deleteBackupModal'));
    const restoreModal = new bootstrap.Modal(document.getElementById('restoreBackupModal'));
    
    function confirmDelete(filename) {
        document.getElementById('deleteFilename').value = filename;
        document.getElementById('deleteFilenameDisplay').textContent = filename;
        deleteModal.show();
    }
    
    function confirmRestore(filename) {
        document.getElementById('restoreFilename').value = filename;
        document.getElementById('restoreFilenameDisplay').textContent = filename;
        restoreModal.show();
    }
</script>
HTML;

include __DIR__ . '/views/layout/footer.php';
?>
