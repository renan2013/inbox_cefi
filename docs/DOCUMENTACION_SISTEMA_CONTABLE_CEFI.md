# Documentación Oficial del Sistema Contable y Boletas — CEFI (Inbox 2.0)

**Institución:** Centro de Formación Integral (CEFI)  
**Sistema:** Inbox 2.0 — Módulo Financiero y de Boletas de Matrícula  
**Última actualización:** 12 de diciembre de 2026

---

## 1. Propósito del Documento

Este documento describe las reglas contables, operativas y de control interno del **Módulo de Boletas de Matrícula y Seguimiento de Pagos** de CEFI, incluyendo el procedimiento oficial para la **corrección y edición posterior de boletas ya emitidas**. Está diseñado para ser compartido con personal administrativo, contabilidad, dirección y soporte técnico.

---

## 2. Ciclo de Vida de una Boleta de Matrícula

Una boleta de matrícula en Inbox 2.0 vincula en una sola transacción:
1. **Datos del estudiante** y **período lectivo**.
2. **Cursos matriculados** (tabla `matriculas`).
3. **Aranceles institucionales configurables** mediante switches manuales:
   * `INS-01` — Inscripción Única (controlado manualmente por switch).
   * `BIB-01` — Uso de Biblioteca Virtual (controlado manualmente por switch).
   * `ADM-01` — Matrícula de Período (controlado manualmente por switch).
4. **Otros rubros / gastos adicionales** y **descuentos especiales** (con su razón y observación).
5. **Plan de fraccionamiento** (de 1 pago único hasta 24 cuotas en `seguimiento_pagos`).
6. **Pagos / abonos** registrados en caja (tabla `pagos`).
7. **Comprobante oficial en PDF** almacenado y adjuntado al **Expediente Digital** del estudiante.

### Estados posibles de una boleta
* `pendiente_firma` / `firmada`: Boleta en proceso de firma digital previa a su oficialización.
* `pendiente`: Boleta oficializada sin pagos registrados (`monto_pagado = 0`).
* `pago_parcial`: Boleta oficializada con uno o más abonos y saldo pendiente mayor a `₡0.00`.
* `pagada`: Boleta cancelada en su totalidad (`saldo_pendiente = 0`).
* `anulada`: Boleta anulada (no editable).

---

## 3. Reglas Contables de Edición de Boletas Existentes

Cuando se detecta un error después de haber emitido una boleta (por ejemplo, se incluyó un curso que no correspondía, faltó agregar un curso o se digitó un monto incorrecto), el personal autorizado puede acceder a la opción **Editar** (ícono de lápiz en el listado de boletas, ruta `/boletas/{id}/editar`).

### 3.1. Parámetros que se pueden corregir
* **Período lectivo** (Cuatrimestre / Año).
* **Cursos incluidos:** permite agregar nuevos cursos o quitar cursos erróneos desde el catálogo de programas.
* **Montos individuales:** edición directa del precio de cada curso, otros rubros adicionales y descuento especial (junto con sus razones y observación).
* **Aranceles institucionales:** activación o desactivación manual de los switches de *Inscripción Única*, *Biblioteca Virtual* y *Matrícula del Período*.
* **Plan de pagos:** cantidad total de cuotas y fechas de vencimiento.

### 3.2. Protecciones de Integridad Contable (No Negociables)

Para evitar descuadres de caja o pérdida de historial financiero, el sistema aplica automáticamente las siguientes reglas al guardar una edición:

1. **Conservación intacta de pagos y cuotas ya pagadas:**
   * Los recibos/abonos registrados previamente en la tabla `pagos` **no se eliminan ni se alteran**.
   * Las cuotas que ya figuran en estado `pagado` dentro de `seguimiento_pagos` **permanecen intactas**.
2. **Bloqueo de saldo negativo:**
   * Si la boleta ya tiene dinero cobrado (`monto_pagado > 0`), el sistema **bloquea el guardado** si el nuevo total calculado es menor al monto que el estudiante ya pagó.
   * *Ejemplo:* Si el estudiante ya abonó `₡50,000.00`, no es posible editar la boleta para dejar un total de `₡40,000.00`. En ese caso excepcional, primero debe regularizarse el pago en caja/administración.
3. **Recálculo automático del saldo y cuotas pendientes:**
   * El sistema recalcula:
     $$\text{Nuevo Saldo Pendiente} = \max(0,\ \text{Nuevo Total} - \text{Monto Ya Pagado})$$
   * Elimina únicamente las cuotas en estado `pendiente` y genera las nuevas cuotas pendientes distribuyendo el nuevo saldo restante.
   * Actualiza automáticamente el estado de la boleta (`pagada`, `pago_parcial` o `pendiente` según corresponda).
4. **Sincronización académica automática:**
   * Al agregar o quitar cursos en la boleta, el sistema actualiza las filas asociadas a esa boleta en la tabla `matriculas` para que el historial académico del estudiante coincida exactamente con lo facturado.
5. **Regeneración del PDF oficial:**
   * Al confirmar la edición, se regenera automáticamente el archivo PDF oficial de la boleta y se actualiza en el **Expediente Digital** del estudiante.

---

## 4. Guía Rápida de Operación ante Errores Detectados

| Escenario | Acción recomendada | Resultado en el sistema |
| :--- | :--- | :--- |
| **Boleta sin pagos** (`pendiente`) con curso o monto erróneo | Ir a **Boletas $\rightarrow$ Editar**, corregir cursos/montos y guardar. | Se actualizan matrículas, cuotas y PDF sin necesidad de eliminar la boleta. |
| **Boleta con abonos** (`pago_parcial`) donde el nuevo total sigue siendo $\ge$ lo pagado | Ir a **Boletas $\rightarrow$ Editar**, revisar el aviso de monto ya pagado, corregir y guardar. | Se conservan los abonos hechos y se recalculan solo las cuotas pendientes. |
| **Boleta donde el estudiante pagó de más** respecto al monto corregido | El sistema bloqueará la edición por saldo negativo. Regularizar el pago/reembolso primero o anular/emitir nueva boleta según política de caja. | Protege la caja contra saldos negativos o comprobantes inconsistentes. |
| **Boleta `anulada`** | No editable. | Se mantiene solo como registro histórico/auditoría. |

---

## 5. Referencia Técnica del Módulo

* **Controlador:** `app/Http/Controllers/BoletaController.php` (`editar`, `actualizar`, `guardarOficializarBoleta`, `registrarPago`)
* **Rutas:** `GET /boletas/{id}/editar` (`boletas.editar`) y `POST /boletas/{id}/actualizar` (`boletas.actualizar`)
* **Vistas:** `resources/views/boletas/index.blade.php`, `resources/views/boletas/create.blade.php`, `resources/views/boletas/editar.blade.php`
* **Generación de PDF y Expediente:** `app/Services/BoletaPdfService.php` y `app/Services/ExpedienteStorageService.php`
