---
status: em-andamento
atualizado: 2026-11-30
owner: Claude
tags: [provedor, contrato, prefeituras, iptu, cetil]
---

# Cetil, Portal do Cidadão: certidão de débitos do imóvel pelo número do cadastro (IPTU)

[Visão geral das prefeituras](README.md) · [Catálogo](catalogo-operacional.md) · [Smokes](smokes.md) · [Cobertura](cobertura-iptu.md)

Atende a chave `cnd_imovel_municipal` para prefeituras da Cetil (`sistema` `cetil_cidadao` no mapa
`consultas.cnd_imovel_municipal.municipios`), pelo roteador `prefeitura_imovel`. Código:
`App\Services\Consultas\Providers\CetilCidadaoProvider`. Cidade nova = uma linha do mapa com a `base_url`
até `/cidadao`.

## Origem

`{host}/cidadao/servlet/br.com.cetil.ar.jvlle.*` (GeneXus), uma instalação por prefeitura, área pública.
Gratuito, sem login e sem captcha.

## Fluxo (medido em Araruama em 30/11/2026)

1. GET `hatendimento` abre a sessão.
2. GET `hcertidao`: selects `_TIPOCERTIDAO` (Contribuinte/Cadastro) e `_TIPOCADASTRO` (Imobiliário,
   Econômico…), campo `_CADASTROS` e, no JavaScript, as finalidades por tipo
   (`finalidade1 = ["Certidao Negativa de Débitos","1"]`) e se o nome do requerente é exigido
   (`nomeresponsavel1 = ["1","N"]`). O driver escolhe Cadastro, Imobiliário (ou Urbano) e a finalidade de
   débito, senão a primeira.
3. POST `_EventName=EENTER.` + campos. Resposta:
   - página com `../download.jsp` → emitiu;
   - `TXT_MENSAGEM` com "Cadastro inexistente na base de dados." → `nao_encontrado`;
   - outra mensagem → `fatal` com a frase;
   - sem mensagem e sem download → `retry`.
4. GET `{base}/download.jsp` → PDF.

⚠️ Finalidade de outro tipo de cadastro derruba a página com erro 500 (Montes Claros: imóvel usa `2`).

**Nome do requerente:** vai vazio quando o portal não exige (Araruama) e `INTERESSADO` quando exige (Montes
Claros). Nunca dado do usuário ou do cliente.

## Número pedido

No mapa, `'identificador' => 'cadastro'`: a lista da tela, do R2 e da API mostra "(número do cadastro do
IPTU)" ao lado da cidade (`CndImovelMunicipalFonte::rotuloIdentificador`).

## Formato do cadastro

Só dígitos, sem o dígito verificador: `106964-0` vira `106964` (`InscricaoImobiliaria`). Montes Claros diz
"sem o último 0" e São Pedro "sem dígito". Letra e ponto da inscrição não rodam (recusa antes de cobrar).

## PDF

- **Araruama:** abaixo.
- **Montes Claros:** `CERTIDÃO Nº 252214/2026`, "constatamos que NÃO HÁ DÉBITOS", `Número de Cadastro....: 14601880` (o
  pedido `1460188` com o zero final que o portal manda omitir: só esse zero é aceito a mais, outro dígito é
  outro imóvel), "Esta certidão é valida até.:30/12/2026", emissão "no dia 30/11/2026", Código Autenticidade.
- **Paraíba do Sul:** o PDF é uma **imagem**, sem texto: o cadastro não dá para conferir e a trava não entrega
  (`retry`). Fica fechada; não há OCR.

### Araruama

Texto legível pelo leitor nativo: `NUMERO: 2026 / 346155` (número `346155/2026`), `EMISSAO`, `VALIDADE`,
`Nº CADASTRO : 106964-0`, CÓDIGO DE CONTROLE. Negativa: "constatamos NÃO EXISTIR débitos". Positiva:
"constatamos A EXISTÊNCIA de débitos", com a lista das parcelas. O PDF traz o dono e o documento dele.

## Cobertura (30/11/2026)

13 no censo. No mapa, fechadas (a certidão sai pelo cadastro imobiliário): Montes Claros (441 mil), Araruama
(138 mil), Campo Limpo Paulista (80 mil), Paraíba do Sul, Santo Antônio de Pádua, Barrinha e Quissamã.
Fora do mapa: São Roque e Arcos (só CPF/CNPJ do dono), São Pedro (`_SEQUENCIAEM`), Itaperuna (erro de TLS) e
Guariba (sem resposta) na sondagem, Teodoro Sampaio (portal só em HTTP).

## Estado

**Araruama aberta** na tela, no R2 e na API desde 30/11/2026, emissão pelo alvo do endpoint: negativa nº
346167/2026 e positiva nº 346169/2026 ([smokes](smokes.md)). **Montes Claros** aberta no mesmo dia: negativa
nº 252286/2026 pelo alvo do endpoint. Positiva de Montes Claros ainda não vista: frase diferente das conhecidas
sai sem status, nunca Negativa por suposição. As outras 5: fechadas.
