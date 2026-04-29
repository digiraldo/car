<?php
/**
 * api/editorjson.php - Editor avanzado para rentals.json (solo Owner)
 */

ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);

set_error_handler(function($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

try {
    require_once __DIR__ . '/../config.php';

    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');

    if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
        jsonResponse(['success' => false, 'message' => 'Método no permitido'], 405);
    }

    Middleware::apiRequireRole('owner');

    $jsonHandler = new JsonHandler();
    $auditManager = new AuditManager();

    $method = $_SERVER['REQUEST_METHOD'];
    $input = [];

    if ($method === 'POST') {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (strpos($contentType, 'application/json') !== false) {
            $input = json_decode(file_get_contents('php://input'), true) ?? [];
        } else {
            $input = $_POST;
        }
    }

    $action = $input['action'] ?? $_GET['action'] ?? 'list';

    $readRentals = static function() use ($jsonHandler): array {
        $rentals = $jsonHandler->read('rentals');
        return is_array($rentals) ? $rentals : [];
    };

    $parseDateToTimestamp = static function($value): int {
        if (!is_string($value) || trim($value) === '') {
            return 0;
        }

        $value = trim($value);

        // Prioridad: formato dd/MM/yyyy (con o sin hora)
        $formats = [
            'd/m/Y H:i:s',
            'd/m/Y H:i',
            'd/m/Y',
            'd-m-Y H:i:s',
            'd-m-Y H:i',
            'd-m-Y'
        ];

        foreach ($formats as $format) {
            $dt = DateTime::createFromFormat($format, $value);
            if ($dt instanceof DateTime) {
                return $dt->getTimestamp();
            }
        }

        // Fallback para ISO u otros formatos reconocibles por strtotime
        $timestamp = strtotime($value);
        return $timestamp !== false ? $timestamp : 0;
    };

    $sortByDepartureDesc = static function(array $rentals) use ($parseDateToTimestamp): array {
        usort($rentals, static function($a, $b) use ($parseDateToTimestamp) {
            // Prioridad explícita al campo unificado en objeto: departure.datetime
            $aDeparture = $a['departure']['datetime'] ?? ($a['departure_datetime'] ?? '');
            $bDeparture = $b['departure']['datetime'] ?? ($b['departure_datetime'] ?? '');
            $aDate = $parseDateToTimestamp($aDeparture);
            $bDate = $parseDateToTimestamp($bDeparture);
            return $bDate <=> $aDate;
        });
        return $rentals;
    };

    $syncRecordFields = static function(array $record): array {
        if (!isset($record['departure']) || !is_array($record['departure'])) {
            $record['departure'] = [];
        }
        if (!isset($record['return']) || !is_array($record['return'])) {
            $record['return'] = [];
        }

        if (isset($record['departure']['datetime'])) {
            $record['departure_datetime'] = $record['departure']['datetime'];
        } elseif (isset($record['departure_datetime'])) {
            $record['departure']['datetime'] = $record['departure_datetime'];
        }

        if (isset($record['departure']['odometer'])) {
            $record['departure_odometer'] = (int)$record['departure']['odometer'];
            $record['departure']['odometer'] = (int)$record['departure']['odometer'];
        } elseif (isset($record['departure_odometer'])) {
            $record['departure']['odometer'] = (int)$record['departure_odometer'];
            $record['departure_odometer'] = (int)$record['departure_odometer'];
        }

        if (isset($record['return']['datetime'])) {
            $record['return_datetime'] = $record['return']['datetime'];
        } elseif (isset($record['return_datetime'])) {
            $record['return']['datetime'] = $record['return_datetime'];
        }

        if (isset($record['return']['odometer'])) {
            $record['return_odometer'] = (int)$record['return']['odometer'];
            $record['return']['odometer'] = (int)$record['return']['odometer'];
        } elseif (isset($record['return_odometer'])) {
            $record['return']['odometer'] = (int)$record['return_odometer'];
            $record['return_odometer'] = (int)$record['return_odometer'];
        }

        if (!isset($record['updated_at'])) {
            $record['updated_at'] = date('c');
        }

        return $record;
    };

    switch ($action) {
        case 'list':
            $rentals = $sortByDepartureDesc($readRentals());
            jsonResponse([
                'success' => true,
                'records' => $rentals,
                'count' => count($rentals)
            ]);
            break;

        case 'get_record':
            $id = $_GET['id'] ?? $input['id'] ?? '';
            if ($id === '') {
                jsonResponse(['success' => false, 'message' => 'ID requerido'], 400);
            }

            $rentals = $readRentals();
            foreach ($rentals as $record) {
                if (($record['id'] ?? '') === $id) {
                    jsonResponse(['success' => true, 'record' => $record]);
                }
            }

            jsonResponse(['success' => false, 'message' => 'Registro no encontrado'], 404);
            break;

        case 'update_record':
            $csrfToken = $input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
            if (!validateCsrfToken($csrfToken)) {
                jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
            }

            $id = $input['id'] ?? '';
            $record = $input['record'] ?? null;

            if ($id === '' || !is_array($record)) {
                jsonResponse(['success' => false, 'message' => 'Datos incompletos para actualizar'], 400);
            }

            $record['id'] = $id;
            $record = $syncRecordFields($record);
            $record['updated_at'] = date('c');

            $rentals = $readRentals();
            $found = false;

            foreach ($rentals as $idx => $existing) {
                if (($existing['id'] ?? '') === $id) {
                    $rentals[$idx] = $record;
                    $found = true;
                    break;
                }
            }

            if (!$found) {
                jsonResponse(['success' => false, 'message' => 'Registro no encontrado'], 404);
            }

            if (!$jsonHandler->write('rentals', $rentals)) {
                jsonResponse(['success' => false, 'message' => 'No se pudo guardar rentals.json'], 500);
            }

            $auditManager->log(
                AuditManager::OPERATION_RENTAL_UPDATE,
                $_SESSION['user_id'] ?? 'unknown',
                [
                    'source' => 'editorjson',
                    'event' => 'update_record',
                    'record_id' => $id
                ],
                $id
            );

            jsonResponse(['success' => true, 'message' => 'Registro actualizado correctamente']);
            break;

        case 'create_record':
            $csrfToken = $input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
            if (!validateCsrfToken($csrfToken)) {
                jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
            }

            $record = $input['record'] ?? null;
            if (!is_array($record)) {
                jsonResponse(['success' => false, 'message' => 'Registro inválido'], 400);
            }

            if (empty($record['id'])) {
                $record['id'] = 'rental_' . substr(bin2hex(random_bytes(4)), 0, 8);
            }

            $record = $syncRecordFields($record);
            $record['created_at'] = $record['created_at'] ?? date('c');
            $record['updated_at'] = date('c');

            $rentals = $readRentals();
            foreach ($rentals as $existing) {
                if (($existing['id'] ?? '') === $record['id']) {
                    jsonResponse(['success' => false, 'message' => 'Ya existe un registro con ese ID'], 400);
                }
            }

            $rentals[] = $record;

            if (!$jsonHandler->write('rentals', $rentals)) {
                jsonResponse(['success' => false, 'message' => 'No se pudo guardar rentals.json'], 500);
            }

            $auditManager->log(
                AuditManager::OPERATION_RENTAL_CREATE,
                $_SESSION['user_id'] ?? 'unknown',
                [
                    'source' => 'editorjson',
                    'event' => 'create_record',
                    'record_id' => $record['id']
                ],
                $record['id']
            );

            jsonResponse([
                'success' => true,
                'message' => 'Registro creado correctamente',
                'id' => $record['id']
            ]);
            break;

        case 'delete_record':
            $csrfToken = $input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
            if (!validateCsrfToken($csrfToken)) {
                jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
            }

            $id = $input['id'] ?? '';
            if ($id === '') {
                jsonResponse(['success' => false, 'message' => 'ID requerido'], 400);
            }

            $rentals = $readRentals();
            $initialCount = count($rentals);
            $rentals = array_values(array_filter($rentals, static function($record) use ($id) {
                return ($record['id'] ?? '') !== $id;
            }));

            if (count($rentals) === $initialCount) {
                jsonResponse(['success' => false, 'message' => 'Registro no encontrado'], 404);
            }

            if (!$jsonHandler->write('rentals', $rentals)) {
                jsonResponse(['success' => false, 'message' => 'No se pudo guardar rentals.json'], 500);
            }

            $auditManager->log(
                AuditManager::OPERATION_RENTAL_DELETE,
                $_SESSION['user_id'] ?? 'unknown',
                [
                    'source' => 'editorjson',
                    'event' => 'delete_record',
                    'record_id' => $id
                ],
                $id
            );

            jsonResponse(['success' => true, 'message' => 'Registro eliminado correctamente']);
            break;

        case 'save_all':
            $csrfToken = $input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
            if (!validateCsrfToken($csrfToken)) {
                jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
            }

            $records = $input['records'] ?? null;
            if (!is_array($records)) {
                jsonResponse(['success' => false, 'message' => 'Debes enviar un arreglo de registros'], 400);
            }

            $normalized = [];
            foreach ($records as $index => $record) {
                if (!is_array($record)) {
                    jsonResponse(['success' => false, 'message' => 'Registro inválido en la posición ' . $index], 400);
                }
                if (empty($record['id'])) {
                    $record['id'] = 'rental_' . substr(bin2hex(random_bytes(4)), 0, 8);
                }
                $record = $syncRecordFields($record);
                $record['updated_at'] = date('c');
                $normalized[] = $record;
            }

            if (!$jsonHandler->write('rentals', $normalized)) {
                jsonResponse(['success' => false, 'message' => 'No se pudo guardar rentals.json'], 500);
            }

            $auditManager->log(
                AuditManager::OPERATION_RENTAL_UPDATE,
                $_SESSION['user_id'] ?? 'unknown',
                [
                    'source' => 'editorjson',
                    'event' => 'save_all',
                    'records_count' => count($normalized)
                ],
                'rentals.json'
            );

            jsonResponse(['success' => true, 'message' => 'Archivo actualizado correctamente']);
            break;

        default:
            jsonResponse(['success' => false, 'message' => 'Acción no válida'], 400);
    }

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Error interno del servidor',
        'error' => $e->getMessage()
    ]);
    exit;
}
