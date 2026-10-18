---
status: em-andamento
atualizado: 2026-10-18
owner: OficialData
tags: [provedor, evidencias, tjsp]
---

# TJSP — provas e smokes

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

O comando existente */20 agora relata por tribunal ao mesmo vigia (silêncio em 35min), distinguindo falha técnica e sessão expirada. Jar e prazo declarados atuais preservados; ausência inicial de sessão não inscreve integração artificial. Nenhuma certidão ou processo novo consultado.

Infraestrutura e testes simulados na [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026). Evidência sanitizada em `assets-privados/auditoria-fontes-proprias-20261015/`. Custo novo de consulta/solver/custas: R$ 0; sem emissão, envio externo de teste ou alteração comercial. Observação de sinais não é homologação integral.

## 2026-10-17 — Lote1: relações e-SAJ reais e execução isolada

Medições via `tjsp:enumerar-relacao`, sem assinatura, débito ou envio. Saída efetiva direta;
solver/proxy tarifado bloqueados pelo contrato `sem_custo`. Custo novo observado: **R$0**.
Capturas HTML sanitizadas, hashes originais/sanitizados, JSON e checkpoints preservados no host
em `assets-privados/tjsp-vigilancia-20261017/`. UTC das capturas de madrugada18/10 corresponde
à operação local17/10. Relação por documento não prova polo passivo ou evento posterior.

| Controle / acervo | Resultado real | Alcance e limite |
|---|---|---|
| INSS `29979036000140` / Câmaras `cposg` | Total495/20 páginas; duas passagens + além do fim,42 leituras; primeira494 registros únicos, segunda495 | Repetição entre páginas, contagem divergente e ordem/conjunto instáveis: **parcial**, sem afirmar integralidade |
| USP `63025530000104` / Câmaras `cposg` | Total200/8 páginas; duas passagens + além,18 leituras,200 registros únicos nas duas | Relação publicada conferida nesta amostra; teto não observado, cobertura universal não provada |
| USP / Colégio `cposgcr` | Total81/4 páginas; duas passagens + além,10 leituras,81 registros únicos em cada | Pedir página5 publica4 exatamente igual. Clamp comprovado, tratado só quando total/página/hash conferem. `usp-clamp-20261017/cposgcr/` |
| INSS / Colégio | Total3/1 página; duas passagens + além,4 leituras | Prova inicial anterior ao tratamento do clamp, conservada como parcial. Não conta como controle de alto volume |
| PF de controle já documentado / Câmaras | HTTP200, único Agravo `2149311-60.2025.8.26.0000` | Confirma controle PF positivo, uma leitura/redirect para ficha; enumeração/polo não homologados |
| Banco do Brasil `00000000000191` / Câmaras | HTTP200, total401/17 páginas,25 registros na primeira | **Zero inicial respondeu nesta medição**; a limitação histórica não pode ser tratada como defeito permanente. Travessia completa e demais acervos ainda pendentes |
| INSS / `cpopg` | HTTP200 com recusa temporária reconhecida pelo provider | `retry`, sem total ou negativa; revalidação do teto1000/filtros não obtida nesta tentativa |

O total da origem conta registros/fichas, que podem incluir recursos distintos do mesmo CNJ.
O enumerador conserva código/foro por registro e deduplica CNJs separadamente; não confundir
494/495 registros com cardinalidade universal de ações. Nenhum teto novo foi configurado.

Validação sintética com HTTP bloqueado, notificações/e-mails/fila interceptados e transações
revertidas em `oficialdata_test`: **107 testes/398 asserções aprovados**, relatório
`validacao/lote1-junit.xml`. Cobre cursores/retomada, clamp, instabilidade, falha de cada porta,
zeros, cancelamento/expiração/pausa, baseline/histórico, dois documentos no mesmo CNJ, destinatários
e trava da mesma vigilância. Não é piloto real nem prova de concorrência entre workers reais.

Regressões legadas de vigilância/contratação/progresso/índice:90 aprovadas/9 falhas. Comparação
sem os dois hunks próprios de `VigilanciaPartes` reproduziu as mesmas9 falhas no arquivo legado:
duas contagens esperam1 chamada mas já há complemento nominal (2); sete expectativas de preço
divergem da escada vigente. Relatório `validacao/baseline-legado.xml`; testes não foram alterados
para esconder essas falhas e nenhuma regra comercial foi mudada.

Delta da migration existente instalado apenas no teste; prévia em produção mostrou três tabelas
e quatro timestamps ausentes, sem DDL aplicado. Gates `VIGILANCIA_TJSP_MOTOR` e
`VIGILANCIA_TJSP_ALERTAS` seguem desligados. Implementação em andamento; eproc/documento,
completude do índice, revisão visual e piloto dos lotes2/3 continuam pendentes.

## 2026-10-18 — Lote2: acesso anônimo real e validação isolada do índice

GETs diretos, sem solver/proxy/sessão pessoal, em quatro hosts processuais:

- `eproc1g.tjsp.jus.br/eproc/externo_controlador.php?acao=processo_consulta_publica`
  redireciona302 ao host `eproc-consulta.../consulta_1g`; o público redireciona302 à unificada.
- `eproc2g.tjsp.jus.br/eproc/externo_controlador.php?acao=processo_consulta_publica`
  redireciona302 ao host `eproc2g-consulta.../eproc`; este também redireciona302 à unificada.
- Unificada1º/2º: HTTP200, campos `num_processo`, `instancia`, captcha e prefixo oculto;
  opções Primeiro Grau/Tribunal de Justiça/Turmas Recursais. Opção presente não prova consulta
  positiva nem autoriza configurar `TJSP`/`TUR` em produção.
- Raízes `eproc1g.../eproc/` e `eproc2g.../eproc/` redirecionam302 a `SSO/login`.

Provas sanitizadas e metadados/hash em `eproc-anonimo/` no diretório privado do lote1, copiados
ao host. A [FAQ oficial](https://portal.tjsp.jus.br/eproc/Duvidas/Duvida?id=12&pagina=3) continua
descrevendo filtros adicionais, e o [manual oficial](https://www.tjsp.jus.br/Download/EPROC/ManuaisPublicoExterno/1.5-EPROC-ADV-EXTERNO-TJSP-Como-consultar-processos_26.01.2026.pdf)
separa pesquisa pública por número de pesquisa em contexto logado. Esses GETs não provam
inexistência de busca documental em todos os perfis. Sessão processual habilitada e orçamento
de solver/proxy para controles CNJ continuam pendentes; nenhum jar de certidões foi utilizado.

**Custo novo observado R$0.** Sem POST de pesquisa, emissão, contratação, débito ou mensagem.
Revalidação gratuita adicional do lote1: USP/cpopg total1000/40 páginas na primeira leitura;
INSS/cpopg temporariamente indisponível. Itaú/Colégio nas primeiras3 páginas apresentou total
variável e repetição, sem teto numérico novo inferido; travessia ainda em andamento.

**Validação sintética:**37 testes/195 asserções aprovados, `validacao/lote2-junit.xml`. Banco
`oficialdata_test`, rede bloqueada, fila/transportes interceptados.2001 candidatos atravessados
em duas páginas, atraso fora do snapshot, graus separados; buraco entre dias, coleta de hoje
aberta e falha no bloco501 com rollback dos500 anteriores. Identidade PJ/CPF mascarada não
confirmada; dois documentos no mesmo CNJ, decisão humana, cancelamento e orçamento da fila.
Sem prova de piloto real ou concorrência de workers reais. Calendário de produção12–16/10
retornou dez dias×graus sem evidência: ledger novo ainda não instalado; dados existentes não
foram declarados ausentes. Delta adicional só em teste, sem ativar gates.

## 2026-10-18 — Lote3: auditoria, interface e baseline recorrente gratuita

**Custo novo observado R$0**, sem solver/proxy, ficha paga, credencial, assinatura, débito de
cliente ou mensagem. Novas observações reais sob o mesmo diretório privado do lote1:

| Controle | Prova real | Resultado |
|---|---|---|
| Itaú `60701190000104`, Colégio |42 leituras até/além do fim; primeira passagem473 únicos/total481, segunda476/total476 | Parcial: mudança de total, registros repetidos, além do fim não vazio e divergência entre passagens. `itau-20261017/cposgcr/`; não mede teto numérico |
| PF já documentada, Câmaras | Quatro leituras, positivo único nas duas passagens; além do fim trouxe registro sem clamp publicado comprovado | Parcial, não negativa nem cobertura integral. `pf-controle-20261017/cposg/` |
| USP `63025530000104`, Colégio | Baseline18/10 às00h22 SP;81 CNJs em duas passagens, dez leituras,17,734s | Relação publicada estável; cobertura integral falsa. `tjsp-piloto-20261018/2026-10-18/` |

Baseline original persiste em `storage/app/private/tjsp-piloto-20261018/2026-10-18/` no volume
`app_storage`, legível ao usuário www-data do scheduler; cópia no host junto às provas acima.
SHA256 de `observacao.json`: `bae71c880296eb291dc7d1ee04eb638045f8f89ab9526b56fc0143eece9a0cb0`.
`schedule:list` confirmou uma entrada do comando; teste dos filtros confirma execução somente
**19 e20/10/2026 às09h35 America/Sao_Paulo**, dez leituras diretas gratuitas por data, sem repetir
após interrupção. Reserva exclusiva antes da rede; expiração automática. Agendamento não prova
que ciclos futuros ocorreram. `novos_na_relacao` não significa distribuição nova; identidade,
polo, ficha, aviso e latência publicação→aviso continuam fora desta observação.

**Validação isolada:**53 testes/295 asserções aprovados, relatório
`validacao/lote3-final-junit.xml`; rede bloqueada, DB `oficialdata_test`, transportes falsos.
Regressões adicionais provam que cache das Câmaras não veta Colégio, model anterior à decisão
humana não desfaz descarte, polo de outro grau não qualifica aviso de primeira instância e
reserva do piloto impede nova rodada/execução após expiração.
Pint sem alterações nos arquivos compartilhados. As9 falhas legadas já reproduzidas no baseline
do lote1 não foram ocultadas ou declaradas corrigidas.

**Concorrência real em teste:** dois processos PHP independentes disputaram conta/CNJ; primeiro
reteve transação2,564s, segundo levou1,944s aguardando. Resultado: uma capa, dois documentos,
duas descobertas, sem duplicação. Registros sintéticos próprios removidos após a prova;
`validacao/concorrencia-20261018.json` e script de reprodução privado. Não exercita supervisão
e retry de dois workers Laravel, tampouco detecção externa ao vivo.

**Interface:** `tests/Frontend/tjsp-vigilancia.test.mjs`, HTML real das duas telas renderizado
em transação de teste, toda escrita interceptada. Chromium1440/1024/390/320 claro/escuro,
confirmação por documento e preservação do outro vínculo, duplo clique, resposta divergente,
falha de rede e419 com login pelo interceptor global; contraste AA, fonte, foco/hover/disabled,
alternância do tema e ausência de overflow nos componentes. Capturas completas/relatório em
`ui-20261018/`, e a view preparada para o commit foi validada separadamente em
`ui-commit-20261018/`, sem incluir o redesenho de outra sessão. Revisão visual nos dois temas
e formatos. Parciais exibem tentativa/validade e
integralidade separadas e não usam o zero do acervo como negativa judicial.

**Pendente:** comparação manual integral PF/PJ, partições de cpopg, homologação eproc por
instância com acesso legítimo/orçamento autorizado, dois ciclos futuros e distribuição nova
observada até aviso interceptado. Delta de produção e gates continuam desligados; escopo
comercial é proposta para aprovação posterior na ficha, sem alteração de preço ou contato.

## 2026-10-18 — Retomada: exclusividade, cursor e auditoria offline

**Nenhuma nova leitura externa; custo novo R$0.** Trava da sonda gratuita revisada: obrigatória
mesmo com gate legado desligado, sem leitura/liberação alheia após timeout ou aquisição
recusada; host inválido falha fechado. Falhas do índice nominal agora conservam cursor,
snapshot e páginas confirmadas.113 testes/494 asserções aprovados em `oficialdata_test`, rede
bloqueada/transportes interceptados; Pint aprovado nos quatro arquivos alterados. Relatório
privado `validacao/retomada-20261018-junit.xml` (saída CLI confirmou os totais; o XML bruto
preserva o truncamento UTF-8 em nomes de datasets do runner, sem tratá-lo como XML válido).

Releitura independente das capturas existentes:180 leituras,162 com sequência de CNJs e hash
sanitizado conferidos, zero divergências;18 sem HTML para confronto. Dez destas são JSONs do
piloto, que não armazenam HTML. Não é comparação manual completa nem nova consulta ao portal.
Script e relatório em `validacao/auditar-capturas-20261018.py` e
`validacao/capturas-auditadas-20261018.json`, sob `assets-privados/tjsp-vigilancia-20261017/`.

Evidências posteriores às fotografias já registradas, sem repetir medição:

| Controle/acervo | Artefato existente conferido | Conclusão |
|---|---|---|
| BB `00000000000191` / Câmaras |37 leituras; primeira passagem413 distintos/total inicial401, segunda429/429; captura final18/10 às00h40 SP | Zero inicial positivo, relação instável/parcial, sem teto novo. `zero-bb-20261017/cposg/` |
| INSS / cpopg | Segunda tentativa18/10 às00h35 SP:1000/40 páginas;25 registros, primeira página publicada | Recusa temporária anterior superada; corte1000 observado, sem travessia/partição homologada. `inss-20261017/cpopg/leitura-00002.json` |
| Formulário cpopg | GET já salvo às00h32 SP: `DOCPARTE` e campo `cdForo` | Campo disponível não prova filtro eficaz. `filtros-20261018/formulario.json` |

Inspeção local de produção: quatro tabelas do delta ausentes, quatro timestamps ainda por
adicionar; nenhuma aplicação de DDL. Gates efetivos do motor/alertas/conferência nominal
`false`, via fallback da configuração ainda em cache; instâncias eproc só1º=>SP.
`validacao/runtime-retomada-20261018.json`. Baseline no app/scheduler mantém SHA256
`bae71c880296eb291dc7d1ee04eb638045f8f89ab9526b56fc0143eece9a0cb0`, legível no scheduler;
agenda09h35 SP existe e filtro de18/10 é falso. Apenas diretório18/10 presente: ciclos19/20
ainda futuros. Nenhuma data reservada foi repetida, nenhum gate/cadastro/cota/transporte alterado.

Checklist por critério e dependências dos três lotes na [ficha](README.md#retomada-e-conferência-dos-três-lotes--18102026).
Permanecem pendentes referência manual PF/PJ, acesso processual legítimo eproc/controles por
instância, eventual orçamento específico, workers supervisionados/retry, observações futuras,
distribuição nova e latência até aviso interceptado. Homologação integral não declarada.

## 2026-10-18 — Worker real: interrupção após checkpoint e retry isolado

Ensaio às01h54 SP, somente `oficialdata_test`; sem consulta real, custo R$0. Fila `database`
exclusiva e `VarrerVigilanciasParteJob` real, fontes e cobrança interceptadas, mail/notification
falsos e HTTP externo bloqueado. Falha injetada depois de o motor salvar/liberar o checkpoint,
antes de reconhecer o job: PID4057 recebeu `SIGKILL` (sinal9/exit137). Orquestrador iniciou
PID4062, que recebeu **o mesmo job** na tentativa2 após `retry_after=2` de teste. Leitura
interceptada1,2,1→2: terminou a segunda passagem sem reiniciar a primeira. Uma execução, uma
capa, um vínculo, uma descoberta e zero jobs pendentes; integralidade permaneceu falsa.
Registros sintéticos próprios e job removidos ao final, sem tocar dados de outras sessões.

Provas privadas em `validacao/probe-workers-retomada-20261018.php` e
`validacao/workers-retomada-20261018.json`. Preparação do ensaio encontrou erros no próprio
harness (seleção de fila, interceptação de cache e constante de sinal ausente); foram corrigidos
antes desta prova, sem alteração do código da aplicação nem consulta externa. JSON final
identifica PIDs, tentativas e checkpoints efetivamente observados.

Limite: reinício foi feito pelo orquestrador do ensaio. Não prova queda durante leitura,
recuperação da trava de900s, prazo do `retry_after` real, supervisor Docker, captcha ou aviso
externo. Inspeção de produção apenas confirmou três workers `running`, `unless-stopped` e
oito reinícios em cada; nenhum restart executado. `pcntl_signal` ausente na imagem de teste
e no worker1 observado, `posix_kill` disponível; timeout por sinal não foi homologado aqui.

Usuário confirmou em18/10 não dispor de conta processual legitimamente habilitada para a
integração. Homologação documental eproc segue bloqueada por esse acesso; não foi usado jar
de certidões/OAB pessoal. Ciclos19/20 permanecem futuros e nenhuma reserva foi repetida.

## 2026-10-18 — Revisão independente, UI pública PF/PJ e travas durante leitura

**Custo novo R$0; solver/proxy pagos não utilizados.** Sem DDL, gates de produção ou envio.
Teste de baseline/histórico deixou de depender de ordem SQL: mapa exato CNJ→evento, gate de
alertas ligado somente no teste, zero registros de alerta e transportes falsos sem envio.
Ensaio concorrente revelou consultas globais da suíte capturando registros de outra conta:
delimitadas à fixture, mantendo três polos e verificações de identidade. Resultado final
**113 testes/498 asserções**, Pint aprovado; `validacao/auditoria-20261018b-final-junit.xml`.
As falhas anteriores do isolamento estão preservadas no relatório intermediário; não houve
limpeza do banco para tornar a suíte verde.

| Operação real gratuita | Evidência observada | Limite |
|---|---|---|
| USP/Colégio via formulário e links oficiais no Chromium |4 páginas/81 CNJs; conjunto idêntico ao checkpoint anterior, sem total variável | Uma PJ pública, não prova teto nem cobertura universal |
| USP/Câmaras no mesmo navegador |8 páginas/200 CNJs, conjunto anterior idêntico | Outros controles instáveis continuam parciais |
| PF cliente513 da conta1, autorizada explicitamente pelo usuário | Formulário cpopg:2 CNJs; iguais às duas passagens do motor | Quarta leitura do motor (além do fim) HTTP200 não reconhecida; estado `indisponivel`, nunca completo |
| Mesma PF / Câmaras e Colégio | UI declarou ausência de informação para os parâmetros; motor com duas passagens vazias (4 leituras/acervo) | Sem negativa judicial ou controle PF positivo nesses acervos |
| eproc público1º por CNJ4001147-48.2025.8.26.0347 | Formulário200, opções SP/TJSP/TUR; Turnstile não resolveu naturalmente em15s, nenhum POST | Não exige conta processual; execução solver/proxy ainda sem autorização específica |
| USP/cpopg filtrado pelo seletor oficial de foro | Foro Central Cível `cdForo=100`:14 processos/14 links na primeira página,18/10 às02h19 SP | Filtro eficaz neste recorte; não prova domínio completo de foros, fim ou superação integral do corte1000 |

Provas em `manual-20261018/`, `manual-pf-20261018/`, `pf-u1-513-20261018/`,
`filtros-foro-20261018/usp-central-civel.json` e `eproc-cnj-publico-20261018/`.
CPF integral ficou privado. Seis folhas de recortes revisadas:
parte dos recortes tem tooltip opaco, portanto comparação textual de281 CNJs não é revisão
visual integral de todas as linhas. O harness PF inicialmente usou o diretório PJ: sobrepôs
as duas capturas completas de página1 (Câmaras/Colégio), preservando os recortes originais,
JSONs e demais páginas PJ. PF copiada ao diretório próprio, sem repetir a consulta por esse
motivo. Referências UI/JSON e restrições documentadas; não declarar comparação manual completa.

**Trava do portal com relógio real:** provider executado sob cache `database` de teste,
host sintético exclusivo, `portal_exclusivo=false`. Sinal9 durante HTTP interceptado deixou
a trava retida; nova consulta voltou `retry` sem requisição e sem mudar dono/expiração.
Após60s reais (timeout30+folga30), consulta aceita e trava liberada. Script/JSON em
`validacao/probe-portal-trava-20261018.php` e `validacao/portal-trava-20261018.json`.
O harness foi corrigido para observar o prefixo efetivo do cache já resolvido no bootstrap;
as tentativas preparatórias não são apresentadas como prova da aplicação.

**Trava do motor — concluído às02h21 SP:** PID4231 recebeu sinal9 durante a segunda leitura,
após persistir página1. Checkpoint1→2 e trava900s preservados. PID4236 recebeu tentativa2 do
mesmo job antes do vencimento: zero leituras, dono/expiração intactos, execução pendente, mas
job reconhecido sem reagendamento. Após900s reais, orquestrador enfileirou novo job, PID4705
retomou página2 e encerrou a relação. Uma execução/capa/vínculo/descoberta, fila vazia e
integralidade falsa. `validacao/probe-queda-leitura-20261018.php` e
`validacao/queda-leitura-20261018.json`; fontes/cobrança/transportes interceptados. A prova
mostra recuperação **por novo job após expiração**, não retry automático/supervisor de produção.
Reagendamento explícito do retry antecipado é pendência operacional antes da liberação.

Separação eproc: CNJ público por grau depende de orçamento solver/proxy e controles positivos
2º/turmas/migração/sigilo. Descoberta documental depende de conta processual habilitada ou API
oficial equivalente; orçamento não substitui esse acesso indisponível. Executor efetivo usa
residencial, solver local configuradoR$0,01; proposta de6 consultas estimaR$0,06 mais banda,
sem autorização nem preço total homologado. [Matriz e próximo passo](README.md#revisão-independente-comparação-pfpj-e-quedas--18102026).

Leitura do scheduler às02h13 SP: somente18/10 reservado e observado,81 CNJs/dez leituras,
SHA256 da baseline `bae71c880296eb291dc7d1ee04eb638045f8f89ab9526b56fc0143eece9a0cb0`.
Ciclos19/20 às09h35 ainda futuros; não executados nem remarcados nesta auditoria.
