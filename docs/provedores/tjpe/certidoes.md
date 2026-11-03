---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [judicial, tribunal, tjpe, certidao, contrato]
---

# TJPE — Certidões Unificadas: contrato medido

[Visão geral](README.md) · [Fontes](fontes.md) · [Estados](../tribunais/estados.md)

> **Medido em 02/11/2026 por leitura (GET público + bundle da SPA). Custo: R$ 0,00.**
> **Nenhuma emissão foi feita.** Nada aqui é prova de emissão: é contrato de transporte.
> O que o PDF traz, o que ele cobre e o que ele recusa só se sabe no primeiro ato autorizado.

## 1. Por que isto importa

A InfoSimples **não tem nenhum slug de PE** entre os 810 do catálogo — nem certidão, nem processo.
Pela regra já registrada em [`certidoes-distribuicao-nacional.md`](../../verticais/advocacia/certidoes-distribuicao-nacional.md)
§2.1, *ausência de slug é ausência de revenda, não de origem*: medida a origem, Pernambuco é a
praça mais rica dos seis estados abertos nesta frente.

## 2. O canal

`https://certidoesunificadas.app.tjpe.jus.br/` — SPA **Angular**, backend **JHipster/Spring Boot**,
`BaseUrl` vazia (API na mesma origem). **Sem login, sem certificado, sem gov.br.** Respondeu em
0,15–0,20 s em todas as leituras.

O portal institucional ([`portal.tjpe.jus.br/certidoes`](https://portal.tjpe.jus.br/certidoes))
remete a este app para as certidões estaduais, de processos **físicos e eletrônicos (PJe)**,
de **1º ou 2º grau**.

## 3. Endpoints de emissão — 12, extraídos do bundle

Todos `POST`, sob `/v1/publico/certidao/`:

| Endpoint | Pessoa | Grau | Observação |
|---|---|---|---|
| `emitir-certidao-civel-1g-pf` | PF | 1º | |
| `emitir-certidao-civel-1g-pj` | PJ | 1º | |
| `emitir-certidao-civel-2g-pf` | PF | 2º | |
| `emitir-certidao-civel-2g-pj` | PJ | 2º | |
| `emitir-certidao-civel-licitacao-1g-pj` | PJ | 1º | recorte de falência/licitação |
| `emitir-certidao-civel-licitacao-2g-pj` | PJ | 2º | |
| `emitir-certidao-criminal-pf` | PF | — | grau não declarado no endpoint |
| `emitir-certidao-criminal-pj` | PJ | — | |
| `emitir-certidao-fins-eleitorais` | PF | — | leva `dataNascimento` |
| `emitir-certidao-declaratoria` | — | — | a conferir |
| `emitir-certidao-patrocinio` | advogado | — | fora do dossiê (é do advogado, não da parte) |
| `emitir-certidao-agravo-advogado` | advogado | — | idem |

⚠️ **Oito são vendáveis** (as 4 cíveis por grau/pessoa, as 2 de licitação PJ, as 2 criminais).
As duas de advogado endereçam o profissional, não a parte, e não entram no dossiê.
A declaratória e a eleitoral ficam a conferir antes de prometer.

Conferência: `GET /v1/publico/certidao/validar-certidao?numeroCertidao={n}&numeroAutenticidade={a}`.

Auxiliar: `GET /v1/publico/naturezas` → medido 02/11, 200 em 0,18 s:
`[{1,"TODAS"},{2,"CIVEIS"},{3,"EXECUCAO FISCAL"},{4,"EXECUCAO EXTRAJUDICIAL"}]`.

Os endpoints PF/PJ que geram o PDF ficam em `api/v1/certidao-1g-pf/gerar-pdf` e
`api/v1/certidao-pj/gerar-pdf` (`GET`, e há `DELETE` do mesmo caminho).

## 4. O captcha — próprio, de imagem, com canal de áudio

Três chamadas, todas sob `/v1/publico/captcha/`:

1. `POST /solicitar` → `{captchaId, imageBase64, expirationTime}`.
   Medido 02/11: 200 em 0,15 s, PNG **160×50** de ~5,4 KB, **6 caracteres alfanuméricos** com ruído
   cinza leve, validade de ~5 minutos. A própria SPA o recarrega a cada 300 s.
2. `GET /audio?captchaId={id}` → `{audioBase64}` — canal de acessibilidade.
3. `POST /validar` com `{captchaId, userAnswer}` → `{success}`.

A validação **precede** a emissão e devolve o token: o `POST` de emissão leva o cabeçalho
**`Captcha-Token: {token}`**, e todas as chamadas levam **`Client-Origin: WEB`**.

🟢 **Economia esperada: a do TJAL/TJMS.** Captcha de imagem próprio, 6 caracteres, é a classe que
o solver resolve por ~R$ 0,01 (`saj_certidoes.custo_captcha`) — não é hCaptcha nem reCAPTCHA
Enterprise. Não há provedor no meio: o ciclo custa o token do solver.

## 4-bis. Confirmado contra a origem em 02/11/2026 (rodada 2)

O ciclo inteiro foi executado em alvo nosso e **funciona**: captcha → token → emissão em
**0,93 s**, `http=200` nas quatro chamadas. Corpo do PJ de 1º grau:

```json
{ "cnpj": "<14 dígitos>", "razaoSocial": "<trim, min 4>", "natureza": {"id": <1..4>} }
```
`inscricaoEstadual` opcional e omitida quando vazia; o `isento` do formulário é controle de tela e
não vai no corpo. Resposta: `{"emitida": bool, "conteudo": …}`.

O PF de 1º grau exige `nomeCompleto`, `cpf`, **`nomeMae`** e **`dataNascimento`** — obrigatórios
que não derivam do documento. É o mesmo limite do `tjpa/cert-criminal`, e restringe o caminho PF.

🔴 **O desfecho medido foi `{"emitida": false}` nas três naturezas testadas**, em 17 bytes e sem
código de motivo, e a tela do portal diz que só emite quando o resultado é "NADA CONSTA" ou
"NADA CONSTA - EM TRAMITAÇÃO". Logo: não há documento (nível A fora) e não há como separar
recusa-por-processo de recusa-por-erro (nível B fora, pela trava do §5). **PE não entra enquanto
isso não for resolvido.** Provas e hipóteses em [smokes.md](smokes.md).

⚠️ **O CapSolver acerta ~1 em 3 neste captcha** (8 solves → 3 tokens): o ciclo custa ~R$ 0,015,
não R$ 0,005. Não cravar R$ 0,01 no catálogo sem remedir.

## 5. O que ainda NÃO se sabe — não prometer antes de medir

- 🔴 **O que `emitida: false` mede.** Falta o smoke de 3 alvos do §5 — alvo limpo, alvo com
  processo conhecido, documento inexistente de DV válido. É a pergunta que decide a fonte.
- **Corpo dos demais endpoints.** Só o cível 1º grau PF/PJ foi lido campo a campo.
- **Se cobra.** Nada no portal menciona custas, mas isso não é medição.
- **Granularidade.** Se é estadual ou por comarca — o PE aparece como *estadual* no levantamento
  nacional, e isso precisa ser confirmado na resposta real.
- **Polo e homonímia.** Se cobre só o polo passivo e se a busca é por nome ou por documento.
- **Se emite a positiva** ou só a negativa (define se a fonte entra em nível A ou B).
- **Ressalva do documento** — nenhuma certidão entra na vitrine sem ela.

## 6. Próximo passo

~~Uma emissão autorizada em alvo nosso resolve de uma vez o corpo do `POST`, o custo, a
granularidade e a ressalva.~~ **Feito em 02/11 (rodada 2):** o corpo e o custo saíram; a
granularidade e a ressalva **não**, porque o alvo não recebeu documento.

🔴 **Falta um cabeçalho, e é por isso que PE está INCONCLUSIVO — não reprovado.**

O smoke de alvos da rodada 3 deu `{"emitida":false}` idêntico para o alvo limpo e para um
litigante permanente, o que *pareceu* reprovar a fonte. A rodada 4, no Chrome honesto, mostrou que
a SPA manda **`x-xsrf-token`** (CSRF do Spring, vindo do cookie `XSRF-TOKEN` do primeiro GET) em
todo POST — e **nenhuma das nossas 8 emissões o enviou**. A recusa pode ser da origem contra o
alvo, ou da origem contra a nossa chamada sem CSRF. As duas explicam o mesmo corpo de 17 bytes.

Próximo passo, nesta ordem:

1. Repetir **uma** emissão carregando cookie jar + `x-xsrf-token` colhidos de um GET da página.
   Se virar `true` no alvo limpo, a fonte existe e o smoke de alvos recomeça do zero.
2. Só então refazer o smoke de 3 alvos do §5.

O corpo e o captcha já estão resolvidos; o que falta é sessão, não parâmetro.

## Log

- 2026-11-02 (rodada 4) — Chrome honesto achou o `x-xsrf-token` que a SPA manda em todo POST e que
  nenhuma chamada nossa enviou. **Anula o veredito da rodada 3**: PE volta a INCONCLUSIVO. Ressalva
  oficial do portal capturada em texto literal. ~R$ 0,01.
- 2026-11-02 (rodada 3) — Smoke de alvos do §5 com a COMPESA como litigante: alvo limpo e
  litigante indistinguíveis em 8 emissões — leitura depois **anulada** pela rodada 4. ~R$ 0,08.
- 2026-11-02 (rodada 2) — Ciclo de emissão executado em alvo nosso: funciona em 0,93 s, mas
  devolveu `{"emitida": false}` nas três naturezas, sem motivo. Corpo do POST e limite do caminho
  PF confirmados; fonte NÃO promovida. ~R$ 0,05 de solver, nada de provedor.
- 2026-11-02 — Canal localizado e contrato de transporte medido por leitura (12 endpoints de
  emissão, 3 do captcha, 1 de validação, 1 de naturezas). Custo R$ 0,00, nenhuma emissão, nenhum
  dado de terceiro consultado. Ledger: [smokes](smokes.md).
