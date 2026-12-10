/**
 * Panel Administrativo - Micrositio de Eventos Académicos UDEC
 * Módulos: Dashboard Analítico (Chart.js), CRUD Eventos, Población (SheetJS/jsPDF) y Auditoría.
 */

'use strict';

(function () {
  const state = {
    eventos: [],
    poblacion: [],
    charts: {
      categoria: null,
      rol: null,
      programa: null,
      tendencia: null,
    },
  };

  const titles = {
    dashboard: 'Dashboard Analítico de Eventos',
    eventos: 'Gestión de Eventos Académicos (CRUD)',
    poblacion: 'Población Asistente y Exportación',
    auditoria: 'Auditoría de Ingresos al Sistema',
  };

  function escapeHtml(value) {
    return String(value ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function showToast(message, type = 'success') {
    const container = document.getElementById('toastContainer');
    const toast = document.createElement('div');
    toast.className = `toast toast-${type}`;
    toast.textContent = message;
    container.appendChild(toast);
    setTimeout(() => toast.remove(), 4000);
  }

  async function apiFetch(url, options = {}) {
    const res = await fetch(url, options);
    if (res.status === 401) {
      window.location.href = 'login.html';
      throw new Error('Sesión expirada');
    }
    return res.json();
  }

  async function verificarSesion() {
    try {
      const json = await apiFetch('../api/auth.php?action=check');
      if (!json.success || !json.data || !json.data.authenticated) {
        window.location.href = 'login.html';
        return false;
      }
      const admin = json.data.admin;
      document.getElementById('adminUserInfo').textContent =
        `Sesión activa: ${admin.nombre_completo} (${admin.usuario})`;
      return true;
    } catch (e) {
      window.location.href = 'login.html';
      return false;
    }
  }

  // Navegación del Sidebar
  document.querySelectorAll('.sidebar-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      const target = btn.dataset.section;
      document.querySelectorAll('.sidebar-btn').forEach((b) => b.classList.remove('active'));
      document.querySelectorAll('.admin-panel').forEach((p) => p.classList.remove('active'));
      btn.classList.add('active');
      document.getElementById(`panel-${target}`).classList.add('active');
      document.getElementById('topbarTitle').textContent = titles[target] || 'Panel Administrativo';

      if (target === 'dashboard') cargarDashboard();
      if (target === 'eventos') cargarEventosAdmin();
      if (target === 'poblacion') cargarPoblacion();
      if (target === 'auditoria') cargarAuditoria();
    });
  });

  document.getElementById('btnLogout').addEventListener('click', async () => {
    await fetch('../api/auth.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'logout' }),
    });
    window.location.href = 'login.html';
  });

  // =========================================================================
  // 1. DASHBOARD ANALÍTICO
  // =========================================================================
  function actualizarSelectorEventosDashboard(catalogo, seleccionado) {
    const select = document.getElementById('dashEvento');
    if (!select) return;
    const opciones = (catalogo || []).map(
      (ev) => `<option value="${ev.id}">${escapeHtml(ev.titulo)} (${escapeHtml(ev.estado)})</option>`
    );
    select.innerHTML = `<option value="0">Todos los eventos</option>${opciones.join('')}`;
    const existe = (catalogo || []).some((ev) => String(ev.id) === String(seleccionado));
    select.value = existe ? String(seleccionado) : '0';
  }

  function renderTablaTopEventos(eventos) {
    const tbody = document.getElementById('tablaTopEventosBody');
    if (!tbody) return;
    if (!eventos || !eventos.length) {
      tbody.innerHTML = '<tr><td colspan="8" class="empty-state">No hay eventos para los filtros seleccionados.</td></tr>';
      return;
    }

    tbody.innerHTML = eventos.map((ev) => {
      const cumple = ev.cumplimiento_cupo_minimo === 'Cumplido';
      const badgeHtml = cumple
        ? '<span class="badge badge-confirmado">Meta Cumplida</span>'
        : '<span class="badge badge-encurso">Bajo Mínimo</span>';

      return `
        <tr>
          <td><strong>${escapeHtml(ev.titulo)}</strong></td>
          <td>${escapeHtml(ev.categoria)}</td>
          <td>${Number(ev.cupo_maximo || 0)}</td>
          <td>${Number(ev.total_inscritos || 0)}</td>
          <td>${Number(ev.total_confirmados || 0)}</td>
          <td>${Number(ev.no_asistieron || 0)}</td>
          <td><strong>${Number(ev.porcentaje_ocupacion || 0)}%</strong></td>
          <td>${badgeHtml}</td>
        </tr>
      `;
    }).join('');
  }

  async function cargarDashboard() {
    const selectEvento = document.getElementById('dashEvento');
    const eventoSeleccionado = selectEvento ? selectEvento.value : '0';

    const params = new URLSearchParams({
      fecha_inicio: document.getElementById('dashFechaInicio').value,
      fecha_fin: document.getElementById('dashFechaFin').value,
      categoria: document.getElementById('dashCategoria').value,
      evento_id: eventoSeleccionado,
      estado: document.getElementById('dashEstado').value,
    });

    try {
      const json = await apiFetch(`../api/admin_dashboard.php?${params.toString()}`);
      if (!json.success) return;

      const { kpis, graficas, eventos_catalogo, top_eventos } = json.data;
      actualizarSelectorEventosDashboard(eventos_catalogo, eventoSeleccionado);

      document.getElementById('kpiRealizados').textContent = kpis.total_eventos_realizados;
      document.getElementById('kpiActivos').textContent = kpis.total_eventos_activos;
      document.getElementById('kpiInscritos').textContent = kpis.total_poblacion_inscrita;
      document.getElementById('kpiConfirmados').textContent = kpis.total_asistentes_confirmados;
      document.getElementById('kpiTasa').textContent = `${kpis.tasa_global_asistencia}%`;
      document.getElementById('kpiPromedio').textContent = kpis.promedio_asistentes_evento;

      document.getElementById('kpiOcupacion').textContent = `${kpis.tasa_ocupacion_cupos}%`;
      document.getElementById('kpiCumplimientoMinimo').textContent = `${kpis.eventos_cumplen_minimo} / ${kpis.total_eventos_filtrados} (${kpis.porcentaje_cumplimiento_minimo}%)`;
      document.getElementById('kpiAusentismo').textContent = `${kpis.tasa_ausentismo}%`;

      renderGraficas(graficas);
      renderTablaTopEventos(top_eventos);
    } catch (err) {
      showToast('Error al cargar datos del dashboard.', 'error');
    }
  }

  function renderGraficas(graficas) {
    if (state.charts.categoria) state.charts.categoria.destroy();
    if (state.charts.rol) state.charts.rol.destroy();
    if (state.charts.programa) state.charts.programa.destroy();
    if (state.charts.tendencia) state.charts.tendencia.destroy();

    const catData = graficas.por_categoria || [];
    state.charts.categoria = new Chart(document.getElementById('chartCategoria'), {
      type: 'bar',
      data: {
        labels: catData.map((c) => c.categoria),
        datasets: [
          {
            label: 'Total Inscritos',
            data: catData.map((c) => Number(c.inscritos)),
            backgroundColor: '#00482B',
            borderRadius: 6,
          },
          {
            label: 'Confirmados',
            data: catData.map((c) => Number(c.confirmados)),
            backgroundColor: '#E5BE01',
            borderRadius: 6,
          },
          {
            label: 'No Asistieron / Sin confirmar',
            data: catData.map((c) => Number(c.no_asistieron)),
            backgroundColor: '#D9534F',
            borderRadius: 6,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { position: 'bottom' } },
        scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
      },
    });

    const rolData = graficas.por_rol || [];
    state.charts.rol = new Chart(document.getElementById('chartRol'), {
      type: 'doughnut',
      data: {
        labels: rolData.map((r) => r.rol),
        datasets: [{
          data: rolData.map((r) => Number(r.total)),
          backgroundColor: ['#00482B', '#006837', '#F2C94C', '#1B6CA8'],
        }],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { position: 'bottom' } },
      },
    });

    const progData = graficas.por_programa || [];
    state.charts.programa = new Chart(document.getElementById('chartPrograma'), {
      type: 'bar',
      data: {
        labels: progData.map((p) => p.programa_academico),
        datasets: [{
          label: 'Asistentes Confirmados',
          data: progData.map((p) => Number(p.confirmados)),
          backgroundColor: '#00482B',
          borderRadius: 6,
        }],
      },
      options: {
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: { x: { beginAtZero: true, ticks: { precision: 0 } } },
      },
    });

    const tendData = graficas.tendencia_tiempo || [];
    state.charts.tendencia = new Chart(document.getElementById('chartTendencia'), {
      type: 'line',
      data: {
        labels: tendData.map((t) => t.fecha_evento),
        datasets: [
          {
            label: 'Inscritos',
            data: tendData.map((t) => Number(t.inscritos)),
            borderColor: '#00482B',
            backgroundColor: 'rgba(0, 72, 43, 0.14)',
            fill: true,
            tension: 0.3,
          },
          {
            label: 'Confirmados',
            data: tendData.map((t) => Number(t.confirmados)),
            borderColor: '#E5BE01',
            backgroundColor: 'rgba(229, 190, 1, 0.22)',
            fill: true,
            tension: 0.3,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { position: 'bottom' } },
        scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
      },
    });
  }

  function formatearFechaISO(dateObj) {
    const y = dateObj.getFullYear();
    const m = String(dateObj.getMonth() + 1).padStart(2, '0');
    const d = String(dateObj.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
  }

  document.getElementById('dashQuickFilters').addEventListener('click', (e) => {
    const btn = e.target.closest('.pill-btn');
    if (!btn) return;
    document.querySelectorAll('#dashQuickFilters .pill-btn').forEach((b) => b.classList.remove('active'));
    btn.classList.add('active');

    const range = btn.dataset.range;
    const inputInicio = document.getElementById('dashFechaInicio');
    const inputFin = document.getElementById('dashFechaFin');

    if (range === 'all') {
      inputInicio.value = '';
      inputFin.value = '';
    } else {
      const dias = Number(range);
      const hoy = new Date();
      const inicio = new Date(hoy);
      inicio.setDate(hoy.getDate() - dias);
      inputInicio.value = formatearFechaISO(inicio);
      inputFin.value = formatearFechaISO(hoy);
    }
    cargarDashboard();
  });

  document.getElementById('dashCategoria').addEventListener('change', () => {
    document.getElementById('dashEvento').value = '0';
    cargarDashboard();
  });
  document.getElementById('dashEvento').addEventListener('change', cargarDashboard);
  document.getElementById('dashEstado').addEventListener('change', cargarDashboard);
  document.getElementById('btnFiltrarDashboard').addEventListener('click', cargarDashboard);
  document.getElementById('btnLimpiarDashboard').addEventListener('click', () => {
    document.getElementById('dashFechaInicio').value = '';
    document.getElementById('dashFechaFin').value = '';
    document.getElementById('dashCategoria').value = 'Todos';
    document.getElementById('dashEvento').value = '0';
    document.getElementById('dashEstado').value = 'Todos';
    document.querySelectorAll('#dashQuickFilters .pill-btn').forEach((b) => {
      b.classList.toggle('active', b.dataset.range === 'all');
    });
    cargarDashboard();
  });

  // =========================================================================
  // 2. GESTIÓN DE EVENTOS (CRUD)
  // =========================================================================
  async function cargarEventosAdmin() {
    const params = new URLSearchParams({
      estado: document.getElementById('filtroEvEstado').value,
      categoria: document.getElementById('filtroEvCategoria').value,
      q: document.getElementById('filtroEvBuscar').value.trim(),
    });

    try {
      const json = await apiFetch(`../api/admin_eventos.php?${params.toString()}`);
      state.eventos = Array.isArray(json.data) ? json.data : [];
      renderTablaEventos(state.eventos);
      poblarSelectorEventos(state.eventos);
    } catch (err) {
      showToast('Error al cargar eventos.', 'error');
    }
  }

  function poblarSelectorEventos(eventos) {
    const select = document.getElementById('pobEventoSelect');
    const current = select.value;
    const activos = eventos.filter(
      (e) => e.estado !== 'Eliminado' && e.categoria !== 'Noticia' && e.categoria !== 'Novedad'
    );
    select.innerHTML = '<option value="0">Todos los eventos</option>' +
      activos.map((e) => `<option value="${e.evento_id}">${escapeHtml(e.titulo)} (${escapeHtml(e.estado)})</option>`).join('');
    if ([...select.options].some((o) => o.value === current)) {
      select.value = current;
    }
  }

  function badgeClass(estado) {
    if (estado === 'En Curso') return 'badge-encurso';
    if (estado === 'Finalizado') return 'badge-finalizado';
    if (estado === 'Eliminado') return 'badge-eliminado';
    return 'badge-activo';
  }

  function renderTablaEventos(eventos) {
    const tbody = document.getElementById('tbodyEventos');
    if (!eventos.length) {
      tbody.innerHTML = '<tr><td colspan="6">No hay eventos registrados para este filtro.</td></tr>';
      return;
    }

    tbody.innerHTML = eventos.map((ev) => `
      <tr>
        <td>
          <strong>${escapeHtml(ev.titulo)}</strong><br>
          <small style="color:var(--text-muted);">${escapeHtml(ev.lugar_modalidad)}</small>
        </td>
        <td><span class="badge badge-activo">${escapeHtml(ev.categoria)}</span></td>
        <td>${escapeHtml(ev.fecha_evento)}<br><small>${String(ev.hora_inicio).slice(0, 5)} - ${String(ev.hora_fin).slice(0, 5)}</small></td>
        <td>${ev.total_inscritos} / ${ev.total_confirmados} / ${ev.cupo_maximo}</td>
        <td>
          <select class="form-control js-estado-ev" data-id="${ev.evento_id}" style="padding:0.35rem 0.5rem; font-size:0.82rem;" ${ev.estado === 'Eliminado' ? 'disabled' : ''}>
            <option value="Activo" ${ev.estado === 'Activo' ? 'selected' : ''}>Activo</option>
            <option value="En Curso" ${ev.estado === 'En Curso' ? 'selected' : ''}>En Curso</option>
            <option value="Finalizado" ${ev.estado === 'Finalizado' ? 'selected' : ''}>Finalizado</option>
            ${ev.estado === 'Eliminado' ? '<option value="Eliminado" selected>Eliminado</option>' : ''}
          </select>
        </td>
        <td>
          <div class="toolbar-group">
            <button type="button" class="btn btn-outline btn-sm js-editar-ev" data-id="${ev.evento_id}">Editar</button>
            ${ev.estado !== 'Eliminado'
              ? `<button type="button" class="btn btn-danger btn-sm js-eliminar-ev" data-id="${ev.evento_id}" data-titulo="${escapeHtml(ev.titulo)}">Eliminar</button>`
              : `<span class="badge ${badgeClass(ev.estado)}">Histórico</span>`
            }
          </div>
        </td>
      </tr>
    `).join('');
  }

  document.getElementById('filtroEvEstado').addEventListener('change', cargarEventosAdmin);
  document.getElementById('filtroEvCategoria').addEventListener('change', cargarEventosAdmin);
  document.getElementById('filtroEvBuscar').addEventListener('input', cargarEventosAdmin);

  document.getElementById('btnNuevoEvento').addEventListener('click', () => {
    document.getElementById('formEvento').reset();
    document.getElementById('evId').value = '';
    document.getElementById('tituloModalEvento').textContent = 'Nuevo Evento Académico';
    document.getElementById('modalEvento').classList.add('open');
  });

  document.querySelectorAll('[data-close]').forEach((b) => {
    b.addEventListener('click', () => document.getElementById(b.dataset.close).classList.remove('open'));
  });

  document.getElementById('formEvento').addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = document.getElementById('evId').value;
    const payload = {
      id: id ? Number(id) : undefined,
      titulo: document.getElementById('evTitulo').value.trim(),
      categoria: document.getElementById('evCategoria').value,
      estado: document.getElementById('evEstado').value,
      fecha_evento: document.getElementById('evFecha').value,
      hora_inicio: document.getElementById('evHoraInicio').value,
      hora_fin: document.getElementById('evHoraFin').value,
      lugar_modalidad: document.getElementById('evLugar').value.trim(),
      ponentes: document.getElementById('evPonentes').value.trim(),
      cupo_minimo: Number(document.getElementById('evCupoMin').value),
      cupo_maximo: Number(document.getElementById('evCupoMax').value),
      resumen: document.getElementById('evResumen').value.trim(),
    };

    try {
      const json = await apiFetch('../api/admin_eventos.php', {
        method: id ? 'PUT' : 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      });

      if (json.success) {
        showToast(json.message, 'success');
        document.getElementById('modalEvento').classList.remove('open');
        cargarEventosAdmin();
      } else {
        showToast(json.message || 'Error al guardar el evento.', 'error');
      }
    } catch (err) {
      showToast('Error al guardar el evento.', 'error');
    }
  });

  document.getElementById('tbodyEventos').addEventListener('change', async (e) => {
    const sel = e.target.closest('.js-estado-ev');
    if (!sel) return;
    try {
      const json = await apiFetch('../api/admin_eventos.php', {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          action: 'cambiar_estado',
          id: Number(sel.dataset.id),
          estado: sel.value,
        }),
      });
      showToast(json.message, json.success ? 'success' : 'error');
    } catch (err) {
      showToast('No se pudo actualizar el estado.', 'error');
    }
  });

  document.getElementById('tbodyEventos').addEventListener('click', async (e) => {
    const btnEdit = e.target.closest('.js-editar-ev');
    if (btnEdit) {
      const ev = state.eventos.find((item) => Number(item.evento_id) === Number(btnEdit.dataset.id));
      if (!ev) return;
      document.getElementById('evId').value = ev.evento_id;
      document.getElementById('evTitulo').value = ev.titulo;
      document.getElementById('evCategoria').value = ev.categoria;
      document.getElementById('evEstado').value = ev.estado;
      document.getElementById('evFecha').value = ev.fecha_evento;
      document.getElementById('evHoraInicio').value = String(ev.hora_inicio).slice(0, 5);
      document.getElementById('evHoraFin').value = String(ev.hora_fin).slice(0, 5);
      document.getElementById('evLugar').value = ev.lugar_modalidad;
      document.getElementById('evPonentes').value = ev.ponentes;
      document.getElementById('evCupoMin').value = ev.cupo_minimo;
      document.getElementById('evCupoMax').value = ev.cupo_maximo;
      document.getElementById('evResumen').value = ev.resumen;
      document.getElementById('tituloModalEvento').textContent = 'Editar Evento Académico';
      document.getElementById('modalEvento').classList.add('open');
      return;
    }

    const btnDel = e.target.closest('.js-eliminar-ev');
    if (btnDel) {
      if (!confirm(`¿Deseas eliminar lógicamente el evento "${btnDel.dataset.titulo}"? Se ocultará del portal público conservando sus estadísticas.`)) {
        return;
      }
      try {
        const json = await apiFetch(`../api/admin_eventos.php?id=${btnDel.dataset.id}`, {
          method: 'DELETE',
        });
        showToast(json.message, json.success ? 'success' : 'error');
        cargarEventosAdmin();
      } catch (err) {
        showToast('Error al eliminar evento.', 'error');
      }
    }
  });

  // =========================================================================
  // 3. POBLACIÓN ASISTENTE & EXPORTACIÓN (SheetJS + jsPDF)
  // =========================================================================
  async function cargarPoblacion() {
    if (!state.eventos.length) {
      await cargarEventosAdmin();
    }

    const params = new URLSearchParams({
      evento_id: document.getElementById('pobEventoSelect').value,
      estado_asistencia: document.getElementById('pobEstadoSelect').value,
      q: document.getElementById('pobBuscar').value.trim(),
    });

    try {
      const json = await apiFetch(`../api/admin_poblacion.php?${params.toString()}`);
      if (!json.success) return;
      state.poblacion = json.data.participantes || [];
      renderTablaPoblacion(state.poblacion);
    } catch (err) {
      showToast('Error al cargar población asistente.', 'error');
    }
  }

  function renderTablaPoblacion(rows) {
    const tbody = document.getElementById('tbodyPoblacion');
    if (!rows.length) {
      tbody.innerHTML = '<tr><td colspan="6">No se encontraron participantes registrados.</td></tr>';
      return;
    }

    tbody.innerHTML = rows.map((r) => `
      <tr>
        <td>${escapeHtml(r.identificacion)}</td>
        <td><strong>${escapeHtml(r.nombre_completo)}</strong></td>
        <td>${escapeHtml(r.programa_academico)}</td>
        <td>${escapeHtml(r.rol)}</td>
        <td>${escapeHtml(r.evento_titulo)}</td>
        <td>
          <select class="form-control js-estado-asistencia" data-id="${r.inscripcion_id}" style="padding:0.35rem 0.5rem; font-size:0.82rem;">
            <option value="Inscrito" ${r.estado_asistencia === 'Inscrito' ? 'selected' : ''}>Inscrito</option>
            <option value="Confirmado" ${r.estado_asistencia === 'Confirmado' ? 'selected' : ''}>Confirmado</option>
            <option value="No asistió" ${r.estado_asistencia === 'No asistió' ? 'selected' : ''}>No asistió</option>
          </select>
        </td>
      </tr>
    `).join('');
  }

  document.getElementById('pobEventoSelect').addEventListener('change', cargarPoblacion);
  document.getElementById('pobEstadoSelect').addEventListener('change', cargarPoblacion);
  document.getElementById('pobBuscar').addEventListener('input', cargarPoblacion);

  document.getElementById('tbodyPoblacion').addEventListener('change', async (e) => {
    const sel = e.target.closest('.js-estado-asistencia');
    if (!sel) return;

    try {
      const json = await apiFetch('../api/admin_poblacion.php', {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          inscripcion_id: Number(sel.dataset.id),
          estado_asistencia: sel.value,
        }),
      });
      showToast(json.message, json.success ? 'success' : 'error');
    } catch (err) {
      showToast('Error al actualizar estado de asistencia.', 'error');
    }
  });

  document.getElementById('btnExportExcel').addEventListener('click', () => {
    if (!state.poblacion.length) {
      showToast('No hay registros para exportar.', 'error');
      return;
    }

    const rows = state.poblacion.map((r) => ({
      Identificación: r.identificacion,
      'Nombres completos': r.nombre_completo,
      'Programa académico': r.programa_academico,
      Rol: r.rol,
      Evento: r.evento_titulo,
      Estado: r.estado_asistencia,
      'Fecha Inscripción': r.fecha_inscripcion,
    }));

    const wb = XLSX.utils.book_new();
    const ws = XLSX.utils.json_to_sheet(rows);
    XLSX.utils.book_append_sheet(wb, ws, 'Poblacion_Asistente');
    XLSX.writeFile(wb, 'UDEC_Poblacion_Asistente.xlsx');
    showToast('Archivo Excel generado correctamente.', 'success');
  });

  document.getElementById('btnExportPdf').addEventListener('click', () => {
    if (!state.poblacion.length) {
      showToast('No hay registros para exportar.', 'error');
      return;
    }

    const { jsPDF } = window.jspdf;
    const doc = new jsPDF({ orientation: 'landscape' });

    doc.setFontSize(14);
    doc.setTextColor(0, 72, 43);
    doc.text('Universidad de Cundinamarca - Facultad de Ingeniería', 14, 15);
    doc.setFontSize(10);
    doc.setTextColor(80, 80, 80);
    doc.text('Reporte de Población Asistente a Eventos Académicos', 14, 22);

    const body = state.poblacion.map((r) => [
      r.identificacion,
      r.nombre_completo,
      r.programa_academico,
      r.rol,
      r.evento_titulo,
      r.estado_asistencia,
    ]);

    doc.autoTable({
      startY: 28,
      head: [['Identificación', 'Nombres completos', 'Programa académico', 'Rol', 'Evento', 'Estado']],
      body,
      headStyles: { fillColor: [0, 72, 43], textColor: [255, 255, 255] },
      alternateRowStyles: { fillColor: [245, 247, 246] },
      styles: { fontSize: 8.5 },
    });

    doc.save('UDEC_Reporte_Asistentes.pdf');
    showToast('Reporte PDF generado correctamente.', 'success');
  });

  // =========================================================================
  // 4. AUDITORÍA DE INGRESOS
  // =========================================================================
  async function cargarAuditoria() {
    const estado = document.getElementById('auditoriaFiltroEstado').value;
    const params = new URLSearchParams({ action: 'audit', estado });

    try {
      const json = await apiFetch(`../api/auth.php?${params.toString()}`);
      const rows = Array.isArray(json.data) ? json.data : [];
      const tbody = document.getElementById('tbodyAuditoria');

      if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="6">No hay registros de auditoría.</td></tr>';
        return;
      }

      tbody.innerHTML = rows.map((a) => `
        <tr>
          <td>${escapeHtml(a.fecha_hora_ingreso)}</td>
          <td><strong>${escapeHtml(a.usuario_intento)}</strong></td>
          <td>${escapeHtml(a.admin_nombre || 'No identificado')}</td>
          <td><code>${escapeHtml(a.ip_origen)}</code></td>
          <td>
            <span class="badge ${a.estado_intento === 'Exitoso' ? 'badge-confirmado' : 'badge-noasistio'}">
              ${escapeHtml(a.estado_intento)}
            </span>
          </td>
          <td>${escapeHtml(a.observacion)}</td>
        </tr>
      `).join('');
    } catch (err) {
      showToast('Error al cargar la auditoría.', 'error');
    }
  }

  document.getElementById('auditoriaFiltroEstado').addEventListener('change', cargarAuditoria);
  document.getElementById('btnRecargarAuditoria').addEventListener('click', cargarAuditoria);

  // Inicialización
  (async function init() {
    const ok = await verificarSesion();
    if (!ok) return;
    await cargarDashboard();
    await cargarEventosAdmin();
  })();
})();
