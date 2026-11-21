---
status: em-andamento
atualizado: 2026-10-20
owner: Codex-infra
tags: [rpa, chrome, infraestrutura, contratos, supervisao]
---

# Infraestrutura comum de navegadores e RPAs

## Coordenação antes de implantação compartilhada

Pedido20/10: abrange todas as fontes próprias (Receita, Caixa, ministérios, juntas,
cartórios, tribunais e demais órgãos), com adaptação por capacidade, sem padronizar
autenticações distintas nem transformar HTTP/API em navegador.

Planos lidos: [monitor](../camada-consultas/monitor-fontes-proprias.md),
[TJSP Jus](sessao-eproc-tjsp-jus.md), [sessões](sessoes-logadas.md),
[inventário de origens](../../provedores/origens.md).

**Reserva de escrita desta sessão, efetiva antes de nova implantação:**

| Responsável | Arquivos/serviços sob sua responsabilidade | Limite |
|---|---|---|
| Codex-infra (esta sessão) | `docker/rpa/infra/`, testes `docker/rpa/testes/infra-*`, `scripts/rpa/`, este contrato; recuperador e inventário já alterados nesta retomada | Núcleo novo e testes isolados primeiro; implantação compartilhada aguarda coordenação |
| Agente do monitor | `PainelSessoes`, tela/admin, catálogo de provas, canários de porta, WhatsApp, `monitor-fontes-proprias.md` | Consome sinais; não inicia/encerra Chrome, não conecta CDP autenticado, não copia perfil |
| Agente eproc TJSP | `eproc-jus-manter.mjs`, adaptador/seletores TJSP, ficha/ledger e plano TJSP | Usa API de infraestrutura; não altera MTE/display93 nem o supervisor comum |
| Edição coordenada, sem escritor simultâneo | `JuntasSessaoVigia.php`, `CatalogoSessoes.php`, `login-humano-vnc.sh`, `cdp-*.mjs`, `docker-compose.yml`, Dockerfiles, launchers `src/navegador*.js`, `routes/console.php` | Proposta de hunk e integração por um responsável; não sobrescrever alterações |

Os agentes externos não aparecem no canal de colaboração desta sessão. O usuário comunicou
a divisão e o agente do monitor registrou o aceite abaixo. O agente TJSP está aguardando,
conforme o usuário. Conflitos novos devem ser registrados aqui antes da edição compartilhada.
As mudanças do religador/MTE anteriores a esse pedido estão registradas em sessões logadas.

## Coordenação — monitoramento

**Aceite do agente do monitor (20/10, Claude):** esta frente fica só com monitoramento e interface.
Não altero inicialização/encerramento/reinício de Chrome, containers ou atendentes; perfis, cookies,
sessões, CDP, VNC, Dockerfiles, `docker-compose.yml`, `scripts/rpa/`, `docker/rpa/infra/`,
lançadores; autenticação, keep-alive ou recuperação de sessão. Não rodo sonda nova que abra
navegador. Processo vivo ou CDP acessível não contam como prova; falta de prova aparece como
"sem prova" na tela.

| Situação | Arquivos |
|---|---|
| Já commitados hoje | `app/Services/Consultas/Saude/FonteSaudeService.php` (`202` neutro, `5643c725`); `tests/Pest.php`, `tests/phpunit-rpa.xml`, `tests/Feature/Rpa/PesquisaPreviaEntregaTardiaTest.php` (`5e186a6c`); docs `saude-fontes.md`, `monitor-fontes-proprias.md`, ONR e handoff |
| Em alteração agora (etapa 1, tarefa 1) | novo `app/Services/Consultas/Saude/ProvaDeVida.php`; **uma linha** no ramo verde de `app/Console/Commands/RpaCanarioCommand.php` e de `app/Console/Commands/CanarioTribunalCommand.php` (grava a hora do canário que passou; não muda cadência nem o que o canário abre); testes `tests/Feature/Saude/ProvaDeVidaTest.php`, `CanarioRetryDiarioTest.php`, `CanarioTribunalTest.php` |
| Botão "Verificar agora" (20/10, tarde) | novos `app/Services/Consultas/Saude/VerificacaoManual.php` e `app/Jobs/VerificarFonteManualJob.php` (roda canário existente em processo próprio, sem navegador); `RpaCanarioCommand::ALVOS` passou a `public` (só leitura da lista); rota POST admin em `routes/web.php`; view `sessoes/fontes.blade.php` |
| Etapa 2a (20/10, tarde) | novos `app/Services/Consultas/Saude/PortaDeVenda.php`, `app/Jobs/AvisarPortaAdminJob.php`; `RpaCanarioPublicoCommand.php` (chama o `PortaDeVenda` após cada medição); `CanariosHttpPublicos.php` (flag `derruba_venda`; nenhum alvo novo, nenhuma sonda nova); `PainelFontesProprias.php` e a view (estado "em confirmação") |
| Etapa 2b, leva 1 (20/10) | `CanariosHttpPublicos.php`: 8 alvos HTTP novos (e-SAJ certidões TJSP/TJMS/TJAL, STJ, CNJ, Bombeiros SP, CADIN SP, TJRS), um GET da página de entrada, sem navegador nem captcha; `PortaDeVenda.php` (trava `jaPassou`) |
| Etapa 2b, leva 2 (20/10, noite) | `CanariosHttpPublicos.php`: tipo `json` (API sem documento) e alvos TCU, BCB, TJMT SEC (sec-api e sec2gestao), TJDFT CNC, PJe TJDFT 1º/2º e TJBA SAJ, um GET cada, saída direta, sem navegador, captcha resolvido ou CPF/CNPJ; testes em `tests/Feature/Rpa/CanarioHttpPublicoTest.php` |
| Decisões do Felipe (20/10, noite) | `FonteRegistry`/`FonteSaudeService` (`bloqueioHumano`, `fechadaAMao`), `ProcessarConsultaJob` (sonda), suspensão de TJTO certidões e CETESB pelo console; `PjeConsultaApiProvider::porta()` + `saude:porta-pje` (botão manual, um GET, sem navegador nem captcha; nada agendado); painel de quatro perguntas; leva 3 HTTP (TJBA certidões/PJe, TJMT processos, PGE-SP). Nada de sessão TJTO, Chrome ou nó RPA |
| Etapa 1, já commitada (tarefas 2–3) | novo `app/Services/Consultas/Saude/PainelFontesProprias.php`; `AdminSessoesController.php` (método `fontes`); `routes/web.php` (1 rota GET admin); `app/Support/AdminNav.php` (abas do grupo `sessoes`); nova view `resources/views/autenticado/admin/sessoes/fontes.blade.php`; testes em `tests/Feature/Saude/` e `tests/Feature/Admin/` |
| Só leitura, sem edição | `JuntasSessaoVigia.php` (`estados()`, `mapaVenda()`, `catalogo()`), `CatalogoSessoes.php`, `routes/console.php`. Se precisar editar, registro o hunk aqui antes |

- O painel consome o **Sinal para o monitor v1** quando ele existir; até lá lê os sinais atuais
  (cache e `status.json` via vigia). Prova vencida aparece como sem prova, nunca como ok.
- Validação visual da tela (desktop/celular, claro/escuro) usa navegador descartável próprio, sem
  perfil, nó RPA ou CDP dos Chromes logados.
- Teste de porta por navegador (etapa 3 do monitor) espera esta infraestrutura comum; o de HTTP não
  abre navegador.

## Registro de alteração — frente de certidões (03/11/2026, Claude)

Conforme a regra desta página ("conflitos novos devem ser registrados aqui antes da edição
compartilhada"). Escopo mínimo e **sem tocar em arquivo reservado**:

| Arquivo | O quê | Por quê |
|---|---|---|
| `app/Services/Consultas/Saude/PortaDeVendaSessoes.php` (**novo**) | lê `JuntasSessaoVigia::estados()`/`mapaVenda()` e chama `PortaDeVenda::registrar()` | fonte com sessão morta continuava à venda na tela e na API |
| `app/Console/Commands/RpaJuntasVigiarCommand.php` | +3 linhas: resolve o serviço e relata | o comando já roda de 10 em 10 min, que casa com a janela de confirmação da porta |
| `tests/Feature/Saude/PortaDeVendaSessoesTest.php` (**novo**) | 7 casos | — |

**Não foram editados** `PortaDeVenda.php`, `FonteSaudeService.php`, `PainelFontesProprias.php`,
`JuntasSessaoVigia.php`, Dockerfiles, `docker-compose.yml` nem `scripts/rpa/`. O hunk do `image:`
do compose para o rebuild do `rpa-1` está **proposto, não aplicado**, em
[`rebuild-rpa-1.md`](rebuild-rpa-1.md) §4.

⚠️ Observado ao rodar a suíte: `tests/Feature/Saude/PainelFontesPropriasTest.php` tem **13 casos
vermelhos** (ex.: `linhaDoPainel('ceis')['portal']`), de trabalho em curso de outra sessão — não
foram tocados. Os 7 do arquivo novo passam.

Análise que motivou a mudança: [organizacao-da-frota.md](organizacao-da-frota.md) §F5.

## Contrato v1

**Reserva adicional20/10, após relato de diálogos/abas duplicados pelo operador:**
Codex-infra altera `cdp-browser-ws.mjs` (reutilização de aba por targetId privado,
fechamento de socket com erro e inventário de origens sem URLs sensíveis) e
`mte-atendente.mjs` (uma tentativa consentida por ativação e preservação de conexão
em erro de navegação). Implantação somente em `/estado/mte-atendente`; demais
cópias de conectores não são substituídas. Monitor/TJSP preservados. Testes específicos
em `cdp-browser-ws.test.js` e `mte-atendente.test.js`. Sem aprovação automática de diálogo.

Um **nó** possui executável e volume; uma **instância** identifica órgão/conta/ambiente;
um **perfil** pertence exclusivamente a uma instância. Identificadores opacos, sem CPF/CNPJ.
Fontes comerciais referenciam a instância e o sinal funcional correspondente, nunca apenas PID.

- Modos: `persistente` (perfil em volume privado), `descartavel` (perfil único por tarefa),
  `externo` (Chrome já existente: observar, nunca iniciar/parar/migrar automaticamente).
- Sessão: `sem_login`, `humana`, `servico`; `http` é adaptador sem Chrome.
- CDP exclusivamente loopback; não há API remota de execução arbitrária, cookies ou JavaScript.
- Manifesto declara nó, id, identidade opaca, diretório absoluto, display, limites,
  modo de sessão, política de reinício e sondas gratuitas permitidas.
- Uma trava exclusiva por perfil protege toda operação de ciclo de vida; leases de tarefas
  impedem parada durante consultas. Processo é identificado por PID **e** início do processo
  **e** argumentos/perfil. PID reciclado nunca autoriza sinal.
- Novos perfis persistentes ficam em volume dedicado por nó. Nunca copiar perfil vivo.
  Migração dos perfis `/tmp` exige parada graciosa coordenada, backup privado,
  cópia com permissões, validação e rollback; não inclui exportação de cookies.
- Supervisão distingue processo, CDP, sessão, formulário e consulta. CDP saudável não é
  disponibilidade comercial. Probe nunca resolve CAPTCHA, usa proxy tarifado ou emite documento.
- Expiração humana gera `AGUARDANDO_INTERVENCAO_HUMANA`; não entra em loop de login.
  Persistência de perfil preserva armazenamento legítimo, não garante cookie de sessão após reboot.
- Backoff/circuit breaker por instância; falha de um órgão não reinicia os demais.
- Limites de concorrência por nó/instância; CPU/memória observadas pelo host.
  Não matar sessão humana para cumprir orçamento; adiar novas tarefas e emitir sinal.
- VNC temporário autenticado, túnel SSH, prazo e encerramento explícito; não é serviço público.
- Nada de stealth, spoofing de fingerprint, mouse “humano” para evasão ou solver de login.
  Cadência serve para respeitar capacidade e TTL, não para disfarçar automação.

### Sinal para o monitor

JSON versão1, sem segredos:
`{versao, instancia, no, observado_em, processo, cdp, sessao, funcional, motivo, proxima_tentativa_em}`.
`funcional`: `{nivel: nenhum|formulario|consulta, estado: desconhecido|ok|falha,
aferido_em, valido_ate}`. Prova vencida vira desconhecida, não OK.
`sessao`: `nao_aplicavel|desconhecida|ativa|expirada|aguardando_humano`.
Falha técnica não vira “não encontrado”. O monitor continua dono do breaker/notificações;
a infraestrutura não altera `integracao_statuses` diretamente.

Compatibilidade: preservar os `status.json` e sinais existentes via adaptador; nenhuma
migração simultânea de todos os RPAs. ONR continua no nó/volume próprios, CRF mantém
egresso próprio, CJF/CEAT mantêm navegadores de tarefa. Receita no nó remoto exige agente
local e manifesto, não copiar perfil para a VPS.

## Entrega e validação

- [x] Planos existentes e serviços/volumes lidos; fronteiras documentadas.
- [x] Usuário confirmou envio da divisão; aceite específico do monitor registrado abaixo da reserva; TJSP aguardando.
- [x] Núcleo de manifesto, decisão de recuperação e projeção de sinais testado.
- [x] Executor com trava/leases/identidade e capacidade por nó testado em subprocessos e diretórios descartáveis (7 cenários).
- [x] Piloto Chrome153.0.8010.36 em container sem rede: início, CDP, duplicação recusada,
  parada graciosa e perfil preservado no relançamento. Não é migração de produção.
- [ ] Migração gradual autorizada, com smokes e rollback por origem.
- [ ] Cobertura de todos os executores próprios, sem confundir inventário com adoção.

### Observação implantada — 20/10, 17:40UTC

`rpa-infra-observador.timer` habilitado no host, após120s do boot e a cada120s.
Serviço roda `observador.mjs` como www-data no rpa-1; módulos e catálogo em
`/estado/infra-v1`, volume persistente. Não controla Chrome nem adquire leases.
Catálogo inicial: eproc legado, MTE consentido e gov.br legado. Demais nós ainda
não adotados; telemetria existente do host continua responsável por CPU/memória.

Sinais em `storage/app/private/rpa/infra/sinais.json` (dentro do rpa-1:
`/dados/app/private/rpa/infra/sinais.json`), modo600, atualização atômica.
Monitor deve verificar `observado_em`; mais de5min significa observação vencida.
Primeiro ciclo: eproc vivo/CDP ok; MTE vivo/observação restrita sem conexão nova;
gov.br ausente. Todos com funcional desconhecido, sem alteração de venda.
MTE sessão continua vindo do atendente/vigia, não deste observador de processos.

Verificação: `systemctl show rpa-infra-observador.service -p Result -p ExecMainStatus`;
`systemctl is-enabled rpa-infra-observador.timer`; ler o JSON acima.
Rollback desta adoção: `systemctl disable --now rpa-infra-observador.timer`.
Não apagar perfis nem reiniciar containers. O ensaio de reboot foi restrito à
validação das unidades e habilitação: nenhum reboot real foi executado.
Dois testes do observador passaram; piloto Chrome real repetido após mudanças,
novamente aprovado sem rede e com perfil preservado. Validação inicial de unidades
falhou no sandbox (`SO_PASSCRED`); repetida no host com sucesso.

## Log

- 20/10 — Escopo ampliado pelo usuário; reservas e contrato v1 publicados antes de novas
  mudanças compartilhadas. Produção ainda usa os executores existentes.
- 20/10 — Núcleo em `docker/rpa/infra/{contrato,gestor,cli}.mjs`; CLI local com
  flock por nó, leases ligados ao início do processo, recusa de perfil duplicado/symlink,
  parada graciosa e perfil preservado. Teste concorrente inicia exatamente um processo.
  Piloto Chrome sem rede em investigação: primeiro falhou por home somente leitura
  (crashpad); segunda tentativa teve SIGABRT no limite128 threads/processos. Nenhum
  container ou perfil de produção alterado.
- 20/10 — Piloto aprovado com home temporário gravável,768MB e limite256 processos/threads,
  CPU0,4, rede desabilitada e sem volumes/credenciais de produção.7 testes do núcleo
  aprovados no host, incluindo supervisão/cooldown e isolamento da sondaCDP.
  CLI disponível: `node docker/rpa/infra/cli.mjs <catalogo.json> <instancia> observar`.
  `supervisionar` persiste tentativas antes de iniciar e não reabre venda;
  `iniciar`/`parar` não devem ser usados pelos agentes de interface.
  Catálogo produtivo/adaptadores funcionais e agendamento do novo núcleo ainda pendentes.
