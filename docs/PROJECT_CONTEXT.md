# Contexto y alcance

## Objetivo
Support Desk es una plataforma de soporte interno departamental, independiente, basada en situaciones de trabajo reales. Sirve tanto para portfolio profesional como para proyecto final de grado de DAW en Universae. Se busca un producto completo, demostrable y mantenible, no un CRUD básico ni una copia del sistema original. Presupuesto obligatorio de tecnologías/servicios: 0 €. Usar datos ficticios y código propio; no incluir materiales de la empresa de origen. La documentación académica y la defensa se redactarán después de implementar y verificar el producto; conservar evidencias desde ahora. El idioma de la interfaz y los requisitos formales exactos de la memoria se deberán confirmar antes de cerrar la entrega.

## Alcance funcional
- Autenticación de empleados, cuentas activas, sesiones y permisos globales/departamentales; membresías de soporte múltiples.
- Crear, consultar, buscar, filtrar y paginar tickets; visibilidad privada/departamental/organizacional; categorías jerárquicas y prioridad automática.
- Cola de soporte y asignaciones, respuestas públicas/notas internas, historial, estados, transferencias, cierre con resolución y reapertura con motivo.
- Adjuntos privados con acceso autorizado; notificaciones persistentes, correo asíncrono y tiempo real mediante Reverb/canales privados.
- Dashboard y estadísticas con filtros autorizados; tiempos de atención/resolución, estados, prioridades y evolución temporal (fórmulas y poblaciones documentadas en las reglas de dominio); interfaz Vue responsive con navegación, formulario de alta, listado/cola, detalle con timeline y acciones según permisos.
- Gestión de usuarios, departamentos, categorías y membresías, con catálogos administrativos y operaciones de ciclo de vida auditadas. El esquema actual representa una organización.
- Testing unitario/integración/E2E, seguridad, Docker reproducible, CI/CD, Dependabot, README de instalación, memoria y defensa.

## Estado al 03-12-2026

El backend integrado en `150bca1` contiene el esquema PostgreSQL, los modelos y datos demo, la autenticación SPA y la autorización mediante Policies. El PR documental #5 quedó integrado en `091398c`. En `feature/security-hardening`, el bloque A pasó dos ensayos y la transición real de PostgreSQL. La revisión final cerró la rotación demo y la suite de la instancia real pasó 39 pruebas con 308 aserciones. El cierre para el PR #6 reprodujo ese resultado en una instalación limpia y verificó el respaldo posterior a la rotación en otra instancia aislada. El PR #6 se integró por squash en `bd2e845`. Sobre esa base, `feature/ticket-workflow` implementa las once Actions y ha pasado 62 pruebas con 646 aserciones. La autora y Auri revisaron el workflow. El PR #7 se integró en `60f596a`. El PR #8 integró el contrato HTTP revisado en `ce49768`. La rama `feature/ticket-attachments` incorpora la gestión privada de archivos. La entrega fue revisada con Auri y activada en desarrollo con 112 pruebas y 1092 aserciones verificadas. [API REST](API.md)

El roadmap conserva la API, los adjuntos, las notificaciones, Reverb, las métricas, la SPA y la entrega académica con presupuesto obligatorio de 0 €. El [roadmap](ROADMAP.md) recoge las fases y el [diario](DEVELOPMENT_LOG.md) identifica la evidencia disponible para cada hito.

El PR #9 integró los adjuntos privados en `7119ddf`. La rama local `feature/ticket-notifications` incorpora la bandeja personal, correo asíncrono y refresco privado por sesión. La autora y Auri acordaron mantener el contrato de lectura de los campos actuales y proteger independientemente el historial interno. La autora y Auri aprobaron la arquitectura y los transportes están activos en desarrollo. [Reglas de dominio](DOMAIN_RULES.md#destinatarios-y-visibilidad-de-las-notificaciones) · [Diario](DEVELOPMENT_LOG.md)

El PR #10 quedó integrado por squash en `4ec85d6`, con árbol idéntico a `e007ea2`. La rama `feature/dashboard-metrics` añade el resumen y el histórico por cartera personal, departamental y global. La implementación conserva las 13 migraciones y el presupuesto obligatorio de 0 €. La próxima fase es administración de usuarios, departamentos, membresías y categorías, incluida la coordinación de sus escrituras con Ticket Workflow. [Contrato para Vue](API.md#dashboard-y-estadísticas)

## Estado administrativo al 04-12-2026

El PR #11 quedó integrado en c4b8c4d y el PR #12 en e070aae. La autora y Auri revisaron la administración de los cuatro catálogos, la auditoría y la coordinación con el workflow. Desarrollo tiene 14 migraciones aplicadas, 54 tickets y 12 usuarios. El PR #13 integró en `d2ba65a` el filtro de tickets abiertos con responsable no elegible. La SPA en español utiliza una identidad visual propia con diseño empresarial minimalista. El tema inicial Slate e Índigo y los recorridos se revisarán con Auri usando la aplicación local. [Guía de la SPA](FRONTEND.md)

La revisión del 05-12-2026 adopta Slate y Violet, diferencia las vistas de solicitante y soporte, y organiza el detalle en tres columnas o por secciones según el ancho disponible. Las decisiones se aplican sobre la SPA del PR #14. [Guía de interfaz](FRONTEND.md#revisión-de-interfaz-con-auri)

El PR #15 quedó integrado en `ca0b866`. El ajuste final para la entrega conserva la arquitectura y añade la cola operativa al panel, la revalidación en segundo plano y el alta con prioridad prevista y adjuntos individuales. La revisión de la versión académica se realiza desde la SPA local. [Ajuste final](FRONTEND.md#ajuste-final-de-la-spa)

La autora y Auri aprobaron el diseño del PR #16, integrado en `3c47db4`. El cierre académico revisa los permisos existentes y ajusta textos, colores semánticos y controles de archivos. Las capturas se preparan en la SPA local. [Cierre académico](FRONTEND.md#cierre-académico)
