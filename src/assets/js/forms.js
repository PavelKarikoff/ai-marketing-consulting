// Формы: отправка на собственный приёмник на хостинге в РФ (Timeweb, pavelkarikoff.ru).
// Endpoint задаётся на сборке в FORM_RECEIVER_URL. Валидация, honeypot,
// защита от двойной отправки; цель form_submit — только после подтверждённого success.
(function () {
  'use strict';

  document.querySelectorAll('form[data-web3forms]').forEach(function (form) {
    var btn = form.querySelector('button[type="submit"]');
    var btnLabel = btn ? btn.textContent : '';
    var errBox = form.querySelector('.form-error');
    var okBox = form.querySelector('.form-success');
    var endpoint = form.dataset.endpoint || '';

    function show(el) { if (el) el.hidden = false; }
    function hide(el) { if (el) el.hidden = true; }

    form.addEventListener('submit', function (e) {
      e.preventDefault();

      // honeypot: человек его не видит, бот может проставить
      var hp = form.querySelector('[name="botcheck"]');
      if (hp && hp.checked) return;

      // Валидация обязательных полей
      var valid = true;
      form.querySelectorAll('[required]').forEach(function (f) {
        var bad = f.type === 'checkbox' ? !f.checked : !String(f.value).trim();
        f.setAttribute('aria-invalid', bad ? 'true' : 'false');
        if (bad) valid = false;
      });
      if (!valid) {
        if (errBox) errBox.textContent = 'Заполните обязательные поля — они отмечены ниже.';
        show(errBox); hide(okBox);
        return;
      }

      if (!endpoint) {
        if (errBox) errBox.textContent = 'Форма ещё не подключена: приёмник не настроен. Напишите напрямую — контакты выше.';
        show(errBox); hide(okBox);
        return;
      }

      // Защита от двойной отправки
      if (btn.disabled) return;
      btn.disabled = true;
      btn.textContent = 'Отправляем…';

      var fd = new FormData(form);

      fetch(endpoint, { method: 'POST', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          if (data && data.success) {
            form.querySelectorAll('.form-row').forEach(function (r) { r.hidden = true; });
            if (errBox) hide(errBox);
            if (okBox) show(okBox);
            btn.hidden = true;
            if (typeof window.mapiGoal === 'function') window.mapiGoal('form_submit');
          } else {
            fail((data && data.message) || 'Не удалось отправить обращение.');
          }
        })
        .catch(function () {
          fail('Сеть недоступна или приёмник не отвечает. Напишите напрямую — контакты выше.');
        });

      function fail(msg) {
        btn.disabled = false;
        btn.textContent = btnLabel;
        if (errBox) errBox.textContent = msg;
        show(errBox); hide(okBox);
      }
    });
  });
})();
