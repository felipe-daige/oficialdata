---
status: concluido
atualizado: 2026-08-02
owner: Felipe
tags: [verticais, advocacia, feats, partes-do-processo]
---

# Partes acionáveis (ficha + consulta da parte contrária)

> **Status:** F1–F4 entregues (2026-08-02) · F5 pendente (fase de risco, ver abaixo)
> **Owner:** Felipe
> **Índice:** [`README.md`](README.md)

## Contexto

O card **Partes** do processo mostra o polo como texto morto. Duas ações naturais nascem ali e
nenhuma existe:

1. **Ir para a ficha** de quem já é cliente/participante do usuário. O card lateral "No seu
   cadastro" mostra o nome e **não linka** para `/app/cliente/{id}` nem para o perfil do
   participante. Uma linha de código.
2. **Consultar a parte contrária.** Todo o catálogo à la carte do vertical advocacia já existe
   (protestos, falências, certidões TRF/STJ/MPF, Jucesp, CEIS/CNEP, CADE…). A pergunta "quem é esse
   réu?" nasce exatamente aqui, e o upsell no contexto vale mais que o mesmo botão num menu.

## O obstáculo real — o polo vem sem documento

O e-SAJ manda o polo como **texto único, com nome e advogados grudados**, sem CPF/CNPJ:

```
"reqdo": "Via Allegro Veiculos e Pecas Ltda Advogado:  Vitor Eduardo Gaio Teixeira Coelho   Advogado:  Paulo Roberto Joaquim dos Reis"
```

E os rótulos variam por classe processual (`autor`, `reqte`, `reqdo`, `exectdo`, `indiciado`,
`fiadterc`), com `null` nos não aplicáveis. Preenchimento no corpus: `reqte` 118/201, `reqdo`
36/201, `exectdo` 23/201, `autor`/`advogado`/`fiadterc`/`indiciado` **0/201**.

**Sem documento não há consulta.** Toda a camada de consultas endereça CPF/CNPJ — nome não é chave.
Fingir que dá certo levaria a consultar homônimo e cobrar por isso.

## Estado atual

**F1–F3 entregues em 2026-08-02.** O obstáculo do documento continua de pé e é o que trava F4/F5.

## Plano de fases

- [x] **F1 — linkar o que já é cadastro.** Card "No seu cadastro" virou link para
      `/app/cliente/{id}` ou `/app/participante/{id}`. Era texto morto.
- [x] **F2 — separar nome de advogado** (`PolosProcesso::legiveis()` + `advogados()`). O corte é em
      `Advogad[oa]s?:` — regex só com "Advogado" perderia as advogadas, que são metade do corpus.
      Nome em destaque, advogados em linha secundária, badge de polo ativo/passivo (papel fora do
      vocabulário fica **sem** polo em vez de ser chutado).
- [x] **F3 — match ÚNICO obrigatório** (`PolosProcesso::noCadastro()`). Normaliza maiúscula, acento,
      pontuação e sufixo societário (`LTDA`/`S/A`…) — sem isso nenhum match aconteceria na prática.
      Duas correspondências ⇒ **null**, nunca a primeira. Nome com menos de 6 caracteres úteis não
      casa (colaria em "Silva", "Banco").
- [x] **F4 — botão "Consultar esta parte"** habilitado **só** quando há documento conhecido.
      `PolosProcesso::noCadastro()` passou a devolver o `documento`, e só quando ele é CPF ou CNPJ
      **completo** (11/14 dígitos) — documento truncado ou mascarado cobraria e voltaria sem
      resultado. O botão aponta para `/app/consultas?documento=…`, que é o prefill que o painel à
      la carte já resolvia: **nenhuma fonte pré-marcada e nenhum segundo caminho de cobrança** —
      quem escolhe o que comprar é o usuário.
- [ ] **F5 — resolver documento a partir do nome.** Só com fonte que aceite nome (Jucesp por nome,
      por exemplo) e **sempre** com confirmação humana antes de cobrar. Fase de risco: entra por
      último, ou não entra.

## Testes

Em `tests/Feature/Monitoramento/PartesEVigilanciaTest.php`.

- [x] Parser separa nome e advogados do texto REAL do corpus (inclusive "Advogada:").
- [x] Polo com dois advogados devolve os dois; polo sem advogado não é estragado.
- [x] Papel fora do vocabulário fica sem polo; polo vazio/não-string é ignorado.
- [x] Nome com grafia diferente casa com o cadastro e vira link.
- [x] **Duas** correspondências não oferecem link nenhum.
- [x] Cadastro de outro usuário nunca casa; nome curto demais não casa.
- [x] O card "No seu cadastro" leva à ficha.
- [x] Parte com cadastro E documento completo ganha o botão, apontando para o painel à la carte.
- [x] Parte sem documento, com documento truncado, ou fora do cadastro **não** ganha botão.

## Decisões já tomadas

- **Nome não é chave.** Consulta só com documento conhecido. Herda a regra do
  `CnpjMascaradoResolver` (match único obrigatório, colisão degrada para "não identificado").
- **Sem cadastro automático da parte contrária.** Polo não vira `Participante` sozinho: encheria o
  cadastro do usuário com nomes sem documento e quebraria os contadores de carteira.

## Decisões em aberto

- Consultar parte contrária deve **criar** o participante ao final (para o resultado ter onde
  morar), ou ficar como consulta avulsa? Hoje a camada de consultas grava no alvo — precisa de alvo.
- Advogado da parte contrária é dado útil (quem litiga contra o escritório) — vale virar entidade
  ou fica como texto?

## Log de progresso

- 2026-08-01 — doc aberto a partir da auditoria do corpus.
- 2026-08-02 — **F4 entregue.** O botão só existe com documento conhecido e reusa o prefill
  `?documento=` do painel à la carte. Isso também **resolve a decisão em aberto** sobre onde o
  resultado mora: como o botão exige cadastro, o alvo já existe — não há consulta órfã nem
  cadastro automático de parte contrária.
- 2026-08-02 — **F1–F3 entregues.** `PolosProcesso` ganhou `legiveis()`, `advogados()` e
  `noCadastro()`; card de Partes reescrito e "No seu cadastro" virou link.
  ⚠️ Achado de schema: `participantes` **não tem** coluna `nome` (só `razao_social` e
  `nome_fantasia`) — selecioná-la derrubava a query inteira e a tela junto.
