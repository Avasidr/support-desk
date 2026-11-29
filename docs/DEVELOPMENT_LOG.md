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

## Plantilla para futuras sesiones
Fecha / rama / commit o PR / cambios / tests ejecutados y resultados / riesgos o decisiones / siguiente paso. Distinguir hechos, diseño y trabajo pendiente; registrar cambios en ROADMAP y DECISIONS cuando corresponda.
