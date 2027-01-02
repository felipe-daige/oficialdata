---
status: concluido
atualizado: 2027-01-01
owner: Claude
tags: [plataforma, schema, banco, referencia]
---

# Mapa do schema — toda tabela, seu dono e onde está documentada

## Login com Google

A migration existente `0001_01_01_000000_create_users_table.php` inclui `users.google_sub`, identificador opcional e único da [conta Google vinculada](login-google.md). O campo fica fora de `$fillable` e oculto na serialização. Em bases existentes aplicar antes de habilitar o login e conferir a coluna e o índice.

```sql
BEGIN;
ALTER TABLE users ADD COLUMN IF NOT EXISTS google_sub varchar(255);
CREATE UNIQUE INDEX IF NOT EXISTS users_google_sub_unique ON users (google_sub);
COMMIT;
```

## Atendimentos de Suporte

| Tabela | Modelo | Conteúdo |
|---|---|---|
| suporte_atendimentos | SuporteAtendimento | Número, solicitante, titular da conta, consulta opcional, estado, quem resolveu e quando |
| suporte_mensagens | SuporteMensagem | Conversa, autor, direção e referência a anexo privado |

- [x] 27/12/2026 | A migration de resultados de consultas instala as duas tabelas. Em bancos existentes, aplique [suporte_atendimentos.sql](../../database/sql/suporte_atendimentos.sql) antes de publicar o código.

## Instalação limpa

- [x] 22/12/2026 | A instalação com `monitoramento_leituras` tem 133 tabelas nos mesmos nove arquivos. Em bases existentes, aplicar o SQL da tabela e do índice antes de atualizar o Estúdio.

Log de 22/12/2026 | Estrutura de leitura por usuário conferida no catálogo do PostgreSQL da worktree. A aplicação dupla do SQL em esquema isolado produziu as mesmas colunas, restrições e índices da migration.

- [x] 31/12/2026 | `alvos`: a chave `alvos_user_id_tipo_valor_key` virou o índice parcial `alvos_conta_valor`. Aplique antes do código, na mesma transação: `ALTER TABLE alvos DROP CONSTRAINT IF EXISTS alvos_user_id_tipo_valor_key; CREATE UNIQUE INDEX IF NOT EXISTS alvos_conta_valor ON alvos (user_id, tipo, valor) WHERE tipo <> 'nome';`

- [x] 22/12/2026 | A tabela `alvos` leva o total a 132 nos mesmos nove arquivos. O esquema novo coincide com o anterior acrescido do SQL da tabela, das chaves e dos índices. Aplique esse SQL manualmente antes da atualização nas bases que já registraram a migration dos dossiês.

- [x] A instalação padrão já inclui a colaboração com chat, as pastas e os avisos processuais, o Estúdio de Processos e os campos de certidão, cobrança e retomada do TJMT. A descoberta TJSP continua opcional.

Log 22/12/2026 | Após a retirada de seis instaladores de bases antigas, `scripts/agente/comparar-esquema` confirmou zero diferenças em relação ao esquema de referência, com 131 tabelas, 1.792 colunas e 396 índices.

- [x] 22/12/2026 — As 83 migrations passaram a 9 arquivos por domínio. O banco criado do zero tem as 131 tabelas do esquema de referência de 22/12, incluindo `migrations`, criada pelo Laravel. A comparação dos catálogos não encontrou diferenças.

Os nomes dos nove arquivos já constam no histórico fornecido. A inicialização de uma base que já os registrou ignora as linhas dos arquivos retirados. Para mudar uma tabela, edite sua criação no grupo correspondente e trate o ajuste de bases existentes separadamente.

| Arquivo em `database/migrations/` | Tabelas |
|---|---|
| `0001_01_01_000000_create_users_table.php` | Usuários, autenticação, cache, filas, contas, administração e colaboração |
| `2025_10_28_204423_create_clientes_table.php` | Clientes, documentos privados, participantes, grupos e scores |
| `2026_01_14_000002_create_monitoramento_planos_table.php` | Planos, assinaturas de monitoramento, lotes, consultas vinculadas, leituras, alertas e execuções |
| `2026_01_30_100000_create_consulta_resultados_table.php` | Resultados, certidões, kits, pautas, pendências, fontes, provedores e integrações |
| `2026_02_25_000002_create_credit_transactions_table.php` | Assinaturas da conta, franquias, pagamentos, saldo e qualificação |
| `2026_07_31_000003_create_processos_tables.php` | Processos, pastas, vigilâncias, OAB, publicações, distribuição, avisos e cálculos |
| `2026_08_12_000002_create_cartorio_documentos_pedidos_table.php` | Cartórios, matrículas, relatórios e Ficha do Imóvel |
| `2026_08_28_000100_create_dossie_pedidos_table.php` | Investigação, pessoas, alvos, dossiês, assistente e pareceres |
| `2026_09_22_000001_create_whatsapp_tables.php` | Funil de cadastro, eventos de uso, comunicação e WhatsApp |

A primeira migration habilita `pg_trgm` e `unaccent`. As tabelas `users_deletado_543_backup` e `users_trial_backup_20260820` reproduzem apenas as estruturas do gabarito, com `WITH NO DATA`. Na migration dos clientes, `database/sql/identidade_cliente_participante.sql` instala seis funções e três gatilhos. O comando `identidades:consolidar-cliente-participante` também consolida duplicidades em bases existentes.

### Como conferir dois esquemas

Use arquivos SQL de confiança gerados com `pg_dump --schema-only --no-owner --no-privileges`. O comparador usa Python 3 e Docker. Restaura os arquivos em dois bancos de um PostgreSQL 16 temporário sem rede, sem credenciais da aplicação e sem montar diretórios do host.

```bash
scripts/agente/comparar-esquema referencia.sql candidato.sql
```

No esquema `public`, confira tabelas, colunas (tipo, nulidade, padrão e ordem), índices, restrições, gatilhos, funções, sequências com a coluna vinculada e extensões. A saída mostra `-` para a referência e `+` para o candidato. O código de saída é `0` para igualdade, `1` para diferenças e `2` para erro. Com `--json` cada diferença traz categoria, objeto, definição na referência e definição no candidato.

### Investigação

A migration de dossiês cria o modelo de pessoas usado por `AcervoInvestigativo` e `EstudioController`. As chaves compostas mantêm pessoas, casos e origens na mesma conta.

| Tabela | Escopo |
|---|---|
| `pessoas` | Documento único por conta, `perfil` JSONB para nota e marcas de contatos e `perfil_revisao` inteiro para concorrência. `identificacao` texto cifrado com RG, filiação e estado civil por conta (`IdentificacaoDaPessoa`). `cliente_id` e `participante_id` são opcionais, mutuamente exclusivos e têm FK com `user_id`. `cadastro` JSONB (padrão `{}`) guarda os dados oficiais do cliente ou participante, separados do `perfil` do editor, nas chaves `razao_social`, `nome_fantasia`, `situacao_cadastral`, `uf`, `municipio`, `codigo_municipal`, `cep`, `endereco`, `numero`, `complemento`, `bairro`, `telefone`, `email` (só do cliente), `inscricao_estadual`, `inscricao_municipal`, `crt`, `regime_tributario`, `data_inicio_atividade`, `natureza_juridica`, `porte`, `capital_social`, `cnae_principal`, `cnae_principal_descricao`, `cnpj_matriz` e `lgpd` (o trecho de `origem_ref`), sem as vazias. `propria` marca a empresa própria, uma por conta (índice único parcial `pessoas_propria`) |
| `pessoa_origens` | Evento por conta, partida, papel, fonte, referência e caso opcional |
| `alvos` | [Alvos sem documento](../produtos/investigacao/README.md#adicionar-alvo) únicos por conta, tipo e valor, menos o nome, que pode repetir (`alvos_conta_valor`, índice parcial `WHERE tipo <> 'nome'`). Nome sem `pessoa_id` é a ficha sem CPF. Motivo obrigatório, apelido, dono e caso opcionais. As chaves compostas preservam a conta ao retirar um vínculo. |
| `investigacao_pessoa` | Participação no caso e indicador de raiz |
| `investigacao_relacoes` | Origem, cruzamento ou vínculo manual com evidência JSONB e encerramento histórico |
| `investigacao_painel` | Layout, notas e marcações com revisão para controlar gravações concorrentes |

- [x] 24/12/2026 | `database/sql/pessoa_legado.sql`, carregado pela migration de dossiês logo depois de criar `pessoas` e reaplicável à mão, instala `cadastro`, `propria`, a função `oficialdata_doc_pessoa` (chave de `Documento::sqlChave`, nula fora do formato de `pessoas`), `oficialdata_pessoa_de_cliente` e `oficialdata_pessoa_de_participante` (acham ou criam a pessoa pela conta e documento e devolvem o id) e os gatilhos `clientes_pessoa_sync` e `participantes_pessoa_sync` (`AFTER INSERT OR UPDATE`, pelas funções `oficialdata_pessoa_sync_cliente` e `oficialdata_pessoa_sync_participante`). O cliente grava cadastro, vínculo e marca de empresa própria. O participante só liga e só troca o cadastro de pessoa sem cliente. Os dois só preenchem nome vazio; depois disso, o nome só muda quando o nome do próprio cadastro muda (renomeação em `clientes` ou `participantes`, nos gatilhos de sincronia). Participante consolidado num cliente continua a mesma pessoa. Pessoa que perde o cliente (exclusão, `clientes:rebaixar-participante`, troca de documento ou de conta) passa ao participante do mesmo documento na conta, com o cadastro dele, e deixa de ser a empresa própria (`pessoas_religar_participante`, `BEFORE UPDATE OF cliente_id`, par de `pessoas_religar_cliente`; função `oficialdata_religar_pessoa_participante`, cadastro por `oficialdata_cadastro_participante`). `created_at` da pessoa nova é o do cadastro convertido de UTC para o fuso da sessão, a convenção do padrão `now()` da coluna. Cadastro que muda de conta solta antes a pessoa da conta anterior (`clientes_pessoa_conta` e `participantes_pessoa_conta`, `BEFORE UPDATE OF user_id`, função `oficialdata_pessoa_soltar_conta`), senão a FK composta recusaria a troca. A empresa própria fica fora das fichas da consulta e do Início do Estúdio, e desfazer um cadastro do Estúdio recusa pessoa ligada a cliente ou participante. Documento fora do formato ou erro na função grava o cadastro antigo sem pessoa, com aviso no log do PostgreSQL. As funções e os gatilhos saem na etapa 4, quando os escritores passam a gravar só a pessoa.
- [x] 24/12/2026 | Catorze tabelas dependentes ganharam `pessoa_id` (nulo permitido, índice `<tabela>_pessoa`, chave `<tabela>_pessoa_fk`), no mesmo `database/sql/pessoa_legado.sql`. Chave simples para `pessoas(id)`: `consulta_resultados` (`SET NULL`) e `consulta_lote_participantes` (`CASCADE`). Chave composta `(user_id, pessoa_id)`, que impede pessoa de outra conta, com `SET NULL (pessoa_id)`: `certidoes`, `certidao_pedidos`, `processos`, `monitoramento_consultas`, `calculos_atualizacao`, `calculos_custo_processo`, `consulta_pendencias` e `relatorio_pedidos`; com `CASCADE`: `alertas`, `bens_encontrados`, `monitoramento_assinaturas` e `vigilancias_parte`. O gatilho genérico `<tabela>_ligar_pessoa` (`BEFORE INSERT OR UPDATE OF` das colunas de alvo e, nas doze com conta, de `user_id`; função `oficialdata_ligar_pessoa`) lê `cliente_id` e `participante_id`, ou `alvo_tipo` e `alvo_id`, e chama `oficialdata_pessoa_do_legado` (participante primeiro, senão cliente, porque na linha com os dois o assunto é o participante; só cadastro da conta da linha; lê a ficha por conta e documento e só cria quando falta, sem regravar a que existe). O modo de leitura vem nos argumentos do gatilho, sem serializar a linha. Erro vira aviso no log sem documento nem nome e, nas tabelas com conta, `pessoa_id` nulo. Linha sem cliente nem participante mantém o `pessoa_id` gravado direto. A pessoa da linha só muda quando muda o cadastro para o qual ela aponta: `UPDATE` sem troca de alvo não resolve de novo a linha que já tem pessoa da conta dela e preenche a que está sem; pessoa de outra conta é solta antes, e a linha é resolvida na conta nova. `UPDATE` que troca ou desliga o alvo sem escrever `pessoa_id` leva a nova resolução, mesmo nula; a exceção é o `UPDATE` em que o alvo só muda porque o cadastro antigo foi apagado (`SET NULL` da FK): a linha fica na mesma ficha, mesmo que ainda aponte o outro cadastro. Pessoa que não é da conta da linha é solta (`pessoa_id` nulo), então mudar a linha de conta não falha. Gatilho genérico e `oficialdata_pessoa_do_legado` saem na etapa 4; as colunas ficam. ⚠️ Até lá, `ALTER COLUMN ... TYPE` em `cliente_id`, `participante_id`, `alvo_tipo`, `alvo_id` ou `user_id` dessas catorze tabelas falha com `cannot alter type of a column used in a trigger definition`, porque o `<tabela>_ligar_pessoa` depende delas; em `user_id` de `clientes` e `participantes` o mesmo vale por `clientes_pessoa_conta` e `participantes_pessoa_conta` (os gatilhos de identidade já prendiam `user_id` e `documento` das duas). Derrubar o gatilho antes e recriá-lo depois reaplicando `database/sql/pessoa_legado.sql`.
- [x] 24/12/2026 | `php artisan pessoas:absorver-legado {--dry-run}` preenche o que existia antes dos gatilhos, pelas mesmas funções: pessoa de cada cliente e depois de cada participante, `pessoa_id` das catorze tabelas e, em `consulta_resultados` sem cadastro, a pessoa que já existe na conta do lote com o documento do alvo (sem criar). Imprime `clientes: sem pessoa N` e `participantes: sem pessoa N` logo depois do passo das pessoas (cadastro sem pessoa com o documento dele na conta: sem documento ou fora do formato; participante com o documento de um cliente fica na pessoa do cliente), depois `<tabela>: ligadas N, sem par M` e `pessoas: criadas N`; sem par é a linha com cadastro apagado, documento fora do formato ou de outra conta. Reaplicável sem mudar nada; `--dry-run` faz tudo numa transação e desfaz.
- [x] 22/12/2026 | A [ponte do Estúdio](../produtos/investigacao/README.md#pessoa-e-registro-da-consulta) usa os índices únicos `clientes_conta_id` e `participantes_conta_id` para as FKs compostas. Em uma exclusão, o PostgreSQL limpa apenas a coluna do vínculo. Se o gatilho de identidade consolidou o participante, `pessoas_religar_cliente` encontra o cliente pelo mesmo documento e conta na própria transação.

## Como usar o mapa por domínio

As contagens de linhas abaixo são levantamentos históricos de desenvolvimento a partir de 15/08/2026. Servem para localizar dados. A lista de grupos acima corresponde à instalação de 22/12/2026.

1. Ache a tabela na coluna da esquerda.
2. Vá para o doc do domínio. Ele explica o comportamento; este arquivo só endereça.
3. Se a tabela estiver marcada ⚠️, leia a nota — o nome engana ou a tabela não está ligada.

## Consultas — motor

📘 [`camada-consultas/`](camada-consultas/README.md)

| Tabela | Linhas | Model | Nota |
|---|---:|---|---|
| `consulta_lotes` | 89 | `ConsultaLote` | Um lote por execução de consulta. `origem` (2026-08-31) = `api` quando veio de `POST /v1/consultas/{slug}` — só esse valor tem efeito (decide se o webhook de conclusão dispara). Desde 2026-09-30 os demais lotes gravam a TELA de onde saíram (`consultas`, `investigacao`, `processos`, `patrimonio`, `cadastros`, `monitoramento_cnpj`, `clearance`, `monitoramento_auto`, `outra`...; ver `App\Support\TelaOrigemConsulta`), informativo para a trilha. NULL = lote anterior a isso |
| `consulta_resultados` | 253 | `ConsultaResultado` | Uma linha por (alvo × fonte). ⚠️ **Sobrevive à exclusão do cadastro** (`nullOnDelete` desde 2026-09-07 — era `cascadeOnDelete`): a consulta foi paga e o débito continua no ledger. Quem diz de quem era é `alvo_tipo`/`alvo_documento`, gravados por valor como em `certidoes`/`bens_encontrados` |
| `consulta_lote_participantes` | 750 | *(sem model)* | ⚠️ Pivô lote↔participante. Acessada por query, não por Eloquent |
| `consulta_kits` | 15 | `ConsultaKit` | Kits do catálogo à la carte. `pauta_id` (nullable, sem FK) + `fontes_em`: kit nascido de pauta congela `fontes` como snapshot; `pauta:drift` só avisa |
| `consulta_perguntas` | 42 (2026-11-10) | `ConsultaPergunta` | Pergunta de negócio do catálogo por pergunta (fase 2, [curadoria](camada-consultas/perguntas-fase-2-curadoria.md)). `fontes` = todas as que respondem; `padrao` = subconjunto marcado por padrão (exclui o caro, ex.: `pesquisa_previa_bens`). `cobertura` = `nacional`/`por_uf`/`sem_entrega`/`fora_do_catalogo`. Perguntas de tribunal são derivadas e NÃO têm linha. Criada na migration de `consulta_lotes` + `CREATE TABLE` manual em prod |
| `consulta_pautas` | 7 (2026-11-10) | `ConsultaPauta` | Pauta por intenção (futuro sócio, execução, locatário...). Aponta para perguntas, nunca para fontes. Criada na migration de `consulta_lotes` + `CREATE TABLE` manual em prod |
| `consulta_pauta_perguntas` | 51 (2026-11-10) | `ConsultaPautaPergunta` | Itens da pauta, sem `id`. `pergunta_chave` é string livre e aceita o token `{uf}` (`processos_{uf}`), porque a pergunta de tribunal não tem linha em `consulta_perguntas` |
| `consulta_kit_usuarios` | 0 | *(sem model)* | ⚠️ Pivô de kit personalizado. Nunca preenchida |
| `consulta_pendencias` | 0 | `ConsultaPendencia` | Pendura da saúde das fontes |
| `relatorio_pedidos` | 1 (2026-10-07) | `RelatorioPedido` | Pedido do R1 (relatório de pessoa ou empresa, [`produtos/relatorios/r1-pessoa-empresa.md`](../produtos/relatorios/r1-pessoa-empresa.md)). Cobra UMA vez (`preco_cobrado`, `type = relatorio`); os lotes que abre ficam em `lotes` por etapa e nascem a R$ 0 com `consulta_lotes.origem = 'relatorio'`. Guarda o resultado (`semaforo`, `achados`, `arquivo_path`, `hash_doc`). Criada na migration de `consulta_lotes` + `CREATE TABLE` manual em prod. Desde02/11, três tipos `judicial_*` usam as mesmas colunas; `tipo` varchar(20) conferido no runtime, sem DDL. [Dossiê judicial](../produtos/relatorios/README.md#dossiê-judicial-com-três-modalidades-e-mapa--02112026) |
| `ficha_pedidos` | 0 (2026-12-01) | `FichaPedido` | Compra avulsa da Ficha do Imóvel: liga o Pix (`pagamento_id` = `mercado_pago_payments.id`) ao `relatorio_pedidos`; `user_id` é a conta que paga e `autor_user_id` quem pediu (equipe do plano); o comprador acompanha pelo `token`; na instalação própria da Ficha, `protocolo_oficialdata` liga ao relatório da API, `arquivo_path`/`pdf_expira_em` guardam a cópia do PDF e `devolvido` o que já voltou ao saldo ([`produtos/ficha-do-imovel.md`](../produtos/ficha-do-imovel.md)) |
| `ficha_pessoas` | 0 (2026-12-15) | `FichaPessoa` | Página Pessoas da Ficha: um CPF/CNPJ cadastrado ou encontrado em pedido da conta (`user_id` = dono; único por conta e documento, nunca entre contas), com nome, nascimento e `guardar_ate` (nulo com plano vigente; vencido, a pessoa é apagada) ([`produtos/ficha-do-imovel.md`](../produtos/ficha-do-imovel.md)) |
| `ficha_pessoa_pedidos` | 0 (2026-12-15) | `FichaPessoaPedido` | Cada vez que a pessoa apareceu num pedido: `papel`, `origem` (`informado`/`matricula`), `vinculo` e `consultas` jsonb (fontes, processos e protestos que a API devolveu naquela vez) |
| `matricula_leituras` | 0 (2026-10-08) | `MatriculaLeitura` | Leitura da matrícula por IA ([`produtos/leitura-matricula.md`](../produtos/leitura-matricula.md)). Uma linha por documento lido na conta: `UNIQUE (account_id, arquivo_sha256)` impede ler/cobrar o mesmo PDF duas vezes. Guarda `leitura`/`alertas` (jsonb), medição do Gemini (`tokens_*`, `custo_reais`, `segundos`) e o débito (`valor_cobrado`, `type = leitura_matricula`; estorno `leitura_matricula_refund`). `consulta_resultado_id` sem FK (a tabela nasce depois). Criada na migration de `consulta_lotes` + `CREATE TABLE` manual em prod Status `apagada` (15/12/2026): PDF enviado pelo cliente, apagado com o resultado 6 meses depois (`PrazoArquivosEnviados`). |
| `fonte_precos` | 0 | `FontePreco` | Override de preço por fonte (admin). Vazia = todos no preço do catálogo |
| `monitoramento_consultas` | 23 | `MonitoramentoConsulta` | ⚠️ **Viva, não legada** (a doc dizia "vazia em prod" até 2026-09-27). Uma linha por disparo do monitoramento de CNPJ (`DispararConsultaMonitoramento`): o débito `monitoramento_assinatura` é amarrado a ELA, e ela aponta o lote em `consulta_lote_id`. O resultado mora em `consulta_lotes`/`consulta_resultados`; o estorno sai como `consulta_refund` contra o lote. Quem soma dinheiro por lote precisa das duas pernas (ver `TrilhaConsultasService::bonusPorLote`) |
| `franquia_consumos` | 0 (2026-09-30) | `FranquiaConsumoRegistro` | Ledger da cota do plano: uma linha por célula (alvo × fonte) vendida DENTRO da cota, eixos legados `consultas`, `certidoes` e `protesto_divida`; escada09/10 usa somente `consultas` (1/fonte×alvo, inclusive certidão) e `parte_verificacao` (tentativa semanal reservada, sem lote). Estorno marca `estornado_em`. ⚠️ Não usar `provedor_custos` para contar franquia: preço de venda nulo e robô próprio sem linha (medido 2026-09-30). **Preço único da busca processual (11/11/2026, flag `advocacia.busca_processual.preco_unico`):** os tribunais de uma busca do mesmo alvo continuam uma linha por fonte, mas só a primeira grava `unidades = 1` e as demais `0`; contar cota é `sum(unidades)`, nunca `count(*)`. Estorno por fonte passa por `FranquiaCota::estornarFontes`, que move a unidade para um tribunal ainda entregue. No dossiê judicial o `alvo_chave` é `relatorio:{pedido}` e os ids ficam em `relatorio_pedidos.composicao.judicial.franquia_ids` |

## Saúde das fontes

📘 [`camada-consultas/saude-fontes.md`](camada-consultas/saude-fontes.md)

| Tabela | Linhas | Model | Nota |
|---|---:|---|---|
| `integracao_statuses` | 93 | `IntegracaoStatus` | Estado por fonte. **Fonte de verdade do runtime** — não ler status de doc. `previsao_disponibilidade_em` é editorial/opcional e não libera execução |
| `fonte_saude_eventos` | 19 | `FonteSaudeEvento` | Trilha de falhas que alimenta o breaker. `tipo` = `falha`, `transicao` ou `verificacao` (2026-10-20: teste de porta manual da PJe, com resultado, bytes, custo estimado e quem pediu no `motivo`; não vota no breaker) |
| `admin_pendencias` | 23 | `AdminPendencia` | Kanban compartilhado de tarefas administrativas; status aberta/em_desenvolvimento/em_revisao/resolvida. [Admin](../produtos/admin/README.md) ⚠️ **É também a FILA do pagamento assistido**: `PagamentoAssistido` grava ali a guia a pagar, com `chave` UNIQUE como trava anti-duplicata e o payload em `dados` (jsonb). As duas colunas faltaram em produção até 2026-09-18 — [pagamento-de-custas §4.2](pagamento-de-custas.md) |
| `provedor_pedidos_represados` | 0 | `ProvedorPedidoRepresado` | Pedido segurado quando a origem está fora |

## Pagamentos e saldo

📘 [`../produtos/payments.md`](../produtos/payments.md)

| Tabela | Linhas | Model | Nota |
|---|---:|---|---|
| `credit_transactions` | 181 | `SaldoTransacao` | `valor_campanha` (decimal 12,2 nullable, 2026-11-04, ALTER aplicado em prod em 05/11) é a fatia do DÉBITO paga com crédito de campanha; só é gravada quando > 0, e é dela que `analista:medir` tira `gasto_em_14d`. ⚠️ **Nome legado.** É o ledger de saldo **em R$**, não em créditos — a re-base converteu 1:1. `user_id` é o DONO da conta (tenant key do caixa); `actor_user_id` (2026-08-20) é **quem apertou o botão** — nulo em job/scheduler, e é dele que a cota por membro deriva o consumo. 🔴 **Cobrado ≠ receita (2026-09-27):** `valor_promocional` diz quanto de cada lançamento é saldo PROMOCIONAL (trial, `manual_add`, saldo do plano, `purchase` sem `MercadoPagoPayment`) e `saldo_promocional_apos` espelha `balance_after` para essa fatia. Só entrada com `source_type = MercadoPagoPayment` é dinheiro. Regra em `RateioPromocional` (débito gasta o bônus primeiro; estorno devolve na proporção do débito de origem), aplicada pelo `SaldoService::logTransaction` e reproduzida no histórico por `saldo:ratear-promocional`. Em 2026-09-27: R$ 3.700 creditados, só R$ 400 via MP; dos R$ 894,54 consumidos em consultas, R$ 607,91 eram bônus. Entrou por edição da migration + `ALTER` manual em prod |
| `mercado_pago_payments` | 1 | `MercadoPagoPayment` | Pagamento do MP. Idempotência por `mp_payment_id` + `idempotency_key`; `credited_at` trava liberação dupla. ⚠️ **Nome legado desde 2026-10-15:** guarda também as cobranças de assinatura do Asaas — `gateway` (`mercadopago`·`asaas`, default `mercadopago`) diz de quem é a linha, e aí `mp_payment_id` é o `pay_…` do Asaas e `status_detail` o status cru dele (`overdue` só existe no Asaas). Ficou na mesma tabela porque os relatórios de receita só leem ela ([asaas](../provedores/asaas/README.md)) |
| `recarga_automaticas` | 2 | `RecargaAutomatica` | Recarga automática. `gatilho` = `tempo` \| `saldo` (só `saldo` na tela desde 2026-10-16); status `pendente`/`ativa`/`inadimplente`/`cancelada`. `cartao_bandeira`/`cartao_final`/`cartao_validade` (2026-10-16) identificam o cartão do vault MP na tela — nunca o número; cancelar apaga o cartão do vault e zera os três. `gateway` (`mercadopago` \| `asaas`) + `asaas_customer_id`/`asaas_card_token` (2026-10-16): no Asaas o token vem da 1ª recarga paga com cartão na fatura e só vale para aquele customer ([`provedores/asaas/recarga-automatica.md`](../provedores/asaas/recarga-automatica.md)) `cartao_salvo_id` (2026-10-21, FK `cartoes_salvos`, bloco idempotente + ALTER em prod): o cartão da carteira que a recarga cobra; as colunas `asaas_*`/`cartao_*` da linha espelham ele (é o que o job lê). |
| `cartoes_salvos` | 1 | `CartaoSalvo` | Cartão salvo único (2026-10-21): UM `ativo` por usuário (índice único parcial `WHERE status = 'ativo'`), registrado por qualquer pagamento no cartão do Asaas (`origem` deposito/recarga/assinatura) e usado por recarga, depósito e assinatura. `asaas_card_token` cifrado pela APP_KEY (cast `encrypted`, `$hidden`) — trocar a APP_KEY perde os tokens; nunca o número, só `bandeira`/`final`. Trocado/removido vira `inativo` com `motivo_inativacao` e `inativado_em`. `ultimo_erro*` = última recusa. Criada na migration `2026_02_25_000002`. Ver [`provedores/asaas/cartao-salvo.md`](../provedores/asaas/cartao-salvo.md) |

## Planos e comercial

📘 [`../comercial/precos-planos/`](../comercial/precos-planos/README.md)

| Tabela | Linhas | Model | Nota |
|---|---:|---|---|
| `subscription_plans` | 7 | `SubscriptionPlan` | `capabilities` (jsonb) carrega os entitlements |
| `account_subscriptions` | 8 | `AccountSubscription` | Assinatura vigente da conta  Acordo individual em `acordo_personalizado` (jsonb nullable): mensalidade em centavos, duração, término, cobrança administrativa, modo de consultas, exceções por fonte, benefícios e liberação de Cenprot. Guarda `saldo_mensal_contratado` (nullable): o saldo COMO CONTRATADO nesta assinatura, lido por `ConcederSaldoService`. Existe porque a escada de 2026-09-14 baixou `subscription_plans.creditos_inclusos` em três tiers, e reduzir no meio do contrato é downgrade unilateral — o cliente assinou vendo outro número. ⚠️ `null` é "não foi gravado, vale o plano"; `0.00` é a decisão de que ESTA assinatura não recebe saldo. Tratar os dois igual devolveria saldo a quem foi zerado de propósito. 🔴 **A coluna só existe em PROD desde 2026-10-01** — a migration de `dd60fcb` (2026-09-15) a acrescentou ao bloco de CRIAÇÃO, que não roda de novo numa tabela já criada (batch 1, 2026-01-14), e nunca ganhou o bloco idempotente que as colunas vizinhas têm; na prática ela nunca existiu em prod, e `saldoMensalDevido()` sempre caiu no saldo do PLANO sem nenhum teste pegar (`RefreshDatabase` sempre recria do zero e passa pelo bloco de criação). Corrigido na Task 1 da escada 2026-10 (commit `349b006e`): migration ganhou o bloco idempotente + `ALTER TABLE` manual em prod + backfill das 3 assinaturas ativas não personalizadas (`account_subscriptions` 24/1/28) com o saldo que já recebiam (160/750/750). Add-ons mensais via saldo: `assentos_extras`, `espaco_extra_pacotes` e, desde 2026-10-08, `oabs_extras` (OABs acima do teto do plano pago, R$ 19/mês — `AddonService`; coluna no bloco de criação E no bloco idempotente, mais ALTER manual em prod). `asaas_subscription_id` (2026-10-15, unique, bloco idempotente + ALTER em prod): a assinatura recorrente no Asaas, ao lado de `mp_preapproval_id`; quem tem uma é cancelada pelo Asaas. `cancela_em` (2026-10-16, bloco idempotente + ALTER em prod): cancelada pelo cliente, segue `ativa` até o fim do período pago; `assinatura:encerrar-canceladas` encerra e a concessão mensal não passa dessa data. `cartao_salvo_id` (2026-10-21, FK `cartoes_salvos`, coluna criada na migration `2026_02_25_000002` porque depende da tabela do cartão): assinatura no Asaas paga pelo cartão salvo; nulo = boleto/Pix/fatura. |
| `monitoramento_planos` | 6 | `MonitoramentoPlano` | ⚠️ `custo_creditos` guarda **R$**, apesar do nome |
| `monitoramento_leituras` | Nova | Query Builder | [Monitoramento no Estúdio](../produtos/consulta-cnpj/README.md#monitoramento-no-estúdio). Chave primária composta de `user_id`, `assinatura_id` e `mudanca` (64 caracteres). `visto_em` guarda a primeira leitura. `vencimento` (JSONB opcional) conserva fonte, situação, validade e instante do aviso de renovação que seria sobrescrito na reemissão. Exclusão em cascata pelas duas FKs e índice por assinatura. |
| `monitoramento_assinaturas` | 0 | `MonitoramentoAssinatura` | Assinatura de monitoramento recorrente de CNPJ. `modo` (2026-10-14): `frequencia` (a cada `frequencia_dias`) ou `vencimento` (renovação de certidão: 1 fonte, agenda pela validade — ver [`../produtos/consulta-cnpj/monitoramento-continuo/renovacao-certidoes.md`](../produtos/consulta-cnpj/monitoramento-continuo/renovacao-certidoes.md)). `tentativas_desde` (timestamp, 2026-10-14): marco do contador de tentativas da renovação — reinicia ao ligar/religar e quando a validade avança, nunca na 2ª via da mesma certidão. ⚠️ Colunas `modo` e `tentativas_desde` aplicadas à mão em prod (ALTER), iguais à migration |
| `comercial_parametros` | 2 | *(sem model)* | ⚠️ Chave-valor editável pelo admin, lido por `ComercialParametroService`. Controla `minimum_deposit`, `arredondamento_repasse_cartorio`, `custo_api_repasse_cartorio`. **Chave ausente cai no default do serviço** — a tabela ter 2 linhas não significa que só 2 parâmetros existem. 🔴 `margem_repasse_cartorio` (margem fixa em R$) saiu daqui em 2026-08-21 — virou `margem_onr_pct`, capability por `SubscriptionPlan` (tabela `subscription_plans.capabilities`), não parâmetro global |

## Área fiscal (apagada em 10/12/2026)

As tabelas de EFD/SPED (`efd_importacoes`, `efd_notas`, `efd_notas_itens`, `efd_notas_consolidados`,
`efd_catalogo_itens`, `efd_catalogo_historico`, `efd_apuracoes_icms`, `efd_apuracoes_contribuicoes`,
`efd_retencoes_fonte`, `efd_divergencias`, `efd_estoque`), de XML (`xml_importacoes`, `xml_notas`,
`xml_notas_itens`), do Clearance (`nfe_consultas`, `cte_consultas`,
`clearance_divergencia_tratamentos`, `clearance_divergencia_tratamento_historicos`) e
`catalogo_alerta_descartes` saíram com a área fiscal. As migrations que as criavam ficaram vazias
(o histórico de `migrations` da produção continua batendo) e o dump de segurança está fora do repo,
no servidor (`/root/backup-fiscal-20261210/fiscal.dump`).

Sobraram em `participantes` as colunas `importacao_efd_id` e `importacao_xml_id`, sem FK: só marcam
a origem do cadastro.

| Tabela | Linhas | Model | Nota |
|---|---:|---|---|
| `certificados_digitais` | 0 | `CertificadoDigital` | Certificado A1 do cliente, usado pelos robôs (SEFAZ MG, juntas). Nasceu com o Clearance |

## Certidões

📘 [`../verticais/advocacia/certidoes.md`](../verticais/advocacia/certidoes.md)

| Tabela | Linhas | Model | Nota |
|---|---:|---|---|
| `certidoes` | 30 | `Certidao` | A certidão mais recente por `(user_id, alvo_documento, tipo)` |
| `certidao_pedidos` | 6 | `CertidaoPedido` | Máquina de estados das 2 trilhas assíncronas. `entrega` = `protocolo` \| `email`; TJGO usa também `orcamento`/`aguarda_aprovacao`/`cancelado` fora do sweep, orçamento versionado em `correlacao` e contexto/preço em `alvo_contexto`, sem coluna nova ([contrato](../provedores/tjgo/certidoes.md#atendimento-e-orcamento--15102026)). A cadeia dominial (`registradores_cadeia_dominial`) usa os mesmos três e mais `quitando` (aprovado, pagando o cartório), também fora do sweep ([desenho](../provedores/onr/cadeia-dominial.md)). A pesquisa qualificada (`registradores_pesquisa_qualificada`) usa `qualif_cotando`/`qualif_cotada`/`qualif_enviando`/`qualif_aguarda`/`qualif_cancelada`, todos fora do sweep ([sistema](../provedores/onr/f4-f5-multi-uf-e-qualificada.md)). As certidões por tipo (11 chaves `registradores_certidao_*` e `registradores_documento_arquivado`) usam `ctipo_cotando`/`ctipo_cotada`/`ctipo_enviando`/`ctipo_cancelada` fora do sweep e entram em `solicitada` com o protocolo ([sistema](../provedores/onr/produtos-novos.md)) |
| `certidao_emails_quarentena` | 19 | `CertidaoEmailQuarentena` | E-mail que não casou com pedido aberto. Nunca chuta |
| `cartorio_documentos_pedidos` | 4 | `CartorioDocumentoPedido` | Matrícula/certidão de imóvel via RI Digital do ONR |
| `cartorio_serventias` | 7.121 | `CartorioServentia` | Catálogo de serventias do RI Digital na forma consultável: uma linha por `(servico, uf, opcao_cidade, nome)`, espelhada pelo `onr:medir-cartorios` da MESMA passada pública que gera o snapshot. Criada à mão em 30/10/2026 (`CREATE TABLE` por `psql`; a migration é a de `cartorio_documentos_pedidos`, pela regra de não criar migration) e carregada nos **dois** serviços: 3.678 em `certidao` e 3.443 em `matricula` — as coberturas divergem medidamente, que é a razão da coluna `servico`. ⚠️ `enderecavel` falso **não** implica `ordinal` nulo: o rótulo medido que diz "EXTINTO" também zera o flag. `cns` só entra medido, nunca deduzido, e hoje está nulo em todas as linhas ([localizador](../provedores/onr/localizador-serventias.md)) |
| `pesquisa_previa_pedidos` | 9 | `PesquisaPreviaPedido` | Pesquisa Prévia de bens no ONR, feita pelo RPA: fila serial por `conta`, `idempotency_key` UNIQUE contra pagar duas vezes, `saldo_antes`/`saldo_depois` como prova de débito. `consulta_lote_id` (2026-09-25) é o lote que pediu — o emolumento é debitado num job da fila `rpa`, e sem ele o custo entrava no ledger sem lote. [ONR](../provedores/onr/onr-ridigital.md) |

## Monitoramento processual

A migration de processos cria as três tabelas `processo_estudio_*` do [Estúdio](../produtos/monitoramento-processos/README.md#atualização-do-banco-do-estúdio). A cor (0 a 4, padrão 0) já nasce com `processo_pastas`. A conta vem de `processos.user_id`. A exclusão física do processo apaga suas marcas, notas e compromissos em cascata.

📘 [`../produtos/monitoramento-processos/`](../produtos/monitoramento-processos/README.md)

| Tabela | Linhas | Model | Nota |
|---|---:|---|---|
| `processos` | 1.268 | `Processo` | ⚠️ `arquivado_em` (2026-09-07) = DORMÊNCIA, não lixeira: marcado quando o cadastro dono é excluído. Scope **global** esconde de toda leitura — quem precisa ver pede `comArquivados()`. `excluido_em` (2026-10-20) = o usuário excluiu o processo: vem junto de `arquivado_em` e busca passiva não ressuscita (só monitorar pelo número). Ver `produtos/monitoramento-processos/exclusao-do-cadastro.md`. ⚠️ `prepago_valor` (decimal, nulo = nada à espera) + `prepago_mensalidade` (2026-10-21): verificação JÁ DEBITADA pela confirmação do lote colado e ainda não lida — `CobrancaMonitoramento::cobrarProcesso` consome sem debitar, `VarrerLoteMonitoradoJob` devolve o que sobrar. Zero é pré-pago real (franquia). Ver `produtos/monitoramento-processos/colar-varios-cnj.md` |
| `processo_movimentacoes` | 7.287 (2026-09-08) | `ProcessoMovimentacao` | `historica` = primeira captura ou ampliação do histórico: permanece na trilha, fora dos badges de novidade e da trava. Detalhes em `produtos/monitoramento-processos/acervo-por-cliente.md` |
| `processo_vinculos` | 37 | `ProcessoVinculo` | Apensos e processos ligados |
| `processo_alteracoes` | 1 | `ProcessoAlteracao` | |
| `movimentacao_rotulos` | 17 | `MovimentacaoRotulo` | Rótulo só converge após `movimentacao:renormalizar-rotulos --force` |
| `vigilancias_parte` | 10 (18/10/2026) | `VigilanciaParte` | Varredura por parte, não por processo; `inclusa_plano` boolean defaultfalse, inclusão semanal reservada por conta, adicionada à migration existente de processos em09/10/2026 |
| `vigilancia_execucoes` | Opcional, fora do gabarito de 22/12/2026 | `VigilanciaExecucao` | `tjsp:estrutura-vigilancia --aplicar` instala a tabela. Um ciclo por vigilância/documento com checkpoints e desfechos por acervo. Motor TJSP desligado; [contrato](../provedores/tjsp/README.md#implementação-da-descoberta--17102026) |
| `processo_documentos` | Opcional, fora do gabarito de 22/12/2026 | `ProcessoDocumento` | Identidade/evidência processo×documento por conta, unique `(processo_id, documento)`; distinta da pasta da capa e dos apensos de `processo_vinculos` |
| `vigilancia_descobertas` | Opcional, fora do gabarito de 22/12/2026 | `VigilanciaDescoberta` | Achado por execução/vínculo/acervo, com grau, evento, baseline, evidência e data de alerta. Instalação opcional com `tjsp:estrutura-vigilancia --aplicar` |
| `monitoramento_execucoes` | 0 (instalada 20/10/2026) | — (`RegistroExecucaoMonitoramento` escreve via `DB`) | Uma linha por verificação automática: varredura de processo (`tipo=processo`, uma por processo do grupo), vigilância de parte (`parte`) e janela do DJEN por OAB (`oab`). Existe porque nenhum dos três vira `consulta_lotes` — a trilha admin e a ficha do usuário não os enxergavam. `alvo_id` sem FK (aponta a tabela do `tipo`); `alvo_rotulo` guarda o nome. `desfecho`: `novidade`, `sem_novidade`, `nao_localizado`, `sem_resposta`, `indisponivel`, `nao_executada`, `sem_processos`. `created_at` UTC passado pelo PHP, sem default do banco. Dinheiro (delta de 20/10/2026, aplicado à mão): `valor_cobrado` (nulo = sem cobrança anotada), `valor_estornado`, `cobranca` = motivo (`verificacao`, `franquia`, `mensalidade`, `mensalidade_vigente`, `sem_custo`, `consulta_unica`, `cota_plano`, `continuacao`) — R$ 0 não deixa linha no ledger, por isso o motivo mora aqui; a cobrança anota no cache (`monitoramento:cobranca:{tipo}:{id}`, 1 h) e o registro consome. Tempo e custo (delta de 21/10/2026, aplicado à mão): `duracao_ms` (da primeira chamada à origem até o registro) e `custo_provedor` (o que o ledger `provedor_custos` gravou durante a verificação, medido por `RegistroCustoProvedor::medir`/`abrirMedicao`; numa consulta por documento que cobre o grupo, rateado entre os processos, com o total em `detalhes.custo_grupo`). Nulo = não medido: linha anterior ou verificação que não chamou a origem. Sem histórico anterior a 20/10/2026. Lida por `TrilhaMonitoramentoService` e `AdminUsuariosService::timeline`. ⚠️ A linha NÃO diz se o alvo segue monitorado (a OAB removida é apagada e as linhas ficam): a situação de hoje é derivada na leitura, contra `oabs_monitoradas`/`processos`/`vigilancias_parte` (`TrilhaMonitoramentoService::SITUACAO_SQL`) |
| `monitoramento_encerramentos` | 5 (instalada 20/10/2026, backfill) | — (`RegistroExecucaoMonitoramento::encerramento` escreve via `DB`) | Quando um monitoramento de OAB (`tipo=oab`) ou de parte (`parte`) acabou: `alvo_rotulo`, `iniciado_em`, `encerrado_em`, `encerrado_por` (o ator). Existe porque a OAB removida é APAGADA de `oabs_monitoradas` e a vigilância cancelada não guarda a hora — processo não precisa (`monitorado_ate` na própria linha). Gravada em `OabController::destroy` (antes do delete, na mesma transação) e `VigilanciaPartes::cancelar` (só na transição). `alvo_id` sem FK. Backfill: OAB 4 e vigilâncias 34/35/37/38, provados pelo `account_activity_logs` (DELETE da rota + sequência de ids); vigilâncias 29–32 sem prova ficam sem linha e a trilha mostra o fim aproximado (`updated_at`). Lida por `TrilhaMonitoramentoService` |
| `processo_pastas` | 1 (renomeada 2026-10-25) | `ProcessoPasta` | Pasta = nome dado a um grupo do acervo (colagem de vários CNJ; [spec](../produtos/monitoramento-processos/colar-varios-cnj.md)). Unique `(user_id, nome)`; `criado_por` = ator, sem FK. ⚠️ Excluir pasta não toca processo; `user_id` = dono da conta. A instalação limpa cria a pasta, os vínculos e as colagens com os nomes atuais. |
| `processo_estudio_marcas` | Instalação padrão | `AtosEstudio` | Chave composta por processo e alvo. Favorito, leitura explícita e responsável. `processo`, `m:<id>` para movimentação ou `d:<djen_id>` para publicação. |
| `processo_estudio_anotacoes` | Instalação padrão | `CarteiraEstudio` | Texto, fixação, processo e referência opcional ao ato. |
| `processo_estudio_compromissos` | Instalação padrão | `CarteiraEstudio` | Agenda manual do processo, responsável, ato opcional, data e hora de São Paulo, tipo, observações e conclusão. |
| `processo_aviso_preferencias` | 0 ativos (2026-11-08) | `ProcessoAvisoPreferencia` | Delta aditivo instalado; ativação individual e opt-in específico de WhatsApp, ambos desligados por padrão; horário e silêncio em São Paulo. [Spec](../produtos/monitoramento-processos/avisos-personalizados.md) |
| `processo_aviso_regras` | 0 (2026-11-08) | `ProcessoAvisoRegra` | Delta instalado; escolha por usuário, escopo, categoria e canal; `escopo_id=0` no padrão. Unique composto garante uma escolha por dimensão. [Spec](../produtos/monitoramento-processos/avisos-personalizados.md) |
| `processo_aviso_eventos` | 0 (2026-11-08) | `ProcessoAvisoEvento` | Delta instalado; identidade estável do ato ou alteração; alerta da Central vinculado quando existe. [Spec](../produtos/monitoramento-processos/avisos-personalizados.md) |
| `processo_aviso_entregas` | 0 (2026-11-08) | `ProcessoAvisoEntrega` | Delta instalado; ledger por evento, destinatário e canal, com estado/horário/tentativas; enfileirado e aceito não significam leitura. [Spec](../produtos/monitoramento-processos/avisos-personalizados.md) |
| `processo_pasta_itens` | 41 (renomeada 2026-10-25) | — (pivô de `ProcessoPasta::processos` / `Processo::pastas`) | Unique `(pasta_id, processo_id)`; `created_at` apenas. Cascade nos dois lados: apagar pasta ou processo só solta o item |
| `processo_colagens` | 1 (2026-10-25) | `ProcessoColagem` | Retrato de UMA confirmação do lote colado de CNJ, lido pela tela de acompanhamento `/app/processos/listas/{id}` ([spec](../produtos/monitoramento-processos/colar-varios-cnj-acompanhamento.md)). `itens` jsonb = cada número do `conferir` + `situacao` (`buscando`, `religado`, `ja_monitorado`, `fora`, `falha`, `pausado_saldo`), `processo_id`, `erro`; o desfecho da busca vem de `monitoramento_execucoes`. `pasta_id` nulo quando a pasta é excluída (`pasta_nome` guarda o nome); `user_id` = dono, `criado_por` = ator sem FK. Gravação nunca derruba a confirmação (`processos.colagem.nao_registrada` no log). A migration de processos cria a tabela com a pasta vinculada |
| `oabs_monitoradas` | 2 (2026-10-08) | `OabMonitorada` | OAB acompanhada pela conta (F3 — `produtos/monitoramento-processos/djen-monitoramento-por-oab.md`). Unique `(user_id, numero, uf, complemento)`; complemento explícito N/A/B/S ou vazio, sem inferência. `estados`/`estados_sugeridos` jsonb de UFs; `carteira_tjgo` jsonb de checkpoint (inscrição, próxima página, páginas, restritos, concluída/limitada), independente das UFs |
| `oab_processos` | 0 (2026-09-29) | — (pivô de `OabMonitorada::processos`) | Carteira da OAB: `origem` = `djen` \| `tribunal` \| `ambos`. ⚠️ Escrever só por `OabMonitorada::vincular()` — a relação herda o escopo que esconde arquivado |
| `eproc_distribuicoes` | ~11 mil/dia (2026-10-02) | `EprocDistribuicao` | Índice da Lista de Distribuição pública do eproc do TJSP (`produtos/monitoramento-processos/eproc-distribuicao-tjsp.md`). Unique `(tribunal, grau, numero_cnj)`; `dia_lista` = dia da lista que o trouxe; `base` = `''` (lista principal do grau) ou `'EF'` (execução fiscal e Fazenda Pública, host `consulta_1gef`, 2026-10-20). Coletado por `eproc:distribuicao-coletar` |
| `eproc_distribuicao_partes` | ~27 mil/dia | `EprocDistribuicaoParte` | Partes de cada distribuição, só NOME (a lista não traz CPF/CNPJ). `nome_normalizado` (`App\Support\NomeParte`) indexado — é a chave de busca. `polo` `ativo`/`passivo` |
| `radares_distribuicao` | 0 (criada 2026-10-19) | `RadarDistribuicao` | Radar de distribuição (`produtos/radar-distribuicao/README.md`): tema (`classes`/`assuntos` jsonb) + região (`localidades` jsonb, `orgao_contem`) + `graus` sobre `eproc_distribuicoes`. `desde` = início da vigência dos filtros (criação; editar filtro/cobertura move) — só avisa o distribuído depois disto. Criada na migration de processos |
| `radar_distribuicao_achados` | 0 (criada 2026-10-19) | `RadarDistribuicaoAchado` | Processo do índice que bateu num radar. Unique `(radar_id, eproc_distribuicao_id)`; `notificado_em` nulo = ainda não foi no e-mail |
| `eproc_distribuicao_coletas` | Opcional, fora do gabarito de 22/12/2026 | `EprocDistribuicaoColeta` | Chave única por tribunal, grau, base e dia. Status da coleta, contagens declarada/gravada/partes, tentativas, hash, início/fim e última conclusão completa. O comando `tjsp:estrutura-vigilancia --aplicar` cria a tabela. O calendário é registrado por coleta |
| `djen_comunicacoes` | 0 (2026-09-29) | `DjenComunicacao` | Comunicação do DJEN por OAB. ⚠️ Unique `(oab_monitorada_id, djen_id)`, não global: a mesma publicação para duas OABs da conta são duas linhas. `status` `P`/`C` (cancelada) |

A migration de processos cria `vigilancias_parte.certidao_estado` como JSONB anulável. O campo guarda `veredito`, `numeros` CNJ e `versao` do último resultado válido da CEAT. Respostas com erro ou indeterminadas preservam esse estado. O alerta e a atualização do estado compartilham a transação.

A mesma migration cria os campos JSONB anuláveis `oabs_monitoradas.carteira_tjmt` e `vigilancias_parte.tjmt_coleta`. Eles guardam a execução, o alvo, a próxima página, os itens vistos, os totais, a conclusão, os restritos e os limites. A retomada da coleta preserva a cobrança ou a reserva semanal original.
Contrato e limites em [`../provedores/tjmt/consulta-processual.md`](../provedores/tjmt/consulta-processual.md).

A coluna `vigilancias_parte.cobranca_por_verificacao` nasce com o valor `false`. Os dez contratos anteriores a 18/10/2026 conservaram a mensalidade. Com `true`, cada verificação usa o preço avulso, `preco_mensal` estima o mês e `cobrado_ate` fica vazio.

A descoberta TJSP usa quatro datas opcionais em `vigilancias_parte`, `inicio_vigilancia_em`, `tjsp_ultima_tentativa_em`, `tjsp_ultima_valida_em` e `tjsp_ultima_completa_em`. O comando `tjsp:estrutura-vigilancia` inspeciona a estrutura. Com `--aplicar`, cria os campos e as quatro tabelas opcionais em transação com `lock_timeout` de 2 s. O [guia do TJSP](../provedores/tjsp/README.md) registra as condições de ativação. A verificação local usa o banco de teste da worktree.

## Cálculos jurídicos

📘 [`../produtos/calculos/`](../produtos/calculos/README.md)

| Tabela | Linhas | Model | Nota |
|---|---:|---|---|
| `indices_economicos_cache` | 1.192 | `IndiceEconomicoCache` | Índices de correção. É cache persistido, não dado do usuário |
| `calculos_atualizacao` | 0 | `CalculoAtualizacao` | Atualização de débito judicial. `respostas_assistente` (jsonb, 2026-09-24) = cálculo nascido no assistente em etapas; null reabre no modo avançado. `pct_cumprimento` = honorários do art. 523. Autosave (2026-10-02): `rascunho` jsonb `{editor, etapa, dados}` nullable; `chave_rascunho` UUID unique por usuário; `revisao` integer. Rascunho tem precedência na reabertura; null = concluído. Delta aditivo aplicado em prod. `versao` smallint default 1 (23/12/2026): sobe quando a conta de um cálculo concluído muda, uma vez por sessão de edição; o PDF mostra "Versão N" com o mesmo Nº. Delta: `ALTER TABLE calculos_atualizacao ADD COLUMN IF NOT EXISTS versao SMALLINT NOT NULL DEFAULT 1` |
| `lancamentos_atualizacao` | 0 | `LancamentoAtualizacao` | Lançamentos do cálculo acima |
| `calculos_custo_processo` | 0 | `CalculoCustoProcesso` | Custo de processo. Autosave (2026-10-02): `rascunho` jsonb nullable, `chave_rascunho` UUID unique por usuário, `revisao` integer; mesma convenção da atualização. Totais anteriores não são apresentados enquanto houver rascunho. Delta aditivo aplicado em prod. `versao` smallint default 1 (23/12/2026), mesma regra da atualização. Delta: `ALTER TABLE calculos_custo_processo ADD COLUMN IF NOT EXISTS versao SMALLINT NOT NULL DEFAULT 1` |
| `itens_custo_processo` | 0 | `ItemCustoProcesso` | Itens do custo acima |

## Cadastros e identidade

📘 [`../produtos/cadastros/`](../produtos/cadastros/) · [`identidade/`](identidade/README.md)

| Tabela | Linhas | Model | Nota |
|---|---:|---|---|
| `clientes` | 19 | `Cliente` | Inclui a "empresa própria" (`is_empresa_propria`), criada pelo middleware |
| `participantes` | 809 | `Participante` | **Compartilhada** entre EFD, XML e cadastro manual |
| `participante_scores` | 242 | `ParticipanteScore` | Score de Risco (CNPJ e CPF, participante ou cliente). `score_total`/`classificacao` = global; `eixos`/`cobertura` (jsonb) e `metodologia_versao` desde 13/11/2026 ([score-risco-eixos](../produtos/score-risco/score-risco-eixos.md)). `score_cnd_*`/`score_fgts`/`score_trabalhista` seguem como subscores legados lidos por alertas e BI. **Fonte única de risco** — nenhuma feature recalcula por conta própria |
| `participantes_grupos` | 0 | `ParticipanteGrupo` | Agrupamento de participantes. Nunca usado |
| `participantes_grupos_pivot` | 0 | *(sem model)* | ⚠️ Pivô do agrupamento acima |

## Alertas

📘 [`../produtos/score-risco/alertas/`](../produtos/score-risco/alertas/README.md)

| Tabela | Linhas | Model | Nota |
|---|---:|---|---|
| `alertas` | 813 | `Alerta` | |
| `alerta_auditorias` | 63 | `AlertaAuditoria` | Trilha de quem viu/tratou o alerta |

## Conta, multiusuário e LGPD

📘 [`multiusuario.md`](multiusuario.md) · [`lgpd/`](lgpd/README.md)

| Tabela | Linhas | Model | Nota |
|---|---:|---|---|
| `users` | 7 | `User` | `password_change_required` (boolean, default false; fora de fillable) exige troca da senha inicial antes de liberar o app. `email_consulta_concluida` (boolean, default false) controla o envio opcional do kit por e-mail. `whatsapp_avisos` (boolean, default **true**, 2026-10-08) é o opt-out do aviso de entrega assíncrona no WhatsApp (`WhatsappChannel`); o e-mail segue obrigatório. `avisos_admin_email` (boolean, default **true**, 2026-10-20, ALTER manual em prod) cala só o E-MAIL dos avisos de operação (`App\Notifications\*Admin`) para um admin, via `routeNotificationForMail`; o admin segue no console (sócio/apoio fora do plantão). Chave na edição do usuário em `/app/admin/usuarios`. `visaoNavegacao()` decide a árvore da sidebar. `persona`/`persona_outro`, `volume_consultas_mes` e `objetivo_inicial` vêm do cadastro em etapas. `oab_numero`/`oab_uf` (opcionais), `origem_cadastro` ("Como nos conheceu?", slug de `config('cadastro.origens')`; não nulo = conta criada pelo formulário público) e `origem_utm` (jsonb, UTM/referrer do 1º toque) vêm do cadastro enxuto (2026-09-28). ⚠️ `alertas_certidao_antecedencia`/`alertas_certidao_pos_vencimento` guardam as FAIXAS em CSV e são **nullable sem default** — NULL = usa o default do config, `''` = "não lembrar depois de vencida". `bonus_expira_em` (2026-09-30) é o relógio do bônus de qualificação — ⚠️ desde então `trial_credits_*` é o balde de **saldo promocional** (trial antigo OU bônus), não só trial; bônus nunca preenche `trial_expires_at`. `credito_campanha_restante`/`_concedido`/`_expirado`/`_estornado` (este último = campanha retirada por chargeback, nunca gasta nem expirada; identidade: concedido = restante + gasto líquido + expirado + estornado) (decimal 10,2, default 0, espelham `trial_credits_*`; `_concedido - _restante - _expirado` é o espaço de reposição de estorno) e `credito_campanha_expira_em` (2026-11-04, ALTER aplicado em prod em 05/11) são o balde de CRÉDITO DE CAMPANHA do analista de uso: separado do `trial_credits_*` para a campanha ser medida sem mistura; consumido ANTES do trial (campanha → trial → pago) em `SaldoService::debitar`; expira em `trial:expirar-saldo` (tipos `credito_campanha`/`credito_campanha_expiracao`). Verificação de celular (2026-11-20, ALTER aplicado em prod): `telefone_verificado_em` (zera quando `telefone` muda), `exige_celular_em` (exigência individual pelo admin), `suspeita_em`/`suspeita_motivo`/`suspeita_por` (marca do admin; exige celular e e-mail); regra única em `App\Support\Auth\VerificacaoExigida`, ver `docs/plataforma/verificacao-celular.md` |
| `trial_qualificacoes` | 0 | `TrialQualificacao` | Bônus de qualificação, UMA por conta (`account_id` UNIQUE): respostas do formulário (jsonb) + triagem do admin + `reuniao_em` (horário confirmado da conversa, UTC) (`respondido` → `reuniao`/`whatsapp`/`negado` → `concluido`). Escritor único `BonusQualificacaoService`. [`../produtos/bonus-qualificacao.md`](../produtos/bonus-qualificacao.md) |
| `accounts` · `account_members` · `account_invitations` | 5 · 6 · 1 | | Workspace, papéis e convites. `accounts.webhook_url`/`webhook_segredo` (2026-08-31) = webhook de conclusão da API pública — ⚠️ o segredo é gravado **em claro** de propósito (é com ele que NÓS assinamos; hash o tornaria inútil) e fica em `$hidden` no model. `account_members.cota_reais` (2026-08-20) é o teto de gasto do membro sobre o caixa do dono — ⚠️ **NULL = sem teto**, zero é teto de verdade; `cota_definida_em` marca o INÍCIO do regime, não a última mexida. `accounts.fontes_sensiveis_liberadas` (jsonb, 2026-09-12) = mapa `chave => {em, por}` das fontes que a operação habilitou para a conta (`App\Support\FonteSensivel`) — ⚠️ **não mora no `acordo_personalizado`** de propósito: aquele JSON é anulado fora do plano Personalizado, e acesso não pode depender de troca de plano. Fora do `$fillable`; escreve só `AdminAcaoService::definirFontesSensiveis`, com motivo na trilha. `accounts.api_pedida_em`/`api_pedida_por` (2026-11-12) = pedido de liberação da API feito pelo cliente (chat do assistente ou `/app/apis`, `App\Services\Api\PedidoAcessoApi`) — ⚠️ é intenção, não acesso: quem abre a porta segue sendo `api_liberada_em` |
| `provedor_custos` | 1.100 | `ProvedorCusto` | **O NOSSO dinheiro saindo para o fornecedor** — uma linha por chamada faturada, com o `header.price` REAL (não o preço de tabela). ⚠️ Não confundir com `credit_transactions`, que é o dinheiro do CLIENTE. Append-only, sem `updated_at`. Começou vazia em 2026-08-22: o custo era lido e descartado, e não há backfill possível. 🔴 **Três colunas de atribuição, e cada uma já falhou calada:** `consulta_lote_id` (só gravado desde 2026-08-08, via `RegistroCustoProvedor::contexto()` — **e o `consultas:backfill-fonte` não o marcava até 2026-09-10**, então o gasto da re-execução do lote 622 nasceu órfão), `origem` (`consulta` \| `backfill` — é o que separa a chamada original da que consertou um defeito nosso) e `fonte_chave` (NULL legítimo só em slug fora do catálogo; ficava NULL em TODA fonte de slug com placeholder — as 8 chamadas de CEAT da base, R$ 1,92, até o `chavePorSlug` casar por padrão em 2026-09-10, e as 8 foram corrigidas retroativamente). Sem as três, a trilha mostra `—` no custo da linha e a soma do lote subestima o que o fornecedor faturou. Desde 2026-09-14 (`95ef207`) somam-se `account_id` — que era escrito mas chegava **sempre nulo**, porque `contaAtual()` lê o `AccountContext` e a consulta roda no worker, sem request, e hoje vem de quem chama — e `preco_cliente_reais`, que separa chamada INCLUSA de chamada VENDIDA (a pergunta da franquia do plano). ⚠️ `preco_cliente_reais` nulo é "este caminho não informou", **jamais zero**: zero significa incluso e inflaria a franquia de quem pagou. 🔴 As duas entraram por EDIÇÃO da migration existente, então prod exigiu `ALTER` manual — sem ele, `ConsumoInclusoService` derrubava `/app/processos` e `POST /app/consulta/nova/fontes/executar` em 500 (`column "preco_cliente_reais" does not exist`). Delta aplicado em 2026-09-15 |
| `fonte_chamadas` | 0 | `FonteChamada` | TEMPO de cada chamada externa (2026-09-25), faturada ou não, inclusive a que estourou (`status = excecao`). Escrita pelo `ProviderObservado` via `RegistroTempoChamada`, com lote/origem/fonte lidos do contexto do `RegistroCustoProvedor`. `created_at` sem default do banco (UTC pelo PHP). [Tempo por fonte](camada-consultas/tempo-por-fonte.md) |
| `provedor_saldos` | 2 | `ProvedorSaldo` | MARCO de saldo conferido na origem, não saldo corrente — o corrente é derivado (marco − gasto do ledger). ⚠️ O saldo do ONR é LIDO no portal por RPA; o da InfoSimples só pode ser DERIVADO, porque eles não expõem endpoint de saldo. 🔴 **`tipo = 'mensalidade'` é OUTRO eixo e não é saldo** (2026-09-14): guarda o pagamento da assinatura de provedor cobrado por mês (bot do Telegram, R$ 40), com `valido_ate` = pagamento + 30 dias; `ProvedorSaldo::ultimoDe()` exclui essas linhas, senão registrar a fatura de R$ 40 viraria "saldo conferido em R$ 40" |
| `personal_access_tokens` | 0 | `ApiToken` | Credencial da API pública (Sanctum). ⚠️ O `tokenable` é a **`Account`**, nunca o `User` — token de pessoa cairia quando ela sai da empresa. `abilities` guarda escopo por fonte (`consultas:{slug}`) e **nunca** o curinga `*`; `prefixo`/`ultimos4` são a pista de identificação; `token_cifrado` (cast `encrypted`, 2026-10-15) é a cópia para o dono ver de novo sob senha — o Guard só lê o hash de `token` ([tela-tokens](api/tela-tokens.md)); revogação é **DELETE**, e o registro fica em `account_activity_logs` |
| `account_activity_logs` | 6 | `AccountActivityLog` | Trilha da conta. Desde 2026-08-20 recebe também **página aberta, download, escrita e 403** (`RegistrarAtividadeConta`), além dos eventos de equipe — cresce por navegação, e a poda diária `trilha:podar` tem duas réguas |
| `admin_action_logs` | 6 | `AdminActionLog` | Ação de admin sobre usuário — auditada |
| `consent_logs` | 16 | `ConsentLog` | Consentimento e aceite |
| `consulta_publica_remocoes` | 2 | `ConsultaPublicaRemocao` | Pedido LGPD (art. 18) de quem aparece como sócio PF na página pública de um CNPJ (2026-09-28). Um pendente por (CNPJ, sócio, e-mail): reenvio atualiza o existente (`RemocaoSocioPublico::solicitar`, 2026-10-19). Anônimo — quem pede não tem conta —, por isso só `status = aceita` (decisão do admin em `/app/admin/remocoes-lgpd`) esconde o sócio, casando por `nome_canonico` dentro do `cnpj`. Fonte única do corte: `RemocaoSocioPublico`. A migration de resultados de consulta cria essa tabela. [`../produtos/consulta-publica/`](../produtos/consulta-publica/README.md) |
| `priv_cpf_cadastro` | 8 | `PrivCpfCadastro` | Perfil PF durável; `sexo` nullable (VARCHAR 30) preserva o quarto dado da descoberta nominal, junto de CPF, nome e nascimento. Migration existente editada; banco vigente atualizado por `ADD COLUMN IF NOT EXISTS` em 2026-10-08 |
| `priv_cpf_operacoes` · `priv_cpf_relacionamentos` · `priv_docs` | 0 | | Estruturas LGPD ainda sem uso |

**Despesas operacionais (19/10/2026):** `provedor_custos.origem = manual` registra despesas avulsas em R$, com descrição em `slug` (`manual: ` + até112 caracteres). `account_id`, `consulta_lote_id`, `fonte_chave` e `preco_cliente_reais` ficam nulos; autoria em `admin_action_logs` (`provedor_custo_manual`, detalhe com ID da despesa), atomicamente. Sem coluna nova. Resumo do admin combina esse ledger com mensalidades em reais de `provedor_saldos`, excluindo recargas/acertos e mensalidades em moeda estrangeira. [Contrato da tela](../produtos/admin/README.md#despesas-dos-provedores--19102026).

## Analista de uso

📘 [`analista-de-uso.md`](analista-de-uso.md)

| Tabela | Linhas | Model | Nota |
|---|---:|---|---|
| `eventos_uso` | 13 (2026-11-05) | `EventoUso` | O rastro de uso, append-only (`criado_em`, sem `updated_at`). `user_id` nulo = visita anterior ao cadastro, ligada depois pelo `visitante_id`. Gravada por `RegistrarEventoUso`, que nunca lança. Guarda também as sugestões do Estúdio (`sugestao_*`), e a dispensada vale 30 dias. 🔴 `contexto` jamais recebe CPF/CNPJ |
| `usuario_estados` | 60 (2026-11-05) | `UsuarioEstado` | Uma linha por ENTRADA em estado (`saiu_em` nulo = aberto). `prioridade` mora aqui, não no parecer: envelhece sozinha |
| `pareceres_uso` | 1 (2026-11-05) | `ParecerUso` | Parecer do analista e seu desfecho (`decisao`, `creditado_em`, `gasto_em_14d`). Sem `prioridade`: a fila ordena por join com o estado aberto. As migrations de WhatsApp, usuários e dossiês criam, respectivamente, `eventos_uso`, `usuario_estados` e `pareceres_uso` |
| `assistente_conversas` | 0 (2026-11-08) | `AssistenteConversa` | Conversa do assistente, privada do ATOR (`ator_id`, quem fala); `user_id` é o dono, quem paga. Ler sempre por `doAtor()`. `encerrada_em` nulo = aberta. `nonce` fecha a chave do token de confirmação de prévia (saiu da sessão para o turno rodar na fila sem id de sessão no payload). Ver [`assistente-ia`](../produtos/assistente-ia/README.md). Nasce na mesma migration de `eventos_uso` |
| `assistente_mensagens` | 0 (2026-11-08) | `AssistenteMensagem` | Mensagens (`papel` usuario/assistente/ferramenta). Só `texto` volta ao modelo; `payload` jsonb guarda os resultados das ferramentas e snapshots append-only dos rascunhos de cálculo (`papel=ferramenta`, `texto=calculadora:<tipo>`, privados da conversa, sem bolha e sem envio ao modelo); `incompleta` = turno encerrado por orçamento. Só `created_at`. Medição do turno (delta de 18/11/2026, aplicado à mão em prod e nos bancos de teste), só na mensagem `assistente` que fecha o turno: `tokens_entrada`/`tokens_saida` (somados de todas as rodadas; existiam desde a criação e nunca tinham sido gravados), `custo_reais` numeric(12,6) estimado pela tabela `cartorio.leitura_matricula.precos_usd` (`CustoModelo`, sem desconto de cache), `modelo`, `rodadas`, `duracao_ms`. Gravado por `RegistrarUsoTurno`, inclusive em turno que falhou; o mesmo custo vai a `provedor_custos` (`provedor=openai`, `fonte_chave=assistente`, `origem=assistente`). Nulo = anterior à medição. Leitura admin: `/app/admin/assistente/conversas` |
| `assistente_pedidos` | 0 (2026-11-08) | `AssistentePedido` | Corpus de pedidos do assistente: o texto digitado já MASCARADO (`MascararDocumento`: CPF/CNPJ, inclusive alfanumérico, viram `[CPF]`/`[CNPJ]`), `intencao` derivada das ferramentas do turno (`ClassificarTurno`), `lacunas` jsonb (`sem_ferramenta`, `encaminhou_tela:*`, `turno_incompleto`, `falha`, `erro_ferramenta` desde 26/11/2026), `converteu`/`desistiu` (⚠️ `converteu` só conta ferramenta que entregou sem `erro`; a desistência de quem foi embora não é coluna: o painel deriva `parou_sem_resultado` do último pedido da conversa), `duracao_ms`. ⚠️ `custo_centavos` nunca foi preenchido (centavos não cabem num turno de ~R$ 0,003): o custo do turno mora em `assistente_mensagens.custo_reais`. Só `created_at`. Retenção de 180 dias (`assistente.pedidos_retencao_dias`) imposta por `analista:podar-eventos`. Painel: `/app/admin/assistente/pedidos`. Nasce na mesma migration de `eventos_uso` |

## WhatsApp (Evolution)

📘 [`whatsapp.md`](whatsapp.md)

| Tabela | Linhas | Model | Nota |
|---|---:|---|---|
| `whatsapp_conversas` | 4 | `WhatsappConversa` | Uma linha por número, `UNIQUE(instance, remote_jid)`. ⚠️ `telefone_e164` é NULLABLE — o chat `@lid` (rollout WhatsApp 2025) não traz o número, mas ele costuma ser RECUPERÁVEL pelo gêmeo da agenda (`resolverTelefoneDeLid`, casado por arquivo da foto/nome, match único) ou anotado à mão. `apelido`/`notas` são escritos pelo agente (`apelido` vence `nome_perfil` em `rotulo()`, a fonte única do nome na tela). `cliente_id`/`participante_id` são vínculo best-effort por telefone quando ele existe (`TelefoneBr::canonico`, cruza TODOS os tenants — é inbox interno da OficialData, não de um cliente). `lead_user_id` (FK `users`, nullable, `ON DELETE SET NULL`, indexada, 2026-09-22) é o LEAD do marketing — eixo diferente de `cliente_id`/`participante_id` —, resolvido por `ResolvedorContato::porTelefone()` com match único obrigatório; ver `whatsapp.md#abordagem-a-partir-do-marketing` |
| `whatsapp_mensagens` | 111 | `WhatsappMensagem` | `remote_message_id` dedup por conversa (`UNIQUE(whatsapp_conversa_id, remote_message_id)`). `from_me=true` sem `enviada_por` = mandado pelo celular — o webhook carimba nele o dono do aparelho (`WHATSAPP_DONO_TELEFONE_EMAIL`) e atribui a conversa quando ela ainda não tem responsável |
| `whatsapp_agentes` | 0 | `WhatsappAgente` | Override de acesso ao inbox, não a lista completa — padrão (`is_admin`\|\|`perfil=marketing`) já libera sem linha aqui; ver `User::podeAcessarWhatsapp()` |
| `whatsapp_respostas_rapidas` | 5 | `WhatsappRespostaRapida` | `user_id` null = global (seed inicial), preenchido = pessoal do agente |

## Outros

| Tabela | Linhas | Model | Doc |
|---|---:|---|---|
| `bens_encontrados` | 30 | `BemEncontrado` | Índice `bens_encontrados_documento_idx` em `alvo_documento` (R3, 2026-10-07), migration existente editada e índice idempotente aplicado em produção. Acervo compartilhado do R3 projeta só campos de imóveis oficiais, sem IDs de conta/cliente/lote. [`../produtos/busca-de-bens/`](../produtos/busca-de-bens/estado-atual.md) |
| `investigacoes` | 2 | `Investigacao` | Canvas de investigação. `alvo_cliente_id` liga a raiz explicitamente guardada ao `Cliente` (`nullOnDelete`); relacionados são `participantes` dela. `alvo_tipo` = `documento` \| `cpf_mascarado`; no provisório, `alvo_documento` guarda `***123456**`, `alvo_nome`/`alvo_nome_canonico` preservam o casamento e `alvo_confirmado_em` registra só a hipótese do usuário — 🔴 a máscara nunca entra em `participantes`. ⚠️ `grafo` (jsonb) guarda **layout, notas/imagens, vínculos manuais, lápides locais de elementos removidos e ids de expansões mascaradas escolhidas**; nunca congela empresas ou vínculos de fonte, que são rederivados do snapshot vigente. `finalidade_lgpd` é declarada uma vez e herdada por cada PF guardada. [`../produtos/investigacao/`](../produtos/investigacao/README.md) |
| `identidades_declaradas` | 1 | `IdentidadeDeclarada` | "Este sócio que a Receita publica mascarado é este CPF" — declaração **do usuário**, chave `(user_id, máscara, nome canônico)`. ⚠️ Escopo de **CONTA, não de quadro**: sobrevive a excluir a investigação (`investigacao_id` é `nullOnDelete`, só trilha) e vale em qualquer canvas. `decisao` = `confirmada` \| `recusada` (recusa evita a mesma pergunta a cada abertura). Só é aplicada se a máscara publicada continuar batendo com o CPF declarado. [`../produtos/investigacao/`](../produtos/investigacao/README.md) |
| `landing_leads` | 0 | `LandingLead` | [`../comercial/landing/`](../comercial/landing/README.md) |
| `signup_funil_diario` | 0 | `SignupFunilDia` | Funil do cadastro: contagem AGREGADA por dia × etapa × persona. Sem IP, sessão ou user agent — de propósito. [`../comercial/landing/cadastro-em-etapas.md`](../comercial/landing/cadastro-em-etapas.md) |
| `cadastro_opcoes` | 0 | `CadastroOpcao` | Vocabulário do formulário de `/cadastro` editável pelo admin. Vazia = vale `config/cadastro.php`. Mesmo doc acima |
| `novidades` | 0 | `Novidade` | Changelog do produto escrito no console admin. `publicado_em` nulo = rascunho. [`topbar.md`](topbar.md) |
| `novidade_leituras` | 0 | *(sem model — pivô)* | "Esta PESSOA já viu esta novidade". Tabela própria, e não uma data em `users`, porque o badge conta ITENS não lidos. Mesmo doc acima |

## Banco `rfb` — fora do `fiscaldock`, de propósito

📘 [`dump-rfb.md`](../provedores/receita-federal/dump-rfb.md)

> ⚠️ **Estas tabelas NÃO estão no banco do app** e não aparecem na varredura de `pg_tables` abaixo.
> Vivem no banco `rfb` (conexão Laravel `rfb`): o núcleo societário ocupa ~2,8 GB e a projeção de
> contatos também é totalmente reconstruível da origem pública. No banco do app, ambas entrariam
> no `pg_dump` diário sem nenhum motivo.

| Tabela | Linhas | Model | Nota |
|---|---:|---|---|
| `socios` | 28 M | *(view)* | Aponta para o snapshot publicado. É o que a busca lê |
| `socios_c<id>` | 28 M | *(sem model)* | Snapshot de uma competência, `unlogged`. O nome vem do id da carga, nunca da competência — refazer um mês não pode esbarrar no snapshot no ar |
| `rfb_carga` | 1/mês | *(sem model)* | Ledger da carga: competência, arquivos, bytes, linhas, entradas, saídas, erro |
| `rfb_socio_evento` | — | *(sem model)* | Entradas e saídas do diff entre competências. **É a única fonte de data de saída** — a RFB não publica esse campo |
| `rfb_qualificacao` | ~60 | *(sem model)* | Domínio da origem: `49` → *Sócio-Administrador* |
| `estabelecimentos_contatos` | variável | `ContatoEstabelecimento` | View publicada: CNPJ → e-mail e até dois telefones oficiais |
| `estabelecimentos_contatos_c<id>` | variável | *(sem model)* | Projeção compacta mensal de `Estabelecimentos*.zip`, `unlogged`; só linhas com contato |
| `cnpj_indexavel` | 100 mil | `CnpjIndexavel` *(leitor)* | View publicada: a lista curada de CNPJs que `/sitemap-empresas.xml` oferece ao buscador — matriz ativa, porte "demais", natureza que não é pessoa física, as N maiores por capital (`rfb.cnpj_indexavel.limite`, padrão 100 mil). `posicao` é a ordem estável (desempate por CNPJ). Carga `rfb:cnpj-indexavel-sync`. [`../produtos/consulta-publica/`](../produtos/consulta-publica/README.md) |
| `lista_ofac`, `lista_onu`, `lista_icij`, `lista_mte_escravo`, `lista_pep`, `lista_ue`, `lista_uk` | 40 mil, 4 mil, 1,6 M, 505 (07/12/2026); 134 mil, 27 mil, 15 mil (28/12/2026, banco de teste) | *(view)* | Listas públicas publicadas (OFAC, ONU, ICIJ, lista suja do MTE, PEP, União Europeia, Reino Unido): `origem_id`, `nome`, `documento`, `tokens text[]` (GIN), `dados jsonb` no envelope da revenda (na PEP, `documento` guarda só os 6 dígitos visíveis do CPF). Carga `listas:sync`; provider `listas_publicas`. [`camada-consultas/listas-publicas.md`](camada-consultas/listas-publicas.md) |
| `lista_<lista>_c<id>` | idem | *(sem model)* | Tabela de uma carga; a view troca para ela no fim e as anteriores são apagadas |
| `lista_publica_carga` | por tentativa | *(sem model)* | Ledger das listas públicas, ITBI e leilões. Para `leiloes_mega`, `leiloes_zuk`, `leiloes_biasi`, `leiloes_frazao`, `leiloes_globo`, `leiloes_grupolance`, `leiloes_web`, `leiloes_judiciais` e `leiloes_dlance`, versão UTC de 20 caracteres, linhas publicadas e erro da tentativa |
| `lista_leiloes_mega`, `lista_leiloes_zuk`, `lista_leiloes_biasi`, `lista_leiloes_frazao`, `lista_leiloes_globo`, `lista_leiloes_grupolance`, `lista_leiloes_web`, `lista_leiloes_judiciais`, `lista_leiloes_dlance` | variável | *(view)* | [Leilões da capital](../produtos/leiloes.md). Cada view aponta para `lista_leiloes_<fonte>_c<id>` com código, hash do endereço e SQL municipal, posição, última data e dados do imóvel. A publicação acrescenta `atualizado_em` e descarta a tabela anterior na mesma transação |
| `cnpj_indexavel_c<id>` · `_emp_c<id>` · `_mat_c<id>` | 100 mil · transitórias | *(sem model)* | Snapshot final e as duas projeções de trabalho (empresas elegíveis de `Empresas*.zip`, matrizes ativas de `Estabelecimentos*.zip`), `unlogged`. As transitórias somam ~1 GB e são apagadas no fim da carga — sobrando alguma, a carga seguinte descarta |

Migrations em `database/migrations-rfb/`, path próprio:

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 \
  php artisan migrate --database=rfb --path=database/migrations-rfb
```

## Regra de manutenção

Tabela nova entra **aqui e no doc do domínio**, no mesmo commit que altera a migration do domínio. Reproduzir a
varredura que gerou este arquivo:

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tinker --execute="
  foreach (DB::select(\"select tablename from pg_tables where schemaname='public' order by tablename\") as \$t)
    printf('%-46s %7d'.PHP_EOL, \$t->tablename, DB::table(\$t->tablename)->count());"
```

Comparar a saída com este arquivo. Tabela que aparecer no banco e não aqui é ponto cego novo.

## Colaboração da equipe

📘 [Tarefas e conversas](../produtos/colaboracao.md)

| Tabela | Model / uso |
|---|---|
| `colaboracao_assuntos` | `ColaboracaoAssunto`: conta, tipo conversa/tarefa, origem opcional, criador, responsável, prazo, prioridade e estado. Chat: `chat_chave` nullable com UNIQUE por conta e `chat_destinatario_id` FK para usuário; Geral ou individual restrito a criador/destinatário. Não nasce ao consultar. |
| `colaboracao_registros` | `ColaboracaoRegistro`: comentários e histórico com ator, menções, paths de anexos e alterações antes/depois. Registros `produtividade` usam o JSON `dados` existente para etapas, estimativa e cronômetro por tarefa (09/10/2026); sem novas colunas. |
| `colaboracao_avisos` | Avisos internos individuais por registro e destinatário; leitura pessoal e acesso condicionado à conta/módulo. |

A migration inicial `0001_01_01_000000_create_users_table.php` cria as três tabelas e os campos de chat.

- 26/11/2026 — `sollos_faturamento_diario` guarda o total faturado pela Sollos por dia UTC. Para implantação antes do código: `CREATE TABLE IF NOT EXISTS sollos_faturamento_diario (dia_utc date PRIMARY KEY, total_reais numeric(12,2) NOT NULL);`
