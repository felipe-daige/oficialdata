---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [judicial, tribunal, tre-mt]
---

# TRE-MT — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Eleitoral**. Recorte territorial para organizar o trabalho: **MT**.

## Onde retomar

**S5 da frente Mato Grosso — sondagem de 2026-10-16 (1 captcha pago autorizado, < R$ 0,01).** Sem fonte
implementada. Próximo passo: spec do S5 sobre a Consulta Unificada do TSE, com a decisão de custo
abaixo (hCaptcha por busca).

- A consulta pública do PJe eleitoral de TODOS os TREs (`pje1g-mt.tse.jus.br`, `pje.tre-mt.jus.br`,
  `pje.tse.jus.br`) redireciona para a **Consulta Pública Unificada** `https://consultaunificadapje.tse.jus.br/`
  (Angular, v1.2.18.40): TSE, TREs e cartórios eleitorais numa busca só.
- **Duas barreiras.** (1) Borda F5 (TSPD) com captcha de IMAGEM (6 caracteres) antes da página — vale
  até para Chrome headless; resolvido 1× pelo 2Captcha (`resolverImagem`, acertou). Cookies
  `TSf273801c029` (~1 h), `TSf273801c073` (~1,5 min), `TSf273801c077`/`TS01683a6d`/`sticky` (sessão).
  Fora do navegador a borda derruba a conexão (curl → HTTP 000). (2) Dentro da aplicação, **hCaptcha
  invisível** por busca (`captcha-habilitado` = true para rede externa; sitekey
  `1a9c24e2-4634-4a40-b0ca-e0ee20a0ebdc`), enviado no header `captchaResponse`.
- **API:** `POST /consulta-publica-unificada/processo/{qtd}/{inicio}` (multipart) — **pagina** — com
  `numeroProcesso`, `partes.cpfCnpjParte`, `partes.nomeParte`, `partes.advogados.numeroOAB` (+ tipo e
  UF), `ufOrigem`, `origem` (município), `orgao`, `anoEleicao`, `codigoClasseJudicial`, período de
  autuação, `filtrarPorNovoProcesso=true`. Ficha/documentos: `/processo/` (por número),
  `/processoDocumentosPaginados/`, `/remessa/`. Listas auxiliares sem captcha (`/classes`, `/orgaos`,
  `/ufsOrigens`, `/origens`, `/anosEleicoes`).
- **DataJud não serve para alerta:** índice `api_publica_tre-mt` com 106.372 processos, última carga
  em 13/09/2026 (33 dias de atraso em 16/10) — regra do projeto: DataJud nunca alerta.
- Custo estimado por busca: hCaptcha (~R$ 0,02 no 2Captcha) + captcha de imagem da borda por sessão
  (~R$ 0,005).
- **Prova de busca (16/10, autorizada pelo Felipe, ~8 tentativas, ~R$ 0,10): NÃO passou.**

  | Sessão | Borda F5 | `POST /processo/10/0` |
  |---|---|---|
  | Chrome headless (UA `HeadlessChrome`), IP do servidor ou ISP | cobra captcha de imagem (2Captcha acerta) | chega ao backend → **403** (JSON do Spring), com token nativo do hCaptcha E com token do 2Captcha (com e sem o proxy ISP) |
  | Chrome honesto (binário real, Xvfb) ou headless com UA normal, IP do servidor ou ISP | entra sem captcha | **conexão descartada** na borda (`ERR_CONNECTION_RESET` / `ERR_EMPTY_RESPONSE`) |

  O app só faz a busca pelo evento `verified` do `<h-captcha>` (`onCaptchaVerified` → `realizarBusca`);
  injetar o token nesse evento dispara o POST pelo fluxo do Angular — o XHR manual também é descartado.
  Conclusão: a defesa é em duas pontas (bot defense da borda + validação no backend). Próximo passo,
  se for retomado: investigação dedicada (o que o backend valida além do token — cabeçalho injetado
  pela borda? `remoteip`? hCaptcha Enterprise com `rqdata`?) antes de qualquer spec.
- **Encerrado em 16/10 (decisão técnica):** o site funciona para pessoa (teste manual do Felipe: captcha
  e depois o processo), mas recusa acesso automatizado pela borda. Não seguimos tentando contornar a
  defesa antirrobô do tribunal. Caminho para cobertura: canal institucional com o TSE (API ou convênio
  de acesso para consulta processual eleitoral). Até lá, TRE-MT é limite declarado da frente MT.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- Contrato específico ainda precisa ser consolidado; não criar parâmetros ou prometer cobertura com base apenas no nome do tribunal.
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-16 — S5: sondagem da Consulta Unificada do TSE (F5 + hCaptcha, API paginada mapeada); DataJud do TRE-MT 33 dias atrasado.
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
