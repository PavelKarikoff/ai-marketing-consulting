/**
 * Павел Кариков — сайт-визитка (variant-2)
 * Vanilla JavaScript.
 * Функционал: мобильное меню, якорная навигация,
 * маска телефона, валидация формы, аккордеон FAQ,
 * лёгкий parallax для фото в hero.
 */

(function () {
  'use strict';

  // ==================== DOM-элементы ====================
  const burger = document.querySelector('.burger');
  const sidebar = document.querySelector('.sidebar');
  const navLinks = document.querySelectorAll('.nav-link');
  const sections = document.querySelectorAll('.section[id]');
  const leadForm = document.getElementById('lead-form');
  const phoneInput = document.getElementById('phone');
  const formStatus = document.getElementById('form-status');
  const submitBtn = document.getElementById('submit-btn');
  const accordionItems = document.querySelectorAll('.accordion-item');
  const heroPhoto = document.querySelector('.hero-photo');
  const consentCheckbox = document.getElementById('consent');

  // ==================== Мобильное меню ====================
  function toggleMenu(open) {
    const isOpen = open !== undefined ? open : !sidebar.classList.contains('is-open');
    sidebar.classList.toggle('is-open', isOpen);
    burger.setAttribute('aria-expanded', String(isOpen));
    document.body.style.overflow = isOpen ? 'hidden' : '';
  }

  function closeMenu() {
    toggleMenu(false);
  }

  if (burger && sidebar) {
    burger.addEventListener('click', () => toggleMenu());

    // Закрываем меню при клике по пункту навигации
    navLinks.forEach((link) => {
      link.addEventListener('click', () => {
        if (window.innerWidth <= 767) {
          closeMenu();
        }
      });
    });

    // Закрываем меню при клике вне его на мобильных
    document.addEventListener('click', (event) => {
      const isMobile = window.innerWidth <= 767;
      if (!isMobile) return;

      const clickedInsideSidebar = sidebar.contains(event.target);
      const clickedBurger = burger.contains(event.target);
      if (!clickedInsideSidebar && !clickedBurger && sidebar.classList.contains('is-open')) {
        closeMenu();
      }
    });

    // Закрываем меню при ресайзе на десктоп
    window.addEventListener('resize', () => {
      if (window.innerWidth > 767 && sidebar.classList.contains('is-open')) {
        closeMenu();
      }
    });
  }

  // ==================== Активный пункт навигации ====================
  function setActiveNav() {
    const scrollPos = window.scrollY + 120;

    let activeId = '';
    sections.forEach((section) => {
      const top = section.offsetTop;
      const height = section.offsetHeight;
      if (scrollPos >= top && scrollPos < top + height) {
        activeId = section.getAttribute('id');
      }
    });

    navLinks.forEach((link) => {
      const href = link.getAttribute('href').replace('#', '');
      link.classList.toggle('active', href === activeId);
    });
  }

  // Плавная прокрутка и обновление активного пункта
  document.querySelectorAll('a[href^="#"]').forEach((anchor) => {
    anchor.addEventListener('click', function (event) {
      const href = this.getAttribute('href');
      if (href === '#') return;

      const target = document.querySelector(href);
      if (target) {
        event.preventDefault();
        const offset = window.innerWidth <= 767 ? 80 : 40;
        const top = target.getBoundingClientRect().top + window.scrollY - offset;
        window.scrollTo({ top, behavior: 'smooth' });
      }
    });
  });

  window.addEventListener('scroll', setActiveNav, { passive: true });
  window.addEventListener('load', setActiveNav);

  // ==================== Аккордеон FAQ ====================
  // Нативный <details> уже работает, но JS добавляет:
  // 1) плавную анимацию высоты;
  // 2) автоматическое закрытие остальных пунктов.
  accordionItems.forEach((item) => {
    const summary = item.querySelector('.accordion-summary');
    if (!summary) return;

    summary.addEventListener('click', (event) => {
      event.preventDefault();
      const isOpen = item.open;

      // Закрываем остальные пункты
      accordionItems.forEach((other) => {
        if (other !== item && other.open) {
          closeAccordion(other);
        }
      });

      if (isOpen) {
        closeAccordion(item);
      } else {
        openAccordion(item);
      }
    });
  });

  function openAccordion(item) {
    item.open = true;
    const body = item.querySelector('.accordion-body');
    if (!body) return;
    body.style.maxHeight = '0';
    body.style.overflow = 'hidden';
    body.style.transition = 'max-height 0.3s ease';
    requestAnimationFrame(() => {
      body.style.maxHeight = body.scrollHeight + 'px';
    });
    setTimeout(() => {
      body.style.maxHeight = '';
      body.style.overflow = '';
      body.style.transition = '';
    }, 310);
  }

  function closeAccordion(item) {
    const body = item.querySelector('.accordion-body');
    if (!body) {
      item.open = false;
      return;
    }
    body.style.maxHeight = body.scrollHeight + 'px';
    body.style.overflow = 'hidden';
    body.style.transition = 'max-height 0.25s ease';
    requestAnimationFrame(() => {
      body.style.maxHeight = '0';
    });
    setTimeout(() => {
      item.open = false;
      body.style.maxHeight = '';
      body.style.overflow = '';
      body.style.transition = '';
    }, 260);
  }

  // ==================== Лёгкий parallax для фото в hero ====================
  // Фото слегка смещается при скролле, создавая ощущение глубины.
  // При уменьшенной анимации в ОС отключаем.
  function handleParallax() {
    if (!heroPhoto) return;
    const scrolled = window.scrollY;
    const rate = scrolled * 0.08;
    heroPhoto.style.transform = `scale(1.08) translateY(${rate}px)`;
  }

  const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (!prefersReducedMotion && heroPhoto) {
    window.addEventListener('scroll', handleParallax, { passive: true });
    window.addEventListener('load', handleParallax);
  }

  // ==================== Маска телефона +7 ====================
  if (phoneInput) {
    phoneInput.addEventListener('input', formatPhone);
    phoneInput.addEventListener('focus', formatPhone);
    phoneInput.addEventListener('keydown', handlePhoneKeydown);
  }

  function formatPhone(event) {
    const input = event.target;
    let value = input.value.replace(/\D/g, '');

    // Не даём удалить префикс +7 полностью
    if (value.length === 0) {
      value = '7';
    }

    // Если пользователь начал с 8, заменяем на 7
    if (value[0] === '8') {
      value = '7' + value.slice(1);
    }
    if (value[0] !== '7') {
      value = '7' + value;
    }

    // Ограничиваем до 11 цифр (Российский мобильный)
    value = value.slice(0, 11);

    let formatted = '+7';
    if (value.length > 1) formatted += ' (' + value.slice(1, 4);
    if (value.length >= 4) formatted += value.length > 4 ? ') ' + value.slice(4, 7) : ')';
    if (value.length >= 7) formatted += '-' + value.slice(7, 9);
    if (value.length >= 9) formatted += '-' + value.slice(9, 11);

    input.value = formatted;
    clearFieldError(input);
  }

  function handlePhoneKeydown(event) {
    // Запрещаем стирание префикса +7 клавишей Backspace/Delete
    const input = event.target;
    const selectionStart = input.selectionStart || 0;
    if ((event.key === 'Backspace' || event.key === 'Delete') && selectionStart <= 3) {
      event.preventDefault();
    }
  }

  // ==================== Валидация формы ====================
  const validators = {
    name: (value) => value.trim().length >= 2,
    phone: (value) => /^\+7 \(\d{3}\) \d{3}-\d{2}-\d{2}$/.test(value),
    email: (value) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value.trim()),
    service: (value) => value !== '' && value !== null,
  };

  function clearFieldError(field) {
    field.classList.remove('error');
    const errorEl = document.getElementById(field.id + '-error');
    if (errorEl) errorEl.classList.remove('visible');
  }

  function showFieldError(field) {
    field.classList.add('error');
    const errorEl = document.getElementById(field.id + '-error');
    if (errorEl) errorEl.classList.add('visible');
  }

  function validateForm() {
    let isValid = true;

    ['name', 'phone', 'email', 'service'].forEach((name) => {
      const field = leadForm.elements[name];
      const validate = validators[name];
      if (!validate(field.value)) {
        showFieldError(field);
        isValid = false;
      } else {
        clearFieldError(field);
      }
    });

    // Согласие с политикой обработки персональных данных
    if (consentCheckbox && !consentCheckbox.checked) {
      const consentError = document.getElementById('consent-error');
      if (consentError) consentError.classList.add('visible');
      isValid = false;
    } else if (consentCheckbox) {
      const consentError = document.getElementById('consent-error');
      if (consentError) consentError.classList.remove('visible');
    }

    return isValid;
  }

  // Снимаем ошибку при вводе
  ['name', 'phone', 'email', 'service'].forEach((name) => {
    const field = leadForm ? leadForm.elements[name] : null;
    if (field) {
      field.addEventListener('input', () => clearFieldError(field));
      field.addEventListener('change', () => clearFieldError(field));
    }
  });

  // Снимаем ошибку согласия при установке галочки
  if (consentCheckbox) {
    consentCheckbox.addEventListener('change', () => {
      const consentError = document.getElementById('consent-error');
      if (consentError && consentCheckbox.checked) {
        consentError.classList.remove('visible');
      }
    });
  }

  // ==================== Отправка формы ====================
  if (leadForm) {
    leadForm.addEventListener('submit', async function (event) {
      event.preventDefault();
      formStatus.className = 'form-status';
      formStatus.textContent = '';

      if (!validateForm()) {
        formStatus.classList.add('error');
        formStatus.textContent = 'Пожалуйста, заполните обязательные поля.';
        return;
      }

      submitBtn.disabled = true;
      submitBtn.textContent = 'Отправка...';

      try {
        // Отправка через Web3Forms (без бэкенда): сервис принимает заявку
        // и пересылает её на pkarikov@yandex.ru. Ключ доступа лежит в
        // скрытом поле access_key в форме; секретов в коде нет.
        const formData = new FormData(leadForm);
        const response = await fetch('https://api.web3forms.com/submit', {
          method: 'POST',
          headers: { Accept: 'application/json' },
          body: formData,
        });

        const result = await response.json().catch(() => ({}));

        if (!response.ok || !result.success) {
          const msg = result && result.error
            ? result.error
            : 'Что-то пошло не так. Попробуйте ещё раз или напишите напрямую в Telegram.';
          throw new Error(msg);
        }

        // Цель Яндекс.Метрики (если счётчик загрузился)
        if (typeof window.ym === 'function') {
          try { window.ym(111690223, 'reachGoal', 'lead_form'); } catch (_) {}
        }

        // Успех — уходим на страницу «Спасибо»
        leadForm.reset();
        window.location.href = 'thank-you.html';
      } catch (error) {
        formStatus.classList.add('error');
        formStatus.textContent = error.message
          || 'Что-то пошло не так. Попробуйте ещё раз или напишите напрямую в Telegram.';
        submitBtn.disabled = false;
        submitBtn.textContent = 'Отправить заявку';
      }
    });
  }
})();
