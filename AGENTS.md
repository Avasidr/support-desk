# Support Desk — instrucciones del repositorio

## Contexto obligatorio
Proyecto independiente de portfolio y trabajo final de grado de DAW (Universae). Leer antes de cada nueva tarea: `docs/PROJECT_CONTEXT.md`, `docs/ARCHITECTURE.md`, `docs/DOMAIN_RULES.md`, `docs/DATABASE.md`, `docs/ROADMAP.md`, `docs/DECISIONS.md` y `docs/DEVELOPMENT_LOG.md`. El código, migrations, tests y Git locales son la fuente de verdad del estado implementado. Estos documentos distinguen hechos verificados de diseño pendiente. Si hay discrepancias, explícalas y actualiza la documentación con aprobación cuando cambie una regla funcional.

## Forma de trabajo
- Responder en español; código, nombres técnicos, commits y PR en inglés. Explicar qué se modifica, por qué y cómo probarlo; la autora debe poder defenderlo académicamente.
- Trabajar por feature, no reescribir lo existente ni simplificar el alcance para acabar antes. Conservar las funcionalidades avanzadas. No introducir costes obligatorios, servicios de pago ni dependencias innecesarias.
- Antes de editar: `git status --short`, `git branch --show-current`, `git log --oneline -5`; revisar archivos y tests relevantes. No sobreescribir cambios locales. No tocar main directamente; utilizar una rama de feature o docs. No hacer commit, push, merge, borrado de ramas o cambios de configuración remota sin autorización expresa. No usar force push, reset --hard, clean destructivo ni restaurar cambios ajenos.
- Proponer plan breve para cada bloque; implementar cambios acotados, añadir tests positivos y negativos, ejecutar pruebas relevantes y suite completa, revisar diff. No afirmar que algo pasó si no se ejecutó. Mantener `docs/DEVELOPMENT_LOG.md` y `docs/ROADMAP.md` actualizados al cerrar cada bloque; anotar decisiones y limitaciones en `docs/DECISIONS.md`. Registrar próximo paso concreto para retomar en otra sesión.

## Seguridad y datos
- No copiar código propietario, datos, nombres, credenciales ni archivos de la empresa de origen. No enviar secretos a servicios externos. No leer o mostrar valores de `.env` sin necesidad; nunca incluir `.env`, `.env.testing`, claves, tokens, contraseñas reales o dumps en Git. Revisar `.env.example` antes de publicarlo.
- Desarrollo `support_desk`; pruebas exclusivamente `support_desk_test` (PostgreSQL). Antes de tests que escriban, verificar conexión efectiva de PHPUnit y que no existe override a la BD de desarrollo. La protección debe actuar ANTES de cualquier migración destructiva o trait de refresh. No ejecutar `migrate:fresh`, `db:wipe`, `DROP`, truncados, `docker compose down -v` ni borrar volúmenes sin aprobación expresa; nunca sobre la BD de desarrollo como rutina. No alterar los datos demo para arreglar tests. Usar transacciones y factories en tests. Mantener 54 tickets y 12 usuarios demo mientras no se apruebe cambiar el conjunto.
- Sanctum SPA con cookies/sesiones y CSRF, no tokens en localStorage. CORS limitado, HTTPS/cookies seguras en producción. Reutilizar `TicketAccess`, Policies y Actions; validar permisos en servidor, filtrar también relaciones, conteos, exportaciones, notificaciones y canales privados. No exponer rutas de almacenamiento ni notas internas a lectores. No saltar auditorías de Composer/npm ni desactivar controles para resolver errores.
- En mutaciones del ticket: transacción, recarga con `lockForUpdate`, autorización con datos actuales, validación de estado, persistencia e historial atómicos. Notificaciones/eventos después de commit. No duplicar reglas entre controllers y Actions.

## Comandos (Windows PowerShell, raíz del repo)
`docker compose ps` / `docker compose up -d` si el motor está disponible. Desde `backend`: `php artisan db:show --env=testing` (debe mostrar support_desk_test), `php artisan test`, `composer audit --locked`, `composer audit --locked --no-dev`. Para npm usar `npm.cmd` en PowerShell si npm.ps1 está bloqueado. No relajar ExecutionPolicy global. No migrar ni instalar dependencias sin revisar el alcance.

## Punto de reanudación

Consultar el último bloque de `docs/DEVELOPMENT_LOG.md` y el plan de `docs/ROADMAP.md`. La base integrada es `150bca1`. El orden acordado es documentación en `docs/project-context`, después `feature/security-hardening`, después `feature/ticket-workflow` y a continuación la API. El ZIP original está recuperado para revisión posterior. La autorización del bloque documental se limita a documentación.

En hardening, preservar el volumen y las dos bases. Comprobar el rechazo de conexión del rol de testing a desarrollo y la protección común anterior a los traits antes de ejecutar pruebas que escriban. Aplicar las decisiones de `docs/DOMAIN_RULES.md` al revisar autorización y workflow.
