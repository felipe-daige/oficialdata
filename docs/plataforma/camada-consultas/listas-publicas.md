---
status: em-andamento
atualizado: 2026-12-29
owner: OficialData
tags: [plataforma, camada-consultas, sancao, ofac, onu, icij, mte, pep, ue, reino-unido, base-propria]
---

# Listas públicas em base própria: OFAC, ONU, ICIJ, lista suja do MTE, PEP, União Europeia e Reino Unido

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

## PEP, União Europeia e Reino Unido (28/12/2026)

| Fonte (chave) | Slug | Origem | Busca |
|---|---|---|---|
| `pep_cgu` | `cgu/pep` | CSV mensal de Pessoas Expostas Politicamente do Portal da Transparência (CGU), um zip por mês | CPF parcial e nome |
| `ue_sancoes` | `ue/sancoes` | Lista consolidada de sanções financeiras da Comissão Europeia (XML 1.1) | nome |
| `uk_sancoes` | `uk/sancoes` | UK Sanctions List do governo britânico (FCDO) | nome |

As três só existem na base própria: não há revenda nem chave de `.env` para voltar.

**As três estão fechadas ao público.** Não entram em `advocacia.fontes_publicas_liberadas`, em
composição de relatório, na API nem na cota. O relatório R1 não muda.

**PEP é indício, não acusação.** A CGU publica o CPF mascarado (`***.999.999-**`), então o achado
exige os 6 dígitos visíveis e o nome parecido, e pede confirmação (`requer_revisao_manual`). A lista
não traz parentes nem colaboradores. A publicação é mensal e sai com meses de atraso: em
28/12/2026 o último mês disponível era 10/2026. A carga tenta o mês corrente e recua até 6 meses.
Quem passou do fim da carência some; sem data de fim de carência, o registro continua aparecendo.

**Cargo público não é sanção.** A `pep_cgu` é do grupo `politico` no `Relatorios\LeitorResultados`, que
o semáforo não lê, e do assunto "Cargo Público" na ficha em PDF e no resultado por pessoa. O assunto só
aparece quando a fonte foi consultada: ficha sem ele não o lista entre o que falta. Sem cargo, o selo é
neutro ("Não Encontrado"), fora da contagem de "Nada Consta". Nunca é "restrição" nem "irregular".

As listas de sanção e de controle (`ue_sancoes`, `uk_sancoes`, `cepim`, `leniencia`, `ceaf`,
`icij_offshore_leaks`, `tcu_cnp`, `tcu_cni_inidoneo`, `tcu_cni_inabilitado`, `tcu_contas_irregulares`)
são do grupo `sancao`. Nenhuma delas está na composição de R1 a R4.

### Medidas de 28/12/2026

Arquivos reais da origem, carregados pelos importadores de verdade num schema descartável do banco
de teste da worktree (origem HTTP fingida com os arquivos já baixados, então o tempo não inclui o
download). Nada rodou em produção.

| Lista | Linhas (uma por nome) | Registros | Arquivo | Tempo | Tabela com índices | Versão |
|---|---:|---:|---:|---:|---:|---|
| PEP | 133.773 | 133.773 | 2,4 MB | 15 s | 62 MB | 10/2026 |
| União Europeia | 26.827 | 8.009 | 31 MB | 7 s | 21 MB | 16/12/2026 |
| Reino Unido | 15.069 | 5.784 (sem os 694 navios) | 21 MB | 3 s | 10 MB | 23/12/2026 |

Na PEP cada linha é uma função de uma pessoa. Há 1.026 nomes com mais de um CPF parcial: o nome
sozinho não identifica ninguém. Mínimos de linhas para publicar (`listas_publicas.minimos`):
100.000, 15.000 e 8.000.

Homônimo, medido em 28/12/2026 no banco de teste, com sócios sorteados da base da Receita (só leitura)
e o corte padrão de 50:

| Lista | Pessoas acusadas | Empresas acusadas |
|---|---|---|
| União Europeia | 0 de 1.000 | 2 de 1.000 |
| Reino Unido | 0 de 1.000 | 2 de 1.000 |
| PEP, CPF de um sócio com o nome de outro | 0 de 5.000 | não se aplica |

Na PEP, com CPF e nome do mesmo sócio, 17 de 5.000 foram encontrados. A medição não diz se cada achado é
a mesma pessoa. Limite combinado para rever o corte: 1%.

### Licença de reuso (conferida em 28/12/2026)

- **PEP (CGU).** A base legal é o [Decreto 8.777/2016](https://www.planalto.gov.br/ccivil_03/_ato2015-2018/2016/decreto/d8777.htm),
  art. 4º: os dados de transparência ativa do Poder Executivo federal "são de livre utilização pelos
  Poderes Públicos e pela sociedade", e a definição de dados abertos (art. 2º, III) limita a
  exigência a creditar a autoria ou a fonte. A página de termos de uso do próprio Portal da
  Transparência não foi lida (o endereço tentado, `/sobre/termos-de-uso`, respondeu HTTP 405), então
  **um termo específico do portal não foi confirmado**. A LGPD continua valendo: são dados pessoais.
- **União Europeia.** O [aviso legal da Comissão Europeia](https://commission.europa.eu/legal-notice_en)
  licencia o conteúdo da UE daquele site em CC BY 4.0, com crédito e indicação de mudanças, pela
  Decisão de 12/12/2011 sobre reuso. **A licença específica do arquivo de sanções não foi
  confirmada**: a ficha do conjunto em `data.europa.eu` recusou a leitura (HTTP 403).
- **Reino Unido.** A [página da UK Sanctions List](https://www.gov.uk/government/publications/the-uk-sanctions-list)
  diz que o conteúdo está sob a Open Government Licence v3.0, "except where otherwise stated". O
  texto da licença no National Archives não foi lido (HTTP 403), e o arquivo é servido por
  `sanctionslist.fcdo.gov.uk`, onde a licença não foi conferida à parte.

Antes de vender ou redistribuir UE e Reino Unido, fechar os dois pontos não confirmados e pôr o
crédito da origem no resultado.

### Bloqueios antes de relatório, monitoramento ou venda

Abertos:

- **PEP no monitoramento.** `DiffPorFonte::entre()` ignora a PEP, que não tem selo, mas
  `DiffPorFonte::contagens()` avisa o cliente quando muda o número de "possíveis cargos": decidir o
  texto desse aviso antes de abrir o monitoramento. PEP nunca é "restrição" nem "irregular".
- **PEP em relatório.** O grupo `politico` não acende o semáforo, mas `LeitorResultados::situacao()`
  continua devolvendo `positiva` quando há cargo (quer dizer "encontrado"). Relatório que puser a PEP
  precisa escrever o achado pelo grupo, nunca pela situação sozinha.
- **União Europeia e Reino Unido.** Antes de vender, decidir o selo neutro para as listas por nome na
  consulta avulsa. Hoje o achado sai como "Irregular", igual à ONU, apesar de ser só semelhança de nome.
- **Licença de reúso.** Os dois pontos não confirmados da seção acima.

Resolvidos em 29/12/2026:

- A PEP não é mais lida como irregularidade pelo semáforo nem posta no assunto Sanções da ficha.
- Falha de download ou de zip grava linha com `erro` no ledger.
- O "nada consta" da União Europeia e do Reino Unido diz a data da lista consultada, e o bloco leva
  `versao` nos dois desfechos.

## Carga

`php artisan listas:sync {lista?*} {--forcar}` (`SincronizacaoListasPublicas`), no desenho da PGFN:

1. baixa os arquivos para `storage/app/private/listas-publicas/<lista>-<hex>` (apagado no fim);
2. hash dos arquivos igual ao da última carga boa = nada a fazer (só o download custou);
3. cria `lista_<lista>_c<id>` (`origem_id`, `nome`, `documento`, `tokens text[]`, `dados jsonb`),
   importa em lotes de 1.000, indexa (GIN em `tokens`, `documento`, `origem_id`);
4. troca a view `lista_<lista>` numa transação e apaga as tabelas antigas da lista.

A linha do ledger nasce antes do download. Qualquer falha (download, zip ou importação) grava `erro`
nela, apaga a tabela nova e **deixa a anterior no ar**. Arquivo igual ao publicado apaga a linha, para o
painel não mostrar carga sem fim. Na PEP, mês mais
antigo que o da última carga boa falha, salvo com `--forcar`.
Ledger: `lista_publica_carga`, na migration do `rfb` (editada, não nova).

Agenda (`AgendaCargas`, `routes/console.php`): OFAC 06:10, ONU 06:20, MTE 06:30 todo dia, ICIJ
06:40 aos domingos, União Europeia 06:50 e Reino Unido 07:00 todo dia, PEP 07:10 às segundas
(horários do scheduler, em UTC). O painel `/app/admin/bases-locais` mostra as sete e o botão
"atualizar agora" chama `listas:sync <lista>` pelo scheduler. Sem argumento, `listas:sync` carrega as
sete. O ledger já existe em produção, então as três novas não pedem DDL.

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

- **PEP** (`ImportadorPep`): CSV `;` em Latin-1 lido direto do zip; guarda só os 6 dígitos visíveis do
  CPF e só aceita a máscara `***.999.999-**`; tira o prefixo "(CUMULATIVAMENTE)" do nome. Cabeçalho diferente falha a carga. Versão =
  competência do nome do CSV.
- **União Europeia** e **Reino Unido** (`ImportadorUe`, `ImportadorUk`, trait `LeSancoesEmXml`):
  `XMLReader` em fluxo, uma linha por nome em letra latina; navios ficam fora. XML cortado falha a
  carga. Versão = data de geração do arquivo.

## Busca

`BuscaListasPublicas`:

- **CPF parcial e nome** (PEP): os 6 dígitos iguais e o nome com nota a partir do corte; carência
  vencida (dia de São Paulo) sai do resultado.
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
2. `php artisan listas:sync ofac onu icij mte_escravo` como `www-data` no `app-1` e conferir no painel;
3. buscas de conferência com nomes conhecidos de cada lista e um CPF/CNPJ do PDF;
4. `.env` das quatro, `config:cache` em app, workers e scheduler, `queue:restart` e PID
   novo em todos os workers.

PEP, União Europeia e Reino Unido foram carregadas em produção em 29/12/2026, a R$ 0:

| Lista | Linhas | Versão |
|---|---:|---|
| Reino Unido | 15.069 | 2026-12-23 |
| União Europeia | 26.827 | 2026-12-16 |
| PEP | 133.773 | 2026-10 |

As três fontes continuam fechadas ao público, sem mudança no `.env`.

## Log

- 2026-12-29: Carga de PEP, União Europeia e Reino Unido em produção (R$ 0). PEP no grupo e assunto
  próprios de cargo público, listas de sanção no grupo `sancao`, falha de download no ledger e data da
  lista no "nada consta" da União Europeia e do Reino Unido.
- 2026-12-28: PEP, União Europeia e Reino Unido na base própria, com agenda e painel. Medidas com os
  arquivos reais no banco de teste. Fontes fechadas ao público; nada carregado em produção.
- 2026-12-14: Ligado em produção. DDL do ledger no `rfb`, carga das quatro (OFAC 39.855 linhas, versão
  10/12, 18 s; ONU 3.760, 13/12, 3 s; ICIJ 1.611.680, 07/12, 142 s; MTE 505, 10/12, 2 s), buscas de
  conferência (Maduro na OFAC com nota 100, nome comum sem acusação, nome listado na ONU, Mossack
  Fonseca no ICIJ com a atribuição ODbL, CNPJ do PDF no MTE) e `.env` das quatro.
- 2026-12-08: Felipe decide ligar o ICIJ também; atribuição da licença em cada resultado.
- 2026-12-07: Código, carga e testes. Carga real das quatro listas num schema descartável do
  banco de teste: números acima. Nada ligado em produção.
