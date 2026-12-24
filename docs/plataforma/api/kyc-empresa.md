---
status: em-andamento
atualizado: 2026-12-23
owner: Felipe
tags: [api, kyc, cnpj, preco]
---

# KYC de empresa: API

Um CNPJ, cadastro, dívida ativa, cobranças, débitos trabalhistas e processos numa chamada.
Padrão geral: [padrao-de-implementacao.md](padrao-de-implementacao.md). Produto: [KYC de empresa](../../produtos/kyc-empresa.md). **Só admin até o smoke pago**
(`EspecificacaoKycEmpresa::somenteAdmin()`); para as demais contas o endpoint responde `404`.

## Contrato

`POST /v1/consultas/kyc-empresa` (escopo `consultas:kyc-empresa` ou `consultas:todas`)

| Campo | Obrigatório | Descrição |
|---|---|---|
| `cpf_cnpj` | sim | Só CNPJ; CPF devolve `422`. `cnpj` é aceito como alias |
| `blocos` | não | `dividas`, `cobrancas`, `trabalhista`, `processos` (`cadastro` entra sempre). Omitido = todos. Sem parte paga ou com nome desconhecido, `422` |
| `cliente_id` | não | Omitido, a empresa própria |

Orçamento sem cobrança: `POST /v1/orcamento/kyc-empresa`, mesmo corpo, devolve o preço das partes disponíveis agora.
Parte que o aceite recusaria (`cobrancas` sem o primeiro depósito) sai de `partes` e do preço e vem em
`indisponiveis` (`[{parte, motivo}]`): o total é o que o aceite cobra pedindo sem ela.

`202` com `protocolo`; o resultado sai em `GET /v1/consultas/{protocolo}` (webhook como nas demais),
com `veredito` (`sem_apontamentos`, `com_apontamentos`, `incompleto`), `resumo`, `blocos`, `partes` e
`devolvido` (o que voltou ao saldo). Bloco sem resposta é `nao_consultado`, nunca "nada consta", e a
parte dele volta ao saldo: a fonte que falhou e também a que respondeu sem veredito (INDETERMINADO,
relação "não indexada"), pela mesma pergunta de `ResultadoKycEmpresa::semResposta()` que o job faz no
fechamento do CNPJ (só em lote com `resultado_resumo.kyc`).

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
é dividido por fonte: fonte fora do ar no aceite não é cobrada, e a que falha, responde sem veredito ou
não começa dentro do prazo volta ao saldo. As fontes de um CNPJ somam exatamente o que ele pagou, ao
centavo, então o estorno de tudo devolve o cobrado. O prazo é de 5 minutos por CNPJ, contados do início
do processamento dele (`resultado_resumo.prazo_segundos`), não do envio da lista.

Piso em toda faixa: nenhuma parte sai abaixo do custo das fontes dela + R$ 0,10, com impostos
(cobranças: R$ 1,17 pela Quod a R$ 0,89). A diferença sai dos processos; se os pisos passarem da faixa,
o preço é a soma deles. Na faixa de R$ 1,90: dívida 0,19, cobranças 1,17, trabalhista 0,285, processos 0,255.

Volume do mês (`kyc.pacotes` no resumo do lote): conta a conta inteira (dono e equipe, tela e API), só
CNPJ que levou as quatro partes com alguma fonte no ar, fora lote em erro ou estornado por inteiro.
Matriz e filial na mesma lista são dois KYC inteiros: a regra da raiz do CNPJ, que roda a CNDT uma vez
por empresa, fica desligada no KYC (`MatrizKycEmpresa`).

## Na tela

`/app/consultas/kyc-empresa` (`ConsultaKycEmpresaController`, link na etapa Alvos): cola a lista de CNPJ
(até 1000), marca as partes e vê o preço por CNPJ e o total antes de consultar. Mesmo `PrecoKyc`, mesma
matriz (`MatrizKycEmpresa`) e mesma opção `kyc` do executor, na fila padrão. Abre para quem a API abre
(`CatalogoApisProprias::abertaPara` sobre a spec): só admin até o smoke. O kit `kyc_empresa` do
`PlanoCatalog` fica com `is_active` falso para sempre (ligado, viraria plano de preço fixo). O lote de KYC não oferece
"tentar de novo" nem "consultar novamente": cobrariam fonte a fonte, a preço de catálogo.

## Deploy

Pelo caminho padrão, `/var/www/html/oficialdata/scripts/deploy/puxar` (`--ver` mostra antes): ele já faz
`config:cache` e depois `route:cache` (como `www-data`) em app, worker e scheduler, e o `queue:restart`
conferido por PID em todos os workers (`worker`, `worker-api`, `worker-api-busca`), com `docker restart` de
quem não largar o processo. À mão, a mesma ordem: `config:cache` antes de `route:cache`, porque o catálogo
que abre as rotas lê a config. Sem migration.

## Falta

- [x] Tela em `/app/consultas/kyc-empresa` (só admin); o kit do `PlanoCatalog` segue inativo
- [ ] Smoke pago de ponta a ponta, só com OK do Felipe, medindo se as 38 chamadas PDPJ cabem em 300 s
- [ ] Antes de abrir: decidir fila própria (um KYC segura um worker por até cerca de 300 s; `api-busca` não serve,
  carrega buscas nacionais de 20 minutos)
- [ ] Antes de abrir: veredito por CNPJ na tela do lote (hoje ela mostra os cards por fonte; o veredito só sai na API)
- [ ] Envelope PF do Sollos #32 sem prova (o KYC é só CNPJ e usa o #34)
- [ ] Abrir em PR próprio: `somenteAdmin` = false e `integravel` = true na spec abrem API e tela
