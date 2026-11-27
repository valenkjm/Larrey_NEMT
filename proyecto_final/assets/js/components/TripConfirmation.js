/**
 * Componente TripConfirmation
 * Muestra antes de confirmar: conductor certificado asignado, verificación del vehículo
 * adaptado (rampa, anclaje 4 puntos, botiquín), costo/cobertura y consentimiento de privacidad.
 * También renderiza el estado de error controlado si no hay conductores disponibles.
 */
export class TripConfirmation {
  constructor(container, callbacks = {}) {
    this.container = container;
    this.callbacks = callbacks;
  }

  renderError(errorMessage) {
    this.container.innerHTML = `
      <div class="stepper">
        <div class="step-pill is-done"><span class="step-num">✓</span> Adaptado</div>
        <div class="step-pill is-done"><span class="step-num">✓</span> Hospital</div>
        <div class="step-pill is-current"><span class="step-num">!</span> Sin unidades</div>
      </div>

      <div class="error-state-card" role="alert">
        <h2 style="margin:0 0 0.5rem; font-size: var(--text-xl);">
          ⚠️ Sin conductores Adaptado disponibles ahora
        </h2>
        <p style="margin:0 0 1rem; font-size: var(--text-base);">
          ${this.escape(errorMessage)}
        </p>
        <p style="margin:0 0 1rem; font-size: var(--text-sm);">
          <strong>Recordatorio de seguridad:</strong> Si es una urgencia médica crítica, llamá de inmediato al <strong>107 / 911</strong>.
        </p>
        <div style="display:flex; flex-wrap:wrap; gap:0.75rem;">
          <button type="button" class="btn btn-primary" id="btn-retry-quote">
            🔄 Volver a intentar ahora
          </button>
          <button type="button" class="btn btn-secondary" id="btn-switch-scheduled">
            📅 Programar para un turno
          </button>
          <button type="button" class="btn btn-secondary" id="btn-error-back">
            ← Elegir otro hospital
          </button>
        </div>
      </div>
    `;

    this.container.querySelector('#btn-retry-quote')?.addEventListener('click', () => this.callbacks.onRetry?.());
    this.container.querySelector('#btn-switch-scheduled')?.addEventListener('click', () => this.callbacks.onSwitchToScheduled?.());
    this.container.querySelector('#btn-error-back')?.addEventListener('click', () => this.callbacks.onBack?.());
  }

  render(state) {
    const { quoteData, modality, scheduleState, mobilityFlags, activePassenger } = state;
    const { hospital, conductor_asignado: driver, cotizacion } = quoteData;

    const pagoEtiquetas = {
      pami: 'Convenio PAMI (100% cubierto)',
      obra_social: 'Obra Social (80% cubierto)',
      tarjeta: 'Tarjeta MoviApp',
      efectivo: 'Efectivo',
    };

    const scheduleSummary =
      modality === 'programado'
        ? `<div class="badge badge-info" style="margin-bottom:0.75rem;">
             📅 ${this.escape(scheduleState.motivo)} · ${scheduleState.fechaProgramada} a las ${scheduleState.horaProgramada} hs
             ${scheduleState.esRecurrente ? ` (Recurrente: ${this.escape(scheduleState.diasSeleccionados.join(', '))})` : ''}
           </div>`
        : `<div class="badge badge-adaptado" style="margin-bottom:0.75rem;">
             🚕 Salida inmediata (Bajo demanda no crítica)
           </div>`;

    this.container.innerHTML = `
      <div class="stepper" role="region" aria-label="Pasos para pedir viaje">
        <div class="step-pill is-done"><span class="step-num">✓</span> Adaptado</div>
        <div class="step-pill is-done"><span class="step-num">✓</span> Hospital</div>
        <div class="step-pill is-current"><span class="step-num">3</span> Confirmar</div>
      </div>

      <div style="display:flex; justify-content:space-between; align-items:center; gap:0.5rem; margin-bottom:0.75rem;">
        <h2 class="section-heading" style="margin:0;">Confirmá tu viaje Adaptado</h2>
        <button type="button" class="btn btn-secondary" id="btn-back-step2" style="min-height:48px;">
          ← Volver
        </button>
      </div>

      ${scheduleSummary}

      <div class="card" style="padding: 1rem; margin-bottom: 0.9rem;">
        <div style="font-size: var(--text-sm); color: var(--text-muted);">Destino seleccionado</div>
        <strong style="font-size: var(--text-lg); display:block;">🏥 ${this.escape(hospital.nombre)}</strong>
        <div style="font-size: var(--text-xs); color: var(--text-secondary);">
          ${this.escape(hospital.direccion)} · ${cotizacion.distancia_km} km · Llegada est. ${quoteData.duracion_estimada_min} min
        </div>
        <div style="margin-top:0.5rem; font-size: var(--text-xs); font-weight:700;">
          Asistencia solicitada:
          ${mobilityFlags.usaSillaRuedas ? '♿ Silla de ruedas' : 'Movilidad estándar'}
          ${mobilityFlags.requiereAsistencia ? ' · 🤝 Asistencia al caminar' : ''}
        </div>
      </div>

      <!-- Transparencia previa a confirmar: Conductor certificado y kit adaptado -->
      <div class="driver-verify-box" aria-label="Conductor y equipamiento verificado">
        <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:0.5rem;">
          <div>
            <div style="font-size: var(--text-xs); font-weight: 800; color: var(--adaptado-primary);">
              CONDUCTOR CERTIFICADO ASIGNADO
            </div>
            <strong style="font-size: var(--text-lg);">${this.escape(driver.nombre)}</strong>
            <div style="font-size: var(--text-sm); color: var(--text-secondary);">
              🚐 ${this.escape(driver.vehiculo_modelo)} · Patente <strong>${this.escape(driver.patente)}</strong>
            </div>
          </div>
          <div style="text-align:right;">
            <div class="badge badge-success">★ ${Number(driver.calificacion_promedio).toFixed(2)}</div>
            <div style="font-size: var(--text-xs); color: var(--text-muted); margin-top:0.25rem;">
              ${driver.viajes_adaptados_realizados} viajes Adaptado
            </div>
          </div>
        </div>

        <ul class="verify-checklist">
          <li>✓ Formación Primeros Auxilios / RCP (vence ${this.escape(driver.fecha_vencimiento_cert || '2027')})</li>
          <li>✓ Vehículo con espacio para silla de ruedas</li>
          <li>✓ Rampa de pendiente suave</li>
          <li>✓ Anclaje de 4 puntos + Botiquín básico</li>
        </ul>
        <p style="margin:0.6rem 0 0; font-size: var(--text-xs); color: var(--text-muted);">
          ${this.escape(quoteData.kit_info)}
        </p>
      </div>

      <div class="fare-box">
        <div class="fare-row">
          <span>Tarifa base traslado asistido</span>
          <strong>$${Number(cotizacion.tarifa_base).toLocaleString('es-AR')}</strong>
        </div>
        <div class="fare-row">
          <span>Incentivo conductor certificado (+10%)</span>
          <strong>$${Number(cotizacion.bono_conductor).toLocaleString('es-AR')}</strong>
        </div>
        <div class="fare-row">
          <span>Medio seleccionado: ${pagoEtiquetas[cotizacion.metodo_pago] || cotizacion.metodo_pago}</span>
          <strong>-${cotizacion.cobertura_pct}%</strong>
        </div>
        <div class="fare-row fare-total">
          <span>Total a pagar por el usuario</span>
          <span style="color: var(--adaptado-primary);">$${Number(cotizacion.monto_final_usuario).toLocaleString('es-AR')}</span>
        </div>
      </div>

      <label class="check-tile" style="margin-bottom: 1rem;">
        <input type="checkbox" id="chk-privacy-consent" checked />
        <span style="font-size: var(--text-xs);">
          Consentimiento explícito: autorizo compartir únicamente mi contacto de emergencia
          (${this.escape(activePassenger?.contacto_emergencia_nombre)}) y preferencia básica de movilidad para asistir este viaje.
        </span>
      </label>

      <button type="button" class="btn btn-primary btn-block" id="btn-confirm-trip">
        ✓ Confirmar viaje Adaptado
      </button>
    `;

    this.bindEvents();
  }

  bindEvents() {
    this.container.querySelector('#btn-back-step2')?.addEventListener('click', () => {
      this.callbacks.onBack?.();
    });

    this.container.querySelector('#btn-confirm-trip')?.addEventListener('click', () => {
      const consent = this.container.querySelector('#chk-privacy-consent')?.checked ?? false;
      this.callbacks.onConfirm?.(consent);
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
