# Diario de desarrollo y punto de reanudación

Actualizado el 28-11-2026. El historial de integración procede de Git y de los resultados de terminal conservados por la autora. La auditoría posterior contrastó el checkout y las bases en lectura. El bloque documental registra las decisiones tomadas después de la auditoría.

## Historial confirmado en main
- `d24b42b` — chore: initialize project structure.
- `42c3a38` — feat: add initial database schema. PR #1; 11 migrations, PostgreSQL y constraints verificados manualmente, reconstrucción inicial.
- `9fa29dc` — feat: implement domain models and demo data. PR #2; 8 enums/8 models/8 factories/DemoSeeder; 4 tests y 34 aserciones del dominio; dataset verificado. Puerto PostgreSQL limitado a localhost.
- `cf43d65` — feat: implement secure SPA authentication. PR #3; Sanctum 4.5.0, 8 tests de autenticación (33 aserciones), PostgreSQL test separado. Actualización Laravel 13.31.0 -> 13.44.1 y dependencias: 17 avisos en 7 paquetes -> 0 avisos conocidos según Composer audit completo y --no-dev; 14 tests/69 aserciones en 2.83 s. Datos demo conservados (54 tickets/12 usuarios). .env y .env.testing ignorados y no rastreados. Validación cookies/CSRF en navegador aún pendiente.
- `150bca1` — feat: implement ticket authorization and access policies. PR #4; TicketAccess y 4 Policies; 8 tests nuevos/121 aserciones. Suite completa: 22 tests/190 aserciones/4.10 s. Main sincronizada con origin/main y árbol limpio; feature/authorization eliminada tras squash.

## Auditoría de traspaso del 28-11-2026

- **Git.** La rama activa `docs/project-context`, `main` y la referencia local `origin/main` apuntaban a `150bca1`. Al iniciar la auditoría, `AGENTS.md` y los siete documentos de `docs/` estaban sin seguimiento. El índice estaba vacío. El remoto no se consultó.
- **Implementación.** Se localizaron 11 migraciones, 8 enums, 8 modelos, 8 factories, autenticación Sanctum, `TicketAccess` y 4 Policies. El checkout carecía de las Actions, servicios y pruebas de workflow. PHP CLI informó 8.4.25. El lock de Composer fija Laravel 13.44.1, Sanctum 4.5.0 y PHPUnit 12.5.35.
- **Testing.** Hay 8 casos de autenticación, 8 de autorización, 4 de modelos y 2 de ejemplo. La última ejecución acreditada sigue siendo la de `150bca1`, con 22 tests superados y 190 aserciones en 4,10 s. La auditoría verificó el destino efectivo de PHPUnit mediante consultas de solo lectura. Los recuentos y permisos observados están en [DATABASE.md](DATABASE.md).

| Hallazgo en la base auditada | Trabajo pendiente |
|---|---|
| Contraseña literal de PostgreSQL en Compose versionado | Externalizar los valores reales y rotar sobre el volumen existente |
| El rol de testing es superusuario y puede conectar a desarrollo | Separar roles y verificar rechazo efectivo por PostgreSQL |
| Las dos clases de pruebas que escriben verifican el destino después de `parent::setUp()`. El XML carece de `force` en las variables de destino | Revisar la precedencia y mover la defensa común antes de los traits |
| `AuthenticatedUserResource` comprueba actividad del departamento, `TicketAccess` solo la de la membresía | Unificar el criterio y probar derechos independientes y reactivación |
| `CategoryFactory::childOf()` resuelve el parámetro como `Database\Factories\Category` porque falta importar el modelo | Corregir el tipo y añadir una regresión padre/hija |
| `.env.example` selecciona SQLite, `composer setup` llama a `migrate --force` y `DatabaseSeeder` crea una cuenta activa con la contraseña fija de la factory | Adaptar la instalación a PostgreSQL y eliminar esa creación automática |

## Bloque documental y punto de reanudación

El 28-11-2026, en `docs/project-context`, se actualizaron `AGENTS.md`, el README raíz y los siete documentos de contexto. Se acordaron las reglas sobre departamentos inactivos, mensajes de cambio de estado, validación de toda la jerarquía de categorías y acceso al historial transferido. Véanse [DOMAIN_RULES.md](DOMAIN_RULES.md) y las decisiones ADR-16 a ADR-20 en [DECISIONS.md](DECISIONS.md). Al cierre, el README figura modificado y los ocho archivos de contexto siguen sin seguimiento. No se ejecutaron pruebas ni se realizaron commits.

En la revisión previa al PR documental se acordó ADR-21. La administración del clúster, las migraciones de desarrollo, el backend y las pruebas tendrán identidades separadas. Los nombres propuestos y los criterios de verificación se recogen en [DATABASE.md](DATABASE.md). El inventario del clúster y la transición del volumen corresponden a la fase posterior de hardening.

La autora confirmó la recuperación de `support-desk-ticket-workflow.zip`, con 11 Actions, 3 servicios y 12 casos en `TicketWorkflowTest`. La revisión de compatibilidad del paquete, su integración y la ampliación de cobertura siguen pendientes. La cifra de 34 casos del traspaso era una estimación anterior al hardening.

El siguiente hito es la integración autorizada de la documentación. El primer bloque de código será `feature/security-hardening`, empezando por inventariar consumidores, propiedad y privilegios efectivos antes de la rotación. Tras verificar sus criterios de aceptación se retomará `feature/ticket-workflow`. El [plan técnico](ROADMAP.md) recoge el orden y la evidencia prevista.

## Incidencias ya resueltas
- WSL2 no arrancaba por configuración de componente Windows; Docker Desktop funciona sobre WSL2.
- PowerShell bloqueaba npm.ps1; se utilizó npm.cmd. No relajar política global.
- DemoSeeder rechazó contraseña corta antes de insertar; con contraseña local válida se generaron datos. No documentar valor. No confundir errores Tinker multiline con fallos del dominio: ejecutar cadenas de métodos en una línea.
- Tras squash, warning de git branch -d no implica pérdida si el contenido está integrado; no repetir borrado cuando ya se eliminó.
- Composer interrumpido al instalar Sanctum; segundo intento completó. Auditoría de dependencias resuelta y suite verde.

## Plantilla para futuras sesiones
Fecha / rama / commit o PR / cambios / tests ejecutados y resultados / riesgos o decisiones / siguiente paso. Distinguir hechos, diseño y trabajo pendiente; registrar cambios en ROADMAP y DECISIONS cuando corresponda.
