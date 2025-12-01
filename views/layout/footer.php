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
