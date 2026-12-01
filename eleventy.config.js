import "dotenv/config";

export default function (eleventyConfig) {
  // Ассеты копируются как есть (css/js/фото/шрифты)
  eleventyConfig.addPassthroughCopy({ "src/assets": "assets" });

  // --- Секреты и флаги окружения (читаются на СБОРКЕ из .env, не попадают в git) ---
  eleventyConfig.addGlobalData("web3formsKey", () => process.env.WEB3FORMS_ACCESS_KEY || "");
  eleventyConfig.addGlobalData("metricaId", () => process.env.YANDEX_METRICA_ID || "");
  eleventyConfig.addGlobalData("buildDate", () => new Date().toISOString().slice(0, 10));
  eleventyConfig.addGlobalData("receiverUrl", () => process.env.FORM_RECEIVER_URL || "");

  // VERCEL_ENV задаёт Vercel: "production" | "preview" | undefined (локальная сборка)
  eleventyConfig.addGlobalData("isProd", () => process.env.VERCEL_ENV === "production");

  // Человекочитаемая дата публикаций блога (frontmatter `date`)
  eleventyConfig.addFilter("dateRu", (date) => {
    const d = date instanceof Date ? date : new Date(date);
    const months = ["января","февраля","марта","апреля","мая","июня",
      "июля","августа","сентября","октября","ноября","декабря"];
    return `${d.getUTCDate()} ${months[d.getUTCMonth()]} ${d.getUTCFullYear()}`;
  });

  return {
    dir: {
      input: "src",
      includes: "_includes",
      output: "_site",
    },
    markdownTemplateEngine: "njk",
    htmlTemplateEngine: "njk",
  };
}
