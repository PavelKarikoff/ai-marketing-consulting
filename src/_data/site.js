// Единый источник данных для навигации, контактов и CTA.
// Правки меню/услуг делаются ТОЛЬКО здесь.
export default {
  url: "https://www.marketing-ai-pk.ru",

  contacts: {
    email: "pkarikov@yandex.ru",
    telegramLabel: "Telegram-бот AIPavel64_bot",
    telegram: "https://t.me/AIPavel64_bot",
  },

  // Четыре направления услуг + флагманский продукт первым
  services: [
    {
      url: "/audit/",
      title: "AI Marketing & Sales Audit",
      desc: "Флагманский аудит маркетинга, продаж и AI. 10 рабочих дней, 8 содержательных результатов, 90-дневная дорожная карта.",
      flagship: true,
    },
    {
      url: "/strategiya/",
      title: "Стратегический маркетинг",
      desc: "Стратегия, позиционирование, продуктовая архитектура, каналы, аналитика, внешнее стратегическое управление.",
    },
    {
      url: "/ai-transformatsiya/",
      title: "AI-трансформация бизнеса",
      desc: "Диагностика процессов, точки автоматизации, AI-стратегия, внедрение в маркетинг, продажи и операционку.",
    },
    {
      url: "/ai-resheniya/",
      title: "Разработка и внедрение AI-решений",
      desc: "AI-ассистенты, агенты, RAG-системы, чат-боты, интеграции и автоматизация под конкретные бизнес-задачи.",
    },
  ],

  // Основные CTA на всём сайте
  cta: {
    primary: { label: "Заказать AI Marketing & Sales Audit", url: "/audit/" },
    secondary: { label: "Обсудить задачу", url: "/kontakty/" },
  },
};
