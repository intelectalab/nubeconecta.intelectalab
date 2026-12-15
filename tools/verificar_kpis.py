#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""Valida database/seeds/kpis.json y el catálogo de docs/14-indicadores.md.

Uso:
  python3 tools/verificar_kpis.py            # valida (por defecto)
  python3 tools/verificar_kpis.py render     # reescribe el catálogo de docs/14 entre marcadores

Comprueba:
 1. JSON válido; códigos únicos con formato KPI-<GRP>-NN y prefijo coherente con el grupo; al menos 50
    indicadores y los 8 grupos de docs/00 §27 (al menos 3 indicadores por grupo).
 2. unit, direction, frequency y dimensions dentro de los CHECK de kpi_definitions en schema.sql; un
    indicador en dinero tiene la dimensión currency.
 3. Fórmula: toda referencia tabla.columna existe en schema.sql (o es una key de settings.json); `sources`
    es exactamente el conjunto de columnas que cita la fórmula; los KPI-… citados existen.
 4. target_setting_key existe en settings.json y es dashboard.targets.*; toda key dashboard.targets.* se usa.
 5. detail_screen existe en el inventario de docs/07-pantallas.md y en algún docs/modulos/M-*.md.
 6. El bloque entre <!-- kpi-catalog:start --> y <!-- kpi-catalog:end --> de docs/14 es idéntico al generado.
"""
import json
import pathlib
import re
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent
SRC = ROOT / 'database' / 'seeds' / 'kpis.json'
DOC = ROOT / 'docs' / '14-indicadores.md'
START, END = '<!-- kpi-catalog:start -->', '<!-- kpi-catalog:end -->'
PREFIX = {'commercial': 'COM', 'crm': 'CRM', 'finance': 'FIN', 'collections': 'COB', 'operations': 'OPE',
          'support': 'SOP', 'complaints': 'REC', 'web': 'WEB'}
GROUP_ES = {'commercial': 'Comercial', 'crm': 'CRM', 'finance': 'Finanzas', 'collections': 'Cobranza',
            'operations': 'Operación', 'support': 'Soporte', 'complaints': 'Reclamos', 'web': 'Web'}
UNIT_ES = {'money': 'dinero', 'count': 'cantidad', 'percent': 'porcentaje', 'days': 'días', 'hours': 'horas',
           'minutes': 'minutos', 'score': 'puntaje 1–5'}
DIR_ES = {'up': 'sube', 'down': 'baja'}
FREQ_ES = {'intraday': 'durante el día (dashboard.calculation.intraday_minutes)',
           'daily': 'diaria (dashboard.calculation.daily_time)',
           'monthly': 'mensual, al cierre (dashboard.calculation.daily_time del día 1)'}
DIM_ES = {'brand': 'marca', 'currency': 'moneda', 'product_category': 'categoría', 'owner': 'responsable'}


def parse_schema():
    text = re.sub(r'--[^\n]*', '', (ROOT / 'database' / 'schema.sql').read_text(encoding='utf-8'))
    tables = {}
    for m in re.finditer(r'CREATE TABLE (\w+)\s*\((.*?)\n\);', text, re.S):
        name, body = m.groups()
        cols = set()
        for line in body.split('\n'):
            w = line.strip().split()
            if w and w[0].upper() not in ('CONSTRAINT', 'CHECK', 'UNIQUE', 'PRIMARY', 'FOREIGN', 'EXCLUDE') and re.fullmatch(r'[a-z_][a-z0-9_]*', w[0]):
                cols.add(w[0])
            for c in re.findall(r',\s*([a-z_][a-z0-9_]*)\s+(?:timestamptz|uuid|integer|text)', line):
                cols.add(c)
        tables[name] = {'cols': cols, 'body': body}
    for m in re.finditer(r'ALTER TABLE (\w+) ADD COLUMN (?:IF NOT EXISTS )?(\w+)', text):
        tables[m.group(1)]['cols'].add(m.group(2))
    return tables


def check_list(body, col):
    m = re.search(col + r"\s+text[^\n]*CHECK \(" + col + r" IN \(([^)]*)\)", body)
    if m:
        return re.findall(r"'([^']*)'", m.group(1))
    m = re.search(r"CHECK \(" + col + r" <@ ARRAY\[([^\]]*)\]", body)
    return re.findall(r"'([^']*)'", m.group(1)) if m else []


def refs(text):
    return re.findall(r'(?<![\w.])([a-z_][a-z0-9_]*)\.([a-z_][a-z0-9_]*)(?![\w(])', text)


def render(data, settings_desc):
    out = []
    ks = data['kpis']
    out.append('| Código | Indicador | Grupo | Unidad | Dirección | Frecuencia | Meta por defecto | Detalle |')
    out.append('|---|---|---|---|---|---|---|---|')
    for k in ks:
        tgt = f"`{k['target_setting_key']}`" if k['target_setting_key'] else '—'
        out.append(f"| {k['code']} | {k['name']} | {GROUP_ES[k['group']]} | {UNIT_ES[k['unit']]} | {DIR_ES[k['direction']]} | "
                   f"`{k['frequency']}` | {tgt} | {k['detail_screen']} |")
    for g in PREFIX:
        gk = [k for k in ks if k['group'] == g]
        out.append('')
        out.append(f"### {GROUP_ES[g]} (`{g}`, {len(gk)} indicadores)")
        for k in gk:
            out.append('')
            out.append(f"#### {k['code']} · {k['name']}")
            out.append('')
            out.append(f"- **Nombre en inglés:** {k['name_en']}")
            out.append(f"- **Definición:** {k['definition']}")
            out.append('- **Fórmula:**')
            out.append('')
            out.append('  ```text')
            out.append('  ' + k['formula'])
            out.append('  ```')
            out.append('')
            src = ', '.join(f'`{s}`' for s in k['sources']) or 'otros indicadores del catálogo'
            out.append(f"- **Fuente:** {src}")
            out.append(f"- **Unidad y dirección deseada:** {UNIT_ES[k['unit']]} (`{k['unit']}`); {DIR_ES[k['direction']]} (`{k['direction']}`)")
            out.append(f"- **Frecuencia de cálculo:** `{k['frequency']}`, {FREQ_ES[k['frequency']]}")
            dims = ', '.join(f"{DIM_ES[d]} (`{d}`)" for d in k['dimensions'])
            out.append(f"- **Dimensiones de filtro:** periodo{', ' + dims if dims else ''}")
            if k['target_setting_key']:
                meta = f"`kpi_targets` por marca y periodo; si no hay, `{k['target_setting_key']}` ({settings_desc[k['target_setting_key']]})"
            else:
                meta = '`kpi_targets` por marca y periodo; sin meta por defecto en el centro de configuración'
            out.append(f"- **Meta administrable:** {meta}")
            out.append(f"- **Detalle:** {k['detail_screen']} · {k['detail_filter']}")
    return '\n'.join(out)


def main():
    cmd = sys.argv[1] if len(sys.argv) > 1 else 'validate'
    errors = []
    try:
        data = json.loads(SRC.read_text(encoding='utf-8'))
    except Exception as e:  # JSON inválido
        print(f'FALLA: kpis.json no es JSON válido: {e}')
        return 1
    settings = {s['key']: s for s in json.loads((ROOT / 'database' / 'seeds' / 'settings.json').read_text(encoding='utf-8'))['settings']}
    settings_desc = {k: ('null: por definir' if v['default'] is None and v['requires_definition'] else
                         ('null: ' + v.get('notes', '').split('.')[0].strip() if v['default'] is None else f"defecto {v['default']}"))
                     for k, v in settings.items()}
    T = parse_schema()
    ks = data.get('kpis', [])
    codes = [k.get('code') for k in ks]
    body = T.get('kpi_definitions', {}).get('body', '')
    allowed = {c: check_list(body, c) for c in ('kpi_group', 'unit', 'direction', 'frequency', 'dimensions')}
    for c, v in allowed.items():
        if not v:
            errors.append(f'schema.sql: kpi_definitions.{c} sin CHECK')
    dup = sorted({c for c in codes if codes.count(c) > 1})
    if dup:
        errors.append(f'códigos repetidos: {dup}')
    if len(ks) < 50:
        errors.append(f'se esperan al menos 50 indicadores; hay {len(ks)}')
    for g in PREFIX:
        n = sum(1 for k in ks if k.get('group') == g)
        if n < 3:
            errors.append(f'el grupo {g} tiene {n} indicadores (mínimo 3)')
    used_targets = set()
    screens = (ROOT / 'docs' / '07-pantallas.md').read_text(encoding='utf-8')
    mods = '\n'.join(p.read_text(encoding='utf-8') for p in (ROOT / 'docs' / 'modulos').glob('M-*.md'))
    req = ['code', 'group', 'name', 'name_en', 'definition', 'formula', 'sources', 'unit', 'direction', 'frequency',
           'dimensions', 'target_setting_key', 'detail_screen', 'detail_filter']
    for k in ks:
        c = k.get('code')
        miss = [f for f in req if f not in k]
        if miss:
            errors.append(f'{c}: faltan campos {miss}')
            continue
        if not re.fullmatch(r'KPI-(COM|CRM|FIN|COB|OPE|SOP|REC|WEB)-\d{2}', c or ''):
            errors.append(f'{c}: formato de código inválido')
        elif PREFIX.get(k['group']) != c[4:7]:
            errors.append(f'{c}: el prefijo no corresponde al grupo {k["group"]}')
        for f in ('group', 'unit', 'direction', 'frequency'):
            col = 'kpi_group' if f == 'group' else f
            if k[f] not in allowed[col]:
                errors.append(f'{c}: {f} = {k[f]!r} fuera del CHECK {allowed[col]}')
        if not set(k['dimensions']) <= set(allowed['dimensions']):
            errors.append(f'{c}: dimensiones fuera del CHECK: {sorted(set(k["dimensions"]) - set(allowed["dimensions"]))}')
        if k['unit'] == 'money' and 'currency' not in k['dimensions']:
            errors.append(f'{c}: indicador en dinero sin la dimensión currency')
        found = set()
        for tb, col in refs(k['formula']):
            tok = f'{tb}.{col}'
            if tb in T:
                if col in T[tb]['cols']:
                    found.add(tok)
                elif not any(s.startswith(tok) for s in settings):
                    errors.append(f'{c}: la fórmula cita {tok}, que no existe en schema.sql ni en settings.json')
        if sorted(found) != sorted(k['sources']):
            errors.append(f'{c}: sources no coincide con las columnas de la fórmula (sobran {sorted(set(k["sources"]) - found)}, faltan {sorted(found - set(k["sources"]))})')
        for txt in (k['formula'], k['definition']):
            for tok in re.findall(r'(?<![\w.])((?:dashboard|sales|complaints|domains|helpdesk|inventory|web_connector)(?:\.[a-z_][a-z0-9_]*){2,})', txt):
                if tok not in settings:
                    errors.append(f'{c}: cita la key {tok}, que no existe en settings.json')
        for ref in re.findall(r'KPI-[A-Z]{3}-\d{2}', k['formula']):
            if ref not in codes:
                errors.append(f'{c}: la fórmula cita {ref}, que no existe')
        t = k['target_setting_key']
        if t is not None:
            used_targets.add(t)
            if t not in settings:
                errors.append(f'{c}: target_setting_key {t} no existe en settings.json')
            elif not t.startswith('dashboard.targets.'):
                errors.append(f'{c}: target_setting_key debe ser dashboard.targets.*')
        ds = k['detail_screen']
        if f'| {ds} |' not in screens:
            errors.append(f'{c}: la pantalla de detalle {ds} no está en docs/07-pantallas.md')
        if f'### {ds} ' not in mods:
            errors.append(f'{c}: la pantalla de detalle {ds} no tiene sección en docs/modulos/M-*.md')
    for s in settings:
        if s.startswith('dashboard.targets.') and s not in used_targets:
            errors.append(f'settings.json: {s} no es la meta de ningún indicador')
    block = render(data, settings_desc)
    if cmd == 'render':
        text = DOC.read_text(encoding='utf-8')
        DOC.write_text(text.split(START)[0] + START + '\n' + block + '\n' + END + text.split(END)[1], encoding='utf-8')
        print(f'docs/14: catálogo de {len(ks)} indicadores regenerado.')
    else:
        text = DOC.read_text(encoding='utf-8') if DOC.exists() else ''
        if START not in text or END not in text:
            errors.append('docs/14-indicadores.md: faltan los marcadores del catálogo')
        elif text.split(START)[1].split(END)[0].strip() != block.strip():
            errors.append('docs/14-indicadores.md: el catálogo no coincide con kpis.json (ejecutar: python3 tools/verificar_kpis.py render)')
    if errors:
        print('FALLA')
        for e in errors:
            print(' -', e)
        return 1
    by = {g: sum(1 for k in ks if k['group'] == g) for g in PREFIX}
    print(f'OK: {len(ks)} indicadores en 8 grupos {by}; fórmulas contra schema.sql, metas contra settings.json, '
          f'pantallas de detalle y catálogo de docs/14 coherentes.')
    return 0


if __name__ == '__main__':
    sys.exit(main())
