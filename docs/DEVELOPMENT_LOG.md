# Diario de desarrollo y punto de reanudación

Actualizado el 29-11-2026. El historial de integración procede de Git y de los resultados de terminal conservados por la autora. La auditoría posterior contrastó el checkout y las bases en lectura. El bloque documental registra las decisiones tomadas después de la auditoría.

## Historial confirmado en main
- `d24b42b` — chore: initialize project structure.
- `42c3a38` — feat: add initial database schema. PR #1; 11 migrations, PostgreSQL y constraints verificados manualmente, reconstrucción inicial.
- `9fa29dc` — feat: implement domain models and demo data. PR #2; 8 enums/8 models/8 factories/DemoSeeder; 4 tests y 34 aserciones del dominio; dataset verificado. Puerto PostgreSQL limitado a localhost.
- `cf43d65` — feat: implement secure SPA authentication. PR #3; Sanctum 4.5.0, 8 tests de autenticación (33 aserciones), PostgreSQL test separado. Actualización Laravel 13.31.0 -> 13.44.1 y dependencias: 17 avisos en 7 paquetes -> 0 avisos conocidos según Composer audit completo y --no-dev; 14 tests/69 aserciones en 2.83 s. Datos demo conservados (54 tickets/12 usuarios). .env y .env.testing ignorados y no rastreados. Validación cookies/CSRF en navegador aún pendiente.
- `150bca1` — feat: implement ticket authorization and access policies. PR #4; TicketAccess y 4 Policies; 8 tests nuevos/121 aserciones. Suite completa: 22 tests/190 aserciones/4.10 s. Main sincronizada con origin/main y árbol limpio; feature/authorization eliminada tras squash.
- `091398c` — docs: establish project context and development roadmap. PR #5 integrado por squash. Es la base de la rama de Security Hardening.

## Auditoría de traspaso del 28-11-2026

- **Git.** La rama activa `docs/project-context`, `main` y la referencia local `origin/main` apuntaban a `150bca1`. Al iniciar la auditoría, `AGENTS.md` y los siete documentos de `docs/` estaban sin seguimiento. El índice estaba vacío. El remoto no se consultó.
- **Implementación.** Se localizaron 11 migraciones, 8 enums, 8 modelos, 8 factories, autenticación Sanctum, `TicketAccess` y 4 Policies. El checkout carecía de las Actions, servicios y pruebas de workflow. PHP CLI informó 8.4.25. El lock de Composer fija Laravel 13.44.1, Sanctum 4.5.0 y PHPUnit 12.5.35.
- **Testing.** Hay 8 casos de autenticación, 8 de autorización, 4 de modelos y 2 de ejemplo. La última ejecución acreditada sigue siendo la de `150bca1`, con 22 tests superados y 190 aserciones en 4,10 s. La auditoría verificó el destino efectivo de PHPUnit mediante consultas de solo lectura. Los recuentos y permisos observados están en [DATABASE.md](DATABASE.md).

| Hallazgo en la base auditada | Trabajo pendiente |
|---|---|
| Contraseña literal de PostgreSQL en Compose versionado | Externalizar los valores reales y rotar sobre el volumen existente |
| El rol de testing es superusuario y puede conectar a desarrollo | Separar roles y verificar rechazo efectivo por PostgreSQL |
| Las dos clases de pruebas que escriben verifican el destino después de `parent::setUp()`. El XML carece de `force` en las variables de destino | Revisar la precedencia y mover la defensa común antes de los traits |
| `AuthenticatedUserResource` comprueba actividad del departamento, `TicketAccess` solo la de la membresía | Unificar el criterio y probar derechos independientes y reactivación |
| `CategoryFactory::childOf()` resuelve el parámetro como `Database\Factories\Category` porque falta importar el modelo | Corregir el tipo y añadir una regresión padre/hija |
| `.env.example` selecciona SQLite, `composer setup` llama a `migrate --force` y `DatabaseSeeder` crea una cuenta activa con la contraseña fija de la factory | Adaptar la instalación a PostgreSQL y eliminar esa creación automática |

## Bloque documental y punto de reanudación

El 28-11-2026, en `docs/project-context`, se actualizaron `AGENTS.md`, el README raíz y los siete documentos de contexto. Se acordaron las reglas sobre departamentos inactivos, mensajes de cambio de estado, validación de toda la jerarquía de categorías y acceso al historial transferido. Véanse [DOMAIN_RULES.md](DOMAIN_RULES.md) y las decisiones ADR-16 a ADR-20 en [DECISIONS.md](DECISIONS.md). Al cierre, el README figura modificado y los ocho archivos de contexto siguen sin seguimiento. No se ejecutaron pruebas ni se realizaron commits.

En la revisión previa al PR documental se acordó ADR-21. La administración del clúster, las migraciones de desarrollo, el backend y las pruebas tendrán identidades separadas. Los nombres propuestos y los criterios de verificación se recogen en [DATABASE.md](DATABASE.md). El inventario del clúster y la transición del volumen corresponden a la fase posterior de hardening.

La autora confirmó la recuperación de `support-desk-ticket-workflow.zip`, con 11 Actions, 3 servicios y 12 casos en `TicketWorkflowTest`. La revisión de compatibilidad del paquete, su integración y la ampliación de cobertura siguen pendientes. La cifra de 34 casos del traspaso era una estimación anterior al hardening.

Al cerrar el bloque documental se acordó integrar el PR, inventariar PostgreSQL y completar Security Hardening antes de revisar el ZIP de `feature/ticket-workflow`. El [roadmap](ROADMAP.md) conserva ese orden.

## Incidencias ya resueltas
- WSL2 no arrancaba por configuración de componente Windows; Docker Desktop funciona sobre WSL2.
- PowerShell bloqueaba npm.ps1; se utilizó npm.cmd. No relajar política global.
- DemoSeeder rechazó contraseña corta antes de insertar; con contraseña local válida se generaron datos. No documentar valor. No confundir errores Tinker multiline con fallos del dominio: ejecutar cadenas de métodos en una línea.
- Tras squash, warning de git branch -d no implica pérdida si el contenido está integrado; no repetir borrado cuando ya se eliminó.
- Composer interrumpido al instalar Sanctum; segundo intento completó. Auditoría de dependencias resuelta y suite verde.

## 29-11-2026 · Security Hardening, bloque A

PR #5 confirmado como integrado en `main` mediante squash `091398c`. Los árboles del squash y de `20b86b4` coincidieron íntegramente. Tras actualizar mediante fast-forward se eliminó la rama documental local, se depuró la referencia remota y se creó `feature/security-hardening` desde ese mismo commit.

Se centralizó la defensa de testing antes de los traits y se comprobó la precedencia de PHPUnit frente a variables heredadas por PHP. En Windows fue necesario fijar los tres valores de destino también en `$_SERVER`. Se unificó la elegibilidad departamental, se corrigió la factory hija y se retiraron el usuario automático del seeder y las migraciones implícitas de Composer. Los ejemplos y scripts de ADR-21 están preparados. El Compose activo y los archivos privados se conservaron.

La suite `tests/Unit` pasó con **13 casos y 64 aserciones**, con PostgreSQL en modo de transacción de solo lectura para el proceso. Incluye ocho casos de seguridad de configuración y ciclo de vida sin escrituras. Se validaron sintaxis PHP, configuración Composer y el modelo Compose alternativo. En ese momento la referencia de suite completa era la de `150bca1` (22 pruebas y 190 aserciones). Las regresiones de integración preparadas en este bloque se ejecutaron después en los dos ensayos.

## 29-11-2026 · Ensayo de transición y aprovisionamiento

En `feature/security-hardening` se respaldaron en lectura ambas bases y los globales sin contraseñas. Se restauró la copia en un clúster independiente y se aprovisionó un segundo clúster desde cero usando PostgreSQL 17.11. En ambos se verificaron las migraciones separadas, la matriz efectiva de ADR-21, el funcionamiento HTTP de Laravel con APP, las restricciones sobre objetos futuros y la recuperación de una concesión. Cada suite Feature pasó 20 pruebas y 222 aserciones. Cada suite completa pasó **33 pruebas y 286 aserciones**.

La copia admitió la rotación y retirada del login heredado y una recreación de contenedor conservando su volumen. Los dos contenedores temporales quedaron detenidos. La comparación final confirmó el contenido original, secuencias, esquema y privilegios, incluidos los 54 tickets y 12 usuarios demo. No se aplicó hardening a la instalación de trabajo. El [informe de ensayo](SECURITY_HARDENING.md) registra las incidencias, correcciones operativas y el siguiente paso sujeto a autorización.

## 29-11-2026 · Traspaso antes de la ventana real

**Git local.** `feature/security-hardening` carece de upstream. Su `HEAD`, `main` y la referencia local `origin/main` apuntan a `091398cbaa043b80ba4141cd8c12219a37f76699`. El índice está vacío. La implementación del bloque A, sus scripts de aprovisionamiento y este traspaso siguen sin commit. Abrir la siguiente sesión sobre este mismo checkout. Un clon de `main` omitiría estos cambios.

| Cambios al cierre | Dónde encontrarlos |
|---|---|
| 20 archivos rastreados modificados | `.gitignore`, `AGENTS.md`, el ejemplo de entorno del backend, Composer y PHPUnit, el recurso de autenticación, el modelo de membresía, `TicketAccess`, la factory de categorías, el seeder por defecto, las dos pruebas Feature de autenticación/autorización, `Tests\TestCase` y los siete documentos de contexto en `docs/` |
| 14 archivos sin seguimiento | `.env.example`, `backend/.env.migration.example`, `backend/.env.testing.example`, `compose.hardened.yaml`, los seis SQL de `docker/postgres/`, `DatabaseFixturesTest.php`, `DatabaseSetupProbe.php`, `DatabaseSafetyTest.php` y `docs/SECURITY_HARDENING.md` |

**Primer paso de la siguiente sesión.** Leer el [inventario, la evidencia de los dos ensayos y los diez pasos de la ventana real](SECURITY_HARDENING.md). Contrastar en lectura la rama, `git status --short --branch --untracked-files=all` y la identidad del destino. Confirmar con la autora el alcance de la ventana antes de pausar servicios, crear el nuevo respaldo, escribir en PostgreSQL, cambiar credenciales, recrear el contenedor o ejecutar pruebas. Conservar el volumen original, el lote privado del ensayo y los dos entornos temporales. Restaurar sobre el original, eliminar recursos o publicar cambios en Git requiere autorización expresa.

La suite completa de **33 pruebas y 286 aserciones por entorno** acredita el bloque A sobre la copia restaurada y sobre la instalación vacía. La aceptación del clúster de trabajo sigue pendiente. Este cierre fue documental, sin ejecutar pruebas ni intervenir en PostgreSQL. Después del corte y de su validación se retomará el ZIP de Ticket Workflow. Las [reglas de negocio](DOMAIN_RULES.md), los [ADR](DECISIONS.md) y el [roadmap completo](ROADMAP.md) siguen siendo la referencia para esa fase y las siguientes.

## 29-11-2026 · Aplicación real de ADR-21

Se retomó `feature/security-hardening` en `091398c`, sin upstream, con 20 archivos rastreados modificados, 14 sin seguimiento y el índice vacío. El inventario y las huellas de ambas bases coincidieron con el ensayo. Tras comprobar el nuevo lote mediante una restauración aislada, se aplicaron los cuatro roles, las ACL y las configuraciones privadas. La contraseña histórica quedó invalidada y el login heredado, deshabilitado. La recreación exclusiva de PostgreSQL conservó imagen, clúster y volumen.

La suite Feature pasó **20 pruebas y 222 aserciones**. La suite completa pasó **35 y 294** en `support_desk_test` como TEST. Se añadieron dos regresiones para rechazar un rol o un login administrativo antes de los traits. En ambas bases coincide el DDL estructural con el archivo previo. La suite conservó todas las filas de testing y avanzó ocho secuencias de esa base. Desarrollo conservó las once secuencias, los datos de tickets y sus relaciones. HTTP verificó CSRF, login, perfil, logout y denegación posterior usando APP. Los efectos se limitaron a la autenticación de una cuenta, una sesión anónima y dos entradas de caché.

Se acordó que los permisos de APP sobre objetos futuros se aplicarán como parte versionada de la migración, con concesiones por objeto y operación. Las copias y los tres volúmenes temporales se conservan. La decisión sobre rotar la contraseña demo comunicada durante la ventana queda abierta. Detalles de las incidencias y de la recuperación en el [informe del corte](SECURITY_HARDENING.md).

**Próximo paso.** Revisar con Auri el diff local, los resultados y la retención de copias. La rama sigue sin commit. Después de su revisión e integración, contrastar el ZIP recuperado de Ticket Workflow con las reglas y el esquema vigentes.

El cierre deja 22 archivos rastreados modificados y 14 sin seguimiento, con el índice vacío. Se verificaron la sintaxis de los 11 PHP modificados o nuevos, la configuración Composer, los ejemplos Compose y los archivos versionables. Las credenciales de Compose, Laravel, migraciones y PHPUnit permanecen en archivos privados ignorados.

## 29-11-2026 · Cierre de Security Hardening previo al PR #6

Con la revisión de la transición aceptada por la autora y Auri, se rotó la contraseña de las 12 cuentas identificadas mediante el inventario del seeder y la credencial anterior. Se verificaron las 12 antes y después de la transacción. El flujo HTTP incluyó el rechazo de CSRF ausente y de la contraseña retirada. Los campos de identidad, departamentos, membresías, tickets y relaciones conservaron su contenido. Los respaldos privados y los tres volúmenes temporales siguen conservados.

La revisión del diff completo detectó y corrigió la comprobación de privilegios del writer, el orden de arranque del runner paralelo, los drivers heredados por PHPUnit, la cobertura del verificador SQL y el orden de permisos para instalaciones nuevas con migraciones posteriores. Resultados definitivos en la instancia local: seguridad 14/51, Feature 20/222 y suite completa **39 pruebas / 308 aserciones**. Ambas auditorías Composer sin avisos. El [informe operativo](SECURITY_HARDENING.md#cierre-previo-al-pr-6) detalla severidades, efectos de la validación, recuperación y limitaciones.

Rama `feature/security-hardening`, base `091398c`, sin upstream, 23 archivos rastreados modificados y 14 sin seguimiento. El índice sigue vacío. Se preparó el texto del PR en inglés para revisión. Próximo paso: acordar los commits, publicar el PR #6 con autorización y, después de integrarlo, abrir `feature/ticket-workflow`.

## 29-11-2026 · Entrega de Security Hardening para el PR #6

La autora y Auri aceptaron el informe definitivo. Desde `091398c` se preparó la entrega en cuatro commits de base de datos, autorización, aislamiento de pruebas y documentación. El [informe de cierre](SECURITY_HARDENING.md#evidencia-de-cierre-del-pr-6) registra la restauración del nuevo lote posterior a la rotación y la ejecución de los SQL definitivos sobre una instalación vacía. La suite de esa instalación pasó **39 pruebas con 308 aserciones**. Una duodécima migración exclusiva del ensayo confirmó que un permiso revocado permanece revocado. El volumen original conservó las dos bases y la demo.

Se mantienen tres lotes privados y cinco entornos de verificación detenidos con sus volúmenes. La restauración confirmó la necesidad de guardar por separado las ACL de las bases de mantenimiento. La entrega corresponde a [PR #6 de Security Hardening](https://github.com/Avasidr/support-desk/pull/6). Queda pendiente su integración. El siguiente bloque funcional será revisar el ZIP recuperado en `feature/ticket-workflow` después de integrar el PR.

## 03-12-2026 · Ticket Workflow validado en la rama local

Se partió de un árbol limpio en `8464206`. Tras actualizar las referencias remotas, `main` avanzó por fast-forward a `bd2e845`. Su árbol Git coincide con el de la rama del PR #6. Se creó `feature/ticket-workflow` sobre esa base y se retiró la rama local de hardening.

Se revisaron los 15 archivos del ZIP externo y se conservaron las firmas de las once Actions, los tres servicios y los doce escenarios originales. La adaptación reutiliza la protección previa a los traits de `Tests\TestCase` y el scope departamental de ADR-17. La reclasificación de un ticket existente valida su categoría aunque el destino haya cerrado la admisión. La asignación comprueba la elegibilidad incluso si se vuelve a indicar la misma persona. La consulta de contenido aplica los permisos sobre la fila actual al ejecutarse, también para relaciones cargadas antes de una transferencia.

| Comprobación | Resultado |
|---|---|
| Antes de las escrituras | La configuración efectiva de PHPUnit conectó a `support_desk_test` con rol y login `support_desk_test_user`. PostgreSQL rechazó por TCP las mismas credenciales válidas para `support_desk`. |
| Casos específicos | Desde `backend`, `php artisan test --filter='TicketWorkflowTest\|TicketClaimConcurrencyTest'` pasó 20 pruebas y 192 aserciones. |
| Carrera de dos reclamaciones | Dos procesos PHP invocaron la misma Action con conexiones independientes. `pg_blocking_pids()` identificó al primer escritor como bloqueador del segundo. Tras el commit, la Policy denegó la segunda reclamación. Quedaron un responsable y una sola actividad de asignación. |
| Atomicidad | Un fallo inducido al actualizar el ticket después de insertar el mensaje y el historial revirtió ambas inserciones y conservó todos los campos originales del ticket. |
| Suite completa | `php artisan test` pasó 59 pruebas y 500 aserciones en 13,47 s en el clúster de trabajo. Al terminar, las ocho tablas de dominio de testing contenían cero filas. |
| Desarrollo | En dos lecturas con APP se cotejaron recuentos y huellas de las filas ordenadas por ID de las ocho tablas de dominio. Coincidieron 5 departamentos, 12 usuarios, 8 membresías, 18 categorías, 54 tickets, 99 mensajes, 189 actividades y 0 adjuntos. El catálogo confirmó los permisos efectivos de APP para las tablas y secuencias utilizadas. |

Próximo paso: revisión conjunta con Auri del diff, la carrera y los filtros de contenido, seguida de la autorización de commits y PR. Para la API quedan por acordar las respuestas ante recursos invisibles y la serialización de la cronología. La futura administración de catálogos y membresías deberá coordinar sus escrituras con las del workflow. Los respaldos y entornos temporales del hardening siguen reservados para la revisión acordada.

## 03-12-2026 · Revisión de entrega de Ticket Workflow

La autora y Auri aceptaron el informe de 59 pruebas y 500 aserciones. La revisión del PR añadió tres regresiones. Una recorre los 36 pares de estados a través de la Action, otra compara los metadatos exactos que recibe un solicitante y la tercera cubre un estado que el esquema admite: un ticket `OPEN` que ya tiene responsable. Confirmar al mismo responsable elegible ahora lleva ese ticket a `RECEIVED` y registra una sola transición, sin duplicar la asignación.

El ensayo de fallo de la doble reclamación detectó que el proceso principal podía esperar al auxiliar mientras todavía retenía la fila. La limpieza libera primero el bloqueo y espera al auxiliar antes de retirar sus fixtures. La sesión auxiliar también limita su espera de bloqueo. Se repitió la inyección de fallo después de observar la contención y antes del commit. Se verificaron la salida del proceso, el cierre de su conexión PostgreSQL y el recuento cero de las ocho tablas de dominio en testing.

En un PostgreSQL 17.11 desechable se reprodujo ADR-21 con las once migraciones, las cuatro identidades y los scripts de aprovisionamiento y verificación del repositorio. Antes de escribir se contrastaron el identificador de la instancia, el puerto de loopback y las identidades de la conexión. OWNER preparó el catálogo y los usuarios ficticios. Una conexión nueva con rol y login `support_desk_app` ejecutó las once Actions y dejó un ticket reabierto, tres mensajes y dieciocho actividades. `04-verify.sql` verificó la matriz de tablas, columnas, secuencias y propiedad. Las Actions leen usuarios, membresías, departamentos y categorías, bloquean e insertan o actualizan tickets e insertan mensajes e historial. Los INSERT utilizan las tres secuencias de esas tablas. Los permisos existentes fueron suficientes.

En la instancia de trabajo se verificó la denegación TCP de TEST a desarrollo. Pasaron 23 pruebas específicas con 338 aserciones y la suite completa de 62 pruebas con 646 aserciones en 10,36 s. Las huellas de las filas y los recuentos de las ocho tablas de dominio de desarrollo coincidieron antes y después, incluidos los 54 tickets y los 12 usuarios. Solo se utilizaron lecturas para comprobar desarrollo.

El siguiente bloque funcional tras integrar este PR es la API REST de tickets. La coordinación de escrituras concurrentes de membresías, categorías y departamentos queda pendiente para la fase de administración.

## 03-12-2026 · API REST de tickets validada localmente

GitHub confirmó el squash del PR #7 en `60f596a`. El árbol completo coincidió con `d2ffe35`. Tras el avance rápido de `main` se retiraron la rama local integrada y la referencia remota obsoleta. La implementación está en `feature/ticket-api`, pendiente de commit y publicación.

El contrato abarca 15 rutas de tickets y ocho de catálogos y filtros. Las once escrituras pasan por las Actions existentes. La API calcula la última actividad visible para evitar que una nota interna modifique la posición del ticket en la bandeja del solicitante. Las referencias usadas para filtrar proceden de tickets visibles. La jerarquía de selección se consulta desde raíces válidas. [Contrato para el frontend](API.md)

| Comprobación | Resultado |
|---|---|
| Antes de escribir | Writer y login `support_desk_test_user` en `support_desk_test`, guard previo a traits y denegación TCP explícita a desarrollo con la misma identidad |
| Referencia de partida | 62 pruebas, 646 aserciones |
| Nuevas pruebas HTTP | 11 pruebas, 224 aserciones. El listado de 25 filas y el de una fila ejecutaron el mismo número de consultas en la regresión |
| Suite completa secuencial | 73 pruebas, 870 aserciones, incluida la contención entre dos conexiones PostgreSQL |
| HTTP con privilegios APP | 23 rutas, login, logout, sesión en BD y rechazo 419 sin CSRF. El ticket terminó en `RECEIVED` tras reapertura. Identidad y login APP, sin CREATE en el esquema ni INSERT en usuarios |
| Desarrollo | Huella conjunta de las filas y recuentos en ocho tablas de dominio idéntica antes y después, con 54 tickets y 12 usuarios |
| Auditoría de Composer | `composer audit --locked` y `composer audit --locked --no-dev` finalizaron sin avisos de vulnerabilidad |

En el primer aprovisionamiento desechable, el guard de inventario detectó que la imagen había creado una base adicional con el nombre del administrador. Se repitió en un contenedor nuevo declarando `POSTGRES_DB=postgres`. El ensayo final usó PostgreSQL en memoria, puerto de loopback aleatorio y secretos propios. El servidor HTTP y su contenedor efímero se detuvieron al finalizar. Los entornos y respaldos anteriores se conservaron.

Se revisaron el índice único de ULID, los compuestos de colas, solicitante y visibilidad, y los de cronología por ticket y fecha. La búsqueda se limita al ULID exacto y al asunto. El patrón de subcadena del asunto y la ordenación por actividad visible pueden requerir trabajo proporcional al conjunto candidato. La demo y las regresiones funcionales no miden rendimientos de producción. Esta entrega utiliza el esquema y los privilegios existentes.

El próximo paso es revisar conjuntamente el diff y el contrato, especialmente las vistas de lector y gestor y la invalidación tras una transferencia. La publicación requiere autorización de la autora. Los adjuntos privados son el siguiente bloque funcional del roadmap.

## 03-12-2026 · Revisión de entrega de la API de tickets

La autora y Auri aceptaron la arquitectura y el contrato HTTP. La revisión de los 34 archivos de entrega contrastó las 23 combinaciones de método y ruta con `docs/API.md`, las Policies y los Resources. Las once escrituras siguen delegando en las Actions. Las opciones de asignación usan el mismo criterio de elegibilidad que el workflow.

Se acotaron los años al intervalo 0001–9999, la búsqueda a texto UTF-8 y los identificadores de escritura a valores numéricos enteros positivos. Una regresión compara los JSON completos del lector, incluidos los enlaces y los totales, antes y después de una nota interna. Otra comprueba que las entradas inválidas sobre un ticket oculto o inexistente reciben el mismo 404. Las pruebas de fechas cubren ambos extremos del día bisiesto en UTC y la búsqueda literal de `!`, `_` y `%`.

| Comprobación de cierre | Resultado |
|---|---|
| Pruebas HTTP de tickets | 15 pruebas, 285 aserciones |
| Suite completa secuencial | 77 pruebas, 931 aserciones en `support_desk_test` con `support_desk_test_user`. Se verificaron identidad del writer y rechazo TCP a desarrollo antes de las escrituras |
| HTTP con APP | Las 23 rutas, login, logout y un 419 sin CSRF se verificaron de nuevo en un PostgreSQL efímero. También pasaron los casos de fechas extremas, búsqueda literal, codificación inválida e identificador booleano. Reapertura final en `RECEIVED` |
| Demo | Coincidieron la huella y los recuentos de las ocho tablas de dominio antes y después, incluidos 54 tickets y 12 usuarios |

El rendimiento de la búsqueda por subcadena y la ordenación por actividad visible se medirá con datos de volumen representativo. La prueba E2E en navegador corresponde al bloque de la SPA. El próximo hito es la integración del PR de la API. A continuación se abordará la gestión privada de adjuntos.

## Plantilla para futuras sesiones
Fecha / rama / commit o PR / cambios / tests ejecutados y resultados / riesgos o decisiones / siguiente paso. Distinguir hechos, diseño y trabajo pendiente; registrar cambios en ROADMAP y DECISIONS cuando corresponda.

## 04-12-2026 · Adjuntos privados

El PR #8 quedó integrado por squash en `ce49768`. GitHub identificó `47cabe1` como cabeza del PR y los árboles Git de ambos commits coincidieron en `3a6e2c7`. Se actualizó main por avance rápido, se retiró la referencia remota obsoleta y se creó `feature/ticket-attachments`. La rama local de la API se retiró tras comprobar la igualdad. La suite base volvió a pasar con 77 pruebas y 931 aserciones.

| Verificación | Resultado |
|---|---|
| Aislamiento | Conexión TCP válida de TEST a `support_desk_test` y rechazo explícito a `support_desk`. PHPUnit verificó rol y login `support_desk_test_user` antes de los traits. El directorio privado de tests se resolvió bajo `storage/framework/testing`. |
| Formatos, autorización y consistencia | 32 pruebas nuevas, 148 aserciones. Incluyen límite exacto y exceso, fallos de disco, metadatos e historial, transacción exterior revertida, pérdida de acceso durante la escritura, FK compuesta, transferencia, lecturas invisibles y reconciliación de solo lectura. |
| Suite completa | 109 pruebas, 1079 aserciones, en un solo proceso. Pint pasó sobre todos los PHP nuevos. |
| PostgreSQL de desarrollo | APP dispone de las lecturas e inserciones y del uso de secuencias necesarios. Se confirmó ausencia de DELETE sobre adjuntos. Los permisos se conservaron. La huella combinada de filas de las ocho tablas de dominio fue idéntica antes y después. Se conservaron 54 tickets, 12 usuarios, 99 mensajes, 189 actividades y 0 adjuntos. El inventario de `storage/app` siguió conteniendo únicamente sus tres archivos de control de Git. |
| HTTP real | En una instalación PostgreSQL efímera se aplicaron las once migraciones iniciales con OWNER, el manifiesto base, las dos nuevas migraciones y la verificación de privilegios. El rol y login APP recorrieron las 23 rutas previas y las tres de adjuntos con sesión en BD y CSRF. Una carga de exactamente 10 MiB devolvió 201 y su descarga coincidió en SHA-256. Se verificaron Content-Disposition y nosniff, un DOCX válido y su rechazo como XLSX, un archivo de nota interna y los códigos 403, 404, 413, 419 y 422. Se cerraron servidor y contenedor. |

**Revisión crítica.** La primera suite completa detectó que el contrato previo excluía un contador genérico. El campo final `visible_attachments_count` explicita el alcance y conserva la regresión existente. La protección de la descarga incluye los archivos con tamaño incoherente. El UUID de la API evita publicar la secuencia SQL. Para Office se acotó también la lectura XML y se separó la detección del MIME enviado por el cliente. Se corrigió el selector PowerShell de las once migraciones originales de instalación y se comprobó su recuento. El [contrato](API.md#adjuntos-privados) y el [diseño](ARCHITECTURE.md#almacenamiento-privado-y-recuperación) recogen recuperación, restricciones de formato, configuración de PHP y persistencia.

**Archivos creados** (rutas relativas a backend salvo indicación).

- Dominio y almacenamiento: `app/Actions/Tickets/UploadTicketAttachment.php`, `app/Services/Attachments/AttachmentFormat.php`, `app/Services/Attachments/OfficePackage.php`, `app/Console/Commands/ReconcileAttachments.php`.
- HTTP: `app/Http/Controllers/Tickets/TicketAttachmentController.php`, `app/Http/Requests/Tickets/UploadAttachmentRequest.php`, `app/Http/Resources/TicketAttachmentResource.php`.
- PostgreSQL: `database/migrations/2026_12_03_000000_allow_attachment_activity.php`, `database/migrations/2026_12_03_000001_add_public_id_to_ticket_attachments.php`.
- Verificación e instalación: `tests/Feature/TicketAttachmentTest.php`, `tests/Unit/AttachmentFormatTest.php`, y `docker/php/attachments.ini` desde la raíz del repositorio.

**Archivos modificados.**

- Backend: `app/Enums/TicketActivityType.php`, `app/Services/Tickets/TicketWorkflow.php`, `app/Http/Controllers/Tickets/TicketTimelineController.php`, `app/Http/Resources/TicketActivityResource.php`, `TicketDetailResource.php` y `TicketMessageResource.php` en ese mismo directorio, `app/Providers/AppServiceProvider.php`, `config/filesystems.php`, `routes/api.php` y `tests/TestCase.php`.
- Documentación: `AGENTS.md`, `README.md`, `docs/API.md`, `docs/ARCHITECTURE.md`, `docs/DATABASE.md`, `docs/DECISIONS.md`, `docs/DEVELOPMENT_LOG.md`, `docs/DOMAIN_RULES.md`, `docs/PROJECT_CONTEXT.md`, `docs/ROADMAP.md` y `docs/SECURITY_HARDENING.md`.

**Reanudación.** Revisar la entrega con la autora y Auri. Las dos migraciones están verificadas en testing y en la instalación desechable. Para activar adjuntos en desarrollo queda pendiente aplicarlas con OWNER y configurar los límites del SAPI que servirá la API. Acordar la persistencia y el respaldo conjunto del volumen y PostgreSQL antes de desplegar. Los siguientes bloques funcionales son notificaciones persistentes, correo asíncrono y eventos en tiempo real mediante canales privados.

## 04-12-2026 · Activación y cierre de adjuntos

La autora y Auri aceptaron el diseño. La revisión de los archivos versionables incluyó los filtros SQL, las Policies y el momento de reautorización tras escribir en disco, el vínculo compuesto con el mensaje, las actividades, los contadores visibles, la paginación, los límites MIME/Office y la compensación de errores. Se corrigieron dos comportamientos observados en el cierre.

- PHP puede normalizar dos partes de archivo con el mismo nombre antes de que intervenga Laravel. El SAPI limita a una parte de archivo y el punto de entrada captura el rechazo temprano. En HTTP real, dos nombres iguales y dos distintos devolvieron 422, con cero metadatos persistidos en ambos casos. El perfil oculta los avisos de arranque en la respuesta.
- El adaptador local podía crear la raíz al abrir el disco para reconciliar. Ahora se crea bajo demanda. Una regresión comprueba que una consulta sobre una instalación vacía conserva la ausencia del directorio. Otra ejecuta el diagnóstico entre la copia y el registro SQL: observa la referencia pendiente, conserva el archivo y la siguiente comprobación pasa después del alta.

**Migración de desarrollo.** Se identificaron el clúster original, el contenedor saludable en loopback y su volumen `support-desk_postgres_data`. El writer OWNER llegó por TCP a `support_desk`. La revisión de las once migraciones registradas, el SQL de ensayo y los SHA-256 de los dos archivos confirmaron el alcance. El lote privado `20261204-attachments-9ead4cb7` incluye el dump custom de desarrollo, un ZIP del almacenamiento vacío y su manifiesto SHA-256. Se restauró el dump en otro clúster efímero y coincidieron las 17 tablas y las 11 secuencias. El primer intento de restauración encontró el socket transitorio de inicialización. La verificación definitiva esperó el listener TCP del proceso final y utilizó el mismo lote.

Tras reconfirmar la huella y la ausencia de clientes de BD, OWNER aplicó las dos migraciones en una transacción. Quedaron en el lote 2, con 13 migraciones registradas. PostgreSQL confirmó el CHECK ampliado de actividades, UUID con valor por defecto, obligatoriedad y unicidad. El verificador de privilegios de ADR-21 pasó antes y después. APP conservó SELECT/INSERT en adjuntos, uso de la secuencia y denegación de DELETE. Coincidieron las huellas de las ocho tablas de dominio. El inventario final fue 54 tickets, 12 usuarios, 5 departamentos, 8 membresías, 18 categorías, 99 mensajes, 189 actividades y 0 adjuntos.

**Verificación definitiva.** El nuevo lanzador sirvió PHP en loopback con 10 MiB por archivo, 11 MiB por petición, máximo un archivo y 128 MiB de memoria. Una sonda HTTP transitoria comprobó el temporal de subida de Windows, la escritura en la raíz privada y el estado 200 del backend. La raíz de adjuntos tiene ACL restringida, quedó vacía y la reconciliación real devolvió cero hallazgos. El php.ini global permaneció intacto.

La suite específica pasó **35 pruebas / 161 aserciones** y la completa **112 / 1092** después de confirmar el writer TEST y el rechazo TCP de TEST a desarrollo. En PostgreSQL desechable APP recorrió las 26 rutas con sesión/CSRF, comprobó la descarga de 10 MiB con SHA-256 idéntico, la distinción DOCX/XLSX, el mismo 404 para archivo interno o ausente y los rechazos 403, 413, 419 y 422. La configuración de Composer y la sintaxis del lanzador fueron verificadas.

**Próximo paso.** Revisar el PR de `feature/ticket-attachments` antes de integrar. Continúan pendientes las notificaciones persistentes, el correo asíncrono y los eventos en canales privados con Laravel Reverb. El cliente Vue podrá representar el progreso y reintentar cada archivo según el contrato. La reconciliación compara tamaños y referencias. El checksum por adjunto, el análisis de malware y la operación de respaldo coordinado del futuro despliegue quedan documentados en arquitectura.

## 04-12-2026 · Notificaciones, correo asíncrono y canales privados

**Git.** El PR #9 se integró por squash en `7119ddf`. Se cotejó el árbol completo con `95ca31f` antes de eliminar la rama local de adjuntos y limpiar su referencia remota. `feature/ticket-notifications` parte del mismo commit que main. Entrega local para revisar con Auri.

**Diseño.** La autora y Auri confirmaron la distinción entre el estado actual que puede consultar un lector y la actividad que justifica cada aviso. El workflow registra las notificaciones y el trabajo duradero en su transacción PostgreSQL. Solo el worker abre los transportes. Los cuatro endpoints de bandeja y los dos de tiempo real se añaden a las 26 rutas de tickets y tres de autenticación. La matriz y las garantías constan en [dominio](DOMAIN_RULES.md#destinatarios-y-visibilidad-de-las-notificaciones), [API](API.md#notificaciones-y-sincronización-de-la-spa) y [arquitectura](ARCHITECTURE.md#notificaciones-correo-y-reverb).

| Comprobación | Resultado observado |
|---|---|
| Aislamiento de PHPUnit | Writer en support_desk_test con rol y login support_desk_test_user. Rechazo TCP a support_desk por privilegio con la misma credencial válida. Ejecución secuencial |
| Suite previa y definitiva | Referencia 112/1092 reproducida. Suite final **138 pruebas, 1203 aserciones**. Unit 53/139, Feature 85/1064. Cero fallos y errores |
| Atomicidad real | Con cuatro sesiones abiertas, APP creó un ticket privado dentro de una transacción exterior. El writer vio un aviso y tres trabajos. Un proceso independiente ejecutó el worker antes del commit. El rollback retiró ticket, aviso y trabajos; los cuatro sockets y Mailpit quedaron sin entregas |
| Correo y Reverb reales | Cuatro cuentas ficticias iniciaron sesión con Sanctum y CSRF, solicitaron firma para su socket y se suscribieron por WebSocket. La firma de un canal ajeno devolvió 403. Mailpit recibió el correo dirigido al miembro correcto, con enlace a la SPA y contenido neutro. Los clientes recibieron únicamente el alcance de invalidación |
| Fallos y recuperación | Se dirigió el worker a puertos de transporte sin servicio. Tras cuatro intentos, había cinco trabajos fallidos, un ticket y un aviso confirmado. En esta base efímera se adelantaron las fechas de disponibilidad entre intentos. Tras corregir los puertos y reintentar por UUID, se recibió un correo y cuatro invalidaciones. La ejecución terminó sin trabajos pendientes ni fallidos |
| Visibilidad | Las notas internas quedaron fuera de los sockets de los lectores. Se transfirió con correo y broadcasting pendientes para el equipo anterior, se comprobó la revocación y se subió por HTTP multipart un archivo de la nueva nota interna. El antiguo equipo vio cero adjuntos y obtuvo 404 al descargar el UUID real. También se cambió la sesión o la actividad de la cuenta entre la escritura y la entrega. El socket que seguía abierto dejó de recibir avisos |
| PostgreSQL y demo | El ensayo reprodujo el aprovisionamiento y la matriz de privilegios de ADR-21. OWNER creó el esquema y los usuarios ficticios del ensayo. APP fue el rol y login de API y workers. No hubo migraciones ni permisos nuevos. El volumen de trabajo conserva 13 migraciones, 54 tickets, 12 usuarios, 99 mensajes, 189 actividades y cero adjuntos. Coincidieron huellas de las ocho tablas de dominio y de notifications, jobs y failed_jobs. Reconciliación de lectura con cero hallazgos |
| Dependencias | Laravel Reverb 1.14.0 y sus doce dependencias nuevas. Ninguna versión previa cambió. Composer validó el manifiesto y ambas auditorías del lock terminaron sin avisos. Mailpit 1.34.1 en perfil opcional, sin servidor Redis |

**Revisión crítica.** Se añadió una comprobación conjunta del archivo, su mensaje padre y la actividad de alta, también para consultas y entregas antiguas. La doble prueba de origen separa el host admitido por Reverb del origen completo autorizado por Laravel. El ensayo comprueba la marca de su base efímera y los dos writers antes de migrar. Los contenedores, servicios y almacenamiento del ensayo fueron temporales y exclusivos de esa ejecución.

**Archivos afectados.** El dominio se integra en `TicketWorkflow`, `TicketAccess`, el scope de elegibilidad de `User` y los cinco servicios de `app/Services/Notifications`. HTTP comprende los controladores `NotificationController` y `ChannelController`, `ListNotificationsRequest`, `TicketNotificationResource`, `routes/api.php` y el tratamiento de errores de `bootstrap/app.php`. La entrega incorpora `SendTicketMail`, `RefreshTicketWorkspace`, `TicketUpdate` y dos plantillas. La configuración abarca Composer y su lock, `config/{broadcasting,mail,queue,reverb,ticket_delivery}.php`, `.env.example` y Compose. La validación incluye `phpunit.xml`, la limpieza de fixtures de concurrencia, `TicketNotificationTest`, `TicketChangeTest` y los dos archivos de `tests/Integration`. La continuidad se actualizó en README, AGENTS, contexto, API, arquitectura, dominio, base de datos, decisiones, roadmap y este diario.

**Reanudación.** Revisar el diff con la autora y Auri. La activación en desarrollo requiere configurar los transportes privados y arrancar sus procesos. El contrato de Echo está preparado para la SPA. El rendimiento con grandes audiencias y el proxy WSS corresponden a pruebas de despliegue. Los siguientes bloques funcionales son dashboard, estadísticas, métricas y administración de usuarios y catálogos.


## 04-12-2026 · Revisión y activación local de entrega

La autora y Auri aprobaron la matriz, el contrato HTTP y la escritura transaccional en PostgreSQL. Se revisó el diff completo desde el squash de adjuntos, incluidos los archivos nuevos. Se conservan las Policies en las Actions y se comprueba la visibilidad de las fuentes tanto en la bandeja como en el worker. La deduplicación se aplica por operación y persona. Los reintentos de entrega reutilizan el aviso existente.

- Se trata como fallo transaccional la cancelación de Eloquent al crear el aviso. La cola rechaza expresamente after_commit incompatible antes de registrar callbacks. Las regresiones cubren también sync y un segundo objeto de conexión al mismo destino. Los errores de red guardan un diagnóstico por servicio sin direcciones de correo ni URL firmada.
- PHPUnit secuencial en support_desk_test con rol y login support_desk_test_user, tras verificar la denegación TCP a desarrollo. Pasaron 142 pruebas con 1223 aserciones. Se comprobó también que recuperar una membresía vuelve a mostrar el aviso original.
- El ensayo efímero abrió cinco sesiones Sanctum de cuatro usuarios y siete sockets. Se probaron CSRF (419), canal ajeno (403), dos pestañas del actor, dos pestañas de una sesión y otro login independiente, marcado con señal inbox, logout selectivo, caducidad, desactivación, transferencia, silenciamiento de contenido interno y acceso al adjunto. Un worker independiente con APP no vio filas de la transacción exterior. Tras el rollback no hubo correo ni señales. Con los dos transportes caídos, cinco trabajos agotaron sus cuatro intentos. Tras reintentar por UUID, se recuperaron un correo y cuatro invalidaciones de usuario. Las colas terminaron vacías.
- En desarrollo, copia privada cifrada y verificada con DPAPI de Windows, credenciales nuevas para Reverb y depuración desactivada. APP validó el mismo objeto pgsql para la cola. Antes de iniciar el worker se contaron cero filas en notifications, jobs y failed_jobs. Mailpit sin relay en 127.0.0.1 (1025/8025), Reverb en 8080 y API en 8000. Se verificaron salud HTTP, saludo SMTP sin enviar correo, reinicio y arranque repetido con los mismos PID. La API y Reverb respondieron 200, Mailpit estaba listo y conservaba cero mensajes.
- Volumen original support-desk_postgres_data, clúster 7685432364050780198 saludable y 13 migraciones. Se compararon las huellas de las ocho tablas de dominio y de las tres de entrega. Coincidieron con la captura previa. Recuentos de 54 tickets, 12 usuarios, 5 departamentos, 8 membresías, 18 categorías, 99 mensajes, 189 actividades y 0 adjuntos. Reconciliación privada con cero hallazgos. Toda escritura de dominio del ensayo se hizo en su clúster desechable.
- Composer validó el manifiesto en modo estricto y ambas auditorías del lock pasaron. Pint pasó sobre el PHP modificado y nuevo. El manifiesto de assets carece de lock npm versionado. Su resolución temporal, con scripts deshabilitados, pasó npm audit. El resultado corresponde a esa resolución. El presupuesto obligatorio sigue siendo 0 €.
- Windows carece de PCNTL. Operan los límites de red y la reserva PostgreSQL. Quedan la carrera entre la última autorización y el envío, los duplicados externos en resultados ambiguos y la medición del coste con grandes audiencias. La SPA deberá recuperar datos por la API tras reconexión. Véanse [operación](ARCHITECTURE.md#operación-local) y [contrato](API.md#notificaciones-y-sincronización-de-la-spa).

El próximo bloque funcional es dashboard, estadísticas y métricas autorizadas. Le seguirá la administración de usuarios, departamentos, membresías y categorías.

## 04-12-2026 · Dashboard, estadísticas y métricas

Se verificó en GitHub el squash del PR #10 en `4ec85d6` y la equivalencia del árbol con `e007ea2`. Tras el fast-forward de main se creó `feature/dashboard-metrics` y se retiró la rama local integrada. Se añadieron dos rutas GET de solo lectura con alcances personal, departamental y global. Cada consulta agrega en PostgreSQL la cartera autorizada y expone muestras y segundos. El histórico usa las actividades públicas del ciclo para conservar los cierres de tickets reabiertos. [API](API.md#dashboard-y-estadísticas) · [Fórmulas](DOMAIN_RULES.md#poblaciones-y-cálculo-de-métricas)

- PHPUnit secuencial en `support_desk_test` como `support_desk_test_user`, con denegación TCP verificada a desarrollo. Pasaron 6 pruebas específicas con 89 aserciones y la suite de 148 pruebas con 1312 aserciones. Se cubrieron límites UTC, cierres repetidos, muestra incompleta, transferencia, inactividad, asignación, cohortes vacías y estabilidad ante una nota con adjunto interno.
- Desde backend, `node tests/Integration/delivery.mjs --dashboard` aprovisionó PostgreSQL efímero, comprobó la marca aislada y los roles y validó los dos endpoints mediante HTTP y sesiones Sanctum con APP restringido. Cinco cuentas ejercitaron los tres alcances. El ensayo creó un ticket privado, registró la primera respuesta y dos cierres con reapertura y transferencia, y comprobó los 403 y la pérdida de acceso del equipo anterior. Este modo prescinde de Mailpit, Reverb y workers.
- Desarrollo solo recibió lecturas. Una transacción READ ONLY contrastó el resumen y el histórico con la demo. Los 54 tickets se distribuyeron en 27 abiertos en gestión, 18 en espera y 9 cerrados, con 45 asignados y 9 libres. Primera respuesta media de 1886,67 s (45 muestras), resolución media de 7200 s (9 ciclos) y cero reaperturas. Coincidieron las huellas previas y posteriores de ocho tablas de dominio y las tres de entrega; se conservaron los 12 usuarios. Se utilizaron las 13 migraciones y los permisos existentes.
- La revisión de formato conservó la disposición compacta preexistente de `TicketPolicy`. Pint identifica en ella las mismas reglas pendientes que en main. El resto del PHP de la fase pasó la comprobación.

Pendiente de revisión del PR. La atribución histórica por equipo ejecutor, los SLA y el rendimiento a escala no forman parte de las cifras verificadas. El siguiente bloque será administración de usuarios, departamentos, membresías y categorías, con coordinación de sus escrituras concurrentes con Ticket Workflow.

## 04-12-2026 · Administración del backend

Verificado el PR #11 integrado por squash en c4b8c4d con el árbol 40ed75d9 de 15a30fe. Main avanzó por fast-forward. Se retiró la rama local integrada y se creó feature/administration.

- Cuatro catálogos bajo /api/admin, auditoría transaccional, protección del último ADMIN y bloqueos compartidos con el workflow. La autora confirmó la baja inmediata con conservación de la asignación.
- TEST recibió denegación TCP a desarrollo. La conexión de escritura confirmó support_desk_test y support_desk_test_user como rol y login. PHPUnit secuencial pasó 156 pruebas con 1380 aserciones. Tres carreras usaron escritores independientes y pg_blocking_pids para verificar la contención antes del commit.
- Desde backend, node tests/Integration/delivery.mjs --administration crea un PostgreSQL efímero, aplica las migraciones con OWNER y comprueba permisos efectivos. APP recorrió la administración por HTTP con Sanctum y CSRF. Hubo invalidaciones privadas en el socket de la cuenta afectada y silencio en el de una cuenta ajena. Un reset retiró la sesión y un trabajo pendiente dejó de alcanzar el socket antiguo.
- La comprobación de desarrollo fue de lectura con APP y el estado de migraciones se consultó con OWNER. Se observaron 54 tickets, 12 usuarios y 13 migraciones aplicadas. La migración 14 queda pendiente de aprobación. Coste adicional 0 €.
- Próximo paso: revisión del PR y activación coordinada con la autora. Después, revisar el diseño original para Vue. La recepción de una señal por el navegador en producción y el rendimiento con catálogos grandes siguen pendientes.

## 04-12-2026 · Activación de administración y seguimiento de asignaciones

La autora y Auri aprobaron las reglas administrativas. GitHub confirmó el squash del PR #12 en e070aae con árbol idéntico al de 9932c85. El indicador faltaba en ese árbol. La rama de seguimiento añade assignee_ineligible al listado y detalle, y un filtro positivo limitado a los destinos supervisados. Regresión específica de 32 aserciones y suite completa de 157 pruebas con 1412 aserciones, exclusivamente en support_desk_test con rol y login TEST. PostgreSQL rechazó la conexión TCP de TEST a desarrollo antes de probar y después de la activación.

En el clúster 7685432364050780198, volumen support-desk_postgres_data, dev.ps1 detuvo API, Reverb, worker y Mailpit. El respaldo privado 20261204-admin-a78f5ade contiene el dump de support_desk y los dos directorios de almacenamiento privado. Se restauró la base en PostgreSQL efímero sin red, se extrajo el archivo de almacenamiento y se cotejaron las huellas de todas las tablas y archivos. Las dos sesiones existentes eran anónimas y compatibles con la versión cero.

El writer de Laravel confirmó base support_desk, rol y login support_desk_owner en loopback. Solo estaba pendiente 2026_12_04_000000_enable_administration. El archivo coincidió con el validado en el PR. Se aplicó por ruta explícita como migración 14 del lote 3. Las comprobaciones de permisos efectivos de 04-verify.sql pasaron con OWNER y TEST en sus bases respectivas. Las 12 cuentas arrancaron con session_version cero y la auditoría vacía. Coincidieron las huellas del contenido previo de las 17 tablas, incluidas las sesiones, los 54 tickets y los 12 usuarios. El único cambio de filas preexistentes previsto por el esquema es la nueva columna de versión.

Tras el arranque con dev.ps1, API y Reverb respondieron 200 en /up y Mailpit 200 en /readyz. PostgreSQL y Mailpit estaban saludables. Un único worker usaba APP con cero trabajos pendientes y cero fallidos. Una consulta READ ONLY con APP encontró cero asignaciones no elegibles en la demo. Los casos positivos se ejercitaron en testing. El siguiente paso es revisar el PR de seguimiento y después el diseño original para Vue.

## 05-12-2026 · SPA de Support Desk

Se comprobó que `ad4ef95` y el squash del PR #13, `d2ba65a`, tienen el mismo árbol. `main` avanzó por fast-forward, se retiró la rama local integrada y se creó `feature/frontend`. La autora pidió una identidad propia de herramienta de trabajo, con Slate e Índigo y preferencia clara, oscura o del sistema.

- La SPA integra la sesión Sanctum, los tres alcances del panel, el listado y el workflow, los adjuntos privados, la bandeja y los cuatro catálogos de administración. La API sigue verificando permisos y transiciones en cada petición. [Contratos y pantallas](FRONTEND.md)
- Pinia mantiene identidad y tema. TanStack Query gestiona lecturas privadas en memoria. Los cambios de identidad o permisos cancelan y vacían esa caché. Los eventos Echo agrupan relecturas. Los formularios de ticket conservan sus entradas en memoria mientras se comprueba el permiso y se ocultan durante la comprobación.
- Pasaron typecheck, ESLint, build y 4 pruebas de Vitest. Las auditorías npm y Composer del lockfile completo y de producción devolvieron cero avisos. PHPUnit pasó 157 pruebas con 1412 aserciones. Antes se comprobó el writer `support_desk_test / support_desk_test_user` y el rechazo TCP de TEST en desarrollo.
- Pasaron los dos escenarios Playwright en Edge con APP restringido. Se ejercitaron solicitante, agente, supervisor, administrador y lector. El recorrido autenticó con cookies y CSRF, ejecutó las once operaciones del workflow, comprobó la visibilidad de notas y adjuntos, recibió eventos WebSocket y verificó la revocación y la salida. La suite comprobó también administración de departamentos, la restricción del último ADMIN, el restablecimiento de contraseña y la navegación a 390 y 768 px. El ensayo usó su propio build y almacenamiento y terminó sin trabajos registrados como fallidos.
- La SPA quedó servida en `127.0.0.1:5173`. La API en 8000, Reverb en 8080 y Mailpit en 8025 respondieron 200. PostgreSQL y Mailpit estaban saludables y el worker de desarrollo estaba activo. Las consultas en lectura confirmaron 54 tickets, 12 usuarios y 14 migraciones aplicadas.

El siguiente paso de producto es revisar con Auri rutas, tablas y tokens Slate e Índigo desde la aplicación local. Quedan pendientes lectores de pantalla, una matriz de navegadores más amplia, dockerización completa y despliegue. [Arranque y comprobaciones](FRONTEND.md)

## 05-12-2026 · Ajustes de interfaz tras la revisión con Auri

Se conservó la SPA de `feature/frontend` y se cambió el acento a Violet. Se separaron tarjetas y tablas según la vista, el resumen del alta, las estadísticas bajo demanda, las columnas del detalle y el panel de notificaciones. El detalle conserva los mismos componentes en escritorio y móvil. Cada vista consume la API de Support Desk.

La pestaña Compartidos usa `shared=1` antes de paginar. El filtro reutiliza el mismo criterio de visibilidad departamental y de organización de las lecturas normales y devuelve tickets de otros solicitantes. La regresión comprueba departamento de origen, visibilidad privada, exclusión de tickets propios, ADMIN sin departamento y paginación.

Pasaron typecheck, ESLint, build y 4 pruebas de Vitest. Laravel pasó 158 pruebas con 1.425 aserciones tras verificar el writer TEST y su rechazo TCP en desarrollo. La SPA y la API locales respondieron 200. [Guía de la SPA](FRONTEND.md#revisión-de-interfaz-con-auri)

Pasaron los dos escenarios Playwright en Edge con APP restringido. Además del recorrido funcional, comprobaron el resumen del alta, la campana y su cierre con Escape, el lateral sticky en escritorio, la selección de panel en móvil, la pestaña Compartidos y el acceso al histórico desde el resumen del dashboard. El próximo paso es la revisión visual de esta versión con Auri en `127.0.0.1:5173`.

## 05-12-2026 · Ajuste final del espacio de soporte

GitHub confirmó el squash del PR #15 en `ca0b866`, con árbol idéntico al de `ee3cf2c`. `main` avanzó por fast-forward y se creó `feature/frontend-final-polish`.

- La repetición de «Cargando…» venía de reiniciar todos los datos del espacio al sincronizar y de exigir una respuesta nueva cada vez que se montaba el detalle. El guard ya agrupaba la restauración de sesión. Se conservan las respuestas durante relecturas ordinarias y se acotan las consultas afectadas por un evento. Las revocaciones, reconexiones y denegaciones retiran las instantáneas y vuelven a aplicar la autorización de Laravel. Se unificó el refresco periódico cuando Echo está desconectado.
- El panel conserva las métricas por alcance y periodo y muestra solicitudes propias o la cola operativa con el listado compartido. El histórico usa un eje UTC y representa los intervalos sin actividad con cero. La cola excluye cerrados en SQL antes de paginar y ofrece un filtro explícito para consultarlos. El formulario mantiene `PRIVATE`, expone rutas de categorías, muestra la prioridad de `TicketPriorityResolver` y registra los adjuntos de forma individual tras el alta. [Guía y contratos](FRONTEND.md#ajuste-final-de-la-spa)
- Node 24.19.0, npm 11.0.0, PHP 8.4.25, Laravel 13.44.1 y PostgreSQL 17.11. Pasaron typecheck, ESLint, build, 5 pruebas Vitest y Pint en los archivos PHP afectados. `TicketApiTest` pasó 19 pruebas con 363 aserciones. La suite PHPUnit secuencial pasó 160 pruebas con 1458 aserciones. Antes se comprobó el writer `support_desk_test / support_desk_test_user` y el rechazo TCP de TEST en desarrollo. El ensayo aislado de administración verificó también la señal de revisión de acceso.
- Pasaron los tres escenarios Playwright en Edge con APP restringido. ADMIN, LEAD, AGENT y USER ejercitaron la sesión, la cola y la autorización. Una segunda pestaña recibió la revocación por Reverb, obtuvo un 404 y retiró la nota interna. Una relectura HTTP deliberadamente retenida conservó el panel y, al volver a él, se reutilizó su respuesta. La reconexión repitió la firma y recuperó el resumen. Se comprobó el tamaño de 412 × 915 px, los temas y el alta con una subida 201 y otra 422, conservando el ticket y el primer archivo.
- La SPA, API, Reverb y Mailpit locales respondieron 200 en 5173, 8000, 8080 y 8025 respectivamente. Coincidieron las huellas de 11 tablas de desarrollo antes y después del arranque. Se conservaron los 54 tickets, 12 usuarios y las colas sin trabajos pendientes ni fallidos. Los escenarios con escrituras usaron entornos de prueba.

El siguiente paso es revisar el PR con Auri y repetir la demostración académica desde la SPA local. Quedan pendientes otras familias de navegadores y una sesión con lector de pantalla.

## 05-12-2026 · Cierre académico de Support Desk

La autora y Auri aprobaron el resultado del PR #16. GitHub confirmó el squash en `3c47db4`, con el mismo árbol que `3ab8ce8`. `main` avanzó por fast-forward y se creó `feature/academic-release-polish`.

- La revisión siguió `TicketAccess`, Policies, Actions, Resources y los permisos consumidos por Vue. Las regresiones HTTP cubren la unión de destinos autorizados del AGENT, el origen como derecho de lectura, el ticket asignado a otra persona, las restricciones de la asignación y la pérdida de notas internas mientras sigue permitida la lectura. LEAD supervisa sus destinos activos y ADMIN tiene alcance global, con elegibilidad de asignación comprobada por destino. Las reglas de autorización siguen vigentes.
- Una respuesta pública de soporte puede autoasignar un ticket libre cuando el actor es elegible y registrar la primera respuesta. Un cambio de estado sin mensaje no produce esa autoasignación. Un cierre puede autoasignar por elegibilidad y conserva el valor ya registrado de primera respuesta. Las notas internas y las respuestas del solicitante conservan sus propios efectos. [Reglas del workflow](DOMAIN_RULES.md#workflow-implementado)
- Se ajustaron los textos en español, los títulos de administración y el selector de archivos. Las barras por estado y prioridad reutilizan los colores de las etiquetas y mantienen sus valores legibles. Las estadísticas distinguen tickets de ciclos de resolución analizados. [Cierre de la interfaz](FRONTEND.md#cierre-académico) · [Versiones y licencias](FRONTEND.md#dependencias-para-la-memoria-académica)
- Pasaron typecheck, ESLint, build, 5 pruebas Vitest y Pint sobre la regresión PHP. La revisión de autorización, API y workflow pasó 52 pruebas con 944 aserciones. La suite PHPUnit pasó 162 pruebas con 1523 aserciones en `support_desk_test`, con rol y login TEST y denegación TCP verificada en desarrollo.
- Pasaron los tres escenarios Playwright en Edge con APP restringido. Se verificaron los cuatro perfiles, la retirada de la nota interna tras una revocación en dos pestañas, los colores y valores del panel en ambos temas, el foco por teclado del selector de archivos y el flujo de subida. El ensayo conserva también la comprobación a 412 × 915 px.
- El catálogo del controlador de alta coincidió con la consulta de solo lectura de desarrollo. Facilities, Human Resources e IT Support están activos y admiten tickets. Sales y Operations están activos con la admisión desactivada. La huella de las nueve tablas consultadas coincidió antes y después, con 55 tickets, 100 mensajes y 12 usuarios. La SPA sigue disponible en `127.0.0.1:5173`, con API y Reverb en loopback.

El siguiente paso es revisar el PR y preparar las capturas definitivas de la SPA local. Las mejoras posteriores quedan en el roadmap. [Mejoras posteriores](ROADMAP.md#mejoras-posteriores-a-la-entrega-académica)
