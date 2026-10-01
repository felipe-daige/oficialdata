---
status: em-andamento
atualizado: 2026-10-01
owner: OficialData
tags: [provedor, tjac, eproc, processos]
---

# TJAC — eproc oficial

## Documentos neste diretório

- [Catálogo](catalogo.md): portais, fontes previstas e custo.
- [Smokes](smokes.md): ledger das medições (Fase 1, 2026-10-01).

## Contrato medido (Fase 1) — implementado na Fase 2, gate desligado

Consulta pública eproc padrão, CNJ `8.01`, ação `externo_controlador.php?acao=processo_consulta_publica`,
mesmos campos do TJSC/TJMG (`txtNumProcesso`, `txtCpfCnpj` + `rdoTipo`, `txtStrOAB` = UF + 6 dígitos,
`txtStrParte`, `txtNumChave`). Ficha em `processo_seleciona_publica`, trilha com `eventos=true`. Charset
ISO-8859-1. O `EprocProvider` atual leu tudo sem mudança de parser — o que é por tribunal é o
transporte:

| grau | host da consulta | saída | captcha | teto da relação | ficha pelo `hash` |
|---|---|---|---|---|---|
| 1º | `eproc1g.tjac.jus.br` · app `eproc` | direta (datacenter `200`) | imagem (`txtInfraCaptcha`, 2Captcha) | 1.000 declarado | abre fora da sessão |
| 2º | `eproc2g.tjac.jus.br` · app `eproc` | direta | imagem | não atingido (114 no BB) | não medido |

TJAC também tem e-SAJ (`tjac_esaj_*`) para o acervo legado. Sequencial `5…` nasce no eproc; `0…`
no eproc é processo **migrado do e-SAJ com o mesmo número** (11 de 324 na amostra DJEN). A frase de
migração no e-SAJ é *"Migração de Sistema Eletrônico … passará a tramitar no sistema eproc da Justiça
Estadual do Acre"* — 🔴 o `MigracaoDeSistema` atual não a reconhece (ver spec, Fase 1 item 7).

Desfechos observados: relação, processo único (a origem vai direto à ficha), vazio com
`infraLabelTabelaNenhumRegistro` (`nao_encontrado`), captcha recusado no `txaInfraValidacao` (`retry`) e
formulário devolvido sem mensagem (`retry` — foi o host errado, nunca "nada consta").

Plano e decisão de roteamento (dois sistemas no mesmo tribunal): [spec](../../produtos/monitoramento-processos/eproc-expansao-2026-10.md). Motor: [eproc direto](../../produtos/monitoramento-processos/eproc-direto.md).

## Log

- 2026-10-01 — Fase 1: formulário, número, CPF/CNPJ, OAB, ficha, prazo e documento público medidos ([smokes](smokes.md)). Nenhuma classe, config ou gate criado.
- 2026-10-01 — Fase 2: fonte(s) registrada(s) com gate `false` e fora da vitrine; roteamento por número entre e-SAJ e eproc onde o tribunal tem os dois. Testes com HTML real. Falta a Fase 3 (homologar e ligar).
