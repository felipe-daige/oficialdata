---
status: concluido
atualizado: 2026-10-20
owner: Felipe / Claude
tags: [plataforma, camada-consultas, enriquecimento-ficha-cadastral]
---

# Enriquecimento da ficha cadastral por fontes pagas

> **Status:** em andamento (spec criada 2026-07-30 · F1 e F3-persistência entregues)
> **Owner:** Felipe / Claude
> **Backlog:** entrada "Expansão das consultas avulsas" em [`../../backlog.md`](../../backlog.md)

## Contexto

A ficha do participante/cliente é preenchida por **uma única fonte**: `CadastroFonte`
(minhareceita.org, R$ 0,00), aplicada por `AtualizarFichaCadastralService::aplicar()`. A RFB cobre
razão social, nome fantasia, situação cadastral, endereço, CNAE, porte, natureza jurídica, capital
social, início de atividade e QSA.

O que a RFB **não** publica e o cliente **já compra em outras fontes**:

| Dado | Fonte paga que já entrega | Onde está hoje |
|---|---|---|
| Inscrição estadual (IE) | `sintegra` (R$ 1,00) · `jucesp_completa` (`identificadores.inscricao_estadual`) | ✅ **entra na ficha** (F1) |
| Inscrição municipal (IM) | cadeia grátis do `InscricaoMunicipalResolver` (perfil → cross-cadastro → XML `emit_im` → colheita da CND Municipal) | **já persiste** na ficha |
| Capital registrado, razão social e início de atividade | `jucesp_completa` (R$ 1,00; 2ª chamada por NIRE R$ 0,50) | ✅ **entram na ficha quando vazios** (F3) |
| NIRE, tipo societário, objeto social, histórico de atos, participantes | `jucesp_completa` | só no card — **sem coluna de propósito** (trava 3) |
| AFE / autorização de funcionamento | `anvisa_empresas` (gated, origem fora) | só no card |
| AVCB (bombeiros) | `pm_sp_licenca_bombeiros` | só no card |

**O problema é dinheiro gasto duas vezes.** O dado pago fica no `consulta_resultados.resultado_dados`
e a ficha continua vazia; na consulta seguinte a `CndEstadualFonte`/`CndMunicipalFonte` volta a pedir
o que já foi comprado, o alerta `participante_sem_ie` continua aceso e o card do alvo (que é lido do
**cadastro**, custo zero — ver [`ficha-alvo-painel.md`](ficha-alvo-painel.md)) mostra menos do que o
usuário já pagou para saber.

## Estado atual / Arquitetura

- `AtualizarFichaCadastralService` (`app/Services/Consultas/AtualizarFichaCadastralService.php`) —
  chamado por `FecharLoteService::persistirScores()` com `$dados = resultado_dados` (top-level do
  bloco cadastral **mesclado** com um bloco por fonte, chaveado pela `chave()` da fonte). Hoje só lê
  o top-level: se não houver `razao_social`/`situacao_cadastral`/`cnaes`, retorna `false` sem tocar em
  nada — ou seja, **um lote que consultou SINTEGRA sem consultar cadastro não enriquece nada**.
- **O NOME é a exceção ao preenche-se-vazio (2026-09-24).** `NomeOficialNaFicha`, chamado no começo
  de `aplicar()`, **sobrescreve** o nome da ficha com o oficial: razão social da RFB (bloco cadastral
  de topo, que só o `CadastroFonte` produz) ou nome civil do `cadastro_pf`, conferido contra o CPF do
  alvo. Motivo: a ficha é o parâmetro do próximo lote (`ConsultaController` monta o alvo de
  `razao_social`/`nome`), e o nome digitado fazia busca nominal tomar `608` faturado. Grava em toda
  ficha da conta com o mesmo documento (Cliente e Participante); o `nome` de um cliente PJ só
  acompanha quando repetia a razão (senão é contato). Nome digitado **muito** diferente do oficial
  (não é só caixa, acento ou abreviação: `NomeOficialNaFicha::parecido()`) fica em
  `origem_ref.nome_substituido` e a ficha mostra `x-aviso-nome-oficial` — no CPF isso costuma ser
  documento digitado errado. Salvar a ficha tira o aviso. Base sem fé pública (investigativa, bot)
  nunca troca o nome.
- **Aspas em volta da razão social não entram na ficha (2026-10-20).** A Receita publica alguns
  nomes entre aspas (`'' SISTAL - ALIMENTACAO DE COLETIVIDADE LTDA.''`, CNPJ 01785999000194).
  `TextoOficial::semAspasDeBorda()` tira só o par que envolve o nome inteiro, em
  `NomeOficialNaFicha` e no `razao_social` do `AtualizarFichaCadastralService`; apóstrofo interno
  (`D'AVILA`) e aspas de trecho (`"ABC" COMERCIO`) ficam. O `resultado_dados` segue com o texto cru.
- `InscricaoMunicipalResolver` (`resolver()` + `persistir()`) é o precedente pronto do que esta spec
  generaliza: resolve por cadeia de fontes grátis, grava uma vez, nunca reconsulta.
- Colunas relevantes já existentes em `participantes` e `clientes`: `inscricao_estadual`,
  `inscricao_municipal`, `capital_social`, `natureza_juridica`, `qsa`. **Não existe** coluna para
  NIRE, objeto social, AFE ou AVCB.

## Travas duras (as duas que a oferta já citava, e mais duas achadas na leitura)

1. **`AtualizarFichaCadastralService` é preenche-se-vazio.** O único volátil é `situacao_cadastral`.
   Gravar dado de fonte paga num campo que a RFB também preenche **blinda a RFB para sempre** naquele
   campo — é a mesma razão pela qual a ficha do painel é read-only exceto IE/IM. Logo: enriquecimento
   escreve **só** em campo que a RFB nunca preenche (IE/IM), ou em campo vazio quando a RFB
   comprovadamente não publicou.
2. **RFB nunca é sobrescrita.** Divergência (capital registrado na JUCESP × capital social da RFB, IE
   do SINTEGRA × IE digitada) **vira alerta/exibição de divergência**, nunca overwrite — mesmo
   desenho do `CRT_DIVERGENTE` (`ValidacaoContabilService`) e da hierarquia de regime
   (`RFB direta > matriz > estimado`).
3. **Dado sem consumidor não ganha coluna.** NIRE, objeto social, AFE e AVCB ficam no
   `resultado_dados` e a ficha os lê do **último resultado**, read-only, com data e nome da fonte.
   Coluna nova (que exige editar migration existente + ALTER manual em produção) só quando houver
   filtro, gate ou JOIN pedindo o campo.
4. **Minimização (LGPD art. 6º III).** `jucesp_ficha.participantes` traz PF de sócio (a fonte já
   descarta `cutis`). Não replicar em campo durável o que a RFB já dá em `qsa`; e nada de RG/documento
   de sócio na ficha, mesma regra do `AntecedentesSpFonte`.

## Fluxo alvo

```
FecharLoteService::persistirScores()
  └─ AtualizarFichaCadastralService::aplicar($alvo, $dados)
       ├─ (hoje) top-level da CadastroFonte  → campos da RFB, preenche-se-vazio
       ├─ (F1)  $dados['sintegra']           → inscricao_estadual, se vazia
       ├─ (F3)  $dados['jucesp_completa']    → razao_social/capital_social/inicio, se vazios
       └─ (F4)  divergências                 → alerta, nunca escrita
```

Regra de ouro do serviço: **`aplicar()` deve enriquecer mesmo sem bloco cadastral no lote.** O
early-return atual é o primeiro bug a corrigir na F1.

## Gaps / Plano de fases

- [x] **F1 — IE do SINTEGRA (e da JUCESP) na ficha — ENTREGUE 2026-07-30.** `aplicarInscricaoEstadual()`
      + `ieDeFontePaga()` em `AtualizarFichaCadastralService`; preenche `inscricao_estadual` quando
      vazia e nunca sobrescreve valor existente (digitado, EFD 0000 ou XML). O early-return virou
      `aplicarSemCadastro()`, então lote que marcou **só** SINTEGRA enriquece. Sem coluna nova, sem
      migration. 6 testes novos (`tests/Feature/AtualizarFichaCadastralTest.php`, 15 no arquivo).
      - **`ultima_consulta_em` não é estampada no caminho sem cadastro** — é o marcador de frescor da
        ficha (alertas `consulta_vencida`/`nunca_consultado`); consulta de outra natureza não pode
        apagar o aviso de ficha velha.
      - **"ISENTO" não é inscrição** e valor > 20 caracteres é descartado: o primeiro blindaria a IE
        real para sempre (campo deixa de ser vazio) e viraria param inválido na CND Estadual; o
        segundo estouraria `clientes.inscricao_estadual` (varchar 20) no meio do fechamento do lote.
- [ ] **F2 — IM: fechar o loop que falta.** A cadeia grátis já grava (`InscricaoMunicipalResolver::persistir`).
      Falta ler a IM quando ela vier de fonte **paga** já comprada (`pref_sp_ccm.ccm`), hoje ignorada.
- [x] **F3 (parte de persistência) — ENTREGUE 2026-07-30.** O bloco da JUCESP (`jucesp_completa`
      primeiro, `jucesp_ficha` como fallback dos resultados antigos) preenche `razao_social`,
      `capital_social` e `data_inicio_atividade` **quando vazios**, além da IE que já entrava.
      `aplicarJucesp()` em `AtualizarFichaCadastralService`; data em `d/m/Y` pelo `DataBr::parse`.
      - A RFB continua mandando: campo preenchido não é sobrescrito, e divergência (capital declarado
        na RFB × registrado na Junta) fica para a F4 como alerta.
      - NIRE, objeto social, tipo societário e histórico de atos **não ganharam coluna** (trava 3).
- [ ] **F3 (parte de tela) — bloco "Registro na Junta" no card do alvo.** Exibir NIRE, tipo
      societário, objeto social, total de participantes e o **histórico de atos** lidos do último
      `resultado_dados` — read-only, com data da consulta e rótulo da fonte. É o que falta para o
      dado pago aparecer fora do detalhe da consulta.
- [ ] **F4 — Divergência vira alerta.** Tipo novo `ficha_divergente` na categoria `compliance` do
      `AlertaCentralService`: capital registrado × capital social, IE do SINTEGRA × IE do cadastro,
      razão social da Junta × razão social da RFB. Severidade média (é dado desatualizado, não
      irregularidade).
- [ ] **F5 — Licenças com vigência (AFE ANVISA, AVCB).** Entram na tabela `certidoes` como documento
      com validade, reusando os alertas 15/7/1 do vertical advocacia, em vez de virar coluna de ficha.
      Depende do `anvisa_empresas` voltar a responder `200`.

## Testes

- `tests/Feature/AtualizarFichaCadastralTest.php` — arquivo existente, é onde F1/F3 entram.
- Casos obrigatórios da F1: IE vazia recebe a do SINTEGRA · IE existente **não** é sobrescrita · lote
  sem bloco cadastral ainda enriquece · SINTEGRA `INDETERMINADO`/`NAO_ENCONTRADA` não grava nada ·
  `jucesp_ficha` como fallback de IE · nada é gravado em CPF.
- Roteiro manual: consultar um CNPJ marcando **só** SINTEGRA, e conferir a IE na ficha do painel
  (`/app/consultas`) e no CRUD do participante.

## Decisões já tomadas

- **2026-07-30** — enriquecimento **não** cria coluna nesta v1 (trava 3). NIRE/objeto social/AFE/AVCB
  ficam no `resultado_dados`, exibidos read-only.
- **2026-07-30** — divergência é alerta, nunca overwrite (trava 2), espelhando `CRT_DIVERGENTE`.
- **2026-07-28** — a ficha do painel é read-only exceto IE/IM, exatamente porque valor digitado
  blinda a RFB ([`ficha-alvo-painel.md`](ficha-alvo-painel.md)).

## Decisões em aberto

- **Capital social: RFB ou Junta?** A RFB publica capital declarado; a JUCESP, o registrado. Quando os
  dois existem e divergem, a ficha mostra qual como principal? (proposta: RFB principal, Junta ao lado
  no bloco da Junta + alerta `ficha_divergente`).
- **F5 depende de produto:** AFE/AVCB como "certidão com validade" muda o contador de certidões
  vencendo do cliente. Confirmar antes de escrever.

## Log de progresso

- 2026-10-20 — Aspas em volta da razão social da Receita deixam de ir para a ficha
  (`TextoOficial::semAspasDeBorda`). Único caso na base (cliente 643, conta 1) corrigido à mão.
  Testes: `TextoOficialAspasTest` + 1 caso novo em `NomeOficialNaFichaTest`.
- 2026-09-24 — **Nome oficial passa a sobrescrever a ficha** (`NomeOficialNaFicha`): razão social da
  RFB e nome civil do `cadastro_pf`, com aviso quando o nome digitado era muito diferente. Testes em
  `tests/Feature/Consultas/NomeOficialNaFichaTest.php` (25) + `AtualizarFichaCadastralTest` ajustado.
- 2026-07-30 — **F3 (persistência) entregue junto com a saída da ficha simples da vitrine.** Só a
  `jucesp_completa` vende agora, então ela virou a fonte de enriquecimento societário: `razao_social`,
  `capital_social` e `data_inicio_atividade` entram quando VAZIOS. A `jucesp_ficha` fica como fallback
  de leitura por causa dos resultados comprados antes de hoje. Falta a parte de TELA (bloco "Registro
  na Junta" com NIRE, objeto social e histórico de atos). Suíte verde (844 testes / 4.052 asserções).
- 2026-07-30 — **F1 entregue**: IE do SINTEGRA/JUCESP entra na ficha (preenche-se-vazio), lote sem
  bloco cadastral deixou de ser descartado e "ISENTO"/valor longo são recusados. Suíte Consultas +
  Advocacia + ficha verde (826 testes / 3.986 asserções). Validação manual pendente: consultar um CNPJ
  marcando só SINTEGRA e conferir a IE no painel e no CRUD.
- 2026-07-30 — spec criada. Levantado que `aplicar()` tem early-return que ignora lote sem bloco
  cadastral (bug que bloqueia qualquer enriquecimento por fonte paga isolada) e que a IE do SINTEGRA
  já chega normalizada no `resultado_dados` desde o cutover, sem nunca ter sido persistida.
