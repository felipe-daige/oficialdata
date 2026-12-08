---
status: em-andamento
atualizado: 2026-12-07
owner: OficialData
tags: [provedor, evidencias, mte]
---

# MTE — provas e smokes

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

Visita real ao formulário inicialmente retornou `/Entrar`, embora o status antigo do atendente ainda dissesse VIVA. Entrada reconhecida como LOGIN; reentrada pelo SSO chegou ao formulário com `Consulta.NrInscricao` e `inscricaoEmpregadorDropdownList`. Sessão VIVO e processo com batimento atual; nenhuma emissão realizada.

Infraestrutura e testes simulados na [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026). Evidência sanitizada em `assets-privados/auditoria-fontes-proprias-20261015/`. Custo novo de consulta/solver/custas: R$ 0; sem emissão, envio externo de teste ou alteração comercial. Observação de sinais não é homologação integral.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/auditoria-fontes-proprias-20261015` → `storage/app/arquivo-assets-20261015/historico-referencia/auditoria-fontes-proprias-20261015`.

## 2026-10-19 — contenção do incidente de sessão

Leitura local confirmou a chave comercial `mte_certidao_debitos` como `degradado/auto`, liberada por expiração da evidência. `IntegracaoStatusEditor::definir()` aplicado com `fora/manual`, sem pin temporal, admin 1, por solicitação expressa do operador. Registry confirmou indisponibilidade. Não houve emissão, consulta externa, solver, cobrança ou estorno. Custo novo: R$ 0. Esta é prova do gate local, não homologação da sessão.

## 2026-10-19 — gate local de sessões/processos

Vigia ligado ao breaker conforme [ficha](README.md#sessões-e-processos-bloqueiam-a-venda--19102026). Testes isolados de vigia/breaker: 90 aprovados, 205 asserções, notificações simuladas. Preserva decisão manual, queda por voto e revenda. Sem consulta externa, emissão, solver, cobrança ou estorno; custo novo R$ 0. Valida bloqueio local, não homologação integral da origem.

Prova de deploy19/10 às12:20UTC: scheduler normal bloqueou outras seis chaves dependentes com prefixo Sessão; MTE conservou `fora/manual`. Heartbeat MTE recente, `sessao: EXPIRADA`, sem pedidos atendidos. Chrome/display/VNC existentes preservados. [Comandos humanos](README.md#retomada-humana-do-incidente--19102026), não executados; nenhuma consulta nova.

## 2026-10-19 — login humano confirmado por leitura da tela

Após relato de sucesso do usuário no perfil separado, captura direta X11 do display93 confirmou a página `/Certidao/Emitir`, nome do titular, opção Sair, formulário de emissão e contador de sessão ativo (~55min). Chrome PID79561 e Xvfb PID79553 preservados; VNC temporário5902 já encerrado. Nenhuma confirmação humana pendente. Evidência sanitizada em `assets-privados/govbr-diagnostico-20261019/evidencias.json`; captura temporária privada, sem leitura de cookies ou senhas. Custo novo R$0; nenhuma emissão, solver, cobrança ou alteração de gate. O perfil está sem CDP: atendente/keep-alive e recuperação automática ainda não comprovados.

## 2026-10-19 — encerramento seletivo do Chrome antigo

Fila MTE vazia, Chrome90 limitado a páginas de login e atendente conectado a sessão EXPIRADA. Após alinhamento com a outra sessão, TERM apenas em75702/37387/39295/37372;13 processos Chrome antigos encerrados. RSS somado antes1817MiB inclui compartilhamento, não mede memória exclusiva. Novo Chrome79561/Xvfb79553 e perfil TJSP92 preservados, arquivos dos perfis mantidos. Retiradas somente duas regras VNC5901 da presente sessão. MTE fora/manual confirmado; nenhuma emissão/consulta/solver/cobrança/estorno, custo novo R$0. Integração automática do novo perfil sem CDP permanece pendente.

## 2026-10-19 — investigação do contador com Astra

Bundle público SHA256 `ee7f1846352a38bbebce6181b31e182350a872c9e99055e43903448c4e2e8ddd`: prazo estático na aba, atualização local1s, horas omitidas e ausência de mecanismo de renovação. CDP consentido no Chrome novo sem restart confirmou13:54UTC `dtExpiraMs63928017412000`, relógioUnix1792418046737, formulárioMTE e42m45s. Hipótese de epoch.NET documentada na ficha, sem afirmar TTL/fuso do servidor. Duas GETs de formulário retornaram200 sem SSO/emissão; prazo das respostas não foi extraído pelo parser inicial. Medição posterior aguardou novo diálogo e não ocorreu; não comprova renovação. Tela15:28 mostra expirada, sozinha não prova sessão inválida. Evidências sanitizadas em `assets-privados/govbr-diagnostico-20261019/contador-sessao-evidencias.json`. Nenhum cookie exportado, solver, emissão, cobrança/estorno ou alteração de gate; custoR$0.

## 2026-10-19 15:34UTC — rota protegida não entrega formulário

GET same-origin autenticada no navegador existente para `/Certidao/Emitir`, `redirect:manual`, retornou responseType`opaqueredirect`, statusFetch0 e formulário não recebido. Não seguiu login/SSO nem emitiu certidão. Aba antiga ainda continha formulário e timestamp63928017412000, provando que HTML antigo não atesta acesso atual. Epoch da leitura1792424080543. Duas GETs13:54UTC foram insuficientes para sustentar acesso até esta leitura; não havia medição contínua. Experimento de visitas regulares aguarda relogin humano e consentimento da conexão única. CustoR$0; gate fora/manual preservado.

## 2026-10-19 15:41UTC — duas leituras autenticadas após relogin

ConexãoWS única consentida15:36:47, relogin humano subsequente. GETs15:41:48/49 de `/Certidao/Emitir`, redirecionamento manual, responderam200/formulário, ambas com prazo bruto63928024685000. Diferença entre prazos0ms na janela inicial; isto não testa sliding após metade da janela. Hipótese epoch.NET resulta16:38:05UTC. Observação continua5/5min por até90min, sem seguir login, emitir ou alterar gate. Log sanitizado `observacao-continua-mte.jsonl` no diretório privado de diagnóstico; custoR$0.

## 2026-10-19 16:12UTC — renovação sem SSO observada

GETs16:12:02.154/03.235UTC para `/Certidao/Emitir`:200/formulário ambas, redirectfalse. Prazos brutos63928024685000 e63928026722000; avanço2037000ms. GETs16:17 confirmaram novo prazo e acesso. Nenhuma navegação/login/consulta/emissão/solver; cookies permanecem no navegador, valores não exportados. Acesso além do deadline inicial16:38UTC ainda em observação; não afirmar duração ilimitada. Log privado `assets-privados/govbr-diagnostico-20261019/observacao-continua-mte.jsonl`; custoR$0 e fonte fora/manual.

## 2026-10-19 (noite) — retomada e reprocessamento do incidente Gabriel

Atendente no Chrome logado (`--browser-ws-perfil`), sessão VIVA às 19:41. `consultas:backfill-fonte mte_certidao_debitos_direta --status=INDISPONIVEL --lote=997 --lote=1030`: 5 emissões reais na origem, R$ 0, sem cobrança ao cliente. Res 1941 (`04648053000174`) Negativa · 1977 (`38182546000183`) Negativa · 1976 (`60968178000152`) Negativa · 1974 (`47487193000110`) Positiva · 1975 (`45571956000181`) Positiva na 2ª tentativa (a 1ª voltou `erro` do atendente após ~60 s, transitório). Fonte reaberta (`automatizar`) depois do vigia sem pendência.

## 2026-10-20 15:09UTC — patch de conectividade ativado

Patch SEM_CONEXAO implantado14:56UTC, sem pedidos em voo e sem reiniciar Chrome.
Estado SEM_CONEXAO confirmado pelo arquivo e sem_chrome pelo vigia; aguarda Permitir
humano.8 testes Node aprovados. Não houve nova emissão, solver ou custo.
Recuperação de sessão ainda não validada.

## 2026-10-20 17:47UTC — consentimento recupera conexão, sessão expirada

Após clique humano em Permitir, o mesmo atendente publicou `EXPIRADA`, `atendidos:0`.
A sonda existente abriu `/Certidao/Emitir` e não permaneceu na rota protegida.
Conectividade recuperada; não há prova de sessão autenticada nem de emissão.
Login humano solicitado em nova aba para não conflitar com a sonda de60s.
VNC liberado temporariamente somente ao IP autorizado, com encerramento automático
em30min. Falha de autenticação VNC era arquivo root600 para processo UID33;
propriedade corrigida mantendo600 e senha existente, autenticação RFB real aceita.
Sem emissão, solver, consulta por alvo ou cobrança.

## 2026-10-20 — contenção do acúmulo de diálogos e abas

Após relato humano, um único atendente identificado; fila vazia, parada seletiva
por SIGTERM, Chrome preservado. Código permitia novas conexões depois de cada
falha e perdia referência de abas no catch da sonda. Correção testada em11 casos
MTE e4 do conector: uma tentativa consentida por ativação, aba persistida por
targetId, reuso em erro de navegação, nenhuma adoção/remoção de aba humana.
Ativação e validação no navegador ainda pendentes nesta entrada.

## 2026-10-20 20:51UTC — ativação após limpeza humana dos diálogos

Operador confirmou tela livre e página do eProcesso aberta. Fila vazia e ausência
de atendente confirmadas; backup dos dois módulos e ativação da versão corrigida.
15 testes repetidos aprovados. Estado inicial DESCONHECIDA aguardando a única
conexão consentida. VNC expirado reaberto por30min com IP restrito e mesma senha.
Nenhuma aba humana fechada nem Chrome reiniciado; prova funcional ainda pendente.

## 2026-10-20 21:51UTC — erro do conector corrigido após login humano

Operador informou login concluído. Verificação encontrou atendente encerrado e
batimento antigo: `ws.onerror` chamava `close`, que no Undici podia emitir novo
erro síncrono e causar recursão. Falha introduzida na correção anterior, agora
reproduzida em teste de timeout/erro de handshake. Fechamento desarma o handler
antes de fechar;16 testes aprovados. Correção implantada e atendente reativado
com fila vazia, Chrome/login preservados. Nova e única solicitação de consentimento
aguarda clique; sessão autenticada ainda não confirmada pelo atendente.

## 2026-10-20 21:52UTC — login e consentimento reconhecidos

Operador confirmou login e clique. Atendente PID210719 publicou VIVA às21:52:48UTC,
atendidos0; vigia leu mte e mte_atendente VIVO. Sonda existente navegou à rota
`/Certidao/Emitir`, sem emitir ou solver. Prova é da rota autenticada, não de emissão.
Resumo sanitizado de abas:9 no total (6 TJSP,2 MTE,1 interna); nenhuma aba antiga
fechada ou adotada por heurística. Um atendente e aba própria registrada.
VNC210243 encerrado por identidade e regras DNAT/ACCEPT temporárias removidas;
Chrome e conexão do atendente preservados. Venda ainda fora/auto com motivo
antigo de sessão na leitura seguinte; recuperação comercial aguarda vigia periódico.


## Infraestrutura central — 20/10/2026, retomada noturna

Revalidação somente leitura: Chrome79561 e atendente210719 preservados, status VIVA atual; motivo comercial antigo resolvido no banco. VNC sem processo/regras5902/5903. Não houve nova conexão CDP ao :93, emissão nem cópia de seu perfil.
Contrato, limites e rollback: [serviço central](../../plataforma/rpa/contrato-sessoes.md). Sem emissão, solver, pagamento ou alteração comercial.


## 27/10/2026 — retomada pós-reboot, sem emissão

Auditoria confirmou perfil93 existente e processo ausente; heartbeat VIVA23/10 18:31:50Z vencido. Backup do perfil fechado, Xvfb93/Chrome recuperados sem recriar container. GET normal do Chrome ao formulário redirecionou para `/Entrar`; captura X11 confirma pedido de login. Não há recuperação funcional comprovada. VNC temporário autenticado, restrito ao IP informado pelo operador e com expiração. CustoR$0, nenhuma consulta documental, solver ou alteração comercial. Evidência privada: `assets-privados/rpa-pos-reboot-20261027/mte-apos-retomada.png`.

### 27/10, 11:15–11:16 BRT — login e atendente recuperados

Humano concluiu login (~11:09) e consentiu conexão do atendente às11:15. Mesmo
Chrome93 PID698780, atendente existente PID704749 retomado com renovação600s.
Heartbeat14:15:55Z VIVA/atendidos0; captura X11 confirma formulário autenticado
`/Certidao/Emitir`. Laravel lê mte/mte_atendente VIVO e a reconciliação periódica
retornou mte_certidao_debitos a operacional/auto às14:16:07Z. Sem escrita manual no
catálogo, emissão de certidão ou gasto. Evidência privada `mte-formulario-consentido.png`
no diretório desta retomada. Primeiro acesso validado; nova prova temporal além de1h
ainda pendente. Contador da aba humana pode conservar prazo antigo, conforme medição19/10.

## 27/10/2026 à noite — manutenção contínua com evidência por rodada

Auditoria20:42 BRT: atendente704749 ainda ativo, sessão EXPIRADA; vigia registra último
VIVO14:31:52 e queda14:37:35, venda fora/auto14:37:36. Houve acesso por mais de3h
desde o login da manhã. Não há prova da causa da queda; não atribuir a teto fixo1h.

Melhoria: GET no navegador, sem redirect/reload, intervalo máximo5min e teto10s,
formulário novo obrigatório, log sanitizado `manutencao.jsonl`, metadados no heartbeat.
18 testes aprovados. Só hunks próprios aplicados na versão implantada, com backup;
fila vazia, encerramento seletivo704749, novo atendente780462, mesmo Chrome93.

Humano consentiu e fez login; durante login, sonda registrou FORA_DA_ORIGEM e não
navegou a aba. Às20:54:57.273 BRT: HTTP200, FORMULARIO_CONFIRMADO,43ms,
prazoBruto63928745637000, VIVA/atendidos0. Comercial operacional/auto20:55:21.
Sonda confirma acesso atual; ainda não medido avanço deste novo prazo ou duração4h/8h.
Nenhuma emissão/consulta documental, solver, cobrança ou escrita manual no catálogo.
VNC e regras encerrados; uma aba preservada. CustoR$0.

## 2026-10-27 — continuidade noturna além da primeira janela

Log existente do atendente, sem reinício ou nova emissão: formulário novo HTTP200
com avanço do prazo bruto em21:29:58.850BRT (63928747498000),22:00:01.181
(63928749300000) e22:30:02.909 (63928751101000). São três avanços após o login20:54;
última sonda22:40:03 continuava VIVA/HTTP200. Evidência de renovação observada, sem
prometer duração ilimitada; janelas4h/8h ainda pendentes. Custo novoR$0.


## 2026-10-30 — HTTP502 confirmado fora do Chrome, sem emissão

Às02:02BRT, GET anônimo `/Certidao/Emitir` do host retornou502 em162ms; do container,
fetch Node retornou502 em155ms. Sonda do atendente também502 (última prova positiva
28/10 00:25:07BRT). Nenhuma renovação além das seis históricas. Chrome93 PID698780 e
atendente780462 preservados. Isso afasta falha exclusiva do navegador, sem identificar
causa do502. MTE fora/auto; nenhum documento, autenticação, emissão ou custo novo.

19/11/2026 19:46 BRT — `MteCertidaoService::emitir` no CNPJ da casa pelo atendente novo (modo perfil, Chrome `:93`): `sucesso`, PDF arquivado em `rpa/mte/`, 28,3 s ponta a ponta. Origem gratuita, R$ 0.

## 2026-12-07: carga real da base própria, R$ 0

`listas:sync` com download real da origem aberta para um schema descartável do banco de teste
da worktree (`smoke_listas`, apagado no fim). Nenhuma chamada à InfoSimples, nenhum custo.
PDF de 07/12/2026: 505 de 505 linhas com nome e documento, 2 s; CPF/CNPJ da 1ª linha = sucesso, CNPJ fora da lista = nao_encontrado. Nada ligado em produção. [Detalhe](../../plataforma/camada-consultas/listas-publicas.md).
