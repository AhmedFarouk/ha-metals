(()=>{'use strict';
  const key='hm5_scheduler_leader_v1',ttl=9000,renewEvery=3000,id=(crypto?.randomUUID?.()||`${Date.now()}-${Math.random()}`),channel=('BroadcastChannel'in window)?new BroadcastChannel('hm5_market_bus'):null;
  let leader=false,timer=null;
  function read(){try{return JSON.parse(localStorage.getItem(key)||'null');}catch(e){return null;}}
  function write(){try{localStorage.setItem(key,JSON.stringify({id,expires:Date.now()+ttl}));return true;}catch(e){return true;}}
  function acquire(){const now=Date.now(),cur=read();if(!cur||!cur.id||Number(cur.expires||0)<now||cur.id===id){write();const verify=read();leader=!verify||verify.id===id;}else leader=false;return leader;}
  function renew(){if(leader)write();else acquire();timer=setTimeout(renew,renewEvery);}
  function release(){try{const cur=read();if(cur?.id===id)localStorage.removeItem(key);}catch(e){}leader=false;}
  function publish(type,payload={}){const msg={type,payload,at:Date.now(),leader:id};try{channel?.postMessage(msg);localStorage.setItem('hm5_market_bus_event',JSON.stringify(msg));}catch(e){}}
  function subscribe(fn){channel?.addEventListener('message',e=>fn(e.data));addEventListener('storage',e=>{if(e.key==='hm5_market_bus_event'&&e.newValue){try{fn(JSON.parse(e.newValue));}catch(x){}}});}
  addEventListener('beforeunload',release);addEventListener('pagehide',release);renew();
  window.HM5Leader={isLeader:()=>leader||acquire(),acquire,publish,subscribe,id};
})();
