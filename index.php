<?php
/**
 * index.php - Punto de entrada de la aplicación
 * 
 * Redirige al dashboard si está autenticado,
 * o al login si no lo está.
 */
require_once __DIR__ . '/config.php';

$authManager = new AuthManager();

if ($authManager->isAuthenticated()) {
    redirect(BASE_URL . '/dashboard.php');
} else {
    redirect(BASE_URL . '/login.php');
}
