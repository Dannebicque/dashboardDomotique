<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { Airplay, Music2, ListMusic, Pause, Play, Repeat2, Shuffle, SkipBack, SkipForward, Volume2 } from 'lucide-vue-next'
import TopBar from '../components/TopBar.vue'
import SpotifySearch from '../components/SpotifySearch.vue'
import { integrationApi, type SpotifyPlayback, type SpotifyTrackApi } from '../services/homeService'


const playback = ref<SpotifyPlayback | null>(null)
const queue = ref<Array<{ title: string; artist: string; duration: string }>>([])
const busy = ref(false)
const configured = ref(false)
const error = ref('')
const queueError = ref(false)
const deviceError = ref(false)
const coverFailed = ref(false)
let refreshing = false
let disposed = false
let commandTimer: number | undefined
const devices = ref<Array<{ id: string; name: string; type: string; is_active: boolean; volume_percent: number | null }>>([])
const preferred = ref('')
const preferredBusy = ref(false)
const preferredError = ref('')
const preferredAvailable = computed(()=>devices.value.some(d=>d.id===preferred.value))
const targetDevice = computed(()=>preferred.value ? (preferredAvailable.value?preferred.value:'') : playback.value?.device?.id || devices.value.find(d=>d.is_active)?.id || '')
async function savePreferred(event:Event){
  const id=(event.target as HTMLSelectElement).value
  preferredBusy.value=true;preferredError.value=''
  try{preferred.value=(await integrationApi.spotifySavePreferred(id)).deviceId??''}catch(e){preferredError.value=e instanceof Error?e.message:'Préférence non enregistrée'}
  finally{preferredBusy.value=false}
}
const liveProgressMs = ref(0)
let progressTimer: number | undefined
let syncTimer: number | undefined

const isPlaying = computed(() => playback.value?.is_playing ?? false)
const shuffleEnabled = computed(() => Boolean((playback.value as SpotifyPlayback & { shuffle_state?: boolean } | null)?.shuffle_state))
const repeatState = computed(() => ((playback.value as SpotifyPlayback & { repeat_state?: 'off' | 'context' | 'track' } | null)?.repeat_state ?? 'off'))
const current = computed(() => {
  const item = playback.value?.item
  return item ? {
    title: item.name,
    artist: item.artists?.map((artist) => artist.name).join(', ') ?? '',
    album: item.album?.name ?? '',
    coverUrl: item.album?.images?.[0]?.url ?? '',
    durationMs: item.duration_ms,
  } : { title: 'Aucune lecture', artist: '', album: '', coverUrl: '', durationMs: 0 }
})
watch(() => current.value.coverUrl, () => { coverFailed.value = false })
const volume = computed(() => playback.value?.device?.volume_percent ?? 0)
const progressMs = computed(() => liveProgressMs.value)
const progress = computed(() => current.value.durationMs > 0 ? Math.min(100, (progressMs.value / current.value.durationMs) * 100) : 0)

function syncProgressTimer() {
  if (progressTimer) window.clearInterval(progressTimer)
  progressTimer = undefined
  liveProgressMs.value = playback.value?.progress_ms ?? 0
  if (isPlaying.value) {
    progressTimer = window.setInterval(() => {
      liveProgressMs.value = Math.min(liveProgressMs.value + 1000, current.value.durationMs)
    }, 1000)
  }
}

watch(() => [playback.value?.progress_ms, playback.value?.is_playing, playback.value?.item?.duration_ms], syncProgressTimer)
const deviceName = computed(() => playback.value?.device?.name ?? 'Aucun appareil')
const deviceType = computed(() => playback.value?.device?.type ?? 'Spotify Connect')

function formatTime(ms: number) {
  const seconds = Math.floor(ms / 1000)
  return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`
}

function mapQueue(items: SpotifyTrackApi[] = []) {
  return items.slice(0, 8).map((item) => ({
    title: item.name,
    artist: item.artists?.map((artist) => artist.name).join(', ') ?? '',
    duration: formatTime(item.duration_ms),
  }))
}

async function refresh() {
  if (refreshing || disposed) return
  refreshing = true
  try {
    const status = await integrationApi.spotify()
    if (disposed) return
    configured.value = status.configured
    playback.value = status.playback
    error.value = ''
    if (!status.configured) {
      queue.value = []
      devices.value = []
      return
    }
    const [queueData, deviceData, preferenceData] = await Promise.allSettled([integrationApi.spotifyQueue(), integrationApi.spotifyDevices(),integrationApi.spotifyPreferred()])
    if (disposed) return
    if (preferenceData.status==='fulfilled' && !preferredBusy.value) preferred.value=preferenceData.value.deviceId??''
    queueError.value = queueData.status === 'rejected'
    deviceError.value = deviceData.status === 'rejected'
    queue.value = queueData.status === 'fulfilled' ? mapQueue(queueData.value.queue) : []
    devices.value = deviceData.status === 'fulfilled' ? deviceData.value.devices ?? [] : []
  } catch (e) {
    if (!disposed) {
      error.value = e instanceof Error ? e.message : 'Spotify indisponible'
      configured.value = false
      playback.value = null
      queue.value = []
      devices.value = []
    }
  } finally {
    refreshing = false
  }
}

async function runCommand(action: () => Promise<unknown>) {
  if (busy.value || !configured.value || disposed) return
  busy.value = true
  try {
    await action()
    if (!disposed) {
      commandTimer = window.setTimeout(() => {
        busy.value = false
        void refresh()
      }, 1000)
    }
  } catch (e) {
    busy.value = false
    error.value = e instanceof Error ? e.message : 'Commande Spotify impossible'
  }
}

function command(action: 'play' | 'pause' | 'next' | 'previous') {
  return runCommand(() => integrationApi.spotifyCommand(action))
}

function searchCommand(uri: string, queue: boolean) {
  const deviceId = targetDevice.value
  if (!deviceId) return
  return runCommand(() => queue ? integrationApi.spotifyEnqueue(uri, deviceId) : integrationApi.spotifyPlayUri(uri, deviceId))
}

function toggleShuffle() {
  return runCommand(() => integrationApi.spotifyShuffle(!shuffleEnabled.value))
}

function cycleRepeat() {
  const next = repeatState.value === 'off' ? 'context' : repeatState.value === 'context' ? 'track' : 'off'
  return runCommand(() => integrationApi.spotifyRepeat(next))
}

function changeVolume(event: Event) {
  const value = Number((event.target as HTMLInputElement).value)
  return runCommand(() => integrationApi.spotifyVolume(value))
}

function changeDevice(event: Event) {
  const id = (event.target as HTMLSelectElement).value
  if (id) return runCommand(() => integrationApi.spotifyTransfer(id))
}

function resume() {
  if (document.visibilityState === 'visible' && !busy.value) void refresh()
}

onMounted(() => {
  void refresh()
  syncTimer = window.setInterval(resume, 15000)
  document.addEventListener('visibilitychange', resume)
})

onBeforeUnmount(() => {
  disposed = true
  document.removeEventListener('visibilitychange', resume)
  if (commandTimer) window.clearTimeout(commandTimer)
  if (progressTimer) window.clearInterval(progressTimer)
  if (syncTimer) window.clearInterval(syncTimer)
})
</script>

<template>
  <div class="page">
    <TopBar />
    <section class="control-heading">
      <div><p class="hero-kicker">Spotify</p><h1>Musique</h1></div>
      <div class="service-chip">{{ deviceName }}</div>
    </section>

    <p v-if="error" class="settings-error" role="alert">{{ error }}</p>
    <SpotifySearch :configured="configured" :device-id="targetDevice" :busy="busy" @command="searchCommand" />
    <section class="music-layout">
      <article class="panel music-player">
        <img v-if="current.durationMs > 0 && current.coverUrl && !coverFailed" :src="current.coverUrl" :alt="`Pochette de ${current.album}`" class="music-cover" @error="coverFailed = true">
        <div v-else class="music-cover music-placeholder" role="img" aria-label="Pochette musicale par défaut"><Music2 :size="64" aria-hidden="true" /></div>
        <div class="music-player-body">
          <div class="card-eyebrow">{{ isPlaying ? 'Lecture en cours' : playback?.item ? 'Lecture en pause' : 'Aucune lecture' }}</div>
          <h2 class="music-title">{{ current.title }}</h2>
          <p class="music-artist">{{ [current.artist, current.album].filter(Boolean).join(' · ') }}</p>
          <div class="music-progress"><span :style="{ width: `${progress}%` }"></span></div>
          <div class="music-time"><span>{{ formatTime(progressMs) }}</span><span>{{ formatTime(current.durationMs) }}</span></div>
          <div class="music-controls">
            <button :disabled="busy || !configured || !playback?.device" :aria-pressed="shuffleEnabled" aria-label="Lecture aléatoire" @click="toggleShuffle"><Shuffle :size="20" /></button>
            <button :disabled="busy || !configured || !playback?.device" aria-label="Précédent" @click="command('previous')"><SkipBack :size="25" /></button>
            <button :disabled="busy || !configured || (isPlaying ? !playback?.device : !targetDevice)" class="music-play" :aria-label="isPlaying ? 'Pause' : 'Lecture'" @click="command(isPlaying ? 'pause' : 'play')">
              <Pause v-if="isPlaying" :size="28" />
              <Play v-else :size="28" />
            </button>
            <button :disabled="busy || !configured || !playback?.device" aria-label="Suivant" @click="command('next')"><SkipForward :size="25" /></button>
            <button :disabled="busy || !configured || !playback?.device" :aria-pressed="repeatState !== 'off'" :aria-label="`Répéter : ${repeatState}`" @click="cycleRepeat"><Repeat2 :size="20" /></button>
          </div>
          <div class="volume-control"><Volume2 :size="20" /><input :disabled="busy || !configured || playback?.device?.volume_percent == null" :value="volume" type="range" min="0" max="100" aria-label="Volume" @change="changeVolume"><span>{{ volume }}%</span></div>
        </div>
      </article>

      <aside class="music-side">
        <article class="panel output-card">
          <div class="panel-heading"><div><div class="card-eyebrow">Sortie audio</div><h2>{{ deviceName }}</h2></div><Airplay :size="24" /></div>
          <p>{{ playback?.device ? deviceType + ' · Connecté' : configured ? 'Aucun appareil actif' : 'Spotify indisponible ou non configuré' }}</p>
          <p v-if="deviceError">Liste des appareils indisponible</p>
          <select class="secondary-button spotify-device-select" aria-label="Choisir un appareil Spotify" :disabled="busy || !configured || !devices.length" :value="playback?.device?.id ?? ''" @change="changeDevice">
            <option value="" disabled>Choisir un appareil</option>
            <option v-for="device in devices" :key="device.id" :value="device.id">{{ device.name }}</option>
          </select>
          <label class="preferred-device">Appareil préféré <select class="secondary-button spotify-device-select" :value="preferred" :disabled="preferredBusy || !configured" @change="savePreferred"><option value="">Appareil actif (automatique)</option><option v-if="preferred && !preferredAvailable" :value="preferred">Appareil préféré indisponible</option><option v-for="d in devices.filter(d=>d.id)" :key="d.id" :value="d.id">{{ d.name }}</option></select></label>
          <p v-if="preferredError" role="alert">{{ preferredError }}</p>
          <p v-else-if="preferred && !preferredAvailable">Allume l’appareil préféré pour lancer la lecture.</p>
        </article>
        <article class="panel queue-card">
          <div class="panel-heading"><div><div class="card-eyebrow">À suivre</div><h2>File d'attente</h2></div><ListMusic :size="24" /></div>
          <p v-if="queueError">File d’attente indisponible</p>
          <p v-else-if="!queue.length">Aucun titre à suivre</p>
          <div v-for="(item, index) in queue" :key="index" class="queue-row">
            <span aria-hidden="true">{{ index + 1 }}</span>
            <div><strong>{{ item.title }}</strong><span>{{ item.artist }}</span></div><small>{{ item.duration }}</small>
          </div>
        </article>
      </aside>
    </section>
  </div>
</template>

<style scoped>
.music-placeholder { display: grid; place-items: center; aspect-ratio: 1; background: linear-gradient(145deg, #26382c, #14221b); color: #d9efa4; }
.preferred-device { display:grid; gap:6px; margin-top:12px; }
.spotify-device-select {
  color: var(--text);
  background-color: var(--panel-soft);
}
.spotify-device-select option {
  color: var(--text);
  background-color: var(--panel);
}
.spotify-device-select:disabled {
  color: var(--muted);
}
</style>
