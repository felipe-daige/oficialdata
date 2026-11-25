---
status: concluido
atualizado: 2026-11-24
owner: Felipe
tags: [plataforma, camada-consultas, admin, observabilidade]
---

# Tempo por fonte

> **Tela:** `/app/admin/fontes/tempos` (Admin → Fontes → Tempo por fonte) · **Trilha:** `/app/admin/consultas`
> **Origem:** pedido do Felipe em 2026-09-25, depois de "quanto demora a visualização de matrícula?"
> só ter resposta reconstruindo datas de lote à mão — com UM caso bom de amostra.

## O que é medido

Duas esperas diferentes, e as duas aparecem na tela:

| Medida | De onde vem | O que responde |
|---|---|---|
| **Chamada à origem** | `fonte_chamadas` (nova), uma linha por chamada externa | quanto a tela de processamento espera |
| **Entrega de duas etapas** | `certidao_pedidos` (`solicitado_em → concluido_em`) e `pesquisa_previa_pedidos` (`enfileirado_em → respondido_em`) | do pedido aceito ao documento na mão |

A chamada é gravada no `ProviderObservado` — o ponto por onde passa TODA chamada a provedor, o
mesmo que alimenta o ledger de custo e o breaker. Entra inclusive a que estoura em exceção
(`status = excecao`), com o tempo que levou até estourar: medir só as que responderam mostraria a
origem mais rápida do que ela é. O contexto (lote, origem, fonte da família) é lido do
`RegistroCustoProvedor`, que o job já marca e limpa — custo e tempo falam do mesmo lote.

A entrega **existe para trás**: as datas dos pedidos sempre foram gravadas. A chamada começa a
valer em **2026-09-25**; não há como reconstruir o passado.

## Regras da tela

- **Mediana antes da média.** Um timeout de 9 min puxa a média de uma fonte de 2 min para o dobro;
  a mediana é o "normalmente leva X". p95 é o caso lento que ainda acontece.
- **Falha fica fora da mediana.** `retry`, `fatal` e `excecao` contam na coluna Falhas, com o tempo
  médio que custaram. `nao_aplicavel` (guarda de teste, não chamou nada) não entra em lugar nenhum.
- **Chamada fora do catálogo** (`matric/lista`, `info-conta`, probe) agrupa pelo slug e aparece
  marcada — também é espera, e a leitura de saldo que levou 5 min no lote #773 era uma delas.
- Períodos fixos: 7, 30, 90 dias (padrão 30).

## Na trilha de consultas

- **Cabeçalho síncrono:** “Processamento: X”, de `consulta_lotes.created_at` a `processado_em`.
- **Execução assíncrona registrada (20/10/2026):** três tempos por pedido, lidos em lote por página:
  **Pedido** (início → protocolo confirmado; em certidões genéricas, `solicitado_em` é o aceite;
  no ONR legado, fechamento do lote como fallback), **Resultado** (protocolo →
  `correlacao.medicao_entrega.pdf_validado_em`) e **Repasse** (PDF válido →
  `certidao_pedidos.concluido_em`, apenas quando `baixada`). Pesquisa Prévia lê `pago_em`,
  `respondido_em` e o rastro `resultado_dados.pesquisa_previa_bens.entregue_em` do mesmo alvo;
  esse último é a marca do fluxo de entrega, não confirmação de download ou do instante de commit.
  Repasse significa resultado disponível
  no sistema/API, sem afirmar retirada pelo cliente. Ausência de marco histórico = “não medido”.
  Espera em aberto tem contador; nova leitura da página atualiza os estados. Horários em Brasília,
  preservando UTC na persistência. [Contrato da trilha](../../produtos/admin/README.md#trilha-de-consultas-por-usuário).
- **Linha da fonte:** soma de `fonte_chamadas` do par (lote, fonte), pela MESMA regra do custo:
  num lote de vários alvos a linha fica sem número em vez de ratear.

### Onde a divisão em três etapas se aplica — 20/10/2026

O critério é **o ciclo real daquela execução**, nunca o nome “certidão”, a classe da fonte,
a fila Laravel ou o HTTP `202`. A fila pode executar uma fonte inteiramente síncrona.

| Execução observada | Tempos exibidos |
|---|---|
| Cadastro, consulta fiscal, busca processual ou certidão com resultado na mesma execução, sem pedido de entrega posterior | Somente **Processamento** |
| Inteiro teor ou visualização de matrícula protocolados com acompanhamento posterior | **Pedido → Resultado → Repasse**, com os marcos existentes |
| Certidão que gera `certidao_pedidos` para conferência posterior ou entrega por e-mail | As três etapas **naquela execução**; a mesma fonte pode ter outras consultas síncronas |
| Pesquisa Prévia em `pesquisa_previa_pedidos` | As três etapas pelo protocolo/pagamento, resposta observada e rastro de entrega |
| Cotação, orçamento aguardando aprovação, orçamento cancelado ou ato explicitamente recusado antes do protocolo | Sem três tempos de emissão; não iniciar espera fictícia na origem |
| Pedido assistido aprovado e ainda sem protocolo externo | **Pedido** em andamento; **Resultado** só começa em `protocolado_em` |
| Verificação automática de processo/parte/OAB, retentativa técnica ou comprovante/complemento de resultado já obtido | Não transforma o processamento principal em três etapas de emissão |

Em lote misto, cada pedido assíncrono é identificado pela fonte/alvo. Filtros usam as mesmas linhas
da trilha (incluindo a chave comercial/direta); um recorte síncrono não herda os tempos de outra
fonte ou alvo do lote. Histórico sem medição permanece “não medido”. Estado `disponivel` sem hora
do recebimento não mantém contador de espera na origem: o resultado já chegou.

## Matrículas por UF — entregue em 13/11/2026

**Por quê:** clientes sempre perguntam quanto demora a resposta das 3 APIs de matrícula. Por ora a
resposta é do Felipe (uso interno); depois vira documentação pública de cada endpoint.

**Abordagens:** (A) bloco por UF nesta tela, calculado na hora — **escolhida**; (B) comando diário
que regrava um `.md` — descartada (arquivo sujo na working tree, número velho entre rodadas);
(C) A+B — duplicação sem ganho agora.

- Bloco **"Matrículas por UF"** em `/app/admin/fontes/tempos`: linha = UF; colunas por serviço
  (pesquisa prévia, visualização, inteiro teor) com nº de entregas, mediana, p90 e data da última entrega.
- Mesmos intervalos da tabela de entrega: `certidao_pedidos.solicitado_em → concluido_em`
  (`registradores_matricula`, `registradores_certidao`, estados disponível/baixada, UF de
  `alvo_contexto.uf`) e `pesquisa_previa_pedidos.enfileirado_em → respondido_em` (coluna `uf`).
- Inteiro teor mostra também **horas úteis** (`ExpedienteCartorio::minutosUteisEntre`), comparável
  ao prazo de 4 h úteis do cartório.
- Usa o histórico inteiro, não o período de 7/30/90 dias da tela (a amostra é pequena); a data da
  última entrega indica se o número está velho. Falhas ficam fora da mediana, como no resto da tela.
- Cálculo em método próprio do `TemposFontesService`, recebendo amostra mínima: hoje 1 (mostra
  tudo); a futura doc pública reaproveita com corte maior.
- Fora do escopo agora: exibição pública, separação por cartório/município.
- [x] Entregue: `TemposFontesService::matriculasPorUf(int $minAmostra = 1)` + 3ª seção da tela; testes em
  `tests/Feature/Provedores/TempoPorFonteTest.php`. Validado em claro/escuro, 1440 e 390 px (tabela rola na
  horizontal no celular). UF fora do formato de duas letras cai em "—". Horas úteis usam a
  janela única do expediente (09–16 de Brasília, feriados nacionais): em UF de outro fuso ou com feriado estadual o número é aproximado. Primeira leitura real: visualização ~2–4 min em SP/MT/MS/MG; inteiro teor 26 min–2 h 29 min úteis (MT/MS/SC).

## Motivo da tentativa que falhou (24/11/2026)

O `ProviderObservado` também escreve no `laravel.log` (`consulta.tentativa_falhou`) toda resposta
`retry` ou `fatal`: lote, origem, fonte, provedor, slug, código, custo e o motivo, com CPF, CNPJ e
número de processo trocados por `[documento]` (300 caracteres). Existe porque `_fontes_erro` guarda
só a última mensagem e some quando a fonte responde: no lote 1170 uma passada de R$ 1,48 do TJBA PJe
falhou, a seguinte entregou, e o motivo só foi achado no log do transporte do PJe. Consulta:
`grep -a consulta.tentativa_falhou storage/logs/laravel.log` (horário em UTC).

## Limites conhecidos

- Hit do dedup intra-lote não passa pelo provider e não gera linha (replay não é medição).
- Fonte de espera curta que só **enfileira** (pesquisa prévia) grava a chamada em milissegundos; a
  espera real dela está na tabela de entrega.

## Histórico de visualização de matrícula — 08/10/2026

Leitura dos cinco pedidos `registradores_matricula` em estado `baixada` na produção:
lotes 355 (378 s), 774 (79 s), 789 (110 s), 810 (123 s) e 901 (127 s).
Mediana 123 s; média 163,4 s; mínimo 79 s; máximo 378 s. O intervalo é
`solicitado_em → concluido_em`: protocolo aceito até entrega pelo sistema, incluindo conferência
e arquivamento; não mede o instante exato de disponibilização pelo cartório nem a chamada inicial.
A referência anterior de 48 minutos para o lote 355 não corresponde aos timestamps atuais:
`2026-08-22 01:19:39 → 01:25:57` UTC, ou 6 min 18 s.

## Log

- **2026-11-24**: `consulta.tentativa_falhou` no log para toda tentativa `retry`/`fatal`, sem documento (`ProviderObservadoTest`).

- **2026-11-13** — Bloco "Matrículas por UF": mediana, p90, entregas e última entrega por UF nas 3 APIs de matrícula; inteiro teor também em tempo útil.

- **2026-10-20** — Classificação por execução revisada: processamento único nas síncronas; três etapas nas certidões diferidas e Pesquisa Prévia; orçamento/recusa separados, assistência sem protocolo não inicia espera e filtros não misturam fontes/alvos.

- **2026-10-20** — Trilha separa pedido, espera pelo PDF válido e disponibilização; fechamento do lote deixa de se apresentar como duração total da consulta assíncrona.

- **2026-10-08** — Histórico real de visualizações conferido no banco: cinco entregas, mediana
  2 min 3 s; corrigida a referência de 48 minutos do lote 355 pelos timestamps atuais.

- **2026-09-25** — Entregue: `fonte_chamadas` (criada em produção no mesmo dia, dentro da migration
  do ledger), `RegistroTempoChamada`, `TemposFontesService`, tela e tempos na trilha.
