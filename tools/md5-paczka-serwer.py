"""Porównuje sumy MD5 plików wtyczek na serwerze (plik z `md5sum`) z zawartością paczek ZIP.
Użycie: python tools/md5-paczka-serwer.py <plik-z-sumami> <zip> [<zip> ...]   (kod wyjścia 1, gdy coś się różni)
"""
import hashlib
import sys
import zipfile

remote = {}
for line in open(sys.argv[1], encoding='utf-8'):
    digest, name = line.rstrip('\n').split('  ', 1)
    remote[name] = digest

bad = 0
for path in sys.argv[2:]:
    with zipfile.ZipFile(path) as zf:
        local = {i.filename: hashlib.md5(zf.read(i)).hexdigest() for i in zf.infolist() if not i.is_dir()}
    slug = next(iter(local)).split('/')[0]
    there = {n: h for n, h in remote.items() if n.startswith(slug + '/')}
    diff = [n for n in local if n in there and there[n] != local[n]]
    only_local = [n for n in local if n not in there]
    only_remote = [n for n in there if n not in local]
    print(f'{slug}: paczka {len(local)}  serwer {len(there)}  identyczne {len(local) - len(diff) - len(only_local)}  '
          f'różne {len(diff)}  tylko w paczce {len(only_local)}  tylko na serwerze {len(only_remote)}')
    for label, items in (('RÓŻNE', diff), ('TYLKO PACZKA', only_local), ('TYLKO SERWER', only_remote)):
        for n in items:
            print('  ', label, n)
    bad += len(diff) + len(only_local) + len(only_remote)
sys.exit(1 if bad else 0)
