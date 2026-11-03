---
status: em-andamento
atualizado: 2026-11-03
owner: OficialData
tags: [provedor, sefaz-ro, cnd-estadual, descoberta]
---

# Secretaria de Estado de Finanças de Rondônia — CND estadual em descoberta

[Origens](../origens.md) · [Frente estadual](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- Este README: contrato parcial e duas submissões controladas sem documento.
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
- [x] Medir hidden `servico=02` e resultado de submissão nativa: retorno302/erro genérico.
- [ ] Obter PDF e conferir escopo/equivalência antes de provider/API.

EscolhidaRO pelo acesso público funcional, sem depender das sessõesgov.br. A descoberta
não usousolver nem submeteu alvo. Log03/11 —2,592s/zeroatos/R$0; [ledger](smokes.md).
PendênciasAM e das demaisUFs preservadas na matriz estadual.

## Resultado controlado — 03/11, 15h18–15h21

Duas tentativas próprias separadas, cada uma com um POST nativo e sem repetição automática,
no Chrome descartável do nó CJF. A primeira voltou ao formulário com `tipo=erro`, sem PDF.
Após diagnóstico da sessão e do intervalo de60,375s, um teste adicional com imagem nova
reduziu o intervalo para11,283s e teve o mesmo resultado. Não houve terceiro POST.

Contrato de envio medido: `tipoParametro=3`, `pCpf=63112970000107`, captcha textual
`sefin_response`, `Submit2=Enviar`, `servico=02`, formulário URL encoded. Na segunda captura,
o pedido realmente transmitiu esses campos e JSESSIONID; seu valor permaneceu igual.
Location literal: HTTP para o formulário público com `tipo=erro`; a navegação observada
terminou em HTTPS/200. Não houve login, mensagem explicativa, PDF ou confirmação de emissão.
Isso não comprova leitura errada, TTL, vínculo interno do captcha nem inviabilidade.

- [x] Imagem/resposta, cookies e retorno pareados por tentativa; segunda guarda também
  pedido/headers/Location privados para diagnóstico sem novo ato.
- [x] Motor de captura preparado em `docker/rpa/src/sefaz-ro/medicao.mjs`: alvo/serviço/captcha
  exatos, marcador antes de transmitir, bloqueio de segundo POST e TLS, Location só privado.
- [ ] Causa do erro genérico e contrato de entrega/PDF continuam abertos. Provider/fonte/API
  não foram publicados sem original conferível. Não repetir para simular sucesso.

[Contrato público da revenda](https://infosimples.com/consultas/sefaz-ro-certidao-debitos/)
reconferido sem chamada paga: mesma URL oficial, CNPJ/CPF/IE e campos de controle/datas.
Não substitui equivalência do original nem homologa outros desfechos.
Log03/11 — seis testes Node locais aprovados; duas submissões, zero documentos, gasto externo
realR$0, sem solver pago. Provas e retomada no [ledger](smokes.md); gates fechados.
