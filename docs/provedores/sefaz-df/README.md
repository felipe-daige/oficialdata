---
status: em-andamento
atualizado: 2026-11-03
owner: OficialData
tags: [provedor, sefaz-df, cnd-estadual, descoberta]
---

# Secretaria de Economia do Distrito Federal — CND estadual em descoberta

[Origens](../origens.md) · [Frente estadual](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- Este README: contrato parcial,sem emissão.
- [Catálogo operacional](catalogo-operacional.md): chave/origem/executor.
- [Ledger](smokes.md): observações,gasto e lacunas.

## Contrato parcial —02/11,22h

Entrada:`https://ww1.receita.fazenda.df.gov.br/cidadao/certidoes/Certidao`. GET público eChromium153 real no nóRPA CJF,perfil descartável/headless,
sem disfarce,credenciais,solver ou emissão;POSTs bloqueados eTLS estrito.

SPA: GET200,shell3480bytes seminputs; Chromium153 real carregou13controles,
`#documento`,rádiosAngular,`cf-turnstile-response` e validação separada em
`#validacao-numero`/`#validacao-documento`. Valores dos campos não foram lidos.
Doisforms GET na mesma rota não definem oHTTP da emissão. O coletor bloqueou8requisições
nãoGET,incluindoGetMenuPSV e verificaçõesCloudflare/analytics. A tela mostrou “Serviço
indisponível,tente mais tarde” nessa instrumentação: **não prova indisponibilidade da origem**.
O coletorHTTP resolveu caminhos incorretos dosbundles e recebeuHTML200,sem contratoJS;
oChrome é a evidência do formulário. Não inferir login obrigatório oucaptcha insolúvel.

## Estado e retomada

- [x] Formulário público medido emChromium real;nenhumalvo digitado.
- [ ] Medir tipos/enums,ação nativa,requisição emissora e obtenção do original.
- [ ] Conferir identidade/escopo/validade/equivalência,dedup,falha,recuperação,fila/isolamento.
- [ ] Provider/fonte/API não implementados semcontrato suficiente. Nenhumgate próprio aberto.

Próximo passo é observar a navegaçãoauxiliar necessária e o formulário nativo,sem inferir
inviabilidade porcaptcha/navegador/falha isolada. Antes de submeter,apresentar alvo/operação/
custo/limite dentro da autorização vigente. Log02/11: descobertaR$0;pendências deAC/PR/MS/
SP/PE preservadas,abertura conjunta. Provas noledger.


## Contrato estático e bootstrap —03/11/2026

- [x] GET do bundle exato visto no Chromium trouxe JavaScript200/9.635.275bytes, corrigindo
  o caminho relativo errado da primeira sonda. Hash e trechos públicos no ledger.
- [x] Só o POST público de bootstrap `WPI/api/Login/GetMenuPSV` foi permitido no navegador;
  retornou200 e menu carregou. Demais nãoGET, inclusive verificações Cloudflare, bloqueados.
- [x] Painel Emissão exposto; rádios visíveis Pessoa Física1/Pessoa Jurídica2/Imóvel3/Veículo4.
  Clique PJ foi enviado em sonda própria, mas estado imediatamente capturado ainda marcouPF;
  mudança efetiva não comprovada, nenhum documento digitado ou submissão.
- [ ] Chamadas emissoras, aceitação nativa do desafio, download real, identidade/escopo/
  equivalência e provider continuam pendentes. Não inferir desfechos pelo código JavaScript.

Bundle aponta POST `psv/api/emissao/certidaoCloudflare/debito` na base públicaWPI e relatório
Jasper; **`EmiteCertidao=N` não autoriza tratá-lo como consulta sem emissão**. Nenhum ato.
Log03/11 — descoberta pública ampliadaR$0; gate fechado e demais UFs independentes.
