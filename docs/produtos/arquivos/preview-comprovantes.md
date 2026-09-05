---
status: concluido
atualizado: 2026-08-21
owner: OficialData
tags: [produtos, arquivos, preview-comprovantes]
---

# Preview de arquivos + rótulos descritivos de comprovantes

**Status:** ✅ entregue. Reconferido em 2026-08-15: a rota `app/arquivos/{arquivo}/preview` está registrada e o comando `comprovantes:rotular-legado` está no `artisan list`. Só a validação manual no browser segue sem marcar.

## Contexto
Comprovantes arquivados (`comprovantes/{user}/{Y}/{m}/{ulid}.{ext}`) listavam genérico
("Comprovante HTML · data · CODIGO") e o download saía sem extensão (e 500 com `/` da data).
Rótulo agora vive no filename: `{rotulo}__{ulid}.{ext}` (fonte única: `ComprovanteArquivador`).

## Fases
- [x] Rótulo no arquivamento (`arquivar($url, $userId, $rotulo)`) + sanitização (`__` reservado)
- [x] Produtores: `ProcessarConsultaJob` (rotuloFonte), `SnapshotPersister` (rotuloDocumento), `ArquivarComprovantesCommand`
- [x] Listagem `/app/arquivos` exibe rótulo (CNPJ formatado) + `nome_download` com extensão (fix 500 Symfony)
- [x] Downloads das telas consulta/clearance usam rótulo
- [x] Preview inline: rota `GET /app/arquivos/{id}/preview` — PDF/imagem inline, HTML com `CSP: sandbox`, XML/TXT/CSV como text/plain, XLS/XLSX/ZIP sem preview; modal DS onclick inline na listagem (route:cache feito)
- [x] Backfill legado: `ComprovanteArquivador::renomearComRotulo` + comando `comprovantes:rotular-legado {--user=} {--dry-run}` (consulta_resultados + nfe/cte_consultas, atualiza JSONB)
- [x] Rodado backfill prod `--user=1` (2026-07-13): dry-run 34 → 34 renomeados. 2 arquivos só-ULID órfãos (zero referência em resultado_dados/payload) mantidos com nome fallback.
- [x] Link "origem" por comprovante (`historico_url` no listar): consulta CNPJ → `app.consulta.lote.show`; clearance via `consulta_lote_id` + `fluxo_origem` do lote (avulsa → `app.clearance.buscar.resultado?chave_acesso=...`, lote/legado-null → `app.clearance.notas.resultado`). Órfão sem referência = sem link. Desktop: ícone relógio nas ações; mobile: botão "Ver origem". Links `data-link` (rotas /app/*).
- [x] CNPJ do titular por arquivo (`dono_documento`/`dono_nome` no listar): origem DB vence (participante/cliente da consulta; `emit_cnpj`/`emit_nome` do snapshot), fallback = parse do rótulo (14 dígitos = CNPJ; 44 = chave → CNPJ emitente pos. 7-20). Sub-linha sob o nome (substitui mime quando presente) + busca da listagem acha por CNPJ (com/sem máscara) e nome.
- [x] **Mobile: preview deixou de ser iframe (2026-08-21).** No celular o clique abre o arquivo em ABA NATIVA; o modal só existe em `(min-width: 640px) and (pointer: fine)`. Peça única `x-preview-arquivo` (`resources/views/components/preview-arquivo.blade.php`) substitui as duas cópias divergentes do modal (consulta + /app/arquivos).
- [ ] Validação manual no browser (F5 em /app/arquivos: nomes novos, modal preview, baixar, link origem, CNPJ do titular)

## Por que o preview não é iframe no celular (2026-08-21)

Cliente relatou preview "bugado ou mostrando outro comprovante" no celular. Três causas somadas:

1. **`StreamedResponse` não responde `Range`.** `Storage::disk()->response()` devolve sempre `200`
   com o corpo inteiro e sem `Accept-Ranges`; o visualizador de PDF do iOS pede o arquivo por
   faixa e abria EM BRANCO. Fonte única do fix: `ArquivoUsuarioService::previewResponse()`, que
   usa `BinaryFileResponse` (`206` + `Accept-Ranges: bytes`). Vale para os dois consumidores —
   `ArquivoController::preview` e `ConsultaComprovanteController`.
2. **Navegador de celular não pinta PDF dentro de iframe** (Chrome/Firefox Android não têm viewer
   embutido) — e 85% dos comprovantes arquivados são `.pdf`. Nenhum ajuste de CSS resolve: a única
   superfície que renderiza é a aba/viewer nativo.
3. **iframe reaproveitado não repintava.** O modal trocava o `src` do MESMO `<iframe>`; frame que
   já exibiu PDF costuma seguir mostrando o documento anterior. Hoje o handler troca o nó por um
   clone limpo a cada abertura.

Decisão: o gatilho é `<a href="…?preview=1" target="_blank">` (sem `data-link` — SPA não pode
injetar arquivo no `#app`); `window.abrirPreviewArquivo` intercepta **só** em tela larga com
ponteiro fino e abre o modal. `window.open` foi descartado (bloqueador de pop-up). iPad responde
`pointer: coarse` e vai para a aba nativa de propósito: no iOS ela é melhor visualizador que
qualquer iframe. Largura sozinha não decide — celular em paisagem passa de 640px.

## Segurança
- Preview HTML (conteúdo third-party InfoSimples) servido com `Content-Security-Policy: sandbox` + `X-Content-Type-Options: nosniff` — origem opaca, sem script/cookies.
- XML nunca servido como XML (text/plain) — evita XSLT/render.
- Ownership: `ArquivoUsuarioService::localizar` (base64 id → path guard por raiz do usuário).

## Testes
- `tests/Feature/Consultas/ComprovanteArquivadorTest.php` — rótulo/sanitização/parse
- `tests/Feature/Arquivos/ArquivosUsuarioTest.php` — nome exibido, download, preview
- `tests/Feature/Consultas/RotularComprovantesLegadoCommandTest.php` — backfill
- `tests/Feature/Consultas/ComprovanteRotasTest.php` — `?preview=1` inline + **`206`/`Content-Range` sob `Range`** (é o que prova que não voltou a ser stream)
- `tests/Feature/ConsultaLoteDetalheViewTest.php` — gatilho é `<a target="_blank">` + modal único `preview-arquivo-modal`
