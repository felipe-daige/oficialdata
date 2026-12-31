---
status: em-andamento
atualizado: 2026-12-18
owner: Claude
tags: [plataforma, rfb, dados-abertos, societario, carga-mensal]
---

# Dump da RFB — quadro societário e contatos cadastrais dentro de casa

## Uso na Ficha do Imóvel

A consulta `empresas-socio` usa a base mensal nacional a custo de fonte zero. A API separa o indício de CPF parcial com nome do vínculo por CNPJ completo e omite o quadro de outros sócios. A qualificação é do vínculo pesquisado. O limite de detalhes é compartilhado entre vínculos ativos e encerrados. [Campos e preço da avulsa](../../plataforma/api/relatorios.md).

## Contexto

O produto sabe responder **CNPJ → dados** de graça (minhareceita, cache de 12 h, é o que serve
`/consulta` e a fonte `cadastro`). Não sabia responder o **inverso** — *em que empresas este
CPF/CNPJ é sócio?* —, que é a pergunta da Busca de Bens para devedor urbano, o perfil em que as
outras quatro fontes do kit voltam vazias.

As duas saídas para o inverso são a Direct Data (`vinculos_societarios`, R$ 1,84 de custo por alvo)
e os **dados abertos do CNPJ**, que trazem o quadro societário do Brasil inteiro, de graça, uma vez
por mês. Esta página é sobre a segunda: baixar 686 MB por mês e responder daqui em diante sem custo
marginal nenhum. As duas coexistem de propósito — o racional está em
[`../produtos/busca-de-bens/estado-atual.md`](../../produtos/busca-de-bens/estado-atual.md) §11.4.

## Estado atual

| Peça | Onde |
|---|---|
| Origem (listar/baixar) | `app/Services/Rfb/RepositorioDumpRfb.php` |
| Zip → `COPY` | `app/Services/Rfb/ImportadorSocios.php` · `ImportadorEstabelecimentos.php` |
| Carga, diff e publicação | `app/Services/Rfb/SincronizacaoSocios.php` |
| Carga e publicação de contatos | `app/Services/Rfb/SincronizacaoEstabelecimentos.php` |
| Busca (CPF/CNPJ → empresas) | `app/Services/Rfb/ParticipacaoSocietaria.php` |
| Nome canônico dos dois lados | `app/Services/Rfb/NomeCanonico.php` |
| Comandos | `rfb:socios-sync` · `rfb:estabelecimentos-sync` |
| Fonte do catálogo | `app/Services/Consultas/Fontes/Advocacia/ParticipacaoSocietariaFonte.php` |
| Provider (lê o banco local) | `app/Services/Consultas/Providers/RfbDumpProvider.php` |
| Config | `config/rfb.php` · conexão `rfb` em `config/database.php` |
| Migrations | `database/migrations-rfb/` (banco `rfb`, path próprio) |
| Testes | `tests/Feature/Advocacia/ParticipacaoSocietariaRfbTest.php` |

### Banco separado, e por quê

A carga vive no banco **`rfb`**, não no `fiscaldock`. São ~2,8 GB que se reconstroem inteiros da
origem pública em ~7 minutos; deixá-los no banco do app faria o `pg_dump` diário
([`../operacao/backup-restore.md`](../../operacao/backup-restore.md)) carregar 3,5 GB de dado que não é
nosso e que nem precisa de backup. Nenhuma query cruza os dois bancos: a busca entra com CPF/CNPJ e
sai com uma lista de CNPJs.

### Tabelas

| Tabela | O que é |
|---|---|
| `socios` | **View**. Aponta sempre para o snapshot publicado |
| `socios_c<id>` | Snapshot de uma competência, `unlogged`, nome derivado do id da carga |
| `rfb_carga` | Ledger: competência, arquivos, bytes, linhas, entradas, saídas, erro |
| `rfb_socio_evento` | Entradas e saídas apuradas no diff entre duas competências |
| `rfb_qualificacao` | Domínio da origem: `49` → *Sócio-Administrador* |
| `estabelecimentos_contatos` | **View**. CNPJ → e-mail e até dois telefones do snapshot publicado |
| `estabelecimentos_contatos_c<id>` | Projeção compacta e `unlogged`; linhas sem contato não entram |

## Fluxos

> **Painel e agenda (2026-09-25):** estado, erro e "atualizar agora" das duas cargas em
> `/app/admin/bases-locais` (ver `docs/produtos/admin/README.md`). Os horários moram em
> `App\Support\AgendaCargas` — mudar a agenda é mudar ali, não no `routes/console.php`. ⚠️ As
> cargas de 2026-09-15 falharam no download (`Socios0.zip`/`Estabelecimentos0.zip` "falhou em 6
> faixa(s)") e só apareceram porque o painel mostrou.
>
> 🔴 **Causa raiz (2026-09-25), medida:** a origem passou a ESTRANGULAR conexões simultâneas.
> 6 faixas em paralelo = ~0,9 MB/s no TOTAL (105–205 KB/s cada, e ~20 KB/s na hora ruim); 2 = ~8 MB/s
> (4 MB/s cada); 1 = 5 MB/s. Três defeitos do `RepositorioDumpRfb` transformavam lentidão em falha:
> `CURLOPT_TIMEOUT` de 900 s matava faixa ainda andando; a tentativa seguinte APAGAVA a parte e
> recomeçava do zero; e o erro do curl era descartado ("falhou em 6 faixa(s)" sem motivo).
> Corrigido: **2 conexões** (`RFB_DUMP_CONEXOES`), **retomada** da faixa de onde parou, aborto só
> por velocidade mínima (10 KB/s por 120 s) em vez de tempo total, 5 tentativas e o motivo
> (`HTTP 206, curl 18 …`) na mensagem. Teste contra servidor local que corta a resposta:
> `tests/Feature/Rfb/RepositorioDumpRfbDownloadTest.php`.

### Carga mensal (`rfb:socios-sync`, dia 15 às 03:00 UTC)

1. **Listar** a competência mais nova por `PROPFIND` no WebDAV do share público.
2. **Guardar disco**: abaixo de 12 GB livres a carga não começa — encher `/` derruba o Postgres da
   produção junto.
3. Para cada um dos 10 `Socios*.zip`: baixar em 6 conexões (faixas `Range:`), transformar linha a
   linha e `COPY` para o snapshot novo, **apagar o zip**.
4. **Indexar** `doc_socio` só no fim (índice durante a carga custa minutos; no fim, segundos).
5. **Diff** contra o snapshot publicado → `rfb_socio_evento`.
6. **Publicar**: `create or replace view socios as select * from <novo>`, em transação.
7. **Descartar** snapshots órfãos (a carga que morreu no meio deixa alguns GB para trás).

A busca continua respondendo a competência velha durante os ~10 minutos da carga: a view só troca no
passo 6, e a tabela velha só cai no 7.

### Contatos mensais (`rfb:estabelecimentos-sync`, dia 15 às 04:00 UTC)

Reutiliza origem, download paralelo, diretório, banco `rfb` e ledger. Lê os 10
`Estabelecimentos*.zip` em stream e persiste somente CNPJ completo, e-mail válido e até dois
telefones das linhas que têm algum contato. A view `estabelecimentos_contatos` troca somente depois
dos dez shards e o snapshot anterior continua servindo durante toda a carga. O grafo consulta essa
view em lote e preenche só as lacunas deixadas pelos resultados salvos e pela Minha Receita.

### Busca

`ParticipacaoSocietaria::buscar($documento, $nome)`:

- **CNPJ (14 dígitos)** — chave exata: a origem publica CNPJ de sócio PJ por inteiro.
- **CPF (11 dígitos)** — vira máscara `***DDDDDD**` (os 6 do meio) **+ nome canônico**. Sem nome,
  devolve `nome_obrigatorio` e a fonte se declara indisponível **sem cobrar**.
- **Raiz provisória do canvas** — `buscarPorMascara($mascara, $nome)` aceita a forma pública
  diretamente, com o mesmo nome obrigatório e a mesma confiança `INDICIO`; não reconstrói CPF nem
  cria `Participante`.
- Devolve `ativas` (do snapshot) e `encerradas` (do `rfb_socio_evento`, tipo `S`), com a
  competência.

A razão social não vem do dump — ela é buscada na minhareceita pela `ParticipacaoSocietariaFonte`,
com teto de 8 empresas por busca.

## O layout da origem, medido

Endereço antigo (`arquivos.receitafederal.gov.br/dados/cnpj/dados_abertos_cnpj/AAAA-MM/`) responde
**404**. O que existe hoje é um share Nextcloud do SERPRO, acessível por WebDAV com o token do share
como usuário e senha vazia:

```bash
curl -u 'YggdBLfdninEJX9:' -X PROPFIND -H 'Depth: 1' \
  https://arquivos.receitafederal.gov.br/public.php/webdav/2026-08/
```

`SOCIOCSV`, 11 campos, `;`, tudo entre aspas, LATIN1:

```
"42858754";"2";"RODRIGO ...";"***342537**";"49";"20221213";"";"***000000**";"";"00";"5"
 raiz      ident nome        cpf/cnpj      qual  entrada  país repr      repr repr faixa
```

**Não existe campo de saída.** Quem sai some do arquivo do mês seguinte — daí o diff.

`Socios*.zip` entra integralmente. De `Estabelecimentos*.zip` (5,3 GB compactados) entra somente a
projeção de contatos; `Empresas*.zip` (1,4 GB) continua fora porque razão social e situação
cadastral já chegam de graça pela minhareceita, e a mediana de participações por pessoa é **1**.

**Exceção (2026-09-28):** `rfb:cnpj-indexavel-sync` lê `Empresas*` (porte, capital, natureza) e
`Estabelecimentos*` (matriz, situação) só para montar a lista curada `cnpj_indexavel` do sitemap
de empresas — as projeções de trabalho morrem no fim e fica uma tabela de 100 mil linhas. Ver
[`../produtos/consulta-publica/README.md`](../../produtos/consulta-publica/README.md) §9.

## Medições (2026-08-18, nesta VPS)

| O quê | Medida |
|---|---|
| `Socios*.zip` (10 arquivos) | 686 MB |
| Download, 1 conexão | 0,55 MB/s |
| Download, 6 conexões | 3,0 MB/s (78 MB em 26 s) |
| `COPY` | 2,02 M linhas em 5,2 s (~8 MB de pico no PHP) |
| Linhas, competência 2026-07 | 27.992.378 (653 MB baixados, 412 s ponta a ponta) |
| Tabela + índice | 2.760 MB |
| Pico de disco na troca | ~9 GB (snapshot novo + atual + zips) |

### Por que o resultado é INDÍCIO, com número

No shard 9 de 2026-08 (2.019.150 linhas, 1/10 da base):

| Medida | Valor |
|---|---:|
| Linhas de sócio PF | 1.970.095 |
| Máscaras distintas | 746.724 (de 10⁶ possíveis) |
| Nomes distintos por máscara | média 2,5 · p99 9 · máx 20 |
| Máscaras com mais de um nome | 463.862 (62%) |
| Nomes que ocorrem sob uma única máscara | **97,5%** |
| Pior homônimo | `JOSE CARLOS DA SILVA`, 171 máscaras |

Em um décimo da base, três quartos do espaço de máscaras já está ocupado: **máscara sozinha não
identifica ninguém**. Máscara + nome completo identifica em 97,5% dos casos — e é por causa dos
outros 2,5% que o achado sai como `INDICIO` e nunca como `CONFIRMADO`. Quem promove a participação a
prova é a ficha da junta comercial (`jucesp_ficha`/`jucesp_completa`).

## Gaps

- [ ] Competência 2026-08 carregada e diff apurado contra 2026-07 (é o primeiro diff real).
- [ ] Kit `busca-de-bens` de produção ainda tem 4 fontes: o seeder usa `firstOrCreate` e kit é dado
      editável no admin. Ligar a quinta é ação de admin, não deploy.
- [ ] Sócio PJ não abre a cadeia holding → operacional automaticamente (o JOIN recursivo é nosso e
      ainda não existe).
- [ ] `Empresas*` fora: se um dia a razão social precisar existir offline (relatório em lote, por
      exemplo), são +1,4 GB de download e ~5 GB de tabela.

## Testes

`tests/Feature/Advocacia/ParticipacaoSocietariaRfbTest.php` — 16 casos, sem rede e sem banco `rfb`
(o seam é `RFB_SOCIOS_DISPONIVEL` no `phpunit.xml`). Protegem, em ordem de gravidade: o achado nunca
sobe de indício; CPF sem nome não consulta; a raiz de 8 dígitos vira CNPJ pela conta oficial;
participação encerrada não vira patrimônio atual; os dois lados do casamento usam a mesma
normalização de nome.

## Decisões já tomadas

- **2026-08-18** — Banco separado (`rfb`), não schema no `fiscaldock`: backup e blast radius.
- **2026-08-18** — Snapshot inteiro por competência + troca de view, em vez de `UPDATE` incremental:
  28 M de `UPDATE` por mês numa VPS de 7 GB de RAM gera WAL e bloat que o disco compartilhado com a
  produção não comporta. Tabela `unlogged` pela mesma razão.
- **2026-08-18** — Nome normalizado **na escrita**. Normalizar na query mataria o índice.
- **2026-08-18** — Tabela do snapshot nomeada pelo **id da carga**, não pela competência: refazer um
  mês não pode esbarrar no nome do snapshot que está no ar.
- **2026-08-18** — Diff só entre duas cargas **completas** de competências **diferentes**. Comparar
  uma carga cheia com uma parcial gerou 26 milhões de "entradas" fantasma na primeira tentativa.

## Log de progresso

- 2026-10-05 — Participação societária RFB gratuita na plataforma, com a cota compartilhada de `PricingCatalogService::gratuitoCapStatus` (5 alvos antes da primeira compra); bônus e saldo manual não liberam, depósito confirmado remove o bloqueio. API conserva o preço do canal.

- **2026-08-24** — A pipeline existente ganhou a projeção compacta de contatos de
  `Estabelecimentos*.zip`: comando mensal separado, mesmo WebDAV/banco/ledger, snapshot `unlogged`
  e troca atômica de view. O canvas usa o dump oficial como último fallback para e-mail e telefone;
  o caso de regressão é o CNPJ `03.361.252/0001-34`, cujo e-mail a Minha Receita omitiu.

- **2026-08-23** — A leitura ganhou `buscarPorMascara()`, usada pela raiz provisória da Investigação
  quando o usuário só possui máscara + nome. A normalização aceita `***123456**` e a forma pontuada,
  mas recusa seis dígitos soltos; saída continua `INDICIO` e não persiste pessoa. O mesmo método
  passou a ampliar, por clique, nós mascarados encontrados no QSA de uma investigação comum; o
  canvas salva só o id escolhido e consulta novamente o snapshot vigente a cada abertura.

- **2026-08-18** — Pipeline no ar: download paralelo, `COPY`, índice, diff, troca de view, ledger,
  limpeza de órfãos. Fonte `participacao_societaria` registrada no catálogo (R$ 1,00) e no kit do
  seeder. Competência 2026-07 carregada: 27.992.378 linhas.
- **2026-09-25** — Painel `/app/admin/bases-locais` e `AgendaCargas`; descobertas as cargas de 2026-09 falhadas no download.
- **2026-09-25** — Download corrigido: origem estrangula 6 conexões; agora 2 conexões + retomada de faixa + aborto por velocidade mínima + motivo no erro.

## Participação societária gratuita (2026-10-05)

- [x] Gratuidade na plataforma com a cota pré-depósito existente.

Desde 24/12/2026 a cota é de 15 consultas grátis por dia para quem não assina, com ou sem depósito, compartilhada com o cadastro: `trial.limite_gratuitas_dia`. Assinante, acordo, teste e administrador não têm limite. Seleções com fontes pagas seguem a cobrança normal e não usam essa cota. Regra inteira em [Cota diária](../../plataforma/camada-consultas/cota-diaria.md#grátis-com-limite-15-por-dia-para-quem-não-assina).

- 2026-10-05 — Cota pré-depósito ampliada para 5; cards gratuitos mostram usados/limite e restantes da cota compartilhada, somente para contas sujeitas ao limite.
