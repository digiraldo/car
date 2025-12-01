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
    // Toggle sidebar (mobile)
    function toggleSidebar() {
        document.getElementById('sidebar').classList.toggle('show');
        document.getElementById('sidebarOverlay').classList.toggle('show');
    }
    
    // Cerrar sidebar al hacer clic fuera (mobile)
    document.addEventListener('click', function(e) {
        const sidebar = document.getElementById('sidebar');
        const toggleBtn = document.querySelector('.sidebar-toggle');
        
        if (window.innerWidth <= 992) {
            if (!sidebar.contains(e.target) && !toggleBtn.contains(e.target)) {
                sidebar.classList.remove('show');
                document.getElementById('sidebarOverlay').classList.remove('show');
            }
        }
    });
    </script>
    
    <?php if (isset($extraScripts)) echo $extraScripts; ?>
</body>
</html>
