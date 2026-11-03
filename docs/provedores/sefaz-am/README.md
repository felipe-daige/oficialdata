---
status: em-andamento
atualizado: 2026-11-03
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
- [x] Scripts de máscara/submit/captcha e valor CND completa medidos por GET em03/11,16h21.
- [ ] Medir tipos/enums,ação nativa,requisição emissora e obtenção do original.
- [ ] Conferir identidade/escopo/validade/equivalência,dedup,falha,recuperação,fila/isolamento.
- [ ] Provider/fonte/API não implementados semcontrato suficiente. Nenhumgate próprio aberto.

Próximo passo é observar a navegaçãoauxiliar necessária e o formulário nativo,sem inferir
inviabilidade porcaptcha/navegador/falha isolada. Antes de submeter,apresentar alvo/operação/
custo/limite dentro da autorização vigente. Log02/11: descobertaR$0;pendências deAC/PR/MS/
SP/PE preservadas,abertura conjunta. Provas noledger.

## Contrato complementar —03/11,16h21

Chrome descartável/TLS estrito, nenhum alvo/clique/POST permitido/solver/login. A máscara
nativa troca CPF/CNPJ pela quantidade de dígitos; `maxlength=15` é efeito inicial do plugin,
não limite contratual do CNPJ. Submit oculto `method=emitir` executa `removerMascara()` e
desmascara `nrDocumento`. CheckboxCNDcompleta marcado envia `csCompleto=S`; não foi acionado.
Iframe público oferece botão reCAPTCHA com callback `onSubmit`: envia token por `postMessage`
ao pai, que preenche `g-recaptcha-response` e **clica o submit oculto automaticamente**.
Portanto obter/resolver o desafio pode iniciar emissão; montar guarda/reserva/captura antes
de interagir com o botão/callback. Não usar token para preparar sessão nem repetir callback.
O iframeCAS de loading continua sem provar login obrigatório no emissorNãoContribuinte.

Contrato de retorno/PDF/escopo/equivalência continua insuficiente; não nasceu provider/API.
Log03/11 — lacuna máscara/callback reduzida por scripts públicos, R$0/zeroatos. Próximo:
medição nativa limitada com guarda instalada antes do desafio, sem presumir cobertura pela
caixa “CND completa”; só integrar após original conferível. Evidência no[ledger](smokes.md).
