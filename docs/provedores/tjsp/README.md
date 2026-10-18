---
status: em-andamento
atualizado: 2026-10-18
owner: OficialData
tags: [judicial, tribunal, tjsp]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJSP — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **SP**.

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
`tjsp:estrutura-vigilancia` mostra o delta aditivo da migration existente; sem `--aplicar` não
executa DDL. Prévia no banco `oficialdata` conferida: três tabelas novas e quatro timestamps
nullable, sem reescrita de colunas ou remoção de dados. Delta instalado apenas em
`oficialdata_test`; produção permanece sem esse delta. [Schema](../../plataforma/schema.md).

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
- [ ] Consulta eproc CNJ em2º/turmas, migrado, documentos e sigilo com controles próprios:
  solver/proxy exigem autorização específica pendente; configuração continua só1º=>SP.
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
| L2.1 — eproc público por CNJ | Formulário anônimo SP/TJSP/TUR, código existente só1º=>SP; navegador direto parou no Turnstile sem POST | Orçamento específico do executor solver/proxy e controles positivos 2º/turmas, migrado/sigilo; não depende de conta processual |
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
| CNJ público2º/turmas | Mesmo orçamento; dois candidatos2º localizados no índice da conta1, ainda sem validação na porta pública; controle positivo de turmas ainda falta | Validar valores TJSP/TUR antes de ampliar config; recurso/migração não provados por formulário |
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

Separar e-SAJ, eproc por sessão, índice nominal de distribuições e certidões. Índice diário não é todo o acervo antigo; migração pode conservar o CNJ e congelar o histórico no sistema antigo. Não usar a OAB pessoal do Felipe. Decisão de unificar cards é de produto, não autorização para alterar a UI nesta organização.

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

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.

## Sessão de certidões eproc no vigia compartilhado — 15/10/2026

- [x] Auditoria de sessão/sinais e correção do monitor/contrato, preservando gates.

O comando existente */20 agora relata por tribunal ao mesmo vigia (silêncio em 35min), distinguindo falha técnica e sessão expirada. Jar e prazo declarados atuais preservados; ausência inicial de sessão não inscreve integração artificial. Nenhuma certidão ou processo novo consultado.

Ver [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026).

Log 15/10/2026: sessão de certidões eproc no vigia compartilhado revisado com implementação e produção; evidências e limites no ledger do órgão.
