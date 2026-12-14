---
status: em-andamento
atualizado: 2026-12-09
owner: OficialData
tags: [api, cnd-estadual, caddi, manutencao]
---

# CND estadual própria pela API — manutenção

[Índice API](README.md) · [Spec estadual](../../provedores/sefaz-estaduais/caminho-proprio.md)

## Contrato implementado

> 🔴 **Este bloco estava DESATUALIZADO em dois pontos; corrigido em 10/11/2026 (ver a seção
> "2026-11-10 — dezessete endpoints por UF" no fim do arquivo).** O que ele dizia e não é mais:
> *"`integravel=false`, somente admin em manutenção"* — a unificada ABRIU a cliente em 09/11/2026,
> com smoke pago no protocolo 1098; e *"a spec antiga `cnd-estadual-mg` foi preservada"* — ela
> deixou de ser "antiga" e passou a ser o primeiro membro da família por UF, com a chave de fonte
> trocada de `cnd_estadual_direta_mg` para `cnd_estadual`. O resto do bloco segue valendo.

`EspecificacaoCndEstadual`, slug`cnd-estadual`, mesma chave comercial`cnd_estadual`, **aberta a
cliente desde 09/11/2026** (faixa própria: R$0,33 avulso, R$0,19 no Integrador). Além dela há
**dezessete endpoints por UF** desde 10/11/2026, dos quais dois vendidos (`cnd-estadual-mg`,
`cnd-estadual-rs`) e quinze de admin, um por gate fechado. Abertura de UF nova continua conjunta.

| Etapa | Rota | Efeito |
|---|---|---|
| Orçar | POST`/v1/orcamento/cnd-estadual` | Recebe`cpf_cnpj`/`uf`; preço,cota,disponibilidade; não emite,cobra ou reserva |
| Executar | POST`/v1/consultas/cnd-estadual` | Mesmo alvo; revalida e debita/reserva cota pelo motor comum;202 com protocolo |
| Acompanhar | GET`/v1/consultas/{protocolo}` |202 pendente; resultado/erro terminal e cobrança líquida; nenhuma emissão nova |
| Documento | GET`/v1/consultas/{protocolo}/documento` | Original privado arquivado, autenticado e restrito à conta/escopo; não cobra nem emite |

Bearer da conta e liberaçãoAPI usuais; nenhum token de humano é reaproveitado. Nome/finalidade
e cadastro de alvo seguem o contrato comum. UF é obrigatória para disponibilidade: ausente,
sem caminho próprio liberado ou alvo fora do escopo retorna indisponível, sem cobrança.
MG/RS/GO/BA/MS/MT/MA/AP/SP/PB possuem seleção própria porUF, sujeita a gates/requisitos.
AC/PR e demais sem caminho homologado são recusadas. **PE permanece excluído nesta manutenção**: GPF publicado pela revenda ePortal entregaram texto igual
para negativa do próprioCNPJ semIE ativa (controle/instante diferentes). A correspondência
dessa amostra não cobreCPF/IE/narrativa/positiva nem a execução do intermediário. Ambos
cobrem dívida ativa e são inválidos para licitação pública. A ressalva não impede substituir um serviço equivalente:
o escopo pedido é reproduzir a CND atual, sem criar produto CRF. Comparação histórica e limites abaixo.
Não transformar implementação de provider em cobertura comercial.

`CaminhoDiretoResolver` no canalAPI conserva a fonte própria mesmo se o gate fechar após
aceite. Matriz recusa cedo e job não volta à InfoSimples. Preço/chave/cota continuam no motor
comum; preço público da API em manutenção fica indefinido, sem criar tabela comercial nova.
Resposta v1 projeta UF/status/controle/datas/escopo/situação literal/mensagem/download, sem
paths privados/base64. Datas calculadas indicam`validade_calculada`; ressalvas permanecem.

## Prova funcional em produção — 02/11

Conta própria já liberada, processo de manutenção com gatePB apenas na memória e fila
database exclusiva`api-sefaz-pb-homologacao-20261102`. Gates persistidos fechados; nenhum
mock de origem. Orçamento/aceite pelo KernelHTTP Laravel; worker real consumiu job e
callback real fechou o lote. Acompanhamento/download/replay passaram porHTTPS da aplicação
(entradaTLS do host, certificado validado; DNS do container aponta localhost).

- **1068:** recusa interna antes de filaRPA/POSTSEFAZ; UUIDv5 Laravel não era aceito pelo
  validadorv4. Cota devolvida, nenhum documento. Corrigido/testado para v4/v5 no PB3019.
- **1069:** umPOST PB, original **833A.74DC.9E51.5F33**,5797bytes, CNPJ próprio completo
  conferido. SHA256`704206fde10361890b8f4a108a5bc63f75bc823a4357b86930b0024a099986bb`.
  Orçamento/aceiteR$0 pela cota, uma unidade consumida e saldo preservado; custo externoR$0.
- DownloadHTTPS200/application-pdf preservou exatamente bytes/hash do original. Novo GET
  não emitiu. Replay manteve202/protocolo1069; mesmo identificador com outro alvo retornou422,
  zero novos jobs/atos. Tokens temporários revogados; testes também recusam leitura por outra conta.
- PilotoCLI foi iniciado como root; diretório privado mensal ficou sem acesso pelo PHPweb.
  Propriedade dos arquivos/diretório da rodada corrigida parawww-data, sem alterar bytes.
  Procedimento futuro:`docker exec -u www-data`. Não foi alteração do contrato de download.

ReservasRPA não expiram sozinhas e UUIDv5 conserva intenção por lote/alvo/provider, inclusive
quando o job é entregue novamente sem resposta cacheável. Documento fica fora doUUID para
que troca de alvo no mesmo pedido conflite. Intenções novas não são deduplicadas por CPF/CNPJ.
Cliente deve enviar o POST de execução uma vez e acompanhar pelo protocolo recebido;
não usar emissão como polling ou keep-alive. Replay explícito segue proteção comum da API.

### MG e RS pela entradaHTTPS e worker comercial — 02/11,20h

Prova além do pilotoPB: orçamento,aceite202,fila`api` normal/worker-api existente,
acompanhamento,download e replay passaram pela entradaHTTPS real, sem gate em memória,
mock de origem ou fila auxiliar. MG/RS já estavam ativos na web; ofertaAPI continua somente
admin em manutenção. Cada alvo/UF consumiuuma unidade da cota, sem débito de saldo/custo
externoR$0. Mesma chave comercial; PDF/arquivo/controle/intenções distintos entre pedidos.

| UF/alvo autorizado | ProtocoloAPI | Controle | Bytes | Medição |
|---|---|---|---|---|
| RS/própria63.112.970/0001-07 |1070|42671374|92129|4,215s atédownload|
| RS/Brasil Salomão44.230.464/0001-60 |1072|42671382|91968|3,287s atédownload|
| MG/própria |1071|5DBFA3B4BE67AE7EC31AE0D444DDCA92|268437|31s no worker;primeira espera do cliente encerrou ainda202,GET posterior entregou sem novo pedido|
| MG/Brasil Salomão |1073|81A0DA367C70ED476D67FA39658FAD4A|268430|21,873s atédownload|

MG imprime CNPJ completo e razão social:F.D.D.SERVICOSLTDA/BRASIL SALOMAO E MATTHES ADVOCACIA;
alcance administrativo e dívida ativa, com ressalvaITCD no original. RS imprime CNPJ base,
matriz/filiais, sem nome do titular, exclusõesDASN/PGDAS-D eITCD/ITBI conforme original;
não afirmar quitação desses itens. Validade explícitaMG31/01/2027 eRS31/12/2026. Texto,
visual,identidade e hashes dos quatro downloads conferidos; hashes no ledger de cada órgão.
Replay202 manteve os protocolos;mesma chave com outro alvo422. Nenhum novo job/emissão,
nenhum token temporário remanescente. Uma prévia do terceiro apontou ao diretório da rodada
própria e foi recusada localmente antes dePOSTAPI/origem; intento corrigido em diretório
separado. Metadados desse erro de piloto preservados como tal, conferência dos resultados
próprios refeita pelo banco e arquivos. Não confundir essa recusa com indisponibilidade da UF.

**Proteção do canal, sem alterar a web:** `CndEstadualApiFonte` conserva o contrato da fonte,
marca emissão não idempotente e passa`somente_um_ato`. RS não repetePOST “em processamento”
naAPI;MG não repete consulta após401/419. Falha estorna/encerra sem pendência emissora.
UUIDv5 por intenção, mais reserva atômica0600 em`storage/app/private/cnd-estadual-intencoes`,
fora do cache apagável, bloqueia nova entrega do mesmo job inclusive comattempts=1/cache
ausente. Reserva vazia/corrompida não libera ato; revisão manual necessária, semTTL liberador.
Arquivos não contêm credenciais/cookies/tokens. Preço/cota/comportamento webMG/RS preservados.
Datas legadasdd/mm passam à representaçãoISO estrita no contratoAPI, sem tocar no PDF;
data inválida vira`null`, não outra data por inferência. Testes verificam esses limites.

Provas privadas:`assets-privados/sefaz-estaduais-pb-api-20261102/`. Esta é prova real da cadeia
em manutenção e de uma operaçãoPB; não homologa clienteCADDI, outras UFs por extrapolação,
capacidade sustentada, disponibilidade ou custo humano recorrente.

## Implantação e pendências para CADDI

Validação da implantaçãoPB:94testesPHP/1117asserções,62Node ePint12arquivos. Após a política
MG/RS/intenção/datas:109testesPHP/1187asserções em banco exclusivo,mais regressãoMG401
com1teste/6asserções ePint9arquivos;regressãoNode estadual final74testes aprovados,
incluindo handshakePE com upgradeWebSocket atrasado local e zero acessos àSEFAZ.
Deadlocks de migrations no banco de teste compartilhado foram registrados como falha de
ambiente, sem contar como aprovação; a suíte passou no banco temporário exclusivo. Prévia
Blade da nova entrada revisada em1440/390px,claro/escuro,comInter carregada e sem overflow;
sem mudança de layout. OriginaisSP/PB também conferidos visualmente.

- [x] Duas rotas registradas/cacheadas;401 medido pela entradaHTTPS sem token.
- [x] Orçamento/execução/acompanhamento/download e isolamento entre contas cobertos em testes.
- [x] PB funcional real com worker database e original conferido porHTTPS; dois alvos PB
  também atravessaram provider/RPA/arquivo em fila simultânea, fora desta operaçãoAPI.
- [x] Manutenção3018 aplicada19:26, release`ff588c6b-ec61fc992217`, somenteAP/SP/PE;
  UUIDv4/v5 e diagnósticoPE alinhados ao3019. Mesmos PIDs/inícios dos Chromes;SP reconectou,
  PE pediu umPermitir humano e confirmou ponte/formulário às19:31. Não houve login/emissão
  nesta manutenção. WorkerAPI ocioso recarregado19:31:07 com configuraçãoPB e código novos.
  Não reiniciar outros workers nem usar`queue:restart` global para esta recarga.
- [ ] Prova funcional do canal em cada UF a ofertar, capacidade/concorrência agregada,
  observação de disponibilidade e esforço operacional. SP exige autenticações humanas
  recorrentes; PE exige equivalência documental, não só conexão funcional.
- [ ] Abertura conjunta aprovada e validação com a integração/contaCADDI, com orçamento e
  escopo comercial acordados. Nenhuma conta externa liberada por esta implantação.

## Log

- 2026-11-02,21h — Conta integradora comum em Kernel/banco/fila privados emitiu uma vez
  MG/RS/AP/PB e recebeu os quatro originais, com débito fictício deR$0,30/UF; isolamento
  conferido. Lotes locais, restrição cobrada semPDF, falhas estornadas, observaçãoSP/PE e
  orçamentoR$0,22 registrados abaixo. Nenhuma abertura pública ou tarifa alterada.

- 2026-11-02 — ContratoAPI estadual em manutenção implantado;1068 recusado sem emissão e
  1069 concluiuPB/worker/arquivo/downloadHTTPS. Gates, preço/cota e ausência de fallback preservados.
- 2026-11-02 — MG/RS próprios e terceiro atravessaramHTTPS/fila comercial/download; reserva
  persistente e tentativa única no canalAPI, datasISO;nenhuma abertura comercial ou prova de escala.

## Validação para CADDI — conta comum, 02/11,21h

**O que foi provado:** duas contas semadmin em banco temporário exclusivo; conta executora
com acessoAPI usual e outra para isolamento. Spec admitida somente no KernelHTTP privado
deste processo, com gateUF em memória e fila database exclusiva. Provider/origem reais,
sem mock, quatro atos totais para63.112.970/0001-07, um porUF, custo externoR$0, sem retry.
OrçamentoR$0,30, débitoR$0,30 no aceite e download200 por operação. **Saldo, contas, cota e
ledger de produção não foram alterados:** o financeiro desta prova era fictício no banco
isolado. Não é validação da entradaHTTPS por clienteCADDI; a entradaHTTPS/fila comercial
já tem as provas administrativas1070–1073. A porta pública continua somenteadmin/404
para integradora comum; não se abriu exceção persistida por conta ou se alterou preço.

| UF | Protocolo no banco exclusivo | Controle | Bytes / SHA256 |
|---|---|---|---|
| MG |9000000000001|A832A25DA87D9FBB39DA47F1C43A40A8|268384 / `56ac6a57605bc0dae231ef046fda4dfc817c684e1edb109d0c6bf604b74282c9`|
| RS |9000000000002|42671374|92564 / `c58c789f4547bedc8a7610125791ee8fe61f9c693cc634882d806fd113237374`|
| AP |9000000000003|7103.2BA3.9EB8.811F|6786 / `ef5250cb1a55032d45ac696371fa207c158480bb984c2965deb2f9d64c1bc8ac`|
| PB |9000000000004|CDEE.3526.9EB9.0002|5795 / `a7db7a66f4cfb38989a0cd3fa1a5f05ca0bf4b8ce03819ecfac515298e2ed2c8`|

PDFs/textos/visual/identidades conferidos: MG CNPJ completo e F.D.D.SERVICOSLTDA; RS base
63112970/matriz-filiais; AP/PB CNPJ completo, sem razão social. Ressalvas anteriores mantidas.
RS conservou o controle já observado1070, com bytes/hash diferentes: não exigir controle novo
como prova de isolamento de intenções. RS levou1,836s no ciclo privado; os outros ciclos não
têm latência E2E utilizável desta rodada. Piloto inicialmente esperavaBinaryFileResponse,
mas download éStreamedResponse; conferidor também não admitiaCNPJ/CPF e espaços internos
do extratorMG. Corrigidas apenas as conferências; GET nos mesmos protocolos entregou os
originais, **zero nova emissão**. Metadados iniciais e finais preservados separadamente.

Acompanhamento antes do worker202, conclusão200, download200; outra conta404 no protocolo
e no documento. Token legado com escopo insuficiente403 em MG/AP/PB reais e nos quatro
casos locais; tokens novos são`consultas:todas`, conforme contrato vigente. ReplayAP/PB/RS
retornou202/mesmo protocolo e conflito422. A chaveMG inicial não foi persistida pelo piloto:
nesta rodada não se repetiuPOST; replayMG permanece coberto pela prova administrativa e teste.
Todos os tokens temporários revogados. [Evidências privadas](../../../assets-privados/sefaz-estaduais-caddi-20261102/).

**Restrição versus falha, em conta comum com origens locais controladas:** MG403 e HTMLRS
“restrita ao sujeito” concluem com status restrito, sem afirmar negativa/débito, semURL/PDF;
download602. O motor **mantém a cobrança pelo resultado**, pois não é falha técnica. MG503,
RS503 e falhaAP/PB estornam integralmente, semPDF, pendência emissora ou repetição após
redelivery. Se o acordoCADDI pagar somente porPDF entregue, a cobrança de restrição é uma
divergência comercial concreta a resolver antes da abertura, sem mudar a regra nesta tarefa.

### Lote local e limites medidos

- TransporteHTTP/fila/reserva reais emloopback, executor local semChrome: **100 intenções
  porUF AP/PB**, cada uma enviada duas vezes ao mesmo tempo, dois alvos alternados.
  90 sucessos locais/10 falhas injetadas porUF; pico1, 100 duplicatas concorrentes,100replays
  após recriar registro e100 conflitos recusados, sem troca de retorno. Reserva ainda em
  gravação fecha com`REGISTRO_PEDIDO_A_CONFERIR`, sem liberar execução adicional.
- API Laravel local: **20 intenções porUF**, quatro ondas de5, aceites/debitos/arquivos/downloads
  conferidos. Sexta em andamento recebe429/Retry-After30/sem débito. Relógio virtual avança
  entre ondas; não é benchmark de segundos reais, navegador ou SEFAZ. Polling e download
  também consomem balde:60requisições/min/token e120/min/conta na configuração conferida.
  Ensaio separado atingiu o teto60 e recuperou após avanço virtual, sem emitir/cobrar.
- Dois processos3018/3019 têm filas próprias. **Não há prova de teto agregado entre processos**,
  folga de memória, vazão de origem ouSLA. Volume mensal simulado não homologa essa capacidade.
- AP passou a publicar`validade_calculada=true`, situação literal e escopo no bloco/API;
  PDF e cálculo60dias preservados. Correção testada localmente, sem quinto ato real.

### Matriz curta de oferta deste canal

| UF | Estado CADDI agora | Evidência | Bloqueio concreto |
|---|---|---|---|
| MG | Piloto; web já ofertável no escopo vigente |HTTPS administrativo + conta comum privada/PDF, falha/restrição locais|NovaAPI somenteadmin; aceiteCADDI, política semPDF e abertura conjunta pendentes|
| RS | Piloto; web já ofertável no escopo vigente |Mesmo fluxo, ALTCHA local, baseCNPJ e ressalvasPDF|Mesmos bloqueios; taxa real de restrição e disponibilidade sustentada não medidas|
| AP | **Aberta 07/12/2026** (tela e `cnd-estadual-ap`) |Dois alvos/provider e conta comum/API, lote local100RPA+20API|Capacidade agregada e outros desfechos pendentes; falha estorna, sem revenda|
| PB | **Aberta 08/12/2026** (tela e `cnd-estadual-pb`), qualquer CNPJ |3019 isolada, dois alvos reais, conta comum/API, lote local100+20|Demais desfechos/capacidade pendentes; desfecho fora da negativa estorna, sem revenda|
| DF | **Aberta 08/12/2026** (tela e `cnd-estadual-df`), qualquer CNPJ |3020 no nó CJF, dois originais próprios, API privada|Contribuinte cadastrado no DF e demais desfechos não medidos; falha estorna|
| AM | **Aberta 08/12/2026** (tela e `cnd-estadual-am`), qualquer CNPJ |3021 no nó CJF, HTML original e PDF derivado, API privada|Outros desfechos, CND completa e capacidade pendentes; falha estorna|
| SP | Pendente para oferta autônoma |PDFs próprios/terceiro, recuperação regular após500, monitor passivo7amostras|Quatro autenticações humanas no dia observado; sem renovação autônoma ouSLA|
| PE | Piloto técnico da negativa de dívida ativa |Dois alvosPortal, própriaGPF; textos iguais salvocontrole/instante|API ainda excluiPE; comparação com entrega histórica da revenda não disponível neste acervo e demais desfechos não medidos|

**Ofertável agora pela novaAPI à CADDI: nenhumaUF enquanto a porta estiver em manutenção.**
Não confundir isso com desligar a ofertawebMG/RS já existente. Gate novo fechado não torna
o caminho inviável; liberação é decisão comercial separada e conjunta, com preço/escopo,
cota, conta integradora, suporte e responsabilidade por indisponibilidade definidos.

## Custo por documento entregue e simulaçãoR$0,22

**Medido:** gasto externoR$0 nos quatro atos reais desta rodada; sem solver/proxy pago ou
fallback. Quatro atos entregaram quatro originais; erros do conferidor foram resolvidos porGET,
sem ato extra. Amostra pequena não estima taxa de falhas. Em31/10, primeiro atoAP gerou
certidão visível mas não capturou o original; isso foi perda de captura, não custo externo
faturado. Não extrapolar esse histórico nem as10falhas locais injetadas para taxa mensal.

**Modelo:** `custo/documento = (gasto_externo_total + infraestrutura_rateada +
horas_operação×valor_hora + suporte/manutenção_rateados) / PDFs_entregues`.
Tentativa sem entrega entra no numerador e não no denominador; não é retry automático.
Tempo de execução do browser é consumo de recurso, não tempo humano cobrável. Não há fatura
de infraestrutura rateada nem cronometragem recorrente de suporte nesta homologação;
portanto o custo econômico completo **ainda é estimado**, nãoR$0 só porque a origem é gratuita.

Premissas transparentes para orçamento, **sem alterar contrato/tarifa**: infraestrutura
R$100/mês, suporte/manutenção rotineira1h/mês aR$60/h e operação média hipotética de3s
por tentativa encaminhada aR$60/h (R$0,05). Não são medições nem preços contratados.
Investimento inicial, renovaçãoA1/licenças, impostos, taxas de recebimento e operação assistidaSP não incluídos;
os resultados abaixo são antes deles. R$0,22 aplica-se **somente aoPDF entregue**, sem
contar pedidos de catálogo que não sejam efetivamente encaminhados a estas UFs. Os volumes
são totais somadosMG/RS/AP/PB, não porUF, nem demanda já observada daCADDI; o mix real
porUF e o rateio econômico precisam ser informados para substituir estas premissas.

| Encaminhados/mês | Entregues se100% | ReceitaR$0,22 | Custo orçado total | R$/entregue | Resultado antes das exclusões |
|---|---|---|---|---|---|
|500|500|110,00|185,00|0,3700|−75,00|
|1.000|1.000|220,00|210,00|0,2100|10,00|
|5.000|5.000|1.100,00|410,00|0,0820|690,00|

Sensibilidade a **5% sem entrega, hipótese**, mesma quantidade efetivamente encaminhada,
sem repetir emissões para compensar falhas:

| Encaminhados/mês | PDFs entregues | Sem entrega | ReceitaR$0,22 | CustoR$/entregue | Resultado antes das exclusões |
|---|---|---|---|---|---|
|500|475|25|104,50|0,3895|−80,50|
|1.000|950|50|209,00|0,2211|−1,00|
|5.000|4.750|250|1.045,00|0,0863|635,00|

Tempo humano orçado total85/110/310min por mês (fixo+variável); parte variável das tentativas
sem entregaR$1,25/2,50/12,50. Infra consome recurso também nas falhas, mas seu rateio fixo
não some. Equilíbrio do orçamento sem taxas/impostos: aproximadamente942encaminhados com
100% de entrega ou1.007 com95%; **não é recomendação de preço nem garantia de demanda**.
A1.000/mês a margem é praticamente nula antes dos custos excluídos. Cada1min humano extra
porPDF aR$60/h somaR$1,00, incompatível comR$0,22. SP precisa de modelo assistido separado;
quatro logins observados num dia não autorizam supor sua repetição diária nem custo autônomo.

Tarifa existente não foi trocada porR$0,22: nos quatro aceites desta prova a conta comum
sem cota orçou/debitouR$0,30 em saldo fictício. AcordoCADDI, regra de restrição semPDF,
rateio real de infraestrutura, valor-hora, tributos/taxas e volume efetivamente roteado porUF
precisam ser fechados antes de assumir viabilidade comercial. PlanilhaJSON reproduzível em
`assets-privados/sefaz-estaduais-caddi-20261102/simulacao-economica.json`.

## Continuidade técnica02/11,22h — GO/BA/MS/MT/MA

Esta rodada trata implementação/homologação e gasto real; nenhuma alteração de preço,plano,
cota ou proposta. SeleçãoAPI das cincoUFs já existia; completada com conferência doPDF
(assinatura/teto5MiB,órgão,CNPJ/CPF associado,controle/emissão/validade/situação legíveis),
escopo e indicação de validade calculada. Divergência não arquiva documento de outro alvo
e encerra sem repetição/revenda. Fonte continua nãoidempotente e reserva durável porintenção.
MTAPI não reenviaPOST interceptado;MS/MAAPI só leem umcaptcha porintenção. Políticaweb
anterior preservada; novos gates fechados,canal público somenteadmin e abertura conjunta.

| UF | Prova funcional nesta rodada | Original / limite |
|---|---|---|
|GO|KernelHTTP/fila database/worker real/provider/arquivo/download200|77420642,7565bytes;CNPJ correto,120dias calculados,R$0 externo|
|BA|Mesmo fluxo real e outro dono404/replay202/conflito422|20265468274,99057bytes;razão social mascarada,CNPJ correto,60dias calculados,R$0 externo|
|MT|Mesmo fluxo real,espera porGET do requerimento semreenviar emissão|0065626607,10290bytes;CNPJ correto,validade explícita31/12/2026,R$0 externo|
|MA|Mesmo fluxo real após1OCRCapSolver autorizado|269601/26,4023bytes;emissão original31/10/2026,validade29/01/2027,novo rodapé02/11;sem presumir emissão nova|
|MS|Fluxo local completo;rodada real encerrou semPDF/retry0/estorno integral|Preparação manual expirou;intenção nova com1OCR autorizado reconhecido,semPDF e semrepetição. Etapa exata não preservada,causa aberta|

Conta comum/banco/fila exclusivos,não admissão pública;gates deprodução inalterados. PDFs
originais/textos/visual/hash conferidos nos quatro sucessos,arquivos separados,outra conta
404,replay202 mesmo protocolo/conflito422,filas finaisvazias. Uma operação porUF desta
rodada;não demonstra vazão/volume/disponibilidade sustentada. MSmanual expirou após600s e
também venceu oBearer privado10min: erro do piloto separado do órgão. A segunda intenção
MS não entregou e foi estornada no banco privado,semjob pendente e semnovatarefaOCR.
Delta agregado da conta privada concorrente não serve de cobrança poroperação; conferência
feita porprotocolo. Não alterar o financeirodeprodução para corrigir metadado do piloto.

CapSolver existente foi confirmado por código/configuração e documentaçãoImageToTextTask.
Após rejeição inicial doauto-review,usuário autorizou explicitamente apenasimagem/destino/
umatarefaMS+umaMA,semrecarga/fallback/retry. Ambas reconhecidas. Variação de saldoUSD0 na
precisão daAPI,semcusto individual retornado: registrar essaobservação e custo individual
não informado,sem inventar tarifa/conversãoR$. OrigemR$0;negativasGO/BA/MT não usaram solver.
Não se exige mais leitura manual/VNC paraessasduasrodadas,ambas encerradas.

**Equivalência com a fonte vigente:** páginas públicas dos cincoslugs confirmam osportais
medidos;nenhumachamada paga àrevenda. Acervo deeventos200 ePDFs foi lido:GO990/1006,
BA994/1002,MS853/930/941/949/954/1009/1026,MT995/1008/1029,MA1007. Os blocos têm`uf=null`;
exigirUF estruturada escondia arquivos existentes. Órgão/título/ressalvas conferidos no
conteúdoPDF. NegativasGO/BA/MS/MA correspondem às famílias próprias;MA histórico temoutro
alvo. EmMT,acervo inclui positiva e recibo/negativa,mesma famíliaSEFAZ/PGE;isso não comprova
positiva própria. CPF/IE/terceiros novos/positiva/restritivo próprios continuam pendentes.
MA não foi ampliado paraPGE/dívidaativa;MT exclui obrigações não informatizadas/integradas.

**Validação:** 154 testes PHP/1329 asserções no banco exclusivo e 72 testes Node
estaduais aprovados, incluindo 12 da sonda SP e 3 da sonda passiva. Uma execuçãoNode ampla incluiu indevidamente piloto manual semfixture
no diretório temporário: falha deambiente,preservada;suíte `*.test.mjs` concluiu72/72.
Testes verificam rejeição de outroalvo/órgão/HTML,redelivery semato,arquivo/download,replay/
conflito,captchas limitados e falhas,sem chamar origens/solvers externos.
Provas/gastos:`assets-privados/sefaz-estaduais-cinco-api-20261102/`,ledgers noscincoórgãos.

Log02/11,22h: cincoUFs reforçadas naAPI,quatro originais reais,MS falha preservada,
monitorpassivoSP/PE implantado;descobertaChromiumDF/RO/AM sememissão. Sem mudançascomerciais.


## Continuidade técnica03/11 — OCR e diagnóstico

MS/MA suportam seleção `consultas.providers.sefaz_{ms,ma}.ocr_api`/env correspondente
`SEFAZ_MS_OCR_API` e`SEFAZ_MA_OCR_API`: padrão2captcha, alternativa explícitacapsolver,
sem cascata. Nenhum env/gate persistido mudou. API: uma tarefa porintenção; MA confere quatro
caracteres antes doato. MS ignoraOCR seform falha e registra etapa/HTTP/UUID/tempo, semalvo,
URL,cookie,chave oucorpo. Falha estorna e não retenta; semfallback pago. Custo individual
CapSolver precisa de conciliação, não assumir o fixo legado como medição desse fornecedor.

Novo pilotoMS autorizado: conta comum/banco/fila privados, orçamento200/aceite202,
uma ImageToTextTask, uma validação200/JSON que recusoucaptcha, zeroPOSTemissão e nenhumPDF.
Protocolo9500000000001 encerrado/estorno integral/tokens0/jobs0. Não completa prova funcional
API MS; agora etapa conhecida, causa aberta. Nenhuma nova tarefaMA ou liberação pública.
181PHP/1440asserções,73Node ePint8arquivos aprovados. PE continua fora daAPI, equivalência
histórica/desfechos pendentes; retomada do formulário sem emissão não elimina esse bloqueio.
Sem mudança de preço/plano/cota/proposta; apenas gasto real nosledgers.


## Rodada03/11,03h — cliente nativo MA e DF

MA completou pelaAPI privada em conta comum: orçamento/aceite/fila/provider nativoCapSolver/
PDFarquivo/download. Uma tarefaOCR/umaaçãoA4J/download, sem repetição. OrigemR$0 e gasto
individualOCR não informado; padrão produção/web preservado. Controle/data original mantidos.
DF foi integrado ao mesmo contratoAPI em manutenção, FonteNaoIdempotente/resolver/provider/
RPAisolado3020. Uma nova intenção real comprovou conta comum/fila/worker/original/arquivo/
download, identidade/escopo/datas e isolamento404/replay202/conflito422. Datas vêm doPDF,
não doJSON de prévia com sentinela0001. GateDFfalse/URL produção vazia; nenhum fallback.
DF cobre nesta prova negativaPJ não cadastrada, finalidadeJuntoGDF, inclusive DA, ressalva
cobrança futura; não homologa outras finalidades/CPF/imóvel/veículo/positiva/restrição/clientes.
HistóricoDF érecibo sem emissão, equivalência documental integral ainda aberta.
MSseguependente, com captura privada corrigida para investigar futuroteste semmisturaratos.
PEforaAPI/equivalênciapendente, somenteDOMobservado.197PHP/1597asserções e78Node; loteDF
local12/pico1 não mede capacidade real. Gates conjuntos fechados e limpeza adiada preservados.


## MS — checkpoint ligado à API e recuperação no mesmo protocolo03/11

JobAPI forneceUUIDv5 estável e responsável confiável ao provider, que cria checkpoint cifrado
antes de transmitir oPOSTemissor. `CheckpointApi` mantém diretório privado fora dos parâmetros
públicos; o cliente não escolhe caminho/cookies/solicitação. Nenhum endpoint público novo de
recuperação ou relaxamento de gate. Reserva de intenção continua impedindo reexecução do job.

`RecuperarDocumentoApi` é ação interna explícita: confere dono/origemAPI/lote concluído e
um alvo/fonte, deriva o mesmoUUID e restaura apenasGET/local após confirmação de emissão.
Arquiva bytes conferidos e reconcilia o resultado no mesmo protocolo, semnovoPOST/OCR ou
lançamento financeiro. Falha semPDF/identidade divergente mantém erro; download do dono
responde envelope602/data vazia, outra conta404. Replay concluído utiliza arquivo local.

Prova real privada, conta semadmin, protocolo9900000000001: uma tarefa/validação/POST,
Imprimir302→Impressao200, original119843bytes/210059/2026, arquivo/status/download200 e
isolamento404. Checkpoint cifrado persistiu antes doPOST; o redirect novo foi diagnosticado
antes de liberar somente a rotaGETImpressao. Recuperação/replay posteriores não reemitiram.
CNPJ próprio, emissão07/10/2026 e validadecalculada06/12/2026 conferidos; manter data original.
Não é oferta pública, throughput ou prova de todos os desfechos; tentativa antiga9800000000001
indeterminada, custosOCR individuais desconhecidos. WorkerAPI público não reiniciado.
Provas/limites em [MS](../../provedores/sefaz-ms/README.md) e [ledger](../../provedores/sefaz-ms/smokes.md).

Aplicação futura em workerAPI residente exige recarga ociosa no procedimento existente,
antes da decisão conjunta de abertura. Esta rodada validou processo privado com código
atual; não anuncia que todos os workers públicos já carregaram essas classes. Gates/API
permanecem fechados e nenhum download tenta revenda quando o próprio falha.

## 2026-11-10 — dezessete endpoints por UF

Pedido do Felipe: *"cnd cria um endpoint pra cada UF, abre todos e documenta certinho"*. O que
existe hoje, medido antes de escrever uma linha:

| Situação | UFs | Endpoint | Cliente |
|---|---|---|---|
| Caminho nosso com gate LIBERADO | MG, RS | `cnd-estadual-mg`, `cnd-estadual-rs` | **aberto** |
| Caminho nosso com gate FECHADO | AL AM AP BA CE DF GO MA MS MT PB RR SC SE SP (15) | existe | 404 (`somenteAdmin`) |
| Sem caminho nosso no canal API | AC ES PA PR PE PI RJ RN RO TO (10) | **não existe** | — |

> 🧊 **A tabela acima é o estado do MEIO do dia 10/11 e durou poucas horas.** O Felipe então
> autorizou as dez UFs sem caminho, mandou abrir o MT se funcionasse e, à noite, abrir toda API que
> passasse no smoke. O estado final do dia está na seção **"2026-11-10, fim do dia"** no fim deste
> arquivo: 13 UFs em venda (MG RS MT GO BA MS + 7 de revenda), 11 de admin, 3 cards.

🔴 **"Abre todos" não pôde ser 27 endpoints abertos, e a razão não é técnica.** O ramo de API do
`CaminhoDiretoResolver` mapeia 17 UFs; as outras 10 devolvem `CndEstadualApiIndisponivelFonte`
(`602`, sem cobrar), porque este canal **nunca** revende. Das 17, 15 têm o gate comentado em
`advocacia.fontes_publicas_liberadas` por decisão registrada: *"a virada é conjunta, de todas as CND
estaduais de uma vez"* (Felipe, 30/10/2026), e nove delas **nunca emitiram um ato real** — GO e BA
têm só o `GET` público medido, e no portal o `POST` **é** a emissão. Abrir as 15 à mão publicaria
endpoints que recusam de graça: cobertura anunciada que ninguém tem.

**As duas alavancas que ficam com o Felipe**, e nenhuma delas foi acionada por esta frente:

1. **Abrir uma UF já medida.** `MT` é o caso mais barato: ✅ **homologada em 31/10/2026** (CND
   0065617687, negativa, 31,13s), captcha Altcha resolvido pela nossa CPU, **R$0 de origem**. O
   gate está fechado só pela virada conjunta — não falta medição, falta a decisão. Descomentar
   `'cnd_estadual_direta_mt'` em `config/advocacia.php`, `config:cache` + `queue:restart` e
   `route:cache`, e o endpoint sai de admin para cliente.
2. **As 10 UFs sem caminho nosso.** Só existiriam por REVENDA, e aí o preço é a faixa de revenda
   (R$0,66 avulso / R$0,39), não a própria — a `FaixaPrecoApi` já tem a faixa. É decisão comercial:
   hoje a regra escrita é *"API própria nunca executa o provider de revenda herdado"*.

### O que mudou no código

- **`EspecificacaoCndEstadualPorUfBase`** (nova): a família inteira. 17 subclasses declaram só `UF`,
  `ORGAO` e `ESTADO`; o resto é da base. Espelha o desenho que as FONTES já usam
  (`CndEstadualDiretaPortalFonteBase` + subclasses).
- **`EspecificacaoApiBase::alvoFixo()`** (novo): a spec fixa campos do alvo que o payload não muda.
  Lido por `CamposDeAlvo::daRequisicao()` **depois** do payload e **antes** de `escolhidos()` — a
  mesma ordem de `canal`/`user_id`, e pelo mesmo motivo. 🔴 `uf=MG` no corpo de
  `/v1/consultas/cnd-estadual-sp` é ignorado: a UF do endereço vence. Sem isso, o cliente pediria
  SP, pagaria SP e receberia MG, e nada a jusante acusaria.
- **`EspecificacaoApiBase::canonicaDaFonte()`** + **`CatalogoApisProprias::canonicas()`** (novos):
  **sete** lugares iam de chave de fonte para UMA spec com `$mapa[$chave] = $spec` dentro de um laço
  — peça comercial, PDF do catálogo, vitrine pública, portal de chamadas, consumo, webhook e
  acompanhamento de protocolo. Com 17 irmãs na chave `cnd_estadual`, vencia a última: o webhook do
  cliente receberia `api: "cnd-estadual-al"` num pedido de Minas. Agora todos pedem a canônica, que
  é a unificada.
- **Guarda de slug repetido** em `CatalogoApisProprias::todas()`: o mapa é indexado por slug E é o
  roteador de `/v1/consultas/{slug}`, então a segunda spec no mesmo slug apagava a primeira **em
  silêncio**. Com 17 slugs que diferem por duas letras (`-sc` × `-se`), é erro de uma tecla.
- **`integravel()` é piso derivado + decisão escrita.** A base deriva do resolver (gate fechado =>
  `false`), e a UF vendida sobrescreve com `true`. 🔴 A separação importa: o `pronta()` de MG exige
  `temCertificado()`, então pendurar a venda nele tiraria MG da vitrine, do `/openapi.json` e da
  doc no dia em que o A1 vencesse — quando o desfecho certo é a consulta falhar retentável, o que
  o `602` sem cobrança já faz.

### Contrato dos endpoints por UF

Idêntico ao da unificada, menos o parâmetro `uf`:

| | Unificada | Por UF |
|---|---|---|
| Rota | `POST /v1/consultas/cnd-estadual` | `POST /v1/consultas/cnd-estadual-{uf}` |
| `uf` no corpo | **obrigatório** | **não existe** (ignorado se enviado) |
| `cpf_cnpj` | obrigatório | obrigatório |
| `documento_oficial` | opcional, +R$0,10 | opcional, +R$0,10 |
| Resposta | a mesma projeção | a mesma projeção (delegada à unificada) |
| Preço | R$0,33 / R$0,19 | R$0,33 / R$0,19 |

⚠️ **Sete das dezessete UFs são SÓ CNPJ na origem** — AM, AP, CE, DF, PB, RR e SC. A
frase do `cpf_cnpj` em cada página é DERIVADA do `aceitaPessoa()` da fonte, nunca escrita na
subclasse: prometer CPF numa UF que só atende PJ faria o integrador montar o pedido e descobrir pela
recusa. BA, GO, MA, MS, MT, MG e RS aceitam os dois; SP desde 08/12/2026, SE e AL desde 09/12/2026
(SE com login A1 da casa; AL com o hCaptcha resolvido na nossa aba, as duas abertas para CNPJ e CPF).

⚠️ **O filtro do portal de chamadas é por FONTE, não por endpoint.** O lote guarda
`fontes_selecionadas = ['cnd_estadual']` e a UF vive dentro do alvo, então filtrar por
`cnd-estadual-sp` traz também os de MG e os da unificada. Separar exigiria indexar o slug chamado no
lote; não foi feito.

### Testes

`tests/Feature/Api/CndEstadualPorUfTest.php` — 11 casos, na ordem do que custa errar: a UF da rota
vencendo o corpo, nenhuma spec publicando `uf`, a canônica da chave, as duas abertas × as quinze de
admin, a frase do CPF derivada, contrato de resposta idêntico ao da unificada, slug único e preço na
faixa própria. `CatalogoApisPropriasTest` passou de quinze para dezoito slugs abertos.

## 2026-11-10, fim do dia — o estado final: 10 UFs em venda

Três autorizações do Felipe mudaram o desenho depois da primeira entrega do dia: *"permito smoke
pago e as 10 UF sem caminho"*, *"essa mt ai voce pode abrir se funciona"* e *"documentaar tudo"*.

| Situação | UFs | Preço | Cliente |
|---|---|---|---|
| **Caminho nosso, vendido** | MG, RS, **MT**, **GO**, **BA**, **MS** | R$ 0,33 / R$ 0,19 | **aberto** |
| **Revenda autorizada e PROVADA** | AC, PA, PE, RJ, RN, RO | R$ 0,66 / R$ 0,39 | **aberto** (TO saiu para caminho próprio em 14/12/2026, [sefaz-to](../../provedores/sefaz-to/README.md)) |
| Caminho nosso, gate fechado | AL AM AP CE DF MA PB RR SC SE SP (11) | — | 404 (`somenteAdmin`) |
| Autorizada à revenda e REPROVADA na medição | ES, PR, PI | — | card, sem endpoint |

**29 APIs abertas no catálogo** (eram 26 mais cedo no mesmo dia, 15 na véspera). ⚠️ Em 11/11/2026 caiu para **28**: a `protestos-resumo` foi fechada (`integravel() = false`) porque a Sollos desativou as consultas #39/#40 no nosso contrato.

### GO, BA e MS: abertas na noite de 10/11, com o ato antes do gate

Pedido do Felipe: *"vamos tirar esse negócio de lista permitida, o endpoint abre pra todas as apis"*,
e, apresentada a medição, *"smoke primeiro, abrir o que entregar"*. O levantamento mudou o alcance do
pedido em dois pontos que não eram visíveis de fora:

- **Sete das 14 de admin não abrem por config.** `pronta()` delas exige `rpa.sefaz_<uf>.base_url`, que
  está vazio em produção: AL, AM, CE, DF, RR, SC, SE. Descomentar o gate não as torna `integravel()` —
  falta o nó RPA, não a decisão.
- **Duas das que abririam REGREDIAM algo que funciona.** SP tem caminho próprio, mas o login de
  máquina no gov.br está fechado (hCaptcha validado no servidor, medido em 06/11) e hoje SP sai por
  **revenda com a nossa credencial, funcionando**: abrir o gate mandaria SP para um robô que não
  autentica. PE emite *negativa de dívida ativa*, **inválida para licitação**, e só o CNPJ próprio foi
  medido.

Sobraram cinco para o smoke — GO, BA, MS, MA e PR, as únicas que o gate abre sozinho. Três entregaram
PDF e foram abertas; duas falharam e continuam fechadas **por medição, não por decisão**:

| UF | Desfecho do ato real (CNPJ da casa, R$ 0 de origem) |
|---|---|
| **GO** | ✅ negativa `77624428`, autenticação `5.555.563.926.860`, válida até 10/03/2027, PDF 7.566 B |
| **BA** | ✅ negativa `20265672231`, válida até 09/01/2027, PDF 99.528 B, **2,68 s** |
| **MS** | ✅ negativa `210059/2026`, válida até 06/12/2026, PDF 119.843 B — ⚠️ `reemissao_vigente`, emissão 07/10 |
| MA | ❌ `retry` em 10,09 s: "o portal da SEFAZ-MA não respondeu ao formulário da certidão" |
| PR | ❌ `403` em 6,67 s: a SEFA-PR acusa "consultas automatizadas" e reprova o egresso de datacenter **antes** da certidão — e os R$ 0,02 do token de reCAPTCHA foram gastos à toa |

🔴 **MS reemite em vez de emitir.** O PNDFIS devolveu `reemissao_vigente: true` com data de expedição
`07/10/2026`: é a certidão vigente reentregue, não um documento novo. Já tinha sido observado em 03/11.
Quem lê a data no bloco não deve tratá-la como ato falho.

🔴 **O PR confirma que o problema dele é o egresso, não o captcha.** O `403` veio DEPOIS de comprar o
token: repetir do mesmo IP só queima dinheiro. Religar o PR exige saída residencial, não nova medição
do portal.

### MT: aberto, e o conserto que isso exigiu

O gate do MT estava fechado só pela "virada conjunta" de 30/10 — não faltava medição, faltava
decisão. Com a autorização, o smoke no CNPJ da casa devolveu **`retry` em 0,47 s com o requerimento
JÁ ABERTO na origem**: ato feito, documento abandonado, o pior desfecho desta fonte.

🔴 **Causa:** a tela de espera do portal passou a vir com `<meta http-equiv="refresh" content="15">`
**sem `url=`** — refresh sem destino, que em HTML significa *recarregue esta mesma URL*. O
`SefazMtCndProvider::ESPERA` exigia `;\s*url=`, então o `preg_match` falhava e a tela de espera caía
no desfecho desconhecido. Isso fazia a UF parecer não homologada quando o que mudou foi um atributo.

Corrigido: a `url=` virou opcional e, sem ela, o provider repete o **GET** da mesma URL — nunca o
POST, que emitiria uma segunda certidão. O caso sem destino só é seguido quando a página se
identifica como REQUERIMENTO (`ESPERA_SEM_URL`), para que um refresh de página de erro não gaste as
quatro voltas de espera. Depois do conserto: **CND 0065762225, NEGATIVA, autenticação
`2MUA9LT2U2L9B292`, válida até 08/01/2027, 30,65 s, R$ 0,00 de origem.** Ledger:
`docs/provedores/sefaz-mt/smokes.md`.

### As dez autorizadas à revenda: sete entraram, três não

A sondagem paga do mesmo dia (`consulta:smoke-fonte`, alvo próprio) mediu as dez antes de pôr
qualquer uma em venda. **Sete entregaram `200` faturado** (AC PA PE RJ RN RO TO) e **três não**:
ES com `615` (API do provedor pausada), PR com `609`, PI com `609` na chamada de uma etapa. As três
reprovadas não faturaram — `609` e `615` são gratuitos, o que torna barato sondar o que não serve.

🔴 **O PI rendeu um conserto.** O `609` dele é da chamada de UMA etapa, que é exatamente o defeito do
lote 1015 (*"só solicitava e nunca entregava"*); quem entrega é a `CndEstadualPiFonte`, em duas
etapas, com gate próprio aberto desde 19/10. O `CaminhoDiretoResolver` passou a preferi-la neste
canal — **sem isso, autorizar o PI venderia a chamada que não entrega.** O que falta para ele entrar
é um ato real pelas duas etapas, que o `consulta:smoke-fonte` não exercita (ele chama a fonte do
`FonteRegistry`, não a que o resolver escolhe).

### Duas regras da casa cederam, e só até onde foi autorizado

1. *"Fonte revendida não entra no catálogo"* (`CatalogoApisProprias`) — nestas sete UFs o cliente
   poderia ir direto ao provedor e obter o mesmo resultado, e elas entram assim mesmo.
2. *"API própria nunca executa o provider de revenda herdado"* (`CaminhoDiretoResolver`) — agora
   limitada por `api.cnd_estadual_revenda_ufs`.

⚠️ **As duas seguem valendo para as 14 UFs de gate fechado.** A lista é ESCRITA, não derivada de
"não tem caminho próprio", exatamente para que essas 14 não entrem sozinhas: vender revenda onde
estamos construindo caminho nosso é decisão comercial, não efeito colateral de uma lista derivada.

### Preço: uma chave, dois preços, e o atalho que teve de morrer

A `cnd_estadual` estava em `api.faixa_propria_chaves` — um atalho que respondia faixa própria
**antes** de olhar o provider, justificado porque o pior caminho não podia acontecer. Com a revenda
autorizada a premissa caiu, e manter o atalho cobraria **R$ 0,19 do assinante por uma chamada que
custa R$ 0,28 ao provedor**. O atalho saiu (a lista ficou vazia) e no lugar entrou
`api.faixa_por_uf_chaves`: a faixa pergunta ao resolver qual fonte de fato roda naquele alvo e lê o
`provider()` dela. Deixa de ser aproximação pessimista e passa a ser o caminho real.

Para isso o `$alvo` passou a viajar até `FaixaPrecoApi::de()`/`precoDe()` e por
`CatalogoFontesAvulsas::comPisoDaApi()` — orçamento e fatura leem o mesmo caminho, que é a invariante
que o endpoint de orçamento existe para ter. 🔴 **Sem `uf` no alvo vale o pior caminho (R$ 0,66)**: a
vitrine sem UF mostra o preço caro, que é o lado certo do erro.

🔴 **Isso descobriu 15 providers não classificados.** Com o atalho respondendo antes, nunca se
olhava o `provider()` das SEFAZ: só 4 dos 19 estavam em `api.provedores_proprios`. Quem acusou foi o
`LogicException` de `FaixaPrecoApi::de()` — ele existe para isto, e é a razão de ESTOURAR em vez de
assumir uma faixa. Os 15 entraram no mesmo commit.

### O unificado atendia 13 e anunciava 3

`EspecificacaoCndEstadual::jurisdicao()` é derivada do resolver, mas iterava uma lista de candidatas
com só as 17 UFs de caminho próprio. No instante em que dez UFs passaram a sair pela revenda, o
endpoint começou a **atender 13 e anunciar 3** — UF que o resolver aceita ficava fora da página
porque nunca era sequer perguntada. A lista virou as **27**: candidata não é promessa, quem decide é
o `pronta() && aplicavelPara()`. Uma lista curta de candidatas não protege de anunciar demais; faz
anunciar de MENOS, que é perder venda calado.

### Testes

`tests/Feature/Api/CndEstadualPorUfTest.php` — 14 casos. Além dos de contrato, três guardam o que
esta rodada ensinou: preço por UF (própria × revenda), a faixa de revenda cobrindo o custo
declarado, e UF fora da lista de revenda voltando a recusar de graça.

Quatro testes de outras suítes afirmavam *"a `cnd_estadual` nunca revende"* e foram reescritos para
as novas invariantes, não relaxados: `FaixaPrecoApiTest` (preço por UF, e o caro sem UF),
`DocumentoOficialTest` (a taxa de R$ 0,10 soma sobre as DUAS faixas) e dois do `CndEstadualApiTest`,
que usavam `AC` como exemplo de UF recusada — o AC passou a atender, e o exemplo virou `ES`, que
recusa pelo motivo mais informativo da frente: autorizado e reprovado pela medição.

⚠️ **Uma asserção foi corrigida por estar fraca, não por falhar:** `expect($nomes)->not->toContain('uf', "mensagem")`
— o `toContain()` do Pest trata um 2º argumento como OUTRO needle, nunca como mensagem, e numa
negativa isso fazia a asserção passar de graça.

### O que NÃO foi provado

🔴 **A ponta a ponta pela PORTA segue sem prova.** Os endpoints respondem `401` sem token, o
`/openapi.json` publica os 10, e as fontes foram provadas por smoke direto no motor — mas um
`202` → `200` com token de cliente real não aconteceu, porque a **emissão de token foi barrada pelo
classificador de permissões do agente**, duas vezes. É a mesma pendência de 09/11.
