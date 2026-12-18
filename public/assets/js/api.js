(() => {
  let csrfToken = null;
  async function csrf() {
    if (csrfToken) return csrfToken;
    const response = await fetch('/api/v1/csrf', { credentials: 'same-origin' });
    const data = await response.json().catch(() => ({}));
    if (!response.ok || !data.csrf_token) {
      throw new Error(data.error || 'Token keamanan sesi tidak tersedia. Muat ulang halaman lalu coba lagi.');
    }
    csrfToken = data.csrf_token;
    return csrfToken;
  }
  async function request(path, options = {}) {
    const method = (options.method || 'GET').toUpperCase();
    const headers = { Accept: 'application/json', ...(options.headers || {}) };
    if (options.body !== undefined && !(options.body instanceof FormData)) {
      headers['Content-Type'] = 'application/json';
    }
    if (!['GET', 'HEAD'].includes(method)) headers['X-CSRF-Token'] = await csrf();
    const response = await fetch(`/api/v1/${path.replace(/^\//, '')}`, {
      ...options,
      method,
      headers,
      credentials: 'same-origin',
      body: options.body !== undefined && typeof options.body !== 'string' && !(options.body instanceof FormData)
        ? JSON.stringify(options.body)
        : options.body,
    });
    const result = await response.json().catch(() => ({}));
    if (!response.ok) {
      if (response.status === 419) csrfToken = null;
      const error = new Error(result.error || `Permintaan gagal (${response.status}).`);
      error.status = response.status;
      throw error;
    }
    if (result.csrf_token) csrfToken = result.csrf_token;
    return result;
  }
  window.AppAPI = {
    request,
    async login(username, password) {
      csrfToken = await csrf();
      return request('auth/login', { method: 'POST', body: { username, password } });
    },
    async me() {
      try { return await request('auth/me'); }
      catch (error) { if (error.status === 401) return null; throw error; }
    },
    async customer() {
      const result = await request('auth/customer');
      return result.customer;
    },
    async logout() { const out = await request('auth/logout', { method: 'POST', body: {} }); csrfToken = null; return out; },
  };
})();
