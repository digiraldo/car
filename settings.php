<?php
/**
 * settings.php - Configuración del Sistema
 * 
 * Panel de configuración para ajustes generales del sistema.
 * Solo accesible para Owner y Primary Admin.
 */
require_once __DIR__ . '/config.php';

// Verificar autenticación
Middleware::requireAuth();

// Solo Owner y Primary Admin pueden acceder
$isOwner = Middleware::isOwner();
$selectedArea = Middleware::getSelectedArea();
$contextualRole = Middleware::getUserRoleInSelectedArea();

if (!$isOwner && $contextualRole !== 'primary_admin') {
    header('Location: ' . BASE_URL . '/dashboard.php');
    exit;
}

// Instanciar managers
$tripConfigManager = new TripConfigManager();

// Obtener configuración actual
$config = $tripConfigManager->getConfig();
$destinations = $config['destinations'] ?? [];
$purposes = $config['purposes'] ?? [];
$vehicleExpenses = $config['vehicle_expenses'] ?? [];
$allowCustomDestination = $config['allow_custom_destination'] ?? true;
$allowCustomPurpose = $config['allow_custom_purpose'] ?? true;

// Procesar acciones POST
$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verificar CSRF
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $message = 'Token de seguridad inválido';
        $messageType = 'danger';
    } else {
        $action = $_POST['action'] ?? '';
        
        switch ($action) {
            case 'add_destination':
                $result = $tripConfigManager->addDestination($_POST['value'] ?? '');
                $message = $result['message'];
                $messageType = $result['success'] ? 'success' : 'danger';
                break;
                
            case 'remove_destination':
                $result = $tripConfigManager->removeDestination($_POST['value'] ?? '');
                $message = $result['message'];
                $messageType = $result['success'] ? 'success' : 'danger';
                break;
                
            case 'add_purpose':
                $result = $tripConfigManager->addPurpose($_POST['value'] ?? '');
                $message = $result['message'];
                $messageType = $result['success'] ? 'success' : 'danger';
                break;
                
            case 'remove_purpose':
                $result = $tripConfigManager->removePurpose($_POST['value'] ?? '');
                $message = $result['message'];
                $messageType = $result['success'] ? 'success' : 'danger';
                break;
                
            case 'add_expense':
                $result = $tripConfigManager->addVehicleExpense($_POST['value'] ?? '');
                $message = $result['message'];
                $messageType = $result['success'] ? 'success' : 'danger';
                break;
                
            case 'remove_expense':
                $result = $tripConfigManager->removeVehicleExpense($_POST['value'] ?? '');
                $message = $result['message'];
                $messageType = $result['success'] ? 'success' : 'danger';
                break;
                
            case 'update_settings':
                $result = $tripConfigManager->updateConfig([
                    'allow_custom_destination' => isset($_POST['allow_custom_destination']),
                    'allow_custom_purpose' => isset($_POST['allow_custom_purpose'])
                ]);
                $message = $result['message'];
                $messageType = $result['success'] ? 'success' : 'danger';
                break;
        }
        
        // Recargar configuración
        if ($messageType === 'success') {
            $config = $tripConfigManager->getConfig();
            $destinations = $config['destinations'] ?? [];
            $purposes = $config['purposes'] ?? [];
            $vehicleExpenses = $config['vehicle_expenses'] ?? [];
            $allowCustomDestination = $config['allow_custom_destination'] ?? true;
            $allowCustomPurpose = $config['allow_custom_purpose'] ?? true;
        }
    }
}

$pageTitle = 'Configuración';
include ROOT_PATH . '/views/layout/header.php';
?>

<div class="container-fluid py-4">
    <!-- Encabezado -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-0">
                <i class="bi bi-gear text-primary me-2"></i>Configuración
            </h1>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                    <li class="breadcrumb-item active">Configuración</li>
                </ol>
            </nav>
        </div>
    </div>
    
    <?php if ($message): ?>
    <div class="alert alert-<?= $messageType ?> alert-dismissible fade show" role="alert">
        <i class="bi bi-<?= $messageType === 'success' ? 'check-circle' : 'exclamation-triangle' ?> me-2"></i>
        <?= htmlspecialchars($message) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>
    
    <!-- Pestañas de configuración -->
    <ul class="nav nav-tabs mb-4" id="settingsTabs" role="tablist">
        <li class="nav-item">
            <button class="nav-link active" id="trips-tab" data-bs-toggle="tab" data-bs-target="#trips" type="button">
                <i class="bi bi-signpost-2 me-1"></i>Configuración de Salidas
            </button>
        </li>
    </ul>
    
    <div class="tab-content" id="settingsTabContent">
        <!-- Configuración de Salidas -->
        <div class="tab-pane fade show active" id="trips" role="tabpanel">
            <div class="row">
                <!-- Destinos -->
                <div class="col-lg-4 mb-4">
                    <div class="card h-100">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <span><i class="bi bi-geo-alt text-primary me-2"></i>Destinos</span>
                            <span class="badge bg-primary"><?= count($destinations) ?></span>
                        </div>
                        <div class="card-body">
                            <form method="post" class="mb-3">
                                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                                <input type="hidden" name="action" value="add_destination">
                                <div class="input-group">
                                    <input type="text" name="value" class="form-control" placeholder="Nuevo destino..." required>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-plus-lg"></i>
                                    </button>
                                </div>
                            </form>
                            
                            <div class="list-group list-group-flush" style="max-height: 300px; overflow-y: auto;">
                                <?php foreach ($destinations as $destination): ?>
                                <div class="list-group-item d-flex justify-content-between align-items-center px-0">
                                    <span><i class="bi bi-geo-alt-fill text-muted me-2"></i><?= htmlspecialchars($destination) ?></span>
                                    <form method="post" class="d-inline" onsubmit="return confirm('¿Eliminar este destino?')">
                                        <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                                        <input type="hidden" name="action" value="remove_destination">
                                        <input type="hidden" name="value" value="<?= htmlspecialchars($destination) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" data-bs-toggle="tooltip" data-bs-placement="left" title="Eliminar destino">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                                <?php endforeach; ?>
                                
                                <?php if (empty($destinations)): ?>
                                <div class="text-center text-muted py-3">
                                    <i class="bi bi-inbox display-6"></i>
                                    <p class="mb-0">No hay destinos configurados</p>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Propósitos -->
                <div class="col-lg-4 mb-4">
                    <div class="card h-100">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <span><i class="bi bi-list-task text-info me-2"></i>Propósitos</span>
                            <span class="badge bg-info"><?= count($purposes) ?></span>
                        </div>
                        <div class="card-body">
                            <form method="post" class="mb-3">
                                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                                <input type="hidden" name="action" value="add_purpose">
                                <div class="input-group">
                                    <input type="text" name="value" class="form-control" placeholder="Nuevo propósito..." required>
                                    <button type="submit" class="btn btn-info">
                                        <i class="bi bi-plus-lg"></i>
                                    </button>
                                </div>
                            </form>
                            
                            <div class="list-group list-group-flush" style="max-height: 300px; overflow-y: auto;">
                                <?php foreach ($purposes as $purpose): ?>
                                <div class="list-group-item d-flex justify-content-between align-items-center px-0">
                                    <span><i class="bi bi-check2-square text-muted me-2"></i><?= htmlspecialchars($purpose) ?></span>
                                    <form method="post" class="d-inline" onsubmit="return confirm('¿Eliminar este propósito?')">
                                        <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                                        <input type="hidden" name="action" value="remove_purpose">
                                        <input type="hidden" name="value" value="<?= htmlspecialchars($purpose) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" data-bs-toggle="tooltip" data-bs-placement="left" title="Eliminar propósito">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                                <?php endforeach; ?>
                                
                                <?php if (empty($purposes)): ?>
                                <div class="text-center text-muted py-3">
                                    <i class="bi bi-inbox display-6"></i>
                                    <p class="mb-0">No hay propósitos configurados</p>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Tipos de Gastos -->
                <div class="col-lg-4 mb-4">
                    <div class="card h-100">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <span><i class="bi bi-receipt text-warning me-2"></i>Gastos de Vehículo</span>
                            <span class="badge bg-warning text-dark"><?= count($vehicleExpenses) ?></span>
                        </div>
                        <div class="card-body">
                            <form method="post" class="mb-3">
                                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                                <input type="hidden" name="action" value="add_expense">
                                <div class="input-group">
                                    <input type="text" name="value" class="form-control" placeholder="Nuevo tipo de gasto..." required>
                                    <button type="submit" class="btn btn-warning">
                                        <i class="bi bi-plus-lg"></i>
                                    </button>
                                </div>
                            </form>
                            
                            <div class="list-group list-group-flush" style="max-height: 300px; overflow-y: auto;">
                                <?php foreach ($vehicleExpenses as $expense): ?>
                                <div class="list-group-item d-flex justify-content-between align-items-center px-0">
                                    <span><i class="bi bi-currency-dollar text-muted me-2"></i><?= htmlspecialchars($expense) ?></span>
                                    <form method="post" class="d-inline" onsubmit="return confirm('¿Eliminar este tipo de gasto?')">
                                        <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                                        <input type="hidden" name="action" value="remove_expense">
                                        <input type="hidden" name="value" value="<?= htmlspecialchars($expense) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" data-bs-toggle="tooltip" data-bs-placement="left" title="Eliminar gasto">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                                <?php endforeach; ?>
                                
                                <?php if (empty($vehicleExpenses)): ?>
                                <div class="text-center text-muted py-3">
                                    <i class="bi bi-inbox display-6"></i>
                                    <p class="mb-0">No hay gastos configurados</p>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Opciones adicionales -->
            <div class="card">
                <div class="card-header">
                    <i class="bi bi-sliders text-secondary me-2"></i>Opciones Adicionales
                </div>
                <div class="card-body">
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                        <input type="hidden" name="action" value="update_settings">
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-check form-switch mb-3">
                                    <input type="checkbox" class="form-check-input" name="allow_custom_destination" 
                                           id="allowCustomDestination" <?= $allowCustomDestination ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="allowCustomDestination">
                                        <strong>Permitir destinos personalizados</strong>
                                        <br>
                                        <small class="text-muted">Los usuarios pueden escribir destinos no listados</small>
                                    </label>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-check form-switch mb-3">
                                    <input type="checkbox" class="form-check-input" name="allow_custom_purpose" 
                                           id="allowCustomPurpose" <?= $allowCustomPurpose ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="allowCustomPurpose">
                                        <strong>Permitir propósitos personalizados</strong>
                                        <br>
                                        <small class="text-muted">Los usuarios pueden escribir propósitos no listados</small>
                                    </label>
                                </div>
                            </div>
                        </div>
                        
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-save me-2"></i>Guardar Opciones
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include ROOT_PATH . '/views/layout/footer.php'; ?>
