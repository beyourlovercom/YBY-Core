(() => {
  'use strict';
  const publicConfig = window.BYLCartDrawerPreview;
  const canonicalPath = path => path.replace(/\/+$/, '') || '/';
  const ordinaryClick = ev => !ev.defaultPrevented &&
    !(typeof ev.button === 'number' && ev.button !== 0) &&
    !ev.metaKey && !ev.ctrlKey && !ev.shiftKey && !ev.altKey;
  function cartLink(ev, cartUrl) {
    if (!ordinaryClick(ev)) return null;
    const link = ev.target?.closest?.('a[href]');
    if (!link || link.hasAttribute?.('download') ||
        (link.target && link.target !== '_self')) return null;
    try {
      const uri = new URL(link.href, window.location.href);
      const cart = new URL(cartUrl, window.location.href);
      if (cart.origin !== new URL(window.location.href).origin || uri.origin !== cart.origin ||
          uri.search || uri.hash) return null;
      return canonicalPath(uri.pathname) === canonicalPath(cart.pathname) ? link : null;
    } catch (_) { return null; }
  }

  // Cacheable pages carry only public URLs. Obtain the session-specific
  // Drawer and Woo nonces from the normal uncached Cart route on demand.
  // Never prefetch or store a personalized response in persistent storage.
  if ([true,1,'1'].includes(publicConfig?.lazyDrawer)) {
    let pending = null, cartChanged = false;
    const fallback = () => window.location.assign(publicConfig.cartUrl);
    const launch = () => {
      if (window.BYL_Cart_Drawer_Preview) return;
      if (pending) return pending;
      const intent = window.performance?.now?.() || 0;
      const originalFocus = document.activeElement;
      cartChanged = false;
      pending = (async () => {
        let timer = null;
        try {
          const cart = new URL(publicConfig.cartUrl, window.location.href);
          const fragment = new URL(publicConfig.fragmentUrl, window.location.href);
          const here = new URL(window.location.href);
          if (cart.origin !== here.origin || fragment.origin !== here.origin ||
              canonicalPath(cart.pathname) !== canonicalPath(fragment.pathname) ||
              fragment.searchParams.get('byl_cart_drawer_fragment') !== '1' ||
              fragment.hash || cart.search || cart.hash) throw Error('Invalid Cart route');
          const abort = window.AbortController ? new window.AbortController() : null;
          if (abort) timer = window.setTimeout(()=>abort.abort(),8000);
          const response = await fetch(fragment.href,{
            method:'GET', credentials:'same-origin', cache:'no-store',
            headers:{Accept:'application/json','X-BYL-Cart-Fragment':'1'},
            ...(abort ? {signal:abort.signal} : {})
          });
          if (!response.ok || response.redirected ||
              !/application\/json/i.test(response.headers.get('Content-Type') || '') ||
              !/\bno-store\b/i.test(response.headers.get('Cache-Control') || '')) throw Error('Cart fragment unavailable');
          const payload = await response.json();
          const config = payload?.config;
          if (!config || typeof payload.html !== 'string' ||
              ![false,'',0,'0'].includes(config.giftEnabled) ||
              ![false,'',0,'0'].includes(config.directPage) ||
              config.cartUrl !== publicConfig.cartUrl ||
              typeof config.nonce !== 'string' || !config.nonce ||
              typeof config.restNonce !== 'string' || !config.restNonce ||
              new URL(config.cartApi,here.href).origin !== here.origin ||
              new URL(config.checkoutUrl,here.href).origin !== here.origin) throw Error('Invalid Cart fragment');
          const template = document.createElement('template');
          template.innerHTML = payload.html.trim();
          const root = template.content.firstElementChild;
          if (!root || !root.matches('[data-byl-cart-drawer]') ||
              template.content.childElementCount !== 1 || root.querySelector('script') ||
              document.querySelector('[data-byl-cart-drawer]')) throw Error('Invalid Cart markup');
          if (cartChanged) config.initialCart = null;
          document.body.appendChild(root);
          const controller = initialize(root,config,true,intent,originalFocus);
          if (!controller) {root.remove();throw Error('Cart initialization failed');}
          controller.open();
        } catch (_) { fallback(); }
        finally { if (timer !== null) window.clearTimeout(timer); pending = null; }
      })();
      return pending;
    };
    document.addEventListener('click',ev=>{
      if (window.BYL_Cart_Drawer_Preview || !cartLink(ev,publicConfig.cartUrl)) return;
      ev.preventDefault();
      launch();
    });
    if(window.jQuery) window.jQuery(document.body).on('added_to_cart.bylCartLazy',()=>{
      if (window.BYL_Cart_Drawer_Preview) return;
      if (pending) cartChanged=true;
      else launch();
    });
    return;
  }
  initialize(document.querySelector('[data-byl-cart-drawer]'),publicConfig,false);

  function initialize(root,config,fragmentSeed=false,intentStart=null,initialFocus=null) {
  // WordPress wp_localize_script serializes PHP false as an empty string.
  // Keep the no-gift guard strict: only explicit off representations enable
  // this preview; true/1/missing flags must never activate unapproved gifts.
  const giftsDisabled = !!config && Object.prototype.hasOwnProperty.call(config,'giftEnabled') &&
    [false,'',0,'0'].includes(config.giftEnabled);
  if (!root || !giftsDisabled) return;

  const $ = selector => root.querySelector(selector);
  const elements = {
    panel: $('.byl-drawer__panel'), count: $('[data-drawer-count]'),
    feedback: $('[data-drawer-feedback]'), delivery: $('[data-drawer-delivery]'),
    m5progress: $('[data-drawer-m5-progress]'),
    empty: $('[data-drawer-empty]'), items: $('[data-drawer-items]'),
    couponSection: $('[data-drawer-coupon-section]'), couponForm: $('[data-drawer-coupon-form]'),
    coupons: $('[data-drawer-active-coupons]'), totals: $('[data-drawer-totals]'),
    footer: $('[data-drawer-footer]'), legal: $('[data-drawer-legal-payment]'),
    footerTotal: $('[data-drawer-footer-total]'),
    desktopRecs: $('[data-drawer-recommendations]'), mobileRecs: $('[data-drawer-mobile-recs]'),
    checkout: $('[data-drawer-checkout]'),
    marketing: $('[data-drawer-marketing-slots]')
  };
  if (!elements.panel || !elements.items) return;
  // Marketing V1 is a pure off-by-default design reservation, not an advert launcher.
  // No localStorage, URL param, injected markup, or Woo response enables it.
  if (elements.marketing) elements.marketing.hidden = true;
  elements.mobileRecs.innerHTML = elements.desktopRecs.innerHTML;

  let state = null, nonce = String(config.nonce || ''), loading = false;
  const direct = [true,1,'1'].includes(config.directPage);
  let initial = (direct || fragmentSeed) && Array.isArray(config.initialCart?.items) ? config.initialCart : null;
  let openedAt = 0, readyMeasured = false;
  const perf = window.performance;
  function markUsable() {
    if (readyMeasured || !state || root.hidden) return;
    readyMeasured = true;
    const finish = () => {
      if (root.hidden || !state) return;
      try { perf?.measure('byl-cart-usable', {start:direct?0:openedAt,end:perf.now()}); } catch (_) {}
      const fallback=document.querySelector('[data-byl-direct-fallback]');
      if(fallback) fallback.hidden=true;
      const recovery=$('[data-byl-cart-fallback]'); if(recovery) recovery.hidden=true;
    };
    if(window.requestAnimationFrame) window.requestAnimationFrame(()=>window.requestAnimationFrame(finish)); else finish();
  }
  let lastFocus = null;
  const pendingQuantity = new Map();
  let mutationQueue = Promise.resolve();
  let queued = 0, authoritative = false;
  const unsettled = () => loading || queued > 0 || pendingQuantity.size > 0;
  function syncCheckout() {
    if (!elements.checkout) return;
    if (unsettled() || !authoritative) {
      elements.checkout.removeAttribute('href');
      elements.checkout.setAttribute('aria-disabled','true');
    } else {
      elements.checkout.setAttribute('href',String(config.checkoutUrl));
      elements.checkout.removeAttribute('aria-disabled');
    }
  }
  syncCheckout();

  const escape = value => String(value ?? '').replace(/[&<>"']/g, ch =>
    ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
  const currency = c => String(c?.totals?.currency_code || c?.items?.[0]?.prices?.currency_code || 'USD');
  const minorUnit = c => Math.pow(10, Number(c?.totals?.currency_minor_unit ?? c?.items?.[0]?.prices?.currency_minor_unit ?? 2));
  const money = (minor, c) => {
    const code = currency(c), amount = Number(minor) / minorUnit(c);
    if (!Number.isFinite(amount)) return '—';
    try { return new Intl.NumberFormat('en-US', {style:'currency',currency:code}).format(amount); }
    catch (_) { return code + ' ' + amount.toFixed(2); }
  };
  const decodeWooText = value => String(value ?? '').replace(
    /&(#x[0-9a-f]+|#[0-9]+|amp|lt|gt|quot|apos);/gi,
    (full,raw) => {
      const entity=raw.toLowerCase();
      if(entity[0]==='#') {
        const code=entity[1]==='x' ? parseInt(entity.slice(2),16) : parseInt(entity.slice(1),10);
        return Number.isInteger(code) && code>=32 && code<=0x10ffff
          ? String.fromCodePoint(code) : full;
      }
      return {amp:'&',lt:'<',gt:'>',quot:'"',apos:"'"}[entity] ?? full;
    }
  );
  const setFeedback = (message, error=false) => {
    // Woo returns entity-encoded errors; textContent guarantees safe display.
    elements.feedback.textContent = decodeWooText(message);
    elements.feedback.classList.toggle('is-error', error);
  };
  const safeHref = value => {
    try {
      const uri = new URL(String(value), window.location.href);
      return ['https:','http:'].includes(uri.protocol) ? uri.href : String(config.cartUrl);
    } catch (_) { return String(config.cartUrl); }
  };
  const safeImage = url => {
    if (!url || !String(url).trim()) return '';
    try { const uri = new URL(String(url), window.location.href); return ['https:','http:'].includes(uri.protocol) ? uri.href : ''; }
    catch (_) { return ''; }
  };
  const shippingRates = cart => (cart.shipping_rates || []).flatMap(pack => pack.shipping_rates || []);
  const line = (text, value, c, suffix='') =>
    '<div class="byl-drawer__sumline ' + suffix + '"><span>' + escape(text) +
    '</span><strong>' + money(value, c) + '</strong></div>';
  const lineLabel = (text, value, suffix='') =>
    '<div class="byl-drawer__sumline ' + suffix + '"><span>' + escape(text) +
    '</span><strong>' + escape(value) + '</strong></div>';
  // Woo uses the shop base as an anonymous customer's initial "country/state".
  // Country/state alone is NOT proof that the shopper entered a destination.
  // Previously the fallback flat rate $10 was shown as a confirmed total.
  const hasConfirmedDestination = cart => {
    if (typeof cart?.byl_initial_destination_confirmed === 'boolean') return cart.byl_initial_destination_confirmed;
    const a = cart && cart.shipping_address;
    if (!a || typeof a !== 'object') return false;
    const str = key => typeof a[key] === 'string' ? a[key].trim() : '';
    const country = str('country');
    const postcode = str('postcode');
    const city = str('city');
    const street = str('address_1');
    return /^[A-Z]{2}$/i.test(country) &&
      (postcode.length >= 3 || (city.length >= 2 && street.length >= 3));
  };
  const confirmedShipping = cart => {
    if (!hasConfirmedDestination(cart) || cart?.has_calculated_shipping !== true) return false;
    const packages = cart?.shipping_rates;
    if (!Array.isArray(packages) || packages.length !== 1 ||
        !Array.isArray(packages[0]?.shipping_rates)) return false;
    const selected = packages[0].shipping_rates.filter(rate=>rate?.selected === true);
    return selected.length === 1 && typeof selected[0].rate_id === 'string' &&
      /^[A-Za-z0-9_-]+:[A-Za-z0-9_.-]+$/.test(selected[0].rate_id);
  };

  function renderItem(item, cart) {
    const quantity = Math.max(1, Number(item.quantity) || 1);
    const image = safeImage(item.images?.[0]?.thumbnail || item.images?.[0]?.src || '');
    const img = image ? '<img loading="lazy" alt="" src="'+escape(image)+'">' : '<span aria-hidden="true">▢</span>';
    const soldOut = item.quantity_limits?.editable === false;
    const key = escape(item.key);
    const max = Number(item.quantity_limits?.maximum);
    const min = Number(item.quantity_limits?.minimum ?? 1);
    const step = Math.max(1, Number(item.quantity_limits?.multiple_of) || 1);
    const lineTotal = item.totals?.line_total ?? item.prices?.price;
    const sale = Number(item.prices?.regular_price) > Number(item.prices?.price);
    return '<article class="byl-drawer__item" data-drawer-key="' + key + '">' +
      '<a class="byl-drawer__product-image" href="' + escape(safeHref(item.permalink || config.cartUrl)) + '">' + img + '</a>' +
      '<div class="byl-drawer__item-info"><div class="byl-drawer__item-top"><a href="' +
      escape(safeHref(item.permalink || config.cartUrl)) + '">' + escape(item.name) + '</a>' +
      (soldOut ? '<span class="byl-drawer__qty-locked">' + quantity + '</span>' :
       '<div class="byl-drawer__quantity" role="group" aria-label="Quantity for ' + escape(item.name) + '">' +
       '<button type="button" data-drawer-qty="-1" aria-label="Decrease quantity"'+(Number.isFinite(min) && quantity-step<min?' disabled':'')+'>−</button>' +
       '<span aria-live="off">' + quantity + '</span><button type="button" data-drawer-qty="1" aria-label="Increase quantity"'+(Number.isFinite(max) && max>0 && quantity+step>max?' disabled':'')+'>+</button></div>') +
      '</div><div class="byl-drawer__variant">' + escape((item.variation || []).map(v=>v.value).filter(Boolean).join(' / ') || '') + '</div>' +
      '<p class="byl-drawer__item-price ' + (sale?'is-sale':'')+'">' + money(lineTotal, cart) + '</p>' +
      '<div class="byl-drawer__item-actions"><button type="button" data-drawer-remove>Remove</button></div>' +
      '</div></article>';
  }

  // M5 progress is a read-only presentation of the accepted Woo Store API
  // extension, not a client-side promotion or a shipping qualification engine.
  function renderM5Progress(cart) {
    const slot = elements.m5progress;
    if (!slot) return;
    slot.hidden = true;
    slot.textContent = '';
    // The server-owned marketing gate is still OFF, even on Dev. Do not let
    // query parameters, local storage or cart payloads activate promotions.
    // Dedicated Dev M4 shipping gate is independent of Marketing campaigns.
    // Marketing/BOGO/Free Gift remain OFF even when read-only progress is shown.
    if (config.shippingProgressEnabled !== true ||
        !confirmedShipping(cart)) return;
    const ext = cart?.extensions?.andy_commerce_marketing_v1;
    if (!ext || ext.schema_version !== 1 || ext.state !== 'ready' ||
        ext.show_progress !== true || ext.gift_enabled !== false ||
        ext.claim_free_shipping !== false || ext.authority !== 'woocommerce' ||
        ext.reason !== 'read_only_projection') return;
    const valid = n => Number.isSafeInteger(n) && n >= 0 && n <= 1000000000;
    const qualified = ext.qualified_minor, threshold = ext.threshold_minor;
    const remaining = ext.remaining_minor, percent = ext.percent;
    if (!valid(qualified) || !valid(threshold) || threshold === 0 ||
        !valid(remaining) || !valid(percent) || percent > 100 ||
        remaining !== Math.max(0, threshold - qualified) ||
        percent !== Math.min(100, Math.floor(qualified * 100 / threshold))) return;
    // Shipping eligibility remains under Woo's authority; this is only a
    // progress illustration. One package and one confirmed selected rate.
    const packs = Array.isArray(cart?.shipping_rates) ? cart.shipping_rates : [];
    if (packs.length !== 1 || !Array.isArray(packs[0]?.shipping_rates) ||
        packs[0].shipping_rates.filter(r => r?.selected === true).length !== 1) return;
    const selected = packs[0].shipping_rates.find(r => r?.selected === true);
    if (typeof selected.rate_id !== 'string' ||
        !/^[A-Za-z0-9_-]+:[A-Za-z0-9_.-]+$/.test(selected.rate_id)) return;
    const currencyCode = cart?.totals?.currency_code;
    const units = cart?.totals?.currency_minor_unit;
    if (typeof currencyCode !== 'string' || !/^[A-Z]{3}$/.test(currencyCode) ||
        !Number.isInteger(units) || units < 0 || units > 4) return;
    const label = document.createElement('strong');
    label.textContent = remaining > 0
      ? 'Add ' + money(remaining, cart) + ' toward the free-shipping threshold'
      : 'Threshold reached. Shipping is confirmed by Woo at checkout.';
    const track = document.createElement('div');
    track.className = 'byl-drawer__m5-track';
    track.setAttribute('aria-hidden','true');
    const fill = document.createElement('span');
    fill.style.width = percent + '%';
    track.appendChild(fill);
    slot.appendChild(label);
    slot.appendChild(track);
    slot.hidden = false;
  }

  function render(cart) {
    state = cart;
    authoritative = true;
    syncCheckout();
    const items = Array.isArray(cart.items) ? cart.items : [];
    const count = items.reduce((n,item)=>n+(Number(item.quantity)||0),0);
    elements.count.textContent = count ? '('+count+')' : '';
    document.querySelectorAll('.byl-shell-cart-count').forEach(el => {
      el.textContent = String(count);
      el.hidden = !count;
    });
    document.querySelectorAll('a.byl-shell-cart').forEach(el => el.setAttribute('aria-label','Cart, '+count+' items'));

    elements.empty.hidden = items.length !== 0;
    elements.items.hidden = items.length === 0;
    elements.items.innerHTML = items.map(item=>renderItem(item,cart)).join('');
    elements.couponSection.hidden = items.length === 0;
    elements.footer.hidden = items.length === 0;
    if (elements.legal) elements.legal.hidden = items.length === 0;
    elements.totals.hidden = items.length === 0;
    elements.delivery.hidden = items.length === 0;
    renderM5Progress(cart);

    // Only actual shipping rates from WooCommerce are authoritative.
    if (items.length) {
      const rates = shippingRates(cart);
      const chosen = rates.find(rate=>rate && rate.selected === true);
      const free = rates.find(rate=>rate && String(rate.rate_id || '').startsWith('free_shipping:'));
      const calculated = confirmedShipping(cart);
      let status = 'Estimated shipping shown. Final shipping and free-shipping eligibility depend on your delivery address.';
      if (calculated && free && chosen?.rate_id === free.rate_id) {
        status = '🎉 Free shipping confirmed for your delivery address.';
      } else if (calculated && free) {
        status = '🎉 Free shipping available — select Free Shipping to apply it.';
      } else if (calculated) {
        status = 'Shipping is calculated for your current delivery address.';
      }
      elements.delivery.textContent = status;
      // Owner V2: keep Woo's actual base-zone shipping estimate and
      // total numeric BEFORE address, but never call the estimate final.
      // On checkout Woo re-rates shipping for the actual destination.
      const subtotal = line('Subtotal',cart.totals?.total_items || 0,cart) +
        (Number(cart.totals?.total_discount)>0 ? line('Discount',-Number(cart.totals.total_discount),cart,'is-discount') : '');
      const noticeSettings = config.cartSubtotalNotice || {};
      const noticeText = typeof noticeSettings.text === 'string' &&
        noticeSettings.text.trim() !== '' ? noticeSettings.text.trim() :
        'Please check shipping costs, import duties and local taxes for your country or region. ' +
        'Final charges depend on your delivery address.';
      // Localized server copy only, escaped to text; never raw HTML.
      const chargesNotice = noticeSettings.enabled === false ? '' :
        '<p class="byl-drawer__charges-notice" role="note">' +
        escape(noticeText) + '</p>';
      const hasShippingValue = cart.totals?.total_shipping !== null &&
        cart.totals?.total_shipping !== undefined && cart.totals?.total_shipping !== '';
      const hasTotalValue = cart.totals?.total_price !== null &&
        cart.totals?.total_price !== undefined && cart.totals?.total_price !== '';
      const shippingLabel = calculated ? 'Shipping' : 'Shipping (estimated)';
      const totalLabel = calculated ? 'Order total' : 'Order total (estimated)';
      const fees = Number(cart.totals?.total_fees || 0);
      const tax = Number(cart.totals?.total_tax || 0);
      elements.totals.innerHTML = chargesNotice + subtotal +
        (Number.isFinite(fees) && fees !== 0 ? line('Fees',fees,cart) : '') +
        (Number.isFinite(tax) && tax !== 0 ? line('Tax',tax,cart) : '') +
        (hasShippingValue ? line(shippingLabel,cart.totals.total_shipping,cart) :
          lineLabel(shippingLabel,'Calculated at checkout')) +
        (hasTotalValue ? line(totalLabel,cart.totals.total_price,cart,'is-total') :
          lineLabel(totalLabel,'Calculated at checkout','is-total'));
      elements.footerTotal.textContent = hasTotalValue
        ? money(cart.totals.total_price,cart) : 'Calculated at checkout';
    }

    const activeCoupons = (cart.coupons || []).map(c =>
      '<span class="byl-drawer__applied-coupon">' + escape(c.code) +
      ' <button type="button" data-drawer-remove-coupon="' + escape(c.code) + '" aria-label="Remove coupon ' + escape(c.code) + '">×</button></span>').join('');
    elements.coupons.innerHTML = activeCoupons;
    const existing = new Set(items.map(it=>String(it.id)));
    [elements.desktopRecs,elements.mobileRecs].forEach(container=>
      container.querySelectorAll('[data-product-id]').forEach(row=>{
        const selected=existing.has(row.dataset.productId);
        const button=row.querySelector('[data-drawer-add]');
        if(button){button.textContent=selected?'Added':'Add to cart';button.disabled=selected;}
      }));
  }

  async function request(endpoint, data=null) {
    if (loading) return null; // In-flight or skipped actions are not accepted Woo mutations.
    loading = true;
    syncCheckout();
    elements.panel.setAttribute('aria-busy','true');
    setFeedback(data ? 'Updating your cart…' : 'Loading cart…');
    try {
      const method=data ? 'POST' : 'GET';
      const headers={'Accept':'application/json'};
      if (config.restNonce) headers['X-WP-Nonce']=String(config.restNonce);
      if (data) {headers['Content-Type']='application/json';headers['Nonce']=nonce;}
      const response=await fetch(String(config.cartApi).replace(/\/$/,'')+(endpoint?'/'+endpoint:''),{
        method,credentials:'same-origin',cache:'no-store',headers,
        ...(data ? {body:JSON.stringify(data)} : {})
      });
      if(response.headers.get('Nonce')) nonce=response.headers.get('Nonce');
      const result=await response.json();
      if(!response.ok) throw Error(result.message||'Cart update was not accepted.');
      if(!result || !Array.isArray(result.items)) throw Error('Unexpected Cart API response.');
      const previous = state;
      render(result);
      setFeedback('');
      if (!data) markUsable();
      if (data && window.jQuery) window.jQuery(document.body).trigger('wc_fragment_refresh');
      // Bridge only after an accepted, validated Woo Cart response was rendered.
      // Notification presentation must never change the authoritative mutation result.
      if (data && window.BYL?.cartNoticeBridge?.confirm) {
        try { window.BYL.cartNoticeBridge.confirm({endpoint, payload:data, before:previous, after:result}); }
        catch (_) { /* Fail closed: visual bridge cannot affect Woo success/error. */ }
      }
      return result;
    }catch(error){
      // A rejected or interrupted POST may already have reached Woo. Never
      // unlock Checkout based only on the previous optimistic snapshot.
      if (state) render(state);
      authoritative = false;
      if (data) {
        try {
          const headers={'Accept':'application/json'};
          if (config.restNonce) headers['X-WP-Nonce']=String(config.restNonce);
          const fresh=await fetch(String(config.cartApi).replace(/\/$/,''),{
            method:'GET',credentials:'same-origin',cache:'no-store',headers
          });
          if(fresh.headers.get('Nonce')) nonce=fresh.headers.get('Nonce');
          const confirmed=await fresh.json();
          if (!fresh.ok || !Array.isArray(confirmed?.items)) throw Error('Cart reconciliation failed.');
          render(confirmed);
          if(window.jQuery) window.jQuery(document.body).trigger('wc_fragment_refresh');
        } catch (_) { authoritative=false; }
      }
      if (!authoritative) {
        if(!state) elements.empty.hidden=true;
        const recovery=$('[data-byl-cart-fallback]');
        if(recovery) recovery.hidden=false;
      }
      syncCheckout();
      setFeedback((error.message || 'Could not update your cart. Please try again.') +
        (!authoritative ? ' Refresh or use the standard cart before checkout.' : ''),true);
      throw error;
    } finally {
      loading=false;
      elements.panel.removeAttribute('aria-busy');
      syncCheckout();
    }
  }
  const update = (endpoint,data) => {
    // Preserve the success/failure result for callers (especially coupon UI).
    // Keep the serial queue alive after an API error so a retry can proceed.
    queued++;
    syncCheckout();
    const operation = mutationQueue.then(()=>request(endpoint,data)).finally(()=>{
      queued--;
      syncCheckout();
    });
    mutationQueue = operation.catch(()=>{});
    return operation.then(result=>Boolean(result && Array.isArray(result.items)),()=>false);
  };
  function open() {
    if(!root.hidden) return;
    lastFocus = initialFocus || document.activeElement;
    initialFocus=null;
    openedAt=intentStart ?? (perf?.now?.() || 0); intentStart=null; readyMeasured=false;
    root.hidden=false;
    document.documentElement.classList.add('byl-drawer-open');
    elements.panel.focus();
    if(initial){const snapshot=initial;initial=null;render(snapshot);setFeedback('');markUsable();}
    else update('',null);
  }
  function close() {
    if(root.hidden) return;
    if(direct && unsettled()){setFeedback('Please wait for your cart update to finish.');return;}
    if(direct){window.location.assign(config.shopUrl || config.nativeCartUrl || config.cartUrl);return;}
    root.hidden=true;
    document.documentElement.classList.remove('byl-drawer-open');
    if(lastFocus?.isConnected && typeof lastFocus.focus === 'function') lastFocus.focus();
  }
  // One cart entrypoint across the shell, checkout back-links and old templates.
  // Match only a plain same-origin Woo cart URL. Never swallow add-to-cart,
  // remove-item, coupon, checkout, modified-click or external navigation.
  const cartPageUrl = new URL(String(config.cartUrl), window.location.href);
  document.addEventListener('click',ev=>{
    if (!cartLink(ev,config.cartUrl)) return;
    ev.preventDefault();
    open();
  });
  root.addEventListener('click',event=>{
    if (event.target.closest('[data-drawer-close]')) {close();return;}
    const checkout=event.target.closest('[data-drawer-checkout]');
    if(checkout && (unsettled() || !authoritative)){
      event.preventDefault();setFeedback('Confirming your cart. Please retry Checkout when ready.');return;
    }
    // Permit coalesced quantity taps, but not conflicting actions while a
    // quantity timer, queued mutation, or recovery is outstanding.
    const quantityAction=event.target.closest('[data-drawer-qty]');
    if (loading || queued > 0 || (!quantityAction && pendingQuantity.size > 0)) return;
    const remove=event.target.closest('[data-drawer-remove]');
    if(remove && state){
      const row=remove.closest('[data-drawer-key]');
      if(row) update('remove-item',{key:row.dataset.drawerKey});
      return;
    }
    const change=event.target.closest('[data-drawer-qty]');
    if(change && state){
      const row=change.closest('[data-drawer-key]');
      const item=state.items?.find(it=>it.key===row?.dataset.drawerKey);
      if(!item) return;
      const previous = pendingQuantity.get(item.key);
      const limits=item.quantity_limits || {};
      if (limits.editable === false || (pendingQuantity.size > 0 && !previous)) return;
      const step=Math.max(1,Number(limits.multiple_of)||1);
      const next = Number(previous?.quantity ?? item.quantity) + Number(change.dataset.drawerQty)*step;
      if (next < Number(limits.minimum ?? 1) ||
          (Number(limits.maximum)>0 && next>Number(limits.maximum))) return;
      // Coalesce quick taps independently for each Woo cart-line key.
      if(previous?.timer) window.clearTimeout(previous.timer);
      const timer = window.setTimeout(()=>{
        pendingQuantity.delete(item.key);
        update('update-item',{key:item.key,quantity:next});
      },300);
      pendingQuantity.set(item.key,{timer,quantity:next});
      syncCheckout();
      const visual=row?.querySelector('.byl-drawer__quantity span');
      if(visual) visual.textContent=String(next);
      return;
    }
    const add=event.target.closest('[data-drawer-add]');
    if(add){update('add-item',{id:Number(add.dataset.drawerAdd),quantity:1});return;}
    const coupon=event.target.closest('[data-drawer-remove-coupon]');
    if(coupon){update('remove-coupon',{code:coupon.dataset.drawerRemoveCoupon});}
  });
  elements.couponForm.addEventListener('submit',event=>{
    event.preventDefault();
    if (unsettled()) return;
    const field=elements.couponForm.querySelector('input[name="coupon_code"]');
    const code=(field?.value||'').trim();
    if(!code) {setFeedback('Enter a coupon code first.',true);return;}
    const coupons = Array.isArray(state?.coupons) ? state.coupons : [];
    if(coupons.length) {
      setFeedback('Only one promo code can be used at a time. Remove the applied code first.',true);
      return;
    }
    update('apply-coupon',{code}).then(applied=>{
      // Failed/expired/invalid coupons must remain editable for a retry.
      if(applied && field) field.value='';
    });
  });
  document.addEventListener('keydown',event=>{
    if(root.hidden) return;
    if(event.key==='Escape'){event.preventDefault();close();return;}
    if(event.key!=='Tab')return;
    const tabbables=[...root.querySelectorAll('a[href],button:not([disabled]),input:not([disabled])')]
      .filter(el=>el.getClientRects().length>0);
    if(!tabbables.length)return;
    const first=tabbables[0],last=tabbables[tabbables.length-1];
    if(event.shiftKey && document.activeElement===first){event.preventDefault();last.focus();}
    else if(!event.shiftKey && document.activeElement===last){event.preventDefault();first.focus();}
  });
  window.BYL_Cart_Drawer_Preview={open,close,refresh:()=>update('',null)};
  if(window.jQuery) window.jQuery(document.body).on('added_to_cart.bylLocalCartV2',()=>{if(root.hidden)open();else update('',null);});
  // Direct /cart/ visits now show the Drawer first, with the unchanged Woo
  // page underneath as the working fallback (also when JS cannot initialize).
  // ?byl_native_cart=1 explicitly bypasses automatic opening for recovery.
  const locationUrl = new URL(window.location.href);
  const isCartPage = locationUrl.origin === cartPageUrl.origin &&
    canonicalPath(locationUrl.pathname) === canonicalPath(cartPageUrl.pathname);
  if (locationUrl.searchParams.get('byl_cart_drawer_preview') === '1' ||
      (isCartPage && (!Object.prototype.hasOwnProperty.call(config,'directPage') || direct) && locationUrl.searchParams.get('byl_native_cart') !== '1' &&
        !locationUrl.searchParams.has('add-to-cart') &&
        !locationUrl.searchParams.has('remove_item') &&
        !locationUrl.searchParams.has('undo_item'))) {
    open();
  }
  return window.BYL_Cart_Drawer_Preview;
  }
})();
