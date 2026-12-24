---
status: em-andamento
atualizado: 2026-12-23
owner: OficialData
tags: [api, integracao, catalogo, produto, indice]
---

# API pública — vender as consultas por integração

- [x] 13/12/2026 — Prazos do Registro de Imóveis no contrato de cada endpoint, no OpenAPI e nos guias. A Prévia e a Visualização podem concluir no fim de semana. Qualificada com ocorrência, certidões e atos de registro seguem o prazo útil da serventia. A documentação da Prévia explica como interpretar `200`, `provisorio` e `cobertura`. [Contrato do ONR](../../provedores/onr/README.md#prazos-de-retorno-e-expediente--13122026).

- [x] 08/12/2026: **Taxa de cartório em três linhas por tipo** (Felipe): as 22 APIs do ONR têm três escadas; guia em PDF, `/precos-por-volume`, guia web e tabela de preços em PDF mostram Pesquisas e visualização (29,90/14,90/4,90), Certidões (39,90/19,90/7,90) e Cadeia dominial e protocolo (59,90/29,90/11,90), cada linha com as APIs que segue. Fonte única `PrecosCartorioApi::linhasPorTipo()` pela família que cobra (`PrecoPrevistoOnr::familiaDe`); família com preço diferente das irmãs vira linha própria. Nenhum preço mudou.
- [x] 07/12/2026: **Desconto por volume no mês, no lugar do plano Integrador** (Felipe). Sem mensalidade: cada pedido cai numa faixa (Padrão, Volume, Atacado) pela posição dele no mês da conta inteira, marginal (só o que passa de cada divisa fica mais barato), mês civil de São Paulo. Dois contadores no ledger `franquia_consumos` (eixos `volume_cartorio` e `volume_api`, fora de `EixoFranquia::TODOS`, estornados junto com a cobrança): **cartório** (tela e API somadas, todos os produtos do ONR pela família da taxa) 1 a 10 / 11 a 50 / 51+ = prévia e matrícula 29,90/14,90/4,90, inteiro teor 39,90/19,90/7,90, cadeia 59,90/29,90/11,90; **demais APIs** (só canal API) 1 a 500 / 501 a 2.000 / 2.001+ = consultas de R$ 0,33 (0,33/0,25/0,19) e de R$ 0,66 (0,66/0,52/0,39), divisas iguais às da InfoSimples. A posição congela no alvo (`_posicao_volume`) e o preço com ela; degrau da escada e investigativo pagam a menor; taxa por conta, acordo e a assinatura Integrador existente seguem acima. Fora das faixas: leitura por IA (2,90), busca nacional (3,90), protestos e o que a cota cobre. Orçamento devolve `volume_mensal` e o motivo `faixa_volume`. Integrador inativo no catálogo (fora da vitrine, da home, do checkout, da Clara e do trial de admin; a assinatura da conta 140 renova igual até a fase 2). Documentação: página `/precos-por-volume` no host da API (o site já tem `/precos`), bloco "Preço por volume no mês" em cada endpoint (logado, com a faixa da conta), índice, guia web, Guia das APIs em PDF e tabela em PDF. Config: `planos.onr.faixas_volume`, `api.faixas_volume`. Código: `App\Services\Consultas\VolumeMensal`, `PrecoOnr::condicao`, `FaixaPrecoApi::de`, `ExecutarLoteAvulsoService::aplicarVolume`, `PrecoVitrineApi`. Testes: `VolumeMensalTest`, `FaixaVolumeCartorioTest`, `FaixaVolumeApiTest`, `VolumeNoLoteTest`, `DocsVolumeEndpointTest`, `DocsPrecosPaginaTest`. Deploy: `UPDATE subscription_plans SET is_active = false WHERE codigo = 'integrador';`. Fase 2 (apagar o código do Integrador) espera a decisão sobre a conta 140.
- [x] 08/12/2026: `situacao-fiscal-imovel` ganha São Paulo (`sp:sao-paulo`, SQL): pelo robô da certidão anônima, diz SE há débito; com débito os totais vêm `null` e `dados.valores_debitos` traz o aviso (os extratos pedem login do dono).
- [x] 07/12/2026: **`situacao-fiscal-imovel` aberta** (pedido do cliente da conta 165): IPTU do ano em aberto e dívida ativa do imóvel pela inscrição, sem fé pública, irmã da `certidao-iptu`. Primeira cidade: Itapecerica da Serra (Prescon, HTTP, R$ 0). [Prescon](../../provedores/prefeituras/prescon.md). Testes: `EspecificacaoSituacaoFiscalImovelTest`, `CatalogoApisPropriasTest`.
- [x] 07/12/2026: **Teto de consultas em andamento deixa de recusar** (Felipe, depois de o Marvin, conta 79, levar três `429` numa rajada de pesquisas prévias): acima de `api.em_voo.por_conta` (5) ou `global` (15) a consulta é aceita e cobrada e o lote espera a vez da conta (`resultado_resumo.api_espera`, `App\Services\Api\VagaApiConta`). O job de quem espera volta ao fim da fila (`release` de 15 s, `retryUntil` pela janela) até a conta ter vez, na ordem de chegada; os outros clientes seguem passando na frente. O `expirar-travados` dá janela maior a quem esperou (`DesfechoLoteResolver::janelaEsperaApi`). O guia público troca o `429` por "aceita e espera a vez". Testes: `IsolamentoCargaApiTest`, `CndEstadualApiTest` (24 pedidos em ondas, a 6ª de cada onda espera e entrega).
- [x] 08/12/2026: **pesquisa qualificada na API** (Felipe): `POST /v1/orcamento/pesquisa-qualificada` (`cpf_cnpj`, `imovel_uf`, `imovel_municipio`, `cartorios` com os números dos RIs da cidade, até 30) abre a cotação dos cartórios no robô (R$ 0, `canal = api`, escopo separado da tela); `POST /v1/consultas/pesquisa-qualificada` com `pedido` + `versao` confirma pela regra da tela (débito único, lote `api`); `GET /v1/consultas/pesquisa-qualificada/{pedido}` mostra cotação (emolumento por cartório, taxa, total), envio e, depois do protocolo, a `situacao` lida pelo robô a cada 3 h (`processando`, `com_respostas`, `nao_enviado`; fim em `respondida` com `disponivel` ou `sem_ocorrencias`). Com `disponivel`, a equipe envia as respostas dos cartórios (ainda lidas à mão). Sem webhook. Testes: `PesquisaQualificadaApiTest`.
- [x] 07/12/2026: **e-Protocolo na API** (Felipe): o título em PDF sobe em `POST /v1/anexos` (que passa a aceitar o escopo de qualquer API aberta que recebe documento: usucapião ou e-Protocolo; o escopo é conferido no controller); `POST /v1/orcamento/protocolo-eletronico` (cartório, serviço, tipo do título, data, livro e folhas, partes, tabelionato na escritura e `titulo`) abre a cotação da prenotação no robô (R$ 0, `canal = api`); `POST /v1/consultas/protocolo-eletronico` com `pedido` + `versao` confirma pela regra da tela (débito único, lote `api`); `GET /v1/consultas/protocolo-eletronico/{pedido}` mostra cotação, envio e, depois do protocolo, a `situacao` lida pelo robô a cada 3 h (`andamento`, `exigencia`, `pagamento`, `devolvido`; fim em `registrado` ou `cancelado`). Exigência e custas do registro ficam fora da API. Sem webhook. Testes: `EProtocoloApiTest`.
- [x] 07/12/2026: **`avcb-imovel-sp` aberta** (pedido do cliente da conta 165): AVCB/CLCB do Corpo de Bombeiros de SP pelo endereço digitado do imóvel (`imovel_logradouro`, `imovel_numero`, `imovel_cidade`), PF e PJ, caminho próprio `bombeiros_sp`. Prova pelo driver em produção: Alfredo Pujol 930 vigente (R$ 0,01) e rua inexistente com estorno. Formato do endereço conferido antes de cobrar (`FonteRecusaDefinitiva`). [Bombeiros SP](../../provedores/bombeiros-sp/smokes.md). Teste: `EspecificacaoAvcbImovelTest`, `CatalogoApisPropriasTest`.
- [x] 06/12/2026: **Monitor Registral na API** (Felipe): `POST /v1/orcamento/monitor-registral` (`imovel_uf` entre as 15 do formulário do ONR, `imovel_municipio`, `imovel_cartorio`, `imovel_matricula`) abre a cotação no robô (R$ 0, `canal = api`); `GET /v1/consultas/monitor-registral/{pedido}` mostra `cotando`, `cotada` (emolumento, taxa, total, período, `versao`, `vence_em` em 60 min), `vencida`, `falhou`, `enviando`, `monitorando` e `encerrado` (`motivo`: `ocorrencia`, `prazo`, `cancelado`); `POST /v1/consultas/monitor-registral` com `pedido` + `versao` confirma pela regra da tela (débito único, lote de origem `api`, preço do canal API). Pedido da tela não aparece na API. Sem webhook. Abre com a tela. Testes: `MonitorRegistralApiTest`.
- [x] 05/12/2026 — **Pesquisa Prévia Nacional na API** (Felipe): `POST /v1/orcamento/pesquisa-previa-nacional` (taxa uma vez, valor de cada estado, total e `versao`, R$ 0), `POST /v1/consultas/pesquisa-previa-nacional` (`cpf_cnpj`, `nome` para CPF, `ufs` opcional, `versao`; débito único pela regra da tela, preço do canal API, um lote da prévia por estado) e `GET /v1/consultas/pesquisa-previa-nacional/{pedido}` (situação e protocolo de cada estado; o resultado sai pelo GET comum da prévia). Abre com a tela. Sem webhook. Contrato em `docs/provedores/onr/f4-f5-multi-uf-e-qualificada.md`. Testes: `PesquisaNacionalApiTest`.
- [x] 05/12/2026 — **Certidão para usucapião na API** (Felipe): a 14ª certidão por tipo, com os documentos do cliente. `POST /v1/anexos` (multipart, campo `arquivo`, PDF ou JPG até 20 MB, escopo da usucapião, R$ 0) guarda pelo mesmo `AnexosOnr` da tela, na pasta da conta, e devolve `anexo`; a cotação leva `campos.anexos` = `{caixa: anexo}` (dez caixas da tela, pelo menos uma) e o resto do fluxo é o das outras treze. Código de outra conta, caixa inventada ou anexos vazios dão `422` sem abrir cotação. `EspecificacaoOnrCertidaoEmBreve` saiu (não sobrou certidão em breve). Testes: `CertidaoUsucapiaoApiTest`.
- [x] 05/12/2026 — **13 certidões do registro de imóveis na API** (Felipe): ônus, vintenária, transcrição, documento arquivado, propriedade, pacto antenupcial, convenção de condomínio, garantias e outros registros do Livro 3, agronegócio, quesitos, negativa de penhor e situação jurídica (`EspecificacaoCertidaoRiTipo`, mesmos slugs das páginas em breve). Dois passos: `POST /v1/orcamento/{slug}` abre a cotação no robô (R$ 0), `GET /v1/orcamento/cotacoes/{id}` traz emolumento, taxa, total, `versao` e `vence_em` (60 min), `POST /v1/consultas/{slug}` com `cotacao` + `versao` confirma pela regra da tela (débito único, protocolo = lote `api`, webhook na entrega). Preço do canal API (taxa do plano + emolumento + `custo_api_repasse_cartorio`); a cotação nasce `canal = api` e a da tela nunca é adotada. `cpf_cnpj` opcional = consulente; `imovel_finalidade` = declaração ao cartório. Abre com a tela (família aberta a todos e fora de `fechadas`). Usucapião segue em breve (pede documentos). Acompanhamento: `ENVIANDO` responde `202`. Testes: `CertidoesRiTipoApiTest`.
- [x] 02/12/2026 — **Preço previsto** nos cards das APIs fechadas (Felipe): o índice da documentação e `/app/apis` mostram o par que valeria se a API abrisse hoje, rotulado "Preço previsto", em vez de "Preço a definir". Ver [Preço previsto](#preço-previsto-nas-apis-fechadas--02122026).
- [x] 02/12/2026 — O Compose sobe duas réplicas de `worker-api`. Uma consulta longa pode ocupar uma enquanto a outra atende o próximo pedido.

- [x] 01/12/2026 — Exemplo em Python no ciclo de consulta de `/docs` acompanha o protocolo do eproc TJSP até a lista de processos.

- [x] 01/12/2026 — Guia das APIs com documentação e contato clicáveis e perguntas sobre a primeira consulta na última página.

- [x] 30/11/2026: **Guia das APIs:** a linha "Registro de imóveis" da tabela de preços dizia "desde R$ 0,33", o preço da certidão de IPTU, que fica na mesma área do guia. Agora o "desde" e a contagem são só do que paga emolumento (R$ 29,90 avulso, R$ 2,90 Integrador, 4 APIs, em 30/11).
- [x] 30/11/2026: **Destaque da documentação** (Felipe): só o registro de imóveis (as 4 abertas e as 19 em desenvolvimento), **um** card de IPTU (`certidao-iptu`) e a busca processual nacional (que segue em desenvolvimento). Vale só para `/docs` e `/documentacao` (`CategoriaApi::secoes(..., vitrine: true)`); os endpoints de IPTU por cidade foram para "Cadastro e certidões fiscais" nessas páginas e continuam na área do imóvel no guia em PDF.
- [x] 28/11/2026 (noite): **Proposta comercial OficialData, o PDF canônico de venda** (Felipe): Parte 1 com os planos (do antigo portfólio) e Parte 2 com o Guia das APIs inteiro, sumário numerado em duas passadas. `php artisan comercial:proposta-pdf [--brasil-salomao]` (`Comercial\PropostaComercialPdf`, `reports.proposta-comercial`); 24 páginas, 27 na edição Brasil Salomão. O corpo do guia virou parcial (`api_docs.partials.guia._corpo`) usada pelas duas casas; o guia sozinho ficou para a cópia sem preço. Saíram o portfólio (`comercial:portfolio-pdf`, view, contracapa e brasões PNG de impressão) e a `PropostaApiPdf`, cujo cálculo de cartório virou `Api\PrecosCartorioApi`. Tela de materiais: "Gerar de novo" com proposta, proposta Brasil Salomão e guia sem preço (`POST /app/marketing/materiais/gerar`). Testes `PropostaComercialPdfTest` (9), `PrecosCartorioApiTest` (3).
- [ ] 28/11/2026: **Certidão de IPTU do imóvel: `certidao-iptu` (geral, cidade em `imovel_prefeitura`) e um endpoint por cidade aberta no mapa `consultas.cnd_imovel_municipal.municipios` (`certidao-iptu-{cidade}`, cidade fixada na rota; cidade fechada não ganha endpoint).** Faixa própria (provider `prefeitura_imovel` em `api.provedores_proprios`) + taxa do PDF oficial. Nascem fechados: cada cidade abre com `ativo` no mapa e a chave em `api.cnd_imovel_cidades_provadas`, depois de uma emissão pelo caminho do endpoint registrada em [smokes das prefeituras](../../provedores/prefeituras/smokes.md). Teste `CertidaoIptuApiTest` (6). **29/11/2026: abertas `certidao-iptu`, `certidao-iptu-belo-horizonte`, `certidao-iptu-vila-velha` e `certidao-iptu-sao-paulo`**; **30/11/2026: mais 20 do Betha** (`certidao-iptu-divinopolis`, `-ibirite`, `-atibaia`, `-varginha`, `-resende`, `-araras`, `-barbacena`, `-itauna`, `-alfenas`, `-formiga`, `-batatais`, `-lagoa-da-prata`, `-socorro`, `-santa-fe-do-sul`, `-jardinopolis`, `-serrana`, `-cachoeiras-de-macacu`; essas três pedem o código do imóvel; mais `-claudio`, `-pinheiral` e `-santa-rosa-de-viterbo`) e `certidao-iptu-rio-de-janeiro`; do Conam, `certidao-iptu-ferraz-de-vasconcelos`, `-poa`, `-caieiras`, `-itapeva`, `-porto-ferreira`, `-santa-rita-do-passa-quatro`, `-igaracu-do-tiete` e `-barra-bonita`; `certidao-iptu-niteroi` (e-Cidade) e `certidao-iptu-araruama` e `certidao-iptu-montes-claros` (Cetil) (provas no ledger).
- [x] 28/11/2026: **Guia das APIs vira o PDF ÚNICO da API** (Felipe): substituiu o guia de cartório (`api:guia-cartorio-pdf`) e a proposta em PDF (`api:proposta-pdf`), que saíram com as views. `php artisan api:guia-pdf [--sem-precos]` ou o botão "Atualizar o Guia das APIs" em `/app/marketing/materiais` (com ou sem preço). Desenho novo: página de abertura com o mosaico das logos oficiais dos 52 órgãos e tribunais, catálogo por área e por ÓRGÃO (logo, sigla, lugar, consultas em duas colunas), preço comum dito uma vez por área e só a exceção na linha, prefixo repetido ("Processos judiciais:") tirado; 15 páginas com preço, 14 sem. `GuiaApisPdf` absorveu os dados de cartório; `PropostaApiPdf` ficou só como fonte de dados (portfólio e comparativo). Logos: `LogoPdf::doArquivo`, versão de PDF para toda marca. Auditoria das logos no [design system](../design-system/README.md#miniaturas-de-logos-de-órgão--16112026). Testes `GuiaApisPdfTest` (11), `LogosFontesTest` (3).
- [x] 27/11/2026: **Guia das APIs OficialData** em PDF (Felipe): todas as APIs abertas por família, com o par avulso × Integrador de cada uma, faixas de preço, capítulo de registro de imóveis (cadeia + cobertura por UF), como integrar, quando cobra e FAQ. Só com preço. `php artisan api:guia-pdf` (`GuiaApisPdf`, `api_docs/guia-apis-pdf`), listado em `/app/marketing/materiais`. Lista e preços de `App\Support\Api\CatalogoGuiaApis` (specs abertas + `PrecoVitrineApi`; CND unificada "desde" por UF). "Beta" (119 de 140) explicado uma vez, sem marca por linha. Parciais compartilhadas com o guia de cartório em `api_docs/partials/guia`. **Proposta da API**: a lista "em desenvolvimento" de 31/10 (já aberta) virou "Outras consultas por API" (famílias, total e preço desde); mesmo cabeçalho/rodapé dos guias, sem execução, "Indisponível" no lugar de "Sob orçamento" e sem a data de medição. Testes `GuiaApisPdfTest` (5) e `PropostaApiPdfTest` atualizado (as 3 falhas antigas do avulso = tela corrigidas).
- [x] 25/11/2026 (noite): **guia de cartório, 2ª versão** (Felipe): sem citar a execução (segue somada ao total estimado e ao orçamento), página de preço separa o que é FIXO (taxa, Integrador, leitura) do que VARIA (emolumento, por cartório e estado), tabela por estado rotulada como estimativa, exemplo resolvido removido. Desenho: cadeia com numerais sobre trilho contínuo (verde = fé pública), serviços sem faixas escuras, "Como contratar" na página de preço e faixa de contato no fim. 8 páginas com preço, 7 sem. `GuiaCartorioApiPdfTest` 6/6.
- [x] 25/11/2026: **taxa de cartório da tela e do avulso da API: 30/30/40 → 29,90/29,90/39,90** (Felipe), um lugar só, `planos.onr.taxas`. O card do Integrador passa a anunciar −86% (menor desconto, matrícula 3,90 contra 29,90; Felipe aceitou em vez de baixar para 3,80). Planos investigativos descontam sobre a base nova (15%: 25,42/25,42/33,92), com o piso de `api.onr_taxas`. Pedido já aceito mantém o preço congelado.
- [x] 25/11/2026: **Guia das APIs de Registro de Imóveis** em PDF, pedido da Prognum (conta 123) para ler e repassar a clientes: `php artisan api:guia-cartorio-pdf` (`GuiaCartorioApiPdf` + `api_docs/guia-cartorio-pdf`), com `--sem-precos` para quem revende. Cadeia em 3 passos, um cartão por serviço (prévia, visualização, inteiro teor, cadeia dominial Beta, leitura por IA), composição do preço com exemplo resolvido, cobertura das 27 UFs, integração, limites, quando cobra e FAQ. Nenhum número na view: taxas de `PrecoOnr`/`planos.integradores`, "desde" por UF de `PropostaApiPdf::documentosOnr`, prazos das specs. Inteiro teor em AC/CE/MA/RR sai "Indisponível" (o cartório só informa o valor depois do pedido e o motor não vende sem preço), nunca "sob orçamento". Os dois arquivos aparecem como materiais atuais em `/app/marketing/materiais`. Teste `GuiaCartorioApiPdfTest` (5). Trial Integrador da conta 123 estendido de 26/11 para 03/12/2026 (log admin #150, pedido do Felipe).
- [x] 25/11/2026: **cartório no Gratuito custa na API o mesmo da tela** (30/30/40 + emolumento e execução, Felipe). O avulso exibido em `/docs`, `/guia`, PDF de preços, proposta, vitrine e Clara sai de `PrecoOnr::taxaAvulsaApi`; `api.onr_taxas` (9,90/14,90/19,90) ficou para plano sem degrau e piso da tela. Ver [ONR](../../provedores/onr/README.md).

- [x] 24/11/2026: **`processos-tjsp-segundo-grau` aberta** por CPF/CNPJ e por número, depois da correção do número inexistente na porta do eproc ([TJSP](../../provedores/tjsp/README.md)). INSS 503 e CNPJ da casa vazio (R$ 0); por número, existente e inexistente (captcha autorizado). Spec deixou de dizer que o 2º grau não indexa documento; notas: documento com zero à esquerda, segredo de justiça e eproc só por número.

- [x] 23/11/2026: **pente fino nas fechadas: 3 abertas.** `processos-tjsp-primeiro-grau` (depois de corrigir o Colégio Recursal, que fazia todo vazio do 1º grau sair INDETERMINADO; Petrobras com processo, `1002200-50.2018.8.26.0157`, CNPJ da casa vazio), `processos-tjam-primeiro-grau` (Bradesco `60746948000112` com processo, `0330025-88.2007.8.04.0001`; casa e Petrobras vazios; nota "Base parcial do tribunal": acervo que não migrou para o Projudi) e `areas-contaminadas-sp` (nome "SHELL BRASIL" 6 áreas, "OFICIALDATA" vazio). Tudo R$ 0. Seguem fechadas por medição: `processos-tjsp-segundo-grau` (número inexistente dá `retry` na porta do eproc, 2/2), TJMS cível/falência/inventários e TJSP execução penal ("tente mais tarde" de novo, também no CPF), TJMT eleitoral 1º (homônimos). `cetesb-licenciamento` não abre: origem em 404. `route:cache` só no app (sem `config:cache`, para não publicar config de outras sessões); workers com PID novo; os 3 slugs respondem `401`. Teste: `CatalogoApisPropriasTest` (16).

- [x] 23/11/2026: **Documentação por categoria** (`/docs` e `/documentacao`): uma seção por categoria, com as MESMAS da tela de consultas (`advocacia.grupos`: rótulo, ordem, ícone, cor). `App\Support\Api\CategoriaApi` classifica a spec pela chave como veio e, se não achar, pela base de `CaminhoDiretoResolver::CAMINHOS_DIRETOS` (`busca-processual-nacional` vai para processual; sem grupo cai em "Outras"). Registro de imóveis abre a página na ordem de `api.onr_taxas` e substitui "Destaques"; nas demais, abertas de A a Z e depois as fechadas, com o selo "Em desenvolvimento" (some a seção "Contrato publicado, porta fechada"). Lateral "Categorias" com contagem acima de "Disponibilidade"; os filtros se somam à busca, que também casa a categoria. Abaixo de 1000px vira fileira de chips. Os ícones saíram do partial de consultas para `App\Support\IconeCategoria`, fonte única das duas telas. Testes: `DocsCategoriasTest` (9). Chromium headless 1440/390 × claro/escuro: filtros, vazio e limpar conferidos. Erros de CORS de fonte/script de `oficialdata.com.br` e 15px de rolagem lateral a 390px vêm de antes (slugs `certidao-tjto-execucao-fiscal-primeiro-grau` e `certidao-tjto-tutela-curatela-primeiro-grau`, que não cortam). Sem sessão real nem aparelho físico. Transição ao clicar categoria ou disponibilidade (`public/js/api-documentacao.js`): se o topo da lista saiu de vista, salta sem animação até 480px dele e desliza suave o resto; a altura da lista fica segura até a rolagem acabar (sem isso o navegador jogava a página para o rodapé da lista nova, 10544 → 3648 medido); cards e títulos entram com fade e leve subida em cascata. Busca digitada não anima; movimento reduzido troca na hora (`instant`, porque a doc tem `html { scroll-behavior: smooth }`). Teste: `node tests/Frontend/api-documentacao-transicao.test.mjs`.

- [x] 24/11/2026 (madrugada): **`certidao-tjms-civel` aberta: 60 certidões na tabela, 139 APIs abertas no total** (decisão do Felipe; pedidos 156 e 157, PJ e PF). Teto de 50 pedidos por dia ao portal eproc do TJMS (`602` sem lote e sem débito ao atingir) e nota "O PDF traz o solicitante" nas três do TJMS. 🔴 **Achado no mesmo teste: as linhas cuja chave é a do caminho próprio (`certidao_tjsp_civel_direta`, `certidao_trf6_civel_direta`, `certidao_tjms_direta`... 10 abertas) voltavam `602` "indisponível no momento" em toda chamada**, porque a matriz só aceitava chave com card (`chavesDisponiveis()`). Nenhum lote de API com elas até então. `AplicabilidadeMatriz::caminhoProprioAVenda` aceita a direta quando a chave comercial está à venda e a direta está pronta, sem pausa e sem manutenção; a tela não muda. Teste `CaminhoProprioNaMatrizTest`; o teste antigo só conferia o `401`.
- [x] 24/11/2026: **3 certidões abertas: 59 na tabela, 137 APIs abertas no total.** `certidao-tjsp-civel` (pedido #142), `certidao-tjms-falencia` e `certidao-tjms-inventarios` (pedidos 158-161, PJ e PF). As duas do TJMS dependem da sessão gov.br da casa: a linha leva `sessao_liberada => true` (decisão expressa por linha) e a fonte recusa na porta, `602` sem lote e sem débito, com a sessão caída (`FonteVendaBloqueada`). Testes: `CatalogoCertidoesPorTabelaTest`, `CertidaoTjmsSessaoApiTest`.

- [x] 22/11/2026 (noite): **APIs de certidão por tribunal: 55 abertas, 130 APIs abertas no total.** Família `certidao` em `config('api_tribunais.certidoes')` (74 linhas, uma por certidão de caminho nosso; fora InfoSimples, TJMG com classes próprias e eproc TJSP/TJSC por login gov.br). Uma classe só, `EspecificacaoCertidaoTribunalPorLinha`, monta a doc do que a tela já vende: descrição e especificidades de `advocacia.catalogo_fontes`, dados de PF de `requisitos_pf`/`requisitos_pf_alternativos` (publicados como parâmetros, obrigatórios para CPF) e município/endereço de `dados_receita.fontes` (CNPJ completa pela Receita); avisos de 2 etapas e de entrega por e-mail; `nada_consta` e `mensagem` anuláveis (TRF3/TRF6/TJES não os devolvem). Chave do caminho nosso (`_direta`), senão a faixa seria a de revenda; 7 provedores entraram em `api.provedores_proprios`. Prova com PDF emitido no CNPJ da casa e conferido: TJDFT 4, TJBA 5, TJGO 2 (PJ), TJES 3, TRF3 2, TRF6 2, TJSP criminal e falências (etapa 2 em minutos), CJF cível e criminal (e-mail em minutos) (22/11) e TJAL 3, TJMS criminal e crime militar (pedidos reais de 21/11). Só PF, no CPF do dono (22/11): TRF3 e TRF6 eleitoral, TJMT cível, criminal, cível 2º, criminal 2º e eleitoral 2º, TJGO cível e criminal 1º e 2º. A prova achou defeito no TJGO: `CertidaoTjgoConsulta::nascimento()` só aceitava dd/mm/aaaa e a API publica ISO, então as 4 PF recusavam todo pedido da API; agora converte (teste em `TjgoCertidoesTest`). TJSP inventários (#147) e CJF eleitoral (#148) chegaram em 23/11, negativos, e abriram. Em espera: TJSP cível (etapa 2 "em processamento"). TJRS folha corrida, criminal e inelegibilidade criminal abriram em 23/11 no CPF do dono; inelegibilidade cível foi recusada pelo tribunal. TJMT eleitoral 1º: `retry` na verificação de homônimos. TJBA só PF: a linha ganhou `parametros_pf` (`municipio`, impresso como endereço, que a doc não publicava) e as 4 abriram em 23/11 no CPF do dono. Investigação das fechadas (23/11): TJTO passou a exigir login gov.br no emissor (9 linhas com `sessao => govbr`); TJMS retirou do SAJ os modelos cível, falências e inventários (91, 93, 95) e o TJSP o de execução penal (94), e essas 4 fontes falham também na tela; TJMT eleitoral 1º esbarra num erro do servidor do TJMT; TJRS recusa pelo nome genérico da casa, e as 7 abriram pelo CPF do dono com endereço; TJRJ é por comarca e atende qualquer alvo que informe `municipio` + `uf` de uma comarca fluminense (aviso e parâmetro `uf` publicados; criminal aberta pelo pedido #149, cível, falência e fazendária em etapa 2, #150-152). Fechadas com motivo na linha: TJRS 7 (recusa a razão social da casa), TJTO 7 (formulário não servido), TJRJ 4 (só sede no RJ), TJMS cível/falência/inventários e TJSP execução penal (origem "tente mais tarde"), Testes: `CatalogoCertidoesPorTabelaTest` (18).

- [x] 22/11/2026 (noite): **reprova das 8 linhas fechadas: 3 abrem, 75 APIs abertas.** TJAM e-SAJ 2º (Petrobras 1, 8.04), TJAP PJe 2º (vazio limpo na 3ª tentativa) e TJPR eproc 2º (Estado do PR 85, 8.16) passam com processo e sem. Seguem fechadas: TJTO 1º/2º pela regra da sessão (`'sessao' => 'govbr'`: o transporte só roda com o atendente logado no gov.br, Chrome `:96`), TJMS eproc 2º (a busca por CNPJ não acha o Banco C6, agravado num processo do próprio grau e com 160 no 1º: venderia falso "nada consta") e TJBA PJe 1º/2º (sem resposta em 10 min). Gasto ~R$ 0,10 de captcha. Ledgers: [TJMS](../../provedores/tjms/eproc-smokes.md), [TJPR](../../provedores/tjpr/eproc-smokes.md).

- [x] 22/11/2026: **APIs de processos por tribunal: 39 abertas por linha de tabela, 72 APIs abertas no total** (eram 33 na véspera). Uma API por tribunal e grau, cadastrada como LINHA em `config/api_tribunais.php` (família `esaj`, `eproc`, `pje` ou `avulsa`; `CatalogoApisProprias::FAMILIAS` transforma a linha em spec). Linha nasce fechada e só abre com prova R$ 0 (captcha < R$ 1 no lote, OK do Felipe): CNPJ de empresa grande com processo (Petrobras, Vale, Banco do Brasil ou Caixa; número CNJ do segmento certo, anotado na linha) e o CNPJ da casa vazio. Abertas: eproc TJAC 1º/2º, TJBA 1º, TJMG 2º, TJMS 1º, TJPR 1º, TJRJ 1º/2º, TJSC 1º/2º, TJSE 1º, TRF2 ES/RJ/2º, TRF6 2º; PJe TJDFT, TJPE, TJMA e TJRN nos dois graus, TJPB 1º, TJRO 2º, TJCE 1º, TRF3 1º/2º, TRF5 2º; avulsas TRF1 (dois graus numa API), TRF4 1º/2º, TJMT, TJRR; e-SAJ 2º TJAC/TJAL/TJCE e TJMS 1º/2º. **Fechadas com motivo na linha (rota 404):** TJAM e-SAJ 2º e TJTO eproc 2º (`retry` em tudo), TJMS e TJPR eproc 2º (nenhuma das 4 empresas com processo), TJTO 1º e TJAP PJe 2º (vazio deu `retry` 2×), TJBA PJe 1º/2º (sem resposta em 5 min). Avisos publicados: TRF2 casa o CNPJ exato do cadastro; TJRN, TJPB e TRF3 aceitam uma busca a cada 90 s; as duas de 1º grau do TJCE (e-SAJ e PJe) apontam uma para a outra, porque o processo novo nasce no PJe e o antigo não migrado fica só no e-SAJ. `api.provedores_proprios` ganhou `pje_consulta_publica`, `pje_legado`, `tjce_pje`, `tjmt_consulta` e `trf1_pje` (faixa R$ 0,33 / R$ 0,19). Testes: `CatalogoApisPropriasTest` (lista exata das abertas, 401/404 e avisos) e `CatalogoPorTabelaTest`, em banco próprio (`tests/phpunit-apitribunais.xml`).

- [x] 21/11/2026 — **Documentação canônica de cada API** (protótipo aprovado pelo Felipe): as 59 specs renderizam as MESMAS sete seções, na mesma ordem (Como funciona, Requisição, Resposta, Preço, Erros, Limites, Próximos passos). O que é próprio de uma API entra em subseção fixa (Cobertura, Detalhes, Por UF). Dados montados por `App\Support\Api\PaginaEndpointApi` a partir da spec; `autenticado/apis/doc.blade.php` só apresenta, com `public/css/api-endpoint.css` mapeando os tokens dos três hosts. Notas `critico` viram o aviso do topo; `atencao`/`info`, Detalhes. Cada chamada termina num card de exemplo (orçar, pedir, acompanhar) em cURL, Node e PHP, e Erros tem um envelope genérico por código (2xx, 6xx e recusas 401/402/403/422/429) em `ExemplosDeCodigoApi`, com a cobrança lida do mesmo mapa do motor. Saíram o painel de código grudado, o passo a passo do Postman só nas três do RI e o texto de limites do ONR impresso em toda API; ganchos opcionais da spec: `observacaoLimites()`, `exemploConcluido()` (o mesmo `data[0]` do 200 que o OpenAPI publica) e `unidadeDePreco()`. `DocsSecoesCanonicasTest` prova o mesmo `<h2>` em toda página pública. Suíte da API 701 aprovados e 2 falhas anteriores (CEAT com marcador do mapa antigo; download sem PyMuPDF no runner). No mesmo dia: o acompanhamento passou a declarar cobrado o `611` que cai em `_fontes_erro` (antes saía `billable: false, price: 0` sem devolução; `ProtocoloCaminhoDiretoApiTest`), os testes do CAR passaram a esperar a faixa própria (o CAR saiu de `api.precos_por_fonte` em 08/11) e o TJGO ganhou `202` com envelope e `exemploConcluido()` com os campos reais da linha. Chromium headless 1440/390 × claro/escuro na doc pública e na `/app/apis`, sem rolagem lateral nem erro JS; sem conta real nem aparelho físico.

- [x] 13/11/2026 — Tela canônica **API OficialData** em `/docs` (pública) e `/documentacao` (logada), compartilhando `api_docs.index`; menu único **API**. `/catalogo` e `/catalogo/{slug}` redirecionam permanentemente à documentação, e links internos usam o destino novo. Preços por conta e gates preservados. 43 testes/562 asserções e Pint aprovados. Revisão headless em 1440/390/320 px, claro/escuro, executou busca/filtros sem erros JS; capturas de viewport revisadas nos dois temas (em `/tmp/api-unificada-visual/`). Captura de página inteira distorce o menu fixo; medição de scrollWidth excede a viewport na prévia, sem elemento visível cortado. Sem validação com sessão real.

- [x] 10/11/2026 — Referência `/documentacao` e `/docs` reorganizada com cards, busca e filtros inspirados na etapa 2 de consultas; instruções recolhíveis, preços/contratos preservados. 43 testes/577 asserções e revisão Chromium claro/escuro em desktop/celular aprovados. [Registro e limites](area-isolada.md#referência-com-catálogo-visual--10112026).

## CND estadual própria em manutenção — 02/11/2026

- [x] Orçamento/execução porUF, acompanhamento e download implementados, somente admin;
  clientes404, sem token401. Mesma chave`cnd_estadual`/preço/cota e nenhum fallback pago.
- [x] Prova realPB1069: worker database isolado, original arquivado e downloadHTTPS com hash
  idêntico; replay/conflicto sem novo ato. Gates persistidos fechados.
- [x] MG1071/1073 eRS1070/1072: própria/terceiro porHTTPS,filaapi eworker comercial,
  originais arquivados/download conferidos;tentativa única e reserva privada persistente.
- [x] Conta comum semadmin em Kernel/banco/fila privados: quatro originais reaisMG/RS/AP/PB,
  orçamento/débito fictícioR$0,30/UF, isolamento e falha/restrição testados. CargaAP/PB só local.
- [x] MS03/11: nova intenção privada com checkpoint cifrado antes doPOST e recuperação sóGET
  entregou original vigente/arquivo/download no mesmo protocolo; outra conta404/replay local.
  Tentativa antiga indeterminada e custosOCR desconhecidos preservados; ver contrato/ledgerMS.
- [ ] Abertura conjunta/CADDI, provas funcionais porUF, capacidade e disponibilidade;
  perfis preservados;PEGPF/Portal correspondem nesta negativaCNPJ semIE ativa,com restrição
  licitação e contratos restantes pendentes. PE continua excluída daAPI.

Contrato, limites e procedimento: [CND estadual](cnd-estadual.md). Log02/11 — API preparada
e provas reaisPB/MG/RS e conta comum privada concluídas; matrizCADDI/custoR$0,22 por premissas
no contrato. RestriçãoMG/RS cobrada semPDF exige acordo; nenhuma liberação comercial ou escala.

## Proposta geral da API — 01/11/2026

- [x] Design original da capa preservado: navy, grade, símbolo ampliado, selo e rodapé.
  Somente textos reduzidos: “Dados oficiais por API”, selo “API OficialData / Integração”,
  data, documentação e contato. A edição geral é gerada sem `--para`; não cita Consultei
  na capa, nos cabeçalhos ou nos metadados do documento.
- [x] `MateriaisComerciais::MATERIAIS` inclui **Proposta da API** em **Materiais atuais**.
  Seleciona apenas o PDF geral mais recente (`Proposta-API-comercial-AAAA-MM-DD.pdf`);
  propostas por cliente não o substituem, e revisões gerais anteriores ficam recolhidas.
  Download: `Proposta API OficialData - DD-MM-AAAA.pdf`, sem destinatário.
- [x] Mesmos bytes no material geral e no caminho anterior da Consultei. Edição anterior
  preservada em `revisoes/`; PDF compartilhável em
  `assets-privados/proposta-api-20261101/Proposta-API-OficialData.pdf` e material atual em
  `storage/app/propostas-api/Proposta-API-comercial-2026-11-01.pdf`.
- [x] 17 páginas; lista de 163 serviços e vantagens do Integrador preservadas. Capa e planos
  revisados visualmente, sem texto fora da página. 28 testes/172 asserções e Pint aprovados.
  Lista de materiais conferida em 1440/390/320 px, claro/escuro, sem overflow, com foco e
  contraste dos textos da nova linha acima de 10:1. Prévia do componente Blade com assets
  locais, sem sessão persistente; rotas e downloads cobertos pelos testes.

Log 01/11/2026 — Correção da direção visual: restaurada a capa original, mantendo os textos
enxutos, e publicada a proposta geral sem destinatário como material atual reutilizável.

## Proposta: comparação dos planos da plataforma — 01/11/2026

- [x] Seção final redesenhada em uma página: quatro planos mensais lado a lado, Profissional
  destacado e faixas próprias para Gratuito e Empresarial. Compara consultas/certidões,
  processos acompanhados, OABs, buscas semanais, excedentes e relatórios; distingue consulta
  por OAB, acompanhamento de processos conhecidos e descoberta semanal.
- [x] Revisão solicitada: Integrador ocupa a chamada principal verde, com mensalidade e economia
  frente ao Escritório calculadas, mesmas taxas de cartório e execução incluída. Texto distingue
  suas condições das cotas jurídicas dos demais planos. Empresarial ganha cabeçalho navy,
  quatro indicadores de capacidade e faixa separada para relatórios e extraordinárias.
- [x] Capa intermediária (substituída pela edição geral acima): “Dados oficiais por API”, marca e três metadados (destinatário, data e
  contato); sem selo, grade, símbolo ampliado ou rodapé repetindo a marca. Data de teste autorizada
  continua visível quando informada. Estilo restrito à proposta, sem mudar outras capas.
- [x] Preços e benefícios vêm da matriz e das capabilities do próprio plano. Empresarial usa
  suas cotas reais, sem herdar os valores de apresentação do Comercial. Nenhum preço, regra
  de cobrança ou gate foi alterado. Comparativo do Integrador e lista de 163 serviços preservados.
- [x] PDF de 17 páginas, com a comparação inteira na página 17, revisado visualmente.
  27 testes/162 asserções de proposta e materiais comerciais e Pint aprovados. Alteração
  exclusiva do PDF de impressão claro; não muda interface web ou alternância de tema.

Log 01/11/2026 — Planos da plataforma reorganizados para comparação, com monitoramento
incluído e cotas próprias do Empresarial. PDF e prévia atualizados no diretório privado da
proposta; edição anterior preservada em `revisoes/`, download do admin no caminho existente.
Revisão 01/11/2026 — Empresarial com hierarquia própria e Integrador como vantagem principal
da página: R$ 97/mês frente ao Escritório de R$ 297, economia de R$ 200/mês na assinatura,
sem equiparar as cotas dos produtos. Comparativo e card mantidos juntos na mesma página.
Revisão da capa 01/11/2026 — Reduzido o texto e ampliado o respiro; capa e página de planos
revistas no PDF final, preservando a lista de 163 serviços e os comparativos comerciais.

## Proposta: Certidões e consultas — lista única — 31/10/2026

- [x] Correção expressa do responsável: as listas “Em desenvolvimento” e de consultas/certidões
  da plataforma foram substituídas por **uma única seção chamada “Certidões e consultas”**.
  São 163 linhas: as 11 entradas da seleção anterior e as 152 fontes judiciais/processuais,
  uma linha por serviço, com logo, nome e recorte PF/PJ. Não há outra lista dessas fontes no PDF.
- [x] Todas as 163 referências à direita dizem **“Em desenvolvimento”**. A lista não mostra preços,
  gratuidade nem estados de disponibilidade da plataforma; não chama `precoDe()` para precificá-la.
  Isso é apresentação comercial desta proposta, sem alterar gates, preços ou operação das fontes.
- [x] Selo da capa: “CONSULTAS E CERTIDÕES / Dados oficiais / Certidões e consultas para o seu
  sistema”, substituindo “3 APIs”. Comparativo das três APIs de imóveis e planos preservados.
- [x] PDF de 18 páginas revisado visualmente; as 163 entradas conferidas no texto extraído, com
  zero preços dentro da lista, 163 ocorrências de “Em desenvolvimento” e nenhuma palavra fora da página.
  Cópia privada e prévias atualizadas em `assets-privados/proposta-api-consultei-20261031/`, com
  edição anterior em `revisoes/`. A mesma versão está em
  `storage/app/propostas-api/Proposta-API-consultei-2026-10-31.pdf`, resolvida pelo download de
  `/app/marketing/materiais`; SHA256 das duas cópias idêntico.
- [x] 26 testes/128 asserções de proposta e materiais comerciais aprovados; Pint em dois arquivos
  aprovado. Extração, igualdade das 152 chaves e presença das 11 entradas anteriores conferidas no host.
  Alteração restrita ao PDF de impressão claro, sem mudança de interface web ou consulta paga.

Log 31/10/2026 — Corrigido o entendimento: seleção em desenvolvimento e catálogo inteiros reunidos
em uma lista de 163 serviços, todos “Em desenvolvimento”, no padrão visual da antiga lista curta.
PDF atualizado no admin; nenhuma mensagem enviada ao destinatário. Registros abaixo são edições anteriores.

## Proposta Consultei e taxas avulsas — 31/10/2026

- [x] API avulsa ONR: Pesquisa Prévia R$ 9,90, Visualização R$ 14,90 e Inteiro Teor R$ 19,90 de
  taxa, mais emolumento e execução aplicável. Integrador: R$ 97/mês, taxas R$ 2,90/3,90/4,90,
  com execução incluída, sem crédito de saldo e sem cota de cartório. Acordos e pedidos já aceitos
  conservam suas condições; [autoridade de preço ONR](../../provedores/onr/README.md#preços-onr-vigentes--31102026).
- [x] Página 2 única compara API avulsa × Escritório × Integrador. A mensalidade do Escritório vem
  do banco; taxas, descontos conservadores (70%/73%/75%) e equilíbrio (14/9/7 pedidos/mês)
  vêm da configuração. Evidencia R$ 200/mês a menos na assinatura (67%) e as mesmas taxas de cartório,
  sem confundir desconto de taxa com desconto de emolumento ou equivalência dos demais benefícios.
- [x] Lista única de 11 serviços em desenvolvimento preservada, com marcas dos órgãos quando
  disponíveis e sem preço/prazo prometido. PDF em
  `assets-privados/proposta-api-consultei-20261031/Proposta-API-Consultei-2026-10-31.pdf`.

Log 31/10/2026 — Retomada da proposta interrompida: comparativo consolidado, execução do Integrador
incluída no texto e correção do cache antigo de preços. Validação e limites no [ledger ONR](../../provedores/onr/smokes.md).
76 testes/457 asserções e Pint aprovados; nove páginas revisadas, comparativo inteiro na página 2.
Card Integrador conferido em 1440/390 px, claro/escuro; sem envio ao parceiro ou consulta paga.
Revisão 31/10/2026 — Mensalidade reduzida de R$ 129 para R$ 97 por decisão do responsável:
dois dígitos frente ao Escritório de R$ 297. Banco, seed/config, vitrine e PDF alinhados;
anual equivalente R$ 1.164, sem crédito de saldo ou mudança nas taxas por pedido.
Validação da revisão: 27 testes/127 asserções, Pint em seis arquivos e card nos dois temas/tamanhos;
PDF de nove páginas e preços carregados nos seis containers conferidos no ledger.

- [x] Revisão editorial 31/10/2026 — Removidas integralmente as seções repetidas “Taxa por pedido”
  e “Com assinatura, a taxa cai”, incluindo tabelas e notas. Comparativo principal da página 2
  preservado; instruções de integração e limites ficam juntos na página 4. PDF final com oito
  páginas, lista dos 11 serviços em desenvolvimento na página 5; prévias privadas atualizadas.

Log 31/10/2026 — Remoção solicitada no template e PDF regenerado; ausência dos dois blocos
conferida no texto extraído, oito páginas renderizadas e revisadas. Somente conteúdo de PDF
de impressão claro alterado; sem tela web, mudança de preço ou consulta externa.

- [x] Listas canônicas 31/10/2026 — “Em desenvolvimento”, certidões judiciais e consultas
  processuais usam `reports.partials._lista-orgaos`: mesma marca, nome, recortes e referência
  à direita. Logos locais como data URI, fallback institucional de `config/orgaos.php`, sem
  imagens remotas. A lista comercial de APIs em desenvolvimento preserva a seleção aprovada.
  Desde o Guia das APIs (28/11/2026) a lista é `api_docs.partials.guia._orgao-linha`; o partial antigo
  foi apagado em 23/12/2026.
- [x] Catálogo completo da plataforma nos grupos `judicial` e `processual` de
  `CatalogoFontesAvulsas::grupos()`: 97 fontes de certidões e 55 de processos na leitura local,
  sem filtro pelo nome conter “cível/criminal”. Cada fonte aparece uma vez; nomes, PF/PJ,
  graus e sistemas preservados. Agrupamento por órgão e estado, com manutenção/indisponibilidade
  explícitas e sem preço para fontes não selecionáveis. Disponibilidade web não promete API.

Log 31/10/2026 — Componente visual extraído e três listas alinhadas; fontes do PDF comparadas
por chave com o catálogo, 100% dos dois grupos preservados. Escopo é apresentação/catalogação;
nenhuma fonte, gate, preço, provedor ou cobertura operacional foi alterado.
Fechamento: 97 certidões em 21 grupos e 55 fontes processuais em 30 grupos; todas as descrições
conferidas no texto do PDF. 14 páginas revisadas, sem notas órfãs, certidões a partir da página 7
e processos a partir da 11. Logo da Justiça Federal usa PNG de impressão rasterizado do SVG
institucional, pois o dompdf não desenhava as coordenadas do vetor; marca web preservada.
47 testes/241 asserções e Pint aprovados; snapshot e prévias no diretório privado da proposta.
PDF de impressão claro, sem revisão de tema web necessária para a mudança destas listas.

## Localizar o cartório e endereçar o imóvel por CNS, CNM ou cidade — 30/10/2026

- [x] `GET /v1/cartorios` — **grátis**, sem escopo por fonte e sem `Idempotency-Key`: lê o catálogo
  de serventias já medido e devolve, por item, `params_pedido` com os três campos exatos que o POST
  do documento espera. Mesma natureza do `GET /v1/token`: não executa consulta, não fala com
  cartório, `billable: false`. Filtros: `uf` + `municipio`, `uf` + `termo`, `cns`, ou `matricula`
  com um CNM. Precisa de token como qualquer rota `/v1/*` — sem ele, `401`.
- [x] `imovel_cartorio` deixou de ser obrigatório nas duas APIs de documento, e `imovel_municipio`
  e `imovel_uf` com ele. São **quatro** formas de endereçar o mesmo pedido, nesta precedência:
  (1) o trio de sempre (`imovel_cartorio` + `imovel_municipio` + `imovel_uf`), que segue valendo
  intacto; (2) `imovel_cns`, o código de 6 dígitos da serventia; (3) um CNM de 16 dígitos em
  `imovel_matricula`, que endereça **e** tem a matrícula curta extraída; (4) `imovel_municipio` +
  `imovel_uf` quando aquele município tem uma única serventia que atende.
- 🔴 **O contrato antigo nunca é vetado pela base medida.** Mandando o trio, o pedido sai mesmo que
  a nossa medição daquela serventia esteja velha, incompleta ou ausente — uma medição nossa
  desatualizada não pode derrubar integração que já funciona.
- [x] Ambiguidade **não** vira tentativa paga: município com mais de uma serventia, CNS desconhecido,
  serventia que não publica número de ordem ou que não atende aquele serviço respondem `602` com
  `billable: false` e **nenhuma** cobrança. Os `errors[]` trazem uma linha por candidato, com a
  grafia exata de `imovel_municipio` para copiar. É o caso de Niterói, onde duas serventias são
  ambas "2º RI" e só a grafia composta as separa.
- 🔴 Mandar `imovel_cns` e um CNM que apontam para serventias diferentes é recusado sem cobrar. Não
  há desempate: normalizar um par contraditório mandaria uma matrícula de aparência legítima para o
  cartório errado, e ato registral não estorna.
- O que o localizador **não** resolve: imóvel cujo município não é o da serventia (um imóvel de
  Fernando Prestes está matriculado no RI de Taquaritinga). A lista vem vazia e o motivo aponta a
  `pesquisa-previa-bens`, que devolve CNS e matrícula e fecha a cadeia. Circunscrição é frente
  separada. Contrato e medição: [`docs/provedores/onr/localizador-serventias.md`](../../provedores/onr/localizador-serventias.md).

## `finalidade` REMOVIDA da API inteira — 09/11/2026

> Decisão do Felipe: o integrador não declara motivo de consulta. O parâmetro deixou de existir em
> todas as specs e os **dois** `422` que o sustentavam saíram do `ExecutarConsultaController` — o do
> cadastro de PF nova e o de fonte sensível por chamada. Esta seção desfaz a de 29/10 logo abaixo,
> que fica como histórico de por que o campo havia sido publicado.

- [x] Parâmetro fora de 16 specs; `parametros()` da `EspecificacaoCertidaoTjmgCriminal` deixou de
  existir (era override só para acrescentá-lo, virou duplicata da base).
- [x] Gates fora do controller. CPF novo nasce no cadastro sem declaração, e `origem_ref.lgpd` não é
  mais gravado por esta rota — alvo criado pela TELA continua gravando o bloco, que lá a declaração
  existe.
- [x] `CatalogoFontesAvulsas` saiu da injeção do controller: `chavesSensiveis()` era sua única razão
  de estar lá.
- [x] Nota padrão de fonte sensível (`EspecificacaoApiBase::notaSensivel()`) reescrita: ela prometia
  a trilha de propósito. Agora diz o que é verdade — habilitação conta a conta, e o propósito fica
  nos registros do próprio integrador.
- [x] Testes invertidos, não apagados: `CatalogoApisPropriasTest` agora **proíbe** o campo em
  qualquer spec e prova que fonte sensível roda sem ele; `ConsultaApiTest` prova que o CPF novo
  entra e que o alvo nasce sem bloco `lgpd`.
- 🔴 **Achado ao inverter:** o teste `não cadastra pessoa física sem finalidade declarada` passava
  pelo motivo errado desde que foi escrito. Ele usava o CPF `19839388005`, que **não passa no dígito
  verificador**: o `422` que ele lia como "Finalidade obrigatória" era "Documento inválido", emitido
  antes daquele guard. O guard de LGPD nunca foi exercitado por ele.
- ⚠️ **O que se perdeu, registrado porque é consequência e não detalhe:** nas cinco investigativas e
  na certidão criminal, `finalidade` era o controle escrito do art. 11 por chamada. O acesso continua
  decidido por nós (liberação por conta, `403`), mas o motivo de cada consulta não existe mais do
  nosso lado. Reabrir exige recolocar parâmetro **e** gate juntos.
- `imovel_finalidade` **não** foi tocado: é a declaração AO CARTÓRIO (`1`/`2`/`3`), lida de
  `alvo['imovel_finalidade']` por `PesquisaPreviaBensFonte::finalidadeDe()`. Nome mantido porque
  renomear quebraria o payload de quem já integra. `finalidade` fica em `CamposDeAlvo::PROPRIOS`
  mesmo sem existir na API, para que integração antiga que ainda a mande não a transforme em campo
  de alvo.

## `finalidade` publicada nas 4 APIs que a exigiam sem documentar — 29/10/2026 (desfeito em 09/11)

- [x] `finalidade` (texto de LGPD, mínimo 10 caracteres) entra na tabela de parâmetros de
  `pesquisa-previa-bens`, `visualizacao-matricula`, `certidao-inteiro-teor` e `processos-tjgo`.
  As 6 APIs abertas a cliente passam a publicar o campo — as 2 do CAR já publicavam.
- Defeito medido em produção: conta 101, 29/10/2026 19:23 UTC, `POST /v1/consultas/pesquisa-previa-bens`
  com `{cpf_cnpj: <CPF>, uf: MG, nome: ..., imovel_finalidade: 2}` devolveu `422` em 40 ms — o CPF era
  novo no cadastro da conta e a LGPD exige `finalidade` para criar pessoa física
  (`ExecutarConsultaController`). O orçamento do MESMO payload tinha respondido `200` um segundo
  antes, que é o que fez o pedido parecer aceito. Nada foi cobrado (`billable: false`, `price: 0.0`).
- 🔴 O integrador não tinha como prever o campo: ele só existia em `notas()` ("`finalidade` é outro
  campo..."), nunca na tabela de parâmetros nem no OpenAPI. Nota não é contrato — quem escreve
  cliente lê a tabela.
- `obrigatorio` segue `false`, porque a exigência é CONDICIONAL (CPF que ainda não está no cadastro
  da conta); a condição mora na `descricao`, como já era no `nome` da pesquisa prévia. O OpenAPI
  lista a propriedade e não a põe em `required`.
- `finalidade` continua fora do alvo (`CamposDeAlvo::PROPRIOS`), então publicar o parâmetro não cria
  um segundo valor para o mesmo conceito. `imovel_finalidade` segue sendo a declaração ao cartório.

## Justificativa do orçamento e situação da cota — 20/10/2026

- [x] Todas as rotas `POST /v1/orcamento/{slug}` acrescentam `preco.motivo`,
  `preco.justificativa`, `preco.piso_minimo_aplicado` e o objeto `cota`, mantendo os campos anteriores.
  A condição acompanha o cálculo em `CatalogoFontesAvulsas` e a aplicação efetiva da franquia;
  o apresentador `JustificativaOrcamento` não recalcula preços nem deduz gratuidade pelo valor zero.
- [x] Slugs de preço: `coberto_pela_cota`, `fonte_gratuita`, `cortesia`, `cobranca_avulsa`,
  `preco_negociado`, `preco_ao_custo`, `somente_emolumentos`, `taxa_na_cota`, `emolumentos_e_servico`.
  `taxa_na_cota` (2026-10-27): cartório dentro da cota paga emolumento + taxa do degrau do plano.
  A cota efetivamente aplicada prevalece; exceção fixa por fonte conserva o motivo negociado.
  Cortesia/custo/tabela gratuita podem continuar pagando o mínimo do canal: o booleano do piso
  e o texto informam essa condição. Custo zero da origem e administrador não significam preço zero.
- [x] `cota.status`: `disponivel`, `esgotada`, `insuficiente`, `fonte_fora_da_cota`, `plano_sem_cota`.
  Publica eixo, limite, restante, unidades necessárias/previstas, origem `plano`/`trial` e
  `reservada: false`. O trial manual é identificado sem sobrepor acordo personalizado vigente.
  Orçar não reserva nem consome unidades: preço e cota são revalidados na execução.
- [x] Indisponibilidade conserva `motivo_codigo` e `preco.total: null`; motivo/justificativa de preço
  e `cota` também ficam nulos. Fonte sem preço não é gratuita. Saldo insuficiente não vira
  justificativa de preço zero nem promessa de autorização para executar.
- [x] OpenAPI descreve o schema `Orcamento` em todas as operações de orçamento, com enums e
  tipos nulos explícitos. Integradores usam os slugs; o texto de justificativa pode evoluir.
- [x] Guia público `/guia#orcamento` e contratos `/docs/{slug}` explicam os oito motivos,
  cinco estados de cota, piso, trial e valores nulos. Conteúdo compartilhado em
  `api_docs/partials/orcamento.blade.php`, também nas rotas `/documentacao/*` do portal.
  Referência `/docs` aponta para a explicação; exemplo de preço da Pesquisa Prévia no guia
  deriva da configuração vigente de SP, substituindo o valor antigo fixo de R$8,38.

Exemplo ilustrativo de `data[0]` para uma consulta coberta pela cota:

```json
{
  "disponivel": true,
  "preco": {
    "total": 0,
    "moeda": "BRL",
    "estimado": false,
    "desconto_plano_percentual": 0,
    "motivo": "coberto_pela_cota",
    "justificativa": "Consulta incluída na cota do seu plano, sem débito de saldo. A execução consumirá 1 unidade da cota. O orçamento não reserva cota; preço e disponibilidade serão revalidados na execução.",
    "piso_minimo_aplicado": false
  },
  "cota": {
    "status": "disponivel",
    "eixo": "consultas",
    "limite": 25,
    "restante": 12,
    "unidades_necessarias": 1,
    "origem": "plano",
    "unidades_previstas": 1,
    "reservada": false
  }
}
```

Log 20/10/2026 — Contrato aditivo do orçamento implementado com regressões de CAR, cartório,
acordos, piso, trial, peso de cota e indisponibilidade; sem consulta paga ou mudança de tarifa.
Validação:97 testes/464 asserções e Pint em8 arquivos; FGTS fixado como revenda somente no
processo da regressão histórica que exige custo positivo. Leitura local da conta administrativa
confirmou as duas CAR a R$0 por cota, com1 unidade prevista, rede bloqueada e sem criar reserva.
Contrato detalhado em [§3.1](padrao-de-implementacao.md#31-endpoint-de-orçamento-é-obrigatório--implementado-em-2026-08-22).

Complemento20/10/2026 — Documentação pública e autenticada alinhada.5 testes/232 asserções
(conteúdo/preços e navegação do portal), Pint em5 arquivos e HTTP200 nas páginas/OpenAPI.
Chromium em1440/390/320px, claro/escuro:42 cenários, alternância de tema, textos e link revisados;
contraste do bloco novo≥6,19:1 e sem transbordamento nele. Em320px, overflow do restante da
referência pública:29px no índice,3px no demonstrativo e46px na Prévia; guia e bloco novo cabem.
Portal renderizado com ator sintético/banco de testes e rede bloqueada; sem login real ou consulta.
Evidências em`assets-privados/api-orcamento-docs-20261020/`; limite:Chromium headless.
Fechamento21/10/2026 — Evidências privadas arquivadas e atualização da documentação consolidada.

## Comprovantes sem envio por e-mail ou WhatsApp — 20/10/2026

- [x] Lotes com `origem=api` não disparam comprovantes por e-mail nem WhatsApp, inclusive certidão individual, lote de certidões emitidas posteriormente e consulta entregue após reteste. Preferências pessoais de envio não sobrepõem o canal da chamada.
- [x] Documento continua arquivado e disponível pelo acompanhamento/download da API; a conclusão conserva a chamada ao serviço de webhook, que segue sujeito ao gate vigente. Consultas da plataforma conservam seus avisos.

Log 20/10/2026 — Corrigida a entrega diferida que ignorava a origem API, relatada após chamada do José; regressões de notificação individual/agrupada, arquivamento e reteste com provedores simulados, sem envio real.

## Inteiro teor: E2E real entregue e emissão liberada — 19/10/2026

- [x] Pedido107/lote API989 em Lages1º RI: PDF entregue em19/10 às09:20:58 BRT. Controllers
  reais de resultado/download revalidados por leitura, sem rede/credencial em claro: HTTP200,
  URL do documento e application/pdf. Ambos os blocos SUCESSO, emolumento próprio único R$34,37.
- [x] Liberação autorizada para José/conta86 e demais contas habilitadas: API beta integrável,
  emissão `somente_admin=false`, `limite_pedidos=-1`, protocolo próprio ligado. App/quatro
  workers/scheduler alinhados; quatro workers reciclados após os jobs atuais.
- [x] Liberação manual geral da API mantida: sem plano pago nem depósito mínimo como requisito
  de acesso; admin habilita a conta uma vez, e o titular cria/gerencia tokens. Consultas pagas
  continuam exigindo saldo. Token atual do José válido e com permissão para inteiro teor.

Log19/10/2026 — [E2E real e limites](../../provedores/onr/README.md#inteiro-teor-próprio-e2e-real-entregue--19102026)
confirmados.84 testes/887 asserções e Pint em7 arquivos: usuário comum/admin por API/sistema,
PDF, dois pedidos distintos, catálogo/preços, liberação manual e travas financeiras. Conta86
reconferida por leitura às12:41 BRT; nenhum pedido real, token novo ou mensagem ao cliente.

## Conteúdo e design do menu da conta — 19/10/2026

- [x] Perfil expansível inclui e-mail do ator, Minha conta e Status dos serviços na plataforma, Saldo e extrato somente para o responsável e Suporte dentro da API. Troca de espaço, Admin exclusivo do ator administrador e Sair preservados. Assuntos de segurança/privacidade/equipe seguem nas abas canônicas de Minha conta.
- [x] Hierarquia com cabeçalho de identificação, opções de conta, troca/console e saída; ícones de 20 px com traço uniforme, rótulos de 16 px, linhas canônicas de 48 px, alinhamento à esquerda e cores semânticas nos dois temas. CSS restrito à sidebar API; rail, drawer, foco, Escape e rolagem do popover compartilhados.
- [x] Espaço Plataforma usa o mesmo ícone de pulso de Status dos serviços, conforme ajuste solicitado em 19/10/2026.

Log 19/10/2026 — 43 testes/575 asserções e Pint aprovados. Blade real com ator sintético no Chromium em 1440/390/320 px × claro/escuro, com tela de 320×640, foco/hover, Escape, alternância e destino Admin interceptado; capturas em `/tmp/api-sidebar-conta-20261019/`. Sem sessão real de produção ou validação das telas de destino.

## Admin no perfil expansível — 19/10/2026

- [x] Menu do perfil na sidebar conserva avatar/nome, troca de espaço e saída; acrescentado Admin somente quando o ator conectado é administrador. Link absoluto para a plataforma em `/app/admin`, com navegação de documento completo e gates administrativos existentes.

Log 19/10/2026 — 43 testes/568 asserções e Pint aprovados; Chromium em 1440/390 px × claro/escuro, com abertura, foco/hover, Escape, alternância de tema e clique no destino interceptado. Capturas revisadas em `/tmp/api-sidebar-admin-20261019/`; ator sintético, sem sessão real de produção nem validação da tela administrativa de destino.

## Favicon próprio da API — 18/10/2026

- [x] Símbolo canônico branco sobre fundo verde em gradiente, com cantos arredondados;
  SVG e PNGs 16/32/180/256/512 em `public/images/api/`, nomes datados para evitar cache antigo.
  Componente `api-favicon` aplicado à documentação, portal, login da API e transição para API;
  login comum e retorno à plataforma conservam seu favicon original.
- [x] Cinco PNGs públicos conferidos por HTTP e dimensões; quatro cenários da documentação
  em 1440/390 px × claro/escuro com links corretos. Ícones 16/32/180 revisados visualmente
  em fundos claro/escuro; evidências em `assets-privados/criativos/api-favicon-20261018/`.
  Cinco regressões existentes de portal/login aprovadas (162 asserções). Limite: Chromium
  headless, sem aparelho físico e sem inspeção da aba nativa do navegador.

Log 18/10/2026 — Favicon verde próprio aplicado à API, mantendo o símbolo da marca e o favicon da plataforma.

## OG em alta resolução — 18/10/2026

- [x] Pedido de alta qualidade aplicado também à API: capa renderizada nativamente em
  `public/images/og/oficialdata-api-20261018-hq.png` (2400 × 1260), com mestre 4800 × 2520
  em `assets-privados/criativos/api-og-20261018/oficialdata-api-master-4800x2520.png`.
  Referência, guia, contratos e catálogo público usam a nova URL com dimensões corretas,
  conferidos por HTTP em produção. Identidade/textos da API preservados.

Log 18/10/2026 — API exportada em alta densidade junto da nova OG da plataforma; versão anterior preservada.

## Presença pública e imagem OG — 18/10/2026

- [x] Conferidos por HTTP os endereços públicos: `/apis` consta no sitemap principal;
  `/docs` e `/guia` no subdomínio entregam `index,follow` e canonical próprio. Isso permite
  indexação; presença efetiva no índice depende de inspeção no Search Console, não realizada.
- [x] Capa própria em `public/images/og/oficialdata-api-20261018.png`, PNG 1200 × 630,
  com marca existente, Inter e identidade verde: “Dados oficiais. Na sua aplicação.”
  Catálogo público e páginas de fonte (`/apis/*`), referência, guia e contratos (`/docs/*`)
  compartilham a imagem com metadados OG e Twitter. Imagem responde HTTP 200 `image/png`.
- [ ] Evolução recomendada, ainda sem implementação: reforçar a apresentação comercial em
  `/apis` e criar sitemap da documentação no subdomínio. Hoje `api.../sitemap.xml` responde 404
  e seu `robots.txt` aponta para os sitemaps do domínio principal. Manter referência técnica
  no subdomínio e painel autenticado com `noindex`; não duplicar a mesma documentação no site.

Fonte editável e evidências em `assets-privados/criativos/api-og-20261018/` (fora de `docs/`).
Arte tipográfica renderizada em Chromium com os assets existentes, sem geração por IA;
nenhuma regra de indexação ou disponibilidade comercial alterada.

Validação: metadados conferidos em 12 cenários (`/apis`, `/docs`, `/guia` × 1440/390 px ×
claro/escuro), imagem raster revisada e Pint do controller aprovado. Catálogo revisado visualmente
nos quatro cenários, sem overflow. Limite: no Chromium desta sessão, assets do domínio principal
nas páginas do subdomínio falharam com `net::ERR_FAILED`, mesmo com certificado tolerado;
CSS consultado por HTTP responde 200. Revisão visual completa da documentação não homologada;
`visual.json` registra as falhas, sem atribuir causa ao servidor. Sem validação em WhatsApp real.

Log 18/10/2026 — Presença pública conferida em produção e capa OG própria aplicada ao catálogo
e à documentação; inspeção do índice no Search Console e sitemap técnico permanecem pendentes.

## Sidebar canônica — 18/10/2026

- [x] Rodapé da API compartilha avatar, nome do ator e menu expansível da plataforma; troca para Plataforma e Sair conservam POST/CSRF. Estilos exclusivos do rodapé removidos. Item API retirado do expansível da conta na plataforma.

Log 18/10/2026 — Navegação alinhada ao padrão compartilhado. [Registro](../sidebar.md#menu-da-conta-e-sidebar-api--18102026).

## Documentação dentro do painel — 18/10/2026

- [x] Documentação da sessão abre em `/documentacao`, com referência, guia e contratos por fonte dentro do menu/cabeçalho do portal; atalhos do início, header, rodapé e Ctrl+K apontam para o mesmo destino. Conteúdo compartilhado com a documentação pública, preços da conta na referência e nos contratos.

Log 18/10/2026 — Navegação autenticada implementada; 43 testes/566 asserções aprovados. [Rotas e validação visual](area-isolada.md#documentação-dentro-do-painel--18102026).

## Fluxos de login conferidos — 18/10/2026

- [x] Plataforma abre a plataforma; entrada API completa a passagem para o portal. Corrigido retorno à API após senha inicial/termos, inclusive com sessão anterior. 93 testes/614 asserções e Pint aprovados. [Contrato e limites](area-isolada.md#retorno-à-api-depois-de-senha-e-termos--18102026).

Log 18/10/2026 — Destinos dos dois logins verificados; pendências obrigatórias preservam o espaço de origem.

## Fluxos de login conferidos — 18/10/2026

- [x] Plataforma abre a plataforma; entrada API completa a passagem para o portal. Corrigido retorno à API após senha inicial/termos, inclusive com sessão anterior. 93 testes/614 asserções e Pint aprovados. [Contrato e limites](area-isolada.md#retorno-à-api-depois-de-senha-e-termos--18102026).

Log 18/10/2026 — Destinos dos dois logins verificados; pendências obrigatórias preservam o espaço de origem.

## Login com identidade da API — 18/10/2026

- [x] Entrada API com paleta verde, ilustração de terminal e textos de tokens, chamadas e consumo; formulário e credenciais compartilhados com a plataforma, destino pretendido preservado. [Implementação e validação](area-isolada.md#login-com-identidade-da-api--18102026).

Log 18/10/2026 — Apresentação própria no login alcançado pela entrada API, em desktop/celular e nos dois temas.

## Entrada pública do subdomínio — 18/10/2026

- [x] Visitante em `https://api.oficialdata.com.br/` segue para a documentação pública `/docs`;
  sessão autenticada conserva a visão geral. `Entrar` aponta explicitamente para `/entrar`,
  com a passagem de login existente, e `Criar conta grátis` usa o cadastro canônico da plataforma.
- [x] Referência, guia e contratos usam o próprio cabeçalho da landing (`headerApi=true`),
  com marca, botões, tema e menu móvel canônicos, adaptando os links e as cores à API.
  Rotas privadas continuam exigindo autenticação; `/v1` exige Bearer.

Log 18/10/2026 — Entrada pública corrigida, sem encaminhar visitantes automaticamente ao login.
25 testes do portal/239 asserções e Pint aprovados; validação visual registrada na
[memória do espaço API](area-isolada.md#entrada-pública-do-subdomínio--18102026).

## Inteiro teor: conferência em30 s e medição de entrega — 18/10/2026

- [x] O robô confere diretamente no portal em intervalos de30 s corridos, sem depender de e-mail.
  O GET continua lendo o estado local, sem outro ato/cobrança; prazo do cartório em horas úteis.
- [x] GET final inclui `data[0].medicao_entrega`, com duração desde início e protocolo confirmado
  até PDF validado, intervalo e última conferência sem PDF. Fila/leitura acrescentam atraso;
  timestamp do protocolo legado ausente gera duração `null`, sem inventar medição.

Log18/10/2026 — Contrato e [roteiro do teste](../../provedores/onr/pedido-proprio-certidao-plano.md#primeiro-teste-pela-api--revisado-em-18102026)
atualizados para medir a primeira emissão real pelo Felipe; nenhuma emissão nesta mudança.

## Cada POST inicia uma nova consulta — 18/10/2026

- [x] Ajuste solicitado pelo Felipe: token e dados bastam. Sem identificador opcional, cada POST
  cria nova consulta, mesmo para o mesmo CPF/CNPJ ou imóvel; nenhum replay automático por corpo.
- [x] Protocolo identifica o pedido aceito; GET acompanha sem outra consulta/débito. UUIDs e
  travas internas do lote/robô continuam independentes do header. Mesmo alvo não é mesmo pedido.
- [x] Compatibilidade com `Idempotency-Key` opcional preservada: só seu envio permite recuperar
  o aceite original por chave/conta/endpoint durante a janela. Falha de rede sem protocolo exige
  conferir histórico; não há como deduzir intenção de retry somente pelos dados iguais.
- [x] Guia, exemplos executáveis e contratos corrigidos para não prometer retry seguro sem ID.

Log 18/10/2026 — Removido o HMAC automático por corpo após esclarecimento do usuário: consulta
nova não deve receber resultado anterior. Registros automáticos antigos não bloqueiam novos POSTs.
As duas seções abaixo são histórico da implementação substituída nesta mesma data.
Validação:44 testes/539 asserções mais3 testes/22 asserções da Pesquisa Prévia; Node/Postman
simulados, Pint e24 cenas Chromium em1440/390 px ×claro/escuro, sem overflow/erroJS.

- [x] [Primeiro teste do inteiro teor](../../provedores/onr/pedido-proprio-certidao-plano.md#primeiro-teste-pela-api--revisado-em-18102026)
  revisado em18/10 contra código/configuração. Introspecção e orçamento sem cobrança, conta admin,
  POST único e acompanhamento por GET. Memória ONR atualizada; emissão real não realizada.

## Proteção interna em todas as consultas — 18/10/2026

**Histórico, substituído pela política de nova consulta acima.**

- [x] Todas as rotas `POST /v1/consultas/{slug}` aceitam token e dados, sem chave externa
  obrigatória. HMAC privado do corpo ordenado, conta e endpoint identificam a repetição por24 h;
  reaproveita a resposta e não faz nova leitura/cobrança. Dados diferentes são outro pedido.
- [x] Identificador explícito opcional preservado para integrações existentes e novas consultas
  no intervalo. Não alternar entre omissão/envio desse header ao repetir o mesmo pedido.
- [x] Exemplos básicos Node/PHP, Postman, guia, índice, specs e OpenAPI usam o mesmo contrato.
  `ExemplosConsultaApi` gera código só com token/dados e acompanhamento pelo protocolo, sem UUID,
  ID de ERP ou persistência de chave no integrador. Guardar o protocolo continua necessário.
- [x] Validação focada:44 testes/447 asserções, mais3 testes/23 asserções da Pesquisa Prévia;
  execução Node/Postman simulada sem rede. Suíte API completa:301 aprovados,1 skip e3 falhas
  preexistentes de preço (CND Federal/CNDT/piso do canal); não alteramos preços para corrigi-las.

Log18/10/2026 — Política global solicitada pelo Felipe após comparação de documentação oficial.
[Pesquisa, decisões e limites](padrao-de-implementacao.md#32-idempotência--implementada-em-2026-08-22).
Gates comerciais/admin preservados; nenhuma consulta, emissão, captcha ou mensagem paga executada.
Chromium:24 cenas em1440/390 px ×claro/escuro, abas Node/PHP e alternância real; sem overflow/erroJS.
OpenAPI de produção conferido por GET:3 consultas públicas, nenhuma chave obrigatória.
Capturas/medidas em `/tmp/api-protecao-interna-visual/`; modelos com dados sintéticos e rede bloqueada.

## CNDT e inteiro teor sem chave obrigatória — 18/10/2026

Registro anterior do mesmo dia, ampliado para todas as consultas na seção acima.

- [x] `Idempotency-Key` opcional nas duas APIs: mesmo corpo na mesma conta/endpoint reaproveita
  a resposta por 24 h. HMAC privado no servidor, sem chave manual nem CPF/CNPJ no identificador.
- [x] UUID explícito preservado para nova emissão; dados diferentes são outro pedido. Renovação
  vencida tem claim atômico. Travas internas do inteiro teor, limite e acesso admin preservados.
- [x] 33 testes/222 asserções: chamadas reais dos controllers HTTP simuladas, débito/lote únicos,
  replay, conta isolada, em voo409, janela e OpenAPI. Nenhuma emissão real ou chamada paga.

Log 18/10/2026 — Pedido do Felipe atendido: só token e dados para CNDT/inteiro teor; proteção
automática de repetição permanece. Demais APIs mantêm o contrato anterior.
Documentação das duas APIs conferida no Chromium em1440/390 px, claro/escuro, sem overflow/erroJS;
capturas e medidas em `/tmp/api-chave-opcional-visual/`.

## Inteiro teor próprio — piloto preparado em 17/10/2026

- [x] API e formulário autenticado validados até o PDF no mesmo motor com provedores simulados,
  inclusive replay/débito único, emissão, acompanhamento e download. Sem InfoSimples no cutover.
- [x] Recuperação pela intenção UUID e agenda durável; protocolo não é adotado por CNS/dia.
  `imovel_finalidade` documentada e preservada. API permanece somente para administrador.
- [x] Piloto publicado: imagem ONR `rpa-20261017-onr-zc-amd64`, gates/limite1/admin em todos
  os processos e preparo gratuito confirmado (R$34,37, matrícula28651, Lages/SC 1º RI).
- [ ] Emissão **única pelo Felipe**, por decisão dele; não emitir smoke pago paralelo.
  [Payload, acompanhamento, custos e limites](../../provedores/onr/pedido-proprio-certidao-plano.md#contrato-vigente-da-retomada--17102026).

Log 17/10/2026 — Revisão Astra e correções do fluxo compartilhado, com banco exclusivo e
documentação revisada em Chromium desktop/celular claro/escuro. A prova real depende do pedido do Felipe.

## Espaço próprio da API — publicado em 16/10/2026

- [x] 17/10/2026 — Sidebar fixa à viewport até o fim da rolagem, com rail/expansão e drawer preservados; [contrato e regressão compartilhados](../sidebar.md#posição-durante-a-rolagem--17102026).

Log 17/10/2026 — Casca real da API revisada no Chromium em desktop/tablet/celular claro/escuro, com conta sintética e rede interceptada; evidências e limites no registro da sidebar.

- [x] 17/10/2026 — [Saldo canônico redesenhado](../../produtos/payments.md): verde do portal nos dois temas, resumo destacado e campo de valor livre adaptado ao celular; mesma view da plataforma, validada no Chromium em 1440/390/320 px.
- [x] 17/10/2026 — Login comum abre a plataforma; entrada direta na API preservada. Troca entre espaços com [transição minimalista suave](area-isolada.md#login-e-transição-minimalista--17102026), claro/escuro e continuação em caso de demora ou sem JavaScript.
- [x] [Especificação e plano](area-isolada.md) escritos: entrada Plataforma/API, preferência
  por ator, menu próprio, quatro telas e reutilização de saldo/cota/serviços atuais.
- [x] Aprovado pelo Felipe e publicado em `https://api.oficialdata.com.br/`, com caminhos na raiz,
  login único e menu próprio. Webhook segue Em breve; aviso ao José depende
  de autorização separada. Portfólio comercial alheio ainda sem commit, preservado.
- [x] `ExemplosIntegracaoApiTest` usa Visualização de Matrícula aberta, com cinco testes/25
  asserções e Pint aprovados. Correção mantida no arquivo não versionado da outra sessão,
  junto de suas dependências também não versionadas; não incorporadas ao commit da especificação.

## Liberação do Nelson — 16/10/2026

- [x] Revisão de uso: dispensa do histórico de primeiro depósito somente nas duas fontes da conta 88, com auditoria 109 e configuração ativada na tela/filas. Nelson avisado na mensagem 716 (`delivery_ack`): aceitar os termos atualizados, gerar token com ambas as APIs e carregar saldo pré-pago para pedidos. Nenhum token/depósito foi criado pela operação. [Prova e escopo](../../provedores/onr/smokes.md#2026-10-16--nelson-dispensa-do-primeiro-depósito-e-aviso).

- [x] Conta 88, usuário 630, liberada pelo serviço administrativo canônico em 16/10/2026 14:47:46 BRT, auditoria 108. `AcessoApi::bloqueio()` retorna `null`. Escopos `consultas:pesquisa-previa-bens` e `consultas:visualizacao-matricula` disponíveis para emissão em `/app/apis/tokens`; nenhum token criado nesta operação.
- [x] PDF sintético da Pesquisa Prévia redesenhado para próximas gerações, tanto tela quanto API; originais arquivados preservados. [Contrato e prova](../../provedores/onr/README.md#nelson-acesso-à-api-e-pdf-da-pesquisa-prévia--16102026).

Log 16/10/2026 — Liberação autorizada pelo usuário, sem mudança comercial, nova consulta ou mensagem ao cliente. Plano/depósito não são requisitos de acesso desde 16/10; referências antigas abaixo corrigidas contra `AcessoApi`.

## Reconsulta nas três APIs ONR — 16/10/2026

- [x] Pesquisa Prévia, Visualização de Matrícula e Inteiro Teor recomendam 10 s no campo
  `data[0].intervalo_consulta_segundos`: POST aceito, GET em processamento, GET em emissão
  e download que responde 202 por documento em emissão. Prazo de emissão fica separado.
- [x] Specs, exemplos públicos e notas das APIs usam a mesma recomendação; acompanhar é GET
  do protocolo existente, sem novo pedido ou débito. As demais APIs mantêm seu intervalo.

Log 16/10/2026 — Orientação de reconsulta estendida às três APIs ONR por decisão do usuário;
contrato atualizado também no [padrão de implementação](padrao-de-implementacao.md#42-quando-não-cabe-202-e-protocolo).
Validação: 27 testes/113 asserções, Pint e Chromium em desktop/celular nos dois temas; sem consulta paga.

## Pesquisa Prévia — espera e processamento, 16/10/2026

- [x] POST e GET em processamento orientam `intervalo_consulta_segundos = 10` para Pesquisa Prévia,
  separado da latência medida. Outras APIs preservam a orientação anterior. GET só lê o banco;
  frequência recomendada não acelera a origem nem gera outro pedido/cobrança.
- [x] Leituras finais de estatísticas e recibo do ONR executam em paralelo, aguardando ambas
  inclusive na falha, antes de liberar a página. Imagem delta `rpa-20261016-onr-zb-amd64`.
- [x] Validação: 212 testes Node, 46 testes API e Pint aprovados; uma falha isolada de preço
  da CND Federal (esperado R$ 1,00, catálogo retornou R$ 4,90) fora dos trechos alterados.
  Sem alteração de tela. Ganho de tempo real ainda depende de nova execução solicitada pelo usuário.

Log 16/10/2026 — Otimizações baseadas no lote 985 (113 s até resultado/comprovante sintético;
cliente leu o 200 após mais 74 s), sem repetir emissão. [Evidência e limites](../../provedores/onr/smokes.md#2026-10-16--pesquisa-prévia-lote-985-e-otimização-de-espera).

## Integração com chave automática — 16/10/2026

- [x] Todas as cinco APIs integráveis exibem exemplos de backend **Node.js e PHP/Laravel**, gerados
  por `ExemplosIntegracaoApi` a partir da spec. Substituem `SUA_CHAVE_UNICA`: o código gera e guarda
  UUID/dados antes do primeiro POST e reutiliza o registro por ID interno do ERP; token não é salvo.
- [x] Resposta perdida preserva a chave; protocolo recebido passa a GET. Trava por pedido evita
  execução simultânea, dados alterados são recusados e janela vencida sem protocolo exige conferir
  histórico. Persistência privada por conta em disco único; vários servidores exigem banco com
  trava/unicidade. Nova emissão usa novo ID, nunca CPF/CNPJ.
- [x] CNDT, guia e erro de header ausente explicam o fluxo automático. Postman da Pesquisa Prévia
  tem script que mantém chave/dados por pedido, sem copiar UUID; nenhuma requisição foi enviada.
- [x] Plataforma já cria os identificadores dos fluxos que os usam (`consulta-alvos.js`,
  `consulta-fontes.js`); não há campo manual acrescentado. Header da API e regra de cobrança
  continuam iguais. Webhook permanece desabilitado, inclusive nos testes.
- [x] Validação: 44 testes/559 asserções (catálogo, OpenAPI, exemplos, idempotência e webhook),
  script Node.js com `fetch` simulado e script Postman em sandbox JS. Revisão Chromium em
  1440/390 px, claro/escuro: abas, copiar código, resposta, foco/hover e alternância de tema,
  sem overflow ou erro JS. Capturas em `/tmp/api-automatica-visual/`; páginas públicas lidas
  por GET, sem autenticar clientes, executar consultas ou enviar webhooks.

## Cópia de leitura da matrícula — 16/10/2026

- [x] `GET /v1/consultas/{protocolo}/documento?remover_tarja_consulta=1` (ou `true`) entrega cópia opcional sem as duas camadas conhecidas da tarja diagonal; omitido/`false`/`0` entrega o original. É parâmetro do **download**, não do POST de consulta. Não cobra nem repete pedido.
- Mesmo Bearer, escopo e isolamento por conta; ONR e rodapé preservados, sem valor de certidão. Cópia temporária identificada por `X-Documento-Versao: copia-leitura`; original não é substituído. Fonte diferente, falta de arquivo local ou formato não reconhecido respondem 422. O OpenAPI e a página de Visualização de Matrícula publicam a opção. [Contrato e limites](../../provedores/onr/README.md#cópia-opcional-de-leitura-da-matrícula--16102026).

Log 16/10/2026 — Download opcional validado junto às rotas de comprovantes/acompanhamento: 27 testes/139 asserções; sem consulta paga.

## Webhook — Em breve (16/10/2026)

- [x] Desativado por decisão do usuário: `api.webhook.ativo = false`, sem override por ambiente.
  `WebhookApiService::ativo()` também recusa execução durante testes. O serviço não enfileira e
  `EnviarWebhookApiJob` não envia, inclusive jobs anteriores. Configurar/revelar segredo retorna
  `503`; tela de tokens e guia público mostram **Em breve**, sem formulário nem segredo.
- [x] Acompanhamento segue por `GET /v1/consultas/{protocolo}`. Verificações locais usam HTTP
  simulado e mantêm o gate desligado; nenhum disparo de webhook autorizado nesta tarefa.
- [x] Revisão Chromium em 1440/390 px, claro/escuro: aviso e ausência de formulário conferidos.
  Tokens renderizados com dados sintéticos; guia e CNDT obtidos por leitura pública. Capturas
  locais em `/tmp/cndt-idempotencia-visual/`, sem autenticar conta nem testar integração externa.

## Leitura dos PDFs — 14/10/2026

- [x] Tabela de preços em PDF: escala de leitura e nome Registro de imóveis; preços/contratos preservados. [Inventário, evidências e limites](../../produtos/relatorios-pdf/pdf-executivo-redesign.md#revisão-integral-de-leitura--14102026).

Log: 14/10/2026 — Revisão PDF validada com exemplos renderizados locais; sem chamadas pagas ou substituição de documentos arquivados.


**Atualização 16/10/2026 — acesso e isolamento:** o acesso exige somente liberação manual da conta; plano e depósito mínimo deixaram de ser requisitos. A API roda na fila `api` com worker próprio (`worker-api`), com teto de 5 consultas em andamento por conta e 15 no total (`429` sem cobrar até 07/12/2026; desde então a consulta espera a vez), balde de 120 req/min por conta e sonda `api:sonda-fila` — o integrador não atrasa quem usa a tela. Detalhe e o que falta: [Fase 9](padrao-de-implementacao.md#fase-9--escala-e-disponibilidade--🟡-parcial-escrita-em-2026-09-03-isolamento-em-2026-10-14). A 1ª visualização de matrícula pela API (lote 944) achou e corrigiu dois defeitos de produção (fonte própria quebrada desde 09/10 e falta de estorno em erro interno).

**Atualização13/10/2026:** quatro endpoints de fontes integráveis no catálogo, incluindo `processos-tjgo` beta: CPF/CNPJ, página1–40, recorte opcional `arquivado`, preço/execução/idempotência comuns. HTTP202 documentado para TJGO, sem promessa de vazão/cobertura integral. [Contrato](../../provedores/tjgo/projudi.md#integracao-da-carteira-e-api--13102026) · [Validação](../../provedores/tjgo/projudi-smokes.md#2026-10-13--carteira-api-e-pesquisa-das-pendencias). Execução autenticada real comprovada no protocolo928:15 registros, débito únicoR$0,40 e replay idempotente sem novo débito. Log13/10/2026: spec/rota/validações/campos na fila entregues, dois testes dedicados aprovados e documentação visual revisada nos dois temas/tamanhos.

> **Estado em 2026-09-01: a API VENDE.** No código: Fase 1 (Bearer com escopo por fonte,
> `tokenable` = `Account`, `GET /v1/token`, tela `/app/apis/tokens`), **`POST /v1/orcamento/{slug}`**
> (preço e disponibilidade do alvo real, sem executar e sem cobrar), **`POST /v1/consultas/{slug}`**
> (o endpoint que cobra: `202` com protocolo, `Idempotency-Key` obrigatória, débito pelo MESMO
> serviço que a tela usa) e **`GET /v1/consultas/{protocolo}`** (acompanhamento, que não cobra e não
> chama origem), com suíte dedicada em `tests/Feature/Api/`.
>
> 🔒 **Desde 16/10/2026, tokens exigem somente liberação manual da conta.** Assinatura, trial e depósito mínimo não são requisitos de acesso. Revogar a liberação torna as credenciais dormentes e `/v1/*` responde `403` sem cobrar; liberar novamente reativa as credenciais existentes. Plano e saldo continuam sujeitos à cobrança de cada consulta. Webhook permanece desabilitado.
>
> 🚦 **E o plano NÃO basta: desde 2026-09-01 a porta abre por LIBERAÇÃO MANUAL, conta a conta.**
> `accounts.api_liberada_em` nasce `NULL` em todas as 14 contas de produção; sem ela, tela de
> tokens, emissão e `/v1/*` respondem `403` **sem cobrar**. Quem libera é operador em
> `/app/admin/usuarios/{id}` → *Acesso à API*, com motivo obrigatório na trilha administrativa.
> Retirar o acesso **não apaga token**: a credencial fica dormente e volta a valer na religação.
> Gate único em [`App\Support\AcessoApi`](../../../app/Support/AcessoApi.php); o dia da abertura
> geral é `API_LIBERACAO_MANUAL=false`, sem migration e sem tocar em conta nenhuma.
>
> **Motivo histórico da liberação assistida:** 3 das 16 specs têm endpoint (as outras 13 são card), o RPA
> serializa por conta (`WithoutOverlapping("rpa:conta:{id}")`, ~72 s/pedido ⇒ ≈50 pedidos/hora por
> origem), `consulta_lotes` com `origem = 'api'` está em **zero** — nenhuma chamada paga atravessou
> o caminho inteiro em produção ainda — e `latencia_p95_s` continua publicado como *não medido*.
> Vender autoatendimento nessas condições é prometer vazão e prazo que ninguém verificou.
>
> 💰 **Preço vigente do canal (31/10/2026):** a tabela vem de `CatalogoFontesAvulsas`, respeitando
> acordos da conta. ONR avulso (Gratuito) usa a taxa da tela, R$ 29,90/29,90/39,90 para Pesquisa Prévia/Visualização/Inteiro Teor,
> mais emolumento e execução aplicável (25/11/2026; era 9,90/14,90/19,90). Integrador: R$97/mês e taxas R$2,90/3,90/4,90, com execução incluída.
> 🔴 **Piloto (10/11/2026) = Integrador por 15 dias:** conta em `api.piloto_contas` paga 2,90/3,90/4,90
> nos dois canais, com execução absorvida. A tabela própria de piloto (`api.onr_taxas_piloto`, 5/10/15)
> e a lista `api.onr_taxas_piloto_contas` foram APAGADAS — um terceiro preço que não se vende em lugar
> nenhum fazia o teste prometer um número que não existiria depois.
> Os demais planos têm as taxas de seu degrau. Sem desconto mensal por consumo definido; o orçamento
> do alvo é a referência. As faixas percentuais citadas no histórico foram substituídas.
>
> ✅ **2026-08-29: 13 fontes de tabela publicadas.** O catálogo saiu de uma spec para **quatorze** —
> as duas certidões do TJMG, as duas CNDs diretas (SEFAZ-MG por mTLS e prefeitura por WebCidadão), as
> três ambientais (CETESB licenciamento, áreas contaminadas e SIAM-MG), a participação societária do
> dump da RFB e as cinco investigativas da ponte de Telegram. A escada de R$ 1,00 agora tem fonte
> publicada para exercê-la. (18/12/2026: ficha por CPF a R$ 19,90, CPF pelo nome e Quod a R$ 9,90, em
> `api.precos_por_fonte`, iguais aos da tela; as demais seguem em R$ 1,00.)
>
> 🔴 **Treze são CARD, não endpoint.** As rotas nascem uma por slug a partir do catálogo, então o
> catálogo é o roteador — e registrar uma spec ligava `POST /v1/consultas/{slug}`, que cobra, junto
> com o card. A separação é `EspecificacaoApi::integravel()` (`false` por padrão): sem ela, publicar
> um card abria uma porta de dinheiro por efeito colateral. `estado()` continua sendo outro eixo — o
> que o card promete ao comprador.
>
> 🔴 **Fonte sensível passou a ser vendável por API** (decisão de produto de 2026-08-29). Até então
> `EscoposApi::emissiveis()` omitia essas fontes, e a ausência ERA o gate de LGPD art. 11. O controle
> mudou para dentro do contrato — `finalidade` obrigatória (≥10 caracteres) em toda chamada às seis
> fontes sensíveis, verificada no `ExecutarConsultaController` e gravada na trilha com o token.
>
> 🔴 **Em 09/11/2026 esse parâmetro foi retirado da API inteira** (decisão do Felipe: o integrador
> não declara motivo). Sobra UM controle para fonte sensível, e ele é de ACESSO: a liberação por
> conta (`FonteSensivel::liberadaPara`), `403` antes de qualquer efeito. O propósito de cada consulta
> deixou de ser declarado e deixou de ir à trilha — a trilha guarda a chamada e o token, não o
> motivo. Quem reabrir isso recoloca o parâmetro **e** o gate, nunca só a doc.
>
> ✅ **Em produção `/v1/*` responde** desde 2026-08-31, quando `bootstrap/app.php` virou bind-mount
> de ARQUIVO em app/worker/scheduler (antes o alias de middleware novo não existia no container e
> **toda** rota `/v1/*` dava `500`, com o `route:list` mostrando as rotas normalmente). Conferido
> por `curl` esperando `401` — smoke de deploy da API nunca é `route:list`. Rota nova continua
> exigindo `php artisan route:cache`.
>
> ✅ **2026-08-31 · o contrato publicado passou a ser o contrato entregue.** Seis divergências
> entre a doc e o endpoint foram fechadas: `data[0]` **achatado** (as 16 specs publicam os campos
> na raiz, e a resposta os aninhava sob a chave interna da fonte), `EM_EMISSAO` respondendo `202`
> em vez de `200` (a certidão de inteiro teor fecha o lote antes de o cartório entregar — quem
> parava de fazer polling no primeiro `200` nunca recebia o documento pago), bloco terminal
> `INDISPONIVEL` virando `615` sem cobrança, `Idempotency-Key` documentada como cabeçalho também na
> Pesquisa Prévia (a spec pedia um campo de corpo que o middleware nunca leu), o `timeout` fantasma
> fora da doc e o orçamento montando o alvo pelos MESMOS campos que a execução
> (`App\Support\Api\CamposDeAlvo`). 123 testes.
>
> O catálogo continua **apresentado** como contrato: público em `/apis`, com documentação de
> integração na área logada em `/app/apis`.

## Proposta comercial em PDF

- [x] 15/10/2026 — Material comercial consolidado em `comercial:portfolio-pdf`: [referência e artefatos](../../comercial/precos-planos/README.md#pdf-canônico-comercial--15102026), com e sem Brasil Salomão, incluindo investigativos e inventário completo sem preços por fonte. `api:proposta-pdf` permanece para propostas específicas da integração; o portfólio reutiliza seus dados atuais, sem propagar pilotos pessoais. Oito testes/48 asserções, Pint e PDFs revisados; nenhuma consulta externa ou alteração de acesso.

- [x] 14/10/2026, 19h52 BRT: visualização liberada para José (conta #86, piloto até 28/10), saldo cliente R$ 41,03, sem token ainda. Conta ONR `pj-a1` recarregada em R$ 50, saldo real R$ 78,20 e marco admin #15 atualizado. Entrega do lote 945 revalidada por leitura local; [prova e limites](../../provedores/onr/smokes.md#2026-10-14--recarga-de-r-50-e-revalidação-local-da-api). O cliente deve emitir token com escopo `consultas:visualizacao-matricula`; nenhuma nova consulta paga ou credencial criada.

- [x] `api:proposta-pdf --para="José Vitor" --teste-ate=2026-10-28` gera a proposta com dados locais, sem consulta externa ou cobrança. `--saida=` permite escolher o arquivo; padrão em `storage/app/propostas-api/` dentro do container.
- [x] Serviço `app/Services/Api/PropostaApiPdf.php` e view `resources/views/api_docs/proposta-pdf.blade.php`: preços padrão do canal API por UF, taxas de pilotos vigentes, seis planos jurídicos públicos, acesso, limites e certidões selecionáveis na plataforma. O orçamento da conta é a referência final; a data no PDF não concede acesso.
- [x] Certidões preservam PF/PJ, grau/sistema e recorte por comarca, excluindo fontes não selecionáveis; a lista não promete homologação integral. São serviços da plataforma, sem endpoint de execução por API. Empresarial é oferta negociada: o card sintético não determina o acesso efetivo da conta.
- [x] Proposta José Vitor em `assets-privados/comercial/propostas-historicas/jose-vitor/JOSE-VITOR__Proposta-API-Jose-Vitor-2026-10-14.pdf`: seis páginas A4 revisadas visualmente, escala 11/10/9 pt, impressão clara. Nenhuma tela web alterada nesta entrega; testes dedicados e Pint aprovados. Recarga ONR, smoke pago do inteiro teor e envio ao cliente permanecem pendentes.

## ONR — histórico de preço em 14/10/2026

Tabela histórica, substituída pelas [condições vigentes de 31/10/2026](#proposta-consultei-e-taxas-avulsas--31102026).

- [x] API padrão: Pesquisa Prévia R$10, Visualização R$15, Inteiro Teor R$20 de taxa por pedido,
  além do emolumento e execução aplicável. R$5/10/15 só para piloto vendido nessa taxa (`api.onr_taxas_piloto_contas`) até seu término — piloto sozinho abre o acesso e cobra a tabela; sem desconto por plano ou volume. **Superado em 10/11/2026:** as duas chaves saíram da config e o piloto passou a pagar a taxa do Integrador.
- [x] Removidos configuração de faixas e contador mensal de precificação. Acordos explícitos e
  condições congeladas de pedidos anteriores permanecem preservados.
- [x] Tela: taxas R$30/30/40 em todos os planos padrão (R$15/20/25 até 14/10); contrato no README ONR.

## Documentos neste diretório

| Status | Doc | Assunto |
|---|---|---|
| `concluido` | [`area-isolada.md`](area-isolada.md) | Espaço próprio da API no subdomínio: login único, menu, visão geral, catálogo, tokens, chamadas, saldo e suporte |
| `em-andamento` | [`catalogo-publico.md`](catalogo-publico.md) | A tela `/apis` que está no ar: como deriva do gate de venda, o que publica e o que ainda não consegue publicar |
| `em-andamento` | [`marketplace-logado.md`](marketplace-logado.md) | **O marketplace da área logada (`/app/apis`) e a documentação da primeira API própria — Pesquisa Prévia do ONR.** A `EspecificacaoApi` é a fonte única: API nova = 1 classe + 1 linha |
| `em-andamento` | [`padrao-de-implementacao.md`](padrao-de-implementacao.md) | **Como todo endpoint se comporta.** 7 invariantes, envelope, dinheiro, tempo, limites, erros, observabilidade, testes e checklist. **Fases 1 a 4, 7 e 8 implementadas** — a API cobra e entrega |
| `em-andamento` | [`playbook-operacao.md`](playbook-operacao.md) | **Como operar a API em produção.** Acompanhar o uso (consulta pronta), triagem de "deu erro" por protocolo, invariantes de dinheiro, checklist de publicação (config:cache, workers, imagem do ONR) e particularidades da matrícula. |
| `em-andamento` | [`handoff-testes-e2e.md`](handoff-testes-e2e.md) | **Onde parou o primeiro teste e2e**: quem está liberado, qual token existe, qual das três APIs dá para executar hoje e com que caixa. Retome por aqui |
| `em-andamento` | [`relatorios.md`](relatorios.md) | **Relatórios pela API** (03/12/2026): R2 (compra e anunciar) e R3 (bens) para conta de parceiro listada; a da Ficha do Imóvel é isenta, com teto diário de cartório. Fechada: nenhuma conta na lista |
| `em-andamento` | [`kyc-empresa.md`](kyc-empresa.md) | **KYC de empresa** (`POST /v1/consultas/kyc-empresa`): cadastro, dívidas, cobranças, trabalhista e processos de um CNPJ, com veredito. Só admin até o smoke pago |
| `em-andamento` | [`leitura-matricula.md`](leitura-matricula.md) | **Leitura da matrícula por IA na API** (20/11/2026): `POST`/`GET /v1/consultas/{protocolo}/leitura`, opcional e à parte, R$ 2,90 avulso / R$ 1,90 Integrador, sobre o PDF já entregue |
| `concluido` | [`tela-tokens.md`](tela-tokens.md) | **Tela `/app/apis/tokens` e ver o token de novo.** Cópia cifrada (`token_cifrado`), senha confirmada por 15 min, trilha e ocultação em 30 s; segredo do webhook no mesmo fluxo |

**Fora deste diretório, e obrigatório:**
[`../rpa/contrato-fonte-comercial.md`](../rpa/contrato-fonte-comercial.md) — o que uma fonte precisa
declarar para ser vendável por API. É lá que está o bloqueio nº 1.

## Decidido, e não se rediscute

| Decisão | O que ficou |
|---|---|
| Autenticação | `Authorization: Bearer` + escopo por fonte (Sanctum implementa) |
| Formato | Um endpoint por fonte: `POST /v1/consultas/{slug}` |
| Tempo | Síncrona com `timeout` do cliente; `202` + protocolo por marcador da fonte |
| Idempotência | Não documentada desde 27/10/2026: a chamada é Bearer + corpo. O servidor ainda aceita `Idempotency-Key` de quem já manda (janela de 24 h em config) |
| Envelope | Compatível InfoSimples, campo a campo |

Detalhe e justificativa em [`padrao-de-implementacao.md`](padrao-de-implementacao.md).

## As três coisas que decidem esta frente

1. 🔴 **`Fonte::normalizar()` devolve `array` cru.** Sem DTO tipado não há schema, e sem schema
   nenhuma ferramenta gera doc de resposta. É o que impede a página da fonte de publicar os campos
   de retorno hoje.
2. 🔴 **83 das 93 fontes são InfoSimples revendida.** O motor já implementa o catálogo de códigos
   6xx e o envelope deles — "qualidade InfoSimples" é publicar o que já roda, não obra nova. Mas
   revender no contrato deles compete com eles e perde: o defensável são as 16 fontes próprias
   (medido em 2026-08-29 pelo `provider()` de cada `Fonte`), das quais 14 estão publicadas como spec.
   As 2 de fora são `cadastro` (MinhaReceita — base pública de terceiro, sem margem nossa) e
   `analise_fiscal` (derivada, não é origem).
3. 🔴 **Mutex por conta serializa as corridas.** A ~72 s por pedido, o teto é ≈50 pedidos/hora por
   origem. Dez clientes de API chamando junto entram numa fila só, e descobrir isso com cliente
   pagando é o pior momento.

## Log

- 2026-12-20 — [x] A [saúde da Ficha](relatorios.md#saúde-das-fontes) consulta os estados das fontes do parceiro sem montar os preços e os cards do catálogo completo.
- 2026-12-20 — [x] A [consulta nacional de protestos](precos-por-faixa-e-protestos.md) inclui a data de cada título. A modalidade sem datas saiu do catálogo, das rotas de orçamento e execução e dos escopos de token.
- 2026-12-20 — [x] A [saúde dos relatórios](relatorios.md#saúde-das-fontes) identifica por produto as fontes cobertas por reserva e preserva o estado de cada origem.
- 2026-12-20 — [x] O cabeçalho da documentação pública carrega a Inter, o módulo de movimento e os controles pelo próprio host da API. A instância local do Vite preserva a configuração do site e do painel.
- 2026-12-20 — [x] A documentação usa o cabeçalho compartilhado da [landing](../../produtos/landing.md), com rotas do portal. Nos cartões estreitos, os endereços longos mantêm o fim visível em uma linha e o caminho completo na dica. O selo de procedência dos dois catálogos abre a dica para dentro do cartão.
- 2026-12-09 — [x] Destaque da documentação em subgrupos, no caminho de uso (Felipe): *Encontre os imóveis de uma pessoa* (prévia, nacional, qualificada), *Leia e certifique a matrícula* (visualização, inteiro teor, cadeia), *Acompanhe e registre* (monitor, e-Protocolo), *IPTU e processos* e *Mais certidões do registro de imóveis* (`CategoriaApi::SUBGRUPOS_DESTAQUE`, `SUBGRUPO_RESTO`). IPTU e busca nacional deixaram de abrir o destaque (decisão de 02/12); voltar é mover a linha. Texto de abertura novo; o filtro esconde o subgrupo sem card. Conferido no Chrome sem tela, claro e escuro, 1366 e 390 px.
- 2026-12-07 — [x] `documento_oficial` publicado em toda API cuja fonte entrega documento da origem (IPTU geral + 42 cidades, CNDT, CND estadual unificada, CND municipal, TJMG ×2, TRF6 ×3; antes só as 27 da CND estadual por UF), e `documento_url` nos campos de resposta delas. Helpers `comDocumentoOficial`/`comDocumentoUrl` na `EspecificacaoApiBase`, decididos pela fonte, e guarda em `DocumentoOficialTest` que varre o catálogo. Motivo: cliente de IPTU (conta 165) fez 7 consultas, 7 certidões emitidas, nenhum PDF, porque a doc não citava o parâmetro.
- 2026-12-07 — [x] `certidao-iptu` devolve `status_consulta` (`SUCESSO`, `NAO_ENCONTRADO`, `INDISPONIVEL`) como matrícula, inteiro teor e AVCB. O app do mesmo cliente lê esse campo e mostrava as certidões emitidas como "A OficialData não concluiu a solicitação". ⚠️ CNDT, CND estadual/municipal, TJMG e TRF6 também não trazem o campo; fica para outra tarefa.
- 2026-12-02 — [x] Documentação (Felipe): o destaque abre por IPTU e busca processual nacional, antes da cadeia do registro de imóveis (só na vitrine; `CategoriaApi::naOrdemDeUso`); a busca nacional ganha selo "Beta" e o preço dela (R$ 3,90 / R$ 2,90) só no desenho (`CategoriaApi::SELO_BETA_FECHADA`), com a porta fechada. Os quatro produtos do RI Digital que faltavam ganham taxa por família.
- 2026-12-02 — [x] Preço previsto nos cards das APIs fechadas (índice da doc e `/app/apis`): mesma faixa da aberta, só se cobrir o custo do provedor; cartório só com taxa decidida. [Seção](#preço-previsto-nas-apis-fechadas--02122026).
- 2026-11-26 — [x] Parágrafos da doc de cada API fora da grade (pedido do Felipe, `/docs/certidao-cadeia-dominial` e `/docs/pesquisa-previa-bens`): "Antes de integrar" era título em `<strong>` + texto corrido com `max-width: 96ch` e recuo, e terminava no meio de uma coluna; virou as mesmas `.epd-linha` de Detalhes (título | parágrafos, um `<p>` por parágrafo da spec, fio do topo na cor de dinheiro). Resumo, lead e nota deixaram de medir em `ch`: o resumo termina na 2ª das 4 colunas de `.epd-fatos`, lead e nota na 2ª das 3 de `.epd-fluxo`, e no celular ocupam tudo. Vale para os três hosts (view compartilhada). Teste no `DocsOnrSecoesCanonicasTest`; Chrome headless 1440/900/390 × claro/escuro sem rolagem lateral.
- 2026-11-24 — [x] `certidao-cadeia-dominial` (BETA, no ar 24/11 19:30): rotas próprias fora do laço genérico (`EspecificacaoRotaPropria`): `POST /v1/orcamento/…` (sem custo, `preco_sob_orcamento`), `POST /v1/consultas/…` (202, R$ 0), `POST /v1/consultas/{protocolo}/aprovar` (`{versao}`, débito único, 402 sem saldo) e `/cancelar`; o GET mostra `orcamento`. Existe só com `CONSULTAS_REGISTRADORES_CADEIA_DOMINIAL_HABILITADO` + `route:cache`. [Desenho](../../provedores/onr/cadeia-dominial.md).
- 2026-11-23 — [x] Conta 123 (Jaime/Prognum, trial Integrador até 26/11) recebia `422` "Disponível depois do primeiro depósito" no orçamento da pesquisa prévia: o saldo de teste de R$ 40 é `manual_add`, que não conta como depósito. Felipe autorizou a liberação; `advocacia.fontes_dispensa_deposito_por_conta[123]` dispensa só `pesquisa_previa_bens` e `registradores_certidao`. Saldo, preço e demais fontes seguem iguais (visualização de matrícula continua bloqueada).
- 2026-11-16 — [x] `/documentacao` (portal e `/docs` público) levava ~5 s no servidor: o índice chamava `precos()` de TODA spec para um teto que só aparece sem `PrecoVitrineApi::de()`; só a pesquisa prévia (27 UFs) custava ~2,6 s descartados. `$teto` agora só é calculado quando `$par === null` (`api_docs/index.blade.php`). Medido: render da página inteira 5,1 s → 0,3–0,6 s; 78 testes de doc/preço verdes.
- 2026-11-13 — [x] Documentação das três APIs do registro de imóveis com as MESMAS seções e nomes (pedido do Felipe): matrícula e inteiro teor ganham "Testar no Postman, passo a passo" (partial compartilhado, corpo de `exemploRequisicao()`) e trocam "Preço" por "Preço por UF", na mesma grade da pesquisa prévia. A referência por UF sai de `EspecificacaoRiDigital::precosReferenciaPorUf()` (menor emolumento medido na UF em `EmolumentosOnr` + execução + taxa avulsa, via `PrecoOnr::detalhar`); `precos()` segue `BR` e o menor valor da grade é o piso do card. UF sem medição aparece como "Sem referência" (inteiro teor: AC, CE, MA, RR). Índice lateral ganha "Orçamento". Conferido claro/escuro, 1440/390 px; `DocsOnrSecoesCanonicasTest`.

- 2026-11-12 — [x] Telas de cartões da documentação em largura total (pedido do Felipe): no portal, `main.portal-content--larga` tira o teto de 1370px em `/documentacao`, `/documentacao/{slug}` e `/catalogo*` (o guia mantém a medida de leitura); na doc pública, `.docs-repaint main … > .w-full` e `.docs-aviso` perdem o `--doc-largura` (1320px) e ficam só com a goteira. O cabeçalho do host segue centralizado. Conferido 2560/1440/390 px, claro/escuro, sem rolagem horizontal.

- 2026-11-12 — [x] Cartões da referência (`api_docs/index.blade.php`, pública e portal) com marca oficial do órgão: logo de `orgaos.marcas` via `$spec->orgao()['logo']` e, nas 27 `cnd-estadual-{uf}`, o brasão do estado (`EspecificacaoCndEstadualPorUfBase::orgao()` → `MarcaCnd`, que também passa a aparecer no cabeçalho da página de contrato). Registro de Imóveis leva o símbolo do ONR na API e no `/apis` público (`RegistroImoveisApresentacao::marcaApi()`, aplicado no `CatalogoApiService::enriquecer()`; o nome segue "Registro de Imóveis" e a tela de consulta segue com `marca()`, sem logo). Sem marca, a placa de sigla `x-marca-fonte`, igual ao `/apis`: CND estadual unificada, CND municipal e a busca nacional. Ladrilho branco nos dois temas; conferido em desktop/celular claro/escuro; 5 testes em `CatalogoApiProcedenciaTest`.

- 2026-10-17 — [x] [Webhook e KPIs do portal](area-isolada.md#webhook-restrito-e-kpis-compactos--17102026): selo lateral canônico, tela só para ator admin (403 para cliente/membro) e cards de resumo ~22% menores no desktop. 25 testes/227 asserções, Pint e quatro larguras nos dois temas; sem consulta paga nem entrega externa.

- 2026-10-17 — [x] Login e transição dos espaços corrigidos: plataforma como entrada comum, animação discreta e fallback manual; 69 testes/411 asserções e revisão desktop/celular claro/escuro aprovados, sem consulta paga.

- 2026-10-16 — [x] [Header canônico e encaixe com a sidebar](area-isolada.md#encontro-entre-header-e-sidebar--16102026): mesmos partials nos dois espaços, faixa de 64 px com borda alinhada à marca; aviso abaixo, saldo/cota do dono e avatar do ator. 43 testes/288 asserções; desktop/mobile claro/escuro e teclado conferidos, sem chamada paga.

- 2026-10-16 — [x] [Casca compartilhada do portal](area-isolada.md#casca-compartilhada-com-o-portal-api--16102026): header/sidebar canônicos nos dois espaços, menu por rotas da API, ícone SVG de terminal e paleta verde da documentação em CSS único; drawer/rail pelo mesmo `layout.js`, com foco/Escape/breakpoint. 42 testes/251 asserções; Chromium em quatro larguras e dois temas, sem chamada paga.

- 2026-10-16 — [x] [Portal API](area-isolada.md) aprovado e publicado na raiz de `api.oficialdata.com.br`, com sessão de uso único entre hosts, menu próprio, preferência por ator, visão geral, tokens/catálogo reutilizados, chamadas líquidas e saldo/extrato compartilhado. **Espaço API** separado dos ícones no desktop; sem botão no header móvel, com acesso pelo menu lateral. 54 testes/307 asserções direcionados aprovados; sem consulta paga, webhook ou envio ao José.

- 2026-10-16 — [x] [Especificação/plano do espaço API](area-isolada.md) preparados, aguardando aprovação antes da interface. Exemplo automático trocado de CNDT para Visualização de Matrícula: 5 testes/25 asserções e Pint aprovados; arquivo/dependências alheios ainda não versionados, preservados fora deste commit. Suíte API: 266 passaram, 1 ignorado, 2 falhas de preço em `ConsultaApiTest` (CND Federal já conhecida; taxa ONR passou ao repetir isoladamente: 1 teste/1 asserção). Portfólio comercial sem commit preservado; aviso ao José preparado, sem envio.

- 2026-10-16 — [x] **Token sem escolha de API** (`consultas:todas`; `EscoposApi::permite()` na porta, no acompanhamento e no download; token antigo de escopo único segue valendo) — sai o "Editar APIs" do mesmo dia; 4 tokens de prod migrados. **Inteiro teor e CNDT só para admin** (`somenteAdmin()` + `CatalogoApisProprias::roteavel/abertaPara`): rota existe, cliente toma 404 e vê "em breve". **Retomar (Codex):** (1) `tests/Feature/Api/ExemplosIntegracaoApiTest.php` (outra sessão, não commitado) usa a CNDT como API aberta — trocar por `EspecificacaoRegistradoresMatricula`; (2) área de API isolada: rascunho aprovado em https://claude.ai/artifact/AeVtgEqBcHFvhPTZRinmy2 (mesmo login, menu próprio: visão geral, APIs, tokens, chamadas, webhook, saldo, docs) — falta spec e plano; (3) `reports/portfolio-comercial.blade.php` ainda fala em "duas portas de acesso"; (4) `ConsultaApiTest` "cobra a escada do plano" falha antes desta frente (preço da tela da `cnd_federal`).

- 2026-10-16 — [x] Exemplos automáticos Node.js/PHP-Laravel nas APIs abertas e guia; persistência antes do POST, repetição após timeout, GET por protocolo, trava, prazo e dados conferidos em testes locais, sem chamadas externas. CNDT/Postman/erro de header orientam automação em vez de copiar chave.

- 2026-10-16 — [x] Webhook desativado no despacho, job e gestão, inclusive nos testes; tokens/guia mostram Em breve. 28 testes locais/139 asserções aprovados, sem habilitação nem envio. Removido import duplicado de `MatriculaCopiaLeitura` que impedia o bootstrap dos testes.

- 2026-10-16 — [x] Doc da CNDT explica que `Idempotency-Key` é gerada pelo integrador, separada do token: exemplos JavaScript/Laravel, envio em Headers, repetição com mesmo JSON por 24 h e chave nova por pedido. Contrato de execução preservado.

- 2026-10-16 — [x] **Acesso só pela liberação manual** (sem plano nem R$ 500; `AcessoApi`), **cota do plano vale pela API** em toda fonte ordinária (R$ 0 dentro dela; `ExecutarLoteAvulsoService` e orçamento), **Gratuito a R$ 0,30** (sem o piso de R$ 1,00 no canal; sensível mantém). Tela, guia público, proposta em PDF e admin reescritos; `api.deposito_minimo` e `AcessoApi::depositado()` removidos. Conta 53 (sem plano, já liberada) passou a ter acesso.

- 2026-10-16 — [x] **Editar APIs** de um token existente em `/app/apis/tokens` (sem trocar o segredo, trilha `api_token_escopos_alterados`) — [spec §8](tela-tokens.md#8-editar-as-apis-de-um-token--2026-10-16). CNDT publicada em produção e provada no lote 982: `202` → `200` em ~18 s, v1 completo, PDF `application/pdf`, R$ 0,30 debitados, replay idempotente sem novo lote.

- 2026-10-16 — [x] Preço padrão da API **R$ 0,30** (era R$ 0,40), como piso: toda chamada paga a operação uma vez — gasta 1 da cota (cartório na cota = só emolumento) ou paga ≥ R$ 0,30 de parte nossa. Doc publica preço de toda API aberta. **CNDT aberta** (`/v1/consultas/cndt`, beta) para a conta 86: resposta no v1 do DTO (antes a doc publicava v1 e `documento`, e a entrega seria o bloco da tela com caminho de disco), `cpf_cnpj` + `Idempotency-Key`; `arquivo_path`/`arquivo_rpa` fora de toda resposta. [Contrato](../../provedores/tst/cndt.md#api-pública-post-v1consultascndt--aberta-em-2026-10-16-beta).

- 2026-10-16 — [x] [Playbook de operação](playbook-operacao.md) escrito a partir dos lotes 974–977: acompanhamento, triagem, dinheiro, publicação e matrícula.

- 2026-10-16 — [x] Visualização de matrícula pronta para as contas habilitadas (#1, #79, #86; sem gate por fonte além do acesso à API). Ponta a ponta no lote 976: protocolo em 82 s, documento em 3 min 8 s, débito = emolumento. Resolvidas: listagem ONR com filtro da sessão (imagem `onr-za`), captcha em corrida 2Captcha × CapSolver, ambíguo nunca afirma "nada protocolado", preço líquido do ledger na entrega tardia, sem sonda paga `info-conta` no caminho próprio, sem `cadastro` em API endereçada pelo imóvel, exemplos do OpenAPI (envelope aninhado → resultado real; `202` do POST com exemplo). Tempos e notas na doc pública da matrícula.

- 2026-10-16 — [x] Relatório de integração (protocolo 974, `oficialdata-api-tests/RELATORIO-API.md`) conferido. A "cobrança sem envio" não procede: estorno automático em 29 s (`credit_transactions` #898). Corrigidos: `code` fora de 6xx (robô próprio grava `0`) vira o da classe (`retry` → 615, demais → 601) e `errors` passa a dizer quando o valor voltou ao saldo; OpenAPI ganhou `402`, o `200` de recusa sem cobrança no POST, a regra "HTTP 200 = terminou, `code` diz o desfecho" no acompanhamento e no `/documento` (conferir `Content-Type`), e o orçamento deixou de se dizer obrigatório. HTTP 200 + 6xx e a ausência de CORS seguem por decisão (Invariante 2; token não vai a navegador).

- 2026-10-16 — [x] Tela de tokens redesenhada e token visível de novo sob senha ([spec](tela-tokens.md)); 35 testes da tela/revelar verdes, claro/escuro × desktop/celular conferidos. Os 2 tokens de prod são anteriores e só têm hash.
- 2026-10-20 — [x] **CAR imóvel aberta** (`/v1/consultas/car-imovel`, beta): a fonte saiu da revenda para o WFS público do SICAR e `integravel()` segue o provider (volta à InfoSimples fecha a porta). Primeira API com preço próprio de canal: `api.precos_por_fonte`, R$ 2,99, nunca abaixo do piso; assinante gasta 1 da cota (CAR é ordinária). Entrega o polígono GeoJSON. Demonstrativo do CAR entra quando sair da InfoSimples. [Contrato](../../provedores/sicar/README.md).
- 2026-10-20 — [x] **CAR demonstrativo aberta** (`/v1/consultas/car-demonstrativo`, beta, R$ 2,99): a fonte saiu da InfoSimples para o car.gov.br + reCAPTCHA v2 nosso. Exemplo de resposta é o demonstrativo real de Araçuaí/MG; o passivo segue o sinal do SICAR (negativo = passivo).
- 2026-10-20 — [x] Doc de API com preço único (`BR`) deixa de publicar "a partir de… varia por UF", a grade Mais barata/Mediana/Mais cara e o texto de emolumento de cartório (afetava CAR, CNDT e TJGO). Validado na doc pública em claro/escuro × desktop/celular. Nota de tempo do demonstrativo do CAR (reCAPTCHA, 95 s medidos).
- 2026-10-27 — [x] **Documentação pública sem `Idempotency-Key`**: guia, página de cada API, OpenAPI, resposta do orçamento (sem o bloco `idempotencia`) e mensagens de `429` deixam de citar o cabeçalho; o servidor segue aceitando. Trava: `DocsSemIdempotencyKeyTest`.
- 2026-10-27 — [x] **Cartório na cota com taxa por degrau** escrito no guia (`/guia`, seção Preços), no PDF de preços, na vitrine `/app/apis` e na nota da Pesquisa Prévia, numa frase única gerada da config (`PrecoOnr::textoTaxasNaCota`). Trava: `DocsTaxaNaCotaTest`.

- 2026-10-14 — [x] Preços indefinidos retirados da apresentação do TJGO e das APIs em preparação, incluindo fichas/doc pública e PDF; serviços de imóveis preservados. Escopo confirmado pelo Felipe: apenas apresentação, sem alterar cobrança. Oito testes e Chromium claro/escuro desktop/celular aprovados.

- 2026-10-14 — [x] `/app/apis` destaca Criar/Gerenciar token, acesso por depósitos/piloto e limites atuais; preços da conta responsável e documentos desde, com atalhos diretos em `/apis` e na documentação pública. Testes de acesso e Chromium desktop/celular claro/escuro aprovados, incluindo SPA/Voltar; sem credencial ou consulta paga criada.

- 2026-10-14 — [x] Proposta da API concluída com comando, dados do sistema e PDF José Vitor revisado em seis páginas; cinco testes (14 assertions) e Pint aprovados, sem chamadas externas, gasto ou envio. Relação de certidões usa disponibilidade comercial e preserva PF/PJ e comarca; Empresarial apresentado como acordo negociado.

- **2026-10-10** — [x] `/apis` ganhou CTA destacado “Acessar portal da API” no hero, apontando para a documentação pública via `Marca::urlApi`; memória do catálogo corrigida quanto aos endpoints existentes. Navegação real conferida nos temas claro/escuro em desktop e celular: HTTP 200, destino correto, foco visível e sem overflow.

- 2026-10-10 — [x] Apresentação comercial neutra dos serviços registrais: textos, erros antigos/novos, logos, monogramas e IDs de cobertura sem marca ONR/RI Digital. Slugs públicos do catálogo neutros, com redirecionamento dos antigos; chaves internas e documentos oficiais/provas preservados. Testes direcionados e revisão pública desktop/celular claro/escuro, sem chamada paga.

- 2026-10-10 — [x] A pedido explícito do usuário, PDF final e orientação de token/uso/rate limit enviados a Marvin pelo `AvisoWhatsappService`/Evolution, conversa33; mensagens333 (documento) e334 (texto), ambas `delivery_ack`. Texto explica apenas Pesquisa Prévia liberada em beta, demais serviços em desenvolvimento nesta oferta, uma UF/pedido, 60req/min/token e polling sem nova cobrança. Recibo privado em `assets-privados/comercial/propostas-historicas/marvin/MARVIN__Marvin-WhatsApp-envio-2026-10-10.json`; sem criar token ou consulta.

- 2026-10-10 — [x] PDF Marvin inclui Inteiro Teor no mesmo padrão da Visualização: seis páginas, aviso de desenvolvimento na capa, mapa combinado das três APIs e página própria com totais desde por UF. Taxa R$10 + execução nos preços de referência; AC/CE/MA/RR “Sob orçamento”, sem inventar preço. Capa, mapa e tabela revisados, URLs mantidas; nenhum gate/tarifa/conector alterado.

- 2026-10-10 — [x] PDF Marvin ampliado para cinco páginas em `assets-privados/comercial/propostas-historicas/marvin/MARVIN__APIs-Imoveis-Marvin-Cobertura-e-Precos-2026-10-10.pdf` (HTML ao lado): mapa combinado com hachura para Visualização, página de totais “desde” por UF, aviso na capa e tabela de que a Visualização não está pronta para integração nesta oferta. Pesquisa Prévia continua uma UF/pedido, sem multiestado. Página final com 60 req/min/token, capacidade publicada ~50/h na origem (sem SLA), idempotência 24h, histórico/espera interna e exemplo resumido HTTP200/code200 fictício. Cinco páginas A4 revisadas sem cortes, links preservados; nenhuma tarifa, gate ou conector alterado.

- 2026-10-10 — Revisão final do PDF Marvin: capa “Serviço de APIs” com selo discreto “Em beta”; tabela mostra somente UF, estado e preço total (coluna de emolumento removida). Três páginas A4 revisadas, sem alterar tarifas.

- 2026-10-10 — [x] Material Marvin simplificado conforme revisão: `assets-privados/comercial/propostas-historicas/marvin/MARVIN__Pesquisa-Previa-Marvin-Cobertura-e-Precos-2026-10-10.pdf` (HTML ao lado), três páginas A4 com capa padrão de parecer (“Para Marvin”, agradecimento curto, beta), mapa das 26 UFs vendáveis/MA indisponível, tabela completa emolumento + R$5 e URLs visíveis/clicáveis. Sem código na apresentação, tarifas ou acesso alterados; preços extraídos do catálogo efetivo da conta e revisão visual sem cortes.

- 2026-10-10 — [x] Guia PDF para Marvin/NSIGHTS criado em `assets-privados/comercial/propostas-historicas/marvin/MARVIN__Guia-API-Pesquisa-Previa-Marvin-NSIGHTS-2026-10-10.pdf` (HTML ao lado), inspirado na proposta Brasil Salomão: quatro páginas A4 verticais, apenas Pesquisa Prévia, taxa R$5, exemplos SP/MS/RJ conferidos no catálogo da conta e fluxo token/orçamento/POST/GET. Revisão visual e links HTTP200; sem novas faixas, mudanças de cobrança ou chamadas pagas. Mensagem WhatsApp preparada em TXT ao lado, sem envio.

- 2026-10-09 — Taxas fixas ONR R$5/10/15 aplicadas, documentação/PDF atualizados e condições comerciais congeladas; tabela web por plano e cobertura Comercial registradas no README ONR.



- **2026-10-05** — [x] PDF comercial público em `https://api.oficialdata.com.br/docs/precos.pdf`, com link na documentação, preços derivados das specs públicas, abrangência e disponibilidade de integração. Margem padrão ONR do canal API alterada para 20% sobre o repasse; assinatura Corporativo e acordos vigentes preservam sua precedência. Download regenerado a cada pedido, sem chamadas à origem; orçamento com alvo real continua sendo a referência da conta.

- **2026-09-09** — **Copy da doc reescrita para leitor dev: direto e imperativo.** As páginas da API (`autenticado/apis/doc.blade.php`, `api_docs/guia.blade.php`, `api_docs/index.blade.php`), o painel de cobertura da prévia e os textos da `EspecificacaoPesquisaPreviaBens` traziam a JUSTIFICATIVA da decisão onde cabia a instrução ("falhar fechado é melhor do que virar surpresa na fatura", "um número chutado aqui viraria SLA que ninguém verificou", "a pegadinha do estorno"). Racional de engenharia vira comentário de código; a copy diz o que fazer. A UF sem preço agora fecha com o comando — o orçamento responde `disponivel: false`, não dispare o POST. Nenhum contrato mudou.

- **2026-09-09** — Trial agora concede o Corporativo por 30 dias com R$ 20 desde o cadastro, incluindo permissão de API (mantida a liberação manual). Usuário 574 (conta 53): liberação manual e trial aplicados por CLI com trilha em `account_activity_logs`; plano efetivo Corporativo, saldo R$ 20, vencimento 2026-10-09 17:30:15 UTC e `AcessoApi::liberado() = true`. Nenhum token ou consulta paga criado.
- **2026-10-08** — **Piloto por conta** (`api.piloto_contas`: `account_id => último dia`): dispensa só o gate de plano até a data; liberação manual continua exigida e a conta mantém plano e preços (acordo personalizado trocava a tabela inteira — 313 preços na conta 79). Conta 79 até 2026-11-07. Pesquisa Prévia: `nome` **obrigatório para CPF** (o ONR exige; 422 antes de cobrar); CNPJ sem nome usa a razão social da Receita. 1ª chamada paga ponta a ponta: lote 900.

- **2026-09-05** — **Dark mode liberado para todos no host da API, sem abrir no restante da
  plataforma.** O gate canônico (`Marca::requisicaoNoHostApi`) reconhece o domínio configurado em
  `API_URL`; em `/docs`, `/guia` e `/docs/{slug}`, qualquer visitante passa a resolver preferência
  salva/sistema e recebe o alternador funcional. No domínio principal, usuário não admin continua
  travado no tema claro durante a liberação assistida. Teste cobre os dois hosts.

- **2026-09-01** — **A porta passou a abrir uma conta por vez.** Plano pago virou condição
  necessária e não suficiente: `accounts.api_liberada_em` (+ `api_liberada_por`) nasce `NULL`, e o
  gate de maturidade `App\Support\AcessoApi` compõe os dois motivos com mensagens DIFERENTES —
  quem não assinou é mandado para `/app/planos`, quem assinou e espera liberação é mandado para o
  suporte (mandar o cliente do Corporativo "assinar de novo" seria o pior beco possível). O gate
  cobre a porta `/v1/*` (403 antes de qualquer efeito: não chama origem, não debita, não
  protocola), a emissão no `TokenApiService`, a tela `/app/apis/tokens`, a aba de conta, o Ctrl+K e
  a chamada para a ação no marketplace. Operador libera em `/app/admin/usuarios/{id}` com motivo
  (`liberar_api` / `revogar_acesso_api` na trilha administrativa). Interruptor da abertura geral:
  `API_LIBERACAO_MANUAL=false`. 7 testes novos em `tests/Feature/Api/AcessoManualApiTest.php`
  (147 na suíte), e o teste de onboarding do parceiro passou a exigir os DOIS passos.

- **2026-09-01** — **Tokens e gestão da API passaram a exigir assinatura ativa Essencial ou
  superior.** Capability `api_tokens` fica desligada no Gratuito e ligada nos cinco tiers pagos;
  trial não a sobrepõe. O gate cobre emissão no serviço, tela/webhook/revogação no controller,
  atalhos de navegação e autenticação de toda rota `/v1/*`. Token de conta que cancela ou faz
  downgrade não é apagado: fica dormente e recebe `403` sem cobrança até a assinatura voltar.
  Testes cobrem Gratuito com trial, Essencial, cancelamento e token pré-existente.

- **2026-09-01** — **A coluna de leitura tinha 486px, e o nível da nota gritava seis vezes.** Dois
  acabamentos na página de fonte, depois do tema escuro: (1) a casca inteira passou a ler
  `--doc-largura` e subiu de 1180 para **1320px** — a mesma linha carrega índice (190) + prosa +
  painel de código (~360), e a 1180 sobravam **486px medidos** para o texto, espremido entre duas
  colunas de serviço; agora são **626px**, com cabeçalho, faixa de aviso, rodapé e guia lendo a
  mesma medida. (2) O nível de cada nota deixou de ser crachá preenchido em cada cartão e virou
  **título de grupo**, com o rótulo dizendo a consequência (`Custa dinheiro se você ignorar`,
  `Vale saber antes de integrar`, `Contexto`) em vez do jargão de severidade. O placar do cabeçalho
  saiu junto: a contagem agora está no título do grupo, que é onde ela é usada.
  ⚠️ **Duas armadilhas atropeladas no caminho, ambas em produção:** o `xl:grid-cols-[…380px]`
  trocado por um valor arbitrário NOVO não existe no CSS servido (`public/build/` é buildado, não
  gerado em runtime) — a grade caiu para uma coluna e o painel de código desceu para o fim da
  página, **sem erro nenhum**; e `[$faixa, $rotuloGrupo] = …` sobrescreveu o closure `$rotuloGrupo`
  que já rotulava bloco de campo 200 linhas abaixo, derrubando `/docs/{slug}` em 500 por ~2 min.
  Nome de variável em view longa se confere antes, não depois.

- **2026-09-01** — **O tema escuro da doc pública tinha meia paleta.** `api.oficialdata.com.br`
  ganhou tema claro/escuro, mas a página de cada fonte (`autenticado/apis/doc.blade.php`) é a MESMA
  view da área logada e carregava dezenas de cores fixas do DANFE — chip creme `#fffbeb`, faixa
  `#f8fafc`, azul de ação `#1e4679`. Repintadas só as classes NEUTRAS do Tailwind, o resultado no
  escuro era texto cinza-claro sobre caixa creme: ilegível de verdade nas linhas de alerta e no
  cabeçalho de cada bloco de campos.
  **A regra agora:** cor de significado sai da view como `var(--api-*, #hex-do-DANFE)` — a área
  logada não declara token nenhum e continua idêntica; o host da doc declara os `--api-*` em
  `api_docs/partials/estilo.blade.php` e a mesma peça sai na paleta do documento, clara ou escura.
  Cor NOVA na view compartilhada nasce por esse par, nunca por hex solto.
  Junto vieram quatro defeitos que só apareciam olhando a página renderizada: (1) a regra de
  largura mirava `main > .w-full`, que a página de fonte não tem (ela embrulha tudo num
  `min-h-screen`) — o conteúdo corria até a borda da tela enquanto a faixa de aviso ficava em
  1180px, e as goteiras não batiam; (2) `divide-*` e `ring-*` não são pintados por `border-color`
  e ficaram fora da repintura, riscando o escuro com o cinza do Tailwind; (3) `.docs-repaint
  .bg-white` (0,2,0) vencia o `lg:bg-transparent` (0,1,0) do índice lateral — media query não soma
  especificidade — e no desktop ele reaparecia como um cartão vazio; (4) o ladrilho da marca do
  órgão ficava escuro sob um brasão de tinta escura. Também saíram os `**negrito**` que vazavam
  literais em `/docs/certidao-inteiro-teor` e `/docs/visualizacao-matricula`: o dialeto das specs
  tem crase e 🔴, não markdown.

- **2026-08-31** — **A doc publicava um contrato que o endpoint não entregava.** `data[0]` achatado
  (as specs publicam na raiz), `EM_EMISSAO` respondendo `202` em vez de `200` — a certidão de
  inteiro teor fecha o lote horas antes de o cartório entregar —, `INDISPONIVEL` virando `615` sem
  cobrança, `Idempotency-Key` como cabeçalho na Pesquisa Prévia, `timeout` fantasma removido e o
  orçamento montando o alvo pelo mesmo `CamposDeAlvo` da execução. 6 testes novos (123).
  Detalhe em [`padrao-de-implementacao.md`](padrao-de-implementacao.md).

- **2026-08-31** — **O token perdeu o `{id}|` e o card virou campo de senha.** A credencial saía como
  `5|od_tMGsn…`: o id da linha em texto claro na frente, o `|` obrigando aspas em shell e YAML, e o
  prefixo de scanner de segredo enterrado no meio da string em vez de ancorado no começo.
  `TokenApiService` passa a entregar só o corpo — `findToken()` do Sanctum aceita as duas formas, e
  **token antigo continua autenticando**, com teste que prova os dois ramos. Na tela, o segredo nasce
  mascarado com botão de revelar (`x-segredo-revelavel`, usado também pelo segredo do webhook) porque
  esta página é aberta em compartilhamento de tela; copiar lê o atributo e não obriga a revelar.
  ⛔ **Guardar o texto em claro cifrado, para revelar depois, foi levantado e RECUSADO**: dump do
  banco + `APP_KEY` viraria um cofre de credenciais vivas de todos os clientes, e é a mesma razão
  pela qual GitHub, Stripe e AWS mostram o segredo uma vez só. O banco segue com o SHA-256. 111 testes na suíte de API.
- **2026-08-31** — **A tela de tokens deixou de ser um formulário cru.** Quatro defeitos, não só
  estética: (1) o `<input type="date">` da validade pedia **`mm/dd/yyyy`** — o Chrome monta o
  formato pela língua do NAVEGADOR e ignora o `lang="pt-BR"`, medido no `<html>` e no próprio input
  —, então virou texto mascarado `DD/MM/AAAA` lido por `DataBr::parse` (ISO segue aceito); (2) o
  `curl` da tela de documentação apontava para `https://api.oficialdata.com.br`, que resolve mas
  **não tem certificado válido** — o integrador morria no handshake antes do `401`; agora sai de
  `config('app.url')`, e `https://oficialdata.com.br/v1/token` devolve `401` como manda o smoke;
  (3) `last_used_at` era impresso com `format()` cru, ou seja em **UTC** — passou por `HoraBr`;
  (4) 16 checkboxes na mesma grade, 13 deles desabilitados, afogavam as 3 APIs que dá para marcar —
  as em construção viraram lista recolhida com link para a doc, e as disponíveis viraram card
  selecionável (borda navy + selo, checkbox em `visually-hidden` com fallback `@supports`).
  Também: `Nunca`/`Sem prazo`/`Expirado`/`Últimos 30 dias` capitalizados, atalhos de validade
  (30/90/365/sem prazo) com eco em dias, chips de escopo com nome de gente em vez do slug cru,
  card "Testar o token" com o `GET /v1/token` pronto para colar, e o consumo — que era um card
  vazio no topo para quem acabou de chegar — desceu para o fim. 117 testes.

- **2026-08-29** — **Catálogo de 1 para 14 specs.** 13 cards publicados em `/app/apis` (TJMG cível e
  criminal, CND estadual MG, CND municipal direta, CETESB licenciamento, áreas contaminadas, SIAM-MG,
  participação societária e as 5 investigativas), todos `em-construcao` e **nenhum com endpoint**.
  Três mudanças estruturais no caminho: `EspecificacaoApiBase` (os seis métodos sem decisão dentro,
  que a primeira spec repetia à mão), `integravel()` separando card de rota nos dois controllers e na
  geração de rotas, e `EscoposApi` passando a emitir escopo de fonte sensível — marcado como tal —
  com `finalidade` obrigatória cobrada no endpoint. 7 testes novos, 69 na suíte de API.
- **2026-08-21 (Fase 1)** — Autenticação implementada: token da CONTA com escopo por fonte, emissão
  e revogação em `/app/apis/tokens`, introspecção em `GET /v1/token`, 26 testes. Detalhe e as duas
  armadilhas do dia (`sanctum.guard` default e vendor-na-imagem × código-em-bind-mount) em
  [`padrao-de-implementacao.md`](padrao-de-implementacao.md).
- **2026-08-21** — Diretório indexado. `/apis` no ar; spec do contrato comercial e Fase 9 do
  playbook escritas. Nenhuma rota de API de consulta criada.

- **2026-09-09** — [x] Campo de espera renomeado para `intervalo_consulta_segundos` na execução, acompanhamento, specs e OpenAPI. Documentação de Pesquisa Prévia com roteiro Postman, cobrança por pedido e distinção entre protocolo de acompanhamento e protocolo ONR. 72 testes passaram, Pint aprovado e documentação/OpenAPI HTTP 200 em produção. Coleção sem token em `/root/oficialdata-postman/pesquisa-previa-bens.postman_collection.json`; primeiro teste pago fica para o usuário.

## Condições comerciais por conta (2026-09-10)

- [x] 2026-10-05: regressão ONR por volume mensal e percentual somente no emolumento validados nos limites de 250/500, exclusão de estornos integrais e virada mensal. Suíte dirigida: 46 testes passaram; persiste a falha anterior `ConsultaApiTest` na expectativa de custo de `cade_processos` (0,00 versus 0,24), alheia ao ONR. PDF público HTTP 200; header inspecionado em 320 e 390px.

- [x] API respeita acordo personalizado vigente (cortesia, custo ou preço fixo por fonte) e piso de
  R$ 1 para fontes pagas/sensíveis sem acordo ou assinatura Corporativo. Sem acordo ou assinatura Corporativo, fontes próprias não sensíveis conservam o preço do canal. A assinatura Corporativo cobra custo real também na API, inclusive zero nas fontes próprias sem custo.
- 2026-09-10 — Testes de preço de canal e acordo misto cobrem a precedência das condições individuais.

- 2026-10-10 — Fixadas taxas API 5/10/15 e tela 15/20/25; removido desconto por volume do código e memória operacional. Proposta já enviada permanece registro histórico, não tabela vigente.

- 2026-10-10 — [x] Frontend alinhado às taxas fixas API 5/10/15 e tela 15/20/25: admin sem desconto/isenção automática, regras compartilhadas de planos com valores de config, consumo sem promessa de faixa por volume, guia com trial de 7 dias aprovado sem saldo. 25 testes da tabela/admin e planos vigentes aprovados; suítes de admin geral e consumo aprovadas. Cinco expectativas antigas em PlanosViewTest divergem da oferta vigente (cotas, cards, armazenamento e API).

- 2026-10-13 — Contrato TJGO corrigido para campos diretamente em `data[0]`, incluindo paginação; três testes/29 asserções. Revisão visual da view renderizada em desktop/celular claro/escuro com Inter e sem overflow; navegação SPA completa não exercitada.


- 2026-11-02 — CND estadual em manutenção: conferência do original/identidade para
  GO/BA/MS/MT/MA; conta comum privada validou quatro PDFs reais, MS falhou sem documento
  e estornou. 154 testes PHP/1329 asserções e72Node; fila/isolamento/replay/falhas cobertos.
  [Contrato e pendências](cnd-estadual.md).
  Gates novos fechados e abertura conjunta; sem mudança de condições comerciais.


- 2026-11-03 — CND estadual: OCR CapSolver selecionável sóAPI MS/MA sem cascata/padrão
  alterado; diagnóstico MS localizou recusa de captcha antes de emissão em um ato autorizado,
  semPDF/estornado.181PHP/1440asserções/73Node; gates novos fechados e pendências preservadas
  no [contrato](cnd-estadual.md).


- 2026-11-03 — MA nativa e DF concluíram cadeia API em conta comum/banco/fila privados,
  originais e identidade/datas/escopo conferidos, isolamento/replay sem ato extra. DF3020
  isolado noCJF, gate fechado/URL produção vazia; demais desfechos/capacidade/equivalência
  pendentes.197PHP/1597asserções/78Node. [Contrato](cnd-estadual.md).


### Continuidade estadual03/11,03:58

GO/BA/MT: provas privadas com conta comum reconferidas, sem novas emissões; lote local20
porUF valida teto5emvoo/pressão429sem débito extra e arquivo/download, sem medir capacidade
da origem. MS: tentativa pareada aceitouOCR/sessão e Emissaook, mas Imprimir302 semPDF;
API devolveu615/estorno privado, sem repetir. CapturaDOWNLOAD sanitizada/teste local prontos.
DF/MA têm saúde passiva no timer existente, distinguindo processo/GET/últimoPDFprivado,
sem canário emissor. API pública/gates novos continuam em manutenção, abertura conjunta.
[Matriz e pendências27UFs](../../provedores/sefaz-estaduais/portais-uf.md#matriz-atual-das-27-ufs).

### CND estadual — AM e recuperaçãoMS,03/11,21h55

AM integrado emmanutenção: provider/fila/RPA3021/arquivo privado eAPI conta comum, com
HTMLoficial original ePDF como`impressao_derivada`. `documento_url` baixa a impressão;
`documento_original_url` usa o mesmo endpoint com`?formato=original`, autenticação/isolamento
da conta e anexoHTML seguro. Idempotência/replay não emitem; recuperação interna só lê
arquivos da mesma intenção. Terceiro real e equivalência negativa histórica conferidos;
capacidade/disponibilidade sustentadas e outrosdesfechos permanecem pendentes.
MSnova intenção validada por recuperação realGET earquivo/API; auditorias posteriores são
replayslocais, sótentativa antiga indeterminada. Gates/APIpública continuam fechados;
nenhuma alteração comercial. Autoridade eprovas nos[órgãos](../../provedores/sefaz-estaduais/README.md).

### CND estadual — CE,03/11,22h40

CE usa o mesmo contrato HTML original/PDF derivado deAM, comoriginalUTF-8. Provider/recuperação
internos/arquivo privado e formatos autenticados implementados. Protocolo9900000000003 deconta
comum entregou o documento realpreexistente por recuperaçãoRPA, com hashes/isolamento/replay;
ato anterior não vira emissão nova dojob ou checkpoint API pré-emissão. Gate/URLglobal/abertura
conjunta preservados; emissãoRPA 3023 desabilitada. Escopo CADINE, capacidade/origem/primeira
emissão viaAPI e outros desfechos seguem nos[contrato/ledgerCE](../../provedores/sefaz-ce/README.md).

ComplementoCE22h55: primeira emissão **nova** pelo job/API foi comprovada em conta comum,
protocolo9900000000004, reserva pré-POST e uma operação nativa/RPA temporário encerrado.
HTML original ePDF derivado privados/downloads200, outra conta404/replay/conflito/recuperação
local conferidos. Essa lacuna não permanece aberta; terceiros/desfechos/capacidade/monitor
funcional e decisão conjunta continuam pendentes. Gates/URLglobal/emissão permanente fechados.

### CND estadual — CE terceiro e AL por recuperação,03/11,23h50

CE9900000000005/terceiro autorizado teve emissão nativa/HTMLoriginal/PDFderivado e isolamento
conferidos. Monitorpassivo5min verifica arquivos+hash+identidade deintenções validadas, além
processo/GET público eidade daúltimaemissão; sem canário emissor.
AL9900000000006/contacomum entrega ooriginalcapturado porrecuperaçãoRPA→provider→arquivo→PDF200,
outra conta404/replay/conflito/ledger/fila0; esseato é anterior aoprotocolo, não emissão pelojob.
A integração deentrega existe; novaorquestração declassificador/emissor nummesmo pedidoAPI
permanece pendente, bemcomoterceiros/desfechos/escala. Gates/URLglobalALvazios/abertura conjunta.


Continuidade04/11 — CND estadualSC adicionada com gate fechado e URLglobal vazia. Conta comum
privada comprovou orçamento/aceite/fila/RPA/arquivo/download por reuso do original260140514066776,
com404 para outra conta, replay sem novoledger e422 emconflito. Não é emissão nativa pelojob.
AL tem orquestração integrada/checkpoint cifrado e recuperação exclusiva, mas as provas novas
não passaram pelo captcha dentro do limite; não declarar homologação funcional por testes.
41Node/10PHP/86verificações, sem abertura comercial ou alteração de preços/cotas.

## Preço da documentação: avulso × assinante, taxa de cartório — 11/11/2026

Pedido do Felipe, a partir de um lead integrador que leu "R$ 54,20" no cartão do inteiro teor como o
nosso preço. O índice (`api_docs.index`) e a página de contrato (`autenticado.apis.doc`), nas duas
portas (pública e portal logado), passam a publicar **dois números lado a lado**: avulso e assinante
do Integrador (o mesmo do piloto de 15 dias). Nas três APIs do registro de imóveis o número é a
**taxa da requisição** (29,90/29,90/39,90 × 2,90/3,90/4,90 desde 25/11/2026), com "+ emolumento do cartório" à parte;
o total por UF segue na grade da pesquisa prévia, rotulado como total no avulso.

- Fonte única: `App\Support\Api\PrecoVitrineApi::de($spec)`, que lê `PrecoOnr::taxaAvulsaApi`,
  `planos.integradores.integrador.taxas` e `FaixaPrecoApi::precoDoDegrau()`. É vitrine, não cobra.
  Devolve `null` quando o avulso calculado não bate com `precos()` da spec (ex.: `cnd-estadual`
  unificada, 0,33 a 0,66) — aí a página segue com o preço de tabela.
- As três specs de cartório saíram de `beta` para `disponivel` (muda também o campo `estado` do
  orçamento e da introspecção de token) e abrem o catálogo no grupo **Destaques**, na ordem da cadeia.
- Selo beta do cartão foi para o canto superior direito; o parágrafo de abertura e o bloco
  Base URL/Autenticação/Envelope/Formato saíram do índice.
- Não alterados: `/apis` (catálogo do site), guia e PDF de preços.
- Validado em claro e escuro, 1440 e 390 px. Teste: `tests/Feature/Api/PrecoVitrineApiTest.php`.

## Preço previsto nas APIs fechadas — 02/12/2026

Pedido do Felipe: card "em breve" ou "em preparação" já mostra preço. `PrecoVitrineApi::previsto($spec)`
devolve o par da API fechada pela MESMA regra da aberta (`precos(['previsto' => true])` libera o cálculo
só para isso), com duas travas: a faixa tem de cobrir o custo declarado do provedor
(`FaixaPrecoApi::precoCobreCusto`; as cinco investigativas não cobrem e seguem "Preço a definir") e, no
cartório, só com taxa já decidida (`App\Support\Onr\PrecoPrevistoOnr`: pesquisa qualificada com a taxa da
pesquisa prévia; certidões com a do inteiro teor, rotulada "a partir de", mais o emolumento). Monitor
registral, e-protocolo, pesquisa prévia nacional e CNIB ficam sem preço até o Felipe decidir. Nada aqui
cobra nem abre porta. Teste: `tests/Feature/Advocacia/PrecoPrevistoOnrTest.php`.

