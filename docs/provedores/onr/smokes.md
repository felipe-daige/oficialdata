---
status: em-andamento
atualizado: 2026-12-23
owner: OficialData
tags: [provedor, evidencias, onr]
---

# ONR — provas e smokes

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

## 2026-10-08 — histórico de tempos de matrícula e inteiro teor, leitura local

Consulta somente de leitura à produção (`certidao_pedidos`, `cartorio_documentos_pedidos`,
`provedor_custos` e `credit_transactions`); nenhuma chamada externa ou novo gasto. Não constitui
nova homologação do cartório. Todos os horários abaixo são de Brasília (UTC−3).

Cinco visualizações de matrícula entregues, intervalo `solicitado_em → concluido_em`:

| Pedido / lote | Município / UF, cartório | Tempo até entrega |
|---|---|---|
| 10 / 355 | Dourados/MS, 1º RI | 6 min 18 s |
| 69 / 774 | Campo Grande/MS, 1º RI | 1 min 19 s |
| 71 / 789 | Fartura/SP, 1º RI | 1 min 50 s |
| 75 / 810 | Piraju/SP, 1º RI | 2 min 3 s |
| 86 / 901 | Paraguaçu Paulista/SP, 1º RI | 2 min 7 s |

Mediana 123 s, média 163,4 s, mínimo 79 s, máximo 378 s. Medem protocolo aceito até entrega pelo
sistema, incluindo conferência e arquivamento; não a disponibilização exata no portal nem a
chamada inicial. A referência antiga de 48 minutos para o lote 355 diverge dos timestamps atuais
`2026-08-22 01:19:39 → 01:25:57` UTC. Registro consolidado em
[Tempo por fonte](../../plataforma/camada-consultas/tempo-por-fonte.md).

Inteiro teor da matrícula 19097, Dourados/MS, dois pedidos da usuária 596 em 08/10:

- #85 / lote 888, 1º RI, protocolo `P26100250427D`: aceito às 11:35:58; metadados do PDF da
  certidão indicam criação às 11:37:19 (1 min 21 s), **não prova de disponibilização nesse instante**.
  Portal finalizado por volta de 13:15 (aproximadamente 1 h 39 min). Entrega pelo sistema às
  17:33:49 (5 h 57 min 51 s). A API devolvia o recibo em vez da certidão; download e entrega manual
  registrados no [ledger InfoSimples](../infosimples/smokes.md). Hora exata de disponibilização
  do documento desconhecida.
- #87 / lote 902, 2º RI, protocolo `P26100278497D`: aceito às 18:32:05. Às 19:27:05 tinham passado
  55 minutos; estado `solicitada`, zero tentativas, sem documento arquivado. Primeira conferência
  programada para 09/10 às 09:30; **não houve leitura do portal**, portanto não se afirma que
  ainda estava em emissão no cartório.

Nos dois lotes, débito do cliente R$ 72,56 e emolumento registrado no ledger R$ 57,57 por pedido;
chamada de pedido InfoSimples R$ 0,28 cada. Registro de pagamento não prova recebimento do documento.

## 2026-10-07 — saldos das duas contas e abandono MG #15

A pedido do usuário, leitura de saldo apenas, sem pesquisa, matrícula, certidão ou emolumento. Conta pessoal (`principal`, RPA pesquisa prévia): R$ 20,46. Conta PJ OficialData (`registradores/info-conta`, matrícula/certidão): R$ 76,92, code 200. InfoSimples: duas chamadas billable de R$ 0,20 cada (R$ 0,40 total); primeira code 606 por omissão de `email` na seleção manual de parâmetros, corrigida usando o trait canônico `CredencialRegistradores`. Não representa homologação R3. Evidência sem segredo: `assets-privados/r3-homologacao/saldos-contas.json`.

Pedido local MG #15 estava `enfileirado` com erro `SEM_SALDO`, sem protocolo, slug, cobrança, pagamento ou queda de saldo; não havia job de pesquisa na fila. Usuário autorizou abandonar. Transição sob lock para `falha`, erro `ABANDONADO_USUARIO` com erro anterior preservado; linha mantida para auditoria. Reserva caiu de R$ 44,90 para R$ 0,00. Disponível pessoal R$ 20,46; `comporta(7.62)` = true para SP. Nenhuma credencial ou conta foi trocada.

## 2026-10-08 — escolha do documento no atalho, sem consulta externa

Preview Chromium com dados sintéticos em desktop/celular (1440/390/320 px), claro/escuro: escolha explícita encaminha `registradores_matricula` ou `registradores_certidao`, preservando matrícula e associação. Cancelamento não avança. Custo de origem/solver: R$ 0; nenhum pedido, emissão ou protocolo. Esta validação de interface não constitui smoke/homologação do serviço externo.

## 2026-10-08 — 1º pedido real pela API pública (`/v1`), Pesquisa Prévia PJ

A pedido do usuário, antes de liberar a API a um parceiro. Conta 1 (API liberada), token 7 de 1 dia
só com `consultas:pesquisa-previa-bens`. Alvo PJ público (Petrobras, SP) — 1º CNPJ da série; os 11
anteriores eram CPF.

- `GET /v1/token` 200 em 0,3 s; `POST /v1/orcamento/...` 200 em 0,6 s, R$ 9,14 estimado (emolumento SP
  R$ 7,62 + canal API).
- `POST /v1/consultas/pesquisa-previa-bens` **202 em 0,6 s**, protocolo/lote 889 `origem = api`,
  débito de R$ 9,14 ligado ao lote. 1º lote `api` da produção.
- Pedido ONR #17 protocolado em 3,6 s (`PB261000034475`). **`pnb-pagar` levou 677 s** (origem lenta);
  o Laravel desistiu aos 180 s com `RPA_INALCANCAVEL` e o pedido ficou `criado`; a API passou a
  responder `em_emissao`. `pnb-resultado` seguia sem resposta 10 min depois. Reconciliação ficou
  presa atrás da trava da conta enquanto o pagamento rodava.
- Saldo da conta ONR `principal` antes do pedido: **R$ 12,84** — depois deste não cobre outra
  pesquisa em SP.
- Achados: mensagem do `em_emissao` diz "protocolado e pago" sem confirmação do pagamento, fala em
  "tela" e usa emoji num canal de máquina.
- Tempos de referência medidos no banco (pedidos da tela, 11 respondidos até hoje): mediana 76 s,
  média 80 s, mín. 63 s, máx. 126 s — publicados na spec como p50 76 s / p95 130 s.

## 2026-10-09 — visualização própria, pedidos existentes, R$ 0

Conta PJ `cert-pj-a1`, sessão importada restaurada sem login. Listagem real com dois pedidos:
`VM031239928` (matrícula 30438, 1º RI Paraguaçu Paulista/SP, valor histórico R$ 23,36)
e `VM031067994` (matrícula 8990, 1º RI Piraju/SP, valor histórico R$ 23,08).
Nenhum dos valores históricos foi debitado novamente. A grade VM não tem estado nem id
independente de anexo; usa o id da ação `btnPDF`, confirmado contra o protocolo.

Download gratuito de `VM031239928`, já pago no lote 901/pedido local #86: 681.986 bytes,
sha256 `f8695af26aa54992db78daf109df1969652f1df31429ce6b0c86205bef2bac30`, igual ao PDF
entregue anteriormente em `comprovantes/620/2026/10/`. Carimbo `SOLICITADO POR:` conferido
por `pdftotext` em Node e Laravel; cópia imutável arquivada em
`rpa/ridigital/vm/VM031239928/31239928-<sha256>.pdf` no disco privado compartilhado.
Listagem medida em 3,5–5,6 s; download em 4,8–30,3 s. Conferência completa pelo provider
Laravel validada em container descartável, sem entrega duplicada.

Preparação gratuita de Piraju/SP, matrícula já existente 8990, confirmou saldo R$ 47,46 e
cotação R$ 23,08. Apenas `Prosseguir` (formulário → confirmação), nunca `Concluir`.
Cotação gratuita pelo serviço existente: 1º RI Aiuruoca/MG, R$ 9,45, menor piso registrado.
Não houve solver, criação de pedido ou emolumento nesta frente: **total gasto R$ 0,00**.

69 testes Node e 19 testes Laravel (75 asserts) provaram parser, paginação, prova/sha256,
pedido com fakes, exclusão entre chaves, intenção/protocolo duráveis e reconciliação sem
repetir atos. O protocolo próprio continua fechado nos dois portões. Uma prova paga requer
matrícula nova real, cartório e cotação atuais, com autorização escrita específica do Felipe.

Publicação: imagem `rpa-20261008-onr-j-amd64`, após consulta de pedidos de Pesquisa Prévia em
`enfileirado/criado/pago` retornar vazia. `ri:vm-conferir VM031239928` em produção retornou
`sucesso`, anexo `31239928`, mesmo sha256 acima. Config cache atualizado em app, workers 1–3
e scheduler; `queue:restart` renovou PIDs dos workers para 968835/968902/969063.
Regressão final: 45 testes Laravel (128 asserts), mais 6 API (15 asserts). Total gasto permanece R$ 0.

## 2026-10-09 — segunda matrícula existente: prazo de visualização expirado, R$ 0

A pedido do Felipe, tentativa gratuita de baixar `VM031067994`, matrícula 8990, 1º RI
Piraju/SP, pedido local #75/lote 810, já entregue e arquivado. Listagem respondeu em 5,3 s;
`ri:vm-conferir` retornou `retry` depois do timeout de 60 s esperando VMPDF, sem novo pedido.
Inspeção do postback gratuito de `btnPDF`, com scripts apenas lidos e não executados,
confirmou HTTP 200 e protocolo correto, mas aviso explícito do portal:
“Esse pedido não pode mais ser visualizado. O prazo para visualização expirou em 01/10/2026”.
Não houve novo download nem comparação de dois PDFs nesta prova.

O PDF privado previamente entregue continua presente em `comprovantes/596/2026/09/`,
sha256 `ce51c00f3fa91bcf2734cb221ae48579d3766e50156422b6fe61854181515029`.
Felipe informou retenção de 120 dias no histórico ONR; esta medição mostra que aparecer
na listagem não garante disponibilidade para visualizar. Preservar o primeiro download.
Nenhum solver, pedido ou débito; gasto desta verificação e acumulado da frente **R$ 0,00**.

## 2026-10-09, 22h25–22h29 BRT — única prova própria paga autorizada

Autorização escrita do Felipe nesta conversa: uma visualização da matrícula **4593**, **1º RI
Aiuruoca/MG**, **R$ 9,45 mais captcha**. Matrícula localizada no Diário do Legislativo da ALMG
de 09/11/2023, página 40, projeto 1.636/2023. Cotação confirmada gratuitamente no formulário.
Somente esta chamada: nenhuma segunda emissão, nem repetição após os ajustes.

Executada pela implementação da imagem `rpa-20261009-onr-k-amd64` em processo temporário
isolado, com sessão/estado PJ compartilhados; gate Laravel restrito ao processo de homologação.
O nó e os workers normais continuaram com portões de criação fechados.

- Lote **915**, pedido local **88**, protocolo **VM031262861**, matrícula 4593 na grade ONR.
- Saldo PJ anterior **R$ 47,46**, posterior **R$ 38,01**: débito exato **R$ 9,45**.
- Um emolumento no ledger `provedor_custos`, id **2082**, provider `ridigital`,
  slug `emolumento/registradores_matricula/415bd6e2-125e-4bc9-b9df-95c9a955dc66`.
- Uma tarefa CapSolver `ReCaptchaV2TaskProxyLess`, resolvida; sem outro solver e sem repetir
  tarefa. A API observada não informou `cost`. [Tarifa publicada](https://docs.capsolver.com/en/pricing/):
  US$ 0,80/1.000 tokens, nominal **US$ 0,0008** para esta resolução. Não há conversão real de
  aquisição do saldo do solver disponível nesta prova; não inventar débito em reais.
- Resposta do único POST pago sem protocolo reconhecido; intenção conservada e reconciliação
  gratuita encontrou candidato único por matrícula/cartório/data. Job Laravel confirmou
  protocolo e custo, sem reenviar pedido. Preparação 4,0 s, ato 15,3 s; listagem 3,9–4,5 s.
- PDF novo baixado gratuitamente pelo nó: **940.811 bytes**, carimbo de visualização e hash
  revalidados pelo Laravel. Sha256 **0e5816de9717f85c4fcd9dd47d230644653eb687d77ab0d08fe5143571b8c4ed**.
- Motor normal concluiu o pedido como **baixada**, arquivo privado
  `comprovantes/1/2026/10/Registradores Matricula 63112970000107__01M4HPSJ7XWVFGWCWXG2JA2KZA.pdf`.
  Cópia Node imutável em `rpa/ridigital/vm/VM031262861/31262861-<sha256>.pdf`.

Evidência sem tokens no disco privado: `rpa/ridigital/vm/smoke-aiuruoca-4593.json`.
Acumulado desta frente: **R$ 9,45 no ONR + uma resolução de captcha (tarifa nominal US$ 0,0008)**.
Homologa criação, débito, reconciliação e entrega da visualização pelo caminho próprio; não
homologa outros cartórios ou inteiro teor. Recuperação imediata após resposta sem protocolo
acrescentada depois, com testes RED/GREEN e fakes (93 testes RI Digital passaram); nenhuma
prova paga adicional. Imagem seguinte `rpa-20261009-onr-l-amd64`, portões normais fechados.

## 2026-10-09 — revisão antes da ativação geral, R$ 0 adicional

Revisão solicitada pelo Felipe após a prova: o resolver genérico devolvia a fonte vendida se
a própria não estivesse pronta/aplicável, inclusive com protocolo próprio configurado.
Correção específica da matrícula: com portão próprio ligado, emissão e conferência continuam
na própria; configuração ausente não autoriza fallback pago. Caso reproduzido RED e corrigido
GREEN com HTTP bloqueado nos testes. 46 testes Laravel, 132 asserts, passaram.
Um teste legado de preço ainda esperava margem percentual de 25%; alinhado à regra de taxas
de 09/10 que já estava no código, sem alteração comercial neste trabalho.
Nenhuma chamada à origem, solver ou nova emissão: **R$ 0 adicional**; acumulado segue
**R$ 9,45 ONR + um captcha (tarifa nominal US$ 0,0008)**. Portões gerais ainda fechados.

## 2026-10-09 — reajuste comercial, sem pedido pago

Taxas fixas e descontos aplicados conforme [README](README.md#preços-onr-vigentes--09102026).
Verificação financeira com fakes em banco de testes: preços por plano/canal, cobertura Comercial,
trial, acordos, cotas, orçamento/debito, cotação por serviço, contexto e bloqueio de caixa.
Guia, página de Pesquisa Prévia e PDF comercial públicos HTTP200; tabela API R$5/5/10.

Conta79: `AcessoApi::liberado()=true`, piloto até07/11/2026, saldo cliente R$960,67, zero tokens.
Orçamento real do catálogo em SP R$12,62. Leitura gratuita do saldo ONR por `SaldoOnr`:
conta `pj-a1`, portal R$38,01, reserva de pesquisas prévias R$0. Cobre quatro pesquisas SP,
sem reservar caixa para outros documentos que compartilham a conta. Não houve emolumento,
solver, token novo ou mensagem ao cliente. Reforço de caixa continua necessário antes de volume.

Caches de app/workers/scheduler atualizados; `queue:restart` gracioso para carregar a regra ao
terminar os jobs. Esta validação comercial não homologa novos conectores ONR.

Resultado final: 98 testes dirigidos passaram (354 asserções; um skip), mais três testes de
orçamento/execução API (seis asserções). Pint e diff-check dos arquivos desta mudança passaram.
Revisão visual: 16 cenários desktop/celular × claro/escuro, alternância de tema funcionando,
sem erros JavaScript ou overflow global; URLs longas do passo a passo agora quebram no celular.
PDF revisado em A4. As prévias privadas do admin mostram sobreposição da sidebar no desktop
no layout legado; tabela e campos foram conferidos, mas essa dívida do shell não foi alterada.
A execução ampla de testes API também encontrou expectativas antigas de preço de CND Federal
e CNDT, fora dos três produtos ONR; não foram usadas para declarar a suíte geral aprovada.

## 2026-10-10 — material Marvin/NSIGHTS, sem execução na origem

PDF `assets-privados/comercial/propostas-historicas/marvin/MARVIN__Guia-API-Pesquisa-Previa-Marvin-NSIGHTS-2026-10-10.pdf`
e HTML revisados: quatro páginas A4 verticais, sem cortes, foco exclusivo na Pesquisa Prévia.
Config efetiva `api.onr_taxas.pesquisa_previa_bens=5`; catálogo da conta (user620) confirmou
SP R$12,62, MS R$21,90 e RJ R$127,39, sem pedido pago. Documentação e OpenAPI HTTP200.
Mensagem WhatsApp apenas redigida em TXT, sem envio. Nenhuma nova faixa por volume,
token, saldo, acordo ou configuração operacional foi alterada. Não amplia homologação.

Revisão solicitada pelo usuário: material final em
`assets-privados/comercial/propostas-historicas/marvin/MARVIN__Pesquisa-Previa-Marvin-Cobertura-e-Precos-2026-10-10.pdf`
(HTML ao lado), três páginas com capa padrão de parecer, mapa vetorial reaproveitado da proposta
Brasil Salomão e tabela das 27 UFs. `EspecificacaoPesquisaPreviaBens::precos(user_id=620)`
confirmou 26 preços positivos e `MA=null`; mapa representa disponibilidade comercial por UF,
não sucesso homologado em cada cartório. Taxa fixa R$5, emolumentos derivados do catálogo;
nenhuma consulta paga ou alteração de tarifas. Capa, mapa e tabela revisados visualmente,
A4 vertical sem cortes; URLs de token/documentação visíveis e clicáveis.

Revisão editorial final: capa “Serviço de APIs”, selo menor “Em beta” e tabela apenas com total
por UF. HTML/PDF regenerados e revisados visualmente em três páginas; nenhum preço alterado.

## 2026-10-10 — expansão editorial Marvin: Visualização e limites

Artefato final `assets-privados/comercial/propostas-historicas/marvin/MARVIN__APIs-Imoveis-Marvin-Cobertura-e-Precos-2026-10-10.pdf`
e HTML, cinco páginas A4 verticais revisadas sem cortes. Snapshot privado em
`assets-privados/comercial/propostas-historicas/marvin/MARVIN__Marvin-Visualizacao-referencias-2026-10-10.json`.
`CoberturaOnr::municipiosPorUf('matricula')` (30/08/2026) tem municípios em 27 UFs;
`EmolumentosOnr::ufs()` (25/09/2026) tem mínimos positivos nas 27 UFs. Totais indicativos desde
o mínimo de cada UF, calculados pelo `PrecoOnr`, taxa R$5 e execução vigente R$0,48.
São referências por município/cartório, não preço único garantido por estado.

Por orientação comercial do usuário, capa, mapa e tabela apresentam Visualização **em
desenvolvimento e sem integração liberada nesta oferta**. A spec técnica continua beta/integrável
e o protocolo próprio permanece ativo: não houve mudança de gate, autenticação ou conector.
Cobertura da origem não afirma entrega homologada em todos os cartórios.

Pesquisa Prévia: validators de orçamento/execução recebem `uf` string, sem multiestado;
rate efetivo 60/min por token, idempotência 24h, limites publicados 76s/130s, cerca de50/h na
origem e espera interna180s. Página final distingue fila/SLA e traz JSON200 resumido e fictício,
conferido contra envelope e controller de acompanhamento. `billable/price` no GET se referem
ao pedido original, sem nova cobrança. Verificação somente local/leitura; nenhum pedido pago.

## 2026-10-10 — Inteiro Teor no PDF Marvin, sem emissão

Material `assets-privados/comercial/propostas-historicas/marvin/MARVIN__APIs-Imoveis-Marvin-Cobertura-e-Precos-2026-10-10.pdf`
atualizado para seis páginas A4 verticais. Snapshot privado:
`assets-privados/comercial/propostas-historicas/marvin/MARVIN__Marvin-Inteiro-Teor-referencias-2026-10-10.json`.
`CoberturaOnr::municipiosPorUf('certidao')` (30/08/2026) tem municípios em 27 UFs;
`EmolumentosOnr::ufs()` (25/09/2026) tem preço positivo em 23. AC/CE/MA/RR ficam
“Sob orçamento”, sem preço inventado e sem inferir falta de cobertura. `PrecoOnr` usa
taxa efetiva R$10 e execução R$0,48; tabela mostra apenas total mínimo por UF, sujeito
ao município/cartório. Mapa sobrepõe pontos verdes para Inteiro Teor à Prévia e Visualização,
com legendas e datas; não afirma atendimento de todas as serventias ou homologação integral.

Conforme pedido do usuário, capa e nova página apresentam Inteiro Teor em desenvolvimento,
sem integração liberada nesta oferta e sem data prometida. Isso é posicionamento do material:
nenhuma alteração no estado beta/integrável da spec, conector, gates ou preços de produção.
Capa, mapa e tabela revisados sem cortes; seis páginas, links clicáveis preservados.
Somente leitura local dos snapshots/configuração; nenhum protocolo, emolumento ou nova chamada paga.

## 2026-10-09 — ativação do protocolo próprio de matrícula, R$ 0 adicional

Felipe autorizou o rollout após a revisão. Ativados `RPA_ONR_VM_PERMITIR_PEDIDO=true`
no nó e `CONSULTAS_REGISTRADORES_MATRICULA_DIRETA_PROTOCOLO=true` no Laravel.
Resolver verificado em produção: chave vendida `registradores_matricula`, emissão e
conferência efetivas `registradores_matricula_direta`, provider `rpa_ridigital_vm`.
Preços e contrato de venda preservados; sem fallback automático para InfoSimples.

Antes da recriação, nenhuma Pesquisa Prévia em `enfileirado`/`criado`/`pago` e nenhuma
matrícula em `vm_protocolando`. Nó saudável na imagem `rpa-20261009-onr-l-amd64`.
`config:cache` concluído em app, workers 1–3 e scheduler como www-data; `queue:restart`
concluído, PIDs renovados 2385442, 2385200 e 2385137, respectivamente.
Verificações de configuração e resolver sem chamada paga ou solver. Varredura geral
de órfãos permanece pendente; não houve nova prova paga.

Gasto desta ativação: **R$ 0**. Acumulado da frente: **R$ 9,45 ONR + um captcha
(tarifa nominal US$ 0,0008)**. Último saldo PJ observado após a prova: **R$ 38,01**.

- 2026-10-10 — Apresentação comercial sem marca da operação: 61 testes/294 asserts (mensagens, envelope de erros, marca/sigla, presenter, cards e entrada do imóvel); páginas públicas Prévia e Visualização HTTP 200 sem ONR/RI Digital/logo, em desktop 1440 e celular 390, claro/escuro, sem overflow. IDs dos painéis e seletores sincronizados; integração interna e originais preservados. Revisão visual pública; telas autenticadas verificadas por componentes/código, sem sessão de cliente. Nenhuma consulta paga (R$0).

## 2026-10-10 — Reajuste de taxas, validação local sem chamada paga

API R$5/10/15 e tela R$15/20/25. Removidos descontos automáticos. 46 testes/136 asserções aprovados (preço, orçamento, fonte matrícula); acordos e pedidos aceitos preservados. Nenhuma emissão ou consulta externa paga. Revisão visual dos temas claro/escuro em desktop/celular não realizada nesta sessão.

Complemento: 29 testes adicionais da API aprovados; 3 falhas nas expectativas de CND Federal/CNDT (ConsultaApiTest:290, PrecoCanalApiTest:44/60), fora dos três serviços registrais alterados. Pint e diff check aprovados. Configuração efetiva confirmada em produção: API 5/10/15, tela 15/20/25, faixas ausentes; app/scheduler/workers recarregados e restart gracioso solicitado.

## 2026-10-10 — Frontend das taxas fixas

Revisados guia API, preços públicos, admin comercial, edição de planos e consumo em Chromium, 1440/390 px, claro/escuro (20 combinações, sem overflow horizontal). Telas autenticadas em preview renderizado de leitura; públicas via HTTP. Taxas provenientes da config confirmadas; componente de regras expandido. Trial no guia: sete dias após aprovação, sem saldo. 25 testes de preços/admin e planos vigentes aprovados; admin geral e consumo também aprovados. Cinco expectativas desatualizadas da suíte PlanosViewTest permanecem registradas. Sem chamada paga.

## 2026-10-10 — retomada F1 do inteiro teor, testes locais

Listagem/download corrigidos com fixtures dos pedidos #85 e #87: pedido confirmado antes da
chave exata, leitura parcial recusada, fetch limitado e arquivo atômico com sha256. 140 testes
Node aprovados na imagem `onr-l`, incluindo VM, com rede desabilitada. Evidência local:
`/tmp/certidao-node-tests.log`. Custo de origem/solver R$ 0. Este registro não é prova real
do download; publicação e homologação gratuita ainda pendentes nesta etapa.

## 2026-10-10 — fonte direta e primeira prova gratuita no #85

83 testes Laravel/302 asserts aprovados, incluindo VM, no banco `oficialdata_test_ridigital`.
Suíte ampla: 3840 passaram, 1 ignorado e as mesmas 62 falhas da base (3839 passaram), sem
novos títulos de falha. Logs de comparação em `/tmp/onr-certidao-retomada/t6-*.txt`.

Imagem `rpa-20261010-onr-m-amd64`, build 172 testes aprovados, nó saudável e sessão preservada.
Fila livre, nenhuma Pesquisa Prévia nem VM protocolando antes da troca. Leitura #85:
lista 11703 ms; recibo `52444573.pdf` 9916 ms, sha256
`86baa151555bdf4911b17167dee17a3549075d85f4df47a76593b39c60bb4bbc`, prova não, recibo_cartorio.
A certidão redirecionou do Download para HTTPS `assinador-web.onr.org.br/api/documents/{uuid}/signed-file`;
fetch no navegador falhou por CORS. Probe Node sem encaminhar cookies ao assinador recebeu
HTTP 200 `application/pdf` e nome `certidao-86X33-P6XAX-ADGT5-VLF95.pdf`.
Evidências privadas no disco local `rpa/ridigital/evidencias/certidao-20261010/`; resumo sem
chaves em `/tmp/onr-certidao-retomada/{smoke-before,probe-node}.txt`. Custo origem/solver R$ 0.
Conferente continua desligado até corrigir redirect e confirmar bytes/hash da certidão.

## 2026-10-10 — correção do redirect oficial, validação local

O fetch Node usa apenas o redirect medido para `/api/documents/{uuid}/signed-file` no assinador
ONR; nenhum cookie/Authorization/Referer é encaminhado. Redirect adicional e outro host/caminho
são recusados. Timeout global 60 s, stream de até 30 MB e MIME/PDF/hash mantidos.
147 testes Node aprovados, incluindo VM, sem rede. Origem/solver R$ 0. Prova completa ainda
pendente antes da ativação. Evidência `/tmp/certidao-node-tests.log`.

## 2026-10-10 — F1 inteiro teor homologada no #85 e conferente ativado

Imagem `rpa-20261010-onr-n-amd64`, commit de código `9e413468`, healthy, sessão PJ preservada.
Build sem rede: 179 testes aprovados (147 RI/VM e regressões PNB). Nenhuma PP/VM protocolando
ou fila ocupada antes da troca. Não houve emissão, solver, emolumento ou entrega artificial.

| Operação #85 | Tempo robô | Resultado |
|---|---:|---|
| Listagem | 7445 ms | 2 anexos no pedido confirmado |
| Recibo `52444573.pdf` | 6320 ms | PDF íntegro; `recibo_cartorio`, prova não |
| Certidão `certidao-86X33-P6XAX-ADGT5-VLF95.pdf` | 7051 ms | PDF íntegro; validador esperado, prova sim |

SHA da certidão `f4adb203edee6d9968a9c00d2320e4fcada9ddf0882b9c75086802f8c1374fb7`
é idêntico ao PDF original arquivado do #85. Resumo privado em
`/tmp/onr-certidao-retomada/smoke-corrected.txt`; JSONs completos/caminhos privados no disco
local `rpa/ridigital/evidencias/certidao-20261010/`, sem publicar chaves opacas.

Gate `registradores_certidao_direta` ativo no cache de app, scheduler e três workers.
Aplicação seletiva: gate e três mapas (nome/etapa/preço), com backup `/tmp/onr-certidao-cache-before.php`
em cada container e comparação de todas as demais chaves por hash, sem expor segredos.
Mesmo hash residual nos cinco containers; não executado `config:cache` sobre WIP alheio.
`pronta=true`, conferente `rpa_ridigital_certidao`, `protocoloPronto=false`, emissor `infosimples`,
preço igual à vendida, timeout 150/max_anexos3/retry_after1000 confirmados nos cinco.
Workers trocaram PIDs após `queue:restart`: 3978854→314076, 3978657→313964, 3978664→314030.
Diagnóstico `ri:certidao-conferir P26100250427D` após ativação voltou sucesso, recusou o recibo e
selecionou a certidão pelo validador. Nenhuma certidão aberta para acompanhar entrega automática.
83 testes/302 assertions passaram com gate versionado ligado. Custo origem/solver: **R$ 0**.

Limites: duas leituras de anexos de um pedido existente no 1º RI Dourados/MS; não comprova
emissão própria, todos os estados de pedidos pendentes nem contador externo de paginação.
Rollback explícito: retirar liberação da direta e atualizar somente essa chave efetiva, renovar
workers; isso devolve conferência à revenda paga e exige decisão operacional consciente.
Imagem anterior saudável `rpa-20261010-onr-m-amd64`; histórico pré-frente `onr-l` preservado.

## 2026-10-11 — salvaguardas do relatório de imóvel, validação local

Testes com fakes de atraso além de 60 minutos, resposta ambígua, recusa não faturável, ledger de pagamento prevalecendo sobre erro e estorno idempotente do serviço separado do emolumento. Revisão da interface com HTML real/APIs simuladas em desktop/mobile claro/escuro. Nenhum protocolo, emissão, chamada externa ou solver pago foi executado; custo externo R$ 0. Esta validação não homologa tempo de emissão real nem comprova a resolução automática de reconciliação financeira.

## 2026-10-11 — reconciliação e reembolso de relatório, testes locais

Fakes de não pagamento posteriormente comprovado, documento tardio, arquivo ausente/alheio, intenção falha após envio, reembolso real parcial/total, repetição por hash e documento após estorno. Uma regressão da entrega após estorno foi encontrada e corrigida; suíte conjunta de relatórios/intenção de matrícula: 227 testes/962 asserções aprovados. Pint e UI desktop/mobile claro/escuro com dados simulados aprovados. Sem chamada externa, emissão ou solver; custo externo R$ 0. Não prova reembolso real da origem nem homologação de todos os estados.

## 2026-10-11 — cartórios opcionais no R3, validação local

Orçamento e compra CPF/CNPJ sem UFs iniciam com emolumentos/taxas zerados mesmo com sede conhecida; nenhuma pesquisa prévia criada no banco isolado. Escolha explícita de SP soma os valores vigentes separados; gates de depósito/caixa continuam nos pedidos com UF. 42 testes/225 asserções de Bens/tela e Chromium CPF/CNPJ desktop/celular claro/escuro com transporte simulado. Sem chamada externa, emissão ou solver; custo externo R$ 0. Isto não homologa a saúde ou cobertura atual da origem.

## 2026-10-11 — preferência final: cartório marcado, opção recolhida no R3

Substitui o padrão inicial sem cartório registrado acima: checkbox começa marcado e UF conhecida é sugerida. Desmarcar em “Opções da pesquisa” envia lista vazia e mantém orçamento/compra sem pedido à origem, inclusive com sede conhecida. 43 testes/230 asserções e Pint aprovados em banco isolado; Chromium CPF/CNPJ 1440/390/320 claro/escuro, teclado, contraste e SPA com transporte simulado, incluindo CPF sem UF conhecida. Custos discriminados antes do pagamento. Nenhuma emissão ou consulta à origem/solver; custo externo R$ 0. Validação local não homologa a saúde ou cobertura da origem.

## 2026-10-12 — nota de correção à entrada "F1 inteiro teor homologada no #85", sem chamada

Correção de leitura, sem medição nova, chamada à origem ou solver (R$ 0). A entrada de 10/10 prova o
robô e o provider no pedido #85 (listagem, recibo recusado, certidão escolhida pelo validador, sha256
igual ao original), não o caminho de entrega do motor: não havia pedido de inteiro teor aberto na
ativação, então `CertidaoPedidoService::verificar()` → `finalizar()` pela direta não rodou em
produção. Falha técnica persistente não volta à revenda: esgotadas as 29 conferências (~21 h úteis
desde o protocolo, no prazo padrão de 4 h úteis), o pedido é devolvido ao cliente, com o emolumento
já gasto. A trava anti-recibo do motor (`FonteExigeCodigoNoPdf` e a retenção no
`CertidaoPedidoService`) estava, em 12/10, só na árvore de trabalho, como trabalho não commitado de
outra sessão: produção protegida, HEAD sozinho não. Os resumos citados nas entradas de 10/10 dentro
do diretório temporário dos containers não sobrevivem a recriação; a evidência durável é a do disco
local `rpa/ridigital/evidencias/certidao-20261010/`.

## 2026-10-13 — trava anti-recibo commitada, conferência própria sem pedido novo, sem chamada

Conferência local, sem chamada à origem ou solver (R$ 0). A trava anti-recibo (`FonteExigeCodigoNoPdf`
e a retenção no `CertidaoPedidoService`) entrou no HEAD em `186c3de0` (12/10/2026): HEAD e produção
têm a mesma proteção, o que fecha a ressalva da nota de 12/10. O robô no ar
(`rpa-20261010-onr-n-amd64`) é igual ao HEAD em `src/onr/ridigital/` e no `servidor.js`; a liberação
`registradores_certidao_direta` está no cache de config de app, workers e scheduler, e os workers
subiram depois desse cache. `certidao_pedidos` não tem pedido de inteiro teor posterior à ativação
(último: #87, de 08/10), então a entrega pelo motor pela direta segue sem passagem real.

## 2026-10-13 — F4: medição do assistente de pedido e preparo real, sem gasto

R$ 0: nenhuma confirmação enviada, nenhum emolumento, nenhum solver. Conta PJ, nó `rpa-onr` nas imagens
`onr-o` a `onr-w`.

- **Medição** (`POST /onr/certidao/medir-pedido`, que recusa por construção botão, evento ou campo que
  possa gastar): `Default.aspx` → iframe `Formulario.aspx`; 6 passos até a confirmação, descritos no
  [plano da F4](pedido-proprio-certidao-plano.md). Duas medições seguidas até a confirmação, 1 item cada:
  o carrinho não acumula.
- **Preparo real** (`POST /onr/certidao/preparar`): 1º RI de Dourados/MS, matrícula 19097 → R$ 57,57
  (= o emolumento do #85), CNS `062661`, créditos R$ 38,01, `credito_disponivel: false`; 1º RI de
  Jaraguá do Sul/SC → R$ 34,65 (tabela de 25/09 dizia R$ 33,82), CNS `107920`, `credito_disponivel: true`.
- **Listagem do dia** (`POST /onr/certidao/do-dia`): CNS `062661` em 08/10 → `P26100250427D` (#85); hoje → vazio.
- **Portões:** `/onr/certidao/pedido` responde `PROTOCOLO_DESLIGADO` no nó e no `RpaClient`.
- Não medido, por exigir gasto: a resposta de `Confirmacao$btnSaldoCreditos` e do "Concluir Pedido", e a
  tela 6 (Protocolo). O robô grava as respostas cruas, redigidas, em
  `storage/app/private/rpa/ridigital/pedido-certidao/` no primeiro pedido real.

## 2026-10-14 — 1ª visualização de matrícula pela API pública, R$ 9,81

Autorização do Felipe nesta conversa: uma visualização pela API, "a chamada mais barata possível".
Piso nacional medido: **R$ 9,45** (MG inteiro, `EmolumentosOnr`, cotação ao vivo conferida em
Aiuruoca, Juiz de Fora 1º, Contagem e Alfenas). A única matrícula pública de MG conhecida nesse
valor (4593, Aiuruoca) estava na janela de 7 dias do pedido de 09/10 (libera 16/10). Usada a
**85.890 do 3º RI de Juiz de Fora/MG** (imóvel do Município, citada no PL 92/2026 da Câmara de JF),
cotada ao vivo em **R$ 9,81** — R$ 0,36 acima do piso. Conta 1, token temporário com escopo único,
revogado ao fim.

- **Lote 944 (15:28 BRT) — R$ 0 na origem.** `202`, job na fila `api` pelo `worker-api` em 2 s, e
  erro interno na fonte própria: `finalidadeDe()` privado (ver README, 2026-10-14). Nenhum pedido
  criado no ONR. Saiu `612` "nada consta" faturado em R$ 20,29 e **sem estorno** — dois defeitos do
  motor/API, corrigidos no mesmo dia; os R$ 20,29 voltaram à conta 1 por `consulta_refund` amarrado
  ao lote.
- **Lote 945 (15:51 BRT) — R$ 9,81.** Job de 47 s no `worker-api`; protocolo **`VM031313300`**;
  ledger `provedor_custos` `ridigital` `emolumento/registradores_matricula/a65c24c4-…` = **R$ 9,81**;
  `cartorio_documentos_pedidos` #55; `certidao_pedidos` #93 `baixada` na 1ª conferência (cartório
  liberou ~2 min depois). `GET /v1/consultas/945` → `200 SUCESSO` com `documento_url` (depois de
  corrigir a leitura da chave da direta — antes respondia `612`). `GET /v1/consultas/945/documento`
  → PDF 1 página, 567.833 bytes, carimbo "Visualizado em 14/10/2026 15:53:26", matrícula 85.890
  conferida visualmente. Preço ao cliente (conta 1): R$ 20,29 = 9,81 + taxa API 10,00 + execução 0,48.
- Captcha: uma resolução (tarifa nominal da prova de 09/10, US$ 0,0008). Saldo PJ não aparece no
  log do nó; estimado **R$ 28,20** (R$ 38,01 de 09/10 − 9,81), sem outro pedido de matrícula entre
  as datas.

Acumulado da frente: **R$ 19,26 no ONR** (9,45 + 9,81) + dois captchas.

## 2026-10-14 — recarga de R$ 50 e revalidação local da API

Felipe informou depósito adicional de R$ 50 e autorizou atualizar o saldo no sistema administrativo. Duas leituras gratuitas do portal via `SaldoOnr::noPortal(true, 45)` confirmaram conta `pj-a1`, saldo total **R$ 78,20** e reserva **R$ 0,00**. A leitura usada no registro foi às **19h52min49s BRT**; a recarga corresponde ao saldo estimado anterior R$ 28,20 mais R$ 50.

`SaldoProvedorService::registrarMarco` criou `provedor_saldos` **#15**, tipo `recarga`, saldo total R$ 78,20, operador administrativo #1 e observação da autorização e valor depositado. O painel `/app/admin/provedores` usa esse marco: saldo exibido R$ 78,20, `baixo=false`; estimativa após cache também R$ 78,20, com nenhum custo posterior ao marco no instante conferido. Não foi somado o depósito à estimativa antiga negativa nem gravado R$ 50 como saldo total. Recibo privado: `assets-privados/operacao/onr/recarga-50-2026-10-14.json`.

Conta José **#86**: `AcessoApi::liberado=true`, piloto até **28/10/2026**, saldo da plataforma **R$ 41,03**, nenhum token emitido. Visualização é integrável em beta, fonte pronta sem pausa, protocolo próprio ligado, `worker-api` ativo e fila API vazia no instante conferido. O cliente precisa emitir seu token com escopo `consultas:visualizacao-matricula`; nenhum token criado nesta conferência.

Revalidação **local** dos controllers do lote **945**, com identidade em memória: acompanhamento HTTP/code 200 e `documento_url` presente; download HTTP 200 `application/pdf`, arquivo privado existente, cabeçalho `%PDF-`, **567.833 bytes**. Isso revalida a leitura/entrega do pedido já pago, sem repetir o POST nem fazer nova homologação de emissão. A prova HTTP autenticada ponta a ponta permanece na entrada anterior. Evidência: `assets-privados/operacao/onr/visualizacao-api-conferencia-2026-10-14.json`. Gasto desta conferência **R$ 0,00**; nenhum solver, nova consulta paga, token ou mensagem ao cliente.


## 2026-10-15 — conferência comercial local para o portfólio canônico

Sem chamada à origem, solver, protocolo, emissão ou débito (**R$ 0,00**). O gerador `comercial:portfolio-pdf` reutilizou as referências locais de `PropostaApiPdf`, as taxas resolvidas `api.onr_taxas` e `planos.onr.taxas`, e as regras documentadas da conta de piloto. Corrigida a tabela antiga de 10/10 no README deste órgão: API padrão 10/15/20; tela 30/30/40; piloto 5/10/15 somente para conta explicitamente elegível e dentro do prazo. Referências por UF no PDF não comprovam disponibilidade nem nova homologação. Evidências privadas: `assets-privados/comercial/canonico/`.

## 2026-10-15 — Auditoria de sessão e intervenção

Manutenção horária agora relata sucesso, falha técnica e sessão expirada ao mesmo vigia; silêncio tem janela de 80min. Erro ao ler o RPA não é mais confundido com ausência de jar nem pedido imediato de login. Status read-only atual informou sessão viva; nenhuma pesquisa, protocolo, download ou pagamento novo.

Infraestrutura e testes simulados na [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026). Evidência sanitizada em `assets-privados/auditoria-fontes-proprias-20261015/`. Custo novo de consulta/solver/custas: R$ 0; sem emissão, envio externo de teste ou alteração comercial. Observação de sinais não é homologação integral.


### Localização dos artefatos — organização de 15/10/2026

Os registros anteriores e seus resultados permanecem intactos. Os artefatos foram movidos sem alteração de conteúdo; localização atual:

- `assets-privados/r3-homologacao` → `assets-privados/tecnico/referencias/r3-homologacao`.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/auditoria-fontes-proprias-20261015` → `storage/app/arquivo-assets-20261015/historico-referencia/auditoria-fontes-proprias-20261015`.
- `assets-privados/operacao` → `storage/app/arquivo-assets-20261015/historico-referencia/operacao`.
- `assets-privados/tecnico` → `storage/app/arquivo-assets-20261015/historico-referencia/tecnico`.

## 2026-10-15 — reconciliação do histórico do pedido assistido

Verificação local do pedido #101/lote #971, protocolo VM031342434: documento arquivado e pedido
`baixada`, mas o bloco direto conservava `EM_EMISSAO`. Reconciliado somente o resultado #1915,
conferindo protocolo nas duas chaves, baixa do pedido e caminho do PDF. Origem vazia do lote
identificada como `suporte`, pois foi executado pelo atendimento; não reclassificado como API.
Motor passa a sincronizar o bloco direto pendente do mesmo protocolo na entrega; testes cobrem
revenda, caminho próprio e preservação de outro protocolo. 21 testes/63 asserções e Pint aprovados.
Cliente/admin revisados em Chromium 1440/390 px claro/escuro, sem overflow; HTML real e recursos
locais, rede externa bloqueada. Evidências temporárias em `/tmp/suporte-visual/`.
Custo desta verificação: R$ 0, sem pedido externo, reemissão, nova cobrança ou notificação.

## 2026-10-15 — Barra do Garças duplicada na lista do município

Pedido #102/lote #972, matrícula 84833, 1º RI de Barra do Garças/MT: falhou antes de enviar ao
cartório e os R$ 25,52 foram integralmente estornados. Seleção real por navegador encontrou
81 opções; `BARRA DO GARÇAS` aparecia duas vezes com o mesmo código `2930`. O preparador por
fetch já deduplicava pelo código; o clique exigia exatamente uma opção e recusava silenciosamente.

Imagem `onr-z`: seleção usa códigos únicos por nome normalizado. Homônimo de código distinto,
opção vazia, sentinela e ausência continuam bloqueados. 207 testes passaram no build sem rede.
Validação real da função corrigida chegou à confirmação da matrícula 84833, cidade BARRA DO GARÇAS,
cartório 01°, finalidade 2 e emolumento R$ 25,52. O clique `btnConcluir` foi interceptado ANTES da
execução e a requisição paga também foi bloqueada: nenhum protocolo foi emitido, nenhum solver
foi chamado e não houve custo desta validação. Não é prova ponta a ponta de nova entrega.

Imagem ativada somente com fila ociosa, container saudável e seletor revalidado no runtime.
Avisos autorizados ao cliente: mensagem #574 (identificação/correção), seguida do aviso de
correção ativa e pedido para tentar novamente pela API; sem nova emissão automática pelo suporte.
Evidências: `assets-privados/tecnico/onr-municipio-duplicado-20261015/` (build, validação e roteiro).

## 2026-10-16 — visualização pela API, lotes 975 e 976 (conta #1, testes do Felipe)

Pedidos pagos pela própria conta de teste (#1, ao custo), pela API pública, robô próprio
(`registradores_matricula_direta`), conta ONR PJ `cert-pj-a1`.

- **Lote 975**, pedido #104, matrícula 2790, 1º RI Aiuruoca/MG, **R$ 9,45**. Protocolo
  **`VM031346102`** confirmado por e-mail do ONR na hora. O robô não leu o número na tela e devolveu
  `AMBIGUO`; a listagem "sem filtro" vinha com o ÚLTIMO filtro da sessão (`VM031342434`), a
  reconciliação declarou "nada foi protocolado" e o cliente foi estornado. Corrigido na imagem
  `rpa-20261016-onr-za-amd64` (`aplicarFiltroVm`): a lista completa passou de 1 para 6 pedidos. O job
  de acompanhamento achou o protocolo às 05:47 UTC e baixou o PDF; emolumento no ledger `provedor_custos`.
  Tempos: preparo 4,5 s · captcha 103 s (2Captcha estourou 90 s, CapSolver 13 s — antes da corrida) ·
  envio 29,5 s.
- **Lote 976**, pedido #105, matrícula 2791, mesmo cartório, **R$ 9,45**, protocolo **`VM031346121`**,
  sem ambiguidade. Débito do cliente = emolumento no ledger = R$ 9,45; nenhum estorno.
  Tempos (UTC): `202` 05:58:21 · preparo 8,3 s · captcha 38,9 s (corrida 2Captcha × CapSolver,
  venceu CapSolver) · envio 31,7 s · **protocolo em 82 s** · cartório liberou e PDF arquivado às
  06:01:29 (**3 min 8 s do `202`**, download 14,5 s).
- Leituras gratuitas da listagem (sem pedido, sem emolumento) usadas no diagnóstico. A lista completa
  provou que os pedidos #96/#97 (lotes 953/955, Barra do Garças) NÃO foram protocolados; fechados como
  `falhou` (já estavam estornados).

Gasto da frente nesta data: R$ 18,90 de emolumento ONR + tokens de captcha (centavos).
- **Lote 977 (cliente José, conta #86, 07:45 BRT)**, pedido #106, matrícula 84833, 1º RI Barra do
  Garças/MT — a mesma que falhou no lote 972 pela duplicata do município. **R$ 25,52** debitados =
  emolumento no ledger, sem estorno. Protocolo **`VM031346526`** em **55 s** (preparo 7,6 s · captcha
  19,8 s, CapSolver · envio 26,5 s); PDF arquivado em **3 min 7 s** do `202`. O cliente recebeu o `200`
  às 10:48:31 UTC e baixou o documento (2×). Antes, reconsultou os protocolos antigos e recebeu
  `615`/`601` (não mais `code: 0`). O `cadastro` ainda rodou neste lote: `api.dispensa_cadastro` só
  valeu depois do `config:cache` das 12:4x UTC.

## 2026-10-30 — entrega sem identificação do requerente

Validação local, R$ 0: matrícula arquivada de Aiuruoca, duas páginas, perdeu a linha textual `SOLICITADO POR:` em ambas; extração de texto e renderização conferidas. Serviço Laravel executado no app com sucesso. Inteiro teor de Barra do Garças sem esse rótulo manteve bytes idênticos (`cmp`), preservando assinatura. Teste sintético de duas páginas cobre conteúdo registral, remoção, original intacto e idempotência. Não foi feita emissão nem chamada à origem. Não cobre identificação incorporada à imagem ou escrita sob outro rótulo. Original privado preservado; cópia alterada não conserva validade criptográfica da assinatura original. Interfaces de tema não foram modificadas nem revisadas em navegador.

## 2026-10-16 — cópia opcional de leitura sem a tarja diagonal

Prova **local**, sem chamada à origem, solver ou emolumento: PDF já arquivado de VM031239928,
com 2 páginas e criptografia AES-256 com abertura sem senha. `MatriculaCopiaLeitura` gerou uma
cópia temporária removendo as duas imagens sobrepostas da tarja conhecida. Imagens desenhadas
passaram de 10 para 6 (duas camadas a menos por página); as 2 páginas e o texto do rodapé
permaneceram. Renderização visual conferida: registro legível, ONR e rodapé preservados. Original
sha256 `f8695af26aa54992db78daf109df1969652f1df31429ce6b0c86205bef2bac30`, sem alteração.

Interface e API usam a mesma opção de **download**, disponível a todos, desligada por padrão:
`remover_tarja_consulta=1` ou `true`. Não aplica a inteiro teor/PDF assinado, não busca na origem,
não cobra e não altera o original. Só trata as duas máscaras alfa conhecidas; formato diferente
ou limites excedidos retornam 422, mantendo acesso ao original. Não prova cobertura de todo PDF
de cartório nem todo modelo de tarja.

27 testes/139 asserções aprovados (processamento real de fixture sintética, conteúdo/imagem,
original intacto, temporários/permissão, API, conta alheia, inteiro teor recusado, erro 422,
rotas existentes e OpenAPI), Pint em 6 arquivos. Chromium com o card Blade real e dados
sintéticos em 1440/390/320 px, claro/escuro: contraste mínimo 10,30:1 no componente, foco/hover,
área de toque 44 px, opção recolhida por padrão e alternância de tema conferidos. Evidências:
`assets-privados/onr-copia-leitura-20261016/` (`prova-local.json`, capturas e roteiro visual).
Custo externo desta tarefa: **R$ 0,00**. Nenhuma nova mensagem enviada ao cliente.

### Complemento — controllers em produção, 16/10/2026 13:51 BRT

Leitura local do documento já pago do lote 976/resultado 1920, com identidade e guard somente
em memória (nenhum token ou sessão criado). Controllers da tela e da API retornaram 200,
`application/pdf`, `X-Documento-Versao: copia-leitura`, 2 páginas e 506.514 bytes cada; hash do
original permaneceu igual antes/depois. Sem parâmetro, ambos continuaram retornando o original
com 200. OpenAPI runtime publica a opção. Temporários removidos. Não é prova de HTTP externo
com Bearer real; autenticação/isolamento foram exercitados na suíte isolada. Sem nova consulta,
emissão, cobrança ou mensagem ao cliente.

## 2026-10-16 — Pesquisa Prévia lote 985 e otimização de espera

Execução iniciada pelo Felipe na integração, CPF mascarado `***8879`, SP. Acompanhamento por
leitura de banco/logs, sem repetir o POST pago. Lote/protocolo 985, pedido local 29, ONR
`PB261000069021`. Horários UTC:

- Aceite 17:19:25, pagamento confirmado 17:20:15, resultado baixado 17:21:10,
  lote concluído/comprovante sintético arquivado 17:21:18: 113 s até entrega disponível.
- Uma ocorrência, matrícula 7669, 2º RI São José dos Campos/SP; 330 cartórios, 6 indisponíveis,
  5 com acervo incompleto, sem leitura parcial ou retries pendentes. É indício, não prova de domínio.
- Um débito de R$ 7,62 no cliente, um emolumento de R$ 7,62 no ledger `ridigital`, sem estorno.
  HTTP externo GET do resultado 200 às 17:22:32 e download 200 às 17:22:41.
- Decomposição do nó: saldo/sessão 11,086 s; listagem de segurança 2,949 s; criar 19,250 s;
  pagar 12,674 s; 50–55 s entre pagamento e resultado baixado; leituras finais 6,941 s.
  Os quatro trechos do resultado já eram baixados em paralelo. Tempos não isolam todo o
  processamento interno do ONR da detecção por sondas.
- Relatório oficial assíncrono do mesmo pedido falhou em timeout às 17:23:31; comprovante
  sintético 102.873 bytes permaneceu disponível e foi o documento entregue. A otimização
  desta tarefa não resolve o timeout da impressão oficial nem altera o original arquivado.

Otimização: estatísticas/recibo passam a rodar em paralelo e aguardam as duas respostas antes
de liberar a página. API orienta polling local 10 s (antes POST 76 s e GET 30 s); mediana de
processamento continua medida separadamente. 212 testes Node passaram, incluindo concorrência
e falha com leitura ainda em voo; 46 testes API passaram, Pint aprovado. Uma falha de preço da
CND Federal reproduzida isoladamente (R$ 4,90 versus R$ 1,00 esperado) não atravessa o código alterado.

Imagem delta `rpa-20261016-onr-zb-amd64`, construída sem rede sobre a imagem ativa `onr-za`,
copiando só `pnb.js` e o teste de resultado. Troca restrita ao `rpa-onr`, com fila interna
livre, nenhuma pesquisa aberta e filas `api`/`rpa` vazias. Nenhuma nova emissão, solver ou
custo externo na otimização. Ganho real ainda não medido em outro pedido.

Saída após ativação: container `running/healthy`, `/vivo` 200, função paralela presente,
spec runtime com intervalo 10 s, OpenAPI/doc pública 200 e `/v1/token` sem credencial 401.

## 2026-10-16 — reconsulta nas três APIs ONR

Por decisão do usuário, Pesquisa Prévia, Visualização de Matrícula e Inteiro Teor recomendam
`data[0].intervalo_consulta_segundos = 10`: aceite, acompanhamento em processamento, acompanhamento
em emissão e download que retorna 202 por documento em emissão. Prazo do cartório continua em
`previsao_entrega_em`; fontes sem recomendação explícita conservam seu fallback anterior.

Validação sem pedido pago: 27 testes/113 asserções no banco isolado da API, Pint em oito arquivos.
Casos das três fontes confirmam GET sem mudança no saldo nem chamada HTTP à origem; caminhos
de emissão próprio/revenda e download preservam o estado 202 e trazem o intervalo. OpenAPI
público 200 com os três exemplos em 10 s; docs públicas das três APIs responderam 200.

Chromium em 1440/390 px e claro/escuro, 12 combinações: resposta de exemplo, nota de reconsulta,
alternância de tema e ausência de overflow/erro JS conferidas. Capturas em
`/tmp/onr-reconsulta-visual/`; inspeção das notas em desktop/celular nos dois temas. Só conteúdo
das specs foi alterado na apresentação; nenhuma nova emissão, solver, cobrança ou mensagem.

## 2026-10-16 — Nelson: acesso à API e redesign do PDF

Por autorização do usuário, `AdminAcaoService::definirAcessoApi` liberou a conta 88, dono 630
(Nelson), às 17:47:46 UTC; auditoria administrativa 108, operador 1. Releitura confirma
`api_liberada_em` preenchida e `AcessoApi::bloqueio()` nulo. Escopos de Pesquisa Prévia de Bens
e Visualização de Matrícula disponíveis para emissão. Não havia token e nenhum foi criado;
cliente pode selecionar ambos em `/app/apis/tokens`. Não houve chamada autenticada com
credencial real de Nelson nem alteração de saldo, plano ou preços.

PDF sintético redesenhado no template compartilhado da tela/API. Quatro testes dedicados
renderizam o PDF e extraem texto: matrícula e ressalva na primeira página, CPF/CNPJ formatados,
cobertura e recibo, todas as 45 matrículas, cabeçalho repetido e avisos de negativo/provisório.
36 testes/856 asserções no conjunto PDF/arquivamento/acesso; última revisão do template:
4 testes/66 asserções e Pint aprovados. Inspeção visual local de positivo, negativo, provisório,
45 registros, nome extenso e lote 985 previamente pago. Amostra real: 3 → 2 páginas, matrícula
na primeira. Lista/nome extensos têm paginação variável; QR mantém dimensões de leitura.

Novo modelo aplica-se às próximas gerações do OficialData, não altera documento oficial nem
arquivo anterior. Original do lote 985 permanece com SHA-256
`562461f5097dbf1d13c32e0368ec765e692ce0f561eea9bb55fec10dbba8e765` antes/depois.
Downloads continuam no disco privado `local`, via endpoint autenticado; S3 não é usado neste
fluxo. Amostra de revisão em `assets-privados/nelson-api-pesquisa-previa-20261016/`, apresentada
ao usuário antes de mensagem ao cliente. PDF claro independente do tema; nenhuma tela web
alterada. Custo externo desta tarefa: **R$ 0,00**. Nenhuma mensagem enviada ao Nelson.

## 2026-10-16 — Nelson: dispensa do primeiro depósito e aviso

Autorização explícita do usuário: avisar Nelson que está liberado e retirar travas de acesso.
Conta 88, dono 630, conversa 44 conferidos antes de qualquer envio. API já liberada (auditoria
108), mas `ExigeDeposito` ainda bloqueava Pesquisa Prévia e Visualização: Gratuito, sem compra
confirmada. Criada dispensa operacional por conta/fonte em
`advocacia.fontes_dispensa_deposito_por_conta[88]`, só `pesquisa_previa_bens` e
`registradores_matricula`. Membros herdam a dispensa; outras contas/fontes e negativa expressa
de Cenprot no acordo permanecem. Auditoria administrativa 109 pelo serviço canônico de registro.

Ativação restrita à entrada 88 no cache de configuração de app, scheduler, três workers e
worker-api, sem reconstruir as demais configurações em edição. `queue:restart` solicita saída
após o trabalho atual; quatro workers conferidos `running`, sem reiniciar robô ou interromper
pedido pago. Releitura nova confirma API sem bloqueio e duas fontes selecionáveis. Inteiro teor
continua sujeito ao primeiro depósito; plano/saldo/preço não mudaram. Saldo R$ 0, zero tokens;
aceite dos termos atualizado ainda cabe ao próprio Nelson. E-mail não verificado não é gate
dessas rotas; usuário não está suspenso nem com troca de senha inicial pendente.

Validação: 21 testes do gate e 3 de acesso API aprovados, incluindo conta/fonte, revogação,
herança e ausência de alteração comercial; Pint aprovado. Suíte ampliada: 36 aprovados e duas
falhas de preços em `AcordoComercialTest` (FGTS R$ 0,40 × R$ 1 esperado; cotação de matrícula
R$ 23,86 × R$ 23,56). Ambas reproduzidas em cópia temporária do teste usando a classe anterior
de `ExigeDeposito` obtida de HEAD, sem reverter a working tree; temporário removido. Portanto,
não nasceram da dispensa e não foram alteradas nesta tarefa. Nenhuma consulta paga de prova.

`WhatsappController::enviar` enviou uma mensagem de texto, ator1, ID716, às 18:17:13 UTC;
`delivery_ack`/`entregue_em=18:17:16 UTC`. Explica duas APIs/tela, link para emitir token,
aceite dos termos, saldo pré-pago sem mensalidade e novo PDF. Sem token emitido, crédito
concedido, aceite feito pelo cliente, anexo com dados de terceiros ou reenvio. Recibo privado:
`assets-privados/nelson-api-pesquisa-previa-20261016/whatsapp-liberacao-716.json`.

## 2026-10-16 — matrícula por localização na Região Metropolitana de Campinas

Pedido do Felipe: avaliar a descoberta de matrícula por localização em Campinas e sua região
metropolitana. Leitura gratuita do [mapa público ONR](https://mapa.onr.org.br/) e das camadas
que ele publica; recorte dos 20 municípios conforme [AGEMCAMP](https://homologacao.agemcamp.sp.gov.br/sobre-a-rmc/).
Nenhuma chamada InfoSimples, pesquisa prévia, emissão de matrícula/certidão ou solver. Custo R$ 0.

**Método:** limites municipais da própria camada `br_municipios_2022` publicada no mapa,
geometria em EPSG:4326, relação espacial `esriSpatialRelIntersects`. Contagens no servidor,
sem baixar o acervo de imóveis. Polígonos de `imoveis_georreferenciamento` restritos ao nível
público `nivel_acesso=1` e `matricula` não nula/não vazia. Pontos de
`layer_transacoes_6965161_1754671667`: contagem distinta de `cnm` não vazio, com
`outFields=cnm`, `returnDistinctValues=true`, `returnCountOnly=true`, `returnGeometry=false`.
SIGEF (`SIGEF_Atualizado`) e SNCI (`snci_competencias_matriculas`): feições com `registro_m`
e `matriculas`, respectivamente, preenchidos. A contagem distinta segue o
[contrato ArcGIS](https://developers.arcgis.com/rest/services-reference/enterprise/query-feature-service-layer/).
Somente acesso anônimo disponibilizado ao visitante, sem conta de cartório ou acesso restrito.

| Município | Polígonos públicos com matrícula | CNMs distintos nos pontos de transferências | SIGEF com referência preenchida | SNCI com referência preenchida |
|---|---:|---:|---:|---:|
| Americana | 35 | 1.801 | 25 | 8 |
| Artur Nogueira | 125 | 0 | 624 | 1 |
| Campinas | 155 | 2.643 | 1.088 | 59 |
| Cosmópolis | 10 | 4 | 303 | 0 |
| Engenheiro Coelho | 66 | 5 | 359 | 10 |
| Holambra | 37 | 0 | 195 | 17 |
| Hortolândia | 7 | 180 | 20 | 1 |
| Indaiatuba | 56 | 0 | 426 | 33 |
| Itatiba | 3 | 84 | 335 | 54 |
| Jaguariúna | 0 | 0 | 152 | 3 |
| Monte Mor | 62 | 0 | 478 | 61 |
| Morungaba | 0 | 0 | 259 | 10 |
| Nova Odessa | 1 | 17 | 82 | 11 |
| Paulínia | 0 | 0 | 100 | 3 |
| Pedreira | 3 | 8 | 202 | 12 |
| Santa Bárbara d'Oeste | 108 | 585 | 380 | 31 |
| Santo Antônio de Posse | 2 | 0 | 281 | 6 |
| Sumaré | 436 | 361 | 205 | 7 |
| Valinhos | 20 | 19 | 215 | 16 |
| Vinhedo | 44 | 3 | 97 | 0 |

**Limites e interpretação:** feições e camadas não são somáveis nem equivalem a imóveis únicos.
Polígono que cruza limite pode participar de mais de um município. Pontos de transferências
são candidatos geocodificados: precisão por endereço/lote e atualidade registral não foram
homologadas. Campo rural preenchido não é validação do número nem prova de registro atual.
Não há denominador do total de imóveis, portanto não foi calculado percentual de cobertura.
Ausência no mapa não prova inexistência de matrícula. A busca urbana tem alcance desigual;
as referências SIGEF justificam avaliar separadamente a descoberta rural nas 20 cidades.

As contagens por geometria acima são diferentes das contagens por `cidade` do atributo:
por exemplo, Campinas tem 436 feições rotuladas como Campinas, mas só 154 com matrícula
preenchida; pela interseção com o limite municipal são 155. Não usar o município de cadastro
ou a sede do cartório como substituto da localização física. A camada adicional
`ctm_doi_geocoded` retornou, por código municipal, 1 feição em Campinas e 48 em Pedreira;
não foi somada aos pontos históricos nem tratada como complemento já integrado.

**Aplicação conferida no container, somente leitura:** `onr_mapa_registro` continua com
`pronta() = false`, localização sem CAR não é aplicável e `params()` só envia CAR, com
`camada` opcional vazia no runtime. Não há substituição própria no `CaminhoDiretoResolver`.
A [documentação pública da revenda](https://infosimples.com/consultas/onr-mapa-registro-imoveis/)
lista `camada`, `hash_endereco` e `car`, mas isso não prova fluxo de endereço disponível no
OficialData. Os erros 600 de 31/08 no ledger InfoSimples são históricos da automação da revenda;
o mapa e suas camadas públicas responderam nesta leitura. Nenhum gate foi alterado.

Evidências sem token/cookie em `assets-privados/onr-campinas-localizacao-20261016/`:
`resumo.json`, `metodo.json`, limites oficiais, agregados e respostas individuais de contagem.
Todas as respostas preservadas foram verificadas sem erro de serviço. Esta medição prova
presença de dados públicos e limites da integração atual; não constitui teste ponta a ponta
de descoberta de matrícula pelo endereço nem autorização de publicação da fonte.

## 2026-10-16 — comparação com as capitais do Sudeste

Pedido do Felipe: incluir São Paulo, Rio de Janeiro, Belo Horizonte e Vitória na mensagem
comparativa ao Nelson. Mesmas camadas públicas, filtros e contagem espacial da medição da
RMC acima; novos limites municipais por códigos IBGE 3550308, 3304557, 3106200 e 3205309.
Acesso anônimo do próprio mapa, sem baixar acervo, emitir documento, chamar revenda ou solver.

| Município | CNMs distintos nos pontos de transferências | Polígonos públicos com matrícula preenchida |
|---|---:|---:|
| Rio de Janeiro/RJ | 580.897 | 6.680 |
| São Paulo/SP | 32.585 | 21 |
| Vitória/ES | 4.332 | 0 |
| Belo Horizonte/MG | 2.735 | 147 |

Para comparação na primeira coluna, Campinas tinha 2.643 na medição do mesmo dia. São
quantidades presentes na camada, não o total de imóveis do município nem uma taxa de acerto
por endereço. Camadas não somáveis; localização geocodificada e vínculo com imóvel/unidade
precisam de validação em casos concretos antes de prometer descoberta automática.

As quatro respostas de cada modalidade foram verificadas sem erro. JSONs, limites e resumo
preservados em `assets-privados/onr-campinas-localizacao-20261016/capitais-sudeste/`.
Custo externo R$ 0. Nenhuma mudança de conector/gate e nenhuma mensagem enviada nesta medição.


## 2026-10-16 — inventário e desenho da busca por localização para revisão Astra

Felipe pediu experiência completa, igual/melhor que o mapa ONR, e definiu mapear/desenhar
antes de implementar. HTML e scripts públicos lidos por GET, sem aceitar termos por conta
do usuário e sem executar ações de download/compartilhamento do portal. Quatro schemas
FeatureServer conferidos (RIB, transferências, SIGEF, SNCI); três responderam 499 sem a
credencial visitante publicada pela página e responderam com o acesso visitante, sem conta.
Tokens/cookies não foram preservados nos artefatos. Presença de token público não resolve
licença, modalidade de integração ou autorização de redistribuição.

Snapshot: 672 configurações de camadas, 670 caminhos distintos (671 configurações
FeatureServer, uma MapServer municipal externa). Categorias/limites e pendências em
[mapa-localizacao.md](mapa-localizacao.md); fontes não foram ativadas. Campos de referência
conferidos não provam identidade registral, precisão por endereço ou cobertura nacional.

[Desenho do produto](../../produtos/busca-matricula-localizacao.md) inclui jornadas, matriz
de paridade, estados, semântica espacial, paginação, segurança/custos e acervo. Revisão
Astra solicitada pelo usuário apontou condições antes da implementação, incorporadas ao
desenho: contrato de acesso visitante por host, geocoder de candidatos separado do resolver
existente, fronteiras/geometrias inválidas, volume/continuação, mobile, orçamento concorrente
e compartilhamento condicionado a ACL/retenção.

Evidências em `assets-privados/onr-localizacao-desenho-20261016/`: inventário sanitizado,
extratos de controles/scripts, `prototipo.html` e capturas/validação visual. Protótipo com
mapa esquemático e referências fictícias; nenhuma chamada externa de imóveis. Rascunho
operacional iniciado nesta sessão retirado somente dos próprios caminhos/trechos; rotas
da feature não publicadas, nenhum gate/cache de produção alterado. Custo externo R$ 0,
sem solver, revenda, geocoding pago, pesquisa prévia, protocolo ou emissão.

Rechecagem Astra: sem bloqueios de desenho para avançar D0 → D1, condicionada ao registro
visual agora concluído. Chromium: 16 cenários × 1440/390/320 px × claro/escuro, sem
overflow, erro JS ou rede externa; ajustes finais de barra/entradas mobile e confirmação
do modal conferidos nas quatro combinações mobile/tema. Capturas inspecionadas nos dois
temas; JSONs de validação preservados. Aprovação do desenho não libera implementação
operacional/publicação: acesso visitante, licenças e contratos ainda dependem de D1.


## 2026-10-16 — D1 do mapa por localização: acesso comercial restrito

Felipe autorizou seguir à homologação após a revisão Astra. Foram lidos os documentos
públicos específicos da origem, código público do gerenciador de credencial e configuração
do Laravel em modo somente leitura. A página de termos incorpora um PDF de 24 páginas,
embora o HTML mostre aviso genérico de manutenção. PDF preservado com hash no manifesto
privado; não foi interpretado o aviso como ausência de documento.

Resultado da porta de acesso: **restrito**, conforme [contrato e solicitação preparada](mapa-localizacao.md#d1--decisão-de-acesso-em-16102026).
Termo específico: §5/p.8 (soluções de terceiros), §6.2(d)/p.11 (automação de coleta) e
§8(II/IV)/p.22 (uso comercial e base de dados). Nenhuma autorização específica desse
mapa identificada nos contratos locais revisados. Não executar novos probes automatizados
de imóveis nem renovação de token até acesso permitido; não muda pesquisa prévia,
visualização ou inteiro teor existentes. Nenhuma solicitação enviada à ONR.

Quatro schemas D0 reanalisados **localmente**: RIB/transferências usam objectid; SIGEF/SNCI
usam fid; os quatro declaram máximo 2000 e suporte a paginação, ordenação e distância.
Isso não prova páginas/raio/casos positivos/negativos reais: seguem não homologados.
Rotas propostas de mapa/imóveis não existem no runtime; fonte legada permanece não pronta.
Código público informa renovação preventiva 7h e validade 8h; tempos não testados.

Mapas ativos com presença de chaves web/servidor conferida, sem exibir valores; teto
config R$0 e teto operacional efetivo R$50. O desenho precisa respeitar Google Geocoding
com mapa compatível e política de cache; SKUs interativas/controle concorrente não estão
cobertas automaticamente pelo ledger atual. Opções/custos e fontes oficiais registrados
no [produto](../../produtos/busca-matricula-localizacao.md#d1--geocodificação-mapas-e-decisão-de-fornecedor).

Evidências: `assets-privados/onr-localizacao-d1-20261016/manifesto-d1.json`, PDFs de termos
e privacidade, textos extraídos, capacidades do snapshot D0 e runtime sanitizado.
Custo externo R$0, zero consultas novas de feições, geocoding pago, solver, emissão,
pesquisa prévia ou alteração de código operacional/configuração/gates. D1 parcial: não
libera implementação ou publicação.


## 2026-10-16 — autorização informada e restrição de gasto do mapa

Felipe informou que há autorização ONR e pediu não gastar saldo ainda. Registro da
informação do responsável; não foi solicitada novamente a autorização nem afirmada
verificação de documento/credencial específica. Pendência é técnica: acesso público
autorizado versus API com credenciais próprias, autenticação/renovação, limites e custo
das operações. Pergunta sobre modalidade encaminhada ao usuário sem pedir tokens/senhas.

Verificação somente local: Google web/servidor/assinatura e base do RPA ONR presentes,
sem revelar valores; nenhuma configuração específica de API geográfica identificada
nos contratos e nomes de variáveis revisados. Fonte legada continua InfoSimples/CAR;
conector/controller/rotas por localização não implementados. A base do robô dos demais
serviços não comprova acesso geográfico. Nenhuma chamada externa ou alteração operacional.

Custo R$0, zero consumo de saldo do cliente/provedor, solver, emissão, geocoding, tiles
ou Street View. Mesmo chamadas dentro de possível franquia ficam fora desta autorização
até comprovar custo zero. Testes locais/fixtures continuam possíveis.

## 2026-10-16 — nova integração do mapa público/autenticado: contratos e provas gratuitas

Felipe confirmou modalidade pública/autenticada, autorização já existente e que a busca por
localização será uma nova integração ONR. Manteve a instrução de **não gastar saldo**.
Mapeamento sem alterar código operacional, catálogo vendido, gates, sessão ou emissão.

Leituras de HTML/scripts/metadados do mapa público, sem conta RI Digital: oito schemas
prioritários responderam com o acesso visitante publicado na página; sete retornaram 499
sem token, transferências históricas não exigiu token nesse teste. Campos/tipos/IDs e
capacidades declaradas registrados por camada. Transferências jul/2025 tem `matricula,cnm,cns`
e máximo 1.000; pontos de cartórios **não têm CNS/nome**, apenas identificadores, dependendo
de ficha AJAX. Competência tem CNS/cartório, sem comprovar registro histórico ou ordinal RI.

Prova ativa limitada a **17 consultas gratuitas** ao `FeatureServer/0/query`, POST visitante:

- RIB público (`nivel_acesso=1`), transferências históricas, SIGEF e SNCI: primeira página
  de duas feições no limite de Campinas; busca do ponto interior calculado da própria
  feição (ou mesmo ponto de transferência com raio de 50 m); segunda página com offset 2
  e ordenação pelo ID correto; controle vazio no oceano `(-30,-20)`. Quatro chamadas por camada.
- As quatro feições-semente foram reencontradas. IDs da segunda página distintos da primeira;
  primeiras páginas truncadas como esperado. Transferências no raio truncou ao limite cinco:
  amostra, sem alegação de ordenar globalmente por proximidade. Geometrias do recorte vieram
  em EPSG:4326. Quatro controles vazios sem erro de origem.
- Uma consulta de competência no ponto `(-47.0608,-22.9056)`, Campinas, respondeu uma
  circunscrição. Não é correspondência de CNS com ordinal para pedido.

**Limite da prova:** casos derivados das próprias feições públicas, sem imóvel/endereço
independentemente conhecido. Não mede acerto por lote, atualização registral, precisão de
geocoder, porcentagem de cobertura, fronteiras/buracos ou snapshot estável entre páginas.
Não houve consulta espacial das outras quatro camadas, renovação de token ou login SIG-RI.
GET da entrada “Entrar” retornou 200/título do mapa sem formulário identificável; não prova
autenticação nem compartilhamento de sessão com RI Digital. Tokens ficaram só em memória.

Frontend mapeado sem execução dos AJAX protegidos: filtros UF/IBGE/CNS, busca complementar
CNM, dados de RIB/cartório/transferências, validação de IDs e renovação. Ações de filtros,
CNM e RIB/cartório usam `recaptchaToken` no código; captcha não foi acionado. Trecho de
`consultaDadosSigef` está comentado, não conta como contrato ativo. URLs de documento não
foram seguidas. Nenhum pressuposto de sessão autenticada ou bypass pela credencial visitante.

Reuso de providers/RPA/cotação/pedido/geocoder/egresso/conta e gaps de observabilidade,
controle de custo, SPA, normalização e persistência registrados nos [pacotes I1–I7](../../produtos/busca-matricula-localizacao.md#mapa-de-implementação--integração-nova-públicaautenticada).
Matriz de implementação mantém 672 configurações/670 endpoints; nove configurações correspondem
aos oito schemas medidos por haver alias SIGEF. Capacidades não provadas continuam desabilitadas.

Evidências privadas: `assets-privados/onr-mapeamento-implementacao-20261016/`, com metadados,
`contratos-front-extratos.json`, `entrada-autenticada.json`, `provas-publicas-resumo.json`,
amostras restritas, `matriz-implementacao-camadas.json` e hashes em `manifesto.json`.
Custo externo **R$0**; sem débito no saldo cliente/provedor, InfoSimples, solver, pesquisa
prévia, pedido/documento, Google, tiles ou Street View. Integração não implementada/publicada.

Revisão Astra deste mapeamento: aprovado iniciar I1/I2 com gate fechado e sem gasto,
sem aprovação de piloto/publicação. Parecer local incorporado ao produto: associação técnica
provider/slug separada de objetos `Fonte`, seeder explícito de status, identidade opaca de
observação sem CPF/CNPJ, deduplicação de páginas, bloqueio antes da rede e contexto de
métricas limpo/isolado. Nenhuma chamada externa adicional nessa revisão.

## 2026-10-17 — retomada do inteiro teor com Astra, sem emissão paga

Por determinação do Felipe, ele fará a única emissão pela API depois de o caminho estar pronto.
Nenhum pedido pago, solver, teste de WhatsApp/e-mail ou chamada InfoSimples foi executado nesta revisão.

Revisão Astra/implementação: intenção UUID antes do ato; protocolo de cada resposta persistido
antes de evidência/segundo POST; segundo POST reconfere imóvel/tipo/valor; CNM16 preservado;
reconciliação pela mesma intenção, não por CNS/dia; agenda/contador persistidos e sweep recuperando
intenção/contabilidade; limite transacional sem fallback; custo sem medição explicitamente estimado;
registro comercial idempotente e PDF/SHA-256/validador obrigatórios. Dois canais usam o mesmo motor.

Validação local: **140 testes PHP / 626 asserções aprovados** (pedido/conferência inteiro teor,
API e sistema até PDF, regressões da visualização) em `oficialdata_test_inteiro_teor`, com rede simulada.
Pint nos 13 arquivos da tarefa aprovado. Suíte ampliada: 428 aprovados, um skip e cinco falhas;
quatro expectativas de preço antigas (CND Federal/CNDT/piloto da Prévia), e uma herança do gate
operacional de matrícula. Isolando os gates no XML temporário, as 140 regressões relacionadas
ficaram verdes. Preços comerciais não foram alterados para satisfazer essas expectativas.
Node: revisão Astra e suítes RI Digital com 190 casos (incluindo os dois testes adicionais do
postback), sem ato real. A imagem publicada executará novamente os testes no Node da produção.

Prévia da documentação com dados sintéticos em Chromium, 1440/390 px × claro/escuro: parâmetro de
finalidade, aviso de pedido incerto e aba de resposta conferidos, sem overflow/erro JS. Capturas e
medidas em `/tmp/onr-inteiro-teor-visual/`. Não autenticou conta de cliente.

Cotação gratuita: snapshot de 3.369 municípios comparado (2.944 valores positivos em 25/09),
menor por UF recotado na tabela pública; Jaraguá do Sul/SC 1º RI atualizou R$33,82 → **R$34,65**,
4 horas úteis. Nova varredura gratuita dos municípios em andamento; arquivos temporários
`/tmp/onr-inteiro-teor-cotacoes-parte-{0,1,2}.jsonl` no app, sem regravar snapshot de produção.
Matrícula **96442**, **ofício01**, publicada pela Caixa no imóvel8787709370206:
https://venda-imoveis.caixa.gov.br/sistema/detalhe-imovel.asp?hdnOrigem=index&hdnimovel=8787709370206
Isso identifica um alvo público, não prova vigência, emissão ou funcionamento no ONR.

Pendências: publicação/gates/preparo gratuito; depois acompanhar o pedido único do Felipe até o
PDF. Reserva do imóvel não caduca automaticamente e exige conciliação/liberação humana para recompra.
Custo estimado no ledger exige conciliação humana posterior. Segundo clique pago e entrega real
não foram homologados por estes testes. **Custo externo desta revisão: R$0.**

Complemento antes da publicação: restrição administrativa também no sistema, antes da intenção/HTTP,
para reservar o piloto à emissão do Felipe. 28 testes / 184 asserções de pedido + API/sistema verdes
após essa trava. Build da imagem `rpa-20261017-onr-zc-amd64`, fonte `ac12744e`, executou **224 testes
Node**, todos aprovados (inclui os testes adicionais da imagem base).

## 2026-10-17 — piloto publicado e comparação completa, sem emissão

- Imagem `felipedaige/oficialdata:rpa-20261017-onr-zc-amd64` construída de `ac12744e`; build
  executou 224 testes Node, zero falhas. Somente o nó ONR foi recriado, ocioso e saudável.
- Gates Laravel/Node ligados; limite global1 e `CONSULTAS_REGISTRADORES_CERTIDAO_SOMENTE_ADMIN=true`
  conferidos em app, workers1–3, worker-api e scheduler. Workers reciclados graciosamente. Qualquer
  administrador pode usar o slot, não apenas Felipe; API permanece fechada ao José até prova real.
- Regresso final: **145 testes PHP / 639 asserções**, banco exclusivo, todos verdes. Revisão final
  Astra sem bloqueador para entregar o payload; preparo e simulações não provam emissão real.
- Preparo gratuito real às 19:03 BRT: matrícula96442, Jaraguá do Sul/SC 1º RI, R$34,65,
  CNS107920, saldo175,64, crédito disponível. UUID novo `AUSENTE`, nenhuma intenção criada.
- A comparação completa encontrou menor preço em SC: **R$34,37**. Alvo vigente para Felipe:
  **matrícula28651, 1º RI de Lages/SC**, publicada pela
  [Caixa](https://venda-imoveis.caixa.gov.br/sistema/detalhe-imovel.asp?hdnOrigem=index&hdnimovel=8444435635787).
  Preparo gratuito às 19:08 BRT: SUCESSO, CNS104885, emolumento34,37, saldo175,64, crédito disponível,
  pedido permitido e **zero intenções próprias**. Não acionou `/pedido`.
- Controller real de orçamento com contexto administrativo injetado neste processo, sem criar/revelar
  token: HTTP200, disponível, total R$34,37 para a conta administrativa consultada, `billable=false`.
  Contagens de lotes, pedidos, custos e saldo iguais antes/depois. Essa checagem não exercita
  autenticação HTTP; o teste HTTP completo com Bearer é simulado no banco exclusivo.
- Recotação pela [tabela pública](https://ridigital.org.br/ConsultaTaxas/frmConsultaTaxas.aspx),
  em cache isolado em memória: **3.669 ofícios do catálogo local em 3.369 municípios**, 3.215 preços
  positivos, 454 sem valor confirmado, zero duplicatas. Inclui os 300 outros ofícios das cidades com
  mais de um. Menor valor34,37; nulos não são gratuitos. Não mede todas as serventias brasileiras,
  vigência da matrícula nem entrega. Snapshot comercial não foi regravado.
- Provas/planilha: `assets-privados/onr/inteiro-teor-20261017/{cotacoes.json,cotacoes.csv}`,
  `onr-preparo-inteiro-teor-publico-lages.json`, `onr-orcamento-inteiro-teor-admin-lages.json` e
  `testes-php.log`. [Payload e acompanhamento](pedido-proprio-certidao-plano.md#contrato-vigente-da-retomada--17102026).

Pendente somente a emissão que o Felipe fará e a prova de protocolo → emissão → PDF do MESMO pedido.
Sem chamada InfoSimples, solver ou pedido pago nesta retomada. **Custo externo: R$0.**

## 2026-10-17 — mapa por localização: conector e núcleo espacial com gate fechado

Retomada de I1/I2 após pedido do Felipe; reaproveitado o início local ainda não versionado.
Nenhuma chamada real à origem nesta etapa. Fixtures fictícias e `Http::preventStrayRequests()`;
filas/notificações simuladas nos testes de integração, banco exclusivo `oficialdata_test`.

- `OnrMapaProvider` e `Consultas/Onr/Mapa/`: hosts fixos, POST de leitura, token visitante
  criptografado sob lock, uma releitura pública em 498/499, falhas classificadas sem corpo/segredo.
  Filtro RIB público em entrada/saída; recusa de proxy pago, redirect, excesso de bytes/feições,
  entrada inválida e operação não homologada. Prazo de rede compartilhado de até 25 s por operação.
- Catálogo de oito camadas; ponto/área/continuação nas quatro medidas e somente ponto na
  competência. Identificadores, fichas protegidas e demais capacidades permanecem bloqueados.
  Normalização distingue proximidade, perímetro, fronteira, buraco, multipolígono e geometria inválida;
  referência literal preservada, CNM interpretado sem afirmar autenticidade ou propriedade.
- Paginação explícita: cursores opacos/criptografados por conta, ator, contrato e expiração;
  replay local, deduplicação entre páginas, parcialidade acumulada e máximo compartilhado
  de 200 feições lidas por consulta, inclusive ramificações. Sem snapshot estável prometido.
- Associação técnica no registry/seeder, health/cooldown antes da rede, identidade opaca
  íntegra e contexto próprio de custo/tempo. Nenhuma fonte PF/PJ adicionada, débito ou emissão.
- Pest: **154 testes / 742 asserções aprovados**, somando `tests/Unit/Consultas/Onr`,
  `tests/Feature/Onr`, `ProviderObservadoTest`, `FonteSaudeServiceTest` e `EgressoTest`.
  Pint: **22 arquivos aprovados**. Sem alteração de UI nesta etapa.
- Runtime de produção lido sem mutação: `onr_mapa.ativo=false`, zero rotas
  `app/imoveis/mapa`, fonte legada `onr_mapa_registro` continua `infosimples`.

**Custo externo R$0.** Sem Google/geocoding, tiles, Street View, solver, revenda, conta RI Digital,
pedido, documento, mensagem ou mudança de gate/cache operacional. Fixtures não homologam endereço,
renovação real de sessão ou imóvel urbano/rural independente. I2 de campo e I3–I7 continuam pendentes.

## 2026-10-18 — API inteiro teor sem header obrigatório, sem emissão

Por solicitação do Felipe, `Idempotency-Key` tornou-se opcional no inteiro teor e na CNDT.
Mesmo corpo/conta/endpoint por24 h usa identificador HMAC privado e resposta existente; chave
explícita ainda permite pedido novo. Renovação de chave vencida é condicional atômica. Piloto1,
admin, intenção do robô e conferência preservados. 33 testes/222 asserções verdes, com rede
simulada e banco exclusivo, incluindo débito/lote únicos e entrega do PDF simulado sem header.
Nenhuma emissão, chamada à InfoSimples, captcha ou cobrança real: R$0.

## 2026-10-18 — proteção interna global e exemplos simples

Aplicada a todas as consultas, incluindo Prévia/Visualização, a dispensa de chave externa:
token+dados, HMAC privado por corpo/conta/endpoint, janela24 h e replay sem novo débito/leitura.
Header explícito continua compatível. Travas do robô e piloto/admin intactos.
47 testes/470 asserções focados aprovados; Node e Postman sem rede. Suíte API ampliada:301
aprovados,1 skip e3 falhas antigas de preços (CND Federal/CNDT/piso), sem mudar valores comerciais.
Chromium:6 páginas ×1440/390 px ×claro/escuro,24 cenas, abas Node/PHP e alternância real de tema;
sem overflow/erroJS. OpenAPI real via GET confirmou as3 consultas públicas com header opcional.
Pesquisa de padrões oficiais e contrato em `docs/plataforma/api/padrao-de-implementacao.md` §3.2.
Nenhuma emissão, captcha, mensagem ou chamada paga. Custo externo R$0; prova real do inteiro teor
continua dependente da emissão única pelo Felipe.

## 2026-10-18 — nova consulta por POST, sem replay automático por alvo

Após esclarecimento do Felipe, retirada a identificação automática por corpo da API. POST sem
header opcional cria novo lote; GET acompanha o existente. Registros `auto:` antigos ignorados.
Só header explícito mantém replay do aceite; travas internas do robô e piloto1/admin preservados.
Validação sem rede real:44 testes/539 asserções mais3/22 da Pesquisa Prévia, Node/Postman e Pint;
24 cenas Chromium em6 páginas,1440/390 px ×claro/escuro, com alternância real, sem overflow/erroJS.
Inteiro teor API/sistema simulado até PDF, com acompanhamento sem novo débito/ato. Custo R$0;
nenhuma emissão, captcha ou chamada paga. Emissão real continua exclusivamente com o Felipe.

## 2026-10-18 — revisão da documentação para o primeiro teste do Felipe

Corrigida no roteiro `pedido-proprio-certidao-plano.md` a instrução antiga de replay automático
por corpo/24 h. Roteiro vigente inclui links das docs/tokens, escopo, GET de introspecção, orçamento,
POST único, acompanhamento e PDF; API README e memória ONR apontam para a seção revisada.
Leitura do app confirmou rotas de orçamento/consulta, protocolo próprio ligado, admin, limite1
e zero intenções próprias contabilizadas. GETs públicos de docs/guia responderam200; área da conta
redireciona ao login. Nenhum token consultado/criado, nenhum POST, captcha ou emissão paga: R$0.

## 2026-10-18 — inteiro teor próprio:30 s e medição até o PDF

Felipe substituiu o backoff crescente por30 segundos corridos, inclusive fim de semana e sem
e-mail. Delay na fila e sweep de recuperação com claim atômico; fonte usa limite por data
(mínimo1262 min úteis ou3× prazo cotado), sem esgotar29 tentativas em14,5 min.
Registrado protocolo confirmado uma vez, última conferência sem PDF e primeiro PDF validado;
`medicao_entrega` no GET final expõe durações observadas. Não equivale à hora de emissão no ONR:
fila, leitura e intervalo somam espera. Ausência de timestamp legado conserva duração `null`.
136 testes/669 asserções no banco exclusivo, com HTTP/filas/notificações simulados; nenhum ato
pago repetido. Pint13 arquivos e Chromium8 cenas (painel/docs,1440/390 px, claro/escuro com toggle).
Na revisão visual, corrigidas mensagem indevida de última conferência e cores da etapa atual.
Produção: sinal de restart gracioso dos workers, renovação do ciclo do scheduler e ticks reais
de30 s observados; documento público por GET já informa intervalo/medição. Gates admin/piloto1
preservados e zero intenções próprias na leitura. Nenhum token criado, emissão, captcha ou chamada
paga nesta tarefa: R$0. O primeiro pedido real continua exclusivamente com o Felipe.

Complemento18/10 — Condição redundante do texto de conferências simplificada por trecho;
Pint do presenter e os2 cenários de painel próprio/revenda aprovados, sem mudança de comportamento.

## 2026-10-18 — primeiro pedido real do Felipe, lote989, ainda em aberto

Felipe informou pedido às01:48 e solicitou conferir progresso. Registro local correspondente:
API lote989 criado05:48:00 UTC =02:48:00 BRT; pedido107 criado02:48:03, matrícula28651,
1º RI Lages/SC, CNS104885. Diferença de uma hora em relação ao horário informado preservada,
sem atribuir causa. Timestamp de confirmação02:48:09 BRT; protocolo `P26100527194D`.
Evidência do nó: emolumento cotado/debitado R$34,37, saldo antes R$175,64/depois R$141,27,
`debito_divergente=false`. Emissão solicitada pelo próprio Felipe, não pela auditoria.
Às04:50:40 BRT: estado processando,206 conferências,zero tentativas técnicas, próxima04:51:10;
sem PDF, reconciliação concluída, sem intervenção humana pendente. Lote concluído refere-se
à aceitação assíncrona e não à emissão do documento.
Leitura gratuita direta de `/onr/certidao/listagem` concluída04:51:26 BRT confirmou mesmo
protocolo e cartório; item `S26100551966D`, `status_origem=Em Aberto`, sem anexo/candidatos.
Nenhum pedido novo, e-mail, captcha ou ato pago nesta verificação: custo incremental R$0.
Homologação e medição final até PDF continuam pendentes; número do protocolo não foi inferido
pela data aparente contida nele.

## 2026-10-18 — trilha administrativa do pedido989 sem conclusão prematura

Usuário apontou concluído na trilha durante processamento. Conferida por leitura a causa:
`consulta_lotes.status=concluido` significa encerramento da etapa de protocolo, não PDF entregue.
Trilha passa a combinar estado por pedido/alvo/fonte (chaves comercial/direta) com o bloco legado:
exibe Aguardando emissão, inclui filtro/desfecho e só volta ao resultado final após entrega.
Pedido989 confirmou cabeçalho Aguardando emissão e1 fonte `em_emissao`, sem modificar o lote,
débito ou agenda. Tempo curto identificado como envio. Nenhuma emissão ou chamada paga: R$0.
59 testes/263 asserções da trilha aprovados em execução sequencial, Pint e4 cenas Chromium
desktop/celular claro/escuro. Primeira rodada teve interferência entre execuções no banco de
testes; repetição isolada passou integralmente. Render do pedido989 anonimizado e rede bloqueada.

## 2026-10-18 — pesquisa do prazo e validação da espera sem emissão

**Escopo:** pesquisa pública e leitura local, sem emitir pedido, pagar emolumento, usar solver
ou chamar os provedores. Custo incremental R$ 0. Pedido vigente 107/lote 989 apenas lido.

Fontes primárias verificadas:

- [Manual RI Digital v3.0](https://ridigital.org.br/Downloads/SAEC_CertidaoDigital.pdf),
  revisão de 09/06/2026, formulário das pp. 11–12: exemplo de inteiro teor com prazo de 4h úteis.
  Link antigo `Downloads/manuais2021/SAEC_CertidaoDigital.pdf` redirecionou ao portal;
  a pesquisa localizou o PDF atual em `Downloads/SAEC_CertidaoDigital.pdf`.
- [Termos v1.4](https://ridigital.org.br/Auth/frmTermosAcessoUnico.aspx?AspxAutoDetectCookieSupport=1),
  seção IV: horas úteis são as regulamentares do expediente da serventia; seção VI remete aos
  prazos legais/estaduais aplicáveis. Não comprova um teto de 4h para todas as modalidades.
- [RIB-SC, 1º RI de Lages](https://ribsc.org.br/serventias/1o-registro-de-imoveis-de-lages/):
  página não informa expediente próprio da serventia; o horário do rodapé é da associação em
  Florianópolis. Diretórios secundários encontrados divergiram (com/sem intervalo); não usados
  para alterar a agenda. Calendário local continua não homologado.

Leitura de produção: `alvo_contexto.prazo_minutos=240`; previsão persistida
`2026-10-19T16:00:00+00:00` = 19/10 às 13h BRT. O novo presenter confirma emissão pendente,
abertura de referência às 9h e prazo útil. Janela efetiva: seg–sex, 9h–16h, Brasília,
com feriados nacionais/móveis e lista extra vazia. Não equivale a calendário por serventia.

Correção: execução atrasada da conferência paga agora revalida a janela antes da chamada,
retornando à próxima abertura sem consumir tentativa. Leitura própria de 30s continua fora do
expediente por exceção explícita; pedido aceito no portal e persistência de PDF não são bloqueados.
Testes simulam domingo, antes da abertura, após fechamento e feriado seguido de fim de semana;
nenhuma chamada externa nesses cenários. A tela usa o mesmo prazo sem exigir permanência na aba.
Evidências de UI e relatório em `assets-privados/espera-assincrona-20261018/validacao/`;
descrição da cobertura e dos limites no [produto](../../produtos/consulta-cnpj/README.md#fila-fora-do-expediente-e-limites-da-validação).

## 2026-10-19 — inteiro teor próprio E2E entregue, lote989/pedido107

Felipe informou chegada pela API e perguntou sobre avisar José. Verificação somente leitura:
pedido107, protocolo `P26100527194D`, matrícula28651/Lages1º RI/SC, baixada em19/10 às09:20:58
BRT; blocos comercial/direto SUCESSO, erro nulo,2991 conferências,zero tentativas técnicas.
PDF2.747.510 bytes, cabeçalho%PDF, validador `LV2CD-PQM4P-27WCK-4QJD4`, SHA-256
`250711d987b7d21c99dfb1d90d091c70ae045031743be1c1a462614fd33e3c91`.
Ledger do lote: só emolumento ridigital R$34,37, sucesso; nenhuma InfoSimples.
Último sem PDF09:20:17 BRT, PDF validado09:20:58, intervalo30 s;109969,513 s desde protocolo
confirmado e109975,513 s desde início. Inclui domingo; não é tempo útil nem instante exato de
emissão. Fila, leitura/validação e intervalo entram no observado.

Logs da conta1 em19/10: acompanhamento HTTP200 às10:05:28 BRT e download HTTP200 às10:05:42.
Logger não inclui protocolo; atribuição dessas duas chamadas ao989 não comprovada só pelo log.
Para o989, controllers reais chamados em processo com conta e objeto de token existente, sem
decifrar credencial e com rede bloqueada: HTTP/code200, URL de documento e download200
application/pdf. Revalida estado/caminho de leitura, sem nova passagem HTTP por autenticação.
Trilha admin concluída. Não foi feita nova validação criptográfica independente da assinatura.

Gate: API somenteAdmin=true, emissão somente_admin=true, limite1/pedidos1. Conta86 pertence
aoJosé, acesso geral sem bloqueio, token16 com consultas:todas, mas abertaPara(inteiro_teor)=false.
Falta liberação antes de anunciar uso ao cliente. Nenhum portão alterado, token criado/revelado
ou mensagem enviada. Custo incremental R$0; R$34,37 foi a emissão única do Felipe. Prova real
limitada ao cartório/alvo, sem homologação universal ou promessa de entrega24/7.

## 2026-10-19 — recarga de R$ 75 e saldo de R$ 216,27 conferido no portal

Felipe informou depósito adicional de R$ 75 e saldo atual de R$ 216,27 na ONR (RI Digital), autorizando atualização no sistema. Leitura gratuita do portal via `SaldoOnr::noPortal(true, 45)` confirmou conta `pj-a1`, saldo total **R$ 216,27** e reserva **R$ 0,00** (leitura às 11h42min BRT, HTTP 200).
`SaldoProvedorService::registrarMarco` criou `provedor_saldos` **#18**, tipo `recarga`, saldo total R$ 216,27, divergência R$ 150,00 (referente aos R$ 75 informados somados a ajuste de créditos do portal pós-marco #16), operador administrativo #1 (Felipe) e observação da recarga. O painel `/app/admin/provedores` e `CaixaOnr` passam a operar com saldo R$ 216,27, `baixo=false`. Zero custo com solver ou chamadas pagas nesta conferência.

## 2026-10-19 — reconferência do acesso do José às12:28 BRT

Leitura local de configuração e catálogo, sem pedido nem chamada externa: especificação
`integravel=true`, `somenteAdmin=false`, `abertaPara(conta86)=true`. Substitui o diagnóstico
anterior do gate do catálogo. O motor da emissão ainda mantém `somente_admin=true` e
`limite_pedidos=1`, consumido pelo piloto; abrir o catálogo não comprova liberação do ato.
Nenhum gate alterado por esta verificação, nem mensagem enviada. Custo incremental R$0.

## 2026-10-19 — emissão aberta para José e demais contas habilitadas

Felipe autorizou retirar os bloqueios do piloto para todos os usuários da API. Especificação
beta integrável; configuração e fallback sem limite total por padrão. Em produção,
`CONSULTAS_REGISTRADORES_CERTIDAO_SOMENTE_ADMIN=false` e
`CONSULTAS_REGISTRADORES_CERTIDAO_LIMITE_PEDIDOS=-1`. Protocolo próprio e portão do robô ligados;
liberação manual geral da API continua ativa. Sem plano pago/depósito mínimo para acesso;
titular emite tokens após habilitação administrativa. Cobrança/saldo e limites de uso mantidos.

`config:cache` aplicado em app, workers1/2/3, worker-api e scheduler; `queue:restart` gracioso,
com quatro novos PIDs confirmados. Leitura de configuração nesses seis containers confirmou
`somente_admin=false`, `limite_pedidos=-1`, protocolo=true e liberação manual=true;
ambiente do robô ONR com pedido permitido=true. Nenhum restart do navegador/robô.

Às12:41:11 BRT, leitura local da conta86: sem bloqueio geral ou suspensão, catálogo aberto,
token `consultas:todas` existente/válido, `EscoposApi::permite(inteiro_teor)=true`, rota presente,
fonte efetiva `registradores_certidao_direta` liberada. Continua apenas1 pedido próprio, o107.
Não houve nova autenticação HTTP com a credencial do José, nem leitura de seu texto em claro.

Validação no banco exclusivo `oficialdata_test_inteiro_teor`:23 testes/619 asserções para
catálogo/preços/token e E2E simulado, incluindo PDF por API e sistema para admin/usuário comum
e dois pedidos distintos após o primeiro. Regressão de pedido próprio, caixa, acesso manual
e idempotência:61 testes/268 asserções. Total84 testes/887 asserções; Pint aprovado em7 arquivos.
Transporte externo simulado nos testes de emissão; nenhuma emissão adicional ou mensagem.
Custo incremental R$0. Prova real continua sendo pedido107/lote989, sem SLA universal de emissão.

## 2026-10-19 — documentação e memória consolidadas após abertura

A pedido do Felipe, estado vigente explicitado no README ONR, catálogo local/índice de fontes,
contratos dos robôs/portal e ponteiro da camada RPA. Memória local de agentes em AGENTS.md e
CLAUDE.md aponta à autoridade ONR: inteiro teor próprio funciona E2E e está disponível no sistema
e na API aos usuários elegíveis, sem piloto restrito a admin. Mantida a habilitação manual geral
da API. Textos históricos de emissão pela InfoSimples/piloto1 identificados ou substituídos.

Reconferência local às12:51:53 BRT: protocolo próprio=true, somente_admin=false, limite=-1,
liberação_manual_api=true, conta86/token existente permitidos e direta selecionada. Nenhuma
emissão nova, leitura da credencial ou chamada externa; custo incremental R$0. Prova real
permanece pedido107/lote989, e os84 testes/887 asserções pertencem à rodada de liberação anterior.


## 2026-10-20 — 3 atos pagos disparados pela SUÍTE DE TESTES (sem lote em produção)

Felipe recebeu e-mails do ONR e não achou nada na trilha (`/app/admin/consultas`), nem API nem tela.
A trilha estava certa: os pedidos nunca existiram no banco de produção. Saíram do `app-test`, que
monta o `.env` de produção (mesmo `RPA_TOKEN`, `RPA_ONR_BASE_URL=http://rpa-onr:3000`) na rede do
`rpa-onr`. Um teste que só falseava a InfoSimples (fixture Taquaritinga/SP 1º RI, emolumento
mockado R$ 76,98, `SemSaldoMudoTest` e afins) seguiu o caminho próprio, ligado desde 19/10, e o robô
de produção aceitou o token real. Rajada das 07:28–07:41 BRT, antes do `5e186a6c` (07:45); o "401"
citado naquele commit não vale para essas chamadas: o token do app-test ERA o de produção.

Prova no estado durável do robô (`/estado/onr/{certidao,vm}/pedidos/*.json`), sem par em
`cartorio_documentos_pedidos`, `consulta_lotes` ou `provedor_custos`:

| Hora BRT | Ato | Alvo | Protocolo | Emolumento | Saldo ONR depois |
|---|---|---|---|---|---|
| 07:34:29 | inteiro teor | Taquaritinga/SP 1º RI, mat. 21916 | P26100582834D | R$ 76,98 | R$ 139,29 |
| 07:35:12 | visualização | mesma matrícula | VM031395802 | R$ 23,08 | R$ 116,21 |
| 07:40:24 | inteiro teor | Taquaritinga/SP 1º RI, mat. 30000 | P26100582897D | R$ 76,98 | R$ 39,23 |

Total **R$ 177,04** fora do ledger: o saldo derivado `ridigital` não sabe deles. Outros 9 `vm-pedido`
e 7 `certidao/preparar` da mesma rajada pararam na reserva por imóvel ou em `LAYOUT_DESCONHECIDO`,
sem ato. Os atos anteriores com `PROTOCOLADO` no disco do robô (14–18/10) têm par no banco.

Correção: `tests/TestCase.php` troca `rpa.token` por um falso não vazio em todo teste (o robô de
produção responde `401` antes de qualquer rota), com `tests/Feature/SuiteNaoFalaComProducaoTest.php`.
~~Pendente de decisão do Felipe: pedir cancelamento/estorno ao ONR ou baixar os documentos.~~
Decidido em 20/10: sem estorno (ver abaixo).

Causa identificada 20/10 ~12h20 BRT (sessão do monitor de fontes): a rajada é a corrida "B" do A/B
que validou o baseline `rpa.onr.base_url = ''` do `5e186a6c`. Para medir o efeito, o baseline do
`tests/Pest.php` foi desligado de propósito das 07:27 às 07:41 e 73 arquivos rodaram
(`SemSaldoMudoTest`, `RiDigital*` e outros), com o `.env` de produção. Erro de método: o A/B não
deveria ter religado o caminho de produção. Conferido só por leitura: no `rpa-1` houve apenas 4
chamadas `/onr/` com token inválido (`401`) às 07:19, sem ato; no `rpa-onr`, nenhum ato fora destes 3.

Decisão do Felipe, 20/10 ~17h50 BRT: **sem pedido de estorno** — não há o que pedir. Os termos do RI
Digital (`ridigital.org.br/Auth/frmTermosAcesso.aspx`, lidos nesse dia) dizem que a Visualização de
Matrícula "é definitiva e irreversível, não havendo devolução de créditos em caso de erro na
solicitação" (Seção VIII) e que, emitida a certidão, não é possível "cancelar o pedido" nem "solicitar
reembolso dos valores pagos" (Seção VI). Reembolso só existe para Pesquisa Prévia com divergência do
cartório (Seção X) e para crédito comprado e não usado (Seção V.3). Pendência encerrada.

Complemento 20/10 ~10h BRT, com OK do Felipe: os 3 atos entraram no ledger `provedor_custos` (#2477–#2479,
`origem = teste`, sem lote/conta, `created_at` do protocolo) e aparecem na trilha como SEM CLIENTE.

Causa exata (conferida no transcript da sessão `2ac34c04`, a do commit `5e186a6c`): às 07:27:33 a sessão
trocou a guarda `rpa.onr.base_url` de `tests/Pest.php` por `null` para um A/B "com e sem" e rodou 73 arquivos
de Advocacia/Api/Consultas até 07:41. A rajada no robô é exatamente essa janela. Não foi pedido do Felipe.


## 2026-10-20 — justificativa do orçamento, validação sem ato pago

Metadados aditivos da API: motivo e texto do preço, piso do canal e fotografia da cota sem
reserva. Regressões com origem simulada cobrem emolumento puro dentro da cota, emolumento
com serviço, condição ao custo/piso e preço fixo negociado, conservando os valores anteriores.
Nenhum protocolo, emissão, solver, débito ou chamada ao robô foi realizado nesta validação.
Contrato e testes em [API](../../plataforma/api/README.md#justificativa-do-orçamento-e-situação-da-cota--20102026).

## 2026-10-30 — localizador de serventias e endereçamento por CNS/CNM, R$ 0

Implementação do [localizador](localizador-serventias.md) concluída **sem uma única chamada paga**.
Não houve protocolo, emissão, cotação na origem, solver, débito de emolumento nem acesso ao robô do
ONR. Esta entrada não é homologação de serviço de cartório: é o registro de que a frente fechou com
custo zero de origem, e de qual prova sustenta cada parte.

- **Catálogo de serventias.** Nenhuma medição nova foi feita. A tabela `cartorio_serventias` é a
  forma consultável da MESMA passada pública que o `onr:medir-cartorios` já fazia na página de taxas
  (sem sessão, fora da fila do ONR, R$ 0). A carga em produção é por UF, serial e fatiável.
- **Testes.** Toda a suíte roda com origem simulada: `Http::preventStrayRequests()` e duplos de
  `CotacaoRiDigital`/`CaixaOnr`. O container de teste não tem credencial paga nem alcança o robô
  (`extra_hosts` → 127.0.0.1), e `TestCase` força `rpa.token` falso — as três camadas da regra de
  2026-10-20 seguem de pé e nenhuma foi desligada para medir nada.
- 🔴 **Defeito de teste corrigido antes de rodar.** O teste da carga executava
  `onr:medir-cartorios` com o caminho do snapshot fixo em `__DIR__`, e teria **regravado** o arquivo
  versionado de ~3,5 mil serventias desta working tree — que é a produção — com as 2 linhas do mock.
  O destino virou `config('rpa.onr.arquivo_cartorios')`, com o caminho de sempre como default, e o
  teste afirma o `sha1` do arquivo real inalterado. Nenhuma medição real foi perdida.
- **Entrada por CNM: NÃO homologada.** Não foi medido se o formulário da visualização aceita os 16
  dígitos do CNM no campo da matrícula. Por isso o resolvedor sempre extrai a matrícula curta e
  envia essa — a forma que já tem prova. O smoke que fecharia a questão é de **preparo** (gratuito,
  para antes do `btnConcluir`) e depende do "ok" do Felipe, por ser sessão autenticada do `rpa-onr`.
- **O que ainda não tem prova de produção:** a primeira carga por UF, o `401` da rota nova e a
  leitura autenticada do localizador. São os passos de deploy, registrados quando rodarem.

## 2026-10-30 — carga das 27 UFs nos dois serviços, R$ 0

Primeira carga da `cartorio_serventias` em produção, lida na **página pública de taxas** do ONR:
sem sessão, sem credencial paga, fora da fila do robô e sem um centavo de emolumento. Não houve
protocolo, emissão, cotação de pedido nem débito.

- `servico = certidao`: 3.678 serventias, 27 UFs, `medido_em` 2026-10-30. A medição anterior do
  snapshot era de 20/08/2026.
- `servico = matricula`: 3.443 serventias, 27 UFs, mesma data. **A cobertura divergiu em 235
  serventias**, que é exatamente a razão de a tabela ter a coluna `servico` — oferecer a lista da
  certidão para um pedido de visualização prometeria serventia que a origem não lista.
- `enderecavel = false` em 1 linha de cada serviço, a mesma: `IRATI 1° RI - (CARTÓRIO EXTINTO)` (PR,
  ordinal 1). Veio marcada sozinha na carga do `matricula`, pela regra nova do rótulo; na linha de
  `certidao`, medida antes da regra existir, foi corrigida por `UPDATE` avulso de uma linha.
- `cns` nulo em todas as 7.121 linhas. A página pública não publica CNS, e `onr:cns-serventias`
  preencheu **zero** — ver a limitação medida abaixo.
- 🔴 **Limite medido, e é por isso que o CNS segue vazio:** `bens_encontrados` tem 754 imóveis
  matriculados com UF e com o CNS guardado em `detalhes`, mas `municipio` nulo em todas as 754, e o
  casamento exige o município da serventia. Tirar o município do nome do cartório NÃO resolve: os
  dois rótulos usam numerações diferentes — a Pesquisa Prévia guarda `DOURADOS - REGISTRO DE IMÓVEIS
  DA 1° CIRCUNSCRIÇÃO` (circunscrição) contra `01º RI - DOURADOS - MS` (ordinal de RI) da página
  pública, e em Niterói os dois números divergem de propósito (`2º REGISTRO DE IMÓVEIS DA 1º
  CIRCUNSCRIÇÃO` é RI 2 na circunscrição 1). Ler circunscrição como ordinal endereçaria ato pago no
  cartório errado. Juntar os dois rótulos exige medição, não inferência; fica como frente própria.
- **Snapshot preservado.** Medir `matricula` reescreve o snapshot versionado, que guarda um `servico`
  só e alimenta a tela com a cobertura maior (certidão). O arquivo foi copiado antes, restaurado
  depois por `cp` e conferido por `sha256sum` contra o blob commitado: idêntico.
- **Sem prova ainda:** a leitura autenticada do `GET /v1/cartorios` (depende de um token) e a
  aceitação do CNM de 16 dígitos no formulário da visualização (smoke de preparo, R$ 0, aguardando
  autorização).

## 2026-10-31 — proposta Consultei e atualização de taxas, sem ato externo

- Escopo autorizado: avulso API R$ 9,90/14,90/19,90 e proposta Integrador R$ 129/mês, taxas
  R$ 2,90/3,90/4,90 com execução incluída. Comparativo único na página 2: avulso × Escritório
  R$ 297/mês × Integrador, com R$ 168/mês (56%) de economia na assinatura e 70%/73%/75% nas
  taxas frente ao avulso. Equilíbrio de 19/12/9 pedidos/mês considera apenas economia de taxas.
- Diagnóstico: `config/api.php` já estava corrigido, mas a configuração em cache do app ainda
  resolvia 10/15/20. Regenerado o cache no app, nos três workers gerais, no worker API e no
  scheduler. Leitura posterior nos seis containers confirmou 9,90/14,90/19,90 e mensalidade
  Integrador de 12900 centavos. `queue:restart` gracioso; os quatro workers retomaram em execução.
- Validação: **76 testes / 457 asserções** da proposta, orçamento, Integrador, cartório
  extraordinário e taxas por conta; Pint em quatro arquivos e `git diff --check` aprovados.
  Inclui alteração simulada das tarifas/mensalidades para provar que preço e economia do PDF
  acompanham configuração e banco. Nenhuma requisição externa nesses testes.
- PDF final com **9 páginas** renderizadas e revisadas: comparativo e condições inteiros na
  página 2; 27 UFs na página 3; 11 serviços em desenvolvimento na página 6, sem linha órfã.
  Capa sem preço. Emolumento separado das taxas; não há promessa de desconto sobre o repasse.
  Artefato e prévias em `assets-privados/proposta-api-consultei-20261031/`.
- Card público do Integrador confirmado pelo HTML real servido após o cache: R$ 129 e −70%,
  com taxas 2,90/3,90/4,90. Chromium com assets locais em 1440/390 px × claro/escuro: sem
  transbordamento no card ou erros JS; foco/hover e alternância de tema conferidos. Evidências
  `validacao-web.json` e `card-integrador-claro-escuro.png` no diretório privado da proposta.
- SHA-256 idêntico no container e no PDF privado:
  `0a830b24917fba068d1781a621e90a4cf54ad0fb01eab306866d30c8e3cd5ab1`.
- Custo de origem/solver: **R$ 0**. Sem consulta paga, protocolo, emissão, envio ao parceiro ou
  alteração de conta/token. Esta verificação comercial não constitui nova homologação ONR.
  Limites: PDF de impressão claro; navegador headless com HTML real e assets locais, sem ensaio
  em aparelho físico ou login autenticado.

## 2026-10-31 — revisão da mensalidade do Integrador para R$ 97, sem ato externo

- Decisão do responsável: R$ 129 → R$ 97/mês, sem crédito de saldo, para destacar dois dígitos
  frente ao Escritório de R$ 297. Taxas ONR continuam R$ 2,90/3,90/4,90; API avulsa continua
  R$ 9,90/14,90/19,90. Economia na assinatura: R$ 200/mês, 67% conservadores; equilíbrio pela
  economia de taxas: 14 pesquisas prévias, 9 visualizações ou 7 inteiros teores por mês.
- Leitura anterior à escrita: plano Integrador id 11, mensal 12900, anual 154800, crédito e
  rollover zerados; nenhuma assinatura vinculada ou plano de cobrança remoto configurado.
  Transação local com trava e conferência do preço anterior alterou somente os dois preços
  e `updated_at` dessa linha: mensal 9700, anual 116400 (12 × R$ 97). Sem executar o seeder inteiro.
- Configuração e seed alinhados; cache regenerado nos seis containers da aplicação/filas/scheduler,
  leitura posterior confirmou 9700 em todos e banco reconferido em 9700/116400/sem crédito.
  Renovação graciosa dos workers solicitada após os jobs atuais.
- **27 testes / 127 asserções** da proposta e do Integrador, Pint em seis arquivos e
  `git diff --check` aprovados. A asserção anual protege a equivalência 12 × R$ 97.
- PDF revisado com 9 páginas: comparativo completo na página 2, Escritório R$ 297 × Integrador
  R$ 97, economia de R$ 200 e equilíbrio atualizado. Nenhuma ocorrência de `R$ 129,00` no PDF.
  Arquivo, prévias e metadados substituídos pela revisão em
  `assets-privados/proposta-api-consultei-20261031/`.
- HTML real público confirma R$ 97 no card. Chromium, assets locais: quatro cenários
  1440/390 px × claro/escuro, alternância de tema e foco/hover conferidos; sem overflow do card
  ou erros JS. Limite: headless, sem aparelho físico; PDF continua em tema de impressão claro.
- SHA-256 do PDF privado e do container:
  `4be445086ede3c266adaf5922b05cf8bb020a2174d0a4436d4df02b025ff5843`.
- Custo de origem/solver **R$ 0**. Sem consulta paga, alteração de conta/assinatura, chamada a
  gateway ou envio ao parceiro; esta revisão de preço não é homologação de consulta ONR.

## 2026-11-13 — certidão de cadeia dominial (tipo 18) até a confirmação, R$ 0

Medição do assistente `CertidaoDigital/Formulario.aspx` pelo `POST /onr/certidao/medir-pedido`
(recusa botão/evento que possa gastar), conta PJ atual, sem concluir pedido. Evidência redigida no
volume do `rpa-onr`: `/dados/app/private/rpa/ridigital/medir-pedido/2026-11-13T20-09-13-628Z*`.

- **Oferta por cartório:** o tipo 18 **não aparece** na lista de 1º RI Dourados/MS nem 1º RI
  Jaraguá do Sul/SC (medições de 13/10). Aparece em **1º RI Taquaritinga/SP** (cidade `272`,
  cartório `336`, CNS `120055`), com "Pedido por" = `4` Nº de Matrícula/CNM ou `5` Nº de Transcrição.
- Tela de solicitação: mesmo painel do inteiro teor (`PorMatriculaComComplemento`, `hdnTags`),
  "Valor Total 0", **prazo 5 dias úteis**.
- **Confirmação** (matrícula `1000`, número qualquer, sem dado pessoal): 1 item,
  `5 Dia(s) útel(eis)`, **R$ 0,00**, as mesmas 5 finalidades, `Concluir Pedido` presente, sem botão
  de saldo de créditos. Aviso literal: *"Seu pedido necessita que o cartório informe custas. Em até
  24 horas úteis — dentro do expediente cartorário — o valor será enviado ao e-mail do cadastro e
  sua quitação poderá ser feita em até 72 horas."*
- Leitura: cadeia dominial é pedido **em duas fases** — concluir (R$ 0) → cartório orça em até
  24 h úteis → quitar em até 72 h → emitir em 5 dias úteis. Não há preço fechado antes do pedido.
- Não medido (exige concluir um pedido real, mesmo sem débito): onde o orçamento aparece no portal
  além do e-mail, como se quita (créditos, boleto, cartão) e o que acontece sem quitação em 72 h.
- 4 chamadas de medição, ~2–10 s cada. Custo **R$ 0**, nenhum pedido concluído.

### Pedido real concluído À MÃO pelo Felipe (entre 14 e 17/11/2026)

- 1º RI Taquaritinga/SP, tipo 18 Cadeia Dominial, por matrícula `1000`, concluído no portal com
  R$ 0,00. O portal indicou **até 5 dias úteis** para a resposta (orçamento de custas).
- **Não está na conta do robô:** a leitura de "Meus pedidos" da conta PJ atual (`riEspiar`,
  17/11, R$ 0, 3,6 s, sessão do robô viva) mostra o último pedido em 09/11. Saiu pela outra conta.
- Pendente: protocolo, valor orçado, forma de quitação e o que acontece sem quitação em 72 h.
  Quitar é ato pago e exige o ok do Felipe.
- ⚠️ 18/11: o recibo de R$ 76,57 do `P26110571052D` que apareceu na conta **não é** a cadeia
  dominial — é inteiro teor da matrícula 84.831 de Barra do Garças/MT, pedido pelo robô às 14:13 de
  17/11 para cliente da API (`certidao_pedidos` #135, lote #1144, `origem=api`), emitido 18:19 e
  baixado 21:19. Recibo de pedido avulso de cliente não serve de pista para a cadeia dominial.
- O pedido manual não chegou a ser concluído (nada de Taquaritinga em "Meus pedidos").

### 2026-11-18 22:16 — pedido de cadeia dominial CONCLUÍDO pelo robô, R$ 0 (autorizado pelo Felipe)

- Script avulso no `rpa-onr` (`comPagina` + `restaurarSessao` da própria imagem, conta PJ atual),
  sem endpoint novo: anda o assistente até a confirmação, confere 1 item / Taquaritinga /
  matrícula `1000` / R$ 0,00 / aviso de custas, e só então posta `Confirmacao$btnConcluirPedido`
  com finalidade `5` (não declarar). Rodado antes em modo "ver" (8,9 s); conclusão em 9,7 s.
- **Protocolo `P26110644881D`**, número registral `20261118-1-120055-5928753-23`, `IDPedido=46881016`.
  Créditos antes e depois: **R$ 124,31** (nada debitado).
- Tela 6 diz: pedido enviado ao cartório; **valor por e-mail em até 24 h úteis, quitação em até
  72 h; certidão emitida depois da confirmação do pagamento**. O HTML traz `PREPAGO=1`,
  `hdnProtocoloPix` e `tipoPagamento = 2` — indício de quitação por PIX, a confirmar.
- Evidência redigida: `/dados/app/private/rpa/ridigital/pedido-certidao/cadeia-dominial-2026-11-19T01-16-*`.
- Próximo: ler o orçamento (e-mail / "Meus pedidos" / mensagens do pedido). **Quitar é ato pago:
  só com ok do Felipe.**
- 20/11 01:32 (`riEspiar`, R$ 0, ~7 s cada): status **"Informar valor dos emolumentos"**, sem
  valor nem mensagem; protocolo da solicitação no cartório `S26110671774D`. O detalhe traz uma
  tabela "Conta Corrente / Poupança" (provável dado bancário para devolução). Pedido entrou fora do
  expediente (18/11 22:16) e 20/11 é feriado nacional: a contagem das 24 h úteis começou em 19/11.
- 20/11 18:45 (`riEspiar`, R$ 0): sem mudança. Mesmo status, sem valor, sem mensagem.
- 23/11 08:08 (`riEspiar`, R$ 0): sem mudança. As 24 h úteis (19/11 + 21/11) já venceram e o
  cartório ainda não orçou.
- **23/11 14:10:17 — cartório informou o valor** (lido às 14:13, R$ 0): status "Aguardando Pagamento",
  ação "Gerar Pagamento" (`Grid$_ctl3$bt_gerarPagamento`, NÃO acionada). Prazo: "até 3(três) dias, a
  partir dessa informação"; sem pagar, o pedido é cancelado. O valor **não aparece** na listagem, no
  detalhe, em `DetalhesSolicitacao.aspx` nem em `ComunicacaoCertidoes.aspx`; possivelmente só depois
  de "Gerar Pagamento" ou no e-mail (não conferidos). Créditos seguem R$ 124,31.
- **23/11 15:13 — "Gerar Pagamento" acionado uma vez (ok do Felipe): valor R$ 153,96.** Abre a tela
  "Meu Carrinho" (`lstSolicitacoes.aspx?digital=1&idcpcustas=46881016`), 1 item, coluna Valor. Botão
  `btnConcluir` NÃO acionado; forma de pagamento não aparece nessa tela. O e-mail da ONR não traz o
  valor. Evidência: `cadeia-dominial-2026-11-23T18-13-24-511Z-gerar-pagamento.html`.
- **Decisão do Felipe (23/11): não pagar, deixar vencer** (cancela sozinho em ~26/11). Fluxo E2E
  provado até o orçamento; a quitação fica para o primeiro cliente que pedir. Próximo passo: card +
  API em duas fases. Custo total da prova: **R$ 0**.

## 2026-11-13 — inteiro teor em AC, CE, MA e RR: varredura da tabela pública, R$ 0

- Escopo: todo cartório de `CoberturaOnr::cartoriosDaUf` em AC (22), CE (207), MA (214) e RR (8),
  serviço Certidão, linha `Matrícula - Inteiro Teor` pela via Matrícula, na página pública
  `ConsultaTaxas` do RI Digital (sem login). 451 cartórios em ~12 min, zero erro, zero
  `INATIVO P/ ESSE CARTÓRIO`.
- Resultado: **451/451 `CÁLCULO CARTÓRIO`**: o cartório oferece o inteiro teor (prazo publicado de
  4 h úteis), mas só informa o valor após a solicitação, em até 24 h. É por isso que
  `emolumentos-onr.php` traz `certidao = null` nessas 4 UFs: a UF tem cobertura, mas não tem preço fechado.
  `CotacaoRiDigital::linhaDoTipo` recusa vender sem preço, por desenho.
- Evidência: `assets-privados/onr/varredura-inteiro-teor-AC-CE-MA-RR-2026-11-13.json`.
- Limites: tabela pública não prova emissão nem valor; vender nessas UFs exige fluxo em duas fases
  (pedido → orçamento do cartório → quitação), como a cadeia dominial acima. Custo **R$ 0**.
- 24/11/2026 — Cadeia dominial publicada; provas SEM custo (preparar não pede): Taquaritinga 1º RI matrícula 1000
  oferece o tipo 18 (CNS 120055, 5 dias úteis); Dourados 1º RI = `TIPO_INDISPONIVEL`. Gasto: R$ 0.

## 2026-11-30 — tabela pública de valores dos produtos novos, R$ 0

`ConsultaTaxas`, sem login: Monitor Registral (21 estados na lista), Pesquisa Qualificada (27) e
Certidão Digital (27), um cartório por estado, 75 consultas com 1,5 s entre requisições, zero erro.
Nenhum pedido, nenhum ato. WSDLs públicos lidos (`monitorregistral`, `consultaeletronica`, `certidoes`,
`eprotocolo`), sem chamar método. Valores e leitura: [produtos-novos.md](produtos-novos.md).

### 2026-11-30 — CNIB, páginas públicas, R$ 0

Lidas a inicial, `relatoriogratuito`, `acessoadvogado`, `sobre` e `validar`. Sem login, nenhum CPF consultado.
Sem consulta pública de terceiro no menu. Rota de 1 nível inexistente responde 405 (controle), então 405 não prova nada.

## 2026-12-03: pedidos 37, 38 e 39 cancelados e recarga, sem ato pago

Conta 681, API, SE (24,43), SP (7,62) e RJ (122,39): estornados ao cliente (lotes 1248 a 1250) e ainda
`enfileirado`, reservando R$ 154,44 com R$ 116,54 no portal. Sem protocolo, cobrança ou queda de saldo. Com OK do
Felipe, `falha` com erro `DESISTENCIA`. Recarga de R$ 150,00 no mesmo dia: portal R$ 266,54, marco registrado.

## 2026-12-03: visualização de 6,8 MB cortada pelo robô, R$ 0

Pedido #167 (conta 628, API, lote 1217), `VM032202627`, matrícula 40.037, 1º RI Barra do Garças/MT, pago em 02/12 (R$ 25,52 de
emolumento). O robô arquivou três PDFs cortados (2,2, 2,7 e 3,5 MB, sem `%%EOF`, `pdfinfo` recusa) e depois só falhou: `download VM não
é PDF` (26 vezes) e `Runtime.callFunctionOn timed out` (41 vezes em 13 h). Diagnóstico com o Chrome próprio de um processo temporário
no `rpa-onr`: mesma sessão, mesmo clique em `btnPDF`, mas o GET do VMPDF pelo Node: HTTP 200 `chunked`, **6.801.359 bytes em 1 s**,
8 páginas, `%%EOF`, carimbo "Visualização disponibilizada pelo RI Digital" presente. O ONR servia inteiro; o defeito era o array de bytes
pelo CDP. Cópia íntegra guardada em `rpa/ridigital/vm/VM032202627/` (sha256 `1c3d0666…`). Correção na imagem `rpa-20261203-onr-c-amd64`
(353 testes no build). Nenhum pedido, nenhum débito: **R$ 0**.

## 2026-12-03: quesitos e negativa de penhor até o preço, R$ 0

Medição (`medir-pedido`) do 1º ao 4º RI de Florianópolis, de Porto Alegre e do 1º de Palmas: tipos 13, 14 e 16 aparecem lá.
Preparo dos pares novos `13/4`, `13/5`, `13/11`, `14/6`, `14/11` em contêiner temporário (sessão só leitura, portões pagos
desligados): 10 de 10 na confirmação, tabelado, SC 1º R$ 35,20 e TO 1º R$ 60,58, 5 dias úteis. Alvos: matrícula/transcrição/
registro fictícios (o portal não confere antes do pedido) e, no penhor por nome, o CPF do dono. Nenhum "Concluir", saldo do
ONR R$ 225,40 antes e depois: **R$ 0**.

## 2026-12-03: prazo de 24 h da visualização, R$ 0

Com a imagem `onr-d` no ar (21h18 UTC), o #167 passou a esperar 60 s pelo VMPDF e cair. Medição no mesmo nó: o clique em
`btnPDF` devolve a própria `PedidoFinalizadoVM.aspx` e o alert "Esse pedido não pode mais ser visualizado. O prazo para
visualização expirou em 03/12/2026"; a tela diz que a matrícula fica disponível por 24 h depois da conclusão. O pedido ficou
pronto em 02/12 ~16h20 (BRT); a cópia inteira de 6,8 MB foi baixada às 15h31 de 03/12, dentro do prazo, e guardada. Nenhum
pedido, nenhum débito: **R$ 0**.

## 2026-12-03: usucapião com anexo até o preço, R$ 0

Contrato do anexo medido: POST multipart a `FlashUpload/Uploadify.aspx` (campo `Filedata`) devolveu `115440261`; com esse id no
hidden `PorFinsDeUsucapiao:idRequerimento` o formulário chegou à confirmação (1º RI Florianópolis R$ 105,59, 5 dias úteis); sem anexo
volta à mesma tela. Depois, o par `16/13` do robô em contêiner temporário (sessão só leitura, portões pagos desligados), com um PDF de
teste de uma página ("teste técnico, não protocolar") posto e apagado em `anexos-onr/0/`: Florianópolis R$ 105,59 e Palmas R$ 60,58,
tabelado. Nenhum "Concluir"; saldo do ONR R$ 225,40 antes e depois: **R$ 0**.

## 2026-12-04: monitor registral até o preço, R$ 0

Medição com a sessão própria: mapa com 15 UFs em link direto (`convenio=0`), formulário sem captcha, confirmação com
"Emolumentos ao cartório + ISS". Prova do `prepararMR` (contêiner temporário, sessão só leitura, todos os portões pagos
desligados), matrícula 1000: 1º Florianópolis R$ 70,40, 1º São Paulo R$ 15,24, 1º Belo Horizonte R$ 84,98, período de 30 dias.
Nenhum "Concluir Pedido"; saldo do ONR R$ 225,40 antes e depois: **R$ 0**.

## 2026-12-04: e-Protocolo, página 1 ao vivo, R$ 0

Leitura da página 1 com a sessão própria (GET e navegador, sem enviar). Prova do `prepararEP` com `soPagina1` (contêiner temporário,
sessão só leitura, todos os portões pagos desligados), escritura com vendedor (CPF do dono) e comprador (CNPJ da casa) marcados
"TESTE TECNICO", e tabelionato: SC e SP com o cartório 01º carregado, partes aceitas pelas funções da página e todos os campos
achados. Nenhum "Prosseguir" (que criaria o rascunho), nenhum pedido: **R$ 0**.

## 2026-12-05: certidão de ônus pela API pública até o preço, R$ 0

Depois do deploy do PR #198 (8123ba12), conta 1, token temporário com escopo único `consultas:certidao-onus-reais`, revogado ao fim.
Só `POST /v1/orcamento/certidao-onus-reais` e `GET /v1/orcamento/cotacoes/{id}`; nenhum `POST /v1/consultas/...`.

- **Cotação 177 (11h41 BRT):** 1º RI Florianópolis/SC, matrícula `1000` fictícia. `202`, R$ 0; em 7 s `falhou` com
  "Este cartório não oferece esta certidão por esta forma de pedir pela internet. Nada foi cobrado." (`TIPO_INDISPONIVEL`).
- **Cotação 178 (11h41 BRT):** 1º RI Dourados/MS, matrícula `1000`. `202`, R$ 0; em 11 s `cotada`: emolumento **R$ 57,57**
  (o mesmo da prova da tela), taxa R$ 4,90, total **R$ 62,47** (igual a `PrecoOnr::detalhar` do canal API para a conta 1),
  5 dias úteis, `versao` e `vence_em` em 60 min. Deixada vencer, sem pedido.
- Saldo da conta 1 R$ 297,72 antes e depois; nenhum lote criado; token antigo responde `401`. Nenhum "Concluir": **R$ 0**.

## 2026-12-05: certidão para usucapião pela API pública, com documento, até o preço, R$ 0

Depois do deploy do PR #201 (f6090a9f), conta 1, token temporário com escopo único `consultas:certidao-usucapiao`, revogado
ao fim. Nenhum `POST /v1/consultas/...`.

- **`POST /v1/anexos` (12h56 BRT):** PDF de uma página escrito "TESTE TECNICO - NAO PROTOCOLAR", 605 bytes. `200`, R$ 0,
  código `anexo` devolvido e guardado em `anexos-onr/1/`.
- **Cotação 179:** 1º RI Florianópolis/SC, `campos.anexos.requerimento` = o código. `202`, R$ 0; em 11 s `cotada`:
  emolumento **R$ 105,59** (o mesmo da prova de 03/12), taxa R$ 4,90, total **R$ 110,49** (igual a `PrecoOnr::detalhar` do
  canal API para a conta 1), 5 dias úteis. O robô subiu o anexo ao ONR e parou na confirmação. Deixada vencer, sem pedido.
- PDF de teste e o `.json` ao lado apagados depois da cotação. Saldo da conta 1 R$ 297,72 antes e depois; nenhum lote;
  sem token a rota responde `401`. Nenhum "Concluir": **R$ 0**.

## 2026-12-06: pesquisa prévia nacional pela API pública, só o orçamento, R$ 0

Depois do deploy do PR #203 (46a475d8), conta 1, token temporário com escopo único `consultas:pesquisa-previa-nacional`,
revogado ao fim. Só `POST /v1/orcamento/pesquisa-previa-nacional`, que não chama robô nem cartório; nenhum
`POST /v1/consultas/...`.

- **Com `ufs` = MS e SP:** `200`, `billable` falso, R$ 0. Taxa R$ 2,90 (a do degrau da conta 1), MS R$ 16,90, SP R$ 7,62,
  total **R$ 27,42**, com `versao` e `pedir_em`.
- **Sem `ufs`:** `200`, R$ 0, os 26 estados com valor de cartório conhecido, total R$ 883,03.
- Saldo da conta 1 R$ 297,72 antes e depois; nenhum pedido nem lote; depois de revogado, o token responde `401`. **R$ 0**.

## 2026-12-06: monitor registral pela API pública até o preço, R$ 0

Depois do deploy do PR #206 (29b25149), conta 1, token temporário com escopo único `consultas:monitor-registral`, revogado
ao fim. Só `POST /v1/orcamento/monitor-registral` e `GET /v1/consultas/monitor-registral/{pedido}`; nenhum
`POST /v1/consultas/monitor-registral`.

- **Pedido 180 (05h29 BRT):** 1º RI Florianópolis/SC, matrícula `1000` fictícia, município sem acento. `202`, R$ 0,
  `canal = api`; em 45 s `cotada`: emolumento **R$ 70,40** (o mesmo da medição de 03/12), taxa R$ 4,90, total **R$ 75,30**
  (igual a `PrecoOnr::detalhar` do canal API para a conta 1), período 07/12/2026 a 06/01/2027, `versao` e `vence_em` em
  60 min. O robô parou antes do "Concluir". Deixado vencer, sem pedido.
- Saldo da conta 1 R$ 297,72 antes e depois; nenhum lote criado; depois de revogado, o token responde `401`. **R$ 0**.

## 2026-12-06: e-Protocolo, listagem dos títulos lida ao vivo, R$ 0

Contêiner temporário da imagem do robô com a sessão guardada só para leitura (sem certificado, sem login, sem nenhum portão
pago), robô de produção parado. Só GET e o botão "Filtrar" da listagem.

- `eProtocolo/listagem_contratos.aspx` sem parâmetros: alerta "Sua sessão expirou!" e desvio ao "Acesso Conveniado"
  (`Convenios/DefaultConvenio.aspx`). Com `?convenio=0&xml=0`: "Listagem de Títulos e-Protocolo", tabela `Grid` vazia
  ("Nenhum Registro Encontrado!"), filtros e as 17 situações anotadas em `produtos-novos.md`.
- Página 1 do e-Protocolo aberta direto em navegador novo: SC 112 cidades, SP 281 (o robô de cotação segue bom). Uma abertura
  logo depois do desvio ao "Acesso Conveniado" caiu em `ErroSolicitacao.aspx` uma vez e não se repetiu.
- Imagem `rpa-20261206-onr-i-amd64` (386 testes): `listarEP` sem protocolo e com `SC0000001` (inexistente), ~5 s cada,
  `SUCESSO` com lista vazia; o filtro aceitou a data inicial 01/01/2022.
- Depois de cada leitura, a listagem do monitor pelo robô de produção respondeu `SUCESSO`: sessão intacta. Nenhum pedido,
  nenhum débito: **R$ 0**.

## 2026-12-07: pesquisa prévia em três estados do mesmo CNPJ pela API, R$ 24,68

Prova da correção do PR #228 (trava de duplicata por UF), com OK do Felipe para as três UFs mais
baratas. Alvo: CNPJ da casa (63.112.970/0001-07), sem pedido nos 5 dias anteriores. Caminho igual ao
do cliente: token temporário da conta 1 (id 61, revogado no fim), três `POST
/v1/consultas/pesquisa-previa-bens` com 2 s entre eles, acompanhamento por `GET /v1/consultas/{protocolo}`.
Horários de Brasília.

| UF | lote | pedido | protocolo ONR | POST | respondido | duração da fonte | emolumento | resultado |
|---|---|---|---|---|---|---|---|---|
| SP | 1284 | 54 | PB261200026176 | 06:56:20 | 06:57:17 | 59,9 s | R$ 7,62 | nada consta |
| ES | 1285 | 55 | PB261200026177 | 06:56:23 | 06:57:29 | 69,8 s | R$ 8,10 | nada consta |
| RR | 1286 | 56 | PB261200026178 | 06:56:26 | 06:58:17 | 59,9 s | R$ 8,96 | nada consta |

- ES e RR passaram pela trava com o protocolo de SP vivo na listagem: antes da correção, a 2ª UF em
  diante caía em `DUPLICATA_NA_ORIGEM` (Caio, lotes 1262 a 1264; Marvin, pedidos 44 a 50).
- RR esperou um worker da API livre (pedido criado 56 s depois do POST) e fechou em 111 s do POST,
  dentro da espera de 180 s: o caminho de acompanhamento da fila (`na_fila`) não foi exercitado aqui.
- Caixa do ONR: R$ 301,27 antes, R$ 24,68 de emolumento. Nenhuma falha, nenhum estorno.

## 2026-12-07: certidão por orçamento (F2b), resposta do cartório e valor lidos, R$ 0

Pedido de 03/12 (`P26120127133D` / item `S26120129658D`, propriedade por CNPJ da casa, 1º RI de Dourados/MS), lido em contêiner
temporário com a sessão guardada só para leitura:

- `CertidaoDigital/ComunicacaoCertidoes.aspx?IDSolicitacao=...`: 03/12 01:41 "Pedido realizado" e "Informar valor dos emolumentos"
  ("o cartório irá informar as custas em até 24 horas"); 03/12 11:55 "Aguardando pagamento": "Você terá até 3 (três) dias [...] para
  escolher a opção de pagamento. Se não pago até o 3º dia, o pedido será cancelado". `DetalhesSolicitacao.aspx` não mostra valor.
- Valor: só depois de **um clique em "Gerar Pagamento"** (`Grid$_ctlN$bt_gerarPagamento` na `lstPedidos.aspx`), que abre o carrinho
  `CertidaoDigital/lstSolicitacoes.aspx` com o item e o valor (**R$ 25,11**) e o botão `btnConcluir`. Segundo o manual público
  (`Downloads/SAEC_CertidaoDigital.pdf`, p. 24 a 26), o pagamento só acontece depois: "Concluir", escolher a forma ("Saldo em crédito"
  debita na hora) e "Concluir pedido". Parado antes do "Concluir": o pedido seguiu "Aguardando Pagamento" e o saldo do ONR, R$ 276,59.
- Novo pedido de orçamento (OK do Felipe, 07/12 07h02 BRT): `P26120220977D` / `S26120236168D`, mesmo alvo, lote interno 1287, chave
  `8ac94c26-42bc-4422-abc6-4be7700c205e`, pela rota `/onr/certidao-tipo/orcamento` com autorização de valor máximo R$ 0. O robô gravou
  `PROTOCOLADO`; o `RpaClient` respondeu `FALHA` porque a rota não está em `ESTADOS_INTERMEDIARIOS` (sem uso pelo sistema ainda).
  Saldo do ONR igual antes e depois: **R$ 0**.

## 2026-12-07: pesquisa qualificada, listagem lida ao vivo, R$ 0

Contêiner temporário da imagem do robô com a sessão guardada só para leitura (sem certificado, sem login, sem portão pago). Só GET e o
botão "Filtrar". `CE/DefaultCE.aspx` cai em `CE/ListagemPesquisasCE.aspx` ("Listagem de pedidos Pesquisa Qualificada", `Grid` vazio,
"0 Itens", ajuda com as cinco situações). Imagem `rpa-20261207-onr-j-amd64` (390 testes): `listarCE` sem protocolo e com `9999999`
(inexistente), ~7 s cada, `SUCESSO` com lista vazia. Nenhum pedido, nenhum débito: **R$ 0**.

## 2026-12-07: e-Protocolo pela API, prova do orçamento, achou o telefone que faltava, R$ 0

Depois do deploy do PR #251, conta 1, token temporário com escopo único `consultas:protocolo-eletronico`, revogado ao fim.
`POST /v1/anexos` com PDF de uma página "TESTE TECNICO - NAO PROTOCOLAR" (605 bytes): `200`, R$ 0. `POST /v1/orcamento/protocolo-eletronico`
(1º RI de Florianópolis/SC, exame e cálculo, instrumento particular): `202`, R$ 0, pedido 191. Em ~2 min, `falhou`: "O ONR não aceitou os
dados do título: O Campo DDD do Telefone é de preenchimento obrigatório. O Campo Telefone é de preenchimento obrigatório." A página 1 voltou
sem criar rascunho (tela guardada em `rpa/ridigital/ep/`). O cadastro da conta tem telefone (`txtDDDTel`/`txtTelefone`, lido só para conferir),
mas a página 1 não o puxa. PDF de teste apagado, saldo da conta 1 igual, nenhum lote: **R$ 0** (só o captcha da página 1).

## 2026-12-07 e 08: e-Protocolo pela API, 3ª e 4ª provas do orçamento, R$ 0

Mesmo roteiro das anteriores (conta 1, token de escopo único revogado ao fim, PDF "TESTE TECNICO - NAO PROTOCOLAR" apagado, 1º RI de
Florianópolis/SC, exame e cálculo, instrumento particular).

- **3ª (07/12, pedido 194, imagem onr-l):** página 1 passou com o telefone. No "Prosseguir" o ONR alertou "saldo insuficiente! É necessário
  comprar mais R$ 47,28 de créditos" (créditos R$ 17,86) e voltou à listagem, sem rascunho. O e-Protocolo exige créditos que cubram a
  prenotação ANTES da página 2.
- **4ª (08/12, pedido 195, créditos R$ 317,86):** passou da página 1 e abriu a página 2 (`frm_cadastro_contrato_upload.aspx?idc=17090413`),
  o que cria um rascunho no ONR, sem custo e fora da listagem. O robô parou ali com `LAYOUT_DESCONHECIDO` (formato do envio e dois botões
  de avançar diferentes do suposto); tela guardada em `rpa/ridigital/ep/`. Nenhum título foi enviado, nada debitado, saldo da conta 1 igual.
- **5ª (08/12, pedido 196, imagem onr-m):** o título de teste subiu ao rascunho do ONR (id numérico devolvido por `Uploadify.aspx`); o
  clique de mouse no "Avançar" escondido falhou antes de sair da página 2. Nada enviado ao cartório, nada debitado.
- **6ª (08/12, pedido 197, imagem onr-n):** título registrado no rascunho (grade com "1 item novo"); o robô esperava a confirmação e
  encontrou a página 2 de novo, com um "Prosseguir" visível. Parou ali. Nada enviado ao cartório, nada debitado.
- **7ª (08/12, pedido 198, imagem onr-o):** a lista de cartórios do ONR demorou e veio vazia; o robô respondeu "cartório não recebe
  protocolo eletrônico" (errado: era lentidão). Nada enviado.
- **8ª (08/12, pedido 199, imagem onr-o):** chegou à confirmação (`frm_contrato_taxa.aspx?cod=17090833`): "Emolumentos do Cartório
  (prenotação) + ISS: R$ 65,14", ISS R$ 2,55, "Valor Total: R$ 65,14", inteiro teor marcado "Sim" por padrão, botão "Prosseguir".
  O robô não reconheceu a tela (esperava "Concluir") e parou ANTES de qualquer clique pago. Nada debitado (créditos seguiram R$ 317,86).
- **9ª (08/12, pedido 200, imagem onr-p):** **cotada** em ~52 s: prenotação + ISS R$ 65,14, taxa R$ 7,90, total R$ 73,04, `billable`
  false, validade 1 h. Pedido NÃO feito (título de teste). Créditos do ONR seguiram R$ 317,86; saldo da conta 1 igual (R$ 264,34).

## 2026-12-08: pesquisa qualificada pela API, prova do orçamento, R$ 0

Depois do deploy do PR #279, conta 1, token de escopo único `consultas:pesquisa-qualificada`, revogado ao fim. `POST /v1/orcamento/pesquisa-qualificada`
com o CNPJ da casa, São Paulo/SP, cartório `[1]`: `202`, pedido 201; em menos de 1 minuto `cotada`: emolumento R$ 7,62, taxa R$ 2,90 (plano da conta 1),
total R$ 10,52, `billable` false. Pedido não feito. Créditos do ONR seguiram R$ 317,86; saldo da conta 1 igual: **R$ 0**.

## 2026-12-08: CNIB, conferência de relatório com captcha pago, ~R$ 0,30 (2Captcha)

Autorizado pelo Felipe. Navegador do `rpa-onr`, `indisponibilidade.onr.org.br/home/validar`, código inventado `ABCDE12345`. O clique na caixa
do reCAPTCHA Enterprise abriu desafio de imagens; 15 grades enviadas ao 2Captcha (`GridTask`, 3x3 dinâmica e 4x4), respostas aplicadas, e o
Google serviu desafio novo a cada "Confirmar", sem token. Nenhuma chamada à CNIB saiu (sem token o formulário nem envia). Custo só do solver.

## 2026-12-13 — Pesquisa Prévia concluída no domingo

Conferência em leitura do histórico de produção. A Prévia via API no ES, pedida no sábado,
teve pagamento registrado no domingo às 15h00min42s BRT e resposta registrada às 15h01min27s.
A origem registrou 75 cartórios consultados, zero ocorrências, zero indisponibilidades e
nenhuma resposta pendente. O GET da API retornou HTTP 200 às 15h16min28s com o resultado final.
A conferência teve custo R$ 0 e não abriu novo pedido.

## 2026-12-16 — cota de localização da prévia avulsa

Regressões de cobrança e estorno no app-test, com fila simulada e sem chamada à origem. Nenhum ato ou custo de ONR.

## 2026-12-16 — taxas da tela nos planos Investigação

Verificação local dos quatro atos em `PrecoOnr::condicao` e `PrecoOnr::paraPlano` para os três
planos, com os pisos da API. Cobrança da prévia fora da localização conferida em lote de teste.
Nenhuma chamada à origem ou custo de ONR.

## 2026-12-17 — prévia fora da cota do Investigação 50

No app-test, a 50ª localização por Prévia SP cobrou R$ 7,62 de emolumento. A 51ª cobrou
R$ 17,52 (emolumento + taxa de R$ 9,90) e ficou fora do consumo da cota. Fila simulada,
sem ato na origem.

## 2026-12-17 — taxas ONR dos investigativos na tabela do Gratuito

Verificação local nos três planos Investigação. A prévia SP dentro da cota cobrou só o
emolumento de R$ 7,62. Fora da cota, somou a taxa de R$ 29,90. Matrícula, inteiro teor e cadeia
dominial usaram as taxas do Gratuito. Pesquisa nacional e certidões por tipo verificadas com
cotações simuladas. Sem chamada à origem e sem ato pago.

## 20/12/2026 — Conferência de preço sem emissão

Configuração ativa consultada na aplicação. Os seletores de protocolo direto de matrícula e inteiro teor estavam habilitados. O `CaminhoDiretoResolver` usa os robôs próprios no pedido e na conferência. Testes com emolumentos simulados verificam a absorção da execução nos dois canais. Nenhum pedido ao cartório ou à revenda.

Nos 30 dias anteriores à revisão, o ledger registrou 14 custos de matrícula e 9 de inteiro teor, todos de emolumentos do RI Digital. Nenhum lançamento da revenda nessas chaves.

## 2026-12-20 — Verificação local do consumo exibido

A prévia, o painel de Investigação e a revisão de Consultas foram verificados com dados sintéticos. A unidade cobre a taxa de serviço e mantém os emolumentos no total. Sem chamada à origem ou custo externo.

## 2026-12-20 — Convite após o resultado imobiliário

Verificação local em `tests/Feature/ConviteFichaTest.php` e no navegador com dados fictícios. Os convites mantêm os documentos na OficialData e indicam serviços da Ficha em outra aba. Sem chamada ao cartório, emissão ou custo externo.

## 2026-12-20 — Reutilização do cadastro no catálogo do Estúdio

Pest com dados sintéticos em banco de teste isolado. A verificação cobriu dois compradores no mesmo escopo de leitura, o cálculo das taxas de cada um e uma nova leitura após mudança de condição. Nenhuma consulta à origem, emissão ou despesa externa.

## 22/12/2026 | Verificação local do comprovante

O PDF gerado aqui para a Pesquisa Prévia lista as matrículas em partes. Conferência de 1.810 linhas fictícias, do resultado vazio e do provisório em `PesquisaPreviaPdfTest`. O PDF do órgão continua no fluxo próprio. Teste com dados fictícios, sem acesso ao provedor, execução de robô ou cobrança. O contrato externo permanece igual.

### 23/12/2026 | Espera do teto do parceiro

Testes locais com fila simulada para aprovação da cadeia e pesquisa qualificada. Sem chamada ao ONR ou gasto real. A prova cobre o despacho da aplicação.
