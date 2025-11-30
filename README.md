# CarTracker - Sistema de Gestión Vehicular y Rentas

Sistema web completo para el registro, seguimiento, mantenimiento y renta de vehículos. Desarrollado en PHP 8+ con arquitectura basada en archivos JSON.

![PHP Version](https://img.shields.io/badge/PHP-8.0%2B-blue)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5.3-purple)
![License](https://img.shields.io/badge/License-MIT-green)

## 🚗 Descripción

CarTracker es una aplicación web ligera y portable que permite gestionar una flota de vehículos, incluyendo:

- ✅ Registro y administración de vehículos con galería de fotos
- ✅ Control de kilometraje en tiempo real
- ✅ Historial completo de mantenimientos y reparaciones
- ✅ Sistema de rentas por kilometraje con checkout/checkin
- ✅ Dashboard interactivo con métricas y gráficas
- ✅ Reportes exportables (CSV)
- ✅ Sistema de backups automatizado
- ✅ Control de acceso basado en roles (RBAC)

## 📸 Capturas de Pantalla

### Dashboard
El dashboard principal muestra un resumen de la flota, ingresos del mes, alertas y actividad reciente.

### Gestión de Vehículos
CRUD completo con galería de fotos, estados y tarifas por kilómetro.

### Sistema de Rentas
Flujo completo de checkout/checkin con cálculo automático de costos.

## 📁 Estructura del Proyecto

```
car/
├── api/                    # Endpoints de la API REST
│   ├── auth.php           # Autenticación
│   ├── users.php          # Gestión de usuarios
│   ├── vehicles.php       # CRUD de vehículos
│   ├── maintenances.php   # CRUD de mantenimientos
│   ├── rentals.php        # CRUD de rentas
│   └── stats.php          # Estadísticas y exportación
├── assets/                 # Recursos estáticos
│   ├── css/               # Hojas de estilo personalizadas
│   ├── js/                # Scripts JavaScript
│   └── img/               # Imágenes del sistema
├── data/                   # Almacenamiento JSON (protegido)
│   ├── users.json         # Usuarios y roles
│   ├── vehicles.json      # Datos de vehículos
│   ├── maintenances.json  # Historial de mantenimientos
│   ├── rentals.json       # Registro de rentas
│   └── backups/           # Backups del sistema
├── includes/               # Clases PHP
│   ├── JsonHandler.php    # Manejador de archivos JSON
│   ├── Auth.php           # Sistema de autenticación
│   ├── UserManager.php    # Gestión de usuarios
│   ├── VehicleManager.php # Gestión de vehículos
│   ├── MaintenanceManager.php # Gestión de mantenimientos
│   ├── RentalManager.php  # Gestión de rentas
│   ├── FileUploader.php   # Subida de archivos
│   ├── Middleware.php     # Middleware de seguridad
│   └── BackupManager.php  # Sistema de backups
├── uploads/                # Archivos subidos (imágenes)
│   └── vehicles/          # Fotos de vehículos
├── views/                  # Vistas y layouts
│   └── layout/            # Header y Footer comunes
├── config.php              # Configuración global
├── index.php               # Redirección a login/dashboard
├── login.php               # Página de login
├── logout.php              # Cerrar sesión
├── dashboard.php           # Dashboard principal
├── vehicles.php            # Gestión de vehículos
├── maintenances.php        # Gestión de mantenimientos
├── rentals.php             # Gestión de rentas
├── reports.php             # Reportes y estadísticas
├── users.php               # Gestión de usuarios
├── profile.php             # Perfil de usuario
├── backups.php             # Sistema de backups
├── .htaccess               # Configuración Apache
└── README.md               # Este archivo
```

## 🛠️ Requisitos

- **PHP 8.0** o superior
- **Servidor web Apache** con mod_rewrite habilitado
- Extensiones PHP requeridas:
  - `json` - Manejo de JSON
  - `session` - Manejo de sesiones
  - `zip` - Para backups (ZipArchive)
  - `gd` o `imagick` - Para redimensionar imágenes (opcional)

## ⚙️ Instalación

### 1. Clonar o descargar el proyecto

```bash
# Clonar repositorio
git clone [url-del-repositorio] car

# O descargar y extraer el ZIP en la carpeta del servidor web
```

### 2. Configurar permisos

```bash
# Linux/Mac
chmod -R 755 car/
chmod -R 777 car/data/
chmod -R 777 car/uploads/

# Windows (XAMPP/Laragon)
# Los permisos generalmente ya están configurados
```

### 3. Configurar el servidor web

#### Apache (recomendado)
Asegúrate de que `mod_rewrite` esté habilitado:
```bash
# Linux
sudo a2enmod rewrite
sudo systemctl restart apache2
```

#### Nginx
Agrega esta configuración al bloque server:
```nginx
location /car/ {
    try_files $uri $uri/ /car/index.php?$query_string;
}

location ~ /car/data/ {
    deny all;
}
```

### 4. Verificar la configuración

1. Accede a `http://localhost/car/` en tu navegador
2. Deberías ver la página de login
3. Usa las credenciales por defecto para acceder

## 👤 Credenciales por Defecto

| Usuario | Contraseña | Rol |
|---------|------------|-----|
| `admin` | `password` | Owner |

⚠️ **IMPORTANTE:** Cambia la contraseña por defecto inmediatamente después del primer inicio de sesión en la sección "Mi Perfil".

## 🔐 Roles del Sistema

| Rol | Nivel | Permisos |
|-----|-------|----------|
| **Owner** | 100 | Gestión total: usuarios, backups, configuración y todas las operaciones |
| **Admin** | 50 | Gestión de flota: vehículos, mantenimientos, rentas y reportes |
| **Editor** | 10 | Operaciones básicas: checkout/checkin de rentas, ver vehículos |

### Permisos detallados

```
Owner (nivel 100):
├── Gestión de usuarios (crear, editar, eliminar)
├── Backups del sistema (crear, restaurar, descargar)
├── Configuración del sistema
├── Todos los permisos de Admin y Editor
│
Admin (nivel 50):
├── Gestión completa de vehículos
├── Gestión completa de mantenimientos
├── Gestión completa de rentas
├── Acceso a reportes y estadísticas
├── Todos los permisos de Editor
│
Editor (nivel 10):
├── Ver vehículos (solo lectura)
├── Realizar checkout de rentas
├── Realizar checkin de rentas
├── Ver dashboard básico
```

## 📦 Tecnologías Utilizadas

### Backend
- **PHP 8+** - Lenguaje principal
- **JSON Files** - Almacenamiento de datos (sin SQL)
- **Sessions** - Manejo de sesiones nativas

### Frontend
- **Bootstrap 5.3** - Framework CSS
- **Bootstrap Icons** - Iconografía
- **jQuery 3.7** - Manipulación DOM
- **DataTables 1.13** - Tablas interactivas
- **Chart.js 4.4** - Gráficas y estadísticas

### Seguridad
- **bcrypt** - Hash de contraseñas (password_hash/verify)
- **CSRF Tokens** - Protección contra CSRF
- **XSS Protection** - Sanitización de inputs
- **RBAC** - Control de acceso basado en roles

## 🔒 Características de Seguridad

1. **Protección de datos**
   - Carpeta `data/` protegida con `.htaccess`
   - Archivos JSON no accesibles vía web

2. **Autenticación**
   - Contraseñas hasheadas con bcrypt
   - Sesiones con regeneración de ID
   - Rate limiting en login (5 intentos / 5 minutos)

3. **Protección de formularios**
   - Tokens CSRF en todos los formularios
   - Validación del token en cada POST

4. **Sanitización**
   - Todos los inputs sanitizados antes de procesar
   - htmlspecialchars() para prevenir XSS
   - Validación de tipos de archivo en uploads

5. **Headers de seguridad**
   - X-Content-Type-Options: nosniff
   - X-Frame-Options: SAMEORIGIN
   - X-XSS-Protection: 1; mode=block

## 🔄 Sistema de Backups

El sistema incluye funcionalidad completa de backups (solo para Owner):

### Crear backup
1. Ir a **Backups** en el menú lateral
2. Click en **Crear Backup**
3. Opcionalmente agregar una descripción
4. El backup incluye todos los datos JSON y archivos subidos

### Restaurar backup
1. Seleccionar el backup de la lista
2. Click en **Restaurar**
3. Confirmar la operación
4. Se creará un backup automático antes de restaurar

### Características
- Backups en formato ZIP
- Máximo 10 backups almacenados (limpieza automática)
- Descarga directa de backups
- Log de operaciones

## 📊 Flujo de Rentas

```
1. CREAR RENTA (estado: pendiente)
   └── Cliente, vehículo, fechas estimadas

2. CHECKOUT (estado: activa)
   ├── Registrar kilometraje inicial
   ├── Hora de salida
   └── Vehículo cambia a "rentado"

3. CHECKIN (estado: completada)
   ├── Registrar kilometraje final
   ├── Calcular km recorridos
   ├── Calcular costo: km × tarifa/km
   ├── Agregar cargos adicionales / descuentos
   └── Vehículo cambia a "disponible"
```

### Fórmula de cálculo
```
Costo Renta = (Km Final - Km Inicial) × Tarifa por Km
Total = Costo Renta + Cargos Adicionales - Descuentos
```

## 🚀 API REST

El sistema expone una API REST para todas las operaciones:

### Endpoints principales

| Método | Endpoint | Descripción |
|--------|----------|-------------|
| GET | `/api/vehicles.php?action=list` | Listar vehículos |
| GET | `/api/vehicles.php?id={id}` | Obtener vehículo |
| POST | `/api/vehicles.php?action=create` | Crear vehículo |
| POST | `/api/vehicles.php?action=update` | Actualizar vehículo |
| POST | `/api/vehicles.php?action=delete` | Eliminar vehículo |
| GET | `/api/rentals.php?action=datatable` | Rentas para DataTables |
| POST | `/api/rentals.php?action=checkout` | Checkout de renta |
| POST | `/api/rentals.php?action=checkin` | Checkin de renta |
| GET | `/api/stats.php?action=summary` | Estadísticas resumen |
| GET | `/api/stats.php?action=export&type=rentals` | Exportar a CSV |

### Autenticación
Todas las llamadas API requieren sesión activa. Headers requeridos:
```
X-CSRF-TOKEN: {token}
X-Requested-With: XMLHttpRequest
```

## 🐛 Solución de Problemas

### Error: "Forbidden" en API
- Verificar que la sesión esté activa
- Comprobar token CSRF en las peticiones

### Error: No se pueden subir imágenes
- Verificar permisos de escritura en `uploads/`
- Comprobar `upload_max_filesize` en php.ini

### Error: No se pueden crear backups
- Verificar que la extensión ZIP esté habilitada
- Comprobar permisos de escritura en `data/backups/`

### Los datos no se guardan
- Verificar permisos de escritura en `data/`
- Comprobar que los archivos JSON no estén corruptos

## 📝 Personalización

### Cambiar colores del tema
Editar las variables CSS en `views/layout/header.php`:
```css
:root {
    --primary-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    --sidebar-width: 260px;
}
```

### Agregar nuevos estados de vehículo
Editar `VEHICLE_STATUSES` en `config.php`:
```php
define('VEHICLE_STATUSES', [
    'available' => ['name' => 'Disponible', 'color' => 'success'],
    'rented' => ['name' => 'En Renta', 'color' => 'primary'],
    // Agregar nuevos estados aquí
]);
```

### Cambiar tarifa por defecto
Editar `DEFAULT_RATE_PER_KM` en `config.php`:
```php
define('DEFAULT_RATE_PER_KM', 5.00);
```

## 📄 Licencia

Este proyecto está bajo licencia MIT. Ver archivo `LICENSE` para más detalles.

## 👥 Contribuir

Las contribuciones son bienvenidas. Por favor:

1. Fork el proyecto
2. Crea una rama para tu feature (`git checkout -b feature/NuevaFuncionalidad`)
3. Commit tus cambios (`git commit -m 'Agregar nueva funcionalidad'`)
4. Push a la rama (`git push origin feature/NuevaFuncionalidad`)
5. Abre un Pull Request

## ✨ Changelog

### v1.0.0 (2024)
- Fase 1: Arquitectura, Configuración y Almacenamiento JSON
- Fase 2: Sistema de Autenticación y RBAC
- Fase 3: Módulo de Gestión de Vehículos
- Fase 4: Módulo de Mantenimiento y Reparaciones
- Fase 5: Módulo de Rentas por Kilometraje
- Fase 6: Dashboard y Reportes
- Fase 7: Seguridad, Backups y Documentación

---

Desarrollado con ❤️ usando PHP y Bootstrap
