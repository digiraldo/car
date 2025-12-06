<?php
/**
 * reports.php - Módulo de Reportes y Exportaciones
 * 
 * Genera reportes ejecutivos descargables para Owner y Primary Admin.
 * Soporta filtros por fecha, área, vehículo y tipo de reporte.
 * Exportación en formatos HTML/DataTable, CSV y PDF (opcional).
 * 
 * Fase 13 del PRD.
 */
require_once __DIR__ . '/config.php';

// Verificar autenticación
Middleware::requireAuth();

// Solo Owner y Primary Admin pueden acceder
$userRole = Middleware::getUserRole();
if (!in_array($userRole, ['owner', 'primary_admin', 'admin'])) {
    header('Location: ' . BASE_URL . '/dashboard.php');
    exit;
}

// Obtener contexto del usuario
$userId = Middleware::getUserId();
$isOwner = Middleware::isOwner();
$selectedAreaId = $_SESSION['selected_area_id'] ?? null;

// Inicializar managers
$areaManager = new AreaManager();
$vehicleManager = new VehicleManager();
$jsonHandler = new JsonHandler();

// Obtener todas las áreas (Owner ve todas, Primary Admin solo las suyas)
if ($isOwner) {
    $areas = $areaManager->getAll();
} else {
    $areas = Middleware::getUserAreas();
}

// Obtener todos los vehículos accesibles
if ($isOwner) {
    $vehicles = $vehicleManager->getAll();
} else {
    $accessibleVehicleIds = Middleware::getUserVehicleIds();
    $allVehicles = $vehicleManager->getAll();
    $vehicles = array_filter($allVehicles, fn($v) => in_array($v['id'], $accessibleVehicleIds));
    $vehicles = array_values($vehicles);
}

// Tipos de reportes disponibles
$reportTypes = ReportManager::getReportTypes();

$pageTitle = 'Reportes';
include ROOT_PATH . '/views/layout/header.php';
?>

<div class="container-fluid py-4">
    <!-- Encabezado -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-0">
                <i class="bi bi-file-earmark-bar-graph me-2"></i>Reportes y Exportaciones
            </h1>
            <p class="text-muted mb-0">Genera reportes ejecutivos descargables</p>
        </div>
    </div>

    <!-- Panel de Filtros -->
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="card-title mb-0">
                <i class="bi bi-funnel me-2"></i>Configuración del Reporte
            </h5>
        </div>
        <div class="card-body">
            <form id="reportFiltersForm">
                <div class="row g-3">
                    <!-- Tipo de Reporte -->
                    <div class="col-md-6 col-lg-4">
                        <label for="reportType" class="form-label fw-bold">
                            <i class="bi bi-file-text me-1"></i>Tipo de Reporte
                        </label>
                        <select class="form-select" id="reportType" name="report_type" required>
                            <?php foreach ($reportTypes as $key => $type): ?>
                            <option value="<?= htmlspecialchars($key) ?>" data-icon="<?= $type['icon'] ?>">
                                <?= htmlspecialchars($type['label']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text" id="reportTypeDescription">
                            <?= htmlspecialchars($reportTypes['rentals']['description']) ?>
                        </div>
                    </div>

                    <!-- Rango de Fechas -->
                    <div class="col-md-6 col-lg-4">
                        <label class="form-label fw-bold">
                            <i class="bi bi-calendar-range me-1"></i>Rango de Fechas
                        </label>
                        <div class="input-group">
                            <input type="date" class="form-control" id="startDate" name="start_date" 
                                   value="<?= date('Y-m-01') ?>" required>
                            <span class="input-group-text">a</span>
                            <input type="date" class="form-control" id="endDate" name="end_date" 
                                   value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="form-text">
                            <a href="#" class="text-decoration-none me-2" onclick="setDateRange('today'); return false;">Hoy</a>
                            <a href="#" class="text-decoration-none me-2" onclick="setDateRange('week'); return false;">Esta semana</a>
                            <a href="#" class="text-decoration-none me-2" onclick="setDateRange('month'); return false;">Este mes</a>
                            <a href="#" class="text-decoration-none" onclick="setDateRange('year'); return false;">Este año</a>
                        </div>
                    </div>

                    <!-- Áreas -->
                    <div class="col-md-6 col-lg-4">
                        <label for="areaFilter" class="form-label fw-bold">
                            <i class="bi bi-building me-1"></i>Áreas
                        </label>
                        <select class="form-select" id="areaFilter" name="area_ids[]" multiple>
                            <?php foreach ($areas as $area): ?>
                            <option value="<?= htmlspecialchars($area['id']) ?>">
                                <?= htmlspecialchars($area['name']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Dejar vacío para incluir todas las áreas</div>
                    </div>

                    <!-- Vehículos -->
                    <div class="col-md-6 col-lg-4">
                        <label for="vehicleFilter" class="form-label fw-bold">
                            <i class="bi bi-car-front me-1"></i>Vehículos
                        </label>
                        <select class="form-select" id="vehicleFilter" name="vehicle_ids[]" multiple>
                            <?php foreach ($vehicles as $vehicle): ?>
                            <option value="<?= htmlspecialchars($vehicle['id']) ?>" 
                                    data-area="<?= htmlspecialchars($vehicle['area_id']) ?>">
                                <?= htmlspecialchars($vehicle['plate'] . ' - ' . $vehicle['brand'] . ' ' . $vehicle['model']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Dejar vacío para incluir todos los vehículos</div>
                    </div>

                    <!-- Botones de Acción -->
                    <div class="col-md-6 col-lg-8">
                        <label class="form-label fw-bold">&nbsp;</label>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="submit" class="btn btn-primary" id="btnPreview">
                                <i class="bi bi-eye me-2"></i>Vista Previa
                            </button>
                            <button type="button" class="btn btn-success" id="btnExportCsv" disabled>
                                <i class="bi bi-filetype-csv me-2"></i>Exportar CSV
                            </button>
                            <button type="button" class="btn btn-danger" id="btnExportPdf" disabled>
                                <i class="bi bi-filetype-pdf me-2"></i>Imprimir / PDF
                            </button>
                            <button type="button" class="btn btn-outline-secondary" id="btnClearFilters">
                                <i class="bi bi-x-circle me-2"></i>Limpiar
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Tarjetas de Tipos de Reportes (selector visual) -->
    <div class="row g-3 mb-4" id="reportTypeCards">
        <?php foreach ($reportTypes as $key => $type): ?>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card report-type-card h-100 <?= $key === 'rentals' ? 'active' : '' ?>" 
                 data-type="<?= htmlspecialchars($key) ?>"
                 role="button" tabindex="0"
                 title="<?= htmlspecialchars($type['description']) ?>">
                <div class="card-body text-center py-4">
                    <i class="bi <?= $type['icon'] ?> fs-1 mb-2 text-primary"></i>
                    <h6 class="card-title mb-0"><?= htmlspecialchars($type['label']) ?></h6>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Sección de Totales / Resumen -->
    <div class="card shadow-sm mb-4 d-none" id="summarySection">
        <div class="card-header">
            <h5 class="card-title mb-0">
                <i class="bi bi-graph-up me-2"></i>Resumen del Reporte
            </h5>
        </div>
        <div class="card-body">
            <div class="row g-3" id="summaryCards">
                <!-- Se llena dinámicamente -->
            </div>
        </div>
    </div>

    <!-- Tabla de Resultados -->
    <div class="card shadow-sm" id="resultsSection">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0" id="reportTitle">
                <i class="bi bi-table me-2"></i>Resultados
            </h5>
            <span class="badge bg-secondary" id="resultCount">0 registros</span>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table id="reportTable" class="table table-striped table-hover" style="width:100%">
                    <thead>
                        <tr id="tableHead">
                            <!-- Se llena dinámicamente -->
                        </tr>
                    </thead>
                    <tbody id="tableBody">
                        <!-- Se llena dinámicamente -->
                    </tbody>
                    <tfoot>
                        <tr id="tableFoot">
                            <!-- Se llena dinámicamente -->
                        </tr>
                    </tfoot>
                </table>
            </div>
            
            <!-- Mensaje cuando no hay datos -->
            <div class="text-center py-5 d-none" id="noDataMessage">
                <i class="bi bi-inbox fs-1 text-muted"></i>
                <p class="text-muted mt-2">Configura los filtros y haz clic en "Vista Previa" para generar el reporte</p>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Impresión/PDF -->
<div class="modal fade" id="printModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-printer me-2"></i>Vista de Impresión
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="printContent">
                <!-- Contenido para imprimir -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                <button type="button" class="btn btn-primary" onclick="window.print()">
                    <i class="bi bi-printer me-2"></i>Imprimir
                </button>
            </div>
        </div>
    </div>
</div>

<style>
/* Estilos para las tarjetas de tipo de reporte */
.report-type-card {
    cursor: pointer;
    transition: all 0.3s ease;
    border: 2px solid transparent;
}

.report-type-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 4px 15px rgba(0,0,0,0.15);
}

.report-type-card.active {
    border-color: var(--bs-primary);
    background-color: rgba(var(--bs-primary-rgb), 0.1);
}

.report-type-card .bi {
    transition: transform 0.3s ease;
}

.report-type-card:hover .bi {
    transform: scale(1.1);
}

/* Estilos para resumen */
.summary-stat {
    padding: 1rem;
    border-radius: 0.5rem;
    text-align: center;
}

.summary-stat.positive {
    background: linear-gradient(135deg, #d4edda, #c3e6cb);
    color: #155724;
}

.summary-stat.negative {
    background: linear-gradient(135deg, #f8d7da, #f5c6cb);
    color: #721c24;
}

.summary-stat.neutral {
    background: linear-gradient(135deg, #e2e3e5, #d6d8db);
    color: #383d41;
}

.summary-stat.info {
    background: linear-gradient(135deg, #cce5ff, #b8daff);
    color: #004085;
}

.summary-stat .stat-label {
    font-size: 0.75rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 0.25rem;
}

.summary-stat .stat-value {
    font-size: 1.75rem;
    font-weight: bold;
    margin-bottom: 0;
}

/* Estilos para impresión */
@media print {
    body * {
        visibility: hidden;
    }
    
    #printContent, #printContent * {
        visibility: visible;
    }
    
    #printContent {
        position: absolute;
        left: 0;
        top: 0;
        width: 100%;
    }
    
    .modal-footer, .modal-header .btn-close {
        display: none !important;
    }
}

/* Ajustes para modo oscuro */
[data-bs-theme="dark"] .report-type-card.active {
    background-color: rgba(var(--bs-primary-rgb), 0.2);
}

[data-bs-theme="dark"] .summary-stat.positive {
    background: linear-gradient(135deg, #1e4620, #2d5a30);
    color: #a3cfbb;
}

[data-bs-theme="dark"] .summary-stat.negative {
    background: linear-gradient(135deg, #5a1e24, #6d2832);
    color: #f5c2c7;
}

[data-bs-theme="dark"] .summary-stat.neutral {
    background: linear-gradient(135deg, #343a40, #495057);
    color: #e9ecef;
}

[data-bs-theme="dark"] .summary-stat.info {
    background: linear-gradient(135deg, #1e3a5f, #264b76);
    color: #9ec5fe;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Referencias a elementos
    const reportTypeSelect = document.getElementById('reportType');
    const reportTypeCards = document.querySelectorAll('.report-type-card');
    const reportTypeDescription = document.getElementById('reportTypeDescription');
    const filtersForm = document.getElementById('reportFiltersForm');
    const btnPreview = document.getElementById('btnPreview');
    const btnExportCsv = document.getElementById('btnExportCsv');
    const btnExportPdf = document.getElementById('btnExportPdf');
    const btnClearFilters = document.getElementById('btnClearFilters');
    const summarySection = document.getElementById('summarySection');
    const summaryCards = document.getElementById('summaryCards');
    const tableHead = document.getElementById('tableHead');
    const tableBody = document.getElementById('tableBody');
    const tableFoot = document.getElementById('tableFoot');
    const resultCount = document.getElementById('resultCount');
    const reportTitle = document.getElementById('reportTitle');
    const noDataMessage = document.getElementById('noDataMessage');
    
    let dataTable = null;
    let currentReport = null;
    
    // Descripciones de tipos de reporte
    const reportDescriptions = <?= json_encode(array_map(fn($t) => $t['description'], $reportTypes)) ?>;
    
    // Cambiar tipo de reporte desde select
    reportTypeSelect.addEventListener('change', function() {
        const type = this.value;
        updateReportTypeSelection(type);
        // Generar vista previa automáticamente
        generateReport();
    });
    
    // Cambiar tipo de reporte desde tarjetas
    reportTypeCards.forEach(card => {
        card.addEventListener('click', function() {
            const type = this.dataset.type;
            reportTypeSelect.value = type;
            updateReportTypeSelection(type);
            // Generar vista previa automáticamente
            generateReport();
        });
        
        card.addEventListener('keypress', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                this.click();
            }
        });
    });
    
    function updateReportTypeSelection(type) {
        // Actualizar tarjetas
        reportTypeCards.forEach(c => c.classList.remove('active'));
        document.querySelector(`.report-type-card[data-type="${type}"]`)?.classList.add('active');
        
        // Actualizar descripción
        reportTypeDescription.textContent = reportDescriptions[type] || '';
    }
    
    // Establecer rango de fechas rápido
    window.setDateRange = function(range) {
        const today = new Date();
        let start, end;
        
        switch (range) {
            case 'today':
                start = end = today;
                break;
            case 'week':
                start = new Date(today);
                start.setDate(today.getDate() - today.getDay());
                end = today;
                break;
            case 'month':
                start = new Date(today.getFullYear(), today.getMonth(), 1);
                end = today;
                break;
            case 'year':
                start = new Date(today.getFullYear(), 0, 1);
                end = today;
                break;
        }
        
        document.getElementById('startDate').value = formatDate(start);
        document.getElementById('endDate').value = formatDate(end);
    };
    
    function formatDate(date) {
        return date.toISOString().split('T')[0];
    }
    
    // Vista previa del reporte
    filtersForm.addEventListener('submit', async function(e) {
        e.preventDefault();
        await generateReport();
    });
    
    async function generateReport() {
        btnPreview.disabled = true;
        btnPreview.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Generando...';
        
        try {
            const formData = new FormData(filtersForm);
            const filters = {
                report_type: formData.get('report_type'),
                start_date: formData.get('start_date'),
                end_date: formData.get('end_date'),
                area_ids: formData.getAll('area_ids[]'),
                vehicle_ids: formData.getAll('vehicle_ids[]')
            };
            
            const response = await fetch('<?= BASE_URL ?>/api/reports.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'preview', filters })
            });
            
            const result = await response.json();
            
            if (result.success) {
                currentReport = result.report;
                displayReport(result.report);
                btnExportCsv.disabled = false;
                btnExportPdf.disabled = false;
            } else {
                showToast(result.message || 'Error al generar el reporte', 'error');
            }
        } catch (error) {
            console.error('Error:', error);
            showToast('Error de conexión', 'error');
        } finally {
            btnPreview.disabled = false;
            btnPreview.innerHTML = '<i class="bi bi-eye me-2"></i>Vista Previa';
        }
    }
    
    function displayReport(report) {
        // Actualizar título
        reportTitle.innerHTML = `<i class="bi bi-table me-2"></i>${report.title}`;
        
        // Mostrar resumen
        if (report.type === 'summary') {
            displaySummaryReport(report);
        } else {
            displayTableReport(report);
        }
    }
    
    function displayTableReport(report) {
        // Ocultar mensaje de no datos
        noDataMessage.classList.add('d-none');
        
        // Destruir DataTable existente
        if (dataTable) {
            dataTable.destroy();
            tableHead.innerHTML = '';
            tableBody.innerHTML = '';
            tableFoot.innerHTML = '';
        }
        
        // Construir encabezados
        const columns = report.columns || {};
        const columnKeys = Object.keys(columns);
        
        let headerHtml = columnKeys.map(key => `<th>${columns[key]}</th>`).join('');
        tableHead.innerHTML = headerHtml;
        
        // Construir filas
        const data = report.data || [];
        resultCount.textContent = `${data.length} registros`;
        
        if (data.length === 0) {
            noDataMessage.classList.remove('d-none');
            return;
        }
        
        let bodyHtml = data.map(row => {
            let cells = columnKeys.map(key => {
                let value = row[key] ?? '';
                
                // Formatear valores monetarios
                if (['total', 'cost', 'rental_income', 'trip_expenses', 'maintenance_cost', 'net_balance', 'rate', 'rate_per_km'].includes(key)) {
                    value = formatCurrency(value);
                }
                // Formatear kilometraje
                else if (['km_traveled', 'km_start', 'km_end', 'mileage', 'current_mileage', 'km_total', 'km_rental', 'km_errand', 'km_other'].includes(key)) {
                    value = formatNumber(value) + ' km';
                }
                
                // Aplicar colores a estados
                if (key === 'status_label' || key === 'status') {
                    value = getStatusBadge(row.status || row.status_label);
                }
                
                return `<td>${value}</td>`;
            }).join('');
            return `<tr>${cells}</tr>`;
        }).join('');
        
        tableBody.innerHTML = bodyHtml;
        
        // Mostrar totales si existen
        displayTotals(report.totals, columnKeys);
        
        // Mostrar resumen
        displaySummaryCards(report.totals, report.type);
        
        // Inicializar DataTable
        dataTable = new DataTable('#reportTable', {
            responsive: true,
            language: {
                url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json'
            },
            dom: 'Bfrtip',
            pageLength: 25,
            order: [[0, 'desc']]
        });
    }
    
    function displaySummaryReport(report) {
        // Para reporte resumen, mostrar solo las tarjetas
        summarySection.classList.remove('d-none');
        
        const summary = report.summary || {};
        let html = '';
        
        // Flota
        if (summary.fleet) {
            html += `
                <div class="col-12"><h6 class="text-muted mb-2"><i class="bi bi-car-front me-1"></i>Estado de Flota</h6></div>
                <div class="col-6 col-md-3 col-lg-2">
                    <div class="summary-stat neutral">
                        <div class="stat-label">Total Vehículos</div>
                        <div class="stat-value">${summary.fleet.total_vehicles}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <div class="summary-stat positive">
                        <div class="stat-label">Disponibles</div>
                        <div class="stat-value">${summary.fleet.available}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <div class="summary-stat info">
                        <div class="stat-label">En Uso</div>
                        <div class="stat-value">${summary.fleet.rented}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <div class="summary-stat neutral">
                        <div class="stat-label">Mantenimiento</div>
                        <div class="stat-value">${summary.fleet.maintenance}</div>
                    </div>
                </div>
            `;
        }
        
        // Operaciones
        if (summary.operations) {
            html += `
                <div class="col-12 mt-3"><h6 class="text-muted mb-2"><i class="bi bi-activity me-1"></i>Operaciones</h6></div>
                <div class="col-6 col-md-3 col-lg-2">
                    <div class="summary-stat info">
                        <div class="stat-label">Total Viajes</div>
                        <div class="stat-value">${summary.operations.total_trips}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <div class="summary-stat neutral">
                        <div class="stat-label">Rentas</div>
                        <div class="stat-value">${summary.operations.rentals}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <div class="summary-stat neutral">
                        <div class="stat-label">Diligencias</div>
                        <div class="stat-value">${summary.operations.errands}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <div class="summary-stat positive">
                        <div class="stat-label">Completados</div>
                        <div class="stat-value">${summary.operations.completed}</div>
                    </div>
                </div>
            `;
        }
        
        // Financiero
        if (summary.financial) {
            const balance = summary.financial.net_balance;
            const balanceClass = balance >= 0 ? 'positive' : 'negative';
            
            html += `
                <div class="col-12 mt-3"><h6 class="text-muted mb-2"><i class="bi bi-currency-dollar me-1"></i>Financiero</h6></div>
                <div class="col-6 col-md-3 col-lg-2">
                    <div class="summary-stat positive">
                        <div class="stat-label">Ingresos</div>
                        <div class="stat-value">${formatCurrency(summary.financial.total_income)}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <div class="summary-stat negative">
                        <div class="stat-label">Gastos Viaje</div>
                        <div class="stat-value">${formatCurrency(summary.financial.trip_expenses)}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <div class="summary-stat negative">
                        <div class="stat-label">Mantenimientos</div>
                        <div class="stat-value">${formatCurrency(summary.financial.maintenance_costs)}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <div class="summary-stat ${balanceClass}">
                        <div class="stat-label">Balance Neto</div>
                        <div class="stat-value">${formatCurrency(balance)}</div>
                    </div>
                </div>
            `;
        }
        
        // Kilometraje
        if (summary.mileage) {
            html += `
                <div class="col-12 mt-3"><h6 class="text-muted mb-2"><i class="bi bi-speedometer2 me-1"></i>Kilometraje</h6></div>
                <div class="col-6 col-md-3 col-lg-2">
                    <div class="summary-stat info">
                        <div class="stat-label">Km Total</div>
                        <div class="stat-value">${formatNumber(summary.mileage.total_km)}</div>
                    </div>
                </div>
            `;
        }
        
        // Mantenimiento
        if (summary.maintenance) {
            html += `
                <div class="col-12 mt-3"><h6 class="text-muted mb-2"><i class="bi bi-tools me-1"></i>Mantenimiento</h6></div>
                <div class="col-6 col-md-3 col-lg-2">
                    <div class="summary-stat neutral">
                        <div class="stat-label">Total Eventos</div>
                        <div class="stat-value">${summary.maintenance.total_events}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <div class="summary-stat negative">
                        <div class="stat-label">Costo Total</div>
                        <div class="stat-value">${formatCurrency(summary.maintenance.total_cost)}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <div class="summary-stat positive">
                        <div class="stat-label">Preventivos</div>
                        <div class="stat-value">${summary.maintenance.preventive}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <div class="summary-stat neutral">
                        <div class="stat-label">Correctivos</div>
                        <div class="stat-value">${summary.maintenance.corrective}</div>
                    </div>
                </div>
            `;
        }
        
        summaryCards.innerHTML = html;
        
        // Ocultar tabla para reporte resumen
        tableBody.innerHTML = '';
        tableHead.innerHTML = '';
        resultCount.textContent = 'Resumen ejecutivo';
    }
    
    function displayTotals(totals, columnKeys) {
        if (!totals || Object.keys(totals).length === 0) {
            tableFoot.innerHTML = '';
            return;
        }
        
        // Para reportes tabulares, mostrar fila de totales
        let footerCells = columnKeys.map((key, index) => {
            if (index === 0) {
                return '<th>TOTALES</th>';
            }
            
            // Buscar si hay un total para esta columna
            const totalKey = 'total_' + key.replace('_label', '');
            if (totals[totalKey] !== undefined) {
                let value = totals[totalKey];
                if (['total_income', 'total_trip_expenses', 'total_maintenance', 'net_balance', 'total_cost'].includes(totalKey)) {
                    value = formatCurrency(value);
                } else if (['total_km', 'km_total'].includes(totalKey)) {
                    value = formatNumber(value) + ' km';
                }
                return `<th>${value}</th>`;
            }
            
            if (totals[key] !== undefined && typeof totals[key] !== 'object') {
                return `<th>${totals[key]}</th>`;
            }
            
            return '<th></th>';
        }).join('');
        
        tableFoot.innerHTML = footerCells;
    }
    
    function displaySummaryCards(totals, reportType) {
        if (!totals || Object.keys(totals).length === 0) {
            summarySection.classList.add('d-none');
            return;
        }
        
        summarySection.classList.remove('d-none');
        let html = '';
        
        switch (reportType) {
            case 'rentals':
                html = `
                    <div class="col-6 col-md-3">
                        <div class="summary-stat info">
                            <div class="stat-label">Total Viajes</div>
                            <div class="stat-value">${totals.count || 0}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="summary-stat neutral">
                            <div class="stat-label">Km Total</div>
                            <div class="stat-value">${formatNumber(totals.km_total || 0)}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="summary-stat positive">
                            <div class="stat-label">Ingresos</div>
                            <div class="stat-value">${formatCurrency(totals.revenue || 0)}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="summary-stat ${totals.by_status?.returned > totals.by_status?.in_progress ? 'positive' : 'info'}">
                            <div class="stat-label">Completados</div>
                            <div class="stat-value">${totals.by_status?.returned || 0}</div>
                        </div>
                    </div>
                `;
                break;
                
            case 'maintenances':
                html = `
                    <div class="col-6 col-md-3">
                        <div class="summary-stat info">
                            <div class="stat-label">Total Mantenimientos</div>
                            <div class="stat-value">${totals.count || 0}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="summary-stat negative">
                            <div class="stat-label">Costo Total</div>
                            <div class="stat-value">${formatCurrency(totals.total_cost || 0)}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="summary-stat positive">
                            <div class="stat-label">Preventivos</div>
                            <div class="stat-value">${totals.by_type?.preventive || 0}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="summary-stat neutral">
                            <div class="stat-label">Correctivos</div>
                            <div class="stat-value">${totals.by_type?.corrective || 0}</div>
                        </div>
                    </div>
                `;
                break;
                
            case 'costs':
                const balance = totals.net_balance || 0;
                html = `
                    <div class="col-6 col-md-3">
                        <div class="summary-stat positive">
                            <div class="stat-label">Ingresos</div>
                            <div class="stat-value">${formatCurrency(totals.total_income || 0)}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="summary-stat negative">
                            <div class="stat-label">Gastos Viaje</div>
                            <div class="stat-value">${formatCurrency(totals.total_trip_expenses || 0)}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="summary-stat negative">
                            <div class="stat-label">Mantenimientos</div>
                            <div class="stat-value">${formatCurrency(totals.total_maintenance || 0)}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="summary-stat ${balance >= 0 ? 'positive' : 'negative'}">
                            <div class="stat-label">Balance Neto</div>
                            <div class="stat-value">${formatCurrency(balance)}</div>
                        </div>
                    </div>
                `;
                break;
                
            case 'mileage':
                html = `
                    <div class="col-6 col-md-3">
                        <div class="summary-stat info">
                            <div class="stat-label">Vehículos</div>
                            <div class="stat-value">${totals.vehicles_count || 0}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="summary-stat neutral">
                            <div class="stat-label">Total Viajes</div>
                            <div class="stat-value">${totals.total_trips || 0}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="summary-stat positive">
                            <div class="stat-label">Km Total</div>
                            <div class="stat-value">${formatNumber(totals.total_km || 0)}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="summary-stat info">
                            <div class="stat-label">Km Rentas</div>
                            <div class="stat-value">${formatNumber(totals.total_km_rental || 0)}</div>
                        </div>
                    </div>
                `;
                break;
                
            case 'vehicles':
                html = `
                    <div class="col-6 col-md-3">
                        <div class="summary-stat neutral">
                            <div class="stat-label">Total Vehículos</div>
                            <div class="stat-value">${totals.total || 0}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="summary-stat positive">
                            <div class="stat-label">Disponibles</div>
                            <div class="stat-value">${totals.available || 0}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="summary-stat info">
                            <div class="stat-label">En Uso</div>
                            <div class="stat-value">${totals.rented || 0}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="summary-stat neutral">
                            <div class="stat-label">Mantenimiento</div>
                            <div class="stat-value">${totals.maintenance || 0}</div>
                        </div>
                    </div>
                `;
                break;
        }
        
        summaryCards.innerHTML = html;
    }
    
    function getStatusBadge(status) {
        const badges = {
            'available': '<span class="badge bg-success">Disponible</span>',
            'rented': '<span class="badge bg-primary">En uso</span>',
            'maintenance': '<span class="badge bg-warning text-dark">Mantenimiento</span>',
            'unavailable': '<span class="badge bg-secondary">No disponible</span>',
            'in_progress': '<span class="badge bg-info">En progreso</span>',
            'returned': '<span class="badge bg-success">Completado</span>',
            'cancelled': '<span class="badge bg-danger">Cancelado</span>',
            'Completado': '<span class="badge bg-success">Completado</span>',
            'En progreso': '<span class="badge bg-info">En progreso</span>',
            'Cancelado': '<span class="badge bg-danger">Cancelado</span>',
            'Disponible': '<span class="badge bg-success">Disponible</span>',
            'En uso': '<span class="badge bg-primary">En uso</span>',
            'Mantenimiento': '<span class="badge bg-warning text-dark">Mantenimiento</span>',
            'No disponible': '<span class="badge bg-secondary">No disponible</span>'
        };
        return badges[status] || `<span class="badge bg-secondary">${status}</span>`;
    }
    
    function formatCurrency(value) {
        return new Intl.NumberFormat('es-DO', {
            style: 'currency',
            currency: 'DOP',
            minimumFractionDigits: 2
        }).format(value || 0);
    }
    
    function formatNumber(value) {
        return new Intl.NumberFormat('es-DO').format(value || 0);
    }
    
    // Exportar a CSV
    btnExportCsv.addEventListener('click', async function() {
        if (!currentReport) return;
        
        this.disabled = true;
        this.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Exportando...';
        
        try {
            const formData = new FormData(filtersForm);
            const filters = {
                report_type: formData.get('report_type'),
                start_date: formData.get('start_date'),
                end_date: formData.get('end_date'),
                area_ids: formData.getAll('area_ids[]'),
                vehicle_ids: formData.getAll('vehicle_ids[]')
            };
            
            const response = await fetch('<?= BASE_URL ?>/api/reports.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'export_csv', filters })
            });
            
            const result = await response.json();
            
            if (result.success) {
                // Descargar el CSV
                const blob = new Blob([result.csv], { type: 'text/csv;charset=utf-8;' });
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = `reporte_${filters.report_type}_${filters.start_date}_${filters.end_date}.csv`;
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                URL.revokeObjectURL(url);
                
                showToast('Archivo CSV descargado exitosamente', 'success');
            } else {
                showToast(result.message || 'Error al exportar', 'error');
            }
        } catch (error) {
            console.error('Error:', error);
            showToast('Error de conexión', 'error');
        } finally {
            this.disabled = false;
            this.innerHTML = '<i class="bi bi-filetype-csv me-2"></i>Exportar CSV';
        }
    });
    
    // Exportar a PDF / Imprimir
    btnExportPdf.addEventListener('click', function() {
        if (!currentReport) return;
        
        // Generar contenido para imprimir
        const printContent = document.getElementById('printContent');
        
        let html = `
            <div class="print-header mb-4">
                <h2 class="mb-1">${currentReport.title}</h2>
                <p class="text-muted mb-0">Período: ${currentReport.period}</p>
                <p class="text-muted mb-0">Generado: ${currentReport.generated_at}</p>
            </div>
        `;
        
        // Si es resumen, mostrar las tarjetas
        if (currentReport.type === 'summary') {
            html += summaryCards.innerHTML;
        } else {
            // Agregar resumen si existe
            if (summaryCards.innerHTML) {
                html += `<div class="row g-3 mb-4">${summaryCards.innerHTML}</div>`;
            }
            
            // Agregar tabla
            html += `
                <table class="table table-bordered table-sm">
                    <thead class="table-dark">
                        <tr>${tableHead.innerHTML}</tr>
                    </thead>
                    <tbody>
                        ${tableBody.innerHTML}
                    </tbody>
                    ${tableFoot.innerHTML ? `<tfoot class="table-secondary"><tr>${tableFoot.innerHTML}</tr></tfoot>` : ''}
                </table>
            `;
        }
        
        printContent.innerHTML = html;
        
        // Mostrar modal de impresión
        const printModal = new bootstrap.Modal(document.getElementById('printModal'));
        printModal.show();
    });
    
    // Limpiar filtros
    btnClearFilters.addEventListener('click', function() {
        filtersForm.reset();
        document.getElementById('startDate').value = '<?= date('Y-m-01') ?>';
        document.getElementById('endDate').value = '<?= date('Y-m-d') ?>';
        
        // Resetear selección de tipo
        updateReportTypeSelection('rentals');
        
        // Limpiar resultados
        if (dataTable) {
            dataTable.destroy();
        }
        tableHead.innerHTML = '';
        tableBody.innerHTML = '';
        tableFoot.innerHTML = '';
        summaryCards.innerHTML = '';
        summarySection.classList.add('d-none');
        noDataMessage.classList.remove('d-none');
        resultCount.textContent = '0 registros';
        
        currentReport = null;
        btnExportCsv.disabled = true;
        btnExportPdf.disabled = true;
    });
    
    // Filtrar vehículos cuando cambia el área
    document.getElementById('areaFilter').addEventListener('change', function() {
        const selectedAreas = Array.from(this.selectedOptions).map(opt => opt.value);
        const vehicleSelect = document.getElementById('vehicleFilter');
        
        Array.from(vehicleSelect.options).forEach(opt => {
            if (selectedAreas.length === 0) {
                opt.style.display = '';
            } else {
                opt.style.display = selectedAreas.includes(opt.dataset.area) ? '' : 'none';
            }
        });
    });
    
    // Mostrar mensaje inicial
    noDataMessage.classList.remove('d-none');
});
</script>

<?php include ROOT_PATH . '/views/layout/footer.php'; ?>
