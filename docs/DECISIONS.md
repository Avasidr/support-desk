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

## Notificaciones y publicación

**ADR-24 · Visibilidad del estado actual y de los cambios.** La autora y Auri mantienen los campos actuales, filtros y orden de la API. Aceptan que comparar dos lecturas autorizadas permita deducir la evolución de prioridad, categoría o responsable. Las actividades de soporte, sus fechas y metadatos conservan su propio permiso. Cada efecto de una operación compuesta se evalúa por separado. La bandeja y el correo seleccionan un aviso por persona y operación. El canal de sesión permite invalidar lecturas públicas o permisos perdidos sin anunciar una actividad interna al lector. [Matriz](DOMAIN_RULES.md#destinatarios-y-visibilidad-de-las-notificaciones)

**ADR-25 · Trabajo duradero en PostgreSQL.** Guardar el aviso y los trabajos de los canales habilitados en la misma transacción del ticket, usando la tabla existente de Laravel. La reserva independiente sucede después del commit. SMTP y Reverb admiten reintentos y se comprueban otra vez destinatario, acceso y sesión según el canal. Un fallo de encolado o la cancelación del guardado de un aviso revierte la operación. El reintento de un trabajo consume las referencias ya confirmadas. La repetición de una petición HTTP que crea contenido puede constituir una operación nueva. La aceptación externa puede ser ambigua. El protocolo de WebSocket se limita a invalidaciones y la recuperación usa la API. [Garantías, límites y operación](ARCHITECTURE.md#notificaciones-correo-y-reverb)

**ADR-26 · Dashboard por cartera actual y ciclos observados.** Las estadísticas personales se limitan al solicitante; el ámbito departamental exige membresía activa y gestión actual del ticket, y el global exige ADMIN activo. El resumen filtra la cohorte por fecha de alta y el histórico por fecha del hecho. Un cierre confirmado y una reapertura constituyen sucesos independientes. La media de resolución usa ciclos cuyo inicio se puede observar. Los filtros de departamento se refieren a la cartera actual, incluidas las transferencias. Se publican los denominadores y la unidad temporal para que la SPA y la memoria académica usen la misma definición. [Reglas de cálculo](DOMAIN_RULES.md#poblaciones-y-cálculo-de-métricas)

## Aplicación de ADR-21 en el bloque A

La creación de tablas y secuencias parte de acceso restringido para APP. El permiso acompaña a la funcionalidad que lo necesita. En desarrollo lo aplica el propietario mediante SQL explícito y versionado ejecutado por la migración. La instalación inicial aplica `03-runtime.sql` en el punto exacto de las once migraciones base. Un registro posterior o incompleto se rechaza para preservar las revocaciones posteriores. Instalaciones nuevas, actualizaciones y CI reproducen los cambios posteriores al ejecutar las mismas migraciones. Conceder DML o `USAGE` a APP mediante `ALTER DEFAULT PRIVILEGES ... GRANT` extendería el acceso a todos los objetos futuros de esa clase creados por OWNER. Se mantiene la política restrictiva ensayada y aprobada con la autora y Auri. Véanse [aplicación en migraciones](DATABASE.md#permisos-en-migraciones-posteriores) y [resultados reales](SECURITY_HARDENING.md).

## Aplicación de las decisiones en Ticket Workflow

La aplicación de ADR-08, ADR-17 y ADR-20 en Ticket Workflow aprovecha los permisos existentes de APP. El bloqueo se toma sobre el ticket y las consultas de autorización y elegibilidad leen los catálogos. La prueba de contención inicia un proceso PHP auxiliar que aplica el mismo guard de PHPUnit y abre su propia sesión PostgreSQL. El ejecutor de PHPUnit sigue siendo secuencial. Los filtros de mensajes, actividades y adjuntos resuelven el permiso en la consulta que recupera o cuenta el contenido.

**ADR-27 · Administración e historial.** La autora eligió la baja inmediata con conservación del responsable registrado hasta intervención de un supervisor. La administración global exige ADMIN activo. Una auditoría duradera registra actor y cambios. Las operaciones administrativas conservan tickets, prioridades y referencias. La revocación total usa versiones de sesión. Los cambios parciales vuelven a evaluar permisos y generan invalidaciones privadas para su audiencia.

**ADR-28 · Consistencia entre catálogos y tickets.** Usar claves transaccionales compartidas o exclusivas por usuario y departamento, más una clave para el conjunto de administradores activos. Conservar el bloqueo previo de la fila del ticket. Comprobar la elegibilidad después de adquirir las claves y serializar cambios de jerarquía dentro de su departamento. [Orden y alcance](ARCHITECTURE.md#coordinación-con-administración)

**ADR-29 · Sesión y lecturas privadas en la SPA.** Pinia conserva la identidad y las preferencias de interfaz. TanStack Query mantiene las consultas en memoria con claves de alcance, recurso, filtros y página. El cambio de sesión cancela y vacía las consultas e invalida las respuestas HTTP de la generación anterior. Las señales Echo invalidan lecturas y Laravel vuelve a autorizar cada petición. La única preferencia persistida en el navegador es el tema. Las escrituras requieren confirmación del servidor y no se reenvían automáticamente.

**ADR-30 · Diseño visual independiente.** Tema inicial Slate e Índigo con variables CSS de superficies, texto, foco y estados semánticos. La preferencia del sistema se sigue mediante `matchMedia`. Se mantienen tablas nativas y diálogos modales, con navegación compacta en móvil. Lucide usa ISC y Chart.js usa MIT. Se importan iconos concretos y la gráfica histórica se carga bajo demanda. La identidad se revisará en el navegador con Auri. [Guía de la SPA](FRONTEND.md)

**ADR-31 · Vistas de solicitante y de soporte.** La revisión del 05-12-2026 fijó Violet como acento. Las vistas de solicitante usan tarjetas, soporte usa tablas compactas y el detalle comparte componentes entre escritorio y móvil. El filtro `shared=1` aplica el acceso como lector a tickets ajenos antes de paginar. La visibilidad que procede de una función de gestión se consulta desde las vistas de soporte. [Guía de la SPA](FRONTEND.md#revisión-de-interfaz-con-auri)

**ADR-32 · Revalidación de la SPA y cola operativa.** Mantener la última respuesta al releer por cambios ordinarios y usar un estado de actualización discreto. Retirar las lecturas privadas al recibir una señal de posible revocación, reconectar, cambiar de sesión o recibir una denegación para el recurso. Aplicar el filtro de tickets sin cerrar antes de paginar. La prioridad prevista en el alta reutiliza el resolver del servidor y el guardado la comprueba de nuevo. Los adjuntos son operaciones individuales posteriores al alta y el ticket persiste si alguno falla. [Contrato HTTP](API.md)

## Decisiones pendientes / puntos de revisión

- Confirmar con Auri el ajuste final y los recorridos de la versión académica.
- Conservar los tres lotes privados y los cinco volúmenes de verificación hasta que se acuerde su destino. La política de retención definitiva y la configuración de producción siguen pendientes.
- Confirmar requisitos formales y calendario de Universae. Documentación técnica del repo no equivale a memoria final.
