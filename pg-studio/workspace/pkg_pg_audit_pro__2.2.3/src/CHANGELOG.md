# Changelog — PG Audit

## v2.2.2 (Diciembre 2026)
- **Corrección crítica en redirecciones 301 (`404 Vista no encontrada: audit, html, Administrator`):** Renombrado el método `AuditController::redirect()` a `AuditController::createRedirect()` (y la tarea del formulario a `audit.createRedirect`) para evitar la colisión con `BaseController::redirect()` nativo de Joomla 5/6.
- **Versionado SemVer:** Actualizado a `2.2.2` en paquete, subpaquetes, SQL y actualizadores XML.

## v2.2.1 (Diciembre 2026)
- **Limpieza en *Opciones* (`config.xml`):** Eliminada la pestaña `official_links` (enlaces internos de la extensión) para dejar la clave de licencia en su propia pestaña independiente **`Licencia PRO`** sin mezclarla con URLs propias.
- **Versionado SemVer:** Actualizado a `2.2.1` en paquete, subpaquetes, SQL y actualizadores XML.

## v2.2.0 (Diciembre 2026)
- **Transparencia en programación sin Cron:** Aviso claro de que la ejecución interna se activa con visitas o bots, y actualización de todas las etiquetas horarias a **«a partir de las HH:MM»**.
- **Miniguía paso a paso para Cron Real / WebCron (`com_scheduler`):** Nueva guía desplegable dentro del Programador con explicación comparativa (*Sin Cron* vs. *Cron exacto* con `plg_task_pg_audit`), comando CLI y accesos directos en 1 clic a *Tareas Programadas* y *Configuración de WebCron*.
- **Versionado SemVer y multiidioma:** Actualizado a `2.2.0` en `es-ES` y `en-GB`, `pkg_pg_audit.xml`, subpaquetes, `pg_audit_free.xml` y `pg_audit_pro.xml`.

## v2.1.2 (Diciembre 2026)
- **Tipado estricto 100 % (`declare(strict_types=1);`):** Añadido a los 8 archivos PHP restantes del componente y plugin de sistema para alcanzar cumplimiento completo con Joomla 5/6 y PHP 8.2+.
- **Auditoría JED Checker & JAMSS verificada:** 0 errores críticos, 0 clases Legacy, 0 archivos residuales y multiidioma `es-ES` / `en-GB` validado.

## v2.1.1 (Diciembre 2026)
- **Corrección crítica en plantilla del panel (`default.php`):** Eliminado bloque `else` / `endif` duplicado residual en el aviso superior del programador que provocaba error de sintaxis PHP (`unexpected token "else"`).
- **Versionado SemVer estricto:** Incremento de versión sincronizado en paquete, componente, plugins, actualizadores XML y SQL de actualización.

## v2.1.0 (Diciembre 2026)
- **Arquitectura dual Freemium (`pro.php`):** Separación limpia entre la edición **FREE** (manual, lista para JED) y **PRO** (automática y en lote, en pacoguio.com) compartiendo exactamente la misma base de código, tablas SQL y parámetros de configuración.
- **Detección centralizada (`PgAuditEditionHelper::isPro()`):** Comprobación exclusiva mediante el archivo marcador `administrator/components/com_pg_audit/pro.php`.
- **Bloqueo doble (UX + servidor):** Opciones PRO visibles con insignia `[PRO]` y deshabilitadas en FREE; validación en servidor mediante `onExtensionBeforeSave`, `DashboardModel` y `AuditController`.
- **Puente con el ecosistema PG (`PgEcosystemBridgeHelper`):** Detección y lectura del estado de **PG Guard** (`plg_system_pg_guard`), **PG Backup**, **PG Downloads** y **PG Support** sin acoplar código.
- **Enlaces Oficiales y Comerciales configurables:** Nueva pestaña en *Opciones* para editar URLs de PRO, documentación oficial y complementos relacionados sin tocar código.
- **Actualizadores XML independientes:** `pg_audit_free.xml` y `pg_audit_pro.xml`, con limpieza automática del `update_site` FREE al instalar PRO.
- **JED Checker & JAMSS:** `declare(strict_types=1);` en los nuevos helpers, plugins y campos, multiidioma completo (`es-ES` y `en-GB`), cero estilos inline y alto contraste en botones dentro de `.alert`.
