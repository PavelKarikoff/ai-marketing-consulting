// Формы Web3Forms: валидация, honeypot, защита от двойной отправки,
// цель form_submit — ТОЛЬКО после подтверждённого успешного ответа.
(function () {
  'use strict';

  document.querySelectorAll('form[data-web3forms]').forEach(function (form) {
    var btn = form.querySelector('button[type="submit"]');
    var btnLabel = btn ? btn.textContent : '';
    var errBox = form.querySelector('.form-error');
    var okBox = form.querySelector('.form-success');

    function show(el) { if (el) el.hidden = false; }
    function hide(el) { if (el) el.hidden = true; }

    form.addEventListener('submit', function (e) {
      e.preventDefault();

      // honeypot: человек его видеть не может, бот может проставить
      var hp = form.querySelector('[name="botcheck"]');
      if (hp && hp.checked) return;

      // Валидация: заполняемость обязательных полей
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

      var keyInput = form.querySelector('[name="access_key"]');
      if (!keyInput || !keyInput.value) {
        if (errBox) errBox.textContent = 'Форма ещё не подключена: ключ отправки не настроен. Напишите напрямую — контакты выше.';
        show(errBox); hide(okBox);
        return;
      }

      // Защита от двойной отправки
      if (btn.disabled) return;
      btn.disabled = true;
      btn.textContent = 'Отправляем…';

      var payload = {};
      new FormData(form).forEach(function (v, k) { payload[k] = v; });

      fetch('https://api.web3forms.com/submit', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify(payload)
      })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          if (data && data.success) {
            form.querySelectorAll('.form-row').forEach(function (r) { r.hidden = true; });
            if (errBox) hide(errBox);
            if (okBox) show(okBox);
            btn.hidden = true;
            if (typeof window.mapiGoal === 'function') window.mapiGoal('form_submit');
          } else {
            fail('Не удалось отправить: ' + ((data && data.message) || 'ошибка сервиса') + '. Напишите напрямую — контакты выше.');
          }
        })
        .catch(function () {
          fail('Сеть недоступна или сервис не отвечает. Напишите напрямую — контакты выше.');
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
