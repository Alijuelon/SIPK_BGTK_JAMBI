import json, glob, collections, os
data = {}
for f in sorted(glob.glob('docs/ui-review/raw/*.json')):
    role = os.path.basename(f)[:-5]
    data[role] = json.load(open(f))

def pages():
    for role, d in data.items():
        for p in d['pages']:
            yield role, p

print('=== STATUS != 200 (unique page+role+status) ===')
seen = set()
for role, p in pages():
    if p['status'] != 200:
        key = (role, p['page'], p['status'], p['finalUrl'])
        if key not in seen:
            seen.add(key)
            print(role, p['status'], p['page'], '->', p['finalUrl'], p.get('gotoError') or '')

print('\n=== HORIZONTAL SCROLL ===')
for role, p in pages():
    c = p.get('checks') or {}
    l = c.get('l') or (c.get('layout') or {})
    hs = l.get('hScroll')
    if hs:
        print(role, p['page'], p['viewport'], 'docW', l.get('docW') or l.get('docWidth'), 'clientW', l.get('clientW') or l.get('clientWidth'))

print('\n=== RAIL WIDTHS (1280 first page extras) ===')
for role, d in data.items():
    for p in d['pages']:
        ex = p.get('extras') or {}
        if 'rail' in ex:
            print(role, p['page'], ex['rail'])
        if 'focus' in ex:
            print('  focus', role, ex['focus'])
        if 'dialog' in ex:
            print('  dialog', role, ex['dialog'])
        if 'reload' in ex and not ex['reload'].get('ok'):
            print('  reload FAIL', role, ex['reload'])

print('\n=== RAIL/HEADER ALIGNMENT per viewport 1280 (unique) ===')
seen=set()
for role, p in pages():
    if not p['viewport'].startswith('1280x'): continue
    c = p.get('checks') or {}
    l = c.get('l') or (c.get('layout') or {})
    key=(role,p['page'])
    if key in seen: continue
    seen.add(key)
    rail=l.get('rail'); hl=l.get('headerLeft'); railRight=l.get('railFrameRight') or (rail.get('right') if rail else None)
    if railRight is not None and hl is not None and abs(hl - (railRight+20))>3:
        print('align?', role, p['page'], 'railRight', railRight, 'headerLeft', hl, 'contentLeft', l.get('contentLeft'))

print('\n=== TOUCH TARGETS < 44 ===')
agg = collections.Counter()
samples = {}
for role, p in pages():
    if p['viewport'] != '360x740': continue
    c = p.get('checks') or {}
    l = c.get('layout') or {}
    tc = l.get('touchCount') or l.get('touchCount')
    if tc:
        agg[(role,p['page'])] = tc
        samples[(role,p['page'])] = l.get('touchTargets', [])[:4]
print('total pages with small targets:', len(agg))
for k,v in sorted(agg.items(), key=lambda x:-x[1])[:20]:
    print(k, v, samples[k][:3])

print('\n=== BOTTOM NAV SAMPLE ===')
for role, p in pages():
    if p['viewport'] == '360x740' and p['page'] in ('/dashboard','/panitia','/admin-bgtk','/keuangan'):
        c = p.get('checks') or {}
        l = c.get('l') or (c.get('layout') or {})
        print(role, p['page'], l.get('bottomNav'))

print('\n=== OFF-PALETTE COLORS ===')
off = collections.Counter(); offs = {}
purple = collections.Counter(); purps = {}
for role, p in pages():
    c = p.get('checks') or {}
    s = c.get('s') or (c.get('style') or {})
    ol = s.get('offPalette') or []
    if isinstance(ol, dict): ol=[{'hex':k, **(v if isinstance(v,dict) else {'count':v})} for k,v in ol.items()]
    for item in ol:
        hexv = item.get('hex') if isinstance(item, dict) else item
        # compact form 'hex xN'
        if isinstance(hexv, str) and 'x' in hexv:
            hexv, cnt = hexv.split('x')
            cnt = int(cnt)
        else:
            cnt = item.get('count',1) if isinstance(item,dict) else 1
        off[hexv]+=cnt
        offs.setdefault(hexv, (role,p['page'],p['viewport'], item.get('sample') if isinstance(item,dict) else ''))
    pl = s.get('purple') or []
    if isinstance(pl, dict): pl=[{'hex':k, **(v if isinstance(v,dict) else {'count':v})} for k,v in pl.items()]
    for item in pl:
        hexv = item.get('hex') if isinstance(item, dict) else item
        if isinstance(hexv, str) and 'x' in hexv:
            hexv, cnt = hexv.split('x'); cnt=int(cnt)
        else:
            cnt = item.get('count',1) if isinstance(item,dict) else 1
        purple[hexv]+=cnt
        purps.setdefault(hexv, (role,p['page'], item.get('sample') if isinstance(item,dict) else ''))
print('purple:', purple.most_common(10))
for h,_ in purple.most_common(5): print('  ', h, purps[h])
print('off-palette top 25:')
for h,cnt in off.most_common(25):
    print('  ', h, cnt, offs[h])

print('\n=== CARD / INPUT / GLASS / SURFACES ===')
cardr = collections.Counter(); cardr_s = {}
inp_dev = collections.Counter(); inp_dev_s = {}
glassbad = collections.Counter()
tables_low = collections.Counter(); forms_low = collections.Counter()
primary_btn = collections.Counter(); primary_btn_s = {}
for role, p in pages():
    c = p.get('checks') or {}
    s = c.get('s') or (c.get('style') or {})
    deep = 'radii' in s
    radii = s.get('radii') or {}
    if deep:
        for card in radii.get('cards', []):
            cardr[card.get('radius')] += 1
            cardr_s.setdefault(card.get('radius'), (role,p['page'],p['viewport'],card.get('sel')))
        for inp in radii.get('inputs', []):
            key=(inp.get('radius'), inp.get('height'))
            inp_dev[key]+=1
            inp_dev_s.setdefault(key, (role,p['page'],p['viewport'],inp.get('sel'),inp.get('label')))
        for g in s.get('glassSurfaces', []):
            if isinstance(g, dict):
                if not g.get('hasBlur') or not g.get('semiTransparent'):
                    glassbad[g.get('sel','?')]+=1
        for t in s.get('tableSurface', []):
            tables_low[(t.get('bgAlpha'))]+=1
        for t in s.get('formSurface', []):
            forms_low[(t.get('bgAlpha'))]+=1
    else:
        cardr[tuple(s.get('cardRadii') or [])] += 1
        for k in s.get('inputRadii') or []: pass
    pbc = s.get('primaryButtonCount') or s.get('primaryButtonCount')
    if pbc and pbc>1:
        primary_btn[(role,p['page'],p['viewport'])] = pbc
        primary_btn_s[(role,p['page'],p['viewport'])] = s.get('primaryButtons') or (s.get('radii') or {}).get('primaryButtons')
print('card radii:', cardr.most_common(10)); print('  sample', list(cardr_s.items())[:4])
print('input deviations (radius,height):', inp_dev.most_common(10)); print('  samples', list(inp_dev_s.items())[:5])
print('glass bad:', glassbad.most_common(10))
print('tables low alpha:', tables_low.most_common(6), 'forms low alpha:', forms_low.most_common(6))
print('pages with >1 primary button:', len(primary_btn), 'of', len(primary_btn_s))
for k,v in list(primary_btn.items())[:12]: print('  ', k, v, primary_btn_s[k])

print('\n=== FONTS ===')
fonts = collections.Counter()
for role, p in pages():
    c = p.get('checks') or {}
    s = c.get('s') or (c.get('style') or {})
    f = s.get('fonts') or {}
    ok = f.get('ok') if 'ok' in f else f.get('jakartaLoaded')
    fam = f.get('families') or {}
    fams = tuple(sorted(fam.keys() if isinstance(fam, dict) else fam))
    fonts[(ok, fams)] += 1
for k,v in fonts.most_common(8): print(v, k)

print('\n=== A11Y ===')
a11y = collections.Counter(); samples={}
for role, p in pages():
    c = p.get('checks') or {}
    a = c.get('a11y') or {}
    if a.get('h1',1)!=1: a11y['h1!=1']+=1; samples.setdefault('h1!=1',[]).append((role,p['page'],p['viewport'],a.get('h1')))
    if a.get('headingOrderOk') is False: a11y['headingOrder']+=1; samples.setdefault('headingOrder',[]).append((role,p['page'],p['viewport']))
    if not a.get('skipLink'): a11y['noSkipLink']+=1; samples.setdefault('noSkipLink',[]).append((role,p['page'],p['viewport']))
    if a.get('iconNoLabel'): a11y['iconNoLabel']+=1; samples.setdefault('iconNoLabel',[]).append((role,p['page'],a.get('iconNoLabel')))
    if a.get('inputsNoLabel'): a11y['inputsNoLabel']+=1; samples.setdefault('inputsNoLabel',[]).append((role,p['page'],a.get('inputsNoLabel')))
    if a.get('imgsNoAlt'): a11y['imgsNoAlt']+=1; samples.setdefault('imgsNoAlt',[]).append((role,p['page'],a.get('imgsNoAlt')))
    if a.get('broken'): a11y['brokenImg']+=1; samples.setdefault('brokenImg',[]).append((role,p['page'],a.get('broken')))
    if a.get('emptyBadges'): a11y['emptyBadges']+=1; samples.setdefault('emptyBadges',[]).append((role,p['page'],a.get('emptyBadges')))
print(a11y)
for k in ['h1!=1','headingOrder','noSkipLink','iconNoLabel','inputsNoLabel','imgsNoAlt','brokenImg','emptyBadges']:
    if k in samples: print(' ', k, samples[k][:4])

print('\n=== SKIP LINK on internal pages ===')
noSkipInternal = []
for role, p in pages():
    if role in ('publik',): continue
    if not p['viewport'].startswith('1280x'): continue
    c=p.get('checks') or {}; a=c.get('a11y') or {}
    if not a.get('skipLink') and p['status']==200: noSkipInternal.append((role,p['page']))
print('count', len(noSkipInternal), 'sample', noSkipInternal[:8])

print('\n=== CONTENT ===')
eng = collections.Counter(); eng_s={}
rawenum = collections.Counter(); raw_s={}
for role, p in pages():
    c = p.get('checks') or {}
    ct = (c.get('c') or c.get('content') or {})
    for h in ct.get('englishHits') or []:
        w = h.get('word'); eng[w]+=1; eng_s.setdefault(w, (role,p['page'],h.get('sample')))
    for e in ct.get('rawEnumHits') or []:
        rawenum[e]+=1; raw_s.setdefault(e, (role,p['page']))
    if ct.get('nikHits'):
        print('NIK!', role,p['page'],ct['nikHits'])
    if ct.get('urlSensitive'):
        print('URL sensitive', role,p['page'],ct)
print('english:', eng.most_common(20))
for w,_ in eng.most_common(6): print('  ', w, eng_s[w])
print('raw enums:', rawenum.most_common(15))

print('\n=== CONSOLE/HTTP EVENTS ===')
ev = collections.Counter(); ev_s = {}
for role, p in pages():
    for e in p.get('events') or []:
        k=(e.get('t'), e.get('v','')[:90])
        ev[k]+=1; ev_s.setdefault(k,(role,p['page'],p['viewport']))
print('total events', sum(ev.values()), 'unique', len(ev))
for k,v in ev.most_common(20): print(v, k, ev_s[k])

print('\n=== AXE ===')
axe_v = collections.Counter(); axe_n = collections.Counter(); axe_detail={}
axe_incomplete=0; pages_with_axe=0
for role,p in pages():
    ax = p.get('axe')
    if not ax: continue
    pages_with_axe+=1
    if ax.get('error'): print('axe err', role,p['page'],ax['error']); continue
    for v in ax.get('violations') or []:
        axe_v[(v['id'], v['impact'], v['help'][:60])] += 1
        axe_n[v['id']] += v.get('count') or len(v.get('nodes') or [])
        axe_detail.setdefault(v['id'], (role,p['page'],v.get('nodes',[])[:1]))
    for inc in ax.get('incomplete') or []:
        axe_incomplete += inc.get('count') or 0
print('pages with axe', pages_with_axe, 'incomplete contrast nodes', axe_incomplete)
for k,v in axe_v.most_common(20): print(v, k, axe_detail.get(k[0])[:2] if axe_detail.get(k[0]) else '')

print('\n=== DARK SCHEME ===')
darkbad = []
for role,p in pages():
    d = p.get('dark')
    if d and d.get('identical') is False: darkbad.append((role,p['page'],d))
print('non-identical dark:', len(darkbad)); print(darkbad[:5])

print('\n=== OVERFLOW / CLIPPING / CARD OVERFLOW ===')
ov = collections.Counter(); clip=collections.Counter(); cardov=collections.Counter()
ov_s={}; clip_s={}; cardov_s={}
for role,p in pages():
    c=p.get('checks') or {}; l=c.get('layout') or (c.get('l') or {})
    for o in l.get('overflowEls',[]) or []:
        k=(o.get('sel','')[:50]); ov[k]+=1; ov_s.setdefault(k,(role,p['page'],p['viewport'],o))
    for cl in l.get('clipped',[]) or []:
        k=(cl.get('sel','')[:50], cl.get('text','')[:25]); clip[k]+=1; clip_s.setdefault(k,(role,p['page'],p['viewport'],cl))
    for co in l.get('cardOverflow',[]) or []:
        k=(co.get('card','')[:40], co.get('child','')[:40]); cardov[k]+=1; cardov_s.setdefault(k,(role,p['page'],p['viewport'],co))
print('overflow els top:', ov.most_common(8)); print(' samples:', list(ov_s.items())[:4])
print('clipped top:', clip.most_common(8)); print(' samples:', list(clip_s.items())[:4])
print('cardOverflow:', cardov.most_common(8)); print(' samples:', list(cardov_s.items())[:4])

print('\n=== TABLES ON MOBILE ===')
tbl=collections.Counter(); tbl_s={}
for role,p in pages():
    if p['viewport']!='360x740': continue
    c=p.get('checks') or {}; l=c.get('l') or (c.get('layout') or {})
    t=l.get('tables') if 'tables' in l else l.get('tablesVisible')
    if t:
        n = t if isinstance(t,int) else len(t)
        if n:
            tbl[(role,p['page'])]=n
            if isinstance(t,list): tbl_s[(role,p['page'])]=t[:2]
print('mobile pages with visible table:', len(tbl), list(tbl.items())[:15])
for k,v in list(tbl_s.items())[:6]: print('  ',k,v)

print('\n=== CONTRAST SELF-CHECK ===')
cc=collections.Counter(); ccs={}
for role,p in pages():
    c=p.get('checks') or {}
    for ci in c.get('contrastIssues',[]) or []:
        k=(ci.get('fg'),ci.get('bg'),ci.get('need'))
        cc[k]+=1; ccs.setdefault(k,(role,p['page'],p['viewport'],ci.get('text'),ci.get('ratio')))
for k,v in cc.most_common(15): print(v,k,ccs[k])
