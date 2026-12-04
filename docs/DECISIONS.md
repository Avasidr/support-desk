# Registro de decisiones técnicas

| ID | Decisión | Razón / estado |
|---|---|---|
| ADR-01 | Monorepo, Vue 3/TS y Laravel 13/PHP 8.4 | Reutilizar conocimientos, aprender framework y separar SPA/API; acordado |
| ADR-02 | PostgreSQL 17 | Constraints, índices parciales, JSONB, integridad relacional; integrado |
| ADR-03 | Roles globales y membresías por departamento | Múltiples equipos y mínimo privilegio; integrado |
| ADR-04 | ULID público, PK bigint interna | Identificador de URL independiente de PK; integrado, no sustituye autorización |
| ADR-05 | Sanctum SPA por sesión y cookie | Evitar almacenar tokens en navegador; integrado backend, E2E pendiente |
| ADR-06 | BD test PostgreSQL separada | Denegación TCP de TEST a desarrollo verificada en la instancia real. La defensa anterior a los traits comprueba la base, el rol y el login del writer |
| ADR-07 | TicketAccess + Policies | Centralizar alcance y evitar filtros duplicados; integrado |
| ADR-08 | Actions y servicio transaccional compartido | Operaciones explícitas, historial y bloqueo de filas; implementado y validado en la rama de workflow |
| ADR-09 | Reclasificación conserva prioridad, transferencia recalcula | Respeto de prioridad manual y reglas destino; validado en la rama de workflow |
| ADR-10 | ADMIN sin membresía puede gestionar pero no ser asignado | Coherencia de elegibilidad; validado en la rama de workflow |
| ADR-11 | Primera respuesta solo atención pública de soporte; mantenerla en transferencia | No confundir asignación/notas/cierre con atención; validado en la rama de workflow |
| ADR-12 | Cierre y reapertura preservan resolución/motivo histórico; no delete | Trazabilidad; validado en la rama de workflow |
| ADR-13 | Ramas feature, PR y squash merge, commits convencionales | Historial revisable; aplicado |
| ADR-14 | Sin costes obligatorios; código y datos propios | Portfolio y entrega; mantener |
| ADR-15 | Codex local + documentación viva en Git | Continuidad independiente del chat; nuevo acuerdo de metodología |
| ADR-16 | Hardening antes de Ticket Workflow | Corte y regresiones aceptados técnicamente el 29-11-2026. La autora y Auri revisaron el cierre. PR #6 integrado en `bd2e845` |
| ADR-17 | Acceso de soporte condicionado a departamento activo | El bloque A aplica y prueba la suspensión y recuperación según actividad del departamento y la membresía. Conserva los derechos independientes y separa admisión de tickets y atención de los existentes. Alta, transferencia y atención de tickets existentes cubiertas en Ticket Workflow |
| ADR-18 | Primera respuesta en cambios de estado con mensaje público | Cuenta la atención pública de soporte, incluso asociada al cambio. Excluir al solicitante con doble rol, las notas internas y los cambios sin mensaje. Verificado en la rama de workflow |
| ADR-19 | Validar toda la cadena de categorías | Conservar la primera prioridad encontrada y comprobar hasta la raíz actividad, departamento y ciclos. Verificado en la rama de workflow |
| ADR-20 | Acceso histórico tras transferencia según permisos actuales | Los gestores del nuevo destino heredan la lectura de todo el historial. El equipo anterior pierde el acceso de soporte derivado del origen. Se conserva la visibilidad de cada elemento. Verificado en la rama de workflow |
| ADR-21 | Cuatro roles PostgreSQL para administración, migraciones de desarrollo, aplicación y testing | Aplicados al volumen original. Privilegios efectivos y aislamiento comprobados tras la recreación. [Roles y alcance](DATABASE.md) |
| ADR-22 | Contrato HTTP de tickets por caso de uso | Resolver el ULID sobre tickets visibles. Distinguir recurso oculto (404), operación denegada (403), conflicto de estado (409) y entrada inválida (422). Las mutaciones delegan en las Actions. Las creaciones devuelven 201 y los demás comandos 204. [Contrato y ejemplos](API.md) |
| ADR-23 | Adjuntar con una operación multipart posterior por archivo | El ticket o mensaje sobrevive a una subida fallida. El disco privado permite descarga autorizada, compensación y reconciliación de solo lectura. El historial conserva la visibilidad efectiva. La autora y Auri aceptaron el diseño. El checksum persistente por archivo queda como mejora futura. [Diseño y recuperación](ARCHITECTURE.md#almacenamiento-privado-y-recuperación) |

## Aplicación de ADR-21 en el bloque A

La creación de tablas y secuencias parte de acceso restringido para APP. El permiso acompaña a la funcionalidad que lo necesita. En desarrollo lo aplica el propietario mediante SQL explícito y versionado ejecutado por la migración. La instalación inicial aplica `03-runtime.sql` en el punto exacto de las once migraciones base. Un registro posterior o incompleto se rechaza para preservar las revocaciones posteriores. Instalaciones nuevas, actualizaciones y CI reproducen los cambios posteriores al ejecutar las mismas migraciones. Conceder DML o `USAGE` a APP mediante `ALTER DEFAULT PRIVILEGES ... GRANT` extendería el acceso a todos los objetos futuros de esa clase creados por OWNER. Se mantiene la política restrictiva ensayada y aprobada con la autora y Auri. Véanse [aplicación en migraciones](DATABASE.md#permisos-en-migraciones-posteriores) y [resultados reales](SECURITY_HARDENING.md).

## Aplicación de las decisiones en Ticket Workflow

La aplicación de ADR-08, ADR-17 y ADR-20 en Ticket Workflow aprovecha los permisos existentes de APP. El bloqueo se toma sobre el ticket y las consultas de autorización y elegibilidad leen los catálogos. La prueba de contención inicia un proceso PHP auxiliar que aplica el mismo guard de PHPUnit y abre su propia sesión PostgreSQL. El ejecutor de PHPUnit sigue siendo secuencial. Los filtros de mensajes, actividades y adjuntos resuelven el permiso en la consulta que recupera o cuenta el contenido.

## Decisiones pendientes / puntos de revisión

- En la fase de administración, definir cómo coordinar los cambios concurrentes de membresías, categorías y departamentos con la autorización y la validación del workflow. El bloqueo actual serializa las mutaciones de un mismo ticket.

- Para Reverb, concretar el mecanismo de revocación de canales y de invalidación de datos cuando cambie la asignación, la membresía o el destino. Los permisos que debe respetar ya están acordados.
- La autora y Auri revisaron el contrato implementado de tickets. Quedan por definir las reglas de administración, los destinatarios de notificaciones, las métricas y la UI.
- Conservar los tres lotes privados y los cinco volúmenes de verificación hasta que se acuerde su destino. La política de retención definitiva y la configuración de producción siguen pendientes.
- Confirmar requisitos formales y calendario de Universae. Documentación técnica del repo no equivale a memoria final.
