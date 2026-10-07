---
status: pendente
atualizado: 2026-10-07
owner: Felipe
tags: [produtos, relatorios, bens, execucao, advocacia, design]
---

# R3 — Relatório de busca de bens (design para execução)

> Índice: [`README.md`](README.md). Irmão do [R1](r1-pessoa-empresa.md), que já está construído e é a
> base de código deste. Escrito em 2026-10-07 com as fontes conferidas no catálogo de produção.
> **Quem executa: leia o §12 antes de abrir qualquer arquivo.**

## 1. Objetivo

Responder **"este devedor tem o que penhorar, e onde?"** num PDF único, pedido em `/app/relatorios`,
com preço fechado antes do pagamento e entrega em minutos.

**Público:** ⚖️ advogado em fase de execução ou cobrança (primeiro na ordem de comunicação), depois
credor e imobiliária.

**Sucesso:** o cliente digita o CPF/CNPJ, marca as UFs onde quer a pesquisa de imóveis, vê o preço,
paga e baixa um PDF com o patrimônio localizado por tipo, as empresas do devedor e a origem de cada
dado, mais os próximos passos (o que pedir ao juízo: matrícula, penhora online, ofícios).

## 2. Versão e preço

Uma versão só (**Bens**). Mesmo pedido do R1 (`relatorio_pedidos.tipo = 'bens'`).

| Item | Preço Gratuito | Observação |
|---|---|---|
| Base | **R$ 99,00** | alvo + até 5 empresas em que ele é sócio |
| Empresa extra | **R$ 9,90** cada | acima de 5, até 20 |
| Pesquisa de imóveis por UF | **preço da fonte por UF** | emolumento do registro de imóveis + margem ONR, de `PesquisaPreviaBensFonte::precosPorUf()` — SP R$ 7,62 de emolumento, RJ R$ 122,39 (16×). Zero UF é permitido |

- Planos pagos: o **mesmo desconto percentual** do R1 (`margem_avulsa`) só sobre a **base e as empresas
  extras**. A pesquisa de imóveis segue o preço da própria fonte (já tem margem ONR por tier).
- Piso: nunca abaixo do custo estimado (`CustoFonte::de` + emolumentos).
- **Não consome cota.** Cobrança única no pedido, como o R1.
- 🔴 **Exige o 1º depósito** (`App\Support\Consultas\ExigeDeposito`) quando há UF marcada:
  `pesquisa_previa_bens` está em `advocacia.fontes_exigem_deposito`, e o emolumento é dinheiro de
  cartório pago pela nossa conta PJ. O R1 não passa por esse gate porque abre os lotes em modo
  `OFERTA`; o R3 tem de checar **no `store` do controller, antes de cobrar** — recusa com a mensagem
  `ExigeDeposito::MOTIVO`.
- Liberado só ao admin (`relatorios.liberado_para`), como o R1. Para os demais, card "Em breve".

## 3. Decisões (2026-10-07)

1. **Mesma tela, mesmo pedido, mesmo job do R1.** Terceiro card em `/app/relatorios` ("Busca de
   bens"); nada de tela nova nem tabela nova.
2. **Imóveis só onde o cliente marcar UF.** Cada UF é um pedido pago na origem; não existe "busca
   nacional" honesta por esse preço. A UF da sede (CNPJ) ou do endereço (base privada, CPF) vem
   pré-marcada.
3. **A rede entra no relatório**: as empresas em que o alvo é sócio (`participacao_societaria`) são
   consultadas nas bases de bens sem emolumento (SPU, SIGEF, INPI). É o que acha o bem "blindado" na
   holding. Imóvel por registro de imóveis da empresa fica fora (custo por UF × empresa).
4. **Sem semáforo de risco.** O R3 não julga o alvo: mede **patrimônio localizado**. A capa traz um
   "termômetro" por regra (§6), não cor de risco.
5. **Veículos não entram** (não temos busca de veículo por CPF/CNPJ; `confirmacao_veicular` exige a
   placa). Entra quando a Consultei for plugada, como no Completo do R1. O PDF diz isso na metodologia.
6. **Valores a receber (BCB) só para CPF**: a fonte exige data de nascimento, que sai da identificação
   do R1 (base privada → Receita). Sem data confirmada, a fonte fica "não consultada", sem travar o
   pedido em `aguardando_dados` (diferente do R1: aqui a identificação PF não é o produto).

## 4. Conteúdo

### 4.1 Identificação (etapa 1) — igual ao R1

Reusar a etapa de identificação do `GerarRelatorioJob` sem mudança: CNPJ por `cadastro`; CPF por
`investigativa_cpf` + `participacao_societaria` → `cadastro_pf`. Mesma falha com estorno total para
CNPJ inexistente. **Diferença:** CPF sem data confirmável **não** vai para `aguardando_dados` no R3 —
segue sem `bcb_valores_receber` (decisão 6).

### 4.2 Patrimônio do alvo (etapa 2)

| Grupo | Fonte (chave) | CPF | CNPJ | Observação |
|---|---|---|---|---|
| Imóveis por UF | `pesquisa_previa_bens` | ✓ | ✓ | um lote por UF marcada (`uf` no alvo); `FonteNaoIdempotente` — sem retry automático; `FonteEsperaCurta` (~1 min) |
| Imóveis da União | `spu_dados_imoveis`, `spu_certidao_imoveis` | ✓ | ✓ | |
| Imóveis rurais | `sigef_parcelas` | ✓ | ✓ | paginada (10/página, teto da origem 5) — expandir até o teto como no R1 |
| Marcas | `inpi_marcas_titular` | ✓ | ✓ | |
| Valores a receber | `bcb_valores_receber` | ✓ | — | exige `birthdate` (decisão 6) |
| Participações | `participacao_societaria` | ✓ | ✓ | já roda na identificação do CPF; para CNPJ entra aqui (empresas em que o CNPJ é sócio) |
| Sócio em SP | `jucesp_nire_socio` | ✓ | ✓ | complementa a base RFB nas juntas de SP |
| Concorrência de credores | `pgfn_devedores` | ✓ | ✓ | base própria, grátis — quem mais está cobrando |

### 4.3 Detalhe das parcelas rurais (etapa 3, condicional)

Para cada parcela devolvida pelo `sigef_parcelas` (até 10), rodar `sigef_detalhes_parcela` com
`parcela_codigo` no alvo. Sem parcela, a etapa não existe.

### 4.4 Empresas do alvo (etapa 3, em paralelo com 4.3)

Das participações **ativas** (situação cadastral ativa), as `N` de maior capital social
(`N` = 5 + empresas extras compradas). Para cada uma, um lote com alvo = a empresa (Participante
INVESTIGADO criado por `AlvoRelatorio::resolver`) e as fontes `spu_dados_imoveis`, `sigef_parcelas`,
`inpi_marcas_titular`. Sem `pesquisa_previa_bens` (decisão 3).

## 5. Arquitetura — o que muda no código do R1

Nada de tabela nova: `relatorio_pedidos.tipo` já existe (`'essencial'` hoje) e recebe `'bens'`.
Opções do pedido (UFs de imóvel, empresas extras) vão em `composicao.opcoes`.

| Peça | Mudança |
|---|---|
| `config/relatorios.php` | bloco `bens`: `precos.base` 99.00, `precos.empresa_extra` 9.90, `empresas_inclusas` 5, `empresas_max` 20, `sigef_detalhes_max` 10, listas de fontes do §4 |
| `ComposicaoBens` (novo, `app/Services/Relatorios/`) | gêmeo do `ComposicaoEssencial`: `patrimonio(tipo, ufsImoveis)`, `empresas()`, `detalhesSigef()`, `indisponiveis()`; mesmo filtro por `chavesDisponiveis()` |
| `RelatorioPedidoService` | `precificar()` ganha o tipo: para `bens`, base + empresas extras (com desconto do plano) + `precosPorUf` das UFs marcadas (sem desconto). `abrir()` checa `ExigeDeposito` quando há UF. O resto (guarda de estado, débito único, estorno total) não muda |
| `GerarRelatorioJob` | etapas por tipo: `essencial` = as quatro de hoje; `bens` = identificação → patrimônio → aprofundamento (4.3 + 4.4) → montagem. Extrair as etapas por tipo para métodos/classe de estratégia em vez de `if` espalhado |
| `LoteRelatorio` | sem mudança (já serve qualquer alvo e qualquer lista; `expandir` serve para o SIGEF) |
| `LeitorResultados` | grupos novos: `imoveis`, `imoveis_uniao`, `rural`, `marcas`, `valores`, `participacoes` |
| `TermometroBens` (novo) | regra do §6, pura e testável, no lugar do `Semaforo` |
| `MontarRelatorioBens` (novo) + `resources/views/reports/relatorio/bens.blade.php` | PDF do §7, mesmo `PdfReport`, conferência `rel` |
| `LeituraRelatorio` | aceita um `instrucao` por tipo (texto do R3 fala de penhorabilidade, não de risco). Fallback por regra próprio |
| `RelatoriosController` + view | terceiro card; formulário com UFs de imóvel (preço por UF ao lado de cada uma) e campo "empresas extras"; `orcamento` devolve o detalhamento |

## 6. Termômetro patrimonial (regra, sem IA)

| Faixa | Gatilho (qualquer um) |
|---|---|
| **Bens localizados** | imóvel na pesquisa por UF; imóvel da União; parcela rural; valores a receber > 0; marca registrada; empresa do alvo com bem localizado |
| **Indícios** | nenhum bem, mas participação ativa em empresa com capital social ≥ R$ 100 mil, ou sócio em empresa ativa em SP pela JUCESP |
| **Nada localizado** | nenhum dos dois, e todas as fontes responderam |
| **Inconclusivo** | nenhum dos dois, e alguma fonte de bem não respondeu |

A capa lista o que acendeu a faixa, com contagem por tipo. Base privada nunca entra.

## 7. PDF

Padrão `PdfReport` (DejaVu, 11 pt, hash, rodapé, conferência `rel`). Ordem:

1. Capa: termômetro, contagem por tipo de bem, alvo, UFs pesquisadas.
2. Leitura escrita (IA com trava de números; fallback por regra).
3. Identificação e vínculos (reaproveitar as seções do R1).
4. Imóveis por UF: cartório, matrícula quando a origem informa, município; "nada localizado" por UF.
5. Imóveis da União e rurais (SIGEF com detalhes das parcelas).
6. Marcas, valores a receber.
7. Empresas do alvo: uma subseção por empresa com o que foi achado nela.
8. Concorrência de credores (PGFN).
9. **Próximos passos** — texto fixo por tipo de bem achado: pedir certidão de matrícula/inteiro teor
   (com link de Consultas, compra à parte), SISBAJUD/RENAJUD/INFOJUD pelo juízo, averbação de
   penhora. Nunca prometer penhorabilidade (bem de família, impenhorabilidade legal).
10. Fontes que não responderam / não consultadas / UFs não pesquisadas.
11. Metodologia e limites: "registro em base pública não prova propriedade atual" (a pesquisa prévia
    indica indício de imóvel; propriedade só pela matrícula); veículos fora do escopo.

## 8. Falhas e estorno

Iguais ao R1 (§5.3 dele), mais:

| Situação | Resultado |
|---|---|
| `pesquisa_previa_bens` falha numa UF | a UF sai "não respondeu"; **sem estorno parcial automático** (emolumento pode ter sido cobrado na origem; reconciliação é do motor). Termômetro no máximo "Inconclusivo" se nada mais achou |
| Empresa da rede sem resposta | listada como não consultada; não muda o termômetro |
| Saldo sem 1º depósito com UF marcada | recusa no `store`, antes de cobrar |

## 9. Testes (mínimo)

- `ComposicaoBens`: CPF × CNPJ (BCB só CPF), UF sem preço fica fora, fonte indisponível listada.
- Precificação: base 99; 7 empresas = 99 + 2 × 9,90; UF somada pelo `precosPorUf`; desconto do plano
  só na base e nas empresas; piso no custo.
- `ExigeDeposito`: conta sem depósito com UF marcada recebe 422 e não é cobrada; sem UF, passa.
- Job: etapa de patrimônio abre um lote por UF de imóvel; detalhes do SIGEF só com parcela; empresas
  ordenadas por capital, limitadas a N, só ativas; CPF sem data segue sem BCB e sem `aguardando_dados`.
- `TermometroBens`: cada gatilho; base privada ignorada; inconclusivo × nada localizado.
- PDF: bytes > 1 KB, seções presentes, "registro não prova propriedade" presente.
- Tela: não-admin vê o card "Em breve" e 403 no POST; admin vê UFs com preço.

## 10. Smoke e validação

- **Smoke real** (conta admin, cobra de verdade): um CPF ou CNPJ de devedor público conhecido, com
  **1 UF barata (SP)**. Antes, medir e anotar a duração real de cada fonte (regra do projeto:
  parametrizar tempo exibido e timeout pelo medido). Registrar o pedido e o resultado no §13.
- Validação visual da tela em claro/escuro, desktop e celular (screenshot headless como no R1 — ver
  §12).

## 11. Fora de escopo

- Veículos (aguarda Consultei), aeronaves e embarcações.
- Pesquisa de imóveis por UF nas empresas da rede.
- Matrícula e inteiro teor automáticos (isso é o R2; aqui só o link para comprar).
- Dossiê investigativo do canvas: **não tocar** (`DossiePedidoService`, `LeituraAssistida`, canvas).
- Landing pública e API `/v1`.

## 12. Para quem executa (contexto que custou caro descobrir no R1)

- Ler o **§14 do R1** antes: decisões de construção, o smoke e o que o motor faz por baixo.
- Código do R1: `config/relatorios.php`, `app/Models/RelatorioPedido.php`,
  `app/Services/Relatorios/*`, `app/Jobs/Relatorios/GerarRelatorioJob.php`,
  `app/Http/Controllers/Dashboard/RelatoriosController.php`, `resources/views/autenticado/relatorios/`,
  `resources/views/reports/relatorio/`, testes em `tests/Feature/Relatorios/`.
- 🔴 A **tela `/app/relatorios` foi redesenhada por outra sessão** e estava com alterações não
  commitadas em 2026-10-07 (view, `public/css/relatorios.css`, `RelatoriosController`). Reler fresco
  antes de editar e **commitar só os próprios hunks** (índice temporário — memória
  `feedback_commit_parcial_indice_temporario`).
- Testes: `docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Relatorios/'`.
  Mockar `aceitaTipo` do catálogo (o tipo aceito depende do provider ligado no ambiente — ver
  `GerarRelatorioJobTest`). Helpers Pest são globais: prefixar (`relBens…`) e usar `function_exists`.
- Depois de mexer em job/config: `config:cache` (como `www-data`) em app, worker-1..3 e scheduler,
  `route:cache` no app se houver rota nova, e **`docker restart` dos três workers** (conferir PID com
  `docker top`). Sem isso o worker roda o código antigo.
- Sem migration nova (regra do projeto e desnecessária aqui).
- Screenshot headless: playwright em `/var/www/html/video-demo/node_modules/playwright-core` +
  chromium em `~/.cache/ms-playwright/chromium-1243/`. Sessão de admin temporária criada por tinker
  (gravar `login_web_*` numa sessão `database` e cifrar o cookie `oficialdata-session`) — **apagar a
  linha de `sessions` no fim**.
- A expansão de páginas roda na fila `expansao`, a última dos workers: no R1 a etapa de processos
  chegou a 28 dos 30 min do teto. Medir o SIGEF antes de fixar o teto da etapa do R3.
- Ao terminar: status deste arquivo, 1 linha no Log, linha no `docs/backlog.md`, card do R3 no
  `README.md` do diretório.

## 13. Em aberto (não bloqueia)

- Preço da base (R$ 99) contra o mercado (eDossiê R$ 5 a R$ 500; BuscaAtivos R$ 4.990+ com analista).
- Empresa extra: R$ 9,90 é o mesmo da UF extra do R1; revisar depois do smoke.
- Monitoramento de bens como adicional (avisar quando surgir imóvel novo).

## Log

- 2026-10-07 — spec escrita para execução em outro terminal, fontes conferidas no catálogo de produção.
