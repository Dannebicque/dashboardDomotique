import { ref } from 'vue'
import { realHomeApi, integrationApi } from './homeService'

export type ScenarioAction =
  | { kind: 'light'; id: string; label: string; on: boolean; brightness?: number }
  | { kind: 'scene'; id: string; label: string }
  | { kind: 'music'; command: 'play' | 'pause' }
export interface Scenario { id: string; name: string; pinned: boolean; actions: ScenarioAction[] }
const key = 'dashboard-scenarios-v1'
function read(): Scenario[] {
  try {
    const data = JSON.parse(localStorage.getItem(key) ?? '[]')
    return Array.isArray(data) ? data.filter(s => typeof s?.id === 'string' && typeof s.name === 'string' && Array.isArray(s.actions)) : []
  } catch { return [] }
}
export const scenarios = ref<Scenario[]>(read())
export const runningScenario = ref<string | null>(null)
export const scenarioFeedback = ref('')
export const scenarioFailed = ref(false)
export function saveScenarios(next: Scenario[]) {
  localStorage.setItem(key, JSON.stringify(next))
  scenarios.value = next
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
