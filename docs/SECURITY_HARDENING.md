# Bloque A de Security Hardening

El 29-11-2026 se aplicó ADR-21 al clúster de trabajo después de restaurar y verificar un respaldo nuevo. La tabla recoge el estado de aquella ventana. El cierre del PR #6 incorpora un respaldo posterior a la rotación demo y dos comprobaciones independientes adicionales.

| Comprobación | Evidencia de la instancia real |
|---|---|
| Destino | Proyecto Compose `support-desk`, servicio `postgres`, contenedor `support-desk-postgres` saludable en `127.0.0.1:5432`. La recreación utilizó la misma imagen local PostgreSQL 17.11 y el volumen `support-desk_postgres_data`. El identificador PostgreSQL antes y después fue `7685432364050780198`. |
| Preparación y recuperación | Dos sesiones administrativas TCP independientes. En el inventario de procesos, tareas programadas, puertos y clientes PostgreSQL no aparecieron escritores del proyecto. No había workers ni scheduler que reiniciar. |
| Respaldo | Lote privado `20261129-cutover-94dece4a` en `SupportDesk/Backups` bajo `LOCALAPPDATA`. Incluye ambas bases en formato custom, globales sin verificadores y manifiesto SHA-256. La restauración en `sd-cutover-94dece4a-copy` coincidió en contenido de todas las tablas, secuencias, estructura, propietarios, ACL y globales. Su contenedor quedó detenido con su volumen. Se conservan también el lote y los dos volúmenes del ensayo anterior. |
| Relevo | Se verificaron ADMIN por TCP, el writer de Laravel como APP, la conexión de migraciones como OWNER y el writer de PHPUnit como TEST. La contraseña anterior falló tras rotarla. La nueva funcionó antes de aplicar `NOLOGIN` y fue rechazada después. El literal histórico sigue en Git. El Compose activo exige la variable privada `POSTGRES_ADMIN_PASSWORD`. |
| Privilegios efectivos | ADMIN posee ambas bases. OWNER posee el esquema de desarrollo y sus objetos. APP tiene las concesiones explícitas del manifiesto en tablas, columnas y secuencias, sin DDL permanente. TEST posee el esquema de pruebas y verificó DDL e inserción en una transacción revertida. Con credenciales válidas PostgreSQL denegó TEST → desarrollo, APP y OWNER → testing y `SET ROLE` a OWNER/ADMIN desde APP y TEST. Las comprobaciones se repitieron tras la recreación. |
| PHPUnit | Feature **20 pruebas / 222 aserciones**. Suite completa, incluida Feature, **35 / 294**. Dos regresiones adicionales protegen contra roles administrativos antes de los traits. Todas las filas de testing conservaron su contenido. Ocho secuencias avanzaron al utilizar factories, como corresponde a `nextval` aunque se revierta la transacción. Desarrollo permaneció idéntico durante la suite. |
| HTTP real con APP | Cookie CSRF **204**, login **200**, perfil del mismo usuario **200**, logout **204** y perfil posterior **401**. Se utilizó una cuenta demo existente y un servidor HTTP temporal en loopback, cerrado al terminar. La validación de navegador con la futura SPA sigue pendiente. |
| Datos de desarrollo | 5 departamentos, 12 usuarios, 8 membresías, 18 categorías, 54 tickets, 99 mensajes, 189 actividades y 0 adjuntos antes y después. Las 11 secuencias conservaron su estado. El cotejo HTTP acotó los cambios a campos de autenticación de una única cuenta, una sesión anónima y dos entradas de caché del flujo. |
| Esquema | En cada base siguen las 11 migraciones registradas, las 17 tablas y las 11 secuencias. El DDL estructural coincide con el del archivo previo, incluidos índices y restricciones. Propietarios y privilegios se comprobaron por separado contra ADR-21. |
| Configuración privada | Se conservaron las claves de aplicación y los ajustes ajenos a la conexión. Git ignora los cuatro archivos privados. Ambos Compose rechazaron la configuración sin contraseña administrativa. Se revisaron los 126 archivos versionables frente a los secretos conocidos y las firmas habituales, incluidas las asignaciones del literal histórico. Se retiró del entorno local la entrada temporal utilizada para el login demo. |

La primera detección de recursos temporales se detuvo por una diferencia en el texto de error de Docker. La enumeración de nombres confirmó su disponibilidad antes de crear la copia. Un auxiliar de retirada del login falló al analizar PHP antes de ejecutarse. Se comprobó su sintaxis por separado y se repitieron las precondiciones antes de la rotación. La contraseña demo compartida durante la coordinación se rotó después de la ventana PostgreSQL. La validación definitiva figura a continuación.

## Cierre previo al PR #6

Se cotejaron las doce entradas exactas del `DemoSeeder` con correo, nombre, código de departamento, rol y estado. Las doce cuentas aceptaban la credencial anterior, incluida la inactiva. Con APP, una transacción bloqueó y volvió a identificar las filas, generó un hash individual con `Hash::make()`, invalidó los tokens de recuerdo y comprobó las sesiones de esos IDs. Había cero sesiones autenticadas que retirar. Se verificaron las doce contraseñas después del commit y se retiraron las dos entradas privadas temporales autorizadas. Los campos restantes de las cuentas y las siete tablas de dominio relacionadas coincidieron antes y después de la rotación. Se mantuvieron las credenciales PostgreSQL y las claves de aplicación.

HTTP por loopback devolvió **204** al obtener CSRF, **419** al omitirlo, **422** con la contraseña anterior, **200** en login y perfil con la nueva, **204** en logout y **401** en el perfil posterior. Se verificaron la identidad de la cuenta y la ausencia de sesiones demo autenticadas. El lanzador Windows quedó esperando al cierre del servidor temporal. Se comprobó la ruta de Laravel y el PID del listener y se cerró únicamente ese proceso.

La revisión local incluyó el diff respecto a `main` y los archivos sin seguimiento. Se corrigieron los siguientes puntos.

| Gravedad | Hallazgo y corrección |
|---|---|
| Alta | Un login TEST con su nombre correcto podía superar el control previo a los traits aunque hubiese adquirido privilegios administrativos, membresías o acceso a desarrollo. El writer comprueba esas propiedades; la regresión simula esa deriva sin modificar roles. |
| Media | Los callbacks del coordinador paralelo preceden a las instancias de test. El bootstrap CLI rechaza el indicador del coordinador antes de crear la aplicación. PHPUnit fija además los drivers de sesión, caché, colas, correo y difusión ante variables heredadas. |
| Media | El verificador SQL comprobaba solo una parte de la matriz. Ahora valida los atributos y membresías, el aislamiento de las conexiones, propietarios, operaciones en las 17 tablas, privilegios por columna y las 11 secuencias base, además de los permisos por defecto de OWNER para APP y PUBLIC. |
| Media | Aplicar el manifiesto base después de una futura revocación podía restablecer el permiso. Se comprobó en lectura que acepta las once migraciones exactas y rechaza tanto un registro incompleto como uno posterior. La instalación aislada usa su propio archivo privado de Compose. |

Las regresiones de seguridad pasaron **14 pruebas / 51 aserciones**, Feature **20 / 222** y la suite completa **39 / 308**. Se confirmó la identidad efectiva de PHPUnit y la denegación TCP de TEST a desarrollo antes de escribir. La suite conservó todas las filas en ambas bases, las once secuencias de desarrollo y el DDL. En testing avanzaron ocho secuencias. Composer validó su configuración y ambas auditorías del lock (completa y sin dependencias de desarrollo) terminaron sin avisos. Los dos manifiestos privados conservan su integridad y los tres contenedores temporales siguen detenidos con sus volúmenes.

Los respaldos anteriores conservan el estado de autenticación de su fecha. Si se recuperan para dar servicio, mantener los consumidores pausados y volver a invalidar las credenciales retiradas antes de reabrir. El valor PostgreSQL histórico también podrá verse en la línea eliminada del diff Git; quedó invalidado en el servidor. Compartir el resumen y los resultados de verificación sin copiar ese hunk.

## Evidencia de cierre del PR #6

El lote privado `20261129-postrotation-e43a811e`, bajo `LOCALAPPDATA/SupportDesk/Backups`, contiene los dos dumps custom posteriores a la rotación de las 12 cuentas demo, los globales sin verificadores de contraseñas, el esquema de mantenimiento y las ACL de las bases de mantenimiento. El manifiesto registra tamaño y SHA-256 de los cinco archivos. Se conservaron también los lotes del ensayo inicial y del corte.

| Proyecto Compose aislado | Comprobación final | Resultado |
|---|---|---|
| `sd-close-e43a811e-restore` | Restauración desde los archivos nuevos con `pg_restore --exit-on-error --create` y aplicación de las ACL de mantenimiento capturadas | Coincidieron las filas de las 17 tablas y el estado de las 11 secuencias por base, DDL, propietarios, privilegios de conexión y atributos globales. Pasó `04-verify.sql`. Una contraseña exclusiva del clon permitió probar por TCP el acceso de TEST a testing y el rechazo a desarrollo. |
| `sd-close-e43a811e-fresh` | Instalación vacía con los scripts definitivos, identidades separadas y las rutas de las once migraciones iniciales | `03-runtime.sql` rechazó un historial incompleto, admitió dos ejecuciones en la base inicial y pasó `04-verify.sql`. En testing la suite pasó **39 pruebas y 308 aserciones**. |
| Mismo clúster limpio, después de la suite | Artisan aplicó una migración de ensayo que revocaba `UPDATE` sobre tickets | El manifiesto inicial rechazó la repetición sobre doce migraciones. Una nueva conexión APP confirmó la revocación y el verificador de la matriz inicial detectó el cambio esperado. |

Ambos contenedores quedaron detenidos con su volumen. La instancia de trabajo solo recibió lecturas y exportaciones durante estas comprobaciones. La ejecución paralela de PHPUnit está deliberadamente deshabilitada para que cada prueba utilice el writer y la identidad comprobados antes de los traits. Cada cambio de permisos de APP debe aplicarse desde la migración correspondiente o desde SQL versionado invocado por ella, con su verificación de privilegios actualizada.

## Inventario histórico anterior al corte

| Comprobación | Resultado |
|---|---|
| Servicio y volumen | PostgreSQL 17.11. Solo `support-desk-postgres` referenciaba `support-desk_postgres_data`, montado en `/var/lib/postgresql/data`. El contenedor estaba saludable. |
| Roles y sesiones | Un único rol ajeno a los predefinidos, `support_desk`, con login, herencia, superusuario, creación de bases y roles, replicación y bypass de RLS. Solo se observaron las tres membresías predefinidas de `pg_monitor`. No había otras sesiones de cliente en la muestra. Los consumidores configurados incluyen Laravel, PHPUnit, los workers y el healthcheck actual. |
| Propiedad | `support_desk` posee las cinco bases del clúster, incluidas las plantillas. En cada base del proyecto, `public` pertenece a `pg_database_owner` y sus 17 tablas y 11 secuencias pertenecen a `support_desk`. |
| ACL | En las dos bases del proyecto y en `postgres`, las ACL por defecto conceden `CONNECT` y `TEMPORARY` a `PUBLIC`. En las plantillas figura `CONNECT`. En el esquema `public`, `PUBLIC` tiene `USAGE` y el propietario tiene también `CREATE`. Tablas y secuencias tienen ACL por defecto, sin concesiones adicionales. `pg_default_acl` estaba vacío en ambas bases. |
| Configuración efectiva | Laravel local llegó a `support_desk` y la configuración de PHPUnit a `support_desk_test`, ambas por `pgsql` con la identidad `support_desk`. Ninguna usaba URL de conexión ni configuración cacheada. Desarrollo usa sesiones, caché y colas en BD. Testing usa sesiones/caché en memoria, cola síncrona y correo en memoria. |
| Referencia para recuperación | En cada base hay 11 migraciones registradas. Desarrollo tiene 5 departamentos, 12 usuarios, 8 membresías, 18 categorías, 54 tickets, 99 mensajes, 189 actividades y 0 adjuntos. Las tablas de dominio de pruebas estaban vacías. |

La comprobación de `has_database_privilege` en la conexión de testing confirmó acceso a desarrollo. El nombre de base correcto en PHPUnit protege frente a errores de destino, pero solo la separación de roles permitirá demostrar la denegación en el servidor.

El inventario de HBA encontró reglas `trust` locales y de host y una regla de host SCRAM-SHA-256. La comprobación de contraseña deberá usar la ruta TCP efectiva de Laravel desde el host. Una sesión de mantenimiento dentro del contenedor puede coincidir con otra regla.

## Configuración preparada para el ensayo

| Consumidor | Cambio propuesto |
|---|---|
| Compose | [compose.hardened.yaml](../compose.hardened.yaml) usa la cuenta administrativa y exige la variable privada de [.env.example](../.env.example). Mantiene el mismo destino del volumen y el puerto ligado al loopback. El Compose activo conserva por ahora la configuración anterior. |
| Backend y workers | [backend/.env.example](../backend/.env.example) selecciona `support_desk_app` y `support_desk`. El proceso de migración usará `support_desk_owner` con [.env.migration.example](../backend/.env.migration.example). `composer setup` prepara dependencias y assets. La generación inicial de clave y las migraciones se ejecutan explícitamente. |
| PHPUnit | [.env.testing.example](../backend/.env.testing.example) propone `support_desk_test_user`. El XML fija entorno, conexión y base para el proceso. Antes de los callbacks de preparación y de los traits, `Tests\TestCase` revisa la configuración efectiva y ejecuta `SELECT current_database()` en la conexión de escritura. Rechaza caché de configuración, `DB_URL`, conexiones de lectura/escritura separadas y el modo paralelo que cambia de base. La suite se ejecutará en un solo proceso. |
| Permisos funcionales | El perfil de sesión y `TicketAccess` comparten el scope de membresías activas en departamentos activos. El filtro afecta a los permisos de soporte. Los derechos de solicitante, lector y admin se evalúan por sus propias reglas. `accepts_tickets` no interviene en la gestión de tickets existentes. |
| Datos de prueba | La factory hija toma el modelo `Category` y el departamento del padre. El seeder por defecto queda vacío. `DemoSeeder` conserva su invocación explícita, los límites de entorno y el requisito de contraseña privada. |

## Ensayo y procedimiento para un volumen heredado

### Evidencia del ensayo aislado del 29-11-2026

Se utilizó la misma imagen local de PostgreSQL 17.11 en los tres entornos. Esta es la identificación registrada durante el ensayo. Los puertos se publicaron en `127.0.0.1`.

| Entorno y proyecto Compose | Contenedor | Volumen de datos | Puerto | Estado al terminar el ensayo |
|---|---|---|---:|---|
| Trabajo · `support-desk` | `support-desk-postgres` | `support-desk_postgres_data` | 5432 | Configuración heredada y datos conservados |
| Restauración · `sd-597ffa86-copy` | `sd-597ffa86-copy-postgres-1` | `sd-597ffa86-copy_postgres_data` | 55432 | Detenido tras la recreación con su propio volumen |
| Instalación vacía · `sd-597ffa86-fresh` | `sd-597ffa86-fresh-postgres-1` | `sd-597ffa86-fresh_postgres_data` | 55433 | Detenido con su volumen conservado |

Las redes del ensayo fueron `sd-597ffa86-copy_private_bridge` y `sd-597ffa86-fresh_private_bridge`, bridges dedicados sin enmascaramiento IP. La copia privada de Laravel y los auxiliares del ensayo corresponden al directorio `support-desk-drill-597ffa86` bajo el directorio temporal de Windows. Contiene configuración privada de ensayo. Conservar los recursos hasta que la autora decida su destino.

Antes de cada fase se contrastaron el ID del contenedor, imagen, red, puerto y volumen con los registrados al crearlo. Se comprobó que el identificador interno del clúster era distinto del original y que el nombre de clúster correspondía al ensayo. Laravel se ejecutó desde una copia privada de la rama, con dependencias ya instaladas, credenciales temporales y sin los archivos de entorno ni la caché de configuración de trabajo. Antes de PHPUnit se verificaron también la configuración efectiva después de cargar su XML, el driver, el rol, la base y el marcador de clúster desde la conexión de escritura.

**Respaldo y restauración.** Se generaron dos archivos custom mediante `pg_dump --format=custom --create`: 62 399 bytes en desarrollo y 55 544 bytes en pruebas. La exportación de roles y permisos globales mediante `pg_dumpall --globals-only --no-role-passwords` ocupó 534 bytes. Se verificaron los índices de los archivos con `pg_restore --list`, sus SHA-256 y la restauración completa con `pg_restore --exit-on-error --create`. Los respaldos, el manifiesto de checksums y la evidencia están en almacenamiento local privado fuera de Git.

**Cómo localizar la evidencia.** En el perfil de Windows que realizó el ensayo, el lote privado es `SupportDesk\Backups\20261129-597ffa86` bajo `LOCALAPPDATA`. Contiene `support_desk.dump`, `support_desk_test.dump`, `globals.sql`, `manifest.json` (tamaños y SHA-256) y `rehearsal-evidence.json` (resultados). Estas copias corresponden al ensayo del 29 de noviembre. La ventana real necesita un lote nuevo tomado después de pausar los escritores. Mantener ambos lotes fuera del repositorio.

Al restaurar los roles se omitió, solo en la entrada enviada a psql, el único `CREATE ROLE support_desk` que duplicaba el bootstrap del clon. Se conservaron sus atributos. El archivo original del respaldo permanece íntegro. La exportación global carece de verificadores de contraseñas de PostgreSQL. Para recuperar un login hay que establecer una contraseña nueva por un canal privado y verificarla por TCP. Los archivos de las bases contienen los datos de aplicación y deben tratarse como confidenciales.

Antes del hardening del clon coincidieron todas las filas de las 17 tablas de cada base, el estado de las 11 secuencias, los propietarios, las ACL y el esquema completo, incluidos índices y restricciones. La comparación utilizó recuentos y huellas del contenido ordenado. En el DDL se normalizó exclusivamente la impresión equivalente del cast a texto de los literales de enumeración en los `CHECK`. En el original se repitió la comparación al finalizar, esta vez contra su propia captura inicial sin normalización del esquema. Coincidieron también los globales sin contraseña y la identidad del contenedor y del clúster.

| Identidad | Resultado observado en ambos clústeres temporales |
|---|---|
| Administrador | Propietario de las bases. Login administrativo independiente y creación de un rol dentro de una transacción revertida. Reparó una concesión de secuencia que se había retirado deliberadamente. |
| Owner | Propietario del esquema y objetos de desarrollo. Artisan ejecutó una migración nueva de tabla y secuencia. En el entorno vacío ejecutó también las 11 migraciones del proyecto. PostgreSQL denegó la conexión de este rol a la base de pruebas. |
| App | Funcionaron CSRF, login, perfil y logout por HTTP, sesión en BD, creación y edición de ticket con Eloquent, visibilidad autorizada, caché y cola de BD. PostgreSQL denegó crear, alterar y borrar tablas permanentes, asumir owner/admin y conectar a testing. |
| Test | Conectó a su base y ejecutó migraciones y PHPUnit. Con las mismas credenciales recibió denegación de permiso de base de datos al conectar a desarrollo. Una contraseña deliberadamente incorrecta produjo un fallo de autenticación diferente. Se denegaron la creación de roles y la asunción de owner/admin. |

Los tres roles de servicio carecían de membresías y atributos administrativos. Se verificaron las concesiones de `PUBLIC` en bases y esquemas y en tablas y secuencias de aplicación. Una tabla y secuencia creadas por una migración posterior quedaron restringidas para APP. Conceder solo la tabla siguió impidiendo el insert. Conceder el uso de la secuencia lo habilitó. Al retirar ese permiso se reprodujo el fallo y una segunda conexión administrativa restauró únicamente el permiso necesario. Una conexión nueva de APP confirmó la recuperación.

| Ejecución | Copia restaurada | Instalación inicialmente vacía |
|---|---:|---:|
| Suite Feature | 20 pruebas, 222 aserciones | 20 pruebas, 222 aserciones |
| Suite completa, incluida Feature | 33 pruebas, 286 aserciones | 33 pruebas, 286 aserciones |

En la copia se rotaron credenciales temporales de APP y del bootstrap y se verificó el rechazo de las anteriores. Tras comprobar la ausencia de clientes heredados se deshabilitó ese login. Se recreó exclusivamente el contenedor de la copia. Conservar el volumen preservó el identificador PostgreSQL, ambas bases y sus datos y permisos. Se repitió la verificación de catálogo con el administrador nuevo.

**Ajustes de ejecución.** En Docker Desktop, el primer bridge con `internal: true` dejó el puerto inaccesible desde Windows. La comprobación previa detuvo la restauración. Se usó un bridge exclusivo por proyecto con publicación en loopback y se recreó el contenedor temporal que aún referenciaba la red anterior. Tras el ensayo de corte, el directorio temporal de scripts del contenedor había desaparecido. Se volvió a copiar desde la rama y se repitió con éxito `04-verify.sql`. En la ventana real, mantener los scripts disponibles para el cliente psql también después de la recreación.

### Procedimiento de transición de un volumen heredado

Este procedimiento describe el paso desde el estado heredado. El volumen de trabajo ya completó la transición. Los scripts de creación de roles requieren nombres libres. Para otra instalación existente, verificar su propio inventario, obtener autorización de mantenimiento y preparar su recuperación antes de comenzar.

El extracto muestra el cambio aplicado en el servicio local. El Compose alternativo permite proyectos y puertos independientes para ensayos e instalaciones de CI.

```diff
- POSTGRES_DB: support_desk
- POSTGRES_USER: support_desk
- POSTGRES_PASSWORD: [valor omitido]
+ POSTGRES_DB: postgres
+ POSTGRES_USER: support_desk_admin
+ POSTGRES_PASSWORD: ${POSTGRES_ADMIN_PASSWORD:?Set the private admin password}
- pg_isready -U support_desk -d support_desk
+ pg_isready -U support_desk_admin -d postgres
```

Los pasos siguientes corresponden a la ventana de transición. Ejecutar los scripts con el cliente `psql -X` de PostgreSQL 17, sobre el clúster identificado, revisando el resultado de cada paso. El directorio de scripts debe estar accesible al **cliente** psql para que funcione la inclusión relativa de `schema.sql`. Desde el contenedor existente se puede copiar ese directorio a una ruta temporal durante la ventana. Usar un archivo de contraseñas privado con permisos restringidos o el prompt de psql. Evitar contraseñas en argumentos, historial, logs o contenido del PR.

1. **Preparar la recuperación.** Registrar imagen, proyecto Compose, montaje e identificador interno del clúster. Identificar consumidores, incluidas tareas programadas y clientes que dependan de `PUBLIC` en `postgres` o `template1`. Pausar procesos web, workers, scheduler y pruebas que puedan escribir. Mantener PostgreSQL disponible. Abrir y verificar dos sesiones independientes con el administrador existente. Con los escritores detenidos, capturar roles, propietarios, ACL, esquema, huellas de tablas, recuentos y estado de las secuencias de ambas bases.
2. **Respaldar ambas bases y el clúster.** Como administrador, usar herramientas de la misma versión y `pg_dump --format=custom --create` para cada base, además de `pg_dumpall --globals-only --no-role-passwords` para los globales. Guardar los tres archivos en un lote privado nuevo fuera del repositorio y del volumen, junto con su manifiesto de tamaños y SHA-256. Preservar la configuración privada de los consumidores con acceso restringido. Comprobar los índices con `pg_restore --list`, restaurar el lote en un clúster aislado y cotejarlo con la captura del paso 1 antes de cambiar roles en el original.
3. **Establecer el administrador.** En el volumen auditado, crear explícitamente `support_desk_admin` como login administrativo del clúster dedicado y establecer una contraseña nueva mediante `\password support_desk_admin`. En una instalación nueva, la imagen oficial crea ese administrador. Comprobar por TCP una nueva sesión en `postgres` y sus capacidades administrativas. Conservar la vía administrativa anterior hasta validar el relevo.
4. **Crear los tres logins de servicio.** Como `support_desk_admin` en `postgres`, aplicar [01-roles.sql](../docker/postgres/01-roles.sql). La creación es transaccional y una colisión de nombres la aborta. En una reanudación, inventariar los roles ya creados antes de continuar. Establecer tres contraseñas privadas distintas con `\password`. Reservar los secretos de admin y propietario para aprovisionamiento y migraciones.
5. **Aislar las bases.** Desde esa sesión administrativa, aplicar [02-databases.sql](../docker/postgres/02-databases.sql). Crea únicamente las bases ausentes, fija propietario administrativo, sustituye las concesiones de `PUBLIC` por `CONNECT` explícito y llama a [schema.sql](../docker/postgres/schema.sql) en cada base. El propietario de objetos de desarrollo será `support_desk_owner`; en pruebas será `support_desk_test_user`. Cada cambio de esquema tiene su propia transacción. Los privilegios futuros parten de acceso restringido. Completar las concesiones de cada nueva funcionalidad al revisar su migración.
6. **Aplicar los permisos del backend.** Para bases nuevas, ejecutar primero las migraciones con la credencial específica de cada base. En las existentes, contrastar el registro de las 11 migraciones antes de decidir si procede alguna. Aplicar [03-runtime.sql](../docker/postgres/03-runtime.sql) **en desarrollo**. El manifiesto concede lectura de catálogos y usuarios, actualización de las columnas de autenticación, operaciones de tickets y contenido, uso de las secuencias correspondientes y acceso a tablas de sesión, caché, notificaciones y colas. El backend ordinario carecerá de permisos de DDL y de escritura en el registro de migraciones. Una carga demo futura sería una operación de mantenimiento autorizada y explícita.
7. **Cambiar las conexiones privadas.** Preparar las configuraciones de aplicación, migración y testing a partir de los ejemplos. Preservar la clave de aplicación existente y los demás valores locales. Revisar variables heredadas y caché efectiva antes de usar Artisan. Si procede una migración, usar un proceso dedicado con `php artisan migrate --env=migration` o `--env=testing` según corresponda. Confirmar identidad y destino antes de escribir. Mantener pausados los consumidores habituales hasta completar los pasos de verificación.
8. **Verificar el corte.** Con nuevas conexiones TCP y las credenciales respectivas, contrastar `SELECT current_user, current_database()`. Probar primero el acceso válido del rol de testing a su base y después su denegación a desarrollo, con las mismas credenciales, host y puerto. La segunda conexión debe fallar por permiso sobre la base. Una contraseña errónea, DNS o un servicio caído no satisfacen el criterio. Comprobar propiedades y privilegios efectivos de aplicación, incluidos `CREATE` en base/esquema, DML previsto y ausencia de membresía asumible de owner/admin. Confirmar en una instalación aislada los permisos de un objeto nuevo antes y después del manifiesto. Cotejar los recuentos y revisar sesiones antiguas.
9. **Rotar y retirar la vía anterior.** Con la nueva vía administrativa verificada, retirar los consumidores de la credencial expuesta y rotarla en PostgreSQL. En conexiones TCP nuevas, verificar que se rechaza la contraseña anterior y se acepta la nueva antes de deshabilitar el login heredado. Cerrar las sesiones heredadas de forma coordinada y aplicar `NOLOGIN` tras confirmar que ya no tiene consumidores. Conservar la propiedad de objetos del sistema según el inventario. Cambiar las variables de Compose por sí solo no rota un rol ya inicializado. Sustituir la configuración versionada que contiene el literal y tratar la credencial antigua como expuesta en el historial. Antes de la recreación autorizada, confirmar que Compose usa el mismo proyecto `support-desk` y resuelve al volumen físico existente `support-desk_postgres_data`.
10. **Validar y reabrir.** Después de la recreación, verificar de nuevo el montaje y el identificador PostgreSQL del paso 1, el acceso administrativo por TCP, el catálogo con `04-verify.sql` y los accesos válidos y denegados del paso 8. Ante cualquier discrepancia, mantener pausados los escritores. Confirmar el rol y la base efectivos del proceso PHPUnit. Solo con autorización de pruebas en la ventana, ejecutar las regresiones y la suite completa exclusivamente sobre `support_desk_test`. Cotejar datos y secuencias de desarrollo con el paso 1 y propietarios y ACL con ADR-21. Registrar los resultados. Reabrir la aplicación y arrancar workers y scheduler con la configuración nueva tras la aceptación.

El script [00-legacy-admin.sql](../docker/postgres/00-legacy-admin.sql) corresponde al paso 3 exclusivamente en el volumen auditado. El paso 4 crea las identidades de servicio con `NOLOGIN` y el paso 5 habilita el login al terminar de aplicar las ACL en ambas bases. En el paso 8, ejecutar como administrador [04-verify.sql](../docker/postgres/04-verify.sql) para verificar las propiedades y privilegios efectivos en lectura. Completar la evidencia con la conexión TCP denegada.

## Instalación aislada y CI

Usar un proyecto Compose distinto y un puerto de host disponible. Por ejemplo, preparar un archivo privado `.env.ci` con secretos exclusivos del runner y usar `docker compose --env-file .env.ci -p support-desk-ci -f compose.hardened.yaml up -d` en un runner aislado. Para compartir host con desarrollo, asignar otro `POSTGRES_HOST_PORT` y el mismo puerto en las configuraciones privadas de ese runner. El volumen se crea bajo el nombre de proyecto de CI. Comprobar que el proceso no hereda valores de `POSTGRES_ADMIN_PASSWORD` o `POSTGRES_HOST_PORT` que sustituyan el archivo elegido.

En ese clúster nuevo seguir los pasos 4–8: psql como admin crea roles y bases, Artisan como owner migra desarrollo y como test user migra testing, y el manifiesto concede permisos al backend. En CI se pueden suministrar las dos entradas del prompt de `psql -X -w -c '\password nombre_del_rol'` por stdin privado sin TTY en un proceso por rol, con trazado desactivado. Comprobar los códigos de salida. Inyectar las credenciales de migración solo en su paso y las de testing solo en el de PHPUnit. El proceso de Laravel utiliza la identidad app. En cada clúster nuevo, ejecutar los archivos con `psql -X -d postgres -f docker/postgres/01-roles.sql`, después `02-databases.sql` en la misma base y `03-runtime.sql` en `support_desk` inmediatamente después de las once migraciones iniciales. En una instalación existente que ya superó ese punto, las migraciones pendientes contienen sus propios cambios de permisos. Usar la identidad indicada en cada paso. En el host de desarrollo no se montan scripts como inicializadores automáticos del volumen de trabajo.

En una instalación vacía con migraciones posteriores, desde `backend` seleccionar primero los once archivos originales para la conexión OWNER. El patrón cubre los identificadores `000000` a `000010`.

```powershell
$baseline = @(Get-ChildItem database/migrations -File | Where-Object Name -Match '^0001_01_01_0000(0[0-9]|10)_.*\.php$' | Sort-Object Name)
if ($baseline.Count -ne 11) { throw 'Expected the eleven baseline migrations' }
$paths = @($baseline | ForEach-Object { '--path=database/migrations/' + $_.Name })
php artisan migrate --env=migration @paths
if ($LASTEXITCODE -ne 0) { throw 'Baseline migration failed' }
```

Aplicar entonces el manifiesto base mediante psql como OWNER o ADMIN en desarrollo. Si termina correctamente, ejecutar `php artisan migrate --env=migration` para las posteriores y `php artisan migrate --env=testing` como TEST en la base de pruebas. Al introducir una migración que cambie los permisos esperados, versionar también la comprobación de catálogo que los verifica.

## Recuperación

Al restaurar el lote posterior a la rotación en un clúster nuevo, verificar su manifiesto y el destino aislado. Restaurar los globales teniendo en cuenta la colisión con el rol de bootstrap existente y abrir una sesión administrativa independiente. Aplicar el archivo privado `maintenance-acl.sql` y restaurar ambas bases con `pg_restore --exit-on-error --create`. En PostgreSQL 17, `pg_dumpall --globals-only` omite las ACL de base de datos y la exportación de esquema del clúster ensayada omitió las de `postgres` y `template1`. El archivo complementario restablece propietario y retirada de acceso de `PUBLIC` en esas dos bases. Contrastar las cinco ACL de base, verificar el catálogo y establecer credenciales de roles por un canal privado antes de reabrir consumidores.

Los permisos sobre objetos nuevos se calculan para el rol creador. Por eso importa ejecutar las migraciones con la identidad prevista y mantener el manifiesto de permisos de runtime. [Privilegios por defecto en PostgreSQL 17](https://www.postgresql.org/docs/17/sql-alterdefaultprivileges.html).

Si falla una fase, pausar las siguientes y mantener detenidos los escritores. El bootstrap de roles, la configuración de permisos por base y el manifiesto tienen límites transaccionales distintos. Una base recién creada o una fase anterior correcta puede persistir. Reconectar como administrador, comparar propietarios, ACL y logins con el inventario y corregir únicamente el paso fallido. Si falla el acceso del backend, revisar también la identidad de los workers, el puerto y la configuración cacheada antes de ampliar privilegios.

Si se pierde acceso con una credencial nueva, utilizar la segunda sesión administrativa para asignar una credencial privada nueva y verificarla por TCP. Si los recuentos cambian de forma inesperada, detener el corte, preservar el volumen original y diagnosticar en la restauración aislada. Cualquier restauración sobre datos de trabajo requiere una decisión posterior con la autora. La recuperación cotidiana no requiere borrar `postgres_data`.
