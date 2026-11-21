---
status: em-andamento
atualizado: 2026-10-01
owner: OficialData
tags: [provedor, tjse, smokes]
---

# Evidência operacional — TJSE eproc

Ledger append-only.

## 2026-10-01 — Fase 1 da [expansão](../../produtos/monitoramento-processos/eproc-expansao-2026-10.md)

Sonda `assets-privados/smokes/eproc-expansao-20261001/smoke.php` pelo `EprocProvider` real, gate e
portal ligados **só na memória** do processo (config de produção intacta), `max_fichas=1`, UA Chrome
141 da config. Nada persistido, nenhum débito de cliente. HTML de cada resposta + `result.json` em
`assets-privados/smokes/eproc-expansao-20261001/artefatos/`.

| chamada | alvo | resposta da origem | custo |
|---|---|---|---|
| GET formulário, datacenter | — | `405` 2.495 b, AWS WAF challenge, nos 2 nós; idem hosts `-down` | R$ 0 |
| GET formulário, residencial | — | `302` → `eproc{1,2}g-down.tjse.jus.br` (3/3), `200` 42 KB com Turnstile | R$ 0 |
| CNPJ INSS 1º e 2º no host de entrada | `29979036000140` | `retry` "relação não reconhecida" nos dois — formulário de volta | 2 Turnstile, R$ 0,02 |
| CNPJ INSS 1º no `-down` | idem | **631** processos (sem teto), 626 `5…` + 5 `0…`, 630 com autor/réu; ficha 35 eventos 1–35, 5 prazos, 2 docs públicos | 1 Turnstile, R$ 0,01 |
| CNPJ INSS 2º no `-down` | idem | `nao_encontrado` | 1 Turnstile, R$ 0,01 |
| CNPJ BB 2º | `00000000000191` | `nao_encontrado` | 1 Turnstile, R$ 0,01 |
| OAB 1º | `SE008398` | **1.000**, teto declarado; ficha 37 de 39 eventos (`eventos_publicos_parciais`), 6 prazos | 1 Turnstile, R$ 0,01 |
| OAB 2º | `SE008398` | `nao_encontrado` | 1 Turnstile, R$ 0,01 |
| Número 1º | `0000082-25.2026.8.25.0074` (DJEN, `0…` nativo) | Recurso Inominado Cível, 33 eventos 1–33 | 1 Turnstile, R$ 0,01 |
| Ficha pelo `hash` fora da sessão | `5001017-03.2026.8.25.0034` | `200` mas é o **formulário** — ficha exige a sessão do captcha | R$ 0 |
| Documento público | evento 24 (SENT1) | `200` HTML, sem captcha | R$ 0 |

## 2026-10-01 — Fase 3: homologação e ativação autorizadas

Configuração final do código, gate habilitado apenas em memória durante a sonda; `max_fichas=1`. Depois dos resultados, ativação de produção por solicitação do usuário. Sem débito de cliente. Custo é estimativa configurada por captcha, sem conciliação de extrato/proxy. HTML e resultado integral em `assets-privados/smokes/eproc-expansao-20261001/fase3/`.

| Artefato (grau, tipo, alvo, horário UTC) | Status | Processos | Eventos na ficha amostrada | Custo |
|---|---|---|---|---|
| `tjse-primeiro-grau-documento-29979036000140-213108` | sucesso | 632 | 35 | R$ 0.010 |
| `tjse-primeiro-grau-processo-00000822520268250074-213052` | sucesso | 1 | 33 | R$ 0.010 |

27 testes / 147 asserções passaram. Catálogo, `pronta()` e roteamento conferidos após recarregar configuração; cards e-SAJ/eproc continuam separados.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/smokes/eproc-expansao-20261001` → `storage/app/arquivo-assets-20261015/historico-referencia/smokes/eproc-expansao-20261001`.

## 2026-11-01 — classificação documental PF do kit

Fonte eproc 1º aceita PF, mas as provas examinadas são CNPJ/OAB/número. Positivo CPF não localizado; não estender resultados ao 2º grau nem a processos restritos. Host de download, sessão e captcha permanecem requisitos próprios, sem novo teste nesta revisão.

Referências: [contrato eproc](eproc.md) e [ledger](eproc-smokes.md). Revisão local; nenhuma nova chamada/consulta/emissão ou gasto. Preset PF não foi habilitado.

## 2026-11-02 — positivo por CPF no eproc de 1º grau, em laço fechado

A busca por CPF devolveu **o mesmo auto** publicado no DJEN (`5000246-35.2026.8.25.0063`, 1ª Vara
Cível e Criminal): `tjse_eproc_primeiro_grau` passou a atender CPF. O sistema próprio de 2º grau
continua fora desta fonte.

Método: parte PF de processo cível publicado no **DJEN do CNJ** (`comunicaapi.pje.jus.br`, campo
`destinatarios` com o número CNJ), nome raro escolhido à mão e resolvido em CPF pela nossa fonte
`busca_cpf_por_nome`. Classe criminal, família, infância e interdição ficaram fora do sorteio. CPF e
nome ficam na evidência privada `assets-privados/varredura-pf-20261102/`; aqui só o CNJ, que é
público. Autorização do Felipe em 02/11/2026, inclusive para o custo de captcha.
