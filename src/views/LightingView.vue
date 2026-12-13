<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { Lightbulb } from 'lucide-vue-next'
import TopBar from '../components/TopBar.vue'
import { realHomeApi } from '../services/homeService'
import type { HueScene } from '../services/homeService'
import type { Light, Room } from '../types/home'

const rooms = ref<Room[]>([])
const selectedRoomId = ref('')
const loading = ref(true)
const error = ref('')
const scenes = ref<HueScene[]>([])
const sceneLoadingId = ref('')
const lastRecalledSceneId = ref<string | null>(null)

const room = computed(() => rooms.value.find((item) => item.id === selectedRoomId.value) ?? rooms.value[0])
const totalLightsOn = computed(() => rooms.value.flatMap((item) => item.lights).filter((light) => light.on).length)
const roomScenes = computed(() => {
  const hueRoomIds = room.value?.hueRoomIds ?? [room.value?.id].filter((id): id is string => Boolean(id))
  return scenes.value.filter((scene) => scene.roomId !== null && hueRoomIds.includes(scene.roomId))
})
const activeRoomScene = computed(() => roomScenes.value.find((scene) => scene.status !== 'inactive') ?? roomScenes.value.find((scene) => scene.id === lastRecalledSceneId.value) ?? null)

let hueEvents: ReturnType<typeof realHomeApi.hueEvents> | undefined

let refreshing = false
let disposed = false
async function refreshHueState() {
  if (disposed || refreshing || sceneLoadingId.value || rooms.value.some(room => room.lights.some(light => light.status === 'updating'))) return
  refreshing = true
  try {
    const [loadedRooms, loadedScenes] = await Promise.allSettled([realHomeApi.rooms(), realHomeApi.scenes()])
    if (disposed || sceneLoadingId.value || rooms.value.some(room => room.lights.some(light => light.status === 'updating'))) return
    if (loadedRooms.status === 'fulfilled') {
      rooms.value = loadedRooms.value
      selectedRoomId.value = rooms.value.some(item => item.id === selectedRoomId.value) ? selectedRoomId.value : (rooms.value[0]?.id ?? '')
    }
    if (loadedScenes.status === 'fulfilled') scenes.value = loadedScenes.value
    error.value = loadedRooms.status === 'rejected' ? 'Éclairage indisponible : nouvelle tentative automatique.' : loadedScenes.status === 'rejected' ? 'Scènes Hue indisponibles.' : ''
  } finally {
    refreshing = false
    loading.value = false
  }
}

onMounted(() => {
  void refreshHueState()
  hueEvents = realHomeApi.hueEvents(() => { void refreshHueState() })
})

onBeforeUnmount(() => {
  disposed = true
  hueEvents?.close()
})

type LightUpdate = { on?: boolean; brightness?: number; colorTemperature?: number; color?: { x: number; y: number } }

function hexToXy(hex: string): { x: number; y: number } {
  const value = hex.replace('#', '')
  const srgb = [0, 2, 4].map((offset) => parseInt(value.slice(offset, offset + 2), 16) / 255)
  const [r, g, b] = srgb.map((channel) => channel > 0.04045 ? Math.pow((channel + 0.055) / 1.055, 2.4) : channel / 12.92)
  const X = r * 0.664511 + g * 0.154324 + b * 0.162028
  const Y = r * 0.283881 + g * 0.668433 + b * 0.047685
  const Z = r * 0.000088 + g * 0.072310 + b * 0.986039
  const total = X + Y + Z
  return total === 0 ? { x: 0.3227, y: 0.329 } : { x: X / total, y: Y / total }
}

async function updateLight(light: Light, payload: LightUpdate) {
  const previous = { on: light.on, brightness: light.brightness, status: light.status }
  light.status = 'updating'

  if (payload.on !== undefined) light.on = payload.on
  if (payload.brightness !== undefined) light.brightness = payload.brightness

  try {
    Object.assign(light, await realHomeApi.updateLight(light.id, payload))
  } catch {
    Object.assign(light, previous)
    error.value = `Impossible de piloter « ${light.name} ».`
  }
}

async function turnAllLightsOff() {
  const active = rooms.value.flatMap((item) => item.lights).filter((light) => light.on && light.status !== 'offline' && light.status !== 'updating')
  for (let index = 0; index < active.length; index += 2) {
    await Promise.all(active.slice(index, index + 2).map(light => updateLight(light, { on: false })))
  }
}

function toggleLight(light: Light) {
  if (light.status === 'offline' || light.status === 'updating') return
  void updateLight(light, { on: !light.on, ...(!light.on && light.brightness === 0 ? { brightness: 50 } : {}) })
}

function changeBrightness(light: Light) {
  if (!light.on || light.status === 'offline' || light.status === 'updating') return
  void updateLight(light, { brightness: light.brightness })
}

function changeColorTemperature(light: Light) {
  if (!light.on || light.status === 'offline' || light.status === 'updating' || light.colorTemperature == null) return
  void updateLight(light, { colorTemperature: light.colorTemperature })
}

function setColor(light: Light, event: Event) {
  if (!light.on || light.status === 'offline' || light.status === 'updating') return
  const input = event.target as HTMLInputElement
  void updateLight(light, { color: hexToXy(input.value) })
}

async function recallScene(scene: HueScene) {
  if (sceneLoadingId.value) return
  sceneLoadingId.value = scene.id
  error.value = ''
  try {
    await realHomeApi.recallScene(scene.id)
    lastRecalledSceneId.value = scene.id
    await new Promise((resolve) => window.setTimeout(resolve, 250))
    const selectedZone = selectedRoomId.value
    rooms.value = await realHomeApi.rooms()
    scenes.value = await realHomeApi.scenes()
    selectedRoomId.value = rooms.value.some((item) => item.id === selectedZone) ? selectedZone : (rooms.value[0]?.id ?? '')
  } catch {
    error.value = `Impossible d’activer la scène « ${scene.name} ».`
  } finally {
    sceneLoadingId.value = ''
  }
}

</script>

<template>
  <div class="page">
    <TopBar />

    <section class="control-heading">
      <div>
        <p class="hero-kicker">Contrôle</p>
        <h1>Éclairage</h1>
      </div>
      <div v-if="rooms.length" class="room-tabs" role="tablist" aria-label="Pièces">
        <button
          v-for="item in rooms"
          :key="item.id"
          type="button"
          class="room-tab"
          :class="{ 'is-active': item.id === selectedRoomId }"
          @click="selectedRoomId = item.id"
        >
          {{ item.name }}
        </button>
      </div>
    </section>

    <div v-if="rooms.length && !loading" class="section-title">
      <span>{{ totalLightsOn }} lumière(s) allumée(s) dans la maison</span>
      <button type="button" class="secondary-button" :disabled="!totalLightsOn" @click="turnAllLightsOff">Tout éteindre</button>
    </div>
    <p v-if="error" role="alert">{{ error }}</p>
    <p v-if="loading">Chargement des équipements…</p>

    <section v-if="room && !loading" class="control-sections">
      <div v-if="roomScenes.length" class="room-scenes">
        <div class="section-title scene-section-title">
          <div class="scene-heading">
            <div class="card-eyebrow">{{ room.name }}</div>
            <h2>Scènes Hue</h2>
          </div>
          <div v-if="activeRoomScene" class="active-scene-summary">
            <span class="active-scene-dot"></span>
            <span>Active : <strong>{{ activeRoomScene.name }}</strong></span>
          </div>
        </div>
        <div class="scene-grid">
          <button
            v-for="scene in roomScenes"
            :key="scene.id"
            type="button"
            class="scene-button"
            :class="{ 'is-active': scene.id === activeRoomScene?.id }"
            :disabled="Boolean(sceneLoadingId)"
            @click="recallScene(scene)"
          >
            <span>{{ scene.name }}</span>
            <small v-if="sceneLoadingId === scene.id">Activation…</small>
            <small v-else-if="scene.id === activeRoomScene?.id">●</small>
          </button>
        </div>
      </div>

      <div>
        <div class="section-title">
          <div>
            <div class="card-eyebrow">{{ room.name }}</div>
            <h2>Lumières</h2>
          </div>
          <span>{{ room.lights.filter((light) => light.on).length }} / {{ room.lights.length }} allumées</span>
        </div>

        <div class="device-grid">
          <article
            v-for="light in room.lights"
            :key="light.id"
            class="device-card"
            :class="{ 'is-on': light.on, 'is-offline': light.status === 'offline' }"
          >
            <button class="device-toggle" type="button" :disabled="light.status === 'updating'" @click="toggleLight(light)">
              <span class="device-icon"><Lightbulb :size="25" /></span>
              <span>
                <strong>{{ light.name }}</strong>
                <small>{{ light.status === 'offline' ? 'Indisponible' : light.status === 'updating' ? 'Mise à jour…' : light.on ? 'Allumée' : 'Éteinte' }}</small>
              </span>
              <span class="switch" :class="{ 'is-on': light.on }"><span></span></span>
            </button>

            <div v-if="light.capabilities?.dimming !== false" class="device-slider">
              <input
                v-model.number="light.brightness"
                type="range"
                min="0"
                max="100"
                :disabled="!light.on || light.status === 'offline' || light.status === 'updating'"
                :aria-label="`Luminosité de ${light.name}`"
                @change="changeBrightness(light)"
              >
              <span>{{ light.brightness }}%</span>
            </div>

            <div v-if="light.capabilities?.colorTemperature && light.colorTemperatureMin != null && light.colorTemperatureMax != null" class="device-slider device-slider--temperature">
              <small>Froid</small>
              <input
                v-model.number="light.colorTemperature"
                type="range"
                :min="light.colorTemperatureMin"
                :max="light.colorTemperatureMax"
                :disabled="!light.on || light.status === 'offline' || light.status === 'updating'"
                :aria-label="`Température de couleur de ${light.name}`"
                @change="changeColorTemperature(light)"
              >
              <small>Chaud</small>
            </div>

            <div v-if="light.capabilities?.color" class="light-color-control">
              <label>
                <span>Couleur</span>
                <input
                  type="color"
                  value="#ffb45c"
                  :disabled="!light.on || light.status === 'offline' || light.status === 'updating'"
                  :aria-label="`Couleur de ${light.name}`"
                  @change="setColor(light, $event)"
                >
              </label>
              <span v-if="light.capabilities.gradient" class="capability-badge">Gradient</span>
            </div>
          </article>
        </div>
      </div>

    </section>
  </div>
</template>

<style scoped>
.device-slider--temperature small{font-size:.68rem;opacity:.7;white-space:nowrap}.light-color-control{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-top:10px}.light-color-control label{display:flex;align-items:center;gap:8px;font-size:.72rem;opacity:.9}.light-color-control input[type="color"]{width:42px;height:30px;padding:2px;border:1px solid rgba(127,127,127,.25);border-radius:8px;background:transparent}.capability-badge{border:1px solid rgba(127,127,127,.22);background:rgba(127,127,127,.08);border-radius:999px;padding:5px 9px;font-size:.7rem;opacity:.65}.room-scenes{min-width:0;max-width:100%;margin-bottom:12px}.scene-section-title{margin-bottom:7px}.scene-heading{display:flex;align-items:baseline;gap:8px}.scene-heading .card-eyebrow{margin:0}.scene-heading h2{font-size:1rem;margin:0}.scene-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(105px,1fr));gap:6px;width:100%;max-width:100%;min-width:0;padding:2px 0 4px;overflow:hidden}.scene-button{display:flex;min-width:0;align-items:center;justify-content:space-between;gap:5px;min-height:34px;padding:6px 9px;border:1px solid rgba(127,127,127,.18);border-radius:13px;background:rgba(127,127,127,.07);text-align:left}.scene-button span{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-weight:650;font-size:.74rem}.scene-button small{font-size:.68rem;opacity:.8}.scene-button.is-active{border-color:currentColor;background:rgba(127,127,127,.16);box-shadow:inset 0 0 0 2px currentColor,0 5px 16px rgba(0,0,0,.08);transform:translateY(-1px)}.scene-button.is-active span{font-weight:800}.scene-button.is-active small{opacity:1;font-weight:700}.active-scene-summary{display:flex;align-items:center;gap:6px;padding:5px 9px;border-radius:999px;background:rgba(127,127,127,.1);font-size:.74rem}.active-scene-dot{width:8px;height:8px;border-radius:50%;background:currentColor;box-shadow:0 0 0 4px rgba(127,127,127,.12)}.demo-note{margin:-5px 0 12px;font-size:.76rem;opacity:.65}.scene-button:not(:disabled){cursor:pointer}.scene-button:disabled{opacity:.55}
</style>
