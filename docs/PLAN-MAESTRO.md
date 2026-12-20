# Alineación con el plan maestro de Nexora ERP

## P00 — Base técnica

Se conserva el monolito existente (`app/Core`, `app/Modules`) y sus nombres en español. No se duplican dominios ni se sustituyen los contratos existentes. Se incorpora CI para Linux, Windows y macOS. La ejecución remota de CI queda pendiente; el runner macOS no acredita compatibilidad con Monterey Intel.

| Fase | Estado inicial | Evidencia / pendiente |
|---|---|---|
| P00 Base | Validada en P01 | CI multiplataforma correcta con las correcciones de P01 |
| P01 Identidad y Home | Validada en CI | 71 pruebas y 1142 aserciones en cada plataforma; SHA 36d6b3b |
| P02 Documentos y auditoría | Validada en main | CI 4/4 en SHA f0d224f; ClamAV y proveedores reales pendientes |
| P03 Comunicaciones | Integrada en main | SHA 893cf8b, CI 4/4; prueba WebSocket en navegador pendiente |
| P04 Administración | Integrada en main | SHA aab0408, CI 4/4; aceptación operativa pendiente |
| P05 Talento Humano | En validación | Personal, turnos, formación, privacidad y disponibilidad; CI pendiente |
| P06 Producción | Pendiente | Órdenes y genealogía de lotes |
| P07 Calidad | Pendiente | Inspecciones, liberación y CAPA |
| P08 Mantenimiento | Pendiente | Activos y órdenes |
| P09 SST | Pendiente | Riesgos e incidentes |
| P10 Ambiental | Pendiente | Consumos y residuos |
| P11 Integración | Pendiente | Indicadores operativos y flujos cruzados |
| P12 Piloto | Pendiente | Seguridad, recuperación y aceptación |
| P13 Extensiones | Opcional | Alcance por aprobar |

No se asigna porcentaje hasta verificar criterios. Las pruebas históricas descritas en PROGRESS.md no son ejecuciones de esta entrega. No avanzar a P03 sin revisar P01 y P02. Mantener los datos de instalaciones existentes mediante migraciones incrementales.
