---
status: em-andamento
atualizado: 2026-12-23
owner: Felipe
tags: [api, kyc, cnpj, preco]
---

# KYC de empresa: API

Um CNPJ, cadastro, dívida ativa, cobranças, débitos trabalhistas e processos numa chamada.
Padrão geral: [padrao-de-implementacao.md](padrao-de-implementacao.md). **Só admin até o smoke pago**
(`EspecificacaoKycEmpresa::somenteAdmin()`); para as demais contas o endpoint responde `404`.

## Contrato

`POST /v1/consultas/kyc-empresa` (escopo `consultas:kyc-empresa` ou `consultas:todas`)

| Campo | Obrigatório | Descrição |
|---|---|---|
| `cpf_cnpj` | sim | Só CNPJ; CPF devolve `422`. `cnpj` é aceito como alias |
| `blocos` | não | `dividas`, `cobrancas`, `trabalhista`, `processos` (`cadastro` entra sempre). Omitido = todos. Sem parte paga ou com nome desconhecido, `422` |
| `cliente_id` | não | Omitido, a empresa própria |

Orçamento sem cobrança: `POST /v1/orcamento/kyc-empresa`, mesmo corpo, devolve o preço das partes disponíveis agora.

`202` com `protocolo`; o resultado sai em `GET /v1/consultas/{protocolo}` (webhook como nas demais),
com `veredito` (`sem_apontamentos`, `com_apontamentos`, `incompleto`), `resumo`, `blocos`, `partes` e
`devolvido` (o que voltou ao saldo). Bloco sem resposta é `nao_consultado`, nunca "nada consta".

| Resposta | Quando | Cobra |
|---|---|---|
| `402` | saldo insuficiente, ou `cobrancas` sem o primeiro depósito (`ExigeDeposito`) | não |
| `602` | nenhuma parte paga pedida está no ar | não |

## Blocos e fontes

| Bloco | Fontes |
|---|---|
| `cadastro` | `cadastro` |
| `dividas` | `pgfn_devedores` |
| `cobrancas` | `quod_restritivo_acoes` (grava a finalidade "KYC de cliente (prevenção à lavagem de dinheiro)") |
| `trabalhista` | `cndt` |
| `processos` | um `pdpj_processos_<sigla>` por tribunal (38) |

Um job por CNPJ, na fila `api` (`api.kyc_empresa.fila`), sem fatias e sem reaproveitamento.

## Preço e prazo

`config('api.kyc_empresa')` e `App\Support\Kyc\PrecoKyc`: pacote R$ 2,90 (2,40 a partir do 101º CNPJ
do mês, 1,90 a partir do 501º), seleção parcial pela soma das partes. Fora da cota do plano. O preço
é dividido por fonte: fonte fora do ar no aceite não é cobrada, e a que falha ou não começa dentro de
5 minutos (`resultado_resumo.prazo_segundos`) volta ao saldo.

## Na tela

`/app/consultas/kyc-empresa` (`ConsultaKycEmpresaController`, link na etapa Alvos): cola a lista de CNPJ
(até 1000), marca as partes e vê o preço por CNPJ e o total antes de consultar. Mesmo `PrecoKyc`, mesma
matriz (`MatrizKycEmpresa`) e mesma opção `kyc` do executor, na fila padrão. Abre para quem a API abre
(`CatalogoApisProprias::abertaPara` sobre a spec): só admin até o smoke. O kit `kyc_empresa` do
`PlanoCatalog` fica com `is_active` falso para sempre (ligado, viraria plano de preço fixo). O lote de KYC não oferece
"tentar de novo" nem "consultar novamente": cobrariam fonte a fonte, a preço de catálogo.

## Deploy

Rota nova: `php artisan route:cache` e `queue:restart` (workers e `worker-api`).

## Falta

- [ ] Smoke pago de ponta a ponta e abrir (`somenteAdmin` = false e `integravel` = true na spec abrem API e tela)
- [ ] Kit na tela
