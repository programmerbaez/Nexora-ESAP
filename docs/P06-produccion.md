# P06 — Producción y trazabilidad

- Catálogo: productos e insumos reutilizan artículos y unidades de P04. Las recetas son versiones inmutables, creadas por el administrador. Cada versión fija una tanda base; la planificación trabaja en múltiplos enteros de tanda, sin conversiones implícitas.
- Líneas por departamento; un supervisor puede crearlas. Los operadores pueden planificar, iniciar, registrar paradas y cerrar. Solo supervisores/administradores revierten. Lectores y auditores consultan.
- Turno planificado en la zona horaria de la empresa; se evita solapamiento de línea o colaborador. La asignación individual es opcional; cuando existe se verifica P05 al planificar e iniciar, incluidos turno, ausencia y competencia vigente (si se exige).
- Cierre atómico: consumos por existencia exactos según BOM; cantidad buena positiva + merma = cantidad planificada. Rendimiento = cantidad buena / planificada. Las paradas registran minutos y motivo. No se calcula OEE.
- Kardex de P04: el cierre registra entradas y consumos con vínculo a la orden. La clave y huella del cierre evitan duplicar stock. Los lotes de salida deben ser nuevos y nacen en estado retenido; no se pueden reservar, consumir, despachar ni recepcionar nuevamente. Los lotes anteriores a P06 conservan el estado disponible.
- Reversión integral por supervisor con motivo: repone insumos, retira el producto retenido y conserva genealogía y auditoría. No se permite revertir movimientos productivos desde inventario. P07 deberá definir liberación autorizada y el contrato de reversión tras liberación; P06 no simula liberación.
- Genealogía bidireccional por lotes y órdenes, con filtro empresarial/departamental y límite de 200 órdenes. Incluye órdenes revertidas marcadas como tales.
- Migración incremental: rollback permitido solo sin movimientos productivos, para evitar perder la retención y la trazabilidad.
- Pruebas: ProduccionTest verifica 2 lotes de entrada, BOM versionada, parada, atomicidad, cierre repetido, merma, trazabilidad, retención, reversión y permisos. CI ejecuta también la suite existente y PostgreSQL.
