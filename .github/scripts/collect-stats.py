"""Append today's public Datelark numbers to CSV files.

Usage: collect-stats.py OWNER/REPO OUTPUT_DIR

Reads GH_TOKEN (release downloads, stars) and, if set, STATS_TOKEN
(traffic: views, clones, referrers, popular paths; needs
"Administration: read"). Daily traffic rows are keyed by day, so the
14-day window GitHub returns is merged in without duplicates.
"""

import csv
import datetime
import json
import os
import sys
import urllib.request

API = 'https://api.github.com'


def get(path, token):
    req = urllib.request.Request(API + path, headers={
        'Accept': 'application/vnd.github+json',
        'Authorization': 'Bearer ' + token,
        'X-GitHub-Api-Version': '2022-11-28',
        'User-Agent': 'datelark-stats',
    })
    with urllib.request.urlopen(req, timeout=30) as res:
        return json.load(res)


def append(path, header, rows):
    """Add rows for today, replacing any rows saved earlier today."""
    keep = []
    if os.path.exists(path):
        with open(path, newline='') as f:
            keep = [r for r in csv.reader(f) if r and r[0] != header[0]]
    today = rows[0][0] if rows else None
    keep = [r for r in keep if r[0] != today]
    with open(path, 'w', newline='') as f:
        w = csv.writer(f)
        w.writerow(header)
        w.writerows(keep + rows)


def merge_by_day(path, header, rows):
    """Keep one row per day; newer data for a day replaces older."""
    data = {}
    if os.path.exists(path):
        with open(path, newline='') as f:
            for r in csv.reader(f):
                if r and r[0] != header[0]:
                    data[r[0]] = r
    for r in rows:
        data[r[0]] = r
    with open(path, 'w', newline='') as f:
        w = csv.writer(f)
        w.writerow(header)
        for day in sorted(data):
            w.writerow(data[day])


def main():
    repo, out = sys.argv[1], sys.argv[2]
    os.makedirs(out, exist_ok=True)
    today = datetime.datetime.now(datetime.timezone.utc).date().isoformat()
    token = os.environ['GH_TOKEN']

    # Release downloads: running totals per release, one row per day.
    rows = []
    page = 1
    while True:
        releases = get(f'/repos/{repo}/releases?per_page=100&page={page}', token)
        if not releases:
            break
        for rel in releases:
            for asset in rel.get('assets', []):
                rows.append([today, rel['tag_name'], asset['name'], asset['download_count']])
        page += 1
    append(os.path.join(out, 'downloads.csv'), ['date', 'release', 'asset', 'total_downloads'], rows)

    info = get(f'/repos/{repo}', token)
    append(os.path.join(out, 'repo.csv'), ['date', 'stars', 'forks', 'watchers', 'open_issues'],
           [[today, info['stargazers_count'], info['forks_count'],
             info['subscribers_count'], info['open_issues_count']]])

    traffic = os.environ.get('STATS_TOKEN')
    if not traffic:
        print('STATS_TOKEN not set: skipping views, clones, referrers and paths.')
        return

    for kind in ('views', 'clones'):
        data = get(f'/repos/{repo}/traffic/{kind}', traffic)
        merge_by_day(os.path.join(out, f'{kind}.csv'), ['date', 'count', 'uniques'],
                     [[d['timestamp'][:10], d['count'], d['uniques']] for d in data[kind]])

    refs = get(f'/repos/{repo}/traffic/popular/referrers', traffic)
    append(os.path.join(out, 'referrers-14d.csv'), ['snapshot', 'referrer', 'count', 'uniques'],
           [[today, r['referrer'], r['count'], r['uniques']] for r in refs])

    paths = get(f'/repos/{repo}/traffic/popular/paths', traffic)
    append(os.path.join(out, 'pages-14d.csv'), ['snapshot', 'path', 'count', 'uniques'],
           [[today, p['path'], p['count'], p['uniques']] for p in paths])


if __name__ == '__main__':
    main()
