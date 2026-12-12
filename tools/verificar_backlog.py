#!/usr/bin/env python3
"""Verifica backlog/backlog_jira.csv y regenera backlog.md y backlog.json.
Comprueba BOM, CRLF y columnas; rechaza tiempos, estimaciones, story points, sprints y responsables o programadores asignados.
Uso: python3 tools/verificar_backlog.py   (desde la raíz del kit)"""
import csv, io, json, re, sys, pathlib, collections
root = pathlib.Path(__file__).resolve().parent.parent
src = root / "backlog" / "backlog_jira.csv"
errors = []
# Formato de importación a Jira: UTF-8 con BOM, filas terminadas en CRLF y solo las columnas del kit.
raw_bytes = src.read_bytes()
if not raw_bytes.startswith(b"\xef\xbb\xbf"):
    errors.append("backlog_jira.csv debe estar en UTF-8 con BOM")
raw = raw_bytes.decode("utf-8-sig")
rows = list(csv.DictReader(io.StringIO(raw, newline="")))
_buf = io.StringIO()
csv.writer(_buf, lineterminator="\r\n").writerows([list(rows[0].keys())] + [list(r.values()) for r in rows] if rows else [])
if _buf.getvalue() != raw:
    errors.append("backlog_jira.csv debe terminar cada fila en CRLF (formato csv estándar, sin líneas en blanco)")
COLUMNS = ["Issue Id", "Issue Type", "Summary", "Description", "Parent", "Labels", "Priority"]
header = list(rows[0].keys()) if rows else []
# Sin tiempos, estimaciones, story points, sprints ni responsables o programadores asignados (CLAUDE.md, regla 15).
BANNED_COL = re.compile(r"estimat|estimaci|story ?points?|puntos|sprint|assignee|asignad|responsable|programador|developer|"
                        r"desarrollador|reporter|owner|hora|hour|time ?spent|tiempo|due ?date|vencimiento|remaining|duraci", re.I)
for c in header:
    if BANNED_COL.search(c):
        errors.append(f"columna prohibida en el backlog (estimación, tiempo o asignación): {c!r}")
    elif c not in COLUMNS:
        errors.append(f"columna fuera del formato del kit: {c!r}")
if [c for c in header if c in COLUMNS] != COLUMNS:
    errors.append(f"columnas esperadas en este orden: {COLUMNS}")
BANNED_TXT = [r"story ?points?", r"puntos de historia", r"\bsprints?\b", r"estimaci[oó]n", r"\bestimate\b",
              r"\bestimad[oa]s?\s+(en|de)\s+(horas|d[ií]as|semanas|puntos)", r"horas estimadas", r"tiempo estimado",
              r"\bduraci[oó]n estimada", r"(horas|d[ií]as|semanas)[ -](hombre|persona)", r"\besfuerzo\b",
              r"\b\d+(?:[.,]\d+)?\s*(h|hrs?|horas?|d[ií]as?|semanas?)\s+(de\s+)?(desarrollo|programaci[oó]n|trabajo|esfuerzo|implementaci[oó]n)",
              r"\basignad[oa]s?\s+a\s*:", r"\bassignee\b", r"\bprogramador(a|es|as)?\b", r"\bdesarrollador(a|es|as)?\s+(asignad|responsable)",
              r"\bresponsable\s*:", r"\bpoints?\s*:", r"\bfase-"]
ids = [r["Issue Id"] for r in rows]
dup = [k for k, v in collections.Counter(ids).items() if v > 1]
if dup: errors.append(f"Issue Id repetidos: {dup}")
epics = {r["Issue Id"]: r for r in rows if r["Issue Type"] == "Epic"}
stories = [r for r in rows if r["Issue Type"] == "Story"]
mods = {"Shared","Identity","Settings","Brands","Customers","Sales","Catalog","Providers","Services","ServiceMap",
        "Inventory","Cloud","Domains","Mail","Saas","Contracts","Orders","Billing","Finance","Helpdesk","Work",
        "Vault","Monitoring","Automation","WebConnector","Assistant","Complaints","Tenancy","Platform","Dashboard","Portal","Integrations","Operations","Migration"}
for r in rows:
    if r["Issue Type"] not in ("Epic", "Story"): errors.append(f"{r['Issue Id']}: tipo inválido")
    lab = r["Labels"].split()
    if len(lab) != 2 or not re.fullmatch(r"bloque-[A-I]", lab[0]) or lab[1] not in mods:
        errors.append(f"{r['Issue Id']}: etiquetas inválidas {r['Labels']!r}")
    if r["Priority"] not in ("Highest", "High", "Medium", "Low"): errors.append(f"{r['Issue Id']}: prioridad inválida")
    txt = (r["Summary"] + " " + r["Description"]).lower()
    for w in BANNED_TXT:
        m = re.search(w, txt)
        if m: errors.append(f"{r['Issue Id']}: contiene tiempos, estimaciones o asignaciones ('{m.group(0)}')")
    for c in header:
        if c not in COLUMNS and (r.get(c) or "").strip():
            errors.append(f"{r['Issue Id']}: valor en columna no permitida {c!r}")
for s in stories:
    if s["Parent"] not in epics: errors.append(f"{s['Issue Id']}: épica padre inexistente")
    d = s["Description"]
    if not d.startswith("Como ") or "Criterios de aceptación:" not in d:
        errors.append(f"{s['Issue Id']}: descripción sin formato de historia")
    if d.count("\n- ") < 1: errors.append(f"{s['Issue Id']}: sin criterios")
docs_txt = "\n".join(f.read_text(encoding="utf-8") for f in (root / "docs" / "modulos").glob("M-*.md"))
sin_cita = [s["Summary"] for s in stories if s["Summary"] not in docs_txt]
if sin_cita: errors.append(f"Historias no citadas en ningún docs/modulos/M-*.md: {sin_cita}")
titles = collections.Counter(s["Summary"] for s in stories)
rep = [t for t, n in titles.items() if n > 1]
if rep: errors.append(f"Títulos de historia repetidos: {rep}")
# Salidas
out = []
for e in epics.values():
    out.append({"id": e["Issue Id"], "type": "epic", "title": e["Summary"], "labels": e["Labels"].split(),
                "stories": [{"id": s["Issue Id"], "title": s["Summary"], "priority": s["Priority"],
                             "description": s["Description"]} for s in stories if s["Parent"] == e["Issue Id"]]})
json.dump(out, open(root / "backlog" / "backlog.json", "w", encoding="utf-8"), ensure_ascii=False, indent=2)
md = ["# Backlog", "", "Generado desde `backlog_jira.csv` con `tools/verificar_backlog.py`. Sin estimaciones: el ingeniero a cargo las define.", "",
      f"{len(epics)} épicas y {len(stories)} historias, etiquetadas por bloque de construcción (A–I, ver docs/00 sección 13) y módulo.", ""]
for e in sorted(out, key=lambda x: (x["labels"][0], x["title"])):
    md.append(f"## {e['title']} · `{' '.join(e['labels'])}`"); md.append("")
    for s in e["stories"]:
        md.append(f"### {s['id']} · {s['title']} ({s['priority']})"); md.append("")
        md.append(s["description"]); md.append("")
(root / "backlog" / "backlog.md").write_text("\n".join(md), encoding="utf-8")
print(f"Épicas: {len(epics)} · Historias: {len(stories)}")
print("Por bloque:", dict(sorted(collections.Counter(r['Labels'].split()[0] for r in stories).items())))
if errors:
    print("ERRORES:"); [print(" -", e) for e in errors]; sys.exit(1)
print("OK: backlog válido; backlog.md y backlog.json regenerados.")
