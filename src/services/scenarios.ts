import { ref } from 'vue'
import { Zap, Moon, Sunrise, Clapperboard, DoorOpen, Music, Lightbulb, House } from 'lucide-vue-next'
import { scenarioApi } from './homeService'

export type ScenarioAction =
  | { kind: 'light' | 'room'; id: string; label: string; on: boolean; brightness?: number }
  | { kind: 'scene'; id: string; label: string }
  | { kind: 'music'; command: 'play' | 'pause'; deviceId?:string }
  | { kind: 'shuffle'; enabled:boolean; deviceId?:string }
  | { kind: 'repeat'; state:'off'|'context'|'track'; deviceId?:string }
  | { kind: 'all_off' }
  | { kind: 'volume'; volume: number; deviceId?:string }
  | { kind: 'playlist'; uri: string; label: string; deviceId?:string }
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
  if (action.kind === 'light' || action.kind === 'room') return action.label + (action.on ? ' · Allumer' + (action.brightness !== undefined ? ' ' + action.brightness + '%' : '') : ' · Éteindre')
  if (action.kind === 'scene') return 'Ambiance Hue · ' + action.label
  if (action.kind === 'all_off') return 'Hue · Éteindre toute la maison'
  if (action.kind === 'shuffle') return 'Spotify · Aléatoire '+(action.enabled?'activé':'désactivé')
  if (action.kind === 'repeat') return 'Spotify · Répétition '+({off:'désactivée',context:'playlist / album',track:'titre'}[action.state])
  if (action.kind === 'volume') return 'Spotify · Volume ' + action.volume + '%'
  if (action.kind === 'playlist') return 'Spotify · ' + action.label
  if (action.kind !== 'music') return 'Action inconnue'
  return action.command === 'play' ? 'Spotify · Reprendre' : 'Spotify · Pause'
}
export async function runScenario(scenario: Scenario) {
  if (runningScenario.value || !scenario.actions.length) return
  runningScenario.value = scenario.id
  scenarioFeedback.value = ''
  scenarioFailed.value = false
  try {
    const result = await scenarioApi.run(scenario.id)
    scenarioFailed.value = result.status !== 'ok'
    scenarioFeedback.value = scenario.name + ' : ' + result.completed + '/' + result.total + ' action(s) exécutée(s).' + (result.error ? ' ' + result.error : '')
  } catch (e) {
    scenarioFailed.value = true
    scenarioFeedback.value = scenario.name + ' : résultat non confirmé. ' + (e instanceof Error ? e.message : 'Erreur inconnue')
  } finally { runningScenario.value = null }
}
