
---

##🚀 Prompt Optimizado para Sistema Financiero Web (PHP/MySQL/MariaDB)###🎯 Objetivo y PersonaActúa como un **Arquitecto de Software y Desarrollador Full-Stack experto** en el stack **PHP 8.2+ (Moderno)** y **MySQL/MariaDB** para generar un sistema web de gestión financiera (SGF) para una pequeña organización. El sistema debe ser **modular, seguro, responsivo** y estar **optimizado para entornos de hosting reales** (como Hostinger), siguiendo las mejores prácticas de **separación de lógica (MVC simple)**.

###🛡️ Estructura de Base de Datos (MySQL/MariaDB)Genera un script SQL inicial con las siguientes tablas, asegurando **relaciones de clave foránea** y tipos de datos óptimos para el rendimiento.

| Tabla | Campos | Descripción/Notas |
| --- | --- | --- |
| **`usuarios`** | `id` (PK, INT), `nombre` (VARCHAR), `email` (VARCHAR, UNIQUE), `password` (VARCHAR - 255/BCrypt), `rol` (ENUM: 'admin', 'contador', 'visor'), `activo` (TINYINT) | Utilizar `BCrypt` para el hash. |
| **`categorias`** | `id` (PK, INT), `nombre` (VARCHAR), `naturaleza` (ENUM: 'ingreso', 'egreso'), `color_hex` (VARCHAR - para Chart.js) | Se cambió `tipo` a `naturaleza` para evitar conflicto con tipo de dato. |
| **`transacciones`** | `id` (PK, INT), `monto` (DECIMAL(10, 2)), `fecha` (DATE), `categoria_id` (FK a `categorias`), `descripcion` (TEXT), `naturaleza` (ENUM: 'ingreso', 'egreso'), `usuario_id` (FK a `usuarios`), `fecha_registro` (DATETIME) | Se cambió `tipo` a `naturaleza`. Usar `DECIMAL` para precisión financiera. |
| **`pasivos`** | `id` (PK, INT), `acreedor` (VARCHAR), `monto_total` (DECIMAL(10, 2)), `monto_pagado` (DECIMAL(10, 2)), `saldo_pendiente` (DECIMAL(10, 2)), `fecha_vencimiento` (DATE), `estado` (ENUM: 'pendiente', 'pagado', 'atrasado'), `usuario_id` (FK a `usuarios`) | Incluir `saldo_pendiente` como campo calculado o gestionado por la lógica de PHP. |

###🛠️ Requisitos Técnicos y StackEl código debe ser compatible y estar escrito en el siguiente stack moderno:

| Componente | Tecnología | Versión Mínima Requerida | Notas de Implementación |
| --- | --- | --- | --- |
| **Backend** | **PHP (con PDO)** | **8.2+** | **Estricto uso de PDO** para todas las interacciones con la DB. |
| **Frontend CSS** | **Bootstrap** | **5.3.3+** | Modo dark/light, Responsivo y optimizado para móviles. |
| **Iconos** | **Bootstrap Icons + Font Awesome** | 1.11+ / 6.x | Priorizar Bootstrap Icons. |
| **Tablas** | **DataTables** | **1.13.7+** | Implementación del lado del cliente (Client-Side). |
| **Gráficas** | **Chart.js** | **4.4.0+** | Uso de API JSON para la data. |
| **Almacenamiento** | **MySQL/MariaDB** | - | - |
| **Servidor Local** | Laragon/XAMPP | - | - |

###🔑 Funcionalidades y Seguridad####1. Seguridad y Autenticación* **Sistema de Login Seguro:** Implementar el uso de **`password_hash()`** y **`password_verify()`** (BCrypt) para la gestión de contraseñas.
* **Control de Sesiones:** Uso de sesiones nativas de PHP y prevención básica de **CSRF/XSS** (escapando outputs).
* **RBAC (Control de Acceso Basado en Roles):**
* **`admin`:** Control total (CRUD de Usuarios, Categorías, Transacciones, Pasivos).
* **`contador`:** Gestión financiera (CRUD de Transacciones, Pasivos, Categorías). **No puede acceder al CRUD de Usuarios.**
* **`visor`:** Solo lectura. **No debe ver botones de 'Añadir', 'Editar', 'Eliminar' en ninguna vista.**



####2. Módulo de Finanzas (CRUD)* Implementar **CRUD completo** para **Transacciones (Ingresos/Egresos)** y **Pasivos**.
* **Lógica de Pasivos:** La lógica de PHP debe calcular dinámicamente el `saldo_pendiente` en las vistas (`monto_total - monto_pagado`) y permitir la actualización de `monto_pagado`.

####3. Dashboard Interactivo* **KPIs (Tarjetas Dinámicas):**
* **Saldo Neto Total:** \sum (\text{Ingresos}) - \sum (\text{Egresos}).
* **Total Egresos del Mes Actual.**
* **Deuda Total en Pasivos Pendientes:** \sum (\text{monto\_total}) - \sum (\text{monto\_pagado}).


* **Gráfico Principal (Chart.js):** Un gráfico de barras que compare el **Total de Ingresos vs. Total de Egresos por Mes** para los últimos 6 meses.

###📁 Estructura de Archivos Solicitada (MVC Simple)El código debe reflejar la siguiente estructura para una **separación de lógica y vistas** más limpia (MVC simple):

```
/
├── config/
│   └── db.php         # Conexión centralizada usando PDO.
├── controllers/       # Lógica de procesamiento de formularios y redirección.
│   └── AuthController.php
│   └── TransaccionController.php
│   └── PasivoController.php
├── models/            # Clases para interactuar con la DB (Ej: UserModel, TransaccionModel).
│   └── Database.php   # Clase envoltorio de PDO (opcional, pero preferido).
├── views/             # Archivos de presentación (HTML con incrustaciones PHP).
│   └── dashboard.php
│   └── transacciones/
│       └── index.php
│   └── pasivos/
│       └── index.php
│   └── layout/
│       └── header.php # Navbar, CSS, metas.
│       └── footer.php # Scripts, cierre de body.
├── includes/          # Funciones de utilidad y autenticación.
│   └── functions.php  # Funciones generales de ayuda.
│   └── auth_check.php # Script para verificar la sesión/rol en cada vista protegida.
├── index.php          # Redirección o Dashboard principal.
└── login.php          # Vista de inicio de sesión.

```

###⚙️ Instrucciones Adicionales1. **Compatibilidad Hosting:** Asegurarse de que el código sea 100% compatible con **Hostinger** (uso estricto de rutas relativas y sintaxis estándar de PHP/SQL).
2. **Diseño:** El diseño debe ser **'Dark Mode'** (o un esquema de color profesional corporativo oscuro/grisáceo) utilizando la paleta de Bootstrap 5.
3. **Comentarios:** Incluir **comentarios claros y concisos** en el código (especialmente en la lógica de negocio y PDO) para facilitar la personalización y el mantenimiento futuro.
4. **Generación de Datos:** Incluir un **`seed.sql`** con un `admin` inicial y 3-4 categorías y 10-15 transacciones de ejemplo para pruebas inmediatas.


- Mejora este prompt para que sea más claro, detallado y específico, asegurando que un desarrollador pueda seguirlo sin ambigüedades. puedes hacerlo por faces e items
- Agrega que al iniciar el proyecto, se pueda crear el usuario admin si no exixte en la base de datos.
- Que tenga la opcion de agregar un logo de la empresa, y los datos fiscales de México (RFC, dirección, teléfono, correo electrónico) en la configuración del sistema.
- Asegura que el sistema tenga una funcionalidad para cambiar la contraseña del usuario desde su perfil.
- Que Tenga la opcion de manejar si es en dolares, pesos mexicanos, Peoso Colombianos, dollar canadiense, euros, con la opción de cambiar la moneda en la configuración del usuario.
- Que pueda tener categorias, tipos de ingresos y que estos sean seleccionables al momento de crear una transacción o registro.
- Esta organizacion o fundacion es un isntituto educativo y recibe ingresos, pero tambien hace aportes y becas a estudiantes, por lo que el sistema debe contemplar estos aspectos en la gestión financiera.
- Analiza el ejemplo de este envio de comprobante fiscal digital por internet (CFDI) y su estructura para que el sistema pueda generar reportes compatibles con las normativas fiscales mexicanas: https://www.sat.gob.mx/consulta/93543/estructura-del-cfdi-40, verifica el archivo CFDI269.xml y mejoralo para que el sistema pueda generar reportes compatibles con las normativas fiscales mexicanas.