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

    public function __construct()
    {
        $this->jsonHandler = new JsonHandler();
        $this->jsonHandler->createIfNotExists($this->dataFile);
    }

    /**
     * Sincroniza notificaciones de estado de vehículos/mantenimientos.
     * Se usa para evitar duplicados y desactivar alertas que ya no aplican.
     */
    public function syncVehicleNotifications(array $occupiedVehicles, array $dueAlerts, array $overdueAlerts, ?string $areaId = null): array
    {
        $source = 'system_vehicle_state';
        $currentMap = [];

        foreach ($overdueAlerts as $item) {
            $vehicleId = (string)($item['vehicle_id'] ?? '');
            if ($vehicleId === '') {
                continue;
            }

            $plate = trim((string)($item['plate'] ?? 'Sin placa'));
            $dueMax = $item['due_max'] ?? null;
            $currentMileage = (int)($item['current_mileage'] ?? 0);

            $key = 'maintenance_overdue:' . $vehicleId;
            $currentMap[$key] = [
                'type' => 'maintenance_overdue_km',
                'severity' => 'danger',
                'title' => 'Mantenimiento vencido por km',
                'message' => $plate . ': ' . number_format($currentMileage) . ' km' .
                    ($dueMax !== null ? ' (límite ' . number_format((int)$dueMax) . ' km)' : ''),
                'url' => BASE_URL . '/maintenances.php',
                'area_id' => $areaId,
                'entity_type' => 'vehicle',
                'entity_id' => $vehicleId,
                'meta' => [
                    'plate' => $plate,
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
            $dueMin = $item['due_min'] ?? null;
            $currentMileage = (int)($item['current_mileage'] ?? 0);

            $key = 'maintenance_due:' . $vehicleId;
            $currentMap[$key] = [
                'type' => 'maintenance_due_km',
                'severity' => 'warning',
                'title' => 'Próximo mantenimiento por km',
                'message' => $plate . ': ' . number_format($currentMileage) . ' km' .
                    ($dueMin !== null ? ' (desde ' . number_format((int)$dueMin) . ' km)' : ''),
                'url' => BASE_URL . '/maintenances.php',
                'area_id' => $areaId,
                'entity_type' => 'vehicle',
                'entity_id' => $vehicleId,
                'meta' => [
                    'plate' => $plate,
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
                'message' => $plate . ' está ' . $statusLabel,
                'url' => BASE_URL . '/vehicles.php?id=' . urlencode($vehicleId),
                'area_id' => $areaId,
                'entity_type' => 'vehicle',
                'entity_id' => $vehicleId,
                'meta' => [
                    'plate' => $plate,
                    'status' => $status,
                    'brand' => $vehicle['brand'] ?? null,
                    'model' => $vehicle['model'] ?? null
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
        $all = $this->getAll();
        $nowTs = time();

        $filtered = array_filter($all, function ($item) use ($userId, $onlyUnread, $nowTs) {
            if (($item['active'] ?? true) !== true) {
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

            if ($onlyUnread && $isRead) {
                return false;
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

        $filtered = array_slice($filtered, 0, max(1, $limit));

        return array_map(function ($item) use ($userId) {
            $readBy = $item['read_by'] ?? [];
            $item['is_read'] = in_array($userId, $readBy, true);
            return $item;
        }, $filtered);
    }

    public function countUnreadForUser(string $userId): int
    {
        return count($this->listForUser($userId, 1000, true));
    }

    public function markRead(string $notificationId, string $userId): array
    {
        return $this->updateUserListField($notificationId, $userId, 'read_by', 'Notificación marcada como leída');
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
}
