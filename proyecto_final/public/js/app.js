/**
 * app.js - Cliente JavaScript Larrey NEMT
 * Funciones reutilizables para consumir la API PHP.
 */

const API_BASE = '../api/index.php?route=';

/** Spinner HTML */
const spinner = `<div class="spinner-wrap"><div class="spinner"></div></div>`;

/** Mostrar alerta en un contenedor */
function showAlert(elementId, type, message) {
    const icons = { success: '✅', error: '❌', info: 'ℹ️', warning: '⚠️' };
    const el = document.getElementById(elementId);
    if (!el) return;
    el.innerHTML = `<div class="alert-custom ${type}">${icons[type] || ''} ${message}</div>`;
    setTimeout(() => { if (el) el.innerHTML = ''; }, 4000);
}

/**
 * Cargar lista desde la API y renderizarla como tabla.
 * @param {string} route
 * @param {string} elementId
 * @param {string[]} columns - Array de ['Label', 'campo']
 * @param {function} [extraColFn] - Función para columna extra (ej: badges)
 */
function loadTable(route, elementId, columns, extraColFn) {
    const container = document.getElementById(elementId);
    if (!container) return;
    container.innerHTML = spinner;

    fetch(API_BASE + encodeURIComponent(route))
        .then(r => r.json())
        .then(data => {
            const items = Array.isArray(data) ? data : (data.data || []);
            if (items.length === 0) {
                container.innerHTML = `<div class="alert-custom info">ℹ️ No hay registros aún.</div>`;
                return;
            }
            const headers = columns.map(([label]) => `<th>${label}</th>`).join('');
            const rows = items.map(item => {
                const cells = columns.map(([, field]) => {
                    const val = item[field] ?? '—';
                    return `<td>${val}</td>`;
                }).join('');
                const extra = extraColFn ? `<td>${extraColFn(item)}</td>` : '';
                return `<tr>${cells}${extra}</tr>`;
            }).join('');
            const extraHeader = extraColFn ? '<th>Estado</th>' : '';
            container.innerHTML = `
                <div class="table-wrapper">
                    <table class="data-table">
                        <thead><tr>${headers}${extraHeader}</tr></thead>
                        <tbody>${rows}</tbody>
                    </table>
                </div>`;
        })
        .catch(err => {
            container.innerHTML = `<div class="alert-custom error">❌ Error al cargar: ${err.message}</div>`;
        });
}

/**
 * loadList (alias para vistas simples sin tabla)
 */
function loadList(route, elementId, renderFn) {
    const container = document.getElementById(elementId);
    if (!container) return;
    container.innerHTML = spinner;

    fetch(API_BASE + encodeURIComponent(route))
        .then(r => r.json())
        .then(data => {
            const items = Array.isArray(data) ? data : (data.data || []);
            if (items.length === 0) {
                container.innerHTML = `<div class="alert-custom info">ℹ️ No hay registros aún.</div>`;
                return;
            }
            container.innerHTML = items.map(item =>
                `<div class="list-item fade-up">${renderFn(item)}</div>`
            ).join('');
        })
        .catch(err => {
            container.innerHTML = `<div class="alert-custom error">❌ Error: ${err.message}</div>`;
        });
}

/**
 * Enviar datos a la API mediante POST.
 */
function postData(route, data, msgElementId, form, onSuccess) {
    const btn = form ? form.querySelector('button[type="submit"]') : null;
    if (btn) { btn.disabled = true; btn.textContent = 'Enviando...'; }

    fetch(API_BASE + encodeURIComponent(route), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(data)
    })
    .then(r => r.json())
    .then(resp => {
        showAlert(msgElementId, 'success', resp.message || 'Operación exitosa.');
        if (form) form.reset();
        if (onSuccess) onSuccess(resp);
    })
    .catch(err => {
        showAlert(msgElementId, 'error', 'Error: ' + err.message);
    })
    .finally(() => {
        if (btn) { btn.disabled = false; btn.textContent = btn.dataset.label || 'Guardar'; }
    });
}

/** Verificar API y mostrar indicador de estado */
function checkApiStatus() {
    const el = document.getElementById('api-status');
    if (!el) return;
    el.textContent = '⌛ Conectando...'; el.className = 'api-status chk';
    fetch(API_BASE + encodeURIComponent('/health'))
        .then(r => r.json())
        .then(() => { el.textContent = '🟢 API activa'; el.className = 'api-status ok'; })
        .catch(() => { el.textContent = '🔴 Sin conexión'; el.className = 'api-status err'; });
}

document.addEventListener('DOMContentLoaded', checkApiStatus);
