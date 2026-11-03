---
status: em-andamento
atualizado: 2026-11-03
owner: OficialData
tags: [provedor, evidencias, tjpa]
---

# TJPA — provas e smokes

[Visão geral](README.md) · [Contrato](certidoes.md)

Ledger append-only. Acrescentar, sem reescrever entradas anteriores: data, operação e escopo,
resultado, custo de origem/solver e limitações.

## 2026-11-03 — emissão real autorizada, alvo nosso (1 chamada)

Autorizada por Felipe. Alvo: **CNPJ da casa**, PJ, natureza Cível, tipo `idTipoCertidao 4`
(distribuição de falência e recuperação judicial). Chrome honesto com stub de `window.hcaptcha`.

| Etapa | Resultado |
|---|---|
| `GET protocolo/validar-criacao?nrDocSolicitante=…&idTipoCertidao=4` | 200 · `{"bloqueado":false,"idProtocolo":null}` |
| `POST portalcertidao/certidaoCivel` | 200 · `{"idSolicitacao":487297,"erro":1.0,"mensagem":"Processo(s) encontrado(s). A solicitação para este tipo de certidão passará por análise."}` |
| Tela seguinte | `/informacao-analise` — "Certidão não pode ser gerada automaticamente", prazo **5 dias úteis**, botão "Protocolar Solicitação" |

**Custo: R$ 0,00 de origem e R$ 0,00 de solver NA EMISSÃO** (~R$ 0,02 foram do hCaptcha da etapa 1,
que é barreira de tela). Nenhum documento gerado, nenhuma custa cobrada.

🟢 **A emissão não carrega captcha.** Cabeçalhos registrados: `content-type`, `accept`, `origin`,
`referer`, `user-agent`, `sec-ch-ua*` e um `cookie` de sessão. Nada mais.

🟢 **A origem distingue o desfecho, com mensagem textual** — ao contrário do TJPE, que devolve
`{"emitida":false}` em 17 bytes sem motivo. É o que torna o nível B viável aqui.

⚠️ Não se conclua que a casa tem processo no Pará: o tribunal não valida a razão social contra a
Receita (ela é digitada e viaja no corpo), então o casamento pode ser **nominal**, e
`F. D. D. SERVICOS LTDA` é nome genérico — mesmo risco de homonímia medido no TJRS.

Limitações: **não** prova o nível A (não saiu documento, porque o alvo caiu em "processo
encontrado"), não prova a ressalva do PDF nem a granularidade. **"Protocolar Solicitação" NÃO foi
clicado** — protocolar é ato, e a autorização era de uma emissão.

## 2026-11-02/03 — leitura e mapeamento (R$ 0,00 de origem)

Canal localizado, catálogo por GET público (4 naturezas, 10 tipos), os dois formulários campo a
campo, 33 endpoints da API, fluxo de duas telas e o portão de captcha provado em
`dadosusuario/validar-hcaptcha`. Detalhe em [certidoes.md](certidoes.md). Nenhuma emissão.
