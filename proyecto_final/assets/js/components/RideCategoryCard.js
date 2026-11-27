/**
 * Componente RideCategoryCard
 * Muestra las categorías existentes de la app anfitriona (AutoX, Moto, Confort)
 * junto a la nueva categoría complementaria "Adaptado" (Larrey NEMT) con sus dos modalidades.
 *
 * Decisión de accesibilidad:
 * - Las dos modalidades principales ("Pedir ahora" y "Turno programado") aparecen como
 *   botones grandes (>58px) directamente en la tarjeta para evitar menús ocultos.
 */
export class RideCategoryCard {
  constructor(container, callbacks = {}) {
    this.container = container;
    this.callbacks = callbacks;
  }

  render(state) {
    const { activePassenger, originAddress, selectedCategory, hospitals } = state;
    const nearest = hospitals?.[0];

    this.container.innerHTML = `
      <div class="stepper" role="region" aria-label="Pasos para pedir viaje">
        <div class="step-pill is-current"><span class="step-num">1</span> Categoría</div>
        <div class="step-pill"><span class="step-num">2</span> Hospital</div>
        <div class="step-pill"><span class="step-num">3</span> Confirmar</div>
      </div>

      <div class="voice-box">
        <div>
          <strong>Asistente de voz accesible</strong>
          <div style="font-size: var(--text-xs); color: var(--text-secondary);">
            Decí o tocá qué necesitás hacer hoy sin escribir direcciones.
          </div>
        </div>
        <button type="button" class="btn btn-brand" id="btn-voice-listen" style="min-height: 48px;">
          🎙️ Escuchar comando
        </button>
        <div class="voice-chips" aria-label="Comandos rápidos por voz">
          <button type="button" class="voice-chip" data-voice-cmd="adaptado_ahora">
            "Quiero un Adaptado ahora"
          </button>
          <button type="button" class="voice-chip" data-voice-cmd="dialisis_recurrente">
            "Programar diálisis recurrente"
          </button>
          ${nearest ? `
            <button type="button" class="voice-chip" data-voice-cmd="hospital_cercano">
              "Ir a ${this.escape(nearest.nombre)}"
            </button>
          ` : ''}
        </div>
      </div>

      <div class="origin-box">
        <label for="input-origin-address">Punto de partida (ubicación habitual de ${this.escape(activePassenger?.nombre || 'pasajero')})</label>
        <input
          id="input-origin-address"
          type="text"
          class="input-accessible"
          value="${this.escape(originAddress)}"
          aria-describedby="origin-help"
        />
        <small id="origin-help" style="color: var(--text-muted); display:block; margin-top:0.3rem;">
          Precargado automáticamente para reducir pasos. Podés editarlo si salís desde otro lugar.
        </small>
      </div>

      <h2 class="section-heading" style="font-size: var(--text-lg); margin-bottom: 0.55rem;">
        Elegí categoría en MoviApp
      </h2>

      <!-- Categorías ya existentes de la app de transporte -->
      <div class="category-grid" role="group" aria-label="Categorías estándar de MoviApp">
        ${this.renderStandardCategory('autox', 'AutoX', 'Viaje urbano común', '$3.800 est.', selectedCategory)}
        ${this.renderStandardCategory('moto', 'Moto', 'Traslado rápido 1 persona', '$2.450 est.', selectedCategory)}
        ${this.renderStandardCategory('confort', 'Confort', 'Auto amplio sin rampa', '$5.100 est.', selectedCategory)}
      </div>

      <!-- Nueva categoría integrada: Adaptado (Larrey NEMT) -->
      <section class="category-adaptado-card" aria-labelledby="adaptado-title">
        <div class="adaptado-header">
          <div>
            <span class="badge badge-adaptado">♿ CATEGORÍA ADAPTADO · LARREY NEMT</span>
            <h3 id="adaptado-title" style="margin: 0.45rem 0 0.15rem; font-size: var(--text-xl);">
              Traslado médico asistido no crítico
            </h3>
          </div>
          <span class="badge badge-success">✓ Conductores certificados RCP</span>
        </div>

        <p style="margin: 0 0 0.5rem; font-size: var(--text-sm);">
          Vehículo amplio con <strong>rampa de pendiente suave</strong>, <strong>anclaje de 4 puntos</strong> para silla de ruedas,
          <strong>botiquín básico</strong> y conductor capacitado en asistencia y primeros auxilios.
        </p>
        <p style="margin: 0; font-size: var(--text-xs); color: var(--warning-text); font-weight: 700;">
          ⚠️ Alcance no crítico: no es una ambulancia ni reemplaza emergencias médicas (107 / 911).
        </p>

        <div class="modality-actions">
          <button type="button" class="btn btn-primary" id="btn-choose-demand">
            🚕 Pedir viaje ahora (Bajo demanda)
          </button>
          <button type="button" class="btn btn-secondary" id="btn-choose-scheduled">
            📅 Programar turno / Recurrente
          </button>
        </div>
      </section>
    `;

    this.bindEvents();
  }

  renderStandardCategory(id, title, desc, price, selectedCategory) {
    const isSelected = selectedCategory === id;
    return `
      <button
        type="button"
        class="category-card ${isSelected ? 'is-selected' : ''}"
        data-std-category="${id}"
        aria-pressed="${isSelected}"
      >
        <div>
          <strong style="font-size: var(--text-base); display:block;">${title}</strong>
          <span style="font-size: var(--text-xs); color: var(--text-muted);">${desc}</span>
        </div>
        <span style="font-weight: 800; color: var(--brand-primary); margin-top: 0.4rem;">${price}</span>
      </button>
    `;
  }

  bindEvents() {
    const originInput = this.container.querySelector('#input-origin-address');
    originInput?.addEventListener('input', (e) => {
      this.callbacks.onOriginChange?.(e.target.value);
    });

    this.container.querySelectorAll('[data-std-category]').forEach((btn) => {
      btn.addEventListener('click', () => {
        this.callbacks.onStandardCategoryNotice?.(btn.dataset.stdCategory);
      });
    });

    this.container.querySelector('#btn-choose-demand')?.addEventListener('click', () => {
      this.callbacks.onSelectModality?.('bajo_demanda');
    });

    this.container.querySelector('#btn-choose-scheduled')?.addEventListener('click', () => {
      this.callbacks.onSelectModality?.('programado');
    });

    this.container.querySelector('#btn-voice-listen')?.addEventListener('click', () => {
      this.callbacks.onVoiceListen?.();
    });

    this.container.querySelectorAll('[data-voice-cmd]').forEach((chip) => {
      chip.addEventListener('click', () => {
        this.callbacks.onVoiceCommand?.(chip.dataset.voiceCmd);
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
