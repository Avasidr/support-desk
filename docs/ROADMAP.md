# Roadmap vivo

Leyenda: [x] integrado o diseño base acordado; [ ] pendiente. No representa porcentaje de esfuerzo. Actualizar con evidencias, no marcar completado solo por generar código.

- [x] Auditoría y análisis del producto original; arquitectura, modelo de dominio y diseño físico.
- [x] Entorno local y repositorio; PostgreSQL 17, migrations y constraints.
- [x] Enums, modelos Eloquent, relaciones, factories y datos ficticios.
- [x] Backend de autenticación Sanctum y selección de una base PostgreSQL de pruebas separada. La auditoría de dependencias y la suite verde constan como resultados históricos. Validación de navegador pendiente.
- [x] Policies y autorización departamental, filtrado de consultas y contenido interno.
- [x] Auditoría de traspaso en lectura. Checkout, destino efectivo de PHPUnit y recuentos demo contrastados.
- [ ] Integrar el PR documental de `docs/project-context` en `main` cuando la autora autorice el merge.
- [ ] Completar `feature/security-hardening` según el plan de esta página.
- [ ] En `feature/ticket-workflow`, revisar el ZIP recuperado sobre la base endurecida e incorporar sus 11 Actions, 3 servicios y 12 casos originales. Ampliar la cobertura antes de integrar la fase.
- [ ] API REST: contratos, Controllers, Form Requests, Resources, catálogo y elegibilidad, listado/búsqueda/filtros/paginación/detalle, acciones, errores y permisos. Tests HTTP positivos y negativos; evitar filtraciones por relaciones, conteos y filtros OR.
- [ ] Adjuntos: subida validada (tamaño, MIME/extensiones permitidas, nombre seguro), almacenamiento privado, descarga autorizada, asociación correcta ticket/mensaje, limpieza ante errores y tests.
- [ ] Notificaciones persistentes y correo asíncrono: reglas destinatarios, preferencias si se acuerdan, leídas/no leídas, colas y retry, no filtrar contenido. Correo local gratuito (p. ej. Mailpit como propuesta).
- [ ] Reverb: eventos tras commit, canales privados y autorización/revocación, cliente Vue, reconexión/invalidation, tests. No sustituirlo por polling como solución final sin acuerdo.
- [ ] Dashboard: totales/estados/prioridades, filtros por fechas y departamentos, tiempos de primera respuesta y resolución, series temporales. Precisar métricas (reaperturas, zonas horarias, denominadores) y probar acceso.
- [ ] Vue 3 + TS + Tailwind + Vite, Pinia, TanStack Query, Router: login, layout, dashboard, cola/listado, detalle/timeline, creación, filtros, acciones permitidas, notas/adjuntos, notificaciones, accesibilidad, responsive, estados loading/error/empty. Revisar alcance de administración de catálogos y usuarios.
- [ ] Integración real de cookies/CSRF, frontend unit tests y Playwright E2E, prueba de concurrencia real, seguridad y regresiones. Validar roles y seis estados.
- [ ] Dockerización completa, instrucciones de instalación reproducible, CI/CD GitHub Actions, auditorías Composer/npm, Dependabot, despliegue/demo sin coste obligatorio. Verificar límites y licencias de servicios opcionales.
- [ ] Documentación final Universae: requisitos y rúbrica a confirmar, arquitectura, ERD, casos de uso, decisiones, seguridad, pruebas y capturas reales, manual de instalación/usuario, conclusiones. No inventar resultados o fechas.
- [ ] Presentación y defensa: demo y guion, explicación del código y decisiones; revisar requisitos académicos.

## Plan técnico de security hardening

El plan se ejecutará en la futura rama `feature/security-hardening`. Cada paso incluye la evidencia requerida para darlo por completado.

1. **Configuración privada.** Retirar el literal de Compose. Preparar ejemplos sin secretos para Compose, desarrollo y testing con nombres de base explícitos y credenciales distintas. Mantener los valores reales en archivos locales ignorados. Comprobar que la ausencia de una credencial obligatoria falla de forma explícita y revisar los archivos rastreados sin mostrar valores. La rotación sigue siendo necesaria porque el literal ya figura en el historial.
2. **PostgreSQL y volumen existente.** Inventariar roles y conexiones, verificar el acceso administrativo de recuperación y aplicar ADR-21. Separar las credenciales de administración, migraciones de desarrollo, ejecución habitual y testing. Validar el acceso de Laravel a objetos existentes y futuros y la denegación de DDL permanente. El mismo login de pruebas debe poder migrar y probar en `support_desk_test` y recibir una denegación al conectar a `support_desk`. Preservar el volumen y cotejar la demo. Ensayar el aprovisionamiento en una instalación aislada apta para CI. Véase el [plan de privilegios y rotación](DATABASE.md).
3. **Arranque seguro de PHPUnit.** Centralizar en `Tests\TestCase` una comprobación posterior a la carga de configuración y anterior a `setUpTraits()`. En la versión instalada, un punto candidato es `createApplication()`, después del bootstrap de la aplicación y antes de devolverla. Validar entorno `testing`, driver efectivo `pgsql` y `SELECT current_database()` en la conexión que usará la prueba. Fallar antes de cualquier escritura si falta una condición o falla la conexión. Revisar las variables heredadas, `DB_URL`, caché de configuración y precedencia de `phpunit.xml`. Probar el arranque válido y los escenarios de configuración incorrecta mediante una preparación testigo que registre si se alcanzó el trait, sin hacer escrituras de prueba en desarrollo. Mantener transacciones y factories.
4. **Autorización departamental.** Compartir el criterio de membresía y departamento activos entre `AuthenticatedUserResource` y `TicketAccess`; aplicar el mismo alcance a Policies, listados y contenido interno. Cubrir agente y lead antes y después de desactivar/reactivar el destino, membresía desactivada, solicitante, lector y `ADMIN`. Un departamento activo que haya dejado de admitir altas seguirá gestionando los tickets existentes. Las pruebas de alta y transferencia se añadirán al implementar esas Actions.
5. **Factories, instalación y seeders.** Corregir el tipo de `CategoryFactory::childOf()` y comprobar que la hija comparte departamento y referencia a su padre. Alinear `.env.example` y `composer setup` con PostgreSQL y revisar las migraciones automáticas antes de cualquier ejecución. El seeder por defecto deberá dejar de crear cuentas activas con contraseña fija. Mantener la demo como operación explícita, limitada a local/testing. Verificar la instalación en un entorno aislado del volumen de trabajo.
6. **Regresión y cierre.** Confirmar primero destino efectivo y permisos. Ejecutar después los casos específicos y la suite completa sobre `support_desk_test`. Revisar el diff, verificar 54 tickets y 12 usuarios en desarrollo y comparar también el resto del inventario de [DATABASE.md](DATABASE.md). Registrar resultados reales, incidencias y próximo paso en el diario.

## Validación posterior del ZIP

Comparar las firmas y dependencias con la rama endurecida. Además de los 12 casos originales, cubrir mensaje de soporte frente a solicitante con doble rol, cambio sin mensaje, espera con mensaje vacío, ciclos y ancestros inválidos incluso por encima de una prioridad definida. Verificar lecturas internas de ambos equipos tras una transferencia, primera respuesta e historial preservados. Probar el rollback de una mutación rechazada y el doble claim con dos conexiones independientes. La API de tickets seguirá a la validación del workflow.
