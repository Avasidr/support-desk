# API REST de tickets

## Sesión SPA

La API usa Laravel Sanctum con la sesión web. En local, el backend escucha en `http://127.0.0.1:8000` y la SPA usa `http://127.0.0.1:5173`. Usar el mismo host, incluir credenciales en las peticiones y enviar `Accept: application/json`. La subida de adjuntos usa multipart. Las demás peticiones con cuerpo envían `Content-Type: application/json` y un objeto JSON.

1. Solicitar `GET /sanctum/csrf-cookie` con credenciales.
2. Enviar `POST /api/auth/login` con `email` y `password`. En las escrituras, enviar el valor descodificado de la cookie `XSRF-TOKEN` en `X-XSRF-TOKEN` y dejar que el navegador envíe la cookie de sesión.
3. Consultar `GET /api/auth/me` para recuperar el usuario actual. `POST /api/auth/logout` cierra la sesión y devuelve 204.

Todos los endpoints siguientes requieren cuenta activa y sesión SPA. Las rutas que incluyen `{ticket}` usan el ULID `public_id`. Las consultas GET llevan sus parámetros en la URL. Las escrituras admiten exclusivamente los campos del caso de uso en el cuerpo. Los identificadores de usuarios, departamentos y categorías son enteros positivos. Las fechas de respuesta se expresan en ISO 8601 UTC.

## Endpoints

En las tablas, las rutas son relativas a `/api/tickets`. Salvo los campos señalados como opcionales, los campos de entrada son obligatorios.

| Método | Ruta | Entrada | Resultado y permiso |
|---|---|---|---|
| GET | `/` | Filtros y página | 200, página de resúmenes visibles |
| POST | `/` | `subject` (3–180), `description` (1–10000), `destination_department_id`, `category_id`, `visibility` opcional | 201, detalle y cabecera `Location`. Actor con departamento de origen. Visibilidad inicial `PRIVATE` por defecto |
| GET | `/{ticket}` | — | 200, detalle con acciones para el usuario |
| GET | `/{ticket}/messages` | Página | 200, mensajes visibles del más antiguo al más reciente |
| POST | `/{ticket}/messages` | `body` (1–10000), `type` opcional | 201, mensaje creado. `PUBLIC` por defecto para solicitante o gestor. `INTERNAL` exige gestión |
| GET | `/{ticket}/activities` | Página | 200, historial visible del más antiguo al más reciente |
| GET | `/{ticket}/attachments` | Página | 200, metadatos visibles ordenados por alta (id interno ascendente) |
| POST | `/{ticket}/attachments` | Multipart con `file`, `message_id` y `visibility` opcionales | 201, metadatos del adjunto. Requiere permiso de escritura y ticket abierto |
| GET | `/{ticket}/attachments/{attachment}/download` | UUID del adjunto | 200, descarga autorizada en la sesión actual |
| POST | `/{ticket}/claim` | Vacío | 204, gestor elegible reclama el ticket libre |
| PATCH | `/{ticket}/assignment` | `assigned_to_id` | 204, supervisor asigna a un miembro elegible |
| DELETE | `/{ticket}/assignment` | Vacío | 204, supervisor retira la asignación |
| PATCH | `/{ticket}/status` | `status`, `body` opcional (1–10000) | 204, gestor. `WAITING_REQUESTER` requiere mensaje público |
| PATCH | `/{ticket}/priority` | `priority` | 204, supervisor |
| PATCH | `/{ticket}/category` | `category_id` | 204, supervisor. Conserva la prioridad |
| POST | `/{ticket}/transfer` | `destination_department_id`, `category_id` | 204, supervisor. Desasigna, recalcula prioridad y pasa a `OPEN` |
| POST | `/{ticket}/close` | `resolution` (1–10000) | 204, gestor. La resolución es pública dentro del ticket |
| POST | `/{ticket}/reopen` | `reason` (1–10000) | 204, solicitante o gestor. Vuelve a `RECEIVED` y conserva el motivo en el historial público |

Tras un 204, invalidar el resumen, el detalle, las opciones y el historial en la caché del cliente. Tras una transferencia o reasignación, una nueva consulta puede devolver 404.

### Catálogos de lectura

| GET relativo | Parámetros | Contenido |
|---|---|---|
| `/options/filters` | — | `data` contiene `statuses`, `priorities`, `visibilities`, `sort_fields` y `reference_filters` |
| `/options/filters/{field}` | Página | Para cada nombre de `reference_filters`, página de referencias distintas presentes en tickets visibles. Incluye referencias históricas que siguen apareciendo en esos tickets |
| `/options/departments` | — | Destinos activos que admiten altas. Requiere permiso de creación |
| `/options/categories` | `destination_department_id` | Categorías y subcategorías válidas para crear en ese destino. Requiere permiso de creación |
| `/{ticket}/options/assignees` | — | Usuarios activos con membresía activa en el destino activo. Requiere permiso de asignación |
| `/{ticket}/options/categories` | — | Categorías válidas del destino actual para reclasificar. Requiere permiso de reclasificación, incluso cuando el destino ha dejado de admitir altas |
| `/{ticket}/options/transfer-departments` | — | Destinos de transferencia admisibles distintos del actual. Requiere permiso de transferencia |
| `/{ticket}/options/transfer-categories` | `destination_department_id` | Categorías válidas en el nuevo destino. Requiere permiso de transferencia |

Los catálogos de elección devuelven `{"data":[{"id":7,"name":"Soporte técnico"}]}`. Las categorías de alta, transferencia y reclasificación incluyen `parent_id`, que vale `null` en la raíz. Cada opción es seleccionable por sí misma. Sólo aparecen cadenas activas completas del departamento. La vigencia del ticket se consulta en `actions`. Enviar una operación vuelve a comprobar elegibilidad, permisos y estado.

El catálogo de alta añade `automatic_priority` a cada categoría. `TicketPriorityResolver` usa la primera prioridad definida al subir por los ancestros y devuelve `MEDIUM` si la cadena no define ninguna. El resultado representa el estado del catálogo al leerlo. Al crear, el servidor valida la cadena y vuelve a resolver la prioridad.

El selector de destinos se alimenta directamente de `/api/tickets/options/departments`. Un departamento de origen puede aparecer en el perfil y quedar fuera de ese catálogo si tiene desactivada la admisión.

## Listado, búsqueda y paginación

| Parámetro | Valores y semántica |
|---|---|
| `q` | 1–180 caracteres UTF-8. ULID completo o subcadena literal del asunto, sin distinguir mayúsculas. `%`, `_` y `!` se buscan literalmente. Por ejemplo, enviar `q=100%25` busca el texto «100%» |
| `status` | `OPEN`, `RECEIVED`, `IN_PROGRESS`, `WAITING_REQUESTER`, `WAITING_EXTERNAL`, `CLOSED` |
| `exclude_closed` | `1` excluye `CLOSED` antes de paginar. Incompatible con `status`. Al omitirlo se aplica el comportamiento habitual |
| `priority` | `LOW`, `MEDIUM`, `HIGH`, `URGENT` |
| `visibility` | `PRIVATE`, `DEPARTMENT`, `ORGANIZATION` |
| `requester_department_id`, `destination_department_id` | Departamento de origen registrado o destino actual |
| `category_id`, `assigned_to_id`, `requester_id` | Coincidencia exacta con la referencia |
| `assigned` | `1` para asignados, `0` para sin asignar |
| `mine` | `1` limita al solicitante autenticado. `0` mantiene la vista general |
| `shared` | `1` limita a tickets de otros solicitantes con visibilidad de organización o compartidos con el departamento de origen del usuario. `0` mantiene la vista general |
| `manageable` | `1` limita a la cola que el actor puede gestionar según destino y asignación. `0` mantiene la vista general |
| `created_from`, `created_to` | Fechas de `0001-01-01` a `9999-12-31`, ambas inclusivas en UTC. Se admite un solo extremo. El día final incluye las horas anteriores a la medianoche siguiente |
| `sort` | `last_activity_at` por defecto, `created_at`, `subject` o `priority`. La prioridad usa el orden de gravedad |
| `direction` | `desc` por defecto o `asc`. Los empates se resuelven de forma estable por la clave interna en esa misma dirección |
| `page`, `per_page` | Página entre 1 y 2147483647, por defecto 1. Tamaño de 1 a 100, por defecto 25 |

Cada filtro restringe el conjunto ya visible. Una combinación sin coincidencias da una página vacía con `meta.total = 0`. Para un agente, `manageable=1&assigned=0` muestra la cola libre. Para un LEAD, `manageable=1&destination_department_id=7` muestra su cola departamental. Un ADMIN puede consultar la vista global. Los lectores de departamento dependen del origen guardado en cada ticket.

Las colecciones paginadas devuelven `data`, `links` (`first`, `last`, `prev`, `next`) y `meta` (`current_page`, `from`, `to`, `last_page`, `links`, `path`, `per_page`, `total`). `prev` y `next` pueden ser `null`. Una página vacía tiene `data: []` y límites `from` y `to` nulos. Los enlaces conservan los filtros. Mensajes y actividades se desempatan por su identificador.

## Recursos y permisos

| Recurso | Campos JSON |
|---|---|
| Resumen | `public_id`, `subject`, `status`, `priority`, `visibility`, `requester`, `requester_department`, `destination_department`, `category`, `assignee`, `created_at`, `last_activity_at` |
| Detalle | Todos los del resumen, más `description`, `first_response_at`, `resolution`, `closed_at`, `closed_by`, `visible_attachments_count`, `actions`, `available_statuses` |
| Mensaje | `id`, `author`, `type`, `body`, `created_at`, `visible_attachments_count` |
| Actividad | `id`, `actor`, `type`, `visibility`, `metadata`, `created_at` |

Las relaciones de persona, categoría y departamento se representan con `id` y `name`. `assignee`, `first_response_at`, `closed_at`, `closed_by` y `resolution` pueden valer `null`. El actor de una actividad puede ser nulo. La última actividad de un lector refleja el alta y los mensajes o actividades públicos. Un gestor ve la última actividad de gestión. El listado se ordena con la fecha que puede ver cada actor.

`actions` es un objeto con los booleanos `comment`, `add_internal_note`, `claim`, `assign`, `unassign`, `change_status`, `change_priority`, `change_category`, `transfer`, `close` y `reopen`. `available_statuses` contiene los destinos ordinarios desde el estado actual. La interfaz debe usar las operaciones dedicadas para cierre, reapertura y transferencia. Las opciones describen la instantánea del detalle. Cada Action vuelve a autorizar después de bloquear y recargar el ticket.

`PRIVATE` permite lectura al solicitante y al soporte autorizado. `DEPARTMENT` incorpora a los lectores del origen y `ORGANIZATION` a las cuentas activas. Un gestor es un ADMIN activo, un LEAD elegible del destino o un AGENT elegible del destino con ticket libre o asignado a sí mismo. Un supervisor es un ADMIN activo o un LEAD elegible del destino. Los permisos de soporte requieren departamento y membresía activos. Cada derecho independiente del solicitante o lector sigue vigente. Sólo gestores ven notas internas y actividades `SUPPORT`, también en los totales paginados. Tras una transferencia se evalúa el destino actual para todo el historial. [Reglas de dominio](DOMAIN_RULES.md)

El cliente puede usar `actions.unassign` para mostrar el control cuando haya una asignación que retirar. Repetir el DELETE sobre un ticket abierto que ya está libre devuelve 204 al supervisor autorizado. Los catálogos comunican las personas o destinos elegibles en ese momento.

Las claves opcionales de `metadata` dependen de `type`. `CREATED` admite `status` y `priority`. `STATUS_CHANGED`, `PRIORITY_CHANGED`, `CATEGORY_CHANGED` y `DEPARTMENT_CHANGED` admiten `from` y `to`. `ASSIGNED` y `UNASSIGNED` admiten esos dos campos y el `user_id` de registros históricos. `CLOSED` añade `resolution` y `REOPENED` añade `reason` a `from` y `to`. Los valores ausentes se omiten.

## Ejemplos ficticios

Crear con `POST /api/tickets` devuelve 201 con el detalle en `data` y el enlace del nuevo ticket en `Location`.

```json
{"destination_department_id":7,"category_id":12,"subject":"Impresora de recepción","description":"No imprime desde esta mañana."}
```

Añadir un mensaje con `POST /api/tickets/01J10000000000000000000001/messages`.

```json
{"body":"He enviado una página de prueba."}
```

Respuesta 201 de ejemplo.

```json
{
  "data": {
    "id": 31,
    "author": {"id": 4, "name": "Alex Demo"},
    "type": "PUBLIC",
    "body": "He enviado una página de prueba.",
    "created_at": "2026-12-03T10:15:00.000000Z",
    "visible_attachments_count": 0
  }
}
```

`GET /api/tickets?manageable=1&status=RECEIVED&sort=priority&direction=desc&per_page=10` recupera hasta diez tickets gestionables, empezando por los más urgentes.

## Adjuntos privados

El detalle incluye `actions.attach`, `actions.attach_internal` y el número de adjuntos visibles. La conversación incluye el recuento visible por mensaje. La página de adjuntos usa `data`, `links` y `meta` con los mismos parámetros `page` y `per_page` que la conversación. Vue puede agrupar los elementos de la página por `message_id`. Un valor nulo indica un archivo directo del ticket.

Enviar un solo archivo en el campo `file`. Se admiten JPG/JPEG, PNG, WEBP, GIF, PDF, DOCX, XLSX, PPTX, TXT, LOG y CSV. El archivo debe tener entre 1 y 10 485 760 bytes, el cuerpo completo admite 11 MiB y cada usuario dispone de 10 intentos por minuto entre todos los tickets. El nombre tiene hasta 240 bytes UTF-8, empieza por una letra o cifra y admite letras, marcas diacríticas, cifras, espacios, guion, guion bajo y paréntesis. Solo se admite el punto que precede a la extensión. Se excluyen nombres reservados de Windows. TXT, LOG y CSV requieren texto UTF-8 sin controles binarios ni las marcas de contenido activo que comprueba el servidor. Un CSV puede detectarse como texto plano.

Ejemplo ficticio con `fetch`, tras iniciar sesión y obtener la cookie CSRF. El navegador genera el límite multipart. Omitir `message_id` para un archivo directo. `visibility` admite `PUBLIC` (por defecto) o `SUPPORT`. Un mensaje interno fuerza `SUPPORT`.

```js
const ticketUrl = 'http://127.0.0.1:8000/api/tickets/01J10000000000000000000001'
const form = new FormData()
form.append('file', new File(['Equipo disponible'], 'diagnostico.txt'))
form.append('message_id', '31')
const response = await fetch(ticketUrl + '/attachments', {
  method: 'POST', credentials: 'include', body: form,
  headers: { Accept: 'application/json', 'X-XSRF-TOKEN': csrfToken }
})
```

Ejemplo de respuesta 201.

```json
{"data":{"id":"234aa5ee-b5c5-4db4-b54e-df7c2d9131a8","message_id":31,"visibility":"PUBLIC","original_name":"diagnostico.txt","mime_type":"text/plain","size_bytes":17,"created_at":"2026-12-03T10:16:00.000000Z"}}
```

Para descargar desde la SPA, realizar el GET con credenciales y con el origen de la SPA. Comprobar el resultado antes de crear el objeto descargable. El frontend puede usar `original_name` como nombre sugerido y revocar la URL del blob al terminar.

```js
const download = await fetch(ticketUrl + '/attachments/' + attachment.id + '/download', {
  credentials: 'include', headers: { Accept: 'application/octet-stream, application/json' }
})
if (download.ok) {
  const blob = await download.blob()
  // Save with attachment.original_name.
}
```

La descarga envía `Content-Disposition: attachment`, `application/octet-stream`, `nosniff` y caché privada sin almacenamiento. Un archivo invisible, ausente, de tamaño incoherente o de otro ticket devuelve 404. Un mensaje de otro ticket o invisible también devuelve 404 durante la asociación.

Crear primero el ticket o mensaje mediante JSON y conservar su respuesta. Si una subida falla, el recurso creado sigue disponible. Mostrar qué archivo falló y reintentar únicamente ese archivo tras corregirlo o renovar la sesión. Ante una respuesta perdida, refrescar primero la lista paginada y confirmar con el usuario antes de repetir una subida dudosa. Dos envíos aceptados crean dos evidencias, incluso con el mismo nombre. Tras un éxito, refrescar detalle, conversación, historial y listado.

Mantener en Vue un estado por archivo: pendiente, enviando, confirmado, fallido o pendiente de comprobar. Medir el progreso de envío con el evento de subida de `XMLHttpRequest` si se necesita un porcentaje. El 100 % de bytes enviados aún puede preceder a un 422 o a un fallo de persistencia. Mostrar éxito al recibir 201 y conservar el identificador del ticket o mensaje para el reintento individual. Ante 413 mostrar el límite incluso si un proxy responde sin JSON. Para un 429 respetar `Retry-After`.

## Errores HTTP

| Estado | Interpretación para el cliente |
|---|---|
| 400 / 415 | Cuerpo mal formado o con forma distinta de objeto, cuerpo en una lectura o formato de escritura incompatible |
| 401 | Falta autenticación |
| 403 | Cuenta inactiva o permiso insuficiente para una operación conocida. Un segundo claim sobre un ticket visible ya asignado se deniega por Policy |
| 404 | ULID inválido, inexistente o fuera del alcance. Con una sesión válida, el binding de un ticket oculto o inexistente devuelve el mismo mensaje antes de validar los parámetros de la operación. También se usa para destinos fuera del catálogo solicitado y nombres de filtro de referencia desconocidos |
| 405 | Método sin ruta, por ejemplo `PATCH /api/tickets/{ticket}` |
| 409 | Operación incompatible con el estado actual, como modificar un ticket cerrado, reabrir uno abierto o pedir una transición ordinaria imposible |
| 413 | El cuerpo multipart excede el límite de petición |
| 419 | Sesión SPA o comprobación de CSRF fallida. Restablecer la sesión y actualizar el token antes de otra escritura |
| 422 | Campos inválidos, parámetros ajenos, categoría o asignación inelegibles, o falta el texto exigido. Un ADMIN sin membresía elegible que intenta reclamarse un ticket recibe el error de elegibilidad del workflow |
| 429 | Límite de peticiones alcanzado donde está configurado. El login mantiene sus límites de ruta y de intentos |
| 5xx | Fallo del servidor. La respuesta de tickets contiene un mensaje genérico |
| 503 en subida | El SAPI debe aplicar `max_file_uploads=1`. El operador debe revisar el perfil PHP del proyecto antes del reintento |

Los errores llevan `message`. Los 409 y 422 añaden `errors` con listas por campo. Por ejemplo, un cambio a `WAITING_REQUESTER` sin mensaje devuelve 422.

```json
{"message":"A public message is required when waiting for the requester.","errors":{"body":["A public message is required when waiting for the requester."]}}
```

## Notificaciones y sincronización de la SPA

Sesión Sanctum activa, cookies de primera parte y CSRF en escrituras. La regla acordada conserva los campos y filtros actuales del ticket, incluido el orden por prioridad. El histórico de asignación, prioridad y reclasificación es de soporte. Un lector puede comparar los valores actuales de dos respuestas HTTP. Los canales nuevos respetan la visibilidad de cada hecho, también dentro de una operación compuesta.

| Método | Ruta | Respuesta |
|---|---|---|
| GET | `/api/notifications` | Página Laravel con `data`, `links` y `meta`. Admite `page`, `per_page` (1–100, predeterminado 25) y `status=read\|unread`. Omitir el filtro devuelve ambos estados. Orden por `created_at DESC, id DESC` |
| GET | `/api/notifications/unread-count` | `{"data":{"unread_count":3}}` |
| PATCH | `/api/notifications/{uuid}/read` | 204, también si estaba leída. Un UUID ajeno, invisible o inexistente devuelve el mismo 404 |
| PATCH | `/api/notifications/read-all` | 204, incluso si hay cero pendientes. Afecta a los avisos propios visibles en ese momento |
| GET | `/api/realtime/channel` | `data.channel` con el nombre privado de la sesión, sin prefijo de transporte. La respuesta impide almacenamiento en caché |
| POST | `/api/broadcasting/auth` | Recibe `socket_id` y `channel_name` con prefijo `private-`. Devuelve la firma del protocolo para ese socket y ese canal |

Las respuestas de la bandeja exponen exclusivamente `id` (UUID), `kind`, `ticket_public_id` (ULID), `created_at` y `read_at` (nulo si pendiente). La SPA abre `/tickets/{ticket_public_id}` y consulta el detalle mediante la API autenticada. Los valores de `kind` son `CREATED`, `ASSIGNED`, `UNASSIGNED`, `PUBLIC_REPLY`, `INTERNAL_NOTE`, `STATUS_CHANGED`, `PRIORITY_CHANGED`, `CATEGORY_CHANGED`, `DEPARTMENT_CHANGED`, `CLOSED`, `REOPENED`, `PUBLIC_ATTACHMENT` e `INTERNAL_ATTACHMENT`. La autorización precede a la paginación, al contador y a cada marcado. Los PATCH admiten cuerpo vacío u objeto JSON vacío. Un filtro desconocido o inválido devuelve 422.

La suscripción requiere la sesión web activa y el origen de la SPA. El endpoint de autorización rechaza con 403 el canal de otra persona o sesión y con 401 la ausencia de autenticación. La falta de sesión de primera parte o CSRF puede dar 419. Con el servicio deshabilitado, los endpoints de tiempo real devuelven 503 para una sesión autenticada.

**Integración con Vue y Echo.** Tras el login, la SPA obtiene el nombre y se suscribe con `Echo.private(channel).listen('.desk.refresh', handler)`. Usa `reverb`, la clave pública, host y puerto del WebSocket. El autorizador convierte `socketId` y `channelName` de Pusher en `socket_id` y `channel_name` para el POST a `/api/broadcasting/auth` mediante el cliente HTTP de la SPA (`withCredentials`, `withXSRFToken`). El punto inicial es `/sanctum/csrf-cookie`. La firma se solicita de nuevo al reconectar. El secreto de firma y el identificador de sesión sin derivar permanecen en el servidor.

El evento incluye `scope` con valor `inbox` o `workspace`. Cuando una pérdida de gestión o un cambio administrativo requiere comprobar de nuevo los permisos, incluye además `"recheck_access":true`. La carga prescinde de identificadores de ticket, acciones y contenido.

Para `inbox`, volver a consultar la bandeja y el contador. Para un `workspace` ordinario, agrupar ráfagas y revalidar en segundo plano las consultas activas de tickets, métricas y referencias de listado. Con `recheck_access` o al recuperar la conexión, retirar las instantáneas y consultar la autorización vigente. La SPA valida la sesión también al recuperar el foco. Un 404 del detalle retira el ticket y purga sus lecturas asociadas. Un 401 o 403 de sesión cierra el canal y limpia las consultas privadas. Un 403 de una operación requiere volver a consultar permisos y acciones. Las pestañas con la misma cookie comparten canal y comunican el cierre por `BroadcastChannel`. Otro login del mismo usuario tiene canal propio. La pestaña que inició la operación también puede recibir el refresco. Conservar las respuestas privadas exclusivamente en memoria.

## Dashboard y estadísticas

La sesión Sanctum activa puede consultar `GET /api/dashboard/{scope}/summary` y `GET /api/dashboard/{scope}/history`. Ambos devuelven un objeto `data` y cabecera `Cache-Control: private, no-store`. Un GET lleva sus filtros en la URL y el cuerpo vacío.

| `scope` | Cartera de tickets |
|---|---|
| `personal` | Tickets del solicitante autenticado, también para técnicos y ADMIN |
| `department` | Destinos con membresía y departamento activos. LEAD ve la cartera del destino y AGENT sus asignados y los libres. ADMIN con membresías puede consultar los destinos de esas membresías |
| `global` | ADMIN activo, incluidos destinos inactivos |

Filtros opcionales e independientes: `department_id` (entero positivo, destino actual), `from` y `to` (fechas UTC `YYYY-MM-DD`, inclusivas). Omitir un extremo deja el intervalo abierto por ese lado. La consulta sin fechas abarca todas las fechas disponibles. Un destino ajeno o inexistente produce el mismo conjunto vacío dentro de un alcance autorizado. Respuestas de error: 401 sin autenticación, 403 para cuenta inactiva o alcance sin permiso, 404 por ruta o alcance desconocidos y 422 por filtros no admitidos, fecha inválida o intervalo invertido.

**Resumen.** `GET /api/dashboard/department/summary?department_id=2&from=2026-03-01&to=2026-03-31` selecciona tickets creados en marzo que hoy pertenecen a la cartera. Devuelve su situación actual. `as_of` es el instante UTC de cálculo de las edades.

| Campos | Forma y significado |
|---|---|
| `total`, `open`, `pending`, `closed` | Enteros. Las tres últimas cantidades suman el total |
| `assigned`, `unassigned` | Enteros. Partición del total por responsable vigente, incluidos los cerrados |
| `by_status`, `by_priority` | Objetos que mapean cada valor del enum a su recuento, incluidos los ceros |
| `by_department`, `by_category` | Arrays de `{id,name,count}` para grupos representados, ordenados por ID ascendente |
| `workload` | Mismo formato. Solo en `department` y `global`. Cada técnico agrupa los tickets asignados que siguen sin cerrar |
| `mean_first_response_seconds`, `first_response_samples` | Media en segundos y cantidad de tickets con un intervalo válido |
| `mean_pending_age_seconds`, `oldest_pending_age_seconds`, `pending_age_samples` | Media, máximo y muestra de edad desde el alta de los tickets actualmente en espera |

**Histórico.** `GET /api/dashboard/global/history?from=2026-03-01&to=2026-03-31` aplica el periodo a cada alta, cierre o reapertura. Un ticket creado en febrero puede contribuir con un cierre de marzo. Ejemplo de forma para un periodo sin sucesos:

```json
{"data":{"created":0,"closed":0,"reopened":0,"reopened_tickets":0,"resolution_samples":0,"mean_resolution_seconds":null,"days":[]}}
```

`days` contiene objetos `{date,created,closed,reopened}` en orden ascendente de día UTC. Vue puede completar con ceros los días omitidos al dibujar un intervalo. `reopened` cuenta hechos y `reopened_tickets` cuenta tickets distintos en todo el intervalo. Una media sin muestra es `null`; el valor numérico cero representa un intervalo medido de cero segundos. Cada endpoint obtiene su propia instantánea. Una modificación entre las dos peticiones puede cambiar la cartera. Incluir alcance y filtros en la clave de caché del cliente, invalidar ante `workspace` y retirar los resultados al cambiar de identidad o perder el acceso. [Fórmulas y límites de atribución](DOMAIN_RULES.md#poblaciones-y-cálculo-de-métricas)

## Administración global

Todas las rutas de este bloque requieren sesión Sanctum de ADMIN activo, origen SPA y CSRF en escrituras. La base es `/api/admin/{catalog}`, con `users`, `departments`, `memberships` o `categories`. Los identificadores son enteros positivos. Los tickets conservan sus ULID.

| Método y sufijo | Resultado |
|---|---|
| GET base | Página Laravel con `data`, `links` y `meta`. Parámetros `page` desde 1 y `per_page` entre 1 y 100 (25 por defecto). |
| GET base/{id} | 200 con `data` y los campos de la tabla inferior. |
| POST base | 201 con el recurso creado. Enviar objeto JSON. |
| PATCH base/{id} | 200 con el recurso actualizado. Enviar los campos que cambian. `is_active: false` suspende el recurso. |
| POST /api/admin/users/{id}/password | 200 con el usuario. Cuerpo JSON con la nueva `password`; revoca todos sus logins. Límite de diez peticiones por minuto. |

| Catálogo | Campos devueltos además de id | Obligatorios en alta | Filtros además de is_active |
|---|---|---|---|
| users | name, email, department_id, role, is_active | name, email, role, password | q sobre nombre/correo, department_id, role |
| departments | code, name, color, sort_order, is_active, accepts_tickets | code, name | q sobre nombre/código, accepts_tickets |
| memberships | user_id, department_id, role, is_active | user_id, department_id, role | user_id, department_id, role |
| categories | department_id, parent_id, code, name, default_priority, sort_order, is_active | department_id, code, name | department_id obligatorio, q sobre nombre/código, parent_id |

En alta se puede enviar cualquier campo devuelto salvo `id`. En PATCH se conservan las dos referencias de la membresía y el departamento de la categoría. El cambio de contraseña tiene su propia ruta. `q` busca texto literal, hasta 120 caracteres, sin distinguir mayúsculas. Los filtros booleanos de URL aceptan 0 y 1. Los listados de departamentos y categorías ordenan por `sort_order` y después por id. Usuarios y membresías ordenan por id. Para navegar por el árbol, `?department_id=3&parent_id=` lista raíces, `&parent_id=8` lista hijos directos. Omitir parent_id devuelve el departamento completo por páginas con referencias al padre. Para mostrar equipos de un usuario o miembros de soporte de un departamento, filtrar `memberships` por la referencia correspondiente.

Los roles admitidos son USER/ADMIN y AGENT/LEAD. La prioridad opcional acepta LOW, MEDIUM, HIGH, URGENT o null. El nombre tiene hasta 120 caracteres. El código de departamento admite 50 y el de categoría 60. El orden es un entero entre 0 y 32767. El color admite `#RRGGBB` o null. Departamento de origen, categoría padre y prioridad admiten null. El correo se normaliza a minúsculas y tiene hasta 255 caracteres. La contraseña individual exige al menos 14 caracteres y hasta 72 bytes. Las altas usan actividad habilitada y orden cero por defecto. Los departamentos admiten altas por defecto.

Los errores usan 401 para sesión ausente o revocada, 403 para acceso denegado, 404 para recurso ausente, 405 para DELETE, 409 para la pérdida del último ADMIN activo y 422 con `errors` para referencias, ciclos, duplicados o campos inválidos. En escrituras, 400 indica JSON malformado y 415 un cuerpo con formato incompatible. El control CSRF puede responder 419. Las respuestas de lectura administrativa llevan `private, no-store`.

Vue debe tratar `desk.refresh` con `scope=workspace` como una indicación de volver a consultar identidad, permisos, catálogos y datos visibles. Un 401 requiere iniciar sesión. Revalidar también al recuperar foco, reconectar o abrir un selector, incluso si el socket anterior sigue abierto. El servidor aplica la autorización en cada petición.

## Seguimiento de responsables no elegibles

GET /api/tickets y GET /api/tickets/{public_id} incluyen el booleano `assignee_ineligible` cuando el actor puede supervisar ese ticket. Es verdadero cuando el estado es distinto de CLOSED, existe responsable y este ha perdido la elegibilidad en el destino actual por baja de cuenta, membresía o departamento. En tickets cerrados, sin asignar o con responsable elegible vale false. El campo se omite para los demás lectores, incluso cuando pueden consultar el ticket por otra vía. Vue debe distinguir campo ausente de valor false.

`GET /api/tickets?assignee_ineligible=1` devuelve exclusivamente los casos verdaderos, con los filtros y la paginación habituales. Un ADMIN activo consulta todos los destinos, incluidos los inactivos. Un LEAD activo solo consulta destinos activos donde mantiene esa membresía. Un usuario sin supervisión recibe 403. Para desactivar el filtro, omitirlo; 0 devuelve 422. Los totales y las páginas se calculan sobre el ámbito autorizado. La reactivación actualiza el indicador en la siguiente lectura.
