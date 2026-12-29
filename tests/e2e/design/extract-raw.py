import json, re, sys, urllib.parse, glob, os
role = sys.argv[1]
files = sorted(glob.glob(f'/tmp/opencode/audit-raw/{role}-part*.json'), key=lambda p: int(re.search(r'-part(\d+)', p).group(1)))
chunks = {}
for f in files:
    d = json.load(open(f))
    for c in d.get('cookies', []):
        m = re.match(r'audit_(\d+)_(\d+)$', c['name'])
        if m:
            chunks[(int(m.group(1)), int(m.group(2)))] = c['value']
encoded = ''.join(chunks[k] for k in sorted(chunks))
data = json.loads(urllib.parse.unquote(encoded))
os.makedirs('docs/ui-review/raw', exist_ok=True)
json.dump(data, open(f'docs/ui-review/raw/{role}.json', 'w'), ensure_ascii=False)
print(role, 'pages', data['pages'].__len__(), 'bytes', len(json.dumps(data)))
for p in data['pages']:
    if p['viewport'] in ('1280x720',) or (p['viewport'] == '360x740' and p['status'] >= 400):
        print(p['viewport'], p['status'], p['page'], '->', p['finalUrl'])
