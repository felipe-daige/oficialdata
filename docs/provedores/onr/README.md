---
status: em-andamento
atualizado: 2026-12-23
owner: OficialData
tags: [provedor, origem, onr]
---

# ONR — fontes e integrações

- [x] 20/12/2026 — [Indicação da Ficha](../../produtos/landing.md#indicação-da-ficha-do-imóvel) apenas na interface, após a pesquisa com matrículas, documento disponível ou leitura concluída. Nenhuma emissão é acionada pelo convite.

## Emissão própria de matrícula e inteiro teor · 20/12/2026

- [x] Na tela e na API, `PrecoOnr::condicao` absorve a execução quando o protocolo próprio do documento está habilitado. Os seletores de matrícula e certidão são independentes. O emolumento e a taxa do plano continuam separados. Condições já gravadas mantêm o preço aceito.
- 20/12/2026 — A prévia comercial e a tabela em PDF acompanham a mesma regra. A cadeia dominial mantém o cálculo anterior.

## Exibição da cota por ato

- [x] 20/12/2026 — A [cota da conta](../../plataforma/camada-consultas/cota-diaria.md#consumo-nas-telas) identifica no catálogo, na ficha e nos painéis os atos com dispensa da taxa. A prévia por estado leva `_cota_onr` ao cálculo dos emolumentos quando há cobertura.

- [x] 20/12/2026 — O catálogo do Estúdio usa `LeituraProcessos::durante`. Dentro desse escopo, `PrecoOnr` reutiliza o cadastro do comprador e a consulta da conta por ID. A próxima leitura resolve esses dados novamente. A composição da taxa, os emolumentos e o cálculo da cota continuam no fluxo de orçamento.

## Taxas dos planos Investigação — 17/12/2026

- [x] Investigação 5, 15 e 50 pagam as taxas do Gratuito. A regra vale para a prévia por estado fora
  da cota, matrícula, inteiro teor e cadeia dominial. A Prévia Nacional, a pesquisa qualificada, as
  certidões por tipo, o Monitor Registral e o e-Protocolo usam as taxas correspondentes via `PrecoOnr`.
  A prévia por estado dentro da cota de localização paga só o emolumento.

Log 17/12/2026. Paridade de taxas verificada no app-test, com valores de cartório simulados.
[Grade por ato](../../plataforma/camada-consultas/cota-diaria.md#investigação-08122026-fase-2) e
[ledger](smokes.md#2026-12-17--taxas-onr-dos-investigativos-na-tabela-do-gratuito).

## Prévia avulsa nos planos Investigação — 16/12/2026

Na tela, a prévia avulsa dentro da localização cobra o emolumento e usa uma unidade da cota. Após
as 5, 15 ou 50 localizações do plano, soma-se a taxa avulsa do Gratuito. A regra comercial e os limites estão no [contrato de cota diária](../../plataforma/camada-consultas/cota-diaria.md#investigação-08122026-fase-2).

## Prazos de retorno e expediente — 13/12/2026

- [x] **Pesquisa Prévia por UF e Nacional** consultam automaticamente as bases integradas e podem
  concluir no fim de semana. Cada UF da Nacional tem seu próprio andamento. No GET da Prévia, um
  `200` com zero registros pode ser um resultado válido. Confira `provisorio` e `cobertura`.
- [x] **Visualização de Matrícula** pode entregar a imagem fora do expediente, conforme a
  disponibilidade no cartório. A API processa em fila e entrega o PDF no acompanhamento.
- [x] **Pesquisa Qualificada** devolve ausência de ocorrência de forma automática na origem.
  Quando há ocorrência, a resposta da serventia pode levar até 5 dias úteis.
- [x] **Inteiro teor e certidões por tipo** seguem o prazo em dias ou horas úteis da serventia.
  Fins de semana e feriados sem expediente ficam fora da contagem. O prazo informado na cotação,
  quando disponível, orienta a previsão. **Cadeia dominial** tem prazo de orçamento e de emissão,
  com a emissão contada após o pagamento. **e-Protocolo** segue os prazos úteis dos atos do cartório.
  **Monitor Registral** dura 30 dias corridos ou até a primeira ocorrência.
- Fontes oficiais: [Termos do RI Digital](https://www.ridigital.org.br/Auth/frmTermosAcessoUnico.aspx),
  [manual de integração dos cartórios](https://ridigital.org.br/Downloads/Manualintegracaocartorios.pdf#page=22)
  e [manual da Pesquisa Qualificada](https://ridigital.org.br/Downloads/SAEC_PesquisaQualificada.pdf#page=17).

Log 13/12/2026 — Prazos publicados na referência de cada API do Registro de Imóveis, no OpenAPI,
nos guias e nas telas de consulta. Retorno dominical já registrado em produção para uma Prévia
no ES, conferido sem novo ato no [ledger](smokes.md#2026-12-13--pesquisa-prévia-concluída-no-domingo).

## Freio das certidões por tipo e da qualificada conta só os travados — 07/12/2026

- [x] Decisão do Felipe: o limite de envios pagos sem protocolo (`limite_pedidos`, 10) conta só o envio
  TRAVADO (sem protocolo há mais de `travado_minutos`, 30, ou em conferência humana), não a fila normal
  do robô. Antes, uma rajada de 11 pedidos recusava o 11º sem defeito nenhum. `App\Support\Consultas\FreioEnvioOnr`;
  testes `FreioEnvioOnrTest` e `PesquisaQualificadaTest`.

## Pesquisa prévia em vários estados do mesmo documento — 07/12/2026

- [x] Caso real: Caio (conta 681, API) pediu BA, SE, SP e RJ do mesmo CNPJ em 03/12 e 04/12; a BA
  saiu e as outras três voltaram como erro (`202`, "refaça a busca") depois de 180 s. Marvin (620)
  repetiu o padrão em 07/12 (pedidos 44 a 50): em cada CNPJ, a 1ª UF passava e as seguintes caíam.
  Em 03/12 o motivo foi `SEM_SALDO` do caixa ONR (já resolvido); em 04/12 e 07/12, `DUPLICATA_NA_ORIGEM`
  citando o protocolo da 1ª UF.
- [x] Causa: `ReconciliacaoPesquisaPrevia::duplicataNaOrigem` comparava só o documento (a listagem do
  PNB não traz a UF). Agora o protocolo da listagem é casado com `pesquisa_previa_pedidos`: nosso e de
  outra UF não bloqueia; nosso da mesma UF ou que não é nosso continua bloqueando.
- [x] Duplicata real não espera mais: o job encerra o pedido (`FALHA`, `PesquisaPreviaService::encerrar`)
  e o provider responde `fatal` na hora, com o motivo e sem o protocolo alheio, e estorno.
- [x] Fila da conta: pedido recusado por saldo ou duplicata passa a vez ao próximo (antes só a
  varredura de 1 min o acordava). Recusa geral (trava, manutenção) não passa.
- [x] Sem teto para quem espera a vez: pedido `enfileirado` que nunca rodou (`tentativas = 0`) não é
  devolvido aos 180 s; o card vira acompanhamento (`na_fila`), a entrega tardia entrega quando sair ou,
  vencido `prazo_devolucao_minutos` (60), tira da fila e devolve. Pedido que já tentou e foi recusado
  segue devolvido na hora. A prévia nacional usa o mesmo motor e a mesma trava, então também deixa
  de perder estados; a entrega tardia não manda mais e-mail por estado da nacional, do relatório nem
  de parceiro (mesma regra de `AvisoConsultaConcluidaService`).
- [x] Prova em produção, 07/12/2026: R$ 0, `duplicataNaOrigem` libera SE/SP/RJ do Caio e RS/MG do Marvin,
  e segue barrando a UF do próprio protocolo; pago, SP + ES + RR do CNPJ da casa pela API, os três
  respondidos (R$ 24,68, [smokes](smokes.md#2026-12-07-pesquisa-prévia-em-três-estados-do-mesmo-cnpj-pela-api-r-2468)).

## Produtos novos "Em breve" — 30/11/2026

- [x] Dezenove produtos do ONR com card e documentação da API, sem endpoint e sem preço; emolumento por estado e prazo publicados medidos na tabela pública (R$ 0). Autoridade: [produtos-novos.md](produtos-novos.md).

## Capital no formulário e Gratuito na API — 25/11/2026

- [x] Taxa da tela e do avulso da API: 30/30/40 → **29,90/29,90/39,90** (Felipe, 25/11/2026), em `planos.onr.taxas`.
- [x] Caso real: lote #1176 (Marvin/NSIGHTS, script logado na tela, visualização da matrícula 100040
  do 18º RI de São Paulo) parou no preparo gratuito com `LAYOUT_DESCONHECIDO: cidade/formulário
  (matches=0)`. O formulário da visualização escreve a capital como `SÃO PAULO - CAPITAL`; o catálogo
  de municípios (`CotacaoRiDigital`) tira o sufixo para o cliente e o robô casa por igualdade. Medido
  no preparo (R$ 0): sem sufixo falha, com sufixo chega à confirmação com o mesmo emolumento (R$ 22,95).
  Estorno de R$ 53,43 automático, nenhum ato.
- [x] Visualização: `MatriculaOnrPedidoService` repete o preparo UMA vez com ` - CAPITAL` quando o nó
  devolve `cidade/formulário (matches=0` e segue o pedido com esse nome (`RiDigitalVmCapitalTest`).
  Robô intocado.
- [x] Inteiro teor em capital: com o sufixo o robô passava da cidade, mas `validarConfirmacaoCertidao`
  comparava a cidade do item (sem sufixo) e recusava `cartório divergente na confirmação`. Robô
  `rpa-20261125-onr-a-amd64`: `semCapital`/`mesmaCidade` (`certidao-formulario.js`) ignoram o sufixo
  ` - CAPITAL` nas comparações de cidade (confirmação da certidão, da cadeia e da VM, listagem da VM), e a
  escolha da cidade nos três formulários tenta o nome exato e, sem ele, o nome com o sufixo. O retry do
  Laravel na visualização fica como rede, sem uso.
- [x] `urlFormularioVm` numerava UF pela ordem das siglas (AP=3, AM=4); o site numera 3=Amazonas,
  4=Amapá, igual a `UFS_CERTIDAO`. Visualização no AM ou AP abria o estado trocado. Mesma imagem.
  Testes `ridigital-vm-formulario`, `-vm-clique`, `-certidao-pedido`, `-cadeia-pedido` (5 novos, que
  falham na imagem anterior).
- [x] Preço (Felipe, 25/11/2026): o **Gratuito paga na API o mesmo da tela**, 30/30/40 + emolumento
  e execução (`PrecoOnr::condicao`, ramo do canal). `api.onr_taxas` (9,90/14,90/19,90) ficou para
  plano contratado sem degrau (investigativo) e como piso de `comDesconto`. Vitrine, matriz, guia,
  PDFs e Clara leem `PrecoOnr::taxaAvulsaApi`. O Integrador passou a anunciar −87% contra o avulso.

## Matrícula igual ao CPF/CNPJ e imóvel divergente — 21/11/2026

- [x] Caso real: lote #1151 (API, visualização, Palhoça/SC, 20/11 às 19h03) chegou com o CPF do
  consulente também em `imovel_matricula`. O robô chegou à confirmação, o ONR mostrou outro imóvel e
  o preparo parou em `LAYOUT_DESCONHECIDO: imóvel divergente` (R$ 0 de emolumento; R$ 21,22 debitado
  e estornado em 13 s). O cliente recebeu "A preparação ou a cotação do ONR não foi confirmada" e
  suspeitou do feriado; a sessão ONR estava viva e o feriado não afeta a visualização.
- [x] Entrada: `App\Support\Consultas\MatriculaIgualDocumento`, chamado no início de
  `recusaDefinitiva()` das duas fontes do RI Digital. Matrícula igual ao documento (só dígitos, sem
  zeros à esquerda) vira `602`, `billable:false`, sem lote, sem transação e sem cotação — na API e
  na tela. Descrição pública de `imovel_matricula` avisa o mesmo.
- [x] Confirmação: `Cartorio\ImovelDivergenteOnr` troca a mensagem genérica do preparo por "o
  cartório mostrou um imóvel diferente; confira matrícula, cartório e município" quando o robô
  acusa `imóvel|matrícula|cartório divergente` (visualização e inteiro teor). Demais falhas de
  preparo mantêm o texto genérico. Robô intocado (imagem não é bind-mount).
- [x] Robô `rpa-20261121-onr-ze-amd64`: `imóvel divergente (município, cartório, matrícula)` nomeia os
  campos e devolve em `contexto.tela` o que a confirmação mostrou (só dado do imóvel; o log da rota
  não imprime contexto). Laravel cita só o campo divergente. Recriado só o `rpa-onr`, ocioso: sessão
  PJ intacta (volume `rpa_onr_estado`, `viva`, mesma janela), flags de pedido preservadas.
- [x] Medido em produção (preparo gratuito, R$ 0) com os dados do #1151: os três rótulos voltam
  VAZIOS — o ONR devolveu o formulário, não mostrou imóvel. Laravel trata tela vazia como "o
  cartório não aceitou os dados do imóvel" (`ImovelDivergenteOnr::NAO_ACEITO`).
- [x] Robô `rpa-20261121-onr-zg-amd64` lê o motivo da recusa (`motivoDaRecusaVm`): o servidor injeta
  `alert('…')` SOLTO no mesmo script das funções, depois de `marcaMenu(...)`; os `alert()` fixos do
  formulário ficam dentro de funções e saem pela profundidade de chaves. Vai em
  `contexto.motivo_origem`, e a página recusada fica redigida em
  `storage/app/private/rpa/ridigital/pedido-vm/recusa-*.html`. Varredura das 157 páginas arquivadas:
  150 sem motivo, 7 com o motivo real (6× "Matrícula inválida." de 15/10, 1× "CNM inválido!"), zero falso.
- [x] Motivo do #1151 medido (preparo R$ 0): **"CNM inválido!"** — o formulário lê número com mais de
  7 caracteres como CNM e confere módulo 97 (`ValidaCNM`). Laravel explica isso ao cliente
  (`ImovelDivergenteOnr::CNM_INVALIDO`); outros motivos da origem vão citados.
- [x] Limiar medido no SERVIDOR (9 preparos R$ 0, 1º RI Palhoça/SC): a visualização conta
  CARACTERES — `123456`, `1234567`, `123.456` confirmam; `12345678` e `1.234.567` dão "CNM inválido!";
  `10000022` (módulo 97 = 1) dá "mais de 1 cartório encontrado". O inteiro teor aceitou `1234567`,
  `12345678` e `1.234.567`: regra só da visualização.
- [x] `Support\Consultas\MatriculaVm`: o robô da visualização recebe só os dígitos quando pontuação ou
  zeros à esquerda passam de 7 caracteres (`1.234.567` → `1234567`, `0000000000021916` → `21916`; a
  intenção guarda o original); 8+ dígitos e CNM com DV errado são recusados em `recusaDefinitiva()`
  da visualização, sem cobrança. CNM válido passa intacto. Provado em produção: as duas entradas
  normalizadas confirmaram (R$ 17,32) e `12345678` foi recusada sem sair da máquina.

Testes: `tests/Feature/Api/MatriculaIgualDocumentoTest.php`,
`tests/Feature/Advocacia/RiDigitalImovelDivergenteTest.php`, `docker/rpa-onr/testes/ridigital-vm-formulario.test.js`
(fixtures reais `ridigital-vm-formulario-scripts.html` e `ridigital-vm-recusa-cnm-scripts.html`).
Sem chamada paga.

## Motivo do preço no orçamento da API — 20/10/2026

- [x] Orçamento informa a condição efetivamente aplicada: emolumentos com serviço, somente
  emolumentos quando cobertos pela cota, custo/piso ou preço negociado. A cota é publicada sem
  reserva; nenhuma tarifa, emissão ou gate mudou. [Contrato compartilhado](../../plataforma/api/README.md#justificativa-do-orçamento-e-situação-da-cota--20102026).

Log20/10/2026 — Metadados de preço/cota e OpenAPI validados com origem simulada, sem ato pago;
registro no [ledger](smokes.md).

**Memória vigente — 19/10/2026:** RPA próprio de inteiro teor funcionando e disponível no
sistema e na API para todos os usuários elegíveis. Emissão, acompanhamento automático a cada
30 segundos e entrega do PDF usam o mesmo motor, sem InfoSimples. Na API, continua necessária
a habilitação manual da conta; depois o titular emite tokens. Saldo e demais regras comerciais
continuam aplicáveis. A emissão pelo cartório segue seu prazo em horas úteis.

## Ato pago só com autorização da produção — 20/10/2026

- [x] Regra do Felipe: robô nenhum gasta emolumento sem pedido de usuário (tela, API, suporte) ou
  aprovação dele. Causa raiz do incidente: o `app-test` tinha as credenciais de produção e alcançava
  os robôs. Removida no compose (credenciais pagas falsas + `extra_hosts` dos robôs para 127.0.0.1).
- [x] `AutorizacaoAtoPago` grava `storage/app/private/rpa/atos-autorizados/<chave>.json` (30 min,
  rota, lote, usuário, valor máximo) antes de certidão, visualização, pagamento e pesquisa prévia.
  Recusa sem lote, lote inexistente ou origem interna sem `onr:aprovar-ato`.
- [x] Robô `rpa-20261020-onr-zd-amd64`: sem o arquivo, outra rota, vencido ou acima do valor →
  `NAO_AUTORIZADO` antes de qualquer passo. Provado em produção: token real sem autorização é
  recusado nas 4 rotas; autorização do lote 989 passa o portão e para em `PEDIDO_INVALIDO` (R$ 0).

## Sem crédito nosso no ONR: espera, não recusa (10/12/2026)

Decisão do Felipe (10/12/2026), que substitui a recusa antes do clique de 25/09/2026 (`CaixaOnr`) nos
produtos de matrícula: o cliente compra e paga normalmente, o pedido fica de pé e o card diz só que foi
recebido. Contrato em `EsperaCaixaOnr` (`rpa.onr.espera_caixa_horas`, 24 h; 0 volta à recusa).

- [x] Visualização de matrícula, certidão de inteiro teor e certidões por tipo (ônus, vintenária...):
  falta de caixa (leitura do `CaixaOnr`, preparo com saldo abaixo do emolumento, `SEM_SALDO`/`CREDITO_INDISPONIVEL`
  do robô antes do ato) deixa a intenção em `aguardando_caixa`, fora das conciliações e da etapa 2.
  O lote fecha "em emissão" com o valor retido.
- [x] `onr:retomar-espera-caixa` a cada 5 min → `RetomarPedidoOnrJob` (vez a cada 15 min): leitura grátis
  do caixa; cobriu, o ato sai pelo mesmo `executar()`/`enviar()` e o protocolo entra na etapa 2. Recusa
  por saldo de novo reabre a MESMA espera (prazo original). Passadas 24 h, falha com estorno.
- [x] Avisos ao admin (WhatsApp, `AvisarPortaAdminJob`): resumo ao começar (no máximo 1 a cada 30 min),
  lembrete a cada 3 h enquanto houver espera, 2 h antes de cada devolução e na devolução.
- [x] Fase 2 (11/12/2026): pesquisa qualificada, monitor registral e e-Protocolo esperam no `enviar()`
  como as certidões por tipo (cadastro comum em `EsperaCaixaOnr::enviavelDoTipo`); os varredores deles
  não tratam a espera como envio perdido. Pesquisa prévia: `SEM_SALDO` espera até 24 h (antes, 8 voltas
  de 10 min e parava calada), conta como "na fila" para a tela virar acompanhamento, e a entrega tardia
  só devolve no prazo da espera; o varredor lembra, encerra e redespacha (o job dela é descartado na
  trava da conta). A nacional herda da prévia: não recusa mais na confirmação.
- [x] Relatório de bens segue recusando, com aviso ao admin: ele monta o PDF sem esperar a prévia, e
  uma prévia paga depois ficaria fora do documento. A prévia de relatório (`consulta_lote`) agora tem fim
  em 24 h (antes ficava na fila para sempre depois de 8 voltas).

## Gasto no caixa sem cliente — vigia de 20/10/2026

- [x] `onr:vigiar-caixa` a cada 10 min (`VigiaCaixaOnr`): saldo lido no portal (`SaldoOnr::noPortal`,
  grátis, ~6 s de robô) × leitura anterior − ledger `provedor_custos` do intervalo. Queda sem registro
  em duas leituras seguidas vira linha `origem = sem_cliente` no ledger (trilha → **Execuções → Só sem
  cliente**) e aviso aos admins por e-mail e Telegram. Depósito avança a base calado. Limite: depósito e
  gasto sem dono no mesmo intervalo se anulam. Motivo: 3 pedidos pagos pela suíte de testes em 20/10,
  invisíveis na trilha ([ledger](smokes.md)). Base gravada em 20/10 às 09:5x BRT: R$ 189,23.

## Inteiro teor próprio: E2E real entregue — 19/10/2026

- [x] Pedido107/lote API989 do Felipe: PDF arquivado em19/10 às09:20:58 BRT, estado baixada,
  blocos comercial/direto SUCESSO, validador `LV2CD-PQM4P-27WCK-4QJD4`,2.747.510 bytes.
  Controllers reais de resultado e download revalidados por leitura: HTTP/code200 e application/pdf.
- [x] Ledger do lote com emolumento único R$34,37/ridigital, sem InfoSimples.2991 conferências,
  zero tentativas técnicas. Tempo observado desde protocolo109969,513 s (30h32m49s corridos),
  incluindo domingo; não equivale a tempo útil nem hora exata de emissão. [Prova](smokes.md).
- [x] Emissão liberada em19/10 para José/conta86 e demais contas habilitadas à API:
  `somente_admin=false`, `limite_pedidos=-1`, protocolo próprio ligado. Token atual do José
  válido e permitido pela regra `EscoposApi::permite`; liberação manual geral preservada.
  App, quatro workers e scheduler alinhados; workers reciclados após seus jobs atuais.

Log19/10/2026 — E2E real pedido→conferência→PDF→API comprovado para Lages1º RI/SC. Prova
limitada a essa emissão, sem homologação universal ou promessa24/7. Pendências de emissão
nas seções de17/18 abaixo são históricas, substituídas por esta prova e pela liberação de19/10.
Complemento19/10 — 84 testes/887 asserções e Pint em7 arquivos: PDF por API/sistema para usuário
comum/admin, dois pedidos distintos, preço, liberação manual e travas financeiras. Verificação
local da conta86 às12:41 BRT, sem emitir nem acessar o texto do token. [Ledger](smokes.md).

## Prazo útil, espera canônica e fila — 18/10/2026

- [x] Pesquisa primária confirmou contagem em horas úteis: [Termos RI Digital v1.4, seção IV](https://ridigital.org.br/Auth/frmTermosAcessoUnico.aspx?AspxAutoDetectCookieSupport=1) e [Manual Certidão Digital v3.0, pp. 11–12](https://ridigital.org.br/Downloads/SAEC_CertidaoDigital.pdf). Prazo por tipo, via e cartório, congelado no pedido; 4h não é limite universal de outras fontes.
- [x] Lote 989/pedido 107 conferido sem rede: `prazo_minutos=240`, documento ainda em emissão e previsão persistida em 19/10/2026 às 13h BRT. Abertura de referência às 9h de segunda; protocolo dominical é aceite digital, não quatro horas corridas de expediente. Nova tela mantém a espera mesmo com lote concluído.
- [x] Conferência paga revalida janela ao executar, protegendo contra jobs antigos ou atrasados após fechamento; reabre sem consumir tentativa. Direta em 30s corridos continua autorizada, sem mudar prazo útil ou repetir protocolo.
- [ ] Calendários por serventia não homologados: janela global e feriados configuráveis. Página do RIB-SC consultada não comprova horário de Lages; diretórios secundários divergem. A tela explicita expediente de referência. Não afirmar cobertura de todos os horários e feriados locais.

Log: 18/10/2026 — [Ledger](smokes.md#2026-10-18--pesquisa-do-prazo-e-validação-da-espera-sem-emissão) e [tela/validação](../../produtos/consulta-cnpj/README.md#fila-fora-do-expediente-e-limites-da-validação) alinhados, sem compra ou chamada paga.

## Inteiro teor: conferência a cada 30 segundos — 18/10/2026

- [x] Trilha do admin corrigida em18/10: pedido989 aparece **Aguardando emissão** no cabeçalho
  e na fonte enquanto o pedido está aberto; lote concluído no protocolo não significa PDF pronto.
  [Contrato da trilha](../../produtos/admin/README.md#trilha-de-consultas-por-usuário).

- [x] Primeiro pedido real feito pelo Felipe: lote API989, pedido107, matrícula28651/Lages1º RI.
  Aceito em18/10 às02:48:00 BRT; protocolo confirmado às02:48:09, emolumento medido R$34,37.
  Às04:51:26 BRT, leitura gratuita do ONR: `P26100527194D`, item `S26100551966D`, Em Aberto,
  sem anexo.206 conferências registradas às04:50:40, sem falha técnica; próxima04:51:10.
  Prova do pedido real confirmada; emissão/PDF ainda pendentes. [Ledger](smokes.md).

- [x] Decisão vigente do Felipe: conferência própria em30 s corridos, inclusive fim de semana,
  sem depender de e-mail, com agenda durável/delay e sweep de recuperação a cada30 s.
- [x] Prazo de emissão continua em horas úteis. Limite por data preserva pelo menos1262 min
  úteis de acompanhamento, ou3× o prazo cotado; não esgota os antigos29 checks em14,5 min.
- [x] Claim atômico impede leitura duplicada por jobs concorrentes; conferência não repete o ato.
- [x] GET final da API publica `medicao_entrega`: tempo observado desde início/protocolo até
  PDF válido, última conferência sem PDF e intervalo30 s. Fila e duração das leituras somam atraso;
  isto não comprova o instante de emissão do cartório.

Log18/10/2026 — Ritmo crescente substituído por30 s a pedido do Felipe; medição preparada para
seu teste único. Nenhuma emissão paga realizada. [Roteiro](pedido-proprio-certidao-plano.md#primeiro-teste-pela-api--revisado-em-18102026).
Pint final e regressão do painel reconferidos após simplificar a condição de acompanhamento contínuo.

## API de inteiro teor sem chave manual — 18/10/2026

- [x] Header `Idempotency-Key` opcional. Sem header, cada POST inicia nova consulta, mesmo com
  dados iguais. GET acompanha o protocolo. Só um identificador explícito permite replay do aceite.
- [x] Intenção UUID do robô, piloto1/admin, acompanhamento e assinatura/SHA-256 permanecem.

Log 18/10/2026 — 33 testes/222 asserções com CNDT e inteiro teor, sem emitir pedido real.
Complemento18/10 — política estendida a todas as consultas, incluindo Prévia e Visualização;
exemplos básicos só com token/dados.47 testes/470 asserções focados e Node/Postman sem rede;
[contrato global vigente](../../plataforma/api/README.md#cada-post-inicia-uma-nova-consulta--18102026).
Correção18/10 — replay automático por corpo retirado a pedido do Felipe; os números acima são
histórico da rodada anterior. Travas de lote/intenção, piloto1/admin e bloqueios da origem preservados.

- [x] Roteiro do [primeiro teste](pedido-proprio-certidao-plano.md#primeiro-teste-pela-api--revisado-em-18102026)
  revisado em18/10: links publicados, escopo, introspecção/orçamento gratuitos, POST único, GET e PDF.
  Configuração atual lida sem executar: protocolo ligado, admin, limite1, zero intenções contabilizadas.
Log18/10/2026 — Memória e roteiro alinhados à nova consulta por POST; prova real continua pendente do Felipe.

## Inteiro teor próprio — retomada com Astra em 17/10/2026

- [x] Pedido, acompanhamento e entrega usam o mesmo motor no sistema e na API; testes pelos
  dois endpoints HTTP validam débito único, replay idempotente, protocolo, emissão e PDF arquivado.
- [x] Cutover fixa o caminho próprio: limite do piloto cheio, falta de configuração ou falha
  não chamam a InfoSimples. Catálogo deixa de exigir o token da revenda no caminho próprio.
- [x] Intenção durável por UUID antes do ato; protocolo salvo antes de qualquer evidência ou
  segundo POST. Reconciliação usa `/onr/certidao/estado`, conferindo UUID, imóvel, finalidade,
  CNS e cotação. CNS + dia na listagem **não** provam a identidade do imóvel.
- [x] Agenda persistida e sweep recuperam intenção/job perdido e escrituração interrompida;
  protocolo não pode pertencer a outro pedido. Recusa provada antes do ato não consome o piloto.
- [x] CNM de 16 dígitos preserva zeros; segundo POST reconfere item/tipo/valor. Conferência exige
  PDF, SHA-256 e prova do validador; recibo continua retido. `/do-dia` limpa filtros e pagina
  integralmente, mas serve apenas a diagnóstico, sem adotar protocolo pelo CNS/dia.
- [x] Piloto publicado em `rpa-20261017-onr-zc-amd64`, de `ac12744e`, com 224 testes Node no
  build; gates e limite 1 conferidos em app, três workers, worker API e scheduler. Workers reciclados.
- [x] Preparo gratuito em 17/10 às 19:03 BRT: matrícula 96442, CNS107920, emolumento R$34,65,
  saldo lido R$175,64, crédito disponível e sessão válida. UUID novo retorna `AUSENTE`; zero intenções.
- [x] Opção mais barata encontrada depois: Lages/SC 1º RI, R$34,37, matrícula **28651**,
  publicada pela [Caixa](https://venda-imoveis.caixa.gov.br/sistema/detalhe-imovel.asp?hdnOrigem=index&hdnimovel=8444435635787).
  Preparo gratuito às 19:08 BRT confirmou CNS104885, mesmo saldo, crédito disponível e zero intenções.
- [x] Piloto pode ser restrito também no sistema a administrador por
  `CONSULTAS_REGISTRADORES_CERTIDAO_SOMENTE_ADMIN=true`, antes de criar intenção ou chamar o nó.
- [x] Felipe realizou a emissão real pela API: pedido107/lote989 entregue até o PDF em19/10.
  Piloto concluído, sem smoke pago paralelo; API aberta às contas habilitadas, conforme estado vigente.

Limites explícitos: reserva do imóvel no nó não caduca automaticamente; recompra exige
reconciliação e liberação humana. Custo sem débito medido entra como `estimado`, com evidência
de cotação e `certidao_financeiro_revisar`; isso não comprova débito e não segura a entrega.
Ledger é append-only; divergência/estimativa exige conciliação financeira humana.

Cotação gratuita concluída na tabela pública: **3.669 ofícios** em **3.369 municípios** do catálogo,
3.215 com valor positivo e 454 sem valor confirmado, sem duplicatas. Menor valor **R$34,37**,
incluindo Lages/SC; alvo de teste vigente acima. Não representa todas as serventias do Brasil;
valor ausente não significa gratuito. Planilha e provas em
`assets-privados/onr/inteiro-teor-20261017/`. Número público não prova vigência nem entrega pelo robô.

Log 17/10/2026 — Revisão Astra e correções do ciclo próprio; validação real será pelo pedido
único do Felipe. [Contrato e operação](pedido-proprio-certidao-plano.md) · [Provas](smokes.md).

## Mapa por localização — conector e núcleo espacial, sem gasto

- [x] Felipe informou autorização ONR em 16/10/2026 e pediu não gastar saldo ainda.
- [x] Modalidade **pública/autenticada** confirmada pelo Felipe. Oito schemas prioritários,
  integrações reaproveitáveis e contratos de fichas/filtros mapeados. 17 consultas gratuitas
  provaram ponto/raio/recorte/páginas/controle vazio em quatro camadas e circunscrição.
- [x] I1 e núcleo técnico I2 implementados em 17/10, com testes locais e
  `ONR_MAPA_ATIVO=false`: capacidades por operação, semântica espacial, cursores privados,
  deduplicação/limite compartilhado e saúde técnica separada do catálogo comercial.
- [ ] Homologação independente de I2 e [pacotes I3–I7](../../produtos/busca-matricula-localizacao.md#ordem-de-execução-e-saídas-verificáveis);
  homologar sessão SIG-RI/fichas protegidas, renovação, endereço e demais camadas antes de
  habilitar suas capacidades. Fonte CAR legada e fluxos de emissão têm identidade própria.
  [Estado/contratos vigentes](mapa-localizacao.md#contratos-complementares-do-frontend--mapeamento-de-16102026).
- [x] Astra revisou o mapeamento atualizado: início de I1/I2 aprovado com gate fechado,
  sem gasto e ajustes de observabilidade incorporados; piloto/publicação não aprovados.

Log 17/10/2026 — Conector e núcleo espacial validados com fixtures, sem rede real, saldo,
rota/tela, geocoder ou emissão. Endereço e publicação continuam pendentes; detalhes no contrato e ledger.

Log 16/10/2026 — Informação do responsável registrada, sem exigir novamente autorização;
verificação somente local, sem consulta à origem, emissão, solver ou gasto.

Log 16/10/2026 — Modalidade esclarecida; mapeamento de implementação e provas públicas
gratuitas concluídos no recorte registrado no ledger. R$0, sem usar conta RI Digital,
solver, revenda, geocoding/tiles/Street View ou emitir documento. Sem código operacional novo.

## Mapa por localização — histórico D1 antes da autorização informada

- [x] Termos específicos e runtime conferidos; decisão de acesso comercial **restrito**,
  sem novas consultas automatizadas de imóveis. [Cláusulas, evidências e solicitação pronta](mapa-localizacao.md#d1--decisão-de-acesso-em-16102026).
- [x] Autorização e modalidade esclarecidas depois por Felipe, registradas acima; obtenção
  da autorização não permanece como pendência. Homologação integral continua por capacidade.

Log 16/10/2026 — PDF específico do mapa exige autorização para integração comercial e
automação; quatro schemas D0 reanalisados localmente. R$0, sem envio de solicitação,
solver, emissão, liberação da fonte ou alteração dos serviços cartoriais existentes.

## Mapa por localização — desenho revisado em 16/10/2026

- [x] Inventário completo da configuração ONR e [desenho/matriz de paridade](../../produtos/busca-matricula-localizacao.md),
  com [contrato parcial](mapa-localizacao.md) e protótipo privado de dados ilustrativos.
  Astra revisou e rechecagem não apontou bloqueios para D1 (homologação); não aprova
  implementação operacional nem publicação. As 672 configurações não são fontes homologadas.

Log 16/10/2026 — Desenho antes do código conforme Felipe; protótipo isolado, sem emissão,
solver, cobrança ou fonte liberada. Evidências e limites no ledger e documento do produto.

## Busca de matrícula por localização na RMC — 16/10/2026

- [x] Comparação ampliada às capitais do Sudeste na mesma camada e pelo mesmo método:
  Rio de Janeiro 580.897 CNMs distintos, São Paulo 32.585, Vitória 4.332 e Belo Horizonte
  2.735. Contagens de presença, sem percentual de cobertura ou teste por endereço.
  [Medição e limites](smokes.md#2026-10-16--comparação-com-as-capitais-do-sudeste).
- [x] Medidas gratuitamente as camadas públicas nos limites dos 20 municípios da Região
  Metropolitana de Campinas: polígonos com matrícula, pontos de imóveis transferidos e
  referências rurais SIGEF/SNCI. [Tabela, método e limites](smokes.md#2026-10-16--matrícula-por-localização-na-região-metropolitana-de-campinas).
- Campinas: 155 polígonos públicos com matrícula preenchida e 2.643 CNMs distintos nos pontos
  de transferências. Americana: 35 e 1.801; Sumaré: 436 e 361. As camadas se sobrepõem e não
  devem ser somadas. Jaguariúna, Morungaba e Paulínia não retornaram nessas duas camadas;
  há referências rurais SIGEF nos 20 municípios, inclusive nesses três.
- **Cobertura parcial para descoberta por localização**, sem base para prometer encontrar a
  matrícula de qualquer imóvel urbano. Ponto geocodificado de transferência não equivale ao
  perímetro do lote; referência rural preenchida não prova registro atualizado. Não foi
  medido percentual de imóveis cobertos nem precisão de endereços.
- [ ] Fluxo por endereço/coordenada no OficialData: ainda não implementado/homologado. Runtime
  de produção confirma `onr_mapa_registro.pronta() = false`; a classe só aceita CAR, sem
  caminho direto no resolver. O erro 600 da revenda em 31/08 é prova histórica daquela
  automação, não indisponibilidade atual do mapa público, que respondeu nesta medição.

Log 16/10/2026 — Auditoria de cobertura da RMC e leitura do runtime, R$ 0, sem emissão,
solver, consulta à revenda, alteração de código operacional ou liberação da fonte.
Comparação das quatro capitais acrescentada pelo mesmo recorte espacial, também a R$ 0.

## Nelson: acesso à API e PDF da Pesquisa Prévia — 16/10/2026

- [x] Revisão final encontrou `ExigeDeposito` ainda bloqueando Pesquisa Prévia e Visualização para a conta 88 (Gratuito, sem compra confirmada). Por autorização explícita, `advocacia.fontes_dispensa_deposito_por_conta[88]` dispensa somente `pesquisa_previa_bens`/`registradores_matricula`, pela tela/API e membros. Auditoria 109; saldo, preço, plano, inteiro teor e outras fontes preservados. Duas fontes selecionáveis em produção. Mensagem 716 na conversa 44 confirmou liberação, token/termos/saldo e melhoria do PDF, com `delivery_ack`. [Detalhes e limites](smokes.md#2026-10-16--nelson-dispensa-do-primeiro-depósito-e-aviso).

Log 16/10/2026 — Trava remanescente removida só no escopo autorizado e Nelson avisado; sem emitir token, aceitar termos pelo cliente ou conceder saldo.

- [x] Conta 88 (usuário 630/Nelson) liberada por `AdminAcaoService::definirAcessoApi`, auditoria 108. Pesquisa Prévia de Bens (`pesquisa-previa-bens`) e Visualização de Matrícula (`visualizacao-matricula`) têm endpoint e escopos disponíveis; o cliente seleciona ambos em `/app/apis/tokens`. Nenhum token emitido nesta operação; plano, saldo e preços preservados.
- [x] O modelo de 16/10/2026, com a apresentação então vigente, foi substituído em 22/12 pelo [Comprovante de Consulta](../../plataforma/pdf.md#comprovante-de-consulta). As novas gerações omitem o solicitante. Os arquivos anteriores e os PDFs oficiais foram preservados.
- [x] Amostras positiva, negativa, provisória, 45 matrículas e nome extenso renderizadas localmente, mais lote 985 já pago (3 → 2 páginas, com matrícula na primeira). Sem nova emissão, cobrança ou mensagem ao Nelson. [Prova e limites](smokes.md#2026-10-16--nelson-acesso-à-api-e-redesign-do-pdf).

Log 16/10/2026 — Acesso conferido em produção, sem credencial criada; PDF apresentado ao usuário antes de qualquer mensagem ao cliente.

## Reconsulta das APIs — 16/10/2026

- [x] As três APIs (Pesquisa Prévia, Visualização de Matrícula e Inteiro Teor) recomendam
  `intervalo_consulta_segundos = 10`, inclusive quando o documento está em emissão.
  O download pendente também devolve a orientação no 202. O cliente acompanha por GET;
  a previsão de emissão não muda a frequência e não há novo pedido/cobrança.

Log 16/10/2026 — Recomendação uniforme no aceite/acompanhamento/download pendente e nos exemplos;
validação sem emissão registrada no [ledger](smokes.md#2026-10-16--reconsulta-nas-três-apis-onr).

## Pesquisa Prévia — otimização de espera, 16/10/2026

- [x] Estatísticas e recibo do pedido já pago são lidos em paralelo. Ambas terminam antes de
  liberar a página, mesmo se uma falhar. Ordem de criação/pagamento e trava por conta preservadas.
- [x] API orienta checagem local a cada 10 s no aceite e durante processamento da Pesquisa Prévia;
  mediana publicada permanece separada. Imagem delta `rpa-20261016-onr-zb-amd64` sobre `onr-za`,
  com 212 testes Node aprovados e ativação com filas interna/Laravel ociosas.
- [ ] Medir ganho em novas execuções autorizadas; uma amostra não permite prometer prazo.

Log 16/10/2026 — Lote 985 acompanhado até entrega: R$ 7,62 uma vez, 113 s, uma ocorrência em 330
cartórios. Otimização sem nova emissão; [ledger](smokes.md#2026-10-16--pesquisa-prévia-lote-985-e-otimização-de-espera).

## Cópia opcional de leitura da matrícula — 16/10/2026

- [x] Download padrão conserva o PDF original. A tela oferece **Opção de leitura do PDF → Baixar cópia sem a tarja**; a API aceita `GET /v1/consultas/{protocolo}/documento?remover_tarja_consulta=1` (ou `true`). Escolha por download, disponível a todas as contas com acesso ao documento, sem nova consulta/cobrança.
- `MatriculaCopiaLeitura` normaliza o PDF com `pdftocairo` já instalado e neutraliza somente os dois XObjects conhecidos de “PARA SIMPLES CONSULTA / NÃO VALE COMO CERTIDÃO”, identificados pelo SHA-256 dos pixels alfa. Não seleciona imagens por dimensão/posição apenas. Conteúdo do registro, ONR, CNM, solicitante e data permanecem; a cópia continua sem valor de certidão.
- Original arquivado permanece intacto. A cópia é temporária privada (0600), removida após envio, com `X-Documento-Versao: copia-leitura` e `Cache-Control: private, no-store`. Inteiro teor e PDFs assinados não são tratados. Entrada até 64 MB, normalização até 32 MB/45 s; formato/camadas desconhecidos retornam 422, com o original disponível sem a opção. Não busca novamente na origem.
- [x] 27 testes/139 asserções, Pint e Chromium 1440/390/320 px nos dois temas; prova local no PDF já pago VM031239928. [Ledger e limites](smokes.md#2026-10-16--cópia-opcional-de-leitura-sem-a-tarja-diagonal).

Log 16/10/2026 — Opção por download na interface/API, após preferência explícita do usuário; original preservado e sem nova emissão, solver ou mensagem ao cliente.

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [Localizador de serventias](localizador-serventias.md): **implementado** (30/10/2026) —
  `GET /v1/cartorios` grátis e endereçamento do pedido por CNS, CNM ou município de serventia
  única, com recusa sem cobrar e candidatos quando a cidade é ambígua. Município do imóvel ≠ da
  serventia fica fora de propósito, apontando a Pesquisa Prévia (escopo (a), decidido pelo Felipe).
- [Mapa por localização](mapa-localizacao.md): inventário completo das configurações ONR,
  schemas prioritários e pendências de acesso; desenho para revisão, sem conector liberado.
- [auditoria-15-24-onr](auditoria-15-24-onr.md): contrato/contexto técnico existente; observar sua data.
- [f4-f5-multi-uf-e-qualificada](f4-f5-multi-uf-e-qualificada.md): contrato/contexto técnico existente; observar sua data.
- [onr-ridigital](onr-ridigital.md): contrato/contexto técnico existente; observar sua data.
- [pesquisa-previa-arquitetura](pesquisa-previa-arquitetura.md): contrato/contexto técnico existente; observar sua data.
- [robos-matricula-certidao](robos-matricula-certidao.md): **spec** dos robôs próprios de visualização de matrícula e certidão de inteiro teor (sem InfoSimples), fases F0–F5 e tempos.
- [robos-matricula-certidao-plano](robos-matricula-certidao-plano.md): **plano** F0 · F1 · F2a (conferência própria), tarefa por tarefa — começar pela Task 1.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `infosimples`, `rpa_onr`, `rpa_ridigital_vm` (visualização própria)
e `rpa_ridigital_certidao` (conferência própria do inteiro teor).

### Visualização própria — conta PJ

- [x] 2026-10-15 — Imagem `onr-z` corrige a seleção da cidade: opções duplicadas com o mesmo código são uma cidade só; códigos distintos continuam ambíguos. Falha do lote #972 reproduzida sem ato pago, confirmação real da matrícula 84833/Barra do Garças alcançada com R$ 25,52 e envio bloqueado. [Prova e limites](smokes.md#2026-10-15--barra-do-garças-duplicada-na-lista-do-município).

Log: 15/10/2026 — Correção ativada com fila ociosa; 207 testes passaram e imagem saudável, sem nova emissão de validação.

- [x] 2026-10-15 — Entrega atualiza o bloco direto pendente do mesmo protocolo, além da chave comercial; lote #971 reconciliado para não continuar “Em emissão” após a baixa. Pedido assistido identificado como Suporte. [Verificação sem nova emissão](smokes.md#2026-10-15--reconciliação-do-histórico-do-pedido-assistido).

A chave vendida continua `registradores_matricula`; o `CaminhoDiretoResolver` usa
`registradores_matricula_direta` na conferência. O provider específico `rpa_ridigital_vm` evita
misturar a implementação da certidão de inteiro teor, mantida em outra frente.
Quando o portão de protocolo próprio estiver ligado, o resolver mantém emissão e conferência
no caminho próprio mesmo se faltar configuração, liberação ou alvo aplicável: a fonte trata a
indisponibilidade, sem voltar automaticamente à InfoSimples. A decisão de desligar o portão
é operacional e explícita; pedidos com intenção própria preservam seu conferente.

No `rpa-onr`, `POST /onr/vm/listagem` aceita `protocolo`, `desde` e `ate` (datas ISO), lê todas
as páginas e falha se a paginação estiver incompleta. A grade medida não publica estado:
ausência ou leitura transitória conserva o pedido em emissão. `POST /onr/vm/documento` aceita
`protocolo` e `anexo_id`; na VM, o identificador é o `idpedido` da ação `btnPDF`, confirmado
contra o protocolo. `Doc. Fiscais` é recibo. Não se escolhe documento pela ordem da tela.
O PDF deve ter carimbo `SOLICITADO POR:` ou `Visualização disponibilizada pelo RI Digital`,
cabeçalho PDF, `%%EOF` no fim e sha256. Node arquiva imediatamente em `/dados/app/private/rpa/ridigital/vm/`;
Laravel confere bytes, hash e prova novamente antes da entrega pelo motor existente.
O PDF sai do VMPDF por `fetch` do **Node**, em fluxo, com o cookie da sessão (imagem `onr-c`, 03/12/2026).
Nunca por `fetch` dentro da página: o array de bytes pelo CDP cortava arquivo acima de ~3 MB ou estourava o
`protocolTimeout`, e o pedido #167 (6,8 MB) ficou um dia sem entrega. [Diagnóstico R$ 0](smokes.md#2026-12-03-visualização-de-68-mb-cortada-pelo-robô-r-0).
🔴 **O PDF da visualização só sai do portal por 24 h depois de pronto** ("A matrícula ficará disponível por 24 horas após a
conclusão do pedido"; depois, alert "O prazo para visualização expirou em ..."). Por isso o robô usa PRIMEIRO a cópia
guardada mais recente que esteja inteira, com o hash do nome e o carimbo (`copia_guardada: true`, sem clicar), e só depois
baixa. Vencido o prazo sem cópia, a rota devolve `EXPIRADO` na hora (antes o alert sem quem o atendesse travava a página
até o `protocolTimeout`) e o provider transforma isso em falha definitiva, com estorno. Imagem `onr-e`, 03/12/2026.

Retenção da origem: Felipe informou em 09/10/2026 que os PDFs somem do histórico do ONR
após 120 dias. O arquivo privado deve ser preservado no primeiro download, sem depender
de recuperação futura pelo portal. Falha de leitura de pedido antigo nunca autoriza outro
pedido pago; conferir primeiro o acervo arquivado.
Histórico e disponibilidade são distintos: na prova de 09/10, VM031067994 ainda constava
na listagem, mas o botão PDF informou expiração em 01/10/2026. Não se presume que toda
visualização listada continue disponível por 120 dias. O fluxo atual retorna retry após timeout
ao receber esse aviso, sem pagamento nem substituição do PDF privado existente.

`POST /onr/vm/preparar` só percorre formulário e cotação, sem concluir. `POST /onr/vm/pedido`
está ativo em produção por `RPA_ONR_VM_PERMITIR_PEDIDO=true` e
`CONSULTAS_REGISTRADORES_MATRICULA_DIRETA_PROTOCOLO=true` no `.env`, após autorização de
rollout do Felipe nesta conversa. Os defaults de código continuam fechados. A única prova paga
autorizada foi executada com configuração restrita a um processo isolado: matrícula 4593,
1º RI Aiuruoca/MG, VM031262861, pedido #88/lote 915, concluído e arquivado. Novos pedidos normais
da fonte vendida passam pelo RPA próprio, sem InfoSimples. A ativação não autoriza outras
provas pagas de debug; nenhuma segunda emissão foi feita para validar o rollout.
Solver também só roda após portões e caixa confirmados.
Intenção durável, trava do imóvel entre chaves e protocolo antecedem os efeitos; timeout ou
ambiguidade só agenda `AcompanharMatriculaOnrJob`, nunca um novo ato. A reserva do imóvel no
volume `/estado` não expira automaticamente; liberar exige reconciliação humana.
Emolumento efetivo confirmado vai a `provedor_custos`, provider `ridigital`, uma vez por intenção.
O nó retorna após o ato; a espera e a reconciliação ficam em jobs curtos no Laravel.
Resposta do ato sem protocolo: uma leitura gratuita tenta recuperar candidato único do mesmo
imóvel, até 20 s; ausência, ambiguidade ou erro conserva a intenção para o job Laravel.
Nunca se repete o POST pago. Esta recuperação foi acrescentada após a prova e validada
exclusivamente com fakes; não houve segunda prova paga.

A conferência começa em 1 minuto (interface do motor e varredura em minutos), depois usa
2/5/10/30 minutos, até 48 verificações. A reconciliação da intenção própria tem 24 tentativas;
ao esgotar, registra necessidade de intervenção sem repetir o pedido. Varredura geral de
órfãos segue pendente. O protocolo próprio já está ativo. Sessão caída exige restauração
assistida; estas rotas nunca fazem login automático nem fallback para InfoSimples.


## Preços ONR vigentes — 31/10/2026

- [x] Taxa por pedido conforme canal, plano contratado e acordo da conta; cartório não consome
  cota ordinária. Autoridade: `PrecoOnr`, `planos.onr.taxas`, `api.onr_taxas`,
  `planos.onr.taxas_por_degrau`, `planos.integradores` e `planos.onr.taxas_por_conta`.
  Tabela atualizada em 25/11/2026 (Gratuito na API = tela).

| Condição | Pesquisa Prévia | Visualização | Inteiro Teor |
|---|---:|---:|---:|
| Sem plano (Gratuito), tela e API | R$ 30 | R$ 30 | R$ 40 |
| API de plano contratado sem degrau (investigativo) | R$ 9,90 | R$ 14,90 | R$ 19,90 |
| Essencial, tela e API | R$ 6 | R$ 8 | R$ 10 |
| Profissional, tela e API | R$ 4 | R$ 5 | R$ 7 |
| Escritório em diante e Integrador, tela e API | R$ 2,90 | R$ 3,90 | R$ 4,90 |

🔴 **O piloto da API paga a taxa do Integrador** (Felipe, 10/11/2026): não existe mais tabela própria
de piloto. `api.onr_taxas_piloto` e `api.onr_taxas_piloto_contas` (5/10/15 + lista de contas) foram
APAGADAS — eram um terceiro preço de cartório que não se vende em lugar nenhum, e quem testava via um
número que não existiria depois. Conta em `api.piloto_contas` dentro da vigência cai na linha do
Integrador acima (2,90/3,90/4,90), na tela e na API, com a execução absorvida; vencido o prazo, volta
sozinha para a tabela do canal. Condições negociadas por conta prevalecem sobre a tabela de planos:
Gustavo/101 em R$ 2,90/3,90/4,90 (reajustado em 09/11/2026, era 2/2/3) é a única conta em
`planos.onr.taxas_por_conta` (conferido em 25/11/2026; o José/86 voltou ao Gratuito e paga a taxa da tela, 29,90/29,90/39,90).

Somar o emolumento oficial em todos os casos. Execução absorvida nas taxas dos planos e nas
taxas negociadas por conta; no avulso, matrícula/inteiro teor acrescentam a execução aplicável.
Integrador R$ 97/mês sem crédito de saldo: desconto conservador de 70%/73%/75% sobre a taxa
avulsa da API; emolumento não recebe desconto. Não existe faixa de desconto por volume mensal.
Condições negociadas explícitas e Corporativo legado assinado permanecem preservados.
Pedidos já aceitos mantêm a condição congelada; a compatibilidade histórica não concede desconto a pedidos novos.

Log 31/10/2026 — Tabela alinhada à configuração e ao resolver; proposta Consultei compara avulso,
Escritório e Integrador em uma página. Cache antigo identificado na retomada e atualização
operacional registrada no [ledger](smokes.md); nenhuma consulta paga ou nova homologação.
Revisão no mesmo dia — R$ 129 → R$ 97 na mensalidade do Integrador, preservando as taxas:
R$ 200/mês a menos que o Escritório; equilíbrio frente ao avulso de 14/9/7 pedidos/mês.

Orçamento, débito e contexto usam a mesma regra. API congela a condição no alvo; pedidos anteriores
com `_margem_onr_pct` preservam o percentual já aceito. Histórico/documentos já pagos não são recalculados.

### Inteiro teor — conferência própria ativa em 10/10/2026

Provider `rpa_ridigital_certidao`, separado da visualização. A lista tem uma linha por pedido;
os anexos ficam no detalhe, identificado pelo `IDPedido` e confirmado por `lblNumeroPedido`.
`anexo_id` é a chave alfanumérica opaca do link de Download; os números finais são nomes
de arquivos. O robô baixa por chave exata no endpoint conhecido e a prova do validador
distingue certidão de recibo. A emissão própria fica fora deste corte.

- [x] Correções de listagem/download com 140 testes Node, incluindo regressão da VM.
- [x] Fonte direta e diagnóstico `ri:certidao-conferir`: 83 testes/302 asserts com VM.
- [x] Prova gratuita no #85: recibo recusado, certidão com validador e sha256 original.
- [x] Conferência própria ativa: gate/cache/resolver confirmados em app, scheduler e três workers.

Até a retomada de 17/10/2026, o `CaminhoDiretoResolver` mantinha a emissão do inteiro teor na InfoSimples e usava
`registradores_certidao_direta` somente como conferente. A liberação explícita decide o caminho;
falta de sessão/token/base vira retry próprio, sem retorno automático à conferência paga.
`protocoloPronto()` permanece false. Falhas técnicas respeitam os limites do motor existente.
Download Node aceita apenas o endpoint do RI Digital e um redirect HTTPS ao signed-file do
assinador ONR, sem compartilhar cookies entre hosts. Prova definitiva é recalculada no motor.
Cadência inicial 2/5/10/15/30 min úteis, seguida da janela 30/60; HTTP lista 90 s/documento
150 s, até três anexos, worker 600 s e retry_after 1000 s. Pedido próprio de inteiro teor,
varredura de órfãos e ampliação de tipos permanecem fora desta entrega.

O que a prova do #85 cobre (revisão de 12/10/2026): "homologada" é o robô + provider (recibo
recusado, certidão escolhida pela prova, sha256 original). O caminho de entrega do motor não foi
exercitado, porque não havia pedido de inteiro teor aberto na ativação (conferido em 13/10/2026:
nenhum pedido novo de inteiro teor entrou desde então). Falha técnica persistente
não volta à revenda: esgotadas as 29 conferências (~21 h úteis desde o protocolo, no prazo padrão
de 4 h úteis), o motor devolve o valor ao cliente, com o emolumento já gasto; o painel do cliente
mostra essa cadência e essa data. A trava anti-recibo do motor (`FonteExigeCodigoNoPdf` e a
retenção no `CertidaoPedidoService`) está commitada desde `186c3de0` (12/10/2026): HEAD e produção
têm a mesma proteção.


## Próximos passos e manutenção

- [x] 19/10/2026, 11h42 BRT: recarga de R$ 75 informada pelo Felipe conferida na conta `pj-a1`; saldo real R$ 216,27, reserva R$ 0,00. Marco administrativo #18 (`recarga`) grava o saldo total conferido, com observação do depósito; `/app/admin/provedores` e `CaixaOnr` atualizados. Provas e limites no [ledger](smokes.md#2026-10-19--recarga-de-r-75-e-saldo-de-r-21627-conferido-no-portal).
- [x] 14/10/2026, 19h52 BRT: recarga de R$ 50 informada pelo Felipe conferida na conta `pj-a1`; saldo real R$ 78,20, reserva R$ 0,00. Marco administrativo #15 (`recarga`) grava o saldo total conferido, com observação do depósito; `/app/admin/provedores` lê o mesmo marco após expirar o cache. Provas e limites no [ledger](smokes.md#2026-10-14--recarga-de-r-50-e-revalidação-local-da-api).
- [x] Visualização por API: lote 945 já entregue; acompanhamento e download revalidados por leitura local sem nova emissão. Conta José #86 liberada em piloto de 14 dias a partir da 1ª chamada (teto 30/11), na taxa vigente 10/15/20; fonte disponível e worker ativo; token ainda não emitido pelo cliente.

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [x] Visualização: parser, download com prova/sha256 e reconciliação homologados com pedido já pago (lote 901), R$ 0.
- [x] Pedido próprio implementado com portões fechados e testes de dinheiro com fakes.
- [x] Única prova paga autorizada: matrícula 4593, 1º RI Aiuruoca/MG, pedido #88/lote 915, PDF entregue com prova/sha256.
- [x] Protocolo próprio ativo no tráfego normal após autorização de rollout; resolver confirmado em produção, sem nova prova paga.
- [x] Inteiro teor F1: conferência própria (lista → detalhe → anexo por chave opaca, certidão escolhida pela prova) homologada no #85 sem gasto e ativa desde 10/10/2026 (`32d07550`); trava anti-recibo commitada em `186c3de0`.
- [ ] Inteiro teor: acompanhar o 1º pedido real pela conferência própria (nenhum até 13/10/2026).
- [x] Inteiro teor F4 construída e publicada DESLIGADA (13/10/2026): assistente de pedido medido a R$ 0, robô `onr-w` (`/onr/certidao/preparar`, `/pedido`, `/do-dia`), Laravel (`CertidaoOnrPedidoService`, limite vigiado, aviso à equipe, reconciliação por CNS + dia). Ver [plano da F4](pedido-proprio-certidao-plano.md).
- [ ] Inteiro teor F4: ativar piloto revisado em 17/10 e acompanhar o pedido único emitido pelo Felipe pela API; estado atual no início deste README. Saldo histórico de 13/10 não prova caixa atual.
- [ ] Depois da F4 provada: F2b (varredura de órfãos) e F5 (desligar a InfoSimples).
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- [x] 23/12/2026 | [Teto da conta isenta](../../plataforma/api/relatorios.md#teto-de-cartório) segura envio e quitação antes do robô. A espera independe do caixa ONR.

- 2026-12-06 — [x] O lote dos produtos das telas próprias (11 certidões por tipo, quesitos, penhor, usucapião, pesquisa qualificada, nacional, monitor, e-Protocolo) abria VAZIO: o pedido grava o bloco sob a própria chave e ela não estava na `ResultadoDetalhePresenter::ORDEM`. Agora têm card (mesmo da cadeia dominial, protocolo do pedido, matrícula e cartório do monitor) e sigla neutra na fita. Nenhum pedido pago tinha passado por elas. Guarda: `TodaFonteRenderizavelTest`.

- 2026-12-01 — [x] Sistema das certidões por tipo (F2a): tela `/app/consultas/certidoes-imovel`, preço do cartório ao vivo, débito único, pedido pago uma vez e entrega pela conferência do inteiro teor; só modo tabelado; portão `CONSULTAS_REGISTRADORES_CERTIDOES_TIPO_HABILITADO` fechado. [Sistema](produtos-novos.md)
- 2026-12-01 — [x] Robô das certidões por tipo (NO AR 19:07, PR #99) (ônus, vintenária, transcrição, documento arquivado, propriedade, pacto, condomínio, Livro 3, situação jurídica, agronegócio): `/onr/certidao-tipo/{preparar,pedido,orcamento,estado}`, 20 combinações provadas ao vivo a R$ 0, pedido atrás de `RPA_ONR_CERTIDAO_TIPOS_PERMITIR`; imagem `rpa-20261201-onr-b-amd64`. Falta o lado Laravel. [Medição e rotas](produtos-novos.md)
- 2026-12-01 — [x] Sistema da pesquisa qualificada (F2) NO AR desde 01/12 13:55 (PR #90, `9e85cb65`), portão fechado: cotação real pelo Laravel R$ 0 (SP 1+2 R$ 15,24 em 18,7 s; Sorocaba 1 R$ 7,62; saldo ONR R$ 222,40 intacto), pedido `PROTOCOLO_DESLIGADO`, estado `AUSENTE`, varredura agendada a cada 2 min, tela conferida em claro/escuro, computador e celular. Tela `/app/consultas/pesquisa-qualificada` com cotação ao vivo, débito único, envio pago uma vez por chave e reconciliação sem repetir; portão `CONSULTAS_REGISTRADORES_QUALIFICADA_HABILITADO` fechado. Falta o 1º pedido real com OK. [Sistema](f4-f5-multi-uf-e-qualificada.md#sistema-f2-01122026-tela-própria-portão-fechado)
- 2026-12-01 — [x] Robô da pesquisa qualificada (`/onr/ce/medir`, `/preparar`, `/pedido`, `/estado`, imagem `rpa-20261201-onr-a-amd64`, NO AR desde 01/12 12:43, PR #81; no nó trocado: cotação SP 1+2 R$ 15,24, pedido `PROTOCOLO_DESLIGADO`, saldo R$ 222,40, `/onr/pnb/saldo` ok): cotação R$ 0 provada ao vivo em SP e MS, pedido pago atrás de `RPA_ONR_CE_PERMITIR` e `AutorizacaoAtoPago`. Falta: lado Laravel (F2) e o 1º pedido real com OK. [Rotas](f4-f5-multi-uf-e-qualificada.md)
- 2026-12-01 — [x] Pesquisa qualificada (`/CE/`): o "Prosseguir" do CPF/CNPJ é o ato pago, sem tela de confirmação; passos 1 a 3 são R$ 0, com total por cartório; reCAPTCHA v2 no passo 4; "nada consta" na hora. Lido no código público, R$ 0. [Detalhe](f4-f5-multi-uf-e-qualificada.md#como-o-formulário-cobra-medido-em-01122026-r-0-sem-login)
- 2026-11-26 — [x] Certidão de inteiro teor verdadeira retida como "documento provisório": pedido #164 (1º RI de Valinhos/SP, 8,9 MB, 6 páginas "Microsoft: Print To PDF"). O cartório emitiu às 11h44 BRT, o robô achou a prova (`com_prova: true`), mas `App\Support\Pdf\TextoPdf::de()` usava `preg_match_all` lazy sobre o arquivo inteiro, que estourou o `pcre.backtrack_limit` e devolveu `false`: nenhum stream inflado, código "ausente". Ficou 15 min baixando a cada ~50 s, até `certidoes:entregar-manual --sem-codigo` às 12h03 (código `A3K6Q-…` confirmado no validador do ONR antes). Varredura trocada por `strpos`; teste `tests/Unit/Support/TextoPdfPdfGrandeTest.php`.
- 2026-12-22 | [x] Novos comprovantes da Pesquisa Prévia geram todas as matrículas em partes e omitem o requerente. O limite anterior de 300 deixou de valer para essa peça. A tela, o PDF de lote, a planilha, os relatórios oficiais e os arquivos já entregues mantêm os critérios próprios.
- 2026-11-24 — [x] Na época, o PDF da Pesquisa Prévia listava no máximo 300 matrículas e avisava o total. Tela e PDF do lote também escrevem as primeiras 300 (`ResultadoDetalhePresenter::PREVIA_LINHAS_EXIBIDAS`) e a lista inteira sai na planilha (`?planilha=1` na rota de comprovante); bloco e API seguem completos. Lote #1174 (SABESP/SP, 1.810 matrículas): dompdf estourou 256 MB (fatal, fora do `catch`), a entrega tardia matou worker 9 vezes (3 em cada) e o card ficou em "Em andamento" com o ONR já respondido. Medido: 200 linhas 64 MB, 400 linhas 110 MB, 800 estoura.
- 2026-12-13 — [x] **Login por e-mail e senha agora protocola**: o Felipe entrou só com e-mail+senha da PJ e a prévia #59 foi paga (PB261200054888); em agosto o PNB recusava `incluir_pedido_pago` com `EmailSenha`. O `rpa-onr` virou para `RPA_ONR_MODO=senha` com `CONSULTAS_REGISTRADORES_PJ_LOGIN/SENHA` (compose), e o `rpa:sessao-manter` reloga sozinho quando a sessão some (no máximo 1 login a cada 30 min; falha avisa a queda). O `#SignInButton` (certificado) depende do Lacuna Web PKI e nunca funcionou no robô; o comentário do `config.js` do robô fica para a próxima imagem.
- 2026-12-13 — [x] Sessão do ONR caiu em 10/12 às 20:01 (login humano por e-CNPJ/Web PKI; o robô não religa sozinho) e o WhatsApp só dizia "recarregue o ONR": a prévia lia saldo ilegível como falta de crédito. Agora saldo ilegível é `SALDO_ILEGIVEL` (espera 24 h, sem aviso de recarga) e a queda da sessão vai ao WhatsApp do admin com o passo para religar, a cada 3 h, mais o aviso de volta (`OnrSessaoAviso`).
- 2026-12-11 — [x] Fase 2 da espera por crédito: pesquisa prévia, nacional, qualificada, monitor e e-Protocolo esperam até 24 h em vez de recusar; relatório de bens segue recusando com aviso. [Seção](#sem-crédito-nosso-no-onr-espera-não-recusa-10122026)
- 2026-12-10 — [x] Sem crédito nosso no ONR, matrícula, inteiro teor e certidões por tipo esperam até 24 h em vez de recusar, com aviso ao admin; recusas restantes também avisam. [Seção](#sem-crédito-nosso-no-onr-espera-não-recusa-10122026)
- 2026-12-10 — [ ] Cadeia dominial, 1º pedido real (#181, Limeira): carrinho cego por filtro da sessão, lote em `erro` aos 20 min, ausente da trilha do admin e aviso com a taxa separada; corrigidos em PR, robô depende da release do `rpa-onr`. [Log](cadeia-dominial.md#log).
- 2026-11-24 — [x] Cadeia dominial (tipo 18, BETA) NO AR para todos: robô `rpa-20261124-onr-a-amd64`, portões ligados, provas R$ 0; quitação real ainda não homologada (1º cliente). [Desenho e log](cadeia-dominial.md).
- 2026-11-21 — [x] Visualização: > 7 caracteres = CNM no ONR (medido); matrícula normalizada para o robô e 8+ dígitos recusados na entrada (`MatriculaVm`).
- 2026-11-21 — [x] Robô `onr-zg` lê o motivo da recusa da origem (`alert` solto); #1151 = "CNM inválido!", explicado ao cliente.
- 2026-11-21 — [x] Matrícula igual ao CPF/CNPJ recusada na entrada (602, sem cobrança) e imóvel divergente na confirmação com mensagem que diz o que conferir; origem: lote #1151. [Seção](#matrícula-igual-ao-cpfcnpj-e-imóvel-divergente--21112026).

- 2026-12-01 — [x] PDF de cartório (matrícula, inteiro teor e cadeia dominial) sai SEM o requerente em toda entrega, não só na tela e na API (Felipe, 30/11: "sempre tira"): anexo de e-mail (`KitDocumentos`, certidão pronta), WhatsApp, Meus Arquivos (download e visualização) e anexo do relatório de compra de imóvel. Se a cópia falha, o documento fica de fora (o e-mail e o WhatsApp seguem com o link ou a imagem); nunca sai o original. Resumo diário de renovação não leva cartório. Teste: `EntregaSemRequerenteTest`, conferido falhando sem a mudança.
- 2026-10-30 — [x] Download/preview dos endpoints de comprovante web e documento API de matrícula e inteiro teor removem automaticamente a linha textual `SOLICITADO POR:` da cópia entregue. Original privado preservado; sem a linha, bytes intactos. Remoção em PDF assinado gera cópia modificada, não original assinado. Dependência `python3-fitz` no Dockerfile e app atual. Não cobre identificação rasterizada ou outros rótulos; provas locais no ledger.

- 2026-10-20 — [x] `pesquisa_previa_bens` `degradado` desde 09/10 02:37 UTC era voto falso: o `retry`/`202` do pedido enfileirado contava como queda e a entrega nunca reabria (pedido #29, 16/10, respondido). `202` agora é neutro no breaker ([saúde](../../plataforma/camada-consultas/saude-fontes.md)); a linha publicada ainda precisa voltar ao controle automático. Mapas `onr_mapa_*` em `manutencao` por `ONR_MAPA_ATIVO` ausente (default `false`): é o gate fechado do I1/I2 de 17/10 (`57d13f6c`), não queda; `onr_mapa_registro` não depende dele. Os 43 testes do RPA que chamavam o `rpa-onr` de produção pelo `.env` ganharam baseline `rpa.onr.base_url = ''` em `tests/Pest.php`.

- 2026-10-19 — [x] Recarga de R$ 75 informada por Felipe e saldo de R$ 216,27 conferido no portal ONR (conta pj-a1); marco administrativo #18 registrado sem chamada paga.

- 2026-10-14 — [x] Recarga adicional de R$ 50 conferida no portal (saldo R$ 78,20) e registrada no admin #15; acesso do José e entrega do lote 945 revalidados por leitura, sem novo pedido pago.

- 2026-10-13 — F4 entregue desligada: assistente de pedido do RI Digital medido até a confirmação (R$ 0; o par pago Saldo de Créditos + Concluir não é medível sem gastar), robô e Laravel com intenção durável, limite vigiado (1 pedido), aviso à equipe e reconciliação pela listagem do dia. Preparo real em Dourados (R$ 57,57, créditos não cobrem) e Jaraguá do Sul (R$ 34,65). Conta ONR com R$ 38,01.

- 2026-10-13 — Inteiro teor em dia nos docs: trava anti-recibo commitada (`186c3de0`); robô no ar igual ao HEAD (imagem `onr-n`); nenhum pedido novo desde a ativação, então a entrega pelo motor segue sem passagem real. Próximos passos (F4, F2b, F5) registrados aqui, no backlog e nos catálogos.

- 2026-10-11 — Preferência final do R3: pesquisa prévia em cartório marcada por padrão, UF conhecida sugerida. Opção recolhida permite desmarcar e enviar lista vazia, sem pedido à origem nem emolumentos/taxas. Orçamento mantém valores separados; sem UF conhecida a tela exige escolher estado ou desmarcar. Contrato, preço por UF, gates e execução ONR preservados; validação local/sintética, sem chamada à origem.

- 2026-10-10 — [x] Apresentação comercial neutra dos serviços registrais: textos, erros antigos/novos, logos, monogramas e IDs de cobertura sem marca ONR/RI Digital. Slugs públicos do catálogo neutros, com redirecionamento dos antigos; chaves internas e documentos oficiais/provas preservados. Testes direcionados e revisão pública desktop/celular claro/escuro, sem chamada paga.

- 2026-10-10 — Memória de retomada e frontmatter da spec/plano sincronizados com a matrícula ativa; plano original identificado como histórico, sem declarar conclusão de inteiro teor ou varredura de órfãos.

- 2026-10-10 — Inteiro Teor adicionado ao material Marvin como planejamento, não liberado nesta oferta: cobertura de origem em municípios das 27 UFs, 23 com preço medido e quatro sob orçamento. Totais desde incluem taxa R$10 e execução vigente; memória da medição no ledger e snapshot privado.

- 2026-10-10 — PDF Marvin inclui planejamento da Visualização: cobertura de origem em municípios de 27 UFs (snapshot 30/08), totais mínimos por UF (emolumentos 25/09 + taxa/execução efetivas), sem anunciar liberação da integração nesta oferta. Mapa distingue Prévia e Visualização; limites e resposta ilustrativa adicionados. Não altera o estado técnico dos conectores; evidências locais no ledger.

- 2026-10-10 — Revisão do PDF Marvin: três páginas (capa de parecer, mapa, tabela), 25 estados + DF disponíveis para pedidos e MA indisponível; cobertura por cartório ressalvada. Todos os preços por UF conferidos no catálogo da conta, sem novas chamadas à origem; ledger atualizado.

- 2026-10-10 — Material de integração Marvin/NSIGHTS entregue em PDF A4 de quatro páginas, somente Pesquisa Prévia: R$5 + emolumento, exemplos do catálogo e leitura dos campos de cobertura. Expansão para outras APIs apenas futura, sem novas condições por volume; evidência sem consulta paga no ledger.

- 2026-10-09 — Felipe autorizou a substituição: portões Node/Laravel ativos, `registradores_matricula` resolve emissão e conferência para `rpa_ridigital_vm`; imagem `l`, cache em app/workers/scheduler e workers renovados. Nenhum novo gasto; varredura geral de órfãos permanece pendente.

- 2026-10-09 — Revisão pré-rollout: removido fallback implícito do resolver na emissão/conferência quando o portão próprio está ativo; 46 testes Laravel/132 asserts passaram. Teste de preço alinhado à regra comercial já vigente, sem alterar preço. R$ 0 adicional; ativação geral permanece pendente.

- 2026-10-09 — [x] Taxas fixas ONR por canal e descontos de tela aplicados; Comercial sem taxa de serviço, cobertura provisória de 15% e R$0,10 operacional. Orçamento, cobrança, docs/PDF e admin sincronizados; validação sem pedido pago no ledger.

- 2026-10-09, 22h25–22h29 BRT — Prova única autorizada: VM031262861, pedido #88/lote 915, matrícula 4593 Aiuruoca/MG; R$ 9,45 debitados, um captcha CapSolver v2. PDF entregue e arquivado. Recuperação da resposta sem protocolo ajustada com fakes, sem repetir emolumento; portões normais permanecem fechados.

- 2026-10-09 — Caminho próprio de visualização, fixtures reais e proteção financeira implementados; VM031239928 bate o PDF do lote 901. Gasto R$ 0; pedido próprio fechado, aguardando prova autorizada. Inteiro teor permanece em outra frente.

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.

- 2026-10-07 — Saldos separados conferidos: pessoal R$ 20,46, PJ R$ 76,92; pedido MG #15 abandonado pelo usuário sem protocolo/débito, reserva zerada ([ledger](smokes.md)).

- 2026-10-08 — Atalho por matrícula na etapa Alvos passa a escolher visualização ou inteiro teor antes do handoff; contratos e conectores preservados. Validação local sem consulta externa registrada no ledger.

- 2026-10-08 — 🔴 Certidão de inteiro teor: `200` do `certid/download` com o RECIBO do cartório (1º RI de Dourados/MS, pedido #85) foi entregue como certidão. Agora só conclui PDF com o link do validador (`FonteExigeCodigoNoPdf`); sem ele retém em `retidos/{pedido}/`, segue conferindo e avisa a equipe. API: em emissão `/documento` nunca serve arquivo. Contrato corrigido em [registradores-certid](../infosimples/registradores-certid.md). Matrícula (visualização) fica sem a trava: o extrator atual não lê o carimbo "SOLICITADO POR", e não há caso de recibo nela.
- 2026-10-08 — Pedido #85: o cartório FINALIZOU ~13h15 e o `certid/download` seguiu no recibo até 14h39 (5 conferências). Entrou `certidoes:entregar-manual` (baixar no portal e entregar pelo caminho normal, com a mesma prova) e o 2º aviso à equipe quando o prazo do cartório vence só com o provisório.
- 2026-10-08 — Causa do #85 provada: o pedido tinha 2 anexos desde 11h37 (recibo + certidão); o `certid/download` da InfoSimples só devolve o primeiro. Certidão baixada no portal e entregue por `certidoes:entregar-manual` (17h33).
- 2026-10-08 — Spec dos robôs próprios de matrícula e certidão ([robos-matricula-certidao](robos-matricula-certidao.md)): sem fallback, escopo do que vendemos (expansão e cadeia dominial registradas), navegador no `rpa-onr`; F1 = conferência própria (corrige o 1º anexo).
- 2026-10-08 — Histórico de tempos conferido no banco: cinco visualizações entregues, mediana 2 min 3 s; inteiro teor #85 distingue criação do PDF, finalização no portal e entrega ao cliente. Segundo pedido #87 ainda sem conferência às 19h27 BRT. Evidências e limites no [ledger](smokes.md); agregados em [Tempo por fonte](../../plataforma/camada-consultas/tempo-por-fonte.md).

- 2026-10-10 — Taxas API 5/10/15 e tela 15/20/25, sem descontos automáticos; testes de orçamento/cobrança e acordos aprovados.

- 2026-10-10 — [x] Frontend alinhado às taxas fixas API 5/10/15 e tela 15/20/25: admin sem desconto/isenção automática, regras compartilhadas de planos com valores de config, consumo sem promessa de faixa por volume, guia com trial de 7 dias aprovado sem saldo. 25 testes da tabela/admin e planos vigentes aprovados; suítes de admin geral e consumo aprovadas. Cinco expectativas antigas em PlanosViewTest divergem da oferta vigente (cotas, cards, armazenamento e API).

- 2026-10-10 — Retomada do inteiro teor: correções de leitura parcial/chave e download autenticado
  do anexo confirmado validadas em 140 testes Node; publicação/ativação seguem pendentes.

- 2026-10-10 — Fonte direta da certidão e diagnóstico concluídos: gate explícito, sem retorno à
  conferência paga por falta de configuração, protocolo próprio fechado, path/PDF/hash conferidos
  e prova recalculada no motor. 83 testes/302 asserts; regressão ampla sem novas falhas
  (62 preexistentes). Nó `onr-m` saudável; recibo #85 recusado; download da certidão redireciona
  ao assinador e exige ajuste por CORS antes da ativação.

- 2026-10-10 — Download do inteiro teor ajustado ao redirect oficial do assinador ONR,
  sem cookies entre hosts, mantendo timeout/tamanho/MIME/PDF/hash; 147 testes Node aprovados.


- 2026-10-10 — [x] F1 inteiro teor concluída e ativa, imagem `rpa-20261010-onr-n-amd64`:
  #85 recusou recibo e baixou certidão com validador/sha256 original, R$ 0. Build 179 testes,
  Laravel 83/302 com gate ligado; regressão ampla sem novas falhas (62 preexistentes).
  Caches receberam somente quatro chaves específicas, demais configs preservadas; três
  workers reciclados. Sem pedidos abertos para observar entrega automática nesta ativação.

- 2026-10-12 — Revisão final da F1 do inteiro teor: painel do cliente com cadência, teto e devolução
  do conferente real; testes sem chamada ao robô de produção; chave do anexo mascarada em log, `erro`
  e `ri:certidao-conferir`; `52444573.pdf` entra no desempate sem prova; guard de render restrito às
  diretas que só conferem; rótulo da direta corrigido no commit. R$ 0, sem chamada à origem.

- 2026-10-14 — 🔴 Visualização própria estava QUEBRADA desde 09/10: `RegistradoresMatriculaDiretaFonte::params()`
  chamava `finalidadeDe()` privado da mãe (`Error` em toda execução pelo motor; a prova de 09/10 rodou
  por processo isolado e não passava ali). Achado na 1ª matrícula pela API (lote 944, R$ 0 na origem,
  estornado), corrigido (`protected`) com teste do elo fonte → parâmetros. Prova paga em seguida:
  lote 945, 3º RI de Juiz de Fora/MG, R$ 9,81, entregue pela API. Ver [smokes](smokes.md).

- 2026-10-14 — Reajuste das taxas: tela 15/20/25 → 30/30/40, API 5/10/15 → 10/15/20; pilotos de API
  seguem 5/10/15 até o fim (`api.onr_taxas_piloto`). Emolumento e execução (R$ 0,48) inalterados.
  Ainda abaixo do varejo: pesquisa prévia R$ 99,90 fixo, visualização ~R$ 74 e inteiro teor SP
  R$ 169,90 nos intermediários levantados no dia.
- 2026-10-15 — Taxa de piloto (5/10/15) passa a valer só para conta listada em
  `api.onr_taxas_piloto_contas` (NSIGHTS, até 07/11, depois 10/15/20). Piloto do José abre o acesso e
  cobra 10/15/20, como na proposta que ele recebeu.
- 2026-11-10 — **A taxa de piloto deixou de existir: o piloto é o plano Integrador por 15 dias**
  (Felipe). As duas chaves (`api.onr_taxas_piloto`, `api.onr_taxas_piloto_contas`) saíram da config e
  `PrecoOnr::taxasDoPiloto()` foi apagado; quem está em `api.piloto_contas` resolve pela mesma função
  do plano (`taxaDoPlanoIntegrador`), então o teste prova a condição real de quem assina — e, sendo
  taxa de plano, vale também na TELA e absorve a execução (o card da API caiu de 19,93 para 19,45 no
  exemplo da matrícula). Prazos vigentes não mudam de porta: NSIGHTS/79 venceu em 07/11 e o piloto do
  José/86 segue pelo acordo da conta.

## Integração com o relatório de imóvel — 11/10/2026

O prazo técnico de 60 minutos do relatório não encerra emissão nem autoriza devolver emolumento pago. O relatório acompanha o mesmo lote a cada 15 minutos após atraso/ambiguidade. Falha interna devolve somente a parte de serviço identificável; emolumento fica em reconciliação com intenção/protocolo/ledger. Ausência de protocolo não comprova ausência de débito. Conferência financeira final continua assistida, sem repetir ato pago. Ver `docs/produtos/relatorios/r2-compra-imovel.md` e ledger de validação local em `smokes.md`.

### Reconciliação dos relatórios — implementação de 11/10/2026

`relatorios:reconciliar-cartorio` acompanha evidências locais do mesmo pedido e arquivo privado. Ausência de protocolo/timeout não prova ausência de débito. Falha após envio fica em intervenção; recusa explicitamente antes do ato grava `vm_fase=recusado_sem_ato`. Documento tardio é entregue sem nova compra, inclusive após estorno sem recobrança. Reembolso real exige confirmação administrativa e comprovante pertencente à conta, com valor limitado ao restante e hash idempotente; ver runbook em [Relatórios](../../produtos/relatorios/README.md#salvaguardas-em-implementação--11102026). Sem emissão/solver novo nesta etapa.

## Manutenção da sessão no vigia compartilhado — 15/10/2026

- [x] Auditoria de sessão/sinais e correção do monitor/contrato, preservando gates.

Manutenção horária agora relata sucesso, falha técnica e sessão expirada ao mesmo vigia; silêncio tem janela de 80min. Erro ao ler o RPA não é mais confundido com ausência de jar nem pedido imediato de login. Status read-only atual informou sessão viva; nenhuma pesquisa, protocolo, download ou pagamento novo.

Ver [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026).

Log 15/10/2026: manutenção da sessão no vigia compartilhado revisado com implementação e produção; evidências e limites no ledger do órgão.

Log 16/10/2026: pedido VM próprio — solver de reCAPTCHA que desiste ANTES do envio (lote 974: 2Captcha "estado desconhecido") passa a vez ao outro na mesma tentativa (90 s + 60 s), sem ato no ONR; antes a consulta morria sem tentar o capsolver. Ordem por tentativa mantida (2Captcha → capsolver na 1ª, inversa na 2ª). Teste: `tests/Feature/Advocacia/RiDigitalVmPedidoTest.php`.

Log 16/10/2026 (lote 975): listagem VM devolvia a tela com o ÚLTIMO filtro da sessão (`#txtNumero` de uma busca anterior); a "lista completa" mostrava 1 pedido, a reconciliação declarou "nada protocolado" sobre o VM031346102 pago e o cliente foi estornado. `aplicarFiltroVm` (`docker/rpa-onr/src/onr/ridigital/vm.js`) sempre reaplica o filtro (vazio = todos) e confere na tela; filtro não aplicado é falha, nunca ausência. Imagem `rpa-20261016-onr-za-amd64`; listagem ao vivo passou de 1 para os 6 pedidos da conta. Pedido 104 confirmado e baixado pelo job de acompanhamento. Pedidos 96/97 (lotes 953/955) conferidos na lista completa: não protocolados. Captcha do pedido VM passa a correr 2Captcha e capsolver JUNTOS (primeiro token vence): o sequencial gastou 1m43s no lote 975.

Log 16/10/2026 (pendências da API, pós-lote 976): pedido ambíguo ausente da listagem fica INCONCLUSIVO (a lista só recupera; nunca mais "nada foi protocolado" sobre clique incerto); entrega tardia de lote estornado sai com preço líquido do ledger (`billable: false`, `price: 0`); falha do caminho próprio não sonda mais o `info-conta` pago da revenda (R$ 0,20 × 8 em 2 dias, e represava pedido por saldo de outra conta); API endereçada pelo imóvel não roda o `cadastro` (`api.dispensa_cadastro`). Tempos medidos no [ledger](smokes.md#2026-10-16--visualização-pela-api-lotes-975-e-976-conta-1-testes-do-felipe): protocolo em ~80 s, documento em ~3 min (n=2).
