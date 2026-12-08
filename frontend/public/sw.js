self.addEventListener('install', () => self.skipWaiting())
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()))
self.addEventListener('push', (event) => {
  const payload = event.data ? event.data.json() : { title: 'Tăng tốc', body: 'Bạn có thông báo mới.' }
  const target = payload.target_type && payload.target_id ? `/?${payload.target_type}=${payload.target_id}` : '/'
  event.waitUntil(self.registration.showNotification(payload.title || 'Tăng tốc', {
    body: payload.body || 'Bạn có thông báo mới.',
    icon: '/app-icons/tang-toc-runner-192.png',
    data: { target },
    tag: payload.notification_id,
  }))
})
self.addEventListener('notificationclick', (event) => {
  event.notification.close()
  event.waitUntil(self.clients.openWindow(event.notification.data?.target || '/'))
})
