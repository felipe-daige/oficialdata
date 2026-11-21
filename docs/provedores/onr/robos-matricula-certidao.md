---
status: em-andamento
atualizado: 2026-10-19
owner: OficialData
tags: [provedor, onr, ridigital, rpa, matricula, certidao, spec]
---

# Robôs próprios do RI Digital — visualização de matrícula e certidão de inteiro teor

- [x] **Estado vigente — 19/10/2026:** inteiro teor próprio funcionando E2E e disponível no
  sistema e na API para os usuários elegíveis. Pedido107/lote989 entregue até o PDF/API;
  emissão e conferência próprias, sem InfoSimples. Restrição admin e limite total do piloto
  retirados; habilitação manual geral da API e cobrança preservadas. [Estado e prova](README.md#inteiro-teor-próprio-e2e-real-entregue--19102026).

Log19/10/2026 — F4 entregue e liberada após prova real. O estado de10/10 e as fases abaixo
preservam a evolução do contrato e não substituem a situação vigente acima.

- [x] 2026-10-15 — `vm-clique.js` seleciona município pelo conjunto de códigos únicos das opções com o nome normalizado. No DOM real, Barra do Garças aparece duas vezes com valor `2930`; o critério anterior de exatamente uma opção recusava o lote #972 antes do ato. Imagem `onr-z` ativa; homônimos com códigos diferentes, ausência e sentinelas continuam recusados. 207 testes e confirmação real sem envio registrados no ledger.

- [x] 2026-10-15 — Ao entregar, `CertidaoPedidoService` sincroniza também o bloco direto que ainda está em emissão e tem o mesmo protocolo. Preserva comprovantes e blocos de outros protocolos; corrige o estado residual no histórico sem outro pedido ao portal.

**Estado de implementação (10/10/2026):** visualização de matrícula homologada e ativa
em produção com pedido, reconciliação e download próprios. Prova VM031262861 (#88/lote 915)
e ativação registradas no [ledger](smokes.md); contrato/runtime no [README](README.md).
Varredura geral de órfãos permanece pendente. A conferência própria do inteiro teor (F1) foi concluída e ativada em 10/10/2026,
com emissão preservada na revenda; até 13/10/2026 nenhum pedido de inteiro teor entrou desde a
ativação. **F4 (pedido próprio da certidão) entregue DESLIGADA em 13/10/2026** — medição do assistente,
robô, Laravel e modo vigiado no [plano da F4](pedido-proprio-certidao-plano.md), que também traz o
"ligar / acompanhar / desligar". Esta spec descreve também as fases
futuras dos dois produtos.

Spec do caminho próprio para os dois produtos de registro de imóveis que à época saíam pela
InfoSimples: **visualização de matrícula** (`registradores_matricula`) e **certidão de inteiro
teor** (`registradores_certidao`) — pedido, conferência e download. Escrita em 2026-10-08, no dia em
que o pedido #85 (Dourados/MS) mostrou que o robô da InfoSimples entrega o anexo errado.

[Visão geral do ONR](README.md) · [Portal e conta PJ](onr-ridigital.md) ·
[Nó `rpa-onr`](pesquisa-previa-escala.md) · [Contrato InfoSimples — certidão](../infosimples/registradores-certid.md) ·
[Contrato InfoSimples — matrícula](../infosimples/registradores-matric.md) ·
**[Plano de implementação F0 · F1 · F2a](robos-matricula-certidao-plano.md)**

## 1. Decisões (Felipe, 2026-10-08)

| Decisão | Escolha | Por quê |
|---|---|---|
| Dependência | **Sem fallback automático** para a InfoSimples. Robô fora do ar = fonte INDISPONÍVEL sem cobrar + aviso à equipe. Voltar à InfoSimples é decisão humana, por env, sem deploy. | Pedido não é idempotente (o cartório recusa a mesma matrícula duas vezes e o emolumento não volta); cair sozinho depois de o robô talvez ter protocolado arrisca ato duplicado. E fallback mantém a dependência que o projeto existe para cortar. Mesmo princípio da CND Federal própria. |
| Escopo do 1º corte | **Só o que vendemos hoje**: visualização + inteiro teor **por número de matrícula**. | O resto fica registrado na §9 para expandir — inclusive **cadeia dominial**. |
| Abordagem | **Navegador (Puppeteer) no nó `rpa-onr`**, mesma sessão da conta PJ. Atalhos por HTTP só depois de medidos, onde valerem. | É o molde que já roda (pesquisa prévia): fila serial do ONR, estado em disco, leitura abandonada não executa. Aguenta postback e JavaScript do portal ASP.NET. |
| Contrato de venda | **Inalterado.** Mesmas chaves, preços, cartões, API (`visualizacao-matricula`, `certidao-inteiro-teor`) e webhook. | O cliente compra o produto, não o caminho — quem troca a instância é o `CaminhoDiretoResolver`. |

## 2. Por quê — o que o caminho atual já custou

Cada linha é defeito visto em produção; a última coluna é o requisito que o robô cumpre.

| # | Defeito (InfoSimples) | Onde apareceu | Requisito do robô |
|---|---|---|---|
| 1 | `certid/download` devolve só o **1º anexo** do pedido — o recibo do cartório saiu como certidão | #85, 2026-10-08 | Listar **todos** os anexos; baixar **por id**; escolher pela prova (§4.4) |
| 2 | Não existe `certid/lista`: protocolo perdido = R$ 76,98 perdidos | contrato, 2026-08-12 | Listagem de certidões própria; reconciliação para os dois serviços |
| 3 | `605` ambíguo no pedido (540 s sem resposta; média 155 s) — protocolou ou não? | lotes #354 e outros | Pedido curto e verificável: a listagem decide, nunca um novo pedido |
| 4 | Resposta muda (`code 0`, balanceador no lugar da API) e `600` "erro inesperado" | lotes #773, 1º pedido de certidão | Toda resposta do robô tem estado explícito; ambiguidade cai na reconciliação |
| 5 | `612 Em Aberto` classificado como "não encontrado" (terminal) | 2026-08-12 | Status do portal lido como dado, mapeado explicitamente (§4.5) |
| 6 | `608` de login à noite matou pedido pago | pedido #8 | Sessão própria, mantida viva; falha de login é transitória, nunca terminal |
| 7 | `620` com dois sentidos (sem saldo × já solicitada) — só a mensagem distingue | 2026-08-10 | Estados separados no contrato do robô; saldo lido antes de pedir |
| 8 | Print da tela do portal tomado como matrícula | lote #774 | Etapa 1 nunca é entrega; prova de visualização no PDF (§4.4) |
| 9 | Link do documento expira em ~7 dias | contrato | Robô grava o PDF no volume compartilhado (`/dados` = `storage/`) e devolve caminho + sha256; o motor arquiva na hora |
| 10 | R$ 0,20–0,28 por conferência → conferir pouco → entregar devagar | #85: certidão pronta em 1,5 min, entregue em 358 min | Conferência a custo zero; cadência curta no começo (§5.3) |

## 3. Arquitetura

### 3.1 Robô — rotas novas no `rpa-onr` (módulo `src/onr/ridigital/`)

Imagem delta sobre a do ar (padrão do próprio `rpa-onr`, ver o cabeçalho de
`docker/rpa-onr/Dockerfile`). Compartilha com a pesquisa prévia: sessão da conta
(`/onr/sessao/*`), saldo (`/onr/pnb/saldo` — os créditos do RI Digital são um caixa só), fila serial
e o `seNaoAbandonada`.

| Rota | Entrada | Saída (sempre com `estado` explícito) |
|---|---|---|
| `POST /onr/vm/pedido` | `uf`, `municipio`, `cartorio` (ordinal), `matricula`, `finalidade` (1/2/3), `chave_idempotencia` | `PROTOCOLADO` {`protocolo`, `saldo_antes`, `saldo_depois`} · `JA_EXISTE` {`protocolo`} · `JA_EXISTE_NA_ORIGEM` {`protocolos`} · `SEM_SALDO` · `CARTORIO_INDISPONIVEL` · `SESSAO_EXPIRADA` · `LAYOUT_DESCONHECIDO` · `PROTOCOLO_DESLIGADO` · `AMBIGUO` · desde 2026-10-15 (imagem `onr-x`), recusa **sem ato** provada por formulário de volta + lista vazia + saldo intacto, com a reserva do imóvel solta: `CAPTCHA_RECUSADO` / `NAO_PROTOCOLADO` (Laravel tenta 1× com outro token e outra chave) · `RECUSADO_ORIGEM` {`mensagem`} (falha com o motivo da origem). A página devolvida vai redigida para `storage/app/private/rpa/ridigital/pedido-vm/<chave>-clique.html`. **Desde a imagem `onr-y` (2026-10-15) o ato é pela TELA** (`vm-clique.js`: navega, escolhe cidade/cartório na cascata real, "Prosseguir", finalidade, token no `g-recaptcha-response`, clique em "Concluir"; `alert`s viram diálogos capturados) — o POST por `fetch` voltava com o formulário intacto e sem aviso no 1º RI de Barra do Garças/MT (6 recusas, 2Captcha e capsolver); pela tela protocolou na 1ª (VM031342434). O preparo/cotação segue por `fetch`. |
| `POST /onr/vm/listagem` | `protocolo` **ou** janela `desde`/`ate` | pedidos [{`protocolo`, `data`, `cartorio`, `matricula`, `status_origem`, `anexos`: [{`id`, `nome`}]}] |
| `POST /onr/vm/documento` | `protocolo`, `anexo_id` | `arquivo` (relativo a `storage/`, no volume `/dados` que o nó já monta), `bytes`, `sha256`, `prova` {`tipo`, `achado`, `codigo`} — o PDF não viaja no corpo, mesmo padrão do comprovante da pesquisa prévia |
| `POST /onr/certidao/pedido` | idem VM, com `tipo_certidao` e `pedido_por` no lugar de `finalidade` | mesmos estados da VM |
| `POST /onr/certidao/listagem` | `protocolo` (obrigatório) | `SUCESSO` ou `VAZIO` com pedidos [{`numero_pedido`, `id_pedido`, `itens`: [{`protocolo`, `cartorio`, `tipo`, `status_origem`, `mensagem`, `anexo_id`, `anexo_ids_candidatos`}]}] — **todos os anexos, em dois passos** (lista → detalhe): acha a linha do protocolo na grade de `lstPedidos.aspx` (ou, se a página padrão não a mostra, pelo filtro "Protocolo P"), tira dela o `IDPedido` e abre `lstConsultaPedidos.aspx?IDPedido=`, exigindo `#lblNumeroPedido` igual ao protocolo. `anexo_id` é a chave opaca `c=` do link de Download, lida por análise da URL (no #85 são 2; `52444573` recibo e `52444574` certidão são os nomes dos arquivos baixados — ver "Detalhe do pedido" abaixo). Pedido achado sem anexo é `SUCESSO` com `itens: []`; `VAZIO` só com a grade carregada e sem o protocolo mesmo depois do filtro, e qualquer outra dúvida é falha (`SELETOR_AUSENTE`, `FORMA_INESPERADA`, `SESSAO_EXPIRADA`) |
| `POST /onr/certidao/documento` | `protocolo`, `anexo_id` | idem |

Regras do robô:

- **Pedido é a única operação que gasta.** Nunca é pulada por abandono, nunca é repetida por retry.
  - `chave_idempotencia` é gerada no Laravel e gravada no pedido antes da chamada. O portal não
    guarda nada nosso, então **o robô** registra em disco (`/estado/onr/pedidos/{chave}.json`) a chave
    no momento do clique e o protocolo assim que ele aparece. Mesma chave de novo → `JA_EXISTE` com o
    protocolo, sem gastar.
  - Antes de clicar, o robô lê a listagem do dia: pedido da mesma matrícula/cartório/serviço que ele
    não registrou → `JA_EXISTE_NA_ORIGEM` com os protocolos, sem pedir. **Quem decide se algum é
    nosso é o Laravel** (§4.3) — o robô não sabe de clientes.
- **Saldo medido, não presumido**: `saldo_antes`/`saldo_depois` lidos na mesma sessão; o débito real
  vai para o ledger (é o que `CaixaOnr` e o repasse usam).
- **Teto por pedido**: o mesmo `RPA_ONR_TETO_EMOLUMENTO` da pesquisa prévia recusa antes de clicar.
- **Portão de protocolo por serviço**: `RPA_ONR_VM_PERMITIR_PEDIDO` e
  `RPA_ONR_CERTIDAO_PERMITIR_PEDIDO`, ambos `false` por padrão — **não** o `RPA_ONR_PERMITIR_PROTOCOLO`
  da pesquisa prévia, que está ligado em produção e liberaria o pedido de matrícula no dia em que o
  código subisse. Desligado, o robô devolve `PROTOCOLO_DESLIGADO` e só a leitura (listagem,
  documento) roda.
- Seletores e textos do portal num lugar só (`src/onr/ridigital/mapa.js`); elemento não achado vira
  `LAYOUT_DESCONHECIDO` com print + HTML salvos em disco (redigidos), nunca um clique às cegas.
- **Leitura nunca loga** (`src/onr/ridigital/sessao.js`, `restaurarSessao`): as rotas de leitura do
  RI restauram o jar guardado da conta e não abrem a tela de login. Sem jar, ou com o portal mandando
  para `Acesso.aspx`, a resposta é `SESSAO_EXPIRADA` (§3.3).
- **Download da certidão:** `fetch` no Node, no endpoint conhecido de Download, com a chave
  exata encontrada no detalhe do pedido confirmado. Cookies da página somente no GET inicial
  ao RI Digital. Um único redirect HTTPS para
  `assinador-web.onr.org.br/api/documents/{uuid}/signed-file` é aceito, sem encaminhar cookies,
  Authorization ou Referer; outro redirect falha. O browser bloqueia esse PDF por CORS
  (medido no #85 em 10/10). Leitura limitada a 30 MB/60 s totais, MIME PDF (ou octet-stream
  com attachment), cabeçalho `%PDF-`, nome original saneado, gravação atômica e sha256. Lista/detalhe
  têm orçamento de 60 s e `pdftotext` de 20 s, abaixo do HTTP de 150 s. A versão inicial de
  desenvolvimento usava CDP com `browserContextId`; esse caminho foi substituído após a F0.

**Listagem da certidão — medida em 2026-10-09** (F0: 1 leitura de `CertidaoDigital/lstPedidos.aspx`
na conta PJ, R$ 0; tabelas redigidas em
`docker/rpa-onr/testes/fixtures/ridigital-certidao-listagem.json`, o HTML fica só no volume):

- **Uma grade só (`id="Grid"`), uma linha por PEDIDO.** Colunas: Visualizar Certidão · Protocolo ·
  Número Registral · Data · Status * · Pagamento · Documentos Fiscais · Mensagem. O número do pedido
  é a coluna **Protocolo** (`P26100250427D`), dentro da grade. Não existe rótulo "Nº Pedido" nesta
  página, e o `contexto` da tabela no JSON sai vazio (a grade é a primeira filha do `div` dela).
- 🔴 **O id do anexo NÃO está na listagem.** `52444573` e `52444574` (#85) não aparecem em atributo
  nenhum do HTML, e não há coluna Download. A linha só carrega o id interno do pedido (`IDPedido`,
  `45468045` no #85), em três lugares: `href="javascript:fncDetalhes(\"45468045\")"` (Visualizar
  Certidão, título "Detalhes - Clique aqui para visualizar as solicitações deste pedido"; a função faz
  `window.location = "lstConsultaPedidos.aspx?void=<data hora>&IDPedido=" + id`),
  `href="lstConsultaPedidos.aspx?IDPedido=45468045"` (Mensagem) e o último campo de
  `onclick="return doc('P26100250427D,0,,45468045')"` (Documentos Fiscais, modal com a "Nota Fiscal
  de Processamento de Dados" e o "Recibo de Custas e Emolumentos" do ONR, não a certidão).
- **Os anexos ficam um nível abaixo**, na página de detalhe `lstConsultaPedidos.aspx?IDPedido=…`. A
  grade colada em 2026-10-08 (Detalhes · Protocolo · Cartório · Tipo de Pesquisa · Status · Visualizar
  · Download · Mensagem, com os protocolos `S…`) é dessa página (confirmado na leitura do detalhe,
  bloco seguinte): nenhuma dessas colunas nem protocolo `S…` aparece na listagem, e o "Detalhes" leva
  para lá. Consequência: listar anexos e baixar por id passam pela página de detalhe, com o
  `IDPedido` tirado da listagem. Procurar o id do anexo em `lstPedidos.aspx` nunca o acha.
- **Página padrão:** sem filtro de data. "Página 1 de 1", "2 Itens": os 2 pedidos de certidão da
  conta PJ, que são os 2 do nosso banco (#85 `P26100250427D` e #87 `P26100278497D`, ambos de
  08/10/2026). Pedidos finalizados até 31/12/2021 não aparecem (aviso da página).
- **Paginação ASP.NET** (`lbtnFirstPage`/`lbtnPreviousPage`/`lbtnNextPage`/`lbtnLastPage`, `HpgGrid`
  = página atual). O tamanho da página não dá para medir com 2 itens.
- **Busca por número existe**, por postback (`btnFiltrar`, não exercitado): "Protocolo P:"
  (`txtNumero`), "Protocolo S:" (`txtProtocoloS`), "Número Registral:" (`txtProtocoloNS`, até 40),
  "Mensagens:" (Todas, Lidas, Não lidas) e "Status:" (`dpdStatus`, §4.5). A tela tem um script
  próprio que, 700 ms depois da última tecla em `txtNumero`/`txtProtocoloS`/`txtProtocoloNS`, chama
  `lstPedidos.aspx/InvalidateMyLastListCache` (cache da lista no servidor). A listagem em dois passos
  (`POST /onr/certidao/listagem`) usa essa busca quando a página padrão não mostra o protocolo: digita
  em `txtNumero`, espera a invalidação e só então clica em `btnFiltrar` (sem a espera o clique
  descarrega a página antes e a invalidação nunca chega). Exercitada só num portal simulado (Chrome,
  sem rede); o comportamento do filtro no portal real, inclusive a grade de uma busca sem resultado,
  segue não medido.
- **Na origem a certidão fica 120 dias** após a emissão ("As certidões solicitadas no RI Digital
  ficarão disponíveis por 120 dias após sua emissão", aviso da página). Depois disso só o que nós
  arquivamos.
- **Número Registral** (`20261008-1-062661-4220581-97` no #85): o 1º bloco é a data do pedido
  (aaaammdd) e o 3º é o **CNS da serventia** (`062661` no #85, 1º RI de Dourados, e `164368` no #87,
  2º RI, iguais ao `cns_serventia` que a revenda devolveu para esses pedidos). Os outros blocos não
  foram decifrados.
- **A sessão do robô (certificado da conta PJ) enxerga os pedidos que a InfoSimples protocolou** (#85
  e #87): a conferência própria dos pedidos da revenda roda sobre a mesma conta, como a §3.2 supõe.

**Detalhe do pedido de certidão — medido em 2026-10-09** (F0, fase 2: 3 leituras de
`CertidaoDigital/lstConsultaPedidos.aspx?IDPedido=…` na conta PJ, R$ 0, pela rota
`POST /onr/ridigital/espiar` com `id_pedido`; #85 duas vezes, #87 uma; tabelas redigidas em
`docker/rpa-onr/testes/fixtures/ridigital-certidao-detalhe-85.json` e `…-87.json`, o HTML fica só no
volume):

- **Cabeçalho acima da grade, em dois quadros:** "Nº Pedido" em `span#lblNumeroPedido`
  (`P26100250427D` no #85, `P26100278497D` no #87) e "Número Registral (NR)" em `span#lblNSID`, com
  botão de copiar (`#btnCopiarNR`, `data-nr`). O protocolo `P…` do pedido só aparece aí; a grade traz
  os protocolos `S…` das solicitações.
- **Grade `id="Grid"`** (de novo a 1ª filha do `div.table-responsive`, `contexto` vazio no JSON).
  Colunas: Detalhes · Protocolo · Cartório · Tipo de Pesquisa · Status · Visualizar · Download ·
  Mensagem, a grade colada em 2026-10-08.
- **Uma linha por ANEXO, não por solicitação.** #85: 2 linhas, as duas da solicitação `S26100270024D`
  (`01º DOURADOS - MS`, `Nº de Matrícula/CNM`, `Respondido`). #87: 1 linha (`S26100302294D`,
  `02º DOURADOS - MS`). O rodapé conta linhas de anexo ("Página 1 de 1"; `lblTotalRegistros` "2 Itens"
  no #85, "1 Item" no #87); pelo viewstate, a paginação está ligada com `PageSize` 10.
- **O id do anexo é uma chave opaca**, a mesma nas colunas Visualizar e Download da linha:
  `href="../Downloads/DownloadAnexosPedidos.aspx?c=<chave>"` e
  `href="javascript:alertaMatricula(\"<chave>\", \"\");"`. A chave tem 10 caracteres `[0-9A-Za-z]`,
  com maiúsculas e minúsculas. Saiu igual, e na mesma ordem, em duas cargas do #85 com 5 min de
  intervalo na mesma sessão; entre sessões não foi medido. **`52444573` e `52444574` não aparecem na
  página, nem no viewstate:** são os nomes dos arquivos que o download devolve
  (`S26100270024D_52444573.pdf`, download manual de 2026-10-08, ver
  [registradores-certid](../infosimples/registradores-certid.md)). Consequência: o id que a listagem
  pode devolver e o download pode receber é a chave; o número só aparece depois de baixar. Nas
  fixtures as chaves foram trocadas por substitutos da mesma forma (`RedigidoA1`, `RedigidoB2`,
  `RedigidoC3`), porque são o único parâmetro do download e podem valer como link de acesso. As
  reais ficam só no volume.
- **O #85 mostra os dois anexos, e nada na página diz qual é o recibo.** As duas linhas têm o mesmo
  texto e, no viewstate, os mesmos campos ocultos (`1`, `4`, `4`, `C`, "Sem informação adicional");
  só a chave muda. Ordem: linha 1 (`Grid__ctl3`) e linha 2 (`Grid__ctl4`), estável entre as duas
  cargas. A revenda entregava "o primeiro anexo da linha", que era o recibo; isso sugere o recibo na
  linha 1, mas a página não prova. Quem decide é a prova no PDF (§4.2, §4.4).
- **Download** (coluna Download, `a.download-td`): link direto, GET na mesma aba para
  `https://ridigital.org.br/Downloads/DownloadAnexosPedidos.aspx?c=<chave>`, sem `target` e sem
  `onclick`. O handler jQuery ligado a `.download-td` não faz nada (não chama `preventDefault`). Não
  foi medido se a resposta vem como anexo (`Content-Disposition`) ou como PDF na aba: esta fase não
  clicou. O nome `<S…>_<número>.pdf` do download manual indica anexo com nome de arquivo.
- **Visualizar** (`alertaMatricula(chave, "")`): faz POST em `lstConsultaPedidos.aspx` com
  `action=ObterDadosAssinatura` e a chave (o JS espera `OK|<quem assinou>`) e abre o modal
  "VISUALIZAÇÃO CERTIDÃO DIGITAL" (`#popupDivAlerta`, chave em `#hdChave`). O botão "Visualizar" do
  modal (`download()`) abre uma janela nova:
  `window.open("../Downloads/DownloadAnexosPedidos.aspx?c=<chave>&Convert=1", "anexos")`.
- **Outros controles:** "Baixar Todos Anexos" (`btnBaixarTodosAnexos`, submit, ou seja, postback do
  `Form1`) baixa todos de uma vez, em formato não medido; "Imprimir Pedido"
  (`impProtocoloConfirmacao.aspx`); Detalhes (`fncDetalhes("S…")`) abre o popup
  `DetalhesSolicitacao.aspx?void=<data hora>&IDPedido=<id>&Protocolo=<S…>`, não lido; Mensagem vai
  para `ComunicacaoCertidoes.aspx?IDSolicitacao=<n>` (`62659716` no #85, `62699197` no #87), com `id`
  `Grid__ctl<N>_hyAbrir`.
- **Formulário de devolução escondido abaixo da grade** (`divDevolucaoChk`, `divDevolucaoForm`): CPF
  e nome do favorecido, banco, agência e conta, todos vazios e desabilitados, e `btnCadDevolucao`
  desabilitado. É dele a 2ª tabela das fixtures (`rdTipoContaDev`: Conta Corrente · Poupança), que
  não tem nada a ver com anexo.
- **Sem matrícula e sem data por anexo:** "Tipo de Pesquisa" é o tipo (`Nº de Matrícula/CNM`), não o
  número, e `19097` não aparece. Entre uma carga e outra só muda o `void=<data hora>` dos
  `window.open` (anti-cache).

### 3.2 Laravel

- **Fontes diretas** `registradores_matricula_direta` e `registradores_certidao_direta`, provider
  específicos `rpa_ridigital_certidao` e `rpa_ridigital_vm` (`rpa_onr` é da pesquisa prévia), implementando
  `FonteCertidaoDireta` e os mesmos contratos das revendidas (`FonteDuasEtapas`,
  `FonteContextoPedido`, `FonteNaoIdempotente`, `FonteBloqueioReembolsavel`, `FontePrecoDinamico`;
  a certidão também `FonteEntregaEmHorasUteis` e `FonteExigeCodigoNoPdf` — a visualização segue em
  relógio corrido, como hoje). Mapeadas em
  `CaminhoDiretoResolver::CAMINHOS_DIRETOS`; ligadas por `advocacia.fontes_publicas_liberadas`.
- **Conferente da etapa 2 primeiro — o resolver já separa as duas portas.** Para `FonteCertidaoDireta`,
  `CaminhoDiretoResolver::conferenteDaEtapa2()` usa `pronta()` e `efetiva()` (quem protocola) exige
  `protocoloPronto()` — o mesmo desenho das certidões SAJ do TJSP. Então:
  - liberar `registradores_*_direta` em `advocacia.fontes_publicas_liberadas` (ou pela env
    `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS`) liga **só a conferência**: pedidos feitos pela InfoSimples
    (mesma conta) passam a ser conferidos pelo robô — o defeito #1 corrigido antes de o pedido próprio
    existir, inclusive para os pedidos em voo;
  - o pedido próprio exige `protocoloPronto()`, com chave própria por serviço
    (`consultas.registradores.direta.protocolo.{matricula,certidao}`, env, padrão `false`) **e** o
    portão do robô (`RPA_ONR_*_PERMITIR_PEDIDO`).
- **Motor sem mudança de contrato.** `CertidaoPedidoService` continua dono de estados, cadência,
  estorno, avisos (e-mail, WhatsApp), registro de vencimento e webhook. O robô entrega o documento
  escolhido; o motor confere a prova (já existe para a certidão; §4.4 para a matrícula).
- **Reconciliação** (`FonteReconciliavelPorLista`) passa a ler a listagem do robô: a matrícula troca de
  fonte de verdade (`matric/lista` → `/onr/vm/listagem`) e a certidão ganha reconciliação que nunca teve.
- **Já próprios, sem mudança:** cotação, cartórios e prazo (`CotacaoRiDigital`, páginas públicas),
  saldo e caixa (`CaixaOnr`/`SaldoOnr`, fila de crédito), roteamento `/onr/*` → `rpa-onr`
  (`RpaClient`, `RPA_ONR_BASE_URL`), entrega manual (`certidoes:entregar-manual`).

### 3.3 Sessão e conta

- **Uma sessão por conta, compartilhada pelo nó inteiro.** Hoje: conta PJ (`RPA_ONR_CONTA=pj-a1`),
  sessão importada de login humano por Web PKI (`POST /onr/sessao/importar`), mantida pelo
  `rpa:sessao-manter` (janela de 4 h rolante, medida em 2026-08-19).
- 🔴 **Risco a medir ANTES de qualquer código de login (F0):** o portal aceita mais de uma sessão por
  conta? Se um login por e-mail+senha (que a PJ tem desde 2026-09-30, e é o que a InfoSimples usa)
  derrubar a sessão forte, o robô novo derrubaria a pesquisa prévia, que só pede com login forte.
  Até medir: o robô novo **só usa a sessão existente**; sessão caída = `SESSAO_EXPIRADA` → retry
  técnico + aviso, como hoje.
- Login por e-mail+senha como **recuperação automática** só entra se a F0 provar que não derruba a
  sessão forte e que VM/certidão aceitam pedido com ela. reCAPTCHA condicional desse formulário: o
  solver já usado no projeto, com custo à parte no admin.

## 4. Fluxos e estados

### 4.1 Visualização de matrícula

1. Motor grava o `CertidaoPedido` com `chave_idempotencia` **antes** de chamar o robô.
2. `/onr/vm/pedido` → `PROTOCOLADO` (grava `numero_pedido` de forma durável, antes de qualquer outra
   coisa — regra já existente) ou estado de recusa (sem cobrar).
3. Conferência (§5.3): `/onr/vm/listagem?protocolo=` → quando há anexo, `/onr/vm/documento` do anexo
   que passa na prova → `finalizar()` → card, Meus Arquivos, avisos, webhook.

### 4.2 Certidão de inteiro teor

Igual, com `/onr/certidao/*`, e com a regra que o #85 ensinou: **a listagem pode ter mais de um
anexo, e a ordem não diz qual é a certidão.** O robô baixa e examina os candidatos (novos desde a
última conferência); só o que passa na prova é entregue. Recibo do cartório fica guardado como
evidência do pedido (`retidos/{pedido}/`), nunca no lugar da certidão.

### 4.3 Idempotência e reconciliação

- **Antes de pedir** (no robô, §3.1): mesma `chave_idempotencia` → `JA_EXISTE`. Pedido do dia da
  mesma matrícula/cartório/serviço que o robô não registrou → `JA_EXISTE_NA_ORIGEM`. O Laravel então
  aplica o casamento conservador abaixo: protocolo sem dono que casa com ESTE pedido → adota e segue
  para a conferência; senão → recusa sem cobrar com a mensagem de hoje ("Matrícula já pedida") — o
  cartório recusaria um segundo pedido de qualquer jeito.
- **Timeout no pedido** (o robô ou o HTTP não respondeu): o motor **nunca pede de novo**. Pergunta à
  listagem. Casamento conservador, o mesmo da reconciliação da matrícula de hoje: matrícula + cartório
  + município/UF + janela do dia + protocolo ainda sem dono em `cartorio_documentos_pedidos`.
  Achou → segue para a conferência. Não achou depois da janela → estorno com a frase definitiva.
- **Varredura de órfãos** (diária, R$ 0): protocolos na listagem sem linha nossa → aviso à equipe
  (mesmo desenho do `PesquisaPreviaOrfaAdmin`). A conta é uma só para toda a carteira.
- **O que a listagem da certidão dá para casar (medido em 2026-10-09, insumo do plano F2b):** por
  pedido, a **data** (só o dia: coluna Data e 1º bloco do Número Registral) e a **serventia** (CNS no
  3º bloco do Número Registral), mas **nem matrícula nem município** (§3.1). A página de detalhe,
  lida em 2026-10-09, também não: "Tipo de Pesquisa" diz só `Nº de Matrícula/CNM` e não há data por
  anexo. Casar por matrícula depende do popup `DetalhesSolicitacao.aspx` (não lido) ou do documento.

### 4.4 Prova de entrega, por serviço

| Serviço | É o documento quando | Provisório reconhecido |
|---|---|---|
| Certidão | link `assinador-web.onr.org.br/docs/{código}` no texto (todas as páginas, medido em 2 certidões reais) | recibo "Pedido de Certidão" do cartório (#85) |
| Visualização | carimbo "SOLICITADO POR: … DATA: …" ou "Visualização disponibilizada pelo RI Digital" (medido em 5 PDFs) | print da tela do portal (dompdf, "VISUALIZAR PEDIDOS", #774) |

- 🔴 A prova da matrícula exige texto **legível**: o `TextoPdf` atual só infla streams e não acha o
  carimbo (medido em 2026-10-08 nos 6 PDFs do disco); o `pdftotext` acha. O robô devolve o que achou
  (`prova`), e o Laravel confere de novo — duas leituras independentes.
- Sem prova: reter, seguir conferindo, avisar (já existe para a certidão). A entrega manual
  (`certidoes:entregar-manual`) continua sendo a saída humana, com a mesma prova.

### 4.5 Status da origem → estado do motor

O vocabulário exato da coluna "Status" das duas listagens **não foi medido** (no #85 o portal mostrava
"Respondido" com dois anexos). A F0 colhe todos os valores das listagens existentes da conta PJ.
O mapeamento fica explícito, num lugar só, e status desconhecido vira alerta — nunca um `default`
que encerre o pedido.

**Certidão, medido em 2026-10-09 (F0):** na grade da listagem, o único texto visto na coluna
"Status *" foi `Respondido` (2 de 2 pedidos, #85 e #87). O filtro "Status:" da mesma página traz o
vocabulário do pedido no portal: `Pedido Realizado` (1) · `Processando` (2) · `Respondido` (3) ·
`Informar valor dos emolumentos` (10) · `Aguardando Pagamento` (11) · `Cancelado` (12). Um filtro
oculto (`ddlStatus`) ainda lista `Encaminhado`. O significado de cada um está na ajuda do portal
(`help_status.htm`, não lida). Esse é o status do PEDIDO. **Na página de detalhe (2026-10-09)** a
coluna "Status" trouxe `Respondido` nas 3 linhas de anexo (2 do #85, 1 do #87): é o status da
solicitação, repetido em cada anexo, igual para o recibo e para a certidão. "Respondido só com
provisório" não se lê no status; só a prova no PDF separa (§4.4).

| Status da origem (a medir) | Estado do motor |
|---|---|
| em aberto / aguardando | `PROCESSANDO`, reagenda |
| respondido com anexo que passa na prova | `finalizar()` |
| respondido só com provisório | retém, reagenda, avisa (já existe) |
| cancelado / devolvido / exigência | `falhar()` com estorno — mensagem por caso |
| desconhecido | `PROCESSANDO` + aviso à equipe |

## 5. Tempo de cada consulta

O tempo que importa ao cliente tem **três partes**, e só a do meio não é nossa:

```
[protocolar]  →  [cartório emitir]  →  [nós percebermos e entregarmos]
  robô: segundos     origem: minutos a dias     cadência de conferência + download
```

### 5.1 O que já foi medido (InfoSimples, 2026-08 a 2026-10)

| Serviço | Pedido | Protocolar | Cartório emitir | Entregue ao cliente |
|---|---|---|---|---|
| Visualização | #69 Campo Grande/MS | 135 s | — | 1,3 min após o protocolo |
| Visualização | #71 Fartura/SP | 30 s | — | 1,8 min |
| Visualização | #75 Piraju/SP | 331 s | — | 2,1 min |
| Visualização | #10 Dourados/MS | 245 s | — | 6,3 min |
| Certidão | P26080439871D Taquaritinga/SP | — | **4 h a 6 h 18** (manual) | idem |
| Certidão | #85 Dourados/MS | 22 s | **1,5 min** ("Processamento Automático - ONR") | 358 min — pelo defeito #1 |

- O `matric/pedido` da InfoSimples tem média de 155 s no painel dela e já bateu 540 s sem resposta.
  **Isso é a InfoSimples, não o portal** — o tempo do robô próprio é desconhecido até a F0/F1, e
  nenhum número acima pode ser reaproveitado como latência dele.
- Prazo **publicado** pelo cartório (ConsultaTaxas, página pública, R$ 0): "4 HORA(S) ÚTIL(EIS)" para
  inteiro teor por matrícula em Taquaritinga; "5 DIA(S) ÚTIL(EIS)" para documento arquivado e para
  inteiro teor por endereço. É teto, não estimativa: Dourados entregou em 1,5 min.
- **Robô próprio, 2026-10-09 (F0):** a leitura da listagem da certidão levou 5,1 s no robô, sem
  espera de fila, e a do detalhe de um pedido, de 4,5 s a 5,8 s (3 leituras; §5.6). É leitura; o
  pedido próprio continua sem medida até a F1.

### 5.2 Onde o tempo vai (camadas medidas separadamente)

| Camada | O que mede | Como |
|---|---|---|
| Fila do nó | espera até a vez na fila serial do ONR (compartilhada com a pesquisa prévia) | timestamp de entrada × início no robô |
| Sessão | 0 s com sessão viva; login quando caiu | log do robô por chamada |
| Ação no portal | pedido, listagem e download, cada um | log do robô por rota |
| Origem | protocolo → primeiro anexo com prova | `solicitado_em` × data do anexo na listagem |
| Nossa percepção | anexo disponível → conferência que o achou | data do anexo × `concluido_em` |
| Entrega | arquivamento + avisos | `concluido_em` × envio do e-mail/WhatsApp |

### 5.3 Cadência de conferência — inteiro teor a cada30 s desde18/10/2026

**Vigente, por decisão do Felipe:** a conferência própria do inteiro teor usa30 segundos
corridos, inclusive fora do expediente e sem depender de e-mail. `FonteConferenciaEmSegundos`
separa esse ritmo da emissão em horas úteis. Delay durável e sweep de30 s compartilham claim
atômico; fila/duração da leitura podem acrescentar espera. Outros serviços preservam suas agendas.
Limite por data, pelo menos1262 min úteis ou3× prazo cotado, substitui o teto de29 tentativas.
`correlacao.medicao_entrega` e o GET final registram tempo observado até PDF válido e a última
leitura sem PDF; não afirmar instante exato de emissão. O teste real continua único pelo Felipe.

**Histórico do desenho anterior, substituído para o inteiro teor:**

Cada conferência hoje custa R$ 0,20 e por isso a certidão confere de 30 em 30 min úteis. No robô ela
custa só tempo de fila, então a cadência proposta para calibrar na F1 é:

| Serviço | Cadência inicial proposta | Depois |
|---|---|---|
| Visualização (minutos corridos, como hoje) | 0,5 · 1 · 2 · 5 · 10 | 30 até a janela |
| Certidão (minutos ÚTEIS do cartório) | 2 · 5 · 10 · 15 · 30 (pega o cartório automático em minutos) | 60 até o fim da janela |

Parametrizada em config (`consultas.registradores.*` com o provider no nome), com o limite real que a
fila impõe: N pedidos abertos × duração de uma listagem (a medir) não pode passar da capacidade do nó.
A cadência da revenda (R$ 0,20/chamada) não muda enquanto ela existir.

### 5.4 Timeouts por camada

Regra: **job > HTTP Laravel→robô > ação do robô no portal**, e timeout no pedido nunca dispara novo
pedido (a listagem decide, §4.3). Valores só depois da F0/F1; hoje existem `rpa.onr.*`
(`comprovante_timeout` 90 s, `leituras_timeout` 30 s, `pagar_timeout` 240 s) como referência de forma,
não de número.

### 5.5 O que a tela e a API mostram

- Tela: aviso por provider em `consultas.tempos_fontes.registradores_*.rpa_onr.aviso`, com data,
  amostras e condições, escolhido pelo provider efetivo antes da chamada (padrão SIGEF, 2026-10-07).
  Para a certidão, o painel de acompanhamento já existente (prazo do cartório, conferências, devolução).
- API: `limites()` pelo `LatenciaFonteService` — p50/p95 só com ≥ 20 amostras em 30 dias; antes
  disso, "não medido". Nunca número da revenda.

### 5.6 Medições pendentes

| O quê | Como | Custo |
|---|---|---|
| Duração de listagem e download, por serviço | F0, conta PJ, pedidos existentes | R$ 0 |
| Sessão única por conta (§3.3) | F0, segunda sessão em navegador isolado | R$ 0 |
| Vocabulário de status e anexos (§4.5) | F0, todas as linhas das duas listagens | R$ 0 |
| Duração do pedido, débito real, tempo até o 1º anexo | F1, 1 VM + 1 certidão (cartório automático e manual) | emolumento, registrado no ledger antes |

**Medido em 2026-10-09 — listagem da certidão** (`POST /onr/ridigital/espiar` `certidao`, 1 leitura,
conta PJ, imagem `rpa-20261008-onr-j-amd64`): `duracao_ms` **5146** no robô (abrir a página, extrair
as tabelas, gravar HTML e JSON); **5766 ms** de execução na fila da conta (inclui abrir o contexto
isolado e restaurar a sessão); **espera na fila 0 ms** (antes da chamada: 1 vaga livre, 0 aguardando);
cerca de 6,6 s de ponta a ponta pelo `tinker`. Uma amostra só, com 2 pedidos na grade. Download da
certidão: ainda sem medida (detalhe medido abaixo).

**Medido em 2026-10-09 — detalhe do pedido de certidão** (`POST /onr/ridigital/espiar` `certidao` +
`id_pedido`, conta PJ, imagem `rpa-20261009-onr-k-amd64`): `duracao_ms` **4766** no #85 (2 anexos),
**5784** no #87 (1 anexo) e **4456** no #85 de novo; execução na fila da conta de 5341, 6404 e
5092 ms; **espera na fila 0 ms** nas três; 6,0 s e 8,0 s de ponta a ponta pelo `tinker` nas duas
primeiras. A primeira leitura depois de recriar o nó (a listagem, com o navegador recém-aberto) levou
7572 ms no robô e 11747 ms na fila.

## 6. Erros e alarmes

| Situação | Robô devolve | Motor faz | Cliente |
|---|---|---|---|
| Sessão caída | `SESSAO_EXPIRADA` | retry técnico curto; aviso à equipe se persistir | nada muda no card |
| Login pede captcha | `SESSAO_EXPIRADA` (+ motivo) | idem; solver só depois da F0 | idem |
| Sem saldo na conta | `SEM_SALDO` (antes de clicar) | fila de crédito (`FilaCreditoService`), nada cobrado | "aguardando liberação" (já existe) |
| Já solicitada por outra origem | `JA_SOLICITADA_OUTRA_ORIGEM` | recusa sem cobrar | mensagem atual |
| Cartório fora do portal | `CARTORIO_INDISPONIVEL` | INDISPONÍVEL sem cobrar | "indisponível agora" |
| Tela mudou | `LAYOUT_DESCONHECIDO` | INDISPONÍVEL sem cobrar + canário + aviso | idem |
| Pedido sem resposta | (timeout) | reconciliação pela listagem; nunca novo pedido | "em emissão" |
| Documento sem prova | `prova.achado = false` | retém + avisos (já existe) | "em emissão" |
| Prazo vencido só com provisório | — | 2º aviso com o comando de entrega manual (já existe) | "em emissão" |

Falha do robô não abre o disjuntor da fonte por alvo ruim (regra do breaker para robô próprio já
registrada); `fatal` não pendura.

## 7. Testes e homologação

- **Robô (`docker/rpa-onr/testes`, `node:test`)**: partes puras — parser da listagem (todos os
  anexos), mapeamento de status, escolha de candidatos, redação de log — sobre **fixtures HTML reais**
  colhidas na F0 (redigidas). O resto é medido ao vivo, de graça, pelas rotas de leitura.
- **Laravel (Pest)**: fontes diretas e resolver; motor com robô simulado (dois anexos fora de ordem,
  status desconhecido, timeout no pedido, sessão caída); reconciliação; prova da matrícula com
  `pdftotext` sobre os PDFs reais do disco (redigidos).
- **Canário (`rpa:canario`, R$ 0)**: forma das duas listagens e do formulário de pedido, sem pedir.
- **Homologação**: só desligar a InfoSimples depois de N pedidos reais por serviço com o robô sem
  divergência (N decidido na F1, registrado em [smokes](smokes.md)).

## 8. Rollout — cada fase liga por env, sem deploy

| Fase | Entrega | Liga com |
|---|---|---|
| F0 | Medições de §5.6 (R$ 0) + fixtures | — |
| F1 | **Conferência própria da certidão** (listagem + documento por id) — corrige o defeito #1 já, inclusive nos pedidos feitos pela InfoSimples | `registradores_certidao_direta` liberada (`pronta()`) |
| F2 | Conferência própria da visualização + reconciliação própria (matrícula troca de fonte; certidão ganha a sua) + varredura de órfãos | `registradores_matricula_direta` liberada |
| F3 | Pedido próprio da visualização | `protocolo.matricula` + `RPA_ONR_VM_PERMITIR_PEDIDO` |
| F4 | Pedido próprio da certidão — **entregue desligada em 13/10/2026**, liga em modo vigiado ([plano](pedido-proprio-certidao-plano.md)) | `protocolo.certidao` + `RPA_ONR_CERTIDAO_PERMITIR_PEDIDO` (+ `certidao.limite_pedidos`, padrão 1) |
| F5 | InfoSimples desligada para os dois serviços; catálogo, docs e tempos atualizados | remover das liberadas; código da revenda fica por 30 dias |

## 9. Expansão — registrada, fora do 1º corte

- **Pedido por endereço** (o portal tem; a InfoSimples não). Prazo publicado de 5 dias úteis.
- **Outros tipos de certidão** do portal (ônus reais, documento arquivado, transcrição, vintenária):
  o robô já nasce com `tipo_certidao` e `pedido_por` como parâmetros; cada tipo entra na venda só
  depois de medido (preço e prazo pela `ConsultaTaxas`, prova pelo PDF real).
- **Cadeia dominial**: a partir da matrícula atual, seguir a origem (matrícula anterior ou transcrição)
  até o limite pedido (ex.: 20 anos), pedindo certidão ou visualização de cada elo e entregando como
  dossiê. Depende de: os dois robôs; a leitura de matrícula por IA (em andamento, só admin) para achar
  o elo anterior; cotação por elo antes de cobrar; regra de parada (transcrição em outro cartório,
  elo não digitalizado). Spec própria quando os robôs estiverem no ar.
  **Medido em 13/11/2026 (R$ 0, [smokes](smokes.md)):** a certidão oficial tipo 18 existe só em
  parte dos cartórios (Taquaritinga sim; Dourados e Jaraguá não), por matrícula ou transcrição,
  5 dias úteis, e é orçada pelo cartório DEPOIS do pedido (R$ 0,00 na confirmação, custas por
  e-mail em 24 h úteis, quitação em 72 h).
- **Web Service oficial do ONR** (`ws.onr.org.br`, serviços `matriculaonline` e `certidoes`): o destino
  de longo prazo, dependente do convênio de parceiro (negociação parada desde 2026-08-18).

## 10. Riscos e perguntas abertas

- **Sessão única por conta** (§3.3) — decide se existe recuperação automática de login.
- **Termos de uso** (leitura de 2026-08-18, §5 de [onr-ridigital](onr-ridigital.md)): não há vedação
  geral a automação; a vedação expressa é no serviço "Validar Certidão" do portal. Conferir se a
  `ConferenciaOnr` (API pública do `assinador-web`) é esse serviço ou outro antes de ampliar o uso.
  Operar por fora do Web Service, se gerar atrito, custa a conta — e o produto para inteiro.
- **Capacidade da fila**: pesquisa prévia + visualização + certidão na mesma fila serial e na mesma
  conta. Medir antes de encurtar a cadência.
- **Caixa único**: os créditos do RI Digital servem aos três serviços; `CaixaOnr` já é por conta.

## Log

- 2026-10-08 — Spec criada a partir do pedido #85 (certidão emitida em 1,5 min, entregue em 358 min
  porque a InfoSimples só baixa o 1º anexo). Decisões: sem fallback, escopo do que já vendemos com
  expansão registrada (inclui cadeia dominial), navegador no `rpa-onr`. Próximo passo: revisão da
  spec e plano de implementação de F0–F2 (conferência e reconciliação); F3–F5 em plano seguinte,
  com os tempos medidos na F0/F1.
- 2026-10-09 — F0 da certidão: 1 leitura da listagem na conta PJ (R$ 0, 5,1 s, sem fila) virou
  fixture versionada. A listagem tem uma linha por pedido e não traz os anexos: eles ficam na página
  de detalhe (`lstConsultaPedidos.aspx?IDPedido=`), então listar anexos e baixar por id passam por
  ela. Registrados status, filtros, paginação, os 120 dias na origem e o CNS no Número Registral
  (§3.1, §4.3, §4.5, §5.1, §5.6).
- 2026-10-09 — F0, fase 2: nó `rpa-onr` publicado com `rpa-20261009-onr-k-amd64` (o `espiar` abre o
  detalhe do pedido). Os detalhes dos pedidos #85 e #87 foram lidos (R$ 0, 4,5 s a 5,8 s) e viraram
  fixtures: uma linha por anexo; o anexo é a chave `c=` do link de download (os números `5244457x` só
  existem no nome do arquivo); nada na página separa o recibo da certidão; o download é GET direto na
  mesma aba (§3.1, §4.3, §4.5, §5.1, §5.6).
- 2026-10-09 — Listagem da certidão em dois passos (código; o nó ainda não foi republicado):
  `POST /onr/certidao/listagem` recebe o `protocolo`, acha o `IDPedido` na lista (ou pelo filtro
  "Protocolo P") e lê os anexos no detalhe, exigindo `#lblNumeroPedido` igual ao protocolo; `anexo_id`
  é a chave do link de Download. `VAZIO` só com a grade carregada e sem o protocolo depois do filtro
  (filtro não aplicado, grade ausente ou tela de outro pedido são falha, nunca "não existe"). Testes
  sobre as três fixtures; o filtro por número só num portal simulado (§3.1).

- 2026-10-10 — Correções F1 da certidão: leitura parcial e chave inválida falham explicitamente;
  orçamento esgotado retorna timeout recuperável. Download por chave exata no detalhe confirmado,
  fetch autenticado limitado, gravação atômica e hash. 140 testes Node aprovados, incluindo VM;
  publicação e prova real ainda pendentes nesta etapa.

- 2026-10-10 — Fonte `RegistradoresCertidaoDiretaFonte`, provider específico e comando
  `ri:certidao-conferir` concluídos (83 testes/302 asserts com VM). `pronta()` depende somente
  da liberação operacional; token/base ausentes viram retry próprio, sem fallback pago.
  `protocoloPronto()` permanece false; emissão de inteiro teor própria fora deste corte.
  Primeira prova gratuita encontrou redirect do PDF para `assinador-web.onr.org.br` e CORS
  no fetch do navegador; ativação aguarda correção e prova completa.

- 2026-10-10 — CORS medido e corrigido: download Node segue apenas o redirect oficial do
  assinador, sem propagar credenciais; 147 testes Node aprovados, incluindo VM. Smoke completo
  e ativação seguem necessários.

- 2026-10-10 — [x] F1 da certidão ativa em `onr-n`: listagem #85 7445 ms, recibo 6320 ms,
  certidão 7051 ms (20,8 s somadas no robô). Certidão com código
  `86X33-P6XAX-ADGT5-VLF95` e sha256 original confirmados; recibo recusado. Diagnóstico antes/depois,
  R$ 0, sem emissão/entrega artificial. Cache seletivo em cinco containers e três workers renovados;
  conferente próprio/emissor InfoSimples confirmados. 179 testes build, 83 Laravel/302 asserts;
  nenhuma falha nova na regressão ampla. Não havia pedidos abertos no rollout.

- 2026-10-12 — Revisão final da F1 da certidão: o painel do cliente passa a mostrar cadência, teto
  e devolução do conferente real (2/5/10/15/30 min úteis, 29 conferências, ~21 h úteis) em vez da
  janela da revenda; a suíte de testes deixa de conferir pelo robô de produção; a chave do anexo só
  aparece mascarada no lado Laravel (log, `erro`, `ri:certidao-conferir`); o nome só de dígitos
  (`52444573.pdf`) entra no desempate sem prova; o rótulo da direta foi corrigido no commit. R$ 0.

Limites desta homologação: #85 com dois anexos, uma origem/cartório e sessão PJ existente.
O filtro por pedido ausente foi testado com fakes/portal simulado; não é prova de todos os estados
pendentes. Paginação identificada na grade do detalhe falha explicitamente; contador externo
não consta nas fixtures e precisa de medição antes de ampliar a cobertura. Não afirmar
homologação integral de inteiro teor nem emissão própria a partir de `pronta()`.

"Homologada" aqui é o **robô + provider no #85** (listagem, recibo recusado, certidão escolhida pela
prova, sha256 igual ao original). O caminho de entrega do motor não foi exercitado: não havia pedido
de inteiro teor aberto na ativação, então `CertidaoPedidoService::verificar()` → `finalizar()` pela
direta ainda não rodou em produção (conferido em 13/10/2026: nenhum pedido de inteiro teor entrou
desde a ativação). Falha técnica persistente (sessão caída, nó fora do ar) não volta
à revenda: cada conferência consome até 3 tentativas técnicas e, esgotadas as 29 conferências (~21 h
úteis desde o protocolo, no prazo padrão de 4 h úteis), o motor devolve o valor ao cliente, com o
emolumento já pago ao cartório.
A trava anti-recibo do motor (`FonteExigeCodigoNoPdf`, a retenção no `CertidaoPedidoService` e o
`implements` na vendida) está commitada desde `186c3de0` (12/10/2026): HEAD e produção têm a mesma
proteção.
