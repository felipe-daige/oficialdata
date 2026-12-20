---
status: concluido
atualizado: 2026-12-20
owner: OficialData
tags: [produtos, arquivos, preview-comprovantes]
---

# Preview de arquivos + rótulos descritivos de comprovantes

Em [Documentos no Estúdio](README.md#documentos-no-estúdio), os cartões ficam em `template` até a primeira abertura do painel. Só o cartão expandido ativa o iframe, também no celular, com link para outra aba. O comportamento de aba nativa descrito abaixo se aplica à central clássica.

## Contexto
Comprovantes arquivados (`comprovantes/{user}/{Y}/{m}/{ulid}.{ext}`) listavam genérico
("Comprovante HTML · data · CODIGO") e o download saía sem extensão (e 500 com `/` da data).
Rótulo agora vive no filename: `{rotulo}__{ulid}.{ext}` (fonte única: `ComprovanteArquivador`).

## Fases
- [x] Rótulo no arquivamento (`arquivar($url, $userId, $rotulo)`) + sanitização (`__` reservado)
- [x] Produtores: `ProcessarConsultaJob` (rotuloFonte), `ArquivarComprovantesCommand`
- [x] Listagem `/app/arquivos` exibe rótulo (CNPJ formatado) + `nome_download` com extensão (fix 500 Symfony)
- [x] Downloads das consultas usam rótulo
- [x] Preview inline: rota `GET /app/arquivos/{id}/preview` — PDF/imagem inline, HTML com `CSP: sandbox`, XML/TXT/CSV como text/plain, XLS/XLSX/ZIP sem preview; modal DS onclick inline na listagem (route:cache feito)
- [x] Backfill legado: `ComprovanteArquivador::renomearComRotulo` + comando `comprovantes:rotular-legado {--user=} {--dry-run}` (atualiza o JSONB de `consulta_resultados`)
- [x] Rodado backfill prod `--user=1` (2026-07-13): dry-run 34 → 34 renomeados. 2 arquivos só-ULID órfãos (zero referência em resultado_dados/payload) mantidos com nome fallback.
- [x] Origem por lote e fonte em `app.consulta.lote.show`. Comprovantes órfãos ficam sem link.
- [x] Titular da consulta ou do registro de certidão. Na ausência de documento, um CNPJ no rótulo pode identificar o titular.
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
