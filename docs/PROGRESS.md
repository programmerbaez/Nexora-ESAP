# Seguimiento de Nexora ERP

## Etapa 0. Base inicial

- [x] Crear el núcleo y reservar los 14 directorios de módulos empresariales.
- [x] Integrar el stack web y construir la portada en español.
- [x] Preparar la configuración SQLite y PostgreSQL y las migraciones de infraestructura.
- [x] Incorporar pruebas de integración con Pest.
- [x] Verificar el arranque HTTP en macOS con SQLite y PostgreSQL 17.12 en localhost, y comprobar las migraciones, tipos y compilación. La conexión PostgreSQL de prueba fue local y usó TLS desactivado.
- [x] Documentar convenciones, arquitectura, seguridad, hoja de ruta y cambios.

## Etapa 0.1. Instalación automatizada

- [x] Incorporar el ZIP de código fuente y los comandos de instalación, inicio, parada y diagnóstico para POSIX y PowerShell.
- [x] Preparar la demostración con SQLite, clave persistente, datos iniciales y compilación frontend.
- [x] Incorporar Docker Compose para Apache, PostgreSQL, Redis, migraciones y cola. Comprobada la estructura YAML.
- [x] Verificar Composer, Pest (4 pruebas y 21 aserciones), Pint, TypeScript y Vite en macOS Intel.
- [x] Probar el ZIP extraído en una ruta con espacios en macOS Intel con PHP 8.3.37, Composer 2.10.2 y Node.js 22.21.0. Se verificaron la reinstalación, la conservación de la configuración y de SQLite, los conflictos de puerto, el diagnóstico, las rutas `/` y `/up` y la parada repetida.
- [ ] Ejecutar los scripts en Windows, Linux y macOS Apple Silicon.
- [ ] Construir y arrancar Docker Compose y comprobar PostgreSQL, Redis, cola y persistencia de los volúmenes. El entorno de esta etapa carece de Docker.

## Etapa 0.2. Sistema de diseño

- [x] Centralizar la paleta institucional, los tokens y los temas claro, oscuro y automático.
- [x] Incorporar navegación adaptable, barra superior, ruta de navegación y componentes reutilizables de datos, formularios y avisos.
- [x] Proteger la demostración por entorno y comprobar el acceso con Pest en local, producción, preproducción y pruebas.
- [x] Verificar Composer, Pest (8 pruebas y 69 aserciones), Pint, TypeScript y Vite.
- [x] Probar en Brave sobre macOS Intel los anchos de 320, 390, 768, 1024 y 1440 px. La prueba cubre teclado, restablecimiento del foco, temas, filtros, paginación, formularios y confirmaciones. Axe no detectó infracciones en las vistas comprobadas.

## Etapa 0.3. Portal institucional público

- [x] Publicar el portal en `/` con catálogo, sectores, integración, vista ilustrativa, seguridad y preguntas frecuentes.
- [x] Centralizar los contenidos y estados en `config/portal.php`, incluida la versión visible `0.3.0`.
- [x] Añadir rutas informativas e identificar el inicio con credenciales como **En desarrollo**. Verificar el acceso al dashboard con una sesión autenticada de prueba.
- [x] Incorporar dos variantes WebP locales de la imagen industrial y publicar título, descripción y URL canónica en el HTML inicial.
- [x] Verificar Composer, Pint, TypeScript, Vite y Pest (18 pruebas y 218 aserciones).
- [x] Probar la navegación, el foco, los temas y la adaptación entre 320 y 1440 px en Brave sobre macOS Intel. Axe no detectó infracciones en las vistas comprobadas. También se verificó la demostración del sistema de diseño.

## Etapa 1. Autenticación central

- [x] Incorporar Fortify, verificación de correo, recuperación, segundo factor y límites de intentos.
- [x] Proteger cuenta y dashboard. Incorporar el primer administrador desde el instalador e invitaciones solo para administradores autorizados.
- [x] Implementar perfil, fotografía privada, preferencias, tema y revocación de sesiones.
- [x] Verificar 27 pruebas y 312 aserciones con Pest. En Brave se comprobó el ingreso, el perfil, la configuración TOTP con QR y clave manual, el cierre de sesión y la revocación real entre dos sesiones. Pasaron además las regresiones del portal y del sistema de diseño.
- [x] Aplicar las migraciones en SQLite y PostgreSQL 17.12. En PostgreSQL se verificaron también la creación de una cuenta y su token de recuperación.
- [ ] Verificar la entrega real de invitaciones, recuperación y verificación con un proveedor SMTP de producción. Las pruebas automatizadas validaron las notificaciones sin usar un proveedor externo.

## Etapa 1.1. Núcleo multiempresa

- [x] Incorporar empresas, membresías y catálogos organizativos con restricciones compuestas y claves por empresa.
- [x] Implementar selector de contexto, asistente de seis pasos y administración empresarial.
- [x] Delimitar los archivos y los CSV por empresa y verificar la membresía al procesar exportaciones en cola.
- [x] Verificar el aislamiento en HTTP, base de datos, archivos y trabajos con Pest.
- [x] Validar la migración, la carga idempotente de los seeders ficticios y las referencias cruzadas en PostgreSQL 17.12.
- [x] Completar 34 pruebas y 407 aserciones con Pest, verificar la compilación y recorrer en Brave el asistente, el cambio de empresa, el logotipo, una exportación real en cola y la vista de 320 px.

## Etapa 1.2. Dashboard empresarial privado

- [x] Incorporar el espacio de trabajo autenticado, el menú dinámico, el selector de empresa y sede, el buscador, las bandejas y los accesos rápidos.
- [x] Mostrar indicadores de la estructura visible y actividad de exportaciones. Incorporar estados pendientes y datos ficticios identificados para la demostración.
- [x] Guardar por membresía el orden y la visibilidad de widgets y aplicar el alcance por departamento a la búsqueda, los catálogos y los CSV.
- [x] Verificar 40 pruebas y 570 aserciones con Pest, TypeScript, Pint y Vite. Aplicar y revertir la migración en SQLite y PostgreSQL 17.12.
- [x] Probar en Brave la navegación, la búsqueda, las bandejas, la persistencia de preferencias y la accesibilidad básica en escritorio y móvil.

## Etapa 1.3. Auditoría empresarial

- [x] Incorporar el servicio transversal con contexto por empresa, correlación, resultados y minimización de datos por entidad.
- [x] Auditar las operaciones existentes de organización, permisos, accesos y exportación. Mantener cambios críticos y eventos en una transacción.
- [x] Proteger los eventos mediante restricciones SQL, firmas encadenadas y puntos de control para la retención.
- [x] Implementar historial por identificador, filtros, CSV autorizado, verificación de integridad y plazos por empresa.
- [x] Verificar 49 pruebas y 650 aserciones, TypeScript, Pint y Vite. Aplicar y revertir la migración en SQLite y PostgreSQL 17.12 y comprobar la retención y la inmutabilidad.
- [x] Probar en Brave los filtros, el detalle, el CSV, la verificación y el ajuste de retención en escritorio y móvil.

## Etapa 1.4. Gestión documental

- [x] Incorporar el explorador privado con cargas múltiples y jerárquicas, vista previa, búsqueda, metadatos, favoritos, recientes, movimientos, copias y papelera.
- [x] Aplicar permisos explícitos y heredados, cuotas y cuarentena configurable con dictamen auditado.
- [x] Almacenar contenidos en un disco local privado y conservar referencias entre módulos sin duplicar bytes. Mostrar documentos recientes autorizados en el dashboard.
- [x] Verificar 54 pruebas y 820 aserciones con Pest en SQLite. Ejecutar las 5 pruebas documentales y sus 170 aserciones en PostgreSQL. Aplicar, revertir y volver a aplicar la migración en ambos motores. Verificar Composer, Pint, TypeScript, Vite y la caché de rutas.
- [x] Probar en Brave sobre macOS Intel la carga múltiple, el arrastre, la vista previa, la descarga, la copia, los favoritos, la restauración, la búsqueda y la vista de 320 px. Axe no detectó infracciones en la vista comprobada.
- [x] Incorporar adaptadores local, Dropbox OAuth, Amazon S3 y MinIO con proveedor principal por empresa.
- [x] Añadir validación de conexiones, credenciales cifradas, sincronización paginada, avisos autenticados, reintentos y reconciliación.
- [x] Implementar migración con comprobación SHA-256, historial de conflictos, importación revisada y restauración de archivos ausentes.
- [x] Probar local con disco temporal y Dropbox, S3 y MinIO con mocks. La [guía de proveedores](ALMACENAMIENTO_DOCUMENTAL.md) detalla la cobertura.
- [x] Verificar 62 pruebas y 915 aserciones en SQLite, y 13 pruebas documentales y 265 aserciones en PostgreSQL 17.12. Aplicar, revertir y volver a aplicar la migración en ambos motores. Validar Composer, Pint, TypeScript, Vite, caché de rutas y arranque en una instalación descartable.
- [x] Comprobar en Brave el acceso al panel, la confirmación de contraseña, el proveedor local y su validación, con axe y un ancho de 320 px.
- [ ] Verificar conexiones con cuentas reales de Dropbox y Amazon S3, y con una instancia real de MinIO.
- [ ] Integrar un analizador automático de archivos.

## Versiones y control documental

- [x] Migrar el catálogo existente e incorporar historial por UUID, control de ediciones, comparación y recuperación sin sobrescrituras.
- [x] Integrar calendario, estados, asignaciones, avisos y referencias con los permisos documentales.
- [x] Verificar concurrencia optimista, integridad, permisos, aislamiento, recuperación y purga en SQLite y PostgreSQL. Aplicar, revertir y reaplicar la migración en ambos motores.
- [x] Probar en Brave la carga de una revisión, la comparación de texto y la restauración desde el historial móvil.

## Etapas pendientes

- [ ] Configurar verificación continua en Windows, macOS y Linux.
- [ ] Aplicar el contexto y ampliar las pruebas de aislamiento conforme se incorporen los módulos operativos.
- [ ] Definir e implementar el alcance funcional de cada módulo según la [hoja de ruta](../ROADMAP.md).

## P00 — Alineación del plan maestro

- [x] Incorporar configuración de CI para tres sistemas operativos.
- [x] Ejecutar CI y verificar resultados de P01: ejecución 50670217286, éxito en Ubuntu, macOS y Windows.
- [ ] Revisar P01 y P02 contra los criterios del plan maestro.

Ver [PLAN-MAESTRO.md](PLAN-MAESTRO.md).

## P01 — Identidad, permisos y Home

- [x] Añadir matriz de roles operativos y autorización por módulo, acción, empresa y departamento.
- [x] Incorporar asignación y revocación auditadas desde membresías y filtrar módulos del dashboard.
- [x] Mostrar rol activo y acceso al asistente de incorporación en Home.
- [x] Corregir la configuración de rutas de Inertia para respetar `resources/js/pages` en Linux.
- [x] Validar sintaxis PHP y tipos TypeScript.
- [ ] Ejecutar Pest, Pint, Vite, pruebas de navegador y migraciones SQLite/PostgreSQL; entorno local sin extensiones PHP requeridas y dependencias nativas de Linux.
- [x] Confirmar CI de P01: 71 pruebas y 1142 aserciones por plataforma, SHA 36d6b3b5789ed351c98252f82bb46665cec395b4.


## P02 — Documentos y auditoría

- [x] Verificar las copias locales y remotas antes de entrega y publicación, incluso por deduplicación.
- [x] Enriquecer auditoría con versión, huella, estado y ruta lógica de traslado por UUID; registrar rechazos de descarga autorizada.
- [x] Proteger revisiones contra UPDATE SQL y bloquear publicación de contenidos en cuarentena.
- [x] Incorporar analizador ClamAV opcional, lote programado, resultado técnico y reintento persistente.
- [x] Añadir pruebas de regresión e integración con analizador simulado.
- [ ] Validar P02 en CI y migraciones PostgreSQL; verificar ClamAV y proveedores externos reales antes de producción.


## P03 — Comunicaciones y aprobaciones

- [x] Confirmar P02 publicada en main: ejecución 50671588556, 4/4 verificaciones aprobadas.
- [x] Incorporar conversaciones directas y canales por ámbito, mensajes, menciones, no leídos y referencias documentales.
- [x] Incorporar comunicados, destinatarios, confirmaciones y preferencias de notificación.
- [x] Incorporar plantillas de aprobación versionadas, pasos, segregación, motivo y vencimiento.
- [x] Incorporar outbox transaccional, consumo idempotente y actualización HTTP persistente.
- [x] CI de P03 4/4, SHA 893cf8ba7673ac1b576d2509ea002c5ded312db3; integrada en main.
- [ ] Prueba funcional de navegador con Reverb.

## P04 — Administración e inventario

- [x] Catálogos operativos y reutilización de organización.
- [x] Solicitudes, aprobación segregada, recepción, entrega y reversión.
- [x] Existencias por lote, reservas, consumo, retorno y kardex auditado.
- [x] Pruebas automatizadas de aislamiento, cantidad, reintento y transición.
- [x] CI P04 4/4, SHA aab0408d692aa98c310dae4821e4539bc551b5e5; integrada en main.
- [ ] Prueba de navegador y aceptación operativa.

## P05 — Talento Humano

- [x] Colaboradores, cargos existentes, historial de asignaciones y baja.
- [x] Turnos, ausencias, decisión segregada y disponibilidad.
- [x] Formación, competencias y alertas de vencimiento.
- [x] Expedientes y control de privacidad por empresa/rol/ámbito.
- [ ] CI, prueba funcional en navegador y aceptación operativa.

## P06 — Producción y trazabilidad

- [x] Recetas, líneas, órdenes, lotes, paradas, rendimientos y reversión.
- [x] CI 4/4, 90 pruebas en Ubuntu; SHA e02624b3ed022ab2ede9ed11c0b605569b6ffe6c, integrada en main (ejecución 50678099546).

## P07 — Calidad

- [x] Especificaciones y planes de inspección versionados, muestras y resultados por lote.
- [x] Disposición autorizada, retención y liberación integradas con Inventarios.
- [x] No conformidad, CAPA segregada, evidencia versionada y avisos autorizados.
- [x] Pruebas automatizadas incorporadas a CI SQLite y PostgreSQL.
- [ ] Aceptación interactiva de navegador y validación operativa con responsables de Calidad.
