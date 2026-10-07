---
status: congelado
atualizado: 2026-09-10
owner: agente dedicado (NÃO é o agente do monit
tags: [produtos, monitoramento-processos, expansao-tribunais]
---

> **Leitura por tribunal (07/10/2026):** este documento preserva medições e decisões datadas. Retome pelo [índice por estado](../../provedores/tribunais/estados.md); fontes/config atuais estão nas fichas dos tribunais. Contagens e pendências antigas abaixo não são o catálogo vigente.

# Expansão de cobertura — consulta processual por tribunal

> **Status:** PAUSADO por decisão (2026-07-31) — expansão passa a ser **puxada por demanda**, não
> por ranking de acervo. TJRJ implementado e bloqueado na origem custou R$ 1,92 para provar que
> "maior tribunal" não prediz "endpoint serve". Ver §Prioridade.
> **Owner:** agente dedicado (NÃO é o agente do monitoramento)
> **Irmão:** [`README.md`](README.md) — a feature de monitoramento que consome estas fontes

## Objetivo

Ampliar a cobertura de tribunais da **consulta processual** (relação de processos + movimentações),
implementando uma classe `Fonte` por tribunal do catálogo InfoSimples.

**Este trabalho não constrói monitoramento.** Ele entrega fontes que o monitoramento consome
automaticamente, desde que respeitem o contrato da seção "A costura".

## Divisão de responsabilidade — ler antes de tocar em qualquer arquivo

| | expansão (este doc) | monitoramento ([`README.md`](README.md)) |
|---|---|---|
| classes `Fonte` por tribunal | ✅ cria | ❌ não toca |
| `AppServiceProvider` (registro de fontes) | ✅ edita | ❌ não toca |
| `docs/infosimples/README.md` (contrato dos endpoints) | ✅ edita | só a seção do TJSP já escrita |
| `config/advocacia.php`, gates de env | ✅ edita | ❌ não toca |
| `TribunalRouter` | ❌ | ✅ cria |
| tabelas `processos` / `processo_movimentacoes` | ❌ | ✅ cria |
| diff, alertas, varredura, UI, cobrança | ❌ | ✅ cria |
| `TjspProcessosFonteBase` | ⚠️ **compartilhado** — coordenar | já alterado pelo monitoramento (param `processo`) |

⚠️ **Sessões Claude concorrentes dividem o MESMO working tree.** Commit sempre por **pathspec
exato**, nunca `git add -A` ou `git add .` — engole o não-commitado da outra sessão.

## Estado medido (2026-07-31)

### O catálogo tem 41 endpoints de processo

Contados em `docs/infosimples.md` (catálogo bruto de 810 slugs). Apenas `tribunal/tse/pje` está
marcado como restrito (🔒).

**Justiça Estadual — 7 de 27 estados**

| tribunal | slugs |
|---|---|
| TJSP | `tribunal/tjsp/primeiro-grau` · `segundo-grau` · `eproc-lista` · `eproc-unificada` |
| TJRJ | `tribunal/tjrj/processo` · `processo-eproc` |
| TJMG | `tribunal/tjmg/processo` |
| TJPR | `tribunal/tjpr/processo` |
| TJSC | `tribunal/tjsc/processo` |
| TJRS | `tribunal/tjrs/primeiro-grau` |
| TJBA | `tribunal/tjba/primeiro-grau` |

Faltam 20 estados — entre eles GO, CE, PE, DF, MT, MS, ES, PA e todo o restante do Norte/Nordeste.
**Não existem no catálogo**; não é questão de implementar, é ausência da InfoSimples.

**Justiça do Trabalho — 22 regionais + 1 genérico**

`tribunal/trt{1,2,4,5,6,7,8,9,10,11,12,13,14,15,16,17,18,19,20,21,22,24}/processo` +
`tribunal/trt/processo` (genérico). Faltam TRT3 (MG) e TRT23 (MT).

**Justiça Federal — 5 de 6**

`tribunal/trf{1,3,5,6}/processo` · `tribunal/trf2/processo` · `tribunal/trf2/processo-eproc`.
⚠️ **TRF4 não existe no catálogo** — é a federal de RS/SC/PR, buraco relevante.

**Superiores — nenhum.** STJ só tem `certidao-negativa`; STF e TST não têm consulta processual.

### O que já está implementado

| fonte | chave | estado |
|---|---|---|
| TJSP 1º grau | `tjsp_primeiro_grau` | ✅ no ar, liberada em prod |
| TJSP 2º grau | `tjsp_segundo_grau` | ✅ no ar, liberada em prod |
| **TRT unificada (22 regionais)** | `trt_processos` | ⛔ **SUPERADA em 2026-09-03** pela API pública do `pjekz` — ver a linha abaixo. Fica atrás como queda. |
| **Justiça do Trabalho — 22 TRTs × 2 graus** | `trt{N}_pje_consulta_api_{primeiro,segundo}_grau` | ✅ **44 fontes no ar, robô próprio.** `/pje-consulta-api`, um bundle idêntico em 22 instalações. Trilha INTEIRA (215 movimentos medidos), partes com advogados, `expedientes` com data de ciência. ~R$ 0,015 de 2Captcha por processo. Só por NÚMERO — `consultaterceiros` exige login. Exige saída residencial. Ver [`proxy-residencial-e-os-24-trts.md`](proxy-residencial-e-os-24-trts.md) |
| TJRJ (`/processo`, legado) | `tjrj_processos` | implementada 2026-07-31, **não liberada — bloqueada na origem** (`600`) |
| **TJRJ (eproc)** | `tjrj_eproc_processos` | **implementada 2026-08-01, DOIS smokes `200`** (R$ 0,24 cada). Contorna o bloqueio: outro acervo, outro contrato. Gated até definir preço — ver §"TJRJ eproc" |
| TRF2 | `trf2_processos` | implementada, **não liberada** (ligada 27/07, revertida 28/07) |
| TRF5 | `trf5_processos` | implementada, **não liberada** — 2º `615` em 2026-08-01 (origem fora, `billable: false`, R$ 0,00). Sem linha na página de status: sem tráfego, sem sinal |
| TSE | `tse_processos` | implementada, restrita na origem |
| CNJ SEEU | `cnj_seeu_processos` | implementada, gated por LGPD |
| CARF, CADE, CVM, COMPROT | — | implementadas (administrativas, não judiciais) |

Ou seja: **de 41 endpoints, 2 estão vendendo.** É esse o tamanho da oportunidade.

## `FonteProcessual` faz DUAS coisas, por portões diferentes (auditoria 2026-09-10)

A interface é lida em dois lugares que não se falam, e confundi-los custa caro nos dois sentidos:

| o quê | quem decide | como |
|---|---|---|
| **alimentar o acervo** (`processos`) | `ProcessarConsultaJob:1351` | só `$fonte instanceof FonteProcessual` — **não** olha tribunal nem grau |
| **entrar no roteamento** do monitoramento | `TribunalRouter` | varre o registry atrás de `FonteProcessual` e casa por `tribunaisAtendidos()` + `grausAtendidos()` |

Disso saem dois defeitos simétricos:

- **Não implementar a interface** = a fonte roda, cobra, o card sai completo e o processo **não entra
  no acervo**. Sem erro nenhum — o buraco é mudo. Foi assim que 10 fontes se acumularam.
- **Implementar com lista de tribunais larga demais** = a fonte entra no roteamento e passa a ser
  eleita para monitorar processos que ela não cobre. Índice NACIONAL (SEEU, DataJud) é o caso:
  devolve processos de vários tribunais numa resposta só, mas enxerga **uma fatia** do acervo de cada
  um (o SEEU só vê execução penal). O usuário pagaria vigilância que não cobre o feito.

**A saída para índice nacional é `tribunaisAtendidos() = []`**: lista vazia nunca casa no roteador
(`in_array($x, [])`), e a persistência no acervo não consulta essa lista. Alimenta o acervo sem
prometer cobertura de tribunal. Não é TODO — é a declaração medida de que a fonte não é porta de
tribunal nenhum.

### A guarda

`tests/Unit/Advocacia/AcervoProcessualTest.php` crava a conta: **toda fonte que o produto classifica
como pesquisa processual implementa `FonteProcessual`**, salvo uma lista explícita de exceções, cada
uma com o motivo escrito. Fonte processual nova que nascer sem a interface reprova o teste — em vez
de sumir do acervo em silêncio.

Exceções decididas em 2026-09-10:

| fonte | por quê |
|---|---|
| `carf_processo` · `comprot_processo` · `cade_processos` · `cvm_processo_administrativo` · `mp_sp_inquerito_civil` | processo **administrativo**: não tem número CNJ, tribunal nem grau — as três colunas em que `processos` é modelado. E o monitoramento varre por tribunal e vende por processo: no acervo ganhariam "Monitorar também" que varredura nenhuma honra |
| `tse_processos` | smoke devolveu **`603`** — slug não habilitado no token. Pedir liberação à InfoSimples está vedado ([[feedback-construir-nunca-pedir-liberacao]]): o caminho é construir nativo ou tirar da vitrine. **Decisão pendente** |
| `trf5_processos` | smoke devolveu **`615`** (origem fora do ar). Inconclusivo, sem cobrança |
| `trf2_processos` | contrato **confirmado** (`612`, params `{cnpj}`, preço real **R$ 0,24**), mas o alvo do smoke veio negativo — a forma do registro segue não medida |
| `datajud_historico` | índice nacional do CNJ, **fora da vitrine**: mesmo problema de roteamento do SEEU e sem card que o cliente possa selecionar hoje |

## A costura — o contrato que o monitoramento consome

O monitoramento **não conhece tribunal nenhum**. Ele pergunta ao registry qual fonte atende o número
CNJ e chama o contrato abaixo. Fonte que implementa isto entra no monitoramento **sem uma linha de
código do outro lado**.

```php
namespace App\Services\Consultas\Contracts;

interface FonteProcessual
{
    /**
     * Segmentos `J.TR` do número CNJ que esta fonte atende.
     * Formato CNJ: NNNNNNN-DD.AAAA.J.TR.OOOO
     *   J  = segmento (4 = Federal, 5 = Trabalho, 6 = Eleitoral, 8 = Estadual)
     *   TR = tribunal dentro do segmento (26 = SP, 19 = RJ, 13 = MG, 21 = RS...)
     * Ex.: TJSP => ['8.26'] · TRT2 => ['5.02'] · TRF3 => ['4.03']
     *
     * @return list<string>
     */
    public function tribunaisAtendidos(): array;

    /** Grau atendido: 1, 2, ou ambos. Usado para escolher a fonte certa do mesmo tribunal. */
    public function grausAtendidos(): array;

    /**
     * Endereça UM processo pelo número, SEM cpf/cnpj?
     * Provado no TJSP em 2026-07-31: `{"processo": "...", "pagina": 1}` devolve `200`,
     * 1 processo, `paginas: 1`, R$ 0,20. Cada tribunal precisa da própria prova por smoke.
     */
    public function aceitaNumeroProcesso(): bool;

    /** Grafia do param de número neste endpoint ('processo' | 'numero_processo' | ...). */
    public function chaveParamProcesso(): string;

    /** Chave do número do processo DENTRO de cada registro da relação. */
    public function chaveNumeroNoRegistro(): string;

    /**
     * Movimentações de UM registro da relação, normalizadas e ordenadas da mais nova para a
     * mais antiga. `data` em ISO (AAAA-MM-DD) — a origem manda dd/mm/aaaa, converter com
     * `DataBr::parse`; `Carbon::parse` lê 03/08 como 8 de março.
     *
     * @param  array<string,mixed>  $registro
     * @return list<array{data: string, texto: string}>
     */
    public function movimentacoesDe(array $registro): array;
}
```

`TribunalRouter` (lado monitoramento) varre o registry procurando `FonteProcessual` e monta o mapa
`J.TR => fonte` sozinho. **Não existe mapa hardcoded para manter** — registrar a fonte no
`AppServiceProvider` basta.

### Os dois últimos métodos vêm de um trait — não implementar à mão

`registrosDe()` e `dadosProcessoDe()` já têm implementação padrão em
`App\Services\Consultas\Fontes\Concerns\ProcessosDeRelacaoSimples`, que cobre o caso comum: a
relação é uma **lista de objetos** dentro do `data[0]`.

```php
class TjxxProcessosFonte extends FonteListaInfoSimples implements FonteProcessual
{
    use ProcessosDeRelacaoSimples;
```

O trait varre as `chavesLista()` candidatas (ignorando lista de escalares, que zeraria o registro),
traduz os campos do processo e joga as coleções aninhadas em `extras`. Personalização sem
reescrever: `chavesPolo()`, `chavesExtras()`, `chavesValorAcao()`, `chavesDistribuicao()`.

Sobrescrever os métodos inteiros só quando o formato fugir do padrão — relação como lista de
escalares, drill em nível separado (é o caso do TJSP 2º grau).

### Onde registrar

`app/Providers/AppServiceProvider.php`, no `singleton(FonteRegistry::class, ...)` — array de
instâncias. Uma linha por fonte.

## Rito por tribunal

Rito do repositório, não invenção deste doc. Detalhe em `docs/advocacia/README.md` e
`docs/infosimples/README.md`.

1. **Ler `docs/infosimples/README.md` ANTES de abrir o painel da InfoSimples.** É a doc canônica de
   contrato: params com a grafia exata, códigos de erro, preço real. Descobrir param na marra custa
   dinheiro.
2. **Implementar a `Fonte`.** Herdar de `FonteListaInfoSimples` (relação de registros) e implementar
   `FonteProcessual`. Reaproveitar `TjspProcessosFonteBase` quando o endpoint paginar.
3. **Smoke pago, com alvo que produz relação CHEIA.** Smoke que só devolve "nada consta" **não
   valida a fonte** — é preciso um `200` com relação preenchida para uma parte sabidamente
   litigante, senão o produto vende falso negativo. Usar:
   ```
   php artisan consulta:smoke-fonte <chave> --cnpj=<doc> --dump=/tmp/<chave>.json --force > smoke.txt 2>&1
   ```
   `--dump` grava o JSON cru. **Reler é grátis, repetir cobra outra consulta.** Salvar o cru em
   `tests/Fixtures/Consultas/`.
4. **Registrar o contrato** em `docs/infosimples/README.md` (tabela de endpoints) e o gasto no
   ledger de smokes.
5. **Teste unitário** de `params()` e `normalizar()` contra a fixture do smoke.
6. **Liberar o gate**: `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS` no `.env`.
   ⚠️ Editar `.env` pelo Edit/Write quebra a permissão (`www-data`) e derruba o app — ver memory
   `project-env-permissoes-www-data`. E o bind é por inode: depois de editar, `--force-recreate`.
7. **Deploy exige `route:cache`**, mesmo sem ter mexido em rotas.

## Armadilhas já pagas — não redescobrir

- **Relação AUSENTE ≠ relação vazia.** `200` sem a chave da relação é resposta truncada, não acervo
  limpo. `FonteListaInfoSimples::relacaoAusente()` já trata; usar.
- **`612` em fonte de lista = nada consta.** Em certidão, `612` é neutro. Não confundir.
- **Lista de escalares.** O TJSP 2º grau devolve `lista_processos[]` como **números soltos**, não
  objetos. `(array) 'string'` vira `[0 => 'string']` e o intersect zera o registro.
- **Drill não corresponde ao item 0.** No TJSP 2º grau o detalhe do processo não é o primeiro da
  relação. Não prometer ordem.
- **Paginação é chamada paga.** Implementar `FontePaginada`, trazer só a página 1, expor
  `tem_mais_paginas`. Nunca fan-out automático.
- **Paginação do e-SAJ é instável** (medido: 6% de omissão, empate na chave de ordenação). Se outro
  tribunal paginar, **medir o mesmo** antes de prometer enumeração completa. Método em
  [`README.md`](README.md) §"A paginação é INSTÁVEL".
- **606/607 são billable.** Param errado custa dinheiro.
- **Origem fora do ar é gate por env**, não código (`CONSULTAS_FONTES_PAUSADAS`).

## Prioridade sugerida

Ordenada por volume de litigância ÷ esforço:

| # | tribunal | por quê |
|---|---|---|
| ~~1~~ | ~~**TJRJ**~~ | **FEITO** — `processo` bloqueado na origem (§"TJRJ, medido") e `processo-eproc` no ar desde 2026-08-01 (§"TJRJ eproc"). Os dois slugs cobertos |
| 2 | **TJMG** | 3º maior estadual |
| 3 | **TRT2 + TRT15** | Justiça do Trabalho de SP; ICP advogado trabalhista é o mais recorrente |
| 4 | **TJRS, TJPR, TJSC** | Sul, e compensa a ausência do TRF4 |
| 5 | **TRF1, TRF3** | federais de maior volume; TRF2/TRF5 já implementadas, só liberar |
| 6 | **TJBA** | maior do Nordeste no catálogo |
| 7 | demais TRTs | 22 no catálogo, contrato provavelmente idêntico entre eles — validar 1 e replicar |

⚠️ **O "ganho rápido" do TRF2 não existe.** Esta seção dizia para "verificar o smoke e ligar o
gate". `trf2_processos` **foi ligada em 2026-07-27 e revertida em 2026-07-28**
(`config/advocacia.php`): o smoke provou o param `cnpj`, mas Petrobras e Axia — litigantes
federais notórias no RJ — voltaram "Nenhum registro encontrado". Param publicado **não é prova de
índice**. Sobra `trf5_processos`, que também precisa do `200` com relação cheia antes de abrir.

⚠️ **Conflito de escopo com `docs/infosimples/README.md` §8.4.** Aquela seção lista como "fora de
escopo por decisão — não implementar sem cliente pagante que peça nominalmente" exatamente os
tribunais das linhas 2, 4, 6 e 7 desta tabela (TJs dos outros 25 estados, TRT1–24 individuais).

**RESOLVIDO em 2026-07-31 a favor da §8.4, com uma exceção nominal.** O TJRJ era a linha 1 desta
tabela — o "próximo tribunal óbvio" — e custou R$ 1,92 para terminar gated, sem nunca produzir um
`200`. Isso é evidência, não azar: o critério de "maior acervo" não prediz se o endpoint **serve**,
e as duas coisas que decidem (aceita busca por documento? devolve relação cheia?) só se descobrem
pagando. Varrer a tabela de cima para baixo é, na prática, comprar bilhetes.

Portanto: **a expansão passa a ser puxada por demanda, não por ranking.** Tribunal entra quando um
cliente pagante o pede nominalmente — aí o smoke tem um caso de uso concreto atrás, e o gasto tem
dono. A exceção é o **TJSP 2º grau**, já implementado e liberado.

O produto absorve isso sem mentir: `TribunalRouter::motivoNaoCobre()` responde "ainda não
monitoramos este tribunal" **antes** de cobrar, e o modal `Tribunais atendidos` (em `/app/processos`,
via `<x-modal-cobertura>`; era a página `/app/processos/cobertura` até 2026-09-01) lista só o que
está no ar. Cobertura estreita e honesta vende; cobertura ampla e falsa perde prazo do cliente.

A tabela de prioridade abaixo continua válida como **ordem de fila quando a demanda aparecer** —
não como plano de execução.

⚠️ **A linha 7 (`demais TRTs`, "contrato provavelmente idêntico, validar 1 e replicar") tem uma
premissa derrubada:** `tribunal/trt/processo`, a unificada dos 24, **não aceita CPF/CNPJ** — só
`grau` + `numero_processo` (§8.4). É drill por número, não busca por parte.

**Fechado em 2026-08-01 — e o endpoint individual também não indexa por documento.** A doc pública
de `tribunal/trt2/processo` (grátis, lida antes de gastar) publica os **mesmos dois params** da
unificada: `grau` + `numero_processo`. Não há busca por parte em nenhum nível da Justiça do
Trabalho neste provedor. A linha 7 morre como busca por documento — e renasce como monitoramento,
abaixo.

## TRT unificada — a expansão que valeu, e por que ela não é "busca por parte"

**Implementada e provada em 2026-08-01.** Fonte `trt_processos` (`TrtProcessosFonte`), slug
`tribunal/trt/processo`. Smoke `200`: R$ 0,20, 2,9 s, processo 1000100-78.2019.5.02.0037 (TRT2,
caso iFood — número público, tirado de matéria de imprensa), **178 movimentações + 44 expedientes +
comprovante `.html`**. Fixture crua em `tests/Fixtures/Consultas/trt_processos_200.json`; contrato
completo em `docs/infosimples/README.md` §4.6.2.

**A §8.4 descartou este slug com o argumento certo aplicado ao produto errado.** "Drill por número,
não busca por parte" é fatal para a consulta à la carte, que se vende por documento — e é
exatamente o contrato de que o MONITORAMENTO precisa, porque ele reconsulta processo já cadastrado
pelo número. Um endpoint, 22 regionais, sem uma linha nova no lado do monitoramento.

O que isso obrigou a mudar no contrato compartilhado:

- **`FonteProcessual::aceitaBuscaPorDocumento()`** — método novo. A `VarreduraProcessos` agrupava
  por parte e chamava por documento sempre que a parte existia; aqui isso devolveria `607`
  **cobrado**, sem processo nenhum, em toda varredura. Implementado `true` no TJSP e TJRJ.
- **`grau` viaja no alvo.** O número CNJ não o carrega; no TJSP ele escolhe o endpoint, aqui é
  param obrigatório da mesma chamada. Quem sabe é o `Processo`.
- **Sem o desconto de agrupamento**: 1 chamada por processo, sempre. A economia de "25 processos
  por uma consulta" é do e-SAJ, não daqui.
- **Fora do catálogo à la carte** (`config/advocacia.php`): não há como comprá-la com um CNPJ.

**Cobertura declarada sai de `ADVOCACIA_TRT_REGIOES_PROVADAS`, não do código.** A unificada anuncia
22 regionais (TRT1–22 e TRT24 — TRT3/MG e TRT23/MT não existem no catálogo), mas cada uma é um PJe
distinto atrás da mesma fachada, e `trf2_processos` já provou que param publicado não é prova de
índice. Hoje só o **TRT2** tem `200`; para as demais o `TribunalRouter::motivoNaoCobre()` recusa
antes de cobrar. Abrir regional nova = 1 smoke + 1 linha de env, sem deploy.

**Bug latente que o smoke revelou.** `PersistenciaProcessos::valorComparavel` fazia `(string)` no
valor cru dos polos — funciona no e-SAJ (polo é TEXTO) e estoura `Array to string conversion` no
PJe (polo é LISTA de objetos), abortando a gravação inteira. Corrigido com `poloEmTexto()`, que
compara **só o `nome`**: `tipo` e `representantes` mudam com o andamento e virariam alerta de
"mudança de parte".

**Duas armadilhas do shape, ambas medidas:** `detalhes.processo` vem prefixado pela classe
(`"ACPCiv 1000100-78..."`), e os **nomes das partes vêm abreviados** (`"R. A. S. E. R. S. A."`) —
só advogados por extenso. O nome completo aparece dentro do TEXTO das movimentações. Serve para
monitorar andamento; não serve para identificar quem litiga.

## Provedores alternativos ao InfoSimples (levantado 2026-08-02, doc pública, custo R$ 0)

Fecha parcialmente a pendência do backlog *"cotação Judit/Escavador como piso de preço"*. **Preço
de nenhum é público** — os dois exigem contato. O que dá para afirmar é contrato e arquitetura.

| | Judit.io | Escavador (Business API) | Digesto |
|---|---|---|---|
| busca por CPF/CNPJ | ✅ (+ OAB, nome) | ✅ (+ nome) | — |
| movimentações com data | ✅ | ✅ (endpoint próprio) | — |
| **webhook em movimentação nova** | ✅ | ✅ (callback "atualização de processo") | — |
| cobertura anunciada | Estadual, Federal, Trabalhista, **Eleitoral, Militar, Superior**, BNMP | endpoints para listar sistemas/tribunais; lista não publicada | — |
| preço | não publicado | créditos (header `Creditos-Utilizados`) | — |

⚠️ **Digesto foi absorvido pelo Jusbrasil Soluções.** O mercado está consolidando — menos
fornecedores independentes do que a lista sugeria.

### A diferença que importa não é cobertura, é ARQUITETURA

Os dois oferecem **webhook**. Todo o nosso motor é polling com backoff (1 → 2 → 4 dias,
`FREQUENCIA_MAX_DIAS`). Push elimina de uma vez três problemas que hoje custam código e dinheiro:

1. **A omissão da paginação instável** (~6% por passada, medido no e-SAJ) e toda a máquina de
   `possivel_lacuna` que existe só para compensá-la;
2. **O custo por chamada vira custo por processo monitorado** — previsível, e some o pior caso do
   TRT (1 chamada por processo, sem o desconto de agrupamento do e-SAJ);
3. **A vigilância da parte** ("entrou processo NOVO contra ela?") vira nativa: hoje é amostragem
   declarada com teto de 3 páginas e rodízio, justamente porque a relação não é ordenada por
   movimentação. O `tracking` da Judit aceita CPF/CNPJ e avisa quando **nasce** processo.

A Judit expõe três serviços: `requests` (consulta direta ao tribunal, assíncrona), `tracking`
(monitoramento contínuo com recorrência configurável) e `lawsuits` (leitura síncrona do datalake
deles, a mais barata).

### A pergunta que a doc NÃO responde — e que decide tudo

**Qual o atraso entre a movimentação acontecer e aparecer na API?**

O `lawsuits` lê de datalake indexado, não do tribunal. É exatamente a forma do DataJud, que
descartamos com medição (**5 a 15 dias de atraso**). Cobertura anunciada não é prova de frescor —
é o mesmo erro do `trf2_processos`, onde param publicado não era prova de índice.

**Como medir de graça, sem confiar em ninguém:** temos ground truth pago. 50 processos TJSP em
produção, 160 movimentações do TRT2 congeladas em fixture, com data e hora. Num trial/sandbox,
consultar os MESMOS processos e comparar movimentação a movimentação: o que eles têm que nós não
temos, o que nós temos que eles não têm, e **quantos dias de defasagem** na mais recente. Isso
responde em uma tarde o que nenhuma tabela comercial responde.

**Ordem sugerida:** trial dos dois → benchmark contra o corpus → só então cotar. Cotar antes de
medir é comprar cobertura anunciada.

## TJRJ eproc (2026-08-01) — o bloqueio tinha porta dos fundos

**`tribunal/tjrj/processo-eproc` responde `200`.** Fonte `tjrj_eproc_processos`
(`TjrjEprocProcessosFonte`), dois smokes de R$ 0,24 — o que a `/processo` não conseguiu em 12
tentativas e R$ 1,92. São acervos distintos: o eproc é o sistema eletrônico atual, a `/processo`
bate no legado. Fixturas em `tests/Fixtures/Consultas/tjrj_eproc_processos_{relacao,drill}_200.json`.

**Lição que generaliza:** *"tribunal bloqueado" é conclusão sobre um SLUG, não sobre um tribunal.*
Antes de declarar um tribunal impossível, esgotar os slugs irmãos do catálogo. Custo de descobrir
isso: 2 chamadas.

**O endpoint tem dois modos, e só um serve ao monitoramento:**

| modo | param | devolve | serve para |
|---|---|---|---|
| relação | `cnpj`/`cpf` | `lista_processos[]` — **1000** itens na Light, partes por extenso. `assunto` e `ultimo_evento` **vazios nos 1000**, `lista_partes` vazia, drill **`null`** | descobrir o que a parte tem. **Zero movimentação** |
| drill | `numero_processo` | relação vazia + `processo{}` com 11 campos e **`eventos[]`** (`evento`, `data_hora`, `descricao`, `usuario`, `documentos[]`) | **monitorar** |

⚠️ **1000 é redondo demais para ser o acervo.** A Light tem mais que isso no TJRJ, e a resposta não
traz `total`, `paginas` nem `pagina_atual` — é teto silencioso da origem. A relação é amostra
grande, não censo; a tela não pode prometer completude.

⚠️ Armadilhas do drill, todas medidas: `orgao_julgador` é **objeto** (`{nome,email,telefone}`), não
string — cru viraria array numa coluna de texto; `assuntos[].principal` é a **string `"Sim"`**, não
booleano; a classe chama-se `classe_acao`; os **CNPJs das partes vêm mascarados**
(`"29.1**************"`), os nomes não. E o `usuario` do evento (matrícula do servidor) fica FORA
do texto da movimentação: muda sem nada acontecer no processo e faria o hash `(data, texto)`
inventar movimentação nova a cada varredura.

**Segundo bug de roteamento que a expansão revelou.** Com duas fontes no mesmo segmento `8.19`, o
`TribunalRouter::resolver()` devolvia a primeira da ordem de registro — a bloqueada. A varredura
via `pronta() === false` e pausava o processo por "cobertura", com a fonte boa registrada e nunca
chamada. Corrigido: **fonte vendável tem preferência**, e só depois cai para a gated (que ainda
permite ao `motivoNaoCobre()` explicar o porquê).

**Falta para liberar:** decidir preço de venda (custo real R$ 0,24, não os R$ 0,04 listados) e o
que a tela promete sobre o teto de 1000.

## TJRJ, medido (2026-07-31) — o que 12 smokes e R$ 1,92 ensinaram

Contrato completo, listas de valores válidos e tabela de resultados: `docs/infosimples/README.md`
§4.6.1. O resumo que muda o plano dos próximos tribunais:

- **`comarca_regional` + `competencia` obrigatórios, e nenhum se deriva do CNPJ.** A busca é por
  comarca — cobertura do estado seriam 100 chamadas. Uma fonte processual pode não ser
  "documento entra, relação sai": `aplicavelPara()` passou a exigir os dois, senão a consulta
  queima um `607` **pago**.
- **`607`/`608` validam por PRESENÇA, em sequência** — cada chamada revela só o próximo param
  faltante. Mandar lixo em TODOS os candidatos de uma vez faz o `608` enumerar os valores
  aceitos: as listas de 100 comarcas e 23 competências saíram em 2 chamadas em vez de 4.
- **Ler `errors[]`, não `code_message`.** O `code_message` do `607` lista os params *envolvidos*
  (inclusive o `cnpj`, que estava correto); o motivo real vem no `errors[]`.
- **`header.parameters` do erro devolve os defaults que a origem aplica** — foi assim que
  apareceu a janela default de 2 anos (`ano_inicial=2025`), que silenciosamente esconde processo
  antigo. Ler esse campo em toda resposta de erro é diagnóstico grátis.
- **`600` é grátis (`billable: false`)** — sondar variação de param depois de um `600` não custa.
  Já `612` (nada consta), `607` e `608` são **billable a R$ 0,24**.
- **O bloqueio:** toda combinação em que a parte de fato litiga devolveu `600`; onde não litiga,
  `612` normal. A automação quebra ao montar a relação, então a fonte só sabe dizer "nada
  consta". Segue gated até a InfoSimples resolver (ticket com os `signature` das respostas).

## Definition of done, por tribunal

- [ ] classe `Fonte` implementando `FonteProcessual`, registrada em **9 pontos** (não só no
      `AppServiceProvider`): `config/consultas.php` ×3 (família `processual`, `fonte_nome`,
      `fontes` custo) · `config/advocacia.php` ×2 (`tipos_pessoa`, grupo `processual` do catálogo)
      · `ResultadoDetalhePresenter` ×4 (`ORDEM`, `SIGLAS`, `ORGAO`, braço do match em `blocos()`).
      Fonte fora dos 4 do presenter **cobra e não aparece na tela** (memory
      `project-fonte-dado-sem-veredito`)
- [ ] `aplicavelPara()` cobre os params obrigatórios que não se derivam do documento — sem isso a
      fonte queima `607` **pago** em produção (lição do TJRJ)
- [ ] smoke pago `200` com relação **cheia**, cru salvo em `tests/Fixtures/Consultas/`
- [ ] `movimentacoesDe()` devolve `{data ISO, texto}` — validado contra a fixture
- [ ] `aceitaNumeroProcesso()` **provado por smoke**, não presumido
- [ ] `tribunaisAtendidos()` com o `J.TR` correto
- [ ] contrato e ledger de gasto em `docs/infosimples/README.md`
- [ ] teste unitário de `params()` e `normalizar()`
- [ ] Pint limpo, suíte verde
- [ ] gate liberado em prod + `route:cache`

Quando esses itens fecham, o tribunal entra no monitoramento **automaticamente** — nenhuma alteração
do lado da feature.
