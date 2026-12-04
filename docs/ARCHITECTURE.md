# Arquitectura

El monorepo contiene el backend modular Laravel y la configuración de PostgreSQL en `compose.yaml`. El repositorio incluye los scripts de aprovisionamiento en `docker/postgres/` y un Compose alternativo. El `package.json` de `backend/` corresponde a los assets de Laravel. La SPA Vue y la automatización de CI están pendientes.

| Área | Stack | Estado al traspaso |
|---|---|---|
| Backend | PHP 8.4.25, Laravel 13.44.1, Composer 2.10.3 | PHP CLI y versión bloqueada de Laravel contrastados en la auditoría. Composer consta en el traspaso histórico |
| Auth | Sanctum 4.5.0, sesiones, CSRF, CORS | Backend probado, navegador pendiente |
| BD | PostgreSQL 17.11, Docker Compose | Clúster local endurecido, puerto en loopback y volumen original verificados |
| Frontend | Vue 3, TypeScript, Vite, Tailwind, Pinia, TanStack Query, Vue Router | Planificado; verificar versiones reales al iniciar |
| Pruebas | PHPUnit 12.5.35, Vitest y Playwright previstos | API local validada con 77 pruebas y 931 aserciones. Navegador y frontend pendientes |
| Tiempo real | Laravel Reverb + cliente compatible (Echo previsto) | Pendiente |
| Infra | Docker/Compose, GitHub Actions y Dependabot | BD en Docker; resto pendiente |

## Flujo backend

La API gestiona sesiones y tickets. Las reglas de visibilidad de las consultas se centralizan en `App\Services\Authorization\TicketAccess`. Los modelos ya usan enum casts, relaciones y ULID público para el binding de tickets.

Cada Action expone un caso de uso y delega en `TicketWorkflow`. Para modificar un ticket, el servicio abre la transacción, bloquea y recarga la fila con `lockForUpdate()`, recarga el actor y ejecuta la Policy. La escritura y su historial se confirman juntos. El alta deriva el solicitante y su departamento en el servidor. `TicketTransitions` comprueba la matriz de estados ordinarios y `TicketPriorityResolver` valida la cadena de categorías hasta la raíz.

Los filtros de contenido de `TicketAccess` comprueban en SQL el destino y la asignación actuales al ejecutar la consulta. Así, una relación Eloquent cargada antes de una transferencia conserva su utilidad para identificar el ticket y sus permisos se vuelven a evaluar. Los Form Requests validan los campos de cada operación y los controladores llaman a las Actions. El binding busca el ULID dentro del conjunto visible. `TicketListing` aplica filtros, ordenación y paginación y precarga las referencias de cada resumen. Los Resources enumeran los campos públicos. La fecha de última actividad del lector se calcula con el contenido público del ticket para proteger también el orden del listado. [Contrato HTTP](API.md)

## API existente
- GET `/sanctum/csrf-cookie`
- POST `/api/auth/login`
- GET `/api/auth/me`
- POST `/api/auth/logout`

`AuthenticatedUserResource` devuelve `data` con id, name, email, role, department (id/name/code o null), support_memberships (department_id/department_name/role), last_login_at. Las membresías de la respuesta exigen membresía y departamento activos. En el bloque A, `TicketAccess` utiliza el mismo scope y las Policies delegan en él. La integración pasó en los dos clústeres temporales. Las Actions reutilizan estas Policies al invocarse desde PHP. La autenticación utiliza `EnsureActiveUser`, `RequireSpaSession`, `auth:sanctum`, `statefulApi()` y CORS. Logout debe funcionar incluso para cuentas desactivadas.

## Entorno
Laravel usa `127.0.0.1:8000`, la SPA prevista `127.0.0.1:5173` y PostgreSQL `127.0.0.1:5432`. Mantener el mismo host para las cookies. Docker Desktop se ejecuta sobre WSL2 y PHP/Composer/Node en Windows. Node 24.19.0 y npm 11.0.0 se observaron en septiembre. El contenedor `support-desk-postgres` monta `support-desk_postgres_data`. Desarrollo usa sesiones, caché y colas en base de datos. Testing usa sesiones y caché en memoria, cola síncrona y correo en memoria. Los archivos de ejemplo describen la configuración privada de cada consumidor.

## Identidades efectivas de PostgreSQL

| Identidad | Consumidor | Destino y responsabilidad |
|---|---|---|
| `support_desk_admin` | Aprovisionamiento y recuperación | Administra el clúster dedicado y posee ambas bases. |
| `support_desk_owner` | Artisan con `--env=migration` | Posee el esquema y los objetos de desarrollo, ejecuta migraciones y los permisos que las acompañan. |
| `support_desk_app` | Laravel y workers | Opera en desarrollo con DML explícito por objeto y columna. |
| `support_desk_test_user` | Artisan de testing y PHPUnit | Gestiona el esquema de pruebas. El servidor rechaza sus credenciales válidas al conectar a desarrollo. |

El perfil y las Policies comparten el scope de membresías activas. Antes de activar los traits, PHPUnit consulta en la conexión de escritura la base, el rol efectivo, el login de sesión, sus privilegios administrativos, membresías y acceso a desarrollo. El arranque CLI rechaza el coordinador paralelo antes de crear la aplicación. El procedimiento de aprovisionamiento incluye ejemplos privados por consumidor y un manifiesto de permisos. Véanse [base de datos](DATABASE.md) y [verificación del corte](SECURITY_HARDENING.md).


## Almacenamiento privado y recuperación

Laravel Filesystem usa el disco local `attachments`. Su raíz predeterminada es `backend/storage/app/attachments`, fuera del directorio público y del disco local con URLs temporales. En un despliegue con contenedores, montar un volumen persistente dedicado, por ejemplo `ticket_attachments:/var/lib/support-desk/attachments`, y establecer `ATTACHMENTS_ROOT=/var/lib/support-desk/attachments` en los procesos PHP que lo utilicen. Conceder acceso al usuario del servicio y excluir el directorio del servidor de estáticos. El Compose actual ejecuta únicamente PostgreSQL. Las instalaciones con varios procesos web deben compartir el mismo volumen. Las copias recuperables incluyen tanto PostgreSQL como los archivos del mismo punto de corte.

Desde `backend`, arrancar la API local con `php scripts/serve.php`. El puerto predeterminado es 8000 y se puede pasar otro como único argumento. El lanzador se limita a loopback, conserva el php.ini y las extensiones del equipo y añade las directivas de [attachments.ini](../docker/php/attachments.ini) al proceso HTTP. `composer run dev` usa el mismo lanzador. Para Docker montar ese archivo en `/usr/local/etc/php/conf.d/90-attachments.ini` del servicio PHP y configurar el proxy con un máximo de 11 MiB. Se requieren fileinfo, ZipArchive, XMLReader y mbstring.

El SAPI de desarrollo se comprobó por HTTP con 10 MiB por archivo, 11 MiB por cuerpo, un único archivo, 128 MiB de memoria y el temporal del sistema escribible. PHP registra los errores con su visualización desactivada. El punto de entrada conserva la advertencia de inicio cuando PHP descarta partes multipart. La validación rechaza entonces toda la operación con 422, incluido el caso de nombres de campo repetidos. Un perfil con otro máximo de archivos devuelve 503 en subidas. Con el perfil verificado, un archivo que supera los 10 MiB devuelve 422 y un cuerpo que supera los 11 MiB devuelve 413. Un proxy puede responder antes de que arranque PHP. [Límites de subida en PHP](https://www.php.net/manual/en/features.file-upload.common-pitfalls.php)

`UploadTicketAttachment` comprueba la Policy y valida el temporal. Reserva con creación exclusiva una clave aleatoria de 256 bits y escribe en el disco privado antes de bloquear el ticket. Comprueba los bytes almacenados. En la transacción, `TicketWorkflow` recarga ticket y actor, reevalúa la Policy, el estado y la visibilidad del mensaje, e inserta metadatos y actividad. El UUID público es independiente de la clave del archivo y de la PK. Una cancelación SQL revierte también la fecha de actividad.

Un fallo de disco limpia la reserva. Si falla el registro SQL, la compensación toma el mismo bloqueo asesor transaccional de PostgreSQL por clave y comprueba la referencia desde el writer. Esto evita borrar una carga confirmada cuya respuesta de commit se perdió. Una transacción exterior que revierte tras el alta activa la limpieza registrada. Si PostgreSQL o el disco quedan indisponibles, se conserva la evidencia dudosa para revisión. Una caída abrupta entre escritura y commit puede dejar un archivo sin referencia.

Ejecutar `php artisan attachments:reconcile` con el disco y la identidad APP de la instalación. Compara referencias y tamaños, y busca claves sin fila. Devuelve 0 sin hallazgos y 1 con inconsistencias. Repetir con las subidas pausadas antes de actuar sobre un hallazgo, porque una escritura en curso puede aparecer transitoriamente. Recuperar un archivo ausente desde una copia verificada y cotejarlo con sus metadatos. Los archivos sin referencia requieren investigación manual. La comprobación de tamaño no detecta corrupción del mismo número de bytes.

Para un respaldo coordinado, pausar los escritores de archivos y metadatos, esperar las subidas en curso y ejecutar la reconciliación. Capturar en el mismo lote el dump de PostgreSQL, el árbol privado y un manifiesto de tamaños y SHA-256. En una restauración aislada, verificar el manifiesto, restaurar ambas partes y contrastar cada referencia y archivo antes de reabrir el servicio. Investigar cualquier ausencia y recuperar la copia correcta. Una mejora futura es persistir el SHA-256 por adjunto en PostgreSQL para que la reconciliación detecte también cambios del mismo tamaño entre respaldos.

La inspección de Office usa ZIP sin extracción, exige manifiesto y relación principal coherentes con el tipo, limita a 2048 entradas, 64 MiB declarados al descomprimir, 512 KiB por manifiesto y 8 MiB para la parte principal. El lector XML recorre cada parte con un máximo de 250 000 elementos y 128 niveles de profundidad. Rechaza paquetes cifrados, componentes de macros, objetos incrustados y varios tipos activos. Estas restricciones pueden excluir documentos Office legítimos. Las imágenes y PDF pasan controles de firma, tipo y cierre. El análisis de formatos tiene alcance limitado ante contenido malicioso y formatos políglotas. Un futuro escáner puede inspeccionar el temporal en la Action antes de reservar almacenamiento. La descarga debe seguir siendo autorizada aunque se incorpore ese escáner.

## Contratos pendientes
Quedan por diseñar los contratos de notificaciones y métricas. La SPA deberá gestionar sesión, credenciales y CSRF, navegación accesible e invalidación después de cada operación. Los canales privados deberán volver a evaluar el acceso tras cambios de asignación o destino.
