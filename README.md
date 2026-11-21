# marketing-ai-pk-11ty

Исходники экспертного сайта **marketing-ai-pk.ru** (Eleventy → статика на Vercel).

## Команды

```bash
npm install     # один раз
npm run dev     # локальный dev-сервер (http://localhost:8080)
npm run build   # сборка в _site/
```

## Структура

- `src/_data/site.js` — карта сайта: навигация, услуги, контакты, CTA (одна точка правды)
- `src/_includes/layouts/base.njk` — общий шаблон: шапка с dropdown «Услуги ▼», футер
- `src/assets/` — стили (новые + `legacy/` из прежней версии), JS, фото
- `src/*.njk` — страницы: главная, 4 услуги, кейсы, обо мне, контакты
- `src/kejsy/*.md` — страницы кейсов (коллекция), сортировка по `order` во frontmatter

## Карта сайта (13 URL)

`/` · `/audit/` · `/strategiya/` · `/ai-transformatsiya/` · `/ai-resheniya/` ·
`/kejsy/` · `/kejsy/concordlife/` · `/kejsy/gk-proekt/` · `/kejsy/ai-sale/` ·
`/kejsy/offerdesk/` · `/kejsy/resumescore/` · `/obo-mne/` · `/kontakty/`

## Правило проекта

Старая версия сайта (`../site_example/variant-2/`) остаётся live. Production-деплой
этого проекта — только после согласования текстов, дизайна и тех-блока (этапы 2–5).
