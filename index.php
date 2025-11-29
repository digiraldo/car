<?php
/**
 * CarTracker - Punto de entrada principal
 * 
 * @package CarTracker
 * @version 1.0.0
 */

// Cargar configuración
require_once __DIR__ . '/config.php';

// Iniciar sesión
if (session_status() === PHP_SESSION_NONE) {
    session_name(SESSION_NAME);
    session_set_cookie_params(SESSION_COOKIE_PARAMS);
    session_start();
}

// Por ahora, mostrar página de bienvenida simple
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= APP_INFO['name'] ?> - <?= APP_INFO['description'] ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .welcome-card {
            background: white;
            border-radius: 20px;
            padding: 3rem;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            text-align: center;
            max-width: 500px;
        }
        .logo-icon {
            font-size: 4rem;
            color: #667eea;
            margin-bottom: 1rem;
        }
        .version-badge {
            font-size: 0.8rem;
            color: #6c757d;
        }
        .status-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.5rem 0;
            border-bottom: 1px solid #eee;
        }
        .status-item:last-child {
            border-bottom: none;
        }
        .status-ok {
            color: #28a745;
        }
        .status-error {
            color: #dc3545;
        }
    </style>
</head>
<body>
    <div class="welcome-card">
        <i class="bi bi-car-front logo-icon"></i>
        <h1 class="mb-2"><?= APP_INFO['name'] ?></h1>
        <p class="text-muted mb-4"><?= APP_INFO['description'] ?></p>
        
        <div class="alert alert-success mb-4">
            <i class="bi bi-check-circle me-2"></i>
            <strong>Fase 1 Completada</strong><br>
            Arquitectura, Configuración y Almacenamiento JSON
        </div>
        
        <h5 class="mb-3">Estado del Sistema</h5>
        <div class="text-start mb-4">
            <div class="status-item">
                <span><i class="bi bi-folder me-2"></i>Carpeta data/</span>
                <span class="<?= is_writable(DATA_PATH) ? 'status-ok' : 'status-error' ?>">
                    <i class="bi bi-<?= is_writable(DATA_PATH) ? 'check-circle' : 'x-circle' ?>"></i>
                    <?= is_writable(DATA_PATH) ? 'OK' : 'Sin permisos' ?>
                </span>
            </div>
            <div class="status-item">
                <span><i class="bi bi-folder me-2"></i>Carpeta uploads/</span>
                <span class="<?= is_writable(UPLOADS_PATH) ? 'status-ok' : 'status-error' ?>">
                    <i class="bi bi-<?= is_writable(UPLOADS_PATH) ? 'check-circle' : 'x-circle' ?>"></i>
                    <?= is_writable(UPLOADS_PATH) ? 'OK' : 'Sin permisos' ?>
                </span>
            </div>
            <div class="status-item">
                <span><i class="bi bi-file-earmark-code me-2"></i>users.json</span>
                <span class="<?= file_exists(DATA_PATH . '/users.json') ? 'status-ok' : 'status-error' ?>">
                    <i class="bi bi-<?= file_exists(DATA_PATH . '/users.json') ? 'check-circle' : 'x-circle' ?>"></i>
                    <?= file_exists(DATA_PATH . '/users.json') ? 'OK' : 'No existe' ?>
                </span>
            </div>
            <div class="status-item">
                <span><i class="bi bi-file-earmark-code me-2"></i>vehicles.json</span>
                <span class="<?= file_exists(DATA_PATH . '/vehicles.json') ? 'status-ok' : 'status-error' ?>">
                    <i class="bi bi-<?= file_exists(DATA_PATH . '/vehicles.json') ? 'check-circle' : 'x-circle' ?>"></i>
                    <?= file_exists(DATA_PATH . '/vehicles.json') ? 'OK' : 'No existe' ?>
                </span>
            </div>
            <div class="status-item">
                <span><i class="bi bi-php me-2"></i>PHP Version</span>
                <span class="<?= version_compare(PHP_VERSION, '8.0.0', '>=') ? 'status-ok' : 'status-error' ?>">
                    <?= PHP_VERSION ?>
                </span>
            </div>
        </div>
        
        <p class="version-badge">
            Versión <?= APP_INFO['version'] ?> | 
            <?= APP_INFO['year'] ?>
        </p>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
