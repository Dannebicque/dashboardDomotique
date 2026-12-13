<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { Search, X, Music2, Play, ListPlus, Library, ChevronDown } from 'lucide-vue-next'
import SpotifyLibrary from './SpotifyLibrary.vue'
import { integrationApi, type SpotifySearchResponse } from '../services/homeService'

const props = defineProps<{ configured: boolean; deviceId: string; busy: boolean }>()
const emit = defineEmits<{ command: [uri: string, queue: boolean] }>()
const query = ref('')
const libraryOpen = ref(false)
function resetSearch() {
  libraryOpen.value = false
  query.value = ''
}
const historyKey = 'dashboard-spotify-search-history-v1'
function readHistory(): string[] {
  try {
    const data = JSON.parse(localStorage.getItem(historyKey) ?? '[]')
    return Array.isArray(data) ? data.filter(item => typeof item === 'string').slice(0, 8) : []
  } catch { return [] }
}
const history = ref(readHistory())
function saveHistory(q: string) {
  history.value = [q, ...history.value.filter(item => item.toLowerCase() !== q.toLowerCase())].slice(0, 8)
  try { localStorage.setItem(historyKey, JSON.stringify(history.value)) } catch { /* local storage unavailable */ }
}
function clearHistory() {
  history.value = []
  try { localStorage.removeItem(historyKey) } catch { /* local storage unavailable */ }
}
const type = ref('track,artist,album,playlist')
const results = ref<SpotifySearchResponse>({})
const loading = ref(false)
const error = ref('')
let timer: number | undefined
let generation = 0
const filters = [{ label: 'Tous', value: 'track,artist,album,playlist' }, { label: 'Titres', value: 'track' }, { label: 'Artistes', value: 'artist' }, { label: 'Albums', value: 'album' }, { label: 'Playlists', value: 'playlist' }]
const groups = computed(() => (['tracks', 'artists', 'albums', 'playlists'] as const).map((key, index) => ({
  label: ['Titres', 'Artistes', 'Albums', 'Playlists'][index],
  items: (results.value[key]?.items ?? []).filter(item => item && item.uri && item.name).map(item => item!),
})).filter(group => group.items.length))

watch([query, type, () => props.configured], () => {
  const current = ++generation
  window.clearTimeout(timer)
  results.value = {}
  error.value = ''
  loading.value = false
  const q = query.value.trim()
  if (q) libraryOpen.value = false
  if (!props.configured || q.length < 3) return
  loading.value = true
  timer = window.setTimeout(async () => {
    try {
      const data = await integrationApi.spotifySearch(q, type.value)
      if (current === generation) { results.value = data; saveHistory(q) }
    } catch (e) {
      if (current === generation) error.value = e instanceof Error ? e.message : 'Recherche indisponible'
    } finally {
      if (current === generation) loading.value = false
    }
  }, 400)
})
onBeforeUnmount(() => { generation++; window.clearTimeout(timer) })
</script>

<template>
  <section class="panel spotify-search" aria-label="Recherche Spotify">
    <div class="search-bar">
      <Search :size="22" aria-hidden="true" />
      <input v-model="query" type="search" maxlength="200" placeholder="Titre, artiste, album, playlist…" aria-label="Rechercher sur Spotify" :disabled="!configured">
      <button v-if="query" class="secondary-button" aria-label="Effacer la recherche" @click="resetSearch"><X :size="20" /></button>
      <button v-if="!query.trim()" class="secondary-button library-toggle" :aria-expanded="libraryOpen" @click="libraryOpen = !libraryOpen"><Library :size="20" /><span>Bibliothèque</span><ChevronDown :size="16" :class="{ rotated: libraryOpen }" /></button>
    </div>
    <template v-if="!query.trim()">
      <div v-if="libraryOpen">
      <div v-if="history.length" class="search-filters">
        <span>Recherches récentes</span>
        <button v-for="term in history" :key="term" class="secondary-button" :disabled="!configured" @click="query = term">{{ term }}</button>
        <button class="secondary-button" @click="clearHistory">Effacer</button>
      </div>
      <SpotifyLibrary :configured="configured" :device-id="deviceId" :busy="busy" @command="(uri, queue) => emit('command', uri, queue)" />
      </div>
    </template>
    <template v-else>
      <div class="search-filters">
        <button v-for="filter in filters" :key="filter.value" class="secondary-button" :aria-pressed="type === filter.value" @click="type = filter.value">{{ filter.label }}</button>
      </div>
      <p v-if="!deviceId">Choisis un appareil Spotify pour lancer la lecture.</p>
      <p v-if="query.trim().length < 3">Saisis au moins trois caractères.</p>
      <p v-else-if="loading" role="status">Recherche en cours…</p>
      <p v-else-if="error" role="alert">{{ error }}</p>
      <p v-else-if="!groups.length" role="status">Aucun résultat.</p>
      <div v-else class="search-results">
        <div v-for="group in groups" :key="group.label">
          <h3>{{ group.label }}</h3>
          <div v-for="item in group.items" :key="item.uri" class="search-result">
            <div class="search-cover"><Music2 :size="22" /><img v-if="item.album?.images?.[0]?.url || item.images?.[0]?.url" :src="item.album?.images?.[0]?.url || item.images?.[0]?.url" alt="" loading="lazy" @error="($event.target as HTMLImageElement).style.display = 'none'"></div>
            <div class="search-name"><strong>{{ item.name }}</strong><small>{{ item.artists?.map(artist => artist.name).join(', ') || item.owner?.display_name || '' }}</small></div>
            <button v-if="item.uri.startsWith('spotify:track:')" class="secondary-button" :disabled="busy || !deviceId || !configured" :aria-label="'Ajouter à la file : ' + item.name" @click="emit('command', item.uri, true)"><ListPlus :size="22" /></button>
            <button class="secondary-button" :disabled="busy || !deviceId || !configured" :aria-label="'Lire : ' + item.name" @click="emit('command', item.uri, false)"><Play :size="22" /></button>
          </div>
        </div>
      </div>
    </template>
  </section>
</template>

<style scoped>
.spotify-search { margin-bottom: 16px; }
.search-bar, .search-filters, .search-result { display: flex; align-items: center; gap: 10px; }
.library-toggle { display: inline-flex; align-items: center; gap: 6px; }
.rotated { transform: rotate(180deg); }
.search-bar input { color: var(--text); background: var(--panel-soft); flex: 1; min-width: 0; padding: 12px; border: 1px solid var(--line); border-radius: 10px; }
.search-filters { flex-wrap: wrap; margin: 12px 0; }
.search-filters [aria-pressed="true"] { border-color: var(--accent); color: var(--accent); }
.search-results { max-height: 45vh; overflow-y: auto; }
.search-result { padding: 8px 0; border-bottom: 1px solid var(--line); }
.search-cover { position: relative; flex: 0 0 48px; height: 48px; display: grid; place-items: center; background: var(--panel-soft); border-radius: 8px; overflow: hidden; }
.search-cover img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
.search-name { flex: 1; min-width: 0; overflow-wrap: anywhere; }
.search-name small { display: block; color: var(--muted); }
.search-result button, .search-bar button { min-width: 44px; min-height: 44px; }
</style>
