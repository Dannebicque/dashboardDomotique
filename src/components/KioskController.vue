<script setup lang="ts">
import { computed, onMounted, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { displayPreferences as prefs, kioskSchedule as schedule } from '../services/displayPreferences'
const route=useRoute(), router=useRouter()
const now=ref(new Date())
const lastActivity=ref(Date.now())
const night=computed(()=>{
  if(!prefs.kioskMode || !prefs.nightMode || schedule.start===schedule.end) return false
  const t=now.value.getHours()*60+now.value.getMinutes()
  const minutes=(s:string)=>Number(s.slice(0,2))*60+Number(s.slice(3))
  const a=minutes(schedule.start),b=minutes(schedule.end)
  return a<b?t>=a&&t<b:t>=a||t<b
})
const idle=computed(()=>now.value.getTime()-lastActivity.value>=schedule.idleMinutes*60000)
const showClock=computed(()=>night.value && idle.value && route.path==='/')
const clock=computed(()=>now.value.toLocaleTimeString('fr-FR',{hour:'2-digit',minute:'2-digit'}))
const date=computed(()=>now.value.toLocaleDateString('fr-FR',{weekday:'long',day:'numeric',month:'long'}))
function activity(){lastActivity.value=Date.now()}
function wake(){activity()}
function onPointer(e:PointerEvent){if(!(e.target instanceof Element && e.target.closest('.night-clock'))) activity()}
let timer:number|undefined
function tick(){
  now.value=new Date()
  // Never leave an editor or settings page automatically.
  if(prefs.kioskMode && prefs.autoHome && idle.value && ['/eclairage','/climat','/musique','/volets'].includes(route.path) && !document.querySelector('input:focus,select:focus,textarea:focus')) void router.replace('/')
}
watch(()=>route.path,activity)
onMounted(()=>{timer=window.setInterval(tick,1000);window.addEventListener('pointerdown',onPointer);window.addEventListener('keydown',activity);window.addEventListener('pageshow',activity)})
onBeforeUnmount(()=>{window.clearInterval(timer);window.removeEventListener('pointerdown',onPointer);window.removeEventListener('keydown',activity);window.removeEventListener('pageshow',activity)})
</script>
<template>
  <button v-if="showClock" class="night-clock" type="button" aria-label="Quitter l’affichage nocturne" @click="wake">
    <span class="night-time">{{ clock }}</span><span>{{ date }}</span><small>Toucher pour revenir au dashboard</small>
  </button>
</template>
<style scoped>
.night-clock{position:fixed;inset:0;z-index:10000;width:100%;height:100%;border:0;background:#080b09;color:#88978a;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:12px;font:inherit;cursor:pointer}.night-time{font-size:clamp(64px,15vw,150px);font-variant-numeric:tabular-nums;font-weight:300}.night-clock small{margin-top:24px;color:#879389}
</style>
