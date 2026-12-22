---
status: concluido
atualizado: 2026-12-22
owner: OficialData
tags: [produtos, relatorios-pdf, pdf-executivo-redesign]
---

# Redesign do PDF executivo (padrão compartilhado) — 2026-06-23

## Transição para a base A4

- [x] O [guia dos novos PDFs](../../plataforma/pdf.md) acompanha o estado por tipo. Os registros abaixo descrevem a evolução do layout anterior.

**Log de progresso**

- 22/12/2026 | Saíram os dossiês e as listas em PDF de clientes e participantes, além do bloco de detalhamento de score no lote. Continuam disponíveis a conferência de documentos emitidos e as planilhas dos cadastros.

## Relatório de consulta por quadro de fontes — 13/11/2026

Pedido do Felipe a partir do `consulta_lote_1135` (31 pesquisas processuais, 30 sem processos): 26 páginas de cartões iguais, parágrafo com 30 nomes de fonte corridos, o mesmo aviso repetido 31 vezes e 30 fontes processuais listadas em "Outras fontes".

- [x] Cada documento abre com cabeçalho estruturado (titular em caixa alta, CPF/CNPJ, UF; protocolo, consulta e emissão à direita), três números (fontes consultadas · com apontamento · não confirmadas) e o destaque do que exige leitura, com o motivo dito pela fonte.
- [x] Todas as fontes em tabela, uma linha cada, agrupadas por assunto; apontamento e resposta não confirmada sobem. Montagem em `App\Support\Reports\QuadroFontesPdf` (lê o badge do presenter, não reclassifica resposta).
- [x] Cartão de detalhamento só para fonte com conteúdo além do veredito. Aviso comum a várias fontes é dito uma vez, com a contagem; ressalva de abrangência vira nota numerada.
- [x] Assunto da fonte por `ConsultaReportService::temaDaFonte()`: fonte `FonteProcessual` fora de `consultas.fonte_etapa` cai em "Pesquisas processuais" (era o defeito do agrupamento).
- [x] Lote com vários documentos abre com "Resumo do lote", uma linha por titular. Selo da capa passa a dizer o resultado. Saíram: "Resultado do lote", "Alcance da pesquisa" corrido, "Resultado deste documento" e `consulta-lote/_capa`.
- [x] Corrigido de passagem: a data da consulta no miolo saía em UTC (3 h à frente da capa).
- [x] Listas em campos: `App\Support\Reports\ListaEstruturadaPdf` lê a linha "Rótulo: valor · Rótulo: valor" do presenter e o PDF mostra tabela (até 5 colunas curtas) ou ficha por registro (processos). Lista sem rótulo segue linha simples; restrição/gravame/bloqueio sobe para antes dos campos, em destaque.
- [x] Busca por telefone, placa, e-mail ou nome (`App\Support\Consultas\BuscaReversa`): capa, cabeçalho e miolo abrem pelo TERMO pesquisado, com "Encontrado: …" no topo; sem contagem de fontes nem quadro. Vale quando o lote inteiro é busca por argumento.
- [x] Cadastro do solicitante não aparece mais nesses lotes, na tela e no PDF (`ResultadoDetalhePresenter::blocos`). O motor já não o consulta desde 06/11/2026 (`dados_receita.alvo_nao_e_assunto`); o card vinha do dado gravado em lotes antigos (871, 1059).
- [x] **Capa escura em todo PDF** (18/12/2026, Felipe): `partials/_capa-parecer` virou página inteira navy
  (`ParecerPdf::CAPA` #0b1730) com o símbolo OD em marca d'água a 8% (`ParecerPdf::marcaDaguaDataUri`,
  gerado do símbolo branco, sem arquivo novo), título branco e o resumo num cartão branco preso à base
  (selo em pílula com a cor do selo + ficha), QR num quadrado branco no rodapé. Desenho aprovado na
  proposta do Filipe (16/12/2026). Mesmos parâmetros: as 10 views que usam a capa (lote, dossiês,
  processo, busca nacional, proposta, guia e catálogo de APIs, relatório de investigação) mudaram sem
  editar nenhuma. Conferido em consulta, dossiê com risco, processo e proposta (selo + 6 linhas).
- [x] Capa (`partials/_capa-parecer`, compartilhada): metadados em ficha de uma coluna, rótulo à esquerda e valor inteiro à direita, no lugar das 3 colunas em que o rótulo quebrava, o valor era cortado e a 2ª linha descia sobre o rodapé. Rodapé da capa com endereço de conferência em uma linha. No lote: Protocolo primeiro, Contratação sem o prefixo "À la carte". Revisão visual só na capa do lote; dossiê, processo e R1 herdam e passaram nos testes.
- [x] Comprovante arquivado (`reports/consulta-evidencia`): cabeçalho com nome de catálogo da fonte (era o nome do arquivo), alvo e documento rotulados, código/consulta/emissão à direita; campos em grade de três; ressalva de cada campo vira nota numerada ao pé da seção; restrição em destaque no topo; CPF/CNPJ e telefone formatados; listas rotuladas em tabela; ressalva e QR num bloco indivisível (`fecho_proprio` no layout). Busca por telefone/placa/e-mail/nome abre pelo termo e por quem foi encontrado (`busca` no contexto, vindo do `ProcessarConsultaJob`), e a hora da consulta deixa de sair "Não informada". Vale para comprovantes NOVOS; os arquivados não são regerados.
- [x] Lotes pesados conferidos (997: 27 fontes; 1030 e 763: 4 documentos; 1133: 31 fontes): destaque com muitos apontamentos quebra entre páginas em vez de pular inteiro; assuntos novos (Meio ambiente, Patrimônio e participações, Imóveis) e certidões de tribunal fora do mapa saem de "Outras consultas"; campos curtos do detalhamento em três colunas.
- [x] Dossiê (participante, cliente e lotes): mesmo cabeçalho estruturado, três números, destaques e quadro de fontes do relatório de consulta (`consulta-lote/_quadro` e `_estilos`, agora compartilhados); detalhamento pelos mesmos cartões, só para fonte com conteúdo. Saíram a síntese em parágrafo, a ficha de identificação repetida e a lista de selos. Data da última consulta em horário de Brasília.
- [x] Valor a receber no Banco Central deixa de contar como apontamento no PDF: destaque próprio "Achados a favor do consultado", em verde-azulado (`QuadroFontesPdf::ACHADOS_A_FAVOR`). Tela e classificação do presenter intactas.
- [ ] Pendente (decisão do Felipe): Nos lotes grandes, 60 a 70% das páginas são os anexos (imagens das certidões originais), fora do alcance do layout.

Log 13/11/2026 — Lote 1135 de 26 para 4 páginas; conferidos também 1129 (9 apontamentos, 2 órgãos fora do ar) e 1030 (4 documentos, certidões). 28 testes do PDF + 66 de superfícies vizinhas aprovados; Pint aprovado. Sem consulta paga: PDFs gerados dos dados já gravados. PDF é sempre claro; nenhuma tela web alterada.

Log 13/11/2026 (2) — Busca reversa e listas estruturadas: lotes 871 (nome), 1081 (telefone) e 1059 (placa) de 4/3/5 para 2/2/3 páginas, achado no topo. 63 testes aprovados. Efeito na tela: lotes antigos dessas buscas deixam de exibir o card cadastral.

## Relatório de contatos, endereços e parentes — 16/10/2026

- [x] Comprovante privado da consulta incorporado ao relatório do lote; identificado como OficialData/base privada. Quantidades e listas completas no corpo; imagens de todos os endereços distintos no comprovante novo e complemento no relatório para arquivos anteriores. Uma localização ilustrada começa em nova página para manter endereço e fotos juntos; datas e ressalvas preservadas. Imagem indisponível gera aviso, sem excluir endereço. Sem alteração da interface web; PDF permanece claro independentemente do tema.

Log: 16/10/2026 — 53 testes/322 asserções aprovados; PDFs sintéticos de relatório e comprovante revisados, incluindo último endereço e anexos. Sem chamadas externas ou substituição de originais. Contrato em [Consulta CNPJ](../consulta-cnpj/README.md#relatório-investigativo-completo--16102026).

## Pesquisa Prévia de imóveis — 16/10/2026

- [x] Rodapé próprio em três colunas: marca/site, código do documento e paginação, com régua navy/dourada igual ao cabeçalho. Seção opcional `rodape_conteudo` preserva o rodapé padrão e seu callback de numeração nas demais views. Conteúdo, código de conferência e paginação mantidos; seis amostras locais renderizadas e duas páginas reais revisadas, sem sobreposição. PDF permanece claro independentemente do tema.

Log 16/10/2026 — Rodapé refinado, 10 testes/145 asserções aprovados e prévia privada `pesquisa-previa-rodape.pdf` gerada a partir do lote 985 já pago; sem nova consulta ou mensagem ao Nelson.

- [x] Cabeçalho próprio refinado por pedido do usuário: marca maior, título em destaque e protocolo/data à direita, repetidos nas páginas. Alteração restrita ao cabeçalho deste PDF, com estilos isolados; conteúdo e margem/paginação preservados. Quatro testes existentes/66 asserções aprovados; seis amostras renderizadas, revisão visual das duas páginas do lote 985. PDF claro independente do tema, sem alteração de interface web.

Log 16/10/2026 — Ajuste somente no cabeçalho e nova prévia privada `pesquisa-previa-cabecalho.pdf`, com duas páginas; sem consulta paga ou mensagem ao Nelson.

- [x] `reports/pesquisa-previa-onr` usa abertura navy/dourada, CPF/CNPJ formatado, resultado e ressalva de titularidade imediatos, indicadores de alcance e tabela de matrículas antes da identificação detalhada. Cabeçalho da tabela repete em páginas seguintes; linhas não são cortadas. Estilos restritos em `partials/_pesquisa-previa-estilos`.
- [x] Cobertura, finalidade, protocolo, solicitante, situação, recibo e mensagem integral continuam presentes. Negativo não comprova ausência de bens; provisório/leitura parcial têm aviso na abertura. Apoio mínimo 9 pt e tabelas 10 pt. PDF permanece claro, independente do tema da interface; nenhuma tela web foi alterada.
- [x] Quatro testes dedicados renderizam o PDF e conferem texto/páginas, CPF/CNPJ, todas as 45 matrículas, recibo e ressalvas. Suíte combinada: 36 testes/856 asserções; Pint aprovado. Inspeção visual de seis cenários: positivo, negativo, provisório, extenso, nome longo e dados já persistidos do lote 985. Amostra real passou de três para duas páginas, matrícula na primeira. Documentos extensos têm paginação variável.
- [x] Novo modelo vale para próximas gerações sintéticas, pela tela e API. Não reescreve PDFs já arquivados nem documentos oficiais da origem. Arquivo original do lote 985 conserva SHA-256 `562461f5097dbf1d13c32e0368ec765e692ce0f561eea9bb55fec10dbba8e765`. Amostras privadas em `assets-privados/nelson-api-pesquisa-previa-20261016/`; sem nova consulta paga.

Log 16/10/2026 — PDF redesenhado e apresentado ao usuário para revisão antes de mensagem ao Nelson; [liberação e evidências](../../provedores/onr/README.md#nelson-acesso-à-api-e-pdf-da-pesquisa-prévia--16102026).

**Branch:** `feat/pdf-padrao-danfe`
**Escopo:** layout base `resources/views/reports/` + partials. Afeta **Consulta Lote** e **Dossiê Participante**.
**Fora de escopo:** standalone Clearance (`clearance/pdf/relatorio.blade.php`) e BI Catálogo (`bi/catalogo-itens-pdf.blade.php`) — não migram nesta fase. **→ Migrados em 2026-06-24, ver "Atualização 2026-06-24 (3)".**


## Revisão integral de leitura — 14/10/2026

- [x] Perfil automático na consulta PDF: visão ativa no servidor, sem pergunta de modelo nem override pela URL. Advogado/imobiliária sem EFD; contador mantém acervo existente e omite seções vazias. Dossiês compartilhados só incluem movimentação/infográficos/impostos quando perfil fiscal e notas existentes; fontes/certidões e originais preservados. Ação “Gerar relatório” padronizada com formatos, filtros, seleção, senha e gates mantidos.

Log: 14/10/2026 — Testes isolados de visão ativa divergente da persona, tentativa de override, acervo presente/ausente e dossiês compartilhados; revisão Chromium desktop/celular claro/escuro com dados sintéticos. [Contrato, capturas e limites](../consulta-cnpj/resultado-mesa-editorial.md#prévia-do-documento-e-perfil-automático--14102026).

A orientação vigente é **resultado primeiro, corpo 11 pt, tabelas 10 pt e apoio mínimo 9 pt**.
Vale também para os cálculos, substituindo a exceção de tabelas/apoio de 8 pt de 09/10.
Manter identidade, classificações, fontes contratadas, cobertura e originais anexos. Não executar
chamadas pagas nem substituir PDFs já arquivados dos clientes.

- [x] Inventário contra o código: **40 templates de entrada**, além das partials e conversores de originais; Completo usa a entrada Essencial, com conteúdo próprio condicional.
- [x] Piso tipográfico corrigido nos templates especializados; indicadores em até três colunas, tabelas de Score e Catálogo de Itens reorganizadas em fichas sem truncar descrições.
- [x] Síntese por produto; apontamentos separados de pendências, procedência junto dos resultados e referências aos detalhes. Badges do presenter preservados, sem transformar dado encontrado em irregularidade.
- [x] Renderizações por família com vazio/parcial/positivo/extenso; revisão visual das aberturas e detalhes extensos, comparação dos mesmos dados e regressão de PDF. Limites da validação abaixo.

### Inventário dos geradores

Todos os nomes abaixo são relativos a `resources/views/`; `.blade.php` foi omitido.
O motor é Dompdf por `PdfReport`/`ParecerPdf`, salvo indicação explícita.

| Família | Entradas | Gerador/ponto de chamada |
|---|---|---|
| Relatórios vendáveis | `reports/relatorio/{essencial,bens,imovel,inquilino}` (Essencial e Completo) | `MontarRelatorio`, `MontarRelatorioBens`, `MontarRelatorioImovel`, `MontarRelatorioInquilino` |
| Consulta privada | `reports/consulta-lote` | `ConsultaReportService::gerarPdf` |
| Consulta pública | `reports/consulta-cnpj-publica` | `Landing/ConsultaCnpjPublicaController` |
| Evidência de consulta | `reports/consulta-evidencia` | `ComprovanteArquivador::arquivarEvidenciaNadaConsta` |
| Pesquisa prévia | `reports/pesquisa-previa-onr` | `ComprovanteArquivador` |
| Participação societária | `reports/participacao-societaria` | `ComprovanteArquivador` |
| Fiscal/BI | `reports/{bi-executivo,bi-cruzamentos,resumo-fiscal,notas-dashboard,catalogo,risk-score,alertas}` | Controllers respectivos; builders de export mantêm filtros e limites existentes |
| Catálogo de itens | `autenticado/bi/catalogo-itens-pdf` | `BiCatalogoItensController` |
| Clearance | `reports/{clearance-dashboard,clearance-busca-avulsa}`, `autenticado/clearance/pdf/relatorio` | `ClearanceController` |
| Processo judicial | `reports/processo/{individual,lote}` | `ProcessosController`; corpo único `_processo` |
| Cálculos | `autenticado/{atualizacao-judicial,custo-processo}/pdf/memoria` | `AtualizacaoJudicialController`, `CustoProcessoController`; simples/completo no mesmo template |
| Investigação | `reports/dossie-investigacao/{relatorio,apresentacao}` | `GerarDossieInvestigacaoJob`, `DossiePacote`; apresentação A4 paisagem permanece exceção |
| Acervo | `reports/acervo/{periodo,alvo}` | `BuscaBensController`, `RelatorioAcervo` |
| Leitura da matrícula | `reports/matricula/leitura` | `MatriculaLeituraController` |
| Auditoria da conta | `reports/trilha-atividade`, `reports/lgpd-trilha-consentimento` | `TrilhaExportBuilder`, `PrivacidadeController` |
| Requerimento | `requerimentos/tjsp-criminal-2g` | `RequerimentoTjspCriminal2g`; preservar formulário e campos exigidos |
| Preços da API | `api_docs/precos-pdf` | `Api/DocsController` |
| Catálogo comercial | `reports/catalogo-comercial` | `CatalogoPdfCommand` + `catalogo-comercial-imprimir.js`, **Chromium** |

Conversores de documentos da origem: `ComprovanteArquivador::htmlParaPdf`, `ComprovantesPdf::paginas`,
`PjeCertidoesProvider` e `MptCertidoesProvider` (HTML → PDF), além das impressões de portais no RPA
(ONR, Transparência, SIGEF, CRF/FGTS, CEAT e TRF3). **Preservam a apresentação da origem**, incluindo
certidões/relatórios recebidos em PDF e anexos unidos por `AnexosPdf`; não recebem síntese nossa nem
alteração tipográfica. Não houve emissão de origem nesta tarefa.

Evidências privadas e cópias anteriores: `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/pdfs-leitura-20261014/`.
Inventários detalhados: `inventario-geradores.json` e `inventario-tipografia.json`.
Capturas de testes são sintéticas; não alteram documentos de clientes.

### Evidências e limites da validação

- **40 entradas / 160 renderizações de cenário** na pasta `matriz-final/`; 39 Dompdf e catálogo Chromium. `variantes/` acrescenta 16 PDFs: Completo, judicial simples/completo e clearance com documentos divergentes.
- **39 comparações com a mesma fixture**, anterior × atual: valores monetários e CPF/CNPJ anteriormente presentes preservados. `preservacao.json` registra a comparação por família. Não é uma prova automática de equivalência de toda frase; `preservacao-texto.json` auxilia a inspeção de mudanças de rótulo, máscara e quebra de linha.
- Limites da folha conferidos pelo Poppler (`geometria.json`), incluindo apresentação em paisagem; nenhuma palavra dos PDFs atuais fora da página. O overflow da apresentação aparece somente na cópia anterior. Aberturas, detalhes e últimas páginas extensas rasterizados e revisados; margens ampliadas para respiro do cabeçalho e da ressalva.
- Banco exclusivo **`oficialdata_pdf_leitura_test`**. Fixtures de testes existentes e exemplos fictícios; renderizações com HTTP não simulado bloqueado. Acervo/investigação usam seus builders reais nos quatro cenários, incluindo 30 bens. Demais cenários combinam exemplos dos testes e variações locais de payload para exercer paginação; não são smokes dos provedores nem homologação de cobertura.
- Requerimento e documentos de declaração preservam seus campos obrigatórios; vazio/parcial/extenso não representam contrato válido de emissão desses formulários. PDF/HTML original de provedor não foi reemitido nem editado. Conversores foram inventariados por código, sem chamada à origem.
- Catálogo em Chromium em **1440 e 390 px**, preferências clara e escura. A peça mantém o papel claro e capa navy sob ambas, conforme a identidade aprovada; não possui alternador nem controles interativos. Sem overflow horizontal. Demais alterações são de impressão, independentes do tema da tela.
- Compilação de **101 templates/partials**, Pint e regressão final isolada: **515 testes / 2.419 asserções**, todos aprovados. Logs completos privados (pasta `testes/`, incluindo `regressao-entrega.log`). A rodada ampliada de calculadoras preserva uma falha anterior na tela web: `CustoProcessoControllerTest`, expectativa “Novo cálculo de custo de processo” em `/novo`; os testes de exportação PDF passam. Não foi alterada a tela nessa revisão.
- Comparações automáticas não substituem leitura de dados reais de todo cliente nem testam toda imagem/anexo possível. Nenhum arquivo arquivado de cliente foi substituído; nenhuma nova chamada paga/IA de leitura foi executada.

Log: 14/10/2026 — Revisão integral concluída: resultado/valores primeiro, apontamentos e pendências separados, procedência próxima do resultado, escala 11/10/9 pt, tabelas largas em fichas, CPF/CNPJ e respiro de paginação. Corrigidos indicadores de resumo fiscal para ler `kpi.valor` e custo de processo para ler `total_cents`; classificações/cobertura preservadas. Evidências privadas e limitação da tela web registradas acima.


Log: 14/10/2026 — Usuário autorizou a aplicação e prefere conferir depois ao emitir um PDF. Templates confirmados no container principal e cache de views limpo; próximas emissões usam a revisão, sem substituir arquivos arquivados. Frente PDF encerrada; inventário, validação e limites acima são o ponto de retomada.


## Estado atual — padrão parecer em todos os PDFs (2026-10-07)

Decisão do Felipe depois do R1: a identidade do parecer vale para **todos** os PDFs do
`reports.layout`; a **capa** só para documento entregue a terceiro.

- [x] **Inter embutida** (`public/binary_files/fonts/`, famílias `Inter`, `InterSemi`, `InterXB`
  por `ParecerPdf::fontesCss()`). `PdfReport::comFontes` libera chroot e cache em `storage/fonts`
  e recria o `FontMetrics` (sem isso o 1º PDF de cada processo perdia a `InterXB`).
- [x] **Cabeçalho** fino: caixa navy `#061122` com o símbolo, nome em Inter ExtraBold, título ao
  lado, hairline clara. **Rodapé de uma linha** com "N / total" (evento `end_document` do dompdf,
  registrado pelo script do `_footer`; `page_script` direto via total = 1).
- [x] **QR saiu do rodapé** (comia 1/5 da folha) para um **fecho** único ao fim
  (`partials/_fecho`), quando a view declara `rodape_hash`.
- [x] Título de seção forte sobre o papel com régua navy, nunca órfão; quem pinta o título com
  fundo inline continua com texto branco. Linha de `.table` não quebra entre páginas.
- [x] **Capa opcional** (`@section('capa')` + `partials/_capa-parecer`): página 1 sem margem,
  cabeçalho, rodapé e numeração a partir da 2. Usam: R1 e **resultado da consulta**
  (`consulta-lote`, que perdeu o `_cabecalho` próprio; o alcance da pesquisa abre a página 2).
- [x] `.pdf-documento` virou `inline` (o `inline-block` subia o número acima do rótulo).
- [x] Capa nos dossiês (participante, cliente, lotes, investigação) e no processo individual
  (`reports/dossie/_capa`: selo = score com a cor de risco). Página 1 sem cabeçalho/rodapé graças
  a um bloco vazio em fluxo depois da capa — sem ele o rodapé fixo aparecia na capa.
- [x] Varredura das demais famílias concluída em 14/10/2026; evidências e limites na revisão integral acima.



- [x] Corpo compartilhado em **11 pt**, tabelas em **10 pt** e apoio a partir de **9 pt**.
- [x] Consultas, dossiês e partials compartilhados usam a escala em pontos; capa e margem do
  rodapé foram ajustadas para acomodar o texto maior. Não reduzir fonte para caber na folha.
- [x] CPF/CNPJ renderizados por `components/documento-pdf.blade.php`: `Documento::formatar`,
  máscara brasileira, zeros iniciais e CNPJ alfanumérico preservados, sem quebra no identificador.
  Documentos já mascarados são preservados; números de protocolo não recebem máscara de CPF.
- [x] Listas PDF de clientes e participantes agrupam os dados em quatro colunas legíveis,
  mantendo cadastro, relação fiscal, movimentação, regularidade e última consulta.

Desde 2026-10-07, o PDF compartilhado usa Inter embutida, com DejaVu Sans como fallback.
PDFs permanecem claros para leitura/impressão, independentemente do tema do navegador.
A escala abaixo atualiza o padrão; as seções datadas posteriores registram as decisões históricas.
Templates especializados que declaram tipografia própria continuam exigindo validação individual.

Validação: testes de consultas/dossiês/listas e documento, mais raster e extração textual de PDFs
fictícios (incluindo `012.345.678-90`, `00.123.456/0001-99` e texto extenso multipágina).
Duas falhas anteriores de `PdfMarcaDaguaTest` reproduzidas também com o layout original:
política do plano Essencial e requerimento TJSP sem layout compartilhado. Não decorrem desta escala.

## Ficha canônica de empresa e quadro societário — 2026-10-08

- [x] `components/empresa-pdf.blade.php` é a estrutura compartilhada: nome, CNPJ canônico em linha própria, campos cadastrais disponíveis, quadro societário e procedência. `FichaEmpresaPdf` organiza situação, natureza, porte, capital, abertura e endereço sem pesquisar dados novos.
- [x] `components/quadro-societario-pdf.blade.php` preserva nomes, documentos mascarados, qualificação e data de entrada. Distingue informação não disponível de lista vazia; nenhuma delas comprova ausência de sócios. Texto societário preexistente é preservado.
- [x] Usam a ficha Essencial, Busca de Bens, Inquilino PJ, consulta pública, participação societária, consulta em lote, dossiês de cliente/participante e empresas encontradas no dossiê investigativo. QSA vem somente do resultado já armazenado; minimização da consulta pública e do Inquilino PF preservada.
- [x] Nome em 13 pt, dados e tabela em 10 pt, apoio em 9 pt; campos e linhas societárias não se dividem entre páginas, sem truncar nomes extensos. PDF permanece claro independentemente do tema da interface.

Validação: 218 testes/909 asserções, Pint e render da ficha investigativa; revisão raster de Essencial e Busca de Bens reais. Os cinco PDFs prontos do usuário 1 foram substituídos no mesmo caminho, com backups privados em `backups/relatorios-user1-visual-20261008-065907/`. Preservados emissão, protocolo, leitura, parecer, anexos e cobrança; somente a contagem de páginas foi atualizada. Sem consultas externas. Nenhuma interface web alterada nesta padronização; a revisão visual refere-se ao PDF claro.

## Objetivo

Refazer do zero o design do PDF compartilhado. Alvo: **executivo, minimalista, contábil, moderno**. Público = contadores que entregam o relatório pro cliente final. Seções dividem o documento mas **fluem continuamente** (não 1 seção por folha).

Direção visual escolhida pelo usuário: **barra slate + corpo aberto** (sobre "editorial mono" e "boxed refinado").

## Estado canônico da marca — 2026-08-16

- O chrome compartilhado usa o ícone `public/binary_files/logo/oficialdata-icon-512.png` dentro da
  caixa navy e o wordmark **OficialData**, espelhando o lockup da web.
- A marca d'água única diz **OFICIALDATA**.
- O rodapé diz **“OficialData · Consultas e monitoramento”**, seguido do emissor/hash e da página.
- `App\Support\Marca` continua sendo a fonte de nome, URL e contato; nenhum PDF escreve a marca
  anterior ou um domínio literal.
- A limitação técnica do dompdf permanece: tipografia DejaVu e imagens locais, sem depender do CSS
  ou dos componentes Blade da interface web.

## Princípio dirigente

**Só restyle.** Zero mudança em controllers, services, view-models ou contrato de dados. Apenas CSS + estrutura de markup no layout/partials/views. Os nomes de classe existentes (`.secao`, `.secao-header`, `.badge`, `.mono`, `.kv`, `.tab`, `.card`) são preservados e re-estilizados — minimiza churn e mantém a suíte verde (testes asseguram conteúdo/HTTP/render, não pixel).

Cores: **fonte única = `App\Support\Reports\ReportTheme`** (não redefinir hex de status). Acento estrutural slate `#1f2937` é o único acento de marca.

## Tokens

| Token | Valor |
|---|---|
| Base font | 11pt DejaVu Sans, tinta `#111827`, line-height 1.5 |
| Rampa tinta | `#111827` / `#374151` / `#6b7280` / `#9ca3af` |
| Hairline | `#e5e7eb` · zebra `#f9fafb` |
| Acento estrutural | slate `#1f2937` (barra de seção, régua header) |
| Marca (wordmark) | navy `#1e4679` — cor da âncora da logo (amostrada do PNG); usada **só** no wordmark "OficialData" do header |
| Status | `ReportTheme::OK #047857` · `ALERTA #d97706` · `IRREGULAR #dc2626` · `NEUTRO #9ca3af` · `OUTRO #374151` |
| Identificadores | CPF/CNPJ: `documento-pdf`, sans 10pt sem quebra; chave/CFOP/CST: DejaVu Sans Mono |

Escala atual:
- Corpo: 11 pt; valores principais: 11–13 pt.
- Rótulos/apoio: 9–10 pt, com contraste suficiente para impressão.
- Tabelas: cabeçalhos 9 pt, células 10 pt.
- CPF/CNPJ: 10 pt, pontuação canônica, sem quebra nem tracking adicional.

## Chrome

### Layout base (`reports/layout.blade.php`)
- `@page` margins: top 92px, bottom 52px, laterais 32px.
- Remove `@include('reports.partials._marca-dagua')`. **Deleta o partial.**
- `.secao` perde a borda externa. `.secao-header` vira a barra slate.
- `.secao { margin-bottom:14px; }` · seções fluem; só sub-blocos `page-break-inside:avoid`.

### Header (`partials/_header.blade.php`)
- Logo esq (~26px) **+ wordmark "OficialData"** ao lado · título doc (slate caixa-alta) · meta dir (cinza, `@yield('meta')` + "gerado em").
- **Wordmark:** `<span>OficialData</span>` — DejaVu Bold 16px, navy `#1e4679` (cor da logo), `vertical-align:middle`, `margin-left:7px`. Célula da logo alargada p/ 210px + `white-space:nowrap`. Espelha o header da landing (`text-xl font-bold`), mas em DejaVu (dompdf não embute Instrument Sans; `isRemoteEnabled=false`). Decisão: não embutir TTF — corpo do PDF inteiro é DejaVu, um único glifo Instrument destoaria. Ver "Atualização 2026-06-24".
- Régua slate `#1f2937` 1.5px sob o header.
- Sem watermark.

### Footer (`partials/_footer.blade.php`)
- Hairline topo · marca à esq (cinza pequeno) · "Página X de Y" à dir.
- **Mantém o `<script type="text/php">`** de numeração de página (dompdf não resolve `{PAGE_NUM}` em HTML). Remove o texto central redundante ("uso interno").

### Componente Seção
- Barra: `background:#1f2937; color:#fff; padding:5px 8px; font-size:9px; font-weight:bold; text-transform:uppercase; letter-spacing:.1em;`
- Suporta meta/badge à direita (tabela 2-col dentro do header, dir alinhada à direita).
- Corpo: sem borda, `padding:8px 2px`, separadores hairline internos.

### Partials de conteúdo
- `_kpi-strip` — células abertas, divisor vertical `1px solid #e5e7eb` (último sem), valor 13px bold, sem caixa externa.
- `_bar-chart` — trilho `#f3f4f6` fino (~10px), barra `hex` de `ReportTheme`, label 8px.
- `.badge` — sólido hex inline + texto branco (inalterado na semântica).

## Consulta Lote (`reports/consulta-lote.blade.php`)

Fluxo de seções (contínuo):
1. **RESUMO DO LOTE** — kv: escritório/empresa própria · plano · período (min/max consulta) · total CNPJs · data. *(Dados já disponíveis no view-model; se algum campo não existir hoje, exibir o que houver — sem novo cálculo.)*
2. **RESUMO OPERACIONAL** — kpi-strip atual (total / sucesso / erro / score médio / CND federal ok / restrita).
3. **RESULTADOS** — tabela re-estilizada: th slate-claro→hairline, zebra `#f9fafb` em linhas alternadas, badges de status via `ReportTheme`. Colunas condicionais por `consultas_incluidas` (inalterado).
4. **DETALHAMENTO POR CNPJ** — por bloco: sub-cabeça slate (`doc` mono + `nome`), linha de resumo, cards 2-col. Card re-estilizado: borda hairline `#e5e7eb` + faixa-topo slate 2px (sem caixa pesada). Comprovante: link + url mono pequeno.

## Dossiê Participante (`reports/dossie/*.blade.php`)

Fluxo de seções (contínuo):
1. **IDENTIFICAÇÃO** (`_resumo`) — kv: razão social · CNPJ (mono) · situação · UF.
2. **REGULARIDADE & SCORE** (`_resumo`) — badges das certidões (até 6 blocos) + barra-score (gauge horizontal, cor `riscoHex`).
3. **MOVIMENTAÇÕES** (`_resumo`) — kpi-strip (total notas / valor / entradas / saídas / período).
4. **INFOGRÁFICOS** (`_infograficos`) — bar-chart por competência (entradas `OK` / saídas `IRREGULAR`) + bar-chart top CFOPs (`#4338ca`).
5. **DETALHAMENTO** (`_detalhamento`) — cards certidões/fontes · kpi-strip impostos (ICMS/PIS/COFINS/alíq média) · tabela por CST.

## Arquivos tocados

| Arquivo | Ação |
|---|---|
| `resources/views/reports/layout.blade.php` | restyle `.secao`/`.secao-header`, remove watermark include |
| `resources/views/reports/partials/_header.blade.php` | restyle header, régua slate |
| `resources/views/reports/partials/_footer.blade.php` | restyle, remove texto central, mantém script php |
| `resources/views/reports/partials/_marca-dagua.blade.php` | **deleta** |
| `resources/views/reports/partials/_kpi-strip.blade.php` | restyle células/divisor |
| `resources/views/reports/partials/_bar-chart.blade.php` | refina trilho/barra |
| `resources/views/reports/consulta-lote.blade.php` | nova seção "Resumo do Lote", restyle tabela/cards |
| `resources/views/reports/dossie/participante.blade.php` | restyle CSS embutido |
| `resources/views/reports/dossie/_resumo.blade.php` | ajuste de markup às novas classes |
| `resources/views/reports/dossie/_infograficos.blade.php` | inalterado (usa partials) |
| `resources/views/reports/dossie/_detalhamento.blade.php` | ajuste de markup/cards |

**Não** toca: `ReportTheme.php`, `PdfReport.php`, controllers, services, view-models.

## Testes

Suíte existente (PdfLayoutTest, PdfReportTest, DossiePdfTest, ConsultaPdfDetalheTest, ClearanceRelatorioPdfTest, BiCatalogoPdfTest) deve seguir **verde sem edição** — asserts são de conteúdo/HTTP/render. Rodar como `www-data` (perm storage). Se algum teste assertar markup/CSS removido, ajustar o teste pro novo markup (caso a caso).

Validação visual: gerar 1 PDF de Consulta Lote e 1 de Dossiê com dado real e revisar (passo do usuário — host é prod).

## Decisões fechadas

- Direção visual: barra slate + corpo aberto.
- Marca d'água ladrilhada: **removida**.
- Seções fluem, não 1 por folha.
- Só restyle; contrato de dados intacto.
- Standalone Clearance + BI Catálogo: fora desta fase.

## Atualização 2026-06-24 — orientação A4 + wordmark no header

Dois ajustes no padrão compartilhado (`PdfReport` + `reports/partials/_header.blade.php`), aplicados a **todos os 5 PDFs** que estendem `reports.layout`.

### 1. Orientação A4 padrão = retrato

`PdfReport::render($view, $dados, $orientacao = 'portrait')` → `setPaper('a4', $orientacao)`. Padrão = **retrato** (595.28 × 841.89 pt).

- **Consulta Lote** estava `'landscape'` (842 × 595) — destoava do BI executivo (retrato). Trocado p/ `'portrait'` em `ConsultaReportService::gerarPdf`. Tabela de Resultados (todas as colunas, plano Due Diligence) e cards 2-col do detalhamento cabem na largura retrato sem overflow (validado por raster).
- **Revogado em 2026-07-09:** a exceção de `BiCatalogoItensController` em `'landscape'` deixou de valer. A regra atual é: todos os PDFs em A4 retrato.
- Regra atual: novos PDFs nascem e permanecem em A4 retrato.

### 2. Wordmark "OficialData" no header

Logo (âncora) agora vem acompanhada do wordmark textual, espelhando o header da landing (`partials/header.blade.php`: `text-xl font-bold text-gray-900`).

- Fonte: **DejaVu Bold** (nativa dompdf), 16px. **Não** Instrument Sans — dompdf tem `isRemoteEnabled=false` e não embute a Google Font; embutir o TTF foi descartado (asset binário + seria o único glifo não-DejaVu do doc). Mesmo tamanho/peso da landing.
- Cor: navy **`#1e4679`** — token dedicado ao wordmark e à caixa do símbolo. Não é o slate estrutural `#1f2937`.
- Markup: célula da logo 150→210px + `white-space:nowrap`; `<span vertical-align:middle margin-left:7px>`.

### Testes

`PdfLayoutTest`, `ConsultaPdfDetalheTest`, `PdfReportTest` — verdes sem edição (asserts de conteúdo/render, não pixel). Rodar como `www-data`.

## Atualização 2026-06-24 (2) — marca d'água + identificadores no rodapé + fix de paginação

Pedido do usuário: "marcas de água e identificados no cabeçalho e rodapé". Aplicado ao layout/header/footer **compartilhado** → afeta os 5 PDFs. **Decisão revista:** a marca d'água tinha sido REMOVIDA em 2026-06-23 (ladrilhada, poluía). Agora **reintroduzida** numa forma discreta (uma diagonal única, não ladrilhada) a pedido do usuário.

### 1. Marca d'água — UMA diagonal centralizada (`partials/_marca-dagua.blade.php`, recriado)

- Texto "OFICIALDATA" único, centralizado, cinza muito claro `#eceef3` (~6%), girado via `transform:rotate(-32deg)`. **Não ladrilhado.**
- **Implementação = HTML `position:fixed`, NÃO script php.** Descoberta dura: neste build do dompdf, overlays via `<script type="text/php">` (`page_text` e `page_script`) **só pintam a 1ª página** (rodam 1× no contexto da página 1). Só elementos `position:fixed` em HTML repetem em todas as páginas. Por isso marca d'água, rodapé e numeração são todos HTML fixo.
- Opt-out: `@hasSection('sem_marca_dagua')` no layout (view define a section p/ suprimir).

### 2. Identificadores no rodapé (`partials/_footer.blade.php`)

Rodapé em 3 colunas: **esq** marca ("OficialData · Monitoramento Fiscal Inteligente") · **centro** "Emitido por {emissor} · Doc {hash}" · **dir** "Página N".

- **Emissor** = `PdfReport::emissor()`: razão social da empresa própria do usuário (escritório) → fallback nome fantasia / nome / `user->empresa` / `user->name` → "OficialData" se anônimo (ex.: render via CLI/tinker).
- **Hash de integridade** = `PdfReport::hashDocumento(...$ids)`: SHA-256 sobre identificadores do doc, 12 hex maiúsculo. Determinístico (mesmo doc ⇒ mesmo hash), **não** sobre bytes/timestamp. Cada view seta `@section('rodape_hash', PdfReport::hashDocumento(...))`:
  - consulta-lote: `('lote', $lote->id, updated_at->timestamp)`
  - dossiê: `('part', $participante->id, $documento)`
  - bi-executivo: `('bi', json_encode(periodo))`
  - bi/catalogo-itens: `('cat', json_encode(filtros), count)`
  - clearance: reusa o hash rico do `RelatorioExecutivoService` (substr 12, upper)
  - Rodapé só mostra "· Doc {hash}" se a view setou a section (`@hasSection('rodape_hash')`).

### 3. Numeração de página — CSS counter (fix de bug pré-existente)

Bug latente: o script php `page_text("...{PAGE_NUM} de {PAGE_COUNT}")` mostrava **"1 de 1"** na p1 e **nada** na p2 de docs multipágina (script só roda no contexto da p1; `{PAGE_COUNT}` resolve 1). Corrigido p/ **CSS counter** num elemento `position:fixed`:

```css
.rodape-paginacao:before { content: "Página " counter(page); }
```

- `counter(page)` **funciona** por página (1, 2, 3…). `counter(pages)` (total) resolve **0** neste build e `{PAGE_COUNT}` via script resolve 1 → **total de páginas é indisponível**; por isso "Página N" sem "de Y". Não insistir em "de Y" sem trocar de engine.

### Testes

`PdfLayoutTest` atualizado (assert de `counter(page)` + "Emitido por" + partial de marca d'água) e `PdfReportTest` (hashDocumento determinístico/12-hex + emissor fallback). Suíte PDF/Report: **48 verdes**. `tests/` não é montado → `docker cp` antes de rodar; pest como `www-data`. Validado por raster (consulta-lote 2 páginas: marca d'água, emissor, hash e "Página N" em ambas).

## Atualização 2026-06-24 (3) — padronização dos corpos + emissor = domínio

Pedido do usuário: "padronizar para todos os PDFs seguirem esse design gráfico padrão". Mapeamento: **todos os 5 geradores usam `PdfReport::render` → todos estendem `reports.layout`** (chrome/marca d'água/rodapé já eram compartilhados em todos os 5). O **corpo** (seções/tabelas/KPIs) é que divergia: o redesign de 2026-06-23 só converteu consulta-lote + dossiê.

**Estado dos corpos após esta sessão:**

| PDF | Chrome (header/marca/rodapé) | Corpo barra-slate |
|---|---|---|
| consulta-lote | ✅ | ✅ (2026-06-23) |
| dossiê participante | ✅ | ✅ (2026-06-23) |
| clearance/pdf/relatorio | ✅ | ✅ (2026-06-24, esta sessão) |
| bi/catalogo-itens-pdf | ✅ | ✅ (2026-06-24, esta sessão) |
| **bi-executivo** | ✅ | ❌ **PENDENTE** — títulos bold simples + KPIs em caixa, não `.secao-header`/`_kpi-strip` |

### 1. Emissor do rodapé = domínio canônico

`PdfReport::emissor()` deixou de derivar a razão social do escritório (empresa própria do usuário) e passou a retornar **o domínio canônico de `Marca::host()`** (decisão do usuário — não quer o nome do contador no rodapé). Views ainda podem sobrescrever via `@yield('rodape_emissor')`. Teste ajustado.

### 2. Estilos base centralizados no `layout.blade.php`

Helpers de conteúdo agora vivem **uma vez** no `<style>` do layout (vira o padrão único, todo PDF herda): `.muted`, `.small`, `.right`, `.center`, **`.table`** (th claro `#f9fafb` + régua slate `#1f2937`, td hairline `#f3f4f6`, zebra `#fbfbfc`) e **`.card-slate`** (hairline + faixa-topo slate 2px). Consulta-lote/dossiê (aprovados em 2026-06-23) **não foram tocados** — seus CSS locais idênticos no `@push('estilos')` sombreiam os do layout sem efeito visual.

### 3. Clearance + BI Catálogo migrados pro padrão barra-slate

`clearance/pdf/relatorio.blade.php` e `bi/catalogo-itens-pdf.blade.php` reescritos (só restyle, **dados/bindings intactos**):
- Cabeçalhos de seção ad-hoc (`.sec-title` sublinhado) → **`.secao` > `.secao-header` (barra slate) > `.secao-body`**.
- Tabelas próprias (`.data-table` th slate-cheio) → **`.table`** compartilhada (th claro + régua slate).
- Clearance: 4 cards de resumo → **`_kpi-strip`**; capa (escritório/acervo) → 2 `.card-slate`; cores de status via `sevHex` alinhadas ao `ReportTheme` (`#dc2626/#d97706/#047857`); badge via `_badge`.
- BI Catálogo também segue **A4 retrato** desde 2026-07-09; a exceção anterior em paisagem foi removida.

### Resultado

Os 5 PDFs compartilham o **chrome**: header (logo + wordmark navy), marca d'água diagonal única, rodapé (domínio canônico + `Doc {hash}` + `Página N`). **Corpo** barra-slate (`.table`/`.secao`/`_kpi-strip`/`_badge`): 4 de 5 (consulta-lote, dossiê, clearance, catálogo). Validação histórica por raster: consulta-lote, clearance lote #10, catálogo e bi-executivo. **Atualização 2026-07-09:** todos em A4 retrato.

### Limitação conhecida (não regressão)

`bi/catalogo-itens-pdf` em acervos grandes estoura memória do dompdf (renderiza todos os itens, sem paginação). Pré-existente — independente do restyle. Mitigar no futuro com cap de linhas/streaming se virar problema real.

### Testes

PDF/Report: **15 verdes** no recorte relevante (Pdf/*, ClearanceRelatorioPdfTest, ClearancePdfTest, BiCatalogoPdfTest, ConsultaPdf, Dossie, PdfReport unit). Falhas no recorte amplo `Clearance|Consulta` são de lógica InfoSimples/persistência (WIP da branch compartilhada), **não do PDF**. Pint limpo em `PdfReport.php`.

## Atualização 2026-07-02 — inventário real (6 PDFs) + cores unificadas em `ReportTheme`

Esta seção corrige o inventário acima, que ficou desatualizado (commits de 2026-07-01/07-02 já converteram `bi-executivo`, e `reports/dossie/cliente.blade.php` nunca tinha sido listado).

### 1. Inventário completo — são 6 geradores, não 5

Todos passam por `PdfReport::render()` → `reports.layout`:

| PDF | Controller/Service | Corpo barra-slate |
|---|---|---|
| `reports/consulta-lote` | `ConsultaReportService::gerarPdf` | ✅ |
| `reports/dossie/participante` | `ParticipanteController` | ✅ |
| `reports/dossie/cliente` | `DashboardController` | ✅ (wrapper fino do mesmo `_bloco` do dossiê) |
| `autenticado/clearance/pdf/relatorio` | `ClearanceController` | ✅ |
| `autenticado/bi/catalogo-itens-pdf` | `BiCatalogoItensController` (A4 retrato desde 2026-07-09) | ✅ |
| `reports/bi-executivo` | `BiController` | ✅ (concluído — ver abaixo) |

`bi-executivo` deixou de ser exceção: já usa `.secao`/`.secao-header`/`_kpi-strip`/`.table` como os demais.

### 2. Bug de cor corrigido — badges de risco fora da fonte única

`bi-executivo.blade.php` (seção "Contrapartes") reimplementava seu próprio mapa de cor para classificação de risco (`$badgeHex`) em vez de chamar `ReportTheme::riscoHex()` — a fonte única já usada por `consulta-lote` e `dossie/_resumo`. Os valores tinham **derivado** dos canônicos:

| Classificação | Valor errado (local) | Valor correto (`ReportTheme`) |
|---|---|---|
| baixo | `#16a34a` | `#047857` (OK) |
| medio | `#f59e0b` | `#d97706` (ALERTA) |

Resultado prático antes da correção: o mesmo participante classificado "baixo risco" aparecia em tons de verde/âmbar diferentes conforme o PDF (BI Executivo vs. Consulta Lote/Dossiê). **Corrigido**: `bi-executivo.blade.php` agora chama `ReportTheme::riscoHex($it['classificacao'])` diretamente, sem mapa local.

### 3. Literais de cor substituídos por constantes (mesmo valor, fonte agora rastreável)

Três arquivos tinham os hex **corretos** (batiam com `ReportTheme`), mas como literais copiados — risco de drift silencioso se a paleta mudar. Trocados por referência à constante:

- `autenticado/clearance/pdf/relatorio.blade.php` — `$sevHex` (`critica`/`revisar`/`ok`) agora referencia `ReportTheme::IRREGULAR`/`ALERTA`/`OK`.
- `reports/consulta-lote/_capa.blade.php` — colunas de veredito (`regulares`/`com pendência`/`indeterminado`/`sem fontes`) agora referenciam `ReportTheme::OK`/`IRREGULAR`/`ALERTA`/`NEUTRO`. O `#1f2937` da coluna "consultados" foi mantido literal — é o acento estrutural slate, não uma cor de status.
- `reports/consulta-lote/_panorama-lote.blade.php` — bloco "Regularidade fiscal" (`$regRows`) idem.

**Não tocado** (fora de escopo — não é cor de status/risco): `autenticado/bi/catalogo-itens-pdf.blade.php` usa `$origemHex` (EFD/XML/ambas) com os mesmos hex da view web irmã `bi/catalogo-itens.blade.php` — já é uma fonte consistente entre si, só não centralizada em `ReportTheme` (não há constante de "origem" lá).

### 4. Regressão

Suíte `Pdf/*`, `ClearanceRelatorioPdfTest`, `ClearancePdfTest`, `BiCatalogoPdfTest`, `ConsultaPdfDetalheTest`, `DossiePdfTest`, `PdfReportTest`: **24 verdes** após limpar cache de view (`php artisan view:clear`, havia arquivo de cache órfão de outra execução). Uma falha pré-existente e não relacionada: `PdfLayoutTest` (marca d'água). **Corrigido em 2026-08-20:** o partial `reports/partials/_marca-dagua.blade.php` EXISTE no disco e o teste está verde — a afirmação de ausência acima envelheceu e ficava dando trabalho de verificação a quem lia o doc.

## Atualização 2026-08-20 — acabamento de entrega: marca, QR de conferência e senha

Origem: levantamento do concorrente **Exato Digital**, cujo relatório sai com marca d'água do
emissor, senha, "assinatura digital", QR Code e link de conferência. Copiamos o que tinha lastro
técnico e recusamos o que era promessa (ver "Assinatura" abaixo).

### 1. Inventário corrigido — são 24 geradores, não 6

O inventário de 2026-07-02 dizia 6. Medido em 2026-08-20 (`grep -rn "PdfReport::render" app/`):
**24 chamadas em 14 controllers/services**. Todas passam por `PdfReport::render` → `reports.layout`,
então o chrome (header, rodapé, marca d'água) é compartilhado por construção — foi isso que fez o QR
chegar em 20 relatórios com uma edição só.

### 2. Header = o lockup canônico da web

O header usava `oficialdata-icon-512.png` (o tile navy FECHADO) colado num wordmark DejaVu Sans
`#1e4679`. A web nunca mostra esse tile: o `x-brand-lockup` põe o **símbolo branco transparente**
dentro de uma caixa navy arredondada, e o nome é **mono `#0b1728`**, não sans `#1e4679`.

- `PdfReport::simboloDataUri()` serve `oficialdata-symbol-white.png`; `logoDataUri()` continua
  existindo como fallback do tile fechado.
- O header desenha a caixa `#14294a` em CSS e põe o símbolo dentro, com o nome em DejaVu Sans Mono
  (o par mais próximo do `--font-mono` da web).
- Nome vem de `Marca::nome()`, nunca literal.
- **Sem tagline**: o lockup do app não usa nenhuma, e a única do produto (rodapé da landing) é outra
  frase. Escrever uma terceira aqui inventaria copy de marca.
- `#1e4679` sobrevive só no selo "Relatório Executivo" e na régua dupla.

### 3. QR Code de conferência + página pública `/v/{codigo}`

- **`App\Support\QrCode`** — encoder próprio, PHP puro, sem composer e **sem GD** (PNG de paleta
  escrito à mão). Existe porque `vendor/` vem da imagem Docker e **não é bind-mount**: uma lib de QR
  custaria rebuild de imagem para uma peça de rodapé. Modo byte, nível M, versões 1–10.
- **`App\Support\Documento\Conferencia`** — código autocontido e assinado
  (`bi-79D4B6EFBCF5-20260820-725f95413e`): tipo + hash + data + HMAC derivado da `APP_KEY`.
  **Sem tabela nova** (migration nova é proibida, e o código não pode depender de uma linha que a
  LGPD apague depois). Preço: não há revogação — código válido segue válido.
- Rota pública `GET /v/{codigo}` → `ConferenciaDocumentoController`. Mostra tipo, data e hash;
  **nada do alvo consultado** — o PDF circula fora do produto e a página não pode virar vazamento de
  carteira para quem escaneia um documento achado.
- O QR entrou no `_footer.blade.php` compartilhado, condicionado a `@section('rodape_hash')`. Os dois
  relatórios que não declaravam hash (custo de processo, atualização judicial) passaram a declarar.
  `@section('rodape_doc_tipo')` só troca o rótulo na página pública.
- Margem inferior do `@page` foi de 52px para 78px: QR precisa de área física mínima.

🔴 **Dois bugs de EIXO no format info, achados só pela câmera.** A primeira versão gravava a cópia 1
transposta (`[8][i]` onde a norma manda `[i][8]`) e a cópia 2 transposta no sentido inverso. A área
de dados saía perfeita e **todos os testes passavam** — porque o decodificador do round-trip lia com
a mesma troca, e os dois erros se cancelavam. Nenhum leitor de celular abria o código.

A correção veio de comparar módulo a módulo com a implementação de referência de Nayuki
(`QR-Code-generator`, `python/qrcodegen.py`), que indexa por `(x, y)` — a fonte da confusão. Hoje:
**zero divergências** em v1, v5 e v10. O teste guarda um **vetor de ouro** com as matrizes da
referência; se ficar vermelho, é o encoder que saiu da norma, não o vetor.

**Lição para qualquer formato normatizado:** teste que só conversa consigo mesmo não prova
conformidade. Round-trip prova consistência interna, não aderência à especificação.

### 4. Senha de abertura (opt-in), compartilhada por todas as frentes

- `PdfReport::protegerComSenha()` — RC4 do PDF 1.4 (nativo do dompdf 3.1.4).
  ⚠️ **Ordem obrigatória:** `render()` → `setEncryption()` → `output()`. Chamado antes do render,
  devolve um PDF que abre sem senha **em silêncio**. Senha de dono é aleatória e descartada.
- **`App\Support\Reports\SenhaPdf`** — fonte única da regra: CNPJ/CPF do cliente do relatório, ou o
  da empresa própria quando é a carteira. Existe porque a **tela precisa anunciar** a senha antes do
  download e o **controller precisa aplicar** a mesma — divergir os dois lados entregaria um arquivo
  que ninguém abre. Escopo sempre por `user_id`: `whereKey()` solto deixaria um `cliente_id` chutado
  na query string revelar o documento de outra conta.
- A UI é do componente, não da tela: `x-download-button` e `x-export-option` ganharam a prop
  `senha`, que renderiza o checkbox + a senha resolvida e injeta `senha=1`. Em `x-export-option` o
  checkbox é **irmão** do `<button>`, nunca filho — interativo dentro de `<button>` é HTML inválido e
  o clique dispararia o download antes da escolha.
- Sem documento cadastrado, o PDF sai **sem** senha (cifrar com string vazia produz arquivo que nem
  o dono abre) e a tela avisa em âmbar, antes.
- Ligado em: BI, alertas, clearance, notas, score fiscal, resumo fiscal, clientes e participantes.
  **Não** entra em anexo de e-mail nem no `ComprovanteArquivador` — fluxos automáticos quebrariam.

### 5. Assinatura digital: recusada

A Exato anuncia "assinatura digital". Assinatura PKCS#7/ICP-Brasil exigiria trocar de engine ou
entrar com lib de assinatura, mais certificado A1 e guarda de chave privada no servidor. Entregamos
verificabilidade real (hash + conferência pública) em vez de chamar hash visual de assinatura.

### 6. Marca d'água: mantida como está

Segue só no plano Free, como upsell. Estampar o emissor em todo PDF reverteria a decisão de
2026-06-24 (o contador entrega esse PDF ao cliente final e não quer o próprio nome nele); a
rastreabilidade vem do hash e da conferência pública, que não identificam quem emitiu.

### Testes

`tests/Unit/Support/QrCodeTest.php` (novo, **17 verdes**): vetor de ouro contra a referência,
cópias do format info, módulo escuro, Reed-Solomon divisível pelo gerador, round-trip, PNG válido.
Suítes de PDF/Clientes/Participantes/Support: **154 verdes**.

⚠️ **Vermelho que não é regressão:** 27 falhas por `file_put_contents ... Permission denied` em
`storage/framework/views` e `storage/framework/testing` — arquivos **root-owned** deixados por
artisan rodado como root em outra sessão (ver memory `feedback-artisan-como-www-data`). Some com
`find storage/framework/{views,testing} -user root -delete` no container de teste.

### 7. 🔴 `bottom` de `position:fixed` no dompdf é relativo à ÁREA DE CONTEÚDO

Bug reportado em 2026-08-20: **o QR aparecia cortado pelo conteúdo** em relatórios longos.

A causa não é o que parece. No dompdf, `top`/`bottom` de um elemento `position:fixed` são medidos a
partir da **área de conteúdo** (dentro das margens do `@page`), não da folha. Então um rodapé com
`bottom:14px` fica DENTRO da área onde o texto flui, e a tabela passa por cima dele.

E o remédio intuitivo piora: **aumentar a margem inferior EMPURRA o rodapé para cima junto**,
agravando a sobreposição. A primeira tentativa de correção (52→78→123px) fez exatamente isso — com
123px o rodapé subiu 71px para dentro do conteúdo.

O `_header.blade.php` já convivia com essa regra desde 2026-06-23 usando `top:-90px` contra uma
margem superior de 96px; ninguém tinha registrado o porquê, e o rodapé nunca recebeu o tratamento
equivalente (com `bottom` pequeno e positivo ele sempre invadiu um pouco — só não incomodava
enquanto media ~20px de altura).

**Correção:** o layout calcula os três valores juntos, porque um depende do outro.

```php
$linhasNota     = ceil(mb_strlen($nota) / 115);          // ~125 chars/linha medidos; 115 = folga
$alturaRodape   = 19 + ($temQr ? 58 : 0) + $linhasNota * 9;
$margemInferior = $alturaRodape + 14;
$rodapeBottom   = 14 - $margemInferior;                   // NEGATIVO: desce para a faixa da margem
```

A ressalva entra por **linha**, não por um valor fixo: as do projeto vão de 1 linha (processo) a 3
(LGPD), e nada impede uma view nova de escrever cinco — altura fixa cortaria o QR na primeira
ressalva mais longa que a estimativa. Errar para mais linhas custa área útil; errar para menos volta
a cortar.

A classe `.pdf-rodape` (no layout) carrega o `bottom` calculado; o partial não posiciona mais nada.
A margem varia com o que o relatório declara — quem não tem QR nem ressalva não paga por espaço que
não usa.

Validado em raster com a página **cheia até o limite** e ressalvas de 0, 100, 250, 400, 620 e 950
caracteres (até 8 linhas), na primeira e na segunda página, mais o BI real de 6 páginas. Suíte
PDF + Support + RelatorioProcessoPdf: **109 verdes**.


## Atualização 2026-09-22 — consulta com capa documental

- [x] Cabeçalho exclusivo da consulta, capa com identificação, emitente, emissão e modelo; removidos Resumo Operacional, Resultados e Análise da Consulta agregados. Esta estrutura substitui o fluxo de abertura descrito acima.
- [x] Cada CPF/CNPJ começa em nova página, com nome e documento em destaque; fontes, comprovantes, ressalvas e conteúdo fiscal condicional preservados. Tipografia ampliada e blocos longos podem fluir entre páginas.
- Layout compartilhado aceita `cabecalho` opcional; demais relatórios continuam usando o cabeçalho padrão. Rodapé, QR e política de marca d’água preservados.
- Validação: 24 testes / 119 asserções (`ConsultaPdfDossieTest`, `ConsultaPdfDetalheTest`, `PdfLayoutTest`); PDFs sintéticos de 2 e 7 páginas renderizados, capa e detalhes revisados visualmente. Pest emitiu aviso de permissão no cache de resultados em `vendor`, sem falha nos testes.

- [x] 2026-09-22 — Seção por documento renomeada para **Resultados**: cada fonte abre com classificação original em destaque, mensagem e ressalvas próximas, campos curtos em duas colunas e textos extensos em largura total; comprovante ao final. Partial `_resultado` não reclassifica estados nem presume regularidade.
- Validação dos Resultados: 31 testes / 182 asserções; revisão visual do PDF e cenário sintético de nove páginas com todos os registros preservados.

- [x] 2026-09-22 — Identificação unificada no topo, sem tabela e sem repetir nome/documento: CPF mostra nome, CPF e UF disponível; CNPJ acrescenta situação cadastral e regime somente quando informados. Resultados originais das fontes preservados.

- [x] 2026-09-23 — Capa documental: título “Relatório de pesquisa documental”, alvo e CPF/CNPJ em destaque, responsável pela emissão, cliente vinculado quando disponível, período real da consulta em horário de Brasília e emissão separados. Escopo agrupado por tema com fontes presentes no relatório/selecionadas; situação de cada fonte permanece nos resultados. Removidos modelo e contagem redundante para alvo único. Processo/assunto não são campos do lote e não são inferidos.

## Downloads de documentos — 2026-10-09

- [x] PDFs gerados/arquivados no produto e na consulta pública usam modal nativo com spinner, bloqueio de repetição por aba e liberação ao receber o arquivo ou em erro/timeout. Links externos dos provedores e visualização (`preview=1`) conservam seu fluxo.
- `resources/js/downloads.js`, importado pelo runtime compartilhado `motion.js`, delega links de download e gerencia GET/POST nativos; componentes `download-button`, `export-option` e `catalogo-export-option` preservam filtros, senha, seleção e callbacks. Calculadoras usam `begin()`/`finally` no export via blob; dossiê de investigação e seleção em lote usam o mesmo gerenciador.
- `SinalizarDownload` (middleware global em `bootstrap/app.php`) confirma respostas de arquivo com cookie `od_download_<token>` exclusivo, sem dados privados. Outro download/aba não encerra o modal atual. Erros HTML liberam a UI; fallback de 260 s preserva a recuperação quando não há resposta. Cookie indica início da transferência, como no protocolo anterior.
- Validação: 37 testes/123 asserções em `DownloadSpinnerTest` + `AtualizacaoJudicialControllerTest` (inclui sinal na pilha HTTP, componentes e nominais), `node tests/Frontend/downloads.test.mjs` (bundle/CSS reais, rede sintética; repetição, GET/POST, erro, retomada, troca de conteúdo SPA e tema em 1440/390 px claro/escuro), build e revisão das quatro capturas do modal.

## Log de progresso

- [x] 2026-10-09 — Conferência de completude dos dois Rating Premium PF: 27 páginas originais mapeadas e 374 verificações de conteúdo; restaurados avisos legais integrais e descrições dos indicadores antes resumidos. PDFs substituídos nos mesmos caminhos privados (12/11 páginas), com backup da edição anterior e ledger `auditoria-completude.json`; revisão raster e limites de página aprovados.

- [x] 2026-10-09 — Dois PDFs Rating Premium PF fornecidos pelo usuário recriados como documentos OficialData em A4 (11 e 10 páginas), Inter embutida e texto selecionável; dados e escalas preservados com procedência. Artefatos e gerador privados em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/rating-redesign-20261009/`; conferência visual por raster e extração textual, sem alteração de UI ou consultas externas.

- 2026-10-09 — Downloads centralizados com modal/spinner, bloqueio de cliques repetidos e sinal exclusivo por resposta; PDF simples de cálculo passa a discriminar os valores nominais.

- 2026-10-03 — PDF de consulta reúne certidões/comprovantes no final, sem links repetidos nos resultados; preserva também links de fontes sem arquivo incorporado.

- 2026-10-03 — Título da capa de consulta centralizado em uma linha, em 20 pt, sem quebra manual; validado em PDF A4.
- 2026-10-03 — Escala de impressão ampliada no layout, consultas, dossiês e partials; documentos canônicos sem quebra e listas agrupadas para caber em A4. Validado com testes e PDFs fictícios multipágina.

- 2026-10-08 — Relatórios vendáveis Busca de Bens e Inquilino usam capa/miolo do Essencial, com estilos extraídos para reports/relatorio/_parecer-estilos, layout próprio e ParecerPdf para paginação. Dados, regras e avisos preservados; 70 testes/309 asserções aprovados e PDFs fictícios multipágina revisados em raster.
