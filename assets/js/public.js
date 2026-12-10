/**
 * Portal Público - Micrositio de Eventos Académicos UDEC
 * Comunicación asíncrona 100% con fetch() hacia api/eventos_publico.php y api/inscripciones.php
 */

'use strict';

(function () {
  const state = {
    tipo: 'actuales', // 'actuales' | 'pasados'
    categoria: 'Todos',
    q: '',
    eventos: [],
    publicaciones: new Map(),
    serverOffsetMs: 0,
  };

  const els = {
    navToggle: document.getElementById('navToggle'),
    navLinks: document.getElementById('navLinks'),
    btnActuales: document.getElementById('btnEventosActuales'),
    btnPasados: document.getElementById('btnEventosPasados'),
    tituloSeccion: document.getElementById('tituloSeccionEventos'),
    subtituloSeccion: document.getElementById('subtituloSeccionEventos'),
    categoryPills: document.getElementById('categoryPills'),
    searchInput: document.getElementById('searchInput'),
    eventsGrid: document.getElementById('eventsGrid'),
    noticiasGrid: document.getElementById('noticiasGrid'),
    novedadesGrid: document.getElementById('novedadesGrid'),
    heroTotalEventos: document.getElementById('heroTotalEventos'),
    heroEnCurso: document.getElementById('heroEnCurso'),
    heroCuposDisponibles: document.getElementById('heroCuposDisponibles'),
    heroTotalInscritos: document.getElementById('heroTotalInscritos'),
    kpiPublicEventos: document.getElementById('kpiPublicEventos'),
    kpiPublicInscritos: document.getElementById('kpiPublicInscritos'),
    kpiPublicConfirmados: document.getElementById('kpiPublicConfirmados'),
    kpiPublicIndice: document.getElementById('kpiPublicIndice'),
    kpiPublicIndiceBar: document.getElementById('kpiPublicIndiceBar'),
    kpiPublicCategoriaTop: document.getElementById('kpiPublicCategoriaTop'),
    kpiPublicCategoriaSub: document.getElementById('kpiPublicCategoriaSub'),
    formInscripcion: document.getElementById('formInscripcion'),
    formConfirmar: document.getElementById('formConfirmar'),
    toastContainer: document.getElementById('toastContainer'),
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
    const toast = document.createElement('div');
    toast.className = `toast toast-${type}`;
    toast.textContent = message;
    els.toastContainer.appendChild(toast);
    setTimeout(() => toast.remove(), 4200);
  }

  function openModal(id) {
    const modal = document.getElementById(id);
    if (modal) modal.classList.add('open');
  }

  function closeModal(id) {
    const modal = document.getElementById(id);
    if (modal) modal.classList.remove('open');
  }

  function formatTime(timeStr) {
    return String(timeStr || '').slice(0, 5);
  }

  function badgeEstadoClass(estado) {
    if (estado === 'En Curso') return 'badge-encurso';
    if (estado === 'Finalizado') return 'badge-finalizado';
    return 'badge-activo';
  }

  async function cargarEventos() {
    els.eventsGrid.innerHTML = '<div class="empty-state">Consultando eventos académicos...</div>';

    const params = new URLSearchParams({
      tipo: state.tipo,
      categoria: state.categoria,
      q: state.q,
    });

    try {
      const res = await fetch(`api/eventos_publico.php?${params.toString()}`);
      const json = await res.json();

      if (!json.success) {
        els.eventsGrid.innerHTML = `<div class="empty-state">${escapeHtml(json.message)}</div>`;
        return;
      }

      state.eventos = Array.isArray(json.data) ? json.data : [];
      if (state.eventos.length && state.eventos[0].server_now_ts) {
        state.serverOffsetMs = (Number(state.eventos[0].server_now_ts) * 1000) - Date.now();
      }
      renderEventos(state.eventos);
      actualizarHeroStats(state.eventos);
    } catch (error) {
      els.eventsGrid.innerHTML = '<div class="empty-state">No fue posible conectar con el servidor de eventos.</div>';
    }
  }

  function actualizarHeroStats(eventos) {
    const enCurso = eventos.filter((e) => e.estado === 'En Curso').length;
    const cupos = eventos.reduce((acc, e) => acc + Number(e.cupos_disponibles || 0), 0);
    const inscritos = eventos.reduce((acc, e) => acc + Number(e.total_inscritos || 0), 0);

    els.heroTotalEventos.textContent = String(eventos.length);
    els.heroEnCurso.textContent = String(enCurso);
    els.heroCuposDisponibles.textContent = String(cupos);
    els.heroTotalInscritos.textContent = String(inscritos);
  }

  function estaEnVentanaConfirmacion(ev) {
    if (!ev || ev.estado === 'Eliminado' || ev.estado === 'Finalizado') {
      return false;
    }
    const inicioTs = Number(ev.confirmacion_inicio_ts || 0);
    const finTs = Number(ev.confirmacion_fin_ts || 0);
    if (inicioTs > 0 && finTs > 0) {
      const ahoraMs = Date.now() + state.serverOffsetMs;
      return ahoraMs >= inicioTs * 1000 && ahoraMs <= finTs * 1000;
    }
    return Boolean(ev.confirmacion_habilitada);
  }

  function renderEventos(eventos) {
    if (!eventos.length) {
      els.eventsGrid.innerHTML = '<div class="empty-state">No se encontraron eventos para los filtros seleccionados.</div>';
      return;
    }

    els.eventsGrid.innerHTML = eventos.map((ev) => {
      const max = Number(ev.cupo_maximo || 1);
      const ins = Number(ev.total_inscritos || 0);
      const disp = Number(ev.cupos_disponibles || 0);
      const pct = Math.min(100, Math.round((ins / max) * 100));
      const puedeConfirmar = estaEnVentanaConfirmacion(ev);

      let botones = '';
      if (ev.estado === 'Activo' || ev.estado === 'En Curso') {
        const disabledAttr = disp <= 0 ? 'disabled' : '';
        const textoInscribir = disp <= 0 ? 'Cupo Completo' : 'Inscribirme';
        botones += `<button type="button" class="btn btn-primary btn-sm js-inscribir" data-id="${ev.evento_id}" data-titulo="${escapeHtml(ev.titulo)}" ${disabledAttr}>${textoInscribir}</button>`;
      }
      if (puedeConfirmar) {
        botones += `<button type="button" class="btn btn-yellow btn-sm js-confirmar" data-id="${ev.evento_id}" data-titulo="${escapeHtml(ev.titulo)}">Confirmar Participación</button>`;
      }
      if (ev.estado === 'Finalizado') {
        botones = `<span style="font-size:0.82rem; color:var(--text-muted); font-weight:600;">Evento finalizado · ${Number(ev.total_confirmados || 0)} asistentes confirmados</span>`;
      }

      return `
        <article class="event-card">
          <div class="event-card-top">
            <span class="badge badge-cat">${escapeHtml(ev.categoria)}</span>
            <span class="badge ${badgeEstadoClass(ev.estado)}">${escapeHtml(ev.estado)}</span>
          </div>
          <div class="event-card-body">
            <h3>${escapeHtml(ev.titulo)}</h3>
            <div class="event-meta">
              <span><strong>Fecha:</strong> ${escapeHtml(ev.fecha_evento)} · ${formatTime(ev.hora_inicio)} - ${formatTime(ev.hora_fin)}</span>
              <span><strong>Lugar / Modalidad:</strong> ${escapeHtml(ev.lugar_modalidad)}</span>
              <span><strong>Ponentes:</strong> ${escapeHtml(ev.ponentes)}</span>
            </div>
            <p class="event-summary">${escapeHtml(ev.resumen)}</p>
            <div class="quota-box">
              <div class="quota-header">
                <span>Inscritos: ${ins} / ${max}</span>
                <span>Disponibles: ${disp}</span>
              </div>
              <div class="progress-track">
                <div class="progress-fill" style="width:${pct}%"></div>
              </div>
            </div>
          </div>
          <div class="event-card-actions">
            ${botones}
          </div>
        </article>
      `;
    }).join('');
  }

  async function cargarKpisPublicos() {
    const errEl = document.getElementById('kpiPublicError');
    if (errEl) {
      errEl.style.display = 'none';
      errEl.textContent = '';
    }

    try {
      const res = await fetch('api/eventos_publico.php?action=kpis');
      const json = await res.json();
      if (!json.success || !json.data) {
        throw new Error(json.message || 'No fue posible obtener los indicadores.');
      }

      const d = json.data;
      const indice = Math.min(100, Math.max(0, Number(d.indice_participacion || 0)));

      if (els.kpiPublicEventos) els.kpiPublicEventos.textContent = String(d.total_eventos ?? 0);
      const evHint = document.getElementById('kpiPublicEventosHint');
      if (evHint) {
        evHint.textContent = `${Number(d.total_eventos_realizados ?? 0)} realizados · ${Number(d.total_eventos_activos ?? 0)} activos`;
      }
      if (els.kpiPublicInscritos) els.kpiPublicInscritos.textContent = String(d.total_inscritos ?? 0);
      if (els.kpiPublicConfirmados) els.kpiPublicConfirmados.textContent = String(d.total_confirmados ?? 0);
      if (els.kpiPublicIndice) els.kpiPublicIndice.textContent = `${indice}%`;
      if (els.kpiPublicIndiceBar) els.kpiPublicIndiceBar.style.width = `${indice}%`;
      if (els.kpiPublicCategoriaTop) els.kpiPublicCategoriaTop.textContent = d.categoria_top || 'Sin confirmaciones';
      if (els.kpiPublicCategoriaSub) {
        const conf = Number(d.categoria_top_confirmados || 0);
        els.kpiPublicCategoriaSub.textContent = `${conf} ${conf === 1 ? 'asistente confirmado' : 'asistentes confirmados'}`;
      }
    } catch (err) {
      if (errEl) {
        errEl.textContent = 'No fue posible cargar los indicadores de participación en este momento.';
        errEl.style.display = 'block';
      }
    }
  }

  function truncateText(text, maxLen = 145) {
    const str = String(text || '').trim();
    if (str.length <= maxLen) return str;
    return `${str.slice(0, maxLen).trim()}...`;
  }

  function abrirDetallePublicacion(id) {
    const item = state.publicaciones.get(String(id));
    if (!item) return;
    document.getElementById('detalleTitulo').textContent = item.titulo || 'Detalle';
    const badge = document.getElementById('detalleCategoria');
    badge.textContent = item.categoria || 'Publicación';
    badge.className = `badge ${item.categoria === 'Novedad' ? 'badge-encurso' : 'badge-activo'}`;
    document.getElementById('detalleFecha').textContent = `Publicado: ${item.fecha_evento || ''}`;
    document.getElementById('detalleResumen').textContent = item.resumen || '';
    document.getElementById('detalleResponsable').textContent = item.ponentes || 'Facultad de Ingeniería UDEC';
    document.getElementById('detalleLugar').textContent = item.lugar_modalidad || 'Universidad de Cundinamarca';
    openModal('modalDetallePublicacion');
  }

  async function cargarNoticiasYNovedades(tipo, container) {
    try {
      const res = await fetch(`api/eventos_publico.php?tipo=${encodeURIComponent(tipo)}`);
      const json = await res.json();
      const items = json.success && Array.isArray(json.data) ? json.data : [];

      if (!items.length) {
        container.innerHTML = '<div class="empty-state">No hay publicaciones disponibles en esta sección.</div>';
        return;
      }

      container.innerHTML = items.map((item) => {
        state.publicaciones.set(String(item.evento_id), item);
        const esNovedad = item.categoria === 'Novedad';
        const cardClass = esNovedad ? 'news-card news-card-novedad' : 'news-card';
        const badgeClass = esNovedad ? 'badge-encurso' : 'badge-activo';

        return `
          <article class="${cardClass}">
            <div>
              <div class="news-card-meta">
                <span class="badge ${badgeClass}">${escapeHtml(item.categoria)}</span>
                <span class="news-card-date">${escapeHtml(item.fecha_evento)}</span>
              </div>
              <h3>${escapeHtml(item.titulo)}</h3>
              <p>${escapeHtml(truncateText(item.resumen, 150))}</p>
            </div>
            <div class="news-card-footer">
              <span><strong>${escapeHtml(item.ponentes)}</strong></span>
              <button type="button" class="btn btn-outline btn-sm js-leer-mas" data-id="${escapeHtml(item.evento_id)}">Leer más</button>
            </div>
          </article>
        `;
      }).join('');
    } catch (err) {
      container.innerHTML = '<div class="empty-state">Error al cargar la información.</div>';
    }
  }

  // Eventos de UI
  els.navToggle.addEventListener('click', () => {
    els.navLinks.classList.toggle('open');
  });

  els.btnActuales.addEventListener('click', () => {
    state.tipo = 'actuales';
    els.btnActuales.classList.add('active');
    els.btnPasados.classList.remove('active');
    els.tituloSeccion.textContent = 'Eventos Actuales y Próximos';
    els.subtituloSeccion.textContent = 'Inscríbete en eventos activos o confirma tu asistencia en eventos en curso.';
    cargarEventos();
    document.getElementById('eventos').scrollIntoView({ behavior: 'smooth' });
  });

  els.btnPasados.addEventListener('click', () => {
    state.tipo = 'pasados';
    els.btnPasados.classList.add('active');
    els.btnActuales.classList.remove('active');
    els.tituloSeccion.textContent = 'Eventos Pasados (Histórico)';
    els.subtituloSeccion.textContent = 'Consulta la memoria académica y resultados de asistencia de eventos finalizados.';
    cargarEventos();
    document.getElementById('eventos').scrollIntoView({ behavior: 'smooth' });
  });

  els.categoryPills.addEventListener('click', (e) => {
    const btn = e.target.closest('.pill-btn');
    if (!btn) return;
    els.categoryPills.querySelectorAll('.pill-btn').forEach((b) => b.classList.remove('active'));
    btn.classList.add('active');
    state.categoria = btn.dataset.cat || 'Todos';
    cargarEventos();
  });

  let searchTimer = null;
  els.searchInput.addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
      state.q = els.searchInput.value.trim();
      cargarEventos();
    }, 300);
  });

  // Delegación para botones de tarjetas
  els.eventsGrid.addEventListener('click', (e) => {
    const btnIns = e.target.closest('.js-inscribir');
    if (btnIns) {
      document.getElementById('insEventoId').value = btnIns.dataset.id;
      document.getElementById('insEventoNombre').textContent = btnIns.dataset.titulo;
      els.formInscripcion.reset();
      document.getElementById('insEventoId').value = btnIns.dataset.id;
      openModal('modalInscripcion');
      return;
    }

    const btnConf = e.target.closest('.js-confirmar');
    if (btnConf) {
      document.getElementById('confEventoId').value = btnConf.dataset.id;
      document.getElementById('confEventoNombre').textContent = btnConf.dataset.titulo;
      els.formConfirmar.reset();
      document.getElementById('confEventoId').value = btnConf.dataset.id;
      openModal('modalConfirmar');
    }
  });

  // Cierre de modales
  document.querySelectorAll('[data-close]').forEach((btn) => {
    btn.addEventListener('click', () => closeModal(btn.dataset.close));
  });

  // Acordeón FAQ
  document.getElementById('faqList').addEventListener('click', (e) => {
    const qBtn = e.target.closest('.faq-question');
    if (!qBtn) return;
    const item = qBtn.closest('.faq-item');
    item.classList.toggle('open');
  });

  // Envío de Inscripción
  els.formInscripcion.addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = document.getElementById('btnSubmitInscripcion');
    btn.disabled = true;
    btn.textContent = 'Registrando...';

    try {
      const payload = {
        action: 'inscribir',
        evento_id: Number(document.getElementById('insEventoId').value),
        identificacion: document.getElementById('insIdentificacion').value.trim(),
        nombre_completo: document.getElementById('insNombre').value.trim(),
        programa_academico: document.getElementById('insPrograma').value.trim(),
        rol: document.getElementById('insRol').value,
      };

      const res = await fetch('api/inscripciones.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      });
      const json = await res.json();

      if (json.success) {
        showToast(json.message, 'success');
        closeModal('modalInscripcion');
        cargarEventos();
        cargarKpisPublicos();
      } else {
        showToast(json.message || 'No se pudo completar la inscripción.', 'error');
      }
    } catch (err) {
      showToast('Error de red al procesar la inscripción.', 'error');
    } finally {
      btn.disabled = false;
      btn.textContent = 'Registrar Inscripción';
    }
  });

  // Envío de Confirmación de Participación
  els.formConfirmar.addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = document.getElementById('btnSubmitConfirmar');
    btn.disabled = true;
    btn.textContent = 'Confirmando...';

    try {
      const payload = {
        action: 'confirmar',
        evento_id: Number(document.getElementById('confEventoId').value),
        identificacion: document.getElementById('confIdentificacion').value.trim(),
      };

      const res = await fetch('api/inscripciones.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      });
      const json = await res.json();

      if (json.success) {
        showToast(json.message, 'success');
        closeModal('modalConfirmar');
        cargarEventos();
        cargarKpisPublicos();
      } else {
        showToast(json.message || 'No fue posible confirmar la asistencia.', 'error');
      }
    } catch (err) {
      showToast('Error de red al confirmar participación.', 'error');
    } finally {
      btn.disabled = false;
      btn.textContent = 'Confirmar Asistencia';
    }
  });

  // Delegación para "Leer más" en Noticias y Novedades
  [els.noticiasGrid, els.novedadesGrid].forEach((grid) => {
    if (!grid) return;
    grid.addEventListener('click', (e) => {
      const btn = e.target.closest('.js-leer-mas');
      if (btn) {
        abrirDetallePublicacion(btn.dataset.id);
      }
    });
  });

  // Actualiza automáticamente la visibilidad del botón Confirmar Participación cada 15s
  setInterval(() => {
    if (state.eventos.length) {
      renderEventos(state.eventos);
    }
  }, 15000);

  // Inicialización
  cargarEventos();
  cargarKpisPublicos();
  cargarNoticiasYNovedades('noticias', els.noticiasGrid);
  cargarNoticiasYNovedades('novedades', els.novedadesGrid);
})();
