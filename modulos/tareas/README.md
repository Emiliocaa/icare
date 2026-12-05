# Módulo de tareas

Estado actualizado del flujo de responsables, informes y demostración: [FLUJO_RESPONSABLES.md](FLUJO_RESPONSABLES.md). Los apartados de diseño inicial de este documento se conservan como referencia histórica.

Este módulo usa el código `task` registrado en `modulos`. La entrada valida la sesión y el acceso al módulo con `controladores/panel.php` antes de cargar su controlador y vista.

La tabla de negocio existente se llama `tasks`; la migración la asocia a `TAREAS` cuando el módulo ya está registrado. `departamentos` es una tabla común de Panel Icare, vinculada a cada empresa y disponible para que otros módulos reutilicen la misma estructura. El tablero de Tareas aplica su propio acceso por empresa, departamento, pizarra y tarjeta; el visor genérico de Setting queda para administración de datos y no sustituye esos permisos.

## Diseño acordado para la futura gestión visual

La programación del módulo sigue pendiente. Antes de implementarla, se acuerda esta dirección funcional, inspirada en la sencillez de Trello:

- Una empresa puede tener varias pizarras.
- Las pizarras pueden pertenecer a un departamento. Las personas vinculadas a ese departamento acceden automáticamente a sus pizarras.
- Una pizarra sin departamento es privada y requiere invitaciones explícitas; pertenecer a la empresa por sí solo no da acceso a ella.
- Una tarjeta tiene una persona encargada de gestionarla. Esa persona puede acceder a la tarjeta aunque no pertenezca al departamento de la pizarra; en ese caso la ve aislada en «Mis tareas» y no obtiene acceso al resto de la pizarra.
- El encargado se elige entre usuarios vinculados a la misma empresa. La pertenencia se basa en `users.id` y `usuario_empresa`, no en cuentas separadas para Tareas.
- La persona encargada es distinta de las personas que pueden ver la pizarra. La asignación a una tarjeta no revela las demás tarjetas.

### Estructura de datos propuesta

Conservar y evolucionar `tasks` para no perder la tabla existente. Crear `departamentos` (empresa, nombre, activo) y añadir un `departamento_id` opcional a `usuario_empresa`, cuya clave actual ya identifica al usuario dentro de cada empresa. Las pizarras tendrían una tabla `task_boards` con empresa, departamento opcional, nombre, orden y estado; las columnas, `task_lists`, pertenecerían a una pizarra y guardarían nombre y orden.

La tabla `tasks` evolucionaría para incluir `board_id`, `list_id`, `created_by`, un `assigned_user_id` opcional, `position`, `due_at`, `updated_at` y `archived_at`, además del título y descripción existentes. Añadir claves foráneas e índices para las relaciones. Una tabla `task_board_members` guardaría invitaciones explícitas a pizarras; `task_shared_users` permitiría compartir una tarjeta en modo lectura con usuarios concretos, aparte del encargado.

La primera entrega se centra en pizarras, columnas, tarjetas, asignación, fechas y «Mis tareas». La prioridad baja/media/alta y la lista de pasos con porcentaje de progreso se incorporan como información útil de cada tarjeta. Se dejan para más adelante etiquetas, comentarios, adjuntos y automatizaciones.

### Reglas de acceso que deberá aplicar el módulo

1. Verificar primero el acceso del usuario al módulo Tareas.
2. Limitar cada pizarra a la empresa seleccionada y comprobar que el usuario pertenece a esa empresa.
3. Conceder acceso a una pizarra departamental a los miembros activos del departamento y a las personas invitadas explícitamente.
4. Conceder acceso a una pizarra sin departamento solo mediante invitación explícita (además del administrador autorizado).
5. Permitir acceso aislado a una tarjeta a su encargado y a las personas incluidas en `task_shared_users`; ese permiso nunca da acceso a la pizarra completa.
6. Validar también al crear o cambiar asignaciones que el usuario destino pertenece a la empresa de la tarjeta.

El selector actual de empresa del panel sirve como contexto inicial. Para crear o mover tarjetas, el módulo requerirá una empresa concreta; la opción «Todas las empresas» solo podrá utilizarse para una vista agregada de «Mis tareas», filtrada siempre por los accesos del usuario.

### Alcance inicial de la interfaz

- Selector de pizarra, vista de columnas y tarjetas, y vista «Mis tareas».
- Crear y editar pizarras, columnas y tarjetas según permisos.
- Mover y reordenar tarjetas entre columnas.
- Asignar encargado y fecha límite; buscar y filtrar por texto, encargado, columna y vencimiento.
- Archivar tarjetas o pizarras en vez de borrarlas inmediatamente.
- Diseño adaptable y accesible, con alternativa a arrastrar y soltar mediante controles de teclado/botones.

El diseño anterior sirve como referencia funcional; la primera iteración que sigue ya está implementada parcialmente y descrita a continuación.

## Primera versión implementada

Para instalaciones que ya tenían el tablero, ejecutar también `general/bdd/migrar-prioridad-progreso.sql` para añadir prioridades, colores configurables por pizarra y listas de pasos, y `general/bdd/migrar-fecha-finalizacion.sql` para registrar el cierre de tareas. Las instalaciones nuevas reciben esta estructura desde `migrar-tareas-tableros.sql`.

La primera versión del tablero ya está conectada al módulo. En una instalación existente, ejecutar `general/bdd/migrar-departamentos-global.sql` para renombrar la tabla existente conservando sus IDs y relaciones, y después `general/bdd/registrar-tablas-tareas.sql` para actualizar el catálogo y mostrar Departamentos en Setting de Panel Icare. En una instalación nueva, ejecutar `general/bdd/migrar-tareas-tableros.sql` y después `general/bdd/registrar-tablas-tareas.sql` sobre la base `icare` (se recomienda hacer una copia de seguridad previa). La migración del tablero conserva `tasks` y sus filas existentes, añade los campos de pizarra y responsable, y crea las tablas. La de registro las vincula a sus módulos y concede lectura de consulta a las cuentas existentes. Las cuentas nuevas también recibirán esos permisos de lectura durante el registro.

Incluye selección de empresa, asignación de usuarios a departamentos compartidos, pizarras departamentales o privadas, invitación a pizarras, columnas iniciales, creación/edición/movimiento/archivo de tarjetas, responsable, fecha límite y compartir tarjetas en modo individual. Al crear una pizarra, los usuarios normales la vinculan automáticamente a su departamento actual; si no tienen departamento, y en el caso de administración, se crea privada. Las tareas se pueden arrastrar entre columnas y entre pizarras editables de la misma empresa; al soltarlas se actualiza su columna y el indicador de finalización. Las columnas se pueden reordenar arrastrando su encabezado o con los botones de flecha. No se pueden crear tareas directamente en columnas finalizadas. Los miembros del departamento ven sus pizarras en solo lectura. Las personas invitadas reciben el permiso asignado; los editores y gestores administran el tablero. La persona responsable puede gestionar su tarjeta desde «Mis tareas» sin acceder al resto de la pizarra. Las tarjetas compartidas se muestran allí en solo lectura.

Las asignaciones de departamento se administran desde Tareas para administradores; la tabla común `departamentos` se muestra en Setting → Panel Icare y puede compartirse con otros módulos. Las tarjetas admiten prioridad con colores configurables por pizarra y siete pasos fijos —Estudio, Preparación, Ejecución, Feedback, Negociación, Solución de problemas y Cierre— más pasos personalizados numerados a continuación. El porcentaje de progreso se calcula automáticamente. Siguen fuera de alcance las notificaciones, comentarios, etiquetas y adjuntos.

Para cargar un escenario de muestra en desarrollo, ejecutar `general/bdd/datos-demo-tareas.sql`. Crea la empresa `DEMO Tareas - entorno de prueba`, dos departamentos, tres pizarras y tarjetas de ejemplo. Asigna el módulo a hasta tres cuentas activas existentes de tipo usuario y las vincula únicamente a la empresa DEMO. El script es repetible y no modifica las otras empresas.

## Planes anuales y columnas base

Ejecutar `general/bdd/migrar-planes-anuales-tareas.sql` una vez despues de `migrar-tareas-tableros.sql`. La migracion crea `task_annual_plans`, relaciona las tareas generadas con el plan y el ano, y agrega las columnas **Idea**, **Plan**, **Pendiente**, **En curso** y **Hecho** a las pizarras existentes. Las pizarras nuevas nacen con esas cinco columnas. Las columnas personalizadas existentes conservan su orden despues de las cinco columnas base.

Los administradores y gestores de cada pizarra pueden definir tareas recurrentes por dia y mes, departamento afectado de la empresa de la pizarra, responsable opcional, prioridad y aviso de 25, 30, 45 o 60 dias. Al abrir la pizarra, el sistema crea la tarea del ano en curso en **Plan** cuando entra en su ventana de aviso. La relacion unica entre plan y ano evita duplicados; la tarea generada sigue siendo una tarea normal y se puede mover, completar o editar. Los planes se pueden pausar sin borrar el historial. Si el dia indicado no existe en un ano (por ejemplo, 29 de febrero), se usa el ultimo dia de ese mes.

La tarea planificada hereda la empresa de la pizarra y requiere elegir el departamento afectado dentro de esa empresa. Ese departamento clasifica el plan; no concede acceso a la pizarra por si solo. Para que la generacion ocurra en la fecha prevista, la pizarra debe abrirse al menos una vez dentro de la ventana de aviso.

## Proyectos

La vista del mÃ³dulo se llama **Proyectos - Tareas** y ofrece las pestaÃ±as **Proyectos**, **Pizarra** y **Agenda anual**. Los proyectos son contenedores independientes de `tasks`; `projects.parent_project_id` forma el Ã¡rbol y `project_tasks` permite asociar una tarea a varios proyectos. Las tareas pueden seguir sin proyecto y su estado global se comparte entre todos los proyectos donde estÃ¡n vinculadas.

Ejecutar `general/bdd/migrar-proyectos.sql` despuÃ©s de las migraciones de tableros y planes anuales. Crea `projects` y `project_tasks`, agrega `tasks.start_at` y registra las dos tablas en Setting. El porcentaje de un proyecto es la media de sus tareas vinculadas directamente y de sus proyectos hijos con contenido; los proyectos sin elementos computables muestran **Sin elementos**. La lista de tareas asociables solo incluye pizarras editables para el usuario y de la misma empresa del proyecto.

## Activos y servicios periodicos

Ejecutar `general/bdd/migrar-activos-servicios.sql` despues de las migraciones de tableros, planes anuales y proyectos. La migracion crea `assets`, `service_plans` y `service_plan_occurrences`, las registra en Setting de Tareas y anade a `tasks` el vinculo de trazabilidad del servicio.

La pestana **Activos y servicios** permite crear lineas y componentes en una jerarquia padre-hijo. Cada activo puede tener servicios propios, de modo que se pueden planificar servicios para la linea, sus componentes o ambos. Los activos incluyen codigo, nombre, tipo, empresa, departamento, ubicacion, fabricante, modelo, numero de serie, fecha de alta y notas. Se desactivan en vez de eliminarse; no se puede desactivar un activo con componentes activos o servicios activos.

Un servicio guarda activo, pizarra de destino, descripcion, frecuencia en dias/semanas/meses/anos, proxima fecha, aviso, importancia, usuario asignado y modalidad interna o externa con proveedor. Cuando entra en la ventana de aviso, la tarea programada diaria lo crea como tarea normal en la columna **Plan**, con el activo y la modalidad incluidos en la descripcion. La tarea queda relacionada con el servicio y la fecha programada en `tasks` y en `service_plan_occurrences`. El siguiente ciclo se calcula desde la fecha programada cuando la tarea llega a **Hecho** o se marca completada; mientras siga abierta no se genera otra instancia.

Para mantener la trazabilidad, los servicios se pausan o reactivan y sus ejecuciones no se borran desde el tablero. Solo administracion o usuarios con permiso de edicion/gestion en alguna pizarra de la empresa pueden administrar sus activos; los servicios requieren ademas una pizarra editable de esa misma empresa. Los activos se consultan segun las empresas autorizadas del usuario.
