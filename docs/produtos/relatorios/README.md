---
status: em-andamento
atualizado: 2026-12-30
owner: Felipe
tags: [produtos, relatorios, dossie, due-diligence, comercial]
---

- [x] 25/12/2026 · [Posso arrendar?](arrendar.md) e [A garantia rural está limpa?](garantia-rural.md) ganham motor, API e PDF, com acesso por conta fechado por padrão.
- [x] 25/12/2026 · [Posso comprar esta terra?](terra-comprar.md) ganha motor, API e PDF. A tela segue no PR da Ficha.
- [x] 23/12/2026 | [Fila do parceiro](../../plataforma/api/relatorios.md#fila-e-requisições-por-conta) nas etapas e nas retomadas dos pedidos da API. A tela mantém a fila padrão.

## Relatórios no Estúdio

- [x] 30/12/2026 | A tela de Relatórios do Estúdio, com o Conhecer, abre para quem abre o Estúdio (admin e perfil Estúdio), não só admin. O Crédito Completo e o fiador seguem só para admin.

- [x] 30/12/2026 | Crédito Completo opcional para administradores no Conhecer Empresa, Conhecer Pessoa, Completo, Inquilino e Compra de Imóvel (vendedores informados). A opção começa desligada e o adicional avulso é discriminado antes de confirmar. O pedido guarda o rateio das fontes novas e devolve a parcela de quem falhar. O PDF consolida dívidas, separa protestos e informa o retorno e o score de cada base.

- [x] 29/12/2026 | Com `relatorios.conhecer.liberado_para` aberto para a conta, a página mostra Conhecer Empresa, Conhecer Pessoa, Encontrar Bens e Conhecer Imóvel, as situações, o que vem em breve e um exemplo da resposta. O pedido do Conhecer é uma gaveta de três etapas (Escolher, Conferir, Justificar) em `public/js/estudio-conhecer.js`. O orçamento devolve `fontes` e `credito` (disponível e motivo) e o pedido devolve `resultado_url` e `ja_aberto`. Com o portão em `ninguem`, padrão, a página não muda.

Log 29/12/2026 | Relatórios no padrão do Estúdio: selo único e data Hoje ou Ontem em Meus Pedidos, no Conhecer e na Checagem, ícones de `iconeEstudio`, escala de letras e cantos, esqueleto ao abrir o resultado e logos sob demanda. Vermelho só em Restrição Encontrada.

Log 29/12/2026 | Página e gaveta do Conhecer conferidas nos dois temas, em desktop e celular. Orçamento e pedido passam a contar limites separados.

Log 29/12/2026 | O pedido do Conhecer exige `preco_confirmado`: se o total final for outro, responde 422 com o preço novo e não cobra. `ja_aberto` vem sempre que o documento já tem pedido aberto, com pergunta, estado e crédito dele. O orçamento do Conhecer devolve só o que a gaveta mostra.

- [x] 24/12/2026 | A prévia de carregamento lista os cinco tipos de Relatórios. O teste compara a sequência de ofertas com o Blade. O Dossiê do Caso abre na investigação.

- [x] 22/12/2026 | A etapa de confirmação de Relatório, Compra de Imóvel e anexo do sócio usa o [rodapé de preço](../../plataforma/design-system/README.md#rodapé-de-preço-do-estúdio). A entrada autorizada por `?estudio=1` mostra o total no botão e o saldo projetado na faixa. Ao mudar a cobertura, a ação anterior perde a validade.

- [x] 22/12/2026 | **Pagar e gerar relatório** confirma a pessoa na [ponte do Estúdio](../investigacao/README.md#pessoa-e-registro-da-consulta) antes de enviar o pedido. A ponte recebe o documento e, se a escolha veio de Adicionar Alvo, o identificador da ficha. A busca e o orçamento continuam sem cobrança.

- [x] 21/12/2026 — **Adicionar Alvo** no formulário do administrador titular que entra pelo Estúdio com `?estudio=1`. O acesso comum mantém a inclusão no próprio campo.

**Usar no Relatório** envia a pessoa ou empresa pelo mesmo caminho das sugestões do acervo. A busca por nome permite informar o documento sem iniciar uma busca paga. Só o cadastro confirmado grava uma nova ficha e a confirmação mantém Desfazer durante o prazo autorizado. Em **Compra de imóvel**, a gaveta usa a matrícula digitada e devolve número, ofício, município e UF. Uma troca invalida o orçamento anterior. A contratação depende do botão **Gerar Relatório** no Estúdio.

Log 22/12/2026 | O formulário mantém o fluxo externo e bloqueia o envio no Estúdio se a confirmação da pessoa falhar.

Log 21/12/2026 — [Adicionar Alvo](../investigacao/README.md#adicionar-alvo) testado nos modos claro e escuro, com CPF, CNPJ numérico e alfanumérico, matrícula e acesso fora do Estúdio. As rotas de pagamento e execução ficaram bloqueadas no teste.

- [x] R1 e R4 consultam protestos de cartório apenas pela nacional com datas. Se ela estiver indisponível, o relatório indica a lacuna.

Log 21/12/2026 — [CENPROT-SP](../../provedores/cenprot/README.md) retirada da composição e da saúde. Pedidos antigos conservam os dados originais.

Log 20/12/2026 — Retirada definitiva da [consulta nacional sem data](../../provedores/sollos/README.md).

- [x] 20/12/2026 — A página de pedidos lê os campos visíveis, inclusive retenção, tipo de anexo e entrega parcial. Achados, composição integral e certidões detalhadas ficam para a abertura do pedido.

Log de 20/12/2026 — A listagem paginada compartilha o resumo com o detalhe e dispensa a leitura de certidões por pedido.

- [x] 20/12/2026 — O nome do titular e o tipo do relatório seguem o [padrão do Estúdio](../../plataforma/design-system/README.md#nomes-e-documentos-no-estúdio) nas ofertas, nos filtros e em **Meus Pedidos**.

Log 20/12/2026 — Conferidos o rótulo **Tipo de Relatório**, o nome exibido e a preservação dos valores do filtro e do pedido.

- [x] 20/12/2026 — Ao localizar um CPF pelo nome, o formulário e o aprofundamento de sócios mostram o [selo da cota aplicável](../../plataforma/design-system/README.md#selo-de-cota-por-fonte). Essa consulta tem orçamento próprio, separado da emissão do relatório.

- [x] 20/12/2026 — O Estúdio abre com a escolha do relatório, respeitando as liberações da conta. A escolha explícita do tipo tem prioridade sobre o rascunho. A confirmação e a cobrança continuam no fluxo de pedidos.

Log 20/12/2026 — Filtros e paginação apontam para `#pedidos`. A vitrine e o pedido compartilham o cálculo do desconto do plano.

- [x] 20/12/2026 — **Pedidos** no topo do Estúdio mostra a contagem e leva a `#pedidos` sem cobrir o título da lista.

Log 20/12/2026 — Conferido o salto aos pedidos nos dois temas, em desktop e celular.

- [x] 20/12/2026 — `/app/relatorios/historico?estudio=1` mantém a consulta da conta e os filtros do histórico. Novo relatório e Acompanhar abrem o fluxo de pedidos. O download depende do endereço liberado pelo serviço.

Log 20/12/2026 — Testes de isolamento, restrição do piloto e paginação com filtros.

## Busca automática no histórico — 14/11/2026

- [x] Nome informado/identificado ignora acentos; CPF/CNPJ aceita máscara. Busca, tipo, situação e datas atualizam automaticamente; gates, fuso das datas, paginação e abertura de pedidos preservados.

Log 14/11/2026 — Testes do histórico e revisão nos dois temas em desktop/celular aprovados. [Contrato e evidências](../../plataforma/spa.md#filtros-automáticos-de-listagens--14112026).

## Dossiê judicial sem taxa e com a cota — 11/11/2026

Com `advocacia.busca_processual.preco_unico` ligada, as três classes do dossiê deixam de cobrar
serviço de montagem (R$ 9,90 / 19,90 / 29,90): o pedido custa o mesmo que as mesmas fontes no
catálogo (`precificar()` + `aplicarFranquia()`), reserva a cota no débito
(`composicao.judicial.franquia_ids`) e a devolve com a fonte sem entrega ou com o estorno total.
Desligada, vale a regra anterior. Spec: [preço único](../monitoramento-processos/preco-unico-busca-processual.md).

Log 11/11/2026 — `DossieJudicialTest` + `RelatorioJudicialTelaTest` 40/40 com os casos de preço único.

## Mapa do dossiê diz o que é PF e o que é PJ — 05/11/2026

- [x] Abas **Ambos · PF · PJ** acima do mapa do configurador. Em "Ambos" o mapa pinta a união das
  duas naturezas, uma entrada por chave, guardando quem ela atende; a prévia de fontes marca "CPF e
  CNPJ", "só CPF" ou "só CNPJ". A legenda e o resumo passam a nomear a natureza exibida.
- [x] Documento completo **trava a aba** na natureza certa (11 dígitos CPF, 14 CNPJ) e apaga as
  outras duas; apagar ou encurtar o documento destrava. Documento vazio ou incompleto deixou de cair
  em **PJ em silêncio** — era o que `relatorio-judicial.js` fazia desde 02/11 (`length === 11 ? 'PF'
  : 'PJ'`), pintando cobertura de CNPJ sem dizer. A aba escolhida sobrevive a F5/Back junto do
  rascunho, no `history.state`, sem `localStorage`.
- [x] A aba é leitura do mapa, não escopo: orçamento, preço e compra continuam saindo do documento
  digitado, e o mapa do resultado (pedido contratado) não ganhou abas, porque o pedido já tem
  natureza. Nenhuma mudança de backend, rota, fonte ou gate.

Diferença que isso torna visível, medida em 05/11/2026 na produção (owner 1): 16 UFs com alguma
fonte, **AM só PJ**, **MT com certidão só PF**, DF com certidão só PJ e BA sem processual para PF.
PF 85 fontes (20 processuais + 65 certidões) em 15 UFs; PJ 85 (33 + 52) em 16.

Log: 05/11/2026 — Três arquivos (`_judicial-configurador.blade.php`, `public/js/relatorio-judicial.js`,
`public/css/relatorio-judicial.css`), sem PHP de produção. Pest: 8 testes/66 asserções em
`RelatorioJudicialTelaTest` (inclui as abas no HTML) e 32/232 com o `DossieJudicialTest` junto; Pint
aprovado no arquivo de teste alterado. Chromium com Blade real e transporte simulado em 1440/390 px,
claro/escuro: união igual a PF ∪ PJ, troca de aba, trava e destrava pelo documento, legenda e nota,
sem erro de JS e sem overflow. Evidências em `assets-privados/dossie-judicial-20261105/`; celular
emulado, sem aparelho físico. Nenhuma consulta, emissão paga ou alteração de pedidos e PDFs.
Corrigida de passagem uma asserção **anterior e alheia** em `tests/Frontend/dossie-judicial.test.mjs`:
ela esperava SP sair do mapa ao desmarcar só a esfera estadual, mas desde a entrada das certidões
regionais de 02/11 SP também é coberto pelo TRF3 (federal) — agora desmarca as duas.

## Auditoria completa das fontes do dossiê — 02/11/2026

Varri o catálogo contra o dossiê, chave por chave, para PF e PJ. Resultado: **uma** fonte vendível
estava invisível, e o resto do que está fora está fora **de propósito, com motivo escrito**.

- [x] `mp_sp_inquerito_civil` entrou em **SP**. A avulsa a vende para PF e PJ e o dossiê não a
  enxergava. Não é certidão de tribunal, é a relação de inquéritos civis do MP estadual — então
  entrou com **limite próprio**: `relatorios.limites_dossie_por_chave` é consultado ANTES do limite
  por UF, porque o texto genérico ("Certidão do tribunal estadual, modelo e prazo próprios") seria
  falso nela. Teste novo trava isso e afirma primeiro que a chave está vendível, para não passar por
  ausência no catálogo.
- Fora de propósito, conferido: `certidao_obito` (registro civil), `certidao_florestal_mg`
  (ambiental), `certidao_tcu` (controle externo) — nenhuma é de tribunal.
- Fora com motivo no ledger da varredura (`config/varredura_judicial.php`, bloco `pendencias`), não
  por esquecimento: `tjto_sproc_historico` (busca **nominal**, exige nome e numeração antiga),
  `tjba_carteira_cnpj` e `tjba_carteira_falencias_cnpj` (descoberta **derivada de certidão**, entram
  como complemento e nunca como negativa que interrompe busca), `tjsp_eproc_distribuicao` (índice de
  distribuição por nome, não por documento).
- Fora porque **não têm prova por pessoa** no ledger medido: os 2º graus de MG, RJ, AC, TRF4 e
  TRF6, o 1º grau do TJMS para PJ, e as fontes do TJBA para PF. O dossiê promete descoberta por
  documento; fonte sem positivo medido entraria prometendo o que não entrega. Esta é a fila da
  frente de cobertura, não defeito de fiação.

Estado medido hoje: **85 fontes para PF** (20 processuais + 65 certidões) e **85 para PJ** (33 + 52).
14 UFs com varredura PF, 16 com PJ, 9 UFs com certidão. **12 UFs sem nada em PF** (AM AP ES MA PA PB
PE PI RN RO RR TO) e 11 em PJ (as mesmas menos AM). Sete fontes nacionais sem UF (CJF cível/criminal/
eleitoral, MPF, MPT, STJ, CNDT).

Log: 02/11/2026 — 344 testes/1.759 asserções em `tests/Feature/Relatorios` antes da mudança e 24/166
no arquivo do dossiê depois dela; Pint em três arquivos. Config publicada em app, scheduler e quatro
workers, com `queue:restart`. Sem nova origem, robô, gate ou consulta paga.

## Certidões disponíveis que o dossiê não enxergava — 02/11/2026

- [x] O dossiê passou a oferecer as certidões judiciais que o catálogo já vende e que não entravam
  por falta de UF declarada: **42 chaves** em 8 UFs mais 6 regionais federais. Entram pelo bloco
  próprio `relatorios.certidoes_dossie` e `relatorios.certidoes_dossie_regionais` — nunca em
  `tj.*.certidoes`, que é a composição dos CINCO relatórios (`ComposicaoEssencial` lê a mesma
  chave): mexer lá mudaria escopo e preço de R1, R3 e R4 sem pedido. Inclui as seis do SEC em MT,
  2º grau e MPSP em SP, oito do TJRS, seis do TJBA, TJMS, TJRJ, TJDFT e a criminal PJ de 2º grau do
  TJGO. A UF é declarada à mão; não é derivada do nome da chave.
- [x] Certidão federal por região (TRF3 → SP e MS, TRF6 → MG) entra uma vez, com as UFs da região e
  esfera `federal`: pinta o mapa nos estados certos e é cobrada uma só vez, não por estado.
- [x] Escopo próprio ganhou CJF criminal e eleitoral, MPF e MPT (este na esfera trabalhista, emitido
  pela PRT da UF escolhida). Continuam sem pintar os 27 estados.
- [x] **A natureza do mapa deixou de decidir tipo de pessoa — quem decide é o catálogo.** O filtro
  `criminal` só PF / `falencia` só PJ escondia certidão que a avulsa vende: medidas em 02/11/2026,
  7 criminais de CNPJ (SP, MS, AL, DF, RJ, MG, BA) e 5 falências de CPF (SP, AL, RS, RJ, BA).
  `chavesDisponiveis($pessoa)` já era o gate real.
- [x] Fora de propósito, embora disponíveis: `certidao_florestal_mg` (ambiental), `certidao_obito`
  (registro civil) e `certidao_tcu` (controle externo). Não são certidão de tribunal.

Log: 02/11/2026 — Fiação de catálogo, sem nova origem, robô, gate ou consulta paga. **354 testes/1.881
asserções** aprovados em `tests/Feature/Relatorios`, `VarreduraJudicialTest`,
`ComposicaoVarreduraJudicialTest` e `ElegibilidadeVarreduraJudicialTest`, provando que os cinco
relatórios não mudaram de composição; 4 testes novos cobrem UF declarada, natureza × tipo de pessoa,
regional cobrada uma vez e exclusão do que não é judicial. Pint aprovado em três arquivos. A suíte
`tests/Unit/Advocacia` completa não roda hoje por quebra alheia e pré-existente
(`ExpandirPaginasJobTest.php:64` tem assinatura antiga de `ProviderResolver::resolver()`, que ganhou
`$contextoTecnico`) — reproduzida sem o meu diff e não corrigida aqui. Sem revisão visual: a mudança
é de composição, não de tela. Duas frentes **não** foram liberadas e por quê: `trf1_pje_processos`
está fora por saúde automática desde 01/11 e a consulta pública do TRF1 virou SPA Angular, com
`listView.seam` em 404 nos dois graus ([medição](../../provedores/trf1/README.md#consulta-pública-virou-spa-listviewseam-responde-404--02112026));
as certidões do TJTO seguem suspensas à mão desde 20/10 porque o emissor passou a exigir login
gov.br, e só voltam depois de uma emissão real conferida.

## Continuação administrativa e entrega segura — 02/11/2026

- [x] O gate judicial também protege o PDF consolidado em Meus Arquivos (listagem, download, prévia e exclusão), o agrupamento de arquivos e a linha no histórico de Consultas. Confere o ator real, inclusive membro com papel administrativo em conta de dono admin; bytes restritos continuam contando na quota. Comprovantes originais conservam seu contrato de acesso existente.
- [x] Arquivamento verifica o retorno do disco antes de concluir ou estornar fontes. A gravação do PDF fica sob a mesma trava da conclusão; montagem tardia não sobrescreve entrega já pronta nem reabre pedido encerrado.

Log: 02/11/2026 — Continuação a partir das três modalidades existentes, mantendo acesso somente admin. Três regressões reproduzidas antes da correção; validação final: **57 testes/366 asserções** e Pint em cinco arquivos. Banco exclusivo, HTTP bloqueado e disco de teste. Chromium com Blade real: admin/equipe em 1440/390 px, claro/escuro, alternância de tema, arquivo comum preservado e grupo judicial oculto para equipe; oito cenários sem erros JS/overflow. Revisão visual da peça isolada; casca da fixture conserva sobreposição preexistente da sidebar no desktop e rótulos comprimidos no resumo mobile. Evidências em `assets-privados/dossie-judicial-continuacao-20261102/`. Celular emulado. Sem nova consulta paga ou alteração de pedidos/PDFs de clientes; esta rodada não homologa execução paga nas origens.

## Dossiê Judicial com três modalidades e mapa — 02/11/2026

> 🔴 **Removido em 23/12/2026** com o redesenho dos PDFs ([Dossiê do Caso](../../plataforma/pdf.md#dossiê-do-caso)): tela, rotas, job, serviços, PDF e testes do Dossiê Judicial saíram. Os pedidos `judicial_*` antigos continuam em `relatorio_pedidos`, sem tela própria. O que segue é história.

- [x] Um configurador administrativo em `/app/relatorios/judicial`: **Certidões R$ 9,90**, **Varredura processual R$ 19,90** e **Dossiê aprofundado R$ 29,90**, valores do serviço **mais as fontes aplicáveis**. Autoridade dos valores e escopos: `DossieJudicial::CLASSES`. A opção aprofundada reúne certidões e descoberta independentes, com detalhamento já disponível no acervo; não promete consulta nova por CNJ, páginas adicionais ou monitoramento.
- [x] Seleção das 27 UFs pelo SVG canônico `_mapa-ufs`, teclado e botões equivalentes; filtros Estadual, Federal, Trabalhista e Tribunais superiores. Cor representa alguma fonte estadual/regional candidata ao documento/modalidade/esfera; contorno representa a seleção. Fonte de escopo próprio fica separada e não pinta os 27 estados. “Selecionar todas” seleciona UFs, sem prometer cobertura nacional integral. Certidão CJF conserva as regiões efetivamente emitidas; CNDT é BNDT, não carteira processual trabalhista.
- [x] Processos restritos à composição comprovada de `ComposicaoVarreduraJudicial`. Certidões usam a composição já existente de relatórios por UF e as três fontes de escopo próprio, sempre cruzadas com catálogo da conta/pessoa e `AplicabilidadeMatriz` em `OFERTA`, sem HTTP. Campos de identidade PF são opcionais no formulário; ausência de requisito exclui a fonte do orçamento e mostra o motivo. Não libera fontes ou pessoas por inferência de `pronta()`.
- [x] Cotação de 15 minutos, presa a conta/ator, com serviço/fontes/total, escopo e lacunas. Confirmação exige aceite e revalida cobertura/preço antes do débito. Pedido idempotente pelo token e lock no usuário; replay encontra o pedido mesmo após expirar a cotação. Fontes regionais e de escopo próprio são cobradas uma vez por chave, sem multiplicar por UF. Condições de preço vêm do catálogo; esta compra não usa cota de consultas avulsas nem franquia dos cinco relatórios anteriores.
- [x] Pedido persistido em `relatorio_pedidos`, tipos `judicial_certidoes`, `judicial_varredura` e `judicial_aprofundado`, usando colunas existentes, sem migration. `GerarDossieJudicialJob` abre lotes por etapa/UF no motor compartilhado a R$ 0: o pedido é o único débito. As duas etapas são independentes; emissão/retorno ainda ativo impede montar o PDF. Fonte sem entrega devolve seu preço uma vez; serviço de montagem fica cobrado com PDF entregue. Falha terminal da montagem devolve o saldo restante uma vez.
- [x] Resultado com mapa do escopo contratado, links aos lotes e PDF consolidado; mapa também no PDF. CNJs únicos conservam ocorrências por origem, instância/polo/situação informados, respostas parciais, datas de origem separadas do registro no sistema e limites. Dados atuais do acervo são datados na emissão. Originais disponíveis são anexados pelo contrato de `AnexosPdf`; sem Poppler, a limitação é explícita. Retenção segue o serviço existente. PDF pronto não é reemitido por replay.
- [x] Histórico geral retoma pedido judicial no configurador. Atores comuns continuam com card “Em breve”; orçamento, compra, status, leitura/download/preview gerais e histórico judicial verificam o ator administrador. O endpoint geral não aceita contratar esses tipos. Rascunho/orçamento e pedido sobrevivem a F5/Back na entrada de histórico, presos à conta/ator, sem dados pessoais em `localStorage`; restauração não refaz orçamento nem compra.

Artefatos: `DossieJudicial`, `PedidoDossieJudicial`, `MontarDossieJudicial`, `GerarDossieJudicialJob`, `RelatorioJudicialController`, `_judicial-configurador.blade.php`, `reports/judicial/dossie.blade.php` e `public/js/relatorio-judicial.js`. Contratos e provas das origens continuam no [índice institucional](../../provedores/tribunais/estados.md); este empacotamento não é nova homologação.

Log: 02/11/2026 — Três modalidades, preço discriminado, mapa de seleção/cobertura, compra, fila, histórico e PDF implementados. **64 testes/416 asserções** aprovados, incluindo regressões dos cinco relatórios, preços e histórico anteriores. Cobrem CPF/CNPJ, filtros, preço, dados faltantes, mudança de orçamento, aceite/saldo, replay, isolamento, gates, etapas independentes, emissão pendente, CNJ/ocorrências e estornos. Pint aprovado nos arquivos próprios. Chromium com Blade real e transporte simulado: 24 combinações modalidade × pessoa × tamanho/tema, mapa por clique/teclado, filtros, F5/Back sem recompra, resultado e “Em breve”; contraste do download conferido em repouso/hover/foco. Amostras de 2/2/3 páginas revisadas por raster, sem corte de texto nos limites. Amostras e evidências em `assets-privados/dossie-judicial-20261102/`; somente dados fictícios, banco isolado/rollback e HTTP bloqueado. Celular emulado, sem aparelho físico. Rotas administrativas publicadas; campo existente `tipo` varchar(20) conferido por leitura, sem DDL. Nenhuma consulta, emissão paga, alteração de gates de fonte ou PDF de cliente.

## Relatório Judicial administrativo — entrada inicial de 02/11/2026

Registro histórico da primeira entrada, substituída pelo configurador acima. O fluxo atual cria pedido de relatório com as três modalidades; o preset avulso anterior permanece disponível em Processos.

- [x] Card “Judicial” em `/app/relatorios`, com orçamento conforme as fontes. Administrador da plataforma abre `/app/relatorios/judicial`; demais usuários veem “Em breve” e botão desabilitado. Rota e controller verificam o ator real, inclusive em conta cujo dono é administrador; papel administrativo da equipe não libera este acesso.
- [x] Página com estrutura do PDF, etapas, cobertura atual por CPF/CNPJ e limites de leitura. Fontes vêm de `ComposicaoVarreduraJudicial`, por documento e conta, com os mesmos gates e provas do preset; contagens são dinâmicas, não representam número de tribunais ou cobertura nacional. Abertura da página não consulta provedores nem cobra saldo.
- [x] “Preparar relatório” usa o formulário e orçamento processuais existentes, com seleção restrita à cobertura comprovada e confirmação antes de contratar. Após contratar, acompanha em `/app/processos/busca/{lote}` e baixa o PDF consolidado pelo fluxo existente. Esta entrada não cria outro tipo de `RelatorioPedido` nem outro histórico: a busca fica no histórico processual. Os cinco relatórios atuais conservam seus próprios gates; consultas processuais avulsas continuam com a regra existente.
- [x] Prévia estrutural sem achados fictícios, distinção entre processo/condenação e valor da causa/dívida, respostas parciais e acervos não cobertos. Certidões, páginas extras, aprofundamento e monitoramento permanecem opcionais, com contratação própria; certidão negativa não interrompe a descoberta.

Artefatos: `RelatorioJudicialController`, views `autenticado/relatorios/{_judicial-card,judicial}.blade.php` e `public/css/relatorio-judicial.css`; inicialização SPA reutiliza `initProcessosPage`. Contrato de cobertura, orçamento, execução e PDF em [Consulta CNPJ](../consulta-cnpj/README.md#publicação-cpf-e-conferência-da-entrega--02112026).

Log: 02/11/2026 — Entrada administrativa implementada; oito testes de acesso/renderização (58 asserções) e regressão processual/PDF aprovados: 37 testes/207 asserções. Pint aprovado nos três arquivos PHP novos. Chromium com Blade real e transporte simulado em 1440/390 px, claro/escuro: card administrativo, “Em breve”, cobertura, seleção por CPF/CNPJ, orçamento, reabertura, histórico SPA, contraste do selo e alternância de tema. Evidências em `assets-privados/relatorio-judicial-20261102/`; fixture usa banco isolado, rollback e nenhuma chamada externa. Contagens da fixture não são o runtime de produção; celular emulado, sem aparelho físico. Reutiliza o PDF existente, sem alterar ou reemitir documentos de clientes. Captura de viewport usada para revisão desktop: a captura longa do Chromium distorce a largura herdada da sidebar fixa.

## Histórico SPA e transição — 18/10/2026

- [x] Entrada/acompanhamento em `public/js/relatorios.js`, com dados iniciais em ilha JSON e inicializador na raiz. Compra de imóvel usa `public/js/relatorio-imovel.js`, inicializado antes de restaurar o estado: retorno conserva matrícula, vendedores e orçamento sem recotar.
- [x] Entrada visual curta por opacidade (160 ms), histórico instantâneo e movimento reduzido preservado. Regressão de F5/Back e três origens em 1440/390 claro/escuro: cinco formatos, campos/UFs, eventos únicos, pedido sem recompra e resposta atrasada isolada. Nenhuma pesquisa ou compra real.

Log 18/10/2026 — Corrigida dependência de scripts inline no histórico, inclusive o formulário de imóvel; [validação transversal, evidências e limites](../../plataforma/spa.md#áreas-de-uso-frequente--18102026).

## Entrada simplificada — 15/10/2026

- [x] Uma chamada “Qual relatório você precisa?”, histórico secundário e cinco opções com finalidade/preço/ação. No celular, cards com altura pelo conteúdo e “Ver o que inclui” ao lado da escolha; escopo completo permanece no modal. Etapas em faixa discreta, exibindo só o passo atual no celular. Após escolher, busca ampliada com lupa e identificação do relatório; foco de teclado no desktop, sem abrir teclado automaticamente no celular. Entrada por matrícula e busca se posicionam abaixo da topbar, inclusive com aviso de cadastro.

Log: 15/10/2026 — Blade/layout real e transporte simulado revisados no Chromium em 1440/900/390/320 px, claro/escuro: cinco formatos, conteúdo, busca/seleção/cobertura/voltar, foco, tema e ausência de overflow. Regressão de F5/histórico SPA e isolamento de respostas aprovada em 1440/390 px nos dois temas; cinco modais com teclado, fechamento e contraste em 1440/390/320 px. Dois testes HTTP de renderização/gates aprovados (10 asserções). Evidências em `storage/app/arquivo-assets-20261015/historico-referencia/relatorios-entrada-20261015/`; sem consulta externa, compra ou alteração de PDF. CSS próprio, sem build Vite. Celular emulado, sem validação em aparelho físico.

## Espera das origens e prévia mobile — 14/10/2026

- [x] Os cinco tipos aguardam todos os lotes, páginas extras, certidões em emissão/arquivamento, retestes diferidos e pesquisas de cartório ainda abertas. Tempo decorrido não autoriza avanço com consulta ativa; proteção antes da montagem também cobre pedidos que avançaram pela regra antiga. Falha terminal continua registrada como lacuna, sem promessa de emissão ou nova cobrança.
- [x] Prévia mobile em tela inteira, com áreas seguras, fechamento de 44 px, abrir em nova aba e download dentro do modal; PDF ocupa a área restante e página de fundo fica sem rolagem. Esc, devolução de foco, troca de pedido e cleanup SPA preservados.

Log: 14/10/2026 — `LoteRelatorio::fechados` verifica execução e entrega diferida; removidos limites de avanço de R1/R3/R4, vendedores R2 e empresas aprofundadas. Matrícula R2 conserva reconciliação de pagamento. Texto de acompanhamento explica espera pela origem. Chromium 1440×1000, 390×844, 320×568 e 640×360 nos dois temas: geometria, teclado/foco, download, tema, Esc, troca de pedido e SPA aprovados; revisão visual desktop/celular. Evidências em `storage/app/evidencias-frontend/relatorios-preview-mobile-20261014/`; conteúdo do iframe simulado, sem emissão externa/nova cobrança. Pest: 195 testes/964 asserções dos sete arquivos pertinentes aprovados em banco exclusivo (`oficialdata_test_relatorios_espera`); Pint aprovado. Suíte ampliada identificou asserção antiga independente em `CadinNoRelatorioTest:64`, que espera frase removida pela revisão CADIN anterior; falha reproduzida isoladamente sem passar pela máquina de espera, não alterada nesta tarefa. Views limpas e reinício gracioso dos três workers confirmado por novos PIDs.

## Achados conduzem a leitura — 14/10/2026

- [x] Tela mostra “O que exige atenção” sempre aberto, antes do mapa, com valor, inscrição e situação quando disponíveis; “Localizar fonte” abre a etapa e leva foco à fonte, e “Ver resultado completo” abre o lote autorizado. Resultados inconclusivos/sem conclusão ficam em “O que ficou sem confirmação”.
- [x] PDF Essencial/Completo destaca cada apontamento positivo logo após a identificação do alvo; CADIN traz valor total, inscrições/situação/data e procedência privada. Detalhes completos permanecem na seção de dívidas; ausência na PGFN não é interpretada como parcelamento. Aviso de entrega parcial fica na cobertura, com pendências também na abertura.

Log: 14/10/2026 — Revisão solicitada a partir da HIDRATOP, pedido #7: dívida de R$ 6.011,53 escondida no resumo/miolo. Apresentação compartilhada por `DestaqueRelatorio`, sem reclassificar risco ou mudar cobrança/fontes. 73 testes/399 asserções de montagem, trilha e Completo aprovados; Pint aprovado. A primeira rodada do Completo sofreu desaparecimento de tabelas no banco de teste; repetição isolada 20/128 aprovada. Chromium: trilha em 1440/390/320 e página completa em 1440/390, claro/escuro, teclado/foco, tema, SPA e ausência de overflow. Revisão raster da abertura real; evidências e original preservado em `storage/app/evidencias-frontend/relatorios-achados-20261014/`. Fixture da página completa conserva sobreposição preexistente da sidebar/topbar; módulo isolado também revisado nos dois temas. PDF da HIDRATOP atualizado apenas com respostas já salvas, sem chamadas externas/IA/nova cobrança; originais anexos preservados. Referências numéricas de seção no PDF: links internos do dompdf não sobrevivem corretamente à união dos anexos com Poppler, portanto não são prometidos.

## Clareza da tela do resultado — 14/10/2026

- [x] Trilha em uma coluna, com fontes por etapa em largura completa. “Achados/Agora” substituídos por “Resultados em destaque/Últimas respostas”, seções recolhíveis com contagem e explicação; detalhes abertos sobrevivem às atualizações.
- [x] Resumo de andamento/conclusão em faixa compacta acima do mapa, sem coluna vazia da altura dele; mapa ampliado até 620 px no desktop e largura disponível no celular. Barra de espera retirada após conclusão/falha.
- [x] Mapa do Brasil sempre visível; pedido sem UFs traz aviso abaixo do mapa e explica “Cartórios não incluídos” na Busca de bens. Fontes nacionais continuam acessíveis; filtros de UFs removidas são limpos. Com UFs, mapa e filtros preservados.

Log: 14/10/2026 — Mapa ampliado e resumo transferido para faixa superior compacta após revisão visual solicitada pelo usuário; mapa preservado também sem UFs; aviso abaixo sem inventar seleção. Ajuste solicitado após mapa vazio e coluna lateral confusa no resultado. Dois testes Chromium aprovados: trilha em 1440/390/320 px e layout completo em 1440/390 px, ambos claro/escuro, com teclado, atualizações e SPA. Revisão visual dos estados com/sem cartórios e detalhes abertos; fixture do layout mantém sobreposição preexistente da sidebar no desktop, com trilha isolada também conferida. Evidências em `assets-privados/relatorios-mapa-vazio-20261014/`. Sem chamadas externas, alteração de cobertura/contratação ou regravação de pedidos/PDFs. Contrato em [trilha-processamento.md](trilha-processamento.md).


## Atualização vigente — 14/10/2026

- [x] Tela de resultado oferece “Pré-visualizar PDF” junto ao download, carregando o arquivo arquivado em modal amplo na mesma tela por `GET /app/relatorios/{id}/visualizar`, com disposição `inline` e as mesmas verificações de conta, gate, pedido pronto e existência do arquivo. Fechamento pelo botão, Esc ou clique fora; alternativa “Abrir em nova aba”. Não gera outro relatório nem cobra novamente; disponível nos cinco tipos e anexos de sócio.

Log: 14/10/2026 — Prévia passou a modal centralizado com classe própria; corrigida colisão com `.rel-preview`, ilustração decorativa inclinada. PDF carrega somente ao abrir; fechamento, troca de pedido e cleanup SPA liberam o iframe e devolvem foco ao botão. Revisão visual claro/escuro desktop/celular; regressão em `tests/Frontend/relatorios-preview.test.mjs` mede centralização e ausência de rotação, testa teclado, clique externo, troca de tema e cleanup. Regressão de estado SPA aprovada nos quatro cenários. Evidências em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/relatorios-preview-modal-20261014/`; conteúdo do iframe simulado no headless, com contrato de bytes/cabeçalhos já validado no backend. Sem consultas externas ou regravação de PDFs.

Log: 14/10/2026 — 33 testes/225 asserções e Pint aprovados; Chromium 1440/390 claro/escuro conferiu botão, hover/foco, ausência de overflow e abertura em nova aba sem POST. Rota própria evita o interceptor global de downloads. Evidências em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/relatorios-preview-20261014/`; fixture mantém sobreposição preexistente da sidebar no desktop. A aba de leitura foi simulada porque Chromium headless trata PDF como download; bytes e cabeçalhos do PDF arquivado validados no backend. Sem consultas externas ou alteração de PDFs de clientes.

- [x] Liberação comercial dos cinco relatórios para clientes autenticados: Essencial, Completo, Busca de bens, Inquilino e Compra de imóvel. Cinco gates `RELATORIOS_*LIBERADO_PARA=todos`; Busca de bens e seus anexos de sócios usam gate configurável, preservando escopo da conta, cobrança e disponibilidade das fontes.

Log: 13/10/2026 — Liberação autorizada pelo usuário; 63 testes/403 asserções e Pint aprovados, incluindo contratação por não administrador e isolamento entre contas. Vitrine verificada em Chromium 1440/390 claro/escuro com fixture de cliente, sem chamadas externas. Fixture de desktop mantém limitação preexistente de sobreposição da sidebar. Caches atualizados no app, três workers e scheduler; sinal de reinício gracioso das filas. Evidências em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/relatorios-liberacao-20261013/`. Liberação de acesso não equivale a nova homologação paga de todas as fontes.

- [x] Cinco amostras finais completas geradas com dados fictícios: Essencial (3 páginas), Completo (4), Inquilino (2), Compra de imóvel (3) e Busca de bens (3).

Log: 13/10/2026 — Templates atuais renderizados; PDFs individuais e conjunto de 15 páginas em `assets-privados/relatorios-finais-20261013/`. Imagem de bens reutilizada localmente, sem consultas externas ou alteração de pedidos.

- [x] Clareza conservadora: crédito distingue não consultado, sem resposta e inconclusivo; datas aparecem somente quando constam na consulta. Orientações restritas aos registros de negativação detalhados e à divergência documental entre vendedor e titular.

Log: 13/10/2026 — Ajustes pontuais de apresentação, sem alterar classificação, fontes ou cobrança. 157 testes/743 asserções e Pint aprovados; PDFs sintéticos renderizados e revisão raster dos estados de crédito e da divergência documental. Amostras em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/relatorios-clareza-20261013/`. Nenhuma alteração web nesta etapa; PDF permanece claro. Sem consultas externas ou regravação de documentos de clientes.

- [x] Revisão transversal dos PDFs: blocos curtos de crédito/dívidas permanecem juntos, resultados de crédito ganham destaque semântico, badges e colunas de conferência alinhados e tipos de ônus capitalizados com mais espaço.
- [x] Metodologia e limites gerais transferidos para seção recolhida na tela do resultado, por tipo de relatório. PDF conserva cobertura efetiva, fontes ausentes e dados/anexos.

Log: 13/10/2026 — Alerta verde somente com situação negativa confirmada; positivo ou ausência de resposta não recebem verde. 131 testes/609 asserções aprovados nos relatórios Completo/Inquilino/Imóvel/Bens; Essencial: 25 testes/124 asserções aprovados. Revisão raster das páginas e conferência de título+tabela de crédito na mesma página. Chromium 1440/390 claro/escuro validou abertura e conteúdo específico da metodologia, sem overflow. Evidências em `assets-privados/relatorios-revisao-20261013/`. Sem consultas externas ou regravação de PDFs de clientes.

- [x] Padrão editorial aprovado aplicado aos PDFs Essencial, Completo, Inquilino e Compra de imóvel: resultado primeiro, indicadores e badges alinhados; detalhes, cobertura e fluxo de anexos preservados, sem capa separada.

Log: 13/10/2026 — Paginação desde 1; crédito separado da diligência; valores sem quebra, milhares exatos abreviados somente nos indicadores e detalhes completos. 157 testes/695 asserções na integração e 139/589 na regressão final; Pint aprovado. Amostras fictícias em `assets-privados/relatorios-editoriais-20261013/`, gerador `tests/Frontend/fixtures/relatorios-editoriais.php`. Revisão raster de todas as páginas principais e rendas com centavos, alta e em faixa; cenários PF/PJ, vazio e extenso renderizados. Sem chamadas externas ou substituição de PDFs arquivados. PDFs claros; nenhuma mudança web ou revisão de navegador light/dark.

- [x] Preparada proposta visual das aberturas de Essencial, Completo, Inquilino e Compra de imóvel para avaliação do usuário; não aplicada aos templates.

Log: 13/10/2026 — Prévia isolada de quatro páginas com dados fictícios em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/previa-relatorios-20261013/proposta-quatro-relatorios.pdf`. Mesma identidade do R3, prioridades por produto; crédito separado da diligência, renda estimada identificada e pendências explícitas. Revisão raster das quatro aberturas; sem consultas, mudanças web ou PDFs de clientes. Miolo e paginação completa ainda não prototipados; proposta aprovada e implementada na atualização acima.

- [x] Badge de resultado alinhado verticalmente ao nome da fonte nas empresas.

Log: 13/10/2026 — “SIGEF · Com registros” com alinhamento e intervalo uniformes; PDF renderizado e revisado visualmente, mantendo três páginas.

- [x] PDF R3: nomenclatura visível usa “Cartórios” e “Pesquisa em cartórios”, sem a sigla do operador, preservando a estrutura objetiva aprovada pelo usuário.

Log: 13/10/2026 — Ajuste editorial dos rótulos, sem alterar contratação, integração ou cobertura.

- [x] PDF R3 enxugado: retirada a tabela duplicada de totais, cabeçalhos e ressalvas repetidos; foto ao lado do endereço, matrículas em linhas compactas e cobertura da empresa junto dela.

Log: 13/10/2026 — Amostra com Google de 5 para 3 páginas, mantendo os nove registros, endereço, imagem e empresa. 26 testes R3/145 asserções e 11 testes de anexo de sócio aprovados; renderizados vazio, extenso, QSA e originais. [Prévia e detalhes](r3-busca-de-bens.md#pdf--revisão-de-13102026).

- [x] R3: indicadores grandes e badges para matrículas ONR, endereços privados e empresas; endereço ganha ficha visual com imagens Google disponíveis. Duas frases redundantes retiradas. Endereços são reaproveitados da identificação CPF, sem nova consulta privada; acervo histórico separado.

Validação: 52 testes/273 asserções e Pint aprovados; prévia com imagem Google e modos vazio, 50 matrículas e originais anexados renderizados.

Log: 13/10/2026 — Terceira revisão orientada pelo usuário: base própria significa a base privada de endereços; ONR permanece opcional. Integração de localização usa o teto Google existente, embeds sem credenciais e data da fachada quando disponível. [Contrato e validação](r3-busca-de-bens.md#pdf--revisão-de-13102026).

- [x] Busca de Bens com design editorial minimalista: resultado na primeira página, três blocos, sem capa e narrativa repetida; dados, lacunas e anexos preservados. Amostra principal de 8 para 4 páginas, vazio e sócio PF em 1 página; [detalhes no R3](r3-busca-de-bens.md#pdf--revisão-de-13102026).

Log: 13/10/2026 — Segunda revisão: navy/dourado, tabelas leves, autenticação compacta e numeração desde 1; sete amostras sintéticas e regressões de relatório/anexos verificadas.


- [x] PDF de Busca de Bens: resumo separado entre alvo/empresas/histórico, matrículas agrupadas por procedência com cabeçalhos repetidos e links individuais, grupos vazios condensados. Detalhes e evidências em [R3](r3-busca-de-bens.md#pdf--revisão-de-13102026).

Log: 13/10/2026 — Revisão do PDF validada com amostras fictícias (PJ, anexo PF, vazio e 50 matrículas); documentos já arquivados preservados e nenhum consumo de fontes externas.


- [x] 2026-10-12 — Ao gerar com informações pendentes, os campos recebem borda e mensagem de erro, `aria-invalid` e foco/rolagem ao primeiro: finalidade, UFs obrigatórias, aluguel e autorização. Correção limpa o destaque; ausência de UF com cartório desmarcado permanece permitida. Erros estruturados do servidor também destacam campos da confirmação e dados TJMS.

Log: 12/10/2026 — Validação reúne pendências antes do envio, com mensagem no campo, associação acessível e foco/rolagem ao primeiro. Destaque é limpo na edição/seleção/reset; UF deixa de ser obrigatória ao desmarcar cartório. 13 cenários Chromium CPF/CNPJ 1440/390/320 claro/escuro aprovados sem POST ao tentar gerar com pendências; ajuste da borda durante foco revalidado em 4 cenários desktop/celular claro/escuro. Revisão visual e evidências `erro-finalidade-*`/`erro-estados-*` em `assets-privados/relatorios-estrutura-20261012/`. Sem chamadas pagas.


- [x] 2026-10-12 — Mapa da Busca de bens ampliado de 370 para até 620 px, ocupando mais da coluna de configuração; resumo de compra continua ao lado no desktop e estados continuam em cards no celular.

Log: 12/10/2026 — Retomado o tamanho do mapa (até 620 px), mantendo duas colunas e cards responsivos. Seleção, preço e navegação aprovados em 13 cenários Chromium CPF/CNPJ 1440/390/320 claro/escuro; revisão visual dos dois temas em desktop/celular. Sem consultas pagas.


- [x] 2026-10-12 — Configuração reorganizada em mapa/seleção e painel de confirmação com finalidade, total, custos e CTA. Empresas apresentadas por desenho alvo → participações, com quantidade automática e ampliação recolhida. Fontes, cobertura prometida, acervo/nacional, compensação e retenção ficam em “Fontes, cobertura e condições”; custos de cartório continuam visíveis. Desktop em duas colunas; celular empilha confirmação e limita a altura da lista de estados.

Log: 12/10/2026 — Retirada a sequência de parágrafos da configuração; diagrama com contagem dinâmica, ações junto ao mapa e resumo de compra ao lado. Custos, finalidade e CTA seguem expostos; detalhes recolhidos abrem por teclado. 21 testes/160 asserções da tela, 13 cenários Chromium CPF/CNPJ 1440/390/320 claro/escuro e 4 cenários de estado SPA com os cinco formatos aprovados. Revisão visual em desktop/celular nos dois temas; evidências em `assets-privados/relatorios-estrutura-20261012/`. Sem chamadas pagas.


- [x] 2026-10-12 — Busca de bens explica a inclusão automática de até 5 empresas ativas vinculadas. Ampliação recolhida em “Pesquisar mais empresas”, com seletor do limite total (5 a 20), preço por adicional antes do desconto e recálculo do orçamento. Seleção automática por capital social e alcance das fontes das empresas explicados no próprio controle; preço, contrato e quantidade enviada ao backend preservados.

Log: 12/10/2026 — Substituído o campo numérico de “extras” pelo limite total, mantendo valores de 0 a 15 no contrato e rascunhos existentes. Seleção ampliada permanece visível no resumo recolhido; F5 reabre o controle com a escolha preservada. 21 testes/160 asserções da tela aprovados; 13 cenários Chromium CPF/CNPJ em 1440/390/320 px claro/escuro, teclado, preço, contratação simulada, recarga, SPA e revisão visual aprovados. Evidências em `assets-privados/relatorios-empresas-20261012/`; nenhuma chamada paga.


Log: 12/10/2026 — Coleta/transmissão TJMS e acompanhamento posterior implementados; revisão Chromium 1440/390 claro/escuro e SPA com dados simulados. Sem emissão real; faltam CPF e nome materno exato do cadastro autorizado. Resultados de testes e falhas da suíte ampliada no ledger TJMS.

- [x] 2026-10-11 — Configuração de MS inclui cível/criminal existentes, sob disponibilidade por tipo no catálogo; ressalva na seleção explica a diferença entre oferta do tribunal e emissão PF ainda não liberada. Detalhes e contrato na [ficha TJMS](../../provedores/tjms/README.md#certidoes-para-cpf--preparacao-em-11102026).
- [x] 2026-10-12 — Dados TJMS por modelo coletados conforme composição disponível, validados antes da cobrança, persistidos e transmitidos ao SAJ. Relatório oferece lote vinculado para documentos posteriores, sem recobrança; PDF consolidado retrata a montagem. Contrato na [ficha TJMS](../../provedores/tjms/README.md).
- [ ] Concluir emissão PF TJMS: validar pedido e PDF reais por modelo e só então liberar o tipo no catálogo. Cadastro com CPF sozinho não satisfaz o contrato.

Log: 11/10/2026 — Preparação da composição MS e caminho cível PF com gate preservado; testes PHP e Chromium CPF/CNPJ 1440/390 px claro/escuro com disponibilidade simulada aprovados. Nenhuma emissão, consulta paga ou liberação PF de produção.

- [x] 2026-10-11 — F5 e Voltar/Avançar preservam a etapa, formato, alvo, finalidade, UFs, data de nascimento pendente e campos da Compra de imóvel. Estado em `history.state`, vinculado à entrada SPA e conta/ator; nova navegação não herda outro rascunho. Orçamento exibido é restaurado sem repetir identificação; a contratação segue validada pelo servidor. Pedidos retomam a leitura atual pelo id, e “Gerar outro” limpa a configuração.
- [x] Inicialização de Relatórios idempotente por nó, referências ao DOM limitadas à raiz da view e requisições abortadas no cleanup. Compra de imóvel retoma o pedido via SPA após confirmar, sem timer de reload sobrevivendo à saída. Pesquisas por nome mantêm candidatos/chave de idempotência na entrada; restaurar não dispara pesquisa ou compra.

- [x] 2026-10-11 — F5 e Voltar/Avançar preservam a etapa, formato, alvo, finalidade, UFs e campos da Compra de imóvel. Estado em `history.state`, vinculado à entrada SPA e conta/ator; nova navegação não herda outro rascunho. Orçamento exibido é restaurado sem repetir identificação; a contratação segue validada pelo servidor. Pedidos retomam a leitura atual pelo id, e “Gerar outro” limpa a configuração.
- [x] Inicialização de Relatórios idempotente por nó, referências ao DOM limitadas à raiz da view e requisições abortadas no cleanup. Compra de imóvel retoma o pedido via SPA após confirmar, sem timer de reload sobrevivendo à saída. Pesquisas por nome mantêm candidatos/chave de idempotência na entrada; restaurar não dispara pesquisa ou compra.

- [x] 2026-10-11 — Auditoria adicional dos 27 estados: categorias CPF/CNPJ do Essencial/Completo e Inquilino conferidas contra seleção atual do catálogo, natureza da certidão e capacidade processual por documento; nenhuma divergência de categoria nem chave inexistente na composição. Disponibilidade por UF não dispensa requisitos do alvo. Memórias/limites seguem nas fichas dos tribunais.

Log: 11/10/2026 — Leitura local, sem chamadas externas, cobrança, ativação de fonte ou alteração de interface. Evidência privada com fontes disponíveis, requisitos e fontes avulsas fora da composição: `storage/app/evidencias-frontend/relatorios-cobertura-20261011/auditoria-27-ufs.json`. Não constitui nova homologação de origem.

- [x] 2026-10-11 — Cobertura dos 27 estados acompanha o catálogo selecionável: mapa, legenda, cards e chips renovados sem cache ao abrir/revisitar a tela, entrar na cobertura, retomar a aba e a cada 30 segundos enquanto visível; orçamento também devolve a leitura atual. Mudança revalida o orçamento antes de pagar. Inquilino usa sua própria composição cível/falência; fontes processuais apenas por número ficam fora da descoberta por documento. Cartórios sem disponibilidade saem dos preços por UF. Fontes novas precisam integrar a composição de `config/relatorios.php`; a vitrine avulsa inteira não é promessa do relatório. Certidões por solicitação preservadas, com ressalva do prazo da origem; duas etapas não determinam duração.

Log: 11/10/2026 — Sincronização por `GET /app/relatorios/cobertura`, sem consultas externas, respeita pausa, manutenção, saúde automática, despublicação e retorno conforme `CatalogoFontesAvulsas`; o estado detectado mantém o cache compartilhado de saúde existente. Testes de queda/retorno, orçamento e limpeza SPA e revisão visual Chromium CPF/CNPJ em 1440/390 px claro/escuro aprovados com transporte simulado; evidências em `storage/app/evidencias-frontend/relatorios-cobertura-20261011/`. Contratos e cobertura dos tribunais continuam nas fichas dos provedores.

- [x] 2026-10-11 — Sede no orçamento usa a grafia do catálogo local IBGE por UF (“RIBEIRAO PRETO” → “Ribeirão Preto”); município desconhecido preserva o texto recebido. Busca de bens oferece “Desmarcar todos os estados” junto de “Todos os estados”: limpa UFs, desmarca cartório e recalcula sem emolumentos/taxas.

Log: 11/10/2026 — Ajustes de sede e seleção de estados, sem consultas adicionais ou alteração de dados persistidos. 43 testes/232 asserções e Pint aprovados; Chromium CPF/CNPJ em 1440/390/320 px claro/escuro, teclado, orçamento recalculado e SPA aprovados com dados simulados. Revisão visual dos dois temas em desktop/celular; evidências `limpar-*` em `assets-privados/relatorios-cartorios-opcionais-20261011/`.

- [x] 2026-10-11 — Início oferece atalhos por tipo e histórico. `/app/relatorios?tipo=essencial|completo|bens|inquilino|imovel` seleciona o formulário usando o botão permitido já existente; gates preservados e `pedido` tem precedência. Títulos dos grupos também abrem suas telas.

Log: 11/10/2026 — Cinco atalhos de relatório e histórico no mapa inicial, com filtros de módulo/ator. Validação Chromium com Blade/bundle reais e transporte simulado em 1440/390 px, claro/escuro: seleção, cliques, retorno SPA, foco/hover, tema e ausência de overflow. Testes existentes da tela e navegação aprovados; sem consultas ou pedidos pagos.

- [x] 2026-10-11 — Os cinco cards de `/app/relatorios` têm alturas iguais no desktop, com botões de escolha de 64 px. Desde 15/10, o celular usa altura pelo conteúdo e ações de pelo menos 52 px lado a lado, preservando descrições/preços e “Ver o que inclui”.

- [x] 2026-10-11 — Cartório marcado por padrão no R3, com UF conhecida sugerida. A opção de desmarcar fica recolhida em “Opções da pesquisa”; ao desmarcar, remove todos os estados e zera emolumentos/taxas. Relatório/empresas, emolumentos e taxas continuam discriminados antes do pagamento. Gate atual de Bens preservado.

Log: 11/10/2026 — Preferência atualizada: cartório começa marcado; sem UF conhecida, o usuário escolhe estados ou desmarca o cartório antes de pagar. Lista vazia explícita impede a seleção automática da sede no orçamento e na contratação. 43 testes/230 asserções de Bens/tela e Pint aprovados; interface CPF/CNPJ em 1440/390/320 px claro/escuro, teclado, contraste, orçamento separado e retorno SPA validados com transporte simulado. Evidências em `assets-privados/relatorios-cartorios-opcionais-20261011/`; nenhuma chamada paga.

- [x] 2026-10-11 — Busca de bens de empresa concluída oferece “Aprofundar sócios”: escolha de PF do QSA, descoberta nominal com preço/finalidade aprovados quando o CPF não está publicado, confirmação explícita de identidade e orçamento de um anexo patrimonial independente. Detalhes em [R3 §16](r3-busca-de-bens.md#16-aprofundamento-opcional-dos-sócios--11102026).

Log: 11/10/2026 — Anexo por sócio em pedido/PDF separado, sem novas pesquisas em cartórios e sem contatos/familiares; nome e máscara filtram candidatos, mas não resolvem homônimos automaticamente. Tokens por conta/ator/pedido, nascimento sugerido reutilizado sem marcar confirmação oficial, contratação idempotente e estorno quando a identificação diverge. Regressão de 247 testes/1.069 asserções; após o reaproveitamento da data, 43 testes/192 asserções de sócios/job/R3 aprovados; trava compartilhada de Bens validada em 38 testes/178 asserções. Chromium 1440/390/320 claro/escuro, teclado, contraste dos estados habilitados/desabilitados, SPA e PDF sintético revisados; evidências em `assets-privados/relatorios-socios-20261011/`. Sem chamadas pagas.

- [x] 2026-10-11 — Conteúdo dos cinco relatórios enxugado a pedido do usuário: descrições curtas nos cards/tooltips e quatro blocos no modal (inclui, cobertura, interpretação, condições), com lista do conteúdo e limites essenciais preservados.

Log: 11/10/2026 — Reduzidas repetições e explicações longas dos cards e modais. Clique no ícone, tooltip, teclado, contraste e histórico novamente aprovados no layout completo em 1440/390/320 px, claro/escuro; sem consultas pagas.

- [x] 2026-10-11 — Ajuste após relato de clique sem resposta no “i”: controle dos detalhes em `public/js/relatorios-conteudo.js`, delegado no documento e independente da inicialização inline da view; ícone encaminha clique ao botão. Tooltip explícito no hover/foco, ligado por `aria-describedby`.

Log: 11/10/2026 — Tooltip acrescentado e abertura dos detalhes desacoplada do init da view. Clique nas coordenadas do ícone, tooltip por mouse/teclado, modal, contraste e revisitas pelo histórico validados no layout autenticado completo, com dados simulados: cinco relatórios × 1440/390/320 px × claro/escuro. Relato não reproduzido no primeiro carregamento antes do ajuste; novos testes cobrem o ícone e o shell real. Sem consultas pagas.

- [x] 2026-10-11 — Textos dos cinco cards revisados; “Ver o que inclui” abre modal próprio para Essencial, Completo, Busca de bens, Inquilino e Compra de imóvel, com conteúdo, cobertura, interpretação e condições. Limites numéricos vêm da configuração; páginas judiciais são páginas de resultados da pesquisa.

Log: 11/10/2026 — Conteúdo dos cards organizado em modais acessíveis, com fechamento por botão/Esc/backdrop, foco contido e devolvido ao card, rolagem interna e limpeza no SPA. Chromium: cinco relatórios × 1440/390/320 px × claro/escuro, contraste mínimo 4,5:1, alternância de tema e retorno pelo histórico aprovados. Teste existente de navegação Consultas/Relatórios aprovado em 1440/390 px, claro/escuro; 2 testes PHP da tela/10 asserções aprovados. Evidências em `assets-privados/relatorios-conteudo-20261011/`; sem chamadas pagas.

- [x] 2026-10-11 — Cards de `/app/relatorios` mostram somente o preço original riscado e o preço base com desconto do plano da conta responsável, incluindo CPF/CNPJ do Inquilino. Sem desconto, mantêm o preço normal. Percentual vem de `EscadaPlanos::caps` (trial/acordo vigentes incluídos), com compatibilidade de desconto percentual legado de `margemAvulsa`; condições ao custo não viram desconto artificial. Preço inicial sujeito ao orçamento de cobertura/piso/inclusões; cartório e adicionais seguem separados. Comparação entre planos removida por correção do usuário.

Log: 11/10/2026 — Corrigido para preço original riscado e preço com desconto da conta, sem tabela de planos. 19 testes/111 asserções, Pint e 30 cenários Chromium (sem desconto/10/20/40/80% × 1440/390/320 px × claro/escuro) aprovados; navegação, tema e overflow conferidos. Evidências `corrigido-*` em `assets-privados/relatorios-precos-planos-20261011/`; sem chamadas pagas.

- [x] 2026-10-11 — Cobrança vigente validada por plano: matriz dos cinco relatórios × Gratuito, Essencial, Profissional, Escritório, Comercial, Empresarial, Parceiro e trial Empresarial aprovado. 72 contratações no banco isolado comprovaram orçamento = pedido = débito, cotas incluídas usadas uma vez, desconto após esgotamento e piso tributado (Bens: custo controlado R$ 10 → piso R$ 11,77). Cota/valor seguem a conta responsável mesmo com ator admin; emolumentos preservados e acordos explicitamente ao custo mantêm isenção da taxa ONR. 27 testes/482 asserções na suíte da escada e Pint aprovados. Nenhum pedido ou saldo de produção alterado.

- [x] 2026-10-11 — Auditoria de preços: pedidos #1–#5 de 07–08/10 preservam `custo_mais` (custo + 5%) no snapshot e os cinco débitos conferem com `preco_cobrado`. Conta administrativa #1 hoje segue o Comercial (`corporativo`), escada ativa e 80% de desconto; `is_admin` controla acesso, não preço. Orçamentos atuais somente leitura: Essencial PJ/SP ou MS R$ 0 com inclusão disponível, PJ/DF+SP R$ 9,78, Completo PJ/SP R$ 13,80, Inquilino PF/MS R$ 5,80 e Bens PF/SP R$ 32,42 (R$ 9,80 base + R$ 7,62 emolumento + R$ 15 taxa). Valores dependem de cobertura/custo/cota na compra; o histórico não representa a tabela vigente. Corrigida a inicialização do mock de composição no teste de reserva da franquia; 43 testes/212 asserções de preços, débito e cotas e Pint aprovados. Sem alteração da regra comercial, saldo ou pedidos de produção.

- [x] Essencial/Completo liberados na escada ordinária e trial Empresarial aprovado. Inclusões por conta/ciclo: Comercial 1 Essencial; Empresarial/Parceiro1 Essencial + 1 Completo; uma UF, sem extras/empresas, tetos de custo R$ 3,23/R$ 5,27. Reserva serializada na abertura (`FranquiaRelatorios` + preçoJSON); estorno total devolve. Demais relatórios: desconto10/20/40/80%, piso de custo com impostos. Mantidos gates específicos de Bens/Inquilino. Detalhes comerciais em `docs/comercial/precos-planos/README.md`.


- [x] 2026-10-10 — Aba Relatórios da landing recebeu vídeo de 42s horizontal/vertical com trilha: fluxo próprio de `/app/relatorios`: formatos, escolha do Essencial, CPF/CNPJ, cobertura/finalidade, processamento e PDF de diligência. Gates preservados; revisão claro/escuro em 1440/390/320 px, playback/seek/troca responsiva e teste de 32 asserções aprovados. Produção e log em `docs/comercial/criativos/video-demo/README.md`.

- [x] 2026-10-10 — Busca de Bens: base R$49 com até5 empresas; pesquisa prévia opcional por UF soma emolumento + R$15. Orçamento separado, desconto apenas na base/extras e piso com impostos na escada. Detalhes em [R3](r3-busca-de-bens.md).

- [x] 2026-10-11 — Salvaguardas: atraso de matrícula acompanha o mesmo pedido, pagamento incerto exige reconciliação; falha interna devolve serviço uma vez sem antecipar estorno do emolumento. Imóvel/Inquilino/aprofundamento usam desconto e piso tributado da escada; custo desconhecido bloqueia orçamento; Inquilino reserva páginas pagas. Avisos de cobertura/data/indícios/score e entrega parcial antes de pagar. 212 testes/884 asserções, Pint e revisão visual desktop/mobile claro/escuro com APIs simuladas aprovados; views limpas e reinício gracioso da fila solicitado. Sem chamadas pagas novas.
- [ ] Medir reserva operacional de IA/armazenamento, definir cobertura mínima e compensação comercial por entrega parcial e automatizar a conclusão da reconciliação de cartório. Os pisos atuais estimam fontes; não provam margem líquida de toda a operação.

## Salvaguardas em implementação — 11/10/2026

- [x] Política aprovada pelo usuário: identificação válida e ao menos uma resposta útil por bloco prometido. Negativa conta como entrega; ausência/erro/indeterminação não contam. Fontes indisponíveis antes da compra não criam bloco prometido. Blocos de igual peso, por alvo e UF quando estadual; condições adicionais de pesquisa registral/empresas mantêm suas regras específicas.
- [x] Validação local da nova compensação: snapshot `cobertura_prometida` no orçamento/pedido, indicação de parcial no PDF/tela, crédito proporcional do serviço limitado ao valor líquido disponível após custos externos comprovados; trava de pedido e chave única de estorno. Aguardar lotes abertos e IA consumida sem custo conhecido. Varredura local `relatorios:compensar-cobertura` a cada 5 minutos, sem chamadas externas. Não aplicar a compras antigas sem snapshot.
- [x] Validação local da reconciliação `relatorios:reconciliar-cartorio`: não pagamento comprovado devolve restante; documento original tardio é baixável pela conta responsável, sem repetir ato ou retomar consultas pagas; documento após estorno não recobra o cliente. Intenção falha em fase de envio exige intervenção. Recusa explicitamente anterior ao ato grava `recusado_sem_ato`.
- [ ] Concluir apuração operacional. `ReservaOperacionalRelatorio` já incorpora nos pisos da escada a parcela conhecida/configurada e registra `reserva_operacional` no orçamento/pedido: componentes, total, aplicada, pendências e estimativa completa. Configuração por tipo em `relatorios.reserva_operacional.{essencial,completo,bens,imovel,inquilino}`: `ia_texto`, `processamento`, `armazenamento`, em R$ por relatório; ausência permanece `null`, valor negativo/inválido bloqueia orçamento. Imóvel usa os tokens da amostra Gemini recalculados pela tarifa vigente: R$ 0,060349, arredondados para R$ 0,07; modelo atual GPT tem 15 testes no ledger, mas sem tokens/snapshot histórico nem relatório Imóvel entregue. Não é teto nem prova de margem. Acordos fora da escada mantêm preço anterior e metadata `aplicada=false`; franquias preservam os tetos anteriores de custo das fontes. Valores configurados são reservas, não débitos reais. Ainda falta apurar componentes desconhecidos e validar a suficiência. Medição adicionada à composição de novas montagens: CPU em segundos, tempo de montagem, bytes do PDF, tokens e custo de IA calculado pela tarifa configurada. Não confundir tarifa estimada com fatura. Retirada a repetição automática da chamada de texto de IA; consumo sem tarifa/usage permanece desconhecido. KVM4 mensal confirmada pelo usuário: R$ 196,99. Referências de capacidade calculadas na seção de medição; rateio integral, backup e suficiência da reserva continuam pendentes.
- [x] Retenção aprovada integrada: Gratuito 6 meses; pagos sem prazo fixo enquanto a assinatura estiver ativa, com uso contado na quota; cancelamento/downgrade dá pelo menos 90 dias para exportar antes da aplicação do prazo do Gratuito. Registra na entrega e diariamente; às 03:30 aplica somente a exclusão do PDF consolidado vencido, preservando originais e registros financeiros. Avisos antes da compra, prazo no acompanhamento e estado PDF expirado, sem link morto. Acervo antigo recebe 6 meses desde a primeira adoção, sem exclusão retroativa imediata. A rotina não apaga arquivos para corrigir excesso de quota.

Auditoria somente leitura: 5 relatórios prontos (3 Essencial, 1 Bens, 1 Inquilino), PDFs entre 117.046 e 4.137.768 bytes; nenhuma amostra de Imóvel/Completo. Uma leitura de matrícula: R$ 0,0459 calculados, 17,1 s, 4.461 tokens de entrada/2.088 de saída. Tempo total do pedido inclui filas/origens e não mede CPU. Usuário informou posteriormente KVM4 a R$ 196,99 mensais; não há prova de margem operacional integral.

Reembolso de origem: `relatorios:registrar-reembolso-cartorio {pedido} {admin} {valor} {comprovante}` exige administrador, valor real confirmado e PDF privado pertencente à conta do pedido. Confirmar o crédito do cartório antes de executar; validação de arquivo/hash não autentica o conteúdo do recibo. Registro e devolução são transacionais; comprovante repetido não duplica crédito, valores acima do restante são rejeitados, reembolso parcial mantém pendência. O arquivo deve estar em `comprovantes/{user_id}/...`, preservado como evidência.

Log: 11/10/2026 — usuário aprovou compensação por bloco ausente e retenção; compensação/reconciliação local e medição implementadas, 227 testes/962 asserções e Pint aprovados; tela parcial/botões/avisos em 1440/390 claro/escuro com dados simulados. Rotas/views atualizadas e reinício gracioso solicitado. Reserva operacional e retenção automatizada pendentes; sem chamadas pagas novas. Evidências em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/relatorios-salvaguardas-20261011/`.

# Relatórios vendáveis (dossiês de due diligence)

## Leitura dos PDFs — 14/10/2026

- [x] Relatórios Essencial/Completo, Compra de imóvel, Busca de bens e Inquilino: escala 11/10/9 pt e leitura dos resultados preservadas. [Inventário, evidências e limites](../relatorios-pdf/pdf-executivo-redesign.md#revisão-integral-de-leitura--14102026).

Log: 14/10/2026 — Revisão PDF validada com exemplos renderizados locais; sem chamadas pagas ou substituição de documentos arquivados.


- [x] 2026-10-11 — Ações da tabela do histórico alinhadas à direita: Acompanhar/Ver pedido e Baixar PDF com largura natural; quebram linha quando necessário no celular.

Log: 11/10/2026 — Botões do histórico alinhados à direita; verificação de posição e revisão visual no Chromium em 1440/390/320 px, claro/escuro, sem overflow. Evidências em `assets-privados/historicos-layout-20261011/`.

- [x] 2026-10-11 — Histórico usa toda a largura disponível, com as mesmas margens responsivas do histórico de Consultas (16/24/32 px), sem o limite de 1320 px da vitrine.

Log: 11/10/2026 — Largura do histórico ampliada; comparação das dimensões em Chromium com dados sintéticos em 390/768/1440/1920 px, claro/escuro, sem overflow. Evidências em `assets-privados/historicos-layout-20261011/`.

- [x] 2026-10-11 — “Seus relatórios” aparece somente na etapa 1. Botão do topo e “Ver histórico completo” abrem `/app/relatorios/historico`, com abas Novo relatório/Histórico, busca por nome ou CPF/CNPJ, filtros de tipo/situação/datas e paginação de 20 pedidos da conta. Acompanhar/Ver pedido retoma o painel por `/app/relatorios?pedido={id}`, inclusive fora dos 30 recentes; download mantém autorização e retenção existentes.

Log: 11/10/2026 — Histórico próprio de Relatórios e ocultação nas etapas 2–5, incluindo o formulário de Compra de imóvel; filtros usam o dia de São Paulo. 25 testes PHP aprovados; Chromium em 1440/390 px, claro/escuro, alternância de tema, paginação, retomada do pedido, etapas 1–5 e histórico SPA com dados simulados. Contraste do CTA corrigido; rotas/views atualizadas. Evidências em `assets-privados/relatorios-historico-20261011/`, sem chamadas pagas.

- [x] 2026-10-09 — Compra de imóvel reinicializa os eventos ao retornar pelo histórico SPA; marca do formulário não é serializada no HTML.

- [x] 2026-10-08 — Essencial e Completo oferecem aprofundamento opcional na fase 3: até 5 empresas ativas vinculadas, R$ 9,90/empresa com desconto e piso no custo; certidões/processos/dívidas/sanções separados do alvo, slots não encontrados estornados sem cobrança duplicada. Contrato e limites em [R1](r1-pessoa-empresa.md#aprofundamento-opcional-nas-empresas-vinculadas-2026-10-08). Suíte de 204 testes aprovada, Pint e revisão desktop/mobile claro/escuro com APIs simuladas; configuração aplicada e workers recarregados, sem consultas pagas novas.

- [x] 2026-10-08 — Página pública própria `/solucoes/relatorios`, CTA na home e aba de funcionalidades com vídeo de 42s desktop/mobile desde 10/10/2026. Explica exports de consultas/processos/cálculos e dossiê investigativo; Essencial, Completo, Busca de Bens e Inquilino permanecem restritos ao admin. Header, rodapé, sitemap, schema e `llms.txt` conectados ao catálogo público; dashboard só mostra o atalho autorizado. 74 testes/1.162 asserções, Pint/build e revisão claro/escuro desktop/mobile; evidências em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/posicionamento-20261008/`.

- [x] 2026-10-08 — Todos os relatórios e dossiês apresentam apenas documentos da origem: `comprovante_sintetico` exclui anexos e links de PDFs OficialData, inclusive nada consta e fontes próprias sem documento oficial. Certidões oficiais obtidas por integração própria permanecem. Requisições/HTTP/bytes/SHA-256 removidos do template de evidência; coleta interna preservada.


> **R1 Essencial e Completo construídos, com acesso por administrador, gate `todos` ou escada ativa, conforme `RelatorioPedidoService`.** Os relatórios são detalhados
> **um de cada vez** (§4), cada um com conteúdo, fontes, preço e entrega. O estado e o contrato
> atuais do R1 estão em [`r1-pessoa-empresa.md`](r1-pessoa-empresa.md) §14; os rascunhos comerciais
> abaixo registram o inventário anterior à implementação e não substituem esse contrato.
> Pesquisa de mercado que motivou: §3 (07/10/2026).

## Documentos neste diretório

| Status | Doc | Assunto |
|---|---|---|
| em-andamento | [`r1-pessoa-empresa.md`](r1-pessoa-empresa.md) | R1: Essencial e Completo liberados para clientes; Completo R$ 69/1 UF + R$ 9,90 extra, §4.4 |
| em-andamento | [`r2-compra-imovel.md`](r2-compra-imovel.md) | R2 compra de imóvel: liberado para clientes (2026-10-13); falta smoke real com pedido pago |
| em-andamento | [`r3-busca-de-bens.md`](r3-busca-de-bens.md) | R3 liberado para clientes; teste pago CPF/SP manual pelo usuário; caixa ONR liberado |
| em-andamento | [`r4-inquilino.md`](r4-inquilino.md) | R4 liberado para clientes: parecer de locação, crédito Sollos (sem CCF/sócios) e despejo; fiador opcional (matrícula + leitura) só para admin desde 06/12/2026 |
| concluido | [`trilha-processamento.md`](trilha-processamento.md) | Passo 4: mapa do Brasil + trilha por origem, motivo de processos e achados; liberado para clientes |

## 1. Contexto

Hoje vendemos **consulta avulsa por fonte** (R$ 2,99 a R$ 9,90 no Gratuito). O mercado vende
**relatório pronto**: várias fontes num PDF com resumo e semáforo de risco, por **10 a 1.000 vezes**
o preço de uma consulta. A pergunta desta spec: que relatórios montamos com as fontes que já temos,
para quem e por quanto.

## 2. O que já temos (conferido no código e no banco em 2026-10-07)

### 2.1 Relatórios em PDF já no ar

| Relatório | Rota | O que tem | Cobra? |
|---|---|---|---|
| **Dossiê investigativo** (canvas) | `POST /app/investigacao/{id}/dossie` | `.zip` com relatório de ~39 páginas, apresentação, `.docx`, PNG da rede, CSV/JSON, anexos e manifesto SHA-256, mais leitura por IA. Roda na fila (`GerarDossieInvestigacaoJob`) | **R$ 30,00** fixo (`DossiePedidoService::PRECO`); grátis só no `enterprise`. 4 pedidos feitos em produção |
| Dossiê do participante / cliente | `GET /app/participante/{id}/dossie` · `/app/cliente/{id}/dossie` (+ lote) | identificação, regularidade e score (CNPJ) ou risco de crédito (CPF), certidões e fontes, movimentação EFD, infográficos | não, é export |
| PDF da consulta (lote) | `GET /app/consulta/lote/{id}/baixar` | capa, panorama do lote, resultado por fonte, comprovantes, crédito da reforma | não, é export |
| Comprovante por fonte | `GET /app/consulta/resultado/{r}/comprovante/{fonte}` | PDF oficial da certidão arquivado | não |
| Relatório do processo | `GET /app/processos/{id}/relatorio.pdf` (+ lote até 40) | partes, valor atualizado, linha do tempo | não |
| Relatório de bens (acervo) | `GET /app/bens/relatorio.pdf` · `/app/bens/{tipo}/{id}/relatorio.pdf` | bens achados por período ou por alvo. Nenhuma tela aponta para ele | não |

O padrão visual é compartilhado (`App\Support\PdfReport` + `reports/layout`), com hash do
documento e senha de abertura opcional. Ver [`relatorios-pdf/pdf-executivo-redesign.md`](../relatorios-pdf/pdf-executivo-redesign.md).

### 2.2 Kits de consulta (pacote de fontes com desconto, tabela `consulta_kits`)

O kit é o **embrião** do relatório: já agrupa as fontes, mas entrega o resultado da consulta, sem
leitura consolidada.

| Kit (ativo) | Fontes | Desconto |
|---|---|---|
| Due Diligence do Vendedor (PJ) | cadastro, CND federal/estadual/municipal, PGFN, CNDT, CEAT TRT, TRF, STJ, improbidade, CEIS, CNEP | 15% |
| Due Diligence do Vendedor (PF) | cadastro PF, CND federal, CNDT, STJ, TRF, MPF, PGFN, MTE, improbidade, CEIS, CNEP | 15% |
| Locação — Inquilino | cadastro PF, CND federal, CNDT, PGFN | 10% |
| Kit Due Diligence (CNPJ) | 6 CNDs fiscais + STJ, TRF, TRT, MPT, MPF, TCU, improbidade, CEIS, CNEP, protestos, falências | 15% |
| Kit Contencioso | STJ, TRF, TRT, MPT, MPF, protestos, falências | 0% |
| Kit Licitação | CNDs + FGTS + CNDT + SINTEGRA + TCU + CEIS + CNEP | 10% |
| Busca de Bens | SPU, SIGEF, INPI, BCB valores a receber | 10% |
| Complemento São Paulo | TJSP e-SAJ 1º/2º grau, PGE-SP, CADIN SP, protestos SP | 10% |

Os kits fiscais do contador (gratuito, licitação, compliance) seguem fora deste escopo.

### 2.3 Peças prontas que um relatório reaproveita

- **Fontes:** cerca de 185 à venda, com custo quase zero nas nossas (robô e base própria). Processos
  por tribunal, certidões, sanções, PGFN em base própria, protestos, busca de bens (ONR, SPU,
  SIGEF, INPI, BCB), matrícula e inteiro teor (RI Digital), investigação de pessoa.
- **Rede do alvo:** `GrafoService`, `DossieDoNo` (8 blocos por documento + 7 correlações) e
  `RelacoesDoAlvo` (empresas, pessoas, contatos).
- **Score:** `participante_scores` (Score Fiscal) e `Participante::classificarSituacao`, que é o
  critério de "situação regular".
- **Leitura por IA:** `LeituraAssistida`.
- **Monitoramento contínuo** de CNPJ e de processo (base para vender "relatório + vigilância").

### 2.4 O que falta (lacunas medidas)

- O **R1 Essencial** tem nome, preço, tela própria e semáforo de risco consolidado por alvo;
  está liberado comercialmente para clientes desde 13/10/2026.
- O kit não gera relatório: o cliente recebe o lote, não um documento único com conclusão.
- O dossiê investigativo foi avaliado como "ruim, mas já é um começo" em 2026-08-28. O acabamento
  está pendente em [`investigacao/relatorio-investigativo-plano.md`](../investigacao/relatorio-investigativo-plano.md).
- ⚠️ `DossiePedidoService::precoPara` decide a gratuidade por `planFor()` e só para `enterprise`.
  Isso contraria a regra de `planoContratado()`, e o Comercial da escada 2026-10 fica de fora.
  Revisar quando o preço do dossiê for definido.

## 3. Mercado (pesquisa de 2026-10-07)

| Tipo | Faixa de preço | Exemplos |
|---|---|---|
| Pessoa ou empresa (processos, protestos, sanções) | R$ 15 a R$ 50 | Data Engine R$ 15/25 · CapScore R$ 29 · Detetive Jurídico R$ 49 · MonitorCNPJ R$ 49,90 |
| Compra de imóvel (vendedor + matrícula) | R$ 60 a R$ 1.600 | imóvelDoc R$ 60/pessoa · Análise Matrícula R$ 49,90 · Certidão Expressa R$ 1.298 · Regularizo R$ 1.587 |
| Busca de bens | R$ 5 a R$ 500 (plataforma) · até R$ 19 mil (analista) | eDossiê R$ 5 a R$ 500 · BuscaAtivos R$ 4.990 a R$ 18.990 |
| Corporativo | sob contrato | Kronoos, uplexis, Neoway, dbdireto |

O que eles vendem além do dado: semáforo ou score de risco, resumo com IA, fonte e data por dado,
monitoramento mensal (MonitorCNPJ R$ 29,90 por CNPJ/mês). Benchmark detalhado do dossiê
investigativo: [`investigacao/dossie-exportavel-prospeccao.md`](../investigacao/dossie-exportavel-prospeccao.md) §2.

## 4. Relatórios a detalhar (um de cada vez)

- [x] **R1 — Essencial construído**, só admin: [`r1-pessoa-empresa.md`](r1-pessoa-empresa.md) §14.
      Essencial R$ 39 e Completo R$ 69 (+ R$ 9,90/UF extra), ambos só admin.
- [x] Redesign de `/app/relatorios`: vitrine com três cards padronizados, conteúdo e cobertura
      expansíveis, Completo em faixa compacta e histórico em fichas no mobile; claro/escuro
      em desktop, tablet e celular. Fluxo vigente em cinco fases, conforme item abaixo.
- [x] PDFs de Busca de Bens e Inquilino com a identidade do Essencial: meia-capa navy, Inter, seções numeradas, tabelas legíveis, QR e paginação do miolo.
- [x] Fluxo em cinco fases por pedido: relatório → alvo → cobertura e confirmação → processamento → PDF pronto; novo relatório disponível durante a execução, histórico atualizado e rascunho preservado.
- [x] Campo único com sugestões por nome, razão social ou trecho de CPF/CNPJ do acervo; seleção
      por toque/teclado preenche documento e nome e calcula o preço do alvo escolhido.
- [x] Começar pelo nome fora do acervo: descoberta de CPF pela fonte existente e CNPJ por razão
      social exata na base RFB parcial; preço antes do clique, homônimos e proteção contra reenvio.
- [x] Campo Buscar ou adicionar como em Consultas: existentes e inclusão de CPF/CNPJ no mesmo
      dropdown, reutilizando as rotas de cadastro e limites da carteira.
- [x] Completo implementado e validado conforme [`§4.4`](r1-pessoa-empresa.md#44-completo--implementado-só-admin-2026-10-08).
- [ ] Liberar R1 para todas as contas; Essencial e Completo permanecem só admin.
- [x] Identificação em card único e teste visual da seleção de UFs por mapa do Brasil com siglas,
      teclado, cobertura das selecionadas e recálculo do orçamento.
- [x] 2026-10-08 — Busca de bens com legenda própria: verde = pesquisa de imóveis disponível, cinza = indisponível; seleção explicada pelo contorno/sigla. Legenda também visível nos cards móveis, sem prometer bem encontrado.
- [x] Cobertura antecipada de todas as UFs: mapa com cores e legenda no desktop; cards com
      cobertura escrita no celular, mantendo seleção e preço sincronizados.
- [ ] **R2 — Dossiê de compra de imóvel** (vendedor + matrícula). Ponto de partida: kits do
      vendedor PF/PJ + RI Digital. Âncora: R$ 149 a R$ 299 + emolumento.
- [ ] **R3 — Relatório de busca de bens** (execução). **Spec pronta em 2026-10-07:
      [`r3-busca-de-bens.md`](r3-busca-de-bens.md)** — R$ 99 + empresas extras + pesquisa de imóveis por UF.

### R1 — Dossiê de pessoa ou empresa (rascunho de 2026-10-07)

Pergunta que responde: **"posso fazer negócio com este CPF/CNPJ?"**

| # | Bloco | CNPJ | CPF | Temos? |
|---|---|---|---|---|
| 1 | **Resumo:** semáforo, 3 a 5 achados, leitura por IA | ✓ | ✓ | implementado no R1 (`Semaforo`, `LeituraRelatorio`); só admin |
| 2 | **Identificação** | cadastro RFB (situação, CNAE, capital, abertura, endereço, regime) | `cadastro_pf` (situação na Receita) | ✓ |
| 3 | **Vínculos societários** | QSA (sócios e administradores) | empresas em que é sócio (base RFB própria) | ✓ |
| 4 | **Processos** | TJ da UF + TRF + TRTs + STJ (polo, assunto, valor, distribuição) | idem | ✓, mas cobertura de TJ **varia por UF** |
| 5 | **Certidões** | CND federal/estadual/municipal, FGTS, CNDT, cível/criminal do TJ, TRF, STJ, MPF | CND federal, CNDT, cível/criminal do TJ, TRF, STJ, MPF | ✓ |
| 6 | **Dívidas e restrições** | dívida ativa PGFN (base própria), protestos, falência e recuperação, CADIN SP | PGFN, protestos, CADIN SP | ✓ (protestos é a mais cara) |
| 7 | **Sanções e compliance** | CEIS, CNEP, TCU, improbidade, trabalho escravo, OFAC, ONU, offshore, CVM, CARF | CEIS, CNEP, improbidade, OFAC, ONU | ✓ |
| 8 | **Proveniência** | fonte, data e comprovante de cada dado | idem | ✓ (comprovante arquivado) |

**O mercado tem e nós não temos:** score de crédito e renda presumida (bureau), lista de PEP e
mídia negativa.

**Bloco 9 — dados privados (proposta de 2026-10-07).** O pedido é usar bases privadas no
relatório, citadas como "base privada" sem nomear o fornecedor.

**Escolha inicial: Consultei** (2026-10-07; Direct Data descartada para os relatórios).
**Atualização em 08/10:** crédito integrado pela Sollos Consultas; a spec vigente do Completo usa
somente as fontes já comprovadas em [`R1 §4.4`](r1-pessoa-empresa.md). A proposta Consultei abaixo
é histórico comercial e não define a execução desta versão. Proposta comercial de 25/09/2026 para a AIVRA: API, pré-pago, sem setup nem
mensalidade, recarga mínima R$ 100, validade de 10 dias (vencida em 05/10). Site:
`iconsultei.com.br`. Original na raiz do repo: `Proposta-Consultei-AIVRA.pdf` (preços abaixo
conferidos no PDF; o `.md` irmão é OCR com erros).

| Serviço | CPF | CNPJ |
|---|---|---|
| Boa Vista + Score | R$ 2,90 | R$ 2,90 |
| Boa Vista SCPC | R$ 1,40 | R$ 1,40 |
| Boa Vista Acerta Mais Positivo | R$ 6,95 | — |
| Boa Vista Acerta Completo Positivo | R$ 7,95 | — |
| Boa Vista Define Negócio Positivo | — | R$ 7,95 |
| Boa Vista Define Limite Positivo | — | R$ 7,95 |
| Quod | R$ 3,20 | R$ 3,20 |
| Quod + Score | R$ 3,50 | R$ 3,50 |
| Quod + Renda / + Faturamento | R$ 1,29 (renda) | R$ 1,69 (faturamento) |
| Quod Cadastral | R$ 0,99 | R$ 1,29 |
| SCR + Score (Bacen) | R$ 5,90 | |
| CCF (cheque sem fundo) | R$ 1,50 | |
| CADIN PGFN | R$ 3,30 | |
| Protesto SP | R$ 0,36 | |
| Veículos por CPF/CNPJ | R$ 5,90 | |
| PEP | R$ 1,00 | |
| Bacen Sanções | R$ 1,00 | |
| Sanções OFAC, UE/Reino Unido, Brasil, Austrália, FBI, Suíça, Canadá, Offshore | R$ 1,00 cada | |

O que entra no R1: **score de crédito, renda/faturamento presumido, SCR, CCF, PEP e veículos** — as
lacunas do §R1. OFAC, ONU, offshore e PGFN já temos de graça ou mais barato (não comprar).

| Origem | Regra no relatório |
|---|---|
| **Consultei** (bureaus Boa Vista, Quod, SCR) | rotulada "base privada" e marcada como **indício**, nunca como registro oficial |
| **Skynet** (bot Telegram) | só na conta já habilitada (`advocacia.fontes_liberacao_por_conta`); o relatório **não pode** contornar esse gate |

Não nomear o fornecedor é prática do mercado. A linha que não se cruza é apresentar indício de base
privada como dado oficial. Antes de plugar: ler o contrato da Consultei sobre **revenda e
finalidade de uso** (dado de bureau costuma exigir finalidade de crédito declarada).

**Decisões do R1:** ver [`r1-pessoa-empresa.md`](r1-pessoa-empresa.md) §3 e §12.

**Bloco 9 — dados privados (proposta de 2026-10-07).** O pedido é usar bases privadas no
relatório, citadas como "base privada" sem nomear o fornecedor.

**Escolha inicial: Consultei** (2026-10-07; Direct Data descartada para os relatórios).
**Atualização em 08/10:** crédito integrado pela Sollos Consultas; a spec vigente do Completo usa
somente as fontes já comprovadas em [`R1 §4.4`](r1-pessoa-empresa.md). A proposta Consultei abaixo
é histórico comercial e não define a execução desta versão. Proposta comercial de 25/09/2026 para a AIVRA: API, pré-pago, sem setup nem
mensalidade, recarga mínima R$ 100, validade de 10 dias (vencida em 05/10). Site:
`iconsultei.com.br`. Original na raiz do repo: `Proposta-Consultei-AIVRA.pdf` (preços abaixo
conferidos no PDF; o `.md` irmão é OCR com erros).

| Serviço | CPF | CNPJ |
|---|---|---|
| Boa Vista + Score | R$ 2,90 | R$ 2,90 |
| Boa Vista SCPC | R$ 1,40 | R$ 1,40 |
| Boa Vista Acerta Mais Positivo | R$ 6,95 | — |
| Boa Vista Acerta Completo Positivo | R$ 7,95 | — |
| Boa Vista Define Negócio Positivo | — | R$ 7,95 |
| Boa Vista Define Limite Positivo | — | R$ 7,95 |
| Quod | R$ 3,20 | R$ 3,20 |
| Quod + Score | R$ 3,50 | R$ 3,50 |
| Quod + Renda / + Faturamento | R$ 1,29 (renda) | R$ 1,69 (faturamento) |
| Quod Cadastral | R$ 0,99 | R$ 1,29 |
| SCR + Score (Bacen) | R$ 5,90 | |
| CCF (cheque sem fundo) | R$ 1,50 | |
| CADIN PGFN | R$ 3,30 | |
| Protesto SP | R$ 0,36 | |
| Veículos por CPF/CNPJ | R$ 5,90 | |
| PEP | R$ 1,00 | |
| Bacen Sanções | R$ 1,00 | |
| Sanções OFAC, UE/Reino Unido, Brasil, Austrália, FBI, Suíça, Canadá, Offshore | R$ 1,00 cada | |

O que entra no R1: **score de crédito, renda/faturamento presumido, SCR, CCF, PEP e veículos** — as
lacunas do §R1. OFAC, ONU, offshore e PGFN já temos de graça ou mais barato (não comprar).

| Origem | Regra no relatório |
|---|---|
| **Consultei** (bureaus Boa Vista, Quod, SCR) | rotulada "base privada" e marcada como **indício**, nunca como registro oficial |
| **Skynet** (bot Telegram) | só na conta já habilitada (`advocacia.fontes_liberacao_por_conta`); o relatório **não pode** contornar esse gate |

Não nomear o fornecedor é prática do mercado. A linha que não se cruza é apresentar indício de base
privada como dado oficial. Antes de plugar: ler o contrato da Consultei sobre **revenda e
finalidade de uso** (dado de bureau costuma exigir finalidade de crédito declarada).

**A decidir:**
- Uma versão (completa) ou duas (essencial e completa)?
- O TJ consultado é o da UF do endereço, ou o cliente escolhe as UFs?
- Bens entram como bloco leve (SPU, SIGEF, INPI, BCB) ou ficam só no R3?
- Monitoramento mensal como adicional?
- Custo por relatório e preço por plano.

Para cada um: público · pergunta que responde · fontes obrigatórias e opcionais · leitura e semáforo ·
formato de entrega · prazo · preço por plano · custo · o que já existe e o que é novo.

## 5. Decisões

Contrato vigente do R1 e decisões de implementação: [`r1-pessoa-empresa.md`](r1-pessoa-empresa.md) §3 e §14.

## Log

- 22/12/2026 | Confirmação com o total do orçamento no Estúdio e controles próprios preservados no acesso comum.

- 20/12/2026 — O preço da busca por CPF aparece junto ao selo quando a cota acaba. A identificação por CPF já publicado continua sem custo.
- 20/12/2026 — A descoberta por nome usa a cota da conta, devolve a unidade em falha e informa o uso atualizado no reenvio do mesmo pedido.

- 2026-10-13 — Trilha de processamento no ar para admin: mapa por UF, origens por etapa, motivo de processos, achados e últimas respostas; Pest e testes de tela em claro/escuro, sem chamada paga ([`trilha-processamento.md`](trilha-processamento.md)).

- 2026-10-13 — Spec da trilha de processamento (passo 4) escrita a partir do protótipo comparativo; opção com mapa escolhida ([`trilha-processamento.md`](trilha-processamento.md)). Nenhum código alterado.

- 2026-10-11 — Corrigidos reset ao atualizar e estado inconsistente ao entrar/revisitar pelo SPA. `relatorios-estado-spa.test.mjs`: três origens (Consultas/Dashboard/Clientes), F5/Back, cinco formatos, UFs/campos, uma confirmação de compra, listeners únicos, resposta atrasada e separação de conta em 1440/390 px claro/escuro. Regressões de Consultas/Relatórios e cartórios (incluindo 320 px), núcleo SPA e 4 testes PHP/18 asserções aprovados. Blade/bundle reais com transporte simulado; prévias em `assets-privados/relatorios-estado-spa-20261011/`. Sessão local existente expirou, impedindo conferir o fluxo autenticado em produção; não criada autenticação nova nem feitas chamadas pagas.

- 2026-10-11 — Corrigidos reset ao atualizar e estado inconsistente ao entrar/revisitar pelo SPA. `relatorios-estado-spa.test.mjs`: três origens (Consultas/Dashboard/Clientes), F5/Back, cinco formatos, UFs/campos, uma confirmação de compra, listeners únicos, resposta atrasada e separação de conta em 1440/390 px claro/escuro. Regressões de Consultas/Relatórios e cartórios (incluindo 320 px), núcleo SPA e 4 testes PHP/18 asserções aprovados. Blade/bundle reais com transporte simulado; prévias em `assets-privados/relatorios-estado-spa-20261011/`. Sessão local existente expirou, impedindo conferir o fluxo autenticado em produção; não criada autenticação nova nem feitas chamadas pagas.

- 2026-10-11 — Alturas dos cards e dimensões/posição dos botões uniformizadas em `public/css/relatorios.css`. Chromium com layout Blade real e transporte simulado: 1440/1100/900/768/640/390/320 px, claro/escuro; medidas iguais nos cinco cards, sem overflow, foco/hover/desabilitado, modal e alternância de tema conferidos. Revisão visual desktop/celular nos dois temas; evidências em `assets-privados/relatorios-cards-uniformes-20261011/`, sem consultas externas.

- 2026-10-09 — Corrigido botão Compra de imóvel inerte após retorno à carga inicial de `/app/relatorios`; `tests/Frontend/consultas-relatorios-spa.test.mjs` cobre entrada direta/SPA, Voltar/Avançar e ausência de reload/erros em 1440/390 px claro/escuro, com Blade real e transporte sintético, sem chamadas pagas.

- [x] 2026-10-08 — Busca de Bens incorpora os comprovantes oficiais de todos os lotes (alvo, empresas e aprofundamentos), sem duplicar arquivos nem incluir comprovantes sintéticos/excluídos; índice e paginação incluem anexos. URL de aprofundamento visível para impressão; logo centralizada com tamanho CSS explícito no cabeçalho. PDF #5 atualizado com backup (8 comprovantes, 36 páginas), sem consultas externas ou cobrança. 32 testes/135 asserções e Pint aprovados; revisão raster do cabeçalho, imóveis e índice. PDF permanece claro; interface web não alterada e revisão no navegador desktop/celular claro/escuro não realizada.

- 2026-10-08 — Completo entregue só admin: Essencial + score/negativações PF/PJ, cadastro corroborativo e renda PF; R$ 69/1 UF + R$ 9,90 extra, crédito separado do semáforo. 173 testes/767 asserções, Pint, PDFs PF/PJ e visual Chromium desktop/tablet/mobile claro/escuro aprovados, sem chamadas pagas nem migrations. Config/cache e recarga graciosa dos três workers conferidos; evidências em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/relatorio-completo-20261008/`.

- 2026-10-08 — Spec do Completo atualizada em r1-pessoa-empresa.md §4.4 para implementação após clear: Essencial + score/negativações PF/PJ, renda PF e Quod; preço ainda proposto, fontes não comprovadas fora. Apenas documentação; Completo permanece Em breve.

- 2026-10-08 — Cards Essencial, Busca de bens e Inquilino padronizados com ícones, três benefícios, preço/UF separados e ações alinhadas; detalhes expansíveis por teclado e Completo em faixa compacta. View renderizada pelo Laravel revisada no Chromium em 1440/900/768/390/320 px nos temas claro/escuro; seleção dos três produtos, alternância de tema, foco, hover, estados desabilitados e movimento reduzido conferidos. 19 testes HTTP/111 asserções aprovados, sem chamadas pagas.

- 2026-10-08 — Somente documentos da origem nos relatórios/consultas/dossiês; três R1 existentes atualizados com textos/resultados salvos, sem reconsulta/cobrança. 35 testes aprovados (suíte de captura repetida isoladamente após interferência de schema), Pint e extração textual dos três PDFs aprovados. Revisão visual no navegador em desktop/celular claro/escuro não realizada; alteração restrita à composição dos PDFs.

- 2026-10-07 — PDF do R1 refeito como parecer de diligência com meia-capa na identidade OficialData ([`r1-pessoa-empresa.md`](r1-pessoa-empresa.md) §9).

- 2026-10-07 — Cobertura visível antes de escolher: cores por categoria e legenda com todas as UFs no mapa desktop, preservadas após seleção; até 640 px, cards de UF com cobertura por extenso e foco de teclado. Revisão Chromium claro/escuro em 1440/390/320 px, seleção/remoção e recálculo aprovados.

- 2026-10-07 — Card único reúne alvo do acervo e identificação do orçamento; seleção de cobertura trocada experimentalmente por mapa SVG com contornos IBGE, 27 siglas, teclado e remoção de UFs. Chromium claro/escuro em 1440/390/320 px e 18 testes HTTP (97 asserções) aprovados, sem chamadas pagas.

- 2026-10-07 — spec aberta com inventário conferido no código e no banco e pesquisa de mercado.
- 2026-10-07 — R1 Essencial construído e no ar só para admin ([`r1-pessoa-empresa.md`](r1-pessoa-empresa.md) §14).

- 2026-10-07 — Tela de relatórios redesenhada com vitrine, prévia do PDF, formulário em três passos e histórico responsivo; Chromium claro/escuro em 1440/768/390/320 px e 8 testes HTTP (31 asserções) aprovados.

- 2026-10-07 — Busca do alvo alinhada a Consultas (`BuscaAlvos`), com sugestões da conta, nomes aproximados, homônimos e máscara compartilhada; endpoint sem cobrança, preço protegido contra respostas atrasadas, Pint e 12 testes/59 asserções aprovados, Chromium claro/escuro em 1440/390/320 px.

- 2026-10-07 — Descoberta externa por nome antes do relatório, com fonte CPF observada, preço do catálogo, finalidade, estorno/idempotência e busca RFB gratuita de cobertura parcial; 18 testes/97 asserções, Pint e Chromium mobile/desktop claro/escuro.

- 2026-10-07 — Campo unificado conforme Consultas: lista do acervo e ação de adicionar no mesmo campo; CNPJ guarda pela ficha pública, CPF pede nome/finalidade ali e descoberta nominal alimenta essa inclusão. Chromium claro/escuro desktop/mobile e 18 testes de Relatórios e 32 das rotas compartilhadas de cadastro aprovados.
- 2026-10-07 — spec do R3 (busca de bens) escrita para execução ([`r3-busca-de-bens.md`](r3-busca-de-bens.md)).
- 2026-10-07 — spec do R4 (inquilino) escrita para execução ([`r4-inquilino.md`](r4-inquilino.md)).

- 2026-10-07 — R3 construído (admin), busca nacional, acervo próprio e estorno por UF; visual conferido, smoke SP bloqueado sem débito por caixa ONR (spec §15).

- 2026-10-07 — Tocantins incluído em “Completo” (processos e certidões): cível 1º/2º para PF/PJ e criminal 1º/2º para PF na composição do Essencial. Falência PJ com custas fica fora. Runtime PF/PJ confirmado, 10 testes/36 asserções e desktop/mobile claro/escuro validados; nenhuma emissão ou cobrança nova.

- 2026-10-07 — R3 entregue para teste manual CPF/SP pelo usuário; agente dispensado de chamada paga, instruções e bloqueio de caixa no §15 da spec.

- 2026-10-07 — Reserva MG após erro encerrada por autorização do usuário; pessoal R$ 20,46 livres, PJ R$ 76,92; R3 CPF/SP liberado para teste manual.

- 2026-10-08 — Legenda patrimonial do mapa e cards móveis; busca nominal compartilhada com Consultas com namespaces separados, sem alterar preço/contrato de Relatórios. 18 testes de tela e 17 da Busca de Bens aprovados; Chromium em 1440/390/320 px nos dois temas.

- 2026-10-08 — Pedido separado em Relatório → Alvo → Cobertura, com botões de avanço/retorno, resumo das escolhas e bloqueio até o orçamento do alvo. 18 testes/97 asserções aprovados; Chromium claro/escuro em 1440/390/320 px com chamadas simuladas, seleção de UFs, tema e preservação ao voltar.

- 2026-10-08 — Fases 4 (processamento) e 5 (PDF pronto) por pedido, “Gerar outro relatório”, histórico com acompanhamento/download e atualização dos pedidos abertos a cada 4 s, inclusive aguardando dados; respostas não interrompem outro formulário. Validação Chromium em 1440/390/320 px nos dois temas com APIs simuladas; testes de tela, cobrança e pedidos distintos sem chamadas pagas.

- [x] 2026-10-08 — GO com certidões e processos para CPF/CNPJ no mapa e cards móveis; negativas homologadas por pessoa e grau, com pendências de PJ 1º/falência/positivas e legado/SEEU explícitas. Cobertura e pendências têm autoridade na [ficha TJGO](../../provedores/tjgo/README.md).
  Validação: 29 testes/147 asserções e Pint aprovados; Blade real em Chromium, com APIs simuladas, em 1440/390 px nos dois temas para PF/PJ, incluindo alternância de tema e ausência de transbordamento horizontal. Evidências em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/tribunais/tjgo/tjgo-relatorios-20261008/`, sem chamadas pagas.

- 2026-10-08 — Busca de Bens e Inquilino padronizados pelo parecer do Essencial, com estilos compartilhados, capa própria, seções numeradas e CPF/CNPJ canônicos. 70 testes/309 asserções e Pint aprovados em ambiente isolado; revisão raster de PDFs fictícios multipágina. PDFs arquivados anteriormente conservam o arquivo original; o padrão entra nas novas gerações. PDFs permanecem claros; interface web não alterada.

- 2026-10-08 — Por solicitação do usuário, PDFs antigos da conta user_id=1 atualizados no mesmo caminho: Inquilino #4 (6 páginas) e Busca de Bens #5 (15 páginas). Preservados leitura, parecer, emissão, protocolo, cobrança e dados do pedido; somente paginas atualizada. Originais/manifestos em storage local backups/relatorios-user1-visual-20261008-051451/. Essenciais #1–#3 já usavam o padrão. Revisão visual e SHA-256 confirmados; nenhuma chamada externa ou nova cobrança.

- [x] 2026-10-08 — Busca de Bens com imóveis em fichas de matrícula/cartório/localidade/vínculo e procedência; descrição duplicada omitida. Empresas e vínculos com nome e CNPJ separados, situação/capital em campos e fontes em tabela; identificação da empresa acompanha os bens na continuação de página. 17 testes/67 asserções e Pint aprovados, revisão raster do PDF real; #5 do usuário 1 atualizado com backup, mantendo dados, leitura, emissão, protocolo e cobrança. PDF claro para impressão, sem alteração da interface web.

- [x] 2026-10-08 — Ficha de empresa/QSA compartilhada em Essencial, Busca de Bens, Inquilino PJ e demais exports com empresas (consulta pública/lote, participação e dossiês); somente dados armazenados, com documentos mascarados e distinção entre QSA não informado e vazio. 218 testes/909 asserções, Pint, render investigativo e revisão raster aprovados; cinco PDFs do usuário 1 atualizados com backup em `backups/relatorios-user1-visual-20261008-065907/`, preservando conteúdo, emissão, protocolo e cobrança. Contrato em [PDF executivo](../relatorios-pdf/pdf-executivo-redesign.md).

- [x] 2026-10-08 — Erro 500 em `/app/relatorios` corrigido: Blade compilado pertencente a root impedia escrita pelo www-data. Proprietário dos arquivos root no cache de views corrigido; GET autenticado do usuário 1 confirmado HTTP 200. Comandos Artisan operacionais devem executar como www-data para evitar recorrência.

- 2026-10-08 — Mapa de Relatórios GO atualizado para certidões e processos por PF/PJ, sem ampliar o conector processual; pendências explícitas, criminal PJ 2º permanece avulsa. 64 testes/489 asserções e Pint aprovados; Chromium 1440/390 px, PF/PJ, claro/escuro, alternância de tema, seleção e ausência de overflow/erros JS. Revisão visual aprovada; APIs de alvo/orçamento simuladas, sem novo PDF, captcha ou débito. Capturas em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/tribunais/tjgo/tjgo-relatorios-certidoes-20261008/`.

- 2026-10-08 — Preço base do Completo aprovado pelo usuário: R$ 69; spec §4.4 atualizada, implementação aguardando o próximo prompt.

### Log de 09/10/2026
- 2026-10-09 — Essencial/Completo liberados na escada ordinária e trial Empresarial aprovado.

- [x] 2026-10-10 — Vitrine compacta com Essencial/Completo primeiro, descrições por finalidade, escopo incluso em etiquetas e preço/adicionais separados; conteúdo e instruções expansíveis, atalho ao histórico. Revisão em desktop/celular e claro/escuro com dados sintéticos; fluxos preservados e 19 testes da tela aprovados.

Log: 11/10/2026 — reserva operacional discriminada e ligada aos pisos da escada; referências medidas separadas de custos desconhecidos, acordos e tetos de franquia preservados. Suíte de relatórios: 225 testes/948 asserções e Pint aprovados, incluindo reserva no piso sem desconto no emolumento; infraestrutura ainda não precificada.

### Auditoria operacional repetível — 11/10/2026

`php artisan relatorios:auditar-custos` (sempre no container) agrega por tipo quantidade de PDFs, bytes atuais, medições de CPU e IA, amostras sem medição e reservas incompletas. Não lista nomes/documentos nem altera pedidos. A opção `--medir-renderizacao` desativa IA e bloqueia HTTP no processo; mede uma renderização em memória por tipo disponível, sem arquivar PDF, alterar pedido, emitir consulta ou anexar originais. É benchmark atual limitado, não custo histórico completo.

Execução local em 11/10/2026: Essencial 3 PDFs/8.903.472 bytes, Bens 1/1.602.843, Inquilino 1/117.046; Imóvel/Completo sem amostra. Os 5 pedidos antigos não têm telemetria, portanto não são tratados como execução gratuita. Benchmark de uma renderização: CPU Essencial 1,839655 s, Bens 1,484863 s, Inquilino 0,828713 s; duração 2,911/2,017/0,832 s. Não há tarifa de infraestrutura para converter CPU/disco em R$. Resultados agregados em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/relatorios-salvaguardas-20261011/relatorios-auditoria-renderizacao.json`.

Retenção: `RetencaoRelatorio::avaliar` calcula a política, sem excluir nem persistir arquivos. Primeira adoção concede 6 meses, inclusive ao acervo antigo; assinatura paga observada suspende expiração. Ao observar Gratuito após pago, a data é o máximo entre término dos 6 meses e 90 dias desde essa primeira observação, sem renovar a janela a cada varredura. Nova assinatura suspende a expiração novamente. Integração com arquivamento, varredura e avisos ainda pendente.

Log: 11/10/2026 — auditoria operacional somente leitura executada, CPU local dos tipos disponíveis medida com IA/HTTP desligados; cálculo de datas de retenção implementado, sem exclusão real. Custos de infraestrutura permanecem desconhecidos.

Log: 11/10/2026 — `relatorios:retencao` simula vencimentos sem mutação; `--registrar` persiste prazos sob trava e preserva composição financeira, sem excluir PDFs. Registro integrado à conclusão de todos os tipos e varredura diária às 03:30. Simulação real: 5 PDFs em contas com assinatura paga ativa, nenhum vencido. Dois testes/11 asserções e Pint aprovados para estabilidade dos prazos, modo de simulação, preservação financeira e manutenção do arquivo. Exclusão de vencidos e avisos de prazo na interface ainda pendentes.

Validação da integração de retenção em 11/10/2026: suíte de relatórios 227 testes/959 asserções aprovada; Pint aprovado. Reinício gracioso solicitado após validação. Nenhuma exclusão de PDF executada.

Log: 11/10/2026 — expiração implementada por `relatorios:retencao --excluir-vencidos`, com modo padrão ainda somente simulação e scheduler ainda somente `--registrar`. Exclui apenas `.pdf` consolidado no prefixo privado `arquivos/{user_id}/`, rejeita caminho alheio/compartilhado, registra intenção antes de apagar e mantém lápide/data/caminho original na composição. Reconfere plano/prazo antes de excluir; originais em `comprovantes/` e lançamentos financeiros preservados. Download deixa de oferecer PDF após expiração; API expõe prazo e estado expirado. Não executado em arquivos reais; ativação diária da exclusão aguarda avisos na interface e validação final.

Validação da expiração em 11/10/2026: 229 testes/969 asserções da suíte de relatórios e Pint aprovados. Nenhuma exclusão em disco de produção, scheduler preservado em modo de registro.

Log: 11/10/2026 — avisos de retenção/expiração validados em 1440/390 claro/escuro com dados simulados; teste da página 19/111 asserções e regressão de download expirado 1/9 aprovados, Pint aprovado. Rotina diária ativada `relatorios:retencao --registrar --excluir-vencidos` às 03:30. Registro real: 5 PDFs sem prazo por assinatura paga ativa, zero vencidos/excluídos; views limpas e reinício gracioso solicitado. Não houve emissão/chamada paga/exclusão real. Apuração monetária de infraestrutura ainda pendente.

Log: 11/10/2026 — auditoria corrigiu reserva operacional multiplicada indevidamente pelas empresas aprofundadas: custo das fontes continua por empresa, reserva de montagem/IA/guarda do PDF fica somente no pedido pai. Suíte de aprofundamento 7 testes/36 asserções e Pint aprovados. Decisão comercial de reserva provisória R$ 1 por PDF versus aguardar tarifa de infraestrutura foi solicitada ao usuário e permanece sem resposta; nenhum valor provisório foi ativado.

### Medição dos cinco tipos com anexos — 11/10/2026

| Relatório | PDFs reais | CPU / duração local (s), todas as amostras | PDFs armazenados (bytes, total do tipo) | PDFs + vinculados únicos (bytes) | IA em R$ |
|---|---:|---|---:|---:|---|
| Essencial | 3 | 3,615887–6,872405 / 4,453–7,063 | 8.903.472 | 26.607.539 | Histórico desconhecido |
| Completo | 0 | Sem amostra | Sem amostra | Sem amostra | Sem amostra |
| Busca de Bens | 1 | 3,476350 / 3,547 | 1.602.843 | 8.235.568 | Histórico desconhecido |
| Compra de Imóvel | 0 | Sem amostra | Sem amostra | Sem amostra | Matrícula isolada Gemini: 0,0459 histórico / 0,060349 recalculado; 15 testes GPT: 0,0284–0,0589 |
| Inquilino | 1 | 0,812874 / 0,872 | 117.046 | 1.269.627 | Histórico desconhecido |

Armazenamento global: **174 caminhos únicos / 36.112.734 bytes**; deduplicação entre pedidos/tipos, não somar a coluna por tipo. Inclui caminhos locais existentes nos resultados/composição/leituras, exclui banco/logs e originais sem referência. Cinco PDFs sem telemetria histórica de IA: zeros de soma no JSON não significam gratuidade.

Análise atualmente configurada e única matrícula comprada usam `gemini-3.6-flash`. Tarifa Standard vigente: US$0,75 entrada/3,75 saída por milhão incluindo thinking ([Google](https://ai.google.dev/gemini-api/docs/pricing), até 31/12/2026); tarifa específica corrigida em `config/cartorio.php`. Matrícula: 4.461/2.088 tokens, 17,1 s; R$0,0459 histórico preservado, equivalência atual R$0,060349 com câmbio configurado 5,40 (estimativa, não fatura). Matrícula atualmente configurada `gpt-6-luna`, duas leituras. Tarifa Standard US$0,10/0,50 ([OpenAI Docs](https://developers.openai.com/api/docs/models/gpt-6-luna)). Não extrapolar tokens Gemini para GPT.

**Testes GPT recuperados do ledger:** 15 registros pagos `openai` / `responses/gpt-6-luna` / `leitura_matricula` / origem `smoke`, em 09/10 02:25–02:40 UTC: total R$0,7212, mínimo R$0,0284, máximo R$0,0589, média R$0,04808. São execuções de teste existentes; nenhum `relatorio_imovel` entregue. O código registra uma linha por execução, somando as leituras paralelas, mas o ledger histórico não guarda tokens, número de leituras ou snapshot da configuração: não atribuir a cada linha a configuração atual nem tratar o máximo observado como teto. O log da feature de matrícula registra teste duplo por R$0,03–0,06; evidência agregada somente leitura em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/relatorios-salvaguardas-20261011/relatorios-custos-ledger.json`. Reserva de R$0,07 preservada como referência conservadora entre as amostras disponíveis; suficiência integral continua pendente.

O comando mede montagem com anexos disponíveis, CPU PHP **e filhos terminados** (Poppler), sem IA/HTTP/persistência. Inclui dados e montagem, exclui filas/origens; duração pode incluir contenção local. `--todas-amostras` ampliou a medição aos cinco pedidos existentes, com tamanho deduplicado por pedido e faixa observada; não é teto futuro. Completo e Imóvel preparados no comando sem inventar amostra. Novas montagens incluem CPU de filhos na telemetria. Evidência atual: `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/relatorios-salvaguardas-20261011/relatorios-custos-todas-amostras.json`; substitui para a apuração atual o benchmark de uma amostra/sem anexos anterior.

Infraestrutura: usuário confirmou **R$196,99 por mês**, Hostinger KVM4, em 11/10/2026. Host confirma 4 vCPU e filesystem de 211.157.901.312 bytes, livres 81.065.107.456 nesta leitura; capacidade comercial 200 GB. Oferta pública KVM4 de R$59,99 promocional/R$149,99 renovação ([Hostinger](https://www.hostinger.com/br/servidor-vps)) depende de prazo e não substitui o valor pago informado. Rateio fixo por relatório exige volume mensal e uso dos demais produtos. Assinaturas sem prazo fixo exigem horizonte explícito de guarda, não promessa vitalícia.

Conversão inicial com custo informado, mês de 30 dias e 200 GB decimais:

| Tipo | CPU medida × taxa de capacidade (R$), por pedido | Guarda de arquivos vinculados por pedido por 6 meses (R$) |
|---|---:|---:|
| Essencial | 0,00006870–0,00013057 | 0,03093282–0,07317394 |
| Completo | Sem amostra | Sem amostra |
| Busca de Bens | 0,00006605 | 0,04866974 |
| Compra de Imóvel | Sem amostra | Sem amostra |
| Inquilino | 0,00001544 | 0,00750311 |

CPU: 196,99/(4 × 30 × 86.400) = R$0,000018999807 por CPU-s de capacidade. Disco: 196,99/200.000.000.000 = R$0,00000000098495 por byte-mês. **São duas referências independentes, cada uma atribui 100% da fatura a um recurso; não somar como custos reais.** Guarda usa tamanhos deduplicados por pedido, e 6 meses é cenário de comparação, não a retenção contratual de todos os usuários; originais preservados podem sobreviver ao PDF. Custos reais de IA da análise/backup e rateio do gasto fixo/ociosidade permanecem pendentes. Evidência calculada atual: `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/relatorios-salvaguardas-20261011/relatorios-infraestrutura-todas-amostras.json`. Não ativada reserva comercial baseada em rateio arbitrário.

Comparação pedida pelo usuário: OVH VPS-4 anunciado com 8 vCPU/24 GB/200 GB NVMe e backup diário incluído, a partir de US$23,37/mês ([OVH](https://us.ovhcloud.com/vps/)). O link oficial do configurador usa `pricing=upfront12`: preço de referência com pagamento antecipado de 12 meses, não comprovado para contratação mensal. Ao câmbio **ilustrativo** 5,40, R$126,20/mês antes de encargos; economia ilustrativa de R$70,79/mês contra KVM4, sujeita à região, condições e checkout. Migração exige validar x86_64, IP/latência e desempenho dos robôs. Hetzner CX43 consultado tem 160 GB e disponibilidade não confirmada; não equivale diretamente aos 200 GB da KVM4. Não contratado nem migrado servidor.

Backup local confirmado **só do banco**: 251 MiB, 1.311 objetos, 11/10 02:30 São Paulo, sem PDFs. Script offsite prevê uma cópia dos arquivos no Hetzner sem apagar removidos: espaço adicional potencial mínimo de 36.112.734 bytes para o conjunto atual deduplicado, excluindo banco/logs/histórico. **Não é espaço remoto medido**: logs de 10 e 11/10 mostram `Permission denied (publickey)`. Cópia atual, capacidade e preço remoto não comprovados; runbook corrigido em `docs/operacao/backup-restore.md`. Não disparada sincronização/remediação.

Reserva atual: `backups` separado, `null` enquanto desconhecido. Referência de matrícula recalculada para R$0,07 nos novos pisos da escada, com pendência expressa `ia_matricula_modelo_atual`; supera a referência antiga R$0,05 mencionada acima. Nenhum R$1 provisório ativado; pedidos/ledger antigos, acordos, franquias e emolumentos preservados. Suficiência não comprovada. KVM4 já tem valor e período confirmados; faltam custo/capacidade e cópia atual do Hetzner, rateio fixo, tokens da análise e amostras de relatório Completo/Imóvel. Medições futuras ficam prontas sem novas chamadas pagas de descoberta.

- [x] Medir montagem com anexos onde há amostra e deduplicar arquivos vinculados.
- [ ] Completar conversão monetária e amostras IA atuais; validar suficiência das reservas.

Log: 11/10/2026 — Auditoria com anexos/CPU de filhos e storage deduplicado; tarifa Gemini específica e reserva corrigidas, backups separados. KVM4 com mensalidade informada pelo usuário; offsite com falha de autenticação. Sem chamada paga, mensagem externa ou alteração de UI.

Validação: 272 testes/1.120 asserções de Relatórios + Cartório aprovados em banco isolado; Pint aprovado. Evidência em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/relatorios-salvaguardas-20261011/relatorios-custos-tests.log`. Nenhuma UI alterada. Configuração efetiva do app atualizada; os custos monetários pendentes não foram preenchidos com estimativas comerciais.

Telemetria v2: novas montagens separam `execucao_segundos` (inclui IA) de `ia_texto_segundos` e `montagem_segundos` (fase local após subtrair IA). Ausência de duração de uma chamada solicitada deixa montagem desconhecida, em vez de converter espera em processamento. CPU continua tempo efetivamente consumido pelo PHP e filhos. Registros v1 não foram reinterpretados nem regravados. Revalidação somente leitura confirmou as mesmas cinco amostras e 174 arquivos; nenhum relatório novo disponível. KVM4 mensal informada pelo usuário; monetização integral ainda depende de rateio e custo/cópia remota.

Log: 11/10/2026 — Separação da duração de IA na telemetria local validada: 25 testes/116 asserções e Pint aprovados, sem chamadas pagas. Evidência em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/relatorios-salvaguardas-20261011/relatorios-tempo-ia-tests.log`; nenhuma mudança de UI.

Log: 11/10/2026 — Usuário confirmou KVM4 R$196,99 mensal; referências de capacidade calculadas por tipo com limites de rateio explícitos. Alternativa OVH pesquisada com condição anual antecipada; acesso administrativo ao backup Hetzner também recusou a chave, sem medição remota possível. Sem chamadas pagas/contratação/migração; suficiência integral ainda pendente.

Log: 11/10/2026 — Apuração ampliada a todas as cinco amostras; custo de 15 testes GPT recuperado do ledger e separado de relatórios entregues. 25 testes/122 asserções e Pint aprovados (`relatorios-ledger-tests.log`); nenhum pedido/ledger/PDF alterado pela auditoria, nenhuma IA paga executada. Faixa de guarda e CPU substitui referência de uma amostra; ausência de tokens históricos e falha offsite permanecem explícitas.

### Auditoria final das salvaguardas — 11/10/2026

- Cobertura/compensação: regra antes da compra, snapshot de blocos, negativa distinta de ausência, compensação proporcional/idempotente com custos pagos preservados e conciliação pendente quando há custo desconhecido; implementado e validado localmente.
- Cartório: intenção/protocolo existente, recusa anterior ao ato, pagamento ambíguo sem estorno antecipado, serviço separado, documento tardio/apos estorno sem recobrança e reembolso confirmado por administrador; implementado e validado localmente, sem homologação de nova emissão paga.
- Operação: telemetria de CPU/bytes/tokens, auditoria somente leitura de todos os pedidos existentes e ledger de testes GPT, reserva discriminada nos pisos com referência medida e acordos preservados; reserva de PDF não multiplicada por empresas. KVM4 R$196,99/mês confirmada; custo integral depende da IA da análise, rateio fixo e backup remoto. Reserva provisória R$1 não ativada.
- Retenção: registros na entrega e diariamente, prazos/expiração na UI, originais/financeiro preservados e agendamento às 03:30 America/Sao_Paulo; validado com dados simulados/disco de testes. Registro real dos 5 PDFs atuais sem vencimento/exclusão.

Suíte conjunta das salvaguardas: 234 testes/995 asserções aprovados; revalidações da apuração registradas acima. Sem chamadas pagas novas. Os contratos R1/R2/R3/R4 foram corrigidos contra a implementação atual. Apuração integral ainda depende dos dados especificados na seção de medição; R$1 permanece sem ativação. Evidência da suíte em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/relatorios-salvaguardas-20261011/relatorios-auditoria-final-tests.log`.

Log: 12/10/2026 — Ressalva criminal TJMS exige certidão complementar SEEU; fonte processual existente não substitui documento oficial. Viabilidade e pendência de acesso no [CNJ](../../provedores/cnj/README.md).

Log: 12/10/2026 — TJMS PF cível/criminal liberadas após emissão/PDF reais; ressalvas de eproc/SEEU no catálogo e PDF consolidado. Dados obrigatórios por modelo e entrega posterior pelo lote preservados. SEEU complementar segue pendente.
