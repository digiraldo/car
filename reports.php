<?php
/**
 * reports.php - Módulo de Reportes y Exportaciones
 * 
 * Genera reportes ejecutivos descargables para Owner y Primary Admin.
 * Diseño moderno con animaciones y experiencia WOW.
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

// Obtener todas las áreas
$areas = $isOwner ? $areaManager->getAll() : Middleware::getUserAreas();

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

<style>
/* ============================================
   ESTILOS MODERNOS PARA REPORTES
   ============================================ */

/* Header con gradiente */
.reports-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 20px;
    padding: 2rem;
    margin-bottom: 2rem;
    color: white;
    position: relative;
    overflow: hidden;
}

.reports-header::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -50%;
    width: 100%;
    height: 200%;
    background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
    animation: pulse-bg 4s ease-in-out infinite;
}

@keyframes pulse-bg {
    0%, 100% { transform: scale(1); opacity: 0.5; }
    50% { transform: scale(1.1); opacity: 0.3; }
}

.reports-header h1 {
    font-size: 2rem;
    font-weight: 700;
    margin-bottom: 0.5rem;
    position: relative;
    z-index: 1;
}

.reports-header p {
    opacity: 0.9;
    margin-bottom: 0;
    position: relative;
    z-index: 1;
}

/* Tarjetas de tipo de reporte - Diseño WOW */
.report-type-card {
    background: var(--bs-body-bg);
    border: none;
    border-radius: 16px;
    cursor: pointer;
    transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
    overflow: hidden;
    position: relative;
}

.report-type-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: linear-gradient(90deg, #667eea, #764ba2);
    transform: scaleX(0);
    transition: transform 0.3s ease;
}

.report-type-card:hover {
    transform: translateY(-8px) scale(1.02);
    box-shadow: 0 20px 40px rgba(102, 126, 234, 0.25);
}

.report-type-card:hover::before {
    transform: scaleX(1);
}

.report-type-card.active {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    transform: translateY(-5px);
    box-shadow: 0 15px 35px rgba(102, 126, 234, 0.4);
}

.report-type-card.active::before {
    display: none;
}

.report-type-card .card-body {
    padding: 1.5rem;
    text-align: center;
}

.report-type-card .icon-wrapper {
    width: 70px;
    height: 70px;
    border-radius: 50%;
    background: linear-gradient(135deg, rgba(102, 126, 234, 0.1), rgba(118, 75, 162, 0.1));
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 1rem;
    transition: all 0.3s ease;
}

.report-type-card.active .icon-wrapper {
    background: rgba(255,255,255,0.2);
}

.report-type-card:hover .icon-wrapper {
    transform: scale(1.1) rotate(5deg);
}

.report-type-card .bi {
    font-size: 2rem;
    background: linear-gradient(135deg, #667eea, #764ba2);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
}

.report-type-card.active .bi {
    background: white;
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
}

.report-type-card h6 {
    font-weight: 600;
    margin-bottom: 0.25rem;
    font-size: 0.95rem;
}

.report-type-card small {
    font-size: 0.75rem;
    opacity: 0.7;
}

/* Panel de filtros moderno */
.filters-panel {
    background: var(--bs-body-bg);
    border-radius: 16px;
    padding: 1.5rem;
    margin-bottom: 2rem;
    box-shadow: 0 4px 20px rgba(0,0,0,0.08);
    border: 1px solid rgba(102, 126, 234, 0.1);
}

.filters-panel .form-label {
    font-weight: 600;
    font-size: 0.85rem;
    color: var(--bs-secondary-color);
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.filters-panel .form-control,
.filters-panel .form-select {
    border-radius: 10px;
    border: 2px solid var(--bs-border-color);
    padding: 0.6rem 1rem;
    transition: all 0.3s ease;
}

.filters-panel .form-control:focus,
.filters-panel .form-select:focus {
    border-color: #667eea;
    box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.15);
}

/* Botones de acción modernos */
.btn-generate {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border: none;
    border-radius: 12px;
    padding: 0.75rem 2rem;
    font-weight: 600;
    color: white;
    transition: all 0.3s ease;
    box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
}

.btn-generate:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(102, 126, 234, 0.4);
    color: white;
}

.btn-export {
    border-radius: 12px;
    padding: 0.75rem 1.5rem;
    font-weight: 600;
    transition: all 0.3s ease;
}

.btn-export:hover:not(:disabled) {
    transform: translateY(-2px);
}

/* Tarjetas de resumen animadas */
.summary-card {
    border-radius: 16px;
    padding: 1.5rem;
    text-align: center;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.summary-card::after {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: linear-gradient(135deg, rgba(255,255,255,0.1), transparent);
    pointer-events: none;
}

.summary-card:hover {
    transform: translateY(-5px);
}

.summary-card.gradient-success {
    background: linear-gradient(135deg, #28a745, #20c997);
    color: white;
}

.summary-card.gradient-danger {
    background: linear-gradient(135deg, #dc3545, #e83e8c);
    color: white;
}

.summary-card.gradient-info {
    background: linear-gradient(135deg, #17a2b8, #6f42c1);
    color: white;
}

.summary-card.gradient-primary {
    background: linear-gradient(135deg, #667eea, #764ba2);
    color: white;
}

.summary-card.gradient-warning {
    background: linear-gradient(135deg, #ffc107, #fd7e14);
    color: #212529;
}

.summary-card.gradient-secondary {
    background: linear-gradient(135deg, #6c757d, #495057);
    color: white;
}

.summary-card .icon {
    font-size: 2.5rem;
    margin-bottom: 0.5rem;
    opacity: 0.9;
}

.summary-card .value {
    font-size: 2rem;
    font-weight: 700;
    margin-bottom: 0.25rem;
}

.summary-card .label {
    font-size: 0.8rem;
    text-transform: uppercase;
    letter-spacing: 1px;
    opacity: 0.9;
}

/* Tabla de resultados moderna */
.results-card {
    border-radius: 16px;
    overflow: hidden;
    box-shadow: 0 4px 20px rgba(0,0,0,0.08);
    border: none;
}

.results-card .card-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 1.25rem 1.5rem;
    border: none;
}

.results-card .card-header h5 {
    margin: 0;
    font-weight: 600;
}

.results-card .badge-count {
    background: rgba(255,255,255,0.2);
    padding: 0.5rem 1rem;
    border-radius: 20px;
    font-weight: 600;
}

#reportTable {
    margin-bottom: 0;
}

#reportTable thead th {
    background: linear-gradient(135deg, #f8f9fa, #e9ecef);
    font-weight: 600;
    text-transform: uppercase;
    font-size: 0.75rem;
    letter-spacing: 0.5px;
    padding: 1rem;
    border: none;
    color: #495057;
}

[data-bs-theme="dark"] #reportTable thead th {
    background: linear-gradient(135deg, #2d3748, #1a202c);
    color: #e2e8f0;
}

#reportTable tbody tr {
    transition: all 0.2s ease;
}

#reportTable tbody tr:hover {
    background-color: rgba(102, 126, 234, 0.05);
    transform: scale(1.005);
}

#reportTable tbody td {
    padding: 1rem;
    vertical-align: middle;
    border-color: var(--bs-border-color);
}

/* Loading spinner elegante */
.loading-overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0,0,0,0.5);
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 9999;
    opacity: 0;
    visibility: hidden;
    transition: all 0.3s ease;
}

.loading-overlay.active {
    opacity: 1;
    visibility: visible;
}

.loading-spinner {
    background: white;
    padding: 2rem 3rem;
    border-radius: 16px;
    text-align: center;
    box-shadow: 0 20px 60px rgba(0,0,0,0.3);
}

.loading-spinner .spinner {
    width: 50px;
    height: 50px;
    border: 4px solid #f3f3f3;
    border-top: 4px solid #667eea;
    border-radius: 50%;
    animation: spin 1s linear infinite;
    margin: 0 auto 1rem;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

/* Empty state */
.empty-state {
    text-align: center;
    padding: 4rem 2rem;
}

.empty-state .icon {
    font-size: 5rem;
    background: linear-gradient(135deg, #667eea, #764ba2);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    margin-bottom: 1rem;
}

.empty-state h4 {
    color: var(--bs-secondary-color);
    margin-bottom: 0.5rem;
}

.empty-state p {
    color: var(--bs-tertiary-color);
}

/* Quick date buttons */
.quick-dates {
    display: flex;
    gap: 0.5rem;
    margin-top: 0.5rem;
    flex-wrap: wrap;
}

.quick-date-btn {
    padding: 0.25rem 0.75rem;
    font-size: 0.75rem;
    border-radius: 20px;
    border: 1px solid var(--bs-border-color);
    background: var(--bs-body-bg);
    color: var(--bs-body-color);
    cursor: pointer;
    transition: all 0.2s ease;
}

.quick-date-btn:hover {
    background: linear-gradient(135deg, #667eea, #764ba2);
    color: white;
    border-color: transparent;
}

/* Animaciones de entrada */
@keyframes fadeInUp {
    from {
        opacity: 0;
        transform: translateY(20px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.animate-in {
    animation: fadeInUp 0.5s ease forwards;
}

.delay-1 { animation-delay: 0.1s; }
.delay-2 { animation-delay: 0.2s; }
.delay-3 { animation-delay: 0.3s; }
.delay-4 { animation-delay: 0.4s; }
.delay-5 { animation-delay: 0.5s; }
.delay-6 { animation-delay: 0.6s; }

/* Print styles */
@media print {
    .reports-header, .filters-panel, .report-type-card, 
    .btn-export, .quick-dates, .dataTables_filter,
    .dataTables_length, .dataTables_paginate {
        display: none !important;
    }
    
    .results-card {
        box-shadow: none !important;
    }
}

/* Responsive */
@media (max-width: 768px) {
    .reports-header {
        padding: 1.5rem;
    }
    
    .reports-header h1 {
        font-size: 1.5rem;
    }
    
    .summary-card .value {
        font-size: 1.5rem;
    }
}
</style>

<div class="container-fluid py-4">
    <!-- Loading Overlay -->
    <div class="loading-overlay" id="loadingOverlay">
        <div class="loading-spinner">
            <div class="spinner"></div>
            <p class="mb-0 fw-semibold">Generando reporte...</p>
        </div>
    </div>

    <!-- Header con gradiente -->
    <div class="reports-header animate-in">
        <div class="row align-items-center">
            <div class="col">
                <h1><i class="bi bi-bar-chart-line-fill me-3"></i>Centro de Reportes</h1>
                <p><i class="bi bi-lightning-charge me-1"></i>Genera informes ejecutivos en tiempo real</p>
            </div>
            <div class="col-auto d-none d-md-block">
                <i class="bi bi-file-earmark-bar-graph" style="font-size: 4rem; opacity: 0.3;"></i>
            </div>
        </div>
    </div>

    <!-- Tarjetas de tipos de reportes -->
    <div class="row g-3 mb-4">
        <?php 
        $delay = 1;
        $gradients = [
            'rentals' => 'bi-key-fill',
            'maintenances' => 'bi-tools',
            'costs' => 'bi-cash-stack',
            'mileage' => 'bi-speedometer2',
            'vehicles' => 'bi-car-front-fill',
            'summary' => 'bi-graph-up-arrow'
        ];
        foreach ($reportTypes as $key => $type): 
        ?>
        <div class="col-6 col-md-4 col-xl-2 animate-in delay-<?= $delay ?>">
            <div class="report-type-card <?= $key === 'rentals' ? 'active' : '' ?>" 
                 data-type="<?= htmlspecialchars($key) ?>"
                 role="button" tabindex="0">
                <div class="card-body">
                    <div class="icon-wrapper">
                        <i class="bi <?= $gradients[$key] ?? $type['icon'] ?>"></i>
                    </div>
                    <h6><?= htmlspecialchars($type['label']) ?></h6>
                    <small class="d-none d-lg-block"><?= htmlspecialchars($type['description']) ?></small>
                </div>
            </div>
        </div>
        <?php $delay++; endforeach; ?>
    </div>

    <!-- Panel de filtros -->
    <div class="filters-panel animate-in delay-3">
        <form id="reportFiltersForm">
            <input type="hidden" id="reportType" name="report_type" value="rentals">
            <div class="row g-3 align-items-end">
                <!-- Rango de Fechas -->
                <div class="col-md-6 col-lg-3">
                    <label class="form-label">
                        <i class="bi bi-calendar3 me-1"></i>Desde
                    </label>
                    <input type="date" class="form-control" id="startDate" name="start_date" 
                           value="<?= date('Y-m-01') ?>">
                </div>
                <div class="col-md-6 col-lg-3">
                    <label class="form-label">
                        <i class="bi bi-calendar3 me-1"></i>Hasta
                    </label>
                    <input type="date" class="form-control" id="endDate" name="end_date" 
                           value="<?= date('Y-m-d') ?>">
                    <div class="quick-dates">
                        <button type="button" class="quick-date-btn" onclick="setDateRange('today')">Hoy</button>
                        <button type="button" class="quick-date-btn" onclick="setDateRange('week')">Semana</button>
                        <button type="button" class="quick-date-btn" onclick="setDateRange('month')">Mes</button>
                        <button type="button" class="quick-date-btn" onclick="setDateRange('year')">Año</button>
                    </div>
                </div>

                <!-- Áreas -->
                <div class="col-md-6 col-lg-2">
                    <label class="form-label">
                        <i class="bi bi-building me-1"></i>Área
                    </label>
                    <select class="form-select" id="areaFilter" name="area_ids[]">
                        <option value="">Todas las áreas</option>
                        <?php foreach ($areas as $area): ?>
                        <option value="<?= htmlspecialchars($area['id']) ?>">
                            <?= htmlspecialchars($area['name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Vehículos -->
                <div class="col-md-6 col-lg-2">
                    <label class="form-label">
                        <i class="bi bi-car-front me-1"></i>Vehículo
                    </label>
                    <select class="form-select" id="vehicleFilter" name="vehicle_ids[]">
                        <option value="">Todos los vehículos</option>
                        <?php foreach ($vehicles as $vehicle): ?>
                        <option value="<?= htmlspecialchars($vehicle['id']) ?>" data-area="<?= htmlspecialchars($vehicle['area_id'] ?? '') ?>">
                            <?= htmlspecialchars($vehicle['plate']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Botones -->
                <div class="col-lg-2">
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-generate flex-grow-1" id="btnGenerate">
                            <i class="bi bi-lightning-charge-fill me-1"></i>Generar
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <!-- Resumen con tarjetas -->
    <div class="row g-3 mb-4 d-none" id="summarySection">
        <!-- Se llena dinámicamente -->
    </div>

    <!-- Tabla de resultados -->
    <div class="card results-card animate-in delay-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 id="reportTitle">
                <i class="bi bi-table me-2"></i>Selecciona un tipo de reporte
            </h5>
            <div class="d-flex align-items-center gap-2">
                <span class="badge-count" id="resultCount">0 registros</span>
                <button type="button" class="btn btn-success btn-export btn-sm" id="btnExportCsv" disabled>
                    <i class="bi bi-filetype-csv me-1"></i>CSV
                </button>
                <button type="button" class="btn btn-danger btn-export btn-sm" id="btnExportPdf" disabled>
                    <i class="bi bi-printer me-1"></i>Imprimir
                </button>
            </div>
        </div>
        <div class="card-body p-0">
            <!-- Estado vacío inicial -->
            <div class="empty-state" id="emptyState">
                <div class="icon">
                    <i class="bi bi-bar-chart-line"></i>
                </div>
                <h4>Selecciona un reporte para comenzar</h4>
                <p>Haz clic en cualquiera de las tarjetas de arriba para generar un reporte</p>
            </div>
            
            <!-- Tabla -->
            <div class="table-responsive d-none" id="tableContainer">
                <table id="reportTable" class="table table-hover mb-0">
                    <thead>
                        <tr id="tableHead"></tr>
                    </thead>
                    <tbody id="tableBody"></tbody>
                    <tfoot id="tableFoot"></tfoot>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Impresión -->
<div class="modal fade" id="printModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="bi bi-printer me-2"></i>Vista de Impresión</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="printContent"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                <button type="button" class="btn btn-primary" onclick="window.print()">
                    <i class="bi bi-printer me-2"></i>Imprimir
                </button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Referencias
    const reportTypeCards = document.querySelectorAll('.report-type-card');
    const reportTypeInput = document.getElementById('reportType');
    const filtersForm = document.getElementById('reportFiltersForm');
    const btnGenerate = document.getElementById('btnGenerate');
    const btnExportCsv = document.getElementById('btnExportCsv');
    const btnExportPdf = document.getElementById('btnExportPdf');
    const summarySection = document.getElementById('summarySection');
    const tableContainer = document.getElementById('tableContainer');
    const emptyState = document.getElementById('emptyState');
    const tableHead = document.getElementById('tableHead');
    const tableBody = document.getElementById('tableBody');
    const tableFoot = document.getElementById('tableFoot');
    const resultCount = document.getElementById('resultCount');
    const reportTitle = document.getElementById('reportTitle');
    const loadingOverlay = document.getElementById('loadingOverlay');
    
    let dataTable = null;
    let currentReport = null;
    
    // Labels de tipos de reporte
    const reportLabels = <?= json_encode(array_map(fn($t) => $t['label'], $reportTypes)) ?>;
    
    // Evento de clic en tarjetas de tipo
    reportTypeCards.forEach(card => {
        card.addEventListener('click', function() {
            const type = this.dataset.type;
            
            // Actualizar selección visual
            reportTypeCards.forEach(c => c.classList.remove('active'));
            this.classList.add('active');
            
            // Actualizar input hidden
            reportTypeInput.value = type;
            
            // Generar reporte automáticamente
            generateReport();
        });
        
        card.addEventListener('keypress', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                this.click();
            }
        });
    });
    
    // Rango de fechas rápido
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
        
        document.getElementById('startDate').value = formatDateISO(start);
        document.getElementById('endDate').value = formatDateISO(end);
        
        // Regenerar si ya hay reporte
        if (currentReport) {
            generateReport();
        }
    };
    
    function formatDateISO(date) {
        return date.toISOString().split('T')[0];
    }
    
    // Submit del formulario
    filtersForm.addEventListener('submit', function(e) {
        e.preventDefault();
        generateReport();
    });
    
    // Generar reporte
    async function generateReport() {
        showLoading(true);
        
        try {
            const formData = new FormData(filtersForm);
            const areaValue = formData.get('area_ids[]');
            const vehicleValue = formData.get('vehicle_ids[]');
            
            const filters = {
                report_type: formData.get('report_type'),
                start_date: formData.get('start_date'),
                end_date: formData.get('end_date'),
                area_ids: areaValue ? [areaValue] : [],
                vehicle_ids: vehicleValue ? [vehicleValue] : []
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
                console.error('Error:', result);
            }
        } catch (error) {
            console.error('Error:', error);
            showToast('Error de conexión al servidor', 'error');
        } finally {
            showLoading(false);
        }
    }
    
    function showLoading(show) {
        if (show) {
            loadingOverlay.classList.add('active');
        } else {
            loadingOverlay.classList.remove('active');
        }
    }
    
    function displayReport(report) {
        // Actualizar título
        reportTitle.innerHTML = `<i class="bi bi-file-earmark-bar-graph me-2"></i>${report.title}`;
        
        // Ocultar estado vacío
        emptyState.classList.add('d-none');
        
        // Mostrar resumen
        displaySummary(report);
        
        // Mostrar tabla (excepto para summary)
        if (report.type === 'summary') {
            tableContainer.classList.add('d-none');
            resultCount.textContent = 'Resumen ejecutivo';
        } else {
            displayTable(report);
        }
    }
    
    function displaySummary(report) {
        const totals = report.totals || {};
        const summary = report.summary || {};
        let html = '';
        
        if (report.type === 'summary') {
            // Resumen ejecutivo completo
            if (summary.fleet) {
                html += createSummaryCard('car-front-fill', summary.fleet.total_vehicles, 'Total Vehículos', 'gradient-primary');
                html += createSummaryCard('check-circle-fill', summary.fleet.available, 'Disponibles', 'gradient-success');
                html += createSummaryCard('key-fill', summary.fleet.rented, 'En Uso', 'gradient-info');
                html += createSummaryCard('tools', summary.fleet.maintenance, 'Mantenimiento', 'gradient-warning');
            }
            if (summary.operations) {
                html += createSummaryCard('signpost-2-fill', summary.operations.total_trips, 'Total Viajes', 'gradient-primary');
                html += createSummaryCard('check2-all', summary.operations.completed, 'Completados', 'gradient-success');
            }
            if (summary.financial) {
                html += createSummaryCard('currency-dollar', summary.financial.total_income, 'Ingresos', 'gradient-success', true);
                html += createSummaryCard('cash-stack', summary.financial.net_balance, 'Balance', summary.financial.net_balance >= 0 ? 'gradient-success' : 'gradient-danger', true);
            }
            if (summary.mileage) {
                html += createSummaryCard('speedometer2', summary.mileage.total_km, 'Km Totales', 'gradient-info', false, ' km');
            }
        } else if (report.type === 'rentals') {
            html += createSummaryCard('signpost-2-fill', totals.count || 0, 'Total Viajes', 'gradient-primary');
            html += createSummaryCard('speedometer2', totals.km_total || 0, 'Km Recorridos', 'gradient-info', false, ' km');
            html += createSummaryCard('currency-dollar', totals.revenue || 0, 'Ingresos', 'gradient-success', true);
            html += createSummaryCard('check2-circle', totals.by_status?.returned || 0, 'Completados', 'gradient-success');
        } else if (report.type === 'maintenances') {
            html += createSummaryCard('tools', totals.count || 0, 'Total Mant.', 'gradient-primary');
            html += createSummaryCard('currency-dollar', totals.total_cost || 0, 'Costo Total', 'gradient-danger', true);
            html += createSummaryCard('shield-check', totals.by_type?.preventive || 0, 'Preventivos', 'gradient-success');
            html += createSummaryCard('wrench-adjustable', totals.by_type?.corrective || 0, 'Correctivos', 'gradient-warning');
        } else if (report.type === 'costs') {
            html += createSummaryCard('graph-up-arrow', totals.total_income || 0, 'Ingresos', 'gradient-success', true);
            html += createSummaryCard('graph-down-arrow', totals.total_trip_expenses || 0, 'Gastos Viaje', 'gradient-danger', true);
            html += createSummaryCard('tools', totals.total_maintenance || 0, 'Mantenimientos', 'gradient-warning', true);
            html += createSummaryCard('calculator', totals.net_balance || 0, 'Balance Neto', totals.net_balance >= 0 ? 'gradient-success' : 'gradient-danger', true);
        } else if (report.type === 'mileage') {
            html += createSummaryCard('car-front-fill', totals.vehicles_count || 0, 'Vehículos', 'gradient-primary');
            html += createSummaryCard('signpost-2-fill', totals.total_trips || 0, 'Viajes', 'gradient-info');
            html += createSummaryCard('speedometer2', totals.total_km || 0, 'Km Total', 'gradient-success', false, ' km');
            html += createSummaryCard('key-fill', totals.total_km_rental || 0, 'Km Rentas', 'gradient-warning', false, ' km');
        } else if (report.type === 'vehicles') {
            html += createSummaryCard('car-front-fill', totals.total || 0, 'Total', 'gradient-primary');
            html += createSummaryCard('check-circle-fill', totals.available || 0, 'Disponibles', 'gradient-success');
            html += createSummaryCard('key-fill', totals.rented || 0, 'En Uso', 'gradient-info');
            html += createSummaryCard('tools', totals.maintenance || 0, 'Mantenimiento', 'gradient-warning');
        }
        
        if (html) {
            summarySection.innerHTML = html;
            summarySection.classList.remove('d-none');
        } else {
            summarySection.classList.add('d-none');
        }
    }
    
    function createSummaryCard(icon, value, label, gradient, isCurrency = false, suffix = '') {
        let displayValue = value;
        if (isCurrency) {
            displayValue = formatCurrency(value);
        } else if (typeof value === 'number') {
            displayValue = formatNumber(value) + suffix;
        }
        
        return `
            <div class="col-6 col-md-3 col-xl">
                <div class="summary-card ${gradient}">
                    <div class="icon"><i class="bi bi-${icon}"></i></div>
                    <div class="value">${displayValue}</div>
                    <div class="label">${label}</div>
                </div>
            </div>
        `;
    }
    
    function displayTable(report) {
        // Destruir DataTable existente
        if (dataTable) {
            dataTable.destroy();
            tableHead.innerHTML = '';
            tableBody.innerHTML = '';
            tableFoot.innerHTML = '';
        }
        
        const columns = report.columns || {};
        const columnKeys = Object.keys(columns);
        const data = report.data || [];
        
        resultCount.textContent = `${data.length} registros`;
        
        if (data.length === 0) {
            tableContainer.classList.add('d-none');
            emptyState.innerHTML = `
                <div class="icon"><i class="bi bi-inbox"></i></div>
                <h4>Sin resultados</h4>
                <p>No se encontraron datos para los filtros seleccionados</p>
            `;
            emptyState.classList.remove('d-none');
            return;
        }
        
        // Construir encabezados
        tableHead.innerHTML = columnKeys.map(key => `<th>${columns[key]}</th>`).join('');
        
        // Construir filas
        tableBody.innerHTML = data.map(row => {
            const cells = columnKeys.map(key => {
                let value = row[key] ?? '';
                let orderValue = '';

                // Orden cronológico robusto para columnas de fecha
                if (key === 'date' && row.date_order !== undefined) {
                    orderValue = Number(row.date_order) || 0;
                } else if (key === 'scheduled_date' && row.scheduled_date_order !== undefined) {
                    orderValue = Number(row.scheduled_date_order) || 0;
                } else if (/date|datetime|scheduled_date|completed_at/i.test(key)) {
                    orderValue = parseFlexibleDateToTimestamp(value);
                }
                
                // Formatear valores
                if (['total', 'cost', 'rental_income', 'trip_expenses', 'maintenance_cost', 'net_balance', 'rate', 'rate_per_km'].includes(key)) {
                    const numVal = parseFloat(value) || 0;
                    const colorClass = key === 'net_balance' ? (numVal >= 0 ? 'text-success' : 'text-danger') : '';
                    value = `<span class="${colorClass} fw-semibold">${formatCurrency(numVal)}</span>`;
                } else if (['km_traveled', 'km_start', 'km_end', 'mileage', 'current_mileage', 'km_total', 'km_rental', 'km_errand', 'km_other'].includes(key)) {
                    value = `<span class="text-info">${formatNumber(value)} km</span>`;
                } else if (key === 'status_label') {
                    value = getStatusBadge(row.status || value);
                } else if (key === 'type_label') {
                    value = getTypeBadge(row.type || value);
                }

                if (orderValue !== '') {
                    return `<td data-order="${orderValue}">${value}</td>`;
                }

                return `<td>${value}</td>`;
            }).join('');
            return `<tr>${cells}</tr>`;
        }).join('');
        
        tableContainer.classList.remove('d-none');
        
        // Inicializar DataTable
        dataTable = new DataTable('#reportTable', {
            responsive: true,
            language: {
                url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json'
            },
            pageLength: 15,
            order: [[0, 'desc']],
            dom: '<"row"<"col-sm-12 col-md-6"l><"col-sm-12 col-md-6"f>>rtip'
        });
    }
    
    function getStatusBadge(status) {
        const badges = {
            'available': '<span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Disponible</span>',
            'rented': '<span class="badge bg-primary"><i class="bi bi-key me-1"></i>En uso</span>',
            'maintenance': '<span class="badge bg-warning text-dark"><i class="bi bi-tools me-1"></i>Mantenimiento</span>',
            'unavailable': '<span class="badge bg-secondary"><i class="bi bi-x-circle me-1"></i>No disponible</span>',
            'active': '<span class="badge bg-info"><i class="bi bi-hourglass-split me-1"></i>En progreso</span>',
            'in_progress': '<span class="badge bg-info"><i class="bi bi-hourglass-split me-1"></i>En progreso</span>',
            'returned': '<span class="badge bg-success"><i class="bi bi-check2-all me-1"></i>Completado</span>',
            'cancelled': '<span class="badge bg-danger"><i class="bi bi-x-lg me-1"></i>Cancelado</span>',
            'Completado': '<span class="badge bg-success"><i class="bi bi-check2-all me-1"></i>Completado</span>',
            'En progreso': '<span class="badge bg-info"><i class="bi bi-hourglass-split me-1"></i>En progreso</span>',
            'Cancelado': '<span class="badge bg-danger"><i class="bi bi-x-lg me-1"></i>Cancelado</span>'
        };
        return badges[status] || `<span class="badge bg-secondary">${status}</span>`;
    }
    
    function getTypeBadge(type) {
        const badges = {
            'preventive': '<span class="badge bg-success"><i class="bi bi-shield-check me-1"></i>Preventivo</span>',
            'corrective': '<span class="badge bg-warning text-dark"><i class="bi bi-wrench me-1"></i>Correctivo</span>',
            'inspection': '<span class="badge bg-info text-dark"><i class="bi bi-search me-1"></i>Inspección</span>',
            'emergency': '<span class="badge bg-danger"><i class="bi bi-exclamation-triangle me-1"></i>Emergencia</span>',
            'Preventivo': '<span class="badge bg-success"><i class="bi bi-shield-check me-1"></i>Preventivo</span>',
            'Correctivo': '<span class="badge bg-warning text-dark"><i class="bi bi-wrench me-1"></i>Correctivo</span>',
            'Inspección': '<span class="badge bg-info text-dark"><i class="bi bi-search me-1"></i>Inspección</span>',
            'Emergencia': '<span class="badge bg-danger"><i class="bi bi-exclamation-triangle me-1"></i>Emergencia</span>'
        };
        return badges[type] || `<span class="badge bg-secondary">${type}</span>`;
    }
    
    function formatCurrency(value) {
        return new Intl.NumberFormat('es-DO', {
            style: 'currency',
            currency: 'DOP',
            minimumFractionDigits: 0,
            maximumFractionDigits: 0
        }).format(value || 0);
    }
    
    function formatNumber(value) {
        return new Intl.NumberFormat('es-DO').format(value || 0);
    }

    function parseFlexibleDateToTimestamp(value) {
        if (value === null || value === undefined) {
            return 0;
        }

        const raw = String(value).trim();
        if (!raw) {
            return 0;
        }

        // Prioridad al formato dd/MM/yyyy con hora opcional
        const match = raw.match(/^(\d{2})\/(\d{2})\/(\d{4})(?:\s+(\d{2}):(\d{2})(?::(\d{2}))?)?$/);
        if (match) {
            const day = Number(match[1]);
            const month = Number(match[2]) - 1;
            const year = Number(match[3]);
            const hour = Number(match[4] || '0');
            const minute = Number(match[5] || '0');
            const second = Number(match[6] || '0');
            const parsed = new Date(year, month, day, hour, minute, second);
            return Number.isNaN(parsed.getTime()) ? 0 : parsed.getTime();
        }

        const fallback = new Date(raw);
        return Number.isNaN(fallback.getTime()) ? 0 : fallback.getTime();
    }
    
    // Exportar CSV
    btnExportCsv.addEventListener('click', async function() {
        if (!currentReport) return;
        
        this.disabled = true;
        const originalText = this.innerHTML;
        this.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
        
        try {
            const formData = new FormData(filtersForm);
            const areaValue = formData.get('area_ids[]');
            const vehicleValue = formData.get('vehicle_ids[]');
            
            const filters = {
                report_type: formData.get('report_type'),
                start_date: formData.get('start_date'),
                end_date: formData.get('end_date'),
                area_ids: areaValue ? [areaValue] : [],
                vehicle_ids: vehicleValue ? [vehicleValue] : []
            };
            
            const response = await fetch('<?= BASE_URL ?>/api/reports.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'export_csv', filters })
            });
            
            const result = await response.json();
            
            if (result.success) {
                // Descargar CSV
                const blob = new Blob([result.csv], { type: 'text/csv;charset=utf-8;' });
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = result.filename || 'reporte.csv';
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                URL.revokeObjectURL(url);
                
                showToast('CSV descargado exitosamente', 'success');
            } else {
                showToast(result.message || 'Error al exportar', 'error');
            }
        } catch (error) {
            console.error('Error:', error);
            showToast('Error de conexión', 'error');
        } finally {
            this.disabled = false;
            this.innerHTML = originalText;
        }
    });
    
    // Imprimir / PDF
    btnExportPdf.addEventListener('click', function() {
        if (!currentReport) return;
        
        const printContent = document.getElementById('printContent');
        
        let html = `
            <div class="p-4">
                <div class="text-center mb-4">
                    <h2>${currentReport.title}</h2>
                    <p class="text-muted">Período: ${currentReport.period} | Generado: ${currentReport.generated_at}</p>
                </div>
        `;
        
        // Agregar resumen
        if (summarySection.innerHTML && !summarySection.classList.contains('d-none')) {
            html += `<div class="row mb-4">${summarySection.innerHTML}</div>`;
        }
        
        // Agregar tabla
        if (currentReport.type !== 'summary' && currentReport.data?.length > 0) {
            html += `
                <table class="table table-bordered table-sm">
                    <thead class="table-dark">
                        <tr>${tableHead.innerHTML}</tr>
                    </thead>
                    <tbody>${tableBody.innerHTML}</tbody>
                </table>
            `;
        }
        
        html += '</div>';
        printContent.innerHTML = html;
        
        const printModal = new bootstrap.Modal(document.getElementById('printModal'));
        printModal.show();
    });
    
    // Filtrar vehículos por área
    document.getElementById('areaFilter').addEventListener('change', function() {
        const selectedArea = this.value;
        const vehicleSelect = document.getElementById('vehicleFilter');
        
        Array.from(vehicleSelect.options).forEach((opt, index) => {
            if (index === 0) return; // Skip "Todos"
            opt.style.display = (!selectedArea || opt.dataset.area === selectedArea) ? '' : 'none';
        });
        
        // Reset vehicle selection if hidden
        if (vehicleSelect.selectedOptions[0]?.style.display === 'none') {
            vehicleSelect.value = '';
        }
    });
});
</script>

<?php include ROOT_PATH . '/views/layout/footer.php'; ?>
