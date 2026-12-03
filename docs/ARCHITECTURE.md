# Arquitectura

El monorepo contiene el backend modular Laravel y la configuración de PostgreSQL en `compose.yaml`. El repositorio incluye los scripts de aprovisionamiento en `docker/postgres/` y un Compose alternativo. El `package.json` de `backend/` corresponde a los assets de Laravel. La SPA Vue y la automatización de CI están pendientes.

| Área | Stack | Estado al traspaso |
|---|---|---|
| Backend | PHP 8.4.25, Laravel 13.44.1, Composer 2.10.3 | PHP CLI y versión bloqueada de Laravel contrastados en la auditoría. Composer consta en el traspaso histórico |
| Auth | Sanctum 4.5.0, sesiones, CSRF, CORS | Backend probado, navegador pendiente |
| BD | PostgreSQL 17.11, Docker Compose | Clúster local endurecido, puerto en loopback y volumen original verificados |
| Frontend | Vue 3, TypeScript, Vite, Tailwind, Pinia, TanStack Query, Vue Router | Planificado; verificar versiones reales al iniciar |
| Pruebas | PHPUnit 12.5.35, Vitest y Playwright previstos | Workflow local validado con 62 pruebas y 646 aserciones. Navegador y frontend pendientes |
| Tiempo real | Laravel Reverb + cliente compatible (Echo previsto) | Pendiente |
| Infra | Docker/Compose, GitHub Actions y Dependabot | BD en Docker; resto pendiente |

## Flujo backend

Hoy la API gestiona sesiones y las consultas de tickets se centralizan en `App\Services\Authorization\TicketAccess`. Los modelos ya usan enum casts, relaciones y ULID público para el binding de tickets.

Cada Action expone un caso de uso y delega en `TicketWorkflow`. Para modificar un ticket, el servicio abre la transacción, bloquea y recarga la fila con `lockForUpdate()`, recarga el actor y ejecuta la Policy. La escritura y su historial se confirman juntos. El alta deriva el solicitante y su departamento en el servidor. `TicketTransitions` comprueba la matriz de estados ordinarios y `TicketPriorityResolver` valida la cadena de categorías hasta la raíz.

Los filtros de contenido de `TicketAccess` comprueban en SQL el destino y la asignación actuales al ejecutar la consulta. Así, una relación Eloquent cargada antes de una transferencia conserva su utilidad para identificar el ticket y sus permisos se vuelven a evaluar. La futura API delegará en las mismas Actions después de validar la entrada. Los Resources y el contrato HTTP de errores siguen pendientes.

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


## Contratos pendientes
API tickets: definir rutas y DTO/Resources a partir de firmas reales de Actions; list/detail/create, catálogo de destinos/categorías, técnicos elegibles, comentarios, acciones de workflow, adjuntos, notificaciones y métricas. No inventar contratos ya acordados si no aparecen en código. Validar paginación, filtros agrupados, ordenación allowlist, N+1, protección contra IDOR y serialización de timeline. En Vue: store de sesión, router guards, cliente HTTP con credenciales/CSRF, queries/cache e invalidación, manejo de 401/403/422, UI accesible. Canal privado autorizado por ticket/usuario, payload mínimo y eventos post-commit; revisar revocación de acceso al cambiar asignación/departamento.
