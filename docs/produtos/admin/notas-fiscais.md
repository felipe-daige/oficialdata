---
status: em-andamento
atualizado: 2026-12-08
owner: Claude
tags: [produtos, admin, nfse, asaas]
---

# Notas fiscais de serviço (NFS-e) no console admin

Tela `/app/admin/notas-fiscais` (grupo Comercial, `EnsureAdmin`) para emitir NFS-e **sob pedido**,
pagamento a pagamento, e acompanhar as notas emitidas. Não emite nada sozinha.

## Por quê

Até 08/12/2026 a OficialData (F. D. D. Servicos LTDA, CNPJ 63.112.970/0001-07, Dourados/MS) nunca
tinha emitido nota fiscal. Um cliente pediu a do depósito de R$ 100 e a nota nº 1 foi
emitida à mão pela API do Asaas. Decisão do Felipe: por ora, nota só para quem pedir, por uma tela,
sem depender de sessão de terminal.

## Estado no Asaas (produção)

Configurado em 08/12/2026 (`GET /v3/fiscalInfo`):

- Portal Nacional ligado (`POST /v3/fiscalInfo/nationalPortal`). Dourados emite só pelo Emissor Nacional.
- Inscrição municipal 990143766, não optante do Simples, regime especial `0` (nenhum), CNAE 6203100.
- Certificado A1 `storage/app/private/certificados/sistema/fdd-moderno.pfx` enviado (válido até 24/08/2027).
- Série DPS 10001, começando no nº 1. Avisos de erro de nota para contato@oficialdata.com.br.

## Parâmetros fiscais de cada nota

Fixos em `config/nfse.php` (decididos em 08/12/2026, Lucro Presumido não confirmado pelo contador):

| Campo | Valor | Por quê |
|---|---|---|
| Código de serviço | 01.05.01 (federal 010501) | Bate com o CNAE principal 6203-1/00; o 17.01.02 não tem CNAE na empresa |
| NBS | 1.1506.21.00 | SaaS, correlacionado ao item 1.05 |
| ISS | 5%, não retido | Parâmetro do Sistema Nacional para Dourados, igual nos itens 1.03/1.05/1.07/17.01 |
| PIS / COFINS | 0,65% / 3%, `STANDARD_TAXABLE_OPERATION` | Licenciamento de software segue cumulativo também no Real (Lei 10.833, art. 10, XXV) |
| Retenções federais | 0 | Até R$ 215,05 a retenção é dispensada; acima, o admin avalia (fora desta versão) |
| IBS/CBS | CST 000, cClassTrib 000001, cIndOp 100301 | Tributação integral, serviço oneroso com adquirente no Brasil |

O regime real (Presumido ou Real) está pendente com o contador; o Simples só a partir de 2027
(opção até 29/01/2027). Se mudar, muda o config, não o código.

## Abordagens consideradas

1. **Tudo pela API do Asaas** (pagamentos e notas): lista de pagamentos lenta e sem saber a conta.
2. **Tabela local espelho das notas**: rápida, mas exige editar migration, aplicar delta e sincronizar.
3. **Misto (escolhida):** pagamentos do nosso banco (`mercado_pago_payments`, `gateway = asaas`,
   `status = approved`), notas lidas do Asaas e ligadas ao pagamento por `externalReference`
   `pagamento:{id}` (a nota nº 1 usa o legado `deposito:58`, aceito na leitura). Sem tabela nova.

## O que a tela faz

- **Pagamentos aprovados no Asaas:** busca por nome, e-mail ou CNPJ; coluna "Nota" com número e
  PDF, ou botão **Emitir**.
- **Emitir** (`/app/admin/notas-fiscais/emitir/{pagamento}`): tomador preenchido com o cliente
  Asaas do pagamento; **Conferir na Receita** (minhareceita, grátis) avisa CNPJ baixado e sugere a
  matriz; valor (até o valor pago), descrição e observação editáveis; parâmetros fiscais exibidos
  só para leitura. Confirma, emite (`POST /v3/invoices` + `/authorize`) e mostra a situação.
- **Notas emitidas** (`GET /v3/invoices`): número, data, tomador, valor, situação, PDF/XML e
  **Cancelar** com motivo e confirmação.
- **Tomador diferente do pagador:** procura cliente Asaas pelo CPF/CNPJ (fora os da Ficha) e cria
  um com `notificationDisabled` quando não existe. O cliente original do pagamento não é alterado.

## Proteções

- Uma nota ativa por pagamento: antes de emitir, consulta `externalReference` no Asaas e recusa
  se houver nota não cancelada.
- Emissão e cancelamento gravam `admin_action_logs` (`nfse_emitida`, `nfse_cancelada`).
- Testes com `Http::fake` e `preventStrayRequests`; o `app-test` não tem chave do Asaas.

## Fora desta versão

Emissão automática, envio da nota ao cliente, nota sem pagamento (avulsa), pedido de nota pelo
próprio cliente, retenções federais acima do limite.

## Entregas

- [x] Configuração fiscal e chamadas de NFS-e no `AsaasClient` (`config/nfse.php`).
- [x] Conferência do tomador na Receita, com sugestão da matriz para filial não ativa (`ConferenciaTomador`).
- [x] Emissor com trava de nota em dobro, cancelamento e `admin_action_logs` (`EmissorNfse`).
- [x] Tela, rotas e item "Notas fiscais" no grupo Comercial.
- [x] Pest: `AdminNotasFiscaisTest` (19 testes). Chromium headless 1440/390 px, claro e escuro, sem rolagem horizontal, com dados fictícios.
- [ ] No ar: depende do merge e do `puxar` (rotas novas e `config/nfse.php` pedem `route:cache` e `config:cache`).

## Log

- 31/12/2026 — Trava `nfse.tributos_ate` (28/02/2027). PIS e COFINS acabam e a CBS começa em 01/03/2027 ([comunicado RFB/CGIBS de 24/12](https://www.gov.br/receitafederal/pt-br/assuntos/noticias/2026/dezembro/comunicado-conjunto-receita-federal-do-brasil-2013-rfb-e-comite-gestor-do-ibs-2013-cgibs)). Dessa data em diante o emissor recusa até `config/nfse.php` ser atualizado. Falta confirmar no Asaas os campos novos de PIS/COFINS.
- 08/12/2026 — Tela implementada (PR claude/notas-fiscais-admin): lista de pagamentos com a nota, emissão com conferência do tomador, notas emitidas com PDF/XML e cancelamento.
- 08/12/2026 — Desenho aprovado pelo Felipe (opção A: só emitir). Nota nº 1 emitida à mão para um cliente (matriz), Asaas `inv_000025344157`.
