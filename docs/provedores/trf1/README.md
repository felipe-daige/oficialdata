---
status: em-andamento
atualizado: 2026-10-16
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

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
- 2026-10-16 — S4: provider/fonte do PJe 1.x registrados (núcleo RichFaces compartilhado com o TJBA), contrato e prova técnica R$ 0.
- 2026-10-16 — Janela de admin, prova pelo produto (lote #986) e abertura ao cliente com OK do Felipe.


## Canário de entrada e sessão pública — 16/10/2026

- [x] TRF1: dois alvos de formulário independentes por grau, GET IPv4 em `ConsultaPublica/listView.seam`, form fPP/campos de documento e ViewState, marcador executarReCaptcha com if(false). Se o CAPTCHA for reativado ou o formulário mudar, reprova contrato, sem tentar solver. A expectativa de leitura depende de `consultas.providers.trf1_pje.habilitado`; quando ausente/desligada o vigia ignora esses alvos sem declarar recuperação ou apagar incidente. Código já registrado por outra frente; em16/10 14:47 UTC o app de produção não resolve essa configuração e pronta() é falso. A tentativa inicial do canário retornou CONFIGURACAO_INVALIDA, sem chamar a origem; recon anterior com URL não resolvida não prova indisponibilidade remota. Canários agora aguardam habilitação pela frente responsável, sem mudança de config/gate nesta auditoria. Contrato testado com fixture existente, sem novo HTTP externo TRF1 ou prova pelo produto.

Mesmo `rpa:canario-publico`/`JuntasSessaoVigia`, sem sistema paralelo: comando */10, saudável6h, falha elegível10min sujeita ao orçamento de ciclo5min; prioridade das leituras antigas, silêncio6h20min, lembrete6h/recuperação por alvo e espelho persistente. Inscrição inicial adiada não é falha comprovada. Sem POST de busca, CPF/CNPJ de alvo, solver, emissão ou mensagem externa de teste. O monitor não altera gates/oferta/preços; formulário aprovado não prova resultado integral/paginação.

101 testes/529 asserções aprovados (canários/vigia e providers INPI/SIARE), incluindo alteração de formulário/opções/captcha, jar temporário reutilizado, IPv4, recusa da entrada e gate TRF1 sem expectativa artificial; HTTP/notificações simulados. Pint em2 arquivos aprovado. Provas sanitizadas: `assets-privados/saude-canarios-formularios-20261016/`. Custo novo de origem/solver/custas R$0; recursos de outras tarefas preservados.

Log16/10/2026: entrada incluída na vigilância compartilhada; evidência e limites acima, sem nova homologação de consulta integral.
