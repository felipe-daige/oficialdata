---
status: em-andamento
atualizado: 2026-12-21
owner: OficialData
tags: [provedor, sefaz-al, cnd-estadual, robo-proprio]
---

# SEFAZ-AL: CND estadual própria, aberta para CNPJ e CPF em 09/12/2026

[Origens](../origens.md) · [Matriz estadual](../sefaz-estaduais/portais-uf.md)

## Estado atual (09/12/2026)

**Aberta** (gate `cnd_estadual_direta_al`, tela e API `cnd-estadual-al`). Robô em `rpa-cjf:3027`, unit
`oficialdata-sefaz-al`, chave do 2Captcha em `/etc/oficialdata-sefaz-al.env` (root:600).

- hCaptcha resolvido na nossa aba: o 2Captcha só aponta onde clicar (GridTask na grade, CoordinatesTask no
  canvas, ~US$ 0,006 cada). Grade comparada pelo DOM antes do clique.
  Giro grátis (até 8 recargas) para na primeira grade ou canvas do censo; esgotado sem nada tratável,
  não paga e abre outra sessão.
- Até 4 tarefas e 3 sessões por pedido, nunca depois do POST emissor. Autorização autônoma por pedido com
  teto mensal (`RPA_SEFAZ_AL_TETO_USD_MES`, padrão US$ 5, livro `/estado/sefaz-al-api/autonomo-livro.jsonl`).
- **Validação segue o portal (decisão do Felipe, 09/12):** o `validaHcaptcha` responde `success:false` até
  para o token do próprio widget, e o site libera Emitir assim mesmo. Basta HTTP 200 com JSON; o `success`
  fica registrado. Isto substitui a "Regra vigente" de 04/11 mais abaixo.
- Corpo do POST: `{numeroDocumento, tipoDocumento: CNPJ|CPF}` (bundle de 09/12). Recusa da origem vira
  `AL_NAO_EMITIU` (fatal, sem cobrança, mensagem da origem); falha sem POST emissor vira fatal sem cobrança.
- O portal devolve a certidão **vigente** enquanto vale: o CNPJ da casa recebeu o mesmo PDF de 03/11.
- Provas pelo `RpaClient` em 09/12: CNPJ da casa (56AC-A0C2-B761-49C4, vigente) e CPF do dono
  (A0FD-F261-94FD-465C, válida até 07/02/2027), conferidas pelo provider. Ledger em [smokes](smokes.md).
- [x] 21/12/2026 · Na [prova única da revisão 66c4caff](smokes.md#21122026--prova-única-no-cjf),
  as três grades de rodas com exemplo chegaram à classificação. As duas sessões terminaram
  sem solução. Não houve POST emissor, certidão ou cobrança ao cliente.

## Recusas sem tarefa paga

- [x] 21/12/2026 · Conferidos os [17 encerramentos de 09 e 10/12](smokes.md). Registro
  cifrado e relatório local publicados no CJF em `66c4caff-07ef12f60c34`.
  [Partida conferida sem emissão](smokes.md#21122026--publicação-do-pr-680-no-cjf).
- [x] 21/12/2026 · A cópia do journal de 09/12 cobre três sessões, com 24 leituras.
  Testados os quatro textos registrados. As outras 14 sessões seguem sem texto recuperado.
- [x] 21/12/2026 · Confirmada a classificação de grades genéricas com os testes de
  barco e motos. O mesmo enunciado de barco em canvas é recusado sem custo.
- [x] 21/12/2026 · [Conferência offline](smokes.md#21122026--referência-das-três-grades-de-rodas)
  das três tarefas com “Selecione os veículos”. A revisão publicada já inclui o
  exemplo em `imgInstructions`. A recarga gratuita por falta de exemplo está ativa no
  CJF em `4f468a61-5122bb4edb2c`. [Publicação do PR #687](smokes.md#21122026--publicação-do-pr-687-no-cjf)
  conferida sem emissão.

Só o canvas exige que o enunciado conste nas regras conhecidas. A grade aceita
instruções de seleção genéricas. Em “desporto e jogos”, só se aplica uma resposta com
um item. Para “mesmo número de rodas que o exemplo”, as três variantes conhecidas
começam com “Toque nos itens”, “Encontre todos os objetos” e “Selecione os veículos”.
Cada uma exige o recorte de referência em Base64, até 100 kB antes da codificação.
Se faltar, estiver mal codificado ou exceder o limite, a grade é recarregada antes de
qualquer reserva. As recusas de grade e de canvas compartilham oito recargas por rodada.
Sem recarga possível, a tentativa termina sem pagar pela grade recusada. Se o exemplo
mudar durante a classificação, a resposta é descartada. Uma tarefa já iniciada continua
contabilizada. Os dois pedidos de arraste continuam sem tarefa paga.

Quando a sessão termina em `ENUNCIADO_NAO_TRATAVEL`, o resumo privado
`CLASSIFICACAO_SESSAO` guarda a sequência final em `enunciados_recusados`, na ordem das
leituras. Cada item contém apenas a forma observada e o texto curto do enunciado.
Texto vazio, longo ou potencialmente sensível fica nulo. O registro não inclui imagem
ou dados do formulário e não sai na resposta ao cliente. Antes de reservar uma tarefa,
o robô reconfere a instrução da imagem atual. Arraste, texto ilegível e canvas fora das
regras conhecidas não geram essa despesa. Os limites de sessões, giros e tarefas continuam.

Na raiz da release que contém a ferramenta, com o usuário do serviço e a chave já no
ambiente, execute `node ferramentas/sefaz-al-enunciados.mjs 2026-12-09 2026-12-10`.
Os dias são inclusivos, conforme o horário de gravação do resumo em São Paulo. O padrão
começa em 09/12/2026, data da abertura. A ferramenta lê apenas os resumos cifrados.
Um arquivo ilegível no intervalo impede que um relatório parcial pareça completo.

O relatório separa leituras, sessões distintas e vezes em que a instrução foi a última
da sessão. `sessoes_sem_registro` conta os resumos antigos. `leituras_sem_texto` conta
itens sem texto aproveitável. A forma física `canvas` só recebe o rótulo de área ou
arraste quando o enunciado o indica. A classificação do relatório não autoriza pagamento.

## Documentos neste diretório

- Este README: contrato nativo, provas e limites de integração.
- [Catálogo operacional](catalogo-operacional.md): chave e executores.
- [Smokes](smokes.md): ledger de atos, solver, custos observados e recuperação.

As seções seguintes registram o histórico do piloto de 03 a 05/11.

## Contrato medido em Chromium

Entrada pública `https://contribuinte.sefaz.al.gov.br/certidao/#/emitir-certidao`, Angular,
versão exibida1.0.5.202606261720. O shell transitório sem campos não é contrato ausente:
aguardar `#inscricao` e a inicialização do `mat-select#tipoInscricao`. CNPJ, CPF e CACEAL;
CNPJ medido no seletor nativo, inscrição formatada e desmascarada pelo próprio componente.
Não usar somente `button[type=submit]`: o botão tem propriedade submit por padrão, sem
atributoHTML; `button.action-button` medido. Uma preparação perdeu clique na transição
Angular e outra tentou proteger botão inexistente; ambas pararam antes do desafio/validação/
emissão. Não são recusas da SEFAZ. Scripts/chunks públicos originais preservados privadamente.

O componente consulta a sitekey porGET `sfz-certidao-api/api/public/hcaptcha-site-key`;
hCaptcha é um desafio visual separado. Seu callback faz **POST `validaHcaptcha` com o token
opaco**, antes de habilitar Emitir. O diálogo de visualização executa **POST `emitirCertidao`**,
JSON exato `{numeroDocumento:"63112970000107",tipoDocumento:"CNPJ"}`. As URLs relativas
resolvem em `/certidao/sfz-certidao-api/api/public/...`. A resposta emissora200 é JSON com
`conteudo` base64 do PDF (ou PDF se o contrato mudar, sempre conferir os bytes); não é HTML
impresso. O viewer é posterior à captura da resposta. `reimprimirCertidao.pdf` porGET aparece
noJS, mas não foi testado: não usar como recuperação presumida. Rotas privadas de positiva/
extrato ficam bloqueadas no piloto; não entrar com credencial por hipótese de necessidade.

`docker/rpa/src/sefaz-al/medicao.mjs` separa reserva de desafio, no máximo1 validação e1
POST emissor, valida alvo/corpo, guarda headers/cookies/contexto cifrados e aborta duplicatas.
A reserva é anterior ao callback nativo; uma falha de persistência impede transmitir.
`recuperacao.mjs` recupera somente bytes do retorno cifrado e confere vínculo/identidade do
pedido, sem rede/solver; o PDF recuperado ainda exige parser de identidade/escopo/datas.

## Emissão real e automatização do desafio

03/11 às23:34:40, própria63.112.970/0001-07: **56AC-A0C2-B761-49C4**, negativa original
7373bytes, emitida03/11/2026 e válida até02/01/2027. SHA256
`c73b3f9a3f06601250e1f0533096943ee4fc6496190a17f550113f97e678ca8b`.
CNPJ exato; Nome/Contribuinte vazio no original (não preencher por inferência). Escopo literal:
registros da SEFAZ, débitos tributários e obrigações acessórias, todos os estabelecimentos.
Não ampliar para dívida ativa/PGE. Texto e inspeção visual do original conferidos.

O primeiro acionamento nativo abriu desafio visual, zero validações/emissões. Solicitado
VNC dedicado noCJF/display96; o usuário preferiu automatizar. Acesso temporário restrito ao
IP autorizado foi encerrado, sem usar perfisSP/PE. **Autorização específica**: até2 tarefas
2Captcha CoordinatesTask/GridTask, somente imagem/instrução, sem documento/cookies/token,
sem recarga/proxy/solver alternativo, no máximo1 validação/1 emissão. As duas rodadas
CoordinatesTask foram resolvidas na mesma aba, com callbacks nativos: tarefa84318918306 e
84318921653, custo real retornado **US$0,006 cada / US$0,012 total**. Nenhum token comprado
ou copiado de outra sessão. Não converter esse custo para reais sem câmbio observado.
A autorização limitada foi consumida; não criar novas tarefas pagas automaticamente.

Uma validação200 e uma emissão200, sem clique ou resolução humana do captcha. Isso demonstra
viabilidade da amostra automática, não frequência de desafio, taxa de acerto ou escala.
`captcha.mjs` deixa o passo de classificação reutilizável, com limite2, persistência pré-gasto,
detecção grade/canvas, custo retornado e interrupção em recusa/limite; testes locais com
classificador simulado, sem novas tarefas pagas. A credencial do solver ficou só na memória,
sem argv/arquivo/log, e os recortes não incluem CNPJ ou dados de sessão.

O metadado inicial do coletor dizia `solver_pago=false/custo_reais=0`, pois foi preparado
para resolução humana e depois recebeu a classificação autorizada. **Não usar esses campos
como custo final**: o ledger e `solver-resultado.json` são a prova do gasto realUS$0,012.
A chave da cifragem do coletor piloto usa o namespace compartilhado já existente`sefaz-ce-contexto-v1`;
não interpretar o nome da chave como origemCE nem perder esse detalhe na recuperação.

## Provider, API e recuperação — alcance exato

`SefazAlCertidaoProvider`, `CertidaoAlDocumento`, `CndEstadualDiretaAlFonte`, resolver/config/
RpaClient e `SefazAl/RecuperarDocumentoApi` implementados, gate novo fechado/URLglobal vazia.
Mesmo produto/chave`cnd_estadual`, comPJ própria medida apenas. O contrato do documento foi
comparado sem chamadas pagas:2eventos200 do slug`sefaz/al/certidao-debitos`,86PDFs estaduais
examinados,3originaisAL encontrados, todos aceitos pelo mesmo parser/escopo;2vinculados aos
resultados dos eventosInfoSimples. Catálogo público aponta a mesma entrada:
[InfoSimplesAL](https://infosimples.com/consultas/sefaz-al-certidao-debitos/).
Equivalência comprovada da família negativa, sem afirmar cobertura de outros desfechos.

**ProtocoloAPI privado9900000000006**, conta comum9950000000001: orçamento200/aceite202/fila1.
O ato original antecedeu o protocolo. A entrega foi validada por **reuso explícito** do PDF
real emRPA→provider→arquivo privado→download. Primeiro job falhou por nome incorreto do
método; correção do método/UUID do piloto e propriedade dos arquivos preservou os registros
anteriores. Tentativas de recuperação sem arquivo legível/serviço correto também preservadas,
sem repetir solver ou emissão. Recuperação final23h43: status/download200,7373bytes e hash
idênticos, outra conta404/status ePDF, conflito422, replay mantém protocolo/ledger, jobs0,
tokens0. A recuperação real do retorno cifrado também foi executada em outro processo,
mesmo hash e outro alvo recusado, sem rede àorigem. Nunca chamar isso de nova emissão pelojob.

**Bloqueio histórico03/11, superado no código04/11:** conectar, num único pedido API, a reserva, a sessão RPA, a classificação
pelo serviço existente, validação/emissão nativas e arquivamento. As peças e os passos foram
medidos, mas o piloto ainda usou um processo auxiliar de classificação e a entregaAPI foi
reuso posterior. `entrega.mjs` só lê intenções/arquivos vinculados e retorna manutenção quando
ausentes; não finge que emite. Nenhum atendenteAL emissor permanente foi aberto. Um próximo
ato pago exigirá novo limite específico; não usar emissões repetidas para preencher matriz.

- [x] Formulário/scripts/desafio e captura/checkpoint antes do ato medidos.
- [x] Uma emissão original própria automática e recuperação cifrada conferidas.
- [x] Provider/API/arquivo privado/download por reuso real do documento.
- [x] Orquestração integrada em um job, checkpoint cifrado pré-POST e recuperação implementados/testados localmente.
- [ ] Nova emissão pelo job comprovada na origem; terceiro/outros desfechos e escala.
- [ ] Monitor funcionalAL e decisão conjunta de abertura.

Log03/11,23h50 — AL avançou deSPA a original, resolução automática limitada/US$0,012,
equivalência negativa e entregaAPI por recuperação; integração emissora num único job permanece
explícita. PerfisSP/PE/AM/MS preservados, gates fechados, sem fallback pago ou alteração comercial.


## Estado atual — 04/11/2026, 01h BRT

O código do job único está concluído: API/fila → sessão descartável → classificação de imagem
na mesma aba → validação nativa → POST único → resposta cifrada → original → provider/arquivo
privado. `certidao.mjs`, `arquivos.mjs`, `classificador.mjs` e `navegacao.mjs` integram as peças
antes separadas. **A nova entrega real pelo job não foi homologada nesta rodada.** O captcha
não concluiu dentro dos limites autorizados; zero validações e zero emissões na SEFAZ.

Reserva de diretório/UUID/responsável antecede o navegador. Checkpoint cifrado de cookies e
identidade é fsync antes de continuar o POST; resposta também é cifrada antes de liberá-la ao
browser. Reserva existente nunca abre outro navegador/desafio/POST. Recuperação exclusiva do
retorno usa AES-256-GCM, namespace`sefaz-al-intencao-v1`, sem rede à SEFAZ ou solver; não havendo
resposta íntegra, mantém indeterminação. A chave deriva do token interno e diretório: preservar
sua versão para recuperar antes de eventual rotação; não há chave escrita nos artefatos.

`flock` por intenção e navegador exclui processos e libera a operação ao fechar stdin/crash;
a reserva do ato permanece. Testes locais simulam falha após capturar a resposta, recuperação
em outra instância, resultado ausente, duplicidade, outro dono/alvo e orçamento nominal. Isso
não substitui prova funcional da nova emissão. O vínculo legado sem campoestado foi aceito
somente depois de conferir bytes/hash; sua proveniência de reuso permanece intacta.

**Rodada real04/11:** protocolos3/4/5/6/7 no banco exclusivo
`oficialdata_test_sefaz_20261104_aljob`. 3 parou no seletor Angular antes do desafio; diagnóstico
sem POST reproduziu o clique prematuro. 4 parou na preparação do transporte local, sem atoRPA.
5 gastou1 tarefa, 6 gastou1 remanescente, 7 gastou2 após autorização adicional. Todos terminaram
sem documento novo, sem validação/emissão, tokens temporários revogados; não foram reenviados.
Correção usou o trigger Angular já medido na prova03/11. Orçamentos pagos foram consumidos.

No5, enunciado singular recebeu2 pontos: corrigidos `maxClicks=1` e validação antes do clique.
No7, a primeira imagem de laços fechados recebeu pontos sobre três formas abertas. A segunda
resposta apontou dois laços fechados; o estado nativo foi OUTRA_RODADA, não TOKEN. Isso evidencia
erro de classificação na primeira resposta; não prova que a origem sempre exija três rodadas.
Texto de erro existe no DOM e não basta para provar visibilidade. Adicionados diagnóstico de
visibilidade por ancestrais e instrução bilíngue para separar laços fechados/abertos. Correções
passaram localmente, sem nova tarefa paga para declarar acerto. Screenshots pós-resposta de
algumas capturas eram Uint8Array convertido incorretamente; os registros originais foram
preservados e o encoder foi corrigido com regressão. Não tratar imagens inválidas como prova.

Gasto efetivo04/11: **4 tarefas × US$0,006 = US$0,024**, sem entrega nova. Não converter emR$
nem confundir com US$0,012 da emissão03/11. Aumentar orçamento sozinho não resolve precisão;
próximo ato pago precisa de hipótese/captura e novo limite nominal, não tentativa cega.

**Recuperação real de documento existente04/11,00h43:** atendente novo retornou7373bytes/hash
`c73b3f9a3f06601250e1f0533096943ee4fc6496190a17f550113f97e678ca8b`, mesma certidão56AC de03/11,
protocolo histórico9900000000006. Outro dono recusado e intenção sem documento continuou sem
PDF. Zero rede à SEFAZ/solver, custo externoR$0. Não é emissão nova nem recuperação de resposta
que nunca existiu nos protocolos04/11. A prova API23h43 de03/11 fica preservada separadamente.

Atendente exclusivo3027 implantado, emissão permanentefalse e URLglobal vazia, sem perfil
humano. Release final`fc98889e72656237d394`, manifesto
`79f670c8ba3f549a1e4c9b43130c219fee6e6742c0d5fa1557c89d328aac74ce`.
Modelo em`docker/rpa/infra/oficialdata-sefaz-al.service.in`; parada identifica PID/início/caminho
e recusa operação ocupada. No primeiro upgrade, docker exec deixou Node antigo/porta ocupada;
parada protegida e ExecStop explícito corrigiram o ciclo, sem tocar SP/PE. Não expirar trava por
relógio nem matar Chromes genéricos. Monitor funcional periódicoAL, precisão/capacidade e
abertura conjunta continuam pendentes. Log04/11 — job integrado, recuperação histórica validada,
prova real nova limitada pelo captcha; gates fechados, sem fallback ou mudança comercial.


## Comparação pareada03/11 ×04/11 — diagnóstico04/11,01h27 BRT

Sem novas tarefas pagas: leitura cifrada da tentativa bem-sucedida e das quatro tarefas
posteriores, mais scripts públicos já arquivados. Em03/11 foram2 **CoordinatesTask**, imagem
PNG500×470/caixa500×470, `minClicks=1`, comment “Clique em todos os laços fechados”, sem
maxClicks; no04/11 também CoordinatesTask/minClicks1. Singular com2pontos e a primeira resposta
sobre laços abertos estão documentados; uma tarefa avança para próxima rodada e encerra o
limite, não demonstra expiração. GridTask não foi usado nessas seis tarefas. A instrução
bilíngue e cardinalidade singular são correções posteriores, ainda sem prova paga de acerto.

A prova03/11 manteve a página do piloto preparada por mais tempo; os jobs04/11 usaram Chrome
novo por intenção. Ambos são sessões próprias, sem token transportado entre elas. Cookies
iniciais observados têm nome__cf_bm; após sucesso havia tambémhmt_id/__cflb. Nomes/cookies não
provam equivalência de score nem causa da recusa. Driver compartilhado e escalaPNG/caixa
seguem o mesmo contrato. Poll anterior tinha teto90s/HTTP20s; atual70s/15s. Todas as quatro
tarefas retornaram resposta/custo, portanto não há timeout do solver que explique esses finais.

**Correção do critério de validação:** o callback real03/11 `validaHcaptcha` retornouHTTP200,
mas corpo **`{"success":false}`**; o POSTemissor200 entregou o PDF imediatamente depois. O
JavaScript oficial arquivado `onCaptchaSuccess` habilita no `next` HTTP quando o token existe,
sem consultar o campo success; `onCaptchaExpired` desabilita a tela. Não alteramos esse código
nem injetamos token/estado. A amostra prova entrega no fluxo nativo, **não validação positiva
do token pelo backend**. A guarda agora registra `CALLBACK_HTTP_NATIVO` e `success_backend`
separadamente; teste local cobre success:false. Nas quatro tarefas04/11 não houve callback,
logo validade/expiração/vínculo do token no backend nem chegaram a ser medidos. Não atribuir
a falha a sessão vencida ou callback sem evidência; TTL do token permanece desconhecido.

Próximo experimento só faz sentido para discriminar erro de classificação versus mudança da
imagem entre captura e clique: imagem/hash/caixa pareados antes e depois da resposta, pontos e
cardinalidade conferidos, callback/expiração por evento sanitizado na mesma aba. Parar em
recusa visível, imagem divergente, token expirado, limite de tarefas ou resultado indeterminado;
não enviar outra rodada com a mesma configuração para testar sorte. Nenhum novo ato pago foi
armado nesta revisão e não há orçamento restante. **US$0,024 das quatro tarefas anteriores**
permanece o gasto efetivo sem entrega; gasto adicional desta análiseR$0/US$0. Original03/11 e
recuperação comprovados, emissão autônoma pelo job ainda pendente. Log04/11 — callback e
classificação separados com evidência, sem novas tarefas ou emissão.


## Regra vigente — 04/11/2026, correção antes de qualquer gasto novo

**HTTP200 com `success:false` é falha.** A guarda passa a exigir `success === true` booleano
no JSON da validação, além deHTTP200 e uma única validação reservada. Corpo ausente/inválido,
string"true" oufalse não habilitam emissão; mesmo se o Angular nativo mostrar o botão ativo,
oPOST é bloqueado. O job distingue `AL_VALIDACAO_RECUSADA_SEM_EMISSAO` da validação indeterminada.
Replay não abre navegador ou compra outra tarefa. O PDF03/11 continua sendo uma entrega real,
mas o seu callback negativo **não homologa validação nem autonomia**; corrige a interpretação
da seção anterior, sem apagar o original/histórico.

A comparação sustentou outra correção concreta: reler imagem/enunciado/assinatura/caixa após
a classificação e antes do clique. Divergência encerra sem usar coordenadas antigas e sem
nova tarefa; imagem animada não homologada para antes da compra. Isso distingue mudança da
imagem de classificação incorreta, sem atribuir às quatro tarefas anteriores expiração ou
vínculo de sessão não medidos. Instrução bilíngue/cardinalidade já preparadas permanecem.

Nenhuma tarefa paga, validação ou emissãoAL nova nesta rodada. O limite antigo continua
consumido: quatrotarefas04/11,US$0,024 sem entrega. Correções testadas localmente; nenhum teste
pago novo usado para preencher matriz. A releaseAL que só entrega arquivo permanece em
manutenção, sem habilitar emissor. Próxima prova exige hipótese explícita/limite nominal e
aplicação destas guardas antes da compra; ausência de success:true mantém bloqueio funcional.
Log04/11 — recusa do backend passa a impedir emissão; pareamento de imagem antes do clique e
interrupção verificadas, gates fechados/abertura conjunta, sem fallback pago.

Log05/11 — guarda passa a conferir também requestIdCDP/corpo/método das respostas de validação
e emissão contra o pedido reservado/capturado. Resposta de outro pedido, mesmo success:true,
encerra com `RETORNO_AL_NAO_PAREADO` antes de emitir. Sete testes de guarda e oito dojob
aprovados; mocks corrigidos para usar o mesmo requestId/corpo nas duas fasesCDP. Isso não
atribui a recusa antiga a pareamento incorreto: causa antiga não foi fechada. Zero nova tarefa,
validação ou emissão; release de entrega existente não reiniciada, autonomia permanece pendente.
