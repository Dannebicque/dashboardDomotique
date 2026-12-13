<script setup lang="ts">
import {ref,onMounted,onBeforeUnmount} from 'vue'
import TopBar from '../components/TopBar.vue'
type Heartbeat={status:string;at:number|null}
type Report={at:number;php:string;version:string|null;scheduler:Heartbeat;climate:Heartbeat;hue:{status:string;connected:boolean;clients?:number};netatmoAt:number|null;backupAt:number|null;storage:{bytes:number;files:number;free:number|null};recent:{at:string;scenarioId:string;status:string}[]}
const report=ref<Report|null>(null),error=ref(''),loading=ref(false)
let timer:number|undefined
let controller:AbortController|undefined
const date=(v:number|null)=>v?new Date(v*1000).toLocaleString('fr-FR'):'Non renseigné'
const bytes=(v:number|null)=>v===null?'Inconnu':(v/1048576).toLocaleString('fr-FR',{maximumFractionDigits:2})+' Mio'
const labels:Record<string,string>={ok:'Opérationnel',error:'Erreur',stale:'Dernier passage ancien',unknown:'Non renseigné',unavailable:'Indisponible',failed:'Échec',busy:'Occupé'}
async function refresh(){if(loading.value)return;loading.value=true;const c=new AbortController();controller=c;const timeout=window.setTimeout(()=>c.abort(),8000);try{const r=await fetch('/api/system',{cache:'no-store',signal:c.signal});if(!r.ok)throw Error('Diagnostic indisponible');report.value=await r.json();error.value=''}catch{error.value='Diagnostic indisponible — les dernières données peuvent être périmées.'}finally{window.clearTimeout(timeout);loading.value=false;controller=undefined}}
onMounted(()=>{void refresh();timer=window.setInterval(()=>{if(document.visibilityState==='visible')void refresh()},30000)})
onBeforeUnmount(()=>{window.clearInterval(timer);controller?.abort()})
</script>
<template>
<div class="page"><TopBar/><section class="control-heading"><h1>Système</h1><RouterLink class="secondary-button" to="/reglages">Réglages</RouterLink><button class="secondary-button" :disabled="loading" @click="refresh">Actualiser</button></section>
<p v-if="error" role="alert">{{error}}</p><p v-if="loading && !report" role="status">Vérification…</p>
<template v-if="report">
<p>Dernier diagnostic : {{date(report.at)}}</p>
<section class="system-grid">
<article class="panel"><h2>Services</h2><p>Web et API : réponse reçue</p><p>PHP {{report.php}} · Version {{report.version??'Non renseignée'}}</p>
<div v-for="item in [{name:'Automatismes',data:report.scheduler},{name:'Collecteur climat',data:report.climate}]" :key="item.name" class="system-row"><strong>{{item.name}}</strong><span>{{labels[item.data.status]??item.data.status}} · {{date(item.data.at)}}</span></div>
<div class="system-row"><strong>Relais Hue</strong><span>{{labels[report.hue.status]??report.hue.status}} · {{report.hue.connected?'Pont connecté':'Pont non connecté'}}</span></div><p v-if="report.hue.clients!==undefined">{{report.hue.clients}} client(s) SSE</p></article>
<article class="panel"><h2>Données</h2><p>Dernière réponse Netatmo : {{date(report.netatmoAt)}}</p><p>Volume : {{bytes(report.storage.bytes)}} · {{report.storage.files}} fichiers</p><p>Espace libre : {{bytes(report.storage.free)}}</p><p>Dernière sauvegarde signalée : {{date(report.backupAt)}}</p></article>
<article class="panel"><h2>Derniers automatismes</h2><p v-if="!report.recent.length">Aucune exécution enregistrée.</p><div v-for="(entry,i) in report.recent" :key="i" class="system-row"><span>{{entry.scenarioId}}</span><span>{{labels[entry.status]??entry.status}} · {{entry.at?new Date(entry.at).toLocaleString('fr-FR'):'—'}}</span></div></article>
</section></template></div>
</template>
<style scoped>
.system-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));gap:12px}.system-row{display:flex;flex-wrap:wrap;justify-content:space-between;gap:8px;padding:10px 0;border-bottom:1px solid var(--line);overflow-wrap:anywhere}.panel{display:grid;gap:8px}.secondary-button{min-height:44px}
</style>
