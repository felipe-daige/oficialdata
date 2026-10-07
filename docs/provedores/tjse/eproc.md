---
status: concluido
atualizado: 2026-10-01
owner: OficialData
tags: [provedor, tjse, eproc, processos]
---

> **Memória do tribunal:** [TJSE](README.md) reúne processos, certidões, próximos passos e lacunas. Este diretório mantém o contrato técnico e seu ledger.

# TJSE — eproc oficial

## Documentos neste diretório

- [Catálogo](eproc-catalogo.md): portais, fontes ativas e custo.
- [Smokes](eproc-smokes.md): ledger das medições e homologação (Fases 1 e 3, 2026-10-01).

## Contrato medido — ativo em produção desde 2026-10-01

Consulta pública eproc padrão, CNJ `8.25`, ação `externo_controlador.php?acao=processo_consulta_publica`,
mesmos campos do TJSC/TJMG (`txtNumProcesso`, `txtCpfCnpj` + `rdoTipo`, `txtStrOAB` = UF + 6 dígitos,
`txtStrParte`, `txtNumChave`). Ficha em `processo_seleciona_publica`, trilha com `eventos=true`. Charset
ISO-8859-1. O `EprocProvider` atual leu tudo sem mudança de parser — o que é por tribunal é o
transporte:

| grau | host da consulta | saída | captcha | teto da relação | ficha pelo `hash` |
|---|---|---|---|---|---|
| 1º | **`eproc1g-down.tjse.jus.br`** · app `eproc` (o `eproc1g` responde `302` fixo para ele) | **residencial obrigatória** (datacenter `405` = `x-amzn-waf-action: captcha`) | **Turnstile** (sitekey `0x4AAAAAAB769VQFAgGcFsNk`) | 1.000 declarado | 🔴 **não abre** — devolve o formulário (`ficha_exige_sessao`) |
| 2º | `eproc2g-down.tjse.jus.br` (`302` fixo) | residencial | Turnstile | — | — |

🔴 **2º grau do TJSE não tem acervo no eproc:** vazio para INSS, BB e OAB `SE008398` (1.000+ no 1º);
no DJEN de setembro as 38 publicações de 2º grau são do sistema próprio (`www.tjse.jus.br`, `0…`).
Não implementar o 2º grau. Sem e-SAJ no TJSE: eproc 1º tem `0…` nativos de 2026 (turmas recursais).

Desfechos observados: relação, processo único (a origem vai direto à ficha), vazio com
`infraLabelTabelaNenhumRegistro` (`nao_encontrado`), captcha recusado no `txaInfraValidacao` (`retry`) e
formulário devolvido sem mensagem (`retry` — foi o host errado, nunca "nada consta").

Plano e decisão de roteamento (dois sistemas no mesmo tribunal): [spec](../../produtos/monitoramento-processos/eproc-expansao-2026-10.md). Motor: [eproc direto](../../produtos/monitoramento-processos/eproc-direto.md).

## Log

- 2026-10-01 — Fase 1: formulário, número, CPF/CNPJ, OAB, ficha, prazo e documento público medidos ([smokes](eproc-smokes.md)). Nenhuma classe, config ou gate criado.
- 2026-10-01 — Fase 2: fonte(s) registrada(s) com gate `false` e fora da vitrine; roteamento por número entre e-SAJ e eproc onde o tribunal tem os dois. Testes com HTML real. Falta a Fase 3 (homologar e ligar).

- 2026-10-01 — Fase 3: cinco fontes eproc TJAC/TJMS (1º/2º) e TJSE (1º) homologadas por número/CNPJ e ativadas a pedido do usuário; 27 testes/147 asserções, prazos extraídos, catálogo e roteamento conferidos. Cards e-SAJ/eproc separados; TJSE 2º segue fora. Gates no .env, caches recarregados e PIDs dos três workers renovados.
