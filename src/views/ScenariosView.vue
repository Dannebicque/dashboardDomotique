<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import TopBar from '../components/TopBar.vue'
import { realHomeApi, type ApiLight, type HueScene } from '../services/homeService'
import { scenarioIcons, scenarioColors, scenarioIcon, scenarioColor, newScenarioId, scenarios, loadScenarios, scenarioReady, scenarioSaving, scenarioLoadError, saveScenarios, actionLabel, runScenario, runningScenario, scenarioFeedback, scenarioFailed, type Scenario, type ScenarioAction } from '../services/scenarios'
const lights = ref<ApiLight[]>([])
const scenes = ref<HueScene[]>([])
const discoveryError = ref('')
const error = ref('')
const draft = ref<Scenario | null>(null)
const kind = ref<'light' | 'scene' | 'music'>('light')
const target = ref('')
const on = ref(true)
const dim = ref(false)
const brightness = ref(50)
const command = ref<'play' | 'pause'>('pause')
const selectedLight = computed(() => lights.value.find(light => light.id === target.value))
async function discover() {
  const [l, s] = await Promise.allSettled([realHomeApi.lights(), realHomeApi.scenes()])
  if (l.status === 'fulfilled') lights.value = l.value
  if (s.status === 'fulfilled') scenes.value = s.value
  discoveryError.value = l.status === 'rejected' || s.status === 'rejected' ? 'Certains équipements Hue sont indisponibles.' : ''
}
onMounted(() => { void discover(); void loadScenarios() })
function edit(s?: Scenario) {
  error.value = ''
  draft.value = s ? JSON.parse(JSON.stringify(s)) : { id: newScenarioId(), name: '', pinned: true, actions: [] }
  target.value = ''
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
  } else action = { kind: 'music', command: command.value }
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
      <div class="panel-heading"><h2>Mes scénarios</h2><button class="primary-button" :disabled="!!runningScenario || !scenarioReady || scenarioSaving" @click="edit()">Nouveau</button></div>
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
      <label>Type <select v-model="kind" @change="target = ''"><option value="light">Lumière Hue</option><option value="scene">Ambiance Hue</option><option value="music">Spotify</option></select></label>
      <template v-if="kind === 'light'">
        <label>Lumière <select v-model="target"><option value="">Sélectionner</option><option v-for="light in lights" :key="light.id" :value="light.id">{{ light.name }}</option></select></label>
        <label>Commande <select v-model="on"><option :value="true">Allumer</option><option :value="false">Éteindre</option></select></label>
        <template v-if="on && selectedLight?.capabilities?.dimming"><label class="inline"><input v-model="dim" type="checkbox"> Régler la luminosité</label><label v-if="dim">Luminosité : {{ brightness }} % <input v-model.number="brightness" type="range" min="1" max="100"></label></template>
      </template>
      <label v-else-if="kind === 'scene'">Ambiance <select v-model="target"><option value="">Sélectionner</option><option v-for="scene in scenes" :key="scene.id" :value="scene.id">{{ scene.name }}</option></select></label>
      <label v-else>Commande <select v-model="command"><option value="play">Reprendre la lecture</option><option value="pause">Pause</option></select></label>
      <button type="button" class="secondary-button" :disabled="(kind !== 'music' && !target) || draft.actions.length >= 30" @click="add">Ajouter l’action</button>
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
