# Reglas de proyectos y tareas

## Progreso

- El progreso de una tarea es el porcentaje de pasos completados. Una tarea sin pasos muestra 0 % hasta que se mueve a **Hecho**; una tarea completada muestra 100 %.
- El progreso del proyecto es una media ponderada: importancia baja = 2, media = 5 y alta = 10. Se incluyen las tareas activas y los proyectos hijos con elementos. Las tareas archivadas se conservan para trazabilidad, pero no reducen el avance activo.

## Completar, archivar y desvincular

- **Marcar como completado** cierra el proyecto, que permanece visible. Solo se permite cuando todas sus tareas activas y las de sus proyectos hijos estan en **Hecho**. Se puede reabrir.
- **Archivar proyecto y rama** desactiva el proyecto y sus proyectos hijos, y archiva las tareas exclusivas de esa rama. Una tarea asociada a otro proyecto permanece activa. Los vinculos y el historial de estado se conservan.
- **Archivar tarea** la retira de las pizarras activas y la mantiene visible, tachada, dentro de proyectos que sigan activos.
- **Desvincular tarea** solo quita la relacion con el proyecto; no borra la tarea.

## Generacion diaria de tareas anuales en Windows

La apertura de la pizarra sigue generando como respaldo los planes que hayan entrado en su ventana de aviso. Para que la generacion no dependa de que una persona visite la pizarra, se puede programar este proceso diario con el Programador de tareas de Windows:

1. Crear una tarea diaria que ejecute `C:\xampp\php\php.exe` (ajusta la ruta si PHP esta instalado en otro lugar).
2. En **Agregar argumentos**, indicar la ruta completa a `C:\xampp\htdocs\proyectos\icare\modulos\tareas\controladores\generar-planes-diarios.php`.
3. Ejecutarla una vez al dia. El proceso es idempotente: la clave unica plan/ano evita duplicados si se ejecuta mas de una vez.

El proceso usa la conexion configurada en `general/bdd/conexion.php`, trabaja en la zona horaria `Europe/Madrid` y crea cada tarea en la columna **Plan** con sus siete pasos habituales.
