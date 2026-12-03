<?php

require_once dirname(__DIR__) . '/controladores/panel.php';

$rutasModulos = [
    'task' => 'tareas/index.php',
];

$codigoModulo = $panelModulo['codigo'] ?? '';
if (isset($rutasModulos[$codigoModulo])) {
    header(
        'Location: ' . $rutasModulos[$codigoModulo] . '?modulo=' . (int) $panelModulo['id'],
        true,
        303
    );
    exit;
}

header('Location: ../paneltablas/index.php?modulo=' . (int) ($panelModulo['id'] ?? 0), true, 303);
exit;
