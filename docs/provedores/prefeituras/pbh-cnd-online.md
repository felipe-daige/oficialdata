---
status: em-andamento
atualizado: 2026-11-28
owner: Claude
tags: [provedor, contrato, prefeituras, iptu, belo-horizonte]
---

# Belo Horizonte: certidão de IPTU no CNDOnline

[Visão geral das prefeituras](README.md) · [Catálogo](catalogo-operacional.md) · [Smokes](smokes.md)

Atende a chave `cnd_imovel_municipal` para imóvel em Belo Horizonte/MG (`sistema` `pbh_cnd_online`),
pelo roteador `prefeitura_imovel`. Código: `App\Services\Consultas\Providers\PbhCndOnlineProvider`
e `App\Services\Consultas\Pbh\GuiaCndPbh`. Config: `consultas.providers.pbh_cnd_online`.

## Origem

`https://cnd.pbh.gov.br/CNDOnline/` (JSF/PrimeFaces). Gratuita, sem login. HTTP puro, sem
navegador. Gate: reCAPTCHA v3 **Enterprise**:
- siteKey `6LdBvoonAAAAAG2RduAxWppMsMH2xp4FLowz6x2t`;
- action `cndonline_certidao_negativa_debitos`.

## Fluxo (medido em 27/11/2026)

1. GET da página: `action` do form `meuForm` (com `jsessionid`), campos e
   `javax.faces.ViewState`. Os campos do requerente (`meuForm:j_idt…`) mudam de nome entre
   sessões: ir vazios, lidos do form.
2. POST ajax com:
   - `meuForm:customRadio=TIPO4` (IPTU);
   - `javax.faces.source=meuForm:customRadio`, `javax.faces.partial.event=change`;
   - `javax.faces.partial.execute=meuForm:customRadio`, `javax.faces.partial.render=meuForm:panel`;
   - `javax.faces.behavior.event=valueChange`, `javax.faces.partial.ajax=true`;
   - cabeçalhos `Faces-Request: partial/ajax` e `X-Requested-With`.

   O painel volta com dois campos `ui-inputmask` (mês/ano inicial e final) cujos nomes `j_idt…`
   **mudam entre sessões**: ler do XML.
3. Token: `CapSolver::resolverRecaptchaV3Enterprise(siteKey, url, action, [])`, sem proxy. O token
   do datacenter foi aceito.
4. POST ajax da pesquisa com:
   - todos os campos do form, o período (`01/AAAA` de 5 anos atrás até o mês atual, obrigatório:
     sem ele "O Mês/Ano Inicial e Final e o índice cadastral devem ser informados");
   - `meuForm:inputIndice` mascarado (`122.085 .005 .001.8`), `meuForm:token`;
   - `javax.faces.source=meuForm:pesquisa`, `javax.faces.partial.execute=@all`,
     `meuForm:pesquisa=meuForm:pesquisa`.
5. Sucesso: a resposta traz `window.open('/CNDOnline/guiaCND.xhtml'…)`. O GET na mesma sessão
   devolve a guia HTML "DOCUMENTO AUXILIAR DA CERTIDÃO DE QUITAÇÃO DE IPTU/TAXAS IMOBILIARIAS",
   com:
   - código de controle, nº, exercício, emissão e validade de 30 dias;
   - nome, CNPJ e endereço;
   - período e índice;
   - "encontra-se regular".

6. Autenticação (a certidão de fato), medida em 28/11/2026:
   - ajax do rádio `TIPO6`: o painel traz quatro campos `ui-inputmask`, nesta ordem:
     - nº documento/certidão (`9?99999999999`, só dígitos);
     - exercício (`9999`);
     - código de controle;
     - data de emissão (`99/99/9999`);
   - pesquisa com esses quatro campos, mais um token novo (mesma action) e `execute=@all`;
   - a resposta abre `guiaCND2.xhtml`: "CONFIRMAÇÃO DE AUTENTICIDADE / CERTIDÃO DE QUITAÇÃO DE
     IPTU/TAXAS IMOBILIARIAS", com o mesmo nº, índice e texto de regularidade, sem o aviso de
     documento auxiliar. Vem em HTML: o provider entrega em PDF.

Tempo ~10 s; custo ~R$ 0,04 (dois tokens). Na 1ª tentativa de 28/11 o token da autenticação veio
"Captcha inválido" (pontuação varia); a 2ª, com sessão nova, passou.

## Índice cadastral

Formato `122085 005 0018`. A máscara do campo (`maskIndiceCadastral`, no JavaScript da página)
tem duas casas de letra, depois do 6º e do 9º dígito; vazias viram espaço: `122.085 .005 .001.8`.
A letra ocupa a casa do espaço. Medido em 28/11/2026:
- `121374A027 0028` (edital de leilão 001/2026 da PBH): enviado como `121.374A.027 .002.8`, guia
  nº 40.220.663;
- `010013 003A042 8` (edital de leilão do TJMG), letra na 2ª casa: enviado como
  `010.013 .003A.042.8`; a guia imprime `010013 003A0428`.

## Regras do provider

- A guia de outro índice nunca é entregue (`retry`).
- Status:
  - "encontra-se regular" (palavra inteira) vira `Negativa`;
  - "CERTIDÃO POSITIVA" com "CONSTA(M) PARA O CONTRIBUINTE ... DEBITOS" vira `Positiva`;
  - "efeito(s) de negativa" vira `Positiva com efeito de negativa`, regra ainda não medida;
  - o resto fica sem veredito.
- Mensagem sem `window.open` (texto novo) volta `retry` com a página coletada, sem veredito, com
  `origemRespondeu` e `semRetentativa`: a recusa de um alvo não derruba a fonte das outras cidades
  nem é repetida.
- "Captcha inválido": novo token, até `tentativas_captcha` (2).
- Entrega a certidão autenticada (`documento_pbh` = `certidao_autenticada`). Se a autenticação
  falhar ou devolver outro nº ou índice, entrega a guia (`documento_auxiliar`), que é a
  representação gráfica oficial com o código de controle.
- O HTML vira PDF pelo dompdf, sem recursos remotos, PHP ou JavaScript. A página com débito tem
  tabela malformada, e o dompdf recusa ("Parent table not found for table cell"). Nesse caso o PDF
  sai do texto do documento, com todo o conteúdo, inclusive as pendências.

## Caso positivo (medido em 28/11/2026)

Índice de um imóvel penhorado em edital de leilão do TJMG. A guia é o "DOCUMENTO AUXILIAR DA
CERTIDÃO POSITIVA DE DEBITOS DE IPTU/TAXAS IMOBILIARIAS"; o texto diz "CERTIFICAMOS QUE CONSTA(M)
PARA O CONTRIBUINTE ACIMA IDENTIFICADO DEBITOS" e traz a tabela "PENDENCIAS", com tipo (débito
ajuizado, lançamento com débito), tributo, exercício e lançamento. A autenticação devolve a
"CONFIRMAÇÃO DE AUTENTICIDADE / CERTIDÃO POSITIVA DE DEBITOS".

Nome, CPF e endereço do dono aparecem no documento: as fixtures do teste foram anonimizadas.

## Não medido

- "Positiva com efeito de negativa".

Notas da medição:
- O Chrome com reCAPTCHA nativo passou 1 vez e na 2ª deu "Captcha inválido" (o score cai com a
  repetição). Por isso o caminho é o token do CapSolver.
- Os índices de teste vieram do edital de leilão 001/2026 da PBH (imóveis do próprio Município).

## Estado

**Aberto em 28/11/2026** (`'ativo' => (bool) env('CND_IMOVEL_BH_ATIVO', true)`), depois das provas
reais: regular, índice com letra, positiva e autenticação. A fonte `cnd_imovel_municipal` ainda não
tem entrada para o usuário (ver [README](README.md)).
