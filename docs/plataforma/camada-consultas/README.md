---
status: em-andamento
atualizado: 2026-12-24
owner: Felipe / Claude
tags: [consultas, motor, fonte, provider, estorno, breaker]
---

## Filas do parceiro

- [x] 23/12/2026 | [Documentos e relatórios](../api/relatorios.md#fila-e-requisições-por-conta) seguem a fila de origem. `ReprocessarPendenciasParceiroJob` agrupa o reteste por lote com a decisão de entrega, reagendamento ou estorno. A espera do [CIB](../../provedores/receita-federal/cib.md) amplia a janela do lote para o vigia.

## Controle por provedor

- [x] 24/12/2026 | Os testes de inscrição municipal ligam explicitamente a revenda simulada. A CND municipal direta declara município entre os dados cadastrais usados na consulta.

- [x] 19/12/2026 — Chaves individuais para os 113 provedores do `ProviderResolver`. A lista alfabética fica no fim do `.env.example`. Uma nova entrada no registro já recebe a chave no Laravel. Inclua também o exemplo correspondente.

Para suspender somente a InfoSimples no ambiente do OficialData, defina

```dotenv
CONSULTAS_PROVEDOR_INFOSIMPLES_ATIVO=false
```

A regra é `CONSULTAS_PROVEDOR_<NOME>_ATIVO`, com o nome de execução em maiúsculas. Ausência ou `true` mantém os controles existentes, inclusive token, habilitação da integração, cobertura, autorização e pausa por fonte. Use `false` para bloquear. A alteração requer recarregar a configuração em cache e reiniciar os workers pelo fluxo de deploy. Para retomar, volte a `true` e repita o procedimento. A configuração é por ambiente e não depende de consulta de saldo.

O catálogo preserva caminhos próprios mapeados. A matriz verifica o provedor efetivo por alvo antes de cotar. O job reavalia a pausa e usa o fluxo de devolução do adiantamento. `ProviderObservado::consultar` recusa a chamada antes de registrar custo ou voto de saúde. A InfoSimples também verifica a pausa na classe concreta porque existem comandos que a recebem diretamente. A regra geral cobre chamadas pelo resolver. Integrações externas ao motor e chamadas a classes concretas fora dele precisam de verificação própria. Uma chamada já enviada não pode ser cancelada pela chave.

Teste de referência em `tests/Feature/Consultas/PausaProvedorTest.php`. Os perfis `phpunit.xml` e `phpunit-api.xml` isolam a pausa operacional da InfoSimples para permitir a simulação das fontes. A integração real continua desabilitada no ambiente de teste.

## Cota diária de consultas — 08/12/2026

A escada ganha cota de consultas POR DIA (10/25/75/175), excedente de R$ 0,50 na tela, revenda pelo
preço do Gratuito e atos de cartório sem taxa no Escritório (3) e no Comercial (8). No ar desde
08/12/2026; a flag que a escondia saiu do código no mesmo dia. Investigação 5, 15 e 50 têm cota de
localizações por dia e preço avulso de plano no excedente. Contrato e grade: [cota-diaria.md](cota-diaria.md).

Log: 08/12/2026: implementado atrás da flag, com vigia `planos:vigiar-cota-diaria`; fase 2 tirou a
flag e os textos mensais e pôs o Investigação na cota diária.

- [x] 16/12/2026. Prévia avulsa na tela dos investigativos consome uma localização e cobra só o emolumento. Fora da cota de localização, vale o preço do Gratuito desde 17/12/2026. O estorno repõe a unidade quando usada. [Contrato](cota-diaria.md#investigação-08122026-fase-2).

## Dompdf que falha deixa o worker sem `pcre.jit` — 30/11/2026

`Dompdf::render()` desliga o `pcre.jit` e só o religa se terminar sem exceção. No worker da fila
o estado ficava até o restart, e a leitura do PDF da CND estadual (`TextoPdf::identityH`) falhava com
"JIT stack limit exhausted": a emissão caía em `retry` e o valor era devolvido. Medido na suíte (guia
malformada da PBH seguida da CND estadual de GO, BA, MS e MT). Correção: `App\Support\Pdf\ConfiguracaoDompdf::restaurar()`
nos quatro `catch` de PDF dos providers e do arquivador, e no início de cada job (`Queue::before`).
Regressão: `PbhCndOnlineProviderTest` ("falha ao gerar o PDF da guia").

## Explicação do preço no orçamento da API — 20/10/2026

- [x] A decisão de preço acompanha o cálculo e a aplicação efetiva da cota, sem alterar tarifas.
  `FranquiaCota::situacao()` publica a fotografia sem reserva; contrato, slugs e testes na
  [memória da API](../api/README.md#justificativa-do-orçamento-e-situação-da-cota--20102026).
  Regra vigente desde16/10: a cota vale também na API; cartório coberto conserva emolumento,
  substituindo as afirmações anteriores de API/cartório fora da franquia na fotografia de09/10.

Log20/10/2026 — Metadados do orçamento vinculados às decisões reais de preço/cota, com OpenAPI
e testes sem rede paga; nenhuma mudança na cobrança ou na autorização de atos.

## Entrega por API sem mensagens ao cliente — 20/10/2026

- [x] `CertidaoPedidoService::notificarLoteSeCompleto()` e `ReprocessarPendenciasCommand::notificar()` excluem lotes `origem=api` antes de criar notificações de e-mail/WhatsApp. O fechamento síncrono já tinha essa exclusão. Arquivamento, resultado e chamada ao webhook permanecem no fluxo de conclusão.

Log 20/10/2026 — Regra do canal aplicada às entregas diferidas individuais, agrupadas e recuperadas por reteste; [contrato e regressões](../api/README.md#comprovantes-sem-envio-por-e-mail-ou-whatsapp--20102026).

## Atualização vigente — 09/10/2026

- [x] Escada ordinária09/10: lista fixa em`config/planos.php`, uma unidade por fonte×alvo incluindo certidões; cartórios fora. `ExecutarLoteAvulsoService` trava conta na mesma transação de alocação/débito/reserva para impedir corrida de última unidade; modelos antigos preservam eixos separados. API fora da franquia. Topo/trial manual extraordinárias custo + R$ 0,10 com gross-up15%. Regras completas em`docs/comercial/precos-planos/README.md`.


> **Fontes próprias e revenda:** contratos específicos agora ficam nos [diretórios das origens](../../provedores/origens.md); cada órgão reúne seus serviços, catálogo e smokes. Este documento mantém regras compartilhadas do projeto.

# Camada de consultas — o motor

## CND Estadual em várias UFs — 18/10/2026

- [x] Ficha CND reaproveita cadastro PJ já entregue à mesma conta antes do lote, uma vez por alvo, com data e sem contá-lo como nova resposta. Nenhuma gravação ou chamada externa no reaproveitamento. Seleção explícita de cadastro continua em um único job por alvo no grupo das demais fontes; falha cadastral não impede apresentar as CNDs. [Regra vigente](../../produtos/consulta-cnpj/README.md#cadastro-salvo-sem-repetir-a-receita--18102026).
- [x] Revisão do lote991: rede e ficha consolidada reúnem os lotes estaduais sem duplicar cadastro. Seleção com `cnd_estadual` dispensa cadastro implícito em atributos/allowlist/etapas; cadastro explícito continua válido. Respostas parciais autorizadas pelo lote/resultado individual. Painel auxiliar removido por solicitação; [validação e limites](../../produtos/consulta-cnpj/README.md#cards-por-uf-e-propostas-de-selecionados--18102026).
- [x] `CndEstadualMultiUf` agrupa a seleção explícita por UF, mantém outras fontes no escopo original e usa matriz/resolver/preço/franquia/executor existentes. Pool único de cota, total confirmado e saldo/cap agregados; lock de conta e transação da fila database impedem criação/cobrança parcial. Um lote por UF evita sobrescrita do resultado; grupo em `resultado_resumo.cnd_multiuf` sobrevive ao fechamento. Reenvio do mesmo `tab_id` recupera o grupo.
- [x] Kit original preservado no recorte das demais fontes; cap previamente verificado pelo agrupador não é reaplicado em cada lote. Nenhum flag interno é aceito no payload externo. Banco/fila de produção conferidos: `database`, conexão padrão `pgsql`, `after_commit=false`; teste com falha na segunda UF comprovou rollback dos jobs ainda invisíveis ao worker.
- [x]14 testes novos/60 asserções e30 regressões relacionadas aprovados, banco exclusivo; nenhuma chamada fiscal externa. Fluxo de monitoramento e API mantêm contratos anteriores. [Produto, UI e limites](../../produtos/consulta-cnpj/fluxo-por-alvo.md#implementação-aprovada).

Log: 18/10/2026 — Execução multi-UF avulsa integrada, resultados relacionados e fechamento preservado; testes reais de transação/fila em ambiente isolado.

## Entrega diferida e janela de expediente — 18/10/2026

- [x] `EsperaDocumentoPresenter` apresenta pedidos e blocos em emissão independentemente do encerramento da etapa inicial do lote. Deduplica chave comercial/direta por alvo e retira a espera após entrega ou falha terminal. [Tela, regras e evidências](../../produtos/consulta-cnpj/README.md#caso-989-e-regra-vigente-de-prazo).
- [x] `CertidaoPedidoService::verificar()` revalida o expediente antes da chamada paga em horas úteis: job atrasado fora da janela é reagendado sem gastar tentativa. `FonteConferenciaEmSegundos` conserva leitura contínua fora do expediente; persistência de PDF já obtido também continua livre. Delay, sweep e claim duráveis preservados.
- [x] Prazo útil do pedido não é timeout de e-mail nem próxima conferência. A tela não transforma esses mecanismos em promessa de emissão. As 4h são úteis no inteiro teor aplicável, não limite universal.
- [ ] Homologar calendários por serventia. Janela global vigente de 9h às 16h, seg–sex, e feriados cadastrados são referência configurada; não comprovam expediente e feriados locais.

Log: 18/10/2026 — Espera compartilhada para emissão e proteção contra execução fora do expediente, com testes isolados; contrato específico e pesquisa de prazo no [ONR](../../provedores/onr/README.md#prazo-útil-espera-canônica-e-fila--18102026).

- [x] 17/10/2026 — Provider e-SAJ permite acervo explícito/relação sem fichas; a mescla TJSP
  preserva desfecho/paginação independentes. Enumeração gratuita tem checkpoints e comparação
  de duas passagens, sem solver/proxy tarifado. Estado, provas e limites ficam na
  [ficha TJSP](../../provedores/tjsp/README.md#implementação-da-descoberta--17102026);
  implementação não homologa cobertura nem ativa o motor de vigilância.

> **Hub do motor.** Tudo que uma consulta atravessa entre o clique e o resultado persistido vive
> aqui: seleção de fontes, provider, classificação de código, cobrança, estorno, retry, breaker e
> progresso. É **agnóstico de provedor** — contrato de fornecedor fica em
> [`../../provedores/`](../../provedores/README.md); regra de produto fica no hub do produto.
>
> Estado do código conferido em **2026-08-26**.

## Fluxo executável

- [x] 2026-11-02 — Retomada recompõe estorno/cota de `nao_aplicavel` persistido no escopo atual; fechamento consome cache sob trava do lote e recusa crédito tardio duplicado. Ensaio de interrupção real e dois fechamentos concorrentes, sem origem externa; [contrato e limites](auto-retry-e-dedup-intra-lote.md#retomada-e-estorno--02112026).

- [x] 2026-11-01 — Fluxo web por fontes repassa `total_confirmado` validado ao executor comum, assim como multi-UF; modal processual envia sua cotação. Divergência recusa antes do lote/débito. Pedido judicial guarda limites contratados no resumo preservado pelo fechamento.

- [x] 2026-11-01 — Pedido judicial identificado: ensaio em dois processos/duas conexões observou espera da trava no PostgreSQL e confirmou um lote/débito; término antes de commit reverte dados e permite retomada pelo mesmo UUID. Script isolado `tests/Frontend/fixtures/varredura-concorrencia.php`; fila/HTTP simulados.

- [x] 2026-11-01 — POST web por fontes aceita `pedido_busca` UUID igual ao `tab_id`: trava usuário antes de executar, grava hash/resposta no resumo do lote e recupera o pedido em reenvios; conteúdo diferente recebe 409. `FecharLoteService` preserva os metadados. Escopo inicial: modal processual; API mantém seu contrato próprio.

- [x] 2026-11-01 — Contratação de páginas relê e trava o resultado antes de orçamento/débito; protege repetição em andamento e estado desatualizado. Contrato e teste em [paginação sob demanda](paginacao-sob-demanda.md#proteção-da-contratação--01112026).

- [x] 2026-10-15 — Entrega de duas etapas sincroniza o bloco direto ainda em emissão somente quando corresponde ao mesmo `numero_pedido`, preservando comprovantes anteriores. Evita pendência residual após entrega pela chave comercial. Regressão própria/revenda/protocolo distinto em `RiDigitalVmMotorTest`; resultado #1915/lote #971 reconciliado sem reemissão ou cobrança.

- [x] 2026-10-07 — Progresso usa `consultas.tempos_fontes.{chave}.{provider}.aviso` quando medido; fallback em `consultas.fontes_lentas` para os demais. SIGEF próprio tem condições/amostras datadas, sem confundir timeout com duração ou herdar revenda.

### Fontes que exigem o primeiro depósito — Cenprot Nacional e RI Digital (2026-09-28)

- [x] 16/10/2026 — Dispensa assistida em `advocacia.fontes_dispensa_deposito_por_conta` por **ID da conta × chave comercial**, após a regra do acordo (negativa expressa do Cenprot preservada). `ExigeDeposito` resolve o dono e membros herdam o escopo. Dispensa não muda saldo, preço, plano, finalidade ou gates operacionais. Conta 88/Nelson autorizada somente para Pesquisa Prévia e Visualização, auditoria 109. Configuração restrita ativada nos seis containers e workers recarregados graciosamente. 21 testes do gate e 3 de acesso API aprovados, incluindo isolamento/revogação/herança. [Prova operacional](../../provedores/onr/smokes.md#2026-10-16--nelson-dispensa-do-primeiro-depósito-e-aviso).

- [x] 16/12/2026: dispensa da conta 194 (trial do Escritório com saldo zero) para as 8 fontes de bens da vitrine que exigem depósito; nenhuma gasta cota, ele paga cada uma pelo Pix. Saíram as contas 123 (já depositou) e 88 (saldo zero já libera, sem uso desde 16/10).
Log 16/10/2026 — Dispensa do histórico de depósito por conta/fonte para liberação assistida, sem criar compra, saldo ou contrato comercial fictício.

- [x] `protestos`, `pesquisa_previa_bens`, `registradores_matricula` e `registradores_certidao` só abrem com **compra confirmada** do dono da conta (`credit_transactions.type = purchase`), **assinatura paga vigente** ou **acordo personalizado vigente** — no Cenprot, o `cenprot_liberado` do acordo decide nos dois sentidos. Trial, `trial_bonus` e `manual_add` não liberam; membros herdam o depósito do dono.
- Lista em `config('advocacia.fontes_exigem_deposito')`, regra única em `App\Support\Consultas\ExigeDeposito`, lida pela vitrine (motivo + fora da seleção), por `precificar()` (recusa inclusive no canal API), pelo `aplicavelPara()` das 4 fontes (o job não executa) e pelo `RetryConsultaService` (não oferece reconsulta cobrada). Substituiu o bloqueio só-no-trial de 2026-09-09, que deixava o Gratuito sem depósito comprar.
- 🔴 `tests/Pest.php` zera a lista em toda a suíte (usuário de factory nunca depositou). Quem testa o gate liga a lista no corpo; `ExigeDepositoTest` confere também que a chave mora no nível raiz do config.
- Testes: `ExigeDepositoTest`, `RetryAlaCarteTest`, `AcordoComercialTest`.


```text
ConsultaController
  → FonteRegistry            seleciona fontes prontas() e aplicavelPara()
  → Bus::batch(ProcessarConsultaJob por alvo)      fila database, container worker
  → Fonte                    monta params, declara provider()
  → ProviderResolver         nome → instância, SEMPRE envolvida em ProviderObservado
      └ ProviderObservado    detecção de saúde da origem (breaker) para TODA feature
  → Provider                 executa e classifica → RespostaProvider
  → ClassificadorCodigo      código → status (config('consultas.codigos'))
  → Fonte                    normaliza → ResultadoFonte
  → persistência + comprovante + progresso SSE
  → FecharLoteService        conclui o lote e calcula o estorno preciso por fonte
```

**`ProviderResolver` é o ponto de convergência.** Toda instância sai envolvida em
`ProviderObservado`, então feature nova que consulte origem externa herda **detecção, bloqueio de
venda e trilha sem escrever nada**. Provider novo = 1 linha no `match`.

## Peças

| Responsabilidade | Código |
|---|---|
| contrato do provider · da fonte | `app/Services/Consultas/Contracts/{ConsultaProvider,Fonte}.php` |
| resolução nome→provider (+ observação) | `app/Services/Consultas/ProviderResolver.php` |
| providers | `Providers/{InfoSimplesProvider,DirectDataProvider,MinhaReceitaProvider,SkynetProvider}.php` |
| classificação de código | `app/Services/Consultas/ClassificadorCodigo.php` (lê `config('consultas.codigos')`) |
| registro e gates de fonte | `app/Services/Consultas/FonteRegistry.php` |
| execução assíncrona | `app/Jobs/ProcessarConsultaJob.php` |
| fechamento e estorno | `FecharLoteService.php` · `FecharRetryService.php` |
| retry pago por fonte | `RetryConsultaService.php` |
| saúde da origem (breaker, pendura) | `app/Services/Consultas/Saude/` |
| evidência arquivada | `ComprovanteArquivador.php` |
| expansão de páginas (paga) | `ExpansaoPaginasService.php` |

**338 fontes registradas no runtime em15/10/2026**, incluindo217 com executor próprio/61 providers;
[matriz atual por fonte e caminhos condicionais](../../provedores/origens.md#auditoria-de-sessões-e-intervenção--15102026).
Registro/configuração não comprovam saúde externa ou homologação.

## Classificação de código (fonte única: `config/consultas.php` → `codigos`)

| Status | Códigos | Efeito |
|---|---|---|
| `sucesso` | `200` | único sucesso. **`201` NÃO é sucesso** — cai em `fatal` (teste `ClassificadorCodigoTest`) |
| `nao_encontrado` | `612` | nada consta legítimo, com comprovante. 🔴 **Exceção (2026-09-14):** `612` cujo `errors[]` case com `consultas.falha_tecnica_612` é falha técnica da origem e vira `retry` — ver `ClassificadorCodigo::classificarResposta()` e [`../../provedores/infosimples/README.md`](../../provedores/infosimples/README.md) §2.4 |
| `indeterminado` | `611` | a origem não conseguiu emitir. **Nunca é irregularidade**; preserva a mensagem, não estorna |
| `erro_participante` | `608, 619, 620` | problema do dado do alvo. **Billable** — não vota no breaker, não auto-retesta |
| `retry` | `600, 605, 609, 610, 613, 614, 615, 618` | transitório |
| `fatal` | `601, 602, 603, 604, 606, 607, 617, 621, 622` | não adianta repetir |

`616` não existe no catálogo do provedor. Código desconhecido cai em `fatal` por default.

## Mapa de leitura

### Neste diretório

| Assunto | Doc |
|---|---|
| **Saúde da origem** — breaker, pendura, entrega diferida, retenção de dinheiro | [`saude-fontes.md`](saude-fontes.md) |
| **Monitor de todas as fontes próprias** — tela única, prova de vida grátis, teste de porta, falha tira da venda (20/10) | [`monitor-fontes-proprias.md`](monitor-fontes-proprias.md) · [handoff](handoff-2026-10-20-monitor-fontes.md) |
| **A pausa entre consultas** — throttle global × `pausa_ms`, o precipício do lock e o e-SAJ sem teto | [`pausa-entre-consultas.md`](pausa-entre-consultas.md) |
| **Diagnóstico por (código, FONTE)** — mesma taxonomia, mensagem por origem | [`diagnostico-por-fonte.md`](diagnostico-por-fonte.md) |
| **Tempo por fonte** — duração de cada chamada, entrega de duas etapas, tela admin e trilha | [`tempo-por-fonte.md`](tempo-por-fonte.md) |
| Auto-retry grátis in-job + dedup de chamadas intra-lote | [`auto-retry-e-dedup-intra-lote.md`](auto-retry-e-dedup-intra-lote.md) |
| Reuso da certidão vigente do acervo (entrega sem reemitir; cobra) | [`reuso-certidao-vigente.md`](reuso-certidao-vigente.md) |
| Re-falha faturada pelo provedor **não** estorna | [`estorno-retry-fonte-faturada.md`](estorno-retry-fonte-faturada.md) |
| Reconsulta manual e "Consultar novamente" — preço por fonte | [`reconsulta-manual-por-fonte.md`](reconsulta-manual-por-fonte.md) |
| Retentar pendentes (Clearance + Consulta CNPJ) | [`retry-pendentes.md`](retry-pendentes.md) |
| Paginação sob demanda — relação processual completa, chamada paga | [`paginacao-sob-demanda.md`](paginacao-sob-demanda.md) |
| **Aplicabilidade por alvo** — a matriz fonte × alvo, lote parcial, preço por célula | [`aplicabilidade-por-alvo.md`](aplicabilidade-por-alvo.md) |
| Criar alvo avulso (CPF/CNPJ fora do sistema) | [`criar-alvo-avulso.md`](criar-alvo-avulso.md) |
| Fontes PF, credencial GOV.BR e safeguard LGPD | [`fontes-pf-govbr-lgpd.md`](fontes-pf-govbr-lgpd.md) |
| Ficha do alvo no painel de consulta | [`ficha-alvo-painel.md`](ficha-alvo-painel.md) |
| Enriquecimento da ficha por fonte paga | [`enriquecimento-ficha-cadastral.md`](enriquecimento-ficha-cadastral.md) |
| Regime tributário estimado (RFB não publica) | [`regime-estimado.md`](regime-estimado.md) |
| CRT × regime tributário no cadastro | [`crt-e-regime-tributario.md`](crt-e-regime-tributario.md) |
| **Certidão do STJ direto no formulário do tribunal** — HTTP puro, sem captcha, R$ 0; caminho direto da `certidao_stj` | [`stj-certidao-direta.md`](stj-certidao-direta.md) |
| **CEAT Digital direto no app de certidões do PJe** — NO AR desde 2026-09-28 em 11 TRTs (IPv4): HTTP + captcha de imagem (R$ 0,015 contra R$ 0,24); só o acervo eletrônico | [`ceat-trt-direta.md`](ceat-trt-direta.md) |
| **Certidão do MPT direto nos sites das PRTs** — NO AR desde 2026-09-28: HTTP + reCAPTCHA v2 pago (~R$ 0,01–0,02 contra R$ 0,22), 19/20 tokens aceitos, PF e PJ | [`mpt-certidao-direta.md`](mpt-certidao-direta.md) |
| **CND municipal direto na prefeitura** — WebCidadão, captcha pelo CapSolver, município fora do provedor | [`webcidadao.md`](webcidadao.md) |
| **CND estadual direto na SEFAZ-MG** — CDT por mTLS com o certificado A1, sem provedor e sem RPA; a consulta é um `GET` que já devolve o PDF. **NO AR desde 2026-08-28** | [`sefaz-mg-cdt.md`](sefaz-mg-cdt.md) |
| **Fontes de sanção por caminho próprio** — CEIS/CNEP/CEPIM/leniência/CEAF (API CGU) + TCU; qual provider está ativo, tiers de dificuldade das 21 restantes, comprovante oficial impresso do Portal da Transparência | [`fontes-sancao-caminho-proprio.md`](fontes-sancao-caminho-proprio.md) |
| **Listas públicas em base própria** — OFAC, ONU, ICIJ e lista suja do MTE carregadas no `rfb` (`listas:sync`), provider `listas_publicas`, R$ 0, troca por `.env` | [`listas-publicas.md`](listas-publicas.md) |
| Comprovante oficial da CGU no desfecho **negativo** — **congelado** (decisão: negativo fica no sintético) | [`comprovante-oficial-cgu-negativo.md`](comprovante-oficial-cgu-negativo.md) |

### Fora daqui

| Assunto | Onde |
|---|---|
| Contrato, catálogo e smokes de um provedor | [`../../provedores/`](../../provedores/README.md) |
| Consulta CNPJ / Compliance (produto) | [`../../produtos/consulta-cnpj/`](../../produtos/consulta-cnpj/README.md) |
| Clearance NF-e/CT-e (produto) | [`../../produtos/clearance/`](../../produtos/clearance/README.md) |
| Vitrine à la carte, kits, gates por fonte | [`../../verticais/advocacia/`](../../verticais/advocacia/README.md) |
| Entradas obrigatórias por fonte | [`../../verticais/advocacia/fontes.md`](../../verticais/advocacia/fontes.md) |
| Certidões: registro, validade, 2 etapas | [`../../verticais/advocacia/certidoes.md`](../../verticais/advocacia/certidoes.md) |
| O que ainda não existe | [`../../backlog.md`](../../backlog.md) |

## Regras transversais

1. **Nenhuma chamada paga para descobrir contrato.** Doc pública → painel logado → smoke autorizado.
2. **Toda fonte nova nasce em manutenção** — não pode ser selecionada nem cobrada. `pronta()` é a
   única chave; `em_manutencao` é literalmente `! pronta()`.
3. **Pré-condição é validada antes do provider.** Falta de campo obrigatório vira INDISPONÍVEL sem
   chamada, não erro depois de cobrar.
4. **Persistência, cobrança, estorno e comprovante são testados juntos.** Separar deixa passar o
   caso que cobra e não entrega.
5. **Origem fora do ar é gate por env, não código** (`CONSULTAS_FONTES_PAUSADAS`). Reabre sem deploy.
6. **Classificação de certidão tem dono único: `App\Support\CertidaoBadge`.** "Negativa" e "Positiva
   com efeitos de negativa" são REGULARES; só "Positiva" pura é irregular. Nenhuma view monta badge
   por conta própria — já houve regressão exatamente aí.
7. **Comprovante é baixado na hora** (`ComprovanteArquivador`, disk `local`), porque a URL da origem
   expira em ~7 dias. **Falha no download nunca quebra nem estorna a consulta** — é best-effort.
8. **Dado sensível exige finalidade declarada e base legal** (mín. 10 caracteres, `422` sem) + trilha.
9. Descoberta sobre um endpoint tem que existir **também** no docblock e no teste da fonte, não só
   na doc.
10. 🔴 **Fonte nova exige `queue:restart`, e a falta dele cobra sem entregar.** O worker é processo
    longo: ele monta o `FonteRegistry` (`AppServiceProvider`) ao subir e o segura na memória. Uma
    fonte registrada depois disso **não existe** para quem consome a fila — `fontesDe()` devolve
    vazio, o job não roda fonte nenhuma, o batch fecha em 0 segundo e o lote fica cobrado com o
    resultado `pendente`. `app/` ser bind-mount não ajuda: o código novo está no disco e o processo
    é que é velho. Foi o lote **#423** (2026-08-27).
11. **Evidência interna de consulta cobrada.** Desde 2026-10-08, os relatórios e dossiês
    apresentam exclusivamente documentos da origem; comprovantes sintéticos não são anexados
    nem oferecidos por link nos PDFs. A coleta/arquivo internos continuam disponíveis ao motor.
    **Regra de geração interna:** Origem que não emite documento (chat do bot, tela de portal)
    ganha comprovante NOSSO via `FonteSemComprovanteDaOrigem` — evidência de que a consulta
    aconteceu, com data, alvo, resultado e o aviso de que **não é certidão do órgão**. O corpo tem
    duas formas: `colunasComprovante()` para origem que devolve N linhas iguais (CETESB, SIAM), e
    `FonteComprovanteFicha` para o resultado que é ficha ou dossiê — achatar dossiê em tabela põe
    "cor" com o mesmo peso de "alienação fiduciária", e é a restrição que decide a penhora.
    Auditoria de 2026-08-27 (4.000 resultados): só `cnd_municipal` e as 5 do bot entregavam sem
    papel; as 5 foram corrigidas, a CND municipal segue pendente.

    A geração passa por [Comprovante de Consulta](../pdf.md#comprovante-de-consulta). Para certidão com
    PDF original, o arquivo da API e dos anexos permanece em `comprovante_arquivo`. Quando a composição é possível,
    o download da consulta usa `comprovante_consulta_arquivo` com a abertura e o anexo. A decisão de entregar
    o documento pelo canal da API vem antes da composição.
12. **Endereços e imagens.** A evidência comercial, inclusive a investigativa de CPF e a consulta veicular,
    apresenta os endereços por escrito, sem marca do fornecedor, fotos de imóveis ou capturas.
    As fontes oficiais elegíveis continuam usando `CapturarTelaOrigemJob` e `FonteComprovanteLocalizavel`.
    O relatório de lote mantém sua própria apresentação das imagens e pode completar as antigas conforme
    a cobertura registrada em `comprovante_enderecos_ilustrados`, o orçamento e a precisão disponíveis.
13. **Lote que não entrega NADA devolve tudo, seja qual for o motivo** (`FecharLoteService`). O
    estorno preciso por fonte só cobre a fonte que rodou e falhou — ele soma o que os JOBS gravaram
    no cache, e job que morre antes da primeira fonte não grava nada. A rede de segurança pergunta
    só `consultado_em IS NULL em todos os resultados?` e, se sim, credita o que sobrou do cobrado.
    Não é substituto do estorno por fonte: é o piso que impede o dinheiro de sumir em silêncio.
14. 🔴 **Quem regrava o `resultado_dados` inteiro trava a linha antes de ler** (`lockForUpdate`
    dentro de `DB::transaction`). Várias fatias da busca nacional e jobs à parte (imagem da tela
    no comprovante) gravam na MESMA linha ao mesmo tempo; ler, mexer na cópia e regravar sem trava
    apaga o que o outro gravou no meio. Foi o TJRO PJe 2º do lote #1161
    (22/11/2026): o tribunal respondeu e o cliente viu "falhou". `PersistenciaCnpj` e
    `CapturarTelaOrigemJob` já travam; atualizar uma chave só pode usar `jsonb_set` atômico
    (`gravarRedeExecucao`). Teste: `Tests\Support\EscritorConcorrente`.

## Pendências

- [x] 22/12/2026 | Comprovante por fonte com lista em partes, anexo autorizado e tratamento de fontes comerciais.
- Concluir a migração de comportamento antigo para este hub sem perder histórico.
- Nunca versionar exemplo com CPF/CNPJ, credencial ou dado processual real sem sanitizar.

## Log

- [x] 21/12/2026 — A pergunta de protestos oferece apenas a nacional com datas, sem seleção automática. O kit Complemento São Paulo mantém TJSP e-SAJ dos dois graus, PGE e CADIN. A [consulta paulista](../../provedores/cenprot/README.md) só aparece em resultados antigos.

- [x] 20/12/2026 — [Protestos nacionais sem datas](../../provedores/sollos/README.md) retirados da venda. A reconsulta preserva a escolha das demais fontes e o titular continua com acesso ao resultado e ao comprovante original.

- 2026-11-02 — Corrigidas perda de estorno na retomada e duplicação por job tardio; execução e fechamento testados em processos/PG separados, com fontes sintéticas e sem alterar gates ou preços.
- 2026-11-02 — Correção carregada nos quatro workers por recarga graciosa, PIDs renovados e cache de configuração idêntico. 50 testes/266 asserções aprovados; 12 falhas antigas de preço na suíte ampliada reproduzidas com as classes anteriores, sem ajustar tarifas.

- 2026-10-08 — Relatórios e dossiês excluem comprovantes sintéticos e seus links (`AnexosPdf::daOrigem`); documentos oficiais por integração própria permanecem. Template de evidência sem seção de requisições técnicas; coleta interna preservada.

- 2026-10-07 — Aviso de duração por provider efetivo antes da chamada; SIGEF calibrado pelo ledger, fallback legado testado, sem nova consulta paga.

- 2026-09-28 — Cenprot Nacional e as 3 fontes do RI Digital passam a exigir o primeiro depósito (ou assinatura paga / acordo) — `ExigeDeposito`. Na virada, 30 das 62 contas donas ficaram bloqueadas.

- 2026-09-24 — CEAT positiva mostra QUAIS processos: o card de certidão nunca exibia `processos_cnpj`/`processos_por_vara` (em TRT nenhum), e o TRT15 nem manda a lista — só o PDF a tem. Contrato novo `FonteLeComprovante`: o job entrega o comprovante arquivado e `CeatTrtFonte::completarComComprovante()` lê os números CNJ (PHP puro, os workers não têm `pdftotext`). Lote 763. Testes: `CeatProcessosDoComprovanteTest`, `CeatProcessosNaTelaTest`, `JobLeComprovanteTest`.

- 2026-09-24 — `_fontes_erro` grava o status FINAL do resultado (`$resultado->status`), não o cru da origem: bloqueio reembolsável (FGTS sem empregador, dedup TJRJ/ONR) saía `erro_participante` e o `RetryConsultaService` oferecia e cobrava reconsulta (lote 751, R$ 0,50). Teste: `tests/Feature/Consultas/BloqueioReembolsavelFontesErroTest.php`. E `consultas:backfill-fonte` lê o veredito em `status` **ou** `status_consulta` — 33 fontes (JUCESP entre elas) só gravam o segundo, e o `--status=AUSENTE` descartava 200 com resultado (`BackfillFonteStatusConsultaTest`).

- 2026-09-24 — `ProcessarConsultaJob::valorEstornavel` volta pela chave vendida (`CaminhoDiretoResolver::CAMINHOS_DIRETOS`) quando a fonte rodou pelo caminho direto: o preço do lote avulso mora na chave vendida e o estorno saía R$ 0 (lotes 754/755, JUCESP). Teste: `tests/Feature/Consultas/EstornoCaminhoDiretoTest.php`.

- 2026-09-09 — Cenprot Nacional bloqueada durante trial ativo na vitrine, orçamento, execução e retry, considerando o dono da conta; testes sem chamadas externas confirmam preservação de Cenprot SP e usuários fora do trial.

- **2026-08-15** — Hub reescrito contra o código. Corrigido: a pendência "remover `201` da lista de
  sucesso" **já estava feita** (`config('consultas.codigos').sucesso = [200]`, com teste); a linha
  "n8n reservado a extrações EFD/XML" (o n8n **saiu inteiro em 2026-07-23**); e a seção "Convenção
  de documentação", que apontava para 3 diretórios que não existem mais — a convenção agora é única,
  em [`../../README.md`](../../README.md). O diretório passou de 22 para 14 arquivos e zero
  subdiretórios: 6 specs concluídas sem referência foram para `_arquivo/specs-concluidas/`, o
  handoff de 2026-06-06 para `_arquivo/handoffs-de-sessao/`, e o padrão de UI de histórico virou
  [`../design-system/previews-de-historico.md`](../design-system/previews-de-historico.md) — era
  regra de apresentação de 4 telas, não de motor.
- 2026-07-26 — Criado o hub único de consultas.

## Preço final e acordos por conta (2026-09-10)

`AcordoComercial` resolve o acordo vigente do dono; o catálogo memoiza por comprador apenas na instância.
`precoDe`, `grupos` e `precificar` respeitam regras por fonte antes do piso público. O piso de R$ 1 incide
no preço final das fontes pagas/sensíveis sem assinatura Corporativo ou exceção de acordo, após kits e descontos; fonte própria sem custo e não sensível
pode continuar gratuita. Acordo explícito pode cobrar custo, preço fixo ou zero, inclusive emolumentos.
Preço de custo desconhecido usa tabela. Cenprot Nacional e RI Digital exigem o primeiro depósito
(ver seção acima), salvo liberação expressa no acordo vigente. Dados e custos de fornecedor não são alterados pela regra comercial.

- [x] Vitrine, orçamento e API cobertos por testes de acordo misto e piso.
- 2026-09-10 — Piso público e exceções de acordo integrados à cobrança final e ao retry do catálogo.

- 2026-09-10 — Corrigida distinção: assinatura Corporativo vigente cobra custo do provedor atual, sem piso, inclusive API; trial mantém cobrança das fontes de investigação. `corporativoAssinado` não confunde benefício de trial com assinatura.

- 2026-10-03 — `FonteAcervoHistorico`: legado TJBA SAJ fica no resultado/comprovante, fora de monitoramento/vigilância e sem sobrescrever a capa atual ou gerar alertas em `PersistenciaProcessos`; contrato em `docs/provedores/tjba/sistemas.md`.

## Participação societária gratuita (2026-10-05)

- [x] Gratuidade na plataforma com a cota pré-depósito existente.

Desde 24/12/2026 a cota é de 15 consultas grátis por dia para quem não assina, com ou sem depósito, compartilhada com o cadastro: `trial.limite_gratuitas_dia`. Assinante, acordo, teste e administrador não têm limite. Numa seleção com fonte paga, a fonte paga segue a cobrança normal e cada alvo que leva uma fonte grátis conta 1 na cota. Regra inteira em [Cota diária](cota-diaria.md#grátis-com-limite-15-por-dia-para-quem-não-assina).

## Log de progresso

- 2026-12-06 — **Vermelhos do PR #204 consertados no código** (decisões do Felipe de 06/12): breaker exige preço de venda 0 para o insumo gratuito (e-SAJ volta a sair de venda), título da CND estadual sem o fornecedor, 36 fontes registradas ganham card e sigla (14 AppConsultaAi fora de venda com card genérico, 18 das telas próprias do RI, TJAL eproc, carteiras TJBA), `dados_receita.tambem_leem` com a CEAT do TRT2, rebaixar cliente leva `whatsapp_conversas`, chips de cobertura com até 20 caracteres e "Não é certidão" na frente, `CatalogoFontesAvulsas::grupos()` lê o plano uma vez por chamada em qualquer rota (`LeituraProcessos::durante`, 198 para 71 queries fora do `GET /app/consultas`).

- 2026-11-23 — **Fonte apagada não derruba mais todas** (`Fontes\FonteAusente::registrarRede()` no `AppServiceProvider::register()`, `FonteRegistry::ausentes()`): autoloader de último recurso, só no namespace das fontes, troca a classe que sumiu por uma `FonteAusente` que o registro descarta; a chave cai no caminho "sem fonte" (falha interna, valor devolvido). Motivo: 3 classes apagadas com workers de pé quebraram a montagem do registro e todas as consultas falharam por 18 min (lote 1167 de cliente, R$ 69,58). Teste `tests/Feature/Consultas/FonteAusenteNoRegistroTest.php` (vermelho com o erro exato de produção). Regra no `CLAUDE.md`: remover fonte = tirar do registro + `queue:restart` antes de apagar a classe.
- 2026-11-22 — **Escrita perdida no `resultado_dados` corrigida** (regra 14): `PersistenciaCnpj` (`gravar`, `marcarErroFonte`, `gravarContextoAlvo`, `gravarFontesExcluidas`, `incrementarTentativaFonte`) e `CapturarTelaOrigemJob` leem a linha com `FOR UPDATE` dentro de transação. Achado na campanha da busca nacional (1 de 10 buscas perdeu um tribunal). Testes: `EscritaConcorrenteResultadoTest` (5 escritores) e `ComprovanteComTelaDaOrigemTest`, vermelhos antes da trava. Outros escritores da linha seguem sem trava: `docs/backlog.md`.
- 2026-10-16 — `investigativa_cpf`: comprovante no relatório do lote, todos os endereços ilustrados e cobertura registrada para reaproveitamento; 53 testes/322 asserções, imagens sintéticas e nenhum acesso à origem na validação.

- [x] 2026-10-16 — Alertas Telegram retentáveis no job próprio do canal, sem repetir e-mail;3 tentativas/backoff60–300s nos avisos de saúde, logs saneados,93 testes/464 asserções. Workers carregaram código após job corrente, sem mensagem externa de teste; [prova e limites](saude-fontes.md#retentativa-de-canal-sem-repetir-e-mail--16102026).

- [x] 2026-10-16 — CGU não converte objeto JSON em ausência/fim de paginação; DataJud rejeita resposta parcial e total ambíguo.90 testes/333 asserções, falha e recuperação simuladas; credenciais aceitas em sondas gratuitas limitadas CEIS/DataJud, sem canário de chave novo; [limites](saude-fontes.md#contrato-desconhecido-não-prova-negativo--16102026).

- [x] 2026-10-16 — Canários HTTP de entrada:24 alvos/12 fontes no vigia compartilhado (SIAM/SPU/DataGEO/9 GeoSampa), sinais por camada, silêncio/lembrete/recuperação e espelho persistente; prova manual04:02 UTC e agendada10:10 UTC,69 testes/268 asserções. Não prova consulta integral nem muda gates; [matriz e limites](../../provedores/origens.md#auditoria-de-sessões-e-intervenção--15102026).

- [x] 2026-10-16 — Saúde: avisos preservados em falha de fila/destinatário, incidente sem expiração arbitrária e lembretes na janela existente; recuperação só limpa marcador após enfileirar. Sweep */15 reaproveitado, 79 testes/173 asserções, sem alteração de gate/preço; [contrato e limites](saude-fontes.md#avisos-persistentes-e-falha-de-fila--16102026).

- [x] 2026-10-16 — Batimento do scheduler a cada minuto, consumido pela telemetria do host existente: detecta silêncio em 5min mesmo com container rodando, relembra em 6h e avisa recuperação. Watchdog ampliado para worker-api e executores RPA ativos; falha/recuperação simuladas e tick real comprovados, sem reinício ou mensagem externa de teste. Limites na [saúde das fontes](saude-fontes.md#vigilância-do-scheduler-fora-do-laravel--16102026).

- 2026-10-14 — Lotes investigativos passam pela mesma transação e trava da conta da escada jurídica, abrangendo precificação e reserva para impedir consulta gratuita além da cota na concorrência. Três regressões verificam trava antes da cotação e rollback.

- 2026-10-07 — Lote841: lock compartilhado da sessão SIGEF no `ProcessarConsultaJob` adia alvos concorrentes antes do handle; prazo fixo e contador de execuções distinguem espera de reexecução, mantendo guardas de cartório. Captcha continua intermitente; diagnóstico sem novas chamadas pagas.

- 2026-10-07 — `rpa_sigef_detalhes` registrado com DTO validado e gate independente, mesma fila/Chrome de parcelas, PDF adotável e falhas fatais sem cobrança/fallback; homologação/ativação em [INCRA/SIGEF](../../provedores/incra/sigef.md).

- 2026-10-05 — Participação societária RFB gratuita na plataforma, com a cota compartilhada de `PricingCatalogService::gratuitoCapStatus` (5 alvos antes da primeira compra); bônus e saldo manual não liberam, depósito confirmado remove o bloqueio. API conserva o preço do canal.

- 2026-10-05 — Cota pré-depósito ampliada para 5; cards gratuitos mostram usados/limite e restantes da cota compartilhada, somente para contas sujeitas ao limite.

- 2026-10-05 — Contador da cota nos cards convertido em badge compacto “2 de 5 usadas”; azul com cota disponível, âmbar com “limite atingido”, restantes e regra compartilhada no tooltip.

- 2026-10-05 — Badge da cota movido para a mesma linha do preço “Incluso”, em Consultas e no drawer da investigação.

- 2026-10-05 — Eproc TRF6 2º grau usa transporte por Chrome honesto via ponte privada; parser/solver e classificação continuam no Laravel, ausência de batimento bloqueia venda; [contrato](../../provedores/trf6/eproc.md).

### Log de 09/10/2026
- 2026-10-09 — Escada ordinária09/10: lista fixa em`config/planos.

- [x] 2026-10-14 — Provider público SEEU registrado no resolver; persistência usa namespace próprio de sequência para evitar colisão entre eventos de mesma data/texto, preservando Projudi. Gates e contrato específico no [CNJ](../../provedores/cnj/README.md#seeu-público-próprio-por-cnj--14102026); testes pertinentes aprovados, sem mudança de cobrança.

- [x] 2026-10-15 — Auditoria de transporte/contrato: conexão sem resposta alimenta saúde; DataJud/PJe/SIAM não convertem resposta desconhecida/falha parcial em ausência. Vigia compartilhado, evidências e pendências na [matriz institucional](../../provedores/origens.md#auditoria-de-sessões-e-intervenção--15102026).

## Sessões e processos bloqueiam a venda — 19/10/2026

- [x] Vigia de sessões ligado ao breaker por chave comercial. Queda local bloqueia na primeira leitura; recuperação exige todas as dependências positivas e não reabre decisão manual/outra causa. Evidência de sessão não expira. [Mapa e limites](saude-fontes.md#sessões-e-processos-bloqueiam-a-venda--19102026).

Log: 19/10/2026 — TDD reproduziu duas falhas antes da correção; 90 testes/205 asserções aprovados (vigia+breaker), Pint aprovado. Sem consulta externa, solver, cobrança ou estorno.
