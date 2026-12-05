# Roadmap vivo

Leyenda: [x] integrado o diseño base acordado; [ ] pendiente. No representa porcentaje de esfuerzo. Actualizar con evidencias, no marcar completado solo por generar código.

- [x] Auditoría y análisis del producto original; arquitectura, modelo de dominio y diseño físico.
- [x] Entorno local y repositorio; PostgreSQL 17, migrations y constraints.
- [x] Enums, modelos Eloquent, relaciones, factories y datos ficticios.
- [x] Backend de autenticación Sanctum y selección de una base PostgreSQL de pruebas separada. La auditoría de dependencias y la suite verde constan como resultados históricos. Validación de navegador pendiente.
- [x] Policies y autorización departamental, filtrado de consultas y contenido interno.
- [x] Auditoría de traspaso en lectura. Checkout, destino efectivo de PHPUnit y recuentos demo contrastados.
- [x] Integrar el PR documental #5 en `main`. Squash verificado en `091398c`.
- [x] Aplicar y verificar Security Hardening en el entorno de trabajo. Cierre revisado con Auri e integrado en `bd2e845` mediante el PR #6.
- [x] Implementar y validar localmente las 11 Actions y los tres servicios de Ticket Workflow. La suite incluye los 12 casos recuperados y once pruebas adicionales.
- [x] Revisar `feature/ticket-workflow` con Auri y ejecutar las once Actions con APP en una instalación aislada de ADR-21.
- [x] Integrar el PR #7 de Ticket Workflow. Árbol del squash `60f596a` idéntico al de `d2ffe35`.
- [x] Implementar y validar localmente la API REST de tickets y catálogos. Pasaron 77 pruebas con 931 aserciones y se recorrieron las 23 rutas con el rol APP en PostgreSQL desechable. [Contrato](API.md)
- [x] Revisar el contrato con la autora y Auri y verificar el diff de entrega con las regresiones de visibilidad y validación.
- [x] Integrar el PR #8. Árbol del squash `ce49768` idéntico al de `47cabe1`.
- [x] Implementar y validar localmente la gestión privada de adjuntos. Contrato, compensación, reconciliación y prueba HTTP con APP documentados.
- [x] Revisar la entrega de adjuntos con la autora y Auri y activarla en desarrollo con un respaldo verificado. La suite definitiva pasó 112 pruebas con 1092 aserciones.
- [x] Integrar el PR #9 de adjuntos por squash en `7119ddf`. El árbol coincide con `95ca31f`.
- [x] Implementar localmente notificaciones, bandeja HTTP, correo asíncrono y Reverb con canales privados por sesión. Ensayo con PostgreSQL, Mailpit y WebSocket reales. [Operación](ARCHITECTURE.md#operación-local)
- [x] Revisar el bloque con la autora y Auri y activar los transportes locales. API, SMTP y WebSocket se verificaron con APP restringido. El consumidor Echo corresponde a la futura SPA.
- [x] Verificar el squash del PR #10 en `4ec85d6` y validar el backend del dashboard en la rama de feature: distribuciones, carga, tiempos, evolución y reaperturas, con scopes y filtros. [Contrato y muestras](API.md#dashboard-y-estadísticas)
- [x] Verificar el squash del PR #11 en `c4b8c4d` e implementar y probar en `feature/administration` los cuatro catálogos, auditoría, coordinación con Ticket Workflow e invalidación de acceso.
- [x] Revisar administración con Auri, verificar la integración del PR #12 en `e070aae` y activar la migración 14 en desarrollo con OWNER.
- [x] Verificar la integración del PR #13. El árbol del squash `d2ba65a` coincide con `ad4ef95`.
- [x] Integrar la SPA con sesión, panel, tickets, adjuntos, notificaciones con Echo y cuatro catálogos administrativos. Base de Vue en `8c7544e`. [Arquitectura y validación](FRONTEND.md)
- [x] Incorporar las decisiones de la revisión con Auri en la SPA independiente. Slate y Violet, vistas para solicitantes y soporte, detalle adaptable, estadísticas desplegables y panel de notificaciones. [Guía de la SPA](FRONTEND.md#revisión-de-interfaz-con-auri)
- [x] Revisar la interfaz con Auri en ADMIN, ambos temas y móvil de 412 × 915 px. Verificar el squash del PR #15 en `ca0b866`, con árbol idéntico al de `ee3cf2c`.
- [x] Validar el ajuste final de la SPA con APP aislado, tres escenarios en Edge y la suite de Laravel. [Evidencia](DEVELOPMENT_LOG.md#05-12-2026--ajuste-final-del-espacio-de-soporte)
- [x] Revisar el ajuste final de la SPA con Auri y verificar el squash del PR #16 en `3c47db4`, con árbol idéntico al de `3ab8ce8`. [Caché, panel y alta](FRONTEND.md#ajuste-final-de-la-spa)
- [x] Validar el cierre académico, con regresiones de permisos y textos, ambos temas en Edge y comprobación de los datos actuales de desarrollo. [Evidencia](DEVELOPMENT_LOG.md#05-12-2026--cierre-académico-de-support-desk)
- [x] Validar cookies y CSRF, roles, workflow, adjuntos, notificaciones, Reverb y administración con Edge y APP aislado. Pasaron 2 escenarios Playwright, 4 pruebas Vitest y 157 pruebas Laravel con 1412 aserciones. [Evidencia](DEVELOPMENT_LOG.md)
- [ ] Dockerización completa, instrucciones de instalación reproducible, CI/CD GitHub Actions, auditorías Composer/npm, Dependabot, despliegue/demo sin coste obligatorio. Verificar límites y licencias de servicios opcionales.
- [ ] Documentación final Universae: requisitos y rúbrica a confirmar, arquitectura, ERD, casos de uso, decisiones, seguridad, pruebas y capturas reales, manual de instalación/usuario, conclusiones. No inventar resultados o fechas.
- [ ] Presentación y defensa: demo y guion, explicación del código y decisiones; revisar requisitos académicos.

## Mejoras posteriores a la entrega académica

- [ ] Política de autoasignación configurable por departamento.
- [ ] Revisión y ampliación de los estados de ticket.
- [ ] Ampliación de categorías y subcategorías.
- [ ] Evaluación de una urgencia independiente de la prioridad.
- [ ] Auditoría de accesibilidad con lector de pantalla.
- [ ] Validación en otros navegadores.
- [ ] Dockerización completa, CI/CD y despliegue.

## Plan técnico de security hardening

Los seis puntos siguientes fueron los criterios de trabajo. El 29-11-2026 se completó el corte en el volumen original y la suite pasó 35 pruebas y 294 aserciones. El [informe del corte](SECURITY_HARDENING.md) incluye la comparación de datos, la rotación, las denegaciones TCP y la validación HTTP. Los ensayos previos pasaron 33 pruebas y 286 aserciones por entorno. Después del corte se rotó la contraseña de las 12 cuentas demo y se completó la revisión final con 39 pruebas y 308 aserciones. El cierre del PR #6 repitió la suite en una instalación limpia, demostró la conservación de una revocación posterior y restauró el respaldo actualizado. El PR #6 quedó integrado. Sigue pendiente acordar la retención de copias.

1. **Configuración privada.** Compose obtiene el secreto administrativo del archivo privado. Los ejemplos describen identidades separadas para desarrollo, migración y testing. La credencial históricamente visible fue rotada en PostgreSQL y el login quedó deshabilitado.
2. **PostgreSQL y volumen existente.** Inventariar roles y conexiones, verificar el acceso administrativo de recuperación y aplicar ADR-21. Separar las credenciales de administración, migraciones de desarrollo, ejecución habitual y testing. Validar el acceso de Laravel a objetos existentes y futuros y la denegación de DDL permanente. El mismo login de pruebas debe poder migrar y probar en `support_desk_test` y recibir una denegación al conectar a `support_desk`. Preservar el volumen y cotejar la demo. Ensayar el aprovisionamiento en una instalación aislada apta para CI. Véase el [plan de privilegios y rotación](DATABASE.md).
3. **Arranque seguro de PHPUnit.** `Tests\TestCase::refreshApplication()` verifica la configuración después del bootstrap y antes de los callbacks paralelos y de `setUpTraits()`. Exige entorno `testing`, driver `pgsql` y `support_desk_test` en la conexión efectiva de escritura. Rechaza caché de configuración, URL, conexiones separadas y ejecución paralela. El XML fija el destino incluso con variables heredadas en Windows. Los casos negativos comprueban que el fallo se produce antes del trait. Las pruebas de integración mantienen transacciones y factories.
4. **Autorización departamental.** Compartir el criterio de membresía y departamento activos entre `AuthenticatedUserResource` y `TicketAccess`; aplicar el mismo alcance a Policies, listados y contenido interno. Cubrir agente y lead antes y después de desactivar/reactivar el destino, membresía desactivada, solicitante, lector y `ADMIN`. Un departamento activo que haya dejado de admitir altas seguirá gestionando los tickets existentes. El workflow ya cubre la admisión en alta y transferencia.
5. **Factories, instalación y seeders.** Corregir el tipo de `CategoryFactory::childOf()` y comprobar que la hija comparte departamento y referencia a su padre. Alinear `.env.example` y `composer setup` con PostgreSQL y revisar las migraciones automáticas antes de cualquier ejecución. El seeder por defecto deberá dejar de crear cuentas activas con contraseña fija. Mantener la demo como operación explícita, limitada a local/testing. Verificar la instalación en un entorno aislado del volumen de trabajo.
6. **Regresión y cierre.** Confirmar primero destino efectivo y permisos. Ejecutar después los casos específicos y la suite completa sobre `support_desk_test`. Revisar el diff, verificar 54 tickets y 12 usuarios en desarrollo y comparar también el resto del inventario de [DATABASE.md](DATABASE.md). Registrar resultados reales, incidencias y próximo paso en el diario.

## Cierre local de Ticket Workflow

El 03-12-2026 pasaron 23 pruebas específicas con 338 aserciones y la suite completa con 62 pruebas y 646 aserciones. La validación incluyó dos escritores PostgreSQL en contención, rollback tras un fallo de persistencia y acceso al historial después de transferir. El diario recoge la comprobación de la demo y el punto de reanudación.
