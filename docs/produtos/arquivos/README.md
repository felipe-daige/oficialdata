---
status: concluido
atualizado: 2026-12-23
owner: Codex
tags: [produtos, arquivos]
---

# Meus Arquivos e gestão de armazenamento

## Documentos no Estúdio

- [x] 20/12/2026 — Uploads dispensam a busca de origem. O agrupamento por lote usa só os metadados de pedidos com PDF ou lotes e mantém a contagem física para a cota.

- [x] 22/12/2026 | A central vincula à consulta tanto o original (`comprovante_arquivo`) quanto a cópia com abertura e anexo (`comprovante_consulta_arquivo`). Os dois entram na ocupação. Excluir a cópia preserva o original para download e para a API.

Log de 20/12/2026 — Cabeçalho e cartões do painel lateral são ativados juntos na primeira abertura. Prévia, reabertura e envio conferidos com arquivos sintéticos.

- [x] 20/12/2026 — Títulos de comprovantes e titulares seguem o [padrão do Estúdio](../../plataforma/design-system/README.md#nomes-e-documentos-no-estúdio) também nos cartões abertos sob demanda.

Log 20/12/2026 — Conferidos **Certidão Federal**, o titular e o CNPJ na prévia. Uploads conservam o nome original e os downloads mantêm a referência do arquivo.

- [x] 20/12/2026 — A lista usa tamanho e data da varredura do disco. O Estúdio monta os cartões de cada painel na primeira abertura e conserva a prévia ao reabrir. Download e prévia localizam o arquivo diretamente.

Log de 20/12/2026 — Em cinco pares de requisições Laravel intercaladas após aquecimento, a mediana de `GET /app/arquivos?estudio=1` caiu de 5.584 ms para 392 ms. Ensaio isolado com 4.650 arquivos sintéticos, 580 resultados de consulta e 378 anexos na primeira página. Mesma página de 20 grupos, contagens e cota. Tempos do servidor de teste, sem rede nem navegador.

- [x] 20/12/2026 — **Enviar arquivos** abre o diálogo no topo de Documentos. O uso de armazenamento e **Gerenciar** ficam logo abaixo, antes dos filtros e da busca.

Log de 20/12/2026 — Conferidos abertura, envio desabilitado sem arquivo, seleção, fechamento e retorno do foco nos dois temas.

- [x] 20/12/2026 — Documentos usa o seletor de páginas compartilhado com Relatórios e Tarefas.

Log 20/12/2026 — Conferida a preservação de origem e busca ao mudar de página.

- [x] 20/12/2026 — A prévia de PDF exibe “Carregando PDF…” até o iframe sinalizar carga ou erro, com limite de 20 segundos. A animação respeita a preferência de movimento reduzido.

Log de 20/12/2026 — Chromium com PDF local e resposta pausada em 320, 390 e 1440 px, claro e escuro. Reabrir o painel durante ou após a carga preservou a mesma requisição.

- [x] 20/12/2026 — Cards de altura uniforme por largura de tela. Em consultas de um serviço, a lista mostra a marca da fonte e o painel distingue comprovante, página da origem e versão anterior sem repetir o serviço. Os arquivos conservam a chave da fonte e as ações individuais.

Log de 20/12/2026 — Teste local do TJMS/e-SAJ com três arquivos sintéticos, incluindo a página HTML. Conferência das marcas e da altura dos cards no Chromium.

- [x] 20/12/2026 — O painel lateral mostra o serviço e a marca do catálogo por comprovante, inclusive nos anexos dos relatórios. Sem logo, usa a sigla cadastrada ou o ícone de documento. A consulta por placa tem origem privada. Ao expandir o cartão, titular e CPF ou CNPJ aparecem quando disponíveis, seguidos de formato, tamanho, data de modificação e ações.

Log de 20/12/2026 — Conferência de logo, sigla e identificação do titular com comprovantes fictícios de duas fontes.

- [x] 20/12/2026 — O Estúdio agrupa comprovantes avulsos pelo lote da consulta após montar os relatórios. Cada consulta conta uma vez na lista e nos filtros. A cota continua contando os arquivos físicos. A busca por número, fonte, arquivo ou titular mantém o grupo completo. O painel lateral carrega cada prévia ao expandir o arquivo e mantém as ações por documento. A paginação preserva os filtros, aceita um número de página e limita links antigos à última página disponível.

Log de 20/12/2026 — Testes de agrupamento e paginação com dados sintéticos. Chromium em 320, 390, 768, 820, 1024 e 1440 px nos dois temas, incluindo abertura de comprovante, clique externo, envio e salto de página.

- [x] 20/12/2026 — Em `/app/arquivos?estudio=1`, a lista mostra origem, data, ação de download e quantidade de anexos nos relatórios. O acesso à gestão de espaço fica ao lado do consumo. Busca e filtros mantêm a consulta GET.

Log de 20/12/2026 — Revisão no Chromium com arquivos fictícios em celular e desktop nos dois temas, incluindo busca vazia, nomes longos e seleção de arquivo.

## Filtros automáticos — 14/11/2026

- [x] Busca de arquivo/cliente/documento ignora acentos e atualiza enquanto se digita; origem aplica imediatamente e Limpar reinicia filtros. GET, agrupamentos, paginação, upload, download, prévia e exclusão preservados.

Log 14/11/2026 — Regressões de arquivos/importações e busca com acento aprovadas; revisão desktop/celular claro/escuro com fixtures. [Contrato e evidências](../../plataforma/spa.md#filtros-automáticos-de-listagens--14112026).

## Dossiê Judicial administrativo — 02/11/2026

> 🔴 **Removido em 23/12/2026**: o Dossiê Judicial saiu da plataforma, e com ele o gate administrativo da central (`judiciaisRestritos`). O que segue é história.

- [x] PDF consolidado judicial restrito ao ator administrador, inclusive nas rotas diretas de download/prévia/exclusão. Agrupamento judicial oculto para equipe comum mesmo com dono admin. Arquivos restritos permanecem na quota; arquivos comuns e comprovantes originais conservam as regras existentes.

Log: 02/11/2026 — Gate administrativo estendido à central; regressões de arquivos, quota e relatórios aprovadas (57 testes/366 asserções), Pint e oito cenários Chromium em 1440/390 px, claro/escuro. [Evidências e limites da revisão](../relatorios/README.md#continuação-administrativa-e-entrega-segura--02112026). Banco/disco isolados e HTTP bloqueado; nenhum arquivo de cliente alterado.

> **Status:** concluído (2026-07-13)
> **Owner:** Codex
> **Backlog:** [`../../backlog.md`](../../backlog.md)

## Documentos neste diretório

> Índice gerado em 2026-08-15 — estes arquivos existiam sem estar linkados de lugar nenhum.
> Título e status vêm do próprio arquivo.

| Status | Doc | Assunto |
|---|---|---|
| `congelado` | [`aba-importados.md`](aba-importados.md) | Histórico da antiga aba fiscal |
| `concluido` | [`preview-comprovantes.md`](preview-comprovantes.md) | Preview de arquivos + rótulos descritivos de comprovantes |

## Contexto

O OficialData passou a arquivar localmente os comprovantes temporários retornados pelos
provedores. A conta também precisa de uma área própria para enviar, localizar e baixar
documentos e acompanhar o uso do espaço incluído no plano e nos pacotes adicionais.

## Estado atual / Arquitetura

- Disco privado canônico: `local` (`storage/app/private`).
- Anexos individuais de [Mensagens](../colaboracao.md) usam `arquivos/{user_id}/mensagens-privadas/`: contam na quota, mas ficam fora de toda listagem/download/exclusão da central compartilhada. Download só pelo chat autorizado.
- Arquivos enviados pelo usuário: `arquivos/{user_id}/{ano}/{mes}/{ULID}/{nome}`.
- Comprovantes gerados pelo sistema: `comprovantes/{user_id}/{ano}/{mes}/{rotulo}__{ULID}.{ext}` ou nome legado sem rótulo.
- O serviço `worker` roda como `www-data`, igual ao `app`, para que a primeira gravação do mês
  não crie diretórios root-only e transforme downloads de comprovantes em 404.
- A listagem é derivada do filesystem privado, sem tabela de metadados e sem migration nova.
- A quota base vem da capability `armazenamento_mb` do plano de assinatura. O config
  `arquivos.php` mantém fallback por código para planos já persistidos sem essa capability.
- O identificador exposto nas rotas é a codificação opaca do path; toda operação revalida que
  o path pertence ao prefixo do usuário autenticado.

A [retirada da área fiscal](../../plataforma/schema.md#área-fiscal-apagada-em-10122026)
encerrou a listagem e a contagem de importações virtuais de EFD/XML. Um XML enviado
manualmente continua contando como upload.

## Fluxos

### Listagem e medição

`GET /app/arquivos` varre apenas os dois prefixos permitidos da conta, calcula total em bytes,
quebra por origem e apresenta pesquisa, filtro e paginação. O Flysystem já traz tamanho e
data em `listContents`. A central clássica detecta o MIME só nas linhas visíveis sem
documento do titular. O Estúdio usa a extensão e dispensa essa leitura.

`origensPorPath` projeta os campos de comprovante, versões anteriores e páginas da origem
do JSONB dos lotes da conta. Os vínculos de certidão complementam os caminhos sem origem.
O Estúdio reaproveita as leituras de conta, plano e cota durante a renderização do menu.
A lista é recalculada a cada requisição, inclusive após upload e exclusão.

### Upload

`POST /app/arquivos` aceita até 10 documentos por envio e 50 MB por arquivo nos formatos
fiscais/administrativos liberados. Dentro de lock por usuário, o backend recalcula o uso e
recusa o lote inteiro se ele ultrapassar a quota; falha parcial remove os arquivos já gravados.

### Download e exclusão

- `localizar` valida a raiz, o acesso do ator e o caminho canônico do arquivo. A leitura direta
  recupera a fonte para manter a entrega de cartório sem os dados do requerente.
- A central permite excluir uploads e comprovantes. O PDF consolidado de um relatório
  fica sem ação de exclusão na lista.
- `ArquivoUsuarioService::marcarExcluido()` registra data e ator da exclusão do comprovante
  vigente em `resultado_dados[fonte]` e limpa os ponteiros de `certidao_pedidos` e `certidoes`.
  Se for uma versão anterior, retira o caminho do histórico.
- A lápide é escrita **antes** do `delete()`. Invertido, uma falha de banco deixaria o arquivo
  apagado com a origem ainda apontando para ele — link morto sem explicação.
- `ResultadoDetalhePresenter::comLapide()` zera `comprovante_url` no card. Sem isso
  `comprovanteUrl()` cairia de volta na URL da origem e ressuscitaria, no card, o arquivo que o
  cliente acabou de apagar — apontando para uma URL assinada que morre em 7 dias.
- No Estúdio, cada arquivo excluível tem uma confirmação expansível no próprio cartão.
- A central clássica confirma a exclusão em um modal (`x-confirmar-exclusao-arquivo`, peça
  única para desktop e mobile). O nativo falhava em três pontos: o botão afirmativo dizia "OK" (o
  verbo "excluir" nunca era lido), o texto pedia "baixe uma cópia antes" sem dar como baixar, e um
  clique separava o cliente de um documento irrecuperável.
- **O que o modal mostra muda com o que está em jogo.** `origensPorPath()` marca `entrega` por
  fonte (`ComprovanteArquivador::ehDocumentoEntrega`). Comprovante: tarja cinza, texto diz que
  reconsultar refaz — e cobra. Entrega: tarja vermelha, botão "Baixar uma cópia agora" DENTRO do
  modal, e o botão destrutivo fica **travado** até o cliente baixar ou marcar "já tenho uma cópia"
  (o download tica a caixa sozinho). A trava só aparece quando há URL de download — sem ela seria
  bloqueio sem saída.
- O gatilho continua sendo `<button type="submit">` num `<form>` real: sem JS o clique submete
  direto, como o `confirm()` desligado já fazia. O modal é degrau, não dependência. A confirmação
  usa `form.submit()`, que **não** dispara handlers de submit — é o que impede o laço.
- **O motivo da trava é TEXTO, não `title`.** Tooltip não existe em toque: no celular o botão
  ficava apagado sem explicação, que é a receita para o cliente concluir que a tela quebrou.
- **Teclado:** o foco abre em "Manter arquivo" (em diálogo destrutivo o padrão tem de ser "não fiz
  nada"), o Tab fica preso dentro do modal, Esc fecha e o foco volta para o gatilho.
- **Duplo clique trava.** Excluir é POST não idempotente: o segundo envio, com o arquivo já
  apagado, voltava em "não foi possível excluir" para uma exclusão que funcionou.
- ⚠️ **Tamanho de fonte fora da escala vai em `style`.** `text-[11.5px]` foi usado na primeira
  versão, não existia no bundle compilado e falhou em silêncio: o parágrafo caiu nos 16px do body,
  maior que o próprio título. `text-[9px]/[10px]/[11px]` já existem; valor novo exigiria
  `npm run build`.

## Gaps / Plano de fases

- [x] Fase 1: documentar arquitetura, origens e política de quota.
- [x] Fase 2: implementar serviço, rotas e isolamento por usuário.
- [x] Fase 3: entregar view responsiva, filtros, upload, download e exclusão.
- [x] Fase 4: integrar quota aos planos/admin e cobrir com testes.
- [x] Fase 5: compilar Blade/assets, validar rotas e fechar documentação.
- [x] Pacotes de espaço adicional para o titular em `POST /app/arquivos/espaco`.
- [ ] Futuro: mover medição para índice persistido/event-driven quando o volume tornar a varredura
  do filesystem insuficiente.

## Testes

- Isolamento entre usuários na listagem e no download.
- Upload múltiplo, validação de extensão e bloqueio por quota.
- Download e exclusão de upload.
- Exclusão com lápide e preservação dos demais comprovantes.
- `ArquivosUsuarioTest` e `EstudioPaineisTest` verificam o limite de leituras de MIME,
  os dados da listagem, os caminhos privados e a prévia sem varredura dos demais arquivos.
- Renderização full-page e parcial AJAX para navegação SPA.
- Persistência da capability de armazenamento no painel de planos.
- Preservação do ponteiro entre passadas (`ComprovanteArquivadorTest`): comprovante **e** páginas de
  origem da passada anterior viram "versão anterior"; a página que a passada nova reaproveitou não
  se repete no histórico.
- Bloco de certidão que vai para o banco leva o ponteiro, não só a URL da central
  (`CertidaoOrfaBlocoTest`), e o arquivo aparece na central ligado ao lote.
- Reparo dos ponteiros legados (`ComprovantesReligarPonteirosTest`), inclusive a recusa de adotar
  arquivo fora da janela do lote e o ensaio que não grava.

## Decisões já tomadas

- **2026-10-07 — relatório é um item só.** `AgrupadorRelatorios` junta o PDF do relatório e os comprovantes
  dos lotes dele (via `RelatorioNoHistorico`); filtro e busca olham dentro do grupo; `resumo()` e a cota
  seguem na lista plana. O PDF do relatório não se exclui por aqui.
- **2026-07-13 — filesystem como fonte do MVP.** Evita migration e já incorpora os comprovantes
  criados antes da tela, sem backfill.
- **2026-07-13 — cota da antiga área fiscal, desativada em dezembro de 2026.** Uploads e comprovantes usam o tamanho
  no filesystem; EFD usa o tamanho decodificado do blob preservado e XML o tamanho original
  registrado. Certificados não entram no produto de armazenamento do MVP.
- ~~**2026-07-13 — comprovante não é deletável na central.**~~ **REVERTIDA em 2026-08-22.** Quem
  paga pelo espaço é o cliente: uma matrícula digitalizada de 47 MB comia 19% da cota do plano
  Free e ele não tinha o que fazer. A trilha fiscal (motivo original) passou a ser preservada pela
  LÁPIDE, e a referência quebrada (o outro motivo) pelo mesmo mecanismo — o ponteiro é limpo em
  todas as origens no ato da exclusão.
- **2026-08-22 — teto de bytes é por FONTE, não global.** 10 MB para comprovante, 64 MB para
  documento de entrega (`ComprovanteArquivador::tamanhoMaximoDe()`). Nasceu de um bug em produção:
  o teto único de 10 MB recusou uma matrícula de 47.585.908 bytes (lote 355), o card caiu na URL
  da InfoSimples — que expira em 7 dias — e o cliente quase perdeu um documento de R$ 44,00 de
  emolumento. O download passou a ser stream para arquivo temporário (`Http::sink`), nunca string:
  `body()` + `Storage::put()` mantinham 47 MB DUAS vezes contra `memory_limit=256M`.
- **2026-08-22 — o aviso de cota vai ANTES de vender, e AVISA em vez de bloquear.** Fica no cartão
  de preço da etapa 3 de `/app/consultas`, a partir de 80% de uso (mesmo corte da barra de
  `/app/arquivos`), com atalho para liberar espaço e para contratar mais. Bloquear a compra estava
  fora de questão: o dinheiro é do cliente, o pacote extra existe para isto, e recusar a gravação
  depois empurraria o documento para a URL da origem, que morre em 7 dias. Com a conta cheia o
  texto diz exatamente isso — *"a consulta roda e o documento é guardado assim mesmo"*.
  Fonte do número: `ArquivoUsuarioService::usoAproximado()`, cacheado 5 min porque varrer o disco
  não pertence ao caminho crítico de quem só quer executar a consulta; o cache é esquecido no
  upload e na exclusão, senão apagar arquivo para calar o aviso deixaria o aviso lá.
- **2026-08-22 — cota é limite de PLANO; documento é COMPRA.** Entrega paga grava sempre, mesmo
  estourando a cota — limite de plano não destrói o que o cliente comprou. Recusar por espaço
  significaria empurrá-lo para a URL da origem, que morre em 7 dias, e no celular salvar 47 MB de
  uma aba nativa é o caminho menos confiável que existe. Cota barra o que ainda NÃO aconteceu.
- **2026-07-13 — defaults iniciais por plano.** Free 250 MB, Essencial 2 GB, Profissional 10 GB,
  Escritório 50 GB e Enterprise 200 GB; todos continuam editáveis pelo admin.

## Decisões em aberto

- Preço, unidade e renovação dos pacotes de espaço adicional.
- Se o adicional pertence ao usuário, à assinatura ou futuramente à organização multiusuário.
- Política de retenção/arquivamento frio quando a conta fica acima da quota após downgrade.
- Nada pendente desta frente.

## Log de progresso

- 2026-10-07 — Relatório R1 agrupado num item (PDF + comprovantes em retrátil), sem mudar cota nem disco.
- 2026-10-05 — Anexos individuais separados da central; quota inclui arquivos privados e testes comprovam bloqueio inclusive pelo identificador direto.

- 2026-07-13 — spec criada; arquitetura filesystem-first e defaults comerciais iniciais definidos.
- 2026-07-13 — `/app/arquivos` entregue com upload múltiplo, busca/filtro/paginação, download,
  exclusão de uploads, comprovantes protegidos, quota por plano e integração à sidebar/paleta.
- 2026-07-13 — limites publicados nas telas de planos e editáveis no admin; 22 testes focados
  verdes (117 asserções), Blade cache e build Vite validados.
- 2026-08-22 — aviso de armazenamento na etapa 3 de `/app/consultas` (avisa, não bloqueia).
- 2026-08-22 — exclusão de comprovante liberada com lápide; teto de bytes por fonte + download em
  stream; matrícula de 47 MB do lote 355 resgatada em produção via
  `consultas:arquivar-comprovantes`, que passou a varrer as 3 fontes de cartório e a sincronizar
  `certidao_pedidos` / `certidoes`. `ArquivosUsuarioTest` 16/16 e `ComprovanteArquivadorTest`
  19/19 verdes.
- 2026-08-22 — **referência de origem em todo arquivo gerado pelo sistema**: a coluna Origem passou
  a citar de onde o arquivo veio (`Consulta #351 · CND Federal`, `Clearance · NF-e final 123456`,
  `Importação EFD #519`) e o link virou deep-link POR FONTE
  (`/app/consulta/lote/{id}?fonte={chave}`) — a tela do lote abre o card daquela fonte e rola até
  ele. Uma consulta entrega um arquivo por fonte e todos apontavam para o topo do mesmo mosaico.
  Fallback novo: comprovante cujo ponteiro só existe em `certidao_pedidos`/`certidoes` (janela entre
  arquivar o PDF e atualizar o card) agora tem origem. Comprovante órfão — consulta apagada — passa
  a dizer "Origem não localizada" em vez de ficar mudo. `tests/Feature/Arquivos` 24/24 verdes.
- 2026-08-22 — **arquivo substituído não vira mais órfão.** Auditoria dos 210 arquivos sem origem da
  conta 1: 204 são de consultas apagadas pelo wipe de 2026-08-20 (dado, não bug) e 6 são vazamento
  real de ponteiro. Quando um fluxo troca `comprovante_arquivo` por um arquivo melhor — sintético →
  relatório oficial do ONR (8 s de diferença no lote 353), recibo do portal do RI → matrícula de
  46 MB (lote 355), retry que re-arquiva a mesma fonte, ficha JUCESP emitida por NIRE — o arquivo
  anterior continuava no disco sem ponteiro nenhum. `ComprovanteArquivador::preservarComprovanteAnterior()`
  passou a acumular o ponteiro velho em `resultado_dados[fonte].comprovantes_anteriores`, aplicado
  em `PersistenciaCnpj::gravar()`, `CertidaoPedidoService::atualizarResultadoLote()`,
  `ImprimirComprovantePesquisaPreviaJob` e `EmitirFichaJucespJob`. A central mostra esses arquivos
  como `… (versão anterior)` apontando para a mesma fonte, e a exclusão os remove do histórico.
  Nada é apagado automaticamente: arquivo de consulta paga não some sozinho.
- 2026-08-22 — 🔴 **`excluir()` apagava a PASTA DO MÊS inteira.** `Storage::deleteDirectory(dirname($path))`
  é recursivo, e comprovante mora em `comprovantes/{user}/{ano}/{mes}/` — pasta compartilhada por
  dezenas de arquivos. Apagar um comprovante levava todos os vizinhos do mesmo mês. Descoberto ao
  varrer os órfãos da conta 1: a primeira exclusão zerou os 208 arquivos da pasta, inclusive os 4
  que tinham origem viva. Corrigido por `limparDiretorioVazio()` (só remove diretório sem arquivo e
  sem subdiretório) + teste de regressão `excluir um comprovante NÃO leva os vizinhos do mesmo mês`.
  Upload nunca sofreu: cada um tem diretório ULID próprio. Recuperação: matrícula de 45,4 MB
  rebaixada da URL do provedor (ainda viva), os dois PDFs de Pesquisa Prévia reimpressos do ONR pelo
  `pesquisa_slug` (sem emolumento novo) e o sintético de participação societária regerado do bloco.
- 2026-08-23 — 🔴 **O CSS do próprio órgão entregava o comprovante EM BRANCO.** Lote 357, fonte
  `cadastro_pf`: o Comprovante de Situação Cadastral no CPF traz um `<link>` para o tema
  institucional do portal da Receita (`www.receita.fazenda.gov.br/tema/`, 9 arquivos e ~200 KB de
  CSS de site Plone). O dompdf aplicou CSS de PORTAL a um documento que não é página de portal e
  produziu um A4 totalmente branco de 1.247 bytes — arquivado, contado na cota, exibido no card e
  em Meus Arquivos com a mesma cara de um comprovante válido. O cliente pagou a consulta e ficou
  com uma folha vazia; a resposta da fonte estava correta (nome, nascimento, REGULAR, código de
  controle), só não sobreviveu à renderização.

  **O gate é o RESULTADO, não uma lista de órgãos** — não dá para saber de antemão qual `<link>` de
  qual portal apaga a página. `ComprovanteArquivador::pdfTemConteudo()` conta os operadores de
  desenho (`Tj`/`TJ`/`Do`) nos content streams, descomprimindo FlateDecode com zlib nativo (nada de
  dependência nova, que em prod só entra no rebuild da imagem): 0 operadores no branco, 35 no bom.
  Zero ⇒ refaz em dois degraus — primeiro sem as folhas de OUTRO host (preserva a do próprio
  comprovante, que dá arial e centralização), depois sem folha externa nenhuma. Stream ilegível
  (JPEG via DCTDecode, p.ex.) conta como conteúdo: o fallback só dispara com prova de página vazia,
  nunca por palpite. Varredura dos 63 PDFs arquivados: **2 em branco**, ambos `cadastro_pf` — o do
  lote 357, re-arquivado da URL do provedor (ainda viva, sem consulta nova) com o branco preservado
  em `comprovantes_anteriores`, e um do usuário 533 que é **órfão** (nenhum registro aponta para
  ele, então não há URL de origem para reemitir). 5 testes novos em `ComprovanteArquivadorTest`.
- 2026-09-03 — `worker` passou a executar como `www-data`, alinhado ao `app`: diretórios mensais e
  comprovantes novos deixam de nascer ilegíveis para a rota de download (404). O ajuste é de
  runtime no Compose; a alternativa de ampliar permissões globais do disco local não foi adotada.
- 2026-09-09 — 🔴 **O arquivo estava lá; o PONTEIRO é que sumia.** Apuração de "não está salvando os
  PDFs das consultas": a escrita e a leitura batiam 1:1 (860 arquivos no disco, 441 ponteiros, zero
  apontando para arquivo inexistente, toda conta viva listando 100% do que tem). O defeito real era
  outro — **240 comprovantes apareciam na central sem dizer de que consulta vieram**, 229 deles de
  setembro. Três causas, todas fechadas:
  1. `preservarComprovanteAnterior()` preservava só o `comprovante_arquivo`. Uma passada que refaz a
     fonte re-arquiva o JOGO INTEIRO e substitui `origem_paginas` em bloco — as páginas de origem da
     passada anterior ficavam no disco sem ponteiro nenhum. Agora entram no mesmo histórico.
  2. `ResultadoDetalhePresenter::blocoDoRegistro()` é o único bloco do presenter que vai PARA O
     BANCO (`certidoes:vincular-orfaos` o grava em `resultado_dados`) e não levava
     `comprovante_arquivo` — o card nascia fora da convenção, e o mapa de origem da central só
     achava o arquivo pelo fallback da tabela `certidoes`, sem ligá-lo ao lote. Eram 5 blocos
     `certidao_tjsp_*` (lotes 457/458).
  3. Um bloco com o ponteiro na chave errada (`path`/`arquivado_em` em vez de
     `comprovante_arquivo`/`comprovante_arquivado_em`): res#1453, lote 569 — a tela caía na URL da
     InfoSimples, que expira em ~7 dias, com o PDF nosso parado no disco.

  Reparo do que já estava no banco: `php artisan comprovantes:religar-ponteiros [--user=] [--aplicar]`
  (ensaio por padrão, idempotente, não apaga nada). Aplicado: 1 + 5 + 17 ponteiros. **A janela de
  tempo é o que separa reparo de chute** — rótulo igual não basta, porque todo smoke de linha de
  comando re-arquiva o mesmo par (fonte, alvo): só religa arquivo gravado ENTRE o início do lote e o
  último arquivo que aquele bloco endereça. Sem essa trava o comando adotaria 32 arquivos de smoke
  como "passada anterior" de consultas que nunca os produziram. Rótulo ambíguo fica como está.

  Resultado: **nenhuma conta de cliente tem comprovante sem origem** (sobraram 221 na conta admin —
  resíduo de smoke, sem consulta por trás — e 1 caso ambíguo). Limpeza no mesmo passo: 64 arquivos
  (9,1 MB) sem dono nenhum e sem uma referência viva no banco — 38 de contas apagadas no wipe
  (users 4/5/533) e 26 PDFs de smoke sob `comprovantes/0` sem registro de quarentena. Backup em
  `storage/app/private/_lixeira/comprovantes-sem-dono-20260909.tar.gz` (pode ser apagado). Os 25
  anexos de quarentena legítimos (19 em aberto) ficaram intactos — `comprovantes/0` é o sistema, por
  desenho, e não é Meus Arquivos de ninguém.

## Retenção dos PDFs de relatórios — 11/10/2026

A política de [Relatórios](../relatorios/README.md) remove somente o PDF consolidado gerado em `arquivos/{user_id}/`. Originais em `comprovantes/`, recibos, registros financeiros e uploads manuais não entram na rotina. Gratuito: 6 meses desde adoção/entrega; assinatura paga ativa: sem prazo fixo, com uso contado na quota; downgrade/cancelamento: pelo menos 90 dias desde a primeira observação no Gratuito. Não apaga arquivos para ajustar excesso de quota. A composição do pedido preserva intenção e lápide; o histórico explica PDF expirado e não oferece download morto. Varredura diária às 03:30; simulação sem flags é somente leitura. `--registrar` atualiza prazos; `--excluir-vencidos` efetiva exclusão validada. Nenhum arquivo real excluído na ativação.

Log: 11/10/2026 — vinculada retenção restrita aos PDFs consolidados de relatórios; originais e demais arquivos preservados, avisos claro/escuro desktop/mobile validados.
