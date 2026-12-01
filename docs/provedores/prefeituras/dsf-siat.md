---
status: em-andamento
atualizado: 2026-12-01
owner: Claude
tags: [provedor, contrato, prefeituras, iptu, dsf, siat]
---

# Portal SIAT (DSF): certidão negativa imobiliária pela inscrição (IPTU)

[Visão geral das prefeituras](README.md) · [Catálogo](catalogo-operacional.md) · [Smokes](smokes.md) · [Cobertura](cobertura-iptu.md)

Atende a chave `cnd_imovel_municipal` (`sistema` `dsf_siat` no mapa `consultas.cnd_imovel_municipal.municipios`),
pelo roteador `prefeitura_imovel`. Código: `App\Services\Consultas\Providers\DsfSiatImovelProvider`. Primeira
cidade: Sorocaba (766 mil). `base_url` = o host do portal.

## Origem

`{base}/dsf_sod_gtm/por/emitircertidaoportalcon.do` (Java, framework "plc" da DSF), aberto pelo menu
`dsf_sod_portal/inicial.do?evento=montaMenu&acronym=EMITIRCERTIDAOIMO`. Gratuito, sem login e sem captcha.

## Fluxo (medido em 01/12/2026)

1. GET `emitircertidaoportalcon.do?evento=x&modoJanelaPlc=popup&TIPO=I`: form `emitircertidaoportalForm`, com a
   sessão no `action` (`;jsessionid=…`).
2. POST `{action}?evento=pesquisaCadastro` com o form inteiro, `cadastroTipoCadastro=I` e
   `cadastroCodigoPesquisa` = inscrição (com ou sem a máscara `46.24.44.0263.01.001`): a tela volta com o endereço
   em `cadastroDescricao`, ou com a caixa vermelha exibida "Cadastro Imobiliário não encontrado." → `nao_encontrado`.
3. POST `{action}?evento=Emitir%20Certid%E3o` com `tipoCertidaoImo` = a opção "CERTIDÃO NEGATIVA IMOBILIÁRIO"
   (`1085` em Sorocaba, lida da lista pelo nome) e `responsavelEmissao_cpfCnpj`. 🔴 O evento vai com o `ã` em
   latin-1 (`%E3`), como o `escape()` do botão escreve; em UTF-8 o servidor responde "missing resource". Resposta:
   - o PDF (iText), direto no corpo;
   - ou a tela com "Certidão Negada … Não é possível emitir a certidão de forma automática. Favor dirigir-se à uma
     unidade das Casas do Cidadão." A frase não diz o motivo: vira `fatal` com ela, sem cobrar e sem afirmar débito.

## Quem emite

O portal exige o CPF/CNPJ do "responsável pela emissão". Vai o CNPJ da casa
(`consultas.providers.dsf_siat.responsavel_emissao`), nunca o documento do cliente ou do alvo.

## PDF

"CERTIDÃO NEGATIVA IMOBILIÁRIO", "CERTIDÃO Nº: 0.639.468/26-07", "Inscrição Imobiliária: 36.21.10.0499.01.004",
"NÃO há débitos vinculados ao cadastro fiscal", "Certidão emitida às hh:mm:ss h, do dia dd/mm/aaaa", "Válida até
dd/mm/aaaa" (2 meses), "Código de autenticidade". 🔴 A fonte vem embutida sem mapa de caracteres: o leitor nativo
devolve os valores como `?`, com texto acima do mínimo do `melhorEsforco`. Sem a inscrição legível, o driver lê pelo
`pdftotext` (`TextoPdf::poppler`, presente em app e worker). Trava: a inscrição do PDF tem de ser a pedida.

## Estado

**Sorocaba aberta** em 01/12/2026: negativa pelo driver em produção, R$ 0 ([smokes](smokes.md)). 4 de 5 imóveis de
anúncio deram "Certidão Negada". Positiva não vista: título diferente dos conhecidos sai sem status.
