        </main>
        <!-- /Main Content -->
        
        <!-- Footer -->
        <footer class="text-center py-3 mt-auto">
            <div class="container">
                <p class="mb-0 text-muted">
                    Hecho con <i class="fas fa-heart text-danger"></i> por 
                    <a href="https://github.com/digiraldo" target="_blank" class="text-decoration-none">
                        <i class="fab fa-github me-1"></i>DiGiraldo
                    </a>
                    &copy; <?= date('Y') ?> 
                </p>
            </div>
        </footer>
    </div>
    <!-- /Main Wrapper -->
    
    <!-- Bootstrap JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    
    <!-- DataTables -->
    <script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
    
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    
    <!-- App JS -->
    <script src="<?= BASE_URL ?>/assets/js/app.js"></script>
    
    <script>
    // =====================================================
    // TEMA CLARO/OSCURO - Bootstrap 5.3
    // =====================================================
    
    /**
     * Obtener el tema actual
     */
    function getCurrentTheme() {
        return document.documentElement.getAttribute('data-bs-theme') || 'light';
    }
    
    /**
     * Establecer el tema y guardarlo en cookie
     */
    function setTheme(theme) {
        // Agregar clase de transición para animación suave
        document.documentElement.classList.add('theme-transition');
        
        // Cambiar el tema
        document.documentElement.setAttribute('data-bs-theme', theme);
        
        // Guardar en cookie (expira en 365 días)
        const d = new Date();
        d.setTime(d.getTime() + (365 * 24 * 60 * 60 * 1000));
        document.cookie = `theme=${theme};expires=${d.toUTCString()};path=/`;
        
        // Actualizar iconos
        updateThemeIcons(theme);
        
        // Remover clase de transición después de la animación
        setTimeout(() => {
            document.documentElement.classList.remove('theme-transition');
        }, 300);
    }
    
    /**
     * Alternar entre tema claro y oscuro
     */
    function toggleTheme() {
        const currentTheme = getCurrentTheme();
        const newTheme = currentTheme === 'light' ? 'dark' : 'light';
        setTheme(newTheme);
    }
    
    /**
     * Actualizar iconos del botón de tema
     */
    function updateThemeIcons(theme) {
        const lightIcon = document.getElementById('themeIconLight');
        const darkIcon = document.getElementById('themeIconDark');
        
        if (lightIcon && darkIcon) {
            if (theme === 'dark') {
                lightIcon.classList.add('d-none');
                darkIcon.classList.remove('d-none');
            } else {
                lightIcon.classList.remove('d-none');
                darkIcon.classList.add('d-none');
            }
        }
    }
    
    /**
     * Detectar preferencia del sistema operativo
     */
    function getSystemThemePreference() {
        if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
            return 'dark';
        }
        return 'light';
    }
    
    /**
     * Inicializar tema al cargar la página
     */
    function initializeTheme() {
        // Verificar si hay cookie de tema
        const themeCookie = document.cookie.split('; ').find(row => row.startsWith('theme='));
        
        if (themeCookie) {
            const theme = themeCookie.split('=')[1];
            document.documentElement.setAttribute('data-bs-theme', theme);
            updateThemeIcons(theme);
        } else {
            // Si no hay cookie, usar preferencia del sistema
            const systemTheme = getSystemThemePreference();
            setTheme(systemTheme);
        }
    }
    
    // Escuchar cambios en la preferencia del sistema
    if (window.matchMedia) {
        window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', e => {
            // Solo cambiar automáticamente si no hay preferencia guardada
            const themeCookie = document.cookie.split('; ').find(row => row.startsWith('theme='));
            if (!themeCookie) {
                setTheme(e.matches ? 'dark' : 'light');
            }
        });
    }
    
    // =====================================================
    // SIDEBAR FUNCTIONS
    // =====================================================
    
    // Toggle sidebar mobile (show/hide)
    function toggleSidebarMobile() {
        document.getElementById('sidebar').classList.toggle('show');
        document.getElementById('sidebarOverlay').classList.toggle('show');
    }
    
    // Toggle sidebar collapse (desktop - solo iconos)
    function toggleSidebarCollapse() {
        const sidebar = document.getElementById('sidebar');
        const body = document.body;
        
        sidebar.classList.toggle('collapsed');
        body.classList.toggle('sidebar-collapsed');
        
        // Guardar preferencia en localStorage
        const isCollapsed = sidebar.classList.contains('collapsed');
        localStorage.setItem('sidebarCollapsed', isCollapsed);
    }
    
    // =====================================================
    // AREA/VEHICLE SELECTOR FUNCTIONS (Header Dropdown)
    // =====================================================
    
    /**
     * Seleccionar área rápidamente desde el dropdown del header
     * @param {string|null} areaId - ID del área o null para "Todas las áreas"
     */
    function selectAreaQuick(areaId) {
        // Mostrar indicador de carga en el botón
        const btn = document.getElementById('areaSelectorDropdown');
        const originalContent = btn.innerHTML;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Cambiando...';
        btn.disabled = true;
        
        // Obtener CSRF token del meta tag
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
        
        fetch('<?= BASE_URL ?>/api/session.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify({
                action: 'set_area',
                area_id: areaId || ''
            })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Recargar la página para actualizar el contexto
                window.location.reload();
            } else {
                alert(data.message || 'Error al cambiar el área');
                btn.innerHTML = originalContent;
                btn.disabled = false;
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error de conexión. Por favor, intenta de nuevo.');
            btn.innerHTML = originalContent;
            btn.disabled = false;
        });
    }
    
    /**
     * Seleccionar vehículo rápidamente desde el dropdown del header
     * @param {string|null} vehicleId - ID del vehículo o null para "Todos los vehículos"
     */
    function selectVehicleQuick(vehicleId) {
        // Mostrar indicador de carga en el botón
        const btn = document.getElementById('areaSelectorDropdown');
        const originalContent = btn.innerHTML;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Cambiando...';
        btn.disabled = true;
        
        // Obtener CSRF token del meta tag
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
        
        fetch('<?= BASE_URL ?>/api/session.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify({
                action: 'set_vehicle',
                vehicle_id: vehicleId || ''
            })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Recargar la página para actualizar el contexto
                window.location.reload();
            } else {
                alert(data.message || 'Error al cambiar el vehículo');
                btn.innerHTML = originalContent;
                btn.disabled = false;
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error de conexión. Por favor, intenta de nuevo.');
            btn.innerHTML = originalContent;
            btn.disabled = false;
        });
    }
    
    // Restaurar estado del sidebar y tema al cargar
    document.addEventListener('DOMContentLoaded', function() {
        // Inicializar tema
        initializeTheme();
        
        // Restaurar estado del sidebar
        const isCollapsed = localStorage.getItem('sidebarCollapsed') === 'true';
        
        if (isCollapsed && window.innerWidth > 992) {
            document.getElementById('sidebar').classList.add('collapsed');
            document.body.classList.add('sidebar-collapsed');
        }
        
        // Inicializar tooltips de Bootstrap en toda la aplicación
        const tooltipTriggerList = document.querySelectorAll('[data-bs-toggle="tooltip"]');
        tooltipTriggerList.forEach(tooltipTriggerEl => {
            new bootstrap.Tooltip(tooltipTriggerEl);
        });
    });
    
    // Cerrar sidebar al hacer clic en overlay (mobile)
    document.getElementById('sidebarOverlay')?.addEventListener('click', function() {
        document.getElementById('sidebar').classList.remove('show');
        this.classList.remove('show');
    });
    
    // Cerrar sidebar mobile al cambiar a desktop
    window.addEventListener('resize', function() {
        if (window.innerWidth > 992) {
            document.getElementById('sidebar').classList.remove('show');
            document.getElementById('sidebarOverlay').classList.remove('show');
        }
    });
    </script>
    
    <?php if (isset($extraScripts)) echo $extraScripts; ?>
</body>
</html>
