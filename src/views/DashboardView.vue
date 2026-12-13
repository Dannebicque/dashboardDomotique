<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { CloudRain, Droplets, House, Lightbulb, Wind, Ellipsis } from 'lucide-vue-next'
import { displayPreferences } from '../services/displayPreferences'
import { scenarioIcon, scenarioColor, scenarios, loadScenarios, scenarioReady, scenarioLoadError, runningScenario, scenarioFeedback, scenarioFailed, runScenario } from '../services/scenarios'
import SpotifyCard from '../components/SpotifyCard.vue'
import TopBar from '../components/TopBar.vue'
import { homeService, realHomeApi, type ClimateSensor, type DashboardData } from '../services/homeService'

const dashboard = ref<DashboardData | null>(null)
const error = ref('')
const climate = ref<ClimateSensor[]>([])
const hueRooms = ref<DashboardData['rooms']>([])
const hueAvailable = ref(false)
const spotify = computed(() => dashboard.value?.spotify)
const weather = computed(() => dashboard.value?.weather)
const outdoor = computed(() => climate.value.find(sensor => sensor.kind === 'outdoor' && sensor.reachable && sensor.temperature != null && Number.isFinite(sensor.temperature)))
const outdoorTemperature = computed(() => outdoor.value?.temperature ?? (displayPreferences.showWeather ? weather.value?.temperature : null))
const formatTemperature = (value: number | null | undefined) => value != null && Number.isFinite(value) ? value.toLocaleString('fr-FR', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + '°C' : '—'
const lightsOn = computed(() => hueRooms.value.flatMap((room) => room.lights).filter((light) => light.on).length)
const shuttersOpen = computed(() => hueRooms.value.flatMap(room => room.shutters).filter(shutter => shutter.position > 0).length)
const temperatures = computed(() => [
  { name: 'Salon', sensor: climate.value.find(sensor => sensor.kind === 'indoor' && sensor.name.toLowerCase().includes('salon')) },
  { name: 'Étage', sensor: climate.value.find(sensor => sensor.kind === 'indoor' && /[eé]tage/i.test(sensor.name)) },
])
const rain = computed(() => climate.value.find(sensor => sensor.kind === 'rain'))
const pinnedScenarios = computed(() => scenarioReady.value ? scenarios.value.filter(s => s.pinned).slice(0, 3) : [])
const wind = computed(() => climate.value.find((sensor) => sensor.kind === 'wind'))

let dashboardRefreshing = false
let hueRefreshing = false
async function refreshDashboard() {
  if (dashboardRefreshing) return
  dashboardRefreshing = true
  try { await Promise.all([refreshHue(), (async () => {
    try {
      const data = await homeService.getOverview()
      dashboard.value = data.dashboard
      climate.value = data.climate
      error.value = ''
    } catch {
      dashboard.value = null
      climate.value = []
      error.value = 'Données du serveur indisponibles.'
    }
  })()]) } finally { dashboardRefreshing = false }
}
let refreshTimer: number | undefined
let hueEvents: ReturnType<typeof realHomeApi.hueEvents> | undefined

async function refreshHue() {
  if (hueRefreshing) return
  hueRefreshing = true
  try {
    hueRooms.value = await homeService.getRooms()
    hueAvailable.value = true
  } catch {
    hueAvailable.value = false
  } finally { hueRefreshing = false }
}

function refreshWhenVisible() {
  if (document.visibilityState === 'visible') { void refreshDashboard(); void loadScenarios() }
}

onMounted(() => {
  void refreshDashboard()
  void loadScenarios()
  refreshTimer = window.setInterval(() => {
    if (document.visibilityState === 'visible') void refreshDashboard()
  }, 5 * 60 * 1000)
  document.addEventListener('visibilitychange', refreshWhenVisible)
  hueEvents = realHomeApi.hueEvents(() => { void refreshHue() })
})

onBeforeUnmount(() => {
  if (refreshTimer !== undefined) window.clearInterval(refreshTimer)
  document.removeEventListener('visibilitychange', refreshWhenVisible)
  hueEvents?.close()
})
</script>

<template>
  <div class="page dashboard-page">
    <TopBar />
    <section class="hero">
      <div><p class="hero-kicker">Bonjour</p><h1>La maison est <span>au calme.</span></h1></div>
      <div class="hero-summary"><House :size="22" /><span>{{ error || (!hueAvailable ? 'Éclairage indisponible' : 'Maison connectée') }}</span></div>
    </section>

    <section class="home-overview">
      <article class="panel weather-card">
        <div class="panel-heading">
          <div><div class="card-eyebrow">{{ outdoor ? 'Extérieur · Netatmo' : displayPreferences.showWeather && weather ? 'Extérieur · Open-Meteo' : 'Extérieur · Netatmo indisponible' }}</div><h2>{{ displayPreferences.showWeather ? 'Météo' : 'Température extérieure' }}</h2></div>
          <CloudRain :size="26" />
        </div>
        <div class="weather-main">
          <div>
            <div class="weather-temperature">{{ formatTemperature(outdoorTemperature) }}</div>
            <div class="weather-label">{{ outdoor ? 'Mesure locale' : displayPreferences.showWeather && weather ? 'Estimation météo' : 'Mesure indisponible' }}</div>
            <div v-if="outdoor?.humidity != null" class="climate-zone-meta"><span><Droplets :size="14" /> {{ outdoor.humidity }} % d’humidité</span></div>
          </div>
          <div v-if="displayPreferences.showWeather && weather" class="weather-range">
            <div class="card-eyebrow">Prévisions du jour</div>
            {{ formatTemperature(weather.min) }} / {{ formatTemperature(weather.max) }}
          </div>
        </div>
        <p v-if="displayPreferences.showWeather && !weather">Prévisions indisponibles</p>
        <div v-if="displayPreferences.showWeather && weather" class="hourly-list">
          <div v-for="hour in weather.hourly" :key="hour.time" class="hourly-item"><span>{{ hour.time }}</span><strong>{{ hour.temperature }}°</strong></div>
        </div>
      </article>

      <div class="home-climate-summary">
        <RouterLink v-for="{ name, sensor } in temperatures" :key="name" to="/climat" class="panel climate-zone" :class="{ 'climate-card--offline': !sensor?.reachable }">
          <div class="card-eyebrow">Intérieur · Netatmo</div>
          <h2>{{ name }}</h2>
          <div class="climate-zone-value">{{ sensor?.reachable && sensor.temperature != null ? sensor.temperature.toFixed(1) + '°' : '—' }}</div>
          <div class="climate-zone-meta">
            <template v-if="sensor?.reachable">
              <span><Droplets :size="14" /> {{ sensor.humidity != null ? sensor.humidity + '%' : '—' }}</span>
              <span v-if="sensor.co2 != null">{{ sensor.co2 }} ppm CO₂</span>
            </template>
            <span v-else>{{ sensor ? 'Capteur hors ligne' : 'Mesure indisponible' }}</span>
          </div>
        </RouterLink>
        <RouterLink to="/climat" class="panel climate-zone wind-summary" :class="{ offline: wind && !wind.reachable }">
          <div class="card-eyebrow">Extérieur · Netatmo</div>
          <h2>Vent</h2>
          <div class="wind-summary-value"><Wind :size="28" /><strong>{{ wind?.reachable && wind.windStrength != null ? wind.windStrength + ' km/h' : '—' }}</strong></div>
          <div class="climate-zone-meta">
            <span v-if="wind?.reachable && wind.gustStrength != null">Rafales {{ wind.gustStrength }} km/h</span>
            <span v-else>{{ wind?.reachable === false ? 'Capteur hors ligne' : 'Mesure indisponible' }}</span>
          </div>
        </RouterLink>
        <RouterLink to="/climat" class="panel climate-zone wind-summary" :class="{ offline: !rain?.reachable }">
          <div class="card-eyebrow">Extérieur · Netatmo</div>
          <h2>Pluie</h2>
          <div class="wind-summary-value"><CloudRain :size="28" /><strong>{{ rain?.reachable && rain.rain != null ? rain.rain.toFixed(1) + ' mm' : '—' }}</strong></div>
          <div class="climate-zone-meta">
            <span v-if="rain?.reachable && rain.rain24h != null">24 h : {{ rain.rain24h.toFixed(1) }} mm</span>
            <span v-else>{{ rain?.reachable === false ? 'Capteur hors ligne' : 'Mesure indisponible' }}</span>
          </div>
        </RouterLink>
      </div>
    </section>

    <section class="dashboard-grid dashboard-grid--compact">
      <SpotifyCard v-if="spotify" :track="spotify" @refresh="refreshDashboard" />
      <article v-else class="panel spotify-card">Spotify indisponible</article>
      <article class="panel home-state-card">
        <div class="panel-heading"><div><div class="card-eyebrow">Maison</div><h2>État rapide</h2></div></div>
        <div class="state-row"><div class="state-icon state-icon--light"><Lightbulb :size="22" /></div><div><strong>{{ hueAvailable ? lightsOn : '—' }} lumières</strong><span>allumées</span></div></div>
        <div class="state-row"><div class="state-icon"><House :size="22" /></div><div><strong>{{ hueAvailable && hueRooms.some(room => room.shutters.length) ? shuttersOpen : '—' }} volets</strong><span>ouverts ou partiels</span></div></div>
        <div class="scenario-shortcuts" aria-label="Scénarios favoris">
          <button v-for="s in pinnedScenarios" :key="s.id" class="secondary-button scenario-shortcut" :disabled="!!runningScenario" :title="s.name" @click="runScenario(s)">
            <component :is="scenarioIcon(s)" :size="20" :style="{ color: scenarioColor(s) }" aria-hidden="true" /><span>{{ runningScenario === s.id ? 'En cours…' : s.name }}</span>
          </button>
          <RouterLink to="/scenarios" class="secondary-button scenario-shortcut" :aria-label="pinnedScenarios.length ? 'Tous les scénarios' : 'Gérer les scénarios'">
            <Ellipsis :size="20" aria-hidden="true" /><span>{{ pinnedScenarios.length ? 'Tous' : 'Scénarios' }}</span>
          </RouterLink>
        </div>
        <p v-if="scenarioLoadError" class="scenario-feedback" role="alert">{{ scenarioLoadError }}</p>
        <p v-if="scenarioFeedback" class="scenario-feedback" :role="scenarioFailed ? 'alert' : 'status'">{{ scenarioFeedback }}</p>
      </article>
    </section>
  </div>
</template>

<style scoped>
.scenario-shortcuts { display: grid; grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); gap: 6px; }
.scenario-shortcut { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 4px; min-width: 0; min-height: 44px; padding: 6px; color: var(--text); }
.scenario-shortcut span { max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: .75rem; }
.scenario-feedback { font-size: .75rem; margin: 0; overflow-wrap: anywhere; }
</style>
