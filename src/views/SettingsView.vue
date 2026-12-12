<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { CloudSun, HousePlug, Music2, Radio, Router, Thermometer, Waves } from 'lucide-vue-next'
import { toRefs } from 'vue'
import { displayPreferences, wakeStatus, kioskSchedule } from '../services/displayPreferences'
import TopBar from '../components/TopBar.vue'
import { settingsApi, type IntegrationStatus } from '../services/homeService'

type IntegrationKey = 'hue' | 'tahoma' | 'netatmo' | 'spotify' | 'weather'

const { darkMode, keepAwake, showWeather, compactHome, kioskMode, autoHome, nightMode } = toRefs(displayPreferences)
const loading = ref(true)
const refreshing = ref(false)
const apiAvailable = ref(false)
const busy = ref<IntegrationKey | null>(null)
const error = ref('')
const tahomaToken = ref('')
const statuses = ref<Partial<Record<IntegrationKey, IntegrationStatus>>>({})

const definitions = [
  { key: 'hue' as const, name: 'Philips Hue', detail: 'Éclairage', icon: HousePlug },
  { key: 'tahoma' as const, name: 'Somfy TaHoma', detail: 'Volets', icon: Waves },
  { key: 'netatmo' as const, name: 'Netatmo', detail: 'Capteurs', icon: Thermometer },
  { key: 'spotify' as const, name: 'Spotify', detail: 'Musique', icon: Music2 },
  { key: 'weather' as const, name: 'Météo', detail: 'Prévisions', icon: CloudSun },
]

const integrations = computed(() => definitions.map((definition) => {
  const state = statuses.value[definition.key]
  const connected = apiAvailable.value && (state?.configured ?? false)
  return {
    ...definition,
    connected,
    status: loading.value ? 'Vérification…'
      : !apiAvailable.value || !state ? 'État inconnu'
      : definition.key === 'tahoma' && state?.status === 'pending' ? 'Bientôt configurable'
      : connected ? 'Connecté' : definition.key === 'weather' ? 'À renseigner sur le serveur' : 'À connecter',
  }
}))

async function refresh() {
  if (refreshing.value) return
  refreshing.value = true
  loading.value = true
  error.value = ''
  try {
    statuses.value = await settingsApi.integrations()
    apiAvailable.value = true
  } catch (e) {
    apiAvailable.value = false
    error.value = e instanceof Error ? e.message : 'API indisponible'
  } finally {
    loading.value = false
    refreshing.value = false
  }
}

async function configure(key: IntegrationKey) {
  if (!apiAvailable.value || loading.value || busy.value) return
  error.value = ''
  const connected = statuses.value[key]?.configured ?? false

  if (connected && key !== 'weather') {
    if (!window.confirm('Déconnecter cette intégration ?')) return
    busy.value = key
    try {
      if (key === 'hue') await settingsApi.disconnectHue()
      if (key === 'spotify') await settingsApi.disconnectSpotify()
      if (key === 'netatmo') await settingsApi.disconnectNetatmo()
      if (key === 'tahoma') await settingsApi.disconnectTahoma()
      await refresh()
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Déconnexion impossible'
    } finally {
      busy.value = null
    }
    return
  }

  if (key === 'spotify') {
    window.location.href = settingsApi.connectSpotifyUrl
    return
  }
  if (key === 'netatmo') {
    window.location.href = settingsApi.connectNetatmoUrl
    return
  }
  if (key === 'tahoma') {
    if (!tahomaToken.value.trim()) {
      error.value = 'Saisis le token local TaHoma avant de connecter la box.'
      return
    }
    busy.value = key
    try {
      await settingsApi.configureTahoma(tahomaToken.value.trim())
      tahomaToken.value = ''
      await refresh()
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Connexion TaHoma impossible'
    } finally {
      busy.value = null
    }
    return
  }

  if (key === 'hue') {
    busy.value = key
    try {
      await settingsApi.pairHue()
      await refresh()
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Association Hue impossible'
    } finally {
      busy.value = null
    }
  }
}

function refreshWhenVisible() {
  if (document.visibilityState === 'visible') void refresh()
}

onMounted(() => {
  void refresh()
  window.addEventListener('pageshow', refreshWhenVisible)
  document.addEventListener('visibilitychange', refreshWhenVisible)
})

onUnmounted(() => {
  window.removeEventListener('pageshow', refreshWhenVisible)
  document.removeEventListener('visibilitychange', refreshWhenVisible)
})
</script>

<template>
  <div class="page">
    <TopBar />
    <section class="control-heading">
      <div><p class="hero-kicker">Dashboard</p><h1>Réglages</h1></div>
      <div class="hero-summary"><Router :size="21" /> Configuration locale</div>
    </section>

    <p v-if="error" class="settings-error" role="alert">{{ error }}</p>

    <section class="settings-layout">
      <div>
        <div class="section-title"><div><div class="card-eyebrow">Services</div><h2>Intégrations</h2></div></div>
        <div class="integration-list">
          <article v-for="integration in integrations" :key="integration.key" class="integration-card">
            <div class="integration-icon"><component :is="integration.icon" :size="23" /></div>
            <div class="integration-info"><strong>{{ integration.name }}</strong><span>{{ integration.detail }}</span></div>
            <div class="integration-status"><span :class="{ connected: integration.connected }"></span>{{ integration.status }}</div>
            <button
              class="secondary-button"
              :disabled="integration.key === 'weather' || loading || !apiAvailable || busy !== null"
              @click="configure(integration.key)"
            >
              {{ integration.connected ? 'Déconnecter' : 'Configurer' }}
            </button>
          <div v-if="integration.key === 'tahoma' && !integration.connected" class="integration-config">
              <input v-model="tahomaToken" type="password" autocomplete="off" placeholder="Token local TaHoma" aria-label="Token local TaHoma">
              <small>Généré après activation du mode développeur TaHoma.</small>
            </div>
          </article>
        </div>
      </div>

      <aside class="settings-side">
        <article class="panel">
          <div class="panel-heading"><div><div class="card-eyebrow">Tablette</div><h2>Affichage</h2></div><Radio :size="23" /></div>
          <label class="setting-row"><span><strong>Mode sombre</strong><small>Thème optimisé pour la tablette</small></span><input v-model="darkMode" type="checkbox" role="switch"></label>
          <label class="setting-row"><span><strong>Écran toujours actif</strong><small>{{ wakeStatus }}</small></span><input v-model="keepAwake" type="checkbox" role="switch"></label>
          <label class="setting-row"><span><strong>Afficher la météo</strong><small>Sur l'écran d'accueil</small></span><input v-model="showWeather" type="checkbox" role="switch"></label>
          <label class="setting-row"><span><strong>Vue compacte</strong><small>Réduit la taille des cartes</small></span><input v-model="compactHome" type="checkbox" role="switch"></label>
        </article>
        <article class="panel">
          <div class="panel-heading"><div><div class="card-eyebrow">Tablette murale</div><h2>Mode kiosque</h2></div><Radio :size="23" /></div>
          <label class="setting-row"><span><strong>Mode kiosque</strong><small>Préférences propres à cet écran</small></span><input v-model="kioskMode" type="checkbox" role="switch"></label>
          <template v-if="kioskMode">
            <label class="setting-row"><span><strong>Retour automatique à l'accueil</strong><small>Hors réglages et éditeurs</small></span><input v-model="autoHome" type="checkbox" role="switch"></label>
            <label class="setting-row"><span>Délai d'inactivité</span><select v-model.number="kioskSchedule.idleMinutes"><option v-for="m in [1,2,5,10,15,30]" :key="m" :value="m">{{ m }} min</option></select></label>
            <label class="setting-row"><span><strong>Horloge nocturne</strong><small>Fond sombre après inactivité</small></span><input v-model="nightMode" type="checkbox" role="switch"></label>
            <template v-if="nightMode">
              <label class="setting-row">Début <input v-model="kioskSchedule.start" type="time" required></label>
              <label class="setting-row">Fin <input v-model="kioskSchedule.end" type="time" required></label>
            </template>
            <small>La veille physique et le démarrage automatique se configurent dans Android ou Fully Kiosk Browser.</small>
          </template>
        </article>
        <article class="panel network-card">
          <div class="card-eyebrow">Système</div><h2>Dashboard local</h2>
          <p>API locale · intégrations persistantes</p>
          <RouterLink to="/systeme" class="secondary-button">Diagnostic système</RouterLink>
          <div class="network-state"><span></span> {{ loading ? 'Vérification…' : apiAvailable ? 'API accessible' : 'API inaccessible' }}</div>
        </article>
      </aside>
    </section>
  </div>
</template>

<style scoped>
.setting-row select,.setting-row input[type=time]{background:var(--panel-soft);color:var(--text);border:1px solid var(--line);border-radius:8px;min-height:44px;padding:8px}
</style>
