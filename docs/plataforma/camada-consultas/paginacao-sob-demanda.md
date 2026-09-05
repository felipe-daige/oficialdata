---
status: concluido
atualizado: 2026-08-30
owner: OficialData
tags: [plataforma, camada-consultas, paginacao-sob-demanda]
---

# Paginação sob demanda — trazer a relação processual completa

> **Status:** implementado, no ar e **validado end-to-end com dinheiro real** (2026-07-29)
> **Origem:** follow-up da F1 em [`../../verticais/advocacia/expansao-endpoints-sp-brasil.md`](../../verticais/advocacia/expansao-endpoints-sp-brasil.md)
> **Fontes afetadas hoje:** `tjsp_primeiro_grau`, `tjsp_segundo_grau` e `sigef_parcelas`

## O problema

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
