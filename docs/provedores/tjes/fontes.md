---
status: pendente
atualizado: 2026-11-05
owner: OficialData
tags: [judicial, tribunal, tjes]
---

# TJES — inventário de fontes

[Visão geral](README.md) · [Smokes](smokes.md)

## Fontes verificadas no código e runtime

**Nenhuma.** Conferido em 05/11/2026: não existe classe `Fonte` para `8.08` em
`app/Services/Consultas/Fontes/`, nem chave de ES em `config/advocacia.php`, nem UF `ES` em
`config/relatorios.php` (`tj`, `certidoes_dossie`, `certidoes_dossie_regionais`). O único vestígio
do ES no código é o mapa `TribunalCnj` (`8.08` → TJES) e a ficha institucional em `config/orgaos.php`.

Efeito no produto: o **dossiê judicial** não pinta nada em ES. `DossieJudicial::catalogo()` devolve
zero fonte com UF `ES` para PF e para PJ; um pedido de classe `varredura` restrito a ES morre em
"Nenhuma fonte aplicável nesta seleção". Só as nacionais alcançam o estado (certidões CJF — cuja
folha do TRF2 cobre ES e RJ —, MPF, MPT, STJ e CNDT).

## O que já está pronto para virar fonte

Transporte e contrato da **certidão negativa** estão medidos (ver [README](README.md) e
[smokes](smokes.md)): gratuita, sem captcha, PF e PJ, dois graus, PDF gerado por nós.
Falta o trabalho de software, nesta ordem:

1. Rota no nó RPA (o `rpa-1` já tem a ponte `proxy-local.js` desde 05/11) exigindo **Chrome honesto
   + saída residencial** — nenhuma das duas metades resolve sozinha.
2. Classe(s) `Fonte` de certidão por grau, com preço, limite ("só negativa; recusa por homonímia") e
   natureza; `ES` entra em `relatorios.certidoes_dossie` no mesmo commit.
3. Para **varredura processual**, nada no TJES serve: a descoberta por documento no ES estadual mora
   no PDPJ/JUSBR com login gov.br. Medir lá antes de prometer qualquer cobertura.

Fontes nacionais não são automaticamente homologação local.
