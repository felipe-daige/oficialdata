---
status: concluido
atualizado: 2026-08-31
owner: OficialData
tags: [plataforma, cnpj, rfb, normalizacao, identidade]
---

# CNPJ alfanumérico — o que já está pronto e o que falta

> ⏳ **Nasce com validade — e a validade venceu em 2026-08-31.** O que sobrevive já está em
> [`identidade/README.md`](identidade/README.md), seção *A chave do documento*. Este arquivo é o
> registro do trabalho (o inventário, as armadilhas, os números) e **deve ser apagado** assim que
> ninguém mais precisar da arqueologia — regra do [`../README.md`](../README.md).

## O fato

Pela **IN RFB 2.229/2024**, em vigor desde **julho de 2026**, o CNPJ deixou de ser um número: a
raiz (8 posições) e a ordem (4) aceitam **letras**. Só os dois dígitos verificadores continuam
numéricos.

Não é hipótese futura — o dump de Estabelecimentos de 2026-08 já traz o primeiro:

```
"00000000";"E08G";"12"     raiz 00000000 · ordem E08G · DV 12
                           agência do Banco do Brasil, aberta em 31/07/2026
```

**DV alfanumérico:** cada posição entra na soma pelo **código ASCII menos 48** (`'0'`→0 … `'9'`→9,
`'A'`→17 … `'Z'`→42). Os pesos não mudam. Isso não foi deduzido de documentação: foi conferido
contra o registro acima, que a Receita publica com DV `12`. E como `ord($c) - 48` é idêntico a
`(int) $c` no intervalo `0-9`, **nenhum CNPJ numérico muda de DV** — a regra nova é retrocompatível
por construção.

## O que JÁ está pronto (não refazer)

| Onde | O quê |
|---|---|
| `App\Support\Cnpj` | `normalizar()` (`[0-9A-Z]` + `strtoupper`) é a chave canônica. `valido`, `matriz`, `daRaiz`, `ehFilial` e `formatar` passam por ela. `dv()` usa `ord($c)-48` |
| `App\Support\Cnpj::digitos()` | 🔴 **Continua numérico DE PROPÓSITO.** Ver armadilha 1 |
| `ImportadorEstabelecimentos` | Escreve o CNPJ alfanumérico certo no dump da RFB |
| `ContatoEstabelecimento::buscarMuitos` | Lê com `normalizar()` — era o lado que faltava |
| `App\Support\Documento::normalizar()` | **2026-08-31.** A chave canônica das colunas MISTAS (CPF **ou** CNPJ). Desempata pelo DV — ver abaixo |
| `App\Support\Documento::ehCpf/ehCnpj` | **2026-08-31.** Passaram a classificar por `normalizar()`. Antes mediam `strlen(Cnpj::digitos())` e **não reconheciam CNPJ alfanumérico** |
| `App\Support\Documento::sqlChave/sqlEhCnpj/sqlEhCpf/sqlEhDocumento` | **2026-08-31.** O gêmeo em SQL. Antes a expressão estava escrita à mão em ~25 lugares |
| `efd_retencoes_fonte.cnpj` | **2026-08-31.** Coluna migrada inteira: `HandlerF600` (escreve) + `EfdRetencaoFonte::scopePorCnpj` (lê) |
| **Componente da identidade** | **2026-08-31.** `participantes.documento` · `clientes.documento` · `users.cnpj` · `xml_notas.{emit,dest}_documento` · `nfe/cte_consultas.{emit,dest}_cnpj` — 196 sites PHP + 27 SQL, num movimento só |
| `Sefaz\SnapshotNormalizer::documento()` | **2026-08-31.** O escritor do snapshot passou a ter regra própria; antes gravava o valor do provedor cru |
| `tests/Unit/Support/CnpjTest.php` | 12 casos, incluindo o registro real do BB |
| `tests/Unit/Support/DocumentoTest.php` | 7 casos, incluindo o CNPJ alfanumérico que o strip numérico fazia medir 11 |

Provado ponta a ponta em produção: `00000000E08G12` está em `estabelecimentos_contatos` com
telefone e e-mail, e `buscarMuitos(['00000000E08G12'])` o encontra.

## A regra que governa o resto do trabalho

> 🔴 **Migração PARCIAL é pior que nenhuma.** Todo escritor e todo leitor de uma MESMA coluna
> precisam normalizar igual, no mesmo commit.

Hoje os 303 strips estão todos errados **do mesmo jeito** (`\D`), então são consistentes entre si:
gravam numérico e consultam numérico, e nada quebra porque nenhum documento tem letra ainda.
Migrar metade cria o pior cenário — um CNPJ alfanumérico gravado com letra e consultado sem ela,
que é exatamente o bug que derrubou a leitura dos contatos da RFB (o `whereIn` não achava o que o
importador tinha acabado de gravar, sem erro nenhum).

Por isso a unidade de trabalho é **a coluna**, não o arquivo.

### O que NÃO é obstáculo

Duas coisas que parecem bloqueio e não são — conferidas no banco em 2026-08-30:

- **Schema:** toda coluna de documento é `varchar(14)` ou maior. O alfanumérico cabe **sem
  migration**. (`identidades_declaradas.documento` é `varchar(11)`, mas é CPF, não CNPJ.)
- **Backfill:** `select count(*) where documento ~ '[A-Za-z]'` devolve **0** em
  `participantes`, `clientes` e nas demais. Não há dado velho para converter — a migração é só
  para frente.

## Inventário real dos 303

⚠️ Uma classificação anterior contou o **nome do arquivo** junto com o código e inflou os números
(`PerfilCnpjViewData.php:188` é CEP, não CNPJ). Os números abaixo classificam **só o código da
linha**:

| Natureza | Sites | Ação |
|---|---|---|
| `documento` / `$doc` (misto CPF+CNPJ) | 151 | ⚠️ **Um a um.** O ramo CPF fica numérico; o CNPJ não |
| CNPJ explícito | 20 | ✅ Candidato direto a `normalizar()` |
| CPF | 36 | 🔴 **Fica `\D`.** CPF não tem letra |
| Sem palavra-chave | 72 | 🔴 Maioria **fica**: processo, RG, título eleitoral, IE, SQL de imóvel, telefone |
| CEP | 11 | 🔴 Fica |
| Chave de acesso (44 dígitos) | 11 | 🔴 Fica |
| Telefone | 4 | 🔴 Fica |

Sobra: **~130 sites que não podem mudar**. Uma varredura cega quebraria validação de CPF, CEP,
chave de acesso e telefone — trocaria um bug raro (1 registro em 4,75 M) por regressão em caminho
quente.

Inventário bruto reproduzível com:

```bash
grep -rn "preg_replace('/\\\\D/'" app/ --include=*.php
```

### 🔴 Falta o lado SQL — e é o mais perigoso dos dois

O inventário acima só conta PHP. Há **~30 strips escritos em SQL**, e eles não aparecem naquele
grep:

```bash
grep -rn "regexp_replace" app/ --include=*.php | grep '0-9'
```

A maioria segue o padrão `regexp_replace(coalesce(documento, ''), '[^0-9]', '', 'g')`, e vários
usam o resultado como **classificador de tipo**:

```sql
length(regexp_replace(coalesce(documento, ''), '[^0-9]', '', 'g')) = 14   -- "é CNPJ"
length(regexp_replace(coalesce(documento, ''), '[^0-9]', '', 'g')) = 11   -- "é CPF"
```

É o gêmeo em SQL do `Documento::ehCnpj()` — e erra do mesmo jeito que o PHP errava: um CNPJ
alfanumérico mede 10 ou 11 ali e **some do filtro**, ou pior, entra na contagem de CPF. Os sites
estão em `Participante`, `RiskScoreController`, `ConsultaController`, `InvestigacaoController`,
`ConsultaReportService`, `AlertaCentralService`, `ParticipanteFiscalResumoService`,
`InscricaoMunicipalResolver` e `DossieDoNo`.

⚠️ `Participante.php` tem strip **dos dois lados na mesma comparação** (PHP no bind, SQL na
coluna). Migrar um sem o outro quebra a comparação — vale a mesma regra do escritor/leitor.

## Ordem — revisada em 2026-08-31

🔴 **A unidade não é a coluna: é o COMPONENTE CONECTADO de colunas que se comparam entre si.**

A regra "escritor e leitor da mesma coluna, no mesmo commit" é necessária e **não é suficiente**.
Colunas diferentes são comparadas uma com a outra, e nessas comparações o strip aparece nos dois
lados. Exemplo achado ao tentar migrar `nfe_consultas.emit_cnpj` sozinha:

```php
// RegularidadeContraparteService:129,134 — junta snapshot SEFAZ com o cadastro
->map(fn ($c) => Cnpj::digitos((string) $c))                          // nfe_consultas.emit_cnpj
->keyBy(fn (Participante $p) => Cnpj::digitos((string) $p->documento)) // participantes.documento
```

Migrar só o lado do snapshot faz a chave virar `00000000E08G12` de um lado e `0000000012` do
outro: o `keyBy` deixa de casar e a contraparte some do relatório, **sem erro nenhum** (armadilha
3). Então `nfe/cte_consultas.*_cnpj`, `participantes.documento`, `clientes.documento` e
`xml_notas.{emit,dest}_documento` formam **um só componente** e migram juntos.

**~~Fase 1~~ · CNPJ explícito isolado — ✅ FEITA.**

| Coluna | Escreve | Lê | Estado |
|---|---|---|---|
| `efd_retencoes_fonte.cnpj` | `Efd/Handlers/HandlerF600.php` | `Models/EfdRetencaoFonte::scopePorCnpj` | ✅ isolada, não entra em join de documento |

**~~Fase 2~~ · o componente da identidade — ✅ FEITA (2026-08-31).** `participantes.documento`,
`clientes.documento`, `users.cnpj`, `xml_notas.{emit,dest}_documento` e
`nfe/cte_consultas.{emit,dest}_cnpj` migraram juntas: **196 sites PHP** para
`Documento::normalizar()` e **27 sites SQL** para o gêmeo `Documento::sqlChave()` e seus
predicados. Escritores incluídos no mesmo movimento — o `set:` de `Cliente::documento`, o de
`User::cnpj`, `Handler0150`, `ParticipanteResolver` e o `SnapshotNormalizer` das consultas SEFAZ.

⚠️ Duas correções ao que este doc afirmava antes:

- **`SnapshotPersister` NÃO normaliza.** `NfeSnapshotNormalizer:68` é `$emit['cnpj'] ?? null` — o
  valor do provedor entra cru. Hoje funciona porque a InfoSimples devolve `normalizado_cnpj` só
  com dígito, mas o escritor não tem regra própria.
- **`DivergenciaService:732,760` não lê `nfe_consultas`.** Lê `participantes.documento` e
  `xml_notas.{emit,dest}_documento` sob o alias `contraparte_cnpj` — são colunas **mistas**, não
  colunas de CNPJ.

**~~Fase 3~~ · as portas de entrada — ✅ FEITA junto.** Onde o cliente digita
(`ExecutarConsultaController`, `OrcamentoController`, `ClienteController`, alvo avulso no
`ConsultaController`, `ResolverAlvoPorSemente`) entrou no mesmo movimento, porque separar
significava aceitar um documento que a camada de baixo ainda mutilaria.

### O que sobrou de `preg_replace('/\D/')` — e por que fica

~110 sites, todos de coisa que **não é documento**: CEP, telefone, chave de acesso de 44,
número de processo, NIRE, matrícula e código de cartório, SQL de imóvel, RG, título eleitoral,
inscrição estadual, NCM, CNAE e código de município. Mais o ramo CPF puro, que não tem letra por
construção, e os três helpers que são a regra em si (`Cnpj::digitos`, `Cpf::digitos`,
`SnapshotNormalizer::digits`).

Duas exceções deliberadas, que NÃO devem ser "corrigidas" numa varredura futura:

- **`CnpjMascaradoResolver`** usa `Cnpj::normalizar()`, não `Documento::normalizar()`. O
  desempate por DV do `Documento` devolveria o numérico embutido exatamente quando o DV não
  fecha — que é a *definição* de documento mascarado, e faria o resolver parar de reconhecer a
  máscara.
- **`SnapshotNormalizer::digits()`** continua numérico: ele também serve chave de acesso. O
  documento saiu para o método irmão `documento()`.

## Decisão tomada (2026-08-31) — `Documento::normalizar()`

Nos 151 sites `documento`, a coluna guarda **CPF ou CNPJ**. Das duas saídas consideradas —
normalizar por tipo, ou alfanumérico para tudo (que passaria a aceitar `'1234567890A'` como CPF) —
valeu a primeira. A circularidade ("preciso do tipo para normalizar, e descubro o tipo medindo o
normalizado") foi resolvida usando o **dígito verificador** como desempate:

- **Sem letra nenhuma no valor:** devolve os dígitos. Comportamento histórico intacto, e **DV
  nenhum é exigido** — há CNPJ de DV inválido gravado (dado de teste, importação velha) e ele
  continua classificando como CNPJ, como sempre classificou.
- **Com letra, 14 posições e mod-11 fechando:** é CNPJ alfanumérico de verdade.
- **Com letra e o DV não fechando:** a letra era RÓTULO (`"CPF 12345678901"` também mede 14 no
  alfanumérico) — vale o numérico embutido.

O DV é o único sinal confiável: um CNPJ alfanumérico pode ter **exatamente 11 dígitos** depois do
strip (raiz numérica + ordem com 3 letras + DV — `11222333ABC480` é um deles, e é válido), e nesse
caso medir `digitos()` o classificaria como **CPF**. Não era hipótese de laboratório: era o que
`Documento::ehCpf()` fazia até 2026-08-31.

## Armadilhas (todas custaram tempo nesta sessão)

**1. `Cnpj::digitos()` não pode virar alfanumérico.** Preservando letras, o rótulo em
`"CPF 123.456.789-01"` entraria na conta, o documento mediria 14 e **um CPF viraria CNPJ**. Os dois
helpers convivem de propósito. Desde 2026-08-31 quem classifica não é mais `strlen(digitos())` e
sim `Documento::normalizar()`, que resolve o rótulo pelo DV — mas `digitos()` segue numérico
porque ainda é a base do ramo CPF.

**2. O erro acusa a ORIGEM.** Quando o CNPJ alfanumérico é mangled, ele sai com 12 caracteres e a
mensagem vira `"sem CNPJ completo válido"` ou `"layout mudou?"`. Parece defeito do fornecedor.
Matou **3 cargas da RFB** antes de alguém olhar o dado em vez da mensagem.

**3. A falha da leitura é MUDA.** A escrita quebrada aborta e alguém vê. A leitura quebrada
devolve **lista vazia** — uma resposta perfeitamente plausível. Foi assim que
`ContatoEstabelecimento` ficou meio consertado sem nenhum sintoma.

**4. `CnpjMascaradoResolver` usa DV inválido como sinal de máscara** (`:42`, `:85`). Ele detecta
CNPJ mascarado pelo prefixo `00000` + DV que não fecha. Com o DV alfanumérico agora aceitando
letras, revisar se algum documento legítimo passa a ser lido como máscara — ou o contrário.

**5. `app/` é bind-mount da PRODUÇÃO**, com `validate_timestamps=1`. Editar um helper quente
publica o código no ar **ao salvar**. Não dá para "reverter só para testar".

## Como verificar que funcionou

```bash
# 1. suite
docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Unit/Support/CnpjTest.php tests/Unit/Support/DocumentoTest.php'

# 2. o registro real, ponta a ponta (grava E acha)
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tinker --execute='
  $doc = "00000000E08G12";
  var_dump(App\Support\Cnpj::valido($doc));
  var_dump(array_keys(app(App\Services\Rfb\ContatoEstabelecimento::class)->buscarMuitos([$doc])));'

# 3. nenhuma coluna ficou com documento curto (sintoma do \D comendo letra)
#    rodar por coluna migrada, trocando participantes.documento:
#    select count(*) from participantes where length(trim(documento)) not in (11,14);
```

## Referências

- [`dump-rfb.md`](../provedores/receita-federal/dump-rfb.md) — a carga que expôs o problema
- [`../produtos/busca-de-bens/estado-atual.md`](../produtos/busca-de-bens/estado-atual.md) — log
  dos 3 bugs (escape do CSV, CNPJ alfanumérico, o leitor)
- [`../backlog.md`](../backlog.md) — 1 linha desta task
