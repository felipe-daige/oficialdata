---
status: em-andamento
atualizado: 2026-09-28
owner: OficialData
tags: [stj, certidao, caminho-direto, custo-zero, http]
---

# STJ — certidão por caminho direto (HTTP, sem RPA)

## Contexto

`certidao_stj` sai pela InfoSimples (`tribunal/stj/certidao-negativa`). Ledger `provedor_custos`
2026-09-27: **30 chamadas (31/08–24/09), média R$ 0,187, máx R$ 0,20**, todas `200`. A certidão é
gratuita na origem. Faz parte da ordem (1) da escada nova de planos (memory `project_planos_vs_jusfy_2026_09`).

## Estado atual

- [x] Fase 0 — recon e viabilidade do IP de produção (2026-09-28), R$ 0
- [x] `StjCertidoesProvider` (`stj_certidoes`, HTTP, molde `TjdftCertidoesProvider`) + leitor
      `App\Services\Consultas\Stj\CertidaoStjDocumento` (texto pelo `CertidaoPdfParser`, PHP puro —
      a imagem de prod não tem `pdftotext`)
- [x] `CertidaoStjDiretaFonte` (`certidao_stj_direta`, preço da chave vendida) + par e ramo em
      `CaminhoDiretoResolver`
- [x] Registro: registry, `ProviderResolver`, `providers_gratuitos`, `providers.stj_certidoes`,
      rótulo/preço/grupo, órgão, esfera, presenter
- [x] Testes: `tests/Unit/Advocacia/CertidaoStjDiretaFonteTest.php` (16) e, pelo motor,
      `tests/Feature/Advocacia/CertidaoStjDiretaMotorTest.php` (2). Mutação do guard de documento
      divergente derruba 2
- [x] **NO AR em 2026-09-28**: `certidao_stj_direta` em `advocacia.fontes_publicas_liberadas`,
      `config:cache` em app/workers/scheduler, workers com PID novo. E2E do `worker-1`: certidão
      5206640 em 1,4 s (com as pausas); resolver e registry conferidos no `worker-2`
- [ ] 1ª consulta de cliente pelo `ProcessarConsultaJob` (conferir PDF em Meus Arquivos e card)

## Contrato medido (2026-09-28, IP `179.199.144.223`)

**Não é RPA.** `curl` puro emite. Sem captcha (o `recaptcha/api.js` é carregado, mas nenhum widget
nem campo o usa), sem login, Cloudflare na frente sem desafio.

1. `GET https://processo.stj.jus.br/processo/certidao/emitir` (pega cookies)
2. `POST` na mesma URL, `application/x-www-form-urlencoded`, Referer da própria página:

```
certidaoTipo=pessoajuridicaconstanadaconsta   # PF: pessoafisicaconstanadaconsta
classe=&num_processo=&num_registro=&certidaoEleitoralPublicaParteCPF=&parteNome=
parteCPF=<cpf ou vazio>&parteCNPJ=<cnpj ou vazio>   # com ou sem máscara, os dois passam
advogado.cpf=&certidaoProcessosEmTramite=TRUE&aplicacao=certidao&acao=emitir
```

🔴 **`parteCPF` e `parteNome` precisam ir no corpo, mesmo vazios.** Sem eles o servidor devolve o
formulário em branco, sem mensagem (medido: corpo mínimo falhou; com os dois vazios passou).

| Desfecho | Resposta |
|---|---|
| Emitiu | `200 application/pdf`, **~0,4 s**. Texto idêntico ao PDF que a InfoSimples entrega |
| Negativa | "certifica que NÃO CONSTAM PROCESSOS EM TRÂMITE em nome de:" |
| Positiva | "certifica CONSTAR, em nome de: … N processo(s), EM TRÂMITE, listado(s) a seguir:" (Petrobras: 575 processos, 13 páginas) |
| Documento que a Receita não acha (DV errado **ou** CNPJ inexistente com DV válido) | `200 text/html`, formulário de volta com `<input type="hidden" id="idMensagem_0" value="A consulta na receita federal pelo CNPJ '…' não retornou resultado!">` → `fatal`, sem cobrar, não vota no breaker (a origem falou) |
| HTML sem `idMensagem_*` | corpo incompleto / mudança deles → `retry` |

Campos do PDF: `Número da Certidão: 5206629` · `Código de Segurança: F6DC.7BDB.C166.72E` ·
`Data de geração: 28 de setembro de 2026, às 02:16:29` (rodapé: `gerada em 28/09/2026 02:16:29`) ·
"validade de noventa dias corridos" (da certidão; a revenda grava `data_validade` nula).

⚠️ O nome sai da Receita, consultada pelo **STJ** — nunca mandar nome do nosso cadastro.
⚠️ PF: o PDF traz **Nome da Mãe** (dado pessoal; mesmo documento da revenda).
⚠️ Cobre só processos **em trâmite** e só o STJ (observação "e" do próprio documento).

## Desenho

- Troca pelo `CaminhoDiretoResolver` (`certidao_stj` → `certidao_stj_direta`) com `pronta()` =
  URL configurada + liberação. **Saída de emergência sem deploy:** tirar a chave de
  `advocacia.fontes_publicas_liberadas` + `config:cache` + `queue:restart` — a revenda volta sozinha.
- Veredito pela frase ordenada ("certifica que NÃO CONSTAM PROCESSOS" × "certifica CONSTAR"); nada
  casou → INDETERMINADO. Documento certificado ≠ consultado → INDETERMINADO.
- `data_validade` = geração + 90 dias (o documento declara). A revenda gravava nula.
- Recusa com `idMensagem_*` → `fatal` com `origemRespondeu` (não cobra, não vota no breaker); HTML
  mudo ou erro de rede → `retry`.
- Fixtures: PDFs reais da negativa própria e da positiva da Petrobras em `tests/Fixtures/Stj/`; a PF
  é só texto, com nome, CPF e mãe trocados (o PDF real é de pessoa e não vai ao git).

## Pedidos reais (R$ 0)

Certidões 5206629 (PJ própria), 5206630 (Petrobras, positiva), 5206631 (PF autorizada
`08403652178`), mais duas negativas próprias nas medições de campo mínimo e sem máscara, e 5206640 no e2e do worker.

## Log

- 2026-09-28 — recon e viabilidade (HTTP puro); provider, fonte, resolver e testes; no ar.
