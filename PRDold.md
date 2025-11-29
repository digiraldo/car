# 🚗 CarTracker PRD - Product Requirements Document

> **Sistema de Gestión Vehicular, Mantenimientos y Rentas por Kilometraje**

---

## 📋 Resumen Ejecutivo

**CarTracker** es una aplicación web moderna para gestionar flotas de vehículos con funcionalidades de:
- Registro y seguimiento de vehículos
- Control de mantenimientos y reparaciones con historial por kilometraje
- Sistema de rentas por kilometraje con cálculo automático
- Dashboard analítico con métricas en tiempo real

---

## 🛠️ Stack Tecnológico

| Capa | Tecnología | Propósito |
|------|------------|-----------|
| **Backend** | PHP 8+ | API RESTful, lógica de negocio, sesiones seguras |
| **Base de Datos** | Archivos JSON | Persistencia sin dependencias externas |
| **Frontend** | Bootstrap 5.3 | UI/UX responsivo moderno |
| **Interactividad** | JavaScript ES6+ / jQuery 3.x | Dinamismo y AJAX |
| **Tablas** | DataTables 2.x | Búsqueda, filtros, exportación |
| **Gráficas** | Chart.js 4.x | Visualización de datos |
| **Iconos** | Font Awesome 6.x | Iconografía moderna |
| **Animaciones** | Animate.css / CSS3 | Transiciones fluidas |

---

## 🎨 Directrices de Diseño UI/UX

### Principios Visuales
```
┌─────────────────────────────────────────────────────────────┐
│  🌞 MODO CLARO              │  🌙 MODO OSCURO              │
├─────────────────────────────┼───────────────────────────────┤
│  Fondo: #F8FAFC (Slate-50)  │  Fondo: #0F172A (Slate-900)  │
│  Cards: #FFFFFF             │  Cards: #1E293B (Slate-800)  │
│  Texto: #1E293B (Slate-800) │  Texto: #F1F5F9 (Slate-100)  │
│  Bordes: #E2E8F0            │  Bordes: #334155 (Slate-700) │
│  Primary: #3B82F6 (Blue)    │  Primary: #60A5FA (Blue-400) │
│  Success: #10B981           │  Success: #34D399            │
│  Warning: #F59E0B           │  Warning: #FBBF24            │
│  Danger: #EF4444            │  Danger: #F87171             │
└─────────────────────────────┴───────────────────────────────┘
```

### Componentes WOW
- **Glassmorphism** en cards principales (blur + transparencia)
- **Gradientes sutiles** en headers y botones primarios
- **Sombras suaves** con múltiples capas (shadow-lg)
- **Micro-animaciones** en hover (scale, glow, transitions 300ms)
- **Skeleton loaders** durante carga de datos
- **Toast notifications** animados para feedback
- **Tooltips elegantes** con información contextual

---

## 📁 Estructura del Proyecto

```
c:\laragon\www\car\
│
├── 📂 api/                      # Endpoints REST
│   ├── auth/
│   │   ├── login.php
│   │   ├── logout.php
│   │   └── check-session.php
│   ├── vehicles/
│   │   ├── create.php
│   │   ├── read.php
│   │   ├── update.php
│   │   └── delete.php
│   ├── maintenances/
│   │   ├── create.php
│   │   ├── read.php
│   │   └── delete.php
│   ├── rentals/
│   │   ├── checkout.php
│   │   ├── checkin.php
│   │   └── read.php
│   └── dashboard/
│       └── stats.php
│
├── 📂 assets/
│   ├── css/
│   │   ├── style.css            # Estilos principales
│   │   ├── dark-mode.css        # Variables modo oscuro
│   │   └── components.css       # Componentes reutilizables
│   ├── js/
│   │   ├── app.js               # Lógica principal
│   │   ├── theme-switcher.js    # Toggle claro/oscuro
│   │   ├── vehicles.js          # Módulo vehículos
│   │   ├── maintenances.js      # Módulo mantenimientos
│   │   ├── rentals.js           # Módulo rentas
│   │   └── charts.js            # Configuración gráficas
│   └── img/
│       ├── logo.svg
│       └── default-car.png
│
├── 📂 data/                     # JSON Database (protegida)
│   ├── .htaccess                # Deny all
│   ├── users.json
│   ├── vehicles.json
│   ├── maintenances.json
│   ├── rentals.json
│   └── config.json
│
├── 📂 includes/
│   ├── JsonHandler.php          # Clase manejo JSON
│   ├── Auth.php                 # Clase autenticación
│   ├── Validator.php            # Validaciones
│   ├── Response.php             # Respuestas API estándar
│   └── helpers.php              # Funciones utilitarias
│
├── 📂 uploads/                  # Imágenes de vehículos
│   └── vehicles/
│
├── 📂 views/
│   ├── layouts/
│   │   ├── header.php
│   │   ├── footer.php
│   │   ├── navbar.php
│   │   └── sidebar.php
│   ├── components/
│   │   ├── card-stat.php
│   │   ├── modal-vehicle.php
│   │   ├── modal-maintenance.php
│   │   ├── modal-rental.php
│   │   └── toast.php
│   ├── dashboard.php
│   ├── vehicles.php
│   ├── maintenances.php
│   ├── rentals.php
│   ├── users.php
│   └── login.php
│
├── 📂 backups/                  # Backups generados
│
├── index.php                    # Entry point
├── config.php                   # Configuración global
├── .htaccess                    # Rewrite rules
└── README.md
```

---

## 🗄️ Esquema de Datos JSON

### users.json
```json
{
  "users": [
    {
      "id": "uuid-v4",
      "username": "admin",
      "email": "admin@cartracker.com",
      "password": "$argon2id$hash...",
      "role": "owner",
      "avatar": "default.png",
      "created_at": "2025-01-01T00:00:00Z",
      "last_login": null,
      "status": "active"
    }
  ]
}
```

### vehicles.json
```json
{
  "vehicles": [
    {
      "id": "uuid-v4",
      "plate": "ABC-123",
      "brand": "Toyota",
      "model": "Corolla",
      "year": 2022,
      "color": "#1E40AF",
      "current_km": 45000,
      "rate_per_km": 150,
      "status": "available",
      "photos": ["photo1.jpg"],
      "notes": "",
      "created_at": "2025-01-01T00:00:00Z",
      "created_by": "user-uuid"
    }
  ]
}
```
> **Estados válidos**: `available` | `rented` | `maintenance` | `inactive`

### maintenances.json
```json
{
  "maintenances": [
    {
      "id": "uuid-v4",
      "vehicle_id": "vehicle-uuid",
      "type": "preventive",
      "description": "Cambio de aceite y filtros",
      "cost": 250000,
      "km_at_service": 45000,
      "service_date": "2025-01-15",
      "next_service_km": 50000,
      "provider": "Taller Central",
      "created_at": "2025-01-15T10:30:00Z",
      "created_by": "user-uuid"
    }
  ]
}
```
> **Tipos válidos**: `preventive` | `corrective` | `inspection`

### rentals.json
```json
{
  "rentals": [
    {
      "id": "uuid-v4",
      "vehicle_id": "vehicle-uuid",
      "client": {
        "name": "Juan Pérez",
        "document": "123456789",
        "phone": "+57 300 123 4567",
        "email": "juan@email.com"
      },
      "checkout": {
        "date": "2025-01-20T08:00:00Z",
        "km": 45000,
        "notes": "Tanque lleno, documentos OK"
      },
      "checkin": {
        "date": "2025-01-25T18:00:00Z",
        "km": 45350,
        "notes": "Sin novedades"
      },
      "financials": {
        "km_traveled": 350,
        "base_cost": 52500,
        "extra_charges": 10000,
        "discounts": 5000,
        "total": 57500
      },
      "status": "completed",
      "created_at": "2025-01-20T08:00:00Z",
      "created_by": "user-uuid"
    }
  ]
}
```
> **Estados válidos**: `active` | `completed` | `cancelled`

---

## 🚀 FASES DE DESARROLLO

---

### 📦 FASE 1: Fundamentos y Arquitectura Base
**Duración estimada: 2-3 días**

#### 1.1 Estructura del Proyecto
- [ ] Crear estructura de carpetas según diagrama
- [ ] Configurar `.htaccess` para proteger `/data/` y `/backups/`
- [ ] Crear `config.php` con constantes globales

#### 1.2 Core: Clase JsonHandler
- [ ] Implementar lectura/escritura segura con file locking
- [ ] Métodos: `read()`, `write()`, `find()`, `insert()`, `update()`, `delete()`
- [ ] Generación de UUIDs
- [ ] Manejo de errores y excepciones

#### 1.3 Helpers y Utilidades
- [ ] Clase `Response` para respuestas JSON estandarizadas
- [ ] Clase `Validator` para sanitización y validación
- [ ] Funciones helper: `sanitize()`, `formatCurrency()`, `formatDate()`

#### 1.4 Datos Iniciales
- [ ] Crear archivos JSON base con estructura vacía
- [ ] Seed de usuario Owner por defecto
- [ ] Seed de vehículo de ejemplo

**Entregables Fase 1:**
```
✅ Estructura de carpetas creada
✅ JsonHandler.php funcional
✅ Archivos JSON inicializados
✅ Usuario admin creado (digiraldo / Admin123)
```

---

### 🔐 FASE 2: Autenticación y Sistema de Roles
**Duración estimada: 2 días**

#### 2.1 Sistema de Login
- [ ] Vista `login.php` con diseño moderno (glassmorphism)
- [ ] Clase `Auth` con métodos: `login()`, `logout()`, `check()`, `user()`
- [ ] Validación de credenciales contra `users.json`
- [ ] Hash con `password_hash()` / `password_verify()` (Argon2ID)

#### 2.2 Gestión de Sesiones
- [ ] Configuración segura de sesiones PHP
- [ ] Regeneración de session ID
- [ ] Timeout de inactividad (30 min)
- [ ] Remember me (opcional)

#### 2.3 RBAC Middleware
- [ ] Función `requireRole($roles)` para proteger rutas
- [ ] Matriz de permisos por rol:

| Acción | Owner | Admin | Editor |
|--------|:-----:|:-----:|:------:|
| Ver Dashboard | ✅ | ✅ | ✅ |
| CRUD Vehículos | ✅ | ✅ | ❌ |
| CRUD Mantenimientos | ✅ | ✅ | ✅ |
| CRUD Rentas | ✅ | ✅ | ✅ |
| Gestión Usuarios | ✅ | ❌ | ❌ |
| Backups | ✅ | ❌ | ❌ |

#### 2.4 CRUD Usuarios (Solo Owner)
- [ ] Listado de usuarios
- [ ] Crear/Editar/Eliminar usuarios
- [ ] Asignación de roles

**Entregables Fase 2:**
```
✅ Login funcional con diseño WOW
✅ Sesiones seguras implementadas
✅ Protección de rutas por rol
✅ CRUD de usuarios operativo
```

---

### 🚗 FASE 3: Módulo de Vehículos
**Duración estimada: 3 días**

#### 3.1 API REST Vehículos
- [ ] `POST /api/vehicles/create.php` - Crear vehículo
- [ ] `GET /api/vehicles/read.php` - Listar/Buscar
- [ ] `PUT /api/vehicles/update.php` - Actualizar
- [ ] `DELETE /api/vehicles/delete.php` - Eliminar (soft delete)

#### 3.2 Vista de Vehículos
- [ ] Tabla con DataTables (responsive, export)
- [ ] Cards view alternativo (grid de tarjetas)
- [ ] Filtros: Estado, Marca, Disponibilidad
- [ ] Indicadores visuales de estado (badges con color)

#### 3.3 Modal CRUD Vehículo
- [ ] Formulario con validación en tiempo real
- [ ] Upload de imágenes con preview
- [ ] Selector de color visual
- [ ] Cálculo de tarifa sugerida

#### 3.4 Ficha Técnica del Vehículo
- [ ] Vista detalle con toda la información
- [ ] Timeline de historial (mantenimientos + rentas)
- [ ] Estadísticas: Km recorridos, Ingresos generados, Costos

**Entregables Fase 3:**
```
✅ CRUD completo de vehículos
✅ Subida de imágenes funcional
✅ DataTable con filtros y export
✅ Ficha técnica con historial
```

---

### 🔧 FASE 4: Módulo de Mantenimientos
**Duración estimada: 2 días**

#### 4.1 API REST Mantenimientos
- [ ] Endpoints CRUD vinculados a `vehicle_id`
- [ ] Validación: `km_at_service >= vehicle.current_km`
- [ ] Auto-actualización de `vehicle.current_km` si es mayor

#### 4.2 Vista de Mantenimientos
- [ ] Tabla filtrable por vehículo y tipo
- [ ] Timeline visual del historial
- [ ] Alertas de próximo mantenimiento (basado en `next_service_km`)

#### 4.3 Formulario de Registro
- [ ] Selector de vehículo con info resumida
- [ ] Tipo: Preventivo/Correctivo/Inspección
- [ ] Campos: Descripción, Costo, Km, Fecha, Proveedor
- [ ] Programar próximo servicio (km)

#### 4.4 Reportes de Costos
- [ ] Total gastado por vehículo
- [ ] Comparativa mensual
- [ ] Exportar a Excel

**Entregables Fase 4:**
```
✅ CRUD de mantenimientos
✅ Validación de kilometraje
✅ Sistema de alertas próximo servicio
✅ Reporte de costos
```

---

### 💰 FASE 5: Módulo de Rentas por Kilometraje
**Duración estimada: 3 días**

#### 5.1 Flujo de Renta

```
┌──────────────────────────────────────────────────────────────┐
│                    FLUJO DE RENTA                            │
├──────────────────────────────────────────────────────────────┤
│                                                              │
│  [1] CHECK-OUT (Salida)                                      │
│      ├─ Seleccionar vehículo (solo "available")              │
│      ├─ Registrar datos del cliente                          │
│      ├─ Km inicial = vehicle.current_km (automático)         │
│      ├─ Fecha/hora salida                                    │
│      ├─ Notas de entrega                                     │
│      └─ Cambiar estado vehículo → "rented"                   │
│                        ↓                                     │
│  [2] CHECK-IN (Retorno)                                      │
│      ├─ Buscar renta activa                                  │
│      ├─ Ingresar Km final (validar >= Km inicial)            │
│      ├─ Fecha/hora retorno                                   │
│      ├─ Notas de devolución                                  │
│      └─ Calcular financieros                                 │
│                        ↓                                     │
│  [3] CÁLCULO FINANCIERO                                      │
│      ├─ km_traveled = km_final - km_inicial                  │
│      ├─ base_cost = km_traveled × rate_per_km                │
│      ├─ + extra_charges (aportes adicionales del cliente)    │
│      ├─ - discounts (reembolsos/descuentos al cliente)       │
│      ├─ = TOTAL A PAGAR                                      │
│      └─ Actualizar vehicle.current_km = km_final             │
│                        ↓                                     │
│  [4] CIERRE                                                  │
│      ├─ Cambiar estado renta → "completed"                   │
│      └─ Cambiar estado vehículo → "available"                │
│                                                              │
└──────────────────────────────────────────────────────────────┘
```

#### 5.2 API REST Rentas
- [ ] `POST /api/rentals/checkout.php` - Iniciar renta
- [ ] `PUT /api/rentals/checkin.php` - Finalizar renta
- [ ] `GET /api/rentals/read.php` - Listar rentas
- [ ] `DELETE /api/rentals/cancel.php` - Cancelar renta activa

#### 5.3 Modal Check-out
- [ ] Dropdown vehículos disponibles (con foto y tarifa)
- [ ] Formulario datos cliente (Nombre, Documento, Tel, Email)
- [ ] Km inicial mostrado (readonly, automático)
- [ ] Campo notas de entrega
- [ ] Resumen antes de confirmar

#### 5.4 Modal Check-in
- [ ] Buscar renta por placa o cliente
- [ ] Input Km final con validación
- [ ] Sección de cálculo en tiempo real:
```
┌─────────────────────────────────────────┐
│  📊 RESUMEN FINANCIERO                  │
├─────────────────────────────────────────┤
│  Km Recorridos:     350 km              │
│  Tarifa/Km:         $150                │
│  ─────────────────────────────          │
│  Costo Base:        $52,500             │
│                                         │
│  ➕ Cargos Extra:   [$ 10,000 ]  ℹ️     │
│     (Aportes adicionales del cliente)   │
│                                         │
│  ➖ Descuentos:     [$ 5,000  ]  ℹ️     │
│     (Reembolsos al cliente)             │
│  ─────────────────────────────          │
│  💵 TOTAL:          $57,500             │
└─────────────────────────────────────────┘
```

#### 5.5 Historial de Rentas
- [ ] Tabla con todas las rentas (activas y completadas)
- [ ] Filtros: Vehículo, Cliente, Estado, Fechas
- [ ] Detalle expandible con información completa
- [ ] Exportar reporte

**Entregables Fase 5:**
```
✅ Flujo completo Check-out / Check-in
✅ Cálculo automático con ajustes manuales
✅ Validación de estados de vehículos
✅ Historial completo de rentas
```

---

### 📊 FASE 6: Dashboard y Analítica
**Duración estimada: 2 días**

#### 6.1 Cards de Métricas Principales
```
┌─────────────┐ ┌─────────────┐ ┌─────────────┐ ┌─────────────┐
│ 🚗 Total    │ │ ✅ Disp.    │ │ 🔑 En Renta │ │ 🔧 En Taller│
│    12       │ │    8        │ │    3        │ │    1        │
│  Vehículos  │ │ Disponibles │ │   Activos   │ │ Manten.     │
└─────────────┘ └─────────────┘ └─────────────┘ └─────────────┘

┌─────────────┐ ┌─────────────┐ ┌─────────────┐ ┌─────────────┐
│ 💰 Ingresos │ │ 💸 Gastos   │ │ 📈 Balance  │ │ 🛣️ Km Total │
│ $2,450,000  │ │ $850,000    │ │ $1,600,000  │ │   15,420    │
│   Este Mes  │ │ Manten. Mes │ │   Utilidad  │ │  Recorridos │
└─────────────┘ └─────────────┘ └─────────────┘ └─────────────┘
```

#### 6.2 Gráficas Chart.js
- [ ] **Ingresos vs Gastos** (Barras mensuales)
- [ ] **Estado de Flota** (Donut chart)
- [ ] **Top 5 Vehículos Rentados** (Horizontal bar)
- [ ] **Km Recorridos por Mes** (Line chart)

#### 6.3 Widgets Informativos
- [ ] Próximos mantenimientos programados
- [ ] Rentas activas con días restantes
- [ ] Alertas del sistema (vehículos sin actividad)

#### 6.4 Diseño Visual WOW
- [ ] Animaciones de entrada (Animate.css)
- [ ] Gradientes en cards de métricas
- [ ] Gráficas con degradados y tooltips elegantes
- [ ] Actualización en tiempo real (opcional: polling cada 30s)

**Entregables Fase 6:**
```
✅ Dashboard con 8 métricas principales
✅ 4 gráficas interactivas
✅ Widgets de alertas y próximos eventos
✅ Diseño moderno con animaciones
```

---

### 🎨 FASE 7: UI/UX Avanzado y Tema Dual
**Duración estimada: 2 días**

#### 7.1 Sistema de Temas (Claro/Oscuro)
- [ ] Toggle con animación (sol/luna)
- [ ] Persistencia en localStorage
- [ ] Variables CSS para todos los colores
- [ ] Transición suave al cambiar (300ms)

#### 7.2 CSS Variables
```css
:root {
  /* Light Mode */
  --bg-primary: #F8FAFC;
  --bg-secondary: #FFFFFF;
  --bg-tertiary: #F1F5F9;
  --text-primary: #1E293B;
  --text-secondary: #64748B;
  --border-color: #E2E8F0;
  --shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1);
}

[data-theme="dark"] {
  --bg-primary: #0F172A;
  --bg-secondary: #1E293B;
  --bg-tertiary: #334155;
  --text-primary: #F1F5F9;
  --text-secondary: #94A3B8;
  --border-color: #475569;
  --shadow: 0 4px 6px -1px rgb(0 0 0 / 0.5);
}
```

#### 7.3 Componentes Avanzados
- [ ] **Toast Notifications**: Éxito, Error, Warning, Info
- [ ] **Skeleton Loaders**: Para carga de tablas y cards
- [ ] **Empty States**: Ilustraciones cuando no hay datos
- [ ] **Confirmation Modals**: Diseño moderno para eliminar

#### 7.4 Responsive Perfecto
- [ ] Mobile-first approach
- [ ] Sidebar colapsable en móvil
- [ ] Tablas horizontally scrollable
- [ ] Touch-friendly en modales

**Entregables Fase 7:**
```
✅ Tema claro/oscuro funcional
✅ Transiciones suaves en toda la app
✅ Componentes de feedback (toasts, skeletons)
✅ 100% responsive
```

---

### 🔒 FASE 8: Seguridad, Backups y Finalización
**Duración estimada: 2 días**

#### 8.1 Seguridad
- [ ] Protección CSRF con tokens
- [ ] Sanitización de todos los inputs
- [ ] Headers de seguridad HTTP
- [ ] Rate limiting básico (intentos de login)
- [ ] Logs de auditoría (acciones críticas)

#### 8.2 Sistema de Backups (Solo Owner)
- [ ] Generar ZIP con `/data/` + `/uploads/`
- [ ] Descarga directa con nombre timestamped
- [ ] Restaurar backup (upload + extracción)
- [ ] Historial de backups

#### 8.3 Optimización
- [ ] Minificar CSS/JS para producción
- [ ] Lazy loading de imágenes
- [ ] Caché de assets

#### 8.4 Documentación Final
- [ ] `README.md` completo con instalación
- [ ] Credenciales por defecto
- [ ] Capturas de pantalla

**Entregables Fase 8:**
```
✅ Sistema seguro y protegido
✅ Backup/Restore funcional
✅ Documentación completa
✅ Aplicación lista para producción
```

---

## ✅ Checklist Final de Lanzamiento

- [ ] Todos los CRUD funcionan correctamente
- [ ] Login y roles operativos
- [ ] Flujo de rentas completo probado
- [ ] Dashboard con datos reales
- [ ] Modo claro/oscuro perfecto
- [ ] Responsive en móvil/tablet/desktop
- [ ] Sin errores en consola JS
- [ ] Sin warnings PHP
- [ ] Backup probado
- [ ] README actualizado

---

## 🎯 Credenciales por Defecto

```
🌐 URL:      http://localhost/car/
👤 Usuario:  digiraldo
🔑 Clave:    Admin123
👑 Rol:      Owner (acceso total)
```

---

## 📝 Instrucción para Iniciar

**¡Estoy listo para comenzar!** 

Por favor, inicia con la **FASE 1: Fundamentos y Arquitectura Base**.

Proporciona:
1. Estructura de carpetas con archivos base
2. Clase `JsonHandler.php` completa
3. Archivo `config.php`
4. Archivos JSON iniciales con datos seed
5. `.htaccess` para protección

Espero tu confirmación para avanzar a cada fase siguiente.
