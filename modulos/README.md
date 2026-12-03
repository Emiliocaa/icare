# Módulos de Icare

Cada funcionalidad grande vive en su propia carpeta. `modulos/index.php` es el punto de entrada y resuelve el código registrado en la base de datos mediante una lista de rutas permitidas.

```text
modulos/
├── index.php
└── tareas/
    ├── index.php
    ├── controladores/
    ├── vistas/
    └── assets/
        ├── css/
        └── js/
```

Los módulos reutilizan la autenticación y el contexto de permisos de `controladores/panel.php`. Añade una nueva ruta al mapa de `modulos/index.php` cuando el módulo tenga una entrada propia.
