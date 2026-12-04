# Reglas de dominio

Los roles se acumulan y los permisos de gestión se evalúan por separado de la lectura. La base de autorización está integrada en `150bca1`. La rama de hardening incorpora el filtro de departamentos inactivos y se validó en la copia restaurada y en la instalación temporal nueva. El PR #7 integró las Actions del workflow. Las pruebas ejercitan las reglas tanto directamente como a través de HTTP.

## Roles y acceso
- `USER`, `ADMIN` son roles globales. `AGENT`, `LEAD` pertenecen a `department_support_memberships`, no a `users.role`. Una persona puede prestar soporte a varios departamentos.
- Usuario activo: solicitante ve/comenta su ticket; ADMIN activo supervisa globalmente; LEAD activo con membresía activa de destino supervisa; AGENT activo con membresía activa de destino gestiona solo sin asignar o asignado a sí mismo. Un AGENT no ve un ticket privado asignado a otro salvo que tenga otro derecho (ej. solicitante). Cuentas inactivas denegadas. Una membresía desactivada no concede soporte.
- PRIVATE: solicitante + soporte autorizado + ADMIN. DEPARTMENT añade lectores del departamento de origen guardado en el ticket. ORGANIZATION añade todos los usuarios activos. Lectores no pueden comentar ni gestionar por esa mera visibilidad.
- Comentar/adjuntar público/reabrir: solicitante o gestor autorizado. Notas internas/adjuntos internos/cambio de estado/cierre: gestor autorizado. Claim: gestor y ticket sin asignar; Action valida elegibilidad. Asignar/desasignar, cambiar prioridad/categoría y transferir: supervisor (LEAD de destino o ADMIN). No eliminar tickets, ni ADMIN. Crear exige usuario activo y departamento de origen no nulo. Permisos son independientes de validez del estado.
- Contenido: mensajes PUBLIC/INTERNAL; actividades y adjuntos PUBLIC/SUPPORT. Lectores autorizados solo ven público; contenido interno requiere canManage. Adjunto de nota interna jamás visible a lector aunque esté marcado PUBLIC. Consultas `visibleTickets(User, ?Builder)`, `visibleMessages(User, Ticket)`, `visibleActivities`, `visibleAttachments` en TicketAccess. Agrupar OR de filtros; aplicar antes de paginar, contar o exportar. Policies Ticket/Message/Activity/Attachment.

### Departamentos inactivos

Una membresía concede soporte cuando el usuario, la membresía y el departamento de destino están activos. Desactivar el departamento suspende los permisos de soporte derivados de sus membresías y conserva los tickets históricos. El solicitante, los lectores autorizados por visibilidad y el `ADMIN` global activo conservan sus derechos independientes. Al reactivar el departamento recuperan acceso de soporte quienes sigan teniendo una membresía activa y sean elegibles por rol y asignación.

`accepts_tickets` controla la admisión de altas y transferencias. Ambas operaciones requieren un destino activo que acepte tickets. Un departamento activo con `accepts_tickets=false` puede seguir atendiendo sus tickets existentes. En el bloque A, `AuthenticatedUserResource` y `TicketAccess` usan el mismo scope de membresía y departamento activos. Las Policies delegan en ese servicio. La regresión de desactivación, reactivación y derechos independientes pasó en los dos entornos temporales del ensayo. La elegibilidad de asignación usa ese mismo scope. La reclasificación de un ticket existente comprueba su categoría y toda la cadena de ancestros.

## Workflow implementado
| Desde | Transiciones ordinarias |
|---|---|
| OPEN | RECEIVED |
| RECEIVED | IN_PROGRESS, WAITING_REQUESTER, WAITING_EXTERNAL |
| IN_PROGRESS | RECEIVED, WAITING_REQUESTER, WAITING_EXTERNAL |
| WAITING_REQUESTER | RECEIVED, IN_PROGRESS, WAITING_EXTERNAL |
| WAITING_EXTERNAL | RECEIVED, IN_PROGRESS, WAITING_REQUESTER |
| CLOSED | ninguna |

CloseTicket permite cerrar un ticket no cerrado; ReopenTicket solo CLOSED -> RECEIVED; TransferTicket reinicia a OPEN. No realizar estas operaciones mediante cambio genérico de estado.

- `CreateTicket` deriva actor y origen en el servidor. El ticket nace con ULID, estado `OPEN`, prioridad automática y visibilidad `PRIVATE` por defecto. Exige destino activo que acepte tickets y categoría activa de ese departamento. El asunto admite 3–180 caracteres, la descripción 1–10000 en la Action y los mensajes 1–10000.
- `TicketPriorityResolver` recorre desde la categoría elegida hasta la raíz. Retiene la primera prioridad definida entre `LOW`, `MEDIUM`, `HIGH` y `URGENT`, y usa `MEDIUM` si toda la cadena válida carece de prioridad. Debe completar el recorrido incluso después de encontrar un valor. Un ciclo, una categoría o ancestro inactivo, o un ancestro de otro departamento invalidan la operación.
- Claim y asignación llevan un ticket `OPEN` a `RECEIVED`. Ser asignado exige un usuario activo con membresía activa de soporte en el destino activo, también para `ADMIN`. Una respuesta pública de soporte puede autoasignar un ticket sin asignar si el actor es elegible, lleva `OPEN` a `RECEIVED` y fija `first_response_at` una sola vez. La respuesta del solicitante en `WAITING_REQUESTER` devuelve el ticket a `RECEIVED`.
- En `ChangeTicketStatus`, un mensaje público de soporte también puede autoasignar si procede y fijar la primera respuesta si está vacía. Si el actor es el solicitante, su mensaje conserva ese carácter aunque tenga rol de soporte: quedan excluidas la autoasignación por mensaje y la primera respuesta. Las notas internas tampoco autoasignan. Tanto las notas internas como los cambios de estado sin mensaje conservan `first_response_at`. Entrar en `WAITING_REQUESTER` exige un mensaje público con contenido tras recortar espacios.
- Reclasificar dentro del mismo departamento conserva la prioridad. Transferir a otro destino válido desasigna, recalcula la prioridad y reinicia en `OPEN`. Se preservan la primera respuesta original, todo el historial, la visibilidad de cada contenido y la trazabilidad de los cambios de departamento, categoría, estado y prioridad.
- Tras la transferencia, los gestores autorizados del nuevo destino pueden consultar mensajes internos, actividades y adjuntos anteriores. El equipo de origen pierde los permisos derivados de su antigua condición de soporte sobre ese ticket. Cada derecho independiente sigue teniendo su alcance habitual: un antiguo agente que ahora solo sea solicitante o lector autorizado ve exclusivamente contenido público. La misma regla rige para conteos, descargas y futuros canales privados.
- Cierre exige resolución no vacía, actor y fecha de cierre; autoasignación si elegible, no marca primera respuesta por sí solo. Cerrado no se modifica excepto reapertura. Reapertura exige motivo, limpia campos de cierre, conserva asignación si sigue siendo elegible, preserva resolución histórica. Resolución y motivo visibles para lectores autorizados. No hay borrado de tickets.
- `TicketWorkflow` recarga y bloquea fila, recarga actor y autoriza dentro de `DB::transaction(..., 3)`. Operaciones e historial atómicos. La prueba de doble reclamación observa con `pg_blocking_pids()` que el segundo escritor espera al primero y comprueba la denegación tras el commit. Para futuras mutaciones de membresías y departamentos revisar coordinación de locks.

## Visibilidad en HTTP

Los totales y las sugerencias de filtros se obtienen del conjunto visible. Para un lector, la última actividad es la fecha más reciente entre el alta, los mensajes públicos y las actividades públicas. Esa misma fecha determina el orden de su bandeja. La incorporación de una nota interna solo cambia la cronología de gestión. El detalle comunica las acciones y transiciones disponibles en el momento de la consulta. La operación vuelve a comprobar sus condiciones bajo bloqueo.

La bandeja personal y los eventos privados de Reverb calculan audiencia y conteos sobre contenido autorizado. Las futuras métricas compartirán ese criterio. Una nota interna conserva la respuesta observable por un lector, incluida su posición en la bandeja. Al transferir el ticket se vuelve a evaluar el acceso también al historial previo y a los archivos asociados.

## Evidencias adjuntas

Un solicitante o gestor puede adjuntar a un ticket abierto o a cualquiera de sus mensajes públicos existentes. Solo un gestor puede marcar el archivo como `SUPPORT` o asociarlo a una nota interna. La nota fuerza visibilidad efectiva de soporte también en la actividad `ATTACHMENT_ADDED`. Un archivo de soporte puede acompañar un mensaje público. Un lector ve el mensaje y el recuento de sus archivos públicos. El cierre conserva las descargas autorizadas y exige reapertura para añadir evidencia. Subir archivos conserva la asignación, el estado y la primera respuesta. Cada alta genera historial. El dominio conserva los archivos y carece de una operación de borrado por usuario o administrador.

## Actions

CreateTicket, AddTicketMessage, ClaimTicket, AssignTicket, UnassignTicket, ChangeTicketStatus, ChangeTicketPriority, ChangeTicketCategory, TransferTicket, CloseTicket, ReopenTicket. Servicios: TicketWorkflow, TicketTransitions, TicketPriorityResolver. Los controladores de tickets delegan las mutaciones en estas once Actions. [Contrato HTTP](API.md)

### Firmas implementadas

```php
AddTicketMessage: public function execute(User $actor, Ticket $ticket, string $body, TicketMessageType $type = TicketMessageType::PUBLIC): TicketMessage
AssignTicket: public function execute(User $actor, Ticket $ticket, int $assigneeId): Ticket
ChangeTicketCategory: public function execute(User $actor, Ticket $ticket, int $categoryId): Ticket
ChangeTicketPriority: public function execute(User $actor, Ticket $ticket, TicketPriority $priority): Ticket
ChangeTicketStatus: public function execute(User $actor, Ticket $ticket, TicketStatus $next, ?string $publicMessage = null): Ticket
ClaimTicket: public function execute(User $actor, Ticket $ticket): Ticket
CloseTicket: public function execute(User $actor, Ticket $ticket, string $resolution): Ticket
CreateTicket: public function execute(User $actor, int $departmentId, int $categoryId, string $subject, string $description, TicketVisibility $visibility = TicketVisibility::PRIVATE): Ticket
ReopenTicket: public function execute(User $actor, Ticket $ticket, string $reason): Ticket
TransferTicket: public function execute(User $actor, Ticket $ticket, int $departmentId, int $categoryId): Ticket
UnassignTicket: public function execute(User $actor, Ticket $ticket): Ticket
```

## Destinatarios y visibilidad de las notificaciones

La autora y Auri acordaron conservar el estado, la prioridad, la categoría, el responsable y el destino actuales para todo lector autorizado. El lector puede comparar dos consultas, filtrar por esos campos u ordenar por prioridad. La visibilidad del historial se aplica de forma independiente a cada mensaje, actividad o adjunto. Una nota interna o un adjunto restringido conserva la fecha de última actividad, los conteos y el historial del lector. Una operación exclusivamente interna tampoco modifica su bandeja de notificaciones ni genera correo o señales de refresco para ese lector.

En esta matriz, **equipo** significa miembros activos del destino activo que pueden gestionar el ticket con su asignación vigente. **Responsable o equipo** selecciona al responsable elegible y recurre al equipo si el ticket carece de responsable elegible. El actor queda excluido de la bandeja y el correo. El rol global ADMIN por sí solo y la visibilidad ORGANIZATION no incluyen a nadie en una lista de notificación.

| Hecho | Visibilidad del hecho | Destinatarios de la bandeja | Correo al activar SMTP |
|---|---|---|---|
| Alta | Pública | Equipo del destino | Sí |
| Asignación o reclamación | Soporte | Nuevo responsable | Sí |
| Desasignación | Soporte | Anterior responsable y supervisores del equipo que conserven autorización | — |
| Respuesta pública del solicitante | Pública | Responsable o equipo | Sí |
| Respuesta pública de soporte | Pública | Solicitante | Sí |
| Nota interna | Soporte | Equipo | — |
| Cambio ordinario de estado | Pública | Solicitante y responsable elegible | — |
| Prioridad o reclasificación | Soporte | Equipo | — |
| Transferencia | Pública | Equipo del nuevo destino y solicitante | Sí |
| Cierre | Pública | Solicitante y responsable elegible | Sí |
| Reapertura | Pública | Responsable o equipo | Sí |
| Adjunto público | Pública | Desde el solicitante, responsable o equipo. Desde soporte, solicitante | — |
| Adjunto restringido o asociado a nota interna | Soporte | Equipo | — |

Cada operación selecciona como máximo un aviso por persona. Transferencia, cierre y reapertura tienen precedencia sobre sus efectos derivados. Una respuesta prima sobre la autoasignación y el cambio ordinario de estado. Una asignación prima sobre el cambio de estado para el responsable. Se elige entre los hechos que corresponden a **esa persona**. En una asignación que también pasa de OPEN a RECEIVED, el solicitante puede recibir STATUS_CHANGED sin metadatos de asignación. Confirmar una asignación o prioridad que ya tenía el mismo valor y que no genera actividad tampoco crea avisos.

La audiencia en tiempo real se calcula aparte. Una sesión con lectura organizacional puede refrescar un cambio público sin recibir aviso ni correo. Una sesión de soporte puede refrescar cambios internos, incluidos los del propio actor. Una pérdida efectiva de gestión admite una invalidación genérica para retirar el contenido en caché. Los eventos internos posteriores se comprueban con los permisos vigentes. Las notificaciones del equipo quedan vinculadas al departamento y al cometido que justificó su creación. Una transferencia puede ocultar avisos antiguos incluso si el usuario conserva lectura pública. Al recuperarse la membresía, el aviso vuelve a la bandeja con su UUID y su estado de lectura anterior si la función, el destino y el contenido vuelven a ser elegibles. La recuperación de acceso por sí sola no crea un aviso ni reencola correo.
