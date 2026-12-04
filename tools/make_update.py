#!/usr/bin/env python3
"""আপডেট-জিপ বানানোর টুল (ওয়েব আপডেটারে আপলোড করার জন্য)।

ব্যবহার:
  python3 tools/make_update.py <নাম> <ভার্সন> <ফোল্ডার> [--min 0.1.0] [--desc "..."] [--require vendor/pkg] [-o out.zip]

<ফোল্ডার>-এর ভেতরের ফাইলগুলো প্রজেক্টের মূল ফোল্ডারের মতো সাজানো থাকবে (app/, routes/, resources/, database/migrations/ ...)।
টুল নিজে VERSION ফাইল যোগ করে এবং প্রতিটি ফাইলের sha256 সহ update.json লেখে।
"""
import argparse, hashlib, json, os, sys, zipfile

ALLOWED = ('app/', 'routes/', 'resources/', 'database/migrations/', 'database/seeders/', 'database/factories/',
           'config/', 'public/', 'lang/', 'tests/')

ap = argparse.ArgumentParser()
ap.add_argument('name'); ap.add_argument('version'); ap.add_argument('folder')
ap.add_argument('--min'); ap.add_argument('--desc', default=''); ap.add_argument('--require', action='append', default=[])
ap.add_argument('-o', '--out')
a = ap.parse_args()

files = {}
for root, _, names in os.walk(a.folder):
    for n in sorted(names):
        full = os.path.join(root, n)
        rel = os.path.relpath(full, a.folder).replace(os.sep, '/')
        if rel == 'VERSION':
            continue
        if not rel.startswith(ALLOWED) or any(s.startswith('.') for s in rel.split('/')):
            sys.exit(f'Not allowed in an update: {rel}')
        files[rel] = open(full, 'rb').read()
files['VERSION'] = (a.version + '\n').encode()

manifest = {'name': a.name, 'version': a.version, 'description': a.desc, 'composer_requires': a.require,
            'files': {k: hashlib.sha256(v).hexdigest() for k, v in sorted(files.items())}}
if a.min:
    manifest['min_version'] = a.min

out = a.out or f'update-{a.version}-{a.name}.zip'
with zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED) as z:
    z.writestr('update.json', json.dumps(manifest, indent=2, ensure_ascii=False))
    for k, v in sorted(files.items()):
        z.writestr(k, v)
print(f'{out}: {len(files)} files, version {a.version}')
