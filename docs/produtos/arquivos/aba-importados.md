---
status: concluido
atualizado: 2026-08-15
owner: OficialData
tags: [produtos, arquivos, aba-importados]
---

# /app/arquivos — aba Importados + peso de importações na quota

**Status:** ✅ entregue. Reconferido em 2026-08-15: `ArquivoUsuarioService::itensImportacao` (`:111`) e `garantirEspaco` (`:237`) existem, `tests/Feature/Arquivos/ArquivosImportadosTest.php` existe, e a feature está em produção desde 2026-07-13. A caixa "validação manual browser" nunca foi marcada, mas o fluxo está no ar há um mês.
**Decisões do usuário:** XML listado sem download (original não retido); quota cheia BLOQUEIA importação nova (EFD e XML), igual upload manual.

## Contexto
- EFD: SPED bruto vive em `efd_importacoes.arquivo_base64` (banco, não disco). 36 imports / ~10 MB em prod.
- XML: originais ficam em `xml-imports/{id}` só durante o job (`ProcessarXmlImportacaoJob` faz `deleteDirectory` no fim). Sobra `xml_importacoes.tamanho_total_bytes` + `filename`.
- Quota atual (`armazenamento_mb`) só conta disco (uploads + comprovantes).

## Design (aprovado)
Itens **virtuais** de banco no `ArquivoUsuarioService` — origem nova `importacao`, path pseudo `importacao/efd/{id}` / `importacao/xml/{id}` no mesmo esquema de id base64. Sem migration, sem materializar arquivo.

- EFD: nome=filename, peso=`length(arquivo_base64)*3/4` via SQL (nunca carregar o blob na listagem), Baixar = stream do base64 decodificado, origem-link `app.importacao.efd.detalhes`.
- XML: nome=filename, peso=`tamanho_total_bytes`, **sem Baixar** (badge "original não retido"), link `app.importacao.xml.detalhes`.
- Dono: cliente da importação (documento+nome); EFD fallback coluna `cnpj`.
- `pode_excluir=false` (liberar espaço = fluxo próprio de excluir importação). `previewavel=false`.
- `resumo()` passa a somar importados (vem grátis do listar) + `total_importados`; card vira 4 colunas.
- Bloqueio: `garantirEspaco($user, $bytesNovos)` extraído de `armazenar()`; chamado em `EfdImportacaoController::upload` (após dedup/substituir, antes do webhook) e `XmlImportacaoController::importar` (após soma do tamanho) → 422 JSON `{success:false, error}`.
- Controller: filtro `origem` ganha `importacao`; download desvia pra stream EFD; preview passa a checar `previewavel` do item (não só extensão).

## Fases
- [x] Spec aprovada
- [x] Service: itensImportacao + listar/merge + localizar virtual + resumo + garantirEspaco + downloadImportacaoEfd
- [x] Controller arquivos: filtro origem, download branch, preview guard por item
- [x] Gates upload EFD + importar XML
- [x] View: option filtro, badge Importação, sem-download XML, card 4 colunas, texto rodapé
- [x] Testes (aba lista EFD+XML, download EFD íntegro, XML 404 download, quota soma, gates 422, cross-user)
- [x] Pint + view:clear + route:cache (sem rota nova — dispensado)
- [ ] Validação manual browser

## Testes
- `tests/Feature/Arquivos/ArquivosImportadosTest.php` (novo)
- `tests/Feature/Arquivos/ArquivosUsuarioTest.php` (resumo/quota)
