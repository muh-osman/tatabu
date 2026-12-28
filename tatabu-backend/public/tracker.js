#!/usr/bin/env node
/**
 * Tatabu Tracker — lightweight client-side analytics for Salla stores
 */
(function () {
  'use strict';

  var script = document.currentScript || document.getElementById('tatabu-tracker');
  var platform = (script && script.getAttribute('data-platform')) || 'salla';
  var storeId =
    (script && script.getAttribute('data-store-id')) ||
    (typeof window.__TATABU_STORE_ID !== 'undefined' ? window.__TATABU_STORE_ID : null);
  var endpoint =
    (script && script.getAttribute('data-endpoint')) ||
    'https://dashboard.tatabu.io/api/collect';

  if (!storeId && platform !== 'zid') return;
  var SESSION_TIMEOUT = 30 * 60 * 1000;
  var VID_KEY = '_tatabu_vid';
  var SID_KEY = '_tatabu_sid';
  var LAST_KEY = '_tatabu_last';

  function uuid() {
    if (crypto && crypto.randomUUID) return crypto.randomUUID();
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
      var r = (Math.random() * 16) | 0;
      return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16);
    });
  }

  function getCookie(name) {
    var match = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
    return match ? decodeURIComponent(match[1]) : null;
  }

  function setCookie(name, value, days) {
    var expires = '';
    if (days) {
      var d = new Date();
      d.setTime(d.getTime() + days * 86400000);
      expires = '; expires=' + d.toUTCString();
    }
    document.cookie = name + '=' + encodeURIComponent(value) + expires + '; path=/; SameSite=Lax';
  }

  function getVisitorId() {
    try {
      var vid = localStorage.getItem(VID_KEY) || getCookie(VID_KEY);
      if (!vid) {
        vid = uuid();
        localStorage.setItem(VID_KEY, vid);
      }
      setCookie(VID_KEY, vid, 365);
      return vid;
    } catch (e) {
      var c = getCookie(VID_KEY);
      if (!c) {
        c = uuid();
        setCookie(VID_KEY, c, 365);
      }
      return c;
    }
  }

  function getSessionState() {
    try {
      var raw = localStorage.getItem(SID_KEY);
      return raw ? JSON.parse(raw) : null;
    } catch (e) {
      return null;
    }
  }

  function setSessionState(sid, ts) {
    try {
      localStorage.setItem(SID_KEY, JSON.stringify({ sid: sid, ts: ts }));
      localStorage.setItem(LAST_KEY, String(ts));
    } catch (e) {}
  }

  function getOrCreateSessionId() {
    var now = Date.now();
    var state = getSessionState();
    if (state && now - state.ts < SESSION_TIMEOUT) {
      setSessionState(state.sid, now);
      return state.sid;
    }
    var sid = uuid();
    setSessionState(sid, now);
    return sid;
  }

  function isCrossOrigin(url) {
    try {
      return new URL(url, location.href).origin !== location.origin;
    } catch (e) {
      return true;
    }
  }

  function send(payload) {
    var identity = { platform: platform };
    if (platform === 'zid') {
      if (storeId) identity.external_store_id = String(storeId);
    } else {
      identity.store_id = parseInt(storeId, 10);
    }

    var body = JSON.stringify(
      Object.assign(
        {
          visitor_id: getVisitorId(),
          customer_id: cachedCustomerId || undefined,
          url: location.href,
          referrer: document.referrer || '',
          timestamp: new Date().toISOString(),
        },
        identity,
        payload
      )
    );

    if (navigator.sendBeacon && !isCrossOrigin(endpoint)) {
      var blob = new Blob([body], { type: 'application/json' });
      if (navigator.sendBeacon(endpoint, blob)) return;
    }

    fetch(endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: body,
      keepalive: true,
      mode: 'cors',
      credentials: 'omit',
    }).catch(function () {});
  }

  function normalizeCustomerId(value) {
    if (value == null) return null;
    var id = String(value).trim();
    if (!id || id === '0' || id === 'null' || id === 'undefined') return null;
    return id.slice(0, 80);
  }

  function readSallaCustomerId() {
    try {
      var salla = window.salla;
      if (!salla || !salla.config || typeof salla.config.get !== 'function') return null;
      if (typeof salla.config.isGuest === 'function' && salla.config.isGuest()) return null;
      var type = salla.config.get('user.type');
      if (type === 'guest') return null;
      return normalizeCustomerId(salla.config.get('user.id'));
    } catch (e) {
      return null;
    }
  }

  function readZidCustomerIdSync() {
    try {
      var auth = window.customerAuthState || {};
      if (auth.isGuest === true && auth.isAuthenticated !== true) return null;
      if (auth.isAuthenticated === false) return null;
      if (window.customer && window.customer.id) return normalizeCustomerId(window.customer.id);
    } catch (e) {}
    return null;
  }

  function fetchZidAccountId() {
    return fetch(location.origin + '/api/v1/account', {
      method: 'GET',
      credentials: 'include',
      headers: { Accept: 'application/json' },
    })
      .then(function (response) {
        if (!response.ok) return null;
        return response.json();
      })
      .then(function (data) {
        return data && data.id ? normalizeCustomerId(data.id) : null;
      })
      .catch(function () {
        return null;
      });
  }

  function lookupCustomerId() {
    if (platform === 'zid') {
      var syncId = readZidCustomerIdSync();
      if (syncId) return Promise.resolve(syncId);
      var auth = window.customerAuthState || {};
      if (auth.isAuthenticated === false || (auth.isGuest === true && auth.isAuthenticated !== true)) {
        return Promise.resolve(null);
      }
      if (window.customerAsync && typeof window.customerAsync.then === 'function') {
        return window.customerAsync
          .then(function (customer) {
            return customer && customer.id ? normalizeCustomerId(customer.id) : fetchZidAccountId();
          })
          .catch(function () {
            return fetchZidAccountId();
          });
      }
      if (auth.isAuthenticated === true) return fetchZidAccountId();
      return Promise.resolve(null);
    }

    var sallaId = readSallaCustomerId();
    if (sallaId) return Promise.resolve(sallaId);

    return new Promise(function (resolve) {
      var tries = 0;
      function check() {
        tries += 1;
        var id = readSallaCustomerId();
        if (id || (window.salla && window.salla.config) || tries > 20) {
          resolve(id);
          return;
        }
        setTimeout(check, 250);
      }
      if (window.salla && typeof window.salla.onReady === 'function') {
        window.salla.onReady(function () {
          resolve(readSallaCustomerId());
        });
      }
      check();
    });
  }

  function refreshCustomerId() {
    customerLookup = lookupCustomerId().then(function (id) {
      var next = id || null;
      var shouldStitch = next && lastSentCustomerId !== next;
      cachedCustomerId = next;
      if (shouldStitch) {
        send({ type: 'identity' });
      }
      lastSentCustomerId = next;
      return next;
    });
    return customerLookup;
  }

  var sentEvents = {};
  var lastTrackedUrl = '';
  var cachedCustomerId = null;
  var customerLookup = null;
  var lastSentCustomerId = undefined;
  var lcpObserver = null;
  var pendingLcpMs = null;
  var pageViewSentWithoutLcp = false;
  var flushPageView = null;

  function resetPageEvents() {
    sentEvents = {};
    pendingLcpMs = null;
    pageViewSentWithoutLcp = false;
    flushPageView = null;
    if (lcpObserver) {
      try {
        lcpObserver.disconnect();
      } catch (e) {}
      lcpObserver = null;
    }
  }

  function startLcpObserver() {
    if (!('PerformanceObserver' in window)) return;

    try {
      lcpObserver = new PerformanceObserver(function (list) {
        var entries = list.getEntries();
        if (!entries.length) return;
        var last = entries[entries.length - 1];
        if (!last || last.startTime == null) return;
        pendingLcpMs = Math.round(last.startTime);
        if (flushPageView) flushPageView();
      });
      lcpObserver.observe({ type: 'largest-contentful-paint', buffered: true });
    } catch (e) {}
  }

  function schedulePageView() {
    var targetUrl = location.href;
    var lcpSent = pendingLcpMs != null;

    function sendLcpUpdate() {
      if (location.href !== targetUrl || pendingLcpMs == null || lcpSent) return;
      lcpSent = true;
      pageViewSentWithoutLcp = false;
      flushPageView = null;
      trackPageView();
    }

    trackPageView();
    pageViewSentWithoutLcp = pendingLcpMs == null;
    flushPageView = pageViewSentWithoutLcp ? sendLcpUpdate : null;
    if (pendingLcpMs != null) lcpSent = true;
  }

  function trackEvent(type, meta) {
    var payload = meta && typeof meta === 'object' ? meta : {};
    if (!payload.url) payload.url = location.href;
    var key = type;
    if (type === 'add_to_cart' && payload.product_id) key = type + ':' + payload.product_id;
    if (type === 'checkout_reached' && payload.product_ids && payload.product_ids.length) key = type + ':products';
    if ((type === 'scroll_50' || type === 'whatsapp_click') && payload.url) key = type + ':' + payload.url;
    if (sentEvents[key]) return;
    sentEvents[key] = true;
    send({ type: 'event', event_type: type, meta: payload });
  }

  function trackPageView() {
    getOrCreateSessionId();
    var payload = { type: 'page_view', title: String(document.title || '').slice(0, 255) };
    if (pendingLcpMs != null) {
      payload.lcp_ms = pendingLcpMs;
    }
    send(payload);
  }

  function isCheckoutPage() {
    var path = location.pathname.toLowerCase();
    return /\/(checkout|payment)(\/|$)/.test(path);
  }

  function isThankYouPage() {
    var path = location.pathname + location.search;
    return /thank|success|complete|order-complete|order-completed|thanks/i.test(path);
  }

  function extractOrderId() {
    var meta = document.querySelector('meta[name="order-id"], meta[property="order:id"]');
    if (meta && meta.getAttribute('content')) return meta.getAttribute('content');
    // Zid thank-you: /order-completed/{code}/invoice
    var zid = location.pathname.match(/\/order-completed\/([^\/\?\#]+)/i);
    if (zid && zid[1]) return decodeURIComponent(zid[1]);
    var match = location.href.match(/order[_-]?id[=\/](\d+)/i);
    return match ? match[1] : null;
  }

  function onScroll() {
    var scrollTop = window.pageYOffset || document.documentElement.scrollTop;
    var docHeight = document.documentElement.scrollHeight - document.documentElement.clientHeight;
    if (docHeight <= 0) return;
    if (scrollTop / docHeight >= 0.5) trackEvent('scroll_50');
  }

  function onClick(e) {
    var el = e.target.closest('a, button');
    if (!el) return;
    var href = el.getAttribute('href') || '';
    if (/wa\.me|whatsapp|api\.whatsapp/i.test(href) || /whatsapp/i.test(el.className || '')) {
      trackEvent('whatsapp_click');
    }
  }

  function zidProductId() {
    var input = document.querySelector('input[name="product_id"]');
    return input && input.value ? input.value : null;
  }

  function trackZidProductPage() {
    if (platform !== 'zid') return;
    var id = zidProductId();
    if (!id) return;
    trackEvent('product_view', { product_id: id });
  }

  function sallaProductId() {
    var match = location.pathname.match(/\/p(\d+)(?:\/|$)/i);
    if (match) return match[1];
    var button = document.querySelector('salla-add-product-button[product-id], [product-id], [data-product-id]');
    if (!button) return null;
    return button.getAttribute('product-id') || button.getAttribute('data-product-id');
  }

  function trackSallaProductPage() {
    if (platform === 'zid') return;
    var id = sallaProductId();
    if (!id) return;
    trackEvent('product_view', { product_id: String(id) });
  }

  function bindSallaStorefront() {
    var tries = 0;
    var checkoutBound = false;
    var timer = setInterval(function () {
      tries += 1;
      var salla = window.salla;
      if (salla && salla.event && typeof salla.event.on === 'function') {
        salla.event.on('product::viewed', function (payload) {
          var data = payload && (payload.data || payload);
          var product = data && (data.product || data);
          if (product && product.id) trackEvent('product_view', { product_id: String(product.id) });
        });
      }
      if (salla && salla.cart && salla.cart.event && typeof salla.cart.event.on === 'function') {
        salla.cart.event.on('item.added', function (payload) {
          var product = payload && (payload.product || (payload.data && payload.data.product) || payload);
          var id = product && (product.id || product.product_id);
          if (id) trackEvent('add_to_cart', { product_id: String(id) });
        });
      }
      if (!checkoutBound && salla && salla.event && typeof salla.event.on === 'function') {
        checkoutBound = true;
        ['checkout.started', 'checkout::started', 'Checkout Started'].forEach(function (name) {
          try {
            salla.event.on(name, function (payload) {
              trackCheckout(sallaCartProductIds(payload));
            });
          } catch (e) {}
        });
      }
      if ((salla && salla.event) || tries > 20) clearInterval(timer);
    }, 500);
  }

  function hookAddToCart() {
    document.addEventListener('click', function (e) {
      var el = e.target.closest('[data-product-id], [data-add-to-cart-form], .add-to-cart, .s-add-to-cart, button[type="submit"]');
      if (!el) return;
      var text = (el.textContent || '').trim();
      if (/أضف|سلة|cart|add/i.test(text) || el.hasAttribute('data-product-id') || el.hasAttribute('data-add-to-cart-form')) {
        trackEvent('add_to_cart', {
          product_id: el.getAttribute('data-product-id') || zidProductId(),
        });
      }
    });
  }

  function cartProductIds(list) {
    var ids = [];
    if (!list || !list.length) return ids;
    for (var i = 0; i < list.length; i += 1) {
      var item = list[i] || {};
      var id = item.product_id || (item.product && item.product.id) || null;
      if (id) ids.push(String(id));
    }
    return ids;
  }

  function zidCartProductIds(detail) {
    detail = detail || {};
    var cart = detail.cart || detail;
    return cartProductIds(cart.products || cart.items || []);
  }

  function sallaCartProductIds(payload) {
    var data = payload && (payload.data || payload.cart || payload);
    if (!data) return [];
    return cartProductIds(data.products || data.items || (data.cart && (data.cart.items || data.cart.products)) || []);
  }

  function trackCheckout(productIds) {
    var meta = {};
    if (productIds && productIds.length) meta.product_ids = productIds;
    trackEvent('checkout_reached', meta);
    if ((!productIds || !productIds.length) && platform !== 'zid') {
      readSallaCart(function (ids) {
        if (ids.length) trackEvent('checkout_reached', { product_ids: ids });
      });
    }
  }

  function readSallaCart(done) {
    try {
      var salla = window.salla;
      if (salla && salla.cart && typeof salla.cart.details === 'function') {
        Promise.resolve(salla.cart.details()).then(function (cart) {
          done(sallaCartProductIds(cart));
        }).catch(function () { done([]); });
        return;
      }
    } catch (e) {}
    done([]);
  }

  function trackCurrentPage() {
    if (location.href === lastTrackedUrl) return;
    lastTrackedUrl = location.href;
    refreshCustomerId();
    resetPageEvents();
    startLcpObserver();
    schedulePageView();

    trackZidProductPage();
    if (platform === 'zid' && !zidProductId()) setTimeout(trackZidProductPage, 600);
    trackSallaProductPage();
    if (platform !== 'zid' && !sallaProductId()) setTimeout(trackSallaProductPage, 600);
    if (isCheckoutPage()) trackCheckout();
    if (isThankYouPage()) {
      var orderId = extractOrderId();
      var purchaseMeta = { salla_order_id: orderId, order_id: orderId, url: location.href };
      if (orderId && /[A-Za-z]/.test(orderId)) purchaseMeta.order_code = orderId;
      trackEvent('purchase', purchaseMeta);
    }
  }

  function hookSpaNavigation() {
    var pushState = history.pushState;
    var replaceState = history.replaceState;

    history.pushState = function () {
      pushState.apply(history, arguments);
      trackCurrentPage();
    };

    history.replaceState = function () {
      replaceState.apply(history, arguments);
      trackCurrentPage();
    };

    window.addEventListener('popstate', trackCurrentPage);

    setInterval(function () {
      if (location.href !== lastTrackedUrl) {
        trackCurrentPage();
      }
    }, 1000);
  }

  function zidDetail(type, detail) {
    detail = detail || {};
    if (type === 'productView' || type === 'product_view') {
      var viewed = detail.productViewd || detail.product || detail;
      if (viewed && viewed.id) {
        trackEvent('product_view', { product_id: String(viewed.id), name: viewed.name || null });
      }
      return;
    }
    if (type === 'addToCart' || type === 'add_to_cart') {
      var cart = detail.productCart || detail.product || detail;
      if (cart && cart.id) trackEvent('add_to_cart', { product_id: String(cart.id) });
      return;
    }
    if (type === 'startCheckout' || type === 'start_checkout') {
      trackCheckout(zidCartProductIds(detail));
      return;
    }
    if (type === 'purchase') {
      var purchaseId = detail.id || detail.order_id || detail.code || extractOrderId();
      var meta = {
        order_id: purchaseId ? String(purchaseId) : null,
        order_code: detail.code ? String(detail.code) : (purchaseId && /[A-Za-z]/.test(String(purchaseId)) ? String(purchaseId) : null),
        url: location.href,
      };
      trackEvent('purchase', meta);
    }
  }

  function bindZidStorefront() {
    var names = ['productView', 'addToCart', 'startCheckout', 'purchase'];
    names.forEach(function (name) {
      document.addEventListener(name, function (event) {
        zidDetail(name, event && event.detail);
      });
      window.addEventListener(name, function (event) {
        zidDetail(name, event && event.detail);
      });
    });

    var bus = window.zid && (window.zid.events || window.zid.analytics);
    if (bus && typeof bus.on === 'function') {
      names.forEach(function (name) {
        bus.on(name, function (payload) {
          zidDetail(name, payload);
        });
      });
    }
  }

  function init() {
    if (!storeId && platform !== 'zid') return;

    refreshCustomerId();
    trackCurrentPage();
    window.addEventListener('vitrin:auth:success', function () {
      refreshCustomerId();
    });

    window.addEventListener('scroll', onScroll, { passive: true });
    document.addEventListener('click', onClick, true);
    hookAddToCart();
    hookSpaNavigation();
    if (platform === 'zid') bindZidStorefront();
    else bindSallaStorefront();

    document.addEventListener('visibilitychange', function () {
      if (document.visibilityState === 'hidden') {
        if (flushPageView) flushPageView();
        send({ type: 'session_end' });
      } else {
        getOrCreateSessionId();
        refreshCustomerId();
        trackCurrentPage();
      }
    });

    window.addEventListener('beforeunload', function () {
      if (flushPageView) flushPageView();
      send({ type: 'session_end' });
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
