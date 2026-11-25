---
name: moex-map
description: "Импорт sitemap Мосбиржи в SQLite-карту: материалы /a, новости /n, индексы, базовые ссылки; гигантские подкарты инструментов пропускаются по умолчанию."
---

# moex-map

`https://www.moex.com/sitemap.xml` — настоящий sitemap-индекс (XML, 15 подкарт,
часть gzip). Таблицы: `sitemap_pages` (url, title, section=подкарта,
page_kind: material/news/index/page, source, first/last_seen), `sitemap_files`,
`fetch_log`, `meta`.

## Запуск

```bash
python3 skills/map/scripts/map.py                 # без карточек инструментов и emidocs
python3 skills/map/scripts/map.py --include-all   # включая marketdatainstrument_* и emidocs
```

## Запросы

```sql
SELECT page_kind, COUNT(*) FROM sitemap_pages GROUP BY page_kind;
SELECT url FROM sitemap_pages WHERE page_kind='material' AND url LIKE '%a17%';
SELECT url, title FROM sitemap_pages WHERE source='search' AND title LIKE '%объем%';
```

## Границы

- Заголовков в sitemap нет: title заполняется поиском (moex-search) или при
  чтении страницы; пустой title — не «страницы нет».
- robots.txt: Disallow `*-csv.aspx*`, `*-exp.aspx*`, `/export/*`, формы,
  отдельные `/nXXXX` — краулер (если появится) эти пути не ходит.
- Темп: последовательные запросы, без параллелизма; лимиты не снимать без решения владельца.