# Registro de cambios

## 2026-12-20 · P01: identidad y permisos operativos

- Añadidos roles por módulo, autorización contextual, asignación auditada y filtrado de accesos del dashboard.
- Mejorado el estado inicial del Home y corregida la ruta de páginas Inertia en sistemas sensibles a mayúsculas.
- Validación funcional y CI pendientes.

## 2026-12-20 · P00: alineación del plan maestro

- Incorporado workflow de verificación multiplataforma y registro de fases del plan maestro. Ejecución de CI pendiente.


## 2026-12-11 · Versiones y control documental

- Incorporados historial por archivo, estados configurables, responsables, aprobadores, vigencia y revisiones periódicas.
- Añadidas comparación de metadatos y texto, recuperación con verificación SHA-256 y protección frente a ediciones obsoletas.
- Registrados los cambios de nombre y ruta, incluidos los de carpetas superiores, y añadidos avisos al explorador y al dashboard.

## 2026-12-11 · Proveedores de almacenamiento documental

- Añadidas conexiones por empresa para Dropbox corporativo mediante OAuth, Amazon S3 y MinIO, con almacenamiento local predeterminado y credenciales cifradas.
- Incorporados validación, sincronización incremental, avisos autenticados, historial de errores y conciliación de contenido externo.
- Habilitada la migración verificada entre proveedores y la restauración de archivos ausentes desde una copia coincidente.

## 2026-12-10 · Gestión documental centralizada

- Incorporado el explorador privado por empresa con importación jerárquica, vista previa, búsqueda, favoritos, recientes, metadatos y papelera.
- Añadidos permisos internos heredados y explícitos, cuotas, cuarentena configurable y auditoría por identificador estable.
- Separado el almacenamiento del catálogo y habilitados vínculos entre documentos y módulos sin duplicar el contenido.


## 2026-12-10 · Auditoría empresarial

- Incorporado un servicio transversal con datos permitidos, correlación y firmas encadenadas por empresa.
- Auditados cambios de organización y permisos, accesos relevantes, exportación en cola, descargas y ajustes de retención.
- Añadidos el historial administrativo, los filtros, el CSV autorizado, la verificación de integridad y la retirada de eventos vencidos con puntos de control.


## 2026-12-10 · Dashboard empresarial privado

- Añadidos selector de empresa y sede, buscador, accesos rápidos, bandejas y disposición de widgets persistente por membresía.
- Incorporados datos reales de la organización y las exportaciones, carga diferida y una demostración identificada con seeders ficticios.
- Aplicado el alcance por cargo y departamento a consultas, búsquedas y exportaciones, incluida la revisión de CSV históricos al descargar.


## 2026-12-10 · Núcleo multiempresa

- Añadidas empresas, sedes, plantas, departamentos, centros de costos, cargos y membresías con restricciones entre empresas.
- Incorporados el selector de contexto, el asistente de alta empresarial, las políticas de acceso, el logotipo privado y las exportaciones en cola.
- Agregada una empresa ficticia mediante seeders locales independientes y pruebas de aislamiento en HTTP, base de datos, archivos y cola.

## 2026-12-10 · Autenticación central

- Integrado Laravel Fortify para ingreso, salida, verificación de correo, recuperación de contraseña y autenticación de dos factores.
- Añadidos el asistente del primer administrador y las invitaciones controladas. El registro público permanece desactivado.
- Incorporados perfil, fotografía privada, preferencias y revocación de sesiones. El portal principal permanece público.

## 2026-12-10 · Portal público institucional

- Implementado el portal de inicio, el catálogo, las industrias, la integración, las preguntas frecuentes y la demostración identificada con datos ficticios.
- Añadidas las rutas informativas, la política de privacidad, los términos de uso y el acceso al dashboard para sesiones autenticadas.
- Centralizados los contenidos y la versión de portada. Añadidos metadatos en el HTML inicial e imagen ilustrativa local en dos variantes WebP.

## 2026-12-10 · Sistema de diseño empresarial

- Incorporados tokens semánticos, paleta institucional y temas claro, oscuro y automático.
- Añadidos navegación adaptable, barra superior, ruta de navegación, tablas, filtros, paginación, formularios, ventanas y notificaciones.
- Añadida una demostración interactiva exclusiva del entorno local y pruebas de acceso, teclado, accesibilidad y adaptación.

## 2026-12-10 · Instalación y arranque automatizados

- Añadidos scripts de instalación, inicio, parada y diagnóstico para PowerShell y POSIX.
- Automatizada la preparación de la demostración SQLite con dependencias bloqueadas, clave persistente, migraciones y compilación.
- Añadido Docker Compose con Apache, PostgreSQL, Redis, migraciones y trabajador de cola.
- Documentados el ZIP de código fuente y la comprobación de una instalación limpia.

## 2026-12-09 · Base inicial

- Creado el monolito modular de Nexora ERP con el núcleo y 14 directorios de módulos.
- Integrados Laravel 12, Inertia, React, TypeScript, Tailwind CSS 4 y shadcn/ui.
- Añadidos la portada pública en español, las páginas de error y el endpoint de salud.
- Configurados SQLite para uso local y PostgreSQL para producción.
- Añadidas pruebas de integración con Pest y documentación de arquitectura, seguridad y progreso.

## P02 — Documentos y auditoría

- Verificación de tamaño y SHA-256 en cargas, deduplicación y descargas de todos los proveedores.
- Protección SQL incremental contra edición de versiones y control de publicación de contenidos en cuarentena.
- Auditoría de versión, huella, rutas lógicas mediante UUID y rechazos de seguridad de descargas autorizadas.
- Analizador opcional ClamAV con proceso sin shell, cuarentena, dictamen auditado y reintento persistente.
- Nuevas pruebas de integridad local, estados de análisis, aislamiento e inmutabilidad.

## P03 — Comunicaciones y aprobaciones

- Conversaciones directas, canales por ámbito organizativo, historial, lecturas, menciones y referencias documentales con ACL vigente.
- Comunicados persistidos con destinatarios, prioridad y confirmación; centro de avisos, preferencias y procesamiento idempotente de outbox.
- Plantillas de aprobación versionadas, decisiones ordenadas, vencimiento, segregación y auditoría.
- Interfaz integrada en Dashboard y actualización HTTP por cursor y canal privado opcional Reverb/Echo.

## P04 — Administración e inventario

- Catálogos operativos, solicitudes de compra/insumo con aprobación segregada, recepción y reversión.
- Lotes, existencias, reservas, consumos y retornos idempotentes; kardex con actor y motivo.
- Control RBAC y ámbito por empresa/departamento, documentos de soporte y acceso desde Dashboard.

## P05 — Talento Humano

- Personal, asignaciones por cargo, baja con revocación empresarial, turnos y ausencias con decisión segregada.
- Competencias, formación y alertas de vigencias; contrato mínimo de disponibilidad.
- Expedientes documentales con control de acceso adicional y auditoría minimizada.

### P06 — Producción y trazabilidad (validación)

- Planificación y ejecución por línea, receta versionada, lotes de entrada/salida y paradas.
- Cierre atómico, retención de Calidad y reversión integral con auditoría.
- Genealogía bidireccional, interfaz en español y pruebas de integración.

### P07 — Calidad y liberación (validación)

- Especificaciones y planes inmutables, inspección por muestras y retención/rechazo/liberación con evidencia.
- No conformidades automáticas, CAPA con verificación independiente y trazabilidad de estados.
- Descarga histórica con ACL, eventos persistentes de Calidad y pruebas integrales.
