<?php
/**
 * CarTracker - Punto de entrada principal
 * 
 * @package CarTracker
 * @version 1.0.0
 */

// Cargar configuración
require_once __DIR__ . '/config.php';

// Iniciar sesión
if (session_status() === PHP_SESSION_NONE) {
    session_name(SESSION_NAME);
    session_set_cookie_params(SESSION_COOKIE_PARAMS);
    session_start();
}

// Redirigir según estado de autenticación
if (isAuthenticated()) {
    header('Location: ' . BASE_URL . '/dashboard.php');
    exit;
} else {
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}

// Fallback: mostrar página de bienvenida simple (no debería llegar aquí)
