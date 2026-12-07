// Danxomè : le jeu reste jouable sans internet une fois ouvert une première fois.
const CACHE='danxome-v38';
const API='https://danxome.alwaysdata.net/api.php';
const FILES=['./','./index.html','./manifest.webmanifest','./icon.svg','./icon-192.png','./icon-512.png'];
self.addEventListener('install',e=>{e.waitUntil(caches.open(CACHE).then(c=>c.addAll(FILES)).then(()=>self.skipWaiting()))});
self.addEventListener('activate',e=>{e.waitUntil(caches.keys().then(ks=>Promise.all(ks.filter(k=>k!==CACHE).map(k=>caches.delete(k)))).then(()=>self.clients.claim()))});
self.addEventListener('fetch',e=>{
  if(e.request.method!=='GET')return;
  e.respondWith(fetch(e.request).then(r=>{const cp=r.clone();caches.open(CACHE).then(c=>c.put(e.request,cp)).catch(()=>{});return r}).catch(()=>caches.match(e.request).then(r=>r||caches.match('./index.html'))));
});
// Notifications « Le saviez-vous ? » : le serveur envoie un signal, le jeu affiche l'anecdote du jour
self.addEventListener('push',e=>{
  e.waitUntil(fetch(API+'?a=anecdote&_='+Date.now(),{cache:'no-store'}).then(r=>r.json()).catch(()=>null).then(d=>{
    const ok=d&&d.ok;
    return self.registration.showNotification(ok?'👑 '+d.title:'👑 Le saviez-vous ?',{
      body:ok?d.body:"Une nouvelle anecdote du royaume du Danxomè t'attend. Viens jouer !",
      icon:'icon-192.png',badge:'icon-192.png',tag:'danxome-anecdote',renotify:true,lang:'fr',
      data:{url:'./?src=notif'}});
  }));
});
self.addEventListener('notificationclick',e=>{
  e.notification.close();
  const url=(e.notification.data&&e.notification.data.url)||'./';
  e.waitUntil(Promise.all([
    fetch(API,{method:'POST',body:JSON.stringify({a:'stat',ev:'push_click',k:''})}).catch(()=>{}),
    clients.matchAll({type:'window',includeUncontrolled:true}).then(cs=>{for(const c of cs){if('focus' in c)return c.focus()}return clients.openWindow(url)})
  ]));
});
