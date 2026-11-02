---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [api, cnd-estadual, caddi, manutencao]
---

# CND estadual própria pela API — manutenção

[Índice API](README.md) · [Spec estadual](../../provedores/sefaz-estaduais/caminho-proprio.md)

## Contrato implementado

`EspecificacaoCndEstadual`, slug`cnd-estadual`, mesma chave comercial`cnd_estadual`.
`integravel=false`, somente admin em manutenção; clientes404 e sem token401. Nenhum gate
estadual novo aberto. A spec antiga`cnd-estadual-mg` foi preservada. Abertura continua conjunta.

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
AC/PR e demais sem caminho homologado são recusadas. **PE permanece excluído**: GPF publicado pela revenda ePortal entregaram texto igual
para negativa do próprioCNPJ semIE ativa (controle/instante diferentes). A correspondência
dessa amostra não cobreCPF/IE/narrativa/positiva nem a execução do intermediário. Ambos
cobrem dívida ativa e são inválidos para licitação pública. Não transformar implementação de provider em cobertura comercial.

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

- 2026-11-02 — ContratoAPI estadual em manutenção implantado;1068 recusado sem emissão e
  1069 concluiuPB/worker/arquivo/downloadHTTPS. Gates, preço/cota e ausência de fallback preservados.
- 2026-11-02 — MG/RS próprios e terceiro atravessaramHTTPS/fila comercial/download; reserva
  persistente e tentativa única no canalAPI, datasISO;nenhuma abertura comercial ou prova de escala.
