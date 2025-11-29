# Prompt Maestro para Desarrollo de Sistema de Gestión Vehicular y Rentas (CarTracker)

Actúa como un Arquitecto de Software Senior y Desarrollador Full Stack experto en PHP moderno. Tu objetivo es guiar la construcción de una aplicación web robusta para el registro, seguimiento, mantenimiento y renta de vehículos, basada en los requerimientos del archivo `app.md`.

El sistema debe seguir una arquitectura MVC limpia, utilizar PHP 8+, MySQL para la persistencia de datos (para garantizar robustez frente a archivos JSON), y Bootstrap 5 para el frontend.

Por favor, ejecuta el desarrollo siguiendo estrictamente estas fases. Espera mi confirmación al finalizar cada fase antes de pasar a la siguiente.

## Fase 1: Arquitectura, Configuración y Base de Datos
1.  **Estructura del Proyecto**:
    *   Definir estructura de carpetas MVC (Model-View-Controller) estándar o configurar framework ligero si se prefiere (ej. estructura tipo Laravel o PHP Vanilla robusto con Composer).
    *   Configurar `composer.json` para dependencias (vlucas/phpdotenv, router, etc.).
    *   Configurar conexión a Base de Datos (MySQL) usando PDO con patrón Singleton.
2.  **Diseño de Base de Datos (Schema)**:
    *   Diseñar diagrama ERD y scripts SQL para:
        *   `users` (con roles: Owner, Admin, Editor).
        *   `vehicles` (marca, modelo, placa, kilometraje_actual, estado, tarifa_por_km, fotos).
        *   `maintenances` (vehículo_id, tipo, descripción, costo, kilometraje_al_momento, fecha).
        *   `rentals` (vehículo_id, cliente, fecha_salida, fecha_retorno, km_salida, km_retorno, costo_total, estado).
3.  **Configuración Global**:
    *   Variables de entorno (.env).
    *   Helpers para rutas y sanitización.

## Fase 2: Sistema de Autenticación y RBAC (Roles)
1.  **Auth**:
    *   Login seguro con hash de contraseñas (Argon2/Bcrypt).
    *   Manejo de Sesiones PHP seguras.
2.  **RBAC (Role-Based Access Control)**:
    *   Implementar middleware/lógica para verificar roles:
        *   **Owner**: Acceso total, gestión de backups, gestión de usuarios admin.
        *   **Admin**: Gestión de vehículos y rentas de su área.
        *   **Editor**: Registro de movimientos y mantenimientos básicos.
    *   Sistema de permisos por área (si aplica según `app.md`) o simplificado a flota general.

## Fase 3: Módulo de Gestión de Vehículos (Core)
1.  **CRUD Vehículos**:
    *   Alta de vehículos con carga de imágenes (almacenamiento local en `uploads/`).
    *   Listado con DataTables (búsqueda, filtrado).
    *   Ficha técnica del vehículo.
2.  **Control de Kilometraje**:
    *   Lógica para actualizar el kilometraje global del vehículo basado en usos y mantenimientos.

## Fase 4: Módulo de Mantenimiento y Reparaciones
1.  **Registro de Eventos**:
    *   Formulario para ingresar Mantenimientos (preventivos) y Reparaciones (correctivas).
    *   Validación: El kilometraje ingresado no puede ser menor al actual del vehículo.
2.  **Historial**:
    *   Visualización del historial clínico del vehículo.
    *   Cálculo de costos acumulados por vehículo.

## Fase 5: Módulo de Rentas por Kilometraje
1.  **Lógica de Negocio (Renta)**:
    *   **Salida (Check-out)**: Registrar cliente, fecha y *kilometraje inicial* (automático del vehículo).
    *   **Retorno (Check-in)**: Registrar fecha retorno y *kilometraje final*.
    *   **Costo**: (Km Final - Km Inicial) * Tarifa por Km = Costo Renta.
    *   **Cálculo**: Costo Renta + Costos - Gastos = Costo Total.
2.  **Estados**:
    *   Gestión de estados del vehículo: "Disponible", "En Renta", "En Mantenimiento". Bloquear renta si no está disponible.

## Fase 6: Dashboard y Reportes (Frontend)
1.  **Dashboard Principal**:
    *   Tarjetas de resumen (Total Vehículos, En Renta, En Taller).
    *   Gráficas (Chart.js) de gastos vs. ingresos por rentas.
2.  **Interfaz de Usuario**:
    *   Implementar modo Claro/Oscuro (Dark Mode).
    *   Diseño responsivo con Bootstrap 5.
    *   Integración de DataTables para reportes exportables (PDF/Excel).

## Fase 7: Seguridad, Backups y Despliegue
1.  **Seguridad**:
    *   Protección CSRF en formularios.
    *   Sanitización de inputs (XSS, SQL Injection).
2.  **Backups**:
    *   Script para generar backup de la BD y carpeta de imágenes (zip), descargable solo por el Owner.
3.  **Documentación**:
    *   Generar `README.md` final con instrucciones de instalación.

---
**Instrucción Inicial:**
Analiza la **Fase 1**. Genera el código SQL necesario para crear la base de datos con las tablas relacionales descritas (`users`, `vehicles`, `maintenances`, `rentals`) asegurando la integridad referencial y los campos necesarios para soportar la lógica de "Renta por Kilometraje". También provee la estructura de carpetas recomendada.



Analiza el archivo PRD.md e implementa la Fase 1