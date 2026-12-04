"""Golden-fixture generator: runs the ORIGINAL admitcard Python functions (extracted verbatim from app.py)
on random scenarios and records their outputs. The PHP port must reproduce them exactly."""
import ast, json, random

import sys
SRC = sys.argv[1]  # পুরনো admitcard/app.py-এর পথ
tree = ast.parse(open(SRC, encoding='utf-8').read())
want = {'hu', 'pass_min', 'grade_pt', 'gpa_letter', 'eval_row', 'make_units', 'taken', 'student_result',
        'ranked', 'parse_ids', 'default_main', 'student_choice', 'check_choice'}
ns, found = {}, set()
for node in tree.body:
    if isinstance(node, ast.FunctionDef) and node.name in want:
        assert not node.decorator_list, node.name
        exec(compile(ast.Module([node], []), SRC, 'exec'), ns)
        found.add(node.name)
assert found == want, want - found
ns['student_sets'] = lambda s, subs, cfg: (s['_main'], s['_opt'], s['_assess'], True)
ns['group_subjects'] = lambda grp: (ns['_POOL'], ns['_ONLY4'])
ns['getcfg'] = lambda: {}
ns['picks_for'] = lambda cfg, grp: ns['_PICKS']
ns['optn_for'] = lambda cfg, grp: ns['_OPTN']

random.seed(20261127)
SCALES = [
    [(80, 'A+', 5), (70, 'A', 4), (60, 'A-', 3.5), (50, 'B', 3), (40, 'C', 2), (33, 'D', 1), (0, 'F', 0)],
    [(90, 'A+', 5), (80, 'A', 4), (70, 'B', 3), (60, 'C', 2), (50, 'D', 1), (0, 'F', 0)],
    [(79.5, 'A+', 5), (69.5, 'A', 4), (59.5, 'A-', 3.5), (49.5, 'B', 3), (39.5, 'C', 2), (32.5, 'D', 1), (0, 'F', 0)],
]
PRESETS = [(70, 30, 0), (50, 25, 25), (100, 0, 0), (0, 25, 25), (60, 40, 0), (50, 0, 0), (75, 25, 0), (40, 10, 0)]
sid = [0]


def sub(name, pair='', code=None):
    sid[0] += 1
    return dict(id=sid[0], code=code or str(100 + sid[0]), name=name, pair=pair)


def make_marks(ex, ability):
    if random.random() < 0.012:
        return None
    mk = dict(cq=None, mcq=None, pr=None, absent=0)
    if random.random() < 0.03:
        mk['absent'] = 1
        for k, mx in zip(('cq', 'mcq', 'pr'), ex):
            if mx > 0 and random.random() < 0.3:
                mk[k] = 0
        return mk
    for k, mx in zip(('cq', 'mcq', 'pr'), ex):
        if mx <= 0 or random.random() < 0.008:
            continue
        r = random.random()
        pm = ns['pass_min'](mx, 33)
        if r < 0.10:
            v = max(0, pm + random.choice([-1, 0, 1]))
        elif r < 0.14:
            v = 0
        else:
            f = min(1.0, max(0.0, random.gauss(ability, 0.12)))
            v = round(mx * f * 2) / 2
        mk[k] = float(min(mx, v))
    return mk


def unit_out(u):
    return dict(name=u['name'], codes=u['codes'], status=u['status'], grade=u['grade'], gp=u['gp'],
                got=u['got'], max=u['max'], pct=u['pct'])


cases = []
for _ in range(260):
    sid[0] = 0
    main, opt, assess = [], [], []
    if random.random() < 0.8:
        main += [sub('Bangla 1', 'BANGLA'), sub('Bangla 2', 'BANGLA')]
    if random.random() < 0.8:
        main += [sub('English 1', 'ENGLISH'), sub('English 2', 'ENGLISH')]
    for i in range(random.randint(1, 5)):
        main.append(sub(f'Subject {i}'))
    for i in range(random.choice([0, 0, 1, 2])):
        opt.append(sub(f'Fourth {i}'))
    for i in range(random.choice([0, 0, 1, 2])):
        assess.append(sub(f'Assess {i}'))
    exm, marks, ability = {}, {}, random.uniform(0.35, 1.0)
    s = dict(id=1, _main=main, _opt=opt, _assess=assess)
    for x in main + opt + assess:
        pr = random.choice(PRESETS) if random.random() > 0.08 else (0, 0, 0)
        if x in assess:
            pr = (100, 0, 0) if random.random() > 0.2 else (50, 0, 0)
        exm[x['id']] = dict(inc=1 if random.random() > 0.08 else 0, cq=pr[0], mcq=pr[1], pr=pr[2])
        marks[(1, x['id'])] = make_marks(pr, ability)
    rules = dict(pass_pct=random.choice([33, 33, 33, 40, 50, 33.5]), part_pass=random.random() < 0.7,
                 pair_each=random.random() < 0.6, fourth_base=random.choice([2, 2, 2.5, 0]),
                 gpa_cap=random.choice([5, 5, 4]), assess_in_gpa=random.random() < 0.2,
                 fourth_fail_fails=random.random() < 0.3, gpa_round=random.choice(['round', 'trunc']))
    scale = random.choice(SCALES)
    res = ns['student_result'](s, ([], {}, exm, marks, rules, scale))
    cases.append(dict(
        input=dict(rules=rules, scale=[list(t) for t in scale], main=main, opt=opt, assess=assess,
                   exm={str(k): v for k, v in exm.items()},
                   marks={str(k[1]): v for k, v in marks.items()}),
        expected=dict(status=res['status'], gpa=res['gpa'], letter=res['letter'], bonus=res['bonus'],
                      total_got=res['total_got'], total_max=res['total_max'],
                      units=[unit_out(u) for u in res['units']], opt=[unit_out(u) for u in res['opt']],
                      assess=[unit_out(u) for u in res['assess']],
                      best=res['best']['name'] if res['best'] else None)))

rank_cases = []
for _ in range(60):
    n = random.randint(2, 12)
    items = [dict(id=i + 1, status=random.choice(['PASS'] * 5 + ['FAIL', 'INCOMPLETE']),
                  gpa=random.choice([5, 4.83, 4.5, 4.17, 4, 3.5, 3]), total_got=random.choice([700, 650, 600, 550, 500]))
             for i in range(n)]
    pos = ns['ranked']([dict(student=dict(id=i['id']), status=i['status'], gpa=i['gpa'], total_got=i['total_got']) for i in items])
    rank_cases.append(dict(input=items, expected={str(k): v for k, v in pos.items()}))

choice_cases, resolve_cases = [], []
for _ in range(300):
    ids = list(range(1, 9)); random.shuffle(ids)
    pool = ids[:random.randint(0, 5)]; only4 = ids[5:5 + random.randint(0, 2)]
    picks, maxopt = random.randint(0, 4), random.randint(0, 3)
    pick_from = pool + only4 + [9, 10]
    if random.random() < 0.55 and pool:
        k = min(picks, len(pool))
        main = random.sample(pool, k)
        rest = [x for x in pool + only4 if x not in main]
        opts = random.sample(rest, min(len(rest), random.randint(0, maxopt + 1)))
    else:
        main = [random.choice(pick_from) for _ in range(random.randint(0, 4))]
        opts = [random.choice(pick_from) for _ in range(random.randint(0, 4))]
    ns['_POOL'], ns['_ONLY4'], ns['_PICKS'], ns['_OPTN'] = pool, only4, picks, maxopt
    m, o, err = ns['check_choice']('X', main, opts)
    choice_cases.append(dict(input=dict(pool=pool, only4=only4, picks=picks, maxopt=maxopt, main=main, opts=opts),
                             expected=dict(main=m, opts=o, error=err)))
    mi = random.choice([None, '', ','.join(map(str, [random.choice(pick_from) for _ in range(random.randint(0, 4))]))])
    oi = random.choice([None, '', ','.join(map(str, [random.choice(pick_from) for _ in range(random.randint(0, 3))])), 'x,2, ,3'])
    n = min(picks, len(pool))
    ch, op, ok = ns['student_choice'](dict(main_ids=mi, opt_ids=oi), pool, only4, n)
    resolve_cases.append(dict(input=dict(pool=pool, only4=only4, n=n, main_ids=mi, opt_ids=oi),
                              expected=dict(chosen=ch, opts=op, ok=ok)))

out = sys.argv[2]
json.dump(dict(cases=cases, rank_cases=rank_cases, choice_cases=choice_cases, resolve_cases=resolve_cases),
          open(out, 'w'), ensure_ascii=False, separators=(',', ':'))
from collections import Counter
print(Counter(c['expected']['status'] for c in cases))
print(Counter(bool(c['expected']['error']) for c in choice_cases))
