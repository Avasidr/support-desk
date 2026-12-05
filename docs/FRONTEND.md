# SPA de Support Desk

La SPA y la API se ejecutan como procesos independientes. Vue compone la interfaz, Vue Router controla la navegación y Laravel autoriza cada lectura y escritura. El idioma visible es español.

| Área | Versiones del lockfile |
| --- | --- |
| Entorno | Node 24.19.0 y npm 11.0.0 verificados |
| Interfaz | Vue 3.5.47, Vue Router 4.6.5, Tailwind CSS 4.3.5 |
| Compilación | TypeScript 5.9.3, Vite 8.4.1, vue-tsc 3.3.14 |
| Estado y API | Pinia 3.0.4, TanStack Vue Query 5.108.4, Axios 1.22.0 |
| Tiempo real | Laravel Echo 2.6.3, Pusher JS 8.6.0 |
| Iconos e histórico | Lucide Vue 1.87.0 (ISC), Chart.js 4.6.2 (MIT) |
| Validación | ESLint 10.16.0, Vitest 5.1.2, Playwright 1.65.2 |

## Arranque en Windows

1. Ejecuta `npm.cmd ci` en `frontend` con Node 24 o Node 22.13 como mínimo dentro de la serie 22. El lockfile fija las dependencias directas y transitivas. El ensayo aislado completo requiere Node 24.
2. Crea `frontend/.env.local` a partir de `frontend/.env.example`. Usa la misma clave **pública** de aplicación de Reverb que el backend en `VITE_REVERB_APP_KEY`. Todas las variables `VITE_*` son accesibles desde el navegador. El secreto de firma permanece en Laravel. Mantén `127.0.0.1` para la API, la SPA y Reverb.
3. En la raíz, ejecuta `powershell.exe -NoProfile -ExecutionPolicy RemoteSigned -File .\dev.ps1 start -Frontend`. La SPA abre en [127.0.0.1:5173](http://127.0.0.1:5173). PHP sirve la API en 8000, Reverb escucha en 8080 y Mailpit recibe el correo local. El script comprueba la propiedad del listener al iniciar Vite.
4. Si necesitas ver la salida de Vite durante el desarrollo, usa `npm.cmd run dev` en `frontend` con 5173 disponible. La opción `-Frontend` del script es opcional para flujos que solo requieren Laravel. Usa `status`, `restart -Frontend` y `stop` para los procesos gestionados.

## Estructura y seguridad

- `views/` implementa pantallas con Composition API y carga por ruta. `layouts/` contiene la navegación, el perfil y la campana. `components/` contiene tablas y controles de uso común, diálogos nativos, paginación, selectores paginados, estados de consulta y módulos de detalle.
- `stores/` conserva la sesión y la preferencia visual en Pinia. `services/` configura Axios, el cliente TanStack Query y las claves de ticket. `types/` representa los Resources de Laravel. Los composables coordinan las escrituras y Echo.
- Las escrituras Sanctum utilizan cookies y el encabezado CSRF. La caché privada reside en memoria. Al invalidar la sesión se cancelan las consultas, se vacía la caché y se desconecta Echo. Las respuestas HTTP iniciadas en una generación anterior se descartan.
- El canal Reverb transmite indicaciones para releer el espacio de trabajo o la bandeja. La aplicación agrupa ráfagas y vuelve a consultar después de conectar y recuperar el foco. La bandeja consulta periódicamente mientras el canal no está conectado. Los permisos y acciones se vuelven a determinar mediante la API.
- Los textos de tickets y mensajes se interpolan como texto. Las descargas usan un GET autenticado y una URL de objeto temporal. Ante una subida incierta, el usuario verifica el listado reciente y confirma antes de reenviar el archivo.
- Los tokens de color, superficie, borde, foco, espaciado y tamaño del layout se ajustan en `src/styles.css`. El tema sigue el sistema por defecto y la persona puede elegir claro u oscuro. La tabla de histórico acompaña a la gráfica de Chart.js. [Licencia de Lucide](https://lucide.dev/license) · [Licencia de Chart.js](https://www.chartjs.org/docs/latest/notes/license.html)

## Pantallas y recorridos

| Pantalla | Contrato |
| --- | --- |
| Login y perfil | `/sanctum/csrf-cookie` y `/api/auth/*` |
| Panel | Resumen e histórico personal, departamental y global. Filtros UTC, distribuciones, carga y medias con denominadores |
| Tickets | Mis tickets, cola y todos los visibles. Búsqueda, filtros, ordenación y página del servidor. Alta con catálogo jerárquico e indicador de responsable no elegible para supervisión |
| Detalle | Conversación paginada, respuestas y notas, actividades, acciones y transiciones del Resource, cierre y reapertura |
| Adjuntos | Subida individual con progreso, adjunto de ticket o mensaje, descarga autenticada y visibilidad de soporte |
| Notificaciones | Campana, bandeja por estado, marcado individual y masivo, enlaces a tickets y canal de sesión |
| Administración | Usuarios, departamentos, membresías y categorías, altas, ediciones, actividad y restablecimiento administrativo |

El selector de referencias carga páginas al abrirse. Los catálogos de alta y de operaciones de ticket usan los endpoints específicos del contrato. Las relaciones de una membresía se muestran con sus identificadores en la tabla. Los formularios muestran los nombres de las opciones al elegirlas. [Contrato HTTP](API.md)

## Revisión de interfaz con Auri

- Los tickets propios y compartidos se muestran en tarjetas. Las colas y la vista general de soporte usan tablas compactas. La pestaña Compartidos combina el filtro `shared=1` de la API con búsqueda, estado y paginación.
- El alta muestra la identidad y el departamento de origen obtenidos de la sesión. El resumen lateral refleja destino, categoría, asunto y visibilidad. El servidor sigue determinando el solicitante y validando las selecciones.
- Desde 1280 px, el detalle distribuye información, conversación y gestión en tres columnas. Los laterales permanecen visibles al desplazar la conversación cuando hay espacio y sus contenidos largos pueden desplazarse de forma independiente. A menor ancho, los botones de sección exponen los mismos paneles. Los mensajes internos tienen una etiqueta y una superficie propias.
- El panel de soporte mantiene visibles los recuentos principales. Al desplegar las estadísticas consulta el histórico y carga la gráfica. La campana muestra el contador y abre un panel nativo con los cinco avisos recientes, marcado individual y acceso a la bandeja completa.
- La base Slate, el acento Violet, los colores semánticos, los radios y las sombras se ajustan mediante `src/styles.css`. Los modos claro, oscuro y del sistema comparten componentes y los iconos proceden de Lucide.

## Validación reproducible

```powershell
cd frontend
npm.cmd ci
npm.cmd run typecheck
npm.cmd run lint
npm.cmd test
npm.cmd run build
npm.cmd audit
npm.cmd audit --omit=dev
cd ../backend
node tests/Integration/delivery.mjs --frontend
```

El ensayo de navegador reutiliza el aprovisionamiento aislado de entrega. Crea una instalación temporal PostgreSQL con privilegios APP, cuentas ficticias, almacenamientos independientes para adjuntos y el build de la SPA, Mailpit, Reverb y un worker. Sirve el build en puertos de loopback libres y ejecuta Playwright con Edge en Windows. En otros sistemas usa Chromium de Playwright por defecto. Se puede seleccionar otro canal instalado con `DESK_E2E_BROWSER`. El ensayo cierra los procesos y contenedores que inicia.

El entorno de navegador obtiene su destino y credenciales ficticias del ejecutor. `npm.cmd run test:e2e` solo es válido dentro de ese entorno. Las pruebas unitarias de Vitest son independientes de Laravel. La suite PHPUnit sigue requiriendo `support_desk_test` y su writer restringido.

La validación local pasó typecheck, lint, build, 4 pruebas Vitest y 2 escenarios Playwright en Edge. Laravel pasó 157 pruebas con 1412 aserciones. El diario registra la cobertura y las comprobaciones del entorno. [Resultados](DEVELOPMENT_LOG.md#05-12-2026--spa-de-support-desk)

## Límites

La validación de formatos del cliente cubre extensión, nombre y tamaño. Laravel determina el tipo real y la admisión. La gráfica usa los días de eventos devueltos por la API y su tabla permite comprobar los valores exactos. El ensayo automatizado usa perfiles ficticios y Edge en Windows. Quedan pendientes la revisión visual con Auri, comprobaciones con lectores de pantalla y una matriz de navegadores más amplia. La dockerización completa y el despliegue online tienen su propio bloque.
