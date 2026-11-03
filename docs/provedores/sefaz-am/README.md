---
status: em-andamento
atualizado: 2026-11-03
owner: OficialData
tags: [provedor, sefaz-am, cnd-estadual, descoberta]
---

# Secretaria de Estado da Fazenda do Amazonas — negativa HTML medida, API pendente

[Origens](../origens.md) · [Frente estadual](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- Este README: contrato do formulário e da negativa HTML própria, com limites de integração.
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

- [x] Descoberta do formulário público emChromium real, sem alvo naquela etapa.
- [x] Scripts de máscara/submit/captcha e valor CND completa medidos por GET em03/11,16h21.
- [x] Uma ação nativa controlada em03/11,19h44 entregou negativa HTML oficial/identidade/datas.
- [ ] Demais tipos/enums, CND completa, desfechos e contrato de atendimento a terceiros.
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

Naquela medição, contrato de retorno/PDF/escopo/equivalência ainda era insuficiente; não nasceu provider/API.
Log03/11 — lacuna máscara/callback reduzida por scripts públicos, R$0/zeroatos. Próximo:
medição nativa limitada com guarda instalada antes do desafio, sem presumir cobertura pela
caixa “CND completa”; só integrar após original conferível. Evidência no[ledger](smokes.md).

## Original medido —03/11,19h44 BRT

Um desafio nativo e um POST autorizado para a OficialData, sem marcar CND completa,
entregaram a negativa **59141963**: CNPJ63.112.970/0001-07/F.D.D.SERVICOS LTDA,
emissão03/11/2026,18:44:32 na origem, validade03/12/2026. Não houve login, desafio humano,
solver pago ou segundo POST. Esse resultado isolado não homologa automação contínua.

Resposta200 **HTML oficial ISO-8859-1**,3959bytes, SHA256
`2ee565808d90d44df2d40d25e62011adfa40f284c8cd0fc169db7b73ea8896cc`.
Escopo escrito: sistemasSEFAZ e dívida ativa estadual/PGE, débitos fiscais em atraso;
certidão conjunta. A ação do formulário de visualização é
`/GAE/mnt/dividaAtiva/certidaoNegativa/visualizarCertidaoNegativaNaoContPortal.do`;
nenhum POST nessa ação foi feito. Não foi identificado PDF original/download separado.

HTML e brasão originais preservados; impressão Chromium local, sem rede/emissão,
gerou PDF derivado96945bytes/uma página, identidade/datas/escopo conferidos por texto e
visualmente. Não chamar a impressão de PDF original. Decodificar HTML conforme charset:
UTF-8 aplicado aos bytes latinos produz acentos incorretos sem indicar corrupção da origem.

`src/sefaz-am/{medicao,documento}.mjs` agora reconhece esse retorno HTML, valida identidade/
datas/escopo e encerra a captura; guarda reserva antes do desafio/POST, bloqueia duplicidade,
persiste recusas fora do contrato e impede callback tardio após falha. Dez casos locais AM
aprovados. Código de medição não é provider/API implantado nem prova de fila/capacidade.

- [x] Original HTML, impressão derivada e identidade/datas/escopo próprios conferidos.
- [ ] Provider/integraçãoAPI, checkpoint/recuperação, isolamento/fila/duplicidade entre pedidos.
- [ ] Equivalência com fonte atual e outros alvos/desfechos/opçãoCNDcompleta.

Log03/11,19h52 — ato próprio entregou HTML, custo externo realR$0; intervenção humana não
necessária nessa tentativa. Priorizar integração privada e comparação histórica, reutilizando
o original para evitar outra emissão sem dúvida nova. Gates fechados/abertura conjunta.
