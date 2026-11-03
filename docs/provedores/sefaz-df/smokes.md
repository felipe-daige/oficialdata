---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [provedor, sefaz-df, cnd-estadual, descoberta]
---

# DF — ledger de descoberta e homologação

## 02/11/2026,22h — GET/Chromium,sem emissão

Entrada:`https://ww1.receita.fazenda.df.gov.br/cidadao/certidoes/Certidao` respondeu200/TLS estrito.
Chromium153 real descartável no nóCJF levou4726ms,incluindo espera deliberada3,5s;
não é tempo de emissão. Contrato parcial no[README](README.md). Zero alvo/login/solver/
documento;requisições nãoGET bloqueadas. Gasto externo realR$0. Provas privadas:
`assets-privados/sefaz-estaduais-cinco-api-20261102/restantes-chromium/df.json` e`.png`.
Primeira rodada do coletor falhou por código próprio antes degravaro contrato; segunda
concluiu. Não contar isso como falha doórgão.

SPA: GET200,shell3480bytes seminputs; Chromium153 real carregou13controles,
`#documento`,rádiosAngular,`cf-turnstile-response` e validação separada em
`#validacao-numero`/`#validacao-documento`. Valores dos campos não foram lidos.
Doisforms GET na mesma rota não definem oHTTP da emissão. O coletor bloqueou8requisições
nãoGET,incluindoGetMenuPSV e verificaçõesCloudflare/analytics. A tela mostrou “Serviço
indisponível,tente mais tarde” nessa instrumentação: **não prova indisponibilidade da origem**.
O coletorHTTP resolveu caminhos incorretos dosbundles e recebeuHTML200,sem contratoJS;
oChrome é a evidência do formulário. Não inferir login obrigatório oucaptcha insolúvel.

Emissão/identidade/escopo/equivalência/fila/isolamento/dedup/recuperação/monitoramento
funcional não medidos. Nenhumgate ou fallbackpago novo.


## 03/11/2026,00:26–00:38 — bundle correto e menu público

GET TLS estrito do bundle exato `main-es2015.e935fda7f45dab51a98a.js`: HTTP200,
application/javascript,9.635.275bytes,SHA256
`4a5cdc75af51e767ee85c473ac3a798f907c4b54b8084e0b017aef3bd73dc1e0`.
Sem credenciais, alvo, solver ou POST emissor. Leitura pública identificou:

- BaseWPI, POST `psv/api/emissao/certidaoCloudflare/debito`; método legado separado
  `psv/api/emissao/certidao/debito` não é prova de que se possa omitir desafio.
- Payload montado nativamente: TipoCertidao, FinalidadeCertidao(2dígitos), Identificador,
  ArgumentoPesquisa, EmiteCertidao=N, AreaDeSolicitacao=P, TurnstileToken. O flagN não prova
  ausência de efeito emissor: handler segue para relatório.
- TiposC“Certidão de Débitos” eD“Dívida Ativa”, finalidade padrão21“Junto ao GDF”;
  não presumir equivalência C/D ou finalidade com o slug vendido sem original.
- Campos de resposta usados pelo cliente incluem RetornoPesquisa, TipoCertidaoGerada,
  NumeroCertidao, DataEmissao, HoraEmissao e DataValidadeCertificado; valores não medidos.
- Relatório Jasper `CertidaoDoUsuario_PF_PJ.pdf` para identificadores1/2 e outros modelos
  para3/4. Caminho de relatório é ato potencial, não foi solicitado.

Chromium153 real no nóCJF com perfil descartável, bootstrapGetMenuPSV POST200 permitido
por allowlist exata; demais nãoGET bloqueados, inclusive desafiosCloudflare e analytics.
Menu/formulário apareceram sem mensagem de indisponibilidade na captura; esse contraste
com sonda anterior é compatível com bloqueio do bootstrap, sem concluir causa universal.
Abrir painel expôs rádiosPF1/PJ2/Imóvel3/Veículo4. Sonda inicialmente procurava rótuloCNPJ
inexistente; corrigida paraPessoaJurídica, clique enviado, mas captura imediata aindaPF.
Não afirmar seleção efetiva ou inferir tipo apenas do click. Nenhum alvo/captcha/submit.
Browser próprio fechado ao final, sem tocar perfis humanos. R$0 externo, zero documentos.
Contrato emissor/PDF/identidade/equivalência continuam abertos. Provas privadas da rodada.
