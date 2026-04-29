<?php
/**
 * NotificationManager.php - Gestión de notificaciones persistentes
 *
 * Permite crear/sincronizar notificaciones del sistema,
 * listarlas por usuario y gestionar lectura/eliminación lógica.
 */

class NotificationManager
{
    private JsonHandler $jsonHandler;
    private string $dataFile = 'notifications';
    private TripConfigManager $tripConfigManager;

    public function __construct()
    {
        $this->jsonHandler = new JsonHandler();
        $this->tripConfigManager = new TripConfigManager();
        $this->jsonHandler->createIfNotExists($this->dataFile);
    }

    /**
     * Sincroniza notificaciones de estado de vehículos/mantenimientos.
     * Se usa para evitar duplicados y desactivar alertas que ya no aplican.
     */
    public function syncVehicleNotifications(array $occupiedVehicles, array $dueAlerts, array $overdueAlerts, ?string $areaId = null, array $programmedAlerts = []): array
    {
        $source = 'system_vehicle_state';
        $currentMap = [];

        foreach ($programmedAlerts as $item) {
            $vehicleId = (string)($item['vehicle_id'] ?? '');
            if ($vehicleId === '') {
                continue;
            }

            $plate = trim((string)($item['plate'] ?? 'Sin placa'));
            $vehicleName = trim((string)($item['vehicle_name'] ?? ''));
            $vehicleLabel = $vehicleName !== '' ? ($plate . ' - ' . $vehicleName) : $plate;
            $dueMin = $item['due_min'] ?? null;
            $dueMax = $item['due_max'] ?? null;
            $currentMileage = (int)($item['current_mileage'] ?? 0);

            $key = 'maintenance_programmed:' . $vehicleId;
            $currentMap[$key] = [
                'type' => 'maintenance_programmed_km',
                'severity' => 'info',
                'title' => 'Mantenimiento programado por km',
                'message' => $vehicleLabel . ': ' . number_format($currentMileage) . ' km' .
                    (($dueMin !== null || $dueMax !== null)
                        ? ' (programado ' .
                            ($dueMin !== null ? number_format((int)$dueMin) : '?') .
                            ' - ' .
                            ($dueMax !== null ? number_format((int)$dueMax) : '?') .
                            ' km)'
                        : ''),
                'url' => BASE_URL . '/maintenances.php',
                'area_id' => $areaId,
                'entity_type' => 'vehicle',
                'entity_id' => $vehicleId,
                'meta' => [
                    'plate' => $plate,
                    'vehicle_name' => $vehicleName,
                    'current_mileage' => $currentMileage,
                    'due_min' => $dueMin !== null ? (int)$dueMin : null,
                    'due_max' => $dueMax !== null ? (int)$dueMax : null
                ]
            ];
        }

        foreach ($overdueAlerts as $item) {
            $vehicleId = (string)($item['vehicle_id'] ?? '');
            if ($vehicleId === '') {
                continue;
            }

            $plate = trim((string)($item['plate'] ?? 'Sin placa'));
            $vehicleName = trim((string)($item['vehicle_name'] ?? ''));
            $vehicleLabel = $vehicleName !== '' ? ($plate . ' - ' . $vehicleName) : $plate;
            $dueMax = $item['due_max'] ?? null;
            $currentMileage = (int)($item['current_mileage'] ?? 0);

            $key = 'maintenance_overdue:' . $vehicleId;
            $currentMap[$key] = [
                'type' => 'maintenance_overdue_km',
                'severity' => 'danger',
                'title' => 'Mantenimiento vencido por km',
                'message' => $vehicleLabel . ': ' . number_format($currentMileage) . ' km' .
                    ($dueMax !== null ? ' (límite ' . number_format((int)$dueMax) . ' km)' : ''),
                'url' => BASE_URL . '/maintenances.php',
                'area_id' => $areaId,
                'entity_type' => 'vehicle',
                'entity_id' => $vehicleId,
                'meta' => [
                    'plate' => $plate,
                    'vehicle_name' => $vehicleName,
                    'current_mileage' => $currentMileage,
                    'due_max' => $dueMax !== null ? (int)$dueMax : null
                ]
            ];
        }

        foreach ($dueAlerts as $item) {
            $vehicleId = (string)($item['vehicle_id'] ?? '');
            if ($vehicleId === '') {
                continue;
            }

            $plate = trim((string)($item['plate'] ?? 'Sin placa'));
            $vehicleName = trim((string)($item['vehicle_name'] ?? ''));
            $vehicleLabel = $vehicleName !== '' ? ($plate . ' - ' . $vehicleName) : $plate;
            $dueMin = $item['due_min'] ?? null;
            $currentMileage = (int)($item['current_mileage'] ?? 0);

            $key = 'maintenance_due:' . $vehicleId;
            $currentMap[$key] = [
                'type' => 'maintenance_due_km',
                'severity' => 'warning',
                'title' => 'Próximo mantenimiento por km',
                'message' => $vehicleLabel . ': ' . number_format($currentMileage) . ' km' .
                    ($dueMin !== null ? ' (desde ' . number_format((int)$dueMin) . ' km)' : ''),
                'url' => BASE_URL . '/maintenances.php',
                'area_id' => $areaId,
                'entity_type' => 'vehicle',
                'entity_id' => $vehicleId,
                'meta' => [
                    'plate' => $plate,
                    'vehicle_name' => $vehicleName,
                    'current_mileage' => $currentMileage,
                    'due_min' => $dueMin !== null ? (int)$dueMin : null
                ]
            ];
        }

        foreach ($occupiedVehicles as $vehicle) {
            $vehicleId = (string)($vehicle['id'] ?? '');
            if ($vehicleId === '') {
                continue;
            }

            $plate = trim((string)($vehicle['plate'] ?? 'Sin placa'));
            $brand = trim((string)($vehicle['brand'] ?? ''));
            $model = trim((string)($vehicle['model'] ?? ''));
            $vehicleName = trim($brand . ' ' . $model);
            $vehicleLabel = $vehicleName !== '' ? ($plate . ' - ' . $vehicleName) : $plate;
            $status = (string)($vehicle['status'] ?? 'unavailable');

            $statusLabel = [
                'rented' => 'en uso',
                'maintenance' => 'en mantenimiento',
                'unavailable' => 'no disponible'
            ][$status] ?? 'ocupado';

            $key = 'vehicle_occupied:' . $vehicleId . ':' . $status;
            $currentMap[$key] = [
                'type' => 'vehicle_occupied',
                'severity' => $status === 'maintenance' ? 'warning' : 'info',
                'title' => 'Vehículo ocupado',
                'message' => $vehicleLabel . ' está ' . $statusLabel,
                'url' => BASE_URL . '/vehicles.php?id=' . urlencode($vehicleId),
                'area_id' => $areaId,
                'entity_type' => 'vehicle',
                'entity_id' => $vehicleId,
                'meta' => [
                    'plate' => $plate,
                    'vehicle_name' => $vehicleName,
                    'status' => $status,
                    'brand' => $brand !== '' ? $brand : null,
                    'model' => $model !== '' ? $model : null
                ]
            ];
        }

        $result = $this->syncSource($source, $currentMap);
        $this->cleanup(45);

        return $result;
    }

    /**
     * Lista notificaciones visibles para un usuario.
     */
    public function listForUser(string $userId, int $limit = 20, bool $onlyUnread = false): array
    {
        $result = $this->listForUserAdvanced($userId, [
            'page' => 1,
            'per_page' => $limit,
            'read_status' => $onlyUnread ? 'unread' : 'all'
        ]);

        return $result['items'];
    }

    /**
     * Lista notificaciones con filtros y paginación.
     */
    public function listForUserAdvanced(string $userId, array $options = []): array
    {
        $all = $this->getAll();
        $nowTs = time();
        $page = max(1, (int)($options['page'] ?? 1));
        $perPage = max(1, min(100, (int)($options['per_page'] ?? 20)));
        $readStatus = (string)($options['read_status'] ?? 'all');
        $severityFilter = trim((string)($options['severity'] ?? ''));
        $typeFilter = trim((string)($options['type'] ?? ''));
        $onlyActive = !isset($options['only_active']) || (bool)$options['only_active'];
        $search = mb_strtolower(trim((string)($options['search'] ?? '')));

        $filtered = array_filter($all, function ($item) use ($userId, $readStatus, $severityFilter, $typeFilter, $onlyActive, $search, $nowTs) {
            if ($onlyActive && ($item['active'] ?? true) !== true) {
                return false;
            }

            if (!empty($item['expires_at']) && strtotime((string)$item['expires_at']) <= $nowTs) {
                return false;
            }

            $deletedBy = $item['deleted_by'] ?? [];
            if (in_array($userId, $deletedBy, true)) {
                return false;
            }

            $readBy = $item['read_by'] ?? [];
            $isRead = in_array($userId, $readBy, true);

            if ($readStatus === 'unread' && $isRead) {
                return false;
            }

            if ($readStatus === 'read' && !$isRead) {
                return false;
            }

            if ($severityFilter !== '' && ($item['severity'] ?? '') !== $severityFilter) {
                return false;
            }

            if ($typeFilter !== '' && ($item['type'] ?? '') !== $typeFilter) {
                return false;
            }

            if ($search !== '') {
                $haystack = mb_strtolower(
                    trim((string)($item['title'] ?? '')) . ' ' .
                    trim((string)($item['message'] ?? '')) . ' ' .
                    trim((string)($item['type'] ?? ''))
                );

                if (mb_strpos($haystack, $search) === false) {
                    return false;
                }
            }

            return true;
        });

        usort($filtered, function ($a, $b) {
            $severityRank = ['danger' => 3, 'warning' => 2, 'info' => 1];
            $sa = $severityRank[$a['severity'] ?? 'info'] ?? 1;
            $sb = $severityRank[$b['severity'] ?? 'info'] ?? 1;

            if ($sa !== $sb) {
                return $sb <=> $sa;
            }

            $ta = strtotime((string)($a['updated_at'] ?? $a['created_at'] ?? '1970-01-01'));
            $tb = strtotime((string)($b['updated_at'] ?? $b['created_at'] ?? '1970-01-01'));
            return $tb <=> $ta;
        });

        $total = count($filtered);
        $offset = ($page - 1) * $perPage;
        $paged = array_slice($filtered, $offset, $perPage);

        $items = array_map(function ($item) use ($userId) {
            $readBy = $item['read_by'] ?? [];
            $item['is_read'] = in_array($userId, $readBy, true);
            return $item;
        }, $paged);

        return [
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => (int)ceil($total / $perPage)
            ]
        ];
    }

    public function countUnreadForUser(string $userId): int
    {
        return count($this->listForUser($userId, 1000, true));
    }

    public function markRead(string $notificationId, string $userId): array
    {
        return $this->updateUserListField($notificationId, $userId, 'read_by', 'Notificación marcada como leída');
    }

    public function markUnread(string $notificationId, string $userId): array
    {
        $all = $this->getAll();
        $found = false;
        $now = date('c');

        foreach ($all as &$item) {
            if (($item['id'] ?? '') !== $notificationId) {
                continue;
            }

            $readBy = $item['read_by'] ?? [];
            $readBy = array_values(array_filter($readBy, function ($id) use ($userId) {
                return $id !== $userId;
            }));
            $item['read_by'] = $readBy;
            $item['updated_at'] = $now;
            $found = true;
            break;
        }

        if (!$found) {
            return ['success' => false, 'message' => 'Notificación no encontrada'];
        }

        $this->saveAll($all);

        return [
            'success' => true,
            'message' => 'Notificación marcada como no leída'
        ];
    }

    public function markAllRead(string $userId): array
    {
        $all = $this->getAll();
        $updated = 0;
        $now = date('c');

        foreach ($all as &$item) {
            if (($item['active'] ?? true) !== true) {
                continue;
            }

            $deletedBy = $item['deleted_by'] ?? [];
            if (in_array($userId, $deletedBy, true)) {
                continue;
            }

            $readBy = $item['read_by'] ?? [];
            if (!in_array($userId, $readBy, true)) {
                $readBy[] = $userId;
                $item['read_by'] = array_values(array_unique($readBy));
                $item['updated_at'] = $now;
                $updated++;
            }
        }

        if ($updated > 0) {
            $this->saveAll($all);
        }

        return [
            'success' => true,
            'message' => 'Notificaciones marcadas como leídas',
            'updated_count' => $updated
        ];
    }

    public function deleteForUser(string $notificationId, string $userId): array
    {
        return $this->updateUserListField($notificationId, $userId, 'deleted_by', 'Notificación eliminada');
    }

    public function deleteReadForUser(string $userId): array
    {
        $all = $this->getAll();
        $updated = 0;
        $now = date('c');

        foreach ($all as &$item) {
            if (($item['active'] ?? true) !== true) {
                continue;
            }

            $readBy = $item['read_by'] ?? [];
            if (!in_array($userId, $readBy, true)) {
                continue;
            }

            $deletedBy = $item['deleted_by'] ?? [];
            if (!in_array($userId, $deletedBy, true)) {
                $deletedBy[] = $userId;
                $item['deleted_by'] = array_values(array_unique($deletedBy));
                $item['updated_at'] = $now;
                $updated++;
            }
        }

        if ($updated > 0) {
            $this->saveAll($all);
        }

        return [
            'success' => true,
            'message' => 'Notificaciones leídas eliminadas',
            'updated_count' => $updated
        ];
    }

    /**
     * Limpieza de notificaciones antiguas.
     * - elimina activas expiradas
     * - elimina inactivas con más de N días
     */
    public function cleanup(int $inactiveRetentionDays = 45): array
    {
        $all = $this->getAll();
        $kept = [];
        $removed = 0;
        $nowTs = time();
        $cutTs = strtotime('-' . max(1, $inactiveRetentionDays) . ' days');

        foreach ($all as $item) {
            $isActive = ($item['active'] ?? true) === true;
            $expiresAt = $item['expires_at'] ?? null;
            $updatedAt = strtotime((string)($item['updated_at'] ?? $item['created_at'] ?? '1970-01-01'));

            if (!empty($expiresAt) && strtotime((string)$expiresAt) <= $nowTs) {
                $removed++;
                continue;
            }

            if (!$isActive && $updatedAt < $cutTs) {
                $removed++;
                continue;
            }

            $kept[] = $item;
        }

        if ($removed > 0) {
            $this->saveAll($kept);
        }

        return [
            'success' => true,
            'message' => 'Limpieza completada',
            'deleted_count' => $removed
        ];
    }

    private function updateUserListField(string $notificationId, string $userId, string $field, string $message): array
    {
        $all = $this->getAll();
        $found = false;
        $now = date('c');

        foreach ($all as &$item) {
            if (($item['id'] ?? '') !== $notificationId) {
                continue;
            }

            $list = $item[$field] ?? [];
            if (!in_array($userId, $list, true)) {
                $list[] = $userId;
                $item[$field] = array_values(array_unique($list));
                $item['updated_at'] = $now;
            }
            $found = true;
            break;
        }

        if (!$found) {
            return ['success' => false, 'message' => 'Notificación no encontrada'];
        }

        $this->saveAll($all);

        return [
            'success' => true,
            'message' => $message
        ];
    }

    private function syncSource(string $source, array $currentMap): array
    {
        $all = $this->getAll();
        $now = date('c');

        $sourceIndexes = [];
        foreach ($all as $index => $item) {
            if (($item['source'] ?? '') !== $source) {
                continue;
            }

            $dedupeKey = (string)($item['dedupe_key'] ?? '');
            if ($dedupeKey !== '') {
                $sourceIndexes[$dedupeKey] = $index;
            }
        }

        $created = 0;
        $updated = 0;
        $deactivated = 0;

        foreach ($currentMap as $dedupeKey => $payload) {
            if (isset($sourceIndexes[$dedupeKey])) {
                $idx = $sourceIndexes[$dedupeKey];
                $previousActive = ($all[$idx]['active'] ?? true) === true;

                $all[$idx]['type'] = $payload['type'];
                $all[$idx]['severity'] = $payload['severity'];
                $all[$idx]['title'] = $payload['title'];
                $all[$idx]['message'] = $payload['message'];
                $all[$idx]['url'] = $payload['url'] ?? null;
                $all[$idx]['area_id'] = $payload['area_id'] ?? null;
                $all[$idx]['entity_type'] = $payload['entity_type'] ?? null;
                $all[$idx]['entity_id'] = $payload['entity_id'] ?? null;
                $all[$idx]['meta'] = $payload['meta'] ?? [];
                $all[$idx]['active'] = true;
                $all[$idx]['updated_at'] = $now;
                $all[$idx]['last_seen_at'] = $now;

                // Si vuelve a aparecer después de haber estado inactiva, reabre para todos.
                if (!$previousActive) {
                    $all[$idx]['read_by'] = [];
                    $all[$idx]['deleted_by'] = [];
                }

                $updated++;
            } else {
                $all[] = [
                    'id' => generateId('ntf'),
                    'type' => $payload['type'],
                    'severity' => $payload['severity'],
                    'title' => $payload['title'],
                    'message' => $payload['message'],
                    'url' => $payload['url'] ?? null,
                    'source' => $source,
                    'dedupe_key' => $dedupeKey,
                    'area_id' => $payload['area_id'] ?? null,
                    'entity_type' => $payload['entity_type'] ?? null,
                    'entity_id' => $payload['entity_id'] ?? null,
                    'meta' => $payload['meta'] ?? [],
                    'active' => true,
                    'read_by' => [],
                    'deleted_by' => [],
                    'created_at' => $now,
                    'updated_at' => $now,
                    'last_seen_at' => $now,
                    'expires_at' => null
                ];
                $this->sendEmailIfConfigured($all[array_key_last($all)]);
                $created++;
            }
        }

        foreach ($all as &$item) {
            if (($item['source'] ?? '') !== $source) {
                continue;
            }

            $dedupeKey = (string)($item['dedupe_key'] ?? '');
            if ($dedupeKey === '') {
                continue;
            }

            if (!isset($currentMap[$dedupeKey]) && (($item['active'] ?? true) === true)) {
                $item['active'] = false;
                $item['updated_at'] = $now;
                $deactivated++;
            }
        }

        $this->saveAll($all);

        return [
            'success' => true,
            'created' => $created,
            'updated' => $updated,
            'deactivated' => $deactivated
        ];
    }

    private function getAll(): array
    {
        return $this->jsonHandler->read($this->dataFile) ?? [];
    }

    private function saveAll(array $items): bool
    {
        return $this->jsonHandler->write($this->dataFile, array_values($items));
    }

    private function sendEmailIfConfigured(array $notification): void
    {
        $config = $this->tripConfigManager->getConfig();
        $enabled = (bool)($config['notifications_email_enabled'] ?? false);
        if (!$enabled) {
            return;
        }

        $endpoint = trim((string)($config['notifications_wp_postsmtp_endpoint'] ?? ''));
        $recipient = trim((string)($config['notifications_email_recipient'] ?? ''));
        if ($endpoint === '' || $recipient === '' || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $eventsRaw = (string)($config['notifications_email_events'] ?? 'maintenance_overdue_km');
        $allowedEvents = array_values(array_filter(array_map('trim', explode(',', $eventsRaw))));
        $type = (string)($notification['type'] ?? '');
        if (!in_array($type, $allowedEvents, true)) {
            return;
        }

        $token = trim((string)($config['notifications_wp_postsmtp_token'] ?? ''));

        $payload = [
            'to' => $recipient,
            'subject' => '[CarTracker] ' . ($notification['title'] ?? 'Notificación'),
            'message' => ($notification['message'] ?? '') . "\n\n" .
                'Tipo: ' . $type . "\n" .
                'Fecha: ' . ($notification['created_at'] ?? date('c')) . "\n" .
                (!empty($notification['url']) ? ('Enlace: ' . $notification['url']) : ''),
            'html' => null,
            'meta' => [
                'notification_id' => $notification['id'] ?? null,
                'source' => 'cartracker',
                'type' => $type,
                'severity' => $notification['severity'] ?? 'info'
            ]
        ];

        $this->dispatchEmailPayload($endpoint, $token, $payload);
    }

    /**
     * Enviar correo de prueba usando la configuración actual.
     */
    public function sendTestEmail(): array
    {
        $config = $this->tripConfigManager->getConfig();
        $enabled = (bool)($config['notifications_email_enabled'] ?? false);
        if (!$enabled) {
            return ['success' => false, 'message' => 'El envío por correo está deshabilitado en configuración'];
        }

        $endpoint = trim((string)($config['notifications_wp_postsmtp_endpoint'] ?? ''));
        if ($endpoint === '' || !filter_var($endpoint, FILTER_VALIDATE_URL)) {
            return ['success' => false, 'message' => 'Endpoint de WordPress/Post SMTP inválido'];
        }

        $recipient = trim((string)($config['notifications_email_recipient'] ?? ''));
        if ($recipient === '' || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Correo destinatario inválido'];
        }

        $token = trim((string)($config['notifications_wp_postsmtp_token'] ?? ''));
        $payload = [
            'to' => $recipient,
            'subject' => '[CarTracker] Prueba de envío Brevo/Post SMTP',
            'message' => 'Este es un correo de prueba enviado desde CarTracker. Si recibes este mensaje, la integración WordPress + Post SMTP + Brevo está funcionando correctamente.',
            'html' => '<p>Este es un correo de prueba enviado desde <strong>CarTracker</strong>.</p><p>Si recibes este mensaje, la integración <strong>WordPress + Post SMTP + Brevo</strong> está funcionando correctamente.</p>',
            'meta' => [
                'source' => 'cartracker_test',
                'timestamp' => date('c')
            ]
        ];

        return $this->dispatchEmailPayload($endpoint, $token, $payload);
    }

    private function dispatchEmailPayload(string $endpoint, string $token, array $payload): array
    {
        $config = $this->tripConfigManager->getConfig();
        $allowSelfSignedSsl = (bool)($config['notifications_allow_self_signed_ssl'] ?? false);

        $headers = ['Content-Type: application/json'];
        if ($token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }

        $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
        if ($body === false) {
            return ['success' => false, 'message' => 'No se pudo serializar el payload de correo'];
        }

        // Intento con cURL; fallback a stream context.
        if (function_exists('curl_init')) {
            $ch = curl_init($endpoint);
            if ($ch !== false) {
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
                curl_setopt($ch, CURLOPT_TIMEOUT, 8);
                if ($allowSelfSignedSsl) {
                    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
                }
                $response = curl_exec($ch);
                $errno = curl_errno($ch);
                $error = curl_error($ch);
                $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                if ($errno !== 0) {
                    if (stripos($error, 'self-signed certificate') !== false) {
                        return [
                            'success' => false,
                            'message' => 'Error de conexión cURL: certificado SSL autofirmado. Activa la opción "Permitir SSL autofirmado (solo local)" o usa HTTP en localhost.'
                        ];
                    }

                    return ['success' => false, 'message' => 'Error de conexión cURL: ' . $error];
                }

                if ($httpCode < 200 || $httpCode >= 300) {
                    return [
                        'success' => false,
                        'message' => 'El endpoint respondió con estado HTTP ' . $httpCode,
                        'response' => is_string($response) ? $response : null
                    ];
                }

                return [
                    'success' => true,
                    'message' => 'Correo enviado correctamente',
                    'response' => is_string($response) ? $response : null
                ];
            }
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $headers),
                'content' => $body,
                'timeout' => 8
            ],
            'ssl' => [
                'verify_peer' => !$allowSelfSignedSsl,
                'verify_peer_name' => !$allowSelfSignedSsl,
                'allow_self_signed' => $allowSelfSignedSsl
            ]
        ]);

        $response = @file_get_contents($endpoint, false, $context);
        if ($response === false) {
            return ['success' => false, 'message' => 'No se pudo conectar al endpoint de WordPress'];
        }

        return [
            'success' => true,
            'message' => 'Correo enviado correctamente',
            'response' => $response
        ];
    }
}
