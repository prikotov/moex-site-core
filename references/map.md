# SQLite-карта сайта Мосбиржи

`data/moex_map.sqlite` — общий снимок, включённый в репозиторий. Он не заменяет
живой поиск и не является полной копией содержимого сайта. Карта хранит URL,
метаданные выдачи и историю импорта.

## Чтение

Из каталога навыка:

```bash
php scripts/query.php --sql "SELECT key,value FROM meta"
php scripts/query.php --sql "SELECT page_kind,COUNT(*) AS n FROM sitemap_pages GROUP BY page_kind"
php scripts/query.php --sql "SELECT url,title,last_seen FROM sitemap_pages WHERE title LIKE '%итоги торгов%'" --limit 20
```

`query.php` открывает существующий файл в режиме read-only. Разрешён один
`SELECT` или читающий `WITH`. Пишущие операторы, `PRAGMA`, `ATTACH` и несколько
операторов запрещены.

## Таблицы

| Таблица | Назначение | Основные поля |
|---|---|---|
| `meta` | Состояние карты | `key`, `value`; `last_update` — последний импорт sitemap |
| `sitemap_pages` | Уникальные URL | `url`, `title`, `section`, `page_kind`, `source`, `discovered_via`, `first_seen`, `last_seen` |
| `sitemap_files` | Состояние подкарт | `url`, `n_urls`, `fetched_at`, `skipped` |
| `search_results` | История выдач | `ts`, `query`, `type`, `rank`, `url`, `title`, `category`, `date` |
| `fetch_log` | Журнал HTTP | `ts`, `url`, `status`, `bytes`, `note` |
| `materials` | Совместимость со старой схемой | `url`, `kind`, `title`, `found_on`, `first_seen`, `last_seen` |

`page_kind`: `material` для `/aNNNN`, `news` для `/nNNNNN`, `index` для
путей с `/index/`, `page` для остальных.

`source` показывает первый способ записи: `sitemap` или `search`.
`discovered_via` сохраняет первую подкарту или поисковую фразу, если она была.
Повторный импорт обновляет `last_seen`, но не создаёт дубликат URL. При обновлении
старые варианты с `&amp;` сливаются в канонический URL с `&`; известный заголовок
сохраняется.

## Обновление

```bash
php scripts/map.php
php scripts/map.php --db /tmp/moex-copy.sqlite
```

По умолчанию пропускаются `sitemap_marketdatainstrument_*` и `sitemap_emidocs`.
Их статус виден в `sitemap_files.skipped`. HTTP-ошибка отдельной подкарты также
сохраняется там и не выдаётся за успешный импорт этой подкарты.

Для разработчика: после намеренного обновления общей карты проверь число строк,
состав `kinds`, отсутствие секретов и включи SQLite в тот же PR, который описывает
обновление. Обычные тесты используют только временные базы в `/tmp`.
