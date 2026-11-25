#!/usr/bin/env python3
"""moex-map: импорт sitemap сайта Мосбиржи в SQLite-карту.

sitemap.xml — индекс из 15 подкарт (baselinks, staticmaterial=/a-страницы,
newsevent=/n-новости, index, marketdata, …). По умолчанию пропускаются
гигантские sitemap_marketdatainstrument_* (карточки инструментов) и
sitemap_emidocs (документы эмитентов): --include-all включает их.

  python3 skills/map/scripts/map.py [--include-all] [--db PATH]
"""
import argparse
import os
import re
import sys

sys.path.insert(0, os.path.dirname(os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))))
import moex_client as M  # noqa: E402


def main():
    ap = argparse.ArgumentParser(description=__doc__)
    ap.add_argument('--db', default=M.DB_DEFAULT)
    ap.add_argument('--include-all', action='store_true')
    args = ap.parse_args()
    con = M.connect(args.db)
    body, code = M.fetch(M.HOST + '/sitemap.xml')
    M.log(con, M.HOST + '/sitemap.xml', code, len(body))
    subs = re.findall(r'<loc>([^<]+)</loc>', body)
    total = 0
    for url in subs:
        name = os.path.basename(url)
        skip = None if args.include_all else next((s for s in M.SKIP_DEFAULT if name.startswith(s)), None)
        if skip:
            con.execute('INSERT OR REPLACE INTO sitemap_files VALUES(?,?,?,?)', (url, None, M.now(), 'skip: ' + skip))
            print('skip', name)
            continue
        sb, sc = M.fetch(url)
        M.log(con, url, sc, len(sb), 'sitemap')
        locs = re.findall(r'<loc>([^<]+)</loc>', sb)
        for loc in locs:
            M.upsert_page(con, M.norm_url(loc), None, name, 'sitemap', None)
        con.execute('INSERT OR REPLACE INTO sitemap_files VALUES(?,?,?,?)', (url, len(locs), M.now(), None))
        total += len(locs)
        print(name, len(locs))
    con.execute('INSERT OR REPLACE INTO meta VALUES(?,?)', ('last_update', M.now()))
    con.commit()
    print('sitemap_pages:', con.execute('SELECT COUNT(*) FROM sitemap_pages').fetchone()[0])
    for r in con.execute('SELECT page_kind, COUNT(*) FROM sitemap_pages GROUP BY page_kind'):
        print(' ', r)
    con.close()


if __name__ == '__main__':
    main()