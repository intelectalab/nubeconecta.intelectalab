#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""Verificador de coherencia del paquete hub-kit.

Uso:  python3 tools/verificar_coherencia.py [raíz del paquete]   (por defecto, la carpeta padre de tools/)
Sale con código 0 solo si todas las comprobaciones pasan. Requiere Python 3.9+ y PyYAML.

Comprueba:
 1. Permisos
    - permissions.json contiene exactamente los `x-permission` de las operaciones del OpenAPI
      (y todo `x-export-permissions` es además `x-permission` de una operación real).
    - Todo código de permiso citado en docs/, roles.json y settings.json existe en permissions.json;
      todo patrón con `*` (roles.json y docs) coincide con al menos un permiso existente.
 2. Ajustes: toda key de ajuste citada en docs/, OpenAPI, roles.json y schema.sql existe en settings.json
    (los patrones con `*` deben coincidir con al menos una key).
 3. Esquema
    - Cada esquema del OpenAPI con `x-table` apunta a una tabla de schema.sql y cada propiedad es una columna
      (un `Money`/`ProviderMoney` llamado `x` es la columna `x_minor`), salvo las marcadas con `x-derived`.
    - Toda tabla citada en docs/ (en `backticks`, con nombre de tabla conocido) existe en schema.sql; toda
      referencia `tabla.columna` en docs/ existe; las columnas de las tablas de entidades de docs/modulos existen.
 4. Estados y tipos: los enums del OpenAPI están dentro del CHECK de su columna; las listas de valores de docs/
    (`tabla.columna`: `a`, `b`… y columna (`a`/`b`) en las tablas de entidades) son iguales al CHECK;
    las máquinas de docs/03 usan exactamente los estados del CHECK; docs/01 copia cada CHECK.
 5. Tablas fuera del contrato: toda tabla de schema.sql que no está en la lista canónica de
    docs/01-contrato-de-nombres.md aparece en docs/02 y en docs/01; toda tabla canónica existe en schema.sql.
 6. Módulos: la tabla de módulos de docs/01 (clave y código) coincide con MODULE_CODES; todo `x-module` del
    OpenAPI es un código conocido; `/portal` usa solo permisos `portal.*` (y viceversa); cada código tiene su
    docs/modulos/M-<CÓDIGO>.md.
"""
import glob
import json
import os
import re
import sys

try:
    import yaml
except ImportError:  # pragma: no cover
    sys.exit('Falta PyYAML: pip install pyyaml')

ROOT = os.path.abspath(sys.argv[1]) if len(sys.argv) > 1 else os.path.abspath(os.path.join(os.path.dirname(__file__), '..'))
P = lambda *a: os.path.join(ROOT, *a)

MODULE_KEYS = ['identity', 'settings', 'brands', 'customers', 'sales', 'catalog', 'providers', 'services', 'service_map', 'inventory',
               'cloud', 'domains', 'mail', 'saas', 'contracts', 'orders', 'billing', 'finance', 'helpdesk', 'work', 'vault',
               'monitoring', 'automation', 'web_connector', 'assistant', 'complaints', 'tenancy', 'dashboard', 'portal']
# Código corto (x-module) de cada clave de permiso; debe coincidir con la tabla de módulos de docs/01.
MODULE_CODES = {'identity': 'IDN', 'settings': 'CFG', 'brands': 'BRD', 'customers': 'CUS', 'sales': 'SAL', 'catalog': 'CAT',
                'providers': 'PRV', 'services': 'SRV', 'service_map': 'MAP', 'inventory': 'INV', 'cloud': 'CLD', 'domains': 'DOM',
                'mail': 'MAI', 'saas': 'SAA', 'contracts': 'CTR', 'orders': 'ORD', 'billing': 'BIL', 'finance': 'FIN',
                'helpdesk': 'HLP', 'work': 'WRK', 'vault': 'VLT', 'monitoring': 'MON', 'automation': 'AUT', 'web_connector': 'WCN',
                'assistant': 'AIA', 'complaints': 'LRC', 'tenancy': 'TEN', 'dashboard': 'DSH', 'portal': 'PRT'}
# Acciones de permiso: las estándar del contrato y las especiales que usa el OpenAPI.
ACTIONS = {'view', 'create', 'update', 'delete', 'approve', 'export', 'issue', 'validate', 'authorize', 'login', 'execute',
           'suspend', 'terminate', 'reveal', 'void'}
# Tokens con forma de key de ajuste que no lo son (valores del enum PHP Capability, docs/08).
NOT_SETTINGS = {'cloud.dns.write', 'hosting.accounts.list', 'registrar.contacts.update'}

errors = []
stats = {}


def err(section, msg):
    errors.append(f'[{section}] {msg}')


# --------------------------------------------------------------------------- schema.sql
def parse_schema(path):
    text = re.sub(r'--[^\n]*', '', open(path, encoding='utf-8').read())
    tables = {}
    for m in re.finditer(r'CREATE TABLE (?:IF NOT EXISTS )?(\w+)\s*\((.*?)\n\);', text, re.S):
        name, body = m.groups()
        parts, cur, depth = [], '', 0
        for ch in body:
            if ch == '(':
                depth += 1
            elif ch == ')':
                depth -= 1
            if ch == ',' and depth == 0:
                parts.append(cur)
                cur = ''
            else:
                cur += ch
        parts.append(cur)
        cols, checks = {}, []
        for part in parts:
            part = part.strip()
            if not part:
                continue
            first = part.split()[0]
            if first.upper() in ('CONSTRAINT', 'CHECK', 'UNIQUE', 'PRIMARY', 'FOREIGN', 'EXCLUDE', 'LIKE'):
                checks.append(part)
            else:
                cols[first.strip('"')] = part
        enums = {}
        for src in list(cols.values()) + checks:
            for mm in re.finditer(r'CHECK\s*\(\s*(\w+)\s+IN\s*\(([^)]*)\)\s*\)', src):
                enums.setdefault(mm.group(1), re.findall(r"'([^']*)'", mm.group(2)))
            for mm in re.finditer(r'CHECK\s*\(\s*(\w+)\s*<@\s*ARRAY\[([^\]]*)\]', src):
                enums.setdefault(mm.group(1), re.findall(r"'([^']*)'", mm.group(2)))
        tables[name] = {'cols': cols, 'enums': enums}
    for m in re.finditer(r'ALTER TABLE (\w+) ADD COLUMN (?:IF NOT EXISTS )?(\w+)', text):
        tables[m.group(1)]['cols'][m.group(2)] = ''
    return tables


T = parse_schema(P('database', 'schema.sql'))
stats['tablas en schema.sql'] = len(T)

# --------------------------------------------------------------------------- fuentes
API = yaml.safe_load(open(P('api', 'openapi.yaml'), encoding='utf-8'))
API_TEXT = open(P('api', 'openapi.yaml'), encoding='utf-8').read()
PERMS = {p['code'] for p in json.load(open(P('database', 'seeds', 'permissions.json'), encoding='utf-8'))['permissions']}
ROLES = json.load(open(P('database', 'seeds', 'roles.json'), encoding='utf-8'))
SETTINGS_JSON = json.load(open(P('database', 'seeds', 'settings.json'), encoding='utf-8'))
SETTINGS = {s['key'] for s in SETTINGS_JSON['settings']}
DOCS = sorted(glob.glob(P('docs', '**', '*.md'), recursive=True))
DOC_TEXT = {d: open(d, encoding='utf-8').read() for d in DOCS}
SETTING_PREFIXES = {k.split('.')[0] for k in SETTINGS}


def rel(path):
    return os.path.relpath(path, ROOT)


def pattern_rx(pat):
    parts = pat.split('.')
    if len(parts) == 2 and parts[1] == '*':
        parts = [parts[0], '*', '*']
    return re.compile('^' + r'\.'.join('[a-z0-9_]+' if x == '*' else re.escape(x) for x in parts) + '$')


# --------------------------------------------------------------------------- 1. permisos
x_perm, x_export = set(), set()
METHODS = {'get', 'post', 'put', 'patch', 'delete'}
for path, ops in API['paths'].items():
    for method, op in ops.items():
        if method not in METHODS:
            continue
        if op.get('x-permission'):
            x_perm.add(op['x-permission'])
        x_export.update(op.get('x-export-permissions', []))
        if (path.startswith('/admin') or path.startswith('/portal')) and not op.get('x-permission'):
            err('1-permisos', f'{method.upper()} {path} sin x-permission')
for p in sorted(x_export - x_perm):
    err('1-permisos', f'{p} solo aparece en x-export-permissions: falta una operación real con ese x-permission')
for p in sorted(PERMS - x_perm):
    err('1-permisos', f'{p} está en permissions.json pero no es x-permission de ninguna operación')
for p in sorted(x_perm - PERMS):
    err('1-permisos', f'{p} es x-permission en el OpenAPI pero falta en permissions.json (regenerar)')
for p in PERMS:
    k = p.split('.')[0]
    if k not in MODULE_KEYS:
        err('1-permisos', f'{p}: clave de módulo desconocida')

PERM_ENTITIES = {p.rsplit('.', 1)[0] for p in PERMS}
KEYS_RX = '|'.join(MODULE_KEYS)
TOK_PERM = re.compile(r'(?<![\w.])((?:' + KEYS_RX + r'|\*)\.(?:[a-z][a-z0-9_]*|\*)\.(?:[a-z][a-z0-9_]*|\*))(?![\w.])')
SHORT = re.compile(r'`((?:' + KEYS_RX + r')\.[a-z][a-z0-9_]*)\.([a-z_]+)`((?:\s*/\s*`[a-z_]+`)+)')


def perm_refs(text):
    out = []
    for m in TOK_PERM.finditer(text):
        s = m.group(1)
        last = s.split('.')[-1]
        if last in ACTIONS or (last == '*' and s.split('.')[0] in MODULE_KEYS + ['*']):
            out.append(s)
        elif s not in SETTINGS and '*' not in s and s.rsplit('.', 1)[0] in PERM_ENTITIES:
            out.append(s)  # acción desconocida sobre una entidad de permiso existente: se reporta
    for m in re.finditer(r'(?<![\w.])((?:' + KEYS_RX + r')\.\*)(?![\w.])', text):
        out.append(m.group(1))  # comodín de módulo: 'billing.*'
    for m in SHORT.finditer(text):
        for a in re.findall(r'`([a-z_]+)`', m.group(3)):
            if a in ACTIONS:
                out.append(m.group(1) + '.' + a)
    return out


def check_perm_ref(where, ref):
    if '*' in ref:
        if ref.split('.')[0] in SETTING_PREFIXES and any(pattern_rx(ref).match(k) for k in SETTINGS):
            return  # patrón de ajustes, no de permisos
        if not any(pattern_rx(ref).match(p) for p in PERMS):
            err('1-permisos', f'{where}: el patrón {ref} no coincide con ningún permiso')
    elif ref not in PERMS:
        err('1-permisos', f'{where}: permiso {ref} no existe en permissions.json')


n_refs = 0
for d in DOCS:
    for ref in set(perm_refs(DOC_TEXT[d])):
        n_refs += 1
        check_perm_ref(rel(d), ref)
for s in SETTINGS_JSON['settings']:
    n_refs += 1
    check_perm_ref('settings.json:' + s['key'], s['edit_permission'])
for role in ROLES['roles']:
    for field in ('permissions', 'deny', 'grantable_by_customer_admin'):
        for pat in role.get(field, []):
            n_refs += 1
            if pat == '*':
                if role['code'] != 'admin':
                    err('1-permisos', f"roles.json:{role['code']}: '*' solo se permite en admin")
                continue
            if '*' in pat:
                if not any(pattern_rx(pat).match(p) for p in PERMS):
                    err('1-permisos', f"roles.json:{role['code']}.{field}: el patrón {pat} no coincide con ningún permiso")
            elif pat not in PERMS:
                err('1-permisos', f"roles.json:{role['code']}.{field}: {pat} no existe en permissions.json")
    if role.get('type') == 'customer':
        for pat in role.get('permissions', []) + role.get('grantable_by_customer_admin', []):
            if not pat.startswith('portal.'):
                err('1-permisos', f"roles.json:{role['code']}: un rol de cliente solo usa permisos portal.* ({pat})")
for p in ROLES.get('mfa_recent', {}).get('permissions', []):
    if p not in PERMS:
        err('1-permisos', f'roles.json:mfa_recent: {p} no existe')
for op_perm in perm_refs(API_TEXT):
    check_perm_ref('openapi.yaml', op_perm)
stats['permisos en permissions.json'] = len(PERMS)
stats['referencias de permiso revisadas'] = n_refs

# --------------------------------------------------------------------------- 2. ajustes
TOK_SET = re.compile(r'(?<![\w./-])([a-z][a-z0-9_]*(?:\.(?:[a-z][a-z0-9_]*|\*))+)(?![\w(/-])')
FILE_EXT = ('.json', '.md', '.py', '.sql', '.sh', '.yaml', '.yml', '.csv', '.php', '.ts', '.tsx', '.js')


def is_setting_candidate(tok):
    parts = tok.split('.')
    if parts[0] not in SETTING_PREFIXES or len(parts) < 2 or tok.endswith(FILE_EXT) or tok in NOT_SETTINGS:
        return False
    if len(parts) == 2 and parts[0] in T and (parts[1] in T[parts[0]]['cols'] or parts[1] == '*'):
        return False  # tabla.columna
    if len(parts) == 3 and parts[0] in MODULE_KEYS and (parts[2] in ACTIONS or parts[2] == '*'):
        return False  # permiso o patrón de permiso
    if len(parts) == 2 and parts[0] in MODULE_KEYS and parts[1] == '*':
        return False  # comodín de módulo de permisos ('finance.*')
    if any(p.startswith(tok + '.') for p in PERMS):
        return False  # entidad de permiso (finance.profitability, dashboard.search…)
    return True


def check_setting_ref(where, tok):
    if '*' in tok:
        if not any(pattern_rx(tok).match(k) for k in SETTINGS):
            err('2-ajustes', f'{where}: el patrón {tok} no coincide con ninguna key de settings.json')
    elif tok not in SETTINGS:
        err('2-ajustes', f'{where}: la key {tok} no existe en settings.json')


n_set = 0
sources = {rel(d): DOC_TEXT[d] for d in DOCS}
sources['api/openapi.yaml'] = API_TEXT
sources['database/seeds/roles.json'] = open(P('database', 'seeds', 'roles.json'), encoding='utf-8').read()
sources['database/schema.sql'] = open(P('database', 'schema.sql'), encoding='utf-8').read()
sources['database/seeds/settings.json (notas y descripciones)'] = '\n'.join(
    (s.get('description', '') + ' ' + s.get('notes', '')) for s in SETTINGS_JSON['settings'])
for name, text in sources.items():
    for tok in set(m.group(1).rstrip('.') for m in TOK_SET.finditer(text)):
        if is_setting_candidate(tok):
            n_set += 1
            check_setting_ref(name, tok)
mk = ROLES.get('mfa_recent', {}).get('max_age_setting_key')
if mk and mk not in SETTINGS:
    err('2-ajustes', f'roles.json:mfa_recent.max_age_setting_key {mk} no existe')
stats['keys en settings.json'] = len(SETTINGS)
stats['referencias de ajustes revisadas'] = n_set

# --------------------------------------------------------------------------- 3 y 4. OpenAPI contra el esquema
SCH = API['components']['schemas']


def enum_of(v):
    if 'enum' in v:
        return v['enum']
    if v.get('type') == 'array' and 'enum' in v.get('items', {}):
        return v['items']['enum']
    for sub in v.get('allOf', []):
        if 'enum' in sub:
            return sub['enum']
    return None


def ref_name(v):
    r = v.get('$ref') or (v.get('allOf') or [{}])[0].get('$ref') or ''
    return r.split('/')[-1]


n_props = n_enums = 0
for name, sch in SCH.items():
    table = sch.get('x-table')
    base = name[:-5] if name.endswith('Input') else None
    if not table and base and SCH.get(base, {}).get('x-table'):
        table = SCH[base]['x-table']
    props = sch.get('properties') or {}
    for sub in sch.get('allOf', []):
        props.update(sub.get('properties') or {})
    for pn, pv in props.items():
        src = pv.get('x-enum-source')
        if src:
            tb, col = src.split('.')
            e = enum_of(pv)
            n_enums += 1
            if tb not in T or col not in T[tb]['enums']:
                err('4-enums', f'{name}.{pn}: x-enum-source {src} no tiene CHECK en schema.sql')
            elif e and not set(e) <= set(T[tb]['enums'][col]):
                err('4-enums', f'{name}.{pn}: {sorted(set(e) - set(T[tb]["enums"][col]))} fuera del CHECK de {src}')
    if not table:
        continue
    if table not in T:
        err('3-esquema', f'{name}: x-table {table} no existe en schema.sql')
        continue
    cols = T[table]['cols']
    for pn, pv in props.items():
        if pv.get('x-derived'):
            continue
        n_props += 1
        col = pn
        if ref_name(pv) in ('Money', 'ProviderMoney'):
            col = pn + '_minor'
        if col not in cols:
            err('3-esquema', f'{name}.{pn}: la columna {table}.{col} no existe')
            continue
        e = enum_of(pv)
        if e:
            n_enums += 1
            check = T[table]['enums'].get(col)
            if check is None:
                err('4-enums', f'{name}.{pn}: enum del OpenAPI sin CHECK en {table}.{col}')
            elif not set(e) <= set(check):
                err('4-enums', f'{name}.{pn}: {sorted(set(e) - set(check))} fuera del CHECK {table}.{col} {check}')
stats['propiedades del OpenAPI contrastadas con columnas'] = n_props
stats['enums del OpenAPI contrastados con CHECK'] = n_enums

# --------------------------------------------------------------------------- tablas canónicas y fuera del contrato
def canonical_tables(text):
    sec = text.split('## Tablas canónicas por módulo')[1].split('\n## ')[0]
    out = set()
    for line in sec.splitlines():
        if line.startswith('- ') and ':' in line:
            body = re.sub(r'\([^)]*\)', '', line.split(':', 1)[1])
            out.update(x.strip().strip('`') for x in body.split(',') if x.strip())
    return out


contract_text = open(P('docs', '01-contrato-de-nombres.md'), encoding='utf-8').read()
CANON = canonical_tables(contract_text)
for t in sorted(CANON - set(T)):
    err('5-tablas', f'tabla canónica {t} no existe en schema.sql')
extra = sorted(set(T) - CANON)
doc02 = DOC_TEXT.get(P('docs', '02-modelo-de-datos.md'), '')
doc01 = DOC_TEXT.get(P('docs', '01-contrato-de-nombres.md'), '')
listed02 = set(re.findall(r'^\| `([a-z_]+)`', doc02, re.M))
for t in sorted(set(T) - listed02):
    err('5-tablas', f'la tabla {t} de schema.sql no está en las tablas por módulo de docs/02')
for t in extra:
    if f'`{t}`' not in doc01:
        err('5-tablas', f'la tabla agregada {t} no figura en docs/01-contrato-de-nombres.md')
stats['tablas fuera del contrato'] = ', '.join(extra)

# --------------------------------------------------------------------------- 3 y 4. documentos contra el esquema
KNOWN_TABLES = set(CANON) | listed02
for d in DOCS:
    for m in re.finditer(r'(?:[Tt]abla(?:s)?(?: nueva| agregada)?|[Tt]able) `([a-z_]+)`', DOC_TEXT[d]):
        KNOWN_TABLES.add(m.group(1))
n_tab = n_col = n_list = 0
for d in DOCS:
    text = DOC_TEXT[d]
    name = rel(d)
    for m in re.finditer(r'`([a-z][a-z0-9_]*)`', text):
        tok = m.group(1)
        if tok in KNOWN_TABLES:
            n_tab += 1
            if tok not in T:
                err('3-esquema', f'{name}: la tabla `{tok}` no existe en schema.sql')
    for m in re.finditer(r'`([a-z_]+)\.([a-z_]+)`', text):
        tb, col = m.groups()
        tok = f'{tb}.{col}'
        if col in ('json', 'md', 'py', 'sql', 'sh', 'yaml'):
            continue  # nombre de archivo (settings.json)
        if tb in T and tok not in SETTINGS and not any(p.startswith(tok + '.') for p in PERMS):
            n_col += 1
            if col not in T[tb]['cols']:
                err('3-esquema', f'{name}: la columna `{tok}` no existe en schema.sql')
    # tablas de entidades: | `tabla` | col1, col2 (`a`/`b`), ... |
    if '/modulos/' in d:
        for m in re.finditer(r'^\| `([a-z_]+)` \| ([^|]+?) \|', text, re.M):
            tb, cols = m.groups()
            if tb not in T:
                continue
            for pm in re.finditer(r'([a-z_]+) \(((?:`[^`]+`\s*/\s*)+`[^`]+`)\)', cols):
                c, vals = pm.groups()
                v = re.findall(r'`([^`]+)`', vals)
                if c in T[tb]['enums']:
                    n_list += 1
                    if set(v) != set(T[tb]['enums'][c]):
                        err('4-enums', f'{name}: {tb}.{c} lista {v}; el CHECK dice {T[tb]["enums"][c]}')
            plain = re.sub(r'\([^)]*\)', '', cols)
            for item in plain.split(','):
                c = item.strip().strip('`').split(' ')[0]
                if re.fullmatch(r'[a-z_][a-z0-9_]*', c or ''):
                    n_col += 1
                    if c not in T[tb]['cols'] and c != 'id':
                        err('3-esquema', f'{name}: la tabla de entidades cita {tb}.{c}, que no existe')
    # listas `tabla.columna`: `a`, `b`, ...
    for m in re.finditer(r'`([a-z_]+)\.([a-z_]+)`:? *:? *((?:`[a-zA-Z0-9_]+`(?:, | y | o |/)?)+)', text):
        tb, c, vals = m.groups()
        if tb in T and c in T[tb]['enums']:
            n_list += 1
            v = re.findall(r'`([^`]+)`', vals)
            if set(v) != set(T[tb]['enums'][c]):
                err('4-enums', f'{name}: {tb}.{c} lista {v}; el CHECK dice {T[tb]["enums"][c]}')

# máquinas de estado (docs/03)
d03 = DOC_TEXT.get(P('docs', '03-maquinas-de-estado.md'), '')
for m in re.finditer(r'^## \d+\. `([a-z_]+)\.([a-z_]+)`\n(.*?)(?=^## |\Z)', d03, re.S | re.M):
    tb, c, body = m.groups()
    check = T.get(tb, {}).get('enums', {}).get(c)
    if check is None:
        err('4-enums', f'docs/03: {tb}.{c} no tiene CHECK')
        continue
    est = re.search(r'^Estados: (.*)$', body, re.M)
    listed = re.findall(r'`([^`]+)`', est.group(1).split('. Final')[0]) if est else []
    n_list += 1
    if set(listed) != set(check):
        err('4-enums', f'docs/03: {tb}.{c} lista {listed}; el CHECK dice {check}')
    used = set()
    for a, b in re.findall(r'^\s+(\[\*\]|\w+) --> (\[\*\]|\w+)', body, re.M):
        used.update({a, b})
    for r in re.finditer(r'^\| (—|[a-z_]+) \| ([a-z_]+) \|', body, re.M):
        used.update(x for x in r.groups() if x != '—')
    used.discard('[*]')
    for s in sorted(used - set(check)):
        err('4-enums', f'docs/03: {tb}.{c} usa el estado {s}, que no está en el CHECK')

# docs/01 copia cada CHECK de estados y tipos
for m in re.finditer(r'^- `([a-z_]+)\.([a-z_]+)`: ((?:`[^`]+`(?:, )?)+)', doc01, re.M):
    tb, c, vals = m.groups()
    v = re.findall(r'`([^`]+)`', vals)
    n_list += 1
    if tb not in T or c not in T[tb]['enums']:
        err('4-enums', f'docs/01: {tb}.{c} no tiene CHECK en schema.sql')
    elif v != T[tb]['enums'][c]:
        err('4-enums', f'docs/01: {tb}.{c} = {v}; el CHECK dice {T[tb]["enums"][c]}')
listed01 = set(re.findall(r'^- `([a-z_]+\.[a-z_]+)`:', doc01, re.M))
CURRENCY_COLS = {'currency', 'default_currency', 'fee_currency'}  # PEN/USD: una sola regla general en docs/01
for tb, info in T.items():
    for c in info['enums']:
        if c in CURRENCY_COLS:
            continue
        if f'{tb}.{c}' not in listed01:
            err('4-enums', f'docs/01 no lista los valores de {tb}.{c}')
stats['tablas citadas en docs revisadas'] = n_tab
stats['columnas citadas en docs revisadas'] = n_col
stats['listas de valores en docs revisadas'] = n_list

# --------------------------------------------------------------------------- 6. módulos y códigos
CODES = set(MODULE_CODES.values())
assert set(MODULE_CODES) == set(MODULE_KEYS)
doc01_mods = {}
for m in re.finditer(r'^\| (\w+) \| (\w+) \| ([A-Z]{3}) \|', doc01, re.M):
    doc01_mods[m.group(2)] = m.group(3)
for k, c in MODULE_CODES.items():
    if doc01_mods.get(k) != c:
        err('6-modulos', f'docs/01: la tabla de módulos no lista la clave {k} con el código {c} (dice {doc01_mods.get(k)})')
for k in set(doc01_mods) - set(MODULE_CODES):
    err('6-modulos', f'docs/01 lista la clave {k}, que el verificador no conoce (agregarla a MODULE_KEYS y MODULE_CODES)')
n_ops = 0
for path, ops in API['paths'].items():
    for method, op in ops.items():
        if method not in METHODS:
            continue
        n_ops += 1
        mod = op.get('x-module')
        if not path.startswith('/auth') and mod not in CODES:
            err('6-modulos', f'{method.upper()} {path}: x-module {mod!r} desconocido')
        perm = op.get('x-permission')
        if perm and path.startswith('/portal') and not perm.startswith('portal.'):
            err('6-modulos', f'{method.upper()} {path}: una operación del portal usa un permiso fuera de portal.* ({perm})')
        if perm and perm.startswith('portal.') and not path.startswith('/portal'):
            err('6-modulos', f'{method.upper()} {path}: un permiso portal.* solo se usa en /portal ({perm})')
for c in CODES:
    if not os.path.exists(P('docs', 'modulos', f'M-{c}.md')):
        err('6-modulos', f'falta docs/modulos/M-{c}.md')
stats['operaciones del OpenAPI con x-module revisado'] = n_ops
stats['módulos (clave/código)'] = ', '.join(f'{k}/{c}' for k, c in MODULE_CODES.items())

# --------------------------------------------------------------------------- resultado
for k, v in stats.items():
    print(f'  {k}: {v}')
if errors:
    print(f'\nRESULTADO: FALLA ({len(errors)} problemas)')
    for e in errors:
        print(' -', e)
    sys.exit(1)
print('\nRESULTADO: OK (permisos, ajustes, tablas, columnas y enums coherentes)')
sys.exit(0)
