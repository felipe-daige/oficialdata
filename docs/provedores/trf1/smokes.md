---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [judicial, trf1, pje, smokes]
---

# TRF1 — ledger de provas (append-only)

[Visão geral](README.md) · [Contrato do PJe 1.x](pje-consulta-publica.md)

Todas as provas abaixo custaram R$ 0 (consulta pública sem captcha). CPF de pessoa física não é
registrado aqui.

## 2026-10-16 — sonda (madrugada, R$ 0)

- PJe 1.x (Seam/RichFaces 3.3.3) nos dois graus; hCaptcha presente e desligado (`if (false)`).
- IPv6 do host → página "PJe indisponível" (1.984 b); IPv4 responde.
- `actionUrl` do A4J com `\x2D` no `jsessionid`: sem decodificar, `400` da borda.
- Conjunto mínimo de campos montado à mão → zero resultados; campos lidos do `fPP` → resposta real.
- Teto 30, os mais antigos, sem paginador; filtro de data de autuação vale e o teto vale depois dele.
- Bisseção por data, Energisa MT (`03.467.321/0001-99`), 1980–2026, 1º grau: **321 processos
  distintos em 33 buscas, 410 s**, nenhum dia saturado (antes: 30). INSS: 30 num único dia (parcial).

## 2026-10-16 — capturas e falha diurna (10:42–10:50, R$ 0)

| Busca | Resultado |
|---|---|
| 1º grau, CNPJ Energisa, setembro/2026 | "Falha na transação" (`dao.sgbd.error`) em ~60 s, 2 de 2 |
| 1º grau, CNPJ Energisa, sem data | idem, ~61 s |
| 1º grau, CPF sem processo | vazio legítimo ("Sua pesquisa não encontrou…"), 15 s |
| 2º grau, CNPJ Energisa, 2026 | 15 processos, 2 s |
| Número (1º e 2º grau) | < 1 s |

A falha devolve a mesma tabela vazia do vazio legítimo, só que sem a frase — por isso o provider só
afirma zero com a frase.

## 2026-10-16 — prova técnica pelo provider (`Trf1PjeProvider`, 11:2x–11:41, R$ 0)

| Caso | Resultado |
|---|---|
| Número 2º grau `1004895-11.2026.4.01.0000` (agravo, originário `.0000`) | `sucesso` em 1 s: grau 2, 21 movimentações (slider, 2 páginas), polos ativo/passivo |
| Número 1º grau `1080004-50.2025.4.01.3400` (ação popular) | 1ª leitura `retry` (bug: Datascroller volta sem o total — consertado em `0cbd426a`); 2ª leitura `retry` por lentidão da origem (ficha ganhou 3 tentativas em `33fc622b`); depois `sucesso` em 47 s e em 9 s: 125 movimentações (9 páginas), partes 28/45, MPF em outros interessados |
| CPF de parte autora da mesma ação (controle positivo) | `sucesso` em 1 s: relação com `1080004-50.2025.4.01.3400`, grau 1, 2 buscas |
| CNPJ Energisa, dia (11:36) | `sucesso` parcial em 278 s, 32 buscas: **278 processos no 2º grau** (partição além do teto); 1º grau inteiro pendente (3× "Falha na transação"), declarado no aviso de relação parcial |
| Filtro OAB (medido, não vendido) | SP141621 → 1 (o esperado); MG56543 no 2º grau → 30 (teto); `MG56543-A` (com a letra) → zero nos dois graus |

Pendente: repetir o CNPJ Energisa de madrugada para provar o 1º grau grande pelo provider (a sonda
já provou a bisseção no 1º grau: 321 em 33 buscas).


## Canário de entrada e sessão pública — 16/10/2026

- [x] TRF1: dois alvos de formulário independentes por grau, GET IPv4 em `ConsultaPublica/listView.seam`, form fPP/campos de documento e ViewState, marcador executarReCaptcha com if(false). Se o CAPTCHA for reativado ou o formulário mudar, reprova contrato, sem tentar solver. A expectativa de leitura depende de `consultas.providers.trf1_pje.habilitado`; quando ausente/desligada o vigia ignora esses alvos sem declarar recuperação ou apagar incidente. Código já registrado por outra frente; em16/10 14:47 UTC o app de produção não resolve essa configuração e pronta() é falso. A tentativa inicial do canário retornou CONFIGURACAO_INVALIDA, sem chamar a origem; recon anterior com URL não resolvida não prova indisponibilidade remota. Canários agora aguardam habilitação pela frente responsável, sem mudança de config/gate nesta auditoria. Contrato testado com fixture existente, sem novo HTTP externo TRF1 ou prova pelo produto.

Mesmo `rpa:canario-publico`/`JuntasSessaoVigia`, sem sistema paralelo: comando */10, saudável6h, falha elegível10min sujeita ao orçamento de ciclo5min; prioridade das leituras antigas, silêncio6h20min, lembrete6h/recuperação por alvo e espelho persistente. Inscrição inicial adiada não é falha comprovada. Sem POST de busca, CPF/CNPJ de alvo, solver, emissão ou mensagem externa de teste. O monitor não altera gates/oferta/preços; formulário aprovado não prova resultado integral/paginação.

101 testes/529 asserções aprovados (canários/vigia e providers INPI/SIARE), incluindo alteração de formulário/opções/captcha, jar temporário reutilizado, IPv4, recusa da entrada e gate TRF1 sem expectativa artificial; HTTP/notificações simulados. Pint em2 arquivos aprovado. Provas sanitizadas: `assets-privados/saude-canarios-formularios-20261016/`. Custo novo de origem/solver/custas R$0; recursos de outras tarefas preservados.

Log16/10/2026: entrada incluída na vigilância compartilhada; evidência e limites acima, sem nova homologação de consulta integral.
