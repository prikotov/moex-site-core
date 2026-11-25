#!/usr/bin/env python3
"""moex-search: обёртка над поиском сайта Мосбиржи.

Клиент поиска (js/searchAdvanced.js) шлёт POST /Search.asmx/SearchAdvanced:
  {"request":[{searchText, searchType: and|or|exact, searchCategory: 0,
               searchCategoryName: null, dateFrom, dateTo, type, pageNum, pageSize}],
   "langId": 1}
Типы: 1=новости, 2=мероприятия, 3=материалы, 4=документы.
Ответ: {"d":[{Type, TotalPages, CurrentPage, Results:[{Reference, Text, Category, Date}]}]}.

  python3 skills/search/scripts/search.py --query "объем торгов акциями" [--types 1,3,4] [--pages 1] [--page-size 10]

Результаты пишутся в карту (sitemap_pages, source='search') и search_results.
Точечные запросы; массовый выкачивание поиска не делаем (вежливость, robots).
"""
import argparse
import json
import os
import sys
import urllib.request

sys.path.insert(0, os.path.dirname(os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))))
import moex_client as M  # noqa: E402


def search(con, query, types, pages, page_size):
    req = []
    for t in types:
        for p in range(pages):
            req.append({'searchText': query.lower(), 'searchType': 'and', 'searchCategory': 0,
                        'searchCategoryName': None, 'dateFrom': None, 'dateTo': None,
                        'type': str(t), 'pageNum': p, 'pageSize': page_size})
    payload = json.dumps({'request': req, 'langId': 1}).encode('utf-8')
    r = urllib.request.Request(M.HOST + '/Search.asmx/SearchAdvanced', data=payload,
                               headers={'User-Agent': M.UA, 'Content-Type': 'application/json; charset=utf-8'})
    try:
        with urllib.request.urlopen(r, timeout=60) as resp:
            body, code = resp.read().decode('utf-8', 'replace'), resp.status
    except urllib.error.HTTPError as e:
        body, code = e.read().decode('utf-8', 'replace'), e.code
    M.log(con, M.HOST + '/Search.asmx/SearchAdvanced', code, len(body), 'search: ' + query)
    if code != 200:
        print('search failed', code, body[:200])
        return
    groups = json.loads(body).get('d', [])
    n_new = 0
    for g in groups:
        t = g.get('Type')
        print(f"type {t}: TotalPages={g.get('TotalPages')} results={len(g.get('Results') or [])}")
        for i, res in enumerate(g.get('Results') or []):
            url = M.norm_url(res['Reference'])
            con.execute('INSERT INTO search_results(ts,query,type,rank,url,title,category,date) VALUES(?,?,?,?,?,?,?,?)',
                        (M.now(), query, t, i, url, res.get('Text'), res.get('Category'), res.get('Date')))
            if M.upsert_page(con, url, res.get('Text'), 'search', 'search', query):
                n_new += 1
            print(f"  {res.get('Date')} | {res.get('Text','')[:80]} | {url}")
    print(f'search "{query}": {n_new} new pages in map')
    return n_new


def main():
    ap = argparse.ArgumentParser(description=__doc__)
    ap.add_argument('--db', default=M.DB_DEFAULT)
    ap.add_argument('--query', required=True)
    ap.add_argument('--types', default='1,3,4')
    ap.add_argument('--pages', type=int, default=1)
    ap.add_argument('--page-size', type=int, default=10)
    args = ap.parse_args()
    con = M.connect(args.db)
    search(con, args.query, [int(t) for t in args.types.split(',')], args.pages, args.page_size)
    con.commit()
    con.close()


if __name__ == '__main__':
    main()