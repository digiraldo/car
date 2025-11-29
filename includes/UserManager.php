<?php
/**
 * UserManager - Clase para gestión de usuarios (CRUD)
 * 
 * Solo accesible por usuarios con rol Owner.
 * 
 * @package CarTracker
 * @version 1.0.0
 */

class UserManager
{
    /**
     * Instancia del manejador JSON
     */
    private JsonHandler $jsonHandler;

    /**
     * Archivo de usuarios
     */
    private string $usersFile = 'users';

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->jsonHandler = new JsonHandler();
    }

    /**
     * Obtiene todos los usuarios
     * 
     * @param bool $includeSensitive Incluir datos sensibles (default: false)
     * @return array Lista de usuarios
     */
    public function getAll(bool $includeSensitive = false): array
    {
        $users = $this->jsonHandler->read($this->usersFile);

        if (!$includeSensitive) {
            return array_map(function($user) {
                unset($user['password']);
                return $user;
            }, $users);
        }

        return $users;
    }

    /**
     * Obtiene un usuario por ID
     * 
     * @param string $id ID del usuario
     * @param bool $includeSensitive Incluir datos sensibles
     * @return array|null Usuario o null
     */
    public function getById(string $id, bool $includeSensitive = false): ?array
    {
        $user = $this->jsonHandler->findById($this->usersFile, $id);

        if ($user && !$includeSensitive) {
            unset($user['password']);
        }

        return $user;
    }

    /**
     * Obtiene un usuario por username
     * 
     * @param string $username Username del usuario
     * @return array|null Usuario o null
     */
    public function getByUsername(string $username): ?array
    {
        $users = $this->jsonHandler->findBy($this->usersFile, ['username' => strtolower($username)]);
        
        if (!empty($users)) {
            $user = $users[0];
            unset($user['password']);
            return $user;
        }

        return null;
    }

    /**
     * Crea un nuevo usuario
     * 
     * @param array $data Datos del usuario
     * @return array Resultado con 'success', 'message' y 'user'
     */
    public function create(array $data): array
    {
        // Validar campos requeridos
        $required = ['username', 'email', 'password', 'name', 'role'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                return [
                    'success' => false,
                    'message' => "El campo '{$field}' es requerido."
                ];
            }
        }

        // Normalizar datos
        $username = strtolower(trim($data['username']));
        $email = strtolower(trim($data['email']));

        // Validar formato de email
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [
                'success' => false,
                'message' => 'El email no es válido.'
            ];
        }

        // Validar username (solo letras, números y guiones bajos)
        if (!preg_match('/^[a-z0-9_]{3,30}$/', $username)) {
            return [
                'success' => false,
                'message' => 'El username debe tener entre 3 y 30 caracteres (letras, números y guiones bajos).'
            ];
        }

        // Validar rol
        $validRoles = array_keys(ROLES);
        if (!in_array($data['role'], $validRoles)) {
            return [
                'success' => false,
                'message' => 'El rol especificado no es válido.'
            ];
        }

        // Validar longitud de contraseña
        if (strlen($data['password']) < 6) {
            return [
                'success' => false,
                'message' => 'La contraseña debe tener al menos 6 caracteres.'
            ];
        }

        // Verificar que username no exista
        $users = $this->jsonHandler->read($this->usersFile);
        foreach ($users as $user) {
            if (strtolower($user['username']) === $username) {
                return [
                    'success' => false,
                    'message' => 'El username ya está en uso.'
                ];
            }
            if (strtolower($user['email']) === $email) {
                return [
                    'success' => false,
                    'message' => 'El email ya está en uso.'
                ];
            }
        }

        // Crear usuario
        $newUser = [
            'id' => $this->jsonHandler->generateId('usr_'),
            'username' => $username,
            'email' => $email,
            'password' => password_hash($data['password'], PASSWORD_DEFAULT),
            'name' => sanitize($data['name']),
            'role' => $data['role'],
            'status' => $data['status'] ?? 'active',
            'avatar' => null,
            'phone' => sanitize($data['phone'] ?? ''),
            'last_login' => null,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ];

        // Guardar usuario
        $success = $this->jsonHandler->append($this->usersFile, $newUser);

        if (!$success) {
            return [
                'success' => false,
                'message' => 'Error al crear el usuario.'
            ];
        }

        // Retornar sin la contraseña
        unset($newUser['password']);

        return [
            'success' => true,
            'message' => 'Usuario creado correctamente.',
            'user' => $newUser
        ];
    }

    /**
     * Actualiza un usuario existente
     * 
     * @param string $id ID del usuario
     * @param array $data Datos a actualizar
     * @return array Resultado de la operación
     */
    public function update(string $id, array $data): array
    {
        // Verificar que el usuario existe
        $user = $this->jsonHandler->findById($this->usersFile, $id);
        if (!$user) {
            return [
                'success' => false,
                'message' => 'Usuario no encontrado.'
            ];
        }

        // Preparar datos de actualización
        $updateData = [];

        // Actualizar nombre
        if (isset($data['name']) && !empty($data['name'])) {
            $updateData['name'] = sanitize($data['name']);
        }

        // Actualizar email
        if (isset($data['email']) && !empty($data['email'])) {
            $email = strtolower(trim($data['email']));
            
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return [
                    'success' => false,
                    'message' => 'El email no es válido.'
                ];
            }

            // Verificar que el email no esté en uso
            $users = $this->jsonHandler->read($this->usersFile);
            foreach ($users as $u) {
                if ($u['id'] !== $id && strtolower($u['email']) === $email) {
                    return [
                        'success' => false,
                        'message' => 'El email ya está en uso.'
                    ];
                }
            }

            $updateData['email'] = $email;
        }

        // Actualizar rol
        if (isset($data['role'])) {
            $validRoles = array_keys(ROLES);
            if (!in_array($data['role'], $validRoles)) {
                return [
                    'success' => false,
                    'message' => 'El rol especificado no es válido.'
                ];
            }
            $updateData['role'] = $data['role'];
        }

        // Actualizar estado
        if (isset($data['status'])) {
            if (!in_array($data['status'], ['active', 'inactive'])) {
                return [
                    'success' => false,
                    'message' => 'El estado especificado no es válido.'
                ];
            }
            $updateData['status'] = $data['status'];
        }

        // Actualizar teléfono
        if (isset($data['phone'])) {
            $updateData['phone'] = sanitize($data['phone']);
        }

        // Actualizar contraseña
        if (isset($data['password']) && !empty($data['password'])) {
            if (strlen($data['password']) < 6) {
                return [
                    'success' => false,
                    'message' => 'La contraseña debe tener al menos 6 caracteres.'
                ];
            }
            $updateData['password'] = password_hash($data['password'], PASSWORD_DEFAULT);
        }

        // Si no hay nada que actualizar
        if (empty($updateData)) {
            return [
                'success' => false,
                'message' => 'No hay datos para actualizar.'
            ];
        }

        // Realizar actualización
        $success = $this->jsonHandler->update($this->usersFile, $id, $updateData);

        if (!$success) {
            return [
                'success' => false,
                'message' => 'Error al actualizar el usuario.'
            ];
        }

        return [
            'success' => true,
            'message' => 'Usuario actualizado correctamente.'
        ];
    }

    /**
     * Elimina un usuario
     * 
     * @param string $id ID del usuario
     * @param string $currentUserId ID del usuario actual (para evitar auto-eliminación)
     * @return array Resultado de la operación
     */
    public function delete(string $id, string $currentUserId): array
    {
        // No permitir auto-eliminación
        if ($id === $currentUserId) {
            return [
                'success' => false,
                'message' => 'No puedes eliminar tu propia cuenta.'
            ];
        }

        // Verificar que el usuario existe
        $user = $this->jsonHandler->findById($this->usersFile, $id);
        if (!$user) {
            return [
                'success' => false,
                'message' => 'Usuario no encontrado.'
            ];
        }

        // Eliminar usuario
        $success = $this->jsonHandler->delete($this->usersFile, $id);

        if (!$success) {
            return [
                'success' => false,
                'message' => 'Error al eliminar el usuario.'
            ];
        }

        return [
            'success' => true,
            'message' => 'Usuario eliminado correctamente.'
        ];
    }

    /**
     * Cuenta el total de usuarios
     * 
     * @return int Total de usuarios
     */
    public function count(): int
    {
        return $this->jsonHandler->count($this->usersFile);
    }

    /**
     * Cuenta usuarios por rol
     * 
     * @return array Conteo por rol
     */
    public function countByRole(): array
    {
        $users = $this->jsonHandler->read($this->usersFile);
        $counts = [];

        foreach (array_keys(ROLES) as $role) {
            $counts[$role] = 0;
        }

        foreach ($users as $user) {
            if (isset($counts[$user['role']])) {
                $counts[$user['role']]++;
            }
        }

        return $counts;
    }

    /**
     * Busca usuarios por criterio
     * 
     * @param string $query Término de búsqueda
     * @return array Usuarios encontrados
     */
    public function search(string $query): array
    {
        $query = strtolower(trim($query));
        $users = $this->jsonHandler->read($this->usersFile);

        $results = array_filter($users, function($user) use ($query) {
            return str_contains(strtolower($user['name']), $query) ||
                   str_contains(strtolower($user['username']), $query) ||
                   str_contains(strtolower($user['email']), $query);
        });

        // Remover contraseñas
        return array_values(array_map(function($user) {
            unset($user['password']);
            return $user;
        }, $results));
    }
}
