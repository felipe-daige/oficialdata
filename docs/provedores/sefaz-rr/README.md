---
status: em-andamento
atualizado: 2026-11-04
owner: OficialData
tags: [provedor, sefaz-rr, cnd-estadual, descoberta]
---

# SEFAZ-RR — original emitido; API por recuperação, autonomia pendente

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
