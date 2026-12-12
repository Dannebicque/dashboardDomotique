<script setup lang="ts">
import { ref, onMounted } from 'vue'
import TopBar from '../components/TopBar.vue'
import { automationApi, scenarioApi, type AutomationRule, type AutomationHistory } from '../services/homeService'
import { newScenarioId, type Scenario } from '../services/scenarios'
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
  draft.value = rule ? {...rule,days:[...rule.days]} : {id:newScenarioId(),scenarioId:scenarios.value[0]?.id ?? '',enabled:false,time:'07:00',days:[1,2,3,4,5]}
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
        <div class="automation-name"><strong>{{ name(r.scenarioId) }} · {{ !r.trigger || r.trigger === 'time' ? r.time : (r.trigger === 'sunrise' ? 'Lever du soleil' : 'Coucher du soleil') + ' (' + (r.offset ?? 0) + ' min)' }}</strong><small>{{ r.days.map(d=>days[d-1]).join(' · ') }} · {{ r.enabled ? 'Actif' : 'Inactif' }}</small></div>
        <button class="secondary-button" :disabled="busy || !ready" @click="persist(rules.map(item=>item.id===r.id?{...item,enabled:!item.enabled}:item))">{{ r.enabled ? 'Désactiver' : 'Activer' }}</button>
        <button class="secondary-button" :disabled="busy || !ready" @click="edit(r)">Modifier</button>
        <button class="secondary-button" :disabled="busy || !ready" @click="remove(r)">Supprimer</button>
      </div>
    </section>
    <form v-if="draft" class="panel automation-panel" @submit.prevent="save">
      <h2>Programmer un scénario</h2>
      <label>Scénario <select v-model="draft.scenarioId" required><option v-for="s in scenarios" :key="s.id" :value="s.id">{{ s.name }}</option></select></label>
      <label>Déclencheur <select v-model="draft.trigger"><option :value="undefined">Heure fixe</option><option value="time">Heure fixe (explicite)</option><option value="sunrise">Lever du soleil</option><option value="sunset">Coucher du soleil</option></select></label>
      <label v-if="!draft.trigger || draft.trigger === 'time'">Heure <input v-model="draft.time" type="time" required></label>
      <label v-else>Décalage (minutes, négatif avant) <input :value="draft.offset ?? 0" type="number" min="-120" max="120" @input="draft.offset = Number(($event.target as HTMLInputElement).value)"></label>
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
select,input[type=time] { color:var(--text); background:var(--panel-soft); border:1px solid var(--line); padding:10px; border-radius:8px; }
button { min-height:44px; }
</style>
