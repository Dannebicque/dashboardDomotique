<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import TopBar from '../components/TopBar.vue'
import { realHomeApi, integrationApi, type SpotifySearchItem, type ApiLight, type HueScene } from '../services/homeService'
import { scenarioIcons, scenarioColors, scenarioIcon, scenarioColor, newScenarioId, scenarios, loadScenarios, scenarioReady, scenarioSaving, scenarioLoadError, saveScenarios, actionLabel, runScenario, runningScenario, scenarioFeedback, scenarioFailed, type Scenario, type ScenarioAction } from '../services/scenarios'
const lights = ref<ApiLight[]>([])
const scenes = ref<HueScene[]>([])
const groups = ref<Array<{id: string; name: string}>>([])
const playlists = ref<SpotifySearchItem[]>([])
const musicError = ref('')
const musicLoading = ref(false)
const musicQuery = ref('')
const volume = ref(30)
const spotifyDevices = ref<Array<{id:string;name:string}>>([])
const deviceId = ref('')
const shuffle = ref(true)
const repeat = ref<'off'|'context'|'track'>('context')
async function discoverDevices(){try{spotifyDevices.value=(await integrationApi.spotifyDevices()).devices.filter(d=>!!d.id)}catch{spotifyDevices.value=[]}}
const deviceOption = () => deviceId.value ? {deviceId:deviceId.value} : {}
async function discoverMusic() {
  if (musicLoading.value) return
  musicLoading.value = true
  musicError.value = ''
  target.value = ''
  playlists.value = []
  try {
    const q = musicQuery.value.trim()
    const items = q ? await integrationApi.spotifySearch(q, 'playlist,album') : await integrationApi.spotifyLibrary('playlists')
    const entries = 'items' in items ? items.items ?? [] : [...((items as import('../services/homeService').SpotifySearchResponse).playlists?.items ?? []), ...((items as import('../services/homeService').SpotifySearchResponse).albums?.items ?? [])]
    playlists.value = entries.filter((item): item is SpotifySearchItem => !!item && 'uri' in item && /^spotify:(playlist|album):/.test(item.uri))
  } catch (e) { musicError.value = e instanceof Error ? e.message : 'Spotify indisponible.' }
  finally { musicLoading.value = false }
}
const discoveryError = ref('')
const error = ref('')
const draft = ref<Scenario | null>(null)
const kind = ref<'light' | 'scene' | 'music' | 'room' | 'all_off' | 'playlist' | 'volume' | 'shuffle' | 'repeat'>('light')
const target = ref('')
const on = ref(true)
const dim = ref(false)
const brightness = ref(50)
const command = ref<'play' | 'pause'>('pause')
const selectedLight = computed(() => lights.value.find(light => light.id === target.value))
async function discover() {
  const [l, s, g] = await Promise.allSettled([realHomeApi.lights(), realHomeApi.scenes(), realHomeApi.groups()])
  if (g.status === 'fulfilled') groups.value = g.value
  if (l.status === 'fulfilled') lights.value = l.value
  if (s.status === 'fulfilled') scenes.value = s.value
  discoveryError.value = l.status === 'rejected' || s.status === 'rejected' || g.status === 'rejected' ? 'Certains équipements Hue sont indisponibles.' : ''
}
onMounted(() => { void discover(); void loadScenarios(); void discoverDevices() })
function edit(s?: Scenario) {
  error.value = ''
  draft.value = s ? JSON.parse(JSON.stringify(s)) : { id: newScenarioId(), name: '', pinned: true, actions: [] }
  target.value = ''
  deviceId.value = ''
}
function duplicate(s: Scenario) {
  edit(s)
  if (draft.value) {
    draft.value.id = newScenarioId()
    draft.value.name = (s.name.slice(0, 51) + ' (copie)')
    draft.value.pinned = false
  }
}
async function reorder(s: Scenario, offset: number) {
  const next = [...scenarios.value]
  const index = next.findIndex(item => item.id === s.id)
  if (index < 0 || index + offset < 0 || index + offset >= next.length) return
  const [item] = next.splice(index, 1)
  if (!item) return
  next.splice(index + offset, 0, item)
  try { error.value = ''; await saveScenarios(next) }
  catch (e) { error.value = e instanceof Error ? e.message : 'Ordre non enregistré.' }
}
function add() {
  if (!draft.value || draft.value.actions.length >= 30) return
  let action: ScenarioAction
  if (kind.value === 'light') {
    const light = selectedLight.value
    if (!light) return
    action = { kind: 'light', id: light.id, label: light.name, on: on.value, ...(on.value && dim.value && light.capabilities?.dimming ? { brightness: brightness.value } : {}) }
  } else if (kind.value === 'scene') {
    const scene = scenes.value.find(s => s.id === target.value)
    if (!scene) return
    action = { kind: 'scene', id: scene.id, label: scene.name }
  } else if (kind.value === 'room') {
    const room = groups.value.find(g => g.id === target.value)
    if (!room) return
    action = { kind: 'room', id: room.id, label: room.name, on: on.value, ...(on.value && dim.value ? { brightness: brightness.value } : {}) }
  } else if (kind.value === 'all_off') action = { kind: 'all_off' }
  else if (kind.value === 'volume') action = { kind: 'volume', volume: volume.value, ...deviceOption() }
  else if (kind.value === 'shuffle') action = {kind:'shuffle',enabled:shuffle.value,...deviceOption()}
  else if (kind.value === 'repeat') action = {kind:'repeat',state:repeat.value,...deviceOption()}
  else if (kind.value === 'playlist') {
    const item = playlists.value.find(p => p.uri === target.value)
    if (!item) return
    action = { kind: 'playlist', uri: item.uri, label: item.name, ...deviceOption() }
  } else action = { kind: 'music', command: command.value, ...deviceOption() }
  draft.value.actions.push(action)
}
function move(index: number, offset: number) {
  const actions = draft.value?.actions
  if (!actions || index + offset < 0 || index + offset >= actions.length) return
  const [action] = actions.splice(index, 1)
  if (action) actions.splice(index + offset, 0, action)
}
async function save() {
  const s = draft.value
  if (!s || !s.name.trim() || !s.actions.length) return
  error.value = ''
  const next = { ...s, name: s.name.trim() }
  try {
    await saveScenarios(scenarios.value.some(item => item.id === s.id) ? scenarios.value.map(item => item.id === s.id ? next : item) : [...scenarios.value, next])
    draft.value = null
  } catch (e) { error.value = e instanceof Error ? e.message : 'Enregistrement impossible.' }
}
async function remove(s: Scenario) {
  if (!window.confirm('Supprimer le scénario « ' + s.name + ' » ?')) return
  try { await saveScenarios(scenarios.value.filter(item => item.id !== s.id)); if (draft.value?.id === s.id) draft.value = null }
  catch (e) { error.value = e instanceof Error ? e.message : 'Suppression impossible.' }
}
</script>
<template>
  <div class="page">
    <TopBar />
    <section class="panel scenario-editor">
      <div class="panel-heading"><h2>Mes scénarios</h2><RouterLink to="/automatismes" class="secondary-button">Automatismes</RouterLink><button class="primary-button" :disabled="!!runningScenario || !scenarioReady || scenarioSaving" @click="edit()">Nouveau</button></div>
      <p v-if="scenarioFeedback" :role="scenarioFailed ? 'alert' : 'status'">{{ scenarioFeedback }}</p>
      <p v-if="scenarioLoadError" role="alert">{{ scenarioLoadError }}</p>
      <button class="secondary-button" :disabled="scenarioSaving" @click="loadScenarios">Actualiser les scénarios</button>
      <p v-if="error" role="alert">{{ error }}</p>
      <p v-if="!scenarios.length">Crée un scénario à partir de tes lumières, ambiances Hue et commandes Spotify.</p>
      <div v-for="(s, index) in scenarios" :key="s.id" class="scenario-row">
        <component :is="scenarioIcon(s)" :size="24" :style="{ color: scenarioColor(s) }" aria-hidden="true" /><div class="scenario-name"><strong>{{ s.name }}</strong><small>{{ s.actions.length }} action(s){{ s.pinned ? ' · Accueil' : '' }}</small></div>
        <button class="primary-button" :disabled="!!runningScenario || !scenarioReady || scenarioSaving" @click="runScenario(s)">{{ runningScenario === s.id ? 'En cours…' : 'Lancer' }}</button>
        <button class="secondary-button" :disabled="!!runningScenario || !scenarioReady || scenarioSaving" @click="edit(s)">Modifier</button>
        <button class="secondary-button" :disabled="!!runningScenario || !scenarioReady || scenarioSaving || index === 0" aria-label="Monter le scénario" @click="reorder(s, -1)">↑</button>
        <button class="secondary-button" :disabled="!!runningScenario || !scenarioReady || scenarioSaving || index === scenarios.length - 1" aria-label="Descendre le scénario" @click="reorder(s, 1)">↓</button>
        <button class="secondary-button" :disabled="!!runningScenario || !scenarioReady || scenarioSaving" @click="duplicate(s)">Dupliquer</button>
        <button class="secondary-button" :disabled="!!runningScenario || !scenarioReady || scenarioSaving" @click="remove(s)">Supprimer</button>
      </div>
    </section>
    <form v-if="draft" class="panel scenario-editor" @submit.prevent="save">
      <h2>Configurer le scénario</h2>
      <p v-if="error" role="alert">{{ error }}</p>
      <p v-if="!draft.actions.length">Ajoute au moins une action avant d’enregistrer.</p>
      <label>Nom <input v-model="draft.name" maxlength="60" required></label>
      <label class="inline"><input v-model="draft.pinned" type="checkbox"> Afficher sur l'accueil</label>
      <small>Les trois premiers scénarios épinglés dans la liste apparaissent sur l’accueil.</small>
      <fieldset class="appearance"><legend>Icône</legend>
        <button v-for="(icon, key) in scenarioIcons" :key="key" type="button" class="secondary-button appearance-option" :aria-label="key" :aria-pressed="(draft.icon ?? 'zap') === key" @click="draft.icon = key"><component :is="icon" :size="24" aria-hidden="true" /></button>
      </fieldset>
      <fieldset class="appearance"><legend>Couleur</legend>
        <button type="button" class="secondary-button appearance-option" :aria-pressed="!draft.color" @click="draft.color = undefined">Auto</button>
        <button v-for="color in scenarioColors" :key="color" type="button" class="secondary-button appearance-option" :aria-label="'Couleur ' + color" :aria-pressed="draft.color === color" @click="draft.color = color"><span class="swatch" :style="{ backgroundColor: color }"></span></button>
      </fieldset>
      <ol>
        <li v-for="(action, index) in draft.actions" :key="index" class="scenario-row">
          <span class="scenario-name">{{ actionLabel(action) }}</span>
          <button type="button" class="secondary-button" :disabled="index === 0" aria-label="Monter l’action" @click="move(index, -1)">↑</button>
          <button type="button" class="secondary-button" :disabled="index === draft.actions.length - 1" aria-label="Descendre l’action" @click="move(index, 1)">↓</button>
          <button type="button" class="secondary-button" aria-label="Retirer l’action" @click="draft.actions.splice(index, 1)">×</button>
        </li>
      </ol>
      <h3>Ajouter une action</h3>
      <p v-if="discoveryError" role="status">{{ discoveryError }} <button type="button" class="secondary-button" @click="discover">Réessayer</button></p>
      <label>Type <select v-model="kind" @change="target = ''"><option value="light">Lumière Hue</option><option value="scene">Ambiance Hue</option><option value="room">Pièce Hue</option><option value="all_off">Éteindre toute la maison</option><option value="music">Spotify · Lecture / pause</option><option value="playlist">Spotify · Playlist ou album</option><option value="volume">Spotify · Volume</option><option value="shuffle">Spotify · Aléatoire</option><option value="repeat">Spotify · Répétition</option></select></label>
      <template v-if="kind === 'light'">
        <label>Lumière <select v-model="target"><option value="">Sélectionner</option><option v-for="light in lights" :key="light.id" :value="light.id">{{ light.name }}</option></select></label>
        <label>Commande <select v-model="on"><option :value="true">Allumer</option><option :value="false">Éteindre</option></select></label>
        <template v-if="on && selectedLight?.capabilities?.dimming"><label class="inline"><input v-model="dim" type="checkbox"> Régler la luminosité</label><label v-if="dim">Luminosité : {{ brightness }} % <input v-model.number="brightness" type="range" min="1" max="100"></label></template>
      </template>
      <label v-else-if="kind === 'scene'">Ambiance <select v-model="target"><option value="">Sélectionner</option><option v-for="scene in scenes" :key="scene.id" :value="scene.id">{{ scene.name }}</option></select></label>
      <template v-else-if="kind === 'room'">
        <label>Pièce <select v-model="target"><option value="">Sélectionner</option><option v-for="room in groups" :key="room.id" :value="room.id">{{ room.name }}</option></select></label>
        <label>Commande <select v-model="on"><option :value="true">Allumer</option><option :value="false">Éteindre</option></select></label>
        <template v-if="on"><label class="inline"><input v-model="dim" type="checkbox"> Régler la luminosité</label><label v-if="dim">Luminosité : {{ brightness }} % <input v-model.number="brightness" type="range" min="1" max="100"></label></template>
      </template>
      <p v-else-if="kind === 'all_off'">Éteint toutes les lumières du bridge Hue.</p>
      <label v-else-if="kind === 'volume'">Volume : {{ volume }} % <input v-model.number="volume" type="range" min="0" max="100"></label>
      <template v-else-if="kind === 'playlist'">
        <label>Rechercher un album ou une playlist <input v-model="musicQuery" @keydown.enter.prevent="discoverMusic"></label>
        <button type="button" class="secondary-button" :disabled="musicLoading || (musicQuery.trim().length > 0 && musicQuery.trim().length < 3)" @click="discoverMusic">{{ musicLoading ? 'Chargement…' : musicQuery.trim() ? 'Rechercher' : 'Mes playlists' }}</button>
        <p v-if="musicError" role="alert">{{ musicError }}</p>
        <label>Contenu <select v-model="target"><option value="">Sélectionner</option><option v-for="item in playlists" :key="item.uri" :value="item.uri">{{ item.name }}</option></select></label>
        <small>Lecture sur l’appareil choisi ci-dessous.</small>
      </template>
      <label v-else-if="kind==='shuffle'">Aléatoire <select v-model="shuffle"><option :value="true">Activer</option><option :value="false">Désactiver</option></select></label>
      <label v-else-if="kind==='repeat'">Répétition <select v-model="repeat"><option value="off">Désactiver</option><option value="context">Playlist / album</option><option value="track">Titre</option></select></label>
      <label v-else>Commande <select v-model="command"><option value="play">Reprendre la lecture</option><option value="pause">Pause</option></select></label>
      <template v-if="['music','playlist','volume','shuffle','repeat'].includes(kind)">
        <label>Appareil Spotify <select v-model="deviceId"><option value="">Préféré, sinon actif</option><option v-for="d in spotifyDevices" :key="d.id" :value="d.id">{{ d.name }}</option></select></label>
        <button type="button" class="secondary-button" @click="discoverDevices">Actualiser les appareils</button>
      </template>
      <button type="button" class="secondary-button" :disabled="(['light', 'scene', 'room', 'playlist'].includes(kind) && !target) || draft.actions.length >= 30" @click="add">Ajouter l’action</button>
      <div class="scenario-row"><button type="submit" class="primary-button" :disabled="!draft.name.trim() || !draft.actions.length || !!runningScenario || !scenarioReady || scenarioSaving">{{ scenarioSaving ? 'Enregistrement…' : 'Enregistrer' }}</button><button type="button" class="secondary-button" @click="draft = null">Annuler</button></div>
    </form>
  </div>
</template>
<style scoped>
.scenario-editor { display: grid; gap: 12px; margin-bottom: 16px; }
.scenario-row { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; padding: 8px 0; border-bottom: 1px solid var(--line); }
.scenario-name { flex: 1; min-width: 120px; }
.scenario-name small { display: block; color: var(--muted); }
label { display: grid; gap: 6px; }
label.inline { display: flex; align-items: center; }
input:not([type=checkbox]), select { color: var(--text); background: var(--panel-soft); border: 1px solid var(--line); border-radius: 8px; padding: 10px; min-width: 0; }
button { min-height: 44px; }
.appearance { display: flex; flex-wrap: wrap; gap: 8px; border: 1px solid var(--line); border-radius: 8px; padding: 8px; }
.appearance-option { min-width: 44px; display: inline-flex; align-items: center; justify-content: center; }
.appearance-option[aria-pressed=true] { outline: 2px solid var(--accent); outline-offset: 1px; }
.swatch { width: 22px; height: 22px; border-radius: 50%; border: 1px solid var(--muted); }
</style>
