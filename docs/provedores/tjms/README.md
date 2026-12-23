---
status: em-andamento
atualizado: 2026-12-20
owner: OficialData
tags: [judicial, tribunal, tjms]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJMS — memória de cobertura

## Certidões cível, falência e inventários no portal eproc: 23/11/2026

O SAJ retirou os modelos 91, 93 e 95 (só restam 92 criminal e 94 crime militar). As três certidões saem de
`certidoes.tjms.jus.br` (o eproc do TJSP) com a conta gov.br da casa, sob as mesmas chaves comerciais
(`TjmsEprocDistribuicaoFonteBase`; `modelo[]` 1, 4 e 7). PJ pede pelo CNPJ com UF e município do alvo; PF
pede "somente com CPF" (nome e CPF, nada declarado sobre filiação). Sessão de 2 h mantida pelo agendador
(`tjsp-eproc:sessao-manter --tribunal=tjms`, minutos 10/30/50); sessão caída recusa sem cobrar, sem revenda.
Desde 24/11/2026 a recusa é na PORTA (`FonteVendaBloqueada`): tela e API respondem antes do débito, sem lote.
As três vendem a todos na tela e, desde 24/11/2026, também na API (`sessao_liberada` nas três linhas; o cível,
`certidao-tjms-civel`, abriu por decisão do Felipe nesse dia). O crime militar segue em janela de admin.
Teto de 50 pedidos por dia ao portal (tela e API somadas, dia de São Paulo,
`consultas.providers.eproc_certidoes.teto_diario.tjms`): atingido, a venda é recusada na porta, sem débito.
O PDF imprime "Solicitado por" com o nome e o CPF mascarado do dono da conta gov.br: aceito pelo Felipe em
24/11/2026, com aviso no card ("Solicitante no PDF") e na doc da API; o documento segue sem edição.
O documento cobre EPROC e SAJ. Provas e formato do PDF no [ledger](smokes.md#2026-11-23-cível-falência-e-inventários-pelo-portal-eproc-pj-e-pf-ok-do-felipe).

- [x] 20/12/2026 • [Relogin no eproc do TJMS](smokes.md#2026-12-20-relogin-no-eproc-do-tjms) com o Chrome preservado e a sessão importada no serviço de certidões, sem emissão.

## CPF no e-SAJ: 2º grau liberado, 1º grau só PF — 02/11/2026

`tjms_esaj_segundo_grau` passou a atender **CPF** (3 autos, um deles o mesmo publicado no DJEN).
O 1º grau ganhou entrada própria com **`pessoas => ['PF']` apenas**: o positivo por CPF foi medido
(26 declarados, 25 na página 1) e a prova por CNPJ continua faltando — uma não arrasta a outra.
✅ O 1º grau estava fora da venda pela saúde automática desde 01/11 e **voltou a `operacional`
às 17:32 de 02/11 pela própria corrida de prova**, que fala com o provider observado e vota no
disjuntor. O eproc de 1º grau deu vazio e segue só CNPJ.
[Provas](smokes.md#2026-11-02--positivo-por-cpf-nos-dois-graus-do-e-saj-com-assimetria-entre-eles).

## Certidões PF no dossiê — revisão local de 02/11/2026

Dados: `CPF`, `nome`, `RG ou expedicao CIN`, `genero`.

Modelos PF 91 cível/92 criminal; criminal acrescenta mãe, pai e nascimento. Protocolo e conferência têm gates distintos; CPF não faz fallback para revenda CNPJ. SAJ não certifica eproc e criminal exclui SEEU.

Prova revisada: Negativas PF 91/92 e identidade/natureza dos PDFs conferidas em 12/10/2026, conforme ficha e ledger. Não homologam positivos nem busca processual PF.

Referências: [contrato PF e dados por modelo](README.md#contrato-de-entrada-e-entrega-nos-relatórios--12102026) e [ledger](smokes.md). Inspeção local de parâmetros/chaves, com alvos sintéticos e HTTP bloqueado; não mede saúde externa nem libera PF no preset. Nenhuma emissão ou gasto novo.

## Revisão processual PF para o kit — 01/11/2026

Quatro fontes de processos e-SAJ/eproc declaram PF. As provas processuais revisadas são CNPJ, OAB ou número; CPF positivo não localizado por grau. Certidões PF 91/92 de 12/10 são documentos independentes, não validam descoberta processual. Captcha do SAJ 1º e negativos CNPJ do eproc 2º não são herdados como prova PF.

Referências: [ledger eproc](eproc-smokes.md) e classes por sistema/grau. Sem nova consulta, emissão, gasto, credencial ou ativação PF.

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **MS**.

## Onde retomar

**Certidões PJ SAJ — revisão 01/11/2026:** modelos 91–95 têm parâmetros/naturezas próprios;
família `SajDistribuicaoDiretaFonteBase` separa protocolo de conferência por gates. A certidão
SAJ não deve ser anunciada como abrangendo eproc. Contrato e provas por modelo em
[certidões TJMS](../../verticais/advocacia/certidoes-distribuicao-tjms.md); revisão no
[ledger](smokes.md). Campos de formulário ou teste simulado não substituem PDF positivo/
negativo PJ do modelo. Complemento independente, sem emissão automática dos cinco tipos.

E-SAJ e eproc coexistem. Há modelos de certidão adicionais registrados e prontos nesta leitura; a spec antiga que dizia somente cível é histórica e não deve determinar o catálogo atual. Gate pronto não substitui smoke positivo por modelo.

## Certidões para CPF — preparação em 11/10/2026

**Existem no tribunal.** O [formulário oficial do SAJ](https://esaj.tjms.jus.br/sco/abrirCadastro.do)
oferece pessoa física e CPF. Sua existência é distinta da liberação operacional para CPF na
plataforma. O modelo cível `91` agora herda a capacidade PF da base TJMS, mas a chave
`certidao_tjms_direta` permanece fora de `advocacia.fontes_pf_liberadas` em produção.

| Modelo SAJ | Fonte comercial | Dados PF medidos por modelo | Liberação PF |
|---|---|---|---|
| `91`, cível | `certidao_tjms`, executada por `certidao_tjms_direta` | Nome, CPF, RG ou expedição da CIN, gênero; e-mail gerado pelo sistema | Homologada PF em 12/10/2026 |
| `92`, criminal | `certidao_tjms_criminal` | Os mesmos, mais mãe, pai e nascimento | Homologada PF em 12/10/2026 |

Campos obrigatórios vêm de `camposPfDoModelo()`/contrato medido, não dos asteriscos genéricos do
HTML inicial. A cível comercial só aceita PF quando a direta estiver liberada para o tipo,
com protocolo pronto e sem pausa/manutenção. Para CPF não há fallback para o contrato de
CNPJ da revenda, tanto no protocolo quanto no download. Dados ausentes barram a aplicabilidade.
Criminal usa a sua própria chave de liberação PF. Nenhuma dessas liberações foi adicionada nesta
preparação; sem CPF autorizado e seus dados completos não houve emissão real.

As fontes cível/criminal passam a integrar a configuração do relatório, filtradas pelo catálogo
operacional. Isso não libera CPF antecipadamente. O relatório coleta os dados complementares exigidos pelos modelos disponíveis e os valida antes
da cobrança. O relatório permanece processando durante a emissão assíncrona; o PDF consolidado aguarda a entrega ou falha terminal, sem garantir prazo em minutos. Certidão SAJ não cobre eproc: continua necessário documento complementar
próprio. [Registro da preparação](smokes.md#2026-10-11--preparacao-pf-sem-emissao).

## Contrato de entrada e entrega nos relatórios — 12/10/2026

- `DadosCertidoesTjms` consulta a composição operacional; sem MS, sem PF, ou sem fonte disponível,
  não pede dados. Inquilino usa sua composição cível; Essencial/Completo incluem criminal quando disponível.
- Orçamento retorna `campos_tjms`; contratação recebe `dados_tjms`, valida antes de debitar e guarda
  somente os campos aceitos em `relatorio_pedidos.dados_identificacao` (JSON existente).
- Cível: `nome`, `rg` e opcional `rg_digito`, ou `cin_expedicao` válida; `genero` M/F.
  Criminal acrescenta `nome_mae`, `nome_pai`, `nascimento_iso` (`Y-m-d`). Não presumir nome de genitor,
  identidade ou gênero. `AlvoRelatorio` transmite nascimento como `birthdate` ao motor compartilhado.
- O SAJ recebe apenas os campos declarados pelo modelo. O adapter existente recompõe RG com dígito
  separado por hífen; CIN usa o marcador já previsto no motor, nunca CPF como RG. E-mail vem do sistema.
- `CertidaoPedido` acompanha emissão e entrega no lote original. A tela do relatório expõe esse lote
  para acompanhamento/download posterior, inclusive após o relatório pronto, sem nova contratação.
  O PDF consolidado permanece um retrato da montagem; não é refeito automaticamente por esta entrega.
- Ressalva SAJ sem eproc preservada. Os gates PF seguem fechados no runtime para as três chaves.

- [x] Coleta, validação pré-cobrança, persistência e transmissão dos dados por modelo.
- [x] Acesso ao lote de certidão posterior pelo relatório, sem novo débito na leitura.
- [x] Homologar emissão, acompanhamento e PDF PF cível e criminal; natureza criminal medida.
- [x] Após homologação, liberar PF cível/criminal no código e reconferir catálogo/mapa.

Emissão real em 12/10/2026: cível 664114 e criminal 664117 baixadas, negativas, após autorização
explícita. Primeira grafia materna aceita, sem validação independente do nome; segunda não enviada.
Criminal exclui SEEU e exige certidão complementar. Antes de liberar PF, atualizar natureza/ressalva
e executar regressões; gates permanecem fechados. Provas e custos no ledger.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [tjms-eproc — contrato](eproc.md) · [smokes](eproc-smokes.md)
- [certidoes-distribuicao-tjms.md](../../verticais/advocacia/certidoes-distribuicao-tjms.md) (contexto datado; pode ser documento local não versionado).
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 20/12/2026 • O Login Único aceitou duas rodadas de captcha por R$ 0,04 no total. A segunda passagem pelo SSO importou a sessão sem custo adicional.
- 2026-12-09: certidão cível voltou à cota diária. Sem revenda por baixo desde 23/11, a base eproc do TJMS passou a declarar `protocoloDiretoConfigurado()`; antes, `CustoFonte` lia a linha antiga de `custo_provedor_ciclo.certidao_tjms` (R$ 0,44) e o assinante via "À parte" e pagava R$ 4,90, enquanto falências e inventários ficavam na cota.
- 2026-11-24 — API `certidao-tjms-civel` aberta; teto diário de 50 pedidos ao portal eproc; aviso do solicitante no card e na API (decisões do Felipe). A linha usa a chave do caminho próprio (`certidao_tjms_direta`), que a matriz recusava como "indisponível": corrigido para as 10 linhas nessa situação ([API](../../plataforma/api/README.md)).
- 2026-10-12 — Certidões eproc: login gov.br do portal TJMS falha na origem (`/login` → "Erro na autenticação", sem redirect ao gov.br), em HTTP e no Chrome confiável. Fonte bloqueada até a origem autenticar.

- 2026-10-12 — Homologação PF real: modelos 91/92 emitidos e baixados (pedidos 89/90), custo total informado R$0,02. Criminal exclui SEEU; catálogo e padrão de natureza ainda precisam incorporar essa evidência antes da liberação.

- 2026-10-12 — Revalidação do estorno: teste isolado do piso comercial por categoria, 9 testes/21 asserções aprovados; nenhuma mudança de preço em produção.

- 2026-10-12 — Dados TJMS integrados ao relatório e entrega posterior acessível pelo lote. Gates PF conferidos fechados; homologação aguarda cadastro completo. Validação e limitações no ledger.

- 2026-10-11 — Corrigida distinção entre certidões PF existentes no tribunal e PF não liberada na plataforma; cível preparada com gate por tipo, campos por modelo e sem fallback CPF na revenda. Configuração de relatório inclui cível/criminal sob disponibilidade; emissão/PDF PF e dados complementares do relatório permanecem pendentes. Nenhum protocolo novo.
- 2026-10-11 — Auditoria local do uso em relatórios: quatro fontes processuais existentes conferidas no runtime; composição por CPF/CNPJ e mapa passam a acompanhar disponibilidade do catálogo e saúde detectada. Certidões por solicitação preservam seus prazos e exigências; nenhuma nova consulta ou homologação. [Registro local](smokes.md#2026-10-11--auditoria-local-do-consumo-em-relatorios).
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.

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

## Liberação PF — 12/10/2026

Cível e criminal PF liberadas após PDFs reais 664114/664117. Criminal saiu da janela administrativa; demais modelos mantêm gates anteriores. Relatórios coletam dados por modelo antes da cobrança e imprimem ressalvas de leitura, inclusive SEEU. Certidão complementar SEEU permanece pendente de acesso e homologação.

## Certidões eproc — preparação de sessão em 12/10/2026

GET público atual: início/download 200; `/identificarSolicitante` 404, entrada atual `/login` 200.
Sessões conhecidas: TJSP/TJSC vivas, TJMS ausente. Evidências HTML privadas no app em
`storage/app/private/smokes/tjms-eproc-20261012/`. Nenhum login automático ou protocolo novo.

Suporte TJMS acrescentado ao login/extrator RPA e comandos existentes de importação/manutenção;
jar isolado por tribunal, sem reaproveitar cookie TJSP/TJSC. Manutenção automática padrão continua
TJSP/TJSC até homologar TJMS. Código RPA precisa ser implantado na imagem antes de usar a opção.
Teste Node específico TJMS aprovado; PHP comandos: 21 testes/70 asserções antes do ajuste de padrão.
Suíte Node local completa teve falha por ausência de `puppeteer-core`; suíte da imagem antiga teve
falha preexistente de contrato `http/status` e não valida o código novo. Não chamar isto homologação.

Falta login humano gov.br prata/ouro no portal TJMS, inspeção do formulário autenticado (modelos,
graus, campos e retorno), fonte específica sem fallback, protocolo autorizado e PDF real por modelo,
registro/catalogação e integração nos relatórios, testes e liberação somente após provas.

**Bloqueio na origem — medido em 12/10/2026, ~22:50 SP (GET, R$ 0, nenhum ato).** O login gov.br
do portal TJMS não inicia. O botão "Entrar com gov.br" aponta para `/login`, e `/login` devolve `200`
com a própria landing e `alert-danger` "Erro na autenticação. Por favor, tente novamente." — sem
302 para `sso.acesso.gov.br` nem para `sso.tjms.jus.br` (Keycloak do TJMS, que existe). Reproduzido
por HTTP cru (sessão nova, com e sem visita prévia a `/`) e no Chrome confiável do login humano
(`rpa-1`, rótulo `tjsp-eproc-processos`), clicando o botão. No mesmo minuto o TJSP seguia
redirecionando (`/identificarSolicitante` → `sso.acesso.gov.br/authorize`). A rota
`/identificarSolicitante` medida em 22/09 hoje é `404`; `/loginLegado` é CPF+senha (usuário
interno), fora do caminho do cidadão. Encadeamento SSO não ajuda: a falha é anterior ao gov.br.
Próximo passo: repetir em horário de expediente; persistindo, é defeito do TJMS (canal de suporte).
Sem formulário autenticado não se escreve a fonte — os campos do TJSP custaram seis envios reais.

**Reconferido em 13/10/2026, 00:06 e 11:05 SP (expediente; GET, R$ 0).** Mesmo resultado em HTTP
com cookie e no Chrome confiável; saída ISP (IPRoyal) não alcança o host (`CONNECT` 502), mas o
dono confirmou no próprio navegador (fora do datacenter) que o portal está em manutenção — defeito
da origem, não do nosso egresso. Achados novos: a página oficial de certidões do TJMS (`www5.tjms.jus.br/servicos/certidoes/`)
lista só o e-SAJ (`sco`/`scosg`) e não aponta `certidoes.tjms.jus.br` — portal possivelmente ainda
não aberto ao público (expansão do eproc cível começa em 13/10). O PDF SAJ 664114 diz que processos
eproc "deverão ser objeto de certidão complementar própria", sem indicar onde. O Keycloak
`sso.tjms.jus.br` tem realms `master` e `eproc`; nenhum `client_id` de certidões encontrado no
`eproc` (nomes testados devolvem "Cliente não encontrado").

- 2026-10-14 — Consumo nos relatórios espera emissão/arquivamento do pedido, mesmo com lote concluído; regra compartilhada, sem mudança no contrato/gates do tribunal. Validação local, sem emissão, registrada no ledger.

## Certidões eproc — sessão gov.br viva em 21/11/2026

O portal `certidoes.tjms.jus.br` agora autentica pelo gov.br (`/login` → `sso.acesso.gov.br`), e a
primeira entrada exige o **"Autorizar"** do compartilhamento de dados ("Serviço: Sistema de
Certidões"), clique humano uma única vez. Sessão importada no `rpa-1` em 21/11 (Chrome :90,
`govbr-recuperacao`), válida por 2 h e renovada pelo vigia eproc (`eproc-certidoes-relogar.mjs`, que
agora inclui `tjms`). Diferenças medidas em relação a TJSP/TJSC, já no código:

- cookie de sessão é **`certidoes_session`** (TJSP/TJSC: `certidao_session`), renovado por `Max-Age=7200`;
- o portal grava um cookie **sem nome**, descartado na importação (antes recusava o jar inteiro);
- marcador de autenticado `/logout` igual aos outros dois.

`docker/rpa/src/tjsp-eproc/login.js` foi copiado para a imagem viva do `rpa-1` (`docker cp` +
restart) — a imagem ainda não foi reconstruída. Falta: formulário autenticado (modelos/campos), fonte,
protocolo autorizado e PDF real; a manutenção própria do servidor segue só TJSP/TJSC.

## Auditoria do kit CNPJ — 01/11/2026

CNPJ positivo e-SAJ cposg5 (459 no controle alternativo); esta nota não valida 1º grau.
Referência e limites registrados no [ledger](smokes.md#2026-11-01--auditoria-documental-do-kit-cnpj).
Não homologa CPF ou criminal; sem consulta nova e sem mudança das fontes avulsas.
