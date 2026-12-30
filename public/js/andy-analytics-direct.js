(function(){
'use strict';
var cfg=window.AndyBylAnalyticsPilot,cc=window.CookieConsent;
var kinds=['home','catalog','product','blog','cart','checkout','order-confirmation'],host='https://collect-analytics.beyourlover.com/v1/byl/events';
if(!cfg||location.protocol!=='https:')return;
var local=location.hostname==='local.beyourlover.com',byl=['www.beyourlover.com','beyourlover.com'].indexOf(location.hostname)>=0;
if(!byl&&!(local&&(cfg.localUat===true||cfg.localUat==='1')))return;
var ageEnabled=cfg.ageGate===true||cfg.ageGate==='1',live=cfg.mode==='live'&&byl,consentOnly=cfg.mode==='consent';
var consentUI=!!cc&&cfg.existingConsentSource==='existing_runtime'&&cfg.existingConsentState==='unknown'&&kinds.indexOf(cfg.pageKind)>=0&&(live||consentOnly)&&((live&&cfg.endpoint===host)||(consentOnly&&cfg.endpoint===''));
if(!consentUI&&!ageEnabled)return;
if(!consentUI)live=false;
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
function send(){if(!consentUI||!agePermits()||blocked()||!cc.acceptedCategory('analytics')){clearSession();return}if(!live||sent||!window.fetch)return;
 var s=session(),id=uuid();if(!s||!id)return;sent=true;
 var e={schema:2,event_id:id,session:s.id,kind:cfg.pageKind,source:s.source,device:device(),consent:'granted',occurred_at:new Date().toISOString()};
 fetch(host,{method:'POST',headers:{'Content-Type':'application/json'},credentials:'omit',mode:'cors',cache:'no-store',redirect:'error',referrerPolicy:'no-referrer',keepalive:true,body:JSON.stringify(e)}).catch(function(){});
}
// Age self-declaration is separate from the native CookieConsent record. No DOB/ID.
var ageKey='andy_byl_age_v1',ageTTL=12*60*60*1000,ageStatus='unknown',ageUntil=0,ageTimer=null,gate=null,scrim=null,exitScreen=null,inerted=[],observer=null,restoreFocus=null,consentReady=false;
var ageCopy=cfg.ageCopy&&typeof cfg.ageCopy==='object'?cfg.ageCopy:{};
var ageDefaults={title:'18+ only · Age & privacy',body:'You must be 18 or older to enter. Enter to continue with necessary cookies only, or manage your preferences.',enter:"I'm 18 or older · Enter"};
function ageText(k){return typeof ageCopy[k]==='string'&&ageCopy[k].trim()?ageCopy[k]:ageDefaults[k]}
function readAge(){if(!ageEnabled)return;try{var x=JSON.parse(sessionStorage.getItem(ageKey)||'null');if(x&&['adult','under18'].indexOf(x.status)>=0&&Number.isFinite(x.until)&&x.until>Date.now()&&x.until<=Date.now()+ageTTL){ageStatus=x.status;ageUntil=x.until}else sessionStorage.removeItem(ageKey)}catch(e){}}
function setAge(status){ageStatus=status;ageUntil=Date.now()+ageTTL;try{sessionStorage.setItem(ageKey,JSON.stringify({status:status,until:ageUntil}))}catch(e){}scheduleAge()}
function scheduleAge(){if(!ageEnabled||!ageUntil)return;if(ageTimer)clearTimeout(ageTimer);ageTimer=setTimeout(refreshAge,Math.max(1,ageUntil-Date.now()+1))}
function agePermits(){return !ageEnabled||(ageStatus==='adult'&&ageUntil>Date.now())}
function refreshAge(){if(!ageEnabled)return;if(ageUntil&&ageUntil<=Date.now()){ageStatus='unknown';ageUntil=0;try{sessionStorage.removeItem(ageKey)}catch(e){}clearSession();renderAge()}else scheduleAge()}
function node(tag,id,cls,text){var e=document.createElement(tag);if(id)e.id=id;if(cls)e.className=cls;if(text!==undefined)e.textContent=text;return e}
function action(id,cls,text,fn){var b=node('button',id,cls,text);b.type='button';b.addEventListener('click',fn);return b}
function legalLink(href,label){var a=node('a','','andy-age-legal',label);a.href=href;return a}
function protectContent(){if(!document.body)return;Array.prototype.forEach.call(document.body.children,function(e){if(e===gate||e===scrim||e===exitScreen||e.id==='cc-main'||/^(SCRIPT|STYLE|LINK|NOSCRIPT)$/.test(e.tagName)||e.inert)return;e.inert=true;inerted.push(e)})}
function lockContent(){if(!observer){restoreFocus=document.activeElement;protectContent();if(typeof MutationObserver==='function'){observer=new MutationObserver(protectContent);observer.observe(document.body,{childList:true})}}else protectContent()}
function unlockContent(){if(observer){observer.disconnect();observer=null}inerted.forEach(function(e){e.inert=false});inerted=[];if(restoreFocus&&restoreFocus.isConnected&&typeof restoreFocus.focus==='function')restoreFocus.focus();restoreFocus=null}
function hideGate(){if(gate)gate.hidden=true;if(scrim)scrim.hidden=true;if(exitScreen)exitScreen.hidden=true;unlockContent()}
function renderAge(){if(!ageEnabled||!document.body)return;if(agePermits()){hideGate();return}
 if(!gate){scrim=node('div','andy-age-scrim','andy-age-scrim');gate=node('section','andy-age-gate','andy-age-gate');gate.setAttribute('role','dialog');gate.setAttribute('aria-modal','true');gate.setAttribute('aria-labelledby','andy-age-heading');
 var text=node('div','','andy-age-content');text.appendChild(node('div','','andy-age-kicker',ageText('title')));text.appendChild(node('h2','andy-age-heading','',rawText('banner_title')));if(consentUI)text.appendChild(node('p','','',rawText('banner_description')));text.appendChild(node('p','','andy-age-intro',ageText('body')));gate.appendChild(text);
 var actions=node('div','','andy-age-actions');var enterButton=action('andy-age-enter','andy-age-enter',ageText('enter'),enterAge);enterButton.disabled=consentUI&&!consentReady;actions.appendChild(enterButton);var exit=action('andy-age-exit','andy-age-exit','Exit',leaveAge);exit.setAttribute('aria-label','Under 18 · Exit');actions.appendChild(exit);gate.appendChild(actions);
 var footer=node('div','','andy-age-footer');if(consentUI){footer.appendChild(action('andy-age-manage','andy-age-legal',rawText('banner_manage'),function(){if(consentReady)cc.showPreferences()}));footer.appendChild(node('span','','','·'))}footer.appendChild(legalLink('/privacy-policies/',rawText('footer_privacy')));footer.appendChild(node('span','','','·'));footer.appendChild(legalLink('/terms-and-conditions/',rawText('footer_terms')));gate.appendChild(footer);
 exitScreen=node('section','andy-age-denied','andy-age-denied');exitScreen.setAttribute('role','dialog');exitScreen.setAttribute('aria-modal','true');exitScreen.setAttribute('aria-labelledby','andy-age-denied-title');var card=node('div','','andy-age-denied-card');card.appendChild(node('h2','andy-age-denied-title','','Access unavailable'));card.appendChild(node('p','','','This website is intended for adults aged 18 and over. You have not been granted access.'));card.appendChild(legalLink('/privacy-policies/',rawText('footer_privacy')));exitScreen.appendChild(card);
 document.body.appendChild(scrim);document.body.appendChild(gate);document.body.appendChild(exitScreen);
 gate.addEventListener('keydown',function(e){if(e.key!=='Tab')return;var focusable=gate.querySelectorAll('button,a[href]'),first=focusable[0],last=focusable[focusable.length-1];if(e.shiftKey&&document.activeElement===first){e.preventDefault();last.focus()}else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first.focus()}});
 }
 lockContent();var denied=ageStatus==='under18';gate.hidden=denied;scrim.hidden=denied;exitScreen.hidden=!denied;
 if(denied){var link=exitScreen.querySelector('a');if(link)link.focus()}else{var enter=document.getElementById('andy-age-enter');if(enter)enter.focus()}
}
function enterAge(){if(!ageEnabled||ageStatus!=='unknown'||(consentUI&&!consentReady))return;var explicit=consentUI&&!blocked()&&cc.validConsent()&&cc.acceptedCategory('analytics');setAge('adult');if(consentUI&&!blocked()&&!explicit)cc.acceptCategory([]);hideGate();if(consentUI&&!blocked())preferencesLink();sync()}
function leaveAge(){if(!ageEnabled||ageStatus!=='unknown')return;setAge('under18');clearSession();if(consentReady){cc.acceptCategory([]);cc.hidePreferences();cc.hide()}renderAge()}
readAge();scheduleAge();
if(blocked()){clearSession();consentUI=false;live=false}
function preferencesLink(){if(!consentUI||ageEnabled&&!agePermits()||document.getElementById('andy-analytics-preferences-link'))return;var a=document.createElement('button');a.type='button';a.id='andy-analytics-preferences-link';a.className='andy-analytics-preferences-link';a.textContent=rawText('floating_manage');a.addEventListener('click',function(){if(agePermits())cc.showPreferences()});document.body.appendChild(a)}
function sync(){refreshAge();if(!consentUI||!agePermits()||blocked()||!cc.acceptedCategory('analytics'))clearSession();else send()}
window.addEventListener('focus',sync);window.addEventListener('pageshow',sync);
if(ageEnabled)renderAge();
if(!consentUI)return;
cc.run({
 mode:'opt-in',revision:1,autoShow:!ageEnabled,hideFromBots:true,disablePageInteraction:false,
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
}).then(function(){consentReady=true;var enterButton=document.getElementById('andy-age-enter');if(enterButton)enterButton.disabled=false;if(ageEnabled&&ageStatus==='under18'){cc.acceptCategory([]);clearSession();return}if(ageEnabled&&agePermits()&&!cc.validConsent())cc.acceptCategory([]);preferencesLink();sync()}).catch(function(){consentUI=false;live=false;clearSession();if(ageEnabled){var enterButton=document.getElementById('andy-age-enter');if(enterButton)enterButton.disabled=false;var manage=document.getElementById('andy-age-manage');if(manage)manage.hidden=true;renderAge()}});
}());