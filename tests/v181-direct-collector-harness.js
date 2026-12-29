const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict'),path=require('node:path');
const code=fs.readFileSync(path.join(__dirname,'../public/js/andy-analytics-direct.js'),'utf8');
function fixture({mode='live',accepted=false,gpc=false,external=false,source='existing_runtime',state='unknown',hostname='www.beyourlover.com',localUat=false}={}){
 const posts=[],store=new Map(),handlers={},ui=[],cfg={mode,pageKind:'product',existingConsentSource:source,existingConsentState:state,localUat,endpoint:mode==='live'?'https://collect-analytics.beyourlover.com/v1/byl/events':''};
 const context={URL,Date,screen:{width:1200,height:800},navigator:{globalPrivacyControl:gpc},location:{protocol:'https:',hostname,href:'https://'+hostname+'/product/?secret=private&utm_medium=cpc'},document:{referrer:'',getElementById:()=>null,createElement:()=>({addEventListener(){}}),body:{appendChild:n=>ui.push(n)}},sessionStorage:{getItem:k=>store.get(k),setItem:(k,v)=>store.set(k,v),removeItem:k=>store.delete(k)},crypto:{randomUUID:require('node:crypto').randomUUID},fetch:(u,o)=>{posts.push({u,o});return Promise.resolve({status:202})}};
 const cc={acceptedCategory:()=>accepted,run:o=>{handlers.cfg=o;return Promise.resolve()},showPreferences(){}};
 context.window={CookieConsent:cc,AndyBylAnalyticsPilot:cfg,crypto:context.crypto,fetch:context.fetch,dataLayer:external?[['consent','default',{analytics_storage:'denied'}]]:[],matchMedia:()=>({matches:false}),addEventListener:(n,f)=>{handlers[n]=f}};
 vm.runInNewContext(code,context);
 return {posts,store,handlers,ui,allow(v){accepted=v;handlers.cfg?.onConsent()},context};
}
(async()=>{
 let f=fixture();await Promise.resolve();assert.equal(f.posts.length,0);assert.equal(f.store.size,0);assert.equal(f.handlers.cfg.mode,'opt-in');assert.equal(f.handlers.cfg.categories.analytics.enabled,false);
 f.allow(true);assert.equal(f.posts.length,1);const {u,o}=f.posts[0],j=JSON.parse(o.body);assert.equal(u,'https://collect-analytics.beyourlover.com/v1/byl/events');assert.equal(o.credentials,'omit');assert.equal(o.referrerPolicy,'no-referrer');assert.equal(j.source,'paid');assert(!o.body.includes('secret'));assert.equal(Object.keys(j).sort().join(','),'consent,device,event_id,kind,occurred_at,schema,session,source');f.allow(false);assert.equal(f.store.size,0);
 f=fixture({mode:'consent',accepted:true});await Promise.resolve();assert.equal(f.posts.length,0);assert.equal(f.store.size,0);
 for(const x of [{gpc:true},{external:true},{source:'cmp_vendor'},{state:'denied'},{state:'granted'}]){f=fixture({...x,accepted:true});await Promise.resolve();assert.equal(f.posts.length,0);assert.equal(f.handlers.cfg,undefined)}
 f=fixture({hostname:'local.beyourlover.com',localUat:'1',mode:'consent',accepted:true});await Promise.resolve();assert.equal(f.posts.length,0);assert.equal(f.handlers.cfg.mode,'opt-in');
 for(const x of [{hostname:'local.beyourlover.com',localUat:false,mode:'consent'},{hostname:'local.beyourlover.com',localUat:'0',mode:'consent'},{hostname:'local.beyourlover.com',localUat:'yes',mode:'consent'},{hostname:'local.beyourlover.com',localUat:1,mode:'consent'},{hostname:'local.beyourlover.com',localUat:'1',mode:'live'}]){f=fixture(x);await Promise.resolve();assert.equal(f.handlers.cfg,undefined);assert.equal(f.posts.length,0)}
 console.log('PASS v181-direct-collector-harness JS');
})().catch(e=>{console.error(e);process.exitCode=1});