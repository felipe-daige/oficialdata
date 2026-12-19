---
status: em-andamento
atualizado: 2026-12-18
owner: Felipe
tags: [api, cartorio, matricula, ia, preco]
---

# Leitura da matrícula por IA na API

Endpoint que transforma o PDF escaneado da matrícula (sem camada de texto) em dados estruturados:
imóvel, dono atual, cadeia de donos, ônus vigentes e cancelados e alertas. Usa o mesmo motor da tela
([`docs/produtos/leitura-matricula.md`](../../produtos/leitura-matricula.md)): `gpt-6-luna`, duas
leituras em paralelo fundidas, trava de números/nomes contra o trecho do ato.

- [x] 20/11/2026 — Decisão do Felipe: leitura **opcional e cobrada à parte**, R$ 2,90 avulso e
  R$ 1,90 para o assinante Integrador.
- [x] 20/11/2026 — Prova real antes de abrir (R$ 0,22 de OpenAI, zero cartório): 6/6 concluídas,
  incluindo o primeiro inteiro teor. Números no Log de `docs/produtos/leitura-matricula.md`.
- [x] 20/11/2026 — `POST`/`GET /v1/consultas/{protocolo}/leitura` no ar; 15 testes; rota cacheada.
- [x] 20/11/2026 — Publicado: passo 05 do guia (`/guia#leitura`), linha na tabela de preços do
  guia, item no ciclo de `/docs` e as duas operações no `/openapi.json` (`pedirLeituraMatricula`,
  `consultarLeituraMatricula`). Preço lido do config nas três. 74 testes de doc/API verdes; prints
  headless 1440/390 px em claro e escuro, sem estouro de largura.
- [ ] Avisar o José (único cliente com matrícula pela API).
- [ ] Primeira leitura paga de cliente: conferir `matricula_leituras` (origem `api`) e o ledger
  `provedor_custos` (provedor `openai`).

## Por que à parte, e não embutida no ato

| Opção | Por que não / por que sim |
|---|---|
| Embutir no preço da matrícula | Cobraria e faria esperar 15–75 s quem só quer o PDF; mandaria CPF de terceiro à IA sem pedido (LGPD); falha da IA se misturaria com ato de cartório já pago |
| Não criar | O PDF é imagem: sem leitura o integrador precisa montar OCR/IA próprio. `registradores_matricula` foi a fonte mais pedida na API em 60 dias (22 lotes, 17 de cliente) |
| **À parte, opcional** | Escolhida. Custo nosso R$ 0,01–0,06 por leitura (até ~R$ 0,30 numa matrícula de 40 páginas): margem acima de 80% mesmo no pior caso |

## Contrato

**`POST /v1/consultas/{protocolo}/leitura`** — pede a leitura do documento que o protocolo já
entregou. Corpo vazio.

| Situação | HTTP | `code` | Cobra |
|---|---|---|---|
| Leitura aceita, em andamento | 202 | 202 | Sim (`billable: true`, `price` 2,90/1,90) |
| Mesmo documento já pedido pela conta | 202/200 | 202/200 | Não (`price: 0`) — reuso |
| Leitura concluída na hora (fila síncrona) | 200 | 200 | Sim |
| Documento ilegível (estornado) | 200 | 611 | Não |
| Falha nossa (estornada) | 200 | 615 | Não |
| Protocolo de outra fonte | 422 | 422 | Não |
| Certidão ainda em emissão | 409 | 409 | Não |
| PDF não arquivado | 200 | 602 | Não |
| Sem saldo | 402 | 402 | Não |
| Venda pausada (`api.leitura_matricula.ativa=false`) | 503 | 503 | Não |
| Token sem o escopo da fonte do protocolo | 403 | 403 | Não |
| Protocolo inexistente ou de outra conta | 404 | 404 | Não |

**`GET /v1/consultas/{protocolo}/leitura`** — acompanha. Nunca cobra. `202` em andamento (com
`intervalo_consulta_segundos: 15`), `200` concluída, `611`/`615` sem leitura, `404` se nunca foi
pedida.

Resposta concluída (`data[0]`): `protocolo`, `leitura_id`, `estado`, `consultar_em`, `concluida_em`,
`leitura` (`imovel`, `proprietarios_atuais`, `cadeia`, `onus_vigentes`, `onus_cancelados`),
`alertas`, `campos_recusados` e `aviso` ("não substitui a certidão nem a conferência profissional").

### Emissão do documento (18/12/2026)

A projeção de `LeituraDocumentoApi` inclui `leitura.documento` com `emitido_em` (AAAA-MM-DD) e
`validade_dias` (inteiro). Cada campo pode ser nulo. A validade exige prazo escrito na certidão.
`EmissaoMatricula` usa o texto de `pdftotext -layout` e escolhe a emissão mais recente entre o
último ato e hoje em São Paulo. Datas de atos não contam como emissão. Sem camada de texto,
os campos opcionais da leitura precisam conferir com o trecho literal e concordar entre as
leituras. O trecho da emissão não sai na projeção.

O esquema segue na versão 2. A Ficha tenta uma vez o PDF guardado de pedidos sem o campo,
salvando em `dados.motor.leitura.documento` inclusive a ausência de data, sem nova chamada à IA.

## Invariantes

- 🔴 **Nunca fala com o cartório.** Lê o PDF arquivado no disco do dono; o único gasto é a IA.
- **Uma leitura por documento por conta** (`UNIQUE (account_id, arquivo_sha256)`), sem
  `Idempotency-Key`: o segundo `POST` devolve a mesma linha a R$ 0. A leitura feita na tela e a da
  API são a mesma se o PDF for o mesmo.
- **Estorno integral** quando sai `ilegivel` ou `falhou` (`LeituraMatriculaService::estornar`); o
  `POST` seguinte recomeça a mesma linha e cobra de novo.
- **Em emissão não se lê** (`documentoDoResultado` ignora bloco `EM_EMISSAO`): o arquivo do bloco é
  provisório (print do portal, recibo do cartório). A regra vale também para a tela e o R2, que já
  tratava `EM_EMISSAO` como documento a caminho.
- **Escopo conferido contra a fonte do lote** (spec canônica da chave), como no download do documento.
- **"Assinante" = plano contratado da categoria Integrador**, a mesma régua da faixa da API. Sem
  desconto da escada e sem gastar cota — a cota já paga o ato.
- O gate da tela (`cartorio.leitura_matricula.liberado_para = admin`) **não** vale na API: lá o gate
  é a liberação manual da conta + `api.leitura_matricula.ativa`.
- Sem webhook: o webhook da API está desligado em produção (`api.webhook.ativo = false`). Quando
  ligar, a leitura precisa de evento próprio (`leitura.concluida`).

## Onde mora

| Peça | Arquivo |
|---|---|
| Rotas | `routes/api_publica.php` (`api.v1.consultas.leitura.pedir` / `api.v1.consultas.leitura`) |
| Controller | `app/Http/Controllers/Api/V1/LeituraMatriculaApiController.php` |
| Preço | `app/Support/Api/PrecoLeituraApi.php` + `config/api.php` → `leitura_matricula` |
| Motor (cobrança, reuso, estorno) | `app/Services/Cartorio/LeituraMatriculaService.php` (origem `api`) |
| Documentação pública | `resources/views/api_docs/guia.blade.php` (passo 05 e preços), `api_docs/index.blade.php` (ciclo), `app/Services/Api/GeradorOpenApi.php` |
| Testes | `tests/Feature/Api/LeituraMatriculaApiTest.php` (`-c phpunit-api.xml`) |

Operação: mudar preço ou pausar = env (`API_LEITURA_MATRICULA_PRECO_AVULSO`,
`..._PRECO_ASSINANTE`, `API_LEITURA_MATRICULA_ATIVA`) + `config:cache` em app/worker/scheduler.
Rota nova exigiu `route:cache`.

Log: 20/11/2026 — Endpoint entregue com 15 testes, `config:cache`, `route:cache`, smoke `401` sem
token e `queue:restart`; sem chamada paga além da prova de R$ 0,22.
