<script setup lang="ts">
import { onMounted,onBeforeUnmount,ref } from 'vue'
const state=ref<'checking'|'online'|'offline'>('checking')
let timer:number|undefined
let controller:AbortController|undefined
let disposed=false
let failures=0
async function check(){
  if(disposed||controller)return
  const c=new AbortController();controller=c
  const timeout=window.setTimeout(()=>c.abort(),5000)
  try{
    const response=await fetch('/api/health',{cache:'no-store',signal:c.signal})
    if(!response.ok||!(response.headers.get('content-type')??'').includes('application/json')||(await response.json()).status!=='ok')throw Error()
    if(disposed)return
    failures=0;state.value='online'
  }catch{if(!disposed && ++failures>=2)state.value='offline'}
  finally{window.clearTimeout(timeout);controller=undefined}
}
function offline(){failures=2;state.value='offline'}
function visible(){if(document.visibilityState==='visible')void check()}
onMounted(()=>{void check();timer=window.setInterval(check,15000);window.addEventListener('online',check);window.addEventListener('offline',offline);document.addEventListener('visibilitychange',visible)})
onBeforeUnmount(()=>{disposed=true;controller?.abort();window.clearInterval(timer);window.removeEventListener('online',check);window.removeEventListener('offline',offline);document.removeEventListener('visibilitychange',visible)})
</script>
<template>
  <div v-if="state==='offline'" class="connection-banner" role="status"><span>Serveur indisponible · reconnexion automatique</span><button type="button" @click="check">Réessayer</button></div>
</template>
<style scoped>
.connection-banner{position:fixed;top:8px;left:50%;transform:translateX(-50%);z-index:9999;max-width:95vw;background:var(--panel);color:var(--text);border:1px solid #d5aa54;border-radius:10px;padding:8px 12px;display:flex;align-items:center;gap:12px;box-shadow:0 4px 16px #0003}.connection-banner button{min-height:44px;background:var(--panel-soft);color:var(--text);border:1px solid var(--line);border-radius:8px;padding:6px 12px}
</style>
