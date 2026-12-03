# Marketing AI — Expert Consulting Website

AI-assisted development case study | Eleventy | Vercel

## Live project

**https://www.marketing-ai-pk.ru/**

## Overview

A production website for an independent marketing and AI consulting practice
(strategy, sales, and AI implementation for mid-sized companies). The site
presents services, case studies, and practical articles, and captures inbound
consulting requests through a contact form with full server-side handling.

The business brief: replace a legacy website with a maintainable static
site that works as a single source of truth for services and cases, converts
visitors into qualified requests, collects consent-compliant leads, and tracks
conversion events for analytics.

The project was built as a close human + AI collaboration: the human defined
the business goals, information architecture, and every text, and reviewed and
approved all releases; the AI-assisted workflow handled implementation —
templates, styling, JavaScript, build configuration, form handling, and
release verification.

## Project scope

Implemented and running in production:

- Multi-page expert website (16 public pages and one domain
  verification file): main page, 4 service pages
  (including the flagship audit offering), 5 case-study pages, blog with
  an article index and a long-form post, about and contact pages, and a
  privacy policy page. Five case-study pages are live in production with
  editorial draft status.
- Responsive interface with a shared design system (layout, header
  navigation with a services dropdown, card grids, pill lists).
- Blog with structured data: `schema.org/Article` microdata and JSON-LD
  metadata.
- Contact forms with client-side validation, honeypot protection, and
  consent handling.
- Custom PHP form endpoint hosted separately from the static site:
  server-side validation, spam protection, request throttling, and dual
  delivery of each request (persistent record + email notification).
- Analytics: Yandex Metrica loaded only in production. CTA and
  contact-link clicks are tracked; the form submission goal fires only
  after a confirmed successful submission.
- SEO: generated `sitemap.xml`, environment-aware `robots.txt`
  (open in production, closed on previews), canonical URLs, per-page
  meta descriptions, `schema.org` structured data, and a domain
  verification file.
- Deployment split: `production` branch builds the production site;
  other branches get preview deployments that are excluded from
  indexing and from analytics.

## Technology stack

| Layer | Technology |
|---|---|
| Site generation | Eleventy (11ty) 3, Nunjucks templates |
| Frontend | Vanilla HTML/CSS/JavaScript, self-hosted variable font (Inter) |
| Backend | PHP (form receiver: validation, consent, records persistence, email notification) |
| Deployment | Vercel (static hosting, branch-based production/preview) |
| Analytics | Yandex Metrica with conversion goals |
| AI-assisted development | Claude Code (Claude in the terminal) |

## Architecture

```mermaid
flowchart LR
  A[src: Nunjucks templates,<br/>JS, CSS, content] --> B[Eleventy build<br/>npm run build]
  B --> C[_site static output]
  C --> D[Vercel<br/>production branch]
  C --> E[Vercel<br/>preview branches]
  D --> F[Marketing AI website]
  F --> G[Lead form POST]
  G --> H[PHP receiver endpoint<br/>validation + honeypot + rate limit]
  H --> I[Persistent record<br/>+ email notification]
  H -- "success response" --> J[Browser fires<br/>Yandex Metrica goal]
```

Environment variables (set at build time, never committed):
`YANDEX_METRICA_ID`, `FORM_RECEIVER_URL`.

## Key implementation aspects

- **Single source of truth**: all navigation, service descriptions, and
  contact entries are defined once in `src/_data/site.js` and rendered by
  every page.
- **Environment-aware output**: the same template generates an open
  `robots.txt` with a sitemap link in production and a fully closed one on
  preview builds; analytics and lead endpoints are wired accordingly.
- **Secrets at build time**: sensitive values (analytics ID, receiver URL)
  are injected through environment variables during the build and are
  never stored in the repository.
- **Form handling**: client-side validation, double-submit protection,
  and a hidden honeypot field; the receiver rejects unsafe input,
  enforces a strict request-body limit, throttles requests, and
  acknowledges a single explicit consent per request.
- **Conversion tracking done right**: the `form_submit` goal is sent only
  after the receiver confirms a successful submission — not on clicks.
- **Privacy compliance**: a separate explicit consent block (Russian
  law 152-FZ, Article 9) is required for submission; the consent version
  is recorded with each request.

## AI-assisted workflow

Human (business owner):

- Defined the business requirements, target audience, and success criteria.
- Designed the site structure, service taxonomy, and information architecture.
- Wrote and edited all content: service descriptions, case studies, blog
  posts, legal pages.
- Set acceptance criteria for each release, reviewed and approved every
  change before production.

AI-assisted (Claude Code):

- Implemented templates, page layouts, styles, and JavaScript from the
  approved specification.
- Built and maintained the form handler and its security hardening
  through iterative review rounds.
- Ran builds, verified output, diagnosed and fixed errors, and performed
  pre-release checks (diff review, responsive measurements, production
  smoke checks).

The AI acted under human direction at every step; design, positioning,
and editorial decisions were made by the human.

## Run locally

```bash
npm install
npm run dev     # dev server at http://localhost:8080
npm run build   # build to _site/
```

For a fully functional build, create a local `.env` (git-ignored) with:

```
YANDEX_METRICA_ID=<metrica counter id>
FORM_RECEIVER_URL=<form endpoint url>
```

Without them the site still builds and renders; analytics and the live
form endpoint are wired only when these values are present.

## Repository structure

```
src/
  _data/site.js          # site map: navigation, services, contacts (single source)
  _includes/             # base layout, blog layout, lead form partial
  assets/                # styles, JavaScript, images, fonts
  *.njk                  # pages: home, services, cases, blog, contacts, policy
  kejsy/                 # case-study pages (collection)
  blog/                  # blog index and posts
  robots.njk, sitemap.njk
eleventy.config.js       # build config + build-time env wiring
deploy/
  leads-receiver.php     # server-side form receiver
vercel.json              # build command and output directory
```

## License and attribution

The source code in this repository is licensed under the [MIT License](LICENSE).

The MIT license covers code only. It does **not** cover: the "Marketing AI" /
Pavel Karikoff name and brand, editorial texts (service pages, case studies,
blog articles, legal pages), images, logos, and identity assets. All rights
to those materials remain with their respective owners. Case studies reference
real client work. Client and company names are trademarks or property of their
respective owners.

## Project status

In production at https://www.marketing-ai-pk.ru/ — built and maintained
as a live commercial website, not a demo.
