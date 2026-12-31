---
status: em-andamento
atualizado: 2026-12-21
owner: OficialData
tags: [provedor, sefaz-df, cnd-estadual, descoberta]
---

# Secretaria de Economia do Distrito Federal: negativa própria, gate aberto em 08/12/2026

> **08/12/2026: gate ABERTO por ordem do Felipe** (tela e `cnd-estadual-df`), com a InfoSimples
> sem saldo desde 02/12. A trava dos dois CNPJs do piloto saiu das três camadas (fonte, provider e
> robô). Qualquer CNPJ numérico segue para o atendente `rpa-cjf:3020`. O leitor exige negativa
> do próprio alvo, com ou sem a ressalva de CNPJ não cadastrado. Positiva ou documento
> que não confere geram `retry`, sem veredito e com estorno. Volume sustentado segue sem medição.

- [x] 21/12/2026 · O aviso de CNPJ não cadastrado acompanha apenas a negativa que traz essa
  ressalva. [Contrato](certidao-debitos.md) e [conferência local](smokes.md).
- [x] 21/12/2026 · Registro de etapa, código e contagens em `SEFAZ_DF_FALHA` publicado no
  CJF na revisão `90e7e043-d7759f755325`. [Diagnóstico e partida sem emissão](smokes.md).
- [x] 21/12/2026 · Revisão `66c4caff-07ef12f60c34` publicada no CJF com o `ExecStop` do
  modelo versionado. [Partida conferida sem emissão](smokes.md#21122026--publicação-do-pr-680-no-cjf).
- [x] 21/12/2026 · [Teste local](smokes.md#21122026--reserva-e-recusa-http-em-testes-locais)
  de nova tentativa com zero envios confirmados e de recusa HTTP após o POST.
  [Contrato](certidao-debitos.md#diagnóstico-de-falhas) ativo no CJF em `58380bf6-e692b997f086`.
  [Partida do PR #686](smokes.md#21122026--publicação-do-pr-686-no-cjf) conferida sem emissão.
- [x] 21/12/2026 · [Prova única no CJF](smokes.md#21122026--prova-única-sem-envio)
  confirmou `DF_NADA_ENVIADO` e liberação da reserva após falha na verificação nativa.
  Nenhum POST emissor, relatório, certidão, custo ou repetição.
- [x] 21/12/2026 · [Sondagem do Turnstile](smokes.md#21122026--turnstile-no-cjf-sem-emissão)
  com erro `600010` e sem token em 90 s. [Diagnóstico no journal](certidao-debitos.md#diagnóstico-de-falhas)
  testado offline. A espera do robô continua em 20 s.
- [x] 21/12/2026 · [Publicação do PR #689 no CJF](smokes.md#21122026--publicação-do-pr-689-no-cjf)
  em `ce8fa0e7-69e11f3e4d7a`. Partida e revisão conferidas sem emissão.

[Origens](../origens.md) · [Frente estadual](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- Este README: estado e pendências por desfecho.
- [Contrato medido](certidao-debitos.md): formulário, emissão, original, API e implantação.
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


## Estado03/11,03h — original e cadeia API comprovados

- [x] Negativa CNPJ próprio, finalidade Junto ao GDF, tributos distritais inclusive dívida
  ativa e ressalva de cobrança futura; PDF original, identidade, texto, visual e datas conferidos.
- [x] DescobertaRPA321200823012026 e novo ato planejado API321200823022026, R$0 externo,
  sem solver. API privada em conta comum → fila/worker → DF3020 → arquivo → download200;
  outra conta404, replay202 mesmo protocolo/conflito422 e fila final vazia.
- [x] Provider/fonte/resolver/API e guardas de uma emissão/relatório implementados; gate
  fechado, URL produção vazia e porta pública em manutenção/admin. Serviço DF isolado noCJF,
  sem reiniciar ou compartilhar os perfis SP/PE.12pedidos locais em fila, pico1, sem extrapolar.
- [ ] Terceiro real, CPF, cadastrado noDF, positiva/CPEN/restritivo, outras finalidades/tipoD,
  confronto de original histórico, volume e disponibilidade sustentados continuam pendentes.

Três históricos200 da revenda eram recibos sintetizados com emissãofalse, não originais;
mesmo portal/campos declarados confirmados. Contrato e limites no documento acima.
Log03/11 — execução própria DF funciona na negativa própria, com prova API privada;
integração técnica não abre gate ou homologa os demais desfechos.


## Monitoramento03/11

- [x] Saúde integrada ao timer passivo existente: alcanceHTTP comTLS estrito e última
  entrega privada datada/hash. DF tem estado técnico do atendente separado; MA é providerHTTP.
- [x] Duas amostrasGET200, nenhuma emissão/OCR/login para manter sessão viva.
- [ ] Disponibilidade funcional contínua, capacidade sustentada e alarme externo de silêncio
  continuam não comprovados. Monitor não substitui validação funcional nem equivalência.

Log03/11 — monitor ativo com dimensões separadas; limites dos documentos/desfechos e
contratos anteriores permanecem no [ledger](smokes.md). Gate fechado.
