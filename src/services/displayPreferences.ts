import { reactive, ref, watch } from 'vue'

const defaults = { darkMode: true, keepAwake: true, showWeather: true, compactHome: false, kioskMode: false, autoHome: true, nightMode: false }
const key = 'dashboard-display-preferences-v1'
function load() {
  const result = { ...defaults }
  try {
    const saved = JSON.parse(localStorage.getItem(key) ?? '{}')
    for (const name of Object.keys(defaults) as Array<keyof typeof defaults>) {
      if (typeof saved?.[name] === 'boolean') result[name] = saved[name]
    }
  } catch { /* defaults remain usable */ }
  return result
}
export const displayPreferences = reactive(load())
const scheduleKey = 'dashboard-kiosk-schedule-v1'
function loadSchedule() {
  const defaults = {start:'22:30',end:'07:00',idleMinutes:5}
  try {
    const s=JSON.parse(localStorage.getItem(scheduleKey)??'{}')
    for(const k of ['start','end'] as const) if(typeof s[k]==='string' && /^([01]\d|2[0-3]):[0-5]\d$/.test(s[k])) defaults[k]=s[k]
    if([1,2,5,10,15,30].includes(s.idleMinutes)) defaults.idleMinutes=s.idleMinutes
  } catch {}
  return defaults
}
export const kioskSchedule=reactive(loadSchedule())
watch(kioskSchedule,()=>{try{localStorage.setItem(scheduleKey,JSON.stringify(kioskSchedule))}catch{}})
export const wakeStatus = ref('')

let lock: WakeLockSentinel | null = null
let requesting = false
async function syncWakeLock() {
  if (!displayPreferences.keepAwake || document.visibilityState !== 'visible') {
    if (lock) { const previous = lock; lock = null; await previous.release().catch(() => {}) }
    wakeStatus.value = displayPreferences.keepAwake ? 'En attente' : 'Désactivé'
    return
  }
  if (!('wakeLock' in navigator) || !window.isSecureContext) {
    wakeStatus.value = 'Non disponible : utiliser HTTPS ou le mode kiosque'
    return
  }
  if (lock || requesting) return
  requesting = true
  try {
    const acquired = await navigator.wakeLock.request('screen')
    if (!displayPreferences.keepAwake || document.visibilityState !== 'visible') {
      await acquired.release()
      return
    }
    lock = acquired
    wakeStatus.value = 'Actif'
    acquired.addEventListener('release', () => {
      if (lock === acquired) { lock = null; wakeStatus.value = 'En attente' }
    })
  } catch { wakeStatus.value = 'Refusé par le navigateur' }
  finally { requesting = false }
}
watch(displayPreferences, () => {
  document.documentElement.dataset.theme = displayPreferences.darkMode ? 'dark' : 'light'
  document.documentElement.classList.toggle('compact-home', displayPreferences.compactHome)
  try { localStorage.setItem(key, JSON.stringify(displayPreferences)) } catch { /* storage unavailable */ }
}, { immediate: true })
watch(() => displayPreferences.keepAwake, () => void syncWakeLock(), { immediate: true })
document.addEventListener('visibilitychange', () => void syncWakeLock())
window.addEventListener('pageshow', () => void syncWakeLock())

window.setInterval(()=>{if(displayPreferences.keepAwake && !lock && document.visibilityState==='visible') void syncWakeLock()},30000)
