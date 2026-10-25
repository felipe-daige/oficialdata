---
status: em-andamento
atualizado: 2026-10-25
owner: OficialData
tags: [judicial, tribunal, trf1, pje]
---

# TRF1 — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Federal**. Recorte territorial para organizar o trabalho: **AC, AP, AM, BA, DF, GO, MA, MT, PA, PI, RO, RR, TO**.

## Onde retomar

**S4 da frente Mato Grosso (2026-10-16).** `trf1_pje_processos` — consulta pública do PJe 1.x, 1º e
2º grau, card único: busca por CPF/CNPJ com partição por data de autuação contra o teto de 30, ficha
e monitoramento por número (os dois graus). Prova técnica, validação pela plataforma e prova pelo
produto (lote #986) feitas — ver [smokes](smokes.md). **À venda desde 16/10/2026** (janela de admin
e abertura no mesmo dia, com OK do Felipe). Monitoramento por número acompanha o processo entre os
graus. **Próximo passo:** carteira por OAB; re-prova do 1º grau grande de madrugada (registro).

Limites declarados: só o PJe (autos físicos ficam no processual legado, só por número); parte com
mais de 30 processos num mesmo dia sai parcial; de dia, parte muito grande no 1º grau pode estourar
o tempo da origem ("Falha na transação") — vira período pendente/retry, nunca ausência. Carteira por
OAB: o filtro responde (ver contrato), ainda não implementada.

## Documentos neste diretório

- [Contrato do PJe 1.x](pje-consulta-publica.md): transporte, busca, teto, partição, ficha.
- [Smokes](smokes.md): ledger das provas (R$ 0).
- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- [Catálogo operacional](catalogo-operacional.md): chave, provider, `pronta()` e vitrine.

## Contratos, provas e contexto

- Certidão do TRF1: Unificada do CJF (`certidao_trf`), em `docs/provedores/cjf/`.
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [x] Conferir sistemas e graus: PJe 1º e 2º grau medidos; processual legado (autos físicos) fora, só por número.
- [ ] Homologar as buscas: número ✅ (1º e 2º grau), CPF ✅ (controle positivo), CNPJ grande — ver smokes; OAB medida, não implementada.
- [x] Certidões: cobertas pelo CJF.
- [x] Janela de admin e prova pelo produto (lote #986).
- [x] Abertura ao cliente com OK (16/10/2026).

## Canário de entrada

Alvos `http_trf1_1g` e `http_trf1_2g` no vigia compartilhado (`rpa:canario-publico` +
`JuntasSessaoVigia`, a cada 10 min; alvo saudável relido a cada 6 h). Só o GET IPv4 de
`ConsultaPublica/listView.seam` em cada grau, sem POST, alvo ou solver: exige `form#fPP`, o campo de
documento, o `ViewState` e o `executarReCaptcha` com `if (false)`. CAPTCHA religado ou formulário
mudado = `CONTRATO_ALTERADO`. Formulário aprovado não prova busca nem partição. Gate:
`consultas.providers.trf1_pje.habilitado` (desligado, o vigia ignora os dois alvos). Código em
`app/Services/Rpa/CanariosHttpPublicos.php`; provas sanitizadas da inclusão em
`assets-privados/saude-canarios-formularios-20261016/`.

A origem não fecha a conexão depois do `</html>`: a leitura espera o `read_timeout` (~10 s por grau)
e aprova pelo que chegou. Até `cdcd2acc` isso virava `INDEFINIDO` falso (16/10, 14:47–21:40 UTC).

## Log

- [x] 2026-10-25 — Leitor compartilhado reconhece `ativo/passivo` do PJe e separa advogados/documentos; ficha destaca logo, localização e portal do grau salvo. Contrato em [pje-consulta-publica.md](pje-consulta-publica.md); conferência local no [ledger](smokes.md), sem reconsulta.
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
- 2026-10-16 — S4: provider/fonte do PJe 1.x registrados (núcleo RichFaces compartilhado com o TJBA), contrato e prova técnica R$ 0.
- 2026-10-16 — Janela de admin, prova pelo produto (lote #986) e abertura ao cliente com OK do Felipe.
- 2026-10-16 — Canário dos dois graus incluído na vigilância compartilhada; `INDEFINIDO` falso (conexão presa aberta) consertado em `cdcd2acc`, leitura real VIVO.
