<?php
/**
 * CarTracker - Configuración del Sistema
 * 
 * Permite configurar colores, información de la empresa y preferencias del sistema.
 * Solo accesible para usuarios con rol Owner.
 * 
 * @package CarTracker
 * @version 1.0.0
 */

require_once __DIR__ . '/config.php';

// Verificar autenticación y permisos
Middleware::requireAuth();
Middleware::requireOwner();

$pageTitle = 'Configuración del Sistema';
$jsonHandler = new JsonHandler();

// Cargar configuración actual
$settings = $jsonHandler->read('settings');
if (empty($settings)) {
    $settings = getDefaultSettings();
}

$error = '';
$success = '';

// Paleta de colores predefinidos
$colorPalettes = [
    'purple' => [
        'name' => 'Púrpura (Por defecto)',
        'primary' => '#667eea',
        'secondary' => '#764ba2',
        'gradient' => 'linear-gradient(135deg, #667eea 0%, #764ba2 100%)'
    ],
    'blue' => [
        'name' => 'Azul Océano',
        'primary' => '#0061f2',
        'secondary' => '#00b4db',
        'gradient' => 'linear-gradient(135deg, #0061f2 0%, #00b4db 100%)'
    ],
    'green' => [
        'name' => 'Verde Esmeralda',
        'primary' => '#00b09b',
        'secondary' => '#96c93d',
        'gradient' => 'linear-gradient(135deg, #00b09b 0%, #96c93d 100%)'
    ],
    'red' => [
        'name' => 'Rojo Carmesí',
        'primary' => '#eb3349',
        'secondary' => '#f45c43',
        'gradient' => 'linear-gradient(135deg, #eb3349 0%, #f45c43 100%)'
    ],
    'orange' => [
        'name' => 'Naranja Atardecer',
        'primary' => '#f7971e',
        'secondary' => '#ffd200',
        'gradient' => 'linear-gradient(135deg, #f7971e 0%, #ffd200 100%)'
    ],
    'teal' => [
        'name' => 'Verde Azulado',
        'primary' => '#11998e',
        'secondary' => '#38ef7d',
        'gradient' => 'linear-gradient(135deg, #11998e 0%, #38ef7d 100%)'
    ],
    'pink' => [
        'name' => 'Rosa Magenta',
        'primary' => '#ec008c',
        'secondary' => '#fc6767',
        'gradient' => 'linear-gradient(135deg, #ec008c 0%, #fc6767 100%)'
    ],
    'dark' => [
        'name' => 'Gris Oscuro',
        'primary' => '#434343',
        'secondary' => '#000000',
        'gradient' => 'linear-gradient(135deg, #434343 0%, #000000 100%)'
    ],
    'indigo' => [
        'name' => 'Índigo Profundo',
        'primary' => '#4b6cb7',
        'secondary' => '#182848',
        'gradient' => 'linear-gradient(135deg, #4b6cb7 0%, #182848 100%)'
    ],
    'cyan' => [
        'name' => 'Cian Brillante',
        'primary' => '#00d2ff',
        'secondary' => '#3a7bd5',
        'gradient' => 'linear-gradient(135deg, #00d2ff 0%, #3a7bd5 100%)'
    ]
];

// Procesar formulario
if (Middleware::isPost()) {
    Middleware::requireCsrf();
    
    $action = $_POST['action'] ?? 'save';
    
    if ($action === 'save') {
        // Validar y guardar configuración
        $newSettings = [
            'company' => [
                'name' => sanitize($_POST['company_name'] ?? $settings['company']['name'] ?? 'CarTracker'),
                'slogan' => sanitize($_POST['company_slogan'] ?? ''),
                'email' => sanitize($_POST['company_email'] ?? ''),
                'phone' => sanitize($_POST['company_phone'] ?? ''),
                'address' => sanitize($_POST['company_address'] ?? ''),
                'logo' => $settings['company']['logo'] ?? ''
            ],
            'appearance' => [
                'color_palette' => sanitize($_POST['color_palette'] ?? 'purple'),
                'sidebar_style' => sanitize($_POST['sidebar_style'] ?? 'gradient'),
                'default_theme' => sanitize($_POST['default_theme'] ?? 'light'),
                'show_logo' => isset($_POST['show_logo']),
                'compact_sidebar' => isset($_POST['compact_sidebar'])
            ],
            'rentals' => [
                'default_rate_per_km' => floatval($_POST['default_rate_per_km'] ?? 5.00),
                'currency_symbol' => sanitize($_POST['currency_symbol'] ?? '$'),
                'require_client_document' => isset($_POST['require_client_document']),
                'require_client_phone' => isset($_POST['require_client_phone']),
                'auto_update_mileage' => isset($_POST['auto_update_mileage'])
            ],
            'maintenances' => [
                'default_reminder_km' => intval($_POST['default_reminder_km'] ?? 5000),
                'enable_alerts' => isset($_POST['enable_alerts'])
            ],
            'trips' => [
                'destinations' => array_values(array_filter(array_map('trim', explode("\n", $_POST['trip_destinations'] ?? '')))),
                'purposes' => array_values(array_filter(array_map('trim', explode("\n", $_POST['trip_purposes'] ?? ''))))
            ],
            'system' => [
                'items_per_page' => intval($_POST['items_per_page'] ?? 10),
                'date_format' => sanitize($_POST['date_format'] ?? 'd/m/Y'),
                'timezone' => sanitize($_POST['timezone'] ?? 'America/Mexico_City'),
                'language' => sanitize($_POST['language'] ?? 'es')
            ],
            'updated_at' => date('Y-m-d H:i:s'),
            'updated_by' => $_SESSION['user']['username'] ?? 'system'
        ];
        
        // Validar paleta de colores
        if (!isset($colorPalettes[$newSettings['appearance']['color_palette']])) {
            $newSettings['appearance']['color_palette'] = 'purple';
        }
        
        // Guardar configuración
        if ($jsonHandler->write('settings', $newSettings)) {
            $settings = $newSettings;
            $success = 'Configuración guardada exitosamente. Algunos cambios pueden requerir recargar la página.';
        } else {
            $error = 'Error al guardar la configuración.';
        }
    } elseif ($action === 'reset') {
        // Restablecer configuración por defecto
        $settings = getDefaultSettings();
        if ($jsonHandler->write('settings', $settings)) {
            $success = 'Configuración restablecida a valores por defecto.';
        } else {
            $error = 'Error al restablecer la configuración.';
        }
    }
}

/**
 * Obtener configuración por defecto
 */
function getDefaultSettings(): array
{
    return [
        'company' => [
            'name' => 'CarTracker',
            'slogan' => 'Sistema de Gestión Vehicular',
            'email' => '',
            'phone' => '',
            'address' => '',
            'logo' => ''
        ],
        'appearance' => [
            'color_palette' => 'purple',
            'sidebar_style' => 'gradient',
            'default_theme' => 'light',
            'show_logo' => true,
            'compact_sidebar' => false
        ],
        'rentals' => [
            'default_rate_per_km' => 5.00,
            'currency_symbol' => '$',
            'require_client_document' => false,
            'require_client_phone' => true,
            'auto_update_mileage' => true
        ],
        'maintenances' => [
            'default_reminder_km' => 5000,
            'enable_alerts' => true
        ],
        'trips' => [
            'destinations' => [
                'Oficina Central',
                'Aeropuerto',
                'Terminal de Autobuses',
                'Centro Comercial',
                'Banco',
                'Proveedor',
                'Cliente',
                'Taller Mecánico',
                'Gasolinera',
                'Otro'
            ],
            'purposes' => [
                'Traslado de personal',
                'Entrega de documentos',
                'Recolección de mercancía',
                'Compras de oficina',
                'Trámites bancarios',
                'Visita a cliente',
                'Visita a proveedor',
                'Mantenimiento del vehículo',
                'Diligencia personal autorizada',
                'Otro'
            ]
        ],
        'system' => [
            'items_per_page' => 10,
            'date_format' => 'd/m/Y',
            'timezone' => 'America/Mexico_City',
            'language' => 'es'
        ],
        'updated_at' => date('Y-m-d H:i:s'),
        'updated_by' => 'system'
    ];
}

$currentPalette = $settings['appearance']['color_palette'] ?? 'purple';

include __DIR__ . '/views/layout/header.php';
?>

<!-- Page Header -->
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
    <div>
        <h1 class="page-title">
            <i class="bi bi-gear me-2 text-primary"></i>
            Configuración del Sistema
        </h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item active">Configuración</li>
            </ol>
        </nav>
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

<form method="POST" action="" id="settingsForm">
    <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
    <input type="hidden" name="action" value="save">
    
    <div class="row g-4">
        <!-- Color Palette -->
        <div class="col-lg-8">
            <div class="card mb-4">
                <div class="card-header bg-transparent border-0">
                    <h5 class="card-title mb-0">
                        <i class="bi bi-palette me-2 text-primary"></i>
                        Paleta de Colores
                    </h5>
                </div>
                <div class="card-body">
                    <p class="text-muted mb-3">Selecciona un tema de colores para el sistema:</p>
                    
                    <div class="row g-3">
                        <?php foreach ($colorPalettes as $key => $palette): ?>
                            <div class="col-6 col-md-4 col-lg-3">
                                <div class="color-palette-option <?= $currentPalette === $key ? 'active' : '' ?>" 
                                     onclick="selectPalette('<?= $key ?>')">
                                    <input type="radio" name="color_palette" value="<?= $key ?>" 
                                           id="palette_<?= $key ?>" class="d-none"
                                           <?= $currentPalette === $key ? 'checked' : '' ?>>
                                    <div class="palette-preview" style="background: <?= $palette['gradient'] ?>"></div>
                                    <div class="palette-name"><?= $palette['name'] ?></div>
                                    <div class="palette-check">
                                        <i class="bi bi-check-circle-fill"></i>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            
            <!-- Company Info -->
            <div class="card mb-4">
                <div class="card-header bg-transparent border-0">
                    <h5 class="card-title mb-0">
                        <i class="bi bi-building me-2 text-info"></i>
                        Información de la Empresa
                    </h5>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Nombre de la Empresa</label>
                            <input type="text" class="form-control" name="company_name" 
                                   value="<?= htmlspecialchars($settings['company']['name'] ?? 'CarTracker') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Slogan</label>
                            <input type="text" class="form-control" name="company_slogan" 
                                   value="<?= htmlspecialchars($settings['company']['slogan'] ?? '') ?>"
                                   placeholder="Sistema de Gestión Vehicular">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Email de Contacto</label>
                            <input type="email" class="form-control" name="company_email" 
                                   value="<?= htmlspecialchars($settings['company']['email'] ?? '') ?>"
                                   placeholder="contacto@empresa.com">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Teléfono</label>
                            <input type="text" class="form-control" name="company_phone" 
                                   value="<?= htmlspecialchars($settings['company']['phone'] ?? '') ?>"
                                   placeholder="+52 123 456 7890">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Dirección</label>
                            <textarea class="form-control" name="company_address" rows="2"
                                      placeholder="Dirección de la empresa"><?= htmlspecialchars($settings['company']['address'] ?? '') ?></textarea>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Rental Settings -->
            <div class="card mb-4">
                <div class="card-header bg-transparent border-0">
                    <h5 class="card-title mb-0">
                        <i class="bi bi-key me-2 text-success"></i>
                        Configuración de Rentas
                    </h5>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Tarifa por Km (Por defecto)</label>
                            <div class="input-group">
                                <span class="input-group-text"><?= $settings['rentals']['currency_symbol'] ?? '$' ?></span>
                                <input type="number" class="form-control" name="default_rate_per_km" 
                                       step="0.01" min="0"
                                       value="<?= $settings['rentals']['default_rate_per_km'] ?? 5.00 ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Símbolo de Moneda</label>
                            <select class="form-select" name="currency_symbol">
                                <option value="$" <?= ($settings['rentals']['currency_symbol'] ?? '$') === '$' ? 'selected' : '' ?>>$ (Peso/Dólar)</option>
                                <option value="€" <?= ($settings['rentals']['currency_symbol'] ?? '') === '€' ? 'selected' : '' ?>>€ (Euro)</option>
                                <option value="Q" <?= ($settings['rentals']['currency_symbol'] ?? '') === 'Q' ? 'selected' : '' ?>>Q (Quetzal)</option>
                                <option value="S/." <?= ($settings['rentals']['currency_symbol'] ?? '') === 'S/.' ? 'selected' : '' ?>>S/. (Sol)</option>
                                <option value="Bs" <?= ($settings['rentals']['currency_symbol'] ?? '') === 'Bs' ? 'selected' : '' ?>>Bs (Bolívar)</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Recordatorio Mantenimiento</label>
                            <div class="input-group">
                                <input type="number" class="form-control" name="default_reminder_km" 
                                       min="1000" step="1000"
                                       value="<?= $settings['maintenances']['default_reminder_km'] ?? 5000 ?>">
                                <span class="input-group-text">km</span>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" name="require_client_phone" 
                                       id="require_client_phone"
                                       <?= ($settings['rentals']['require_client_phone'] ?? true) ? 'checked' : '' ?>>
                                <label class="form-check-label" for="require_client_phone">
                                    Requerir teléfono del cliente en rentas
                                </label>
                            </div>
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" name="require_client_document" 
                                       id="require_client_document"
                                       <?= ($settings['rentals']['require_client_document'] ?? false) ? 'checked' : '' ?>>
                                <label class="form-check-label" for="require_client_document">
                                    Requerir documento de identidad del cliente
                                </label>
                            </div>
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" name="auto_update_mileage" 
                                       id="auto_update_mileage"
                                       <?= ($settings['rentals']['auto_update_mileage'] ?? true) ? 'checked' : '' ?>>
                                <label class="form-check-label" for="auto_update_mileage">
                                    Actualizar kilometraje del vehículo automáticamente al check-in
                                </label>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="enable_alerts" 
                                       id="enable_alerts"
                                       <?= ($settings['maintenances']['enable_alerts'] ?? true) ? 'checked' : '' ?>>
                                <label class="form-check-label" for="enable_alerts">
                                    Habilitar alertas de mantenimiento
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Trip Configuration -->
            <div class="card mb-4">
                <div class="card-header bg-transparent border-0">
                    <h5 class="card-title mb-0">
                        <i class="bi bi-signpost-2 me-2 text-info"></i>
                        Configuración de Salidas (Diligencias)
                    </h5>
                </div>
                <div class="card-body">
                    <p class="text-muted small mb-3">
                        Configure las listas de destinos y propósitos que aparecerán al registrar salidas de tipo "Diligencia" u "Otro".
                        Ingrese una opción por línea.
                    </p>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">
                                <i class="bi bi-geo-alt me-1"></i>Destinos
                            </label>
                            <textarea class="form-control" name="trip_destinations" rows="8" 
                                      placeholder="Oficina Central&#10;Aeropuerto&#10;Terminal&#10;..."><?= htmlspecialchars(implode("\n", $settings['trips']['destinations'] ?? [])) ?></textarea>
                            <small class="text-muted">Una opción por línea</small>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">
                                <i class="bi bi-list-task me-1"></i>Propósitos
                            </label>
                            <textarea class="form-control" name="trip_purposes" rows="8" 
                                      placeholder="Traslado de personal&#10;Entrega de documentos&#10;..."><?= htmlspecialchars(implode("\n", $settings['trips']['purposes'] ?? [])) ?></textarea>
                            <small class="text-muted">Una opción por línea</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Sidebar Settings -->
        <div class="col-lg-4">
            <!-- Appearance -->
            <div class="card mb-4">
                <div class="card-header bg-transparent border-0">
                    <h5 class="card-title mb-0">
                        <i class="bi bi-display me-2 text-warning"></i>
                        Apariencia
                    </h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label">Tema por Defecto</label>
                        <select class="form-select" name="default_theme">
                            <option value="light" <?= ($settings['appearance']['default_theme'] ?? 'light') === 'light' ? 'selected' : '' ?>>Claro</option>
                            <option value="dark" <?= ($settings['appearance']['default_theme'] ?? '') === 'dark' ? 'selected' : '' ?>>Oscuro</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Estilo del Sidebar</label>
                        <select class="form-select" name="sidebar_style">
                            <option value="gradient" <?= ($settings['appearance']['sidebar_style'] ?? 'gradient') === 'gradient' ? 'selected' : '' ?>>Gradiente</option>
                            <option value="solid" <?= ($settings['appearance']['sidebar_style'] ?? '') === 'solid' ? 'selected' : '' ?>>Color Sólido</option>
                        </select>
                    </div>
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" name="show_logo" id="show_logo"
                               <?= ($settings['appearance']['show_logo'] ?? true) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="show_logo">
                            Mostrar logo en sidebar
                        </label>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="compact_sidebar" id="compact_sidebar"
                               <?= ($settings['appearance']['compact_sidebar'] ?? false) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="compact_sidebar">
                            Sidebar compacto por defecto
                        </label>
                    </div>
                </div>
            </div>
            
            <!-- System Settings -->
            <div class="card mb-4">
                <div class="card-header bg-transparent border-0">
                    <h5 class="card-title mb-0">
                        <i class="bi bi-sliders me-2 text-secondary"></i>
                        Sistema
                    </h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label">Elementos por Página</label>
                        <select class="form-select" name="items_per_page">
                            <option value="10" <?= ($settings['system']['items_per_page'] ?? 10) == 10 ? 'selected' : '' ?>>10</option>
                            <option value="25" <?= ($settings['system']['items_per_page'] ?? 10) == 25 ? 'selected' : '' ?>>25</option>
                            <option value="50" <?= ($settings['system']['items_per_page'] ?? 10) == 50 ? 'selected' : '' ?>>50</option>
                            <option value="100" <?= ($settings['system']['items_per_page'] ?? 10) == 100 ? 'selected' : '' ?>>100</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Formato de Fecha</label>
                        <select class="form-select" name="date_format">
                            <option value="d/m/Y" <?= ($settings['system']['date_format'] ?? 'd/m/Y') === 'd/m/Y' ? 'selected' : '' ?>>DD/MM/AAAA</option>
                            <option value="m/d/Y" <?= ($settings['system']['date_format'] ?? '') === 'm/d/Y' ? 'selected' : '' ?>>MM/DD/AAAA</option>
                            <option value="Y-m-d" <?= ($settings['system']['date_format'] ?? '') === 'Y-m-d' ? 'selected' : '' ?>>AAAA-MM-DD</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Zona Horaria</label>
                        <select class="form-select" name="timezone">
                            <option value="America/Mexico_City" <?= ($settings['system']['timezone'] ?? '') === 'America/Mexico_City' ? 'selected' : '' ?>>México (Ciudad de México)</option>
                            <option value="America/Guatemala" <?= ($settings['system']['timezone'] ?? '') === 'America/Guatemala' ? 'selected' : '' ?>>Guatemala</option>
                            <option value="America/Bogota" <?= ($settings['system']['timezone'] ?? '') === 'America/Bogota' ? 'selected' : '' ?>>Colombia (Bogotá)</option>
                            <option value="America/Lima" <?= ($settings['system']['timezone'] ?? '') === 'America/Lima' ? 'selected' : '' ?>>Perú (Lima)</option>
                            <option value="America/Santiago" <?= ($settings['system']['timezone'] ?? '') === 'America/Santiago' ? 'selected' : '' ?>>Chile (Santiago)</option>
                            <option value="America/Buenos_Aires" <?= ($settings['system']['timezone'] ?? '') === 'America/Buenos_Aires' ? 'selected' : '' ?>>Argentina (Buenos Aires)</option>
                            <option value="Europe/Madrid" <?= ($settings['system']['timezone'] ?? '') === 'Europe/Madrid' ? 'selected' : '' ?>>España (Madrid)</option>
                        </select>
                    </div>
                </div>
            </div>
            
            <!-- Preview -->
            <div class="card mb-4">
                <div class="card-header bg-transparent border-0">
                    <h5 class="card-title mb-0">
                        <i class="bi bi-eye me-2 text-info"></i>
                        Vista Previa
                    </h5>
                </div>
                <div class="card-body">
                    <div id="colorPreview" class="rounded p-3 text-white text-center" 
                         style="background: <?= $colorPalettes[$currentPalette]['gradient'] ?>">
                        <i class="bi bi-car-front display-6"></i>
                        <div class="mt-2 fw-bold"><?= htmlspecialchars($settings['company']['name'] ?? 'CarTracker') ?></div>
                        <small><?= htmlspecialchars($settings['company']['slogan'] ?? '') ?></small>
                    </div>
                </div>
            </div>
            
            <!-- Actions -->
            <div class="card">
                <div class="card-body">
                    <div class="d-grid gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check-lg me-1"></i>Guardar Configuración
                        </button>
                        <button type="button" class="btn btn-outline-warning" onclick="confirmReset()">
                            <i class="bi bi-arrow-counterclockwise me-1"></i>Restablecer Valores
                        </button>
                    </div>
                    
                    <?php if (!empty($settings['updated_at'])): ?>
                    <div class="text-center mt-3">
                        <small class="text-muted">
                            Última actualización: <?= date('d/m/Y H:i', strtotime($settings['updated_at'])) ?>
                            <br>por <?= htmlspecialchars($settings['updated_by'] ?? 'N/A') ?>
                        </small>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</form>

<!-- Reset Modal -->
<div class="modal fade" id="resetModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                <input type="hidden" name="action" value="reset">
                
                <div class="modal-header">
                    <h5 class="modal-title text-warning">
                        <i class="bi bi-exclamation-triangle me-2"></i>
                        Restablecer Configuración
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <p>¿Estás seguro de que deseas restablecer toda la configuración a los valores por defecto?</p>
                    <div class="alert alert-warning mb-0">
                        <i class="bi bi-exclamation-triangle me-2"></i>
                        Esta acción no se puede deshacer.
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-warning">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>Restablecer
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
.color-palette-option {
    border: 2px solid transparent;
    border-radius: 12px;
    padding: 10px;
    cursor: pointer;
    transition: all 0.2s ease;
    position: relative;
    background: var(--bs-body-bg);
}

.color-palette-option:hover {
    border-color: var(--bs-primary);
    transform: translateY(-2px);
}

.color-palette-option.active {
    border-color: var(--bs-primary);
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}

.palette-preview {
    height: 60px;
    border-radius: 8px;
    margin-bottom: 8px;
}

.palette-name {
    font-size: 0.75rem;
    text-align: center;
    color: var(--bs-body-color);
}

.palette-check {
    position: absolute;
    top: 8px;
    right: 8px;
    color: var(--bs-success);
    font-size: 1.2rem;
    display: none;
}

.color-palette-option.active .palette-check {
    display: block;
}

#colorPreview {
    transition: background 0.3s ease;
}
</style>

<?php
$palettesJson = json_encode($colorPalettes);

$extraScripts = <<<HTML
<script>
    const colorPalettes = {$palettesJson};
    const resetModal = new bootstrap.Modal(document.getElementById('resetModal'));
    
    function selectPalette(key) {
        // Deseleccionar todos
        document.querySelectorAll('.color-palette-option').forEach(el => {
            el.classList.remove('active');
        });
        
        // Seleccionar el nuevo
        const option = document.querySelector('#palette_' + key).closest('.color-palette-option');
        option.classList.add('active');
        document.querySelector('#palette_' + key).checked = true;
        
        // Actualizar preview
        const palette = colorPalettes[key];
        document.getElementById('colorPreview').style.background = palette.gradient;
    }
    
    function confirmReset() {
        resetModal.show();
    }
</script>
HTML;

include __DIR__ . '/views/layout/footer.php';
?>
