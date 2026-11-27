/**
 * Clase ApiClient
 * Centraliza las peticiones HTTP hacia la API PHP y aporta tolerancia
 * a conectividad intermitente (caché local + cola offline sincronizable).
 */
export class ApiClient {
  constructor(baseUrl = 'api/index.php') {
    this.baseUrl = baseUrl;
    this.simulatedOffline = false;
    this.cacheKey = 'larrey_nemt_cache_v1';
    this.queueKey = 'larrey_nemt_offline_queue_v1';
    this.listeners = new Set();

    window.addEventListener('online', () => {
      this.notifyConnectivity();
      this.syncOfflineQueue();
    });
    window.addEventListener('offline', () => this.notifyConnectivity());
  }

  onConnectivityChange(callback) {
    this.listeners.add(callback);
  }

  isOffline() {
    return this.simulatedOffline || !navigator.onLine;
  }

  setSimulatedOffline(flag) {
    this.simulatedOffline = Boolean(flag);
    this.notifyConnectivity();
    if (!this.isOffline()) {
      return this.syncOfflineQueue();
    }
    return Promise.resolve({ synced: 0 });
  }

  notifyConnectivity() {
    const status = {
      offline: this.isOffline(),
      simulated: this.simulatedOffline,
      queued: this.getQueue().length,
    };
    this.listeners.forEach((cb) => cb(status));
  }

  async get(route, params = {}) {
    const url = this.buildUrl(route, params);

    if (this.isOffline()) {
      const cached = this.readCache(route);
      if (cached) {
        return { ...cached, _fromCache: true };
      }
      throw new Error('Sin conexión a internet y sin datos en caché para esta vista.');
    }

    try {
      const response = await fetch(url, {
        method: 'GET',
        headers: { Accept: 'application/json' },
      });
      const payload = await response.json();
      if (!response.ok || !payload.ok) {
        const err = new Error(payload.message || 'Error al consultar el servidor.');
        err.code = payload.code || 'HTTP_ERROR';
        err.status = response.status;
        throw err;
      }
      this.writeCache(route, payload);
      return payload;
    } catch (error) {
      if (error.name === 'TypeError') {
        const cached = this.readCache(route);
        if (cached) {
          return { ...cached, _fromCache: true };
        }
      }
      throw error;
    }
  }

  async post(route, body = {}, options = { allowOfflineQueue: false }) {
    const url = this.buildUrl(route);

    if (this.isOffline()) {
      if (options.allowOfflineQueue) {
        this.enqueue(route, body);
        return {
          ok: true,
          _queuedOffline: true,
          message: 'Guardado localmente sin conexión. Se sincronizará automáticamente al recuperar señal.',
          data: body,
        };
      }
      const err = new Error(
        'Sin conexión a internet en este momento. Verificá tu señal y volvé a intentarlo.'
      );
      err.code = 'OFFLINE_ERROR';
      throw err;
    }

    const response = await fetch(url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
      },
      body: JSON.stringify(body),
    });

    const payload = await response.json();
    if (!response.ok || !payload.ok) {
      const err = new Error(payload.message || 'No se pudo completar la operación.');
      err.code = payload.code || 'API_ERROR';
      err.status = response.status;
      throw err;
    }
    return payload;
  }

  buildUrl(route, params = {}) {
    const search = new URLSearchParams({ route });
    Object.entries(params).forEach(([k, v]) => {
      if (v !== undefined && v !== null && v !== '') {
        search.set(k, String(v));
      }
    });
    return `${this.baseUrl}?${search.toString()}`;
  }

  readCache(route) {
    try {
      const raw = localStorage.getItem(this.cacheKey);
      const map = raw ? JSON.parse(raw) : {};
      return map[route] || null;
    } catch {
      return null;
    }
  }

  writeCache(route, payload) {
    try {
      const raw = localStorage.getItem(this.cacheKey);
      const map = raw ? JSON.parse(raw) : {};
      map[route] = payload;
      localStorage.setItem(this.cacheKey, JSON.stringify(map));
    } catch {
      // Ignorar si almacenamiento local está lleno
    }
  }

  getQueue() {
    try {
      const raw = localStorage.getItem(this.queueKey);
      return raw ? JSON.parse(raw) : [];
    } catch {
      return [];
    }
  }

  enqueue(route, body) {
    const queue = this.getQueue();
    queue.push({ route, body, queuedAt: new Date().toISOString() });
    localStorage.setItem(this.queueKey, JSON.stringify(queue));
    this.notifyConnectivity();
  }

  async syncOfflineQueue() {
    const queue = this.getQueue();
    if (!queue.length || this.isOffline()) {
      return { synced: 0 };
    }

    const remaining = [];
    let synced = 0;

    for (const item of queue) {
      try {
        await this.post(item.route, item.body, { allowOfflineQueue: false });
        synced++;
      } catch {
        remaining.push(item);
      }
    }

    localStorage.setItem(this.queueKey, JSON.stringify(remaining));
    this.notifyConnectivity();
    return { synced, remaining: remaining.length };
  }
}
