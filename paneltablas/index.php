<?php
require_once dirname(__DIR__) . '/controladores/panel.php';

$secciones = [
    'users' => 'Mi perfil',
    'empresas' => $panelEsAdministrador ? 'Empresas' : 'Mis empresas',
    'usuario_empresa' => $panelEsAdministrador ? 'Accesos y roles' : 'Mi acceso y rol',
    'contact_requests' => 'Mis solicitudes de contacto',
];
if ($panelPuedeGestionarAutorizaciones) {
    $secciones['autorizaciones'] = 'Módulos y permisos';
}
$seccion = $_GET['seccion'] ?? 'dashboard';
$tablaSeleccionada = $_GET['tabla'] ?? '';
if (
    !is_string($seccion)
    || (!isset($secciones[$seccion]) && !in_array($seccion, ['dashboard', 'tabla'], true))
) {
    $seccion = 'dashboard';
}

$datos = [];
$columnas = [];
$titulo = 'Panel principal';
$tablasBdd = [];
$camposClaveTabla = [];
$columnasEdicion = [];
$puedeEditarTabla = false;
$puedeEliminarTabla = false;
$definicionesFiltro = [];
$filtrosDesdeActivos = [];
$filtrosHastaActivos = [];
$erroresFiltro = [];
$paginaActual = 1;
$totalPaginas = 1;
$totalRegistros = 0;
$tamanoPagina = 25;
$tablaPermisosUsuario = [];
$tablaPermisosEliminar = [];
$nombresTablasCatalogo = [];
$modulosAdmin = [];
$tablasAdmin = [];
$elementosAdmin = [];
$usuariosAdmin = [];
$tablasPorModuloAdmin = [];
$elementosPorModuloAdmin = [];
$modulosPorUsuarioAdmin = [];
$permisosPorUsuarioAdmin = [];
$mensajeAutorizaciones = $_SESSION['flash_autorizaciones'] ?? null;
unset($_SESSION['flash_autorizaciones']);

try {
    if ($panelEsAdministrador) {
        $tablasConsulta = $conn->query(
            'SELECT tp.codigo, tp.nombre, TRUE AS puede_editar, TRUE AS puede_eliminar
            FROM tablas_panel tp
            INNER JOIN modulo_tablas mt ON mt.tabla_id = tp.id
            WHERE tp.activa = TRUE AND mt.modulo_id = ' . (int) ($panelModulo['id'] ?? 0) . '
            ORDER BY mt.orden, tp.codigo'
        );
    } else {
        $tablasConsulta = $conn->prepare(
            'SELECT tp.codigo, tp.nombre, MAX(utp.puede_editar) AS puede_editar, MAX(utp.puede_eliminar) AS puede_eliminar
            FROM tablas_panel tp
            INNER JOIN modulo_tablas mt ON mt.tabla_id = tp.id AND mt.modulo_id = :modulo_id
            INNER JOIN usuario_modulos um ON um.modulo_id = mt.modulo_id
            INNER JOIN usuario_tabla_permisos utp ON utp.tabla_id = tp.id AND utp.user_id = um.user_id
            WHERE tp.activa = TRUE
                AND um.user_id = :user_id
                AND um.activo = TRUE
                AND utp.puede_leer = TRUE
            GROUP BY tp.id, tp.codigo
            ORDER BY tp.codigo'
        );
        $tablasConsulta->execute([
            'modulo_id' => (int) ($panelModulo['id'] ?? 0),
            'user_id' => $panelUser['id'],
        ]);
    }
    foreach ($tablasConsulta->fetchAll() as $tablaAutorizada) {
        $tablaPermisosUsuario[$tablaAutorizada['codigo']] = (bool) $tablaAutorizada['puede_editar'];
        $tablaPermisosEliminar[$tablaAutorizada['codigo']] = (bool) $tablaAutorizada['puede_eliminar'];
        $nombresTablasCatalogo[$tablaAutorizada['codigo']] = $tablaAutorizada['nombre'];
    }
    $tablasBdd = array_keys($tablaPermisosUsuario);

    if ($seccion === 'autorizaciones' && $panelPuedeGestionarAutorizaciones) {
        $titulo = 'Módulos y permisos';
        $modulosAdmin = $conn->query(
            'SELECT id, codigo, nombre, descripcion, activo, orden
            FROM modulos
            ORDER BY orden, nombre, id'
        )->fetchAll();
        $tablasAdmin = $conn->query(
            'SELECT id, codigo, nombre
            FROM tablas_panel
            WHERE activa = TRUE
            ORDER BY nombre, codigo'
        )->fetchAll();
        $elementosAdmin = $conn->query(
            'SELECT id, codigo, nombre, tipo
            FROM elementos_panel
            WHERE activo = TRUE
            ORDER BY nombre, codigo'
        )->fetchAll();
        $usuariosAdmin = $conn->query(
            'SELECT u.id, u.name, u.surnames, u.email, u.activo, r.`role` AS account_role
            FROM users u
            INNER JOIN `role` r ON r.id_role = u.id_role
            ORDER BY u.surnames, u.name, u.id'
        )->fetchAll();

        foreach ($conn->query('SELECT modulo_id, tabla_id FROM modulo_tablas')->fetchAll() as $relacion) {
            $tablasPorModuloAdmin[(int) $relacion['modulo_id']][(int) $relacion['tabla_id']] = true;
        }
        foreach ($conn->query('SELECT modulo_id, elemento_id FROM modulo_elementos')->fetchAll() as $relacion) {
            $elementosPorModuloAdmin[(int) $relacion['modulo_id']][(int) $relacion['elemento_id']] = true;
        }
        foreach ($conn->query('SELECT user_id, modulo_id, rol, activo FROM usuario_modulos')->fetchAll() as $asignacion) {
            $modulosPorUsuarioAdmin[(int) $asignacion['user_id']][(int) $asignacion['modulo_id']] = $asignacion;
        }
        foreach ($conn->query('SELECT user_id, tabla_id, puede_leer, puede_crear, puede_editar, puede_eliminar FROM usuario_tabla_permisos')->fetchAll() as $permiso) {
            $permisosPorUsuarioAdmin[(int) $permiso['user_id']][(int) $permiso['tabla_id']] = $permiso;
        }
    } elseif ($seccion === 'tabla') {
        $tamanoPaginaRecibido = filter_var($_GET['por_pagina'] ?? '25', FILTER_VALIDATE_INT);
        $tamanoPagina = in_array($tamanoPaginaRecibido, [25, 50, 100], true)
            ? $tamanoPaginaRecibido
            : 25;
        if (!is_string($tablaSeleccionada) || !in_array($tablaSeleccionada, $tablasBdd, true)) {
            http_response_code(404);
            $errorPanel = 'La tabla solicitada no existe.';
        } else {
            $titulo = $nombresTablasCatalogo[$tablaSeleccionada] ?? $tablaSeleccionada;
            $tablaSql = '`' . str_replace('`', '``', $tablaSeleccionada) . '`';
            $metadatosColumnas = $conn->query('SHOW COLUMNS FROM ' . $tablaSql)->fetchAll();
            $camposTabla = [];

            foreach ($metadatosColumnas as $metadato) {
                $campo = $metadato['Field'];
                if (in_array(strtolower($campo), ['password', 'token_hash'], true)) {
                    continue;
                }

                $camposTabla[] = $campo;
                $etiquetasPlanes = ['id'=>'ID','board_id'=>'Pizarra ID','empresa_id'=>'Empresa ID','departamento_id'=>'Departamento ID','assigned_user_id'=>'Usuario asignado','title'=>'Tarea planificada','description'=>'Descripción','month_of_year'=>'Mes','day_of_month'=>'Día','notice_days'=>'Aviso previo (días)','priority'=>'Importancia','active'=>'Activo','created_by'=>'Creado por','created_at'=>'Fecha de creación','updated_at'=>'Última actualización'];
                $etiquetasProyectos = ['id'=>'ID','empresa_id'=>'Empresa','departamento_id'=>'Departamento','parent_project_id'=>'Proyecto padre','title'=>'Título','description'=>'Descripción','responsible_user_id'=>'Usuario asignado','start_at'=>'Fecha de inicio','due_at'=>'Fecha límite','sort_order'=>'Orden','created_by'=>'Creado por','created_at'=>'Fecha de creación','updated_at'=>'Última actualización','active'=>'Activo'];
                $etiquetasDepartamentos = ['id'=>'ID','empresa_id'=>'Empresa','nombre'=>'Departamento','responsible_user_id'=>'Responsable del departamento','activo'=>'Activo','created_at'=>'Fecha de creación'];
                $etiquetasRelacionProyectos = ['id'=>'ID','project_id'=>'Proyecto','task_id'=>'Tarea','sort_order'=>'Orden','created_by'=>'Vinculado por','created_at'=>'Fecha de vinculación'];
                $etiquetasTabla = match ($tablaSeleccionada) {
                    'task_annual_plans' => $etiquetasPlanes,
                    'projects' => $etiquetasProyectos,
                    'departamentos' => $etiquetasDepartamentos,
                    'project_tasks' => $etiquetasRelacionProyectos,
                    'tasks' => ['start_at' => 'Fecha de inicio', 'asset_id' => 'Activo vinculado', 'maintenance_type' => 'Tipo de tarea'],
                    default => [],
                };
                $columnas[$campo] = $etiquetasTabla[$campo] ?? $campo;
                $tipoOriginalFiltro = $metadato['Type'];
                $opcionesFiltro = [];
                if (preg_match('/^enum\((.*)\)$/i', $tipoOriginalFiltro, $coincidenciaFiltro)) {
                    preg_match_all("/'((?:\\\\.|[^'])*)'/", $coincidenciaFiltro[1], $opcionesEnumFiltro);
                    $opcionesFiltro = array_map(static fn(string $opcion): string => stripcslashes($opcion), $opcionesEnumFiltro[1]);
                }
                $definicionesFiltro[$campo] = [
                    'tipo' => strtolower($tipoOriginalFiltro),
                    'opciones' => $opcionesFiltro,
                ];
            }

            if (!$camposTabla) {
                $errorPanel = 'La tabla no contiene campos visibles.';
            } else {
                $paginaRecibida = filter_var(
                    $_GET['pagina'] ?? '1',
                    FILTER_VALIDATE_INT,
                    ['options' => ['min_range' => 1]]
                );

                if ($paginaRecibida === false) {
                    http_response_code(400);
                    $errorPanel = 'El número de página no es válido.';
                } else {
                    $where = '';
                    $parametros = [];

                    if ($panelEsAdministrador) {
                        if ($panelEmpresa) {
                            switch ($tablaSeleccionada) {
                                case 'empresas':
                                    $where = 'WHERE t.id = :empresa_id AND t.activa = TRUE';
                                    $parametros['empresa_id'] = $panelEmpresa['id'];
                                    break;
                                case 'usuario_empresa':
                                    $where = 'WHERE t.empresa_id = :empresa_id';
                                    $parametros['empresa_id'] = $panelEmpresa['id'];
                                    break;
                                case 'users':
                                    $where = 'WHERE EXISTS (
                                        SELECT 1 FROM usuario_empresa ue
                                        WHERE ue.user_id = t.id AND ue.empresa_id = :empresa_id
                                    )';
                                    $parametros['empresa_id'] = $panelEmpresa['id'];
                                    break;
                                case 'tasks':
                                    // Setting es una vista administrativa: no filtrar tareas por la empresa seleccionada.
                                    $where = '';
                                    break;
                                case 'contact_requests':
                                    $where = 'WHERE EXISTS (
                                        SELECT 1 FROM usuario_empresa ue
                                        WHERE ue.user_id = t.users_id AND ue.empresa_id = :empresa_id
                                    )';
                                    $parametros['empresa_id'] = $panelEmpresa['id'];
                                    break;
                                case 'activaciones':
                                    $where = 'WHERE EXISTS (
                                        SELECT 1 FROM usuario_empresa ue
                                        WHERE ue.user_id = t.user_id AND ue.empresa_id = :empresa_id
                                    )';
                                    $parametros['empresa_id'] = $panelEmpresa['id'];
                                    break;
                                case 'departamentos':
                                    $where = 'WHERE t.empresa_id = :empresa_id';
                                    $parametros['empresa_id'] = $panelEmpresa['id'];
                                    break;
                                case 'task_boards':
                                    $where = 'WHERE t.empresa_id = :empresa_id';
                                    $parametros['empresa_id'] = $panelEmpresa['id'];
                                    break;
                                case 'task_lists':
                                    $where = 'WHERE EXISTS (SELECT 1 FROM task_boards b WHERE b.id = t.board_id AND b.empresa_id = :empresa_id)';
                                    $parametros['empresa_id'] = $panelEmpresa['id'];
                                    break;
                                case 'task_board_members':
                                    $where = 'WHERE EXISTS (SELECT 1 FROM task_boards b WHERE b.id = t.board_id AND b.empresa_id = :empresa_id)';
                                    $parametros['empresa_id'] = $panelEmpresa['id'];
                                    break;
                                case 'task_shared_users':
                                    $where = 'WHERE EXISTS (SELECT 1 FROM tasks task_row INNER JOIN task_boards b ON b.id = task_row.board_id WHERE task_row.id = t.task_id AND b.empresa_id = :empresa_id)';
                                    $parametros['empresa_id'] = $panelEmpresa['id'];
                                    break;
                                case 'projects':
                                    $where = 'WHERE t.empresa_id = :empresa_id';
                                    $parametros['empresa_id'] = $panelEmpresa['id'];
                                    break;
                                case 'project_tasks':
                                    $where = 'WHERE EXISTS (SELECT 1 FROM projects p WHERE p.id = t.project_id AND p.empresa_id = :empresa_id)';
                                    $parametros['empresa_id'] = $panelEmpresa['id'];
                                    break;
                            }
                        }
                    } else {
                        switch ($tablaSeleccionada) {
                            case 'role':
                                $where = 'WHERE EXISTS (
                                    SELECT 1 FROM users u
                                    WHERE u.id_role = t.id_role AND u.id = :user_id
                                )';
                                $parametros['user_id'] = $panelUser['id'];
                                break;
                            case 'users':
                                $where = 'WHERE t.id = :user_id';
                                $parametros['user_id'] = $panelUser['id'];
                                break;
                            case 'empresas':
                                $where = 'WHERE t.activa = TRUE AND EXISTS (
                                    SELECT 1 FROM usuario_empresa ue
                                    WHERE ue.empresa_id = t.id AND ue.user_id = :user_id
                                )';
                                $parametros['user_id'] = $panelUser['id'];
                                if ($panelEmpresa) {
                                    $where .= ' AND t.id = :empresa_id';
                                    $parametros['empresa_id'] = $panelEmpresa['id'];
                                }
                                break;
                            case 'usuario_empresa':
                                $where = 'WHERE t.user_id = :user_id AND EXISTS (
                                    SELECT 1 FROM empresas e
                                    WHERE e.id = t.empresa_id AND e.activa = TRUE
                                )';
                                $parametros['user_id'] = $panelUser['id'];
                                if ($panelEmpresa) {
                                    $where .= ' AND t.empresa_id = :empresa_id';
                                    $parametros['empresa_id'] = $panelEmpresa['id'];
                                }
                                break;
                            case 'tasks':
                                $where = 'WHERE t.user_id = :user_id';
                                $parametros['user_id'] = $panelUser['id'];
                                break;
                            case 'contact_requests':
                                $where = 'WHERE t.users_id = :user_id';
                                $parametros['user_id'] = $panelUser['id'];
                                break;
                            case 'activaciones':
                                $where = 'WHERE t.user_id = :user_id';
                                $parametros['user_id'] = $panelUser['id'];
                                break;
                            case 'departamentos':
                                $where = 'WHERE EXISTS (SELECT 1 FROM usuario_empresa ue WHERE ue.user_id = :user_id AND ue.empresa_id = t.empresa_id)';
                                $parametros['user_id'] = $panelUser['id'];
                                if ($panelEmpresa) {
                                    $where .= ' AND t.empresa_id = :empresa_id';
                                    $parametros['empresa_id'] = $panelEmpresa['id'];
                                }
                                break;
                            case 'task_boards':
                                $where = 'WHERE (EXISTS (SELECT 1 FROM usuario_empresa ue WHERE ue.user_id = :user_depto AND ue.empresa_id = t.empresa_id AND ue.departamento_id = t.departamento_id AND t.departamento_id IS NOT NULL)
                                    OR EXISTS (SELECT 1 FROM task_board_members bm WHERE bm.board_id = t.id AND bm.user_id = :user_invitado))';
                                $parametros['user_depto'] = $panelUser['id'];
                                $parametros['user_invitado'] = $panelUser['id'];
                                if ($panelEmpresa) {
                                    $where .= ' AND t.empresa_id = :empresa_id';
                                    $parametros['empresa_id'] = $panelEmpresa['id'];
                                }
                                break;
                            case 'task_lists':
                                $where = 'WHERE EXISTS (SELECT 1 FROM task_boards b WHERE b.id = t.board_id AND (
                                    EXISTS (SELECT 1 FROM usuario_empresa ue WHERE ue.user_id = :user_depto AND ue.empresa_id = b.empresa_id AND ue.departamento_id = b.departamento_id AND b.departamento_id IS NOT NULL)
                                    OR EXISTS (SELECT 1 FROM task_board_members bm WHERE bm.board_id = b.id AND bm.user_id = :user_invitado)))';
                                $parametros['user_depto'] = $panelUser['id'];
                                $parametros['user_invitado'] = $panelUser['id'];
                                if ($panelEmpresa) {
                                    $where .= ' AND EXISTS (SELECT 1 FROM task_boards b2 WHERE b2.id = t.board_id AND b2.empresa_id = :empresa_id)';
                                    $parametros['empresa_id'] = $panelEmpresa['id'];
                                }
                                break;
                            case 'task_board_members':
                                $where = 'WHERE EXISTS (SELECT 1 FROM task_boards b WHERE b.id = t.board_id AND (
                                    EXISTS (SELECT 1 FROM usuario_empresa ue WHERE ue.user_id = :user_depto AND ue.empresa_id = b.empresa_id AND ue.departamento_id = b.departamento_id AND b.departamento_id IS NOT NULL)
                                    OR EXISTS (SELECT 1 FROM task_board_members bm WHERE bm.board_id = b.id AND bm.user_id = :user_invitado)))';
                                $parametros['user_depto'] = $panelUser['id'];
                                $parametros['user_invitado'] = $panelUser['id'];
                                if ($panelEmpresa) {
                                    $where .= ' AND EXISTS (SELECT 1 FROM task_boards b2 WHERE b2.id = t.board_id AND b2.empresa_id = :empresa_id)';
                                    $parametros['empresa_id'] = $panelEmpresa['id'];
                                }
                                break;
                            case 'task_shared_users':
                                $where = 'WHERE EXISTS (SELECT 1 FROM tasks task_row WHERE task_row.id = t.task_id AND task_row.user_id = :user_id)';
                                $parametros['user_id'] = $panelUser['id'];
                                if ($panelEmpresa) {
                                    $where .= ' AND EXISTS (SELECT 1 FROM tasks task_row2 INNER JOIN task_boards b ON b.id = task_row2.board_id WHERE task_row2.id = t.task_id AND b.empresa_id = :empresa_id)';
                                    $parametros['empresa_id'] = $panelEmpresa['id'];
                                }
                                break;
                            case 'projects':
                                $where = 'WHERE EXISTS (SELECT 1 FROM usuario_empresa ue WHERE ue.user_id = :user_id AND ue.empresa_id = t.empresa_id)';
                                $parametros['user_id'] = $panelUser['id'];
                                if ($panelEmpresa) {
                                    $where .= ' AND t.empresa_id = :empresa_id';
                                    $parametros['empresa_id'] = $panelEmpresa['id'];
                                }
                                break;
                            case 'project_tasks':
                                $where = 'WHERE EXISTS (SELECT 1 FROM projects p INNER JOIN usuario_empresa ue ON ue.empresa_id = p.empresa_id WHERE p.id = t.project_id AND ue.user_id = :user_id)';
                                $parametros['user_id'] = $panelUser['id'];
                                if ($panelEmpresa) {
                                    $where .= ' AND EXISTS (SELECT 1 FROM projects p2 WHERE p2.id = t.project_id AND p2.empresa_id = :empresa_id)';
                                    $parametros['empresa_id'] = $panelEmpresa['id'];
                                }
                                break;
                            default:
                                $where = 'WHERE 1 = 0';
                                break;
                        }
                    }

                    $filtrosRecibidosDesde = is_array($_GET['desde'] ?? null) ? $_GET['desde'] : [];
                    $filtrosRecibidosHasta = is_array($_GET['hasta'] ?? null) ? $_GET['hasta'] : [];
                    $indiceFiltro = 0;
                    foreach (['desde' => $filtrosRecibidosDesde, 'hasta' => $filtrosRecibidosHasta] as $limite => $filtrosRecibidos) {
                        foreach ($filtrosRecibidos as $campoFiltro => $valorFiltro) {
                            if (!is_string($campoFiltro) || !isset($definicionesFiltro[$campoFiltro]) || !is_string($valorFiltro)) {
                                continue;
                            }
                            $valorFiltro = trim($valorFiltro);
                            if ($valorFiltro === '') {
                                continue;
                            }

                            $tipoFiltro = $definicionesFiltro[$campoFiltro]['tipo'];
                            $valorSql = $valorFiltro;
                            $esValido = true;
                            if (preg_match('/^(tinyint|smallint|mediumint|int|integer|bigint|decimal|numeric|float|double|real)/i', $tipoFiltro)) {
                                $esValido = is_numeric($valorFiltro);
                                if ($esValido && preg_match('/^(tinyint|smallint|mediumint|int|integer|bigint)/i', $tipoFiltro)) {
                                    $esValido = preg_match('/^-?\d+$/', $valorFiltro) === 1;
                                }
                            } elseif (preg_match('/^enum\(/i', $tipoFiltro)) {
                                $esValido = in_array($valorFiltro, $definicionesFiltro[$campoFiltro]['opciones'], true);
                            } elseif (preg_match('/^date\b/i', $tipoFiltro)) {
                                $esValido = preg_match('/^\d{4}-\d{2}-\d{2}$/', $valorFiltro) === 1
                                    && checkdate((int) substr($valorFiltro, 5, 2), (int) substr($valorFiltro, 8, 2), (int) substr($valorFiltro, 0, 4));
                            } elseif (preg_match('/^(datetime|timestamp)/i', $tipoFiltro)) {
                                $esValido = preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $valorFiltro) === 1;
                                if ($esValido) {
                                    $valorSql = str_replace('T', ' ', $valorFiltro) . ':00';
                                }
                            } elseif (preg_match('/^time/i', $tipoFiltro)) {
                                $esValido = preg_match('/^\d{2}:\d{2}$/', $valorFiltro) === 1;
                                if ($esValido) {
                                    $valorSql .= ':00';
                                }
                            }

                            if (!$esValido) {
                                $erroresFiltro[] = 'El valor del filtro «' . $campoFiltro . '» no tiene un formato válido.';
                                continue;
                            }

                            if ($limite === 'desde') {
                                $filtrosDesdeActivos[$campoFiltro] = $valorFiltro;
                                $operador = '>=';
                            } else {
                                $filtrosHastaActivos[$campoFiltro] = $valorFiltro;
                                $operador = '<=';
                            }
                            $placeholder = 'filtro_' . $indiceFiltro++;
                            $condicionFiltro = 't.`' . str_replace('`', '``', $campoFiltro) . '` ' . $operador . ' :' . $placeholder;
                            if ($where === '') {
                                $where = 'WHERE ' . $condicionFiltro;
                            } else {
                                $where .= ' AND ' . $condicionFiltro;
                            }
                            $parametros[$placeholder] = $valorSql;
                        }
                    }

                    $conteoConsulta = $conn->prepare(
                        'SELECT COUNT(*) FROM ' . $tablaSql . ' AS t ' . $where
                    );
                    $conteoConsulta->execute($parametros);
                    $totalRegistros = (int) $conteoConsulta->fetchColumn();
                    $totalPaginas = max(1, (int) ceil($totalRegistros / $tamanoPagina));
                    $paginaActual = min($paginaRecibida, $totalPaginas);
                    $offset = ($paginaActual - 1) * $tamanoPagina;

                    $clavesPrimarias = $conn->query(
                        "SHOW KEYS FROM " . $tablaSql . " WHERE Key_name = 'PRIMARY'"
                    )->fetchAll();
                    usort($clavesPrimarias, static fn(array $a, array $b): int => (int) $a['Seq_in_index'] <=> (int) $b['Seq_in_index']);
                    $camposClaveTabla = array_column($clavesPrimarias, 'Column_name');
                    $camposEditablesUsuario = [
                        'users' => ['name', 'surnames'],
                        'tasks' => ['title', 'description', 'end_task'],
                        'contact_requests' => ['nombre', 'email', 'perfil', 'empresa', 'cargo', 'servicio', 'telefono', 'mensaje'],
                    ];
                    $puedeEditarTabla = $camposClaveTabla !== []
                        && ($panelEsAdministrador || ($tablaPermisosUsuario[$tablaSeleccionada] ?? false))
                        && ($panelEsAdministrador || isset($camposEditablesUsuario[$tablaSeleccionada]));
                    $opcionesUsuariosDepartamento = [];
                    if ($panelEsAdministrador && $tablaSeleccionada === 'departamentos' && in_array('responsible_user_id', $camposTabla, true) && $panelEmpresas) {
                        $idsEmpresasOpciones = implode(',', array_map(static fn(array $empresa): int => (int) $empresa['id'], $panelEmpresas));
                        if ($idsEmpresasOpciones !== '') {
                            $consultaUsuariosDepartamento = $conn->query('SELECT DISTINCT u.id, u.name, u.surnames, ue.empresa_id
                                FROM users u
                                INNER JOIN usuario_empresa ue ON ue.user_id = u.id
                                INNER JOIN empresas e ON e.id = ue.empresa_id
                                WHERE u.activo = TRUE AND e.activa = TRUE AND ue.empresa_id IN (' . $idsEmpresasOpciones . ')
                                ORDER BY e.nombre, u.name, u.surnames');
                            foreach ($consultaUsuariosDepartamento->fetchAll() as $personaDepartamento) {
                                $opcionesUsuariosDepartamento[] = [
                                    'valor' => (string) $personaDepartamento['id'],
                                    'texto' => trim($personaDepartamento['name'] . ' ' . $personaDepartamento['surnames']),
                                    'empresa_id' => (string) $personaDepartamento['empresa_id'],
                                ];
                            }
                        }
                    }
                    if ($puedeEditarTabla) {
                        foreach ($metadatosColumnas as $metadato) {
                            $campo = $metadato['Field'];
                            $tipoOriginal = $metadato['Type'];
                            $tipo = strtolower($tipoOriginal);
                            $protegido = in_array(strtolower($campo), ['password', 'token_hash'], true);
                            $vinculoActivoMantenido = $tablaSeleccionada === 'tasks' && in_array($campo, ['asset_id', 'maintenance_type'], true);
                            $generado = str_contains(strtolower($metadato['Extra'] ?? ''), 'auto_increment')
                                || str_contains(strtolower($metadato['Extra'] ?? ''), 'generated');
                            $clave = in_array($campo, $camposClaveTabla, true);
                            $campoDeAlcanceEmpresa = $panelEmpresa !== null && in_array(
                                [$tablaSeleccionada, $campo],
                                [
                                    ['empresas', 'activa'], ['activaciones', 'user_id'],
                                    ['tasks', 'user_id'], ['tasks', 'board_id'], ['tasks', 'list_id'],
                                    ['tasks', 'created_by'], ['tasks', 'assigned_user_id'],
                                    ['contact_requests', 'users_id'],
                                    ['departamentos', 'empresa_id'],
                                    ['task_boards', 'empresa_id'], ['task_boards', 'departamento_id'],
                                ],
                                true
                            );
                            $permitido = $panelEsAdministrador
                                ? (!$protegido && !$generado && !$clave && !$campoDeAlcanceEmpresa && !$vinculoActivoMantenido)
                                : (in_array($campo, $camposEditablesUsuario[$tablaSeleccionada] ?? [], true) && !$clave);
                            $editable = preg_match('/^(char|varchar|tinytext|text|mediumtext|longtext|tinyint|smallint|mediumint|int|integer|bigint|decimal|numeric|float|double|real|date|datetime|time|enum)\b/i', $tipo);
                            if (!$permitido || !$editable) {
                                continue;
                            }
                            $opcionesEnum = [];
                            if (preg_match('/^enum\((.*)\)$/i', $tipoOriginal, $coincidencia)) {
                                preg_match_all("/'((?:\\\\.|[^'])*)'/", $coincidencia[1], $opciones);
                                $opcionesEnum = array_map(static fn(string $opcion): string => stripcslashes($opcion), $opciones[1]);
                            }
                            $opcionesCampo = $opcionesEnum;
                            if ($tablaSeleccionada === 'departamentos' && $campo === 'responsible_user_id') {
                                $opcionesCampo = $opcionesUsuariosDepartamento;
                            }
                            $columnasEdicion[] = [
                                'nombre' => $campo,
                                'etiqueta' => $etiquetasTabla[$campo] ?? $campo,
                                'tipo' => $tipo,
                                'nullable' => $metadato['Null'] === 'YES',
                                'etiquetaVacia' => $tablaSeleccionada === 'departamentos' && $campo === 'responsible_user_id' ? 'Sin responsable asignado' : 'Sin valor',
                                'selector' => $tablaSeleccionada === 'departamentos' && $campo === 'responsible_user_id',
                                'opciones' => $opcionesCampo,
                            ];
                        }
                    }
                    $puedeEditarTabla = $puedeEditarTabla && $columnasEdicion !== [];
                    $puedeEliminarTabla = $camposClaveTabla !== [] && ($panelEsAdministrador || ($tablaPermisosEliminar[$tablaSeleccionada] ?? false));
                    $ordenCampos = [];
                    foreach ($clavesPrimarias as $clavePrimaria) {
                        $campoClave = $clavePrimaria['Column_name'];
                        if (in_array($campoClave, $camposTabla, true)) {
                            $ordenCampos[] = 't.`' . str_replace('`', '``', $campoClave) . '`';
                        }
                    }
                    if (!$ordenCampos) {
                        $ordenCampos[] = 't.`' . str_replace('`', '``', $camposTabla[0]) . '`';
                    }

                    $camposSql = array_map(
                        static fn(string $campo): string => 't.`' . str_replace('`', '``', $campo) . '`',
                        $camposTabla
                    );
                    $joinResponsableDepartamento = $tablaSeleccionada === 'departamentos' && in_array('responsible_user_id', $camposTabla, true)
                        ? ' LEFT JOIN users u ON u.id = t.`responsible_user_id`'
                        : '';
                    $campoNombreResponsableDepartamento = $joinResponsableDepartamento !== ''
                        ? ', CONCAT_WS(" ", u.name, u.surnames) AS responsible_user_label'
                        : '';
                    $consulta = $conn->prepare(
                        'SELECT ' . implode(', ', $camposSql) . $campoNombreResponsableDepartamento
                        . ' FROM ' . $tablaSql . ' AS t' . $joinResponsableDepartamento . ' ' . $where
                        . ' ORDER BY ' . implode(', ', $ordenCampos)
                        . ' LIMIT :limite OFFSET :offset'
                    );
                    foreach ($parametros as $nombre => $valor) {
                        $tipoParametro = str_starts_with($nombre, 'filtro_') ? PDO::PARAM_STR : PDO::PARAM_INT;
                        $consulta->bindValue(':' . $nombre, $valor, $tipoParametro);
                    }
                    $consulta->bindValue(':limite', $tamanoPagina, PDO::PARAM_INT);
                    $consulta->bindValue(':offset', $offset, PDO::PARAM_INT);
                    $consulta->execute();
                    $datos = $consulta->fetchAll();
                }
            }
        }
    } elseif ($seccion === 'users') {
        $titulo = $secciones[$seccion];
        $consulta = $conn->prepare(
            'SELECT u.name, u.surnames, u.email, u.created_at, r.`role` AS account_role, u.activo
            FROM users u
            INNER JOIN `role` r ON r.id_role = u.id_role
            WHERE u.id = :user_id'
        );
        $consulta->execute(['user_id' => $panelUser['id']]);
        $usuario = $consulta->fetch();
        $columnas = [
            'name' => 'Nombre',
            'surnames' => 'Apellidos',
            'email' => 'Correo electrónico',
            'created_at' => 'Fecha de creación',
            'account_role' => 'Rol de cuenta',
            'activo' => 'Cuenta activa',
        ];
        $datos = $usuario ? [$usuario] : [];
    } elseif ($seccion === 'empresas') {
        $titulo = $secciones[$seccion];
        if ($panelEsAdministrador && $panelEmpresa) {
            $consulta = $conn->prepare(
                'SELECT id, nombre, activa
                FROM empresas
                WHERE id = :empresa_id AND activa = TRUE'
            );
            $consulta->execute(['empresa_id' => $panelEmpresa['id']]);
        } elseif ($panelEsAdministrador) {
            $consulta = $conn->query(
                'SELECT id, nombre, activa
                FROM empresas
                WHERE activa = TRUE
                ORDER BY nombre, id'
            );
        } elseif ($panelEmpresa) {
            $consulta = $conn->prepare(
                'SELECT e.id, e.nombre, e.activa
                FROM empresas e
                INNER JOIN usuario_empresa ue ON ue.empresa_id = e.id
                WHERE ue.user_id = :user_id
                    AND e.id = :empresa_id
                    AND e.activa = TRUE'
            );
            $consulta->execute([
                'user_id' => $panelUser['id'],
                'empresa_id' => $panelEmpresa['id'],
            ]);
        } else {
            $consulta = $conn->prepare(
                'SELECT e.id, e.nombre, e.activa
                FROM empresas e
                INNER JOIN usuario_empresa ue ON ue.empresa_id = e.id
                WHERE ue.user_id = :user_id AND e.activa = TRUE
                ORDER BY e.nombre, e.id'
            );
            $consulta->execute(['user_id' => $panelUser['id']]);
        }
        $empresas = $consulta->fetchAll();
        $columnas = [
            'id' => 'ID',
            'nombre' => 'Empresa',
            'activa' => 'Empresa activa',
        ];
        $datos = $empresas;
    } elseif ($seccion === 'usuario_empresa') {
        $titulo = $secciones[$seccion];
        if ($panelEsAdministrador && $panelEmpresa) {
            $consulta = $conn->prepare(
                'SELECT ue.user_id, e.nombre AS empresa, ue.rol
                FROM usuario_empresa ue
                INNER JOIN empresas e ON e.id = ue.empresa_id
                WHERE ue.empresa_id = :empresa_id AND e.activa = TRUE
                ORDER BY ue.user_id'
            );
            $consulta->execute(['empresa_id' => $panelEmpresa['id']]);
        } elseif ($panelEsAdministrador) {
            $consulta = $conn->query(
                'SELECT ue.user_id, e.nombre AS empresa, ue.rol
                FROM usuario_empresa ue
                INNER JOIN empresas e ON e.id = ue.empresa_id
                WHERE e.activa = TRUE
                ORDER BY e.nombre, ue.user_id'
            );
        } elseif ($panelEmpresa) {
            $consulta = $conn->prepare(
                'SELECT ue.user_id, e.nombre AS empresa, ue.rol
                FROM usuario_empresa ue
                INNER JOIN empresas e ON e.id = ue.empresa_id
                WHERE ue.user_id = :user_id
                    AND ue.empresa_id = :empresa_id
                    AND e.activa = TRUE'
            );
            $consulta->execute([
                'user_id' => $panelUser['id'],
                'empresa_id' => $panelEmpresa['id'],
            ]);
        } else {
            $consulta = $conn->prepare(
                'SELECT ue.user_id, e.nombre AS empresa, ue.rol
                FROM usuario_empresa ue
                INNER JOIN empresas e ON e.id = ue.empresa_id
                WHERE ue.user_id = :user_id AND e.activa = TRUE
                ORDER BY e.nombre, e.id'
            );
            $consulta->execute(['user_id' => $panelUser['id']]);
        }
        $datos = $consulta->fetchAll();
        $columnas = [
            'user_id' => 'ID de usuario',
            'empresa' => 'Empresa',
            'rol' => 'Rol en la empresa',
        ];
    } elseif ($seccion === 'contact_requests') {
        $titulo = $secciones[$seccion];
        $consulta = $conn->prepare(
            'SELECT nombre, email, perfil, empresa, cargo, servicio, telefono, mensaje, created_at
            FROM contact_requests
            WHERE users_id = :user_id
            ORDER BY created_at DESC'
        );
        $consulta->execute(['user_id' => $panelUser['id']]);
        $datos = $consulta->fetchAll();
        $columnas = [
            'nombre' => 'Nombre',
            'email' => 'Correo electrónico',
            'perfil' => 'Perfil',
            'empresa' => 'Empresa',
            'cargo' => 'Cargo',
            'servicio' => 'Servicio',
            'telefono' => 'Teléfono',
            'mensaje' => 'Mensaje',
            'created_at' => 'Fecha',
        ];
    }

    if ($seccion === 'dashboard') {
        $consulta = $conn->prepare(
            'SELECT COUNT(*) FROM contact_requests WHERE users_id = :user_id'
        );
        $consulta->execute(['user_id' => $panelUser['id']]);
        $totalContactos = (int) $consulta->fetchColumn();
    }
} catch (PDOException $error) {
    error_log('Error al cargar los datos del panel: ' . $error->getMessage());
    http_response_code(500);
    $errorPanel = 'No se pudieron cargar los datos. Inténtalo más tarde.';
}

$escapar = static function ($valor): string {
    return htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

$parametrosFiltroUrl = [];
$parametrosFiltroUrl['por_pagina'] = $tamanoPagina;
if ($filtrosDesdeActivos) {
    $parametrosFiltroUrl['desde'] = $filtrosDesdeActivos;
}
if ($filtrosHastaActivos) {
    $parametrosFiltroUrl['hasta'] = $filtrosHastaActivos;
}
$enlacePagina = static function (int $numeroPagina) use ($tablaSeleccionada, $parametrosFiltroUrl): string {
    return '?' . http_build_query(
        ['seccion' => 'tabla', 'tabla' => $tablaSeleccionada, 'pagina' => $numeroPagina] + $parametrosFiltroUrl,
        '',
        '&',
        PHP_QUERY_RFC3986
    );
};

$mostrarTabla = static function (
    string $caption,
    array $columnas,
    array $filas,
    bool $mostrarAcciones = false,
    array $camposClave = [],
    bool $reservarColumnaAcciones = false,
    string $tabla = '',
    bool $puedeEliminar = false
) use ($escapar): void {
    if (!$filas) {
        echo '<p>No hay información disponible en esta sección.</p>';
        return;
    }
    ?>
    <div class="tabla-panel-contenedor">
        <?php $tieneColumnaAcciones = $mostrarAcciones || $reservarColumnaAcciones; ?>
        <table class="tabla-panel<?= $tieneColumnaAcciones ? ' tabla-panel-columna-fija' : '' ?>">
            <caption><?= $escapar($caption) ?></caption>
            <colgroup>
                <?php if ($tieneColumnaAcciones): ?><col><?php endif; ?>
                <?php foreach ($columnas as $_campo => $_etiqueta): ?><col><?php endforeach; ?>
            </colgroup>
            <thead>
                <tr>
                    <?php if ($tieneColumnaAcciones): ?><th scope="col"<?= $mostrarAcciones ? '' : ' aria-label="Acciones"' ?>><?= $mostrarAcciones ? 'Acciones' : '' ?></th><?php endif; ?>
                    <?php foreach ($columnas as $etiqueta): ?>
                        <th scope="col"><?= $escapar($etiqueta) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($filas as $fila): ?>
                    <tr>
                        <?php if ($tieneColumnaAcciones): ?>
                            <td class="tabla-celda-acciones">
                                <?php if ($mostrarAcciones): ?>
                                    <?php
                                    $claveRegistro = array_intersect_key($fila, array_flip($camposClave));
                                    $registroJson = json_encode($fila, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
                                    $claveJson = json_encode($claveRegistro, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
                                    ?>
                                    <button class="boton boton-secundario boton-editar-registro" type="button"
                                        data-registro="<?= $escapar($registroJson ?: '{}') ?>"
                                        data-clave="<?= $escapar($claveJson ?: '{}') ?>">
                                        Editar
                                    </button>
                                    <?php if ($puedeEliminar): ?><form action="eliminar.php" method="post" onsubmit="return confirm('¿Eliminar este registro? Esta acción no se puede deshacer.');"><input type="hidden" name="csrf_token" value="<?= $escapar($_SESSION['csrf_token']) ?>"><input type="hidden" name="tabla" value="<?= $escapar($tabla) ?>"><input type="hidden" name="clave" value="<?= $escapar($claveJson ?: '{}') ?>"><button class="boton boton-secundario boton-eliminar-registro" type="submit">Eliminar</button></form><?php endif; ?>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                        <?php foreach ($columnas as $campo => $etiqueta): ?>
                            <?php
                            $valor = $fila[$campo] ?? '';
                            if (in_array($campo, ['activo', 'activa'], true)) {
                                $valor = (int) $valor === 1 ? 'Sí' : 'No';
                            } elseif ($tabla === 'departamentos' && $campo === 'responsible_user_id') {
                                $valor = $fila['responsible_user_label'] ?? '';
                                if ($valor === '') $valor = 'Sin responsable asignado';
                            }
                            ?>
                            <td data-campo="<?= $escapar($campo) ?>"<?= $tabla === 'departamentos' && $campo === 'responsible_user_id' ? ' data-campo-valor="responsible_user_label"' : '' ?>><?= $escapar($valor) ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
};
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') ?> | Icare Coaching</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../general/assets/css/estilos.css?v=<?= filemtime(dirname(__DIR__) . '/general/assets/css/estilos.css') ?>">
</head>

<body class="panel-sin-cabecera">
    <a class="skip" href="#contenido">Saltar al contenido</a>

    <div class="panel-estructura">
        <nav class="panel-menu" id="panel-menu" aria-label="Menú del área privada">
            <div class="panel-menu-cabecera">
                <a class="panel-marca" href="index.php" aria-label="Icare Coaching, dashboard">
                    <img class="panel-marca-icono" src="../general/assets/images/iconoicare.jpg" alt="">
                </a>
                <button class="panel-menu-toggle" id="panel-menu-toggle" type="button" aria-label="Contraer menú" aria-expanded="true" aria-controls="panel-menu" hidden>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false">
                        <path d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                </button>
            </div>
            <form class="panel-menu-salir" action="salir.php" method="post">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" title="Cerrar sesión" aria-label="Cerrar sesión"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 17l5-5-5-5M15 12H3"></path><path d="M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"></path></svg><span class="panel-menu-salir-texto">Cerrar sesión</span></button>
            </form>
            <details class="panel-menu-configuracion panel-menu-grupo-modulos" open>
                <summary aria-label="Dashboard y módulos" title="Dashboard y módulos">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true" focusable="false">
                        <rect x="3" y="3" width="8" height="8" rx="1"></rect>
                        <rect x="13" y="3" width="8" height="5" rx="1"></rect>
                        <rect x="13" y="10" width="8" height="11" rx="1"></rect>
                        <rect x="3" y="13" width="8" height="8" rx="1"></rect>
                    </svg>
                    <span class="panel-menu-texto">Dashboard</span>
                    <svg class="panel-menu-flecha" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m7 10 5 5 5-5"></path></svg>
                </summary>
                <ul class="panel-menu-modulos" aria-label="Módulos disponibles">
                    <?php foreach ($panelModulos as $moduloMenu): ?>
                        <li>
                            <a class="panel-menu-enlace" href="../modulos/index.php?modulo=<?= (int) $moduloMenu['id'] ?>" title="<?= htmlspecialchars($moduloMenu['nombre'], ENT_QUOTES, 'UTF-8') ?>"<?= $panelModulo && (int) $panelModulo['id'] === (int) $moduloMenu['id'] ? ' aria-current="page"' : '' ?>>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                    <rect x="3" y="4" width="18" height="16" rx="2"></rect>
                                    <path d="M8 4v16M12 9h5M12 13h5"></path>
                                </svg>
                                <span class="panel-menu-texto"><?= htmlspecialchars($moduloMenu['nombre'], ENT_QUOTES, 'UTF-8') ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </details>
            <form class="panel-selector-empresa panel-selector-empresa-lateral" action="index.php" method="post">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="accion" value="cambiar_empresa">
                <label for="empresa_id">Empresa</label>
                <select id="empresa_id" name="empresa_id">
                    <option value="todas"<?= $panelEmpresa === null ? ' selected' : '' ?>>Todas las empresas</option>
                    <?php foreach ($panelEmpresas as $empresa): ?>
                        <option value="<?= (int) $empresa['id'] ?>"<?= $panelEmpresa && (int) $panelEmpresa['id'] === (int) $empresa['id'] ? ' selected' : '' ?>><?= htmlspecialchars($empresa['nombre'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
            <details class="panel-menu-configuracion"<?= $seccion !== 'dashboard' || ($panelModulo && $panelModulo['codigo'] === 'panel_icare') ? ' open' : '' ?>>
                <summary aria-label="Setting" title="Setting">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                        <circle cx="12" cy="12" r="3"></circle>
                        <path d="m19.4 15 .1.1 1.4 1.1-1.4 2.4-1.7-.7a8 8 0 0 1-1.7 1l-.3 1.8h-2.8l-.3-1.8a8 8 0 0 1-1.7-1l-1.7.7-1.4-2.4 1.4-1.1a7 7 0 0 1 0-2l-1.4-1.1 1.4-2.4 1.7.7a8 8 0 0 1 1.7-1l.3-1.8h2.8l.3 1.8a8 8 0 0 1 1.7 1l1.7-.7 1.4 2.4-1.4 1.1a7 7 0 0 1 0 2Z" transform="translate(-1 -1)"></path>
                    </svg>
                    <span class="panel-menu-texto">Setting</span>
                    <svg class="panel-menu-flecha" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m7 10 5 5 5-5"></path></svg>
                </summary>
                <ul>
                    <?php if ($panelPuedeGestionarAutorizaciones): ?>
                        <li>
                            <a class="panel-menu-enlace" href="?seccion=autorizaciones" aria-label="Módulos y permisos" title="Módulos y permisos"<?= $seccion === 'autorizaciones' ? ' aria-current="page"' : '' ?>>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                    <circle cx="9" cy="8" r="3"></circle>
                                    <path d="M3 20v-1a6 6 0 0 1 12 0v1M17 11h4m-2-2v4M17 18h4"></path>
                                </svg>
                                <span class="panel-menu-texto">Módulos y permisos</span>
                            </a>
                        </li>
                    <?php endif; ?>
                    <?php foreach ($tablasBdd as $nombreTabla): $etiquetaTabla = $nombresTablasCatalogo[$nombreTabla] ?? $nombreTabla; ?>
                        <li>
                            <a class="panel-menu-enlace" href="?seccion=tabla&amp;tabla=<?= rawurlencode($nombreTabla) ?>" aria-label="<?= htmlspecialchars($etiquetaTabla, ENT_QUOTES, 'UTF-8') ?>" title="<?= htmlspecialchars($etiquetaTabla, ENT_QUOTES, 'UTF-8') ?>"<?= $seccion === 'tabla' && $tablaSeleccionada === $nombreTabla ? ' aria-current="page"' : '' ?>>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                    <ellipse cx="12" cy="5" rx="8" ry="3"></ellipse>
                                    <path d="M4 5v7c0 1.7 3.6 3 8 3s8-1.3 8-3V5M4 12v7c0 1.7 3.6 3 8 3s8-1.3 8-3v-7"></path>
                                </svg>
                                <span class="panel-menu-texto"><?= htmlspecialchars($etiquetaTabla, ENT_QUOTES, 'UTF-8') ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </details>
        </nav>

        <main id="contenido" class="panel-contenido<?= $seccion === 'tabla' ? ' panel-vista-tabla' : '' ?>">
            <?php if (isset($errorPanel)): ?>
                <p class="panel-mensaje-error" role="alert"><?= htmlspecialchars($errorPanel, ENT_QUOTES, 'UTF-8') ?></p>
            <?php elseif ($seccion === 'dashboard' && $panelModulo && $panelModulo['codigo'] !== 'panel_icare'): ?>
                <header class="panel-admin-encabezado">
                    <p class="panel-eyebrow">Módulo</p>
                    <h1><?= htmlspecialchars($panelModulo['nombre'], ENT_QUOTES, 'UTF-8') ?></h1>
                    <?php if (!empty($panelModulo['descripcion'])): ?>
                        <p><?= htmlspecialchars($panelModulo['descripcion'], ENT_QUOTES, 'UTF-8') ?></p>
                    <?php endif; ?>
                </header>
                <section class="panel-bloque">
                    <h2>Tablas de este módulo</h2>
                    <?php if ($tablasBdd): ?>
                        <div class="panel-tarjetas-resumen">
                            <?php foreach ($tablasBdd as $nombreTabla): $etiquetaTabla = $nombresTablasCatalogo[$nombreTabla] ?? $nombreTabla; ?>
                                <article class="panel-tarjeta">
                                    <h3><?= htmlspecialchars($etiquetaTabla, ENT_QUOTES, 'UTF-8') ?></h3>
                                    <a href="?seccion=tabla&amp;tabla=<?= rawurlencode($nombreTabla) ?>">Abrir tabla</a>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p>Aún no hay tablas asociadas y autorizadas para este módulo.</p>
                        <?php if ($panelEsAdministrador): ?>
                            <a href="?seccion=autorizaciones">Configurar tablas y permisos</a>
                        <?php endif; ?>
                    <?php endif; ?>
                </section>
            <?php elseif ($seccion === 'dashboard'): ?>
                
                <div class="panel-tarjetas-resumen">
                    <section class="panel-tarjeta">
                        <h2>Usuario</h2>
                        <p><?= htmlspecialchars($panelUser['nombre'] . ' ' . $panelUser['apellidos'], ENT_QUOTES, 'UTF-8') ?></p>
                        <a href="?seccion=users">Ver mi perfil</a>
                    </section>
                    <section class="panel-tarjeta">
                        <h2><?= count($panelEmpresas) === 1 ? 'Empresa' : 'Empresas' ?></h2>
                        <p><?= $panelEmpresa
                            ? htmlspecialchars($panelEmpresa['nombre'], ENT_QUOTES, 'UTF-8')
                            : (count($panelEmpresas) ? 'Todas las empresas' : 'Sin empresas asignadas') ?></p>
                        <?php if ($panelEmpresas): ?>
                            <a href="?seccion=empresas">Ver empresas</a>
                        <?php endif; ?>
                    </section>
                    <section class="panel-tarjeta">
                        <h2>Solicitudes de contacto</h2>
                        <p><?= $totalContactos ?></p>
                        <a href="?seccion=contact_requests">Ver mis solicitudes</a>
                    </section>
                </div>
                <section class="panel-bloque">
                    <h2>Acceso actual</h2>
                    <?php if ($panelEsAdministrador && $panelEmpresas): ?>
                        <p>El rol administrador permite consultar todas las empresas activas.</p>
                    <?php elseif ($panelEmpresas): ?>
                        <?php
                        $relacionesEmpresa = [];
                        foreach ($panelEmpresas as $empresa) {
                            if ($panelEmpresa === null || (int) $panelEmpresa['id'] === (int) $empresa['id']) {
                                $relacionesEmpresa[] = [
                                    'user_id' => $panelUser['id'],
                                    'empresa' => $empresa['nombre'],
                                    'rol' => $empresa['rol'],
                                ];
                            }
                        }
                        $mostrarTabla('Relación de usuario con la empresa', [
                            'user_id' => 'ID de usuario',
                            'empresa' => 'Empresa',
                            'rol' => 'Rol en la empresa',
                        ], $relacionesEmpresa);
                        ?>
                    <?php elseif ($panelEsAdministrador): ?>
                        <p>No hay empresas activas disponibles.</p>
                    <?php else: ?>
                        <p>No tienes empresas activas asignadas.</p>
                    <?php endif; ?>
                </section>
            <?php elseif ($seccion === 'autorizaciones' && $panelPuedeGestionarAutorizaciones): ?>
                <header class="panel-admin-encabezado">
                    <p class="panel-eyebrow">Administración del panel</p>
                    <h1>Módulos y permisos</h1>
                    <p>Crea módulos, asocia las tablas que usan y controla el acceso de cada cuenta.</p>
                    <p>Setting muestra las tablas asociadas al módulo activo. Las herramientas del panel aparecen solo en los módulos donde se hayan marcado.</p>
                </header>

                <?php if (is_array($mensajeAutorizaciones) && !empty($mensajeAutorizaciones['mensaje'])): ?>
                    <p class="<?= ($mensajeAutorizaciones['tipo'] ?? '') === 'error' ? 'panel-mensaje-error' : 'panel-admin-aviso' ?>" role="status">
                        <?= $escapar($mensajeAutorizaciones['mensaje']) ?>
                    </p>
                <?php endif; ?>

                <details class="panel-bloque panel-admin-seccion panel-admin-seccion-desplegable panel-admin-colapsable">
                    <summary>
                        <span class="panel-admin-seccion-titulo">Crear módulo</span>
                        <span class="panel-admin-desplegable-icono" aria-hidden="true"></span>
                    </summary>
                    <div class="panel-admin-seccion-contenido">
                    <p>Usa un código corto, único y sin espacios. Por ejemplo: <code>crm</code> o <code>produccion</code>.</p>
                    <form class="panel-admin-formulario panel-admin-formulario-nuevo" action="gestionar-autorizaciones.php" method="post">
                        <input type="hidden" name="csrf_token" value="<?= $escapar($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="accion" value="crear_modulo">
                        <label>Código
                            <input name="codigo" maxlength="80" pattern="[a-z0-9][a-z0-9_-]{1,79}" required>
                        </label>
                        <label>Nombre
                            <input name="nombre" maxlength="120" required>
                        </label>
                        <label>Descripción
                            <input name="descripcion" maxlength="500">
                        </label>
                        <button class="boton boton-principal" type="submit">Crear módulo</button>
                    </form>
                    </div>
                </details>

                <details class="panel-bloque panel-admin-seccion panel-admin-seccion-desplegable panel-admin-colapsable" open>
                    <summary>
                        <span class="panel-admin-seccion-titulo">Módulos y tablas</span>
                        <span class="panel-admin-desplegable-icono" aria-hidden="true"></span>
                    </summary>
                    <div class="panel-admin-seccion-contenido">
                    <p>Las tablas pueden compartirse entre módulos. Solo se ofrecen aquí las tablas habilitadas en el catálogo del panel.</p>
                    <?php if (!$modulosAdmin): ?>
                        <p>Aún no hay módulos registrados.</p>
                    <?php else: ?>
                        <div class="panel-admin-modulos">
                            <?php foreach ($modulosAdmin as $modulo): ?>
                                <?php $moduloId = (int) $modulo['id']; ?>
                                <details class="panel-admin-tarjeta panel-admin-tarjeta-desplegable panel-admin-colapsable">
                                    <summary>
                                        <span class="panel-admin-tarjeta-identidad">
                                            <strong><?= $escapar($modulo['nombre']) ?></strong>
                                            <code><?= $escapar($modulo['codigo']) ?></code>
                                        </span>
                                        <span class="panel-admin-desplegable-icono" aria-hidden="true"></span>
                                    </summary>
                                    <form class="panel-admin-tarjeta-formulario" action="gestionar-autorizaciones.php" method="post">
                                    <input type="hidden" name="csrf_token" value="<?= $escapar($_SESSION['csrf_token']) ?>">
                                    <input type="hidden" name="accion" value="guardar_modulo">
                                    <input type="hidden" name="modulo_id" value="<?= $moduloId ?>">
                                    <div class="panel-admin-tarjeta-cabecera">
                                        <label class="panel-admin-casilla"><input type="checkbox" name="activo" value="1"<?= (int) $modulo['activo'] === 1 ? ' checked' : '' ?>> Activo</label>
                                    </div>
                                    <label>Nombre visible
                                        <input name="nombre" maxlength="120" value="<?= $escapar($modulo['nombre']) ?>" required>
                                    </label>
                                    <label>Descripción
                                        <textarea name="descripcion" maxlength="500" rows="2"><?= $escapar($modulo['descripcion'] ?? '') ?></textarea>
                                    </label>
                                    <fieldset class="panel-admin-tablas-checks">
                                        <legend>Tablas asociadas</legend>
                                        <?php if (!$tablasAdmin): ?>
                                            <p>No hay tablas activas en el catálogo.</p>
                                        <?php else: ?>
                                            <?php foreach ($tablasAdmin as $tablaAdmin): ?>
                                                <?php $tablaAdminId = (int) $tablaAdmin['id']; ?>
                                                <label class="panel-admin-casilla">
                                                    <input type="checkbox" name="tablas[]" value="<?= $tablaAdminId ?>"<?= isset($tablasPorModuloAdmin[$moduloId][$tablaAdminId]) ? ' checked' : '' ?>>
                                                    <span><?= $escapar($tablaAdmin['nombre']) ?> <code><?= $escapar($tablaAdmin['codigo']) ?></code></span>
                                                </label>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </fieldset>
                                    <fieldset class="panel-admin-tablas-checks">
                                        <legend>Herramientas del panel</legend>
                                        <?php if (!$elementosAdmin): ?>
                                            <p>No hay herramientas disponibles.</p>
                                        <?php else: ?>
                                            <?php foreach ($elementosAdmin as $elementoAdmin): ?>
                                                <?php $elementoAdminId = (int) $elementoAdmin['id']; ?>
                                                <label class="panel-admin-casilla">
                                                    <input type="checkbox" name="elementos[]" value="<?= $elementoAdminId ?>"<?= isset($elementosPorModuloAdmin[$moduloId][$elementoAdminId]) ? ' checked' : '' ?>>
                                                    <span><?= $escapar($elementoAdmin['nombre']) ?> <code><?= $escapar($elementoAdmin['codigo']) ?></code></span>
                                                </label>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </fieldset>
                                    <button class="boton boton-principal" type="submit">Guardar módulo, tablas y herramientas</button>
                                    </form>
                                </details>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    </div>
                </details>

                <details class="panel-bloque panel-admin-seccion panel-admin-seccion-desplegable panel-admin-colapsable" open>
                    <summary>
                        <span class="panel-admin-seccion-titulo">Acceso de usuarios a módulos</span>
                        <span class="panel-admin-desplegable-icono" aria-hidden="true"></span>
                    </summary>
                    <div class="panel-admin-seccion-contenido">
                    <p>El rol del módulo queda como referencia; los permisos efectivos se configuran en la matriz por tabla. El administrador global conserva acceso completo a la plataforma.</p>
                    <?php foreach ($usuariosAdmin as $usuarioAdmin): ?>
                        <?php $usuarioAdminId = (int) $usuarioAdmin['id']; ?>
                        <details class="panel-admin-usuario panel-admin-usuario-desplegable panel-admin-colapsable">
                            <summary>
                                <span class="panel-admin-usuario-identidad">
                                    <strong><?= $escapar(trim($usuarioAdmin['name'] . ' ' . $usuarioAdmin['surnames'])) ?></strong>
                                    <span><?= $escapar($usuarioAdmin['email']) ?> · <?= $escapar($usuarioAdmin['account_role']) ?><?= (int) $usuarioAdmin['activo'] === 1 ? '' : ' · cuenta inactiva' ?></span>
                                </span>
                                <span class="panel-admin-desplegable-icono" aria-hidden="true"></span>
                            </summary>
                            <form class="panel-admin-usuario-formulario" action="gestionar-autorizaciones.php" method="post">
                            <input type="hidden" name="csrf_token" value="<?= $escapar($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="accion" value="guardar_modulos_usuario">
                            <input type="hidden" name="user_id" value="<?= $usuarioAdminId ?>">
                            <div class="panel-admin-modulos-usuario">
                                <?php foreach ($modulosAdmin as $modulo): ?>
                                    <?php
                                    $moduloId = (int) $modulo['id'];
                                    $asignacion = $modulosPorUsuarioAdmin[$usuarioAdminId][$moduloId] ?? null;
                                    ?>
                                    <div class="panel-admin-asignacion">
                                        <label class="panel-admin-casilla">
                                            <input type="checkbox" name="modulos[<?= $moduloId ?>][activo]" value="1"<?= $asignacion && (int) $asignacion['activo'] === 1 ? ' checked' : '' ?>>
                                            <span><?= $escapar($modulo['nombre']) ?></span>
                                        </label>
                                        <label class="panel-admin-rol">Rol (referencia)
                                            <select name="modulos[<?= $moduloId ?>][rol]">
                                                <?php foreach (['lector' => 'Lector', 'editor' => 'Editor', 'gestor' => 'Gestor'] as $rolCodigo => $rolEtiqueta): ?>
                                                    <option value="<?= $rolCodigo ?>"<?= ($asignacion['rol'] ?? 'lector') === $rolCodigo ? ' selected' : '' ?>><?= $rolEtiqueta ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <button class="boton boton-secundario" type="submit">Guardar accesos</button>
                            </form>
                        </details>
                    <?php endforeach; ?>
                    </div>
                </details>

                <details class="panel-bloque panel-admin-seccion panel-admin-seccion-desplegable panel-admin-colapsable" open>
                    <summary>
                        <span class="panel-admin-seccion-titulo">Permisos por usuario y tabla</span>
                        <span class="panel-admin-desplegable-icono" aria-hidden="true"></span>
                    </summary>
                    <div class="panel-admin-seccion-contenido">
                    <p>Estos permisos son comunes a los módulos donde se use la tabla. Los filtros actuales siguen limitando las filas por usuario y empresa.</p>
                    <div class="panel-admin-permisos-lista">
                        <?php foreach ($usuariosAdmin as $usuarioAdmin): ?>
                            <?php $usuarioAdminId = (int) $usuarioAdmin['id']; ?>
                            <details class="panel-admin-permisos-usuario panel-admin-colapsable">
                                <summary>
                                    <span class="panel-admin-permisos-identidad"><?= $escapar(trim($usuarioAdmin['name'] . ' ' . $usuarioAdmin['surnames'])) ?> <span><?= $escapar($usuarioAdmin['email']) ?></span></span>
                                    <span class="panel-admin-desplegable-icono" aria-hidden="true"></span>
                                </summary>
                                <form action="gestionar-autorizaciones.php" method="post">
                                    <input type="hidden" name="csrf_token" value="<?= $escapar($_SESSION['csrf_token']) ?>">
                                    <input type="hidden" name="accion" value="guardar_permisos_tabla">
                                    <input type="hidden" name="user_id" value="<?= $usuarioAdminId ?>">
                                    <div class="panel-admin-permisos-tabla">
                                        <div class="panel-admin-permisos-cabecera"><span>Tabla</span><span>Leer</span><span>Crear</span><span>Editar</span><span>Eliminar</span></div>
                                        <?php foreach ($tablasAdmin as $tablaAdmin): ?>
                                            <?php
                                            $tablaAdminId = (int) $tablaAdmin['id'];
                                            $permisoAdmin = $permisosPorUsuarioAdmin[$usuarioAdminId][$tablaAdminId] ?? [];
                                            ?>
                                            <div class="panel-admin-permisos-fila">
                                                <span><strong><?= $escapar($tablaAdmin['nombre']) ?></strong><code><?= $escapar($tablaAdmin['codigo']) ?></code></span>
                                                <?php foreach (['puede_leer' => 'Leer', 'puede_crear' => 'Crear', 'puede_editar' => 'Editar', 'puede_eliminar' => 'Eliminar'] as $campoPermiso => $etiquetaPermiso): ?>
                                                    <label aria-label="<?= $etiquetaPermiso ?> <?= $escapar($tablaAdmin['nombre']) ?>">
                                                        <input type="checkbox" name="permisos[<?= $tablaAdminId ?>][<?= $campoPermiso ?>]" value="1"<?= !empty($permisoAdmin[$campoPermiso]) ? ' checked' : '' ?>>
                                                    </label>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <button class="boton boton-principal" type="submit">Guardar permisos de tablas</button>
                                </form>
                            </details>
                        <?php endforeach; ?>
                    </div>
                    </div>
                </details>
            <?php else: ?>
                <?php $mostrarAccionesTabla = $seccion === 'tabla' && ($puedeEditarTabla || $puedeEliminarTabla); ?>
                <?php if ($seccion === 'tabla'): ?>
                    <?php if ($erroresFiltro): ?>
                        <div class="panel-mensaje-error" role="alert">
                            <?php foreach (array_unique($erroresFiltro) as $errorFiltro): ?>
                                <p><?= $escapar($errorFiltro) ?></p>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($definicionesFiltro): ?>
                        <form class="panel-filtros-tabla" action="index.php" method="get">
                            <div class="panel-filtros-tabla-cabecera">
                                <h2>Filtros por campo</h2>
                                <div class="panel-filtros-tabla-acciones">
                                    <label class="panel-tamano-pagina" for="tamano-pagina">Mostrar
                                        <select id="tamano-pagina" name="por_pagina">
                                            <?php foreach ([25, 50, 100] as $opcionTamano): ?>
                                                <option value="<?= $opcionTamano ?>"<?= $tamanoPagina === $opcionTamano ? ' selected' : '' ?>><?= $opcionTamano ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        registros
                                    </label>
                                    <button class="boton boton-secundario boton-alternar-filtros" id="alternar-filtros-tabla" type="button" aria-expanded="false" aria-controls="contenido-filtros-tabla">Mostrar filtros</button>
                                    <button class="boton" type="submit">Aplicar filtros</button>
                                    <a class="boton boton-secundario" href="?seccion=tabla&amp;tabla=<?= rawurlencode($tablaSeleccionada) ?>&amp;por_pagina=<?= $tamanoPagina ?>">Limpiar filtros</a>
                                </div>
                            </div>
                            <input type="hidden" name="seccion" value="tabla">
                            <input type="hidden" name="tabla" value="<?= $escapar($tablaSeleccionada) ?>">
                            <div class="panel-filtros-tabla-contenedor" id="contenido-filtros-tabla" hidden>
                                <table class="panel-filtros-columna-fija">
                                    <colgroup>
                                        <col>
                                        <?php foreach ($definicionesFiltro as $_campoFiltro => $_definicion): ?><col><?php endforeach; ?>
                                    </colgroup>
                                    <thead>
                                        <tr>
                                            <th scope="col" aria-label="Rango"></th>
                                            <?php foreach ($definicionesFiltro as $campoFiltro => $_definicion): ?>
                                                <th scope="col"><?= $escapar($campoFiltro) ?></th>
                                            <?php endforeach; ?>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach (['Desde' => $filtrosDesdeActivos, 'Hasta' => $filtrosHastaActivos] as $etiquetaLimite => $valoresFiltro): ?>
                                            <?php $nombreLimite = strtolower($etiquetaLimite); ?>
                                            <tr>
                                                <th scope="row" class="panel-filtro-etiqueta"><?= $escapar($etiquetaLimite) ?></th>
                                                <?php foreach ($definicionesFiltro as $campoFiltro => $definicionFiltro): ?>
                                                    <?php
                                                    $tipoFiltro = $definicionFiltro['tipo'];
                                                    $valorFiltro = $valoresFiltro[$campoFiltro] ?? '';
                                                    $idFiltro = 'filtro-' . $nombreLimite . '-' . $campoFiltro;
                                                    ?>
                                                    <td>
                                                        <label class="solo-lector" for="<?= $escapar($idFiltro) ?>"><?= $escapar($etiquetaLimite . ' ' . $campoFiltro) ?></label>
                                                        <?php if ($definicionFiltro['opciones']): ?>
                                                            <select id="<?= $escapar($idFiltro) ?>" name="<?= $nombreLimite ?>[<?= $escapar($campoFiltro) ?>]">
                                                                <option value="">Cualquiera</option>
                                                                <?php foreach ($definicionFiltro['opciones'] as $opcionFiltro): ?>
                                                                    <option value="<?= $escapar($opcionFiltro) ?>"<?= $valorFiltro === $opcionFiltro ? ' selected' : '' ?>><?= $escapar($opcionFiltro) ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        <?php else: ?>
                                                            <?php
                                                            if (preg_match('/^(tinyint|smallint|mediumint|int|integer|bigint|decimal|numeric|float|double|real)/i', $tipoFiltro)) {
                                                                $tipoControlFiltro = 'number';
                                                            } elseif (preg_match('/^(datetime|timestamp)/i', $tipoFiltro)) {
                                                                $tipoControlFiltro = 'datetime-local';
                                                                $valorFiltro = str_replace(' ', 'T', $valorFiltro);
                                                            } elseif (preg_match('/^date\b/i', $tipoFiltro)) {
                                                                $tipoControlFiltro = 'date';
                                                            } elseif (preg_match('/^time/i', $tipoFiltro)) {
                                                                $tipoControlFiltro = 'time';
                                                            } else {
                                                                $tipoControlFiltro = 'text';
                                                            }
                                                            ?>
                                                            <input id="<?= $escapar($idFiltro) ?>" type="<?= $tipoControlFiltro ?>" name="<?= $nombreLimite ?>[<?= $escapar($campoFiltro) ?>]" value="<?= $escapar($valorFiltro) ?>"<?= $tipoControlFiltro === 'number' ? (preg_match('/^(tinyint|smallint|mediumint|int|integer|bigint)/i', $tipoFiltro) ? ' step="1"' : ' step="any"') : '' ?>>
                                                        <?php endif; ?>
                                                    </td>
                                                <?php endforeach; ?>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
                <?php $mostrarTabla($titulo, $columnas, $datos, $puedeEditarTabla, $camposClaveTabla, $seccion === 'tabla', $tablaSeleccionada, $puedeEliminarTabla); ?>
                <?php if ($seccion === 'tabla'): ?>
                    <nav class="tabla-paginacion" aria-label="Paginación de la tabla">
                        <?php if ($totalRegistros > 0): ?>
                            <?php
                            $inicioRango = ($paginaActual - 1) * $tamanoPagina + 1;
                            $finRango = min($paginaActual * $tamanoPagina, $totalRegistros);
                            ?>
                            <p>Mostrando <?= number_format($inicioRango, 0, ',', '.') ?>&ndash;<?= number_format($finRango, 0, ',', '.') ?> de <?= number_format($totalRegistros, 0, ',', '.') ?> registros</p>
                        <?php else: ?>
                            <p>No hay registros para mostrar.</p>
                        <?php endif; ?>
                        <?php if ($totalPaginas > 1): ?>
                            <div class="tabla-paginacion-controles">
                                <?php if ($paginaActual > 1): ?>
                                    <a href="<?= $escapar($enlacePagina($paginaActual - 1)) ?>">‹ Anterior</a>
                                <?php endif; ?>

                                <?php
                                $numPaginasVisibles = 5;
                                $inicioPaginas = max(
                                    1,
                                    min(
                                        $paginaActual - (int) floor($numPaginasVisibles / 2),
                                        $totalPaginas - $numPaginasVisibles + 1
                                    )
                                );
                                $finPaginas = min($totalPaginas, $inicioPaginas + $numPaginasVisibles - 1);

                                if ($inicioPaginas > 1) {
                                    echo '<a href="' . $escapar($enlacePagina(1)) . '">1</a>';
                                    if ($inicioPaginas > 2) {
                                        echo '<span aria-hidden="true">…</span>';
                                    }
                                }

                                for ($i = $inicioPaginas; $i <= $finPaginas; $i++): ?>
                                    <?php if ($i === $paginaActual): ?>
                                        <span class="current-page" aria-current="page"><?= $i ?></span>
                                    <?php else: ?>
                                        <a href="<?= $escapar($enlacePagina($i)) ?>"><?= $i ?></a>
                                    <?php endif; ?>
                                <?php endfor; ?>

                                <?php
                                if ($finPaginas < $totalPaginas) {
                                    if ($finPaginas < $totalPaginas - 1) {
                                        echo '<span aria-hidden="true">…</span>';
                                    }
                                    echo '<a href="' . $escapar($enlacePagina($totalPaginas)) . '">' . $totalPaginas . '</a>';
                                }
                                ?>

                                <?php if ($paginaActual < $totalPaginas): ?>
                                    <a href="<?= $escapar($enlacePagina($paginaActual + 1)) ?>">Siguiente ›</a>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </main>
    </div>
    <?php if ($seccion === 'tabla' && $puedeEditarTabla && $columnasEdicion): ?>
        <p class="panel-estado-edicion" id="estado-edicion" role="status" hidden></p>
        <dialog class="panel-modal-edicion" id="modal-editar-registro" aria-labelledby="titulo-modal-edicion">
            <form id="formulario-editar-registro" action="editar.php" method="post">
                <div class="panel-modal-cabecera">
                    <div>
                        <p class="panel-modal-eyebrow">Edición de registro</p>
                        <h2 id="titulo-modal-edicion">Editar <?= $escapar($tablaSeleccionada) ?></h2>
                    </div>
                    <nav class="panel-modal-navegacion" aria-label="Navegar por los registros de la tabla">
                        <button class="panel-modal-nav-boton" id="registro-anterior" type="button" aria-label="Registro anterior">↑ Anterior</button>
                        <span id="contador-registro" aria-live="polite"></span>
                        <button class="panel-modal-nav-boton" id="registro-siguiente" type="button" aria-label="Registro siguiente">↓ Siguiente</button>
                    </nav>
                    <button class="panel-modal-cerrar" type="button" data-cerrar-modal aria-label="Cerrar ventana">&times;</button>
                </div>
                <input type="hidden" name="csrf_token" value="<?= $escapar($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="tabla" value="<?= $escapar($tablaSeleccionada) ?>">
                <input type="hidden" name="clave" id="clave-registro">
                <div class="panel-modal-campos" id="campos-edicion-registro"></div>
                <p class="panel-mensaje-error" id="error-edicion-registro" role="alert" hidden></p>
                <div class="panel-modal-acciones">
                    <button class="boton boton-secundario" type="button" data-cerrar-modal>Cancelar</button>
                    <button class="boton" id="guardar-registro" type="submit">Guardar cambios</button>
                </div>
            </form>
        </dialog>
    <?php endif; ?>
    <script>
        const panelMenuToggle = document.getElementById('panel-menu-toggle');
        const empresaSelect = document.getElementById('empresa_id');

        if (empresaSelect) {
            empresaSelect.addEventListener('change', () => empresaSelect.form.submit());
        }

        if (panelMenuToggle) {
            const menuMovil = window.matchMedia('(max-width: 700px)');
            const sincronizarBotonMenu = () => {
                const contraido = document.body.classList.contains('panel-menu-colapsado');
                panelMenuToggle.setAttribute('aria-expanded', String(!contraido));
                panelMenuToggle.setAttribute(
                    'aria-label',
                    contraido ? 'Expandir menú' : 'Contraer menú'
                );
            };

            panelMenuToggle.hidden = false;
            if (menuMovil.matches) {
                document.body.classList.add('panel-menu-colapsado');
            }
            sincronizarBotonMenu();
            panelMenuToggle.addEventListener('click', () => {
                document.body.classList.toggle('panel-menu-colapsado');
                sincronizarBotonMenu();
            });
        }

        const filtrosTablaScroll = document.querySelector('.panel-filtros-tabla-contenedor');
        const datosTablaScroll = document.querySelector('.tabla-panel-contenedor');
        const tamanoPaginaSelect = document.getElementById('tamano-pagina');
        if (tamanoPaginaSelect) {
            tamanoPaginaSelect.addEventListener('change', () => tamanoPaginaSelect.form.requestSubmit());
        }

        const alternarFiltrosTabla = document.getElementById('alternar-filtros-tabla');
        if (alternarFiltrosTabla && filtrosTablaScroll) {
            alternarFiltrosTabla.addEventListener('click', () => {
                const mostrar = filtrosTablaScroll.hidden;
                filtrosTablaScroll.hidden = !mostrar;
                alternarFiltrosTabla.setAttribute('aria-expanded', String(mostrar));
                alternarFiltrosTabla.textContent = mostrar ? 'Ocultar filtros' : 'Mostrar filtros';
            });
        }

        if (filtrosTablaScroll && datosTablaScroll) {
            const tablaFiltros = filtrosTablaScroll.querySelector('table');
            const tablaDatos = datosTablaScroll.querySelector('table');
            const alinearAnchosColumnas = () => {
                if (!tablaFiltros || !tablaDatos) return;
                const columnasFiltro = Array.from(tablaFiltros.querySelectorAll('colgroup col'));
                const columnasDatos = Array.from(tablaDatos.querySelectorAll('colgroup col'));
                const encabezadosDatos = Array.from(tablaDatos.querySelectorAll('thead tr:first-child th'));
                if (!columnasDatos.length || columnasDatos.length !== columnasFiltro.length || encabezadosDatos.length !== columnasDatos.length) return;

                columnasDatos.forEach((columna) => { columna.style.width = ''; });
                columnasFiltro.forEach((columna) => { columna.style.width = ''; });
                tablaDatos.style.width = '';
                tablaFiltros.style.width = '';

                const anchos = encabezadosDatos.map((celda) => Math.ceil(celda.getBoundingClientRect().width));
                anchos.forEach((ancho, indice) => {
                    const anchoCss = `${ancho}px`;
                    columnasDatos[indice].style.width = anchoCss;
                    columnasFiltro[indice].style.width = anchoCss;
                });
                tablaDatos.style.width = `${anchos.reduce((total, ancho) => total + ancho, 0)}px`;
                tablaFiltros.style.width = tablaDatos.style.width;
            };

            requestAnimationFrame(alinearAnchosColumnas);
            if ('ResizeObserver' in window) {
                new ResizeObserver(alinearAnchosColumnas).observe(datosTablaScroll);
            } else {
                window.addEventListener('resize', alinearAnchosColumnas);
            }

            let destinoScrollSincronizado = null;
            const sincronizarScroll = (origen, destino) => {
                if (destinoScrollSincronizado === origen) {
                    destinoScrollSincronizado = null;
                    return;
                }
                if (destino.scrollLeft === origen.scrollLeft) return;
                destinoScrollSincronizado = destino;
                destino.scrollLeft = origen.scrollLeft;
            };
            filtrosTablaScroll.addEventListener('scroll', () => sincronizarScroll(filtrosTablaScroll, datosTablaScroll));
            datosTablaScroll.addEventListener('scroll', () => sincronizarScroll(datosTablaScroll, filtrosTablaScroll));
        }
    </script>
    <?php if ($seccion === 'tabla' && $puedeEditarTabla && $columnasEdicion): ?>
        <script>
            const modalEdicion = document.getElementById('modal-editar-registro');
            const formularioEdicion = document.getElementById('formulario-editar-registro');
            const camposEdicion = document.getElementById('campos-edicion-registro');
            const claveRegistro = document.getElementById('clave-registro');
            const errorEdicion = document.getElementById('error-edicion-registro');
            const estadoEdicion = document.getElementById('estado-edicion');
            const botonGuardar = document.getElementById('guardar-registro');
            const metadatosEdicion = <?= json_encode($columnasEdicion, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
            const camposClaveEdicion = <?= json_encode($camposClaveTabla, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
            const botonesRegistros = Array.from(document.querySelectorAll('.boton-editar-registro'));
            const botonRegistroAnterior = document.getElementById('registro-anterior');
            const botonRegistroSiguiente = document.getElementById('registro-siguiente');
            const contadorRegistro = document.getElementById('contador-registro');
            let filaEditada = null;
            let indiceRegistroActual = -1;
            let edicionModificada = false;
            let guardandoEdicion = false;

            const crearCampoClave = (campo, registro) => {
                const grupo = document.createElement('div');
                grupo.className = 'panel-modal-campo panel-modal-campo-clave';
                const etiqueta = document.createElement('label');
                const id = 'clave-visible-' + campo;
                etiqueta.htmlFor = id;
                etiqueta.textContent = campo + ' (solo lectura)';
                const control = document.createElement('input');
                control.type = 'text';
                control.id = id;
                control.value = registro[campo] == null ? '' : String(registro[campo]);
                control.readOnly = true;
                control.tabIndex = -1;
                grupo.append(etiqueta, control);
                return grupo;
            };

            const crearCampoEdicion = (columna, registro) => {
                const grupo = document.createElement('div');
                grupo.className = 'panel-modal-campo';
                const etiqueta = document.createElement('label');
                const id = 'editar-' + columna.nombre;
                etiqueta.htmlFor = id;
                etiqueta.textContent = columna.etiqueta || columna.nombre;

                const tipo = columna.tipo.toLowerCase();
                const valorActual = registro[columna.nombre] == null ? '' : String(registro[columna.nombre]);
                let control;

                if (columna.selector || columna.opciones.length || tipo.startsWith('enum(') || /^tinyint\(1\)/.test(tipo)) {
                    control = document.createElement('select');
                    control.name = 'valores[' + columna.nombre + ']';
                    control.id = id;
                    if (columna.nullable) {
                        const vacio = document.createElement('option');
                        vacio.value = '';
                        vacio.textContent = columna.etiquetaVacia || 'Sin valor';
                        control.append(vacio);
                    }
                    const opciones = columna.selector
                        ? columna.opciones.map(opcion => Array.isArray(opcion)
                            ? opcion
                            : (opcion && typeof opcion === 'object'
                                ? [opcion.valor, opcion.texto, opcion.empresa_id]
                                : [opcion, opcion]))
                        : (columna.opciones.length
                        ? columna.opciones.map(opcion => Array.isArray(opcion)
                            ? opcion
                            : (opcion && typeof opcion === 'object'
                                ? [opcion.valor, opcion.texto, opcion.empresa_id]
                                : [opcion, opcion]))
                        : [['1', 'Sí'], ['0', 'No']]);
                    opciones.forEach(([valor, texto, empresaOpcion]) => {
                        if (empresaOpcion && String(empresaOpcion) !== String(registro.empresa_id)) return;
                        const opcion = document.createElement('option');
                        opcion.value = valor;
                        opcion.textContent = texto;
                        control.append(opcion);
                    });
                    control.value = valorActual;
                } else if (/^(tinytext|text|mediumtext|longtext)/.test(tipo)
                    || ['description', 'mensaje'].includes(columna.nombre)) {
                    control = document.createElement('textarea');
                    control.rows = 2;
                    control.value = valorActual;
                } else {
                    control = document.createElement('input');
                    if (/^(tinyint|smallint|mediumint|int|integer|bigint)/.test(tipo)) {
                        control.type = 'number';
                        control.step = '1';
                    } else if (/^(decimal|numeric|float|double|real)/.test(tipo)) {
                        control.type = 'number';
                        control.step = 'any';
                    } else if (tipo.startsWith('datetime')) {
                        control.type = 'datetime-local';
                        control.value = valorActual.replace(' ', 'T').slice(0, 16);
                    } else if (tipo.startsWith('date')) {
                        control.type = 'date';
                        control.value = valorActual.slice(0, 10);
                    } else if (tipo.startsWith('time')) {
                        control.type = 'time';
                        control.value = valorActual.slice(0, 5);
                    } else {
                        control.type = columna.nombre.toLowerCase().includes('email') ? 'email' : 'text';
                        control.value = valorActual;
                    }
                }

                control.name = 'valores[' + columna.nombre + ']';
                control.id = id;
                control.required = !columna.nullable;
                grupo.append(etiqueta, control);
                return grupo;
            };

            const actualizarNavegacion = () => {
                botonRegistroAnterior.disabled = indiceRegistroActual <= 0;
                botonRegistroSiguiente.disabled = indiceRegistroActual >= botonesRegistros.length - 1;
                contadorRegistro.textContent = (indiceRegistroActual + 1) + ' de ' + botonesRegistros.length;
            };

            const abrirRegistro = boton => {
                indiceRegistroActual = botonesRegistros.indexOf(boton);
                filaEditada = boton.closest('tr');
                const registro = JSON.parse(boton.dataset.registro);
                claveRegistro.value = boton.dataset.clave;
                camposEdicion.replaceChildren(
                    ...camposClaveEdicion.map(campo => crearCampoClave(campo, registro)),
                    ...metadatosEdicion.map(columna => crearCampoEdicion(columna, registro))
                );
                errorEdicion.hidden = true;
                estadoEdicion.hidden = true;
                edicionModificada = false;
                actualizarNavegacion();
                if (!modalEdicion.open) modalEdicion.showModal();
                camposEdicion.querySelector('input:not([readonly]), select, textarea')?.focus();
            };

            botonesRegistros.forEach(boton => boton.addEventListener('click', () => abrirRegistro(boton)));

            const navegarRegistro = desplazamiento => {
                if (guardandoEdicion) return;
                if (edicionModificada && !window.confirm('Hay cambios sin guardar. ¿Quieres descartarlos y abrir otro registro?')) {
                    return;
                }
                const siguiente = botonesRegistros[indiceRegistroActual + desplazamiento];
                if (siguiente) abrirRegistro(siguiente);
            };

            botonRegistroAnterior.addEventListener('click', () => navegarRegistro(-1));
            botonRegistroSiguiente.addEventListener('click', () => navegarRegistro(1));
            formularioEdicion.addEventListener('input', () => { edicionModificada = true; });
            formularioEdicion.addEventListener('change', () => { edicionModificada = true; });

            document.querySelectorAll('[data-cerrar-modal]').forEach(boton => {
                boton.addEventListener('click', () => {
                    if (!guardandoEdicion && (!edicionModificada || window.confirm('Hay cambios sin guardar. ¿Quieres cerrar y descartarlos?'))) {
                        edicionModificada = false;
                        modalEdicion.close();
                    }
                });
            });

            modalEdicion.addEventListener('click', event => {
                if (event.target === modalEdicion && !guardandoEdicion && (!edicionModificada || window.confirm('Hay cambios sin guardar. ¿Quieres cerrar y descartarlos?'))) {
                    edicionModificada = false;
                    modalEdicion.close();
                }
            });

            modalEdicion.addEventListener('cancel', event => {
                if (guardandoEdicion || (edicionModificada && !window.confirm('Hay cambios sin guardar. ¿Quieres cerrar y descartarlos?'))) {
                    event.preventDefault();
                } else {
                    edicionModificada = false;
                }
            });

            formularioEdicion.addEventListener('submit', async event => {
                event.preventDefault();
                errorEdicion.hidden = true;
                botonGuardar.disabled = true;
                guardandoEdicion = true;
                botonGuardar.textContent = 'Guardando…';

                try {
                    const respuesta = await fetch(formularioEdicion.action, {
                        method: 'POST',
                        headers: { 'Accept': 'application/json' },
                        body: new FormData(formularioEdicion)
                    });
                    const resultado = await respuesta.json();
                    if (!respuesta.ok || !resultado.success) {
                        throw new Error(resultado.message || 'No se pudieron guardar los cambios.');
                    }

                    const registro = resultado.registro;
                    filaEditada.querySelectorAll('[data-campo]').forEach(celda => {
                        const valor = registro[celda.dataset.campoValor || celda.dataset.campo];
                        if (valor !== undefined) {
                            celda.textContent = ['activo', 'activa'].includes(celda.dataset.campo)
                                ? (Number(valor) === 1 ? 'Sí' : 'No')
                                : (valor ?? '');
                        }
                    });
                    const botonFila = filaEditada.querySelector('.boton-editar-registro');
                    botonFila.dataset.registro = JSON.stringify(registro);
                    modalEdicion.close();
                    edicionModificada = false;
                    estadoEdicion.textContent = resultado.message;
                    estadoEdicion.hidden = false;
                } catch (error) {
                    errorEdicion.textContent = error instanceof Error
                        ? error.message
                        : 'No se pudieron guardar los cambios.';
                    errorEdicion.hidden = false;
                } finally {
                    guardandoEdicion = false;
                    botonGuardar.disabled = false;
                    botonGuardar.textContent = 'Guardar cambios';
                }
            });
        </script>
    <?php endif; ?>
</body>
</html>
