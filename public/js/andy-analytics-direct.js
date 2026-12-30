(function(){
'use strict';
var cfg=window.AndyBylAnalyticsPilot,cc=window.CookieConsent;
var kinds=['home','catalog','product','blog','cart','checkout','order-confirmation'],host='https://collect-analytics.beyourlover.com/v1/byl/events';
if(!cfg||!cc||cfg.existingConsentSource!=='existing_runtime'||cfg.existingConsentState!=='unknown'||location.protocol!=='https:'||(['www.beyourlover.com','beyourlover.com'].indexOf(location.hostname)<0&&!(location.hostname==='local.beyourlover.com'&&(cfg.localUat===true||cfg.localUat==='1')&&cfg.mode==='consent'))||kinds.indexOf(cfg.pageKind)<0)return;
var live=cfg.mode==='live',consentOnly=cfg.mode==='consent';
if((!live&&!consentOnly)||(live&&cfg.endpoint!==host)||(consentOnly&&cfg.endpoint!==''))return;
var sessionKey='andy_byl_session_v2',sent=false;
var defaultCopy={"banner_title":"Hello lover, it's cookie time!","banner_description":"We use cookies to make this website work, to understand how it is used and to show you relevant ads.","banner_accept":"Accept all","banner_reject":"Reject all","banner_manage":"Manage preferences","footer_privacy":"Privacy Policy","footer_terms":"Terms and conditions","floating_manage":"Manage preferences","preferences_title":"Consent Preferences Center","preferences_accept":"Accept all","preferences_reject":"Reject all","preferences_save":"Save preferences","preferences_close":"Close","usage_title":"Cookie Usage","usage_description":"We use cookies to make this website work and to improve your experience. You can choose which categories to allow below and change your choice at any time. For more details, read our","usage_privacy":"Privacy Policy","necessary_title":"Strictly Necessary Cookies","necessary_status":"Always Enabled","necessary_description":"Stores only your consent preference. It is not used as an analytics identity.","analytics_title":"Analytics Cookies","analytics_description":"General page categories, broad source, country and device. Temporary random 30-minute session only. No purchase IDs or specific product details. This analytics option does not enable advertising tracking.","more_title":"More information","more_description":"If you have any questions about our cookie policy or your choices, please","more_contact":"contact us"},copy=cfg.copy&&typeof cfg.copy==='object'?cfg.copy:{};
function rawText(k){return typeof copy[k]==='string'&&copy[k].trim()?copy[k]:defaultCopy[k]}
function safeText(k){return rawText(k).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]})}
function fixedLink(href,k){return '<a href="'+href+'">'+safeText(k)+'</a>'}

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
function preferencesLink(){if(document.getElementById('andy-analytics-preferences-link'))return;var a=document.createElement('button');a.type='button';a.id='andy-analytics-preferences-link';a.className='andy-analytics-preferences-link';a.textContent=rawText('floating_manage');a.addEventListener('click',function(){cc.showPreferences()});document.body.appendChild(a)}
function sync(){if(blocked()||!cc.acceptedCategory('analytics'))clearSession();else send()}
window.addEventListener('focus',sync);
cc.run({
 mode:'opt-in',revision:1,autoShow:true,hideFromBots:true,disablePageInteraction:false,
 cookie:{name:'andy_byl_analytics_consent',expiresAfterDays:90,sameSite:'Lax',secure:true},
 guiOptions:{consentModal:{layout:'box',position:'bottom left',equalWeightButtons:true,flipButtons:false},preferencesModal:{layout:'box',position:'right',equalWeightButtons:true,flipButtons:false}},
 categories:{necessary:{enabled:true,readOnly:true},analytics:{enabled:false}},
 onConsent:sync,onChange:sync,
 language:{default:'en',translations:{en:{
 consentModal:{title:safeText('banner_title'),description:safeText('banner_description'),acceptAllBtn:safeText('banner_accept'),acceptNecessaryBtn:safeText('banner_reject'),showPreferencesBtn:safeText('banner_manage'),footer:fixedLink('/privacy-policies/','footer_privacy')+' · '+fixedLink('/terms-and-conditions/','footer_terms')},
 preferencesModal:{title:safeText('preferences_title'),acceptAllBtn:safeText('preferences_accept'),acceptNecessaryBtn:safeText('preferences_reject'),savePreferencesBtn:safeText('preferences_save'),closeIconLabel:rawText('preferences_close'),sections:[
 {title:safeText('usage_title'),description:safeText('usage_description')+' '+fixedLink('/privacy-policies/','usage_privacy')+'.'},
 {title:safeText('necessary_title')+' · '+safeText('necessary_status'),description:safeText('necessary_description'),linkedCategory:'necessary'},
 {title:safeText('analytics_title'),description:safeText('analytics_description'),linkedCategory:'analytics'},
 {title:safeText('more_title'),description:safeText('more_description')+' '+fixedLink('/contact-us/','more_contact')+'.'}
 ]}}}}
}).then(function(){preferencesLink();sync()}).catch(function(){clearSession()});
}());