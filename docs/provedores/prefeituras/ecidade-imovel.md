---
status: em-andamento
atualizado: 2026-11-30
owner: Claude
tags: [provedor, contrato, prefeituras, iptu, ecidade, niteroi]
---

# e-Cidade (DBSeller): certidão de débitos do imóvel pela matrícula municipal (IPTU)

[Visão geral das prefeituras](README.md) · [Catálogo](catalogo-operacional.md) · [Smokes](smokes.md) · [Cobertura](cobertura-iptu.md)

Atende a chave `cnd_imovel_municipal` para prefeituras do e-Cidade (`sistema` `ecidade_matricula` no
mapa `consultas.cnd_imovel_municipal.municipios`), pelo roteador `prefeitura_imovel`. Código:
`App\Services\Consultas\Providers\EcidadeImovelProvider`. Primeira cidade: **Niterói/RJ** (517 mil hab.).

## Origem

`https://portais.niteroi.rj.gov.br/e-cidadeonline`. Público, gratuito, sem login e sem captcha.

## Fluxo (medido em 30/11/2026)

1. GET `certidaoimovel003.php`: form com `matricula1` (10 casas) e `var parmdbpref = "f"`. Com `"t"`, a
   prefeitura confere o CPF/CNPJ do dono junto: o driver não atende (`fatal`, sem buscar).
2. POST `opcoescertidao.php` (`matricula1`, `pesquisa=Pesquisa`, `opcao=m`).
   - Não confere: `<script>location.href='certidaoimovel003.php?{base64}'</script>`, e o base64 é
     `erroscripts=Aviso: Os dados informados não conferem. Verifique o número da matrícula ou o CPF/CNPJ
     indicado!` → `nao_encontrado` com a frase.
   - Achou: link `cai3_certidao.php?matricula={n}`. 🔴 A página traz o **CPF/CNPJ do dono sem máscara**
     e **não é guardada** nas páginas coletadas.
3. GET `cai3_certidao.php?matricula={n}`: uma linha por certidão, `js_certidao(tipo,'MATRICULA',n,
   indconj,'cai2_emitecnd001.php')`. Medido `tipo` 2 = negativa, 1 = positiva, 0 = "regular" (positiva
   com efeito de negativa); cada imóvel teve uma certidão só.
4. GET `cai2_emitecnd001.php?titulo=MATRICULA&origem={n}&tipo={t}&indconj={i}` → PDF (~108 KB, uma página).

## Número pedido

🔴 O portal chama de "matrícula" o número do IPTU, que **não é a matrícula do cartório de registro de
imóveis**: digitar a do cartório acha outro imóvel (a trava compara com o que foi digitado, então não pega). No
mapa, `'identificador' => 'matricula'`: a lista e a API mostram "matrícula do IPTU, não a do cartório".

## Formato da matrícula

Só dígitos. Com hífen ou ponto o portal diz que não confere (`126462-1`, `126.462-1`); `1264621` acha.
Zeros à esquerda são aceitos (`01264621`). `InscricaoImobiliaria::normalizar('ecidade_matricula')` tira os
separadores e recusa letra, vazio, zero e mais de 10 dígitos, antes de cobrar.

## PDF

Texto legível pelo leitor nativo. Títulos: CERTIDÃO NEGATIVA, CERTIDÃO POSITIVA DE DÉBITO, CERTIDÃO
POSITIVA COM EFEITO DE NEGATIVA. Traz matrícula, endereço do imóvel, o nome e o documento do contribuinte
mascarado, "VALIDADE por 30 (trinta) dias" e o Código de Autenticidade (35 dígitos). Sem número de certidão.

## Desfechos

| Resposta | Desfecho |
|---|---|
| PDF negativo, positivo ou positivo com efeito de negativa | `sucesso`, com o status do título |
| "Os dados informados não conferem" | `nao_encontrado` |
| Outra frase da prefeitura | `fatal`, com a frase |
| Link ou lista de outra matrícula | `retry` (nada é emitido) |
| PDF sem a matrícula pedida, ou arquivo que não é PDF | `retry` |
| `parmdbpref = "t"` | `fatal` (pede CPF/CNPJ) |

## Cobertura

Das 5 prefeituras com e-Cidade do censo, só Niterói mostra a página. Maricá responde "mensagem não
encontrado" e só abre o portal do servidor; Valença e Paty do Alferes dão erro 500 na página; Volta
Redonda usa outro portal (`/smf/mod/e-cidade/`). Sondado por GET em 30/11/2026, sem custo.

## Estado

**Aberta** na tela, no R2 e na API desde 30/11/2026, com emissão pelo alvo do endpoint: negativa,
positiva e positiva com efeito de negativa, 1,4 a 2 s cada, R$ 0 ([smokes](smokes.md)).
