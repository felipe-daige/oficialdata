---
status: em-andamento
atualizado: 2026-12-21
owner: OficialData
tags: [provedor, evidencias, sefaz-rs]
---

# SEFAZ-RS / SVRS — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

As provas existentes permanecem nos contratos específicos deste diretório ou no ledger do
intermediário. Não há smoke positivo novo nesta reorganização; ausência de ledger próprio
não autoriza afirmar que o serviço nunca foi testado.

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.

## 2026-10-15 — Auditoria de sessão e intervenção

Consulta da página de entrada, sem submeter documento: origem devolveu `/Erro/NivelGovBrInsuficiente`. Detector agora relata `ACESSO_RECUSADO`, separado de sessão ausente e de lista vazia. Atendente tem batimento, mas isso não corrige o nível de autorização. Operador precisa conferir nível/acesso na origem.

Infraestrutura e testes simulados na [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026). Evidência sanitizada em `assets-privados/auditoria-fontes-proprias-20261015/`. Custo novo de consulta/solver/custas: R$ 0; sem emissão, envio externo de teste ou alteração comercial. Observação de sinais não é homologação integral.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/auditoria-fontes-proprias-20261015` → `storage/app/arquivo-assets-20261015/historico-referencia/auditoria-fontes-proprias-20261015`.

## 2026-10-15 23:08–23:11 BRT — Recuperação CCC após login humano

- Operador refez login gov.br e informou conta ouro. Página antiga de recusa exige prata ou superior; sem exposição de dados da conta.
- Às 02:08:15 UTC de 16/10, GET `/NFE/CCC` em aba temporária confirmou os campos `CodUf`, `CodInscrMf` e botão `BtnPesquisarCodInscrMf`. Aba temporária fechada; abas anteriores preservadas. Nenhum documento submetido.
- Monitor próprio `ccc=VIVO` desde 01:41:18 UTC; sinal recente às 02:04:52 UTC. O atendente ainda relatava `EXPIRADA`, embora o formulário estivesse acessível: bloqueio circular no retorno do login.
- Correção: atendente reaproveita o sinal específico e recente do monitor, sem sondagem paralela. Processo CCC ocioso atualizado após conferir PID e ausência de `.atendendo`; navegador/container intocados. Às 02:10:22 e 02:10:53 UTC ambos os status do atendente eram `VIVA`; Laravel confirmou `atendenteVivo()` e fonte `pronta()` verdadeiros.
- Validação simulada: 9 casos CCC (queda/recuperação, frescor, isolamento por fonte e precedência) + 16 manter + 16 encadear aprovados. Sintaxe Node aprovada.
- Custo de origem/solver/custas: R$ 0. Sem emissão, consulta por CPF/CNPJ ou mensagem externa de teste. Abertura/reutilização comprovadas; consulta integral e renovação após expiração real não retestadas.

## 2026-10-16 00:14–00:16 BRT — Consulta CCC real após login humano

- Autorização: operador pediu consulta e teste. Alvo empresarial já homologado: CNPJ `61301776000136`, UF SP. Sem alvo pessoal.
- Primeira consulta via `CccConsultaService::consultar`: 03:14:39 UTC, `sucesso`, 4,04s, IE correta `105506330112`, mas parser também incorporou linhas aninhadas de detalhes/histórico.
- Correção validada na mesma resposta aberta: `ListaContribuintes`, cabeçalho e linhas diretas de oito células; um único contribuinte. Contrato/linha desconhecidos retornam erro. Somente atendente ocioso atualizado, com PID e fila conferidos; navegador, abas e containers preservados.
- Repetição do mesmo alvo pelo fluxo real completo às 03:16:51 UTC: `sucesso`, 3,52s, exatamente um registro: SP, IE `105506330112`, IE Normal, Habilitado, NFe; mensagem nula.
- Testes: 11 Node CCC e 11 PHP `CccInscricaoEstadualFonteTest` (49 asserções) aprovados; sintaxe Node e diff sem erros.
- Duas consultas gratuitas, R$ 0 de origem/solver/custas; sem emissão, cobrança, envio externo de teste ou alteração de oferta/gates. Smoke comprova este alvo SP/CNPJ; CPF, outras UFs e renovação após expiração real não medidos.

## 2026-10-19 — gate local de sessões/processos

Vigia ligado ao breaker conforme [ficha](README.md#sessões-e-processos-bloqueiam-a-venda--19102026). Testes isolados de vigia/breaker: 90 aprovados, 205 asserções, notificações simuladas. Preserva decisão manual, queda por voto e revenda. Sem consulta externa, emissão, solver, cobrança ou estorno; custo novo R$ 0. Valida bloqueio local, não homologação integral da origem.

## 2026-10-19 — CSF (CND estadual) no portal público

Quatro pedidos à mão em `CertidaoSitFiscalSolic_result.aspx` (ALTCHA resolvido localmente), autorizados pelo operador, para os CNPJs do incidente Gabriel: matriz `04648053000174` e filial `04648053000689`. Primeira rodada: "CERTIDÃO EM PROCESSAMENTO" nos dois; segunda, minutos depois: "Certidões positivas ou positivas com efeito de negativa disponíveis apenas para o sujeito da certidão". Contrato e desfechos em [certidao-situacao-fiscal.md](certidao-situacao-fiscal.md). Custo R$ 0 (sem InfoSimples, sem solver pago); sem cobrança, estorno ou alteração de gate. Depois, com autorização do operador, 2 pedidos com o CNPJ da própria OficialData (`63112970000107`): a resposta veio direto como `application/pdf`, CERTIDAO NEGATIVA nº 42461051, válida até 17/12/2026 (os dois pedidos devolveram o mesmo arquivo).

## 2026-10-20 — supervisão CCC retomada

Relato SEM_CHROME aceito pelo Laravel às15:09UTC; perfil govbr fechado e atendente parado. Sem nova consulta, login, solver ou cobrança. CustoR$0. Valida monitoramento, não recuperação comercial.


## Infraestrutura central — 20/10/2026, retomada noturna

Leitura real CCC em23:56UTC: redirecionamento para sso.acesso.gov.br. Atendente retomado, heartbeat EXPIRADA em21/10 00:01UTC (20/10 BRT); nenhuma consulta cadastral executada. Perfil original fechado preservado; cópia em volume persistente.
Contrato, limites e rollback: [serviço central](../../plataforma/rpa/contrato-sessoes.md). Sem emissão, solver, pagamento ou alteração comercial.


Log 21/10/2026 — CCC: reserva central de processo/aba ativada no atendente ocioso, fila vazia, Chrome preservado. 34 testes aprovados (11 CCC); heartbeat novo DESCONHECIDA, sem consulta externa e sem declaração de recuperação comercial. Backup e rollback em docs/plataforma/rpa/contrato-sessoes.md, seção Adoção consentida e reserva legada.


Log 21/10/2026 — CCC preparado para login humano em rpa-humano-ccc, volume rpa-perfil-ccc, rede própria172.17.0.3 e limites1CPU/1GiB. Chrome sem CDP, entrada oficial /NFE/CCC, VNC5905 temporário restrito ao IP autorizado com expiração15min. Atendente produtivo preservado EXPIRADA, fila vazia. Login, integração e consulta real ainda pendentes; sem reativação comercial.


Log 21/10/2026 — CCC isolado: login confirmado visualmente em /NFE/CCC com identificação autenticada e formulário de consulta. Usuário habilitou depuração; núcleo compartilhado instalado no rpa-humano-ccc com catálogo ccc-humano externo/consentido, sem reinício automático. Keep-alive existente, intervalo2min, primeira rodada VIVO conferida06:21:25Z e leases{}. RPA_TOKEN/TWOCAPTCHA_KEY vazios, sinais apenas locais. Nenhuma consulta por documento, emissão ou reativação comercial. Atendente produtivo ainda no perfil antigo; migração e smoke real pendentes.


Log 21/10/2026 — Consulta CCC pelo comLease executada no piloto: SP/CNPJ empresarial61301776000136 retornou sucesso,1registro,IE105506330112. CustoR$0, sem emissão ou alteração comercial. Implementado adaptador central com parser existente, cliqueCDP, rejeição de resultado antigo e validação de formulário. Atendente aceita CCC_SESSAO_CENTRAL=1 (opt-in), valida sessão antes da fila, sem Puppeteer nesse modo. Ainda NÃO ativado na fila produtiva. Em13:31:41Z, removida pausa humana aplicada durante diagnóstico de teclado; keep-alive voltou VIVO sem novo login, preservando sessão durante~7h.55 testes aprovados no conjunto CCC/núcleo/keep-alive.


Log 21/10/2026 14:47 BRT — CCC central ativado na fila produtiva em rpa-ccc-atendente-central, compartilhando namespaces PID/rede e volume de perfil com rpa-humano-ccc; somente a fila CCC montada do storage da aplicação. Consulta gratuita pelo CccConsultaService::consultar (SP, CNPJ empresarial já homologado): sucesso, 1 registro, IE105506330112, 3,03s. Heartbeat17:47:34Z VIVA/atendidos1, keep-alive VIVO17:46:45Z e leases{}; legado ausente e launcher confirmou preservação do central.55 testes Node aprovados, sintaxe Bash válida. CustoR$0, sem emissão, alteração comercial ou reinício do Chrome. Retomada após reinício ainda depende de consentimento; sem restart automático.


Log 21/10/2026 18:22 BRT — Auditoria longitudinal: CCC perdeu conexão técnica às18:01 após cerca de3h de leituras positivas desde a retomada14:44. Consulta pela fila às18:13 retornou erro apesar de heartbeat VIVA; tela mantinha portal autenticado e modal de consentimento. Não atribuir a expiração de cookies: causa inicial da desconexão não comprovada. Corrigidos falso VIVA após falha técnica, gate local para exigir VIVA explícito e pausa do núcleo após invalidar CDP consentido. Testes:57 Node e16 PHP/63 asserções, Pint aprovado. Consumidores atualizados com Chrome preservado; retomada funcional ainda aguardando consentimento do keep-alive. Sem cobrança, emissão ou alteração comercial.


## 27/10/2026 — CCC: sessão visual preservada após recuperação

`rpa-humano-ccc` estava parado com restart=no; volume `rpa-perfil-ccc` íntegro na verificação SQLite somente leitura. Após backup fechado e retomada do mesmo container/perfil, X11 confirma identificação autenticada e formulário `/Nfe/Ccc`. Não submetido CPF/CNPJ, nenhum resultado consultado. Pausa humana mantida e consumidor produtivo central ainda parado; venda fora/auto preservada. CustoR$0. Evidência privada: `assets-privados/rpa-pos-reboot-20261027/ccc-apos-retomada.png`. O sinal CAIU do govbr90 não descreve este perfil isolado.

### 11:18–11:30 BRT — Consentimentos e consulta gratuita inconclusiva

Operador consentiu central e mantenedor no mesmo perfil. Atendente VIVA11:18:52;
mantenedor VIVO11:21:13 e ciclos seguintes até11:25. Pelo serviço Laravel existente,
uma consulta SP/CNPJ61301776000136 retornou erro em31,94s às11:22:06, zero registros
interpretados; isto não significa ausência cadastral. Mensagem de reserva era genérica,
log FALHA_TECNICA não identifica causa. Formulário autenticado preservado, sem pausa
persistida; teste separado de adquirir/liberar lease passou, sem nova consulta.

Diagnóstico corrigido para distinguir códigos fechados de formulário, resultado e CDP,
sem registrar dados do alvo ou texto arbitrário da exceção.41 testes aprovados. Patch
instalado somente no atendente ocioso, com backup; nova conexão aguardando consentimento.
CustoR$0, nenhuma emissão, cobrança ou mudança comercial. Recuperação funcional pendente.

### 11:46–11:51 BRT — Diagnóstico, correção e prova funcional

Novo consentimento humano aceito. Segunda consulta gratuita do mesmo alvo retornou
CCC_RESULTADO_NAO_CONFIRMADO em31,87s às11:47:21. Inspeção X11 da aba própria mostrou
campos preenchidos sem resultado. Selecionar essa aba antes da consulta mudou o desfecho:
sucesso,1registro em2,53s às11:47:59. Adaptador passou a chamar `bringToFront()` antes
do clique, dentro do lease. Regressão falhou antes,17 testes CCC passaram depois.

Patch aplicado por trecho com backup `.antes-foco-20261027`, atendente ocioso reconectado
e consentido novamente. Outra aba foi selecionada antes da validação final: sucesso,
1registro em2,53s às11:49:16. Captura confirma IE105506330112, Normal/Habilitado/NFe.
Total desta retomada:4 consultas gratuitas (2 falhas,2 sucessos), custoR$0, sem emissão,
cobrança ou alteração comercial. CCC ainda fora no catálogo; produtor antigo do sinal
no govbr90 não representa o perfil isolado. Atendente1684 VIVA e mantenedor770 VIVO,
leases{} às11:51. Aba humana inicial redundante fechada a pedido; restam2 abas próprias.
VNC encerrado e regras removidas. Trabalho pausado por solicitação do usuário.

### 20:42–20:55 BRT — retorno da pausa e produtor correto do sinal

Última leitura VIVO19:59:08;20:01:31 CDP_TIMEOUT/goto no mantenedor isolado, pausa
persistente. Aba antiga de resultado não comprova sessão atual. Central SEM_CONEXAO.
Mantenedor principal166 drenado e substituído por779670, semCCC; espelho conferido
sem a chave. Histórico preservado; lançador respeita marcador de adoção já existente.
Produtor isolado usa endpoint existente com credencial privada; primeiro envio de pausa
local recebeu422, corrigido para INDEFINIDO no contratoHTTP. Relato200 comprovado e
log periódico `relato ok`, mantenedor10109 ainda pausado.17 testes aprovados. Sem
consulta documental, cobrança, alteração manual de catálogo ou código do monitor.

### 21:03–21:04 BRT — recuperação CCC e comercial confirmada

Usuário confirmou login/consentimento. Mantenedor10261 VIVO00:03:34Z, relatoHTTP aceito,
atendente VIVA. Consulta pelo CccConsultaService, SP/CNPJ61301776000136: sucesso,
1registro,3,03s, mensagem nula. Catálogo operacional/auto às00:03:35Z por reconciliação
existente; sem escrita manual. CustoR$0, sem emissão/cobrança. VNC10172 e regras
temporárias removidos após prova; duas abas próprias preservadas.


## 2026-10-30 — CCC pausado, sem nova consulta

Leitura02:05BRT confirmou último VIVO28/10 20:00:17, `CDP_TIMEOUT/goto`20:02:40 e pausa.
Tela existente ainda mostra resultado antigo; não comprova sessão atual. Chrome16 e
atendente1684 preservados. Mantenedor59686 carregou patches sob trava/lease vazio;
central recebe INDEFINIDO com `falha_desde=2026-10-28T23:02:40Z`, recuperado pelo JSONL.
Fonte fora/auto. Consentimento e autenticação se necessária pendentes. Nenhuma consulta,
emissão, solver ou gasto.44 testes locais da infraestrutura aprovados.

## 02/11/2026,20h — CSF pela API comercial em manutenção

Alvos autorizados63.112.970/0001-07 e44.230.464/0001-60. UmPOST por alvo, sem solver,
proxy pago, autenticação humana ou fallback. HTTPS/orçamento/aceite202/filaapi/worker-api/
arquivo privado/acompanhamento/download200 com TLS validado; somenteadmin, gates preservados.

| Alvo | Protocolo | Controle | Bytes | SHA256 |
|---|---|---|---|---|
| Própria |1070|42671374|92129|`d227c656e0e69049440de4c381ff04faad76ac233cb7dde65c34ffa15d05f432`|
| Brasil Salomão |1072|42671382|91968|`aa2951ffd05e5c7d3e8b9b9fd6faef2f01d77e31110efd8f258c63c36216384e`|

Negativas/identidade/texto/visual/hash conferidos. PDF identifica CNPJ base63112970/44230464,
matriz/filiais, sem nome do titular na base tributária; escopoIN45/98/DRP, ressalvasDASN/
PGDAS-D eITCD/ITBI literais, validade explícita31/12/2026. Atédownload4,215/3,287s.
Uma unidade da cota cada, débito de saldoR$0, custo externoR$0. Replay202/protocolo mantido,
conflito422 sem novos jobs/atos; tokens revogados. API limita uma tentativa e conserva
reserva persistente por intenção mesmo sem cache; web mantém sua política anterior.
Duas operações são prova funcional, não capacidade sustentada/SLA. CSF não depende da
sessãoCCC/gov.br deste órgão; supervisor/fila não substituem monitor de emissãoCSF.
Provas privadas:`assets-privados/sefaz-estaduais-pb-api-20261102/api-rs-*/` e
`api-mg-rs-conferencia-banco.json`. Prévia do terceiro recusada localmente antes dePOST;
metadados do piloto preservados, prova própria reconferida no banco/arquivos.

## 02/11/2026,21h — CADDI em conta comum isolada,uma emissão real

Autorização ampla vigente e plano concreto anunciado: própriaOficialData/F D D,
CNPJ63.112.970/0001-07,uma operaçãoRS,R$0 externo,sem solver/proxy/fallback pago/retry.
Conta semadmin em banco temporário/KernelHTTP/fila database privados, provider/origem
reais; não é entradaHTTPS públicaCADDI. Protocolo local**9000000000002**,
controle**42671374**,**92564bytes**,SHA256
`c58c789f4547bedc8a7610125791ee8fe61f9c693cc634882d806fd113237374`. Original/texto/visual/identidade conferidos.

Orçamento200/R$0,30,débitoR$0,30 no aceite202,acompanhamento202 antes do worker e200
ao concluir,download200. Saldo/cota/financeiro fictícios em banco exclusivo; produção
não alterada. Outro dono404 para protocolo/documento;escopo legado errado403 em teste
local de todas asUFs e também na rodada realMG/AP/PB. Tokens temporários revogados.
CNPJ base63112970/matriz-filiais, restriçõesDASN/PGDAS-D eITCD/ITBI, validade31/12/2026 conferidos. Mesmo controle de1070, hash/bytes diferentes; identidade e arquivo da intenção não dependem de controle novo.1,836s no ciclo privado, sem generalizar capacidade.

Replay202 manteve protocolo e conflito422 não criou outro ato; reserva durável preservada.
Provas:`assets-privados/sefaz-estaduais-caddi-20261102/rodada-conferida/rs/`.

RestriçãoMG/RS é resultado cobrado semPDF no teste do canal; falha técnica das quatroUFs
estorna e não cria repetição/pendência emissora. ContratoCADDI precisa distinguir esses
desfechos antes de cobrar por documento. Gate/oferta vigente preservados,nenhuma liberação
pública por esta homologação;abertura conjunta continua pendente.

## 21/12/2026 · Releitura local da CSF de 16/12

Os dois registros do lote 1606 estavam como `INDETERMINADO`. Nos originais arquivados,
“Obs.” veio antes da situação e a validade saiu como `13/2/2027`. O leitor corrigido
identificou as duas negativas, número, autenticação, emissão e validade `13/02/2027`.
O teste mantém o layout anterior e usa texto anonimizado para o novo. Sem nova emissão,
alteração do lote ou custo externo.
