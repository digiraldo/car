<?php
/**
 * CarTracker - Logout
 * 
 * @package CarTracker
 * @version 1.0.0
 */

require_once __DIR__ . '/config.php';

$auth = new Auth();
$auth->logout();

setFlashMessage('success', 'Has cerrado sesión correctamente.');

header('Location: ' . BASE_URL . '/login.php');
exit;
