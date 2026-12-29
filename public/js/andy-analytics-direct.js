(function(){
'use strict';
var cfg=window.AndyBylAnalyticsPilot,cc=window.CookieConsent;
var kinds=['home','catalog','product','blog','cart','checkout','order-confirmation'],host='https://collect-analytics.beyourlover.com/v1/byl/events';
if(!cfg||!cc||cfg.existingConsentSource!=='existing_runtime'||cfg.existingConsentState!=='unknown'||location.protocol!=='https:'||(['www.beyourlover.com','beyourlover.com'].indexOf(location.hostname)<0&&!(location.hostname==='local.beyourlover.com'&&(cfg.localUat===true||cfg.localUat==='1')&&cfg.mode==='consent'))||kinds.indexOf(cfg.pageKind)<0)return;
var live=cfg.mode==='live',consentOnly=cfg.mode==='consent';
if((!live&&!consentOnly)||(live&&cfg.endpoint!==host)||(consentOnly&&cfg.endpoint!==''))return;
var sessionKey='andy_byl_session_v2',sent=false;
function clearSession(){try{sessionStorage.removeItem(sessionKey)}catch(e){}}
function privacyBlocked(){return navigator.globalPrivacyControl===true||navigator.doNotTrack==='1'||window.doNotTrack==='1'}
function externalSignal(){
 var dl=window.dataLayer;if(!Array.isArray(dl))return false;
 // This is read-only detection, not a second GTM or CMP, and never inspects other dataLayer values.
 for(var i=Math.max(0,dl.length-100);i<dl.length;i++){var x=dl[i];if(!x)continue;
 if((x.analytics_storage==='granted'||x.analytics_storage==='denied')||(x[0]==='consent'&&x[2]&&(x[2].analytics_storage==='granted'||x[2].analytics_storage==='denied')))return true;
 }return false
}
function blocked(){return privacyBlocked()||externalSignal()}
function uuid(){return window.crypto&&typeof crypto.randomUUID==='function'?crypto.randomUUID():null}
function source(){try{var m=(new URL(location.href)).searchParams.get('utm_medium')||'';if(/^(cpc|ppc|paid|paidsearch|paid-social|display)$/i.test(m))return 'paid';var r=document.referrer?new URL(document.referrer).hostname.toLowerCase():'';if(!r)return 'direct';if(/(^|\.)beyourlover\.com$/.test(r))return 'internal';if(/(^|\.)(google\.[a-z.]+|bing\.com|duckduckgo\.com|search\.yahoo\.com|baidu\.com)$/.test(r))return 'search';if(/(^|\.)(facebook\.com|instagram\.com|reddit\.com|tiktok\.com|x\.com|twitter\.com|pinterest\.com|youtube\.com)$/.test(r))return 'social';return 'referral'}catch(e){return 'unknown'}}
function session(){try{var x=JSON.parse(sessionStorage.getItem(sessionKey)||'null');if(x&&x.until>Date.now()&&/^[0-9a-f-]{36}$/.test(x.id)&&['direct','internal','search','social','paid','referral','unknown'].indexOf(x.source)>=0)return x;var id=uuid();if(!id)return null;var n={id:id,until:Date.now()+30*60000,source:source()};sessionStorage.setItem(sessionKey,JSON.stringify(n));return n}catch(e){return null}}
function device(){try{if(navigator.userAgentData&&navigator.userAgentData.mobile)return 'mobile';if(window.matchMedia('(pointer: coarse)').matches)return Math.min(screen.width,screen.height)>=600?'tablet':'mobile';return 'desktop'}catch(e){return 'unknown'}}
function send(){if(blocked()||!cc.acceptedCategory('analytics')){clearSession();return}if(!live||sent||!window.fetch)return;
 var s=session(),id=uuid();if(!s||!id)return;sent=true;
 var e={schema:2,event_id:id,session:s.id,kind:cfg.pageKind,source:s.source,device:device(),consent:'granted',occurred_at:new Date().toISOString()};
 fetch(host,{method:'POST',headers:{'Content-Type':'application/json'},credentials:'omit',mode:'cors',cache:'no-store',redirect:'error',referrerPolicy:'no-referrer',keepalive:true,body:JSON.stringify(e)}).catch(function(){});
}
if(blocked()){clearSession();return}
function preferencesLink(){if(document.getElementById('andy-analytics-preferences-link'))return;var a=document.createElement('button');a.type='button';a.id='andy-analytics-preferences-link';a.className='andy-analytics-preferences-link';a.textContent='Analytics preferences';a.addEventListener('click',function(){cc.showPreferences()});document.body.appendChild(a)}
function sync(){if(blocked()||!cc.acceptedCategory('analytics'))clearSession();else send()}
window.addEventListener('focus',sync);
cc.run({
 mode:'opt-in',revision:1,autoShow:true,hideFromBots:true,disablePageInteraction:false,
 cookie:{name:'andy_byl_analytics_consent',expiresAfterDays:90,sameSite:'Lax',secure:true},
 guiOptions:{consentModal:{layout:'box',position:'bottom left',equalWeightButtons:true,flipButtons:false},preferencesModal:{layout:'box',position:'right',equalWeightButtons:true,flipButtons:false}},
 categories:{necessary:{enabled:true,readOnly:true},analytics:{enabled:false}},
 onConsent:sync,onChange:sync,
 language:{default:'en',translations:{en:{
 consentModal:{title:'Optional analytics',description:'Allow optional website analytics? We use broad page categories, general traffic source, country and device, plus a temporary random 30-minute session. No account, order, payment or individual product identifiers. Choose whether to allow analytics; your choice will not affect shopping.',acceptAllBtn:'Allow analytics',acceptNecessaryBtn:'Decline analytics',showPreferencesBtn:'Preferences',footer:'<a href="/privacy-policies/">Privacy policy</a>'},
 preferencesModal:{title:'Analytics preferences',acceptAllBtn:'Allow analytics',acceptNecessaryBtn:'Decline analytics',savePreferencesBtn:'Save preferences',closeIconLabel:'Close',sections:[
 {title:'Your choice',description:'You can decline or withdraw optional analytics at any time.'},
 {title:'Necessary preferences',description:'Stores only your consent preference. It is not used as an analytics identity.',linkedCategory:'necessary'},
 {title:'Optional analytics',description:'General page categories, broad source, country and device. Temporary random 30-minute session only. No purchase IDs or specific product details.',linkedCategory:'analytics'}
 ]}}}}
}).then(function(){preferencesLink();sync()}).catch(function(){clearSession()});
}());