import { createApp } from 'vue'
import App from './App.vue'
import router from './router'
import './styles/main.css'

createApp(App).use(router).mount('#app')

if ('serviceWorker' in navigator && import.meta.env.PROD) {
  void (async () => {
    const registrations = await navigator.serviceWorker.getRegistrations()
    await Promise.all(registrations.filter(registration =>
      [registration.active, registration.waiting, registration.installing].some(worker =>
        worker?.scriptURL === new URL('/sw.js', location.origin).href)
    ).map(registration => registration.unregister()))
    if ('caches' in window) await caches.delete('dashboard-domotique-v1')
  })().catch(console.warn)
}
