<?php

require_once dirname(__DIR__, 2) . '/controladores/panel.php';

$taskListasCorrectivos = [];
$taskCorrectivosPorActivo = [];

if (($panelModulo['codigo'] ?? '') !== 'task') {
    http_response_code(404);
    exit('El módulo de tareas no está disponible.');
}

require_once __DIR__ . '/controladores/tareas.php';
require __DIR__ . '/vistas/inicio.php';
