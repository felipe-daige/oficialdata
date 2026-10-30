---
status: em-andamento
atualizado: 2026-10-30
owner: Codex-infra
tags: [rpa, recuperacao, handoff, reboot, coordenacao]
---

# Recuperação após reboot — base compartilhada

> **Estado mais recente:** [auditoria de30/10, 02:05 BRT](#auditoria-atual--30102026-0205-brt). As fotografias abaixo são datadas.

**Auditoria iniciada em 27/10/2026, 10:27 BRT.** Este documento distingue observação
atual de histórico. Validade: enquanto a recuperação e a retomada das três frentes
estiverem abertas; depois consolidar o conteúdo nos contratos e remover este handoff.

## Git e limites de escrita confirmados

- Repositório `/var/www/html`, branch `main`, único worktree; HEAD inicial `35684cc0`.
  `main` estava 285 commits à frente da referência local `origin/main`; sem fetch nesta
  auditoria, isso não afirma o estado atual do servidor GitHub.
- `3f8841de`, `09ad0ada` e `3da25850` existem e são ancestrais do HEAD.
  Também sobreviveram `5dcdec63`, `bac5925f`, `5247832b`, `df43b2a9`, `29cb9d2d`,
  `d1cf6c1e`, `03701618` e `843d2e2b`: há entregas posteriores ao resumo recebido.
- 86 entradas no status inicial; três caminhos já tinham alterações no índice
  (`RequireCurrentTerms.php`, README LGPD, `ReaceiteTermosTest.php`). Não usar o índice
  compartilhado para um commit indiscriminado. Branches e alterações existentes preservadas.
  Durante a auditoria, HEAD avançou para `c0fea280` por outra frente: concorrência real,
  mesmo após a perda das sessões antigas. Revalidar HEAD/índice antes de cada commit.
- Infraestrutura tem alterações anteriores não commitadas em `govbr-relogar.mjs`,
  `inventario-chromes.mjs`, `login-humano-vnc.sh`, `mte-atendente.mjs` e seu teste.
  `infraestrutura-chromes.md` existe, mas ainda não estava versionado.
- Eproc tem arquivos não versionados `eproc-jus-manter.mjs`,
  `src/tjsp-eproc/{consulta-jus,porta-jus,registros-jus}.mjs` e três testes `eproc-jus-*`.
  Documentação TJSP e plano Jus também têm mudanças anteriores. Não apagar nem reimplementar.
- Evidências locais privadas: `assets-privados/rpa-pos-reboot-20261027/` (status inicial,
  patch das mudanças anteriores de infra e lista de arquivos não versionados).

| Frente | Responsabilidade | Dependência/limite |
|---|---|---|
| Codex-infra | `docker/rpa/infra/`, `scripts/rpa/`, recuperação de processos/perfis e contratos comuns | Preservar pausas humanas; não alterar gates, provider eproc ou monitor |
| Claude eproc | adaptador, seletores, extração Jus, testes e documentação TJSP | Consumir `comLease`; navegador dedicado autenticado ainda não implantado |
| Claude monitor | vigia, painel, canários, catálogo e decisão comercial | Consumir sinais com validade; processo/CDP vivo não prova consulta; não gerir Chromes |

## Fotografia inicial verificada após o reboot

- Boot do host: **23/10 16:17:04 BRT**. Containers auxiliares encerraram em
  23/10 15:56:16 BRT; batimentos MTE/CCC pararam antes, por volta de15:31.
  Isso demonstra interrupção, mas não prova a causa exata do desligamento.
- App, app-test, scheduler, quatro workers, PostgreSQL, Redis/Evolution, Traefik,
  Telegram, Mailpit e nós RPA principal/ONR/CJF/CRF/CEAT/SIGEF ativos.
- `rpa-humano-ccc`, `rpa-humano-jucees`, `rpa-login-humano-diagnostico`
  (JUCESE) e `rpa-ccc-atendente-central` estavam parados, `restart=no`.
  Os navegadores eram processos `docker exec`, não o PID1 dos containers.
- Três timers comuns ativos: religador, observador e supervisor de sessões.
  Nenhuma unidade systemd em failed. Serviços oneshot inativos entre ciclos é normal.
  Scripts instalados do religador e supervisor têm SHA256 igual ao repositório.
- Chrome **:90** recuperado automaticamente, PID322 no RPA principal, desde23/10
  16:19:10 BRT, perfil `/estado/chromes/govbr-recuperacao/perfil`, CDP loopback.
  Xvfb90/99 vivos. Sem Chrome92 ou93; perfis antigos continuam em disco.
- Keep-alive principal ativo, seis alvos `CAIU` com leituras atuais; não comprova
  os perfis isolados que foram adotados posteriormente. Transporte eproc voltou sozinho.
- Volumes CCC/JUCEES/JUCESE existentes; `PRAGMA quick_check` dos bancos Cookies
  dos três perfis fechados retornou `ok`, sem leitura dos valores dos cookies.
  Isso prova integridade desses bancos, não validade da autenticação.
- Sem listener VNC/CDP público no host; inventário do RPA principal sem VNC.
  Sem indicação de falta de disco (91GiB livres) ou RAM do host (8,4GiB disponíveis).

| Fonte/sessão | Evidência atual inicial | Intervenção necessária |
|---|---|---|
| MTE | atendente/Chrome ausentes; último VIVA23/10 15:31 vencido; venda fora/auto | Recuperar perfil93, consentimento e autenticação; provar formulário/fluxo |
| CCC | central parado, pausa humana persistida, último SEM_CONEXAO23/10; fora/auto | Recuperar container/perfil isolado, consentimento e validar central |
| JUCEES/JUCESE | containers isolados parados; já aguardavam humano desde21/10 | Recuperar infraestrutura e intervenção, sem atribuir toda falha ao reboot |
| JUCEMG/PDPJ processos/SEEU | keep-alive90 responde CAIU atualmente | Login humano e retorno SSO de cada aplicação |
| TJTO processos/SIGEF | Chrome92 ausente e atendentes sem heartbeat atual; fora/auto | Retomada coordenada; TJTO também tem investigação de rede pendente |
| TRF6 transporte | heartbeat atual e comercial operacional | Não houve nova consulta funcional nesta auditoria |
| ONR | nó saudável e vigia VIVO atual | Não houve nova emissão ou consulta paga |
| Eproc certidões TJSP/TJSC | vigia CAIU atual, com falhas anteriores ao reboot | Separar de Jus Postulandi; verificar suas próprias fichas |
| Eproc Jus TJSP | perfil93 existe; Chrome ausente | Nenhuma sessão atual confirmada; extração continua pertencendo ao Claude eproc |

**Bloqueios preservados e conferidos no banco:** nove certidões TJTO e
`cetesb_licenciamento` permanecem `fora/manual`, desde20/10 19:31:36 BRT.
Não abrir a venda por causa de processo, formulário ou teste sintético.

## Contratos existentes e divergências de implantação

Autoridades: [contrato de sessões](contrato-sessoes.md),
[infraestrutura](infraestrutura-chromes.md), [sessões](sessoes-logadas.md).
`comLease` existe, com aba exclusiva, trava, recuperação de crash, pausa humana,
proteção de tarefas e encerramento gracioso. Evolução de21/10 permite instância externa
consentida **somente com `adocao_abas:true`**, sem controlar seu ciclo de vida.

CCC já usa `ccc-consulta-central.mjs` e fila produtiva pelo container central desde21/10;
o marcador `/estado/infra-sessoes/ccc-central-adotado` impede o legado de competir.
Não seguir a descrição antiga que afirma que CCC ainda precisa ser migrado.

Hash de `cli`, `gestor`, `saude`, observador e reserva legada confere no principal;
`contrato`, `sessoes`, `manutencao` e atendente MTE têm versões implantadas diferentes
da working tree. Não copiar em lote: a adoção foi gradual e há diferenças intencionais.
Pausas dos isolados são persistentes e não expiram por decurso de tempo.

## Execução desta retomada

- [x] Auditoria inicial de Git, unidades, containers, perfis e gates comerciais.
- [x] Recuperar Chrome93, containers humanos CCC/JUCEES/JUCESE e seus mantenedores sem substituir perfis; Chrome92 e consumidor CCC aguardam retomada coordenada.
- [x] Reexecutar testes e ensaio Chrome isolado sem rede/credenciais.
- [ ] Validar autenticação com operador; não confundir infraestrutura recuperada com fonte homologada.
- [ ] Consolidar o resultado e próximos passos por frente neste documento.

Log27/10 — Handoff criado com fatos medidos após o boot; estado histórico mantido nas
autoridades, sem alteração de código eproc/monitor nem consulta paga.

## Recuperação executada — 27/10, 10:32–10:42 BRT

1. Backup privado dos perfis **fechados**: `perfil-mte-fechado/` e
   `perfis-isolados-fechados.tar.gz` no diretório de evidências. Nada copiado de Chrome vivo.
2. Mesmo Chrome93 reaberto com perfil original, sem flags de automação. Xvfb93 recuperado;
   Chrome90 e perfil eproc92 preservados. A configuração consentida9222 do perfil sobreviveu.
3. Os três containers humanos existentes foram iniciados (sem recreate); mesmos volumes,
   limites e perfis. Xvfb94 e Chrome recuperados em cada namespace. Nenhum processo duplicado.
4. Capturas X11 (sem CDP) confirmam **CCC autenticado com formulário e Sair**;
   **MTE em `/Entrar`**, pedindo login. JUCEES/JUCESE carregam portais públicos;
   isso ainda não confirma autenticação. Aviso JUCESE menciona19/10 e é histórico da origem,
   não evidência de manutenção atual.
5. Keep-alives dos isolados retomados com tokens/solver vazios e pausas humanas mantidas;
   apenas sinais locais. Não retomar `rpa-ccc-atendente-central` antes de coordenar
   consentimento, retirar pausa via CLI e validar formulário. Marcador anti-legado preservado.
   Primeira invocação recusou `--porta` ausente; corrigidos argumentos para9222 e
   `--status-compartilhado /estado/govbr-manter/espelho-pos-reboot.json` (volume local).
   Processos378/366/338 confirmados, respectivamente CCC/JUCEES/JUCESE, com
   `AGUARDANDO_INTERVENCAO_HUMANA` atual. Não houve conexão durante a pausa.
6. Usuário disponível para login; VNC93 autenticado5902, timeout de1h desde~10:34.
   Às10:37 foi autorizado acesso pelo IP informado: duas regras específicas, com remoção
   agendada em30min por `rpa-vnc-mte-20261027-fechar.timer`. Sem regra ampla/publicação Docker.
   Fechamento antecipado: `/bin/bash /tmp/rpa-vnc-mte-20261027-fechar.sh`;
   depois encerrar somente o x11vnc identificado, nunca Chrome/Xvfb.
   IP privado atual do principal **172.18.0.8** (o antigo `.6` não vale neste boot).
   Credencial temporária entregue ao operador a pedido; não reproduzir neste documento.
   Arquivo do operador estava desatualizado; tentativa inicial de leitura da credencial
   falhou. Gerada nova senha VNC e sincronizado o arquivo privado; backup antigo preservado.

### Testes e correção efetiva

73 testes Node iniciais e16 verificações shell passaram. O primeiro lançamento do piloto
falhou por usar `runuser` em imagem já não privilegiada; corrigida somente a invocação.
Piloto real seguinte revelou corrida intermitente de target em fechamento, reproduzida
novamente com operação CDP identificada. Regressão falhou antes do fix e passou depois.
39 testes relacionados e **dois pilotos reais consecutivos corrigidos** passaram.
Não usar apenas o resultado histórico de43 testes como prova desta recuperação.

Correção em `docker/rpa/infra/sessoes.mjs`: após fechar a aba interrompida,
esquecer seu registro antes de solicitar outra aba. Contrato/guarda de falha preservados.
Instalada por trecho em `/estado/infra-sessoes/infra/sessoes.mjs` dos quatro containers;
backup irmão `sessoes.mjs.antes-pos-reboot-20261027`. Nenhum provider eproc/monitor alterado.
Rollback somente desse hunk ou backup conferido, com consumidores drenados; não substituir
outras versões do núcleo. Principal já carregado precisa reinício coordenado do manter
para adotar; os isolados foram iniciados depois do patch.

### TJTO — medição atual, sem diagnóstico inventado

Resolvedor local e Docker retornam `EAI_AGAIN`; `resolvectl` explica SERVFAIL/No Reachable
Authority na delegação `tjto.jus.br`. DNS público1.1.1.1 ainda responde
`eproc1.tjto.jus.br = 177.0.107.33`;8.8.4.4 devolveu SERVFAIL para `www.tjto.jus.br`.
HTTPS com `--resolve` (sem mudar configuração) nos dois eproc excedeu6s antes de conectar.
Há falha de resolução adicional à indisponibilidade TCP já observada em20/21.
Não distingue causa remota/rota/firewall; nenhum DNS, proxy, firewall de saída ou gate alterado.

### Continuidade sem conflito

- **Infra:** concluir consentimento MTE e CCC; validar formulário e prova gratuita autorizada,
  depois observar batimentos por ciclos reais. JUCEES/JUCESE já têm processos recuperados;
  JUCEMG/PDPJ usam90 e ainda exigem autenticação. Não retirar pausas por tempo decorrido.
- **Infra:** Chrome92/SIGEF ainda pendentes; não subir terceiro Chrome no principal sem medir
  capacidade (principal1,55GiB de2GiB após recuperar93). Não migrar perfil vivo nem recriar nó.
- **Eproc:** retomar seus arquivos preservados e seletores; dedicada autenticada continua
  pendente. Não tomar a sessão93 atual como autenticada nem restaurar abas por outro consumidor.
- **Monitor:** principal ainda mantém cadastro antigo de seis alvos; CCC/JUCEES/JUCESE
  isolados publicam status local. Mapear explicitamente instância correta ao consumir sinal;
  `CAIU` do govbr90 não descreve autenticação do CCC isolado. Nenhuma mudança feita nessa frente.
- **Supervisão:** timers comuns estão saudáveis. Isolados são externos/consentidos e
  `restart=no` por desenho anterior; boot recuperável automaticamente ainda não homologado.
  Iniciar o container sozinho só sobe `sleep infinity`, não seus processos `docker exec`.

## Continuação humana — 27/10, a partir de11:09 BRT

- MTE: usuário concluiu login e consentiu o atendente. Processo704749 iniciado às11:15
  com código já implantado, mesmo Chrome93, `--renovar-s 600`. Formulário autenticado,
  VIVA/atendidos0 e sinais mte/mte_atendente VIVO conferidos; venda voltou automaticamente
  a operacional/auto às11:16:07. Nenhuma emissão. Renovação deslizante histórica existe;
  validar novamente duração nesta retomada antes de prometer preservação por horas.
- A tentativa de início às11:10 não executou por falha da revisão automática (limite
  de uso); repetida após instrução de continuar, com aprovação e sucesso às11:15.
- CCC: operador acessou VNC privado temporário5903, restrito ao mesmo IP por20min.
  Mantenedor378, pausado e sem leases, encerrado comSIGTERM; pausa retirada pelo CLI.
  `rpa-ccc-atendente-central` retomado sem recreate e consentido pelo usuário:
  VIVA/atendidos0 às11:18:52. Segundo consentimento confirmado: mantenedor770 publicou
  VIVO às11:21:13, 11:23 e11:25. Consulta gratuita pela fila (SP, CNPJ empresarial já
  homologado) falhou às11:22:06 em31,94s, sem resultado. Mensagem genérica de reserva não
  comprova a causa: CLI adquiriu/liberou lease, nenhuma pausa persistida, formulário
  continuava autenticado. Não declarar recuperação funcional ou comercial do CCC.
  Corrigido diagnóstico do atendente para códigos fechados de formulário/resultado/CDP;
  implantado somente esse hunk, com backup `.antes-diagnostico-20261027`. Reconexão
  solicitada ao operador às11:28, aguardando novo consentimento. Mantenedor reporta
  INDEFINIDO durante a disputa pela trava enquanto a confirmação está pendente.
  Continua necessária reconciliação com o produtor antigo do sinalCCC no govbr90,
  sem alterar código do monitor.
- Regras temporárias MTE5902 removidas pelo timer às11:07; conexão humana existente
  continuou até sua conclusão. Encerrar VNC após operação, preservando navegadores.
- Validação adicional:41 testes (17 núcleo,13 atendenteCCC,4 adaptadorCCC,7 CDP) passaram.
  Teste do núcleo dentro do sandbox falhou em subprocessos flock; reexecução autorizada
  fora dessa restrição passou integralmente. Não foi falha do núcleo em produção.
- Às11:30: nenhuma unidade systemd falha; principal1,46GiB/2GiB; CCC367MiB/1GiB,
  central20MiB/256MiB, JUCEES335MiB/1GiB, JUCESE367MiB/1GiB. Não subir Chrome92
  adicional sem reavaliar limite do principal. Juntas isoladas continuam em pausa humana.
- Às11:44: consentimento CCC das11:28 expirou; central saiu1 e pausa humana foi
  aplicada às11:31. VNC5903 perdeu regras públicas no prazo; MTE sem VNC ativo e VIVA.
  Operador pediu continuidade; VNC5903 reaberto com mesma restrição deIP por20min,
  timer `rpa-vnc-ccc-1145-fechar.timer`. Às11:46 retirou-se pausa e iniciou-se uma
  tentativa do central, após confirmação de presença do humano. Chrome preservado.

## Ponto de pausa solicitado pelo usuário — 27/10, 11:53 BRT

- **MTE:** VIVA, comercial operacional; uma aba, sem VNC. Ainda não decorreu1h
  desta autenticação para nova comprovação da renovação além da janela inicial.
- **CCC:** diagnóstico identificou `CCC_RESULTADO_NAO_CONFIRMADO`, não falha de
  autenticação. Consulta em segundo plano falhou em31,87s; selecionando sua aba,
  sucesso1registro/2,53s. Correção no adaptador: `bringToFront()` antes do clique,
  somente aba própria dentro do lease. Regressão falhou antes e17 testes CCC passaram.
  Patch implantado por trecho, backup `.antes-foco-20261027`, reconexão consentida.
  Teste final partindo de outra aba: sucesso1registro/2,53s às11:49:16.
  Atendente1684 VIVA/atendidos1, mantenedor770 VIVO e leases{} às11:51.
  **Venda ainda fora:** reconciliação do produtor de sinal CCC é próximo passo,
  sem inventar que a consulta validada já reabriu o catálogo.
- **VNC:** todos os acessos desta retomada encerrados; regras5902/5903 ausentes.
  Timer1145 interrompido após limpeza antecipada, x11vncCCC1404 encerrado.
- **Abas:** usuário pediu manter só necessárias. CCC reduzido de3 para2 (consulta e
  mantenedor); MTE/JUCEES/JUCESE com1 cada. Chrome90 tem abas dos seis alvos do
  mantenedor e about:blank inicial. Tentativa de remover a branca via X11 não foi
  confirmada (sem xdotool no principal; teclado cru retornou erro); captura posterior
  ainda mostra branca e cinco logins. Não repetir limpeza por posição: revalidar
  registros/targets e ciclo do mantenedor antes de otimizar90. Nenhum login humano ali
  estava válido na auditoria; nenhum perfil removido. Não declarar limpeza90 concluída.
- **Pausa:** não iniciar próxima fonte nem pedir novos logins. Preservar consumidores
  ativos. Retomada: sinal comercialCCC; depois JUCESE/JUCEES/JUCEMG/PDPJ e investigação
  JUCEES, respeitando consentimentos, capacidade e frentes eproc/monitor.

## Retomada noturna — 27/10, 20:42 BRT

- Operador retomou trabalho; IP atual179.151.0.81, acesso anterior removido. VNC MTE5902
  temporário30min, timer `rpa-vnc-mte-noite-20261027-fechar.timer`, mesmo perfil93.
- Main avançou por commits de outras frentes até1b347510; preservados working tree e
  três caminhos já staged. Containers RPA e três timers ativos, systemd sem failed.
- **MTE caiu durante a pausa:** último VIVO registrado14:31:52, falha14:37:35 e venda
  fora/auto14:37:36. Tela atual `/Entrar`, atendente704749 ativo. Não foi simplesmente
  expiração em1h; houve mais de3h de acesso. Sem log de sondas antigo, causa não provada.
- **CCC:** leituras VIVO até19:59:08; timeout `goto`20:01:31 acionou pausa persistente
  e fechou somente aba própria de manutenção. Aba de resultado anterior permanece;
  isto não comprova autenticação atual. Central SEM_CONEXAO, sem nova consulta.
- **Produtor CCC:** principal drenado e166 encerrado ocioso. Substituto779670 excluiCCC;
  espelho agora contém só JUCEES/JUCESE/JUCEMG/PDPJprocessos/PDPJseeu. Lançador usa
  marcador existente `ccc-central-adotado`. Histórico mantido; filtro impede republicar
  alvo migrado após reinício.17 testes manter aprovados.
- CCC isolado passou a usar `relato-operacional.env` privado,600/UID33, com token já
  existente e endpointHTTPS da própria aplicação. Sem duplicar token na documentação.
  Endpoint recusou estado local AGUARDANDO_INTERVENCAO_HUMANA com422; produtor agora
  traduz para INDEFINIDO no contratoHTTP, preservando pausa detalhada local. Relato
  técnico200 confirmado; mantenedor reiniciado ainda pausado, log `relato ok`.
  Nenhum código do monitor alterado. Principal recebeu mapeamento em disco, carregará
  no próximo reinício; seu processo atual já aplica filtro e não publicaCCC.
- **MTE melhorado:** sondaGET same-origin sem redirect/reload,5min, evidência estruturada
  por rodada e confirmação de formulário novo.18 testes MTE aprovados; implantação só
  dos hunks próprios, preservando versões locais anteriores. Atendente704749 drenado
  e substituído, sem reiniciar Chrome. Consentimento aceito; login humano concluído
  às20:54. Primeira prova de acesso nova ainda aguardada nesta entrada.
  [Playbook operacional](../../provedores/mte/mte-certidao.md#playbook-de-manutenção-contínua--27102026).

Atualização20:55 — MTE780462 confirmou HTTP200/formulário em43ms às20:54:57,
prazo63928745637000; comercial operacional/auto20:55:21. VNC MTE778736 encerrado,
regras e timer removidos; uma aba mantida. CCC mantenedor10109 relata pausa corretamente
viaHTTP; VNC5903 disponível20min só ao IP atual, aguardando operador para consentimento.

Atualização21:04 — CCC mantenedor10261 VIVO/relato ok; atendente VIVA, leases{}.
Consulta gratuita pelo Laravel:1registro/3,03s. Venda operacional/auto desde21:03:35.
VNC10172, regras e timer removidos. MTE segunda sonda20:59:57 HTTP200/95ms, prazo
ainda igual (nenhuma renovação comprovada nesta janela inicial). Próxima frenteJUCESE.

### 21:08–21:11 — abas e JUCESE

- Chrome90: agora removidas com segurança2 abas excedentes (about:blank inicial e
  aba do CCC antigo), via IDs exatos/registro e confirmação de que o processo779670
  excluiCCC. Nenhum fechamento por posição. Restam5 abas das fontes ainda inscritas.
- JUCEES: GETs anônimos para certidao-online (com/semwww) e s/meus-dados retornaram302
  para login, sem erro de rede. Isso não valida sua sessão nem a falha técnica histórica.
- TJTO: DNS local voltou e mudou para eproc1=177.0.107.47/eproc2=177.0.107.48.
  HTTPS continua timeout6s nos dois graus, host e nóRPA. O antigo177.0.107.33 também
  não conectou; não confundir DNS recuperado com fonte disponível. Suspensões preservadas.
- JUCESE: VNC5904 só para IP179.151.0.81 por30min, timer
  `rpa-vnc-jucese-noite-20261027-fechar.timer`. Mesmo container/perfil/display94.
  Catálogo real `/estado/diagnostico/catalogo.json`, estado `/estado/diagnostico/estado`;
  não usar caminhos doCCC. Mantenedor338 estava pausado; iniciou-se4423 após ver tela
  autenticada, mas operador pediu esperar;4423 encerrado seletivamente e pausa restaurada.
  Após nova instrução de seguir, `/s/meus-dados` visualmente autenticado, retomado4599
  com uma conexão consentida. Registro de4423 já mostrou VIVO21:09:32;4599 ainda
  aguardava confirmação na leitura21:11. Login não autoriza emissão/geração de boleto.
- MTE continua HTTP200/formulário confirmado em21:09:58; prazo ainda igual ao inicial.

### 21:21 — JUCESE retomada com consentimento confirmado

- A tentativa4599 expirou em60s às21:11 e persistiu pausa humana. O clique posterior
  não comprovou conexão recuperada; às21:19 o mantenedor ainda relatava pausa.
- Confirmados tela autenticada, leases vazios e PID4599 ocioso. Encerrado somente esse
  consumidor; Chrome/perfil preservados. Pausa retirada e único mantenedor4812 iniciado.
  Operador permitiu na nova tentativa; rodada21:21:08 BRT confirmou `VIVO`, sem reentrada,
  após as duas páginas de manutenção da JUCESE. Nenhuma emissão ou boleto solicitado.
- Mantenedor isolado ainda usa intervalo2min e não possui RPA_TOKEN. Seu VIVO é prova
  local de sessão, não recuperação do sinal central: principal779670 ainda inscreve
  JUCESE no perfil90. Próximo passo é transferir o produtor e relato de forma coordenada,
  como feito noCCC, sem publicar estados concorrentes nem tocar código do monitor.
- A cópia JUCESE usa consentimento60s; não presumir os180s do arquivo no repositório.
  Reconexão requer operador presente. Não reiniciar consumidor saudável só para atualizar
  cópia: a conexão atual deve ser preservada. Duas abas mantidas, sem abrir novas.
- VNC5904 encerrado às21:22: processo4216, regras específicas e timer removidos.
  Conferência sem regras5902/5903/5904 e sem x11vnc JUCESE. Navegador e4812 preservados.
- Handoff para frente monitor: `app/Support/Rpa/CatalogoSessoes.php` ainda descreve
  MTE600s/repetição de consentimento e juntas no perfil eproc. A execução atual difere
  (MTE300s e tentativa consentida por ativação; JUCESE isolada). Arquivo não alterado
  nesta frente; atualizar instruções do painel com base nas provas acima.
- Validação após fechar VNC: segunda rodada21:23:21 confirmou `VIVO`, sem reentrada,
  leases vazios. CCC também VIVO às21:22:14; última sonda MTE21:19:58 confirmou
  formulário novo/HTTP200, ainda sem avanço do prazo bruto nesta janela inicial.

## Continuação após93880b52 — 27/10, 22:24–22:40 BRT

- **JUCESE integrada ao monitor sem reconexão:** processo4812 e Chrome preservados.
  `scripts/rpa/sessoes-espelhar.py` transporta os status existentes para o espelho que
  `JuntasSessaoVigia` já lê; não faz sondas, não usa token e não renova timestamps.
  Timer `rpa-sessoes-espelhar.timer` habilitado, intervalo60s, escrita atômica e trava.
  Fonte inacessível conserva última leitura datada; o vigia pode detectar silêncio.
  Provas pelo serviço Laravel: JUCESE VIVO/em01:27:30.735Z, depois01:34:14.321Z,
  exatamente as medições do isolado. Não houve nova consulta nem liberação comercial.
- **Produtores exclusivos:** principal mantém somente JUCEMG/PDPJprocessos/PDPJseeu,
  com espelho local `/estado/govbr-manter/espelho-principal.json`; CCC, JUCESE e JUCEES
  vêm exclusivamente dos isolados. Marcador `espelho-central-adotado` torna o lançador
  persistente após reinício. Removidas as abas antigas JUCESE/JUCEES por registros exatos;
  Chrome90 agora3 abas. Dois mantenedores antigos foram trocados ociosos sob trava,
  sem pausa global, sem encerrar Chrome e sem interromper os mantenedores autenticados.
- **MTE:** VIVA/HTTP200 desde20:54; três avanços de `prazoBruto` observados até22:30,
  último63928751101000. Acesso validado além da primeira janela. Não equivale a duração
  ilimitada; observar4h/8h continua pendente. CCC VIVO no central às22:34, sem restart.
- **Chrome92:** perfil original1,5GiB preservado em
  `/estado/recuperacao-92-20261027/perfil-original.tar` (privado). Xvfb793390 e
  Chrome793455 recuperados no mesmo perfil; CDP ok e sem duplicata. Tentativa de mover
  locks antigos entre filesystems falhouEXDEV sem alterar arquivos; Xvfb/Chrome depois
  recuperaram seus locks nativamente. Não houve remoção de perfil ou cookies.
  Instância `eproc-processos` adicionada ao catálogo central, limite2 (90/92), marcador
  `eproc-processos-adotado`; supervisor existente cobre92, nunca93/isolados humanos.
- Limite principal ampliado2→3GiB via `docker update`, persistido no compose sem
  recriar container; host tinha≈7GiB disponíveis. Uso após recuperação≈1,85GiB,
  oom/oom_kill0. Observador privado passou a apontar o perfil90 realmente adotado.
- **SIGEF:** atendente793738 recuperado, batimento novo a cada10s, atendidos0.
  Central reconhece processoVIVO, mas formulário exige login: rota real
  `/consultar/parcelas` redirecionou à raiz; botão oficial levou a `sso.acesso.gov.br/login`
  com campo humano. Nenhum captcha/consulta/documento submetido. As duas fontes foram
  mantidas `fora`, agora `origem=manual`, antes de iniciar o atendente: o vigia vigente
  poderia reabrir apenas pelo batimento. Não remover essa retenção sem prova funcional.
- **JUCEES:** transporte ao monitor já aponta seu isolado; login/consentimento em
  execução. VNC5905 temporário até23:00BRT, IP corrigido para200.96.129.254 após pedido;
  regra179.151.0.81 removida. Perfil preservado, nenhum solver ou nova certidão.
- **JUCEMG/PDPJ:** sondas atuais chegam ao login, CAIU; não foi identificada falha
  técnica de navegação nesta rodada. Autenticação humana continua pendente.
- Religador em modo simulado: SIGEF/transporte eproc/mantenedor/CCC `ok`; TJTO pausado
  por2h durante recuperação92, conectividade ainda não comprovada. Suspensões TJTO e
  CETESB intactas. Containers humanos têm política `no` e ciclo de vida externo:
  não prometer recuperação autônoma de consentimento após outro boot. Sem teste de reboot.
- Testes:5 casos do transportador/lançador (incluindo três modos e preservação de PID),
  16 decisões/pausas do religador, sintaxe Bash e unidades systemd aprovados.
  Código do painel/monitor e provider eproc não alterados; três arquivos staged alheios
  preservados. O monitor preenche `falha_desde` com a leitura quando o espelho traz null,
  mesmo VIVO; registrar para frente monitor, sem corrigir seu código nesta frente.

## Retomada diurna — 28/10, 12:42 BRT

Os estados do dia27 não permaneceram todos válidos; esta entrada substitui a fotografia
anterior para operação. Não houve novo reboot. Quatro timers ativos, systemd sem failed.

- **CCC:** VIVO contínuo, última leitura12:41:49; sem reinício do Chrome/consumidores.
- **MTE:** seis avanços de prazo, último formulário novoVIVA00:25:07BRT (28/10),
  aproximadamente3h30 após login. De00:30:07 a08:38, sondas HTTP502; desde08:39:46,
  redirect sem seguir SSO (`SEM_CONEXAO/REDIRECIONAMENTO`). Tela antiga expirada não
  foi usada para manterVIVA. Falha HTTP confirmada; causa do502 não isolada.
  Atendente780462 e Chrome93 preservados. Precisa login; VNC5902 reaberto por30min,
  restrito200.96.129.254, timer `rpa-recuperacao-20261028-5902-fechar.timer`.
- **JUCESE:** últimoVIVO03:19:27; navegação falhou03:24:52 (`CDP_NAVEGACAO`),
  seguida de tentativa de conexão que expirou03:27:52 e persistiu pausa. SemOOM.
  Mantinha sessão por quase6h, mas a pausa atual não comprova validade da autenticação.
- **Correção causal:** erro concluído de navegação descartava conexão CDP consentida.
  Núcleo agora preserva conexão nesse caso; timeout continua descartando e pausando.
  Teste reproduziu antes e18 casos passaram depois. JUCESE/JUCEES receberam apenas
  hunks próprios, com backup; processos ainda pausados precisam retomada consentida.
  Corrigidos também180s de consentimento/300s da visita (cópias tinham60s/120s).
  Mantenedor:17 testes aprovados. Não provocar novos modais enquanto humano ausente.
- **JUCEES:** login informado pelo operador em27/10 não foi comprovado no portal;
  captura mostrava página inicial. Consentimento expirou22:40 e4931 continua pausado.
  VNC5905/regras expiraram normalmente; nenhum acesso antigo ainda exposto.
- **SIGEF/92:** continuam ativos. TJTO foi retomado pelo religador após pausa temporária,
  mas os dois graus continuam false com timeout45s. SIGEF segue fora/manual; autenticação
  e consulta funcional pendentes. JUCEMG/PDPJ seguem na manutenção do90, aguardando login.
- Monitor central transporta as falhas/pausas atuais, não o VIVO histórico. A sessão
  humana é a pendência; instalação do transportador não autoriza venda ou consulta paga.

Atualização28/10,12:52 — Correções registradas em `41c618b3` (18 caminhos próprios).
Outra sessão mudou a branch compartilhada para `gate-monitoramento` durante o trabalho;
o commit está nessa branch. Não houve checkout/reset desta frente. Primeiro commit foi
recusado por avanço concorrente doHEAD; repetido sobre oHEAD novo. Três arquivos staged
alheios continuam preservados. Não voltar a main nem mover commits sem coordenação.

A correção de navegação também foi preparada em disco nas cópias principal/CCC, com
backup `.antes-navegacao-20261028`; os consumidores ativos não foram reiniciados e ainda
carregam a versão anterior. Nos isolados JUCESE/JUCEES, a próxima retomada consentida
carregará os hunks. MTE continua aguardando login no mesmo atendente, sem novo Permitir.


## Auditoria atual — 30/10/2026, 02:05 BRT

Esta fotografia substitui as anteriores para operação. Sem novo reboot: host ativo desde
23/10, quatro timers ativos, systemd sem unidades failed. Branch `gate-monitoramento`,
um único worktree, HEAD inicial desta rodada `29f9800d`; `93880b52` e `41c618b3`
continuam ancestrais. Oito caminhos já staged e muitas alterações concorrentes foram
preservados; não usar commit indiscriminado nem voltar a main.

| Fonte | Evidência atual | Próximo passo |
|---|---|---|
| CCC | Último VIVO28/10 20:00:17 BRT; timeout `goto`20:02:40 e pausa persistente. Central INDEFINIDO, venda fora/auto | Consentimento coordenado, validar login e fluxo; tela antiga com resultado não prova sessão atual |
| JUCESE | Último VIVO28/10 03:19:27; falha desde03:22:49, pausa desde03:27:52. Central INDEFINIDO | Consentimento e nova leitura das duas páginas, login se necessário |
| JUCEES | Pausada. Login informado em27/10 continua sem prova automatizada positiva; histórico sem VIVO desde21/10 | Consentimento e validação humana na aba existente |
| MTE | HTTP502 em30/10 tanto na sonda do navegador como em GET anônimo do host/container; nenhuma renovação além das seis históricas | Aguardar recuperação HTTP, depois validar/reautenticar. Não reiniciar Chrome para resolver502 |
| JUCEMG/PDPJ processos/SEEU | CAIU com leituras atuais no perfil90 | Login humano; não houve nova consulta funcional |
| SIGEF | Chrome92 e atendente793738 preservados, atendidos0; central confirma só batimento | Login e consulta funcional; duas fontes continuam fora/manual |
| TJTO | TCP/TLS voltou: host e container recebem302 nas duas raízes HTTPS; atendente chega a login humano nos dois graus | Autenticação, depois prova funcional. Nove certidões continuam fora/manual |

**Preservação:** Chromes90/92/93 com os mesmos PIDs322/793455/698780; isolados
CCC16/JUCEES15/JUCESE15, sem restart dos navegadores. Volumes de estado montados,
sem OOM reportado nos quatro containers auditados; principal≈1,77GiB/3GiB, host≈7,4GiB
 disponíveis e disco≈66GiB livres. Não foi executado novo quick_check em cookies abertos.
Os perfis90 e dos isolados estão em volume;92/93 permanecem em `/tmp` na camada do
container e NÃO podem ser considerados seguros contra recriação. Backup fechado do92
já registrado; não copiar cookies vivos nem migrar esses perfis nesta rodada.

**Correções executadas:** patches de navegação existentes foram carregados somente nos
mantenedores pausados, sob `aba.lock`, com leases vazios e pausa preservada. Prazo de
visita CCC alinhado ao código versionado (300s quando consentido). A recarga revelou
que `resumirManter` perdia `falhaDesde`: corrigida reconstrução pelo JSONL, com teste
que falhou antes e passou depois. Horários históricos voltaram ao central: CCC
28/10 20:02:40, JUCESE28/10 03:22:49, JUCEES21/10 09:36:10 BRT. Pausa não significa
nova medição autenticada; `ultimaLeitura` recente confirma observação da pausa.

Mantenedores atuais: CCC59686, JUCEES40431, JUCESE51654, exatamente um por isolado.
Atendente CCC1684 e MTE780462 preservados. Principal795337 não reiniciado: hunk de
histórico está em disco para sua próxima retomada, não carregado neste processo.
Backups privados `manter.mjs.antes-historico-falha-20261030` em cada container;
CCC também `manter.mjs.antes-teto-visita-20261030`. Helper operacional local
`/tmp/rpa-recarregar-pausado-20261030.mjs` só aceita mantenedor pausado/lease vazio e
preserva argumentos/ambiente sem imprimir segredos. Não aplicar a consumidor ativo.

**Monitor:** seis alvos continuam no transportador existente, sem sondas duplicadas ou
perfil legado para juntas isoladas. `JuntasSessaoVigia::estados()` confirmou horários e
INDEFINIDO para as três pausas. Nenhum código/painel do monitor ou provider eproc foi
alterado. Pendência para Claude monitor: MTE `SEM_CONEXAO` por HTTP502 é exibido como
SEM_CHROME, embora o Chrome esteja vivo. Classificação não foi alterada nesta frente.

**Segurança e boot:** nenhum x11vnc nos isolados, nenhuma regra590x remanescente e
nenhuma porta VNC/CDP pública encontrada. Acesso humano não foi reaberto sem presença/IP
confirmados. Containers humanos ainda `restart=no` e Chrome via `docker exec`: recuperação
autônoma após reboot/recriação continua pendente; mudar apenas restart policy não resolve
os processos internos nem o consentimento. Nenhum teste de reboot/recriação realizado.

**Validação:**44 testes aprovados (18 sessões,18 mantenedor,3 ponte,5 transporte/lançador),
sintaxe runtime validada e ciclo real de transporte confirmado. Sem consultas pagas,
solver, emissão, notificações de teste ou alteração de gates. Suspensões TJTO/CETESB e
SIGEF conferidas no banco. Próxima intervenção solicitada apenas para o CCC; aguardar
presença e IP antes de abrir VNC ou retirar pausa. MTE não deve pedir novo login enquanto502.
