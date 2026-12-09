---
status: em-andamento
atualizado: 2026-11-05
owner: OficialData
tags: [provedor, sefaz-rr, cnd-estadual, descoberta]
---

# SEFAZ-RR — aberta em 09/12/2026: emissão autônoma com OCR pago e teto mensal

Estado vigente: [prova integral de 04/11,21h48](#job-corrigido-integral--04112026-21h48-brt).
Protocolo19 emitiu e entregou PDF original pela API sem intervenção manual, com uma tarefa2Captcha.
Terceiro, confiabilidade sustentada, capacidade e disponibilidade comercial continuam pendentes.

**Conferência05/11:** prova integral00131E preservada, nenhuma tarefa/emissão nova. Piloto
administrativo recebeu critério explícito `prontaParaPilotoAdministrativo()`: URL/token,
flagpiloto e OCRlocal provisionado; não reutiliza limite2Captcha consumido nem gate público.
Configuração efetiva não satisfaz esses requisitos: **RR não foi habilitada no piloto**.
No card em desenvolvimento aparece emhomologação; adaptação ao card/resolver foi testada na
workingtree, cuja base administrativa ainda contém alterações fora doHEAD. Não tomar essa
validação local por publicação completa dessa base. TestesPHP38/235asserções, inclusive conta
comum isolada/duplicidade/download privado e recusa de configuração, sem chamada real nova.
Revisão visualdesktop/celular nos temasclaro/escuro concluída; não muda oferta pública.
Log05/11 — prova consolidada e guardas de provisionamento preparadas; limite pago1/1 preservado.

[Origens](../origens.md) · [Matriz27UFs](../sefaz-estaduais/portais-uf.md)

## Documentos neste diretório

- Este README: contrato parcial e bloqueio concreto.
- [Catálogo operacional](catalogo-operacional.md): chave/origem/executor.
- [Smokes](smokes.md): evidências e custos medidos.

## Contrato medido04/11/2026,01h59 BRT

Chromium real descartável no CJF alcançou
`https://portalweb.sefaz.rr.gov.br/cnd/servlet/wp_siate_emitircndcentralservicopublica`,200,
título “Realiza Emissão da CND do Contribuinte Central Serviço Pública”, sem login nesta tela.
Formulário POST na mesma rota, GeneXus. Radio `vDMNTIPODOCUMENTOCONTRIBUINTE`: IE1/CPF2/CNPJ3;
`vCONTRIBUINTEDOCUMENTO`, `vRAZAOSOCIAL`, captcha visual140×39/campo`cfield`, `GXState`.
Não confundir IE inicial com requisito de inscrição para PJ: CNPJ existe no seletor, seu
comportamento no servidor ainda não foi medido.

Script público mapeia `VDMNTIPODOCUMENTOCONTRIBUINTE.ISVALID`,
`VCONTRIBUINTEDOCUMENTO.ISVALID`, `'CONFIRMAR'` e `JSMSGBOX.ONCLICKOK`. BotãoBTNCONFIRMAR
aciona `gx.evt.execEvt` nativo. Eventos AJAX de preparação, eventual confirmação e emissão
precisam ser separados por captura antes de qualquer POST. Não presumir o contrato AC/TO.
Captcha/CaptchaRender.js carregou e a imagem nativa apareceu; nenhuma classificação, leitura
de resposta interna, solver, preenchimento de alvo, validação ou emissão nesta medição.

## Histórico da descoberta01h59 — plano então pendente

Preparar guarda porUUID/dono/ato, captura e recuperação antes de medir seleçãoCNPJ e validação
nativas; distinguir eventos de preparação do Confirmar/diálogo. Só um resultado válido permitirá
parser/provider/API/arquivo/download. Nenhum executor próprio foi implementado com base apenas
noGET. Equivalência ao slug atual e documento/identidade/escopo/datas continuam pendentes.
Sem veto inferido de captcha; sem custo externo, perfil humano ou login. Gate novo fechado,
abertura conjunta, sem fallback pago. Não houve consulta paga de descoberta.

- [x] Origem correta e formulário/scripts públicos medidos em Chromium real.
- [ ] Eventos de preparação/emissão, checkpoint e recuperação medidos.
- [ ] Documento/provider/API/isolamento/monitoramento/capacidade e equivalência.

Log04/11 — descobertaRR avançou enquanto AL/autonomiaSP dependem de evidência específica;
provas SC novas mantidas separadas, nenhuma emissãoRR ou mudança comercial.


## Emissão controlada e API por recuperação — 04/11/2026,18h22–19h56 BRT

**Original0170E6**, CNPJ63.112.970/0001-07 e F. D. D. SERVICOS LTDA, emissão04/11/2026,
validade02/02/2027. PDF original **7033bytes**, SHA256
`0d7d92c7a1cae1d6fed4c12b20ef982298eb1b44cc27348a0695260f044017c9`; texto e visual conferidos.
Título: Certidão Negativa de Obrigações e Débitos Tributários. Escopo literal: tributos e
obrigações administrados pela SEFAZ-RR; não abrange débitos ainda não processados. O original
atribui ao solicitante nome/CNPJ e exige conferência da titularidade: identidade impressa
correspondente ao alvo autorizado não é validação cadastral independente nem cobertura PGE presumida.

### Contrato nativo medido

GeneXus envia formulário URLencoded, com `GXState._EventName`, não JSON `events/parms`.
CNPJ3. Eventos medidos: `EVDMNTIPODOCUMENTOCONTRIBUINTE.ISVALID.` (seleção e foco),
`EVCONTRIBUINTEDOCUMENTO.ISVALID.`, depois **`ERFR.`**, somente após a resposta pareada
`gxCommands:[{refresh:"POST"}]`. O foco pode usar `?<nonce-hex32>,gx-no-cache=<timestamp13>`;
query opaca, cookies/GXState e respostas ficam cifrados, sem publicação dos valores.
`E'CONFIRMAR'.` apenas abre “Emitir Certidão?”. O ato emissor é **`EJSMSGBOX.ONCLICKOK.`**.
A resposta200 retorna redirect relativo para `aprc_util_geradownload?<opaco>`; GET nativo200
entregou o PDF da mesma tentativa. Os bytes estavam em `021-RETORNO.enc` e foram extraídos
localmente: nenhuma segunda emissão ou novo GET na recuperação do original.

O pedido `a2290d59-9b0c-43fb-ab18-5002a66074b7` teve seisPOSTs: doisISVALID de tipo,
umISVALID de documento, uma atualização, uma confirmação e **uma emissão final**; um GET de
PDF. Captcha “shirt” lido visualmente na imagem; OCR local não leu. Sem solver pago/proxy/login.
Isso **não comprova emissão autônoma**. Nome ficou vazio após validarCNPJ e foi preenchido com
F. D. D. SERVICOS LTDA, conforme cadastro conhecido do alvo autorizado.

Sondas anteriores preservadas: medição1800 transmitiu umPOST de tipo e parou ao reter novo
evento;1810/1820 bloquearam o nonce antes do envio;1830 transmitiu trêspreparações e bloqueou
ERFR;1840 fez cincopreparações/confirmação e parou no diálogo, sem evento emissor. A retomada
experimental só deHTML foi recusada por divergência do estado reconstruído, zeroPOSTs; não
entrou no executor. O fluxo1850 manteve a aba até o diálogo final. **Não reexecutar as sondas**.
Uma reserva imutável por evento é escrita antes da transmissão; guarda limita atos, identidade,
query e evento. Nenhum pedido indeterminado é reenviado. Recuperação suportada aqui é do PDF
já capturado; restauro de estado de captcha/formulário e crash real antes do GET não homologados.

### Implementação e prova da API

Fotografia das19h56; o estado vigente do atendente e a emissão integrada estão na seção posterior.

`SefazRrCertidaoProvider`, `SefazRr/CertidaoRrDocumento`, fonte/resolver/RpaClient/config,
rotasRR e reconciliação interna implementados. O atendente padrãoRR é **somente leitura de
original vinculado aUUID/dono/alvo**, sem Chrome, solver ou emissor; arquivo ausente falha em
manutenção, sem fallback. Parser restrito à família negativa medida, identidade/datas/escopo
conferidos, SHA obrigatório, arquivamento no disco privado. URLglobal e gateRR vazios/fechados.

**Protocolo9**, conta comum9190000000001, banco temporário exclusivo
`oficialdata_test_sefaz_20261104_scjob`: orçamento200 → aceite202/fila1 → worker → RPA3030
apenas leitura → provider → arquivo privado → download200,7033bytes/mesmoSHA. Replay manteve
protocolo e ledger; alvo conflitante422; outra conta404 em status/PDF; fila0 e uma chamadaRPA.
Tokens temporários revogados. Atendente temporário fechou após responder. **O original já
existia antes do job**: esta prova é de recuperação/entrega pela API, não de nova emissão nele.
Auditoria em novo processo19h56: rede proibida, mesmoPDF/hash, emissao_nova=false, outro dono
recusado. Reconciliação após falha de API foi testada localmente com transporte simulado.

O primeiro preparoAPI falhou na constanteJSON do script, antes de aceitar/enfileirar; contas
918 e registros de teste preservados e seus dois tokens revogados. Nova preparação corrigida
usou919. Conexão do banco foi comprovada com SELECT read-only, distinta de produção, antes
de executar o piloto. Limpeza dos bancos temporários permanece pendente, sem bloquear a migração.

### Equivalência e limites

Sem chamada paga de descoberta: um evento200 histórico do slug`sefaz/rr/certidao-debitos`
levou ao PDF local7014bytes, SHA`e659d0f77e1696eebacd56ef0dcf3e41b26d4118bdd658a3e26bf4b205697439`.
Mesmo título negativo, escopo e ressalva de débitos não processados. A siglaUF era nula no
bloco antigo; a vinculação pelo evento/slug permitiu achar o original. Equivalência comprovada
somente nessa família negativa; não ampliar para outros desfechos, PGE ou regularidade geral.

Gasto externoRR desta rodada **R$0**. Há assistência visual e tempo de operação; sem mensuração
de custo de infraestrutura/tempo por entrega. Só um pedido emitiu; filaAPI/replay/isolamento
conferidos, **sem lote representativo, vazão ou concorrência de emissão homologados**. Monitor
periódicoRR e emissão autônoma nativa no job ainda pendentes. No card próprioRR segue indisponível,
SC/AL/SP em homologação; gate público/API fechados e abertura conjunta preservados.

- [x] Eventos de preparação, confirmação/emissão e GET original medidos com reservas/captura.
- [x] Original próprio e família histórica negativa comparados.
- [x] Provider/API por recuperação/arquivo/download privado/isolamento/replay.
- [ ] Captcha automático e emissão nativa no mesmo job, terceiro/outrosdesfechos, monitor e capacidade.

Log04/11 — original0170E6 e entrega porAPI de conta comum comprovados, recuperação local sem
rede; autonomia da emissão e capacidade mantidas pendentes, sem fallback pago ou alteração comercial.

Verificação final20h14:93Node/91PHP/1792asserções e gates/perfis preservados; anexo`/var/www/html/assets-privados/sefaz-rr-sc-al-sp-20261104-1750-anexo-grid`, manifesto`421f5fe4e660da666babca73f1892cb0d7d0f419cf7bb83245602cb2c130ea0c`. EtapaSC separada, nenhuma emissão adicionalRR/AL/SP.

## Job nativo e recuperação real — 04/11/2026,20h47–21h20 BRT

**Protocolo17, conta integradora comum9270000000001**, banco exclusivo
`oficialdata_test_sefaz_20261104_scjob`: orçamento200 → aceite202/fila1 → worker → RPA3030 →
Chromium descartável/GeneXus → OCR local automático **spade** → Confirmar/diálogo → **umPOST
EJSMSGBOX.ONCLICKOK.** → resposta200 com destino nativo. O checkpoint cifrado, incluindo os
cookies da mesma sessão, e a reserva imutável foram gravados antes do ato. Não é reuso do0170E6.

O cliqueCDP aguardou oXHR síncrono retido e terminou em `Input.dispatchMouseEvent timed out`,
apesar de `EMISSAO_RETORNO` já estar durável. O job terminou sem documento/code615. **Não houve
reenvio**: outro atendente, sem emissor/Chrome/OCR, recuperou o retorno e fez somente oGET pareado
na origem, antes inexistente/não reservado. Provider conferiu PDF → arquivo privado → API200/
download200. A reconciliação interna foi invocada explicitamente; não apresentar este caminho
como um único job concluído sem recuperação.

**Novo original015134**, CNPJ63.112.970/0001-07, F. D. D. SERVICOS LTDA, emissão04/11/2026 e
validade02/02/2027, **7033bytes**, SHA256
`7c469d42843ae1a90b2a960713a29a5c902c017d4665b17baced46235a760005`.
Texto e visual conferidos. Mesma família/escopo/ressalvas do0170E6 e do histórico do slug atual:
obrigações/tributos administrados pela SEFAZ-RR, sem débitos ainda não processados; nome/CNPJ
informados pelo solicitante, sem validação cadastral independente ou ampliação paraPGE.

Replay da aceitação manteve protocolo e ledger; conflito de alvo422; outra conta404 em status e
PDF; fila0. Recuperação e replay local não alteraram o ledger, uma chamadaRPA só de recuperação,
tokens temporários revogados. Em novo processo, funções de rede/Chrome/OCR recusando chamadas,
mesmoPDF/hash e `emissao_nova=false`; outro dono recusado. **GET real da origem** na recuperação
é distinto deste **replay local** posterior. O protocolo9/0170E6 continua sendo recuperação de
original que existia antes do job; não reclassificar aquela prova como emissão integrada.

### Correções e limites medidos nesta rodada

`certidao.mjs` agora atende o fluxo nativo, mantendo o legado somente leitura. Reserva por
UUID/dono/alvo, AES256-GCM, fsync antes doPOST, exclusão mútua por pedido e navegador; recuperação
apenas de retorno/download, nunca reemissão. UmGET já reservado sem retorno durável permanece
indeterminado. URL de download validada estritamente, mesma origem/rota, sem seguir redirects.
Identidade, datas e escopo são conferidos pelo provider antes de arquivar/entregar.

A conclusão passa a aguardar o retorno durável do guarda, sem bloquear no comandoCDP do clique.
Teste local com clique que nunca retorna comprova conclusão/umPOST/umGET. A prova real seguinte,
protocolo18, parou noOCR antes de confirmar/emitir; portanto a correção da conclusão direta
**ainda não foi validada em nova emissão real**. Não repetir configurações só para testar sorte.

Nove jobs reais, protocolos10–18, foram preservados separadamente:

| Protocolo | Comportamento medido | POST emissor final |
|---|---|---|
| 10 | Timeout de networkIdle após duas seleções de tipo; DOM depois medido por sonda e espera corrigida | 0 |
| 11 | wood: sem consenso; limiar100 comparado offline antes da próxima prova | 0 |
| 12 | waste: ruído; componentes conexos corrigiram a leitura na mesma imagem offline | 0 |
| 13 | stiff: fonte inclinada; reconhecimento local com três inclinações comparado offline | 0 |
| 14 | same lido ssn; duas leituras com sinais externos criavam falso consenso; Confirmar não passou no diálogo | 0 |
| 15 | sheep lido sheeo com alta confiança; Confirmar não passou no diálogo | 0 |
| 16 | ERR_NAME_NOT_RESOLVED antes do formulário; DNS+GET posteriores200, semPOST | 0 |
| 17 | spade automático, retorno emissor200; cliqueCDP travou; original015134 recuperado na mesma intenção | **1** |
| 18 | please sem consenso; parada antes de Confirmar | 0 |

Foram34POSTs nesses nove jobs, dos quais **um emissor final**, e umGET do original na
recuperação. Sondas separadas2055/2056 fizeram **seisPOSTs de preparação no total**
(dois na primeira, quatro na segunda), zero confirmação/emissão. Não confundir preparação de
formulário, confirmação de captcha e ato emissor. Todas as falhas/tokens/resultados de teste
ficam preservados; limpeza dos bancos continua pendente, sem bloquear.

OCR local: Tesseract6.0.1/sharp0.34.5, treinoeng comSHA conferido; filtro de componentes e
TrOCR local opcional, modeloXenova/trocr-small-printed/revisão
`56c1626ea0b4aab378f3228235be2e824d4256bd`, arquivos comSHA conferidos, rede remota desativada.
SomentePNG renderizado140×39; não lê resposta interna do widget. Modelo auxiliar atingiu cerca
de430MiB deRSS no teste local; não é medição de capacidade ou custo de infraestrutura por documento.

A hipótese de corte dos descendentes **não se confirmou**: usar a imagem integral continuou
lendo sheeo. Duas reamostragens sem interpolação produziram sheep; a divergência agora invalida
o consenso em vez de escolher a leitura mais conveniente. Pontuação externa não é removida para
criar consenso. Nos sete exemplos arquivados usados no replay final, cinco tiveram leitura e
dois pararam sem consenso; amostra de desenvolvimento, sem inferir taxa de acerto em produção.
O caso18 confirma uma parada conservadora real. OCR ainda é o bloqueio operacional concreto.

### Implantação e critérios que continuam abertos

Atendente padrãoRR usa o novo módulo, mas emissão exige autorização nominal porUUID/dono/alvo,
`max_emissoes=1`, nome conhecido e OCR configurado. Sem isso, não abreChrome. Recursos OCR foram
preparados em diretório privado isolado noCJF; nenhum serviço humano ou ChromeSP/PE reiniciado.
Gates/URL globalRR e API pública continuam fechados. Saúde do processo diz emissão em validação,
sem transformar processo ativo em entrega funcional. CardRR permanece indisponível.

Um classificador **ImageToTextTask/2Captcha**, até uma tarefa, foi preparado e testado localmente
como experimento alternativo explícito, sem fallback doOCR local. Exige autorização paga nominal
RR, reserva cifrada antes da compra, só imagem, nenhum CNPJ/cookie/token; custo emUSD preservado
ou desconhecido se ausente. Não está habilitado no atendente padrão nem foi usado nesta rodada.
Pergunta específica enviada para uma prova do job corrigido; os limites pagos anteriores de
MS/MA/AL/SC não foram reaproveitados emRR. **Gasto externo desta rodadaRR: R$0/US$0.**

- [x] Emissão nativa automática dentro de um jobAPI, sem leitura humana do captcha.
- [x] Recuperação real doGET pendente → provider → arquivo privado → API/download/isolamento/replay.
- [x] Limites dePOST/GET, checkpoint anterior ao ato, travas e cenários de falha testados localmente.
- [ ] Job corrigido concluído diretamente em prova real, OCR confiável e recuperação operacional automática.
- [ ] Terceiro, outros desfechos, lote/concorrência/volume, monitor funcional contínuo e disponibilidade comercial.

Log04/11,21h20 — RR015134 emitida pelo job, entregue por reconciliação sem reemissão; bloqueioCDP
corrigido/testado localmente e limitações doOCR medidas, sem promover autonomia/capacidade/oferta.

Evidências seladas em `assets-privados/sefaz-rr-job-20261104-2117`:538artefatos,
manifestoSHA256`8405126ede45da75564aa2a9c15ed8b06f9e75b9b9d4214d9f751c13cc714adf`;
103testesNode e cincoPHP/43asserções, Pint aprovado. Os envelopes v1 dependem do caminho original
registrado e da chave/tokenRPA; manter esse estado e planejar migração/rotação antes de alterá-los.

## Job corrigido integral — 04/11/2026,21h48 BRT

Autorização nominal do usuário: **uma tarefa2Captcha**, alvo próprio já autorizado, custo real
registrado; sem nova compra após falha, reemissão de intenção confirmada/indeterminada, recarga,
proxy ou outro solver. Limites gerais de emissão anteriores continuam válidos; não foi pedida
nova autorização ampla. Intenção17 confirmada/arquivada permanece somente recuperação.

Antes da execução: correçãoCDP do commite00bb806 conferida no código carregado;13testes dojob e
3doOCR pago aprovados. Checkpoint/fsync anterior aoPOST e recuperação exclusiva já preparados.
A nova intenção **70671080-15af-5201-946a-87e48917a428**, protocolo19/conta comum9290000000001,
foi conferida ausente noRPA antes de qualquer compra/ato. Banco exclusivo
`oficialdata_test_sefaz_20261104_scjob`, distinto de produção porSELECT read-only.

**Fluxo integral comprovado, sem intervenção manual:** orçamento200 → aceite202/fila1 →
worker → RPA3030 → Chromium real → umaImageToTextTask → Confirmar → umPOST emissor final →
retorno200 → umGET original → provider → arquivo privado → status/downloadAPI200.
O retornoRPA tem `emissao_nova=true`, `recuperacao=null`; não houve reconciliação externa durante
o job. Atendente concluiu em **10039ms**, OCR3561ms: apenas esta amostra, sem inferir vazão/TTL.
SeisPOSTsGeneXus: quatro preparatórios, uma confirmação, um emissor; umGET do documento.

**Novo original00131E**, CNPJ63.112.970/0001-07 e F. D. D. SERVICOS LTDA, emissão04/11/2026,
validade02/02/2027,7033bytes, SHA256
`89bdab25034e9b570f30b6b6aae700fea0a3fb2eeaf738a217a754e70d2b8ecd`.
Texto/visual conferidos; mesma família negativa e escopo dos originais anteriores/histórico:
tributos/obrigações administrados pela SEFAZ-RR, sem débitos ainda não processados; dados
informados pelo solicitante, sem validação cadastral independente ou coberturaPGE presumida.

Replay da aceitação manteve protocolo/ledger; conflito de alvo422; outra conta404 em status e
PDF; fila0, uma chamadaRPA emissora, tokens temporários revogados. Outro processo recuperou
arquivo/hash/custo e recusou outro dono, com rede/OCR/navegador proibidos e zero chamadas;
isso é **replay local posterior**, sem novo gasto ou emissão. A recuperação real17/015134 e o
reuso9/0170E6 mantêm suas classificações anteriores, sem reescrever a história.

**Custo real retornado por getTaskResult: US$0,0055**, tarefa84328936448, uma reserva/uma criação.
Somente a imagem foi enviada; nenhum CNPJ, cookie ou token da SEFAZ. Não converter paraR$ sem
cotação nem tratar custo gratuito do órgão como custo operacional total zero. CustoUSD fica no
checkpoint/resultado e neste ledger técnico; infraestrutura/suporte não medidos nesta prova.
**Limite pagoRR1/1 consumido**, sem compra automática adicional nem habilitação permanente.

A revisão automática recusou o preparo que incluía arquivo transitório plaintext da chave,
antes de qualquer execução/gasto. A alternativa aprovada transportou a chave apenas por
pipe/stdin à memória doNode, sem arquivo, variável de ambiente, argumento ou impressão com o
valor. Nenhum segredo de solver foi arquivado; credenciaisAPI temporárias excluídas da evidência.

- [x] Nova emissão própria e conclusão direta do job corrigido, sem intervenção manual.
- [x] PDF original/identidade/escopo/datas → arquivo privado/downloadAPI, isolamento e replay.
- [x] Checkpoint antes do ato; recuperação preparada e replay sem rede comprovado.
- [ ] Terceiro/outros desfechos, taxaOCR, lote/concorrência/sustentação e monitor funcionalRR.
- [ ] Disponibilidade comercial/abertura conjunta: gates/URL globalRR/API pública seguem fechados.

CardRR continua indisponível: uma emissão automática nominal não habilita oferta sustentada.
Recursos de OCR e autorização de uma intenção não foram convertidos em configuração geral.
PerfisSP/PE preservados; monitorCE sem emissão continuou ativo. Próxima frente independenteSE.
Log04/11,21h48 — RR00131E concluiu um único job/API; custoUS$0,0055, sem nova compra/reemissão.

Evidências desta prova e da descobertaSE: `assets-privados/sefaz-rr-pago-se-20261104-1`,
138artefatos, manifestoSHA256`005045185544cb5a73c70738c2a963f3ec74b0e2c74fedaa5c1287f8d8455c79`.
Pacotes anteriores intactos; capturas cifradas, arquivoAPI e custo efetivo preservados, sem
credenciais temporárias/valores de chaves em claro. Próxima frente: [SE](../sefaz-se/README.md).

## 09/12/2026 — autonomia e abertura

Teste real no CNPJ da casa com o OCR pago (`ocr-pago.mjs`, ImageToText do 2Captcha) ligado num script:
negativa nova em 15 s, US$ 0,0055. Modo autônomo em seguida: o portal preencheu a razão social sozinho;
1ª leitura "tai1" para a imagem "tail" (regra só aceita letras), corrigida pedindo `numeric: 2` e trocando
1→l e 0→o; depois 2 emissões novas em 15 s cada.

- `certidao.mjs`: modo autônomo (`RPA_SEFAZ_RR_AUTONOMO=1`): autorização por pedido (1 emissão, 1 OCR pago)
  com teto mensal `RPA_SEFAZ_RR_TETO_USD_MES` (padrão US$ 3) no livro `/estado/sefaz-rr-api/autonomo-livro.jsonl`
  (reserva US$ 0,01); OCR pago de uso único criado por pedido.
- Trava do piloto removida (`medicao`, `entrega`, `navegacao`, provider, fonte): qualquer CNPJ válido.
  A razão social do alvo vai no pedido (`nome`) e só é digitada se o portal não preencher.
- Unit nova `infra/oficialdata-sefaz-rr.service.in` (porta 3025 no nó CJF), chave em `/etc/oficialdata-sefaz-rr.env`.
