# CarTracker - Sistema de Gestión Vehicular y Rentas

Sistema web para el registro, seguimiento, mantenimiento y renta de vehículos.

## 🚗 Descripción

CarTracker es una aplicación web ligera desarrollada en PHP 8+ que permite gestionar una flota de vehículos, incluyendo:

- Registro y administración de vehículos
- Control de kilometraje
- Historial de mantenimientos y reparaciones
- Sistema de rentas por kilometraje
- Dashboard con métricas y reportes

## 📁 Estructura del Proyecto

```
car/
├── api/                    # Endpoints de la API
├── assets/                 # Recursos estáticos
│   ├── css/               # Hojas de estilo
│   ├── js/                # Scripts JavaScript
│   └── img/               # Imágenes del sistema
├── data/                   # Almacenamiento JSON (protegido)
│   ├── users.json         # Usuarios y roles
│   ├── vehicles.json      # Datos de vehículos
│   ├── maintenances.json  # Historial de mantenimientos
│   ├── rentals.json       # Registro de rentas
│   └── backups/           # Backups automáticos
├── includes/               # Clases y helpers PHP
│   └── JsonHandler.php    # Manejador de archivos JSON
├── uploads/                # Archivos subidos (imágenes)
├── views/                  # Vistas HTML/PHP
├── config.php              # Configuración global
└── index.php               # Punto de entrada
```

## 🛠️ Requisitos

- PHP 8.0 o superior
- Servidor web Apache con mod_rewrite habilitado
- Extensión PHP JSON habilitada

## ⚙️ Instalación

1. Clona el repositorio en tu servidor web:
   ```bash
   git clone [url-del-repositorio] car
   ```

2. Asegúrate de que las carpetas `data/` y `uploads/` tengan permisos de escritura:
   ```bash
   chmod 755 data/
   chmod 755 uploads/
   ```

3. Verifica que los archivos `.htaccess` estén configurados correctamente para proteger la carpeta `data/`.

4. Accede al sistema a través de tu navegador.

## 👤 Credenciales por Defecto

- **Usuario:** admin
- **Contraseña:** password

⚠️ **Importante:** Cambia la contraseña por defecto después del primer inicio de sesión.

## 🔐 Roles del Sistema

| Rol | Permisos |
|-----|----------|
| **Owner** | Gestión total del sistema, backups y usuarios |
| **Admin** | Gestión de flota, mantenimientos y rentas |
| **Editor** | Registros básicos y consultas |

## 📦 Tecnologías Utilizadas

- **Backend:** PHP 8+
- **Frontend:** Bootstrap 5, DataTables, Chart.js
- **Almacenamiento:** JSON Files
- **Seguridad:** Password hashing (bcrypt), CSRF tokens, sanitización de inputs

## 🔒 Seguridad

- Los archivos JSON están protegidos contra acceso web directo
- Todas las contraseñas se almacenan hasheadas con bcrypt
- Protección CSRF en formularios
- Sanitización de todos los inputs del usuario
- Control de acceso basado en roles (RBAC)

## 📝 Licencia

Este proyecto está bajo licencia MIT.

## ✨ Versión

**v1.0.0** - Fase 1: Arquitectura, Configuración y Almacenamiento JSON
