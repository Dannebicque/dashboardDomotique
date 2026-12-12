<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { climateHistoryApi, type ClimateHistoryPoint } from '../services/homeService'
const props = defineProps<{sensorId:string; sensorName:string}>()
const emit = defineEmits<{close:[]}>()
const hours = ref<24|168|720>(24)
const metric = ref('temperature')
const points = ref<ClimateHistoryPoint[]>([])
const loading = ref(false)
const error = ref('')
let generation = 0
const labels: Record<string,[string,string]> = {temperature:['Température','°C'],humidity:['Humidité','%'],co2:['CO₂','ppm'],pressure:['Pression','hPa'],wind:['Vent','km/h'],gust:['Rafales','km/h'],rain:['Pluie','mm'],rain24h:['Cumul 24 h','mm']}
const metrics = computed(()=>Object.keys(labels).filter(k=>points.value.some(p=>Number.isFinite(p.values[k]))))
const series = computed(()=>points.value.flatMap(p=>{const y=p.values[metric.value];return typeof y==='number' && Number.isFinite(y)?[{at:p.at,y}]:[]}).sort((a,b)=>a.at-b.at))
const stats = computed(()=>{const v=series.value.map(p=>p.y);return v.length?{min:Math.min(...v),max:Math.max(...v),avg:v.reduce((a,b)=>a+b,0)/v.length}:null})
const end = ref(Date.now()/1000)
const start = computed(()=>end.value-hours.value*3600)
const xy = computed(()=>{const s=stats.value;if(!s)return [];const range=Math.max(s.max-s.min,0.1);return series.value.map(p=>({x:48+Math.max(0,Math.min(1,(p.at-start.value)/(hours.value*3600)))*530,y:170-(p.y-s.min)/range*140,at:p.at}))})
const segments = computed(()=>{const result:string[][]=[];let last=0;for(const p of xy.value){if(!result.length||p.at-last>1200)result.push([]);result[result.length-1]?.push(p.x+','+p.y);last=p.at}return result.map(s=>s.join(' '))})
const fmt=(n:number)=>n.toLocaleString('fr-FR',{maximumFractionDigits:1})
const date=(t:number)=>new Date(t*1000).toLocaleString('fr-FR',{day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'})
async function load(){const g=++generation;loading.value=true;error.value='';points.value=[];try{const data=await climateHistoryApi.list(hours.value);if(g!==generation)return;end.value=Date.now()/1000;points.value=data.filter(p=>p.id===props.sensorId);if(!metrics.value.includes(metric.value))metric.value=metrics.value[0]??'temperature'}catch(e){if(g===generation)error.value=e instanceof Error?e.message:'Historique indisponible'}finally{if(g===generation)loading.value=false}}
watch(()=>[props.sensorId,hours.value],load,{immediate:true})
</script>
<template>
<section class="panel history-panel" aria-label="Historique climatique">
  <div class="history-row"><h2>{{ sensorName }} · Historique</h2><button class="secondary-button" @click="emit('close')">Fermer</button></div>
  <div class="history-row"><button v-for="p in ([24,168,720] as const)" :key="p" class="secondary-button" :aria-pressed="hours===p" @click="hours=p">{{ p===24?'24 h':p===168?'7 jours':'30 jours' }}</button><button class="secondary-button" :disabled="loading" @click="load">Actualiser</button></div>
  <p v-if="loading" role="status">Chargement…</p><p v-else-if="error" role="alert">{{ error }}</p><p v-else-if="!metrics.length">Aucune mesure enregistrée pour cette période.</p>
  <template v-else>
    <div class="history-row"><button v-for="k in metrics" :key="k" class="secondary-button" :aria-pressed="metric===k" @click="metric=k">{{ labels[k]?.[0] }}</button></div>
    <template v-if="stats">
      <div class="history-stats"><div>Minimum <strong>{{ fmt(stats.min) }} {{ labels[metric]?.[1] }}</strong></div><div>Moyenne <strong>{{ fmt(stats.avg) }} {{ labels[metric]?.[1] }}</strong></div><div>Maximum <strong>{{ fmt(stats.max) }} {{ labels[metric]?.[1] }}</strong></div></div>
      <svg viewBox="0 0 600 205" role="img" :aria-label="labels[metric]?.[0]+' : '+series.length+' mesures'">
        <g v-for="i in 5" :key="i"><line x1="48" x2="578" :y1="30+(i-1)*35" :y2="30+(i-1)*35" stroke="currentColor" opacity=".15"/><text x="44" :y="34+(i-1)*35" text-anchor="end" fill="currentColor" font-size="10">{{ fmt(stats.min+Math.max(stats.max-stats.min,.1)*(5-i)/4) }}</text></g>
        <polyline v-for="(segment,i) in segments" :key="i" :points="segment" fill="none" stroke="currentColor" stroke-width="1.6"/>
        <circle v-for="(p,i) in xy.filter((_,i)=>xy.length<100 || i===xy.length-1)" :key="i" :cx="p.x" :cy="p.y" r="2" fill="currentColor"/>
        <text x="48" y="195" fill="currentColor" font-size="11">{{ date(start) }}</text><text x="578" y="195" text-anchor="end" fill="currentColor" font-size="11">{{ date(end) }}</text>
      </svg>
      <small>{{ series.length }} mesures · Les interruptions de collecte ne sont pas interpolées.</small>
    </template>
  </template>
</section>
</template>
<style scoped>
.history-panel{display:grid;gap:12px;margin-bottom:16px}.history-row{display:flex;align-items:center;gap:8px;flex-wrap:wrap}.history-row h2{flex:1}.history-stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}.history-stats div{background:var(--panel-soft);padding:10px;border-radius:8px}.history-stats strong{display:block}.history-panel svg{width:100%;max-height:300px;color:var(--text)}button[aria-pressed=true]{outline:2px solid currentColor;outline-offset:1px}button{min-height:44px}
</style>
