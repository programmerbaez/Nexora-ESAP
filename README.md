# Nexora ERP

Base de un ERP para empresas industriales alimenticias colombianas. Esta etapa incluye un monolito modular, una portada en español y la infraestructura de arranque. Los directorios de los módulos empresariales están reservados para etapas posteriores.

## Distribución por ZIP

Genera un archivo de código fuente desde un commit verificado. Extrae el ZIP completo en un directorio con permisos de escritura.

```sh
git archive --format=zip --prefix=Nexora-ERP/ --output=Nexora-ERP.zip HEAD
```

El ZIP incluye ambos archivos de bloqueo y los scripts de Windows, macOS y Linux. Cada equipo descarga sus propios paquetes PHP y Node.js durante la instalación. Para la primera instalación necesitas acceso a los registros de Composer y npm o a una caché con los paquetes requeridos.

## Arranque local con SQLite

Instala PHP CLI 8.3 o posterior de la serie 8, Composer 2 y Node.js 22.12 o posterior con npm. Agrega los tres al `PATH`. PHP necesita `pdo_sqlite`, `mbstring` y las extensiones de Laravel y del archivo de bloqueo. Usa `php --ini` para localizar el archivo de configuración de la CLI si el diagnóstico indica extensiones faltantes.

En macOS y Linux, desde la carpeta extraída:

```sh
sh install.sh
sh doctor.sh
sh start.sh
sh stop.sh
```

En Windows, desde PowerShell en la carpeta extraída:

```powershell
.\install.ps1
.\doctor.ps1
.\start.ps1
.\stop.ps1
```

Abre [Nexora ERP](http://127.0.0.1:8000). Si el puerto está ocupado, agrega `--port 8010` a `start` y a `doctor`. El servidor escucha en la interfaz local. El proceso HTTP y el trabajador de cola SQLite siguen activos al cerrar la terminal. Ejecuta `stop` antes de instalar de nuevo o cambiar de puerto. El registro del supervisor está en `storage/logs/nexora-servicios.log`.

El instalador interactivo ofrece crear el primer administrador después de preparar la aplicación. El instalador copia `.env.example` cuando falta `.env` y genera una clave cuando `APP_KEY` está vacía o ausente. Crea `database/database.sqlite` si hace falta, aplica las migraciones pendientes y ejecuta el seeder de demostración, actualmente sin datos empresariales. Si configuraste otro archivo SQLite, debes crearlo y migrarlo de forma explícita. Los scripts respetan la clave y los datos existentes. La demostración usa almacenamiento local y SQLite para la cola, la caché y las sesiones.

`doctor` comprueba versiones, extensiones, archivos de bloqueo, dependencias, clave, configuración efectiva de Laravel, permisos, conexión SQLite, esquema, migraciones y compilación frontend. Con Nexora detenido comprueba el puerto. Con Nexora iniciado también comprueba `/` y `/up`. Si un cierre abrupto interrumpe una operación y deja `storage/framework/nexora-operacion`, comprueba que la operación haya terminado antes de retirar el directorio vacío y reintentar.

Para desarrollo con recarga de Vite, ejecuta manualmente `php artisan serve` y `npm run dev` en terminales distintas.

## Despliegue con Docker Compose

Usa Docker con el complemento Compose v2. Crea un archivo local `.env.compose` con `NEXORA_APP_KEY` y `NEXORA_DB_PASSWORD`. Conserva ambos valores al actualizar. Genera la clave de Laravel con `php -r "echo 'base64:'.base64_encode(random_bytes(32)), PHP_EOL;"` y usa una contraseña aleatoria independiente para PostgreSQL. Si usas un puerto distinto de 8080, configura también `NEXORA_PORT` y `NEXORA_APP_URL`. Para exponerlo mediante HTTPS, configura la URL pública y un proxy inverso.

```sh
docker compose --env-file .env.compose config --quiet
docker compose --env-file .env.compose build web
docker compose --env-file .env.compose up -d --wait
docker compose --env-file .env.compose ps -a
```

Abre [Nexora ERP en Docker](http://127.0.0.1:8080). Compose ejecuta las migraciones de PostgreSQL antes de habilitar Apache y el trabajador de Redis. PostgreSQL y Redis se comunican por la red interna de Compose. Los datos de ambos servicios y los archivos de la aplicación residen en volúmenes. Usa `docker compose --env-file .env.compose stop` para detener los servicios y conservar los volúmenes. Consulta fallos de inicio con `docker compose --env-file .env.compose logs migraciones web cola`.

## Configuración de PostgreSQL

En el entorno de despliegue establece `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` con la URL HTTPS y una `APP_KEY` persistente. Configura `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` y el modo TLS que corresponda al servidor mediante `DB_SSLMODE`. Si `DB_URL` está definida, Laravel toma de ella los parámetros de conexión.

Instala las dependencias PHP con `composer install --no-dev --optimize-autoloader`, compila los recursos con `npm ci` y `npm run build`, y ejecuta `php artisan migrate --force` con la conexión al entorno previsto. Sirve exclusivamente `public/` desde el servidor web.

## Portal institucional

La ruta `/` sirve la portada pública. Edita los textos, las secciones y los estados del catálogo en [config/portal.php](config/portal.php). La versión del pie se puede configurar mediante `NEXORA_VERSION`. Configura `APP_URL` con la dirección pública de la instalación para que coincidan los metadatos canónicos y de redes sociales.

Las rutas informativas incluyen `/soluciones`, `/modulos`, `/industrias`, `/acerca-de`, `/documentacion`, `/privacidad` y `/terminos-de-uso`. La demostración del dashboard contiene datos ficticios. `/dashboard` exige una sesión autenticada y correo verificado. El responsable del despliegue puede ajustar la información de privacidad y términos a su instalación. Consulta [la procedencia de la imagen](docs/RECURSOS-PORTAL.md).

Usa `npm run test:portal` con Nexora en ejecución para comprobar la navegación y la accesibilidad básica del portal en Chromium. La prueba usa las mismas variables y el mismo navegador instalado que la prueba del sistema de diseño.

## Cuentas y autenticación

La portada permanece pública. Las cuentas se crean desde **Mi cuenta → Seguridad y sesiones** por un administrador con correo verificado y confirmación reciente de contraseña. El invitado recibe un enlace de un solo uso para definir su contraseña. Luego inicia sesión y verifica su correo. El administrador de plataforma gestiona invitaciones de la instalación. Los administradores empresariales asignan a sus organizaciones las cuentas ya verificadas.

Si el instalador se ejecutó en modo no interactivo, se omitió el asistente o el despliegue usa Compose, crea el primer administrador después de las migraciones:

```sh
php artisan nexora:administrador
```

Con Docker Compose, ejecuta `docker compose --env-file .env.compose exec web php artisan nexora:administrador` después de iniciar los servicios. El asistente solicita nombre, correo y contraseña oculta. La contraseña debe tener al menos 12 caracteres y hasta 72 bytes. El comando conserva un administrador existente.

Configura el transporte de correo antes de invitar usuarios o recuperar contraseñas. Usa `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT` y el remitente autorizado mediante `MAIL_FROM_ADDRESS`. Configura el esquema y las credenciales que requiera el proveedor fuera del repositorio. En Compose configura esas variables en el archivo privado `.env.compose`. El transporte `log` es para desarrollo local y registra enlaces de acceso temporales. Mantén privados los registros. En producción usa HTTPS, `APP_URL` con la URL HTTPS y `SESSION_SECURE_COOKIE=true`.

Para gestionar y revocar sesiones, conserva `SESSION_DRIVER=database`. Cambiar la contraseña revoca las otras sesiones. Los códigos de recuperación del segundo factor se muestran en Seguridad y se deben conservar fuera del dispositivo principal. La fotografía de perfil se almacena en el disco privado de la instalación y se entrega solo a la cuenta titular.

`npm run test:cuenta` prueba el acceso en Chromium con una cuenta verificada de un entorno descartable. Configura `NEXORA_PRUEBAS_CORREO` y `NEXORA_PRUEBAS_CLAVE` fuera del repositorio. La prueba abre dos sesiones, configura y desactiva el segundo factor y revoca una sesión. Usa las mismas variables de navegador y URL que la prueba del portal.

## Núcleo multiempresa

Desde **Dashboard → Empresas** selecciona una de tus membresías activas. El administrador de plataforma puede abrir **Incorporar empresa** y completar los seis pasos. Designa un administrador empresarial con cuenta verificada. El alta guarda la estructura y la configuración en una transacción. Los módulos elegidos y la retención documental son configuración inicial para los módulos correspondientes.

En la organización, los administradores pueden registrar y actualizar sedes, plantas, departamentos, centros de costos y cargos, cargar el logotipo privado y asignar o revocar membresías. Cada empresa conserva al menos un administrador activo. Los integrantes pueden consultar la estructura. El CSV se genera en la cola y se descarga desde el mismo contexto. Usa **Actualizar lista** para comprobar su estado y mantén el trabajador activo si usas una cola asincrónica.

Para cargar una empresa ficticia en una instalación local y asociarla a un administrador verificado, ejecuta:

```sh
php artisan nexora:empresa-demo
```

`php artisan db:seed --class=EmpresaAlimentariaSeeder` carga la empresa ficticia. `php artisan db:seed --class=OrganizacionAlimentariaSeeder` agrega cargos y centros de costos y prepara la empresa si aún hace falta. Los seeders dejan la asignación de membresías al operador.

`npm run test:empresas` verifica el asistente, la selección y una exportación en un entorno descartable con el trabajador de cola en marcha. Usa una cuenta de plataforma verificada, configurada con las mismas variables de la prueba de cuenta.

## Dashboard empresarial

Entra a `/dashboard` con una cuenta verificada y selecciona empresa y sede. **Personalizar** guarda el orden y la visibilidad de los widgets por membresía. El buscador consulta el catálogo que permite el contexto activo. El centro de notificaciones muestra avisos recientes de exportaciones. La mensajería y los widgets sin fuente operativa indican su estado.

Desde **Empresas → Membresías empresariales** asigna un cargo para delimitar los datos al departamento de un integrante. El catálogo de cargos permite habilitar el widget de solicitudes por aprobar para ese cargo. En el entorno local, `php artisan nexora:empresa-demo` carga también el calendario y las bandejas ficticias del dashboard. La interfaz identifica esta modalidad y los seeders reutilizan una cuenta existente.

`npm run test:dashboard` verifica la navegación, la búsqueda, las bandejas, el guardado de preferencias y el teclado en móvil. Usa una cuenta verificada con membresía de administración en la empresa ficticia y las mismas variables de navegador que `test:cuenta`.

## Repositorio documental

Desde **Dashboard → Documentos**, elige la empresa activa y abre su explorador. Puedes seleccionar varios archivos, arrastrarlos al área de carga o importar una carpeta manteniendo su jerarquía. El selector de carpetas del navegador importa los archivos y sus directorios. Para conservar también las carpetas vacías, arrastra la carpeta desde un navegador compatible con la lectura de directorios.

Los administradores empresariales crean carpetas en la raíz, comparten internamente y controlan los movimientos, las copias, la purga y la cuota. Los demás integrantes ven los elementos concedidos en **Compartidos**. La edición permite cargar en las carpetas autorizadas y renombrar, etiquetar, describir o enviar archivos a la papelera. El permiso explícito más cercano prevalece sobre el heredado. Una copia conserva los metadatos y hereda los permisos del destino. La papelera conserva el espacio ocupado hasta que se purga la última referencia al contenido. Si un módulo aún mantiene un vínculo, el administrador debe gestionarlo en ese módulo antes de purgar el documento.

El almacenamiento predeterminado usa el disco privado `documentos`. La cuota inicial es 1 GiB por empresa y el límite de aplicación es 20 MiB por archivo. Configura `DOCUMENTOS_CUOTA_BYTES`, `DOCUMENTOS_MAXIMO_KB` y los límites `upload_max_filesize`, `post_max_size` y `max_file_uploads` de PHP según el despliegue. La interfaz aplica el menor límite efectivo y divide importaciones grandes en lotes. Cada lote se confirma por separado. Si un lote falla, los anteriores se conservan. La vista previa integrada admite texto e imágenes PNG, JPEG y WebP. El PDF y los formatos ofimáticos se descargan como adjuntos.

Con `DOCUMENTOS_CUARENTENA=true`, los contenidos nuevos quedan bloqueados hasta recibir un dictamen. El operador autorizado del servidor revisa los archivos con su herramienta de análisis y registra el resultado con el SHA-256 del contenido examinado. Cuando el proveedor es local, los contenidos se guardan en `storage/app/private/documentos/empresas/ID_EMPRESA/documentos/blobs/UUID_CONTENIDO`.

```sh
php artisan nexora:documentos-seguridad ID_EMPRESA
php artisan nexora:documentos-seguridad ID_EMPRESA UUID_CONTENIDO --veredicto=limpio --sha256=HUELLA
php artisan nexora:documentos-seguridad ID_EMPRESA UUID_CONTENIDO --veredicto=rechazado --sha256=HUELLA
```

En **Documentos → Administrar almacenamiento**, un administrador empresarial puede validar y conectar un proveedor, solicitar una migración o revisar cambios externos. La configuración de conexiones y las acciones administrativas requieren confirmar la contraseña. Los integrantes siguen accediendo a través de su cuenta del ERP y de los permisos documentales. Consulta la [guía de proveedores documentales](docs/ALMACENAMIENTO_DOCUMENTAL.md) para configurar credenciales, notificaciones y procesos de fondo.

### Versiones y control documental

Aplica `php artisan migrate` antes de servir la aplicación actualizada. Cada archivo existente recibe una versión 1 con su creador original, su última fecha registrada y su ruta al migrar. No se reconstruyen ediciones anteriores. Respalda la base y los contenidos antes de revertir la migración: la reversión elimina el historial y los datos de control.

En **Documentos → Historial** puedes consultar autores, fechas, cambios, nombres, rutas y huellas SHA-256. **Comparar versiones** muestra diferencias de metadatos y, para texto plano o CSV en UTF-8 de hasta 256 KiB por versión, el tramo de líneas que cambió. Para otros formatos se comparan las huellas.

- **Subir revisión** conserva el UUID y el nombre del documento. El contenido debe ser compatible con la extensión actual. Si alguien guardó antes, vuelve a abrir el historial y compara los cambios antes de repetir la operación.
- **Restaurar contenido** verifica el SHA-256 y crea una versión nueva sin revertir el nombre, la ubicación, los permisos, los vínculos ni el control vigente. No admite contenido rechazado o en cuarentena.
- **Editar control** permite definir código, vigencia, responsable, aprobadores, referencias de texto y calendario. Los estados se configuran en `config/documentos.php`, clave `estados`; el primero es el inicial. Los aprobadores son asignaciones, no permisos de acceso ni firmas electrónicas.
- Con un periodo en días, **Registrar revisión** fija el siguiente control a partir del día de registro. Si al configurar el periodo dejas vacía la próxima fecha, se calcula del mismo modo.

El explorador y la bandeja de notificaciones del dashboard muestran avisos internos al consultar la página: actualizaciones de los últimos siete días, documentos en revisión, revisiones y vencimientos próximos (siete días) o atrasados. Solo se muestran archivos accesibles. No se envían correos. El historial ocupa cuota por contenido único; la papelera lo conserva y la purga es definitiva.

`npm run test:documentos` recorre el explorador, la comparación y la recuperación de versiones en una empresa ficticia descartable con las variables de navegador y cuenta de la prueba del dashboard.

## Auditoría empresarial

Abre **Auditoría** desde el dashboard o la organización con una membresía de administración activa. Filtra por usuario, fecha, departamento, recurso o acción. Selecciona el recurso en la tabla para navegar su historial por identificador. El CSV exporta hasta 10.000 eventos con los filtros aplicados. La vista interpreta las fechas en la zona horaria de la empresa y el CSV incluye horas UTC.

La política inicial conserva eventos durante 365 días. Configura el valor global mediante `AUDITORIA_RETENCION_DIAS` o cambia la política de una empresa en el panel (30 a 3650 días). Para verificar una empresa o aplicar su política desde una consola autorizada:

```sh
php artisan nexora:auditoria ID_EMPRESA
php artisan nexora:auditoria ID_EMPRESA --aplicar-retencion
```

Cada ejecución de retención retira hasta 1.000 eventos vencidos del comienzo de la cadena. Guarda una `AUDITORIA_CLAVE` estable fuera del repositorio para separar las firmas de auditoría de `APP_KEY`. Configúrala antes del primer evento de producción y conserva el mismo valor al actualizar o restaurar. El entorno local utiliza `APP_KEY` cuando falta una clave específica. En Compose, configura las variables de auditoría en `.env.compose`.

`npm run test:auditoria` prueba los filtros, el CSV, la integridad y la política de retención en un entorno descartable. Usa las mismas variables de navegador y cuenta que la prueba del dashboard ficticio.

## Sistema de diseño

Con `APP_ENV=local`, abre [la demostración de componentes](http://127.0.0.1:8000/desarrollo/componentes) desde el enlace **Sistema de diseño**. Allí puedes probar los temas, la navegación, los formularios, los estados, las notificaciones y la tabla interactiva.

Para repetir las comprobaciones de teclado, accesibilidad y tamaños de pantalla, compila con `npm run build`, inicia Nexora localmente y ejecuta:

```sh
npx playwright-core install chromium
npm run test:diseno
```

La prueba usa `http://127.0.0.1:8000` por defecto. Usa `NEXORA_PRUEBAS_URL` para indicar otra URL o `NEXORA_NAVEGADOR` para seleccionar un ejecutable Chromium instalado.

## Verificaciones esenciales

```sh
composer validate --strict
composer check-platform-reqs
composer test
php vendor/bin/pint --test
npm run types
npm run build
```

Para cambios de arranque, ejecuta `sh scripts/probar-instalacion.sh` desde una copia nueva del ZIP en macOS o Linux. La prueba reinstala, comprueba la conservación de datos y de la clave, verifica conflictos de puerto y prueba `/` y `/up`. Acepta un puerto alternativo como primer argumento. Los cambios de esquema requieren validar migraciones en SQLite y PostgreSQL.

Consulta [la arquitectura](ARCHITECTURE.md), [la hoja de ruta](ROADMAP.md), [el registro de cambios](CHANGELOG.md), [las reglas de seguridad](SECURITY.md) y [el seguimiento](docs/PROGRESS.md).

## Plan maestro y verificación continua

Consulta [el seguimiento por fases](docs/PLAN-MAESTRO.md). GitHub Actions ejecutará las verificaciones esenciales en Linux, Windows y macOS cuando el workflow se incorpore al repositorio. La matriz no sustituye las pruebas locales en Monterey Intel ni las pruebas de integración PostgreSQL.

## P01: permisos operativos

Ejecuta `php artisan migrate` antes de usar esta versión. En Organización → Membresías empresariales → Permisos por módulo, un administrador con contraseña confirmada recientemente puede asignar lector, operador, supervisor o auditor a un integrante. Los permisos se limitan a módulos habilitados y al departamento del cargo. Los integrantes existentes conservan su acceso al núcleo y a documentos, pero no reciben permisos operativos automáticamente. Los módulos pendientes no se presentan como operativos. La pantalla de inicio privada identifica el rol y ofrece acceso al asistente de incorporación a los administradores de plataforma autorizados.

### P02: integridad y análisis de documentos

La descarga y la carga verifican los bytes tanto en disco local como en proveedores remotos. Las versiones cuentan con protección SQL contra edición y la bitácora incluye versión, huella y resultado. El análisis opcional mediante ClamAV mantiene la cuarentena ante errores, y no necesita instalarse para el funcionamiento documental básico. Consulta [configuración, límites y pruebas](docs/ALMACENAMIENTO_DOCUMENTAL.md#p02-seguridad-de-contenido-y-análisis-opcional).

## P03: comunicaciones internas

Desde Dashboard → Comunicaciones se accede a mensajes directos, canales, comunicados, notificaciones y aprobaciones. La actualización HTTP automática funciona sin un servidor WebSocket. El programador ejecuta `php artisan nexora:comunicaciones-procesar` para procesar la outbox y vencimientos; también se puede invocar manualmente. Ver [guía de comunicaciones](docs/COMUNICACIONES.md).

## P04: Administración e inventario

Desde Dashboard → Administración e inventario se gestionan proveedores, unidades, artículos, almacenes, solicitudes y kardex. Se mantienen los catálogos organizativos existentes. Los módulos Administración, Compras e Inventarios se habilitan en la empresa y los permisos se asignan por membresía. Véase [guía operativa](docs/ADMINISTRACION.md).

## P05: Talento Humano

Accede a Talento Humano desde el dashboard de una empresa con el módulo habilitado. Consulta [operación y privacidad](docs/TALENTO-HUMANO.md) para alta, turnos, ausencias, formación y referencias documentales.

## Calidad (P07)

Consulta el módulo desde el dashboard de una empresa con Calidad habilitada. Configura las especificaciones y planes con valores aprobados por tus responsables. Consulta [el contrato de Calidad](docs/P07-calidad.md).
