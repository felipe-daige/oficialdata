---
status: em-andamento
atualizado: 2026-12-18
owner: Felipe
tags: [provedor, directdata, smoke, ledger]
---

# Smokes pagos — Direct Data

Ledger **append-only** do que já foi provado com dinheiro. Linha nova ao fim, nunca reescrever
linha antiga: o valor deste arquivo é impedir que a mesma chamada seja paga duas vezes para
responder à mesma pergunta.

Não guardar aqui resposta bruta, CPF, nome, endereço ou telefone de alvo. O JSON cru vai para
arquivo fora do `docs/` (`--dump`), e o que sobe para cá é o **fato observado**.

## Como rodar sem desperdiçar saldo

```bash
# 1. A saída vai para arquivo ANTES de a chamada acontecer — reler é grátis, repetir cobra.
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 \
  php artisan consulta:smoke-fonte protestos --cnpj=<alvo> --force \
  --dump=/tmp/protestos-<alvo>.json > /tmp/protestos-<alvo>.txt 2>&1
```

O comando **não cobra saldo do cliente e não persiste** — mas consome a conta Direct Data.
`consulta:smoke-fonte` respeita a allowlist `CONSULTAS_DIRECTDATA_TESTE_CNPJS` /
`CONSULTAS_DIRECTDATA_TESTE_CPFS`: com ela preenchida, documento fora da lista é bloqueado **antes**
da chamada.

## Perguntas em aberto que só o smoke responde

| # | Pergunta | Por que importa | Estado |
|---|---|---|---|
| 1 | Nada consta volta `404` ou `200`? | Decide se o veredito vem do corpo ou do HTTP | ✅ **`200` com `constamProtestos: false`** (`ProtestosOnline`, 2026-08-27). O ramo `404` não é exercido por esta API |
| 2 | **`404` (nada consta) é billable?** | O envelope não tem campo de cobrança — `billableDe()` assume faturado só no `200`. Se `404` cobrar, alvo sem patrimônio custa igual a alvo com patrimônio | 🟡 **Segue aberta, mas mudou de peso.** Em `ProtestosOnline` o alvo limpo devolve `200` — logo **cobra**, e a suposição está certa para ela. A pergunta permanece para as APIs que usam `404` de verdade (veiculares, `Obito`) |
| 3 | Reler por `consultaUid` (`GET /api/Historico`) é grátis? | Se for, resgate e reprocessamento deixam de custar chamada nova — muda o desenho do retry e do assíncrono (`201`/`202`) | 🔴 **Aberta.** Custa 1 chamada para descobrir, e o `consultaUid` de uma consulta já paga serve de cobaia |
| 4 | Periodicidade da base de `HistoricoVeiculosNacional` | A irmã `Frotas` admite ser anual; base velha não sustenta penhora | 🔴 Aberta — 1 chamada |
| 5 | Cobertura por UF de `ConsultaVeicularEstadual` | Vender UF não coberta é cobrar por INDISPONÍVEL | 🔴 Aberta — 1 chamada por UF de teste |
| 6 | **`GERARCOMPROVANTE` custa a metade do preço da consulta?** | Muda a conta de toda fonte em que a gente quiser vender PROVA, não só descoberta: se o PDF sai por +50%, "consulta + comprovante" vira um preço que dá para anunciar | 🟡 **Não confirmado em fonte nenhuma que eu possa ler.** O OpenAPI descreve o parâmetro (`Desabilitar`/`Habilitar`, default `Desabilitar`) e **não diz preço**; o catálogo comercial não cita comprovante; o site público também não. **Só o painel autenticado responde** — ao abrir, colar a página aqui |

## Ledger

| Data | Endpoint | Alvo | HTTP | Entrega observada | Custo |
|---|---|---|---|---|---|
| 2026-08-27 | `ProtestosOnline` | PJ do acervo com protesto **já conhecido** (CENPROT-SP, 30/07) | `200` | **4 títulos em 3 municípios de SP, R$ 30.841,31.** `constamProtestos: true`, `observacoes: "A entidade possui protestos"`. Contrato bate campo a campo com o OpenAPI. `urlComprovante: null`. 1.860 ms | tabela R$ 3,50 |
| 2026-08-27 | `ProtestosOnline` | CPF limpo indicado pelo operador | `200` | **Nada consta pelo CORPO, não pelo HTTP**: `constamProtestos: false`, `numeroTotalProtestos: 0`, `protestos: []`, `observacoes: "Nao constam protestos"`. 844 ms | tabela R$ 3,50 |

**Total gasto: ≈ R$ 7,00 · 2 chamadas · 0 desperdiçadas.** As duas foram suficientes para ligar a
fonte em produção no mesmo dia.

### ⚠️ `ProtestosOnline` não tem comprovante a preço nenhum

Conferido no OpenAPI em 2026-08-27: os **únicos** parâmetros do endpoint são `CNPJ` e `CPF`. Ele não
aceita `GERARCOMPROVANTE` — e o summary do próprio spec diz, literalmente, *"Obs: esta consulta não
possui comprovante"*. Idem para o irmão `ProtestosSP`. **58 dos 146** endpoints aceitam o parâmetro;
estes dois não estão entre eles.

Por isso o comprovante desta fonte é NOSSO (`FonteSemComprovanteDaOrigem`), com a tabela do que a
origem devolveu e a procedência impressa. Não há decisão de preço a tomar aqui: não existe PDF da
origem para comprar. A pergunta do preço (linha 6 acima) vale para as OUTRAS fontes da Direct Data.

### O que as duas chamadas ensinaram

1. **Nada consta é `200`, não `404`.** O veredito vem do corpo. O mapa `STATUS_POR_HTTP` continua
   correto, mas o ramo `404 => nao_encontrado` **não é exercido por esta API** — quem depende dele
   são as outras (veiculares, `Obito`), e lá a pergunta de cobrança segue aberta.
2. **O contrato do OpenAPI é fiel.** Nenhum campo a mais, nenhum a menos, em nenhum dos 4 níveis.
   Isso dá crédito ao spec para as próximas fontes: dá para escrever a `Fonte` inteira antes de
   pagar, e usar o smoke só para confirmar.
3. **Formato:** data `dd/mm/aaaa` e valor **já formatado** (`"R$ 30.841,31"`), diferente da
   InfoSimples, que manda float. Guardamos a string como veio.
4. **A origem não devolve o NOME do cartório** — só `cidade` + `codigoCidade` (IBGE). "Onde
   protestar" é o município. Quem precisa do cartório nominal em SP usa `cenprot_sp_protestos`.
5. **`titulos[].documento` é o documento do ALVO**, repetido em cada título — não é o número do
   título. Descartado no parser: repetiria o mesmo CNPJ em toda linha do card.
6. **Cobertura maior que a do CENPROT-SP no mesmo alvo:** 4 títulos aqui contra 3 lá, em julho.
   Dois protestos novos (24/07 e 17/08/2026) entraram desde então — a base está viva e atual.

⚠️ Os testes (`ProtestosNacionalFonteTest`) foram **corrigidos contra estes dumps**. Os de
`DirectDataTest.php` (vínculos societários) seguem sintéticos — e **está certo assim por enquanto**:

> **Por que `vinculos_societarios` NÃO tem smoke marcado como pendência.** A fonte está desligada e
> não vende; medir agora é pagar antes de precisar. A pergunta que ela responde — em que empresas o
> alvo é sócio — já é respondida de graça por `participacao_societaria` (dump da RFB, competência
> mensal). O que só ela tem é `historicos[].dataInicio`/`dataFim`, a data de ENTRADA e SAÍDA do
> sócio, que vale dinheiro quando (e se) rastrear fraude à execução virar produto.
>
> Quando esse dia chegar, o smoke tem de usar **alvo com ex-sócio conhecido**. Quadro societário
> parado devolve `historicos` vazio e os R$ 1,84 não provam nada — é a mesma armadilha de "alvo
> limpo não prova fonte de lista" ([[project-tce-sp-tipo-certidao-invertido]]).
>
> E o item 1 desta lista (o `404` billable) **não é bloqueio para ela**: ninguém está vendendo
> nenhuma API que use `404` hoje.

---

## 2026-11-08 — `GERARCOMPROVANTE`: o flag gera o documento e NÃO dá para pedir depois

Autorizado pelo Felipe na conversa (saldo de ~R$ 40 na conta deles). **Duas** chamadas à
`TSTCertidaoNegativaDebitosTrabalhistas` (catálogo V5.8: R$ 0,36), alvo o **CNPJ próprio**, uma com
`GERARCOMPROVANTE=Desabilitar` e outra com `Habilitar`, para isolar o preço do PDF — a pergunta
aberta nº 6 desta página.

| # | Chamada | HTTP | Tempo | `urlComprovante` |
|---|---|---|---|---|
| 1 | `GERARCOMPROVANTE=Desabilitar`, uid `direct-3b59559a…c161dd`, 22:33:46 | `200` | 4.071 ms | `null` |
| 2 | `GERARCOMPROVANTE=Habilitar`, uid `direct-dfef7c2c…045f1222`, 22:33:52 | `200` | 3.564 ms | `/api/Historico?ConsultaUid=…&Extensao=pdf` |

Fatos observados:

1. 🔴 **O flag é a única porta do documento, e ela fecha.** `/api/Historico` com `Extensao=pdf`
   devolve `200` + `application/pdf` (85.912 bytes) para a chamada #2 e **`404` para a #1**. Pedir o
   PDF depois de consultar sem o flag é impossível — tem de consultar (e pagar) de novo. É o mesmo
   desenho que a nossa API adotou em 08/11: sem o parâmetro, não arquiva nada.
2. **`Extensao=json` no `Historico` funciona nas duas** (`200`, 609 bytes), e é releitura grátis —
   equivalente do nosso `GET /v1/consultas/{protocolo}/documento`.
3. ⚠️ **O "comprovante oficial" é RENDER DELES, não o PDF da origem.** `Producer: OpenPDF 2.4.0`,
   gerado no mesmo segundo da chamada. Reproduz o texto da CNDT com nº de certidão, expedição,
   validade de 180 dias e a instrução de conferir autenticidade no portal do TST — mas não é o
   arquivo que o TST emite. Nós arquivamos o PDF da própria origem; é diferença a favor nossa.
4. **Cada chamada emite certidão NOVA na origem:** nº `94523480/2026` na #1 e `94523485/2026` na #2,
   expedições 6 segundos apart. Não há cache de certidão do lado deles.
5. **`metaDados` não tem campo de custo** (confirmado nos dois retornos), e não existe endpoint de
   saldo/consumo nos 160 do spec. **O preço do comprovante só sai no extrato do painel** — as duas
   `consultaUid` acima isolam a comparação: mesma consulta, mesmo alvo, 6 s de diferença.

**Pergunta nº 6 segue aberta no valor**, mas deixou de ser bloqueio: o catálogo V5.8 (30/10/2026)
não cita comprovante em 3.965 linhas, e a InfoSimples entrega `site_receipts[]` incluso. Para
precificar a nossa API, o comparável é o **total** da chamada com documento, não a linha do PDF.

## 2026-12-18 — Consultas por placa

Uma tentativa por serviço via DirectDataProvider, mesma placa. ConsultaVeicularEstadual ficou sem resposta HTTP em 60 s. ConsultaVeicularFipe e ConsultaVeicular responderam HTTP 500 com “Falha Ao Realizar Consulta”. Nenhum dado veicular confirmado. Cobrança não verificada. Falhas inconclusivas para cobertura por UF.
