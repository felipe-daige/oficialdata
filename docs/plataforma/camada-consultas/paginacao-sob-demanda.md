---
status: concluido
atualizado: 2026-11-01
owner: OficialData
tags: [plataforma, camada-consultas, paginacao-sob-demanda]
---

# Paginação sob demanda — trazer a relação processual completa

> **Status:** implementado, no ar e **validado end-to-end com dinheiro real** (2026-07-29)
> **Origem:** follow-up da F1 em [`../../verticais/advocacia/expansao-endpoints-sp-brasil.md`](../../verticais/advocacia/expansao-endpoints-sp-brasil.md)
> **Fontes afetadas hoje (conferido no código em 2026-09-23):** TJSP InfoSimples (1º/2º grau),
> e-SAJ direto (TJSP, TJAC, TJAL, TJAM, TJCE, TJMS — 25/página), TJGO Projudi (15/página), TJPR
> Projudi (20/página) e `sigef_parcelas`. **Não paginam** — a origem devolve a relação inteira numa
> passada, até o teto dela (`FonteTetoDeRelacao`): eproc (o limite ali é de FICHAS abertas,
> `max_fichas`) e PJe consulta pública. Toda fonte processual herda `FontePaginada` de
> `EsajProcessosFonteBase`; quem decide se há oferta é o provider declarar `pagina_atual`/`paginas`.

## O problema

### Proteção da contratação — 01/11/2026

`ExpansaoPaginasService::iniciar()` relê o resultado de origem com `lockForUpdate` dentro da
transação antes de orçar, conferir expansão em andamento e debitar. A verificação antes da
transação permitia que dois pedidos simultâneos passassem pela mesma ausência de expansão.
Agora pedidos sobre o mesmo resultado são serializados; o segundo observa o lote já iniciado.
O serviço também abandona a instância antiga recebida do controller, para não vender páginas
que uma atualização persistida já encerrou. Não há nova tabela, migration ou chamada externa.

Regressão em `BuscaComExpansaoTest`: repetição durante execução não debita/enfileira outra vez;
estado persistido sem páginas vence a instância antiga. O teste é sequencial; a garantia de
concorrência depende da trava transacional de linha do PostgreSQL, não de um bloqueio de botão.

O e-SAJ devolve 25 processos por página. A consulta padrão traz a página 1 e informa quantas
existem — no smoke, uma operadora tinha **40 páginas** (~1.000 processos). Quem precisa da relação
inteira hoje não tem como pedir.

## A restrição que dita o desenho

**O número de páginas só existe DEPOIS da primeira chamada.** Logo:

- não dá para vender "relação completa" no formulário de consulta: o preço seria um palpite;
- não dá para buscar tudo automaticamente: seriam até 40 chamadas pagas que ninguém autorizou.

O fluxo, então, é obrigatoriamente em duas etapas: consulta normal → o resultado revela `N` →
oferta com **preço exato** → aceite explícito → busca do restante.

## Modelo comercial

| Item | Valor | Racional |
|---|---|---|
| Consulta (página 1) | R$ 1,00 | preço de fonte já vigente |
| Página adicional | **R$ 0,50** | custo real InfoSimples é R$ 0,20/página; é a mesma chamada repetida, não trabalho novo |
| Teto de segurança | 40 páginas por expansão | ~R$ 19,50 e ~60 s de fila; acima disso exige nova ação |

**O usuário escolhe a quantidade** (2026-07-29). O card traz um campo numérico com o preço se
atualizando ao lado — pedir 3 páginas custa R$ 1,50, não os R$ 17,00 do total. O valor sugerido é
tudo o que cabe no teto; o teto deixou de ser "o que você leva" e virou "o máximo por vez".

**O número da tela é pedido, não autoridade.** `ExpansaoPaginasService::orcamento()` recalcula
sempre: reduz ao que de fato falta, aplica o teto e trata `0`/negativo/lixo como 1. Nenhum valor
de preço vem do cliente.

Decidido por Felipe em 2026-07-29, junto com o gatilho: **botão no resultado**, não campo no
formulário — é o único ponto do fluxo em que `N` já é conhecido e o preço mostrado é exato.

## Fluxo

```
resultado com tem_mais_paginas
  → presenter confirma que a fonte implementa FontePaginada
  → card mostra "Carregar N páginas — R$ X,XX"
  → POST /app/consulta/resultado/{resultado}/paginas  { fonte }
      → ExpansaoPaginasService::iniciar
          valida (fonte pagina? há restantes? já existe expansão em curso?)
          debita saldo do valor EXATO
          cria ConsultaLote (modo `expansao_paginas`, aponta pro resultado de origem)
          despacha ExpandirPaginasJob
  → ExpandirPaginasJob (chunk de 8 páginas por execução, re-despacha o resto)
      throttle 1 req/s → provider → Fonte::normalizar(pagina)
      merge no resultado ORIGINAL sob lock (dedup por número do processo)
      falha de página → estorno proporcional (R$ 0,50 por página não entregue)
  → lote fecha; o card recarrega com a relação completa
```

## Decisões

- **Chunk de 8 páginas por job.** `queue.connections.database.retry_after` é 90 s; um job que
  passe disso é **re-executado**, o que significaria pagar de novo pela mesma página. 8 páginas a
  ~1,5 s ficam com folga larga.
- **Idempotência por página.** O bloco guarda `paginas_coletadas`; página já coletada é pulada
  antes de qualquer chamada externa. Re-execução do job não gasta dinheiro.
- **Merge sob `lockForUpdate`** no `consulta_resultados` de origem: chunks concorrentes não
  sobrescrevem a relação um do outro. Dedup por número do processo.
- **`total_registros` continua honesto** durante a expansão: cresce conforme as páginas entram, e
  `tem_mais_paginas` só vira falso quando a última chega.
- **Comprovante das páginas extras não é arquivado.** O `.html` da página 1 já evidencia a
  consulta; 39 arquivos a mais poluiriam Meus Arquivos e consomem quota. Os registros ficam
  persistidos e exportáveis. Reavaliar se algum cliente pedir evidência página a página.
- **Estorno é por página, não por lote.** Página que falhou (600/615 etc.) devolve R$ 0,50; o que
  foi entregue permanece cobrado.
- **`tem_mais_paginas` não autoriza a compra sozinho.** A oferta só existe quando a implementação
  da fonte também cumpre `FontePaginada`. Cada fonte declara coleção, identidade de deduplicação,
  itens por página e eventual teto próprio. O SIGEF permite `pagina`, mas sua documentação limita
  a automação às cinco primeiras páginas por instabilidade; o orçamento oferece apenas 2–5 e nunca
  cobra 6 em diante.

### 2026-09-23 — a página comprada chega ao ACERVO e à tela da busca

Achado no lote 729 (TJGO, Banco do Brasil, 1.946 páginas): a tela `/app/processos/busca/{lote}`
mostrava 15 processos e escondia a continuação num aviso de rodapé que mandava para OUTRA tela. E
mesmo comprando, o cliente não veria nada ali — três defeitos encadeados:

1. 🔴 **`ExpandirPaginasJob` não gravava no acervo** — só mesclava no card da consulta. `/app/processos`
   e a tela da busca leem `processos`. Agora cada página passa por `PersistenciaProcessos::gravar`,
   ligada ao `participante_id`/`cliente_id` do resultado de origem (vale para TODA fonte paginada).
2. **A tela da busca lia só a janela do lote original** (`ultima_vez_visto_em` entre criação e
   `processado_em`). Soma agora as janelas de cada expansão do lote
   (`ExpansaoPaginasService::janelasDeExpansao`) — varredura posterior continua fora.
3. **Oferta no topo da própria tela**, com o total de páginas do tribunal. A montagem da oferta
   virou `ExpansaoPaginasService::oferta()`, fonte única da tela da busca e do grupo por cliente
   (`AcervoAgrupado`).

E `advocacia.paginacao.paginas_por_execucao_por_fonte`: teto de páginas por execução do job POR
FONTE. TJGO = 5: cada página abre ficha + magistrado de 15 processos (~45 s com as fichas em faixas
paralelas; eram ~2 min em fila) e o worker mata em 600 s. Testes: `BuscaComExpansaoTest`, `ExpandirPaginasJobTest`.

### 2026-09-23 — o card da CONSULTA não oferecia páginas para ~22 tribunais, e anunciava preço errado

Lote 739 (TJGO, Estado de Goiás, 7.989 páginas): o detalhe da consulta mostrava "15 processos" sem
botão algum. Dois defeitos no `ResultadoDetalhePresenter`:

1. 🔴 **O `match` de `blocos()` lista À MÃO as pesquisas processuais** que vão para
   `blocoConsultaPublica()` (onde mora a oferta). TJGO, TJMG, TJRJ, TJRS, TJSC, TJPR (Projudi e
   SCMPP), TJMS, TJDFT, TRF6 e os 2º graus e-SAJ de AC/AL/AM/CE caíam no `default` —
   `blocoCertidao()`: selo **"Irregular"** de certidão numa relação de processos e **sem oferta de
   páginas**. Agora o `default` desvia para `blocoConsultaPublica()` toda fonte que
   `ehPesquisaProcessual()` reconhece (lê o grupo da fonte — tribunal novo nasce certo).
2. 🔴 **O card tinha montagem própria da oferta, com o preço FIXO** `preco_pagina_adicional`
   (R$ 1,00/página): "20 páginas — R$ 20,00" no card, R$ 0,00 na tela da busca e no débito (o
   serviço cobra o preço da fonte no plano). `ofertaPaginas()` agora devolve
   `ExpansaoPaginasService::oferta()` — as três telas mostram o número que `iniciar()` debita.
   `ExpansaoPaginasBotaoTest` exigia o fixo e foi corrigido para exigir o preço cobrado.

Teste: `tests/Feature/Consultas/PesquisaProcessualNaoViraCertidaoTest.php`.

### 2026-09-23 — limites: 50 por compra, 200 por consulta, fila própria, exceção por acordo

Decisão do Felipe, a partir do lote 739 (Estado de Goiás, 7.989 páginas no TJGO ≈ 65 h a ~30 s/página):

1. **Por compra: 50 páginas** (`advocacia.paginacao.max_paginas`, era 20). Exposição máxima de um
   clique vai a R$ 50,00 nas fontes a R$ 1,00/página; o modal mostra o total antes do débito.
2. **Por consulta: 200 páginas** (`teto_paginas_por_consulta`, `ExpansaoPaginasService::tetoPaginas`),
   somando todas as compras. Acima dele a oferta explica até onde a tela vai; no teto, vira aviso
   "A relação continua no tribunal" com **Falar com o suporte** — `/app/suporte` já preenchido
   (`assunto`/`texto` na querystring, lote e total de páginas no pedido). Limite da ORIGEM (SIGEF)
   continua com o texto próprio: não há a quem pedir.
3. **Fila `expansao`**, a última na prioridade dos workers (`--queue=rpa,telegram,default,expansao`
   no `docker-compose.yml`): compra de páginas nunca atrasa consulta de outro cliente. O job anda
   em fatias; entre uma e outra, as filas de cima passam.
4. **Exceção por conta** no acordo personalizado: `beneficios.teto_paginas` (admin → ficha do
   usuário → Benefícios e limites → "Páginas por consulta"). Vazio herda 200; número vira o teto da
   conta; **0 = sem teto**.

Testes: `ExpansaoPaginasServiceTest` (teto), `AcordoTetoPaginasTest`, `AcordoComercialTest`,
`PesquisaProcessualNaoViraCertidaoTest` (aviso no card), `ExpandirPaginasJobTest` (fila),
`SupportControllerTest` (pedido pré-preenchido).

## Testes

- Unidade: orçamento (páginas restantes × preço, teto, fonte que não pagina, nada restante).
- Feature: endpoint (auth, saldo insuficiente, expansão duplicada, fonte inválida).
- Job: merge com dedup, idempotência de página já coletada, estorno proporcional.

## Mapa de código

| Caminho | Papel |
|---|---|
| `app/Services/Consultas/Contracts/FontePaginada.php` | interface ortogonal; só quem a implementa é expansível |
| `app/Services/Consultas/ExpansaoPaginasService.php` | orçamento, débito, criação do lote, trava de expansão duplicada |
| `app/Jobs/ExpandirPaginasJob.php` | busca em blocos, merge sob lock, estorno por página, fechamento |
| `app/Http/Controllers/Dashboard/ConsultaPaginasController.php` | `GET` orçamento (grátis) e `POST` aceite |
| `app/Services/Consultas/ResultadoDetalhePresenter.php` | impede que fonte apenas truncada seja anunciada como expansível |
| `resources/views/autenticado/consulta/partials/_expansao-paginas-oferta.blade.php` | seletor responsivo, conta e ação no card |
| `resources/views/autenticado/consulta/partials/_expansao-paginas.blade.php` | confirmação da cobrança |
| `config/advocacia.php` → `paginacao` | preço/página, teto, páginas por execução |

## Validação em produção (2026-07-29)

Feita com dinheiro real na conta do Felipe (user 1), custo total **R$ 3,50**:

| Passo | Resultado |
|---|---|
| Consulta TJSP 1º grau da Telefônica (lote **272**, R$ 1,00) | `200`, 25 processos, **página 1 de 40** |
| Card renderizado | botão "Trazer as 39 páginas restantes — R$ 19,50" |
| Teto baixado a 5 para baratear o teste | oferta virou 5 páginas por **R$ 2,50** |
| Expansão (lote **273**, R$ 2,50) | páginas 2–6 buscadas, **0 falhas** |
| Merge no resultado 1032 | **140 processos, 140 únicos** (dedup sem perda), `paginas_coletadas [1..6]` |
| Mensagem final | "Constam pelo menos 140 processo(s); 6 de 40 página(s) consultada(s)" |
| Saldo | 857,20 → 853,70 (exatamente 1,00 + 2,50) |

Teto devolvido a 40 ao fim: a oferta do card voltou a mostrar 34 páginas por R$ 17,00. O que **não**
foi exercitado: o clique no botão pela UI (a expansão foi disparada pelo mesmo serviço que o
controller chama) e o caminho de estorno com falha real da origem — este só tem cobertura de teste.

## Log

- 2026-08-30 — **SIGEF paginável com teto da origem:** a página pública oficial confirmou o
  parâmetro `pagina`, 10 parcelas por página no payload medido e limite operacional de cinco
  páginas. A oferta voltou apenas para 2–5; `ExpandirPaginasJob` passou a delegar merge e dedup à
  fonte (`codigo_parcela` no SIGEF, número CNJ no TJSP). O seletor ganhou hierarquia legível,
  plurais corretos, controles de toque e ação navy.
- 2026-08-30 — **guard de capacidade na apresentação:** `tem_mais_paginas` deixou de ser suficiente
  para montar a oferta; o presenter exige `FontePaginada` e usa o contrato da fonte no resumo e no
  modal. Isto eliminou o vazamento do texto específico do TJSP (“25 processos por página”) no
  SIGEF antes de o contrato oficial ser confirmado.
- 2026-07-29 — **quantidade escolhida pelo usuário**: campo numérico + preço ao vivo no card,
  `paginas` no orçamento e no aceite, clamp server-side. 505 testes verdes. Achado do teste: sem
  `Queue::fake()`, a fila `sync` roda o job dentro da request, a chamada externa falha e o
  **estorno devolve tudo** — o que validou o caminho de estorno numa request real, de graça.
- 2026-07-29 — validado em produção (lotes 272 e 273, R$ 3,50). O comando temporário usado para
  disparar a consulta pelo CLI foi removido; `tinker --execute`/arquivo **não executa** script
  multi-linha em modo não-interativo — para operação assim, comando artisan temporário é o caminho.
- 2026-07-29 — implementado e no ar: 10 testes (orçamento/teto/idempotência/estorno/re-despacho +
  botão e endpoints), suíte do vertical verde (502). `route:cache` obrigatório no deploy — o card
  chama `route('app.consulta.paginas.expandir')` e rota stale derruba a área logada inteira.
  **Gotcha reencontrado:** `@php(...)` inline não existe no Laravel 12 e quebrou a view com
  ParseError; a forma válida é `@php ... @endphp`.
- 2026-07-29 — spec criada; preço (R$ 0,50/página) e gatilho (botão no resultado) decididos por
  Felipe.
- 2026-09-23 — expansão grava no acervo; tela da busca soma as janelas das expansões e oferece a compra no topo; teto por fonte (TJGO 5/execução).
- 2026-09-23 — TJGO: página N>1 reaproveita a sessão da busca (sem captcha, ~30 s/página); detalhe em docs/provedores/tjgo/projudi.md.
- 2026-09-23 — card da consulta: pesquisas processuais fora da lista manual deixam de virar certidão (ganham a oferta); preço da oferta no card = preço cobrado.
- 2026-09-23 — 50 páginas por compra, teto de 200 por consulta com aviso + suporte, fila `expansao`, exceção `beneficios.teto_paginas` no acordo.
- 2026-09-23 — TJPR Projudi: provider entregava `total`/`tem_mais_paginas` em vez de `total_encontrado`/`paginas`/`pagina_atual`, e a relação saía cortada na página 1 sem oferta. Corrigido; 20 por página.
- 2026-09-24 — TJPR: página N>1 reaproveita a sessão da busca (POST do `#navigator`, sem captcha, ~5 s/página); detalhe em docs/provedores/tjpr/scmpp.md.
