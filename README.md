# Support Desk

Plataforma de soporte interno por departamentos y proyecto final del grado de Desarrollo de Aplicaciones Web en Universae. El proyecto utiliza código propio, datos ficticios y tecnologías con un presupuesto obligatorio de 0 €.

## Implementado

- Backend Laravel con PostgreSQL en Docker Compose. El dominio cuenta con categorías jerárquicas, tickets con ULID público, mensajes, historial y metadatos de adjuntos.
- Autenticación SPA con Sanctum, sesiones, cookies y CSRF. El backend incluye login, consulta del usuario autenticado y logout.
- Autorización mediante Policies y `TicketAccess`. La consulta distingue solicitante, lectores y soporte departamental, y filtra contenido interno y adjuntos según permisos.
- Datos ficticios con 54 tickets en seis estados y 12 usuarios. PostgreSQL separa administración, migraciones, aplicación y testing.
- Once Actions gestionan el ciclo de vida del ticket y su historial en transacciones. La suite local de esta rama pasó 62 pruebas con 646 aserciones.

## Próximas fases

La autora y Auri revisaron Ticket Workflow. Las once Actions se validaron con el rol restringido de aplicación en una instalación desechable de PostgreSQL. El siguiente bloque funcional será la API REST, con contratos de acceso, validación, filtros, paginación y serialización del historial.

El alcance incluye API REST de tickets, búsqueda y paginación, adjuntos privados, notificaciones persistentes, correo asíncrono, canales privados con Reverb y dashboard de métricas. La SPA prevista utiliza Vue 3, TypeScript, Vite, Tailwind, Pinia, TanStack Query y Vue Router. Vitest, Playwright, la dockerización completa, CI/CD con GitHub Actions y Dependabot forman parte del roadmap.

## Configuración de PostgreSQL

El Compose local obtiene `POSTGRES_ADMIN_PASSWORD` desde el archivo privado `.env` de la raíz. Laravel usa `backend/.env` con la identidad de aplicación. Las migraciones y PHPUnit usan respectivamente `backend/.env.migration` y `backend/.env.testing`. Los ejemplos versionados indican las variables necesarias. Reservar la credencial administrativa para aprovisionamiento y recuperación.

Para una instalación nueva, seguir el orden de creación de roles y bases, migraciones y concesiones de runtime. Un volumen ya endurecido arranca con sus archivos privados y su volumen existente. Las instrucciones de instalación, recuperación y comprobación de identidades están en el [procedimiento de PostgreSQL](docs/SECURITY_HARDENING.md).

## Documentación

- [Contexto del proyecto](docs/PROJECT_CONTEXT.md) y [roadmap con el plan de hardening](docs/ROADMAP.md).
- [Arquitectura](docs/ARCHITECTURE.md), [reglas de dominio](docs/DOMAIN_RULES.md) y [esquema PostgreSQL](docs/DATABASE.md).
- [Decisiones técnicas](docs/DECISIONS.md) y [diario de desarrollo con el punto de reanudación](docs/DEVELOPMENT_LOG.md).

## Licencia

[MIT](LICENSE).
