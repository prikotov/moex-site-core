# AGENTS.md — разработка moex-site-core

## Что это за проект

**moex-site-core** — навык для ИИ-агентов: живой поиск сайта Мосбиржи, общая
SQLite-карта sitemap и read-only SQL к ней. PHP 8.4+, ext-curl, pdo_sqlite,
mbstring, без composer. Рыночные данные относятся к `moex-core` и MOEX ISS.

Адресаты документации:

- `SKILL.md` — агенты, которые применяют навык.
- `README.md` — установка и назначение для человека и агента.
- `AGENTS.md` — разработчики навыка.
- `references/` — проверенная механика сайта и схема данных.
- `CHANGELOG.md` — проблемы, решения, версии и hash.

## Архитектура

```
shared/MoexClient.php  — baseUrl, HTTP, gzip, robots, схема, апсерты,
                         connectReadonly, argv, optInt, emit/fail
scripts/map.php        — sitemap-индекс → SQLite; пропуск giant-подкарт
scripts/search.php     — живой Search.asmx → JSON + история в SQLite
scripts/query.php      — один read-only SELECT/WITH → JSON
scripts/freefloat.php  — free-float: api (JSON site-free-floats) / index (GIF→OCR) / both
scripts/ocr_ff.py      — OCR колонки FFi (Pillow + tesseract) → JSON
shared/FreeFloatCalc.php — ff_compute: чистый расчёт sum(cap×FF), офлайн-тест
references/api.md      — endpoint, robots, наблюдения о сайте
references/map.md      — таблицы и поля карты
references/freefloat.md — методика free-float: три величины, периметры, OCR
tests/fixtures/        — localhost sitemap, gzip и Search.asmx
tests/run.php          — запуск всех зеркальных наборов
data/moex_map.sqlite   — общий версионируемый снимок
data/downloads/        — локальные загрузки, в .gitignore
```

Контракт `map.php`:
`ok, sitemap_files[{url,name,n_urls,skipped}], locs_imported, pages_total, kinds`.

Контракт `search.php`:
`ok, query, types, groups[{type,current_page,total_pages,results[{rank,url,title,category,date}]}], new_pages`.

Контракт `query.php`:
`ok, db, n, columns, rows, truncated, limit`.

Ошибки: `ok=false, error` в stdout JSON, причина в stderr, код 1.
Успех: JSON в stdout, прогресс в stderr, код 0.

## Правила разработки

- Сайт только читаем. Поиск точечный; `/Search.asmx` массово не обходим.
- Соблюдай robots.txt и паузу 0,7 с между подкартами. `--include-all` — только
  для явной задачи по гигантским подкартам.
- Импорт и запись выдачи выполняй в транзакции. При исключении откатывай её.
- Сохраняй индекс `idx_pages_lower`: без него апсерты деградируют до полного скана.
- Не принимай HTTP 200 с битым JSON за успех. Невалидные типы и страницы отклоняй
  до сетевого запроса.
- `query.php` не должен создавать базу или выполнять пишущий SQL, включая `WITH … DELETE`.
- `data/moex_map.sqlite` коммитим как общий снимок. Обновляй его отдельным
  намеренным действием, проверяй состав и не записывай туда секреты.
  `data/downloads/` не коммитим.
- Факты о сайте и отрицательные результаты фиксируй в `references/` с датой.
  Тестовые запросы владельца и личные пути в документацию не переноси.
- На каждый скрипт — зеркальный тест в `tests/scripts/`; на shared — в
  `tests/shared/`. Внешний сайт в тестах запрещён: только localhost-фикстуры.
- Перед PR: `php -l` для всех PHP и `php tests/run.php`. CI повторяет проверки
  на PHP 8.4.
- Прямые коммиты в `main` запрещены: ветка → PR. После изменения обнови
  `version`, `updated`, CHANGELOG и hash через `skill-creator/scripts/hash.php --write`.
- После мержа синхронизируй установленные git-клоны. Симлинки обновляются сами.
