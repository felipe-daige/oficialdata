---
status: em-andamento
atualizado: 2026-10-30
owner: Codex-infra
tags: [rpa, sessoes, chrome, contrato]
---

# Serviço central de abas com lease

**Retomada após reboot:** fatos atuais, implantação seletiva e dependências das três
frentes em [handoff pós-reboot](handoff-pos-reboot.md). Os registros abaixo são históricos.

Complementa [infraestrutura e divisão de responsabilidade](infraestrutura-chromes.md).
Não altera o adaptador eproc, o painel ou regras comerciais. Implementação:
`docker/rpa/infra/sessoes.mjs`; consumidor local confiável, sem endpoint remoto.

## Contrato disponível ao eproc e demais consumidores

```js
import { criarServicoSessoes } from './infra/sessoes.mjs';
const infraestrutura = await criarServicoSessoes({
  catalogo: '/estado/infra-sessoes/catalogo.json',
  consumidor: 'eproc-tjsp-jus',
  tetoMs: 20000,
});
await infraestrutura.comLease('instancia-previamente-adotada', async page => {
  await page.goto(urlOficial, { timeout: 15000 });
  return { url: await page.lerUrl(), html: await page.content() };
});
await infraestrutura.encerrar();
```

A integração específica continua a cargo do Claude do eproc. Não existe instância dedicada
TJSP implantada: `:93` permanece externo e **é recusado por este serviço**. Não conectar
novamente a ele para tentar satisfazer o contrato. Seu adaptador pode receber a interface acima
quando uma instância for adotada e autenticada sob coordenação humana.

- Aba por consumidor, registrada por targetId e geração do navegador; não adota abas por URL.
- Exclusão entre processos via flock por instância, além do limite de leases do gestor.
  Concorrência é recusada (`ABA_EM_USO`/`CAPACIDADE_ESGOTADA`), não enfileirada indefinidamente.
- Lease usa PID e início do processo; tarefa viva não perde proteção por TTL. Callback lento
  impede encerramento do serviço e parada do Chrome. Consumidor deve sempre aguardar operações.
- Métodos: `goto`, `content`, `lerUrl`, `avaliar`, `existe`, `bringToFront`, `url`.
  Não entrega `close`, cookies ou objeto browser. Handle revogado ao terminar callback.
- CDP limitado por timeout; desconexão invalida conexão. Próxima chamada pode reconectar
  apenas às instâncias adotadas com CDP loopback. Nenhuma repetição automática de consulta.
- Operações pendentes são drenadas antes de liberar lease. Em falha técnica, encerra somente
  a aba própria para não reutilizar operação de resultado desconhecido; storage do perfil fica.
- No sucesso, solta attachment e preserva aba e conexão. `encerrar()` solta conexões,
  nunca encerra o Chrome. Crash libera flock; leases mortos são limpos pelo gestor.
- Perfis de sessão humana não podem ser parados pelo gestor; sem migração automática.

## Evidências e implantação de 20/10

- 7 testes do núcleo, 7 do serviço de sessões e 2 do observador aprovados.
- Piloto real Chrome em container sem rede/credenciais: duas abas exclusivas, cookie compartilhado
  legitimamente no perfil, lease bloqueando parada, reconexão, storage e cookie após restart.
- Primeiro piloto falhou: SIGTERM não preservou cookie. Corrigido encerramento gerenciado com
  `Browser.close`; segunda execução passou. Perfil humano/externo continua recusando parada.
- Sandbox encerrou subprocessos flock; testes repetidos no host com sucesso. Não era disputa de aba.
- Código implantado separadamente em `/estado/infra-sessoes/{infra,ferramentas}`. Não substitui
  o conector já carregado pelo MTE ou módulos dos demais agentes.
- Perfil antigo gov.br estava fechado, display90 ausente. Cópia privada para
  `/estado/chromes/govbr-recuperacao/perfil`; original `/tmp/login-humano-govbr/perfil` preservado.
  Primeira cópia não concluiu antes da inicialização: Chrome novo encerrado graciosamente e cópia
  parcial isolada em `perfil-parcial-20261020`. Segunda cópia concluiu antes da nova partida.
- Instância `govbr-recuperacao`, display90; seis abas próprias de diagnóstico. CCC/JUCEES/JUCESE
  em GOVBR; JUCEMG/PDPJ processos/PDPJ SEEU em BROKER. **Nenhuma fonte recuperada para venda**
  por essa inspeção. Login humano pendente; aba CCC colocada à frente, VNC fechado.
- Keep-alive existente reapontado ao perfil persistente com marcador privado `govbr-adotado`.
  Continua usando conector legado; adoção de lease pelo loop ainda pendente. Não chamar isso de
  migração integral. Nenhum solver ou preenchimento automático de autenticação.
- `rpa-sessoes-supervisionar.timer` habilitado: boot120s e intervalo120s, serviço validado.
  Só recupera instância adotada ausente; nenhum encerramento de Chrome, cooldown no núcleo.
  Religador e observador anteriores continuam habilitados. Sem reboot real.
- MTE PID210719/Chrome79561 preservados; heartbeat VIVA às23:58UTC, venda operacional/auto,
  motivo “Sessão e processos dependentes recuperados”. Nenhuma emissão realizada nesta retomada.
- TJTO 1º: Chrome mostrou erro de conexão; 2º: timeout CDP Page.navigate. Heartbeat falso nos
  dois graus. Suspensão das nove certidões e regras comerciais não alteradas.
- VNC sem processo e sem regras5902/5903. Senha exposta substituída em arquivo privado600,
  sem imprimir valor ou abrir porta. Segredo do operador permanece exclusivamente no container.

## Validação e rollback

```bash
node docker/rpa/testes/infra-chromes.test.mjs
node docker/rpa/testes/infra-sessoes.test.mjs
node docker/rpa/testes/infra-observador.test.mjs
systemctl show rpa-sessoes-supervisionar.service -p Result -p ExecMainStatus
systemctl is-enabled rpa-sessoes-supervisionar.timer
docker exec -u www-data oficialdata-rpa-1 node /estado/infra-sessoes/infra/cli.mjs /estado/infra-sessoes/catalogo.json govbr-recuperacao observar
```

Rollback de supervisão: desabilitar somente `rpa-sessoes-supervisionar.timer`; manter Chrome
e perfis. Para devolver keep-alive ao perfil antigo, retirar marcador `govbr-adotado` e reiniciar
somente o processo keep-alive após conferir identidade. O perfil antigo continua fechado:
isso recupera configuração, **não** autenticação. Não executar dois Chromes no mesmo perfil.

## Pendências reais

Autenticação humana CCC/juntas/PDPJ; depois medir todos os formulários e consultas permitidas.
TJTO exige investigação de conectividade/SSO, sem reabrir comercialmente. Migração dos demais
consumidores continua individual; nós ONR, CRF, CJF e Receita não foram alterados. Integração do
eproc depende de instância adotada/autenticada, não da construção da interface de aba.

Log20/10 — Serviço comLease testado e implantado isoladamente; perfil legado recuperado em volume,
supervisão instalada, sessões MTE/eproc preservadas; fontes que pedem login continuam pendentes.


## Continuação — 20/10, 22:10 BRT

- Keep-alive JUCEES/JUCESE/JUCEMG/CCC/PDPJ adotou `infra/manutencao.mjs`: cada página
  usa comLease, aba persistente própria e exclusão por instância. Regras de classificação/SSO
  permanecem as existentes; nenhuma automação de senha, CAPTCHA ou MFA. Atendente CCC
  ainda usa Puppeteer, portanto a migração dos consumidores não está integralmente concluída.
- Observado lease real do PID231166 no catálogo implantado. Sem reboot ou reinício de Chrome.
- Recuperação de crash fortalecida: marcador privado `.em-uso` identifica tarefa interrompida;
  próxima execução descarta somente a aba própria anterior antes de executar novo callback.
  Se não consegue fechar essa aba, recusa callback e preserva marcador para próxima tentativa.
- 9 testes de sessões, 2 da ponte, 16 de manutenção e 16 de encadeamento aprovados. Piloto
  real sem rede confirmou descarte da aba interrompida e preservação de cookie/storage.
- TJTO: ambos eproc resolvem177.0.107.33, TCP443 excedeu6s; portal institucional respondeu
  TCP em7ms. Host também excedeu5s em HTTPS eproc1. Evidência restringe problema ao caminho
  de rede/endereço dos eproc, mas não distingue firewall remoto, rota ou indisponibilidade.
  Não alterado DNS/proxy/firewall nem suspensões comerciais.
- MTE continua VIVA em21/10 01:10UTC, mais de uma hora após a última entrega.

Rollback apenas da ponte: retirar `RPA_INFRA_CATALOGO` do lançamento do keep-alive e reiniciar
exclusivamente seu processo após conferir identidade. Manter perfil persistente e Chrome :93.
Log20/10 — Keep-alive integrado ao contrato central; recuperação de aba após crash validada;
login humano das seis fontes e conectividade TJTO continuam pendentes.

Log20/10 22:12BRT — Supervisor passou a conferir processo Xvfb, não apenas socket X11 que
pode sobreviver ao reboot. Unidade executada com sucesso, PIDs dos Chromes93/90 e MTE
preservados. Primeira rodada central: JUCEES INDEFINIDO (falha técnica); JUCESE/JUCEMG/CCC
e PDPJ processos CAIU (login pendente); SEEU ainda em verificação no momento deste registro.


## Retomada21/10 — diagnóstico e autenticação humana

JUCEES teve duas páginas de manutenção chegando ao gov.br em2448/2590ms; depois
houve timeout intermitente na preparação de aba. Nova tentativa após liberar sete abas
registradas de manutenção/diagnóstico chegou ao gov.br em2239ms; JUCESE em2461ms.
Não há prova de que carga seja a causa: rpa-1 tinha1,721GiB de2GiB, CPU14,84%.
Nenhuma aba humana nem Chrome93 foi fechada. Login humano ainda não confirmado.

Corrigido diagnóstico: erro de Page.navigate não é sucesso; códigos CDP_TIMEOUT e
CDP_NAVEGACAO/ operação são registrados sem mensagem bruta, URL ou token. Operações
posteriores preservam a causa original mesmo se o consumidor capturar a primeira falha.
33 testes passaram (10 sessões,17 manutenção,6 conector); piloto Chrome isolado também
validou navegação recusada, recuperação e persistência de cookie/storage. Cópia do
conector MTE não foi substituída. Correções instaladas somente no núcleo de90.

VNC temporário privado5902, timeout3600s, senha existente rotacionada em arquivo600,
sem regra pública. Túnel: `ssh -N -L 5902:172.18.0.6:5902 root@179.199.144.223`;
viewer127.0.0.1:5902. Senha consultada exclusivamente pelo operador via SSH em
`/tmp/login-humano-govbr/senha-mte-93.operador`, nunca transcrita no chat.
Keep-alive pausado temporariamente para login sem navegação concorrente.

CCC/JUCEES/JUCESE/JUCEMG usam gov.br, mas cada aplicação precisa concluir seu retorno
SSO e comprovar formulário. PDPJ processos e SEEU usam sso.cloud.pje.jus.br; reutilização
entre eles só será comprovada após login. Sem confirmação humana não declarar recuperação.

Integração eproc conferida somente por leitura de porta-jus.mjs: goto/content/lerUrl e
comLease coincidem com o contrato. Instância dedicada autenticada continua necessária.
CCC/TJTO dependem de API Puppeteer adicional (select/type/click/$eval, navegação e reservas);
não são substituições diretas pela interface mínima. Migração não ativada sem teste funcional
autenticado; nenhum provider eproc ou módulo do monitor alterado.


### Comparativo humano isolado — 21/10/2026

Usuário confirmou que o login funciona no MacBook e autorizou o teste de perfil novo
na VPS. Criado container `rpa-login-humano-diagnostico`, mesma imagem Chrome
153.0.8010.36 e namespace de rede do RPA, volume próprio
`rpa-login-humano-diagnostico:/estado`, memória limitada a1GiB e1CPU.
Display94, perfil `/estado/diagnostico/perfil`, sem CDP, proxy ou atendentes;
entrada oficial `https://www.agiliza.se.gov.br/`. Perfis90/92/93 preservados.
VNC5903 responde RFB; acesso direto restrito ao IP do operador autorizado,
regra com expiração25min e processo VNC com timeout30min. Senha existente
reutilizada sem transcrição. Container persistirá para preservar eventual sessão;
fechar VNC não encerra Chrome. Autenticação e retorno ao portal aguardam o humano;
nenhuma recuperação funcional declarada. Teste altera perfil e isolamento de
processo conjuntamente, não prova individualmente causa de ERL0000900.


### Depuração e pausa central de operação humana — 21/10/2026

Usuário confirmou login bem-sucedido no piloto94. Evidência humana, sem consulta
funcional automatizada. Mesma VPS, rede e versão do Chrome; variáveis alteradas:
perfil novo, container próprio, ausência de CDP e de consumidores. Não atribuir
ERL0000900 a Linux, IP, CDP ou perfil isoladamente. Não requer Windows/proxy neste
momento. Piloto preservado sem CDP; iniciar integração exige consentimento e
validação gradual, sem relançar/copiar o perfil autenticado.

**Invariantes:** aba exclusiva não isola cookies; perfis diferentes isolam storage,
mas o mesmo SSO não prova compatibilidade entre fontes. Perfil não pode ter dois
Chromes escritores. Login humano não comprova consulta nem disponibilidade comercial.
Resultados antigos (ex.: MTE VIVO de17/10 no status agregado govbr) não são evidência
atual; consultar o atendente responsável e a idade da leitura. Isolar por aplicação
quando necessário, mantendo supervisão/contrato comuns; não criar gerenciadores paralelos.

**Correção implantada:** gestor/CLI oferecem `pausar-humano` e `retomar-humano`,
serializados pelo flock já existente. Pausa persistida antes da drenagem, bloqueia
novos leases, iniciar/parar e supervisão automática. Tarefas vivas podem concluir
normalmente e liberar leases. Retomar recusa tarefas ainda ativas. Não há TTL: passagem
do tempo não autoriza a automação a interferir no humano.

```sh
node /estado/infra-sessoes/infra/cli.mjs /estado/infra-sessoes/catalogo.json govbr-recuperacao pausar-humano
# Só entregar o navegador ao humano após PRONTO_PARA_HUMANO (DRENANDO exige aguardar).
# Ao concluir a intervenção:
node /estado/infra-sessoes/infra/cli.mjs /estado/infra-sessoes/catalogo.json govbr-recuperacao retomar-humano
```

Limites: pausa bloqueia novas operações pelos consumidores do núcleo, não desconecta
WebSockets previamente abertos nem impede consumidores legados externos ao lease.
CCC ainda exige coordenação separada; não anunciar exclusão universal antes de migrá-lo.
O navegador piloto94 está fora do catálogo e não recebe CDP/automação por esta mudança.

Validação:19 testes passaram (gestor7, sessões10, ponte2), incluindo pausa com lease
ativo, drenagem, recusa de retomada antecipada, persistência entre processos CLI,
bloqueio de início/parada/supervisão e retomada. Runtime anterior conferido por SHA256,
backup em `/estado/infra-sessoes/rollback-pausa-humana/`. Ensaio no90 sem tarefas:
PRONTO_PARA_HUMANO, supervisão aguardando, adquirir recusado INTERVENCAO_HUMANA e
retomada concluída. Primeira tentativa de adquirir com PID implícito retornou PID
inválido (docker exec tem ppid0); repetida com PID explícito para validar a pausa.
Nenhuma navegação ou emissão no ensaio. Rollback: restaurar somente gestor/cli do
backup após encerrar intervenções e conferir leases. Não remover marcador de pausa
para forçar operação enquanto houver humano utilizando o navegador.


### Adoção consentida e reserva legada — 21/10/2026

`adocao_abas: true` permite comLease em instância externa humana com CDP consentido,
sem transferir ciclo de vida; reinício automático permanece proibido. Default externo
continua recusado. Catálogo do piloto94 instalado em `/estado/diagnostico/catalogo.json`,
instância `jucese-humano`; nenhum manifesto93 foi alterado. Usuário habilitou depuração;
endpoint apareceu, mas primeira conexão não concluiu e retornou FALHA_CDP. Lease
liberado, sem prova funcional das duas páginas JUCESE e sem repetição automática.
Login humano prévio confirmado pelo usuário não equivale à validação comLease.

`reserva-legada.mjs` coordena consumidores existentes pelo mesmo lease e `aba.lock`,
verifica correspondência exata do perfil e recusa externo. CCC usa essa reserva quando
RPA_INFRA_CATALOGO está definido; modo legado permanece compatível sem a variável.
Timeout global da consulta removido para não liberar reserva com consulta ainda em
execução; operações Puppeteer continuam com seus limites. Não houve migração da API
Puppeteer nem atribuição de sessão JUCESE ao CCC. CLI pausa impede entrada antes da
conexão, mas não desconecta conexões legadas já ociosas: não comprova ausência de CDP.

34 testes aprovados (gestor7, sessões14, ponte2, CCC11), incluindo disputa legado vs
comLease, pausa antes de callback, liberação após erro, recusa de perfil errado e
adoção externa explícita. Atendente CCC reiniciado com fila vazia: PID260519,
heartbeat05:18:25Z DESCONHECIDA, sem consulta externa. Backup do script anterior:
`/estado/ccc-atendente/atendente.antes-reserva.mjs`. Rollback exige fila vazia, parar
somente atendente e restaurar script/env anterior; jamais fechar o Chrome. Núcleo
consentido instalado somente no piloto; reserva legada instalada no rpa-principal.


### Validação consentida concluída — 21/10/2026 02:25 BRT

Conexão única mantida aguardando usuário: CONEXAO_SOLICITADA → confirmação humana
→ CONEXAO_AUTORIZADA. comLease em jucese-humano validou /certidao-online/ e
/s/meus-dados no host www.agiliza.se.gov.br como AUTENTICADO, em aba própria.
Serviço desconectou ao final sem fechar Chrome nem aba humana. Nenhuma emissão.
Tentativas anteriores expiraram aguardando autorização; não eram prova de falha
na sessão. Habilitar depuração e consentir uma conexão ativa são etapas distintas.
Não iniciar novas conexões repetidas durante espera humana. Autenticação sobreviveu
a esta integração; duração, keep-alive contínuo e consulta comercial não comprovados.


### Keep-alive consentido JUCESE — 21/10/2026

Mantido motor govbr-manter existente, sem gerenciador paralelo. Ponte aceita agrupamento
opt-in por origem: um serviço/aba/conexão para páginas sequenciais da mesma aplicação,
com origens diferentes separadas. Default por página mantido para consumidores antigos.
RPA_INFRA_INSTANCIA seleciona instância (default govbr-recuperacao); RPA_INFRA_CONSENTIDO=1
habilita agrupamento e espera de consentimento60s, abaixo do teto da visita120s.
criarServicoSessoes aceita consentimentoMs separado do teto de operações; padrão antigo
preservado e limite180s validado. A conexão permanece aberta entre rodadas; lease e
attachment da aba são liberados após cada visita.

Implantação restrita ao piloto rpa-login-humano-diagnostico, PID1348, somente jucese,
intervalo2min, status e logs em /estado/govbr-manter. RPA_TOKEN e TWOCAPTCHA_KEY vazios;
não publica relato comercial nem resolve desafios. Nenhuma emissão. Primeira rodada
05:27:56Z VIVO e lease vazio após confirmação humana. 34 testes passaram (manutenção17,
sessões14, ponte3). Uma invocação anterior usou extensão de teste incorreta; resultado
válido é da execução posterior com govbr-manter.test.js.

Piloto ainda sem supervisão pós-reboot ou migração comercial. Chrome externo nunca é
reiniciado pelo núcleo. Se cair conexão consentida, nova autorização pode ser necessária;
reutilização não promete autorização permanente. Para rollback, pausar instância pelo CLI,
aguardar leases vazios e parar somente PID do manter após conferir cmdline; preservar Chrome
com perfil /estado/diagnostico/perfil. Não usar fechamento do container como rollback.

Segunda rodada05:30:14Z: VIVO, leituras2, reentradas0, leases{}. Nenhum novo consentimento entre rodadas. Prova de manutenção no intervalo real; duração longa permanece pendente.


### Isolamento JUCEES e capacidade — 21/10/2026

Usuário aprovou isolamento também de recursos para fontes delicadas. Novo procedimento
`scripts/rpa/preparar-login-isolado.sh` cria perfil persistente/Chrome humano sem CDP,
container/rede próprios e nenhum binding público. Recusa nomes/URLs inválidos e colisão
de container/volume, sem remover perfis. Imagem fixa existente; 1GiB/1CPU/pids256/shm256MiB.
Limites não são reserva exclusiva; dimensionamento exige medições do host e concorrentes.
Host medido com ~6,9GiB disponíveis e ~2,8GiB swap usada; não prometer CPU/RAM dedicadas
somente por quota. Sem restart automático nesta fase humana. Perfil persiste, mas
recuperação de container/reboot exige procedimento ainda pendente e consentimento.

Aplicado em `rpa-humano-jucees`, volume `rpa-perfil-jucees`, perfil `/estado/sessao/perfil`,
rede bridge própria172.17.0.2; não compartilha namespace com rpa-principal. Display94 é
local ao container (não conflita com94 da JUCESE). Chrome iniciado no Simplifica ES.
Testes de sintaxe, rejeição de identificador/URL e segunda execução recusada; inspect
confirmou1GiB/1CPU e ports{}, ausência de DevToolsActivePort antes do login.
VNC5904 temporário, restrito ao IP autorizado, regra15min/processo20min; RFB validado.
Senha existente reutilizada em arquivo privado, sem registrar valor. Login humano pendente.
JUCESE manteve14 leituras positivas até05:57:06Z (~29min), sem reentrada; Chrome93 intacto.


### Consulta central CCC e reconexões humanas — 21/10/2026 10:35BRT

Adaptador ccc-consulta-central.mjs usa comLease, valida pedido e origem, preenche apenas
formulário CCC e utiliza clicar (Input.dispatchMouseEvent). Requer documento novo após
clique antes de interpretar resultado, preserva parser existente. Teste real gratuito
SP/CNPJ61301776000136: sucesso,1registro,IE105506330112. Não implica migração comercial.
Atendente CCC possui modo opt-in CCC_SESSAO_CENTRAL=1 e RPA_INFRA_INSTANCIA; valida
formulário antes de aceitar pedidos. Instalado no piloto /estado/ccc-atendente, fila
isolada /estado/ccc-piloto preparada; NÃO ligado à fila produtiva.55 testes aprovados.

Após intervalo de horas, CCC manteve sessão durante pausa, voltou VIVO ao retomar.
JUCEES perdeu conexão e mostrou consentimento pendente; JUCESE perdeu processo Chrome.
Cgroups das juntas: oom_kill0, max>0 (limite de memória atingido não prova causa).
JUCESE perfil fechado187MiB copiado em backup privado antes de relançar o processo ausente;
Chrome informou encerramento incorreto e redirecionou ao gov.br. Não apagar perfil/locks.
Backup: /estado/diagnostico/perfil-antes-recuperacao-20261021.tar.gz; não exportar.

comLease pausa instância externa adotada após falha em conectar, antes de liberar lease.
Retomada explicitamente coordenada; não repetir consentimento em loop. Keep-alive distingue
pausa humana de falha técnica. Correção instalada nos dois pilotos das juntas: sinais
AGUARDANDO_INTERVENCAO_HUMANA/PAUSA_OPERACIONAL confirmados. Nenhum Chrome93 alterado.
JUCESE exigiu copiar também govbr-encadear atualizado (export hostDoAlvo) após erro de import
no primeiro relançamento do keep-alive; corrigido e processo confirmado. Supervisão pós-reboot
e implantação comercial continuam pendentes; browser aberto não é prova funcional.


### CCC: fila produtiva adotada — 21/10/2026 14:47 BRT

Log 21/10/2026 14:47 BRT — CCC central ativado na fila produtiva em rpa-ccc-atendente-central, compartilhando namespaces PID/rede e volume de perfil com rpa-humano-ccc; somente a fila CCC montada do storage da aplicação. Consulta gratuita pelo CccConsultaService::consultar (SP, CNPJ empresarial já homologado): sucesso, 1 registro, IE105506330112, 3,03s. Heartbeat17:47:34Z VIVA/atendidos1, keep-alive VIVO17:46:45Z e leases{}; legado ausente e launcher confirmou preservação do central.55 testes Node aprovados, sintaxe Bash válida. CustoR$0, sem emissão, alteração comercial ou reinício do Chrome. Retomada após reinício ainda depende de consentimento; sem restart automático.

O marcador /estado/infra-sessoes/ccc-central-adotado no rpa-principal impede o launcher scripts/rpa/ccc-atendente-seguro.sh de criar consumidor legado. Se o central estiver parado, retorna erro e exige retomada coordenada; processo aberto não prova consulta. Consentimento inicial ampliado para180s, sem ampliar timeout de operações CDP. Não reiniciar Chrome para renovar conexão.

Rollback controlado: drenar fila e confirmar ausência de leases, parar somente rpa-ccc-atendente-central, remover explicitamente o marcador e executar o launcher legado. O perfil legado estava expirado: esse rollback restaura infraestrutura anterior, não disponibilidade. Preservar os dois perfis; nunca executar consumidores concorrentes na mesma fila. Recuperação pós-reboot deste piloto ainda não homologada.


### Falha durante operação consentida — 21/10/2026

O núcleo agora persiste pausa humana antes de invalidar conexão por falha de operação CDP em instância externa adotada. O próximo consumidor não reconecta automaticamente, evitando novos modais em sequência. Timeout de consentimento do keep-alive:180s; operações mantêm seus tetos. Teste cobre ordem adquirir → pausar-humano → liberar. CCC diferencia SEM_CONEXAO de EXPIRADA; Laravel só admite heartbeat VIVA recente. Monitor técnico recente revoga o VIVA anterior. Sonda inicial prevalece sobre sinal persistido anterior (arquivo implantado, ativação dessa linha no próximo início do atendente). Chrome/perfis não reiniciados.

## Recuperação de target em fechamento — 27/10/2026

- [x] Reproduzida falha intermitente no piloto sem rede: após `Target.closeTarget`,
  o Chrome ainda listava a aba interrompida e a tentativa de readotá-la falhava em
  `Target.attachToTarget` ou no comando seguinte (`Session with given id not found`).
- [x] Depois do fechamento aceito, o serviço remove apenas o registro da aba própria
  antes de criar a substituta. Falha no fechamento preserva registro/marcador e recusa
  callback. Nenhuma aba humana ou perfil é removido.
- [x] Regressão falhou antes da correção; 39 testes relacionados passaram depois dela.
  Dois ensaios Chrome reais consecutivos, sem rede/credenciais, confirmaram abas exclusivas,
  proteção contra parada, recuperação de crash e cookie/storage após reinício isolado.
- [x] Hunk instalado com backup nas quatro cópias existentes do núcleo: principal,
  CCC, JUCEES e JUCESE. Não houve substituição em lote de versões nem restart do Chrome90.
  Keep-alive principal já carregado só adota o hunk no próximo reinício coordenado;
  os três mantenedores isolados iniciados nesta retomada já carregam a correção.

Log27/10 — Corrigida corrida reproduzida com Chrome real na recuperação de aba interrompida;
perfis preservados e retomada humana registrada no handoff, sem consulta paga.

## Navegação recusada não invalida conexão consentida — 28/10/2026

`CDP_NAVEGACAO` significa que `Page.navigate` respondeu com `errorText`: o comando
terminou, embora a navegação tenha falhado. O lease devolve a falha ao consumidor,
solta o attachment e limpa o marcador da tarefa, preservando a conexão e a aba própria.
Na próxima rodada pode tentar novamente sem novo consentimento. Timeout/protocolo
desconhecido continuam invalidando conexão e pausando antes de qualquer nova tentativa.

Regressão reproduziu a pausa indevida antes da correção;18 testes do núcleo passaram
depois, incluindo timeout, concorrência e recuperação de aba interrompida. O mantenedor
consentido tem orçamento de3min para conexão mais2min para visita; o teto antigo2min
podia abandonar a visita enquanto o núcleo ainda aguardava consentimento.

Implantação seletiva em JUCESE/JUCEES, então pausadas: preservar versões locais,
adicionar também pausa prévia em timeout nas cópias antigas que ainda não a tinham.
Consumidores saudáveis não foram reiniciados. A correção passa a valer na retomada
consentida; não afirmar recuperação da sessão apenas pela instalação do arquivo.


## Reconstrução dos sinais — 30/10/2026

O mantenedor reconstrói `falhaDesde` pelo histórico JSONL, conservando a primeira leitura
ruim até um VIVO real. Reinício e transição para pausa humana não rejuvenescem a falha.
Regressão reproduzida antes da correção;18 testes do mantenedor aprovados. Transportador
mantém horário do produtor e traduz pausa para INDEFINIDO no contrato central existente.
Patches carregados em CCC/JUCESE/JUCEES pausados; principal ativo recebeu hunk em disco,
sem restart. Estado confirmado e limites no [handoff](handoff-pos-reboot.md#auditoria-atual--30102026-0205-brt).


## O que habilita CDP consentido num perfil — 04/11/2026

`cdp: 'consentido'` pressupõe um Chrome que serve o endpoint WebSocket **sem**
`--remote-debugging-port`. Quem habilita isso é uma pref do perfil, não a linha de comando:

```json
{ "devtools": { "remote_debugging": { "user-enabled": true } } }
```

no `Local State`. Sem ela o Chrome não escreve `DevToolsActivePort` nem escuta porta alguma, e
`conectarPorPerfil` falha antes de existir diálogo a consentir — era a diferença entre o perfil do
CCC e o do `govbr-recuperacao`, isolada por contraste em perfil novo (mesmo binário, mesmos
argumentos, a pref como única variável). A pref não tem MAC de proteção e é gravável por
`ferramentas/cdp-consentir-perfil.mjs`, que recusa com Chrome vivo no perfil — prefs vivem em
memória e o Chrome reescreve o arquivo ao sair, perdendo a edição em silêncio.

A pref **não** substitui o consentimento: `/json/*` continua 404 e cada conexão WebSocket nova
aguarda o "Permitir" humano (medido no perfil novo e no Chrome vivo do CCC). A autonomia vem do cache
`conexoes` de `infra/sessoes.mjs`: um clique por processo consumidor, não por tarefa — e por isso
subir keep-alive sem humano no VNC só queima a janela de 180 s e grava a pausa humana.

Ensaio: `node testes/cdp-consentir-real.mjs --piloto-isolado --display :78`. Unitários:
`testes/cdp-consentir-perfil.test.mjs`. Contexto e runbook do `:90`:
[handoff de 04/11](handoff-2026-11-04-sessoes-govbr-porta-automacao.md) § 4.
