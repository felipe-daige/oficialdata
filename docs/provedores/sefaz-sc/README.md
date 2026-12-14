---
status: em-andamento
atualizado: 2026-11-05
owner: OficialData
tags: [provedor, sefaz-sc, cnd-estadual, piloto]
---

# SEF-SC — aberta em 09/12/2026: emissão autônoma com GridTask e teto mensal

[Origens](../origens.md) · [Matriz das 27 UFs](../sefaz-estaduais/portais-uf.md)

## Documentos neste diretório

- Este README: contrato parcial, implementação e limite da prova.
- [Catálogo operacional](catalogo-operacional.md): produto, origem e executor.
- [Smokes](smokes.md): ledger de medições, sem chamadas pagas de descoberta.

## Contrato medido em Chromium — 04/11, 00h21 BRT

A entrada histórica `https://tributario.sef.sc.gov.br/tax.NET/Sat.CtaCte.Web/SolicitacaoCnd.aspx`
redireciona para **`https://sat.sef.sc.gov.br/tax.NET/Sat.CtaCte.Web/SolicitacaoCnd.aspx`**.
GET final200, HTML54.571bytes, título “Conta Corrente - CND - Solicitação”. Formulário público
WebForms, CNPJ valor2/CPF valor3. A tela mostra “Entrar” e contador de sessão; isso não prova
conta autenticada nem prazo de autenticação no servidor. Não confundir com o SIDEB/SP.

Campo CNPJ `Body_Main_Main_sepBusca_idnCnd_MaskedField`; name
`ctl00$ctl00$ctl00$Body$Main$Main$sepBusca$idnCnd$MaskedField`.
Seletor de tipo `Body_Main_Main_sepBusca_idnCnd_IdentificationTypeField`.
“Buscar” chama WebForm_DoPostBackWithOptions, evento
`ctl00$ctl00$ctl00$Body$Main$Main$sepBusca$btnBuscar`; POST para a própria rota final.
`__VIEWSTATE`, `__EVENTVALIDATION` e `g-recaptcha-response` pertencem ao formulário corrente,
nunca devem ser reaproveitados de um snapshot. reCAPTCHA explícito medido, sem resolver ou
submeter nesta descoberta. Não presumir que contrato ou solver de AL serve para SC.

## Implementação preparada

`docker/rpa/src/sefaz-sc/navegacao.mjs` prepara o formulário sem submit.
`medicao.mjs` exige alvo autorizado, CNPJ2, evento Buscar, campos WebForms e token presentes;
reserva antes de transmitir, checkpoint privado/cifrado por callback, no máximo um POST,
bloqueio de duplicatas e de outros POSTs da SEF. Retorno200 é **consulta a conferir**, nunca
sucesso de certidão. Dois testes locais conferem corpo/identidade/duplicatas/checkpoint.
Na descoberta inicial ainda não havia provider; o avanço com original e API por recuperação está abaixo.

## Lacuna da descoberta inicial — histórico00h21

Medir desafio nativo na sessão preparada, retorno do Buscar, eventual etapa distinta de
emissão/download e PDF/identidade/escopo/datas. Conferir equivalência ao slug vendido sem
chamada paga de descoberta. Se a origem pedir desafio visual, isso não prova inviabilidade;
registrar o comportamento e automatização/ação específica necessária. Nenhum gasto de solver
SC está autorizado por transferência do limite nominal AL. Gates fechados/abertura conjunta,
mesma chave comercial, sem fallback pago. Sem capacidade ou disponibilidade homologadas.

- [x] Acesso final, campos e JavaScript nativos medidos em Chromium real.
- [x] Preparação e guarda de uma consulta implementadas e testadas localmente.
- [x] Resposta nativa, original, identidade e equivalência negativa PJ sem inscrição ICMS.
- [x] Provider/API privada/arquivo/download por reuso explícito do original.
- [x] Emissão nova pelo job API até o download privado, com resolução visual local assistida.
- [ ] Emissão autônoma com desafio, outros desfechos, terceiros, monitor e capacidade.
- [ ] Monitor funcional e capacidade sustentada.

Log04/11 — SC escolhida pelo formulário público acessível; ES voltou a expirar sem resposta.
Descoberta e captura preparada, sem solver, submissão ou emissão; pendências nacionais preservadas.


## Documento e recuperação medidos — 04/11,00h40–00h55 BRT

Um primeiro clique nativo abriu desafio de imagens, zeroPOSTs/solver. Uma nova sessão foi
preparada com captura antes do desafio, resolução visual local assistida e **um único POST
Buscar**. Não há solver externo ou login humano. A resposta200 é delta WebForms, com mensagem
de criação e controle260140514066776; o DOM fotografado ainda estava processando. Não inferir
falha do backend dessa tela: o envelope completo foi capturado antes de fechar o browser.

`documento.mjs` interpreta registros por comprimento, sem eval, e extrai somente o GET de
`/tax.NET/Sat.CtaCte.Web/ExibirCertidaoDebitosFiscais.ashx?rq=...` no mesmo hostHTTPS. URL, cookies
e identificadores originais pareados foram usados uma única vez. GET00h46:200, PDF original
**114940bytes**, SHA256`227f1b481113938c091f289dc29a61faa9d426ba938935a93059e8c8cb65be11`.
Nenhum POST repetido. Contexto e retorno cifrados no namespace legado`sefaz-ce-contexto-v1`
do registrador compartilhado; o nome não indica origemCE. Token/cookies/rq não são publicados.

**260140514066776**, emitida04/11/2026 **00:43:38**, válida até**03/05/2027**. CNPJ
63.112.970/0001-07, nome F. D. D. SERVICOS LTDA conferidos. Solicitante sem inscrição no ICMS/SC;
o original ressalva que CPF/CNPJ não consta da base e devem ser conferidos com documentação.
Escopo literal: tributos, dívida ativa e demais débitos **administrados pela SEF**; não estender
a outros órgãos. O controle do PDF já estava no retornoPOST. Impressão/assinatura00h46 são do
GET, não outra certidão. pdfsig conferiu integridade criptográfica da assinatura; a cadeia ICP
não era confiada pelo repositórioNSS local. Não declarar validação completa da cadeia.

**API por recuperação, não emissão nova:** protocolo3 no banco exclusivo
`oficialdata_test_sefaz_20261104_scjob`, conta comum9120000000001. Orçamento200/aceite202/fila1,
worker→RPA3029 de leitura→provider→arquivo privado→download200, mesmo SHA/114940bytes.
Outra conta404/status ePDF, conflito422, replay manteve protocolo/ledger, uma chamadaRPA,
0jobs restantes e tokens revogados. A emissão nativa antecedeu o protocolo. `entrega.mjs`
só lê intenção/dono/arquivo; ausente retorna manutenção, sem emitir. O atendente temporário
fechou após a resposta; URLglobal vazia/gate fechado, sem serviço emissorSC permanente.

`SefazScCertidaoProvider`, `CertidaoScDocumento`, fonte/resolver/RpaClient/config/API e ação de
recuperação implementados. Parser rejeita outroCNPJ/escopo/data. A API continua no mesmo produto
`cnd_estadual`. Não confundir resolução visual assistida desta amostra com automação autônoma.

Equivalência histórica sem consulta paga:11eventos200 do slug`sefaz/sc/certidao-debitos`,
8PDFs locais vinculados encontrados entre86estaduais; todos têm o escopo fazendário medido.
Dois negativosPJ semICMS passaram no mesmo parser. Cinco não têm título negativo e um é
negativo de contribuinte inscrito, fora do parser restrito desta amostra. Não declarar esses
outros desfechos homologados nem troca integral para clientes. Não houve chamada InfoSimples.

Próximo bloqueio: classificador/desafio automatizado repetível e emissão nativa no mesmo job,
conservando delta/checkpoint para recuperarGET semPOST. Terceiro, contribuinte, outros desfechos,
capacidade sustentada e monitor continuam pendentes.41 testesNode e10PHP/86verificações na
regressão conjuntaAL/SC, sem provar vazão da origem. Gasto externoSC realR$0; tempo de assistência
visual não deve ser omitido. Log04/11 — original/GET pareados eAPI por recuperação comprovados;
gates fechados/abertura conjunta, sem fallback pago ou mudança comercial.


## Prova nova pelo job — 04/11/2026, 01h57 BRT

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


Verificação complementar04/11,17h45BRT —35testesNode passaram após incluir retorno ausente
na segunda etapa, recuperação pós-emissão e exclusão concorrente da mesma intenção. Campos
CNPJ/tipo eventualmente conservados no segundoPOST são conferidos contra o alvo vinculado.
Essas guardas adicionais foram testadas localmente; nenhuma emissão foi repetida para isso.
A regressão PHP anterior continua86testes/1749asserções em banco exclusivo, transporte simulado.


## Classificação automática integrada; token ainda pendente — 04/11/2026,20h14 BRT

O job agora recebe classificador automático, conservando reserva/checkpoint, exclusão, vínculo
UUID/dono, bloqueio de reemissão e recuperação do original sem carregar modelo ou chamar solver.
Duas escolhas explícitas, **sem fallback automático entre elas**: modelo local ou GridTask2Captcha
com limite nominal. O modo pago exige autorização da mesma intenção, `solver_pago:true`,
`emissao:true` e limite igual ao classificador; a autorização atual **só de captcha/sem emissão**
não habilita o job emissor. URLglobal/gate continuam fechados; nenhum emissor permanenteSC foi ligado.
CustoUSD é conservado no checkpoint/resultado, sem inventar conversão em reais ou preço de documento.

### Modelo local

`visao.mjs`: YOLOX-Tiny0.1.1rc0, ONNXCPU/umthread, SHA256
`427cc366d34e27ff7a03e2899b5e3671425c262ea2291f88bb942bc1cc70b0f7`; runtimeisolado
`/estado/sefaz-sc-visao/runtime`, onnxruntime-node1.23.2 e sharp0.34.5/lock arquivado.
Fonte do modelo: [release e contrato do fabricante](https://github.com/Megvii-BaseDetection/YOLOX/tree/main/demo/ONNXRuntime).
Provisionamento fora do job; `RPA_SEFAZ_SC_VISAO_DIR` escolhe o diretório, sem download em execução.
Captura pareada porSHA, coordenadas convertidas a células9/16; categoriasCOCO limitadas,
sem confiança/categoria desconhecida/imagem alterada interrompem antes do clique. O runtime de
experimento ocupa cerca619MiB mais modelo20MiB; não foi dimensionado como serviço permanente.

Em trêsgrades antigas, duaslistas coincidiram com a assistência registrada; uma omitiu célula6.
Isso é comparação exploratória, não taxa representativa de acerto. Medição nativa18h03–18h04:
duasclassificações locais deônibus,126/108ms de inferência, nenhum token e tela“Tente novamente”.
ZeroPOSTsSEF/solver/emissão. A recusa existe; a causa exata da seleção não foi fechada. Não
repetimos a emissão assistida01h57 para este teste. Modelo genérico sozinho não foi homologado.

### Limite pago autorizado e diagnóstico discriminante

O usuário autorizou **até2GridTask**, só grade/instrução, sem CNPJ/cookies/tokens, proxy,
recarga, outro solver ou emissão. `classificador.mjs` reserva antes decreateTask e não o repete
em timeout; limita número de tarefas, preserva retorno/custo real e pareiaSHA da imagem antes
dos cliques. Não compra token nem o injeta. Todos osPOSTsSEF foram bloqueados no experimento.

Primeiro preparo20h03 terminou semiframe: **zero tarefas/US$0**. A medição seguinte passou a
registrar recursos/DOM e alcançou o widget; ausência isolada não é prova de veto. Causa dessa
intermitência permanece aberta, sem atribuir aos seisPOSTs bloqueados no primeiro preparo um
papel não capturado. Na preparação seguinte houve apenas falha de GIF de carregamento.

| Tarefa real | Imagem/resultado | Custo efetivo | Limite da conclusão |
|---|---|---|---|
|84328210139,20h05 | Faixas de pedestre9células; resposta1/4/9 corresponde às trêsvisíveis; células repostas |US$0,006| Aviso“Verifique também as novas imagens” foi inicialmente enquadrado como recusa pelo driver. Era continuação dinâmica, não recusa final do trabalhador |
|84328249753,20h10–20h12 | Hidrantes9células; resposta1/6/9; nova grade estável registrada após os cliques, semVerificar prematuro |US$0,006| Uma tarefa restante: o limite terminou antes de classificar a grade reposta/obtertoken |

A primeira captura sustentou a correção do protocolo: grade dinâmica é detectada pela instrução,
aguarda reposição/carga/estabilidade e lê a nova grade na **mesma aba**, semVerificar antes de
não haver mais imagens. Resposta explícita`No_matching_images` é distinta de ausência de solução.
Recusa real, imagem alterada, estado indeterminado ou limite encerram; não há refresh de desafio
ou terceira compra. Transições/limites foram testados localmente; a segunda medição real
comprovou a reposição correta. **Nenhum token final foi obtido; nenhuma certidão emitida**.

Total autorizado consumido **2/2,US$0,012**, sem entrega de documento. Conversão/custoBRL não
medidos. Não houve saldo adicional, solver alternativo ou transferência de limiteAL. Autonomia
SC permanece pendente: falta completar um desafio e então validar emissão automática pelo job
sob orçamento próprio suficiente, com captura contínua. Não deduzir número fixo de rodadas de
duasamostras nem declarar captcha inviável. A emissão nova assistida e recuperação anteriores
continuam comprovadas nos seus escopos. Terceiros/contribuintes/desfechos/monitor/capacidade
permanecem pendentes; no cardSC segue emhomologação, AL/SP bloqueadas para oferta autônoma.

Regressão: **63Node dasUFs+30Node do motor**, **91PHP/1792asserções**, Pint10arquivos.
TestesHTTP precisaram rodar fora da restrição de sockets do sandbox após abort nativo doNode;
30passaram nessa execução, sem rede de origem. Testes não substituem emissão funcional.
Anexo privado imutável `/var/www/html/assets-privados/sefaz-rr-sc-al-sp-20261104-1750-anexo-grid` —65artefatos+manifestoSHA256`421f5fe4e660da666babca73f1892cb0d7d0f419cf7bb83245602cb2c130ea0c`.
Preserva as duas tarefas, preparo semiframe, imagens/retornos cifrados, código/testes e gates.
Log04/11 — automática local/paga integrada com orçamento e protocolo dinâmico corrigido;
autonomia não homologada, limite pago encerrado e gates/abertura conjunta/perfis preservados.

Log05/11 — corrigida a propagação do limite nominal de tarefas do job para o resolvedor:
uma autorização de1tarefa não pode cair no padrão de2rodadas e perder o resultado estruturado
de custo/interrupção. Teste local conserva `LIMITE_VISUAL_SEM_TOKEN`, gasto já registrado e
zeroPOST/GET; replay não compra tarefa.15testes dojob aprovados. Nenhuma tarefa/emissão nova,
nenhuma repetição da prova assistida; autonomiaSC e limite pago consumido preservados.

## 09/12/2026 — autonomia e abertura

Teste real no CNPJ da casa (orçamento de captcha aprovado pelo Felipe para SE/SC/RR/MA/AL): a 1ª
tentativa criou a GridTask e caiu em `GRID_SC_SEM_REPETICAO` porque uma consulta ao 2Captcha veio
ilegível (página de erro, o mesmo defeito corrigido no relogin em 07/12). Com o leitor tolerante, a 2ª
emitiu sozinha: negativa nova, 1 tarefa, US$ 0,006, 30 s.

- `classificador.mjs`: consulta ilegível no meio da espera não perde a tarefa já paga.
- `certidao.mjs`: modo autônomo (`RPA_SEFAZ_SC_AUTONOMO=1`) dá a cada pedido a própria autorização
  (até 2 tarefas e 2 POSTs) enquanto o livro do mês (`/estado/sefaz-sc-api/autonomo-livro.jsonl`)
  couber no teto `RPA_SEFAZ_SC_TETO_USD_MES` (padrão US$ 5); a reserva conta o pior caso. Um
  classificador por pedido: o limite de 2 tarefas não é mais global ao processo.
- Trava dos CNPJs do piloto removida (`navegacao`, `medicao`, `entrega`, provider e fonte): qualquer
  CNPJ numérico com DV válido. Gate `cnd_estadual_direta_sc` aberto.
- Unit nova `infra/oficialdata-sefaz-sc.service.in` (porta 3024 no nó CJF), chave do 2Captcha em
  `/etc/oficialdata-sefaz-sc.env` (root, 600).

**Modo token (09/12/2026, padrão da unit):** a grade por imagem errava por variações do desafio (recusa,
grade dinâmica, troca de imagem). Com `RPA_SEFAZ_SC_CAPTCHA=token` o robô pede ao 2Captcha o token do
reCAPTCHA v2 (sitekey lida do iframe `anchor`, mesmo caminho da CEAT), preenche `g-recaptcha-response` e
faz `grecaptcha.getResponse` devolver o token; se o clique no Buscar não gerar POST em 8 s, dispara o
mesmo evento pelo WebForms (a guarda segue conferindo o corpo e aceita uma consulta). Custo medido
US$ 0,0155 por emissão; a reserva do livro passa a US$ 0,02 nesse modo. A grade por imagem segue no
código (comparação de desafio pela assinatura DOM, não por foto) para quando o token não servir.
