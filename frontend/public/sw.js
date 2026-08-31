self.addEventListener('install', () => self.skipWaiting())
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()))
self.addEventListener('push', (event) => {
  const payload = event.data ? event.data.json() : { title: 'CRM', body: 'Bạn có thông báo mới.' }
  const target = payload.target_type && payload.target_id ? `/?${payload.target_type}=${payload.target_id}` : '/'
  event.waitUntil(self.registration.showNotification(payload.title || 'CRM', {
    body: payload.body || 'Bạn có thông báo mới.',
    data: { target },
    tag: payload.type || 'crm-notification',
  }))
})
self.addEventListener('notificationclick', (event) => {
  event.notification.close()
  event.waitUntil(self.clients.openWindow(event.notification.data?.target || '/'))
})
