# 🚗 CarTracker — Sistema de Gestión Vehicular por Áreas

> Sistema web de control vehicular con RBAC, notificaciones, reportes y envío de correo electrónico mediante plugin WordPress.

![PHP](https://img.shields.io/badge/PHP-8.0%2B-777BB4?logo=php&logoColor=white)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5.3-7952B3?logo=bootstrap&logoColor=white)
![DataTables](https://img.shields.io/badge/DataTables-1.13.7-00A884)
![Chart.js](https://img.shields.io/badge/Chart.js-4.4%2B-FF6384?logo=chartdotjs&logoColor=white)
![License](https://img.shields.io/badge/licencia-MIT-green)

---

## 📋 Descripción

**CarTracker** es una aplicación PHP que permite gestionar flotas vehiculares de forma descentralizada por **áreas organizacionales**. Cada área administra sus propios vehículos, controla las salidas y retornos (rentas), registra mantenimientos y recibe alertas automáticas.

Incluye un sistema de **notificaciones internas** y envío de **correos electrónicos de alerta** mediante el plugin WordPress [CarTracker Mail Bridge](#-plugin-wordpress-cartracker-mail-bridge).

---

## ✨ Características principales

| Módulo | Descripción |
|--------|-------------|
| **Autenticación** | Login con sesiones PHP, RBAC de 4 niveles |
| **Áreas** | Gestión descentralizada de unidades organizacionales |
| **Vehículos** | CRUD completo con fotos y estado en tiempo real |
| **Salidas (Rentas)** | Registro de checkout/checkin con odómetro y conductor |
| **Mantenimientos** | Programación por km, alertas de vencimiento, adjuntos |
| **Notificaciones** | Centro de alertas con severidad (info / warning / danger) |
| **Reportes** | Exportación, gráficas con Chart.js |
| **Auditoría** | Log de acciones con usuario, IP y timestamp |
| **Correo** | Envío de alertas vía WordPress (Post SMTP + Brevo) |

---

## 🏗️ Stack Tecnológico

| Componente | Tecnología | Versión |
|------------|------------|---------|
| Backend | PHP | 8.0+ |
| Frontend CSS | Bootstrap | 5.3 |
| Iconos | Bootstrap Icons + Font Awesome | 1.11+ / 6.x |
| Tablas | DataTables | 1.13.7 |
| Gráficas | Chart.js | 4.4+ |
| Almacenamiento | Archivos JSON | — |
| Entorno local | Laragon / XAMPP | — |

---

## 📁 Estructura del proyecto

```
car/
├── api/                    # Endpoints AJAX (respuestas JSON)
│   ├── areas.php
│   ├── rentals.php
│   ├── vehicles.php
│   ├── maintenances.php
│   ├── reports.php
│   ├── users.php
│   ├── audit.php
│   ├── backups.php
│   └── session.php
├── assets/
│   ├── css/style.css       # Estilos + variables CSS
│   └── js/app.js           # Funciones globales JS
├── data/                   # JSON (protegidos con .htaccess)
│   ├── areas.json
│   ├── users.json
│   ├── vehicles.json
│   ├── rentals.json
│   ├── maintenances.json
│   ├── notifications.json
│   └── audit_log.json
├── includes/               # Clases PHP
│   ├── AuthManager.php
│   ├── Middleware.php      # RBAC
│   ├── AreaManager.php
│   ├── VehicleManager.php
│   ├── RentalManager.php
│   ├── MaintenanceManager.php
│   ├── NotificationManager.php
│   ├── ReportManager.php
│   ├── AuditManager.php
│   ├── BackupManager.php
│   ├── TripConfigManager.php
│   ├── QRGenerator.php
│   └── JsonHandler.php
├── uploads/                # Archivos subidos
│   ├── areas/
│   ├── maintenances/
│   └── profiles/
├── views/layout/
│   ├── header.php
│   └── footer.php
├── wordpress-plugins/
│   └── cartracker-mail-bridge.zip   # Plugin WordPress de correo
├── config.php
├── index.php               # Dashboard
├── login.php
├── vehicles.php
├── rentals.php
├── maintenances.php
├── users.php
├── areas.php
├── reports.php
├── settings.php
└── notifications.php
```

---

## 🔐 Control de acceso (RBAC)

| Rol | Descripción |
|-----|-------------|
| **Owner** | Acceso total, configuración global |
| **Primary Admin** | Administración completa por área |
| **Admin** | Gestión de vehículos, rentas y mantenimientos |
| **Editor** | Solo puede editar sus propias salidas activas |

---

## ⚙️ Instalación local

### Requisitos
- PHP 8.0+
- Laragon, XAMPP o servidor equivalente
- Extensiones PHP: `json`, `session`, `gd` (para QR)

### Pasos

```bash
# 1. Clonar en la carpeta web del servidor
git clone https://github.com/digiraldo/car.git
cd car

# 2. Configurar en config.php:
#    - BASE_URL
#    - EMAIL_ENDPOINT y EMAIL_TOKEN (si usas correo)

# 3. Abrir en el navegador
http://localhost/car/
```

**Usuario inicial:**  
- Usuario: `admin`  
- Contraseña: definida durante la configuración inicial

> ⚠️ Usa una contraseña robusta y cámbiala en el primer inicio de sesión.

---

## 📬 Plugin WordPress: CarTracker Mail Bridge

Para enviar correos de alerta desde CarTracker se utiliza un plugin WordPress que actúa como **bridge seguro** hacia Post SMTP (Brevo / SMTP externo).

### Instalación del plugin

1. Descarga el archivo [`wordpress-plugins/cartracker-mail-bridge.zip`](wordpress-plugins/cartracker-mail-bridge.zip) de este repositorio.
2. En el panel WordPress: **Plugins → Añadir nuevo → Subir plugin**.
3. Selecciona el `.zip` e instálalo.
4. Activa el plugin.
5. Ve a **Ajustes → CarTracker Mail Bridge** y configura:
   - **Token Bearer**: cadena secreta larga y única.
   - **IPs permitidas** *(opcional)*: whitelist de IPs del servidor CarTracker.
   - **Límite por minuto**: protección anti-abuso por IP (recomendado 20).

### Configuración en CarTracker

En `config.php` del proyecto, define:

```php
define('EMAIL_ENDPOINT', 'https://tu-wordpress.com/wp-json/cartracker/v1/send-email');
define('EMAIL_TOKEN',    'tu-token-secreto-aqui');
```

### Flujo de envío

```
CarTracker (PHP)
    → POST /wp-json/cartracker/v1/send-email
        Authorization: Bearer <token>
        { "to": "...", "subject": "...", "html": "..." }
    → Plugin valida token + IP + rate limit
    → wp_mail() → Post SMTP → Brevo / SMTP
```

### Seguridad del plugin

- Autenticación **Bearer token** con `hash_equals()` (resistente a timing attacks)
- Whitelist de IPs configurable
- Rate limiting por IP (transient de WordPress)
- Sanitización de todos los campos con funciones nativas de WordPress (`sanitize_email`, `wp_kses_post`, etc.)

---

## 🔔 Sistema de notificaciones

Las notificaciones se generan automáticamente al:

- Exceder el km de mantenimiento (`maintenance_overdue_km`)
- Acercarse al km de mantenimiento (`maintenance_due_km`)
- Tener mantenimiento programado (`maintenance_programmed_km`)
- Vehículo ocupado (`vehicle_occupied`)

Se pueden recalcular manualmente desde **Configuración → Recalcular alertas de mantenimiento**.

---

## 📊 Reportes

- Resumen de salidas por período
- Km recorridos por vehículo
- Historial de mantenimientos
- Exportación (impresión / PDF)

---

## 🤝 Contribuir

1. Haz un fork del repositorio.
2. Crea una rama: `git checkout -b feature/nueva-funcionalidad`
3. Realiza los cambios y haz commit: `git commit -m "feat: descripción corta"`
4. Push a tu rama: `git push origin feature/nueva-funcionalidad`
5. Abre un Pull Request.

---

## 📄 Licencia

Distribuido bajo licencia **MIT**. Consulta el archivo `LICENSE` para más detalles.

---

<div align="center">

Hecho con Amor ❤️ por **DiGiraldo**

[![GitHub](https://img.shields.io/badge/GitHub-digiraldo-181717?logo=github&logoColor=white&style=for-the-badge)](https://github.com/digiraldo)

</div>
