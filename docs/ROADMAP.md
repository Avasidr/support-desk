# Roadmap vivo

Leyenda: [x] integrado o diseño base acordado; [ ] pendiente. No representa porcentaje de esfuerzo. Actualizar con evidencias, no marcar completado solo por generar código.

- [x] Auditoría y análisis del producto original; arquitectura, modelo de dominio y diseño físico.
- [x] Entorno local y repositorio; PostgreSQL 17, migrations y constraints.
- [x] Enums, modelos Eloquent, relaciones, factories y datos ficticios.
- [x] Backend de autenticación Sanctum y selección de una base PostgreSQL de pruebas separada. La auditoría de dependencias y la suite verde constan como resultados históricos. Validación de navegador pendiente.
- [x] Policies y autorización departamental, filtrado de consultas y contenido interno.
- [x] Auditoría de traspaso en lectura. Checkout, destino efectivo de PHPUnit y recuentos demo contrastados.
- [x] Integrar el PR documental #5 en `main`. Squash verificado en `091398c`.
- [x] Aplicar y verificar Security Hardening en el entorno de trabajo. Cierre revisado con Auri; integración del PR #6 pendiente.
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

Los seis puntos siguientes fueron los criterios de trabajo. El 29-11-2026 se completó el corte en el volumen original y la suite pasó 35 pruebas y 294 aserciones. El [informe del corte](SECURITY_HARDENING.md) incluye la comparación de datos, la rotación, las denegaciones TCP y la validación HTTP. Los ensayos previos pasaron 33 pruebas y 286 aserciones por entorno. Después del corte se rotó la contraseña de las 12 cuentas demo y se completó la revisión final con 39 pruebas y 308 aserciones. El cierre del PR #6 repitió la suite en una instalación limpia, demostró la conservación de una revocación posterior y restauró el respaldo actualizado. Quedan la integración y la decisión de retención de copias.

1. **Configuración privada.** Compose obtiene el secreto administrativo del archivo privado. Los ejemplos describen identidades separadas para desarrollo, migración y testing. La credencial históricamente visible fue rotada en PostgreSQL y el login quedó deshabilitado.
2. **PostgreSQL y volumen existente.** Inventariar roles y conexiones, verificar el acceso administrativo de recuperación y aplicar ADR-21. Separar las credenciales de administración, migraciones de desarrollo, ejecución habitual y testing. Validar el acceso de Laravel a objetos existentes y futuros y la denegación de DDL permanente. El mismo login de pruebas debe poder migrar y probar en `support_desk_test` y recibir una denegación al conectar a `support_desk`. Preservar el volumen y cotejar la demo. Ensayar el aprovisionamiento en una instalación aislada apta para CI. Véase el [plan de privilegios y rotación](DATABASE.md).
3. **Arranque seguro de PHPUnit.** `Tests\TestCase::refreshApplication()` verifica la configuración después del bootstrap y antes de los callbacks paralelos y de `setUpTraits()`. Exige entorno `testing`, driver `pgsql` y `support_desk_test` en la conexión efectiva de escritura. Rechaza caché de configuración, URL, conexiones separadas y ejecución paralela. El XML fija el destino incluso con variables heredadas en Windows. Los casos negativos comprueban que el fallo se produce antes del trait. Las pruebas de integración mantienen transacciones y factories.
4. **Autorización departamental.** Compartir el criterio de membresía y departamento activos entre `AuthenticatedUserResource` y `TicketAccess`; aplicar el mismo alcance a Policies, listados y contenido interno. Cubrir agente y lead antes y después de desactivar/reactivar el destino, membresía desactivada, solicitante, lector y `ADMIN`. Un departamento activo que haya dejado de admitir altas seguirá gestionando los tickets existentes. Las pruebas de alta y transferencia se añadirán al implementar esas Actions.
5. **Factories, instalación y seeders.** Corregir el tipo de `CategoryFactory::childOf()` y comprobar que la hija comparte departamento y referencia a su padre. Alinear `.env.example` y `composer setup` con PostgreSQL y revisar las migraciones automáticas antes de cualquier ejecución. El seeder por defecto deberá dejar de crear cuentas activas con contraseña fija. Mantener la demo como operación explícita, limitada a local/testing. Verificar la instalación en un entorno aislado del volumen de trabajo.
6. **Regresión y cierre.** Confirmar primero destino efectivo y permisos. Ejecutar después los casos específicos y la suite completa sobre `support_desk_test`. Revisar el diff, verificar 54 tickets y 12 usuarios en desarrollo y comparar también el resto del inventario de [DATABASE.md](DATABASE.md). Registrar resultados reales, incidencias y próximo paso en el diario.

## Validación posterior del ZIP

Comparar las firmas y dependencias con la rama endurecida. Además de los 12 casos originales, cubrir mensaje de soporte frente a solicitante con doble rol, cambio sin mensaje, espera con mensaje vacío, ciclos y ancestros inválidos incluso por encima de una prioridad definida. Verificar lecturas internas de ambos equipos tras una transferencia, primera respuesta e historial preservados. Probar el rollback de una mutación rechazada y el doble claim con dos conexiones independientes. La API de tickets seguirá a la validación del workflow.
