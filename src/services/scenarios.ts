import { ref } from 'vue'
import { Zap, Moon, Sunrise, Clapperboard, DoorOpen, Music, Lightbulb, House } from 'lucide-vue-next'
import { realHomeApi, integrationApi, scenarioApi } from './homeService'

export type ScenarioAction =
  | { kind: 'light'; id: string; label: string; on: boolean; brightness?: number }
  | { kind: 'scene'; id: string; label: string }
  | { kind: 'music'; command: 'play' | 'pause' }
export const scenarioIcons = { zap: Zap, moon: Moon, sunrise: Sunrise, cinema: Clapperboard, departure: DoorOpen, music: Music, light: Lightbulb, home: House }
export const scenarioColors = ['#9ecb7d', '#e5c080', '#a4addc', '#c1a0d8', '#79c5c0', '#e4a29b']
export interface Scenario { id: string; name: string; pinned: boolean; actions: ScenarioAction[]; icon?: keyof typeof scenarioIcons; color?: string }
export function scenarioIcon(s: Scenario) { return s.icon && Object.prototype.hasOwnProperty.call(scenarioIcons, s.icon) ? scenarioIcons[s.icon] : Zap }
export function scenarioColor(s: Scenario) { return s.color && scenarioColors.includes(s.color) ? s.color : 'var(--accent)' }
export function newScenarioId() { return crypto.randomUUID?.() ?? Date.now().toString(36) + Math.random().toString(36).slice(2) }
const key = 'dashboard-scenarios-v1'
function read(): Scenario[] {
  try {
    const data = JSON.parse(localStorage.getItem(key) ?? '[]')
    return Array.isArray(data) ? data.filter(s => typeof s?.id === 'string' && typeof s.name === 'string' && Array.isArray(s.actions)) : []
  } catch { return [] }
}
export const scenarios = ref<Scenario[]>([])
export const scenarioReady = ref(false)
export const scenarioSaving = ref(false)
export const scenarioLoadError = ref('')
let revision = 0
let loading = false
export async function loadScenarios() {
  if (loading || scenarioSaving.value) return
  loading = true
  try {
    let data = await scenarioApi.list()
    const legacy = read()
    if (data.revision === 0 && legacy.length) data = await scenarioApi.save(0, legacy)
    revision = data.revision
    scenarios.value = data.scenarios
    scenarioReady.value = true
    scenarioLoadError.value = ''
  } catch (e) { scenarioReady.value = false; scenarioLoadError.value = e instanceof Error ? e.message : 'Scénarios serveur indisponibles. Réessayez.' }
  finally { loading = false }
}
export const runningScenario = ref<string | null>(null)
export const scenarioFeedback = ref('')
export const scenarioFailed = ref(false)
export async function saveScenarios(next: Scenario[]) {
  if (!scenarioReady.value || scenarioSaving.value || loading) throw new Error('Scénarios indisponibles ou sauvegarde en cours.')
  scenarioSaving.value = true
  try {
    const data = await scenarioApi.save(revision, next)
    revision = data.revision
    scenarios.value = data.scenarios
  } finally { scenarioSaving.value = false }
}
export function actionLabel(action: ScenarioAction): string {
  if (action.kind === 'light') return action.label + (action.on ? ' · Allumer' + (action.brightness !== undefined ? ' ' + action.brightness + '%' : '') : ' · Éteindre')
  if (action.kind === 'scene') return 'Ambiance Hue · ' + action.label
  return action.command === 'play' ? 'Spotify · Reprendre' : 'Spotify · Pause'
}
export async function runScenario(scenario: Scenario) {
  if (runningScenario.value || !scenario.actions.length) return
  runningScenario.value = scenario.id
  scenarioFeedback.value = ''
  scenarioFailed.value = false
  let completed = 0
  try {
    for (const action of scenario.actions) {
      if (action.kind === 'light') await realHomeApi.updateLight(action.id, { on: action.on, ...(action.on && action.brightness !== undefined ? { brightness: action.brightness } : {}) })
      else if (action.kind === 'scene') await realHomeApi.recallScene(action.id)
      else if (action.kind === 'music') await integrationApi.spotifyCommand(action.command)
      else throw new Error('Action non prise en charge')
      completed++
    }
    scenarioFeedback.value = scenario.name + ' : ' + completed + ' action(s) exécutée(s).'
  } catch (e) {
    scenarioFailed.value = true
    scenarioFeedback.value = scenario.name + ' : arrêt après ' + completed + '/' + scenario.actions.length + ' actions. ' + (e instanceof Error ? e.message : 'Erreur inconnue')
  } finally { runningScenario.value = null }
}
