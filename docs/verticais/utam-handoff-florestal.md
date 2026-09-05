---
status: em-andamento
atualizado: 2026-08-31
owner: OficialData
tags: [handoff, utam, ief, florestal, atendimento-assistido, tjsp]
---

# Handoff — sessão de 2026-08-30

> Escrito para retomar depois de um `/clear`. Contexto completo em
> [`utam.md`](utam.md) §F6b e [`advocacia/certidoes-distribuicao-tjsp.md`](advocacia/certidoes-distribuicao-tjsp.md).

## 💰 Preço da certidão — achado na norma (2026-08-30, sessão seguinte)

**A taxa está no art. 11 da própria Portaria IEF nº 114/2017**, não em tabela da SEF. Texto lido no
PDF oficial (baixado do site do IEF pelo proxy BR):

> Art. 11 - Serão cobrados emolumentos referentes à emissão da Certidão de Regularidade Florestal,
> no valor de **R$ 22,35** (vinte e dois reais e trinta e cinco centavos), **corrigido anualmente
> com base na variação da Unidade Fiscal do Estado de Minas Gerais – UFEMG**.

Portaria de **26/10/2017** → o valor está em moeda de 2017 e sobe pela UFEMG.

| Elemento | Valor | Fonte |
|---|---|---|
| Base em reais | R$ 22,35 | Portaria IEF 114/2017, art. 11 |
| UFEMG 2017 | R$ 3,2514 | Resolução SEF 4.952/2016 |
| UFEMG 2026 | R$ 5,7899 | Resolução SEF 5.969/2025 |
| **Quantidade em UFEMG** | **6,873962** | 22,35 ÷ 3,2514 |
| **DAE em 2026** | **R$ 39,80** | 6,873962 × 5,7899 |

✅ **LIGADA em 2026-08-31, por decisão do dono.** `ADVOCACIA_FLORESTAL_MG_DAE_UFEMG=6.873962` e
`certidao_florestal_mg` acrescentada ao CSV `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS`; `config:cache`
refeito em app + 3 workers + scheduler e `queue:restart` dado. `pronta()` = `true`, a fonte aparece
na vitrine em PF e PJ a **R$ 79,80**, e `aplicavelPara()` recusa UF ≠ MG.

Falta o único teste que a norma não faz: **conferir o valor do DAE que o IEF gera de fato** no
primeiro pedido. Se divergir de R$ 39,80, corrigir a chave — o preço acompanha sozinho.

⚠️ **Com essa DAE, a escada de margem do ONR fica INERTE: o piso de R$ 40 vence nos 4 tiers.**
Todo mundo — Corporativo a avulso — paga **R$ 79,80** (39,80 de repasse + 40,00 de margem). 25%
sobre R$ 39,80 são R$ 9,95, um quarto do piso. Ou o piso é o preço real do atendimento humano e a
escada some da conversa aqui, ou o piso está alto demais. Decisão comercial, não bug.

### Descartado no caminho (não reler)

| Achado | Por quê |
|---|---|
| Item 2.9 "Emissão de certidão" = 15 UFEMG, tabela SEF | São certidões **da SEF** (débito fiscal, situação cadastral), não a florestal |
| "124 UFEMG" de um resultado de busca | Sem lastro; era simulação de tela |
| Taxa Florestal (Lei 4.747/68, Dec. 47.580/18) | Tributo sobre consumo de produto florestal — outra coisa, não emolumento de certidão |

### Links (todos lidos pelo proxy BR — o IEF cerca IP estrangeiro)

- Portaria 114/2017 em PDF: `ief.mg.gov.br/documents/51853/7594468/Portaria_IEF_Nº_114_-_Certidão_de_Regularidade_Florestal/26ece5da-2b44-174f-f8ae-8fe60a6dcd92?version=1.0&t=1723742693012` — **é este o arquivo com o art. 11**
- Página da certidão: https://www.ief.mg.gov.br/w/certidao-de-regularidade-florestal
- Histórico da UFEMG (2003→2026): https://www.fazenda.mg.gov.br/empresas/legislacao_tributaria/resolucoes/ufemg.html
- Tabela Taxas de Expediente 2026 (confirma UFEMG 5,7899 no cabeçalho): https://www.fazenda.mg.gov.br/export/sites/fazenda/empresas/taxas/taxa_expediente/Taxas-de-Expediente2026.pdf
- 🔴 **`images/stories/2017/FLORESTAS/.../Anexo_I_-_Requerimento...doc` agora dá 404** — o link da página do IEF está quebrado. O requerimento sai do PDF da Portaria (os anexos estão nele).
- Emissão de DAE (SIARE, *Receita de outros órgãos*): https://www2.fazenda.mg.gov.br/arrecadacao/
- Consulta DAE do IEF: https://www.ief.mg.gov.br/consulta-dae — só consulta pagamento já emitido, não tem tabela de preço

## ⏳ O card da espera (2026-08-31)

O banner "aguardando emissão" virou painel com **contador, barra do prazo e trilha de datas**
(pedido → protocolo no IEF → fim do prazo, que é também o marco do estorno). A previsão sai do
PEDIDO, então ela anda quando o operador protocola.

🔴 Dois defeitos que só apareceram no pedido real #18: a fonte não gravava
`status_consulta = 'EM_EMISSAO'`, e sem esse campo **o painel não aparecia** e o lote se carimbava
"Sucesso" verde sobre uma certidão a 30 dias dali. Corrigido, com fallback pelo badge para os
pedidos que já estavam em curso. Desenho completo em
[`../produtos/consulta-cnpj/README.md`](../produtos/consulta-cnpj/README.md).

## 🛡️ Endurecimento do caminho (2026-08-31)

Auditoria de ponta a ponta antes do primeiro pedido real: **7 defeitos** achados e corrigidos, todos
com teste-guarda em `tests/Feature/Advocacia/AtendimentoAssistidoFluxoTest.php` (9 testes). Os dois
piores: o card do cliente ficava preso em *"Aguardando emissão"* depois de o dinheiro voltar (guard
de interface errado, atingia o CJF também), e o relógio de 30 dias corria da COMPRA em vez do
protocolo — um fim de semana na fila já matava um pedido que a origem estava processando dentro do
prazo. Tabela completa em [`utam.md`](utam.md) §F6c.

Provado que os testes pegam de verdade: repondo o guard antigo, o teste do card fica **vermelho**.

## 🌎 Vende para todo o país, com aviso (2026-08-31)

A fonte **não é mais MG-only**. O escopo da Portaria é a atividade florestal EM MINAS, não a sede do
alvo — empresa de fora com serraria, carvoaria ou consumo de madeira no estado precisa da certidão,
e o gate por UF da sede escondia essa venda. Hoje `aplicavelPara()` só exige a DAE configurada, e a
vitrine avisa antes do pagamento: *"vale pela atividade florestal em Minas Gerais, não pela sede —
peça se o alvo explora, transporta ou consome produto florestal no estado."*

## 🔴 Achado que muda a operação, e ainda não foi tratado

A página do IEF diz:

> certidões de **grandes consumidores** são emitidas pela Gerência de Produção e Reposição Florestal
> (GPRF); as de **pequenos e médios**, pelas **Unidades Regionais do IEF**

Ou seja, **o lugar de protocolar muda conforme o porte** — não há balcão único. Confirmar no
primeiro pedido real. Hoje o campo *Observação* da fila do admin serve para anotar a unidade; se
virar regra, vira campo próprio.

## O que ficou pronto nesta sessão

### 1. TJSP — 5 certidões de distribuição · **vendendo**
Falências · inventários · cível · criminal · execução criminal, R$ 2,00 cada. As 5 protocoladas e
baixadas de verdade (certidões 4276280/84/4276313/14/15), PDF de cada uma conferido contra o modelo
pedido. Custo R$ 2,92. A `certidao_tjsp` velha saiu da vitrine.

O smoke desmentiu 3 declarações do painel do provedor (`rg`/`cin`, `genero` e `nome_mae` são
exigidos muito além do que ele diz) e expôs um bug nosso: a etapa 2 montava o alvo cravado em CNPJ,
então **toda fonte de 2 etapas de pessoa física falhava depois de protocolada e paga**.

### 2. Certidão Florestal do IEF — construída como **atendimento assistido**
A origem não tem porta automática (requerimento no SEI, análise humana, 30 dias) — medido, inclusive
pelo proxy BR e contra o EcoSistemas, que tem 8 rotas todas atrás de gov.br.

- `AtendimentoAssistidoProvider` (provider `assistido`): aceita a etapa 1 sem sair para a rede.
- `CertidaoFlorestalMgFonte`: MG-only, PF e PJ, entrega pela trilha de e-mail existente.
- `/app/admin/atendimento-assistido`: a única tela que sabe que é manual — registrar protocolo e
  entregar o PDF.
- **Preço = DAE + margem da MESMA escada do ONR** (5% Corporativo · 10% Escritório · 15% Equipe ·
  25% demais), com **piso de R$ 40** porque percentual sozinho não paga trabalho humano.

### 3. Correções de exibição (todas com teste-guarda)
- Certidão emitida sumia da ficha do alvo, ou era carimbada "Não consultada" por cima de documento pago
- Chave crua (`certidao_tjsp_falencias`) vazando em e-mail e no badge de progresso — 36 pontos usavam
  a chave como fallback; agora `App\Support\NomeFonte` humaniza
- **Certidão negativa anunciada como "nada encontrado"** — o lote #432, com 2 certidões do TJMG pagas
  e entregues, dizia ao cliente que a fonte não localizou correspondências
- Tela do atendimento vinha sem layout (fragmento em vez de `autenticado.layouts.app`)
- Colisão de `resultado()` global entre dois testes, que travava a suíte INTEIRA

### 4. Comando novo
`certidoes:vincular-orfaos --user=N --aplicar` — dá lote (sem cobrança, sem lançamento no ledger) a
pedido concluído que ficou sem nenhum, para o documento aparecer no histórico. Usado nos lotes
#457 e #458.

## O que falta

| # | Item | Quem |
|---|---|---|
| 1 | ✅ **Feito 2026-08-31** — taxa achada na norma, chave preenchida, fonte VENDENDO a R$ 79,80. Resta bater contra o DAE emitido no primeiro pedido | — |
| 2 | **EM CURSO: pedido #18 (lote 460), prazo até 30/09.** Rodar no SEI ponta a ponta — mede o prazo de fato e confirma a regra GPRF × Unidade Regional | dono |
| 3 | **Commit**: o working tree tem ~461 arquivos misturados com outra sessão. Nada foi commitado | decidir |
| 4 | UTAM: **Cartão CNPJ** (sem caminho — é grátis no site da Receita) e **Juntas MG/ES/RO** (dependem de terceiro aprovar) | decisão comercial |

**Placar UTAM: 7 de 8 itens entregam consulta.** Cível e Criminal SP saíram de suspensos com o TJSP
de hoje — o doc já foi corrigido, porque a lista de frases a mandar ao cliente ainda dizia o contrário.

## Estado técnico

- Suítes tocadas: **916 unit + 12 da fonte florestal**, verdes. Rodar em banco isolado —
  o `oficialdata_test` é compartilhado com outra sessão e dá deadlock/tabela faltando.
- `config:cache` refeito em app + 3 workers + scheduler; `queue:restart` dado.
- Os 5 e-mails do TJSP que saíram com a chave crua foram **reenviados corrigidos**.
