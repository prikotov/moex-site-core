# AGENTS.md — для ИИ-агентов, разрабатывающих этот репозиторий

## Что это за проект

**moex-site-core** — agent-skill: карта сайта Мосбиржи (sitemap → SQLite-кэш)
и обёртка над поиском сайта (`POST /Search.asmx/SearchAdvanced`).
PHP 8.4+, ext-curl, pdo_sqlite, без composer. Рыночные данные — соседний репо
moex-core (ISS API), не здесь.

Документация по адресатам: `SKILL.md` — инструкции для агентов-пользователей,
`README.md` — для людей, этот файл — для разработки самого скилла.
Механика сайта и ловушки — `references/api.md` (только проверенные факты с датой).

Скилл устанавливается в рабочие проекты (симлинком или git-клоном). После
коммита синхронизируй установленные git-клоны (`git pull --ff-only`); симлинки
обновляются сами.

## Архитектура

```
MoexClient.php     — общий клиент: PDO-схема, fetch (gzip), robots, normUrl,
                     pageKind, upsertPage, postJson, argv
scripts/map.php    — импорт sitemap-индекса в карту; JSON-отчёт
scripts/search.php — поиск сайта; JSON-выдача; запись в карту и search_results
references/api.md  — механика: sitemap, поиск, robots, где искать аналитику
tests/run.php      — офлайн-тесты чистых функций и схемы; прод не трогают
data/moex_map.sqlite — кэш (в .gitignore, пересобирается map.php)
```

**Контракт вывода `map.php`** (stdout, машиночитаемый, не ломать):
`ok, sitemap_files[{url,name,n_urls,skipped}], locs_imported, pages_total, kinds`.

**Контракт вывода `search.php`**:
`ok, query, types, groups[{type,total_pages,results[{rank,url,title,category,date}]}], new_pages`.

Прогресс и предупреждения — в stderr. Код выхода 0/1.

## Правила разработки

- Только чтение сайта; точечные запросы; темп краулинга 0.7 с; robots соблюдать.
- Импорт и запись выдачи — в одной транзакции; поиск по `LOWER(url)` — через
  индекс `idx_pages_lower` (без него апсерты деградируют до полного скана).
- Секретов нет и быть не должно; карта и загрузки — в `.gitignore`.
- Новое поведение сайта фиксировать в `references/api.md` с датой проверки;
  отрицательные результаты — тоже.
- Офлайн-тесты (`php tests/run.php`) и `php -l` должны проходить до коммита;
  CI гоняет их на каждый push/PR.
