---
status: em-andamento
atualizado: 2026-11-03
owner: OficialData
tags: [provedor, sefaz-ce, cnd-estadual, descoberta]
---

# SEFAZ-CE — contrato do formulário medido, emissão pendente

[Origens](../origens.md) · [Frente estadual](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- Este README: contrato público e próxima medição controlada.
- [Catálogo operacional](catalogo-operacional.md): chave e executores.
- [Smokes](smokes.md): alcance, formulário/scripts, gastos e limites comprovados.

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
RespostaHTML substitui`#card-tables`. Contrato de resposta/desfecho real ainda não medido.

Botão dePDF`postButton` chama`enviarGet()`: lê atributos`data-tipo-devedor`,
`data-codigo-devedor`, `data-num-certificado`, `data-devedor`, `data-data-retorno`,
`data-hora`, `data-razao-social`, `data-data-retorno-validade` e abreGET
`/certidaonegativa/consultarPdf` com esses camposURLencoded. Esses parâmetros não substituem
conferência da identidade noPDF; não presumir que o servidor valida os dados fornecidos.
Não executarGET dePDF com campos vazios nem montar pedido de outro alvo por hipótese.

**Próximo ato:** uma intenção autorizada, guarda/reserva antes do clique/Pesquisar e do
desafio, no máximo umPOST emissor e um download pareado; capturarHTML/headers/cookies
privadamente e PDFantes do viewer. Interromper em recusa/resultado indeterminado. A página
escreve token no console: não coletar console bruto nem publicar query/cookies. Semsolver
pago ou fallback. Causa de eventual falha só com evidência; captcha não prova inviabilidade.

- [x] Formulário e scripts nativos medidos sem ato.
- [ ] Ato limitado, documento original/identidade/datas/escopo/equivalência.
- [ ] Provider/API/checkpoint/arquivo/fila/isolamento/duplicidade/recuperação/monitoramento.

Log03/11 — próximaUF escolhida pelo acesso/contrato disponíveis após AM/MS; descobertaR$0,
zeroatos. SP/PE/RO e demais pendências mantidos. Gates novos fechados/abertura conjunta.
