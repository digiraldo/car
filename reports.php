<?php
/**
 * CarTracker - Reportes y Estadísticas
 * 
 * @package CarTracker
 * @version 1.0.0
 */

require_once __DIR__ . '/config.php';

// Verificar autenticación
Middleware::requireAuth();

if (!hasPermission('reports')) {
    setFlashMessage('error', 'No tienes permisos para acceder a esta sección.');
    header('Location: ' . BASE_URL . '/dashboard.php');
    exit;
}

$pageTitle = 'Reportes';

// Cargar datos para estadísticas iniciales
$jsonHandler = new JsonHandler();
$vehicles = $jsonHandler->read('vehicles');
$rentals = $jsonHandler->read('rentals');
$maintenances = $jsonHandler->read('maintenances');

// Calcular estadísticas básicas para la carga inicial
$totalVehicles = count($vehicles);
$availableVehicles = count(array_filter($vehicles, fn($v) => ($v['status'] ?? '') === 'available'));
$rentedVehicles = count(array_filter($vehicles, fn($v) => ($v['status'] ?? '') === 'rented'));
$maintenanceVehicles = count(array_filter($vehicles, fn($v) => ($v['status'] ?? '') === 'maintenance'));
$unavailableVehicles = $totalVehicles - $availableVehicles - $rentedVehicles - $maintenanceVehicles;

// Rentas
$completedRentals = count(array_filter($rentals, fn($r) => ($r['status'] ?? '') === 'completed'));
$activeRentals = count(array_filter($rentals, fn($r) => ($r['status'] ?? '') === 'active'));
$pendingRentals = count(array_filter($rentals, fn($r) => ($r['status'] ?? '') === 'pending'));

// Ingresos y gastos
$totalIncome = 0;
$totalKmRented = 0;
foreach ($rentals as $r) {
    if (($r['status'] ?? '') === 'completed') {
        $totalIncome += floatval($r['total_amount'] ?? 0);
        $totalKmRented += intval($r['km_traveled'] ?? 0);
    }
}

$totalExpenses = 0;
foreach ($maintenances as $m) {
    if (($m['status'] ?? 'completed') === 'completed') {
        $totalExpenses += floatval($m['total_cost'] ?? $m['cost'] ?? 0);
    }
}

$balance = $totalIncome - $totalExpenses;

include __DIR__ . '/views/layout/header.php';
?>

<!-- Page Header -->
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
    <div>
        <h1 class="page-title">
            <i class="bi bi-graph-up me-2 text-primary"></i>
            Reportes y Estadísticas
        </h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item active">Reportes</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2">
        <div class="dropdown">
            <button class="btn btn-outline-success dropdown-toggle" type="button" data-bs-toggle="dropdown">
                <i class="bi bi-download me-1"></i>Exportar
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item" href="<?= BASE_URL ?>/api/stats.php?action=export&type=vehicles"><i class="bi bi-truck me-2"></i>Vehículos (CSV)</a></li>
                <li><a class="dropdown-item" href="<?= BASE_URL ?>/api/stats.php?action=export&type=rentals"><i class="bi bi-key me-2"></i>Rentas (CSV)</a></li>
                <li><a class="dropdown-item" href="<?= BASE_URL ?>/api/stats.php?action=export&type=maintenances"><i class="bi bi-tools me-2"></i>Mantenimientos (CSV)</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item" href="<?= BASE_URL ?>/api/stats.php?action=export&type=financial"><i class="bi bi-cash-stack me-2"></i>Reporte Financiero (CSV)</a></li>
            </ul>
        </div>
        <button type="button" class="btn btn-outline-secondary" onclick="window.print()">
            <i class="bi bi-printer me-1"></i>Imprimir
        </button>
    </div>
</div>

<!-- KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="card stat-card primary h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="text-muted mb-1 small">Total Vehículos</p>
                        <h3 class="mb-0 fw-bold"><?= $totalVehicles ?></h3>
                    </div>
                    <div class="stat-icon primary">
                        <i class="bi bi-truck"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card stat-card success h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="text-muted mb-1 small">Ingresos Totales</p>
                        <h3 class="mb-0 fw-bold text-success"><?= formatMoney($totalIncome) ?></h3>
                    </div>
                    <div class="stat-icon success">
                        <i class="bi bi-arrow-up-circle"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card stat-card danger h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="text-muted mb-1 small">Gastos Totales</p>
                        <h3 class="mb-0 fw-bold text-danger"><?= formatMoney($totalExpenses) ?></h3>
                    </div>
                    <div class="stat-icon danger">
                        <i class="bi bi-arrow-down-circle"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card stat-card <?= $balance >= 0 ? 'info' : 'warning' ?> h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="text-muted mb-1 small">Balance</p>
                        <h3 class="mb-0 fw-bold <?= $balance >= 0 ? 'text-info' : 'text-warning' ?>"><?= formatMoney($balance) ?></h3>
                    </div>
                    <div class="stat-icon <?= $balance >= 0 ? 'info' : 'warning' ?>">
                        <i class="bi bi-<?= $balance >= 0 ? 'graph-up-arrow' : 'graph-down-arrow' ?>"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Charts Row 1 -->
<div class="row g-4 mb-4">
    <!-- Income vs Expenses (Line Chart) -->
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-header bg-transparent border-0 d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0">
                    <i class="bi bi-graph-up me-2 text-primary"></i>
                    Ingresos vs Gastos (Últimos 12 meses)
                </h5>
                <div class="btn-group btn-group-sm" role="group">
                    <input type="radio" class="btn-check" name="chartType" id="chartLine" checked>
                    <label class="btn btn-outline-secondary" for="chartLine"><i class="bi bi-graph-up"></i></label>
                    <input type="radio" class="btn-check" name="chartType" id="chartBar">
                    <label class="btn btn-outline-secondary" for="chartBar"><i class="bi bi-bar-chart"></i></label>
                </div>
            </div>
            <div class="card-body">
                <div style="height: 300px; position: relative;">
                    <canvas id="incomeExpenseChart"></canvas>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Vehicle Status (Doughnut) -->
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header bg-transparent border-0">
                <h5 class="card-title mb-0">
                    <i class="bi bi-pie-chart me-2 text-success"></i>
                    Estado de Vehículos
                </h5>
            </div>
            <div class="card-body d-flex flex-column">
                <?php if ($totalVehicles > 0): ?>
                    <div style="height: 200px; position: relative;">
                        <canvas id="vehicleStatusChart"></canvas>
                    </div>
                    <div class="mt-3">
                        <div class="row text-center small">
                            <div class="col-6 mb-2">
                                <span class="badge bg-success"><?= $availableVehicles ?></span> Disponibles
                            </div>
                            <div class="col-6 mb-2">
                                <span class="badge bg-primary"><?= $rentedVehicles ?></span> En Renta
                            </div>
                            <div class="col-6">
                                <span class="badge bg-warning"><?= $maintenanceVehicles ?></span> En Taller
                            </div>
                            <div class="col-6">
                                <span class="badge bg-secondary"><?= $unavailableVehicles ?></span> No Disponibles
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="text-center py-5 text-muted flex-grow-1 d-flex flex-column justify-content-center">
                        <i class="bi bi-truck display-4"></i>
                        <p class="mt-3 mb-0">No hay vehículos registrados</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Charts Row 2 -->
<div class="row g-4 mb-4">
    <!-- Rentals by Status -->
    <div class="col-md-6 col-lg-4">
        <div class="card h-100">
            <div class="card-header bg-transparent border-0">
                <h5 class="card-title mb-0">
                    <i class="bi bi-key me-2 text-info"></i>
                    Rentas por Estado
                </h5>
            </div>
            <div class="card-body">
                <div style="height: 200px; position: relative;">
                    <canvas id="rentalsStatusChart"></canvas>
                </div>
                <div class="mt-3">
                    <table class="table table-sm mb-0">
                        <tr><td><span class="badge bg-warning">Pendientes</span></td><td class="text-end fw-bold"><?= $pendingRentals ?></td></tr>
                        <tr><td><span class="badge bg-primary">Activas</span></td><td class="text-end fw-bold"><?= $activeRentals ?></td></tr>
                        <tr><td><span class="badge bg-success">Completadas</span></td><td class="text-end fw-bold"><?= $completedRentals ?></td></tr>
                    </table>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Maintenance by Type -->
    <div class="col-md-6 col-lg-4">
        <div class="card h-100">
            <div class="card-header bg-transparent border-0">
                <h5 class="card-title mb-0">
                    <i class="bi bi-tools me-2 text-warning"></i>
                    Mantenimientos por Tipo
                </h5>
            </div>
            <div class="card-body">
                <div style="height: 250px; position: relative;">
                    <canvas id="maintenanceTypeChart"></canvas>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Monthly Rentals Count -->
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header bg-transparent border-0">
                <h5 class="card-title mb-0">
                    <i class="bi bi-calendar3 me-2 text-purple"></i>
                    Rentas Mensuales
                </h5>
            </div>
            <div class="card-body">
                <div style="height: 250px; position: relative;">
                    <canvas id="monthlyRentalsChart"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Charts Row 3 -->
<div class="row g-4 mb-4">
    <!-- Top Vehicles -->
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header bg-transparent border-0">
                <h5 class="card-title mb-0">
                    <i class="bi bi-trophy me-2 text-warning"></i>
                    Top 5 Vehículos Más Rentables
                </h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0" id="topVehiclesTable">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Vehículo</th>
                                <th class="text-end">Ingresos</th>
                                <th class="text-end">Gastos</th>
                                <th class="text-end">Ganancia</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr><td colspan="5" class="text-center py-4 text-muted">Cargando...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Rentals by Day of Week -->
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header bg-transparent border-0">
                <h5 class="card-title mb-0">
                    <i class="bi bi-calendar-week me-2 text-info"></i>
                    Rentas por Día de la Semana
                </h5>
            </div>
            <div class="card-body">
                <div style="height: 250px; position: relative;">
                    <canvas id="dayOfWeekChart"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Financial Summary -->
<div class="row g-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header bg-transparent border-0">
                <h5 class="card-title mb-0">
                    <i class="bi bi-cash-stack me-2 text-success"></i>
                    Resumen Financiero Mensual
                </h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0" id="financialTable">
                        <thead class="table-light">
                            <tr>
                                <th>Mes</th>
                                <th class="text-end">Ingresos</th>
                                <th class="text-end">Gastos</th>
                                <th class="text-end">Balance</th>
                                <th class="text-end">Rentas</th>
                                <th class="text-end">Km Recorridos</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr><td colspan="6" class="text-center py-4 text-muted">Cargando...</td></tr>
                        </tbody>
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <th>TOTAL</th>
                                <th class="text-end text-success" id="totalIncomeFooter">-</th>
                                <th class="text-end text-danger" id="totalExpensesFooter">-</th>
                                <th class="text-end" id="totalBalanceFooter">-</th>
                                <th class="text-end" id="totalRentalsFooter">-</th>
                                <th class="text-end" id="totalKmFooter">-</th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Print Styles -->
<style>
@media print {
    .sidebar, .top-header, .page-header .btn, .dropdown { display: none !important; }
    .main-content { margin-left: 0 !important; }
    .card { break-inside: avoid; box-shadow: none !important; border: 1px solid #ddd !important; }
    .page-content { padding: 0 !important; }
}
</style>

<?php
$baseUrl = BASE_URL;

// Datos iniciales para las gráficas
$vehicleStatusData = json_encode([
    'available' => $availableVehicles,
    'rented' => $rentedVehicles,
    'maintenance' => $maintenanceVehicles,
    'unavailable' => $unavailableVehicles
]);

$extraScripts = <<<HTML
<script>
    const baseUrl = '{$baseUrl}';
    const vehicleStatusData = {$vehicleStatusData};
    
    // Chart instances
    let incomeExpenseChart, vehicleStatusChart, rentalsStatusChart;
    let maintenanceTypeChart, monthlyRentalsChart, dayOfWeekChart;
    
    // Chart.js default options
    Chart.defaults.font.family = "'Segoe UI', system-ui, -apple-system, sans-serif";
    Chart.defaults.plugins.legend.labels.usePointStyle = true;
    
    // Color palette
    const colors = {
        primary: 'rgba(102, 126, 234, 0.8)',
        success: 'rgba(40, 167, 69, 0.8)',
        danger: 'rgba(220, 53, 69, 0.8)',
        warning: 'rgba(255, 193, 7, 0.8)',
        info: 'rgba(23, 162, 184, 0.8)',
        secondary: 'rgba(108, 117, 125, 0.8)',
        purple: 'rgba(111, 66, 193, 0.8)'
    };
    
    document.addEventListener('DOMContentLoaded', function() {
        initVehicleStatusChart();
        loadMonthlyData();
        loadMaintenanceStats();
        loadRentalStats();
        loadVehicleStats();
    });
    
    // Vehicle Status Doughnut Chart
    function initVehicleStatusChart() {
        const ctx = document.getElementById('vehicleStatusChart');
        if (!ctx) return;
        
        vehicleStatusChart = new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: ['Disponibles', 'En Renta', 'En Taller', 'No Disponibles'],
                datasets: [{
                    data: [
                        vehicleStatusData.available,
                        vehicleStatusData.rented,
                        vehicleStatusData.maintenance,
                        vehicleStatusData.unavailable
                    ],
                    backgroundColor: [colors.success, colors.primary, colors.warning, colors.secondary],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '65%',
                plugins: {
                    legend: { position: 'bottom', labels: { padding: 15 } }
                }
            }
        });
    }
    
    // Load Monthly Data
    async function loadMonthlyData() {
        try {
            const response = await fetch(baseUrl + '/api/stats.php?action=monthly');
            const data = await response.json();
            
            if (data.success) {
                initIncomeExpenseChart(data.data.chart);
                initMonthlyRentalsChart(data.data.chart);
                updateFinancialTable(data.data.months);
            }
        } catch (error) {
            console.error('Error loading monthly data:', error);
        }
    }
    
    // Income vs Expenses Chart
    function initIncomeExpenseChart(chartData) {
        const ctx = document.getElementById('incomeExpenseChart');
        if (!ctx) return;
        
        incomeExpenseChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: chartData.labels,
                datasets: [
                    {
                        label: 'Ingresos',
                        data: chartData.income,
                        borderColor: colors.success,
                        backgroundColor: 'rgba(40, 167, 69, 0.1)',
                        fill: true,
                        tension: 0.4
                    },
                    {
                        label: 'Gastos',
                        data: chartData.expenses,
                        borderColor: colors.danger,
                        backgroundColor: 'rgba(220, 53, 69, 0.1)',
                        fill: true,
                        tension: 0.4
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { intersect: false, mode: 'index' },
                plugins: {
                    legend: { position: 'top' },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return context.dataset.label + ': ' + formatMoney(context.raw);
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return '\$' + value.toLocaleString();
                            }
                        }
                    }
                }
            }
        });
        
        // Toggle chart type
        document.getElementById('chartLine').addEventListener('change', function() {
            if (this.checked) incomeExpenseChart.config.type = 'line';
            incomeExpenseChart.update();
        });
        document.getElementById('chartBar').addEventListener('change', function() {
            if (this.checked) incomeExpenseChart.config.type = 'bar';
            incomeExpenseChart.update();
        });
    }
    
    // Monthly Rentals Chart
    function initMonthlyRentalsChart(chartData) {
        const ctx = document.getElementById('monthlyRentalsChart');
        if (!ctx) return;
        
        monthlyRentalsChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: chartData.labels,
                datasets: [{
                    label: 'Rentas',
                    data: chartData.rentals_count,
                    backgroundColor: colors.info,
                    borderRadius: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
            }
        });
    }
    
    // Update Financial Table
    function updateFinancialTable(months) {
        const tbody = document.querySelector('#financialTable tbody');
        let html = '';
        let totalIncome = 0, totalExpenses = 0, totalRentals = 0, totalKm = 0;
        
        months.reverse().forEach(m => {
            const balance = m.income - m.expenses;
            totalIncome += m.income;
            totalExpenses += m.expenses;
            totalRentals += m.rentals_count;
            totalKm += m.km_traveled;
            
            html += '<tr>' +
                '<td>' + m.month + '</td>' +
                '<td class="text-end text-success">' + formatMoney(m.income) + '</td>' +
                '<td class="text-end text-danger">' + formatMoney(m.expenses) + '</td>' +
                '<td class="text-end ' + (balance >= 0 ? 'text-success' : 'text-danger') + '">' + formatMoney(balance) + '</td>' +
                '<td class="text-end">' + m.rentals_count + '</td>' +
                '<td class="text-end">' + m.km_traveled.toLocaleString() + ' km</td>' +
                '</tr>';
        });
        
        tbody.innerHTML = html || '<tr><td colspan="6" class="text-center py-4 text-muted">Sin datos</td></tr>';
        
        // Update footer
        document.getElementById('totalIncomeFooter').textContent = formatMoney(totalIncome);
        document.getElementById('totalExpensesFooter').textContent = formatMoney(totalExpenses);
        document.getElementById('totalBalanceFooter').textContent = formatMoney(totalIncome - totalExpenses);
        document.getElementById('totalBalanceFooter').className = 'text-end ' + ((totalIncome - totalExpenses) >= 0 ? 'text-success' : 'text-danger');
        document.getElementById('totalRentalsFooter').textContent = totalRentals;
        document.getElementById('totalKmFooter').textContent = totalKm.toLocaleString() + ' km';
    }
    
    // Load Maintenance Stats
    async function loadMaintenanceStats() {
        try {
            const response = await fetch(baseUrl + '/api/stats.php?action=maintenances');
            const data = await response.json();
            
            if (data.success) {
                initMaintenanceTypeChart(data.data);
            }
        } catch (error) {
            console.error('Error loading maintenance stats:', error);
        }
    }
    
    // Maintenance Type Chart
    function initMaintenanceTypeChart(data) {
        const ctx = document.getElementById('maintenanceTypeChart');
        if (!ctx) return;
        
        const typeColors = [colors.info, colors.warning, colors.danger, colors.success, colors.purple];
        
        maintenanceTypeChart = new Chart(ctx, {
            type: 'polarArea',
            data: {
                labels: data.type_labels,
                datasets: [{
                    data: Object.values(data.by_type),
                    backgroundColor: typeColors.map(c => c.replace('0.8', '0.6')),
                    borderColor: typeColors,
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom', labels: { padding: 10 } }
                }
            }
        });
    }
    
    // Load Rental Stats
    async function loadRentalStats() {
        try {
            const response = await fetch(baseUrl + '/api/stats.php?action=rentals');
            const data = await response.json();
            
            if (data.success) {
                initRentalsStatusChart(data.data);
                initDayOfWeekChart(data.data.by_day_of_week);
            }
        } catch (error) {
            console.error('Error loading rental stats:', error);
        }
    }
    
    // Rentals Status Chart
    function initRentalsStatusChart(data) {
        const ctx = document.getElementById('rentalsStatusChart');
        if (!ctx) return;
        
        rentalsStatusChart = new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: ['Pendientes', 'Activas', 'Completadas', 'Canceladas'],
                datasets: [{
                    data: [
                        data.by_status.pending,
                        data.by_status.active,
                        data.by_status.completed,
                        data.by_status.cancelled
                    ],
                    backgroundColor: [colors.warning, colors.primary, colors.success, colors.secondary],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '60%',
                plugins: { legend: { display: false } }
            }
        });
    }
    
    // Day of Week Chart
    function initDayOfWeekChart(data) {
        const ctx = document.getElementById('dayOfWeekChart');
        if (!ctx) return;
        
        dayOfWeekChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: data.labels,
                datasets: [{
                    label: 'Rentas',
                    data: data.data,
                    backgroundColor: [
                        colors.danger, colors.primary, colors.info, 
                        colors.success, colors.warning, colors.purple, colors.secondary
                    ],
                    borderRadius: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
            }
        });
    }
    
    // Load Vehicle Stats
    async function loadVehicleStats() {
        try {
            const response = await fetch(baseUrl + '/api/stats.php?action=vehicles');
            const data = await response.json();
            
            if (data.success) {
                updateTopVehiclesTable(data.data.top_profitable);
            }
        } catch (error) {
            console.error('Error loading vehicle stats:', error);
        }
    }
    
    // Update Top Vehicles Table
    function updateTopVehiclesTable(vehicles) {
        const tbody = document.querySelector('#topVehiclesTable tbody');
        let html = '';
        
        if (vehicles.length === 0) {
            html = '<tr><td colspan="5" class="text-center py-4 text-muted">Sin datos suficientes</td></tr>';
        } else {
            vehicles.forEach((v, i) => {
                const profitClass = v.profit >= 0 ? 'text-success' : 'text-danger';
                html += '<tr>' +
                    '<td><span class="badge bg-' + (i < 3 ? 'warning' : 'secondary') + '">' + (i + 1) + '</span></td>' +
                    '<td><strong>' + v.plate + '</strong><br><small class="text-muted">' + v.name + '</small></td>' +
                    '<td class="text-end text-success">' + formatMoney(v.total_income) + '</td>' +
                    '<td class="text-end text-danger">' + formatMoney(v.total_maintenance_cost) + '</td>' +
                    '<td class="text-end ' + profitClass + '"><strong>' + formatMoney(v.profit) + '</strong></td>' +
                    '</tr>';
            });
        }
        
        tbody.innerHTML = html;
    }
    
    // Format money helper
    function formatMoney(amount) {
        return '\$' + parseFloat(amount || 0).toLocaleString('es-MX', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }
</script>
HTML;

include __DIR__ . '/views/layout/footer.php';
?>
