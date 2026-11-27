/**
 * Componente SchedulePicker
 * Permite configurar un turno único o recurrente (ej. diálisis Lun/Mié/Vie 09:00)
 * con botones grandes y días seleccionables sin teclados complejos.
 */
export class SchedulePicker {
  constructor(container, callbacks = {}) {
    this.container = container;
    this.callbacks = callbacks;
    this.days = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
  }

  render(scheduleState) {
    const { esRecurrente, diasSeleccionados, horaProgramada, fechaProgramada, motivo } = scheduleState;
    const selectedSet = new Set(diasSeleccionados || ['Lun', 'Mié', 'Vie']);

    this.container.innerHTML = `
      <div class="card" style="margin-bottom: 1rem; border-color: var(--adaptado-border); background: var(--bg-subtle);">
        <h3 style="margin: 0 0 0.5rem; font-size: var(--text-lg);">📅 Configurar traslado programado</h3>

        <div class="check-grid" style="margin-top: 0.4rem;">
          <label class="check-tile">
            <input type="checkbox" id="chk-es-recurrente" ${esRecurrente ? 'checked' : ''} />
            <span>Repetir semanalmente (ej. Diálisis / Quimio)</span>
          </label>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 0.75rem; margin-bottom: 0.75rem;">
          <div>
            <label for="select-motivo" style="display:block; font-weight:700; font-size: var(--text-sm); margin-bottom:0.25rem;">
              Motivo del turno
            </label>
            <select id="select-motivo" class="input-accessible">
              ${['Sesión de Diálisis', 'Quimioterapia ambulatoria', 'Control médico', 'Alta hospitalaria', 'Rehabilitación']
                .map((m) => `<option value="${m}" ${motivo === m ? 'selected' : ''}>${m}</option>`)
                .join('')}
            </select>
          </div>

          <div>
            <label for="input-fecha-prog" style="display:block; font-weight:700; font-size: var(--text-sm); margin-bottom:0.25rem;">
              Próxima fecha
            </label>
            <input id="input-fecha-prog" type="date" class="input-accessible" value="${fechaProgramada}" />
          </div>

          <div>
            <label for="input-hora-prog" style="display:block; font-weight:700; font-size: var(--text-sm); margin-bottom:0.25rem;">
              Hora del turno
            </label>
            <input id="input-hora-prog" type="time" class="input-accessible" value="${horaProgramada}" />
          </div>
        </div>

        <div id="recurring-days-wrap" ${esRecurrente ? '' : 'hidden'}>
          <span style="display:block; font-weight:700; font-size: var(--text-sm);">
            Días que se repite automáticamente:
          </span>
          <div class="days-row" role="group" aria-label="Días de la semana del turno recurrente">
            ${this.days
              .map(
                (day) => `
                  <button
                    type="button"
                    class="day-btn"
                    data-day="${day}"
                    aria-pressed="${selectedSet.has(day)}"
                  >${day}</button>
                `
              )
              .join('')}
          </div>
        </div>
      </div>
    `;

    this.bindEvents(scheduleState);
  }

  bindEvents(scheduleState) {
    this.container.querySelector('#chk-es-recurrente')?.addEventListener('change', (e) => {
      scheduleState.esRecurrente = e.target.checked;
      const wrap = this.container.querySelector('#recurring-days-wrap');
      if (wrap) wrap.hidden = !e.target.checked;
      this.callbacks.onChange?.(scheduleState);
    });

    this.container.querySelector('#select-motivo')?.addEventListener('change', (e) => {
      scheduleState.motivo = e.target.value;
      this.callbacks.onChange?.(scheduleState);
    });

    this.container.querySelector('#input-fecha-prog')?.addEventListener('change', (e) => {
      scheduleState.fechaProgramada = e.target.value;
      this.callbacks.onChange?.(scheduleState);
    });

    this.container.querySelector('#input-hora-prog')?.addEventListener('change', (e) => {
      scheduleState.horaProgramada = e.target.value;
      this.callbacks.onChange?.(scheduleState);
    });

    this.container.querySelectorAll('[data-day]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const day = btn.dataset.day;
        const set = new Set(scheduleState.diasSeleccionados || []);
        if (set.has(day)) {
          if (set.size > 1) set.delete(day);
        } else {
          set.add(day);
        }
        scheduleState.diasSeleccionados = this.days.filter((d) => set.has(d));
        btn.setAttribute('aria-pressed', String(set.has(day)));
        this.callbacks.onChange?.(scheduleState);
      });
    });
  }
}
