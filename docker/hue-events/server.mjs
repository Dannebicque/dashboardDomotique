import http from 'node:http'
import https from 'node:https'
import fs from 'node:fs/promises'
const clients = new Set()
let connected = false
let upstream
let retry
let generation = 0
const keyPath = '/integrations/hue/application_key'
function broadcast(event, data) {
  for (const res of clients) {
    if (res.writableLength > 65536) { res.destroy(); clients.delete(res); continue }
    res.write('event: '+event+'\ndata: '+JSON.stringify(data)+'\n\n')
  }
}
function status(value) { connected=value; broadcast('status',{connected}) }
function reconnect() { clearTimeout(retry); retry=setTimeout(connect,5000) }
async function connect() {
  const g=++generation
  let key
  try { key=(await fs.readFile(keyPath,'utf8')).trim() } catch { reconnect(); return }
  if (!key || !process.env.HUE_BRIDGE_URL) { reconnect(); return }
  let url
  try { url=new URL(process.env.HUE_BRIDGE_URL.replace(/\/$/,'')+'/eventstream/clip/v2'); if(url.protocol!=='https:') throw Error() } catch { reconnect(); return }
  const req=https.get(url,{headers:{'hue-application-key':key,Accept:'text/event-stream'},rejectUnauthorized:false,family:4},res=>{
    if(g!==generation){res.destroy();return}
    if(res.statusCode!==200 || !String(res.headers['content-type']).includes('text/event-stream')){res.destroy();req.destroy();return}
    req.setTimeout(0)
    status(true)
    let buffer=''
    res.setEncoding('utf8')
    res.on('data',chunk=>{
      buffer+=chunk
      if(buffer.length>1048576){req.destroy();return}
      let match
      while((match=/\r?\n\r?\n/.exec(buffer))){
        const frame=buffer.slice(0,match.index);buffer=buffer.slice(match.index+match[0].length)
        const data=frame.split(/\r?\n/).filter(l=>l.startsWith('data:')).map(l=>l.slice(5).trim()).join('\n')
        try { const events=JSON.parse(data);if(Array.isArray(events)&&events.length)broadcast('change',{}) } catch {}
      }
    })
    res.on('error',()=>req.destroy())
    res.on('end',()=>req.destroy())
  })
  upstream=req
  req.setTimeout(10000,()=>req.destroy())
  req.on('error',()=>{})
  req.on('close',()=>{if(g===generation){status(false);reconnect()}})
}
http.createServer((req,res)=>{
  if(req.method==='GET' && req.url==='/health'){res.writeHead(200,{'Content-Type':'application/json','Cache-Control':'no-store'}).end(JSON.stringify({connected,clients:clients.size,uptime:Math.floor(process.uptime())}));return}
  if(req.method!=='GET'||req.url!=='/events'){res.writeHead(404).end();return}
  if(clients.size>=32){res.writeHead(503).end();return}
  res.writeHead(200,{'Content-Type':'text/event-stream','Cache-Control':'no-cache, no-store','X-Accel-Buffering':'no'})
  res.write('event: status\ndata: '+JSON.stringify({connected})+'\n\n')
  clients.add(res)
  res.on('close',()=>clients.delete(res))
}).listen(8090,'0.0.0.0')
setInterval(()=>broadcast('status',{connected}),15000)
let previousKey
setInterval(async()=>{try{const key=await fs.readFile(keyPath,'utf8');if(previousKey!==undefined&&key!==previousKey)upstream?.destroy();previousKey=key}catch{previousKey='';upstream?.destroy()}},10000)
connect()
