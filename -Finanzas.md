Prompt para Implementación de Sistema Financiero Web (PHP/MySQL/MariaDB)
Este prompt está optimizado para generar código utilizando MySQL/MariaDB en un entorno de hosting real (como Hostinger), enfocándose en seguridad (PDO) y un stack moderno.
"Actúa como un desarrollador experto en PHP y MySQL para generar un sistema web de gestión financiera para una pequeña organización. El sistema debe ser modular, seguro, responsivo y estar optimizado para servidores como Hostinger.
Estructura de Base de Datos (MySQL/MariaDB):
Genera un script SQL inicial con las siguientes tablas:
usuarios: id, nombre, email, password (hash), rol (enum: 'admin', 'contador', 'visor').
categorias: id, nombre, tipo (ingreso/egreso).
transacciones: id, monto, fecha, categoria_id, descripcion, tipo (ingreso/egreso), usuario_id.
pasivos: id, acreedor, monto_total, monto_pagado, fecha_vencimiento, estado (pendiente/pagado).
Requisitos Técnicos:
Componente	Tecnología	Versión
Backend	PHP (con PDO)	8.0+
Frontend CSS	Bootstrap	5.3
Iconos	Bootstrap Icons + Font Awesome	1.11+ / 6.x
Tablas	DataTables	1.13.7
Gráficas	Chart.js	4.4+
Almacenamiento	MySQL/MariaDB	-
Servidor Local	Laragon/XAMPP	-
Funcionalidades del Sistema:
Sistema de Login y RBAC (Control de Acceso Basado en Roles):
Control de sesiones seguro.
Restricción de acceso: El visor no puede ver botones de 'Añadir' o 'Editar'. El contador puede gestionar todo menos usuarios. El admin tiene control total.
Módulo de Finanzas:
CRUD completo (Crear, Leer, Actualizar, Eliminar) para Ingresos, Egresos y Pasivos.
Lógica para calcular el "Saldo Pendiente" en la tabla de Pasivos.
Dashboard:
Tarjetas dinámicas: Saldo Neto, Total Egresos del Mes, Deuda Total en Pasivos.
Gráfico de barras o líneas comparativo usando Chart.js.
Estructura de Archivos Solicitada:
config/db.php: Conexión centralizada usando PDO.
includes/auth.php: Clase o funciones para verificar sesiones y roles.
index.php: Dashboard principal con las gráficas y KPIs.
transacciones.php: Vista con DataTable y modal para agregar registros.
functions.php: Lógica de procesamiento de datos.
Instrucciones adicionales:
Asegúrate de que el código sea compatible con Hostinger (uso de rutas relativas).
El diseño debe ser 'Dark Mode' o profesional corporativo.
Incluye comentarios claros en el código para facilitar la personalización y mantenimiento."