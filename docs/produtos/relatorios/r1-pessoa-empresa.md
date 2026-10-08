---
status: em-andamento
atualizado: 2026-10-07
owner: Felipe
tags: [produtos, relatorios, dossie, due-diligence, design]
---

# R1 — Relatório de pessoa ou empresa (design aprovado em 2026-10-07)

> Índice e inventário: [`README.md`](README.md). Este arquivo é o **design** do R1, aprovado pelo
> Felipe em conversa em 2026-10-07. **Essencial construído em 2026-10-07, liberado só ao admin** (§14).

## 1. Objetivo

Responder **"posso fazer negócio com este CPF/CNPJ?"** num PDF único, pedido numa tela própria, com
preço fechado e entregue em minutos, sem o cliente escolher fonte por fonte.

**Sucesso:** o cliente digita o documento, marca as UFs, paga um valor e baixa o PDF com semáforo,
achados, leitura escrita e a origem de cada dado.

## 2. Versões

| Versão | Conteúdo | Preço (Gratuito) | Estado |
|---|---|---|---|
| **Essencial** | fontes que já temos (§4) + base privada Skynet | **R$ 39** com 1 UF inclusa · **R$ 9,90** por UF extra | construída; **"Em breve" para todos, liberada só ao admin** |
| **Completo** | Essencial + crédito e veículos da Consultei (§4.4) | R$ 69 a R$ 79 (a definir) | só o card, "Em breve" para todos inclusive admin |

- Planos pagos: o **mesmo desconto percentual** das consultas avulsas (Essencial −20%, Pro −35%,
  Escritório −50%; Comercial segue a regra vigente), nunca abaixo do custo.
- **O relatório não consome cota mensal.** É sempre cobrado à parte.
- A UF extra leva o mesmo desconto do plano.

## 3. Decisões tomadas (Felipe, 2026-10-07)

1. **Relatório não é kit.** Tela própria (`/app/relatorios`), item próprio na sidebar. Os kits
   continuam como estão em Consultas.
2. **UFs:** múltipla escolha. CNPJ já vem com a UF da Receita marcada; CPF vem com a UF do endereço
   achado na base privada. O cliente pode trocar ou somar.
3. **Data de nascimento não é perguntada.** Sai da base privada (pelo CPF ou pelo nome) e é
   conferida pela Receita (`cadastro_pf`). Só se a Receita recusar, a tela pede a data.
4. **Skynet entra no Essencial e no Completo para todas as contas**, rotulada "base privada", sem
   nomear o fornecedor. ⚠️ Isto amplia o uso hoje restrito por `advocacia.fontes_liberacao_por_conta`
   (decisão de 2026-09-12) — o risco de origem foi apresentado e a decisão é do Felipe. O gate por
   conta continua valendo em Consultas; o relatório chama a fonte por caminho próprio.
5. **Processos só onde a certidão deu positiva**, buscando **todas as páginas até 20 por
   tribunal**. Passou de 20: o relatório declara "há mais N páginas" e mostra os mais recentes e os
   de maior valor, com botão para buscar o resto cobrado à parte (`ExpansaoPaginasService`).
6. **Semáforo por regra, não por IA** (§6). A IA só escreve o texto.
7. **Base privada nunca deixa o semáforo vermelho.** É contexto, marcado como indício.
8. **Fornecedor de crédito/veículos: Consultei** (Direct Data descartada para os relatórios).

## 4. Conteúdo do Essencial

### 4.1 Identificação (etapa 1)

| | CNPJ | CPF |
|---|---|---|
| Fontes | `cadastro` (RFB, grátis) | `investigativa_cpf` (Skynet: nascimento, endereço, UF) → `cadastro_pf` (Receita, confirma a data) |
| Entrega | razão social, situação, CNAE, capital, abertura, endereço, regime, **QSA** | nome oficial, situação do CPF, nascimento, endereço (indício) |
| Vínculos | QSA (sócios e administradores) | `participacao_societaria` (empresas em que é sócio, base RFB própria) |

Se a Skynet não achar o CPF, tenta pelo nome (`busca_cpf_por_nome`) quando o cliente o informou.
Sem data confirmável: pedido vai para `aguardando_dados` e a tela pede a data.

### 4.2 Bloco principal (etapa 2, em paralelo)

| Grupo | CNPJ | CPF |
|---|---|---|
| Certidões federais | `cnd_federal`, `crf_fgts`, `cndt`, `certidao_trf_direta`, `certidao_stj_direta`, `certidao_mpf_direta`, `ceat_trt_direta` | `cnd_federal`, `cndt`, `certidao_trf_direta`, `certidao_stj_direta`, `certidao_mpf_direta` |
| Certidões estaduais/municipais | `cnd_estadual`, `cnd_municipal` (UF/município da sede) | — |
| Certidões do TJ | cível + criminal (PF) + falência (PJ) de **cada UF marcada**, pelo mapa `config/relatorios.php` (§7) | idem |
| Dívidas | `pgfn_devedores` (base própria), `protestos`, `falencias` | `pgfn_devedores`, `protestos` |
| Sanções | `ceis`, `cnep`, `improbidade`, `sit_trabalho_escravo`, `ofac_sancoes`, `onu_sancoes` | `ceis`, `cnep`, `improbidade`, `ofac_sancoes`, `onu_sancoes` |

⚠️ `protestos` é Direct Data (custo R$ 3,50, a maior linha do Essencial) e está em
`advocacia.fontes_exigem_deposito`. Pendente: manter, trocar por `cenprot_sp_protestos` +
Consultei Protesto SP (R$ 0,36), ou só nas UFs marcadas. O pedido do relatório já é uma compra, então
o requisito de depósito é satisfeito pelo próprio pagamento.

### 4.3 Processos (etapa 3, condicional)

Para cada UF marcada cuja certidão cível ou criminal do TJ der **positiva**, e para TRF/TRT positivos,
roda a fonte processual do tribunal (§7) com paginação até **20 páginas**. Tribunal sem fonte
processual: a certidão positiva fica sem lista e o relatório diz isso.

### 4.4 Completo (futuro, Consultei)

Score Boa Vista ou Quod, renda (CPF) ou faturamento (CNPJ) presumidos, SCR, CCF, SCPC, PEP, veículos
por CPF/CNPJ e Quod Cadastral (substituto licenciado da Skynet para nascimento e endereço). Preços em
[`README.md`](README.md) §R1 bloco 9. Nada disto é construído agora: só o card "Em breve".

## 5. Arquitetura

### 5.1 Peças novas

| Peça | Responsabilidade |
|---|---|
| `relatorio_pedidos` (tabela) | `id, user_id, account_id, tipo ('essencial'), documento, tipo_pessoa, nome_informado, ufs (jsonb), finalidade, status, etapa, dados_identificacao (jsonb), lotes (jsonb: ids por etapa), semaforo, achados (jsonb), leitura_ia (text), preco_cobrado, saldo_transacao_id, arquivo_path, hash_doc, paginas, erro, timestamps` |
| `App\Models\RelatorioPedido` | model + casts + escopo por conta |
| `App\Services\Relatorios\RelatorioPedidoService` | precificar (base + UFs extras − desconto do plano), cobrar, estornar, criar pedido |
| `App\Services\Relatorios\ComposicaoEssencial` | dado o alvo e as UFs, devolve a lista de fontes de cada etapa (lê `config/relatorios.php`) |
| `App\Jobs\Relatorios\GerarRelatorioJob` | máquina de etapas; despacha lotes e se re-agenda até cada etapa fechar |
| `App\Services\Relatorios\Semaforo` | regra do §6, pura e testável |
| `App\Services\Relatorios\MontarRelatorio` | achados + `LeituraAssistida` + `PdfReport::render('reports.relatorio.essencial')` + arquivo em Meus Arquivos |
| `App\Http\Controllers\Dashboard\RelatoriosController` | tela, pedido, status (polling), download, envio da data quando pedida |
| `config/relatorios.php` | preços, teto de páginas, mapa UF → fontes, gate `relatorios.liberado_para` |
| `resources/views/autenticado/relatorios/*` + `public/js/relatorios.js` | tela, formulário, progresso, histórico |
| `resources/views/reports/relatorio/*` | PDF |

### 5.2 Fluxo

```
POST /app/relatorios            → valida, precifica, cobra (SaldoService), cria pedido, despacha job
GerarRelatorioJob(etapa=identificacao)
  → lote origem='relatorio' com as fontes da etapa (ExecutarLoteAvulsoService, preço 0 no lote)
  → espera o lote fechar (job se re-agenda a cada 15 s; teto 30 min)
  → CPF sem data confirmada → status 'aguardando_dados' (tela pede a data → POST retoma)
  → documento inexistente/inválido → 'falhou' + estorno total
etapa=principal   → lote paralelo; ao fechar, calcula positivas
etapa=processos   → lote só com as fontes processuais das positivas, paginação até 20
etapa=montagem    → Semaforo + achados + LeituraAssistida + PDF + hash → 'pronto'
GET /app/relatorios/{id}         → status/etapa para a tela
GET /app/relatorios/{id}/baixar  → PDF (escopo por conta)
```

**Reuso, não reescrita:** o lote existente já dá breaker, estorno por fonte, retry, comprovantes
arquivados e progresso SSE. O relatório só lê `consulta_resultados` dos lotes que abriu.

**Cobrança única:** o lote do relatório nasce com `creditos_cobrados = 0` e marca `origem =
'relatorio'`. O estorno por fonte do `FecharLoteService` não credita o usuário nesse caso (não houve
débito no lote); a política do relatório é §5.3.

### 5.3 Falhas e estorno

| Situação | Resultado |
|---|---|
| Documento inexistente, CPF/CNPJ inválido, identificação fatal | `falhou`, **estorno total** |
| Fonte não respondeu / indisponível / pausada | relatório sai; fonte listada como "não respondeu"; semáforo no mínimo amarelo; **sem estorno parcial** |
| Receita recusa a data da base privada | `aguardando_dados`; a tela pede a data; sem cobrança extra |
| Teto de 30 min estourado numa etapa | segue com o que respondeu, marca o resto "não respondeu" |
| Skynet no limite por hora | a etapa de identificação espera na fila (não falha) |

### 5.4 Skynet no relatório

- Limite por hora configurável (`relatorios.skynet_por_hora`), contado por todo o sistema.
- `FonteNaoIdempotente`: sem retry automático (invariante do provedor).
- Rótulo no PDF: "Base privada · indício", nunca o nome do fornecedor.

## 6. Semáforo

| Cor | Gatilho (qualquer um) |
|---|---|
| 🔴 Alto risco | sanção (CEIS, CNEP, OFAC, ONU, trabalho escravo, improbidade); falência ou recuperação judicial; CPF/CNPJ inapto, suspenso, baixado, nulo ou com óbito; certidão criminal positiva |
| 🟡 Atenção | processo como réu; protesto; dívida ativa da União; CND positiva ou indeterminada; certidão cível ou trabalhista positiva; fonte que não respondeu |
| 🟢 Sem apontamentos | tudo negativo e todas as fontes responderam |

Base privada nunca entra como gatilho. O PDF lista **quais gatilhos** acenderam a cor.

## 7. `config/relatorios.php`

```php
return [
    'liberado_para' => env('RELATORIOS_LIBERADO_PARA', 'admin'), // 'admin' | 'todos'
    'precos' => ['essencial' => 39.00, 'uf_extra' => 9.90],
    'paginas_max_por_tribunal' => 20,
    'etapa_timeout_min' => 30,
    'skynet_por_hora' => 20,
    'tj' => [ // UF → certidões e processos do TJ; UF ausente = "não coberta" no relatório
        'SP' => ['certidoes' => [...], 'processos' => ['tjsp_esaj_primeiro_grau', ...]],
        // MS, AL, RS, DF, RJ, BA, MG ... (preencher no plano a partir das fontes liberadas)
    ],
];
```

UFs sem certidão ou processo online aparecem marcadas na tela antes do pagamento ("sem cobertura
online") e no PDF.

## 8. Tela `/app/relatorios`

- Cards **Essencial** e **Completo**. Para não-admin os dois mostram "Em breve" e nenhum formulário.
- Formulário (admin): documento, nome (opcional, ajuda o CPF), UFs (multi, pré-marcadas após
  identificar), finalidade (obrigatória), resumo de preço com desconto do plano, botão pagar.
- Após o pedido: barra de etapas (Identificação → Certidões → Processos → Montagem) por polling.
- Histórico de pedidos da conta com status, semáforo e download.
- Sidebar: item **Relatórios** no topo comum, com selo "Em breve" para quem não é admin.
- Rota pública/landing: fora deste escopo.

## 9. PDF

Padrão `PdfReport` (DejaVu, 11 pt, hash, rodapé). Ordem: capa com semáforo e gatilhos · leitura
escrita · identificação e vínculos · certidões (tabela com status, data, código, comprovante) ·
processos por tribunal (com aviso de teto) · dívidas · sanções · base privada (seção separada,
"indício") · fontes que não responderam · metodologia e limites ("ausência = ausência na base
consultada").

## 10. Testes

- Unit `Semaforo`: cada gatilho, base privada ignorada, fonte sem resposta → amarelo.
- Unit `ComposicaoEssencial`: CPF × CNPJ, UFs, UF sem cobertura.
- Feature: precificação (base + UF extra − desconto, piso no custo), cobrança única, estorno total na
  identificação fatal, sem estorno parcial, `aguardando_dados` e retomada, etapa de processos só para
  positivas, teto de 20 páginas declarado, gate admin (não-admin recebe 403 no POST e vê "Em breve").
- PDF: bytes > 1 KB, seções presentes, documento formatado.
- Smoke real ao final: **Banco do Brasil, CNPJ 00.000.000/0001-91, UF SP** — prova o teto de 20
  páginas e o aviso.
- Validação visual da tela em claro/escuro, desktop e celular.

## 11. Banco e deploy

- Tabela `relatorio_pedidos` entra **editando uma migration existente** (regra do projeto); em
  produção, `CREATE TABLE` manual conferido. Registrar em `docs/plataforma/schema.md`.
- Rota nova → `route:cache`; config nova → `config:cache` em app/worker/scheduler + `queue:restart`
  e conferência de PID; job novo → reciclar workers.

## 12. Fora de escopo

- **Dossiê investigativo do canvas** (`DossiePedidoService`, `/app/investigacao/{id}/dossie`): não
  tocar. Tem alterações locais de outra frente que ficam como estão.
- Landing pública, API `/v1`, Completo funcional, R2 e R3.

## 13. Em aberto (não bloqueia o plano)

- Fonte de protestos no Essencial (§4.2).
- Preço final do Completo.
- Bens leves (SPU, SIGEF, INPI, BCB) no R1 ou só no R3.
- Monitoramento mensal como adicional.

## 14. Estado da implementação (2026-10-07)

- [x] Essencial completo, **só admin** (`RELATORIOS_LIBERADO_PARA=admin`): tela `/app/relatorios`, item na
      sidebar (selo "Em breve" para os demais), Ctrl+K, job por etapas, semáforo, PDF, cobrança única e estorno.
- [ ] Liberar para todos (`RELATORIOS_LIBERADO_PARA=todos` + `config:cache` + reciclar workers).
- [ ] Completo (Consultei) — só o card.

**Peças (código):** `config/relatorios.php` · `App\Models\RelatorioPedido` · `App\Services\Relatorios\{RelatorioPedidoService,
ComposicaoEssencial, AlvoRelatorio, LoteRelatorio, LeitorResultados, Semaforo, MontarRelatorio, LeituraRelatorio}` ·
`App\Jobs\Relatorios\GerarRelatorioJob` · `RelatoriosController` · `resources/views/autenticado/relatorios/index.blade.php` ·
`resources/views/reports/relatorio/essencial.blade.php` · `public/css/relatorios.css` · testes em `tests/Feature/Relatorios/`.

**Decisões tomadas na construção (divergem ou detalham o §4–§7):**

- **Chaves vendidas**, não as `_direta`: `certidao_trf`, `certidao_stj`, `certidao_mpf`, `ceat_trt`. O
  `CaminhoDiretoResolver` troca pelo robô e a leitura acha o bloco pelas duas chaves.
- **Protestos (atualizado 2026-10-07):** Sollos. O Essencial roda `protestos_resumo` (sem datas, R$ 0,28) e,
  **só se der positivo**, `protestos` (com a data de cada protesto, R$ 1,80) na etapa de processos; o PDF
  mostra uma linha só (a com datas, quando respondeu). Contrato: `docs/provedores/sollos/README.md` §7.
  **`falencias`** sai (pausada): falência vem da certidão de falência do TJ de cada UF.
- **Fonte indisponível no momento do pedido** (pausada, despublicada) vira "não consultada" e **não** acende o
  amarelo; só acende a fonte que foi tentada e não respondeu. Sem isso nenhum relatório sairia verde.
- **Processos** rodam quando a certidão do TJ **não saiu negativa** (positiva, indeterminada, "Em andamento"
  ou sem resposta) e nas UFs que só têm fonte processual. Motivo medido no smoke: as certidões do TJSP pelo
  SAJ direto são de duas etapas e voltam "Em andamento" — com "só positiva" o relatório de SP nunca teria
  processos.
- **Um lote por UF** (o motor grava um resultado por alvo por lote). O lote base usa a UF da **sede** (CNPJ)
  com federais, estaduais e municipais; o TJ da sede só entra se ela foi marcada.
- **UF do CPF:** sem UF marcada, usa a UF do endereço da base privada (nada de Skynet antes do pagamento).
- **Preço Comercial** (`margem_avulsa` `pct`): custo estimado + %, limitado ao preço de tabela. Corporativo
  assinado: custo estimado.
- **Leitura escrita:** Gemini com trava de números (só cita número longo que está nos fatos); sem chave ou
  com falha, sai texto por regra. Classe própria (`LeituraRelatorio`) — `LeituraAssistida` do dossiê não foi tocada.
- **Base privada no PDF:** só nome, nascimento, situação informada e até 3 endereços; telefone, e-mail e
  parentes ficam fora (minimização).
- PDF em Meus Arquivos (`arquivos/{user}/relatorio-…pdf`), conferência pública `rel`.

**Mapa UF → TJ (preenchido a partir das fontes liberadas):** certidões de uma etapa em SP, AL, RS, DF, RJ, MG,
BA e MS (só falência, PJ); só processos em CE, AC, AM, SC, TO, SE, PR e GO; sem cobertura nas demais. TRF4
(PR/SC/RS) e TRF6 (MG) têm processos federais. Detalhe em `config/relatorios.php`.

**Smoke real (2026-10-07, pedido #1):** Banco do Brasil 00.000.000/0001-91, UF SP, conta admin (Comercial,
R$ 0,97). Sede DF → lote base DF + lote TJSP. Certidões do TJSP "Em andamento" → processos do e-SAJ 1º e 2º
grau: 1º grau com 40 páginas na origem, **20 buscadas e "Há mais 20 páginas (cerca de 500 processos)"
declarado no PDF**; 448 + 248 processos listados (30 mostrados por tribunal). Semáforo amarelo (STJ, CEAT,
CND Estadual DF, PGFN, processos; CND Federal sem resposta). PDF de 24 páginas, ~35 min no total — a etapa de processos levou ~28 min, perto do teto de 30
(`etapa_timeout_min`), porque a expansão de páginas roda na fila `expansao`, a última, abrindo a ficha de
cada processo. Acima do teto o relatório sai com o que já chegou.

**Validação visual:** claro/escuro em desktop (1440) e celular (390), formulário identificado, grade de UFs,
preço e histórico.

**Relatório nas telas de histórico (2026-10-07):** um pedido abre 3 a 6 lotes e cada um arquiva os próprios
comprovantes (28 a 42 arquivos por pedido nos 3 primeiros). Agora o relatório é **uma linha** no histórico de
consultas (a do 1º lote; etapas num retrátil com link para cada lote) e **um item** em `/app/arquivos` (o PDF,
com os comprovantes num retrátil). Todos os arquivos continuam no disco e na cota; o PDF do relatório não é
excluível pela central (é o download de `/app/relatorios`). Lote de relatório sem pedido vira consulta comum.
Código: `RelatorioNoHistorico`, `AgrupadorRelatorios`; testes `RelatorioAgrupado{Historico,Arquivos}Test`.

## Log

- 2026-10-07 — design aprovado em conversa e escrito.
- 2026-10-07 — Essencial construído (só admin), smoke BB/SP com teto de 20 páginas e validação visual; §14.
- 2026-10-07 — protesto pela Sollos: resumo sempre, datas só se positivo.
- 2026-10-07 — Relatório agrupado: uma linha no histórico de consultas e um item em Meus Arquivos (comprovantes em retrátil); §14.
