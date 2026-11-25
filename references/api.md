# Справка: сайт Мосбиржи (проверено 2026-11-25)

## Sitemap

- `https://www.moex.com/sitemap.xml` — 200, sitemap-индекс (XML), 15 подкарт:
  baselinks (396 URL, plain), staticmaterial (2716, `/aNNNN` — материалы/аналитика),
  newsevent (172 свежих `/nNNNNN`) + newsevent_previous_1/2 (архивы, gz),
  index (2506: `/ru/index/<TICKER>/{archive,constituents,technical,about}`),
  inavindex, marketdata, marketdatainstrument_1…6 (карточки инструментов, гигантские),
  emidocs (документы эмитентов), staticmaterial.gz.
- Подкарты gzip — распаковывать (клиент делает сам по расширению/заголовку).
- Заголовков и lastmod в podкартах нет (только loc) — title из поиска/страниц.

## Поиск сайта

- Страница `/ru/search.aspx?q=…` — JS-оболочка (Vue/React), результатов в HTML нет.
- Клиент: `/js/searchAdvanced.js`; endpoint **`POST /Search.asmx/SearchAdvanced`**,
  `Content-Type: application/json; charset=utf-8`, тело `{request:[…], langId:1}`.
- Элемент: `{searchText (lowercase, без пунктуации), searchType: and|or|exact,
  searchCategory: 0, searchCategoryName: null, dateFrom: null, dateTo: null,
  type: "1"|"2"|"3"|"4", pageNum: 0, pageSize: N}`.
- Типы: 1=новости, 2=мероприятия, 3=материалы, 4=документы.
- Ответ: `{"d":[{Type, TotalPages, CurrentPage, Results:[{Reference, Text, Category, Date, BreadCrumb}]}]}`.
  Date — dd.mm.yyyy; Reference — абсолютный URL страницы (/n…, /a…, /ru/…).
- Нейропоиск: конфиг home отдаёт `NEURAL_SEARCH_ENDPOINT=https://web.moex.com/moex-web-neural-search`
  (finGptSearch), но `allowOnPages` — тестовые страницы; GET базы = 403. Не используем.
- Прочие endpoint из конфига home: CMS graphql
  `https://web.moex.com/moex-web-cms-core/public/api/v1/graphql`,
  словари `https://apim.moex.com/moex-web/dictionaries` (не исследованы).

## robots.txt (User-agent: *)

Disallow: `*-csv.aspx*`, `*-exp.aspx*`, `/*?print=`, `/MoexForm/McxFormViewer.aspx`,
`/ScriptResource.axd`, `/WebResource.axd`, `/en/forms/`, `/en/member/`,
`/export/derivatives/`, `/export/global/`, `/export/xml/`, `/forum-2025`,
`/ru-1`, `/ru/forms/`, `/ru/markets/money/kbd.html`, `/ru/member/`,
`/static-content/disclaimers/`, отдельные `/n3849`, `/n9343`, `/n12215` и др.
Sitemap-директивы в robots нет, но sitemap.xml существует.

## Где искать аналитику по объёмам вторичного рынка

- Материалы `/aNNNN`: итоги торгов и архивы (например a1718 — месячные объёмы
  по сегментам, источник оборотов для отчётов ai-trading-sources).
- Новости `/nNNNNN`: месячные пресс-релизы «объём торгов …», «розничные
  инвесторы …» (n105753, n105673, n32140, n39552 — годовые/месячные доли физлиц).
- Поиск type=3/4 по темам «объем торгов», «доля физических лиц», «вторичный рынок».
- Рыночные цифры в машиночитаемом виде — ISS API (репо moex-core), не сайт.