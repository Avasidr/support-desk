# Support Desk

Plataforma de soporte interno por departamentos y proyecto final del grado de Desarrollo de Aplicaciones Web en Universae. El proyecto utiliza código propio, datos ficticios y tecnologías con un presupuesto obligatorio de 0 €.

## Implementado

- Backend Laravel con PostgreSQL en Docker Compose. El dominio cuenta con categorías jerárquicas, tickets con ULID público, mensajes, historial y metadatos de adjuntos.
- Autenticación SPA con Sanctum, sesiones, cookies y CSRF. El backend incluye login, consulta del usuario autenticado y logout.
- Autorización mediante Policies y `TicketAccess`. La consulta distingue solicitante, lectores y soporte departamental, y filtra contenido interno y adjuntos según permisos.
- Datos de demostración con 54 tickets en seis estados y 12 usuarios. La última suite registrada en `150bca1` pasó 22 tests con 190 aserciones.

## Próximas fases

El siguiente bloque técnico será el hardening de PostgreSQL, de la preparación de PHPUnit y de los permisos en departamentos inactivos. Después se revisará el paquete recuperado de Ticket Workflow para integrar las operaciones de asignación, respuesta, cambio de estado, transferencia, cierre y reapertura.

El alcance incluye API REST de tickets, búsqueda y paginación, adjuntos privados, notificaciones persistentes, correo asíncrono, canales privados con Reverb y dashboard de métricas. La SPA prevista utiliza Vue 3, TypeScript, Vite, Tailwind, Pinia, TanStack Query y Vue Router. Vitest, Playwright, la dockerización completa, CI/CD con GitHub Actions y Dependabot forman parte del roadmap.

## Documentación

- [Contexto del proyecto](docs/PROJECT_CONTEXT.md) y [roadmap con el plan de hardening](docs/ROADMAP.md).
- [Arquitectura](docs/ARCHITECTURE.md), [reglas de dominio](docs/DOMAIN_RULES.md) y [esquema PostgreSQL](docs/DATABASE.md).
- [Decisiones técnicas](docs/DECISIONS.md) y [diario de desarrollo con el punto de reanudación](docs/DEVELOPMENT_LOG.md).

## Licencia

[MIT](LICENSE).
