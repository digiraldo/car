<?php
/**
 * notifications.php - Centro de Notificaciones
 *
 * Fase 2: vista completa con filtros, paginación y acciones masivas.
 */
require_once __DIR__ . '/config.php';

Middleware::requireAuth();

$pageTitle = 'Notificaciones';
include ROOT_PATH . '/views/layout/header.php';
?>

<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h1 class="h3 mb-0"><i class="bi bi-bell me-2 text-warning"></i>Centro de Notificaciones</h1>
            <small class="text-muted">Consulta, filtra y limpia notificaciones para evitar acumulación.</small>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-outline-primary" id="btnMarkAllRead">
                <i class="bi bi-check2-all me-1"></i>Marcar todas leídas
            </button>
            <button type="button" class="btn btn-outline-secondary" id="btnDeleteRead">
                <i class="bi bi-trash3 me-1"></i>Eliminar leídas
            </button>
            <?php if (Middleware::isOwner()): ?>
            <button type="button" class="btn btn-outline-danger" id="btnCleanupGlobal">
                <i class="bi bi-recycle me-1"></i>Limpieza global
            </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <div class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label" for="filterReadStatus">Estado</label>
                    <select id="filterReadStatus" class="form-select">
                        <option value="all">Todas</option>
                        <option value="unread">Sin leer</option>
                        <option value="read">Leídas</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="filterSeverity">Severidad</label>
                    <select id="filterSeverity" class="form-select">
                        <option value="">Todas</option>
                        <option value="danger">Crítica</option>
                        <option value="warning">Preventiva</option>
                        <option value="info">Informativa</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="filterType">Tipo</label>
                    <input id="filterType" class="form-control" placeholder="Ej: maintenance_overdue_km">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="filterSearch">Buscar</label>
                    <input id="filterSearch" class="form-control" placeholder="Título o mensaje">
                </div>
                <div class="col-md-1 d-grid">
                    <button type="button" class="btn btn-primary" id="btnFilterApply">
                        <i class="bi bi-search"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-list-ul me-1"></i>Listado</span>
            <span class="badge bg-primary" id="badgeUnread">0 sin leer</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th style="width: 140px;">Fecha</th>
                        <th style="width: 120px;">Severidad</th>
                        <th style="width: 200px;">Título</th>
                        <th>Mensaje</th>
                        <th style="width: 220px;">Importante</th>
                        <th style="width: 210px;">Acciones</th>
                    </tr>
                </thead>
                <tbody id="notificationsTableBody">
                    <tr>
                        <td colspan="6" class="text-center py-4 text-muted">Cargando notificaciones...</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div class="card-footer d-flex justify-content-between align-items-center">
            <small class="text-muted" id="paginationInfo">-</small>
            <div class="btn-group btn-group-sm">
                <button type="button" class="btn btn-outline-secondary" id="btnPrevPage">Anterior</button>
                <button type="button" class="btn btn-outline-secondary" id="btnNextPage">Siguiente</button>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    const endpoint = '<?= BASE_URL ?>/api/notifications.php';
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    const state = {
        page: 1,
        perPage: 25,
        pagination: { page: 1, per_page: 25, total: 0, total_pages: 1 }
    };

    function esc(value) {
        const div = document.createElement('div');
        div.textContent = value == null ? '' : String(value);
        return div.innerHTML;
    }

    function showToast(message, type = 'info') {
        if (typeof window.showToast === 'function') {
            window.showToast(message, type);
            return;
        }
        alert(message);
    }

    function getFilters() {
        return {
            read_status: document.getElementById('filterReadStatus').value,
            severity: document.getElementById('filterSeverity').value,
            type: document.getElementById('filterType').value.trim(),
            search: document.getElementById('filterSearch').value.trim()
        };
    }

    async function callApi(payload) {
        const response = await fetch(endpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        return response.json();
    }

    function severityBadge(severity) {
        if (severity === 'danger') {
            return '<span class="badge bg-danger">Crítica</span>';
        }
        if (severity === 'warning') {
            return '<span class="badge bg-warning text-dark">Preventiva</span>';
        }
        return '<span class="badge bg-info text-dark">Informativa</span>';
    }

    function importantInfo(item) {
        const meta = item.meta || {};
        const type = item.type || '';

        if (type === 'maintenance_programmed_km' || type === 'maintenance_due_km' || type === 'maintenance_overdue_km') {
            const dueMin = meta.due_min;
            const dueMax = meta.due_max;

            if (dueMin != null || dueMax != null) {
                const minText = dueMin != null ? Number(dueMin).toLocaleString('es-CO') : '?';
                const maxText = dueMax != null ? Number(dueMax).toLocaleString('es-CO') : '?';
                const label = type === 'maintenance_overdue_km' ? 'Límite' : 'Próximo';
                return '<small><strong>' + esc(label) + ':</strong> ' + esc(minText + ' - ' + maxText + ' km') + '</small>';
            }
        }

        if (type === 'vehicle_occupied') {
            const statusMap = {
                rented: 'En uso',
                maintenance: 'En mantenimiento',
                unavailable: 'No disponible'
            };
            const statusText = statusMap[meta.status] || (meta.status ? String(meta.status) : null);
            if (statusText) {
                return '<small><strong>Estado:</strong> ' + esc(statusText) + '</small>';
            }
        }

        const currentMileage = meta.current_mileage;
        if (currentMileage != null) {
            return '<small><strong>Actual:</strong> ' + esc(Number(currentMileage).toLocaleString('es-CO') + ' km') + '</small>';
        }

        return '<small class="text-muted">-</small>';
    }

    function renderRows(notifications) {
        const tbody = document.getElementById('notificationsTableBody');

        if (!notifications || notifications.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted"><i class="bi bi-inbox d-block fs-3 mb-2"></i>Sin resultados</td></tr>';
            return;
        }

        tbody.innerHTML = notifications.map((item) => {
            const created = item.created_at ? new Date(item.created_at) : null;
            const createdText = created ? created.toLocaleString('es-CO') : '-';
            const readClass = item.is_read ? 'text-muted' : 'fw-semibold';
            const viewBtn = item.url
                ? '<a href="' + esc(item.url) + '" class="btn btn-sm btn-outline-secondary" title="Ver"><i class="bi bi-eye"></i></a>'
                : '';

            const toggleReadBtn = item.is_read
                ? '<button class="btn btn-sm btn-outline-warning js-mark-unread" data-id="' + esc(item.id) + '" title="Marcar no leída"><i class="bi bi-arrow-counterclockwise"></i></button>'
                : '<button class="btn btn-sm btn-outline-success js-mark-read" data-id="' + esc(item.id) + '" title="Marcar leída"><i class="bi bi-check2"></i></button>';

            return '' +
                '<tr>' +
                    '<td><small>' + esc(createdText) + '</small></td>' +
                    '<td>' + severityBadge(item.severity) + '</td>' +
                    '<td class="' + readClass + '">' + esc(item.title || 'Notificación') + '</td>' +
                    '<td><small class="' + readClass + '">' + esc(item.message || '') + '</small></td>' +
                    '<td>' + importantInfo(item) + '</td>' +
                    '<td>' +
                        '<div class="btn-group btn-group-sm" role="group">' +
                            viewBtn +
                            toggleReadBtn +
                            '<button class="btn btn-sm btn-outline-danger js-delete" data-id="' + esc(item.id) + '" title="Eliminar"><i class="bi bi-trash"></i></button>' +
                        '</div>' +
                    '</td>' +
                '</tr>';
        }).join('');

        bindRowActions();
    }

    function renderPagination(pagination, unreadCount) {
        state.pagination = pagination || state.pagination;
        document.getElementById('badgeUnread').textContent = (unreadCount || 0) + ' sin leer';

        const p = state.pagination;
        document.getElementById('paginationInfo').textContent =
            'Página ' + p.page + ' de ' + Math.max(1, p.total_pages) + ' · ' + p.total + ' registros';

        document.getElementById('btnPrevPage').disabled = p.page <= 1;
        document.getElementById('btnNextPage').disabled = p.page >= p.total_pages;
    }

    async function loadNotifications() {
        const filters = getFilters();
        const result = await callApi({
            action: 'list',
            page: state.page,
            per_page: state.perPage,
            read_status: filters.read_status,
            severity: filters.severity,
            type: filters.type,
            search: filters.search
        });

        if (!result.success) {
            showToast(result.message || 'No fue posible cargar notificaciones', 'error');
            return;
        }

        renderRows(result.notifications || []);
        renderPagination(result.pagination, result.unread_count || 0);
    }

    async function runAction(payload, successMessage) {
        const result = await callApi(payload);
        if (!result.success) {
            showToast(result.message || 'No se pudo completar la acción', 'error');
            return;
        }

        if (successMessage) {
            showToast(successMessage, 'success');
        }

        await loadNotifications();
    }

    function bindRowActions() {
        document.querySelectorAll('.js-mark-read').forEach((btn) => {
            btn.onclick = () => runAction({
                action: 'mark_read',
                notification_id: btn.dataset.id,
                csrf_token: csrfToken
            }, 'Notificación marcada como leída');
        });

        document.querySelectorAll('.js-mark-unread').forEach((btn) => {
            btn.onclick = () => runAction({
                action: 'mark_unread',
                notification_id: btn.dataset.id,
                csrf_token: csrfToken
            }, 'Notificación marcada como no leída');
        });

        document.querySelectorAll('.js-delete').forEach((btn) => {
            btn.onclick = () => runAction({
                action: 'delete',
                notification_id: btn.dataset.id,
                csrf_token: csrfToken
            }, 'Notificación eliminada');
        });
    }

    document.getElementById('btnFilterApply').addEventListener('click', async () => {
        state.page = 1;
        await loadNotifications();
    });

    document.getElementById('btnPrevPage').addEventListener('click', async () => {
        if (state.page <= 1) return;
        state.page -= 1;
        await loadNotifications();
    });

    document.getElementById('btnNextPage').addEventListener('click', async () => {
        if (state.page >= state.pagination.total_pages) return;
        state.page += 1;
        await loadNotifications();
    });

    document.getElementById('btnMarkAllRead').addEventListener('click', async () => {
        await runAction({ action: 'mark_all_read', csrf_token: csrfToken }, 'Todas las notificaciones fueron marcadas como leídas');
    });

    document.getElementById('btnDeleteRead').addEventListener('click', async () => {
        await runAction({ action: 'delete_read', csrf_token: csrfToken }, 'Se eliminaron las notificaciones leídas');
    });

    const btnCleanupGlobal = document.getElementById('btnCleanupGlobal');
    if (btnCleanupGlobal) {
        btnCleanupGlobal.addEventListener('click', async () => {
            await runAction({ action: 'cleanup', inactive_days: 45, csrf_token: csrfToken }, 'Limpieza global ejecutada');
        });
    }

    loadNotifications();
})();
</script>

<?php include ROOT_PATH . '/views/layout/footer.php'; ?>
