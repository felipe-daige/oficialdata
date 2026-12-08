---
status: em-andamento
atualizado: 2026-12-07
owner: OficialData
tags: [provedor, origem, mte]
---

# MTE — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [mte-certidao](mte-certidao.md): contrato/contexto técnico existente; observar sua data.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `infosimples`, `mte_sit`.

**Base própria (`listas_publicas`, 07/12/2026):** `sit_trabalho_escravo` também roda sobre o arquivo aberto da
origem carregado no banco `rfb` por `listas:sync`, R$ 0, com o envelope da revenda. Troca por
`.env` (`CONSULTAS_SIT_TRABALHO_ESCRAVO_PROVIDER=listas_publicas`), reversível; padrão segue `infosimples`. Estado: pronta para ligar.
Contrato, carga e busca: [listas públicas](../../plataforma/camada-consultas/listas-publicas.md).

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-12-07: Caminho próprio `listas_publicas` para `sit_trabalho_escravo` (código, carga real em schema descartável, testes); padrão segue `infosimples`.
- 2026-11-20 — Perfil do Chrome do e-CNPJ no volume (`/estado/chromes/ecnpj/perfil`); relançado por `chrome-perfil.sh` sem perder a sessão. Emissão real no CNPJ da casa: 1ª `erro` (Turnstile, logo após 502 da origem às 00:37 BRT), 2ª `sucesso` em 25,1 s, R$ 0.
- 2026-11-19 — **Atendente de volta (parado desde 10/11, `FALHA_CDP` do modo porta).** Chrome do e-CNPJ relançado no MESMO perfil (`/tmp/govbr-diagnostico-20261019/perfil`, display `:93`); login gov.br pelo certificado e-CNPJ pediu só captcha (dispositivo confiável), resolvido pelo Felipe no VNC. `mte-atendente.mjs` dispensa `--porta` no modo perfil e, com `RPA_CONSENTIMENTO_AUTOMATICO=1`, reconecta sem reativação humana; lançador `docker/rpa/ferramentas/mte-atendente.sh`, linha `mte` no religador do host. Emissão real no CNPJ da casa: `sucesso` em 28,3 s, R$ 0.
- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.

## Sessão e atendente separados — 15/10/2026

- [x] Auditoria de sessão/sinais e correção do monitor/contrato, preservando gates.

Visita real ao formulário inicialmente retornou `/Entrar`, embora o status antigo do atendente ainda dissesse VIVA. Entrada reconhecida como LOGIN; reentrada pelo SSO chegou ao formulário com `Consulta.NrInscricao` e `inscricaoEmpregadorDropdownList`. Sessão VIVO e processo com batimento atual; nenhuma emissão realizada.

Ver [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026).

Log 15/10/2026: sessão e atendente separados revisado com implementação e produção; evidências e limites no ledger do órgão.

## 2026-10-19 — contenção do incidente de sessão

- [x] MTE retirado da venda por decisão manual, após leitura em produção confirmar `degradado/auto` com evidência expirada. Agora `fora/manual`; `FonteRegistry::indisponivel("mte_certidao_debitos") = true`.
- [ ] Relogar gov.br com humano, validar sessão e atendente e só então devolver ao automático. O relógio do breaker não reabre o bloqueio manual.

Log: 19/10/2026 — Contenção sem emissão, chamada paga, cobrança ou estorno; integração do vigia ao breaker em andamento.

## Sessões e processos bloqueiam a venda — 19/10/2026

- [x] Gate na chave vendida `mte_certidao_debitos`, somente com direta liberada. Sessão e atendente precisam recuperar juntos; `EXPIRADA` no heartbeat bloqueia. Bloqueio manual deste incidente permanece até validação e liberação humana.

Log: 19/10/2026 — TDD reproduziu duas falhas antes da correção; 90 testes/205 asserções aprovados (vigia+breaker), Pint aprovado. Sem consulta externa, solver, cobrança ou estorno.

## Retomada humana do incidente — 19/10/2026

> **Superado pela limpeza seletiva de19/10:** Chrome antigo/display90, atendente antigo e VNC5901 foram encerrados. Não executar os comandos desta seção sobre o perfil novo; ele está autenticado no display93 e sem CDP. Ver registro de limpeza abaixo.

Estado medido: Chrome PID37387/perfil govbr, display90/CDP37953; VNC5901 já vivo; MTE atendente vivo, sessão EXPIRADA; manter parado. Conferir novamente os processos antes de executar. Não usar `abrir` sobre esse perfil: o script cria outro display. Não usar `--relogar` sem autorização: injeta chave2Captcha e pode gastar solver.

No computador do operador, reutilizando a senha VNC já recebida privadamente:

```bash
ssh -N -L 5901:172.18.0.6:5901 root@oficialdata.com.br
```

Abrir o viewer VNC em `127.0.0.1:5901`; no Chrome existente, entrar no gov.br com e-CNPJ e resolver captcha manualmente. IP/display/porta são fotografia de19/10, não constantes de configuração. Se não tiver a senha existente, criar acesso VNC paralelo ao MESMO display (não relança Chrome), no servidor:

```bash
docker exec -it -u root oficialdata-rpa-1 x11vnc -storepasswd /tmp/login-humano-govbr/senha-operador
docker exec -d -u root oficialdata-rpa-1 x11vnc -display :90 -noshm -rfbauth /tmp/login-humano-govbr/senha-operador -rfbport 5906 -listen 0.0.0.0 -forever -shared
```

Nesse caso o túnel é `ssh -N -L 5906:172.18.0.6:5906 root@oficialdata.com.br`, viewer `127.0.0.1:5906`. Não abrir porta pública/iptables. Depois de logar, no servidor:

```bash
docker/rpa/ferramentas/login-humano-vnc.sh encadear --rotulo govbr --alvos mte,ccc,jucees,jucemg,jucese
docker/rpa/ferramentas/login-humano-vnc.sh manter --rotulo govbr --alvos jucees,jucese,jucemg,ccc,mte,pdpjprocessos,pdpjseeu --intervalo 5
docker/rpa/ferramentas/login-humano-vnc.sh atendente-status --rotulo govbr --qual mte
docker/rpa/ferramentas/login-humano-vnc.sh atendente --rotulo govbr --qual ccc
```

Esperar MTE `sessao: VIVA` e sinais recentes de mte+atendente. Só então liberar a decisão manual pelo console de Fontes/Integrações ou tinker (não executado nesta sessão):

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tinker --execute='$v=app(App\Services\Rpa\JuntasSessaoVigia::class)->verificar(false); if(isset($v["mte"]) || isset($v["mte_atendente"])) { throw new RuntimeException("MTE ainda sem recuperação"); } $s=json_decode(Illuminate\Support\Facades\Storage::disk("local")->get("rpa/mte/status.json"),true); if(($s["sessao"]??null)!=="VIVA") { throw new RuntimeException("Sessão MTE não está VIVA"); } app(App\Services\Admin\IntegracaoStatusEditor::class)->automatizar(App\Models\IntegracaoStatus::where("chave","mte_certidao_debitos")->firstOrFail(),1);'
```

Os comandos de retomada não emitem certidão de teste nem autorizam retry de lote. Gastos de solver, revenda, nova cobrança e estorno continuam sujeitos ao OK expresso do operador. PE tem login configurado, mas aceitação/consentimento só se comprovam com operação autorizada. SIGEF/TJTO/transporte têm retomadas próprias; não relançar Chrome de outro perfil.

## Login humano confirmado visualmente — 19/10/2026

- [x] Perfil separado `/tmp/govbr-diagnostico-20261019/perfil`, display93: captura X11 confirma `/Certidao/Emitir`, nome do titular, opção Sair, formulário de emissão e contador de sessão ativo. Nenhuma confirmação de login pendente; não foi emitida certidão.
- [ ] Sessão nova ainda não ligada ao atendente/keep-alive, pois o Chrome foi aberto sem CDP para diagnóstico. Preservar esse navegador e os perfis anteriores até concluir o mapeamento das dependências; outra sessão de execução informada. O sucesso manual não altera gates nem comprova recuperação automática.

Log19/10/2026 — Login comprovado pela tela do MTE, sem VNC público ou automação de login; integração aos robôs continua pendente. Evidências em `assets-privados/govbr-diagnostico-20261019/evidencias.json`.

## Limpeza seletiva do perfil expirado — 19/10/2026

- [x] Alinhado com a outra sessão responsável pelo diagnóstico e revisão Astra: perfil novo `/tmp/govbr-diagnostico-20261019/perfil`, Chrome79561/Xvfb79553/display93 autenticado, sem CDP; preservado sem restart, sem cópia de cookies. A outra sessão confirmou não estar usando90/92.
- [x] Antes de encerrar: perfil antigo90 só mostrava gov.br/login e MTE/Entrar; filas MTE/CCC/TJTO/transporte sem pedidos. MTE permanecia fora/manual. Atendente75702 ainda dependia do CDP37953 expirado.
- [x] Encerrados graciosamente somente atendente75702, Chrome37387, VNC39295 e Xvfb37372/display90. Treze processos do Chrome antigo desapareceram; RSS somado antes1817MiB, inclui memória compartilhada e não representa RAM física exclusiva. Sem forçar processos residuais.
- [x] Perfil antigo preservado em disco; remover cookies/arquivos não é necessário para liberar RAM. Removidas somente as duas regras5901 criadas por esta sessão. Novo Chrome/display93 e TJSP37910/Xvfb37907/display92 preservados; TJSP tem dependências próprias ainda não migradas.
- [ ] Integrar sessão nova ao atendente/keep-alive por mecanismo validado. Chrome novo sem CDP não pode receber o atendente atual; login manual não libera venda. Não reiniciar a sessão autenticada nem copiar cookies como atalho.

Log19/10/2026 — Limpeza operacional solicitada pelo usuário, coordenada entre sessões, sem restart de container, emissão, solver, cobrança ou estorno; confirmação final MTE fora/manual. Comandos antigos de retomada90 superados.

## Contador de sessão e depuração sem restart — 19/10/2026

- [x] Investigação com Astra: bundle público `_contadorTempoSessaoPartial.js` lê `window.dtExpiraMs` uma vez, subtrai `Date.now()` e atualiza texto a cada1s; não renova, não consulta servidor nem reage a atividade. Minutos usam `%3600000`, omitindo horas; pode parar em “Sessão expirada!” numa virada de hora. Não usar esse texto como gate de saúde.
- [x] Leitura autenticada13:54UTC: `dtExpiraMs=63928017412000`, relógioUnix `1792418046737`, contador42m45s e formulário presente. Campo corresponde numericamente a milissegundos desde0001; subtrair62135596800000 produz19/10/2026 14:36:52 se interpretadoUTC. É hipótese forte de erro de época da origem, não comprovação do fuso nem TTL servidor. A diferença de épocas tem módulo1h zero, mascarando o erro na tela.
- [x] Duas GETs autenticadas de `/Certidao/Emitir` às13:54UTC retornaram200/formulário sem seguir SSO, sem emissão. Parser inicial não capturou o timestamp envolvido em `JSON.parse`; não existe amostra válida do prazo dessas respostas. Medição posterior14:08 não aconteceu: nova conexão aguardou consentimento humano. Retomada15:28 encontrou texto de sessão expirada, ainda sem comprovação da expiração no servidor.
- [x] Humano ativou depuração no Chrome existente por `chrome://inspect/#remote-debugging`, sem restart. Porta local9222/browserWebSocket funciona após diálogo Permitir; `/json/version` e `/json/list` retornam404. Cliente `cdp-cru` atual usa essas rotas; não atende este modo sem adaptação. Keep-alive desconecta por ciclo: conexão persistente consentida precisa ser validada antes de operar. Endpoint local não foi publicado no firewall.
- [ ] Validar renovação com duas leituras controladas de formulário, comparando timestamps brutos antes/depois da metade da janela e acesso além do prazo inicial; distinguir renovação da aplicação de reentrada SSO. Não concluir sessão eterna a partir de um avanço. ASP.NET pode renovar só depois da metade e a primeira resposta ainda renderizar ticket antigo.

Artefatos sanitizados: `assets-privados/govbr-diagnostico-20261019/contador-sessao-evidencias.json` e bundle público `contador-sessao-publico.js`. SHA256 `ee7f1846352a38bbebce6181b31e182350a872c9e99055e43903448c4e2e8ddd`. Fontes primárias: [contador MTE](https://eprocesso.sit.trabalho.gov.br/dist/pages/partials/_contadorTempoSessaoPartial.js?v=7n8YRjUqOLvrzmGBsx4YI1CocsnpkFXkOQNEjE4ujd0), [Chrome conexão em sessão existente](https://developer.chrome.com/blog/chrome-devtools-mcp-debug-your-browser-session), [ASP.NET sliding expiration](https://learn.microsoft.com/en-us/dotnet/api/microsoft.aspnetcore.authentication.cookies.cookieauthenticationoptions.slidingexpiration).

Log19/10/2026 — Contador auditado com Astra e duas GETs sem emissão; renovação efetiva ainda pendente. Chrome/login preservados; MTE fora/manual, sem solver, cobrança ou estorno.

## Leitura protegida após prazo do contador — 19/10/2026 15:34UTC

- [x] Após consentimento humano, GET controlada de `/Certidao/Emitir` retornou `opaqueredirect`, sem formulário e sem seguir redirect/SSO. Aba humana ainda exibia formulário antigo; acesso protegido já não entregava página autenticada. Isto confirma indisponibilidade da sessão no momento, mas não revela sozinho destino/motivo do redirect nem TTL absoluto.
- [x] Duas leituras13:54UTC não mantiveram acesso até15:34UTC; o intervalo atravessou o prazo provável14:36:52UTC. Não havia keep-alive contínuo validado. Não concluir que visitas regulares falham ou que sliding está desligado.
- [ ] Observação controlada preparada: conexãoWS única, duas GETs de formulário a cada5min por até90min, `redirect:manual`, sem documento/emissão/solver. Aguarda novo consentimento Chrome e relogin humano. Resultado sanitizado em `assets-privados/govbr-diagnostico-20261019/observacao-continua-mte.jsonl`; script transitório host `/tmp/mte-sessao-observar-continuo.cjs`, não serviço de produção. Fonte continua fora/manual.

Log19/10/2026 — Expiração do acesso protegido constatada por resposta real, sem navegar a aba humana. Renovação regular continua em investigação; nenhum gasto ou liberação comercial.

## Relogin e início da medição contínua — 19/10/2026 15:41UTC

- [x] Humano autorizou uma conexãoWS persistente15:36:47UTC e refez login. Captura posterior confirmou formulário e contador59m28. Leituras15:41:48/49UTC responderam200 com formulário, sem redirect e sem emissão. Ambas expuseram `dtExpiraMs=63928024685000`; hipótese de conversão de época resulta16:38:05UTC (13:38SP), ainda sem comprovação do fuso/contrato interno do servidor.
- [ ] Medição em curso: duas GETs a cada5min, sem seguir SSO e sem documento, mantendo uma conexão autorizada. Comparar prazo bruto após≈16:08UTC e verificar acesso além do prazo inicial16:38UTC. Processo transitório tem teto de90min desde15:36UTC e não reabre fonte, não substitui keep-alive/atendente de produção. Log sanitizado `assets-privados/govbr-diagnostico-20261019/observacao-continua-mte.jsonl`.

Log19/10/2026 — Novo login confirmado pelo servidor; observação regular iniciada sem reiniciar Chrome, solver, emissão, cobrança ou estorno. Renovação automática e integração do atendente permanecem pendentes.

## Renovação do prazo comprovada — 19/10/2026 16:12UTC

- [x] Observação contínua com conexão única: duas GETs16:12:02/03UTC responderam200/formulário, sem redirecionamento. A primeira ainda trouxe prazo63928024685000; a segunda63928026722000, avanço2037000ms (33min57s). Isto comprova renovação do prazo apresentado pela aplicação sem reautenticação gov.br, compatível com sliding após metade da janela e ticket antigo no primeiro render. Não comprova ausência de teto absoluto.
- [x] GETs16:17UTC continuaram autenticadas com prazo novo. Pela hipótese de época, deadline avançou de16:38:05 para17:12:02UTC. Aba humana não foi recarregada: seu contador pode continuar no prazo antigo.
- [ ] Confirmar acesso além do prazo inicial16:38UTC e novo avanço posterior. Manter registro de que script é diagnóstico transitório, não atendente/keep-alive de produção; fonte continua fora/manual.

Log19/10/2026 — Renovação real do prazo observada sem SSO, emissão, solver ou gasto; evidência no log sanitizado de observação contínua.

## Retomada pelo Claude Code — atendente no Chrome logado — 19/10/2026 (noite)

- [x] Assumido o trabalho deixado sem commit: `cdp-browser-ws.mjs` (conexão pelo `DevToolsActivePort` do perfil, Chrome aberto sem porta de automação, depuração ligada em `chrome://inspect`) + `--browser-ws-perfil` no atendente. Commit `dca8f5c3`.
- [x] Keep-alive dentro do atendente: com a sessão VIVA ele visita `/Certidao/Emitir` a cada `--renovar-s` (padrão 600 s). A sessão logada às 13:41 venceu às 14:42 justamente por ficar ociosa depois que a observação transitória parou. Lançador: `login-humano-vnc.sh atendente --rotulo govbr --qual mte --browser-ws-perfil /tmp/govbr-diagnostico-20261019/perfil` (copia o conector; cada conexão nova pede "Permitir" humano no Chrome).
- [x] Vigia: o sinal `mte` passa a ser a `sessao` que o atendente conferiu (`rpa/mte/status.json`: VIVA → VIVO, EXPIRADA → CAIU). O `manter` antigo não fala com este Chrome, e sem isso a venda nunca reabria (`mte: silencio`).
- [x] Relogin humano pelo VNC (display :93, porta 5902 só para o IP do operador) às ~19:40; atendente detectou `VIVA` às 19:41.

Log: 19/10/2026 — atendente religado no Chrome logado, keep-alive e sinal de sessão do vigia; testes Node 10/10 e vigia 42/42. Sem emissão de teste antes da reabertura.

## Conexão caída deixa de parecer sessão viva — 20/10/2026

- [x] `mte-atendente.mjs` publica `sessao: SEM_CONEXAO` quando não alcança o Chrome (morto ou "Permitir" pendente) e volta a tentar a cada 60 s; antes o `status.json` seguia `VIVA` e a nova tentativa só saía em 600 s. O vigia lê `SEM_CONEXAO` como `SEM_CHROME` (motivo `sem_chrome`), tira a venda e o alerta pede o Permitir no VNC. Frente: [sessões logadas](../../plataforma/rpa/sessoes-logadas.md).
- [x] **Ativação em20/10 às14:56UTC:** cópia corrigida carregada, atendente reiniciado com autorização do usuário, fila vazia e Chrome preservado. `SEM_CONEXAO` observado e reconhecido pelo vigia como `sem_chrome`.
- [x] Consentimento humano confirmado em20/10; atendente passou de `SEM_CONEXAO` para `EXPIRADA` às17:47UTC. A conexão foi recuperada; a sessão do portal não.
- [ ] `AGUARDANDO_INTERVENCAO_HUMANA`: concluir login oficial em nova aba no Chrome/display93; validar volta aVIVA. Backup preparado em `/estado/mte-atendente/recuperacao-20261020/`. Nenhuma emissão nesta retomada.

Log: 20/10/2026 — `SEM_CONEXAO` no atendente e no vigia; testes Node8/8. Na retomada14:56UTC, atendente reiniciado e patch ativo; aguarda consentimento humano para validar recuperação.

### Acúmulo de confirmações e abas — 20/10

Operador relatou muitas confirmações de depuração e abas. Inspeção confirmou um
único atendente MTE; falha de conexão reiniciava tentativa após cada ciclo e falha
na sonda descartava referências sem encerrar conexão/aba anteriores.
Atendente pausado com fila vazia e Chrome preservado.

Correção implementada: uma tentativa consentida por ativação; após recusa/timeout
ou queda da conexão, reativação explícita necessária. Erro de navegação preserva
conexão viva e aba; aba própria registrada por targetId privado e reutilizada após
reativação. Não adota/fecha abas humanas por URL. Abas antigas sem registro não são
fechadas em lote.11 testes MTE e4 do conector aprovados.
Estado desta correção: `CONCLUIDA_E_VALIDADA` para conexão persistente, reuso de aba
e retorno da sonda à rota de emissão (não para nova emissão E2E). Operador confirmou tela livre;
versão implantada e ativada às20:51UTC, após repetir15 testes aprovados. Backup em
`/estado/mte-atendente/backup-dialogos-20261020/`. Uma solicitação nova aguarda
consentimento, aceito às21:52UTC; sonda publicou VIVA às21:52:48UTC. VNC anterior havia expirado;
reaberto por30min somente para o IP autorizado, sem reiniciar Chrome.

Log21:52UTC — Falha de recursão no fechamento WebSocket corrigida e coberta por teste;
16 testes aprovados. Login humano e consentimento concluídos; um atendente ativo,
VIVA e atendidos0. Nove abas observadas: seis TJSP, duas MTE, uma interna; preservadas.
VNC e regras temporárias encerrados após validação, mantendo Chrome e atendente.
Venda ainda `fora/auto` por motivo antigo `Sessão: mte (sem_chrome)` na leitura21:53;
aguarda reconciliação periódica do vigia. Não forçar decisão manual nem afirmar nova emissão.



## Infraestrutura central — 20/10/2026, retomada noturna

Sessão e processos preservados em :93; heartbeat VIVA em23:58UTC. Leitura de integracao_statuses: operacional/auto, motivo Sessão e processos dependentes recuperados. Nenhuma emissão ou mudança comercial nesta retomada. VNC fechado e senha exposta substituída privadamente.
Contrato, limites e rollback: [serviço central](../../plataforma/rpa/contrato-sessoes.md). Sem emissão, solver, pagamento ou alteração comercial.


## Recuperação após reboot — 27/10/2026

- [x] Último VIVA de23/10 estava vencido; Chrome93 e atendente ausentes na auditoria. Perfil fechado preservado em backup privado e mesmo navegador recuperado, sem automação de login.
- [x] Login humano confirmado por X11 às11:09 BRT; consentimento do atendente concluído às11:15. Formulário `/Certidao/Emitir`, sessão VIVA e sinais mte/mte_atendente VIVO. Vigia devolveu a venda a operacional/auto às11:16:07, sem alteração manual de gate ou emissão.
- [ ] Acompanhar renovação nesta retomada além da primeira janela; atendente existente retomado com `--renovar-s 600`. Renovação deslizante foi comprovada em19/10, mas não implica sessão eterna nem recuperação automática após reboot.

Log27/10 — Infra, login e conexão recuperados; VIVA e operacional/auto confirmados. [Handoff compartilhado](../../plataforma/rpa/handoff-pos-reboot.md), evidência e limites no ledger.

## Manutenção contínua — 27/10/2026 (noite)

- [x] Linha do tempo real: login≈11:09, último VIVO14:31:52, queda14:37:35. Sessão superou1h; causa da expiração posterior não comprovada. Atendente antigo não registrava cada sonda.
- [x] Implantada sonda leve no próprio Chrome, sem reload/redirect, máximo5min, teto10s, confirmação do formulário em resposta nova e registro de prazo/HTTP/causa/duração. Uma aba e uma conexão; não emitir nem exportar cookies.
- [x] Login humano e consentimento noturnos concluídos; primeira prova20:54:57 BRT: HTTP200, formulário confirmado,43ms, prazo bruto63928745637000. Atendente780462 VIVA, atendidos0. Comercial retornou a operacional/auto às20:55:21.
- [x] Avanços de prazo observados às21:29:58,22:00:01 e22:30:02 BRT; formulário novo permaneceu HTTP200 além da janela inicial, sem restart.
- [ ] Observar4h/8h. Operação contínua não equivale a garantia de sessão ilimitada; origem pode revogar acesso.

Log27/10 à noite —18 testes MTE aprovados; implantação por hunks próprios e Chrome preservado. [Playbook](mte-certidao.md#playbook-de-manutenção-contínua--27102026) e ledger atualizados. VNC encerrado após prova inicial.


## Revalidação operacional — 30/10/2026

- [ ] Sessão atual não confirmada: HTTP502 tanto na sonda do Chrome93 quanto em GET anônimo do host e container.
- [x] Chrome/perfil/atendente preservados; fonte permanece fora/auto.

Log30/10 — Origem/rede responde502 independentemente do Chrome; causa final não isolada.
Preservar sessão e aguardar recuperação HTTP antes de pedir login. Prova no [ledger](smokes.md).
