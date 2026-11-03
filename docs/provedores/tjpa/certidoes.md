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

## 2.1 🔴 O fluxo tem DUAS telas, e a de emissão não é a porta

Medido em 03/11 e **corrige a leitura da véspera**: `/emissao-certidaoCnpj` é a tela de
**conferência**, não a de entrada. Aberta direto, ela vem vazia e com o campo de CNPJ
**`disabled`** — nada é digitável ali, e qualquer robô que comece por essa rota trava em silêncio.

| Etapa | Rota | O que tem |
|---|---|---|
| **1 — porta** | `/solicitacao-certidao` | escolha CPF ⁄ CNPJ, campo **Número do Documento** (+ data de nascimento quando CPF), **hCaptcha**, botão **Pesquisar** |
| **2 — conferência e emissão** | `/emissao-certidaoCnpj` (PJ) ou `/emissao-certidao` (PF) | dados já preenchidos pela etapa 1, **documento travado**, selects de **Natureza** e **Tipo**, botão **Emitir Certidão** |

🔴 **O hCaptcha existe e está na etapa 1**, não no submit: a tela traz `h-captcha-response` (e um
`g-recaptcha-response` ao lado). O sitekey do bundle é `249c0bf6-bf70-4726-9b98-c4b83a30561e`.
Isso **derruba a leitura de 02/11** de que não haveria captcha — não havia *nas telas de emissão*,
porque o captcha é cobrado antes. Custo por certidão: **1 hCaptcha**, e o CapSolver só o resolve
**com proxy**, com o token amarrado ao IP ([[project-captcha-corrida-nao-cascata]]).

⚠️ **Ressalva da própria origem, para o card:** *"Caso o sistema apresente divergência em dados
cadastrais do CPF/CNPJ em relação aos dados em nossa base de dados processuais, será necessário
dirigir ao Fórum mais próximo, munido de cópia e original de comprovante de residência e documento
de identificação com foto."* Ou seja, divergência cadastral derruba a emissão online — e é um
desfecho a distinguir de "tem processo".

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

⚠️ Chega preenchida pela etapa 1; **o campo de CNPJ vem `disabled`** (é `p-inputmask` dentro de
`P-INPUTMASK`, com o atributo `disabled` no próprio input).

| Campo | `formcontrolname` | Obrigatório |
|---|---|---|
| CNPJ | (input sem `fc`, **travado**) | vem da etapa 1 |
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

- Endpoint e corpo do POST de emissão. Tentei capturá-lo por **interceptação com `abort`** —
  montar a requisição na tela e matá-la antes de sair — e não cheguei lá, porque a etapa 1 exige
  o hCaptcha. O método é válido e fica pronto para quando houver autorização.
- Se cobra, e se é estadual ou por comarca.
- Se é síncrono: a existência de `/acompanhar-analise` e `/documentos-analise` sugere que **parte**
  das modalidades passa por análise humana.
- A ressalva — o que a certidão não cobre. Obrigatória antes de qualquer card.

## 6. Próximo passo

Resolver **um** hCaptcha na etapa 1 com alvo nosso e parar na tela de conferência: isso revela o
endpoint e o corpo da pesquisa, mostra que dados a origem tem sobre o CNPJ e diz se há divergência
cadastral — tudo **sem emitir**. Custo: 1 solve de hCaptcha com proxy. Só depois, a emissão.

⚠️ Dois aprendizados de automação que já custaram execuções aqui:
1. **O host se chama `portal-certidao`**, então filtrar requisição por "certidao" na URL inteira
   casa todo POST do site — na primeira tentativa isso abortou as chamadas de boot e quebrou a
   página. Filtrar pelo *path*, e armar o gatilho só depois do clique.
2. **Começar pela rota de emissão não funciona**: ela vem com o documento travado.

## Log

- 2026-11-03 (2ª parte) — Fluxo real mapeado: são **duas telas**, e a porta é
  `/solicitacao-certidao`, com documento + **hCaptcha**; a de emissão é conferência e traz o
  documento `disabled`. **Corrige a leitura de que não haveria captcha** — ele é cobrado antes.
  Ressalva oficial sobre divergência cadastral capturada. Custo R$ 0,00.
- 2026-11-03 — Catálogo completo por GET público (4 naturezas, 10 tipos) e os dois formulários
  lidos campo a campo. PJ pede só CNPJ + razão social. Custo R$ 0,00.
- 2026-11-02 — Canal localizado e inventário de rotas extraído do bundle; hCaptcha identificado
  no bundle. Custo R$ 0,00.
