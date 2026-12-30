---
status: em-andamento
atualizado: 2026-12-29
owner: Felipe
tags: [provedor, sollos, contrato, credito, protesto]
---

# Sollos Consultas — contrato da API

Na investigação, `situacao_origem` da base privada não determina a situação do CPF. O cartão da consulta omite esse campo para PF. A resposta original fica preservada.

No histórico da ficha, a presença do bloco `cadastro_quod` identifica a fonte mesmo em lote antigo sem fontes selecionadas ou metadados. O estado do resultado continua sendo avaliado separadamente.

O [quadro de investigação](../../produtos/investigacao/README.md) lê `registros[].visto_em` dos telefones e endereços de `cadastro_quod` já salvos. A data representa a observação do contato pelo bureau. Abrir o quadro não executa uma nova consulta Quod.

Na tela, o cadastro Quod avulso fora da cota do Investigação 50 sai a R$ 2,97
(30% de R$ 9,90, preço de 18/12/2026). A finalidade declarada continua obrigatória.
[Cota dos planos de investigação](../../plataforma/camada-consultas/cota-diaria.md#investigação-08122026-fase-2).

> **Catálogo e preços: [`catalogo.md`](catalogo.md).** Ledger de chamadas pagas: [`smokes.md`](smokes.md).
> Levantado em 2026-10-07 da documentação pública (`https://api.reference.sollosit.dev.br/`, Mintlify),
> **sem nenhuma chamada à API**. Tudo marcado "a confirmar" depende do passo 0 (§6).

Empresa do grupo Sollos IT (`sollosit.com.br`). Credenciais recebidas por WhatsApp em 2026-09-14:
**login por e-mail e senha da conta** (não há API key separada). Ficam no `.env`
(`SOLLOS_TOKEN`; e-mail e senha foram retirados do `.env` em 2026-10-07 — o login alternativo só se usa à mão, se o token for revogado) — nunca em repo, doc ou log. Conta **pós-paga**.

## 1. Base URL

`https://api.sollosconsultas.vanced.tec.br` — a que a Sollos entregou e a que todas as páginas de
endpoint da documentação usam. ⚠️ A página de introdução cita `https://api.sollosconsultas.com.br`;
não usar até a Sollos dizer que é o mesmo serviço.

## 2. Autenticação

`POST /auth/login` · `Content-Type: application/json`

```json
{ "email": "<conta>", "password": "<senha>" }
```

**Preferir o token fixo do painel (`SOLLOS_TOKEN`, prefixo `sk_`)**, gerado pelo Felipe em
2026-10-07: vai no mesmo header `x-access-token`, no lugar do JWT, e não expira (vale até ser apagado
no painel). Validado com `GET /consultas` → 200. O login abaixo fica como alternativa.

Resposta 200 do login: `{ "twoFactorRequired": false, "token": "<JWT>" }`. O token vai no header
**`x-access-token`** em toda chamada. Segundo a doc, **não expira** (revogação só pelo suporte) e,
para integração por API, `twoFactorRequired` sempre volta `false`. O fluxo de 2FA
(`POST /auth/confirm-2fa` com `userId` = tempToken e `token` = TOTP de 6 dígitos) existe para o
painel e não deve ser necessário aqui.

## 3. Consultas

| Endpoint | O quê | Cobra? |
|---|---|---|
| `GET /consultas` | consultas liberadas para a conta. **Na prática (2026-10-07) devolve mais que a doc:** `id`, `name`, `display_name`, `description`, `price`, `status`, `category_id`, **`parametros`** (nomes exatos do corpo: `cpf`, `cnpj`, `cpfCnpj`, `nome`, `telefone`, `referenceMonth`, `referenceYear`), **`produtos`** (produto de origem), `usado_hoje`, `usado_mes`, `limite_diario`, `limite_mensal`, `expira_em`, `horario_disponivel` | não |
| `POST /consultas/executar/{id}` | executa; corpo varia por consulta (ex.: `{"cpf": "12345678900"}`); campo obrigatório vazio → 400 | sim, se `success` |
| `GET /consultas/resultado/{consultaId}` | resultado de execução assíncrona; guardado por **1 hora** | não |

**Execução híbrida:** a requisição fica aberta até ~30 s. Terminou → **200** com
`{ "status": "completed", "query_execution": <id do log>, "data_execucao": "dd/mm/aaaa hh:mm:ss",
"resultados": { ... } }`. Passou → **202/504** com `{ "consultaId": "<hash>", "message": "..." }`
e o resultado sai em `GET /consultas/resultado/{consultaId}` (202 = pendente, repetir a cada 2 s até
15 vezes; 200 = pronto; 500 = o provedor falhou). Depois de 1 hora, só pelo log (§4).

⚠️ A doc não publica o formato de `resultados` de cada consulta (o exemplo é sempre o `kyc_pf`).
Os **campos de entrada** saem de `parametros` em `GET /consultas`. O formato da resposta do protesto, do SCR etc. **só se descobre
executando** — por isso o smoke de cada consulta vem antes de qualquer normalizer.

## 4. Logs, consumo e faturamento (todos sem custo)

| Endpoint | O quê |
|---|---|
| `GET /consultas/logs?days=15&page_size=25&cursor=` | histórico da conta: `id`, `query_name`, `status` (`success`/`failed`), `response_time_ms`, `executed_at`; paginação por `pagination.nextCursor` |
| `GET /consultas/logs/details/{query_execution}` | uma execução: `document` (entrada), `response` (o mesmo `resultados`), `status`, tempo |
| `GET /consultas/logs/user/{id}` | histórico por usuário da conta |
| `GET /consultas/consumo` | quantidades por dia, semana, mês, bimestre, ano — **sem valor** |
| `GET /consultas/faturamento?start_date=AAAA-MM-DD&end_date=AAAA-MM-DD` | "execuções e seus valores" no período (formato não documentado; até 31 dias) |

`logs/details` é o que permite **reconciliar sem pagar de novo**: execução que caiu no meio volta
pelo `query_execution`.

## 5. Códigos e cobrança

| HTTP | Significado |
|---|---|
| 200 | executada (`completed`) |
| 202 | aceita, pendente |
| 400 | parâmetro faltando ou inválido |
| 401 | token ausente, inválido ou revogado |
| 403 | sem permissão **ou limite diário/mensal da consulta atingido** |
| 404 | recurso inexistente |
| 500 | falha interna ou do provedor de origem |

Erro sempre como `{ "message": "..." }`.

**Cobrança (doc de consumo):** "apenas execuções com `status: success` são contabilizadas;
execuções que falharam no provedor (`failed`) não entram". ✅ **Medido em 2026-10-07:** nada consta
é `success` e **é cobrado**; erro 500 (`success: false`) **não é cobrado** e aparece em
`/faturamento` como `nao_cobradas.com_erro`.

**Envelope real** (difere da doc): `{ "status": "completed", "success": true|false, "id": <consulta>,
"name": "...", "data_execucao": "dd/mm/aaaa, hh:mm:ss", "query_execution": <log>, "resultados": {...} }`.
Erro de provedor volta **HTTP 500 com `status: completed` e `success: false`**, e `resultados =
{ "error": "...", "status": 500 }` — decidir pelo `success`, nunca pelo `status`.
`/consultas/faturamento` devolve `total`, `queries_realizadas`, `detalhes` por consulta e
`nao_cobradas`; o dia é contado em **UTC** (chamada das 21h de Brasília cai no dia seguinte).

### 🔴 O `400` tem DOIS significados, e um deles é falha nossa (medido 2026-11-11)

| `400` que descreve | Classe | Cobra o cliente? |
|---|---|---|
| o ALVO (CPF malformado, parâmetro faltando) | `erro_participante` | **sim** — alguém respondeu recusando os dados |
| a NOSSA conta (consulta desligada, sem saldo) | `fatal` | **não** — nada foi perguntado sobre o alvo |

Medido no lote **#1110** (2026-11-11, API da LM Corretora): a consulta **#39** (protestos resumo,
**PF**) devolveu `400` com `resultados.error = "Esta consulta está desativada."`. Classificado como
`erro_participante` — a única classe que não estorna —, o cliente pagou **R$ 1,49** por uma chamada
que nunca passou da porta da Sollos; a própria Sollos não cobrou nada (`billable: false`, nenhuma
linha em `provedor_custos`).

A discriminação é por ASSINATURA no corpo, em `consultas.providers.sollos.falha_nossa_400`
(editável sem deploy, como `consultas.falha_tecnica_612`). ⚠️ **Allowlist de falha nossa, nunca
denylist de erro do alvo:** assinatura ampla demais transformaria "CPF inválido" em estorno, que é o
erro simétrico e também caro. Casando, a resposta vira `fatal` → estorna no fechamento
(`ResultadoFonte::ehFalhaEstornavel`) **e abre o breaker**, que tira a fonte da venda enquanto o id
seguir desligado no painel.

As consultas #39 (PF) e #40 (PJ) foram desativadas pela origem em novembro e retiradas
definitivamente da OficialData em 20/12/2026. O provedor recusa os dois IDs localmente, com
`fatal` e `billable=false`, inclusive se a conta da origem mudar. A [medição de novembro](smokes.md)
continua válida para a classificação de outros erros de conta.

## 6. A confirmar (ordem de trabalho)

1. ~~Passo 0~~ ✅ 2026-10-07: login OK (`twoFactorRequired: false`), `#` = `id`, 74 consultas,
   parâmetros e produto de origem por consulta — ver [`catalogo.md`](catalogo.md).
2. ~~Campos de entrada~~ ✅ vêm em `parametros`.
3. Formato de `resultados` por consulta — smoke pago, registrado em [`smokes.md`](smokes.md).
4. ~~"Nada consta" é cobrado?~~ ✅ sim (smoke de protestos, [`smokes.md`](smokes.md)).
5. Com a Sollos (suporte@sollosconsultas.com.br / diretoria@sollosit.com.br): origem real de cada
   item ("Provedor 01/02", "New", "Contingência"), ~~permissão de revenda~~ ✅ a Sollos permite
   (confirmado pelo Felipe em 2026-10-08, para a cesta "Protesto e dívida ativa" dos planos),
   finalidade exigida para bureau de crédito, DPA, limites por consulta e por segundo, se alguma
   consulta devolve comprovante/PDF, e a diferença entre as duas URLs (§1).

Sem SLA publicado. Atendimento comercial em horário comercial, seg–sex.

## 7. Fontes no ar (2026-12-20)

Gate `CONSULTAS_SOLLOS_ATIVO=true`, provider `App\Services\Consultas\Providers\SollosProvider`,
base `App\Services\Consultas\Fontes\FonteSollosBase`. `sollos` está em
`advocacia.provedores_pagos` — sem isso o custo viraria R$ 0,00 e o plano ao custo venderia abaixo
do que a Sollos cobra.

| Chave | Consulta Sollos | Custo | Preço Gratuito | O que entrega |
|---|---|---:|---:|---|
| `protestos` | #217 (`cpfCnpj`) | R$ 1,80 | R$ 9,90 | **COM a data de cada protesto**, valor, cartório (nome, endereço, telefone) |
| `cadin_nacional` | #52 (`cpf`) / #59 (`cnpj`) | R$ 0,19 | R$ 2,99 | dívida ativa da União (SIDA/PGFN), FGTS, Previdência, BB, Bacen e ANM: total, por origem e uma linha por inscrição (nº, situação, estado — ex. parcelada no SISPAR —, em juízo, UF, data, valor). **Só a dívida é gravada**; o cadastro que vem junto é descartado |
| `credito_score_pf` | #49 (`cpf`) | R$ 0,89 | R$ 9,90 | score (estimativa da origem) + faixa e as negativações SCPC (informante, data do débito, data de inclusão, praça, UF, valor). Só PF |
| `credito_score_pj` | #88 (`cnpj`) | R$ 1,29 | R$ 9,90 | o mesmo para CNPJ (score sem faixa). **Não traz protesto** — a `NET-146` veio vazia num CNPJ com 7 protestos. Só PJ |
| `cadastro_quod` | #118 (`cpf`) / #119 (`cnpj`) | R$ 0,59 / 0,79 | R$ 9,90 | cadastro no bureau Quod: nome (e fantasia), nascimento ou abertura, situação do documento, endereços e telefones com a data em que a base os viu. Sem e-mail, gênero, sócios ou empresas ligadas |
| `renda_presumida` | #83 (`cpf`) | R$ 0,12 | R$ 2,99 | classe econômica, renda presumida e familiar, fonte de renda e profissão — estimativa da origem. **Cobre parte dos CPFs** (1 de 3 no smoke); sem dado volta classe `X`, é cobrado e sai como "sem informação" (Negativa), nunca renda zero. Só PF |

**Crédito (2026-10-07, [`credito-avulsas.md`](credito-avulsas.md)):** grupo próprio na vitrine,
"Crédito e restrições" (`advocacia.grupos.credito`, etapa `credito`), logo depois do passivo. As três
são `fontes_sensiveis` (finalidade declarada por consulta) e exigem o 1º depósito; ficam fora de
`fontes_liberacao_por_conta`. Card e comprovante dizem que é bureau de base privada e que não
substitui a consulta formal ao SPC/Serasa/Boa Vista. Score zero informado é preservado (correção local em 2026-10-08, fixture, sem nova chamada paga); ausência do campo continua sem score. Score não decide Positiva/Negativa — quem
decide são as negativações. Como sensível, a categoria de preço seria `investigacao` (R$ 9,90):
`CatalogoFontesAvulsas::categoriaDePreco()` devolve `simples` para a etapa `credito`, e o preço
da spec vale. O custo de tabela do Quod é o maior dos dois ids (R$ 0,79); o ledger do provedor
registra o preço real por id.

### Serasa administrativa (29/12/2026)

A chave `serasa` usa `POST /consultas/executar/128` com `cpf` (R$ 4,90) ou
`POST /consultas/executar/149` com `cnpj` (R$ 5,49). O preço avulso provisório é R$ 9,90.
A seleção avulsa exige administrador, finalidade declarada e a regra de primeiro depósito.
A fonte fica fora de API, relatórios, kits e cotas.

O envelope de sucesso traz `resultados.score` e `resultados.negativacao`. O score vem como
inteiro, com faixa, motivo, probabilidade e escala quando informados. Os totais da origem
incluem protestos. O bloco guarda dívida e protesto em campos separados: conta as dívidas
subtraindo a contagem de protestos e calcula o valor pelo resumo sem a linha de protestos.
Sem resumo, usa a diferença entre o total e os protestos quando o detalhe permite. Só confirma
ausência de restrições com `possui: false` e sem evidência contrária. Score sozinho deixa
o veredito indeterminado. O comprovante é sintético. Contratos, identificação cadastral,
endereços, telefones e dados familiares são descartados antes de guardar a resposta do provedor.

A cobertura observada é registrada como Serasa. Veja os três casos no [ledger](smokes.md).

**Quod na Ficha do Imóvel (18/12/2026):** `cadastro_quod` atende a consulta avulsa "Endereço mais recente", pela API de
documentos (`endereco-recente`, [contrato](../../plataforma/api/relatorios.md#consultas-avulsas-de-pessoa-11122026)). É a única
fonte dela: a data por endereço só existe na Quod. 🔴 **Pendente:** a Sollos confirmar por escrito que o contrato permite
revender a Quod ao cliente final da Ficha. Até lá, portão `FICHA_ENDERECO_RECENTE=admin`.

### Protestos nacionais com data

- [x] 20/12/2026 — A [saúde da Ficha](../../plataforma/api/relatorios.md#saúde-das-fontes) omite o [aviso encerrado](smokes.md) de novembro quando a fonte está operacional em controle automático.
- [x] A consulta `protestos` usa o ID 217 para CPF e CNPJ. A API custa R$ 4,49. A tela mantém a
  regra de primeiro depósito. O resultado traz data e cartório de cada título, sem credor.
- R1 e R4 usam exclusivamente `protestos`. Se a nacional estiver indisponível, o tema fica
  sem cobertura. A consulta avulsa da Ficha exige a mesma nacional com datas, conforme o
  [contrato](../../plataforma/api/relatorios.md).
- A chave antiga `protestos_resumo` e o slug `protestos-resumo` ficam fora de compras, preços,
  escopos, cotas e reconsultas. A cesta de planos antigos conserva apenas o CADIN Nacional.
  Histórico, comprovante, status manual e estornos são preservados.
- A pergunta `protestos` fica sem marcação automática. O seeder preserva edições do painel.
  Em bancos existentes, remover as chaves retiradas das listas `fontes` e `padrao` da
  pergunta sem marcar a consulta paga. A leitura filtra essas chaves antes da atualização.

Log 21/12/2026 — A nacional é a única fonte de protestos de cartório. [Validação](smokes.md).

Log 20/12/2026 — Retiradas as duas consultas sem data. [Validação local e custos](smokes.md).

`cadin_nacional` roda sempre, ao lado de `pgfn_devedores` (dívidas, grupo `divida`, +R$ 0,19 por
relatório); quando a PGFN dá Negativa e o CADIN traz SIDA, o PDF avisa a divergência (dados abertos
não publicam dívida negociada). Spec: [`novas-fontes.md`](novas-fontes.md).

**Completo do R1 — planejamento (08/10):** a spec em
[`r1-pessoa-empresa.md §4.4`](../../produtos/relatorios/r1-pessoa-empresa.md) usa score PF/PJ,
renda PF e Quod já comprovados. CCF, restrições dos sócios, SCR, PEP e veículos não fazem parte
desta versão. Completo implementado e liberado comercialmente em 13/10/2026; usa as fontes existentes, com crédito separado da diligência oficial. Validação local em `tests/Feature/Relatorios/RelatorioCompletoTest.php`; não representa nova homologação paga.

### Quod Restritivo + Ações (#32 CPF / #34 CNPJ), fonte `quod_restritivo_acoes`

Uso interno no KYC, fora da venda avulsa: está em `fontes_publicas_liberadas` só para o `pronta()`
responder dentro do KYC, e fica sem card porque não está em grupo nenhum de `advocacia.grupos` (o teste
da fonte vigia as duas coisas). Mesmo gate de 1º depósito do `cadastro_quod`. Parâmetro `cpf` (#32, R$ 0,69) ou `cnpj` (#34, R$ 0,89).

Envelope PJ medido: `resultados.quodVerifiqPJ.VerifiQPJResponseEx.Response`, com `Header.Status`
(0 = respondeu) e `Records.QdpjVerifiQPJOutput[0].Restrictive.Negative`:

| Bloco | Contagem | Valor | Detalhe |
|---|---|---|---|
| `Apontamentos.Apontamento[]` | `CountApontamento` | `AmountTotal` | negativações (credor, natureza, valor, data) |
| `LawSuitLevelsApontamentos.LawSuitLevelsApontamento[]` | `CountLawsuits` | `AmountLawsuitTotal` | ações de cobrança, sem situação |
| `LawSuitBankruptApontamentos.LawSuitBankruptApontamento[]` | `CountLawsuits` | `AmountLawsuitTotal` | falências, com `CurrentStatus` |
| `CCFApontamentos.CCFApontamento[]` | `CountBounceTotal` | não há | cheques sem fundo |

Guardamos até 200 ações e falências (mais recentes primeiro) e 100 negativações; as contagens e os
totais são os do bureau. `Inquiries` e `Protests` vêm no mesmo envelope e são descartados.
Relação ausente ou `Header.Status` diferente de 0 = `INDETERMINADO`, nunca "nada consta".
A resposta do Banco do Brasil teve 520 KB e levou 24,3 s.

⚠️ **PF (#32) sem smoke:** o envelope é suposto análogo (nomes com `PF`). O normalizer não fixa
esses nomes, mas o contrato PF só vale depois de uma chamada real no [ledger](smokes.md).

## 8. Pagamento — conta pós-paga, fecha todo dia 1 (2026-10-07)

Sem data combinada com a Sollos; regra nossa (Felipe): competência = mês civil em São Paulo, fecha
no **dia 1**. Painel em `/app/admin/provedores`, card "Sollos Consultas · pós-pago":

- **Mês fechado** (a pagar / paga / sem consumo) e **mês em andamento**, com o valor que a própria
  Sollos informa (`GET /consultas/faturamento`, cache de 15 min) e o nosso registro
  (`provedor_custos`) ao lado. A diferença aparece com o motivo provável (chamadas fora do sistema,
  ou virada do dia — a Sollos conta o dia em UTC).
- **Registrar pagamento:** mês, valor, data e observação. Vira um marco `acerto_pos_pago` em
  `provedor_saldos` (`valido_ate` = fim da competência quitada) — não é marco de saldo.
- **Aviso:** `provedores:fechar-pos-pago`, todo dia às 09:10 (SP). A partir do dia de fechamento,
  se o mês anterior estiver a pagar, avisa os admins por e-mail e Telegram **uma vez por
  competência**. Dia configurável em `provedores.pos_pago.sollos.dia_fechamento`
  (`PROVEDOR_SOLLOS_DIA_FECHAMENTO`).

Código: `App\Services\Provedores\PosPagoProvedorService`, `App\Notifications\FechamentoPosPagoAdmin`,
`App\Console\Commands\FecharPosPagoProvedoresCommand`. Testes: `tests/Feature/Provedores/PosPagoSollosTest.php`.

- 2026-10-08 — R1 Completo reutiliza score PF/PJ, Quod e renda PF já publicados; recorte do PDF/IA sem contatos nem cadastro de terceiros. Score zero preservado no normalizer e validado por fixture; nenhuma nova homologação/pesquisa paga. Ver [R1 §4.4](../../produtos/relatorios/r1-pessoa-empresa.md).

- 2026-10-14 — R1/tela destacam CADIN positivo com valor total, inscrição/situação/data e procedência privada; registros completos preservados no miolo. Divergência com a lista PGFN descreve cobertura/atualização, sem inferir parcelamento quando a resposta informa “Em cobrança”. Transporte, normalização, régua e cobrança preservados; leitura de respostas existentes, sem novo smoke pago.

Log 23/12/2026: fonte `quod_restritivo_acoes` (#32/#34) para o KYC. [Smoke #34](smokes.md).
