// assets/js/consent.js — Aviso de cookies y analítica (Google Analytics 4) SOLO con consentimiento.
//
// · La decisión se guarda en localStorage («cf-consent»: «granted» o «denied»). Sin decisión, se muestra el aviso.
// · gtag.js no se descarga hasta que la persona acepta: antes de eso no sale ninguna petición a Google ni se crea
//   ninguna cookie de analítica. Si retira el permiso, se desactiva, se borran las cookies _ga* y se deja de enviar.
// · Solo se envía la ruta de la página (en la aplicación, «/app/<módulo>»): nunca montos, nombres ni ids de usuario.
// · El ID de medición llega por <script id="cf-site-config" type="application/json"> (lo pone PHP desde .env).
(function () {
  'use strict';
  var KEY = 'cf-consent';
  var cfg = {};
  try { cfg = JSON.parse(document.getElementById('cf-site-config').textContent) || {}; } catch (e) {}
  var GA = /^G-[A-Z0-9]{6,12}$/.test(cfg.ga || '') ? cfg.ga : '';
  var banner = document.getElementById('cf-cookie-banner');

  function read() { try { return localStorage.getItem(KEY); } catch (e) { return null; } }
  function write(v) { try { localStorage.setItem(KEY, v); } catch (e) {} }

  function pagePath() {
    var m = document.body && document.body.getAttribute('data-cf-module');
    return m ? '/app/' + m : location.pathname;
  }

  function loadAnalytics() {
    if (!GA || window.__cfGaLoaded) { if (GA) window['ga-disable-' + GA] = false; return; }
    window.__cfGaLoaded = true;
    window['ga-disable-' + GA] = false;
    window.dataLayer = window.dataLayer || [];
    window.gtag = function () { window.dataLayer.push(arguments); };
    gtag('consent', 'default', { ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', analytics_storage: 'granted' });
    gtag('js', new Date());
    gtag('config', GA, { send_page_view: false, allow_google_signals: false, allow_ad_personalization_signals: false, anonymize_ip: true });
    gtag('event', 'page_view', { page_path: pagePath(), page_location: location.origin + pagePath(), page_title: document.title });
    var s = document.createElement('script');
    s.async = true;
    s.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(GA);
    document.head.appendChild(s);
  }

  function stopAnalytics() {
    if (GA) window['ga-disable-' + GA] = true;
    var host = location.hostname.split('.');
    var domains = ['', location.hostname];
    for (var i = 1; i < host.length - 1; i++) domains.push('.' + host.slice(i).join('.'));
    document.cookie.split(';').forEach(function (c) {
      var name = c.split('=')[0].trim();
      if (name !== '_ga' && name.indexOf('_ga_') !== 0 && name !== '_gid') return;
      domains.forEach(function (d) {
        document.cookie = name + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/' + (d ? '; domain=' + d : '');
      });
    });
  }

  function show() { if (banner) { banner.hidden = false; } }
  function hide() { if (banner) { banner.hidden = true; } }

  function decide(v) {
    write(v);
    if (v === 'granted') loadAnalytics(); else stopAnalytics();
    hide();
  }

  if (banner) {
    banner.addEventListener('click', function (ev) {
      var b = ev.target.closest('[data-cf-consent]');
      if (b) decide(b.getAttribute('data-cf-consent'));
    });
  }
  // Botón «Cookies» de los pies de página: reabre el aviso para cambiar la decisión
  document.addEventListener('click', function (ev) {
    if (ev.target.closest('[data-cf-cookie-prefs]')) { show(); var f = banner && banner.querySelector('button'); if (f) f.focus(); }
  });

  var saved = read();
  if (saved === 'granted') loadAnalytics();
  else if (saved !== 'denied') show();

  window.CFConsent = { get: read, open: show };
})();
