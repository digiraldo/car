<?php
/**
 * api/notifications.php - API de notificaciones persistentes
 *
 * Endpoints:
 * - POST action=list
 * - POST action=mark_read
 * - POST action=mark_unread
 * - POST action=mark_all_read
 * - POST action=delete
 * - POST action=delete_read
 * - POST action=cleanup
 */

ob_start();
ini_set('display_errors', 0);
error_reporting(E_ALL);

require_once __DIR__ . '/../config.php';

if (ob_get_level()) {
    ob_clean();
}

header('Content-Type: application/json; charset=utf-8');

function sendJsonResponse(array $data, int $code = 200): void
{
    if (ob_get_level()) {
        ob_clean();
    }

    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['user_id'])) {
    sendJsonResponse(['success' => false, 'message' => 'No autenticado'], 401);
}

$rawInput = file_get_contents('php://input');
$input = json_decode($rawInput, true);
if (!is_array($input)) {
    $input = $_POST;
}

$action = $input['action'] ?? $_GET['action'] ?? '';
if ($action === '') {
    sendJsonResponse(['success' => false, 'message' => 'Acción no especificada'], 400);
}

$notificationManager = new NotificationManager();
$userId = (string)$_SESSION['user_id'];

switch ($action) {
    case 'list':
        $page = (int)($input['page'] ?? 1);
        $perPage = (int)($input['per_page'] ?? ($input['limit'] ?? 20));
        $readStatus = (string)($input['read_status'] ?? 'all');
        if ((bool)($input['only_unread'] ?? false)) {
            $readStatus = 'unread';
        }

        $list = $notificationManager->listForUserAdvanced($userId, [
            'page' => $page,
            'per_page' => $perPage,
            'read_status' => $readStatus,
            'severity' => (string)($input['severity'] ?? ''),
            'type' => (string)($input['type'] ?? ''),
            'search' => (string)($input['search'] ?? ''),
            'only_active' => !isset($input['only_active']) || (bool)$input['only_active']
        ]);

        $notifications = $list['items'];
        $unreadCount = $notificationManager->countUnreadForUser($userId);

        sendJsonResponse([
            'success' => true,
            'notifications' => $notifications,
            'unread_count' => $unreadCount,
            'pagination' => $list['pagination']
        ]);
        break;

    case 'mark_read':
        if (!validateCsrfToken((string)($input['csrf_token'] ?? ''))) {
            sendJsonResponse(['success' => false, 'message' => 'Token de seguridad inválido'], 403);
        }

        $id = trim((string)($input['notification_id'] ?? ''));
        if ($id === '') {
            sendJsonResponse(['success' => false, 'message' => 'notification_id es requerido'], 400);
        }

        $result = $notificationManager->markRead($id, $userId);
        sendJsonResponse($result, $result['success'] ? 200 : 404);
        break;

    case 'mark_all_read':
        if (!validateCsrfToken((string)($input['csrf_token'] ?? ''))) {
            sendJsonResponse(['success' => false, 'message' => 'Token de seguridad inválido'], 403);
        }

        $result = $notificationManager->markAllRead($userId);
        sendJsonResponse($result);
        break;

    case 'mark_unread':
        if (!validateCsrfToken((string)($input['csrf_token'] ?? ''))) {
            sendJsonResponse(['success' => false, 'message' => 'Token de seguridad inválido'], 403);
        }

        $id = trim((string)($input['notification_id'] ?? ''));
        if ($id === '') {
            sendJsonResponse(['success' => false, 'message' => 'notification_id es requerido'], 400);
        }

        $result = $notificationManager->markUnread($id, $userId);
        sendJsonResponse($result, $result['success'] ? 200 : 404);
        break;

    case 'delete':
        if (!validateCsrfToken((string)($input['csrf_token'] ?? ''))) {
            sendJsonResponse(['success' => false, 'message' => 'Token de seguridad inválido'], 403);
        }

        $id = trim((string)($input['notification_id'] ?? ''));
        if ($id === '') {
            sendJsonResponse(['success' => false, 'message' => 'notification_id es requerido'], 400);
        }

        $result = $notificationManager->deleteForUser($id, $userId);
        sendJsonResponse($result, $result['success'] ? 200 : 404);
        break;

    case 'delete_read':
        if (!validateCsrfToken((string)($input['csrf_token'] ?? ''))) {
            sendJsonResponse(['success' => false, 'message' => 'Token de seguridad inválido'], 403);
        }

        $result = $notificationManager->deleteReadForUser($userId);
        sendJsonResponse($result);
        break;

    case 'cleanup':
        if (!validateCsrfToken((string)($input['csrf_token'] ?? ''))) {
            sendJsonResponse(['success' => false, 'message' => 'Token de seguridad inválido'], 403);
        }

        // Limpieza global solo para owner.
        if (!Middleware::isOwner()) {
            sendJsonResponse(['success' => false, 'message' => 'Solo el propietario puede ejecutar limpieza global'], 403);
        }

        $days = (int)($input['inactive_days'] ?? 45);
        $days = max(1, min(365, $days));

        $result = $notificationManager->cleanup($days);
        sendJsonResponse($result);
        break;

    default:
        sendJsonResponse(['success' => false, 'message' => 'Acción no válida'], 400);
}
