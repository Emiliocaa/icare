document.addEventListener('DOMContentLoaded', () => {
    const informeModal = document.getElementById('tareas-informe-modal');
    const informeMount = informeModal?.querySelector('[data-informe-mount]');
    if (informeModal && informeMount) {
        document.addEventListener('click', (event) => {
            const botonInforme = event.target.closest('[data-informe-activo]');
            if (!botonInforme) return;
            const plantilla = document.getElementById(botonInforme.dataset.informeActivo);
            if (!plantilla) return;
            informeMount.replaceChildren(plantilla.content.cloneNode(true));
            informeModal.showModal();

            const filas = [...informeMount.querySelectorAll('[data-informe-fila]')];
            const filtros = Object.fromEntries([...informeMount.querySelectorAll('[data-informe-filtro]')].map((control) => [control.dataset.informeFiltro, control]));
            const total = informeMount.querySelector('[data-informe-total]');
            const cuerpo = informeMount.querySelector('.tareas-informe-tabla tbody');
            const sinResultados = informeMount.querySelector('[data-informe-sin-resultados]');
            const filtrar = () => {
                const desde = filtros.desde?.value || '';
                const hasta = filtros.hasta?.value || '';
                const tipo = filtros.tipo?.value || 'todos';
                const activo = filtros.activo?.value || 'todos';
                const estado = filtros.estado?.value || 'todos';
                const servicio = botonInforme.dataset.informeServicio || '';
                const ascendente = filtros.orden?.value === 'asc';
                const ordenadas = [...filas].sort((a, b) => {
                    const comparacion = a.dataset.informeFecha.localeCompare(b.dataset.informeFecha);
                    return (ascendente ? comparacion : -comparacion) || a.dataset.informeTipo.localeCompare(b.dataset.informeTipo);
                });
                ordenadas.forEach((fila) => cuerpo.appendChild(fila));
                let visibles = 0;
                filas.forEach((fila) => {
                    const mostrar = (!desde || fila.dataset.informeFecha >= desde)
                        && (!hasta || fila.dataset.informeFecha <= hasta)
                        && (tipo === 'todos' || fila.dataset.informeTipo === tipo)
                        && (activo === 'todos' || fila.dataset.informeActivo === activo)
                        && (estado === 'todos' || fila.dataset.informeEstado === estado)
                        && (!servicio || fila.dataset.informeServicio === servicio);
                    fila.hidden = !mostrar;
                    if (mostrar) visibles++;
                });
                if (total) total.textContent = `${visibles} ${visibles === 1 ? 'registro' : 'registros'}`;
                if (sinResultados) sinResultados.hidden = visibles > 0;
            };
            Object.values(filtros).forEach((control) => control.addEventListener('input', filtrar));
            Object.values(filtros).forEach((control) => control.addEventListener('change', filtrar));
            informeMount.querySelector('[data-informe-imprimir]')?.addEventListener('click', () => {
                document.body.classList.add('tareas-imprimiendo-informe');
                window.print();
            });
            filtrar();
        });
        window.addEventListener('afterprint', () => document.body.classList.remove('tareas-imprimiendo-informe'));
        informeModal.addEventListener('click', (event) => {
            if (event.target === informeModal) informeModal.close();
        });
    }

    document.querySelectorAll('[data-activo-expandir]').forEach((boton) => {
        boton.addEventListener('click', () => {
            const nodo = boton.closest('[data-activo-nodo]');
            const contenido = nodo?.querySelector(':scope > [data-activo-contenido]');
            if (!contenido) return;
            contenido.hidden = !contenido.hidden;
            boton.setAttribute('aria-expanded', String(!contenido.hidden));
            boton.setAttribute('aria-label', contenido.hidden ? 'Desplegar activo' : 'Plegar activo');
            nodo.classList.toggle('tareas-activo-abierto', !contenido.hidden);
        });
    });

    const activoSolicitado = new URLSearchParams(window.location.search).get('activo');
    if (/^\d+$/.test(activoSolicitado || '')) {
        const nodoInicial = document.querySelector(`[data-activo-id="${activoSolicitado}"]`);
        const rutaNodos = [];
        let nodoRuta = nodoInicial;
        while (nodoRuta) {
            rutaNodos.unshift(nodoRuta);
            nodoRuta = nodoRuta.parentElement.closest('[data-activo-nodo]');
        }
        rutaNodos.forEach((nodo) => {
            const boton = nodo.querySelector(':scope > .tareas-activo-fila [data-activo-expandir]');
            if (boton?.getAttribute('aria-expanded') !== 'true') boton?.click();
        });
    }

    document.querySelectorAll('[data-activo-editar]').forEach((boton) => {
        boton.addEventListener('click', () => {
            const formulario = document.getElementById(boton.dataset.activoEditar);
            const nodo = boton.closest('[data-activo-nodo]');
            if (!formulario || !nodo) return;
            let ancestro = nodo.parentElement.closest('[data-activo-nodo]');
            while (ancestro) {
                const panelAncestro = ancestro.querySelector(':scope > [data-activo-contenido]');
                const controlAncestro = ancestro.querySelector(':scope > .tareas-activo-fila [data-activo-expandir]');
                if (panelAncestro) panelAncestro.hidden = false;
                if (controlAncestro) {
                    controlAncestro.setAttribute('aria-expanded', 'true');
                    controlAncestro.setAttribute('aria-label', 'Plegar activo');
                }
                ancestro.classList.add('tareas-activo-abierto');
                ancestro = ancestro.parentElement.closest('[data-activo-nodo]');
            }
            const contenido = nodo.querySelector(':scope > [data-activo-contenido]');
            if (contenido) contenido.hidden = false;
            const control = nodo.querySelector(':scope > .tareas-activo-fila [data-activo-expandir]');
            if (control) {
                control.setAttribute('aria-expanded', 'true');
                control.setAttribute('aria-label', 'Plegar activo');
            }
            nodo.classList.add('tareas-activo-abierto');
            formulario.open = true;
            formulario.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
    });

    document.querySelectorAll('[data-activo-correctivo]').forEach((boton) => {
        boton.addEventListener('click', () => {
            const formulario = document.getElementById(boton.dataset.activoCorrectivo);
            const nodo = boton.closest('[data-activo-nodo]');
            if (!formulario || !nodo) return;
            let ancestro = nodo.parentElement.closest('[data-activo-nodo]');
            while (ancestro) {
                const panelAncestro = ancestro.querySelector(':scope > [data-activo-contenido]');
                const controlAncestro = ancestro.querySelector(':scope > .tareas-activo-fila [data-activo-expandir]');
                if (panelAncestro) panelAncestro.hidden = false;
                if (controlAncestro) {
                    controlAncestro.setAttribute('aria-expanded', 'true');
                    controlAncestro.setAttribute('aria-label', 'Plegar activo');
                }
                ancestro.classList.add('tareas-activo-abierto');
                ancestro = ancestro.parentElement.closest('[data-activo-nodo]');
            }
            const contenido = nodo.querySelector(':scope > [data-activo-contenido]');
            if (contenido) contenido.hidden = false;
            const control = nodo.querySelector(':scope > .tareas-activo-fila [data-activo-expandir]');
            if (control) {
                control.setAttribute('aria-expanded', 'true');
                control.setAttribute('aria-label', 'Plegar activo');
            }
            nodo.classList.add('tareas-activo-abierto');
            formulario.open = true;
            formulario.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
    });

    const filtrarOpcionesEmpresa = (selector, empresaId) => {
        selector.querySelectorAll('option[data-empresa-id]').forEach((opcion) => {
            const disponible = opcion.dataset.empresaId === empresaId;
            opcion.hidden = !disponible;
            opcion.disabled = !disponible;
            if (!disponible && opcion.selected) selector.value = '';
        });
    };

    document.querySelectorAll('[data-activo-empresa]').forEach((selectorEmpresa) => {
        const formulario = selectorEmpresa.closest('form');
        const actualizar = () => formulario.querySelectorAll('[data-activo-empresa-dependiente]').forEach((selector) => filtrarOpcionesEmpresa(selector, selectorEmpresa.value));
        selectorEmpresa.addEventListener('change', actualizar);
        actualizar();
    });

    document.querySelectorAll('[data-servicio-activo]').forEach((selectorActivo) => {
        const formulario = selectorActivo.closest('form');
        const actualizar = () => {
            const empresaId = selectorActivo.selectedOptions[0]?.dataset.empresaId || '';
            formulario.querySelectorAll('[data-servicio-empresa]').forEach((selector) => filtrarOpcionesEmpresa(selector, empresaId));
        };
        selectorActivo.addEventListener('change', actualizar);
        actualizar();
    });

    document.querySelectorAll('.tareas-servicio-form').forEach((formulario) => {
        const modalidad = formulario.querySelector('[name="execution_type"]');
        const proveedor = formulario.querySelector('[name="provider_name"]');
        if (!modalidad || !proveedor) return;
        const actualizarProveedor = () => {
            proveedor.required = modalidad.value === 'external';
            proveedor.closest('label').hidden = modalidad.value !== 'external';
            if (modalidad.value !== 'external') proveedor.value = '';
        };
        modalidad.addEventListener('change', actualizarProveedor);
        actualizarProveedor();
    });

    document.querySelectorAll('.tareas-servicio-fila').forEach((fila) => {
        const informe = fila.querySelector('[data-informe-servicio]');
        const acciones = fila.querySelector('.tareas-servicio-acciones');
        if (!informe || !acciones || acciones.querySelector('.tareas-mantenimiento-abrir')) return;
        const boton = informe.cloneNode(true);
        boton.className = 'tareas-icono-informe tareas-mantenimiento-abrir';
        boton.removeAttribute('data-informe-activo');
        boton.removeAttribute('data-informe-servicio');
        boton.title = 'Abrir informe y revisión de mantenimiento';
        boton.setAttribute('aria-label', 'Abrir informe y revisión de mantenimiento');
        acciones.prepend(boton);
        boton.addEventListener('click', async () => {
            const servicio = informe.dataset.informeServicio;
            const dialog = document.createElement('dialog');
            dialog.className = 'tareas-modal-edicion tareas-modal-mantenimiento';
            dialog.innerHTML = '<header class="tareas-modal-edicion-cabecera"><h2>Informes y revisión de mantenimiento</h2><button type="button" class="tareas-modal-edicion-cerrar" aria-label="Cerrar ventana"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg></button></header><div class="tareas-modal-mantenimiento-contenido">Cargando informe…</div>';
            document.body.append(dialog);
            dialog.querySelector('.tareas-modal-edicion-cerrar').addEventListener('click', () => { dialog.close(); dialog.remove(); });
            const url = new URL('controladores/detalle-tarea.php', document.baseURI);
            url.searchParams.set('service_id', servicio);
            url.searchParams.set('vista', 'servicios');
            const respuesta = await fetch(url, { headers: { Accept: 'text/html' } });
            dialog.querySelector('.tareas-modal-mantenimiento-contenido').innerHTML = respuesta.ok ? await respuesta.text() : 'No se pudo cargar el informe.';
            dialog.showModal();
        });
    });

    document.querySelectorAll('.tareas-activo-edicion').forEach((details) => {
        const filaServicio = details.closest('.tareas-servicio-fila');
        const contenedorOriginal = details.parentElement;
        const marcadorEdicion = document.createComment('edicion-servicio');
        if (filaServicio) {
            details.addEventListener('toggle', () => {
                if (details.open && details.parentElement === contenedorOriginal) {
                    contenedorOriginal.insertBefore(marcadorEdicion, details);
                    filaServicio.after(details);
                    details.classList.add('tareas-edicion-servicio-fila');
                } else if (!details.open && details.parentElement !== contenedorOriginal) {
                    marcadorEdicion.replaceWith(details);
                    details.classList.remove('tareas-edicion-servicio-fila');
                }
            });
        }
        const formulario = details.querySelector('form');
        const accion = formulario?.querySelector('[name="accion"]')?.value;
        const guardar = formulario?.querySelector('button[type="submit"]');
        if (guardar && ['actualizar_activo', 'actualizar_servicio'].includes(accion)) guardar.textContent = 'Guardar cambios';
        if (!formulario || details.querySelector('.tareas-edicion-cerrar')) return;
        const cerrar = document.createElement('button');
        cerrar.type = 'button';
        cerrar.className = 'tareas-edicion-cerrar';
        cerrar.setAttribute('aria-label', 'Cerrar edición');
        cerrar.title = 'Cerrar sin guardar';
        cerrar.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg>';
        cerrar.addEventListener('click', () => { details.open = false; });
        formulario.prepend(cerrar);
    });

    const filtrosMisTareas = document.querySelector('[data-mis-tareas-filtros]');
    if (filtrosMisTareas) {
        const entradaBusqueda = filtrosMisTareas.querySelector('[data-mis-tareas-buscar]');
        const selectorEstado = filtrosMisTareas.querySelector('[data-mis-tareas-estado]');
        const selectorPrioridad = filtrosMisTareas.querySelector('[data-mis-tareas-prioridad]');
        const selectorTipo = filtrosMisTareas.querySelector('[data-mis-trabajo-tipo]');
        const selectorOrden = filtrosMisTareas.querySelector('[data-mis-tareas-orden]');
        const selectorDireccion = filtrosMisTareas.querySelector('[data-mis-tareas-direccion]');
        const listaTareas = document.querySelector('[data-mis-tareas-lista]');
        const tareas = Array.from(document.querySelectorAll('[data-mis-trabajo]'));
        const avisoSinResultados = document.querySelector('[data-mis-tareas-sin-resultados]');
        const fechaDe = (tarea) => tarea.dataset.fecha || '9999-12-31';
        const prioridadDe = (tarea) => Number(tarea.dataset.prioridadOrden || 2);
        const compararFecha = (a, b, direccion = 1) => {
            const fechaA = a.dataset.fecha || '';
            const fechaB = b.dataset.fecha || '';
            if (!fechaA || !fechaB) return fechaA ? -1 : (fechaB ? 1 : 0);
            return fechaA.localeCompare(fechaB) * direccion;
        };
        const ordenarMisTareas = () => {
            if (!listaTareas) return;
            const criterio = selectorOrden?.value || 'recomendado';
            const direccion = selectorDireccion?.value === 'desc' ? -1 : 1;
            if (selectorDireccion) selectorDireccion.disabled = criterio === 'recomendado';
            const collator = new Intl.Collator('es', { sensitivity: 'base', numeric: true });
            const ordenadas = [...tareas].sort((a, b) => {
                if (criterio === 'fecha') return compararFecha(a, b, direccion) || (prioridadDe(a) - prioridadDe(b)) * direccion;
                if (criterio === 'importancia') return (prioridadDe(a) - prioridadDe(b)) * direccion || compararFecha(a, b);
                if (criterio === 'estado') return collator.compare(a.dataset.estadoOrigen || '', b.dataset.estadoOrigen || '') * direccion || compararFecha(a, b);
                return Number(a.dataset.hecha || 0) - Number(b.dataset.hecha || 0)
                    || Number(b.dataset.vencida || 0) - Number(a.dataset.vencida || 0)
                    || prioridadDe(a) - prioridadDe(b)
                    || compararFecha(a, b)
                    || collator.compare(a.textContent, b.textContent);
            });
            ordenadas.forEach((tarea) => listaTareas.appendChild(tarea));
        };
        const aplicarFiltrosMisTareas = () => {
            ordenarMisTareas();
            const busqueda = (entradaBusqueda?.value || '').trim().toLocaleLowerCase('es');
            const estado = selectorEstado?.value || 'todas';
            const prioridad = selectorPrioridad?.value || 'todas';
            const tipo = selectorTipo?.value || 'todos';
            let visibles = 0;
            tareas.forEach((tarea) => {
                const coincide = (!busqueda || (tarea.dataset.busqueda || '').includes(busqueda))
                    && (tipo === 'todos' || tarea.dataset.tipo === tipo)
                    && (estado === 'todas' || tarea.dataset.estado === estado)
                    && (prioridad === 'todas' || tarea.dataset.prioridad === prioridad);
                tarea.hidden = !coincide;
                if (coincide) visibles += 1;
            });
            if (avisoSinResultados) avisoSinResultados.hidden = visibles > 0;
        };
        [entradaBusqueda, selectorTipo, selectorEstado, selectorPrioridad, selectorOrden, selectorDireccion].forEach((control) => {
            control?.addEventListener(control === entradaBusqueda ? 'input' : 'change', aplicarFiltrosMisTareas);
        });
        aplicarFiltrosMisTareas();
    }

    const barrasGantt = document.querySelectorAll('[data-gantt-tooltip]');
    if (barrasGantt.length) {
        const panelGantt = document.createElement('aside');
        panelGantt.className = 'tareas-gantt-tooltip';
        panelGantt.id = 'tareas-gantt-tooltip';
        panelGantt.setAttribute('role', 'tooltip');
        panelGantt.setAttribute('aria-hidden', 'true');
        panelGantt.hidden = true;
        panelGantt.innerHTML = '<header><div><small>Cronograma</small><strong data-gantt-titulo></strong></div><span data-gantt-estado></span></header><div class="tareas-gantt-tooltip-fechas"><div><small>Inicio</small><strong data-gantt-inicio></strong></div><div><small>Fecha límite</small><strong data-gantt-limite></strong></div><div><small>Finalización estimada</small><strong data-gantt-estimacion></strong></div><div data-gantt-finalizacion-wrap><small>Finalización real</small><strong data-gantt-finalizacion></strong></div></div><div class="tareas-gantt-tooltip-progreso"><div><small>Progreso</small><strong data-gantt-progreso></strong></div><span><i data-gantt-barra-progreso></i></span></div><footer><span data-gantt-restante-wrap><small>Tiempo restante estimado</small><strong data-gantt-restante></strong></span><span data-gantt-demora-wrap><small>Demora prevista</small><strong data-gantt-demora></strong></span></footer><p data-gantt-ayuda hidden></p>';
        panelGantt.querySelector('header small')?.setAttribute('data-gantt-contexto', '');
        panelGantt.querySelector('footer')?.insertAdjacentHTML('beforebegin', '<section class="tareas-gantt-tooltip-detalle" data-gantt-detalle hidden><div><small>Elementos incluidos</small><strong data-gantt-elementos></strong></div><div><small>Plazo restante</small><strong data-gantt-plazo></strong></div><div><small>Tiempo transcurrido</small><strong data-gantt-tiempo-transcurrido></strong></div></section>');
        document.body.append(panelGantt);
        const texto = (selector, value) => { const node = panelGantt.querySelector(selector); if (node) node.textContent = value || '—'; };
        const ubicarPanelGantt = (x, y) => {
            panelGantt.style.left = '0px';
            panelGantt.style.top = '0px';
            const rect = panelGantt.getBoundingClientRect();
            const left = Math.max(12, Math.min(x + 14, window.innerWidth - rect.width - 12));
            const top = y + rect.height + 16 <= window.innerHeight ? y + 14 : Math.max(12, y - rect.height - 14);
            panelGantt.style.left = `${left}px`;
            panelGantt.style.top = `${top}px`;
        };
        const mostrarPanelGantt = (barra, x, y) => {
            const contexto = panelGantt.querySelector('[data-gantt-contexto]');
            if (contexto) contexto.textContent = barra.dataset.ganttContexto || 'Cronograma';
            texto('[data-gantt-titulo]', barra.dataset.ganttNombre);
            texto('[data-gantt-inicio]', barra.dataset.ganttInicio);
            texto('[data-gantt-limite]', barra.dataset.ganttLimite);
            texto('[data-gantt-estimacion]', barra.dataset.ganttEstimacion);
            texto('[data-gantt-finalizacion]', barra.dataset.ganttFinalizacion);
            texto('[data-gantt-progreso]', barra.dataset.ganttProgreso);
            texto('[data-gantt-restante]', barra.dataset.ganttRestante);
            texto('[data-gantt-demora]', barra.dataset.ganttDemora);
            const detalle = panelGantt.querySelector('[data-gantt-detalle]');
            if (detalle) {
                detalle.hidden = !barra.dataset.ganttElementos;
                texto('[data-gantt-elementos]', barra.dataset.ganttElementos);
                texto('[data-gantt-plazo]', barra.dataset.ganttPlazo);
                texto('[data-gantt-tiempo-transcurrido]', barra.dataset.ganttTiempoTranscurrido);
            }
            const estado = panelGantt.querySelector('[data-gantt-estado]');
            if (estado) {
                estado.textContent = barra.dataset.ganttEstado || 'Sin estado';
                estado.dataset.tono = ['done', 'late', 'ok', 'unknown'].includes(barra.dataset.ganttTono) ? barra.dataset.ganttTono : 'unknown';
            }
            const valorProgreso = Math.max(0, Math.min(100, Number.parseInt(barra.dataset.ganttProgreso, 10) || 0));
            panelGantt.querySelector('[data-gantt-barra-progreso]')?.style.setProperty('width', `${valorProgreso}%`);
            const fechaFinal = panelGantt.querySelector('[data-gantt-finalizacion-wrap]');
            if (fechaFinal) fechaFinal.hidden = !barra.dataset.ganttFinalizacion || barra.dataset.ganttFinalizacion === '—';
            const ayuda = panelGantt.querySelector('[data-gantt-ayuda]');
            const sinPrevision = !barra.dataset.ganttEstimacion || barra.dataset.ganttEstimacion === 'No disponible' || barra.dataset.ganttEstimacion === '—';
            if (ayuda) {
                ayuda.hidden = !sinPrevision || barra.dataset.ganttEstado === 'Completado' || barra.dataset.ganttEstado === 'Hecha' || barra.dataset.ganttEstado === 'Archivada';
                ayuda.textContent = barra.dataset.ganttEstado === 'Sin progreso para estimar'
                    ? 'Aún no hay progreso registrado para calcular una fecha estimada.'
                    : 'La estimación requiere una fecha de inicio, una fecha límite y progreso registrado.';
            }
            const restante = panelGantt.querySelector('[data-gantt-restante-wrap]');
            const demora = panelGantt.querySelector('[data-gantt-demora-wrap]');
            if (restante) restante.hidden = sinPrevision;
            if (demora) demora.hidden = !barra.dataset.ganttDemora || barra.dataset.ganttDemora === '—';
            panelGantt.hidden = false;
            panelGantt.setAttribute('aria-hidden', 'false');
            ubicarPanelGantt(x, y);
        };
        const ocultarPanelGantt = () => {
            panelGantt.hidden = true;
            panelGantt.setAttribute('aria-hidden', 'true');
        };
        barrasGantt.forEach((barra) => {
            barra.setAttribute('aria-describedby', panelGantt.id);
            barra.addEventListener('pointerenter', (event) => mostrarPanelGantt(barra, event.clientX, event.clientY));
            barra.addEventListener('pointermove', (event) => ubicarPanelGantt(event.clientX, event.clientY));
            barra.addEventListener('pointerleave', ocultarPanelGantt);
            barra.addEventListener('focus', () => {
                const rect = barra.getBoundingClientRect();
                mostrarPanelGantt(barra, rect.left + rect.width / 2, rect.top + rect.height / 2);
            });
            barra.addEventListener('blur', ocultarPanelGantt);
        });
        document.addEventListener('keydown', (event) => { if (event.key === 'Escape') ocultarPanelGantt(); });
        window.addEventListener('scroll', ocultarPanelGantt, { passive: true });
    }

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
            const confirmar = window.confirm('Se archivará este proyecto y toda su rama. Sus proyectos hijos dejarán de aparecer en la lista activa y las tareas exclusivas se archivarán. Las tareas compartidas con otros proyectos seguirán activas. ¿Quieres continuar?');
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
                : 'El proyecto solo se marcará como completado cuando todas sus tareas activas estén en Hecho. Seguirá visible y podrás reabrirlo después. ¿Continuar?';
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
    const botonConfiguracionPizarra = document.querySelector('[data-task-settings-button]');
    const contenidoConfiguracionPizarra = document.querySelector('[data-task-settings-content]');
    document.querySelectorAll('[data-task-view]').forEach((link) => {
        link.addEventListener('click', (event) => {
            if (!tableroTareas || !agendaTareas) return;
            const empresaDestino = new URL(link.href).searchParams.get('contexto_empresa_id');
            const selectorEmpresa = document.querySelector('#empresa_id');
            if (empresaDestino && selectorEmpresa && selectorEmpresa.value !== empresaDestino) return;
            event.preventDefault();
            const vista = link.dataset.taskView;
            if (botonConfiguracionPizarra) botonConfiguracionPizarra.hidden = vista === 'agenda';
            if (contenidoConfiguracionPizarra) contenidoConfiguracionPizarra.hidden = vista === 'agenda';
            const ventanaAgenda = document.querySelector('#agenda-ventana')?.value || new URL(link.href).searchParams.get('agenda_meses') || '12';
            const tipoAgenda = document.querySelector('#agenda-tipo')?.value || new URL(link.href).searchParams.get('agenda_tipo') || 'ambos';
            document.querySelectorAll('.tareas-pizarras-atajos a').forEach((atajo) => {
                const urlPizarra = new URL(atajo.href);
                urlPizarra.searchParams.set('vista', vista);
                if (vista === 'agenda') {
                    urlPizarra.searchParams.set('agenda_meses', ventanaAgenda);
                    urlPizarra.searchParams.set('agenda_tipo', tipoAgenda);
                } else {
                    urlPizarra.searchParams.delete('agenda_meses');
                    urlPizarra.searchParams.delete('agenda_tipo');
                }
                atajo.href = urlPizarra.toString();
            });
            document.querySelectorAll('[data-task-view-panel]').forEach((panel) => {
                panel.hidden = panel.dataset.taskViewPanel !== vista;
            });
            document.querySelectorAll('[data-task-view]').forEach((enlaceVista) => {
                if (enlaceVista.dataset.taskView === vista) enlaceVista.setAttribute('aria-current', 'page');
                else enlaceVista.removeAttribute('aria-current');
            });
            const urlVista = new URL(link.href);
            if (vista === 'agenda') {
                urlVista.searchParams.set('agenda_meses', ventanaAgenda);
                urlVista.searchParams.set('agenda_tipo', tipoAgenda);
            } else {
                urlVista.searchParams.delete('agenda_meses');
                urlVista.searchParams.delete('agenda_tipo');
            }
            window.history.replaceState({}, '', urlVista.toString());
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
        const edicionLimitada = cardData.dataset.modalLimited === '1';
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
        if (edicionLimitada) dialog.classList.add('tareas-modal-edicion-asignada');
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
        const cardTitle = card.querySelector('h4');
        const esMantenimiento = /^\s*(servicio\s*[·:-]|demo\s+correctivo)/i.test(cardTitle?.textContent || '');
        let mantenimiento = null;
        if (esMantenimiento) {
            mantenimiento = document.createElement('button');
            mantenimiento.type = 'button';
            mantenimiento.className = 'tareas-editar-abrir tareas-mantenimiento-tarjeta';
            mantenimiento.title = 'Gestionar mantenimiento';
            mantenimiento.setAttribute('aria-label', 'Gestionar mantenimiento');
            mantenimiento.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 3h7l5 5v13H7z"></path><path d="M14 3v6h6M10 13h6M10 17h6"></path></svg>';
            mantenimiento.addEventListener('click', async () => {
                const dialogMantenimiento = document.createElement('dialog');
                dialogMantenimiento.className = 'tareas-modal-edicion tareas-modal-mantenimiento';
                dialogMantenimiento.innerHTML = '<header class="tareas-modal-edicion-cabecera"><h2>Informes y revisión de mantenimiento</h2><button type="button" class="tareas-modal-edicion-cerrar" aria-label="Cerrar ventana"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg></button></header><div class="tareas-modal-mantenimiento-contenido">Cargando informe…</div>';
                document.body.append(dialogMantenimiento);
                dialogMantenimiento.querySelector('.tareas-modal-edicion-cerrar').addEventListener('click', () => { dialogMantenimiento.close(); dialogMantenimiento.remove(); });
                const urlMantenimiento = new URL('controladores/detalle-tarea.php', document.baseURI);
                urlMantenimiento.searchParams.set('task_id', taskId);
                urlMantenimiento.searchParams.set('vista', 'servicios');
                const respuestaMantenimiento = await fetch(urlMantenimiento, { headers: { Accept: 'text/html' } });
                dialogMantenimiento.querySelector('.tareas-modal-mantenimiento-contenido').innerHTML = respuestaMantenimiento.ok ? await respuestaMantenimiento.text() : 'No se pudo cargar el informe.';
                dialogMantenimiento.showModal();
            });
        }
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
        if (esMantenimiento) titleRow.append(mantenimiento);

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
        if (editForm && !edicionLimitada) {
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
        if (edicionLimitada) {
            checklist.querySelector('.tareas-checklist-anadir')?.remove();
            checklist.querySelectorAll('[data-checklist-toggle]').forEach((checkbox) => { checkbox.disabled = true; });
            checklist.querySelectorAll('[data-checklist-operation="delete"]').forEach((form) => form.remove());
        }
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
        const seguimiento = document.createElement('details');
        seguimiento.className = 'tareas-modal-seguimiento';
        const seguimientoSummary = document.createElement('summary');
        seguimientoSummary.textContent = 'Comentarios, evidencias, bloqueos e historial';
        const seguimientoContenido = document.createElement('div');
        seguimientoContenido.setAttribute('aria-live', 'polite');
        seguimiento.append(seguimientoSummary, seguimientoContenido);
        let seguimientoCargado = false;
        let seguimientoCargando = false;
        const cargarSeguimiento = async () => {
            if (seguimientoCargado || seguimientoCargando) return;
            seguimientoCargando = true;
            seguimientoContenido.textContent = 'Cargando seguimiento…';
            try {
                const url = new URL('controladores/detalle-tarea.php', document.baseURI);
                url.searchParams.set('task_id', taskId);
                url.searchParams.set('vista', new URL(window.location.href).searchParams.get('vista') || 'pizarra');
                const respuesta = await fetch(url, { headers: { Accept: 'text/html' } });
                if (!respuesta.ok) throw new Error('No se pudo consultar el seguimiento de esta tarea.');
                seguimientoContenido.innerHTML = await respuesta.text();
                seguimientoCargado = true;
                if (seguimientoContenido.querySelector('.tareas-flujo-mantenimiento')) {
                    title.textContent = 'Editar intervención';
                    editor.hidden = true;
                    checklist.remove();
                    seguimientoSummary.hidden = true;
                    seguimiento.open = true;
                }
            } catch (error) {
                seguimientoContenido.textContent = error.message + ' Cierra y despliega este apartado para reintentar.';
            } finally { seguimientoCargando = false; }
        };
        seguimiento.addEventListener('toggle', () => { if (seguimiento.open) cargarSeguimiento(); });
        cargarSeguimiento();
        seguimientoContenido.addEventListener('submit', async (event) => {
            const form = event.target.closest('form');
            if (!form) return;
            event.preventDefault();
            const submitter = event.submitter;
            const data = new FormData(form);
            if (submitter?.name) data.set(submitter.name, submitter.value);
            if (submitter) submitter.disabled = true;
            try {
                const respuesta = await fetch(form.action, { method: 'POST', headers: { Accept: 'application/json' }, body: data });
                const resultado = await respuesta.json();
                if (!respuesta.ok || !resultado.success) throw new Error(resultado.message || 'No se pudo guardar la operación.');
                const volver = new URL(window.location.href);
                volver.searchParams.set('editar_tarea', taskId);
                volver.searchParams.delete('work_task');
                window.location.assign(volver.toString());
            } catch (error) {
                window.alert(error.message);
                if (submitter) submitter.disabled = false;
            }
        });
        dialog.append(header, editor, seguimiento);
        document.body.append(dialog);

        open.addEventListener('click', () => dialog.showModal());
        close.addEventListener('click', () => dialog.close());
        if (new URL(window.location.href).searchParams.get('editar_tarea') === taskId) {
            dialog.showModal();
            seguimiento.open = true;
        }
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

    document.querySelectorAll('[data-editar-mis-tarea]').forEach((boton) => {
        boton.addEventListener('click', () => {
            const taskId = boton.dataset.editarMisTarea;
            if (!/^\d+$/.test(taskId || '')) return;
            const source = document.querySelector(`.tareas-card-modal-fuente[data-task-id="${taskId}"]`);
            source?.querySelector('.tareas-editar-abrir')?.click();
        });
    });

    document.querySelectorAll('[data-editar-tarea-proyecto]').forEach((boton) => {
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
            const taskId = boton.dataset.editarTareaProyecto;
            if (!/^\d+$/.test(taskId || '')) return;
            const botonEdicionTarea = document.querySelector(`.tareas-card[data-task-id="${taskId}"] .tareas-editar-abrir`);
            botonEdicionTarea?.click();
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
