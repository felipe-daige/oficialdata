---
status: em-andamento
atualizado: 2026-12-25
owner: OficialData
tags: [provedor, origem, cnj]
---

# CNJ — fontes e integrações

## Serventia por CNS (Justiça Aberta, público) — 25/12/2026

API do site novo do Justiça Aberta (`justicaaberta.cnj.jus.br`, SPA), sem login e sem custo:
`GET https://justicaabertaapi.cnj.jus.br/v1/api/serventias/{cns}` (CNS só com dígitos; `00.756-7` dá
404) devolve `denominacao_fantasia`, `denominacao_padrao`, `status`, `situacao_juridica_cartorio` e
`atribuicoes` ("Registro de Imóveis | Notas | ..."); `.../{cns}/localizacao` devolve endereço,
telefone, e-mail e `cidade{nome, uf, codigo_ibge}`. CNS desconhecido = 404 com `message`. A listagem
geral (`/api/serventias/extrajudiciais`) exige login (401).

Uso: `App\Services\Consultas\Cartorio\ServentiaPorCns` (config `cartorio.cnj_serventias`, cache de
30 dias por CNS, 1 dia para CNS desconhecido, nada em falha de rede). Endereça a matrícula de uma
parcela do SIGEF, que só traz o CNS: a CNJ dá a cidade do cartório (parcela de Jaborandi/BA está no
Ofício único de Coribe) e o número sai do catálogo do ONR (`cartorio_serventias`), único da cidade ou
escrito no nome. Sem isso, vai a cidade sem número. Não preenche `cartorio_serventias.cns`.

## Revisão processual PF para o kit — 01/11/2026

SEEU tem contratos diferentes: caminho público próprio consulta CNJ conhecido; revenda pode declarar documento, mas a prova 200 histórica com CNPJ não valida CPF. Consulta própria por CNJ não é descoberta nacional documental. Manter fora da admissão automática PF e não prometer certidão ou antecedentes completos.

Referências: [contrato SEEU nesta ficha](README.md#seeu-público-próprio-por-cnj--14102026) e `CnjSeeuProcessosFonte`. Sem nova consulta, emissão, gasto, credencial ou ativação PF.

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [cnj-improbidade](cnj-improbidade.md): contrato/contexto técnico existente; observar sua data.
- [improbidade-catalogo](improbidade-catalogo.md): contrato/contexto técnico existente; observar sua data.
- [improbidade-smokes](improbidade-smokes.md): contrato/contexto técnico existente; observar sua data.
- [improbidade](improbidade.md): contrato/contexto técnico existente; observar sua data.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `cnj_improbidade`, `datajud`, `infosimples`.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-12-25 — Serventia por CNS pela API pública do Justiça Aberta (`ServentiaPorCns`): cidade e nome do cartório de cada parcela do SIGEF no mapa da propriedade, número pelo catálogo do ONR. Medição R$ 0 em [smokes](smokes.md#2026-12-25--serventia-por-cns-no-justiça-aberta-r-000).
- 2026-12-24 — 🔴 **DataJud: chave pública trocada pelo CNJ.** A configurada passou a devolver `401` em todos os índices (o canário `rpa:canario-publico` marca `AUTENTICACAO_RECUSADA` desde antes de 12/12, nos logs que ainda existem). A vigente da [Wiki](https://datajud-wiki.cnj.jus.br/api-publica/acesso/) foi lida em 24/12 e aceita em POST grátis (`api_publica_tjrr/_search`, `size=1`: `429 es_rejected_execution_exception`, fila do CNJ, não recusa de chave; a velha, no mesmo minuto, `401`). Default de `consultas.datajud.api_key` trocado; o `.env` não define `DATAJUD_API_KEY`. `datajud_historico` não está na vitrine e não teve pedido em 14 dias, então ninguém foi cobrado sem entrega.
- 2026-12-03 — Regra da reserva num lugar só (`PdpjProcessosFonte::cabeComoReserva`), lida pelo modal "Buscar processos" e pela busca nacional; no TJMG a combinada entra ao lado da própria ([motivo](../tjmg/README.md#log)).
- 2026-11-23 — 🔴 **PDPJ: `503` em massa desde 18/11 às 23h** (busca por documento, `/api/v2/processos`). Registros dos atendentes: 18–19/11 0 de 466 pesquisas com `503`; 21/11 75%; 22/11 82% e nenhum `200` (só `404` = nada encontrado, legítimo). O `503` é JSON da APLICAÇÃO do CNJ ("Serviço indisponível, tente novamente mais tarde", com `correlationId`), depois de aceitar o Bearer, e aparece nas DUAS sessões (`:90` e reserva); a sonda já falhava antes das rajadas das buscas. Começou logo depois da maior rajada nossa (456 pesquisas em 3 h em 18/11, inclusive INSS com dezenas de milhares de linhas). Felipe: não está instável para todo mundo. Hipótese em aberto: limite por usuário ou por IP. Feito (R$ 0, TDD em `docker/rpa/testes/pdpj-atendente.test.mjs`): `503` com corpo da aplicação conta como sessão VIVA (`cnj: instavel` no status), 1 pedido por sonda em vez de até 3, sonda a cada 5 min (era 2), status.json regravado a cada 1 min sem nova sonda (o Laravel e o vigia dão o atendente por morto acima de 300 s), e cada busca com `5xx` registra mensagem e `correlationId`. Antes: até ~4 mil pedidos/dia só de sonda nas duas sessões; e com 3 `503` a instância parava de atender por 2 min. Duas instâncias relançadas pelo `pdpj-atendente.sh`, sessões preservadas.

- 2026-10-08 — SEEU: normalização defensiva e corte local do resumo explícito, sem liberar gates/roteamento nem consumir InfoSimples. Homologação GO bloqueada; investigação/contrato em [TJGO](../tjgo/projudi.md#ampliacao-gratuita--contratos-e-limites-verificados-em-08102026), provas em [smokes](smokes.md#2026-10-08--seeu-revisao-gratuita-no-recorte-go).

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.

## SEEU complementar — verificação em 12/10/2026

A ressalva criminal TJMS `Sem SEEU` foi incorporada ao catálogo, em nível atenção, com texto
compartilhado de leitura. Natureza criminal baseada no PDF real 664117: `feitos criminais`.

A fonte existente `cnj_seeu_processos` consulta processos via InfoSimples; não emite a certidão
complementar. Continua com gates próprios, sem homologação PF/MS nesta sessão. Consulta processual
não substitui certidão. A medição de WAF de 08/10 é histórica, não prova indisponibilidade atual.

O [manual oficial SEEU](https://docs.seeu.pje.jus.br/docs/documentacao-tecnica/manual_certidao_antecedentes/)
documenta o SOAP `certidaoAntecedentesCriminaisWebService`: exige usuário jurídico externo e senha,
nome, filiação materna, nascimento, finalidade e CPF do solicitante. Finalidade Civil classifica a
certidão; Criminal destina-se a servidores internos. Pode filtrar tribunal. O serviço fornece dados
para confecção da certidão: ainda é necessário comprovar emissão de documento oficial para MS.
As [instruções de autenticação](https://docs.seeu.pje.jus.br/docs/documentacao-tecnica/requisitos_autenticacao_webservices)
orientam solicitar usuário e código do serviço ao administrador nacional. Não há acesso autorizado
comprovado para esta plataforma. Próximo passo: confirmar elegibilidade/credencial e homologar o
contrato e documento; não anunciar cobertura integral nem usar acesso interno indevido.
Nenhuma solicitação de acesso enviada e nenhuma chamada paga SEEU realizada nesta pesquisa.

## Consulta pública SEEU — 13/10/2026

Pesquisa autorizada pelo usuário após informar não possuir CNJ de controle. Entrada pública oficial redirecionou para `https://seeu-consulta-pub.pje.jus.br/seeu/processo/consultaPublica.do?actionType=iniciar`. AWS WAF resolvido pelo recurso compartilhado em sessão residencial persistente; manter o mesmo cookie jar/saída no formulário e POST. Validar host efetivo antes de reutilizar sessão; não enviar cookies SEEU à PDPJ. HTML ISO-8859-1; ação do POST derivada do JS/formulário da sessão.

Três CNJs completos encontrados em páginas públicas indexadas foram conferidos na origem: dois resultados positivos e um não encontrado, todos segmento GO. Indexação apenas selecionou controles; resposta oficial é a prova. Negativo não comprova ausência histórica. As respostas positivas contêm ficha pública (classe, assunto, nível de sigilo, juízo e partes) e link complementar `https://marketplace.pdpj.jus.br/?numeroProcesso=<CNJ>`; movimentos carregam por AJAX próprio ainda não coletado; autenticação PDPJ e abrangência permanecem sem homologação. Sem acesso interno, certidão ou conector público comercial nesta rodada.

Fonte `cnj_seeu_processos` continua via InfoSimples/gates próprios; medição não homologa revenda nem libera dados sensíveis. Não criar `tjgo_seeu` ou declarar cobertura geral8.09. Certidão complementar SOAP continua na frente separada acima.

- [x] Formulário público e controles positivos GO obtidos sem amostra do usuário.
- [ ] Implementar/validar conector, paginação, ficha/atos e política de acesso antes de liberar oferta.

Log13/10/2026: WAF inicial solucionável e dois positivos públicos encontrados; detalhes/PDPJ/entrega comercial pendentes. [Ledger](smokes.md#2026-10-13--seeu-publico-com-controles-go).


### Auditoria offline das fichas e PDPJ — continuação de13/10/2026

Correção da leitura anterior: os controles0/2 já salvos são fichas `processoBuscaForm`, com título/CNJ, classe386, assunto7791, sigilo explícito Público, comarca, competência, juízo, datas, juiz, Extinto e partes. O link PDPJ é complementar; não prova que a ficha só exista ali. Movimento permanece não coletado: HTML contém `AjaxJspTag.HtmlContent` direcionado ao bloco `idAjaxMovimentacoesmov1Grau1`, POST `dummy=true` para `/seeu/ajaxUtils.do?_tj=<valor fornecido pela sessão>`. Derivar da resposta, sem enumerar ou copiar token entre sessões; não tratar o carregamento pendente como lista vazia.

GET sem identificadores em `marketplace.pdpj.jus.br/` chegou ao portal Jus.br/serviços; HTML manda navegar a `https://www.jus.br/?sso_auth`. Seguimento público chegou HTTP200 ao formulário SSO no host `sso.cloud.pje.jus.br`, client_id jusbr. Nenhum login ou credencial usado; isso não homologa acesso autenticado. A revisão automática recusou abertura com CNJ de controle; autorização específica solicitada, nenhuma tentativa indireta.

Provas privadas em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/tribunais/tjgo/tjgo-continuacao-20261013/seeu-auditoria-offline.json` e HTMLs públicos. Custo novoR$0. Conector público/atos/PDPJ continuam pendentes; gates comerciais preservados.


## SEEU público próprio por CNJ — 14/10/2026

`SeeuPublicoProvider`/`SeeuPublicoParser` integrados ao `ProviderResolver` e à chave nacional existente `cnj_seeu_processos`. Seleção `CONSULTAS_CNJ_SEEU_PROVIDER=seeu_publico`, gate `SEEU_PUBLICO_HABILITADO=false` default; allowlist pública e liberação sensível anteriores continuam obrigatórias. Default InfoSimples preserva params CPF/CNPJ. Caminho próprio aceita **somente CNJ válido** e não descobre por documento, não faz fallback faturável, não cria card TJGO, não declara cobertura geral de tribunal (`tribunaisAtendidos=[]`).

Host fixo `https://seeu-consulta-pub.pje.jus.br`. GET `/seeu/processo/consultaPublica.do?actionType=iniciar`; 405 Human Verification só permite uma tarefa AWS WAF em egresso residencial `Egresso::para('seeu_publico', sessão)`. Mesmo jar/saída para formulário, token e POST. Contrato do form `buscaProcessoForm`, ação derivada do JS oficial da sessão; `numeroProcesso=<CNJ>`, `processoPageNumber=1` e campos do formulário. Destino https/host/caminho conferidos, redirects desabilitados; nenhum login.

Ficha exige `processoBuscaForm`, título com o mesmo CNJ, `Nível de Sigilo=Público`, classe/assunto/comarca/juízo. ISO-8859-1 convertido com metas antigas removidas do DOM; filiação/identidade não completadas. Partes por polo e Informações Gerais preservadas. AJAX de `varAjaxMovimentacoesmov1Grau1` derivado da **mesma ficha**, POST `dummy=true`, Referer da ação que abriu a ficha e `X-Requested-With=XMLHttpRequest`; executado imediatamente antes de consultar qualquer outro CNJ. Contexto processual é da sessão: usar URL de ficha anterior com sessão já consultando outro feito produziu acesso negado na prova histórica, não incapacidade permanente da origem.

Tabela exigida `idTableMovimentacoesmov1Grau1`, linhas `mov1Grau...`, cinco células (Seq./Data/Evento/Movimentado por). Parser confere eventos únicos e sequência 1..máximo, sem lacunas, ordena decrescente; tabela parcial/vazia/negada HTTP 200 é retry sem negativa/ficha parcial. Atos `INVALIDO` ficam no cru/comprovante, fora da trilha válida. Persistência mantém eventos distintos com mesma data/texto por sequência própria `seeu_eventos_sequenciados`, preservando compatibilidade Projudi. Dados/atos conferidos nos dois controles GO: 107/270 recebidos, 106/266 válidos gravados, replay sem duplicatas/notificações.

`RespostaProvider.paginas` entrega ficha e atos como comprovantes derivados, removendo scripts/inputs/URLs de sessão, hash dos HTMLs saneados. É prova de consulta, não certidão ou inteiro teor/documento oficial. HTML cru investigativo permanece privado; cookies/credenciais não entram no produto.

PDPJ/Jus.br: navegador humano existente abriu uma aba própria em `https://www.jus.br/?sso_auth` e chegou ao formulário completo em `sso.cloud.pje.jus.br` (nome/senha), sem credenciais inseridas. Sessão gov.br de outros serviços não comprovou login aqui; falta sessão autorizada/ação humana. Não copiar cookies de SEEU/PDPJ entre hosts nem chamar login de sucesso HTTP 200. SOAP/certidão complementar mantém contrato e pendências próprios.

- [x] Conector por CNJ, ficha/atos reais GO e persistência/replay integral em banco exclusivo.
- [x] PDPJ autenticado e consulta geral por CNJ com resposta TJGO real em15/10 (abaixo).
- [ ] Descoberta documental/paginação multirregistro, renovação de sessão e integração comercial PDPJ conforme gates anteriores.

- 2026-10-14 — SEEU público próprio por CNJ implementado e medido com fichas/107–270 eventos; AJAX na mesma sessão e acervo sem perda/replay comprovados, PDPJ pede login humano. [Ledger](smokes.md#2026-10-14--seeu-público-ficha-ajax-e-acervo-reais).

Provider próprio incluído em `consultas.providers_gratuitos` para não anunciar fatura de revenda nos smokes; isso não significa captcha/tráfego gratuito. Seleção por número continua sujeita aos gates descritos acima.


## PDPJ/Jus.br autenticado — 15/10/2026

Login concluído pelo usuário no navegador humano existente, via gov.br/certificado. A entrada `https://www.jus.br/?sso_auth` usa Keycloak `sso.cloud.pje.jus.br/auth/realms/pje/` e broker `acessogovbr`. O agente não digitou credenciais nem resolveu desafio com serviço pago. A sessão autorizada abriu os dois serviços oficiais; não copiar cookies ou tokens entre hosts.

**Processos gerais:** entrar por `https://portaldeservicos.pdpj.jus.br/`, que abriu `/home`. A rota de catálogo `/consulta` ficou em Carregando na primeira visita; isso não significou falha do login. Formulário efetivo `input[name=numeroProcesso]`, busca pelo botão Buscar. Controle público previamente usado no Projudi `5582515-22.2022.8.09.0011`: resposta HTTP200 em `/api/v2/processos`, total1, CNJ conferido, tribunal TJGO, sigilo0, tramitação ativa com157 movimentações e9 partes. Não houve coleta de documentos integrais nem comprovação de descoberta por CPF/CNPJ, paginação ou cobertura integral.

**Consulta Criminal:** `https://consulta-criminal.pdpj.jus.br/` chegou autenticado a `/tela-consulta`; campos `strCpf`, `strNome`, `strNomeMae`, `strDataNascimento`. O próprio serviço declara escopo exclusivo SEEU e informa que a consulta não constitui folha de antecedentes. Formulário autenticado não comprova consulta por CPF: nenhuma foi submetida. A conferência de identidade da entrada própria disponível não coincidiu integralmente com o perfil autenticado; teste documental suspenso, sem enviar CPF de terceiro ou salvar esse documento no catálogo.

**Encadeamento reutilizável:** `docker/rpa/ferramentas/govbr-encadear.mjs` declara os alvos `pdpjprocessos` e `pdpjseeu`, grupo `pdpj`. Reconhecimento exige host, caminho e campos reais. O broker gov.br já era suportado. Usar `--nova-aba` no navegador compartilhado para preservar as abas anteriores. O monitor compartilhado agora inclui ambos os serviços, com GET de observação e reentrada por SSO quando possível, sinais independentes e sem copiar cookies. Expiração/renovação após perda real e integração comercial continuam sem homologação; `VIVO` comprova o formulário reconhecido nesta leitura, não disponibilidade contínua ou consulta comercial.

- [x] Login humano, formulários autenticados e positivo público TJGO por CNJ comprovados.
- [ ] Conector comercial com sessão renovável, descoberta documental/paginação e persistência/replay por essa origem; gates existentes preservados.
- [ ] Resultado real da consulta criminal por documento próprio com identidade conferida; certidão complementar SOAP mantém requisitos separados.

Log15/10/2026: login PDPJ resolvido, consulta pública TJGO real com157 atos e alvos incluídos no encadeamento;30 testes de lógica aprovados. Provas sanitizadas em `storage/app/arquivo-assets-20261015/historico-referencia/pdpj-20261015/`; [ledger](smokes.md#2026-10-15--pdpj-autenticado-e-consulta-tjgo). Sem nova despesa.

## Portas do ES medidas — 06/11/2026 (R$ 0,00)

Motivo: o TJES não tem consulta pública (`300` → base nacional do CNJ) e o `pje.tjes.jus.br` tem
verificação humana da AWS WAF na frente. Medição das portas oficiais, sem gastar e sem login novo:

| Porta | Resultado | Leitura |
|---|---|---|
| `comunicaapi.pje.jus.br/api/v1/comunicacao` (DJEN) | **200**, grátis, sem login | números reais do TJES colhidos para teste; é o que já sustenta `djen:varrer-numeros` |
| `portaldeservicos.pdpj.jus.br/api/v2/processos` | **401** sem sessão | é a rota que deu TJGO com 157 movimentos em 15/10; exige sessão gov.br viva |
| `api.pdpj.jus.br/processos/{cnj}` | **403** | API institucional — depende de credencial PDPJ, caminho sem captcha e sem humano; **não solicitada** |
| DataJud `api_publica_tjes/_search` | **timeout** direto; **429 `es_rejected_execution_exception`** pela saída residencial | fila de busca cheia NO CNJ. Não é chave revogada nem bloqueio do nosso IP: a raiz responde `401` em 0,1 s e o `_count` também expira |

🔴 **Sessão PDPJ caída desde 06/11 05:45** (`sso.acesso.gov.br/login` no espelho do keep-alive), então
a medição do ES por PDPJ ficou pendente de login humano. Ferramenta pronta:
`docker/rpa/ferramentas/pdpj-medir-es.mjs` (copiada para `/estado/govbr-manter/`) — mede número,
partes, movimentos e testa DESCOBERTA por documento (`documento`, `cpfCnpj`, `numeroDocumento`,
`cpf`, `cnpj`, `documentoParte`), gravando resumo sem PII em `/estado/pdpj-es/`.

⚠️ O Chrome do gov.br (`:90`, perfil `/estado/chromes/govbr-recuperacao/perfil`) sobe sem
`--remote-debugging-port`: `/json/version` devolve **404** e o `DevToolsActivePort` do perfil pode
apontar porta velha (dizia 42285 com o 9222 também em escuta). Conectar por perfil, não por porta,
e contar com o clique de consentimento. VNC do `:90` aberto na porta **5905** (DNAT só do IP do dono).

## Vigilância PDPJ e contrato DataJud — 15/10/2026

- [x] PDPJ Processos e Criminal inscritos no vigia existente, com sinais independentes e repetidos em produção.
- [x] DataJud: envelope desconhecido/contagem incompatível não vira processo ausente; conexão sem resposta alimenta o observador existente.
- [ ] Renovação PDPJ após expiração, consulta criminal por identidade própria e integração comercial continuam abertas.

PDPJ Processos teve uma leitura indefinida na raiz e voltou a VIVO; `/home` é continuação medida.
GET periódico não prova refresh de token nem amplia cobertura. Detalhes, mecanismos e limites na [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026).

**DataJud:** APIKey configurada foi aceita em POST gratuito com `size=0` e `query.match_none`,
HTTP200 com `hits.hits=[]` e `hits.total.value=0/relation=eq`; nenhuma pessoa/processo consultado.
O provider agora exige lista e contagem explícitas/coerentes; HTML/JSON de erro, null e peça sem
estrutura retornam retry. Não há sessão humana/OAuth a manter; rotação de APIKey é manual.

Log 15/10/2026: vigilância compartilhada PDPJ e contrato defensivo DataJud validados por sinais reais e falhas simuladas, sem emissão/solver ou gates novos.


## DataJud: falha parcial e ausência comprovada — 16/10/2026

- [x] DataJud exige array JSON real em `hits.hits`; um objeto vazio não vira lista de peças. Rejeita `error`, timeout declarado e shards falhos, inclusive com peças positivas. Total não pode ser menor que as peças recebidas; negativo exige contagem zero e `relation=eq` (limite inferior `gte` não comprova ausência). Falhas retornam `retry`, preservando o fluxo de saúde existente. Campos opcionais ausentes não são inventados; não há nova garantia sobre atraso ou todos os índices.

Prova gratuita direta às13:44:46 UTC de16/10: POST em `api_publica_tjsp/_search` com `size=0/query.match_none`, sem CNJ ou pessoa; HTTP200, array real vazio, total0/eq, `timed_out=false`, `_shards.failed=0`. Comprova acesso nesse índice, sem consulta processual ou prova dos demais índices.

Validação16/10/2026: oito casos falharam antes da correção (resultado ausente ou relação parcial indevidos); após corrigir,90 testes/333 asserções em seis arquivos passaram, incluindo recuperação e regressão do observador; Pint em quatro arquivos aprovado. Tudo simulado nos testes, sem envio externo. Não há login humano ou OAuth: APIKey estática, rotação manual. O retorno retentável alimenta o observador existente quando a chamada passa pelo resolver; não foi criado outro sistema nem alterado gate, oferta, preço ou fonte comercial. Canário periódico de credencial ainda pendente; validação direta isolada não comprova agendamento nem entrega de alerta.

Log16/10/2026: testes reproduziram falso negativo em resposta parcial/objeto; guardas corrigidas. Renovação PDPJ e integração comercial permanecem pendentes.


## Canário DataJud: ritmo e aviso — 03/12/2026 (substitui os prazos abaixo)

Medido no log de 13/11 a 03/12/2026: 2 a 3 mil chamadas por dia, a maioria `429` ou sem resposta, e 140 a 180
avisos por dia só do DataJud, porque cada índice cai e volta numa hora diferente.

- [x] Reteste de falha de 10 min para **60 min** (`RETESTE_DATAJUD_MINUTOS`); saudável segue a cada 6 h.
- [x] Falha confirmada com **2 h** sem resposta boa (três leituras), não 20 min.
- [x] **Um aviso por queda** do DataJud inteiro, lembrete diário, e a volta só quando nenhum índice tem
  incidente aberto. Motivo novo (chave recusada, contrato mudado) avisa na hora. Cada índice guarda o próprio
  incidente para o painel (`JuntasSessaoVigia::avisarDataJud`).
- O comando continua saindo com código 1 enquanto houver alvo fora: é o sinal dele, não defeito.
- Não testado em 03/12 se o `429` ainda é fila cheia no CNJ (leitura de 06/11, acima).

## Canário DataJud por índice — 16/10/2026

- [x] 58 alvos independentes derivados de `TribunalCnj::siglas()`, o mesmo mapa utilizado pelo provider para transformar segmento CNJ em índice. Não é nova promessa de cobertura: o canário detecta falha de cada índice esperado, inclusive endpoint não acessível. POST `_search` com `size=0/query.match_none={}`, sem CNJ, pessoa ou resultado processual. Exige lista real vazia, total0/eq, `timed_out=false`, shards falhos0 e nenhum `error`. Timeout segue a configuração do provider, limitado a5–45s, com leitura de stream limitada; não busca chave nova automaticamente. Sucesso de TJAP/TJMT não encerra incidente TJSP ou outro índice.

Mesmo `rpa:canario-publico`/`JuntasSessaoVigia`, sem monitor paralelo. Intervalo saudável6h, falha elegível ao reteste10min; comando */10 com trava8min. Ciclo tem orçamento5min e prioriza leituras mais antigas: uma rodada pode adiar alvos quando a origem está lenta, com contagem `adiados` no log; a próxima rodada dá vez aos não medidos. Sinais são gravados imediatamente por alvo, e avisos do ciclo agrupados por motivo ao final. O vigia periódico continua detectando silêncio/falha se o comando for interrompido. Silêncio6h20min, falha técnica sem aprovação20min, lembrete6h e recuperação próprios, mesmos destinatários/e-mail/Telegram; não há teste externo de mensagem.

APIKey usada apenas no header sobre HTTPS, sem seguir redirects; ausente ou URL sem TLS é configuração inválida. Nenhuma chave, cookie, conteúdo da resposta ou documento entra nos logs, espelho ou catálogo. Não há sessão humana/OAuth nem manutenção de login; rotação continua manual, aviso pede conferir credencial e não VNC. HTTP401 (também403 no DataJud, conforme seu provider) é recusa de autenticação;403/429 CGU continuam bloqueio/limite sem presumir chave expirada. Timeout/rede não são ausência de dados. Não altera preço, gate, oferta, fonte comercial ou breaker.

Leitura atual16/10: recon sem processo encontrou índices TJAP/TJMT HTTP200 e timeouts em vários outros. TJSP medido pelo canário às14:17:22 UTC: ERRO_REDE/HTTP0 em30,37s. Diagnóstico de transporte às14:15 confirmou DNS/TCP/TLS concluídos, sem primeiro byte em30s (cURL28); não comprova revogação de chave nem causa remota específica. Prova200 TJSP às13:44 é histórica e não deve ocultar a falha atual.

81 testes/449 asserções aprovados (canário, vigia e regressão GeoSampa); Pint em cinco arquivos aprovado. Ensaios cobrem APIKey/header/TLS, POST sem processo, métodos do catálogo, schema por endpoint, timeout/falha parcial, isolamento, limite de ciclo, retomada dos adiados, agrupamento/deduplicação e recuperação, com HTTP/notificações simulados. Evidências sanitizadas: `assets-privados/saude-canarios-apis-20261016/`.

Log16/10/2026: canários DataJud independentes por índice no vigia existente; falha real atual preservada como comunicação. Renovação PDPJ/conector comercial continuam pendentes.

Complemento de prova pelo comando real16/10: TJAP retornou ERRO_REDE/HTTP0 às14:18:33 UTC (30,37s), apesar de200 no recon anterior; TJMT VIVO/HTTP200 às14:19:03 UTC (29,69s). Não é recuperação global do DataJud. Os sinais por índice preservam a oscilação sem classificar como chave revogada ou processo ausente.

Recon concluído14:22 UTC:58 índices esperados,6 HTTP200 (TJAP/TJMT/TRT15/TRT22/TRT23/TRT24) e52 timeouts sob limite de12s. Não equivale a52 quedas comprovadas: essa janela é menor que o timeout normal30s do canário/provider. O canário real já comprovou TJSP/TJAP ERRO_REDE em30s e TJMT aprovado em29,69s. Nenhum outro índice foi promovido a saudável por associação.

Execução automática comprovada16/10: ciclo iniciado14:20:29 UTC e concluído14:25:49 UTC,16 medições/39 adiadas entre os55 índices elegíveis; os três medidos manualmente ainda estavam dentro do próprio intervalo. Log `catalogo=87/houve_falha=true`; não se declarou sucesso global. Orçamento5min impede iniciar outra medição após o prazo, mas a requisição em curso termina no próprio timeout: duração real5min20s, inferior à trava8min. No mesmo ciclo, TJPE/TJPI aprovaram em18,93s/27,99s, enquanto outros índices falharam em30s. Adiados conservam leitura antiga e prioridade na próxima rodada; não são aprovações.

Resposta DataJud que declara `timed_out=true` ou shards falhos é ERRO_REDE (falha da busca), não mudança de schema ou processo ausente. Schema/contagem desconhecidos continuam CONTRATO_ALTERADO.


## Primeira leitura adiada não é falha comprovada — 16/10/2026

- [x] Canário público INICIANDO significa inscrito, ainda sem medição; antes da primeira leitura não pode gerar falha técnica em20min. Só avisa silêncio se ultrapassar6h20min sem concluir a primeira verificação. Quando a primeira medição falha, a janela20min começa nessa medição, sem incluir tempo de fila. Reinscrição após cache limpo preserva estado/data/falha comprovados do espelho, sem rejuvenescer sinal ou apagar incidente. Alvos com falha real continuam avisando e somente VIVO do próprio alvo permite recuperação; não foi apagada marca de incidente para simular normalização.

Falha reproduzida por2 testes antes da correção.73 testes/423 asserções aprovados depois (canário/vigia), com fila/HTTP/notificações simulados, mais cenário de cache limpo; Pint em2 arquivos aprovado. Produção: antes34 INICIANDO classificados falha_publica,18 VIVO e6 ERRO_REDE. Após correção e avanço normal da rodada:28 INICIANDO sem falha,24 VIVO,6 ERRO_REDE com falha preservada. Contagens são fotografias de16/10, sem promover alvos aguardando a saudáveis ou afirmar consulta integral. Nenhuma mensagem externa de teste, consulta paga ou reinício de browser/container. Evidências sanitizadas: `assets-privados/saude-canarios-inicializacao-20261016/`.

Log16/10/2026: corrigida classificação de espera como falha após expansão DataJud; silêncio e falhas reais permanecem independentes.

## Retomada de supervisão PDPJ — 20/10/2026

Mantenedor dos dois serviços PDPJ retomado; ambos relatam SEM_CHROME porque o perfil govbr está fechado. Sem login, consulta ou solver. Conector comercial e recuperação autenticada continuam pendentes. Prova no ledger.


## Infraestrutura central — 20/10/2026, retomada noturna

PDPJ processos e SEEU: navegador recuperado em perfil persistente separado de :93, páginas oficiais chegaram ao broker sso.cloud.pje.jus.br. AGUARDANDO_INTERVENCAO_HUMANA; não confundir recuperação do navegador com consulta disponível.
Contrato, limites e rollback: [serviço central](../../plataforma/rpa/contrato-sessoes.md). Sem emissão, solver, pagamento ou alteração comercial.

## PDPJ: recusa medida e aviso (24/11/2026)

Log dos dois atendentes, 1.215 buscas de 18 a 23/11. Desde 23/11 08h28: recusa de 33% com até 2 pedidos nos 60 s anteriores (n=21), 22% com 3 a 9 (51), 33% com 10 a 19 (64), 45% com 20 ou mais (31). **O ritmo não explica a recusa**, então não há limite de pedidos. Repetir em até 5 min depois do `503` deu certo em 30 de 48 (62%) em 23/11 e em cerca de 30% de 20 a 22/11: **pausar perderia resposta**. Em 23/11 às 22h (#1171), 17 de 17 sem recusa.

No ar: 3 repetições por fonte do PDPJ e `pdpj:vigiar-recusa` (a cada 15 min, lê `fonte_chamadas`, nenhum pedido ao CNJ): avisa os admins com 50% ou mais de falha em 60 min e ao menos 10 pedidos, um aviso a cada 6 h.

## PDPJ: descoberta por documento medida — 16/11/2026, R$ 0,00

Sessão gov.br refeita por login humano com o e-CNPJ (certificado + captcha, sem 2FA) no Chrome `:90`;
o portal entra em nome da empresa. Medido de dentro da aba logada, sem PII no relatório.

- [x] `GET /api/v2/processos?numeroProcesso=` devolve processo do TJES (`200`, `siglaTribunal`,
  `tramitacoes`) — o login pela pessoa jurídica serve para consulta.
- [x] **`cpfCnpjParte` é o parâmetro de descoberta, e é nacional.** CNPJ do INSS: `200`, total
  24,6 milhões, 100 por página, `searchAfter` para paginar. Nosso CNPJ: `404` "Não foram encontrados
  registros" (`externalUrlService: datalake`) — negativo de verdade. Sem filtro válido a base conta
  276 milhões.
- [x] `documento`, `cpfCnpj`, `numeroDocumento`, `cnpj`, `documentoParte`, `outroDocumentoParte` são
  **ignorados** (devolvem a base inteira): nunca tratar `200` com esses nomes como achado.
- [x] **Filtro por tribunal: `tribunal=<JTR sem ponto>`** (TJES `808`, TJPI `818`, TJRS `821`, TJTO
  `827`, TRF2 `402`), lido do bundle lazy do portal (`montarParametros`: `l.tribunal = tribunal.jtr`).
  INSS com filtro: TJES 31.422 · TJPI 41.373 · TJRS 247.095 · TJTO 39.191 · TRF2 1.837.778, página de
  100 só do tribunal pedido. Nosso CNPJ + `808`: `404` negativo. `siglaTribunal=` é ignorado e
  `tribunal=` com sigla ou `8.08` devolve `500`. O mesmo método expõe `oabRepresentante`,
  `numeroHistorico` e `searchAfter` (lista unida por vírgula) — não medidos.
- [ ] O token do portal vive só em memória (não há mais JWT em `localStorage`): a sonda o captura
  provocando a busca do próprio portal. `pdpj-medir-es.mjs` devolve `401` por isso.
- Ferramentas: `docker/rpa/ferramentas/pdpj-sonda-documento.mjs` e `pdpj-sonda-filtros.mjs` (cada
  execução pede um "Permitir" no VNC do `:90`).

## 2026-12-02 — PDPJ vendido por grau na vitrine

Felipe, 01/12/2026: consultas sempre separadas em 1º e 2º grau, cada uma cobrada. Os 8 tribunais de
card com dois graus (TJES, TJPI, TJRS, TJAM, TJPR, TJMSP, TJMMG, TJMRS,
`PdpjProcessosFonte::VITRINE_POR_GRAU`) passam a vender `pdpj_processos_<trib>_g1` e `_g2`, as mesmas
variantes que já existiam para a reserva. STJ e TSE ficam como estão (grau 3).

- O PDPJ não filtra grau: a variante varre a relação do tribunal até `pagina_maxima` (20 × 100) e
  fica com os processos com tramitação no grau. O card vendido traz **todos** os achados (a reserva
  segue mostrando 100 e contando todos); acima de 2.000 a lista é declarada parcial. Sem compra de páginas.
- `reserva()` passou a ser só "tribunal sem card": a variante por grau de tribunal de card é card.
  `reservasPorGrau()` segue só com as reservas, então `ReservaPdpj` não troca fonte própria por elas.
- **Busca nacional continua com a combinada**, uma chamada por tribunal: o preço da busca é fixo e
  separar dobraria a carga na sessão gov.br. A combinada saiu da vitrine e entra em
  `advocacia.fontes_internas_busca_nacional`, que `CatalogoFontesAvulsas` conta como disponível (como
  as reservas). As por grau ficam em `varredura_judicial.pendencias` com o motivo.
- Marca: TJMs por grau usam `cnj`, como as combinadas deles.
- 03/12/2026: o modal "Buscar processos" (tudo marcado por padrão) passou a listar a combinada **e** as por grau do mesmo
  tribunal (PDPJ e TJMT) desde o #117. `ProcessosController::fontesDeBusca()` tira as por grau quando a combinada está na lista.
  Nenhum lote saiu com as chaves por grau entre o deploy e a correção.
- 03/12/2026: o mesmo modal oferecia o **PDPJ de reserva** ao lado da fonte própria do tribunal, inteiro e por grau,
  tudo marcado (desde 18/11). Lote 1175 (25/11, conta 595): TJMG próprio nos dois graus e três PDPJ do TJMG, R$ 1,25.
  `fontesDeBusca()` aplica a regra da busca nacional: reserva só onde nenhuma própria cobre, e só no grau que falta.

Smoke R$ 0 em produção, código atual (a varredura por grau já existia): [ledger](smokes.md#2026-12-02--pdpj-por-grau-no-tjes).

## PDPJ: fonte por tribunal — 18/11/2026

- [x] **Token sem anexar em aba alheia:** aba PRÓPRIA no `:90`, gancho registrado antes do Angular
  (`Page.addScriptToEvaluateOnNewDocument`) e `/home`; o keycloak-js troca o código e o gancho lê o
  `access_token` da resposta de `openid-connect/token` (o header usa `bearer` minúsculo). ~2 s, vale
  ~100 min. Resolve o `[ ]` acima.
- [x] **Atendente** `docker/rpa/ferramentas/pdpj-atendente.mjs` (lançador `pdpj-atendente.sh`, religador
  `pdpj`): fila `rpa/pdpj/{pedidos,respostas}`, batimento `rpa/pdpj/status.json` a cada 2 min com a
  sonda no NOSSO CNPJ (`404` = sessão viva). Não reloga: o keep-alive do gov.br faz isso.
- [x] **Fontes** `pdpj_processos_tjes|tjpi|tjrs|tjam|tjpr|stj` (AM, PR e STJ no mesmo dia; `tse|tjmsp|tjmmg|tjmrs` em 21/11/2026) (`PdpjProcessosFonte`, provider `pdpj`), só CNPJ,
  na varredura PJ e na busca nacional. `FonteSemMovimentacoes`: o PDPJ dá capa (classe, assunto,
  órgão, partes, advogados, último ato), não a trilha — fora do monitoramento por número.
- [x] Formato medido: `content[].{numeroProcesso, siglaTribunal, nivelSigilo, tramitacoes[]}`; cada
  tramitação traz `grau{sigla G1|G2, numero}`, `classe[]`, `assunto[]`, `orgaoJulgador`, `valorAcao`,
  `ultimoMovimento`, `partes[]{polo ATIVO|PASSIVO|OUTROS_PARTICIPANTES, tipoParte, documentosPrincipais,
  representantes[]{tipoRepresentacao, oab[]}}`; `searchAfter` = 2 valores. Documento de parte vem
  INTEIRO: só serve para apontar qual parte é o alvo e não sai do provider.
- 🔴 Guarda: linha sem a sigla do tribunal pedido **e** sem tramitação dele = filtro ignorado → relação
  descartada (`retry`), nunca entregue sob o rótulo do tribunal. O filtro casa a TRAMITAÇÃO; o card usa só
  as tramitações do tribunal pedido (o recurso que subiu ao STJ não vira capa do TJ).
- [x] Mapa: os 27 TJs e TRF1–TRF6 respondem só com o tribunal pedido pelo critério da tramitação; STJ
  serve; STF não (24/100); JT `404`. 21/11/2026: TSE e os três TJMs (SP, MG, RS) também filtram limpo; TREs
  não (`404` com documento presente na tramitação do TRE); STM inconclusivo. [Ledger](smokes.md#2026-11-21--pdpj-tse-tres-tjms-stm-e-tst-os-segmentos-fora-da-busca-nacional).
- [x] CPF: laço fechado 15/15 nos cinco tribunais (18/11/2026); `pessoas` = `['PJ', 'PF']`.
- [x] **Reserva** (18/11/2026, decisão do Felipe: "só onde falta"): `pdpj_processos_<tj|trfN>` para os 22
  TJs restantes e TRF1–TRF6, sem card (`PdpjProcessosFonte::VITRINE` fica com os 6 de card).
  `CatalogoFontesAvulsas::grupos(..., comReservas: true)` só em `chavesDisponiveis()`; a
  `ComposicaoVarreduraJudicial` inclui a reserva só se nenhuma fonte própria incluída (pronta, com prova
  para o tipo de pessoa e fora de `fontes_fora`) cobrir o segmento. Fonte própria caída sai do catálogo e a
  reserva assume. No dia: CNPJ não usa reserva; CPF usa 7 (TJPA, TJPB, TJRN, TJRR, TJTO, TRF2, TRF3).
- [x] Reserva por GRAU (18/11/2026): `pdpj_processos_<trib>_g1|_g2` (56 chaves, cadastro gerado por
  `PdpjProcessosFonte::porGrau()`; presenter por `ordem()`/`siglas()`). Entra quando a fonte própria cobre o
  tribunal num grau só. O PDPJ não filtra grau: o provider varre até `pagina_maxima` páginas, guarda as
  linhas com tramitação no grau, detalha 100 e marca `relacao_parcial` acima do teto. No bloco normalizado o corte sai como
  `varredura_cortada` (fora do TRF1 2º grau, do TJPB e da reserva sob a chave vendida, que usam `relacao_parcial`); só o
  relatório Conhecer lê essa chave.
- [x] 20/12/2026 — No [TRF1 em segundo grau](../trf1/README.md), `ConferenciaPorGrau` exige tribunal
  e grau na tramitação. Confere total, paginação, duplicatas e limites. Sem positivo confirmado,
  uma lacuna gera `retry` sem débito. Com positivos, preserva a lista parcial e identifica a origem.
- [x] **Reserva na EXECUÇÃO** (18/11/2026): fonte processual própria fora do ar quando o job roda (breaker
  ou `fontes_pausadas`) não vira INDISPONÍVEL se o PDPJ cobre o mesmo tribunal e grau —
  `App\Services\Consultas\Pdpj\ReservaPdpj` escolhe a reserva (inteira para própria de 1º+2º, `_gN` para
  própria de um grau) e o `ProcessarConsultaJob` a roda sob a chave vendida (`PdpjProcessosFonte::substituindo`),
  sem estorno. Sem sessão PDPJ, o caminho antigo (INDISPONÍVEL + estorno) segue. Teste:
  `tests/Feature/Consultas/ReservaPdpjNaExecucaoTest.php`.
- [x] 20/12/2026 — Se a fonte própria cair entre a compra e a execução, a reserva PDPJ do
  outro grau pode continuar no plano. Uma reserva do mesmo grau ou a combinada já cobre a consulta
  e impede repetição, inclusive quando está em outra fatia da busca nacional de um único alvo.
  Em lote com vários alvos, a união de fontes não comprova a compra por uma pessoa específica.
  A substituição exige sessão válida e tipo de pessoa aceito pelo catálogo,
  pela fonte vendida e pelo PDPJ. A chave e o preço originais são preservados. A origem efetiva
  do grau aparece em `origem_por_grau` no bloco, usado pela API e pelo laudo da Ficha.
  Uma leitura parcial vazia da substituta por grau não confirma ausência de processos.
- [x] **Vigia** (18/11/2026): `pdpj_atendente` no painel de sessões e no aviso de queda.
- [x] Segunda sessão PDPJ (outro Chrome/conta) para não depender só do `govbr-recuperacao`.
  19/11/2026: NO AR. Login humano no VNC (2FA lembrado no navegador), failover provado (principal
  parado → TJES pela reserva, `sucesso` em 0,8 s), religador do host instalado. Histórico: Chrome `:97`, perfil
  `/estado/chromes/pdpj-reserva/perfil`. Atendente `pdpj-atendente.sh reserva` (status
  `status-reserva.json`, mesma fila, só pega pedido com o próprio batimento ok, reloga pelo freio, grupo
  `pdpj-reserva`). `PdpjTransporte::disponivel()` = qualquer status vivo
  (`consultas.providers.pdpj.status_arquivos`). Religador (`pdpjreserva`, spec com `argv` no
  `religador-processo.mjs`), vigia `pdpj_atendente_reserva` e Chrome `pdpj_reserva` no
  `CatalogoSessoes`. 🔴 **Bloqueio:** o login pelo certificado passou o hCaptcha (6 rodadas, R$ 0,12
  no livro), mas o gov.br parou na **verificação em duas etapas** (código do app), porque o perfil é
  novo. Resolvido com humano uma vez no VNC do `:97`, com "Não solicitar verificação em duas etapas
  novamente neste navegador" marcado.
- [ ] Leitura por número (`numeroProcesso=`) existe e não foi homologada como fonte.

Log 18/11/2026: fonte PDPJ por tribunal no ar para ES, PI e RS. [Ledger](smokes.md#2026-11-18--pdpj-por-tribunal-pelo-laravel-de-produção).
Log 18/11/2026: TJAM e TJPR entram pelo mesmo caminho; STJ/STF/TRF1 recusados pela guarda (misturam tribunais), JT `404`. [Ledger](smokes.md#2026-11-18--pdpj-tjam-e-tjpr-pelo-laravel-de-produção).
Log 20/12/2026 — [Prova simulada](smokes.md#2026-12-20--reserva-na-execução-por-grau) da troca após a compra no TJPB e no TRF1.
Log 18/11/2026: reserva na execução (fonte própria fora do ar → PDPJ sob a chave vendida) e `pdpj_atendente` no vigia.
Log 18/11/2026: reserva por grau (CNPJ 6 variantes, CPF 4). [Ledger](smokes.md#2026-11-18--pdpj-de-reserva-por-grau).
Log 18/11/2026: reserva para 22 TJs + TRF1–6 (CPF 87/87), só onde falta fonte própria. [Ledger](smokes.md#2026-11-18--pdpj-de-reserva-22-tjs-e-trf1trf6-provados-antes-de-ligar).
Log 18/11/2026: STJ (`pdpj_processos_stj`, grau 3, PF e PJ) e guarda pela tramitação; mapa dos 33 tribunais. [Ledger](smokes.md#2026-11-18--pdpj-stj-pela-tramitação-e-o-mapa-dos-33-tribunais).
Log 18/11/2026: CPF liberado nos cinco tribunais após laço fechado 15/15. [Ledger](smokes.md#2026-11-18--pdpj-cpf-em-laço-fechado-nos-cinco-tribunais).
