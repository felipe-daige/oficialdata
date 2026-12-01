---
status: em-andamento
atualizado: 2026-12-01
owner: Claude
tags: [provedor, contrato, prefeituras, iptu, thema, grp]
---

# GRP da Thema: certidão negativa do imóvel pela inscrição (IPTU)

[Visão geral das prefeituras](README.md) · [Catálogo](catalogo-operacional.md) · [Smokes](smokes.md) · [Cobertura](cobertura-iptu.md)

Atende a chave `cnd_imovel_municipal` (`sistema` `thema_grp` no mapa `consultas.cnd_imovel_municipal.municipios`),
pelo roteador `prefeitura_imovel`. Código: `App\Services\Consultas\Providers\ThemaGrpImovelProvider`. Primeira
cidade: Mauá (429 mil). `base_url` = host do GRP; `entidade` = número do programa de acesso externo (`684841`).

## Origem

GRP da Thema Informática (JSF/MyFaces/RichFaces). Acesso externo, gratuito, sem login, com captcha de imagem do
MyFaces (`javax.faces.resource/captcha.faces?ln=oam.custom.captcha`, 4 a 8 letras e números).

## Fluxo (medido em 01/12/2026)

1. GET `{base}/grp/acessoexterno/programaAcessoExterno.faces?codigo={programa}`: página "Redirecionando para a
   transação…", que o JavaScript envia sozinha com `{codigo=N}` no campo `.parametros` e a URL no `.urlOriginal`.
2. POST desse form (`form:acao=acao`, `form_SUBMIT=1`, ViewState) → 302 →
   `grp/tributacao/acessoexterno/certidao/certidao.faces`: setor (2), quadra (3) e lote (3), a imagem do captcha e o
   link de envio (`myfaces.oam.submitForm('form', id)`).
3. POST do form com a palavra e `form:_idcl` = id do link. Resposta:
   - `<object id="form:pdfOut_AcessoExterno" data="…MediaOutputResource…">` → GET → PDF;
   - `span.mensagemTitulo` "Palavra de Verificação não confere, tente novamente!" → outra imagem, que já vem na
     resposta (até `tentativas_captcha`);
   - "Atenção! Não foi possível gerar a certidão para o Imobiliário digitado… só é gerada quando a Inscrição
     informada não possui débitos". 🔴 A mesma frase saiu para um imóvel de anúncio da Caixa
     (`12.132.224`, situação não confirmada por outra fonte) e para um número inventado (`99.999.999`): ela não
     prova débito e vira `fatal`, sem veredito e sem cobrar.

## Número pedido

Inscrição só com dígitos; o driver a divide pelos `maxlength` dos campos (Mauá: 2 + 3 + 3, `12.147.002`). Tamanho
diferente da soma é recusado antes do captcha.

## PDF

"CERTIDÃO NEGATIVA", "Número: 20478/2026", "Inscrição : 12.147.002", nome e endereço do contribuinte, "validade por
90 dias a contar da data do documento", "Mauá, 1 de dezembro de 2026", "Código de Validação: 49XI.JQLJ.QPXQ.F0V5".
Trava: a inscrição do PDF tem de ser a pedida.

## Estado

**Mauá aberta** em 01/12/2026, negativa pelo driver em produção ([smokes](smokes.md)). Custo próprio: captcha de
imagem, ~R$ 0,01 por tentativa.

Suzano **não** é este sistema, apesar do nome GRP: é um app Angular próprio ("GRP - Portal do Cidadão") e a certidão
pede um "fato gerador vinculado ao seu usuário" (login do dono do imóvel). Lido só no JavaScript público, sem chamar a
API, em 01/12/2026.
