# Support Desk

Plataforma de soporte interno por departamentos y proyecto final del grado de Desarrollo de Aplicaciones Web en Universae. El proyecto utiliza código propio, datos ficticios y tecnologías con un presupuesto obligatorio de 0 €.

## Implementado

- Backend Laravel con PostgreSQL en Docker Compose. El dominio cuenta con categorías jerárquicas, tickets con ULID público, mensajes, historial y metadatos de adjuntos.
- Autenticación SPA con Sanctum, sesiones, cookies y CSRF. El backend incluye login, consulta del usuario autenticado y logout.
- Autorización mediante Policies y `TicketAccess`. La consulta distingue solicitante, lectores y soporte departamental, y filtra contenido interno y adjuntos según permisos.
- Datos ficticios con 54 tickets en seis estados y 12 usuarios. PostgreSQL separa administración, migraciones, aplicación y testing.
- Once Actions gestionan el ciclo de vida del ticket y su historial en transacciones. El PR #7 integró el workflow en `60f596a`.
- API REST de tickets integrada en `ce49768`. La rama de adjuntos añade subida multipart, consulta paginada, descarga privada y reconciliación de almacenamiento. [Contrato HTTP](docs/API.md)

## Arranque del backend

Desde `backend`, ejecutar `php scripts/serve.php` para servir la API en `127.0.0.1:8000` con el perfil PHP de Support Desk. `composer run dev` utiliza ese mismo perfil. El entorno de desarrollo ya tiene aplicadas las dos migraciones de adjuntos con OWNER.

Antes de activar adjuntos en una instalación, aplicar las dos migraciones posteriores al baseline de ADR-21 y preparar el volumen privado y los límites HTTP/PHP. [Configuración y recuperación](docs/ARCHITECTURE.md#almacenamiento-privado-y-recuperación)

## Próximas fases

El alcance posterior incluye notificaciones persistentes, correo asíncrono, canales privados con Reverb y dashboard de métricas. La SPA prevista utiliza Vue 3, TypeScript, Vite, Tailwind, Pinia, TanStack Query y Vue Router. Vitest, Playwright, la dockerización completa, CI/CD con GitHub Actions y Dependabot forman parte del roadmap.

## Configuración de PostgreSQL

El Compose local obtiene `POSTGRES_ADMIN_PASSWORD` desde el archivo privado `.env` de la raíz. Laravel usa `backend/.env` con la identidad de aplicación. Las migraciones y PHPUnit usan respectivamente `backend/.env.migration` y `backend/.env.testing`. Los ejemplos versionados indican las variables necesarias. Reservar la credencial administrativa para aprovisionamiento y recuperación.

Para una instalación nueva, seguir el orden de creación de roles y bases, migraciones y concesiones de runtime. Un volumen ya endurecido arranca con sus archivos privados y su volumen existente. Las instrucciones de instalación, recuperación y comprobación de identidades están en el [procedimiento de PostgreSQL](docs/SECURITY_HARDENING.md).

## Documentación

- [Contexto del proyecto](docs/PROJECT_CONTEXT.md) y [roadmap con el plan de hardening](docs/ROADMAP.md).
- [Arquitectura](docs/ARCHITECTURE.md), [reglas de dominio](docs/DOMAIN_RULES.md) y [esquema PostgreSQL](docs/DATABASE.md).
- [Decisiones técnicas](docs/DECISIONS.md) y [diario de desarrollo con el punto de reanudación](docs/DEVELOPMENT_LOG.md).

## Licencia

[MIT](LICENSE).
