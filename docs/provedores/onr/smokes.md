---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, evidencias, onr]
---

# ONR — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

As provas existentes permanecem nos contratos específicos deste diretório ou no ledger do
intermediário. Não há smoke positivo novo nesta reorganização; ausência de ledger próprio
não autoriza afirmar que o serviço nunca foi testado.

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.

## 2026-10-07 — saldos das duas contas e abandono MG #15

A pedido do usuário, leitura de saldo apenas, sem pesquisa, matrícula, certidão ou emolumento. Conta pessoal (`principal`, RPA pesquisa prévia): R$ 20,46. Conta PJ OficialData (`registradores/info-conta`, matrícula/certidão): R$ 76,92, code 200. InfoSimples: duas chamadas billable de R$ 0,20 cada (R$ 0,40 total); primeira code 606 por omissão de `email` na seleção manual de parâmetros, corrigida usando o trait canônico `CredencialRegistradores`. Não representa homologação R3. Evidência sem segredo: `assets-privados/r3-homologacao/saldos-contas.json`.

Pedido local MG #15 estava `enfileirado` com erro `SEM_SALDO`, sem protocolo, slug, cobrança, pagamento ou queda de saldo; não havia job de pesquisa na fila. Usuário autorizou abandonar. Transição sob lock para `falha`, erro `ABANDONADO_USUARIO` com erro anterior preservado; linha mantida para auditoria. Reserva caiu de R$ 44,90 para R$ 0,00. Disponível pessoal R$ 20,46; `comporta(7.62)` = true para SP. Nenhuma credencial ou conta foi trocada.

## 2026-10-08 — 1º pedido real pela API pública (`/v1`), Pesquisa Prévia PJ

A pedido do usuário, antes de liberar a API a um parceiro. Conta 1 (API liberada), token 7 de 1 dia
só com `consultas:pesquisa-previa-bens`. Alvo PJ público (Petrobras, SP) — 1º CNPJ da série; os 11
anteriores eram CPF.

- `GET /v1/token` 200 em 0,3 s; `POST /v1/orcamento/...` 200 em 0,6 s, R$ 9,14 estimado (emolumento SP
  R$ 7,62 + canal API).
- `POST /v1/consultas/pesquisa-previa-bens` **202 em 0,6 s**, protocolo/lote 889 `origem = api`,
  débito de R$ 9,14 ligado ao lote. 1º lote `api` da produção.
- Pedido ONR #17 protocolado em 3,6 s (`PB261000034475`). **`pnb-pagar` levou 677 s** (origem lenta);
  o Laravel desistiu aos 180 s com `RPA_INALCANCAVEL` e o pedido ficou `criado`; a API passou a
  responder `em_emissao`. `pnb-resultado` seguia sem resposta 10 min depois. Reconciliação ficou
  presa atrás da trava da conta enquanto o pagamento rodava.
- Saldo da conta ONR `principal` antes do pedido: **R$ 12,84** — depois deste não cobre outra
  pesquisa em SP.
- Achados: mensagem do `em_emissao` diz "protocolado e pago" sem confirmação do pagamento, fala em
  "tela" e usa emoji num canal de máquina.
- Tempos de referência medidos no banco (pedidos da tela, 11 respondidos até hoje): mediana 76 s,
  média 80 s, mín. 63 s, máx. 126 s — publicados na spec como p50 76 s / p95 130 s.

## 2026-10-09 — visualização própria, pedidos existentes, R$ 0

Conta PJ `cert-pj-a1`, sessão importada restaurada sem login. Listagem real com dois pedidos:
`VM031239928` (matrícula 30438, 1º RI Paraguaçu Paulista/SP, valor histórico R$ 23,36)
e `VM031067994` (matrícula 8990, 1º RI Piraju/SP, valor histórico R$ 23,08).
Nenhum dos valores históricos foi debitado novamente. A grade VM não tem estado nem id
independente de anexo; usa o id da ação `btnPDF`, confirmado contra o protocolo.

Download gratuito de `VM031239928`, já pago no lote 901/pedido local #86: 681.986 bytes,
sha256 `f8695af26aa54992db78daf109df1969652f1df31429ce6b0c86205bef2bac30`, igual ao PDF
entregue anteriormente em `comprovantes/620/2026/10/`. Carimbo `SOLICITADO POR:` conferido
por `pdftotext` em Node e Laravel; cópia imutável arquivada em
`rpa/ridigital/vm/VM031239928/31239928-<sha256>.pdf` no disco privado compartilhado.
Listagem medida em 3,5–5,6 s; download em 4,8–30,3 s. Conferência completa pelo provider
Laravel validada em container descartável, sem entrega duplicada.

Preparação gratuita de Piraju/SP, matrícula já existente 8990, confirmou saldo R$ 47,46 e
cotação R$ 23,08. Apenas `Prosseguir` (formulário → confirmação), nunca `Concluir`.
Cotação gratuita pelo serviço existente: 1º RI Aiuruoca/MG, R$ 9,45, menor piso registrado.
Não houve solver, criação de pedido ou emolumento nesta frente: **total gasto R$ 0,00**.

69 testes Node e 19 testes Laravel (75 asserts) provaram parser, paginação, prova/sha256,
pedido com fakes, exclusão entre chaves, intenção/protocolo duráveis e reconciliação sem
repetir atos. O protocolo próprio continua fechado nos dois portões. Uma prova paga requer
matrícula nova real, cartório e cotação atuais, com autorização escrita específica do Felipe.

Publicação: imagem `rpa-20261008-onr-j-amd64`, após consulta de pedidos de Pesquisa Prévia em
`enfileirado/criado/pago` retornar vazia. `ri:vm-conferir VM031239928` em produção retornou
`sucesso`, anexo `31239928`, mesmo sha256 acima. Config cache atualizado em app, workers 1–3
e scheduler; `queue:restart` renovou PIDs dos workers para 968835/968902/969063.
Regressão final: 45 testes Laravel (128 asserts), mais 6 API (15 asserts). Total gasto permanece R$ 0.

## 2026-10-09 — segunda matrícula existente: prazo de visualização expirado, R$ 0

A pedido do Felipe, tentativa gratuita de baixar `VM031067994`, matrícula 8990, 1º RI
Piraju/SP, pedido local #75/lote 810, já entregue e arquivado. Listagem respondeu em 5,3 s;
`ri:vm-conferir` retornou `retry` depois do timeout de 60 s esperando VMPDF, sem novo pedido.
Inspeção do postback gratuito de `btnPDF`, com scripts apenas lidos e não executados,
confirmou HTTP 200 e protocolo correto, mas aviso explícito do portal:
“Esse pedido não pode mais ser visualizado. O prazo para visualização expirou em 01/10/2026”.
Não houve novo download nem comparação de dois PDFs nesta prova.

O PDF privado previamente entregue continua presente em `comprovantes/596/2026/09/`,
sha256 `ce51c00f3fa91bcf2734cb221ae48579d3766e50156422b6fe61854181515029`.
Felipe informou retenção de 120 dias no histórico ONR; esta medição mostra que aparecer
na listagem não garante disponibilidade para visualizar. Preservar o primeiro download.
Nenhum solver, pedido ou débito; gasto desta verificação e acumulado da frente **R$ 0,00**.
