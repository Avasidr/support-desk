# Arquitectura

El monorepo contiene el backend modular Laravel y la configuración de PostgreSQL en `compose.yaml`. En el checkout auditado, `frontend/`, `docker/` y `.github/` están vacíos. El `package.json` de `backend/` corresponde a los assets de Laravel. La SPA Vue y la automatización de CI están pendientes.

| Área | Stack | Estado al traspaso |
|---|---|---|
| Backend | PHP 8.4.25, Laravel 13.44.1, Composer 2.10.3 | PHP CLI y versión bloqueada de Laravel contrastados en la auditoría. Composer consta en el traspaso histórico |
| Auth | Sanctum 4.5.0, sesiones, CSRF, CORS | Backend probado, navegador pendiente |
| BD | PostgreSQL 17, imagen `postgres:17`, Docker Compose | 17.11 consta en el traspaso. La auditoría verificó el servicio saludable y ambas bases |
| Frontend | Vue 3, TypeScript, Vite, Tailwind, Pinia, TanStack Query, Vue Router | Planificado; verificar versiones reales al iniciar |
| Pruebas | PHPUnit 12.5.35 en `composer.lock`, Vitest y Playwright previstos | Última suite registrada en `150bca1`. Validación de navegador y frontend pendientes |
| Tiempo real | Laravel Reverb + cliente compatible (Echo previsto) | Pendiente |
| Infra | Docker/Compose, GitHub Actions y Dependabot | BD en Docker; resto pendiente |

## Flujo backend

Hoy la API gestiona sesiones y las consultas de tickets se centralizan en `App\Services\Authorization\TicketAccess`. Los modelos ya usan enum casts, relaciones y ULID público para el binding de tickets.

Para la futura API de tickets, el controller recibirá datos validados por un Form Request y delegará la operación en una Action. En un ticket existente, `TicketWorkflow` recargará la fila con bloqueo dentro de la transacción. Con la fila y el actor actuales, la Action comprobará la Policy y el estado antes de persistir el cambio y su historial. Esto evita que dos agentes reclamen un ticket basándose en la misma lectura anterior. En el alta, la Action derivará los campos privilegiados en el servidor. Los Resources definirán la respuesta JSON. Queda por concretar el contrato HTTP de errores 401/403/404/422 para recursos invisibles.

## API existente
- GET `/sanctum/csrf-cookie`
- POST `/api/auth/login`
- GET `/api/auth/me`
- POST `/api/auth/logout`

`AuthenticatedUserResource` devuelve `data` con id, name, email, role, department (id/name/code o null), support_memberships (department_id/department_name/role), last_login_at. Las membresías de la respuesta exigen membresía y departamento activos. Está pendiente compartir ese criterio con `TicketAccess`, las Policies y las futuras Actions. La autenticación utiliza `EnsureActiveUser`, `RequireSpaSession`, `auth:sanctum`, `statefulApi()` y CORS. Logout debe funcionar incluso para cuentas desactivadas.

## Entorno
Laravel 127.0.0.1:8000, Vue 127.0.0.1:5173, PostgreSQL 127.0.0.1:5432. No mezclar localhost y 127.0.0.1 para cookies. Docker Desktop sobre WSL2, PHP/Composer/Node en Windows; Node 24.19.0 y npm 11.0.0 observados en septiembre, comprobar versión actual. El contenedor `support-desk-postgres` tiene volumen `postgres_data`. Las dos BD están en el mismo contenedor; test independiente. `SESSION_DRIVER=database` en desarrollo, array en tests; cache array, queue sync, mail array en testing. Mantener archivos .env privados. Para reproducibilidad futura preparar ejemplo de testing e inicialización segura de ambas BD, sin secretos.

## Identidades de PostgreSQL previstas

Durante el hardening se separarán cuatro responsabilidades. Los nombres son propuestos y se contrastarán con el inventario del clúster antes de aplicar cambios.

- `support_desk_admin` aprovisionará roles, bases y permisos, y conservará una vía de recuperación administrativa.
- `support_desk_owner` será propietario de los objetos de desarrollo y ejecutará las migraciones de `support_desk` con credenciales reservadas a esa operación.
- `support_desk_app` será la conexión habitual del backend y sus workers. Tendrá los permisos necesarios para utilizar tablas y secuencias, sin capacidad permanente para modificar el esquema.
- `support_desk_test_user` ejecutará migraciones y pruebas en `support_desk_test`. PostgreSQL deberá rechazar toda conexión de esa identidad a `support_desk`.

El mismo reparto se aplicará a instalaciones locales nuevas y a CI. El plan para el volumen existente y sus criterios de aceptación figuran en [DATABASE.md](DATABASE.md).

## Contratos pendientes
API tickets: definir rutas y DTO/Resources a partir de firmas reales de Actions; list/detail/create, catálogo de destinos/categorías, técnicos elegibles, comentarios, acciones de workflow, adjuntos, notificaciones y métricas. No inventar contratos ya acordados si no aparecen en código. Validar paginación, filtros agrupados, ordenación allowlist, N+1, protección contra IDOR y serialización de timeline. En Vue: store de sesión, router guards, cliente HTTP con credenciales/CSRF, queries/cache e invalidación, manejo de 401/403/422, UI accesible. Canal privado autorizado por ticket/usuario, payload mínimo y eventos post-commit; revisar revocación de acceso al cambiar asignación/departamento.
