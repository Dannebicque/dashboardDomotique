<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

const now = ref(new Date())
const connection = ref<'checking' | 'online' | 'offline'>('checking')
const connectionLabel = computed(() => ({ checking: 'Vérification de la connexion', online: 'Serveur connecté', offline: 'Serveur inaccessible' })[connection.value])
let timer: number | undefined
let healthTimer: number | undefined
let request: AbortController | undefined
let disposed = false

async function checkConnection() {
  if (request || disposed) return
  const controller = new AbortController()
  request = controller
  const timeout = window.setTimeout(() => controller.abort(), 5000)
  try {
    const response = await fetch('/api/health', { cache: 'no-store', signal: controller.signal })
    const healthy = response.ok && (response.headers.get('content-type') ?? '').includes('application/json')
    if (!disposed) connection.value = healthy ? 'online' : 'offline'
  } catch {
    if (!disposed) connection.value = 'offline'
  } finally {
    window.clearTimeout(timeout)
    request = undefined
  }
}

function resume() {
  now.value = new Date()
  void checkConnection()
}

onMounted(() => {
  resume()
  timer = window.setInterval(() => { now.value = new Date() }, 1000)
  healthTimer = window.setInterval(checkConnection, 30000)
  document.addEventListener('visibilitychange', resume)
  window.addEventListener('online', resume)
  window.addEventListener('offline', resume)
})

onBeforeUnmount(() => {
  disposed = true
  request?.abort()
  window.clearInterval(timer)
  window.clearInterval(healthTimer)
  document.removeEventListener('visibilitychange', resume)
  window.removeEventListener('online', resume)
  window.removeEventListener('offline', resume)
})

const time = computed(() => new Intl.DateTimeFormat('fr-FR', {
  hour: '2-digit', minute: '2-digit',
}).format(now.value))

const date = computed(() => new Intl.DateTimeFormat('fr-FR', {
  weekday: 'long', day: 'numeric', month: 'long', year: 'numeric',
}).format(now.value))
</script>

<template>
  <header class="topbar">
    <div class="topbar-date">{{ date }}</div>
    <div class="home-title">
      <span class="home-title-mark" :class="connection" role="status" :aria-label="connectionLabel" :title="connectionLabel"></span>
      Ma maison
    </div>
    <div class="topbar-time">{{ time }}</div>
  </header>
</template>

<style scoped>
.topbar { grid-template-columns: minmax(0,1fr) auto minmax(0,1fr); gap: 12px; }
.topbar-date { margin: 0; font-size: clamp(.85rem, 1.65vw, 1.2rem); font-weight: 600; color: var(--text); }
.topbar-time { justify-self: end; font-size: clamp(1.5rem, 3vw, 2.2rem); font-variant-numeric: tabular-nums; line-height: 1.1; }
.home-title-mark { flex: 0 0 8px; }
.home-title-mark.checking { background: var(--muted); }
.home-title-mark.offline { background: #f87171; }
@media (max-width: 640px) {
  .topbar { grid-template-columns: minmax(0,1fr) auto; gap: 8px; }
  .home-title { display: flex; grid-row: 2; grid-column: 1 / -1; justify-self: center; padding-bottom: 8px; }
  .topbar-time { grid-column: 2; grid-row: 1; }
}
</style>
