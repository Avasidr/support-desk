# Support Desk

Plataforma de soporte interno por departamentos y proyecto final del grado de Desarrollo de Aplicaciones Web en Universae. El proyecto utiliza código propio, datos ficticios y tecnologías con un presupuesto obligatorio de 0 €.

## Implementado

- Backend Laravel con PostgreSQL en Docker Compose. El dominio cuenta con categorías jerárquicas, tickets con ULID público, mensajes, historial y metadatos de adjuntos.
- Autenticación SPA con Sanctum, sesiones, cookies y CSRF. El backend incluye login, consulta del usuario autenticado y logout.
- Autorización mediante Policies y `TicketAccess`. La consulta distingue solicitante, lectores y soporte departamental, y filtra contenido interno y adjuntos según permisos.
- Datos ficticios con 54 tickets en seis estados y 12 usuarios. PostgreSQL separa administración, migraciones, aplicación y testing.
- Once Actions gestionan el ciclo de vida del ticket y su historial en transacciones. El PR #7 integró el workflow en `60f596a`.
- API REST de tickets integrada en `ce49768`. El PR #9 integró los adjuntos privados en `7119ddf`. [Contrato HTTP](docs/API.md)
- El PR #10 integró la bandeja personal, correo en cola PostgreSQL y refresco mediante Laravel Reverb. Cada canal comprueba la visibilidad vigente. [Matriz de destinatarios](docs/DOMAIN_RULES.md#destinatarios-y-visibilidad-de-las-notificaciones)
- La SPA en español conecta el panel, las listas y el workflow de tickets, los adjuntos privados, la bandeja y los cuatro catálogos de administración con Laravel. Incluye tema claro, oscuro y del sistema. [Frontend y validación](docs/FRONTEND.md)

## Arranque en Windows

Instala el lockfile con `npm.cmd ci` en `frontend` y configura `frontend/.env.local` según la guía. Desde la raíz, ejecuta `powershell.exe -NoProfile -ExecutionPolicy RemoteSigned -File .\dev.ps1 start -Frontend` y abre [Support Desk](http://127.0.0.1:5173). Usa `status` para consultar los procesos, `restart -Frontend` tras un cambio de configuración y `stop` para cerrar los procesos gestionados. PostgreSQL permanece disponible. [Guía del frontend](docs/FRONTEND.md)

## Arranque del backend

Desde `backend`, ejecutar `php scripts/serve.php` para servir la API en `127.0.0.1:8000` con el perfil PHP de Support Desk. `composer run dev` utiliza ese mismo perfil. El entorno de desarrollo ya tiene aplicadas las dos migraciones de adjuntos con OWNER.

Antes de activar adjuntos en una instalación, aplicar las dos migraciones posteriores al baseline de ADR-21 y preparar el volumen privado y los límites HTTP/PHP. [Configuración y recuperación](docs/ARCHITECTURE.md#almacenamiento-privado-y-recuperación)

## Próximas fases

El correo local se captura con Mailpit y los canales personales se autorizan con la sesión Sanctum. La guía incluye el arranque y parada de Mailpit, Reverb y el worker, la recuperación de fallos y el ensayo aislado. [Operación local](docs/ARCHITECTURE.md#operación-local)

La revisión visual con Auri, la dockerización completa y CI/CD están en el roadmap. [Roadmap](docs/ROADMAP.md)

## Configuración de PostgreSQL

El Compose local obtiene `POSTGRES_ADMIN_PASSWORD` desde el archivo privado `.env` de la raíz. Laravel usa `backend/.env` con la identidad de aplicación. Las migraciones y PHPUnit usan respectivamente `backend/.env.migration` y `backend/.env.testing`. Los ejemplos versionados indican las variables necesarias. Reservar la credencial administrativa para aprovisionamiento y recuperación.

Para una instalación nueva, seguir el orden de creación de roles y bases, migraciones y concesiones de runtime. Un volumen ya endurecido arranca con sus archivos privados y su volumen existente. Las instrucciones de instalación, recuperación y comprobación de identidades están en el [procedimiento de PostgreSQL](docs/SECURITY_HARDENING.md).

## Documentación

- [Contexto del proyecto](docs/PROJECT_CONTEXT.md) y [roadmap con el plan de hardening](docs/ROADMAP.md).
- [Arquitectura](docs/ARCHITECTURE.md), [reglas de dominio](docs/DOMAIN_RULES.md) y [esquema PostgreSQL](docs/DATABASE.md).
- [Decisiones técnicas](docs/DECISIONS.md) y [diario de desarrollo con el punto de reanudación](docs/DEVELOPMENT_LOG.md).

## Licencia

[MIT](LICENSE).
