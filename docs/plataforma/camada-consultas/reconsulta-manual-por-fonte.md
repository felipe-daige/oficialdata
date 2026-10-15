---
status: concluido
atualizado: 2026-10-14
owner: OficialData
tags: [plataforma, camada-consultas, reconsulta-manual-por-fonte]
---

# Reconsulta no lote à la carte: preço por FONTE, e "Consultar novamente" refazendo a seleção

## Verificação da franquia mensal (2026-10-07)

- [x] Fluxo por fontes conferido no código e rotas: o POST de “Consultar novamente” usa
  `ConsultaController::executarFontes` → `ExecutarLoteAvulsoService::executar`, que aplica a
  franquia restante por fonte × alvo antes do débito e registra o consumo no novo lote.
  Repetir o mesmo alvo consome novamente a cota; o excedente segue o preço vigente do plano.
- ~~O modal ainda usa só `CatalogoFontesAvulsas::precificar`, sem `aplicarFranquia`~~ — resolvido
  em 2026-10-14: o lote à la carte não tem mais modal; a tela de consulta cota pela
  `calcularCustoFontes`, que já aplica a franquia. O modo legado `plano` é outro caminho
  (`ConsultaController::executar`), sem esta alocação por célula.
- Limitação concorrente existente: alocação/preço e reserva não estão na mesma transação.
  `FranquiaCota::reservar` reconfere sob trava e não ultrapassa o ledger, mas a célula que perde
  a última unidade para outro lote já foi precificada a zero e não é recobrada.
- Validação: `LoteReservaFranquiaTest`, `FranquiaCotaTest` e `ConsultarNovamenteAlaCarteTest`:
  38 aprovados / 7 falhas. Passaram os cenários de cota disponível, excedente, pesos e reserva
  esgotada. Duas falhas pressupõem Essencial sem capabilities (o plano hoje tem cotas); cinco
  esperam preços antigos de R$ 1,00 em vez da tabela atual por categoria. Sem chamadas externas.

**Status:** ✅ implementado (2026-08-11) · **Origem:** os DOIS botões da tela do lote precificavam
por plano num produto que virou fonte/kit — o formato que hoje responde por ~87% dos lotes de
consulta (33 à la carte × 5 de plano nos 30 dias anteriores).

| Botão | Sintoma | Onde |
|---|---|---|
| **↻ Reconsultar (fontes com falha)** | desligado no lote à la carte: preço saía R$ 0,00 | [parte 1](#1-a-unidade-de-cobrança-acompanha-o-formato-do-lote) |
| **Consultar novamente (tudo)** | oferecia a escada de planos; sem plano casando, o `<select>` caía no **Gratuito R$ 0,00** | [parte 2](#consultar-novamente-refaz-a-seleção-não-um-plano) |

## Contexto

A reconsulta manual (`RetryConsultaService`, doc do fluxo em
[`auto-retry-e-dedup-intra-lote.md`](auto-retry-e-dedup-intra-lote.md)) nasceu quando **todo lote
tinha plano**. A unidade de cobrança era o CNPJ afetado, a `R$ preço-do-plano × 50%`.

Quando a consulta virou **à la carte (fontes + kits)** o lote passou a nascer com `plano_id = null`
e `fontes_selecionadas` preenchido. Efeito no preço:

```php
// RetryConsultaService::precoPlanoRetry (antes)
return $this->aplicarDesconto($lote->plano?->custo_creditos ?? 0);   // → R$ 0,00
```

Reconsulta de graça é pior que reconsulta cara: cada clique dispara chamada paga no provedor. A
saída da época foi **desligar o botão** para esse lote — três gates `ehAvulsoPorFontes()` em
`ConsultaController` (view + `retryPendentes` + `retryExecutar`). Consequência: o vertical
advocacia inteiro ficou sem reconsulta manual, e o único caminho de recuperação era o auto-retry
in-job, que só cobre instabilidade de segundos.

## Decisão

### 1. A unidade de cobrança acompanha o formato do lote

| Lote | Unidade | Preço |
|---|---|---|
| **À la carte** (`fontes_selecionadas`) | **fonte com erro** | unitário efetivamente cobrado naquela fonte × desconto de retry |
| **Plano** (legado, monitoramento) | CNPJ afetado | preço do plano × desconto de retry — **inalterado** |

O legado ficou intocado de propósito: são poucos lotes, a escada de planos está em saída e ratear
o preço de um bundle entre fontes mudaria a conta de algo que ninguém pediu para mudar.

**O unitário vem de `CatalogoFontesAvulsas::precificar($lote->fontes_selecionadas, $userId)`**, com
a seleção INTEIRA do lote, nunca o subconjunto que falhou. `kitPara()` só casa um kit quando a
seleção bate exata — pedindo o preço de 1 fonte isolada o kit não casaria e a reconsulta sairia
**mais cara que a consulta original**. Fonte fora da seleção (o `cadastro` grátis é auto-injetado)
custa R$ 0,00.

```
Carrinho: cnd_federal + crf_fgts + sintegra  (R$ 1,00 cada, sem kit)
2 fontes falharam → reconsulta = 2 × (1,00 × 50%) = R$ 1,00     (não os R$ 3,00 do carrinho)
1 fonte falhou    → reconsulta = 1 × (1,00 × 50%) = R$ 0,50

Com kit de 40% off: unitário cobrado R$ 0,60 → reconsulta = R$ 0,30
```

### 1b. Só é oferecida a fonte que dá para ENTREGAR

Três exclusões vieram do code review (todas cobravam sem chamar o provedor):

- **Origem fora do ar** — `FonteRegistry::get()` devolve a fonte pausada/derrubada pelo breaker de
  propósito (o follow-up de 2 etapas precisa dela), mas `fontesDe()` a exclui da execução. Checar
  só `get() !== null` cobrava e o job pulava; com marca `erro_participante` o settlement ainda lia
  "entregue" e a cobrança ficava de pé. Agora a elegibilidade espelha `indisponivel()`.
- **Entrada extra ausente** — fonte com `advocacia.requisitos_alvo` (matrícula do imóvel, SQL, CAR,
  ano) cujo campo não está no `_alvo_contexto`. A reconsulta reusa o alvo gravado, não abre
  formulário: a fonte cairia em `nao_aplicavel`, sem chamada, já cobrada. Motivo `sem_entrada`.
- **Pendurada** — abaixo.

### 2. Fonte PENDURADA sai da reconsulta

Fonte com `ConsultaPendencia` `aguardando` (docs/saude-fontes/README.md) tem o **valor retido** e
reteste automático em curso. Ela continua em `_fontes_erro` — a marca de erro é gravada antes de
pendurar —, então aparecia normalmente no botão: pagar de novo por um dado que já está pago e a
caminho. Até aqui a tela só **avisava** (banner de penduradas ao lado do botão).

Agora ela é inelegível com `motivo = 'pendurada'` e a linha do modal diz *"Retestando sozinho ·
sem custo, o valor está retido até entregar"*.

### 3. O estorno tem a granularidade da cobrança

O envelope `consulta_retry_charge:{lote}:{tipo}:{alvo}` passou a ter **duas formas, e a forma é o
contrato do settlement** (`FecharRetryService`):

| Forma | Lote | Estorno |
|---|---|---|
| escalar `float` | plano | tudo-ou-nada: só estorna se NENHUMA fonte do CNPJ foi entregue |
| `['fontes' => ['chave' => valor]]` | à la carte | fonte a fonte: estorna exatamente as não entregues |

Sem isso, uma fonte que voltasse blindaria a cobrança das que re-falharam no mesmo CNPJ.

"Entregue" continua sendo **sucesso** (a fonte saiu de `_fontes_erro`) **ou** re-falha
`erro_participante` — nessa classe a fonte oficial respondeu recusando os dados e a InfoSimples
fatura a chamada (`billable: true`), então o custo repassa.

**Fonte que a própria reconsulta pendurou não é estornada aqui** (crédito dobrado, achado do code
review): o job já reteve o valor numa `ConsultaPendencia` que retesta sozinha e estorna no fim da
escada. Estornar nos dois lugares devolvia duas vezes uma cobrança feita uma vez. Toda pendência
aberta no fechamento nasceu nesta rodada — a fonte com pendência anterior nem chega a ser elegível.

Para o retido ser o valor CERTO, `montarJob` passou a levar `precosVenda` no lote à la carte: sem
ele o job caía no custo interno (`valorEstornavel`) e pendurava R$ 0,26 de uma fonte vendida a
R$ 1,00 — o estorno da pendência devolveria menos do que o usuário pagou. O mesmo `montarJob`
serve o reteste automático (`ConsultaCnpjPendenciaHandler`), que herda a correção.

A regra da pendura **não** vale no lote de plano: lá o job não recebe `precosVenda`, a pendência
retém o custo interno e pular o estorno deixaria o usuário pagando a diferença.

## "Consultar novamente" abre a TELA de consulta preenchida (2026-10-14)

🔴 **Substitui o modal à la carte descrito na seção seguinte**, que fica como histórico. O modal
refazia todas as fontes, em todos os alvos, a preço cheio e com os parâmetros congelados. No lote
930 isso era pagar R$ 4,90 para repetir a consulta em MS — a UF errada, escolhida na tela — sem
poder corrigir o lugar nem desmarcar o que já tinha dado certo. E o modal mandava a UF do contexto
**sem** o município: a reconsulta sairia em "MS + ITAJAI", lugar nenhum. O uso real também pedia
outra coisa: em 45 dias, 68 de 159 lotes voltaram a um alvo já consultado, e 34 deles para fontes
DIFERENTES.

Agora o lote à la carte devolve o modo `tela` sempre, montado por
`App\Services\Consultas\ReconsultaPelaTela`:

| Peça | O que faz |
|---|---|
| `oferta($lote, $userId)` | link `GET /app/consultas?fonte=…&alvo=…&reconsulta={lote}` (alvos da carteira, teto de 50 na URL) + `participante_ids`/`cliente_ids`/`fontes` para o "Monitorar esta seleção". Não chama a matriz de aplicabilidade no render do lote. As fontes vêm de `fontes_selecionadas` **mais** as descartadas em `_fontes_excluidas` por `fora_de_cobertura`, `falta_dado` ou `indisponivel` (nunca `incompativel_tipo`): no 930 a CND Municipal caiu por cobertura em Dourados e o 947, já na sede coberta, rodou sem ela. Se ainda não couber, a tela descarta de novo, sem cobrar |
| `contexto($loteId, $userId)` | os dados com que o lote saiu, por alvo (`tipo:id`), lidos do `_alvo_contexto` — lista FECHADA de campos, datas normalizadas, `nome` só em PF. `null` para lote de outra conta |
| escopo | `uf`/`municipio` voltam JUNTOS e só quando divergem do endereço da Receita **e** o lote tinha fonte de lugar deliberado (tribunal, junta, prévia). Só com fontes do domicílio fiscal (`EscopoConsulta::DOMICILIO_FISCAL`: SINTEGRA, CND Estadual/Municipal), lugar fora da sede foi erro e a tela volta para a sede — senão o 930 voltaria em MS para sempre. Sem sede conhecida (PF), o contexto volta como está. `comarca` volta quando existe |

A tela de consulta (`fontesIndex`) junta esse contexto ao `dadosPf` de cada alvo por baixo da
identidade durável e devolve `prefill.reconsulta`. O JS ignora o rascunho da sessão quando há
reconsulta (senão trocaria as fontes do lote pelas da última consulta montada na aba), mantém o
`dadosPf` também em PJ e mostra *"Refazendo a consulta #N"* com link para o lote. Preço, fonte
pausada, requisito faltando, finalidade sensível e lugar são decididos pela tela, como em toda
consulta; o aviso de sede da Receita (mesma data) aparece quando o lugar trazido não é a sede.

O lote de PLANO segue com o modal da escada. O "Consultar novamente" do modal de falhas
(`_retry-corpo`) aponta para o mesmo link. Testes: `ConsultarNovamenteAlaCarteTest` (9).

## "Consultar novamente": refaz a seleção, não um plano

O botão de reconsulta TOTAL montava sempre a escada de planos e pré-selecionava
`$pl['id'] === $lote->plano_id`. No lote à la carte `plano_id` é null, **nada casava**, e o
`<select>` caía na primeira opção — que é a mais barata, porque a lista é ordenada por
`custo_creditos`. Resultado na tela: *"Gratuito — R$ 0,00/CNPJ · Custo: 1 × R$ 0,00 = R$ 0,00"*.
Confirmar entregava uma consulta cadastral no lugar das fontes pagas do lote.

`$reconsultaTudo` passou a ter dois modos, resolvidos por `ehAvulsoPorFontes()`:

| Modo | Monta | Posta para |
|---|---|---|
| `fontes` | a MESMA `fontes_selecionadas`, preço integral vigente (kit incluso), alvos PF **e** PJ | `app.consulta.nova.fontes.executar` |
| `plano` | escada de planos, alvos CNPJ (legado, intocado) | `app.consulta.nova.executar` |

Três correções que vieram junto no modo `fontes`:

1. **Alvo PF deixou de sumir.** O caminho de plano filtrava `somenteCnpj()` / 14 dígitos — num
   lote à la carte de CPF isso zerava os alvos e o botão nem aparecia.
2. **Identidade PF não é re-pedida.** `dados_pf` é reconstruído do `_alvo_contexto` persistido no
   lote (nascimento, filiação, UF, RG/CIN do atestado, ano) — o mesmo contrato que a reconsulta por
   fonte já usava.
3. **Só reoferta o que dá para entregar.** Sai da lista, com o motivo exibido no modal
   (`fontes_removidas`), a fonte que: está fora do ar/catálogo (`chavesDisponiveis`), não aceita o
   tipo de documento de algum alvo (`fontesIncompativeis`), ou exige entrada extra
   (`advocacia.requisitos_alvo`) ausente no contexto — matrícula de imóvel, SQL, CAR, ano. Essas
   voltariam INDISPONÍVEL: não cobrariam, mas apareceriam prometendo.

### Sobrou zero fonte: o botão MUDA DE DESTINO, não desaparece (2026-08-21)

Até aqui, matriz zerada devolvia `null` e o botão sumia da tela do lote — sem uma linha de
explicação e ao lado de um **"Comunicar com o suporte"** que continuava lá. Foi o que o lote **#354**
mostrou em produção: `registradores_matricula` falhou com `605`, o resultado tinha sido gravado
antes de o `_alvo_contexto` guardar os `imovel_*` (allowlist ampliada no mesmo dia, commit
`bc250b39`), a matriz derrubou a única fonte por `falta_dado` e o usuário ficou sem forma nenhuma
de repetir a consulta.

`reconsultaTudoPelaTela()` devolve um terceiro modo:

| Modo | Monta | Vai para |
|---|---|---|
| `tela` | as fontes ORIGINAIS do lote + os alvos (token `tipo:id`, teto de 50 como no link de monitorar) | `GET /app/consultas?fonte=…&alvo=…` |

Sem modal e sem preço: não há o que cobrar enquanto o dado que falta não for digitado — e a tela de
consulta é o único lugar onde ele se digita. O botão continua com o mesmo rótulo e o mesmo visual;
o `title` diz qual fonte ficou de fora e por quê (`falta_dado` = *"precisa de dados que este lote
não guardou"*). A blade **não** renderiza o modal nesse modo — ele quebraria em
`preco_por_alvo_reais`/`participante_ids`, que não existem no payload.

**Fonte sensível exige declaração NOVA** (LGPD art. 11): é outra consulta. A finalidade anterior
vai como sugestão editável no textarea, nunca como aceite herdado — o `executarFontes` revalida o
mínimo de caracteres server-side de qualquer forma.

## Arquivos

| Arquivo | Mudança |
|---|---|
| `app/Services/Consultas/RetryConsultaService.php` | preço por fonte (`precoRetryFonteAvulsa`), filtro `fontesPenduradas()`, envelope por fonte, `por_fonte` + `fontes_detalhe` no retorno |
| `app/Services/Consultas/FecharRetryService.php` | settlement lê as duas formas do envelope |
| `app/Http/Controllers/Dashboard/ConsultaController.php` | removidos os 3 gates `ehAvulsoPorFontes()`; `reconsultaTudoPorPlano()` (legado). `reconsultaTudoPorFontes()` / `dadosPfDoContexto()` / `reconsultaTudoPelaTela()` saíram em 2026-10-14 para `ReconsultaPelaTela` |
| `resources/views/autenticado/consulta/lote.blade.php` | rótulo por fonte, preço por fonte na linha do CNPJ, linha âmbar de pendurada, modal "Consultar novamente" em dois modos + link (modo `tela`) quando a matriz zera |

## Testes

`tests/Feature/Advocacia/RetryAlaCarteTest.php` (10) — preço por fonte, preço acompanhando quantas
falharam, kit na base, pendurada fora (e pendência encerrada de volta), envelope por fonte,
settlement estornando só a fonte que re-falhou, `erro_participante` não estornado, GET/POST HTTP.

`tests/Feature/Advocacia/ConsultarNovamenteAlaCarteTest.php` (14) — modo por formato de lote, alvo
PF preservado com `dados_pf` do contexto, remoção por indisponível / sem entrada (e a volta quando
o contexto tem o campo), sensível exigindo finalidade, POST cobrando a seleção inteira em lote NOVO
e — desde 2026-08-21 — os dois cenários de matriz zerada caindo no modo `tela` (fonte pausada e o
caso do imóvel sem `imovel_*`, que é o lote #354), com a tela renderizando o LINK e não o modal.

`tests/Feature/RetryFontesFalhaTest.php` (41) segue verde sem alteração — é a garantia de que o
caminho de plano não mudou.

## Preço dinâmico: sempre precificar COM o alvo

`CatalogoFontesAvulsas::precificar($fontes, $userId, $alvo)` tem um 3º argumento. Fonte
`FontePrecoDinamico` (emolumento de cartório: R$ 9,79 em BH × R$ 52,18 no RJ) só resolve o preço
real com o alvo; **sem ele cai no `precoReferencia()`, que é um PISO**. Consequências de omitir,
todas encontradas no 2º code review:

- o modal cotaria o piso e o `executarFontes` debitaria o valor real — várias vezes maior;
- a reconsulta cobraria o piso;
- pior: `montarJob` alimenta o `valor_retido` da pendura, e `pendurar()` faz `updateOrCreate` —
  o reteste automático **sobrescreveria** um valor retido correto pelo piso, e o estorno final
  devolveria menos do que o cliente pagou.

Por isso o preço é memoizado por **(lote, alvo)**, não por lote, e o total do modal é a **soma por
alvo** (`preco_uniforme` decide se a tela pode mostrar "N × unitário" ou só o total).

Na reconsulta manual, `montarJob` recebe o mapa **já com desconto** — o que aquela execução
cobrou. Passar o preço cheio faria a pendura reter R$ 1,00 de uma fonte cobrada a R$ 0,50 e, no fim
da escada, devolver ao cliente o dobro do que ele pagou.

O discriminante do `precosVenda` é `ehAvulsoPorFontes()`, **não** `$lote->plano`: lote de clearance
tem plano e fontes nulos, e `precificar([])` devolve `[]` — um array, não `null` —, o que zeraria
`valorEstornavel` de todas as fontes.

## Gotchas

- **`chavesDisponiveis()` depende de `Fonte::pronta()`**, que exige
  `consultas.infosimples_ativo` + token. O container de teste neutraliza esses toggles, então
  nenhum kit casa lá por padrão — teste de kit precisa ligar os dois via `config()->set`.
- `precificar()` roda 1× por lote (memo `precosVendaMemo`): `pendentesRetry` é chamado no render da
  tela e de novo dentro de `executar`.
- O preço da reconsulta é **recalculado no momento do clique**, não lido do que foi cobrado no
  lote — o lote só guarda o agregado `creditos_cobrados`. Se o admin mudar `fonte_precos` ou
  desativar o kit entre a consulta e a reconsulta, o preço muda junto. É o comportamento certo
  (preço vigente); por isso o modal diz "desconto sobre o preço **atual** da fonte" e não "sobre o
  que você pagou".

## Log de progresso

- 2026-10-07 — Auditoria de “Consultar novamente”: franquia aplicada na execução por fontes;
  registrados preview sem cota, caminho legado separado e limite concorrente da reserva.
