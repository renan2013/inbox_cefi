# Manual Completo del Sistema Contable y Financiero — CEFI (Inbox 2.0)

**Institución:** Centro de Formación Integral (CEFI)  
**Plataforma:** Inbox 2.0  
**Módulos cubiertos:** Boletas de Matrícula, Seguimiento de Cuotas, Caja/Pagos, Morosidad e Intereses, Estado de Cuenta, Edición de Boletas y Parámetros Financieros.  
**Última actualización:** 12 de diciembre de 2026

---

## Tabla de Contenidos
1. [Arquitectura General del Sistema Contable](#1-arquitectura-general-del-sistema-contable)
2. [Emisión y Estructura de una Boleta de Matrícula](#2-emisión-y-estructura-de-una-boleta-de-matrícula)
3. [Flujo de Firma Digital y Oficialización](#3-flujo-de-firma-digital-y-oficialización)
4. [Plan de Pagos y Fraccionamiento en Cuotas](#4-plan-de-pagos-y-fraccionamiento-en-cuotas)
5. [Registro de Abonos y Orden de Amortización en Caja](#5-registro-de-abonos-y-orden-de-amortización-en-caja)
6. [Cálculo Automático de Mora e Intereses](#6-cálculo-automático-de-mora-e-intereses)
7. [Edición Posterior de Boletas Existentes](#7-edición-posterior-de-boletas-existentes)
8. [Anulación y Eliminación de Boletas](#8-anulación-y-eliminación-de-boletas)
9. [Estado de Cuenta del Estudiante y Panel de Morosidad](#9-estado-de-cuenta-del-estudiante-y-panel-de-morosidad)
10. [Integración Automática con Expediente Digital y Notificaciones](#10-integración-automática-con-expediente-digital-y-notificaciones)
11. [Referencia Técnica (Base de Datos, Rutas y Servicios)](#11-referencia-técnica-base-de-datos-rutas-y-servicios)

---

## 1. Arquitectura General del Sistema Contable

El sistema contable de **Inbox 2.0** centraliza toda la facturación estudiantil alrededor de una entidad maestra (**Boleta de Matrícula**) que conecta automáticamente la parte **académica** (cursos matriculados), la parte **financiera** (cuotas, abonos y mora) y la parte **documental** (PDF oficial en el Expediente Digital 360°).

```mermaid
flowchart LR
    A[Estudiante + Cursos / Rubros] --> B[Boleta de Matrícula]
    B --> C[Matrículas Académicas]
    B --> D[Cuotas en Seguimiento de Pagos]
    B --> E[Pagos / Abonos en Caja]
    D --> F[Motor de Intereses y Mora]
    B --> G[PDF Oficial + Expediente Digital]
```

### Principios de Diseño Contable
* **Trazabilidad por funcionario:** todo pago inicial o abono registra automáticamente el nombre del funcionario que realizó el cobro en el campo de referencia (`Cobrado por: <Nombre>`).
* **Separación Capital vs. Mora:** el sistema distingue en todo momento el capital adeudado (`monto_cuota`) del interés moratorio acumulado (`interes_acumulado`).
* **Consistencia Académico–Financiera:** cada boleta vincula directamente las matrículas del estudiante en ese período mediante `matriculas.id_boleta`.

---

## 2. Emisión y Estructura de una Boleta de Matrícula

**Ruta:** `GET /boletas/generar` (`boletas.generar`)

### 2.1. Componentes del Cargo
Una boleta se compone de la suma de los siguientes conceptos (**Subtotal**):

1. **Cursos del Plan de Estudios (`cursos_ids`):**
   * Toma el precio definido en `plan_estudios.precio` (si es mayor a `0`) o en su defecto el costo por materia configurado en el programa (`programas.costo_materia`).
   * Permite **editar manualmente el precio de cada curso** en pantalla antes de emitir (almacenado en `boletas.cursos_precios_json`).
2. **Aranceles Institucionales por Switches (Control 100% Manual):**
   * **`INS-01` (Inscripción Única):** se incluye **únicamente** si el operador activa el switch *Incluir Inscripción Única (Nuevo Ingreso)* (`cobrar_inscripcion`). Toma el mayor `costo_inscripcion_unica` entre los programas seleccionados.
   * **`BIB-01` (Uso de Biblioteca Virtual):** se incluye **únicamente** si se activa el switch *Incluir Uso de Biblioteca Virtual* (`cobrar_biblioteca`). Toma el mayor `costo_biblioteca`.
   * **`ADM-01` (Matrícula del Período):** se incluye si se activa el switch *Cobrar Matrícula de Período* (`cobrar_matricula`). Toma el mayor `costo_matricula`.
3. **Otros Rubros / Gastos Adicionales (`otros_rubros_json`):**
   * Catálogo administrable (ej. certificados, reposiciones, materiales, graduación) con soporte de precio unitario y cantidad.
   * Una boleta puede emitirse incluso **sin cursos**, únicamente con otros rubros adicionales.
4. **Rubro de Ingreso / Fondo (`rubro_ingreso`):**
   * Clasificación contable para separar los ingresos por fondo y evitar mezclar cuentas: **`Virtual`**, **`Presencial`**, **`Diplomado`** o **`Viajes`**.
   * Se selecciona directamente al emitir o editar la boleta, y permite que la bandeja de **Boletas** (`/boletas`) genere un **Resumen Seccionado por Fondo** (cantidad de boletas, total recaudado y total facturado por cada fondo) además de filtrar por fondo específico.

### 2.2. Descuentos y Totales
$$\text{Total Boleta} = \max\left(0,\ \text{Subtotal} - \text{Descuento Especial}\right)$$

* El operador puede marcar **Razones de Descuento** predefinidas (`razones_descuento_json`) y añadir una **Observación adicional** (`observacion_descuento`) que queda respaldada en la boleta y en el PDF.

### 2.3. Estados de una Boleta
| Estado | Significado | ¿Permite registrar pagos? | ¿Permite editar? |
| :--- | :--- | :---: | :---: |
| `pendiente_firma` | Enviada por enlace público al estudiante, esperando firma. | No | Sí |
| `firmada` | Firmada por el estudiante, esperando revisión/oficialización en ventanilla. | No | Sí |
| `pendiente` | Oficializada sin abonos aún (`monto_pagado = 0`). | Sí | Sí |
| `pago_parcial` | Oficializada con abonos parciales y saldo pendiente $> 0$. | Sí | Sí |
| `pagada` | Cancelada en su totalidad (`saldo_pendiente = 0`). | No | Sí (con protección) |
| `anulada` | Anulada contablemente (`saldo_pendiente = 0`, `monto_pagado = 0`). | No | No |

---

## 3. Flujo de Firma Digital y Oficialización

Existen dos vías para crear una boleta:
1. **Oficialización Directa (`POST /boletas/guardar-oficializar`):**
   * El operador genera la boleta (con firma presencial en pantalla o sin firma), registra un pago inicial opcional, define las cuotas y el sistema oficializa de inmediato: crea la boleta (`B-000001`), matricula los cursos, registra el pago inicial en `pagos`, crea las cuotas en `seguimiento_pagos`, genera el PDF y lo envía por correo al estudiante.
2. **Enlace de Firma Digital Remota (`POST /boletas/enviar-enlace-firma`):**
   * Crea la boleta en estado `pendiente_firma` con un `token_firma` único y envía un enlace público al estudiante (`/boletas/firmar/{token}`).
   * Cuando el estudiante firma desde su teléfono o PC, la boleta pasa a estado `firmada`.
   * Luego, administración entra a **Procesar / Oficializar** (`/boletas/{id}/procesar`), confirma el pago inicial si corresponde y oficializa la boleta (`POST /boletas/{id}/oficializar-firmada`).

---

## 4. Plan de Pagos y Fraccionamiento en Cuotas

Al oficializar una boleta, el saldo pendiente inicial se calcula como:
$$\text{Saldo Pendiente Inicial} = \max(0,\ \text{Total Boleta} - \text{Pago Inicial})$$

El sistema permite fraccionar ese saldo entre **1 y 24 cuotas** en la tabla `seguimiento_pagos`:
* $\text{Cuota Base} = \text{round}(\text{Saldo Pendiente} / N,\ 2)$
* $\text{Última Cuota (Residuo)} = \text{round}(\text{Saldo Pendiente} - (\text{Cuota Base} \times (N - 1)),\ 2)$ — garantiza que la suma exacta de las cuotas coincida al céntimo con el saldo pendiente.
* Cada cuota almacena su `numero_cuota`, `monto_cuota`, `interes_acumulado` (inicia en `0.00`), `fecha_vencimiento` y `estado` (`pendiente` o `pagado`).
* Si el pago inicial cubre el 100% (`saldo_pendiente = 0`), las cuotas se crean directamente en estado `pagado`.

---

## 5. Registro de Abonos y Orden de Amortización en Caja

**Ruta:** `POST /boletas/{id}/pago` (`boletas.pago.store`, requiere rol administrativo)

### Reglas de Validación en Caja
1. No se pueden registrar pagos sobre boletas en estado `anulada`, `pagada`, `pendiente_firma` o `firmada`.
2. El monto del pago debe ser al menos `₡0.01` y **no puede exceder** el saldo pendiente (con tolerancia de redondeo de `₡0.05`).
3. **Condonación de Mora (`condonar_interes`):** el administrador autorizado puede marcar la opción de condonar intereses moratorios al momento de cobrar. Si se activa:
   * Se ponen en `0.00` los intereses acumulados de las cuotas pendientes.
   * Queda auditado en la referencia del pago: `(Mora condonada: ₡X)`.

### Orden Estricto de Amortización (FIFO)
Cada abono recibido se registra en la tabla `pagos` y se aplica automáticamente a las cuotas en `seguimiento_pagos` en orden ascendente (`numero_cuota = 1, 2, 3...`):

1. **Primero se amortiza la mora (`interes_acumulado`)** de la cuota pendiente más antigua.
2. **Luego se amortiza el capital (`monto_cuota`)** de esa misma cuota.
3. Si el dinero cubre completamente `interes_acumulado + monto_cuota`, la cuota pasa a estado `pagado`, su capital pendiente pasa a `0.00` y se guarda `fecha_pago`.
4. Si queda excedente del abono, pasa a la siguiente cuota pendiente siguiendo el mismo orden.
5. Finalmente, `InteresesService::actualizarTotalesBoleta` recalcula `saldo_pendiente`, `interes_acumulado` y actualiza el estado de la boleta a `pago_parcial` o `pagada`, regenerando el PDF oficial.

---

## 6. Cálculo Automático de Mora e Intereses

El motor contable de morosidad reside en `app/Services/InteresesService.php` y lee sus parámetros desde la tabla `configuracion_sistema_pagos` (administrable en **Configuración $\rightarrow$ Parámetros de Pago**).

### 6.1. Parámetros Configurables
* **`tasa_interes_mora`:** Porcentaje de interés (por defecto `2.0%`).
* **`tipo_interes_mora`:** Modalidad de cálculo:
  * `diario_compuesto` *(por defecto)*:
    $$\text{Interés} = \text{monto\_cuota} \times \left((1 + r)^{\text{días\_efectivos}} - 1\right)$$
  * `diario_simple`:
    $$\text{Interés} = \text{monto\_cuota} \times r \times \text{días\_efectivos}$$
  * `mensual_simple`:
    $$\text{Interés} = \text{monto\_cuota} \times r \times \left\lceil \frac{\text{días\_efectivos}}{30} \right\rceil$$
  *(donde $r = \text{tasa\_interes\_mora} / 100$)*.
* **`dias_gracia_mora`:** Días posteriores al vencimiento antes de iniciar el cobro de interés (por defecto `0`):
  $$\text{días\_efectivos} = \max(0,\ \text{días\_atraso} - \text{dias\_gracia\_mora})$$

### 6.2. Control de Recálculo y Ajuste Manual
* El recálculo global (`recalcularTodosLosIntereses`) utiliza caché de 15 minutos (`900 segundos`) para optimizar rendimiento al abrir listados o reportes.
* **Ajuste manual (`POST /boletas/cuotas/{id}/ajustar-interes`):** si un administrador ajusta manualmente el interés de una cuota, se actualiza `ultimo_recalculo_interes` con la fecha/hora actual; el motor automático respeta ese valor durante el resto del día sin sobreescribirlo.

---

## 7. Edición Posterior de Boletas Existentes

**Rutas:** `GET /boletas/{id}/editar` y `POST /boletas/{id}/actualizar`

Cuando se detecta un error después de emitida la boleta (curso incorrecto, curso faltante, precio equivocado, switch omitido o cambio de cuotas), se utiliza el botón **Editar** en el listado de boletas.

### Protecciones Contables de la Edición
1. **Conservación de Pagos y Cuotas Pagadas:**
   * Los recibos registrados en `pagos` y las cuotas con estado `pagado` en `seguimiento_pagos` **nunca se eliminan ni se modifican**.
2. **Bloqueo de Saldo Negativo:**
   * Si la boleta ya tiene dinero cobrado (`monto_pagado > 0`), el sistema **impide guardar** si el nuevo total es menor a lo que el estudiante ya pagó.
   * En el caso excepcional de que el cliente haya pagado de más respecto al monto correcto, primero debe regularizarse/reembolsarse el pago en caja antes de ajustar la boleta.
3. **Recálculo de Cuotas Pendientes:**
   * Calcula $\text{Nuevo Saldo Pendiente} = \max(0,\ \text{Nuevo Total} - \text{Monto Ya Pagado})$.
   * Elimina únicamente las cuotas en estado `pendiente` y genera las nuevas cuotas pendientes distribuyendo el nuevo saldo restante.
4. **Sincronización Académica:**
   * Elimina de `matriculas` los cursos retirados de la boleta (limpiando grupos auto-creados sin profesor si quedan vacíos) y matricula los nuevos cursos agregados.
5. **Regeneración Documental:**
   * Regenera el PDF oficial y actualiza el comprobante en el Expediente Digital.

---

## 8. Anulación y Eliminación de Boletas

* **Anular (`POST /boletas/{id}/anular`, solo Administrador General):**
  * Disponible para boletas en estado `firmada` antes de su oficialización; elimina pagos/cuotas temporales, desvincula matrículas (`id_boleta = null`) y marca la boleta como `anulada` con saldos en `0.00`.
* **Eliminar (`POST /boletas/{id}/eliminar`, solo Administrador General):**
  * Limpieza completa (usada para boletas de prueba o errores administrativos graves): elimina registros asociados en `pagos`, `seguimiento_pagos`, `arreglos_pago` y `matriculas` de esa boleta, limpiando cursos auto-creados vacíos sin profesor.

---

## 9. Estado de Cuenta del Estudiante y Panel de Morosidad

### 9.1. Estado de Cuenta Individual (`GET /boletas/estado-cuenta`)
* Permite buscar cualquier estudiante y consultar en tiempo real:
  * Total facturado histórico, total pagado, saldo pendiente total e interés moratorio acumulado.
  * Desglose por cada boleta, sus cuotas vencidas o al día, y su historial de pagos.

### 9.2. Panel de Morosidad (`GET /boletas/morosidad`)
* Ejecuta la actualización de intereses y agrupa únicamente cuotas `pendiente` cuya `fecha_vencimiento < hoy` pertenecientes a boletas activas (excluyendo `anulada` y `pagada`).
* Muestra KPIs globales: cantidad de deudores, capital vencido, interés moratorio total y deuda total exigible.
* Permite **ajustar manualmente el interés** por cuota o enviar **alertas de cobro por Correo Electrónico o WhatsApp**.

### 9.3. Reporte Semanal Contable y Financiero — Modelo Excel CEFI (`GET /boletas/reporte-semanal`)
* Genera en pantalla y exporta directamente a **Excel oficial (`.xls`)** (`GET /boletas/reporte-semanal/excel`) el libro contable con las **16 columnas institucionales de CEFI**:
  `WK`, `FECHA`, `MES ACTUAL`, `DESCRIPCIÓN DEL PAGO`, `PROGRAMA`, `REGISTRO ANTIGUO`, `NOMBRE`, `BOLETA`, `COMPROBANTE`, `CUENTA DE REGISTRO`, `PERTENECE VIRTUAL/PRESENCIAL`, `INGRESO BRUTO`, `COMISIÓN DE DATÁFONO`, `INGRESO NETO`, `REFERENCIA` y `CURSO / MATERIA`.
* **Cuenta de Registro Bancaria:** cada pago permite registrar la cuenta destino (`BCR CEFI`, `BN CEFI`, `BAC CEFI`, `CAJA EFECTIVO`).
* **Comisión de Datáfono e Ingreso Neto:** cuando el método de pago es **Tarjeta**, el sistema sugiere automáticamente la comisión de datáfono de **`4.90%`** (editable por el cajero) y calcula $\text{Ingreso Neto} = \text{Ingreso Bruto} \times (1 - \text{Comisión}\%)$; para Efectivo y SINPE/Transferencia aplica `0%`.
* Incluye cuadros de **subtotales seccionados por Fondo** (`PRESENCIAL`, `VIRTUAL`, `DIPLOMADOS`, `VIAJES`) y **por Cuenta Bancaria**.

---

## 10. Integración Automática con Expediente Digital y Notificaciones

* **Expediente Digital (`ExpedienteStorageService`):** cada vez que se oficializa una boleta, se registra un pago o se edita una boleta, el PDF actualizado se adjunta automáticamente en la carpeta `03_Admision_y_Matricula` del expediente del estudiante.
* **Notificaciones:**
  * Envío de boleta oficial en PDF por correo (`POST /boletas/{id}/enviar-email`).
  * Envío por WhatsApp (`POST /boletas/{id}/enviar-whatsapp`).
  * API JSON para automatizaciones de recordatorio de vencimientos (`GET|POST /api/finanzas/cuotas-vencimiento`).

---

## 11. Referencia Técnica (Base de Datos, Rutas y Servicios)

| Componente | Ubicación en el Proyecto |
| :--- | :--- |
| **Controlador Principal** | `app/Http/Controllers/BoletaController.php` |
| **Motor de Intereses y Mora** | `app/Services/InteresesService.php` |
| **Generación de PDF** | `app/Services/BoletaPdfService.php` |
| **Catálogo de Otros Rubros** | `app/Services/OtrosRubrosService.php` |
| **Catálogo de Razones de Descuento** | `app/Services/RazonesDescuentoService.php` |
| **Modelos** | `app/Models/Boleta.php`, `app/Models/Pago.php`, `app/Models/SeguimientoPago.php` |
| **Vistas** | `resources/views/boletas/` (`index`, `create`, `editar`, `procesar`, `estado_cuenta`, `morosidad`, `firmar_publico`) |
| **Rutas Web y API** | `routes/web.php` (prefijo `/boletas` y `/api/finanzas/cuotas-vencimiento`) |
