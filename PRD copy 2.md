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

## Fase 7: Seguridad, Backups y Despliegue
1.  **Seguridad**:
    *   Protección de archivos JSON (`.htaccess` deny all).
    *   Sanitización de inputs antes de guardar en JSON.
2.  **Backups**:
    *   Funcionalidad para comprimir la carpeta `data/` y `uploads/` en un ZIP descargable (Solo Owner).
3.  **Documentación**:
    *   `README.md` con instrucciones de despliegue.

---
**Instrucción Inicial:**
Analiza la **Fase 1**. Proporcióname la estructura de carpetas recomendada y el código para la clase/helper `JsonHandler` (o funciones equivalentes) que gestionará la lectura y escritura segura de los archivos JSON, así como la estructura inicial de los archivos `users.json` y `vehicles.json`.




===========================================================================


- Ten en cuenta tambien que un usuario puede ser Admin, Admin Principal y Editor en diferentes varias Areas Y que este al iniciar seccion, pueda ver, navegar e interactuar de acuerdo al rol o permiso en cada una de las areas.

**Ingresa lo anterior al archivo PRD.md para actualizarlo**



- Me muestra el boton de Usuarios en todos los menu lateral de las areas sin importar el rol contextual
- Quiero que que la logica o permisos de los usuario sobre otros usuarios sea la siguiente:
    - El Usuario Owner, pueda agregar y/o Editar Usuarios Admin Propietario, Admin y Editor.
    - El Usuario Admin Ppal, pueda agregar y/o Editar Usuarios Admin y Editor.
    - El usuario Admin, pueda agregar y/o Editar Usuarios Editor.
    - El usuario Editor, no pueda ni ver y acceder a usuarios.

**Analiza lo anterior y adaptalo de acuerdo a las buenas practicas del sistema RBAC Middleware por Áreas, modifica el archivo PRD.md para que al volver a implementar este no genere estas confusione**



- En la tabla de usuarios en los roles de Owner, admin ppal y admin, las columnas de Rol y Áreas Asignadas, deben mostrar el rol contextual y las áreas asignadas de acuerdo al rol contextual, no el rol general del usuario.
- En la tabla de usuarios en los roles de admin ppal y admin, no muestra el usuario que iniciò seccion como si lo muestra el usuario Owner con un badget con el texto Tú.

**Analiza lo anterior y adaptalo de acuerdo a las buenas practicas del sistema RBAC Middleware por Áreas, modifica el archivo PRD.md para que al volver a implementar este no genere estas confusione**


- El problema persiste, iniciando seccion con usuario `Owner`, el cual se llama `Propietario` con id: `user_ba06a3` del archivo `data\users.json`, solo el usuario `Propietario` con el badge `Tú`, muestra en la columna  `Rol: Owner` y en la columna `Áreas Asignadas: Todas las áreas`. En los demas usuarios muestra lo siguiente:

    - En columna Rol: Sin roles asignados
    - En columna Áreas Asignadas: Sin áreas asignadas

**Analiza lo anterior y adaptalo de acuerdo a las buenas practicas del sistema RBAC Middleware por Áreas, modifica el archivo PRD.md para que al volver a implementar este no genere estas confusione**
- En la tabla de usuarios en el rol de Owner, las columnas de Rol y Áreas Asignadas, deben mostrar todos los roles de el rol contextual y todas las áreas asignadas de acuerdo al rol contextual, no el rol general del usuario. Solo haz esto para el rol de Owner.

**Analiza lo anterior y adaptalo de acuerdo a las buenas practicas del sistema RBAC Middleware por Áreas, modifica el archivo PRD.md para que al volver a implementar este no genere estas confusione**


- Quiero que cuando doy click en Nuevo Usuario, me muestre el listado de los usuarios ya creados con su imagen de perfil, nombre, nombre de usuario de el archivo users.json pero no mostrar el usuario o usuarios Owner, para que estos usuarios ecepto los owner, pueda seleccionar uno de ellos y asignarle un rol y un area, en lugar de crear un usuario nuevo desde cero, si no existe el usuario entonces crear el usuario nuevo desde cero.
- Si soy clik en editar usuario, me muestre solo el modal de edicion como esta.

**Analiza lo anterior y adaptalo de acuerdo a las buenas practicas del sistema RBAC Middleware por Áreas, modifica el archivo PRD.md para que al volver a implementar este no genere estas confusione**

- En vehiculos http://localhost/car/vehicles.php y en http://localhost/car/dashboard.php, tiene parametros o clasificaciones tipo contadores como:Total, Disponible, En Uso y Mantenimiento:
    - Quiero que cree uno nuevo donde pueda contar los vehiculos que ya no estan disponibles porque fueron dados de baja o vendidos, y que este contador se llame `No Disponibles` y que cuando este clasificado así un vehiculo solo pueda ver los registros de salidas mantenimientos y reportes pero no pueda ingresar mas valores porque no esta en la organizacion. Recuerda realizar un especie de selector o ckeckbox en el formulario de agregar o editar vehiculo, para marcar el vehiculo como No Disponible.
    - Si no es buena practica lo anterior, analiza el poder eliminar un vehiculo de la lista de vehiculos, pero que este vehiculo eliminado se mueva a una lista de vehiculos dados de baja o vendidos `No Disponibles`, y que desde esa lista pueda ver los registros de salidas mantenimientos y reportes pero no pueda ingresar mas valores porque no esta en la organizacion.

- Requiero poder mover un vehiculo de un Area a otra Area, y que al moverlo de Area, se mantenga todo el historial de registros de salidas mantenimientos y reportes pero no pueda ingresar mas valores en el area anterior, solo en el area nueva a la que se movió.

**Analiza lo anterior y adaptalo de acuerdo a las buenas practicas del sistema RBAC Middleware por Áreas, modifica el archivo PRD.md para que al volver a implementar este no genere estas confusione**



- Agregar a la Fase 11: Sistema de Mantenimientos Preventivos y Correctivos, la opcion de subir archivos adjuntos (facturas, fotos, documentos) en cada registro de mantenimiento, y que estos archivos se guarden en la carpeta uploads/mantenimientos/ con un nombre unico relacionado al id del mantenimiento y que en el archivo maintenances.json se guarde la referencia a estos archivos.


**Analiza lo anterior y adaptalo de acuerdo a las buenas practicas del sistema RBAC Middleware por Áreas, modifica el archivo PRD.md para que al volver a implementar este no genere estas confusione**