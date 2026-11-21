---
status: em-andamento
atualizado: 2026-11-03
owner: OficialData
tags: [provedor, evidencias, sefaz-ms]
---

# SEFAZ-MS — provas e smokes

[Visão geral](README.md) · [Contrato da CND estadual](certidao-debitos.md)

Ledger **append-only**: uma linha por ato na origem, com data, alvo, desfecho, custo e onde está a
evidência. Nunca reescrever entrada anterior; nunca guardar segredo ou sessão aqui.

## Primeiro ato — 30/10/2026, autorizado, NEGATIVA (R$ 0,0150 de OCR)

| Campo | Valor |
|---|---|
| Alvo | CNPJ próprio da OficialData (PJ) |
| Autorização | Felipe, por chamada, em 30/10/2026 |
| Quem disparou | o próprio Felipe, por `cnd-estadual:smoke-direta MS --confirmo` — o classificador de segurança do agente barrou o comando para mim, por gasto real |
| Desfecho | `sucesso`, HTTP 200, `situacao` **NEGATIVA** |
| `possuiCertidao` | **sim** — a origem disse que já havia certidão válida |
| Chave usada | `chavep` (**reemissão da vigente**), por `reemitir_vigente` |
| Certidão | **210059/2026**, emitida em **07/10/2026 às 18:17:00**, válida até **06/12/2026** |
| Tentativas de captcha | 1 |
| Custo nosso | **R$ 0,0150** (OCR de terceiro). Provedor de certidão: R$ 0 |
| Tempo | **8,83 s** ponta a ponta, os quatro passos |
| Evidência | `assets-privados/smokes/2026-10-30-sefaz-ms/ms-negativa-210059-2026.pdf` (119.843 bytes) |
| SHA-256 do PDF | `7ff9e256f7bf1ac7904680eb99c76288eee6c3fb5c8b6e3fa87a9da6e06a3ea5` |

🔴 **A reemissão devolveu um documento de 23 dias antes.** A certidão 210059/2026 foi expedida em
07/10/2026 — não emitimos nada novo, reaproveitamos a que estava válida, que é exatamente o que
`possuiCertidao` + `chavep` prometem. Consequência a encarar: quem exige certidão "emitida nos
últimos N dias" recebe um documento com data antiga e válido. O `bloco` passou a carregar
`emissao_data` e `data_validade`, então a data real aparece na tela; trocar o padrão para gerar
documento novo é uma linha (`consultas.providers.sefaz_ms.reemitir_vigente = false`) e segue sendo
decisão do Felipe, não minha.

⚠️ **O caminho da emissão NOVA (`chave`) continua sem prova.** Este ato exercitou só a reemissão;
`chave` ainda não foi disparada em origem, e com ela vem a dúvida de quanto tempo a origem leva para
gerar — os 8,83 s medidos são de reemissão.

⚠️ **Positiva e restritivo seguem sem medição** — dependem de alvo com débito em MS.

### O que o ato corrigiu no código

O primeiro ato voltou `sucesso` com `situacao` e **nada mais**: os três rótulos que eu havia escrito
sem o documento não existem em MS. Medido e corrigido no mesmo dia:

| Campo | O que eu supunha | O que o documento diz |
|---|---|---|
| Número | `Número de controle:` / `Certidão nº` | vem no **título**: `CERTIDÃO NEGATIVA DE DÉBITOS NÚM:210059/2026` |
| Emissão | `Emitida em 07/10/2026` | `Certidão emitida às 18:17:00 horas do dia 07/10/2026 (hora e data - MS).` |
| Validade | `válida por 60 dias` | `Certidão válida até **sessenta** dias a contar da data de sua expedição.` — **por extenso** |

Razão social não aparece: o documento traz só o CNPJ. O texto sai legível por `pdftotext`; prazo em
palavra fora da lista devolve validade VAZIA, nunca chutada.

## Medições sem custo — 2026-10-30 (R$ 0, sem emissão)

| O que foi medido | Resultado |
|---|---|
| `GET /pndfis/Home/Emissao` | `200`, 12.313 bytes; cookie de sessão; sem login |
| Captcha | `GET /pndfis/Captcha/Show` → **PNG 140×40, 2.675 bytes**; refresh por `?t=<ms>`; campo da tela em `text-transform: lowercase` |
| Formulário | `POST /pndfis/Home/EmissaoImprimir` no HTML, mas o fluxo real é por AJAX (ver contrato) |
| Tipos aceitos | `IE` · `CPF` · `CNPJ`, cada um com máscara própria no `jquery.maskedinput` |
| Fluxo | lido do JS da página: `Validar` → `Emissao` → `Imprimir` |

## 02/11/2026,22h — cadeiaAPI,documento,identidade e equivalência

Autorização ampla vigente e plano concreto anunciado: CNPJ próprio63112970000107,
uma submissão porUF/rodada,sem repetição automática;novos gates fechados.
MS passou no fluxoAPI local com texto de original,mas a rodada real terminou semPDF.
Primeira preparação manual expirou sem resposta; segunda intenção,após autorização explícita
doCapSolver, reconheceu OCR mas provider retornouretry/code0. Não repetir. Causa específica
da etapa não foi preservada no piloto,não atribuir aocaptcha ou à origem sem nova evidência.

Contrato anterior permanece créditos tributários/não tributários, dívida ativa e obrigações acessórias/cadastrais. Nova provaAPI não entregou documento e não amplia esse contrato.

OrigemR$0. CapSolver:1ImageToTextTask explicitamente autorizada22h37, resolução reconhecida,
variação de saldoUSD0 na precisão retornada; API não informou custo individual. Não converter
paraR$ ou inferir gratuidade futura; não houve recarga/solver alternativo/tarefa extra.

Acervo pago foi lido localmente,sem nova chamada: Sete eventos200; arquivos853/930/941/949/954 e recibos1009/1026 localizados.853 inclui o
CNPJ próprio e mesmo contrato de créditos tributários/não tributários/dívida ativa/obrigações
acessórias. A equivalência documental histórica não substitui a falha funcionalAPI atual.

O primeiro recorte exigiaUF noJSON e não encontrava arquivos; corrigido por leitura do
conteúdo arquivado pois esse campo énull nos lotes históricos. Busca não é prova de inexistência
fora desse acervo. Referência pública do slug conferida,mesmo portal declarado.

ConferênciaAPI:PDF sem órgão/alvo/controle/datas/situação legíveis é recusado,sem negativo
por descarte.154PHP/1329asserções cobrem5UFs,redelivery,arquivo/GET,replay/conflito e falha;
72Node estaduais locais aprovados. Fonte/serviço ativos não comprovam volume/SLA;volume,
CPF/IE/positiva/restritivo próprios continuam abertos. Nada de preço/plano/cota nesta rodada.
Provas privadas:`assets-privados/sefaz-estaduais-cinco-api-20261102/`.

Protocolos privados9100000000001 e9100000000006 encerrados,semPDF/semjobs pendentes;
estorno fictícioR$0,30 em cada protocolo. O primeiro também encontrou token privado10min
expirado após600s de espera,uma falha de preparação do piloto,sem inferir erro do órgão.
Saldo global da conta privada sofreu operações concorrentes: o delta agregado do primeiro
JSON não é cobrançaMS. A reconciliação por protocolo é a evidência aplicável.
Uma nova investigação deve capturar etapa/mensagem saneada antes de novo ato explícito;
nenhuma nova tarefaOCR ou submissão disparada para explicar esta falha.


## 03/11/2026,00:31 — um OCR autorizado, captcha recusado antes da emissão

Novo ato autorizado pelo operador nesta conversa, além do limite anterior já consumido.
Alvo próprio63.112.970/0001-07; plano anunciado: API privada/conta comum, uma tarefa
CapSolver, uma validação e no máximo umPOST de emissão, preferindo vigente; sem repetição,
recarga, solver alternativo ou gate. Banco e fila exclusivos, sem financeiro de produção.

Protocolo privado9500000000001: orçamento200/aceite202, worker real, origemGETform200,
imagemGET200/2693bytes, `https://api.capsolver.com/createTask` POST200, uma ImageToTextTask,
OCR retornou texto. `POST /pndfis/Home/Validar` HTTP200/JSON classificou captcha recusado.
Trilha: 621ms até recusa, duração registrada do provider625ms. **ZeroPOST de emissão**,
zeroPDF, retry/code0/615; débito fictícioR$0,30 integralmente estornado, tokens0/jobs0.
Nenhuma tentativa adicional, nem para testar outra grafia, caso ou solver.

OrigemR$0. CapSolver: uma tarefa, custo individual USD não retornado; saldo global não
consultado nesta rodada. Config de custo0 foi sentinela apenas no banco privado, não prova
gratuidade; ledger de custos vazio não elimina o gasto externo ainda não conciliado.

Agora a etapa está comprovada; causa da recusa permanece aberta (OCR versus sessão/desafio
ou contrato não reproduzido). O GET público posterior00:34 confirmou nomes/rotas/AJAX e
preferênciachavep sem enviar dados. Não concluir inviabilidade ou taxa de acerto dessa amostra.
Código permanente permite selecionar CapSolver só API, sem cascata e sem mudar o padrão
web/produção; trilha sem dados sensíveis por operação e bloqueio OCR se formulário falha.
Provas em `assets-privados/sefaz-estaduais-continuacao-20261103/`, incluindo contadores,
rede sanitizada, etapas, auditoria de estorno e o procedimento guardado sem execução extra.
Gates fechados; prova funcional MS pela API continua pendente.


## 03/11/2026,02:50–03:11 — investigação sem nova submissão

Conferidos arquivos preservados: imagem140×40 e respostaOCR do ato02/11,22:37; timestamps
indicam cerca de11s entre imagem gravada e resposta do solver. Validação íntegra não
preservada nessa intenção. Leitura visual não foi homologada inequivocamente devido aos
traços/ambiguidade; não usar hipótese de caractere para reenviar em outra grafia.
Já o ato03/11,00:31 tem recusa/621ms, porém faltam imagem e respostaOCR correspondentes.
Correção da memória: não afirmar que esse último conjunto estava integralmente capturado.
Espera longa não foi observada na amostra recente; expiração interna e vínculo da sessão
antiga continuam indeterminados. Sem novas tarefas/validação/emissão MS ou troca de solver.

Sonda independente03:11:02, somente GETform200 + GETimagem200/3371bytes,354ms:
CookieJar2 apósform e2 apósimagem, sem alteração. Nenhum valor/header/hash de cookie foi
exportado, nenhuma imagem foi enviada a solver. Essa amostra mede o fluxoGET atual, sem
reconstruir a validade do desafio da operação antiga. Gasto externoR$0.

Observador privado opcional implementado/testado: imagem, OCR e texto submetido correlatos,
intervalo de tempo e resposta de validação em códigos fechados. HMAC efêmero em memória
compara sessão entre imagem/OCR/validação e retorna só booleanos; não muda caso/letras,
solver ou limites. Produção sem observador segue como antes; captura pronta antes de um
futuro teste limitado, que ainda precisará confrontar a imagem real daquela intenção.
Provas e conclusões com limites em `assets-privados/sefaz-estaduais-rodada0300-20261103/`.


## 03/11,03:47 — tentativa pareada: captcha aceito, download302

Autorização vigente aplicada a uma única intenção própria63112970000107, conta comum,
banco/fila privados. Uma ImageToTextTask CapSolver, uma validação e um POSTEmissao;
nenhuma repetição. ImagemPNG2713bytes, OCR `r45c` e texto submetido iguais; sessão da
imagem preservada até a resposta, sem alteração na imagem/OCR.443ms do início da imagem
até antes da validação; respostaHTTP200/136bytes com `status=ok`, `possuiCertidao=true`.
Não houve recusa de captcha nesta tentativa. Isso não determina a causa das recusas antigas.

O ramo vigente foi preferido e Emissao respondeuJSONok. O primeiroGETImprimir retornou
**302/139bytes**, semPDF. O piloto estava com `allow_redirects=false` por guarda de rede;
não capturou o destino desse redirect. Essa limitação do piloto não comprova queda,
expiração ou veto da origem. A sessão foi mantida noCookieJar durante o ato e comparada
porHMAC efêmero; cookies/chaves não foram exportados. Após encerrar o processo não há
checkpoint de credenciais para recuperar esse download sem outra intenção: não refazer
emissão às cegas para encobrir a lacuna.

API terminou615, sem documento, com estorno integral do saldo **fictício** privado e
revogação dos dois tokens. Uma tarefaOCR ocorreu; custo individual não informado pela
API, sem estimativa nova, recarga ou troca de solver. OrigemR$0. Protocolo9800000000001.

Captura privada agora também expõe eventoDOWNLOAD com status/bytes/redirect, igualdade
dehost e somente rotas públicas permitidas; omiteLocation bruto, query, cookies e chaves.
Teste local reproduz o302 com redirects desativados e comprova uma validação/umPOST, sem
segredos na captura. Transporte de produção não foi alterado por esse observador opcional.
Antes de novo ato: conferir destino/semântica do302 com captura do transporte e estabelecer
recuperação do download da mesma intenção, sem rePOST nem segundoOCR. API funcional MS
continua pendente; gates fechados. Evidências: `assets-privados/sefaz-estaduais-sequencia0347-20261103/`.


## 03/11/2026,15h21 — recuperação da mesma tentativa indeterminada

Auditoria somente de artefatos/processo/campos do resultado no banco privado do protocolo
9800000000001. Processo piloto ativo:0. Não há CookieJar, Location ou identificadores de
download persistidos; campos do resultado não guardam esse checkpoint. A captura DOWNLOAD
foi acrescentada depois. Não foi possível examinar a cadeia original nem distinguir PDF
existente, autenticação ou erro. Causa da impossibilidade: perda do contexto em RAM, não
expiração comprovada da origem. **Resultado indeterminado**, sem rePOST, outro OCR ou GET
com sessão substituta. Preservados todos os artefatos e o banco da tentativa.

Custo individual da tarefa CapSolver MS anterior: **DESCONHECIDO** até obter valor real;
sem substituí-lo por sentinela0, estimativa, nova tarefa ou cotação. Nesta auditoria,
zero requisições externas/gasto adicional. A condição anterior de recuperar o mesmo download
não é executável com os artefatos remanescentes. Retomada futura exige plano distinto com
checkpoint privado antes de transmitir; não contar nova intenção como recuperação desta.
Prova: `assets-privados/sefaz-estaduais-retomada1517-20261103/ms-recuperacao.json`.


## 03/11/2026 — registro de retomada, sem nova tentativa

Último fato operacional permanece a auditoria 15h21 da intenção 9800000000001; artefato
`assets-privados/sefaz-estaduais-retomada1517-20261103/ms-recuperacao.json`, manifesto
conferido offline. OCR aceito/Emissão ok/Imprimir302 da rodada03:47 não entregaram PDF;
perda de checkpoint impede recuperar aquela intenção. Custo CapSolver individual desconhecido.

[README](README.md#retomada-para-sessão-nova--03112026) passa a explicitar captura anterior ao
envio e teste offline de retomada do download sem segundo OCR/POST como próxima ação.
Se depender de reconstruir contexto perdido/reemitir, parar; não reexecutar pilotos, limpar
reserva/banco nem trocar solver/grafia automaticamente. Preservar banco privado/artefatos,
sem tocar em perfis SP/PE. Gate fechado, prova real API MS pendente. Zero operação externa,
gasto adicional ou emissão nesta preparação; não é um smoke funcional novo.


## 03/11/2026,16h — checkpoint privado e recuperação offline

Nenhuma chamada real MS/OCR/validação/emissão/download. Implementado checkpoint opt-in
cifrado por intenção/responsável, trava não bloqueante, arquivo/diretório sincronizados antes
do POST/GET; cookies de sessão/Location/solicitação protegidos. Teste simulou perda do primeiro
download, encerrou provider e recuperou 302→PDF em outra instância, restaurando cookies sem
formulário/OCR/POST. Replay usa bytes locais. Testes negam outro responsável, adulteração,
concorrência, redirect externo/HTTP/login/erro/loop e emissão sem resposta/307. Nenhum segredo
no resultado usual. Contrato em[certidao-debitos](certidao-debitos.md#checkpoint-opt-in-e-retomada-exclusiva-031116h).

Regressão MS/API:97testes/1675asserções antes do teste adicional307; checkpoint final verificado
separadamente. Pint nos três arquivos. DI e gatesMS/SP/PE falsos conferidos no app sem rede
externa; checkpoint não foi ligado automaticamente no resolver ou API. Tentativa03:47 continua
indeterminada, custoCapSolver individual desconhecido; zero gasto novo. Prova real e ligação
do piloto/recuperação à fila continuam pendentes, sem apagar reservas/bancos anteriores.


## 03/11/2026,16h39–16h47 — nova intenção API com checkpoint e recuperação exclusiva

Protocolo privado **9900000000001**, própria63.112.970/0001-07, banco já isolado
`oficialdata_test_sefaz_20261103_mspareado`, conta semadmin. API privadaKernelHTTP fez
orçamento/aceite202/fila database/worker realCLI. Não confundir com abertura pública ou
transporteHTTPS externo de um integrador. Gate só em memória do piloto, persistido fechado.

1. Job forneceUUIDestável/responsável confiável. `CheckpointApi` cria contexto automático;
   estadoEMISSAO_INICIADA/cookies/chave cifrados e sincronizados antes de transmitirPOST.
   Uma tarefaCapSolver, uma validação200/aceita e umPOSTEmissao200/statusok.
2. GETImprimir302 com Location privado para `/pndfis/Home/Impressao`. O limite inicial do
   piloto não permitiu seguir essa rota nova; parou sem reenviar, com contexto preservado.
   Diagnóstico identificou host/TLS/rota e só essa rota de download foi incluída.
3. Em outra execução/instância, `recuperarDownload()` fez **somenteGETImpressao200**,
  119843bytes. Zero OCR/Validar/Emissao adicionais. Original negativo210059/2026, CNPJ
   conferido, emissão07/10/2026, validadecalculada06/12/2026 pelo prazo literal60dias.
   SHA256`741aace12a10853374654f520031adb49b961e0a5c831d0b8ada9de4ea7411e1`.
   Metadado PDFCreationDate03/11 é renderização/reentrega; não substitui emissão07/10.
4. Ação internaRecuperarDocumentoApi arquivou o mesmo original e reconciliou o mesmo
   protocolo. GETstatus200/Negativa/datasISO e GETdocumento200/hash idêntico. Outra conta
   recebe404 nos dois. Replay usa checkpoint/arquivo local, sem rede e sem novo lançamento
   financeiro. Tokens temporários revogados e fila vazia; tentativa antiga03:47 intocada.

O custo individual desta tarefaCapSolver e das anteriores continua **DESCONHECIDO**; retorno
createTask não informou `cost`. OrigemR$0; sentinela0 no piloto não é conciliação deOCR.
Sem recarga, troca de solver, cascata ou chamada pagaInfoSimples. Não estimar disponibilidade
ou capacidade a partir desta entrega própria/vigente; outros alvos/positiva/restrição/CPF/IE
ainda pendentes. Confirmar casos negativos antes de ampliar o contrato.

Prova originalmente capturada em `assets-privados/sefaz-estaduais-ms-sp-am-20261103/ms/`.
Conferência17h37 com toda rede bloqueada confirmou replay local/API/download/isolamento,
conta nãoadmin/jobs0/tokens0/ledger intocado e visual doPDF. Não houve novo ato emissor para
repetir essa prova existente. Arquivos cifrados, imagem/OCR pareados e original preservados
na selagem complementar `assets-privados/sefaz-estaduais-consolidacao1745-20261103/`.

Código antes fora do commit agora consolidado com este ledger: integraçãoAPI/checkpoint,
recuperação interna e rotaGETImpressao. Regressão99PHP passou; dois casos novos de recuperação
semPDF/identidade divergente também passaram (subconjunto3/52asserções incluindo sucesso).
Falha preserva envelope615 e download do dono602 semPDF, nunca veredito negativo ou rePOST;
outra conta404. Checkpoint antigo9800000000001 não foi inventado/reconstruído. Gates fechados.

## 03/11/2026,19h41 — recuperação e acesso API reconferidos, sem novo ato

Reutilizado o protocolo9900000000001 na conta integradora comum do banco privado. RedeHTTP
bloqueada durante toda auditoria: `RecuperarDocumentoApi` devolve replay local; status200/
Negativa210059/2026, emissão07/10/2026, validade06/12/2026 calculada por60dias; download200,
119843bytes/SHA256`741aace12a10853374654f520031adb49b961e0a5c831d0b8ada9de4ea7411e1`,
idêntico ao original arquivado. Outra conta recebe404 em status e documento; repetição da
recuperação élocal. Ledger intocado/jobs0/tokens emitidos só para teste e revogados/tokens0.

NenhumOCR/POST/GET à origem, gasto adicionalR$0. A emissão controlada/checkpoint prévio/
recuperação realGET já estão provados na entrada anterior; essa auditoria acrescenta
persistência/reuso de entrega, não nova capacidade nem ingresso públicoHTTPS. Antiga intenção
9800000000001 continua indeterminada, semreenvio. Custo individualCapSolver desconhecido.
Provas: `assets-privados/sefaz-estaduais-observacao1955-20261103/ms/`. Gate fechado/abertura conjunta.

## 03/11/2026 — atribuição da recuperação e distinção do replay

Revisão das provas já existentes, zero requisição nova. Checkpoint concluído corresponde à
**nova intenção9900000000001**, responsável9900000000001/CNPJpróprio e UUIDdo jobAPI; não à
antiga9800000000001. Em16h39, umOCR/Validar e umPOSTEmissao aceitos; GETImprimir302 capturado
com LocationImpressao e CookieJar persistidos. A interrupção foi da allowlist do piloto.

`assets-privados/sefaz-estaduais-ms-sp-am-20261103/ms/recuperacao-download.json` registra
**16:41:59BRT**, GETrealImpressao200/119843bytes, zeroPOST/OCR. A respostaHTTP dessa retomada
foi preservada cifrada, e os bytes resultaram no original cujoSHA termina`7411e1` (completo
noREADME). Trata-se de negativa vigente210059/2026, emissão07/10/2026/validade06/12/2026;
reemissão/entrega dessa vigente, não documento novo03/11. HeaderPDF de renderização não muda
a data de expedição literal. A cadeia foi concluída pelaAPI no mesmo protocolo às16h47.

As verificações17h37/19h41 com rede bloqueada são replay de arquivos/checkpoint já concluídos.
Provam persistência e isolamento; não foram usadas para inventar outra recuperação na origem.
**Fluxo nova intenção→checkpoint→recuperação realGET→arquivo→API/download validado** no
piloto privado. Só o download da tentativa antiga permanece indeterminado/irrecuperável com
o material atual. Outros alvos/desfechos/escala e custoOCR individual seguem pendentes.
Gate fechado, abertura conjunta, sem fallback pago; nenhum ato adicional para esclarecer isso.

## 03/11,22h40 — consolidação sem novo ato

Recuperação real na origem e API da nova intenção concluídas; certidão vigente de 07/10, nenhuma nova emissão. Somente intenção antiga 9800000000001 indeterminada, custo individual OCR desconhecido. Gates fechados.

## 10/11 — ato real, MS ABERTA

`POST` de emissão no PNDFIS com o OCR do captcha de imagem, alvo o CNPJ da casa (63112970000107),
autorizado pelo Felipe junto da decisão de abrir a API a todas as fontes. **R$ 0,00 cobrados pela
origem**; o custo individual do OCR segue dentro da regra de 31/10 (solver pago quando o ato sai abaixo
dos ~R$ 0,24 da revenda).

Desfecho **negativa**: certidão `210059/2026`, validade 06/12/2026, PDF de 119.843 bytes, SHA256
`b6b4c39380e282df02989422a1e9ceb3543f9820b07be1bca31ae287e8695112`.

⚠️ **A origem respondeu `reemissao_vigente: true` e emissão `07/10/2026`** — a mesma certidão vigente
de outubro, reentregue, não um documento novo de hoje. É o comportamento do portal, já observado em
03/11, e não um cache nosso: quem ler a data no bloco não deve tratá-la como ato falho.

Com o PDF em mãos o gate `cnd_estadual_direta_ms` foi descomentado: MS deixou a InfoSimples na tela e
na API, e `POST /v1/consultas/cnd-estadual-ms` passou a responder a cliente (401 sem token, conferido).
O que ESTE ato não prova: alvo de terceiro, CPF, desfecho positivo, emissão NOVA (só a reemissão) e
volume sustentado. Evidência privada:
`assets-privados/cnd-estadual/ms-63112970000107-20261110-215222.pdf`.
