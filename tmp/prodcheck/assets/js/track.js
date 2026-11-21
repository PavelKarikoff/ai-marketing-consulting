// Яндекс Метрика: цели по ссылкам (централизованно, по href — страницы не размечаем руками).
// form_submit отправляется ТОЛЬКО из forms.js после подтверждённого успеха приёмника.
(function () {
  'use strict';

  var METRICA_ID = null;
  // Счётчик инжектится шаблоном с ID в атрибут data на body
  var body = document.body;
  if (body && body.dataset.metricaId) METRICA_ID = body.dataset.metricaId;

  function goal(name) {
    if (!METRICA_ID || typeof window.ym !== 'function') return;
    try { window.ym(Number(METRICA_ID), 'reachGoal', name); } catch (e) { /* no-op */ }
  }

  window.mapiGoal = goal; // для forms.js

  document.addEventListener('click', function (e) {
    var a = e.target.closest('a');
    if (!a) return;
    var href = a.getAttribute('href') || '';
    if (href.indexOf('/audit') === 0 || href === '/audit/') goal('audit_cta');
    else if (href.indexOf('/kontakty') === 0 || href === '/kontakty/') goal('contact_cta');
    else if (href.indexOf('mailto:') === 0) goal('email_click');
    else if (href.indexOf('t.me/') !== -1) goal('telegram_click');
  }, true);
})();
