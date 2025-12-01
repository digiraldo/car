<?php
/**
 * select-area.php - Selección de área de trabajo
 * 
 * Esta página se muestra después del login para que el usuario
 * seleccione el área con la que desea trabajar.
 * 
 * Utiliza el sistema RBAC (Middleware) para verificar permisos.
 */
require_once __DIR__ . '/config.php';

// Verificar autenticación usando Middleware
Middleware::requireAuth();

// Obtener las áreas del usuario usando el Middleware RBAC
$userAreas = Middleware::getUserAreas();
$userRole = Middleware::getUserRole();
$userId = Middleware::getUserId();
$isOwner = Middleware::isOwner();

// Si solo tiene una área, seleccionarla automáticamente
if (count($userAreas) === 1) {
    $_SESSION['selected_area_id'] = $userAreas[0]['id'];
    redirect(BASE_URL . '/dashboard.php');
}

// Si no tiene áreas asignadas y no es owner
if (empty($userAreas) && !$isOwner) {
    setFlashMessage('warning', 'No tienes áreas asignadas. Contacta al administrador.');
    redirect(BASE_URL . '/dashboard.php');
}

// Si es Owner y quiere ver todo
if ($isOwner && isset($_GET['skip'])) {
    $_SESSION['selected_area_id'] = null; // Ver todas las áreas
    redirect(BASE_URL . '/dashboard.php');
}

// Procesar selección de área (POST tradicional como fallback)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['area_id'])) {
    $selectedAreaId = $_POST['area_id'];
    
    // Verificar acceso usando Middleware
    if (Middleware::requireAreaAccess($selectedAreaId)) {
        $_SESSION['selected_area_id'] = $selectedAreaId;
        $_SESSION['selected_vehicle_id'] = null; // Limpiar vehículo seleccionado
        redirect(BASE_URL . '/dashboard.php');
    } else {
        setFlashMessage('error', 'No tienes acceso a esta área.');
    }
}

$pageTitle = 'Seleccionar Área de Trabajo';
?>
<!DOCTYPE html>
<html lang="es">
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
            background: linear-gradient(135deg, var(--primary-gradient-start, #667eea), var(--primary-gradient-end, #764ba2));
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem;
        }
        
        .area-card {
            cursor: pointer;
            transition: transform 0.2s, box-shadow 0.2s;
            border-radius: 1rem;
            overflow: hidden;
            height: 100%;
        }
        
        .area-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
        }
        
        .area-header {
            padding: 2rem;
            color: white;
            text-align: center;
            min-height: 150px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }
        
        .area-body {
            padding: 1.5rem;
            background: white;
        }
        
        .welcome-text {
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
        }
        
        .user-badge {
            background: rgba(255, 255, 255, 0.2);
            padding: 0.5rem 1rem;
            border-radius: 2rem;
            display: inline-block;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="text-center text-white mb-5 welcome-text">
            <h1 class="display-5 fw-bold">
                <i class="bi bi-building me-2"></i>Seleccionar Área de Trabajo
            </h1>
            <p class="lead mb-3">
                Bienvenido, <strong><?= htmlspecialchars($_SESSION['full_name'] ?? $_SESSION['username']) ?></strong>
            </p>
            <span class="user-badge">
                <i class="bi bi-person-badge me-1"></i>
                <?php 
                $roleNames = [
                    'owner' => 'Super Administrador',
                    'admin' => 'Administrador',
                    'editor' => 'Editor'
                ];
                echo $roleNames[$userRole] ?? 'Usuario';
                ?>
            </span>
        </div>
        
        <?php if (!empty($userAreas)): ?>
        <div class="row g-4 justify-content-center">
            <?php foreach ($userAreas as $area): ?>
            <div class="col-md-4 col-lg-3">
                <div class="area-card card border-0 w-100" onclick="selectArea('<?= htmlspecialchars($area['id']) ?>')" style="cursor: pointer;">
                    <div class="area-header" style="background-color: <?= htmlspecialchars($area['color'] ?? '#667eea') ?>">
                        <?php if (!empty($area['logo']) && file_exists(ROOT_PATH . '/' . $area['logo'])): ?>
                            <img src="<?= BASE_URL ?>/<?= htmlspecialchars($area['logo']) ?>" 
                                 alt="<?= htmlspecialchars($area['name']) ?>" 
                                 class="area-logo rounded-circle mb-2"
                                 width="60" height="60"
                                 style="object-fit: cover; border: 3px solid rgba(255,255,255,0.3);">
                        <?php else: ?>
                            <i class="bi bi-building fs-1 mb-2"></i>
                        <?php endif; ?>
                        <h5 class="mb-0"><?= htmlspecialchars($area['name']) ?></h5>
                    </div>
                    <div class="area-body">
                        <p class="text-muted small mb-2 text-truncate-2">
                            <?= htmlspecialchars($area['description'] ?? 'Sin descripción') ?>
                        </p>
                        <div class="d-flex justify-content-between align-items-center text-muted small border-top pt-2 mt-2">
                            <span>
                                <i class="bi bi-car-front me-1"></i>
                                <?= count($area['vehicles'] ?? []) ?> vehículos
                            </span>
                            <?php if (!empty($area['website'])): ?>
                            <a href="<?= htmlspecialchars($area['website']) ?>" 
                               target="_blank" 
                               class="text-primary"
                               onclick="event.stopPropagation();"
                               title="Visitar sitio web">
                                <i class="bi bi-globe"></i>
                            </a>
                            <?php else: ?>
                            <span>
                                <i class="bi bi-people me-1"></i>
                                <?= count($area['admins'] ?? []) + count($area['editors'] ?? []) ?> usuarios
                            </span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div class="text-center">
            <div class="alert alert-warning d-inline-block">
                <i class="bi bi-exclamation-triangle me-2"></i>
                No hay áreas disponibles en el sistema.
                <?php if ($isOwner): ?>
                <br><small>Puedes crear áreas desde el panel de administración.</small>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
        
        <div class="text-center mt-4">
            <?php if ($isOwner): ?>
            <a href="?skip=1" class="btn btn-outline-light me-2">
                <i class="bi bi-grid me-2"></i>Ver Todas las Áreas
            </a>
            <?php endif; ?>
            
            <a href="<?= BASE_URL ?>/logout.php" class="btn btn-outline-light">
                <i class="bi bi-box-arrow-left me-2"></i>Cerrar Sesión
            </a>
        </div>
        
        <p class="text-center text-white mt-5 mb-0 opacity-75">
            <small>
                Hecho con <i class="fas fa-heart text-danger"></i> por 
                <a href="https://github.com/digiraldo" target="_blank" class="text-white">
                    <i class="fab fa-github me-1"></i>DiGiraldo
                </a>
                &copy; <?= date('Y') ?>
            </small>
        </p>
    </div>
    
    <!-- Bootstrap JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- Script para selección de área usando API -->
    <script>
    /**
     * Seleccionar área de trabajo usando la API de sesión
     * @param {string} areaId ID del área
     */
    function selectArea(areaId) {
        // Mostrar indicador de carga
        const cards = document.querySelectorAll('.area-card');
        cards.forEach(card => {
            card.style.pointerEvents = 'none';
            card.style.opacity = '0.7';
        });
        
        fetch('<?= BASE_URL ?>/api/session.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                action: 'set_area',
                area_id: areaId
            })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Redirigir al dashboard
                window.location.href = '<?= BASE_URL ?>/dashboard.php';
            } else {
                alert(data.message || 'Error al seleccionar el área');
                // Restaurar cards
                cards.forEach(card => {
                    card.style.pointerEvents = 'auto';
                    card.style.opacity = '1';
                });
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error de conexión. Por favor, intenta de nuevo.');
            // Restaurar cards
            cards.forEach(card => {
                card.style.pointerEvents = 'auto';
                card.style.opacity = '1';
            });
        });
    }
    </script>
</body>
</html>
