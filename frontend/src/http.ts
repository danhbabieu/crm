export async function apiFetch(url: string, options: RequestInit = {}) {
  const headers = new Headers(options.headers)
  if (options.method && !['GET', 'HEAD'].includes(options.method.toUpperCase()) && new URL(url, location.href).origin === location.origin) {
    const cookie = document.cookie.split('; ').find(value => value.startsWith('XSRF-TOKEN='))
    if (cookie) headers.set('X-XSRF-TOKEN', decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)))
  }
  headers.set('Accept', 'application/json')
  const response = await fetch(url, { ...options, headers })
  const admissionDenied = response.status === 404 && url.startsWith('/api/')
    && response.headers.get('Vary')?.toLowerCase().includes('cookie')
    && !response.headers.get('Content-Type')?.includes('application/json')
  if (response.status === 401 || response.status === 419 || admissionDenied) {
    window.dispatchEvent(new Event('crm-session-unauthorized'))
  }
  return response
}
