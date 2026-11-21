---
status: concluido
atualizado: 2026-11-08
owner: Felipe
tags: [produtos, monitoramento-processos, linha-do-tempo]
---

# Linha do tempo do processo (`/app/processos/{id}`)

> **Status:** entregue — 2026-08-01
> **Owner:** Felipe
> **Depende de:** [README do monitoramento](README.md) · [filtro de movimentações](filtro-movimentacoes.md)

## Contexto

- [x] 08/11/2026 — Substituição de papéis na exibição do diff conserva os dois retratos, sem inventar polos vazios. Falso evento legado do processo 17080 removido com backup; detalhe e validação no [README](README.md#falso-alerta-de-partes-na-migração--08112026).

A tela do processo exibia **quatro blocos separados**, um por coleção da resposta da fonte:
movimentações, petições, audiências e nada para alterações cadastrais. Espelhar o formato da API na
tela é o defeito: o advogado não pensa em "coleções da resposta", pensa em *o que aconteceu neste
processo, em ordem*.

Além disso havia uma perda silenciosa de informação. A fonte devolve só o **estado atual** do
processo — quando o feito muda de vara, troca de juiz ou o valor da execução é retificado, o
`UPDATE` sobrescrevia o campo e **apagava a evidência de que houve mudança**. Redistribuição de
competência é fato processual, e o e-SAJ frequentemente **não** publica movimentação
correspondente.

## O que foi feito

### 1. Trilha de alterações cadastrais (persistência)

Tabela nova `processo_alteracoes` (dentro da migration existente
`2026_07_31_000003_create_processos_tables.php` — regra do projeto: editar, nunca criar migration
nova; em prod o delta foi aplicado à mão com o mesmo blueprint).

| coluna | papel |
|---|---|
| `processo_id` | FK cascade |
| `campo` | coluna de `processos` que mudou |
| `de` / `para` | valores normalizados |
| `detectada_em` | quando a **varredura viu** (não quando o tribunal fez — inobservável por esta via) |

Campos rastreados (`ProcessoAlteracao::ROTULOS`): `classe`, `assunto`, `foro`, `vara`, `juiz`,
`valor_acao`, `polos`. Ficam de fora `extras` (cresce a cada petição — viraria ruído diário) e os
metadados de varredura (não são fato do processo).

O diff roda em `PersistenciaProcessos::diffCadastral()`, **antes do `save()`** — depois do UPDATE o
valor antigo não existe mais em lugar nenhum. Três casos **não** são alteração, de propósito:

- **dirty espúrio** — `decimal:2` volta como string e a ordem de chaves do jsonb varia; a comparação
  é feita sobre forma canônica (`valorComparavel`), senão a trilha ganharia linha a cada varredura;
- **`null` → valor** — é a ficha sendo completada, não ato do tribunal ("Juiz mudou de — para
  Fulano" seria mentira);
- **valor → `null`** — a fonte omitiu o campo nesta passada. Omissão não prova remoção, e a
  paginação instável do e-SAJ já provou que ausência ≠ inexistência.

Primeira captura nunca gera alteração (mesma lógica de linha de base das movimentações).

### 2. Trilha única (apresentação)

`App\Services\Monitoramento\LinhaDoTempoProcesso::montar()` funde em uma coleção ordenada:

| fonte do evento | grupo | cor |
|---|---|---|
| `processo_movimentacoes` tier `CRITICO` | `prazo` | `#b45309` |
| `processo_movimentacoes` tier `RELEVANTE` | `andamento` | `#4338ca` |
| `processo_movimentacoes` tier `RUIDO` | `interno` | `#9ca3af` |
| `processo_alteracoes` + `extras.historico_classes` | `alteracao` | `#0f766e` |
| `extras.audiencias` | `audiencia` | `#7c3aed` |
| `extras.peticoes_diversas` | `peticao` | `#374151` |
| `distribuicao_em` | `marco` | `#1f2937` |
| `primeira_vez_em` ("Encontramos este processo") | `marco` | `#1f2937` |
| `monitorado_desde` ("Começamos a acompanhar") | `marco` | `#047857` + destaque |
| trava (sem assinatura) | `marco` | `#b91c1c` |

O marco do acompanhamento tem **cor própria** (`LinhaDoTempoProcesso::COR_ACOMPANHAMENTO`, o mesmo
emerald do badge "Monitorado") e realce visual — marcador maior com halo e card tingido, via estilo
inline. É o único evento da trilha que é **nosso**: a fronteira entre o histórico herdado da fonte e
o que passamos a garantir. A distribuição continua cinza; o chip do filtro segue com a cor do grupo.

### Descoberta ≠ acompanhamento ≠ trava (2026-08-03)

`primeira_vez_em` é **descoberta** (a busca paga achou o processo). `monitorado_desde` é
**acompanhamento** (o usuário assinou). Eram a MESMA linha, e por isso todo processo do acervo —
inclusive os nunca assinados — exibia "Começamos a acompanhar este processo". Em produção isso valia
para os 75 processos: nenhum estava monitorado. São três estados, nunca dois:

- **Descoberta** — sempre, em `primeira_vez_em`. Cinza de marco.
- **Início do acompanhamento** — só se `monitorado`, na data da **assinatura**. Datar pela descoberta
  creditaria meses de vigilância que ninguém prestou.
- **Trava** — só se **não** monitorado, ancorada em `ultima_verificacao_em`.

A trava existe porque uma linha do tempo que simplesmente PARA é indistinguível de um processo sem
movimento, e essa confusão é a mais cara do produto: o advogado conclui "não aconteceu nada" quando o
certo é "ninguém foi olhar". Três detalhes que não são estética:

- **Ancorada na última leitura, nunca em `now()`** — ela marca até ONDE se sabe. `now()` faria a
  fronteira andar sozinha todo dia, fingindo leitura que não houve.
- **Peso explícito `-1`** (vence até `prazo`): fronteira que aparece depois do que delimita não
  delimita nada.
- **Não colapsa** em "Ler o teor completo": o texto dela não é teor de ato, é a única frase que
  precisa ser lida.
- **Imune aos chips do filtro** (`data-trava` no `<li>`): filtrar "Prazos e decisões" num processo
  descoberto esconderia a trava e devolveria "só tem esses prazos, nada mais aconteceu" — a leitura
  que ela existe para impedir. Não entra na contagem de visíveis, senão o "Nenhum evento deste tipo"
  nunca apareceria.

> ⚠️ **Card comercial não vai para o PDF.** `LinhaDoTempoProcesso::TIPOS_COMERCIAIS` (`trava` e
> `travado`) é a lista que o `ProcessosController::eventosDoRelatorio()` filtra. O relatório sai com
> a marca do escritório e é repassado ao **cliente final do advogado**: um "ative o monitoramento" ou
> "Assine para ver" ali é upsell do OficialData dentro do entregável alheio, e ainda conta ao cliente
> que o caso não está sendo acompanhado. Vazou **duas vezes** — com `trava`, e depois com `travado`,
> porque o filtro nomeava um tipo só. Card comercial novo se registra na constante.

### A trava tem DUAS bordas: parar não retoma o que foi entregue (2026-08-19)

`desativar()` sempre prometeu, em docblock, que *"o acervo e a timeline ficam — o usuário pagou por
eles"*. Não ficavam: a fronteira comercial conhecia só a borda da **descoberta**, então desligar o
monitoramento engolia de volta **toda a trilha da assinatura** para dentro do cartão "Assine para
ver" — vender de novo o que já tinha sido entregue e lido.

Coluna nova `processos.monitorado_ate` (na migration existente `2026_07_31_000003`; em prod o delta
foi aplicado à mão, mesmo blueprint), carimbada por `MonitorarProcessoService::desativar()`. A regra
passou a ser **fora de toda cobertura paga**, com duas bordas:

```
descoberta ──┬── janela paga (assinatura) ──┬── carona/silêncio
   aberto    │           aberto             │      TRAVADO
             │                              monitorado_ate
      primeira_vez_em + 5min
```

- `Processo::foraDaCobertura($detectadaEm)` é a regra em PHP — mora no processo porque a janela é
  dele, e movimentação e alteração cadastral fazem a mesma pergunta (antes cada uma tinha sua cópia
  da conta).
- Espelhos em SQL: `ProcessoMovimentacao::scopeForaDaCobertura()` (renomeado de `aposDescoberta`) e
  o trecho cru do `AcervoAgrupado`, que agrupa por parte e não passa pelo scope. **São três formas
  da mesma regra — mudança tem de tocar as três.**
- `monitorado_ate` é **marco d'água, não histórico de janelas**: com duas assinaturas separadas, o
  intervalo do meio já foi revelado pela segunda (assinar abre tudo), e re-trancá-lo depois
  esconderia o que o usuário viu. Basta o carimbo mais recente.
- **Pausa não carimba.** `pausarPorSaldo()` e a pausa por cobertura mantêm `monitorado = true` — a
  assinatura continua de pé e nada trava. Só `desativar()` (o "parar de monitorar" manual) fecha a
  janela.
- Backfill de 2026-08-19: os processos já parados receberam `monitorado_ate = ultima_verificacao_em`
  (2 linhas em prod). A data do desligamento não existia em lugar nenhum — a última leitura é o
  proxy mais próximo, e erra para o lado de **manter aberto**.

Ordenação por **dia**, não por timestamp: movimentação é data pura e alteração tem hora — comparar
timestamp jogaria toda alteração acima das movimentações do mesmo dia por acidente de precisão.
Dentro do dia manda a relevância (prazo no topo, ato interno no fim).

### A fronteira do acompanhamento não se ordena pela data (2026-08-19)

A trilha ordena pela data do **ato**; a assinatura é um instante de **detecção**. Dentro do mesmo dia
os dois eixos não se comparam, e o desempate por relevância resolvia a favor do ato. No **processo
155** a certidão de publicação do dia 19, lida às **20h** (de carona), aparecia **acima** do marco
assinado às **23h26** do mesmo dia — e a leitura inevitável é "o monitoramento pegou esta certidão",
quando ela já estava aqui antes de o usuário pagar. Creditar ao produto o que ele não entregou é a
pior mentira que esta tela pode contar, porque é a que vende.

O marco saiu de `marcos()` e virou `acompanhamento()`, inserido por `posicionarAcompanhamento()`
**depois** da ordenação:

- Descendo a lista, ele entra **antes do primeiro evento que já era conhecido** quando a assinatura
  foi feita — ou no fim do próprio dia, se todos os daquele dia chegaram depois.
- A comparação é contra `conhecido_em` (a `detectada_em` da movimentação/alteração), **não** contra
  `data`. Evento sem `conhecido_em` (petição, audiência, apensamento, marcos — a fonte não data a
  leitura) conta como **já conhecido**: na dúvida o produto não se credita.
- Como a busca só pula dias mais **antigos**, o marco nunca sai do dia que a data lhe dá — a coluna
  de datas continua monotônica. Foi por isso que a fronteira não virou splice livre na lista.
- Ato antigo que só chegou numa varredura posterior segue no lugar da data dele, **abaixo** do marco:
  quem o atribui ao monitoramento é a marca **Nova**, não a posição. Posição responde *quando
  aconteceu*; a marca responde *quando chegou*.

No mesmo dia da descoberta, o acompanhamento fica **acima** dela — descobrir vem antes de assinar.

### O cartão travado é uma FAIXA, e vai para o topo (2026-09-02)

🔴 **Relatado na tela**, no `1045383-47.2025.8.26.0506`: o "Assine para ver" aparecia na **8ª
posição**, com seis movimentações abertas acima dele. A leitura natural é "a trava não segurou
nada".

Ela tinha segurado. As seis abertas eram legítimas — `detectada_em` na descoberta, que o usuário
pagou — e todas as `CRITICO`/`RELEVANTE` fora de cobertura estavam dentro do cartão. O defeito era
de POSIÇÃO: o cartão era datado na mais recente das travadas (`14/08`) e ordenado junto com o
resto, como se fosse um ato de um dia só. Ele representava 48 atos entre `02/09/2025` e
`14/08/2026`.

Duas mudanças:

- **`posicionarTravado()`** insere o cartão no topo DEPOIS da ordenação — mesmo princípio de
  `posicionarAcompanhamento()`: quem não se posiciona pela data do ato não passa pelo `sort`.
- **`faixa_de`/`faixa_ate`** declaram o período coberto, e a blade escreve *"Entre 02/09/2025 e
  14/08/2026"*. Responde *"andou quando?"* sem entregar o que está à venda.

⚠️ **`faixa_*` e não `de`/`para`**: essas duas chaves já são do cartão de alteração cadastral
("de X para Y"), que a view renderiza como string com `Str::limit`. Um `Carbon` ali quebraria
aquela linha.

⚠️ Ruído fora de cobertura **continua aberto**, por design (`travadas()` exclui `TIER_RUIDO`):
travar ato interno faria a oferta prometer conteúdo que não interessa. É o que explica as poucas
"Certidão de Remessa" visíveis abaixo do cartão.

### Petição de `extras` também fica atrás da trava (2026-09-02)

🔴 As petições **nunca** passaram por cobertura. Era defensável enquanto `extras` só era escrito na
descoberta — o docblock ainda dizia que elas "vêm de graça na mesma chamada paga". **Deixou de ser
verdade com a fonte gratuita**: toda varredura reescreve `extras`, inclusive a de carona num
processo sem assinatura. Petição nova apareceria aberta ao lado de um cartão que trava a
movimentação equivalente.

`peticoesTravadas()` as recorta, `deExtras()` as rejeita e o cartão as conta.

⚠️ **O critério é a DATA do ato, não `detectada_em`** — `extras` é um retrato reescrito inteiro,
sem histórico por item. É deliberadamente conservador: petição anterior ao corte pode ter vindo na
descoberta (paga) e fica aberta; só a posterior entra na trava. Errar para o lado de mostrar o que
já foi pago é melhor que esconder o que o usuário comprou.

🔴 **A condição do cartão passou a olhar os TRÊS** (movimentação, alteração, petição). Com só as
movimentações, um processo cuja única novidade fosse petição teria as petições rejeitadas por
`deExtras()` e **nenhum cartão** para representá-las — sumiriam da tela em silêncio, que é pior que
mostrá-las de graça.

### "Nova" também é o que a assinatura destravou (2026-08-19)

`nova` era só "chegou depois da última visita" (`visto_em`). Em processo sem assinatura, porém, o
teor das movimentações posteriores à descoberta vive dentro do **cartão travado** — o usuário
**esteve** na tela e não leu nenhuma delas. Ao assinar, seis atos apareciam de uma vez, todos
cinzas, indistinguíveis do histórico que já estava ali: a volta que a compra pagou não mostrava o
que a compra entregou.

`revelacaoRecente()` liga a marca quando `visto_em < monitorado_desde`, e aí conta como nova toda
movimentação **travável** (tier ≠ `RUIDO`, posterior ao corte da descoberta) e toda alteração
cadastral no mesmo recorte. Ruído nunca travou, então nunca esteve escondido — marcá-lo seria
destaque falso.

Vale **uma volta**: `show()` carimba `visto_em` a cada render, e no próximo o destaque some, como
some qualquer "novo" depois de lido. O evento carrega `nova_por_assinatura`, que na blade vira só o
`title` da marca ("Estava bloqueada até você assinar o monitoramento") — segunda tarja na linha
disputaria atenção com o prazo.

`tituloDoTexto()` corta o teor no primeiro marcador (`Relação:`, `Teor do ato:`, `Data da
Publicação:`) para a linha ter título legível; o teor completo continua no `<details>`.

### 3. Tela

**Redesenho de 2026-10-26** ([README](README.md#ficha-redesenhada--26102026)): linha leve em vez de cartão por
evento (cartão tingido só para novo, marco e trava), teor longo aberto na própria linha com copiar e
abrir no tribunal, recorte dos primeiros 15 eventos atrás de "Mostrar mais" (a trava nunca recolhe;
um tipo escolhido mostra todos), chips com estado por `aria-pressed` (`.pf-chip`) e, no celular, a
trilha **antes** da ficha. O histórico abaixo descreve as rodadas anteriores.

**Layout (revisado 2026-08-01, 2ª rodada).** A tela estava em `max-w-4xl` (leitura de documento) e
deixava metade do monitor vazio. Passou para o container canônico do design system (`max-w-7xl`
na época, `w-full` desde 2026-08-16) em
**duas colunas**: trilha em `lg:col-span-2`, ficha lateral `lg:sticky` com verificação, "onde
tramita", partes e vínculo no cadastro. No mobile a ficha vem **primeiro** (`order-1`) — rolagem é
cara ali e ler vara/juiz antes da trilha é o comportamento natural.

Cabeçalho ganhou faixa de KPIs (valor, distribuição, última e próxima verificação) e a ação de
**assinar/parar o monitoramento**, que só existia na listagem — quem chegava pelo link do acervo
tinha de voltar para ligar.

Evento virou **card** em três colunas: data mono em coluna própria (varredura vertical), trilha com
o marcador, card branco sobre faixa `#f9fafb`. O segmento da trilha vive em **cada evento**, então a
linha se forma ao empilhar e some junto com o item filtrado — rail absoluto no container deixava
traço pendurado sob a lista filtrada.

⚠️ **O filtro NÃO é `sticky`**: o bloco pai tem `overflow-hidden` (é o que arredonda os cantos), e
`position: sticky` dentro de ancestral com overflow escondido não gruda em lugar nenhum.

⚠️ **Classe Tailwind nova exige `npm run build`.** As arbitrárias desta tela (`w-[64px]`,
`mt-[11px]`, `tracking-[0.2em]`, `lg:sticky`, `order-1`, `shadow-md`) **não existiam** no CSS
compilado e a trilha renderizava sem estilo nenhum — sem erro, sem 500, só feia. Conferir com grep
literal (`grep -cF 'w-\[64px\]' public/build/assets/app-*.css`); sem `-F` dá falso negativo.

### 3.1 Detalhes visuais

- Trilha vertical com marcador colorido por grupo, cabeçalho de mês (`pt-BR` à mão — `APP_LOCALE`
  é `en`), badge por tipo, faixa âmbar em movimentação ainda não notificada.
- Chips de filtro por grupo, com contagem. **Grupo com zero não vira chip** — contagem zero promete
  conteúdo inexistente. O filtro esconde também o cabeçalho de mês que ficou órfão.
- Filtro é `onclick` inline na blade (padrão do design system: nginx serve `.js` com 1h de cache,
  então listener novo em arquivo externo fica inerte para quem tem o bundle antigo).
- Cabeçalho do processo ganhou **Valor da ação**, **Distribuição** e o bloco **Partes** (os polos
  variam por classe processual — não dá para fixar "Autor × Réu" em colunas).

## Arquivos

| arquivo | papel |
|---|---|
| `database/migrations/2026_07_31_000003_create_processos_tables.php` | + `processo_alteracoes` |
| `app/Models/ProcessoAlteracao.php` | model, `ROTULOS`, formatação de valor |
| `app/Models/Processo.php` | relação `alteracoes()`, `monitorado_ate`, `foraDaCobertura()` |
| `app/Services/Consultas/Persistencia/PersistenciaProcessos.php` | `diffCadastral()` + `valorComparavel()` |
| `app/Models/ProcessoMovimentacao.php` | `foraDaCobertura()` + `scopeForaDaCobertura()` (gêmeo SQL) |
| `app/Services/Monitoramento/MonitorarProcessoService.php` | `desativar()` carimba `monitorado_ate` |
| `app/Services/Monitoramento/AcervoAgrupado.php` | 3ª forma da regra: `travados` por parte, em SQL cru |
| `app/Services/Monitoramento/LinhaDoTempoProcesso.php` | montagem e contagens |
| `app/Http/Controllers/Dashboard/ProcessosController.php` | `show()` injeta a trilha |
| `resources/views/autenticado/processos/show.blade.php` | tela + filtro inline |
| `resources/views/autenticado/processos/_evento-linha.blade.php` | um evento da trilha |
| `tests/Feature/Monitoramento/LinhaDoTempoTest.php` | 37 testes / 129 asserções |

`_movimentacao-item.blade.php` **continua vivo** — é usado pela listagem
(`_linha-processo.blade.php`) para mostrar a última movimentação.

## Verificação

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Monitoramento tests/Unit/Advocacia'
# 672 passed (4052 assertions)
```

Render com dado real de produção (processo 85, TJSP): 27 eventos — 5 prazos, 3 alterações de
classe, 17 petições, 2 marcos.

### O auto MIGRADO declara o corte, como o horizonte declara o de baixo (2026-11-06)

🔴 **Medido no TJAM `0635409-07.2017.8.04.0001`:** a trilha do e-SAJ tem 119 movimentações e termina
no próprio ato `31/10/2025 Processo transferido para o PROJUDI`, enquanto o DataJud do CNJ tem o mesmo
auto até **29/10/2026**, com 214 (une G1 e TR). Sem declaração, a tela mostrava um feito imóvel há doze
meses, e a leitura honesta dela é "nada aconteceu" — a afirmação que esta trilha existe para não
fazer. Ver [medição](../../provedores/tjam/smokes.md#2026-11-06-2ª-rodada--o-acervo-migrado-se-lê-e-se-acompanha-por-número-de-graça).

Quem decide é o PARSER: `ProcessoParser::migracao()` grava `extras.sistema_migrado = {sistema, data}`
**somente quando a transferência é o ato mais novo da trilha**. Havendo ato posterior, a origem seguiu
publicando e não há corte — declarar seria o defeito espelho do horizonte inventado.

`LinhaDoTempoProcesso::migracao()` desenha o marco `tipo: migracao`, `peso: -99` (PRIMEIRO do dia,
acima do próprio ato de transferência, porque dali para cima não há vista), badge **"Mudou de
sistema"**, na cor da trava. O texto diz que a trilha desta origem não cresce mais, que a ausência de
atos novos **não** é ausência de movimentação, e onde está o resto (sistema novo + DataJud por número).

⚠️ **Não reaproveita `janela_movimentacoes`**, pelo motivo já escrito em `ProcessoParser::ficha()`:
aquele campo liga o bloco que vende a CHAVE DO EPROC, e aqui não há chave que compre nada.
⚠️ **E não torna o DataJud fonte de monitoramento** — ela tem 2 a 4 semanas de atraso (o docblock de
`DataJudHistoricoFonte` explica), então alertar por ela avisaria o cliente depois do ato.

🔴 **O marco leva `trava: true`, e a revisão visual dos dois temas é quem achou o porquê**
(06/11/2026, render do partial real com o CSS real, claro/escuro × desktop/celular). Sem a marca o
cartão não tinha tratamento de fronteira nenhum, e duas coisas quebravam:

1. o texto tem ~400 caracteres e caía no `<details>` **"Ler o teor completo"** de `_evento-linha`
   — o que aquele partial proíbe por escrito para card de fronteira, porque esconde justamente a
   frase que explica o corte e promete um teor de ato que não existe. O `horizonte` escapava só
   porque o texto dele tem menos de 220 caracteres;
2. o `<li>` nascia sem `data-trava` e **sumia ao filtrar por "Prazos e decisões"**, devolvendo lista
   vazia num processo que apenas mudou de sistema.

⚠️ `trava` aqui é o TRATAMENTO de fronteira, não trava comercial: o botão de assinatura daquele
partial exige `numero_cnj` no evento, que este marco não carrega — conferido por teste. De quebra é
o que dá tarja cheia e cartão tingido por token (`--ui-tint-red-*`), e é isso que distingue o marco
do andamento vizinho no modo escuro, onde o ponto `#b91c1c` sozinho fica em 2,6:1 contra
`--ui-surface`. Contraste de texto medido e aprovado nos dois temas (`--ui-text` sobre
`--ui-surface`). Prints da conferência em `assets-privados/` (binário não entra em `docs/`).

Testes: `tests/Unit/Advocacia/EsajProcessosFonteTest.php` (declara quando a transferência é o topo;
não declara com ato posterior; não morde petição que só menciona o outro sistema) e
`tests/Feature/Monitoramento/LinhaDoTempoTest.php` (marco presente/ausente, `trava` marcada e
ausência de `numero_cnj`).

## Em aberto

- **A trilha de alterações nasce vazia.** Ela só se preenche a partir da PRÓXIMA varredura que
  encontrar diferença — não há histórico retroativo (a fonte nunca deu o valor antigo).
- Alerta por e-mail em alteração cadastral (mudança de vara/juiz hoje não notifica; só movimentação
  notifica). Decidir se `CRITICO` deve incluir troca de competência.
- Filtro por período (últimos 30/90 dias) quando a trilha de um processo antigo passar de ~100
  eventos. Hoje o corte é o `limite = 500` do service.
