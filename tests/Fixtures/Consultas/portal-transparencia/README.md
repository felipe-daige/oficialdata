# Fixtures — API oficial da CGU (Portal da Transparência)

Payloads reais capturados no recon de 2026-09-03 (custo R$ 0), para o provider nativo
`PortalTransparenciaProvider`. Contrato e alvos em
`docs/superpowers/specs/2026-09-03-portal-transparencia-nativo-design.md` §3.

| Arquivo | Endpoint | Alvo | Nota |
|---|---|---|---|
| `ceis-positivo.json`      | `/ceis`               | CNPJ 26427482000154 | página 1 de ≥45 sanções (15/página) |
| `cnep-positivo.json`      | `/cnep`               | CNPJ 10435582000192 | 10 punições; item traz `valorMulta` no topo |
| `cepim-positivo.json`     | `/cepim`              | CNPJ 01002877000184 | param é `cnpjSancionado`; sem datas/`sancao` |
| `leniencia-positivo.json` | `/acordos-leniencia`  | CNPJ 05144757000172 | alvo aparece em `sancoes[]`, não no topo |
| `ceis-vazio.json`         | `/ceis`               | CNPJ inexistente    | `[]` — mesmo shape de "nada consta" |
