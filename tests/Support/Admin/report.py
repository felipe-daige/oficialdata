"""Consolida execuções reais e retestes, sem publicar cookies, senhas ou traces."""
import datetime
import hashlib
import json
from pathlib import Path
import re
import subprocess

root = Path(subprocess.check_output(
    ["node", "--input-type=module", "-e",
     "import { evidenciasAdmin } from './tests/Frontend/support/caminhos.mjs'; console.log(evidenciasAdmin())"],
    cwd=Path(__file__).resolve().parents[3], text=True,
).strip())


def records(filename):
    result = []
    for line in (root / filename).read_text().splitlines():
        try:
            result.append(json.loads(line))
        except json.JSONDecodeError:
            continue
    return result


journeys = {}
for filename in ["journeys-clean-final.log", "journeys-review-final.log", "journeys-whatsapp-review-final.log"]:
    for record in records(filename):
        if "id" in record:
            journeys[(record["id"], record["case"])] = dict(record, source_log=filename)
assert len(journeys) == 80 and all(r["passed"] for r in journeys.values())

matrix = {}
for filename in ["matrix-final.log", "matrix-retry-final.log"]:
    for record in records(filename):
        if "name" not in record:
            continue
        record["passed"] = not any(record.get(k) for k in ["error", "problem", "js", "http"])
        record["capture"] = f"{record['name']}-{record['width']}-{record['theme']}.png"
        matrix[(record["name"], record["width"], record["theme"])] = dict(record, source_log=filename)
assert len(matrix) == 84 and all(r["passed"] for r in matrix.values())

internal = json.loads((root / "internal.json").read_text())
assert len(internal) == 164
assert not any(any(r.get(k) for k in ["error", "problem", "errors", "responses"]) for r in internal)
state = json.loads((root / "state-assertions.json").read_text())
assert state["total"] == 44 and all(r["passed"] for r in state["checks"])
marketing = json.loads((root / "marketing.json").read_text())
central = json.loads((root / "central-kpis.json").read_text())
contrast = json.loads((root / "accessibility.json").read_text())
assert len(marketing) == 12 and all(r["passed"] for r in marketing)
assert len(central) == 4 and all(r["passed"] for r in central)
assert len(contrast) == 14 and all(not r["contrast"]["bad"] for r in contrast)
assert "Error" not in (root / "accessibility-final.log").read_text()

regressions = (root / "regressions-final.log").read_text()
assert "FALHOU:" not in regressions
totals = re.findall(r"Tests:\s+(\d+) passed \((\d+) assertions\)", regressions)
assert len(totals) == 72 and sum(int(r[0]) for r in totals) == 611
assert "54 passed (238 assertions)" in (root / "review-final.log").read_text()
assert "pass 13" in (root / "frontend-final.log").read_text()
assert "fail 0" in (root / "frontend-final.log").read_text()
assert "PASS" in (root / "pint-complete.log").read_text()
assert "PASS" in (root / "pint-last.log").read_text()
assert "built in" in (root / "build-final.log").read_text()
routes = json.loads((root / "routes-production-final.json").read_text())
assert len(routes) == 106
baseline = json.loads((root / "routes-before.json").read_text())
old = {(r["method"], r["uri"]) for r in baseline if r["uri"].startswith("app/admin")}
new = {(r["method"], r["uri"]) for r in routes}
assert len(old) == 102 and not old - new

contexts = json.loads((root / "contexts-final.json").read_text())
assert len(contexts) == 8 and all(r["passed"] for r in contexts)
captures = {r["capture"] for r in [*journeys.values(), *matrix.values(), *internal]}
captures.update(r["capture"] for r in central)
captures.update(r["capture"] for r in contexts)
captures.update(c for r in marketing for c in r["captures"])
artifacts = []
for name in sorted(captures):
    file = root / name
    assert file.is_file(), name
    artifacts.append({"file": name, "sha256": hashlib.sha256(file.read_bytes()).hexdigest()})
manifest = Path("public/build/manifest.json")
for entry in json.loads(manifest.read_text()).values():
    assert (manifest.parent / entry["file"]).is_file()
    for asset in entry.get("css", []) + entry.get("assets", []):
        assert (manifest.parent / asset).is_file()

(root / "journeys-accepted.json").write_text(json.dumps(list(journeys.values()), indent=2, ensure_ascii=False))
(root / "matrix-accepted.json").write_text(json.dumps(list(matrix.values()), indent=2, ensure_ascii=False))
(root / "captures-index.json").write_text(json.dumps(artifacts, indent=2))
report = {
    "status": "concluido",
    "generated_at_utc": datetime.datetime.now(datetime.timezone.utc).isoformat(),
    "revision": subprocess.check_output(["git", "rev-parse", "HEAD"], text=True).strip(),
    "scope": "Redesign administrativo e ajustes pedidos em Central, Marketing, indicadores e WhatsApp",
    "environment": {"network": "admin-redesign-e2e (internal)", "http_database": "oficialdata_test_admin_e2e", "pest_database": "oficialdata_admin_redesign_test", "external_effects": "Evolution simulado na borda; demais acessos bloqueados; sem worker/scheduler"},
    "accepted": {"journeys": 80, "main_visual_combinations": 84, "internal_pages": 164, "marketing_combinations": 12, "central_shortcuts": 4, "persisted_invariants": 44, "contrast_samples": 14, "regressions": 611, "assertions": 2414, "focused_retests": 54, "focused_assertions": 238, "frontend": 13, "pint_files": 42, "pint_last_files": 3, "build": True, "production_admin_routes": 106, "previous_routes_preserved": 102},
    "context_review_captures": 8,
    "viewports": [320, 390, 768, 1024, 1440, 1920],
    "themes": ["light", "dark"],
    "manifest_sha256": hashlib.sha256(manifest.read_bytes()).hexdigest(),
    "evidence": ["journeys-accepted.json", "matrix-accepted.json", "internal.json", "inventory.json", "state-assertions.json", "captures-index.json", "contexts-final.json", "production-smoke.json", "scale.json", "review-sheets/"],
    "retests": "Tentativas originais preservadas. Retestes corrigem abertura dos filtros no runner e confirmam timeout pontual de Sistema/envio móvel sob concorrência. O resultado aceito identifica seu log de origem; contagens de reteste não são somadas como casos distintos.",
    "review": "Código e capturas revistos após os últimos ajustes de fonte, saldo, contexto, topbar e largura móvel. Painéis, formulários, desktop/celular e ambos os temas inspecionados; build e smoke HTTPS conferidos.",
    "limitations": ["Headless; sem aparelho físico.", "Bordas simuladas não homologam provedores ou pagamentos externos.", "29 falhas comerciais anteriores em Entitlements, reproduzidas sem a otimização deste redesign; comparar entitlements-baseline.log e final-service-regressions.log. A suíte ampliada não foi declarada verde.", "Cookies, credenciais, traces e backups são privados; não compartilhar o diretório integral."]
}
(root / "relatorio.json").write_text(json.dumps(report, indent=2, ensure_ascii=False))
print(json.dumps(report["accepted"], ensure_ascii=False))
