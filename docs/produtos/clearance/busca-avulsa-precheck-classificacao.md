---
status: concluido
atualizado: 2026-07-13
owner: OficialData
tags: [produtos, clearance, busca-avulsa-precheck-classificacao]
---

# Busca Avulsa — Precheck, Auto-cadastro e Classificação de Partes

> **Status:** ✅ COMMITADO (2026-07-11, commit `00261df`, branch `feat/troca-plano-proration-limites-admin`) + ativado em prod. Suíte clearance 99 passed / 335 assertions.
> **Pendente:** validação manual end-to-end do cenário "sem cliente nem participante" (roadmap abaixo).
> **Backlog:** `docs/backlog.md` → "Busca avulsa — validação manual da classificação de partes" (baixa/média).

## O que foi construído (sessão 2026-07-11)

1. **Ativação da busca avulsa** — `CLEARANCE_BUSCA_AVULSA_HABILITADA=true` (gotcha: `.env` é bind mount de arquivo; save atômico prende o container no inode antigo → `docker compose up -d --force-recreate app scheduler worker`). Smoke real validado (`clearance:smoke`).
2. **Precheck + modal** — `POST /app/clearance/buscar/precheck` roda antes do submit:
   - Chave **já no acervo** (xml/efd): bloqueia a avulsa (o backend não cobra — devolve como "já existente") e oferece clearance da nota (**mesmo preço, R$ 1,00**) com card da nota, atalho "Ver na listagem" (`/app/notas?busca={chave}`), "Abrir detalhe da nota". **O comparativo de preço saiu em 2026-07-13** (preço único: era R$ 2,80 × R$ 0,60).
   - Chave **só com snapshot**: pergunta antes de recobrar (`reconsultar=true`).
   - **Confirmação de pagamento em 2 cliques**: "Sim..." → box âmbar "Confirmar pagamento" → "Confirmar e pagar — R$ X". Nada debita antes do 2º clique.
   - Fail-open: precheck com erro não trava o fluxo (guard server-side segue não cobrando acervo).
3. **Resultado enriquecido** — `detalhesSnapshotDfe` recarrega a linha completa de `nfe_consultas`/`cte_consultas`: natureza/tipo de operação, partes com CNPJ/IE/município, eventos SEFAZ (chips c/ protocolo), totais, produtos, componentes CT-e (modal/trajeto/carga), links comprovante/XML, flag "consulta pública".
4. **Auto-cadastro de participantes** — `ParticipanteAutoCadastroService`, chamado pelo `ProcessarClearanceJob` após persistir (avulsa E lote): emit/dest (NF-e) + tomador/remetente (CT-e) com CNPJ novo viram `Participante` (create-only, PJ, `origem_tipo=NFE|CTE`, `origem_ref.fonte=clearance_snapshot`). CPF ignorado; CNPJ que já é cliente ignorado; nunca atualiza participante existente. Sem consulta externa — usuário decide depois se consulta o CNPJ pra dados/certidões.
5. **Classificação de partes** — quando NENHUM CNPJ do documento é cliente do usuário, o resultado exibe o bloco âmbar "Organize sua carteira": escolher o lado que é cliente → `POST /app/clearance/buscar/classificar-partes` cria o `Cliente` com dados da SEFAZ (ou reusa), reassocia o snapshot, remove o participante auto-criado daquele CNPJ (só `origem_ref.fonte=clearance_snapshot`) e garante o outro lado como participante.

**Arquivos:** `ClearanceController` (`buscarPrecheck`, `classificarPartesBusca`, `montarClassificacaoPartes`, `detalhesSnapshotDfe`, `snapshotResumoDfe`), `ParticipanteAutoCadastroService`, `ProcessarClearanceJob`, `buscar.blade.php` (modal), `buscar-resultado.blade.php` (detalhes + bloco classificação), `clearance-buscar.js`, `clearance-resultado.js`, rotas `buscar.precheck` / `buscar.classificar-partes`. Filtro de origem de participantes ganhou `CTE` no grupo derivado `xml` (`ParticipanteController::aplicarFiltroOrigem`).

**Testes:** `BuscaPrecheckTest` (6), `BuscaResultadoDetalhesTest` (3), `ParticipanteAutoCadastroTest` (6), `ClassificarPartesTest` (11), `CnpjMascaradoResolverTest` (7) + suíte pré-existente (clearance total: 102 passed / 331 assertions em 2026-07-11).

**Extensão 2026-07-11 — export do resultado (PDF/XLSX/CSV):** rotas `GET /app/clearance/lote/{loteId}/pdf|xlsx|csv` (`buscaResultadoPdf|Xlsx|Csv`), gates de plano na rota: PDF `RequiresEntitlement:export` (universal — Gratuito e Essencial saem com marca d'água do layout), XLSX `:export,excel`, CSV `:export,csv`; trial libera tudo. Mesma fonte da tela (`formatarResultadoConsultaDfe` via `montarExportBuscaAvulsa`, ownership 404 + snapshot persistido 404). PDF: `reports/clearance-busca-avulsa.blade.php` (situação+banner consulta pública, operação, partes c/ "identificado no acervo", eventos em linha do tempo, totais, produtos/componentes). XLSX: `BuscaAvulsaXlsxBuilder` (abas Documento/Eventos/Produtos|Componentes). CSV: seções empilhadas via `CsvExport`. UI: `x-export-menu` no header "Resultado Final" + `x-download-overlay`. Testes: `BuscaResultadoExportTest` (6 — formatos, gate Free 403 csv/xlsx + PDF ok, ownership, menu na tela). Lembrete deploy: `route:cache`.

**Extensão 2026-07-11 — contraparte mascarada:** a consulta sem certificado mascara o CNPJ do destinatário (5 primeiros dígitos zerados, nome `RAIZ***`); auto-cadastro, resultado e classificação de partes agora passam pelo `CnpjMascaradoResolver` (identifica o cadastro real por sufixo + nome; nunca cadastra documento mascarado). Spec dedicada: [`cnpj-mascarado/`](cnpj-mascarado.md).

**Gotchas de deploy:** prod usa route cache (`route:cache` após rota nova) e `view:clear`; worker precisa de restart quando job/service da fila muda.

## Validação manual pendente — cenário "sem cliente nem participante"

Pré-requisito: chave NF-e real de 44 dígitos cujos **emitente e destinatário não existam** nem em `clientes` nem em `participantes` do usuário de teste (ex.: NF-e de compra pessoal / cupom NFC-e). Custa R$ 1,00 + ~R$ 0,26 InfoSimples.

- [ ] **1. Consulta nova:** `/app/clearance/buscar` → tipo NF-e → cliente qualquer (ex.: empresa própria) → colar chave → consultar. Confirmar: sem modal de precheck (chave nova), débito de R$ 1,00, redireciona pra tela de resultado, SSE progride, resultado final com seções ricas (operação, partes, eventos, totais, links).
- [ ] **2. Auto-cadastro:** após finalizar, conferir em `/app/participantes` que emitente E destinatário apareceram como participantes novos (origem NFE, razão social/UF preenchidos). CNPJ que já era cliente não deve aparecer.
- [ ] **3. Bloco de classificação:** na tela de resultado deve aparecer "Organize sua carteira" com os 2 CNPJs (aparece porque nenhum é cliente). Clicar "Este é meu cliente" no emitente.
- [ ] **4. Efeitos da classificação:** página recarrega; "Cliente associado" agora mostra o cliente novo. Conferir: `/app/clientes` tem o CNPJ com razão social/UF/IE da SEFAZ; o participante daquele CNPJ sumiu; o outro lado continua participante.
- [ ] **5. Dispensa:** repetir com outra chave e clicar "Nenhum é meu cliente" → bloco some, nada é criado além dos participantes do passo 2.
- [ ] **6. Não reaparece:** reabrir o resultado do passo 4 → bloco não aparece mais (um dos CNPJs agora é cliente).
- [ ] **7. Consulta do CNPJ:** a partir do participante criado, rodar Consulta CNPJ normal e conferir enriquecimento (dados/certidões) — fecha o ciclo produto.
- [ ] **8. Precheck pós-consulta:** colar a MESMA chave de novo em `/app/clearance/buscar` → modal "Documento já consultado" com confirmação de pagamento em 2 cliques; cancelar não cobra.
- [ ] **9. Chave do acervo:** colar chave que está em `efd_notas`/`xml_notas` (ex.: `50250897551165000193550010000360531000317023`) → modal "Nota já está na sua base" (sem comparativo de preço — preço é único); "Sim, verificar na SEFAZ" → "Confirmar e pagar — R$ 1,00" debita R$ 1,00 do saldo e abre o resultado.

## Decisões

- Auto-cadastro é **create-only** — preserva a regra "Laravel não atualiza participantes".
- Sem consulta externa no cadastro: enriquecimento é decisão do usuário (Consulta CNPJ paga).
- Bloco de classificação só quando nenhum lado é cliente; com um lado conhecido o vínculo é óbvio.
- Delete do participante na classificação limitado a `origem_ref->fonte = clearance_snapshot` (nunca apaga dado criado pelo usuário/EFD).
