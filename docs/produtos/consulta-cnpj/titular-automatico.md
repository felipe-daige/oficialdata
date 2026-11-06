---
status: em-andamento
atualizado: 2026-11-06
owner: Felipe + Claude
tags: [produtos, consulta-cnpj, investigacao, cadastro]
---

# Titular automático — o dono do telefone ou da placa vira cadastro sozinho

## Telefone avulso: titular vira Cliente — 17/10/2026

- [x] Pedido vigente do Felipe: **telefone não pede associação antes da busca**. O CPF/CNPJ retornado identifica o titular a cadastrar como Cliente, com nome, telefone e endereço disponíveis. A consulta usa uma referência provisória interna enquanto processa; ela não afirma titularidade da empresa própria.
- Consultas web avulsas de uma única fonte `titular_telefone` e um alvo (inclusive deep links antigos) recebem `resultado_resumo.telefone_direto`. O job não cria o participante relacionado do contrato anterior neste caso. API, monitoramento e consultas combinadas conservam seus contratos.
- Depois de consumir os estornos da referência provisória e fechar o lote, `FecharLoteService` chama `ConcluirTelefoneDireto`. O serviço valida documento completo e nome devolvidos pela fonte, finalidade do lote, conta e limite de clientes; serializa pela conta e reaproveita Cliente pelo documento. Fonte/bot não é consultado novamente.
- Novo Cliente usa `EntitlementService::firstOrCreateClienteComCap`, trilha LGPD e `FichaAlvoDescoberto::aplicarFicha`/`DocumentosNomeados::ficha`. Aproveita os dados efetivamente retornados: logradouro, número, complemento, bairro, município/UF, CEP e telefone. Cliente existente mantém os valores manuais e recebe apenas lacunas. A consolidação de participante existente segue os triggers já usados ao promover CPF a Cliente; não se cria outro Cliente para o mesmo documento na conta.
- Resultado passa a `cliente_id`/`alvo_documento` do titular, com contexto correspondente; contexto provisório é guardado apenas como trilha da solicitação. Sem documento/nome suficientes ou no limite do plano, mantém o resultado pago e informa a pendência, sem vincular a linha ao solicitante nem inventar cliente. Reprocessar a conclusão não repete compra, lote nem cadastro.
- `cadastro_titular` aparece na ficha do resultado. Não equivale a confirmação oficial de titularidade: permanece a ressalva do dado privado.
- 🔴 **O cadastro grátis roda no SOLICITANTE, e sai do nível de cima quando a linha troca de dono** (`App\Support\Consultas\PayloadSolicitanteTelefone`, 06/11/2026). `CatalogoFontesAvulsas::fontesExecutaveisPara()` injeta a fonte `cadastro` em todo alvo PJ, e o alvo original aqui é o CNPJ de quem pede a busca — o próprio escritório. ⚠️ **Ela não alimenta o pedido:** `TitularTelefoneFonte::params()` manda à origem só `argumento` (o telefone); a UF e o endereço do solicitante ficavam no `_alvo_contexto` apenas pelo allowlist do `PersistenciaCnpj`, para o "consultar novamente". Medido em 06/11/2026 — nesta seleção o cadastral é chamada à toa e deve ser dispensado; a quarentena é o que impede o estrago enquanto ele roda. Como `ResultadoDetalhePresenter::blocoCadastro()` abre o card só de ver `razao_social`/`situacao_cadastral`/`cnaes`/`qsa`, e `HistoricoConsultaPresenter` rotula a linha por `razao_social` do payload, o resultado do CPF da titular exibia situação cadastral ATIVA, QSA, regime e endereço do escritório (lote #1081; 4 de 4 lotes `telefone_direto` da base). O payload não é apagado: vira `_solicitacao_telefone.cadastro`, e `consultas_realizadas`, `_fontes_meta` e `_rede_execucao.fontes` passam a listar só `titular_telefone` — a tela deixa de anunciar "Situação Cadastral e Análise Fiscal" entregue para aquele CPF. Vale também no caminho de pendência, em que a linha fica sem alvo nenhum. Sem efeito em dinheiro: o `cadastro` é R$ 0 e `billable: false`.

Log: 17/10/2026 — Telefone sem associação no modal e titular salvo automaticamente como Cliente, com resultado vinculado ao documento retornado. Testes isolados de cadastro, endereço, duplicidade, conta alheia, documento inválido, limite e fechamento/estorno aprovados; revisão desktop/celular claro/escuro sem chamada paga. Os itens abaixo registram o contrato anterior, ainda aplicável às consultas combinadas/placa.

Pacote D da rodada de 2026-10-02 (A: nome da PF + UF + spinner · B: atalho direto ·
C: [histórico por identificador](historico-por-identificador.md) · D: este).

## Problema

Quando a busca reversa acha quem é o titular de um telefone (`titular_telefone`) ou o proprietário
de uma placa (`confirmacao_veicular`), o resultado mostra uma linha por pessoa com um seletor de 3
opções ("Parte relacionada a…", "minha empresa", "Cadastrar como Cliente") e o botão **Guardar**.
O usuário leigo pula esse passo: queria só a consulta. A pessoa descoberta morre na tela, e o
canvas de investigação dela nunca mostra o telefone, porque o canvas só procura buscas feitas
PARA o documento, não as que o NOMEARAM.

Medido em 2026-10-06: 14 buscas de telefone (9 com titular), 11 de placa, 4 de e-mail.

## Decisões (Felipe, 2026-10-06)

- **Telefone e placa salvam sozinhos.** A fonte aponta UMA pessoa (titular; proprietário e, se
  diferente, possuidor), e a consulta já foi paga.
- **E-mail continua manual, com um clique.** A origem devolve uma LISTA de cadastros associados,
  sem método declarado (o smoke de 2026-08-27 trouxe quem não era o dono de um e-mail pessoal).
  Salvar a lista encheria o cadastro de homônimos. O seletor some; o vínculo segue a regra abaixo.
- **Regra de vínculo:**
  - alvo da consulta é um cliente → participante ligado a ESSE cliente;
  - alvo é a empresa própria (padrão do atalho sem alvo escolhido) → ligado à empresa própria;
  - alvo é participante → ligado ao `cliente_id` desse participante;
  - documento já é cliente ou participante da conta → não cria nem muda vínculo;
  - documento é o do próprio alvo → nada.
- **Abordagem: salva quando o resultado chega, no servidor** (no job), não quando alguém abre a
  tela. Regra de negócio no backend; funciona mesmo que ninguém abra o resultado.

## Componentes

### 1. Action `App\Actions\Consultas\GuardarDocumentoDescoberto`

Extraída de `ConsultaController::guardarDocumentoDoResultado` (hoje ~110 linhas no controller),
sem mudar o comportamento do endpoint:

- valida que o documento foi devolvido por este resultado (`DocumentosNomeados::contem`);
- documento já cliente/participante da conta → devolve a ficha existente (`status: existente`);
- PF exige a finalidade do lote (`consulta_lotes.sensivel_finalidade`, mesma guarda de hoje);
- cria participante `papel = investigado` (o documento veio de busca investigativa) ou cliente
  (`novo_cliente`), e aplica a ficha descoberta (`DocumentosNomeados::ficha` → endereço etc.);
- devolve `{status: criado|existente|pulado, tipo, id, motivo?}`.

O endpoint vira um adaptador HTTP fino sobre a Action. O `origem_ref` do participante ganha, no
caminho automático, `{"automatico": true, "resultado_id": <id>}` além da trilha LGPD de hoje.

### 2. Salvamento automático — `App\Services\Consultas\TitularAutomatico`

Chamado no `ProcessarConsultaJob` logo depois de `PersistenciaCnpj::gravar` de
`titular_telefone` ou `confirmacao_veicular` com sucesso.

Pula (sem erro, com log `info`) quando:

- o lote tem `origem = ConsultaLote::ORIGEM_API` — integração por sistema não ganha cadastro
  que não pediu;
- a fonte não devolveu documento válido E nome;
- o documento é o do alvo;
- é PF e o lote não tem finalidade declarada (o botão manual continua na tela);
- o alvo não tem cliente resolvível pela regra de vínculo.

Falha ao salvar **nunca derruba a consulta**: `try/catch`, `Log::warning`, segue o job.

Idempotente: reprocessar o mesmo resultado não cria segundo participante (a Action já devolve
`existente` para documento da conta).

### 3. Tela do resultado

`ResultadoDetalhePresenter` (blocos `titular_telefone` e `confirmacao_veicular`):

- documento já salvo pelo automático → linha
  "**Lucia Devecchi** (CPF …) guardada como parte relacionada a **sua empresa** ·
  [Abrir ficha] · [Desfazer]";
- documento já era da conta antes → selo "No seu cadastro" (como hoje) + [Abrir ficha];
- automático pulou (PF sem finalidade, etc.) → botão **Guardar** de um clique, sem seletor.

`titular_email`: cada candidato com **Guardar** de um clique, vínculo pela regra; sem seletor.

**Desfazer** — `POST /app/consulta/resultado/{resultado}/desfazer-titular`:
apaga o participante só se `origem_ref.automatico = true`, `origem_ref.resultado_id` é este
resultado, é da conta, e ele ainda não tem notas, processos, consultas próprias nem monitoramento.
Caso contrário, 422 com texto de gente: "Não dá para desfazer: esta pessoa já tem consultas ou
processos. Você pode editar a ficha." + link.

### 4. Canvas de investigação

`GrafoService::buscasReversasPorDocumento` passa a trazer também os resultados em que o documento
é o TITULAR — `resultado_dados->'titular_telefone'->>'titular_documento'` e
`confirmacao_veicular.proprietario_documento`/`possuidor_documento` — além dos feitos PARA ele.
No canvas do titular aparece o nó do telefone/placa ligado a ele, com a explicação que já existe
("a base aponta, não prova titularidade"). Escopo de conta igual ao de hoje.

## Fora de escopo

- Salvar automaticamente candidatos de e-mail.
- Retroativo: as 9 buscas de telefone já feitas não são processadas (pode virar comando depois).
- Mudar o vínculo de quem já está no cadastro.

## Testes

- Action: endpoint manual com o mesmo comportamento (testes atuais do `guardarDocumentoDoResultado`
  verdes); documento existente não duplica.
- Automático: cria participante ligado ao cliente do alvo; à empresa própria quando o alvo é ela;
  ao `cliente_id` do participante-alvo; pula próprio alvo, lote API, PF sem finalidade; falha não
  derruba o job; reprocessar não duplica.
- Desfazer: apaga o automático não usado; recusa o manual, o de outro resultado, o já usado e o de
  outra conta.
- Presenter: linha "guardada como…" com Desfazer; e-mail sem seletor.
- Canvas: titular mostra o telefone vindo de uma busca feita para outro alvo.
- Quarentena do solicitante: cadastro do CNPJ sai do nível de cima e vira `_solicitacao_telefone.cadastro`; `consultas_realizadas`/`_fontes_meta`/`_rede_execucao` ficam só com `titular_telefone`; o card `cadastro` não aparece no detalhe do titular; vale também quando o titular não pode ser cadastrado; o histórico não rotula CPF com razão social de payload (inclusive em linha legada).

## Log de progresso

- 2026-10-06 — desenho aprovado no chat (abordagem 1: salvar no job; regra de vínculo; e-mail
  manual com um clique).
- 2026-10-06 — implementado e no ar. Commits: porta única `FichaAlvoDescoberto` + Action
  `GuardarDocumentoDescoberto` (`fda6ef6c`), `TitularAutomatico` (`2d83089d`), rota e endpoint de
  Desfazer (`630f5b89`), canvas do titular (`ed7fb61e`). Sem commit (dependem do WIP do fluxo por
  alvo no mesmo arquivo): gancho no `ProcessarConsultaJob`, delegação dos 3 métodos do
  `ConsultaController`, presenter ("guardada como… · Desfazer", `umClique`), blade e testes de
  tela. Workers reiniciados (PIDs trocados).
- 2026-11-06 — o cadastro do solicitante vazava na linha do titular (ver o bullet 🔴 acima). Quarentena em `PayloadSolicitanteTelefone`, chamada nos dois caminhos do `ConcluirTelefoneDireto`, e guarda no `HistoricoConsultaPresenter` para a linha legada. 5 testes novos em `tests/Feature/Consultas/TelefoneDiretoClienteTest.php`. Backfill das 4 linhas gravadas: pendente de autorização do Felipe (o script roda `PayloadSolicitanteTelefone::quarentenar` por linha, sem chamada à origem).
- Desvios do desenho (rulings): o endpoint `guardarDocumentoDoResultado` NÃO virou adaptador fino
  — segue com corpo próprio e só a criação passa pela porta única, para mexer menos no controller
  com WIP alheio; o canvas cobre o **telefone**, a placa segue pelo caminho de bens (rodada
  própria). Falta: validação no celular → `concluido`.

- 2026-10-06 — revisão final: **crítico corrigido** (`69e23b04`) — no job o `ResultadoFonte`
  traz `[chave => bloco]` e o serviço lia o nível de cima, então nada era criado; os testes
  passavam porque entregavam o bloco aberto (agora usam o formato do job). Também: `try` por
  pessoa contra a corrida no índice único; Desfazer recusa quem já está em processo, vigilância,
  grupo, lote em fila, certidão, bem ou alerta (o delete cascatearia ou soltaria esses vínculos);
  texto "Guardamos Fulano (CPF) como parte relacionada a…". Pendentes menores: índice da query
  "como titular" do canvas; docblock deslocado no controller; rótulo do um clique quando o alvo
  é a empresa própria.
- 2026-10-08 — retroativo aplicado em prod (`titular:retroativo --aplicar`): 5 participantes
  criados (#6273–#6277; contas 1, 561, 577) de 20 buscas lidas; conferidos conta, cliente,
  `papel`, `automatico`/`resultado_id`, trilha LGPD, sem duplicata. A conferência achou a linha
  "Guardamos…" repetida quando outra fonte do mesmo resultado nomeia a pessoa (resultado 1372,
  `busca_cpf_por_nome`) — corrigido: só o bloco de telefone/placa mostra (`mostraGuardados`).
  Também: rótulo "sua empresa" no um clique; histórico acha matrícula com espaço e telefone com
  0 de tronco (`072334f6`).
- 2026-10-08 — sobras fechadas. **Placa no canvas do dono:** `GrafoService::veiculosComoDonoPorDocumento`
  traz o veículo consultado para OUTRO alvo em que o documento é `proprietario_documento`/
  `possuidor_documento`; no canvas do dono aparece o carro com a aresta carro → dono
  (proprietário ou detentor), sem aresta saindo do dono (a consulta não partiu dele). Teste:
  `PlacaNoCanvasDoDonoTest`. **Índice da query "como titular": não criado** — medido 17–20 ms em
  586 resultados (4,3 MB, ~370/mês), seq scan dominado por detoast do jsonb; rever acima de ~5 mil
  resultados ou 100 ms. A busca de veículos como dono lê 19 linhas, também sem índice.

