---
status: em-andamento
atualizado: 2026-12-03
owner: Felipe
tags: [produtos, monitoramento-processos, eproc, tjsp, distribuicao, indice]
---

# eproc do TJSP pelo nome da parte — índice da Lista de Distribuição

> **01/12/2026:** existe busca pública por CPF/CNPJ no eproc do TJSP (consulta avançada, sem login), provada no
> [ledger do TJSP](../../provedores/tjsp/smokes.md). Este índice continua servindo à vigilância nominal e ao radar;
> o "só aceita número" medido em 02/10 abaixo valia para a consulta unificada, não para a avançada.

> Decisão do Felipe (2026-10-02): "não adianta de nada não ter o eproc". O TJSP publica mais da
> metade do processo novo no eproc. O índice nominal foi a solução adotada para os caminhos
> medidos naquela etapa; isso não prova inexistência de pesquisa documental no tribunal.

**Correção de 17/10/2026:** a documentação oficial descreve consulta avançada e pesquisa por
CPF/CNPJ; a integração atual desta feature continua nominal. Perfis de acesso, graus e contrato
documental ainda precisam de homologação, conforme o [plano na ficha TJSP](../../provedores/tjsp/README.md#plano-de-descoberta-e-vigilância-tjsp--17102026).
Os relatos abaixo são medições históricas, não um veto a outras formas de pesquisa.

Log 17/10/2026 — Corrigida a generalização sobre pesquisa documental; planejamento e cobertura
permanecem na ficha do tribunal, sem implementação ou chamada paga nesta revisão.

## O problema, medido em 2026-10-01/02

- A consulta pública do eproc do TJSP (`eproc1g/2g.tjsp.jus.br`) redireciona para a
  `consulta_unificada`, que só aceita **número** (`num_processo` + `instancia`).
- O login do eproc é por **conta do próprio eproc** (`sso.tjsp.jus.br`, usuário e senha), sem
  gov.br. Cadastro de advogado usa a OAB do titular — o Felipe não quer a OAB dele atrás de todas as
  pesquisas dos clientes. Cidadão (Jus Postulandi) costuma ver só os próprios processos.
- A **Lista de Distribuição** é pública: um dia inteiro numa página, com número, classe, assunto,
  partes **por nome** (sem CPF/CNPJ), localidade, órgão e data. 30/09/2026: **11.273** processos no
  1º grau (27.409 partes) e **2.690** no 2º grau (6.854 partes).

## Base EF — Fazenda Pública e execução fiscal (20/10/2026)

🔴 **O índice não via a base EF.** O eproc do TJSP tem três bases (Infoeproc146): SP (1º grau e
turmas), **EF** (execução fiscal, Fazenda Pública e suas turmas, `eproc1g-ef`) e TJSP (2º grau). Cada
uma publica a PRÓPRIA Lista de Distribuição; o coletor só lia `consulta_1g` e `eproc2g`. Medido em
20/10: o índice tinha 3 processos de Vara da Fazenda (29/09) e nenhuma execução fiscal/Jefaz, num dia
em que a base EF distribuiu 1.362.

- A lista da EF mora em `eproc-consulta.tjsp.jus.br/consulta_1gef` (o `eproc1g-ef` redireciona
  para lá): mesmo formulário, mesmo Turnstile, saída residencial como o 1º grau.
- Gravada no mesmo índice com `base = 'EF'` (grau 1); a contagem e a trava do dia são por base.
  O comando coleta por padrão SP, EF e 2º grau.
- Volume medido: 15/07 1 · 17/08 0 · 15/09 84 · 01/10 134 · 16/10 1.053 · 19/10 **1.362**
  (Jefaz 587, RPV 332, procedimento comum 281, precatório 32, mandado de segurança 18, acidente do
  trabalho). **Execução fiscal ainda não aparece** — segue no e-SAJ por enquanto.
- Retroativo da EF de 01/07 a 18/10 **concluído em 20/10**: 104 dias sem falha. A EF começou de fato
  em **24/08/2026** (31 processos; antes, 0–1 esporádico). Índice EF: 13.671 processos, 29.632 partes;
  “Vara da Fazenda” no índice passou de 3 para 1.628. Radar e vigilância não precisaram de mudança
  (opções do radar renovadas).
- Ficha desses processos pela consulta pública: instância `SP` acha processo da Fazenda (RPV medida
  em 20/10, ver ficha do TJSP).

## O que existe

| peça | onde |
|---|---|
| tabelas | `eproc_distribuicoes`, `eproc_distribuicao_partes` (migration `2026_07_31_000003_create_processos_tables.php`; criadas em prod à mão) |
| parser | `App\Services\Consultas\Eproc\ListaDistribuicaoParser` |
| coletor | `App\Services\Consultas\Eproc\ColetorDistribuicaoEproc` — saída residencial (ponto `tjsp_esaj_porta_eproc`), Turnstile `0x4AAAAAABC6galUOytMs1K-` resolvido PELO MESMO proxy (amarra ao IP), 3 tentativas. Hosts: `eproc-consulta.tjsp.jus.br/consulta_1g` (1º), `…/consulta_1gef` (base EF) e `eproc2g-consulta.tjsp.jus.br/eproc` (2º) |
| comando | `php artisan eproc:distribuicao-coletar [--dia=] [--dias=] [--grau=]` · agendado **06:30 SP**, ontem + anteontem (o 2º dia pega lançamentos tardios); listas SP + EF no 1º grau e 2º grau |
| busca | `IndiceDistribuicaoProvider` (provider `eproc_distribuicao`, R$ 0, não sai para a rede) + fonte `tjsp_eproc_distribuicao` |
| gate | `EPROC_DISTRIBUICAO_TJSP_HABILITADO=true` (2026-10-02) |

🔴 **Lista que não fecha com o total declarado não é gravada** (`falha`, recoleta). A 1ª tentativa
do 1º grau em 30/09 voltou sem lista; a 2ª fechou 11.273 de 11.273.

## Como a busca usa o índice

- **Por nome normalizado, igualdade** (`App\Support\NomeParte`: maiúsculas, sem acento, `S.A.` =
  `SA`). Nome com menos de 2 palavras não busca (`retry`, nunca "nada consta").
- Cada linha sai com `correspondencia: nome` e a fonte avisa: *"achados pelo NOME… confira
  homônimos"*, com a data de início da cobertura.
- **Roteamento:** a fonte declara `FonteReconheceNumero` com sistema `eproc` e não reconhece número
  nenhum — o roteador nunca a usa para ler processo por número (quem lê é a porta eproc do e-SAJ), e a
  vigilância da parte a lê como o OUTRO acervo do TJSP. A vigilância passou a mandar o NOME da parte.
- Na consulta avulsa é um card próprio até o card único por tribunal.

## Medições de 2026-10-02 (madrugada)

- **Saída:** o **2º grau responde direto** do nosso datacenter com o Turnstile resolvido sem proxy
  (2.255 de 2.255 em 0,9 s). O **1º grau não**: sem a residencial responde "Falha no processamento da
  solicitação" — o token fica amarrado ao IP. O coletor usa residencial só no 1º grau.
- **Desde quando:** 2º grau vazio em 15/07/2025, **5 processos em 25/07/2025**, 36 em 01/08, 147 em
  15/09, 286 em 15/10/2025, ~2.250/dia em 2026. 1º grau: **949 em 25/10/2025**, 796 em 15/11, 9.653 em
  15/12/2025, ~10–11 mil/dia em 2026; antes de 25/10 a residencial falhou 3× nas datas sondadas
  (instabilidade, não ausência) — o 1º grau começou antes disso, provavelmente junto do 2º (jul/2025).
- **Homônimo:** a ficha do eproc do TJSP (porta `consulta_unificada`, por número) traz o CPF
  MASCARADO com os 3 primeiros dígitos (`WILLIAN RICARDO FERREIRA (328.**********)`). Nome + prefixo
  do documento ajuda a descartar homônimo com prefixo diferente; prefixo igual não prova
  identidade. Custa um Turnstile por processo candidato.

## Conferência de homônimo (2026-10-02)

Processo que nasce com `extras.correspondencia = nome` dispara `ConferirProcessoDistribuicaoJob`
(fila `monitoramento`): lê a ficha pela porta eproc (`FichaParser` grava `extras.partes_documentos`)
e `ConferenciaParteDistribuicao` decide em 3 níveis, gravando `extras.conferencia`:

| Nível | Régua | Efeito |
|---|---|---|
| `descartado` | prefixo do documento na ficha ≠ cliente | apaga o processo se não monitorado; sem alerta |
| `confirmado` | confirmação explícita do usuário | identidade atribuída pelo usuário |
| `confirmado` (empresa) | CNPJ: razão social completa idêntica — sem abrir ficha (2026-10-05) | alerta severidade alta |
| `provavel` | prefixo igual, inclusive na mesma região, ficha sem documento, ou grafia diferente | alerta "confirme" + quadro na ficha |

**Alerta só de processo NOVO** (2026-10-05): distribuído depois do início da vigilância (`eproc_distribuicoes.distribuido_em`).
O histórico desde jul/2025 entra no acervo calado — sem isso, um grande litigante viraria milhares de "processo novo".
Empresa não abre ficha porque um Bradesco (116 mil processos no índice) custaria um Turnstile por processo.

O quadro (`processos/_conferencia.blade.php`) mostra lado a lado nome, CPF/CNPJ (mascarado dos dois
lados), local, classe/assunto, advogados da parte e outras partes, com **É meu cliente** / **Não é**
(`POST /app/processos/{id}/conferencia`, `ProcessosController::conferirCliente`). "Não é" apaga o
processo não monitorado. A vigilância não alerta direto o achado por nome — só a conferência.

## Coleta ao longo do dia (2026-10-02)

A lista do dia corrente já sai ao vivo (medido às 17:36: veio até a distribuição de 17:36:29). Além da
coleta das 06:30 (`--dias=2`, fecha ontem e anteontem), `--hoje` roda às **11h, 15h e 19h** em dia útil
— de hora em hora ficava caro (decisão do Felipe). Cada coleta termina com
`VigilanciaPartes::varrerIndiceDistribuicao()`: toda vigilância ativa do TJSP lê o índice na hora
(leitura no nosso banco, sem cobrar, sem mover a cadência); o processo novo vai para a conferência.
Atraso máximo de um processo distribuído em dia útil: ~4 h.

## QA de 2026-10-07 (lote 856, user 1)

| Alvo | Achados pelo nome | Resultado da conferência |
|---|---|---|
| CAFE UTAM S A (PJ) | 6 | 6 confirmados pela razão social, sem ficha |
| JOSE GERALDO FERREIRA (PF, nome comum, CPF 818…) | 13 | 11 descartados (CPF da ficha 333/007/765/610/020/020/946… ≠ 818) · 2 do 2º grau prováveis (ficha fechada) |
| GURDOGLIAN DIEISANE DE OLIVEIRA (PF, nome raro, CPF 062…) | 1 | provável — ficha com 062, processo em SP e cadastro sem cidade |

**Falso positivo PF medido:** nome comum = 11 de 13 achados eram homônimos (85%), todos pegos pelo
prefixo; nome raro = 0 de 1. Nenhum descarte errado. Bugs achados e corrigidos no mesmo dia: o
processo de 2º grau nascia como 1º (40 registros corrigidos); gravar a ficha apagava a marca
`correspondencia = nome`; a ficha do 2º grau do eproc não abre pela porta (`retry`/`nao_encontrado`)
→ agora vira provável com as partes da lista em vez de ficar sem decisão.

## Custo

Um Turnstile por lista por coleta (3 listas, 4 coletas em dia útil) + ~10 MB de banda residencial no 1º grau (o 2º sai direto) + ~1 MB da EF ≈ R$ 0,40/dia.
Retroativo de 30 dias disparado em 2026-10-02 (setembro inteiro).

## Pendente

- [x] Recoletar 18/10 a 01/12/2026 depois do deploy da correção de 01/12 (contagem por dia no banco em 03/12/2026, de 25/08 a 02/12: todo dia útil com 1º grau, EF e 2º grau; baixos só 07/09, 12/10, 02/11 e 20/11, feriados, e 30/10 no 2º grau). `tjsp:calendario-distribuicao` não serve de prova hoje: a tabela `eproc_distribuicao_coletas` não existe em produção e todo dia sai `sem_evidencia`.
- [ ] Decidir o que fazer com processo que saiu da lista publicada (pode ter virado sigiloso): hoje continua no índice.

- [ ] Ficha do 2º grau do eproc do TJSP: a porta não abre (2026-10-07). Medir o caminho (eproc2g `consulta_unificada`?) para ter o CPF mascarado também no 2º grau.

- [ ] Retroativo mais longo (o eproc do TJSP recebe distribuição desde 2025): ~R$ 0,40/dia.
- [ ] Card único por tribunal (TJSP = e-SAJ + porta eproc + este índice).
- [ ] Nome automático por CPF quando o alvo PF não tem nome (decisão do Felipe, 2026-10-07): antes de tudo,
  identidade já conhecida (`PrivCpfDataService`, grátis). Conta com acesso à fonte sensível vê **dois
  botões** — consulta investigativa (`investigativa_cpf`) e Receita (`cadastro_pf`, cota do plano ou
  R$ 0,20) — e escolhe; conta sem acesso vê só a Receita (a oculta não se anuncia). Nome vindo da
  investigativa serve à busca e não é exibido a quem não tem o acesso. Independe do card único (adiado).
- [x] Conferência de homônimo em 3 níveis com decisão do usuário.
- [ ] Medir falso positivo de homônimo em PF antes de alertar PF na vigilância.

## Log

- 2026-12-03: Recoleta concluída. 2º grau de 01/09 (estava vazio): 2.306. 1º grau: 01/09 (10.459, EF 75), 18/09 (10.753, EF 93), 23/09 (11.434, EF 149) e 22/10 (2.482 para 12.546, EF 2.034); 30/10 do 2º grau tem 638 na própria lista, não era lacuna. Em 22/10, 11 processos já gravados tinham saído da lista e ficaram no índice (`fora_da_lista`). Vigilâncias e radares: nenhum processo novo.
- 2026-12-03: 22/10 do 1º grau falhava com `out of shared memory`. Causa reproduzida em teste: `updateOrCreate` abre um savepoint por linha nova e cada um segura um lock até o commit do dia (60 linhas, 63 locks; o banco comporta ~6.400). Trocado por `firstOrNew` + `save`, sem mexer na configuração do Postgres.
- 2026-12-02: Venda por grau (Felipe: consultas sempre separadas): `tjsp_eproc_distribuicao_primeiro_grau` e `_segundo_grau` fixam o grau nos parâmetros e o provider filtra a coluna `grau`. A combinada saiu da vitrine e da liberação (registrada só para resultados antigos); a vigilância de cada grau passa a ler o índice do grau dela, e não mais os dois graus.
- 2026-12-01: Coleta do 1º grau e da EF parada desde 25/11 (o host corta agente de navegador) e dias parciais desde 18/10 (processo que saía da lista revertia a gravação inteira e abortava o comando): corrigidos. A prova passou a ser cada número publicado estar gravado; quem saiu da lista fica e é contado em `fora_da_lista`. Recoleta de 18/10 em diante pendente do deploy.
- 2026-10-20 — Base EF (Fazenda Pública/Jefaz/execução fiscal) entra no índice: lista própria `consulta_1gef`, coluna `base`, retroativo desde 01/07.
- 2026-10-19 — O índice passou a alimentar também o [radar de distribuição](../radar-distribuicao/README.md) (tema + região, sem parte), lido no fim de cada coleta.
- 2026-10-07 — QA no lote 856: conferência validada (11/13 homônimos descartados no nome comum); corrigidos grau do 2º grau, marca de origem perdida e ficha fechada sem decisão.
- 2026-10-05 — Empresa confere pela razão social (sem ficha); alerta só de processo distribuído após o início da vigilância.
- 2026-10-04 — Prefixo mascarado e região deixaram de confirmar identidade automaticamente: coincidência permanece provável até decisão do usuário. Não equivale a carteira completa por CPF/CNPJ; registros confirmados antes desta revisão não foram alterados em lote.

- 2026-10-02 — Índice no ar: tabelas, coletor, agendamento, fonte `tjsp_eproc_distribuicao` liberada; Qualicorp achada em 52 processos com o retroativo pela metade.
- 2026-10-02 — Retroativo de 30 dias concluído (setembro). Medido início (2º grau jul/2025; 1º antes de 25/10/2025), 2º grau direto sem proxy, CPF mascarado na ficha como chave contra homônimo.
- 2026-10-02 — Conferência de homônimo no ar (prefixo do documento + região; provável vai ao usuário com as informações lado a lado).
- 2026-10-02 — Coleta do dia corrente 3× (11/15/19h) + vigilâncias do TJSP leem o índice logo após cada coleta. Retroativo de 413 dias concluído (2,65 mi processos, ~2 GB); 74 dias do 1º grau refeitos.
