---
status: em-andamento
atualizado: 2026-12-24
owner: OficialData
tags: [produtos, consulta-cnpj]
---

# Compliance / Consulta CNPJ

- [x] 22/12/2026 | O [histórico por identificador](historico-por-identificador.md) aceita o e-mail completo de Outros Alvos no Estúdio.

- [x] 20/12/2026 — Os cartões e as buscas de identidade, inclusive ao associar um CPF novo, mostram uso, limite e período no selo de [cota da fonte](../../plataforma/camada-consultas/cota-diaria.md#consumo-nas-telas). A revisão separa as unidades previstas por cota e o valor a pagar. Para uma busca por nome, o retorno atualiza o uso antes de outra consulta.

## Monitoramento no Estúdio

- [x] 22/12/2026 | Em `/app/monitoramento?estudio=1`, o titular administrador vê a carteira, os avisos por ocorrência e o limite editável. Acompanhando conta as fichas ativas e pausadas. Por Mês soma as ativas com 30, 4, 2 ou 1 verificações para a cadência diária, semanal, quinzenal ou mensal. A renovação segue a validade. O saldo previsto é a diferença para o limite. O freio de consumo continua considerando o gasto efetivo do ciclo.
- [x] A lista usa ícones com o nome de cada fonte, busca por nome ou documento, inclusive CNPJ alfanumérico, e filtros com contagem. Pausados ficam sem custo e sem próxima data. A ação **Acompanhar Pessoa ou Empresa** fica fixa embaixo no celular e abre a gaveta na mesma página.

**O Que Mudou** reúne os alertas da Central pelo ciclo, o vencimento na janela de `AvaliarMudancaSituacao` e novos títulos em `protestos.registros`, inclusive com a situação ainda positiva. A primeira resposta serve de referência. Falhas não apagam a referência. A data é exclusivamente `data_protesto`. Quando ausente ou inválida, aparece **Data Não Informada pela Fonte**. O horário de detecção usa São Paulo.

**Marcar como Visto** usa `POST /app/monitoramento/assinatura/{id}/visto/{mudanca}` com assinatura relativa, autorização da conta e registro idempotente em [`monitoramento_leituras`](../../plataforma/schema.md). A leitura pertence ao usuário e preserva a ocorrência no histórico. Como a reemissão atualiza a mesma linha em `certidoes`, a leitura de um vencimento de renovação também guarda a fonte, a situação, a validade e o instante encontrados pelo servidor. O estado da Central continua independente.

- [x] 22/12/2026 | A gaveta menor abre pela linha da carteira ou pelo cartão da ocorrência. O cabeçalho identifica o alvo. As duas colunas mostram situação, frequência, próxima e última verificação e custo mensal. As datas das verificações seguem o horário de São Paulo. **O Que Verificamos** usa a resposta disponível por fonte, distinguindo a primeira leitura, a falta de resposta e a validade da certidão. No **Histórico**, o aviso aberto fica destacado e a data do protesto acompanha o valor.
- [x] **Pausar** e **Retomar** usam as rotas da assinatura. Para várias renovações no mesmo alvo, a escolha da certidão determina a assinatura. A gaveta bloqueia novo envio até a resposta, inclusive depois de fechar e reabrir.
- [x] 24/12/2026 | **Acompanhar Pessoa ou Empresa** abre a gaveta única de Adicionar no modo acompanhar, com as etapas Adicionar, Escolher e Pronto. O campo reconhece CPF e CNPJ como na gaveta e lista as Pessoas da conta. A resolução pela `PontePessoaEstudio` acontece só na confirmação. Uma conta sem empresa própria também acompanha, e o CPF novo pede o motivo no mesmo cartão da gaveta, já com o último motivo usado. A ficha da pessoa leva direto ao Escolher.
- [x] **Escolher** mostra a cadência, as fontes monitoráveis para o documento e a projeção por mês no rodapé canônico. O servidor recalcula o preço do conjunto e o limite com a carteira atual. **Alterar Limite** usa o mesmo formulário do painel e volta para a seleção. Recusas de fonte aparecem na gaveta com o motivo.
- [x] **Salvar Mudanças** usa `alterarFrequencia` para manter o histórico da assinatura individual. O **Mudar o Que Acompanhar** da gaveta de detalhes abre o Escolher sem as etapas. Grupos e renovações continuam com suas ações na carteira. A contratação usa `criarAssinatura`, trava a conta durante a confirmação e agenda a primeira verificação para a próxima varredura das 04:00 UTC (01:00 de São Paulo). Até ela rodar, a linha fica **Verificando**. A contratação antiga, com a primeira verificação depois de um ciclo, continua **Ativo**. **Pronto** mostra a agenda prevista e **Ver na Lista** localiza o acompanhamento sem navegação. A rotina cobra por verificação conforme o contrato vigente.

- [x] 20/12/2026 | A lista e o detalhe usam a [identificação de fichas](../../plataforma/design-system/README.md#identificação-de-fichas-no-estúdio) por CPF ou CNPJ. Grupos mantêm o símbolo coletivo. Somente CNPJs entram no custo do grupo.

- [x] 24/12/2026 | O painel lê só os ciclos dos últimos 90 dias (`monitoramento.estudio.janela_dias`, sem env). Antes da janela entra apenas o último ciclo de cada assinatura, como base da comparação de títulos e da última leitura de cada fonte, sem voltar ao histórico. Histórico e avisos não vistos mais velhos saem da tela. Quando há ciclos anteriores, o fim do **Histórico** mostra **Mostrando os Últimos 90 Dias**. Com 50 assinaturas e 2 anos de ciclos diários, a abertura caiu de 405 consultas ao banco e 19 s para 86 consultas e 2 s.

A carteira busca a última execução datada de cada assinatura em lote, inclusive erros. A fila de atenção original compara os dois ciclos de sucesso mais recentes e mantém a janela de 45 dias. Renovações usam alvo, produto e conta. [Medições dos seis painéis](../../plataforma/sidebar.md#desempenho-dos-painéis-do-estúdio).

Log de 22/12/2026 | Carteira, prévia de carregamento, alteração do limite e baixa individual dos avisos em `EstudioMonitoramentoTest` e `estudio-monitoramento.mjs`.

Log de 22/12/2026 | Detalhes com histórico por ocorrência, pausa e retomada em `estudio-monitoramento.mjs`. Controle de reenvio e erros em `estudio-paineis.mjs`.

Log de 24/12/2026 | Janela de 90 dias em `EstudioMonitoramentoTest`: o título de 91 dias sai, o de 89 fica e o recorte aparece no Histórico.

Log de 24/12/2026 | CPF e CNPJ na gaveta única, motivo, orçamento mensal, acima do limite, recusa, duplo clique, edição e lista atualizada em `EstudioMonitoramentoTest` e `estudio-monitoramento.mjs`, nos dois temas a 1440 e 390.

## Atalhos de certidões do Estúdio

- [x] 22/12/2026 | A [ponte do Estúdio](../investigacao/README.md#pessoa-e-registro-da-consulta) usa a mesma regra de identidade da consulta avulsa e liga as fichas só ao confirmar o pedido.

- [x] 20/12/2026 — Para um alvo e uma CND, a seleção explícita do [Estúdio](../investigacao/README.md) preenche a UF da estadual ou UF e município da municipal na revisão. O usuário pode alterar a escolha antes de executar.

## Ordem da consulta avulsa

- [ ] 07/12/2026 — Implementar o [plano para escolher consultas antes dos alvos](plano-consultas-antes-dos-alvos.md), com os cinco atalhos na seleção de fontes.

## "CPF pelo nome" não se oferece a alvo que já é CPF: 26/11/2026

Pedido do Felipe (conversa 50 da Clara): "diversas vezes investigo a pessoa e vem essa fonte CPF pelo nome completo
quando já tem o CPF". Na etapa de fontes o alvo é sempre um documento, então para pessoa física a busca que ACHA o
CPF não aparece; para empresa continua (o CPF do sócio pelo nome). A regra é de OFERTA e mora em
`App\Support\Consultas\DescobreDocumento`, usada pelo catálogo desta tela (`data-tipos-pessoa` e
`data-tipos-planejados` do cartão) e pela Clara (roteiro, catálogo e cesta). O contrato da fonte
(`BuscaCpfPorNomeFonte::aceitaPessoa`, PF e PJ) não mudou: API e canvas a usam com o documento do alvo e o nome de
outra pessoa. Teste: `tests/Feature/Consulta/OfertaCpfPeloNomeTest.php`; conferido no Chrome headless com render da
branch (alvo PF: cartão some, demais fontes de pessoa seguem; alvo PJ: aparece), claro e escuro.

## Matriz e filiais pelo radical do CNPJ: 25/11/2026

- [x] Botão "Ver matriz e filiais" (etapa Alvos, ficha do cliente/participante, resultado da busca nacional): lista grátis, o cliente marca quem vira alvo, filial entra como participante da empresa; fonte que vale para a raiz roda uma vez; busca nacional de vários CNPJs em sequência. Pedido de cliente. [Spec e log](filiais.md).

## Busca nacional no histórico — 23/11/2026

- [x] Linha da busca processual nacional no Histórico diz o que é (badge "Busca nacional", "N pesquisas") e conta cada pesquisa nos números da tela do lote (com processo · sem processo · inconclusivas · não responderam · na fila); menu com "Ver cada pesquisa" (`?visao=completa`). Desenho e regra: [`plataforma/api/busca-processual-nacional.md` §12](../../plataforma/api/busca-processual-nacional.md).

Log: 23/11/2026 — Pedido do Felipe sobre o lote #1170 (antes "Avulsa · 103 fontes", origem crua "consulta", "4 irregulares"). Teste em `tests/Feature/Consultas/HistoricoBuscaNacionalTest.php`; captura headless claro/escuro em 1440 e 390 px.

## Limite de fontes por consulta — 23/11/2026

- [x] Teto único em `ConsultaController::MAX_FONTES_POR_CONSULTA` (80), usado no `executarFontesUmaVez` e no `salvarPlano` e exposto à tela em `data-max-fontes`. A tela confere antes de enviar (antes das pendências e do Pix) e abre o modal "Limite de fontes atingido" dizendo quantas desmarcar. O servidor responde em português (`mensagensSelecaoFontes`), porque o locale é `en` e o 422 chegava cru: "The fontes field must not have more than 80 items." sob o título genérico "Não foi possível continuar".

Log: 23/11/2026 — Aviso de limite traduzido e com título próprio; teste em `tests/Feature/Advocacia/LimiteFontesPorConsultaTest.php`. Modal conferido em Chrome headless, 1366/390 px, claro e escuro, com transporte interceptado e sem cobrança.

## Cards da seleção de fontes — 17/11/2026

- [x] Busca processual nacional é card COMUM (19/11/2026): primeiro da grade, mesmo markup e seleção dos demais, entra no `fontes[]` com a chave `busca_processual_nacional`. O servidor a separa do lote comum (`ConsultaController::calcularCustoFontes` soma o preço único por alvo; `executarComBuscaNacional` dispara `DispararBuscaNacionalWeb` por alvo no mesmo Consultar agora, exige finalidade LGPD e recusa monitoramento). Sem botão nem `confirm` próprios; fora do modo monitoramento.
- [x] Todos os cards de fonte exibem badge Ordinária/Extraordinária ao lado do status, conforme `ordinaria` do catálogo (`EscadaPlanos`); repasses levam badge Emolumentos. Busca nacional exibe Ordinária desde 19/11/2026 (usa uma unidade da cota quando disponível). Selos quebram linha quando necessário e a classificação permanece ao selecionar a fonte.
- [x] Chromium em 1440/390/320 px, claro/escuro, com Blade e assets reais, dados sintéticos e transporte interceptado: grade, rótulos, busca, foco/hover/desabilitado, confirmação e alternância de tema. Regressão de cota cheia/parcial/cartório/ausente aprovada em desktop/celular nos dois temas.

Log: 19/11/2026 — Busca nacional virou card comum selecionável, primeiro do catálogo, e pode compor plano salvo (`salvarPlano`/`presets` aceitam a chave pelo gate do ator; preço via `CatalogoFontesAvulsas::precoPreset`). O card sintético declara `tipos_pessoa_planejados` PF/PJ: lista vazia faz o JS esconder o card. Desenho igual ao das ordinárias: preço fora da cota riscado (`PrecoBuscaNacional::precoForaDaCota`, R$ 3,90 avulso / R$ 2,90 integrador) + "R$ 0,00 na cota", e rodapé Integração direta (os 106 tribunais saem por caminho próprio). Teste em `tests/Feature/Consulta/BuscaNacionalConsultasTest.php`.
Log: 17/11/2026 — Busca nacional integrada visualmente ao catálogo e classificação comercial exposta nos cards. Capturas em `assets-privados/consulta-cards-20261117/`; revisão headless, sem sessão real de cliente, consulta externa ou cobrança.

Log: 17/11/2026 — Classificação convertida em badge junto do status, a pedido do usuário; revisão Chromium em 1440/390/320 px nos dois temas, incluindo alternância e seleção. Capturas em `assets-privados/consulta-cards-badges-20261117/` com dados sintéticos e transporte interceptado.

## Filtros do histórico — 14/11/2026

- [x] Campos com rótulos permanentes, datas De/Até, controles de 44 px e busca explícita; filtros permanecem visíveis no celular.
- [x] Resultado vazio diferencia ausência de histórico de busca sem correspondência e oferece limpar filtros.
- [x] Busca por nome de cliente/participante, contexto salvo e CPF/CNPJ com ou sem máscara; nomes ignoram caixa e acentos. Comparação do ID usa cast explícito para texto no PostgreSQL.
- [x] Atualização automática após 350 ms de digitação, troca de situação/datas, paginação e limpar sem perder foco; respostas antigas são descartadas. Seletor legado de produtos/kits removido da tela.
- [x] Validação dos filtros em Chromium nos temas claro/escuro, 1440/390 px, com HTML Blade e assets reais, dados sintéticos e transporte interceptado; sem overflow. Não equivale a sessão autenticada real de cliente.

Log: 14/11/2026 — Busca funcional por alvo e filtros automáticos; 20 testes/89 asserções de busca, isolamento entre contas e desfechos. Capturas em `assets-privados/historico-filtros-20261114/`. Links antigos com `plano_id` continuam aceitos pelo backend; nenhuma alteração no catálogo.

## Legibilidade do lote 1135 — 13/11/2026

- [x] Índice da mesa não comprime a altura das fontes: nomes longos e resultado ocupam linhas próprias, sem sobreposição.
- [x] Resultado explícito “Sem processos” recebe visto verde na mesa, índice e Panorama; falha/indeterminação preserva atenção. Alteração visual, sem mudar classificação persistida ou cobertura.
- [x] Organizar com a equipe, Monitorar esta seleção e Monitorar processos encontrados ficam na mesma linha, sem quebra dos rótulos; celular usa rolagem horizontal local. Consultar novamente permanece na mesma barra.

Log: 13/11/2026 — Chromium com renderização dos dados reais do lote 1135 em transação somente leitura e cache em memória; 1440/390 px × claro/escuro, sem sobreposição ou overflow da página, ações alinhadas e abertura de equipe conferida. Capturas em `assets-privados/lote1135-revisao/`. Transporte externo bloqueado; prévias de comprovantes não validadas nesta captura.

## A cota aparecia no card e sumia na hora de pagar — 04/11/2026

O catálogo (etapa 1) já marcava **Incluso** na consulta coberta pela cota desde 17/10, mas a etapa 3
continuava imprimindo o preço de tabela em cada linha e o Resumo mostrava "Preço por alvo" cheio ao
lado de um Total menor — uma conta que não fecha na tela, lida como "vou pagar por isso". O número
nunca esteve errado: `calcularCustoFontes` já aplicava a cota com a MESMA leitura do débito
(`ExecutarLoteAvulsoService::aplicarFranquia`, que só lê). O que faltava era a resposta DIZER quais
fontes foram cobertas — ela devolvia só `franquia_celulas_cobertas`, uma contagem, e o
`consulta-fontes.js` a ignorava inteira (o próprio comentário admitia "sem consumidor na tela").

- [x] Para um único alvo com cotação exata, `calcular-custo` inclui `precos_por_fonte_reais`.
  O mapa reúne os valores finais por chave após cota e descontos. A Busca Nacional aparece
  no mesmo mapa. No pedido misto, a soma corresponde a `custo_total_reais` e o lote comum
  continua validando só `total_lote_reais`. A CND estadual em várias UFs conserva o resumo por UF.
- [x] Resposta de `POST /app/consulta/nova/fontes/calcular-custo` ganha `franquia_por_fonte`
  (`chave`, `alvos`, `onr`) e `franquia_valor_coberto_reais`. O valor é **medido** (total antes ×
  depois da cota), nunca reconstruído de preço de tabela: cartório coberto segue pagando emolumento
  + taxa do degrau, então "preço cheio × células cobertas" anunciaria economia inexistente.
- [x] Revisão: linha coberta sai com o preço **riscado** e `incluída no plano` ao lado; cota que
  acabou no meio do lote vira `incluída em N de M`. Cartório na cota **não** se risca e lê
  `na cota · emolumento + taxa` — a cota ali abate a nossa taxa, não o dinheiro do cartório.
- [x] Resumo: linha `Incluído no plano (N consultas) −R$ X` entre o preço por alvo e o Total, que é
  o que fecha a conta na tela.
- [x] Cota conferida é **esquecida** a cada mudança de seleção (`esquecerCota`), pelo mesmo motivo
  do preview do ciclo: quem decide o que cabe na cota é o servidor, e prometer inclusão com a
  resposta velha é pior que mostrar o preço cheio.

Log: 04/11/2026 — `tests/Frontend/consulta-cota-incluida.test.mjs` (Blade real, catálogo real,
transporte interceptado) aprova cota cheia, parcial, cartório e ausente em 1440/390 px × claro e
escuro; capturas em `storage/app/evidencias-frontend/consulta-cota-incluida/`. Sem consulta externa
e sem cobrança. Pint aprovado; as falhas de `PrecoPreviewIgualCobradoTest` e `FranquiaNaTelaTest`
são as da `tests/linha-de-base.txt`, anteriores a esta mudança.

## Cobertura real de TJAM e TJCE — 02/11/2026

O vazio de PF virou pergunta de cobertura, e a resposta vale para **CNPJ**, que é o que se vende hoje
nessas fontes. Método: pegar CNJ recente publicado pelo próprio tribunal no DJEN e **ler por
número** — caminho que não depende de descoberta. R$ 0, sem emissão.

- [x] **TJAM — a base responde só pela origem 0001.** Dois números de origem 0001 reconhecidos (um
  deles em segredo de justiça, o que também prova presença na base) e **0 de 5** fora dela (origem
  1000 e comarcas do interior). Em 300 publicações recentes do tribunal, a origem coberta é
  **9,3%**; a origem 1000 sozinha é 58%. Não existe fonte PJe do TJAM, então o resto do acervo não é
  alcançável nem por descoberta nem por número.
- [x] **TJCE — 1º grau partido em dois acervos.** Processo de 2026 da 1ª Vara Cível de Fortaleza foi
  lido pelo PJe; um de 2012, da mesma vara, pelo e-SAJ. Por número o tribunal está coberto, porque o
  `TribunalRouter` troca de sistema sozinho. Por **documento**, não: o PJe do CE não declara busca
  por documento, então a varredura fala só com o e-SAJ.
- [x] Restrição declarada onde o cliente decide: `limite` do kit (que alimenta o PDF do dossiê) e o
  **card do catálogo**, em nota âmbar — `catalogo_fontes.tjam_esaj_*` e `.tjce_esaj_primeiro_grau`,
  com os números da medição. Até aqui essas três fontes não tinham entrada de catálogo e o card saía
  sem descrição nenhuma.
- [x] **Nada foi pausado nem repreçado.** Manter, repreçar ou pausar o TJAM é decisão comercial;
  o que mudou é que a limitação deixou de ser invisível.

Log: 02/11/2026 — Medição por leitura de número, R$ 0: 7 corridas no AM e 2 no CE. Sem teste novo —
a mudança é de texto declarado, não de comportamento; `php -l` nos dois configs e `config:cache` nos
seis containers, com workers reiniciados. Três frentes abertas no backlog: fonte PJe do TJAM,
descoberta documental no PJe do TJCE e repetir o teste nos tribunais com mais de um acervo.

## PF em 14 estados e a assimetria do TJMS — 02/11/2026 (rodadas 3 e 4)

- [x] PF saiu de 3 para **14 estados** no dia (AC AL CE DF GO MG MS MT PR RJ RS SC SE SP), com
  **20 fontes vendáveis** (21 declaradas; TRF1 fora pela saúde automática). No dossiê judicial, PF
  passou a 84 fontes em 16 escopos — praticamente o alcance de PJ, que tem 84 em 17.
- [x] Mais **5 fontes** em CPF: `tjms_esaj_segundo_grau` (3 autos, um deles o do DJEN),
  `tjms_esaj_primeiro_grau` (26 declarados, 25 na página 1), `tjpr_projudi_primeiro_grau` (46/20),
  `tjpr_projudi_segundo_grau` (40/20) e `trf4_processos_primeiro_grau` (1 auto, laço fechado), esta
  valendo para PR, RS e SC. PF chega a **21 fontes declaradas** e **14 estados** (+ MS, PR e, pelo TRF4, RS).
- [x] 🔴 **O 1º grau do TJMS entrou com `pessoas => ['PF']` e nada mais** — tem prova de CPF e não
  tem de CNPJ. É o inverso do resto do preset e mostra que a lista é por fonte e por tipo de pessoa,
  nunca herdada. ✅ Ele estava fora da venda pela saúde automática desde 01/11 e **voltou a
  `operacional` às 17:32 pela própria corrida de prova**: a conferência usa o provider observado e
  vota no disjuntor, ao contrário do canário de tribunal. A fonte voltou à venda com a liberação
  valendo.
- [x] **Paginação é o que muda na escala PF.** No Projudi do PR a origem declarou 46 e 40 autos e
  entregou 20 por página: relação de pessoa física grande cai na mesma continuação paga da de CNPJ,
  e a página 1 não é o acervo.
- [x] Sem liberação, com motivo medido: AM deu vazio em **três** corridas (dois CPFs distintos, 1º e
  2º grau), o que repete a suspeita do TJCE de acervo fora do índice e-SAJ consultado; BA deu vazio
  no eproc e no PJe porque o alvo tinha processo no acervo SAJ, que essas fontes não cobrem; TRF6
  deu `retry` duas vezes e vazio no 2º grau; TRF4 de 2º grau, vazio.

Log: 02/11/2026 — Mais cinco fontes liberadas por prova medida; 10 testes/129 asserções, com a lista
PF fechada em 21 chaves e duas regras travadas: grau não herda o outro, e tipo de pessoa não herda o
outro (TJMS 1º grau, PF sem PJ). Pint aprovado. Ledgers e fichas de TJMS, TJPR, TRF4, e os negativos
registrados em TJAM, TJBA e TRF6. Nenhuma emissão, protocolo ou débito de cliente.

## PF em 11 estados: alvo vindo do DJEN — 02/11/2026 (rodada 2)

- [x] Mais **8 fontes** passaram a atender CPF, cada uma com positivo próprio: `tjal_esaj_primeiro_grau`
  (10 autos), `tjal_esaj_segundo_grau` (1), `tjce_esaj_segundo_grau` (1), `tjac_esaj_primeiro_grau`
  (1, laço fechado), `tjac_eproc_primeiro_grau` (2), `tjdft_pje_primeiro_grau` (1, laço fechado),
  `tjrj_eproc_primeiro_grau` (2) e `tjse_eproc_primeiro_grau` (1, laço fechado). Com as três da
  rodada 1, PF vai de 5 para **16 fontes declaradas** e de 3 para **11 estados** (SP, GO, MT, MG, SC,
  AL, CE, AC, DF, RJ, SE). Efetivas hoje são **15**: `trf1_pje_processos` está declarada e fora da
  venda pela saúde automática, porque a consulta pública do TRF1 virou SPA.
- [x] **O problema de alvo está resolvido para qualquer estado.** O DJEN do CNJ
  (`comunicaapi.pje.jus.br/api/v1/comunicacao?siglaTribunal=<SIGLA>`) publica intimação de todos os
  tribunais com a parte estruturada (`destinatarios`, com polo) **e o número CNJ**. Daí sai um alvo
  PF cível com processo garantido naquele tribunal, e o CNJ permite conferir em laço fechado se a
  busca por CPF reencontra aquele processo. Nome raro escolhido à mão, CPF resolvido pela nossa
  `busca_cpf_por_nome`: dos 9 nomes, 8 resolveram em CPF único.
- [x] Classe criminal, família, infância e interdição ficam fora do sorteio de alvo; nome e CPF
  moram em `assets-privados/varredura-pf-20261102/` e os docs versionados citam só o CNJ, que é
  público.
- [x] **Os vazios não liberaram nada, e um deles virou achado:** os 2º graus de AC, DF e RJ deram
  vazio com o mesmo CPF do 1º grau e seguem só CNPJ. No TJCE, dois alvos distintos deram vazio no 1º
  grau — um com processo ativo em Vara Cível de Fortaleza publicado sob numeração de Núcleo de
  Justiça 4.0, indício de acervo fora do índice do e-SAJ de 1º grau, a medir antes de liberar. AM e
  BA também deram vazio; MS não teve nome resolvido na base.

Log: 02/11/2026 — Liberação por prova medida, oito fontes. 10 testes/126 asserções, com a lista PF
fechada em 16 chaves e a regra "grau não herda o outro" travada contra AC, DF, RJ e MG de 2º grau.
Pint aprovado. Custo: captcha das corridas pagas no `provedor_custos` (origem
`cli:consulta:conferir-tribunal`) mais 12 consultas do plano do bot no total do dia; nenhuma emissão,
protocolo, débito de cliente ou mudança de preço. Ledgers e fichas atualizados em TJAL, TJCE, TJAC,
TJDFT, TJRJ e TJSE.

## PF sai de 3 para 5 UFs por prova real — 02/11/2026

- [x] `tjmg_eproc_primeiro_grau`, `tjsc_eproc_primeiro_grau` e `tjsc_eproc_segundo_grau` passaram a
  atender **CPF** na varredura. A lista PF vai de 5 para 8 fontes e de 3 para 5 estados (SP, GO, MT +
  MG, SC). Nada entrou por inferência: cada grau tem positivo próprio medido em 02/11/2026.
- [x] Método, que fica disponível para as demais UFs: alvo é uma PARTE de processo que já estava no
  nosso acervo, o nome vira CPF pela nossa fonte `busca_cpf_por_nome`, e a busca por documento tem de
  reencontrar os autos que já conhecíamos. No MG isso fechou o laço (8 de 8 CNJs iguais aos do
  acervo); em SC, 1 dos 7 autos já constava. Prova assim não pode ser confundida com homônimo nem com
  vazio — e o próprio bot devolveu três homônimas no MG, a primeira testada dando vazio.
- [x] **Vazio não liberou nada.** `tjmg_eproc_segundo_grau` ficou fora por vazio com o mesmo CPF;
  `tjdft_pje_primeiro_grau` e `tjms_esaj_segundo_grau`, testados com o CPF do dono, deram vazio
  coerente, que só prova que o formulário aceita CPF. `trf4_processos_primeiro_grau` deu `retry` em
  duas corridas (origem sem resposta) e segue sem veredito.
- [x] As demais UFs do preset continuam só CNPJ porque **não há parte PF no nosso acervo naquele
  estado** — em BA, CE, DF, MS, MT, RJ e GO as partes guardadas são empresa ou ente público. Não é
  limitação de código: as 44 fontes já aceitam CPF e 36 já estão liberadas no catálogo para PF.

Log: 02/11/2026 — Liberação por prova medida, três fontes. Custo real **R$ 0,065** de captcha em
cinco corridas (`provedor_custos`, origem `cli:consulta:conferir-tribunal`) mais 3 consultas do plano
do bot; nenhuma emissão, protocolo, débito de cliente ou alteração de preço. 10 testes/124 asserções
em `ElegibilidadeVarreduraJudicialTest`, `ComposicaoVarreduraJudicialTest` e `VarreduraJudicialTest`,
com a lista PF fechada e a regra de "um grau não herda o outro" travada em teste. Evidência com CPF e
nome em `assets-privados/varredura-pf-20261102/`; docs versionados citam só os CNJs, que são públicos
e já estavam no acervo. Autorização do Felipe em 02/11/2026 para usar CPF de parte do acervo e o
custo de captcha. Fichas e ledgers atualizados: [TJMG](../../provedores/tjmg/smokes.md) ·
[TJSC](../../provedores/tjsc/eproc-smokes.md).

## Kit de varredura judicial — definição inicial em 01/11/2026

**Estado atual em02/11/2026:** preset **liberado em produção para CPF e CNPJ**. CNPJ foi
publicado primeiro após “Sim, liberar o preset CNPJ”; usuário autorizou a continuação/liberação
CPF com “segue eu atutorizo o que quiser”. Publicação restrita ao grupo `varredura_judicial`,
comparando os demais grupos do cache antes/depois. Runtime/Blade confirmaram **33 fontes PJ e
quatro PF** na verificação sintética, com limites e TRF1 excluído pela saúde automática.
Contagem varia com catálogo/saúde/conta; não equivale a tribunais ou cobertura integral.

`pessoas_lancamento = ['PF', 'PJ']` limita apenas o novo preset por prova; fontes individuais
existentes continuam com seus contratos. Nenhuma consulta real ou emissão nova nesta publicação.
Certidões são complementos independentes: negativa não interrompe a descoberta de processos.
Detalhamento e monitoramento têm seleção, escopo e preço próprios.

### Estado comprovado e limites

- [x] Censo de 204 chaves judiciais/correlatas: 104 processuais (52 declaram descoberta,
  incluindo nominais/indisponíveis; 52 só por número), 89 nomes de certidão/CEAT,
  quatro relações documentais fora do roteador e sete correlatas. É classificação de
  implementações, não contagem de tribunais, acervos independentes ou serviços homologados.
- [x] Matriz histórica com 35 candidatas PJ; 34 presentes no primeiro censo do catálogo e
  **33 na verificação produtiva após liberação**. TRF1 está fora pelo canário de rede e BA PJe
  2º continua excluído do catálogo; as provas históricas não foram removidas.
  Seleção efetiva cruza prova, pessoa e catálogo da conta; `pronta()` não atesta saúde externa.
  Exclusões e evidências ficam nas [fichas institucionais](../../provedores/tribunais/estados.md)
  e em `config/varredura_judicial.php`, sem duplicar aqui a cobertura de cada tribunal.
- [x] Limites das 70 entradas de certidão que aceitam PJ revisados; as 19 não-PJ também
  foram classificadas posteriormente na etapa PF, descrita abaixo.
  São chaves comerciais e caminhos próprios, não 70 acervos distintos. Protocolo/entrega,
  modelos, comarca/região e credenciais sem prova mantêm pendências nas respectivas fichas.
- [x] Correlatas restantes classificadas por contrato. TSE/PJe é a quarta relação documental
  fora de `FonteProcessual`; o 603 histórico e a decisão de não pedir liberação da revenda
  estão na [ficha TSE](../../provedores/tse/README.md). Não propor novo smoke dessa revenda.
- [x] Custos configurados das 204 fontes extraídos sem HTTP: `Fonte::custoCreditos()` e
  `CustoFonte::de()/tabela()` registrados separadamente. São autoridades com finalidades
  diferentes; divergência ou custo desconhecido fica marcado para reconciliação. Esses
  valores não equivalem a tarifa externa atual, fatura ou preço de venda.
- [x] Publicação aprovada e aplicada somente ao grupo judicial. Bootstrap produtivo e Blade
  real confirmaram botão, 33 fontes PJ com seus limites, nenhuma PF e complementos opcionais;
  identidade sintética não persistida e HTTP externo bloqueado. Não recompor o cache geral.

Inventário e lista completa de pendências, com ação/dependência, modalidade, pessoa,
referência, custos e limites: `assets-privados/varredura-judicial-auditoria/inventario-20261101.json`
e `pendencias-20261101.csv`. O [índice nacional](../../provedores/tribunais/fontes-nacionais.md)
explica a classificação; a autoridade de cobertura continua em cada órgão.

### Contratação, resultado e dossiê

O botão **Selecionar Varredura Judicial** escolhe fontes elegíveis no modal processual e
reutiliza a cotação existente. Selecionar não executa consulta, emite certidão ou cria
monitoramento. A confirmação envia o total cotado; divergência é recusada antes do débito/lote.
Cards, fonte individual, franquia, acordo comercial e expansão seguem no motor existente.

O pedido conserva UUID por usuário/seleção em `localStorage`, sem CPF/CNPJ/nome/resultados.
Reenvio recupera a resposta persistida; alteração de conteúdo no mesmo UUID recebe 409.
Trava transacional protege a primeira aceitação; fechamento preserva pedido e escopo contratado.
Expansão relê/trava o resultado antes de cobrar. Não há expiração que autorize recobrar um pedido.

O relatório reutiliza `relatorio-lote.pdf?alvo=...&busca=...`, valida conta/alvo e apresenta CNJs
únicos, ocorrências por origem/grau, participação/situação informadas, estados, datas e limites
salvos. Graus salvos no pedido prevalecem sobre mudança posterior do registry quando a fonte
executada é a mesma. Data da origem e horário registrado pelo executor são distintos; ausência
é explícita e a exibição usa Brasília. `status=INDISPONIVEL` também é reconhecido, inclusive no SAJ.

PDFs têm até 40 processos por volume e links anterior/próximo; 41 processos foram conferidos.
Cobertura extensa com 35 fontes foi renderizada em 12 páginas, sem omissão de escopos/ocorrências.
Dados atuais do acervo são datados na emissão; não são snapshot imutável. Quando a relação
persistida não permite vínculo exato, a reconstrução por janela é avisada. Valor da causa não
é dívida; processo criminal não é condenação; o preset não promete antecedentes ou cobertura
criminal nacional integral.

### Validação e pendências priorizadas

- [x] Rodada final: 40 testes/254 asserções aprovados; Pint nos quatro arquivos PHP alterados.
  Fixtures e providers simulados, com rede bloqueada; não é nova homologação externa.
- [x] Após ativação por padrão: 35 testes/215 asserções de contratação, exclusões, pessoa e
  relatório aprovados. Preflight produtivo sem dispatch: job das 33 fontes com timeout de
  900 s, reserva da fila de 1.000 s e três tentativas; respostas terminais têm dedup no motor
  existente. Isso não mede duração externa do conjunto completo nem garante uma origem estável.
- [x] Cotação/contratação com a composição completa conservam fontes em lote/job; certidão
  negativa prévia não bloqueia busca. Replay, colisão, preço divergente e escopo congelado cobertos.
- [x] Job real com providers simulados: uma fonte entrega e outra falha; estorna apenas a falha,
  sem duplicar crédito no fechamento. Expansão repetida não gera novo débito/job.
- [x] PostgreSQL isolado, dois processos concorrentes no mesmo UUID: duas esperas de trava,
  um lote/débito; interrupção antes do commit reverte e permite retomada. Script reproduzível
  `tests/Frontend/fixtures/varredura-concorrencia.php`. Complementado pelo ensaio de retomada
  após cache durável em02/11, abaixo; não mede operação remota real ou falha antes do checkpoint.
- [x] PDF e Blade reais, rede interceptada, 1440/390 px, claro/escuro, rolagem e alternância de tema;
  seleção de 34 fontes e novos horários conferidos. Artefatos em
  `assets-privados/varredura-judicial-visual/`. Sem validação com aparelho físico ou nova prova externa.

| Prioridade | O que resta | Ação/dependência |
|---|---|---|
| Entregue | Liberação em produção | Aprovada pelo usuário, aplicada e conferida no runtime/Blade. Código versionado na branch isolada `varredura-judicial-cnpj-20261101`, sem alterar o índice/HEAD compartilhados. |
| P1 | Fontes indisponíveis | TRF1: canário de rede 2º grau; TO eproc, RS eproc e BA PJe 2º: acesso, sessão/transporte ou exclusão comercial conforme cada ficha. Prova histórica não abre gate. |
| P1 | Positivo documental pendente | MS SAJ 1º/eproc 2º e BA SAJ/Projudi: localizar controle CNPJ com ocorrência conhecida; nominal, OAB, número ou vazio não substituem positivo documental. |
| P1 | Relações fora do roteador | TRF2/TRF5/TJMG: conferir provas/limites, tarifa e integração, evitando duplicações. TSE: somente eventual caminho nativo, sem pedir liberação da revenda. |
| P1 | Certidões e complementos | Provas por modelo/região/protocolo nas fichas; TO SPROC/índice TJSP são nominais/históricos e BA carteira deriva de certidão. CNDT, improbidade e procedimentos MP não são carteira judicial integral. |
| P1 | Custo e provas externas de ampliação | Reconciliar custos marcados no inventário. Antes de qualquer smoke pago, fechar alvo conhecido, operação, tentativas/páginas, tarifa e orçamento; nenhuma chamada paga autorizada/executada nesta frente. |
| Entregue | CPF | Preset liberado após autorização em02/11; quatro fontes na composição atual, demais provas/lacunas na matriz e fichas. Não consultar pessoas aleatórias. |

### Preparação da etapa CPF — revisão local de 01/11/2026

Registro histórico desta preparação: o preset ainda era exclusivamente PJ. A triagem
PF usa apenas implementação e provas anteriores, sem buscar novos CPFs ou emitir documentos.
Das 52 classes que declaram descoberta documental, 49 aceitam PF pelo contrato; capacidade
não é prova positiva. Matriz privada recebeu colunas PF separadas, sem documento de controle.

Classificação das 49 capacidades processuais PF concluída nas fichas e matriz privada:
cinco positivos históricos localizados (GO, MT, TRF1 e dois graus e-SAJ/SP), três controles
vazios sem positivo, três revendas duplicadas fora da seleção, duas com acesso/prova pendentes,
um complemento nominal, uma modalidade dependente do provider (SEEU) e 34 sem positivo PF
localizado nas referências examinadas. Isso não afirma que nunca foram testadas nem homologa
as 49 capacidades. Não usar campo publicado ou positivo PJ para promover uma fonte a PF.

TJSP e-SAJ 1º/2º tiveram prova PF acrescentada à matriz de preparação; o bloqueio global
`pessoas_lancamento=['PJ']` permanece. Limites por grau, sistema e identidade continuam nas
fichas. Referência histórica não significa nova reprodução do artefato ou revalidação externa.
As 82 entradas de certidão que declaram PF (19 exclusivamente PF) tiveram contrato, requisitos,
caminho efetivo e provas históricas classificados em 02/11. Não são 82 acervos homologados:
as diferenças de natureza/modelo, identidade, comarca/região e prova faltante estão nas fichas
e no campo `certidao_pf_*` da matriz privada. Não há cobertura criminal integral anunciada.

Verificação desta rodada: 47 testes/158 asserções de elegibilidade e leitura e-SAJ/SP aprovados
com fixtures. Pint identificou somente ordem de imports no teste adicionado, corrigida no
próprio arquivo. Sem rede externa, CPF de controle novo, alteração de cache ou liberação PF.

Nesta revisão, corrigido o dossiê das fontes unificadas: `instancia_informada` e `grau_informado`
são preservados por ocorrência, separados dos graus atendidos pela fonte. Mesmo CNJ em Apolo
1º/PJe 2º não perde uma origem na deduplicação; instância ausente não vira “1º e 2º grau”.
Regressões de relatório/TJMT/TRF1: 46 testes/239 asserções, Pint aprovado e PDF sintético
inspecionado. Nenhuma nova consulta CPF/CNPJ, mensagem ou cobrança nesta continuação.

### Preparação CPF validada — 02/11/2026

- [x] Parâmetros das 82 certidões inspecionados com alvos sintéticos e HTTP bloqueado,
  inclusive substituições condicionais no `CaminhoDiretoResolver`. Arquivo privado
  `certidoes-pf-insumos-20261102.json`: somente nomes de chaves/aplicabilidade, sem credenciais
  ou valores pessoais. Aplicável não é pronta/saudável/homologada; cenário regional genérico
  que não atende uma fonte também não prova indisponibilidade. Referências e limites nas
  17 fichas institucionais e respectivos ledgers, sem duplicar aqui a cobertura por órgão.
- [x] Cotação, contratação e replay do conjunto PF comprovado testados; não adicionam cadastral
  CNPJ ao job PF. Certidão negativa anterior não bloqueia busca; preço divergente não debita,
  reenvio não duplica lote/débito e cobertura contratada permanece congelada.
- [x] Rótulo do modal acompanha os tipos liberados. Fixture habilita PF apenas em memória:
  cinco fontes preparadas; CNPJ mantém 34 na fixture controlada. Chromium em 1440/390 px,
  claro/escuro, oito cenários com seleção exata, rolagem, limites, orçamento, complementos,
  PDF e alternância de tema; nenhuma execução/consulta externa. Capturas revisadas em
  `assets-privados/varredura-judicial-visual/` e `cpf/`; R$ 1 é preço simulado, não oferta.
- [x] Rodada final: **123 testes/758 asserções aprovados**, Pint em quatro PHP. O primeiro
  teste de extração falhou por faltar `pdftotext` na instância app-test; Poppler instalado
  somente nesse container e rodada repetida com sucesso. A receita produtiva já inclui a
  dependência; instalação na instância de teste precisa ser preservada na imagem se recriada.
- [x] Bootstrap/Blade de produção reconferidos: **33 fontes PJ, zero PF**, sem recompor cache
  ou executar fontes. Prévia PF somente em memória, com prova completa do arquivo e saúde
  atual, selecionou quatro fontes na conta sintética; não é liberação ou promessa para toda
  conta. Quinta prova permanece excluída pela saúde automática, conforme ficha institucional.
- [x] CPF liberado após autorização posterior do usuário em02/11/2026, conforme registro final
  abaixo. Sem nova consulta CPF, emissão, requerimento assistido, solver ou gasto nesta etapa.

### Publicação CPF e conferência da entrega — 02/11/2026

- [x] Atualizado somente o grupo judicial do cache com troca atômica e guarda de hash contra
  mudança concorrente. Mantidos os outros grupos; runtime conferido depois da troca, inclusive
  quatro chaves PF e seus limites no Blade. Prova privada `cpf-publicacao-20261102.json` e
  `cpf-runtime-20261102.json`. Fontes e limites continuam nas fichas institucionais.
- [x] Rodada final: **57 testes/364 asserções aprovados**, cobrindo seleção, contratação,
  preço confirmado, replay, relatório/PDF/volumes, paginação adicional e estorno/cota.
  Listener real do modal aprovado no Node. Chromium repetido em oito cenários PF/PJ ×
  1440/390 px × claro/escuro, com leitura dos screenshots, foco/hover, rolagem, seleção exata,
  links e tema; zero execução externa. Fixture controlada seleciona cinco PF/34 PJ;
  produção respeita saúde atual e selecionou quatro PF/33 PJ. R$1 da fixture é simulado.

Conferência contra os oito requisitos do objetivo:

| Requisito | Evidência e limite da entrega |
|---|---|
| 1 · Classificar fontes | Matriz privada204 chaves, classes/fichas existentes, tipo de busca e origem/provider separados; índice nacional e fichas/contratos/ledgers revisados. |
| 2 · Alcance por fonte | Pessoa, graus, sistemas, identidade, recortes/paginação e sobreposições nas fichas; custos configurados separados de fatura/venda. Incertezas continuam explícitas na matriz. |
| 3 · Reusar provas | Provas históricas sustentam seleção; nenhum CPF novo, chamada paga de descoberta ou emissão. Plano de ampliação abaixo exige controle qualificado e tarifa antes de fechar total. |
| 4 · Maior conjunto comprovado | Prova × pessoa × catálogo/saúde por conta; seleção vigente33 PJ/quatro PF. Nominais, número apenas, revendas duplicadas e fontes sem prova não são promovidas ao preset. |
| 5 · Contratar e retomar | Motor existente, orçamento antes da cobrança, UUID/replay e trava transacional; expansão relê resultado. Ensaios reais de concorrência/interrupção locais preservam débito/estorno/cota. |
| 6 · Dossiê | CNJ único com ocorrências, instância/polo/situação quando informados, datas e cobertura salvas; parcial/vazio/indisponível distintos. PDF40 por volume, sem confundir valor da causa com dívida ou crime com condenação. |
| 7 · Complementos | Link do mesmo alvo para certidões independentes; negativa não bloqueia busca. Aprofundamento/paginação e monitoramento mantêm escopo/preço/aceite próprios. |
| 8 · Validar e registrar | Testes finais, oito cenários visuais e ensaios de fila/PG; docs/provedores/backlog e commits isolados, preservando árvore e índice concorrentes. |

**Limites da verificação:** providers simulados e provas externas anteriores; não foi refeito
o conjunto de consultas externas em cada conta. Dossiê usa dados atuais do acervo na emissão,
com cobertura contratada salva; não é snapshot imutável de todas as capas. Queda antes do
primeiro checkpoint remoto/local não tem garantia de exatamente uma chamada externa.
Doze expectativas antigas de preço da suíte ampliada continuam fora desta entrega, reproduzidas
com código anterior. Isso não altera o orçamento/preço confirmado dos testes do preset.
Ampliações das fontes excluídas permanecem no plano abaixo, sem promessa de cobertura nacional.

### Estorno após interrupção — 02/11/2026

- [x] Ensaio com término real do processo após resposta cacheada e retomada em outra tentativa:
  sucesso e vazio não repetem consulta simulada. Fonte indisponível após compra conserva seu
  estorno; controle corrigido de R$7,80 cobrados para R$3,90 líquidos por uma fonte entregue.
- [x] Fechamentos simultâneos observados esperando a trava do PostgreSQL, com cache preservado
  até adquiri-la. Job tardio e reenvio não repetem crédito/débito; saldo, cota zero, caminhos
  comercial/próprio, outras fontes do lote e valores de pendência têm regressões específicas.
- [x] 50 testes/266 asserções aprovados e Pint em quatro PHP. Na ampliação de reconsulta,
  12 expectativas antigas de preço também falham com as classes anteriores em memória;
  JUnit confirma os mesmos casos. Tarifas preservadas; suíte ampliada não está toda verde.
- [x] Quatro workers recarregados por `queue:restart`; PIDs anteriores/novos conferidos.
  Hashes do cache/código preservados antes/depois, `retry_after=1000`, preset somente PJ.
  Registro privado `recarga-workers-20261102.json`; sem dispatch de consulta de controle.

Contrato, execução reproduzível e limites na [memória do motor](../../plataforma/camada-consultas/auto-retry-e-dedup-intra-lote.md#retomada-e-estorno--02112026).
Sem consulta real, emissão ou gasto. Esta correção não habilita CPF nem amplia fontes homologadas.

### Provas externas de ampliação — sem execução autorizada

Não é necessário reemitir as 70 entradas de certidão para usar o lançamento sustentado pelas
provas já existentes. Novos smokes abaixo são de ampliação e continuam fora do preset:

| Fonte/operação | Alvo e requisito anterior | Limite proposto e situação do orçamento |
|---|---|---|
| TRF1, TO eproc, RS eproc: entrada/sessão | Sem documento para a primeira verificação; seguir ficha e canário. Login humano apenas quando necessário. | Diagnóstico da entrada sem solver/consulta de parte: R$ 0 tarifado; não resetar saúde manualmente nem inferir descoberta a partir da página de login. |
| TRF2 revenda: descoberta por CNPJ | Caixa `00.360.305/0001-04` tem ocorrência pública JFRJ/eproc registrada na ficha, mas ainda falta comprovar inclusão no acervo da consulta do TRF2; não é controle positivo do segundo grau. | Não executar antes dessa conferência gratuita. Depois, no máximo uma chamada, sem expansão/retry; último preço faturado localizado R$ 0,24 em 10/09. Tarifa atual da conta deve ser confirmada antes de aprovar orçamento. |
| TRF5/TJMG revenda: descoberta por CNPJ | Controle público com vínculo no sistema/grau exatos ainda deve ser qualificado; existência em outro sistema ou precatório não basta. | Uma chamada por fonte, sem páginas extras/retry, somente após tarifa atual e alvo confirmados. TRF5 não tem custo de precificação definido; TJMG tem custo configurado histórico R$ 0,20, que não é tarifa atual garantida. Orçamento ainda não liberável. |
| MS SAJ 1º/eproc 2º; BA SAJ/Projudi: positivo documental | CNPJ público com processo conhecido no portal e grau específicos. Os vazios INSS/BB do eproc MS 2º não validam ramo positivo. | Até uma busca por fonte após qualificar alvo; nenhuma expansão. Solver/tarifa e teto financeiro devem ser fechados antes do aceite; não usar custo zero do método da fonte como prova de ausência de gasto com captcha. |
| Certidões por modelo/região | CNPJ público, natureza, comarca/região, requerente e documento de controle conforme a ficha. Prova existente é reutilizada antes de qualquer emissão. | Orçamento por protocolo + conferências + custas + solver, quando houver. Sem lote indiscriminado de emissões e sem envio automático de requerimentos por esta tarefa. |
| TSE/PJe por revenda | Decisão permanente: não pedir liberação. | Excluído deste plano de smokes; eventual implementação nativa tem frente própria. |

Estimativa, preço adicional público, custo configurado e fatura são valores distintos. Não
consolidar um total fictício quando falta tarifa ou alvo qualificado. Nenhum orçamento de
smoke pago acima foi aprovado; a aprovação recebida foi para disponibilizar o preset CNPJ.

Log 01/11/2026 — Implementação, auditoria PJ, concorrência, contratação, estorno e dossiê validados;
custos das 204 entradas e revisão TSE/correlatas incorporados. Após recusa inicial da revisão
automática, usuário autorizou explicitamente a liberação; preset ativado apenas para PJ, demais
configurações preservadas. Pós-verificação real: botão e 33 limites renderizados, zero fontes PF
no preset e zero chamadas externas. Teste isolado da view inicialmente omitiu preço/clientes
obrigatórios; completado com valores sintéticos sem alterar o fluxo produtivo.

## Campo de placa Mercosul — 26/10/2026

- [x] Confirmação veicular usa placa branca, faixa azul com Brasil/bandeira, identificação BR e caracteres grandes; visual compartilhado com Investigação em `placa-veiculo.css` e `x-placa-veiculo-faixa`. Formatos antigo e Mercosul preservados; avisos de validação ficam fora da placa.

Log: 26/10/2026 — Blade real com conta sintética e rede interceptada no Chromium: 1440/390/320 px, claro/escuro, foco, digitação e alternância de tema conferidos; capturas em `/tmp/placa-visual/`. `consulta-especifica.test.mjs` aprovado nos oito cenários (1440/1024/390/320 px × dois temas), incluindo máscaras, avisos, cotação e recuperação. Celular emulado; sem consulta externa ou cobrança.

## Rede de processamento: UFs juntas e numeração única — 18/10/2026

- [x] Lote994 (CND Estadual BA/MT/PB, alvo cliente): a BA aparecia sozinha e MT/PB surgiam segundos depois, todas numeradas `01`. Causas: cliente não entra no pivot `consulta_lote_participantes`, então o lote cuja linha de resultado o job ainda não criou não tinha alvo na rede; e cada lote numera as próprias fontes a partir de1. `CndEstadualMultiUf` grava `cnd_multiuf.alvos` ao criar cada lote; `RedeOficialPresenter` desenha o cliente antes do job e renumera a rede unida na ordem exibida (exceto “Não se aplica”), com id de alvo estável.
- [x] `consulta-lote-detalhe.js` reconcilia cartões e traços por chave: o cartão existente é o mesmo elemento (estado, nome e marca atualizados no lugar), só o novo surge em cascata (`rede-surge`, `translate`/`scale` individuais sobre o `transform` de posição); troca de conjunto desliza os demais; traço acompanha quadro a quadro; desfecho que chega ganha destaque curto. Arranjo equilibrado por quantidade (1–6) e cartão contido no mapa. Bandeja oculta no celular não anima; `prefers-reduced-motion` desliga tudo. Cartões levam `data-motion-sem-pressao` (a escala global de `:active` trocaria o `transform` de posicionamento).

Log: 18/10/2026 — PHP: 30 testes/195 asserções (`RedeOficialTest`, `CndEstadualMultiUfTest`, banco próprio). Chromium com Blade/JS reais e transporte sintético: `tests/Frontend/rede-surgimento.test.mjs` (1440/1024/390 claro/escuro + movimento reduzido; identidade dos cartões, cascata, 01–04, sem sobreposição nem colisão com legendas, traço preso ao cartão), mais `rede-oficial` e `rede-multiuf` existentes. Capturas em `assets-privados/rede-surgimento-20261018/`. Sem consulta paga; lotes994–996 não reprocessados.

## Tutorial após o redesign — 18/10/2026

- [x] Tour ajustado às abas de entrada, carteira em cartões, barras de selecionados, identidade recolhível e catálogo por categorias; revisão do total termina sem execução. [Roteiro e validação](../../plataforma/tour-guiado.md#roteiro-atualizado--18102026).

Log: 18/10/2026 — 12 passos conferidos com Blade real em Chromium 1440/390/320 px, claro/escuro, incluindo navegação SPA, reabertura pelo `?` e Esc; dados sintéticos e transporte interceptado, sem chamada paga.

## Cadastro salvo sem repetir a Receita — 18/10/2026

- [x] CND Estadual mostra o último cadastro PJ entregue à mesma conta antes do início do lote, uma vez por alvo, com “Dados salvos em” e data. Usa somente o bloco cadastral do histórico; não importa certidões antigas, não altera resultados persistidos nem conta contexto salvo como resposta nova. Sem cadastro anterior, a CND continua com a identidade disponível.
- [x] “Dados cadastrais” explicitamente selecionado atualiza uma vez por CNPJ no grupo das demais fontes; não se repete por UF. Cadastro da execução atual prevalece. Falha cadastral mantém os resultados das CNDs acessíveis; CPF, outra conta/documento e consultas posteriores ao lote não entram no reaproveitamento.

Log: 18/10/2026 — Reaproveitamento cadastral local integrado à ficha CND;29 testes/185 asserções de isolamento, precedência, contagem, falha cadastral e atualização única, sem chamadas externas. Quatro cenários Chromium1440/390px claro/escuro no teste integrado de multi-UF, com transporte sintético e banco exclusivo; capturas em `assets-privados/rede-multiuf-20261018/*-cadastro-salvo.png`. Navegação lateral isolada na fixture, sem aparelho físico.

## Cadastro salvo sem repetir a Receita — 18/10/2026

- [x] CND Estadual mostra o último cadastro PJ entregue à mesma conta antes do início do lote, uma vez por alvo, com “Dados salvos em” e data. Usa somente o bloco cadastral do histórico; não importa certidões antigas, não altera resultados persistidos nem conta contexto salvo como resposta nova. Sem cadastro anterior, a CND continua com a identidade disponível.
- [x] “Dados cadastrais” explicitamente selecionado atualiza uma vez por CNPJ no grupo das demais fontes; não se repete por UF. Cadastro da execução atual prevalece. Falha cadastral mantém os resultados das CNDs acessíveis; CPF, outra conta/documento e consultas posteriores ao lote não entram no reaproveitamento.

Log: 18/10/2026 — Reaproveitamento cadastral local integrado à ficha CND; testes de isolamento, precedência, contagem e atualização única, sem chamadas externas. Validação visual no teste integrado de multi-UF, desktop/celular claro/escuro, com transporte sintético e banco exclusivo.

## Textos longos das fontes — 18/10/2026

- [x] Mensagens oficiais acima de320 caracteres começam com prévia de220 e ação textual “Ver tudo”, com seta pequena, sem fundo/borda; “Recolher” fecha. `details/summary` nativo mantém teclado/foco e o texto completo localmente, sem requisição nem alteração do documento. Mensagens curtas permanecem diretas.

Log: 18/10/2026 — Texto extenso da certidão no lote991 recolhido por padrão; controle minimalista conforme revisão do usuário. Chromium1440/390px claro/escuro com expansão/recolhimento por teclado, foco e mensagem completa; evidências em `assets-privados/rede-multiuf-20261018/`.

## Cards por UF e propostas de selecionados — 18/10/2026

- [x] Ajuste final solicitado: removido o painel auxiliar “CND Estadual · estados selecionados” do topo. As UFs vivem nos cards da rede e na ficha consolidada. Cadastro histórico deduplicado por alvo; novas seleções com CND Estadual dispensam a consulta cadastral automática e sua etapa, preservando cadastro explicitamente selecionado. Workers sinalizados para recarga graciosa.25 testes focados/166 asserções; duas falhas de disponibilidade do catálogo reproduzidas com os três métodos alterados restaurados somente no bootstrap de teste, sem regravar a aplicação.
- [x] Correção após o lote991: a rede central de processamento também reúne os lotes por UF, com chave visual distinta, brasão estadual e resposta ligada ao resultado correto. Demais fontes conservam as marcas do catálogo. Encerramento do primeiro lote não interrompe os outros; resultado consolidado mantém uma ficha por alvo com todos os blocos estaduais, sem mesclar os dados persistidos. A entrega anterior cobria apenas os cards auxiliares, não a rede nem a ficha consolidada.

Log: 18/10/2026 — Regressão do lote991 corrigida; leitura local da página confirmou AC/AL/ES na mesma ficha, sem reexecutar/cobrar.24 testes PHP/151 asserções e4 cenários Chromium1440/390px claro/escuro, componentes com Blade/JS reais e transporte sintético; banco exclusivo. Evidências em `assets-privados/rede-multiuf-20261018/`; navegação lateral isolada na fixture, sem homologação fiscal externa.

- [x] Processamento multi-UF mostra um card por estado selecionado, com brasão, nome, fila/processamento/conclusão/falha e link ao lote correspondente. UFs indisponíveis permanecem em card sem link/cobrança. Contagem usa resultados terminais reais; conclusão da consulta não afirma certidão negativa.
- [x] Leitura local em `status?cnd_multiuf=1` atualiza o conjunto a cada3s até todos os lotes terminarem, mesmo que o lote aberto termine primeiro. Respeita usuário do lote, preserva foco, trata queda/reconexão e encerra polling no fim/saída SPA. Presenter/Blade compartilhados em render e atualização.
- [x] Três propostas privadas para o bloco Selecionados: cartão compacto, barra inferior expansível e faixa integrada à página. Nome completo/CNPJ, contagem única, limite50 e CTA preservados; desfazer só após remoção. `assets-privados/selecionados-propostas-20261018/00-comparacao.png`;18 combinações1440/390/320px claro/escuro com remoção/desfazer. São desenhos isolados; nenhuma opção aplicada à etapa Alvos sem escolha do usuário.

Log: 18/10/2026 — Cards por UF implementados,16 testes PHP/78 asserções; exemplos de Selecionados desenhados. Sem emissão fiscal paga. Resposta autorizada a Gabriel Felipe Mees enviada na conversa48, mensagem756, `delivery_ack`; passos de uso/liberação, sem reenvio.

## Edição dos parâmetros sempre acessível — 18/10/2026

- [x] Cada fonte na lista “Selecionados”, junto à barra do total, mantém **Editar** imediatamente antes de **Remover**, mesmo com todos os dados preenchidos. “Revisar por alvo e conferir cobrança” também mantém **Editar dados** em cada alvo.
- [x] Ambos reabrem o formulário existente, preservam os valores e recalculam a cotação ao alterar parâmetros. Com vários alvos, o seletor permite alternar os cadastros sem perder dados; a edição pela fonte restringe o seletor aos tipos compatíveis. Fechar devolve acesso/foco à origem da edição. Identidade do cadastro continua seguindo suas portas próprias de correção/seleção.
- Validação integrada:12 cenários Chromium em1440/390/320px claro/escuro, parâmetro escalar já preenchido em dois alvos, seleção de UFs, teclado e alternância. Edição pela seleção/revisão preserva valores e não executa; Blade/JS reais e rede interceptada. Evidências em `assets-privados/cnd-ufs-integrada-20261018/`.

Log: 18/10/2026 — Acessos permanentes de edição adicionados à seleção e à revisão, inclusive depois de completar o formulário; valores por alvo e cotação preservados.

Verificação final:12 cenários de CND/edição e10 de barras/sidebar em1440/1024/768/390/320px claro/escuro aprovados. Sintaxe JS, Pint e diffs próprios sem erro; aplicação confirma a classe nova, CSS e27 marcas locais. `queue:restart` solicitado, quatro workers novamente ativos; nenhuma consulta paga. Limite: Chromium headless com transporte interceptado, sem aparelho físico ou homologação fiscal externa.

## Confirmação dos dados completos — 18/10/2026

- [x] O aviso “Tudo preenchido. Conclua para voltar às fontes.” usa os tokens verdes de sucesso
  nos dois temas. Campos ainda pendentes mantêm o aviso âmbar; a cor é recalculada a cada edição.

Log: 18/10/2026 — Ajustada a confirmação visual no modal de dados do alvo; conferência Chromium
desktop/celular claro/escuro com Blade real, dados sintéticos e transporte interceptado em
`assets-privados/marketing-refino-20261018/aviso-dados/`, sem consulta paga.

## Propostas de CND Estadual em várias UFs — 18/10/2026

- [x] Três protótipos privados de modal com seleção de uma/várias/todas as UFs e revisão: grade, regiões e lista com busca. [Referências e validação](fluxo-por-alvo.md#propostas-de-cnd-estadual-em-várias-ufs--18102026).
- [x] Grade aprovada e integrada ao modal padrão, com sigla, nome e marca oficial local das 27 UFs; busca, seleção múltipla/todas/sede/limpar e confirmação do total por UF. [Execução e limites](fluxo-por-alvo.md#propostas-de-cnd-estadual-em-várias-ufs--18102026).

Log: 18/10/2026 — CND Estadual multi-UF implementada para consulta avulsa pelo alvo, sem alterar sede ou escopo das demais fontes. Backend: 14 casos novos/60 asserções e 30 regressões relacionadas; banco exclusivo. Chromium nos dois temas e desktop/celular; sem consulta paga. Três falhas de `PrecoPreviewIgualCobradoTest` (preço antigo de cartório e redirecionamento da rota sem alvo) reproduzidas com o controller do HEAD carregado somente no teste; não causadas por esta entrega.

Log: 18/10/2026 — Desenhos solicitados para CND Estadual multi-UF, conferidos no Chromium em desktop/celular claro/escuro com dados demonstrativos; sem consulta paga ou alteração do produto em produção.

## Espera compacta com outros resultados na tela — 20/10/2026

- [x] Pedido do usuário: com várias consultas e uma assíncrona, a "Espera com foco" ocupava a tela (um painel por documento) e a mesa ficava atrás de "Ver resultados e detalhes da consulta". `EsperaDocumentoPresenter::snapshot()` passa a devolver `compacta`: verdadeiro com mais de um documento em espera, mais de um alvo ou outra célula no lote (`_fontes_meta`, chave própria e comercial contam uma vez). Sozinho na tela, o documento mantém a espera com foco aprovada em 18/10.
- [x] Modo compacto: faixa com título ("1 documento em emissão"), uma linha por pedido (estado, documento, alvo, previsão) e "Detalhes" recolhível com prazo, nota, abertura, atraso, última conferência e protocolo/expediente/próxima conferência. Mesa aberta, "Nova consulta" visível; relatório, barra de ações e acompanhamento duplicado no bloco seguem ocultos durante a espera. Polling preserva detalhes abertos; se o modo mudar, recarrega uma vez.

Log: 20/10/2026 — 85 testes PHP de espera + 38 da tela de resultado (banco próprio `oficialdata_test_espera`); `tests/Frontend/espera-documentos.test.mjs` com 19 cenários Chromium, 6 novos da faixa em 1440/390/320 px claro/escuro (altura, mesa aberta, teclado, foco, contraste ≥4,5:1, 14 px, polling, sem overflow/POST) e SPA 5/5. Capturas em `assets-privados/espera-compacta-20261020/`. Dados sintéticos, sem chamada paga.

## Espera canônica para documentos assíncronos — propostas em 18/10/2026

### Correção do tema escuro e retorno pelo SPA — 18/10/2026

- [x] `espera-documentos.js` religa o acompanhamento em `spa:navegou` e no `pageshow` persistido, distinguindo o elemento ativo de uma cópia do histórico com `data-initialized`. O script declara `data-spa-init`; inicialização repetida não duplica timer/listener. A primeira conferência da tela é imediata, inclusive ao voltar pelo histórico.
- [x] Entrega invalida snapshots/prefetch da consulta antes de atualizar a entrada atual. Resultado atrasado após desmontagem é descartado; sair da tela encerra o fetch e o timer. Comprovados Back/Forward, reentrada com script deduplicado, snapshot sem scripts, BFCache e entrega com HTML antigo em prefetch, sem reload de documento.
- [x] Tema escuro: hover do CTA passou de contraste 4,47:1 para ≥4,5:1; contorno do marcador futuro usa `--ui-border-strong`, com contraste ≥3:1. Demais textos continuam ≥4,5:1. Geometria e espaçamento mobile preservados, conforme correção do pedido do Felipe.

Validação: **13 cenários de apresentação/atualização + 5 cenários SPA**, Chromium com Blade/bundle reais e transporte interceptado. Claro/escuro em 1440/390 px, apresentação também em 320 px, teclado, alternância, foco/hover, marcadores, reconexão, encerramento e resposta abandonada. Evidências em `assets-privados/espera-assincrona-20261018/dark-spa/`; sem chamada paga. Teste SPA: `tests/Frontend/espera-documentos-spa.test.mjs`.

Log: 18/10/2026 — Corrigidos dark mode e reinicialização/entrega no SPA da espera canônica; layout mobile mantido e 18 cenários Chromium aprovados, sem alterar o núcleo compartilhado do SPA.

- [x] Mapeamento por introspecção do `FonteRegistry` no container, sem consultar origens: **61 chaves técnicas**, incluindo caminhos próprios e revenda, implementam entrega diferida. São 34 de `FonteDuasEtapas`, 26 de `FonteEntregaEmail` e uma de `FonteEsperaCurta`; duas das 34 também usam `FonteEntregaEmHorasUteis`. Isso não representa 61 produtos distintos nem comprova venda, saúde ou homologação. O `CaminhoDiretoResolver` continua decidindo o caminho efetivo por alvo e configuração.
- [x] Três mockups gerados via `image_gen.imagegen`: [01 — Espera com foco](../../../assets-privados/espera-assincrona-20261018/01-espera-com-foco.png), [02 — Linha do tempo](../../../assets-privados/espera-assincrona-20261018/02-linha-do-tempo.png) e [03 — Central de pedidos](../../../assets-privados/espera-assincrona-20261018/03-central-de-pedidos.png). Cada prancha inclui desktop claro e celular escuro; são propostas raster, sem implementação ou validação de interação no navegador. [Prompts integrais](../../../assets-privados/espera-assincrona-20261018/prompts.json).
- [x] Composição escolhida pelo Felipe em 18/10: **opção 1 — Espera com foco**, referência canônica da espera documental. As opções 2 e 3 permanecem alternativas visuais, sem aprovação para implementação.
- [x] Implementado `EsperaDocumentoPresenter` + partial `_espera-documentos` + CSS/JS próprios: opção 1 para **todas** as entregas diferidas por estado do pedido/bloco, incluindo caminhos próprios e revenda, entrega por e-mail e Pesquisa Prévia. Desktop/celular claro/escuro, teclado, alternância e atualização automática conferidos. Identidade/fonte/alvo separados; lote encerrado no protocolo não encerra a espera.

### Mapa verificado dos contratos de espera

O [inventário completo](../../../assets-privados/espera-assincrona-20261018/fontes-assincronas.json) contém cada chave, classe, contratos e parâmetros efetivos de agenda. Os números abaixo contam chaves registradas, incluindo variantes próprias/revenda. Parâmetros de primeira conferência, tentativas e timeout de e-mail **não são promessa de entrega**.

| Família | Chaves | Espera implementada |
|---|---:|---|
| ONR — visualização/inteiro teor | 4 | `registradores_matricula`/`registradores_certidao` e suas diretas; duas etapas. Inteiro teor usa horas úteis e prazo configurado de 240 min; a direta confere em 30 s corridos, sem transformar emissão em horas corridas. |
| ONR — Pesquisa Prévia | 1 | `pesquisa_previa_bens`: espera curta até 180 s após aceite; prazo típico configurado de 5 min, com acompanhamento posterior. |
| TJMS | 6 | `certidao_tjms`, `certidao_tjms_direta`, `certidao_tjms_criminal`, `certidao_tjms_falencia`, `certidao_tjms_crime_militar`, `certidao_tjms_inventarios`. Todas em duas etapas; primeira conferência direta em 5 min, revenda em 60 min. |
| TJSP | 17 | SAJ/eproc, classes e graus próprios/revenda; 16 em duas etapas e criminal de 2º grau por e-mail. |
| TJSC | 1 | `certidao_tjsc`, duas etapas. |
| TJAL | 3 | Cível, criminal e falência, duas etapas. |
| TJRJ | 4 | Cível, falência, criminal e fazendária, duas etapas. |
| CJF/TRF unificada | 5 | Cível/criminal próprios/revenda e eleitoral; e-mail quando a origem não entrega imediatamente. |
| TJGO assistidas | 13 | Classes e modelos assistidos, entrega por e-mail; orçamento/aprovação não equivalem a pedido emitido. |
| Demais assistidas | 7 | `obito_registro`, `certidao_obito`, `certidao_florestal_mg`, `cetesb_cnd`, `cartorio_pj_certidao`, `svma_certidao_ambiental`, `pref_sp_multas_unai`; e-mail, com timeouts configurados de 5 a 45 dias conforme a fonte. |

O backlog de agosto em `docs/verticais/advocacia/backlog-fontes-assincronas.md` não é inventário atual: sua lista de sete não inclui a expansão posterior. Em particular, `CertidaoTrf3Fonte` hoje é single-call, não implementa `FonteEntregaEmail`; não entra na espera documental por analogia. Direct Data `201`/`202` são hoje classificados como `retry` pelo provider: constituem lacuna de correlação/resgate por `consultaUid`, não pedido documental persistido já implementado. Pendura por indisponibilidade da origem é outra situação transversal, com retomada própria; a tela deve distinguir indisponibilidade de documento aceito em emissão. Polling interno de segundos, como CND Federal/CNDT, não equivale a entrega documental diferida.

### Caso 989 e regra vigente de prazo

Leitura somente local em 18/10: lote **989**, origem API, `status=concluido`; resultado 1933 com `status=sucesso`; pedido **107**, tipo `registradores_certidao`, ainda `estado=processando`. O protocolo foi confirmado às **02h48min09 BRT de 18/10**; na leitura, a última conferência sem PDF era **07h46min29 BRT**. O aceite do pedido não comprova emissão nem entrega do documento. A apresentação canônica deve usar o estado documental aberto para mostrar **Em emissão**, mesmo quando o lote já encerrou sua etapa inicial.

**Definido em 18/10, após pesquisa autorizada:** o prazo de 4h do inteiro teor é em **horas úteis**, conforme o prazo congelado do cartório/tipo/via de busca. Não existe teto universal de 4h para toda fonte assíncrona. Os horários dos mockups eram ilustrativos; o componente usa a previsão real persistida ou o relógio de expediente no servidor. No lote989/pedido107, `prazo_minutos=240`, a previsão persistida é **19/10/2026 às13h00 BRT**, após a abertura de referência às09h de segunda. Não alterar o prazo ao reabrir a página.

Evidências primárias consultadas em18/10: [manual RI Digital v3.0, de09/06/2026, pp.11–12](https://ridigital.org.br/Downloads/SAEC_CertidaoDigital.pdf), cujo formulário ilustra o prazo de4h úteis; [Termos v1.4, seçãoIV](https://ridigital.org.br/Auth/frmTermosAcessoUnico.aspx?AspxAutoDetectCookieSupport=1), que define horas úteis como o expediente da serventia e remete aos prazos por serviço/UF; [TJSP, certidões de2º grau](https://portal.tjsp.jus.br/Certidoes/Certidoes/CertidoesSegundaInstancia), com prazo de cinco dias para os casos descritos; [TJSC, certidões de2º grau](https://www.tjsc.jus.br/web/carta-de-servicos-ao-cidadao/certidoes-da-distribuicao-de-segundo-grau), com análise em até cinco dias úteis. Essas páginas comprovam a diversidade de prazos; não autorizam copiar um prazo para modelos/canais diferentes.

Na tela, `prazoInicialMinutos`, próxima conferência e `prazoEmailDias` **não viram SLA de emissão**. Sem prazo confirmado, exibir “Prazo de emissão não informado pela origem”; Pesquisa Prévia usa estimativa de minutos, sem máximo inventado. Ao vencer a previsão, mostrar atraso e continuar o acompanhamento previsto no motor, sem reiniciar o relógio nem anunciar documento disponível. `DISPONIVEL` ainda aguardando persistência final aparece como “Finalizando entrega”; só o encerramento da entrega/falha retira o painel.

Elementos comuns implementados: documento/fonte/alvo, protocolo, estado atual, previsão absoluta em Brasília calculada no servidor, última conferência quando há timestamp próprio, etapas sem percentual inventado e continuidade ao sair. `updated_at` não prova uma consulta à origem, pois também muda em claims/reagendamentos. Resultados e detalhes anteriores ficam acessíveis em expansão; compras repetidas e relatório não são promovidos durante a espera. Download só após PDF válido; os avisos continuam nos canais existentes, sem criar disparo novo.

### Fila fora do expediente e limites da validação

- Aceitar/protocolar no portal digital fora do expediente é diferente da emissão pelo cartório. O pedido989 foi efetivamente aceito no domingo; não foi necessário reagendar ou repetir o ato. A previsão começa a consumir minutos úteis na próxima abertura.
- Agenda paga (`FonteEntregaEmHorasUteis`, sem `FonteConferenciaEmSegundos`) usa `somarMinutosUteis`: pula noites, fins de semana e feriados. Corrigida uma lacuna: um job vencido, recuperado após o fechamento/reinício, agora revalida a janela **antes da chamada externa**, reagenda na próxima abertura e não consome tentativa.
- Conferência própria contínua mantém a exceção autorizada: leitura em30s corridos, inclusive fora do balcão; prazo de emissão e limite de acompanhamento continuam úteis. Persistir um PDF que já chegou também não depende de o cartório estar aberto.
- **Limite real:** em produção o calendário é global, `America/Sao_Paulo`, seg–sex09h–16h, com feriados nacionais/móveis e extras configuráveis. Isso é expediente de referência, **não homologação por serventia**, nem prova de todos os feriados municipais/estaduais. A tela diz “expediente considerado na previsão”. Pesquisa pública de Lages encontrou horários divergentes em diretórios secundários; a página do RIB-SC não comprovou o expediente da serventia. Não substituir a janela por esses dados. Aferir calendários locais segue pendência explícita.

Validação: **91 testes PHP / 503 asserções**, incluindo `EsperaDocumentoTest`, agenda, motor de inteiro teor, pedido próprio, acompanhamento, relógio e view do lote. O teste novo percorre todos os contratos assíncronos do registry sem rede; confere isolamento de conta, deduplicação comercial/direta, prazo congelado, atraso, ausência de SLA e jobs fora do expediente. `tests/Frontend/espera-documentos.test.mjs` aprovou **13 cenários Chromium**, com Blade real em banco isolado e rede interceptada, cobrindo 1440/390/320px claro/escuro, contraste dos textos ≥4,5:1, foco/hover, expansão/teclado, alternância, polling, erro/reconexão, 403, encerramento único e limpeza SPA. Contraste do CTA escuro corrigido após a medição. Evidências em `assets-privados/espera-assincrona-20261018/validacao/`. Navegador headless; sem aparelho físico ou emissão paga.

Log: 18/10/2026 — Inventário de 61 chaves por contratos reais, lote 989/pedido107 conferidos e três propostas raster salvas em `assets-privados/espera-assincrona-20261018/`; sem chamadas pagas, emissão, alteração da UI ou mudança de prazo em produção.

Log: 18/10/2026 — Felipe escolheu “Espera com foco” como referência visual canônica; implementação e regra de prazo concluídas na atualização abaixo.

Log: 18/10/2026 — Espera com foco implementada para todos os contratos assíncronos; regra de horas úteis comprovada por fontes primárias, lote989 conferido sem rede e fila paga protegida contra execução fora da janela. Protocolo digital e conferência própria contínua preservados; calendários por serventia continuam não homologados.

## Topo compacto e linhas completas no catálogo — 18/10/2026

- [x] Fontes abre com “Escolha as fontes” e um controle integrado logo ao lado: ícone, nome de quem será consultado (ou quantidade de alvos), seta de detalhes e Editar no mesmo contorno. Documento e remoção ficam na expansão por clique/teclado; no celular o controle ocupa uma linha própria abaixo do título. Identidade não fica mais solta no meio do cabeçalho.
- [x] Páginas cheias do catálogo por alvo usam 18 cards no desktop/tablet, fechando linhas em duas ou três colunas; celular mantém 10. Filtros, seleção, navegação e âncora ao redimensionar preservados; monitoramento mantém sua paginação. A última página mostra somente o restante real do catálogo.

Log: 18/10/2026 — Chromium com Blade real, dados sintéticos e rede interceptada em 1440/1024/768/390/320 px claro/escuro; duas empresas e pessoa única, expansão/edição, paginação sem repetição e linhas completas conferidas. No cenário com duas empresas, primeiro card subiu de 766,5 para 534 px no desktop e de 989,8 para 888,4 px em 320 px. Regressão em `consulta-barra-sidebar.test.mjs`; capturas em `/tmp/consulta-topo-20261018/`. Sem chamada paga.

Log: 18/10/2026 — Revisão solicitada do alvo no cabeçalho: nome/quantidade, detalhes e Editar agrupados junto ao título; Chromium 1440/1024/390/320 px claro/escuro com conta sintética, foco/expansão/edição e paginação preservados. Capturas em `/tmp/consulta-identidade-20261018/`; catálogo permanece compacto, sem chamada paga.

## Fechamento dos modais — 18/10/2026

- [x] Modais de telefone, placa, matrícula e CPF pelo nome fecham ao clicar no fundo e oferecem X acessível no cabeçalho, com área de 44 px. Clique dentro ou arraste iniciado no modal não fecha. Escape, retorno de foco, rascunho da visita e bloqueio durante envio/descoberta permanecem com as mesmas regras.

Log: 18/10/2026 — `consulta-especifica.test.mjs` confere clique fora, arraste, X e retorno de foco, além dos fluxos de cotação/validação/recuperação; Chromium em 1440/1024/390/320 px, claro/escuro, com Blade real, dados sintéticos e rede interceptada. Capturas em `/tmp/consulta-modais-fechar-20261018/evidencias/`; sem chamadas pagas.

## Barra de seleção em destaque — 17/10/2026

- [x] Alvos e Fontes usam painel flutuante com superfície do tema, borda azul, sombra e mais respiro. Seleção/total maiores, revisão em botões e ação principal azul de pelo menos 48 px; no celular a ação ocupa a largura inteira. Reserva de rolagem e foco continuam medidas pela altura real da barra.

Log: 17/10/2026 — Chromium com Blade real e dados sintéticos em 1440/1024/768/390/320 px, claro/escuro: seleção, cotação, painel de fontes, foco, alternância de tema e ausência de overflow aprovados em `tests/Frontend/consulta-barra-sidebar.test.mjs`. Capturas em `/tmp/consulta-barra-verificacao/`; sem chamadas pagas. [Sidebar fixa até o fim da página](../../plataforma/sidebar.md#posição-durante-a-rolagem--17102026).

## Matrículas em cartões e entrada nova em destaque (17/10/2026)

- [x] Cartões expansíveis com matrícula, cartório/localidade e situação; detalhes, associação, data e abertura gratuita ficam na expansão. Após escolher o serviço, um campo compacto recebe a matrícula/CNM e filtra o acervo sem expandi-lo ao digitar. O formulário aparece diretamente; acesso à lista em faixa azul suave com ícone, título “Matrículas da conta”, apoio e ação “Ver lista”, com seta SVG de traço. Digitar ou selecionar um cartão preenche o mesmo formulário, sem escolha entre nova/existente nem etapa Continuar. Filtros e paginação preservados. [Decisão e validação](fluxo-por-alvo.md#lista-de-matrículas-em-cartões--17102026).

Log: 17/10/2026 — Lista redesenhada conforme opção 2, com prioridade para digitar matrícula nova solicitada pelo usuário; Chromium em desktop/celular claro/escuro, dados sintéticos e transporte interceptado. Abertura local gratuita, complemento de referências e confirmação de valor preservados; sem chamada paga.

Log: 17/10/2026 — Simplificação solicitada pelo usuário: removidos os botões nova/existente e a busca duplicada; campo único sempre acessível após escolher o serviço, com máscaras, cartões e confirmação de valor. Revisão Chromium em 1440/1024/390/320 px claro/escuro, sem chamadas pagas.

Log: 17/10/2026 — Formulário compacto visível inicialmente, orientação explícita para UF/município/cartório e acervo recolhido; triângulo nativo substituído por seta de traço. Chromium desktop/celular claro/escuro verifica tamanho estável ao digitar e expansão por teclado, sem chamadas pagas.

Log: 17/10/2026 — Acesso à lista com mais respiro, fundo de destaque, ícone de documento, título/apoio e ação Ver lista/Ocultar; revisão Chromium desktop/celular claro/escuro, com formulário acessível e sem consultas pagas.

## Avisos e máscaras nos modais (17/10/2026)

- [x] Telefone, placa, matrícula e busca por nome mostram a orientação abaixo de cada campo, destacam o erro e focam o primeiro problema. O aviso desaparece ao corrigir o dado; campos ocultos não bloqueiam a consulta. Máscaras compartilhadas preservam telefone com DDD/DDI, CPF/CNPJ, placa, matrícula/CNM e nomes, inclusive na colagem e reabertura; motivo permanece texto livre.

Log: 17/10/2026 — Validação acessível substitui o balão genérico do navegador nos modais; testes de máscaras e Chromium em 1440/1024/390/320 px, claro/escuro, verificam erros, correção, foco, cotação e recuperação sem chamadas pagas.

## Consultas específicas em modal — implementado (17/10/2026)

- [x] CPF pelo nome preserva seu modal e a escolha de homônimos; telefone, veículo e matrícula confirmam dados/preço em modal e seguem ao executor atual. Telefone não pede associação: cadastra o titular como Cliente pelo CPF/CNPJ retornado e vincula o resultado a ele, reaproveitando o cadastro existente. Matrícula oferece visualização/inteiro teor antes da lista local paginada e distingue abrir documento existente de novo pedido. Pessoa ou empresa mantém Alvos → Fontes. [Contrato e validação](fluxo-por-alvo.md#implementação-dos-modais--17102026).

Log: 17/10/2026 — Modais implementados com cotação presa à conta/ator, recusa de preço alterado antes do débito e recuperação de envio incerto; telefone cadastra/vincula o titular como Cliente sem seleção anterior. 131 testes/573 asserções e Chromium 1440/1024/390/320 px claro/escuro aprovados com dados sintéticos e rede interceptada; sem chamada paga. Limites da suíte ampliada registrados no contrato.

## Redesign Alvos/Fontes — opção 5 (17/10/2026)

- [x] Implementado **Catálogo por categorias**, com campo principal da etapa 1 maior e destacado. Decisão, imagens, arquivos, invariantes e critérios de aceite no [plano de implementação](fluxo-por-alvo.md#plano-de-implementação--opção-5-catálogo-por-categorias-17102026).

Log: 17/10/2026 — Alvos/Fontes implementados conforme opção 5: carteira em cartões, campo ampliado, categorias responsivas e planos salvos em aba própria. 72 testes principais aprovados e Chromium em 1440/1024/390/320 px, claro/escuro, com Blade/shell reais e dados sintéticos; limitações e quatro falhas nas suítes ampliadas registradas no [plano](fluxo-por-alvo.md#implementação-e-verificação--17102026). Sem execução paga.

- [x] Revisão de densidade e leitura: topo compacto com campo grande, busca mobile em linha inteira, nome/descrição/preço antes dos selos, categoria no título e contagens explicadas. Síntese na barra; revisão por alvo e cobrança em expansão. [Comparação e verificação](fluxo-por-alvo.md#revisão-de-densidade-e-barras--17102026).

Log: 17/10/2026 — Oito ajustes da revisão aplicados; 72 testes principais/317 asserções aprovados. Comparação Chromium desktop/celular claro/escuro com renderização Blade real, dados sintéticos e rede interceptada, incluindo rolagem e foco; sem alteração comercial ou execução paga.

- [x] Corrigido o recorte esquerdo de “Buscar ou adicionar”; Fontes mobile com alvos recolhíveis e contagem, busca antes do aviso CPF, categoria/classificação separadas por “·” e links curtos na barra de 320 px.

Log: 17/10/2026 — Borda e foco das abas conferidos nos dois temas; busca em 390 px subiu de 1073,8 para 673,8 px. Chromium com Blade real em 1440/390/320 px: expansão por teclado, edição, seleção e links sem quebra; conta sintética/rede interceptada, sem mudança comercial.

- [x] Removidos o texto de apoio abaixo da busca de Alvos e o bloco duplicado “Seu plano / cota / Como funciona” nas etapas Alvos e Fontes; informações da conta permanecem no cabeçalho. Buscar ou adicionar/Colar lista usam abas de texto, com sublinhado na opção ativa e toque mínimo de 44 px.

Log: 17/10/2026 — Remoções e abas discretas solicitadas pelo usuário; contador de selecionados e cabeçalho preservados. Renderização real revisada em desktop/celular claro/escuro, com conta sintética e rede interceptada; troca de modo e foco conferidos.

- [x] Busca e carteira de Alvos separadas por divisória e respiro: 24 px de cada lado no desktop e 20 px no celular.

Log: 17/10/2026 — Separação visual solicitada pelo usuário; campo grande e lista preservados. Conferência Chromium desktop/celular claro/escuro com Blade real e dados sintéticos.

- [x] Mais respiro apenas na seção superior de Alvos: trilha, título, tipos de consulta, abas, rótulo, campo e contador. Cartões e filtros da carteira preservados.

Log: 17/10/2026 — Espaçamento da seção de cima aprovado pelo usuário (“perfeito aprovado”); revisão em 1440/390/320 px claro/escuro com Blade real e dados sintéticos, campo na primeira tela mobile e carteira preservada.

## Inclusão e classificação no catálogo — 17/10/2026

- [x] Cada card identifica **Ordinária** ou **Extraordinária** segundo `EscadaPlanos::ordinaria()`. O rótulo não depende do preço zero, da disponibilidade operacional ou do plano da conta.
- [x] Consulta coberta pela cota disponível mostra **Incluso**, com explicação de consumo por alvo no tooltip. Sem cota, permanece o preço avulso; planos investigativos respeitam seus eixos próprios. Emolumentos e serviços sob orçamento não são anunciados como gratuitos. A indicação não reserva cota nem altera `preco`: a revisão distribui as unidades entre os alvos e confirma o total.

Log: 17/10/2026 — Catálogo com classificação explícita e inclusão conforme cota. Sete testes/541 asserções e Pint aprovados em banco exclusivo; revisão Chromium 1440/390/320 px claro/escuro com Blade real, contas sintéticas e rede interceptada. Capturas em `/tmp/catalogo-cota-20261017/`; sem consultas externas ou alteração da cobrança.

## Cabeçalho do resultado — 16/10/2026

- [x] Corrigida regressão após mover o relatório: filtro da mesa usa exclusivamente o campo Buscar fonte, sem confundir o checkbox de senha com a busca. Abas, índice e seletor mobile usam seletores próprios; restauração de snapshot não duplica a barra de ações.

Log: 16/10/2026 — Falha reproduzida no Chromium (Panorama filtrado pelo valor do checkbox e busca sem resposta). Regressão em `tests/Frontend/consulta-mesa-controles.test.mjs` cobre fontes, múltiplos alvos, busca, senha e restauração SPA nos dois temas; dados sintéticos, sem consultas externas.

- [x] Removido o caminho “Consultas / Resultado”; o cabeçalho vazio não reserva espaço após as ações passarem à mesa.

Log: 16/10/2026 — Remoção do breadcrumb solicitada pelo usuário; ações da consulta preservadas.

- [x] Nova consulta e Gerar relatório alinhados às abas Mesa de análise/Panorama no desktop, abaixo delas no celular. Número e data da solicitação reposicionados no rodapé; sem mesa disponível, ações mantêm o cabeçalho como fallback.

Log: 16/10/2026 — Ajuste revisado no Chromium em desktop/celular, claro/escuro, com Blade real e dados sintéticos do banco isolado; nenhuma consulta externa. Evidências em `storage/app/evidencias-frontend/consulta-barra-agrupada-20261014/`.

## Relatório investigativo completo — 16/10/2026

- [x] PDF de **Contatos, endereços e parentes pelo CPF** incorpora o comprovante arquivado dessa consulta, identificado como comprovante OficialData de base privada, sem apresentá-lo como certidão oficial. O resumo mostra quantidades de endereços, telefones, e-mails e parentes; listas continuam por extenso.
- [x] Todos os endereços distintos entram nas imagens do comprovante novo. Ao exportar resultado antigo, o relatório complementa as imagens que o comprovante incorporado ainda não registra. Endereço sem imagem permanece com aviso; disponibilidade, precisão e orçamento de mapas continuam valendo. Fotos já presentes no comprovante incorporado não são baixadas nem impressas outra vez. Arquivos originais não são regravados.

Log: 16/10/2026 — Testes de relatório, comprovante, isolamento de conta, documento excluído, lista com seis endereços, indisponibilidade e reutilização de imagens; amostra PDF sintética revisada. Nenhuma reconsulta ao bot ou chamada externa de mapas na validação. Evidências em `assets-privados/relatorio-investigativo-20261016/`.

## Titularidade e telefones no comprovante — 16/10/2026

- [x] Resultado de **Contatos, endereços e parentes pelo CPF** oferece **Buscar titularidade** em cada telefone único, inclusive nas linhas recolhidas depois da quinta. A fonte e o número seguem preenchidos para revisão e confirmação. PDF do comprovante imprime os números por extenso com DDD, preservando a lista completa entre páginas; arquivos já arquivados não são regravados.

Log: 16/10/2026 — 41 testes/194 asserções aprovados, incluindo extração do PDF com 36 telefones e verificação dos atalhos por número. Chromium em 1440/390/320 px, claro/escuro: número preenchido, expansão após a quinta linha e navegação conferidos com dados sintéticos; PDF renderizado revisado. Evidências em `/tmp/titularidade-20261016/`. Nenhuma consulta paga ou chamada à origem.

## Matrícula: cópia opcional para leitura — 16/10/2026

- [x] No documento local de Visualização de Matrícula, **Opção de leitura do PDF** abre a ação **Baixar cópia sem a tarja**. O fluxo padrão abre o original. A cópia remove apenas a tarja diagonal conhecida, mantendo ONR e rodapé/data; continua sendo visualização, sem valor de certidão. Disponível também pela API, por escolha a cada download. [Contrato, formato aceito e limites](../../provedores/onr/README.md#cópia-opcional-de-leitura-da-matrícula--16102026).

Log 16/10/2026 — 27 testes/139 asserções e revisão Chromium do card real em 1440/390/320 px, claro/escuro: contraste, foco, hover, toque 44 px, recolhimento inicial e alternância de tema aprovados. Evidência privada em `assets-privados/onr-copia-leitura-20261016/`. Sem nova consulta/emissão ou envio ao cliente.

- [x] 2026-10-15 — Histórico identifica pedidos assistidos pela origem explícita “Suporte”; lote #971 corrigido por evidência de execução, sem reclassificá-lo como API nem alterar cobrança/documento.

Log: 15/10/2026 — Origem compartilhada entre cliente/admin validada com testes e Pint. Entrega ONR sincroniza o bloco direto do mesmo protocolo; lote #971 deixou de aparecer “Em emissão”. Revisão Chromium 1440/390 px claro/escuro, HTML real, rede externa bloqueada; capturas em `/tmp/suporte-visual/`.

## Marcas oficiais nas CNDs — 15/10/2026

- [x] Resultados de CND estadual/municipal identificam a origem pelo lugar consultado: 27 UFs e 73 municípios distintos do catálogo (78 grafias/aliases, incluindo Piumhi/MG pelo caminho próprio). O componente compartilhado atende lote, resposta durante processamento, perfis, Score Fiscal e clearance; a Mesa Editorial reutiliza a marca no índice lateral e no cabeçalho, com nome do órgão.
- Acervo local em `public/images/orgaos/territorios/`: 100 originais, 60 SVGs e 40 rasters com lado maior de pelo menos 200 px para uma imagem de até 46 px na ficha. Sem ampliação artificial. Procedência, URL original, dimensões e SHA-256 em `resources/data/marcas-cnd.json`; metadados de procedência não entram no payload visual.
- `App\Support\Consultas\MarcaCnd` prioriza o lugar informado na resposta, depois `_alvo_contexto`, com reserva no endereço histórico. Nunca combina a cidade da sede com uma UF diferente escolhida para consultar. A CND própria de MG sempre identifica MG; sem município/UF identificáveis ou sem ativo cadastrado, permanece a placa da fonte. Novos municípios exigem cadastrar sua marca no acervo; a mudança não altera cobertura, preço, gates, documentos oficiais ou conectores.

Log: 15/10/2026 — Marcas territoriais incorporadas aos resultados compartilhados. 72 testes PHP/630 asserções, Pint e Chromium em 1440/390 px, claro/escuro, com seleção de fonte, teclado/foco, alternância de tema e ausência de overflow/erros JS; 100 imagens decodificadas e acervo revisado visualmente. Evidências em `storage/app/arquivo-assets-20261015/historico-referencia/marcas-cnd-20261015/`, com Blade real e dados sintéticos em banco isolado. Sem consulta fiscal externa ou débito; não constitui smoke dos conectores. Sem build Vite: assets locais e Blade.

## Busca como foco da página — 15/10/2026

- [x] “Outras formas de consultar” em faixa horizontal no celular: botões de pelo menos 44 px, rótulos completos, indicação para deslizar e espaço para exibir a última opção sem corte. Desktop mantém a disposição existente.

Log: 15/10/2026 — Faixa revisada no Chromium em 1440/900/390/320 px, claro/escuro: uma linha no celular, última opção alcançável, troca de entrada, foco, modais, seleção/avanço e tema aprovados; sem overflow da página. Capturas em `storage/app/arquivo-assets-20261015/historico-referencia/consulta-opcoes-mobile-20261015/`; dados sintéticos, sem consulta externa.

- [x] Etapa Alvos abre com a busca em destaque, antes dos tipos de entrada e da ajuda de cota. Campo central no desktop, visível na primeira tela mobile, título explícito, ícone e foco com contraste nos dois temas. Abas mobile em faixa horizontal; carteira e selecionados abaixo. Destaque visual sem abrir o teclado automaticamente.

Log: 15/10/2026 — Blade/layout real com dados sintéticos no Chromium em 1440/900/390/320 px, claro/escuro: busca na primeira tela, colar lista, tipos de entrada, modal nominal, ajuda, seleção/avanço e alternância de tema aprovados; sem overflow ou erro JS. Teste HTTP existente de abertura aprovado (3 asserções). Capturas em `storage/app/arquivo-assets-20261015/historico-referencia/consulta-busca-central-20261015/`; sem consulta externa ou sessão real de produção. CSS próprio, sem build Vite.

## Leitura dos PDFs — 14/10/2026

- [x] Consulta/lote e comprovante: resultado antes do alcance e cadastro, achados separados de pendências, fonte/data junto do retorno. [Inventário, evidências e limites](../relatorios-pdf/pdf-executivo-redesign.md#revisão-integral-de-leitura--14102026).

Log: 14/10/2026 — Revisão PDF validada com exemplos renderizados locais; sem chamadas pagas ou substituição de documentos arquivados.


- [x] 2026-10-14 — **"Consultar novamente" do lote à la carte abre a tela de consulta preenchida** (alvos, fontes e dados do lote, editáveis), no lugar do modal que refazia tudo a preço cheio com a UF congelada — o lote 930 repetiria MS. Lugar escolhido volta junto (UF + município) só quando diverge da sede; aviso "Refazendo a consulta #N". Catálogo de fontes sem N+1 de assinatura: 1.180 → 258 queries e 3,6 s → 0,76 s no servidor (conta 1). Contrato: [reconsulta-manual-por-fonte.md](../../plataforma/camada-consultas/reconsulta-manual-por-fonte.md).
- [x] 2026-10-14 — Reconsulta traz de volta a fonte descartada por cobertura/dado/pausa (930→947 perdeu a CND Municipal, coberta em Itajaí). SINTEGRA `NAO_ENCONTRADA` vira **"Sem IE"** ("não é contribuinte de ICMS nesse estado"), não "Não encontrada" + "verifique o dado informado".

## Frente aprovada — refatoração total do resultado

- [x] Prévia leve da primeira página do documento arquivado, carregada apenas para a fonte selecionada e visível; abertura/download preservados. Relatório automático pela visão ativa: advogado/imobiliária sem EFD, contador com acervo; seções fiscais vazias omitidas. [Contrato e capturas](resultado-mesa-editorial.md#prévia-do-documento-e-perfil-automático--14102026).

Log: 14/10/2026 — Miniatura autenticada, cache e fallback sem busca externa; padronização “Gerar relatório” no componente compartilhado e botões avulsos. Validação isolada de dono/exclusão/falha, perfil, dados presentes/ausentes e Chromium desktop/celular claro/escuro; sem alteração dos originais ou cobrança.

- [x] Barra agrupada aprovada para Organizar/Monitorar/Consultar novamente, abaixo do resultado; reconsulta destacada, ações da equipe em expansão própria. “Exportar” virou “Gerar relatório”, com ícone de documento; PDF/senha preservados e perfil automático na revisão seguinte.

Log: 14/10/2026 — Opção 3 aplicada sem alterar dados, cobrança ou destinos das ações. 58 testes PHP/425 asserções e 20 cenários Chromium aprovados (1440/1024/390/320 px, claro/escuro; equipe, permissões, processos, reconsulta legada, modelo/senha, foco/hover/tema). Capturas completas e limites em [resultado-mesa-editorial.md](resultado-mesa-editorial.md#barra-agrupada-e-gerar-relatório--14102026).

- [x] O botão de sinalizações abre e fecha a lista do alvo ao clicar novamente; cabeçalho recolhível e estado acessível sincronizados, sem mudança de layout.

Log: 14/10/2026 — Sinalizações com alternância no mesmo botão; abertura/fechamento por clique e teclado, cabeçalho e troca de tema validados no Chromium em 1440/390 px, claro/escuro (4 cenários). Capturas completas em `storage/app/evidencias-frontend/consulta-sinalizacoes-toggle-20261014/`, com dados sintéticos e sem consulta externa.

- [x] Ajuste de altura e rolagem lateral desfeito a pedido do usuário; composição anterior restaurada.

Log: 14/10/2026 — Revertida a tentativa de reduzir a altura pelo conteúdo: a rolagem interna foi rejeitada.


- [x] Estados coerentes no resultado e histórico: irregular/positiva em vermelho, regular/negativa/correta em verde (incluindo positiva com efeitos de negativa), falhas/indeterminação em âmbar. “Não encontrado” tem categoria própria em cinza, com selo de ausência; histórico conta todos os alvos sem duplicar fonte comercial/caminho direto e discrimina os desfechos.

Log: 14/10/2026 — Revisão de `EstadoFonteConsulta` e histórico usando os mesmos blocos da tela: texto/selo/índice/Panorama coerentes, documentos só disponíveis com arquivo acessível, indeterminação/indisponibilidade/falha discriminadas e deduplicação fonte×alvo. 132 testes PHP/544 asserções e 20 cenários Chromium (1440/390 px, claro/escuro) aprovados; dados sintéticos, sem chamadas pagas. Capturas completas em `storage/app/evidencias-frontend/consulta-status-revisao-20261014/`.


- [x] Revisão desktop: selo verde consistente com celular, indicadores de estado nas fontes, síntese compacta e coluna de documentos ajustada.

Log: 14/10/2026 — Comparação visual desktop claro/escuro com a referência aprovada; screenshots completos em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/consulta-mesa-desktop-20261014/`.

- 2026-10-14 — Selo verde com check restaurado junto ao status no celular para documento disponível, regularidade, certidão negativa e cadastro ativo; demais estados mantêm o texto original.

- [x] Ajuste mobile após prints do lote 930: busca/seletor compactos, documento antes dos campos, status no cabeçalho, avisos clicáveis e barra da conta sem prender a leitura.

Log: 14/10/2026 — Revisão com fixture que reproduz a densidade dos prints; capturas completas em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/consulta-mesa-mobile-20261014/`.

- [x] 2026-10-14 — Usuário aprovou a **opção 1: Mesa Editorial** (“incrivelmente perfeito”). [Imagem, especificação e roteiro de implementação](resultado-mesa-editorial.md).
- [x] Página inteira implementada conforme a Mesa Editorial: identidade, síntese, índice, leitura e documentos, com sinalizações clicáveis, em desktop/celular e claro/escuro. [Comparação com a referência e validação](resultado-mesa-editorial.md#implementação-e-verificação--14102026).

Log: 14/10/2026 — Refatoração integral entregue e comparada à imagem aprovada; 36 combinações no Chromium, 44 testes principais e comprovante/expansão SIGEF aprovados. Três expectativas antigas de preço/cobertura da suíte ampliada registradas na especificação. Capturas em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/consulta-mesa-editorial-20261014/`; sem chamadas externas.


- [x] 2026-10-14 — Resultado com **Panorama por Fonte** e **Mesa de Análise**: busca por nome/resultado, cards resumidos, índice desktop e seletor mobile. A leitura reutiliza os nós e ações existentes, sem duplicar comprovantes nem alterar cobrança. Melhoria progressiva restrita às fichas do resultado; outras telas e a Rede Oficial preservam seus comportamentos. Substitui, nesta superfície, a abertura simultânea dos corpos de todas as fontes.

Log: 14/10/2026 — Direção visual aprovada pelo usuário (Mesa + Panorama). Render Blade com dados sintéticos e Chromium em 1440/390/320 px, claro/escuro: busca, seleção, alternância, teclado e ausência de overflow conferidos. 32 testes de resultado aprovados; duas falhas reproduzidas também nas views anteriores (frase da Rede Oficial e expectativa de ausência de “Não concluída”), sem alteração nesta entrega. Capturas em `assets-privados/consulta-mesa-20261014/`. Sem chamadas externas. Revisão visual usa ambiente isolado; não é homologação com sessão real de produção.

- [x] 2026-10-14 — Respostas e comprovantes abrem automaticamente durante o processamento, sem “Explorar resposta e comprovantes”. O painel acompanha a fonte disponível mais recente do alvo; seleção manual mantém a fonte escolhida, inclusive enquanto aguarda a resposta. Snapshots idênticos preservam o HTML e não repetem requisições; atualizações não mudam foco/rolagem. Falha de carregamento oferece nova tentativa.

- [x] 2026-10-14 — Alvos → Fontes reutiliza o catálogo já montado para validar o prefill e contar fontes futuras; painéis de cobertura carregam somente ao abrir, por endpoint autenticado. Medição de renderização AJAX com chamadas externas bloqueadas: 462 → 302 queries e 3.407.663 → 3.067.426 bytes de HTML, em uma conta de amostra; tempo observado ~1,3 s → ~0,7 s, sem incluir rede/navegador. Contrato e validação em [fluxo-por-alvo.md](fluxo-por-alvo.md).

- [x] 2026-10-14 — Etapa Fontes abre o processamento pela navegação SPA com entrada suave; ao montar a Rede Oficial, rola até o canvas abaixo da topbar. Movimento reduzido usa posicionamento instantâneo; âncoras, posição restaurada e atualizações do progresso não repetem a rolagem.

- [x] 2026-10-14 — Etapa Alvos mostra a barra inferior de avanço também no desktop ao selecionar um alvo, com resumo e “Escolher fontes”, mantendo o botão lateral. Remover o último alvo oculta a barra.

Log: 14/10/2026 — Barra com o visual da etapa Fontes revisada no Chromium com Blade real e dados sintéticos em 1440/900/390/320 px, claro/escuro: seleção, remoção, limpar/desfazer, restauração do rascunho, avanço, hover/foco e alternância de tema aprovados; sem overflow ou erros de JavaScript. Sem consulta externa; CSS/JS próprios dispensam build.

- [x] 2026-10-11 — Prévia compacta do histórico: menos espaço entre cabeçalho, filtros e tabela; células desktop com 8 px de espaçamento vertical e cards mobile mais próximos. Fonte de 14 px preservada; campos e ações de filtro mobile com mínimo de 44 px.

Log: 11/10/2026 — Ajuste visual pedido para avaliação: linhas desktop de 73 para 65 px e mobile de 210 para 196 px na amostra sintética. Chromium em 1440/390 px, claro/escuro, sem overflow; filtros e ações existentes preservados. Evidências em `assets-privados/historicos-layout-20261011/`.

- [x] 2026-10-11 — Topo de Alvos/Fontes simplificado a pedido do usuário: trilha mantida e botão “Suas consultas” para `app.consulta.historico` com `data-link`, substituindo o grupo Saldo/Histórico/Monitoramento. Rótulo visível no celular, toque de 44 px e foco explícito. Renderização HTTP e Pint aprovados; Chromium com Blade real/dados sintéticos em 1440/390/320 px, claro/escuro, contraste/hover/foco/alternância de tema conferidos. Botão e topo cabem em todas as larguras; o preview do layout compartilhado ainda tem overflow em 320 px mesmo ocultando o topo. Detalhes em [fluxo-por-alvo.md](fluxo-por-alvo.md).

- [x] 2026-10-09 — Alvos reinicializa os botões ao voltar/avançar pelo SPA; marca de init pertence ao nó vivo, sem viajar no snapshot HTML.

- [x] 2026-10-08 — Retorno após recarga conserva a seleção e os dados da consulta na mesma aba, com comprovante antes de avançar.

- [x] 2026-10-08 — Entrada por matrícula pergunta se deseja cotar visualização ou certidão de inteiro teor antes de selecionar a fonte; nenhum serviço pré-selecionado. Validado em Chromium com preview e dados sintéticos, desktop/celular (1440/390/320 px), claro/escuro, escolha das duas fontes, cancelamento e matrícula vazia; sem chamada externa.

- [x] 2026-10-08 — Regra geral de relatórios/dossiês: `comprovante_sintetico` exclui anexos e links de PDFs OficialData; certidões oficiais obtidas por integração própria permanecem. **Exceção aprovada em 16/10:** relatório do lote incorpora o comprovante da `investigativa_cpf`, identificado como base privada. Requisições/HTTP/bytes/SHA-256 não saem no template de evidência; coleta interna preservada.


- [x] 2026-10-08 — Etapa Alvos em `/consultas`; endereço antigo redireciona com parâmetros. Etapa Fontes sem alvo válido e remoção do último alvo retornam à etapa 1; SPA e permissões da conta preservadas. Build Vite, sintaxe JS e Pint aprovados; 64 testes aprovados entre a rodada principal e os casos específicos de redirect/seleção vazia. Revisão visual no navegador em desktop/celular e claro/escuro não realizada nesta sessão.

- [x] 2026-10-08 — Passagem Alvos → Fontes e entrada por documento carregam identidade PF durável no `data-prefill`; JavaScript preserva nascimento/filiação recebidos em vez de reinicializar somente nome. Corrige pedido de nascimento já salvo para `cadastro_pf`. 62 testes/251 asserções, Pint e sintaxe JS aprovados; sem consulta externa. Limitação: preview isolado de Blade antigo não inicializou a seleção atual; revisão visual desktop/celular claro/escuro inconclusiva.

- [x] 2026-10-08 — Perfil PF guarda os quatro dados da pessoa escolhida na busca nominal: CPF, nome, nascimento e sexo. Sexo agora persiste em `priv_cpf_cadastro` e retorna na identidade individual/em lote; valores vazios preservam o anterior. Cadastro usa apenas o candidato guardado no servidor, sem nova consulta/cobrança e sem salvar os homônimos descartados.

Validação da persistência nominal: 60 testes/231 asserções aprovados (descoberta, perfil PF e fluxo por alvo), Pint e diff dos arquivos alterados limpos. Coluna adicionada ao banco vigente de forma idempotente; nenhuma nova migration ou chamada ao provedor. Esta correção não altera a interface nem recupera automaticamente sexo de consultas antigas.

- [x] 2026-10-08 — Consulta por nome inteiramente no modal da etapa Alvos: finalidade e preço antes da busca, escolha explícita do homônimo, criação como Cliente e nascimento persistido para as fontes seguintes. A tela só avança por Escolher fontes após salvar; nenhum lote/fonte é pré-selecionado pela descoberta.

Validação: 34 testes do fluxo por alvo, 4 novos testes de descoberta/cadastro e 18 testes do serviço compartilhado em Relatórios, todos aprovados. Cobrança única, estorno, token por conta/ator, candidato autorizado, nascimento durável e recuperação sem nova consulta conferidos. Chromium com Blade/dados sintéticos em 1440/390/320 px, claro/escuro: modal sem navegação, homônimos sem seleção automática, reabertura sem cobrança, cadastro e avanço manual aprovados; screenshots revisadas. Sem chamadas externas pagas. O preview isolado ainda reproduz overflow do cabeçalho compartilhado em 320 px; o modal cabe e rola internamente.

- [x] 2026-10-07 — Card SIGEF Detalhes mostra ficha completa: área, UUID, matrícula/registro, cartório/CNS, município/UF, natureza/SNCR, entrada, técnico e detentores mascarados. Verde significa entrega, não propriedade; positiva no SIGEF é parcela encontrada, não pendência jurídica. Resultado positivo1786/lote842 e PDFs conferidos; dados já salvos, sem reconsulta.

- [x] 2026-10-07 — Rede Oficial (opção 3 aprovada) integrada à tela real: estados, alvos autorizados, respostas/comprovantes persistidos, relógio real, conexões contínuas, entrada suave e borda proporcional às respostas recebidas. Acompanhamento totalmente recolhido após encerrar; resultados em primeiro plano. Contrato e validação abaixo.

- [x] 2026-10-04 — O card compacto “Seu plano” nas duas etapas da consulta mostra consultas e certidões disponíveis sem deslocar o conteúdo principal.

- [x] 2026-10-01 — Cards de pesquisa processual identificam o sistema no título: `TJ / e-SAJ` ou `TJ / eproc`, mantendo grau e estado. Nomes centralizados em `consultas.fonte_nome`, usados pelo catálogo e pela seleção de fontes. Validação: 5 testes/16 asserções.

- [x] 2026-10-01 — CPF/CNPJ sem quebra na carteira, sugestões e relação de alvos; área útil desktop ampliada de 1216 para 1360px. Verificação em Chromium com dados sintéticos em cinco larguras (320–1440px), sem overflow da página.

- [x] 2026-10-01 — Consultas reúne Nova consulta / Histórico / Monitoramento em abas; histórico sai da linha da sidebar.

> 🔴 **Corrigido em 2026-08-15 — este README tinha a realidade invertida.** Dizia que as rotas
> canônicas usam o prefixo `/app/compliance/*` e que `/app/consultas/*` era só compatibilidade. O
> `route:list` prova o oposto: **`/app/compliance/*` não existe** (zero rotas), e são
> `/app/consulta/painel` e `/app/consulta/nova` que estão registradas como Closure com o nome
> sufixado `.legado`. Também contava 9 fontes incluindo CGU e CNJ — a escada fiscal tem 6 pagas, e
> `cnj_improbidade` não existe no registry.

Regularidade fiscal de pessoa jurídica. Estado medido em **2026-08-15**.

- Consulta pelo alvo (duas etapas: Alvos → Fontes), **aberta a todos desde 2026-09-30**: [fluxo-por-alvo.md](fluxo-por-alvo.md). A tela antiga não abre mais — toda entrada é traduzida: [virada-tela-antiga.md](virada-tela-antiga.md).

- [x] 2026-09-06 — Remover a última consulta selecionada na etapa 2 limpa os documentos selecionados e retorna automaticamente à etapa 1 (catálogo).

- [x] 2026-09-06 — Corrigido corte de “Pessoa física” acima do nome nos cards: altura mínima com crescimento pelo conteúdo e categoria sem compressão ou truncamento.

- [x] 2026-09-06 — Rodapé de ações aparece somente com fonte selecionada; resumo, orientação e botão de continuar maiores. Desmarcar a última fonte oculta a barra.

- [x] 2026-09-25 — Piloto por alvo: busca e selecionados compactos, filtros de atenção, rascunho/desfazer e trilha contínua até a revisão ([detalhes](fluxo-por-alvo.md)).

- [x] 2026-09-26 — Etapa de fontes do piloto com resumo dos alvos, relação de fontes selecionadas e remoção individual; continuidade até a revisão.

- [x] 2026-09-30 — Virada: fluxo por alvo para todos, tela antiga traduzida num ponto só (Fase A) ([virada](virada-tela-antiga.md)).
- [x] 2026-09-27 — Piloto com duas etapas, Consultar agora e valor confirmado na seleção de fontes. Periodicidade em Monitoramento; [contrato](fluxo-por-alvo.md#fluxo-atual--duas-etapas-2026-09-27).

- [x] 2026-09-27 — Botão principal Preencher dados abre modal de requisitos; volta a Consultar agora após preenchimento, sem ficha extensa no catálogo.

- [x] 2026-09-27 — Modal com Motivo da consulta compacto, indicação explícita do que falta e detalhes LGPD sob demanda; sem subtítulo redundante.

- [x] 2026-09-27 — Modal de dados ampliado para 720 px, controles de 48 px/texto de 16 px, abertura apenas com “Para: [fontes]”, rodapé sempre visível, orientação para rolar e ver mais e máscaras PF aplicadas na digitação/colagem.

- [x] 2026-09-28 — Etapas Alvos/Fontes harmonizadas no desktop: margens, colunas, seleção lateral e ações; regras exclusivas acima de 1000 px preservam o mobile.

- [x] 2026-09-28 — Etapa 2 com grade estável ao selecionar/remover fontes, orientação inicial e resumo de seleção mais legível ([detalhes](fluxo-por-alvo.md#estabilidade-e-leitura-da-etapa-de-fontes-2026-09-28)).

- [x] 2026-09-28 — Barra da etapa Fontes compacta, navy e arredondada, com valor, detalhes e Consultar agora alinhados no desktop.

- [x] 2026-09-28 — Entradas guiadas por imóvel, telefone e veículo no piloto ([detalhes](fluxo-por-alvo.md)).

- [x] 2026-09-28 — Máscaras JS na entrada de CPF/CNPJ, telefone, placa e matrícula, inclusive colagem e edição no meio do valor.

- [x] 2026-09-28 — Tipo de entrada substitui o campo principal; associação CPF/CNPJ fica recolhida nos modos imóvel, telefone e placa.

Desde 23/12/2026 a exportação do lote é o [Resultado da Consulta](../../plataforma/pdf.md#resultado-da-consulta):
página 1 com o resultado por fonte e, atrás, o comprovante de cada fonte seguido do documento do órgão. Lote com
mais de 10 documentos sai em ZIP pela fila, em Meus Arquivos. "Proteger com senha" cifra cada PDF com o documento
da empresa própria.

## Resultado da consulta — interface (2026-09-07)

- [x] 2026-09-29 — Exportação do lote é **só PDF**. CSV e XLSX saíram do modal, do menu do histórico e do backend (`baixarLote` ignora `formato`; `gerarCsv`/`gerarXlsx`, colunas de planilha e `ConsultaXlsxBuilder` apagados): uso residual, só contador. O botão Exportar some quando o lote não tem resultado.

- [x] 2026-09-28 — Cards e indicadores de fontes não consultadas são omitidos por alvo: a seleção geral do lote não gera placeholders “Não consultada”. Respostas, falhas registradas e emissão em andamento permanecem visíveis; navegação por fonte acompanha os cards. O presenter compartilhado mantém os placeholders nas telas que usam o catálogo completo.

Validação desta regra: 31 testes aprovados nas suítes `ConsultaLoteResultadoEmFocoTest` e `ConsultaLoteDetalheViewTest`, incluindo cinco cenários novos (ausência, exclusão, resposta, falha e emissão). Três falhas de textos antigos na segunda suíte reproduzidas com o controller anterior à mudança: “Participantes consultados”, “Leitura rápida” e “Clientes consultados”. Pint aplicado ao teste; controller aprovado no lint.

- [x] Leitura imediata por fonte: resultado em destaque mesmo recolhido, resumo e datas de apoio; comprovante e autenticidade agrupados em ações compactas.

- [x] 2026-09-22 — “Conferir autenticidade” abre o endereço HTTP(S) fornecido pela fonte em nova aba, como botão ao lado dos dados da certidão. Endereço inválido permanece como texto.

- [x] Redesign de `/app/consulta/lote/{id}`: identificação em destaque, leitura rápida e sinalizações ao lado dos dados essenciais; respostas e comprovantes em uma seção própria.
- Exportar acompanha o cabeçalho dos resultados. Nova consulta, reconsulta e monitoramento ficam em “Próximos passos”, depois das fichas. As ações somem com o resultado durante um retry.
- **Todo alvo** abre o resultado completo, com a primeira fonte já expandida (desde 2026-09-28; antes só lote de um alvo — no lote 785, de 2 alvos, as fichas nasciam fechadas). A ficha pode ser recolhida. Lotes mantêm o status por alvo no cabeçalho e a paginação existente. A ficha única dispensa a grade de certidões duplicada antes das respostas completas.
- Com mais de três fontes, “Ir para uma fonte” abre o cartão correspondente dentro da própria ficha e leva o foco para ele. Navegação de Meus Arquivos e estados de falha, pendência e estorno permanecem disponíveis.
- O painel de movimentação fiscal só aparece quando há dados no acervo para o alvo.
- Estilos restritos à tela, usando tokens dos temas claro/escuro; nomes das fontes quebram linha, texto mínimo de 14 px e controles responsivos.
- Partials: `_resultado-card`, `_resultado-estilos`, `_resultado-acoes` e `_resultado-exportar` em `resources/views/autenticado/consulta/partials/`.

Validação: build Vite concluído; 75 testes / 383 assertions nas suítes de detalhe, resultado em foco, exportação, reconsulta, pendências e relacionamento fiscal. Preview Blade com dados sintéticos no Chromium em 1440, 390 e 320 px, incluindo tema escuro: sem overflow horizontal; exportador, abertura/recolhimento da ficha e navegação/foco por fonte verificados, sem erros de JavaScript.

## Rotas

| Papel | URI | Observação |
|---|---|---|
| **Entrada canônica** | `/app/consultas` (sem `fluxo=alvos`) | `ConsultaController@fontesIndex` desenha `ConsultaAlvosController@index` desde 26/11/2026; sidebar e Ctrl+K |
| Entrada antiga | `/consultas` | 301 para `/app/consultas`, preserva query string; nome `app.consulta.alvos` |
| Fontes | `/app/consultas?fluxo=alvos&alvo=…` | `ConsultaController@fontesIndex`, nome `app.consulta.nova`; sem alvo válido retorna à entrada |
| Alvos legado | `/app/consultas/alvos` | 301 para `/app/consultas`, preserva query string |
| Histórico | `/app/consulta/historico` | |
| Lote | `/app/consulta/lote/{id}` | + `/resultados`, `/status`, `/baixar`, `/retry`, `/retry/pendentes` |
| Legado | `/app/consulta/painel`, `/app/consulta/nova` | Closure, nome sufixado `.legado`. Não linkar em doc novo |

Os cards da entrada canônica usam marcas institucionais hospedadas localmente, resolvidas por
`config/orgaos.php`. Fonte multi-origem ou sem ativo confiável mantém o monograma da categoria;
a tela nunca busca favicon de terceiro em runtime. No mobile, o catálogo pagina 6 cards por vez,
mantém os cards em altura natural, transforma categorias em faixa horizontal e usa navegação
`Anterior · página atual · Próxima`; a barra da trilha respeita a safe area e reorganiza ações sem
alterar o estado dos checkboxes fora da página.

Os cards vendáveis têm uma régua superior na cor da categoria e ganham elevação, borda navy e
realce da marca no hover; teclado recebe o mesmo foco e `prefers-reduced-motion` elimina o
movimento. Esfera e categoria vivem em painéis rotulados equivalentes, com controles de 40 px no
desktop e 44 px no celular, contagem encapsulada, seleção pastel navy e rolagem horizontal sem
barra visível.

**Catálogo e trilha vivem em partials** — `consulta/partials/_catalogo-fontes.blade.php` e
`_trilha-etapas.blade.php` —, com comportamento em `public/js/catalogo-fontes.js` e
`public/js/trilha-etapas.js`, os dois carregados pelo **layout** e não pela view: a navegação SPA
anexa `<script src>` como tag async e a ordem entre dois scripts de view não é determinística. Os
ids da trilha derivam de um `prefixo` (`etapa`). Eram compartilhados com a vitrine do monitoramento
até a **F2 (2026-08-17)**, que fundiu as duas telas — histórico:
[`monitoramento-continuo/README.md`](monitoramento-continuo/README.md).

**No fluxo tradicional de compatibilidade, a etapa 3 é "Revisão e frequência"** (F2, 2026-08-17): além do preço, ela pergunta com que
frequência a seleção repete. `Apenas uma vez` é o default; qualquer outra resposta faz o MESMO POST
cobrar a consulta de hoje e criar a assinatura de monitoramento, com o segundo número
(`depois R$ Y a cada N dias`) ao lado do total. O que não pode ser monitorado roda hoje e fica de
fora da assinatura, **nomeado** — nunca descartado em silêncio. Do resultado do lote sai
**"Monitorar esta seleção"**, que traz fontes, alvos e frequência de volta para cá
(`/app/monitoramento/contratar?fonte=…&alvo=…&frequencia=mensal`).

### Novo CPF/CNPJ sem redigitar o nome (2026-09-05)

Ao clicar em **Consultar novo CNPJ**, o modal consulta automaticamente a ficha pública gratuita
da Minha Receita e preenche a razão social. Falha ou ausência de dado não bloqueia: o campo
continua editável para preenchimento manual. O endpoint `POST /app/consulta/nova/alvo/prefill`
não cria alvo e não debita saldo.

Para **CPF**, o carregamento automático só relê a identidade privada já conhecida pela própria
conta. Se ainda não houver nome, oferece — sem executar — a busca `investigativa_cpf` com o preço
vigente do catálogo, inclusive R$ 0 quando incluída no plano. A chamada externa só acontece após
clique explícito em **Buscar nome e dados básicos** e exige a finalidade LGPD.

Se a mesma fonte estiver marcada no lote, a resposta já comprada é reaproveitada: um token opaco,
preso à conta + CPF + aba, mantém a ficha completa no servidor, zera essa fonte no preview e no
débito e deixa o job normalizar, persistir e arquivar o resultado sem falar novamente com o
provedor. Token expirado, adulterado, de outra aba ou já ligado a outro lote é recusado antes do
débito. A descoberta continua rotulada como base agregada privada, sem fé pública.

O modal mostra spinner e estado textual no prefill gratuito, na descoberta paga, no cadastro do
alvo e no disparo do lote. Durante a chamada paga, fechar/cancelar fica bloqueado e o resultado é
preservado por CPF na aba, evitando perder uma resposta já cobrada. Uma resposta atrasada nunca
sobrescreve nome que o usuário começou a digitar. No servidor, a trava é por conta + CPF (não pela
chave idempotente da requisição), com releitura do perfil dentro da trava; as duas rotas têm
throttles separados. Se o token curto expirar, a execução não debita: a tela remove o abatimento,
recalcula o total e exige novo clique consciente.

## Fontes da escada fiscal (contador)

Escopo **fixo** — fonte nova vai para o catálogo à la carte do vertical advocacia, não para cá.
Todas conferidas com `pronta() === true` em 2026-08-15:

| Fonte | Chave | Origem |
|---|---|---|
| Cadastral (grátis) | `cadastro` | minhareceita.org |
| CND Federal | `cnd_federal` | `receita-federal/pgfn` — **ou `cnd_federal_direta`, robô próprio, R$ 0** (ver abaixo) |
| CND Estadual | `cnd_estadual` | `sefaz/certidao-debitos` |
| CND Municipal | `cnd_municipal` | `pref/{uf}/{cidade}/cnd` |
| CRF FGTS | `crf_fgts` | `caixa/regularidade` |
| CNDT | `cndt` | `tribunal/tst/cndt` |
| SINTEGRA | `sintegra` | `sintegra/unificada` |

**CGU CNC e CNJ Improbidade saíram desta escada em 2026-07-07.** `cgu_cnc` voltou a existir como
classe, mas pelo vertical **advocacia** — não é deste produto. `cnj_improbidade` não existe em
lugar nenhum.

Persistência em `consulta_lotes` + `consulta_resultados`. O motor é compartilhado e está em
[`../../plataforma/camada-consultas/`](../../plataforma/camada-consultas/README.md).

## Escopo da consulta: esfera e UF

Duas perguntas que a vitrine não respondia, e que vieram da mesma crítica: o catálogo tinha 85
fontes organizadas só por assunto, e **onde** a consulta era feita saía do cadastro do alvo.

### Painel de espera também nas entregas por e-mail (2026-08-31)

O painel de acompanhamento (contador, barra e trilha de marcos) existia para as fontes de **dado**
em fila — matrícula de cartório e prévia do ONR. As **certidões** ficavam com o banner âmbar
*"Pedido em andamento — aguardando emissão"* e nada mais: nenhuma data, nenhuma barra. Isso incluía
a espera mais longa do produto, a certidão florestal do IEF, de **30 dias**.

Duas mudanças:

- **O enganche saiu de `blocoFonteDados()` para o laço de `blocos()`**, que é por onde TODA fonte
  passa. `blocoCertidao()` não recebe o `ConsultaResultado` (só o id), e a próxima etapa vive em
  `certidao_pedidos` — por isso o painel nunca chegava às certidões.
- **Terceira variante do painel: `acompanhamentoEntregaEmail()`**, para `FonteEntregaEmail` (CJF e
  florestal). Espera em dias corridos: não há expediente para pausar o relógio nem conferência paga
  para racionar.

🔴 **O gate é o `status_consulta = 'EM_EMISSAO'` do bloco, e ele NÃO vem da base** — cada fonte o
grava no próprio `mapearSucesso()`. A florestal não gravava: o painel nunca aparecia em produção
(bug achado no pedido real #18, 2026-08-31) **e** `ConsultaResultado::temDocumentoEmEmissao()` dava
`false`, então o lote se carimbava "Sucesso" verde sobre um documento a 30 dias dali. Como segunda
porta, o badge **"Em andamento"** também liga o painel — sem isso, quem já estava esperando quando a
tela mudou ficaria com o card mudo até o fim do pedido.

🔴 **A previsão sai do PEDIDO (`proxima_verificacao_em`), não de `hoje + prazo`.** É o mesmo instante
em que o sweep desiste e estorna, e ele **anda** quando o operador protocola. Recalcular na tela
faria o card prometer uma data e o motor devolver o dinheiro em outra.

A trilha fica: `Pedido recebido` → `Protocolado no IEF-MG` (só quando existe protocolo do órgão — o
`AS-…` é da nossa fila e não vai para a tela) → `Prazo do IEF-MG`. **Prazo e devolução são o mesmo
instante** nesta trilha, então são UMA etapa; duas linhas com a mesma data leem como bug.

O painel deixou de falar só cartorês: `expediente_label` vazio esconde "Cartório aberto/fechado" e a
nota do relógio pausado (numa caixa de e-mail não há expediente, e o prazo em dias corridos não
pausa); o selo do próximo marco virou **"próximo"** em vez de "agora" (numa espera de 30 dias ele
carimbava de "agora" uma data a três semanas); e "o cartório passou do prazo" virou
"o prazo {{do IEF-MG}} passou". A mensagem da fonte parou de repetir "em até 30 dias" — o card já dá
a data, que é a informação melhor — e a frase "você não perde o valor" só aparece **sem** painel,
porque com ele a mesma promessa vem com data na trilha.

### Busca digitada: o índice invisível e o erro de digitação (2026-08-31)

O catálogo passou de ~85 para **112 fontes**, e o nome de cada card é o que o **órgão** deu:
"CEAT — Ações Trabalhistas", "SIGEF", "CENPROT", "BCB". Quem procura digita outra coisa —
o **problema** ("processo trabalhista"), o **objeto** ("carro", "fazenda"), o **apelido**
("dinheiro esquecido") — ou digita certo e erra uma letra. Enquanto o índice era
nome + descrição + categoria, a busca só servia a quem já sabia o nome da fonte, e quem já sabe o
nome não precisa de busca.

**O que entra no `data-busca` de cada card** (`_catalogo-fontes.blade.php`), tudo invisível na tela:

| Campo | Por que |
|---|---|
| nome · descrição · categoria · chave · esfera | o que já havia |
| **órgão por extenso** (`orgao_nome`) | o card mostra a sigla; quem procura digita "receita federal", "polícia civil", "meio ambiente" (que só existe no nome da SEMAD) |
| **UF de escopo** (`uf_escopo`) | "MG" e "SP" viram filtro geográfico digitado |
| **sinônimos** (`config('advocacia.busca_sinonimos')`) | as ~90 entradas de vocabulário do cliente: `carro` → veicular, `fazenda` → SIGEF/CAR/ITR, `dinheiro esquecido` → BCB, `lista suja` → CEIS/trabalho escravo |
| cobertura (só CND Municipal) | achar a fonte pelo nome da cidade |

**Sigla de até 2 letras casa por PALAVRA INTEIRA.** Como substring, `sp` batia em 85 dos 112 cards
(SPU, "responsável", "despesa") — um terço do catálogo é o mesmo que resposta nenhuma. Hoje `sp`
devolve 23, `mg` 9, `rj` 4. De 3 letras para cima o substring volta a valer, que é o que faz
`trabalh` achar "trabalhista".

**Erro de digitação cai num segundo passe, e só quando o primeiro devolveu ZERO.** Distância de
edição com corte (1 erro até 6 letras, 2 acima; nenhum abaixo de 4), rodada sobre as palavras do
índice: `jucep` acha JUCESP, `florestral` acha a florestal, `cetesp` acha a CETESB. Aproximar
sempre encheria o resultado de vizinhos de quem digitou certo — medido: `protesto` exato devolve 3
cards e aproximado devolveria 18. Quando o segundo passe salva a busca, a tela **diz**
(`#consulta-filtro-aproximado`): *"Nada exato para 'jucep' — mostrando o que mais se parece."*
Sem esse aviso, trazer JUCESP para quem digitou "jucep" lê como bug.

Guardas: `tests/Feature/Advocacia/BuscaCatalogoTest.php` — o índice carrega órgão/UF/sinônimo, todo
sinônimo aponta para fonte existente, o segundo passe segue condicionado ao zero, e nenhuma fonte
pronta ficou fora de categoria.

### Filtro de esfera (faixa de botões, acima das categorias)

Faixa de chips `#catalogo-esferas` em `_catalogo-fontes.blade.php`, aplicada por
`public/js/catalogo-fontes.js` sobre o `data-esfera` de cada card. Categoria responde
*"que assunto?"*; esfera responde *"quem manda nisso?"* — que é como um dossiê é montado, já que
federal, estadual e municipal são certidões independentes.

Mesmo contrato dos chips de categoria: o valor escolhido vive num `<input type="hidden">`
(`#consulta-filtro-esfera`, o id que o filtro lê) e o clique no chip já ativo volta para "Todas".
Nasceu `<select>` e virou botão porque a lista fechada escondia **quantas fontes cada esfera tem** —
o número é o que faz o usuário escolher. Por isso o chip carrega contagem viva, e a contagem de um
eixo despreza só o próprio filtro: a da esfera respeita a categoria escolhida, e vice-versa (os dois
se **combinam** — `Federais` + `Certidões judiciais` é seleção válida e frequente).

> 🔴 **As duas faixas não podem ler como uma fila só de botões.** Emendadas, "Federais" e
> "Certidões judiciais" parecem alternativas do mesmo conjunto, quando são eixos que se cruzam.
> Três marcas independentes as separam: **rótulo** à esquerda (`ESFERA` / `CATEGORIA`), **painel
> branco** em volta da esfera (a divisória de 1px em `gray-200` sobre o `gray-50` da faixa
> simplesmente sumia) e **forma do botão** — pílula na esfera, retângulo na categoria. O botão de
> limpar da esfera diz "Todas as esferas", não "Todas": dois botões azuis idênticos empilhados não
> dizem qual eixo cada um zera.

Fonte única: [`App\Support\EsferaFonte`](../../../app/Support/EsferaFonte.php) sobre o mapa
`config('advocacia.esferas')`. São 5 valores: as 3 esferas da federação mais `cartorio` (registro
público delegado — protesto, matrícula) e `internacional` (OFAC, ONU, ICIJ), que não são governo
brasileiro e mentiriam em qualquer um dos outros baldes.

> 🔴 **O mapa é explícito, nunca derivado do slug.** A SPU atende em `sefaz/spu/...` e é federal
> (Secretaria de Patrimônio da União): derivar por prefixo a poria como estadual. `EsferaFonteTest`
> trava a cobertura das 85 chaves — fonte nova sem esfera quebra o teste, não a tela.
>
Disponibilidade e compatibilidade com CPF/CNPJ continuam explícitas em cada card, mas não reduzem
mais o catálogo por filtros próprios. A busca textual e os recortes de esfera e categoria são os
controles de descoberta da grade.

### UF e município escolhidos pelo usuário

Antes, a UF vinha só de `participantes.uf` / `clientes.uf`, tratando *"onde a empresa é"* e *"onde eu
quero consultar"* como a mesma coisa. Consequências reais:

- empresa de SP não conseguia pedir a **CND Estadual do RJ**, onde ela opera — cenário normal de
  due diligence, em que a contraparte fatura fora da sede;
- as certidões de **TJ estadual** gateiam por UF em `aplicavelPara()`, então a do TJRJ era
  inalcançável para qualquer alvo não fluminense, inclusive quando é no Rio que corre o processo;
- o **CEAT** muda de TRT pelo MUNICÍPIO (capital paulista é TRT2, interior é TRT15).

Agora o card do alvo (etapa 2) mostra **UF da consulta** e **Município da consulta** quando alguma
fonte marcada honra escopo territorial, pré-preenchidos com o cadastro e editáveis. Em branco vale o
cadastro — quem não mexe tem o comportamento de antes.

| Peça | Onde |
|---|---|
| Quem honra escopo | `config('advocacia.fontes_por_uf')` e `fontes_por_municipio` |
| Resolução e precedência | [`App\Support\EscopoConsulta`](../../../app/Support/EscopoConsulta.php) |
| Chega ao card | `data-escopo-territorial` no checkbox (via `CatalogoFontesAvulsas::grupos()`) |
| Desenho do campo | `CAMPOS_ALVO` em `public/js/consulta-fontes.js` (vale para CPF **e** CNPJ) |
| Select igual ao input | regra `.auth-ui select` em `resources/css/app.css` (não há mais helper em JS) |
| Aplicação no lote | `ConsultaController::executarFontes` → `montarAlvo` |

> 🔴 **A escolha vence o cadastro** (`EscopoConsulta::resolver`). A precedência era a inversa, e
> como todo PJ consultado ganha UF de cadastro na consulta cadastral grátis, um seletor que
> perdesse para o cadastro seria letra morta em produção.
>
> 🔴 **E até 2026-09-17 ela ERA letra morta — no job.** A precedência acima acontecia no
> controller, mas o `ProcessarConsultaJob` roda o cadastral grátis como primeira fonte de todo lote
> de CNPJ e reescrevia `uf` e `municipio` com o endereço da Receita, sem saber de onde tinham vindo.
> O teste do controller não pegava porque captura o alvo no despacho, antes do job. Hoje o alvo
> carrega `_escopo_escolhido` (`EscopoConsulta::CHAVE_ESCOLHIDOS`, gravado pela tela e pela API
> pública) e o job só aplica a Receita no que o usuário **não** escolheu — e não cola o município da
> Receita numa UF escolhida diferente. Guardado por `EscopoEscolhidoSobreviveReceitaTest`, que roda o
> job de verdade.
>
> `data-escopo-territorial` é separado de `data-requisitos-*` de propósito: escopo **desenha campo,
> não cria obrigação** — não leva asterisco e não trava o Executar. A exceção é o MPT, que exige a
> UF por `requisitos_pf` e continua marcando o campo com `*`.
>
> **Exceção desde 2026-09-24 (lote 748): município obrigatório onde a fonte não roda sem ele.**
> `EscopoConsulta::MUNICIPIO_OBRIGATORIO` — CND Municipal em qualquer UF, CEAT (e CEAT digital) só
> em SP (TRT2 × TRT15). Chega ao checkbox como `data-municipio-obrigatorio` e o `requisitosDoAlvo`
> do JS o soma aos requisitos: asterisco, card aberto e Executar travado até escolher. O campo
> "Município da consulta" deixou de ser texto livre: é o mesmo painel de escolha do município do
> cartório (`montarPainelMunicipio`), alimentado pela lista do IBGE
> (`App\Support\MunicipiosIbge`, arquivo estático `resources/data/municipios-ibge.json`, rota
> `GET /app/consulta/nova/fontes/municipios?uf=`). O `executarFontes` devolve 422 para município
> escolhido que não existe na UF e grava a grafia do IBGE; o município que veio do CADASTRO passa
> como está, porque a Receita grava nomes antigos ("MOJI MIRIM"). Quando o cadastro do alvo não
> tinha município, o escolhido é gravado nele (com a UF, se faltava) para a próxima consulta já vir
> preenchida — só preenche lacuna, nunca sobrescreve, e não cola município de outra UF num cadastro
> que já tem UF. Guardado por `MunicipioDaConsultaTest` e `MunicipiosIbgeTest`.
>
> `uf` **saiu da lista de campos só-PF** (era "UF domicílio") e virou campo de alvo; desenhá-la nos
> dois lugares faria o mesmo input aparecer duas vezes no card de um CPF.
>
> 🔴 **Desde 2026-10-14 (lote 930): sugestão ≠ escolha, e a sede da Receita chega ANTES de executar.**
> O lote 930 consultou uma empresa de Itajaí/SC em Dourados/MS: SINTEGRA `612` cobrado em MS e CND
> "Negativa" da SEFAZ-MS entregue como se fosse a da sede, com o card exibindo "UF SC" (lido do
> endereço). Três correções:
> 1. `EscopoConsulta::escolhidos($dadosPf, $cadastro)` não conta como escolha o valor IGUAL ao
>    cadastro do alvo (município pelo `MunicipiosIbge::mesmoNome`). Antes, todo valor pré-preenchido
>    virava escolha e o job nunca corrigia cadastro velho com a Receita.
> 2. `POST /app/consulta/nova/alvo/prefill` devolve `sede: {uf, municipio}` da ficha pública
>    cacheada (Minha Receita, grátis; município na grafia do IBGE). A tela pede a sede de cada CNPJ
>    cujas fontes usam UF/município (até 20 por página, 2 em paralelo, mesmo throttle do prefill do
>    nome), troca a sugestão ainda intocada pela sede oficial e, quando o lugar escolhido difere dela,
>    mostra aviso âmbar com "Consultar na sede". É aviso, não trava: consultar fora da sede é legítimo.
>    PF continua sem pré-checagem — não há fonte grátis de endereço de CPF.
> 3. `ResultadoDetalhePresenter` usa `_alvo_contexto.uf` (a UF consultada) no lugar do endereço e soma
>    ressalva "Como ler" em SINTEGRA, CND Estadual e CND Municipal quando o lugar consultado não é a
>    sede. Guardado por `EscopoConsultaEscolhidoTest`, `EscopoEscolhidoSobreviveReceitaTest`,
>    `PreenchimentoNomeAlvoTest` e `ResultadoDetalhePresenterTest`.

> ⚠️ **O `<select>` do card não é dimensionado aqui.** Quem manda é o bloco "Controles
> autenticados" de `resources/css/app.css`: desde 2026-08-20 ele SOLTA o select que declara o
> próprio `py-*` + tamanho de fonte (o caso destes campos, `px-2 py-1.5 text-[12px]`, iguais aos
> inputs vizinhos) e desenha a seta com `appearance: none` em toda a área autenticada. Antes, a
> regra forçava 40px/14px/500 contra os 32px/12px/400 dos inputs ao lado e a "UF da consulta"
> — única linha quando a Pesquisa Prévia de bens é a fonte marcada — destoava sozinha. O helper
> `alinharSelectComInputs()` que remendava isso no JS **foi removido**: campo novo não precisa de
> nada além de nascer com as MESMAS utilities dos inputs da linha. Regra e medições:
> [`docs/plataforma/design-system/README.md`](../../plataforma/design-system/README.md).

O preview de preço (`calcularCustoFontes` → `contextoDePreco`) carrega os mesmos dois campos, com a
mesma validação do executar: sigla inexistente ou município com dígito é 422 antes de qualquer
débito, porque erro de grafia chega ao provedor e volta **faturado**. A aplicabilidade real por UF
continua sendo avaliada no `ProcessarConsultaJob`, com estorno — a matriz do preview não chama
`aplicavelPara()`, e isso não mudou.

Testes: `tests/Feature/Advocacia/EsferaFonteTest.php`,
`EscopoConsultaEscolhidoTest.php`, `FiltroEsferaVitrineTest.php` e
`tests/Feature/Consultas/EscopoEscolhidoSobreviveReceitaTest.php` (o job).

### Ficha dos parâmetros do alvo (etapa 2)

O card do alvo abre com **"Dados enviados nas consultas"**: o documento (parâmetro de toda fonte)
mais os campos que as fontes marcadas **exigem** daquele alvo. Vale para CPF e CNPJ, e aparece
antes da ficha cadastral — inclusive enquanto o GET da ficha ainda está no ar, porque quem decide
se dá para executar é essa lista, não o cadastro.

A lista sai de `requisitosDoAlvo` em `public/js/consulta-fontes.js` — a **mesma** que trava o botão
Executar. Ficha e gate divergindo é o beco sem saída de sempre: a tela cobra um campo que não
mostra, ou mostra um que ninguém pede. Campo em branco não some da ficha; vira **"Falta preencher"**
em âmbar (`#b45309`), porque a ausência é o que segura a execução. Cada linha nomeia as consultas
que pedem o campo, para o usuário saber o que perde se preferir desmarcar a fonte a preencher.

> 🔴 **Só os obrigatórios.** Campo opcional em branco não vira parâmetro de chamada nenhuma —
> listá-lo aqui faria a ficha anunciar um dado que não é enviado. O escopo territorial fica de fora
> pelo mesmo motivo (em branco vale o cadastro, ver seção acima) e só entra quando alguma fonte de
> fato o exige — o MPT pede a UF, e aí ele já chega por `requisitos_pf`.

| Peça | Onde |
|---|---|
| Monta o cartão | `montarParametrosAlvo()` em `public/js/consulta-fontes.js` |
| Rótulo do campo | `rotuloCampo()` lendo `CAMPOS_ALVO` + `CAMPOS_PF` (espelho de `advocacia.rotulos_campos`) |
| Quem exige o campo | `fontesQuePedem()`, a partir de `data-requisitos-alvo` / `data-requisitos-pf` |
| Repintura ao digitar | `blocosParametros` + a varredura no fim de `atualizarResumo()` |

`CAMPOS_PF` subiu para o escopo do módulo nesta entrega: quem desenha os inputs e quem nomeia o
campo na ficha leem a MESMA lista. Digitar um requisito **não** passa por `renderSelecionados` (ele
recria o DOM e o foco pularia no meio da digitação), então a ficha se repinta sozinha pelo registro
`blocosParametros` — medido: o foco fica no input.

### Nome e CPF confirmados na ficha PF

Ao preencher os dados reais de um CPF na etapa 2, o usuário pode sincronizar o **nome confirmado**
com a ficha principal do Cliente ou Participante selecionado. A opção aparece apenas quando o nome
digitado diverge do cadastro, vem marcada e mostra explicitamente o valor anterior e o novo. Data de
nascimento, filiação, UF e título continuam somente no perfil privado por CPF; não são copiados para
campos cadastrais que não têm esse contrato.

O **CPF não entra nesse autosave**. O link “CPF incorreto? Corrigir cadastro” abre uma confirmação
separada, valida os dígitos e só permite alterar um alvo que nasceu no modal avulso
(`origem_ref.fonte=consulta_alvo_avulso`) e ainda não possui consulta, certidão, monitoramento,
documento fiscal ou outro histórico. Havendo histórico, a tela manda adicionar o CPF correto como
novo alvo — resultados antigos nunca são transferidos para outra identidade. A correção também
recusa CPF já existente na conta e nunca reaproveita nascimento/filiação guardados para o documento
anterior.

## Produto

| Doc | Conteúdo |
|---|---|
| [`product-spec.md`](product-spec.md) | Spec consolidada do produto: 9 fontes, slugs, status de integração, faixas comerciais |
| [`dashboard.md`](dashboard.md) | Home dedicada de Compliance com KPIs, últimos lotes, últimos resultados e rollout das fontes |
| [`webhook-canonico.md`](../../_arquivo/specs-concluidas/webhook-canonico.md) | Webhook CNPJ canônico por escopo (participante × cliente) — concluído 2026-05-02 |
| [`aba-clientes-cnpj-proprio.md`](aba-clientes-cnpj-proprio.md) | Aba Clientes seleciona apenas o próprio CNPJ — concluído 2026-05-02 |
| [`parecer-regime-atual.md`](parecer-regime-atual.md) | Parecer fiscal mostra apenas o regime atual (sem `historico_simples`) — concluído 2026-05-02 |
| [`fix-consulta-escopo-cliente-2026-05-17.md`](../../_arquivo/specs-concluidas/fix-consulta-escopo-cliente-2026-05-17.md) | ✅ **Corrigido (2026-05-17)** — escopo cliente resolve via participante espelho (cobra ×cliente, não ×carteira). 11 testes verdes. Roda na camada Laravel (pós-cutover 2026-06-07). |
| [`../../plataforma/camada-consultas/regime-estimado.md`](../../plataforma/camada-consultas/regime-estimado.md) | Regime tributário estimado quando RFB não publica (`RegimeEstimadoResolver`, origem `estimado`, hierarquia RFB > matriz > estimado) — ✅ 2026-07-12, backfill rodado em prod |

## Outputs InfoSimples por fonte

**Contrato de todas elas vive num lugar só:** [`../../provedores/infosimples/`](../../provedores/infosimples/README.md)
§4.1 — params exatos, shape de `data[0]`, semântica de 611/612 e preço real.

| # | Fonte | Slug InfoSimples |
|---|---|---|
| 1 | Receita Federal CNPJ | `receita-federal/cnpj` (na verdade `minhareceita.org`, grátis — não é InfoSimples) |
| 2 | CND Federal | `receita-federal/pgfn` |
| 3 | CND Estadual | `sefaz/certidao-debitos` |
| 4 | CRF FGTS | `caixa/regularidade` |
| 5 | CNDT | `tribunal/tst/cndt` |
| 6 | SINTEGRA | `sintegra/unificada` |
| 7 | CND Municipal | `pref/{uf}/{cidade}/cnd` |

> **CGU CNC e CNJ Improbidade foram REMOVIDAS da escada fiscal (2026-07-07).** As fontes de
> regularidade do contador são as **6** acima — escopo fixo. Isso vale para a escada do contador; no
> vertical advocacia elas são permitidas (o CNC segue na fila de contrato, §8.2 da doc canônica).
>
> Os 8 arquivos que existiam em `compliance/infosimples/` foram **apagados em 2026-07-29**: eram
> planos de 2026-04 com contrato **inferido** ("TBD", "confirmar no catálogo", `201` como sucesso),
> escritos antes das fontes existirem. O que era real neles foi preservado na doc canônica.

## Tasks ativas (linkadas do backlog)

Cada task aqui tem arquivo dedicado com plano de fases + progresso. Ver `docs/backlog.md` pra status raso.

- _(criar arquivos dedicados conforme as tasks abaixo entrarem em andamento)_
- ~~CND Federal — finalizar implementação~~ ✅ **CONCLUÍDA 2026-09-04** — ver abaixo
- CND Estadual / Municipal — UF/cidades
- Cruzamentos BI Compliance × Clearance

## CND Federal pelo robô próprio (2026-09-04)

A `cnd_federal` ganhou um CAMINHO DIRETO — emissão no portal da Receita por robô nosso, **R$ 0 de
provedor**, PJ e PF. **Não é produto novo:** o cliente compra "CND Federal", recebe a mesma certidão
com o mesmo código de autenticidade, e não escolhe (nem sabe) por onde saiu. Quem troca a instância
é o `CaminhoDiretoResolver`, e por isso a fonte fica FORA da vitrine.

| | Valor |
|---|---|
| Chave do caminho direto | `cnd_federal_direta` |
| Preço ao cliente | **R$ 1,00** de tabela (R$ 0,80 no Equipe) — o preço é do PRODUTO, não do caminho |
| Corporativo | **R$ 0,00** — por `capabilities.fontes_inclusas`, pela chave de VENDA `cnd_federal` |
| Custo interno (`custoCreditos`) | R$ 0,40 — número SEPARADO do preço de venda, não confundir |
| Custo de provedor | R$ 0,00 quando o robô entrega (margem de R$ 0,10 → R$ 0,40) |
| Taxa de entrega | **8 de 10** (medido, 4 CNPJs variados, 155–386 s por consulta) |
| As outras 2 | caem na InfoSimples paga — ninguém fica sem certidão, e o cliente paga **uma vez** |

🔴 **Preço e gratuidade se configuram pela chave de VENDA (`cnd_federal`), nunca pela de execução
(`cnd_federal_direta`)** — a precificação acontece antes de o `CaminhoDiretoResolver` trocar a
instância, e usar a chave errada falha em silêncio. Conferir sempre pelo resultado:
`CatalogoFontesAvulsas::precificar(['cnd_federal'], $userId)`.

⚠️ **Depende de Google Chrome em amd64** (o Google não publica Chrome para Linux arm64, e com o
chromium de lá o placar é 0/120). Isso exigiu um nó separado enquanto a VPS era `aarch64`; desde a
migração de 2026-09-06 a produção é `x86_64` e o próprio `oficialdata-rpa-1` traz o binário
(conferido 2026-09-10). Se o robô não estiver de pé, `pronta()` devolve `false` e a fonte
simplesmente não é oferecida — 🔴 **não há fallback para a paga desde 2026-09-04**: o cliente fica
sem a certidão e sem cobrança.

Contrato, medições e as armadilhas: [`../../plataforma/rpa/cnd-federal.md`](../../provedores/receita-federal/cnd-federal.md).

## Histórico

- 2026-10-04 — Resumo de franquia em faixa compacta nas etapas Alvos e Fontes, com cotas legíveis e acesso ao consumo.

- **2026-09-17 — "Onde consultar" deixou de ser reescrito pela Receita dentro do job.** O cliente
  escolhia UF/município, o controller os levava ao alvo, e o cadastral grátis — primeira fonte de
  todo lote de CNPJ — trocava os dois pelo endereço da sede. Afetava toda fonte de
  `fontes_por_uf`/`fontes_por_municipio` (CND estadual e municipal, CEAT, TJSP, TJMS, TJRJ): numa
  certidão POR COMARCA, o cliente pedia Niterói e recebia — e pagava — a da sede. Correção: marca
  `_escopo_escolhido` no alvo (tela e API) e o job respeita o que foi escolhido. Achado ao pôr as
  certidões do TJRJ no "Onde consultar", que é o único jeito de pedir a de pessoa física.

- **2026-09-05 — Vitrine mostra 20 cards por página, num card mais alto.** `/app/consultas`
  passou de 12 para 20 consultas por página no desktop (6 → 10 no celular, onde cada card ocupa
  a linha inteira), e o card fixo cresceu de 196px para 216px — as 124 fontes do catálogo cabem
  em 7 páginas em vez de 11. A descrição continua em 2 linhas: quem manda no clamp é o
  `atualizarCompatibilidade` (`public/js/consulta-fontes.js`), que reescreve `-webkit-line-clamp`
  inline em todo card para pagar a linha de cobertura — mexer só no blade não muda nada.

- **2026-09-05 — Novo alvo preenche nome sem redigitação nem cobrança duplicada.** CNPJ usa a
  ficha pública gratuita da Minha Receita; CPF relê gratuitamente o perfil privado ou oferece a
  descoberta paga pelo preço do plano, sempre após clique e finalidade LGPD. Quando
  `investigativa_cpf` também integra o lote, a resposta já comprada segue por token opaco e a fonte
  custa R$ 0 no preview e na execução, sem segunda chamada ao provedor. Sete testes cobrem preço,
  idempotência, isolamento entre abas e persistência ponta a ponta.

- **2026-08-31 — Badges mantêm o cursor normal.** Selos de documento, preço, observações,
  certidões e status continuam exibindo seus tooltips, mas não usam mais `cursor-help`; passar o
  mouse não transforma o ponteiro em interrogação.

- **2026-08-31 — O histórico passou a dizer a verdade sobre o desfecho.** Três defeitos com a
  mesma causa: a tela lia a coluna `status`. (1) `consulta_lotes.status` NUNCA vale `erro` — o
  `FecharLoteService` grava `concluido` em todo fechamento, inclusive no lote que estornou tudo
  por não ter entregue nada; (2) `consulta_resultados.status` é *sticky* em `sucesso`
  (`PersistenciaCnpj::statusResolvido()` só deixa o placeholder `pendente` ceder), então a
  primeira fonte que entrega trava a linha em verde e as falhas seguintes somem — no lote **#433**
  a ÚNICA fonte pedida falhou com `606` e o histórico exibia "1 disponível". O veredito agora é
  por FONTE (`App\Services\Consultas\DesfechoLoteResolver`), a partir de `_fontes_meta`,
  `_fontes_erro` e — só onde não há veredito explícito — `consultas_realizadas`, com os
  sub-atributos de `Fonte::fornece()` traduzidos para a chave da fonte. Estados: `finalizado`,
  `parcial` (âmbar, "N de M fontes"), `erro`, `processando`, `pendente`. Badge, coluna Resultado,
  KPIs, filtro de status e o card recente de `/app/consultas` leem a MESMA regra.
  Lote preso em `pendente`/`processando` além de `consultas.lote.stale_minutos` (20 min) vira
  **Erro — Expirou sem resposta** na tela e é fechado de verdade pelo scheduler
  (`consultas:expirar-travados`, a cada 5 min): fecha via `FecharLoteService` **primeiro** (é ele
  que estorna) e só então grava `status = erro` + `error_code = lote_expirado`. O guard
  `$jaFechado` passou a incluir `erro`, senão um `finally` de batch atrasado devolveria o valor
  duas vezes. Por fim, alvo pessoa física deixou de virar "Consulta de 1 alvo": PF guarda o nome
  em `clientes.nome` (com `razao_social` nulo) e a projeção do eager-load nem buscava a coluna —
  a cadeia agora é `razao_social` → `nome_fantasia` → `nome` → `_alvo_contexto.nome` → documento
  formatado, e só então a contagem. Testes: `tests/Feature/Consultas/HistoricoDesfechoLoteTest.php`.

- **2026-08-31 — Ações do resultado reunidas e responsivas.** “Nova consulta”, “Consultar
  novamente”, “Monitorar esta seleção” e “Exportar” deixaram de ficar divididas entre cabeçalho e
  uma faixa de texto de 11 px. Agora formam um único bloco “Próximos passos”, com hierarquia de
  ação, ícones distintos e o contrato autenticado de 40 px no desktop/44 px no celular. No mobile,
  cada ação ocupa a largura disponível; em telas intermediárias vira grade 2 × 2 e, com largura
  suficiente, uma fila horizontal. Retry de fonte com falha e suporte permanecem separados por
  serem ações de recuperação, não próximos passos normais.

- **2026-08-31 — Catálogo com mais presença e filtros tocáveis.** Cards receberam régua de
  categoria, profundidade e hover com elevação/realce da marca; o estado selecionado preserva o
  selo e ganha sombra curta. Os dois eixos de filtro agora têm painel e rótulo próprios, botões
  maiores (40 px desktop, 44 px mobile), estado ativo pastel, contagens encapsuladas e rolagem
  horizontal suave.

- **2026-08-30 — Resultado legível para advocacia e imobiliárias, inclusive no celular.**
  `/app/consulta/lote/{id}` substituiu a tabela desktop de sete colunas e a ficha mobile paralela
  por uma única ficha responsiva. Resultado único abre completo, rótulos técnicos de 9–10 px e
  siglas de estado saíram, respostas das fontes usam nome e estado por extenso, e dados fiscais só
  aparecem quando existem. Ordem de leitura: achado → fonte oficial → data → interpretação → dados
  usados → comprovante. “Ver comprovante oficial” virou ação sólida navy, visível na ficha
  principal, sem cópia dentro da fonte aberta, e com largura de toque no celular; PDF local continua
  em modal no desktop e visualizador nativo no celular. Cards retráteis passaram a usar texto
  explícito, sem chevron. Registros compostos de todas as fontes deixaram de ser parágrafos com
  campos separados por “·”: agora rótulo e valor formam uma ficha de uma coluna no celular e grade
  no desktop. No SIGEF, a contagem usa plural correto e a oferta deixou de herdar “25 processos
  por página” do TJSP: o contrato oficial permite comprar as páginas 2–5, com 10 parcelas por
  página, e a tela explica que páginas acima da quinta estão fora do limite técnico da origem.
  Listas exibem cinco registros por padrão. Badges cadastrais mantêm dimensões ao abrir/fechar e
  fontes de dados concluídas usam acento teal em vez do cinza de estado desconhecido.

- **2026-08-28 — Catálogo mais compacto.** A entrada `/app/consultas` removeu os selects de
  CPF/CNPJ e disponibilidade, reduziu a trilha “Consultas” a uma faixa compacta e deu um ícone
  semântico a cada categoria do filtro, dispensando o rótulo redundante “Categoria”. A faixa
  fluida ocupa também o espaço antes reservado a esse rótulo. Os cards continuam informando
  documento aceito e estado da fonte; busca, esfera e categoria permanecem como filtros da grade.

- **2026-08-28 — Resultado vazio deixou de parecer falha.** A tela do lote agora distingue
  “Nenhum resultado” (a fonte respondeu sem correspondências) de “Não concluída” (a fonte não
  entregou resposta), humaniza `status_consulta` e mostra o motivo terminal no detalhe. O lote
  #425 foi corrigido de `NAO_CONSULTADA` para `NAO_ENCONTRADO`; seu estorno já existente de R$ 1,00
  continua informado pela tela. A persistência também passou a considerar `nao_encontrado` com
  bloco terminal como resposta entregue, evitando novos badges vermelhos.

- **2026-08-28 — Resultado do lote abre no que foi consultado.** A view
  `/app/consulta/lote/{id}` deixou de exibir “Resumo Operacional” e “Análise da Consulta”,
  inclusive o ID visível do lote. O resultado passou a ser o primeiro conteúdo final; em
  2026-08-30 a tabela intermediária também saiu, substituída pela ficha responsiva descrita acima.
  Reconsulta, monitoramento e suporte continuam numa faixa compacta.

- **2026-08-23 — Cap gratuito respeita assinatura e conta administrativa.** O teto promocional de
  3 consultas cadastrais vale somente para conta realmente Gratuita, sem compra. Uma assinatura
  paga ativa atribuída pelo admin não precisa fabricar uma transação `purchase` para liberar a
  fonte sem custo; contas administrativas também ficam fora do cap.

- **2026-08-23 — Ficha PF sincroniza nome e corrige CPF sem reescrever histórico.** O autosave agora
  oferece atualizar o nome do Cliente/Participante quando ele diverge do nome confirmado. Documento
  ganhou fluxo separado: somente alvo criado pelo modal e sem dependências pode trocar CPF; DV,
  ownership, origem e duplicidade são validados no servidor. 48 testes direcionados verdes.

- **2026-08-20 — `<select>` do card do alvo volta ao tamanho dos inputs.** "UF da consulta" saía
  com 40px/14px/500 contra 32px/12px/400 dos campos vizinhos porque `.auth-ui select` (fora de
  `@layer`) vence as utilities do card. O conserto foi no design system, não aqui: a regra passou a
  soltar o select que declara o próprio tamanho e a desenhar a seta com `appearance: none` em toda
  a área autenticada; o helper `alinharSelectComInputs()` do JS foi removido junto. Os 4 selects do
  painel "Ver todos" desta tela também foram alinhados ao campo de busca (`text-[13px] sm:text-sm
  px-3 py-2.5`). Ver `docs/plataforma/design-system/README.md`.
- **2026-08-20 — A etapa 2 diz o que vai ser enviado.** O card do alvo passou a abrir com a ficha
  **"Dados enviados nas consultas"** (documento + os campos exigidos pelas fontes marcadas, com
  "Falta preencher" em âmbar no que ainda falta e o nome de quem pede cada campo). Antes, a etapa 2
  mostrava a ficha cadastral — que é o que o sistema SABE do documento — e nunca o que de fato sai
  daqui como parâmetro; o usuário só descobria o campo obrigatório pelo asterisco de um input solto
  e pelo motivo do botão travado. A lista é a mesma de `requisitosDoAlvo` (o gate do Executar), só
  os obrigatórios, e se repinta a cada tecla sem roubar o foco. Ver "Ficha dos parâmetros do alvo"
  acima.

- **2026-08-18 — Escopo da consulta: filtro de esfera + UF/município escolhidos.** A vitrine ganhou
  a faixa de botões Federais/Estaduais/Municipais (+ Cartórios e Internacionais) acima das
  categorias — em painel próprio, para os dois eixos não lerem como uma fila só de chips —, com
  mapa explícito das 85 fontes em `config('advocacia.esferas')`; e o card do alvo passou a oferecer
  **UF da consulta** e **Município da consulta**, cuja escolha agora **vence o cadastro** do alvo.
  Antes, uma empresa de SP não tinha como pedir a CND Estadual do RJ nem alcançar as certidões de
  TJ estadual, que gateiam por UF. 28 testes. Ver seção "Escopo da consulta" acima.
- **2026-08-16 — Fluxo mobile da vitrine.** `/app/consultas` passou a ter filtros em duas colunas,
  categorias roláveis, 6 cards por página, paginação própria para toque, stepper compacto e barra
  de avanço responsiva; validado em viewports reais de 390 px e 320 px, sem overflow horizontal.
- **2026-08-16 — Identidade institucional na vitrine.** 36 marcas locais identificam 68 das 85
  fontes de `/app/consultas`; as demais preservam o fallback de monograma por serem multi-origem
  ou ainda não terem um ativo confiável. O mapa é validado por teste contra os arquivos de
  `public/images/orgaos/`.
- **2026-07-03 — Regime tributário de FILIAL via matriz.** A RFB só publica os arquivos de
  forma de tributação (Lucro Real/Presumido/Arbitrado) para o CNPJ da **matriz**; filial
  consultada ficava `regime_tributario = "Não informado"` mesmo com consulta ok (casos Raizen/
  Adecoagro). Agora, quando o cadastro vem de filial sem regime, o `ProcessarConsultaJob` faz
  **1 chamada extra grátis** à minhareceita para a matriz (`Cnpj::matriz`) e
  `CadastroFonte::aplicarRegimeDaMatriz` preenche `regime_tributario` +
  `regime_tributario_origem='matriz'` (tooltip já previsto no `ResultadoDetalhePresenter`) +
  `regime_tributario_nota='regime da matriz (RFB)'` + histórico. A nota é persistida na ficha
  (`AtualizarFichaCadastralService`, coluna `regime_tributario_nota` em participantes/clientes —
  agora nas migrations e fillables) e exibida pelo componente `x-regime-tributario`. Paridade
  legada: `CadastroFonte::notaRegime` gera "foi optante do Simples Nacional até <data>" quando o
  regime atual é indefinido mas houve exclusão do Simples (o n8n gravava isso). Testes:
  `tests/Feature/Consultas/RegimeMatrizTest.php` (5). Falha na chamada extra não derruba o
  cadastro — degrada para "Não informado" como antes. **Backfill executado em prod no mesmo
  dia**: `regime:backfill-matriz` (`--dry-run` disponível) varre participantes consultados +
  clientes com regime indefinido e corrige via minhareceita sem tocar `ultima_consulta_em` —
  21 fichas atualizadas (Raizen/Adecoagro → Lucro Real via matriz; 15 ganharam nota "foi
  optante do Simples até <data>"; 4 seguem sem regime publicado nem na matriz).
- Era n8n (workflow de consulta CNPJ) **removida em 2026-06-07** — consultas rodam 100% no Laravel (`app/Services/Consultas/`, skill `consultas-advisor`). Specs/plans `2026-04-07-cnd-federal-infosimples*` arquivados fora do repo.

## Rede Oficial — acompanhamento do lote (2026-10-07)

- [x] 2026-10-07 — Mobile reorganizado em uma coluna, com nomes de fontes em 16 px, conexões à esquerda e eventos na vertical; faixa duplicada de fontes oculta no celular. Desktop preservado e diretório de prévias descartado.

- [x] 2026-10-07 — Mensagem de conclusão simplificada, com texto de andamento separado e aviso de espera quando resultados ainda estão em persistência.

- [x] 2026-10-07 — Cards com borda animada na atividade e desfechos visuais distintos; composição mobile própria em duas colunas, alvo no topo, conexões laterais e abreviações sem quebra.


A opção 3 aprovada substitui o cartão de processamento em `/app/consulta/lote/{id}`.
A view compartilhada preserva planos CNPJ, consultas avulsas, lotes de participantes/clientes
e reconsultas; cobrança, estornos, filas e comprovantes continuam nos contratos existentes.

`RedeOficialPresenter` fornece o snapshot `rede` no carregamento e no endpoint existente
`GET /app/consulta/lote/{id}/status`. Alvos vêm dos resultados/pivôs do próprio lote e conta.
O job grava `_rede_execucao` no JSON existente por alvo via `jsonb_set`, sem substituir blocos
concorrentes: fontes efetivas, ordem do processamento, canal, início e fontes ativas.
Antecipações CJF/TRF notificam o conjunto realmente consultado em paralelo; a numeração não
promete uma sequência de requisições. Histórico sem esse registro usa catálogo/blocos existentes,
sem inventar ordem de execução. Não houve alteração de schema.

Relógio baseado nos timestamps persistidos, encerrado com a execução; retorno e recarregamento
preservam o início, retry usa seu canal e descarta snapshots anteriores. SSE aciona snapshots,
com polling/reconexão como fallback. A limpeza SPA encerra stream, observador, listeners,
requests e timers; resultados finais ainda em persistência são aguardados antes do retorno.

Fontes selecionáveis no mapa e na faixa horizontal; mais de seis têm navegação no canvas.
Detalhes abaixo da rede, carregados automaticamente quando disponíveis. Sem escolha manual, o painel acompanha a resposta disponível mais recente do alvo; escolher uma fonte mantém sua resposta aberta e atualizada, inclusive se chegar depois da seleção. A troca de alvo limpa os dados anteriores e retoma a seleção automática. Requisições atrasadas são canceladas/descartadas; foco e posição de leitura são preservados. O botão de nova tentativa aparece somente em falha de carregamento. `status?resposta_id={id}&fonte={chave}` verifica conta/lote/resultado/fonte
e reaproveita o presenter e a partial existentes para respostas/comprovantes, sem consulta externa.
Espera, processamento, resposta recebida, falha, emissão pendente, não aplicação e retentativa
automática derivam dos metadados/blocos/pendências reais. A conclusão descreve a entrega; a situação fiscal continua sendo exibida na resposta.
O rodapé usa “Consulta concluída. Confira os resultados.” somente quando o lote finaliza,
e indica respostas já disponíveis enquanto processa, sem o aviso genérico de regularidade fiscal.

Conexões mantêm elementos SVG entre snapshots e ciclos com deslocamento igual ao período do
tracejado, sem reiniciar por atualização. Entrada suave da rede/cards só ao abrir o acompanhamento.
A borda verde do símbolo representa **respostas recebidas / fontes do alvo selecionado**, explicada
pela contagem textual: não estima avanço interno da origem; falhas e emissão pendente não
completam a borda. Movimento reduzido desativa animações/transições; encerramento interrompe movimento.

Os cards de fontes mantêm um SVG de borda: segmento azul contínuo enquanto `processando`,
borda completa e ícone para sucesso (verde/✓), erro (vermelho/×) e indeterminação (âmbar/?).
O campo de apresentação `desfecho` deriva do estado de entrega, `_fontes_meta.status` e do
bloco normalizado `INDETERMINADO`; `erro_participante` preserva a resposta recebida e exibe
seu erro, sem mudar a cobrança. Pendências de emissão/reteste não recebem desfecho final: mantêm labels específicos,
borda âmbar tracejada estática e reticências.
Falha fiscal/positiva não vira erro técnico: resposta entregue pode conter irregularidade.
Texto, ícone e foco acompanham as cores; bordas ativas respeitam movimento reduzido e não
reiniciam nos snapshots. A faixa horizontal repete as cores dos desfechos.

Até 520 px, o dossiê/alvo vem primeiro no DOM e no canvas, seguido das fontes em uma coluna
com altura natural e nomes em 16 px. Conexões curvas passam pela lateral esquerda, mantendo nomes e estados legíveis,
Inter a partir de 14 px, abreviações inteiras, foco e controles de toque. Cabeçalho/identificação
redundante e espaçamentos são compactados; desktop preserva a composição ampla aprovada.
Em 320 px, a topbar desta tela tem gaps/padding compactados, preservando todos os controles
e suas áreas de toque, sem sobrepor a marca às ações. A faixa horizontal duplicada de fontes
fica oculta no celular, e os eventos são exibidos na vertical, sem rolagem horizontal.
Validação do refinamento anterior em duas colunas: 30 testes PHP/204 asserções e Pint; Chromium nos dois temas em
1440/520/390/320 px, sem sobreposição/overflow, estados das bordas, animações contínuas,
respostas, alvos, teclado, SPA/reconexão/conclusão e movimento reduzido. Screenshots em
`/var/www/html/storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/rede-oficial-cards-mobile-20261007/` (transporte sintético).

O refinamento em uma coluna foi conferido no Chromium em 1440/520/390/320 px nos dois temas,
com troca de tema, seleção por teclado, respostas, alvos, reconexão, retorno SPA e conclusão
recolhida. Em até 360 px o cronômetro ocupa uma linha própria para preservar a largura do título.
Screenshots no mesmo diretório; a pasta experimental `previews-processamento-20261007` foi removida.

Ao encerrar, toda a rede fica num `<details>` fechado por padrão, “Ver acompanhamento da consulta”,
e o resultado consolidado fica diretamente disponível. Reabrir preserva a trilha sem reativar
relógio/SSE; reconsulta abre novamente o acompanhamento. Histórico permite continuar trabalhando.

Validação da integração inicial: 138 testes Pest (546 asserções) de autorização, presenter, view, persistência, job,
fechamento, retry e antecipações aprovados; Pint em 12 arquivos e build Vite aprovados. `tests/Frontend/rede-oficial.test.mjs` renderiza view/layout/SPA reais em transação
revertida no banco `oficialdata_test` com transporte interceptado: 1440/390/320 px, claro/escuro,
alternância de tema, teclado/foco, respostas, alvos, continuidade da animação, reconexão, retorno SPA,
nenhum stream/timer duplicado, conclusão recolhida/parcial e movimento reduzido. Screenshots e resumo:
`/var/www/html/storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/rede-oficial-implementacao-20261007/`.

Limitações: transporte do navegador sintético, sem chamadas pagas nem deploy/restart de workers.
Rodada ampliada identificou 13 falhas anteriores à integração: 12 expectativas de preços em
`RetryAlaCarteTest` e uma data fixa já vencida em `StatusPaginaTest`. Reprodução com o job anterior
confirmou essas falhas; mantidas fora do escopo.

### Log de progresso

- 23/12/2026 | Baixar do lote entrega o Resultado da Consulta com comprovantes anexados; acima de 10 documentos, ZIP pela fila.
- 23/12/2026 | Senha de volta no Baixar do lote (cifra pelo `qpdf` depois da junção, inclusive nos PDFs do ZIP).

- 22/12/2026 | O Estúdio resolve uma ou várias pessoas e preserva a identidade do pedido ao repetir o envio.

- 22/12/2026 | A busca exata por e-mail admite até 254 caracteres, sem consultar um endereço truncado.

- 22/12/2026 | A cotação de uma ficha informa o preço por fonte para o pacote do Estúdio.

- 20/12/2026 — O catálogo põe as indisponíveis no fim antes da paginação. A opção explícita de ver o que vem em breve mantém essas fontes no topo.
- 20/12/2026 — Validadas a última unidade entre duas fichas, a soma por tipo de cota, a cobrança de emolumentos e a cotação de várias UFs. A simulação não reserva unidades.

- 2026-12-15 · Janela de dados aberta pelo "Consultar agora" consulta no próprio botão final (motivo escrito, um clique só; lote 1567). Voltar desiste, valor alto ainda confirma. [Detalhe](fluxo-por-alvo.md#motivo-escrito-consulta-feita-um-clique-só-15122026).

- 2026-11-14 — Relógio "tempo decorrido" da rede nascia em ~1 min: contava `Date.now()` do PC contra o início gravado pelo servidor (NTP ok). `consulta-lote-detalhe.js` passa a medir o desvio pelo cabeçalho `Date` do polling e conta na hora do servidor; traço até a primeira medida.

- 2026-11-02 — Preset CPF publicado após autorização, runtime com quatro PF/33 PJ e outros grupos de config preservados;57 testes/364 asserções e oito cenários visuais aprovados. Conferência dos oito requisitos registrada com lacunas das demais fontes mantidas.

- 2026-11-02 — Interrupção após cache durável e fechamento concorrente revelaram perda/duplicação de estorno; recuperação e trava corrigidas com provas sintéticas, mantendo PF desligado e as tarifas atuais.

- 2026-11-02 — 82 complementos PF classificados nas fichas/matriz, contratação e modal PF preparados com 123 testes/758 asserções e revisão visual PF/PJ nos dois temas/tamanhos. Produção segue somente CNPJ; liberação PF aguarda autorização específica.

- 2026-10-14 — Consultar novamente pela tela (`ReconsultaPelaTela`, `?reconsulta=`), memo `AssinaturaPagaMemo` (scoped) e tela de fontes limitada a 1440 px como o lote. Reproduzido em Chrome headless com banco isolado: sem erro de JS no caminho lote → reconsulta (SPA) → fontes; testes `ConsultarNovamenteAlaCarteTest` (9) e `CatalogoSemNmaisUmAssinaturaTest` (3).

- 2026-10-14 — Lugar da consulta (lote 930): sugestão igual ao cadastro deixa de contar como escolha, sede da Receita sugerida e conferida antes de executar (aviso + "Consultar na sede"), e cards de SINTEGRA/CND Estadual/Municipal mostram a UF consultada com ressalva quando não é a sede. Aviso validado em página estática com o CSS real (1280/390 px, claro/escuro); sem consulta paga. Ver [Escopo da consulta](#escopo-da-consulta-esfera-e-uf).

- 2026-10-14 — Respostas/comprovantes automáticos durante o processamento, com seleção manual preservada, deduplicação de snapshots, cancelamento de respostas atrasadas e nova tentativa em falha. Seis testes PHP/55 asserções aprovados; Chromium com Blade real e transporte sintético em 1440/520/390/320 px, claro/escuro, seleção, chegada de dados, troca de alvo, foco/rolagem, falha/retry, SPA, reconexão e conclusão. Evidências em `storage/app/evidencias-frontend/rede-oficial-respostas-20261014/`; sem consulta paga. CSS/JS próprios dispensam build.

- 2026-10-14 — Transição Fontes → processamento sem recarga completa, com rolagem até o canvas; Chromium com Blade real e transporte simulado em 1440/390 px, claro/escuro e movimento reduzido, sem chamadas pagas. Evidências em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/consulta-transicao-20261014/`.

- 2026-10-10 — Explicação recolhida de ordinárias na cota, excedentes e extraordinárias reutilizada nas etapas Alvos e Fontes; componente compartilhado com planos/preços/saldo. Validado claro/escuro em desktop/celular, sem chamada paga.

- 2026-10-09 — Reproduzido e corrigido retorno inerte em `/consultas`; regressão com Blade/bundle reais e transporte sintético em Chromium 1440/390 px, claro/escuro, sem erros JS ou reload.

- 2026-10-08 — Recarga retorna à consulta após o comprovante, preservando alvos/fontes, campos pessoais, finalidade e frequência em memória da mesma aba por 30 minutos. F5/fechamento perde somente a parte em memória; fontes indisponíveis permanecem bloqueadas. [Fluxo de pagamento](../payments.md#confirmação-e-retorno-à-consulta-2026-10-08).

- 2026-10-08 — Matrícula digitada abre escolha explícita entre cotar visualização e inteiro teor; mantém número/associação e encaminha somente a fonte escolhida.

- 2026-10-08 — Consulta por nome inteiramente no modal da etapa Alvos: finalidade e preço antes da busca, escolha explícita do homônimo, criação como Cliente e nascimento persistido para as fontes seguintes. A tela só avança por Escolher fontes após salvar; nenhum lote/fonte é pré-selecionado pela descoberta.

- 2026-10-07 — Refinamento mobile da Rede Oficial: fontes em uma coluna, nomes maiores, conexões pela esquerda e eventos verticais; desktop preservado. Removido `assets-privados/previews-processamento-20261007` a pedido do usuário. Revisão Chromium em 1440/520/390/320 px nos dois temas, com transporte sintético.

- 2026-10-07 — Texto da rede simplificado por preferência do usuário: “Consulta concluída. Confira os resultados.” ao finalizar; durante execução indica apenas respostas disponíveis. Distinção entre entrega e situação fiscal preservada nos resultados/estados.

- 2026-10-07 — Cards de fonte com borda ativa contínua e desfechos reais (sucesso/erro/indeterminado); rede mobile em duas colunas, alvo no topo e conexões laterais, com testes e screenshots nos dois temas.

- 2026-10-07 — Rede Oficial aprovada integrada: contrato real, paralelismo, respostas autorizadas, animação contínua/entrada suave, borda por entrega e conclusão recolhida; PHP/Chromium nos dois temas desktop/celular, sem chamadas pagas.

- 2026-10-07 — Opção 1 preservada; opção 3 simplificada em Rede Oficial, preservando braços curvos e amplitude, com sombras suaves e sem disco inclinado/grade/anéis após feedback do usuário. Opção 2 removida; HTML/PNGs e 36 cenários no Chromium, incluindo claro/escuro em 1440/900/390/320 px, interações, estados, lotes e movimento reduzido.

- 2026-10-05 — Resultados individuais e lote oferecem Conversar com a equipe e Criar tarefa, ambos opcionais; [contrato](../colaboracao.md).

- 2026-10-01 — Abas da família Consultas inseridas nas duas etapas, histórico e painel de monitoramento.

- 2026-09-29 — Histórico (`/app/consulta/historico`) com card mobile compacto em grade de 3 faixas (alvo+ações · produto+custo · resultado+status, sem rótulos, ~330→~210px por lote), data/hora sem quebra no desktop e botão "Nova Consulta" sem quebra de linha. CSS em `.historico-consultas` (`app.css`); conferido no Chromium em 1440, 820, 390 e 320 px sem overflow.

- 2026-09-28 — Campo principal alterna conforme o tipo de busca, com associação separada e valores preservados entre tipos.

- 2026-09-28 — Entradas do piloto integradas às máscaras compartilhadas; testes de formatação, colagem, idempotência e cursor aprovados.

- 2026-09-28 — Atalhos por matrícula, telefone e placa no piloto, com transporte do dado e seleção da fonte; associação a uma pessoa/empresa ainda necessária.

- 2026-09-28 — Resultado do lote omite fontes sem resposta nem tentativa registrada por alvo; conferido no lote 786 (eleitoral ausente para CNPJ, preservada para CPF).

- 2026-09-28 — Resultado do lote: todo alvo abre com o resultado completo e a 1ª fonte expandida (antes só lote de um alvo).

- 2026-09-28 — Avisos de impedimento proporcionais à barra compacta (14 px, peso normal e espaçamento reduzido).

- 2026-09-28 — Aviso de rolagem do modal alterado para “Role para ver mais”, sem restringir a orientação a campos.

- 2026-09-28 — Barra compacta com contraste navy e cantos mais arredondados, conforme revisão visual.

- 2026-09-28 — Reduzidos altura e peso visual da barra de consulta do piloto; mantidos preço, pendências e área de toque móvel.

- 2026-09-28 — Corrigido deslocamento da grade ao abrir a seleção; refinados orientação, resumo e responsividade da etapa Fontes.

- 2026-09-28 — Layout desktop das duas etapas ajustado, catálogo sem coluna vazia antes de selecionar, ações alinhadas e controles maiores. Smoke visual com HTML sintético em 1024/1280/1440/1920 px; geometria mobile inalterada em 390/1000 px.

- 2026-09-27 — Modal indica “↓ Role para ver mais” quando há conteúdo oculto (clicável para rolar); botão bloqueado diz “Preencha os dados” e volta a Concluir/Próximo alvo ao completar.

- 2026-09-27 — Modal de dados mais compacto: removidos título intermediário e aviso de salvamento; cabeçalho/espaços reduzidos, rolagem só nos campos e Concluir fixo no rodapé.

- 2026-09-27 — Enxugada a abertura do modal para “Dados da consulta” e “Para: [fontes]”, sem parágrafo explicativo.

- 2026-09-27 — Melhorada a legibilidade do modal da etapa 2; máscaras compartilhadas ligadas aos campos PF, e-mail sem espaços e datas civis verificadas.

- 2026-09-27 — Piloto avulso reduzido a Alvos → Fontes; dados e preço na mesma página, confirmação de cotação antes de executar e entrada própria de contratação em Monitoramento.

- 2026-09-27 — Catálogo móvel com cabeçalho compacto; seleção preserva largura da grade e resumo aparece depois dos cards no celular.

- 2026-09-26 — Rodapé do piloto oculto sem fontes selecionadas; retorno com botão “Voltar e escolher alvos”.

- 2026-09-26 — Rodapé de fontes alinhado à barra compacta de Alvos e trilha harmonizada com suas pílulas e rótulos responsivos.

- 2026-09-26 — Resumo das fontes oculto sem seleção e recolhido em uma linha após selecionar; Ver lista mantém acesso à remoção individual.

- 2026-09-26 — Etapa de fontes do piloto sem título/descrição visíveis no topo e com trilha numérica compacta, preservando navegação e acessibilidade.

- 2026-09-26 — Botão do piloto padronizado como “Escolher fontes” no desktop e celular, substituindo o “Continuar” móvel.

- 2026-09-26 — Interface da etapa de fontes do piloto por alvo implementada; detalhes em [fluxo-por-alvo.md](fluxo-por-alvo.md). — interface

- [x] 2026-09-25 — Linha de tipo e cidade na carteira do piloto permanece em uma linha no celular, com reticências quando necessário.

- [x] 2026-09-25 — Carteira do piloto: textos de apoio compactos no celular, com expansão acessível por Ver detalhes sem alterar a seleção.

- 2026-09-25 — Piloto `/app/consultas/alvos` refinado; revisão reúne dados e preço, mantendo seleção ao voltar e gates de execução.

- 2026-09-24 — "Município da consulta" virou escolha da lista do IBGE e passou a ser obrigatório para CND Municipal (qualquer UF) e CEAT em SP; o servidor recusa município que não existe na UF.

- 2026-10-15 — FGTS `620` sem inscrição de empregador deixa de ser estornado: vira `SEM_REGISTRO` cobrado ("Sem registro"), a resposta da CAIXA basta. Detalhe em `docs/provedores/caixa/crf-fgts.md`.
- 2026-09-24 — Lote 748 (CPF): o FGTS `620` sem inscrição de empregador passou a ser estornado, com explicação no lugar de "tente mais tarde". O motivo da CEAT sem município agora diz CPF ou CNPJ e domicílio ou sede, conforme o alvo.

- [x] 2026-09-23 — Comprovante PDF refatorado em partials: identificação e resultado em destaque, campos curtos em duas colunas, textos longos com fluxo entre páginas, registros antes das imagens e procedência em largura integral. Tabelas com mais de cinco colunas viram fichas. Preservados data da consulta, ressalvas, SHA-256, QR e aviso de corte; arquivos já arquivados não são reemitidos.

- 2026-09-22 — Resultado de cada fonte por extenso e em destaque, com resumo, emissão/validade e ações sempre visíveis; endereço de autenticidade clicável com botão compacto “Abrir ↗” ao lado do link, junto ao comprovante. Detalhes completos permanecem retráteis.

- 2026-09-22 — Endereço de conferência de autenticidade transformado em botão na ficha da fonte, com indicação acessível de abertura em nova aba.

- 2026-09-09 — A busca de “Quem consultar” passou a ordenar participantes e clientes numa única
  régua de relevância. Correspondência exata em uma base elimina sugestões aproximadas da outra;
  assim, buscar `hidratop` mostra HIDRATOP antes de nomes apenas parecidos como HIDRARA/HIDRAMAT.

- 2026-09-07 — Resultado reorganizado por identidade, síntese, sinalizações e fontes; export junto aos resultados, próximas ações no final, navegação por fonte e ficha responsiva sem duplicação de certidões no alvo único.

- 2026-09-06 — Seleção vazia na etapa 2 limpa os alvos e suas marcações antes de retornar ao catálogo; a lista também sincroniza o checkbox ao remover um documento pelo ×.

- 2026-09-06 — Rodapé condicionado à seleção de fontes, textos de 16 px e botão de continuar com altura mínima de 48 px.

- [x] 2026-09-06 — “Salvar como plano” e “Continuar” compartilham altura mínima de 50 px, tipografia e espaçamento.

- 2026-09-22 — PDF exportável refatorado: capa limpa, cabeçalho próprio e detalhes por documento em nova página, sem os três resumos agregados da abertura.
- 2026-09-22 — PDF: Resultados por fonte com situação em destaque, campos reorganizados, ressalvas e acesso ao comprovante.

- 2026-09-22 — PDF: identificação compacta no topo, CPF sem situação/regime e CNPJ com dados disponíveis, sem duplicação.

- 2026-09-23 — PDF: capa de pesquisa documental com responsável, cliente opcional, datas e alcance por tema; apresentação voltada à entrega profissional ao cliente.

- [x] 2026-09-23 — PDF inclui seção final de comprovantes, com todas as páginas dos PDFs/imagens arquivados e links originais; pendências e falhas de incorporação são explícitas. Conversão exige `poppler-utils` (Dockerfile e container app atualizados); preservar dependência ao substituir a imagem fixada no compose.

- 2026-09-27 — Piloto: dados pendentes e finalidade em modal acionado pelo botão principal; valores preservados ao fechar e execução condicionada ao preço confirmado.

- 2026-09-27 — Finalidade estruturada como campo obrigatório no modal, com estado persistente durante o preenchimento e explicação legal recolhida.

- 2026-10-07 — Apresentação SIGEF ampliada com os dados existentes do lote842; comprovante mantido, registro não confirmado explícito e ressalva de vínculo com o alvo. Claro/escuro e desktop/celular revisados com os dados reais em prévia privada.
