# Verificaciones del kit de desarrollo (no requieren el código de la aplicación)
.PHONY: verify schema coherence settings kpis backlog openapi
verify: schema coherence settings kpis backlog openapi
schema:
	bash database/verificar_schema.sh
coherence:
	python3 tools/verificar_coherencia.py
settings:
	python3 database/seeds/settings_table.py validate
kpis:
	python3 tools/verificar_kpis.py
backlog:
	python3 tools/verificar_backlog.py
openapi:
	python3 -m openapi_spec_validator api/openapi.yaml
