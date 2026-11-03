---
status: em-andamento
atualizado: 2026-11-03
owner: OficialData
tags: [provedor, sefaz-ro, cnd-estadual, descoberta]
---

# Secretaria de Estado de Finanças de Rondônia — CND estadual em descoberta

[Origens](../origens.md) · [Frente estadual](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- Este README: contrato parcial,sem emissão.
- [Catálogo operacional](catalogo-operacional.md): chave/origem/executor.
- [Ledger](smokes.md): observações,gasto e lacunas.

## Contrato parcial —02/11,22h

Entrada:`https://portalcontribuinte.sefin.ro.gov.br/Publico/certidaoNegativa.jsp`. GET público eChromium153 real no nóRPA CJF,perfil descartável/headless,
sem disfarce,credenciais,solver ou emissão;POSTs bloqueados eTLS estrito.

Form POST para `/Publico/certidaoNegativaResultado.jsp`,sem target.
Select `tipoParametro`:1IE,3CNPJ,2CPF. Campos `pCpf`, `sefin_response`required,submit
`Submit2`,hidden `servico` semvalor lido. A tela ofereceEmissão/Autenticação e texto de
imagem. ScriptreCAPTCHA também carregado; não presumir que `sefin_response` seja token
reCAPTCHA,nem herdar contratoAP/PB. Trêsrequisições auxiliares nãoGET bloqueadas,nenhuma
emissão. Não houve escolha de tipo,preenchimento ou clique.

## Estado e retomada

- [x] Formulário público medido emChromium real;nenhumalvo digitado.
- [ ] Medir tipos/enums,ação nativa,requisição emissora e obtenção do original.
- [ ] Conferir identidade/escopo/validade/equivalência,dedup,falha,recuperação,fila/isolamento.
- [ ] Provider/fonte/API não implementados semcontrato suficiente. Nenhumgate próprio aberto.

Próximo passo é observar a navegaçãoauxiliar necessária e o formulário nativo,sem inferir
inviabilidade porcaptcha/navegador/falha isolada. Antes de submeter,apresentar alvo/operação/
custo/limite dentro da autorização vigente. Log02/11: descobertaR$0;pendências deAC/PR/MS/
SP/PE preservadas,abertura conjunta. Provas noledger.


## Próxima implementação —03/11

- [x] SeleçãoCNPJ3/habilitação de documento, actionrelativa e validaçãoJS medidas emChrome
  real. Captcha éPNG embutido/texto required; scriptreCAPTCHA não define o campo.
- [ ] Medir ato/resultado/PDF, hiddenservico e escopo/equivalência antes de provider/API.

EscolhidaRO pelo acesso público funcional, sem depender das sessõesgov.br. A descoberta
não usousolver nem submeteu alvo. Log03/11 —2,592s/zeroatos/R$0; [ledger](smokes.md).
PendênciasAM e das demaisUFs preservadas na matriz estadual.
