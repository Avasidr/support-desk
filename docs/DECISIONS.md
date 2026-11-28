# Registro de decisiones técnicas

| ID | Decisión | Razón / estado |
|---|---|---|
| ADR-01 | Monorepo, Vue 3/TS y Laravel 13/PHP 8.4 | Reutilizar conocimientos, aprender framework y separar SPA/API; acordado |
| ADR-02 | PostgreSQL 17 | Constraints, índices parciales, JSONB, integridad relacional; integrado |
| ADR-03 | Roles globales y membresías por departamento | Múltiples equipos y mínimo privilegio; integrado |
| ADR-04 | ULID público, PK bigint interna | Identificador de URL independiente de PK; integrado, no sustituye autorización |
| ADR-05 | Sanctum SPA por sesión y cookie | Evitar almacenar tokens en navegador; integrado backend, E2E pendiente |
| ADR-06 | BD test PostgreSQL separada | Destino efectivo verificado. Aislamiento por privilegios y protección previa a los traits pendientes |
| ADR-07 | TicketAccess + Policies | Centralizar alcance y evitar filtros duplicados; integrado |
| ADR-08 | Actions y servicio transaccional compartido | Operaciones explícitas, historial y bloqueo de filas; paquete pendiente de validar |
| ADR-09 | Reclasificación conserva prioridad, transferencia recalcula | Respeto de prioridad manual y reglas destino; paquete workflow |
| ADR-10 | ADMIN sin membresía puede gestionar pero no ser asignado | Coherencia de elegibilidad; paquete workflow |
| ADR-11 | Primera respuesta solo atención pública de soporte; mantenerla en transferencia | No confundir asignación/notas/cierre con atención; paquete workflow |
| ADR-12 | Cierre y reapertura preservan resolución/motivo histórico; no delete | Trazabilidad; paquete workflow |
| ADR-13 | Ramas feature, PR y squash merge, commits convencionales | Historial revisable; aplicado |
| ADR-14 | Sin costes obligatorios; código y datos propios | Portfolio y entrega; mantener |
| ADR-15 | Codex local + documentación viva en Git | Continuidad independiente del chat; nuevo acuerdo de metodología |
| ADR-16 | Hardening antes de Ticket Workflow | Separar credenciales administrativas, de desarrollo y de pruebas. PostgreSQL deberá denegar al rol de testing la conexión a desarrollo. Añadir comprobación común anterior a los traits. Acordado, pendiente |
| ADR-17 | Acceso de soporte condicionado a departamento activo | Suspensión y recuperación según actividad del departamento y la membresía. Los derechos independientes se conservan. Separar admisión de tickets y atención de los existentes. Pendiente en autorización |
| ADR-18 | Primera respuesta en cambios de estado con mensaje público | Cuenta la atención pública de soporte, incluso asociada al cambio. Excluir al solicitante con doble rol, las notas internas y los cambios sin mensaje. Pendiente en workflow |
| ADR-19 | Validar toda la cadena de categorías | Conservar la primera prioridad encontrada y comprobar hasta la raíz actividad, departamento y ciclos. Pendiente en workflow |
| ADR-20 | Acceso histórico tras transferencia según permisos actuales | Los gestores del nuevo destino heredan la lectura de todo el historial. El equipo anterior pierde el acceso de soporte derivado del origen. Se conserva la visibilidad de cada elemento. Pendiente en workflow |
| ADR-21 | Cuatro roles PostgreSQL para administración, migraciones de desarrollo, aplicación y testing | El propietario ejecutará las migraciones de desarrollo. Laravel tendrá credenciales de ejecución con mínimo privilegio. El rol de testing podrá migrar y probar solo en su base. Nombres propuestos y transición en [DATABASE.md](DATABASE.md). Implementación pendiente |

## Decisiones pendientes / puntos de revisión
- Para Reverb, concretar el mecanismo de revocación de canales y de invalidación de datos cuando cambie la asignación, la membresía o el destino. Los permisos que debe respetar ya están acordados.
- Confirmar contratos API, reglas exactas de administración, política de 404 vs 403, destinatarios/visibilidad de notificaciones, métricas y UI. Las propuestas no son requisitos aprobados.
- Antes de operar sobre el volumen existente, confirmar nombres disponibles, propietarios y consumidores reales, concesiones necesarias y ventana de rotación. El mecanismo de aprovisionamiento reproducible de CI y la configuración de producción se concretarán en sus fases.
- Confirmar requisitos formales y calendario de Universae. Documentación técnica del repo no equivale a memoria final.
