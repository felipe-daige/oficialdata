---
status: em-andamento
atualizado: 2026-10-01
owner: OficialData
tags: [provedor, tjms, smokes]
---

# Evidência operacional — TJMS eproc

Ledger append-only.

## 2026-10-01 — Fase 1 da [expansão](../../produtos/monitoramento-processos/eproc-expansao-2026-10.md)

Sonda `assets-privados/smokes/eproc-expansao-20261001/smoke.php` pelo `EprocProvider` real, gate e
portal ligados **só na memória** do processo (config de produção intacta), `max_fichas=1`, UA Chrome
141 da config. Nada persistido, nenhum débito de cliente. HTML de cada resposta + `result.json` em
`assets-privados/smokes/eproc-expansao-20261001/artefatos/`.

| chamada | alvo | resposta da origem | custo |
|---|---|---|---|
| GET formulário, datacenter | — | `403` 520 b (`awselb/2.0`) nos 3 IPs do DNS, 1º e 2º, e nos hosts `-download` | R$ 0 |
| GET formulário, residencial | — | 1º `200` 42 KB com Turnstile; 2º `302` → `eproc2g-download.tjms.jus.br` (3/3), que dá `200` com imagem | R$ 0 |
| CNPJ INSS 1º | `29979036000140` | **1.000**, teto declarado no HTML, 1.000 `5…`, 1.000 com autor/réu; ficha `5000001-75.2025` 80 de 81 eventos (`eventos_publicos_parciais`), 15 prazos declarados, 7 docs públicos | 1 Turnstile, R$ 0,01 |
| CNPJ INSS 2º no host de entrada | idem | `retry` "relação não reconhecida" — POST no `eproc2g` devolve o formulário (sessão ficou no `-download`) | 1 imagem, R$ 0,015 |
| CNPJ INSS 2º no `-download` | idem | `nao_encontrado` (marcador real de vazio) | 1 imagem, R$ 0,015 |
| CNPJ BB 2º | `00000000000191` | `nao_encontrado` | 1 imagem, R$ 0,015 |
| Número 2º | `5000257-22.2026.8.12.0000` (DJEN) | Agravo de Instrumento, 3 eventos 1–3 | 1 imagem, R$ 0,015 |
| OAB 2º | `MS005738` | 1 processo (o mesmo agravo) | 1 imagem, R$ 0,015 |
| OAB 1º | `MS011972` | 520 processos (sem teto), 519 com autor/réu | 1 Turnstile, R$ 0,01 |
| Número 1º | `5000016-30.2026.8.12.0006` (DJEN) | 20 eventos 1–20, 2 prazos, 5 docs públicos | 1 Turnstile, R$ 0,01 |
| Ficha pelo `hash` fora da sessão | `5000005-74.2026.8.12.0014` | `200`, ficha completa, outra sessão residencial | R$ 0 |
| Documento público | evento 16 do `5000016-30` | `200` HTML, sem captcha | R$ 0 |

## 2026-10-01 — Fase 3: homologação e ativação autorizadas

Configuração final do código, gate habilitado apenas em memória durante a sonda; `max_fichas=1`. Depois dos resultados, ativação de produção por solicitação do usuário. Sem débito de cliente. Custo é estimativa configurada por captcha, sem conciliação de extrato/proxy. HTML e resultado integral em `assets-privados/smokes/eproc-expansao-20261001/fase3/`.

| Artefato (grau, tipo, alvo, horário UTC) | Status | Processos | Eventos na ficha amostrada | Custo |
|---|---|---|---|---|
| `tjms-primeiro-grau-documento-29979036000140-212940` | sucesso | 1000 | 80 | R$ 0.010 |
| `tjms-primeiro-grau-processo-50000163020268120006-212921` | sucesso | 1 | 20 | R$ 0.010 |
| `tjms-segundo-grau-documento-29979036000140-213037` | nao_encontrado | 0 | 0 | R$ 0.015 |
| `tjms-segundo-grau-processo-50002572220268120000-213014` | sucesso | 1 | 3 | R$ 0.015 |

27 testes / 147 asserções passaram. Catálogo, `pronta()` e roteamento conferidos após recarregar configuração; cards e-SAJ/eproc continuam separados.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/smokes/eproc-expansao-20261001` → `storage/app/arquivo-assets-20261015/historico-referencia/smokes/eproc-expansao-20261001`.

## 2026-11-22: reprova da API `processos-tjms-eproc-segundo-grau` (OK do Felipe)

| Medição | Resultado |
|---|---|
| CNPJ Estado de MS (`15412257000128`), 2º grau | `nao_encontrado` |
| Número `5000257-22.2026.8.12.0000`, 2º grau | `sucesso`; agravado **Banco C6 S.A.** |
| CNPJ Banco C6 (`31872495000172`), 2º grau | `nao_encontrado`, embora seja parte do agravo acima |
| CNPJ Banco C6, 1º grau (controle) | `sucesso`, **160** processos (`5000467-70.2026.8.12.0001`) |

Leitura: a busca por documento do 2º grau não acha parte que está no grau. A API segue fechada (venderia falso
"nada consta"); investigar a relação por documento do `eproc2g`. Gasto: 4 captchas (~R$ 0,06).
