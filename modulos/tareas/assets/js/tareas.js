document.addEventListener('DOMContentLoaded', () => {
    const scrollProyectos = document.querySelector('.tareas-proyectos-tabla-scroll');
    if (scrollProyectos) {
        const fijarColumnaProyecto = () => {
            scrollProyectos.style.setProperty('--desplazamiento-columna-proyecto', `${scrollProyectos.scrollLeft}px`);
        };
        scrollProyectos.addEventListener('scroll', fijarColumnaProyecto, { passive: true });
        fijarColumnaProyecto();
    }

    const filtrosProyectos = document.querySelector('[data-filtros-proyectos]');
    const arbolProyectos = document.querySelector('.tareas-proyectos-arbol');
    if (filtrosProyectos && arbolProyectos) {
        const buscar = filtrosProyectos.querySelector('[data-filtro-buscar]');
        const empresa = filtrosProyectos.querySelector('[data-filtro-empresa]');
        const departamento = filtrosProyectos.querySelector('[data-filtro-departamento]');
        const estado = filtrosProyectos.querySelector('[data-filtro-estado]');
        const prioridad = filtrosProyectos.querySelector('[data-filtro-prioridad]');
        const responsable = filtrosProyectos.querySelector('[data-filtro-responsable]');
        const soloAlertas = filtrosProyectos.querySelector('[data-filtro-retrasados]');
        const normalizar = (valor) => (valor || '').toString().normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
        const coincide = (fila) => {
            const texto = normalizar(fila.dataset.filtroTexto);
            const estadoFila = normalizar(fila.dataset.filtroEstado).replaceAll(' ', '-');
            const estadoElegido = normalizar(estado?.value).replaceAll(' ', '-');
            const responsableFila = fila.dataset.filtroResponsable || '0';
            const estadoOk = !estadoElegido || estadoFila === estadoElegido || (estadoElegido === 'completado' && estadoFila === 'hecho');
            return (!buscar?.value || texto.includes(normalizar(buscar.value)))
                && estadoOk
                && (!prioridad?.value || fila.dataset.filtroPrioridad === prioridad.value)
                && (!responsable?.value || responsableFila === responsable.value)
                && (!empresa?.value || fila.dataset.filtroEmpresa === empresa.value)
                && (!departamento?.value || fila.dataset.filtroDepartamento === departamento.value)
                && (!soloAlertas?.checked || fila.dataset.filtroAlerta === '1');
        };
        const aplicarFiltros = () => {
            const filtrosActivos = Boolean(buscar?.value || empresa?.value || departamento?.value || estado?.value || prioridad?.value || responsable?.value || soloAlertas?.checked);
            const evaluarProyecto = (proyecto) => {
                let hayCoincidencia = coincide(proyecto);
                const contenido = proyecto.querySelector(':scope > .tareas-proyecto-contenido');
                if (contenido) {
                    Array.from(contenido.children).forEach((fila) => {
                        if (fila.matches('[data-filtro-tarea]')) {
                            fila.hidden = !coincide(fila);
                            hayCoincidencia = hayCoincidencia || !fila.hidden;
                            if (!fila.hidden && filtrosActivos) proyecto.open = true;
                        } else if (fila.classList.contains('tareas-proyectos-hijos')) {
                            Array.from(fila.children).forEach((hijo) => {
                                if (!hijo.matches('[data-filtro-proyecto]')) return;
                                const coincideRama = evaluarProyecto(hijo);
                                hayCoincidencia = hayCoincidencia || coincideRama;
                                if (coincideRama && filtrosActivos) proyecto.open = true;
                            });
                        }
                    });
                }
                proyecto.hidden = !hayCoincidencia;
                return hayCoincidencia;
            };
            Array.from(arbolProyectos.children).forEach((proyecto) => {
                if (proyecto.matches('[data-filtro-proyecto]')) evaluarProyecto(proyecto);
            });
            const visibles = arbolProyectos.querySelectorAll('[data-filtro-tarea]:not([hidden]), [data-filtro-proyecto]:not([hidden])').length;
            const sinResultados = document.querySelector('[data-proyectos-sin-resultados]');
            if (sinResultados) sinResultados.hidden = visibles > 0;
        };
        [buscar, empresa, departamento, estado, prioridad, responsable, soloAlertas].forEach((control) => {
            control?.addEventListener(control === buscar ? 'input' : 'change', aplicarFiltros);
        });
        filtrosProyectos.addEventListener('reset', () => window.setTimeout(aplicarFiltros, 0));
    }

    document.querySelector('[data-cambiar-ventana]')?.addEventListener('change', (event) => {
        const selector = event.currentTarget;
        const url = new URL(window.location.href);
        url.searchParams.set('vista', 'proyectos');
        url.searchParams.set('gantt_inicio', selector.dataset.inicioCronograma || new Date().getFullYear() + '-01');
        url.searchParams.set('gantt_meses', selector.value);
        window.location.assign(url.toString());
    });

    document.querySelector('[data-proyectos-cabecera-controles]')?.addEventListener('click', (event) => {
        event.stopPropagation();
        if (event.target.closest('button')) event.preventDefault();
    });

    const cerrarMenusAcciones = (excepto = null) => {
        document.querySelectorAll('[data-menu-acciones-panel]').forEach((panel) => {
            if (panel === excepto) return;
            panel.hidden = true;
            const boton = panel.parentElement?.querySelector('[data-menu-acciones]');
            boton?.setAttribute('aria-expanded', 'false');
            boton?.parentElement?.classList.remove('tareas-acciones-menu-arriba');
        });
    };
    document.querySelectorAll('[data-menu-acciones]').forEach((boton) => {
        boton.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            const panel = boton.parentElement?.querySelector('[data-menu-acciones-panel]');
            if (!panel) return;
            const abrir = panel.hidden;
            cerrarMenusAcciones(panel);
            panel.hidden = !abrir;
            boton.setAttribute('aria-expanded', String(abrir));
            if (abrir && boton.getBoundingClientRect().bottom + 150 > window.innerHeight) boton.parentElement?.classList.add('tareas-acciones-menu-arriba');
            else boton.parentElement?.classList.remove('tareas-acciones-menu-arriba');
        });
    });
    document.addEventListener('click', (event) => {
        if (!event.target.closest('.tareas-proyectos-acciones-celda')) cerrarMenusAcciones();
    });
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape') cerrarMenusAcciones(); });

    const modalProyecto = document.querySelector('[data-modal-proyecto]');
    const formularioProyecto = modalProyecto?.querySelector('[data-form-editar-proyecto]');
    const cerrarModalProyecto = () => { if (modalProyecto?.open) modalProyecto.close(); };
    document.querySelectorAll('[data-editar-proyecto]').forEach((boton) => {
        boton.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            const menu = boton.closest('[data-menu-acciones-panel]');
            if (menu) {
                menu.hidden = true;
                const botonMenu = menu.parentElement?.querySelector('[data-menu-acciones]');
                botonMenu?.setAttribute('aria-expanded', 'false');
                botonMenu?.parentElement?.classList.remove('tareas-acciones-menu-arriba');
            }
            if (!modalProyecto || !formularioProyecto) return;
            const datos = boton.dataset;
            const poner = (nombre, valor) => { const campo = formularioProyecto.elements.namedItem(nombre); if (campo) campo.value = valor ?? ''; };
            poner('project_id', datos.id);
            poner('title', datos.title);
            poner('description', datos.description);
            poner('objective', datos.objective);
            poner('color', datos.color);
            poner('project_priority', datos.priority || 'medium');
            poner('target_cost', datos.cost);
            poner('target_price', datos.price);
            poner('currency', datos.currency || 'EUR');
            poner('start_at', datos.start);
            poner('due_at', datos.due);
            const codigo = modalProyecto.querySelector('[data-modal-proyecto-codigo]');
            if (codigo) codigo.textContent = datos.code || '';
            ['departamento_id', 'responsible_user_id'].forEach((nombre) => {
                const selector = formularioProyecto.elements.namedItem(nombre);
                if (!selector) return;
                Array.from(selector.options).forEach((opcion) => {
                    const empresaOpcion = opcion.dataset.empresaId;
                    opcion.hidden = Boolean(empresaOpcion && empresaOpcion !== datos.company);
                    opcion.disabled = opcion.hidden;
                });
                selector.value = datos[nombre === 'departamento_id' ? 'department' : 'responsible'] || '';
            });
            modalProyecto.showModal();
        });
    });
    modalProyecto?.querySelectorAll('[data-cerrar-modal-proyecto]').forEach((boton) => boton.addEventListener('click', cerrarModalProyecto));
    modalProyecto?.addEventListener('click', (event) => { if (event.target === modalProyecto) cerrarModalProyecto(); });

    const formAnadirContenido = document.querySelector('[data-proyecto-anadir-contenido]');
    if (formAnadirContenido) {
        const proyectoDestino = formAnadirContenido.querySelector('[data-proyecto-destino]');
        const tipoContenido = formAnadirContenido.querySelector('[data-proyecto-contenido-tipo]');
        const botonAnadir = formAnadirContenido.querySelector('[data-proyecto-submit]');
        const selectorPizarra = formAnadirContenido.querySelector('[data-proyecto-pizarra]');
        const selectorLista = formAnadirContenido.querySelector('[data-proyecto-lista]');
        const filtrarOpciones = (selector, atributo, valor, mostrarTodasSinValor = true) => {
            if (!selector) return;
            let seleccionActualValida = true;
            Array.from(selector.options).forEach((opcion) => {
                const valorOpcion = opcion.dataset[atributo];
                if (!valorOpcion) return;
                const coincide = valor ? valorOpcion === valor : mostrarTodasSinValor;
                opcion.hidden = !coincide;
                opcion.disabled = !coincide;
                if (opcion.selected && !coincide) seleccionActualValida = false;
            });
            if (!seleccionActualValida) selector.value = '';
        };
        const actualizarContenido = () => {
            const opcionProyecto = proyectoDestino?.selectedOptions[0];
            const empresaId = opcionProyecto?.dataset.empresaId || '';
            filtrarOpciones(formAnadirContenido.querySelector('select[name="task_id"]'), 'empresaId', empresaId);
            filtrarOpciones(selectorPizarra, 'empresaId', empresaId);
            ['assigned_user_id', 'responsible_user_id', 'departamento_id'].forEach((nombre) => {
                filtrarOpciones(formAnadirContenido.querySelector(`select[name="${nombre}"]`), 'empresaId', empresaId);
            });
            filtrarOpciones(selectorLista, 'boardId', selectorPizarra?.value || '', false);
        };
        const actualizarPanelContenido = () => {
            formAnadirContenido.querySelectorAll('[data-contenido-panel]').forEach((panel) => {
                const activo = panel.dataset.contenidoPanel === tipoContenido?.value;
                panel.hidden = !activo;
                panel.disabled = !activo;
            });
            if (botonAnadir) {
                botonAnadir.textContent = tipoContenido?.value === 'tarea_existente'
                    ? 'Añadir al proyecto'
                    : 'Crear y añadir al proyecto';
            }
        };
        proyectoDestino?.addEventListener('change', actualizarContenido);
        selectorPizarra?.addEventListener('change', () => filtrarOpciones(selectorLista, 'boardId', selectorPizarra.value, false));
        tipoContenido?.addEventListener('change', actualizarPanelContenido);
        actualizarContenido();
        actualizarPanelContenido();
    }

    document.querySelectorAll('[data-proyectos-expandir]').forEach((button) => {
        button.addEventListener('click', () => {
            document.querySelectorAll('.tareas-proyectos-arbol .tareas-proyecto-nodo').forEach((proyecto) => {
                proyecto.open = true;
            });
        });
    });

    document.querySelectorAll('[data-proyectos-plegar]').forEach((button) => {
        button.addEventListener('click', () => {
            document.querySelectorAll('.tareas-proyectos-arbol .tareas-proyecto-nodo').forEach((proyecto) => {
                proyecto.open = false;
            });
        });
    });

    document.querySelectorAll('[data-eliminar-plan]').forEach((button) => {
        button.addEventListener('click', (event) => {
            if (!window.confirm('¿Eliminar este plan anual? Las tareas ya generadas se conservarán.')) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll('[data-desactivar-proyecto]').forEach((button) => {
        button.addEventListener('click', (event) => {
            event.stopPropagation();
            const confirmar = window.confirm('Se desactivará este proyecto y todos sus proyectos hijos. Las tareas exclusivas se archivarán de sus pizarras. Las tareas compartidas con otros proyectos se conservarán activas. ¿Quieres continuar?');
            if (!confirmar) event.preventDefault();
        });
    });

    document.querySelectorAll('[data-estado-proyecto]').forEach((button) => {
        button.addEventListener('click', (event) => {
            event.stopPropagation();
            const formulario = button.closest('form');
            const reabrir = formulario?.querySelector('input[name="accion"]')?.value === 'reabrir_proyecto';
            const mensaje = reabrir
                ? 'Se reabrirá el proyecto y se conservará el historial. ¿Continuar?'
                : 'Solo se terminará si todas las tareas activas del proyecto y sus hijos están hechas. El proyecto seguirá visible. ¿Continuar?';
            if (!window.confirm(mensaje)) event.preventDefault();
        });
    });

    document.querySelectorAll('[data-archivar-tarea-proyecto]').forEach((button) => {
        button.addEventListener('click', (event) => {
            const confirmar = window.confirm('La tarea se archivará y dejará de aparecer en las pizarras activas. Permanecerá visible como archivada en los proyectos activos. ¿Quieres continuar?');
            if (!confirmar) event.preventDefault();
        });
    });

    document.querySelectorAll('[data-desvincular-tarea-proyecto]').forEach((button) => {
        button.addEventListener('click', (event) => {
            const confirmar = window.confirm('La tarea dejará de estar vinculada a este proyecto, pero seguirá existiendo en su pizarra y en otros proyectos. ¿Quieres continuar?');
            if (!confirmar) event.preventDefault();
        });
    });
    const menuToggle = document.getElementById('panel-menu-toggle');
    const header = document.querySelector('.panel-cabecera');

    if (header) {
        const updateHeaderHeight = () => {
            document.documentElement.style.setProperty(
                '--panel-cabecera-altura',
                `${header.getBoundingClientRect().height}px`
            );
        };

        updateHeaderHeight();
        if ('ResizeObserver' in window) {
            new ResizeObserver(updateHeaderHeight).observe(header);
        } else {
            window.addEventListener('resize', updateHeaderHeight);
        }
    }

    if (menuToggle) {
        const mobileMenu = window.matchMedia('(max-width: 700px)');
        const updateToggleState = () => {
            const collapsed = document.body.classList.contains('panel-menu-colapsado');
            menuToggle.setAttribute('aria-expanded', String(!collapsed));
            menuToggle.setAttribute('aria-label', collapsed ? 'Expandir menú' : 'Contraer menú');
        };

        menuToggle.hidden = false;
        if (mobileMenu.matches) {
            document.body.classList.add('panel-menu-colapsado');
        }
        updateToggleState();
        menuToggle.addEventListener('click', () => {
            document.body.classList.toggle('panel-menu-colapsado');
            updateToggleState();
        });
    }

    document.querySelectorAll('.tareas-aviso').forEach((notice) => {
        window.setTimeout(() => {
            notice.classList.add('tareas-aviso-oculto');
            window.setTimeout(() => notice.remove(), 300);
        }, 3000);
    });

    const tableroTareas = document.querySelector('.tareas-tablero');
    const agendaTareas = document.querySelector('.tareas-agenda');
    document.querySelectorAll('[data-task-view]').forEach((link) => {
        link.addEventListener('click', (event) => {
            if (!tableroTareas || !agendaTareas) return;
            const empresaDestino = new URL(link.href).searchParams.get('contexto_empresa_id');
            const selectorEmpresa = document.querySelector('#empresa_id');
            if (empresaDestino && selectorEmpresa && selectorEmpresa.value !== empresaDestino) return;
            event.preventDefault();
            const vista = link.dataset.taskView;
            document.querySelectorAll('[data-task-view-panel]').forEach((panel) => {
                panel.hidden = panel.dataset.taskViewPanel !== vista;
            });
            document.querySelectorAll('[data-task-view]').forEach((enlaceVista) => {
                if (enlaceVista.dataset.taskView === vista) enlaceVista.setAttribute('aria-current', 'page');
                else enlaceVista.removeAttribute('aria-current');
            });
            window.history.replaceState({}, '', link.href);
        });
    });

    document.querySelectorAll('[data-agenda-tarea]').forEach((enlaceTarea) => {
        enlaceTarea.addEventListener('click', () => {
            const tareaId = enlaceTarea.dataset.agendaTarea;
            const tarjeta = document.querySelector(`.tareas-card[data-task-id="${tareaId}"]`);
            if (!tarjeta) return;
            const botonEditar = tarjeta.querySelector('.tareas-editar-abrir');
            if (botonEditar) {
                botonEditar.click();
                return;
            }
            const botonPizarra = document.querySelector('[data-task-view="pizarra"]');
            if (botonPizarra && tableroTareas?.hidden) botonPizarra.click();
            window.setTimeout(() => tarjeta.scrollIntoView({ behavior: 'smooth', block: 'center' }), 40);
        });
    });

    document.querySelectorAll('[data-agenda-focus]').forEach((enlaceTarea) => {
        enlaceTarea.addEventListener('click', () => {
            const tareaId = enlaceTarea.dataset.agendaFocus;
            const tarjeta = document.querySelector(`.tareas-card[data-task-id="${tareaId}"]`);
            const botonPizarra = document.querySelector('[data-task-view="pizarra"]');
            if (!tarjeta) return;
            if (botonPizarra && tableroTareas?.hidden) botonPizarra.click();
            window.setTimeout(() => tarjeta.scrollIntoView({ behavior: 'smooth', block: 'center' }), 40);
        });
    });

    document.querySelectorAll('.tareas-columna').forEach((column) => {
        const cards = Array.from(column.querySelectorAll(':scope > .tareas-card'));
        cards.sort((cardA, cardB) => {
            const overdueA = Number(cardA.querySelector('.tareas-card-datos')?.dataset.daysOverdue || 0);
            const overdueB = Number(cardB.querySelector('.tareas-card-datos')?.dataset.daysOverdue || 0);
            return Number(overdueB > 0) - Number(overdueA > 0);
        });
        cards.forEach((card) => {
            const taskId = card.querySelector('.tareas-card-datos')?.dataset.taskId;
            if (taskId) card.dataset.taskId = taskId;
            column.append(card);
        });
    });

    document.querySelectorAll('.tareas-pizarras-atajos a').forEach((link) => {
        link.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            window.location.assign(link.href);
        });
    });

    document.querySelectorAll('[data-tareas-crear-toggle]').forEach((button) => {
        const form = document.getElementById(button.dataset.tareasCrearToggle);
        if (!form) return;
        const priorityLabel = document.createElement('label');
        priorityLabel.className = 'tareas-form-prioridad';
        priorityLabel.textContent = 'Prioridad';
        const prioritySelect = document.createElement('select');
        prioritySelect.name = 'priority';
        [['low', 'Baja'], ['medium', 'Media'], ['high', 'Alta']].forEach(([value, label]) => {
            const option = document.createElement('option');
            option.value = value;
            option.textContent = label;
            option.selected = value === 'medium';
            prioritySelect.append(option);
        });
        priorityLabel.append(prioritySelect);
        const createButton = form.querySelector('button[type="submit"]');
        if (createButton) form.insertBefore(priorityLabel, createButton);
        button.addEventListener('click', () => {
            const abrir = form.hidden;
            form.hidden = !abrir;
            button.setAttribute('aria-expanded', String(abrir));
            if (abrir) form.querySelector('input[name="title"]')?.focus();
        });
    });

    document.querySelectorAll('.tareas-card').forEach((card, index) => {
        const editor = card.querySelector(':scope > .tareas-editar');
        const editorSummary = editor?.querySelector(':scope > summary');
        if (!editor || !editorSummary) return;
        const cardData = card.querySelector(':scope > .tareas-card-datos');
        if (!cardData) return;
        const taskId = cardData.dataset.taskId;
        const boardId = cardData.dataset.boardId;
        card.dataset.taskId = taskId;
        const csrfToken = document.querySelector('input[name="csrf_token"]')?.value || '';
        const priorityColors = {
            low: cardData.dataset.priorityLowColor,
            medium: cardData.dataset.priorityMediumColor,
            high: cardData.dataset.priorityHighColor,
        };
        let checklistItems = [];
        try { checklistItems = JSON.parse(cardData.dataset.checklist || '[]'); } catch (_) { checklistItems = []; }
        const initialTotal = Number(cardData.dataset.checklistTotal || 0);
        const initialDone = Number(cardData.dataset.checklistDone || 0);
        const initialPercent = initialTotal ? Math.round((initialDone / initialTotal) * 100) : 0;
        const daysElapsed = Number(cardData.dataset.daysElapsed || 0);
        const daysOverdue = Number(cardData.dataset.daysOverdue || 0);
        const hasDeadline = cardData.dataset.hasDeadline === '1';
        const createdDateParts = (cardData.dataset.createdAt || '').slice(0, 10).split('-');
        const createdDate = createdDateParts.length === 3
            ? `${createdDateParts[2]}/${createdDateParts[1]}/${createdDateParts[0]}`
            : 'No disponible';
        const completedAt = cardData.dataset.completedAt || '';
        const completedDateParts = completedAt.slice(0, 10).split('-');
        const completedDate = completedDateParts.length === 3
            ? `${completedDateParts[2]}/${completedDateParts[1]}/${completedDateParts[0]}`
            : '';
        const dueDateParts = (cardData.dataset.dueAt || '').slice(0, 10).split('-');
        const dueDate = dueDateParts.length === 3
            ? `${dueDateParts[2]}/${dueDateParts[1]}/${dueDateParts[0]}`
            : 'Sin fecha límite';
        const priority = ['low', 'medium', 'high'].includes(cardData.dataset.priority) ? cardData.dataset.priority : 'medium';
        const priorityLabels = { low: 'Baja', medium: 'Media', high: 'Alta' };
        card.dataset.priority = priority;
        card.style.setProperty('--color-prioridad', priorityColors[priority] || '#e5b64f');
        cardData.remove();

        const dialog = document.createElement('dialog');
        dialog.className = 'tareas-modal-edicion';
        dialog.setAttribute('aria-labelledby', `tareas-modal-titulo-${index}`);

        const header = document.createElement('header');
        header.className = 'tareas-modal-edicion-cabecera';
        const title = document.createElement('h2');
        title.id = `tareas-modal-titulo-${index}`;
        title.textContent = 'Editar tarea';
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'tareas-modal-edicion-cerrar';
        close.setAttribute('aria-label', 'Cerrar ventana');
        close.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="m18 6-12 12M6 6l12 12"></path></svg>';
        header.append(title, close);

        const open = document.createElement('button');
        open.type = 'button';
        open.className = 'tareas-editar-abrir';
        open.setAttribute('aria-label', `Editar ${card.querySelector('h4')?.textContent.trim() || 'tarea'}`);
        open.title = 'Editar';
        open.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"></path><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4Z"></path></svg>';
        open.setAttribute('aria-haspopup', 'dialog');
        let overdueAlert = null;
        if (daysOverdue > 0) {
            overdueAlert = document.createElement('span');
            overdueAlert.className = 'tareas-alerta-plazo';
            overdueAlert.setAttribute('role', 'img');
            overdueAlert.setAttribute('aria-label', `Plazo excedido: ${daysOverdue} ${daysOverdue === 1 ? 'día' : 'días'}`);
            overdueAlert.title = `Plazo excedido: ${daysOverdue} ${daysOverdue === 1 ? 'día' : 'días'}`;
            overdueAlert.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.3 3.9 2.6 17.2A2 2 0 0 0 4.3 20h15.4a2 2 0 0 0 1.7-2.8L13.7 3.9a2 2 0 0 0-3.4 0Z"></path><path d="M12 9v4"></path><path d="M12 17h.01"></path></svg>';
        }
        const titleRow = document.createElement('div');
        titleRow.className = 'tareas-card-titulo';
        const cardTitle = card.querySelector('h4');
        const priorityBadge = document.createElement('span');
        priorityBadge.className = 'tareas-prioridad-badge';
        priorityBadge.dataset.priority = priority;
        priorityBadge.textContent = `Prioridad ${priorityLabels[priority]}`;
        if (cardTitle) {
            cardTitle.replaceWith(titleRow);
            titleRow.append(cardTitle, priorityBadge);
            if (overdueAlert) titleRow.append(overdueAlert);
            titleRow.append(open);
        } else {
            card.prepend(titleRow);
            titleRow.append(priorityBadge);
            if (overdueAlert) titleRow.append(overdueAlert);
            titleRow.append(open);
        }

        const meta = card.querySelector('.tareas-card-meta');
        const cardProgress = document.createElement('div');
        cardProgress.className = 'tareas-card-progreso';
        cardProgress.innerHTML = '<span class="tareas-card-progreso-texto"></span><progress max="100"></progress>';
        const cardProgressText = cardProgress.querySelector('.tareas-card-progreso-texto');
        const cardProgressBar = cardProgress.querySelector('progress');
        const updateProgress = (total, done, percent) => {
            const value = Number(percent) || 0;
            cardProgressText.textContent = total ? `Pasos: ${done}/${total} · ${value}%` : 'Sin pasos';
            cardProgressBar.value = value;
            cardProgress.hidden = !total;
            if (meta) meta.before(cardProgress);
        };
        updateProgress(initialTotal, initialDone, initialPercent);

        const cardTime = document.createElement('div');
        cardTime.className = `tareas-card-tiempo ${daysOverdue > 0 ? 'tareas-plazo-vencido' : hasDeadline ? 'tareas-plazo-vigente' : 'tareas-plazo-sin-fecha'}`;
        cardTime.textContent = `Días transcurridos: ${daysElapsed} · Días excedidos: ${hasDeadline ? daysOverdue : '—'}`;
        cardTime.setAttribute('aria-label', `Días transcurridos: ${daysElapsed}. Días excedidos: ${hasDeadline ? daysOverdue : 'sin fecha límite'}.`);
        if (meta) meta.before(cardTime);

        const editForm = editor.querySelector('form');
        if (editForm) {
            const priorityLabel = document.createElement('label');
            priorityLabel.className = 'tareas-prioridad-control';
            priorityLabel.textContent = 'Prioridad';
            const prioritySelect = document.createElement('select');
            prioritySelect.name = 'priority';
            Object.entries(priorityLabels).forEach(([value, label]) => {
                const option = document.createElement('option');
                option.value = value;
                option.textContent = label;
                option.selected = value === priority;
                prioritySelect.append(option);
            });
            priorityLabel.append(prioritySelect);
            const dueDateLabel = Array.from(editForm.querySelectorAll('label')).find((label) => label.textContent.toLowerCase().includes('fecha'));
            if (dueDateLabel) dueDateLabel.before(priorityLabel);
            else editForm.append(priorityLabel);
        }

        const checklist = document.createElement('section');
        checklist.className = 'tareas-modal-checklist';
        checklist.dataset.taskId = taskId;
        checklist.dataset.boardId = boardId;
        checklist.innerHTML = '<header><h3>Pasos</h3><span class="tareas-checklist-porcentaje"></span><progress class="tareas-checklist-barra" max="100"></progress></header><ul class="tareas-checklist-lista"></ul><form class="tareas-checklist-anadir"><input type="text" name="nombre" maxlength="180" placeholder="Nuevo paso" aria-label="Descripción del nuevo paso" required><button class="boton boton-secundario" type="submit">Añadir</button></form>';
        checklist.querySelector('.tareas-checklist-anadir').dataset.checklistOperation = 'add';
        checklist.querySelector('.tareas-checklist-anadir').action = 'controladores/acciones.php';
        checklist.querySelector('.tareas-checklist-anadir').method = 'post';
        checklist.querySelector('.tareas-checklist-anadir').insertAdjacentHTML('afterbegin', `<input type="hidden" name="csrf_token" value="${csrfToken}"><input type="hidden" name="accion" value="gestionar_paso"><input type="hidden" name="operacion" value="add"><input type="hidden" name="board_id" value="${boardId}"><input type="hidden" name="task_id" value="${taskId}">`);
        const checklistList = checklist.querySelector('.tareas-checklist-lista');
        const checklistPercent = checklist.querySelector('.tareas-checklist-porcentaje');
        const checklistProgress = checklist.querySelector('.tareas-checklist-barra');
        const paintChecklistProgress = (total, done, percent) => {
            checklistPercent.textContent = total ? `${done}/${total} · ${percent}%` : '0 pasos';
            checklistProgress.value = Number(percent) || 0;
            updateProgress(total, done, percent);
        };
        const buildChecklistItem = (item) => {
            const row = document.createElement('li');
            row.dataset.itemId = item.id;
            row.dataset.position = item.position;
            row.classList.toggle('tareas-paso-fijo', Number(item.es_fijo) === 1);
            const toggleForm = document.createElement('form');
            toggleForm.dataset.checklistOperation = 'toggle';
            toggleForm.action = 'controladores/acciones.php';
            toggleForm.method = 'post';
            toggleForm.innerHTML = `<input type="hidden" name="csrf_token" value="${csrfToken}"><input type="hidden" name="accion" value="gestionar_paso"><input type="hidden" name="operacion" value="toggle"><input type="hidden" name="board_id" value="${boardId}"><input type="hidden" name="task_id" value="${taskId}"><input type="hidden" name="item_id" value="${item.id}"><input type="hidden" name="completado" value="0">`;
            const label = document.createElement('label');
            label.className = 'tareas-checklist-paso';
            const number = document.createElement('span');
            number.className = 'tareas-checklist-numero';
            number.textContent = `${Number(item.position) + 1}.`;
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.checked = Number(item.completado) === 1;
            checkbox.dataset.checklistToggle = '';
            toggleForm.querySelector('[name="completado"]').value = checkbox.checked ? '1' : '0';
            const text = document.createElement('span');
            text.textContent = item.nombre;
            text.className = 'tareas-checklist-texto';
            label.append(number, text, checkbox);
            toggleForm.append(label);
            row.append(toggleForm);
            if (Number(item.es_fijo) !== 1) {
                const removeForm = document.createElement('form');
                removeForm.dataset.checklistOperation = 'delete';
                removeForm.action = 'controladores/acciones.php';
                removeForm.method = 'post';
                removeForm.innerHTML = `<input type="hidden" name="csrf_token" value="${csrfToken}"><input type="hidden" name="accion" value="gestionar_paso"><input type="hidden" name="operacion" value="delete"><input type="hidden" name="board_id" value="${boardId}"><input type="hidden" name="task_id" value="${taskId}"><input type="hidden" name="item_id" value="${item.id}"><button type="submit" aria-label="Eliminar paso" title="Eliminar paso">×</button>`;
                row.append(removeForm);
            }
            return row;
        };
        checklistItems.forEach((item) => checklistList.append(buildChecklistItem(item)));
        paintChecklistProgress(initialTotal, initialDone, initialPercent);
        const firstEditForm = editor.querySelector('form');
        if (firstEditForm) firstEditForm.insertAdjacentElement('afterend', checklist);
        else editor.prepend(checklist);

        const taskDates = document.createElement('section');
        taskDates.className = 'tareas-modal-dias';
        taskDates.setAttribute('aria-label', 'Fechas y duración de la tarea');
        const addDateMetric = (labelText, valueText, className = '') => {
            const metric = document.createElement('div');
            metric.className = `tareas-modal-dato-tiempo ${className}`.trim();
            const label = document.createElement('strong');
            label.textContent = labelText;
            const value = document.createElement('span');
            value.textContent = valueText;
            metric.append(label, value);
            taskDates.append(metric);
        };
        const timeColorClass = daysOverdue > 0 ? 'tareas-modal-tiempo-vencido' : hasDeadline ? 'tareas-modal-tiempo-vigente' : 'tareas-modal-tiempo-sin-fecha';
        addDateMetric('Fecha de creación', createdDate);
        addDateMetric('Fecha límite', dueDate);
        if (completedDate) addDateMetric('Fecha finalización', completedDate);
        addDateMetric('Días transcurridos', `${daysElapsed} días`, timeColorClass);
        addDateMetric('Días excedidos', hasDeadline ? `${daysOverdue} días` : '—', timeColorClass);
        firstEditForm.insertAdjacentElement('afterend', taskDates);

        editorSummary.remove();
        editor.open = true;
        dialog.append(header, editor);
        document.body.append(dialog);

        open.addEventListener('click', () => dialog.showModal());
        close.addEventListener('click', () => dialog.close());
        const sendChecklistForm = async (form) => {
            const response = await fetch(form.action || 'controladores/acciones.php', {
                method: 'POST',
                headers: { Accept: 'application/json' },
                body: new FormData(form),
            });
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.message || 'No se pudo actualizar la lista de pasos.');
            paintChecklistProgress(result.total, result.completados, result.porcentaje);
            return result;
        };
        checklist.addEventListener('change', async (event) => {
            const checkbox = event.target.closest('[data-checklist-toggle]');
            if (!checkbox) return;
            const form = checkbox.closest('form');
            const completion = form?.querySelector('[name="completado"]');
            if (!form || !completion) return;
            completion.value = checkbox.checked ? '1' : '0';
            checkbox.disabled = true;
            try {
                await sendChecklistForm(form);
                checkbox.closest('label').classList.toggle('completado', checkbox.checked);
            } catch (error) {
                checkbox.checked = !checkbox.checked;
                completion.value = checkbox.checked ? '1' : '0';
                window.alert(error.message);
            } finally {
                checkbox.disabled = false;
            }
        });
        checklist.addEventListener('submit', async (event) => {
            const form = event.target.closest('form');
            if (!form || !checklist.contains(form)) return;
            event.preventDefault();
            const operation = form.dataset.checklistOperation;
            const submitButton = form.querySelector('button[type="submit"]');
            if (submitButton) submitButton.disabled = true;
            try {
                const result = await sendChecklistForm(form);
                if (operation === 'add' && result.item) {
                    checklistList.append(buildChecklistItem(result.item));
                    form.reset();
                    form.querySelector('input[name="nombre"]')?.focus();
                } else if (operation === 'delete') {
                    form.closest('li')?.remove();
                }
            } catch (error) {
                window.alert(error.message);
            } finally {
                if (submitButton) submitButton.disabled = false;
            }
        });
        dialog.addEventListener('close', () => {
            requestAnimationFrame(() => {
                open.blur();
                card.classList.add('tareas-card-plegada');
            });
        });
        card.addEventListener('pointerleave', () => card.classList.remove('tareas-card-plegada'));
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) dialog.close();
        });
    });

    let tarjetaArrastrada = null;
    let columnaArrastrada = null;
    const objetivos = document.querySelectorAll('[data-drop-board][data-drop-list], [data-drop-board-target][data-drop-list-target], .tareas-card[draggable="true"]');
    const objetivosColumnas = document.querySelectorAll('.tareas-columna[data-drop-list]');

    document.querySelectorAll('.tareas-columna-titulo[draggable="true"][data-drag-list]').forEach((handle) => {
        handle.addEventListener('dragstart', (event) => {
            columnaArrastrada = {
                listId: handle.dataset.dragList,
                sourceBoard: handle.dataset.sourceBoard,
            };
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', JSON.stringify({ ...columnaArrastrada, kind: 'column' }));
            handle.classList.add('tareas-columna-arrastrando');
        });

        handle.addEventListener('dragend', () => {
            columnaArrastrada = null;
            handle.classList.remove('tareas-columna-arrastrando');
            objetivosColumnas.forEach((target) => target.classList.remove('tareas-destino-activo'));
        });
    });

    document.querySelectorAll('.tareas-card[draggable="true"][data-task-id]').forEach((card) => {
        card.addEventListener('dragstart', (event) => {
            if (event.target.closest('button, input, textarea, select, summary, a, form')) {
                event.preventDefault();
                return;
            }
            tarjetaArrastrada = {
                taskId: card.dataset.taskId,
                sourceBoard: card.dataset.sourceBoard,
            };
            card.classList.add('tareas-card-arrastrando');
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', JSON.stringify(tarjetaArrastrada));
        });

        card.addEventListener('dragend', () => {
            tarjetaArrastrada = null;
            card.classList.remove('tareas-card-arrastrando');
            objetivos.forEach((target) => {
                target.classList.remove('tareas-destino-activo');
                target.classList.remove('tareas-drop-tarea');
            });
        });
    });

    objetivos.forEach((target) => {
        target.addEventListener('dragover', (event) => {
            if (columnaArrastrada) {
                if (!target.matches('.tareas-columna[data-drop-list]') || target.dataset.dropList === columnaArrastrada.listId) return;
                event.preventDefault();
                event.dataTransfer.dropEffect = 'move';
                target.classList.add('tareas-destino-activo');
                return;
            }
            if (!tarjetaArrastrada) return;
            if (target.matches('.tareas-card')) {
                event.stopPropagation();
                if (target.dataset.taskId === tarjetaArrastrada.taskId) return;
                target.classList.add('tareas-drop-tarea');
            }
            event.preventDefault();
            event.dataTransfer.dropEffect = 'move';
            target.classList.add('tareas-destino-activo');
        });

        target.addEventListener('dragleave', (event) => {
            if (!target.contains(event.relatedTarget)) {
                target.classList.remove('tareas-destino-activo');
                target.classList.remove('tareas-drop-tarea');
            }
        });

        target.addEventListener('drop', (event) => {
            if (columnaArrastrada) {
                if (!target.matches('.tareas-columna[data-drop-list]') || target.dataset.dropList === columnaArrastrada.listId) return;
                event.preventDefault();
                target.classList.remove('tareas-destino-activo');
                const bounds = target.getBoundingClientRect();
                const position = event.clientX < bounds.left + bounds.width / 2 ? 'before' : 'after';
                const form = document.createElement('form');
                form.method = 'post';
                form.action = 'controladores/acciones.php';
                const fields = {
                    accion: 'reordenar_lista',
                    csrf_token: document.querySelector('input[name="csrf_token"]')?.value || '',
                    board_id: columnaArrastrada.sourceBoard,
                    list_id: columnaArrastrada.listId,
                    target_list_id: target.dataset.dropList,
                    drop_position: position,
                };
                Object.entries(fields).forEach(([name, value]) => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = name;
                    input.value = value;
                    form.appendChild(input);
                });
                document.body.appendChild(form);
                form.submit();
                return;
            }
            if (target.matches('.tareas-card')) {
                event.preventDefault();
                event.stopPropagation();
                target.classList.remove('tareas-drop-tarea');
                target.classList.remove('tareas-destino-activo');
                if (!tarjetaArrastrada || target.dataset.taskId === tarjetaArrastrada.taskId) return;
                const targetColumn = target.closest('.tareas-columna');
                if (!targetColumn) return;
                const position = event.clientY < target.getBoundingClientRect().top + target.getBoundingClientRect().height / 2 ? 'before' : 'after';
                const form = document.createElement('form');
                form.method = 'post';
                form.action = 'controladores/acciones.php';
                const fields = {
                    accion: 'mover_tarea',
                    csrf_token: document.querySelector('input[name="csrf_token"]')?.value || '',
                    board_id: tarjetaArrastrada.sourceBoard,
                    task_id: tarjetaArrastrada.taskId,
                    target_board_id: targetColumn.dataset.dropBoard,
                    target_list_id: targetColumn.dataset.dropList,
                    target_task_id: target.dataset.taskId,
                    drop_position: position,
                };
                Object.entries(fields).forEach(([name, value]) => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = name;
                    input.value = value;
                    form.appendChild(input);
                });
                document.body.appendChild(form);
                form.submit();
                return;
            }
            event.preventDefault();
            target.classList.remove('tareas-destino-activo');
            if (!tarjetaArrastrada) return;

            let datos = tarjetaArrastrada;
            try {
                datos = JSON.parse(event.dataTransfer.getData('text/plain'));
            } catch (_) {
                // Usa los datos capturados al comenzar el arrastre.
            }

            const boardId = target.dataset.dropBoardTarget || target.dataset.dropBoard;
            const listId = target.dataset.dropListTarget || target.dataset.dropList;
            const form = document.createElement('form');
            form.method = 'post';
            form.action = 'controladores/acciones.php';
            const fields = {
                accion: 'mover_tarea',
                csrf_token: document.querySelector('input[name="csrf_token"]')?.value || '',
                board_id: datos.sourceBoard,
                task_id: datos.taskId,
                target_board_id: boardId,
                target_list_id: listId,
            };
            Object.entries(fields).forEach(([name, value]) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = value;
                form.appendChild(input);
            });
            document.body.appendChild(form);
            form.submit();
        });
    });
});
