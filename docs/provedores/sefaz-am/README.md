---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [provedor, sefaz-am, cnd-estadual, descoberta]
---

# Secretaria de Estado da Fazenda do Amazonas — CND estadual em descoberta

[Origens](../origens.md) · [Frente estadual](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- Este README: contrato parcial,sem emissão.
- [Catálogo operacional](catalogo-operacional.md): chave/origem/executor.
- [Ledger](smokes.md): observações,gasto e lacunas.

## Contrato parcial —02/11,22h

Entrada:`https://sistemas.sefaz.am.gov.br/GAE/mnt/dividaAtiva/certidaoNegativa/emitirCertidaoNegativaNaoContPortal.do`. GET público eChromium153 real no nóRPA CJF,perfil descartável/headless,
sem disfarce,credenciais,solver ou emissão;POSTs bloqueados eTLS estrito.

**HTTPS/TLS estrito funcionou**,atualizando a pista antiga deHTTP.
Form POST na própria rota,`nrDocumento`,checkbox `csCompleto` (“CND completa”),hidden
`g-recaptcha-response`,submit `method`/id`botaoEmitir`. O campo chamado `method` encobre
a propriedadeDOM `form.method`; usar atributo conformeGET para ler o método. Depois doJS,
maxlength observado15,contra18 noHTMLbruto; não fixar máscara por hipótese. Iframe
`/GAE/html/recaptcha-script.html` eiframeCAS `online.sefaz.am.gov.br/cas/login` presentes.
**IframeCAS não comprova login obrigatório** na rotaNãoContribuinte. Nenhumalvo,checkbox
ou submit acionado;zero requisições nãoGET no período. Captcha não comprova necessidade
de intervenção obrigatória sem medir ocomportamento nativo.

## Estado e retomada

- [x] Formulário público medido emChromium real;nenhumalvo digitado.
- [ ] Medir tipos/enums,ação nativa,requisição emissora e obtenção do original.
- [ ] Conferir identidade/escopo/validade/equivalência,dedup,falha,recuperação,fila/isolamento.
- [ ] Provider/fonte/API não implementados semcontrato suficiente. Nenhumgate próprio aberto.

Próximo passo é observar a navegaçãoauxiliar necessária e o formulário nativo,sem inferir
inviabilidade porcaptcha/navegador/falha isolada. Antes de submeter,apresentar alvo/operação/
custo/limite dentro da autorização vigente. Log02/11: descobertaR$0;pendências deAC/PR/MS/
SP/PE preservadas,abertura conjunta. Provas noledger.
