---
status: em-andamento
atualizado: 2027-01-02
owner: Claude
tags: [provedor, contrato, prefeituras, iptu, sao-luis]
---

# São Luís/MA, Sistema Tributário Municipal: imóveis pelo CPF/CNPJ e certidão de IPTU

[Visão geral das prefeituras](README.md) · [Catálogo](catalogo-operacional.md) · [Smokes](smokes.md) · [Cobertura](cobertura-iptu.md)

Um driver, `App\Services\Consultas\Providers\StmSaoLuisProvider`, para duas chaves:

| Chave | Entrada | Entrega |
|---|---|---|
| `imoveis_iptu` | CPF ou CNPJ | inscrição e endereço de cada imóvel, todas as páginas |
| `cnd_imovel_municipal` (`ma:sao-luis`) | inscrição de 17 dígitos | certidão em PDF, ou a informação de que há débito |

## Origem

`https://stm.semfaz.saoluis.ma.gov.br` (JSF com RichFaces 3). Gratuito, sem login. A verificação é o ALTCHA: prova de
trabalho resolvida por `AltchaPow`, sem serviço pago, um desafio por envio (`GET /credenciamento/altcha/desafio`).

## Fluxo (medido em 02/01/2027)

- Cada clique é um POST com o formulário inteiro, `AJAXREQUEST=_viewRoot` e o parâmetro do botão. A resposta traz só o
  pedaço que mudou: os botões ficam na primeira página.
- **Imóveis** (`emissaoIptu.jsf`): troca para CPF/CNPJ (`cmbTipoPessoa=2`), pede, e segue o paginador (10 por página).
- **Certidão** (`emissaoPublicaCertidao.jsf`): tipo Imóvel (`3`), inscrição, lupa, modelo, finalidade, emitir. O sucesso
  volta com `Ajax-Response: redirect` e `Location` relativo; o PDF sai do botão `btImprimirCertidao`.
- O topo do site tem outro formulário com o mesmo endereço: vale o que contém a escolha do tipo.

## Desfechos

- "Nenhum resultado foi encontrado" → `nao_encontrado`.
- 🔴 Tela sem lista e sem frase → `retry`. Aconteceu uma vez com um CNPJ que tem 23 imóveis; causa não achada.
- Página do meio que não vem → `retry`: lista pela metade não é entregue.
- "Existem débitos" na Negativa → tenta a Positiva com efeito de negativa; recusada também, fica Positiva sem PDF.
- "Imóvel não encontrado" → `nao_encontrado`. Esta frase vem com o acento codificado duas vezes.

## Limites

- O cadastro diz de quem a prefeitura cobra, não quem é o dono: o bem entra com o vínculo `contribuinte`.
- O PDF traz o nome do contribuinte. Ele não é gravado em campo nenhum, só fica no documento.
- O terreno da União do alvo testado não apareceu entre os 23 imóveis.
- Fora do kit nacional de busca de bens (`PatrimonioService::FONTES_DESCOBERTA`): só atende uma cidade.
