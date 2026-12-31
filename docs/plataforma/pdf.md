---
status: concluido
atualizado: 2026-12-26
owner: felipe
tags: [pdf, design-system, relatorios]
---

# PDFs da OficialData: estrutura canônica

Desenho aprovado por partes em 22/12/2026 ([artifact "PDFs da OficialData"](https://claude.ai/artifact/4mXip9o5p8oomfXtw89NSe), 11 páginas). Cópia local sem rede em
`/var/www/trabalho/_referencias/redesenho-pdfs/desenho/` (um `.html` por tipo, uma `.pg` por página, prints em `prints/`).
Os PDFs novos moram em `resources/views/pdf/`. Nada é copiado de `resources/views/reports/`: cada tipo novo entrou e apagou,
no mesmo PR, os templates velhos que substituiu. O que sobrou em `reports/` está em [O que ficou em `reports/`](#o-que-ficou-em-reports).

## Estado por tipo

| Tipo | PR do plano | Estado |
|---|---|---|
| Comprovante | 2 | concluido |
| Resultado | 3 | concluido |
| Ficha | 4 | concluido |
| Dossiê do Caso | 5 | concluido |
| Peça Jurídica | 6 | concluido |
| Exportação | 7 | concluido |

- [x] PR 1. Base compartilhada e amostra local em `pdf.amostra`, sem rota pública.
- [x] PR 2. Comprovante de consulta, anexos e tabelas em fluxo.
- [x] PR 3. Resultado da consulta e do lote, Busca Nacional inclusa.
- [x] PR 4. Ficha da Pessoa e da Empresa gerada no servidor, com os comprovantes anexados.
- [x] PR 5. Dossiê do Caso, leitura com IA só quando pedida e revisada.
- [x] PR 6. Peça Jurídica: memória de cálculo e custo do processo, com a versão do cálculo salvo.
- [x] PR 7. Exportação: trilha, consentimento LGPD, alertas, acervo e processos num esqueleto só.
- [x] PR 8. Limpeza final: apagado o que perdeu chamador, a capa do pacote de certidões migrada; o resto de `reports/` tem dono e motivo abaixo.

## 1. Os seis tipos

| Tipo | O que é | Quem recebe e para quê | Substitui |
|---|---|---|---|
| Comprovante | 1 fonte, 1 alvo: página nossa + documento do órgão intacto | O advogado anexa no processo; prova que consultou na fonte | `consulta-evidencia`, `pesquisa-previa-onr`, `participacao-societaria` |
| Resultado | 1 consulta (1 alvo ou lote), várias fontes; página 1 resolve, comprovantes anexados | O cliente final lê | `consulta-lote`, `busca-nacional` |
| Ficha | Pessoa ou empresa inteira: resumo, cruzamento, linha do tempo, mapas, comprovantes anexados | Cliente e advogado | `window.print()` do Estúdio |
| Dossiê do Caso | O caso inteiro, recortado pelo motivo; IA só se o usuário pedir | Advogado e cliente | `dossie-investigacao`, `judicial/dossie`, R1/Bens/Inquilino viram recortes |
| Peça Jurídica | Memória de cálculo (execução, cumprimento de sentença, atualização) e custo do processo | O advogado junta no processo | `autenticado/{atualizacao-judicial,custo-processo}/pdf/memoria` (apagados no PR 6) |
| Exportação | Lista de auditoria ou de trabalho: trilha de atividade, consentimento LGPD, alertas, acervo, processos | Gestor, titular LGPD | `trilha-atividade`, `lgpd-trilha-consentimento`, `alertas`, `acervo/*`, `processo/*` |

Fora: documento que o órgão entrega (vai intacto), requerimento ao TJSP, material comercial (só herda topo e fecho), PDFs da Ficha.

## 2. Página

- A4 retrato, desenhado em px CSS a 96 dpi: 794 × 1123. Margens: 56 nas laterais, 40 no topo, 32 na base. Conteúdo: 682 px.
- **Topo da página 1:** à esquerda o título (22, peso 700) e embaixo o `Nº` (mono 13, cinza); à direita a logo com 44 de altura e `margin-top: -9px`, para o nome da logo ficar na linha de base do título. Linha de 1 px embaixo, 16 de respiro.
- **Topo das páginas seguintes:** título 16 + `Nº` mono 12 numa linha, logo 32 à direita, e uma linha de lembrete de quem foi consultado e de qual fonte (ou conta e período, na Exportação).
- **Rodapé:** "Emitido em dd/mm/aaaa às hh:mm" à esquerda e "Página N de M" à direita. M conta TUDO, inclusive os documentos anexados. Com logo da empresa, entra "Gerado por" + logo OficialData 24 no rodapé.
- Nenhum conteúdo passa do topo do rodapé (1058 px a partir do alto da página). Medir em cada PR.

## 3. Ordem dos blocos

Topo > Quem ou o Quê (consultado e fonte, caso, processo ou recorte) > Resultado > Pedem Atenção > Lista ou Detalhe >
Documento Anexado > Procedência e QR > Rodapé.

Números, sempre nesta ordem: quantidade principal > outras quantidades > dinheiro > datas > identificadores.
Colunas, sempre nesta ordem: ícone > identificador > descrição > papel (pílula) > estado (selo) > data ou valor.
Aviso de um item: faixa âmbar logo abaixo dele, nunca um bloco de avisos solto.

## 4. Blocos canônicos

| Bloco | Regra |
|---|---|
| Identificação | Quem foi consultado (nome, documento, rótulo em cima do dado) e a fonte (logo do órgão 32, nome, órgão, selo Oficial ou Comercial) lado a lado |
| Resultado | Selo de estado com ícone, fato curto ("214 Processos", "Há Dívida Ativa"), frase de uma linha do que significa e, à direita, até 4 linhas ícone + rótulo + valor numa coluna de 216 px. Abaixo de 560 px de largura as linhas descem. Estados: Consta, Nada Consta, Encontrado, Não Encontrado, Sem Emissão, Em Andamento, Fora do Ar. É o mesmo bloco do drawer e das telas |
| Pedem Atenção | Só o que pesa, uma linha por item, com a página do comprovante ("Pág. 7") |
| Lista Completa | Numerada, uma linha por item, cabeçalho repetido em cada página, agrupada (tribunal, cartório, dia) quando o volume pedir |
| Ficha | Dado com rótulo em cima (12, cinza) e valor embaixo (14, peso 600). Grade de 2 a 4 colunas |
| Linha do Tempo | Só a data do fato, nunca a da consulta. Rótulo só nos pontos graves |
| Como Ler | Só os termos difíceis que aparecem naquele PDF (Positiva, Ajuizada, Penhora, Comercial) |
| Ressalva | Faixa âmbar de uma linha logo abaixo do que ela afeta (índice não publicado, lista recortada) |
| Procedência e QR | Caixa com rótulos (consultado em, resposta da fonte, endereço consultado, quem pediu quando couber, SHA-256 em 2 linhas de 32) e, à direita, coluna de 216 px com o QR 120, "Confira este Documento" e o link completo em mono 12, com o código dividido só em hífens |
| Documento Anexado | O PDF do órgão intacto, depois da página nossa, sem carimbo. Quem conta é a página nossa: "Anexo N de M do Nº ..." no rodapé dela e a página em que o documento começa no índice |

## 5. Régua

- Espaços: só 4, 8, 12, 16, 20, 24, 32 (e as margens 56/40/32).
- Letras: só 24, 22, 20, 16, 14, 13, 12. **Mínimo 12**, em qualquer caso.
- Fontes: Archivo (400, 600, 700; no máximo 3 pesos TTF no dompdf) e IBM Plex Mono 500/600 para número, documento, código, hora e link.
- Selo e pílula: 20 px de altura, raio total, 12 px peso 600.
- Ícones: traço 1.8, 16 px (14 em tabela), cinza `#7e8b9d`. Cor só no ícone de estado.
- Sem flex/grid no dompdf de produção: tabela e posicionamento absoluto. CSS leve (ver memória do OOM do dompdf).

## 6. Cores

- Tinta `#0e1a2b`, texto de apoio `#45536a`, borda `#dce2ea`, fundo de faixa `#edf1f6`, ação/link `#1a4fd0`.
- Estado (texto, fundo, borda): Restrição `#a8251b/#fce7e4/#f1bfb8`, Ok `#12663f/#e3f4ea/#b3dcc4`, Alerta `#8a5a00/#fff3d6/#efd08f`,
  Info `#1a4fd0/#e8effd/#c4d3f6`, Neutro `#45536a/#edf1f6/#dce2ea`.
- Cor só para estado. Tipo, categoria e fonte nunca ganham cor: ícone cinza.
- Peça Jurídica: só preto e cinza (vai para o PJe); o âmbar só na ressalva.
- Mapa: grade de quadrados por UF, rampa `#9cb4f0/#6f91e6/#416dda/#1a4fd0`; no comprovante só com 2+ UFs.
- Sem capa escura e sem score de risco em PDF novo.

## 7. Texto

- Maiúscula em Cada Palavra nos rótulos e títulos. Um item por linha. Nunca " · " nem travessão.
- Fato curto ("214 Processos", não "214 Processos Encontrados"). A frase do que significa vem do catálogo, por fonte e resultado.
- **Protesto sempre com data** quando a fonte trouxer: "Protesto de R$ X, em dd/mm/aaaa"; no resumo, "o Mais Recente em dd/mm/aaaa".
- Datas dd/mm/aaaa, valores `R$ 1.234,56`, CPF/CNPJ por `Documento::formatar`, sem quebra.
- PDF de cartório nunca mostra o requerente.
- Selos **Oficial** e **Comercial**. Comercial: nunca logo, foto ou nome do provedor; frase "Fonte comercial, sem fé pública. Serve para localizar, não para provar." Veículos vêm de agregador: Comercial, inclusive Renajud.

## 8. Marca

- OficialData por padrão. Com logo da empresa (`App\Support\Reports\MarcaCliente`, hoje usada pela Ficha), o topo leva a logo dela e o rodapé leva "Gerado por OficialData".
- Peça Jurídica: o escritório por padrão (nome até 2 linhas, OAB embaixo, ou só a logo enviada).

## 9. Procedência, QR e conferência

- QR em pontos, gerado em SVG a partir de `App\Support\QrCode::matriz()`, nível M, sem logo no centro: módulo = bolinha de raio 0,46; os 3 olhos com anel e miolo de canto arredondado, raio no máximo 1 módulo; tudo `#0e1a2b`.
- Link de conferência por `App\Support\Documento\Conferencia` (rota `/v/{codigo}`). Sem assinatura ICP-Brasil.

## 10. Volume

- A página 1 resolve; o resto vem em "Lista Completa".
- Comprovante: a lista impressa vai até `consultas.comprovantes.max_registros` (500; env `CONSULTAS_COMPROVANTE_MAX_REGISTROS`). Resultado, resumo e destaques contam a lista inteira. Com corte, a página 1 leva o aviso "Recortado" ("Exibindo 500 de 20.608. A lista inteira fica na consulta, na plataforma.") e a lista termina em "Fim do Recorte, 500 de 20.608". Motivo: o comprovante nasce dentro do job da consulta (600 s); 1.500 linhas custaram 131 s de CPU, e em 90 dias até 22/12/2026 houve listas de 20.608, 7.851 e 2.000 itens.
- Geração em partes (dompdf por bloco de páginas) e junção por `pdfunite`, como `AnexosPdf` já faz, para não estourar memória.
- Resultado com mais de 10 documentos: PDF do lote + ZIP com o Resultado de cada documento. Dentro do Resultado, cada fonte imprime até 84 linhas (`Resultado::LINHAS_POR_FONTE`), com o recorte do comprovante; a grade do lote vai em partes de 120 documentos × 12 fontes.
- Exportação: até 1.500 linhas no PDF, com faixa "Recortado" na página 1 e "Fim do Recorte" na última; a planilha leva até 50.000.
  O PDF nasce na requisição. Medido em 23/12/2026 com 8.214 registros (1.500 impressos, 106 páginas): 51,9 s de CPU e
  82 MB de pico, em trechos de 250 linhas (ver "Exportação" abaixo).

## 11. Casos limite (valem para todo tipo)

1. Nome, número, documento, e-mail e IP nunca são cortados nem quebram no meio. Nome longo ganha linhas.
2. Descrição que passa de 2 linhas na coluna vira uma linha de detalhe embaixo, na largura toda (vale para IPv6 e para lançamento de cálculo).
3. Coluna de número medida pelo maior valor da tabela (com sinal e negrito do total). Não coube: a data desce, o texto cede.
4. Uma linha nunca quebra entre páginas; total nunca fica sozinho no alto de uma página; título de bloco nunca fica sozinho no pé.
5. Nome que vem em MAIÚSCULAS da fonte é escrito normal; S.A., LTDA, EIRELI, ME e EPP ficam como são.
6. Muitas partes: até 2 por polo no quadro; 3 ou mais viram a tabela Partes.
7. Página 1 que não cabe perde primeiro o que se repete (parcelas do quadro do total), depois desce o que é de apoio (critérios); o que resolve fica (total, ressalva, resumo, QR).
8. Zero itens: o PDF sai assim mesmo, com o recorte e "Nenhum ...", porque prova que não houve.

## 12. Cada tipo, em uma linha

- **Comprovante:** página nossa (identificação, resultado, detalhe, procedência e QR) + documento do órgão. Desenho: `desenho/comprovante.html`.
- **Resultado:** página 1 com o resultado por fonte agrupado por veredito, Pedem Atenção e procedência compacta; da página 2 os comprovantes. Lote: barra de situação e grade empresa × fonte. `desenho/resultado.html`.
- **Ficha:** P1 pessoa e resumo de 11 assuntos com faixa de conclusão montada por regra; P2 patrimônio, onde encontrar, família, empresas; P3 linha do tempo e 3 mapas; P4 fontes e procedência; depois os anexos. `desenho/ficha.html`, `desenho/empresa.html`.
- **Dossiê do Caso:** P1 caso, "Respostas do Caso" por pergunta do motivo e "Neste Dossiê"; P2 pessoas e rede; P3 patrimônio e linha do tempo; lacunas, índice de anexos com SHA e procedência; IA só se pedida, revisada e com números conferidos. `desenho/dossie.html`.
- **Peça Jurídica:** P1 é o modelo Simples inteiro (processo, partes, total com a frase e a soma, critérios do Art. 798 ou 524, demonstrativo, procedência); P2 rastreio (Completo); P3 bens à penhora quando o processo está num caso. `desenho/calculo.html`, `desenho/limite.html`.
- **Exportação:** recorte, resumo por tipo, Pedem Atenção, lista agrupada por dia, procedência. `desenho/export.html`.

## Como gerar

`App\Support\Pdf\Documento::render` devolve os bytes do PDF. Por padrão gera uma página com a marca OficialData.
Cada item de `paginas` descreve uma folha fixa ou um trecho em fluxo. A view do tipo inclui `pdf._topo` com
`titulo`, `numero` e o `lembrete` das continuações. `pdf._pagina` inclui o rodapé e fornece
`paginaAtual`, `totalPaginas` e `emitidoEm` em São Paulo.

```php
use App\Support\Pdf\Documento;

$pdf = Documento::render('pdf.amostra', [
    'paginas' => [
        ['secao' => 'Dados da Consulta'],
        ['secao' => 'Detalhes', 'lembrete' => 'Conta e Período'],
    ],
], paginasPorParte: 1);
```

- Para usar uma marca já salva, passe `marca: new App\Support\Reports\MarcaCliente($marcaGuardada)`.
  Se o arquivo da logo sumir, o nome ocupa o lugar dela. A edição de marca fica fora desta etapa.
- `anexos` recebe caminhos locais absolutos, autorizados previamente pelo chamador com `AnexosPdf::caminho`.
  A ordem da lista define a ordem de inclusão. A contagem passa por `AnexosPdf::paginas` antes da primeira parte.
  Um anexo ilegível ou uma falha na junção impedem a entrega de um documento incompleto.
- Folha fixa ocupa uma página. O motor rejeita transbordamento e agrupa até `paginasPorParte` folhas no mesmo DOM.
- Uma folha com `'fluxo' => true` ocupa uma parte própria. O dompdf repete o `thead` e mantém cada linha inteira.
  Para várias partes, o motor mede antes apenas as folhas em fluxo. Com uma parte, a contagem sai da própria renderização.
  O `page_script` desenha o rodapé das páginas em fluxo com o deslocamento e o total, inclusive os anexos.
  O `pdfunite` junta os arquivos e o `pdfinfo` confere o total. As páginas do órgão seguem sem carimbos.
- Em `pdf._procedencia`, passe `consultadoEm`, `resposta` e o `sha256` hexadecimal da resposta.
  `endereco` e `solicitante` são opcionais. Omita `solicitante` em cartório. Informe `tipo` e `hashDocumento`
  para a conferência do documento. QR e link apontam para a URL completa de `Conferencia::url`.
  O papel traz a URL inteira em três linhas. A primeira inclui o protocolo, o domínio e o caminho até `/v/`.
  As duas seguintes separam o código em um hífen. Cada linha é um link para a mesma URL do QR.
- Cada item de `paginas` pode levar `'parte' => nome`. As views recebem `paginaDe[nome]`, a página em que a parte
  começa, e `paginaDe['anexos']`, a primeira página anexada. É o que dá o "Pág. 7" de uma folha anterior. Na medição,
  a parte ainda sem página vale zero e ocupa o mesmo espaço.
- `pdf._secao` aceita `notaSecao`, o texto curto ao lado do título. `pdf._procedencia` aceita `camposProcedencia`
  (rótulo => valor, em pares) no lugar de Consultado em e Resposta da Fonte, e `rotuloSha` para a impressão digital.
- `pdf._selo` recebe o `estado` canônico. Para um rótulo específico, passe também `tom` (`restricao`, `ok`, `alerta`, `info` ou `neutro`). `pdf._pilula` identifica o papel, sempre sem cor de estado.
- Os cinco TTF e as licenças OFL estão em `public/binary_files/fonts/`. As origens são
  [Archivo](https://github.com/Omnibus-Type/Archivo/tree/master/fonts/ttf) e
  [IBM Plex Mono](https://github.com/google/fonts/tree/main/ofl/ibmplexmono).
  O cache do dompdf fica em `storage/fonts/pdf`.

## Comprovante de Consulta

O `ComprovanteArquivador` chama `App\Support\Pdf\Comprovante::gerar` para evidência, Pesquisa Prévia e
participação societária. A view `pdf.comprovante.index` combina identificação e procedência com listas, fichas,
endereços, cobertura por UF, capturas ou motivo da falta de emissão. O arquivo nasce no fechamento da fonte.
Abrir um comprovante arquivado apenas lê o arquivo. Se a composição falhar, o arquivador registra o problema e
devolve `null`. A consulta conserva o desfecho da fonte.

- `ResultadoFonte::de($chave, $bloco)` entrega estado, tom, fato, frase e até quatro métricas sem depender de Blade.
  `FrasesResultado` concentra os textos específicos e o texto padrão por estado. A seleção inicial usa os 20 maiores
  volumes de alvos consultados nos 90 dias encerrados em 22/12/2026, com as CNDs estaduais agrupadas e o cadastro
  contado uma vez por resultado.
- `ListaComprovante` mede todas as colunas antes de distribuir as linhas em partes de até 84 registros.
  A numeração segue entre partes. O limite protege a memória e preserva todas as linhas recebidas.
  Se a resposta informar mais itens que o detalhamento disponível, o comprovante identifica os dois totais.
- `OrigemComprovante` separa o órgão do fornecedor. O PDF comercial omite marca, fotos e identidade do fornecedor.
  Isso inclui veículos e Renajud. O comprovante de cartório omite a identidade do requerente.
- A procedência usa o SHA-256 do PDF original, da página recebida ou, na ausência dos bytes, da resposta
  normalizada identificada como tal. O portal do órgão tem rótulo próprio quando falta a URL consultada.
- Para um PDF de órgão elegível, o original em `comprovante_arquivo` continua disponível à API e aos relatórios.
  A área de consultas prefere `comprovante_consulta_arquivo`, a cópia com a abertura e o anexo, enquanto existir.
  Os dois arquivos ocupam espaço e têm controle de acesso. Uma falha na composição preserva o original.
  Matrícula, inteiro teor e relatório oficial da Pesquisa Prévia mantêm a entrega própria.

O aviso de certidões do monitoramento (`AnexosCertidoes`) junta dois ou mais comprovantes do evento num pacote: a capa
`pdf.comprovante.pacote` (folha em fluxo, topo repetido nas continuações, até 40 documentos em 3 páginas) e os originais
intactos, na ordem da lista. O rodapé da capa conta as páginas deles. Junção que falha ou muda a contagem lança, e o aviso
segue só com os links. Medido em 23/12/2026 com 40 documentos e nomes longos: 43 páginas, 1,9 s de CPU do PHP, 34 MB de pico
(12 MB acima da base); o relógio (13 a 19 s com o teto de CPU) é quase todo a contagem de páginas de cada anexo pelo Poppler.

Testes locais com dados fictícios em `tests/Feature/Pdf/ComprovanteTest.php` e `tests/Feature/Pdf/DocumentoTest.php`; o pacote
em `tests/Feature/Monitoramento/RenovacaoAnexosTest.php`.
O Poppler confere as coordenadas do texto e a numeração de todas as páginas próprias, a URL assinada e os anexos.

## Resultado da Consulta

`App\Support\Pdf\Resultado` monta o PDF do botão "Baixar" do lote (`ConsultaController::baixarLote`), inclusive a
Busca Nacional, a partir de `consulta_resultados`. Não há tela nova nem coluna nova.

- Um documento: página 1 com quem foi consultado, "Resultado por Fonte" agrupado pelo desfecho (uma frase por grupo,
  "Pág. N" em cada fonte), "Pedem Atenção" e a procedência compacta (QR 88, SHA do resultado e quem pediu). Depois, o
  comprovante de cada fonte, refeito do resultado gravado por `Comprovante::paginas` com o contexto de
  `ComprovanteArquivador::contexto`, com o rodapé "Anexo N de M do Resultado Nº ...", e o PDF do órgão intacto logo
  atrás (cartório sai pela cópia sem requerente). O arquivo arquivado nunca é alterado.
- Busca Nacional é um documento só: as fontes de todas as linhas do lote viram um Resultado com o mapa das UFs na
  página 1. A planilha segue em `RelatorioBuscaNacional::planilha`.
- Lote: página 1 com a barra de situação (com restrição, não confirmadas, sem restrição), "Pedem Atenção" pela
  quantidade de restrições e a tabela "Por Fonte"; depois "Lista Completa", a grade documento × fonte por situação e
  ordem alfabética, com as fontes numeradas na legenda. Até 10 documentos, os Resultados de cada um vêm no mesmo PDF.
- `Resultado::plano` decide: mais de 10 documentos (ou mais de 60 partes) sai em ZIP, com `000-lote-{id}.pdf` e um
  Resultado por documento; mais de 16 partes, ou ZIP, vai para a fila. `Resultado::agendar` encadeia um job por fatia
  de até 60 partes, grava em Meus Arquivos (`arquivos/{user}/resultado-lote-*`) e marca
  `consulta_lote.resultado_resumo.relatorio` (`gerando`, `pronto`, `erro`, com a versão dos resultados). O mesmo
  botão entrega o arquivo pronto; enquanto monta, responde 202 com `data-aviso-download`, que o `downloads.js`
  mostra como aviso.
- "Proteger com senha" no lote (`?senha=1`): a senha é o documento da empresa própria (`SenhaPdf::documento`); cada PDF
  sai cifrado, inclusive os do ZIP. O arquivo pronto da fila guarda a versão com ou sem senha (`Resultado::versao`).
- `Documento::render` aceita, por folha, `vista`, `estilos`, `anexos` (juntados logo após a parte), `rodape` e
  `parte` em qualquer folha (a página dela chega em `paginaDe`). A contagem de páginas inclui os anexos do meio.
- Os logos de órgão entram como o JPEG pequeno de `LogoPdf::doArquivo`, e o da OficialData é achatado em fundo branco
  uma vez por processo: o PNG com transparência custava ao dompdf um laço por pixel. O PNG
  (`public/binary_files/logo/oficialdata-pdf.png`, 1120 x 288) é o `oficialdata-horizontal.svg` do design system
  rasterizado a 4x: bloco com a haste do i vazada e o pingo âmbar no 2º i do nome. Trocou o arquivo, o worker precisa
  de `queue:restart` para largar a cópia achatada.

Testes com dados fictícios em `tests/Feature/Pdf/ResultadoTest.php` (8 fontes, lotes de 3, 11 e 200) e o caminho da
fila em `tests/Feature/ConsultaExportTest.php`. O PDF da consulta com a marca da Ficha, entregue pela API
(`reports.consulta-lote`), segue fora do redesenho.

## Ficha da Pessoa e da Empresa

O botão PDF da ficha do Estúdio chama `GET /app/investigacao/estudio/ficha/{id}/pdf` (`EstudioController::fichaPdf`,
mesmo gate da ficha, 10 por minuto). A rota lê o mesmo histórico da tela (`FichaPessoa::paraDocumento` com
`comBlocos`, que devolve a resposta guardada de cada fonte) e o mesmo perfil (`AcervoInvestigativo::perfil`), sem
consultar nada. `App\Support\Pdf\Ficha` monta tudo e as views ficam em `resources/views/pdf/ficha/`.

- Cada parte é uma folha em fluxo: resumo, patrimônio, sócios (só empresa), linha do tempo e fontes. Uma lista
  longa segue na folha seguinte com o topo repetido. A ficha sem nenhuma resposta sai em duas folhas, resumo e
  fontes, com "Nenhuma Fonte Consultada" e o que falta.
- O resumo segue a ordem dos 11 assuntos da ficha do Estúdio. A faixa de conclusão sai por regra dos estados do
  resumo (onde está, o que pesa e o que está limpo), nunca de texto livre.
- Cada linha do resumo e de Pedem Atenção remete à página do comprovante anexado da fonte mais grave do assunto,
  ou à parte da ficha que detalha o assunto. As fontes comerciais viram uma linha só, "Sem Anexo".
- O anexo é o comprovante já arquivado (`comprovante_consulta_arquivo`, senão o original), validado por
  `AnexosPdf::caminho` na conta. Cartório passa por `DocumentoSemRequerente`. Até 30 comprovantes por ficha; o resto
  fica na plataforma, com o aviso de recorte. Listas de contatos, sócios, veículos e empresas param em 60 linhas.

Testes em `tests/Feature/Pdf/FichaTest.php` e o download no `tests/Browser/estudio.mjs`.

## Dossiê do Caso

`App\Services\Investigacao\DossieCaso` lê o caso do Estúdio (motivo em `finalidade_lgpd`, pessoas de
`investigacao_pessoa`, papéis de `pessoa_origens` e `investigacao_relacoes`) e as consultas da conta, sem consultar
origem. `montar()` entrega os dados das folhas, os anexos e os `fatos` que a IA pode citar; `pdf()` usa
`Documento::render('pdf.dossie.index', ...)`; `zip()` grava o PDF, os originais e `manifesto.txt` no formato do
`sha256sum -c`. O pedido roda em `GerarDossieInvestigacaoJob` (fila `default`, `timeout` 540, `tries` 1); a tela é
`/app/investigacao/{id}/dossie`, com o botão do quadro e o link "Dossiê do Caso" no Resumo do Estúdio.

- Folhas fixas: 1 caso, "Respostas do Caso" por família do motivo e "Neste Dossiê"; 2 "Quem Está no Caso" e a rede;
  3 patrimônio, bens do devedor e linha do tempo (só data de fato, com "N Dias Depois da Execução" quando um
  imóvel sai do nome dele depois da ação); 4 a leitura com IA, só quando pedida; a última traz o que o dossiê não
  cobre, a tabela de anexos com o início do SHA-256 e a procedência com QR (`Conferencia` tipo `caso`).
  Depois vêm os comprovantes das consultas (a cópia composta quando existe; cartório passa pelo
  `DocumentoSemRequerente`), e o rodapé conta todas as páginas.
- A única data de saída de bem com fé pública é a cadeia da leitura de matrícula (`matricula_leituras`), quando um
  transmitente é o devedor. Veículo não entra: o CRV é reemitido por outros motivos.
  Quando quem recebeu está no caso, a atenção e a linha dizem o nome e o papel.
- "Pedem Atenção" sai na ordem restrição, alerta, informação. Da leitura de matrícula mais nova de cada imóvel entram o
  ônus vigente (só se o devedor ainda é proprietário) e a transmissão feita por ele depois de penhora,
  indisponibilidade, arresto ou sequestro.
- Bem de que o devedor é ex-proprietário, ou que a matrícula lida mostra ter saído (ele transmitiu e não está mais
  entre os proprietários atuais), não conta como "em Nome Dele", e a tabela de bens muda de título.
  `leitura()` devolve cada bem com `grupo` (`em_nome`, `saiu`, `outros`); o PDF não lista os `outros`.
- A tela do Resumo do Caso lê a mesma leitura por `LeituraDoCaso::resumo()` (perguntas na ordem do motivo, conclusão,
  linha, pedidos na origem e bens) e `linhaInteira()` (todos os fatos). "Bem Livre Achado" só conta imóvel com
  matrícula lida que mostra o devedor como dono e sem ônus, ou veículo de cadastro oficial sem restrição.
  A tela recebe os textos inteiros (o corte por largura é só da folha) e o resumo não afirma além da prova: zero só
  quando a fonte respondeu, e "réu" só com o papel publicado. Nos cards e no PDF, falhas com e sem bloco contam como fontes sem resposta. Quando outra fonte confirma um fato, ele continua visível com a contagem de falhas. O Estúdio a pede por
  `GET estudio/resumo/{id}?leitura=1`, que calcula o "Novo" pelo visto anterior de quem lê antes de gravar o novo;
  o valor da dívida informado na tela (`investigacao_painel.layout.valor_divida`) aparece só nela, não no PDF.
- A capa prioriza as perguntas do motivo. A família rural entra quando há imóvel rural ou quando o motivo menciona o tema. As respostas que excedem seis aparecem na folha de lacunas e anexos.
- Tetos: 12 pessoas lidas, 40 comprovantes anexados (o excesso vira "Recortado" na folha 1, "Fim do Recorte, N de M"
  depois da tabela e uma lacuna), 6 respostas na capa, 3 linhas de atenção, 6 pessoas na tabela (3 com a síntese da IA),
  5 bens, 5 eventos (execução e transferência sempre entram), 4 lacunas e 3 pessoas nomeadas na tabela de anexos
  mais "Demais Comprovantes".
- "Valor Cobrado" do desenho virou "Última Consulta": o PDF não imprime o valor da dívida.
- Leitura com IA (`LeituraAssistida`): desmarcada por padrão. A IA recebe só os `fatos`, com referência de folha ou
  comprovante, e devolve síntese, hipóteses (com "Não Afirma") e passos. Frase com número fora dos fatos cai; o
  dossiê nunca. O pedido para em `revisao`; a revisão confere de novo os números (erro volta para quem revisa) e
  grava quem revisou. "Gerar sem Revisar" imprime "Não Revisada". A IA que falha gera o dossiê sem a folha 4.
- Pior caso medido em 23/12/2026 (3 pessoas, 12 consultas, 10 comprovantes, rede e transferência), com a máquina
  carregada: 14 páginas sem IA e 15 com IA, pico de 17 MB acima da base (38 MB no processo), 4 s de CPU do PHP e 18 s
  de relógio, ZIP de 175 KB. Com 42 comprovantes (teto de 40): 45 páginas, 38 MB, 43 s. Folga grande para os 540 s
  do job.

Testes com dados fictícios e IA falsa (`Http::fake`) em `tests/Feature/Pdf/DossieCasoTest.php` e
`tests/Feature/Investigacao/DossiePedidoTest.php`; fixture em `tests/Fixtures/pdf/dossie.php`.

## Exportação

`App\Support\Pdf\Exportacao::pdf($doc, $linhas, $total, $senha)` monta a lista de trabalho ou de auditoria na view
`pdf.exportacao.index`. Usam o esqueleto a trilha da equipe (`TrilhaExportBuilder::pdf`), o consentimento LGPD
(`PrivacidadeController::exportarPdfTrilha`), os alertas ativos (`DashboardController::alertasExportarPdf`), o acervo por
período e por alvo (`RelatorioAcervo::pdf` e `pdfDoAlvo`) e os processos, individual e em lote
(`ProcessosController::relatorioPdf` e `relatorioLotePdf`). CSV e XLSX seguem nos mesmos fluxos, sem mudança.

- Página 1: quadro do recorte, resumo com o total, o complemento e as barras "Por Tipo" de ícone cinza; faixa âmbar
  "Recortado" quando o total passa de `Exportacao::LIMITE` (1.500); "Pedem Atenção" com até 5 itens, data e hora
  completas; e "Registros", do mais recente ao mais antigo, agrupados por dia.
- A faixa do dia traz a data por extenso e a contagem, e repete com ", Continuação" na página seguinte. As linhas
  mostram só a hora. Colunas na ordem Hora, Pessoa, O Que Aconteceu (ação em negrito e descrição), Valor em R$, Origem;
  cada documento escolhe as suas. Âmbar só na linha barrada.
- Identificador (e-mail, CPF, CNPJ, número CNJ, IPv4) nunca quebra. Origem com mais de 15 caracteres, como o IPv6,
  e descrição com mais de duas linhas descem para linhas de detalhe na largura toda.
- Última página: faixa "Fim do Recorte" com o que ficou de fora e onde está, nota das colunas que ficam só na planilha,
  seções de apoio do documento (situação vigente na LGPD, valores, onde tramita e partes no processo, cobertura e
  respostas da busca no lote) e a procedência com "Registros Neste PDF 1.500 de 8.214", o SHA-256 das linhas
  impressas e o QR.
- Zero registros também gera o PDF, com "Nenhum Registro no Período" (ou o texto que o documento passar).
- `acaoLiteral` preserva o texto de terceiro (movimentação do tribunal) sem Maiúscula em Cada Palavra.
- `senha` protege o PDF (alertas e lote com `?senha=1`): a parte única sai cifrada pelo dompdf; o documento juntado,
  pelo `qpdf` (AES-256) depois do `pdfunite`, que não preserva a cifra. Quem recebe abre e imprime; a senha de dono é
  aleatória e descartada. O `qpdf` está nas imagens do app e do teste desde 23/12/2026.

Para caber nos 60 s da requisição, a folha em fluxo aceita `trechos`: cada trecho é um DOM próprio, renderizado pelo
mesmo dompdf na mesma tela, com a contagem de páginas contínua. Só um trecho fica na memória por vez. A tabela usa
`table-layout: fixed`, com larguras em porcentagem na primeira linha, e cada linha leva as células já prontas.

| Medição (dados fictícios, contêiner de teste) | Páginas | CPU | Pico de memória |
|---|---|---|---|
| 1.500 linhas num DOM só, antes da otimização | 131 | 176,6 s | 308 MB |
| 200 linhas | 18 | 7,1 a 8,4 s | 64 MB |
| 8.214 registros, 1.500 impressos, trechos de 250 | 106 | 51,9 s | 82 MB |

Testes em `tests/Feature/Pdf/ExportacaoTest.php`, com a régua do rodapé conferida pelo Poppler em todas as páginas.

## Peça Jurídica

`App\Support\Pdf\Calculo` monta a memória de cálculo (`pdf.calculo.memoria`) e o custo do processo
(`pdf.calculo.custo`) pela porta `Documento::render`. O motor de cálculo não muda: a classe só lê a saída de
`MotorAtualizacaoJudicial` e `MotorCustoProcesso`.

- **P1 = modelo Simples inteiro**, numa folha: processo e partes, total com a frase e a soma, ressalvas, critérios
  do Art. 798 (execução) ou do Art. 524 (cumprimento), demonstrativo e procedência. Quando não cabe, sai a soma do
  quadro do total e depois os critérios descem para a continuação; por último, os avisos do motor descem para a
  seção Ressalvas da continuação (o recorte e o índice atrasado ficam na P1). Quem decide é a própria folha: cada
  variante é impressa sozinha e a que não estoura vence. Mais de 8 lançamentos viram resumo por tipo, com a lista
  completa depois, em blocos com "A Transportar para a Pág. N" e "Transportado da Pág. N-1", e as colunas com a
  mesma largura em todas as páginas da lista.
- **Espécie** pela classe do processo vinculado (execução; cumprimento de sentença também pelo fluxo do assistente);
  sem processo, "Atualização de Valor". Três partes ou mais viram tabela abaixo da caixa; acima de 6, a lista
  inteira vai para a continuação. Se a P1 não couber de jeito nenhum, a tabela desce inteira e a P1 diz a página.
- **Completo:** linha dos índices (só com mais de uma regra ou índice ainda não publicado, com o mês sem índice em
  âmbar), datas do processo no cumprimento (com o andamento lido do processo), a conta de cada lançamento, a regra de
  cada coluna, a fonte de cada índice e a base legal.
- **Bens à penhora:** quando o executado tem caso no Estúdio com bem levantado, entra a página de bens e as
  certidões de matrícula vão anexadas sem o requerente (`DocumentoSemRequerente`). Veículo vem de base comercial,
  sem certidão. A tela oferece a caixa "Incluir Bens à Penhora no PDF", marcada, só quando há dado.
- **Marca:** o nome da Minha Empresa com a OAB de quem calculou; sem logo enviada, o nome vai no lugar da logo.
- **Procedência compacta** (`compacta => true` no `_procedencia`): quem calculou e a versão numa linha, sem rótulo,
  e o QR de 88 px ao lado do endereço completo. É o que deixa o modelo Simples caber na P1.
- **Nº e versão:** cálculo salvo tem Nº estável (`hashDocumento('calculo'|'custo', user_id, id)`) e a coluna
  `versao` sobe quando a conta de um cálculo já concluído muda, uma vez por sessão de edição (10 min sem salvar).
  Título, partes e observações não mudam a versão. Cálculo não salvo leva Nº pelo conteúdo e não mostra versão.
- **Custo:** caixa com pílula "Estimativa, Não É Cobrança", total com o líquido do reembolso, barras por categoria,
  colunas por mês até 24 meses, por trimestre até 60 e por ano acima, premissas e a conta de cada linha. Se a P1
  enche, as premissas descem para a página 2, e depois o gráfico.
- **Recorte:** acima de 150 lançamentos ou linhas de custo, a P1 declara "Recortado" e a lista termina em
  "Fim do Recorte, 150 de N". No Completo, a conta aberta de cada lançamento vai até o 60º (a mesma ressalva diz
  isso). Os totais contam tudo. Sem o corte das contas, 300 lançamentos no Completo passavam de 128 MiB e 45 s de CPU.

Testes com dados fictícios em `tests/Feature/Pdf/CalculoTest.php` (saídas do motor em `tests/Fixtures/pdf/calculo.php`).

## O que ficou em `reports/`

Conferido em 23/12/2026 com busca de chamadores em `app/`, `resources/`, `routes/`, `config/` e `tests/`. Nada aqui é morto:
cada linha tem quem chama e o motivo de não ter ido para a base nova.

| Views | Quem chama | Por que ficou |
|---|---|---|
| `reports/relatorio/*` e `relatorio/layout` (com `ParecerPdf`, `MarcaPdf`, `Laudo*`) | `MontarRelatorio*`, `LaudoPessoaPdf`, `RelatoriosRerenderizarCommand`, API de relatórios | PDFs da Ficha do Imóvel (imóvel, escritura, vigia, pessoa, laudos) e o R1, Bens e Inquilino do mesmo motor. A vez da Ficha vem depois |
| `reports/matricula/*` | `MatriculaLeituraController` (leitura avulsa) e `relatorio/imovel` (R2) | Leitura da matrícula, compartilhada com o laudo da Ficha |
| `reports/consulta-lote` e `consulta-lote/*` | `ConsultaReportService::gerarPdf`, só por `DocumentosPessoaApi` | PDF da consulta de pessoa entregue pela API, com a marca da Ficha ou a da OficialData para o parceiro. Fora do redesenho |
| `reports/layout` e `partials/_header`, `_footer`, `_fecho`, `_marca-dagua`, `_capa-parecer` (capa escura), `_marca-cabecalho`, `_marca-cliente-fecho`, `_conferido-pela`, `_procedencia`, `_sintese`, `_kpi-strip` | As views acima e o material comercial | Base de quem ficou. A capa escura só existe na consulta da API sem a marca da Ficha e no material comercial |
| `reports/proposta-comercial*`, `catalogo-fontes-integracao`, `catalogo-comercial*` (Chrome) e `consulta-cnpj-publica`, mais `api_docs/guia-apis-pdf` e `api_docs/precos-pdf` | `PropostaComercialPdf`, `CatalogoFontesPdf`, `catalogo:pdf`, `GuiaApisPdf`, `DocsController`, `ConsultaCnpjPublicaController` | Material comercial: só topo e fecho iriam para a base nova, o miolo fica. Adiado, ver abaixo |

**Por que a troca do material comercial ficou para depois.** São três motores: o catálogo de consultas sai pelo Chrome do
contêiner de RPA, a tabela de preços da API é uma página dompdf solta em DejaVu, e o guia, a proposta, o catálogo de fontes e
a consulta CNPJ pública estendem `reports.layout` com a capa escura e o sumário medido em duas passadas sobre o objeto do
dompdf. O topo e o rodapé novos vêm com `Pdf\Documento` (Archivo, folhas estritas, devolve bytes), e o miolo dessas peças
depende do CSS e da Inter do layout antigo. Trocar só as pontas exige um terceiro layout híbrido ou reescrever o miolo, e
nenhuma das duas cabe numa limpeza sem conferência visual. O `reports.layout` fica de qualquer jeito, pela consulta da API.

## Log de progresso

- 24/12/2026 | Logo do PDF refeita a partir do SVG oficial: a anterior saiu sem a haste vazada do i no bloco e sem o pingo âmbar no nome.
- 23/12/2026 | Senha de volta no PDF do lote, agora cifrada pelo `qpdf` depois da junção (AES-256), inclusive nos PDFs do ZIP.
- 23/12/2026 | Limpeza final (PR 8): apagados `reports/partials/_badge` e `_lista-orgaos` (sem chamador; o guia usa `api_docs.partials.guia._orgao-linha`), `PdfReport::protegerComSenha`, `SenhaPdf::aplicar`, o parâmetro de orientação do `PdfReport::render`, `ReportTheme::logoBase64` e `NAO_ENCONTRADA`, e o CSS sem uso do `reports.layout`. A capa do pacote de certidões saiu de `reports/` para `pdf.comprovante.pacote`.
- 23/12/2026 | Peça Jurídica migrada para `pdf.calculo` (memória de cálculo e custo do processo), com versão do cálculo salvo e bens à penhora.
- 23/12/2026 | Resultado da consulta e do lote em `pdf.resultado`, com comprovantes anexados, ZIP acima de 10 documentos e fila. Apagados `reports.busca-nacional`, as partes mortas de `reports.consulta-lote` e o PDF antigo da Busca Nacional.
- 23/12/2026 | Exportação migrada para `pdf.exportacao`: trilha, consentimento LGPD, alertas sem texto fiscal, acervo e processos. Removidos `reports/trilha-atividade`, `lgpd-trilha-consentimento`, `alertas`, `acervo/*` e `processo/*`.
- 23/12/2026 | Dossiê do Caso em `pdf.dossie` com tela própria, revisão da leitura com IA e ZIP com manifesto. Apagados o dossiê antigo (relatório, apresentação em paisagem, DOCX) e o Dossiê Judicial do admin.
- 23/12/2026 | Ficha da Pessoa e da Empresa em PDF gerado no servidor, com os comprovantes anexados. Sai o `window.print()` da ficha do Estúdio e o CSS de impressão dela.

- 22/12/2026 | Comprovante migrado para `pdf.comprovante` com lista em partes, resultado por fonte, anexo e URL completa no papel.

- 22/12/2026 | Base A4 e QR em pontos cobertos por `tests/Feature/Pdf`. Retirados os PDFs de cadastro e o detalhamento de score da consulta. Os demais tipos continuam nos respectivos fluxos até a migração.
