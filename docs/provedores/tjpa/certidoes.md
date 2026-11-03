---
status: em-andamento
atualizado: 2026-11-03
owner: OficialData
tags: [judicial, tribunal, tjpa, certidao, contrato]
---

# TJPA — portal de certidões: contrato medido

[Visão geral](README.md) · [Fontes](fontes.md) · [Estados](../tribunais/estados.md)

> **Medido em 02–03/11/2026 por leitura (Chrome honesto + bundle + GET público). Custo R$ 0,00,
> nenhuma emissão.** Contrato de transporte e inventário, não prova de emissão.

## 1. A revenda vê um pedaço pequeno da origem

A InfoSimples revende `tribunal/tjpa/cert-criminal`, e a doc pública dela descreve **só criminal,
só PF**, exigindo `rg` + `orgao_emissor_rg` + `uf_emissor_rg` + `nome_mae` + `endereco` — campos
que não derivam do documento e quase nunca estão no cadastro.

A origem faz **muito** mais. É o §2.1 de
[`certidoes-distribuicao-nacional.md`](../../verticais/advocacia/certidoes-distribuicao-nacional.md)
outra vez: ausência de slug é ausência de revenda, não de origem.

## 2. O canal

`https://portal-certidao.tjpa.jus.br/` — SPA Angular, **200 em 0,37 s**, sem login na entrada.
Versão declarada no rodapé: 25/09/2026. Não é linkado no HTML estático do portal institucional:
foi preciso renderizar `www.tjpa.jus.br/PortalExterno/` para achar.

🟢 **Nenhum captcha nas duas telas de emissão.** O bundle traz um sitekey de hCaptcha
(`249c0bf6-bf70-4726-9b98-c4b83a30561e`), mas ele não aparece em `/emissao-certidao` nem em
`/emissao-certidaoCnpj` — provavelmente pertence ao login/área interna. **Confirmar no submit
antes de prometer custo zero de solver.**

## 3. Catálogo, por GET público (medido 03/11/2026)

`GET /api/portalcertidao/dadosbasicos/naturezacertidao` → 200 em 0,13 s:

| id | natureza |
|---|---|
| 1 | Cível |
| 2 | Criminal |
| 3 | Eleitoral |
| 4 | Atividade Jurídica |

`GET /api/portalcertidao/dadosbasicos/tipocertidao?idPapelUsuario=0` → cada tipo traz
`naturezaCertidaoDto` e `grupo`:

| id | tipo | natureza |
|---|---|---|
| 2 | Distribuição de **INTERDIÇÃO** | Cível |
| 3 | Distribuição de **INVENTÁRIO** | Cível |
| 4 | Distribuição de **FALÊNCIA E RECUPERAÇÃO JUDICIAL** | Cível |
| 5 | Distribuição de **FEITOS DE FAMÍLIA** | Cível |
| 7 | Criminal de distribuição de feitos (jurisdicionado) | Criminal |
| 8 | Criminal **negativa** | Criminal |
| 11 | Judicial criminal | Criminal |
| 6 | **FAC** — folha de antecedentes criminais | Criminal |
| 25 | Para fins **eleitorais** | Eleitoral |
| 22 | Exercício de atividade jurídica | Atividade Jurídica (do advogado, fora do dossiê) |

Os recortes cíveis — interdição, inventário, falência e família — são exatamente os que o dossiê
usa. O leque é mais largo que o do TJBA.

## 4. Os dois formulários

### PJ — `/emissao-certidaoCnpj` 🟢 o caminho barato

| Campo | `formcontrolname` | Obrigatório |
|---|---|---|
| CNPJ | (input sem `fc`) | ✅ |
| Razão Social | `razaoSocial` | ✅ |
| Nome Fantasia | `nomeFantasia` | — |
| Endereço | `endereco` | — |
| Natureza da Certidão | select | ✅ |
| Tipo de Certidão | select | ✅ |

**Só CNPJ e razão social.** Os dois derivam da cadastral gratuita, então a fonte roda para
qualquer CNPJ — sem a parede de RG/filiação que mata o PF.

### PF — `/emissao-certidao` ⚠️ pesado

`cpf`, `nomePessoa` ✅, `nomeMae` ✅, data de nascimento ✅, naturalidade ✅, estado civil ✅,
nacionalidade ✅; `nomePai`, `possuiFantasia`/`nomeFantasia`, `numCEP` e `endereco` opcionais.

Mesma parede do TJPE e da revenda: nome da mãe, nascimento, naturalidade e estado civil não
derivam do documento. **PJ primeiro; PF só com perfil durável enriquecido.**

## 5. O que ainda NÃO se sabe

- Endpoint e corpo do POST de emissão (as telas foram só carregadas, nunca submetidas).
- Se o hCaptcha entra no submit.
- Se cobra, e se é estadual ou por comarca.
- Se é síncrono: a existência de `/acompanhar-analise` e `/documentos-analise` sugere que **parte**
  das modalidades passa por análise humana.
- A ressalva — o que a certidão não cobre. Obrigatória antes de qualquer card.

## 6. Próximo passo

Preencher o formulário PJ no Chrome honesto com alvo nosso e **parar antes do submit**, só para
capturar o endpoint e o corpo que a tela monta. Depois, uma emissão autorizada.

## Log

- 2026-11-03 — Catálogo completo por GET público (4 naturezas, 10 tipos) e os dois formulários
  lidos campo a campo. PJ pede só CNPJ + razão social. Nenhum captcha nas telas de emissão.
  Custo R$ 0,00.
- 2026-11-02 — Canal localizado e inventário de rotas extraído do bundle; hCaptcha identificado
  no bundle. Custo R$ 0,00.
