---
status: concluido
atualizado: 2026-10-01
owner: OficialData
tags: [provedor, tjms, eproc, processos]
---

> **Memória do tribunal:** [TJMS](README.md) reúne processos, certidões, próximos passos e lacunas. Este diretório mantém o contrato técnico e seu ledger.

# TJMS — eproc oficial

## Documentos neste diretório

- [Catálogo](eproc-catalogo.md): portais, fontes ativas e custo.
- [Smokes](eproc-smokes.md): ledger das medições e homologação (Fases 1 e 3, 2026-10-01).

## Contrato medido — ativo em produção desde 2026-10-01

Consulta pública eproc padrão, CNJ `8.12`, ação `externo_controlador.php?acao=processo_consulta_publica`,
mesmos campos do TJSC/TJMG (`txtNumProcesso`, `txtCpfCnpj` + `rdoTipo`, `txtStrOAB` = UF + 6 dígitos,
`txtStrParte`, `txtNumChave`). Ficha em `processo_seleciona_publica`, trilha com `eventos=true`. Charset
ISO-8859-1. O `EprocProvider` atual leu tudo sem mudança de parser — o que é por tribunal é o
transporte:

| grau | host da consulta | saída | captcha | teto da relação | ficha pelo `hash` |
|---|---|---|---|---|---|
| 1º | `eproc1g.tjms.jus.br` · app `eproc` | **residencial obrigatória** (datacenter `403` de 520 b do `awselb/2.0`, nos 3 nós do DNS) | **Turnstile** (sitekey `0x4AAAAAAB91ikjLkOP1zk-g`), sem imagem | 1.000 declarado | abre fora da sessão |
| 2º | **`eproc2g-download.tjms.jus.br`** · app `eproc` (o `eproc2g` responde `302` fixo para ele) | **residencial obrigatória** | imagem | não atingido | não medido |

TJMS também tem e-SAJ (`tjms_esaj_*`). No DJEN de 29/09–01/10, eproc = 354/354 `5…` e e-SAJ =
65/65 `0…`; nenhum `0…` no eproc (migração não observada). O 2º grau eproc começou em 2026
(sequencial ~260): INSS e BB dão vazio lá, mas número e OAB provam a busca.

Desfechos observados: relação, processo único (a origem vai direto à ficha), vazio com
`infraLabelTabelaNenhumRegistro` (`nao_encontrado`), captcha recusado no `txaInfraValidacao` (`retry`) e
formulário devolvido sem mensagem (`retry` — foi o host errado, nunca "nada consta").

Plano e decisão de roteamento (dois sistemas no mesmo tribunal): [spec](../../produtos/monitoramento-processos/eproc-expansao-2026-10.md). Motor: [eproc direto](../../produtos/monitoramento-processos/eproc-direto.md).

## Log

- 2026-10-01 — Fase 1: formulário, número, CPF/CNPJ, OAB, ficha, prazo e documento público medidos ([smokes](eproc-smokes.md)). Nenhuma classe, config ou gate criado.
- 2026-10-01 — Fase 2: fonte(s) registrada(s) com gate `false` e fora da vitrine; roteamento por número entre e-SAJ e eproc onde o tribunal tem os dois. Testes com HTML real. Falta a Fase 3 (homologar e ligar).

- 2026-10-01 — Fase 3: cinco fontes eproc TJAC/TJMS (1º/2º) e TJSE (1º) homologadas por número/CNPJ e ativadas a pedido do usuário; 27 testes/147 asserções, prazos extraídos, catálogo e roteamento conferidos. Cards e-SAJ/eproc separados; TJSE 2º segue fora. Gates no .env, caches recarregados e PIDs dos três workers renovados.
