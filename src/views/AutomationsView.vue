<script setup lang="ts">
import { ref, onMounted } from 'vue'
import TopBar from '../components/TopBar.vue'
import { climateHistoryApi, automationApi, scenarioApi, type AutomationRule, type AutomationHistory } from '../services/homeService'
import { newScenarioId, type Scenario } from '../services/scenarios'
const climateSensors = ref<Array<{id:string;name:string;metrics:string[]}>>([])
const climateError = ref('')
const metricLabels: Record<string,string> = {temperature:'Température (°C)',humidity:'Humidité (%)',co2:'CO₂ (ppm)',pressure:'Pression (hPa)',wind:'Vent (km/h)',gust:'Rafales (km/h)',rain:'Pluie (mm)',rain24h:'Cumul 24 h (mm)'}
async function loadClimate(){try{const map=new Map<string,{id:string;name:string;metrics:string[]}>();for(const p of await climateHistoryApi.list(24)){const old=map.get(p.id);map.set(p.id,{id:p.id,name:p.name,metrics:[...new Set([...(old?.metrics??[]),...Object.keys(p.values)])]})}climateSensors.value=[...map.values()];climateError.value=''}catch(e){climateError.value=String(e)}}
function changeTrigger(){if(draft.value?.trigger==='climate'){draft.value.condition ??= {sensorId:'',metric:'temperature',direction:'above',threshold:25,hysteresis:1,cooldown:30};void loadClimate()}}
function changeSensor(){const c=draft.value?.condition;if(c)c.metric=climateSensors.value.find(s=>s.id===c.sensorId)?.metrics[0]??'temperature'}
const rules = ref<AutomationRule[]>([])
const scenarios = ref<Scenario[]>([])
const history = ref<AutomationHistory[]>([])
const draft = ref<AutomationRule | null>(null)
const busy = ref(false)
const ready = ref(false)
const error = ref('')
let revision = 0
const days = ['Lun','Mar','Mer','Jeu','Ven','Sam','Dim']
const name = (id: string) => scenarios.value.find(s => s.id === id)?.name ?? 'Scénario supprimé'
async function load() {
  if (busy.value) return
  busy.value = true; error.value = ''
  try {
    const [a,s,h] = await Promise.all([automationApi.list(),scenarioApi.list(),automationApi.history()])
    revision = a.revision; rules.value = a.rules; scenarios.value = s.scenarios; history.value = h; ready.value = true
  } catch(e) { ready.value = false; error.value = String(e) }
  finally { busy.value = false }
}
onMounted(load)
function edit(rule?: AutomationRule) {
  draft.value = rule ? {...rule,days:[...rule.days],condition:rule.condition?{...rule.condition}:undefined} : {id:newScenarioId(),scenarioId:scenarios.value[0]?.id ?? '',enabled:false,time:'07:00',days:[1,2,3,4,5]}
  changeTrigger()
}
async function persist(next: AutomationRule[]) {
  if (busy.value || !ready.value) return false
  busy.value = true; error.value = ''
  try { const a = await automationApi.save(revision,next); revision = a.revision; rules.value = a.rules; return true }
  catch(e) { error.value = String(e); return false }
  finally { busy.value = false }
}
async function save() {
  const d = draft.value
  if (!d || !d.days.length || !d.scenarioId) return
  if (await persist(rules.value.some(r=>r.id===d.id)?rules.value.map(r=>r.id===d.id?d:r):[...rules.value,d])) draft.value=null
}
async function remove(r: AutomationRule) {
  if (window.confirm('Supprimer cet automatisme ?')) await persist(rules.value.filter(item=>item.id!==r.id))
}
</script>
<template>
  <div class="page">
    <TopBar />
    <section class="panel automation-panel">
      <div class="panel-heading"><h2>Automatismes</h2><RouterLink to="/scenarios" class="secondary-button">Scénarios</RouterLink></div>
      <p>Horaires locaux · Europe/Paris</p>
      <p v-if="error" role="alert">{{ error }}</p>
      <div class="automation-row"><button class="primary-button" :disabled="busy || !ready || !scenarios.length" @click="edit()">Nouveau</button><button class="secondary-button" :disabled="busy" @click="load">Actualiser</button></div>
      <p v-if="!rules.length">Aucun automatisme configuré.</p>
      <div v-for="r in rules" :key="r.id" class="automation-row">
        <div class="automation-name"><strong>{{ name(r.scenarioId) }} · {{ !r.trigger || r.trigger === 'time' ? r.time : r.trigger === 'climate' ? (metricLabels[r.condition?.metric ?? ''] ?? 'Mesure') + ' ' + (r.condition?.direction==='above'?'≥':'≤') + ' ' + r.condition?.threshold : (r.trigger === 'sunrise' ? 'Lever du soleil' : 'Coucher du soleil') + ' (' + (r.offset ?? 0) + ' min)' }}</strong><small>{{ r.days.map(d=>days[d-1]).join(' · ') }} · {{ r.enabled ? 'Actif' : 'Inactif' }}</small></div>
        <button class="secondary-button" :disabled="busy || !ready" @click="persist(rules.map(item=>item.id===r.id?{...item,enabled:!item.enabled}:item))">{{ r.enabled ? 'Désactiver' : 'Activer' }}</button>
        <button class="secondary-button" :disabled="busy || !ready" @click="edit(r)">Modifier</button>
        <button class="secondary-button" :disabled="busy || !ready" @click="remove(r)">Supprimer</button>
      </div>
    </section>
    <form v-if="draft" class="panel automation-panel" @submit.prevent="save">
      <h2>Programmer un scénario</h2>
      <label>Scénario <select v-model="draft.scenarioId" required><option v-for="s in scenarios" :key="s.id" :value="s.id">{{ s.name }}</option></select></label>
      <label>Déclencheur <select v-model="draft.trigger" @change="changeTrigger"><option :value="undefined">Heure fixe</option><option value="climate">Seuil Netatmo</option><option value="sunrise">Lever du soleil</option><option value="sunset">Coucher du soleil</option></select></label>
      <label v-if="!draft.trigger || draft.trigger === 'time'">Heure <input v-model="draft.time" type="time" required></label>
      <label v-else-if="draft.trigger !== 'climate'">Décalage (minutes, négatif avant) <input :value="draft.offset ?? 0" type="number" min="-120" max="120" @input="draft.offset = Number(($event.target as HTMLInputElement).value)"></label>
      <template v-if="draft.trigger==='climate' && draft.condition">
        <p v-if="climateError" role="alert">{{ climateError }}</p>
        <p v-if="!climateSensors.length">Aucun capteur avec des mesures historiques disponibles.</p>
        <label>Capteur <select v-model="draft.condition.sensorId" required @change="changeSensor"><option value="">Sélectionner</option><option v-for="s in climateSensors" :key="s.id" :value="s.id">{{ s.name }}</option></select></label>
        <label>Mesure <select v-model="draft.condition.metric"><option v-for="m in climateSensors.find(s=>s.id===draft?.condition?.sensorId)?.metrics ?? []" :key="m" :value="m">{{ metricLabels[m] ?? m }}</option></select></label>
        <label>Direction <select v-model="draft.condition.direction"><option value="above">Au-dessus ou égal</option><option value="below">En dessous ou égal</option></select></label>
        <label>Seuil <input v-model.number="draft.condition.threshold" type="number" step="any" required></label>
        <label>Hystérésis <input v-model.number="draft.condition.hysteresis" type="number" min="0.01" step="any" required></label>
        <label>Délai minimal (min) <input v-model.number="draft.condition.cooldown" type="number" min="5" max="1440" required></label>
        <small>La règle attend un franchissement après réarmement. Les mesures de plus de 15 minutes sont ignorées.</small>
      </template>
      <fieldset><legend>Jours</legend><div class="automation-row"><label v-for="(day,i) in days" :key="day"><input v-model="draft.days" type="checkbox" :value="i+1"> {{ day }}</label></div></fieldset>
      <label><input v-model="draft.enabled" type="checkbox"> Activer la programmation</label>
      <div class="automation-row"><button class="primary-button" type="submit" :disabled="busy || !ready || !draft.days.length || !draft.scenarioId">Enregistrer</button><button class="secondary-button" type="button" @click="draft=null">Annuler</button></div>
    </form>
    <section class="panel automation-panel">
      <h2>Historique automatique</h2>
      <p v-if="!history.length">Aucune exécution enregistrée.</p>
      <div v-for="(entry,i) in history" :key="i" class="automation-row">
        <div class="automation-name"><strong>{{ name(entry.scenarioId) }}</strong><small>{{ new Date(entry.at).toLocaleString('fr-FR') }}</small></div>
        <span>{{ entry.result.status === 'ok' ? 'Réussi' : entry.result.status === 'busy' ? 'Occupé' : 'Échec' }}</span>
        <small v-if="entry.result.error">{{ entry.result.error }}</small>
      </div>
    </section>
  </div>
</template>
<style scoped>
.automation-panel { display:grid; gap:12px; margin-bottom:16px; }
.automation-row { display:flex; flex-wrap:wrap; align-items:center; gap:8px; }
.automation-name { flex:1; min-width:140px; }
.automation-name small { display:block; color:var(--muted); }
select,input[type=time],input[type=number] { color:var(--text); background:var(--panel-soft); border:1px solid var(--line); padding:10px; border-radius:8px; }
button { min-height:44px; }
</style>
