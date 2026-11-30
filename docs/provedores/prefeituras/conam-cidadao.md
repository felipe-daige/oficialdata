---
status: em-andamento
atualizado: 2026-11-30
owner: Claude
tags: [provedor, contrato, prefeituras, iptu, conam]
---

# Conam: portal do cidadão, certidão negativa de tributos imobiliários (IPTU)

[Visão geral das prefeituras](README.md) · [Catálogo](catalogo-operacional.md) · [Smokes](smokes.md) · [Cobertura](cobertura-iptu.md)

Atende a chave `cnd_imovel_municipal` para as prefeituras clientes da Conam (`sistema`
`conam_cidadao` no mapa `consultas.cnd_imovel_municipal.municipios`), pelo roteador
`prefeitura_imovel`. Código: `App\Services\Consultas\Providers\ConamCidadaoProvider`.

## Origem

`https://portal.cidadao.conam.com.br/{pasta}/`, uma pasta por prefeitura no mesmo host
(`ferrazdevasconcelos`, `poa`, `caieiras`…). PHP simples, ISO-8859-1, gratuito, sem login e, na
maioria, sem captcha. Cidade nova = uma linha do mapa com a `base_url` da pasta.

## Fluxo (medido em 30/11/2026)

1. GET `{base}/`: a home lista os serviços; o link da certidão é `certidao_imobiliario.php` ou
   `certidao_imobiliario_soap.php` (varia por cidade, e às vezes as duas existem).
2. GET da página: form `formulario` (POST para ela mesma) com `comportamento` (vale `imprimir`; o
   botão Pesquisar zera), `frm_id_boleto`, `frm_pagina` e o campo do imóvel:
   - `frm_inscricao_imobiliaria` (Ferraz, Poá, Caçapava, Caieiras, Bebedouro, Barra Bonita…);
   - `frm_codigo_imobiliario`, 7 casas (Embu-Guaçu e Itapeva só têm este; outras têm os dois).
3. POST com `comportamento` vazio → um de três resultados:
   - "Nenhum registro encontrado.";
   - o imóvel (Código Imobiliário, Inscrição Imobiliária, Proprietário) e o botão
     "Visualizar/Imprimir";
   - o imóvel e "Existem débitos para este cadastro" / "Consta Débito para este cadastro. Favor
     verificar no extrato…", **sem o botão**: a prefeitura não emite a positiva.
   A inscrição é aceita com ou sem pontos e sem o zero à esquerda (Caçapava, medido).
4. POST do form do resultado (`target='blanck'`) como veio: `comportamento=imprimir`, `dados`
   (JSON em base64 com o imóvel, o proprietário, a situação e os lançamentos) e `frm_situacao`
   (`negativa`/`positiva`) → o PDF. ~3 a 6 s no total.

O driver tenta a inscrição; se não achar e ela tiver até 7 dígitos, tenta o código do cadastro.
O imóvel devolvido tem de bater com o pedido (inscrição pelos dígitos, ou o código), e o PDF tem
de trazer a inscrição (com qualquer pontuação) ou o código do cadastro.

## Modelos do PDF

| Cidade | Gerador | Título | Número | Validade | Controle |
|---|---|---|---|---|---|
| Ferraz de Vasconcelos | PDF 1.3, fonte simples | CERTIDÃO NEGATIVA DE TRIBUTOS IMOBILIÁRIOS | `Nro: 4160/2026` | "validade é de 180 dias" | `Número de controle : {hash}` |
| Poá | PDF 1.3 | idem; inscrição formatada `43231.62.36.0712.00.000` | `Nro: 2984/2026` | condicional (exercício pago à vista ou 30 dias): nula | idem |
| Caieiras | PDF 1.7, fonte sem `ToUnicode` | CERTIDÃO POSITIVA DE DÉBITOS IMOBILIÁRIO | `N.º 59693/ 2026` | "30 (trinta) dias" | `Veracidade: …/caieiras/{uuid}` |
| Itapeva | PDF 1.3 | CERTIDÃO NEGATIVA DE TRIBUTOS IMOBILIÁRIOS | `Nro: 4069/2026` | "06 (seis) meses a partir de sua emissão" | `Número de controle : {hash}` |
| Porto Ferreira | fonte sem `ToUnicode` | CERTIDÃO POSITIVA DE DÉBITOS IMOBILIÁRIO | `Número: 12745` (antes do "CERTIFICA") | "Validade da Certidão: 30 (trinta) dias" | `Veracidade: …/{uuid}` |
| Santa Rita do Passa Quatro | idem | CERTIDÃO POSITIVA DE DÉBITOS MUNICIPAIS | sem número | "Valido até 90 (noventa) dias" | idem |
| Igaraçu do Tietê | idem | CERTIDÃO POSITIVA DE DÉBITOS | `Nº CERTIDÃO 809/2026` | "Válido até 31/12/2026" | idem |

Texto: `TextoPdf::melhorEsforco` e, sem "CERTIDÃO" legível (Caieiras sai como "????"), o
`pdftotext` do contêiner; por último o leitor de literais. Emissão pelo "às HH:MM", por
"EMITIDA NO DIA" ou por extenso.

## Desfechos

| Resposta | Desfecho |
|---|---|
| PDF negativo | `sucesso`, `Negativa` |
| PDF positivo (Caieiras) | `sucesso`, `Positiva` (emitida) |
| "Existem débitos/Consta Débito…" sem botão | `sucesso`, `Positiva`, **não emitida**, frase da origem |
| "Nenhum registro encontrado." | `nao_encontrado` |
| Imóvel do resultado diferente do pedido | `retry` |
| Página com reCAPTCHA | `fatal` (não atendido) |
| Cidade só com código e inscrição longa | `fatal` (pede o código do cadastro) |
| Documento sem `%PDF` ou sem o imóvel | `retry` |

## Cobertura (30/11/2026)

16 prefeituras no censo; 14 sem captcha no mapa. **Abertas na tela, no R2 e na API desde 30/11/2026:
Ferraz de Vasconcelos, Poá, Caieiras, Itapeva, Porto Ferreira, Santa Rita do Passa Quatro e Igaraçu do
Tietê** (~0,58 mi hab, emissão pelo alvo do endpoint, R$ 0). As três últimas imprimem a positiva quando
há débito, como Caieiras. Inscrição com os traços/pontos do carnê (Porto Ferreira `0068-0005-0018`: só
os dígitos não acha). Igaraçu também acha pelo código.
Itapeva só aceita o código do cadastro (7 casas, o "Código" do carnê); a inscrição longa volta
`fatal` pedindo o código. As outras 7, fechadas até a sua: Caçapava (3 imóveis de edital, todos
com débito: não emite), Bebedouro (4 inscrições de edital não achadas), Embu-Guaçu, Cabreúva,
Barra Bonita (2 imóveis sem débito; o botão é "Imprimir" e o driver só aceitava "Visualizar/Imprimir",
corrigido, falta a emissão), Cordeirópolis (1 imóvel com débito) e Cajuru.
Fora: **Praia Grande** (371 mil, reCAPTCHA Enterprise invisível, sitekey
`6LeaI8gsAAAAAJG-RyNBoSCYFIaRGrDsOyxkvbOE`: caminho do token a fazer, como BH) e **Mairiporã**
(pede código e inscrição juntos, com captcha).

## Abrir uma cidade

Emissão pelo alvo do endpoint em produção, registro em [smokes](smokes.md), `'ativo' => true` na
linha e a chave em `api.cnd_imovel_cidades_provadas`. Inscrição pública de prova: editais de leilão.
Imóvel com débito não emite em Ferraz, Poá e Itapeva; Caieiras, Porto Ferreira, Santa Rita do Passa
Quatro e Igaraçu do Tietê imprimem a positiva.

## Histórico

- 2026-11-30: driver HTTP `conam_cidadao`; certidões reais por script em Ferraz (negativa), Poá
  (negativa) e Caieiras (positiva), R$ 0; 14 cidades no mapa, fechadas.
- 2026-11-30: emissão pelo alvo do endpoint em produção (`a1bc132e`): Ferraz nº 4161/2026, Poá
  2985/2026, Caieiras 59694/2026 (positiva); as três abrem.
- 2026-11-30: Itapeva abre (nº 4069/2026, pelo código do cadastro); validade em meses passa a ser lida.
- 2026-11-30: Porto Ferreira (12745), Santa Rita do Passa Quatro e Igaraçu do Tietê (809/2026) abrem, as três positivas; número e validade desses modelos lidos; botão "Imprimir" aceito.
