Aquí está el resumen del formulario en driver-checkout.php:

## Formulario de Salida (Checkout)

### 1. **Tarjeta: Tipo de Salida**
| Campo | Tipo | Requerido | Descripción |
|-------|------|-----------|-------------|
| `trip_type` | Radio buttons (3 tarjetas) | Sí | Opciones: Renta, Diligencia, Otro |

### 2. **Tarjeta: Destino y Propósito**
| Campo | Tipo | Requerido | Descripción |
|-------|------|-----------|-------------|
| `destination` | Select | Sí | Lista de destinos predefinidos + opción "Otro" |
| `destination_custom` | Text (oculto) | Condicional | Aparece si selecciona "Otro" |
| `purpose` | Select | Sí | Lista de propósitos predefinidos + opción "Otro" |
| `purpose_custom` | Text (oculto) | Condicional | Aparece si selecciona "Otro" |

### 3. **Tarjeta: Datos de Salida**
| Campo | Tipo | Requerido | Descripción |
|-------|------|-----------|-------------|
| `departure_odometer` | Number | Sí | Kilometraje al salir (mínimo: km actual del vehículo) |
| `departure_fuel` | Select | Sí | Nivel de combustible (Vacío a Lleno) |
| `departure_condition` | Select | No | Condición: Excelente, Bueno, Regular, Malo |

### 4. **Tarjeta: Responsable**
| Campo | Tipo | Requerido | Descripción |
|-------|------|-----------|-------------|
| `responsible_name` | Text | Sí | Nombre del conductor (predeterminado: nombre del usuario o "Conductor") |
| `responsible_phone` | Tel | No | Teléfono de contacto |

### 5. **Tarjeta: Notas (Opcional)**
| Campo | Tipo | Requerido | Descripción |
|-------|------|-----------|-------------|
| `notes` | Textarea | No | Observaciones adicionales |

---

## Formulario de Entrada (Checkin)

### 1. **Info del Viaje** (solo lectura)
- Tipo, Destino, Propósito, Fecha de salida, Km de salida, Responsable

### 2. **Tarjeta: Datos de Entrada**
| Campo | Tipo | Requerido | Descripción |
|-------|------|-----------|-------------|
| `return_odometer` | Number | Sí | Kilometraje al regresar (mínimo: km de salida) |
| `return_fuel` | Select | Sí | Nivel de combustible |
| `return_condition` | Select | No | Condición del vehículo |

### 3. **Tarjeta: Gastos del Viaje** (si hay gastos configurados)
| Campo | Tipo | Requerido | Descripción |
|-------|------|-----------|-------------|
| `expenses[nombre]` | Number | No | Monto por cada tipo de gasto configurado |
| `totalExpenses` | Text (readonly) | - | Total calculado automáticamente |

### 4. **Tarjeta: Notas de Entrada (Opcional)**
| Campo | Tipo | Requerido | Descripción |
|-------|------|-----------|-------------|
| `return_notes` | Textarea | No | Observaciones al entregar |

---

### Campos Ocultos (ambos formularios)
- `csrf_token` - Token de seguridad
- `vehicle_id` - ID del vehículo
- `area_id` - ID del área (solo checkout)
- `rental_id` - ID de la renta (solo checkin)




- Para el Formulario de Salida (Checkout), tenemos tres tarjetas así:
    - Renta, Diligencia, Otro.
**Tarjeta: Tipo de Salida**
| Campo | Tipo | Requerido | Descripción |
|-------|------|-----------|-------------|
| `trip_type` | Radio buttons (3 tarjetas) | Sí | Opciones: Renta, Diligencia, Otro |

Si selecciono la primer tarjeta (Renta), Trabajaremos con los siguientes campos:
**Tarjeta: Destino y Propósito** No mostrar el contenido de esta tarjeta, su valor predeterminado es:
    - Destino: Renta.
    - Propósito: Rentado.
**Tarjeta: Datos de Salida** Mostrar Para diligenciar esto:
    - Kilometraje de Salida *
    - Tarifa/Km o Milla *
    - Nivel de Combustible *
    - Condición del Vehículo
**Tarjeta: Responsable** No mostrar el contenido de esta tarjeta, su valor predeterminado es:
    - Nombre del Responsable: Conductor
    - Teléfono de Contacto: vacío
**Tarjeta: Cliente** En este caso no es el responsable si no El Nombre del Cliente Quedando así:
    - Nombre del Cliente *
    - Teléfono de Contacto

    -Tambien actualizar la informacion del icono de ayuda (tooltip) para que diga: 
        Cliente
        Información del cliente responsable:
        Ingresa el nombre completo del responsable del vehículo durante esta la renta.
        Este dato se usa para el seguimiento y control del vehículo.
        "Nombre y teléfono del cliente que rentará el vehículo."
**Tarjeta: Notas (Opcional)**  Mostrar como está


Si selecciono la segunda tarjeta (Diligencia) o la tercer tarjeta (Otro), Trabajaremos con los siguientes campos:
**Tarjeta: Destino y Propósito** Mostrar como está que son:
    - Destino: (Lista de destinos predefinidos + opción "Otro")
    - Propósito: (Lista de propósitos predefinidos + opción "Otro")
**Tarjeta: Datos de Entrada** Mostrar como está que son:
    - Kilometraje de Entrada *
    - Nivel de Combustible *
    - Condición del Vehículo
**Tarjeta: Responsable** No mostrar el contenido de esta tarjeta, su valor predeterminado es de acuerdo al Checkout.
**Tarjeta: Cliente** No mostrar el contenido de esta tarjeta, su valor predeterminado es de acuerdo al Checkout.
**Tarjeta: Cálculo de Costos** debe ser igual al modal del Check-in (Retorno) de http://localhost/car/rentals.php, que muestra estos datos:
    - Km Recorridos
    - Tarifa/Km
    - Costo Renta
    - Aportes Adicionales (+)
    - Gastos a Reembolsar (-)
    - TOTAL A PAGAR:
**Tarjeta: Notas (Opcional)**  Mostrar como está

- Los campos, inputs, selectores y textos se deben adaptar bien en modo claro y oscuro.

**Analiza lo anterior y adaptalo de acuerdo a las buenas practicas del sistema RBAC Middleware por Áreas, modifica el archivo PRD.md para que al volver a implementar este no genere estas confusione**

ok
- Que el icono de notificacion del nabvar sea el de la campana, ya que este va a tener mas implementaciones de notificaciones.
- Los Iconos o botones de la columna Acciones en el Sashboard no llevan a las acciones requeridas, las cuales deben ser:
   - Cambia el icono del ojo por un icono de un auto y al dar clic muestre el Modal de `Detalles del Vehículo` de `vehicles.php`
   - Cambia icono de salida por el del ojo y al dar click, mostrar los detalles del `Modal Detalles` de la Salida de `rentals.php`
   - Al dar click en el boton de `Registrar Retorno`, debe abrir el modal de `Registrar Retorno` de `rentals.php`
   - Al registrar retorno, tener en cuenta los campos de gastos de acuerdo a Renta, Diligencia, Otro o si esta en Mantenimiento

Estas Acciones De Tipo Renta en el Dashboard, deben ser coherentes con las acciones que se realizan en las demas partes del sistema y cuando muestra que el vehiculo esta en Tipo Mantenimiento o En Tipo Diligenciao Tipo Otro.

**Analiza lo anterior y adaptalo de acuerdo a las buenas practicas del sistema RBAC Middleware por Áreas, modifica el archivo PRD.md para que al volver a implementar este no genere estas confusione**

ok
- Al dar click en Registrar Retorno en http://localhost/car/dashboard.php, al ser un retorno de renta, el modal de Check-in (Retorno), no hace los calculos de Km recorridos, Costo Renta, Total a Pagar, etc. de los Cálculo de Costos.
- Al dar click en Editar en http://localhost/car/rentals.php al ser una salida de renta, el modal de Editar Salida, no actualiza los datos suministrados.

Estas Acciones De Tipo Renta en el Dashboard, deben ser coherentes con las acciones que se realizan en las demas partes del sistema y cuando muestra que el vehiculo esta en Tipo Mantenimiento o En Tipo Diligenciao Tipo Otro.

- **Analiza lo anterior y adaptalo de acuerdo a las buenas practicas del sistema RBAC Middleware por Áreas, modifica el archivo PRD.md para que al volver a implementar este no genere estas confusione**



ok
- al realizar salida por `Tipo Diligencia` u `Otro`, en el link del codigo QR, al Ingresar `Otro destino` y `Otro proposito` de manera manual, no me lo guardó en el archivo `data\trip_config.json`, analiza tambien el modal de `Nueva Salida` en `rentals.php` para que guarde estos datos correctamente.

- **Analiza lo anterior y adaptalo de acuerdo a las buenas practicas del sistema RBAC Middleware por Áreas, modifica el archivo PRD.md para que al volver a implementar este no genere estas confusione**




