---
name: moex-search
description: "Обёртка над поиском сайта Мосбиржи (POST /Search.asmx/SearchAdvanced): новости, мероприятия, материалы, документы; результаты пишутся в SQLite-карту."
---

# moex-search

Страница `/ru/search.aspx` — JS-оболочка; клиент `/js/searchAdvanced.js` шлёт
`POST /Search.asmx/SearchAdvanced` с JSON `{request:[…], langId:1}`.
Элемент запроса: `{searchText, searchType: and|or|exact, searchCategory: 0,
searchCategoryName: null, dateFrom, dateTo, type, pageNum, pageSize}`.
Типы: **1=новости, 2=мероприятия, 3=материалы, 4=документы**.
Ответ: `{"d":[{Type, TotalPages, CurrentPage, Results:[{Reference, Text, Category, Date, BreadCrumb}]}]}`.

## Запуск

```bash
python3 skills/search/scripts/search.py --query "объем торгов акциями" --types 1,3,4
python3 skills/search/scripts/search.py --query "доля физических лиц" --types 1,3 --pages 2
```

Результаты: `search_results` (query, type, rank, url, title, category, date) +
`sitemap_pages` (source='search', discovered_via=query). TotalPages показывает
глубину выдачи — при необходимости листать `--pages`, но точечно.

## Границы

- Точечные запросы под вопрос исследования; массовое выкачивание поиска не делаем.
- searchText клиент приводит к нижнему регистру и чистит пунктуацию — повторяем.
- Нейропоиск (`web.moex.com/moex-web-neural-search`, finGpt) на проде ограничен
  тестовыми страницами (allowOnPages) и отдаёт 403 на GET — не используем.
- Даты в результатах — строки dd.mm.yyyy; нормализовать при сравнении.