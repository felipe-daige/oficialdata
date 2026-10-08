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
