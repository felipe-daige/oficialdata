---
status: em-andamento
atualizado: 2026-12-22
owner: OficialData
tags: [judicial, tribunal, tjsp]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJSP — memória de cobertura

## Certidões do eproc e agente HTTP em 21/12/2026

- [x] `certidoes.tjsp.jus.br` também encerra a conexão quando recebe o agente de Chrome ou
  Firefox (`cURL 52`, `net::ERR_EMPTY_RESPONSE`). A regra do eproc de 1º grau, medida em 01/12,
  alcança a entrada `/identificarSolicitante` e a conferência `/certidao/download`.
- [x] Na etapa 2, `EprocCertidoesProvider` usa `EsajProvider::AGENTE_EPROC` (`GuzzleHttp/7`) no
  formulário e no download do TJSP. O TJMS conserva Chrome 153. A conferência é pública e
  independe da sessão usada para protocolar.
- [x] Na aba do vigia, só os pedidos HTTPS para o host exato do TJSP recebem esse agente,
  inclusive no retorno do gov.br. Os cabeçalhos `sec-ch-ua*` permanecem intactos.
  [Prova até a tela de login](smokes.md#2026-12-21--entrada-das-certidões-eproc-r-0)
  e [operação do vigia](../../verticais/advocacia/certidoes-govbr-eproc.md#6-estado-para-quem-pega).
- [ ] Após a publicação autorizada, acompanhar a recuperação da sessão e a próxima entrega
  normal. A prova pública terminou antes da autenticação.

## Busca pública por CPF/CNPJ no eproc: existe e foi provada em 01/12/2026

- [x] A consulta avançada pública (`tjsp@consulta_publica_eproc/consultar`) busca por número, nome, CPF/CNPJ e
  OAB, sem login, no 1º grau (órgãos SP, EF e CR numa consulta), na base EF e no 2º grau. Corrige as afirmações
  desta ficha, de 02/10 a 20/10, de que só a base SP logada (Jus Postulandi) descobre por documento.
- [x] Prova por CNPJ: [ledger](smokes.md#2026-12-01-consulta-avançada-pública-do-eproc-por-cnpj-sem-login-r-003-autorizado).
- [x] CPF provado em laço fechado (4 de 4), ficha pelo link assinado lida pelo `FichaParser` sem captcha novo.
- [x] Teto de 1.000 por órgão, sem paginação nem total declarado (INSS: 995 SP e 1.000 EF contra 2.061 e 8.538 no
  índice): a resposta precisa marcar a relação como limitada.
- [ ] Ente com muitos estabelecimentos vem incompleto (USP: 22 dos 46 do índice); causa não achada.
- [x] Uma fonte e uma API POR GRAU (Felipe, 01/12/2026: "separar sempre em primeiro e segundo grau"), cada uma
  cobrada como uma consulta: `tjsp_eproc_primeiro_grau` / `processos-tjsp-eproc-primeiro-grau` (órgãos SP, com as
  turmas recursais, EF e CR) e `tjsp_eproc_segundo_grau` / `processos-tjsp-eproc-segundo-grau`. Provider `tjsp_eproc`
  (`TjspEprocPublicoProvider`), só documento, nunca disputa número com o e-SAJ. Um Turnstile por grau (R$ 0,01):
  medido, o token que valeu no 1º grau foi recusado no 2º. Duas tentativas por grau; falha sem processo é `retry`.
- [x] Aberta na consulta avulsa (card por grau, escada de preço do TJPR eproc, cota ordinária), na busca nacional
  (`varredura_judicial.fontes`, PF e PJ) e na API (faixa própria). Gate `TJSP_EPROC_PUBLICO_HABILITADO` (padrão
  ligado) desliga sem deploy.
- [x] 02/12/2026: o índice da lista de distribuição também é vendido por grau (`tjsp_eproc_distribuicao_primeiro_grau`/`_segundo_grau`); a combinada saiu da liberação e a vigilância de cada grau lê o índice do grau dela ([índice](../../produtos/monitoramento-processos/eproc-distribuicao-tjsp.md)).
- [x] `TjspEprocProcessosFonte` e `EspecificacaoProcessosTjspEproc` (os dois graus juntos) apagadas em 02/12/2026,
  depois do deploy que as tirou do registro e reiniciou os workers.
- [x] Prova em produção depois do deploy (01/12/2026): tela e API, com e sem processo ([ledger](smokes.md)).
- [x] Teto: `limite_corte` 990 → 800, porque a parte grande volta com 822 a 995 (Banco do Brasil, Itaú, Nubank, INSS).

## eproc do 1º grau corta agente de navegador, corrigido em 01/12/2026

- [x] Sintoma: a lista de distribuição do 1º grau e da base EF falha desde 25/11 (`cURL 52: Empty
  reply`); na porta por CNJ a mesma falha vira `retry` silencioso (último sucesso com captcha em
  30/11 04:01, horário de São Paulo).
- [x] Causa isolada por GET público, R$ 0: `eproc-consulta.tjsp.jus.br` completa o TLS e fecha a
  conexão quando o User-Agent é de Chrome ou Firefox; responde 200 a `curl` e `GuzzleHttp/7`, direto
  e pela residencial de produção. `eproc2g-consulta`, `eproc1g` e `esaj` aceitaram Guzzle e Chrome.
- [x] Correção: `EsajProvider::AGENTE_EPROC` (o agente do próprio cliente HTTP) nas portas do eproc e
  no `ColetorDistribuicaoEproc`. O e-SAJ mantém o agente dele.
- [x] Prova paga autorizada (R$ 0,01): `4001147-48.2025.8.26.0347` `sucesso` em 14,8 s.
- [ ] A regra é do tribunal e pode mudar: se voltar `cURL 52`, medir o agente antes de mexer em proxy.

## 2º grau por número: inexistente saía `retry`, corrigido em 24/11/2026

- [x] Sintoma: número inexistente no 2º grau devolvia `retry` com captcha pago, 30 de 30 entre
  21/10 e 23/11 (quase tudo do monitoramento, que pergunta ao 2º grau pelo número do 1º).
- [x] Causa: o host `eproc2g-consulta` escreve a ausência no mesmo `txaInfraValidacao` das recusas:
  "Processo não localizado na base pública. Utilize a pesquisa avançada caso tenha chave/senha de
  acesso." O provider lia qualquer texto dali como recusa. O host do 1º grau não faz isso: devolve
  a página de "não existem informações" do e-SAJ.
- [x] Correção: `FichaParser::naoLocalizado()` (frase ancorada; texto desconhecido segue recusa) e
  `nao_encontrado` em `EsajProvider::porNumeroNoEproc()`. "Base pública" não exclui processo em
  segredo, então a ressalva vai na mensagem da tela e da API (`ressalva_vazio`). Testes em
  `EsajCoberturaTjspTest`, com o HTML real.
- [x] Prova em produção: `9999990-09.2025.8.26.0000` `nao_encontrado`, `4014334-97.2025.8.26.0000`
  `sucesso`. API `processos-tjsp-segundo-grau` aberta, com CPF/CNPJ e número (a spec dizia que o
  acervo não indexa por documento; INSS devolve 503).
- [ ] O monitoramento segue pagando R$ 0,01 de captcha a cada pergunta ao 2º grau que não existe.
- [x] Porta fechada (proxy, captcha ou página ilegível): respondia "não localizado" só pelo e-SAJ,
  sem ter perguntado ao eproc, nos dois graus. Agora é `retry`, sem cobrar; o "não localizado" do
  e-SAJ só vale onde não há porta (`portaDoEproc()`). Testes em `EsajCoberturaTjspTest`.

## 1º grau saía INDETERMINADO para todo vazio, corrigido em 23/11/2026

- [x] Sintoma: desde 11/11, todo CPF/CNPJ sem processo no `tjsp_esaj_primeiro_grau` saía
  INDETERMINADO (12 resultados na tela entre 11 e 22/11), com o acervo `cposgcr` em `retry`.
- [x] Causa: `colegio_recursal` mora no portal `tjsp` e `EsajProvider::portalDe()` o passava aos
  dois graus. No 1º grau o Colégio era consultado com os campos `dadosConsulta.*`; o `cposgcr` só
  aceita os do 2º grau e devolvia o formulário (reproduzido por curl: campos do 1º grau, nada;
  campos do 2º, 4 processos do INSS). Antes de 17/10 a falha era descartada em silêncio; a mescla
  por acervo (`687d9502`) passou a marcar a relação como parcial.
- [x] Correção: Colégio Recursal só no 2º grau (`portalDe()`), que é o que a config e o docblock já
  diziam. Enumeração não muda (`cposgcr` já ia pelo slug do 2º grau). Teste
  `EsajColegioRecursalTest` ("a busca do 1º grau não consulta o Colégio Recursal"). Workers
  reiniciados com PID novo; `consulta:conferir-tribunal` no CNPJ da casa voltou `nao_encontrado`
  nos dois graus, R$ 0.

## Publicação do preset CPF — 02/11/2026

Os dois graus e-SAJ passaram a integrar o preset CPF autorizado em02/11/2026, por provas documentais já revisadas. Isso não inclui índice nominal/eproc, Jus Postulandi autenticado ou certidões. Os limites por grau e as migrações continuam declarados.

Referências: [contrato e-SAJ](../../produtos/monitoramento-processos/esaj-direto.md) e [provas](smokes.md). Orçamento antes da cobrança e certidões independentes mantidos. Sem nova consulta de pessoa, emissão ou gasto nesta publicação.

## Certidões PF no dossiê — revisão local de 02/11/2026

Dados: `CPF`, `nome`, `demais campos conforme modelo e caminho efetivo`.

Dezessete chaves, incluindo caminhos alternativos, não dezessete acervos. SAJ e eproc são complementares. SAJ inventário é PF-only; direta cível/falência/inventário usa RG ou CIN suportada e não envia nascimento que o modelo não declara. Criminal/execução acrescentam gênero, mãe/pai/nascimento conforme contrato. Eproc exige UF/município, e dados desconhecidos usam declarações próprias. Criminal 2º DEPRO é assistido por e-mail, com finalidade/assinatura e prazo histórico de cinco dias úteis; seleção não envia requerimento.

Prova revisada: SAJ cível/criminal PF têm PDFs negativos próprios de 12/09/2026. Outras três modalidades compartilharam forma contratual, o que não prova PDF PF individual. Protocolo eproc PF final não localizado na prova de CNPJ/lote801; conferência de pedido antigo não prova emissão autenticada. DEPRO requer entrega assistida específica.

Referências: [SAJ por modelo](../../verticais/advocacia/certidoes-distribuicao-tjsp.md), [eproc e gates](../../verticais/advocacia/certidoes-govbr-eproc.md), classes e [ledger](smokes.md). Inspeção local de parâmetros/chaves, com alvos sintéticos e HTTP bloqueado; não mede saúde externa nem libera PF no preset. Nenhuma emissão ou gasto novo.

## Revisão processual PF para o kit — 01/11/2026

e-SAJ 1º grau: positivos CPF documentados em 01/09/2026, incluindo resposta direta de ficha única; e-SAJ 2º: positivo CPF reconferido em 08/09 e censo de 11/09. Código, fixtures e testes `EsajCoberturaTjspTest`/`EsajConferenciaTjspSegundoGrauTest` conferidos. Os dois são provas PF preparadas na matriz, mas `pessoas_lancamento=['PJ']` continua impedindo seleção PF. Revenda não soma acervo; índice eproc é nominal. Prova visual autenticada Jus Postulandi de 19/10 não homologa o conector automático ou outros graus.

Referências: [e-SAJ direto](../../produtos/monitoramento-processos/esaj-direto.md#busca-por-cpfcnpj--o-que-a-origem-indexa) e [conferência por grau](../../verticais/advocacia/conferencia-tribunais.md). Sem nova consulta, emissão, gasto, credencial ou ativação PF.

## Certidões SAJ no dossiê PJ — revisão 01/11/2026

**Demais famílias PJ:** eproc cível 1º/2º e criminal 1º têm pedido/obtenção e acervos
próprios; `EprocCertidaoDiretaFonteBase` mantém gates distintos para protocolo e conferência,
checagem por raiz CNPJ e instância esperada. Conferir pronta de etapa 2 não prova emissão
autenticada de etapa 1. Criminal de 2º grau é requerimento assistido por e-mail ao DEPRO,
prazo histórico de cinco dias úteis, assinatura/finalidade e correlação de entrega próprias.
Não é disparo de portal nem consulta instantânea. O kit não envia requerimentos ao selecionar.
Contratos nas classes específicas e referências SAJ/eproc; revisão no ledger.

Falência, cível, criminal e execução penal SAJ são modelos distintos da família
`SajDistribuicaoDiretaFonteBase`, provider `saj_certidoes`, com protocolo e conferência
separados. Acervo eproc exige certidões próprias, não é implícito no SAJ; inventário TJSP é
PF e fica para depois. Contrato/modelos e provas no
[documento específico](../../verticais/advocacia/certidoes-distribuicao-tjsp.md), revisão no
[ledger](smokes.md). Não duplicar preço da chave comercial com seu caminho próprio.
Identidade, modelo e entrega devem ser conferidos; negativa de um acervo não encerra buscas.

## Recorte do kit CNPJ — 01/11/2026

e-SAJ `tjsp_esaj_primeiro_grau` e `tjsp_esaj_segundo_grau` têm positivos históricos por CNPJ,
referenciados no [ledger](smokes.md). Contrato: provider `esaj`, slugs
`esaj/tjsp/primeiro-grau` e `esaj/tjsp/segundo-grau`, relação/ficha pelo envelope comum
`data[0].processos[]`, consulta por `DOCPARTE`, paginação e teto específicos do portal/grau.
Os testes de censo/conferência protegem participação, situação e preservação de zeros.

Entram como candidatos do kit desabilitado; catálogo da conta, gates e preço continuam
obrigatórios. O recorte é somente e-SAJ: não promove o índice nominal de distribuição eproc
nem a prova visual autenticada a descoberta automática integrada. Migrações podem produzir
lacunas e sobreposição de números. Revisão documental sem consulta externa; CPF adiado.

## Retomada Jus Postulandi — componentes desacoplados, 20/10

Implementados mantenedor, batimento/ledger, adaptador para lease central e orquestração
CPF/CNPJ desativada por padrão;13 testes isolados aprovados. Seletores autenticados e
integração comercial ainda não entregues. Chrome93 preservado, MTE VIVA; abaSP exibiu
tela oficial de login na inspeção atual. [Etapas e dependências](../../plataforma/rpa/sessao-eproc-tjsp-jus.md#retomada--implementação-e-dependências-verificadas).
Log20/10 — Sem implantação produtiva, consultas por alvo ou gasto. Após login humano,
inspeção visual confirmou Painel Jus Postulandi na baseSP e menu Consultar Processos;
consulta documental pelo provider ainda pendente. Em seguida, teste visual realUSP
retornou25 registros com baixados e página3 acessível; extração automática das linhas
e integraçãoLaravel não realizadas. [Ledger](smokes.md).

## Consulta pública por número em todas as instâncias — 20/10/2026

Usuário autorizou captcha e proxy (“o que importa é dar certo”). Executor existente
(`EsajProvider::porNumeroNoEproc`, CapSolver Turnstile + residencial), 12 consultas, ~R$0,12 de
captcha mais banda residencial. **Em produção desde 20/10.**

| Instância | Controles | Resultado |
|---|---|---|
| `SP` 1º grau | migrado `0035894-28.2023.8.26.0100` (2×) | ficha, partes, 10 eventos, ~9s |
| `SP` Fazenda Pública | RPV `4043909-65.2026.8.26.0114` (3ª Vara Faz. Campinas) | ficha, baixado, 13s |
| `TUR` turmas recursais | `4000935-07.2025.8.26.0483`, `4019044-26.2026.8.26.0001` | 7ª Turma Recursal Cível, 10 eventos |
| `SP` com número de turma | `4000935-07.2025.8.26.0483` | **também acha**: turmas já cobertas pela config do 1º grau |
| `TJSP` 2º grau, host do 1º grau | `4011380-78.2025.8.26.0000` | “não localizado” (gasta captcha) |
| `TJSP` 2º grau, host `eproc2g-consulta` | `4011380-78…`, `4014334-97…` | agravos, câmara, partes, 10 eventos; teor do acórdão (9.584 caracteres) |

- [x] Causa do 2º grau: o formulário público declara em `data-url` o host de cada instância;
  `TJSP` mora em `eproc2g-consulta.tjsp.jus.br/eproc/`. Config ganhou `urls.segundo-grau` e
  `instancias.segundo-grau => TJSP`; `porNumeroNoEproc` usa o host da instância. Teste
  `EsajCoberturaTjspTest` (“consulta o 2º grau do eproc no host próprio dele”).
- [x] Ponta a ponta pelo caminho real (e-SAJ `cposg` vazio → eproc 2G): 15,7s, R$0,01, com teor.
  Processo do 2º grau do e-SAJ continua saindo pelo e-SAJ, R$0, sem captcha.
- [ ] Execução fiscal nativa do eproc: nenhum número encontrado no DJEN de outubro (expansão
  Fazenda/Jefaz começou 19/10). Testar quando aparecer. Sigilo continua sem controle.
- [x] Índice de distribuições não via a base EF (3 processos de Vara da Fazenda, nenhum Jefaz).
  **Resolvido em 20/10:** a EF publica lista própria em `consulta_1gef`; o coletor passou a lê-la
  (`base = 'EF'`), com retroativo desde 01/07. Radar e vigilância nominal enxergam Fazenda/Jefaz.
  [Detalhe](../../produtos/monitoramento-processos/eproc-distribuicao-tjsp.md#base-ef--fazenda-pública-e-execução-fiscal-20102026).

Isso cobre **acompanhar** processo cujo número já é conhecido, em qualquer instância. Não
resolve **descobrir** processo novo por CPF/CNPJ no 2º grau/EF (só a base SP faz, logada).

Log20/10/2026 — Consulta pública por CNJ provada em 1º grau, Fazenda, turmas e 2º grau; 2º grau
ligado em produção com host próprio. Base EF entrou no índice/radar. Execução fiscal eproc e sigilo pendentes.

## Consultas autenticadas Jus Postulandi — 19/10/2026

**Teste real autorizado pelo usuário na sessão já aberta:** baseSP/1ºgrau, Jus Postulandi,
via formulário oficial. Pesquisa documental funciona neste recorte:

- [x] CNPJ da própria empresa e CPF do titular aceitos; ambos retornaram “Nenhum processo
  (em movimento) encontrado”, com Exibir Baixados desmarcado. Não são negativas integrais.
- [x] CNPJ público USP retornou **6 registros**, comprovando pesquisa de PJ terceira.
  A lista apresenta número, autuação, juízo, autor/réu, classe, último evento e situação.
- [x] Consulta por CNJ `4001290-61.2026.8.26.0457`, retornado na relação USP, abriu detalhes
  com documentos das partes, polos e eventos; USP como ré. Movimentações lidas na tela,
  incluindo despacho/intimação e redistribuição; sem abrir peças ou peticionar.
- [x] Controle positivo CPF terceiro, após autorização expressa: CPF da autora do CNJ acima
  retornou **2 registros**, incluindo o processo de controle e `4001258-56.2026.8.26.0457`.
  Lista publicou de1até2de2, mesma autora nos dois; sem divulgar CPF integral neste documento.
- [x] Baixados e paginação (ampliação, 19/10 noite): USP com “Exibir Baixados” passou de6 para
  **25 registros** em3 páginas de10 (inclui baixa definitiva e um CNJ distribuído no próprio
  dia19/10 às10h11). Volume: INSS **2.119 registros**, página212 (2.111–2.119) aberta, sem recusa
  “entidade com muitos processos”; consulta lenta. Teto numérico continua desconhecido.
- [ ] **Base TJSP (2º grau):** troca de base caiu primeiro no SSO com `Unable to extract user
  identity from specified certificate`; depois abriu Painel Jus Postulandi 2G **sem menu de
  consulta** (busca “consulta” no menu vazia) e um link posterior deu “Link sem assinatura”.
  Descoberta CPF/CNPJ no 2º grau por este perfil: **não disponível no observado**.
- [x] **Base EF (Execução Fiscal e Fazenda Pública, `eproc1g-ef`)**, 20/10 madrugada, com
  autorização expressa do usuário: login por certificado deu o mesmo erro de extração no 1º
  clique e entrou no 2º. Painel Jus Postulandi **sem “Consultar Processos”**: o menu Consulta
  Processual só traz “Processos por Ordem de Julgamento/Recebimento”; Relatórios › Relação de
  Processos é `relatorio_processo_procurador_listar` (só processos do próprio usuário, sem filtro
  por parte). Na base SP o mesmo menu traz “Consultar Processos”. **EF: sem busca de terceiros.**
- [x] **Turmas recursais:** não aparecem como base deste perfil (só SP/EF/TJSP); na classe da
  base SP só existe “Recurso Inominado Militar (desativado)”. Sem acesso por este perfil.
- [x] **2º grau, nova tentativa (20/10 00h08):** login por certificado falhou 3× com o erro de
  extração de identidade; não insisti para não arriscar bloqueio. Vale a prova anterior (painel
  2G sem menu de consulta).
- [x] **Sessão:** SP e EF continuavam logadas às 00h10–00h15 (~2h20 sem uso); às **11h33 de 20/10
  a SP estava encerrada** (“Sua sessão foi encerrada”). Expira entre ~2h20 e ~11h parada.
- [ ] 🔴 **Relogin sem humano falha:** certificado deu “Unable to extract user identity” 3× às 11h35.
  A EF só entrou ontem porque havia sessão SSO aberta do login humano. Robô depende de manter a
  sessão viva (keep-alive) ou de outro meio de login; parado para não arriscar bloqueio.
- Site do TJSP (`/eproc`, “Acesso ao sistema”): 1º Grau e Colégio Recursal apontam para Cível
  (`eproc1g`, base SP) e Fazenda Pública (`eproc1g-ef`, base EF: Fazenda, Jefaz, acidentes do
  trabalho, execução **contra** a Fazenda, previdenciário); 2º Grau para `eproc2g`. Não há quarta base.
- [ ] Integração recorrente e autorização de automação continuam pendentes. Pelo perfil Jus
  Postulandi, **só a base SP (1º grau) tem busca por CPF/CNPJ de terceiros**.

Evidências privadas: `assets-privados/tjsp-vigilancia-20261017/jus-postulandi-20261019/`.
Inspeção VNC só em loopback do container, sem reabrir acesso externo; Chrome/perfil confiável
preservados. Nenhum cookie/chave exportado, gasto tarifado, solver, DDL, gate ou monitoramento
ativado. Este teste supera a dúvida sobre pesquisa CPF/CNPJ de terceiros no perfil, mas não prova
cobertura integral ou autorização de integração SaaS. [Ledger](smokes.md).

Log19/10/2026 — Consulta documental CNPJ positiva USP6, CPF terceiro positivo2 e ficha CNJ com
partes/polos/eventos provados na sessão Jus Postulandi; limites de integração preservados.
Log19/10/2026 (noite) — Baixados (USP25), paginação e volume (INSS2119/p.212) provados na base
SP; 2º grau sem consulta no perfil Jus Postulandi. 20/10 00h: EF sem busca de terceiros,
turmas fora do perfil, sessões SP/EF vivas após ~2h20. Piloto e-SAJ 19/10 09h35:
10 leituras, R$0, relação USP/Colégio conferida, **nenhum CNJ novo** frente à baseline de18/10.
Evidências: `assets-privados/tjsp-vigilancia-20261017/eproc-ampliacao-20261019/`.

## Diagnóstico do e-CNPJ no VNC — 19/10/2026

**Atualização posterior:** certificado passou a identificar o CPF do responsável e o eproc
informou usuário inexistente. Responsável sem OAB criou cadastro pelo fluxo Jus Postulandi e
relatou login concluído por certificado. Em seguida informou ter marcado **não solicitar
novamente o 2FA neste dispositivo**. Preservar navegador/perfil atual
`/tmp/govbr-diagnostico-20261019/perfil`, display93; não limpar cookies/dados, recriar perfil ou
reiniciar RPA para testar login. A opção é confiança no dispositivo, não eliminação global de
2FA: duração, renovação e efeito em outros graus/perfis ainda não medidos. Inspeção visual VNC
confirmou o **Painel Jus Postulandi autenticado**, baseSP/1ºgrau, e menu “Consulta Processual”;
testes posteriores acima provaram CPF/CNPJ positivos de terceiros nessa base. Não confundir
esse perfil com advogado, sessão de certidões ou permissão de
automação SaaS. [x] Login informado/aba identificada e preferência2FA registrados; [ ] validar
permissões e persistência real da confiança. Log19/10/2026: acesso humano destravado segundo
usuário; preservar dispositivo confiável, sem promessa de cobertura integral.

Usuário informou erro `Unable to extract user identity from specified certificate` no login
por certificado da empresa. Inspeção somente dos atributos públicos no NSS do RPA confirmou
o mesmo fingerprint exibido no Chrome, e-CNPJ A1 vigente até24/08/2027 e extensão
`TLS Web Client Authentication` (`clientAuth`). Logo não atribuir a falha à falta dessa extensão
nem recomendar compra de e-CPF com base nesse erro. A causa da extração de identidade pelo SSO
continua não confirmada; existência de certificado válido não comprova cadastro/permissão.
O portal oferece `index.php?sso=N` e acesso alternativo Certisign: aberto em aba nova, sem
conclusão de navegação em20s. Não houve exportação de chave, alteração do NSS, reinício do Chrome,
consulta processual, solver, DDL ou ativação. [Ledger](smokes.md).

Log19/10/2026 — Certificado instalado conferido diretamente; clientAuth presente, erro SSO
pendente de diagnóstico e caminho alternativo sem autenticação comprovada.

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **SP**.

## Revalidação do encadeamento existente — 18/10/2026

Por orientação do usuário, **priorizar o RPA/Chrome e o encadeamento já existentes**, antes
de presumir necessidade de outra conta ou fornecedor. `govbr-encadear.mjs` já registra
`tjspeproc` (processos, distinto de `tjsp` certidões) e `pdpjprocessos`. Ter o alvo cadastrado
não prova login concluído, permissão documental ou busca por CPF/CNPJ.

Reabertos os dois perfis preservados, sem reconstruir/reiniciar o RPA. A entrada processual
TJSP, em ambos, chegou ao SSO próprio com usuário/senha e certificado digital; nenhum link
Gov.br foi encontrado nessa tela. Pelo perfil Gov.br, PDPJ chegou ao Jus.br e o botão oficial
Gov.br levou a `sso.acesso.gov.br/login`, pedindo CPF. A sessão SSO salva não estava válida
nessa tentativa. Nenhuma credencial digitada, consulta processual enviada ou jar exportado.

- [x] Localizados e testados os caminhos existentes com os perfis preservados, custo R$0.
- [ ] Renovar o login humano habitual e medir o retorno autenticado, perfil/permissões e
  campos disponíveis no PDPJ e no eproc; descobrir CPF/CNPJ continua sem prova positiva.

“Perfil indisponível” nos registros anteriores **não comprova necessidade de nova conta**;
o bloqueio atual observado é autenticação pendente e alcance ainda não medido. Não inferir
busca documental a partir da sessão de certidões ou da presença do cadastro do alvo.
Evidência sanitizada: `assets-privados/tjsp-vigilancia-20261017/sso-20261018/resultado.json`.
Log18/10/2026 — Revalidado encadeamento existente a pedido do usuário; login humano/escopo
pendentes, gates preservados, sem gasto tarifado, DDL ou mensagem.

## Implementação da descoberta — 17/10/2026

**Lotes1/2 implementados parcialmente; homologação externa e lote3 em andamento.** O motor novo está protegido por
`VIGILANCIA_TJSP_MOTOR=false`; envio externo tem gate independente
`VIGILANCIA_TJSP_ALERTAS=false`. Nenhum gate foi ativado nesta etapa. A vigilância vigente
ainda usa o caminho anterior enquanto estes gates estiverem desligados.

- [x] Consulta explícita de `cpopg`, `cposg` e `cposgcr`, relação separada das fichas;
  mapa de desfecho/paginação por acervo na mescla legada, inclusive falha de uma das portas.
- [x] `EnumerarRelacaoTjsp` e `tjsp:enumerar-relacao`: orçamento de 1–10 páginas por invocação,
  checkpoints atômicos, trava do portal/executante, duas passagens, comparação de ordem/totais,
  registros repetidos, teto1000 exclusivo de cpopg e tratamento de documento não indexado.
  Recusa solver/proxy tarifado. Relação conferida não significa cobertura integral.
- [x] Motor `VigilanciaTjsp` com retomada durável por acervo e orçamento da vigilância;
  índice local consultado mesmo com falha/vazio das portas e-SAJ. Datas de tentativa,
  conclusão válida e conclusão de todos os acervos distintas; acesso documental eproc não
  homologado continua explícito e impede conclusão integral.
- [x] `processo_documentos` distingue a identidade de cada documento da pasta da capa;
  `vigilancia_execucoes`/`vigilancia_descobertas` delimitam a execução, parte, fonte e grau.
  `processo_vinculos` foi conferida: liga processo a processo (apenso), não comporta este vínculo.
  Linha de base, histórico, recurso e migração têm eventos distintos. “Contra” exige documento
  integral associado a papel passivo; recorrente/recorrido não provam réu na ação original.
- [ ] Encerrar medições de alto volume das Câmaras/Colégio, revalidar cpopg/teto/filtros,
  controle PF e zero inicial; nenhuma configuração de teto novo foi inferida.
- [x] UI/indicadores por acervo e documento revisados em desktop/celular claro/escuro;
  cache das Câmaras não veta Colégio e ficha tardia não sobrescreve decisão humana.
- [ ] Instalar delta em produção e ativar motor após auditoria; supervisão/timeout efetivo de workers,
  complemento nominal completo e homologação externa da conferência ainda pendentes.
- [ ] Lote 2: eproc CNJ/documento por instância, continuação do índice e calendário dia×grau.
- [ ] Lote 3: comparação manual completa e piloto isolado com baseline + dois ciclos reais,
  incluindo distribuição nova observada e latência até aviso interceptado.

Medição real já obtida: Colégio/USP, 81 registros em quatro páginas, duas passagens idênticas;
pedir página5 publica novamente página4. O enumerador aceita esse clamp apenas quando a página
publicada, todos os registros e os totais coincidem com a última página conhecida. Câmaras/INSS
declaram495 e já apresentam repetição entre páginas: a travessia continua com ressalva explícita.
Teto de 2º grau continua **não medido**. Segunda medição concluída: Câmaras/USP200 estável em
duas passagens; Câmaras/INSS495 parcial (494/495 registros distintos nas passagens). Banco do
Brasil iniciado em zero respondeu com401/17 páginas na primeira leitura, contrariando tratar a
cegueira histórica como permanente; PF de controle também positivo. `cpopg` recusou temporariamente
a leitura INSS, sem negativa. Provas e custos no [ledger](smokes.md).

**Contrato e comandos:** [fontes](fontes.md#descoberta-com-cursores-por-acervo--17102026).
`tjsp:estrutura-vigilancia` mostra a prévia. Com `--aplicar`, o próprio comando instala
as quatro tabelas opcionais e quatro datas anuláveis em `vigilancias_parte`. O
[esquema de referência de 22/12/2026](../../plataforma/schema.md#monitoramento-processual)
não inclui essa estrutura. A instalação mantém os controles de ativação do motor e dos avisos.

Log 22/12/2026 | O instalador continua em uso nos testes da descoberta e do Estúdio. A [verificação local](smokes.md#22122026--dependências-do-instalador-opcional) confirmou que esses testes precisam da estrutura adicional.

Log 17/10/2026 — Lote1 iniciou implementação de enumeração/execução/vínculos, testes isolados e
medições gratuitas de controles institucionais; homologação integral e ativação permanecem abertas,
sem mensagem ao contato, emissão, contratação dos seis alvos ou gasto de solver/proxy.

## Onde retomar

### Lote2 — índice, conferência e acesso eproc em18/10/2026

- [x] Índice nominal com total real (inclusive acima de2000), cursor determinístico com snapshot
  de IDs, filtro de grau e indicação de truncamento; atrasados entram no ciclo seguinte.
- [x] Calendário `eproc_distribuicao_coletas` por dia×grau na migration existente: estados
  prevista/coletando/aberta/completa/falha, contagens, tentativas e hash. Gravação de todos os
  blocos numa transação; interrupção depois de500 não confirma nem deixa meio dia persistido.
  Data publicada em SP é convertida a UTC na nova coleta. Histórico anterior não foi reescrito.
- [x] Conferência por vínculo documental/execução; prefixo e razão social iguais continuam
  candidatos. Confirmação explícita identifica ator/data e afeta só o documento escolhido,
  preservando outros vínculos do mesmo CNJ. Fila respeita cancelamento, prazo, grau e acesso;
  novo solver nominal depende de gate desligado e teto3 por execução, sem ativação nesta etapa.
- [x] Consulta local após coleta separada da execução de portais: não gasta franquia nem move
  cadência; conserva cursor se houver mais candidatos. Não confirma cobertura documental.
- [x]37 testes/195 asserções do lote2 aprovados em banco de teste/rede bloqueada, incluindo
  corte2000, atraso, buraco intermediário e rollback entre blocos. [Ledger](smokes.md).
- [x] Consulta eproc CNJ em2º/turmas, migrado e documentos: **feito em20/10/2026** (seção
  “Consulta pública por número” no topo). Sigilo ainda sem controle próprio.
- [ ] Pesquisa documental eproc por grau: GETs anônimos medidos redirecionam para unificada
  por CNJ; entradas principais redirecionam a SSO. Nenhuma sessão processual legitimamente
  habilitada foi disponibilizada/autorizada. Não usar jar de certidões ou OAB pessoal.
- [ ] Instalar delta de produção, reconciliar dias históricos com orçamento autorizado,
  validar UI e executar piloto do lote3. Não houve recoleta paga nesta etapa.

`tjsp:calendario-distribuicao --desde=2026-10-12 --ate=2026-10-16 --json` medido em produção:
ledger ainda ausente, dez dias×graus sem prova completa. Isso não afirma ausência de registros;
proíbe inferir continuidade só pela primeira/última data. A nova tabela foi instalada apenas no
teste. `tjsp:estrutura-vigilancia` inclui esse quarto objeto na prévia do delta.

Log18/10/2026 — Lote2 avançou em índice/calendário/identidade e fila; GETs públicos reais de
eproc registrados, sem solver, credencial ou mensagem. Homologação autenticada/documental,
liberação e piloto permanecem abertos. Auditoria/UI do lote3 registrada abaixo.

### Lote3 — auditoria e observação limitada em18/10/2026

- [x] Corrigidas três falhas: cache das Câmaras não veta sonda gratuita do Colégio;
  ficha tardia preserva decisão humana sob trava; papel documental fica na prova da descoberta
  e do grau, impedindo que posição no recurso qualifique aviso de primeira instância como contra.
- [x] Telas reais de vigilância/processo: escopo/data por acervo e confirmação por documento.
  Chromium1440/1024/390/320, claro/escuro, contraste AA, foco/hover/desabilitado, rede/419,
  resposta divergente e duplo clique. Fixtures em banco de teste, rollback e rede interceptada.
- [x]53 testes/295 asserções; dois processos PHP concorrentes em `oficialdata_test` produziram
  uma capa, dois vínculos e duas descobertas no mesmo CNJ. Não prova supervisão/retry da fila.
- [x] Baseline **real** USP/Colégio em18/10:81 CNJs, dez leituras,17,734s, R$0.
  `tjsp:observar-piloto --executar` reserva uma tentativa por data; observações programadas no
  scheduler para **19 e20/10/2026 às09h35 America/Sao_Paulo**, até dez leituras gratuitas cada.
  Agenda/comando expiram; sem solver/proxy, ficha, vigilância de cliente, cota ou aviso.
  Provas em `storage/app/private/tjsp-piloto-20261018/`, volume comum app/scheduler; baseline
  copiada aos assets privados do host. Falha/interrupção não autoriza repetir a mesma data.
- [ ] Observar os dois ciclos programados. Diferença de relações é candidato encontrado,
  não distribuição nova provada; latência publicação→conferência→aviso ainda não medida.
- [ ] Comparação manual integral PF/PJ por instância, filtros do corte1000 e eproc
  CNJ/documento/migração/sigilo reais. Faltam acesso processual legítimo e autorização de
  solver/proxy; não usar sessão de certidões/OAB pessoal.

| Capacidade | Resultado da auditoria | Evidência e limite |
|---|---|---|
| Enumeração Câmaras/Colégio | Parcial | USP200/81 estáveis; INSS495 e Itaú/Colégio instáveis. Itaú42 leituras:473/476 únicos, totais481/476. Teto2º não medido |
| CPF, zero inicial e cpopg | Parcial | PF positivo, além do fim não vazio; BB positivo401; USP/cpopg1000 só primeira página, INSS indisponível |
| Identidade/vínculo/polo/destinatário/dedup | Aprovado em testes isolados | Dois documentos e decisão humana tardia; cadeia externa completa pendente |
| Índice2000, atraso, calendário e rollback | Aprovado em testes isolados | Continuidade histórica real sem ledger/delta em produção; sem recoleta paga |
| UI e persistência concorrente | Aprovado no recorte testado | Oito combinações de tela/tema e dois processos PHP; fila supervisionada real pendente |
| eproc CNJ/documento por instância | Bloqueado para homologação externa | GET anônimo medido; depende de acesso legítimo e/ou orçamento autorizado |
| Recorrência e aviso ao vivo | Parcial | Baseline real e duas datas programadas; ciclos futuros e distribuição nova ainda não observados |
| Liberação de produção/comercial | Bloqueado para liberação | Delta não aplicado e gates do motor/alertas desligados; auditoria gratuita pode continuar |

**Proposta para aprovação posterior:** serviço auxiliar em acervos públicos TJSP explicitamente
conferidos, com estado parcial por ciclo, candidato nominal sujeito a conferência e aviso após
vínculo/temporalidade comprovados. Não prometer todas as ações, sigilo ou aviso oficial;
TRF3/TRT2/TRT15 e Brasil inteiro ficam fora. Frequência/preço dos seis documentos dependem do
piloto e dos alvos autorizados; tabela comercial intacta. [Provas e custos](smokes.md).

Log18/10/2026 — Lote3 corrigiu cache por acervo e corrida da decisão humana, validou UI e
concorrência isoladas; baseline gratuita e observações19/20 programadas. Homologação externa,
piloto ponta a ponta e liberação pendentes; nenhuma mensagem ao contato.

### Retomada e conferência dos três lotes — 18/10/2026

- [x] Sonda gratuita exige trava exclusiva mesmo com `portal_exclusivo=false`: timeout ou
  aquisição recusada retorna `retry`, sem rede nem liberação de trava alheia. Host inválido
  falha fechado. Consumidores comerciais conservam seu contrato de espera anterior.
- [x] Continuação nominal conserva cursor, snapshot e páginas confirmadas após `retry`,
  exceção ou indisponibilidade do gate; a tentativa seguinte retoma o mesmo ponto.
- [x]113 testes/494 asserções e Pint aprovados; rede bloqueada, transportes interceptados,
  banco `oficialdata_test`. Evidência privada: `validacao/retomada-20261018-junit.xml`.
- [x] Runtime conferido às01h47 SP: delta de produção ausente e gates efetivos desligados
  (configuração em cache ainda sem as novas chaves; fallback `false`). Baseline íntegra e
  legível no scheduler; filtro de18/10 recusa nova execução. Não houve consulta externa.
- [x] Job real em fila `database` exclusiva do teste: worker1 interrompido por `SIGKILL`
  depois do checkpoint e antes do reconhecimento; worker2 recebeu a tentativa2 e retomou a
  página pendente, sem duplicação. Fontes/cobrança interceptadas; prova abaixo.

Checklist derivado dos prompts; aprovação isolada não equivale a homologação externa:

| Critério dos lotes | Concluído com evidência | Pendente para encerrar |
|---|---|---|
| L1.1 — alcance/filtros e-SAJ | Capturas por acervo, PF positivo e zero inicial; confronto offline HTML/JSON abaixo | Referência manual PF/PJ por acervo, dois controles grandes estáveis, teto/partições de cpopg |
| L1.2 — enumeração independente | Cursores, duas passagens, orçamento, retomada, clamp e instabilidade testados | Comparação integral externa; Câmaras/INSS, Colégio/Itaú e BB continuam parciais |
| L1.3 — desfechos/cobertura | Falhas independentes e timestamps cobertos nos testes | Delta e liberação operacional condicionados à auditoria |
| L1.4 — identidade/evento/alerta | Vínculo por documento/execução, baseline, polos, histórico/migração/recurso e dedup testados | Cadeia externa completa, sem envio real autorizado |
| L2.1 — eproc público por CNJ | **Concluído 20/10:** SP (1º, Fazenda, turmas) e TJSP (2º, host próprio) em produção; ver topo | Orçamento específico do executor solver/proxy e controles positivos 2º/turmas, migrado/sigilo; não depende de conta processual |
| L2.2–3 — descoberta documental eproc | Manual oficial distingue filtros documentais do CNJ público; GETs anônimos preservados | Conta processual legitimamente habilitada indisponível; medir permissões, páginas e vínculo CPF/CNPJ–CNJ antes de integrar |
| L2.4 — índice/calendário | Corte2000, atraso, dia×grau, rollback e retomada após falha testados | Ledger/delta em produção, reconciliação histórica sob orçamento autorizado |
| L2.5 — conferência/alertas | Elegibilidade antes/depois da rede, decisão humana e destinatários interceptados testados | Conferência externa habilitada e aviso ao vivo interceptado |
| L3 — comparação e falhas | Capturas preservadas e regressões isoladas | Comparação manual integral, sessão expirada real e cadeia externa por controle |
| L3 — recorrência/latência | Baseline USP81; agenda19/20 às09h35 e reserva verificadas | Dois ciclos futuros, distribuição nova comprovada e publicação→coleta→conferência→aviso |
| L3 — concorrência/recuperação | SIGKILL durante leitura, retry antecipado adiado e retomada automática após900s reais sem enqueue manual; fila vazia e dedup;121 testes/562 asserções | Supervisor/timeout efetivo de produção ainda não homologados; fontes/transportes externos interceptados |
| L3 — UI/liberação/comercial | Revisão visual anterior preservada; nenhuma UI alterada nesta retomada | Auditoria externa antes de DDL/gates e posterior aprovação da proposta comercial |

Confronto **offline**, com extrator independente dos links/capa das capturas:180 leituras
registradas,162 com HTML e hash sanitizado conferidos, nenhuma divergência na sequência de
CNJs;18 sem HTML disponível para confronto (incluem as dez leituras do piloto). Não substitui
referência manual nem prova completude. Script/resultado em `validacao/auditar-capturas-20261018.py`
e `validacao/capturas-auditadas-20261018.json`, sob o diretório privado do lote1.
Capturas posteriores já existentes corrigem a fotografia anterior: BB/Câmaras terminou37
leituras, com413/429 registros distintos e totais401/429 nas passagens, portanto parcial;
INSS/cpopg respondeu1000 na segunda tentativa, apenas primeira página válida. Formulário
cpopg expõe `cdForo`; presença do campo não homologa partição nem contorna o corte1000.

Log18/10/2026 — Retomada fechou trava obrigatória e perda de cursor, auditou capturas sem
reconsultar a origem e conferiu runtime/piloto. Custos novos R$0; homologação integral dos três
lotes permanece pendente das provas externas, acesso e observações futuras acima.

**Workers — prova isolada às01h54 SP:** fila exclusiva de `oficialdata_test`,
`VarrerVigilanciasParteJob` real, primeiro PID4057 encerrado por sinal9/exit137; segundo
PID4062 retomou o mesmo job na tentativa2. Sequência interceptada1,2,1→2, conservando uma
execução/capa/vínculo/descoberta; fila vazia ao final e integralidade falsa. O orquestrador
reiniciou o worker, com `retry_after=2` somente no ensaio. Não valida queda dentro da leitura,
expiração da trava de900s, prazo de produção ou supervisor Docker. Cobrança/fontes interceptadas,
transportes falsos e limpeza restrita aos registros sintéticos próprios. Script/JSON:
`validacao/probe-workers-retomada-20261018.php` e `validacao/workers-retomada-20261018.json`.
Inspeção de produção mostrou três workers `running`, política `unless-stopped`, oito reinícios
em cada; isso é configuração observada, não ensaio de recuperação. Nenhum worker foi reiniciado.

**Dependência confirmada pelo usuário em18/10:** não há conta processual legitimamente
habilitada para esta integração. Homologação documental eproc bloqueada por acesso, além de
eventual orçamento específico; sessão de certidões/OAB pessoal não são alternativas autorizadas.

Log18/10/2026 — Retry após SIGKILL comprovado com dois workers e fonte simulada no banco de
teste, sem duplicação/gasto/envio. Acesso processual indisponível confirmado pelo usuário;
supervisão/queda em leitura, comparação manual e observações19/20 continuam pendentes.

### Revisão independente, comparação PF/PJ e quedas — 18/10/2026

- [x] Expectativa de eventos corrigida: mapa exato CNJ→evento, sem ordem implícita do banco;
  ausência de alerta verificada com gate ligado apenas no teste, incluindo tabela e transportes.
  Outras consultas da suíte foram delimitadas à conta da fixture, pois o ensaio simultâneo
  revelou três dependências de banco vazio.113 testes/498 asserções e Pint aprovados com o
  registro do ensaio ainda presente, sem limpar banco ou afrouxar identidade/polos.
- [x] Comparação por formulário/paginação oficiais no Chromium, egresso direto e trava do host:
  USP/Colégio81 CNJs em4 páginas e Câmaras200 em8; conjuntos idênticos à enumeração anterior.
  Referências, recortes e seis folhas de revisão visual em `manual-20261018/`. Alguns recortes
  têm sobreposição de tooltip; não equivalem a revisão visual integral de cada linha.
  Em cpopg, seleção nativa de **Foro Central Cível (`cdForo=100`)** retornou14 processos da
  USP. Efeito do filtro comprovado nesse recorte; domínio completo de foros, paginação/fim,
  sobreposição e partições ainda precisam de medição antes de integrar superação do corte1000.
- [x] Usuário autorizou CPFs da conta1. Controle privado cliente513: UI/cpopg mostrou2 CNJs,
  iguais às duas passagens do motor; checagem final da página além do fim veio não reconhecida,
  mantendo `indisponivel`, cursor e parcialidade. Câmaras/Colégio: UI sem resultado, duas
  passagens vazias no motor, sem inferir negativa judicial. Provas em `manual-pf-20261018/`
  e `pf-u1-513-20261018/`; CPF integral não publicado na ficha.
- [x] Queda real por sinal9 durante HTTP interceptado do provider: trava do portal retida,
  nova sonda retorna `retry` sem rede/liberação alheia; após expiração real60s, leitura aceita
  e trava liberada. `validacao/portal-trava-20261018.json`. Configuração legada desligada no teste.
- [x] Motor: queda na segunda leitura, checkpoint da primeira e trava retidos por900s reais.
  Retry antecipado não leu/não liberou a trava, mas foi reconhecido sem reagendar. Novo job
  direcionado após expiração retomou página2; uma execução/capa/vínculo/descoberta, nenhuma
  integralidade. `validacao/queda-leitura-20261018.json`. Falha histórica corrigida pela
  continuação durável descrita abaixo; esse ensaio anterior continua sem provar retry automático.

**Dependências eproc separadas:** [manual oficial](https://www.tjsp.jus.br/Download/EPROC/ManuaisPublicoExterno/1.5-EPROC-ADV-EXTERNO-TJSP-Como-consultar-processos_26.01.2026.pdf),
p.3–4 (CNJ sem login, com instância) e p.9 (CPF/CNPJ em contexto logado). Não confundir formulário
com resposta positiva ou acesso documental com simples consulta de número conhecido.

| Medição pendente | O que falta exatamente | O que permitirá verificar |
|---|---|---|
| CNJ público1º | Autorização específica de solver Turnstile e proxy residencial do executor existente; controle conhecido4001147-48.2025.8.26.0347 | Capa, partes, movimentos, documentos públicos, erros e custo real sem login |
| CNJ público2º/turmas | Mesmo orçamento; dois candidatos2º localizados no índice da conta1, ainda sem validação na porta pública; controles oficiaisTUR/2º localizados na atualização abaixo; resposta unificada pendente | Validar valores TJSP/TUR antes de ampliar config; recurso/migração não provados por formulário |
| Migrado/sigilo/chave | Controles legítimos desses casos; chave somente se autorizada pelo titular | Roteamento do CNJ conservado, recusa de sigilo e alcance real do inteiro teor |
| Descoberta CPF/CNPJ por grau | Conta processual habilitada para integração, indisponível segundo o usuário, ou contrato/API oficial equivalente | Formulário/permissões, paginação, identidade integral, polo, expiração e renovação; só então integrar descoberta |

Executor CNJ efetivo sai por `tjsp_esaj_porta_eproc=residencial`; custo configurado de solver
R$0,01 por resolução é estimativa local, não preço homologado. Um primeiro lote de6 consultas
(dois controles por instância) estima R$0,06 de solver **mais banda residencial**, cuja tarifa e
teto total precisam ser conferidos/autorizados antes de executar. Não houve gasto nesta etapa.
Probe gratuito direto1º: formulário200 e opções SP/TJSP/TUR, captcha não resolveu naturalmente
em15s, nenhum POST. `eproc-cnj-publico-20261018/consulta-1g.json`; isso não prova falha dos três graus.

Piloto preservado: às02h13 SP somente18/10 estava reservado/concluído, hash da baseline inalterado.
Observações19/20 às09h35 ainda futuras; conferir seus artefatos depois, sem repetir reservas.
Comparação manual completa, alcance/partições de cpopg e segundo controle grande por acervo
continuam pendentes. Gates continuam desligados; sem DDL, preço/promessa nova ou contato comercial.

Log18/10/2026 — Corrigidas ordem e dependências globais dos testes; UI PF/PJ e filtro de foro
medidos gratuitamente, expiração real60s/900s e retomada isolada comprovadas com limite do retry
antecipado explícito. CNJ público separado de acesso documental; produção continua fechada.

### Recuperação automática e medições gratuitas — 18/10/2026

- [x] Trava ocupada retorna `adiadas/pendentes`, preserva checkpoint/dono e grava próxima
  tentativa em905s. Job inicial agenda `RetomarVigilanciaTjspJob` exclusivo por assinatura,
  documento e início; continuação não cobra, revalida elegibilidade e não abre ciclo já encerrado.
  Nova contenção libera somente o próprio job com atraso905s; `retryUntil`24h e duas exceções
  limitam a espera. Scheduler horário recupera a data persistida se o enqueue/worker falhar.
- [x] Progresso permanece pendente durante contenção; conclusão da relação mantém ressalva
  de alcance. Cancelamento antes/depois do motor interrompe a espera.121 testes/562 asserções
  e Pint aprovados, incluindo scheduler sem nova cobrança, dedup/replay, cancelamento tardio
  e desserialização de payload anterior sem os campos opcionais de progresso.
- [x] Workers reais, concluído05h26 SP: PID5409 caiu durante leitura;5414 retomou tentativa2
  sob trava e agendou job15;5419 consumiu automaticamente após900s reais. Sem enqueue manual:
  fila vazia, uma execução/capa/vínculo/descoberta, zero alertas, continuação sem cobrança.
  Progresso0→100 só ao encerrar relação, com ressalva parcial/integralidade falsa. Primeiro ensaio
  falhou no ACK por payload anterior; defaults corrigidos e falha preservada no ledger.
  Prova: `validacao/auto-recuperacao-20261018b.json`; supervisor de produção não foi ensaiado.
- [x] Runtime efetivo: `database.retry_after=1000`, worker `--timeout=600 --tries=3`, job
  inicial `tries=2`; continuação `timeout=600/tries=2`, prazo24h prevalece sobre tries durante
  contenção (conferido no Worker instalado), exceções limitadas a2. Motor TTL900s. Sem `pcntl_signal`
  na imagem observada: timeout por sinal/supervisor de produção continuam sem prova. Não houve
  ajuste global da fila, restart ou DDL. Gates motor/alertas/conferência seguem `false`.
- [x] INSS/Colégio:3 CNJs idênticos em duas passagens/4 leituras; relação conferida, integralidade
  falsa. USP/cpopg: foro506/Ribeirão com430 CNJs distintos nas duas passagens/18 páginas,
  sequência/totais idênticos,36 leituras em quatro invocações limitadas a10. União com foro100:
  444 CNJs, nenhuma sobreposição observada. Foro53 declarou1000 já filtrado; ressalva do teto persiste.
  PF autorizado cliente655/zero inicial: UI/Câmaras2 = motor2,4 leituras; cpopg vazio declarado,
  Colégio `documento_nao_indexado`. INSS/Câmaras novo:10 leituras, total variou e repetiu registros;
  continua parcial. Provas em `foro506-continuo-20261018/`, `foro-fazenda-20261018/`,
  `pf-u1-655-20261018/`, `manual-pf-sg-20261018/` e `inss-camaras-20261018b/`.

Próximos passos: medir refinamentos do foro53/teto1000 e domínio
dos demais foros, sobreposições e controles grandes instáveis; partição506 já conferida no recorte.
Às05h04 SP, baseline preservada e19/20 sem reserva; agenda09h35 SP intacta. Conferir artefatos
após cada data, sem repetir reservas. eproc CNJ mantém orçamento/controles pendentes da matriz
acima; descoberta documental continua sem conta habilitada/API equivalente. Sem promessa de
cobertura/preço, gasto tarifado ou mensagem. Homologação completa permanece aberta.

Log18/10/2026 — Recuperação durável implementada, testes e partições gratuitas avançaram;
prova automática de900s aprovada sem enqueue manual; futuras observações/provas externas pendentes.

### Refinamento por foro, timeout e acesso legítimo — 18/10/2026

- [x] Foro53/USP: três páginas nativas com `cdForo=53`,75 CNJs distintos, nenhuma repetição
  entre essas páginas e total declarado1000 constante. DOM oficial contém705 opções com IDs
  únicos, incluindo “todos”, colégios, DEECRIM e entradas históricas/externas: não são705 comarcas
  independentes nem prova de domínio judicial completo. Formulário/documento oferece critério
  único e foro; não foram encontrados filtros combináveis de data, classe ou vara. Não inventados
  parâmetros. Relação53 continua truncada/sem fim conferido. Comparação da primeira página53 com
  os430 de506 não teve sobreposição, mas é apenas amostra. Provas: `foro53-dominio-20261018/`
  e `foro53-refinamentos-20261018/` no diretório privado do lote.
- [x] Integração restrita da partição506 já medida: `tjsp:enumerar-relacao ... --acervo=cpopg
  --foro=506`. Checkpoint por documento/acervo/foro, diretório separado, `cdForo` em todas as
  páginas e confirmação do seletor publicado; divergência retorna retry sem avançar. Só sonda
  direta gratuita, sem oferta ou fan-out.53 e códigos não comprovados são recusados; “concluída”
  continua somente relação da partição, com incompletude explícita. A prova inicial retomou1→2;
  continuação integrada e motor automático foram validados na atualização abaixo, preservando
  esse checkpoint. `foro506-integrado-20261018/`. Na etapa inicial:128 testes/586 asserções/Pint.
- [x] Causa do timeout: PHP8.3.33 CLI da imagem efetiva não tem extensão pcntl;
  `disable_functions` vazio. Worker Laravel só arma SIGALRM quando `supportsAsyncSignals()`
  reconhece pcntl. `--timeout=600` sem extensão não interrompe job; após1000s o lease da fila
  pode expirar enquanto a execução antiga continua. TTL900 sozinho também não encerra processo.
  Dockerfile principal corrigido e candidata `deployment/Dockerfile.worker-pcntl` preparada sobre
  imagem exata atual; nenhuma imagem/container de produção reconstruído ou reiniciado.
- [x] Comparação curta real, mesma base/configuração PHP, banco `oficialdata_test`, fila database
  com retry_after1000, HTTP/mail/notificações interceptados: original ignorou timeout2s e terminou
  em8s; candidata emitiu JobTimedOut em2s, Docker `unless-stopped` reiniciou o container isolado e
  processou sentinela. Isto separa timeout automático de SIGKILL externo da prova anterior.
- [x] Prova600s repetida em banco exclusivo `oficialdata_tjsp_timeout_20261018`, sem outras
  suítes: JobTimedOut em600,001s, falha persistida, Docker reiniciou automaticamente e consumiu
  sentinela já enfileirada. Sem pcntl o controle2s levou8s; candidata2s interrompeu em2,003s.
  `runtime-pcntl-exclusivo-20261018/resultado.json`, eventos/estados e limpeza. Primeiro ensaio
  no teste compartilhado não comprovou sentinela longa; preservado como evidência limitada.
  Promoção/deploy de produção permanece fora desta etapa. Ensaio sintético não repete recuperação
  TJSP900s nem homologa supervisão de produção, toda chamada nativa ou carga concorrente.
- [x] Ciclos19/20 às09h35 SP preservados e novamente conferidos por leitura do filesystem do
  scheduler; ainda futuros em18/10. Não reservado nem executado outro ciclo. Conferir resultados
  após cada data sem repetir tentativa, inclusive se falhar. Não homologam descoberta documental.

**INSS/Câmaras: duas passagens encerradas com ressalvas**,42 leituras totais (32 novas nesta
etapa). Primeira passou por20 páginas, total inicial496 e493 distintos; segunda declarou495
no início e retornou495 distintos/20 páginas. Interseção492, união496; há1 exclusivo da primeira
e3 da segunda. Repetições, mudança de total, página além do fim não vazia e divergência de
contagem impediram relação conferida. Resultado `parcial`, integralidade falsa; não reabrir
esta execução só para tentar obter verde. Provas em `inss-camaras-20261018b/auditoria-final.json`
e capturas correspondentes. Nova medição futura precisa de novo identificador e razão concreta.

**Solicitação concreta CNJ público (preparada, não autorizada/executada):** até6 consultas na
unificada, duas por instância, uma resolução Turnstile por consulta, sem retries nem download de
inteiro teor. Controle SP:0035894-28.2023.8.26.0100, migrado em30/06/2026;
[ficha oficial SAJ](https://esaj.tjsp.jus.br/cpopg/show.do?localPesquisa.cdLocal=100&processo.codigo=2S001Q7XE0000&processo.foro=100)
com movimentações expandidas confirma migração/CNJ conservado. Capturas em
`eproc-controles-oficiais-20261018/1g-migrado-expandido.*`. Repetir esse controle nos slots1/2;
controle nativo anterior4001147 continua apenas como complemento ainda sem resposta unificada.
TJSP:4011380-78.2025.8.26.0000 e4014334-97.2025.8.26.0000, atos judiciais publicados
na jurisprudência oficial eproc (metadados/assinatura de2º grau conferidos, capturas e hashes em
`eproc-controles-oficiais-20261018/2g-auditoria.json`). Substituem candidatos apenas do índice;
resposta positiva na unificada ainda precisa de ensaio.
TUR:4000935-07.2025.8.26.0483 e4019044-26.2026.8.26.0001, itens1/2 da
[pauta oficial eproc da7ª Turma](https://www.tjsp.jus.br/ColegioRecursal/Comunicados/Comunicado?codigoComunicado=78691&pagina=9),
PDF[201498](https://api.tjsp.jus.br/Handlers/Handler/FileFetch.ashx?codigo=201498), p.1,
sessão15–22/10/2026. PDF/texto/captura visual em `eproc-controles-oficiais-20261018/`;
resposta da portaTUR ainda não consultada. Não trocar Colégio SAJ por eproc nem inferir instância
só pelo formato. Duas consultas por instância permitem esses dois controlesTUR e repetição nos
SP; no2º/TUR são dois controles distintos com origem documental oficial.
Procedência dos controles registrada em `validacao/homologacao-cnj-proposta-20261018.json`.
Só executar o lote após obter autorização institucional
aplicável ao executor, além de aceite do orçamento. Falta de acesso não vira consulta negativa.

Orçamento proposto: CapSolver publica US$1,20/1000 tokens Turnstile em sua
[tabela específica](https://docs.capsolver.com/en/pricing/):6 resoluções estimadas em US$0,0072; a página inicial da documentação diverge, exibindo
US$3/1000. Reservar conservadoramente US$0,018 para6 tarefas e conferir tarifa da conta;
o R$0,01 local é estimativa contábil, não tarifa de contrato. [IPRoyal avulso](https://iproyal.com/pricing/residential-proxies/)
publica US$7,35/GB na faixa1GB. Propor limite de10.000.000 bytes totais residenciais para todo
lote, incluindo formulários, redirects, pedidos e respostas: US$0,0735 de banda nessa tarifa.
Subtotal conservador US$0,0915; **teto total solicitado US$0,10 e R$1,00, prevalece o primeiro atingido**,
incluindo câmbio/taxas, sem compra/recarga/pacote. Confirmar tarifa efetiva da conta e implementar
interrupção por bytes/tentativas antes do ensaio; contador atual sozinho não garante teto de
transferência em voo. Se saldo, tarifa, câmbio ou controle não permitirem esse teto, não executar.
Nenhum gasto nem mensagem realizado. Medirá capa/partes/eventos públicos, erros/roteamento,
latência e custo, incluindo roteamento do migradoSP; nativo1º, EF, documentos e sigilo exigem
controles e autorização próprios adicionais.

**Descoberta documental: perfil específico e autorização de integração.** O
[manual do advogado](https://www.tjsp.jus.br/Download/EPROC/ManuaisPublicoExterno/1.5-EPROC-ADV-EXTERNO-TJSP-Como-consultar-processos_26.01.2026.pdf)
(p.4–9) documenta CPF/CNPJ no contexto de advogado logado. O
[Provimento Conjunto326/2025](https://esaj.tjsp.jus.br/gcn-frontend-vue/legislacao/find/235580)
arts.3/9–13 exige perfil apropriado: advogado se cadastra com certificado digital; sociedade de
advogados solicita cadastro à SGS pelo titular, que cadastra sócios/assistentes; assistente é
credenciado pelo advogado/titular. [Infoeproc82](https://www.tjsp.jus.br/Download/EPROC/InfoEproc/Infoeproc82.pdf?d=639041788401404224)
especifica o pedido da sociedade à SGS: atos constitutivos atualizados, comprovação OAB do sócio
majoritário e registro OAB da sociedade, comprovanteCNPJ e contatos institucionais. O titular usa
perfil distinto e vincula os profissionais previamente cadastrados. Isso exige sociedade de
advogados real; CNPJ de empresa de tecnologia não é esse perfil. Manual de primeiros passos exige2FA. Esses perfis não são
conta técnica genérica nem autorização para compartilhamento de senha/robô. A pesquisa ampla
por documento no perfil de assistente/sociedade ainda precisa de medição; não presumir as mesmas
permissões. A [orientação institucional sobre bases/Infoeproc146](https://www.tjsp.jus.br/Download/EPROC/InfoEproc/Infoeproc146.pdf)
distingue SP/1G (inclui turmas cíveis), EF (Fazenda/execução fiscal e suas turmas) e TJSP/2G:
ambiente logado exige cadastro em cada base, e a consulta pública unificada não exige a troca.
Logo medir pesquisa documental também em EF, sem tratar cadastroSP como permissão em todos
os acervos. Jus Postulandi/cadastro cidadão não prova busca documental de terceiros; certidões,
chave de um processo e OAB pessoal continuam excluídas.

A [Resolução963/2025](https://esaj.tjsp.jus.br/gcn-frontend-vue/legislacao/find/229313)
art.20,V trata de robôs não autorizados; art.22 prevê análise de integração MNI para órgãos e
instituições públicas. Portanto orçamento e cadastro isoladamente não resolvem integração SaaS.
Caminho concreto sem contratar/enviar: responsável legítimo solicitar ao suporte externo/SGS
esclarecimento e autorização escritos para CPF/CNPJ dos titulares autorizados nos três graus,
perfil admitido, automação, limites, renovação2FA e eventual API. Não pedir perfil indevido a vara.
Normas renderizadas gratuitamente: `eproc-acesso-oficial-20261018/{229313,235580}.txt`.

Usuário informou não ter conta habilitada: ainda falta responsável/perfil legítimo e autorização
institucional para automatizar; não há API oficial aberta documental comprovada para este SaaS.
MNI é alternativa sujeita a elegibilidade/convênio, não API comercial autoatendida. A
[API pública DataJud](https://www.cnj.jus.br/sistemas/datajud/api-publica/) oferece metadados e
protege dados das partes; não substitui descoberta CPF/CNPJ. Alternativa comercial depende de
provedor licenciado provar contrato/acesso legítimo, amostras PF/PJ por grau, paginação, limites,
identidade e preço antes de contratação. Nenhuma contratação, alteração comercial ou promessa.

Próximos passos: promover candidata somente em etapa autorizada futura; conferir refinamento53 além do filtro de foro somente se
houver mecanismo oficial documentado, e medir outras partições sob orçamento gratuito; validar
controlesTUR da pauta e autorização institucional/orçamento CNJ; resolver acesso documental/API; observar
19/20. Gates motor/alertas/conferência continuam desligados, sem DDL de produção ou contato.

Log18/10/2026 — Foro53/domínio medidos, partição506 integrada com alcance parcial, pcntl
preparado/ensaiado isoladamente, solicitação CNJ e requisitos oficiais de acesso discriminados;
objetivo TJSP permanece em andamento.

### Motor por foro e preparação operacional — 18/10/2026

- [x] **Foro506 integrado encerrado:** duas passagens de18 páginas,430 CNJs distintos em
  cada uma, conjuntos iguais entre si e à referência manual preservada; zero ausentes/extras.
  Verificação além do fim confirmou repetição idêntica da última página.39 chamadas totais,
  **37 novas** após o checkpoint inicial:38 válidas e uma recusa HTTP200 por “múltiplas consultas
  simultâneas”. A falha reteve cursor6; uma retomada limitada confirmou a página, e as seguintes
  foram espaçadas em2s. Nenhum reinício da enumeração. Custo externo R$0. Evidência:
  `foro506-integrado-20261018/auditoria-final.json`, estado e39 leituras/capturas. Relação da
  partição conferida; **não é cobertura de SP**, prova de polo/alerta ou motor real homologado.
- [x] **Motor automático implementado, gate desligado:** corte1000 observado na relação geral
  interrompe essa relação como parcial e abre somente `cpopg_foro506`, inclusive para checkpoint
  antigo ainda aberto. Mesmo teto de1–3 páginas por varredura, sem multiplicação por partição;
  checkpoint mantém documento/acervo/foro separados. Duas passagens e fim continuam obrigatórios.
  Execução permanece parcial; `tjsp_ultima_completa_em` não avança. Conclusão válida do foro
  atualiza somente a data de relação válida, com alcance exibido. Fora do corte não há nova
  consulta por foro; não há fan-out para705 códigos.
- [x] Sobreposição geral/foro usa o mesmo acervo `cpopg` na descoberta, com foro na evidência:
  não duplica capa, vínculo ou descoberta. Primeira leitura desse recorte tem baseline próprio;
  retomadas não reservam outra franquia. Cancelamento é relido antes de cada página e antes da
  persistência. Falha entre descoberta e checkpoint reverte ambos e retém a página anterior.
  Recuperação durável39ff4d95, TTL900 e fila global preservados.
- [x] **134 testes/751 asserções**, Pint em seis PHP; fontes/cobrança/transportes interceptados,
  banco `oficialdata_test`. Inclui orçamento1/3, reserva real única de franquia, sobreposição,
  falha filtrada, checkpoint antigo/cancelamento e rollback transacional. Regressão de12 arquivos
  em `validacao/motor-foro506-20261018-final-junit.xml`. Chromium:1440/1024/390/320, claro/escuro,
  alcance parcial, contraste, alternância e interações; revisão visual desktop/celular dos dois
  temas em `ui-foro506-20261018/`. Motor automático em produção não homologado: gates e delta
  continuam ausentes/desligados; provas de persistência são isoladas/simuladas.
  Emissor JUnit truncou um nome de dataset no meio de UTF-8; bruto preservado e cópia
  `motor-foro506-20261018-final-junit-utf8.xml` normalizada, contadores/resultados idênticos,
  auditados em `validacao/motor-foro506-validacao-20261018.json`.
- [x] **Limites preservados sem consultas novas:** foro53 continua1000/75 observados, sem
  refinamento oficial combinável encontrado; INSS/Câmaras permanece terminal parcial42 leituras,
  493/495 distintos, união496. Domínio705 mistura órgãos e históricos; não serve de lista
  exaustiva de partições. Próxima investigação só com mecanismo oficial adicional ou outro
  recorte ainda não medido e orçamento definido; não reabrir essas execuções para buscar verde.

**eproc público — lote preparado offline, sem autorização de R$1 e sem execução.**
`validacao/homologacao-cnj-lote-preparado-20261018.json` fixa seis slots (SP repetido duas vezes,
dois controlesTJSP e doisTUR acima), confere quatro hashes de evidências e limita a6 consultas,
2/instância,6 tarefas solver,24 requisições à origem (formulário/POST/redirects, até4 por slot),
até12 polls por tarefa (78 chamadas máximas à API do solver, incluindo criação), sem retries,
fichas extras, teor de eventos ou downloads. Dez milhões de bytes residenciais no lote incluem
os dois sentidos, cabeçalhos, TLS/CONNECT, redirects **e o tráfego remoto do solver**. Um contador
de corpo/Content-Length no PHP não garante esse limite. Falta executor com reservas duráveis
antes da rede e limitador testado que cubra todo esse egresso, ou quota rígida equivalente na
origem de cobrança; sem isso o lote deve recusar execução. O manifesto não implementa esse corte.
Script offline em `validacao/preparar-lote-cnj-20261018.py`, sem cliente HTTP.

Dependências separadas: **aceite expresso US$0,10/R$1,00**, tarifa/saldo/câmbio compatíveis e
autorização institucional permitirão medir respostas positivas da unificada nas três instâncias,
gasto/bytes e recusas. **Perfil processual legítimo com permissões SP/EF/TJSP e autorização de
automação**, ainda indisponível, permitirá medir descoberta CPF/CNPJ, paginação, identidade,
renovação/2FA e alcance documental. Lote público não resolve essa segunda dependência; sessão
de certidões e OAB pessoal continuam excluídas. Sem aprovação de gasto, recarga ou contratação.

**pcntl — deploy/reversão preparados, não executados.**
`deployment/compose.worker-pcntl.yml` exige imagem explícita, só sobrepõe `worker.image` e é
usado apenas com `-f` explícito; não definir `COMPOSE_FILE` persistente. `compose config`
comparou promoção/reversão: app, scheduler, worker-api, filas, comandos, mounts, ambiente e
política de restart permanecem idênticos. Sem imagem a preparação falha fechada.
`validacao/compose-pcntl-preparado-20261018.json`. Imagens locais conferidas por digest:

| Papel | Imagem imutável |
|---|---|
| Candidata ensaiada | `oficialdata@sha256:43886072a472b52f06da58b7f9247ecfb7015945335f599ab8ba416934a042a4` |
| Reversão | `felipedaige/oficialdata@sha256:b84b16a3ad065d6a943993c945280fbf35b36c91ed1b654fd7de60a503edeeed` |

Antes de eventual promoção autorizada: conferir digests/três réplicas e comparar configuração
efetiva/cache da candidata com cada worker vigente. Organizar janela sem produtores e sem
jobs pendentes/reservados nas filas desses workers. A imagem antiga não tem pcntl: SIGTERM ou
prazo do Docker não comprovam drenagem graciosa. Não parar job em curso, purgar/reservar/recriar
jobs ou usar `queue:restart` global. Preparação identificou jobs de900s e
`ProcessarFilaCreditoJob::timeout=10800`, despachado na default, versus retry_after1000: timeout
do job prevalece sobre600 do worker. Exige decisão própria de isolamento/fatiamento e validação
antes de promoção geral; não aumentar retry_after global para acomodar esse caso. A imagem
inteira não está homologada por um ensaio TJSP de600s.

Comando **somente preparado**, após critérios acima e autorização de deploy; usar digest da
candidata em `TJSP_WORKER_IMAGE` na promoção e o da reversão na volta:

```bash
TJSP_WORKER_IMAGE='<digest da tabela>' docker compose -f docker-compose.yml -f deployment/compose.worker-pcntl.yml --profile worker up -d --no-deps --no-build --pull never --scale worker=3 worker
```

Após promoção: conferir imagem/pcntl/restart/queues/retry_after1000 por worker; observar timeout
e recuperação em canário isolado com fontes/cobrança/transportes interceptados antes de qualquer
liberação TJSP. Reverter na mesma janela drenada se sinal/reinício/fila divergirem; reversão
retorna à limitação conhecida sem pcntl. Não tocar app/scheduler/sessão eproc. Os três workers
atuais continuam na imagem original, `running`, restart `unless-stopped`, contador9.

**Produção/piloto conferidos:** em18/10 às08h48 SP, cache de configuração de17/10 não contém
as três chaves TJSP; chamadas com defaultfalse mantêm motor/alertas/conferência efetivamente
desligados. Inspeção sem cache leu três false dos arquivos; nenhum cache limpo/reescrito.
retry_after1000, pcntl ausente e tabela `vigilancia_execucoes` ausente em produção.
Às08h45 SP,19/20 ainda futuros/sem reserva; baseline18 manteve hash
`bae71c880296eb291dc7d1ee04eb638045f8f89ab9526b56fc0143eece9a0cb0`.
Agenda09h35 SP intacta. Ler `storage/app/private/tjsp-piloto-20261018/<data>/observacao.json`
e estado/tentativa após19 e20; **não executar o comando para conferir ou repetir reserva**.
Prova em `validacao/piloto-motor-foro506-20261018.json`; resultados futuros continuam pendentes,
sem homologação documental ou promessa de cobertura/preço.

Log18/10/2026 — Foro506 integrado430×2 e retomada real conferidos, motor automático parcial
implementado/testado; limites53/INSS preservados, lote eproc e promoção/reversão pcntl preparados.
Próximos passos: testar limitador abrangente sem gasto, obter acesso/autorização, resolver
pré-condições da promoção e conferir19/20. Objetivo aberto, sem gates/DDL/deploy/gasto/mensagem.

Separar e-SAJ, eproc por sessão, índice nominal de distribuições e certidões. Índice diário não é todo o acervo antigo; migração pode conservar o CNJ e congelar o histórico no sistema antigo. Não usar a OAB pessoal do Felipe. Decisão de unificar cards é de produto, não autorização para alterar a UI nesta organização.

**Prioridade de 17/10/2026:** executar o [plano de descoberta e vigilância TJSP](#plano-de-descoberta-e-vigilância-tjsp--17102026), solicitado após demanda por três CPFs e três CNPJs. Planejamento revisado com Astra; implementação do lote1 em andamento acima, homologação integral pendente. As frentes MT/GO e suas pendências continuam nas respectivas fichas.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [certidoes-distribuicao-tjsp.md](../../verticais/advocacia/certidoes-distribuicao-tjsp.md) (contexto datado; pode ser documento local não versionado).
- [trocas-de-card-tjmg-tjsp.md](../../produtos/monitoramento-processos/trocas-de-card-tjmg-tjsp.md) (contexto datado; pode ser documento local não versionado).
- [eproc-distribuicao-tjsp.md](../../produtos/monitoramento-processos/eproc-distribuicao-tjsp.md) (contexto datado; pode ser documento local não versionado).
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-12-21 — Agente do TJSP corrigido na conferência e na aba do vigia. Prova pública até o Login Único a R$ 0 e retorno simulado em HTTPS local.
- 2026-11-24 — Prazo das certidões criminais (SAJ e eproc, comercial e `_direta`) medido em `certidao_pedidos`: SAJ 3, 6, 30 e 61 min (2 de CPF), eproc 1 e 1 min. O card trocou "alguns dias úteis" (prazo publicado pelo tribunal) por "minutos, no máximo algumas horas" (`CatalogoFontesAvulsas::PRAZO_DUAS_ETAPAS_MEDIDO`). Cível direta (até 90 h) e `certidao_tjsp_direta` (147 h) seguem no genérico.
- 2026-11-24 — Certidões eproc por CPF (caminho próprio): pedem "somente com CPF", sem as caixas `*_nao_tem` (em mãe e pai elas declaram que o genitor não existe no registro civil) e sem endereço; a criminal exige mãe e nascimento (`requisitos_pf.certidao_tjsp_criminal_eproc`). Prova no CPF do dono, pedido 3221003, Negativa ([ledger](smokes.md)). A API `certidao-tjsp-civel` e as outras linhas de chave `_direta` voltavam `602` "indisponível" na matriz: corrigido.
- 2026-11-24 — Criminal eproc por CPF provada: pedido 3233867 no CPF do dono, com mãe e nascimento, NADA CONSTAR e PDF sem filiação. O texto soma o SEEU (o PDF de CNPJ de 09/2026 não somava) e quebra "em nome de" no meio; o leitor devolvia INDETERMINADO e foi corrigido (`CertidaoEprocDocumento`, [ledger](smokes.md)).
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.

## Sessão de certidões eproc no vigia compartilhado — 15/10/2026

- [x] Auditoria de sessão/sinais e correção do monitor/contrato, preservando gates.

O comando existente */20 agora relata por tribunal ao mesmo vigia (silêncio em 35min), distinguindo falha técnica e sessão expirada. Jar e prazo declarados atuais preservados; ausência inicial de sessão não inscreve integração artificial. Nenhuma certidão ou processo novo consultado.

Ver [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026).

Log 15/10/2026: sessão de certidões eproc no vigia compartilhado revisado com implementação e produção; evidências e limites no ledger do órgão.

## Plano de descoberta e vigilância TJSP — 17/10/2026

**Estado: execução em andamento; ver implementação acima. Nenhuma cobertura integral nova homologada.** Objetivo: descobrir ações
novas envolvendo CPF/CNPJ e acompanhar os processos encontrados nos acervos públicos do TJSP,
com identidade, polo, origem, grau, alcance e falhas comprováveis. Oferta especificamente de
ações **contra** a parte exige vínculo ao polo passivo; encontrar nome ou criar linha no nosso
banco não prova identidade nem distribuição posterior à contratação.

### Ponto de partida verificado

- [x] Código, configuração em execução, rotas da vigilância e artefatos de testes localizados.
  Inspeção somente de leitura, sem nova consulta processual/solver, contratação ou mensagem.
- [x] `EsajProvider::porNumeroNoEproc()` já implementa consulta por CNJ pela unificada. A
  configuração `consulta_unificada.instancias` continha só `primeiro-grau => SP` (atualizado
  em20/10: `segundo-grau => TJSP` com host próprio em `urls`; turmas saem pela instância `SP`).
- [x] `tetoDaRelacao()` em produção: e-SAJ 1º grau **1.000**; 2º grau **null** (= não medido,
  não significa ilimitado). A vigilância lê uma página por rodada; a relação tem 25 itens/página.
- [x] `comColegioRecursal()` mistura `cposgcr` somente à página 1 de `cposg`; não percorre as
  páginas seguintes do Colégio. Falha da porta secundária pode desaparecer no sucesso principal.
- [x] `IndiceDistribuicaoProvider` consulta igualdade de nome normalizado, mistura graus e limita
  2.000 resultados sem continuação nem declaração do truncamento. `min(dia_lista)` não prova
  ausência de buracos entre datas. Listas recentes dos dois graus chegaram em 17/10, relativas
  a 16/10; isso não homologa a continuidade histórica nem a identidade dos achados.
- [x] `VigilanciaPartes::consultar()` converte todo desfecho diferente de `sucesso` em `null`;
  a saída antecipada de SP impede o complemento eproc quando o principal falha ou vem vazio.
  A seleção `user_id + id > fronteira` não delimita os processos desta execução/parte;
  os alertas usam “contra” sem filtro geral de polo passivo.
- [x] O índice nominal confirma PJ por razão social igual, sem CNPJ integral, e CPF coincidente
  por prefixo permanece provável. O job de conferência precisa rever status/grau da vigilância
  e fronteira temporal; consulta por número não resolve sozinha descoberta nem identidade.
- [x] A persistência deduplica processo por conta/CNJ e conserva cliente/participante na capa;
  isso não basta para descobrir separadamente o vínculo de dois documentos no mesmo processo.
  `documento_nao_indexado` chega como `sucesso` de transporte e também precisa de tratamento
  semântico explícito na vigilância.

**Correção documental:** não afirmar que “o eproc TJSP não permite pesquisa por CPF/CNPJ”. A
[FAQ oficial](https://portal.tjsp.jus.br/eproc/Duvidas/Duvida?id=12&pagina=3) descreve filtros
avançados, e o [manual de 26/01/2026](https://www.tjsp.jus.br/Download/EPROC/ManuaisPublicoExterno/1.5-EPROC-ADV-EXTERNO-TJSP-Como-consultar-processos_26.01.2026.pdf)
documenta CNJ público (p.3–4) e pesquisa documental em contexto logado (p.9). Isso não prova
que todos os filtros funcionem anonimamente em cada host/grau hoje. A integração atual de
vigilância usa o índice nominal; os acessos documentais precisam de medição por perfil.

### Fase 1 — medir os contratos e o alcance

- [ ] Matriz separada: e-SAJ `cpopg`, `cposg`, `cposgcr`; eproc 1º, 2º e turmas. Por acervo,
  registrar CNJ, CPF/CNPJ, filtros, identidade publicada, polo, paginação, sigilo e acesso exigido.
  Não mudar cards, chaves comerciais, preços ou demais tribunais para organizar a matriz.
- [ ] No e-SAJ 2º grau, medir **Câmaras e Colégio separadamente**, com pelo menos dois controles
  positivos independentes de alto volume, PF positivo e documento iniciado em zero. Capturar
  primeira/intermediária/última/página além do fim, total declarado, CNJs únicos, repetidos,
  ordenação e estabilidade numa segunda passagem. Reaproveitar controles conhecidos das provas,
  sem inferir inexistência a partir de um alvo vazio.
- [ ] Só configurar teto numérico por acervo quando a medição o demonstrar. Se não atingir um
  teto na amostra, registrar “não observado nesta medição”, sem inventar limite nem ilimitado.
  Revalidar também o teto 1º grau e medir filtros oficiais que possam dividir relação truncada.
- [ ] Medir eproc por CNJ com controles positivos próprios de cada instância e um migrado,
  verificando capa, grau, partes, eventos recentes, paginação, documentos, sigilo e falha de
  captcha. Ampliar configuração para 2º/turmas somente depois dessas respostas reais.
- [ ] Medir a pesquisa avançada CPF/CNPJ em cada grau: anônima primeiro; depois, se exigido,
  conta legitimamente habilitada para a integração. Não usar OAB pessoal do Felipe nem sessão
  de certidões como se autorizasse pesquisa processual. Registrar host, formulário, parâmetros,
  permissão, renovação/expiração e se a resposta efetivamente vincula o documento ao processo.
  Acesso não disponível é dependência explícita; alternativa é contrato/API oficial comprovado.

**Provas:** registrar alvos/resultado/custo no [ledger TJSP](smokes.md), HTML/JSON sanitizados e
comparações em `assets-privados/`, sem segredos. `esaj:smoke` existe para consulta por número,
mas pode consumir solver; sondas documentais e de enumeração precisam de execução que preserve
as respostas sem contratar vigilância nem debitar cliente. Orçamento/teto de solver e proxy
devem acompanhar o lote de homologação; nenhuma chamada paga de descoberta foi feita neste plano.

### Fase 2 — fortalecer descoberta e-SAJ

- [ ] Separar total/páginas/cursor/resultado de `cposg` e `cposgcr`; enumerar ambos de forma
  independente, com retomada e deduplicação. Não anunciar a soma de duas relações como se a
  paginação de uma percorresse a outra. Falha secundária mantém resultado parcial explícito.
- [ ] Separar descoberta de números (`somente_relacao`, já existente) da abertura das fichas.
  Fazer passagem integral inicial e ciclos posteriores com checkpoints, trava por portal,
  orçamento por execução e retomada. Um ciclo com páginas pendentes não recebe selo de completo.
- [ ] Detectar repetição/mudança de ordenação e totais durante a passagem; reconciliar conjuntos
  em segunda leitura. Usar janelas sobrepostas apenas se os filtros da origem forem medidos.
  Teto da origem não se resolve aumentando timeout ou limite local: precisa de partição
  comprovada ou outra origem; até lá o acervo permanece parcial.
- [ ] Rever documento iniciado em zero e `documento_nao_indexado`, `aplicavelPara()` e caminho
  da vigilância: índice incapaz de responder não pode resultar em “nada consta” ou rodada boa.

### Fase 3 — descoberta eproc documental e leitura por número

- [ ] Integrar pesquisa documental comprovada, percorrer todas as páginas e guardar evidência
  do vínculo documento–CNJ. Ficha por CNJ enriquece cada descoberta e acompanha migração/recurso;
  uma capacidade não substitui a outra. Confirmar inteiro teor por chave somente com chave
  válida autorizada e smoke positivo; o caminho opcional atual permanece beta até a prova.
- [ ] Preservar o índice de distribuições como captura complementar. Dar continuação aos
  resultados nominais, declarar truncamento, separar graus e registrar por dia/grau lista
  prevista, coleta, contagem da origem, contagem gravada, divergência e necessidade de recoleta.
  Reconciliar lançamentos tardios e interrupção entre blocos de gravação do coletor: dados
  parcialmente persistidos não tornam o dia completo. Primeira/última data disponíveis não
  provam dias intermediários.
- [ ] Nome igual é candidato, inclusive para PJ. Documento mascarado é indício, não confirmação
  integral. Priorizar o vínculo da consulta documental; sem prova suficiente, manter pendente
  de conferência e não emitir alerta afirmativo de ação contra aquele documento.

### Fase 4 — execução e alerta confiáveis

- [ ] Consultar acervos independentes mesmo quando outro vier vazio/falhar; persistir desfechos
  distintos: negativo válido, positivo, parcial, indisponível, identidade pendente e erro.
  Separar última tentativa, última conclusão válida e última conclusão de todos os acervos.
  Falha não renova indicador de cobertura nem permite afirmar ausência de novidades.
- [ ] Vincular descobertas à execução, parte, acervo/grau e fonte; eliminar comparação global
  de IDs para alertas. Cobrir duas varreduras simultâneas da mesma conta sem troca de clientes.
- [ ] Representar vínculo processo × documento com evidência e data próprias; reaproveitar a
  relação de vínculos existente se comportar esse contrato. Dois dos seis alvos no mesmo CNJ
  precisam de vínculos e avaliação de alerta próprios, sem duplicar o processo nem depender de
  ele ser novo para toda a conta. Separar a pasta de apresentação da identidade de todas as partes.
- [ ] Fazer linha de base inicial; distinguir distribuição posterior, processo antigo descoberto
  depois, migração e recurso. Preservar CNJ/identidade e descrever cada evento corretamente,
  sem chamar recurso ou histórico de nova ação de conhecimento.
- [ ] Classificar polo com evidência do processo. Autor, réu, recorrente e recorrido não são
  equivalentes; em recurso, não inferir posição na ação original. Alerta “contra” só com
  identidade e posição compatíveis; demais casos devem informar envolvimento/incerteza.
- [ ] Rever o job nominal para respeitar vigilância ativa, grau coberto, cancelamento, pausas,
  data real de início e deduplicação por evento/parte. Mensagem externa só em cenário de teste
  autorizado; validar primeiro o registro local e os destinatários sem disparos.

### Fase 5 — homologação e liberação

- [ ] Regressões com capturas reais e rede bloqueada: paginação separada dos acervos, corte1000,
  corte2000 nominal, zeros iniciais, vazio/falha de cada porta, homônimos, PJ por nome,
  suspensão/expiração, cancelamento, polos, migração, baseline, dois alvos no mesmo CNJ e
  concorrência entre partes.
- [ ] Homologação real ponta a ponta em ambiente isolado com controles autorizados PF/PJ e
  todas as instâncias: comparar conjunto de CNJs com pesquisa manual, repetir execução sem
  duplicar, interromper/retomar e verificar que nenhum acervo parcial aparece como concluído.
  Passar testes não prova contrato externo; uma amostra positiva não prova cobertura universal.
- [ ] Piloto recorrente com linha de base e pelo menos dois ciclos completos, incluindo
  descoberta nova, fila, recuperação de falha, identidade e alerta. Definir meta de atraso
  somente após medir publicação → coleta → validação → aviso e capacidade de recuperação.
- [ ] Se houver mudança de tela/estados, revisão desktop/celular claro/escuro; resultado vazio
  precisa exibir data/escopo verificado, e erro/parcial não pode parecer “sem novas ações”.
- [ ] Atualizar ficha, contratos e ledger do TJSP no mesmo commit de cada entrega; mudanças
  no motor referenciam esta ficha sem duplicar cobertura. Editar migrations existentes se houver
  necessidade comprovada de estado persistido, atualizar schema e planejar delta de produção;
  não criar migration nova nem aplicar DDL como parte deste planejamento.

**Critério comercial:** “completo” precisa referir-se ao recorte de acervos públicos e acessos
efetivamente homologados, com situação observável de cada ciclo. Sigilo, índice incompleto ou
ausência de vínculo documental não admitem garantia de todas as ações. Oferta de “SP” também
precisa esclarecer se inclui apenas TJSP ou Justiça Federal/Trabalhista: TRF3, TRT2 e TRT15 são
frentes separadas. Brasil inteiro exige a mesma matriz por tribunal; não herda homologação de SP.
Nenhuma mensagem comercial nova foi autorizada como consequência automática deste plano.

Log 17/10/2026 — Plano de descoberta/vigilância TJSP revisado com Astra: teto e-SAJ 2º/Colégio,
eproc CNJ/documento, enumeração, identidade/polo e falhas; somente inspeção local e documentação
oficial, sem nova consulta paga, alteração de configuração ou envio ao contato.

### Execução em outro agente — instruções para colar

Executar os três lotes **sequencialmente no mesmo agente**, relendo este arquivo entre eles.
Não executar os lotes em agentes simultâneos: compartilham provider, persistência e vigilância.
Os prompts abaixo autorizam o trabalho técnico descrito, não gasto de descoberta, contato
com cliente, uso de OAB pessoal, emissão de certidão ou alteração comercial. A primeira etapa
deve avançar também quando depender de acesso/custo externo para alguma medição.

**Lote 1 — e-SAJ e execução confiável**

```text
Trabalhe em /var/www/html. Execute o lote 1 do plano de descoberta/vigilância TJSP,
em docs/provedores/tjsp/README.md, até implementação e validação do que não depender
de acesso externo ainda indisponível. Não entregue apenas outro plano.

Contexto: cliente quer descobrir ações novas contra 3 CPFs e 3 CNPJs, principalmente
SP. A revisão técnica com Astra está no plano. Primeiro leia AGENTS.md, CLAUDE.md,
docs/README.md, índice judicial por estado e ficha/contratos TJSP. Verifique código,
rotas, config efetiva e estado real; pendência no doc não prova ausência no código.

Esta working tree é produção e recebe edições simultâneas. Inspecione git diff;
edite só trechos próprios, nunca restaure/regrave arquivo inteiro ou use stash/reset
para limpar. Não toque vendor nem crie migration nova. Se precisar persistir estado,
avalie estruturas existentes e edite migration existente com schema/documentação;
prepare delta idempotente e conferência antes de aplicar qualquer DDL em produção.
Não faça deploy/restart/recreate ou flush global de cache como rotina de testes.
Commits devem conter só hunks próprios, com índice temporário se houver arquivo
compartilhado; não inclua alterações alheias em commit por caminho.

Escopo deste lote:
1. Medir cpopg/cposg/cposgcr e alcance do 2º grau com controles positivos conhecidos,
   incluindo zeros iniciais, duas partes grandes e páginas até/além do fim. Salvar
   evidência sanitizada e custos. Só configurar teto realmente demonstrado, por
   acervo; null não é ilimitado. Não herdar1000 do1º para2º.
2. Paginar Câmaras e Colégio Recursal independentemente, com retomada, deduplicação,
   orçamento e detecção de relação instável/truncada. Separar descoberta de números
   e leitura das fichas; não simplesmente aumentar limite de chamadas da rodada.
3. Corrigir desfechos da vigilância: vazio válido, documento não indexado, parcial,
   falha e indisponibilidade; aplicar elegibilidade e manter consulta aos outros
   acervos mesmo quando o principal vier vazio/falhar. Registrar última tentativa
   separada de conclusão válida/completa. HTTP200 não garante sucesso semântico.
4. Alertas por execução e vínculo processo×documento, sem comparar IDs globais da
   conta. Dois alvos no mesmo CNJ precisam de vínculos próprios; verificar relação
   existente antes de criar outra estrutura. Separar distribuição nova de histórico
   descoberto depois, migração e recurso. Só dizer contra com identidade e polo
   comprovados; não inferir réu original de recorrente/recorrido.

Artisan dentro dos containers; testes em oficialdata-app-test-1, confirmando ANTES
que DB é de teste e que chamadas reais/notificações estão bloqueadas. Nunca limpar
banco de produção. Cobrir falhas de cada porta, paginação independente, zeros,
limites, retomada, concorrência e dois alvos no mesmo CNJ, sem reescrever testes só
para concordarem com implementação defeituosa. Mudou UI: navegador desktop/celular
claro/escuro, conforme AGENTS.md. Não alterar cards/fontes, preços ou cobertura de
outros tribunais. Revisar regressões dos consumidores compartilhados.

Não enviar WhatsApp/e-mail/Telegram nem cadastrar os seis documentos do cliente:
eles ainda não foram fornecidos/autorizados para teste. Não usar OAB pessoal.
Reaproveite evidências/fixtures e consultas gratuitas de leitura com carga moderada.
Não execute descoberta paga, solver ou proxy tarifado sem autorização específica
existente para esta etapa. Se necessário, prepare comando, alvo legítimo, estimativa
e teto de gasto; peça só essa dependência e continue as partes independentes.

Atualize ficha TJSP, contratos/ledger, README do motor/produto quando alterado e a
mesma linha de backlog, sem novo arquivo de handoff ou memória paralela. Conclua
com commits próprios, testes, medições, pendências e instrução concreta do lote2.
Não marque cobertura ampliada por testes simulados nem encerre tarefas dependentes.
```

**Lote 2 — eproc e complemento de distribuições**

```text
Continue o projeto TJSP em /var/www/html; releia AGENTS.md e a ficha canônica
docs/provedores/tjsp/README.md e confira o resultado real do lote1. As regras de
produção compartilhada, custos, dados de teste, commits e comunicação do lote1
continuam. Execute este lote até implementação/validação; não fique apenas no plano.

1. Homologue consulta eproc por CNJ no1º,2º e turmas, inclusive migrado, capa, partes,
   eventos recentes, paginação e sigilo. EsajProvider já tem porNumeroNoEproc; só
   primeiro-grau=>SP estava configurado. TJSP/TUR só entram com contrato real medido.
2. Investigue consulta avançada por CPF/CNPJ com controles positivos PF/PJ por grau.
   A documentação oficial está linkada na ficha. Meça acesso anônimo e, se exigir,
   acesso legitimamente autenticado. Não confunda a limitação da unificada por CNJ
   com inexistência de busca documental; não reutilize sessão de certidões ou OAB
   pessoal como permissão processual. Se faltar acesso, apresente a dependência
   concreta e continue trabalho independente; não invente contrato com mocks.
3. Integre descoberta documental comprovada com paginação, estado, identidade e
   retomada ao motor. Consulta por número acompanha um conhecido, não descobre
   sozinha ações desconhecidas. Chave de acesso só deixa beta após prova válida.
4. Corrija índice nominal: limite2000 não declarado, continuação determinística,
   graus e calendário de completude dia×grau. Gravação parcial em blocos não pode
   marcar dia completo. Reconcilie atrasados e falhas sem reconstrução massiva
   desnecessária. Nome/razão social iguais são candidatos; prefixo de CPF não
   confirma identidade. Use prova documental ou conferência explícita registrada.
5. Integre alertas respeitando vigilância ativa, grau, pausas, cancelamento durante
   a fila, baseline e vínculo/execução. Não enviar aviso afirmativo contra um
   documento quando identidade/polo estiverem pendentes.

Teste com rede bloqueada e banco isolado; depois faça as medições reais autorizadas,
registrando separadamente provas reais e simuladas. Preserve chaves comerciais e
outros tribunais. Atualize ficha/contratos/ledger e linha existente do backlog no
mesmo commit dos hunks próprios. Entregue capacidade comprovada por instância,
custos, dependências ainda abertas e passagem concreta ao lote3.
```

**Lote 3 — auditoria final e homologação recorrente**

```text
Continue o TJSP em /var/www/html. Releia AGENTS.md e o plano atualizado em
docs/provedores/tjsp/README.md. Audite os artefatos entregues nos lotes1/2 e feche
falhas encontradas, preservando alterações de outras sessões. Mesmas restrições de
produção, orçamento, identidade, notificações, migrações e commits dos lotes anteriores.

Não aceitar checklist de implementação como homologação. Compare conjunto de CNJs
com referência manual por acervo/grau em controles autorizados PF/PJ, incluindo
mais de uma página, corte real, zeros iniciais, homônimos, dois alvos no mesmo CNJ,
autor/réu, migração/recurso e processo antigo encontrado depois. Prove cadeia
descoberta→identidade→vínculo→ficha→alerta e repetição sem duplicar. Teste interrupção,
retomada, sessão expirada, falha de cada fonte e coleta parcial/atrasada; parcial
nunca vira nada consta ou cobertura concluída. Validar destinatários com transportes
interceptados; envio real depende de autorização explícita ao alvo de teste.

Faça piloto recorrente isolado: linha de base e pelo menos dois ciclos observados,
com controles novos reais quando disponíveis. Não fabrique nova distribuição nem
chame replay de prova de detecção ao vivo. Se depender de tempo/acesso/orçamento,
deixe medição e próxima observação programadas de forma segura, registre a pendência
e reporte implementação pronta/homologação pendente; não marque entrega completa.
Meça atraso publicação→coleta→conferência→aviso e custo/capacidade antes de sugerir
frequência e preço para seis documentos. Não altere a tabela comercial nesta auditoria.

Se houver UI alterada, valide navegador desktop/celular nos temas claro/escuro.
Conclua na ficha TJSP e ledger com matriz aprovado/parcial/bloqueado por capacidade,
testes e provas reais, custo observado e limites. Atualize a linha existente do
backlog e índice judicial sem apagar pendências de MT/GO. Não crie relatório/handoff
paralelo. Apresente proposta objetiva de escopo vendável para posterior aprovação;
não envie ao Germano. TJSP não inclui automaticamente TRF3/TRT2/TRT15 nem Brasil todo.
```

Log 17/10/2026 — Preparados três prompts sequenciais para execução em outro agente;
nenhuma implementação, medição paga ou autorização comercial adicional nesta preparação.
