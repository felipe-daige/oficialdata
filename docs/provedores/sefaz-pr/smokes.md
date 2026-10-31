---
status: em-andamento
atualizado: 2026-10-31
owner: OficialData
tags: [provedor, evidencias, sefaz-pr]
---

# SEFA-PR — provas e smokes

[Visão geral](README.md) · [Contrato da CND estadual](certidao-debitos.md)

Ledger **append-only**: uma linha por ato na origem, com data, alvo, desfecho, custo e onde está a
evidência. Nunca reescrever entrada anterior; nunca guardar segredo ou sessão aqui.

## ✅ Primeiro ato — 31/10/2026, certidão emitida (sem o PDF)

Executado **pelo Felipe**, não por mim: comprar token de reCAPTCHA é derrotar detecção de bot, e
essa é decisão do dono do negócio. Alvo **nosso** (CNPJ da OficialData).

| Campo | Valor |
|---|---|
| Data | 31/10/2026, 18:18 UTC |
| Alvo | CNPJ próprio, `6311297…0107` |
| Desfecho | **NEGATIVA** |
| Certidão nº | **40727028-20** |
| Tempo real | **8,5 s** — a maior parte no solucionador, não na origem |
| Gasto nosso | **R$ 0,0200** — 1 token, aceito de primeira |
| Voltas de espera | **zero** — a certidão veio na PRIMEIRA resposta |
| PDF | 🔴 **não veio** — ver abaixo |

### 🟢 O que o ato PROVOU, contra a minha própria premissa

🔴 **O token foi aceito SEM proxy, na primeira tentativa.** Horas antes eu havia escrito o provider
exigindo saída residencial, extrapolando a reprovação medida no Projudi do **TJPR** (`.jus.br`) para
este portal `.gov.br`. Era suposição, e estava errada: o `createAssessment` do CDW aceita token de
IP de datacenter. A correção feita no mesmo dia — por causa do veto `.gov.br` do nosso proxy — foi
a certa por acidente, e agora está certa por medição.

🟢 **O fluxo foi SÍNCRONO.** O caminho assíncrono (`tokenRequisicao` + polling) existe no contrato e
está implementado e testado, mas **não foi exercitado**: a certidão veio no primeiro corpo. Então o
polling segue sem medição real.

### 🔴 O que o ato EXPÔS, e segue aberto

| Lacuna | Situação |
|---|---|
| **Sem datas** | ✅ **resolvido no 2º ato**: os campos são `emissao` e `validade`, em ISO 8601 UTC — não `dataEmissao`/`dataValidade`, que eu havia lido do front |
| **Sem PDF** | 🔴 **em aberto.** `certidaoExportar/{numeroCertidao}/arquivo` não aceitou `40727028-20`, e o objeto da origem não traz outro id. Duas correções entraram para o próximo ato: aceitar PDF embrulhado em JSON (a API é JSON de ponta a ponta, e o código exigia corpo começando em `%PDF`) e tentar o número sem pontuação |

### Segundo ato — 31/10/2026, 20:24 (R$ 0,0200)

Serviu para ler a origem em vez de adivinhar, e rendeu três coisas:

| O que | Resultado |
|---|---|
| Objeto `certidao` capturado | `storage/app/cnd-estadual-desconhecida/pr-20261031-202416.json` — os nomes reais no [contrato](certidao-debitos.md) |
| 🟢 **Dedup exercitado contra a origem** | `reemissao_vigente: true`, **mesma certidão 40727028-20**, com a data de expedição do 1º ato (18:18). A lição do MS confirmada no PR: reaproveitar devolve documento com data ORIGINAL |
| Tempo | **6,28 s** — mais rápido que o 1º (8,5 s), porque não houve emissão nova |

🔴 **Certidão sem documento não é entrega completa**, e é o que segura o gate do PR. O desfecho
agora carrega `documento_ausente: true` e o bloco **não inventa** `comprovante_sha256` — ninguém
adiante trata isto como certidão na mão. Enquanto essa marca aparecer, o gate não abre.

✅ **Para não gastar outro token adivinhando**, o provider passou a guardar o objeto `certidao` da
origem em `storage/app/cnd-estadual-desconhecida/pr-*.json` quando falta campo, com o caminho no
`raw`. **O próximo ato resolve as duas lacunas de uma vez** — é ler o arquivo, não tentar nomes.

## Medições sem custo — 2026-10-31 (R$ 0, sem emissão)

Tudo por GET público, com identificação honesta (`OficialData/1.0`).

| O que foi medido | Resultado |
|---|---|
| `GET /cdwportal/certidao/automatica` | `200`, **455 bytes** — shell SPA, o formulário vem por JS |
| `GET /cdwportal/assets/index.js` | `200`, 19.007 bytes — mapa de chunks do Vite |
| `GET /cdwportal/project/v1/version` | `200` `{"ack":true,"cdwportal":"1.0.24","cdwapi":"1.0.18"}` — confirma a base e o envelope |
| reCAPTCHA | `VueReCaptcha` com `useEnterprise: true`, sitekey `6Lefsvgr…SR_8`, ação `CDWPORTAL_automatica` |
| Base da API | `/cdwportal`, `Content-Type: application/json`, timeout 60 s do próprio front |
| Operações | no [contrato](certidao-debitos.md) |

✅ **O solver acertou de primeira, e sem proxy** (1 token, R$ 0,0200). Um acerto **não é uma taxa**:
a aceitação do token com volume, e em horários diferentes, segue por medir.
