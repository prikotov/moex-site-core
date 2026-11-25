---
name: moex-site-core
description: "Сайт Мосбиржи (moex.com): SQLite-карта sitemap как кэш и обёртка над поиском сайта (Search.asmx/SearchAdvanced). Применяй для поиска новостей, материалов и документов биржи по темам (объёмы торгов, доля физлиц, итоги торгов); рыночные данные (свечи/спецификации) — в moex-core (ISS)."
license: MIT
---

# MOEX Site Core

Общий клиент `moex_client.py` (stdlib) и саб-скиллы **внутри репо** в `skills/`.
Карта-кэш: `data/moex_map.sqlite`. Структура — как cbr-core / google-analytics-core.

## Доступные skills

### moex-map — `skills/map/scripts/map.py`
Импорт sitemap: индекс из 15 подкарт; baselinks (396), staticmaterial
(2716 `/aNNNN`-страниц материалов), newsevent (`/nNNNNN` новости + архивы),
index (2506), marketdata. Гигантские marketdatainstrument_* (карточки
инструментов) и emidocs (документы эмитентов) по умолчанию пропускаются
(`--include-all` включает).

### moex-search — `skills/search/scripts/search.py`
Обёртка над поиском сайта: `POST /Search.asmx/SearchAdvanced`
(тип 1=новости, 2=мероприятия, 3=материалы, 4=документы; searchType and/or/exact;
pageNum/pageSize). Результаты → карта + `search_results` (дата, категория, ранг).

## Общие параметры

```bash
python3 skills/map/scripts/map.py
python3 skills/search/scripts/search.py --query "объем торгов акциями" --types 1,3,4
```

Подробности и механика — `references/api.md`. Рыночные данные — соседний репо
`moex-core` (ISS API, `vendor/bin/moex` в TInvestSkills).

> **Важно:** sitemap даёт URL без заголовков; заголовки и даты приходят из
> поиска или со страниц. Кэш не истина: `last_seen` старее месяца — перепроверить.
> Отрицательные результаты датировать.