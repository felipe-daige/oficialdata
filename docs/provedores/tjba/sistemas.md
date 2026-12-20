---
status: em-andamento
atualizado: 2026-12-20
owner: OficialData
tags: [provedor, tjba, eproc, esaj, pje, contrato]
---

> **Memória do tribunal:** [TJBA](README.md) reúne processos, certidões, próximos passos e lacunas. Este diretório mantém o contrato técnico e seu ledger.

# TJBA — eproc, PJe, Projudi e legado e-SAJ

**Revisão independente:** [handoff de análise](handoff-analise.md) consolida escopo, runtime, código, evidências, falhas conhecidas e próximas investigações públicas. Preparado em 2026-10-04 a pedido do usuário; não declara integração integral concluída.

## Carteira por OAB — Certidão de Militância (integrada)

Falhas Projudi durante a busca da carteira sobem ao job depois das outras fontes, sem atualizar `carteira_buscada_em`. Resultados já vinculados são preservados e a repetição é idempotente. Não confundir término de uma tentativa com cobertura integral; Bahia continua parcial.

Antes de importar a relação OAB Projudi, exigir `relacao_truncada=false`, quantidade igual a `total_encontrado`, CNJs únicos de 20 dígitos e segmento 805. Relação inválida não grava vínculos dessa fonte nem carimba conclusão. Captura real BA60205: 575/575 únicos, invariantes confirmadas; não inclui arquivados/sigilosos.

[Aviso oficial de 2021](https://www.tjba.jus.br/primeiravice/emissao-das-certidoes-de-militancia-de-2o-grau-serao-realizadas-por-meio-eletronico/)
descreve cobertura de processos em que o advogado está cadastrado em SAJ/Projudi/PJe 1º/2º.
Não inferir cobertura eproc de um aviso de 2021. Interface atual
`https://certidaomilitancia.tjba.jus.br/` é Angular; seu módulo público aponta API
`https://certidaomilitancia-api.tjba.jus.br/api/certidao-militancia/consulta` (GET).
Contrato extraído da aplicação: `pagina` zero-based, `tamanho` (UI 10/20/50/100; API 1000 homologado),
`numOAB`, `ufOAB`, `dataInicial`/`dataFinal` em dd/mm/aaaa.
Envelope `paginaAtual`, `totalItens`, `totalPaginas`, `itens`; cada linha tem `numProcesso`
CNJ sem máscara, `numOAB`, `ufOAB`, `nome`, `situacaoProcesso`, `dtArquivamento`,
`dtHabInicio`, `dtHabFinal`, `dtMovInicio`, `dtMovFinal`. Não contém movimentos completos
nem sistema/grau de origem; não substituir acompanhamento atual nem atribuir Projudi a tudo.

BA60205, período 01/01/2000–04/10/2026: resposta 200, **15.598 linhas de atuação**, não
15.598 processos únicos. Duas páginas de dez itens confirmaram filtro/total e sem sobreposição
de CNJs. Leitor final coletou **15.598 linhas/3.841 CNJs únicos em 16 páginas de mil**.
Comparação independente por capturas de cem itens e última página de mil, com sobreposição
conferida: mesmos totais; **575/575 conhecidos no Projudi presentes**, 3.266 CNJs adicionais,
2.702 CNJs com data de arquivamento em alguma atuação. Essa data não prova situação atual
de todas as instâncias do processo; não arquivar automaticamente o monitoramento do usuário.
Última página contém `81588266720238050001R1`: manter `identificador_origem` completo e
associar ao CNJ base, sem inventar grau. Primeira coleta de cem interrompeu nessa referência;
leitor corrigido foi validado integralmente na origem. Nenhum retorno parcial foi aceito.
Sem login/captcha/proxy/cobrança; nenhum POST de gerar certidão executado.
Sonda privada `militancia-carteira.php`; capturas em `/tmp/tjba-militancia-carteira` no app.
Coletas encerradas. Evidências `integracao-militancia.json`, `militancia-comparacao.json`,
`militancia-paginas100/`, `militancia-ultima-pagina1000.json` em assets-privados.

Implementados `app/Services/Djen/TjbaMilitanciaCarteira.php` e comando
`tjba:carteira-oab BA60205 --inicio=01/01/2000 --fim=04/10/2026 --json --progresso`.
Datas explícitas definem recorte; 01/01/1900–04/10/2026 reconferido na origem:
mesmos 15.598 registros/3.841 CNJs em 16 páginas. Isso não prova existência de registros anteriores a 2000. Leitor valida OAB/UF/CNJ, todas as linhas, total estável e páginas completas;
agrupa períodos sem misturar registros de atuação com quantidade de processos. Testes: 5/21;
Pint aprovado. Falhas rejeitam a coleção; CLI não persiste dados de clientes.
Integração automática em `CarteiraTribunalOab`, gate `TJBA_MILITANCIA_HABILITADA`.
Os estados selecionados precisam incluir BA. A busca começa em 01/01/1900 e fixa o dia final na
primeira passagem. A importação só começa após validar toda a coleção. Cada lote de até 500 CNJs
usa uma transação. Novos registros deixam grau e fonte indefinidos. As
fichas existentes e as escolhas de monitoramento e arquivamento do usuário são preservadas. Períodos ficam em
`extras.tjba_militancia`, separados por OAB. Vínculo DJEN passa a origem `ambos`; repetição é
idempotente. Falha sobe ao job para retry e não marca carteira concluída. Não dispara milhares
de consultas de ficha nem ativa monitoramento automaticamente. Cobertura BA aparece `parcial`.
A API não substitui movimentos nem pesquisa por CPF/CNPJ.

**Acervos grandes, 20/12/2026.** A mesma OAB pode ter recursos com sufixos R1, R2 e R3.
O identificador integral fica na atuação. O vínculo usa o CNJ base do TJBA. O leitor rejeita
outros segmentos, divergência de OAB ou UF, páginas repetidas, variação dos totais e relação
incompleta. Reúne as atuações distintas de cada CNJ mesmo quando chegam em páginas distantes.

A carteira chama `ImportarMilitanciaTjba` no `BuscarCarteiraOabJob` existente. Cada execução
tem uma chave aleatória associada ao titular, à inscrição e aos estados. Durante a coleta,
as páginas ficam compactadas e cifradas no cache por até quatro horas. O nome também fica
cifrado. Só a chave da execução entra na fila. Cada passagem lê por até 300 s e evita iniciar
um GET quando já não resta margem para os 45 s de espera. A consolidação agrupa os CNJs em
arquivos temporários cifrados. A fila retoma da última página validada ou do próximo bloco de
importação. Cada passagem vincula até dois blocos e só avança o cursor depois da transação.
Se um total mudar ou uma página ou bloco expirar antes do PJe, a fila reinicia a coleta
gratuita uma vez. Os vínculos salvos permanecem e a repetição não cria duplicatas. A fila
revalida a inscrição ativa, o titular e os estados. Se a escolha mudou enquanto uma continuação
esperava, o job abandona o cursor antigo e atende a seleção atual desde a primeira fonte.
Ao concluir a importação, a carteira apaga os blocos e libera o uso do nome no PJe.
A CLI continua síncrona e sem gravação dos vínculos.

Roteamento de monitorados com grau indefinido no TJBA tenta também PJe segundo grau após
ausência confirmada na fonte inicial. Não repete a mesma fonte nem inclui SAJ histórico;
grau explícito mantém a restrição existente. Timeout/retry interrompe as tentativas.
Teste de alternativas distingue grau nulo de primeiro grau explícito (Projudi/roteamento 15/51).

Varredura ponta a ponta validada com provider simulado: primeiro grau não localizado, segundo
devolve ficha; persistência grava grau/fonte/ato histórico e mantém `extras.tjba_militancia`.
Corrigida exceção que podia manter status `nao_encontrado` da consulta anterior: cada tentativa
inicia com status nulo e falha interrompe a cadeia. Varredura 25 testes/90 asserções; não equivale
a prova de descoberta/acompanhamento integral na origem.


Fluxo semanal OAB corrigido para não repetir todas as páginas quando o provider já devolveu
relação integral; resultado não-sucesso não é persistido como carteira. Teste com provider
integral de duas páginas exige uma única chamada: conjunto 3 testes/9 asserções, Pint aprovado.

## Via oficial de integração — verificação em 2026-10-04

### Descoberta adicional por CNPJ — listas de certidão

Portal oficial atual `portalcertidoes.tjba.jus.br`, bundle `main.c72859efb82bd8752574.js`:
API `portalcertidoesws.tjba.jus.br`. Provider existente `TjbaCertidoesProvider` reconferido;
não confundir emissão de certidão com carteira integral. POST gratuito, identificação real
do INSS obtida no cadastro público, sem captcha, login ou proxy.

INSS 29979036000140, modelo cível 1, participação 3 (ambos): primeiro grau HTTP 200,
certidão 01404097E, 24.439 linhas / 24.412 CNJs únicos, todos com documento exatamente
igual ao CNPJ. Sistemas por linha: PJE 24.327, SAIPRO 18, SAJPG 94; polos passivo 24.125,
ativo 314. Lista `viewCertidaoCivelUnijudList`; não contém os cinco conhecidos no Projudi.
Juizados: HTTP 200, certidão 00051115, situação 0 e lista vazia; esses cinco processos têm
INSS como terceiro e a certidão pesquisou polos ativo/passivo. Segundo grau: HTTP 200,
certidão 00146352E, situação 0/lista vazia, apesar de pesquisa PJe positiva já medida.
Logo nenhum dos vazios comprova ausência no tribunal. Reconferência do contrato de segundo
 grau: bundle público seleciona polo cível (1 passivo, 2 ativo, 3 ambos). O conector omitia
 esse campo por uma hipótese antiga. INSS sem polo respondeu 400 em 44,90 s; passivo 1
 respondeu 200 em 27,16 s, certidão 00146354E/situação 0/lista vazia. Corrigida omissão
 no cível de segundo grau, sem mudar criminal nem habilitar descoberta por esse vazio.
 HTTP 400 agora retorna retry sem afirmar falha universal da origem. 44 testes/205 asserções
 aprovados (captura grande opcional omitida), Pint aprovado.

O [Provimento Conjunto CGJ/CCI 11/2025](https://www7.tjba.jus.br/secao/lerPublicacao.wsp?tmp.id=40672&tmp.mostrarDiv=sim&tmp.secao=28)
explica os recortes de competência: cível PJ não inclui falência, recuperação judicial ou
insolvência. No bundle de primeiro grau, modelos PJ são 1 cível, 2 criminal/execução,
4 recuperação/falência/concordata e 5 insolvência. Não expandir o modelo 1 para uma promessa
de todas as classes. GET api/modeloCertidao respondeu 401; catálogo estático do portal foi
inspecionado sem autenticação. Modelo 4 positivo homologado e integrado abaixo; modelo 5
somente vazio, sem fonte de descoberta habilitada.

Modo interno `tjba-certidoes/carteira` implementado no provider: só CNPJ/primeiro grau, modelos 1 e 4;
lista positiva nos dois polos, documento exato em cada linha, CNJ TJBA, instância e sistema
homologados, deduplicação dos CNJs. Não baixa PDF/RPA, não serve movimentos e declara
`carteira_integral_tjba=false`. Vazio, polo degradado ou lista não reconhecida ficam
indeterminados; documento divergente vira retry. Fonte `tjba_carteira_cnpj` registrada e ativa, com metadados PJ e gate
`TJBA_CARTEIRA_CNPJ_HABILITADA`. Incorporada aos acervos adicionais da vigilância de primeiro
grau: CPF é excluído pela capacidade da fonte; cadastro público confirma nome/endereço antes
do pedido; falha do principal TJBA não impede ler os outros acervos. Fonte declara ausência
de movimentos e nunca participa do roteamento por número. Leituras rasas preservam fichas ricas.
Contagem de detalhados é zero; toda a relação positiva é deduplicada e persistida. Provider + integração: 13 testes/64 asserções, incluindo a captura real de 24.412 CNJs
no limite de 256 MB; fluxos de vigilância 5/17 aprovados, Pint aprovado. Suite ampla de
PartesEVigilancia teve 10 falhas nas expectativas de cobertura/preços; essa suite não foi
declarada aprovada. Gates publicados no app, três workers e scheduler; runtime confirmou
fonte pronta/PJ/sem número e presente em fontesPorDocumento.
Capturas privadas `certidao-inss-primeiro-raw.json`, `certidao-inss-juizado-raw.json`,
`certidao-inss-segundo-raw.json` e resumo em storage/app/arquivo-assets-20261015/historico-referencia/smokes/tjba-completude-20261004.

### Descoberta por recuperação/falência — modelo 4 integrado

CNPJ público 17844545000187, J A GOMES COMERCIO ATACADISTA, VAREJISTA E INDUSTRIA LTDA,
cadastro público confirmou SALVADOR/BA. [Administrador judicial EXM](https://www.exmpartners.com.br/processos-em-andamento/grupo-friggoms)
identifica o Grupo Friggoms e sua recuperação judicial. Modelo 4, ambos os polos:
HTTP 200 em 0,83 s, certidão 01404102E, duas linhas/documento exato, um CNJ
8224325-27.2025.8.05.0001, PJE, primeiro grau, classe Recuperação Judicial.
Modelo cível 1 da mesma empresa: 19 linhas/18 CNJs, inclui esse mesmo CNJ; **nenhum ganho
adicional foi provado nesse alvo**, nem cobertura exaustiva de classes.
INSS nos modelos 4 e 5 respondeu 200/vazio; vazio não comprova ausência no tribunal.

Fonte `tjba_carteira_falencias_cnpj` registrada no app/catálogo/consulta/vigilância, reutiliza
provider e gate `TJBA_CARTEIRA_CNPJ_HABILITADA`. Apenas PJ, modelo 4 validado na resposta,
lista positiva nos dois polos, documento/instância/sistema estritos. Sem leitura por número,
OAB, CPF, movimentos ou PDF. Duplicação dentro/entre listas não duplica processo no acervo;
ficheiro rico continua preservado. Identifica modelo no escopo do processo e mensagem.
71 testes/318 asserções com as duas capturas reais privadas já arquivadas; Pint aprovado.

Art. 1º §1º e art. 4º do Provimento 11/2025 delimitam os modelos 1–4 a processos sem
baixa definitiva e excluem segredo/juizados; distribuições novas podem levar até 48 horas
para aparecer. Mensagem das fontes documentais comunica baixa definitiva e defasagem,
além dos recortes anteriores; não anunciar tempo real usando apenas esta origem.
As fontes documentais continuam complementares aos leitores atuais e à descoberta Projudi/eproc.

### Localização automática de ficha Projudi por CNJ

Gate `TJBA_PROJUDI_LOCALIZAR_FICHA_API`: consulta `numProcessoCnj/<CNJ>` na API unificada
antes de pesquisar por captcha. A API é apenas localizador; a trilha vem da ficha Projudi
validada pelo CNJ. Registros públicos PROJUDI com identificador `340000000` + 13 dígitos
fornecem o código da ficha de origem, homologado em seis processos da carteira Militância.
Registros recursais `33` não são convertidos. Duplicatas idênticas são colapsadas; CNJ
divergente, sigilo, múltiplas fichas de origem ou resposta inválida interrompem com retry.
204 ou ausência de código homologado mantém a pesquisa pública existente; erro da API não
vira ausência. URLs de ficha já conhecidas dispensam a chamada à API.

Amostra real: 0036775-35.2019.8.05.0001 (126 eventos), 0052473-81.2019.8.05.0001 (95),
0075741-67.2019.8.05.0001 (34), 0083327-58.2019.8.05.0001 (31),
0121563-79.2019.8.05.0001 (120), 0161023-73.2019.8.05.0001 (110), total 616 eventos.
Conector final reconferido só pelo CNJ 00367753520198050001: sucesso/126 eventos/R$ 0.
Sem captcha, login ou proxy. Não atribuir totalidade dos 3.841 CNJs a essa amostra.
Projudi/roteamento: 17 testes/60 asserções; Pint aprovado.

[Webservices oficiais](https://www.tjba.jus.br/portal/web-service/) publicam MNI PJe 1º/2º,
`https://pje1g-mni.tjba.jus.br/pje/intercomunicacao?wsdl` e equivalente `pje2g-mni`.
Também publicam `ConsultaPJe?wsdl`, com métodos complementares de classes, órgãos e processo
referência. A lista publicada não comprova descoberta por CPF/CNPJ/OAB nem carteira integral.
Sonda HTTPS dos WSDL: primeiro grau timeout 30 s; segundo HTTP 403. Nenhuma credencial
fornecida, nenhum método autenticado executado; não implementar contrato presumido.

[Decreto Judiciário 367/2025, art. 26](https://www7.tjba.jus.br/secao/lerPublicacao.wsp?tmp.id=39619&tmp.mostrarDiv=sim&tmp.secao=9)
mantém soluções MNI existentes para comunicações processuais e veda novas integrações dessa
natureza nos sistemas legados. Isso não prova proibição de toda consulta automatizada: precisamos
de orientação oficial sobre o canal de consulta/carteira permitido. Não prometer que acesso MNI
ou conta de advogado, isoladamente, comprovará todos os processos de qualquer documento.

### Solicitação ao TJBA (enviada em 2026-10-04)

Encaminhamento verificado em 2026-10-04: [contato oficial SETIM](https://www.tjba.jus.br/contatos/contato/secretaria-de-tecnologia-da-informacao-e-modernizacao-setim/) publica `setim@tjba.jus.br`. Solicitar direcionamento à unidade responsável por integração processual; esse endereço não comprova credenciamento concedido. O formulário interno Service Desk exige usuário de rede, portanto não pressupor cadastro da empresa nesse canal.

Assunto: Canal oficial para integração de consulta e monitoramento processual — OficialData

Somos a OficialData, plataforma de acompanhamento processual para advogados. Precisamos de
orientação sobre o canal autorizado para listar processos públicos por CPF/CNPJ e OAB/UF nos
sistemas PJe, Projudi e eproc, incluindo primeiro grau e Turmas Recursais, e consultar todos os
eventos públicos dos processos encontrados. As consultas públicas PJe limitam a relação em
50 resultados; a porta CCM informa limite de 30; Projudi força pesquisa de processos ativos.
Não pretendemos realizar peticionamento nem dar ciência de comunicações processuais.

Por favor, informem: (1) existe API/webservice autorizado para essa finalidade e quais são os
requisitos de cadastro/credenciamento? (2) o canal contempla processos ativos e arquivados e
permite paginação integral por documento/OAB? (3) qual canal substitui ou complementa o MNI
para consultas, considerando o art. 26 do Decreto 367/2025? (4) qual unidade técnica deve
receber a solicitação e a documentação da empresa? (5) como obter massa ou carteira autorizada
para homologação e comparação de contagem/eventos? (6) há consulta pública eproc de segundo
grau já disponível? Solicitamos orientação escrita sobre cobertura, limites e autenticação.

Enviada por autorização explícita do usuário em 2026-10-04 às 20:19 BRT, de `contato@oficialdata.com.br` para `setim@tjba.jus.br`; SMTP confirmou aceite, Message-ID `4hydkg0R5Xz3yrd`. Isso não comprova leitura ou resposta do destinatário. Texto e recibo em `storage/app/arquivo-assets-20261015/historico-referencia/smokes/tjba-completude-20261004/solicitacao-setim-{email.txt,envio.json}`. Aguardar resposta na caixa contato@; não reenviar automaticamente. Contato institucional alternativo publicado para encaminhamento de dúvidas de integração de
comunicações: `gtdomicilioeletronico@tjba.jus.br`, conforme
[webinário oficial](https://www.tjba.jus.br/portal/webinario-auxilia-servidores-com-as-novas-regras-e-os-prazos-do-domicilio-eletronico-e-do-diario-da-justica-nacional-confira-videos-com-a-aplicacao-pratica/).
Esse grupo pode orientar o encaminhamento; não está confirmado como concedente de API/carteira.

## Completude sem credencial — contraprovas em 2026-10-04

A investigação pública pode avançar sem advogado de BA. A
[consulta unificada oficial](https://www.tjba.jus.br/estrategia/consulta-publica-de-processos/)
encaminha para `/portal/busca-resultado/`, cujo HTML/script aponta para a mesma API
`consultaprocessualapi.tjba.jus.br/api/processos`, não um índice independente.
OAB BA60205 nas grafias `60205BA` e `BA60205`: HTTP 204 em ambas, apesar de 575 processos
no Projudi. Não usar a API para afirmar ausência ou carteira completa.
CNJ `00112610720248050001`: registro PROJUDI id `3400000003220240220130`; detalhes 200
com 324 linhas, 108 pares data/descrição únicos triplicados. Ficha tem 112 eventos; portal
tem um evento a mais em 31/01/2024, 10/05/2024, 19/08/2024 e 08/08/2025.
CNPJ INSS: timeout 45 s, sem conclusão de ausência.

DataJud público: um registro JE, 109 movimentos e atualização 11/09/2026, sistema Eproc
divergente da ficha Projudi. Movimentos TPU não são automaticamente equivalentes aos eventos.
[Glossário oficial](https://datajud-wiki.cnj.jus.br/api-publica/glossario/) não oferece
campos de CPF/CNPJ/OAB para descobrir carteira pública.

[Turmas Recursais](https://www.tjba.jus.br/juizadosespeciais/sessoes-de-julgamento-das-turmas-recursais/)
usam Projudi. Sessão pública + captcha de imagem em `listagens/PautaSessoes` devolveu pautas
passadas da Primeira Turma; seguindo pauta 8195 na mesma sessão, **21 recursos em uma página**,
com CNJ/partes/relator/data, sem link direto de ficha. Sessão independente sem validação expirou.
Descoberta por pauta comprovada. A intimação pública oficial
`acoes/VisualizaIntimacaoDJENCNJExterno?codigoHash=2894D6BE` publicou o caminho
`listagens/DadosRecurso?codRecurso=1780316538773`: o parâmetro é `codRecurso`, não
`numeroRecurso` (este último devolveu permissão negada, sem provar restrição da rota correta).
Fichas públicas corretas abriram sem login/captcha adicional. CNJ
`0237224-96.2025.8.05.0001`, recurso `1774903654989`, origem `3220255176482`:
81 eventos contínuos. CNJ `0041008-31.2026.8.05.0001`, recurso `1780316538773`,
origem `3220260882199`: 140 eventos contínuos. Em ambos, parser de produção confirmou
históricos idênticos (SHA-256 dos movimentos) nas fichas de origem e recursal, incluindo atos
recursais. Não criar fonte duplicada nem afirmar grau 2 pela metadata do parser: a página
recursal incorpora a ficha de origem, que o parser classifica como primeiro grau.
O conector existente acompanha esses dois históricos públicos; descoberta integral recursal
por documento/OAB e metadata própria da turma ainda não homologadas.
Essas provas não autorizam anunciar 100% de processos/atos de qualquer documento.

## Investigação Projudi — contrato público em 2026-10-04

🔴 **Contrato desde 16/11/2026:** a sessão inteira (`AcessoPublico`, formulário, POST, páginas, fichas) sai
pela **residencial pegajosa** e o ticket Tencent é resolvido pela **mesma** saída — ticket de outro IP
faz a origem responder "A sessão expirou" (`/projudi/SessionExpired`). O **vazio** não traz "N resultados
encontrados": é a página de relação com critérios e cabeçalho, sem linhas; com os critérios do alvo
conferidos, vira `nao_encontrado`. Prova em [smokes](smokes.md#2026-11-16--projudi-1º-grau-volta-à-busca-nacional-o-vazio-e-o-ticket-de-outro-ip).

Integrado em 2026-10-04 pela fonte `tjba_projudi_primeiro_grau` e provider `tjba_projudi`.
Gate `TJBA_PROJUDI_HABILITADO` ativo; resolver/registry/catálogo/preço/marca/presenter ligados.
Config publicada no app, três workers e scheduler, com reinício gracioso da fila e runtime confirmado.
Validação: 106 testes/347 asserções no conjunto TJBA/varredura/persistência/OAB; Pint aprovado.
Comando `tjba:processos --sistema=projudi` disponível. `GET /projudi/AcessoPublico` cria a sessão; a consulta avançada
é `GET/POST https://projudi.tjba.jus.br/projudi/buscas/ProcessosParte`, mantendo cookies.
Formulário `busca`: `cpfCnpj`, `oab`, `complementoOAB`, `estadoOAB`, `numeroProcesso`,
`dataInicio`, `dataFim` e seletores de vara/classe/situação. Não fixar defaults sem reler opções.
Script `/projudi/scripts/captcha/tcentCaptcha.js`, Tencent `app_id=189907471`;
callback `onSubmit(JSON.stringify(res))` envia JSON da solução no campo `token`.
Resolver com a API Tencent já contratada; estimativa R$ 0,04 por tarefa, custo real ainda
sem conciliação. Smokes positivos: INSS 5/5 processos; ficha de 112/112 eventos; OAB BA60205N
com 575/575 CNJs únicos em 21 páginas, mantendo filtro/total/página. O recorte da origem é
ATIVO, mesmo com status `-1`. Contraprova com status `1` (ARQUIVADO) retornou os mesmos 5 CNJs
e critérios ATIVO: a origem pública não respeitou a tentativa de ampliar o status.
Não prometer carteira integral por união de status. Primeiro grau homologado; recursal pendente.
Número, CPF/CNPJ, nome completo e OAB numérica com UF são os eixos publicados; inscrições com letra
não publicadas sem homologação. Busca nominal do INSS comprovou 63 CNJs únicos em três páginas,
com filtro/contagem preservados e um captcha no conector final. São candidatos: `busca_nominal=true`,
`identidade_confirmada=false`, ressalva de homônimos no resultado. Não unir automaticamente os
63 ao CNPJ, cuja busca devolve 5: os índices têm resultados diferentes, e o primeiro candidato
adicional não confirmou o CNPJ do INSS na API pública. 🟢 **CPF positivo provado em 06/11/2026**:
busca por documento devolveu 1 auto (`0241834-44.2024.8.05.0001`, `status: Positiva`,
`fichas_truncadas: 1`), identidade pelo índice da própria origem — ver [ledger](smokes.md#2026-11-06-4ª-rodada--cpf-positivo-no-projudi-1º-e-a-guarda-da-ficha-não-entrega).

🟢 **CNPJ positivo provado em 07/11/2026, duas vezes, e o que existia antes era positivo NOMINAL.**
EMBASA (`13504675000110`): `Positiva`, **12.478 processos ativos em 446 páginas**, ~625 s.
Bradesco (`60746948000112`): `Positiva`, **17.239 em 616 páginas**, ~708 s. **Um captcha por alvo**
(R$ 0,04) — a paginação não cobra. Identidade é da ORIGEM: o provider só aceita a relação se
`criterios['CPF/CNPJ']` da própria tela devolver o documento pesquisado.

🔴 **E esse mesmo smoke achou um defeito de cobrança: as duas corridas passaram dos 600 s de job
desta fonte** (625 s e 708 s — 2 de 2, não é borda). A relação pagina de 28 em 28, o provider
percorria TODAS as páginas sem teto de tempo, e `count($lista) !== $total` lançava exceção — então o
cliente com alvo de litigante massivo teria o **captcha pago, o job morto no meio e nada entregue**.
Contrato a partir de 07/11/2026:

- `consultas.providers.tjba_projudi.tempo_max_s` (700 s) + `orcamento_job.extra_por_fonte`
  (`tjba_projudi_primeiro_grau` = 300 s, logo 900 s de job);
- estourado o tempo, o provider **para antes de pedir a página seguinte**, devolve o que leu com
  `relacao_truncada: true` e `paginas_lidas`, e a fonte declara na mensagem "a origem declara N
  processo(s) ativo(s) e esta leitura trouxe M (X de Y páginas). Faltam K, que NÃO são ausência";
- sem recorte, a soma continua tendo de fechar o total exato da origem — a guarda contra filtro
  ignorado não foi afrouxada, e há teste para os dois lados.
Testes atualizados do Projudi: 14 testes/49 asserções; Pint aprovado.
Persistência mantém `busca_nominal=true`/`identidade_confirmada=false` ao completar ou varrer
um candidato pelo CNJ; leitura por número não confirma vínculo com o alvo nominal. Busca documental
posterior pode atualizar a confirmação. Teste de regressão no fluxo real de persistência;
30 testes/97 asserções aprovados, Pint aprovado, restart gracioso de workers emitido.
Provider percorre toda relação, valida critérios públicos, filtros, total, página e CNJs únicos; falha retorna retry,
sem carteira parcial como sucesso. Abre até 3 fichas na descoberta; por número abre sempre.
Guarda `ficha_url`, marca `leitura_rasa` e implementa `FonteFichaCompletavel`: o job existente
completa as demais fichas em ritmo lento, por URL oficial e sessão pública nova, sem captcha.
Host/caminho limitados à ficha pública do Projudi e número CNJ conferido em cada retorno.
Normalizador não oferece compra de páginas já coletadas; acervo persiste a relação inteira.
Monitoramento mantém origem Projudi, consulta fichas não abertas por número e tenta todos os
acervos atuais alternativos após ausência confirmada, sem usar SAJ congelado como acompanhamento.
Fichas exigem **contiguidade** de eventos — nenhum buraco entre o menor e o maior número; **o menor
pode ser > 1**, e aí o recorte é declarado, não descartado. Lacuna no meio segue sendo `retry`.
🟢 **Corrigido em 06/11/2026 (decisão do Felipe), depois de medir que a premissa "desde 1" era
FALSA.** A ficha pública do `0241834-44.2024.8.05.0001` (achado por CPF) traz **130 eventos
CONTÍNUOS, do 14 ao 143**, 456.832 bytes, e **nenhuma** linha com sequencial 1..13 em formato algum —
sem paginação a seguir. A origem não publica os 13 primeiros (ela mesma avisa "Não cobre sigilosos").
A regra antiga (`min === 1` **e** `count === max`) descartava o positivo inteiro: por número a ficha é
sempre aberta, então virava `retry` com `processos: 0`; e `retry` não estorna — vira pendência, e cada
tentativa da escada re-chamava a origem e consumia **outro captcha pago** com desfecho determinístico
igual. Hoje `TjbaProjudiProvider::ficha()` exige só `count === maior - menor + 1` (é a contiguidade
que protege hash e alerta) e, quando `menor > 1`, grava `eventos_nao_publicados: {de, ate}`,
`janela_movimentacoes: eventos_publicos_parciais` e `eventos_janela: {menor, maior, visiveis}` —
persistidos por `chavesExtras()` e ditos na mensagem do normalizador ("A origem não publica os
eventos 1 a 13 deste processo"). ⚠️ **`eventos_janela` sai SEM `total` de propósito:** com
`total > visiveis`, a trilha e a ficha afirmam "o tribunal só os entrega mediante login", verdade na
porta do eproc e falsa aqui — o Projudi não os publica a ninguém na consulta pública. Testes:
`tests/Unit/Advocacia/TjbaProjudiTest.php` (ficha 14→143 declara; ficha 1→112 não declara; lacuna no
meio ainda recusa, inclusive começando acima de 1). ⚠️ Não confundir com o `502` intermitente da
origem (duas de quatro buscas da ficha no mesmo minuto): `502` = "Origem indisponível"; lacuna =
mensagem de "sequência de eventos".
Persistência Projudi distingue eventos com data/texto iguais pela sequência oficial, conservando
o hash legado do menor evento. Exemplos reais: 81/140 eventos tinham só 76/134 hashes antigos.
Revarredura idempotente; recuperação de duplicatas antigas entra como histórica, sem alerta novo.
Marca `extras.projudi_eventos_sequenciados` registra a transição, sem migration. Testes do conjunto
Projudi/persistência/varredura: 69 testes/228 asserções; Pint aprovado.
Observações públicas embutidas homologadas: ficha 0011261-07.2024.8.05.0001 capturada
sem captcha em 2026-10-04 contém 112 eventos/16 observações preenchidas. Links
`javascript: mostra('obs<id>')` resolvem spans já presentes no HTML; nenhum endpoint extra
é necessário. Parser transporta texto em `teor` separado da descrição/hash do evento.
Bloco referenciado ausente ou ambíguo gera retry. Persistência enriquece teor nulo de eventos
já conhecidos antes de ignorar seu hash, sem duplicar ou alertar. Captura real testou migração
112 eventos sem teor → mesmos 112 hashes/16 teores/zero novidades ou históricos adicionais.
77 testes/269 asserções (Projudi/persistência/varredura), Pint aprovado. Anexos e observações
que não vierem no HTML continuam sem homologação; não prometer conteúdo não publicado.
Documentos oferecidos na ficha: captura pública de 2026-10-04 contém cinco links
DownloadArquivo, associados aos eventos 98,90,46,36,14. Conector final confirmou quatro
HTMLs com o CNJ exato e agregou texto ao teor; preserva observações e identidade/hash.
Ata PDF evento 46 (76.165 bytes) também integrada: fonte TrueType simples usa códigos de um byte; extrator corrigido diferencia de Type0/Identity-H de dois bytes. CNJ e corpo da ata confirmados; leitura final na origem reconferida.
Gate `TJBA_PROJUDI_DOCUMENTOS_HTML=true`; máximo 20 documentos HTML/PDF por consulta, timeout 10 s
por documento. Limite/formato não suportado/erro/CNJ divergente mantêm pendente, sem
apagar eventos confirmados. Extras `documentos_publicos` guardam evento/id/nome/URL/estado
 e SHA do HTML lido; `documentos_publicos_pendentes` e mensagem deixam lacuna explícita.
Enriquecimento de teor já salvo só aceita extensão preservando prefixo no Projudi.
PDF: 63 testes/227 asserções aprovados incluindo captura real, uma captura opcional omitida; Pint aprovado. Registro anterior HTML: 78 testes/278 asserções.
Não representa todos os documentos do processo: só links publicados na ficha anônima.

Número CNJ sem máscara no campo `numeroProcesso` retorna diretamente a ficha pública.
`formEnvia` pagina por POST nesta mesma rota, com `pagina`, `coluna=Processo.NUMEROPROCESSO`
e `ordem=ASC`, sem novo captcha; não submeter `formProcessos` (ação de adicionar advogado).
Inscrições com letra têm campo de complemento separado; o parser global ainda recusa letras.
Neste alvo `60205`/`BA`, complemento vazio retornou os mesmos 575 processos e foi homologado
no conector final. Não interpretar a letra N como inscrição suplementar sem prova própria.

## PJe Consulta Pública 2.x — 15/12/2026

Desde o início de dezembro, a consulta pública PJe do TJBA usa a API 2.x. Na sonda gratuita
de 15/12, o host RichFaces de 1º grau saiu do DNS e o de 2º grau respondeu 403 do egresso da VPS.

| Grau | Frontend | API | Egresso |
|---|---|---|---|
| 1º | `pje1g-consulta.tjba.jus.br` | `pje1g-consulta-api.tjba.jus.br` | Direto |
| 2º | `pje2g-consulta.tjba.jus.br` | `pje2g-consulta-api.tjba.jus.br` | ISP BR, `rpa.proxy_isp` |

Os dois graus usam `PjeConsultaPublicaProvider` e preservam suas chaves
`tjba_pje_primeiro_grau` e `tjba_pje_segundo_grau`. A entrada por documento usa
`GET /v1/processos?page=0&documento=...`. A entrada por CNJ `8.05` usa
`numeroProcesso` com máscara e abre a ficha da mesma resposta. A consulta por número
exige ficha com dados e uma resposta legível de movimentações. A janela recente usa
`dataAutuacaoInicio` e `dataAutuacaoFim` para a vigilância e a complementação das
janelas guardadas em resultados anteriores. Cada janela de complemento usa um novo ticket
dentro do orçamento da compra.

O canário `http_tjba_pje_1g`/`http_tjba_pje_2g` lê apenas
`/v1/captcha/configuracao`, pelo egresso do grau. Em 15/12, os dois retornaram
`TENCENT` com a chave `189956587`. A chave é lida dinamicamente.
O solver custa o valor configurado em `consultas.providers.tjba_pje.custo_captcha`
(R$ 0,04 por solução na configuração padrão). A relação reutiliza o ticket em até 10 páginas.
A recusa de uma página posterior preserva as anteriores e marca a relação parcial.

O código histórico de `TjbaPjeProvider` conserva a busca por nome e OAB no formulário RichFaces.
As fontes avulsas `tjba_pje_*` na API 2.x continuam aceitando somente CNJ e CPF/CNPJ.

### Carteira OAB no PJe 2.x

Em 20/12/2026, `CarteiraTribunalOab` passou a reunir a pesquisa por OAB do Jurídico e do
monitoramento com os dois graus do PJe. A busca exige BA nos estados escolhidos, inscrição
sem complemento, Militância habilitada e cada grau liberado. Pausa por chave ou indisponibilidade
impede o gasto. O caminho não altera `TjbaPjeFonteBase::aplicavelPara`.

1. `TjbaMilitanciaCarteira` consulta o histórico desde 01/01/1900. A carteira usa a grafia
   integral mais frequente entre habilitações iniciadas nos últimos 12 meses. `dtHabInicio`
   deve ser uma data válida em dd/mm/aaaa. Sem grafia recente com pelo menos duas palavras,
   vale a predominante do histórico. Sem nome completo, não há pesquisa nominal nem gasto.
   A CLI conserva a grafia histórica. A consulta não solicita emissão.
   Na [prova BA25510](smokes.md#2026-12-20--carteira-ba25510), a grafia recente coincidiu com
   o controle positivo de 16/12. A seleção corrigida foi conferida localmente.
2. `PjeConsultaPublicaProvider` envia `nomeAdvogado` com `dataAutuacaoInicio` e `dataAutuacaoFim`
   nos últimos 12 meses, em horário de São Paulo. O filtro direto `OAB` com `estadoOAB` falhou
   no controle positivo de 16/12. O limite do formulário por nome define o recorte adicional.
3. O corte em 50 ativa [a mesma partição](#partição-por-data-de-autuação-na-api-2x). A carteira
   pede até sete buscas por grau, suficientes para a raiz e dois níveis completos de divisão,
   sempre respeitando o teto configurado. A R$ 0,04 por solução, o limite estimado é R$ 0,56
   nos dois graus juntos. Se a importação já consumiu 60 s, o PJe começa em outra passagem.
   Cada grau dispõe de até 210 s, com um minuto de margem no job de 540 s. O provedor deixa
   de encomendar captchas nos 30 s finais. As demais fontes seguem na fila separadamente.
4. A ficha é lida na mesma passagem, com o `idProcesso` da relação. Os polos ativo e passivo
   são gratuitos. A inscrição de advogado, procurador ou defensor no campo `participante`
   precisa coincidir em UF, número e complemento. A comparação usa `Oab::completa` e preserva
   a diferença entre um número e seu prefixo. Uma confirmação basta. Sem confirmação, só a
   leitura íntegra com inscrição divergente conta em `homonimos_descartados`. Erro, prazo ou
   limite de conferências (`TJBA_PJE_MAX_CONFERENCIAS`, padrão 300) entram em `fichas_truncadas`.
5. Só entram CNJs 8.05 com `oab_na_ficha` e `identidade_confirmada`. R1, R2 e R3 usam o CNJ base.
   A união mantém um vínculo por inscrição e CNJ e preserva a ficha existente. A carteira recebe
   somente os confirmados e os contadores. A cobertura da BA continua parcial.

O progresso diferencia Militância, PJe 1º e 2º graus. Um dia ainda cortado, período pendente,
polo ilegível ou indisponibilidade deixa a tentativa **parcial** por grau, preserva os vínculos
confirmados e não atualiza `carteira_buscada_em`. O aviso permanece em cache por até oito dias,
até nova busca ou escolha de estados. A retomada de outro tribunal não repete captchas da BA.
Cada grau fica registrado antes da primeira chamada. Se o worker cair, a retomada considera
parcial o grau que ficou em aberto e não recompra o captcha. O resultado da etapa, incluindo
as fontes pendentes, fica por quatro horas associado ao UUID da entrega e à assinatura da carteira.
Uma reentrega recupera o resultado se a fila falhar ao agendar a próxima etapa. A próxima busca
da carteira recebe outro UUID. O histórico e os limites comerciais do DJEN continuam iguais.

### Medido na origem real (15/12/2026)

| Ponto | 1º grau | 2º grau |
|---|---|---|
| Captcha aceito | sim, ticket resolvido sem proxy | sim, ticket resolvido **sem** proxy |
| Busca por documento | `200`, até 3,5 s | `200`, 1,3 s pelo ISP |
| Entregar o ISP ao solver | não se aplica | falhou 2 de 2: conexão caiu na busca; captcha não resolvido |

- **50 por pesquisa, e a origem avisa:** `messages[]` traz "somente os 50 primeiros serão exibidos".
  `size` aceita até 100 e não contorna o corte. `corte_relacao` segue como segunda garantia.
- 🔴 **Os 50 são os mais antigos.** Para a Coelba vieram autuações de 1980 a 1992 e nenhuma recente.
- **O ticket vale para o mesmo filtro:** quatro chamadas seguidas (páginas 1 e 2, dois `size`)
  passaram. As seis seguintes, com faixa de data, deram `400` de captcha. Contar **um captcha por
  faixa**. Limite de usos ou de tempo do ticket não foi isolado.
- **Medidos depois:** datas de autuação com captcha próprio nos dois graus (15 e 16/12), busca por CNJ e ficha nos
  dois graus (16/12). Ver as seções abaixo.

Provas em [smokes](smokes.md). Ver o [contrato compartilhado 2.x](../../plataforma/rpa/pje-consulta-publica-v2.md).

### Partição por data de autuação na API 2.x

Os dois portais do TJBA ativam `particionar_por_autuacao`. A pesquisa documental começa com
o filtro original. Ao detectar corte explícito ou 50 linhas, divide por datas inclusivas, sem
sobreposição. Faixa de 20 anos ou mais separa primeiro os 5 anos mais recentes; abaixo disso,
divide ao meio. A metade de 1900 a 2026 gastava os primeiros captchas em décadas vazias. Para uma busca sem datas, a divisão cobre de 01/01/1900 à data
corrente em São Paulo, seguindo o limite inicial do RichFaces. Vigilância e “Completar”
partem das suas próprias datas. Acervo abaixo do corte, com a paginação completa, custa um
captcha. Uma relação de exatamente 50 sem aviso também dispara a partição.

Os captchas são solicitados em lotes do mesmo nível, com faixas mais recentes primeiro.
Cada faixa recebe um ticket, reutilizado somente nas páginas daquela faixa. O solver sai
sem proxy. No 2º grau os GETs da API continuam pelo ISP BR. Se uma faixa com contagem exata
ficar incompleta na paginação, a metade antiga pode ser dispensada quando a recente e as
linhas já lidas fecharem o total exato. O corte em 50 fornece apenas um piso.

A busca respeita `max_buscas_particao`, `max_buscas` do chamador, `buscas_paralelas` e
`tempo_max_s`. A resposta deduplica CNJs, mantém as linhas recuperadas e descreve as faixas
em `periodos_pendentes` e a contagem inicial em `relacao_raiz`. O botão “Completar” retoma
as faixas pendentes dentro do novo orçamento. Um único dia cortado fica registrado
como pendência indivisível.

Em simulação com 90% das autuações de 2012 em diante, forma suposta e ainda não medida, 60
processos custaram 3 captchas (R$ 0,12) e 200 custaram 13 (R$ 0,52). Para 1.000 processos, o
teto de 40 captchas (R$ 1,60) entregou 818 CNJs e deixou 7 faixas pendentes. Com 300 processos e
teto de 10, o último ano veio inteiro.

### Divisão por data provada na origem (15/12/2026)

Coelba, 1º grau, três captchas, 45 s: a raiz, os últimos 5 anos e o restante responderam com ticket próprio. Foram
**100 processos**, contra 50 sem divisão, e quatro faixas declaradas como não pesquisadas.

🔴 **A autuação filtrada não é o ano do CNJ.** A faixa de 16/12/2021 a 15/12/2026 devolveu números de 2005 a 2018.
A leitura provável é entrada ou migração para o PJe. Dentro da faixa a origem continua mostrando primeiro os números
mais antigos. Por isso "último ano de autuação" não significa processo distribuído no último ano.

Sonda com teto de captchas: `tjba:processos --sistema=pje --grau=1 --cnpj=<CNPJ> --max-captchas=3 --permitir-paga`.
Em 16/12, o [teste dos dois graus](smokes.md) confirmou a divisão no 2º grau e a busca por CNJ com ficha.

## PJe RichFaces — histórico desde 2026-10-04

Nova porta pública localizada via índice web oficial: `https://pje1g-ccm.tjba.jus.br/pje/ConsultaPublica/listView.seam`.
GET confirmado com formulário `fPP`, ação RichFaces e Google reCAPTCHA (sem Tencent).
Callback oficial `executarReCaptcha` contém `if (false)`: pesquisas públicas INSS/CNPJ e BA60205/OAB
aceitas sem solver, HTTP 200, 31 registros e aviso de apenas 30 primeiros. Teto inferior ao portal
principal; não resolve carteira integral. Não ativado como fonte ou fallback.
Domínio indexado `pje1g-integracao-21.tjba.jus.br` não resolveu em DNS nesta sonda; não usar como integração.

Revisão de completude em 2026-10-04: contagem da ficha deve permanecer igual entre páginas;
mudança retorna `retry`, sem histórico parcial aceito. Limite defensivo ampliado de 1.000
para 100.000 registros/10.000 páginas, sempre exigindo contagem integral. Teste automatizado
com 1.001 eventos e mudança de total; não é smoke de processo real com esse tamanho.
Filtro de distribuição diário validado com INSS em 30/09/2026, mas atingiu 50 resultados
mesmo em um único dia: divisão por datas não garante superar o teto/paginador.

Formulários públicos: `https://consultapublicapje.tjba.jus.br/pje/ConsultaPublica/listView.seam`
(1º) e `https://pje2g.tjba.jus.br/pje/ConsultaPublica/listView.seam` (2º).
O formulário de 1º grau exige Tencent TCaptcha (`app_id=189956587`, script
`https://ca.turing.captcha.qcloud.com/TCaptcha-global.js`). Callback recebe `ret=0`, `ticket`
e `randstr`, grava `fPP:tencentCaptchaTicket` / `fPP:tencentCaptchaRandStr` e chama a ação
RichFaces `executarPesquisa`. Sessão e ViewState precisam ser preservados.
2Captcha documenta `POST https://2captcha.com/in.php`, `method=tencent`, `app_id`, `pageurl`,
`captcha_script`, `json=1`; polling `res.php` com `action=get` e id. Retorno esperado:
`status=1`, `request={appid,ret,ticket,randstr}`. Chave somente via config, nunca em evidências.
Referência: [API oficial do 2Captcha](https://2captcha.com/2captcha-api#tencent).
Aceitação do token comprovada nos dois graus, sem proxy. Pesquisa por CNPJ institucional
retorna até 50, ordenados dos mais antigos; primeiro grau inclui movimentos de setembro/2026.
RichFaces exige `AJAXREQUEST=_viewRoot`, `AJAX:EVENTS_COUNT=1`, ViewState e ação dinâmica
`fPP:j_id246` observada no formulário. Sem `AJAX:EVENTS_COUNT`, HTTP 200 retorna tabela vazia
sem contagem: **não é prova de nada consta**. OAB usa número separado da UF; valor do select é
ordinal (`4` = BA), nunca enviar a sigla sem ler as opções.

Implementação `TjbaPjeProvider`, duas fontes, resolver, catálogo, marcas e comando
`tjba:processos --sistema=pje --grau=1|2`. Gate `TJBA_PJE_HABILITADO=true`, ativado em 2026-10-04
para consulta/acompanhamento por número, com config publicada em app, workers e scheduler.
Número positivo pela cadeia completa: 1º grau, 44 movimentos; 2º, 16. Busca nominal positiva
com 1 processo e 44 movimentos. Ficha pagina por **RichFaces Slider** (15 movimentos/página),
não pelo Datascroller usado em partes/relação; todas as páginas conferidas contra a contagem.
Nenhum documento de terceiros foi reutilizado em busca por CPF/CNPJ.

**Bloqueio confirmado no navegador nativo:** a segunda página, preservando os campos do formulário,
`jsessionid`, ViewState e `processosGridCount=50`, recusa o captcha e devolve o acervo geral
(9.985.344 na contraprova), misturando partes e registros sem CNJ. Token novo na repetição HTTP
também não comprovou paginação filtrada. Não usar essa listagem em resultado de cliente.
**Descoberta por partes ativa desde 2026-10-05 (`TjbaPjeProvider::particionar`).** Contrato:

- Uma busca = GET do formulário + 1 Tencent (ticket de **uso único**; reenviar dá "captcha não está
  correta"). Data de autuação em `dataAutuacao{Inicio,Fim}InputDate` (dd/mm/aaaa) +
  `...InputCurrentDate` (mm/aaaa).
- Total lido do **nó de texto** do rótulo "N resultados encontrados" (no texto corrido o CNJ da última
  linha cola no número). Abaixo de 50 é exato; com "somente os 50 primeiros" é teto. Rótulo sem
  número + tabela vazia = zero.
- Fatia com ≤ 30 cabe na 1ª página; acima, divide ao meio, **mais recente primeiro**. Pai exato exige
  soma das fatias igual ao total, senão `retry`. Dia único acima de 30, orçamento
  (`max_buscas_particao`, 40) ou tempo (`tempo_max_s`, 700) esgotados viram `periodos_pendentes` e
  `relacao_truncada=true`, nunca ausência; lista vazia com pendência é `retry`.
- **Em largura, por nível:** os captchas do nível saem juntos (`TencentCaptcha::resolverVarios`, até
  `buscas_paralelas` = 8), então o tempo cresce com a profundidade. Sequencial estourava o job.
- Falha passageira (AJAX redirect para `login.seam`, 502) volta à fila do nível seguinte, até 3× por
  fatia; cada tentativa gasta o orçamento. O custo conta todo captcha resolvido.
- Fichas da conferência de OAB: 5 por vez (`Http::pool`), sem captcha, fora das evidências.
- Fichas abertas depois da partição (até `max_fichas`, 3): ficha que falha deixa o processo sem
  movimentos (`fichas_truncadas`) e a relação paga sai; queda de conexão encerra as fichas seguintes;
  a página cuja conexão cai é repetida uma vez. Por número, sem ficha é `retry` (24/11/2026, lote 1170).
- **Janela de total exato (31 a 49)** já traz 30 processos na página: busca só a metade recente; se ela for
  folha e as duas listas (por `ca=`) somarem o total, a antiga é dispensada, senão é buscada. O pai também
  fecha quando a página dele mais as metades buscadas somam o total, mesmo com metade pendente (24/11/2026).
- **Parâmetros:** `periodos` (lista `de`/`ate`, até 50) busca só essas janelas, mais recente primeiro,
  juntas em largura; inválido é `fatal` sem gasto. `max_buscas` só reduz `max_buscas_particao`.
- 🔴 `ca=` é estável dentro do dia e **muda entre dias** (24/11: 90 de 90). Juntar relações de dias
  diferentes é por CNJ no 1º grau; no 2º grau o CNJ se repete (embargos, agravo interno).
- **OAB:** o filtro OAB do portal volta vazio (BA40895, com e sem zeros) mesmo com processos. A busca
  usa o nome do advogado tirado da Militância (`TjbaMilitanciaCarteira` devolve `nome`); confirma o
  CNJ que a Militância lista e, para o resto, lê a ficha (sem captcha): "NOME - OAB UF000000
  (ADVOGADO)" confirma, ausência descarta como homônimo (`homonimos_descartados`); ficha não lida
  fica candidata. OAB sem atuação na Militância = `nao_encontrado` sem captcha.
- Vigilância passa `autuacao_desde` = última varredura − 7 dias (normalmente 1 busca por dia).
- Job: `orcamento_job.extra_por_fonte` +300 s para as duas chaves.
- Preço (2026-10-06): R$ 3,00 no Gratuito (`advocacia.precos`, fora do preço fixo por plano e do
  desconto duplo); planos pagam desconto % sobre ele; custo para o Comercial e o piso vem de
  `advocacia.custo_proprio` (R$ 0,40 estimado — recalibrar pelo `provedor_custos`).


## Investigação de vias públicas adicionais

Em 2026-10-04, menu eproc publicou pautas de audiências (inclui filtro OAB/UF) e índice de sessões de julgamento, ambos acessíveis sem login/captcha. Duas buscas de audiência (OAB BA40895 e vara piloto 80500003) e listagem de sessões retornaram vazias; não homologadas como descoberta, nem prova de ausência. Link oficial SAIPRO respondeu WAF403/HTTPS404. Evidências detalhadas no ledger; nenhuma nova fonte comercial ativada por essa investigação.

## Estado e evidência

Em 2026-10-04, o eproc 1º e SAJ histórico 1º/2º estavam ativos desde o dia anterior. PJe RichFaces
por número nos dois graus e Projudi público de 1º grau foram integrados na mesma data.
Gates `EPROC_TJBA_1G_HABILITADO=true` e `TJBA_SAJ_HABILITADO=true`; app, três workers e
scheduler com config publicada. CPF positivo e CNPJ positivo no legado permanecem sem prova.
Escopo homologado em outubro: eproc (piloto INSS), e-SAJ histórico, PJe RichFaces por número e por partes (partição por data, desde 2026-10-05) e Projudi público ativo. Smokes reais e custo em
[smokes.md](smokes.md); portas em [catalogo.md](catalogo.md).

| Eixo | eproc 1º grau | API oficial, apenas SAJPG/SAJSG |
|---|---|---|
| Número | positivo, ficha 29/29 eventos | positivo, dois graus e fichas 82/296 eventos |
| CNPJ | positivo, 34 processos (INSS) | alvo pequeno 204; INSS timeout; positivo pendente |
| CPF | CPF autorizado pelo usuário retornou vazio; positivo pendente | ocorrência positiva pendente |
| Nome | positivo, seleção de pessoa seguida de ficha | positivo; resposta mistura sistemas, filtrar |
| OAB | positivo, 2 processos | positivo: número+UF, 133 SAJPG e 59 SAJSG |

Uma ficha eproc tinha eventos de 11/11/2025 a 17/09/2026. As fichas SAJ medidas tinham eventos
somente até 2010/2020: prova de consulta histórica, **não de atualização corrente**. Sem SLA,
censo estadual ou limite de paginação comprovado. **Eproc 2º grau não existe por desenho**
(2026-10-05): o Decreto Judiciário 835/2025 restringe o eproc à competência delegada
(previdenciário contra o INSS) nas 2ª e 3ª Varas Cíveis de Santo Antônio de Jesus, e o art. 6º
manda os recursos ao PJe do **TRF1** — atualmente fonte independente, com contrato e limites na
[ficha TRF1](../trf1/README.md), sem inclusão automática no escopo desta fonte TJBA.
[Cronograma oficial](https://www.tjba.jus.br/portaleproc/cronograma/)
declara implantação gradativa e lista competência delegada em Santo Antônio de Jesus.

## Contrato eproc medido

- Origem `https://eproc1g.tjba.jus.br/eproc/`.
- GET `externo_controlador.php?acao=processo_consulta_publica`.
- POST `externo_controlador.php?acao=processo_consulta_publica&acao_origem=principal&acao_retorno=processo_consulta_publica`.
- Campos: `txtNumProcesso`, `txtNumChave`, `txtNumChaveDocumento`, `txtStrParte`, `chkFonetica`,
  `txtCpfCnpj`, `txtStrOAB`, `rdoTipo`, `txtInfraCaptcha`, `hdnInfraCaptcha`,
  `hdnInfraSelecoes`, `hdnInfraPrefixoCookie`, `hdnInfraTipoPagina`.
- PNG inline, 2Captcha imagem case-sensitive; mesma sessão/cookies no formulário, captcha,
  POST e seleção. Não precisou login, chave nem proxy nos smokes positivos.
- Nome devolve **Lista de Partes**, com documentos mascarados; seguir link
  `acao=processo_consulta_nome_parte_publica&id_pessoa=...` após seleção. Homônimos exigem
  desambiguação; não selecionar arbitrariamente. `chkFonetica=N` exato, `S` fonético.
- Três fichas endereçadas abriram fora da sessão original sem captcha: 29/29, 9/9 e 1/1
  eventos (0,41–1,41 s), custo motor zero. Reutilizar acompanhamento/completação; validade do
  hash após dias ainda não medida.
- Motor existente leu relação, ficha e todos os eventos. HTML desconhecido/captcha recusado
  é retry, nunca ausência. Parser nominal implementado: segue até cinco candidatos, com
  orçamento compartilhado de fichas. Todos são hipóteses de identidade; não escolhe um homônimo
  arbitrariamente nem recebe `alvo_nome` como eixo de pesquisa.

## Contrato da API oficial para o legado SAJ

O [portal oficial](https://www.tjba.jus.br/portal/busca-resultado/) publica no HTML e no JS
`wp-content/themes/tjba2026/assets/js/script.js` a base
`https://consultaprocessualapi.tjba.jus.br/api/processos`.

| GET relativo à base | Retorno |
|---|---|
| `/numProcessoCnj/{valor}` | lista de processos |
| `/cpfCnpj/{valor}` | lista (positivo ainda pendente) |
| `/nomeParte/{valor}` | lista de processos |
| `/numOab/{valor}` | lista; **número+UF** (`173477SP`), sem zeros artificiais |
| `/nomeAdvogado/{valor}` | publicado no JS; sonda com erro HTTP sem status capturado |
| `/{id}/detalhes` | objeto com `partes[]` e `movimentacoes[]` |

Sem token, login ou captcha nas sondas. Valor deve ser escapado como segmento URL. 204 sem
corpo é resultado vazio; timeout/erro HTTP não é ausência. 200 retorna array, sem metadados de
paginação observados: não assumir completude ilimitada.

Lista inclui `id`, `numProcessoCnj`, `classe`, `assunto`, `sistemaOrigem`, `codVara`,
`codVaraCnj`, `distribuicao`, `link`, `nivelSigilo`, `segredoJustica`, `dataDistribuicao`,
`valorCausa`, `codComarca`, `codComarcaCnj`, `descComarca`, `partes`, `codClasseCnj`.
Movimentos: `dataMovimento`, `descricao`, `codMovCnj`, `desLinguagemSimples`.
Filtrar **SAJPG/SAJSG**; conservar origem/grau/id, pois um CNJ pode ter dois registros de graus
diferentes. Não tratar PJE1G como e-SAJ. Número eproc conhecido retornou 204 nesta API.

🔴 **`/cpfCnpj/{valor}` tem positivo desde 06/11/2026, e a linha "positivo ainda pendente" da tabela
acima está vencida nos DOIS graus** (07/11/2026: 24 processos SAJPG e 3 SAJSG no mesmo CNPJ, cada
desfecho repetido em segunda corrida).

🔴 **UMA resposta serve os dois graus.** O caminho é o MESMO (`/cpfCnpj/{doc}`) e a separação por
grau é só o filtro `sistemaOrigem` em memória; logo `tjba_saj_primeiro_grau` e
`tjba_saj_segundo_grau` fazem **duas requisições idênticas** à origem e cada uma descarta as linhas
da outra. Contrato a partir de 07/11/2026:

- o provider conta as linhas descartadas pelo recorte e publica `relacao_outro_sistema` **sempre**,
  não só quando a lista filtrada fica vazia;
- lista filtrada **vazia** com `relacao_outro_sistema > 0` → `INDETERMINADO`, `nada_consta: false`
  (a origem conhece o documento; afirmar ausência seria mentir sobre uma busca que deu resultado);
- lista filtrada **cheia** com `relacao_outro_sistema > 0` → `Positiva`, e a mensagem declara
  "a mesma relação traz ainda N processo(s) fora do acervo desta fonte, em outro sistema ou grau";
- `204` segue sendo `Negativa` de verdade — ali a origem é quem declara o vazio.

⚠️ `retry` com "A API do TJBA não respondeu à pesquisa" é **timeout de 45 s**
(`consultas.providers.tjba_saj.timeout`), o teto de volume de litigante massivo. É reprodutível por
alvo (medido 2×2 em 07/11), então não é instabilidade e não é veredito de ausência.

⚠️ **Acervo congelado, medido e não suposto:** 10 fichas abertas do CNPJ de 24 processos não têm
**nenhum** movimento em 2025 ou depois; o mais recente do conjunto é 22/07/2021 e as distribuições
vão de 1988 a 2020. `FonteAcervoHistorico` continua correto, e com ele a SAJ fica fora de
monitoramento e de `TribunalRouter::fontesPorDocumento()` (vigilância). Isso **não** é o mesmo eixo
da descoberta do kit, que é `config/varredura_judicial.php` e não lê a interface.

O e-SAJ direto (`esaj.tjba.jus.br`, `/cpopg/open.do`, `/cposg/open.do`) deu timeout direto e
502 via ISP com controles positivos. Proxy residencial deu 504 inclusive nos controles:
problema de transporte do proxy, não prova de veto TJBA. Não corrigimos nem recarregamos proxy.

## Implementação entregue

- `TjbaEprocPrimeiroGrauFonte` → `EprocProvider`, agora com eixo `nome_parte` homologado somente
  nos portais que declaram `busca_nome`. Busca exata, preservação de sessão, limite de candidatos
  e de fichas; homônimos identificados como hipótese.
- `TjbaSajPrimeiroGrauFonte`/`TjbaSajSegundoGrauFonte` → `TjbaSajProvider`, REST oficial, filtro
  estrito SAJPG/SAJSG, normalizer e partes adaptados, evidência JSON (não tela inventada), limite
  de bytes/processos/fichas, 204 separado de retry, número conferido, acesso restrito recusado.
- `FonteAcervoHistorico` impede SAJ de anunciar monitoramento/vigilância e de substituir a capa
  atual ou disparar alertas no persistidor. Histórico fica no resultado/comprovante da consulta;
  os dois graus/IDs são preservados ali. Banco operacional tem uma linha por usuário+CNJ.
- Registry/resolver, config, catálogo, preço por plano, marca TJBA e presenter ligados. Escada
  padrão das fontes processuais próprias; custo interno eproc estimado R$ 0,04/tentativa, origem
  SAJ R$ 0. Não substituir PJe/Projudi. **Roteamento pelo número (20/10/2026):** o eproc só
  reconhece o sequencial `5…` (`prefixosDoSequencial`); `80…` e demais vão ao PJe 1º grau, depois
  PJe 2º/Projudi, com o eproc por último entre as alternativas. A regra antiga ("sem heurística de
  primeiro dígito") valia quando o eproc era a única fonte vendável e mandou ao eproc sete
  processos PJe monitorados em 19/10 — ver [smokes](smokes.md#2026-10-19--roteamento-por-número-u583).
- `tjba:processos` é uma sonda sem cobrança ou persistência de cliente. PJe, eproc e Projudi
  podem gastar captcha e exigem `--permitir-paga`, inclusive com `--processo`. A SAJ permanece
  gratuita. A sonda PJe aceita número, CPF ou CNPJ. A pesquisa por advogado fica na carteira.
  `--json` inclui a resposta e a normalização. `--somente-relacao` evita o detalhamento da relação.

```bash
docker exec -u www-data oficialdata-app-1 php artisan tjba:processos --sistema=eproc --cnpj=29979036000140 --permitir-paga
docker exec -u www-data oficialdata-app-1 php artisan tjba:processos --sistema=saj --grau=2 --oab=SP173477 --somente-relacao
```

### Validação e pendências reais

22 testes TJBA; regressões eproc e persistência passaram (74 no conjunto anterior, antes da
adição do teste de apresentação). Smokes pelo código integrado comprovam número/CNPJ/OAB/nome
eproc e número/OAB SAJ; nome SAJ já comprovado na API. O CPF fornecido retornou vazio nas duas
origens: não certificar positivo por isso. CNPJ massivo no legado deu timeout; pequenos deram
204. Testes unitários validam contrato e preservação de zeros, mas não substituem ocorrência real.

- [x] Implementar, homologar e ativar as três fontes e o comando de quatro eixos.
- [x] Bloquear legado SAJ no monitoramento e em alterações do acervo atual.
- [ ] Comprovar CPF positivo e CNPJ positivo no SAJ com alvo autorizado de ocorrência conhecida.
- [ ] Repetir ficha eproc após dias para medir longevidade do hash; sem prometer SLA ou acervo integral.

Checagens amplas encontraram divergências anteriores fora desta mudança: nomes do TJRJ em
config já modificados versus expectativas antigas, e `ccc_ie` sem marca. Cache de views no
container de teste estava root-owned; propriedade corrigida somente nele, sem tocar produção.
Revisão automática bloqueou testes adicionais derivados de documentos de terceiros da carteira
OAB por falta de autorização específica; nenhuma consulta derivada foi executada.

Comparado a SP: Bahia medido usa formulário clássico, OCR e consulta pública, com todos os
29 eventos da ficha sem chave. SP tem consulta unificada própria, Turnstile/IP residencial,
restrições de descoberta e janela pública de eventos; nome também depende do índice de
Distribuição. Não transferir essas exigências de SP sem medir na Bahia.

## Evidências e log

Scripts e respostas privados: `/var/www/html/storage/app/arquivo-assets-20261015/historico-referencia/smokes/tjba-20261003/`.
Smokes com configuração isolada, sem débito/persistência de cliente. Ativação publicada depois
dos testes: runtime confirmou três fontes prontas e selecionáveis, cobertura BA somente 1º grau.
Treze tarefas 2Captcha: **US$ 0,0715** total, US$ 0,0055 cada; custo configurado R$ 0,04 é
estimativa conservadora, não conversão conciliada do valor USD. Uma tarefa foi recusada pelo
portal; repetição correta, falha não virou ausência.

- 2026-10-03 — Contrato preliminar publicado antes das chamadas pagas; depois comprovados
  eproc por número/CNPJ/OAB/nome, vazio CPF e API oficial SAJ por número/nome/detalhes.

- 2026-10-03 — Três fontes e comando implementados/ativos; OAB SAJ corrigida para número+UF,
  contrato histórico isolado do acompanhamento e do acervo atual; CPF/CNPJ positivos pendentes.

### 16/12/2026: 2º grau dividido, número CNJ, ficha e filtros de nome e OAB

Autorizado pelo Felipe, sete captchas pagos (R$ 0,28 estimado), provas em [smokes](smokes.md).

- **Divisão por data no 2º grau:** Coelba, três captchas, 87 s, **100 CNJs distintos** (1991 a 2005) e quatro faixas
  declaradas como não pesquisadas. Mesmo comportamento do 1º grau; a faixa dos últimos 5 anos também trouxe CNJs
  antigos. Alguns números do 2º grau trazem sufixo de recurso (`...8.05.0233R1`): não são CNJ de 20 dígitos e
  `numeroCnj()` os recusa.
- **Busca por número e ficha, dois graus:** um captcha cada. 1º grau (`8004834-37.2018.8.05.0074`), 14 s: foro, vara,
  distribuição, partes com advogado, 19 movimentações e 3 peças. 2º grau (`0149923-15.2005.8.05.0001`), 33 s:
  colegiado, 100 movimentações e 32 peças. `ficha_por_numero_obrigatoria` passou nos dois. O juiz não saiu: nenhum
  movimento padronizado o nomeia nesses dois processos. Uma tentativa anterior do 1º grau morreu no solver
  ("captcha não resolvido", sem custo) e passou na segunda.
- **Filtros que a API reconhece** (sem captcha, a validação do servidor vem antes da checagem do captcha):
  `nomeParte` e `nomeAdvogado` (exigem dois nomes), `OAB` (número, ou número-letra) com `estadoOAB`,
  `classeJudicial` e `numeroProcessoReferencia`. Parâmetro inexistente cai em "Pelo menos um dos critérios de
  pesquisa deve ser informado". O front limita a autuação a 12 meses quando a busca não tem número, parte nem
  documento; o servidor não recusa faixa maior antes do captcha.
- 🔴 **O filtro OAB não funciona na 2.x; o nome do advogado, sim.** BA25510 (advogada da Coelba na ficha acima),
  1º grau, autuação de 16/12/2025 a 16/12/2026: `200`, **0 processos**. A mesma advogada por `nomeAdvogado`, mesma
  janela: `200`, **50 processos e o aviso de corte** ("somente os 50 primeiros"), CNJs de 2026. Igual ao RichFaces em
  05/10 (BA40895 vazio pela OAB). `pageInfo.size` volta 100 qualquer que seja o `size` pedido.
  A [carteira de 20/12](#carteira-oab-no-pje-2x) aproveita o nome da Militância e confere a
  inscrição nas fichas dos dois graus, com divisão por data no corte de 50.
