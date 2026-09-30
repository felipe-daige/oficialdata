---
status: concluido
atualizado: 2026-09-30
owner: Claude
tags: [produtos, comercial, trial, saldo, onboarding, admin]
---

# Bônus de qualificação — "ganhe até R$ 50"

> **Status:** no ar desde 2026-09-30.
> **Substitui:** o trial automático de signup (Corporativo 30 dias + R$ 20, desde 2026-09-09).

## Por quê

O cadastro concedia R$ 20 + Corporativo por 30 dias a qualquer um. Medido em produção em
2026-09-30 (37 trials):

| | |
|---|---|
| Saldo concedido | R$ 720 |
| Saldo gasto (preço de tabela) | R$ 199 — **16 das 37 contas não gastaram nada** |
| Custo real de provedor dessas contas | R$ 81 (~40% do valor de face) |
| Compraram depois | 6 (16%), R$ 1.500 no total |
| Gasto médio de quem não comprou | R$ 3,43 |

4 dos 6 compradores gastaram exatamente R$ 20 e compraram em seguida (12 min a 4 dias). O saldo
funciona; o problema é entregá-lo sem receber nada em troca. A troca nova: **o saldo paga
informação comercial (formulário) e uma conversa de venda (atendimento).**

## Regra de negócio

1. **Todo cadastro novo nasce Gratuito, com R$ 0 e sem trial.** Nada de Corporativo emprestado.
2. **Formulário completo → R$ 10 na hora**, como saldo promocional.
3. O pedido cai numa **fila de triagem no admin**. O admin decide o caminho:
   `reuniao` · `whatsapp` · `negado`.
4. **Atendimento concluído (reunião realizada OU atendido pelo WhatsApp) → até +R$ 30**, valor
   informado pelo admin (pré-preenchido com o teto, 0 ≤ v ≤ teto). Nunca antes da conversa.
   Teto era R$ 40 até 2026-09-30 (máximo total caiu de R$ 50 para R$ 40).
4a. **Horário da conversa:** o cliente sugere dia útil + hora no formulário
   (`respostas.reuniao_sugerida`, horário de Brasília); o admin confirma ou ajusta ao marcar
   `reuniao` (`trial_qualificacoes.reuniao_em`, UTC — obrigatório nessa transição) e o cliente vê o
   horário confirmado em `/app/ganhe-saldo`. Não há e-mail de confirmação.
5. `negado` → fica com os R$ 10. O usuário nunca vê a palavra "negado".
6. **Saldo promocional expira 30 dias** depois da última concessão. Os R$ do atendimento renovam os 30 dias
   do balde inteiro.
7. O plano efetivo **continua Gratuito** em todo o fluxo. Bônus é só saldo.
8. **Trials em curso seguem até vencer.** Nada retroativo.
9. **Elegível:** conta cujo dono nunca teve trial (`trial_used = false`) nem bônus. Quem já teve
   R$ 20 de trial não responde. Cadastro antigo que nunca recebeu trial é elegível.
10. **Só o dono da conta envia** (`isOwner()`). O saldo é do dono.
11. **Exige e-mail confirmado** para enviar o formulário.

Comunicação: "Crie sua conta grátis e ganhe até R$ 50 em consultas". O "até" é honesto porque o
segundo degrau é condicional e de valor variável.

### Trial × Gratuito — o que o usuário novo deixa de ter

Preço é **idêntico** nos dois (custo, margem e piso de R$ 1 da investigação leem
`EntitlementService::planoContratado()`, e trial não é contrato). Limite de clientes e de
monitorados: ilimitado nos dois. O que o trial dava a mais eram recursos do Corporativo: BI
completo, export CSV/Excel, tokens de API, agenda `.ics`, Clearance Full, histórico do score,
retenção ilimitada (vs 6 meses), 500 GB (vs 250 MB) e PDF sem marca d'água. Esses recursos passam
a ser argumento de assinatura.

## Formulário (`/app/ganhe-saldo`)

No máximo 8 blocos, quase tudo clique, um só texto livre. O cadastro já pergunta persona,
objetivo, volume/mês e desafio — **não repetir**.

| # | Campo (`respostas.*`) | Tipo | Obrigatório |
|---|---|---|---|
| 1 | `ferramenta_atual` (Jusbrasil, Jusfy, despachante, planilha/manual, outra) + `gasto_mensal` (faixas) | seleção | sim |
| 2 | `tamanho_operacao` (faixas de clientes/CNPJs/processos) + `usuarios` (faixas) | seleção | sim |
| 3 | `consultas_prioritarias` (certidões, processos, bens/imóveis, CNPJ/fiscal, notas) | checkbox | sim (≥1) |
| 4 | `decisor` (eu decido / divido com sócio / outra pessoa) | seleção | sim |
| 5 | `prazo_decisao` (este mês / até 3 meses / só pesquisando) | seleção | sim |
| 6 | `como_conheceu` (indicação, Google, Instagram, anúncio, LinkedIn, outro) | seleção | sim |
| 7 | `site_ou_instagram` | texto curto | não |
| 8 | `resolver_agora` | texto livre (≤ 1000) | sim |
| + | `disponibilidade`: dias úteis × turnos (manhã/tarde/noite) | checkbox | sim (≥1) |

Opções e faixas ficam em **`config/bonus_qualificacao.php`** (fonte única — view e validação leem
dali). Validação é backend (`FormRequest`), whitelist de valores.

Depois do envio, a página vira **acompanhamento**:

| status | O usuário lê |
|---|---|
| `respondido` | R$ 10 liberados · "Em análise, a gente te chama em breve" |
| `reuniao` | "Vamos marcar uma conversa no horário que você indicou" |
| `whatsapp` | "Vamos te chamar pelo WhatsApp" |
| `concluido` | "+R$ X liberados" + validade |
| `negado` | "Seu pedido foi analisado. Você segue com os R$ 10 até dd/mm." |

## Onde o convite aparece

Some para quem já enviou ou não é elegível. Gate único: `BonusQualificacao::elegivel($user)`.

- Card no topo do Dashboard: "Responda 8 perguntas e ganhe até R$ 50".
- Topbar: com saldo R$ 0 e elegível, ao lado do chip de saldo, link "Ganhe até R$ 50"
  (`data-no-active`, repintado pelo `topbar.js` no `spa:navegou`).
- Aba **Ganhe saldo** na família "Assinatura e saldo" (`App\Support\AbasConta`, visível a `isOwner()`).
- Ctrl+K (`App\Support\PaletteRegistry`), mesmo gate.
- Mensagem de sucesso do cadastro e `BoasVindasNotification`: trocar "trial ativo com R$ 20" pelo
  convite.
- Landing: subtítulo do CTA "Criar conta grátis" → "e ganhe até R$ 50 em consultas".

## Admin (`/app/admin/qualificacoes`)

Grupo **Comercial** no `App\Support\AdminNav` + Ctrl+K admin.

- **Lista:** filtro por status, contador de pendentes (`respondido`), ordenação padrão coloca
  `decisor = eu` + `prazo_decisao = este mês` no topo, depois mais antigo primeiro.
- **Ficha:** respostas, disponibilidade, dados do cadastro (persona, objetivo, volume, desafio,
  telefone), link `wa.me` com mensagem pronta, e **sinal de duplicidade**: outros usuários com o
  mesmo telefone, CPF ou documento (CNPJ). Só informa, não bloqueia.
- **Ações** (POST, `is_admin`, observação opcional):
  - `triagem` → `reuniao` | `whatsapp` | `negado` (só a partir de `respondido`; pode trocar entre
    `reuniao`/`whatsapp` enquanto não concluído).
  - `concluir` → valor (default = teto) — só de `reuniao`/`whatsapp`; libera o saldo.
- Ficha do usuário (`/app/admin/usuarios/{id}`) mostra status + valores do bônus.

## Dados

### Tabela `trial_qualificacoes`

Na migration existente `0001_01_01_000000_create_users_table.php` (onde vivem `users` e
`accounts`) — **nunca migration nova**. Em prod: `CREATE TABLE` manual.

| coluna | tipo | nota |
|---|---|---|
| `id` | bigserial | |
| `account_id` | FK accounts, **UNIQUE** | uma por conta |
| `user_id` | FK users | quem respondeu (= dono) |
| `respostas` | jsonb | ver formulário |
| `status` | string | `respondido` · `reuniao` · `whatsapp` · `negado` · `concluido` |
| `valor_formulario` | decimal(10,2) | concedido no envio |
| `valor_atendimento` | decimal(10,2) null | concedido no `concluir` |
| `triado_por` / `triado_em` | FK users null / timestamp null | |
| `concluido_por` / `concluido_em` | FK users null / timestamp null | |
| `observacao_admin` | text null | |
| `created_at` / `updated_at` | timestamp | |

Model `TrialQualificacao`. Registrar em `docs/plataforma/schema.md` no mesmo commit.

### Coluna `users.bonus_expira_em`

`timestamp null`, na mesma migration. Em prod: `ALTER TABLE users ADD COLUMN`.

### Config

`config/bonus_qualificacao.php`: `valor_formulario` (10), `teto_atendimento` (30),
`validade_dias` (30), `secoes` + `perguntas` (fonte única de pergunta, opções, `multipla` e `se` —
pergunta condicional à área), horários da reunião. View, validação e fila do admin desenham a partir
dela. Chave de opção é o que fica gravado: acrescentar, nunca renomear. Envios antigos (resposta
escalar, grade `disponibilidade`) continuam legíveis na fila.

## Saldo

O balde promocional já existe: `trial_credits_granted/remaining/expired`, consumido **antes** do
saldo pago (`SaldoService` ~l.132), devolvido no estorno (~l.225), expirado por
`trial:expirar-saldo` (diário 01:00). Hoje ele só vence com `trial_expires_at` — e setar essa
coluna liga o Corporativo via `User::hasActiveTrial()`. Por isso o bônus **usa o balde mas não o
relógio do trial**:

- **`SaldoService::concederBonusQualificacao(User $user, float $valor, string $descricao, ?Model $source)`**,
  em `DB::transaction` + `lockForUpdate`:
  - soma em `credits`, `trial_credits_granted` e `trial_credits_remaining`;
  - `bonus_expira_em = max(bonus_expira_em, now() + validade_dias)`;
  - `logTransaction` tipo **`bonus_qualificacao`**, descrição com valor e validade;
  - **não toca** `trial_used`, `trial_started_at`, `trial_expires_at`, `trial_source`.
- **`trial:expirar-saldo`** passa a pegar também `bonus_expira_em <= now()` com
  `trial_credits_remaining > 0` (reusa `expireTrialBalance`).
- Idempotência é de **estado**, não de botão: o envio só concede se não existe linha para a conta
  (UNIQUE + lock → 2º envio devolve 409); `concluir` só concede saindo de `reuniao`/`whatsapp`
  com `valor_atendimento` nulo, sob lock da linha.
- Aviso de concessão do atendimento: e-mail (`BonusAtendimentoLiberadoNotification`). O sino ficou de fora: a Central de Alertas é de alertas fiscais/processuais e recalcula/auto-resolve por regra.
- Estorno de consumo repõe o balde enquanto o bônus vale (`SaldoService::promocionalVigente`).

⚠️ `trial_credits_*` passa a significar "saldo promocional", não "saldo de trial". Não renomear
colunas agora (Admin, Marketing e Analytics leem); anotar nos docblocks.

## O que sai

- `AuthController::createTrialAccount`: remover `grantTrial(...)`; mensagem de sucesso sem trial.
- `EmailVerificationController` (l.67 e l.147): remover `liberarTrialPendente()`; mensagem fica
  "E-mail verificado com sucesso." (pode apontar para `/app/ganhe-saldo`).
- `SaldoService::liberarTrialPendente`: apagar (sem outro chamador).
- `BoasVindasNotification`: sem saldo/validade de trial; convite para o formulário.
- `SaldoService::grantTrial`, `config/trial.php` e `hasActiveTrial()` **ficam**: servem aos trials
  em curso e à concessão manual do admin.
- `AdminAnalyticsService`: funil de trial passa a ter também o funil do bônus (enviados, triados,
  concluídos, convertidos). Pode ser fase 2.

## Riscos

- **Conta duplicada por R$ 10:** aceito (custo real ~R$ 4). A defesa é e-mail confirmado + sinal
  de duplicidade na triagem, que corta os R$ 40.
- **Fila parada:** usuário respondeu e ninguém triou. Contador no admin; alerta de pendência
  > 2 dias úteis pode vir depois.
- **Colaborador de conta com dono elegível:** não vê o convite (gate `isOwner()`).
- **Trial em curso + formulário:** inelegível (`trial_used = true`).

## Testes (Pest, TDD)

- Cadastro novo: saldo 0, `trial_used = false`, `planFor()` = Gratuito.
- Confirmar e-mail não concede nada.
- Envio válido: +R$ 10, linha `respondido`, `bonus_expira_em ≈ +30d`, plano segue Gratuito.
- Reenvio: 409, saldo inalterado. Envio sem e-mail confirmado: bloqueado.
- Inelegíveis: `trial_used = true`; colaborador (não dono).
- Validação: valor fora da whitelist → 422; campo obrigatório ausente → 422.
- Triagem: só admin; só a partir de `respondido`.
- Concluir: libera v; v > teto → 422; 2º concluir não soma; `negado` não conclui.
- Expiração: `trial:expirar-saldo` zera balde de bônus vencido; não mexe em bônus válido.
- Consumo: débito sai do promocional antes do pago; estorno devolve ao promocional.
- Gate do convite: some depois do envio e para inelegível.

## Registro ao entregar

- `CLAUDE.md`: seção de trial de signup (2026-09-09) e "Cobrança vigente" → nova regra.
- `docs/comercial/precos-planos/README.md` (local) e memory `project_planos_estrategia.md`.
- `docs/produtos/admin/README.md`: tela de qualificações.
- `docs/plataforma/schema.md`: `trial_qualificacoes` + `users.bonus_expira_em`.
- `docs/backlog.md`: 1 linha.
- Deploy: `CREATE TABLE` + `ALTER TABLE` manual, `route:cache`, `config:cache` em
  app/worker/scheduler **+ `queue:restart` com checagem de PID**.

## Log

- 2026-09-30 — spec escrita a partir do brainstorming com Felipe (medição de trials em prod,
  seções 1–3 aprovadas).
- 2026-09-30 — entregue: tabela + `bonus_expira_em` (delta manual em prod), saldo promocional com
  relógio próprio, `BonusQualificacaoService`, `/app/ganhe-saldo`, convite no Dashboard/topbar, fila
  `/app/admin/qualificacoes`, cadastro sem trial. Toda a copy pública (landing, soluções, dúvidas,
  preços, llms.txt, API docs, catálogo PDF, SEO do /cadastro) passou a ler `TrialOferta`. Exceção
  mora em `App\Services\Comercial\BonusQualificacaoRecusado`.
- 2026-09-30 — `/app/ganhe-saldo` avisa, no formulário e no acompanhamento, que o bônus não cobre
  emolumento de cartório: pesquisa prévia, matrícula, inteiro teor e Cenprot só abrem depois do 1º
  depósito. O aviso só descreve a regra, que já era aplicada em `ExigeDeposito` (lista `advocacia.fontes_exigem_deposito`).
- 2026-09-30 — formulário refeito: 3 blocos (sobre você · consultas · contratação e conversa),
  perguntas por área (especialidades, regimes, operações imobiliárias), volume mensal, maior dor,
  canal preferido; `ferramenta_atual` e `como_conheceu` viraram múltipla escolha; grade dia × turno
  trocada por dia + hora sugeridos; admin confirma em `reuniao_em` (coluna nova, ALTER manual em
  prod). Teto do atendimento 40 → 30. Opções em botões de toque de 44px, layout de uma coluna no
  celular; pergunta condicional por CSS `:has()`, validada igual no servidor.
