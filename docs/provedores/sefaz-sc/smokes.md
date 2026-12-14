---
status: em-andamento
atualizado: 2026-11-05
owner: OficialData
tags: [provedor, sefaz-sc, cnd-estadual, descoberta]
---

# SC — ledger de medições

## 04/11/2026, 00h21min56–00h22min01 BRT — descoberta pública

Chromium real descartável no RPA CJF. Uma navegação regular da URL histórica ao host final
`sat.sef.sc.gov.br`, HTTP200/HTML54.571bytes, formulário WebForms/Busca e reCAPTCHA explícito.
Todos os POSTs bloqueados na descoberta; nenhum foi observado. Zero validações, emissões,
solver ou login; gasto externo real **R$0**. Originais/scripts/screenshot em
`/estado/sefaz-proxima-20261104/SC`, posteriormente preservados no pacote privado da rodada.

Prova apenas acesso e contrato da primeira tela; não confere documento, cobertura, sessão
autenticada, recuperação, vazão ou disponibilidade contínua. Guarda e preparação implementadas;
2 testes locais, sem chamadas externas. Pending: desafio/resultado e documento correspondente.

## Escolha da próxima UF

Antes de SC, ES foi medido de00h19min59 a00h20min45 BRT: timeout de navegação45s, nenhum
HTML/resposta capturada, nenhum POST, gastoR$0. Não prova veto ou inviabilidade; a pendência de
acesso ES continua na matriz, sem bloquear a descoberta SC.


## 04/11/2026 — desafio, POST e GET do documento existente

00h40: clique nativo, desafio visual, sem token em15s; zeroPOST/solver. 00h42–00h43: sessão
nova com reserva/captura, desafio de montanhas/colinas resolvido por inspeção visual local,
sem solver pago; **1POST Buscar**, delta200 confirmou criação. O browser fechou após a captura,
antecipando aplicação do delta; limitação do coletor registrada, sem reenviar oPOST.

00h46: contexto cifrado da mesma tentativa, GET único de ExibirCertidaoDebitosFiscais.ashx,
200/original114940bytes/SHA227f1b48...; controle260140514066776 aparece noPOST ePDF. Emissão
04/11/2026 00:43:38/validade03/05/2027/CNPJ próprio/nome/escopo conferidos. Assinatura
criptograficamente válida porpdfsig, emissor não confiado peloNSS local; cadeia não homologada.
Gasto externo **R$0**, classificação assistida local, sem afirmar execução autônoma.

00h55: protocolo3/banco`oficialdata_test_sefaz_20261104_scjob`, conta comum9120000000001,
API/fila/RPA3029/arquivo/download200, SHAexato; outrodono404, replay sem novoledger/fila,
conflito422, tokens revogados. **Reuso do original emitido antes daAPI**, 0novosPOSTs/solver.
Fonte/provider/parser/config/resolvers e ação de recuperação implementados; emissorAPIpendente.

Leitura histórica local:11eventos200/8PDFs vinculados,2negativos não contribuintes aceitos,
1negativo contribuinte e5não negativos fora do parser; escopo fazendário presente nos8.
Equivalência apenas da família negativaPJ semICMS; sem descoberta paga. Artefatos originais
em`/estado/sefaz-sc/ato-20261104-0045` e cadeia privada no storage da homologação.

Provas seladas04/11: `/var/www/html/assets-privados/sefaz-al-sc-sp-20261104` — 198artefatos+SHA256SUMS, SHA256 do manifesto`80f301ab0be1e13b0432ed7a72f4d8bf0cd6251ee4f41c1a490b1acf6c58f923`. Anexo de gates/configuração real`assets-privados/sefaz-al-sc-sp-20261104-gates.json`, SHA256`d22fb442e567ccd94e23239e3e0a36f1792ea7b3d235cb963e1247d2a3ca7456`. Pacotes anteriores preservados; sem credenciais temporárias ou chave solver nos anexos.


## 04/11 — prova nova pelo job — 04/11/2026, 01h57 BRT

**Protocolo8**, banco exclusivo `oficialdata_test_sefaz_20261104_scjob`, conta integradora comum
9170000000001: API/aceite202 → fila database → worker → RpaClient → Chromium descartável →
consulta/lista → Solicitar nova CND → GET original → provider/parser → arquivo privado →
download200. **Nova certidão260140514072741**, emitida04/11/2026 **01:57:56**, validade03/05/2027,
CNPJ63.112.970/0001-07 e F. D. D. SERVICOS LTDA. **115142bytes**, SHA256
`85290f637913b9ebbba508640ff04d30e7b55b4f3888629081b1f80b32fd43a5`.
Diferente da260140514066776 das00h43, cuja API anterior comprovou somente reuso. Texto e
inspeção visual do PDF novo conferidos; original assinado integralmente, assinatura válida por
pdfsig, cadeia do emissor ainda não confiada no NSS local. Mesma família negativaPJ semICMS e
mesmo escopo SEF já comparados a2históricos; nenhuma chamada paga InfoSimples.

**Limite da autonomia:** uma rodada visual foi classificada localmente pelo agente, sem VNC,
serviço pago ou token externo. O token nasceu no widget da mesma aba. Os30,909s registrados
incluem essa assistência. A cadeia do job foi comprovada; **não foi comprovada emissão autônoma
quando há desafio visual**. Não homologar escala/24h a partir desta emissão.

### Contrato adicional efetivamente medido

Quando já existe CND, Buscar devolve “Lista de CNDs já emitidas para o contribuinte”, sem criar
outra. O job confere o CNPJ e o botão nativo antes de permitir um segundoPOST para a mesmaURL,
evento `ctl00$ctl00$ctl00$Body$Main$Main$ctnResultado$btnGerarCnd`, `__EVENTARGUMENT` vazio,
ViewState/EventValidation da página corrente. Um Buscar e uma Solicitar nova no protocolo8;
nenhum replay. O delta da emissão confirmou a nova certidão antes do GET.

`certidao.mjs`/`arquivos.mjs` integram sessão, exclusão flock, reserva e AES256GCM no namespace
`sefaz-sc-intencao-v1:<diretório>:<token interno>`. Reserva porUUID/dono antes do Chrome;
checkpoint cifrado+fsync antes de cadaPOST e retorno cifrado antes de liberá-lo. A lista
reconhecida é aplicada ao DOM para o próximo clique nativo; resposta emissora é capturada e
retida para impedir popup/GET concorrente. GET estrito no host/rota medidos, sem redirects,
cookies por domínio/caminho, limite5MiB e reserva antes da transmissão. Preservar a versão da
chave antes de rotacionar o token interno. Ausência/corrupção de retorno mantém indeterminação,
sem reemitir. GET já reservado sem resposta também não é repetido automaticamente.

### Falhas preservadas e recuperação

Protocolos4/5/6 não transmitiramPOST: seletor de grade ausente, clique após token sem POST e
iframe ausente, respectivamente. Sondas sem emissão separaram essas falhas. Tiles visíveis
substituíram o contêiner antigo. No protocolo7, guarda capturou umPOST Buscar/lista existente;
nenhuma nova emissão. A captura de08 comprovou `clicavel=false` sob a sobreposição ao receber
o token; esperar o hit-test do botão ficar livre permitiu o clique e osPOSTs. A ausência isolada
do iframe no06 não foi reproduzida na sonda GET seguinte; causa dessa intermitência permanece
aberta. Não é prova de veto/captcha inviável. Nenhum desses protocolos foi reenviado.

No08: uma chamadaRPA, download200/hash exato, replay manteve protocolo e ledger, conflito422,
outra conta404/status ePDF, fila0, tokens temporários revogados. Auditoria01h58 recuperou o
novo original em outra instância com browser/rede proibidos, mesmo hash/emissao_nova=false;
outro dono recusado. Isso é recuperação local do novo ato, não outra emissão nem novo GET.
Crash antes do GET/resposta ausente e recuperação exclusiva do GET foram testados localmente
com transporte simulado; não declarar esses cenários como falha real observada na origem.

Gasto externo da rodada SC **R$0** em cinco pedidos privados (4–8), incluindo os sem entrega.
Não existe custo pago de solver SC; há tempo de assistência. Atendentes temporários fecharam
após resposta; emissor permanente/URLglobal seguem desabilitados. Saúde do servidor isolado
não substitui canário funcional; monitor periódico SC, terceiros/contribuintes/outrosdesfechos,
confiabilidade do widget e capacidade sustentada pendentes. Log04/11 — emissão nova pelo job e
recuperação local comprovadas; captcha assistido/autonomia e abertura conjunta continuam abertos.


Provas privadas seladas: `/var/www/html/assets-privados/sefaz-sc-job-al-rr-20261104` — 133 artefatos+SHA256SUMS,
SHA256 do manifesto `7e18139a46cb6f440d24923c579bd7067df96a995e0fd680bc1c8fd6e662eac7`. Inclui original/atos/capturas cifradasSC,
API isolada, comparaçãoAL, descobertaRR e resultadoSP06h05. Pacotes anteriores preservados;
sem chave de solver, token interno ou credenciais temporáriasAPI em claro.


Anexo final de verificação: `/var/www/html/assets-privados/sefaz-sc-job-al-rr-20261104-verificacao-final` —6artefatos+SHA256SUMS,
manifestoSHA256`a0c3a29a68dbaf37a8499dd9e0b8b99c3d8ce52a1a06a7b1b7344775480f863c`. Guarda a regressãoNode35, código adicional
conferido, gates efetivos fechados e leitura final de processo/perfilSP/PE e monitorCE.
Não altera o pacote selado original nem representa nova emissão.


04/11/2026,18h03–20h14BRT — modelo local no widget semPOSTSEF/token; gastos externosR$0.
Autorização posterior nominalSC: até2GridTask, só imagem/instrução, **sem emissão**. Primeiro
preparo semiframe consumiu0. Tarefas84328210139 e84328249753,US$0,006 cada, **US$0,012 total**.
Primeira: faixas1/4/9 e aviso de novasimagens, corrigido de recusa para continuação dinâmica.
Segunda: hidrantes1/6/9, grade reposta estável registrada semVerificar prematuro; limite terminou
sem token. ZeroPOSTsSEF, zero documento e nenhumterceiro solver/proxy/recarga; 2/2consumidas.
Emissãoassistida01h57 não foi repetida. Código do job suporta orçamento nominal e conservaUSD
sem inventarR$; só captcha não autorizaemissão. Local:63NodeUFs+30motor e91PHP/1792asserções.
Anexo `/var/www/html/assets-privados/sefaz-rr-sc-al-sp-20261104-1750-anexo-grid`,65artefatos, manifesto`421f5fe4e660da666babca73f1892cb0d7d0f419cf7bb83245602cb2c130ea0c`.
Autonomia/monitor/capacidade permanecem pendentes; errointermitente deiframe não é veto.

## 05/11 — limite nominal propagado ao resolvedor, sem tarefa real

Job corrigido transmite maximo_tarefas como limiteRodadas ao resolvedor visual pago. Antes,
limite1 poderia entrar no padrão2rodadas e terminar por exceção de orçamento sem registrar
resultado estruturado. Teste local: uma tarefa/US$0,006 simulados, LIMITE_VISUAL_SEM_TOKEN,
captcha.json preservado, zeroPOST/GET e replay sem solver. **Valor simulado não é gasto real.**
15testes dejob aprovados; zero tarefa/validação/emissãoSC nova, gasto externo incrementalR$0.
Não repete prova assistida nem consome outro limite. Correção preparada; autonomia continua
pendente. Evidências127Node da rodada no pacote
`assets-privados/sefaz-sp-dedicado-se-certificado-20261105`, manifestoSHA256
`cf791a64d77f6f36f6bf38bfd70bde07c4220b03b457a608326eac855f22d8f1`.
- 09/12/2026, 10h04–10h06 — CNPJ da casa, release temporária no `rpa-cjf`: 1ª tentativa
  `SC_ATO_INDETERMINADO_CONFERIR_CHECKPOINT` (GridTask criada, consulta ao 2Captcha ilegível, sem POST);
  2ª, com o leitor tolerante, negativa nova emitida (`emissao_nova: true`), 1 tarefa, US$ 0,006, 30 s.
- 09/12/2026, 10h42 — Primeiro pedido pelo atendente 3024 (release `508ba903`, autônomo): GridTask 4×4
  classificada (US$ 0,006), reCAPTCHA respondeu "Tente novamente" e o resolvedor parou na 1ª recusa, sem
  POST. Correção: com rodada autorizada sobrando (máx. 2), lê o desafio novo. 10h44, autônomo com a correção
  em release temporária: negativa nova em 24 s, 1 tarefa. Total SC no dia: 4 tarefas, US$ 0,024.
- 09/12/2026, ~11h — Segundo pedido pelo atendente (release `f52261dc`): GridTask classificada, mas
  `IMAGEM_SC_MUDOU_SEM_RESPOSTA` (foto da grade tirada com ladrilhos carregando), sem POST. Correção:
  espera imagens prontas e duas fotos iguais; se mudar, pede outro desafio e usa a 2ª rodada. Achado junto:
  o resolver da TELA não tinha SC (nem RR/SE) na lista de UFs próprias e o da chave `cnd_estadual_propria`
  não tinha SP/SC; só a API roteava SC ao robô.
- 09/12/2026, 12h04–12h13 — Grade por imagem com a assinatura de desafio: 2 falhas novas (grade dinâmica
  sem estabilizar; erro técnico). Modo token (`RPA_SEFAZ_SC_CAPTCHA=token`, RecaptchaV2TaskProxyless,
  US$ 0,0155 cada): 12h07 sucesso (82 s); 12h09 clique sem POST (consulta indeterminada, sem envio);
  com `grecaptcha.getResponse` respondendo o token e o reenvio do evento Buscar: 12h12 sucesso (20 s) e
  12h13 sucesso (95 s). Total SC no dia ~US$ 0,12.
- 09/12/2026, 12h34–12h38 — Pelo atendente (release `daa07ae2`, token): o clique não postou e o plano B
  `__doPostBack` mandou o formulário inteiro; a Fazenda devolveu a página completa com a lista de CNDs já
  emitidas e o robô, que lê só a atualização parcial, parou em `DELTA_SC_INVALIDO` (sem emissão). Plano B
  trocado por clique via JavaScript e, por último, `PageRequestManager._doPostBack` (parcial). Release
  temporária: 2 negativas novas (68 s e 15 s).
