# Arquitectura de Nexora ERP

Nexora ERP es un monolito modular de Laravel 12. Se despliega como una sola aplicación y usa una base relacional por instalación. Laravel resuelve las rutas HTTP y entrega las páginas mediante Inertia. React renderiza esas páginas con TypeScript, Tailwind CSS 4 y componentes locales de shadcn/ui.

| Ruta | Responsabilidad |
| --- | --- |
| `app/Core/` | Infraestructura transversal. Contiene el middleware Inertia y alojará el contexto de empresa cuando se implemente el acceso. |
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

El futuro aislamiento usará un esquema compartido con `empresa_id` obligatorio para datos empresariales. El servidor resolverá la empresa activa a partir de una membresía autenticada y verificada. Las operaciones sobre datos empresariales exigirán ese contexto y rechazarán el acceso si falta. Las claves de caché, rutas de archivos y cargas de trabajos de cola incluirán la empresa. Las restricciones de unicidad y las referencias entre registros deberán respetar el mismo límite. Antes de habilitar datos empresariales, agrega pruebas de acceso entre dos empresas vía HTTP, persistencia, colas y archivos según aplique.

Actualmente la base contiene únicamente tablas de infraestructura. La autenticación, las empresas y el control de acceso se incorporarán en la siguiente etapa. `/up` mide la disponibilidad del proceso HTTP. La portada usa una sesión y sirve para comprobar el arranque con la base configurada.

## Instalación y procesos

Los scripts de entrada de cada plataforma delegan en `scripts/nexora.mjs`. El instalador usa los archivos de bloqueo y delega la validación de configuración y persistencia a Laravel mediante `scripts/entorno.php`. Un supervisor local controla los procesos HTTP y de cola. El comando de parada se autentica contra el supervisor de la instalación y opera sobre sus procesos hijos.

Docker Compose utiliza una imagen de Apache y PHP compartida por la web, las migraciones y la cola. PostgreSQL almacena los datos relacionales y Redis atiende caché y cola. La web y el trabajador comparten el volumen de archivos. La base, Redis y los archivos se mantienen en volúmenes separados.
