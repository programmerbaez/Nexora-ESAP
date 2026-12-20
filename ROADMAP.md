# Hoja de ruta de Nexora ERP

| Etapa | Alcance previsto |
| --- | --- |
| 0. Base | Monolito modular, portada en español, configuración de persistencia, pruebas de arranque y documentación. |
| 1. Acceso | Núcleo multiempresa, identidad, membresías, roles y permisos. Primeros casos de Administración y Auditoría. |
| 2. Operaciones | Inventarios, Compras, Producción y Calidad. Definir lotes, consumos y trazabilidad antes de implementar integraciones. |
| 3. Planta y personas | Mantenimiento, SST, Ambiental y Talento Humano. |
| 4. Gestión transversal | Finanzas, Documentos, Mensajería y Notificaciones. |

Cada etapa incorporará pruebas automatizadas, documentación y su registro de cambios. Confirma el alcance y el orden de cada módulo al iniciar su diseño funcional.

### P06 — Producción y trazabilidad de lotes

Implementación en rama de validación: recetas inmutables, líneas, órdenes por intervalo/turno, consumos, paradas, rendimiento, genealogía y reversión. Los lotes de salida quedan retenidos; P07 deberá implementar una decisión autorizada de Calidad.

### P07 — Calidad

Inspección por lote y especificaciones versionadas; bloqueos de Inventario, decisiones con evidencia, CAPA y avisos. Detalle y límites en [docs/P07-calidad.md](docs/P07-calidad.md).
