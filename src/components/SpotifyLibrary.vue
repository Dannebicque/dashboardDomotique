<script setup lang="ts">
import { computed, ref, watch, onBeforeUnmount } from 'vue'
import { Music2, Play, ListPlus, Pin } from 'lucide-vue-next'
import { integrationApi, type SpotifyLibraryKind, type SpotifySearchItem } from '../services/homeService'

const props = defineProps<{ configured: boolean; deviceId: string; busy: boolean }>()
const emit = defineEmits<{ command: [uri: string, queue: boolean] }>()
const tab = ref<SpotifyLibraryKind | 'pinned'>('playlists')
const tabs = [{ label: 'Mes playlists', value: 'playlists' }, { label: 'Favoris', value: 'favorites' }, { label: 'Écoutes récentes', value: 'recent' }, { label: 'Épinglés', value: 'pinned' }] as const
const items = ref<SpotifySearchItem[]>([])
const loading = ref(false)
const error = ref('')
const storageKey = 'dashboard-spotify-pins-v1'
function readPins(): SpotifySearchItem[] {
  try {
    const data = JSON.parse(localStorage.getItem(storageKey) ?? '[]')
    return Array.isArray(data) ? data.filter(item => typeof item?.uri === 'string' && typeof item?.name === 'string') : []
  } catch { return [] }
}
const pins = ref(readPins())
const visibleItems = computed(() => tab.value === 'pinned' ? pins.value : items.value)
const isPinned = (uri: string) => pins.value.some(item => item.uri === uri)
function togglePin(item: SpotifySearchItem) {
  pins.value = isPinned(item.uri) ? pins.value.filter(pin => pin.uri !== item.uri) : [...pins.value, item].slice(-30)
  try { localStorage.setItem(storageKey, JSON.stringify(pins.value)) } catch { error.value = 'Impossible de sauvegarder les raccourcis sur cet appareil.' }
}
let generation = 0
async function load() {
  const current = ++generation
  items.value = []
  error.value = ''
  loading.value = false
  if (!props.configured || tab.value === 'pinned') return
  loading.value = true
  try {
    const data = await integrationApi.spotifyLibrary(tab.value)
    if (current !== generation) return
    const unique = new Map<string, SpotifySearchItem>()
    for (const entry of data.items ?? []) {
      if (!entry) continue
      const item = 'uri' in entry ? entry : entry.track
      if (item?.uri && item.name && !unique.has(item.uri)) unique.set(item.uri, item)
    }
    items.value = [...unique.values()]
  } catch (e) {
    if (current === generation) error.value = e instanceof Error ? e.message : 'Bibliothèque indisponible'
  } finally { if (current === generation) loading.value = false }
}
watch([tab, () => props.configured], load, { immediate: true })
onBeforeUnmount(() => { generation++ })
</script>
<template>
  <div class="library">
    <div class="library-tabs">
      <button v-for="entry in tabs" :key="entry.value" class="secondary-button" :aria-pressed="tab === entry.value" @click="tab = entry.value">{{ entry.label }}</button>
      <button class="secondary-button" :disabled="loading || !configured" @click="load">Actualiser</button>
    </div>
    <p v-if="!configured">Connecte Spotify dans Réglages pour accéder à ta bibliothèque.</p>
    <p v-if="error" role="alert">{{ error }}</p>
    <p v-if="loading" role="status">Chargement…</p>
    <p v-else-if="!error && !visibleItems.length">Aucun contenu dans cette rubrique.</p>
    <div v-else class="library-items">
      <div v-for="item in visibleItems" :key="item.uri" class="library-item">
        <div class="library-cover"><Music2 :size="22" /><img v-if="item.album?.images?.[0]?.url || item.images?.[0]?.url" :src="item.album?.images?.[0]?.url || item.images?.[0]?.url" alt="" loading="lazy" @error="($event.target as HTMLImageElement).style.display = 'none'"></div>
        <div class="library-name"><strong>{{ item.name }}</strong><small>{{ item.artists?.map(artist => artist.name).join(', ') || item.owner?.display_name || '' }}</small></div>
        <button class="secondary-button" :aria-pressed="isPinned(item.uri)" :aria-label="(isPinned(item.uri) ? 'Désépingler ' : 'Épingler ') + item.name" @click="togglePin(item)"><Pin :size="20" /></button>
        <button v-if="item.uri.startsWith('spotify:track:')" class="secondary-button" :disabled="busy || !deviceId || !configured" :aria-label="'Ajouter à la file : ' + item.name" @click="emit('command', item.uri, true)"><ListPlus :size="22" /></button>
        <button class="secondary-button" :disabled="busy || !deviceId || !configured" :aria-label="'Lire : ' + item.name" @click="emit('command', item.uri, false)"><Play :size="22" /></button>
      </div>
    </div>
  </div>
</template>
<style scoped>
.library { margin-top: 12px; }
.library-tabs, .library-item { display: flex; align-items: center; gap: 8px; }
.library-tabs { flex-wrap: wrap; margin-bottom: 12px; }
.library [aria-pressed="true"] { color: var(--accent); border-color: var(--accent); }
.library-items { max-height: 36vh; overflow-y: auto; }
.library-item { padding: 8px 0; border-bottom: 1px solid var(--line); }
.library-cover { position: relative; flex: 0 0 48px; height: 48px; display: grid; place-items: center; background: var(--panel-soft); border-radius: 8px; overflow: hidden; }
.library-cover img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
.library-name { flex: 1; min-width: 0; overflow-wrap: anywhere; }
.library-name small { display: block; color: var(--muted); }
.library-item button { min-width: 44px; min-height: 44px; }
</style>
