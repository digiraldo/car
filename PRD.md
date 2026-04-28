# CarTracker - Sistema de Gestión Vehicular por Áreas

Sistema de gestión vehicular con control de acceso por roles (RBAC) y áreas organizacionales. Cada área tiene sus propios vehículos, usuarios administradores y editores, permitiendo una gestión descentralizada y segura.

---

## Especificaciones Técnicas Globales

### Stack Tecnológico
| Componente | Tecnología | Versión |
|------------|------------|---------|
| Backend | PHP | 8.0+ |
| Frontend CSS | Bootstrap | 5.3 |
| Iconos | Bootstrap Icons + Font Awesome | 1.11+ / 6.x |
| Tablas | DataTables | 1.13.7 |
| Gráficas | Chart.js | 4.4+ |
| Almacenamiento | JSON Files | - |
| Servidor Local | Laragon/XAMPP | - |

### Estructura de Carpetas
```
car/
├── api/                    # Endpoints AJAX (JSON responses)
│   ├── areas.php
│   ├── session.php         # ← NUEVO: Gestión de sesión (área/vehículo)
│   ├── rentals.php
│   ├── vehicles.php
│   ├── maintenances.php
│   └── users.php
├── assets/
│   ├── css/
│   │   └── style.css       # Estilos personalizados + variables CSS
│   └── js/
│       └── app.js          # Funciones globales JS
├── data/                   # Archivos JSON (protegido con .htaccess)
│   ├── .htaccess           # deny from all
│   ├── areas.json          # ← NUEVO: Áreas organizacionales
│   ├── users.json
│   ├── vehicles.json
│   ├── rentals.json
│   ├── maintenances.json
│   └── settings.json
├── includes/               # Clases PHP
│   ├── JsonHandler.php
│   ├── AuthManager.php
│   ├── AreaManager.php     # ← NUEVO
│   ├── VehicleManager.php
│   ├── RentalManager.php
│   ├── MaintenanceManager.php
│   ├── ReportManager.php
│   └── Middleware.php      # ← RBAC Middleware
├── uploads/                # Imágenes subidas
│   ├── areas/              # ← NUEVO: Logos de áreas
│   ├── vehicles/
│   └── profiles/           # ← Fotos de perfil
├── views/
│   └── layout/
│       ├── header.php      # Incluye sidebar y navbar
│       └── footer.php      # Scripts y cierre HTML
├── config.php              # Configuración global + autoload
├── favicon.ico             # ← NUEVO: Icono del sitio
├── dashboard.php
├── vehicles.php
├── rentals.php
├── maintenances.php
├── reports.php
├── settings.php
├── users.php
├── areas.php               # ← NUEVO: Gestión de áreas
├── select-area.php         # ← NUEVO: Selección de área post-login
├── login.php
├── logout.php
└── PRD.md
```

---

## Fase 0: Setup Inicial - Creación del Usuario Owner

### 0.1 Detección de Primera Ejecución

Al abrir la aplicación por primera vez (cuando no existen usuarios en `users.json` o el archivo está vacío), el sistema debe:

1. Detectar que no hay usuarios registrados
2. Redirigir automáticamente a una página de setup o mostrar un modal
3. Solicitar la creación del usuario **Owner** (super administrador)
4. Una vez creado, permitir el login normal

### 0.2 Flujo de Setup Inicial

```
┌─────────────────────────────────────────────────────────────┐
│                    PRIMERA EJECUCIÓN                        │
├─────────────────────────────────────────────────────────────┤
│  1. Usuario accede a login.php                              │
│  2. Sistema verifica si hay usuarios en users.json          │
│  3. Si NO hay usuarios:                                     │
│     → Mostrar modal "Configuración Inicial"                 │
│     → Solicitar datos del Owner                             │
│  4. Si SÍ hay usuarios:                                     │
│     → Mostrar formulario de login normal                    │
└─────────────────────────────────────────────────────────────┘
```

### 0.3 Implementación en login.php

```php
<?php
/**
 * login.php - Con detección de setup inicial
 */
require_once __DIR__ . '/config.php';

// Verificar si hay usuarios registrados
$authManager = new AuthManager();
$hasUsers = $authManager->hasUsers();

// Procesar creación de Owner (setup inicial)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'setup') {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $setupError = 'Token de seguridad inválido';
    } else {
        // Validar datos
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        $fullName = trim($_POST['full_name'] ?? '');
        
        $errors = [];
        
        if (empty($username) || strlen($username) < 3) {
            $errors[] = 'El nombre de usuario debe tener al menos 3 caracteres';
        }
        
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Email inválido';
        }
        
        if (empty($password) || strlen($password) < 6) {
            $errors[] = 'La contraseña debe tener al menos 6 caracteres';
        }
        
        if ($password !== $confirmPassword) {
            $errors[] = 'Las contraseñas no coinciden';
        }
        
        // Procesar imagen de perfil si se subió
        $profileImagePath = null;
        if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
            $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $maxSize = 2 * 1024 * 1024; // 2MB
            
            $fileType = mime_content_type($_FILES['profile_image']['tmp_name']);
            $fileSize = $_FILES['profile_image']['size'];
            
            if (!in_array($fileType, $allowedTypes)) {
                $errors[] = 'Tipo de imagen no permitido. Usa JPG, PNG, GIF o WebP';
            } elseif ($fileSize > $maxSize) {
                $errors[] = 'La imagen no debe superar 2MB';
            } else {
                $uploadDir = ROOT_PATH . '/uploads/profiles/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                
                $extension = strtolower(pathinfo($_FILES['profile_image']['name'], PATHINFO_EXTENSION));
                $tempFilename = 'owner_' . uniqid() . '.' . $extension;
                $destination = $uploadDir . $tempFilename;
                
                if (move_uploaded_file($_FILES['profile_image']['tmp_name'], $destination)) {
                    $profileImagePath = 'uploads/profiles/' . $tempFilename;
                }
            }
        }
        
        if (empty($errors)) {
            // Crear usuario Owner con imagen de perfil
            $result = $authManager->createOwner([
                'username' => $username,
                'email' => $email,
                'password' => $password,
                'full_name' => $fullName,
                'profile_image' => $profileImagePath
            ]);
            
            if ($result['success']) {
                // Renombrar imagen con el ID del usuario
                if ($profileImagePath && isset($result['user']['id'])) {
                    $userId = $result['user']['id'];
                    $extension = pathinfo($profileImagePath, PATHINFO_EXTENSION);
                    $newFilename = $userId . '.' . $extension;
                    $newPath = ROOT_PATH . '/uploads/profiles/' . $newFilename;
                    $oldPath = ROOT_PATH . '/' . $profileImagePath;
                    
                    if (rename($oldPath, $newPath)) {
                        $authManager->updateUser($userId, ['profile_image' => 'uploads/profiles/' . $newFilename]);
                    }
                }
                
                setFlashMessage('success', '¡Usuario Owner creado exitosamente! Ahora puedes iniciar sesión.');
                header('Location: ' . BASE_URL . '/login.php');
                exit;
            } else {
                $setupError = $result['message'];
            }
        } else {
            $setupError = implode('<br>', $errors);
        }
    }
}

// ... resto del código de login
?>
```

### 0.4 Modal de Setup Inicial (HTML)

```html
<!-- Modal Setup Inicial - Se muestra cuando no hay usuarios -->
<?php if (!$hasUsers): ?>
<div class="modal fade" id="setupModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">
                    <i class="bi bi-gear-fill me-2"></i>Configuración Inicial
                </h5>
            </div>
            <form method="POST" action="" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                <input type="hidden" name="action" value="setup">
                
                <div class="modal-body">
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle me-2"></i>
                        <strong>¡Bienvenido a CarTracker!</strong><br>
                        No se encontraron usuarios. Crea el usuario administrador principal (Owner) para comenzar.
                    </div>
                    
                    <?php if (isset($setupError)): ?>
                    <div class="alert alert-danger">
                        <i class="bi bi-exclamation-triangle me-2"></i><?= $setupError ?>
                    </div>
                    <?php endif; ?>
                    
                    <div class="row">
                        <!-- Columna izquierda: Imagen de perfil -->
                        <div class="col-md-4 text-center mb-3">
                            <label class="form-label d-block">Imagen de Perfil</label>
                            <div class="profile-image-upload">
                                <div class="profile-preview-container mb-2">
                                    <div id="profilePreview" class="profile-preview">
                                        <i class="bi bi-person-fill"></i>
                                    </div>
                                </div>
                                <input type="file" class="d-none" id="setup_profile_image" name="profile_image" 
                                       accept="image/jpeg,image/png,image/gif,image/webp">
                                <button type="button" class="btn btn-outline-primary btn-sm" 
                                        onclick="document.getElementById('setup_profile_image').click()">
                                    <i class="bi bi-camera me-1"></i>Seleccionar
                                </button>
                                <button type="button" class="btn btn-outline-danger btn-sm d-none" 
                                        id="removeImageBtn" onclick="removeProfileImage()">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </div>
                            <small class="text-muted d-block mt-1">JPG, PNG, GIF o WebP. Máx 2MB</small>
                        </div>
                        
                        <!-- Columna derecha: Datos del usuario -->
                        <div class="col-md-8">
                            <div class="mb-3">
                                <label for="full_name" class="form-label">Nombre Completo</label>
                                <input type="text" class="form-control" id="full_name" name="full_name" 
                                       value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>"
                                       placeholder="Ej: Juan Pérez">
                            </div>
                            
                            <div class="mb-3">
                                <label for="username" class="form-label">Nombre de Usuario <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="username" name="username" required
                                       value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                                       placeholder="Ej: admin" minlength="3">
                                <small class="text-muted">Mínimo 3 caracteres, sin espacios</small>
                            </div>
                            
                            <div class="mb-3">
                                <label for="email" class="form-label">Email <span class="text-danger">*</span></label>
                                <input type="email" class="form-control" id="email" name="email" required
                                       value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                                       placeholder="admin@example.com">
                            </div>
                            
                            <div class="mb-3">
                                <label for="password" class="form-label">Contraseña <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="password" class="form-control" id="password" name="password" required
                                           placeholder="Mínimo 6 caracteres" minlength="6">
                                    <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('password')">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label for="confirm_password" class="form-label">Confirmar Contraseña <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="password" class="form-control" id="confirm_password" name="confirm_password" required
                                           placeholder="Repite la contraseña">
                                    <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('confirm_password')">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-person-plus me-2"></i>Crear Usuario Owner
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
/* Estilos para el preview de imagen de perfil */
.profile-preview {
    width: 120px;
    height: 120px;
    border-radius: 50%;
    background: linear-gradient(135deg, #667eea, #764ba2);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 3rem;
    overflow: hidden;
    border: 4px solid #e9ecef;
    margin: 0 auto;
}

.profile-preview img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}
</style>

<script>
// Mostrar modal automáticamente
document.addEventListener('DOMContentLoaded', function() {
    const setupModal = new bootstrap.Modal(document.getElementById('setupModal'));
    setupModal.show();
});

function togglePassword(inputId) {
    const input = document.getElementById(inputId);
    input.type = input.type === 'password' ? 'text' : 'password';
}

// Preview de imagen de perfil
document.getElementById('setup_profile_image')?.addEventListener('change', function(e) {
    const file = e.target.files[0];
    const preview = document.getElementById('profilePreview');
    const removeBtn = document.getElementById('removeImageBtn');
    
    if (file) {
        const allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (!allowedTypes.includes(file.type)) {
            alert('Tipo de archivo no permitido');
            this.value = '';
            return;
        }
        
        if (file.size > 2 * 1024 * 1024) {
            alert('La imagen no debe superar 2MB');
            this.value = '';
            return;
        }
        
        const reader = new FileReader();
        reader.onload = function(e) {
            preview.innerHTML = '<img src="' + e.target.result + '" alt="Preview">';
            removeBtn.classList.remove('d-none');
        };
        reader.readAsDataURL(file);
    }
});

function removeProfileImage() {
    const input = document.getElementById('setup_profile_image');
    const preview = document.getElementById('profilePreview');
    const removeBtn = document.getElementById('removeImageBtn');
    
    input.value = '';
    preview.innerHTML = '<i class="bi bi-person-fill"></i>';
    removeBtn.classList.add('d-none');
}
</script>
<?php endif; ?>
```

### 0.5 Método en AuthManager para Setup

```php
<?php
/**
 * AuthManager.php - Métodos para setup inicial
 */
class AuthManager
{
    // ... otros métodos ...
    
    /**
     * Verificar si hay usuarios registrados
     */
    public function hasUsers(): bool
    {
        $users = $this->jsonHandler->read($this->dataFile) ?: [];
        return !empty($users);
    }
    
    /**
     * Crear el usuario Owner inicial (solo si no hay usuarios)
     */
    public function createOwner(array $data): array
    {
        // Verificar que no existan usuarios
        if ($this->hasUsers()) {
            return ['success' => false, 'message' => 'Ya existe un usuario Owner'];
        }
        
        // Validar datos requeridos
        if (empty($data['username']) || empty($data['email']) || empty($data['password'])) {
            return ['success' => false, 'message' => 'Datos incompletos'];
        }
        
        $newUser = [
            'id' => 'user_' . substr(uniqid(), -6),
            'username' => strtolower(trim($data['username'])),
            'email' => strtolower(trim($data['email'])),
            'password' => password_hash($data['password'], PASSWORD_DEFAULT),
            'role' => 'owner',  // ← Siempre Owner para el primer usuario
            'full_name' => trim($data['full_name'] ?? ''),
            'phone' => '',
            'profile_image' => $data['profile_image'] ?? null,  // ← Imagen de perfil
            'active' => true,
            'created_at' => date('c'),
            'last_login' => null
        ];
        
        // Guardar
        if ($this->jsonHandler->write($this->dataFile, [$newUser])) {
            return [
                'success' => true, 
                'message' => 'Usuario Owner creado exitosamente',
                'user' => $newUser
            ];
        }
        
        return ['success' => false, 'message' => 'Error al guardar el usuario'];
    }
}
```

### 0.6 Protección de Seguridad

- El modal de setup **solo aparece** si `users.json` está vacío o no existe
- Una vez creado el Owner, el modal nunca vuelve a aparecer
- El método `createOwner()` verifica doblemente que no existan usuarios
- El primer usuario **siempre** tiene rol `owner` (no se puede cambiar)

---

## Fase 1: Sistema RBAC Middleware por Áreas

### 1.1 Concepto de Áreas Organizacionales

Cada **Área** representa una unidad organizacional independiente con:
- Sus propios vehículos asignados
- Usuarios administradores (pueden gestionar todo en el área)
- Usuarios editores (pueden registrar salidas/mantenimientos)
- Color distintivo para identificación visual
- **Logo personalizado** (opcional) que reemplaza el icono predeterminado
- **URL/Página web** (opcional) para enlace externo de la organización

### 1.2 Estructura areas.json
```json
[
    {
        "id": "682c2695244f3",
        "name": "Hadime Raíces",
        "description": "La experiencia de HADIME es una oportunidad única...",
        "admins": ["user_c452f2", "user_b72680", "user_96a2b6"],
        "editors": ["user_c649aa"],
        "color": "#860223",
        "logo": "uploads/areas/682c2695244f3.png",
        "website": "https://hadime.org/raices",
        "vehicles": ["vehicle_abc123", "vehicle_def456"],
        "created_at": "2024-01-01T00:00:00",
        "updated_at": "2024-01-01T00:00:00",
        "active": true
    }
]
```

### 1.2.1 Campos del Área

| Campo | Tipo | Requerido | Descripción |
|-------|------|-----------|-------------|
| `id` | string | Sí | Identificador único del área |
| `name` | string | Sí | Nombre del área (único) |
| `description` | string | No | Descripción detallada del área |
| `admins` | array | No | IDs de usuarios administradores |
| `editors` | array | No | IDs de usuarios editores |
| `color` | string | Sí | Color hexadecimal para identificación visual |
| `logo` | string | No | Ruta a la imagen del logo (reemplaza icono predeterminado) |
| `website` | string | No | URL de la página web de la organización |
| `vehicles` | array | No | IDs de vehículos asignados al área |
| `created_at` | string | Sí | Fecha de creación (ISO 8601) |
| `updated_at` | string | Sí | Fecha de última actualización (ISO 8601) |
| `active` | boolean | Sí | Estado del área (activo/inactivo) |

### 1.2.2 Logo del Área

El logo permite personalizar la identidad visual de cada área:

- **Formatos permitidos**: JPG, PNG, GIF, WebP, SVG
- **Tamaño máximo**: 2MB
- **Dimensiones recomendadas**: 200x200 píxeles (cuadrado o circular)
- **Ubicación de almacenamiento**: `uploads/areas/`
- **Nomenclatura**: `{area_id}.{extension}` (ej: `682c2695244f3.png`)

**Comportamiento en la UI:**
- Si el área tiene logo → Se muestra la imagen del logo
- Si el área NO tiene logo → Se muestra el icono predeterminado (`bi-building`) con el color del área

```php
// Ejemplo de visualización en PHP
<?php if ($area['logo'] && file_exists(ROOT_PATH . '/' . $area['logo'])): ?>
    <img src="<?= BASE_URL ?>/<?= $area['logo'] ?>" 
         alt="<?= htmlspecialchars($area['name']) ?>" 
         class="area-logo rounded-circle"
         width="60" height="60"
         style="object-fit: cover;">
<?php else: ?>
    <div class="area-icon rounded-circle d-flex align-items-center justify-content-center"
         style="width: 60px; height: 60px; background-color: <?= $area['color'] ?>; color: white;">
        <i class="bi bi-building fs-4"></i>
    </div>
<?php endif; ?>
```

### 1.2.3 URL/Página Web del Área

Permite asociar un enlace externo a cada área:

- **Formato**: URL válida (http:// o https://)
- **Uso**: Enlace a la página web oficial de la organización/ministerio
- **Visualización**: Botón o ícono de enlace externo en la tarjeta del área

```html
<!-- Ejemplo de visualización -->
<?php if (!empty($area['website'])): ?>
<a href="<?= htmlspecialchars($area['website']) ?>" 
   target="_blank" 
   class="btn btn-outline-primary btn-sm"
   title="Visitar sitio web">
    <i class="bi bi-globe me-1"></i>Sitio Web
</a>
<?php endif; ?>
```

### 1.2.4 Modal de Creación/Edición de Área

El modal para crear o editar áreas incluye los siguientes elementos con **preview en tiempo real**:

#### Campos del formulario:
| Campo | Tipo | Requerido | Descripción |
|-------|------|-----------|-------------|
| Nombre | text | Sí | Nombre del área (único) |
| Descripción | textarea | No | Descripción detallada |
| Color | color picker | Sí | Selector visual de color con preview |
| Logo | file input | No | Imagen para reemplazar icono |
| Sitio Web | url | No | URL de la página web |

#### Selector de Color con Preview en Tiempo Real

El selector de color permite elegir el color identificativo del área y muestra una vista previa instantánea:

```html
<!-- Modal de Crear/Editar Área -->
<div class="modal fade" id="areaModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="areaModalTitle">
                    <i class="bi bi-building-add me-2"></i>Nueva Área
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="areaForm" method="POST" enctype="multipart/form-data">
                <div class="modal-body">
                    <div class="row">
                        <!-- Columna izquierda: Preview en tiempo real -->
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Vista Previa</label>
                            <div class="area-preview-card card border-0 shadow-sm">
                                <div class="area-preview-header text-center text-white p-4" 
                                     id="previewHeader" 
                                     style="background-color: #667eea; border-radius: 0.5rem 0.5rem 0 0;">
                                    <!-- Logo o Icono -->
                                    <div id="previewLogo">
                                        <i class="bi bi-building fs-1 mb-2 d-block"></i>
                                    </div>
                                    <h6 class="mb-0" id="previewName">Nombre del Área</h6>
                                </div>
                                <div class="card-body p-3">
                                    <p class="text-muted small mb-2" id="previewDescription">
                                        Descripción del área...
                                    </p>
                                    <div class="d-flex justify-content-between small text-muted">
                                        <span><i class="bi bi-car-front me-1"></i>0 vehículos</span>
                                        <span id="previewWebsite" class="d-none">
                                            <i class="bi bi-globe text-primary"></i>
                                        </span>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Paleta de colores sugeridos -->
                            <label class="form-label mt-3">Colores Sugeridos</label>
                            <div class="color-palette d-flex flex-wrap gap-2">
                                <button type="button" class="color-swatch" data-color="#667eea" 
                                        style="background: #667eea;" title="Púrpura"></button>
                                <button type="button" class="color-swatch" data-color="#ee3a36" 
                                        style="background: #ee3a36;" title="Rojo"></button>
                                <button type="button" class="color-swatch" data-color="#860223" 
                                        style="background: #860223;" title="Granate"></button>
                                <button type="button" class="color-swatch" data-color="#00431e" 
                                        style="background: #00431e;" title="Verde Oscuro"></button>
                                <button type="button" class="color-swatch" data-color="#28a745" 
                                        style="background: #28a745;" title="Verde"></button>
                                <button type="button" class="color-swatch" data-color="#f0e600" 
                                        style="background: #f0e600;" title="Amarillo"></button>
                                <button type="button" class="color-swatch" data-color="#fd7e14" 
                                        style="background: #fd7e14;" title="Naranja"></button>
                                <button type="button" class="color-swatch" data-color="#002b53" 
                                        style="background: #002b53;" title="Azul Marino"></button>
                                <button type="button" class="color-swatch" data-color="#0d6efd" 
                                        style="background: #0d6efd;" title="Azul"></button>
                                <button type="button" class="color-swatch" data-color="#492613" 
                                        style="background: #492613;" title="Marrón"></button>
                                <button type="button" class="color-swatch" data-color="#620952" 
                                        style="background: #620952;" title="Púrpura Oscuro"></button>
                                <button type="button" class="color-swatch" data-color="#474747" 
                                        style="background: #474747;" title="Gris"></button>
                            </div>
                        </div>
                        
                        <!-- Columna derecha: Campos del formulario -->
                        <div class="col-md-8">
                            <!-- Nombre -->
                            <div class="mb-3">
                                <label for="areaName" class="form-label">
                                    Nombre del Área <span class="text-danger">*</span>
                                </label>
                                <input type="text" class="form-control" id="areaName" name="name" 
                                       required maxlength="100" placeholder="Ej: Hadime Raíces">
                            </div>
                            
                            <!-- Descripción -->
                            <div class="mb-3">
                                <label for="areaDescription" class="form-label">Descripción</label>
                                <textarea class="form-control" id="areaDescription" name="description" 
                                          rows="3" maxlength="500" 
                                          placeholder="Descripción breve del área..."></textarea>
                            </div>
                            
                            <!-- Color -->
                            <div class="mb-3">
                                <label for="areaColor" class="form-label">
                                    Color Identificativo <span class="text-danger">*</span>
                                </label>
                                <div class="input-group">
                                    <input type="color" class="form-control form-control-color" 
                                           id="areaColor" name="color" value="#667eea" 
                                           title="Seleccionar color">
                                    <input type="text" class="form-control" id="areaColorHex" 
                                           value="#667eea" pattern="^#[0-9A-Fa-f]{6}$" 
                                           maxlength="7" style="max-width: 100px;">
                                </div>
                                <small class="text-muted">
                                    Haz clic en el cuadro de color o usa la paleta sugerida
                                </small>
                            </div>
                            
                            <!-- Logo -->
                            <div class="mb-3">
                                <label for="areaLogo" class="form-label">Logo (opcional)</label>
                                <input type="file" class="form-control" id="areaLogo" name="logo" 
                                       accept="image/jpeg,image/png,image/gif,image/webp,image/svg+xml">
                                <small class="text-muted">
                                    JPG, PNG, GIF, WebP o SVG. Máx 2MB. Recomendado: 200x200px
                                </small>
                            </div>
                            
                            <!-- Sitio Web -->
                            <div class="mb-3">
                                <label for="areaWebsite" class="form-label">Sitio Web (opcional)</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-globe"></i></span>
                                    <input type="url" class="form-control" id="areaWebsite" name="website" 
                                           placeholder="https://ejemplo.org">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg me-1"></i>Guardar Área
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
/* Estilos para el selector de color */
.color-swatch {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    border: 2px solid transparent;
    cursor: pointer;
    transition: transform 0.2s, border-color 0.2s;
}

.color-swatch:hover {
    transform: scale(1.15);
}

.color-swatch.active {
    border-color: #212529;
    box-shadow: 0 0 0 2px white, 0 0 0 4px #212529;
}

.form-control-color {
    width: 50px;
    padding: 0.25rem;
}

.area-preview-card {
    transition: all 0.3s ease;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const nameInput = document.getElementById('areaName');
    const descInput = document.getElementById('areaDescription');
    const colorInput = document.getElementById('areaColor');
    const colorHexInput = document.getElementById('areaColorHex');
    const logoInput = document.getElementById('areaLogo');
    const websiteInput = document.getElementById('areaWebsite');
    const previewHeader = document.getElementById('previewHeader');
    const previewName = document.getElementById('previewName');
    const previewDescription = document.getElementById('previewDescription');
    const previewLogo = document.getElementById('previewLogo');
    const previewWebsite = document.getElementById('previewWebsite');
    const colorSwatches = document.querySelectorAll('.color-swatch');
    
    // Actualizar preview del nombre
    nameInput?.addEventListener('input', function() {
        previewName.textContent = this.value || 'Nombre del Área';
    });
    
    // Actualizar preview de la descripción
    descInput?.addEventListener('input', function() {
        previewDescription.textContent = this.value || 'Descripción del área...';
    });
    
    // Actualizar preview del color (desde color picker)
    colorInput?.addEventListener('input', function() {
        const color = this.value;
        previewHeader.style.backgroundColor = color;
        colorHexInput.value = color;
        updateActiveColorSwatch(color);
    });
    
    // Actualizar preview del color (desde input hex)
    colorHexInput?.addEventListener('input', function() {
        let color = this.value;
        if (/^#[0-9A-Fa-f]{6}$/.test(color)) {
            previewHeader.style.backgroundColor = color;
            colorInput.value = color;
            updateActiveColorSwatch(color);
        }
    });
    
    // Selección desde paleta de colores sugeridos
    colorSwatches.forEach(swatch => {
        swatch.addEventListener('click', function() {
            const color = this.dataset.color;
            colorInput.value = color;
            colorHexInput.value = color;
            previewHeader.style.backgroundColor = color;
            updateActiveColorSwatch(color);
        });
    });
    
    // Actualizar swatch activo
    function updateActiveColorSwatch(color) {
        colorSwatches.forEach(s => s.classList.remove('active'));
        const activeSwatch = document.querySelector(`.color-swatch[data-color="${color}"]`);
        if (activeSwatch) activeSwatch.classList.add('active');
    }
    
    // Preview del logo
    logoInput?.addEventListener('change', function(e) {
        const file = e.target.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = function(e) {
                previewLogo.innerHTML = `
                    <img src="${e.target.result}" 
                         class="rounded-circle mb-2" 
                         width="60" height="60" 
                         style="object-fit: cover; border: 3px solid rgba(255,255,255,0.3);">
                `;
            };
            reader.readAsDataURL(file);
        } else {
            previewLogo.innerHTML = '<i class="bi bi-building fs-1 mb-2 d-block"></i>';
        }
    });
    
    // Preview del sitio web
    websiteInput?.addEventListener('input', function() {
        if (this.value.trim()) {
            previewWebsite.classList.remove('d-none');
        } else {
            previewWebsite.classList.add('d-none');
        }
    });
});
</script>
```

### 1.3 Roles del Sistema

| Rol | Descripción | Alcance |
|-----|-------------|---------|
| **Owner** | Super administrador | Acceso total a todas las áreas y configuración del sistema |
| **Admin** | Administrador de área | Gestión completa de vehículos/rentas/mantenimientos en sus áreas asignadas |
| **Editor** | Editor de área | Registrar salidas y mantenimientos en sus áreas asignadas |

### 1.4 Middleware RBAC - Implementación

```php
<?php
/**
 * Middleware.php - Sistema RBAC por Áreas
 */
class Middleware
{
    /**
     * Verificar si el usuario está autenticado
     */
    public static function requireAuth(): void
    {
        if (!isset($_SESSION['user_id'])) {
            header('Location: ' . BASE_URL . '/login.php');
            exit;
        }
    }
    
    /**
     * Verificar si el usuario tiene uno de los roles especificados
     * @param array|string $roles Rol o array de roles permitidos
     */
    public static function requireRole(array|string $roles): void
    {
        self::requireAuth();
        
        $roles = is_array($roles) ? $roles : [$roles];
        $userRole = $_SESSION['user_role'] ?? '';
        
        if (!in_array($userRole, $roles)) {
            http_response_code(403);
            setFlashMessage('error', 'No tienes permisos para acceder a esta sección');
            header('Location: ' . BASE_URL . '/dashboard.php');
            exit;
        }
    }
    
    /**
     * Verificar si el usuario tiene acceso a un área específica
     * @param string $areaId ID del área
     * @param string $requiredRole Rol mínimo requerido ('admin' o 'editor')
     */
    public static function requireAreaAccess(string $areaId, string $requiredRole = 'editor'): bool
    {
        self::requireAuth();
        
        $userId = $_SESSION['user_id'];
        $userRole = $_SESSION['user_role'];
        
        // Owner tiene acceso a todo
        if ($userRole === 'owner') {
            return true;
        }
        
        $areaManager = new AreaManager();
        $area = $areaManager->getById($areaId);
        
        if (!$area) {
            return false;
        }
        
        // Verificar si es admin del área
        if (in_array($userId, $area['admins'] ?? [])) {
            return true;
        }
        
        // Verificar si es editor del área (solo si el rol requerido es editor)
        if ($requiredRole === 'editor' && in_array($userId, $area['editors'] ?? [])) {
            return true;
        }
        
        return false;
    }
    
    /**
     * Verificar si el usuario tiene acceso a un vehículo específico
     * @param string $vehicleId ID del vehículo
     * @param string $requiredRole Rol mínimo requerido
     */
    public static function requireVehicleAccess(string $vehicleId, string $requiredRole = 'editor'): bool
    {
        self::requireAuth();
        
        $userRole = $_SESSION['user_role'];
        
        // Owner tiene acceso a todo
        if ($userRole === 'owner') {
            return true;
        }
        
        // Buscar en qué área está el vehículo
        $areaManager = new AreaManager();
        $area = $areaManager->getAreaByVehicle($vehicleId);
        
        if (!$area) {
            return false;
        }
        
        return self::requireAreaAccess($area['id'], $requiredRole);
    }
    
    /**
     * Obtener todas las áreas a las que el usuario tiene acceso
     * @param string $requiredRole Rol mínimo requerido
     * @return array Lista de áreas accesibles
     */
    public static function getUserAreas(string $requiredRole = 'editor'): array
    {
        if (!isset($_SESSION['user_id'])) {
            return [];
        }
        
        $userId = $_SESSION['user_id'];
        $userRole = $_SESSION['user_role'];
        
        $areaManager = new AreaManager();
        $allAreas = $areaManager->getAll();
        
        // Owner ve todas las áreas
        if ($userRole === 'owner') {
            return $allAreas;
        }
        
        $accessibleAreas = [];
        
        foreach ($allAreas as $area) {
            // Es admin del área
            if (in_array($userId, $area['admins'] ?? [])) {
                $accessibleAreas[] = $area;
                continue;
            }
            
            // Es editor del área (si solo se requiere rol editor)
            if ($requiredRole === 'editor' && in_array($userId, $area['editors'] ?? [])) {
                $accessibleAreas[] = $area;
            }
        }
        
        return $accessibleAreas;
    }
    
    /**
     * Obtener todos los vehículos a los que el usuario tiene acceso
     * @return array Lista de IDs de vehículos accesibles
     */
    public static function getUserVehicleIds(): array
    {
        $areas = self::getUserAreas();
        $vehicleIds = [];
        
        foreach ($areas as $area) {
            $vehicleIds = array_merge($vehicleIds, $area['vehicles'] ?? []);
        }
        
        return array_unique($vehicleIds);
    }
    
    /**
     * Verificar CSRF token
     */
    public static function requireCsrf(): void
    {
        $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        
        if (!validateCsrfToken($token)) {
            http_response_code(403);
            if (self::isAjaxRequest()) {
                jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
            }
            die('Token CSRF inválido');
        }
    }
    
    /**
     * Middleware para APIs - requiere autenticación
     */
    public static function apiRequireAuth(): void
    {
        if (!isset($_SESSION['user_id'])) {
            jsonResponse(['success' => false, 'message' => 'No autenticado'], 401);
        }
    }
    
    /**
     * Verificar si es una petición AJAX
     */
    private static function isAjaxRequest(): bool
    {
        return !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
               strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    }
}
```

### 1.5 Matriz de Permisos por Rol

| Permiso | Owner | Admin (en su área) | Editor (en su área) |
|---------|-------|--------------------|--------------------|
| Ver Dashboard | ✅ | ✅ (filtrado) | ✅ (filtrado) |
| Gestionar Áreas | ✅ | ❌ | ❌ |
| Crear Usuarios | ✅ | ❌ | ❌ |
| Asignar usuarios a áreas | ✅ | ✅ | ❌ |
| Ver Vehículos del área | ✅ | ✅ | ✅ |
| Crear/Editar Vehículos | ✅ | ✅ | ❌ |
| Eliminar Vehículos | ✅ | ✅ | ❌ |
| Registrar Salidas | ✅ | ✅ | ✅ |
| Check-in Retornos | ✅ | ✅ | ✅ |
| Registrar Mantenimientos | ✅ | ✅ | ✅ |
| Completar Mantenimientos | ✅ | ✅ | ❌ |
| Ver Reportes | ✅ | ✅ (filtrado) | ❌ |
| Configuración Sistema | ✅ | ❌ | ❌ |
| Backups | ✅ | ❌ | ❌ |

---

## Fase 2: Sistema de Autenticación con Imagen de Perfil

### 2.1 Estructura users.json
```json
[
    {
        "id": "user_c452f2",
        "username": "admin",
        "email": "admin@example.com",
        "password": "$2y$10$...",
        "role": "owner",
        "full_name": "Administrador Principal",
        "phone": "+52 555 123 4567",
        "profile_image": "uploads/profiles/user_c452f2.jpg",
        "active": true,
        "created_at": "2024-01-01T00:00:00",
        "last_login": "2024-11-30T10:30:00"
    },
    {
        "id": "user_b72680",
        "username": "juan",
        "email": "juan@example.com",
        "password": "$2y$10$...",
        "role": "admin",
        "full_name": "Juan Pérez",
        "phone": "+52 555 987 6543",
        "profile_image": null,
        "active": true,
        "created_at": "2024-01-15T00:00:00",
        "last_login": "2024-11-29T08:00:00"
    }
]
```

### 2.2 Gestión de Imagen de Perfil

**Subida de imagen al crear/editar usuario:**
```php
// En users.php o api/users.php
if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
    $uploadDir = UPLOADS_PATH . '/profiles/';
    $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $maxSize = 2 * 1024 * 1024; // 2MB
    
    $fileType = mime_content_type($_FILES['profile_image']['tmp_name']);
    $fileSize = $_FILES['profile_image']['size'];
    
    if (in_array($fileType, $allowedTypes) && $fileSize <= $maxSize) {
        $extension = pathinfo($_FILES['profile_image']['name'], PATHINFO_EXTENSION);
        $filename = $userId . '.' . $extension;
        $destination = $uploadDir . $filename;
        
        // Redimensionar imagen a 200x200 si es posible
        if (move_uploaded_file($_FILES['profile_image']['tmp_name'], $destination)) {
            $userData['profile_image'] = 'uploads/profiles/' . $filename;
        }
    }
}
```

**Mostrar avatar en header/sidebar:**
```php
// En header.php
$userProfileImage = $_SESSION['profile_image'] ?? null;
$userInitial = strtoupper(substr($_SESSION['username'] ?? 'U', 0, 1));
$userFullName = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Usuario';
?>

<div class="user-avatar">
    <?php if ($userProfileImage && file_exists(ROOT_PATH . '/' . $userProfileImage)): ?>
        <img src="<?= BASE_URL ?>/<?= $userProfileImage ?>" 
             alt="<?= htmlspecialchars($userFullName) ?>" 
             class="rounded-circle" 
             width="40" height="40"
             style="object-fit: cover;">
    <?php else: ?>
        <div class="avatar-initial rounded-circle d-flex align-items-center justify-content-center"
             style="width: 40px; height: 40px; background: var(--primary-gradient-start); color: white; font-weight: bold;">
            <?= $userInitial ?>
        </div>
    <?php endif; ?>
</div>
```

---

## Fase 3: Selector de Área y Vehículo al Iniciar Sesión

### 3.1 Flujo de Inicio de Sesión

1. Usuario ingresa credenciales
2. Sistema valida y obtiene áreas accesibles
3. Si tiene acceso a **múltiples áreas**: muestra selector de área
4. Dentro del área, muestra **selector de vehículo** para trabajar
5. Dashboard y tablas se filtran por el vehículo/área seleccionado

### 3.2 Selector de Área (en header o página dedicada)
```php
<?php
// Obtener áreas del usuario
$userAreas = Middleware::getUserAreas();
$selectedAreaId = $_SESSION['selected_area_id'] ?? null;
$selectedVehicleId = $_SESSION['selected_vehicle_id'] ?? null;
?>

<div class="area-selector mb-4">
    <div class="row g-3">
        <div class="col-md-6">
            <label class="form-label fw-bold">Área de Trabajo</label>
            <select class="form-select" id="areaSelector" onchange="changeArea(this.value)">
                <option value="">Seleccionar área...</option>
                <?php foreach ($userAreas as $area): ?>
                    <option value="<?= $area['id'] ?>" 
                            data-color="<?= $area['color'] ?>"
                            <?= $area['id'] === $selectedAreaId ? 'selected' : '' ?>>
                        <?= htmlspecialchars($area['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        
        <div class="col-md-6" id="vehicleSelectorContainer" style="<?= $selectedAreaId ? '' : 'display:none;' ?>">
            <label class="form-label fw-bold">Vehículo</label>
            <select class="form-select" id="vehicleSelector" onchange="changeVehicle(this.value)">
                <option value="">Todos los vehículos del área</option>
                <!-- Poblado dinámicamente -->
            </select>
        </div>
    </div>
</div>
```

### 3.3 Dashboard Filtrado por Vehículo

```php
// En dashboard.php
Middleware::requireAuth();

$selectedAreaId = $_SESSION['selected_area_id'] ?? null;
$selectedVehicleId = $_SESSION['selected_vehicle_id'] ?? null;

// Si no hay área seleccionada, redirigir a selección
if (!$selectedAreaId && $_SESSION['user_role'] !== 'owner') {
    header('Location: ' . BASE_URL . '/select-area.php');
    exit;
}

// Obtener datos filtrados
if ($selectedVehicleId) {
    // Estadísticas de un solo vehículo
    $vehicle = $vehicleManager->getById($selectedVehicleId);
    $rentals = $rentalManager->getByVehicle($selectedVehicleId);
    $maintenances = $maintenanceManager->getByVehicle($selectedVehicleId);
} else {
    // Estadísticas del área completa
    $vehicleIds = Middleware::getUserVehicleIds();
    // ... filtrar datos por esos IDs
}
```

---

## Fase 4: AreaManager - Gestión de Áreas

```php
<?php
/**
 * AreaManager.php - Gestión de Áreas Organizacionales
 */
class AreaManager
{
    private JsonHandler $jsonHandler;
    private string $dataFile = 'areas';
    
    public function __construct()
    {
        $this->jsonHandler = new JsonHandler();
    }
    
    /**
     * Obtener todas las áreas
     */
    public function getAll(): array
    {
        return $this->jsonHandler->read($this->dataFile) ?: [];
    }
    
    /**
     * Obtener área por ID
     */
    public function getById(string $id): ?array
    {
        $areas = $this->getAll();
        foreach ($areas as $area) {
            if ($area['id'] === $id) {
                return $area;
            }
        }
        return null;
    }
    
    /**
     * Obtener el área a la que pertenece un vehículo
     */
    public function getAreaByVehicle(string $vehicleId): ?array
    {
        $areas = $this->getAll();
        foreach ($areas as $area) {
            if (in_array($vehicleId, $area['vehicles'] ?? [])) {
                return $area;
            }
        }
        return null;
    }
    
    /**
     * Obtener áreas donde el usuario es admin
     */
    public function getAreasAsAdmin(string $userId): array
    {
        $areas = $this->getAll();
        return array_filter($areas, function($area) use ($userId) {
            return in_array($userId, $area['admins'] ?? []);
        });
    }
    
    /**
     * Obtener áreas donde el usuario es editor
     */
    public function getAreasAsEditor(string $userId): array
    {
        $areas = $this->getAll();
        return array_filter($areas, function($area) use ($userId) {
            return in_array($userId, $area['editors'] ?? []);
        });
    }
    
    /**
     * Crear nueva área
     */
    public function create(array $data): array
    {
        $areas = $this->getAll();
        
        $newArea = [
            'id' => generateUUID(),
            'name' => trim($data['name']),
            'description' => trim($data['description'] ?? ''),
            'admins' => $data['admins'] ?? [],
            'editors' => $data['editors'] ?? [],
            'vehicles' => $data['vehicles'] ?? [],
            'color' => $data['color'] ?? '#667eea',
            'created_at' => date('c'),
            'active' => true
        ];
        
        $areas[] = $newArea;
        
        if ($this->jsonHandler->write($this->dataFile, $areas)) {
            return ['success' => true, 'message' => 'Área creada exitosamente', 'area' => $newArea];
        }
        
        return ['success' => false, 'message' => 'Error al crear el área'];
    }
    
    /**
     * Actualizar área
     */
    public function update(string $id, array $data): array
    {
        $areas = $this->getAll();
        $index = null;
        
        foreach ($areas as $i => $area) {
            if ($area['id'] === $id) {
                $index = $i;
                break;
            }
        }
        
        if ($index === null) {
            return ['success' => false, 'message' => 'Área no encontrada'];
        }
        
        // Actualizar campos
        $areas[$index]['name'] = trim($data['name'] ?? $areas[$index]['name']);
        $areas[$index]['description'] = trim($data['description'] ?? $areas[$index]['description']);
        $areas[$index]['admins'] = $data['admins'] ?? $areas[$index]['admins'];
        $areas[$index]['editors'] = $data['editors'] ?? $areas[$index]['editors'];
        $areas[$index]['vehicles'] = $data['vehicles'] ?? $areas[$index]['vehicles'];
        $areas[$index]['color'] = $data['color'] ?? $areas[$index]['color'];
        $areas[$index]['updated_at'] = date('c');
        
        if ($this->jsonHandler->write($this->dataFile, $areas)) {
            return ['success' => true, 'message' => 'Área actualizada exitosamente'];
        }
        
        return ['success' => false, 'message' => 'Error al actualizar el área'];
    }
    
    /**
     * Asignar vehículo a un área
     */
    public function assignVehicle(string $areaId, string $vehicleId): array
    {
        // Primero remover el vehículo de cualquier área anterior
        $this->unassignVehicle($vehicleId);
        
        $areas = $this->getAll();
        
        foreach ($areas as &$area) {
            if ($area['id'] === $areaId) {
                if (!in_array($vehicleId, $area['vehicles'])) {
                    $area['vehicles'][] = $vehicleId;
                }
                break;
            }
        }
        
        if ($this->jsonHandler->write($this->dataFile, $areas)) {
            return ['success' => true, 'message' => 'Vehículo asignado al área'];
        }
        
        return ['success' => false, 'message' => 'Error al asignar vehículo'];
    }
    
    /**
     * Desasignar vehículo de todas las áreas
     */
    public function unassignVehicle(string $vehicleId): bool
    {
        $areas = $this->getAll();
        $modified = false;
        
        foreach ($areas as &$area) {
            $key = array_search($vehicleId, $area['vehicles'] ?? []);
            if ($key !== false) {
                unset($area['vehicles'][$key]);
                $area['vehicles'] = array_values($area['vehicles']);
                $modified = true;
            }
        }
        
        if ($modified) {
            return $this->jsonHandler->write($this->dataFile, $areas);
        }
        
        return true;
    }
}
```

---

## Fase 4.5: Sidebar Responsivo con Scroll y Modo Colapsado

### 4.5.1 Características del Sidebar

El sidebar del sistema incluye las siguientes características avanzadas:

| Característica | Descripción |
|----------------|-------------|
| **Scroll automático** | Cuando hay muchos elementos de menú, aparece scroll vertical con estilizado personalizado |
| **Modo colapsado** | Botón para colapsar a solo iconos (70px) manteniendo funcionalidad con tooltips |
| **Persistencia** | El estado colapsado/expandido se guarda en localStorage |
| **Responsivo móvil** | En pantallas pequeñas usa overlay y botón hamburguesa |
| **Tooltips** | En modo colapsado, muestra nombre del menú al pasar el cursor |

### 4.5.2 Estructura del Sidebar

```html
<aside class="sidebar" id="sidebar">
    <!-- Cabecera con logo/icono y nombre del área -->
    <div class="sidebar-brand">
        <!-- Logo del área o icono predeterminado -->
        <img src="..." class="rounded-circle" width="80" height="80">
        <h4>CarTracker</h4>
        <small>Nombre del Área</small>
        <a href="..." class="website-link">Sitio Web</a>
    </div>
    
    <!-- Contenedor scrollable del menú -->
    <div class="sidebar-menu-container">
        <ul class="sidebar-menu">
            <li><a href="..." data-tooltip="Dashboard"><i class="bi bi-..."></i><span>Dashboard</span></a></li>
            <!-- ... más elementos -->
        </ul>
    </div>
    
    <!-- Botón de colapsar (solo desktop) -->
    <div class="sidebar-footer">
        <button class="sidebar-toggle-btn" onclick="toggleSidebarCollapse()">
            <i class="bi bi-chevron-double-left"></i>
            <span>Colapsar menú</span>
        </button>
    </div>
</aside>
```

### 4.5.3 CSS del Sidebar

```css
:root {
    --sidebar-width: 280px;
    --sidebar-collapsed-width: 70px;
    --sidebar-transition: all 0.3s ease;
}

/* Sidebar base */
.sidebar {
    width: var(--sidebar-width);
    height: 100vh;
    position: fixed;
    left: 0;
    top: 0;
    z-index: 1000;
    display: flex;
    flex-direction: column;
    transition: var(--sidebar-transition);
}

/* Sidebar colapsado */
.sidebar.collapsed {
    width: var(--sidebar-collapsed-width);
}

.sidebar.collapsed .sidebar-brand h4,
.sidebar.collapsed .sidebar-brand small,
.sidebar.collapsed .sidebar-menu span,
.sidebar.collapsed .sidebar-section-title {
    opacity: 0;
    visibility: hidden;
    width: 0;
}

.sidebar.collapsed .sidebar-menu a {
    justify-content: center;
}

.sidebar.collapsed .sidebar-menu i {
    margin-right: 0;
}

/* Tooltips en modo colapsado */
.sidebar.collapsed .sidebar-menu a::after {
    content: attr(data-tooltip);
    position: absolute;
    left: calc(100% + 10px);
    background: #333;
    color: white;
    padding: 0.5rem 0.75rem;
    border-radius: 0.375rem;
    opacity: 0;
    transition: opacity 0.2s;
}

.sidebar.collapsed .sidebar-menu a:hover::after {
    opacity: 1;
}

/* Contenedor scrollable */
.sidebar-menu-container {
    flex: 1;
    overflow-y: auto;
    overflow-x: hidden;
    scrollbar-width: thin;
    scrollbar-color: rgba(255,255,255,0.3) transparent;
}

.sidebar-menu-container::-webkit-scrollbar {
    width: 6px;
}

.sidebar-menu-container::-webkit-scrollbar-thumb {
    background-color: rgba(255,255,255,0.3);
    border-radius: 3px;
}

/* Botón de toggle */
.sidebar-footer {
    padding: 0.75rem;
    border-top: 1px solid rgba(255, 255, 255, 0.1);
    flex-shrink: 0;
}

.sidebar-toggle-btn {
    display: flex;
    align-items: center;
    width: 100%;
    padding: 0.75rem 1rem;
    background: rgba(255, 255, 255, 0.1);
    border: none;
    border-radius: 0.5rem;
    color: rgba(255, 255, 255, 0.8);
    cursor: pointer;
}

.sidebar.collapsed .sidebar-toggle-btn i {
    transform: rotate(180deg);
}

/* Main content ajuste */
.main-wrapper {
    margin-left: var(--sidebar-width);
    transition: var(--sidebar-transition);
}

body.sidebar-collapsed .main-wrapper {
    margin-left: var(--sidebar-collapsed-width);
}

/* Responsive móvil */
@media (max-width: 992px) {
    .sidebar {
        transform: translateX(-100%);
        width: var(--sidebar-width) !important;
    }
    
    .sidebar.show {
        transform: translateX(0);
    }
    
    .main-wrapper {
        margin-left: 0 !important;
    }
    
    .sidebar-footer {
        display: none;
    }
}
```

### 4.5.4 JavaScript del Sidebar

```javascript
// Toggle sidebar mobile (show/hide)
function toggleSidebarMobile() {
    document.getElementById('sidebar').classList.toggle('show');
    document.getElementById('sidebarOverlay').classList.toggle('show');
}

// Toggle sidebar collapse (desktop - solo iconos)
function toggleSidebarCollapse() {
    const sidebar = document.getElementById('sidebar');
    const body = document.body;
    
    sidebar.classList.toggle('collapsed');
    body.classList.toggle('sidebar-collapsed');
    
    // Guardar preferencia en localStorage
    const isCollapsed = sidebar.classList.contains('collapsed');
    localStorage.setItem('sidebarCollapsed', isCollapsed);
}

// Restaurar estado del sidebar al cargar
document.addEventListener('DOMContentLoaded', function() {
    const isCollapsed = localStorage.getItem('sidebarCollapsed') === 'true';
    
    if (isCollapsed && window.innerWidth > 992) {
        document.getElementById('sidebar').classList.add('collapsed');
        document.body.classList.add('sidebar-collapsed');
    }
});

// Cerrar sidebar al hacer clic en overlay (mobile)
document.getElementById('sidebarOverlay')?.addEventListener('click', function() {
    document.getElementById('sidebar').classList.remove('show');
    this.classList.remove('show');
});
```

### 4.5.5 Comportamiento

| Pantalla | Modo Normal | Modo Colapsado |
|----------|-------------|----------------|
| **Desktop (>992px)** | Sidebar 280px fijo | Sidebar 70px con solo iconos + tooltips |
| **Tablet/Mobile (≤992px)** | Oculto con overlay | No aplica (siempre menú completo) |

---

## Fase 4.6: Tema Claro/Oscuro (Light/Dark Mode) - Bootstrap 5.3

### 4.6.1 Descripción

El sistema implementa el modo claro/oscuro nativo de Bootstrap 5.3 usando el atributo `data-bs-theme`. Esta funcionalidad permite a los usuarios alternar entre un tema claro y uno oscuro según sus preferencias.

### 4.6.2 Características

| Característica | Descripción |
|----------------|-------------|
| **Toggle visual** | Botón con iconos de sol/luna en el navbar |
| **Persistencia** | La preferencia se guarda en cookie (365 días) |
| **Detección automática** | Si no hay preferencia, detecta el tema del sistema operativo |
| **Transiciones suaves** | Animación CSS de 0.3s al cambiar de tema |
| **Componentes adaptados** | Navbar, cards, tablas, footer se adaptan automáticamente |

### 4.6.3 Implementación en HTML

El atributo `data-bs-theme` se agrega al tag `<html>`:

```html
<!DOCTYPE html>
<html lang="es" data-bs-theme="<?= $_COOKIE['theme'] ?? 'light' ?>">
```

### 4.6.4 Botón Toggle en Navbar

```html
<!-- Botón toggle tema claro/oscuro -->
<button class="btn btn-link theme-toggle-btn me-2" onclick="toggleTheme()" title="Cambiar tema">
    <i class="bi bi-sun-fill" id="themeIconLight"></i>
    <i class="bi bi-moon-fill d-none" id="themeIconDark"></i>
</button>
```

### 4.6.5 CSS para Modo Oscuro

```css
/* Botón de tema */
.theme-toggle-btn {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.3s ease;
}

.theme-toggle-btn:hover {
    background: var(--bs-tertiary-bg);
}

.theme-toggle-btn .bi-sun-fill {
    color: #ffc107;
}

.theme-toggle-btn .bi-moon-fill {
    color: #6c757d;
}

/* Transición suave al cambiar de tema */
html.theme-transition,
html.theme-transition *,
html.theme-transition *::before,
html.theme-transition *::after {
    transition: background-color 0.3s ease, color 0.3s ease, 
                border-color 0.3s ease, box-shadow 0.3s ease !important;
}

/* Top navbar en modo oscuro */
[data-bs-theme="dark"] .top-navbar {
    background: var(--bs-body-bg);
    border-bottom: 1px solid var(--bs-border-color);
}

[data-bs-theme="dark"] .top-navbar .btn-link {
    color: var(--bs-body-color) !important;
}

/* Cards en modo oscuro */
[data-bs-theme="dark"] .card {
    border-color: var(--bs-border-color);
}

/* DataTables en modo oscuro */
[data-bs-theme="dark"] table.dataTable tbody tr {
    background-color: var(--bs-body-bg);
}

[data-bs-theme="dark"] table.dataTable tbody tr:hover {
    background-color: var(--bs-tertiary-bg);
}
```

### 4.6.6 JavaScript para Toggle de Tema

```javascript
/**
 * Obtener el tema actual
 */
function getCurrentTheme() {
    return document.documentElement.getAttribute('data-bs-theme') || 'light';
}

/**
 * Establecer el tema y guardarlo en cookie
 */
function setTheme(theme) {
    // Agregar clase de transición para animación suave
    document.documentElement.classList.add('theme-transition');
    
    // Cambiar el tema
    document.documentElement.setAttribute('data-bs-theme', theme);
    
    // Guardar en cookie (expira en 365 días)
    const d = new Date();
    d.setTime(d.getTime() + (365 * 24 * 60 * 60 * 1000));
    document.cookie = `theme=${theme};expires=${d.toUTCString()};path=/`;
    
    // Actualizar iconos
    updateThemeIcons(theme);
    
    // Remover clase de transición después de la animación
    setTimeout(() => {
        document.documentElement.classList.remove('theme-transition');
    }, 300);
}

/**
 * Alternar entre tema claro y oscuro
 */
function toggleTheme() {
    const currentTheme = getCurrentTheme();
    const newTheme = currentTheme === 'light' ? 'dark' : 'light';
    setTheme(newTheme);
}

/**
 * Actualizar iconos del botón de tema
 */
function updateThemeIcons(theme) {
    const lightIcon = document.getElementById('themeIconLight');
    const darkIcon = document.getElementById('themeIconDark');
    
    if (lightIcon && darkIcon) {
        if (theme === 'dark') {
            lightIcon.classList.add('d-none');
            darkIcon.classList.remove('d-none');
        } else {
            lightIcon.classList.remove('d-none');
            darkIcon.classList.add('d-none');
        }
    }
}

/**
 * Detectar preferencia del sistema operativo
 */
function getSystemThemePreference() {
    if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
        return 'dark';
    }
    return 'light';
}

/**
 * Inicializar tema al cargar la página
 */
function initializeTheme() {
    const themeCookie = document.cookie.split('; ').find(row => row.startsWith('theme='));
    
    if (themeCookie) {
        const theme = themeCookie.split('=')[1];
        document.documentElement.setAttribute('data-bs-theme', theme);
        updateThemeIcons(theme);
    } else {
        // Si no hay cookie, usar preferencia del sistema
        const systemTheme = getSystemThemePreference();
        setTheme(systemTheme);
    }
}

// Escuchar cambios en la preferencia del sistema
if (window.matchMedia) {
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', e => {
        const themeCookie = document.cookie.split('; ').find(row => row.startsWith('theme='));
        if (!themeCookie) {
            setTheme(e.matches ? 'dark' : 'light');
        }
    });
}
```

### 4.6.7 Variables CSS de Bootstrap 5.3

Bootstrap 5.3 proporciona variables CSS que se adaptan automáticamente al tema:

| Variable | Tema Claro | Tema Oscuro |
|----------|------------|-------------|
| `--bs-body-bg` | #ffffff | #212529 |
| `--bs-body-color` | #212529 | #dee2e6 |
| `--bs-border-color` | #dee2e6 | #495057 |
| `--bs-tertiary-bg` | #f8f9fa | #2b3035 |
| `--bs-secondary-bg` | #e9ecef | #343a40 |

### 4.6.8 Comportamiento del Sistema

| Escenario | Comportamiento |
|-----------|----------------|
| **Primera visita** | Detecta preferencia del sistema operativo |
| **Usuario cambia tema** | Guarda en cookie por 365 días |
| **Visitas posteriores** | Usa tema guardado en cookie |
| **Sistema cambia a oscuro** | Solo cambia si no hay cookie guardada |

### 4.6.9 Notas de Implementación

1. **El sidebar mantiene su color personalizado** (color del área) independientemente del tema
2. **Los gráficos de Chart.js** pueden requerir configuración adicional para adaptarse al tema oscuro
3. **Las imágenes y logos** no se ven afectados por el cambio de tema
4. **La transición es suave** (0.3s) para evitar cambios bruscos

---

## Fase 4.7: Asignación de Usuarios a Áreas (Administradores y Editores)

Esta funcionalidad permite asignar usuarios con rol `admin` o `editor` a las áreas organizacionales. Es una mejora crítica para el sistema RBAC que controla qué usuarios pueden acceder a qué áreas.

### 4.7.1 Funcionalidad

#### En el Modal de Crear/Editar Área

Se agregaron selectores múltiples para asignar usuarios directamente al crear o editar un área:

| Campo | Tipo | Descripción |
|-------|------|-------------|
| Administradores | select multiple | Usuarios que pueden gestionar vehículos, rentas y usuarios del área |
| Editores | select multiple | Usuarios que pueden registrar salidas y mantenimientos |

**Características:**
- Selección múltiple con Ctrl+clic
- Un usuario no puede ser admin y editor simultáneamente (se prioriza admin)
- Solo se muestran usuarios activos con rol `admin` o `editor`

#### Modal de Gestión de Usuarios (Mejorado)

El icono de "Gestionar Usuarios" en las tarjetas de área ahora abre un modal mejorado con:

1. **Sistema de Tabs**: Separación visual entre Administradores y Editores
2. **Contadores en tiempo real**: Badges que muestran cuántos usuarios hay en cada rol
3. **Lista visual de usuarios**: Muestra avatar, nombre y email de cada usuario asignado
4. **Agregar usuarios**: Dropdown con usuarios disponibles + botón "Agregar"
5. **Eliminar usuarios**: Botón de eliminar en cada usuario de la lista
6. **Validación**: Un usuario solo puede estar en un rol (admin o editor), no ambos

### 4.7.2 Estructura HTML del Modal de Gestión de Usuarios

```html
<!-- Modal de Gestión de Usuarios del Área -->
<div class="modal fade" id="usersModal">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-people me-2"></i>Gestionar Usuarios: <span id="usersModalAreaName"></span>
                </h5>
            </div>
            <div class="modal-body">
                <!-- Tabs -->
                <ul class="nav nav-tabs mb-3">
                    <li class="nav-item">
                        <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#adminsTab">
                            <i class="bi bi-shield-check text-success me-1"></i>Administradores
                            <span class="badge bg-success ms-1" id="adminsCount">0</span>
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#editorsTab">
                            <i class="bi bi-pencil-square text-info me-1"></i>Editores
                            <span class="badge bg-info ms-1" id="editorsCount">0</span>
                        </button>
                    </li>
                </ul>
                
                <div class="tab-content">
                    <!-- Tab Administradores -->
                    <div class="tab-pane fade show active" id="adminsTab">
                        <!-- Selector para agregar -->
                        <div class="input-group mb-3">
                            <select class="form-select" id="addAdminSelect">...</select>
                            <button class="btn btn-success" onclick="addUserToRole('admin')">
                                <i class="bi bi-plus-lg"></i> Agregar
                            </button>
                        </div>
                        <!-- Lista de admins -->
                        <div id="adminsList" class="user-list">...</div>
                    </div>
                    
                    <!-- Tab Editores (estructura similar) -->
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-primary" onclick="saveUsers()">Guardar Cambios</button>
            </div>
        </div>
    </div>
</div>
```

### 4.7.3 Estilos CSS para Lista de Usuarios

```css
.user-list {
    max-height: 300px;
    overflow-y: auto;
    border: 1px solid var(--bs-border-color);
    border-radius: 0.375rem;
}

.user-list-item {
    display: flex;
    align-items: center;
    padding: 0.75rem 1rem;
    border-bottom: 1px solid var(--bs-border-color);
}

.user-list-item .user-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    margin-right: 1rem;
}

.user-list-item .user-avatar-placeholder {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: linear-gradient(135deg, #667eea, #764ba2);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
}
```

### 4.7.4 API Endpoint: update_users

```php
// api/areas.php - Nuevo endpoint
case 'update_users':
    Middleware::apiRequireRole('owner');
    
    // Validar CSRF
    $csrfToken = $input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!validateCsrfToken($csrfToken)) {
        jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
    }
    
    $areaId = $input['id'] ?? '';
    $admins = $input['admins'] ?? [];
    $editors = $input['editors'] ?? [];
    
    // Asegurar que un usuario no esté en ambos arrays
    $editors = array_filter($editors, fn($e) => !in_array($e, $admins));
    
    $result = $areaManager->update($areaId, [
        'admins' => array_values($admins),
        'editors' => array_values($editors)
    ]);
    
    jsonResponse(['success' => true, 'message' => 'Usuarios actualizados']);
```

### 4.7.5 Funciones JavaScript

```javascript
// Agregar usuario a un rol
function addUserToRole(role) {
    const selectId = role === 'admin' ? 'addAdminSelect' : 'addEditorSelect';
    const select = document.getElementById(selectId);
    const userId = select.value;
    
    if (!userId) return;
    
    let admins = JSON.parse(document.getElementById('currentAdmins').value);
    let editors = JSON.parse(document.getElementById('currentEditors').value);
    
    // Verificar si ya está asignado
    if (admins.includes(userId) || editors.includes(userId)) {
        showAlert('El usuario ya está asignado', 'warning');
        return;
    }
    
    // Agregar al array correspondiente
    if (role === 'admin') {
        admins.push(userId);
    } else {
        editors.push(userId);
    }
    
    // Re-renderizar y actualizar
    renderUserList(role, role === 'admin' ? admins : editors);
    updateAvailableUsers();
}

// Eliminar usuario de un rol
function removeUserFromRole(role, userId) {
    // Filtra el usuario del array correspondiente
    // Re-renderiza la lista
}

// Guardar cambios
async function saveUsers() {
    const areaId = document.getElementById('usersAreaId').value;
    const admins = JSON.parse(document.getElementById('currentAdmins').value);
    const editors = JSON.parse(document.getElementById('currentEditors').value);
    
    const response = await fetch('/api/areas.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
        body: JSON.stringify({ action: 'update_users', id: areaId, admins, editors })
    });
    
    // Manejar respuesta...
}
```

### 4.7.6 Flujo de Asignación de Usuarios

```
┌─────────────────────────────────────────────────────────────┐
│                    ASIGNACIÓN DE USUARIOS                    │
├─────────────────────────────────────────────────────────────┤
│                                                              │
│  ┌──────────────┐                      ┌──────────────┐     │
│  │   OWNER      │                      │    ÁREA      │     │
│  │ (admin user) │ ───────────────────▶ │  Centro      │     │
│  │              │    Crea/Edita        │  Mateo       │     │
│  └──────────────┘                      └──────────────┘     │
│         │                                     │              │
│         │ Asigna usuarios                     │              │
│         ▼                                     ▼              │
│  ┌──────────────────────────────────────────────────────┐   │
│  │              MODAL DE GESTIÓN DE USUARIOS            │   │
│  ├──────────────────────────────────────────────────────┤   │
│  │  ┌─────────────────────┐  ┌─────────────────────┐    │   │
│  │  │  ADMINISTRADORES    │  │     EDITORES        │    │   │
│  │  │  ───────────────    │  │  ───────────────    │    │   │
│  │  │  [+] Agregar        │  │  [+] Agregar        │    │   │
│  │  │                     │  │                     │    │   │
│  │  │  👤 User A    [x]   │  │  👤 User C    [x]   │    │   │
│  │  │  👤 User B    [x]   │  │  👤 User D    [x]   │    │   │
│  │  └─────────────────────┘  └─────────────────────┘    │   │
│  │                                                      │   │
│  │           [Guardar Cambios]                          │   │
│  └──────────────────────────────────────────────────────┘   │
│                                                              │
│  ┌──────────────────────────────────────────────────────┐   │
│  │                    PERMISOS                          │   │
│  ├──────────────────────────────────────────────────────┤   │
│  │  ADMINISTRADOR del área puede:                       │   │
│  │  ✓ Ver/Editar/Eliminar vehículos del área           │   │
│  │  ✓ Gestionar rentas y mantenimientos                │   │
│  │  ✓ Asignar editores al área                         │   │
│  │                                                      │   │
│  │  EDITOR del área puede:                              │   │
│  │  ✓ Ver vehículos del área                           │   │
│  │  ✓ Registrar salidas y mantenimientos               │   │
│  │  ✗ No puede editar configuración del área           │   │
│  └──────────────────────────────────────────────────────┘   │
└─────────────────────────────────────────────────────────────┘
```

---

## Fase 5: Footer Personalizado

### 5.1 Implementación en footer.php

```php
<?php
/**
 * footer.php - Footer personalizado
 */
?>
    </main>
    <!-- /Main Content -->
    
    <footer class="text-center py-3 mt-auto">
        <div class="container">
            <p class="mb-0 mt-2">
                Hecho con <i class="fas fa-heart text-danger"></i> por 
                <a href="https://github.com/digiraldo" target="_blank" class="text-decoration-none">
                    <i class="fab fa-github me-1"></i>DiGiraldo
                </a>
                &copy; <?php echo date('Y'); ?> 
            </p>
        </div>
    </footer>
    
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
    
    <?php if (isset($extraScripts)) echo $extraScripts; ?>
</body>
</html>
```

### 5.2 Incluir Font Awesome en header.php

```html
<!-- En la sección <head> de header.php -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
```

---

## Fase 6: Estructura de Vehículos con Área

### 6.1 vehicles.json actualizado

```json
[
    {
        "id": "vehicle_abc123",
        "plate": "ABC-123",
        "brand": "Toyota",
        "model": "Corolla",
        "year": 2022,
        "color": "Blanco",
        "type": "sedan",
        "vin": "1HGBH41JXMN109186",
        "status": "available",
        "mileage": 45000,
        "rate_per_km": 2.50,
        "fuel_type": "gasoline",
        "transmission": "automatic",
        "area_id": "682c2695244f3",
        "photos": ["uploads/vehicles/abc123_1.jpg"],
        "notes": "",
        "created_at": "2024-01-01T00:00:00",
        "updated_at": "2024-01-15T10:30:00"
    }
]
```

### 6.2 Gestión de Fotos de Vehículos

La funcionalidad de fotos permite subir, visualizar y eliminar imágenes asociadas a cada vehículo.

#### Características

- **Subida múltiple**: Permite seleccionar y subir varias fotos a la vez
- **Drag & Drop**: Zona de arrastre para facilitar la carga de imágenes
- **Vista previa**: Visualización instantánea antes de guardar
- **Validaciones**: 
  - Tamaño máximo: 2MB por imagen
  - Formatos permitidos: JPG, PNG, GIF, WebP
- **Galería**: Visualización de fotos en modal de detalles
- **Eliminación**: Posibilidad de eliminar fotos existentes

#### Endpoints API

| Endpoint | Método | Descripción |
|----------|--------|-------------|
| `api/vehicles.php?action=upload_photo` | POST | Subir foto (FormData con `photo`, `id`, `csrf_token`) |
| `api/vehicles.php?action=remove_photo` | POST | Eliminar foto (`id`, `photo_path`, `csrf_token`) |

#### Almacenamiento

Las fotos se almacenan en: `uploads/vehicles/`
- Nomenclatura: `{vehicle_id}_{unique_id}.{extension}`
- La ruta relativa se guarda en el array `photos` del vehículo

#### Interfaz de Usuario

El modal de crear/editar vehículo incluye una sección "Fotos del Vehículo" con:

1. **Fotos existentes** (solo en edición): Muestra las fotos actuales con opción de eliminar
2. **Zona de carga**: Área de drag & drop con input de archivos múltiple
3. **Vista previa**: Grid con las imágenes seleccionadas antes de subir

---

## Fase 7: API de Sesión para Área/Vehículo Seleccionado

### api/session.php

```php
<?php
/**
 * API para gestionar la sesión del usuario
 */
require_once __DIR__ . '/../config.php';

Middleware::apiRequireAuth();

$input = json_decode(file_get_contents('php://input'), true);
$action = $input['action'] ?? $_GET['action'] ?? '';

switch ($action) {
    case 'set_area':
        $areaId = $input['area_id'] ?? '';
        
        // Verificar que el usuario tiene acceso al área
        if (!Middleware::requireAreaAccess($areaId)) {
            jsonResponse(['success' => false, 'message' => 'No tienes acceso a esta área'], 403);
        }
        
        $_SESSION['selected_area_id'] = $areaId;
        $_SESSION['selected_vehicle_id'] = null; // Limpiar vehículo seleccionado
        
        jsonResponse(['success' => true, 'message' => 'Área seleccionada']);
        break;
        
    case 'set_vehicle':
        $vehicleId = $input['vehicle_id'] ?? '';
        
        if ($vehicleId) {
            // Verificar que el usuario tiene acceso al vehículo
            if (!Middleware::requireVehicleAccess($vehicleId)) {
                jsonResponse(['success' => false, 'message' => 'No tienes acceso a este vehículo'], 403);
            }
        }
        
        $_SESSION['selected_vehicle_id'] = $vehicleId ?: null;
        
        jsonResponse(['success' => true, 'message' => 'Vehículo seleccionado']);
        break;
        
    case 'get_context':
        jsonResponse([
            'success' => true,
            'context' => [
                'user_id' => $_SESSION['user_id'],
                'user_role' => $_SESSION['user_role'],
                'selected_area_id' => $_SESSION['selected_area_id'] ?? null,
                'selected_vehicle_id' => $_SESSION['selected_vehicle_id'] ?? null
            ]
        ]);
        break;
        
    default:
        jsonResponse(['success' => false, 'message' => 'Acción no válida'], 400);
}
```

---

## Fase 8: Página de Selección de Área (select-area.php)

```php
<?php
/**
 * select-area.php - Selección de área de trabajo
 */
require_once __DIR__ . '/config.php';

Middleware::requireAuth();

$userAreas = Middleware::getUserAreas();

// Si solo tiene una área, seleccionarla automáticamente
if (count($userAreas) === 1) {
    $_SESSION['selected_area_id'] = $userAreas[0]['id'];
    header('Location: ' . BASE_URL . '/dashboard.php');
    exit;
}

// Si es Owner y no seleccionó área, puede ver todo
if ($_SESSION['user_role'] === 'owner' && isset($_GET['skip'])) {
    $_SESSION['selected_area_id'] = null;
    header('Location: ' . BASE_URL . '/dashboard.php');
    exit;
}

$pageTitle = 'Seleccionar Área de Trabajo';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?> - CarTracker</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, var(--primary-gradient-start, #667eea), var(--primary-gradient-end, #764ba2));
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .area-card {
            cursor: pointer;
            transition: transform 0.2s, box-shadow 0.2s;
            border-radius: 1rem;
            overflow: hidden;
        }
        .area-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }
        .area-header {
            padding: 2rem;
            color: white;
            text-align: center;
        }
        .area-body {
            padding: 1.5rem;
            background: white;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="text-center text-white mb-5">
            <h1><i class="bi bi-building me-2"></i>Seleccionar Área de Trabajo</h1>
            <p class="lead">Elige el área con la que deseas trabajar</p>
        </div>
        
        <div class="row g-4 justify-content-center">
            <?php foreach ($userAreas as $area): ?>
            <div class="col-md-4">
                <div class="area-card card h-100" onclick="selectArea('<?= $area['id'] ?>')">
                    <div class="area-header" style="background-color: <?= $area['color'] ?>">
                        <i class="bi bi-building fs-1 mb-2 d-block"></i>
                        <h4 class="mb-0"><?= htmlspecialchars($area['name']) ?></h4>
                    </div>
                    <div class="area-body">
                        <p class="text-muted mb-2"><?= htmlspecialchars($area['description']) ?></p>
                        <div class="d-flex justify-content-between text-muted small">
                            <span><i class="bi bi-car-front me-1"></i><?= count($area['vehicles'] ?? []) ?> vehículos</span>
                            <span><i class="bi bi-people me-1"></i><?= count($area['admins'] ?? []) + count($area['editors'] ?? []) ?> usuarios</span>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        
        <?php if ($_SESSION['user_role'] === 'owner'): ?>
        <div class="text-center mt-4">
            <a href="?skip=1" class="btn btn-outline-light">
                <i class="bi bi-grid me-2"></i>Ver Todas las Áreas
            </a>
        </div>
        <?php endif; ?>
    </div>
    
    <script>
    function selectArea(areaId) {
        fetch('<?= BASE_URL ?>/api/session.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'set_area', area_id: areaId })
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                window.location.href = '<?= BASE_URL ?>/dashboard.php';
            }
        });
    }
    </script>
</body>
</html>
```

---

## Datos Iniciales

### areas.json
```json
[
    {
        "id": "682c2695244f3",
        "name": "Hadime Raíces",
        "description": "La experiencia de HADIME es una oportunidad única de separar un tiempo para enfocarte completamente en profundizar tu relación con Dios.",
        "admins": ["user_c452f2", "user_b72680", "user_96a2b6", "user_2b6711", "user_1af019"],
        "editors": ["user_c649aa"],
        "color": "#860223",
        "vehicles": [],
        "created_at": "2024-01-01T00:00:00",
        "active": true
    },
    {
        "id": "682c26aeee58a",
        "name": "Hadime Más",
        "description": "No es un programa para aquellos que deseen vivir una experiencia de solitud y tranquilidad, es más un tiempo de mucha acción y dedicación, viviendo constantemente en comunidad y aprendiendo a trabajar en equipo.",
        "admins": ["user_c452f2", "user_b72680", "user_f20b97", "user_2b6711"],
        "editors": ["user_cb8efd"],
        "color": "#00431e",
        "vehicles": [],
        "created_at": "2024-01-01T00:00:00",
        "active": true
    },
    {
        "id": "682c26c5b884b",
        "name": "Hadime Junior",
        "description": "Durante HADIME Jr los adolescentes experimentan una variedad de enseñanzas, dinámicas y tiempos de servicio, proveemos un espacio donde pueden conocer a otros jóvenes, divertirse, y crecer en su vida espiritual.",
        "admins": ["user_c452f2", "user_b72680", "user_f20b97", "user_2b6711"],
        "editors": [],
        "color": "#f0e600",
        "vehicles": [],
        "created_at": "2024-01-01T00:00:00",
        "active": true
    },
    {
        "id": "682c26e52309a",
        "name": "Hadime Familias",
        "description": "Aprender, compartir, servir y disfrutar como familia es nuestro objetivo. Un retiro familiar para todos que les permitirá escuchar la voz de Dios y reconocerlo diariamente en sus vidas.",
        "admins": ["user_c452f2", "user_b72680", "user_2b6711"],
        "editors": [],
        "color": "#002b53",
        "vehicles": [],
        "created_at": "2024-01-01T00:00:00",
        "active": true
    },
    {
        "id": "682c271d63a9a",
        "name": "Hadime Misioneros",
        "description": "Este programa es una formación integral del candidato misionero, incluye el discipulado personal, cursos académicos sobre misiones, y la experiencia práctica.",
        "admins": ["user_c452f2", "user_b72680", "user_2b6711"],
        "editors": ["user_2d5189"],
        "color": "#492613",
        "vehicles": [],
        "created_at": "2024-01-01T00:00:00",
        "active": true
    },
    {
        "id": "682c2744b5f8e",
        "name": "Vive la Misión",
        "description": "La misión es de todos y todos nos unimos para ser parte de ella, durante este tiempo nos capacitamos y aprendemos a través de la experiencia.",
        "admins": ["user_c452f2", "user_b72680", "user_2b6711"],
        "editors": [],
        "color": "#474747",
        "vehicles": [],
        "created_at": "2024-01-01T00:00:00",
        "active": true
    },
    {
        "id": "682c2763582f0",
        "name": "CEM Rentas",
        "description": "Un lugar para tener encuentro con Dios",
        "admins": ["user_c452f2", "user_b72680", "user_2b6711", "user_1af019"],
        "editors": [],
        "color": "#620952",
        "vehicles": [],
        "created_at": "2024-01-01T00:00:00",
        "active": true
    }
]
```

---

## Fase 9: Rediseño del Sistema RBAC con Asignación de Áreas al Crear Usuario

### 9.1 Problema Identificado

El sistema RBAC actual presenta las siguientes inconsistencias:

1. **Duplicación de roles**: El campo `role` en `users.json` (owner/admin/editor) no se sincroniza con los arrays `admins[]` y `editors[]` de `areas.json`
2. **Usuarios huérfanos**: Al crear un usuario admin/editor, no se asigna a ningún área, quedando sin acceso
3. **Falta de Admin Principal**: No existe concepto de administrador principal por área que pueda delegar
4. **Creación de usuarios limitada**: Solo el Owner puede crear usuarios, pero un Admin de área debería poder crear usuarios para sus áreas

### 9.2 Nuevo Diseño RBAC

#### 9.2.1 Jerarquía de Roles

```
┌─────────────────────────────────────────────────────────────┐
│                    JERARQUÍA DE ROLES                       │
├─────────────────────────────────────────────────────────────┤
│                                                              │
│  ┌──────────────┐                                           │
│  │    OWNER     │ ← Super Administrador Global              │
│  │  (Global)    │   • Acceso total a todas las áreas        │
│  │              │   • Crear/eliminar áreas                  │
│  │              │   • Crear cualquier tipo de usuario       │
│  │              │   • Configuración del sistema             │
│  └──────┬───────┘                                           │
│         │                                                    │
│         ▼                                                    │
│  ┌──────────────┐                                           │
│  │ ADMIN PPAL   │ ← Administrador Principal del Área        │
│  │  (por área)  │   • Gestión completa de su área          │
│  │              │   • Crear usuarios admin/editor para      │
│  │              │     SUS áreas asignadas                   │
│  │              │   • Asignar admins/editores a su área     │
│  │              │   • Un área puede tener 1+ admin ppal     │
│  └──────┬───────┘                                           │
│         │                                                    │
│         ▼                                                    │
│  ┌──────────────┐                                           │
│  │    ADMIN     │ ← Administrador del Área                  │
│  │  (por área)  │   • Gestión de vehículos, rentas,        │
│  │              │     mantenimientos en su área             │
│  │              │   • NO puede crear usuarios               │
│  │              │   • NO puede asignar otros admins         │
│  └──────┬───────┘                                           │
│         │                                                    │
│         ▼                                                    │
│  ┌──────────────┐                                           │
│  │   EDITOR     │ ← Editor del Área                         │
│  │  (por área)  │   • Registrar salidas/entradas           │
│  │              │   • Registrar mantenimientos              │
│  │              │   • Solo lectura de vehículos             │
│  └──────────────┘                                           │
│                                                              │
└─────────────────────────────────────────────────────────────┘
```

#### 9.2.2 Nueva Estructura de users.json

El campo `role` en `users.json` define el **nivel máximo de permisos** del usuario:

```json
[
    {
        "id": "user_ba06a3",
        "username": "admin",
        "email": "admin@example.com",
        "password": "$2y$10$...",
        "role": "owner",
        "full_name": "Administrador Principal",
        "phone": "",
        "profile_image": "uploads/profiles/user_ba06a3.png",
        "active": true,
        "created_at": "2024-01-01T00:00:00",
        "last_login": "2024-11-30T10:30:00",
        "created_by": null
    },
    {
        "id": "user_0da2d6",
        "username": "didier",
        "email": "didier@example.com",
        "password": "$2y$10$...",
        "role": "admin",
        "full_name": "Didier Giraldo",
        "phone": "+52 555 123 4567",
        "profile_image": null,
        "active": true,
        "created_at": "2024-01-15T00:00:00",
        "last_login": "2024-11-29T08:00:00",
        "created_by": "user_ba06a3"
    }
]
```

| Campo | Tipo | Descripción |
|-------|------|-------------|
| `role` | string | Nivel máximo de permisos: `owner`, `admin`, `editor` |
| `created_by` | string\|null | ID del usuario que lo creó (null para owner inicial) |

#### 9.2.3 Nueva Estructura de areas.json

Se agrega el concepto de `primary_admins` (administradores principales):

```json
[
    {
        "id": "682c2695244f3",
        "name": "Centro Mateo",
        "description": "Nuestra meta es ver cientos de obreros...",
        "primary_admins": ["user_0da2d6"],
        "admins": ["user_abc123"],
        "editors": ["user_xyz789"],
        "color": "#000b29",
        "logo": "uploads/areas/682c2695244f3.png",
        "website": "https://www.centromateo.org",
        "vehicles": ["vehicle_40e397"],
        "created_at": "2024-01-01T00:00:00",
        "updated_at": "2024-12-01T00:22:53-05:00",
        "active": true
    }
]
```

| Campo | Tipo | Descripción |
|-------|------|-------------|
| `primary_admins` | array | IDs de administradores principales (pueden crear usuarios) |
| `admins` | array | IDs de administradores regulares (gestión del área) |
| `editors` | array | IDs de editores (registro de operaciones) |

#### 9.2.4 Matriz de Permisos Actualizada

| Permiso | Owner | Admin Ppal (área) | Admin (área) | Editor (área) |
|---------|-------|-------------------|--------------|---------------|
| Gestionar todas las áreas | ✅ | ❌ | ❌ | ❌ |
| Crear áreas | ✅ | ❌ | ❌ | ❌ |
| Eliminar áreas | ✅ | ❌ | ❌ | ❌ |
| Configuración sistema | ✅ | ❌ | ❌ | ❌ |
| Backups | ✅ | ❌ | ❌ | ❌ |
| **Crear usuarios (cualquier rol)** | ✅ | ❌ | ❌ | ❌ |
| **Crear usuarios admin/editor** | ✅ | ✅ (su área) | ❌ | ❌ |
| **Asignar usuarios a área** | ✅ | ✅ (su área) | ❌ | ❌ |
| Gestionar vehículos | ✅ | ✅ | ✅ | ❌ |
| Registrar rentas/salidas | ✅ | ✅ | ✅ | ✅ |
| Check-in retornos | ✅ | ✅ | ✅ | ✅ |
| Registrar mantenimientos | ✅ | ✅ | ✅ | ✅ |
| Completar mantenimientos | ✅ | ✅ | ✅ | ❌ |
| Ver reportes | ✅ | ✅ | ✅ | ❌ |

### 9.3 Flujo de Creación de Usuario

#### 9.3.1 Owner Crea Usuario

```
┌─────────────────────────────────────────────────────────────┐
│              OWNER CREA USUARIO                             │
├─────────────────────────────────────────────────────────────┤
│                                                              │
│  1. Abre modal "Nuevo Usuario"                              │
│  2. Completa datos básicos (nombre, email, contraseña)      │
│  3. Selecciona ROL: admin | editor                          │
│     ↓                                                        │
│  4. SI rol = admin o editor:                                │
│     → Aparece selector de áreas (multi-select)              │
│     → OPCIONAL: Marcar como "Admin Principal"               │
│  5. Guarda usuario                                          │
│     → Se crea en users.json con role asignado               │
│     → Se agrega a arrays de áreas seleccionadas             │
│                                                              │
└─────────────────────────────────────────────────────────────┘
```

#### 9.3.2 Admin Principal Crea Usuario

```
┌─────────────────────────────────────────────────────────────┐
│          ADMIN PRINCIPAL CREA USUARIO                       │
├─────────────────────────────────────────────────────────────┤
│                                                              │
│  1. Abre modal "Nuevo Usuario" (desde área de trabajo)      │
│  2. Completa datos básicos                                  │
│  3. Selecciona ROL: admin | editor                          │
│     ↓                                                        │
│  4. ÁREAS: Solo puede asignar a las áreas donde             │
│     él es Admin Principal                                    │
│  5. Guarda usuario                                          │
│     → Se crea con created_by = ID del admin ppal            │
│     → Se agrega a arrays de áreas seleccionadas             │
│                                                              │
│  RESTRICCIONES:                                              │
│  ✗ No puede crear usuarios Owner                            │
│  ✗ No puede asignar usuarios a áreas donde NO es            │
│    Admin Principal                                           │
│  ✗ No puede asignar a otros como Admin Principal            │
│    (solo Owner puede hacerlo)                               │
│                                                              │
└─────────────────────────────────────────────────────────────┘
```

### 9.4 Modificaciones al Modal de Crear/Editar Usuario

El modal de usuarios en `users.php` debe incluir:

1. **Selector de Rol**: admin | editor
2. **Selector de Áreas** (aparece cuando rol ≠ owner):
   - Lista de áreas disponibles (según permisos del creador)
   - Checkbox múltiple para seleccionar áreas
   - Para cada área: indicar si es Admin Principal (solo Owner)

```html
<!-- Sección de Asignación de Áreas (visible cuando rol != owner) -->
<div class="mb-3" id="areaAssignmentSection" style="display: none;">
    <label class="form-label fw-bold">
        <i class="bi bi-building me-1"></i>Asignar a Áreas <span class="text-danger">*</span>
    </label>
    <div class="alert alert-info small mb-2">
        <i class="bi bi-info-circle me-1"></i>
        Un usuario admin/editor debe estar asignado al menos a un área para poder acceder al sistema.
    </div>
    
    <div class="area-assignment-list">
        <!-- Generado dinámicamente -->
        <?php foreach ($availableAreas as $area): ?>
        <div class="form-check mb-2 p-3 border rounded area-assignment-item" 
             style="border-left: 4px solid <?= $area['color'] ?> !important;">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <input class="form-check-input" type="checkbox" 
                           name="assigned_areas[]" value="<?= $area['id'] ?>"
                           id="area_<?= $area['id'] ?>">
                    <label class="form-check-label fw-semibold" for="area_<?= $area['id'] ?>">
                        <?= htmlspecialchars($area['name']) ?>
                    </label>
                    <br>
                    <small class="text-muted"><?= htmlspecialchars($area['description']) ?></small>
                </div>
                
                <!-- Checkbox Admin Principal (solo visible para Owner) -->
                <?php if (Middleware::isOwner()): ?>
                <div class="form-check form-switch ms-3" id="primaryAdmin_<?= $area['id'] ?>_container" style="display: none;">
                    <input class="form-check-input" type="checkbox" 
                           name="primary_admin_areas[]" value="<?= $area['id'] ?>"
                           id="primaryAdmin_<?= $area['id'] ?>">
                    <label class="form-check-label small" for="primaryAdmin_<?= $area['id'] ?>">
                        Admin Principal
                    </label>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
```

### 9.5 Lógica JavaScript para el Modal

```javascript
// Mostrar/ocultar sección de áreas según el rol seleccionado
document.getElementById('role')?.addEventListener('change', function() {
    const areaSection = document.getElementById('areaAssignmentSection');
    const selectedRole = this.value;
    
    if (selectedRole === 'admin' || selectedRole === 'editor') {
        areaSection.style.display = 'block';
    } else {
        areaSection.style.display = 'none';
    }
    
    // Actualizar visibilidad de checkboxes "Admin Principal"
    updatePrimaryAdminVisibility(selectedRole);
});

// Mostrar checkbox de Admin Principal solo cuando se selecciona admin
function updatePrimaryAdminVisibility(role) {
    const primaryAdminContainers = document.querySelectorAll('[id^="primaryAdmin_"][id$="_container"]');
    
    primaryAdminContainers.forEach(container => {
        const areaId = container.id.replace('primaryAdmin_', '').replace('_container', '');
        const areaCheckbox = document.getElementById('area_' + areaId);
        
        if (role === 'admin' && areaCheckbox?.checked) {
            container.style.display = 'block';
        } else {
            container.style.display = 'none';
            // Desmarcar el checkbox de Admin Principal
            document.getElementById('primaryAdmin_' + areaId).checked = false;
        }
    });
}

// Cuando se marca/desmarca un área, actualizar visibilidad de Admin Principal
document.querySelectorAll('input[name="assigned_areas[]"]').forEach(checkbox => {
    checkbox.addEventListener('change', function() {
        const role = document.getElementById('role').value;
        updatePrimaryAdminVisibility(role);
    });
});
```

### 9.6 Actualización de api/users.php (action: create)

```php
case 'create':
    // Validar CSRF
    Middleware::requireCsrf($input);
    
    // Determinar permisos del creador
    $creatorId = $_SESSION['user_id'];
    $creatorRole = $_SESSION['user_role'];
    $isOwner = $creatorRole === 'owner';
    
    // Si es Admin Principal, solo puede crear admin/editor
    if (!$isOwner) {
        // Verificar que sea Admin Principal de al menos un área
        $adminPrimaryAreas = $areaManager->getAreasAsPrimaryAdmin($creatorId);
        if (empty($adminPrimaryAreas)) {
            jsonResponse(['success' => false, 'message' => 'No tienes permisos para crear usuarios'], 403);
        }
        
        // Solo puede crear admin o editor
        if (!in_array($input['role'], ['admin', 'editor'])) {
            jsonResponse(['success' => false, 'message' => 'Solo puedes crear usuarios admin o editor'], 403);
        }
    }
    
    // Validar datos requeridos
    $username = trim($input['username'] ?? '');
    $email = trim($input['email'] ?? '');
    $password = $input['password'] ?? '';
    $role = $input['role'] ?? 'editor';
    $assignedAreas = $input['assigned_areas'] ?? [];
    $primaryAdminAreas = $input['primary_admin_areas'] ?? [];
    
    // Si el rol es admin o editor, debe tener al menos un área asignada
    if (in_array($role, ['admin', 'editor']) && empty($assignedAreas)) {
        jsonResponse(['success' => false, 'message' => 'Debes asignar al menos un área al usuario'], 400);
    }
    
    // Si no es Owner, validar que solo asigne a sus áreas
    if (!$isOwner) {
        $allowedAreaIds = array_column($adminPrimaryAreas, 'id');
        foreach ($assignedAreas as $areaId) {
            if (!in_array($areaId, $allowedAreaIds)) {
                jsonResponse(['success' => false, 'message' => 'No tienes permiso para asignar usuarios a esa área'], 403);
            }
        }
        // Admin Principal no puede asignar otros como Admin Principal
        $primaryAdminAreas = [];
    }
    
    // Crear usuario
    $userData = [
        'username' => strtolower($username),
        'email' => strtolower($email),
        'password' => $password,
        'role' => $role,
        'full_name' => trim($input['full_name'] ?? ''),
        'phone' => trim($input['phone'] ?? ''),
        'created_by' => $creatorId
    ];
    
    $result = $authManager->createUser($userData);
    
    if ($result['success']) {
        $newUserId = $result['user']['id'];
        
        // Asignar usuario a las áreas seleccionadas
        foreach ($assignedAreas as $areaId) {
            $isPrimaryAdmin = in_array($areaId, $primaryAdminAreas);
            
            if ($role === 'admin') {
                if ($isPrimaryAdmin) {
                    $areaManager->addPrimaryAdmin($areaId, $newUserId);
                } else {
                    $areaManager->addAdmin($areaId, $newUserId);
                }
            } else {
                $areaManager->addEditor($areaId, $newUserId);
            }
        }
        
        jsonResponse([
            'success' => true,
            'message' => 'Usuario creado y asignado a las áreas exitosamente',
            'user' => $result['user']
        ]);
    } else {
        jsonResponse(['success' => false, 'message' => $result['message']], 400);
    }
    break;
```

### 9.7 Nuevos Métodos en AreaManager.php

```php
/**
 * Obtener áreas donde el usuario es Admin Principal
 * @param string $userId
 * @return array
 */
public function getAreasAsPrimaryAdmin(string $userId): array
{
    $areas = $this->getAll();
    return array_filter($areas, function($area) use ($userId) {
        return in_array($userId, $area['primary_admins'] ?? []);
    });
}

/**
 * Verificar si el usuario es Admin Principal de un área
 * @param string $areaId
 * @param string $userId
 * @return bool
 */
public function isPrimaryAdmin(string $areaId, string $userId): bool
{
    $area = $this->getById($areaId);
    if (!$area) return false;
    return in_array($userId, $area['primary_admins'] ?? []);
}

/**
 * Agregar Admin Principal a un área
 * @param string $areaId
 * @param string $userId
 * @return array
 */
public function addPrimaryAdmin(string $areaId, string $userId): array
{
    $areas = $this->getAll();
    
    foreach ($areas as &$area) {
        if ($area['id'] === $areaId) {
            // Inicializar array si no existe
            if (!isset($area['primary_admins'])) {
                $area['primary_admins'] = [];
            }
            
            // Agregar si no existe
            if (!in_array($userId, $area['primary_admins'])) {
                $area['primary_admins'][] = $userId;
            }
            
            // Remover de admins regulares si está
            $area['admins'] = array_values(array_diff($area['admins'] ?? [], [$userId]));
            // Remover de editores si está
            $area['editors'] = array_values(array_diff($area['editors'] ?? [], [$userId]));
            
            $area['updated_at'] = date('c');
            break;
        }
    }
    
    if ($this->jsonHandler->write($this->dataFile, $areas)) {
        return ['success' => true, 'message' => 'Admin Principal agregado'];
    }
    return ['success' => false, 'message' => 'Error al agregar Admin Principal'];
}

/**
 * Agregar Admin regular a un área
 * @param string $areaId
 * @param string $userId
 * @return array
 */
public function addAdmin(string $areaId, string $userId): array
{
    $areas = $this->getAll();
    
    foreach ($areas as &$area) {
        if ($area['id'] === $areaId) {
            // No agregar si ya es Admin Principal
            if (in_array($userId, $area['primary_admins'] ?? [])) {
                return ['success' => true, 'message' => 'Usuario ya es Admin Principal'];
            }
            
            if (!in_array($userId, $area['admins'] ?? [])) {
                $area['admins'][] = $userId;
            }
            
            // Remover de editores si está
            $area['editors'] = array_values(array_diff($area['editors'] ?? [], [$userId]));
            
            $area['updated_at'] = date('c');
            break;
        }
    }
    
    if ($this->jsonHandler->write($this->dataFile, $areas)) {
        return ['success' => true, 'message' => 'Admin agregado'];
    }
    return ['success' => false, 'message' => 'Error al agregar Admin'];
}

/**
 * Agregar Editor a un área
 * @param string $areaId
 * @param string $userId
 * @return array
 */
public function addEditor(string $areaId, string $userId): array
{
    $areas = $this->getAll();
    
    foreach ($areas as &$area) {
        if ($area['id'] === $areaId) {
            // No agregar si ya es Admin
            if (in_array($userId, $area['primary_admins'] ?? []) || 
                in_array($userId, $area['admins'] ?? [])) {
                return ['success' => true, 'message' => 'Usuario ya es Admin'];
            }
            
            if (!in_array($userId, $area['editors'] ?? [])) {
                $area['editors'][] = $userId;
            }
            
            $area['updated_at'] = date('c');
            break;
        }
    }
    
    if ($this->jsonHandler->write($this->dataFile, $areas)) {
        return ['success' => true, 'message' => 'Editor agregado'];
    }
    return ['success' => false, 'message' => 'Error al agregar Editor'];
}
```

### 9.8 Actualización de Middleware.php

```php
/**
 * Verificar si el usuario puede crear usuarios
 * @return bool
 */
public static function canCreateUsers(): bool
{
    if (!isset($_SESSION['user_id'])) {
        return false;
    }
    
    // Owner siempre puede
    if (self::isOwner()) {
        return true;
    }
    
    // Admin Principal puede crear usuarios para sus áreas
    $areaManager = new AreaManager();
    $primaryAdminAreas = $areaManager->getAreasAsPrimaryAdmin($_SESSION['user_id']);
    
    return !empty($primaryAdminAreas);
}

/**
 * Verificar si el usuario es Admin Principal de un área
 * @param string $areaId
 * @return bool
 */
public static function isPrimaryAdmin(string $areaId): bool
{
    if (!isset($_SESSION['user_id'])) {
        return false;
    }
    
    if (self::isOwner()) {
        return true;
    }
    
    $areaManager = new AreaManager();
    return $areaManager->isPrimaryAdmin($areaId, $_SESSION['user_id']);
}

/**
 * Obtener las áreas donde el usuario puede crear usuarios
 * @return array
 */
public static function getAreasForUserCreation(): array
{
    if (!isset($_SESSION['user_id'])) {
        return [];
    }
    
    if (self::isOwner()) {
        $areaManager = new AreaManager();
        return $areaManager->getAll();
    }
    
    $areaManager = new AreaManager();
    return array_values($areaManager->getAreasAsPrimaryAdmin($_SESSION['user_id']));
}
```

### 9.9 Migración de Datos Existentes

Script para agregar el campo `primary_admins` a las áreas existentes:

```php
<?php
/**
 * migrate_primary_admins.php
 * Ejecutar una vez para agregar el campo primary_admins a las áreas
 */
require_once __DIR__ . '/config.php';

$areaManager = new AreaManager();
$areas = $areaManager->getAll();

foreach ($areas as &$area) {
    if (!isset($area['primary_admins'])) {
        // Por defecto, los admins existentes se convierten en admins regulares
        // El owner debe asignar manualmente los Admin Principales
        $area['primary_admins'] = [];
        $area['updated_at'] = date('c');
    }
}

$jsonHandler = new JsonHandler();
if ($jsonHandler->write('areas', $areas)) {
    echo "Migración completada exitosamente\n";
} else {
    echo "Error en la migración\n";
}
```

### 9.10 Resumen de Cambios

| Archivo | Cambios |
|---------|---------|
| `data/areas.json` | Nuevo campo `primary_admins[]` |
| `data/users.json` | Nuevo campo `created_by` |
| `includes/AreaManager.php` | Métodos: `getAreasAsPrimaryAdmin()`, `isPrimaryAdmin()`, `addPrimaryAdmin()`, `addAdmin()`, `addEditor()` |
| `includes/Middleware.php` | Métodos: `canCreateUsers()`, `isPrimaryAdmin()`, `getAreasForUserCreation()`, `getUserRoleInArea()`, `getCurrentAreaRole()`, `getRoleName()`, `getUserAreaAssignments()` |
| `users.php` | Modal con selector de áreas y checkbox Admin Principal |
| `api/users.php` | Lógica de creación con asignación de áreas |
| `areas.php` | Mostrar distinción Admin Principal vs Admin regular |

### 9.11 Sistema de Roles Contextuales

#### 9.11.1 Concepto de Rol Contextual

Un usuario puede tener **diferentes roles en diferentes áreas**. El sistema muestra siempre el **rol contextual** según el área donde el usuario está trabajando.

```
┌─────────────────────────────────────────────────────────────┐
│              ROLES CONTEXTUALES POR ÁREA                    │
├─────────────────────────────────────────────────────────────┤
│                                                              │
│  Usuario: Didier Giraldo (user_0da2d6)                      │
│  Rol Global (users.json): admin                              │
│                                                              │
│  Asignaciones en áreas:                                      │
│  ┌──────────────────┬──────────────────┐                    │
│  │ Área             │ Rol en el Área    │                    │
│  ├──────────────────┼──────────────────┤                    │
│  │ Centro Mateo     │ Admin Principal   │ ← Puede crear     │
│  │ Hadime Raíces    │ Administrador     │   usuarios aquí   │
│  │ Hadime Más       │ Editor            │                    │
│  └──────────────────┴──────────────────┘                    │
│                                                              │
│  Cuando navega a:                                            │
│  • Centro Mateo   → Muestra "Admin Principal"               │
│  • Hadime Raíces  → Muestra "Administrador"                 │
│  • Hadime Más     → Muestra "Editor"                        │
│                                                              │
└─────────────────────────────────────────────────────────────┘
```

#### 9.11.2 Métodos del Middleware para Roles Contextuales

```php
/**
 * Obtener el rol del usuario en un área específica
 * @param string $areaId ID del área
 * @param string|null $userId ID del usuario (opcional, usa el actual)
 * @return string|null 'owner', 'primary_admin', 'admin', 'editor' o null
 */
public static function getUserRoleInArea(string $areaId, ?string $userId = null): ?string
{
    $userId = $userId ?? $_SESSION['user_id'] ?? null;
    
    if (!$userId) {
        return null;
    }
    
    // Owner siempre tiene rol 'owner' en todas las áreas
    if ($_SESSION['user_role'] === 'owner') {
        return 'owner';
    }
    
    $areaManager = new AreaManager();
    $area = $areaManager->getById($areaId);
    
    if (!$area) return null;
    
    // Verificar en orden de prioridad
    if (in_array($userId, $area['primary_admins'] ?? [])) {
        return 'primary_admin';
    }
    if (in_array($userId, $area['admins'] ?? [])) {
        return 'admin';
    }
    if (in_array($userId, $area['editors'] ?? [])) {
        return 'editor';
    }
    
    return null;
}

/**
 * Obtener el rol del usuario en el área actualmente seleccionada
 * @return string|null
 */
public static function getCurrentAreaRole(): ?string
{
    $selectedAreaId = $_SESSION['selected_area_id'] ?? null;
    
    if (!$selectedAreaId) {
        return $_SESSION['user_role'] ?? null;
    }
    
    return self::getUserRoleInArea($selectedAreaId);
}

/**
 * Obtener nombre legible del rol
 */
public static function getRoleName(?string $role): string
{
    return match($role) {
        'owner' => 'Super Admin',
        'primary_admin' => 'Admin Principal',
        'admin' => 'Administrador',
        'editor' => 'Editor',
        default => 'Usuario'
    };
}

/**
 * Obtener todas las asignaciones de áreas del usuario con sus roles
 */
public static function getUserAreaAssignments(?string $userId = null): array
{
    // Devuelve array con: id, name, color, role, role_name
}
```

#### 9.11.3 Uso en Interfaz de Usuario

**En el perfil (`profile.php`):**
```php
// Obtener rol contextual del área actual
$contextualRole = Middleware::getCurrentAreaRole();

// Badges de roles
$roleBadges = [
    'owner' => ['bg' => 'danger', 'icon' => 'shield-fill', 'text' => 'Super Admin'],
    'primary_admin' => ['bg' => 'warning', 'icon' => 'star-fill', 'text' => 'Admin Principal'],
    'admin' => ['bg' => 'success', 'icon' => 'shield-check', 'text' => 'Administrador'],
    'editor' => ['bg' => 'info', 'icon' => 'pencil-square', 'text' => 'Editor']
];
```

**En el header (`header.php`):**
```php
// Mostrar el rol contextual, no el rol global
$contextualRole = Middleware::getCurrentAreaRole() ?? $userRole;
$roleName = $roleNames[$contextualRole] ?? 'Usuario';
```

**En la lista de áreas del perfil:**
```php
$userAreas = Middleware::getUserAreaAssignments($userId);

foreach ($userAreas as $area): ?>
    <div class="area-item">
        <span class="area-name"><?= $area['name'] ?></span>
        <span class="badge bg-<?= $roleBadges[$area['role']]['bg'] ?>">
            <?= $area['role_name'] ?>
        </span>
    </div>
<?php endforeach;
```

#### 9.11.4 Diferencia entre Rol Global y Rol Contextual

| Concepto | Ubicación | Uso |
|----------|-----------|-----|
| **Rol Global** | `users.json → role` | Define el nivel máximo de permisos del usuario en el sistema. Valores: `owner`, `admin`, `editor` |
| **Rol Contextual** | `areas.json → primary_admins/admins/editors` | Define el rol específico del usuario en cada área. Valores: `owner`, `primary_admin`, `admin`, `editor` |

**Ejemplo:**
- Usuario con rol global `admin` puede ser:
  - `primary_admin` en "Centro Mateo" (puede crear usuarios)
  - `admin` en "Hadime Raíces" (gestiona el área)
  - `editor` en "Hadime Más" (solo registra operaciones)

**El rol global limita las opciones:**
- Usuario con rol global `editor` NO puede ser `admin` o `primary_admin` en ningún área
- Usuario con rol global `admin` puede ser `primary_admin`, `admin` o `editor` según el área

### 9.12 Jerarquía de Permisos para Gestión de Usuarios

#### 9.12.1 Matriz de Permisos por Rol

```
╔═══════════════════════════════════════════════════════════════════════════════╗
║                    JERARQUÍA DE PERMISOS PARA USUARIOS                        ║
╠═══════════════════════════════════════════════════════════════════════════════╣
║  ROL ACTUAL       │  PUEDE CREAR    │  PUEDE EDITAR   │  PUEDE VER         ║
╠═══════════════════╪═════════════════╪═════════════════╪════════════════════╣
║  Owner            │  PA, Admin, Ed  │  PA, Admin, Ed  │  Todos             ║
║  Primary Admin    │  Admin, Editor  │  Admin, Editor  │  Admin, Editor     ║
║  Admin            │  Editor         │  Editor         │  Editor            ║
║  Editor           │  ❌ Ninguno     │  ❌ Ninguno     │  ❌ No accede      ║
╚═══════════════════╧═════════════════╧═════════════════╧════════════════════╝

PA = Primary Admin (Admin Principal)
Ed = Editor
```

#### 9.12.2 Reglas de Negocio

1. **Owner (Super Admin)**:
   - Acceso total a todos los usuarios del sistema
   - Puede crear: Primary Admin, Admin, Editor
   - Puede editar: Primary Admin, Admin, Editor
   - Puede asignar usuarios a cualquier área
   - Puede ver la página de usuarios siempre

2. **Primary Admin (Admin Principal)**:
   - Solo ve usuarios asignados al área actual
   - Puede crear: Admin, Editor (solo para su área)
   - Puede editar: Admin, Editor (de su área)
   - NO puede crear otros Primary Admin
   - NO puede ver ni editar Owners
   - Menú "Usuarios" visible solo en áreas donde es Primary Admin

3. **Admin (Administrador)**:
   - Solo ve Editors asignados al área actual
   - Puede crear: Editor (solo para su área)
   - Puede editar: Editor (de su área)
   - NO puede crear Admin ni Primary Admin
   - NO puede ver ni editar usuarios de rol superior
   - Menú "Usuarios" visible solo en áreas donde es Admin

4. **Editor**:
   - NO puede acceder a la gestión de usuarios
   - NO puede crear usuarios
   - NO puede editar otros usuarios (solo su propio perfil)
   - Menú "Usuarios" NUNCA visible para Editor

#### 9.12.3 Métodos del Middleware

```php
/**
 * Verificar si puede ver la página de usuarios (según rol contextual)
 * @return bool
 */
public static function canManageUsers(): bool
{
    // Owner siempre puede
    if (self::isOwner()) return true;
    
    // Verificar rol contextual
    $contextualRole = self::getUserRoleInSelectedArea();
    
    // Editor NO puede, Primary Admin y Admin SÍ pueden
    return in_array($contextualRole, ['primary_admin', 'admin']);
}

/**
 * Obtener los roles que el usuario puede crear
 * @return array ['primary_admin', 'admin', 'editor'] según permisos
 */
public static function getAllowedRolesToCreate(): array
{
    if (self::isOwner()) return ['primary_admin', 'admin', 'editor'];
    
    $contextualRole = self::getUserRoleInSelectedArea();
    
    if ($contextualRole === 'primary_admin') return ['admin', 'editor'];
    if ($contextualRole === 'admin') return ['editor'];
    
    return []; // Editor no puede crear
}

/**
 * Verificar si puede editar un usuario específico
 * @param string $targetUserId ID del usuario a editar
 * @param string $targetRole Rol del usuario a editar  
 * @return bool
 */
public static function canEditUser(string $targetUserId, string $targetRole): bool
{
    // Usuario puede editar su propio perfil
    if ($targetUserId === $_SESSION['user_id']) return true;
    
    // Owner puede editar todos excepto otros owners
    if (self::isOwner()) return $targetRole !== 'owner';
    
    $contextualRole = self::getUserRoleInSelectedArea();
    
    // Primary Admin puede editar Admin y Editor
    if ($contextualRole === 'primary_admin') {
        return in_array($targetRole, ['admin', 'editor']);
    }
    
    // Admin puede editar solo Editor
    if ($contextualRole === 'admin') {
        return $targetRole === 'editor';
    }
    
    return false;
}
```

#### 9.12.4 Implementación en Header (Menú Lateral)

```php
<?php 
// Verificar si el usuario puede gestionar usuarios según rol contextual
// Editor NO puede ver el menú de Usuarios
$canManageUsers = Middleware::canManageUsers();
?>

<?php if ($isOwner || $canManageUsers): ?>
<div class="sidebar-divider"></div>
<div class="sidebar-section-title">Administración</div>

<?php if ($isOwner): ?>
<li><a href="/areas.php">Áreas</a></li>
<?php endif; ?>

<?php if ($canManageUsers): ?>
<li><a href="/users.php">Usuarios</a></li>
<?php endif; ?>

<?php if ($isOwner): ?>
<li><a href="/settings.php">Configuración</a></li>
<?php endif; ?>
<?php endif; ?>
```

#### 9.12.5 Filtrado de Usuarios en Vista

```php
// users.php
$isOwner = Middleware::isOwner();
$contextualRole = Middleware::getUserRoleInSelectedArea();
$selectedAreaId = $_SESSION['selected_area_id'] ?? null;

if ($isOwner) {
    // Owner ve todos los usuarios
    $users = $authManager->getAllUsers(true);
} else {
    $area = $areaManager->getById($selectedAreaId);
    $users = [];
    
    foreach ($allUsers as $user) {
        // Nunca mostrar owners a no-owners
        if ($user['role'] === 'owner') continue;
        
        if ($contextualRole === 'admin') {
            // Admin solo ve Editors de su área
            if (in_array($user['id'], $area['editors'] ?? [])) {
                $users[] = $user;
            }
        } else if ($contextualRole === 'primary_admin') {
            // Primary Admin ve Admin y Editor de su área
            if (in_array($user['id'], $area['admins'] ?? []) ||
                in_array($user['id'], $area['editors'] ?? [])) {
                $users[] = $user;
            }
        }
    }
}
```

#### 9.12.6 Validación en API de Creación

```php
// api/users.php - case 'create'
$allowedRoles = Middleware::getAllowedRolesToCreate();

if (empty($allowedRoles)) {
    jsonResponse(['success' => false, 'message' => 'No tienes permiso para crear usuarios'], 403);
}

// Validar que el rol solicitado esté permitido
if (!in_array($role, $allowedRoles)) {
    $roleLabels = [
        'primary_admin' => 'Admin Principal',
        'admin' => 'Administrador', 
        'editor' => 'Editor'
    ];
    $allowedLabels = array_map(fn($r) => $roleLabels[$r] ?? $r, $allowedRoles);
    jsonResponse([
        'success' => false, 
        'message' => 'Solo puedes crear usuarios con rol: ' . implode(', ', $allowedLabels)
    ], 403);
}
```

#### 9.12.7 Visualización Contextual en Tabla de Usuarios

La tabla de usuarios debe mostrar información contextual según el rol del usuario que la visualiza:

##### Columna "Rol" - Comportamiento por Visor:
| Visor | Qué se muestra |
|-------|----------------|
| **Owner** | **Todos los roles contextuales** del usuario en sus áreas (ej: "Admin Ppal", "Admin (2)", "Editor") |
| **Primary Admin** | Rol contextual del usuario en el área actual seleccionada |
| **Admin** | Rol contextual del usuario en el área actual seleccionada |

> **Nota**: Para Owner, si un usuario es Admin Principal en 1 área, Admin en 2 áreas y Editor en 1 área, se mostrarán badges: `Admin Ppal` `Admin (2)` `Editor`

##### Columna "Áreas Asignadas" - Comportamiento por Visor:
| Visor | Qué se muestra |
|-------|----------------|
| **Owner** | Todas las áreas del usuario con sus roles (PA/A/E) |
| **Primary Admin** | Solo el área actual seleccionada |
| **Admin** | Solo el área actual seleccionada |

##### Lista de Usuarios Visibles - Por Visor:
| Visor | Usuarios que ve |
|-------|-----------------|
| **Owner** | Todos los usuarios del sistema |
| **Primary Admin** | Admin, Editor del área actual + **sí mismo** |
| **Admin** | Editor del área actual + **sí mismo** |

**IMPORTANTE**: El usuario que inició sesión debe aparecer siempre en su propia lista con el badge "Tú".

##### Implementación en `users.php`:

```php
// Para la columna ROL:
if ($user['role'] === 'owner') {
    // Usuario Owner: mostrar badge Owner
    echo '<span class="badge bg-danger">Owner</span>';
} elseif ($isOwner) {
    // Vista de Owner: mostrar TODOS los roles contextuales del usuario
    $uniqueRoles = [];
    foreach ($userAreasList as $areaInfo) {
        $role = $areaInfo['role'];
        $uniqueRoles[$role] = ($uniqueRoles[$role] ?? 0) + 1;
    }
    // Mostrar cada rol único con contador si > 1
    foreach ($uniqueRoles as $role => $count) {
        echo "<span class='badge'>{$roleLabels[$role]}";
        if ($count > 1) echo " ({$count})";
        echo "</span>";
    }
} else {
    // Vista de PA/Admin: mostrar rol en el área actual
    $displayRole = Middleware::getUserRoleInArea($selectedAreaId, $user['id']);
    echo "<span class='badge'>{$roleLabels[$displayRole]}</span>";
}

// Incluir al usuario actual en la lista
$currentUserId = $_SESSION['user_id'];
foreach ($allUsers as $user) {
    // Siempre incluir al usuario que inició sesión
    if ($user['id'] === $currentUserId) {
        $users[] = $user;
        continue;
    }
    // ... resto del filtrado por permisos
}
```

### 9.13 Flujo de Asignación de Usuarios a Áreas (Nuevo Usuario)

#### 9.13.1 Concepto Principal

El botón **"Nuevo Usuario"** NO debe crear usuarios desde cero directamente. En su lugar, implementa un flujo de dos pasos:

1. **Paso 1 - Seleccionar Usuario Existente**: Mostrar lista de usuarios del sistema (excluyendo Owners) para asignarles un rol en el área actual.
2. **Paso 2 - Crear Usuario Nuevo**: Solo si el usuario no existe en el sistema, permitir crearlo desde cero.

Este enfoque evita duplicación de usuarios y centraliza la gestión de credenciales.

#### 9.13.2 Flujo Visual

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                     BOTÓN "NUEVO USUARIO" - FLUJO                           │
├─────────────────────────────────────────────────────────────────────────────┤
│                                                                              │
│  [+ Nuevo Usuario]                                                          │
│         │                                                                    │
│         ▼                                                                    │
│  ┌──────────────────────────────────────────────────────────────────────┐   │
│  │              MODAL: ASIGNAR USUARIO AL ÁREA                          │   │
│  ├──────────────────────────────────────────────────────────────────────┤   │
│  │                                                                      │   │
│  │  Área actual: [Centro Mateo]                                         │   │
│  │                                                                      │   │
│  │  ┌────────────────────────────────────────────────────────────────┐  │   │
│  │  │  🔍 Buscar usuario...                                          │  │   │
│  │  └────────────────────────────────────────────────────────────────┘  │   │
│  │                                                                      │   │
│  │  USUARIOS DISPONIBLES (sin asignar a esta área):                     │   │
│  │  ┌────────────────────────────────────────────────────────────────┐  │   │
│  │  │ 👤 Didier Giraldo (@didier)          [Seleccionar]             │  │   │
│  │  │ 👤 Pepito Admin (@pepiad)            [Seleccionar]             │  │   │
│  │  │ 👤 Editor Test (@pepiedi)            [Seleccionar]             │  │   │
│  │  └────────────────────────────────────────────────────────────────┘  │   │
│  │                                                                      │   │
│  │  ─────────────────── o ───────────────────                           │   │
│  │                                                                      │   │
│  │  [+ Crear Usuario Nuevo]  ← Solo si no existe en el sistema          │   │
│  │                                                                      │   │
│  └──────────────────────────────────────────────────────────────────────┘   │
│         │                                                                    │
│         ▼ (Al seleccionar usuario existente)                                │
│  ┌──────────────────────────────────────────────────────────────────────┐   │
│  │              MODAL: ASIGNAR ROL EN ÁREA                              │   │
│  ├──────────────────────────────────────────────────────────────────────┤   │
│  │                                                                      │   │
│  │  Usuario: Didier Giraldo (@didier)                                   │   │
│  │  Área: Centro Mateo                                                  │   │
│  │                                                                      │   │
│  │  Rol a asignar: [▼ Seleccionar rol ]                                 │   │
│  │                 ┌─────────────────────┐                              │   │
│  │                 │ Admin Principal     │ ← Solo si Owner              │   │
│  │                 │ Administrador       │                              │   │
│  │                 │ Editor              │                              │   │
│  │                 └─────────────────────┘                              │   │
│  │                                                                      │   │
│  │  [Cancelar]                              [Asignar Usuario]           │   │
│  │                                                                      │   │
│  └──────────────────────────────────────────────────────────────────────┘   │
│                                                                              │
└─────────────────────────────────────────────────────────────────────────────┘
```

#### 9.13.3 Diferencia entre "Nuevo Usuario" y "Editar Usuario"

| Acción | Qué hace | Modal que abre |
|--------|----------|----------------|
| **Nuevo Usuario** | Asigna un usuario existente al área actual O crea uno nuevo si no existe | Modal de selección + asignación de rol |
| **Editar Usuario** | Modifica datos de un usuario ya asignado al área | Modal de edición tradicional (nombre, email, contraseña, etc.) |

#### 9.13.4 Reglas de Negocio

1. **Usuarios mostrados en la lista de selección:**
   - Todos los usuarios del sistema EXCEPTO:
     - Usuarios con rol `owner`
     - Usuarios YA asignados al área actual (en cualquier rol)
     - El usuario que está realizando la acción

2. **Roles disponibles para asignar:**
   - Según `Middleware::getAllowedRolesToCreate()` del usuario actual
   - Owner puede asignar: `primary_admin`, `admin`, `editor`
   - Primary Admin puede asignar: `admin`, `editor`
   - Admin puede asignar: `editor`

3. **Al asignar usuario existente:**
   - NO se modifica `users.json` (el usuario ya existe)
   - SÍ se modifica `areas.json` agregando el ID del usuario al array correspondiente (`primary_admins`, `admins` o `editors`)

4. **Al crear usuario nuevo:**
   - Se crea registro en `users.json` con rol global = rol asignado
   - Se agrega al área en `areas.json`

#### 9.13.5 Estructura del Modal de Selección

```html
<!-- Modal Principal: Seleccionar o Crear Usuario -->
<div class="modal fade" id="assignUserModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-person-plus me-2"></i>Agregar Usuario al Área
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <!-- Info del área actual -->
                <div class="alert alert-info mb-3">
                    <i class="bi bi-building me-2"></i>
                    Área: <strong id="assignAreaName">Centro Mateo</strong>
                </div>
                
                <!-- Buscador -->
                <div class="mb-3">
                    <input type="text" class="form-control" id="searchAvailableUsers" 
                           placeholder="🔍 Buscar por nombre o usuario...">
                </div>
                
                <!-- Lista de usuarios disponibles -->
                <div class="available-users-list" id="availableUsersList" 
                     style="max-height: 300px; overflow-y: auto;">
                    <!-- Renderizado dinámicamente -->
                </div>
                
                <!-- Separador -->
                <div class="text-center my-3">
                    <span class="text-muted">─────────── o ───────────</span>
                </div>
                
                <!-- Botón crear nuevo -->
                <div class="text-center">
                    <button type="button" class="btn btn-outline-primary" 
                            onclick="showCreateUserForm()">
                        <i class="bi bi-person-plus me-2"></i>Crear Usuario Nuevo
                    </button>
                    <small class="d-block text-muted mt-1">
                        Si el usuario no existe en el sistema
                    </small>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Secundario: Asignar Rol (después de seleccionar usuario) -->
<div class="modal fade" id="assignRoleModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Asignar Rol</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <!-- Info del usuario seleccionado -->
                <div class="d-flex align-items-center mb-3 p-3 bg-light rounded">
                    <div id="selectedUserAvatar" class="me-3"><!-- Avatar --></div>
                    <div>
                        <strong id="selectedUserName">Nombre</strong>
                        <small class="d-block text-muted" id="selectedUserUsername">@usuario</small>
                    </div>
                </div>
                
                <input type="hidden" id="selectedUserId">
                
                <!-- Selector de rol -->
                <div class="mb-3">
                    <label class="form-label fw-bold">Rol en el área</label>
                    <select class="form-select" id="assignRoleSelect" required>
                        <option value="">Seleccionar rol...</option>
                        <!-- Opciones según permisos del usuario actual -->
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" 
                        onclick="backToUserList()">Volver</button>
                <button type="button" class="btn btn-primary" 
                        onclick="confirmAssignUser()">
                    <i class="bi bi-check-lg me-1"></i>Asignar Usuario
                </button>
            </div>
        </div>
    </div>
</div>
```

#### 9.13.6 JavaScript para el Flujo

```javascript
// Variables globales
let availableUsers = [];
let selectedUserId = null;
const allowedRoles = <?= json_encode($allowedRolesToCreate) ?>;
const currentAreaId = '<?= $selectedAreaId ?>';

// Abrir modal de selección al hacer clic en "Nuevo Usuario"
function openAssignUserModal() {
    loadAvailableUsers();
    new bootstrap.Modal(document.getElementById('assignUserModal')).show();
}

// Cargar usuarios disponibles (no asignados al área actual)
async function loadAvailableUsers() {
    const response = await fetch(`${baseUrl}/api/users.php?action=available_for_area&area_id=${currentAreaId}`);
    const data = await response.json();
    
    if (data.success) {
        availableUsers = data.users;
        renderAvailableUsers(availableUsers);
    }
}

// Renderizar lista de usuarios
function renderAvailableUsers(users) {
    const container = document.getElementById('availableUsersList');
    
    if (users.length === 0) {
        container.innerHTML = `
            <div class="text-center text-muted py-4">
                <i class="bi bi-people fs-1 d-block mb-2"></i>
                No hay usuarios disponibles para asignar.<br>
                <small>Todos los usuarios ya están asignados a esta área.</small>
            </div>
        `;
        return;
    }
    
    container.innerHTML = users.map(user => `
        <div class="user-item d-flex align-items-center justify-content-between p-2 border-bottom">
            <div class="d-flex align-items-center">
                ${user.profile_image 
                    ? `<img src="${baseUrl}/${user.profile_image}" class="rounded-circle me-3" width="40" height="40" style="object-fit:cover;">`
                    : `<div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center me-3" style="width:40px;height:40px;">${user.username.charAt(0).toUpperCase()}</div>`
                }
                <div>
                    <strong>${user.full_name || user.username}</strong>
                    <small class="d-block text-muted">@${user.username}</small>
                </div>
            </div>
            <button class="btn btn-sm btn-outline-primary" onclick="selectUserToAssign('${user.id}')">
                Seleccionar
            </button>
        </div>
    `).join('');
}

// Filtrar usuarios mientras se escribe
document.getElementById('searchAvailableUsers')?.addEventListener('input', function() {
    const query = this.value.toLowerCase();
    const filtered = availableUsers.filter(u => 
        u.username.toLowerCase().includes(query) ||
        (u.full_name || '').toLowerCase().includes(query)
    );
    renderAvailableUsers(filtered);
});

// Seleccionar usuario y mostrar modal de asignación de rol
function selectUserToAssign(userId) {
    const user = availableUsers.find(u => u.id === userId);
    if (!user) return;
    
    selectedUserId = userId;
    
    // Rellenar datos en el modal de rol
    document.getElementById('selectedUserId').value = userId;
    document.getElementById('selectedUserName').textContent = user.full_name || user.username;
    document.getElementById('selectedUserUsername').textContent = '@' + user.username;
    
    // Avatar
    const avatarContainer = document.getElementById('selectedUserAvatar');
    if (user.profile_image) {
        avatarContainer.innerHTML = `<img src="${baseUrl}/${user.profile_image}" class="rounded-circle" width="50" height="50" style="object-fit:cover;">`;
    } else {
        avatarContainer.innerHTML = `<div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center" style="width:50px;height:50px;font-size:1.5rem;">${user.username.charAt(0).toUpperCase()}</div>`;
    }
    
    // Poblar selector de roles según permisos
    const roleSelect = document.getElementById('assignRoleSelect');
    roleSelect.innerHTML = '<option value="">Seleccionar rol...</option>';
    
    const roleLabels = {
        'primary_admin': 'Admin Principal',
        'admin': 'Administrador',
        'editor': 'Editor'
    };
    
    allowedRoles.forEach(role => {
        roleSelect.innerHTML += `<option value="${role}">${roleLabels[role]}</option>`;
    });
    
    // Cerrar modal de selección, abrir modal de rol
    bootstrap.Modal.getInstance(document.getElementById('assignUserModal')).hide();
    new bootstrap.Modal(document.getElementById('assignRoleModal')).show();
}

// Volver a la lista de usuarios
function backToUserList() {
    bootstrap.Modal.getInstance(document.getElementById('assignRoleModal')).hide();
    new bootstrap.Modal(document.getElementById('assignUserModal')).show();
}

// Confirmar asignación
async function confirmAssignUser() {
    const userId = document.getElementById('selectedUserId').value;
    const role = document.getElementById('assignRoleSelect').value;
    
    if (!role) {
        showToast('Selecciona un rol', 'warning');
        return;
    }
    
    const response = await fetch(`${baseUrl}/api/users.php`, {
        method: 'POST',
        headers: { 
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken
        },
        body: JSON.stringify({
            action: 'assign_to_area',
            user_id: userId,
            area_id: currentAreaId,
            role: role,
            csrf_token: csrfToken
        })
    });
    
    const data = await response.json();
    
    if (data.success) {
        showToast('Usuario asignado exitosamente', 'success');
        bootstrap.Modal.getInstance(document.getElementById('assignRoleModal')).hide();
        location.reload();
    } else {
        showToast(data.message || 'Error al asignar usuario', 'error');
    }
}

// Mostrar formulario de creación de usuario nuevo
function showCreateUserForm() {
    bootstrap.Modal.getInstance(document.getElementById('assignUserModal')).hide();
    // Abrir modal de creación tradicional
    openCreateUserModal();
}
```

#### 9.13.7 Endpoint API: assign_to_area

```php
// api/users.php - Nuevo case
case 'assign_to_area':
    Middleware::requireCsrf($input);
    
    // Verificar permisos
    if (!Middleware::canCreateUsers()) {
        jsonResponse(['success' => false, 'message' => 'No tienes permiso para asignar usuarios'], 403);
    }
    
    $userId = $input['user_id'] ?? '';
    $areaId = $input['area_id'] ?? '';
    $role = $input['role'] ?? '';
    
    // Validaciones
    if (empty($userId) || empty($areaId) || empty($role)) {
        jsonResponse(['success' => false, 'message' => 'Datos incompletos'], 400);
    }
    
    // Verificar que el rol esté permitido
    $allowedRoles = Middleware::getAllowedRolesToCreate();
    if (!in_array($role, $allowedRoles)) {
        jsonResponse(['success' => false, 'message' => 'No puedes asignar ese rol'], 403);
    }
    
    // Verificar que el usuario no sea Owner
    $targetUser = $authManager->getUserById($userId);
    if (!$targetUser || $targetUser['role'] === 'owner') {
        jsonResponse(['success' => false, 'message' => 'Usuario no válido'], 400);
    }
    
    // Verificar acceso al área
    if (!Middleware::isOwner()) {
        $userAreas = Middleware::getAreasForUserCreation();
        $areaIds = array_column($userAreas, 'id');
        if (!in_array($areaId, $areaIds)) {
            jsonResponse(['success' => false, 'message' => 'No tienes acceso a esa área'], 403);
        }
    }
    
    // Asignar usuario al área según el rol
    $areaManager = new AreaManager();
    
    switch ($role) {
        case 'primary_admin':
            $result = $areaManager->addPrimaryAdmin($areaId, $userId);
            break;
        case 'admin':
            $result = $areaManager->addAdmin($areaId, $userId);
            break;
        case 'editor':
            $result = $areaManager->addEditor($areaId, $userId);
            break;
        default:
            jsonResponse(['success' => false, 'message' => 'Rol no válido'], 400);
    }
    
    jsonResponse($result);
    break;

// Endpoint para obtener usuarios disponibles para asignar a un área
case 'available_for_area':
    $areaId = $_GET['area_id'] ?? '';
    
    if (empty($areaId)) {
        jsonResponse(['success' => false, 'message' => 'Área no especificada'], 400);
    }
    
    $areaManager = new AreaManager();
    $area = $areaManager->getById($areaId);
    
    if (!$area) {
        jsonResponse(['success' => false, 'message' => 'Área no encontrada'], 404);
    }
    
    // Obtener IDs de usuarios ya asignados al área
    $assignedIds = array_merge(
        $area['primary_admins'] ?? [],
        $area['admins'] ?? [],
        $area['editors'] ?? []
    );
    
    // Obtener todos los usuarios excepto owners y ya asignados
    $allUsers = $authManager->getAllUsers(true);
    $currentUserId = $_SESSION['user_id'];
    
    $availableUsers = array_filter($allUsers, function($user) use ($assignedIds, $currentUserId) {
        // Excluir owners
        if ($user['role'] === 'owner') return false;
        // Excluir ya asignados
        if (in_array($user['id'], $assignedIds)) return false;
        // Excluir usuario actual
        if ($user['id'] === $currentUserId) return false;
        // Solo usuarios activos
        if (!($user['active'] ?? true)) return false;
        
        return true;
    });
    
    // Limpiar datos sensibles
    $safeUsers = array_map(function($user) {
        return [
            'id' => $user['id'],
            'username' => $user['username'],
            'full_name' => $user['full_name'] ?? '',
            'email' => $user['email'],
            'profile_image' => $user['profile_image'] ?? null
        ];
    }, array_values($availableUsers));
    
    jsonResponse(['success' => true, 'users' => $safeUsers]);
    break;
```

#### 9.13.8 Resumen de Cambios Necesarios

| Archivo | Cambio |
|---------|--------|
| `users.php` | Reemplazar botón "Nuevo Usuario" para abrir `assignUserModal`. Agregar modales de selección y asignación de rol. |
| `api/users.php` | Agregar cases `assign_to_area` y `available_for_area`. |
| `includes/AreaManager.php` | Verificar que `addPrimaryAdmin()`, `addAdmin()`, `addEditor()` existan y funcionen. |

---

## Fase 9.14: Estados de Vehículos y Gestión de Baja/Transferencia

### 9.14.1 Estados de Vehículos

El sistema maneja los siguientes estados para vehículos:

| Estado | Código | Descripción | Acciones Permitidas |
|--------|--------|-------------|---------------------|
| **Disponible** | `available` | Vehículo listo para uso | Crear rentas, programar mantenimientos |
| **En Uso** | `rented` | Vehículo en una salida activa | Solo ver, registrar retorno |
| **En Mantenimiento** | `maintenance` | Vehículo en taller/reparación | Solo ver, completar mantenimiento |
| **No Disponible** | `unavailable` | Vehículo dado de baja o vendido | **Solo lectura de historial** |

### 9.14.2 Estado "No Disponible" (Dado de Baja)

#### Concepto

Un vehículo marcado como **"No Disponible"** representa un activo que ya no forma parte de la flota operativa (vendido, siniestrado, obsoleto, etc.), pero cuyo historial debe conservarse para efectos de auditoría y reportes.

#### Características

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                    VEHÍCULO NO DISPONIBLE                                   │
├─────────────────────────────────────────────────────────────────────────────┤
│                                                                              │
│  ✅ Lo que SÍ puede hacer:                                                  │
│  ─────────────────────────                                                  │
│  • Ver en listado con badge "No Disponible" (color gris/rojo)              │
│  • Consultar historial completo de rentas                                   │
│  • Consultar historial completo de mantenimientos                           │
│  • Incluir en reportes históricos                                           │
│  • Exportar datos a CSV/PDF                                                 │
│  • Ver fotos y documentación                                                │
│                                                                              │
│  ❌ Lo que NO puede hacer:                                                  │
│  ─────────────────────────                                                  │
│  • Crear nuevas rentas/salidas                                              │
│  • Programar nuevos mantenimientos                                          │
│  • Asignar a nuevas áreas                                                   │
│  • Modificar datos del vehículo (excepto restaurar a disponible)           │
│                                                                              │
│  📋 Información adicional requerida al dar de baja:                         │
│  ─────────────────────────────────────────────────────                      │
│  • Motivo de baja: Venta | Siniestro | Obsolescencia | Otro                │
│  • Fecha de baja                                                            │
│  • Notas/Observaciones                                                      │
│  • Kilometraje final                                                        │
│                                                                              │
└─────────────────────────────────────────────────────────────────────────────┘
```

#### Implementación en vehicles.json

```json
{
    "id": "vehicle_40e397",
    "plate": "ABC-123",
    "brand": "Toyota",
    "model": "Hilux",
    "year": 2020,
    "status": "unavailable",
    "area_id": "682c2695244f3",
    "mileage": 125000,
    "unavailable_info": {
        "reason": "sold",
        "reason_label": "Vendido",
        "date": "2025-12-01",
        "final_mileage": 125000,
        "notes": "Vendido a tercero por renovación de flota",
        "marked_by": "user_ba06a3",
        "marked_at": "2025-12-01T10:30:00-05:00"
    },
    "active": true
}
```

#### Motivos de Baja Predefinidos

```php
public static function getUnavailableReasons(): array
{
    return [
        'sold' => 'Vendido',
        'accident' => 'Siniestro/Accidente',
        'obsolete' => 'Obsoleto/Fin de vida útil',
        'donated' => 'Donado',
        'transferred_external' => 'Transferido a otra organización',
        'other' => 'Otro motivo'
    ];
}
```

#### Flujo de Dar de Baja

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                    FLUJO: DAR DE BAJA VEHÍCULO                              │
├─────────────────────────────────────────────────────────────────────────────┤
│                                                                              │
│  1. Usuario (Owner/Admin) hace clic en "Dar de Baja" en acciones            │
│         │                                                                    │
│         ▼                                                                    │
│  2. Sistema valida que el vehículo NO tenga:                                │
│     • Rentas activas (status = 'in_progress')                               │
│     • Mantenimientos en progreso (status = 'in_progress')                   │
│         │                                                                    │
│         ▼ (Si tiene pendientes → Mostrar error)                             │
│  3. Modal de confirmación con campos:                                       │
│     ┌──────────────────────────────────────────────────────────────┐        │
│     │  ⚠️ Dar de Baja: Toyota Hilux (ABC-123)                      │        │
│     │                                                               │        │
│     │  Motivo: [▼ Seleccionar motivo ]                             │        │
│     │          • Vendido                                            │        │
│     │          • Siniestro/Accidente                                │        │
│     │          • Obsoleto                                           │        │
│     │          • Otro                                               │        │
│     │                                                               │        │
│     │  Kilometraje final: [125000] km                               │        │
│     │                                                               │        │
│     │  Notas: [_________________________________]                   │        │
│     │                                                               │        │
│     │  ⚠️ Esta acción marcará el vehículo como no disponible.      │        │
│     │  El historial se conservará pero no podrá registrar nuevas   │        │
│     │  operaciones.                                                 │        │
│     │                                                               │        │
│     │  [Cancelar]                    [Confirmar Baja]               │        │
│     └──────────────────────────────────────────────────────────────┘        │
│         │                                                                    │
│         ▼                                                                    │
│  4. Sistema actualiza vehículo:                                             │
│     • status = 'unavailable'                                                │
│     • unavailable_info = { reason, date, notes, ... }                       │
│                                                                              │
└─────────────────────────────────────────────────────────────────────────────┘
```

#### UI: Contador "No Disponibles" en Dashboard y Vehículos

```html
<!-- Tarjetas de estadísticas en vehicles.php y dashboard.php -->
<div class="row g-3 mb-4">
    <div class="col-md col-6">
        <div class="card stat-card">
            <div class="card-body text-center">
                <i class="bi bi-car-front fs-2 text-primary"></i>
                <h3 class="mb-0" id="totalVehicles">12</h3>
                <small class="text-muted">Total</small>
            </div>
        </div>
    </div>
    <div class="col-md col-6">
        <div class="card stat-card">
            <div class="card-body text-center">
                <i class="bi bi-check-circle fs-2 text-success"></i>
                <h3 class="mb-0" id="availableVehicles">8</h3>
                <small class="text-muted">Disponibles</small>
            </div>
        </div>
    </div>
    <div class="col-md col-6">
        <div class="card stat-card">
            <div class="card-body text-center">
                <i class="bi bi-arrow-repeat fs-2 text-info"></i>
                <h3 class="mb-0" id="rentedVehicles">2</h3>
                <small class="text-muted">En Uso</small>
            </div>
        </div>
    </div>
    <div class="col-md col-6">
        <div class="card stat-card">
            <div class="card-body text-center">
                <i class="bi bi-tools fs-2 text-warning"></i>
                <h3 class="mb-0" id="maintenanceVehicles">1</h3>
                <small class="text-muted">Mantenimiento</small>
            </div>
        </div>
    </div>
    <!-- NUEVO: No Disponibles -->
    <div class="col-md col-6">
        <div class="card stat-card">
            <div class="card-body text-center">
                <i class="bi bi-x-circle fs-2 text-secondary"></i>
                <h3 class="mb-0" id="unavailableVehicles">1</h3>
                <small class="text-muted">No Disponibles</small>
            </div>
        </div>
    </div>
</div>
```

#### Filtro en Tabla de Vehículos

Agregar opción para mostrar/ocultar vehículos no disponibles:

```html
<!-- Filtro adicional en vehicles.php -->
<div class="form-check form-switch mb-3">
    <input class="form-check-input" type="checkbox" id="showUnavailable" checked>
    <label class="form-check-label" for="showUnavailable">
        Mostrar vehículos dados de baja
    </label>
</div>
```

#### Restaurar Vehículo (Reactivar)

Solo Owner puede restaurar un vehículo dado de baja a estado "Disponible":

```php
case 'restore':
    Middleware::requireRole('owner');
    
    $vehicleId = $input['id'] ?? '';
    $vehicle = $vehicleManager->getById($vehicleId);
    
    if (!$vehicle || $vehicle['status'] !== 'unavailable') {
        jsonResponse(['success' => false, 'message' => 'Vehículo no válido'], 400);
    }
    
    // Restaurar a disponible y limpiar info de baja
    $result = $vehicleManager->update($vehicleId, [
        'status' => 'available',
        'unavailable_info' => null
    ]);
    
    jsonResponse($result);
    break;
```

### 9.14.3 Transferencia de Vehículos entre Áreas

#### Concepto

Un vehículo puede ser **transferido** de un área a otra, conservando todo su historial. El historial permanece vinculado al vehículo (por `vehicle_id`), no al área.

#### Reglas de Negocio

1. **Solo Owner** puede transferir vehículos entre áreas (visión global del sistema).
2. El vehículo debe estar en estado `available` (no puede transferirse si está en uso o mantenimiento).
3. El historial de rentas y mantenimientos **se conserva** intacto.
4. Se registra un log de la transferencia en el vehículo.

#### Implementación

```json
// Estructura en vehicles.json
{
    "id": "vehicle_40e397",
    "plate": "ABC-123",
    "area_id": "682c2695244f4",
    "transfer_history": [
        {
            "from_area_id": "682c2695244f3",
            "from_area_name": "Centro Mateo",
            "to_area_id": "682c2695244f4",
            "to_area_name": "Hadime Raíces",
            "transferred_by": "user_ba06a3",
            "transferred_at": "2025-12-01T15:00:00-05:00",
            "reason": "Reasignación por necesidades operativas"
        }
    ]
}
```

#### Flujo de Transferencia

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                    FLUJO: TRANSFERIR VEHÍCULO                               │
├─────────────────────────────────────────────────────────────────────────────┤
│                                                                              │
│  1. Owner hace clic en "Transferir" en menú de acciones del vehículo       │
│         │                                                                    │
│         ▼                                                                    │
│  2. Sistema valida:                                                         │
│     • Usuario es Owner                                                      │
│     • Vehículo está en estado 'available'                                   │
│     • No tiene rentas activas                                               │
│         │                                                                    │
│         ▼                                                                    │
│  3. Modal de transferencia:                                                 │
│     ┌──────────────────────────────────────────────────────────────┐        │
│     │  🚗 Transferir: Toyota Hilux (ABC-123)                       │        │
│     │                                                               │        │
│     │  Área actual: Centro Mateo                                    │        │
│     │                                                               │        │
│     │  Transferir a: [▼ Seleccionar área destino ]                 │        │
│     │                • Hadime Raíces                                │        │
│     │                • Hadime Más                                   │        │
│     │                • Hadime Junior                                │        │
│     │                                                               │        │
│     │  Motivo (opcional): [_________________________]               │        │
│     │                                                               │        │
│     │  ℹ️ El historial de rentas y mantenimientos se conservará.   │        │
│     │                                                               │        │
│     │  [Cancelar]                    [Transferir Vehículo]          │        │
│     └──────────────────────────────────────────────────────────────┘        │
│         │                                                                    │
│         ▼                                                                    │
│  4. Sistema actualiza:                                                      │
│     • vehicles.json: area_id = nueva área                                   │
│     • vehicles.json: push a transfer_history                                │
│     • areas.json: mover vehicle_id de área origen a área destino           │
│                                                                              │
└─────────────────────────────────────────────────────────────────────────────┘
```

#### Endpoint API: transfer

```php
// api/vehicles.php
case 'transfer':
    // Solo Owner puede transferir
    Middleware::requireRole('owner');
    Middleware::requireCsrf($input);
    
    $vehicleId = $input['id'] ?? '';
    $targetAreaId = $input['target_area_id'] ?? '';
    $reason = trim($input['reason'] ?? '');
    
    // Validaciones
    $vehicle = $vehicleManager->getById($vehicleId);
    if (!$vehicle) {
        jsonResponse(['success' => false, 'message' => 'Vehículo no encontrado'], 404);
    }
    
    if ($vehicle['status'] !== 'available') {
        jsonResponse(['success' => false, 'message' => 'Solo se pueden transferir vehículos disponibles'], 400);
    }
    
    $targetArea = $areaManager->getById($targetAreaId);
    if (!$targetArea) {
        jsonResponse(['success' => false, 'message' => 'Área destino no encontrada'], 404);
    }
    
    if ($vehicle['area_id'] === $targetAreaId) {
        jsonResponse(['success' => false, 'message' => 'El vehículo ya está en esa área'], 400);
    }
    
    // Obtener área origen
    $sourceArea = $areaManager->getById($vehicle['area_id']);
    
    // Registrar transferencia
    $transferRecord = [
        'from_area_id' => $vehicle['area_id'],
        'from_area_name' => $sourceArea['name'] ?? 'Desconocida',
        'to_area_id' => $targetAreaId,
        'to_area_name' => $targetArea['name'],
        'transferred_by' => $_SESSION['user_id'],
        'transferred_at' => date('c'),
        'reason' => $reason
    ];
    
    $transferHistory = $vehicle['transfer_history'] ?? [];
    $transferHistory[] = $transferRecord;
    
    // Actualizar vehículo
    $vehicleManager->update($vehicleId, [
        'area_id' => $targetAreaId,
        'transfer_history' => $transferHistory
    ]);
    
    // Actualizar áreas (mover vehículo de una a otra)
    $areaManager->unassignVehicle($vehicleId); // Remover de área origen
    $areaManager->assignVehicle($targetAreaId, $vehicleId); // Agregar a área destino
    
    jsonResponse([
        'success' => true, 
        'message' => "Vehículo transferido a {$targetArea['name']}"
    ]);
    break;
```

#### Visualización del Historial de Transferencias

En el modal de detalles del vehículo, mostrar sección de historial de transferencias:

```html
<!-- En modal de detalles de vehículo -->
<?php if (!empty($vehicle['transfer_history'])): ?>
<div class="mt-4">
    <h6 class="fw-bold">
        <i class="bi bi-arrow-left-right me-2"></i>Historial de Transferencias
    </h6>
    <div class="table-responsive">
        <table class="table table-sm">
            <thead>
                <tr>
                    <th>Fecha</th>
                    <th>De</th>
                    <th>A</th>
                    <th>Motivo</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach (array_reverse($vehicle['transfer_history']) as $transfer): ?>
                <tr>
                    <td><?= date('d/m/Y', strtotime($transfer['transferred_at'])) ?></td>
                    <td><?= htmlspecialchars($transfer['from_area_name']) ?></td>
                    <td><?= htmlspecialchars($transfer['to_area_name']) ?></td>
                    <td><?= htmlspecialchars($transfer['reason'] ?: '-') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
```

### 9.14.4 Permisos por Rol

| Acción | Owner | Primary Admin | Admin | Editor |
|--------|-------|---------------|-------|--------|
| Ver vehículos no disponibles | ✅ | ✅ | ✅ | ✅ |
| Dar de baja vehículo | ✅ | ✅ | ✅ | ❌ |
| Restaurar vehículo | ✅ | ❌ | ❌ | ❌ |
| Transferir vehículo entre áreas | ✅ | ❌ | ❌ | ❌ |
| Ver historial de transferencias | ✅ | ✅ | ✅ | ✅ |

### 9.14.5 Resumen de Cambios Necesarios

| Archivo | Cambio |
|---------|--------|
| `vehicles.json` | Agregar campos `unavailable_info` y `transfer_history` |
| `VehicleManager.php` | Agregar métodos `markUnavailable()`, `restore()`, `getUnavailableReasons()`, `getStats()` con contador de no disponibles |
| `api/vehicles.php` | Agregar cases `mark_unavailable`, `restore`, `transfer` |
| `vehicles.php` | Agregar tarjeta "No Disponibles", filtro checkbox, modal de baja, modal de transferencia |
| `dashboard.php` | Agregar contador "No Disponibles" en estadísticas |
| `AreaManager.php` | Verificar métodos `assignVehicle()`, `unassignVehicle()` |

### 9.15 Modal de Ver Usuario - Resumen de Perfil y Áreas

#### 9.15.1 Objetivo

Agregar un botón de **"Ver"** (icono ojo) en la columna de acciones de la tabla de usuarios que muestre un modal con el resumen completo del perfil del usuario, incluyendo todas las áreas y roles que tiene asignados.

#### 9.15.2 Reglas de Visualización (RBAC)

| Visor | Qué puede ver |
|-------|---------------|
| **Owner** | Perfil completo de cualquier usuario + todas sus áreas y roles |
| **Primary Admin** | Perfil de Admin/Editor de su área + áreas donde tiene asignación (solo su área actual) |
| **Admin** | Perfil de Editor de su área + área actual únicamente |
| **Editor** | Solo su propio perfil |

#### 9.15.3 Contenido del Modal

El modal debe mostrar:

1. **Sección Izquierda (30%)**:
   - Imagen de perfil (o avatar por defecto)
   - Nombre completo
   - Username (@usuario)
   - Badge de rol global
   - Badge de estado (Activo/Inactivo)

2. **Sección Derecha (70%)**:
   - **Información Personal:**
     - Email
     - Teléfono
     - Fecha de creación
     - Último acceso
   
   - **Áreas Asignadas** (tabla):
     - Nombre del área (con badge de color)
     - Rol en esa área (Primary Admin, Admin, Editor)

3. **Footer:**
   - Botón "Cerrar"
   - Botón "Editar" (abre modal de edición)

#### 9.15.4 Estructura del Modal

```html
<!-- Modal de Ver Usuario -->
<div class="modal fade" id="viewUserModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title">
                    <i class="bi bi-person-badge me-2"></i>Perfil del Usuario
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="viewUserContent">
                <!-- Contenido cargado dinámicamente -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                <button type="button" class="btn btn-primary" id="editFromViewBtn">
                    <i class="bi bi-pencil me-1"></i>Editar
                </button>
            </div>
        </div>
    </div>
</div>
```

#### 9.15.5 Función JavaScript viewUser()

```javascript
async function viewUser(userId) {
    const response = await fetch(`${baseUrl}/api/users.php?action=get&id=${userId}`);
    const data = await response.json();
    
    if (!data.success) {
        showAlert(data.message, 'danger');
        return;
    }
    
    const user = data.user;
    const roleLabels = {
        'owner': { label: 'Propietario', color: 'danger', icon: 'shield-fill' },
        'primary_admin': { label: 'Admin Principal', color: 'primary', icon: 'shield-lock-fill' },
        'admin': { label: 'Administrador', color: 'warning', icon: 'shield-check' },
        'editor': { label: 'Editor', color: 'info', icon: 'pencil-square' }
    };
    
    // Construir HTML de áreas asignadas
    let areasHtml = '';
    if (user.assigned_areas && user.assigned_areas.length > 0) {
        areasHtml = `
            <table class="table table-sm">
                <thead><tr><th>Área</th><th>Rol en el Área</th></tr></thead>
                <tbody>
                    ${user.assigned_areas.map(area => `
                        <tr>
                            <td><span class="badge" style="background-color: ${area.color}">${area.name}</span></td>
                            <td><span class="badge bg-${roleLabels[area.role].color}">${roleLabels[area.role].label}</span></td>
                        </tr>
                    `).join('')}
                </tbody>
            </table>
        `;
    }
    
    // Renderizar contenido del modal...
}
```

#### 9.15.6 API: Endpoint get (actualizado)

El endpoint `api/users.php?action=get&id=xxx` debe incluir:

```php
// Agregar color del área en assigned_areas
foreach ($allAreas as $area) {
    if (in_array($userId, $area['primary_admins'] ?? [])) {
        $userAreas[] = [
            'id' => $area['id'], 
            'name' => $area['name'], 
            'role' => 'primary_admin', 
            'color' => $area['color'] ?? '#6c757d'
        ];
    }
    // ... similar para admin y editor
}
```

#### 9.15.7 Botón en Tabla de Usuarios

```html
<div class="btn-group">
    <button type="button" class="btn btn-sm btn-outline-info" 
            onclick="viewUser('<?= $user['id'] ?>')" title="Ver detalles">
        <i class="bi bi-eye"></i>
    </button>
    <button type="button" class="btn btn-sm btn-outline-primary" 
            onclick="openEditModal('<?= $user['id'] ?>')" title="Editar">
        <i class="bi bi-pencil"></i>
    </button>
    <!-- ... otros botones -->
</div>
```

#### 9.15.8 Archivos a Modificar

| Archivo | Cambio |
|---------|--------|
| `users.php` | Agregar botón "Ver" en acciones, agregar `viewUserModal`, agregar función `viewUser()` |
| `api/users.php` | Agregar `color` a cada área en `assigned_areas` del endpoint `get` |

---

## Fase 10: Sistema de Rentas y Salidas de Vehículos (Mejorado)

### 10.1 Objetivo

Registrar y controlar todas las salidas de vehículos, devoluciones y consumo de kilometraje, manteniendo un historial detallado por área y vehículo. Soporta tres tipos de salida: **Renta** (cliente externo con tarifa), **Diligencia** (uso interno con destinos predefinidos) y **Otro** (uso libre).

### 10.2 Tipos de Salida

| Tipo | Código | Descripción | Campos Requeridos |
|------|--------|-------------|-------------------|
| **Renta** | `rental` | Salida a cliente externo con cobro por km | Cliente, tarifa/km, km inicial |
| **Diligencia** | `errand` | Salida interna para gestiones de la organización | Responsable, destino, propósito, km inicial |
| **Otro** | `other` | Cualquier otro uso del vehículo | Responsable, descripción, km inicial |

### 10.3 Especificaciones Funcionales

#### 10.3.1 Listado Principal (`rentals.php`)

- DataTable filtrado por área/vehículo seleccionado
- Filtros por tipo de salida y estado
- Badges de colores según tipo: Verde (Renta), Azul (Diligencia), Gris (Otro)
- Acciones rápidas: Ver, Editar, Check-in, Cancelar

#### 10.3.2 Modal de Nueva Salida (Check-out)

**Selector de Tipo de Salida (3 botones grandes):**
```html
<div class="row g-2" id="tripTypeSelector">
    <div class="col-4">
        <button type="button" class="btn btn-success w-100 py-3 trip-type-btn active" data-type="rental">
            <i class="bi bi-cash-stack d-block fs-3 mb-1"></i>
            <span class="fw-bold">Renta</span>
        </button>
    </div>
    <div class="col-4">
        <button type="button" class="btn btn-outline-info w-100 py-3 trip-type-btn" data-type="errand">
            <i class="bi bi-signpost-2 d-block fs-3 mb-1"></i>
            <span class="fw-bold">Diligencia</span>
        </button>
    </div>
    <div class="col-4">
        <button type="button" class="btn btn-outline-secondary w-100 py-3 trip-type-btn" data-type="other">
            <i class="bi bi-three-dots d-block fs-3 mb-1"></i>
            <span class="fw-bold">Otro</span>
        </button>
    </div>
</div>
```

**Secciones Dinámicas según Tipo:**

| Tipo | Sección Visible | Campos |
|------|-----------------|--------|
| `rental` | Datos del Cliente | Nombre*, Teléfono, Email, Documento/Licencia |
| `errand` | Información del Viaje | Responsable*, Destino (select), Propósito (select) |
| `other` | Información del Viaje | Responsable*, Descripción adicional |

**Datos de Salida (siempre visibles):**
- Fecha y hora de salida
- Kilometraje inicial (auto-poblado desde vehículo)
- Tarifa/Km (solo para tipo `rental`)
- Nivel de combustible inicial
- Notas de salida

#### 10.3.3 Modal de Check-in (Retorno)

**Información del Viaje:**
- Selector de salida activa (para abrir desde botón general)
- Resumen: Vehículo, Cliente/Responsable, Km inicial

**Datos de Retorno:**
- Fecha y hora de retorno
- Kilometraje final (validación: >= km inicial)
- Nivel de combustible final

**Cálculo de Costos (solo para tipo `rental`):**
```
┌─────────────────────────────────────────────────────────┐
│  Km Recorridos    │  Tarifa/Km    │  Costo Renta        │
│  155 km           │  $8.50        │  $1,317.50          │
├─────────────────────────────────────────────────────────┤
│  Aportes Adicionales (+)      │  Gastos a Reembolsar (-) │
│  $_____ [gasolina, peajes]    │  $_____ [descuento]      │
├─────────────────────────────────────────────────────────┤
│  TOTAL A PAGAR:                              $1,317.50  │
└─────────────────────────────────────────────────────────┘
```

**Gastos del Vehículo (para `errand` y `other`):**
- Combustible
- Aceite
- Líquido limpiavidrios
- Accesorios del vehículo
- Otros gastos
- Notas de retorno

#### 10.3.4 Permisos RBAC

| Rol | Crear Salida | Editar | Check-in | Cancelar | Ver Todas |
|-----|--------------|--------|----------|----------|-----------|
| Owner | ✅ Todas | ✅ Todas | ✅ Todas | ✅ Todas | ✅ Global |
| Primary Admin | ✅ Sus áreas | ✅ Sus áreas | ✅ Sus áreas | ✅ Sus áreas | ✅ Sus áreas |
| Admin | ✅ Sus áreas | ✅ Sus áreas | ✅ Sus áreas | ✅ Sus áreas | ✅ Sus áreas |
| Editor | ✅ Sus áreas | ✅ Solo propias | ✅ Solo propias | ❌ | ✅ Sus áreas |
| Driver | ✅ Su vehículo | ❌ | ✅ Solo propias | ❌ | ✅ Solo propias |

### 10.4 Configuración de Salidas (Diligencias)

#### 10.4.1 Archivo de Configuración (`data/trip_config.json`)

```json
{
    "destinations": [
        "Aeropuerto",
        "Terminal",
        "Ciudad",
        "La Forja",
        "Reto",
        "Punto Vida",
        "La Cantera",
        "Casa de Dios",
        "Hacedores de Paz",
        "Otra Iglesia"
    ],
    "purposes": [
        "Compras",
        "Ministerio",
        "Viaje",
        "Misiones",
        "Recoger",
        "Llevar",
        "Iglesia",
        "Otro"
    ],
    "vehicle_expenses": [
        "Combustible",
        "Aceite",
        "Líquido limpiavidrios",
        "Accesorios del vehículo",
        "Peajes",
        "Parqueadero",
        "Otros"
    ],
    "allow_custom_destination": true,
    "allow_custom_purpose": true
}
```

#### 10.4.2 Gestión desde Panel de Administración

**Acceso:** `settings.php` → Sección "Configuración de Salidas" (Solo Owner)

**Funcionalidades:**
- Agregar, editar y eliminar destinos
- Agregar, editar y eliminar propósitos
- Reordenar elementos (drag & drop)
- Toggle para permitir valores personalizados

#### 10.4.3 Clase TripConfigManager

```php
// includes/TripConfigManager.php
class TripConfigManager {
    private string $configFile;
    
    public function __construct() {
        $this->configFile = ROOT_PATH . '/data/trip_config.json';
    }
    
    public function getDestinations(): array
    public function getPurposes(): array
    public function getVehicleExpenses(): array
    public function addDestination(string $destination): array
    public function removeDestination(string $destination): array
    public function addPurpose(string $purpose): array
    public function removePurpose(string $purpose): array
    public function updateConfig(array $config): array
}
```

### 10.5 Sistema de Conductor Asignado (Driver)

#### 10.5.1 Nuevo Rol: Driver

**Características:**
- Rol especial para conductores de vehículos de la organización
- Asignado a un vehículo específico (Cada vehiculo tiene un solo driver)
- Acceso simplificado vía QR o enlace directo
- Solo puede registrar salidas tipo `errand` u `other`
- No puede ver datos de rentas ni tarifas

**Estructura en `users.json`:**
```json
{
    "id": "user_driver_001",
    "username": "conductor_camioneta",
    "name": "Juan Pérez",
    "email": "juan@empresa.com",
    "password": "$2y$10$...",
    "role": "driver",
    "assigned_vehicle_id": "vehicle_40e397",
    "area_id": "682c2695244f3",
    "active": true,
    "profile_image": null,
    "created_at": "2025-12-01T10:00:00-05:00"
}
```

#### 10.5.2 Asignación de Conductor a Vehículo

**En `vehicles.json`:**
```json
{
    "id": "vehicle_40e397",
    "assigned_driver_id": "user_driver_001",
    "qr_code": "VH-40E397-QR",
    // ... otros campos
}
```

**En el formulario de vehículo (`vehicles.php`):**
- Select para asignar conductor (usuarios con rol `driver` del área)
- Botón para generar/regenerar código QR
- Previsualización del QR para imprimir

#### 10.5.3 Acceso Móvil vía QR (`driver-checkout.php`)

**URL del QR:** `{BASE_URL}/driver-checkout.php?v={vehicle_id}&token={qr_token}`

**Flujo de Usuario:**

1. **Escaneo QR** → Redirige a página móvil optimizada
2. **Login Simplificado** → Solo usuario y contraseña (recordar sesión opcional)
3. **Dashboard del Conductor:**
   - Ver estado actual del vehículo
   - Botón grande "Nueva Salida" o "Registrar Retorno" según estado

#### 10.5.3.1 Formulario de Salida - Comportamiento Dinámico por Tipo

El formulario de salida tiene **comportamiento diferenciado** según el tipo de salida seleccionado:

**Estructura de Secciones (5 tarjetas en total):**
| Sección | Campo Backend | Descripción |
|---------|---------------|-------------|
| Tipo de Salida | `trip_type` | Radio buttons (tarjetas): Renta, Diligencia, Otro |
| Destino y Propósito | `destination`, `purpose` | Selects con opciones predefinidas |
| Datos de Salida | `departure_odometer`, `departure_fuel`, `departure_condition` | Kilometraje, Combustible, Condición |
| Responsable | `responsible_name`, `responsible_phone` | SIEMPRE OCULTA (valores automáticos) |
| Cliente | `client_name`, `client_phone` | Solo visible para RENTA |
| Notas | `notes` | Campo opcional de observaciones |

**IMPORTANTE - Campos Separados:**
- **`responsible_name` / `responsible_phone`:** Para uso interno (Diligencia/Otro) - SIEMPRE OCULTA
- **`client_name` / `client_phone`:** Para identificar al cliente que renta - Solo visible en RENTA

**Comportamiento según Tipo:**

| Tipo | Destino/Propósito | Responsable | Cliente | Valores Predeterminados |
|------|-------------------|-------------|---------|-------------------------|
| **Renta** | OCULTA | OCULTA | VISIBLE | destination="Renta", purpose="Rentado", responsible_name="Conductor" |
| **Diligencia** | VISIBLE | OCULTA | OCULTA | responsible_name="Conductor", client_name="Conductor" |
| **Otro** | VISIBLE | OCULTA | OCULTA | responsible_name="Conductor", client_name="Conductor" |

**Detalle por Tipo de Salida:**

##### Tipo: RENTA
- **Tarjeta Destino/Propósito:** OCULTA
  - Valores automáticos: `destination="Renta"`, `purpose="Rentado"`
- **Tarjeta Datos de Salida:** VISIBLE
  - Kilometraje de Salida * (`departure_odometer`)
  - Nivel de Combustible * (`departure_fuel`)
  - Condición del Vehículo (`departure_condition`)
- **Tarjeta Responsable:** OCULTA
  - Valor automático: `responsible_name="Conductor"`, `responsible_phone=""`
- **Tarjeta Cliente:** VISIBLE
  - Nombre del Cliente * (`client_name`) - Campo vacío, obligatorio
  - Teléfono de Contacto (`client_phone`)
  - Icono: `bi-person-badge`
  - Ayuda: `showHelp('cliente')`
- **Tarjeta Notas:** VISIBLE (opcional)

##### Tipo: DILIGENCIA u OTRO
- **Tarjeta Destino/Propósito:** VISIBLE
  - Destino * (`destination`) - Lista predefinida + "Otro"
  - Propósito * (`purpose`) - Lista predefinida + "Otro"
- **Tarjeta Datos de Salida:** VISIBLE
  - Kilometraje de Salida * (`departure_odometer`)
  - Nivel de Combustible * (`departure_fuel`)
  - Condición del Vehículo (`departure_condition`)
- **Tarjeta Responsable:** OCULTA
  - Valor automático: `responsible_name="Conductor"`, `responsible_phone=""`
- **Tarjeta Cliente:** OCULTA
  - Valor automático: `client_name="Conductor"`, `client_phone=""`
- **Tarjeta Notas:** VISIBLE (opcional)

**Tooltip de Ayuda para Cliente:**
```
Título: Cliente
Contenido:
- Información del cliente responsable:
- Ingresa el nombre completo del responsable del vehículo durante esta renta.
- Este dato se usa para el seguimiento y control del vehículo.
- "Nombre y teléfono del cliente que rentará el vehículo."
```

**Datos enviados al Backend:**
```javascript
// SIEMPRE se envían estos campos al backend:
const data = {
    trip_type: 'rental' | 'errand' | 'other',
    destination: string,           // "Renta" si rental, seleccionado si otro
    purpose: string,               // "Rentado" si rental, seleccionado si otro
    departure_odometer: number,
    departure_fuel: string,
    departure_condition: string,
    responsible_name: string,      // "Conductor" siempre
    responsible_phone: string,     // "" siempre
    client_name: string,           // Nombre cliente si rental, "Conductor" si otro
    client_phone: string,          // Teléfono cliente si rental, "" si otro
    notes: string
};
```

**Validación Backend (RentalManager.php):**
- Si `trip_type === 'rental'`: Requiere `client_name` no vacío
- Si `trip_type !== 'rental'`: Requiere `responsible_name` no vacío (siempre es "Conductor")

**Justificación del Diseño:**
- **Renta:** El cliente recibe el vehículo. Se captura `client_name` obligatorio. El destino siempre es "Renta".
- **Diligencia/Otro:** Es uso interno. El conductor ya está identificado. Se requiere destino y propósito.

#### 10.5.3.2 Formulario de Entrada (Check-in) - Comportamiento Dinámico por Tipo

El formulario de entrada/retorno tiene **comportamiento diferenciado** según el tipo de salida que se registró:

**Estructura de Secciones:**
| Sección | Tipo RENTA | Tipo DILIGENCIA/OTRO |
|---------|------------|----------------------|
| Info del Viaje | ✅ Visible | ✅ Visible |
| Datos de Entrada | ✅ Visible | ✅ Visible |
| **Cálculo de Costos** | ✅ VISIBLE | ❌ OCULTA |
| **Gastos del Viaje** | ❌ OCULTA | ✅ VISIBLE |
| Notas de Entrada | ✅ Visible | ✅ Visible |

**Detalle para Tipo RENTA:**

**Tarjeta: Info del Viaje** (Solo lectura)
- Tipo: Renta (badge)
- Destino: Renta
- Propósito: Rentado
- Salida: Fecha y hora
- Km Salida: Valor numérico
- Cliente: Nombre del cliente

**Tarjeta: Datos de Entrada**
- Kilometraje de Entrada * (`return_odometer`)
- Nivel de Combustible * (`return_fuel`)
- Condición del Vehículo (`return_condition`)

**Tarjeta: Cálculo de Costos** (SOLO PARA RENTA)
| Campo | Tipo | Descripción |
|-------|------|-------------|
| Km Recorridos | Display | `return_odometer - departure_odometer` |
| Tarifa/Km | Display | Valor guardado en `financials.rate_per_km` |
| Costo Renta | Display | `km_recorridos × tarifa` |
| Aportes Adicionales (+) | Input | Monto + descripción |
| Gastos a Reembolsar (-) | Input | Monto + descripción |
| TOTAL A PAGAR | Display | `costo_renta + aportes - descuentos` |

**Tarjeta: Notas de Entrada** (Opcional)
- Observaciones al entregar el vehículo

---

**Detalle para Tipo DILIGENCIA u OTRO:**

**Tarjeta: Info del Viaje** (Solo lectura)
- Tipo: Diligencia/Otro (badge)
- Destino: Valor seleccionado
- Propósito: Valor seleccionado
- Salida: Fecha y hora
- Km Salida: Valor numérico
- Responsable: Conductor (automático)

**Tarjeta: Datos de Entrada**
- Kilometraje de Entrada * (`return_odometer`)
- Nivel de Combustible * (`return_fuel`)
- Condición del Vehículo (`return_condition`)

**Tarjeta: Gastos del Viaje** (SOLO PARA DILIGENCIA/OTRO)
- Checkboxes dinámicos de gastos desde `trip_config.json`:
  - Gasolina: $[monto]
  - Peaje: $[monto]
  - Estacionamiento: $[monto]
  - Lavado: $[monto]
  - (otros configurables)
- Total Gastos: Suma automática

**Tarjeta: Notas de Entrada** (Opcional)
- Observaciones al entregar el vehículo

---

**Datos enviados al Backend según Tipo:**

```javascript
// RENTA - Datos enviados:
const dataRental = {
    action: 'checkin',
    id: rental_id,
    return_odometer: number,
    fuel_end: string,
    vehicle_condition_end: string,
    return_notes: string,
    trip_type: 'rental',
    rate_per_km: number,
    additional_charges: number,
    additional_charges_desc: string,
    discounts: number,
    discounts_desc: string
};

// DILIGENCIA/OTRO - Datos enviados:
const dataErrand = {
    action: 'checkin',
    id: rental_id,
    return_odometer: number,
    fuel_end: string,
    vehicle_condition_end: string,
    return_notes: string,
    trip_type: 'errand|other',
    expenses: {
        'Gasolina': 50.00,
        'Peaje': 25.00
        // ... otros gastos
    }
};
```

**JavaScript de Cálculo Automático (driver-checkout.php):**
```javascript
function setupRentalCostCalculation() {
    const departureKm = parseFloat(departureKmHidden.value) || 0;
    const ratePerKm = parseFloat(ratePerKmHidden.value) || 0;
    
    function updateRentalCosts() {
        const returnKm = parseFloat(returnOdometer.value) || 0;
        const kmTraveled = Math.max(0, returnKm - departureKm);
        const rentalCost = kmTraveled * ratePerKm;
        const additionalAmount = parseFloat(additionalCharges.value) || 0;
        const discountAmount = parseFloat(discounts.value) || 0;
        const total = rentalCost + additionalAmount - discountAmount;
        
        // Actualizar displays en tiempo real
        kmTraveledDisplay.textContent = kmTraveled.toLocaleString();
        rentalCostDisplay.textContent = `$${rentalCost.toFixed(2)}`;
        totalDisplay.textContent = `$${total.toFixed(2)}`;
    }
    
    // Listeners para actualizar en cada cambio
    returnOdometer.addEventListener('input', updateRentalCosts);
    additionalCharges.addEventListener('input', updateRentalCosts);
    discounts.addEventListener('input', updateRentalCosts);
}
```

**IMPORTANTE - Consistencia del Sistema:**
Los formularios de Check-in deben comportarse idénticamente en:
- `driver-checkout.php` (acceso móvil vía QR)
- `rentals.php` (modal de Check-in)
- `dashboard.php` (modal de Check-in rápido)

4. **Formulario de Salida (móvil):**
   - Destino (select con opciones predefinidas)
   - Propósito (select con opciones predefinidas)
   - Km inicial (prellenado, editable)
   - Notas (opcional)
5. **Formulario de Retorno (móvil):**
   - Km final
   - Gastos del vehículo (checkboxes + montos)
   - Notas

**Diseño Móvil:**
```html
<!-- driver-checkout.php - Optimizado para móvil -->
<!DOCTYPE html>
<html lang="es">
<head>
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
    <meta name="theme-color" content="#198754">
    <link rel="manifest" href="manifest.json">
    <!-- PWA ready -->
</head>
<body class="bg-light">
    <div class="container-fluid p-3">
        <!-- Header con info del vehículo -->
        <div class="card mb-3">
            <div class="card-body text-center">
                <i class="bi bi-car-front fs-1 text-primary"></i>
                <h5 class="mb-0"><?= $vehicle['plate'] ?></h5>
                <small class="text-muted"><?= $vehicle['brand'] ?> <?= $vehicle['model'] ?></small>
            </div>
        </div>
        
        <!-- Estado actual -->
        <div class="alert alert-<?= $vehicle['status'] === 'available' ? 'success' : 'warning' ?>">
            Estado: <?= $vehicle['status'] === 'available' ? 'Disponible' : 'En uso' ?>
        </div>
        
        <!-- Botón de acción principal -->
        <?php if ($vehicle['status'] === 'available'): ?>
            <button class="btn btn-success btn-lg w-100 py-4" data-bs-toggle="modal" data-bs-target="#checkoutModal">
                <i class="bi bi-box-arrow-right fs-3 d-block mb-2"></i>
                Registrar Salida
            </button>
        <?php else: ?>
            <button class="btn btn-primary btn-lg w-100 py-4" data-bs-toggle="modal" data-bs-target="#checkinModal">
                <i class="bi bi-box-arrow-in-left fs-3 d-block mb-2"></i>
                Registrar Retorno
            </button>
        <?php endif; ?>
    </div>
</body>
</html>
```

#### 10.5.4 Permisos del Driver

```php
// includes/Middleware.php

/**
 * Verificar si el usuario es conductor y tiene acceso al vehículo
 */
public static function isDriverForVehicle(string $vehicleId): bool
{
    $userRole = self::getUserRole();
    $userId = self::getUserId();
    
    if ($userRole !== 'driver') {
        return false;
    }
    
    // Verificar que el vehículo está asignado a este conductor
    $vehicleManager = new VehicleManager();
    $vehicle = $vehicleManager->getById($vehicleId);
    
    return $vehicle && ($vehicle['assigned_driver_id'] ?? '') === $userId;
}

/**
 * Verificar si el driver puede crear salida en su vehículo
 */
public static function canDriverCheckout(string $vehicleId): bool
{
    if (!self::isDriverForVehicle($vehicleId)) {
        return false;
    }
    
    $vehicleManager = new VehicleManager();
    $vehicle = $vehicleManager->getById($vehicleId);
    
    // Solo puede salir si el vehículo está disponible
    return $vehicle && $vehicle['status'] === 'available';
}

/**
 * Verificar si el driver puede registrar retorno
 */
public static function canDriverCheckin(string $rentalId): bool
{
    $userId = self::getUserId();
    $rentalManager = new RentalManager();
    $rental = $rentalManager->getById($rentalId);
    
    if (!$rental) return false;
    
    // El driver solo puede cerrar sus propias salidas
    return $rental['created_by'] === $userId && $rental['status'] === 'in_progress';
}
```

### 10.6 Estructura Actualizada de rentals.json

```json
{
    "id": "rental_abc123",
    "vehicle_id": "vehicle_40e397",
    "area_id": "682c2695244f3",
    "trip_type": "rental",
    "created_by": "user_0da2d6",
    
    "client": {
        "name": "Juan García",
        "phone": "+57 300 123 4567",
        "email": "juan@email.com",
        "document": "CC 12345678"
    },
    
    "internal": {
        "responsible": null,
        "destination": null,
        "purpose": null,
        "description": null
    },
    
    "departure": {
        "datetime": "2025-12-01T09:00:00-05:00",
        "odometer": 45210,
        "fuel_level": "3/4",
        "notes": "Vehículo en buen estado"
    },
    
    "return": {
        "datetime": "2025-12-01T18:30:00-05:00",
        "odometer": 45365,
        "fuel_level": "1/2",
        "notes": "Sin novedades"
    },
    
    "financials": {
        "rate_per_km": 8.50,
        "km_traveled": 155,
        "rental_cost": 1317.50,
        "additional_charges": 0,
        "additional_charges_desc": "",
        "discounts": 0,
        "discounts_desc": "",
        "total": 1317.50
    },
    
    "expenses": [
        {
            "type": "Combustible",
            "amount": 50000,
            "notes": "Tanque lleno"
        }
    ],
    
    "status": "returned",
    "created_at": "2025-12-01T08:45:00-05:00",
    "updated_at": "2025-12-01T18:35:21-05:00"
}
```

### 10.7 Endpoints API Actualizados (`api/rentals.php`)

| Acción | Método | Descripción |
|--------|--------|-------------|
| `list` | GET | Lista rentas según permisos (filtros: tipo, estado, área, vehículo) |
| `get` | GET | Obtener detalle de una renta |
| `create` | POST | Crear salida (checkout) - valida tipo y campos requeridos |
| `update` | POST | Actualizar renta en progreso |
| `checkin` | POST | Registrar retorno con cálculos financieros |
| `cancel` | POST | Cancelar renta (solo Admin+) |
| `stats` | GET | Estadísticas por tipo, área, período |
| `driver_checkout` | POST | Checkout simplificado para drivers |
| `driver_checkin` | POST | Checkin simplificado para drivers |

### 10.8 Generación de Código QR

```php
// includes/QRGenerator.php
class QRGenerator {
    /**
     * Generar QR para acceso de conductor
     */
    public static function generateVehicleQR(string $vehicleId): string
    {
        $token = bin2hex(random_bytes(16));
        $url = BASE_URL . "/driver-checkout.php?v={$vehicleId}&token={$token}";
        
        // Guardar token en el vehículo
        $vehicleManager = new VehicleManager();
        $vehicleManager->update($vehicleId, ['qr_token' => $token]);
        
        // Generar imagen QR usando librería simple o API externa
        // Opción 1: Google Charts API (sin dependencias)
        $qrImageUrl = "https://chart.googleapis.com/chart?chs=300x300&cht=qr&chl=" . urlencode($url);
        
        return $qrImageUrl;
    }
    
    /**
     * Validar token QR
     */
    public static function validateQRToken(string $vehicleId, string $token): bool
    {
        $vehicleManager = new VehicleManager();
        $vehicle = $vehicleManager->getById($vehicleId);
        
        return $vehicle && ($vehicle['qr_token'] ?? '') === $token;
    }
}
```

### 10.9 Archivos a Crear/Modificar

| Archivo | Acción | Descripción |
|---------|--------|-------------|
| `data/trip_config.json` | Crear | Configuración de destinos y propósitos |
| `includes/TripConfigManager.php` | Crear | Clase para gestionar configuración |
| `includes/QRGenerator.php` | Crear | Generación y validación de códigos QR |
| `driver-checkout.php` | Crear | Página móvil para conductores |
| `rentals.php` | Modificar | Nuevos modales checkout/checkin mejorados |
| `api/rentals.php` | Modificar | Nuevos endpoints para drivers |
| `includes/RentalManager.php` | Modificar | Soporte para tipos de salida |
| `includes/Middleware.php` | Modificar | Métodos para permisos de driver |
| `vehicles.php` | Modificar | Asignación de conductor y QR |
| `settings.php` | Modificar | Sección de configuración de salidas |

### 10.10 Integraciones

- **Middleware:** funciones `canManageRentals()`, `canCreateRentals()`, `canCloseRentals()` para centralizar permisos.
- **VehicleManager:** métodos `setStatus()` y `updateMileage()` para sincronizar kilometraje y estado.
- **Dashboard:** tarjetas de “Vehículos en uso” y “Rentas activas” consumen los datos de este módulo.

---

## Fase 11: Sistema de Mantenimientos Preventivos y Correctivos

### 11.1 Objetivo

Registrar mantenimientos programados y correctivos, con seguimiento de estados, costos y responsables.

### 11.2 Especificaciones Funcionales

- **Listado (`maintenances.php`)** filtrado por área/vehículo con estados destacados.
- **Tipos de mantenimiento:** `preventive`, `corrective`, `inspection`.
- **Estados de mantenimiento:** `scheduled`, `in_progress`, `completed`, `cancelled`.
- **Modal de creación/edición** con campos: vehículo, tipo, descripción, fecha programada, costo estimado, proveedor/taller, contacto, archivos adjuntos opcionales.
- **Registro de progreso:**
    - Cambio de estado a `in_progress` con fecha real de inicio.
    - Finalización (`completed`) con kilometraje, costo real, notas y adjuntos.
- **Permisos:** Owner/Primary Admin/Admin pueden crear y cerrar mantenimientos en sus áreas; Editor puede consultar y marcar inspecciones básicas si se le habilita (opcional flag `allow_editor_maintenance` en settings.json).

### 11.3 Estructura de maintenances.json

```json
[
        {
                "id": "mnt_1a2b3c",
                "vehicle_id": "vehicle_40e397",
                "area_id": "682c2695244f3",
                "type": "preventive",
                "status": "completed",
                "scheduled_date": "2025-12-05",
                "started_at": "2025-12-05T09:00:00-05:00",
                "completed_at": "2025-12-05T14:30:00-05:00",
                "estimated_cost": 1500,
                "actual_cost": 1420,
                "provider": "AutoService GDL",
                "contact": "+52 33 0000 0000",
                "odometer": 45500,
                "notes": "Cambio de aceite y filtros",
                "attachments": ["uploads/maintenances/mnt_1a2b3c_invoice.pdf"],
                "created_by": "user_b2ec41",
                "created_at": "2025-11-28T12:15:00-05:00",
                "updated_at": "2025-12-05T14:31:10-05:00"
        }
]
```

### 11.4 Endpoints API (`api/maintenances.php`)

| Acción | Método | Descripción |
|--------|--------|-------------|
| `list` | GET | Lista mantenimientos según permisos y filtros |
| `create` | POST JSON | Crea un mantenimiento programado |
| `update` | POST JSON | Edita la información antes de comenzar |
| `start` | POST JSON | Marca inicio de mantenimiento |
| `complete` | POST JSON | Marca finalización, registra kilometraje y costos |
| `cancel` | POST JSON | Cancela mantenimiento (según permisos) |
| `stats` | GET | Devuelve conteos por estado y costo acumulado |
| `upload_attachment` | POST FormData | Subir archivo adjunto (factura, foto, documento) |
| `remove_attachment` | POST JSON | Eliminar archivo adjunto del mantenimiento |

### 11.5 Sistema de Archivos Adjuntos

#### 11.5.1 Especificaciones de Subida

- **Ubicación física:** `uploads/maintenances/`
- **Nomenclatura de archivos:** `{maintenance_id}_{timestamp}_{original_name}.{ext}`
  - Ejemplo: `mnt_1a2b3c_1701432000_factura.pdf`
- **Tipos permitidos:**
  - Imágenes: `jpg`, `jpeg`, `png`, `gif`, `webp`
  - Documentos: `pdf`, `doc`, `docx`, `xls`, `xlsx`
- **Tamaño máximo:** 5 MB por archivo
- **Cantidad máxima:** 10 archivos por mantenimiento

#### 11.5.2 Estructura en maintenances.json

```json
{
    "id": "mnt_1a2b3c",
    "attachments": [
        {
            "path": "uploads/maintenances/mnt_1a2b3c_1701432000_factura.pdf",
            "original_name": "factura.pdf",
            "type": "application/pdf",
            "size": 245678,
            "uploaded_by": "user_b2ec41",
            "uploaded_at": "2025-12-01T10:00:00-05:00"
        },
        {
            "path": "uploads/maintenances/mnt_1a2b3c_1701432060_foto_motor.jpg",
            "original_name": "foto_motor.jpg",
            "type": "image/jpeg",
            "size": 1245678,
            "uploaded_by": "user_b2ec41",
            "uploaded_at": "2025-12-01T10:01:00-05:00"
        }
    ]
}
```

#### 11.5.3 Permisos RBAC para Archivos Adjuntos

| Rol | Subir | Ver | Eliminar |
|-----|-------|-----|----------|
| Owner | ✅ Cualquier área | ✅ Cualquier área | ✅ Cualquier área |
| Primary Admin | ✅ Sus áreas | ✅ Sus áreas | ✅ Sus áreas |
| Admin | ✅ Sus áreas | ✅ Sus áreas | ✅ Solo propios |
| Editor | ✅ Solo propios* | ✅ Sus áreas | ❌ No permitido |

> *Editor puede subir adjuntos solo si `allow_editor_maintenance` está habilitado en `settings.json`

#### 11.5.4 Validaciones de Seguridad

```php
// En api/maintenances.php - action: upload_attachment
class AttachmentValidator {
    const ALLOWED_TYPES = [
        'image/jpeg', 'image/png', 'image/gif', 'image/webp',
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    ];
    
    const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx', 'xls', 'xlsx'];
    const MAX_SIZE = 5 * 1024 * 1024; // 5 MB
    const MAX_FILES = 10;
    
    public static function validate(array $file): array {
        // 1. Verificar errores de subida
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return ['success' => false, 'message' => 'Error en la subida del archivo'];
        }
        
        // 2. Verificar tamaño
        if ($file['size'] > self::MAX_SIZE) {
            return ['success' => false, 'message' => 'El archivo excede el tamaño máximo (5 MB)'];
        }
        
        // 3. Verificar extensión
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, self::ALLOWED_EXTENSIONS)) {
            return ['success' => false, 'message' => 'Tipo de archivo no permitido'];
        }
        
        // 4. Verificar MIME type real (no confiar en $_FILES['type'])
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($file['tmp_name']);
        if (!in_array($mimeType, self::ALLOWED_TYPES)) {
            return ['success' => false, 'message' => 'El contenido del archivo no coincide con su extensión'];
        }
        
        return ['success' => true, 'mime_type' => $mimeType, 'extension' => $ext];
    }
}
```

#### 11.5.5 Endpoint de Subida

```php
// api/maintenances.php - case 'upload_attachment'
case 'upload_attachment':
    // Verificar CSRF
    Middleware::requireCsrf($_POST);
    
    $maintenanceId = $_POST['maintenance_id'] ?? '';
    $maintenance = $maintenanceManager->getById($maintenanceId);
    
    if (!$maintenance) {
        jsonResponse(['success' => false, 'message' => 'Mantenimiento no encontrado'], 404);
    }
    
    // Verificar permisos según área del mantenimiento
    $areaId = $maintenance['area_id'];
    if (!Middleware::canEditMaintenance($areaId, $maintenance['created_by'])) {
        jsonResponse(['success' => false, 'message' => 'Sin permisos para agregar adjuntos'], 403);
    }
    
    // Verificar límite de archivos
    $currentAttachments = $maintenance['attachments'] ?? [];
    if (count($currentAttachments) >= AttachmentValidator::MAX_FILES) {
        jsonResponse(['success' => false, 'message' => 'Límite de archivos alcanzado (máx. 10)'], 400);
    }
    
    // Validar archivo
    if (!isset($_FILES['attachment'])) {
        jsonResponse(['success' => false, 'message' => 'No se recibió archivo'], 400);
    }
    
    $validation = AttachmentValidator::validate($_FILES['attachment']);
    if (!$validation['success']) {
        jsonResponse($validation, 400);
    }
    
    // Generar nombre único
    $originalName = pathinfo($_FILES['attachment']['name'], PATHINFO_FILENAME);
    $originalName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $originalName); // Sanitizar
    $timestamp = time();
    $newFilename = "{$maintenanceId}_{$timestamp}_{$originalName}.{$validation['extension']}";
    $uploadPath = ROOT_PATH . '/uploads/maintenances/' . $newFilename;
    
    // Crear directorio si no existe
    if (!is_dir(dirname($uploadPath))) {
        mkdir(dirname($uploadPath), 0755, true);
    }
    
    // Mover archivo
    if (!move_uploaded_file($_FILES['attachment']['tmp_name'], $uploadPath)) {
        jsonResponse(['success' => false, 'message' => 'Error al guardar el archivo'], 500);
    }
    
    // Agregar referencia al mantenimiento
    $result = $maintenanceManager->addAttachment($maintenanceId, [
        'path' => 'uploads/maintenances/' . $newFilename,
        'original_name' => $_FILES['attachment']['name'],
        'type' => $validation['mime_type'],
        'size' => $_FILES['attachment']['size'],
        'uploaded_by' => $_SESSION['user_id'],
        'uploaded_at' => date('c')
    ]);
    
    jsonResponse($result);
    break;
```

#### 11.5.6 Endpoint de Eliminación

```php
// api/maintenances.php - case 'remove_attachment'
case 'remove_attachment':
    Middleware::requireCsrf($input);
    
    $maintenanceId = $input['maintenance_id'] ?? '';
    $attachmentPath = $input['attachment_path'] ?? '';
    
    $maintenance = $maintenanceManager->getById($maintenanceId);
    if (!$maintenance) {
        jsonResponse(['success' => false, 'message' => 'Mantenimiento no encontrado'], 404);
    }
    
    // Solo Owner/Primary Admin/Admin pueden eliminar (según RBAC)
    $areaId = $maintenance['area_id'];
    if (!Middleware::canDeleteAttachment($areaId)) {
        jsonResponse(['success' => false, 'message' => 'Sin permisos para eliminar adjuntos'], 403);
    }
    
    // Buscar el adjunto
    $attachments = $maintenance['attachments'] ?? [];
    $found = false;
    
    foreach ($attachments as $att) {
        if ($att['path'] === $attachmentPath) {
            $found = true;
            break;
        }
    }
    
    if (!$found) {
        jsonResponse(['success' => false, 'message' => 'Adjunto no encontrado'], 404);
    }
    
    // Eliminar archivo físico
    $fullPath = ROOT_PATH . '/' . $attachmentPath;
    if (file_exists($fullPath)) {
        unlink($fullPath);
    }
    
    // Eliminar referencia del JSON
    $result = $maintenanceManager->removeAttachment($maintenanceId, $attachmentPath);
    jsonResponse($result);
    break;
```

#### 11.5.7 Métodos en MaintenanceManager

```php
// includes/MaintenanceManager.php

/**
 * Agregar archivo adjunto al mantenimiento
 */
public function addAttachment(string $id, array $attachmentData): array
{
    $maintenance = $this->getById($id);
    if (!$maintenance) {
        return ['success' => false, 'message' => 'Mantenimiento no encontrado'];
    }
    
    $attachments = $maintenance['attachments'] ?? [];
    $attachments[] = $attachmentData;
    
    return $this->update($id, ['attachments' => $attachments]);
}

/**
 * Eliminar archivo adjunto del mantenimiento
 */
public function removeAttachment(string $id, string $attachmentPath): array
{
    $maintenance = $this->getById($id);
    if (!$maintenance) {
        return ['success' => false, 'message' => 'Mantenimiento no encontrado'];
    }
    
    $attachments = $maintenance['attachments'] ?? [];
    $attachments = array_filter($attachments, fn($att) => $att['path'] !== $attachmentPath);
    $attachments = array_values($attachments); // Re-indexar
    
    return $this->update($id, ['attachments' => $attachments]);
}
```

#### 11.5.8 Métodos Middleware para Permisos de Adjuntos

```php
// includes/Middleware.php

/**
 * Verificar si puede editar mantenimiento (subir adjuntos)
 */
public static function canEditMaintenance(string $areaId, string $createdBy): bool
{
    $userRole = self::getUserRole();
    $userId = self::getUserId();
    
    if (!$userRole || !$userId) return false;
    
    // Owner puede todo
    if ($userRole === 'owner') return true;
    
    // Verificar acceso al área
    if (!self::requireAreaAccess($areaId)) return false;
    
    // Admin puede editar cualquier mantenimiento de su área
    if (self::isAreaAdmin($areaId)) return true;
    
    // Editor solo puede editar sus propios mantenimientos (si está habilitado)
    // Verificar flag allow_editor_maintenance en settings.json
    return $userId === $createdBy;
}

/**
 * Verificar si puede eliminar adjuntos de mantenimiento
 * Solo Owner, Primary Admin y Admin pueden eliminar
 */
public static function canDeleteAttachment(string $areaId): bool
{
    $userRole = self::getUserRole();
    
    if (!$userRole) return false;
    if ($userRole === 'owner') return true;
    
    return self::isAreaAdmin($areaId);
}
```

#### 11.5.9 Flujo Unificado de Adjuntos por Estado del Mantenimiento

El sistema permite adjuntar archivos en diferentes momentos del ciclo de vida del mantenimiento, con una interfaz consistente:

| Estado | Modo de Adjuntar | Modal/Ubicación | Descripción |
|--------|------------------|-----------------|-------------|
| `scheduled` | Modal Edición | "Editar Mantenimiento" | Sección de adjuntos con drag & drop al final del formulario |
| `in_progress` | Botón dedicado | "Archivos Adjuntos" (modal independiente) | Botón de clip (📎) en acciones de la tabla |
| `in_progress` | Modal Completar | "Completar Mantenimiento" | Sección de adjuntos + visualización de existentes |
| `completed` | Botón dedicado | "Archivos Adjuntos" (modal independiente) | Botón de clip (📎) para agregar facturas/documentos tardíos |
| `completed` | Ver Detalles | "Ver Detalles" | Lista de adjuntos descargables |
| `cancelled` | Solo lectura | "Ver Detalles" | Lista de adjuntos descargables |

##### Indicador Visual de Adjuntos en Tabla

La tabla de mantenimientos muestra un indicador visual (badge) cuando existen archivos adjuntos:

```html
<!-- Columna Estado con badge de adjuntos -->
<td>
    <span class="badge bg-success">Completado</span>
    <!-- Badge de adjuntos si existen -->
    <span class="badge bg-secondary ms-1" title="3 archivos adjuntos">
        <i class="bi bi-paperclip"></i> 3
    </span>
</td>
```

Esto permite al usuario identificar rápidamente qué mantenimientos tienen documentación adjunta sin necesidad de abrir el modal de detalles.

##### Botones de Acción por Estado

```
┌─────────────────────────────────────────────────────────────────────────────┐
│ ESTADO: scheduled (Programado)                                              │
├─────────────────────────────────────────────────────────────────────────────┤
│ Botones: [👁 Ver] [▶ Iniciar] [✏ Editar*] [✕ Cancelar]                      │
│          * Editar incluye sección de adjuntos                               │
└─────────────────────────────────────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────────────────────────┐
│ ESTADO: in_progress (En Progreso)                                           │
├─────────────────────────────────────────────────────────────────────────────┤
│ Botones: [👁 Ver] [📎 Adjuntar] [✓ Completar] [✕ Cancelar]                  │
│          * Botón Adjuntar abre modal dedicado para subir archivos           │
│          * Completar también permite subir adjuntos finales                 │
└─────────────────────────────────────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────────────────────────┐
│ ESTADO: completed (Completado)                                              │
├─────────────────────────────────────────────────────────────────────────────┤
│ Botones: [👁 Ver] [📎 Adjuntar]                                             │
│          * Ver detalles muestra adjuntos como lista descargable             │
│          * Adjuntar permite agregar facturas/recibos tardíos                │
└─────────────────────────────────────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────────────────────────┐
│ ESTADO: cancelled (Cancelado)                                               │
├─────────────────────────────────────────────────────────────────────────────┤
│ Botones: [👁 Ver]                                                           │
│          * Ver detalles muestra adjuntos como lista descargable             │
└─────────────────────────────────────────────────────────────────────────────┘
```

##### Modal de Adjuntos para Estado "En Progreso"

Este modal independiente permite gestionar adjuntos durante el mantenimiento activo:

```html
<!-- Modal Adjuntar Archivos (mantenimientos en progreso) -->
<div class="modal fade" id="attachmentsModal">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-secondary text-white">
                <h5 class="modal-title">
                    <i class="bi bi-paperclip me-2"></i>Archivos Adjuntos
                </h5>
            </div>
            <div class="modal-body">
                <!-- Info del mantenimiento -->
                <div class="alert alert-info small mb-3" id="attachmentMaintenanceInfo">
                    <!-- Vehículo, tipo, estado, descripción -->
                </div>
                
                <!-- Archivos existentes -->
                <div class="mb-3">
                    <label class="form-label fw-bold">
                        <i class="bi bi-folder2-open me-1"></i>Archivos Existentes
                    </label>
                    <div id="modalExistingAttachments">
                        <!-- Lista de adjuntos con opción de eliminar -->
                    </div>
                </div>
                
                <!-- Subir nuevos archivos -->
                <div class="mb-3">
                    <label class="form-label fw-bold">
                        <i class="bi bi-cloud-upload me-1"></i>Subir Nuevos Archivos
                    </label>
                    <div class="attachment-zone" id="modalAttachmentZone">
                        <i class="bi bi-cloud-upload fs-3 text-muted"></i>
                        <p>Arrastra archivos aquí o haz clic para seleccionar</p>
                        <small>Facturas, fotos del trabajo, documentos. Máx. 5 MB</small>
                    </div>
                    <input type="file" id="modalAttachmentInput" class="d-none" multiple>
                </div>
                
                <!-- Progreso de subida -->
                <div id="uploadProgress" class="d-none">
                    <div class="progress mb-2">
                        <div class="progress-bar progress-bar-striped progress-bar-animated"></div>
                    </div>
                    <small id="uploadStatus">Subiendo...</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
```

##### Casos de Uso de Adjuntos

1. **Antes del mantenimiento (scheduled)**:
   - Cotizaciones del taller
   - Diagnósticos previos
   - Fotos del estado inicial

2. **Durante el mantenimiento (in_progress)**:
   - Fotos del proceso de reparación
   - Notas del mecánico
   - Piezas a reemplazar (fotos)

3. **Al completar el mantenimiento**:
   - Factura del taller
   - Fotos del trabajo terminado
   - Garantías y certificados

#### 11.5.10 UI: Sección de Adjuntos en Modal

```html
<!-- En maintenances.php - dentro del modal de edición -->
<div class="mb-3">
    <label class="form-label">Archivos Adjuntos</label>
    
    <!-- Lista de adjuntos existentes -->
    <div id="attachmentsList" class="mb-2">
        <!-- Se renderiza dinámicamente -->
    </div>
    
    <!-- Subir nuevo adjunto -->
    <div class="input-group">
        <input type="file" class="form-control" id="attachmentInput" 
               accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.doc,.docx,.xls,.xlsx">
        <button type="button" class="btn btn-outline-primary" onclick="uploadAttachment()">
            <i class="bi bi-upload"></i> Subir
        </button>
    </div>
    <small class="text-muted">
        Formatos: JPG, PNG, PDF, DOC, XLS. Máx. 5 MB por archivo. Límite: 10 archivos.
    </small>
</div>
```

```javascript
// JavaScript para gestión de adjuntos
function renderAttachments(attachments) {
    const container = document.getElementById('attachmentsList');
    if (!attachments || attachments.length === 0) {
        container.innerHTML = '<p class="text-muted small">Sin archivos adjuntos</p>';
        return;
    }
    
    container.innerHTML = attachments.map(att => `
        <div class="d-flex align-items-center justify-content-between border rounded p-2 mb-1">
            <div class="d-flex align-items-center">
                <i class="bi ${getFileIcon(att.type)} me-2 text-primary"></i>
                <a href="${baseUrl}/${att.path}" target="_blank" class="text-decoration-none">
                    ${att.original_name}
                </a>
                <small class="text-muted ms-2">(${formatFileSize(att.size)})</small>
            </div>
            ${canDeleteAttachment ? `
                <button type="button" class="btn btn-sm btn-outline-danger" 
                        onclick="removeAttachment('${att.path}')">
                    <i class="bi bi-trash"></i>
                </button>
            ` : ''}
        </div>
    `).join('');
}

function getFileIcon(mimeType) {
    if (mimeType.startsWith('image/')) return 'bi-file-image';
    if (mimeType === 'application/pdf') return 'bi-file-pdf';
    if (mimeType.includes('word')) return 'bi-file-word';
    if (mimeType.includes('excel') || mimeType.includes('spreadsheet')) return 'bi-file-excel';
    return 'bi-file-earmark';
}

async function uploadAttachment() {
    const input = document.getElementById('attachmentInput');
    if (!input.files.length) {
        showToast('Selecciona un archivo', 'warning');
        return;
    }
    
    const formData = new FormData();
    formData.append('action', 'upload_attachment');
    formData.append('maintenance_id', currentMaintenanceId);
    formData.append('attachment', input.files[0]);
    formData.append('csrf_token', csrfToken);
    
    try {
        const response = await fetch(`${baseUrl}/api/maintenances.php`, {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        if (data.success) {
            showToast('Archivo subido correctamente', 'success');
            input.value = '';
            loadMaintenanceDetails(currentMaintenanceId); // Recargar
        } else {
            showToast(data.message, 'danger');
        }
    } catch (error) {
        showToast('Error al subir archivo', 'danger');
    }
}

async function removeAttachment(path) {
    if (!confirm('¿Eliminar este archivo?')) return;
    
    try {
        const response = await fetch(`${baseUrl}/api/maintenances.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'remove_attachment',
                maintenance_id: currentMaintenanceId,
                attachment_path: path,
                csrf_token: csrfToken
            })
        });
        
        const data = await response.json();
        if (data.success) {
            showToast('Archivo eliminado', 'success');
            loadMaintenanceDetails(currentMaintenanceId);
        } else {
            showToast(data.message, 'danger');
        }
    } catch (error) {
        showToast('Error al eliminar archivo', 'danger');
    }
}
```

#### 11.5.10 Archivos a Crear/Modificar

| Archivo | Cambio |
|---------|--------|
| `uploads/maintenances/.htaccess` | Crear con `Options -Indexes` para evitar listado de directorios |
| `includes/MaintenanceManager.php` | Agregar métodos `addAttachment()` y `removeAttachment()` |
| `includes/Middleware.php` | Agregar métodos `canEditMaintenance()` y `canDeleteAttachment()` |
| `api/maintenances.php` | Agregar cases `upload_attachment` y `remove_attachment` |
| `maintenances.php` | Agregar sección de adjuntos en modal y funciones JavaScript |

### 11.6 Integraciones

- **Dashboard:** gráfico de mantenimientos por estado y tarjeta de "Tareas pendientes".
- **VehicleManager:** bloqueo opcional de rentas cuando un vehículo está en `maintenance` (validar en `api/rentals.php`).
- **Reportes:** inclusión de mantenimientos completados en reportes mensuales.

---

#### 11.6.0 Reglas de Bloqueo Cruzado (CRÍTICO)

> **REGLA FUNDAMENTAL:** Un vehículo solo puede tener UNA operación activa a la vez (salida O mantenimiento, nunca ambas).

##### Tabla de Estados y Permisos

| Estado Vehículo | Puede crear Salida | Puede crear Mantenimiento | Puede iniciar Mantenimiento |
|-----------------|-------------------|--------------------------|----------------------------|
| `available`     | ✅ SÍ             | ✅ SÍ                    | ✅ SÍ                      |
| `rented`        | ❌ NO             | ⚠️ Solo programar       | ❌ NO                      |
| `maintenance`   | ❌ NO             | ❌ NO                    | ❌ NO                      |
| `unavailable`   | ❌ NO             | ⚠️ Solo programar       | ❌ NO                      |

##### Flujo de Estados del Vehículo

```
                    ┌──────────────────┐
                    │    available     │
                    │  (puede recibir  │
                    │  salida o mant)  │
                    └────────┬─────────┘
                             │
              ┌──────────────┼──────────────┐
              │              │              │
              ▼              │              ▼
     ┌────────────────┐      │      ┌────────────────┐
     │    rented      │      │      │  maintenance   │
     │ (salida activa)│      │      │(mant en progr) │
     └────────────────┘      │      └────────────────┘
              │              │              │
              │   al retornar│  al completar│
              └──────────────┴──────────────┘
                             │
                             ▼
                    ┌──────────────────┐
                    │    available     │
                    └──────────────────┘
```

##### Validaciones Backend Requeridas

1. **Al crear Salida (`RentalManager::create()`):**
   - Verificar `vehicle.status === 'available'`
   - Verificar `!MaintenanceManager::vehicleHasActiveMaintenance()`
   - Verificar `!RentalManager::getActiveRental()`

2. **Al crear Mantenimiento (`MaintenanceManager::create()`):**
   - Verificar `vehicle.status !== 'maintenance'` (solo si inicia inmediatamente)
   - Verificar `!RentalManager::getActiveRental()` (si el vehículo está rentado, no se puede crear)

3. **Al iniciar Mantenimiento (`MaintenanceManager::start()`):**
   - Verificar `vehicle.status === 'available'`
   - Verificar `!RentalManager::getActiveRental()`

##### Validaciones UI Requeridas

1. **Filtro de vehículos disponibles (PHP):**
   ```php
   if ($vehicle && $vehicle['status'] === 'available') {
       $availableVehicles[] = [...];
   }
   ```

2. **Botón de acción deshabilitado:**
   ```php
   <?php if ($canCreate && !empty($availableVehicles)): ?>
       <button class="btn btn-primary" onclick="openCreateModal()">...</button>
   <?php elseif ($canCreate && empty($availableVehicles)): ?>
       <button class="btn btn-secondary" disabled 
               title="No hay vehículos disponibles. Todos están en salida o mantenimiento.">
           ...
       </button>
   <?php endif; ?>
   ```

##### Integración con Selector de Área/Vehículo del Header

El dropdown del header (`views/layout/header.php`) muestra vehículos ocupados con indicadores visuales:
- 🔵 `rented` → Vehículo en salida activa
- 🟠 `maintenance` → Vehículo en mantenimiento
- 🔴 `unavailable` → Vehículo no disponible

Esto ayuda al usuario a entender por qué no puede crear nuevas operaciones.

---

#### 11.6.1 Validaciones Cruzadas entre Módulos

**IMPORTANTE:** Los módulos de Rentas y Mantenimientos implementan validaciones cruzadas bidireccionales para evitar conflictos de ocupación de vehículos.

##### Lógica de Disponibilidad de Vehículos

Un vehículo está **disponible** (`status = 'available'`) únicamente cuando:
- NO tiene una salida/renta activa (status = 'in_progress')
- NO tiene un mantenimiento activo (status = 'in_progress')

Cuando un vehículo inicia una salida → `vehicle.status = 'rented'`
Cuando un vehículo inicia mantenimiento → `vehicle.status = 'maintenance'`
Al completar/cancelar → `vehicle.status = 'available'`

##### Filtro de Vehículos en UI (rentals.php y maintenances.php)

**CRÍTICO:** Ambas páginas deben filtrar vehículos de la misma manera:

```php
// En rentals.php Y maintenances.php - sección de vehículos disponibles:
$availableVehicles = [];
foreach ($accessibleVehicleIds as $vehicleId) {
    $vehicle = $vehicleManager->getById($vehicleId);
    // SOLO vehículos con status='available' pueden crear nuevas salidas/mantenimientos
    if ($vehicle && $vehicle['status'] === 'available') {
        $area = $areaManager->getById($vehicle['area_id']);
        $availableVehicles[] = [
            'id' => $vehicle['id'],
            'plate' => $vehicle['plate'],
            // ... otros campos
        ];
    }
}
```

##### Botón de Acción Deshabilitado

El botón "Nueva Salida" o "Nuevo Mantenimiento" debe deshabilitarse cuando no hay vehículos disponibles:

```php
<?php if ($canCreate && !empty($availableVehicles)): ?>
<button type="button" class="btn btn-primary" onclick="openCreateModal()">
    <i class="bi bi-plus-circle me-2"></i>Nueva Salida
</button>
<?php elseif ($canCreate && empty($availableVehicles)): ?>
<button type="button" class="btn btn-secondary" disabled 
        title="No hay vehículos disponibles. Todos están en salida o mantenimiento.">
    <i class="bi bi-plus-circle me-2"></i>Nueva Salida
</button>
<?php endif; ?>
```

##### Validación en Backend (MaintenanceManager.php)
```php
// En create() y start():
// Verificar que el vehículo no tenga una renta activa
$rentalManager = new RentalManager();
$activeRental = $rentalManager->getActiveRental($data['vehicle_id']);
if ($activeRental) {
    return [
        'success' => false, 
        'message' => 'El vehículo tiene una salida activa. Debe completarse antes de crear/iniciar mantenimiento.'
    ];
}
```

##### Validación en RentalManager.php
```php
// En create():
// Verificar que no tenga mantenimiento activo
$maintenanceManager = new MaintenanceManager();
if ($maintenanceManager->vehicleHasActiveMaintenance($data['vehicle_id'])) {
    return [
        'success' => false, 
        'message' => 'El vehículo tiene un mantenimiento activo. Debe completarse antes de crear salida.'
    ];
}
```

**Métodos de apoyo existentes:**
- `RentalManager::getActiveRental(string $vehicleId)` → Obtiene renta activa (status = 'in_progress')
- `MaintenanceManager::vehicleHasActiveMaintenance(string $vehicleId)` → Verifica si hay mantenimiento en progreso
- `MaintenanceManager::getActiveMaintenanceForVehicle(string $vehicleId)` → Obtiene mantenimiento activo

#### 11.6.2 Seguimiento de Odómetro

El sistema mantiene un registro del kilometraje a través de múltiples fuentes:

##### Fuentes de Odómetro
1. **vehicles.json** - Campo `mileage` (registro base del vehículo)
2. **rentals.json** - `departure.odometer` y `return.odometer` (salidas)
3. **maintenances.json** - `odometer_start` y `odometer_end` (mantenimientos)

##### API para obtener último odómetro
```php
// Endpoint: GET api/maintenances.php?action=get_odometer&vehicle_id=XXX
// Respuesta:
{
    "success": true,
    "data": {
        "odometer": 45780,
        "source": "rental|maintenance|vehicle",
        "source_date": "2025-01-15T10:30:00+00:00",
        "vehicle_id": "veh_xxx"
    }
}
```

##### Método MaintenanceManager::getLastOdometerForVehicle()
```php
public function getLastOdometerForVehicle(string $vehicleId): array
// Busca el mayor odómetro registrado entre:
// - vehicle.mileage (base)
// - rental.return.odometer (rentas completadas)
// - rental.departure.odometer (rentas en progreso)
// - maintenance.odometer_end (mantenimientos completados)
// - maintenance.odometer_start (mantenimientos en progreso)
```

##### Auto-llenado en formulario de mantenimientos
El modal de crear/editar mantenimiento incluye:
- Campo de odómetro de referencia (solo lectura)
- Indicador de fuente del dato
- Botón para refrescar manualmente
- Carga automática al seleccionar vehículo

##### Modal de Completar Mantenimiento
El modal de completar (`completeMaintenanceModal`) incluye:
- **Kilometraje Final (requerido):** Campo obligatorio que registra el odómetro al finalizar
- **Referencia del odómetro inicial:** Muestra el `odometer_start` registrado al iniciar
- **Validación:** El kilometraje final debe ser >= al inicial
- **Costo Real:** Campo opcional, muestra el estimado como placeholder
- **Notas de Finalización:** Detalle de trabajos realizados

```javascript
// Al abrir modal de completar:
// 1. Cargar datos del mantenimiento via API
// 2. Mostrar odometer_start como referencia
// 3. Establecer min del campo = odometer_start
// 4. Validar antes de enviar
```

---

## Fase 12: Dashboard Analítico y KPIs

### 12.1 Objetivo

Proporcionar una vista general de indicadores clave por área y vehículo para propietarios y administradores.

### 12.2 Elementos Requeridos (`dashboard.php`)

- **Tarjetas resumen:**
    - Vehículos totales / activos / en mantenimiento / disponibles.
    - Rentas activas y rentas del mes.
    - Mantenimientos programados para la semana.
- **Gráficos (Chart.js):**
    - Kilometraje recorrido por vehículo en periodo seleccionado.
    - Distribución de tipos de mantenimiento.
    - Uso por área (rentas por semana/mes).
- **Tabla de actividades recientes:** últimos movimientos (rentas creadas, retornos, mantenimientos completados).
- **Filtros de rango de fechas** y descargas rápidas de datos (CSV).
- **Modo Owner:** vista global con selector de área embebido; modo área: métricas solo del contexto actual.

### 12.3 Fuente de Datos

- Consumir JSON filtrados según `Middleware::getUserVehicleIds()`.
- Calcular KPIs en `DashboardService` (clase utilitaria opcional) para reutilizar lógica en reportes.

### 12.4 Vehículos Ocupados

El dashboard incluye una **tabla prominente de vehículos ocupados** y una **notificación en la barra de navegación**.

#### 12.4.1 Tabla de Vehículos Ocupados

```php
// Estados de vehículo que se consideran "ocupados"
$occupiedStatuses = ['rented', 'maintenance', 'unavailable'];
$occupiedVehicles = array_filter($vehicles, function($v) use ($occupiedStatuses) {
    return in_array($v['status'], $occupiedStatuses);
});
```

**Columnas de la tabla:**
- Placa + Marca/Modelo
- Estado (badge con color)
- Tipo de salida (Renta/Diligencia/Otro)
- Asignado a (Cliente o Responsable)
- Desde (fecha de inicio)
- Acciones (Ver Vehículo, Ver Renta/Salida, Check-in)

#### 12.4.2 Notificación en Navbar

- Icono de campana (`bi-bell-fill`) con badge contador
- Dropdown con lista de vehículos ocupados
- Enlace al dashboard desde el dropdown

#### 12.4.3 Modales de Acción

**Modal de Detalles de Vehículo (`vehicleDetailsModal`):**
- Información completa del vehículo (placa, marca, modelo, año, color)
- Ubicación actual
- Estadísticas de kilometraje

**Modal de Detalles de Renta (`rentalDetailsModal`):**
- Datos del cliente o responsable interno
- Tipo de viaje (badge con color)
- Fechas de salida y retorno estimado
- Datos del vehículo

**Modal de Check-in (`checkinModal`):**
- Formulario para registrar el retorno del vehículo
- Secciones dinámicas según el tipo de viaje:

| Tipo | Sección Visible | Campos |
|------|-----------------|--------|
| `rental` | Cálculo de Costos | Km recorridos × Tarifa, Aportes adicionales, Gastos a reembolsar, Total a pagar |
| `errand/other` | Gastos del Vehículo | Checkboxes de gastos (Gasolina, Peaje, etc.) con montos |

**Campos comunes del Check-in:**
- Fecha y hora de retorno
- Kilometraje final
- Nivel de combustible final
- Condición del vehículo
- Checkbox "Requiere mantenimiento"
- Observaciones

**JavaScript del Modal Check-in:**
```javascript
function openCheckinModal(rentalId) {
    // 1. Obtener datos de la renta vía API
    // 2. Detectar tipo de viaje (rental/errand/other)
    // 3. Mostrar sección correspondiente:
    //    - rental: rentalCostsSection (cálculo por km)
    //    - errand/other: errandExpensesSection (gastos itemizados)
    // 4. Configurar listeners para cálculos en tiempo real
}

// Cálculo automático para rentas
function updateCostCalculations() {
    const kmTraveled = returnKm - departureKm;
    const rentalCost = kmTraveled * ratePerKm;
    const total = rentalCost + additionalCharges - discounts;
}

// Cálculo de gastos para diligencias
function updateTotalExpenses() {
    let total = 0;
    document.querySelectorAll('.expense-checkbox:checked').forEach(cb => {
        const amount = document.querySelector(`.expense-amount[data-expense="${cb.dataset.expense}"]`);
        total += parseFloat(amount.value) || 0;
    });
}
```

#### 12.4.4 Consistencia entre Dashboard y rentals.php

**IMPORTANTE:** Los modales de acciones en `dashboard.php` deben comportarse idénticamente a los de `rentals.php`:

**Estructura de Datos de la API (`GET /api/rentals.php?action=get&id=xxx`):**
```json
{
  "success": true,
  "rental": {
    "id": "...",
    "trip_type": "rental|errand|other",
    "vehicle_info": { "plate": "...", "brand": "...", "model": "..." },
    "departure": {
      "datetime": "...",
      "odometer": 12345,
      "fuel_level": "full",
      "vehicle_condition": "good"
    },
    "departure_odometer": 12345,  // Campo legacy
    "client": { "name": "...", "phone": "..." },  // Solo si trip_type=rental
    "internal": { "responsible": "...", "destination": "...", "purpose": "..." },
    "financials": {
      "rate_per_km": 0.50,
      "rental_cost": 0,
      "additional_charges": 0,
      "discounts": 0,
      "total_cost": 0
    }  // Solo si trip_type=rental
  }
}
```

**Acceso a datos en JavaScript:**
```javascript
// Kilometraje de salida - soportar ambas estructuras
const departureKm = rental.departure?.odometer || rental.departure_odometer || 0;

// Tarifa por km - solo existe para rentas
const ratePerKm = rental.financials?.rate_per_km || 0;

// Cliente o responsable según tipo
const clientInfo = rental.trip_type === 'rental' 
    ? rental.client?.name 
    : rental.internal?.responsible;
```

**Event Listeners del Modal Check-in:**
Los listeners deben registrarse dentro de `DOMContentLoaded` para asegurar que el DOM esté listo:
```javascript
document.addEventListener('DOMContentLoaded', function() {
    // Listeners para cálculos de costos
    document.getElementById('checkinReturnKm')?.addEventListener('input', updateCostCalculations);
    document.getElementById('additionalCharges')?.addEventListener('input', updateCostCalculations);
    document.getElementById('discounts')?.addEventListener('input', updateCostCalculations);
    
    // Listeners para gastos de diligencias
    document.querySelectorAll('.expense-checkbox').forEach(cb => {
        cb.addEventListener('change', handleExpenseCheckbox);
    });
});
```

#### 12.4.5 Modal de Edición de Salidas

**Campos Editables por Tipo de Salida:**

| Campo | rental | errand/other |
|-------|--------|--------------|
| `client.name` | ✅ | ❌ |
| `client.phone` | ✅ | ❌ |
| `client.email` | ✅ | ❌ |
| `rate_per_km` | ✅ | ❌ |
| `internal.responsible` | ❌ | ✅ |
| `internal.destination` | ❌ | ✅ |
| `internal.purpose` | ❌ | ✅ |
| `fuel_start` | ✅ | ✅ |
| `vehicle_condition_start` | ✅ | ✅ |
| `notes_checkout` | ✅ | ✅ |

**Backend (RentalManager::update):**
```php
// La función update acepta los siguientes datos según trip_type:
if ($tripType === 'rental') {
    $updates['client'] = [
        'name' => $data['client_name'] ?? $rental['client']['name'],
        'phone' => $data['client_phone'] ?? $rental['client']['phone'],
        // ...
    ];
    $updates['financials']['rate_per_km'] = $data['rate_per_km'];
} else {
    $updates['internal'] = [
        'responsible' => $data['responsible_name'] ?? $rental['internal']['responsible'],
        'destination' => $data['destination'] ?? $rental['internal']['destination'],
        // ...
    ];
}
```

---

## Fase 13: Reportes y Exportaciones

### 13.1 Objetivo

Generar reportes ejecutivos descargables con la información consolidada de rentas y mantenimientos.

### 13.2 Requerimientos

- **Página `reports.php`** accesible para Owner y Primary Admin (personalizable para Admin con flag de configuración).
- **Filtros:** rango de fechas, áreas, vehículos, tipo de reporte (rentas, mantenimientos, costos, kilometraje).
- **Formatos de salida:**
    - HTML con DataTable para visualización rápida.
    - Exportación CSV nativa.
    - Exportación PDF (utilizar librería ligera como Dompdf incluida de forma manual si se aprueba, o generar HTML listo para imprimir).
- **Sección de totales:** kilometraje acumulado, costos por área, número de salidas, tiempos promedio de uso.
- **Historial de exportaciones** opcional guardado en `data/reports_log.json` para auditoría (fecha, usuario, tipo de reporte).

### 13.3 Endpoints API (`api/reports.php`)

| Acción | Método | Descripción |
|--------|--------|-------------|
| `preview` | POST JSON | Genera datos en memoria para la vista previa según filtros |
| `export_csv` | POST JSON | Devuelve archivo CSV descargable |
| `export_pdf` | POST JSON | Devuelve PDF generado (opcional) |

---

## Fase 14: Configuración del Sistema y Backups

### 14.1 Página de Configuración (`settings.php`)

- Acceso exclusivo para Owner.
- Secciones sugeridas:
    - **Preferencias generales:** nombre comercial, logo global, colores por defecto.
    - **Parámetros de negocio:** kilometraje máximo antes de mantenimiento preventivo, bloqueo de rentas con mantenimiento pendiente, permitir editores registrar mantenimientos (`allow_editor_maintenance`).
    - **Notificaciones:** correos de alerta (lista de destinatarios) y toggles para avisos de rentas vencidas o mantenimientos próximos.
    - **Seguridad:** forzar cambio de contraseña cada cierto tiempo, política de longitud mínima.
- Guardar la información en `settings.json` con validación estricta.

### 14.2 Sistema de Backups

- **Ubicación:** carpeta `backups/` (excluir de commits) con subcarpetas por fecha (`YYYY-MM-DD_HHMMSS`).
- **Contenido de cada backup:** copia de `areas.json`, `users.json`, `vehicles.json`, `rentals.json`, `maintenances.json`, `settings.json` comprimidos en `.zip`.
- **Funcionalidades:**
    - Crear backup manual desde UI (Owner) con confirmación.
    - Programar backups automáticos utilizando tarea cron opcional (documentar instrucciones para servidor) o script manual ejecutable (`php scripts/backup.php`).
    - Restaurar backup con confirmación doble y registro en bitácora (`data/restore_log.json`).
- **Seguridad:** proteger carpeta con `.htaccess` (`deny from all`) y advertir al usuario sobre descarga local segura.

#### 14.2.1 Tipos de Backup

| Tipo | Descripción | Contenido |
|------|-------------|-----------|
| **Backup de Datos** | Solo archivos JSON de configuración | `data/*.json` (areas, users, vehicles, rentals, maintenances, settings, trip_config) |
| **Backup Completo** | Datos + archivos adjuntos | `data/*.json` + `uploads/` (fotos de perfil, adjuntos de mantenimientos, imágenes de áreas) |

#### 14.2.2 Acciones de Gestión de Backups

| Acción | Icono | Descripción |
|--------|-------|-------------|
| **Actualizar lista** | `bi-arrow-clockwise` | Refrescar la lista de backups disponibles |
| **Subir backup** | `bi-upload` | Subir un archivo ZIP de backup previamente descargado para agregarlo a la lista |
| **Limpiar backups** | `bi-trash3` | Eliminar backups antiguos manteniendo los N más recientes |
| **Resetear aplicación** | `bi-exclamation-triangle` | Eliminar TODOS los datos excepto usuarios, áreas y sus imágenes |

#### 14.2.3 Funcionalidad: Subir Backup

Permite cargar un archivo ZIP de backup previamente descargado:

- **Validaciones:**
  - Solo archivos `.zip`
  - Debe contener `metadata.json` o archivos JSON válidos
  - Se renombra con sufijo `_uploaded_YYYYMMDD_HHMMSS.zip` para evitar conflictos

- **Flujo:**
  1. Usuario hace clic en botón "Subir backup"
  2. Modal solicita selección de archivo ZIP
  3. Sistema valida el archivo
  4. Se guarda en `backups/` y aparece en la lista
  5. Usuario puede usar "Restaurar" para aplicar los datos

#### 14.2.4 Funcionalidad: Resetear Aplicación

Elimina todos los datos operativos manteniendo la configuración base:

**Archivos/Directorios PRESERVADOS:**
| Elemento | Ruta | Razón |
|----------|------|-------|
| Usuarios | `data/users.json` | Mantener credenciales de acceso |
| Áreas | `data/areas.json` | Mantener estructura organizacional |
| Perfiles | `uploads/profiles/` | Mantener avatares de usuarios |
| Imágenes de áreas | `uploads/areas/` | Mantener logos/imágenes de áreas |
| Archivos ocultos | `.*` (cualquier archivo que inicie con punto) | `.htaccess`, `.gitkeep`, `.gitignore` |

**Archivos/Directorios ELIMINADOS:**
- `data/vehicles.json`
- `data/rentals.json`
- `data/maintenances.json`
- `data/settings.json`
- `data/trip_config.json`
- `data/audit_log.json`
- `data/backup_log.json`
- `data/restore_log.json`
- `uploads/maintenances/*` (adjuntos de mantenimientos)
- `uploads/vehicles/*` (fotos de vehículos)
- `backups/*.zip` (todos los backups)

**Seguridad:**
- Requiere confirmación escribiendo "RESETEAR"
- Solo accesible para Owner
- Se registra en auditoría antes de eliminar el log

### 14.3 Consideraciones de Auditoría

- Registrar en `data/audit_log.json` las operaciones sensibles: creación/edición de rentas, mantenimientos, backups y restauraciones, con timestamp, usuario, IP y detalles relevantes.
- Exponer un endpoint protegido (`api/audit.php`) para consultar logs resumidos (solo Owner).

### 14.4 Mejoras de Visualización de Auditoría (UX Enhancement)

#### 14.4.1 Filtros de Búsqueda Mejorados

La sección de filtros incluye:

| Filtro | Tipo | Descripción |
|--------|------|-------------|
| Tipo de Operación | Select con optgroups | Agrupado por categorías: Rentas, Mantenimientos, Backups, Usuarios, Sesiones |
| Usuario | Select dinámico | Lista de usuarios cargada desde API `/api/users.php` |
| Desde/Hasta | Input date | Rango de fechas para filtrar |
| Dirección IP | Input text | Filtrar por IP específica |

```html
<!-- Estructura de filtros mejorada -->
<div class="row g-3">
    <div class="col-md-3">
        <select id="filterOperation">
            <optgroup label="Rentas/Viajes">...</optgroup>
            <optgroup label="Mantenimientos">...</optgroup>
            ...
        </select>
    </div>
    <div class="col-md-2">
        <select id="filterUser">
            <!-- Carga dinámica desde API -->
        </select>
    </div>
    <div class="col-md-2"><input type="date" id="filterDateFrom"></div>
    <div class="col-md-2"><input type="date" id="filterDateTo"></div>
    <div class="col-md-3">
        <div class="input-group">
            <input type="text" id="filterIp">
            <button id="btnApplyFilters"><i class="bi bi-search"></i></button>
            <button id="btnClearFilters"><i class="bi bi-x-lg"></i></button>
        </div>
    </div>
</div>
```

#### 14.4.2 Tabla de Auditoría Mejorada

La tabla muestra información enriquecida con:

```javascript
// Mapeo de operaciones con colores e iconos
const operationLabels = {
    'rental_create': { label: 'Crear renta/viaje', badge: 'success', icon: 'plus-circle' },
    'rental_update': { label: 'Actualizar renta', badge: 'info', icon: 'pencil' },
    'rental_checkin': { label: 'Check-in', badge: 'primary', icon: 'box-arrow-in-right' },
    'rental_delete': { label: 'Eliminar renta', badge: 'danger', icon: 'trash' },
    'maintenance_create': { label: 'Crear mantenimiento', badge: 'success', icon: 'plus-circle' },
    // ... etc.
};
```

**Características visuales:**
- **Badges con colores semánticos**: Verde para creación, Azul para actualización, Rojo para eliminación
- **Iconos descriptivos**: Cada tipo de operación tiene su icono correspondiente
- **Usuario con rol badge**: Nombre del usuario + badge indicando su rol (owner/admin/editor)
- **IP con icono de red**: Visualización clara de la dirección IP
- **Detalles expandibles**: Click para ver/ocultar detalles JSON formateados

```html
<!-- Ejemplo de fila de tabla mejorada -->
<tr>
    <td>
        <div class="d-flex flex-column">
            <span class="fw-medium">{fecha}</span>
            <small class="text-muted">{hora}</small>
        </div>
    </td>
    <td>
        <span class="badge bg-{color}">
            <i class="bi bi-{icon} me-1"></i>{operacion}
        </span>
    </td>
    <td>
        <span class="fw-medium">{nombre_usuario}</span><br>
        <span class="badge bg-secondary">{rol}</span>
    </td>
    <td>
        <span class="text-muted"><i class="bi bi-hdd-network me-1"></i>{ip}</span>
    </td>
    <td>
        <button class="btn btn-sm btn-outline-info" onclick="toggleDetails('{id}')">
            <i class="bi bi-info-circle"></i>
        </button>
    </td>
</tr>
<!-- Fila de detalles expandible -->
<tr id="details_{id}" style="display:none">
    <td colspan="5">
        <div class="card bg-light">
            <!-- Detalles formateados key:value -->
        </div>
    </td>
</tr>
```

#### 14.4.3 Funcionalidades Adicionales

| Acción | Botón | Descripción |
|--------|-------|-------------|
| Buscar | `btnApplyFilters` | Aplica todos los filtros seleccionados |
| Limpiar | `btnClearFilters` | Resetea todos los filtros y recarga la tabla |
| Refrescar | `btnRefreshAudit` | Recarga datos sin modificar filtros |
| Exportar CSV | `btnExportAudit` | Exporta resultados filtrados a archivo CSV |
| Limpiar logs | `btnCleanupAudit` | Modal para eliminar logs antiguos (con confirmación) |

---

## Notas Técnicas Importantes

### Errores Comunes a Evitar

1. **Conflicto de nombres de variables con header.php**:
   ```php
   // ❌ INCORRECTO - $userAreas se sobrescribe en header.php
   $userAreas = [];
   foreach ($areas as $area) {
       // construir mapa...
   }
   require_once ROOT_PATH . '/views/layout/header.php'; // ¡Sobrescribe $userAreas!
   
   // ✅ CORRECTO - usar nombre único para evitar conflicto
   $userAreasMap = [];  // Nombre diferente
   foreach ($areas as $area) {
       // construir mapa...
   }
   require_once ROOT_PATH . '/views/layout/header.php'; // $userAreasMap no se afecta
   ```
   
   > **Nota**: `views/layout/header.php` define `$userAreas = Middleware::getUserAreas()` para el menú de áreas. Cualquier variable con el mismo nombre será sobrescrita.

2. **Verificar acceso antes de mostrar datos**:
   ```php
   // ❌ INCORRECTO - muestra todos los vehículos
   $vehicles = $vehicleManager->getAll();
   
   // ✅ CORRECTO - solo vehículos accesibles
   $vehicleIds = Middleware::getUserVehicleIds();
   $vehicles = $vehicleManager->getByIds($vehicleIds);
   ```

3. **Siempre verificar permisos en APIs**:
   ```php
   // En api/vehicles.php
   case 'delete':
       $vehicleId = $input['id'];
       
       // Verificar acceso como admin del área
       if (!Middleware::requireVehicleAccess($vehicleId, 'admin')) {
           jsonResponse(['success' => false, 'message' => 'Sin permisos'], 403);
       }
       // ... proceder con eliminación
   ```

4. **Filtrar datos en reportes según área seleccionada**:
   ```php
   $selectedAreaId = $_SESSION['selected_area_id'] ?? null;
   $selectedVehicleId = $_SESSION['selected_vehicle_id'] ?? null;
   
   if ($selectedVehicleId) {
       $filter = ['vehicle_id' => $selectedVehicleId];
   } elseif ($selectedAreaId) {
       $areaVehicles = $areaManager->getById($selectedAreaId)['vehicles'] ?? [];
       $filter = ['vehicle_ids' => $areaVehicles];
   } else {
       $filter = ['vehicle_ids' => Middleware::getUserVehicleIds()];
   }
   ```

4. **Heredoc PHP - No usar etiquetas PHP dentro**:
   ```php
   // ❌ INCORRECTO
   $html = <<<HTML
   <script>let url = '<?= BASE_URL ?>/api';</script>
   HTML;
   
   // ✅ CORRECTO
   $baseUrl = BASE_URL;
   $html = <<<HTML
   <script>let url = '{$baseUrl}/api';</script>
   HTML;
   ```

---

## Fase 15: Mejoras de UX - Tooltips y Navegación

### 15.1 Sistema de Tooltips en Tablas

Se implementan tooltips informativos de Bootstrap en todas las tablas principales para mejorar la comprensión del usuario:

#### 15.1.1 Encabezados de Tablas con Tooltips

```html
<!-- Inicialización global en footer.php -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const tooltipTriggerList = document.querySelectorAll('[data-bs-toggle="tooltip"]');
    tooltipTriggerList.forEach(tooltipTriggerEl => {
        new bootstrap.Tooltip(tooltipTriggerEl);
    });
});
</script>
```

#### 15.1.2 Tooltips por Página

| Página | Tabla | Columnas con Tooltips |
|--------|-------|----------------------|
| `vehicles.php` | Lista de vehículos | Vehículo, Placa, Tipo, Estado, Área, Kilometraje, Acciones |
| `rentals.php` | Lista de salidas | Vehículo, Tipo, Cliente/Responsable, Destino, Salida, Retorno, Km, Estado, Acciones |
| `users.php` | Lista de usuarios | Usuario, Rol, Áreas Asignadas, Estado, Último Acceso, Acciones |
| `dashboard.php` | Vehículos ocupados | Vehículo, Estado, Tipo, Responsable/Cliente, Salida, Acciones |
| `settings.php` | Listas de configuración | Botones de eliminar con tooltip |

#### 15.1.3 Tooltips en Botones de Acción

Todos los botones de acción en tablas incluyen:
```html
<button data-bs-toggle="tooltip" data-bs-placement="top" title="Descripción de la acción">
    <i class="bi bi-icon"></i>
</button>
```

### 15.2 Página de Selección de Área (`select-area.php`)

#### 15.2.1 Flujo de Navegación en 2 Pasos

```
┌─────────────────────────────────────────────────────────┐
│  PASO 1: Selección de Área                              │
│  ┌─────────┐  ┌─────────┐  ┌─────────┐                 │
│  │ Área 1  │  │ Área 2  │  │ Área 3  │                 │
│  │ 3 veh.  │  │ 1 veh.  │  │ 5 veh.  │                 │
│  └────┬────┘  └────┬────┘  └────┬────┘                 │
│       │            │            │                       │
└───────┼────────────┼────────────┼───────────────────────┘
        │            │            │
        v            v            v
   Si >1 veh    Dashboard    Si >1 veh
        │                         │
        v                         v
┌───────────────────────────────────────────────────────┐
│  PASO 2: Selección de Vehículo (Solo si área >1 veh)  │
│  ┌─────────┐  ┌─────────┐  ┌─────────┐                │
│  │ Veh. 1  │  │ Veh. 2  │  │ Veh. 3  │                │
│  └─────────┘  └─────────┘  └─────────┘                │
└───────────────────────────────────────────────────────┘
```

#### 15.2.2 Indicadores de Paso

```html
<!-- Paso 1: Selección de área -->
<div class="d-flex justify-content-center gap-2 mt-3 mb-2">
    <span class="badge bg-primary px-3 py-2">
        <i class="bi bi-1-circle-fill me-1"></i>Área
    </span>
    <i class="bi bi-chevron-right text-white-50 align-self-center"></i>
    <span class="badge bg-secondary px-3 py-2 opacity-50">
        <i class="bi bi-2-circle me-1"></i>Vehículo
    </span>
</div>
<p class="text-white-50 small mb-0">
    <i class="bi bi-info-circle me-1"></i>
    El paso 2 solo aparece si el área tiene más de 1 vehículo
</p>

<!-- Paso 2: Selección de vehículo -->
<div class="d-flex justify-content-center gap-2 mb-3">
    <span class="badge bg-success px-3 py-2">
        <i class="bi bi-check-circle-fill me-1"></i>1. Área
    </span>
    <i class="bi bi-chevron-right text-white-50 align-self-center"></i>
    <span class="badge bg-primary px-3 py-2">
        <i class="bi bi-2-circle-fill me-1"></i>Vehículo
    </span>
</div>
```

#### 15.2.3 Tarjetas de Área Mejoradas

Las tarjetas de área muestran:
- **Logo o icono**: Si el área tiene logo, se muestra; sino, icono de edificio
- **Nombre del área**: Título principal
- **Badge "Selección de vehículo"**: Solo si el área tiene >1 vehículos
- **Conteo de vehículos**: Con tooltip informativo
- **Conteo de usuarios**: Incluye primary_admins + admins + editors
- **Enlace a website**: Si está configurado (con tooltip)

```php
<?php 
$vehicleCount = count($area['vehicles'] ?? []);
$userCount = count($area['primary_admins'] ?? []) + count($area['admins'] ?? []) + count($area['editors'] ?? []);
$hasMultipleVehicles = $vehicleCount > 1;
?>
<div class="area-card">
    <div class="area-header">
        <h5><?= htmlspecialchars($area['name']) ?></h5>
        <?php if ($hasMultipleVehicles): ?>
        <span class="badge bg-light text-dark mt-2" data-bs-toggle="tooltip" 
              title="Esta área tiene múltiples vehículos, podrás seleccionar uno específico">
            <i class="bi bi-layers me-1"></i>Selección de vehículo
        </span>
        <?php endif; ?>
    </div>
    <div class="area-body">
        <span data-bs-toggle="tooltip" title="<?= $vehicleCount ?> vehículo(s) asignado(s)">
            <i class="bi bi-car-front me-1"></i><?= $vehicleCount ?> vehículo<?= $vehicleCount !== 1 ? 's' : '' ?>
        </span>
        <span data-bs-toggle="tooltip" title="<?= $userCount ?> usuario(s) con acceso">
            <i class="bi bi-people me-1"></i><?= $userCount ?> usuario<?= $userCount !== 1 ? 's' : '' ?>
        </span>
    </div>
</div>
```

### 15.3 Mejoras Visuales de Botones de Acción

Se implementan estilos CSS mejorados para los botones de acción en tablas, modales y cards, garantizando visibilidad óptima en modo claro y oscuro.

#### 15.3.1 Estilos CSS para Botones de Acción

```css
/* ============================================
   BOTONES DE ACCIÓN EN TABLAS
   Estilos mejorados para visibilidad en modo claro/oscuro
   ============================================ */

/* Botones outline mejorados para modo claro */
.table .btn-outline-primary {
    color: #0d6efd;
    border-color: #0d6efd;
    background-color: rgba(13, 110, 253, 0.05);
}

.table .btn-outline-primary:hover {
    color: #fff;
    background-color: #0d6efd;
    transform: translateY(-1px);
    box-shadow: 0 2px 5px rgba(13, 110, 253, 0.3);
}

/* Similar para otros colores: secondary, success, danger, warning, info, dark */

/* ============================================
   BOTONES DE ACCIÓN - MODO OSCURO
   ============================================ */

[data-bs-theme="dark"] .table .btn-outline-primary {
    color: #6ea8fe;
    border-color: #6ea8fe;
    background-color: rgba(110, 168, 254, 0.1);
}

[data-bs-theme="dark"] .table .btn-outline-primary:hover {
    color: #fff;
    background-color: #0d6efd;
    box-shadow: 0 2px 8px rgba(13, 110, 253, 0.5);
}

/* Similar para otros colores en modo oscuro */
```

#### 15.3.2 Características de los Botones Mejorados

| Característica | Modo Claro | Modo Oscuro |
|----------------|------------|-------------|
| **Color de texto** | Color del botón original | Versión más clara/brillante |
| **Background** | Ligero tinte del color (5-10% opacidad) | Tinte más visible (10-15% opacidad) |
| **Border** | Color sólido del botón | Mismo color, más visible |
| **Hover** | Color sólido, texto blanco/negro | Color sólido con sombra más intensa |
| **Transición** | `translateY(-1px)` + sombra suave | `translateY(-1px)` + sombra más intensa |

#### 15.3.3 Colores por Tipo de Acción

| Acción | Clase | Color Claro | Color Oscuro |
|--------|-------|-------------|--------------|
| Ver detalles | `btn-outline-primary` | #0d6efd | #6ea8fe |
| Editar | `btn-outline-secondary` | #6c757d | #a7acb1 |
| Restaurar | `btn-outline-success` | #198754 | #75b798 |
| Eliminar | `btn-outline-danger` | #dc3545 | #ea868f |
| Conductor | `btn-outline-warning` / `btn-warning` | #ffc107 | #ffda6a |
| Transferir | `btn-outline-info` | #0dcaf0 | #6edff6 |
| Código QR | `btn-outline-dark` | #212529 | #dee2e6 |

#### 15.3.4 Páginas Afectadas

Los estilos se aplican automáticamente a:
- `dashboard.php` - Tabla de vehículos ocupados
- `vehicles.php` - Lista de vehículos con todas las acciones
- `rentals.php` - Lista de salidas/rentas
- `maintenances.php` - Lista de mantenimientos
- `users.php` - Lista de usuarios
- `settings.php` - Listas de configuración
- `reports.php` - Tablas de reportes

#### 15.3.5 Archivo CSS

Los estilos están ubicados en:
```
assets/css/style.css
```

Sección: `BOTONES DE ACCIÓN EN TABLAS`

---

## Fase 13: Reportes y Exportaciones - IMPLEMENTACIÓN COMPLETADA ✅

### 13.1 Descripción General

Sistema de reportes ejecutivos con filtros avanzados y exportación a múltiples formatos.

### 13.2 Archivos Creados

| Archivo | Descripción |
|---------|-------------|
| `reports.php` | Página principal de reportes con filtros y vista previa |
| `api/reports.php` | API para generar y exportar reportes |
| `includes/ReportManager.php` | Clase gestora de lógica de reportes |

### 13.3 Tipos de Reportes Disponibles

| Tipo | Clave | Descripción |
|------|-------|-------------|
| Salidas y Rentas | `rentals` | Historial de salidas, rentas y diligencias |
| Mantenimientos | `maintenances` | Registro de mantenimientos preventivos y correctivos |
| Costos Consolidados | `costs` | Análisis de costos por vehículo y área |
| Kilometraje | `mileage` | Reporte de kilometraje recorrido por vehículo |
| Estado de Vehículos | `vehicles` | Estado actual y estadísticas de la flota |
| Resumen Ejecutivo | `summary` | Resumen general con métricas clave |

### 13.4 Filtros Disponibles

- **Rango de fechas**: Fecha inicio y fin
- **Áreas**: Selección múltiple de áreas
- **Vehículos**: Selección múltiple de vehículos
- **Tipo de reporte**: Selector con descripción dinámica

### 13.5 Formatos de Exportación

| Formato | Descripción |
|---------|-------------|
| Vista Previa | DataTable interactivo con paginación y búsqueda |
| CSV | Archivo descargable con todos los datos y totales |
| PDF/Imprimir | Modal con vista optimizada para impresión |

### 13.6 Permisos

- **Owner**: Acceso total a todos los reportes y todas las áreas
- **Primary Admin**: Acceso a reportes de sus áreas asignadas
- **Otros roles**: Sin acceso

### 13.7 Características de la Interfaz

```
┌─────────────────────────────────────────────────────────────────┐
│  Reportes y Exportaciones                                       │
├─────────────────────────────────────────────────────────────────┤
│  Configuración del Reporte                                      │
│  ┌───────────────┬───────────────┬───────────────┐              │
│  │ Tipo Reporte  │ Rango Fechas  │ Áreas         │              │
│  │ [Dropdown]    │ [Date-Date]   │ [Multi-sel]   │              │
│  ├───────────────┼───────────────┼───────────────┤              │
│  │ Vehículos     │ [Vista Previa] [CSV] [PDF]    │              │
│  │ [Multi-sel]   │                               │              │
│  └───────────────┴───────────────────────────────┘              │
├─────────────────────────────────────────────────────────────────┤
│  [Salidas] [Mant.] [Costos] [Km] [Vehículos] [Resumen]          │
│  (Tarjetas de selección visual de tipo de reporte)              │
├─────────────────────────────────────────────────────────────────┤
│  Resumen del Reporte                                            │
│  ┌──────────┬──────────┬──────────┬──────────┐                  │
│  │ Total    │ Km Total │ Ingresos │ Complet. │                  │
│  │   25     │  1,234   │ $45,000  │    20    │                  │
│  └──────────┴──────────┴──────────┴──────────┘                  │
├─────────────────────────────────────────────────────────────────┤
│  Resultados                                     [25 registros]  │
│  ┌─────────────────────────────────────────────────────────────┐│
│  │ Fecha | Placa | Vehículo | Área | Tipo | Cliente | Km | Tot ││
│  │───────────────────────────────────────────────────────────────│
│  │ 2024-01-15 | ABC123 | Toyota Corolla | Norte | Renta | ... ││
│  │ ...                                                         ││
│  └─────────────────────────────────────────────────────────────┘│
└─────────────────────────────────────────────────────────────────┘
```

### 13.8 API Endpoints

| Endpoint | Método | Acción | Descripción |
|----------|--------|--------|-------------|
| `api/reports.php` | POST | `get_types` | Obtener tipos de reportes disponibles |
| `api/reports.php` | POST | `preview` | Generar vista previa del reporte |
| `api/reports.php` | POST | `export_csv` | Exportar reporte a CSV |
| `api/reports.php` | POST | `export_pdf` | Preparar reporte para impresión |

### 13.9 Estructura de Respuesta del Reporte

```json
{
    "success": true,
    "report": {
        "type": "rentals",
        "title": "Reporte de Salidas y Rentas",
        "period": "2024-01-01 al 2024-01-31",
        "generated_at": "2024-01-31 12:00:00",
        "data": [...],
        "totals": {
            "count": 25,
            "km_total": 1234,
            "revenue": 45000,
            "by_type": {"rental": 15, "errand": 8, "other": 2},
            "by_status": {"returned": 20, "in_progress": 5}
        },
        "columns": {
            "date": "Fecha",
            "plate": "Placa",
            ...
        }
    }
}
```

### 13.10 Historial de Exportaciones

Las exportaciones se registran en `data/reports_log.json`:

```json
[
    {
        "id": "log_abc123",
        "user_id": "user_123",
        "report_type": "rentals",
        "format": "csv",
        "timestamp": "2024-01-31 12:00:00"
    }
]
```

---

## Instrucción Inicial

Para comenzar este proyecto desde cero:

1. **Fase 1**: Implementar el sistema RBAC Middleware con `Middleware.php` y `AreaManager.php`
2. **Fase 2**: Crear el sistema de autenticación con soporte para imagen de perfil
3. **Fase 3**: Implementar el selector de área y vehículo post-login
4. **Fase 4**: Crear el archivo `areas.json` con los datos proporcionados
5. **Fase 5**: Actualizar el footer con el diseño solicitado
6. **Fase 6**: Modificar todas las páginas para filtrar datos según área/vehículo seleccionado

¿Deseas comenzar con la Fase 1?

---

## Actualización Operativa Abril 2026

### A. Unificación de Operaciones (Salidas + Mantenimientos)

1. El registro de operaciones se consolida en un único flujo en `rentals.php`.
2. Se define un solo modal de registro de salida con estos tipos válidos:
    - `rental` (Renta)
    - `errand` (Diligencia)
    - `maintenance` (Mantenimiento/Reparación)
3. El tipo legacy `other` se considera de compatibilidad histórica y debe normalizarse a `errand` en UI, API, reportes y migraciones.
4. `maintenances.php` queda como vista simplificada de consulta y navegación, no como flujo principal de creación.

### B. Historial Unificado en Vehículos

1. La vista de detalle de vehículo debe mostrar historial unificado de operaciones (rentas, diligencias y mantenimientos).
2. El endpoint de vehículo debe exponer operaciones enriquecidas para facilitar trazabilidad por unidad.

### C. Mantenimiento por Kilometraje (Nuevo Requerimiento)

#### C.1 Captura de intervalo en mantenimiento

En operaciones de tipo `maintenance`, el formulario debe permitir capturar el próximo intervalo recomendado:

- `next_service_interval_km_min` (ej. 7000)
- `next_service_interval_km_max` (ej. 10000)

Estos campos son opcionales pero altamente recomendados para mantenimientos preventivos.

#### C.2 Cálculo de objetivo de kilometraje

Al cerrar un mantenimiento (check-in con odómetro final):

- `next_service_due_odometer_min = return_odometer + next_service_interval_km_min`
- `next_service_due_odometer_max = return_odometer + next_service_interval_km_max`

Si ambos intervalos existen y están invertidos, el sistema debe normalizar automáticamente (`min <= max`).

#### C.3 Estados de alerta por kilometraje

Con base en el kilometraje actual del vehículo:

1. `programado`: aún no alcanza `next_service_due_odometer_min`
2. `due` (dentro de rango): `current_mileage >= due_min` y `current_mileage < due_max` (si existe max)
3. `overdue` (vencido por km): `current_mileage >= due_max`

Si solo existe `due_min`, al alcanzarlo se considera `due`.

#### C.4 Notificaciones en la aplicación

La app debe mostrar estas alertas en:

1. Tarjeta `Tareas Pendientes` del dashboard
2. Campana de notificaciones global (navbar/header)

Prioridad visual:

- `overdue`: rojo (crítico)
- `due`: amarillo (preventivo)

Cada notificación debe incluir al menos:

- Vehículo (placa + nombre)
- Kilometraje actual
- Rango objetivo (`due_min` / `due_max`)
- Acceso directo a la gestión de mantenimientos

### D. Compatibilidad y Datos

1. Mantener campos legacy en `rentals` para no romper histórico ni reportes existentes.
2. En la migración de datos separados (`rentals.json` + `maintenances.json`), los mantenimientos deben almacenarse como `trip_type = maintenance` dentro del flujo unificado.
3. Las validaciones de permisos RBAC por área permanecen vigentes para creación, edición y cierre de operaciones.

### E. Regla Opcional de Bloqueo de Rentas

1. Se agrega una opción de configuración global en `trip_config.json`:
    - `block_rentals_on_overdue_maintenance_km` (boolean, default `false`)
2. Cuando está habilitada, el sistema debe impedir crear operaciones de tipo `rental` si el vehículo tiene mantenimiento por km vencido.
3. Criterio de vencimiento para bloqueo:
    - existe al menos una operación `maintenance` cerrada (`status = returned`) con `next_service_due_odometer_max` definido y
    - `vehicle.mileage >= next_service_due_odometer_max`.
4. El bloqueo debe devolver un mensaje claro de negocio con kilometraje actual y límite de mantenimiento.
5. La regla no bloquea diligencias (`errand`) ni operaciones de mantenimiento (`maintenance`), solo nuevas rentas (`rental`).

### F. Fase 1 - Notificaciones Persistentes (Implementada)

Se implementa una primera fase para evitar acumulación y habilitar gestión por usuario en la campana:

1. Persistencia en `data/notifications.json` mediante `NotificationManager`.
2. Sincronización de alertas operativas actuales:
    - mantenimiento por km vencido (`maintenance_overdue_km`)
    - próximo mantenimiento por km (`maintenance_due_km`)
    - vehículo ocupado (`vehicle_occupied`)
3. Dedupe por clave (`dedupe_key`) para no crear duplicados en cada render del header.
4. Estado activo/inactivo de notificación para cerrar automáticamente alertas cuando deja de aplicar la condición.
5. Gestión por usuario:
    - marcar como leída
    - marcar todas como leídas
    - eliminar (ocultar) por usuario
6. API dedicada `api/notifications.php` con acciones:
    - `list`
    - `mark_read`
    - `mark_all_read`
    - `delete`
    - `cleanup`
7. Limpieza anti-acumulación:
    - limpieza automática de notificaciones inactivas antiguas
    - botón de limpieza global (owner) desde la campana

> Nota: El envío por correo y preferencias avanzadas de eventos se deja para la siguiente fase.

### G. Fase 2 - Centro de Notificaciones + Integración Post SMTP (Implementada)

Se implementa una segunda fase orientada a operación diaria y limpieza activa:

1. Nueva vista `notifications.php` (Centro de Notificaciones) con:
    - filtros por estado (todas/sin leer/leídas)
    - filtro por severidad
    - filtro por tipo y texto libre
    - paginación
2. Acciones individuales:
    - marcar leída
    - marcar no leída
    - eliminar
3. Acciones masivas:
    - marcar todas como leídas
    - eliminar leídas
4. API `api/notifications.php` extendida con:
    - `mark_unread`
    - `delete_read`
    - soporte de filtros + paginación en `list`
5. Navegación:
    - acceso al centro desde sidebar y dropdown de campana
6. Integración de correo con WordPress Post SMTP (puente por endpoint):
    - configuración en `settings.php` y `trip_config.json`
    - campos: habilitar envío, destinatario, eventos, endpoint y token
    - envío automático cuando se crea una notificación de tipo permitido
7. Validación operativa:
    - botón de "Enviar Correo de Prueba" en configuración
    - verificación de éxito/error del endpoint para facilitar diagnóstico con Brevo/Post SMTP
8. Entorno local con certificados autofirmados:
    - opción configurable `notifications_allow_self_signed_ssl`
    - permite desactivar validación SSL solo para desarrollo (localhost)
    - en producción debe permanecer desactivada

> Recomendación técnica: usar un endpoint autenticado en WordPress (REST) que reciba payload JSON y delegue el envío al plugin Post SMTP.

