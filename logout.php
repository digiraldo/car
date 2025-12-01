<?php
/**
 * logout.php - Cerrar sesión
 */
require_once __DIR__ . '/config.php';

$authManager = new AuthManager();
$authManager->logout();

// Redirigir al login con mensaje
setFlashMessage('success', 'Has cerrado sesión exitosamente');
redirect(BASE_URL . '/login.php');
