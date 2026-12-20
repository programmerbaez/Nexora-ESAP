# Arquitectura de Nexora ERP

Nexora ERP es un monolito modular de Laravel 12. Se despliega como una sola aplicación y usa una base relacional por instalación. Laravel resuelve las rutas HTTP y entrega las páginas mediante Inertia. React renderiza esas páginas con TypeScript, Tailwind CSS 4 y componentes locales de shadcn/ui.

| Ruta | Responsabilidad |
| --- | --- |
| `app/Core/` | Infraestructura transversal. Contiene el middleware Inertia, la identidad y el núcleo multiempresa. |
| `app/Modules/` | Límites de los módulos empresariales. Cada directorio corresponde a un ámbito funcional. |
| `routes/` | Entrada HTTP y comandos de Laravel. |
| `database/migrations/` | Migraciones de infraestructura de Laravel para sesiones, caché y cola. |
| `resources/js/pages/` | Páginas React entregadas por Inertia. |
| `resources/js/components/ui/` | Componentes de interfaz reutilizables de shadcn/ui. |
| `tests/Feature/` | Pruebas de integración de la aplicación con Pest. |

## Límites de los módulos

Al implementar un módulo, crea las capas que necesite. `Domain` contiene reglas de negocio independientes del transporte. `Application` orquesta casos de uso y define los contratos necesarios. `Infrastructure` implementa persistencia e integraciones. `Presentation` traduce peticiones, comandos y respuestas hacia o desde los casos de uso. Las dependencias de negocio apuntan al dominio. La infraestructura concreta se conecta desde los proveedores de Laravel.

Cada módulo es responsable de sus reglas, escrituras y transacciones. Para colaborar con otros módulos, utiliza casos de uso públicos, contratos o eventos que expresen el propósito de negocio. Mantén en el núcleo solo las capacidades transversales. Agrupa las pruebas por módulo a medida que aparezca comportamiento.

## Persistencia y aislamiento por empresa

PostgreSQL es el motor de producción. SQLite cubre desarrollo, demostración y pruebas rápidas. Define los esquemas de forma portable y verifica con PostgreSQL las consultas, restricciones y operaciones que dependan del motor.

El núcleo usa un esquema compartido con `empresa_id` obligatorio. Cada ámbito empresarial debe resolverse desde una membresía activa del usuario autenticado. El servidor valida la selección en cada petición y exige que coincida con la empresa de la ruta. La política distingue al administrador de plataforma, al administrador empresarial y al integrante. La administración de plataforma autoriza la incorporación. El acceso posterior exige una membresía explícita.

`app/Core/Empresas/Aplicacion/ContextoEmpresa.php` resuelve el contexto. Los catálogos consultan las relaciones de la empresa autorizada y aplican restricciones compuestas para que una planta no pueda depender de una sede ajena. Las relaciones siguen la estructura empresa → sede → planta → departamento → centros de costos y cargos. Los usuarios son identidades globales y las membresías definen sus roles por empresa.

Los archivos empresariales se guardan bajo `empresas/{id}/` en el disco privado. Las exportaciones incluyen los identificadores de empresa, solicitante y solicitud. El trabajador vuelve a verificar la membresía al ejecutar. La descarga exige el mismo contexto y la cuenta solicitante. Los próximos procesos de negocio deberán conservar este alcance en las lecturas, escrituras, archivos, claves de caché y mensajes de cola.

`/up` mide la disponibilidad del proceso HTTP. La portada usa una sesión y sirve para comprobar el arranque con la base configurada.

## Instalación y procesos

Los scripts de entrada de cada plataforma delegan en `scripts/nexora.mjs`. El instalador usa los archivos de bloqueo y delega la validación de configuración y persistencia a Laravel mediante `scripts/entorno.php`. Un supervisor local controla los procesos HTTP y de cola. El comando de parada se autentica contra el supervisor de la instalación y opera sobre sus procesos hijos.

Docker Compose utiliza una imagen de Apache y PHP compartida por la web, las migraciones y la cola. PostgreSQL almacena los datos relacionales y Redis atiende caché y cola. La web y el trabajador comparten el volumen de archivos. La base, Redis y los archivos se mantienen en volúmenes separados.

## Sistema de diseño

`resources/css/app.css` expone tokens semánticos de superficie, texto, borde, foco, estado y radio mediante Tailwind CSS. `resources/css/marca.css` concentra el acento institucional y sus variantes para ambos temas. Los componentes consumen utilidades semánticas como `bg-card`, `text-primary` y `rounded-control`. Para cambiar la marca, ajusta en conjunto los pares de fondo y texto de ambas paletas y vuelve a ejecutar la prueba de contraste.

`resources/js/components/ui/` reúne las primitivas de shadcn/ui, incluidas las ventanas de Radix. `resources/js/components/empresa/` compone la estructura de página, estados, notificaciones, filtros, tablas y paginación. Las tablas reciben columnas y filas. Los filtros y la paginación reciben sus valores y las funciones de cambio, de modo que una página pueda conectarlos a datos locales o al servidor.

`TemaProvider` aplica el tema al documento y guarda la preferencia en el navegador. El modo automático sigue la preferencia del sistema mientras se usa la aplicación. Los paneles y los diálogos administran el foco, aceptan Escape y lo devuelven al control que los abrió. Las confirmaciones destructivas enfocan primero Cancelar.

Laravel sirve la demostración solo con `APP_ENV=local`. Los datos de ejemplo viven en `resources/js/demos/` y se restablecen al recargar.

## Portal institucional

`config/portal.php` concentra los contenidos, las rutas informativas, el orden de las secciones, los estados, la versión y los datos ficticios. Las rutas públicas entregan páginas Inertia. El controlador del portal aporta los metadatos a Blade para el HTML inicial y a React para actualizarlos al navegar. La portada precarga la variante de imagen que corresponde al ancho y la densidad del dispositivo.

La raíz es pública incluso con una sesión activa. La ruta `/dashboard` exige el guard de Laravel y un correo verificado. La portada conserva una vista ilustrativa. El dashboard privado resuelve la empresa activa y la sede autorizada. `/iniciar-sesion` se sirve desde Fortify.

## Identidad y sesiones

Laravel Fortify gestiona las operaciones de autenticación, las firmas de verificación, el restablecimiento y los códigos TOTP. Inertia renderiza las pantallas en `resources/js/pages/cuenta/`. El registro público queda desactivado en la configuración de Fortify. La Política `UserPolicy` autoriza los cambios de la cuenta titular y restringe las invitaciones a administradores verificados.

Las rutas privadas combinan la sesión web, la comprobación del hash de contraseña en sesión y el correo verificado. La administración de sesiones, el segundo factor y las invitaciones requieren confirmación reciente de contraseña. La lista de sesiones se limita a la cuenta y utiliza identificadores derivados para operar sobre sesiones de base de datos. Los archivos de perfil usan el disco privado y se consultan por medio del controlador autorizado.

## Dashboard privado

`DashboardController` entrega el contexto y la configuración de widgets en la primera respuesta. Inertia solicita después los registros visibles. El frontend carga el listado y el calendario en un segmento separado. La búsqueda limita los resultados por catálogo y responde solo dentro del contexto activo.

`AlcanceOrganizacion` aplica el mismo alcance al dashboard, al buscador, a los catálogos y al CSV. Los administradores empresariales ven toda su empresa. Para integrantes, el cargo determina el departamento, su planta y su sede. Los integrantes sin cargo pueden consultar los datos institucionales y los widgets generales. El permiso de aprobación puede habilitarse en un cargo. Las preferencias de widgets pertenecen a la membresía. Un cambio de empresa conserva las preferencias de cada contexto.

Los indicadores consultan los catálogos visibles. La actividad, las notificaciones y las alertas aprovechan el resultado de exportaciones de la cuenta. Los CSV guardan el alcance aplicado al generarse. Una asignación más restrictiva impide descargar archivos históricos con otro alcance. Los módulos sin fuente operativa muestran su estado. La demostración usa registros ficticios en una empresa identificada explícitamente.

## Auditoría empresarial

`RegistroAuditoria` es el punto de escritura compartido. El módulo entrega un `ContextoAuditoria` construido en el servidor, una acción, un identificador estable y, cuando aplican, los estados anterior y posterior. Para cambios críticos se llama dentro de la misma transacción y conexión que la operación de negocio. Las exportaciones de organización conservan la correlación del HTTP en la cola. Los eventos de descarga acreditan que el servidor autorizó la entrega del archivo.

La lista explícita de campos de `config/auditoria.php` se aplica por entidad con validación de tipos. El motivo es un código estructurado. El contexto técnico solo incluye el origen y, para web, el nombre de la ruta. Para incorporar un módulo, añade los valores mínimos permitidos y usa los tipos de acción del servicio. Los tipos de aprobación y eliminación están disponibles para los flujos que los ejecuten.

Cada empresa lleva una secuencia de eventos con HMAC-SHA256, una cabecera firmada y puntos de control encadenados. SQLite y PostgreSQL bloquean la modificación ordinaria de eventos y de puntos de control. La retención retira únicamente el prefijo vencido después de verificar y firmar el punto de control. La política nueva se aplica a eventos nuevos. Por tanto, un evento anterior con plazo más largo puede aplazar la retirada de los eventos posteriores. La verificación serializa escrituras de auditoría de esa empresa mientras recorre la cadena.

La clave se conserva fuera de la base y se mantiene estable para verificar registros históricos. La cadena detecta cambios en los datos firmados cuando la clave permanece protegida. Para detectar una sustitución completa por una copia histórica, conserva el sello de cabecera fuera de la base en los controles operativos del despliegue.


## Repositorio documental

`HistorialDocumental` registra una instantánea en `documentos_versiones` por empresa, nodo y número. La versión actual del nodo es la base obligatoria de edición, traslado y publicación de archivos. El repositorio la coteja dentro del bloqueo de empresa y condiciona el incremento en la base de datos. La revisión, sus metadatos y la auditoría se confirman juntas. Cada copia inicia un historial independiente; mover o renombrar una carpeta registra el cambio de ruta en sus archivos descendientes.

Las versiones referencian contenidos inmutables. La restauración valida la huella física de la versión origen y vuelve a apuntar a sus bytes con un número nuevo. Los permisos y vínculos siguen asociados al UUID, no a una versión. Rige el acceso actual al archivo y se ocultan los nombres de carpetas históricas sin acceso. La purga comprueba tanto los nodos como los historiales restantes antes de liberar un contenido. Los avisos del explorador y del dashboard se calculan desde el control actual y la fecha de la última versión.

`App/Modules/Documentos` mantiene un árbol por empresa con UUID estables. Los nombres y la jerarquía pertenecen al catálogo relacional. El almacenamiento recibe el identificador de empresa y el UUID de contenido para resolver los archivos gestionados. Sus claves nunca se forman con nombres o rutas del usuario. Las claves foráneas compuestas restringen padres, contenidos, membresías y vínculos a la misma empresa.

`AccesoDocumental` resuelve el permiso explícito más cercano y descarta recursos dentro de ramas eliminadas. Las lecturas, los resultados de búsqueda, los favoritos y los recientes pasan por ese mismo control. Solo los administradores pueden cambiar ubicaciones y permisos. `RepositorioDocumental` valida el contexto del actor y serializa escrituras por empresa. Los cambios del catálogo y sus eventos se registran dentro de la transacción. Una carga fallida compensa los archivos recién escritos y la purga retira los contenidos huérfanos después de confirmar la transacción.

`AlmacenDocumental` desacopla el catálogo de los proveedores. El enrutador resuelve el proveedor principal de la empresa y aplica local como valor predeterminado. Los archivos se sirven por rutas autenticadas y las lecturas remotas verifican tamaño y huella antes de entregar contenido. Una huella SHA-256 permite reutilizar contenido dentro de la misma empresa. `vincular` y `desvincular` registran referencias por empresa, módulo y recurso sin duplicar bytes. El módulo llamante comprueba primero la política de su propio recurso. Para entregar el documento se vuelve a comprobar la política del repositorio.

Cada proveedor implementa operaciones sobre bytes y un listado paginado. Dropbox mantiene un cursor de cambios; S3 y MinIO usan listados de prefijo y reutilizan la revisión del inventario para verificar solo los objetos que cambiaron. Los avisos del proveedor disparan verificaciones en cola. Los procesos de sincronización guardan el avance confirmado y serializan sus escrituras con los cambios documentales de la empresa. El historial distingue los hallazgos externos y registra la cuenta externa de Dropbox cuando los metadatos proporcionan un identificador ajeno a la cuenta corporativa. Los demás hallazgos registran explícitamente la identidad como no disponible. La importación explícita crea un documento validado y registra el usuario del ERP que ejecutó esa acción.

Las conexiones guardan secretos cifrados por empresa. El flujo OAuth de Dropbox vincula estado y PKCE a la sesión del administrador y conserva una autorización corporativa por empresa. La migración comprueba copia, tamaño y SHA-256 con el proveedor de origen todavía activo. El cambio del proveedor principal se realiza al final. Consulta la [guía de proveedores documentales](docs/ALMACENAMIENTO_DOCUMENTAL.md) para límites operativos, respaldo y verificación.

## P01 — Roles operativos por módulo

`PermisosModulo` define los roles lector, operador, supervisor y auditor. La política `EmpresaPolicy::operarModulo` verifica membresía vigente, módulo habilitado y acción. Los integrantes requieren un departamento asignado mediante cargo y el identificador del departamento del recurso debe proceder de la base de datos, no de la solicitud. Para consultas de listas se debe filtrar primero por empresa y departamento. Los administradores empresariales pueden operar en toda su empresa; los administradores de plataforma no reciben acceso implícito. Los roles de módulo no sustituyen la administración de la organización ni los permisos documentales existentes. Las fases operativas deberán aplicar esta política en cada caso de uso, exportación y trabajo de cola; todavía no existen sus endpoints.

## P02 — Integridad y seguridad del repositorio documental

El enrutador verifica tamaño y SHA-256 en una copia temporal antes de entregar el archivo, incluso con proveedor local. Se verifica también la persistencia de nuevas cargas y la deduplicación antes de publicar metadatos. Las revisiones se protegen contra actualizaciones SQL ordinarias sin impedir la purga autorizada. Los eventos documentales incluyen número de versión, huella, estados y resultado; las rutas de movimiento usan UUID de carpetas para minimizar información sensible.

El contrato `AnalizadorDocumental` permite reemplazar ClamAV sin alterar el repositorio. El programador procesa lotes de pendientes con reintento persistente, no utiliza un shell y solo registra veredictos definitivos mediante el servicio existente. El hash se valida antes y después del análisis. La configuración, el alcance de contenidos históricos y los requisitos del despliegue se describen en [ALMACENAMIENTO_DOCUMENTAL.md](docs/ALMACENAMIENTO_DOCUMENTAL.md).

## P03 — Comunicaciones y aprobaciones

La comunicación empresarial se organiza en conversaciones con membresía explícita. Los canales por sede o departamento capturan destinatarios activos al crearse y vuelven a comprobar el alcance actual en cada consulta. Los mensajes conservan un identificador de reintento y cursor de lectura; adjuntos son vínculos documentales, no copias ni concesiones de ACL. Los anuncios mantienen destinatarios y confirmaciones individuales.

El motor de aprobaciones fija la versión de plantilla, revisores ordenados y documento/versión opcional al crear una solicitud. Las decisiones requieren asignación vigente, orden de paso y segregación respecto al solicitante. Una solicitud vencida se cierra por el programador. Una aprobación de flujo no modifica automáticamente la versión documental ni sustituye las reglas de publicación.

Los cambios críticos, la auditoría y la salida de eventos se confirman en la misma transacción. El programador procesa la outbox con clave única por destinatario/evento, y la bandeja vuelve a comprobar los permisos actuales. El cliente recupera mensajes persistentes por cursor y refresca las bandejas mediante HTTP; el transporte Reverb requiere una instalación y validación adicional.

## Administración, compras e inventario

P04 conserva las relaciones organizativas de P01 y los roles de módulo. `AmbitoOperativo` vuelve a comprobar membresía dentro de la transacción y serializa escrituras de la empresa, incluidas las operaciones de auditoría; claves foráneas compuestas impiden referencias cruzadas. Catálogos, solicitudes y kardex tienen responsabilidades separadas. `Inventario` es la frontera de escrituras para los futuros módulos, usa milésimas enteras y registra movimientos compensatorios en lugar de editar saldos históricos. Los documentos de soporte usan la política ACL P02 y no conceden permisos por enlace.

## P05 — Talento Humano

El módulo usa los cargos y membresías P01, y serializa escrituras por empresa. Las asignaciones y bajas conservan historial; una baja con cuenta revoca la membresía. Las jornadas se normalizan a UTC y la disponibilidad se deriva del turno y ausencias aprobadas, no de una bandera independiente. Las formaciones son registros históricos de competencias. `Disponibilidad` expone un contrato mínimo para módulos operativos y no entrega motivos ni documentos. Los expedientes añaden la política TH a la ACL del repositorio documental P02; se impide reubicar/copiar archivos clasificados y enlazarlos a otros dominios. Véase docs/TALENTO-HUMANO.md.

## Contrato de Calidad (P07)

Calidad usa el ámbito empresarial operativo y autorización sobre todos los almacenes de un lote. Las disposiciones se realizan exclusivamente mediante el contrato de Inventarios, dentro de la transacción de empresa; nunca se cambian cantidades al liberar/rechazar. Evidencia versionada usa Documentos y el outbox de Comunicaciones conserva notificaciones que revalidan autorización.
