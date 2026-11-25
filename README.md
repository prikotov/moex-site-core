# MOEX Site Core

> Карта сайта и поиск Мосбиржи (moex.com) для AI-агентов: SQLite-кэш + обёртка
> над поиском. Структура — как `cbr-core` / `google-analytics-core`: общий
> клиент в корне, саб-скиллы внутри репо в `skills/<name>/{SKILL.md,scripts/}`.

Рыночные данные (свечи, спецификации, итоги торгов, индексы) — в соседнем репо
**moex-core** (ISS API). Здесь — поиск и каталогизация новостей, материалов
(`/aNNNN`) и документов сайта.

## Skills

| Skill | Содержание |
|-------|------------|
| [skills/map](skills/map/SKILL.md) | Импорт sitemap-индекса (15 подкарт) в SQLite-карту |
| [skills/search](skills/search/SKILL.md) | POST /Search.asmx/SearchAdvanced: новости/мероприятия/материалы/документы |

## Установка

```bash
git clone https://github.com/prikotov/moex-site-core.git .agents/skills/moex-site-core
# или симлинк на клон:
ln -s /home/dp/MyProjects/moex-site-core .agents/skills/moex-site-core
```

Python 3.10+, только stdlib.

## Быстрый старт

```bash
python3 skills/map/scripts/map.py
python3 skills/search/scripts/search.py --query "объем торгов акциями" --types 1,3,4
python3 skills/search/scripts/search.py --query "доля физических лиц объем торгов" --types 1,3
```

## Правила

- Только чтение; точечные поисковые запросы, без массового выкачивания.
- robots.txt соблюдается; гигантские подкарты инструментов — только по `--include-all`.
- Кэш и загрузки — в `.gitignore`; карта пересобирается скриптом.