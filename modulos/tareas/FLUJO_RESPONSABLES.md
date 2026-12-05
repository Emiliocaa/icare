# Responsables, ejecución y revisión

## Uso

El usuario responsable se configura en `departamentos.responsible_user_id`. Debe ser una cuenta activa vinculada a la empresa. El permiso pertenece a ese departamento; ser responsable de Proyectos no concede revisión de Mantenimiento. Administración puede intervenir en ambos ámbitos. Los registros antiguos sin departamento quedan bajo administración hasta clasificarlos.

- El ejecutor asignado puede modificar su trabajo y llevarlo a **Hecho**.
- Los servicios y correctivos requieren presentar un informe antes de pasar a Hecho.
- El responsable del departamento valida el informe o lo devuelve indicando un motivo. La devolución reabre la tarea en En curso o Pendiente.
- Solo se valida una intervención en Hecho, con informe enviado y resultado Resuelto. Los resultados Parcial y Requiere seguimiento deben resolverse antes de validarla.
- Archivar exige que el trabajo esté hecho; las intervenciones además deben estar validadas. El archivo corresponde al responsable del departamento o a administración.
- Completar un proyecto exige tareas terminadas y mantenimiento validado. Archivar una rama conserva sus vínculos; las tareas compartidas con proyectos externos siguen activas. Las exclusivas deben estar terminadas y ser archivables por el responsable que realiza la operación.
- El contenido validado queda protegido. Para modificarlo hay que devolverlo, incluso si se intenta cambiar desde Setting.

## Pantalla

En **Activos y servicios → Configuración → Informes y revisión de mantenimiento** se consultan exclusivamente servicios y correctivos: informes técnicos, validación, devolución, costes, tiempos, pendientes de revisión y supervisión de generación.

En el modal **Editar tarea**, el apartado **Comentarios, evidencias, bloqueos e historial** reúne las funciones comunes de esa tarea. Se carga al desplegarlo y, al guardar, vuelve a abrir el modal en la misma vista. Para las intervenciones ofrece un enlace al informe de Activos y servicios; la revisión técnica se realiza allí.

**Mi trabajo → Configuración** conserva únicamente los avisos personales y trabajos que requieren atención. Un aviso de tarea abre su modal; uno de revisión pendiente abre el informe de mantenimiento. Proyectos, Pizarra Tareas y Agenda anual no muestran el bloque general de revisión.

El informe guarda fecha real, usuario que lo registra, resultado, trabajo realizado, mano de obra y parada de máquina en minutos, proveedor, coste en EUR y repuestos. Guarda por separado la fecha y usuario de validación. Los adjuntos JPG/PNG/PDF/TXT se almacenan en `storage/private`, con descarga autenticada y comprobación de acceso. Los ficheros están limitados a 5 MB y a los límites adicionales de PHP.

Las dependencias no permiten ciclos; bloquean mover a otra columna o terminar hasta que las tareas precedentes estén hechas. El motivo de bloqueo manual se puede retirar desde el mismo panel. Los comentarios de trabajos compartidos en solo lectura están deshabilitados.

Las plantillas pertenecen al departamento. Solo el responsable puede crearlas y aplicarlas. Sustituyen los pasos de una tarea abierta sin progreso, con registro en el historial. Se pueden seleccionar para las futuras ejecuciones de un servicio.

## Recurrencia y generación

Los servicios esperan la validación antes de avanzar el ciclo. Se puede elegir entre fecha programada y fecha real del informe. Una ejecución muy anticipada no hace retroceder el calendario ni reutiliza una ocurrencia existente. La generación bloquea el plan mientras crea la tarea para evitar duplicados concurrentes.

La tarea Windows `Icare - Generacion diaria de planes anuales` ya estaba activa; se ha comprobado que ejecuta `generar-planes-diarios.php` diariamente a las 06:00. El mismo programa incluye los servicios. Cada ejecución real registra inicio, fin y resultado en `task_job_runs`; `--dry-run` no modifica datos. El panel muestra las últimas cinco ejecuciones a administración.

## Demostración

Ejecutar por CLI `crear-demo-trazabilidad.php` crea una sola vez la empresa **DEMO · Trazabilidad y responsables**, sin reasignar cuentas existentes:

- Dos departamentos: Activos y Mantenimiento; Proyectos.
- Seis cuentas: responsable y dos ejecutores por departamento. Los accesos generados están en `.local-backups/demo-accesos.txt`, protegido por Apache y excluido de Git.
- Dos pizarras, tres activos, dos servicios, tres proyectos y ocho tareas.
- `DEMO-COR-002`: hecho y pendiente de validar.
- `DEMO-COR-003`: devuelto, en ejecución.
- `DEMO-SRV-001`: validado, listo para archivo.
- `DEMO-COR-004`: archivado, conservado para trazabilidad.
- `DEMO-TAR-002`: tarea compartida por tres proyectos.
- `DEMO-TAR-001`: bloqueada por la reparación `DEMO-COR-001`.

## Instalación y comprobaciones

Después de las migraciones existentes, ejecutar `migrar-flujo-responsables.sql` y `migrar-historial-operaciones.sql`. Ambas se han ejecutado en MySQL local. La segunda utiliza triggers de MariaDB, motor incluido en esta instalación XAMPP. Se realizó copia previa en `.local-backups/icare-antes-flujo-responsables.sql`.

`php modulos/tareas/tests/flujo.php` comprueba permisos, separación de departamentos, archivo, bloqueo, vínculos y auditoría con transacción revertida. Se han verificado además los endpoints de comentario y rechazo de validación y la carga PHP de las cuatro vistas.

## Límites y evolución

Los avisos son internos; no se envían correos. El resumen de intervenciones respeta los trabajos consultados: el selector carga hasta 250 por vencimiento y el historial de un trabajo, sus últimas 100 operaciones. La pantalla permite imprimir el informe desde el navegador; falta una maquetación PDF dedicada.

La previsión del Gantt y el peso del progreso mantienen sus reglas previas. `effort_hours` prepara el dato para contrastar esfuerzo previsto y real; no cambia silenciosamente la ponderación por importancia.

Quedan como evoluciones adicionales: avisos externos con preferencias, mediciones de horas/ciclos de máquina, inventario de repuestos, costes por tarifa de usuario y análisis de capacidad/fiabilidad. No se simulan esas funciones mediante campos sin flujo operativo.
