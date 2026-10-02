---
status: em-andamento
atualizado: 2026-10-02
owner: Felipe
tags: [produtos, monitoramento-processos, eproc, tjsp, distribuicao, indice]
---

# eproc do TJSP pelo nome da parte — índice da Lista de Distribuição

> Decisão do Felipe (2026-10-02): "não adianta de nada não ter o eproc". O TJSP publica mais da
> metade do processo novo no eproc, e o eproc do TJSP não tem busca pública por parte.

## O problema, medido em 2026-10-01/02

- A consulta pública do eproc do TJSP (`eproc1g/2g.tjsp.jus.br`) redireciona para a
  `consulta_unificada`, que só aceita **número** (`num_processo` + `instancia`).
- O login do eproc é por **conta do próprio eproc** (`sso.tjsp.jus.br`, usuário e senha), sem
  gov.br. Cadastro de advogado usa a OAB do titular — o Felipe não quer a OAB dele atrás de todas as
  pesquisas dos clientes. Cidadão (Jus Postulandi) costuma ver só os próprios processos.
- A **Lista de Distribuição** é pública: um dia inteiro numa página, com número, classe, assunto,
  partes **por nome** (sem CPF/CNPJ), localidade, órgão e data. 30/09/2026: **11.273** processos no
  1º grau (27.409 partes) e **2.690** no 2º grau (6.854 partes).

## O que existe

| peça | onde |
|---|---|
| tabelas | `eproc_distribuicoes`, `eproc_distribuicao_partes` (migration `2026_07_31_000003_create_processos_tables.php`; criadas em prod à mão) |
| parser | `App\Services\Consultas\Eproc\ListaDistribuicaoParser` |
| coletor | `App\Services\Consultas\Eproc\ColetorDistribuicaoEproc` — saída residencial (ponto `tjsp_esaj_porta_eproc`), Turnstile `0x4AAAAAABC6galUOytMs1K-` resolvido PELO MESMO proxy (amarra ao IP), 3 tentativas. Hosts: `eproc-consulta.tjsp.jus.br/consulta_1g` (1º) e `eproc2g-consulta.tjsp.jus.br/eproc` (2º) |
| comando | `php artisan eproc:distribuicao-coletar [--dia=] [--dias=] [--grau=]` · agendado **06:30 SP**, ontem + anteontem (o 2º dia pega lançamentos tardios) |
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

## Custo

Um Turnstile por grau por dia + ~10 MB (1º) e ~2,5 MB (2º) de banda residencial ≈ R$ 0,40/dia.
Retroativo de 30 dias disparado em 2026-10-02 (setembro inteiro).

## Pendente

- [ ] Retroativo mais longo (o eproc do TJSP recebe distribuição desde 2025): ~R$ 0,40/dia.
- [ ] Card único por tribunal (TJSP = e-SAJ + porta eproc + este índice).
- [ ] Medir falso positivo de homônimo em PF antes de alertar PF na vigilância.

## Log

- 2026-10-02 — Índice no ar: tabelas, coletor, agendamento, fonte `tjsp_eproc_distribuicao` liberada; Qualicorp achada em 52 processos com o retroativo pela metade.
