// Retire the prototype service worker: never cache live API responses or SSE.
self.addEventListener('install', () => self.skipWaiting())
self.addEventListener('activate', (event) => {
  event.waitUntil((async () => {
    await caches.delete('dashboard-domotique-v1')
    await self.clients.claim()
    await self.registration.unregister()
  })())
})
