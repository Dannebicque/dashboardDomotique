import type { Room, SensorSnapshot, SpotifySnapshot, WeatherSnapshot } from '../types/home'

export interface DashboardData {
  indoor: SensorSnapshot | null
  outdoor: SensorSnapshot | null
  upstairs: SensorSnapshot | null
  weather: WeatherSnapshot | null
  spotify: SpotifySnapshot
  rooms: Room[]
}

export interface ClimateSensor {
  id: string
  name: string
  kind: 'indoor' | 'outdoor' | 'wind' | 'rain'
  moduleType: string
  reachable: boolean
  lastSeen: number | null
  batteryPercent: number | null
  temperature: number | null
  humidity: number | null
  co2: number | null
  noise: number | null
  pressure: number | null
  temperatureTrend: string | null
  pressureTrend: string | null
  minTemperature: number | null
  maxTemperature: number | null
  windStrength: number | null
  windAngle: number | null
  gustStrength: number | null
  gustAngle: number | null
  rain: number | null
  rain24h: number | null
}

interface DashboardApiResponse {
  weather: { available: boolean; temperature?: number; apparentTemperature?: number; min?: number; max?: number; rainProbability?: number; hourly?: Array<{ time: string; temperature: number; rainProbability: number }> }
  sensors: { available: boolean; items?: ClimateSensor[] }
  spotify: { available: boolean; isPlaying?: boolean; device?: { name: string; type: string; volumePercent: number | null } | null; track?: { title: string; artist: string; album: string; coverUrl: string; progressMs: number; durationMs: number } | null }
}

async function request<T>(path: string, options?: RequestInit, timeout = 15000): Promise<T> {
  const controller = new AbortController()
  const timer = window.setTimeout(() => controller.abort(), timeout)
  try {
  const response = await fetch(path, { cache: 'no-store', ...options, signal: controller.signal, headers: { 'Content-Type': 'application/json', ...options?.headers } })
  if (!response.ok) {
    const body = await response.text()
    let detail = ''
    if ((response.headers.get('content-type') ?? '').includes('json')) {
      try {
        const data = JSON.parse(body)
        const message = data.detail ?? data.message ?? data.error
        if (typeof message === 'string') detail = message.slice(0, 250)
      } catch { /* use status only */ }
    }
    throw new Error(`API ${response.status} (${path})${detail ? ': ' + detail : ''}`)
  }
  if (response.status === 204) return undefined as T
  if (!(response.headers.get('content-type') ?? '').includes('json')) {
    throw new Error(`Réponse API inattendue (${path})`)
  }
  return await response.json() as T
  } catch (error) {
    if (controller.signal.aborted) throw new Error(`Délai de réponse dépassé (${path})`)
    throw error
  } finally { window.clearTimeout(timer) }
}

const pendingReads = new Map<string, Promise<unknown>>()
function api<T>(path: string, options?: RequestInit): Promise<T> {
  if (options) return request<T>(path, options)
  const pending = pendingReads.get(path)
  if (pending) return pending as Promise<T>
  const promise = request<T>(path).finally(() => pendingReads.delete(path))
  pendingReads.set(path, promise)
  return promise
}

function mapDashboard(raw: DashboardApiResponse): DashboardData {
  const indoorSensors = raw.sensors.available ? raw.sensors.items?.filter((sensor) => sensor.kind === 'indoor' && sensor.temperature !== null) ?? [] : []
  const outdoorSensor = raw.sensors.available ? raw.sensors.items?.find((sensor) => sensor.kind === 'outdoor' && sensor.temperature !== null) : undefined
  const mainIndoor = indoorSensors.find((sensor) => sensor.name.toLowerCase() === 'salon') ?? indoorSensors[0]
  const floorSensor = indoorSensors.find((sensor) => sensor.name.toLowerCase().includes('etage') || sensor.name.toLowerCase().includes('étage')) ?? indoorSensors.find((sensor) => sensor.id !== mainIndoor?.id)

  return {
    indoor: mainIndoor ? { room: mainIndoor.name, temperature: mainIndoor.temperature!, humidity: mainIndoor.humidity ?? NaN, co2: mainIndoor.co2 ?? undefined, pressure: mainIndoor.pressure ?? undefined, status: 'good' } : null,
    upstairs: floorSensor ? { room: floorSensor.name, temperature: floorSensor.temperature!, humidity: floorSensor.humidity ?? NaN, status: 'good' } : null,
    outdoor: outdoorSensor ? { room: outdoorSensor.name, temperature: outdoorSensor.temperature!, humidity: outdoorSensor.humidity ?? NaN, status: 'good' } : null,
    weather: raw.weather.available ? {
      temperature: raw.weather.temperature ?? NaN,
      apparentTemperature: raw.weather.apparentTemperature ?? NaN,
      label: 'Prévisions locales',
      min: raw.weather.min ?? NaN,
      max: raw.weather.max ?? NaN,
      rainProbability: raw.weather.rainProbability ?? NaN,
      hourly: (raw.weather.hourly ?? []).map((hour) => ({ time: hour.time, temperature: hour.temperature, condition: hour.rainProbability > 50 ? 'rain' : 'cloudy' as const })),
    } : null,
    spotify: raw.spotify.available && raw.spotify.track
      ? { connected: true, isPlaying: raw.spotify.isPlaying ?? false, deviceName: raw.spotify.device?.name, deviceType: raw.spotify.device?.type, volumePercent: raw.spotify.device?.volumePercent, ...raw.spotify.track }
      : { title: 'Aucune lecture', artist: '', album: '', coverUrl: '', progressMs: 0, durationMs: 0, connected: raw.spotify.available, isPlaying: false },
    rooms: [],
  }
}

export const homeService = {
  async getDashboard(): Promise<DashboardData> {
    return mapDashboard(await api<DashboardApiResponse>('/api/dashboard'))
  },
  async getOverview() {
    const raw = await api<DashboardApiResponse>('/api/dashboard')
    return { dashboard: mapDashboard(raw), climate: raw.sensors.items ?? [] }
  },
  async getClimate(): Promise<{ available: boolean; items: ClimateSensor[] }> {
    try {
      const raw = await api<DashboardApiResponse>('/api/dashboard')
      return { available: raw.sensors.available, items: raw.sensors.items ?? [] }
    } catch {
      return { available: false, items: [] }
    }
  },
  async getRooms(): Promise<Room[]> {
    return api<Room[]>('/api/rooms')
  },
}

export interface ApiLight {
  id: string
  name: string
  on: boolean
  brightness: number
  status: 'online' | 'offline' | 'updating'
  capabilities?: { dimming: boolean; colorTemperature: boolean; color: boolean; gradient: boolean }
  colorTemperature?: number | null
  colorTemperatureMin?: number | null
  colorTemperatureMax?: number | null
  color?: { x: number; y: number } | null
}

export interface HueScene {
  id: string
  name: string
  roomId: string | null
  status: string
}

export const realHomeApi = {
  groups: () => api<Array<{id: string; name: string}>>('/api/integrations/hue/groups'),
  lights: () => api<ApiLight[]>('/api/lights'),
  rooms: () => api<Room[]>('/api/rooms'),
  hueEvents: (onChange: () => void) => {
    let connected = false
    let debounce: number | undefined
    let lastStatus = 0
    const refresh = () => {
      if (document.visibilityState !== 'visible') return
      if (debounce !== undefined) return
      debounce = window.setTimeout(() => { debounce = undefined; onChange() }, 350)
    }
    // Vite development keeps polling; only production Nginx routes to the relay.
    const source = !import.meta.env.DEV && typeof EventSource !== 'undefined' ? new EventSource('/api/integrations/hue/events') : null
    source?.addEventListener('change', refresh)
    source?.addEventListener('status', (event) => {
      try {
        const next = JSON.parse((event as MessageEvent).data).connected === true
        if (next && !connected) refresh()
        connected = next
        lastStatus = Date.now()
      } catch { connected = false }
    })
    if (source) source.onerror = () => { connected = false }
    const timer = window.setInterval(() => {
      if (!connected || Date.now()-lastStatus > 35000) refresh()
    }, 5000)
    const reconcile = window.setInterval(refresh, 60000)
    document.addEventListener('visibilitychange', refresh)
    return { close: () => { source?.close(); window.clearInterval(timer); window.clearInterval(reconcile); if (debounce !== undefined) window.clearTimeout(debounce); document.removeEventListener('visibilitychange',refresh) } }
  },
  scenes: () => api<HueScene[]>('/api/integrations/hue/scenes'),
  recallScene: (id: string) => api<void>(`/api/integrations/hue/scenes/${id}/recall`, { method: 'POST' }),
  updateLight: (id: string, payload: { on?: boolean; brightness?: number; colorTemperature?: number; color?: { x: number; y: number } }) => api<ApiLight>(`/api/lights/${id}`, { method: 'PUT', body: JSON.stringify(payload) }),
  hueStatus: () => api<{ provider: 'hue'; configured: boolean }>('/api/integrations/hue'),
  pairHue: () => api<{ configured: boolean }>('/api/integrations/hue/pair', { method: 'POST' }),
  configureHue: (applicationKey: string) => api<{ configured: boolean }>('/api/integrations/hue', { method: 'PUT', body: JSON.stringify({ applicationKey }) }),
  disconnectHue: () => api<void>('/api/integrations/hue', { method: 'DELETE' }),
}

export interface SpotifyTrackApi {
  name: string
  duration_ms: number
  artists?: Array<{ name: string }>
  album?: { name?: string; images?: Array<{ url: string }> }
}

export interface SpotifyPlayback {
  is_playing: boolean
  progress_ms: number
  device?: { id?: string; name?: string; type?: string; volume_percent?: number | null }
  item?: SpotifyTrackApi | null
}

export interface SpotifyQueue {
  currently_playing?: SpotifyTrackApi | null
  queue?: SpotifyTrackApi[]
}

export interface SpotifySearchItem {
  uri: string
  name: string
  artists?: Array<{ name: string }>
  album?: { images?: Array<{ url: string }> }
  images?: Array<{ url: string }>
  owner?: { display_name?: string }
}
export type SpotifySearchResponse = Partial<Record<'tracks' | 'artists' | 'albums' | 'playlists', { items: Array<SpotifySearchItem | null> }>>

export type SpotifyLibraryKind = 'playlists' | 'favorites' | 'recent'
export interface SpotifyLibraryResponse {
  items?: Array<SpotifySearchItem | { track?: SpotifySearchItem | null } | null>
}

export const integrationApi = {
  spotifyLibrary: (kind: SpotifyLibraryKind) => api<SpotifyLibraryResponse>('/api/integrations/spotify/library/' + kind),
  spotifySearch: (q: string, type: string) => api<SpotifySearchResponse>('/api/integrations/spotify/search?' + new URLSearchParams({ q, type })),
  spotifyPlayUri: (uri: string, deviceId: string) => api<void>('/api/integrations/spotify/play', { method: 'PUT', body: JSON.stringify({ uri, deviceId }) }),
  spotifyEnqueue: (uri: string, deviceId: string) => api<void>('/api/integrations/spotify/queue', { method: 'POST', body: JSON.stringify({ uri, deviceId }) }),
  weather: () => api<Record<string, unknown>>('/api/weather'),
  spotify: () => api<{ configured: boolean; playback: SpotifyPlayback | null }>('/api/integrations/spotify'),
  spotifyQueue: () => api<SpotifyQueue>('/api/integrations/spotify/queue'),
  spotifyCommand: (command: 'play' | 'pause' | 'next' | 'previous') => api<void>(`/api/integrations/spotify/player/${command}`, { method: 'POST' }),
  spotifyPreferred: () => api<{deviceId:string|null}>('/api/integrations/spotify/preferred-device'),
  spotifySavePreferred: (deviceId:string) => api<{deviceId:string|null}>('/api/integrations/spotify/preferred-device',{method:'PUT',body:JSON.stringify({deviceId})}),
  spotifyDevices: () => api<{ devices: Array<{ id: string; name: string; type: string; is_active: boolean; volume_percent: number | null }> }>('/api/integrations/spotify/devices'),
  spotifyVolume: (volume: number) => api<void>('/api/integrations/spotify/volume', { method: 'PUT', body: JSON.stringify({ volume }) }),
  spotifyShuffle: (enabled: boolean) => api<void>('/api/integrations/spotify/shuffle', { method: 'PUT', body: JSON.stringify({ enabled }) }),
  spotifyRepeat: (state: 'off' | 'context' | 'track') => api<void>('/api/integrations/spotify/repeat', { method: 'PUT', body: JSON.stringify({ state }) }),
  spotifyTransfer: (deviceId: string) => api<void>('/api/integrations/spotify/device', { method: 'PUT', body: JSON.stringify({ deviceId }) }),
}

export interface IntegrationStatus { configured: boolean; local: boolean; status?: string }

export const settingsApi = {
  integrations: () => api<Record<'hue' | 'tahoma' | 'netatmo' | 'spotify' | 'weather', IntegrationStatus>>('/api/integrations'),
  connectSpotifyUrl: '/api/integrations/spotify/connect',
  connectNetatmoUrl: '/api/integrations/netatmo/connect',
  pairHue: () => realHomeApi.pairHue(),
  configureHue: (applicationKey: string) => realHomeApi.configureHue(applicationKey),
  disconnectHue: () => realHomeApi.disconnectHue(),
  disconnectSpotify: () => api<void>('/api/integrations/spotify', { method: 'DELETE' }),
  disconnectNetatmo: () => api<void>('/api/integrations/netatmo', { method: 'DELETE' }),
  configureTahoma: (token: string) => api<{ configured: boolean }>('/api/integrations/tahoma', { method: 'PUT', body: JSON.stringify({ token }) }),
  disconnectTahoma: () => api<void>('/api/integrations/tahoma', { method: 'DELETE' }),
}

export const scenarioApi = {
  run: (id: string) => request<{ status: string; completed: number; total: number; error?: string }>('/api/scenarios/' + encodeURIComponent(id) + '/run', { method: 'POST' }, 55000),
  list: () => api<{ revision: number; scenarios: import('./scenarios').Scenario[] }>('/api/scenarios'),
  save: (revision: number, scenarios: import('./scenarios').Scenario[]) => api<{ revision: number; scenarios: import('./scenarios').Scenario[] }>('/api/scenarios', { method: 'PUT', body: JSON.stringify({ revision, scenarios }) }),
}

export interface AutomationRule { id: string; scenarioId: string; enabled: boolean; time: string; days: number[]; trigger?: 'time' | 'sunrise' | 'sunset' | 'climate'; offset?: number; condition?: {sensorId:string; metric:string; direction:'above'|'below'; threshold:number; hysteresis:number; cooldown:number} }
export interface AutomationHistory { ruleId: string; scenarioId: string; at: string; result: { status: string; completed?: number; total?: number; error?: string } }
export const automationApi = {
  list: () => api<{revision: number; rules: AutomationRule[]}>('/api/automations'),
  save: (revision: number, rules: AutomationRule[]) => api<{revision: number; rules: AutomationRule[]}>('/api/automations', {method:'PUT',body:JSON.stringify({revision,rules})}),
  history: () => api<AutomationHistory[]>('/api/automations/history'),
}

export interface ClimateHistoryPoint { id: string; name: string; at: number; values: Record<string, number> }
export const climateHistoryApi = { list: (hours: 24 | 168 | 720) => api<ClimateHistoryPoint[]>('/api/climate/history?hours=' + hours) }
