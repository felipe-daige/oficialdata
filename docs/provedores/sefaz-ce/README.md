---
status: em-andamento
atualizado: 2026-11-04
owner: OficialData
tags: [provedor, sefaz-ce, cnd-estadual, piloto]
---

# SEFAZ-CE — negativa CADINE própria; aberta para qualquer CNPJ em 09/12/2026

[Origens](../origens.md) · [Frente estadual](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- Este README: contrato público e próxima medição controlada.
- [Catálogo operacional](catalogo-operacional.md): chave e executores.
- [Smokes](smokes.md): alcance, formulário/scripts, gastos e limites comprovados.

**Estado atual,23h50:** própria e terceiro negativos pela API nativa, arquivos e isolamento
conferidos. Monitor de entrega ativo, sem emitir. Outros desfechos e capacidade sustentada
pendentes. A prova anterior de reuso permanece separada. Gates fechados.

## Contrato público medido03/11

`https://consultapublica.sefaz.ce.gov.br/certidaonegativa/preparar-consultar` respondeu200
emChromium153 real descartável noCJF,9,163s incluindo espera deliberada1,5s. Nenhum alvo,
clique, login, solver ou emissão. Requisições nãoGET foram bloqueadas; o bloqueio deanalytics/
relatórioCSP não prova falha docaptcha ou da origem. Inputmaskauxiliar404 observado, mas a
conclusão de preenchimento depende do comportamento real, não desse erro isolado.

Formulário`#form`, radios`tipoDevedor`: CPF=3, CNPJ=2, CGF=1; campo`codigoDevedor` inicialmente
desabilitado. `change` do radio habilita/preenche máscara, CNPJ`**.***.***/****-**`.
“Pesquisar” chama `consultar()`; essa ação pode **emitir**, não deve ser usada em monitoramento.
JS remove`[._\-/]` do documento, chama reCAPTCHAnativo`execute` com action`submit`, serializa
os dois campos e anexa`g-recaptcha-response`; POSTURLencoded`/certidaonegativa/consultar`.
RespostaHTML substitui`#card-tables`. Na descoberta21h46 o desfecho ainda não estava medido;
a prova22h19 abaixo foi obtida a negativa.

Botão dePDF`postButton` chama`enviarGet()`: lê atributos`data-tipo-devedor`,
`data-codigo-devedor`, `data-num-certificado`, `data-devedor`, `data-data-retorno`,
`data-hora`, `data-razao-social`, `data-data-retorno-validade` e abreGET
`/certidaonegativa/consultarPdf` com esses camposURLencoded. Esses parâmetros não substituem
conferência da identidade noPDF; não presumir que o servidor valida os dados fornecidos.
Não executarGET dePDF com campos vazios nem montar pedido de outro alvo por hipótese.

**Preparação histórica anterior ao ato22h19:** uma intenção autorizada, guarda/reserva antes do clique/Pesquisar e do
desafio, no máximo umPOST emissor e um download pareado; capturarHTML/headers/cookies
privadamente e PDFantes do viewer. Interromper em recusa/resultado indeterminado. A página
escreve token no console: não coletar console bruto nem publicar query/cookies. Semsolver
pago ou fallback. Causa de eventual falha só com evidência; captcha não prova inviabilidade.

- [x] Formulário e scripts nativos medidos sem ato.
- [x] Ato limitado: HTML original/identidade/datas/escopo e equivalência da negativa histórica.
- [x] Provider/fonte/API, reserva cifrada, arquivos/downloads e recuperação local implementados.
- [x] Nova emissão pelo provider/API, com reserva anterior ao desafio/POST, arquivo privado e downloads.
- [x] Terceiro autorizado e monitor periódico de arquivos, sem canário emissor.
- [ ] Outros alvos/desfechos e capacidade sustentada; monitor não prova nova emissão disponível.

Log03/11 — próximaUF escolhida pelo acesso/contrato disponíveis após AM/MS; descobertaR$0,
zeroatos. SP/PE/RO e demais pendências mantidos. Gates novos fechados/abertura conjunta.

## Prova real e integração —03/11,22h19–22h38

Um único POST transmitido a`/certidaonegativa/consultar` para63.112.970/0001-07,
reCAPTCHA nativo, sem login/solver pago/proxy/fallback. Retorno200: “Pode emitir”, controle
**202626503910**. O primeiro preparo parou antes do desafio por radioCSS invisível; medição
sem POST comprovou clique no`label[for=cnpj]`. Uma execução acionou desafio mas o guarda
barrou o POST ainda não transmitido: máscara nativa restaura o CNPJ antes de serializar.
Serialização medida com token fictício e`$.post` local sustentou a correção. Total: dois
acionamentos de desafio nativo, um POST naSEFAZ; não foram três emissões nem recusa deOCR.
A instrumentação passou a guardar também o pedido recusado cifrado; console bruto nunca foi
coletado (o JS da origem imprimetoken). Reserva0700/0600+fsync antes do desafio/POST;
replay/queda não autorizam novo submit. Aba descartável fecha antes de retirar a guarda.

A resposta não traz`data-razao-social`: `enviarGet()` envia literalmente`razaoSocial=null`.
O guarda inicialmente impediu o download, semGET. Foi conferido oHTML cifrado e feito
**um único GET pareado22h21**, em outro processo, restaurando apenas os cookies da mesma
sessão; nenhum novoPOST/desafio. Apesar do nome`consultarPdf`, a origem retornou200
`text/html;charset=UTF-8`: **HTML é o original**. CNPJ exato presente, razão social/IE
mascaradas porasteriscos (não presumir nome). Negativa dos registros do **CADINE/Fazenda
Pública Estadual**, cabeçalhoPGE-CE, emitida03/11/2026 às22:19:39, válida até02/01/2027.
Não ampliar esse texto para regularidade fiscal geral ou outros desfechos.

HTML original de 4283 bytes/SHA256
`36929c122c6b42c6f5e44be5ff01d99f99a9a57aa6aa86595127153558005afd`.
PDF de 39085 bytes/SHA256
`0e7d3089e27cce7a701395f68be4e6cde121308e4fcd88229a7dc60a55afb4c0`
é **impressão derivada**, feita offline com JS/rede bloqueados e brasão oficial local;
texto/identidade/datas/escopo e inspeção visual conferidos. OHTML não foi substituído peloPDF.

Equivalência da família negativa: [catálogo públicoInfoSimples](https://infosimples.com/consultas/sefaz-ce-certidao-debitos/)
aponta a mesma entrada. Leitura local encontrou1 evento 200 do slug`sefaz/ce/certidao-debitos`
e1 PDF histórico de 22634 bytes, SHA256
`e19d2ca6151038504c31d4be579bbd301a99501c28f2b8ec1e33d83b6cd38a26`.
Parser conferiu identidade/datas/mesmo escopoCADINE. Vínculo confirmado comresultado1947 e
mesmo lote doevento: o campo`uf` histórico era null, por isso busca sóporUF tinha perdido a
associação. Zerochamada paga. Equivalência comprovada para essa negativa; CPF/CGF, contribuinte
comIE, positiva/restrição e terceiros ainda não homologados nestaUF.

Implementações:`SefazCeCertidaoProvider`, `CndEstadualDiretaCeFonte`, `SefazCe/RecuperarDocumentoApi`
e`docker/rpa/src/sefaz-ce/`. Mesmo produto`cnd_estadual`, sem card/chave/cobrança novos.
Serviço exclusivoCJF/3023, release`1066dc32a844f114`, **emissão desabilitada**, URLglobalCE
vazia e gate ausente da lista liberada. Outros atendentes/perfis não reiniciados.

API privada: conta comum / protocolo**9900000000003**, orçamento200/aceite202/fila real1.
O documento foi **vinculado depois do ato original para testar reuso local**: esse vínculo
não é checkpoint API anterior à emissão nem prova de nova emissão pelojob. Importação falhou
porarquivo copiado comdono root; worker devolveu615 sem emitir. Falha e primeira recuperação
semarquivo preservadas. Corrigida somente a propriedade do vínculo, recuperação explícita
22h36 porLaravel→RPA`/recuperar`→arquivos privados→status/downloads200, mesmoshashes;
outra conta404 nos três caminhos, conflito422/replay mantém protocolo/ledger, jobs0,
tokensrevogados. **Nova emissão pelo provider/API ainda não medida**; sua lógica usa o
contrato nativo corrigido e gate adicional de manutenção.

Capacidade: lote HTTP **local de 20**, dois donos/alvos simulados, pico 1 serial, duplicatas/conflitos/
rotas deoutrasUFs recusados; não são20certidões nem vazão daSEFAZ. Reinício real somente CE
22h38 manteve bytes/recuperação/recusa deoutro responsável. Supervisor ativo/NRestarts0 prova
processo, não disponibilidade funcional. Monitor deorigem/entrega sustentados ainda pendente.
Gasto externo realadicionalR$ 0. Gates fechados/abertura conjunta. Provas privadas:
`assets-privados/sefaz-ce-api-sp-camadas-20261103/`. Log03/11 — descoberta avançou a original,
equivalência negativa e recuperaçãoAPI; emissão nova viaAPI/capacidade seguem explícitas.

## Emissão nova pelo fluxo API —03/11,22h50

A lacuna funcional registrada às22h38 foi encerrada sem confundir o reuso anterior:
**novo protocolo9900000000004**, conta integradora comum9930000000001, CNPJ próprio
63.112.970/0001-07. Orçamento200/aceite202/fila database real1, worker→RpaClient→atendente
CE temporário3024→provider nativo da release1066dc32a844f114→SEFAZ. Ato concreto apresentado
antes da execução, dentro das autorizações vigentes; uma submissão, sem solver/proxy pago.
Atendente temporário aceitou somente uma operação desse responsável/alvo e encerrou após
responder; serviço permanente3023/emissãofalse, URLglobal vazia e gates públicos preservados.

Checkpoint nativo da própria intenção, UUID60014fb2-421c-538a-9d82-54e916cc9e19:
reserva22:50:30.001 → desafio22:50:36.493 → marcadorPOST22:50:38.146 → download reservado
22:50:39.004 → arquivos/manifesto22:50:40.353. Auditoria cifrada confirmou **um pedido emissor
POSTconsultar e um GETconsultarPdf, ambos200**, cookies antes/depois e headers preservados;
sem reconstrução ou importação posterior. Resposta do documento continua HTML, mesmo na
rota chamadaPDF. Resultado`proveniencia=ATO_DA_INTENCAO`, distinto do reuso9900000000003.

Nova certidão **202626504607**, emitida03/11/2026 às22:50:38, válida até02/01/2027, negativa
CADINE/PGE, CNPJ exato, IE/razão social mascaradas pela origem. HTMLoriginal4283bytes/SHA256
`fc18b930e7af06fff63c38ac5e7c49f266314b2512a4fc2bf60e62deb9294d18`;
PDF derivado39280bytes/SHA256
`9580fdb61aacbed6e02eb4dfbb39594f574514a248db08a5dedbb7e41f8e4bef`.
ParserHTML/PDF, datas/escopo e inspeção visual conferidos. API arquivou os dois formatos e
entregou status/PDF/HTML200 na primeira execução desse protocolo. Outra conta404 nos três
caminhos, conflito422, replay conserva protocolo/ledger, nenhuma segunda chamadaRPA,
jobs0 e tokens revogados. RPA registrou10,768s sem espera na fila desta amostra; não é SLA.

Após o atendente temporário encerrar, **recuperação só de arquivos** pelo serviço permanente
3023 devolveu os mesmos hashes e recusou outro responsável, sem origem/captcha/POST emissor.
Emissão funcional nova viaAPI, reuso de artefato anterior e recuperação local desta nova
intenção têm provas separadas. No total desta frenteCE: doisPOSTs emissores em dois atos,
três desafios nativos (um anterior barrado pelo guarda); nenhum solver pago, gasto externo
realadicionalR$0. Dois documentos do mesmo CNPJ não homologam atendimento a clientes,
novos desfechos, vazão sustentada ou disponibilidade. Lote local20 continua apenas local.

Pendência concreta agora: terceiro/outros desfechos, estabilidade/monitor funcional e
capacidade sustentada; primeira emissão API deixou de ser pendência. Próxima descobertaAL,
sem bloquear SP/RO ou apagar suas limitações. Provas novas em
`assets-privados/sefaz-ce-api-real-20261103/`, separadas do pacote de reuso anterior.
Log03/11,22h55 — caminho nativo provider→API→arquivo→download medido com nova emissão;
gates fechados e abertura conjunta preservados.

## Terceiro e monitor de entrega —03/11,23h12–23h50

**Terceiro autorizado Brasil Salomão e Matthes Advocacia,44.230.464/0001-60**: protocoloAPI
privado9900000000005, conta comum9940000000001. UmPOST/GET pareados na própria intenção,
reserva23:12:09.924 anterior ao desafio23:12:15.239/POST23:12:16.574. NegativaCADINE
**202626504739**, emissão03/11 às23:12:17/validade02/01/2027, CNPJ exato; nome/IE mascarados
pela origem, sem preencher inferências. HTMLoriginal4283bytes/SHA256
`1ad8862e958cac8909306a36507f124df4144e64a21d587f81ad5ab2993a04c0`;
PDF derivado39009bytes/SHA256
`60d8a946317661a6f8dea71612489812dd83365f9e39947e6ab5461c1cc308e0`.
Arquivo privado eAPI/status/HTML/PDF200, outra conta404 nos três caminhos, replay mantém
protocolo/ledger, conflito422, jobs0/tokensrevogados, RPA9,066s nesta amostra. Atendente
3024 temporário encerrou apósresponder. Nenhuma resolução humana/solver pago/R$0 externo.

Recuperações locais pela3023 conferiram os hashes distintos própria/terceiro e recusaram
usar o UUID deum alvo com o documento do outro. Parser/regressão também recusa PDF do terceiro
para o pedido próprio. Isso valida esses dois alvos negativos; não é cobertura genérica de
clientes, CPEN/restrição ou capacidade sustentada. Não existe alvo adequado para novos
vereditos nesta frente; ficam pendentes, sem emitir repetidamente para preencher matriz.

Monitor CE integrado ao timerestadual existente a cada5min, sem novosPOSTs emissores ou
manutenção de captcha/sessão. Release monitor`3997dc95ac069cec`; verifica separadamente:

- Processo: GETinterno3023/estado e escopo exclusivoCE, sem chamar isso de emissão funcional.
- Origem: GETpúblico200/latência, sem cookies, desafio ou submissão; não homologa formulário.
- Entrega: recuperação da intenção conhecida em3023/recuperar, hashes deambos arquivos,
  assinaturaPDF e parserHTML deCNPJ/controle/escopo; sem repetir impressão ou emissão.
- Histórico funcional: data da última **emissãoAPI validada**, idade observada e data da
  conferência dos arquivos; `emissao_atual=NAO_TESTADA_SEM_NOVO_ATO`. Não converter a leitura
  local em disponibilidade de uma nova emissão, SLA ou renovação de sessão.

A primeira rodada23h21 confirmou própria/terceiro eGETorigem200; provas de monitor têm
horário próprio, separado dos atos. Alteração dehash, identidade, retornoFALHA ou processo
indisponível acende aviso e não aciona retentativa emissora. Provas privadas do monitor são
restritas a intenções validadas; nenhum CPF/CNPJ/cookie/token aparece no resumo de saúde.
Monitor deentrega e terceiro deixam de ser pendência; capacidade sustentada/desfechos e
abertura conjunta seguem abertos. Log03/11,23h50 — terceiro nativo e monitor implantados;
URLglobal/emissão permanente/gates públicos continuam fechados.


Continuidade04/11,00h58BRT — timer5min ativo; processo responde, GETorigem200 e arquivos da
própria/terceiro conferidos com os hashes anteriores. Última emissãoAPI datada é preservada;
nenhum novoPOST, desafio ou emissão. Mantém pendências de desfechos/capacidade/abertura conjunta.


Log04/11,01h53 BRT — monitor passivo segue separando atendente, origemGET200 e arquivos
própria/terceiro conferidos; sem canário de nova emissão, novos atos ou custos. Capacidade e
continuidade permanecem pendentes; nenhum gate foi aberto.


04/11,17h38 BRT — monitor mantém atendente responde/GET200(372ms)/arquivos própria+terceiro
conferidos, sem emissão nova. Leitura17h42 confirmou os mesmosPID/início/perfilSP/PE. Sem
renovação/login por este monitor; disponibilidade contínua permanece não homologada.

- 09/12/2026 — Abertura (Felipe, cobertura própria das UFs com a revenda sem saldo): a trava dos dois
  CNPJs do piloto saiu de `planoCe` e do Laravel (provider e fonte); gate `cnd_estadual_direta_ce`
  na lista liberada; só CNPJ. Para valer: `RPA_SEFAZ_CE_BASE_URL=http://rpa-cjf:3023`, release nova,
  unit `oficialdata-sefaz-ce` com `RPA_SEFAZ_CE_EMITIR=true` e emissão real no CNPJ da casa.
