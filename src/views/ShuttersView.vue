<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { ChevronDown, ChevronUp, Square } from 'lucide-vue-next'
import TopBar from '../components/TopBar.vue'
import { realHomeApi } from '../services/homeService'
import type { Room } from '../types/home'

const rooms = ref<Room[]>([])
const selectedRoomId = ref('')
const loading = ref(true)

const error = ref('')

const room = computed(() => rooms.value.find((item) => item.id === selectedRoomId.value) ?? rooms.value[0])
const shutters = computed(() => room.value?.shutters ?? [])

onMounted(async () => {
  try {
    rooms.value = await realHomeApi.rooms()
    selectedRoomId.value = rooms.value[0]?.id ?? ''
  } catch {
    error.value = 'Impossible de charger les équipements.'
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div class="page">
    <TopBar />
    <section class="control-heading">
      <div><p class="hero-kicker">Contrôle</p><h1>Volets</h1></div>
      <div v-if="rooms.length" class="room-tabs" role="tablist" aria-label="Pièces">
        <button v-for="item in rooms" :key="item.id" type="button" class="room-tab" :class="{ 'is-active': item.id === selectedRoomId }" @click="selectedRoomId = item.id">{{ item.name }}</button>
      </div>
    </section>
    <p v-if="error" role="alert">{{ error }}</p>
    <p v-if="loading">Chargement…</p>
    <section v-else-if="room" class="control-sections">
      <div class="section-title">
        <div><div class="card-eyebrow">{{ room.name }}</div><h2>Volets</h2></div>
        <button type="button" class="compact-action" disabled><ChevronDown :size="17" /> Tout fermer</button>
      </div>
      <p v-if="!room.shutters.length" class="demo-note">Aucun volet disponible dans cette pièce.</p>
      <div class="shutter-grid">
        <article v-for="shutter in shutters" :key="shutter.id" class="shutter-card">
          <div class="shutter-top"><div><strong>{{ shutter.name }}</strong><span>{{ shutter.position === 0 ? 'Fermé' : shutter.position === 100 ? 'Ouvert' : `${shutter.position}% ouvert` }}</span></div><div class="shutter-value">{{ shutter.position }}%</div></div>
          <div class="shutter-visual"><div class="shutter-fill" :style="{ height: `${100 - shutter.position}%` }"></div></div>
          <div class="shutter-controls">
            <button type="button" aria-label="Ouvrir" disabled><ChevronUp :size="24" /></button>
            <button type="button" aria-label="Stop" disabled><Square :size="19" /></button>
            <button type="button" aria-label="Fermer" disabled><ChevronDown :size="24" /></button>
          </div>
        </article>
      </div>
    </section>
  </div>
</template>

<style scoped>
.demo-note{margin:-5px 0 12px;font-size:.76rem;opacity:.65}.compact-action{display:flex;align-items:center;gap:6px;padding:7px 10px;border:1px solid rgba(127,127,127,.18);border-radius:10px;background:rgba(127,127,127,.07)}
</style>
