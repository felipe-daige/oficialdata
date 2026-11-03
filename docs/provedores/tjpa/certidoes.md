---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [judicial, tribunal, tjpa, certidao, contrato]
---

# TJPA — portal de certidões: o que a origem faz, medido

[Visão geral](README.md) · [Fontes](fontes.md) · [Estados](../tribunais/estados.md)

> **Medido em 02/11/2026 por leitura (Chrome honesto + bundle da SPA). Custo R$ 0,00, nenhuma
> emissão.** Contrato de transporte e inventário, não prova de emissão.

## 1. A revenda vê um pedaço pequeno da origem

A InfoSimples revende `tribunal/tjpa/cert-criminal` e a doc pública dela descreve **só criminal,
só PF**, exigindo `rg` + `orgao_emissor_rg` + `uf_emissor_rg` + `nome_mae` + `endereco` — campos que
não derivam do documento e quase nunca estão no cadastro, o que faria a fonte sumir para quase todo
CPF. É o caso clássico do §2.1 de
[`certidoes-distribuicao-nacional.md`](../../verticais/advocacia/certidoes-distribuicao-nacional.md):
**ausência de slug é ausência de revenda, não de origem.**

## 2. O canal real

`https://portal-certidao.tjpa.jus.br/` — SPA Angular, **200 em 0,37 s**, sem login na entrada.
Localizado a partir do portal institucional (`www.tjpa.jus.br/PortalExterno/`, que é JS e não
expõe o link no HTML estático — foi preciso renderizar).

### Rotas extraídas do bundle

| Rota | O que indica |
|---|---|
| `/emissao-certidao` | emissão PF |
| **`/emissao-certidaoCnpj`** | **emissão PJ — a origem atende pessoa jurídica** |
| `/certidao-civel-interno` | cível |
| `/certidao-criminal-interno` | criminal |
| `/certidao-eleitoral-interno` | eleitoral |
| `/certidao-infracional-interno` | infracional |
| `/certidao-advogado-interno` | do advogado (fora do dossiê) |
| **`/certidao-positiva-e-negativa`** | 🟢 **a origem emite a POSITIVA**, não só a negativa |
| `/verificar-autenticidade`, `/confirmar-autenticidade` | conferência |
| `/solicitacao-certidao`, `/acompanhar-analise`, `/documentos-analise` | trilha assíncrona de análise |

Isso confirma, pela própria origem, as três afirmações que o levantamento nacional fazia sobre o
PA e ninguém tinha verificado: **cível e criminal, PF e PJ, e emite a positiva.**

## 3. O captcha é hCaptcha — e já o vencemos neste projeto

Sitekey no bundle: `249c0bf6-bf70-4726-9b98-c4b83a30561e`.

🟢 É o mesmo tipo que a **JUCER** já resolve em produção (`jucer:smoke-login`, hCaptcha vencido na
própria aba). 🔴 Lembrar a cicatriz do CJE/TJRJ: o CapSolver só resolve hCaptcha **com proxy**, e o
token nasce amarrado ao IP — o robô tem de sair pelo MESMO proxy
([[project-captcha-corrida-nao-cascata]]).

## 4. O que ainda NÃO se sabe

- Corpo de cada POST e os endpoints de API por trás das rotas (o bundle não expôs `/api/*`;
  localizar com o Chrome aberto na tela de emissão).
- Se cobra, e qual a granularidade (estadual ou por comarca).
- Prazo: a presença de `/acompanhar-analise` sugere que **parte** das modalidades é assíncrona.
- O que a certidão NÃO cobre — ressalva obrigatória antes de qualquer card.

## 5. Próximo passo

Abrir `/emissao-certidaoCnpj` no Chrome honesto e capturar a requisição que a tela monta, como foi
feito no TJPE. R$ 0,00 de solver enquanto não houver emissão.

## Log

- 2026-11-02 — Canal localizado e inventário de rotas extraído do bundle. Confirmado pela origem:
  PF e PJ, cível/criminal/eleitoral/infracional, e emissão da positiva. hCaptcha identificado com
  sitekey. Custo R$ 0,00, sem emissão.
