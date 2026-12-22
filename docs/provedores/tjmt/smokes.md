---
status: em-andamento
atualizado: 2026-12-22
owner: OficialData
tags: [provedor, evidencias, tjmt]
---

# TJMT — provas e smokes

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

## 2026-10-15 — Consulta Processual unificada, prova técnica (R$ 0)

Provider `tjmt_consulta` chamado direto no app de produção, fonte ainda não liberada; nada cobrado
nem gravado. Origem: `hellsgate.tjmt.jus.br/consultaprocessual`, sem login e sem captcha.

| Operação | Alvo | Resultado | Tempo |
|---|---|---|---|
| CNPJ, página 1 com fichas | BB `00000000000191` | `sucesso`, total 113.258 (1.888 páginas), 60 processos, 60 fichas abertas, identidade confirmada nos 60 | 25,3 s |
| Página 166 / 167 | BB | 58 itens / `fatal` (fora do alcance, sem chamar a origem) | — |
| Número PJe 2º grau | `1034124-04.2026.8.11.0000` | `sucesso`, grau 2, 32 movimentações | — |
| Número Apolo migrado | `0007620-10.2019.8.11.0004` | `sucesso`, **3 registros**: Apolo 1º (66 mov., arquivado), PJe 1º (256), PJe 2º (168, arquivado) | — |
| OAB 20607/MT, carteira (5 páginas) | advogado de controle | 299 registros / 270 números — PJe 281, Apolo 18; CPFs distintos 1 em todas as páginas; outra UF 0; 1 sem confirmação | 7,5 s |
| CPF PF | — | pendente (aguardando CPF autorizado) | — |

Achados que mudaram o código no mesmo dia:

- **Mesmo CNJ em vários sistemas/graus.** O recurso mantém o número e o processo migrado do Apolo
  também: a busca por número devolve todos. Como a persistência grava uma linha por número, o
  provider põe por último a instância com movimentação mais recente (é a que vence).
- **A OAB casa pela grafia gravada em cada sistema.** `MT20607` → 282 no PJe; `20607` → 16 no Apolo
  (`20.607`); `20607MT` → 1 no Apolo (`20607/MT`); sem sobreposição. O provider consulta as três.

Custo de origem: R$ 0.

## 2026-10-15 — Liberação em janela de admin e prova pelo produto

`tjmt_processos` liberada em `fontes_publicas_liberadas` + `fontes_janela_admin` (só admin compra);
`config:cache` em app/scheduler/workers e workers reciclados (PID conferido). Runtime: `pronta`,
em janela, `TribunalRouter::cobre('…8.11…')` = true, busca por OAB desligada.

| Prova | Resultado |
|---|---|
| Lote admin #956 (CNPJ BB, tela de consulta) | concluído; Positiva, total 113.258, 60 linhas, 1.888 páginas; 60 processos gravados (grau 2) |
| Visual #956 (claro/escuro, 1280 e 390 px) | ok, exceto "Instância": ` · ` quebrava o valor no card → trocado por travessão |
| Lote admin #957 (mesmo alvo, após a troca) | "Instância 2º grau — PJe" correto nos dois temas, desktop e celular |
| Monitoramento por número | aceito pelo roteador; não ativado (cobrança recorrente na conta admin) |

Custo de origem R$ 0; os dois lotes caíram na cota da conta admin (R$ 0 debitado).

## 2026-10-15 — Abertura ao cliente e busca por OAB

Com OK do usuário: `tjmt_processos` saiu de `fontes_janela_admin` (todo cliente compra) e a busca por
OAB foi ligada (`busca_por_oab` padrão `true`; desliga por `TJMT_CONSULTA_BUSCA_POR_OAB=false`).
Runtime: fora da janela, `pronta`, card selecionável sem motivo de manutenção, carteira OAB de MT
"completa".

CPF de pessoa física (autorizado pelo usuário, documento não registrado aqui): `nao_encontrado`, ou
seja, a origem aceitou a busca por CPF (nem `retry` nem `fatal`). Sem controle positivo de PF — o
parâmetro `parteCpfCnpj` é o mesmo já provado com o CNPJ do BB.

## 2026-10-15 — SEC: negativas PF online de 1º e 2º grau (emissão real autorizada)

Autorizado pelo usuário, no CPF dele (documento e data de nascimento não registrados aqui). HTTP
direto pelo app de produção; contrato em [certidoes-sec.md](certidoes-sec.md).

| Operação | Resultado |
|---|---|
| `consultar-documento` (1º grau, com data de nascimento) | 200, pessoa validada (`comparacaoDataNascimento: true`) |
| `certidao/emitir-negativa` (sec-api) | 500 "An error has occurred" — caminho errado |
| `sec2gestao/certidao/emitir-certidao-negativa` com o corpo do 1º grau | 400 (campos `Requerido`/`RequeridoCpfCnpj`) |
| `sec2gestao/certidao/emitir-certidao-negativa` (DTO do 2º grau) | 200, certidão nº 317599/2026 — 2º grau, NADA CONSTA, gratuita |
| `certidao/emitir-certidao-negativa-com-busca` (sec-api) + `documento/obter-documento` | 200, certidão nº 26742824 — 1º grau, NADA CONSTA (em andamento, réu), gratuita |

Custo: R$ 0 de custa; CapSolver 4 tokens reCAPTCHA v3 + 4 imagens (~US$ 0,006). Achado de transporte:
o TJMT reseta ClientHello com ML-KEM — Chrome não abre o SEC; PHP passa.

## 2026-10-15 — SEC: as seis modalidades online e o caso positivo

Autorizado pelo usuário: CPF dele (6 emissões + 1 reemissão) e o CPF de um réu em ação penal pública
do TJMT, tirado da consulta processual pública (3 + 1 chamadas; identidade não registrada aqui).
Resultado por modalidade em [certidoes-sec.md](certidoes-sec.md#modalidades-medidas-2026-10-15-emissão-real).
Custo: R$ 0 de custa; CapSolver 11 tokens v3 (~US$ 0,011). Achado: o 2º grau emitiu uma certidão com
nome em branco quando a consulta da pessoa falhou — nome passa a ser obrigatório.

## 2026-10-15 — `TjmtSecProvider`: prova técnica em produção

Provider e leitor de PDF (commits `36dd12a4`, `31a88780`) chamados direto no app de produção, fonte
ainda fora da vitrine. Autorizado pelo usuário: CPF dele (seis modalidades) e o mesmo réu público da
medição anterior (duas chamadas). Documentos não registrados aqui.

| Modalidade | Status | Veredito / número | Validade calculada | PDF conferido | Tempo |
|---|---|---|---|---|---|
| `certidao_tjmt_civel` | `sucesso` | NEGATIVA · 26743463 | 30/11/2026 (30 úteis) | sim | 7,3 s |
| `certidao_tjmt_criminal` | `sucesso` | NEGATIVA · 26743466 | 30/11/2026 (30 úteis) | sim | 6,5 s |
| `certidao_tjmt_eleitoral_1g` | `sucesso` | NEGATIVA · 26743467 | 30/11/2026 (30 úteis) | sim | 6,5 s |
| `certidao_tjmt_civel_2g` | `sucesso` | NEGATIVA · 317764/2026 | 14/12/2026 (60 dias) | sim | 7,3 s |
| `certidao_tjmt_criminal_2g` | `sucesso` | NEGATIVA · 317765/2026 | 14/12/2026 (60 dias) | sim | 7,4 s |
| `certidao_tjmt_eleitoral_2g` | `sucesso` | NEGATIVA · 317766/2026 | 14/11/2026 (30 dias) | sim | 10,4 s |
| réu · `certidao_tjmt_criminal` | `fatal` (estorna) | recusa sem veredito (`errorNumber: 99`, pedido na Central) | — | — | 6,1 s |
| réu · `certidao_tjmt_criminal_2g` | `sucesso` | Positiva sem documento (`processos: true`) | — | — | 5,7 s |

Conferência do documento (grau, tipo, CPF, nome, veredito) passou nas seis. Custo: R$ 0 de custa;
CapSolver 8 tokens v3 (~US$ 0,008).

## 2026-10-15 — Certidões SEC pelo produto (janela de admin)

Lote **973** disparado pelo `executarFontes` como admin, alvo PF do próprio usuário (cliente 512,
nascimento informado no `dados_pf`), três das seis chaves para ficar no orçamento de captcha.

| Chave | Bloco | Nº | Validade | PDF arquivado e relido |
|---|---|---|---|---|
| `certidao_tjmt_civel` | Negativa | 26743476 | 30/11/2026 | sim (grau 1, cível, NEGATIVA) |
| `certidao_tjmt_criminal_2g` | Negativa | 317767/2026 | 14/12/2026 | sim (grau 2, criminal, NEGATIVA) |
| `certidao_tjmt_eleitoral_1g` | Negativa | 26743477 | 30/11/2026 | sim (grau 1, eleitoral, NEGATIVA) |

Cobrança: R$ 0 (cota ordinária do plano da conta). Tela do lote conferida em claro/escuro, desktop
e celular: badge Regular, número, emissão, validade, ressalva de leitura com o complemento
(`tjmt_processos`) e o comprovante. Custo: CapSolver 3 tokens v3 (~US$ 0,003).

## 2026-10-15 — Certidões SEC abertas ao cliente

Com OK do usuário, as seis chaves saíram de `fontes_janela_admin`; `config:cache` em app, scheduler e
os quatro workers, `queue:restart` com PIDs conferidos. Runtime: `pronta=true`, janela fechada,
vitrine PF sem motivo de bloqueio, preço de tabela igual ao das certidões vizinhas (R$ 4,90 sem plano).

## 2026-10-15 — Busca processual por CPF com controle positivo (R$ 0)

Provider `tjmt_consulta` chamado direto, sem gravar, com o CPF do mesmo réu público das medições do
SEC (autorizado pelo usuário; identidade não registrada aqui). Fecha a pendência "CPF sem controle
positivo de PF".

| Operação | Resultado | Tempo |
|---|---|---|
| CPF PF, página 1 com fichas | `sucesso`, 60 itens → 58 processos; identidade confirmada em 58/58; 1º grau 30, 2º grau 28; PJe 46, Apolo 12; polos variados (impetrante, réu, exequente, autor, testemunha…) | 21,6 s |

## 2026-10-16 — Auditoria local de sessão e saúde, sem consulta nova

Às03:39 UTC foram conferidas sete fontes no registry de produção: `tjmt_processos` (`tjmt_consulta`) e seis modalidades de `tjmt_sec`, todas com `pronta()` verdadeiro. Isso é configuração, não nova prova de origem.

Processos: HTTP público, sessão não se aplica. SEC: cookie anônimo e token reCAPTCHA por operação, sem login persistente/manutenção humana. Ambos passam pelo observador P e dependências comuns H da [matriz](../origens.md#inclusões-revalidadas-no-registry--16102026); sem canário periódico próprio. Leitura local de `fonte_chamadas`, por chave e executor: processo sucesso15/10 19:32:56 UTC; cível1º22:34:41, criminal2º22:34:49, eleitoral1º22:34:55. As outras três modalidades não têm entrada nesse ledger; as provas anteriores deste documento continuam válidas em seus escopos.

Alertas compartilhados receberam retry de lote/fila e lembretes para fonte automática ainda indisponível, sem mudar preço/gate/oferta. Validados por simulação (79 testes/173 asserções); nenhuma emissão, consulta, solver, custas ou mensagem externa de teste nesta revisão. Token, contrato/PDF e recusa não foram retestados ao vivo. Custo novo R$0.


## 2026-10-16 — monitoramento por número, prova recorrente (R$ 0, banco de teste)

`VarreduraProcessos` três vezes no `0007620-10.2019.8.11.0004` (PJe 2º, PJe 1º e Apolo) recém-monitorado:
1ª varredura gravou 444 movimentações; 2ª sem novidade; 3ª (apagada a mais recente para simular ato
novo) detectou 1 e avisou 1. 🔴 Achado e consertado: a 1ª varredura disparava **378 alertas** de atos
antigos — as instâncias seguintes do mesmo número não herdavam a linha de base (commit `36d84c7d`).
Depois do conserto, 1ª varredura com 0 alertas.

## 2026-10-25 — auditoria do monitoramento e releitura pública (R$ 0)

Banco de produção consultado em conexão somente leitura: seis acompanhamentos ativos de três
CNJs em duas contas, todos sem pausa e com próxima verificação em 26/10. Execuções positivas e
não localizadas registradas em 21/10 e 24/10; nenhuma OAB/MT ou vigilância de parte TJMT cadastrada.

Provider próprio chamado diretamente, sem persistência, resolver observado, débito ou notificação:

| Número | Status | Escopo da resposta atual |
|---|---|---|
| `1000701-32.2023.8.11.0041` | `sucesso`, HTTP 200 | PJe 1º, 50 movimentos, último evento em 06/10/2025 |
| `1047686-59.2023.8.11.0041` | `sucesso`, HTTP 200 | PJe 1º, 71 movimentos, último evento em 17/10/2026 |
| `1009473-81.2023.8.11.0041` | `nao_encontrado`, HTTP 200 | Nenhum registro público; causa não determinada |

Canário já existente: `http_tjmt_processos`, cache VIVO em 25/10 às 12:40:20 UTC. Contrato usa
número zerado e só confirma acesso/envelope vazio. Não foi disparado manualmente nesta auditoria.

Código e testes conferidos: provider/mapeador/fonte, 54 testes/189 asserções aprovados com HTTP
simulado. Limite encontrado em `CarteiraTribunalOab`: 40 páginas sem continuação, enquanto MT
permanece rotulada "completa"; não executada carteira extensa real. Descoberta por documento
permanece amostragem. Entrega real de nova movimentação ao destinatário não exercitada nesta rodada.
Custo novo R$ 0; configuração e monitoramentos preservados.

## 2026-10-25 — correções de coletas, desfecho e alertas (R$ 0)

Pedido: corrigir os quatro pontos da auditoria; usuário dispensou envio de qualquer mensagem
agora. Toda validação de entrega usou `Notification::fake()`/fila interceptada em banco exclusivo,
sem e-mail, WhatsApp ou outro envio externo de teste.

**Investigação do CNJ ausente:** `1009473-81.2023.8.11.0041`, DV conferido. Consulta pública TJMT
por número com/sem máscara e com `ExibirArquivados=true`: HTTP200/total0 nas três. A porta antiga
`pje.tjmt.jus.br/pje/ConsultaPublica/listView.seam` devolveu a consulta unificada. DataJud público
do CNJ: HTTP200/`nao_encontrado`. Nada persistido em produção; ausência não comprova sigilo ou
inexistência. Sem fallback de monitoramento para histórico atrasado. Link/confirmacão do feito na
origem ainda necessário para obter dados que esses canais não expõem.

**Coleta OAB real pelo produto/novo checkpoint**, inscrição pública de controle20607/MT:
banco `oficialdata_test_tjmt_20261025`, usuário sintético, transação revertida ao fim,
`ProviderResolver` observado e origem gratuita reais. 1º lote:4páginas/227vínculos novos;
continuação: página5/42vínculos; união269CNJs. Último total declarado284, `instavel=true` e
1inscrição não confirmada; `concluida=true` refere-se ao percurso das páginas acessíveis,
não à completude da carteira. Selo MT parcial. Sem criação de OAB/monitoramento em produção.
O script de medição terminou com erro de `count()` sobre o array do fake de notificações depois
de concluir a coleta; rollback executado. Render visual gerado separadamente com dados sintéticos,
sem repetir a consulta externa.

**Testes de comportamento:**42páginas sem o corte40, retomada após falha, encerramento166 sem
pedir167, alteração de inscrição durante HTTP, cancelamento da vigilância durante resposta,
documento sem identidade confirmada, cobrança única na continuação, conclusão da mesma espera,
desfecho individual de irmãos e duas rodadas de atos do mesmo processo. No caminho de alertas,
HTTP simulado→mapper real→persistência→classificação→Central→notificação interceptada;
cadências imediata e diária, linha de base silenciosa e releitura idempotente.

**Interface:** HTML Blade real com dados sintéticos e rede interceptada; Chromium em1440/390/320,
claro/escuro e alternância. Sem overflow horizontal ou erro JS; selo parcial e orientação TJMT
legíveis nos dois temas. Capturas e relatório em `assets-privados/tjmt-monitoramento-20261025/`.
Limite: navegador headless, sem aparelho físico e sem entrega SMTP/WhatsApp real.

**Instalação:** `tjmt:estrutura-monitoramento --aplicar` adicionou somente os checkpoints JSONB
nullable da migration existente em produção; preços, gates e contratos preservados. Não houve
varredura manual nem mensagem de teste em conta real. Custo de origem/solver novo R$0.

Validação final:210testes/911asserções aprovados (OAB TJMT/TJGO/jobs/tela, varredura, cobrança,
notificador/digest e provider/mapeador/fonte TJMT). Pint20arquivos aprovado. Resultado textual,
JUnit e capturas preservados no diretório privado de evidências acima.


## 2026-11-01 — revisão local PF e instâncias no dossiê

Positivo CPF de 15/10: 58 processos (30 de 1º/28 de 2º), PJe/Apolo, identidade confirmada em 58/58. Contrato e fixtures conferidos; dossiê passa a conservar instância por ocorrência do CNJ, sem converter graus atendidos pela fonte em grau do processo. Sem nova consulta/emissão/gasto, sem habilitar o preset PF.

## 2026-11-02 — revisão local de certidões PF, sem emissão

Seis certidões SEC exclusivamente PF. Nome é resolvido na origem; sem nome ou nascimento compatível, recusa. Cível/criminal 1º: em andamento e réu; 2º tem recorte próprio. Recusa positiva de 1º não é veredito; positiva de 2º pode não ter PDF. Eleitoral tem fluxo próprio, inclusive arquivados no 1º.

Seis negativas com PDF e grau/tipo/identidade em 15/10/2026; positiva eleitoral 1º também documentada. Não atribuir o mesmo positivo às seis modalidades. PJ/pedidos com custas permanecem estacionados.

Referências: [contrato SEC](certidoes-sec.md) e [ledger](smokes.md). Métodos de contrato/params e caminho efetivo inspecionados localmente; nenhum HTTP, CPF novo, protocolo, emissão, solver, gasto ou ativação. Provas citadas são históricas, não smokes novos.

## 2026-11-02 — publicação autorizada do preset CPF

O preset CPF passou a admitir a prova histórica da consulta unificada, após autorização do usuário em02/11/2026. Instâncias são preservadas por ocorrência, com limites/paginação declarados. A publicação não homologa carteira integral, registros restritos ou certidões com custas.

Referências: [contrato processual](consulta-processual.md) e [provas](smokes.md). Bootstrap/catálogo/Blade verificados sem HTTP; nenhuma nova consulta, emissão, solver ou gasto. Este registro comprova a publicação, não novo smoke positivo da origem.

## 2026-11-22: prova das APIs de certidão (CPF do dono, OK do Felipe)

Cível, criminal, cível 2º, criminal 2º e eleitoral 2º: negativas ("NADA CONSTA"), PDF com o CPF; APIs abertas. Eleitoral 1º: `retry`, "O TJMT não concluiu a verificação de homônimos."

Atualização 23/11/2026: eleitoral 1º grau segue `retry`. A resposta crua de `/parte-homonima/verificar-partes-homonimas-eleitoral` é erro do servidor do TJMT: "Execution of user code in the .NET Framework is disabled. Enable 'clr enabled' configuration option." (SQL Server deles). Não depende de nós; repetir quando o TJMT corrigir.

## 2026-12-02: consulta por grau, R$ 0 (origem pública, sem captcha)

Código da branch `claude/grau-tjmt`, provider direto contra a origem, `max_fichas` 5 só no smoke.

| Fonte | Alvo | Status | Processos | Origem (dois graus) | Lidos | Páginas | Tempo |
|---|---|---|---|---|---|---|---|
| `tjmt_processos_primeiro_grau` | CNPJ do BB | sucesso | 64 (todos grau 1) | 114.877 | 600 | 1/17 | 6,1 s |
| `tjmt_processos_segundo_grau` | CNPJ do BB | sucesso | 536 (todos grau 2) | 114.877 | 600 | 1/17 | 6,2 s |
| `tjmt_processos_primeiro_grau` | CNPJ da casa | nao_encontrado ("no 1º grau") | 0 | 0 | - | 1/1 | 0,2 s |
| `tjmt_processos_segundo_grau` | CNPJ da casa | nao_encontrado ("no 2º grau") | 0 | 0 | - | 1/1 | 0,2 s |

Com janela de 5 a página 1 do 1º grau do BB saiu vazia (300 itens, todos do 2º grau): motivo do padrão 10.

## 22/12/2026 — Estrutura local de retomada

No banco da worktree, retirei `oabs_monitoradas.carteira_tjmt` e `vigilancias_parte.tjmt_coleta` dentro de uma transação. A prévia de `tjmt:estrutura-monitoramento` manteve a ausência das colunas. Duas execuções com `--aplicar` restauraram ambas sem erro. A transação foi revertida. Nenhuma consulta ao tribunal.

## 22/12/2026 | Instalação limpa da retomada

Após a retirada do instalador de bases antigas, a criação do zero manteve `carteira_tjmt` e `tjmt_coleta` como JSONB anulável. O comparador de esquemas da worktree encontrou zero diferenças em relação ao SQL de referência de 22/12. A verificação foi local, sem acesso ao tribunal.
