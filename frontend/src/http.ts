export function apiFetch(url: string, options: RequestInit = {}) {
  const headers = new Headers(options.headers)
  if (options.method && !['GET', 'HEAD'].includes(options.method.toUpperCase()) && new URL(url, location.href).origin === location.origin) {
    const cookie = document.cookie.split('; ').find(value => value.startsWith('XSRF-TOKEN='))
    if (cookie) headers.set('X-XSRF-TOKEN', decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)))
  }
  headers.set('Accept', 'application/json')
  return fetch(url, { ...options, headers })
}
