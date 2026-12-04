# PostgreSQL: esquema inicial

Fuente definitiva: `backend/database/migrations/` (11 migraciones iniciales numeradas 0001_01_01_000000 a 000010 y dos migraciones posteriores para adjuntos). Capturas del 14-09 y 28-11 confirman 17 tablas en PostgreSQL y migraciones ejecutadas. No editar migrations ya compartidas para cambios de esquema: crear nueva migration.

| Tabla | Campos y relaciones principales |
|---|---|
| departments | id, code único, name, color hex opcional, accepts_tickets, is_active, sort_order, timestamps TZ |
| users | id, department_id nullable FK, name, email único sin distinguir mayúsculas mediante LOWER(email), password, email_verified_at, role USER/ADMIN, is_active, last_login_at, remember_token, timestamps TZ |
| department_support_memberships | id, department_id y user_id FK, par único, role AGENT/LEAD, is_active, timestamps TZ; índices para consultas de membresía |
| categories | id, department_id, parent_id nullable, code, name, default_priority nullable, is_active, sort_order, timestamps TZ; unique(department_id,code), unique(id,department_id), FK compuesta padre/departamento, no self-parent |
| tickets | id bigint, public_id char(26) único ULID, requester_id, requester_department_id, destination_department_id, category_id, assigned_to_id nullable, subject, description, status, priority, visibility, resolution, first_response_at, last_activity_at, closed_at, closed_by_id, timestamps TZ |
| ticket_messages | id, ticket_id, author_id, type PUBLIC/INTERNAL, body, created_at TZ; unique(id,ticket_id) |
| ticket_activities | id, ticket_id, actor_id nullable, type, visibility PUBLIC/SUPPORT, metadata JSONB, created_at TZ |
| ticket_attachments | id, public_id UUID único, ticket_id, message_id nullable, uploaded_by_id, visibility PUBLIC/SUPPORT, original_name, storage_path único, mime_type, size_bytes, created_at TZ; FK compuesta message/ticket |
| notifications | UUID, type, notifiable_type/id, data text, read_at, timestamps TZ (Laravel nativo) |

Infraestructura: cache, cache_locks, jobs, job_batches, failed_jobs, migrations, password_reset_tokens, sessions (8 adicionales). No tabla de tokens personales de Sanctum en diseño actual.

La primera migración posterior amplía el CHECK del historial para `ATTACHMENT_ADDED`. Una reversión que invalidaría actividades existentes falla y conserva los datos. La segunda añade un UUID público único, con `gen_random_uuid()` como valor inicial para filas anteriores e inserciones SQL. La PK interna y la FK compuesta permanecen como base de las relaciones. El binario reside en el volumen privado.

APP ya dispone de SELECT/INSERT en adjuntos e historial, USAGE en sus secuencias y UPDATE en tickets. La funcionalidad usa esas concesiones de ADR-21. Las dos migraciones se aplicaron en testing, en la instalación HTTP desechable y el 04-12-2026 en el volumen original de desarrollo mediante OWNER, en el lote 2. El diario documenta el respaldo restaurado, los permisos comprobados y la conservación de la demo.

## Invariantes
- FK de ticket(category_id,destination_department_id) garantiza categoría del destino. FK de attachment(message_id,ticket_id) impide adjuntos cruzados. Restricciones CHECK para enums, orden no negativo, color válido, subject 3–180, descripción no vacía, cuerpo mensaje 1–10000, tamaño adjunto >0 y <=10485760 bytes (10 MiB), nombre no vacío.
- CLOSED exige resolution no vacía, closed_at y closed_by_id; otros estados exigen los tres nulos. first_response_at/last_activity_at no anteriores a created_at (según checks actuales). Índices por departamento/estado/actividad, asignado/estado/actividad, solicitante/fecha, departamento origen/visibilidad/fecha; índice parcial cola activa (status != CLOSED).
- Activity types: CREATED, STATUS_CHANGED, ASSIGNED, UNASSIGNED, DEPARTMENT_CHANGED, CATEGORY_CHANGED, PRIORITY_CHANGED, CLOSED, REOPENED. Verificar enums antes de extender.
- Datos demo: 5 departamentos, 12 usuarios, 8 membresías, 18 categorías, 54 tickets (9 por estado), 99 mensajes, 189 actividades y 0 adjuntos. Prioridades MEDIUM 18 y restantes 12 cada una; visibilidades 18 cada una. DemoSeeder solo local/testing, requiere variable temporal SUPPORT_DESK_DEMO_PASSWORD con mínimo 12 caracteres; no guardar valor. No regenerar sin motivo.

## Aislamiento observado el 28-11-2026

La auditoría aplicó la configuración de PHPUnit y la carga de configuración de Laravel, sin arrancar la suite. En transacciones de solo lectura, `SELECT current_database()` devolvió `support_desk_test` con la configuración de testing y `support_desk` con la de desarrollo. Ambas bases tenían 11 migraciones registradas y 17 tablas en `public`. Los recuentos de desarrollo coincidieron con los datos demo descritos arriba.

El puerto está ligado a `127.0.0.1`. El rol efectivo de testing era superusuario y tenía permiso de conexión a desarrollo. En aquella revisión, `compose.yaml` contenía una contraseña literal posteriormente invalidada. El volumen persistente `postgres_data` ya está inicializado. Cambiar la variable de Compose afecta a futuras inicializaciones y, por sí solo, deja vigente la contraseña del rol existente.

## Roles efectivos en el clúster de trabajo

La matriz se aplicó al volumen original el 29-11-2026 y se verificó con conexiones TCP nuevas antes y después de la recreación. El login heredado fue rotado y deshabilitado. El [informe del corte](SECURITY_HARDENING.md) recoge las comparaciones de estructura y contenido.


| Rol | Responsabilidad y alcance |
|---|---|
| `support_desk_admin` | Administración de PostgreSQL, bases, roles, permisos y recuperación. Credencial reservada al aprovisionamiento y mantenimiento. |
| `support_desk_owner` | Propiedad de los objetos de desarrollo y ejecución de migraciones en `support_desk`. La credencial estará disponible solo durante la migración o el mantenimiento autorizado. |
| `support_desk_app` | Conexión habitual de Laravel y sus workers a `support_desk`. Acceso al esquema y operaciones necesarias en tablas y secuencias. Carecerá de propiedad de objetos, permisos de DDL permanente y membresías que permitan asumir el rol de migración o administración. |
| `support_desk_test_user` | Migraciones y pruebas exclusivamente en `support_desk_test`, con propiedad o permisos suficientes sobre sus objetos de prueba. Carecerá de acceso a desarrollo y de privilegios administrativos del clúster. |

## Transición del volumen existente y verificación

El corte siguió el [procedimiento de transición de un volumen heredado](SECURITY_HARDENING.md#procedimiento-de-transición-de-un-volumen-heredado). Para otro volumen, volver a comprobar los siguientes criterios.

1. Inventariar sesiones, consumidores, roles, atributos y membresías, incluidos los permisos heredados y la posibilidad de asumir otros roles. Revisar los propietarios de cada base, esquema, tabla y secuencia, así como las concesiones explícitas y las de `PUBLIC`. Registrar permisos por defecto y recuentos de referencia. Antes de cambiar la propiedad o revocar acceso, verificar una conexión administrativa independiente y preparar una copia de seguridad privada recuperable.
2. Transferir al propietario los objetos que gestionan las migraciones. En desarrollo, conceder a APP `CONNECT`, `USAGE` del esquema y las operaciones precisas por tabla, columna y secuencia. Revisar la propiedad y el permiso efectivo de `CREATE` en todos los esquemas accesibles. Para objetos futuros aplicar la política de migraciones de ADR-21.
3. Conceder acceso explícito a los consumidores necesarios y retirar el `CONNECT` a desarrollo concedido a `PUBLIC` y a cualquier rol que pueda usar testing. Revisar propiedad y privilegios efectivos antes de revocar. El rol de testing deberá carecer de superusuario y de vías directas, heredadas o por propiedad para volver a concederse acceso. Verificar también los permisos efectivos de desarrollo sobre la base de pruebas.
4. Con autorización operativa, preparar recuperación privada y acceso administrativo comprobado. Configurar y verificar los nuevos consumidores, rotar en PostgreSQL la credencial expuesta y actualizar las configuraciones privadas y los servicios afectados. Comprobar con conexiones nuevas que las credenciales autorizadas funcionan y la anterior falla. Si falla el cambio, recuperar el acceso con el administrador y una credencial privada nueva. Conservar las dos bases y el volumen durante toda la operación.
5. Validar que el mismo login de testing conecta a la base de pruebas y que PostgreSQL rechaza su conexión a desarrollo por falta de permiso. Contrastar el resultado con `has_database_privilege` y revisar sesiones previas, dado que revocar `CONNECT` afecta a conexiones nuevas. Cerrar el bloque contrastando migraciones y recuentos con la referencia inicial.

Si una migración o una conexión habitual pierde permisos, detener la transición en ese paso. Usar la conexión administrativa verificada para comparar propiedad y concesiones con el inventario, corregir el permiso afectado y volver a validar con conexiones nuevas antes de reanudar los consumidores.

## Instalaciones nuevas y CI

En una instalación nueva, ADMIN aprovisiona roles y bases, OWNER migra desarrollo y TEST migra testing. Tras las once migraciones iniciales, aplicar `docker/postgres/03-runtime.sql` y continuar con las migraciones posteriores. El manifiesto verifica el registro exacto de esas once migraciones antes de conceder permisos. Así se respeta cualquier revocación posterior tanto en instalaciones nuevas como en actualizaciones. El [procedimiento de instalación y CI](SECURITY_HARDENING.md#instalación-aislada-y-ci) aplica el mismo reparto con secretos propios en cada clúster.

### Permisos en migraciones posteriores

Para cada migración que cambie el acceso de APP, incluir las sentencias precisas de `GRANT` o `REVOKE` en la propia migración, o invocar desde ella un archivo SQL versionado con esas sentencias. En desarrollo las ejecuta OWNER en la transacción de la migración. Comprobar el destino e identidad efectivos al aplicar el tramo de permisos. En testing, TEST crea los objetos de su base y APP queda fuera de ella. Si el cambio admite rollback, su `down()` debe restaurar también los permisos afectados de los objetos que sigan existiendo.

Así, `php artisan migrate --env=migration` aplica en la misma actualización tanto el esquema como los permisos nuevos, también al reproducir el historial en una instalación limpia de CI. La revisión de cada cambio cubre acceso permitido y denegado, uso de las secuencias necesarias y coherencia del manifiesto inicial en instalaciones nuevas. Un objeto al que APP no accede queda restringido. `ALTER DEFAULT PRIVILEGES` mantiene esa base restrictiva para el rol creador. Una concesión automática a APP alcanzaría también futuras tablas administrativas o secuencias que el backend nunca utiliza.

## Colas y bandeja del ticket

La feature utiliza las 13 migraciones existentes. Las fuentes y el destino del aviso se guardan en `notifications.data` mediante el cast de Laravel. El tipo versionado `support-desk.ticket.v1` identifica el contrato. El índice polimórfico selecciona el propietario y las consultas contrastan las referencias de ticket y contenido con las filas vigentes antes de contar o actualizar. La ordenación se resuelve por fecha y UUID. El volumen demo no mide el coste para bandejas grandes. Si aumenta el volumen, medir con EXPLAIN ANALYZE sobre una copia representativa antes de introducir índices o columnas tipadas.

APP usa SELECT, INSERT y UPDATE en notificaciones, DML en jobs y failed_jobs y USAGE de jobs_id_seq y failed_jobs_id_seq. Las sesiones PostgreSQL sirven para identificar sesiones vigentes, y caché y cache_locks respaldan los mecanismos del framework. Las concesiones existentes de ADR-21 cubren estos objetos. El worker usa la misma identidad restringida que la API. El ensayo arranca con roles nuevos, verifica los privilegios de tablas y secuencias con 04-verify.sql y ejecuta la reserva, los fallos y los reintentos reales con APP. En el volumen de trabajo se conservan el esquema y los permisos existentes.

## Migración 14 de administración

`2026_12_04_000000_enable_administration` añade users.session_version con valor inicial cero y administrative_operations con actor, fecha, catálogo, id de recurso, operación y diferencias JSON. El reset registra el tipo de operación y excluye credenciales y versiones de sesión del contenido. APP obtiene INSERT y UPDATE por columnas en los cuatro catálogos y USAGE de sus secuencias. En auditoría solo puede insertar los campos de negocio y usar la secuencia. PostgreSQL fija id y fecha. El registro queda disponible para revisión con la identidad operativa autorizada. El esquema conserva las referencias y la migración requiere correcciones hacia delante para preservar el historial.

En testing el propietario TEST crea el esquema dentro de support_desk_test. En desarrollo la migración necesita OWNER y autorización expresa de activación. Ejecutar el flujo normal de migración incremental y reiniciar los workers con la versión de aplicación correspondiente tras esa aprobación. El manifiesto de once migraciones pertenece solo al aprovisionamiento inicial. 04-verify.sql contrasta los permisos efectivos según esté registrada la migración 14.

La migración 14 se activó en desarrollo el 04-12-2026 como OWNER en el lote 3. Se verificaron los privilegios de APP con 04-verify.sql, la restauración aislada del respaldo y la conservación de los datos. El diario de desarrollo recoge los resultados de esta ventana.
