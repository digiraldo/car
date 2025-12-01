/**
 * app.js - Funciones globales de JavaScript para CarTracker
 * 
 * Este archivo contiene funciones auxiliares y configuraciones
 * globales usadas en toda la aplicación.
 */

// ============================================
// CONFIGURACIÓN GLOBAL
// ============================================

// Configuración de DataTables en español
const dataTableLanguage = {
    processing: "Procesando...",
    search: "Buscar:",
    lengthMenu: "Mostrar _MENU_ registros",
    info: "Mostrando _START_ a _END_ de _TOTAL_ registros",
    infoEmpty: "Mostrando 0 a 0 de 0 registros",
    infoFiltered: "(filtrado de _MAX_ registros totales)",
    infoPostFix: "",
    loadingRecords: "Cargando...",
    zeroRecords: "No se encontraron registros",
    emptyTable: "No hay datos disponibles",
    paginate: {
        first: "Primero",
        previous: "Anterior",
        next: "Siguiente",
        last: "Último"
    },
    aria: {
        sortAscending: ": activar para ordenar columna ascendente",
        sortDescending: ": activar para ordenar columna descendente"
    }
};

// ============================================
// FUNCIONES DE UTILIDAD
// ============================================

/**
 * Mostrar notificación toast
 * @param {string} message - Mensaje a mostrar
 * @param {string} type - Tipo: success, error, warning, info
 * @param {number} duration - Duración en ms (default: 3000)
 */
function showToast(message, type = 'info', duration = 3000) {
    // Crear contenedor si no existe
    let container = document.getElementById('toast-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toast-container';
        container.className = 'position-fixed top-0 end-0 p-3';
        container.style.zIndex = '9999';
        document.body.appendChild(container);
    }
    
    // Mapear tipos a clases de Bootstrap
    const bgClass = {
        success: 'bg-success',
        error: 'bg-danger',
        warning: 'bg-warning text-dark',
        info: 'bg-info'
    }[type] || 'bg-info';
    
    // Iconos según tipo
    const icons = {
        success: 'bi-check-circle',
        error: 'bi-exclamation-triangle',
        warning: 'bi-exclamation-circle',
        info: 'bi-info-circle'
    };
    
    // Crear toast
    const toastId = 'toast-' + Date.now();
    const toastHtml = `
        <div id="${toastId}" class="toast align-items-center text-white ${bgClass} border-0" role="alert">
            <div class="d-flex">
                <div class="toast-body">
                    <i class="bi ${icons[type] || icons.info} me-2"></i>
                    ${message}
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
            </div>
        </div>
    `;
    
    container.insertAdjacentHTML('beforeend', toastHtml);
    
    const toastElement = document.getElementById(toastId);
    const toast = new bootstrap.Toast(toastElement, { delay: duration });
    toast.show();
    
    // Eliminar del DOM después de ocultar
    toastElement.addEventListener('hidden.bs.toast', () => {
        toastElement.remove();
    });
}

/**
 * Confirmar acción con modal
 * @param {string} title - Título del modal
 * @param {string} message - Mensaje de confirmación
 * @param {string} confirmText - Texto del botón confirmar
 * @param {string} confirmClass - Clase del botón (default: btn-danger)
 * @returns {Promise<boolean>}
 */
function confirmAction(title, message, confirmText = 'Confirmar', confirmClass = 'btn-danger') {
    return new Promise((resolve) => {
        // Crear modal si no existe
        let modal = document.getElementById('confirmModal');
        if (!modal) {
            const modalHtml = `
                <div class="modal fade" id="confirmModal" tabindex="-1">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title"></h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body"></div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                <button type="button" class="btn" id="confirmModalBtn"></button>
                            </div>
                        </div>
                    </div>
                </div>
            `;
            document.body.insertAdjacentHTML('beforeend', modalHtml);
            modal = document.getElementById('confirmModal');
        }
        
        // Configurar modal
        modal.querySelector('.modal-title').textContent = title;
        modal.querySelector('.modal-body').innerHTML = message;
        
        const confirmBtn = modal.querySelector('#confirmModalBtn');
        confirmBtn.textContent = confirmText;
        confirmBtn.className = `btn ${confirmClass}`;
        
        // Manejar respuestas
        const bsModal = new bootstrap.Modal(modal);
        
        const handleConfirm = () => {
            bsModal.hide();
            resolve(true);
        };
        
        const handleCancel = () => {
            resolve(false);
        };
        
        // Limpiar listeners anteriores
        confirmBtn.replaceWith(confirmBtn.cloneNode(true));
        const newConfirmBtn = modal.querySelector('#confirmModalBtn');
        newConfirmBtn.textContent = confirmText;
        newConfirmBtn.className = `btn ${confirmClass}`;
        newConfirmBtn.addEventListener('click', handleConfirm);
        
        modal.addEventListener('hidden.bs.modal', handleCancel, { once: true });
        
        bsModal.show();
    });
}

/**
 * Formatear fecha
 * @param {string} dateString - Fecha en formato ISO
 * @param {boolean} includeTime - Incluir hora
 * @returns {string}
 */
function formatDate(dateString, includeTime = false) {
    if (!dateString) return '-';
    
    const date = new Date(dateString);
    const options = {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric'
    };
    
    if (includeTime) {
        options.hour = '2-digit';
        options.minute = '2-digit';
    }
    
    return date.toLocaleDateString('es-CO', options);
}

/**
 * Formatear moneda
 * @param {number} amount - Cantidad
 * @param {string} currency - Código de moneda (default: COP)
 * @returns {string}
 */
function formatCurrency(amount, currency = 'COP') {
    return new Intl.NumberFormat('es-CO', {
        style: 'currency',
        currency: currency,
        minimumFractionDigits: 0
    }).format(amount);
}

/**
 * Formatear número
 * @param {number} num - Número
 * @returns {string}
 */
function formatNumber(num) {
    return new Intl.NumberFormat('es-CO').format(num);
}

// ============================================
// FUNCIONES AJAX
// ============================================

/**
 * Hacer petición AJAX con fetch
 * @param {string} url - URL del endpoint
 * @param {Object} options - Opciones de fetch
 * @returns {Promise<Object>}
 */
async function apiRequest(url, options = {}) {
    const defaultOptions = {
        headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        }
    };
    
    // Agregar CSRF token si existe
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ||
                      document.querySelector('input[name="csrf_token"]')?.value;
    
    if (csrfToken) {
        defaultOptions.headers['X-CSRF-TOKEN'] = csrfToken;
    }
    
    const mergedOptions = {
        ...defaultOptions,
        ...options,
        headers: {
            ...defaultOptions.headers,
            ...options.headers
        }
    };
    
    try {
        const response = await fetch(url, mergedOptions);
        const data = await response.json();
        
        if (!response.ok) {
            throw new Error(data.message || 'Error en la petición');
        }
        
        return data;
    } catch (error) {
        console.error('API Error:', error);
        throw error;
    }
}

/**
 * Enviar datos POST
 * @param {string} url - URL del endpoint
 * @param {Object} data - Datos a enviar
 * @returns {Promise<Object>}
 */
function postData(url, data) {
    return apiRequest(url, {
        method: 'POST',
        body: JSON.stringify(data)
    });
}

/**
 * Enviar datos PUT
 * @param {string} url - URL del endpoint
 * @param {Object} data - Datos a enviar
 * @returns {Promise<Object>}
 */
function putData(url, data) {
    return apiRequest(url, {
        method: 'PUT',
        body: JSON.stringify(data)
    });
}

/**
 * Eliminar recurso
 * @param {string} url - URL del endpoint
 * @returns {Promise<Object>}
 */
function deleteData(url) {
    return apiRequest(url, {
        method: 'DELETE'
    });
}

// ============================================
// FUNCIONES DE FORMULARIO
// ============================================

/**
 * Serializar formulario a objeto
 * @param {HTMLFormElement} form - Elemento del formulario
 * @returns {Object}
 */
function serializeForm(form) {
    const formData = new FormData(form);
    const data = {};
    
    for (let [key, value] of formData.entries()) {
        // Manejar arrays (campos con [])
        if (key.endsWith('[]')) {
            const arrayKey = key.slice(0, -2);
            if (!data[arrayKey]) {
                data[arrayKey] = [];
            }
            data[arrayKey].push(value);
        } else {
            data[key] = value;
        }
    }
    
    return data;
}

/**
 * Validar formulario y mostrar errores
 * @param {HTMLFormElement} form - Elemento del formulario
 * @returns {boolean}
 */
function validateForm(form) {
    // Limpiar errores anteriores
    form.querySelectorAll('.is-invalid').forEach(el => {
        el.classList.remove('is-invalid');
    });
    form.querySelectorAll('.invalid-feedback').forEach(el => {
        el.remove();
    });
    
    // Validar con la API de validación HTML5
    if (!form.checkValidity()) {
        form.classList.add('was-validated');
        return false;
    }
    
    return true;
}

/**
 * Mostrar errores de validación del servidor
 * @param {HTMLFormElement} form - Elemento del formulario
 * @param {Object} errors - Objeto con errores {campo: mensaje}
 */
function showFormErrors(form, errors) {
    Object.entries(errors).forEach(([field, message]) => {
        const input = form.querySelector(`[name="${field}"]`);
        if (input) {
            input.classList.add('is-invalid');
            
            const feedback = document.createElement('div');
            feedback.className = 'invalid-feedback';
            feedback.textContent = message;
            input.parentNode.appendChild(feedback);
        }
    });
}

// ============================================
// FUNCIONES DE LOADING
// ============================================

/**
 * Mostrar overlay de carga
 * @param {string} message - Mensaje a mostrar
 */
function showLoading(message = 'Cargando...') {
    let overlay = document.getElementById('loadingOverlay');
    if (!overlay) {
        const overlayHtml = `
            <div id="loadingOverlay" class="spinner-overlay">
                <div class="text-center">
                    <div class="spinner-border text-primary mb-3" role="status" style="width: 3rem; height: 3rem;">
                        <span class="visually-hidden">Cargando...</span>
                    </div>
                    <p class="text-muted loading-message">${message}</p>
                </div>
            </div>
        `;
        document.body.insertAdjacentHTML('beforeend', overlayHtml);
    } else {
        overlay.querySelector('.loading-message').textContent = message;
        overlay.style.display = 'flex';
    }
}

/**
 * Ocultar overlay de carga
 */
function hideLoading() {
    const overlay = document.getElementById('loadingOverlay');
    if (overlay) {
        overlay.style.display = 'none';
    }
}

// ============================================
// INICIALIZACIÓN
// ============================================

document.addEventListener('DOMContentLoaded', function() {
    // Inicializar tooltips de Bootstrap
    const tooltipTriggerList = document.querySelectorAll('[data-bs-toggle="tooltip"]');
    tooltipTriggerList.forEach(el => new bootstrap.Tooltip(el));
    
    // Inicializar popovers de Bootstrap
    const popoverTriggerList = document.querySelectorAll('[data-bs-toggle="popover"]');
    popoverTriggerList.forEach(el => new bootstrap.Popover(el));
    
    // Auto-ocultar alertas después de 5 segundos
    document.querySelectorAll('.alert-dismissible').forEach(alert => {
        setTimeout(() => {
            const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
            bsAlert.close();
        }, 5000);
    });
});

// ============================================
// EXPORTAR FUNCIONES (si se usa módulos)
// ============================================

if (typeof module !== 'undefined' && module.exports) {
    module.exports = {
        showToast,
        confirmAction,
        formatDate,
        formatCurrency,
        formatNumber,
        apiRequest,
        postData,
        putData,
        deleteData,
        serializeForm,
        validateForm,
        showFormErrors,
        showLoading,
        hideLoading,
        dataTableLanguage
    };
}
