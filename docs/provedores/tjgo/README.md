---
status: em-andamento
atualizado: 2026-12-03
owner: OficialData
tags: [judicial, tribunal, tjgo]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJGO — memória de cobertura

## Publicação do preset CPF — 02/11/2026

O preset CPF passou a admitir a prova histórica do Projudi, após autorização do usuário em02/11/2026. Catálogo/saúde e requisitos do alvo continuam obrigatórios. CPF arquivado positivo, PDPJ e acervos físicos permanecem pendentes; não há nova prova externa.

Referências: [contrato Projudi](projudi.md) e [provas](projudi-smokes.md). Orçamento antes da cobrança e certidões independentes mantidos. Sem nova consulta de pessoa, emissão ou gasto nesta publicação.

**Preparação PF do kit, 01/11/2026:** a prova autorizada de 14/10 registra uma ficha
pública por CPF, grau 1/Ativo, após correção da resposta direta. Não valida arquivado
positivo, identidade civil independente, PDPJ ou criminal integral. Contrato Projudi e
[ledger](projudi-smokes.md#2026-10-14--cpf-informado-e-ficha-documental-única) mantêm os
limites; revisão apenas documental, sem nova consulta nem liberação do preset PF.

## Ferramenta temporária aposentada — 19/10/2026

- [x] A pedido do usuário, removidos `/app/admin/tjgo`, POST de consulta, menu, controller, view e testes exclusivos da ferramenta de homologação. A execução comercial Projudi, as certidões e o atendimento assistido mantêm seus contratos próprios. Registros anteriores da ferramenta são históricos; sem chamada externa ou custo novo. [Ledger](smokes.md#2026-10-19--retirada-da-ferramenta-temporária).

Log 19/10/2026 — Ferramenta temporária aposentada.


## PDPJ autenticado — 15/10/2026

- [x] Usuário concluiu login humano gov.br/certificado; Jus.br e os dois serviços PDPJ abertos. Consulta geral por CNJ público TJGO retornou HTTP200, um processo de sigilo0 e157 movimentos.
- [x] Alvos `pdpjprocessos`/`pdpjseeu` adicionados ao encadeamento existente, com reconhecimento real dos formulários e opção de aba nova;30 testes de lógica aprovados.
- [ ] Renovação de sessão e conector comercial PDPJ, descoberta por documento/paginação e persistência por essa origem. Consulta criminal documental ainda não executada; não confundir formulário logado com homologação SEEU por CPF ou emissão de certidão.

Contrato e log desta ampliação no [CNJ](../cnj/README.md#pdpjjusbr-autenticado--15102026); [prova](../cnj/smokes.md#2026-10-15--pdpj-autenticado-e-consulta-tjgo). Sem desembolso novo ou mudança de gates. A oferta Projudi/certidões já liberada continua independente desta ampliação.

## Atendimento com custas — 15/10/2026

**Decisão expressa do usuário:** disponibilizar as modalidades pagas no catálogo, com pedidos atendidos pela equipe e custas aprovadas pelo cliente antes da emissão. Isto substitui o adiamento comercial anterior; não autoriza novos gastos de homologação, pagamento da guia SANEAGO nem emissão de testes.

- [x] Treze entradas de atendimento no catálogo, com marca TJGO, PF/PJ conforme modelo e CTA **Solicitar orçamento**. Incluem PJ cível/criminal 1º, licitação, análise manual PF/PJ, autoria, execução, interdição, prática forense e narrativas digital/física.
- [x] Solicitação sem débito; equipe discrimina custas/serviço, unidade, escopo, prazo e validade do orçamento. Aceite versionado do cliente precede débito único e emissão. Custas fora da franquia; nenhum valor de prévia vira tarifa universal.
- [x] Fila assistida recebe os pedidos aprovados; registro de pagamento já realizado exige valor igual ao aprovado e recibo privado, sem duplicar custo. Entrega de PDF oficial usa arquivamento/registro/estorno existentes, com conferência humana e sem validade inventada.
- [ ] Emissão, compensação e PDF reais de cada modalidade com custas continuam sem homologação automática. A oferta é de atendimento condicionado à cotação, não de emissão automática comprovada.

**Validação/publicação:** 95 testes/1.486 asserções; 16 cenários visuais; caches/rotas atualizados e conta cliente real confirmou 8 orçamentos PF/8 PJ (13 modalidades distintas), mantendo cinco entradas automáticas/processuais PF e três PJ. Nenhum desembolso ou pedido real de teste.

Entrada cliente: `/app/consultas/tjgo-atendimento`; operação: `/app/admin/atendimento-assistido`. [Contrato](certidoes.md#atendimento-e-orcamento--15102026) · [Catálogo](catalogo-operacional.md#modalidades-com-orcamento--15102026) · [Ledger](smokes.md#2026-10-15--catalogo-com-atendimento-e-aprovacao-de-custas).


**Liberação para clientes — 14/10/2026:** usuário definiu como prioridade disponibilizar processos e certidões para acompanhamento. **Oferta existente confirmada em produção para conta não admin:** consulta Projudi PF/PJ, acompanhamento dos dois graus e seis negativas automáticas (PF cível/criminal 1º/2º e PJ cível/criminal 2º), sem trava admin. Scheduler horário ativo; duas varreduras reais confirmaram leitura, persistência, releitura sem duplicação e reagendamento. Nenhum gate novo necessário. [Prova de liberação](projudi-smokes.md#2026-10-14--oferta-para-clientes-e-acompanhamento-real).

**Ampliação técnica preservada:** carteira completa do controle público e percurso/retomada acima de40 homologados pela fila em banco exclusivo, sem cadastrar OAB de exemplo em produção. SEEU público por CNJ com ficha e movimentos reais implementado e persistido/replay conferidos. Integração comercial PDPJ, CPF arquivado positivo e emissões restantes continuam pendentes; **não impedem a oferta comprovada acima**, nem passam a integrar essa oferta por esta decisão. [Provas e limites](#homologação-real-de-carteira-e-seeu--14102026).

**Estado histórico em 13/10/2026 (superado pela [homologação de14/10](#homologação-real-de-carteira-e-seeu--14102026)):** carteira OAB agora agrega arquivados e busca padrão, deduplicando por CNJ, com checkpoint, quatro páginas por job, agora sem interrupção fixa na página40. API `processos-tjgo` implementada em beta para CPF/CNPJ, página1–40 e recorte opcional; execução autenticada em produção comprovada no protocolo928:15 registros, débito únicoR$0,40 e replay sem nova cobrança; demais recortes não inferidos. Operador relatou11/11 páginas,135 públicos únicos/17 linhas restritas eR$0,03 estimados no admin. SEEU: dois controles com CNJ GO responderam na consulta pública após desafio AWS WAF; fichas públicas já contêm metadados/partes; movimentos AJAX e PDPJ/SSO ainda não homologados, integração comercial pendente. PJ1 exigiu guia na submissão real, sem PDF. Jurisprudência excluída por decisão do usuário. [Contrato vigente](projudi.md#integracao-da-carteira-e-api--13102026) · [Provas](projudi-smokes.md#2026-10-13--carteira-api-e-pesquisa-das-pendencias). Históricos abaixo não substituem esta atualização.

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **GO**.

## Onde retomar

**Decisão de14/10 (ampliada pelo atendimento de15/10 acima):** oferecer aos clientes as sete fontes já comprovadas e o acompanhamento Projudi, conforme prioridade expressa do usuário em14/10. Conta não admin confirmou cinco entradas PF/três PJ disponíveis (a fonte processual aparece nos dois tipos); roteador cobre os dois graus. Não condicionar essa liberação à homologação adicional de CPF arquivado, integração comercial PDPJ ou homologação das emissões assistidas. Esses itens continuam registrados como ampliação, sem prometer cobertura integral.

**Auditoria corrente:** [matriz consolidada](#matriz-consolidada--retomada-gratuita-de-08102026), [carteira e oferta](#auditoria-real-da-carteira-e-oferta--08102026) e
[publicações por CNJ](#publicacoes-por-cnj--prova-gratuita-em-08102026).
Carteira completa de controle e percurso/retomada além de40 comprovados em14/10; o controle de alto volume permanece parcial. Descoberta de arquivados OAB/CNPJ comprovada pelo critério explícito em10/10; CPF ainda sem controle arquivado positivo. SEEU público por CNJ homologado tecnicamente; login PDPJ e positivo por CNJ comprovados em15/10, integração comercial e acervos adicionais continuam abertos.

**Processos Projudi: modalidades básicas de busca homologadas em 08/10/2026**, com positivos reais por
número, CPF, CNPJ, nome e OAB completa. Fonte ativa, paginação, fichas, movimentações e instância
homologadas no recorte público. A tela de relatórios usa GO na categoria de certidões e processos para PF/PJ, conforme fontes disponíveis e recorte em [certidões](certidoes.md).
Contrato e evidências abaixo; OAB exige UF e complemento cadastrado na origem.

Isso não encerra acervos físicos nem PDPJ. Cadastro OAB guarda complemento; carteira GO tem checkpoints sem teto fixo de40, com um controle completo real e outro de alto volume parcial. Descoberta arquivada OAB/CNPJ comprovada em10/10; CPF arquivado positivo pendente. Certidões seguem frente independente, com estado próprio em [certidões](certidoes.md).
Não inferir cobertura integral do tribunal nem homologação apenas de `pronta()`.

## Investigação de 08/10/2026

Na investigação inicial: cobertura parcial, sem certidões integradas. Sondas de processos autorizadas pelo usuário até
R$ 0,30, sem cobrança a clientes. Evidências e limites no [ledger](projudi-smokes.md).

| Busca | Origem pública | Caminho atual do produto |
|---|---|---|
| Número CNJ | Com máscara retorna ficha; curto `5119738-92` também; dígitos puros falham na amostra | Corrigido: preserva/formata CNJ, trata ficha direta e confere o número; smoke final positivo |
| CNPJ | Positivo: 15 linhas, 1.953 páginas na amostra Banco do Brasil | Já implementado; paginação/fichas também comprovadas em setembro |
| CPF | Campo `CpfCnpjParte`, suportado pelo formulário | Homologado com CPF autorizado: 3 processos, incluindo o processo público de controle |
| Nome | `BANCO DO BRASIL`, não exato: 15 linhas, 2.107 páginas | Fonte agora repassa nome explícito/fallback sem documento; smoke final positivo; correspondência nominal exige revisão |
| OAB | Formulário separado `TipoConsultaProcesso=1`, sem login no GET | Implementado por inscrição completa (UF+número+complemento); positivo com 13 públicos/2 restritos e página 2; cadastro genérico já guarda complemento; integração da carteira ao vivo pendente |

Não equiparar resultado nominal à identidade documental. As contagens são o total anunciado
pela origem, não processos integralmente baixados. As primeiras sondas OAB não expuseram `advogadosProcesso` nem a inscrição nas fichas;
o smoke posterior homologou o formulário separado com duas inscrições de resultados distintos.
Isso não comprova a identidade civil do advogado nem cobertura integral da carteira.

### Certidões e contratos preliminares

Inventário do [portal de emissão](https://www.tjgo.jus.br/index.php/processos/emissao-de-certidoes)
e [FAQ institucional](https://www.tjgo.jus.br/index.php/sic/faq-perguntas-frequentes-informacoes-sobre-servicos-judiciarios-sic).
Na investigação inicial, somente GETs foram conferidos. Posteriormente, seis negativas PF 1º/2º e PJ 2º tiveram PDF/original homologados e venda liberada; nenhum pagamento de custas.

| Modalidade | Caminho / requisitos observados | Prioridade proposta |
|---|---|---|
| PF 1º grau cível / criminal | `CertidaoNegativaPositivaPublica?PaginaAtual=1&TipoArea=1` ou `2`; `Nome`, `Cpf`, `NomeMae`, `DataNascimento`, `Id_Comarca`/`Comarca`, Turnstile; POST `PaginaAtual=3` | Liberadas: PDFs/originais negativos de ambas as áreas; todas as comarcas desde 05/1996, emissor Goiânia/12 |
| PF 2º grau cível / criminal | `CertidaoSegundoGrauNegativaPositivaPublica?PaginaAtual=1`; mesmos dados de identidade, `TipoArea=1/2`, sem comarca no formulário, Turnstile | Liberadas: negativas automáticas, PDF/original conferidos |
| PJ 2º grau cível / criminal | `CertidaoSegundoGrauNegativaPositivaPublicaPJ?PaginaAtual=1`; `RazaoSocial`, `Cnpj`, `TipoArea=1/2`, Turnstile | Liberadas: negativas automáticas, PDF/original conferidos |
| PJ 1º grau / licitação, falência, recuperação | Guia paga + distribuidor. Link antigo `CertidaoNegativaPositivaPublicaPJ?PaginaAtual=1` respondeu 404 | Alta demanda, entrega assistida; não prometer emissão automática |
| Narrativa de processo digital | Guia/custas; `CertidaoGuia` permite narrativa após compensação. FAQ prevê emissão em cerca de 15 min; isenção ou conteúdo específico exige serventia/petição | Segunda etapa, com custas separadas e acompanhamento |
| Autoria PF/PJ, execução, interdição, prática forense e negativas/positivas PF/PJ por grau | Catálogo de guias `GuiaEmissaoPrevia?PaginaAtual=3&passo=guias_certidao` | Requerimento/custas; guia não prova PDF automático |

O portal declara que positivas não são emitidas automaticamente: distribuidor. Homonímia pode
exigir conferência manual. FAQ informa compensação de guia PJ 1º grau em 2–72 h. Não foi medida
tarifa de custas. `CertidaoGuia` recebe `numeroGuia` completo, `TipoCertidao=O/R` e captcha;
texto da origem esclarece que, exceto narrativa, a certidão deve estar emitida pelo distribuidor
para consultar a cópia. A certidão criminal PF pode verificar SEEU/Auditoria Militar/JECrim;
isso não amplia a cobertura do conector de processos.

### Acervos adicionais e decisão de integração

| Acervo | Evidência / cobertura atual | Decisão proposta |
|---|---|---|
| Físico 1º/2º grau, turmas julgadoras e arquivados 1º | Sondagem gratuita posterior: quatro formulários NATWEB HTTP 200, todos com proibição expressa de automação | Inviável automatizar nas condições publicadas; sem conector ou liberação |
| Agravo para eliminação | NATWEB separado, somente OAB visível; formulário e consulta gratuita responderam 200 | Bloqueado: só negativo na amostra, sem ficha/paginação/movimentações positivas |
| Arquivados digitais | FAQ orienta remover filtro de status; tipo 24 não possui filtro, tipo 1 já envia status vazio | Ficha arquivada real comprovada pelo provider por número; descoberta por parte/OAB pendente |
| SEEU / execução penal | Sistema nacional separado; fonte `CnjSeeuProcessosFonte` existente em manutenção; sondagem posterior: entrada 200, consulta pública 405/AWS WAF | Homologar GO em fonte nacional; nenhuma chamada InfoSimples nesta tarefa |
| DataJud | Provider e fonte de histórico existentes; consulta gratuita ao CNJ conhecido retornou 1 processo, HTTP 200 | Reaproveitar para número/histórico, sem substituir origem atual nem descobrir por CPF/OAB |
| DJEN | Client/varredura OAB existentes; FAQ aponta DJEN desde 16/05/2025 | Homologar recorte GO na integração existente; publicações não são acervo completo |
| Jurisprudência | `ConsultaJurisprudencia`: termo, número, órgão, magistrado, instância, datas; SDM2 distingue atos físicos publicados após março/2014 | Útil para pesquisa jurídica, etapa posterior às buscas e certidões |
| PROAD / administrativo | Andamentos públicos por número comprovados; inteiro teor exige código; acervo distinto do judicial | Ferramenta gratuita autenticada entregue posteriormente; prova e limites na seção PROAD abaixo |
| EXECPENWEB histórico | TJGO determinou migração para SEEU e baixa até 31/01/2022; link público remete ao Projudi comum | Migrado por determinação institucional; histórico integral/residual não comprovado, sem fonte duplicada |

Próximos passos processuais: fechar descoberta de arquivados e os acervos adicionais; carteira OAB tem recorte limitado validado pela fila, sem prova integral; fechar limites do legado e execução penal. Certidões com custas estão adiadas pelo usuário. A investigação inicial não alterou gates/cards. A implementação posterior corrigiu o conector
de processos e seu normalizer; certidões continuam em frente separada. Não há promessa de acesso público a segredo de justiça.

<a id="ampliacao-processual-gratuita--08102026"></a>

## Ampliação processual gratuita — 08/10/2026

**Resultado: nenhuma nova fonte liberada.** Projudi homologado preservado; SEEU recebeu correção
defensiva com testes, mantendo seus gates fechados. Sem alteração de certidões, preços, migrations
ou UI. Contrato do Projudi/SEEU e limites técnicos: [projudi.md](projudi.md#ampliacao-gratuita--contratos-e-limites-verificados-em-08102026).
Provas desta rodada: [ledger](projudi-smokes.md#2026-10-08--ampliacao-processual-sem-gastos).

Os antigos 403 das subpáginas não provavam indisponibilidade do sistema efetivo: os cinco
formulários NATWEB responderam **200** por GET direto sem proxy. Não houve redirecionamento
nesses cinco GETs. A classificação abaixo vale para automação no OficialData, não para acesso humano.

| Ordem / módulo | Sistema e URL efetiva | Busca pública observada | Abrangência / sobreposição | Decisão |
|---|---|---|---|---|
| 1. Físico 1º | [NATWEB SPG](https://natweb.tjgo.jus.br/spg/Consulta_Proc.php) | Número antigo/novo, nome sem acentos, número OAB+UF; capital/interior; sem CPF/CNPJ no formulário | Legado de 1º grau; períodos e extensão não medidos; digitalizações podem coincidir com Projudi | **Inviável**: aviso proíbe consultas automatizadas |
| 1. Físico 2º | [NATWEB SSG](https://natweb.tjgo.jus.br/ssg/Consulta_Proc.php) | Número antigo/novo, nome sem acentos, OAB+UF; sem documento | Legado de 2º grau; extensão histórica não homologada | **Inviável**: mesma proibição |
| 1. Turmas julgadoras | [NATWEB STJ](https://natweb.tjgo.jus.br/stj/Consulta_Proc.php) | Número antigo/novo, nome sem acentos, OAB+UF; sem documento | Acervo próprio identificado pelo título; não converter automaticamente em 2º grau/Turma Recursal | **Inviável**: mesma proibição |
| 1. Arquivados físicos 1º | [NATWEB SPG arquivo](https://natweb.tjgo.jus.br/spg/Consulta_Proc_Arq.php) | Apenas número visível e capital/interior | Arquivo físico; não equivale a arquivados digitais nem a desarquivamento | **Inviável**: mesma proibição |
| 1. Agravo para eliminação | [NATWEB SSG descarte](https://natweb.tjgo.jus.br/ssg/Consulta_Proc_Descarte.php) | Apenas OAB+UF visíveis; número/nome são campos ocultos, não modos homologados | Recorte de agravos para descarte/guarda definitiva, não todos os agravos/processos de 2º grau | **Bloqueado**: ausência de positivo real, contrato de detalhes/sigilo desconhecido |
| 2. Execução penal | [SEEU nacional](https://seeu.pje.jus.br/seeu/) → `usuario/logon.do?actionType=inicio`; link público `processo/consultaPublica.do?actionType=iniciar` | Consulta pública separada do login; formulário não obtido nesta rodada por WAF. Revenda existente envia CPF/CNPJ; painel documenta número/nome/nome da mãe, não OAB homologada | Execução penal, não ações penais em geral; GO institucionalmente aderente, positivos GO não homologados pela fonte | **Bloqueado**: AWS WAF, gates existentes e prova específica de GO ausente |
| 3. Arquivados digitais | [Projudi parte](https://projudi.tjgo.jus.br/BuscaProcesso?PaginaAtual=4&TipoConsultaProcesso=24) e formulário OAB tipo 1 | Número/CPF/CNPJ/nome já homologados; OAB completa em formulário próprio; status sem restrição no conector | Mesmo acervo digital/mesma chave, não novo sistema nem fonte; alcance dos arquivados não comprovado | **Implementável pelo conector atual, homologação bloqueada**: falta positivo arquivado real com ficha/atos |
| 4. Monitoramento OAB | Projudi tipo 1 + cadastro `OabMonitorada` | Avulsa com UF+número+N/A/B/S homologada anteriormente; cadastro guarda só UF+número | Carteira pública pode conter linhas sigilosas e vários graus; DJEN é descoberta por publicações, não carteira integral | **Bloqueado**: persistência/formatação/carteira genérica não suportam complemento |
| 5. EXECPENWEB | [Entrada histórica](https://projudi.tjgo.jus.br/index2.jsp), 200 com login; link público `BuscaProcesso?PaginaAtual=4` abre Projudi comum | Link público: mesmos critérios do Projudi; nenhum modo exclusivo EXECPENWEB público demonstrado | Cálculos/execuções migrados por determinação para SEEU; baixas/cálculos antigos podem permanecer no Projudi, sem prova de integralidade | **Migrado por determinação**: sem criar conector duplicado; inventário residual pendente |

**Paginação, ficha, movimentações, comprovantes e sigilo:** no Projudi digital permanecem as
provas anteriores do contrato/ledger, inclusive dois graus e linhas restritas. Não foram repetidas
com captcha nesta tarefa. Nos quatro formulários que proíbem automação, nenhuma busca foi
submetida: esses itens continuam desconhecidos, sem inferir ausência/cobertura. No descarte,
uma resposta negativa explicitou a OAB consultada e não trouxe linhas; não homologa positivo,
paginação, identidade de processo, grau, ficha, atos, comprovante oficial nem tratamento de sigilo.
No SEEU, a classe existente não implementa `FontePaginada` nem busca por número: detalhe apenas
do primeiro processo na revenda, sem atos por registro no acervo. Não generalizar essa limitação
do contrato InfoSimples a tudo que a interface SEEU pode disponibilizar.

**Custo e acesso:** formulários NATWEB públicos, sem login/solver usado; nenhum custo de consulta
foi observado nesta rodada. Não houve submissão nos módulos proibidos. Descarte sem widget
captcha visível nas respostas medidas; isso não homologa todas as situações. Projudi continua
com Turnstile; o caminho de produção usa solver e saída residencial, incompatíveis com o teto
zero desta tarefa. SEEU público devolveu **405 Human Verification/AWS WAF**, não “nada consta”;
login/frameset 200 não comprova acesso à pesquisa. Nenhum login realizado ou restrição contornada.

**Reaproveitamento:** motor `Fonte`/`FonteProcessual`/registry/persistência e comprovantes podem
ser reutilizados em contratos públicos autorizados. NATWEB não é o Projudi digital: não reutilizar
seu parser por semelhança do tribunal. SEEU já tem chave nacional/provider InfoSimples; não criar
`tjgo_seeu` nem declarar `tribunaisAtendidos=['8.09']`, pois ele não cobre o acervo geral TJGO.

### Pendências concretas

- [x] Conferir artefatos/comandos/config do Projudi e fonte/gates/limites SEEU no código e runtime.
- [x] Investigar os cinco formulários físicos, links efetivos e restrições, sem consultas proibidas.
- [x] Identificar destino institucional EXECPENWEB e link público comum, evitando duplicação.
- [x] Corrigir SEEU malformado: INDETERMINADO sem negativa/acervo parcial; explicitar corte local do resumo.
- [ ] NATWEB: obter autorização institucional/API permitida antes de qualquer automação dos quatro módulos proibidos; depois homologar positivos, grau, identidade, páginas, ficha, atos e sigilo.
- [ ] Descarte: obter amostra pública conhecida com resultado positivo neste módulo específico; validar os mesmos itens. Não enumeração de inscrições OAB nem expansão para fontes comuns proibidas.
- [ ] SEEU GO: obter consulta pública permitida sem WAF e positivo conhecido com identidade/juízo GO, grau, páginas, ficha/atos/comprovante e sigilo; cumprir os gates já existentes. Nenhuma chamada faturável autorizada.
- [ ] Arquivado digital: amostra real com `Status=Arquivado`, número/identidade/grau/atos conferidos na mesma sessão pública; confronto de busca por parte/OAB sem status e paginação quando aplicável. Capturas anteriores examinadas não contêm esse positivo.
- [ ] Monitoramento OAB: requer complemento explícito opcional por inscrição, validação N/A/B/S, unicidade/identidade da inscrição, persistência e compatibilidade de DJEN/e-SAJ/eproc. Não guardar letra em JSON de estados nem inferir N. A coluna própria exigiria alteração de schema, fora desta autorização sem migrations; não migrar silenciosamente o número para número+letra. Carteira também precisa respeitar graus por ficha, truncamento/páginas e restritos; testes atuais preservam GO como `intimacoes`.
- [ ] EXECPENWEB: confirmação institucional do acervo residual/consulta histórica permitida; determinação de migração não prova completude por registro. Deduplicar por CNJ e preservar proveniência antes de agregar eventual resíduo ao SEEU/Projudi.

Histórico por número no DataJud e publicações do DJEN continuam complementares; não são
descoberta completa por pessoa. A notícia institucional de [16/12/2021](https://www.tjgo.jus.br/index.php/agencia-de-noticias/noticias-ccs/17-tribunal/23191-tjgo-fixa-prazo-para-bloqueio-definitivo-do-modulo-execpenweb-do-sistema-projudi)
fixa migração/baixa até 31/01/2022, sem provar a conclusão integral de cada unidade.

### Texto comercial processual autorizado pelas provas atuais

> Consulta de processos públicos digitais do TJGO no Projudi, de 1º e 2º grau, por número,
> CPF/CNPJ, nome ou inscrição OAB completa, com paginação e dados e movimentações disponíveis
> na consulta pública. Buscas por nome exigem conferência de identidade. Não inclui acesso a
> processos sigilosos, cobertura integral de acervos físicos, execução penal no SEEU ou carteira
> completa de monitoramento por OAB. A abrangência de arquivados digitais ainda está em validação.

## Preparação das certidões (08/10/2026)

Seis negativas automáticas liberadas: cível/criminal PF **1º e 2º grau**, e cível/criminal PJ **2º grau**,
com PDF e original conferidos no localizador. Emissão gratuita no TJGO, até dois captchas de
operação. PF exige nome/CPF/mãe/nascimento; PJ razão social/CNPJ. Não pedem comarca.
PF 1º usa emissor Goiânia/12 internamente: os dois PDFs confirmam TODAS AS COMARCAS desde 05/1996. PJ 1º e positivas/distribuidor
não são emissão automática homologada. Criminal PF inclui consulta SEEU na amostra; as outras
três excluem SEEU. Sem validade oficial inventada. Contrato e ledger em [certidões](certidoes.md).

- [x] Quatro famílias 2º grau: PDF real, identidade/tipo/grau/abrangência e validação.
- [x] Provider/fonte, catálogo, comprovante, registro e estorno manual reutilizando motor.
- [x] PF 1º: PDF/original negativos, todas as comarcas, parser/motor e catálogo.
- [ ] PJ 1º/manual/custas e demais espécies; não declarar cobertura integral.

## Implementação das buscas em 08/10/2026

- [x] Número: CNJ formatado ou 20 dígitos, número curto com DV, ficha direta e conferência do retorno.
- [x] Documento: contrato numérico CPF/CNPJ, preservação de zeros e CNPJ positivo pela fonte final.
- [x] Nome: encaminhamento pela fonte, aplicabilidade e marcação `busca_nominal`/identidade não confirmada.
- [x] OAB: formulário tipo 1, UF numérica lida da origem, complemento N/A/B/S obrigatório, CNJs completos pela ficha, paginação/sessão próprias e sigilo separado.
- [x] Segurança da relação: não transformar erro em negativo, não abrir linhas declaradas sigilosas, não persistir número curto como CNJ, deduplicar CNJs na página.
- [x] CPF positivo: CPF autorizado pelo usuário retornou 3 CNJs completos, incluindo `0205631-34.2015.8.09.0051`, 3 fichas sem truncamento.
- [x] Cadastro genérico OAB preserva complemento explícito N/A/B/S e identidade separada por letra. Carteira pública GO integrada com páginas/graus/restritos e checkpoint; homologação ponta a ponta ao vivo continua pendente, ver [fechamento OAB](#cadastro-e-carteira-oab--08102026).

Smokes finais pela `TjgoProjudiProcessosFonte::params()` e `ProjudiTjgoProvider`: número 1,
CNPJ 15, nome 15, OAB 13 públicos + 2 sigilosos; página 2 OAB 15 linhas/14 CNJs únicos na
captura, R$ 0 de captcha adicional. Inscrições com A/S foram exercitadas; omitir complemento
retornou erro na origem, agora recusado localmente antes de gastar captcha. Nome continua
hipótese de correspondência. Não houve lotes, débito a clientes ou emissão de certidões.

## Documentos neste diretório

- [Mapa de fechamento das certidões](certidoes.md#mapa-de-fechamento--guias-e-atendimento-08102026):
  12 modelos de guia por GET, dados exigidos, comarca/distribuidor, custos de referência de 2026,
  atendimento, critérios de homologação e ordem de implementação. Sem nova emissão/pagamento.

- [Certidões](certidoes.md): seis negativas PF 1º/2º e PJ 2º liberadas; contrato/PDF/localizador e mapa de 12 guias restantes, limites e pendências.
- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [tjgo-projudi — contrato](projudi.md) · [smokes](projudi-smokes.md)
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [x] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-12-03 — Venda por grau na tela e na API, com a ficha de todas as linhas pela rota pública ([contrato](projudi.md#consulta-por-grau--03122026)); combinada vira motor interno. Provada em produção no mesmo dia, com e sem processo.
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
- 2026-10-07 — Revisada a pergunta de cobertura integral: processos parcialmente homologados e certidões sem integração; corrigida no contrato a pendência de paginação já comprovada pelo ledger de 23/09.

- 2026-10-08 — Investigados buscas, certidões e acervos com 8 captchas autorizados (~R$ 0,24 estimados); número funciona na origem mas falha no conector, nome não é repassado pelo produto e OAB exige homologação de identidade; inventário e prioridades registrados.

- 2026-10-08 — Certidões: seis candidatas bloqueadas, transporte e comando de smoke privado; 11 testes passaram, sem emissão/PDF/captcha/custas.
- 2026-10-08 — Smoke autorizado PJ 2º grau cível do Banco do Brasil: uma tarefa de captcha,
  HTTP 200 com encaminhamento ao distribuidor, sem PDF/guia/custas. Resposta não confirmou positiva
  nem tarifa; transporte/teste reconhecem manual, fontes continuam bloqueadas. Provas no ledger.
- 2026-10-08 — Continuação: criminal PJ 2º emitiu PDF negativo gratuito do Banco do Brasil,
  conferido no localizador; parser/validação e testes do motor entregues com gate desligado.
  Sem prazo de validade expresso; SSG/Processo Digital/militar 2º, exclui SEEU. PF e demais modalidades pendentes.

- 2026-10-08 — Corrigidas e testadas buscas por número/documento/nome e integrada OAB com complemento, ficha/paginação e sigilo; CPF positivo e cadastro genérico OAB permanecem pendentes.

- 2026-10-08 — CPF autorizado homologado pela fonte/provider finais: 3 processos, processo de controle confirmado, fichas completas, sem saldo/lote de cliente; critérios número/CPF/CNPJ/nome/OAB completa com positivos registrados.

- 2026-10-08 — Encerrado o recorte de buscas públicas do Projudi; mapa de relatórios GO conferido em PF/PJ e explicação de acervo incluída na seleção, sem declarar cobertura integral.

- 2026-10-08 — Certidões: quatro negativas de 2º grau PF/PJ liberadas após PDF/original reais; emissão gratuita, operação com captcha, manual estornado. Primeiro grau/custas continuam pendentes.

- 2026-10-08 — CPF próprio fornecido pelo usuário: cível/criminal PF 2º negativas, emitidas e conferidas pelo provider/fonte finais sem mocks. Quatro captchas, emissão gratuita, PDFs privados entregues; sem cadastro alterado ou débito de cliente.

- 2026-10-08 — PF 1º cível/criminal emitidas com CPF autorizado, originais conferidos e venda liberada após testes; TODAS AS COMARCAS/desde 05/1996. PJ 1º segue taxa/distribuidor.

- 2026-10-08 — Mapa de Relatórios GO atualizado para certidões e processos por PF/PJ, sem ampliar o conector processual; pendências explícitas, criminal PJ 2º permanece avulsa. 64 testes/489 asserções e Pint aprovados; Chromium 1440/390 px, PF/PJ, claro/escuro, alternância de tema, seleção e ausência de overflow/erros JS. Revisão visual aprovada; APIs de alvo/orçamento simuladas, sem novo PDF, captcha ou débito. Capturas em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/tribunais/tjgo/tjgo-relatorios-certidoes-20261008/`.

- [x] 2026-10-08 — Mapeados por GET os 12 modelos de guia do TJGO, comarca/distribuidor e custos de referência de 2026; matriz e critérios no [contrato](certidoes.md#mapa-de-fechamento--guias-e-atendimento-08102026), provas no ledger. Sem emissão/pagamento; PJ 1º e entrega manual permanecem pendentes.

- 2026-10-08 — Custos: seis modelos de guia com prévia de R$ 77,53, sem emissão/pagamento; demais referências e exceções na matriz do contrato, identidade PF requer autorização específica.

- 2026-10-08 — Autorização específica gratuita: prévias autoria PF, interdição e PF assistida cível 1º/2º confirmaram R$ 77,53 cada; dez modelos cotados em prévia, sem guia final/pagamento/captcha. Execução/prática forense e homonímia permanecem condicionais.


- 2026-10-08 — Ampliação processual gratuita registrada: NATWEB com quatro restrições expressas, descarte sem positivo, SEEU GO bloqueado (normalização defensiva corrigida), Projudi arquivados/OAB genérico pendentes, EXECPENWEB com migração para SEEU determinada. Nenhuma fonte nova liberada, R$ 0; Pint e 75 testes/458 asserções aprovados, sem UI/preços/migrations/certidões alterados.

## Retomada — cobertura pública com limites (08/10/2026)

- [x] Amostra pública digital realmente arquivada identificada: CNJ
  `5255279-33.2021.8.09.0035`, ficha `Status=Arquivado`, 160 eventos, grau 1 e sigilo Não.
  Parser/fonte reais conferidos localmente; [contrato e limites](projudi.md#arquivado-digital--prova-positiva-posterior-em-08102026).
- [x] Arquivado homologado pelo provider/fonte reais por CNJ no caminho público gratuito: 160 movimentações, grau 1, identidade/sigilo/status conferidos.
- [ ] Descoberta de arquivado por parte/OAB sem status; não afirmar carteira integral com prova de ficha por número.
- [x] Complemento no cadastro OAB e integração da carteira pública GO com graus reais, páginas/restritos e checkpoint transacional; cobertura parcial explícita.
- [ ] Homologar uma execução completa da nova carteira pela fila/origem real; regressões simuladas e smokes avulsos não substituem essa prova.
- [ ] SEEU GO: Integra também bloqueado por WAF; Consulta Criminal PDPJ exige login na
  aplicação examinada. Nenhum positivo GO, credencial ou fonte nova liberada.
- Certidões com custas permanecem documentadas e **adiadas pelo usuário nesta etapa**;
  seis negativas automáticas anteriores preservadas. NATWEB continua dependendo de canal autorizado.

- 2026-10-08 — Retomado objetivo público: ficha arquivada real lida sem custos, 160 eventos
  confirmados por parser/fonte; alternativas SEEU investigadas sem login/solver. Descoberta
  de arquivados e carteira OAB ainda pendentes; sem mudança de código/gates/preços/UI.

## Cadastro e carteira OAB — 08/10/2026

- [x] `complemento` próprio, identidade `(conta, número, UF, letra)`, máscara/rotulagem sem apagar letras e sem inferir N para inscrições existentes.
- [x] DJEN com inscrição completa: GET gratuito `GO47081A` retornou 23 publicações; cinco itens da amostra confirmaram destinatário `47081A/GO`. Importação com letra exige destinatário exato; cancelamento de publicação já conhecida continua aplicável.
- [x] Carteira GO integrada ao Projudi já homologado avulso: quatro páginas por etapa, checkpoint/vínculos na mesma transação, job de continuação e proteção contra execução simultânea da mesma OAB. Grau vem da ficha; ficha existente/monitoramento são preservados.
- [x] Cobertura por inscrição: com letra → GO parcial; sem letra → GO só publicações DJEN. Inscrição com letra não é enviada a outros conectores cuja grafia não foi homologada. Modal e selos refletem essa condição.
- [x] Erro, CNJ incompleto/de outro tribunal, leitura rasa, duplicação ou página inconsistente não carimbam conclusão. Limite total 40 páginas (até 600 linhas): mantém achados e checkpoint `limitada=true`, sem `carteira_buscada_em`; UI encerra espera com estado Parcial.
- [ ] Homologação ao vivo ponta a ponta da carteira e descoberta de arquivado por parte/OAB ainda pendentes. Esta implementação foi testada com respostas simuladas; não houve nova consulta Projudi com solver/proxy pago nem cadastro de OAB em produção.

Duas inscrições existentes preservadas com letra vazia; schema incremental compatível aplicado em produção sem migration nova. Migration existente e [mapa do schema](../../plataforma/schema.md) atualizados na mesma alteração. Evidências e execução: [ledger](projudi-smokes.md#2026-10-08--cadastro-oab-complementar-e-carteira-go-com-retomada).
Certidões com custas permanecem adiadas; NATWEB/SEEU e resíduo EXECPENWEB mantêm seus bloqueios/pendências.

- 2026-10-08 — Implementados cadastro/DJEN com complemento e carteira GO retomável pela fila, validação estrita de páginas/graus e limites visíveis. Regressões OAB/Pint e revisão visual desktop/celular claro/escuro aprovadas; nova execução paga Projudi não realizada, homologação ao vivo pendente.


<a id="acervos-de-atos-e-administrativo--verificacao-gratuita-em-08102026"></a>

## Acervos de atos e administrativo — verificação gratuita em 08/10/2026

O [menu institucional](https://www.tjgo.jus.br/index.php/processos/atos-judiciais-jurisprudencia)
aponta pesquisas independentes do conector de processos. Não declarar que a ficha processual
ou DJEN esgotam os documentos públicos do TJGO. Nesta rodada, somente GETs gratuitos; sem
solver/login, pesquisa por nome/documento pessoal, código privado, emissão ou custo.

| Recorte | Prova atual | Limite / pendência |
|---|---|---|
| Jurisprudência Projudi | `GET ConsultaJurisprudencia`: 200/38.730 bytes, formulário público com texto, CNJ, unidade, magistrado, instância, área, órgão e datas; POST com `g-recaptcha-response`/Turnstile | Sem consulta positiva, paginação ou inteiro teor homologados; nenhum conector específico |
| Publicações Projudi | `GET ConsultaPublicacao`: formulário inicial 200/43.868 bytes; pesquisa CNJ posteriormente positiva sem captcha, 24 atos em dois controles | Entrega posterior na ficha, paginada/sob demanda; originais e busca nominal não homologados; sem equivalência presumida ao DJEN |
| SDM2 | [Página oficial](https://www.tjgo.jus.br/sdm2/consultaPublica/consultarAtoJudicialPublicado) identifica atos de processos físicos de 1º grau realizados após março/2014; pesquisa por texto ou número | Browser web leu formulário; GET direto da VPS retornou 403. Não prova indisponibilidade universal. Sem positivo/parser, cobertura anterior a março/2014 desconhecida |
| Jurisprudência antiga | Link institucional `https://www.tjgo.jus.br/jurisprudencia/juris.php`; GET direto e navegador web retornaram 403 nesta rodada | Período/acervo, sobreposição com Projudi, positivos e inteiro teor desconhecidos |
| PROAD administrativo digital | Formulário 200/2.598 bytes separa consulta de andamentos por número e inteiro teor por código. Número público de portaria oficial `202402000485357` → GET 200/31.233 bytes, assunto PORTARIA (CGJ), status Arquivado e 22 blocos de andamento | Sem código privado consultado. Página pública mostra datas/tipos de documentos, sem abrir inteiro teor; não confundir processo administrativo com CNJ judicial. Sem fonte registrada ou descoberta por CPF/OAB |

PROAD é um acervo público adicional identificado, não extensão automática do Projudi judicial.
Nenhuma integração nova, card ou chave comercial foi criada nesta rodada. As pendências acima
permanecem no inventário de cobertura; não chamar esses acervos de cobertos apenas porque o
formulário abre. Evidências: `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/tribunais/tjgo/tjgo-cobertura-gratuita-20261008/complementares-get.json`,
HTMLs dos três GETs 200 e `proad-publico-amostra.json`/`proad-publico-fatos.json`.

- 2026-10-08 — Carteira OAB: corrigida expectativa frontend e texto universal DJEN; 21 testes JS, Pint/15 arquivos e revisão visual em quatro combinações aprovados. Inventariados atos/publicações/SDM2/legado; PROAD público arquivado confirmado por número, sem inteiro teor/código privado ou integração nova.


## Ficha pública por CNJ — 08/10/2026

- [x] Provider/fonte finais: arquivado de 1º grau, 160 eventos; ativo de 2º grau, 301 eventos. GET direto, sem login/captcha/proxy, preço de provedor R$ 0, normalização de todas as movimentações.
- [x] Tentativa integrada por CNJ completo, sob `PROJUDI_TJGO_NUMERO_DIRETO`; mesma chave comercial e gate da fonte. Exige CNJ correspondente, sigilo Não, situação, grau reconhecido e eventos. Evidência HTML estruturada.
- [x] Resposta inconclusiva não vira negativa. Fluxo comum mantém fallback contratado; smoke `somente_gratuito` para antes de solver/proxy pago. Número curto e descoberta não ganham gratuidade por inferência.
- [x] Nova chave publicada no cache do app, três workers e scheduler sem substituir as demais; reinício gracioso da fila emitido. Nenhum processo/cliente gravado neste smoke.
- [ ] Descoberta por parte/OAB de arquivados, carteira OAB ponta a ponta, SEEU, legado e pesquisas adicionais mantêm suas pendências.

Contrato e prova: [ficha direta](projudi.md#ficha-publica-direta-por-cnj--08102026) e [ledger](projudi-smokes.md#2026-10-08--provider-final-por-cnj-sem-captcha-ou-proxy).

- 2026-10-08 — Provider por CNJ público homologado sem custos em arquivado/1º e ativo/2º, com 160/301 eventos normalizados; gate publicado com limites e fallback explícitos. Correção de arquitetura centralizou egresso das certidões, sem emissão ou nova modalidade.


## Limite observado no DJEN TJGO — 08/10/2026

- Publicações TJGO por dois CNJs públicos comprovadas gratuitamente: 11 e 12 resultados informados, 10 itens de cada examinados.
- Critérios OAB com A/S retornaram zero no TJGO; os mesmos números sem letra retornaram resultados cujos destinatários omitem o complemento. O positivo nacional com letra anterior era STJ.
- Não associar automaticamente inscrição com letra à sem letra. A importação exata protege a identidade, mas pode deixar de receber publicações TJGO que omitem complemento; zero não equivale a ausência de intimações. Homologar vínculo entre as grafias exige prova adicional.
- [ ] Resolver o contrato de identidade DJEN/Projudi das inscrições complementares; manter essa lacuna explícita na oferta enquanto pendente.

Provas no [ledger](projudi-smokes.md#2026-10-08--djen-tjgo-diferenca-entre-inscricoes-com-e-sem-letra).


### Carteira real — resultado do teste controlado de 08/10/2026

**Homologação ainda pendente.** Nova autorização de R$ 0,30: primeira tentativa não confirmou
todos os CNJs; diagnóstico sem captcha falhou na entrada; controle por OAB produziu relação
positiva, mas não concluiu em 600 segundos. Gasto estimado total R$ 0,06, sem cobrança a clientes.
GET gratuito recuperou 12 fichas públicas dos números abreviados da relação; uma pública
permaneceu inconclusiva por retornar duas linhas com o mesmo abreviado; seleção por ID
não confirmou ficha. Provider recebeu recuperação defensiva sem dispensar a confirmação
completa exigida pela carteira. [Contrato](projudi.md) e
[ledger](projudi-smokes.md#2026-10-08--diagnóstico-da-sessão-e-recuperação-gratuita-de-números-curtos).

- [x] Página pública inteira e retomada por fila em banco exclusivo comprovadas na auditoria
  posterior abaixo, sem transação externa longa ou interferência de outras suítes.

Log 08/10/2026: teste autorizado não homologou carteira; recuperação gratuita por número
abreviado implementada com confirmação estrita e limites registrados.


## Auditoria real da carteira e oferta — 08/10/2026

- [x] Carteira pela fila/origem em banco exclusivo: retomada em novo job e novo processo,
  40 páginas/130, 562 públicos únicos, 16 linhas restritas excluídas. Limite preservou vínculos
  e terminou como Parcial, sem conclusão falsa; retry no limite fez zero novas chamadas.
- [x] Contexto final `carteira_oab=true`, sem alteração global de config: quatro páginas reais,
  59 vínculos e continuação no checkpoint 5. Responsáveis opcionais ficam no fluxo avulso;
  carteira confirma ficha/CNJ/grau/eventos. Rodada de 40 páginas anterior à alteração final
  usou config local equivalente, explicitamente separada no ledger.
- [x] Catálogo real PF/PJ e exclusões comerciais registrados no
  [catálogo operacional](catalogo-operacional.md#oferta-auditada-em-08102026--catálogo-em-execução).
- [ ] Carteira integral além de 40 páginas não coletada; não anunciar totalidade da OAB.
- [ ] Descoberta de arquivados por nome/CPF/OAB: amostra nominal integral de três páginas
  não retornou o arquivado de controle; ficha por CNJ continua comprovada. Não inferir negativa
  do acervo arquivado com base nas buscas por parte.
- [ ] Identidade DJEN complementar, SEEU GO, legado/resíduo e jurisprudência/originais de atos
  continuam com os limites/pendências dos respectivos inventários; custas seguem adiadas.

**O que podemos oferecer hoje:** consulta pública digital com seus critérios homologados e
páginas sob demanda; ficha por CNJ de arquivado conhecido; seis certidões negativas nos
recortes de seus PDFs; carteira GO com limite e estado Parcial explícitos. Não vender cobertura
integral dos acervos, carteira completa, descoberta de todos os arquivados ou acesso a sigilo.
Publicações DJEN são complemento com lacuna de identidade por letra, não carteira completa.

Prova detalhada e custos no [ledger](projudi-smokes.md#2026-10-08--carteira-real-limitada-e-escopo-comercial-auditado).
70 testes/345 asserções e Pint aprovados; sem mudança de UI ou débito de cliente.

- 2026-10-08 — Carteira real validada até limite 40/130: 562 vínculos e retomada por fila;
  modo final confirmou quatro páginas sem responsáveis opcionais. Oferta auditada e contradições
  do catálogo corrigidas; busca nominal não descobriu arquivado conhecido. R$ 0,18 novos
  estimados (R$ 0,24 acumulados da autorização), provas privadas e escopo integral ainda pendente.

<a id="publicacoes-por-cnj--prova-gratuita-em-08102026"></a>

## Publicações por CNJ — prova gratuita em 08/10/2026

- [x] Relação Projudi por CNJ e paginação: 16 atos de ativo (15 + 1) e oito de arquivado,
  confirmados pelo coletor final, sem solver/proxy pago, saldo ou cadastro de clientes.
- [x] Parser, transporte exclusivamente direto e CLI técnica com validação defensiva;
  acentos corrigidos e regressão coberta. 32 testes/467 asserções, Pint/cinco arquivos.
  Regressão ampliada do provider/parsers processuais: 84 testes/824 asserções aprovados.
- [x] Entrega adicional na ficha de processo TJGO: publicações por CNJ, sob demanda e
  paginadas, sem cobrança adicional. Nenhuma chave comercial/card/preço novo; acesso limitado
  ao processo da conta. Seis testes/24 asserções da entrega; 39/493 com parser/egresso finais.
- [ ] Originais: dois downloads gratuitos devolveram formulário HTML; não prometer PDF
  ou integralidade. Busca nominal não encontrou arquivado de controle; não homologada.
- [ ] Jurisprudência continua inconclusiva (formulários GET/POST), SDM2 permanece 403
  pela VPS. Nenhuma dessas respostas prova ausência de atos.

Contrato em [Projudi](projudi.md#publicacoes-por-cnj--get-gratuito-comprovado-em-08102026),
provas no [ledger](projudi-smokes.md#2026-10-08--publicacoes-por-cnj-sem-captcha-ou-custo).
Publicações por número são complemento disponível na ficha, com limites de texto da relação,
sem promessa de original/PDF, histórico integral ou pesquisa nominal. Revisão visual desktop/
celular e claro/escuro, incluindo botão real de tema, foco/carregamento/paginação, aprovada.
Orçamento de captcha permanece R$ 0,24 estimados dos R$ 0,30 autorizados para carteira.

- 2026-10-08 — Novo acervo medido sem custo: 24 publicações por CNJ em ativo/arquivado,
  paginação e coletor/CLI comprovados; originais e entrega comercial pendentes, sem mudança de UI.

- 2026-10-08 — Publicações integradas à ficha sob demanda, endpoint autenticado e paginado;
  controller confirmou página real sem débito/alteração. 39 testes/493 asserções, Pint e revisão
  visual em quatro cenários; originais e demais acervos continuam pendentes.

## Webservices oficiais — auditoria de 08/10/2026

- [x] Operações públicas XML 74/75/77 do contrato institucional confirmadas nos controles
  arquivado/1º e ativo/2º: dados, 160/301 movimentos e responsáveis (juiz/relator).
- [x] Complemento opcional 74/77 integrado ao provider gratuito por número, sob configuração
  existente; carteira permanece dispensada. Falha preserva ficha; sem custos/chave/preço novo.
  66 testes/611 asserções e Pint quatro arquivos, provider real confirmado.
- [x] Operação 76 de pendências positiva tecnicamente: cinco registros no ativo, listas
  vazias no arquivado; campos/limites registrados, ainda sem entrega comercial desses dados.
- [ ] Descoberta por parte/OAB e carteira integral não homologadas por esse contrato;
  originais seguem pendentes. POST público sem token retornou formulário
  nos controles ativo/arquivado, sem PDF.

[Contrato e limites](projudi.md#webservices-publicos-oficiais--08102026),
[provas](projudi-smokes.md#2026-10-08--webservices-oficiais-e-responsaveis-gratuitos).
Os serviços por número não ampliam descoberta, acervos físicos/SEEU nem carteira completa.

- 2026-10-08 — Contrato oficial XML localizado e medido; juiz/relator gratuito integrado à
  ficha por número, 160/301 eventos preservados, sem gastos novos ou alteração de UI.

- 2026-10-08 — Operação 76 também medida sem custo: cinco pendências no ativo; normalizer
  existente preservou juiz/relator. Pendências não viram cálculo jurídico ou nova oferta.

## PROAD público — validação técnica de 08/10/2026

- [x] Coletor/parser/CLI por número administrativo sem código, confirmado na origem:
  21 andamentos datados, 25 metadados de documentos e marco de arquivamento separado.
  28 testes/443 asserções, Pint cinco arquivos; sem custos/alteração comercial ou UI.
- [x] Ferramenta autenticada de consulta administrativa em `/app/processos/proad-tjgo`,
  ligada ao acervo e sem cobrança adicional; controller real confirmou 21/25, sem débito
  ou persistência judicial; 34 testes/474 asserções e revisão visual nos dois temas/tamanhos.
- [ ] Inteiro teor, descoberta por partes, sigilo, situação ativa e integralidade sem
  homologação específica; API comercial e fonte/card avulso não criados.

[Contrato administrativo](proad.md), [prova](projudi-smokes.md#2026-10-08--proad-publico-metadados-validados).
Número administrativo não é CNJ; dados não entram na carteira judicial. Os 22 blocos da
captura inicial eram 21 andamentos datados e um marco sem data.

- 2026-10-08 — PROAD arquivado passou de captura manual a coletor técnico defensivo,
  com identidade/data/tipos conferidos; sem fonte/card/entrega comercial nova.

- 2026-10-08 — Metadados PROAD entregues como consulta administrativa gratuita por número;
  acesso autenticado, dados administrativos separados e limites conferidos na origem real,
  conforme [ledger](projudi-smokes.md#2026-10-08--proad-entrega-autenticada-gratuita).

<a id="matriz-consolidada--retomada-gratuita-de-08102026"></a>

## Matriz consolidada — retomada gratuita de 08/10/2026

Retomada gratuita conferida em **22:20 UTC / 19:20 de Brasília**, seguida pela rodada
consentida de quatro tarefas/R$ 0,12 estimados. Seções anteriores registram etapas históricas;
esta matriz inclui a [medição posterior](projudi-smokes.md#2026-10-08--buscas-consentidas-e-paginas-41-a-44).
Auditoria das provas anteriores no [ledger](projudi-smokes.md#2026-10-08--retomada-gratuita-matriz-e-editoriais).

| Frente | Estado / evidência | Custos e o que podemos vender |
|---|---|---|
| Projudi por CNJ/CPF/CNPJ/nome/OAB completa | **Entregue e comprovado no recorte homologado.** Positivos anteriores por critério; runtime atual: arquivado/1º com 160 movimentos e juiz, ativo/2º com 301 e relator | Catálogo sem usuário: R$ 3,90; plano/acordo pode alterar. CNJs atuais: custo R$ 0; descoberta pode usar captcha (config estimada R$ 0,03). Não vender completude/negativa fora do recorte |
| Seis negativas PF 1º/2º e PJ 2º | **Entregue e comprovado.** PDFs/originais anteriores; gates/catálogo atuais disponíveis; nenhuma nova emissão | R$ 4,90 sem usuário; captcha estimado R$ 0,03. Recorte do PDF/requisitos de identidade; positivas/manual e PJ 1º não incluídos |
| Publicações Projudi por CNJ | **Disponível com limites.** 24 atos anteriores; página 2/2 atual confirmou um ato, rota da ficha presente | Complemento gratuito sob demanda; texto/metadados da relação, sem original/PDF ou integralidade |
| Juiz/relator pelos serviços 74/77 | **Disponível com limites.** Provider atual confirmou os dois controles; API institucional documenta 74/75/76/77 | Complemento gratuito por número; falha opcional preserva ficha. Não amplia descoberta/acesso documental |
| Carteira OAB GO | **Disponível com limites.** Fila anterior 40/130 páginas/562 vínculos; provider final também medido nas páginas 41–44/129: 58 CNJs adicionais, união histórica 620; checkpoints/Parcial preservados | Oferta parcial por inscrição completa, teto de produção 40 páginas. Smoke isolado além de 40 não homologa fila/integralidade; lista mudou entre rodadas. Quatro tarefas novas no conjunto, R$ 0,12 estimados autorizados |
| Descoberta de arquivados por CPF/CNPJ/OAB | **Pendente.** CPF próprio vazio; CNPJ 45 fichas/3 de 1.955 páginas; OAB de controle 49 fichas/4 de 9, nenhum arquivado nos recortes. Um arquivado do CNPJ confirmado gratuitamente por CNJ | Não vender descoberta abrangente de arquivados ou negativa histórica. Ficha por CNJ não substitui descoberta. [Rodada consentida](projudi-smokes.md#2026-10-08--buscas-consentidas-e-paginas-41-a-44) |
| Documentos das publicações Projudi pela ficha | **Disponível na origem com limites; entrega pendente.** Prova posterior: duas decisões da relação de publicações correspondem a HTMLs assinados, PDFs com selo de 2/11 páginas e recibos públicos, obtidos gratuitamente pela ficha | Ainda sem download integrado no produto; não prometer todo documento/inteiro teor ou validação de cadeia certificadora. [Prova/contrato](projudi.md#documentos-publicos-pela-ficha--08102026) |
| Pesquisa de jurisprudência e download direto ConsultaPublicacao | **Pendente.** GETs/POSTs anteriores sem token devolveram formulário; nenhuma pesquisa positiva de jurisprudência Projudi | Sem oferta de pesquisa integrada ou garantia de download direto por `Id_Arquivo`; a alternativa da ficha não homologa estes endpoints |
| Revistas e informativos oficiais | **Disponível na origem com limites; integração pendente.** API: dez revistas (2016–2025) e nove informativos de 2026; PDFs conferidos: revista 2025/404 páginas, setembro/2026/140, revista 2022/396 | Acesso editorial gratuito comprovado, sem conector/card/API comercial novo. Pode referenciar o acervo oficial; não anunciar pesquisa integrada, todos os julgados ou originais processuais obtidos. [Contrato](projudi.md#editoriais-oficiais--api-publica-verificada-em-08102026) |
| PROAD administrativo | **Disponível com limites.** Serviço atual: 21 andamentos/25 metadados; rota autenticada presente | Ferramenta gratuita por número administrativo. Sem originais, descoberta, negativos, ativos ou integralidade homologados |
| SEEU GO | **Bloqueado nesta saída; homologação pendente.** Endereços atual e `seeu-consulta-pub`: 405 Human Verification/AWS WAF; gate sensível e `pronta()` false | Sem venda GO comprovada/consulta paga. Não inferir acesso exclusivamente autenticado ou ausência de processos |
| NATWEB/descarte/EXECPENWEB/SDM2/legado | **Bloqueado ou pendente por acervo.** Quatro módulos NATWEB proíbem automação; descarte sem positivo; resíduo EXECPENWEB desconhecido; SDM2/legado sem resultado homologado | Fora da oferta automatizada comprovada; não automatizar NATWEB nem transformar formulário/bloqueio em negativa |
| Certidões com custas | **Adiadas pelo usuário.** Inventário/prévias preservados, nenhuma guia paga | Não oferecer emissão automática comprovada nessas modalidades; requerimento/guia não prova certidão entregue |

- [x] Conferir catálogo/gates/rotas/coletores finais e integridade de **304 arquivos** das seis pastas anteriores; nenhum hash divergente/arquivo ausente.
- [x] Investigar gratuitamente o contrato institucional atual e PDFs editoriais oficiais, distinguindo publicação editorial, relação de atos e original processual.
- [x] Ampliar medição do provider final além de 40: smoke isolado 41–44/129, 58 CNJs adicionais; teto e checkpoints de produção preservados.
- [ ] Homologar descoberta arquivada por documento/OAB e carteira integral/fila além de 40. Buscas consentidas sem positivo arquivado nos recortes; sessão expirada não garante continuação gratuita.
- [x] Investigar documentos de duas publicações pelo caminho público da ficha: PDF com selo/HTML assinado/recibo correspondentes comprovados gratuitamente, conforme seção posterior; entrega/abrangência permanecem limitadas.
- [ ] Obter positivo da pesquisa de jurisprudência Projudi e consulta pública SEEU GO permitida; homologar eventual entrega documental. Nova despesa depende de autorização específica; custas/NATWEB mantêm as decisões anteriores.

103 testes/418 asserções unitárias existentes aprovados; respostas simuladas não homologam
buscas pendentes. Nenhum código de aplicação, UI, gate, preço, schema, fila ou cadastro de
cliente alterado nesta rodada. Orçamento anterior permanece **R$ 0,24 estimados de R$ 0,30**;
os R$ 0,06 remanescentes não foram usados. Objetivo integral continua em andamento.

- 2026-10-08 — Retomada gratuita: runtime/304 evidências anteriores auditados, SEEU atual/alternativo bloqueados, APIs/PDFs editoriais oficiais comprovados; matriz comercial consolidada, 103 testes/418 asserções aprovados, despesa nova zero. Descoberta de arquivados, carteira integral e originais Projudi continuam pendentes.

## Documentos públicos pela ficha — prova posterior de 08/10/2026

- [x] Caminho diferente de `ConsultaPublicacao`: links de movimentação da ficha pública
  devolvem JSON de arquivos e permissões; somente dois arquivos explicitamente **Públicos**,
  válidos e permitidos à sessão anônima foram abertos. Sem login/captcha/proxy/custo.
- [x] Arquivado de controle: decisão publicada em 19/01/2026 10:16:25, movimento 126,
  publicação 495415097, HTML original 14.350 bytes e PDF com selo de duas páginas.
- [x] Ativo de controle: decisão monocrática publicada em 07/09/2026 15:33:31,
  movimento 290, publicação 558916425, HTML original 87.604 bytes e PDF com selo de 11 páginas.
- [x] Recibos CMS/PKCS#7 e assinatura interna verificados localmente: conteúdo original
  assinado é **byte a byte igual** ao HTML público. Texto extraído corresponde à publicação
  após remover tags/entidades, caixa, espaços e pontuação; CNJ/data também conferidos no PDF.
- [ ] Cadeia certificadora/revogação, demais arquivos, todos os movimentos/publicações,
  documentos restritos e integração de download no produto não homologados.

`openssl cms -verify -noverify` prova integridade criptográfica do recibo/documento nesta
amostra, **não valida confiança da cadeia, revogação ou valor jurídico**. HTML comum vem
com aviso da origem de ausência do código; o botão de selo gera PDF com código/localizador.
Não equiparar esses formatos nem anunciar validação jurídica a partir do teste técnico.
Esta prova supera ausência de documentos obtidos para **estes dois atos pela ficha**;
download direto de publicações e pesquisa de jurisprudência continuam sem homologação.

[Contrato](projudi.md#documentos-publicos-pela-ficha--08102026) e
[ledger](projudi-smokes.md#2026-10-08--documentos-publicos-pela-ficha-sem-custo), evidências
privadas em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/tribunais/tjgo/tjgo-documentos-ficha-20261008/`. Nenhuma mudança de aplicação,
UI, fonte/card, gates, preços, cadastros ou fila; oferta do produto preservada. Custo novo R$ 0.

- 2026-10-08 — Duas publicações correlacionadas a documentos públicos pela ficha: HTML assinado/recibo e PDFs com selo comprovados sem custo; integridade CMS e identidade conferidas, sem validação de cadeia/revogação ou entrega comercial nova. Matriz atualizada; descoberta arquivada/carteira integral/jurisprudência/SEEU continuam pendentes.

## Rodada consentida — buscas e carteira além de 40

Usuário autorizou R$ 0,12 estimados, CPF próprio e documentos do usuário 1. Quatro tarefas
executadas, nenhuma quinta; custo anterior separado. [Ledger](projudi-smokes.md#2026-10-08--buscas-consentidas-e-paginas-41-a-44)
e evidências privadas em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/tribunais/tjgo/tjgo-consentimento-20261008/`.
CPF: zero públicos nessa consulta. CNPJ: 45 fichas em três páginas; OAB vinculada ao
controle: 49 fichas em quatro páginas; todos Ativo após corrigir confusão com status de
envio STJ/STF. Um arquivado do CNPJ foi confirmado por CNJ gratuitamente, mas não
descoberto na busca limitada. Revisão de 09/10: os quatro retornos inconclusivos eram de outro tribunal, incluídos pela seleção antiga `LIKE %809%`; os 15 controles realmente GO são 14 Ativo e um Arquivado.

Provider final em `carteira_oab=true`: 58 CNJs únicos nas páginas 41–44, uma linha restrita
excluída, zero truncadas, sem sobreposição com os 562 anteriores. União histórica 620,
**não carteira integral/snapshot único**: origem agora anuncia 129 páginas, antes 130.
Sem fila além de 40 ou mudança de checkpoint/teto/gate/preço. A validação além do recorte
do provider foi feita; homologação da descoberta arquivada e integralidade permanecem abertas.

Erro real corrigido no parser: `Status=Sucesso/Falha` do fieldset STJ/STF não substitui mais
`Status=Ativo/Arquivado` dos autos. Reparse das duas respostas reais confirmou Ativo;
125 testes/782 asserções e Pint aprovados. Sem alteração de interface.

- 2026-10-08 — Rodada consentida R$ 0,12/4 tarefas: CPF/CNPJ/OAB medidos sem descoberta arquivada comprovada; provider final 41–44/129 com 58 CNJs novos (união histórica 620), teto 40 preservado; status STJ/STF separado do processual, 125 testes/782 asserções aprovados.

<a id="decisao-da-etapa--09102026"></a>

## Decisão da etapa — 09/10/2026

**Recomendação: continuar a frente técnica de descoberta de arquivados.** Manter a oferta
comercial limitada já entregue; não encerrar a frente TJGO nem marcar as pendências como
concluídas. A revisão iniciada em 08/10 23:56 Brasília atravessou a meia-noite. Custo novo
R$ 0; nenhuma tarefa de solver, proxy de investigação, débito, alteração de fila/teto ou UI.
[Contrato](projudi.md#descoberta-arquivada--revisao-de-09102026),
[ledger](projudi-smokes.md#2026-10-09--decisao-da-etapa-sem-despesa) e provas privadas
`storage/app/arquivo-assets-20261015/historico-referencia/tecnico/tribunais/tjgo/tjgo-fechamento-etapa-20261009/` (runtime, controles, formulários,
vínculo cadastral, rotas, auditoria e hashes). **168 testes/1.006 asserções aprovados**.

Dois controles arquivados distintos foram revalidados gratuitamente pelo provider por CNJ
e pelas operações 74/77. Controle PJ: FK processo→cadastro da conta 1 e documento cadastral
conferidos; nome da parte na origem coincide após remover acentos/pontuação/espaços e
normalizar caixa. XML/ficha não expõem o CNPJ: vínculo cadastral e nominal comprovados,
sem confirmação documental independente na origem. Controle OAB: operação 77 confirma
número+complemento; não publica UF explicitamente, nem prova identidade civil. Essas
ressalvas acompanham os controles e não transformam leitura por CNJ em descoberta.
CPF próprio continua sem controle arquivado positivo vinculado; sua busca vazia não homologa descoberta PF nem ausência histórica.
Seleção atual por segmento CNJ: 30 autos TJGO na conta 1, 15 vínculos PJ e nenhum PF; cinco resultados históricos TJGO de dois CNPJs consentidos, nenhum CPF. Provas em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/tribunais/tjgo/tjgo-controles-atual-20261009/`; sem novas consultas externas.

| Classificação | Evidência e custo | O que podemos vender / limite |
|---|---|---|
| Entregue e comprovado | Projudi por número/CPF/CNPJ/nome/OAB: positivos históricos; dois arquivados por CNJ revalidados a R$ 0; catálogo runtime R$ 3,90 base | Consulta digital pública no recorte retornado; leitura arquivada por CNJ. Nome exige revisão; busca arquivada por parte/OAB não homologada |
| Entregue e comprovado | Seis negativas: PDFs/originais no ledger de certidões, catálogo runtime R$ 4,90 base | PF cível/criminal 1º/2º, PJ cível/criminal 2º conforme PDF; positiva, PJ 1º e demais espécies fora desse escopo |
| Disponível com limites no produto | Carteira: fila 40/130/562; provider isolado 41–44/129, união histórica 620 | Carteira parcial com teto/checkpoint 40 preservados; sem snapshot integral nem fila homologada além do teto |
| Disponível com limites no produto | Publicações, juiz/relator e PROAD: provas reais nos ledgers; rotas revalidadas | Complementos de escopo próprio; publicações/PROAD sem cobrança adicional. PROAD entrega metadados por número, sem originais/descoberta/integralidade |
| Disponível com limites somente na origem | Dois atos: HTML assinado, recibo CMS e PDF com selo obtidos a R$ 0; editoriais API/PDF comprovados | Download ainda não entregue; sem venda documental nova. CMS sem validação de cadeia/revogação; editorial não substitui jurisprudência processual |
| Pendente | Descoberta arquivada: CNPJ 3/1.955 e OAB 4/9 não encontraram controles; CPF sem positivo; orçamento novo R$ 0,12 já consumido | Não vender descoberta histórica completa nem interpretar recortes ausentes como negativa. Sem sessão preservada agora; nova busca exige autorização específica |
| Pendente | Carteira integral, pesquisa de jurisprudência, download/abrangência documental, PROAD integral, descarte positivo e resíduo EXECPENWEB | Não incluídos na oferta comprovada; registrar limites não encerra homologação |
| Bloqueado / adiado | SEEU GO em WAF nas provas anteriores e `pronta=false` agora; NATWEB proíbe automação; certidões com custas adiadas | Sem oferta GO desses caminhos; não automatizar NATWEB nem emitir/pagar guia |

Preços acima são fotografia do catálogo sem usuário, sujeitos a plano/franquia/acordo;
não são alteração comercial. Despesa estimada deste recorte de carteira/retomada: R$ 0,24 anteriores +
R$ 0,12 na rodada consentida, sem liquidação/tráfego residencial medidos; R$ 0,06 anteriores
não autorizados para outras frentes. Esta revisão acrescentou R$ 0.

- [x] Revalidar controles, vínculo cadastral/OAB, filtros, limites e oferta sem custo novo.
- [ ] Homologar descoberta arquivada por documento/OAB com controle positivo recuperado pela busca.
- [ ] Selecionar controle arquivado PF com vínculo documental comprovado; não usar CPF vazio como prova.
- [ ] Homologar carteira integral/SEEU/jurisprudência/download conforme pendências anteriores.

**Próximo teste concreto, ainda não autorizado:** uma tarefa de captcha, até R$ 0,03
estimados de solver, para OAB do controle em páginas 1–9 (todas as nove anunciadas na última
rodada), status dos autos vazio e vínculo Ativo ou Inativo, sem retry pago. Falha de sessão
interrompe; não amplia teto/checkpoints de produção. Tráfego residencial não foi cotado;
mudança de total ou ausência após o recorte não vira negativa histórica. Script privado preparado, sintaxe e modo sem rede conferidos; bloqueia nova busca pelo proxy nas páginas seguintes. CNPJ com 1.955
páginas requer estratégia/controle mais seletivo; não propor varredura irrestrita.

- 2026-10-09 — Decisão da etapa: continuar descoberta arquivada, preservar oferta limitada; dois controles por CNJ/vínculos revalidados, filtros/500 examinados, nenhuma sessão preservada, 168 testes/1.006 asserções; custo novo R$ 0 e homologações pendentes mantidas abertas.

- 2026-10-09 — Seleção de controles corrigida por competência CNJ: 30 autos GO atuais/15 vínculos PJ/zero PF; quatro supostos inconclusivos anteriores eram de outro tribunal. Teste OAB até nove páginas preparado e validado sem rede, aguardando autorização; custo novo R$ 0.

<a id="retomada-autorizada--10102026"></a>

## Retomada autorizada — 10/10/2026

Custos aprovados. Descoberta arquivada agora comprovada com filtro explícito: OAB14 páginas numa sessão/151 públicos únicos, 133 Arquivado/18 outros estados, 53 restritos, controle conhecido recuperado; CNPJ15 Arquivado na primeira de5.418 páginas, controle selecionado e recuperado pelo provider. Parser corrigido para anotação `(ARQUIVADO)`. Critério no provider/fonte e cache separados; fila padrão/UI/API não agregam esse recorte automaticamente. 122 testes/628 asserções e Pint.

| Frente | Estado e escopo |
|---|---|
| Consulta Projudi por CNJ/documento/OAB, seis negativas, publicações e PROAD | Entregues com limites dos contratos; PROAD só metadados |
| Documentos públicos na ficha | PDF/HTML/CMS entregues no recorte real medido, sem custo adicional; detalhes abaixo |
| Descoberta arquivada OAB/CNPJ | Comprovada com controles recuperados por busca explícita; carteira automática/UI/API ainda sem agregação |
| CPF arquivado e carteira integral | Pendentes; não usar vazios ou recortes como negativa histórica |
| Jurisprudência Projudi | ICMS, página2 e PDF/16 páginas positivos; integração ao produto/abrangência pendentes |
| SEEU | WAF/405 sem positivo GO; bloqueado nesse egresso |
| Certidões com custas | Custos aprovados; pagamento, protocolo/entrega real e validação ainda pendentes |
| NATWEB | Não automatizar, conforme proibição institucional |

CPF cadastrado consentido, com filtro explícito, retornou vazio; nenhum controle positivo PF e nenhuma negativa histórica homologados. Total medido até esta rodada: dez tarefas/R$ 0,30 estimados de solver em 10/10; liquidação/tráfego residencial não medidos. Provas privadas `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/tribunais/tjgo/tjgo-fechamento-20261010/`; detalhes no contrato/ledger. Recomendação: **continuar a frente técnica**, com oferta limitada ao que já está entregue; não encerrar as pendências só por documentar limites.

- 2026-10-10 — Descoberta arquivada por OAB/CNPJ comprovada, critério explícito no provider/fonte e parser corrigido; controle OAB recuperado na página2, CNPJ na primeira; 122 testes/628 asserções, cinco tarefas/R$ 0,15 adicionais estimados.

<a id="documentos-publicos-entregues-na-ficha--10102026"></a>

## Documentos públicos entregues na ficha — 10/10/2026

- [x] Seleção sob demanda de movimentação/arquivos públicos, download de PDF com selo, original HTML e recibo CMS; propriedade da conta e acesso da origem revalidados a cada pedido.
- [x] Serviço real confirmou os três formatos em controles ativo/arquivado; controller entregou PDF HTTP200/10.537 bytes em processo da conta 1, saldo e registro preservados, custo R$ 0.
- [x] 31 testes/94 asserções e Pint; rotas registradas/cacheadas. Revisão visual das parciais reais com CSS do produto em desktop/celular, claro/escuro, alternância, foco/hover/loading/erro; dados sintéticos interceptados, sem homologação visual da página autenticada inteira.

`DocumentosPublicosTjgo`, `TjgoDocumentosController` e `TjgoDocumentoController` usam somente links da ficha/lista pública; sem solver, proxy pago, enumeração ou abertura automática. HTML/CMS baixados como anexos, nunca inseridos na tela. Redirecionamento HTML limitado ao armazenamento institucional medido. Acesso indisponível é inconclusivo; documentos privados, todos os arquivos/atos e cadeia/revogação não estão homologados. Provas privadas: `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/tribunais/tjgo/tjgo-documentos-entrega-20261010/`.

Esta entrega resolve a integração dos formatos públicos medidos. Descoberta arquivada PF, agregação automática dos recortes, carteira integral, integração de jurisprudência, SEEU e certidões com custas continuam abertos; custos já autorizados. Recomendação: continuar a frente técnica e manter venda limitada ao escopo comprovado.

- 2026-10-10 — Documentos públicos integrados à ficha, três formatos reais e PDF pelo controller sem débito; 31 testes/94 asserções, Pint e revisão visual em quatro combinações; custo novo R$ 0.

## Teste restrito ao admin — 11/10/2026

- [x] Histórico (retirado em 19/10/2026): `/app/admin/tjgo` foi disponibilizado em Admin → Fontes → Teste TJGO. OAB com complemento ou CPF/CNPJ válido, recorte padrão/arquivado e página1–40. POST autenticado `/app/admin/tjgo/consultar` retorna JSON sob EnsureAdmin/CSRF/throttle6 por minuto; sem importação automática ou débito de cliente. Captcha/tráfego do provedor podem custar, estimativa mostrada antes e após consulta.
- [x] 49 testes/225 asserções (admin/provider), Pint, rotas cacheadas; formulário real/CSS revisados nos dois temas em desktop/celular, sucesso/vazio/erro/foco/hover/loading, sem overflow/erro JS. Layout/subnav completos fora do ensaio visual; respostas sintéticas.

Roteiro: informar OAB UF+número+complemento, Arquivados/página1, Consultar página; repetir página2 e conferir situação/CNJ de controle. Trocar para busca padrão e voltar à página1 para comparar. CPF/CNPJ funciona no mesmo formulário. Resultado vazio não prova ausência histórica; consulta não altera carteira nem libera API comercial. Jurisprudência fora desta etapa por decisão do usuário.

SEEU público revalidado: 405/2.087 bytes com Human Verification/AWS WAF, captcha oficial; sem prova de acesso irreversivelmente bloqueado. Há solver AWS WAF compartilhado, mas não homologado para SEEU; revenda existente também depende de contrato/positivo e gates próprios. Não alterar gate sensível apenas para contornar essa pendência.

Certidões: seis negativas gratuitas entregues. PJ1 em `pjd.tjgo.jus.br` voltou200/formulário atual com reCAPTCHA; mesmo caminho no Projudi voltou404. FAQ orienta custas/atendimento; há divergência oficial. Não afirmar todas as gratuitas cobertas ou que PJ1 é necessariamente paga sem medir emissão/validação nesse outro host. Provas privadas `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/tribunais/tjgo/tjgo-admin-20261011/`.

- 2026-10-11 — Teste de arquivados restrito ao admin/JSON disponível, interface revisada e49 testes/225 asserções; SEEU WAF revalidado e formulário PJ1 em host oficial identificado, sem emissão certidão/ativação SEEU; jurisprudência fora da etapa.

Smoke admin final:15 públicos/15 Arquivado via controller HTTP200, custo estimadoR$0,03, acervo preservado; comparação global do saldo divergiu durante execução e está preservada no ledger, sem atribuição de causa. Ausência de débito pelo endpoint validada por código/teste isolado.

- [x] 2026-10-12 — Teste relatado pelo usuário na tela admin: Arquivados página1 com12 públicos (um status qualificado e um processo de2º grau); página2 com14 públicos/um restrito/zero truncadas,11 páginas anunciadas; padrão página1 com8 Ativo/um restrito/zero truncadas euma página. Confirma os fluxos nesse recorte, sem conferir origem novamente, vínculo à OAB do próprio usuário, carteira integral ou CPF positivo. Campo OAB relatado usou o exemplo de formato do formulário; não presumir titularidade.

- [x] 2026-10-13 — Admin `/app/admin/tjgo`: “Consultar todas as páginas” percorre1..última anunciada até40, acumula CNJs únicos e mostra progresso/custo. Parar aguarda página atual; Continuar retoma próxima na mesma tela; falhas preservam recebidos e total alterado exige reiniciar. Não importa carteira ou libera API comercial.7 testes/29 asserções; oito verificações funcionais no navegador, claro/escuro desktop/celular. Provas `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/tribunais/tjgo/tjgo-admin-todas-20261013/`; custo de homologaçãoR$0, dados sintéticos.


## Continuação da carteira além de 40 — 13/10/2026

- [x] Removida a interrupção fixa de40 páginas somente do coletor TJGO, nos modos padrão e agregado; quatro páginas por job, checkpoint transacional e retomada de checkpoints antigos preservados. Outros tribunais e limites da API/admin permanecem nos contratos próprios.
- [x] 21 testes/136 asserções: percurso1–41, retomada de checkpoint limitado até45 páginas acumuladas, deduplicação, falhas e mudança de total. Validação de total estável acrescentada também ao modo padrão.
- [x] Texto OAB revisado visualmente em1440×1000/390×844, claro/escuro e alternância; Inter/sem overflow. View real renderizada, sem navegação autenticada completa; scripts externos excluídos do ensaio.
- [ ] Homologar continuação pela fila/origem real e importação permanente em produção. Testes simulados não provam carteira integral.

Usuário não informou inscrição própria ao ser consultado; não associar inscrição pública de controle à sua identidade. Validar controles separadamente, sem cadastrá-los como sua OAB. Custos novos desta rodadaR$0. Provas: `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/tribunais/tjgo/tjgo-continuacao-20261013/`. API autenticada, CPF arquivado positivo, SEEU/PDPJ e certidões restantes continuam pendentes.

Log13/10/2026: continuação além de40 implementada/testada e texto revisado nos quatro cenários; homologação real ainda aberta.


Log13/10/2026: API autenticada homologada no recorte real do protocolo928, com replay e cobrança única. SEEU AJAX recusou acesso aos movimentos. Carteira ao vivo acima de40, CPF arquivado positivo e guia/emissão/PDF restantes continuam pendentes. Revisão automática indisponível por limite de uso interrompeu aplicação do teste novo e execuções dependentes de aprovação; não é conclusão da integração.

- 2026-10-13 — Retomada: API três testes/29 asserções e revisão visual quatro cenários aprovados; pagamento assistido preserva boleto sem Pix (nove testes/21 asserções). Emissão de guias/entrega restantes e movimentos SEEU permanecem pendentes.


## Homologação real de carteira e SEEU — 14/10/2026

- [x] Carteira pública completa do controle histórico GO72924A pela fila `database`: 14/14 páginas arquivadas e 9/9 padrão, 252 CNJs únicos, 78 linhas restritas excluídas, zero fichas truncadas/falhas. Checkpoint e `carteira_buscada_em` concluídos apenas após os dois recortes. Banco exclusivo `oficialdata_tjgo_homologacao_20261014`; nenhuma OAB atribuída ao usuário em produção.
- [x] Controle público GO47081A: fila percorreu 1–52 do recorte arquivado (1.516 anunciadas), 723 vínculos/57 linhas restritas; parada de operador somente no ensaio, sem teto no produto. Novo processo retomou 53–56, chegou a 783 vínculos/checkpoint 57, sem repetir páginas ou concluir indevidamente. Este recorte grande permanece **incompleto**, separado da carteira completa acima.
- [x] SEEU público: provider/parser/fonte finais por CNJ entregam fichas GO e AJAX imediato na mesma sessão. Controles conhecidos de Bela Vista de Goiás/Itumbiara: 107/270 eventos recebidos, 106/266 válidos persistidos e mantidos no replay, sem notificações; cinco invalidados conservados no cru/comprovante. Dados/partes/sigilo/juízo/distribuição preservados; identidade de eventos evita perda de repetições no mesmo dia. Sem nova chave/card TJGO nem cobertura geral 8.09.
- [ ] PDPJ/Jus.br autenticado: Chrome humano existente chegou ao formulário SSO completo; nenhuma credencial inserida. Falta sessão autorizada/ação humana de login.
- [ ] CPF arquivado positivo: CPF informado posteriormente pelo usuário recuperou um processo público **Ativo**, com recorte arquivado vazio. Não serve como controle arquivado; ausência histórica não inferida. Corrigida ficha única por documento, conforme [contrato](projudi.md#ficha-única-por-documento--14102026).
- [ ] PJ1/positivas/demais espécies: custos aprovados; falta alvo/requerente/finalidade e competência corretos, dados próprios de narrativa/execução/prática forense e atendimento quando aplicável. Pagamento existente é assistido: falta ação bancária real, comprovante/compensação e PDF/original por modalidade.

SEEU próprio mantém seleção operacional `CONSULTAS_CNJ_SEEU_PROVIDER=seeu_publico`, gate `SEEU_PUBLICO_HABILITADO` default false e os gates públicos/sensíveis anteriores. Homologação técnica não altera sozinha a liberação comercial. Revenda continua no default por documento; próprio cobre somente CNJ, sem negativa quando ausente/bloqueado. PDPJ é percurso adicional autenticado, independente do AJAX público já medido.

Provas privadas: `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/tribunais/tjgo/tjgo-fechamento-20261014/`. Carteira: quatro Turnstile, R$0,12 estimados; SEEU: tarefas AWS WAF usadas, incluindo uma falha sem solução; quantidade/custo individual não registrados em todos os manifests do provider. Não inferir fatura individual. Tráfego não individualizado, sem débito de cliente/guia paga. Testes e hashes registrados no ledger. Interface não alterada nesta rodada.

- 2026-10-14 — Carteira completa e travessia/retomada além de40 homologadas pela fila em banco exclusivo; SEEU próprio ficha/atos/persistência/replay reais entregues, corrigida colisão de eventos; PDPJ, CPF positivo e certidões assistidas dependem dos dados/ações específicos solicitados.
- 2026-10-14 — CPF informado pelo usuário confirmou ficha única pública Ativo; corrigido provider que antes recusava ficha direta na busca documental. 83 testes/407 asserções e Pint aprovados; controle PF arquivado continua pendente, sem importação ou débito de cliente.
- 2026-10-14 — Prioridade comercial definida pelo usuário: clientes já acessam Projudi/acompanhamento e seis negativas. Catálogo não admin, roteamento1º/2º, scheduler e varredura/releitura reais confirmados; 79 testes/422 asserções. `queue:restart` emitido; ampliações preservadas sem bloquear a oferta comprovada.
- 2026-10-14 — Auditoria do objetivo amplo:127 provas originais íntegras; CPF de controle Ativo e12 modelos assistidos sem alvo/requerente preenchidos. Dados e ações restantes solicitados conjuntamente. Nova sondagem PDPJ conectou ao Chrome, mas navegação expirou; resultado inconclusivo, sem credenciais/contato/custos novos ou mudança da oferta disponível.
- 2026-10-14 — Retomada focada PJ1: seis GETs200 de guia/formulários/JS/boleto, sem emissão; alvo/comarca/área solicitados. Gov.br autorizado pelo usuário, mas SSO no Chrome de homologação expirado; entrada renovada deixou etapa humana Gov.br aberta, sem sessão autenticada confirmada.
- 2026-10-14 — Teste SANEAGO cívelPJ1 autorizado: origem exigiu guia; DUAJ10719123-7/50/R$77,53 emitida e conferida. Boleto exige pagador; envio do cadastro real da empresa própria recusado pelo auto-review antes da execução, confirmação específica solicitada. Sem pagamento/compensação/atendimento/PDF de certidão; PJ1 ainda não liberada.

- 2026-10-15 — Autorizados catálogo e pedidos assistidos com orçamento/aceite prévio: treze modalidades, cobrança única, fila, recibo privado/ledger e entrega humana; seis negativas/processos preservados, sem emissão ou pagamento real nesta entrega.
