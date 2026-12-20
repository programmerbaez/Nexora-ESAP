# Proveedores de almacenamiento documental

En **Documentos → Administrar almacenamiento**, selecciona tu empresa activa. La administración requiere una cuenta verificada con membresía de administrador empresarial. Confirma la contraseña cuando el ERP la solicite. Solo se almacenan en el navegador los datos de presentación del proveedor y su historial. Las claves de objetos y el token de renovación de Dropbox se guardan cifrados mediante la clave de Laravel. Conserva `APP_KEY` en el respaldo protegido de la instalación.

Cada proveedor aísla los bytes en `empresas/ID_EMPRESA/documentos/blobs/`. El catálogo mantiene nombres, jerarquía, permisos, vínculos, cuarentena y auditoría de las cuentas del ERP. La cuota se aplica al catálogo, incluida la papelera.

| Proveedor | Configuración | Detección de cambios |
| --- | --- | --- |
| Local | Disco privado de Laravel, activo inicialmente. | Administrado por el ERP. |
| Dropbox | Cuenta corporativa mediante OAuth con renovación y carpeta de aplicación. | Cursor de Dropbox y webhook firmado. |
| Amazon S3 | Bucket de propósito general, región y claves de acceso. | Inventario de objetos paginado y aviso opcional reenviado desde AWS. |
| MinIO | Bucket, región, claves y endpoint S3 de la instalación. | Inventario de objetos paginado y webhook opcional de MinIO. |

## Dropbox corporativo

1. Crea una aplicación de Dropbox con acceso **App Folder**. Autoriza los ámbitos `files.metadata.read`, `files.content.read` y `files.content.write`.
2. Define `DOCUMENTOS_DROPBOX_CLAVE` y `DOCUMENTOS_DROPBOX_SECRETO` fuera del repositorio. Configura `APP_URL` con la URL pública HTTPS del ERP. Registra en Dropbox la URL de retorno de cada empresa autorizada, con la forma `/empresas/ID_EMPRESA/documentos/almacenamiento/dropbox/regreso` bajo la URL pública del ERP.
3. En el panel, pulsa **Conectar Dropbox corporativo** e inicia sesión en Dropbox con la cuenta corporativa asignada a esa empresa. El consentimiento utiliza PKCE y acceso sin sesión activa para la cola. Tras verificar listado, escritura, lectura y borrado, el ERP guarda la conexión.
4. Registra `/integraciones/dropbox/webhook` en Dropbox. El ERP responde al reto y comprueba la firma HMAC antes de encolar la consulta de cambios. El cursor también se consulta periódicamente.
5. Usa **Renovar autorización de Dropbox** con la misma cuenta si revocas el acceso en Dropbox. Para desconectar desde el ERP, primero migra a otro proveedor. El ERP revoca la concesión de Dropbox y conserva los archivos remotos.

La cuenta corporativa solo identifica qué conexión debe sincronizarse. Los empleados usan sus cuentas del ERP, sin recibir credenciales de Dropbox. Cuando Dropbox aporta una cuenta distinta en los metadatos de modificación, el ERP registra ese identificador como cuenta externa. Si falta el identificador o coincide con la cuenta corporativa, el cambio indica **Identidad externa no disponible**. El límite del adaptador Dropbox es 150 MB por archivo. El límite efectivo de cada carga también depende del ERP y de PHP. [Guía OAuth de Dropbox](https://docs.dropboxapi.com/dropbox-api/docs/oauth), [detección de cambios](https://docs.dropboxapi.com/dropbox-api/docs/detecting-changes), [webhooks](https://docs.dropboxapi.com/dropbox-api/docs/webhooks), [API HTTP](https://www.dropbox.com/developers/documentation/http/documentation).

## Amazon S3 y MinIO

Concede a una credencial por empresa permisos para listar su prefijo y leer, guardar y borrar objetos dentro de él. Mantén el bucket privado. El panel solicita nombre del bucket, región, clave de acceso y clave secreta. La validación escribe un objeto temporal, lo lee verificando su huella y lo elimina. Para rotar credenciales, conecta de nuevo el mismo bucket y región. Al desconectar se elimina la configuración del ERP. Retira la credencial en IAM o MinIO cuando ya no la necesites.

Para MinIO, configura `DOCUMENTOS_MINIO_ENDPOINT` con el endpoint del servidor S3 administrado para la instalación. Usa HTTPS para producción y conserva el mismo endpoint mientras haya empresas conectadas. El adaptador usa acceso por ruta y las operaciones compatibles con ambos servidores. [API S3 en el SDK oficial de AWS](https://docs.aws.amazon.com/aws-sdk-php/v3/api/api-s3-2006-03-01.html), [compatibilidad S3 de MinIO](https://docs.min.io/aistor/developers/s3-api-compatibility/).

Los avisos de objetos son opcionales. Configura `DOCUMENTOS_OBJETOS_WEBHOOK_TOKEN` con un secreto aleatorio de al menos 32 caracteres y envía eventos a `/integraciones/objetos/PROVEEDOR/ID_EMPRESA/webhook`, con `s3` o `minio` como proveedor y el encabezado `Authorization: Bearer …`. En MinIO registra el destino Webhook y el prefijo de la empresa. En AWS configura las notificaciones de creación y retirada para ese prefijo y usa una función Lambda que reenvíe por HTTPS el objeto con `Records` y el encabezado de autorización. El ERP comprueba bucket y prefijo y consulta el proveedor en cola. [Eventos de S3](https://docs.aws.amazon.com/AmazonS3/latest/userguide/EventNotifications.html), [formato del evento](https://docs.aws.amazon.com/AmazonS3/latest/userguide/notification-content-structure.html), [destinos webhook de MinIO](https://docs.min.io/aistor/reference/aistor-server/settings/notifications/webhook-service/).

## Sincronización y reconciliación

Mantén un trabajador de cola y el programador Laravel en ejecución. El instalador local los inicia con el servidor cuando usa cola SQLite. Compose incluye los servicios de cola y programador. En instalaciones manuales ejecuta `php artisan schedule:work` o invoca `php artisan schedule:run` cada minuto con el programador del sistema. Usa una cola asíncrona para recibir webhooks en producción.

El programador revisa los escaneos cada minuto. Un ciclo completo se vuelve a iniciar a los cinco minutos. Los avisos y la acción **Sincronizar** pueden adelantarlo. Dropbox reanuda su cursor. S3 y MinIO reanudan páginas de un inventario completo y comprueban contenido si cambió la revisión del objeto. Los errores transitorios aplazan el trabajo con espera creciente; los límites de Dropbox respetan `Retry-After`. El historial muestra el resultado sin guardar credenciales ni cuerpos de respuesta.

- **Archivo externo**. Un administrador puede importarlo a la raíz usando un nombre válido. Se aplican permisos, cuota, tipos permitidos, deduplicación y la configuración de cuarentena. Se registra en auditoría quién lo importó.
- **Revisión externa con contenido verificado**. Cambió la revisión remota de un archivo gestionado y sus bytes siguen coincidiendo con la huella del catálogo.
- **Contenido ausente**. Puedes restaurarlo desde otro proveedor conectado si conserva una copia con el tamaño y la huella del catálogo.
- **Conflicto de contenido**. El ERP bloquea la entrega cuando el contenido remoto difiere. Puedes importar esa versión como un documento nuevo. Para recuperar el original, aparta en el proveedor la copia alterada, sincroniza y restaura el archivo ausente desde una copia verificada.

## Migración

Conecta el destino y pulsa **Migrar a…**. La cola vuelve a comprobar los permisos del solicitante. La operación serializa los cambios de la empresa, verifica tamaño y SHA-256 de cada copia y cambia el proveedor principal al finalizar. Un destino con bytes diferentes detiene la migración. Si una solicitud se interrumpe, conserva el origen activo y la siguiente solicitud puede reutilizar las copias válidas que ya estén en el destino. Conserva la copia de origen hasta que termine tu período de validación y respaldo.

Usa una ventana de mantenimiento y el comando siguiente cuando la copia pueda superar el tiempo de la cola. Mientras dura la migración, las operaciones documentales que requieren el bloqueo de la empresa esperan. Mantén los cambios externos del origen y el destino en pausa durante la ventana.

```sh
php artisan nexora:documentos-migrar ID_EMPRESA ID_ADMINISTRADOR PROVEEDOR
```

## Verificación

| Proveedor | Cobertura verificada | Conexión externa |
| --- | --- | --- |
| Local | Disco temporal de Laravel, migración, descarga y restauración de contenidos. | Local. |
| Dropbox | HTTP simulado para autorización, estado, PKCE, renovación, revocación, webhook, cursor y límites. | Pendiente con cuenta real. |
| Amazon S3 | SDK oficial con respuestas simuladas para escritura condicional, lectura, listado paginado y borrado. Avisos, migración y reconciliación en pruebas controladas. | Pendiente con bucket real. |
| MinIO | SDK oficial con respuestas simuladas y URL de acceso por ruta. Aviso Bearer verificado con solicitudes controladas. | Pendiente con instancia real. |

## P02: seguridad de contenido y análisis opcional

Cada carga, incluso si reutiliza bytes existentes, verifica tamaño y SHA-256 antes de publicar el nodo. Las descargas locales y remotas se entregan desde una copia temporal verificada; no se exponen rutas físicas ni enlaces directos al proveedor. Una alteración produce 409 y un evento de error con versión y huella. Los rechazos de archivos en cuarentena devuelven 423 y quedan registrados para integrantes con acceso vigente al recurso, sin registrar identificadores arbitrarios de empresas ajenas.

Para activar el análisis automático, instala ClamAV y mantén las firmas actualizadas con FreshClam **en el equipo que ejecuta el programador de Laravel**. El binario es externo e independiente de Composer. Configura:

```dotenv
DOCUMENTOS_ESCANEO_AUTOMATICO=true
DOCUMENTOS_CLAMSCAN=clamscan
DOCUMENTOS_ESCANEO_TIMEOUT=60
```

Si el binario no está en PATH, indica su ruta absoluta propia de la instalación. El programador analiza hasta 10 contenidos por minuto sin superponer sus ejecuciones programadas. También se puede ejecutar manualmente:

```sh
php artisan nexora:documentos-escanear ID_EMPRESA --limite=10
```

Omitir ID_EMPRESA revisa pendientes de todas las empresas. El límite máximo es 50. La copia temporal de cada análisis se verifica contra el catálogo y se retira al finalizar. Se invoca el ejecutable sin shell ni nombres aportados por usuarios. Solo los códigos 0 (limpio) y 1 (rechazado) hacen avanzar el estado tras comprobar nuevamente la huella. Errores, tiempos agotados, contenido alterado o inaccesible mantienen la cuarentena, registran el resultado mínimo y aplazan el reintento cinco minutos. Se solicitan alertas de límites superados y de contenido cifrado. Consulta [ClamAV](https://docs.clamav.net/manual/Usage/Scanning.html) para instalar y administrar el motor y sus firmas.

La configuración por defecto no exige ClamAV; conserva el funcionamiento offline anterior. Activar el análisis exige un motor operativo; los nuevos contenidos únicos quedan en cuarentena aunque DOCUMENTOS_CUARENTENA sea false. **Los contenidos históricos marcados como limpios no se reclasifican automáticamente**, ni los duplicados de ellos se vuelven a escanear: planifica un análisis de la colección histórica antes de confiar en ese estado. El dictamen manual de consola sigue reservado a operadores de confianza. El estado limpio no garantiza ausencia de malware. No se conectó un ClamAV real en esta entrega; se comprueba el flujo mediante un analizador simulado.

Las versiones no admiten UPDATE ordinario en SQLite y PostgreSQL; la purga autorizada conserva el comportamiento previo. Se mantiene la restauración como una nueva versión con el control vigente. Una carga nueva sin control explícito vuelve a borrador cuando sustituye una versión aprobada/vigente. Las publicaciones requieren bytes limpios y verificados. La aprobación formal con múltiples participantes corresponde a P03.

La bitácora conserva versión, SHA-256, estado, resultado y, en traslados, la jerarquía de carpetas por UUID. Los nombres y rutas legibles permanecen en el historial sujeto a permisos, mientras que auditoría conserva identificadores mínimos aun después de purgar. No se almacenan bytes ni nombres de archivos en la cadena. Para descarga no se generan URLs bearer: se mantienen las rutas autenticadas del ERP y se comprueba el acceso actual en cada solicitud.
