#!/usr/bin/env python3
"""Regenera database/seeds/permissions.json desde api/openapi.yaml.
Conserva las descripciones existentes; los códigos nuevos quedan con descripción pendiente.
Uso: python3 tools/generar_permisos.py   (desde la raíz del kit; requiere pyyaml)"""
import json, pathlib, collections, yaml
root = pathlib.Path(__file__).resolve().parent.parent
spec = yaml.safe_load(open(root / "api/openapi.yaml", encoding="utf-8"))
dest = root / "database/seeds/permissions.json"
old = {p["code"]: p for p in json.load(open(dest, encoding="utf-8"))["permissions"]} if dest.exists() else {}
count = collections.Counter(); modules = {}
for path, item in spec["paths"].items():
    for method, op in item.items():
        if method not in ("get", "post", "put", "patch", "delete") or "x-permission" not in op: continue
        code = op["x-permission"]; count[code] += 1
        modules.setdefault(code, (op.get("x-module"), "portal" if path.startswith("/portal") else "staff"))
perms = []
for code in sorted(count):
    mk, ent, act = code.split(".", 2)
    prev = old.get(code, {})
    perms.append({"code": code, "module_key": mk, "module": prev.get("module") or modules[code][0], "entity": ent,
                  "action": act, "description": prev.get("description") or "PENDIENTE: describir",
                  "scope": prev.get("scope") or modules[code][1], "operations": count[code]})
json.dump({"generated_from": "api/openapi.yaml", "count": len(perms), "permissions": perms},
          open(dest, "w", encoding="utf-8"), ensure_ascii=False, indent=2)
pend = sum(1 for p in perms if p["description"].startswith("PENDIENTE"))
print(f"{len(perms)} permisos escritos en {dest.relative_to(root)}; {pend} sin descripción.")
