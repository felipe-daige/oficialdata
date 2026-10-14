---
status: concluido
atualizado: 2026-10-14
owner: OficialData
tags: [verticais, advocacia, certidoes]
---

> **Organização judicial (07/10/2026):** retomar pela [memória por tribunal](../../provedores/tribunais/estados.md). Este documento mantém o contexto do produto; disponibilidade e entrega exigem código/config e ledger atuais.

# Certidões — como funciona

> ✅ **Entrega de 2026-08-21 revisada** (faixas pós-vencimento + escada no perfil). A revisão
> confirmou o miolo — sentido das faixas, faixa no hash, piso da janela, `''` vs `NULL` — e achou
> quatro coisas, todas corrigidas neste mesmo commit: a janela do detector fiscal encolhera de 30
> para 15 dias sem estar escrito em lugar nenhum; licença sanitária cancelada virava registro com
> alerta de renovação; o "teto" do config não era imposto; e o resolvedor de faixas estava
> duplicado nos dois detectores. Tudo abaixo já reflete o estado corrigido.

Do pedido ao PDF no Meus Arquivos, incluindo as duas trilhas assíncronas (tribunal que não emite na
hora). Arquitetura geral do vertical: [`README.md`](README.md).

## Registro canônico

`certidoes` guarda **a certidão emitida mais recente** por `(user_id, alvo_documento, tipo)`
(UNIQUE). O histórico completo continua em `consulta_resultados` — esta tabela é o "o que o usuário
tem em mãos hoje".

Colunas relevantes: `cliente_id`/`participante_id`, `alvo_tipo`, `orgao`, `status`,
`certidao_codigo`, `emitida_em`, `valida_ate` + `validade_origem`, `arquivo_path`,
`consulta_lote_id`.

Populada por `CertidaoRegistro`, chamado dentro de `ProcessarConsultaJob::consultarFonte` para
**qualquer** lote — de plano ou avulso — que rode uma `FonteCertidaoInfoSimples`. O registro é
try/catch: falhar ali nunca derruba a consulta.

**Status não-emitida (`INDETERMINADO`, `NAO_ENCONTRADA`, `INDISPONIVEL`) não sobrescreve o registro
anterior.** O usuário continua com a última certidão de fato emitida; uma consulta que falhou não
apaga um documento válido.

`orgao` tem fonte única: `ResultadoDetalhePresenter::ORGAO` (nome público, sem artigo).

## Validade

`validade_origem` diz de onde saiu o `valida_ate`:

- **`resposta`** — a origem informou `data_validade`. Parse por **`App\Support\DataBr`**, nunca
  `Carbon::parse` direto: data brasileira `d/m/Y` é lida como `m/d/Y` pelo Carbon e vira validade
  falsa (já produziu "Risco crítico" fantasma em produção).
- **`regra_orgao`** — emissão + `config/certidoes.php` `validade_default_dias` (federal e CNDT 180,
  FGTS 30).

Órgão sem prazo levantado fica **sem `valida_ate`** de propósito: nenhum alerta é melhor que alerta
com prazo inventado. O parse da resposta sempre vence a regra.

`emitida_em` sai de `emissao_data`; sem isso, a data da consulta.

## Quem entra no registro (gate)

`ProcessarConsultaJob` grava em `certidoes` quando a fonte responde
**`documentoComVigencia() === true`** — método em `FonteInfoSimplesBase`, `true` em
`FonteCertidaoInfoSimples`, `false` em `FonteListaInfoSimples`, `true` em `SivisaSpFonte`.

Até 2026-08-21 o gate era `instanceof FonteCertidaoInfoSimples`, e errava dos dois lados:

- **incluía as 33 fontes de LISTA** (protesto, sanção, pesquisa processual), que herdam daquela
  classe só para reusar o shape textual do badge. Em produção `tjsp_primeiro_grau` estava em
  `certidoes` com status "Positiva"; só não gerou alerta porque `valida_ate` ficou nulo;
- **excluía a licença sanitária** (`sivisa_sp`), que é `FonteDadosInfoSimples` mas traz
  `data_vencimento` da origem. Auditadas as 93 fontes do registry, é a ÚNICA das 24 que não
  registravam a ter prazo real — AVCB (`pm_sp_licenca_bombeiros`), AFE da ANVISA
  (`anvisa_empresa`) e CCIR (`sncr_ccir`) devolvem `situacao`, não data.

Fonte que guarda a vigência fora das chaves canônicas traduz em **`blocoCertidao()`** (a SIVISA põe
a data em `dados.vencimento`), em vez de emitir um `status` de fachada no bloco — `status` no topo
faz o presenter pintar badge de veredito, e fonte de DADO não emite veredito.

🔴 **`blocoCertidao()` também é onde a fonte recusa o documento que NÃO está vigente.** O
`CertidaoRegistro` só conhece o vocabulário dele (`INDISPONIVEL`, `NAO_ENCONTRADA`,
`INDETERMINADO`, `EM ANDAMENTO`) e o detector de vencimento só exclui `'Positiva'` — nenhum dos
dois sabe ler a `situacao` do SIVISA. Sem trava na fonte, uma licença **CANCELADA** entrava em
`certidoes` e o alerta pedia "Renove antes do vencimento" para um documento que não existe mais.
`SivisaSpFonte::SITUACOES_VIGENTES` é **whitelist**, e curta de propósito: o contrato da InfoSimples
documenta **um** valor observado (`"DEFERIDO"`) e o enum completo da origem nunca foi enumerado.
Chutar os outros seria inventar contrato — valor novo entra aqui quando um smoke o provar, com a
evidência no `smokes.md`.

## Alertas de vencimento

Detector dentro de `AlertaCentralService::recalcular` (scheduler `alertas:recalcular`, 06:00). Lê a
tabela `certidoes` — judiciais, municipais e licenças com prazo. Os quatro tipos fiscais do
`CERTIDOES_MAP` ficam **de fora**: o detector que roda sobre `participante_scores` já os cobre, e
dois alertas para o mesmo vencimento seria spam.

**Faixas antes E depois do vencimento**, e as duas são escolha do usuário em
`/app/perfil/configuracoes` (ver a seção seguinte). Default: `15/7/1` antes, `+1/+7/+15` depois.
O hash do alerta **inclui a faixa**, e é isso que faz o mecanismo funcionar: cruzou de faixa →
alerta novo (e-mail novo) e o anterior auto-resolve. Renovou a certidão → sai da janela →
auto-resolve. Severidade: a faixa mais larga é média, o resto — incluindo todas as de depois —
é alta. Tipo reusa `certidao_vencendo`.

Antes de 2026-08-21 a faixa pós-vencimento era a string fixa `vencida`: a certidão vencia, saía UM
aviso e o assunto morria, porque o hash não mudava mais e `notificado_em` seguia preenchido. Quem
não re-emitiu no dia nunca mais era cobrado — e certidão vencida só atrapalha depois, quando alguém
pede o documento.

**O detector fiscal (3c, sobre `participante_scores`) usa as MESMAS faixas.** Ele não tinha faixa
nenhuma até 2026-08-21 — era 1 alerta por CNPJ, atualizado no lugar, que rendia um e-mail e nunca
mais. Duas peças são compartilhadas pelos dois detectores, e por isso não podem ser duplicadas:
`AlertaCentralService::faixaDe()` decide *qual faixa é esta* e `::faixasDoUsuario()` resolve *qual
é a escada desta pessoa*. Enquanto a segunda esteve copiada nos dois, o par divergia no primeiro
ajuste em um deles.

🔴 **A janela do 3c encolheu de 30 para 15 dias, e isso é decisão, não descuido.** Até
2026-08-21 ele olhava `CERTIDAO_VENCENDO_DIAS = 30` fixos; hoje olha a faixa mais larga do usuário
(default `15`). O intervalo **16–30 dias**, que antes rendia um alerta de severidade média, deixou
de alertar para quem não escolher a escada `30,15,7,1` no perfil. A escada passou a ser o **único
botão** dessa decisão — manter um piso escondido de 30 faria a tela mentir sobre o que ela
controla, e 30 dias de antecedência numa certidão que vale 180 é ruído. `CERTIDAO_VENCENDO_DIAS`
sobrevive só como fallback para usuário apagado no meio do recalcular. Teste de fronteira:
`CertidaoVencendoAlertaTest` → *a janela do detector fiscal é a escada do usuário*.

**Renovação automática cala o aviso (2026-10-14).** Certidão com renovação automática ATIVA sai
dos detectores 3c e 3d (`AlertaCentralService::renovacoesAtivas`): quem pediu para renovar não
recebe "vence em". Pausou ou desligou, o aviso volta. O resultado da renovação chega como
`certidao_renovada` no resumo das 18h. Ver
[`../../produtos/consulta-cnpj/monitoramento-continuo/renovacao-certidoes.md`](../../produtos/consulta-cnpj/monitoramento-continuo/renovacao-certidoes.md).

⚠️ **`monitoramento_certidao_vencendo` é um terceiro caminho e NÃO recebe as faixas.** Ele vive em
`AlertaCentralNotifier::certidaoVencendo`, disparado por `AvaliarMudancaSituacao`, e é
*event-driven*: só roda quando a consulta de monitoramento roda, então faixa ali não avançaria
sozinha com o calendário. A janela dele (`JANELA_VALIDADE_DIAS = 30`) é compartilhada com o painel
`/app/monitoramento`, e por isso não segue a preferência: o que "precisa de você" não pode encolher
porque a pessoa pediu menos e-mail. O vencimento das mesmas certidões fiscais já é coberto
diariamente, com faixas, pelo detector 3c. A frase do e-mail dele **não cita mais "dentro de 30
dias"**: a janela continua fixa, mas anunciá-la contradizia quem tinha escolhido outra escada.

## A escada é do usuário

`users.alertas_certidao_antecedencia` e `users.alertas_certidao_pos_vencimento`, geridas em
`/app/perfil/configuracoes` (aba Notificações, card "Vencimento de certidão").

**As colunas guardam as FAIXAS em CSV, não o nome do preset.** O select oferece 4 escadas fechadas
(`config/certidoes.php` → `alerta_escadas_antes` / `alerta_escadas_pos`, fonte única do select E da
validação do PATCH); trocá-lo um dia por chips de faixa avulsa é mudança de view + relaxar a
validação, sem migration nem traduzir enum em produção.

| Valor | Significado |
|---|---|
| `NULL` | nunca mexeu na tela → usa o default do produto (`certidoes.alerta_faixas*`). Por isso a coluna **não tem default gravado**: com um, ajustar o config não moveria mais ninguém |
| `'15,7,1'` | escolha explícita |
| `''` (só em `pos_vencimento`) | "não me lembre depois que vencer" — resposta legítima, diferente de `NULL` |

Escada fora do catálogo (aposentada, lixo na coluna) degrada para o default, **nunca para
silêncio**: lista vazia em `antecedencia` apagaria o aviso sem o usuário ter pedido.

⚠️ O middleware `ConvertEmptyStringsToNull` do Laravel transforma a escada vazia em `null` antes da
validação — daí `['present','nullable','string',Rule::in(...)]` no `atualizarNotificacaoConfiguracao`,
com o `''` reconstruído depois e recusado nos enums que não o oferecem.

**Teto:** nenhuma escada PÓS pode pedir lembrete além de `certidoes.alerta_vencida_ate_dias` (30).
Sem piso, uma certidão de alvo abandonado geraria "venceu há N dias" para sempre no recalcular
diário. O teto é imposto em **`DashboardController::escadasCertidao()`**, que filtra o catálogo
antes de ele virar select E antes de virar `Rule::in` — escada acima do teto não é oferecida nem
aceita. Até a revisão de 2026-08-21 o config só *afirmava* o teto: o detector capava em silêncio
(`min(max($faixasPos), $teto)`), então um rótulo "Até 60 dias depois" entregaria 30. O mesmo helper
devolve as chaves como **string**, porque `'1' => …` no config PHP vira `int 1` e a comparação
estrita passava a depender de cast espalhado pelo blade e pelo controller. O lado **antes** não tem
teto de propósito — é janela de aviso, não alcance de lembrete, e olhar mais longe não custa nada.

**Re-emitir em 1 clique:** o alerta carrega `detalhes.reemitir_url`, que pré-marca a fonte e
resolve o alvo dentro do próprio usuário (participante ou cliente). A URL é montada com
`route('app.consulta.nova', ['fonte' => ..., 'documento' => ...])` em
`AlertaCentralService.php:1357`, ou seja **`/app/consultas?fonte={tipo}&documento={cnpj}`** — o
`/app/consulta/fontes` que este doc citava nunca foi uma rota registrada (conferido 2026-08-15).

## PDF no Meus Arquivos

Resolvido por construção: `ProcessarConsultaJob` arquiva o `comprovante` de **toda** fonte via
`ComprovanteArquivador` (download imediato para `comprovantes/{user_id}/...`). `certidoes.arquivo_path`
aponta esse mesmo arquivo. Fonte nova herda sem escrever nada.

Comprovante é URL assinada temporária e **expira** — por isso o download é imediato, não sob demanda.
Nem sempre é PDF: há origem que devolve `.html`.

## Tribunais que não emitem na hora

Duas trilhas, um destino. Ambas terminam em `CertidaoPedidoService::finalizar()`, que arquiva o PDF
em Meus Arquivos → grava em `certidoes` → atualiza o card do lote → alimenta `participante_scores`
(reusando `RiskScoreService::GRAVIDADE_CERTIDAO`) → notifica.

`certidao_pedidos` é a máquina de estados comum: `solicitada → processando → disponivel → baixada`,
com `falhou` no timeout. A coluna `entrega` (`protocolo|email`) escolhe a trilha; `correlacao`
(jsonb) guarda as chaves de casamento, que **divergem por tribunal** — TJRJ `numero_requerimento`,
TJMS `numero_pedido` + `data_pedido` + documento, TRF3 `numero_certidao` + documento.

### Trilha protocolo (polling)

Contrato `FonteDuasEtapas`. A etapa 1 devolve um protocolo; o sistema re-consulta a etapa 2 (`obter`)
até emitir.

`ProcessarConsultaJob` detecta a interface na etapa 1, cria o `CertidaoPedido` (bloco fica
"Em andamento", **sem** gravar em `certidoes` ainda) e agenda `VerificarCertidaoPedidoJob` com
delayed dispatch. `CertidaoPedidoService::verificar` polla com backoff e limite de tentativas; ao
emitir, arquiva o PDF e fecha o ciclo. O sweep `certidoes:verificar-pedidos` é a rede de segurança
para pedidos cuja verificação venceu.

Referência: `TjmsPedidoFonte` (etapa 1 `tjms/pedido-cert`, etapa 2 `tjms/obter-certidao`).

**`comarca`, `modelo` e `finalidade` exigem a grafia EXATA da origem** — grafia errada falha em
silêncio, não dá erro claro. Não montar catálogo interno sem validar contra o site/painel. Os mapas
vivem em `config/advocacia.php` (ex.: `advocacia.tjms.comarca_por_municipio`).

### "Verificar agora" (conferência forçada) — DESENHADA, NÃO CONSTRUÍDA

Decisão de 2026-08-02: **não implementar ainda.** O desenho fica aqui fechado para quem pegar não
redescobrir a armadilha; a construção espera evidência.

**Por que esperar:** a fonte que ela serviria (`certidao_tjsc`) está gated, e a pergunta que decide
se o botão tem propósito — *quanto o tribunal realmente demora* — se responde de graça observando
um pedido real. Se o TJSC emite em 6h de rotina, a primeira conferência agendada já pega e ninguém
clicaria. Construir antes disso é chutar, e mexer em cobrança é a superfície mais cara de errar.
Mesma doutrina que a expansão de tribunais adotou depois do TJRJ: puxar por demanda, não por
antecipação.

**🔴 A armadilha, que é o motivo deste bloco existir.** Toda conferência efetiva faz
`increment('tentativas')`, e `reagendarOuFalhar()` mata o pedido em
`tentativas >= maxVerificacoes()` (6 no TJSC). Se o botão usar esse contador, **o usuário que
clicar 6 vezes destrói a própria certidão**: o pedido falha, dispara estorno, e o tribunal ia
emitir normalmente dentro do prazo. Conferência forçada precisa de **contador próprio**, jamais o
do tribunal. Enquanto o botão não existir não há bug — só o sweep incrementa.

**Fato que o preço precisa respeitar: forçar NÃO acelera o tribunal.** O prazo é da origem (TJSC
declara até 5 dias úteis). Uma forçada no primeiro dia devolve "ainda não emitiu" com altíssima
probabilidade — o usuário pagaria por "não". Diferente da expansão de páginas, onde a chamada extra
entrega 25 processos novos; aqui ela não entrega nada, salvo coincidência.

**Onde ela tem valor real:** na cauda. Do 4º dia em diante o intervalo é de 48h, então uma certidão
emitida logo após uma conferência fica **dois dias parada** esperando a próxima janela. Aí a espera
é NOSSA, não do tribunal — e é isso que se pode vender com honestidade.

**Desenho aprovado (preço definido pelo dono em 2026-08-02):**

| item | decisão |
|---|---|
| preço | **R$ 1,00** — o preço de fonte do catálogo (custo ~R$ 0,24 ⇒ 4,2×, mesma estrutura das single-call). R$ 2,00 foi descartado: era o preço da certidão INTEIRA por uma pergunta |
| contador | **próprio**, separado de `tentativas` (ver armadilha acima) |
| rate limit | 1 forçada a cada 6h — corta o espiral do usuário ansioso pagando R$ 5,00 em 5 dias e não recebendo nada a mais |
| janela morta | botão **desabilitado nas primeiras ~24h**, onde "não emitiu" é o previsível. Remove o pior caso sem precisar de cobrança condicional |
| tela | dizer explicitamente que forçar não acelera o tribunal |

Alternativa considerada e preterida: **cobrar só se entregar** (grátis quando devolve "ainda não").
Alinha incentivo de forma perfeita, mas exige cobrança condicional e uma exceção para explicar;
com a janela morta + rate limit, o preço fixo fica defensável e mais simples.

### Trilha e-mail

Contrato `FonteEntregaEmail`, para origem que **não** deixa re-consultar e manda o PDF por e-mail
(TRF unificada/CJF, ~6h).

```
1. A fonte detecta o aceite assíncrono → status "Em andamento"
   → CertidaoPedido(entrega=email, correlacao={protocolo, documento, tribunal})
2. O tribunal manda o PDF para a caixa de sistema
3. Scheduler certidoes:ler-inbox (5 min) → ImapInboxReader lê os não-lidos
4. CertidaoEmailIngestor:
     remetente fora da allowlist            → quarentena
     não casou com pedido aberto            → quarentena
     casou (protocolo forte > documento)    → finalizarPorEmail()
5. finalizar() comum → Meus Arquivos + certidoes + card + score + notificação
```

- **`ImapInboxReader`** usa `webklex/php-imap` (sockets puros, não a extensão `ext-imap`). Creds em
  `CERTIDOES_IMAP_*`; sem creds, `disponivel()` é falso e tudo vira no-op. Marca `Seen` só depois de
  processar, para ser idempotente. Tem fallback de remetente por Return-Path e `message_id`
  sintético `sha1(raw)` — há emissor de tribunal que manda e-mail sem `Message-ID` nem `From`.
- 🔴 **A correlação mais forte é o endereço de DESTINO** (`certidoes-<hash>@`, um por pedido, sobre o
  catch-all — `EmailPedidoCertidao`, gravado em `correlacao.email_envio` na etapa 1 e nunca
  recalculado). Ela não depende de o tribunal ecoar protocolo nem documento. Sub-endereço que não é
  de pedido aberto nenhum é **IGNORADO** — é assim que a cópia de cortesia de uma certidão que saiu
  SÍNCRONA deixa de virar fila.
- 🔴 **Duas correlações do CJF morriam DENTRO do leitor** (achado em 2026-09-09, com 19 PDFs parados
  na fila — todos duplicata de documento já entregue). O ingestor estava certo e coberto por teste;
  quem entregava o DTO errado era o adaptador IMAP:
  1. `(array) $mensagem->getTo()` **não devolve endereço nenhum.** `Webklex\PHPIMAP\Attribute` guarda
     a lista numa propriedade PROTEGIDA, então o cast entrega `["\0*\0name" => "to", …]` e o laço lia
     `->mail` de uma string. `To: certidoes-8cf50faf@` chegava íntegro da caixa e virava `''` —
     o endereço por pedido de 2026-09-03 nunca rodou. Use `->all()`/`->toArray()`.
  2. **O CJF manda o corpo como PARTE `text/html`**, e o e-mail chega com `getTextBody()` e
     `getHTMLBody()` vazios. É dentro dessa parte que estão `CPF/CNPJ consultado:` e
     `Número da solicitação:` — as duas chaves que o casamento por texto procura. Sem a queda para a
     parte, `textoBusca()` ficava só com o assunto genérico, a fila enchia de linhas idênticas e o
     `resumo` da tela de quarentena aparecia em branco. A parte vem CRUA (boundary + cabeçalhos
     próprios + quoted-printable): decapitar o envelope antes, senão o token hex de infra entra no
     texto reduzido a dígitos e um CPF pode casar por acidente.
  Teste: `tests/Feature/Advocacia/InboxCorrelacaoCjfTest.php` (monta a mensagem no formato do
  webklex 6 — `Attribute` + parte crua —, o formato em que o bug existia).
- **`CertidaoEmailIngestor`** valida o remetente contra `consultas.inbox.remetentes_permitidos`,
  casa com pedido aberto `entrega=email`, extrai o PDF e chama
  `CertidaoPedidoService::finalizarPorEmail($pedido, $bloco, $pdfBytes)` — variante que recebe
  **bytes**, não URL, e grava via `ComprovanteArquivador::arquivarBytes()`. Idempotente por
  `message_id`.
#### A distribuição é AUTOMÁTICA — a quarentena é o resto

A cascata do `CertidaoEmailIngestor`, na ordem. Cada degrau existe porque o anterior não cobre o caso:

| # | Critério | Resolve |
|---|---|---|
| 1 | **sub-endereço do catch-all** (`certidoes-<hash>@`) casa `correlacao.email_envio` | pedido exato, sem depender do que o tribunal escreve |
| 1b | sub-endereço **sem pedido aberto** | `ignorado` — é a cópia de cortesia de uma certidão que saiu SÍNCRONA |
| 2 | **`codigo_validacao` do PDF** já está em `consulta_resultados` | `arquivado` como `MOTIVO_DUPLICATA`, fora da fila |
| 3 | **protocolo** no texto | pedido exato |
| 4 | **documento** (CPF/CNPJ) no texto — que vem na parte `text/html` | pedido exato |
| 5 | empate cível × criminal → **classe lida no PDF** (`CertidaoPdf::classe()`) | desempata `certidao_trf` de `certidao_trf_criminal` |
| — | sobrou empate real, ou nada casou | quarentena (humano) |

O leitor do PDF é `App\Services\Consultas\Inbox\CertidaoPdf` — **PHP puro**, sem dependência nova
(`vendor/` vem da imagem: pacote novo em código de ingestão derruba a produção antes do rebuild).
Extrai código de validação, titular e classe; devolve vazio/`null` em lixo, e `null` **nunca vira
palpite**. Validado contra os 19 PDFs reais da fila: 19/19 código e titular, 17/19 classe.

- **Ambíguo ou nada casou → `certidao_emails_quarentena`**, nunca chuta. Revisão em
  `AdminCertidaoQuarentenaController` (aba no nav admin): listar, casar, descartar. A fila mostra
  **titular e código lidos do PDF** — sem isso ela é ilegível, porque remetente e assunto do CJF são
  idênticos em toda linha e o operador tinha de baixar cada anexo para saber de quem era.
- 🔴 **Casar exige o MESMO ÓRGÃO** (`CertidaoPedido::compativeisCom($item->tipoProvavel())`), tela e
  POST. Até 2026-09-09 o select oferecia TODO pedido aberto: dava para fechar uma certidão florestal
  do IEF-MG com um PDF da Justiça Federal — o cliente receberia o documento de outra pessoa e o
  pedido real morreria dado como entregue.
- ⚠️ **Fila cheia é sintoma, não trabalho.** As 19 linhas de 2026-09-09 eram todas cópia de certidão
  já entregue; a causa era o leitor IMAP, não falta de gente clicando. Antes de tratar item a item,
  desconfie da correlação. `certidoes:limpar-quarentena` reavalia o que já está gravado (ensaio por
  padrão, grava com `--force`, **nunca deleta** — marca `resolvido_em` + motivo, a trilha fica). Não
  está no scheduler de propósito: faxineiro automático esconderia o sintoma.
- **Timeout:** pedido `entrega=email` que não chega dentro de `prazoEmailDias` falha e estorna, pelo
  sweep `certidoes:verificar-pedidos`.
- **`CertidaoProntaNotification`** ENTREGA o documento: cartão com o resultado + leitura, ficha
  (documento, órgão, código, solicitada/emitida em), **PDF anexo** e link para o resultado e o Meus
  Arquivos. O anexo é cópia de conveniência (só PDF, teto de 8 MB — matrícula de imóvel do RI passa
  disso e sai só com o link); a via oficial é sempre a do Meus Arquivos, porque o link do tribunal
  expira. O `toMail` roda no worker: depois de editar, `docker restart oficialdata-worker-1`.
- 🔴 **Lote com 2+ pedidos NÃO dispara `CertidaoProntaNotification` por pedido (2026-09-22).**
  `concluir()` chama `notificarLoteSeCompleto()`, não `notificarPronta()` direto: com 1 pedido no
  lote (caso comum) o e-mail sai na hora, igual sempre; com 2+ (ex.: as 4 certidões do TJMS pro
  mesmo CNPJ) ele SEGURA até o último pedido do lote chegar a estado terminal (`BAIXADA`/`FALHOU`)
  e manda **UM** `CertidaoLoteProntoNotification` listando todas — lock por lote
  (`Cache::lock('certidao-lote-notificar:{loteId}')`) porque pedidos irmãos costumam terminar a
  segundos um do outro, em workers diferentes. Antes disso o lote 713 mandou 4 e-mails em 3s. Pedido
  que FALHOU não bloqueia o fechamento (não está em `ABERTOS`) nem entra na lista — some do e-mail,
  igual sempre fez sozinho.

### A distinção que já causou bug

**Status da CHAMADA ≠ status da CERTIDÃO.** `sucesso` significa que o request foi aceito; só
"Em andamento" versus emitida diz o que aconteceu com o documento.

O fluxo assíncrono do CJF devolve `conseguiu_emitir_certidao_negativa: true` querendo dizer **pedido
aceito**, sem nenhum dado de certidão no corpo. Tratar esse flag como prova de emissão gravava uma
"Negativa" falsa — e, pior, o motor não criava o pedido da trilha e-mail (que gateia por
"Em andamento"), então o PDF chegava e caía em quarentena sem dono.

Regra: **`emitiu()` exige dado real de certidão** (`CAMPOS_EMISSAO`), flag nunca é prova. O
resultado assíncrono chega **só por e-mail**; o payload traz apenas aceite e protocolo.

Mesma família de erro: `conseguiu_emitir_certidao_negativa: false` **não** é "Positiva" — ler a
`mensagem`; na dúvida, `INDETERMINADO`.
