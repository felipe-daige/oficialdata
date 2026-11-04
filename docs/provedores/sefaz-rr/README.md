---
status: em-andamento
atualizado: 2026-11-04
owner: OficialData
tags: [provedor, sefaz-rr, cnd-estadual, descoberta]
---

# SEFAZ-RR — formulário público medido, emissão pendente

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

## Próxima implementação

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
