import { SchedulePicker } from './SchedulePicker.js';

/**
 * Componente HospitalList
 * Muestra la lista rápida de hospitales cercanos geolocalizados para elegir destino
 * con 1 solo toque, sin exigir escribir direcciones complejas.
 *
 * Decisión de accesibilidad:
 * - Cada tarjeta mide >= 82px de alto con contraste alto y distancia/ETA claros.
 * - Solo pide preferencias genéricas y no sensibles ("usa silla de ruedas").
 */
export class HospitalList {
  constructor(container, callbacks = {}) {
    this.container = container;
    this.callbacks = callbacks;
  }

  render(state) {
    const {
      hospitals,
      modality,
      paymentMethod,
      mobilityFlags,
      scheduleState,
      activePassenger,
      isFamilyRequest,
    } = state;

    const modalidadLabel =
      modality === 'programado'
        ? 'Turno programado / recurrente'
        : 'Viaje ahora (Bajo demanda no crítica)';

    this.container.innerHTML = `
      <div class="stepper" role="region" aria-label="Pasos para pedir viaje">
        <div class="step-pill is-done"><span class="step-num">✓</span> Adaptado</div>
        <div class="step-pill is-current"><span class="step-num">2</span> Hospital</div>
        <div class="step-pill"><span class="step-num">3</span> Confirmar</div>
      </div>

      <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:0.5rem; margin-bottom:0.85rem;">
        <div>
          <span class="badge badge-adaptado">${modalidadLabel}</span>
          ${isFamilyRequest ? `<span class="badge badge-info">👨‍👩‍👧 Pidiendo para ${this.escape(activePassenger?.nombre)}</span>` : ''}
        </div>
        <button type="button" class="btn btn-secondary" id="btn-back-step1" style="min-height: 48px;">
          ← Cambiar modalidad
        </button>
      </div>

      <div id="schedule-picker-mount"></div>

      <!-- Preferencias simples no sensibles y método de pago -->
      <div class="card" style="margin-bottom: 1rem;">
        <h3 style="margin:0 0 0.4rem; font-size: var(--text-lg);">Asistencia necesaria y medio de pago</h3>
        <div class="check-grid">
          <label class="check-tile">
            <input type="checkbox" id="chk-silla-ruedas" ${mobilityFlags.usaSillaRuedas ? 'checked' : ''} />
            <span>♿ Usa silla de ruedas (requiere rampa y anclaje)</span>
          </label>
          <label class="check-tile">
            <input type="checkbox" id="chk-asistencia-caminar" ${mobilityFlags.requiereAsistencia ? 'checked' : ''} />
            <span>🤝 Requiere asistencia para caminar</span>
          </label>
        </div>

        <label for="select-payment" style="display:block; font-weight:700; font-size: var(--text-sm); margin-bottom:0.35rem;">
          Medio de pago / Cobertura médica
        </label>
        <select id="select-payment" class="select-accessible" style="width:100%;">
          <option value="pami" ${paymentMethod === 'pami' ? 'selected' : ''}>Convenio PAMI (Cobertura 100% del traslado)</option>
          <option value="obra_social" ${paymentMethod === 'obra_social' ? 'selected' : ''}>Obra Social adherida (Cobertura 80%)</option>
          <option value="tarjeta" ${paymentMethod === 'tarjeta' ? 'selected' : ''}>Tarjeta registrada en MoviApp</option>
          <option value="efectivo" ${paymentMethod === 'efectivo' ? 'selected' : ''}>Efectivo al finalizar</option>
        </select>
      </div>

      <h2 class="section-heading" style="font-size: var(--text-xl);">
        🏥 Tocá el hospital o centro de salud cercano
      </h2>
      <p class="section-lead">Ordenados del más cercano al más lejano según tu punto de partida.</p>

      <div class="hospital-list" role="list">
        ${hospitals
          .map(
            (h) => `
              <button
                type="button"
                class="hospital-card"
                data-hospital-id="${this.escape(h.id)}"
                role="listitem"
              >
                <div style="flex:1; min-width: 220px;">
                  <span class="hospital-name">${this.escape(h.nombre)}</span>
                  <span class="hospital-meta">📍 ${this.escape(h.direccion)} · ${this.escape(h.especialidades_destacadas)}</span>
                  <span class="badge badge-success" style="margin-top:0.4rem;">♿ Acceso con rampa verificado</span>
                </div>
                <div class="hospital-eta">
                  <div style="font-size: var(--text-lg);">~${h.eta_estimado_min} min</div>
                  <div style="font-size: var(--text-xs); color: var(--text-muted);">${h.distancia_km} km</div>
                </div>
              </button>
            `
          )
          .join('')}
      </div>
    `;

    if (modality === 'programado') {
      const mount = this.container.querySelector('#schedule-picker-mount');
      const picker = new SchedulePicker(mount, {
        onChange: (updated) => this.callbacks.onScheduleChange?.(updated),
      });
      picker.render(scheduleState);
    }

    this.bindEvents();
  }

  bindEvents() {
    this.container.querySelector('#btn-back-step1')?.addEventListener('click', () => {
      this.callbacks.onBack?.();
    });

    this.container.querySelector('#chk-silla-ruedas')?.addEventListener('change', (e) => {
      this.callbacks.onMobilityChange?.('usaSillaRuedas', e.target.checked);
    });

    this.container.querySelector('#chk-asistencia-caminar')?.addEventListener('change', (e) => {
      this.callbacks.onMobilityChange?.('requiereAsistencia', e.target.checked);
    });

    this.container.querySelector('#select-payment')?.addEventListener('change', (e) => {
      this.callbacks.onPaymentChange?.(e.target.value);
    });

    this.container.querySelectorAll('[data-hospital-id]').forEach((card) => {
      card.addEventListener('click', () => {
        this.callbacks.onSelectHospital?.(card.dataset.hospitalId);
      });
    });
  }

  escape(str) {
    return String(str ?? '')
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;')
      .replaceAll('"', '&quot;');
  }
}
