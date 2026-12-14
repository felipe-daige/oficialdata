---
status: concluido
atualizado: 2026-12-14
owner: OficialData
tags: [plataforma, camada-consultas, sancao, ofac, onu, icij, mte, base-propria]
---

# Listas públicas em base própria: OFAC, ONU, ICIJ e lista suja do MTE

Quatro fontes que a InfoSimples revende são, na origem, **arquivos abertos**. Desde 07/12/2026 o
código carrega os quatro no banco `rfb` e responde a consulta lá, por R$ 0, com o mesmo envelope
da revenda. A troca é por fonte e por `.env`, reversível sem deploy:

| Fonte (chave) | Slug | `.env` (padrão `infosimples`) | Origem | Busca |
|---|---|---|---|---|
| `ofac_sancoes` | `ofac/sancoes` | `CONSULTAS_OFAC_SANCOES_PROVIDER=listas_publicas` | SDN List (`SDN.CSV` + `ALT.CSV` + `ADD.CSV`) do Sanctions List Service do Tesouro dos EUA | nome |
| `onu_sancoes` | `onu/sancoes` | `CONSULTAS_ONU_SANCOES_PROVIDER=listas_publicas` | Lista consolidada do Conselho de Segurança (`consolidated.xml`) | nome |
| `icij_offshore_leaks` | `icij/offshore-leaks` | `CONSULTAS_ICIJ_OFFSHORE_LEAKS_PROVIDER=listas_publicas` | `full-oldb.LATEST.zip` do ICIJ (nós: entidades, pessoas, intermediários, outros) | nome |
| `sit_trabalho_escravo` | `sit/trabalho-escravo` | `CONSULTAS_SIT_TRABALHO_ESCRAVO_PROVIDER=listas_publicas` | PDF do Cadastro de Empregadores do MTE (gov.br) | CPF/CNPJ |

URLs em `config/listas_publicas.php`. Quatro downloads sem credencial, medidos da VPS em
07/12/2026 por IPv4.

**ICIJ: licença.** O dado do Offshore Leaks é ODbL (banco) e CC BY-SA (conteúdo), com cláusula
*share-alike* ([§ sanções](fontes-sancao-caminho-proprio.md)). **Decisão do Felipe em 08/12/2026:
ligar junto com as outras três.** Cada resultado leva a atribuição no campo `origem`
("Panama Papers (ICIJ Offshore Leaks Database, licença ODbL)"). OFAC (governo dos EUA), ONU e MTE
(dado público brasileiro) não têm restrição desse tipo.

## Carga

`php artisan listas:sync {lista?*} {--forcar}` (`SincronizacaoListasPublicas`), no desenho da PGFN:

1. baixa os arquivos para `storage/app/private/listas-publicas/<lista>-<hex>` (apagado no fim);
2. hash dos arquivos igual ao da última carga boa = nada a fazer (só o download custou);
3. cria `lista_<lista>_c<id>` (`origem_id`, `nome`, `documento`, `tokens text[]`, `dados jsonb`),
   importa em lotes de 1.000, indexa (GIN em `tokens`, `documento`, `origem_id`);
4. troca a view `lista_<lista>` numa transação e apaga as tabelas antigas da lista.

Falha em qualquer passo grava `erro` no ledger, apaga a tabela nova e **deixa a anterior no ar**.
Ledger: `lista_publica_carga`, na migration do `rfb` (editada, não nova).

Agenda (`AgendaCargas`, `routes/console.php`): OFAC 06:10, ONU 06:20, MTE 06:30 todo dia, ICIJ
06:40 aos domingos. O painel `/app/admin/bases-locais` mostra as quatro e o botão "atualizar agora"
chama `listas:sync <lista>` pelo scheduler.

Medido em 07/12/2026, carga real num schema descartável:

| Lista | Linhas | Download | Tempo | Tabela |
|---|---:|---:|---:|---:|
| OFAC | 39.771 (com apelidos) | 8,6 MB | 15 s | 28 MB |
| ONU | 3.744 (com apelidos) | 2,2 MB | 3 s | 4 MB |
| MTE | 505 | 0,5 MB | 2 s | 0,6 MB |
| ICIJ | 1.611.680 | 73 MB | 139 s | 664 MB |

A troca de versão do ICIJ ocupa duas tabelas por alguns minutos (~1,3 GB); disco livre em
07/12/2026: 64 GB.

## Importadores

- **OFAC** (`ImportadorOfac`): CSV sem cabeçalho, `-0-` = vazio, `\x1A` no fim. Apelido do ALT vira
  linha própria com o registro principal em `dados` + `alias`; o resultado mostra
  "NOME PRINCIPAL (a.k.a. APELIDO)".
- **ONU** (`ImportadorOnu`): `XMLReader` em fluxo; nome = `FIRST..FOURTH_NAME`; cada
  `*_ALIAS/ALIAS_NAME` vira linha do mesmo `DATAID`. Versão = `dateGenerated`.
- **ICIJ** (`ImportadorIcij`): lê os quatro CSVs de nós direto do zip (`zip://`), sem extrair, e
  põe a atribuição da licença em `origem`.
- **MTE** (`ImportadorTrabalhoEscravo` + `TextoCadastroEmpregadores`): `pdftotext -layout` e um leitor
  de colunas. A âncora é a linha com ID e CPF/CNPJ; nome e endereço quebram acima e abaixo dela e são
  juntados por coluna de caractere. Linha colada a duas âncoras vai para a que está mais
  desequilibrada para o lado dela (a célula do PDF é centrada). Inclusão por ordem judicial traz
  `(*N)` no nome: a marca sai e o texto da nota de rodapé vai em `observacao`. Menos de
  `listas_publicas.mte_escravo.minimo_linhas` (50) linhas = layout novo, a carga falha.
  Medido no PDF de 07/12/2026: 505 de 505 com nome e documento; nos casos raros em que uma linha do
  PDF mistura pedaços de duas linhas da tabela, nome ou endereço podem levar um pedaço do vizinho.
  A busca é pelo documento, que é exato.

## Busca

`BuscaListasPublicas`:

- **documento** (MTE): igualdade dos dígitos.
- **nome**: `NomeTokens` tira acento, caixa, pontuação, partículas e sufixos societários e ordena
  as palavras. Candidato = palavras do alvo contidas no registro **ou** as do registro contidas no
  alvo com ao menos duas palavras (nome curto da lista dentro do nome completo do cadastro). Nota =
  Jaccard 0..100, corte em `listas_publicas.busca.score_minimo` (50), um resultado por registro.
  "MADURO MOROS, Nicolas" casa "Nicolás Maduro Moros" com 100; "SILVA" sozinho não acusa
  "José da Silva Santos". Medido: 13 a 47 ms por busca, inclusive no ICIJ.

## Provider

`ListasPublicasProvider` (`listas_publicas`, no `ProviderResolver` e em
`OrigemExecucao::PROVIDERS_BASE_PROPRIA`): `billable: false`, `price: 0.0`, envelope igual ao da
revenda de cada slug, então as quatro classes `Fonte` não mudaram de contrato. Nada encontrado =
`nao_encontrado` (o `612` da revenda) = Negativa. Lista ainda não carregada = `retry` sem cobrar, e
`pronta()` fica falsa (cache de 5 min), como na PGFN. Diferença honesta: não há comprovante de tela;
vai o endereço da origem em `site_origem`.

O trait `Concerns\UsaListaPublicaLocal` lê `consultas.<chave>_provider` e, no ramo local, troca o
gate do token da InfoSimples pela lista carregada.

## Ligar em produção

**Ligado em 14/12/2026** (PR #267): os quatro passos abaixo foram feitos e as quatro fontes
respondem por `listas_publicas`, `pronta()` verdadeira no worker. Voltar à revenda = trocar o valor
no `.env` para `infosimples`, `config:cache` e `queue:restart`.

Depois do merge e do `puxar`:

1. DDL do ledger à mão no `rfb` (a migration foi editada): `create table if not exists
   lista_publica_carga (...)`, igual ao `upListasPublicas()`;
2. `php artisan listas:sync` (as quatro) como `www-data` no `app-1` e conferir no painel;
3. buscas de conferência com nomes conhecidos de cada lista e um CPF/CNPJ do PDF;
4. `.env` das quatro, `config:cache` em app, workers e scheduler, `queue:restart` e PID
   novo em todos os workers.

## Log

- 2026-12-14: Ligado em produção. DDL do ledger no `rfb`, carga das quatro (OFAC 39.855 linhas, versão
  10/12, 18 s; ONU 3.760, 13/12, 3 s; ICIJ 1.611.680, 07/12, 142 s; MTE 505, 10/12, 2 s), buscas de
  conferência (Maduro na OFAC com nota 100, nome comum sem acusação, nome listado na ONU, Mossack
  Fonseca no ICIJ com a atribuição ODbL, CNPJ do PDF no MTE) e `.env` das quatro.
- 2026-12-08: Felipe decide ligar o ICIJ também; atribuição da licença em cada resultado.
- 2026-12-07: Código, carga e testes. Carga real das quatro listas num schema descartável do
  banco de teste: números acima. Nada ligado em produção.
