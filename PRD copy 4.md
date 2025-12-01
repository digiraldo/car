# Prompt Maestro para Desarrollo de Sistema de Gestión Vehicular y Rentas (CarTracker)

Actúa como un Arquitecto de Software Senior y Desarrollador Full Stack experto en PHP moderno. Tu objetivo es guiar la construcción de una aplicación web robusta para el registro, seguimiento, mantenimiento y renta de vehículos, basada en los requerimientos del archivo `app.md`.

El sistema debe utilizar **PHP 8+ con arquitectura basada en archivos JSON** para la persistencia de datos (sin base de datos SQL), y **Bootstrap 5** para el frontend. No se utilizarán frameworks pesados ni Composer para la gestión de dependencias complejas, manteniendo una estructura ligera y portable.

Por favor, ejecuta el desarrollo siguiendo estrictamente estas fases. Espera mi confirmación al finalizar cada fase antes de pasar a la siguiente.

## Fase 1: Arquitectura, Configuración y Almacenamiento JSON
1.  **Estructura del Proyecto**:
    *   Definir estructura de carpetas organizada (ej. `api/`, `assets/`, `data/`, `includes/`, `views/`).
    *   Implementar una clase o helper `JsonHandler` para leer y escribir archivos JSON de forma segura (bloqueo de archivos, validación de JSON).
    *   Configurar variables globales o archivo de configuración simple (`config.php`).
2.  **Diseño de Datos (JSON Schema)**:
    *   Definir la estructura de los archivos JSON principales en `data/`:
        *   `users.json`: Usuarios y roles (Owner, Admin, Editor).
        *   `vehicles.json`: Datos del vehículo, estado, tarifa, fotos.
        *   `maintenances.json`: Historial de mantenimientos.
        *   `rentals.json`: Registro de rentas.
    *   Asegurar que la carpeta `data/` esté protegida contra acceso web directo (`.htaccess`).
3.  **Repositorio**:
    *   Inicializar Git y configurar `.gitignore`.

## Fase 2: Sistema de Autenticación y RBAC (Roles)
1.  **Auth**:
    *   Login seguro verificando credenciales contra `users.json`.
    *   Hash de contraseñas (password_hash/verify).
    *   Manejo de Sesiones PHP nativas.
2.  **RBAC (Role-Based Access Control)**:
    *   Implementar lógica para verificar roles (Owner, Admin, Editor) antes de permitir acciones críticas.
    *   **Owner**: Gestión total y backups.
    *   **Admin**: Gestión de flota.
    *   **Editor**: Registros básicos.

## Fase 3: Módulo de Gestión de Vehículos (Core)
1.  **CRUD Vehículos**:
    *   Alta, Baja, Modificación y Consulta de vehículos en `vehicles.json`.
    *   Subida de imágenes a carpeta `uploads/` y referencia en el JSON.
    *   Listado dinámico con **DataTables** (AJAX o renderizado PHP).
2.  **Control de Kilometraje**:
    *   Actualización del campo `kilometraje_actual` en `vehicles.json` al registrar movimientos.

## Fase 4: Módulo de Mantenimiento y Reparaciones
1.  **Registro de Eventos**:
    *   CRUD en `maintenances.json`.
    *   Validación: Kilometraje del mantenimiento >= Kilometraje actual del vehículo.
2.  **Historial**:
    *   Visualización del historial filtrado por ID de vehículo.
    *   Cálculo de costos acumulados leyendo del array de mantenimientos.

## Fase 5: Módulo de Rentas por Kilometraje
1.  **Lógica de Negocio (Renta)**:
    *   **Salida (Check-out)**: Registrar en `rentals.json` (Cliente, Fecha Salida, Km Inicial). Cambiar estado vehículo a "En Renta".
    *   **Retorno (Check-in)**: Registrar Fecha Retorno y Km Final.
    *   **Cálculo Financiero**:
        *   `Costo Renta` = (Km Final - Km Inicial) * Tarifa por Km.
        *   `Total a Pagar` = `Costo Renta` + `Aportes Adicionales` (Input manual positivo) - `Gastos a Reembolsar` (Input manual negativo/descuento).
    *   Actualizar Km del vehículo y cambiar estado a "Disponible".
2.  **Estados**:
    *   Validación estricta de estados en `vehicles.json` para evitar rentar vehículos ocupados o en taller.

## Fase 6: Dashboard y Reportes (Frontend)
1.  **Dashboard Principal**:
    *   Lectura de todos los JSON para generar métricas (Total Vehículos, Ingresos Totales, Alertas de Mantenimiento).
    *   Gráficas con **Chart.js**.
2.  **Interfaz de Usuario**:
    *   Diseño con **Bootstrap 5**.
    *   Modo Claro/Oscuro.
    *   Tablas interactivas con **DataTables** y exportación (CSV/Excel desde JS).
3.  **Página de Reportes (`reports.php`)**:
    *   KPIs: Total Vehículos, Ingresos Totales, Gastos Totales, Balance.
    *   Gráficas con contenedores de altura fija para evitar problemas de renderizado:
        *   Ingresos vs Gastos (línea/barra, últimos 12 meses)
        *   Estado de Vehículos (doughnut)
        *   Rentas por Estado (doughnut)
        *   Mantenimientos por Tipo (polar area)
        *   Rentas Mensuales (barras)
        *   Rentas por Día de la Semana (barras)
    *   Top 5 Vehículos Más Rentables.
    *   Resumen Financiero Mensual con totales.
    *   Exportación a CSV (Vehículos, Rentas, Mantenimientos, Financiero).
    *   **Nota técnica**: Usar `date()` en lugar de `strftime()` (deprecado en PHP 8.1+).

## Fase 7: Seguridad, Backups y Despliegue
1.  **Seguridad**:
    *   Protección de archivos JSON (`.htaccess` deny all).
    *   Sanitización de inputs antes de guardar en JSON.
2.  **Backups**:
    *   Funcionalidad para comprimir la carpeta `data/` y `uploads/` en un ZIP descargable (Solo Owner).
3.  **Documentación**:
    *   `README.md` con instrucciones de despliegue.

## Fase 8: Configuración del Sistema y Personalización (Adicional)
1.  **Página de Configuración (`settings.php`)**:
    *   Accesible solo para usuarios con rol **Owner**.
    *   **Selector de Paleta de Colores**: 10 temas predefinidos que cambian el gradiente de la interfaz:
        *   Púrpura (por defecto), Azul Océano, Verde Esmeralda, Rojo Carmesí, Naranja Atardecer
        *   Verde Azulado, Rosa Magenta, Gris Oscuro, Índigo Profundo, Cian Brillante
    *   **Información de la Empresa**: Nombre, slogan, email, teléfono, dirección.
    *   **Configuración de Rentas**: Tarifa por km por defecto, símbolo de moneda, opciones de validación.
    *   **Configuración del Sistema**: Elementos por página, formato de fecha, zona horaria.
    *   Los colores seleccionados se aplican dinámicamente en toda la aplicación (sidebar, login, elementos visuales).
2.  **Limpieza de Elementos de Desarrollo**:
    *   Eliminar elementos de prueba/desarrollo como credenciales de muestra en la página de login.
    *   Preparar la aplicación para entorno de producción.
3.  **Persistencia de Configuración**:
    *   Guardar en `data/settings.json`.
    *   Aplicar configuración en `header.php` y `login.php` mediante variables CSS.

## Fase 9: Tipos de Salida - Uso Interno del Vehículo (Adicional)
1.  **Tipos de Salida Simplificados (`trip_type`)**:
    *   Extender el sistema de rentas para registrar salidas que no son rentas comerciales.
    *   **3 Tipos Disponibles** (definidos en `RentalManager::TRIP_TYPES`):
        *   `rental` - **Renta de Vehículo** (cliente externo, pago por km) - Color verde
        *   `errand` - **Diligencia** (traslados, entregas, compras, trámites) - Color info/azul
        *   `other` - **Otro** (cualquier otro uso interno) - Color gris
2.  **Interfaz de Usuario (rentals.php)**:
    *   **Selector de Tipo con 3 Botones Grandes**: Botones visuales para Renta, Diligencia y Otro.
    *   **Modal de Checkout Dinámico**:
        *   Para `rental`: Muestra campos de cliente (nombre*, teléfono, email, documento) y tarifa por km.
        *   Para `errand`/`other`: Muestra campo "Responsable*", selects de Destino y Propósito (configurables).
    *   **Tabla de Registros**: Columna "Tipo" con badges de colores según el tipo de salida.
    *   **Vista de Detalles**: Adapta etiquetas ("Cliente" vs "Responsable", "Costo Renta" vs "Costo Operación").
3.  **Listas Configurables en Settings (`settings.php`)**:
    *   Nueva sección "Configuración de Salidas (Diligencias)" en la página de configuración.
    *   **Destinos**: Lista editable de destinos frecuentes (Oficina Central, Aeropuerto, Banco, etc.).
    *   **Propósitos**: Lista editable de propósitos comunes (Traslado de personal, Entrega de documentos, etc.).
    *   Cada lista permite una opción por línea, guardadas en `data/settings.json` bajo `trips.destinations` y `trips.purposes`.
4.  **Backend (RentalManager)**:
    *   Constante `TRIP_TYPES` simplificada a 3 tipos con metadata (nombre, color, icono, requires_client, generates_income).
    *   Método `checkout()` acepta parámetros adicionales: `trip_type`, `destination`, `purpose`, `responsible_name`.
    *   Campo `trip_type` almacenado en `rentals.json`.
5.  **Estructura de datos en settings.json**:
    ```json
    {
      "trips": {
        "destinations": ["Oficina Central", "Aeropuerto", "Banco", ...],
        "purposes": ["Traslado de personal", "Entrega de documentos", ...]
      }
    }
    ```
6.  **Beneficios**:
    *   Tracking completo del uso de vehículos (no solo rentas comerciales).
    *   Listas de destinos/propósitos personalizables sin modificar código.
    *   Distinción clara entre ingresos por renta y costos operativos internos.
    *   Interfaz simplificada con solo 3 opciones claras.

---
**Instrucción Inicial:**
Analiza la **Fase 1**. Proporcióname la estructura de carpetas recomendada y el código para la clase/helper `JsonHandler` (o funciones equivalentes) que gestionará la lectura y escritura segura de los archivos JSON, así como la estructura inicial de los archivos `users.json` y `vehicles.json`.
