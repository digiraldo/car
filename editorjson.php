<?php
/**
 * editorjson.php - Editor gráfico de data/rentals.json (solo Owner)
 */

require_once __DIR__ . '/config.php';

Middleware::requireAuth();
Middleware::requireRole('owner');

$pageTitle = 'Editor JSON de Salidas';
include ROOT_PATH . '/views/layout/header.php';
?>

<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h1 class="h3 mb-0">
                <i class="bi bi-filetype-json me-2"></i>Editor JSON de Salidas
            </h1>
            <p class="text-muted mb-0">Edición total de <strong>data/rentals.json</strong> con trazabilidad y orden por fecha de salida.</p>
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-outline-secondary" onclick="loadRecords()">
                <i class="bi bi-arrow-clockwise me-1"></i>Recargar
            </button>
            <button class="btn btn-outline-primary" onclick="openBulkEditor()">
                <i class="bi bi-pencil-square me-1"></i>Editar Archivo Completo
            </button>
            <button class="btn btn-primary" onclick="openRecordEditor('create')">
                <i class="bi bi-plus-lg me-1"></i>Nuevo Registro
            </button>
        </div>
    </div>

    <div id="alertContainer"></div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body py-3 d-flex flex-wrap gap-3 align-items-center justify-content-between">
            <div>
                <span class="badge bg-primary" id="recordsCount">0 registros</span>
                <span class="badge bg-secondary" id="lastLoadTime">Sin cargar</span>
                <span class="badge bg-dark" id="orderIndicatorBadge">
                    <i class="bi bi-sort-down me-1"></i><span id="orderIndicatorText">Orden: Salida DESC</span>
                </span>
            </div>
            <small class="text-muted">Orden: fecha/hora de salida más reciente primero.</small>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label for="filterRecordId" class="form-label">Buscar por ID</label>
                    <input type="text" id="filterRecordId" class="form-control" placeholder="Ej: rental_mnt_...">
                </div>
                <div class="col-md-2">
                    <label for="filterTripType" class="form-label">Tipo</label>
                    <select id="filterTripType" class="form-select">
                        <option value="">Todos los tipos</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="filterAreaId" class="form-label">Buscar por área</label>
                    <input type="text" id="filterAreaId" class="form-control" placeholder="Ej: area_...">
                </div>
                <div class="col-md-4">
                    <label for="filterVehicle" class="form-label">Clasificar por vehículo</label>
                    <select id="filterVehicle" class="form-select">
                        <option value="">Todos los vehículos</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <button class="btn btn-outline-secondary" type="button" onclick="clearVehicleFilter()">
                        <i class="bi bi-x-circle me-1"></i>Limpiar filtro
                    </button>
                </div>
                <div class="col-md-5 text-md-end">
                    <small class="text-muted">Solo Owner puede acceder y editar este módulo.</small>
                </div>
            </div>
            <div class="mt-3 d-flex flex-wrap gap-2" id="vehicleSummary"></div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <div class="table-responsive">
                <table id="editorTable" class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Salida</th>
                            <th>Retorno</th>
                            <th>ID</th>
                            <th>Tipo</th>
                            <th>Vehículo</th>
                            <th>Área</th>
                            <th>Estado</th>
                            <th>Km</th>
                            <th class="text-end">Acciones</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<style>
.row-trip-rental {
    background-color: rgba(25, 135, 84, 0.08);
}

.row-trip-errand {
    background-color: rgba(13, 202, 240, 0.09);
}

.row-trip-maintenance {
    background-color: rgba(255, 193, 7, 0.12);
}
</style>

<div class="modal fade" id="recordEditorModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="recordEditorTitle">
                    <i class="bi bi-pencil-square me-2"></i>Editar Registro
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info small">
                    Puedes editar todos los parámetros del registro como JSON. Mantén una estructura válida.
                </div>
                <textarea id="recordJsonTextarea" class="form-control" rows="22" spellcheck="false"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="saveRecordBtn" onclick="saveRecordJson()">
                    <i class="bi bi-check-lg me-1"></i>Guardar Registro
                </button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="bulkEditorModal" tabindex="-1">
    <div class="modal-dialog modal-fullscreen">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-braces-asterisk me-2"></i>Edición Completa de rentals.json
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning small">
                    Modo avanzado: este editor reemplaza el contenido completo del archivo.
                </div>
                <textarea id="bulkJsonTextarea" class="form-control" rows="30" spellcheck="false"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" onclick="saveAllJson()">
                    <i class="bi bi-save me-1"></i>Guardar Archivo Completo
                </button>
            </div>
        </div>
    </div>
</div>

<script>
const baseUrl = '<?= BASE_URL ?>';
const csrfToken = '<?= generateCsrfToken() ?>';
let records = [];
let dataTable = null;
let currentMode = 'update';
let currentRecordId = null;
const FILTER_STORAGE_KEY = 'editorjson_filters_v1';
let recordEditorModal = null;
let bulkEditorModal = null;

document.addEventListener('DOMContentLoaded', initEditorJsonPage);

function initEditorJsonPage() {
    if (window.bootstrap && bootstrap.Modal) {
        recordEditorModal = new bootstrap.Modal(document.getElementById('recordEditorModal'));
        bulkEditorModal = new bootstrap.Modal(document.getElementById('bulkEditorModal'));
    } else {
        showAlert('Bootstrap no está disponible para abrir modales.', 'danger');
    }

    const filterVehicle = document.getElementById('filterVehicle');
    const filterTripType = document.getElementById('filterTripType');
    const filterRecordId = document.getElementById('filterRecordId');
    const filterAreaId = document.getElementById('filterAreaId');
    const vehicleSummary = document.getElementById('vehicleSummary');
    const editorTable = document.getElementById('editorTable');

    filterVehicle?.addEventListener('change', applyTableFilters);
    filterTripType?.addEventListener('change', applyTableFilters);
    filterRecordId?.addEventListener('input', applyTableFilters);
    filterAreaId?.addEventListener('input', applyTableFilters);

    vehicleSummary?.addEventListener('click', (event) => {
        const chip = event.target.closest('.btn-vehicle-chip');
        if (!chip) {
            return;
        }
        const vehicleId = chip.getAttribute('data-vehicle-id') || '';
        setVehicleFilter(vehicleId);
    });

    editorTable?.addEventListener('click', (event) => {
        const editBtn = event.target.closest('.btn-edit-record');
        if (editBtn) {
            const recordId = editBtn.getAttribute('data-record-id') || '';
            openRecordEditor('update', recordId);
            return;
        }

        const deleteBtn = event.target.closest('.btn-delete-record');
        if (deleteBtn) {
            const recordId = deleteBtn.getAttribute('data-record-id') || '';
            deleteRecord(recordId);
        }
    });

    loadRecords();
}

function showAlert(message, type = 'success') {
    const container = document.getElementById('alertContainer');
    container.innerHTML = `
        <div class="alert alert-${type} alert-dismissible fade show">
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    `;
}

function formatDateTime(value) {
    const date = parseFlexibleDate(value);
    if (!date) return value || '-';
    return date.toLocaleString('es-MX', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit'
    });
}

function parseFlexibleDate(value) {
    if (!value || typeof value !== 'string') {
        return null;
    }

    const normalized = value.trim();
    if (!normalized) {
        return null;
    }

    // Prioridad: dd/MM/yyyy [HH:mm[:ss]]
    const ddmmyyyy = normalized.match(/^(\d{2})\/(\d{2})\/(\d{4})(?:\s+(\d{2}):(\d{2})(?::(\d{2}))?)?$/);
    if (ddmmyyyy) {
        const day = Number(ddmmyyyy[1]);
        const month = Number(ddmmyyyy[2]) - 1;
        const year = Number(ddmmyyyy[3]);
        const hour = Number(ddmmyyyy[4] || '0');
        const minute = Number(ddmmyyyy[5] || '0');
        const second = Number(ddmmyyyy[6] || '0');
        const date = new Date(year, month, day, hour, minute, second);
        return Number.isNaN(date.getTime()) ? null : date;
    }

    // Fallback ISO u otros formatos compatibles
    const parsed = new Date(normalized);
    return Number.isNaN(parsed.getTime()) ? null : parsed;
}

function dateToOrderValue(value) {
    const date = parseFlexibleDate(value);
    return date ? date.getTime() : 0;
}

function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function getDistance(record) {
    const start = Number(record?.departure_odometer ?? record?.departure?.odometer ?? 0);
    const end = Number(record?.return_odometer ?? record?.return?.odometer ?? 0);
    if (!Number.isFinite(start) || !Number.isFinite(end)) return '-';
    return `${end - start} km`;
}

function updateOrderIndicator() {
    const indicator = document.getElementById('orderIndicatorText');
    if (!indicator || !dataTable || typeof dataTable.order !== 'function') {
        return;
    }

    const currentOrder = dataTable.order();
    const firstOrder = Array.isArray(currentOrder) && currentOrder.length ? currentOrder[0] : [0, 'desc'];
    const columnIndex = firstOrder[0] ?? 0;
    const direction = String(firstOrder[1] ?? 'desc').toUpperCase();

    const labels = {
        0: 'Salida',
        1: 'Retorno',
        2: 'ID',
        3: 'Tipo',
        4: 'Vehículo',
        5: 'Área',
        6: 'Estado',
        7: 'Km'
    };

    const columnLabel = labels[columnIndex] || `Columna ${columnIndex}`;
    indicator.textContent = `Orden: ${columnLabel} ${direction}`;
}

function renderTable() {
    const tbody = document.querySelector('#editorTable tbody');
    tbody.innerHTML = records.map(record => {
        const dep = record?.departure?.datetime || record.departure_datetime || '';
        const ret = record.return_datetime || record?.return?.datetime || '';
        const depOrder = dateToOrderValue(dep);
        const retOrder = dateToOrderValue(ret);
        const recordId = String(record.id || '');
        const tripType = String(record.trip_type || '').toLowerCase();
        const typeClassMap = {
            rental: 'row-trip-rental',
            errand: 'row-trip-errand',
            maintenance: 'row-trip-maintenance'
        };
        const typeBadgeMap = {
            rental: 'bg-success',
            errand: 'bg-info',
            maintenance: 'bg-warning text-dark'
        };
        const rowClass = typeClassMap[tripType] || '';
        const badgeClass = typeBadgeMap[tripType] || 'bg-secondary';
        return `
            <tr class="${rowClass}">
                <td data-order="${depOrder}">${formatDateTime(dep)}</td>
                <td data-order="${retOrder}">${formatDateTime(ret)}</td>
                <td><code>${escapeHtml(record.id || '-')}</code></td>
                <td><span class="badge ${badgeClass}">${escapeHtml(record.trip_type || '-')}</span></td>
                <td>${escapeHtml(record.vehicle_id || '-')}</td>
                <td>${escapeHtml(record.area_id || '-')}</td>
                <td><span class="badge bg-secondary">${escapeHtml(record.status || '-')}</span></td>
                <td>${getDistance(record)}</td>
                <td class="text-end">
                    <div class="btn-group btn-group-sm">
                        <button class="btn btn-outline-primary btn-edit-record" data-record-id="${escapeHtml(recordId)}" title="Editar registro">
                            <i class="bi bi-pencil"></i>
                        </button>
                        <button class="btn btn-outline-danger btn-delete-record" data-record-id="${escapeHtml(recordId)}" title="Eliminar registro">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                </td>
            </tr>
        `;
    }).join('');

    if (dataTable) {
        dataTable.destroy();
    }

    dataTable = new DataTable('#editorTable', {
        language: {
            url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json'
        },
        order: [[0, 'desc']],
        pageLength: 25,
        responsive: true,
        columnDefs: [
            { orderable: false, targets: -1 }
        ]
    });

    if (typeof dataTable.on === 'function') {
        dataTable.on('order', updateOrderIndicator);
    }

    updateOrderIndicator();

    applyTableFilters();
}

function buildVehicleFilter() {
    const select = document.getElementById('filterVehicle');
    const selected = select.value;
    const vehicles = [...new Set(records.map(r => (r.vehicle_id || '').trim()).filter(Boolean))].sort((a, b) => a.localeCompare(b));

    select.innerHTML = '<option value="">Todos los vehículos</option>';
    vehicles.forEach(vehicle => {
        const option = document.createElement('option');
        option.value = vehicle;
        option.textContent = vehicle;
        select.appendChild(option);
    });

    if (selected && vehicles.includes(selected)) {
        select.value = selected;
    }
}

function buildTripTypeFilter() {
    const select = document.getElementById('filterTripType');
    const selected = select.value;
    const types = [...new Set(records.map(r => (r.trip_type || '').trim()).filter(Boolean))].sort((a, b) => a.localeCompare(b));

    select.innerHTML = '<option value="">Todos los tipos</option>';
    types.forEach(type => {
        const option = document.createElement('option');
        option.value = type;
        option.textContent = type;
        select.appendChild(option);
    });

    if (selected && types.includes(selected)) {
        select.value = selected;
    }
}

function getCurrentFilters() {
    return {
        id: document.getElementById('filterRecordId').value.trim(),
        tripType: document.getElementById('filterTripType').value.trim(),
        area: document.getElementById('filterAreaId').value.trim(),
        vehicle: document.getElementById('filterVehicle').value.trim()
    };
}

function saveFiltersToStorage() {
    try {
        localStorage.setItem(FILTER_STORAGE_KEY, JSON.stringify(getCurrentFilters()));
    } catch (error) {
        console.warn('No se pudo guardar filtros en localStorage:', error);
    }
}

function restoreFiltersFromStorage() {
    try {
        const raw = localStorage.getItem(FILTER_STORAGE_KEY);
        if (!raw) {
            return;
        }

        const saved = JSON.parse(raw);
        document.getElementById('filterRecordId').value = saved.id || '';
        document.getElementById('filterAreaId').value = saved.area || '';

        // Estos select se repueblan dinámicamente; solo asignamos valor si existe en opciones.
        if (saved.tripType) {
            document.getElementById('filterTripType').value = saved.tripType;
        }
        if (saved.vehicle) {
            document.getElementById('filterVehicle').value = saved.vehicle;
        }
    } catch (error) {
        console.warn('No se pudo restaurar filtros de localStorage:', error);
    }
}

function buildVehicleSummary() {
    const container = document.getElementById('vehicleSummary');
    const counts = records.reduce((acc, record) => {
        const key = (record.vehicle_id || 'Sin vehículo').trim() || 'Sin vehículo';
        acc[key] = (acc[key] || 0) + 1;
        return acc;
    }, {});

    const entries = Object.entries(counts).sort((a, b) => a[0].localeCompare(b[0]));
    container.innerHTML = entries.map(([vehicle, count]) =>
        `<button type="button" class="btn btn-sm btn-outline-primary btn-vehicle-chip" data-vehicle-id="${escapeHtml(vehicle)}">${escapeHtml(vehicle)}: ${count}</button>`
    ).join('');
}

function setVehicleFilter(vehicleId) {
    const select = document.getElementById('filterVehicle');
    select.value = vehicleId;
    applyTableFilters();
}

function clearVehicleFilter() {
    document.getElementById('filterRecordId').value = '';
    document.getElementById('filterAreaId').value = '';
    document.getElementById('filterTripType').value = '';
    document.getElementById('filterVehicle').value = '';
    saveFiltersToStorage();
    applyTableFilters();
}

function applyTableFilters() {
    if (!dataTable) {
        return;
    }

    const idFilter = document.getElementById('filterRecordId').value.trim();
    const typeFilter = document.getElementById('filterTripType').value.trim();
    const vehicleId = document.getElementById('filterVehicle').value.trim();
    const areaFilter = document.getElementById('filterAreaId').value.trim();

    dataTable.column(2).search(idFilter || '', false, true);
    dataTable.column(3).search(typeFilter || '', false, true);
    dataTable.column(4).search(vehicleId || '', false, true);
    dataTable.column(5).search(areaFilter || '', false, true);

    dataTable.draw();
    saveFiltersToStorage();
}

async function loadRecords() {
    try {
        const response = await fetch(`${baseUrl}/api/editorjson.php?action=list`);
        const data = await response.json();

        if (!data.success) {
            showAlert(data.message || 'No se pudo cargar rentals.json', 'danger');
            return;
        }

        records = data.records || [];
    buildVehicleFilter();
        buildTripTypeFilter();
        restoreFiltersFromStorage();
    buildVehicleSummary();
        renderTable();

        document.getElementById('recordsCount').textContent = `${records.length} registros`;
        document.getElementById('lastLoadTime').textContent = `Cargado: ${new Date().toLocaleTimeString('es-MX')}`;
    } catch (error) {
        console.error(error);
        showAlert('Error de conexión al cargar registros', 'danger');
    }
}

function openRecordEditor(mode, recordId = null) {
    if (!recordEditorModal) {
        showAlert('Modal de edición no inicializado.', 'danger');
        return;
    }

    currentMode = mode;
    currentRecordId = recordId;

    const title = document.getElementById('recordEditorTitle');
    const textarea = document.getElementById('recordJsonTextarea');

    if (mode === 'create') {
        title.innerHTML = '<i class="bi bi-plus-lg me-2"></i>Nuevo Registro';
        const template = {
            id: 'rental_' + Math.random().toString(16).slice(2, 10),
            trip_type: 'rental',
            vehicle_id: '',
            area_id: '',
            created_by: '<?= htmlspecialchars($_SESSION['user_id'] ?? '') ?>',
            assigned_to: '',
            departure: {
                datetime: new Date().toISOString(),
                odometer: 0,
                fuel_level: null,
                vehicle_condition: 'good',
                notes: ''
            },
            return: {
                datetime: new Date().toISOString(),
                odometer: 0,
                fuel_level: null,
                vehicle_condition: 'good',
                notes: ''
            },
            status: 'returned',
            created_at: new Date().toISOString(),
            updated_at: new Date().toISOString()
        };
        textarea.value = JSON.stringify(template, null, 2);
    } else {
        title.innerHTML = '<i class="bi bi-pencil-square me-2"></i>Editar Registro';
        const record = records.find(item => String(item.id || '') === String(recordId || ''));
        if (!record) {
            showAlert('Registro no encontrado', 'danger');
            return;
        }
        textarea.value = JSON.stringify(record, null, 2);
    }

    recordEditorModal.show();
}

async function saveRecordJson() {
    const button = document.getElementById('saveRecordBtn');
    const original = button.innerHTML;
    button.disabled = true;
    button.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Guardando...';

    try {
        let parsed;
        try {
            parsed = JSON.parse(document.getElementById('recordJsonTextarea').value);
        } catch {
            showAlert('JSON inválido en el editor de registro', 'danger');
            return;
        }

        const action = currentMode === 'create' ? 'create_record' : 'update_record';
        const payload = {
            action,
            csrf_token: csrfToken,
            record: parsed
        };

        if (currentMode !== 'create') {
            payload.id = currentRecordId;
        }

        const response = await fetch(`${baseUrl}/api/editorjson.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify(payload)
        });

        const data = await response.json();
        if (!data.success) {
            showAlert(data.message || 'No se pudo guardar el registro', 'danger');
            return;
        }

        showAlert(data.message || 'Registro guardado correctamente');
        recordEditorModal.hide();
        await loadRecords();
    } catch (error) {
        console.error(error);
        showAlert('Error de conexión al guardar registro', 'danger');
    } finally {
        button.disabled = false;
        button.innerHTML = original;
    }
}

async function deleteRecord(id) {
    if (!id) {
        showAlert('ID inválido', 'danger');
        return;
    }

    if (!confirm(`¿Eliminar el registro ${id}? Esta acción no se puede deshacer.`)) {
        return;
    }

    try {
        const response = await fetch(`${baseUrl}/api/editorjson.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify({
                action: 'delete_record',
                csrf_token: csrfToken,
                id
            })
        });

        const data = await response.json();
        if (!data.success) {
            showAlert(data.message || 'No se pudo eliminar el registro', 'danger');
            return;
        }

        showAlert('Registro eliminado correctamente');
        await loadRecords();
    } catch (error) {
        console.error(error);
        showAlert('Error de conexión al eliminar registro', 'danger');
    }
}

function openBulkEditor() {
    if (!bulkEditorModal) {
        showAlert('Modal de edición completa no inicializado.', 'danger');
        return;
    }

    document.getElementById('bulkJsonTextarea').value = JSON.stringify(records, null, 2);
    bulkEditorModal.show();
}

async function saveAllJson() {
    let parsed;
    try {
        parsed = JSON.parse(document.getElementById('bulkJsonTextarea').value);
    } catch {
        showAlert('JSON inválido en el editor completo', 'danger');
        return;
    }

    if (!Array.isArray(parsed)) {
        showAlert('El editor completo debe contener un arreglo JSON de registros', 'danger');
        return;
    }

    try {
        const response = await fetch(`${baseUrl}/api/editorjson.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify({
                action: 'save_all',
                csrf_token: csrfToken,
                records: parsed
            })
        });

        const data = await response.json();
        if (!data.success) {
            showAlert(data.message || 'No se pudo guardar el archivo completo', 'danger');
            return;
        }

        showAlert('Archivo completo guardado correctamente');
        bulkEditorModal.hide();
        await loadRecords();
    } catch (error) {
        console.error(error);
        showAlert('Error de conexión al guardar archivo completo', 'danger');
    }
}

</script>

<?php include ROOT_PATH . '/views/layout/footer.php'; ?>
