"""Общий клиент и хелперы для саб-скиллов moex-site-core (сайт moex.com).

Только stdlib. Данные рынка (свечи, спецификации, итоги торгов) — в соседнем
репо moex-core (ISS API); здесь — карта сайта, поиск и материалы/новости.
"""
import datetime
import gzip
import io
import os
import re
import sqlite3
import urllib.request

ROOT = os.path.dirname(os.path.abspath(__file__))
DB_DEFAULT = os.path.join(ROOT, 'data', 'moex_map.sqlite')
UA = 'Mozilla/5.0 (research; moex-site-core)'
HOST = 'https://www.moex.com'

SCHEMA = """
CREATE TABLE IF NOT EXISTS meta(key TEXT PRIMARY KEY, value TEXT);
CREATE TABLE IF NOT EXISTS fetch_log(
  id INTEGER PRIMARY KEY, ts TEXT, url TEXT, status INTEGER, bytes INTEGER, note TEXT);
CREATE TABLE IF NOT EXISTS sitemap_pages(
  url TEXT PRIMARY KEY, title TEXT, section TEXT, page_kind TEXT,
  source TEXT DEFAULT 'sitemap', discovered_via TEXT, first_seen TEXT, last_seen TEXT);
CREATE TABLE IF NOT EXISTS sitemap_files(
  url TEXT PRIMARY KEY, n_urls INTEGER, fetched_at TEXT, skipped TEXT);
CREATE TABLE IF NOT EXISTS search_results(
  id INTEGER PRIMARY KEY, ts TEXT, query TEXT, type INTEGER, rank INTEGER,
  url TEXT, title TEXT, category TEXT, date TEXT);
CREATE TABLE IF NOT EXISTS materials(
  url TEXT PRIMARY KEY, kind TEXT, title TEXT, found_on TEXT, first_seen TEXT, last_seen TEXT);
"""

SKIP_DEFAULT = ('sitemap_marketdatainstrument_', 'sitemap_emidocs')


def now():
    return datetime.datetime.now().strftime('%Y-%m-%d %H:%M:%S')


def connect(db=None):
    path = db or DB_DEFAULT
    os.makedirs(os.path.dirname(path), exist_ok=True)
    con = sqlite3.connect(path)
    con.executescript(SCHEMA)
    return con


def fetch(url, timeout=60):
    req = urllib.request.Request(url, headers={'User-Agent': UA})
    try:
        with urllib.request.urlopen(req, timeout=timeout) as r:
            data = r.read()
            if url.endswith('.gz') or r.headers.get('Content-Encoding') == 'gzip':
                data = gzip.GzipFile(fileobj=io.BytesIO(data)).read()
            return data.decode('utf-8', 'replace'), r.status
    except urllib.error.HTTPError as e:
        return e.read().decode('utf-8', 'replace'), e.code
    except Exception as e:
        return str(e), 0


def log(con, url, status, nbytes, note=''):
    con.execute('INSERT INTO fetch_log(ts,url,status,bytes,note) VALUES(?,?,?,?,?)',
                (now(), url, status, nbytes, note))


def robots_disallows():
    body, code = fetch(HOST + '/robots.txt')
    rules = []
    if code == 200:
        ua = None
        for line in body.splitlines():
            line = line.strip()
            if line.lower().startswith('user-agent:'):
                ua = line.split(':', 1)[1].strip()
            elif line.lower().startswith('disallow:') and ua == '*':
                p = line.split(':', 1)[1].strip()
                if p:
                    rules.append(p)
    return rules


def allowed(path, rules):
    for r in rules:
        if '*' in r:
            pat = re.escape(r).replace(r'\*', '.*')
            if re.search(pat, path):
                return False
        elif path.startswith(r):
            return False
    return True


def norm_url(href):
    return href if href.startswith('http') else HOST + href


def page_kind(url):
    p = url.replace(HOST, '')
    if re.match(r'/a\d+', p):
        return 'material'
    if re.match(r'/n\d+', p):
        return 'news'
    if '/index/' in p:
        return 'index'
    return 'page'


def upsert_page(con, url, title, section, source, via):
    row = con.execute('SELECT url, title FROM sitemap_pages WHERE LOWER(url)=LOWER(?)', (url,)).fetchone()
    if row is None:
        con.execute('INSERT INTO sitemap_pages(url,title,section,page_kind,source,discovered_via,first_seen,last_seen) VALUES(?,?,?,?,?,?,?,?)',
                    (url, title, section, page_kind(url), source, via, now(), now()))
        return True
    con.execute("UPDATE sitemap_pages SET title=COALESCE(NULLIF(?,''),title), last_seen=?, discovered_via=COALESCE(discovered_via,?) WHERE url=?",
                (title or '', now(), via, row[0]))
    return False