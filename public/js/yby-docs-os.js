(function(){'use strict';function slugify(text,index){var base=(text||'section').toLowerCase().trim().replace(/[^a-z0-9\u00C0-\u024f]+/g,'-').replace(/^-|-$/g,'');return base||('section-'+index);}function buildToc(){var entry=document.querySelector('[data-yby-docs-entry]');var wrap=document.querySelector('[data-yby-docs-toc]');var toc=wrap?wrap.querySelector('ol'):null;if(!entry||!toc){return;}var headings=entry.querySelectorAll('h1,h2,h3,h4,h5,h6');if(!headings.length){wrap.hidden=true;var doc=wrap.closest('.yby-docs-document');if(doc){doc.classList.add('yby-docs-no-toc');}return;}headings.forEach(function(h,i){if(!h.id){h.id=slugify(h.textContent,i+1);}var li=document.createElement('li');li.className='level-'+h.tagName.toLowerCase();var a=document.createElement('a');a.href='#'+h.id;a.textContent=h.textContent;li.appendChild(a);toc.appendChild(li);});}function bindSearch(){var input=document.querySelector('[data-yby-docs-search]');if(!input){return;}var cards=[].slice.call(document.querySelectorAll('.yby-docs-card'));input.addEventListener('input',function(){var q=input.value.toLowerCase().trim();cards.forEach(function(card){card.hidden=q&&card.textContent.toLowerCase().indexOf(q)===-1;});});}function bindDocument(){
var doc=document.querySelector('.yby-docs-document-v2');if(!doc){return;}
var entry=doc.querySelector('[data-yby-docs-entry]'),nav=doc.querySelector('[data-yby-docs-nav]'),status=doc.querySelector('[data-yby-docs-status]');
if(nav&&window.matchMedia('(max-width:800px)').matches){nav.open=false;}
var canonical=document.querySelector('link[rel=canonical]'),url=canonical?new URL(canonical.href,location.origin):new URL(location.pathname,location.origin);if(url.origin!==location.origin){url=new URL(location.pathname,location.origin);}
function say(t){if(status){status.textContent=t;}}
function enable(selector,fn){doc.querySelectorAll(selector).forEach(function(b){b.hidden=false;b.addEventListener('click',fn);});}
if(navigator.clipboard&&navigator.clipboard.writeText){enable('[data-yby-docs-copy]',function(e){navigator.clipboard.writeText(e.currentTarget.closest('.yby-docs-reading')&&entry?doc.querySelector('h1').textContent+'\n\n'+entry.innerText+'\n\n'+url.href:url.href).then(function(){say('Copied');},function(){say('Unable to copy');});});}
if(navigator.share){enable('[data-yby-docs-share]',function(){navigator.share({title:doc.querySelector('h1').textContent,url:url.href}).catch(function(){});});}
if(window.print){enable('[data-yby-docs-print]',function(){window.print();});}
if(entry&&window.speechSynthesis&&window.SpeechSynthesisUtterance){
var synth=window.speechSynthesis,button=doc.querySelector('[data-yby-docs-listen]'),playing=false;
function voice(){var lang=(document.documentElement.lang||'en').split('-')[0];return synth.getVoices().find(function(v){return v.localService&&v.lang.toLowerCase().startsWith(lang.toLowerCase());});}
function ready(){if(button){button.hidden=!voice();}}
ready();synth.addEventListener('voiceschanged',ready);
if(button){button.addEventListener('click',function(){if(playing){synth.cancel();playing=false;button.textContent='Listen';return;}var local=voice();if(!local){return;}var u=new SpeechSynthesisUtterance(entry.innerText);u.voice=local;u.lang=local.lang;u.onend=u.onerror=function(){playing=false;button.textContent='Listen';};playing=true;button.textContent='Stop';synth.speak(u);});window.addEventListener('pagehide',function(){if(playing){synth.cancel();}});}
}
}
document.addEventListener('DOMContentLoaded',function(){buildToc();bindSearch();bindDocument();});})();