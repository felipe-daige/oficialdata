---
status: concluido
atualizado: 2026-08-06
owner: OficialData
tags: [plataforma, identidade, plano-f2-papel]
---

# F2 — `papel` no participante · Plano de implementação

> **Para workers agênticos:** SUB-SKILL OBRIGATÓRIA: use `superpowers:subagent-driven-development`
> (recomendado) ou `superpowers:executing-plans` para executar tarefa a tarefa. Os passos usam
> checkbox (`- [ ]`) para rastreio.


> ✅ **Plano EXECUTADO — as caixas abaixo nunca foram marcadas (nota de 2026-08-15).** A fase está
> declarada entregue no [`README.md`](README.md) da feature, com os commits, e o banco confirma:
> `participantes` tem as colunas `cliente_id` e `papel`. Leia os passos como **registro do que foi
> feito**, não como trabalho pendente — checkbox vazio aqui não significa tarefa aberta.

**Goal:** Todo participante passa a carregar um `papel` declarado — `contraparte_comercial`,
`parte_processual` ou `investigado` — gravado na criação por cada porta de entrada, filtrável na
listagem e auditável por comando que reporta divergência sem corrigir.

**Architecture:** Uma classe `App\Support\PapelParticipante` vira fonte única dos três valores, dos
rótulos, das cores do badge e da **regra de precedência** — a mesma função `derivar()` alimenta o
backfill e a auditoria, então os dois nunca podem discordar. A coluna nasce `nullable`, os
escritores passam a declarar, o backfill preenche o legado por `whereNull`, e só no fim a coluna
ganha `NOT NULL DEFAULT 'investigado'` + `CHECK`. É exatamente a ordem que a F1 usou para
`cliente_id`, pelo mesmo motivo: travar antes de fechar os escritores derruba importação em
produção.

**Tech Stack:** PHP 8.3 / Laravel 12 / PostgreSQL / Pest / Pint (PSR-12) / Blade.

**Spec:** [`README.md`](README.md) §F2.

---

## Decisões tomadas no planejamento

Três coisas que a spec não fechava. Registradas aqui porque mudam o desenho.

### 1. Precedência do backfill — CONFIRMADA pelo Felipe (2026-08-06)

```
parte_processual  >  contraparte_comercial  >  investigado
```

Medido na produção antes de perguntar (809 participantes):

| Caso | Qtd | Papel |
|---|---|---|
| Só nota (EFD ou XML) | 800 | `contraparte_comercial` |
| Só processo | 1 (Itaú Unibanco) | `parte_processual` |
| **Nota E processo** | **1 (USINA CONQUISTA DO PONTAL: 1.078 notas + 25 processos)** | **`parte_processual`** |
| Nada | 7 | `investigado` |

Razões, na ordem em que pesaram:

- **O filtro pequeno é o que se lê.** `contraparte_comercial` devolve 801 linhas — ninguém abre esse
  filtro para *achar* alguém. `parte_processual` devolve 2 — essa lista se lê inteira. Tirar a USINA
  do balde grande custa 1/801, invisível; tirar do pequeno custa metade da lista. A assimetria só
  cresce: o balde fiscal engorda sozinho a cada importação, o processual só quando uma pessoa age.
- **Ato humano vence efeito colateral de import.** A USINA nasceu em 2026-06-11 pelo SPED
  (`origem_tipo` NULL); os 25 processos foram vinculados em 2026-08-01, à mão, dois meses depois. A
  spec decidiu que papel é *declarado* — entre "um arquivo mencionou este CNPJ" e "alguém escolheu
  vincular 25 processos a ele", a segunda é a declaração.
- **É a direção do produto.** F2 existe pela advocacia, onde o balde processual *é* o produto.

**Não se auto-corrige, por desenho:** se chegar SPED novo com a USINA, nada reclassifica. É para
isso que existe o `participantes:auditar-papel` (Task 5).

### 2. O papel é inferido pela PORTA, não por uma pergunta nova

A spec diz *"as 4 portas passam a gravar `papel` na criação (a pergunta já existe — só falta
persistir a resposta)"*. A pergunta que já existe é a do **vínculo** (`VinculoParticipante`, "Como
guardar este documento"), que responde *de quem é*, não *o que é*. Papel é outra pergunta.

**Decisão: a porta é a resposta.** Não entra um segundo grupo de rádios nos modais.

| Porta | Papel gravado | Por quê |
|---|---|---|
| `XmlNotaImporter` | `contraparte_comercial` | o participante saiu de uma nota fiscal — é o que ele é, por construção |
| `XmlImportacaoController::salvarCnpjsNovos` | `contraparte_comercial` | idem, CNPJ classificado de um XML |
| `ParticipanteAutoCadastroService` (clearance) | `contraparte_comercial` | contraparte de um documento fiscal |
| `MonitoramentoController` (CNPJs avulsos) | `investigado` | vigilância pura, sem nota e sem processo |
| `ConsultaController::adicionarCnpj` | `investigado` | idem — foi digitado para consultar |
| `ConsultaController::resolverAlvo` via `/app/consultas` | `investigado` | modal de consulta |
| `ConsultaController::resolverAlvo` via `/app/processos` | `parte_processual` | o alvo vai virar parte de um processo em seguida |
| `ParticipanteController::store` (form manual) | escolha do usuário | é a única porta sem contexto próprio |

**Por que não repetir o rito de F1 ("um clique a mais é o preço da escolha consciente"):** ali o
custo de errar era *dado pago arquivado no lugar errado*. Aqui é zero — regra dura nº 4 da spec,
**papel não é gate**: não bloqueia rota, não muda preço, não esconde nada. Cobrar um clique a mais
em toda consulta para um campo que não muda comportamento é friction sem contrapartida. O campo é
editável na ficha (Task 4) e a auditoria expõe o drift (Task 5).

**Alternativa rejeitada — promover o papel automaticamente quando um `processo` é vinculado.**
Seria derivado de um fato real em vez de uma declaração da UI, e é tentador. Fica de fora porque
contraria a decisão nº 4 do Felipe (*"papel é DECLARADO, com comando de auditoria que reporta
divergência sem corrigir sozinho"*) — auto-promoção é correção silenciosa, exatamente o que ele
recusou. Se depois a auditoria mostrar que o drift é grande, reabrir com dado na mão.

**Sobre confiar no frontend:** `/app/processos` manda `papel=parte_processual` no corpo do POST. O
backend valida contra o enum (`PapelParticipante::regraValidacao()`) e nada mais depende do valor —
um cliente malicioso conseguiria, no máximo, rotular o *próprio* participante errado, que ele já
pode fazer pelo formulário. Não há regra de negócio pendurada no campo, então não há o que proteger
além do enum.

### 3. `papel` já é uma palavra ocupada nesta tela — colisão a desfazer

`ParticipanteFiscalResumoService::resumoMovimentacao()` já devolve uma chave `papel` com valores
`fornecedor` / `cliente` / `ambos`, e `ParticipanteController:565-566` a expõe no model como
`papel_badge_label` / `papel_badge_hex`. É **relação fiscal derivada das notas** — outra coisa. A
própria tela já sabe disso: o `title` do badge diz *"Relação fiscal segundo suas notas EFD"* e o
filtro na URL chama-se `relacao`.

Se a coluna nova entrar sem mexer nisso, a mesma linha da mesma tabela terá `$part->papel` (coluna)
e `$part->papel_badge_label` (relação fiscal) lado a lado, significando coisas diferentes.

**Decisão: renomear só os dois atributos do model + os 3 usos no blade** (5 linhas, Task 4). A chave
interna `$mov['papel']` dentro do `ParticipanteFiscalResumoService` **fica como está** — vive num
serviço que só fala de movimentação fiscal, nunca é misturada ao model, e renomear ali arrastaria
`ConsultaController`, `ParticipanteListagemBuilder` e mais dois consumidores para dentro de uma task
que não é sobre isso. Desambiguar onde a ambiguidade existe; não fazer a limpeza inteira aqui.

---

## Global Constraints

- **NUNCA criar migration nova** — editar a existente
  `database/migrations/2026_01_14_000001_create_participantes_table.php`. Delta em produção via
  ALTER manual (Task 1 e Task 6).
- **`/var/www/html` no host é PRODUÇÃO.** Editar arquivo em `app/`, `resources/`, `config/`,
  `database/`, `public/js|css` é deploy ao vivo (bind-mount + OPcache `validate_timestamps=1`).
- **🔴 NUNCA `docker cp` PARA caminho montado.** `docker cp <DIR> <container>:<mount>` **APAGA o
  diretório no host** — foi assim que 583 arquivos de `tests/` sumiram em 2026-08-01.
- **`tests/` É bind-mount no `app-test`.** Editar no host **basta** — nunca copiar.
- **Testes rodam em `oficialdata-app-test-1`**, sempre como `www-data`.
- **Pint precisa de TMPDIR gravável:** `-e TMPDIR=/var/www/html/storage/framework/cache`.
- **Artisan em `oficialdata-app-1` sempre com `-u www-data`** (root polui `storage/framework/views`
  → 500). Adicionar `-e HOME=/tmp` para `tinker`.
- **Helper de teste no Pest é função GLOBAL.** `tests/Feature/Identidade/PortasDeEntradaTest.php` já
  declara `usuarioComEmpresaPropria()`. Redeclarar em outro arquivo é fatal
  (`Cannot redeclare`) — o novo arquivo de teste usa **nome próprio**
  (`usuarioComEmpresaPropriaParaPapel()`).
- **Outras sessões trabalham na mesma árvore.** `git add` **sempre nomeando os arquivos**; nunca
  `-A`, `.` ou `-a`. Conferir `git status` antes de cada commit.
- **Banco `oficialdata_test` é compartilhado entre sessões.** Deadlock (`40P01`) e
  "relation não existe" são contenção — re-rodar o arquivo isolado antes de investigar.
- **Falhas pré-existentes, nenhuma é desta feature:** `CertidoesRegistroTest`,
  `XmlImportarControllerTest` (5), `ProcessarXmlImportacaoJobTest` (9), e a colisão
  `Cannot redeclare xmlNotaComItem()` que quebra `--filter=Xml`.
- **Domínio em português, framework em inglês.** PSR-12 via Pint.
- **Nunca confiar no frontend** — toda regra vale no backend.
- **Design System DANFE:** nunca classe Tailwind de cor para background de badge; sempre
  `style="background-color: #hex"` inline.
- **Classe Tailwind inédita exige `npm run build`.** Este plano não introduz nenhuma — se
  introduzir, buildar.
- **Este plano não cria rota** → não precisa de `route:cache`.
- **NÃO commitar `docs/`** — regra do projeto. Este arquivo não entra em commit nenhum.

### Comandos de referência

```bash
# Testes
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/PapelNasPortasTest.php'

# Lint
docker exec -u www-data -e TMPDIR=/var/www/html/storage/framework/cache oficialdata-app-test-1 \
  sh -c './vendor/bin/pint <arquivos>'

# Consulta ao banco de PRODUÇÃO (leitura)
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tinker --execute="..."

# ALTER manual em produção
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tinker --execute="DB::statement('...');"
```

### Armadilhas confirmadas na execução (2026-08-06)

Duas correções que a Task 3 precisou fazer sobre o texto original deste plano. Já aplicadas ao
texto abaixo — registradas aqui porque quem executar a Task 5 vai reencontrá-las:

- **`?::bigint IS NULL` é obrigatório.** O PostgreSQL recusa `(? IS NULL OR p.user_id = ?)` com
  *"could not determine data type of parameter"* — um placeholder solto em `IS NULL` não tem tipo
  inferível. O cast não muda a semântica; sem ele o comando simplesmente não roda.
- **`processos.numero_cnj` é `varchar(20)`.** O CNJ formatado com máscara (`0000009-00.2024.8.26.0100`,
  25 chars) estoura a coluna. A convenção do repositório é **só dígitos** — usar o mesmo formato dos
  fixtures existentes.

---

## Estrutura de arquivos

| Arquivo | Responsabilidade |
|---|---|
| `app/Support/PapelParticipante.php` | **Criar.** Fonte única: 3 valores, rótulos, hex do badge, `regraValidacao()` e `derivar()` (a precedência). Espelha `VinculoParticipante`. |
| `database/migrations/2026_01_14_000001_create_participantes_table.php` | Modificar: coluna `papel` + índice `(user_id, papel)` (Task 1, nullable) e `NOT NULL DEFAULT` + `CHECK` (Task 6). |
| `app/Models/Participante.php` | Modificar `$fillable` (~linha 52, junto de `origem_tipo`): adicionar `papel`. |
| `app/Services/Xml/XmlNotaImporter.php` | Modificar `~255` (dentro de `if (! $participante->exists)`): grava `contraparte_comercial`. |
| `app/Http/Controllers/Dashboard/XmlImportacaoController.php` | Modificar `~1395`: `updateOrCreate` **não** pode gravar papel no ramo de update — só em `wasRecentlyCreated`. |
| `app/Services/Clearance/ParticipanteAutoCadastroService.php` | Modificar `~103`: `firstOrCreate` grava `contraparte_comercial` nos valores de criação. |
| `app/Http/Controllers/Dashboard/MonitoramentoController.php` | Modificar `~463`: grava `investigado`. |
| `app/Http/Controllers/Dashboard/ConsultaController.php` | Modificar `~1241` (validação de `papel`), `~1375` (`resolverAlvo` grava o papel recebido) e `~2672` (`adicionarCnpj` grava `investigado`). Modificar `184` + `~308` para o filtro `papel` no picker de alvo. |
| `app/Http/Controllers/Dashboard/ParticipanteController.php` | Modificar `store` (~123), `update` (~302), `index` (~437 filtro + ~556 badge). |
| `public/js/processos.js` | Modificar `~1407-1411`: manda `papel: 'parte_processual'`. |
| `resources/views/autenticado/monitoramento/novo-participante.blade.php` | Modificar `~258` (depois do select de cliente dono): select de papel, obrigatório, sem default. |
| `resources/views/autenticado/monitoramento/participantes-importados.blade.php` | Modificar `~332-334` (renomear atributos do badge de relação) + adicionar badge de papel e o filtro. |
| `app/Console/Commands/BackfillPapelParticipantes.php` | **Criar.** Backfill por `whereNull('papel')`, idempotente, `--dry-run`. |
| `app/Console/Commands/AuditarPapelParticipantes.php` | **Criar.** Reporta divergência e fato múltiplo. Nunca escreve. |
| `tests/Unit/Support/PapelParticipanteTest.php` | **Criar.** Valores, rótulos, `derivar()`, validação. |
| `tests/Feature/Identidade/PapelNasPortasTest.php` | **Criar.** Papel gravado em cada porta, backfill, auditoria, filtro, `CHECK`. |

**A ordem das tasks é obrigatória.** A Task 6 (`NOT NULL`) derruba importação XML, clearance,
monitoramento avulso e consulta em produção se rodar antes das Tasks 2 e 3.

---

### Task 1: `PapelParticipante` + coluna nullable

**Files:**
- Create: `app/Support/PapelParticipante.php`
- Modify: `database/migrations/2026_01_14_000001_create_participantes_table.php`
- Modify: `app/Models/Participante.php` (`$fillable`)
- Test: `tests/Unit/Support/PapelParticipanteTest.php`

**Interfaces:**
- Produces, consumido por todas as tasks seguintes:
  - `PapelParticipante::CONTRAPARTE_COMERCIAL: string` = `'contraparte_comercial'`
  - `PapelParticipante::PARTE_PROCESSUAL: string` = `'parte_processual'`
  - `PapelParticipante::INVESTIGADO: string` = `'investigado'`
  - `PapelParticipante::PADRAO: string` = `'investigado'`
  - `PapelParticipante::valores(): array<int,string>`
  - `PapelParticipante::tituloCampo(): string`
  - `PapelParticipante::opcoes(): array<int,array{valor:string,titulo:string,ajuda:string,hex:string}>`
  - `PapelParticipante::rotulo(?string $papel): string`
  - `PapelParticipante::hex(?string $papel): string`
  - `PapelParticipante::regraValidacao(): string`
  - `PapelParticipante::derivar(bool $temProcesso, bool $temNota): string`

- [ ] **Step 1: Escrever o teste que falha**

Criar `tests/Unit/Support/PapelParticipanteTest.php`:

```php
<?php

use App\Support\PapelParticipante;

it('expõe exatamente os três papéis da spec', function () {
    expect(PapelParticipante::valores())->toBe([
        'contraparte_comercial',
        'parte_processual',
        'investigado',
    ]);
});

it('a precedência do backfill é parte_processual > contraparte_comercial > investigado', function () {
    // Confirmada pelo Felipe em 2026-08-06 sobre o caso real da USINA CONQUISTA DO PONTAL
    // (1.078 notas + 25 processos): litígio é o fato mais específico e o balde que se lê.
    expect(PapelParticipante::derivar(temProcesso: true, temNota: true))->toBe('parte_processual');
    expect(PapelParticipante::derivar(temProcesso: true, temNota: false))->toBe('parte_processual');
    expect(PapelParticipante::derivar(temProcesso: false, temNota: true))->toBe('contraparte_comercial');
    expect(PapelParticipante::derivar(temProcesso: false, temNota: false))->toBe('investigado');
});

it('o padrão é investigado, para que a omissão de um escritor apareça na auditoria', function () {
    // Default statisticamente provável (contraparte_comercial) esconderia o escritor esquecido,
    // porque quase todo participante TEM nota. `investigado` faz a omissão gritar.
    expect(PapelParticipante::PADRAO)->toBe('investigado');
});

it('toda opção tem rótulo, ajuda e cor de badge', function () {
    $opcoes = PapelParticipante::opcoes();

    expect($opcoes)->toHaveCount(3);

    foreach ($opcoes as $opcao) {
        expect($opcao['valor'])->toBeIn(PapelParticipante::valores());
        expect($opcao['titulo'])->not->toBe('');
        expect($opcao['ajuda'])->not->toBe('');
        // Design System DANFE: badge SEMPRE com hex inline, nunca classe Tailwind de cor.
        expect($opcao['hex'])->toMatch('/^#[0-9a-f]{6}$/i');
    }
});

it('rotulo e hex resolvem valor desconhecido sem quebrar a tela', function () {
    expect(PapelParticipante::rotulo('parte_processual'))->toBe('Parte processual');
    expect(PapelParticipante::rotulo(null))->toBe('—');
    expect(PapelParticipante::rotulo('lixo'))->toBe('—');
    expect(PapelParticipante::hex('lixo'))->toMatch('/^#[0-9a-f]{6}$/i');
});

it('a regra de validação aceita só os três valores', function () {
    expect(PapelParticipante::regraValidacao())
        ->toBe('in:contraparte_comercial,parte_processual,investigado');
});
```

- [ ] **Step 2: Rodar e confirmar a falha**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Unit/Support/PapelParticipanteTest.php'
```

Esperado: FAIL — `Class "App\Support\PapelParticipante" not found`.

- [ ] **Step 3: Criar `app/Support/PapelParticipante.php`**

```php
<?php

namespace App\Support;

/**
 * Fonte única do papel de um participante na carteira.
 *
 * O papel é DECLARADO na criação, nunca derivado na leitura: derivar custaria `EXISTS` em três
 * tabelas por linha em toda listagem, e o volume que a advocacia projeta (escritório com dezenas
 * de milhares de partes) transformaria isso em custo permanente para resolver um drift raro.
 * Declarado é O(1) na leitura; o drift vira visível pelo comando `participantes:auditar-papel`,
 * que é o único problema real do declarado.
 *
 * **Papel não é gate** (regra dura nº 4 de docs/identidade/README.md): não bloqueia rota, não muda
 * preço, não esconde nada. Papel errado é incômodo de organização, nunca porta fechada.
 */
final class PapelParticipante
{
    /** Fornecedor ou cliente — aparece nas notas fiscais do usuário. */
    public const CONTRAPARTE_COMERCIAL = 'contraparte_comercial';

    /** Figura em processo judicial acompanhado pelo usuário. */
    public const PARTE_PROCESSUAL = 'parte_processual';

    /** Consultado por diligência: sem nota e sem processo. */
    public const INVESTIGADO = 'investigado';

    /**
     * Papel de quem nasce sem declaração.
     *
     * NÃO é o valor mais provável — `contraparte_comercial` seria, porque quase todo participante
     * tem nota. É justamente por isso que ele não serve: um escritor novo que esquecesse de
     * declarar herdaria o rótulo certo por acidente e a omissão nunca apareceria. `investigado`
     * num participante com 1.078 notas salta na auditoria.
     */
    public const PADRAO = self::INVESTIGADO;

    /**
     * @return array<int, string>
     */
    public static function valores(): array
    {
        return [self::CONTRAPARTE_COMERCIAL, self::PARTE_PROCESSUAL, self::INVESTIGADO];
    }

    public static function tituloCampo(): string
    {
        return 'Que tipo de parte é esta';
    }

    /**
     * @return array<int, array{valor: string, titulo: string, ajuda: string, hex: string}>
     */
    public static function opcoes(): array
    {
        return [
            [
                'valor' => self::CONTRAPARTE_COMERCIAL,
                'titulo' => 'Contraparte comercial',
                'ajuda' => 'Fornecedor ou cliente — aparece nas suas notas fiscais.',
                'hex' => '#0f766e',
            ],
            [
                'valor' => self::PARTE_PROCESSUAL,
                'titulo' => 'Parte processual',
                'ajuda' => 'Figura em processo judicial que você acompanha.',
                'hex' => '#b45309',
            ],
            [
                'valor' => self::INVESTIGADO,
                'titulo' => 'Investigado',
                'ajuda' => 'Consultado por diligência, sem relação comercial nem processual.',
                'hex' => '#6b7280',
            ],
        ];
    }

    public static function rotulo(?string $papel): string
    {
        foreach (self::opcoes() as $opcao) {
            if ($opcao['valor'] === $papel) {
                return $opcao['titulo'];
            }
        }

        return '—';
    }

    public static function hex(?string $papel): string
    {
        foreach (self::opcoes() as $opcao) {
            if ($opcao['valor'] === $papel) {
                return $opcao['hex'];
            }
        }

        return '#9ca3af';
    }

    public static function regraValidacao(): string
    {
        return 'in:'.implode(',', self::valores());
    }

    /**
     * Papel derivado do movimento observado. Fonte única da PRECEDÊNCIA — o backfill e a auditoria
     * chamam esta mesma função, então não podem discordar.
     *
     * Ordem: parte_processual > contraparte_comercial > investigado (Felipe, 2026-08-06).
     * Litígio vence porque o balde processual é pequeno e se lê inteiro, enquanto o comercial tem
     * centenas de linhas que ninguém varre; e porque a nota chega por importação enquanto o
     * vínculo com o processo é ato deliberado de alguém.
     */
    public static function derivar(bool $temProcesso, bool $temNota): string
    {
        return match (true) {
            $temProcesso => self::PARTE_PROCESSUAL,
            $temNota => self::CONTRAPARTE_COMERCIAL,
            default => self::INVESTIGADO,
        };
    }
}
```

- [ ] **Step 4: Rodar o teste e confirmar que passa**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Unit/Support/PapelParticipanteTest.php'
```

Esperado: PASS (6 testes).

- [ ] **Step 5: Adicionar a coluna à migration existente**

Em `database/migrations/2026_01_14_000001_create_participantes_table.php`, dentro do
`Schema::create('participantes', ...)`, **logo depois** da linha
`$table->json('origem_ref')->nullable();`:

```php
            // Papel na carteira: DECLARADO na criação por cada porta de entrada, nunca derivado na
            // leitura (docs/identidade/README.md §F2). Nasce NULLABLE de propósito — a trava
            // NOT NULL + CHECK entra só depois do backfill, pelo mesmo motivo de F1: subir a trava
            // antes de os escritores declararem derruba importação XML, clearance, monitoramento
            // avulso e consulta em produção.
            $table->string('papel', 30)->nullable();
```

E **logo depois** de `$table->unique(['user_id', 'cnpj']);`:

```php
            // Serve o filtro da listagem, que é sempre escopado por usuário.
            $table->index(['user_id', 'papel']);
```

- [ ] **Step 6: Adicionar `papel` ao `$fillable`**

Em `app/Models/Participante.php`, no array `$fillable`, imediatamente depois de `'origem_ref',`:

```php
        'papel',
```

- [ ] **Step 7: Aplicar o delta em PRODUÇÃO (a migration já rodou lá)**

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tinker --execute="
DB::statement('ALTER TABLE participantes ADD COLUMN IF NOT EXISTS papel varchar(30)');
DB::statement('CREATE INDEX IF NOT EXISTS participantes_user_id_papel_index ON participantes (user_id, papel)');
echo 'ok';
"
```

Conferir:

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tinker --execute="
print_r(DB::select(\"SELECT column_name, data_type, is_nullable FROM information_schema.columns WHERE table_name='participantes' AND column_name='papel'\"));
"
```

Esperado: 1 linha, `character varying`, `is_nullable = YES`.

- [ ] **Step 8: Lint e commit**

```bash
docker exec -u www-data -e TMPDIR=/var/www/html/storage/framework/cache oficialdata-app-test-1 \
  sh -c './vendor/bin/pint app/Support/PapelParticipante.php app/Models/Participante.php database/migrations/2026_01_14_000001_create_participantes_table.php'

git add app/Support/PapelParticipante.php app/Models/Participante.php \
        database/migrations/2026_01_14_000001_create_participantes_table.php \
        tests/Unit/Support/PapelParticipanteTest.php
git commit -m "feat(identidade): participante ganha papel declarado, e a precedência mora num lugar só"
```

---

### Task 2: as portas declaram o papel

**Files:**
- Modify: `app/Services/Xml/XmlNotaImporter.php` (~255)
- Modify: `app/Http/Controllers/Dashboard/XmlImportacaoController.php` (~1395)
- Modify: `app/Services/Clearance/ParticipanteAutoCadastroService.php` (~103)
- Modify: `app/Http/Controllers/Dashboard/MonitoramentoController.php` (~463)
- Modify: `app/Http/Controllers/Dashboard/ConsultaController.php` (~1241, ~1375, ~2672)
- Modify: `app/Http/Controllers/Dashboard/ParticipanteController.php` (`store` ~123, `update` ~302)
- Modify: `resources/views/autenticado/monitoramento/novo-participante.blade.php` (~258)
- Modify: `public/js/processos.js` (~1407)
- Test: `tests/Feature/Identidade/PapelNasPortasTest.php`

**Interfaces:**
- Consumes: todas as constantes e `regraValidacao()` de `App\Support\PapelParticipante` (Task 1).
- Produces: `POST /app/consulta/nova/alvo/resolver` passa a aceitar o campo opcional
  `papel` (string, validado pelo enum; ausente ⇒ `PapelParticipante::PADRAO`).
  `POST /app/participante/novo` e `PUT /app/participante/{id}` passam a **exigir** `papel`.

- [ ] **Step 1: Escrever os testes que falham**

Criar `tests/Feature/Identidade/PapelNasPortasTest.php`:

```php
<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Support\PapelParticipante;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// NOME PRÓPRIO de propósito: helper do Pest é função GLOBAL, e
// tests/Feature/Identidade/PortasDeEntradaTest.php já declara `usuarioComEmpresaPropria()`.
// Redeclarar seria fatal (Cannot redeclare).
function usuarioComEmpresaPropriaParaPapel(): array
{
    $user = User::factory()->create();

    $empresa = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '44373108000600',
        'razao_social' => 'Minha empresa',
        'is_empresa_propria' => true,
    ]);

    return [$user, $empresa];
}

it('CNPJ avulso do monitoramento nasce investigado — não tem nota nem processo', function () {
    [$user] = usuarioComEmpresaPropriaParaPapel();

    $this->actingAs($user)
        ->postJson(route('app.monitoramento.adicionar-cnpj'), ['cnpjs' => "97551165000193\n"])
        ->assertOk();

    expect(Participante::where('documento', '97551165000193')->firstOrFail()->papel)
        ->toBe(PapelParticipante::INVESTIGADO);
});

it('alvo criado pelo modal de consulta nasce investigado', function () {
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    $this->actingAs($user)
        ->postJson(route('app.consulta.nova.alvo.resolver'), [
            'documento' => '97551165000193',
            'associacao' => 'propria',
        ])
        ->assertOk();

    expect(Participante::where('documento', '97551165000193')->firstOrFail())
        ->papel->toBe(PapelParticipante::INVESTIGADO)
        ->cliente_id->toBe($empresa->id);
});

it('alvo criado pelo modal de processos nasce parte_processual', function () {
    [$user] = usuarioComEmpresaPropriaParaPapel();

    $this->actingAs($user)
        ->postJson(route('app.consulta.nova.alvo.resolver'), [
            'documento' => '97551165000193',
            'associacao' => 'propria',
            'papel' => PapelParticipante::PARTE_PROCESSUAL,
        ])
        ->assertOk();

    expect(Participante::where('documento', '97551165000193')->firstOrFail()->papel)
        ->toBe(PapelParticipante::PARTE_PROCESSUAL);
});

it('papel fora do enum é recusado com 422 — o front declara, o backend valida', function () {
    [$user] = usuarioComEmpresaPropriaParaPapel();

    $this->actingAs($user)
        ->postJson(route('app.consulta.nova.alvo.resolver'), [
            'documento' => '97551165000193',
            'associacao' => 'propria',
            'papel' => 'dono_do_mundo',
        ])
        ->assertStatus(422);

    expect(Participante::where('documento', '97551165000193')->exists())->toBeFalse();
});

it('o formulário recusa participante sem papel declarado', function () {
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    $this->actingAs($user)
        ->postJson(route('app.participante.novo.store'), [
            'tipo_documento' => 'PJ',
            'cnpj' => '97551165000193',
            'razao_social' => 'Alvo Ltda',
            'cliente_id' => $empresa->id,
        ])
        ->assertStatus(422)
        ->assertJsonPath('errors.papel.0', 'Escolha que tipo de parte é esta.');
});

it('o formulário grava o papel escolhido pelo usuário', function () {
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    $this->actingAs($user)
        ->postJson(route('app.participante.novo.store'), [
            'tipo_documento' => 'PJ',
            'cnpj' => '97551165000193',
            'razao_social' => 'Alvo Ltda',
            'cliente_id' => $empresa->id,
            'papel' => PapelParticipante::PARTE_PROCESSUAL,
        ])
        ->assertOk();

    expect(Participante::where('documento', '97551165000193')->firstOrFail()->papel)
        ->toBe(PapelParticipante::PARTE_PROCESSUAL);
});

it('editar a ficha troca o papel declarado', function () {
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    $participante = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $empresa->id,
        'documento' => '97551165000193',
        'tipo_documento' => 'PJ',
        'razao_social' => 'Alvo Ltda',
        'papel' => PapelParticipante::INVESTIGADO,
    ]);

    $this->actingAs($user)
        ->putJson(route('app.participante.update', $participante->id), [
            'razao_social' => 'Alvo Ltda',
            'cliente_id' => $empresa->id,
            'papel' => PapelParticipante::CONTRAPARTE_COMERCIAL,
        ])
        ->assertOk();

    expect($participante->fresh()->papel)->toBe(PapelParticipante::CONTRAPARTE_COMERCIAL);
});

it('reclassificar uma importação XML não sobrescreve o papel já declarado', function () {
    // `updateOrCreate` aplica o array de valores TAMBÉM no ramo de update. Sem o guard de
    // `wasRecentlyCreated`, reabrir a tela de uma importação antiga jogaria o participante de
    // volta para `contraparte_comercial`, apagando a declaração do usuário em silêncio.
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    $participante = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $empresa->id,
        'documento' => '11444777000161',
        'tipo_documento' => 'PJ',
        'papel' => PapelParticipante::PARTE_PROCESSUAL,
    ]);

    $importacaoId = \Illuminate\Support\Facades\DB::table('xml_importacoes')->insertGetId([
        'user_id' => $user->id,
        'filename' => 'lote.zip',
        'status' => 'concluido',
        'tipo_documento' => 'NFE',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($user)
        ->postJson(route('app.importacao.xml.importacao.salvar-cnpjs', $importacaoId), [
            'cnpjs' => [[
                'cnpj' => '11444777000161',
                'salvar_como' => 'participante',
                'razao_social' => 'Contraparte Ltda',
            ]],
        ])
        ->assertOk();

    expect($participante->fresh()->papel)->toBe(PapelParticipante::PARTE_PROCESSUAL);
});
```

> **Nomes de rota conferidos contra `route:list` em 2026-08-06** — não são palpite, e nenhum segue
> a convenção que se esperaria (`app.participantes.store` **não existe**):
>
> | Uso | Nome real |
> |---|---|
> | criar participante pelo form | `app.participante.novo.store` (`POST /app/participante/novo`) |
> | editar participante | `app.participante.update` (`PUT /app/participante/{id}`) |
> | listagem | `app.participantes` (`GET /app/participantes`) |
> | resolver alvo (consulta e processos) | `app.consulta.nova.alvo.resolver` (`POST /app/consulta/nova/alvo/resolver`) |
> | CNPJ avulso no painel de consulta | `app.consulta.nova.adicionar-cnpj` |
> | CNPJ avulso no monitoramento | `app.monitoramento.adicionar-cnpj` |
> | classificar CNPJs do XML | `app.importacao.xml.importacao.salvar-cnpjs` |
>
> Este plano **não cria rota** — se algum nome não resolver, é erro de digitação no teste, não rota
> faltando.

- [ ] **Step 2: Rodar e confirmar a falha**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/PapelNasPortasTest.php'
```

Esperado: FAIL nos 8 — `papel` volta `null` e o formulário aceita sem o campo.

- [ ] **Step 3: `XmlNotaImporter` — participante que sai de uma nota é contraparte comercial**

Em `app/Services/Xml/XmlNotaImporter.php`, no bloco `$participante->fill([...])` dentro de
`if (! $participante->exists)` (~linha 255), adicionar a chave:

```php
                // Saiu de uma nota fiscal: é contraparte comercial por construção, não por palpite.
                'papel' => \App\Support\PapelParticipante::CONTRAPARTE_COMERCIAL,
```

- [ ] **Step 4: `XmlImportacaoController` — só no ramo de criação**

Em `app/Http/Controllers/Dashboard/XmlImportacaoController.php`, **logo depois** do
`Participante::updateOrCreate([...], [...]);` (~linha 1395, antes do bloco que trata
`$origem = (array) $participante->origem_ref;`):

```php
                        // `updateOrCreate` aplica os valores TAMBÉM no update. Papel é declaração
                        // do usuário — reabrir a tela de uma importação antiga não pode jogá-lo de
                        // volta para o padrão do importer.
                        if ($participante->wasRecentlyCreated) {
                            $participante->papel = \App\Support\PapelParticipante::CONTRAPARTE_COMERCIAL;
                        }
```

> O `save()` do bloco de `origem_ref` logo abaixo persiste a mudança. Se o ramo em que você está
> não termina em `save()`/`update()`, acrescente `$participante->save();` — confira lendo o método
> inteiro antes de editar.

- [ ] **Step 5: `ParticipanteAutoCadastroService` — contraparte do documento fiscal**

Em `app/Services/Clearance/ParticipanteAutoCadastroService.php`, no array de valores do
`Participante::firstOrCreate` (~linha 103), depois de `'cliente_id' => $dono,`:

```php
                        // Contraparte de um documento fiscal consultado — mesma natureza do XML.
                        'papel' => \App\Support\PapelParticipante::CONTRAPARTE_COMERCIAL,
```

- [ ] **Step 6: `MonitoramentoController` — CNPJ avulso é investigado**

Em `app/Http/Controllers/Dashboard/MonitoramentoController.php`, no `Participante::create([...])`
(~linha 463), depois de `'origem_tipo' => 'MANUAL',`:

```php
                    // Vigilância pura: entrou por digitação, sem nota e sem processo.
                    'papel' => \App\Support\PapelParticipante::INVESTIGADO,
```

- [ ] **Step 7: `ConsultaController` — validar e gravar o papel**

Em `app/Http/Controllers/Dashboard/ConsultaController.php`:

**7a.** No `$request->validate([...])` de `resolverAlvo` (~linha 1241), depois da linha
`'associacao' => ...`:

```php
            // A PORTA declara o papel: /app/consultas manda nada (⇒ investigado),
            // /app/processos manda parte_processual. Validado contra o enum — papel não é gate de
            // nada, então o pior caso de um cliente malicioso é rotular o próprio cadastro errado.
            'papel' => 'nullable|string|'.PapelParticipante::regraValidacao(),
```

**7b.** No `Participante::create([...])` de `resolverAlvo` (~linha 1375), depois de
`'origem_ref' => $this->origemRefAlvo($tipoPessoa, $finalidade),`:

```php
            'papel' => $validated['papel'] ?? PapelParticipante::PADRAO,
```

**7c.** No `Participante::firstOrCreate` de `adicionarCnpj` (~linha 2672), no array de valores,
depois de `'cliente_id' => $clienteId,`:

```php
                // Digitado no painel de consulta: diligência, não relação comercial.
                'papel' => PapelParticipante::INVESTIGADO,
```

**7d.** Adicionar o `use` no topo do arquivo, junto de `use App\Support\VinculoParticipante;`:

```php
use App\Support\PapelParticipante;
```

- [ ] **Step 8: `ParticipanteController::store` e `update` — papel obrigatório**

Em `app/Http/Controllers/Dashboard/ParticipanteController.php`:

**8a.** No `$request->validate([...])` de `store` (~linha 123), depois de
`'cliente_id' => 'required|integer',`:

```php
            'papel' => 'required|string|'.\App\Support\PapelParticipante::regraValidacao(),
```

E na lista de mensagens, depois de `'cliente_id.required' => ...`:

```php
            'papel.required' => 'Escolha que tipo de parte é esta.',
            'papel.in' => 'Escolha que tipo de parte é esta.',
```

**8b.** No `Participante::create([...])` (~linha 198), depois de `'origem_tipo' => 'MANUAL',`:

```php
                'papel' => $validated['papel'],
```

**8c.** Repetir 8a no `$request->validate` de `update` (~linha 302), com as mesmas duas mensagens.

**8d.** No `$participante->update([...])` de `update` (~linha 365), depois de
`'cliente_id' => $clienteId,`:

```php
                'papel' => $validated['papel'],
```

- [ ] **Step 9: Formulário — select de papel, obrigatório e sem default**

Em `resources/views/autenticado/monitoramento/novo-participante.blade.php`, **logo depois** do
`</div>` que fecha o bloco do select `np_cliente_id` (~linha 258, antes do comentário
`{{-- Card: Endereço --}}`):

```blade
                            {{-- Papel na carteira. Sem pré-seleção, pelo mesmo motivo do cliente
                                 dono: select pré-preenchido não é lido. Esta é a ÚNICA porta que
                                 pergunta — nas outras a própria porta responde (import ⇒ contraparte,
                                 modal de processos ⇒ parte processual, consulta ⇒ investigado).
                                 Ver docs/identidade/README.md §F2. --}}
                            <div>
                                <label for="np_papel" class="block text-sm font-medium text-gray-700 mb-1">
                                    {{ \App\Support\PapelParticipante::tituloCampo() }}
                                    <span class="text-red-600">*</span>
                                </label>
                                <select
                                    id="np_papel"
                                    name="papel"
                                    required
                                    class="w-full px-3 py-2 border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400"
                                >
                                    @php $papelVal = old('papel', $isEditing ? $participante->papel : ''); @endphp
                                    <option value="">Selecione…</option>
                                    @foreach(\App\Support\PapelParticipante::opcoes() as $opcaoPapel)
                                        <option value="{{ $opcaoPapel['valor'] }}" {{ $papelVal === $opcaoPapel['valor'] ? 'selected' : '' }}>
                                            {{ $opcaoPapel['titulo'] }}
                                        </option>
                                    @endforeach
                                </select>
                                <p class="mt-1 text-xs text-gray-500">
                                    Só organiza a carteira: não muda preço, consulta nem acesso.
                                </p>
                            </div>
```

- [ ] **Step 10: `/app/processos` declara `parte_processual`**

Em `public/js/processos.js`, dentro de `function resolverAlvo()` (~linha 1407-1411), junto de
`corpo.associacao = selAssoc.value;`:

```javascript
            // A porta é a resposta: o alvo criado aqui vira parte de um processo em seguida.
            // O backend valida contra o enum e reaplica o padrão se vier lixo.
            corpo.papel = 'parte_processual';
```

- [ ] **Step 11: Rodar os testes e confirmar que passam**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/PapelNasPortasTest.php'
```

Esperado: PASS (8 testes).

- [ ] **Step 12: Rodar a regressão da F1 — as portas continuam resolvendo o dono**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/'
```

Esperado: PASS. `PortasDeEntradaTest` tem 19 testes e nenhum pode quebrar — se `store`/`update`
passarem a exigir `papel`, os testes de F1 que postam sem o campo **vão falhar com 422**. Isso é
esperado e é responsabilidade desta task: **adicione `'papel' => PapelParticipante::INVESTIGADO`
aos payloads de `PortasDeEntradaTest` que postam no formulário** (os testes
*"o formulário aceita quando o cliente dono é informado"* e correlatos). Não relaxe a validação
para fazer teste antigo passar.

- [ ] **Step 13: Lint e commit**

```bash
docker exec -u www-data -e TMPDIR=/var/www/html/storage/framework/cache oficialdata-app-test-1 \
  sh -c './vendor/bin/pint app/Services/Xml/XmlNotaImporter.php app/Http/Controllers/Dashboard/XmlImportacaoController.php app/Services/Clearance/ParticipanteAutoCadastroService.php app/Http/Controllers/Dashboard/MonitoramentoController.php app/Http/Controllers/Dashboard/ConsultaController.php app/Http/Controllers/Dashboard/ParticipanteController.php'

git add app/Services/Xml/XmlNotaImporter.php \
        app/Http/Controllers/Dashboard/XmlImportacaoController.php \
        app/Services/Clearance/ParticipanteAutoCadastroService.php \
        app/Http/Controllers/Dashboard/MonitoramentoController.php \
        app/Http/Controllers/Dashboard/ConsultaController.php \
        app/Http/Controllers/Dashboard/ParticipanteController.php \
        resources/views/autenticado/monitoramento/novo-participante.blade.php \
        public/js/processos.js \
        tests/Feature/Identidade/PapelNasPortasTest.php \
        tests/Feature/Identidade/PortasDeEntradaTest.php
git commit -m "feat(identidade): cada porta de entrada declara o papel de quem ela cria"
```

---

### Task 3: backfill do legado

**Files:**
- Create: `app/Console/Commands/BackfillPapelParticipantes.php`
- Test: `tests/Feature/Identidade/PapelNasPortasTest.php` (acrescentar)

**Interfaces:**
- Consumes: `PapelParticipante::derivar()` (Task 1) — a precedência não é reimplementada aqui.
- Produces: comando `participantes:backfill-papel {--dry-run} {--user=}`.

- [ ] **Step 1: Escrever os testes que falham**

Acrescentar ao fim de `tests/Feature/Identidade/PapelNasPortasTest.php`:

```php
it('o backfill classifica os três casos e respeita a precedência', function () {
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    $base = fn (string $doc) => Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $empresa->id,
        'documento' => $doc,
        'tipo_documento' => 'PJ',
        'papel' => null,
    ]);

    $semNada = $base('97551165000193');
    $comNota = $base('11444777000161');
    $comProcesso = $base('60701190000104');
    $comAmbos = $base('07298800000180');

    // `criarNotaEfd` é helper GLOBAL já existente em tests/Pest.php:231 — cuida das colunas
    // NOT NULL de efd_notas (importacao_id, numero, tipo_operacao, valor_total) e cria a
    // EfdImportacao necessária. Não escrever insert cru.
    foreach ([$comNota, $comAmbos] as $p) {
        criarNotaEfd($user, $p, 'entrada', '2024-01-15', 1000.0);
    }

    foreach ([$comProcesso, $comAmbos] as $p) {
        \Illuminate\Support\Facades\DB::table('processos')->insert([
            'user_id' => $user->id,
            'participante_id' => $p->id,
            'numero_cnj' => '000000'.$p->id.'-00.2024.8.26.0100',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $this->artisan('participantes:backfill-papel')->assertExitCode(0);

    expect($semNada->fresh()->papel)->toBe(PapelParticipante::INVESTIGADO);
    expect($comNota->fresh()->papel)->toBe(PapelParticipante::CONTRAPARTE_COMERCIAL);
    expect($comProcesso->fresh()->papel)->toBe(PapelParticipante::PARTE_PROCESSUAL);
    // O caso da USINA: nota E processo. Litígio vence (Felipe, 2026-08-06).
    expect($comAmbos->fresh()->papel)->toBe(PapelParticipante::PARTE_PROCESSUAL);
});

it('o backfill é idempotente e nunca sobrescreve papel já declarado', function () {
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    $declarado = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $empresa->id,
        'documento' => '11444777000161',
        'tipo_documento' => 'PJ',
        // Usuário disse "investigado" apesar de ter nota. É declaração, não erro.
        'papel' => PapelParticipante::INVESTIGADO,
    ]);

    criarNotaEfd($user, $declarado, 'entrada', '2024-01-15', 1000.0);

    $this->artisan('participantes:backfill-papel')->assertExitCode(0);
    $this->artisan('participantes:backfill-papel')->assertExitCode(0);

    expect($declarado->fresh()->papel)->toBe(PapelParticipante::INVESTIGADO);
});

it('o dry-run não escreve nada', function () {
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    $p = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $empresa->id,
        'documento' => '97551165000193',
        'tipo_documento' => 'PJ',
        'papel' => null,
    ]);

    $this->artisan('participantes:backfill-papel --dry-run')->assertExitCode(0);

    expect($p->fresh()->papel)->toBeNull();
});
```

> **Colunas obrigatórias conferidas no banco (2026-08-06):** `efd_notas` tem 7 colunas NOT NULL sem
> default (`cliente_id`, `user_id`, `importacao_id`, `modelo`, `numero`, `tipo_operacao`,
> `valor_total`) — por isso o teste usa o helper global `criarNotaEfd()` de `tests/Pest.php:231`, que
> já cria a `EfdImportacao` e preenche tudo. `processos` só exige `user_id` e `numero_cnj`, então o
> insert cru dele é seguro.

- [ ] **Step 2: Rodar e confirmar a falha**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/PapelNasPortasTest.php'
```

Esperado: FAIL — `The command "participantes:backfill-papel" does not exist.`

- [ ] **Step 3: Criar `app/Console/Commands/BackfillPapelParticipantes.php`**

```php
<?php

namespace App\Console\Commands;

use App\Support\PapelParticipante;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Preenche o `papel` dos participantes criados antes de F2 declarar o campo.
 *
 * Idempotente por construção: só toca linha com `papel IS NULL`. Papel já gravado é declaração —
 * do usuário ou de uma porta — e o backfill nunca discorda de uma declaração, mesmo quando o
 * movimento observado sugere outra coisa. Divergência é assunto do `participantes:auditar-papel`.
 *
 * A precedência vive em `PapelParticipante::derivar()`, e não aqui, para que o backfill e a
 * auditoria não possam divergir.
 */
class BackfillPapelParticipantes extends Command
{
    protected $signature = 'participantes:backfill-papel
        {--dry-run : Apenas relata, não altera}
        {--user= : Restringe a um user_id}';

    protected $description = 'Classifica o papel dos participantes que ainda não têm um declarado';

    public function handle(): int
    {
        $userId = $this->option('user') !== null ? (int) $this->option('user') : null;

        $linhas = DB::select('
            SELECT p.id,
                   EXISTS (SELECT 1 FROM processos pr WHERE pr.participante_id = p.id) AS tem_processo,
                   (
                       EXISTS (SELECT 1 FROM efd_notas n WHERE n.participante_id = p.id)
                       OR EXISTS (
                           SELECT 1 FROM xml_notas x
                            WHERE x.emit_participante_id = p.id
                               OR x.dest_participante_id = p.id
                       )
                   ) AS tem_nota
              FROM participantes p
             WHERE p.papel IS NULL
               AND (?::bigint IS NULL OR p.user_id = ?)
        ', [$userId, $userId]);

        if ($linhas === []) {
            $this->info('Nenhum participante sem papel declarado.');

            return self::SUCCESS;
        }

        $porPapel = [];
        foreach ($linhas as $linha) {
            $papel = PapelParticipante::derivar((bool) $linha->tem_processo, (bool) $linha->tem_nota);
            $porPapel[$papel][] = (int) $linha->id;
        }

        $seco = (bool) $this->option('dry-run');

        foreach ($porPapel as $papel => $ids) {
            if (! $seco) {
                // Em blocos: a base de produção tem centenas de linhas hoje, mas o volume que a
                // advocacia projeta é de dezenas de milhares — um IN gigante não escala.
                foreach (array_chunk($ids, 500) as $bloco) {
                    DB::table('participantes')->whereIn('id', $bloco)->update(['papel' => $papel]);
                }
            }

            $this->line(sprintf(
                '%s%s: %d',
                $seco ? '[dry-run] ' : '',
                PapelParticipante::rotulo($papel),
                count($ids)
            ));
        }

        $this->info(($seco ? '[dry-run] ' : '').'Total: '.count($linhas));

        return self::SUCCESS;
    }
}
```

- [ ] **Step 4: Rodar os testes e confirmar que passam**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/PapelNasPortasTest.php'
```

Esperado: PASS (11 testes).

- [ ] **Step 5: Dry-run em PRODUÇÃO e conferência contra os números medidos**

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan participantes:backfill-papel --dry-run
```

Esperado, batendo com a medição de 2026-08-06:

```
[dry-run] Contraparte comercial: 800
[dry-run] Parte processual: 2
[dry-run] Investigado: 7
[dry-run] Total: 809
```

**Se os números divergirem, PARE e investigue antes de escrever.** O total tem de fechar com
`SELECT count(*) FROM participantes` e os 2 de `parte_processual` são o Itaú Unibanco
(`60701190000104`, 25 processos, 0 notas) e a USINA CONQUISTA DO PONTAL (`07298800000180`,
1.078 notas + 25 processos).

- [ ] **Step 6: Executar em produção**

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan participantes:backfill-papel
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tinker --execute="
print_r(DB::select('SELECT papel, count(*) FROM participantes GROUP BY papel ORDER BY 2 DESC'));
"
```

Esperado: nenhuma linha com `papel = null`.

- [ ] **Step 7: Lint e commit**

```bash
docker exec -u www-data -e TMPDIR=/var/www/html/storage/framework/cache oficialdata-app-test-1 \
  sh -c './vendor/bin/pint app/Console/Commands/BackfillPapelParticipantes.php'

git add app/Console/Commands/BackfillPapelParticipantes.php tests/Feature/Identidade/PapelNasPortasTest.php
git commit -m "feat(identidade): backfill do papel, com o litígio vencendo a nota"
```

---

### Task 4: filtro, badge e desambiguação na listagem

**Files:**
- Modify: `app/Http/Controllers/Dashboard/ParticipanteController.php` (`index` ~437 e ~556)
- Modify: `app/Http/Controllers/Dashboard/ConsultaController.php` (184 validação, ~308 filtro)
- Modify: `resources/views/autenticado/monitoramento/participantes-importados.blade.php`
- Test: `tests/Feature/Identidade/PapelNasPortasTest.php` (acrescentar)

**Interfaces:**
- Consumes: `PapelParticipante::valores()`, `rotulo()`, `hex()`, `opcoes()` (Task 1).
- Produces: query string `?papel=<valor>` em `/app/participantes` e no picker de alvo de
  `/app/consultas`. Atributos de model `relacao_badge_label` / `relacao_badge_hex` (renomeados de
  `papel_badge_*`).

- [ ] **Step 1: Escrever os testes que falham**

Acrescentar a `tests/Feature/Identidade/PapelNasPortasTest.php`:

```php
it('o filtro por papel devolve só o balde pedido', function () {
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    Participante::create([
        'user_id' => $user->id, 'cliente_id' => $empresa->id,
        'documento' => '11444777000161', 'tipo_documento' => 'PJ',
        'razao_social' => 'Comercial Ltda',
        'papel' => PapelParticipante::CONTRAPARTE_COMERCIAL,
    ]);

    Participante::create([
        'user_id' => $user->id, 'cliente_id' => $empresa->id,
        'documento' => '60701190000104', 'tipo_documento' => 'PJ',
        'razao_social' => 'Litigante S.A.',
        'papel' => PapelParticipante::PARTE_PROCESSUAL,
    ]);

    $this->actingAs($user)
        ->get(route('app.participantes', ['papel' => PapelParticipante::PARTE_PROCESSUAL]))
        ->assertOk()
        ->assertSee('Litigante S.A.')
        ->assertDontSee('Comercial Ltda');
});

it('papel inválido na URL é ignorado, não dá erro', function () {
    // Mesmo padrão dos outros filtros da tela (whitelist, form-submit, sem 422).
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    Participante::create([
        'user_id' => $user->id, 'cliente_id' => $empresa->id,
        'documento' => '11444777000161', 'tipo_documento' => 'PJ',
        'razao_social' => 'Comercial Ltda',
        'papel' => PapelParticipante::CONTRAPARTE_COMERCIAL,
    ]);

    $this->actingAs($user)
        ->get(route('app.participantes', ['papel' => 'dono_do_mundo']))
        ->assertOk()
        ->assertSee('Comercial Ltda');
});
```

- [ ] **Step 2: Rodar e confirmar a falha**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/PapelNasPortasTest.php'
```

Esperado: FAIL no primeiro (a listagem devolve os dois participantes, o filtro não existe).

- [ ] **Step 3: Filtro no `ParticipanteController::index`**

Em `app/Http/Controllers/Dashboard/ParticipanteController.php`, junto dos outros filtros de
whitelist (~linha 437, perto de `$monitorado = ...`):

```php
        // Papel DECLARADO (docs/identidade/README.md §F2) — coluna, não derivação. Whitelist:
        // valor fora do conjunto é ignorado, igual aos outros filtros desta tela.
        $papelFiltro = in_array($request->get('papel'), \App\Support\PapelParticipante::valores(), true)
            ? $request->get('papel')
            : null;
```

E na cadeia do `$participantesQuery`, junto dos outros `->when(...)`:

```php
            ->when($papelFiltro, fn ($q) => $q->where('papel', $papelFiltro))
```

- [ ] **Step 4: Desambiguar o badge de relação fiscal e adicionar o de papel**

Em `ParticipanteController::index`, no `transform` (~linha 556-566):

```php
            $relacaoFiscal = $resumoMov[$participante->id]['papel'] ?? null;
            $relacaoBadge = match ($relacaoFiscal) {
                'fornecedor' => ['label' => 'Fornecedor', 'hex' => '#2563eb'],
                'cliente' => ['label' => 'Cliente', 'hex' => '#7c3aed'],
                'ambos' => ['label' => 'Fornecedor e cliente', 'hex' => '#0f766e'],
                default => null,
            };
            // Renomeado de `papel_badge_*` em F2: `papel` virou COLUNA (papel na carteira) e os dois
            // apareciam na mesma linha da mesma tabela significando coisas diferentes. Este aqui é
            // relação fiscal derivada das notas — o `title` do badge já dizia isso.
            $participante->setAttribute('relacao_badge_label', $relacaoBadge['label'] ?? null);
            $participante->setAttribute('relacao_badge_hex', $relacaoBadge['hex'] ?? null);
```

E logo abaixo, o badge do papel declarado:

```php
            $participante->setAttribute('papel_label', \App\Support\PapelParticipante::rotulo($participante->papel));
            $participante->setAttribute('papel_hex', \App\Support\PapelParticipante::hex($participante->papel));
```

- [ ] **Step 5: Blade — renomear os 3 usos e desenhar os dois badges**

Em `resources/views/autenticado/monitoramento/participantes-importados.blade.php` (~332-334),
trocar `papel_badge_label` → `relacao_badge_label` e `papel_badge_hex` → `relacao_badge_hex`:

```blade
                                            @if($part->relacao_badge_label)
                                                <span class="inline-flex items-center whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: {{ $part->relacao_badge_hex }}" title="Relação fiscal segundo suas notas EFD">
                                                    {{ $part->relacao_badge_label }}
```

E, na mesma célula, o badge do papel declarado (hex inline — regra dura do Design System):

```blade
                                            @if($part->papel)
                                                <span class="inline-flex items-center whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white"
                                                      style="background-color: {{ $part->papel_hex }}"
                                                      title="Papel declarado na carteira">
                                                    {{ $part->papel_label }}
                                                </span>
                                            @endif
```

Adicionar o select de filtro junto dos demais filtros da tela, no padrão `/app/clientes`
(`text-[13px] py-2.5 px-3`, label `text-[11px] text-gray-500`):

```blade
                            <div>
                                <label for="filtro-papel" class="block text-[11px] text-gray-500 mb-1">Papel</label>
                                <select id="filtro-papel" name="papel"
                                        class="w-full text-[13px] py-2.5 px-3 border border-gray-300 rounded focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                    <option value="">Todos</option>
                                    @foreach(\App\Support\PapelParticipante::opcoes() as $opcaoPapel)
                                        <option value="{{ $opcaoPapel['valor'] }}" {{ request('papel') === $opcaoPapel['valor'] ? 'selected' : '' }}>
                                            {{ $opcaoPapel['titulo'] }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
```

> **Ler o bloco de filtros inteiro antes de colar** — a tela já tem vários selects e o markup
> circundante (grid, form) precisa ser respeitado. Não introduzir classe Tailwind inédita; se
> introduzir, rodar `npm run build`.

- [ ] **Step 6: Mesmo filtro no picker de alvo de `/app/consultas`**

Em `app/Http/Controllers/Dashboard/ConsultaController.php`, no `$request->validate` que já valida
`relacao` (**linha 184**, conferida), acrescentar:

```php
            'papel' => 'nullable|string|'.PapelParticipante::regraValidacao(),
```

E na montagem da query, junto do filtro de relação (**~linha 308**, conferida — logo depois do
bloco `if (! empty($validated['relacao']))`):

```php
        // Papel declarado — coluna, O(1). Não confundir com `relacao`, que é derivada das notas.
        if (! empty($validated['papel'])) {
            $query->where('papel', $validated['papel']);
        }
```

- [ ] **Step 7: Rodar os testes e confirmar que passam**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/'
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Unit/Participantes/ParticipanteListagemBuilderTest.php'
```

Esperado: PASS. O `ParticipanteListagemBuilder` **não** foi tocado (ele usa `$mov['papel']`
internamente, decisão nº 3 do planejamento) — o teste dele serve de rede.

- [ ] **Step 8: Conferir a tela viva**

`/var/www/html` é produção. Abrir `/app/participantes` e confirmar: os dois badges aparecem, o
filtro de papel funciona, e nada perdeu estilo. Se algum badge sair sem cor, é classe Tailwind
inédita — rodar `npm run build`.

- [ ] **Step 9: Lint e commit**

```bash
docker exec -u www-data -e TMPDIR=/var/www/html/storage/framework/cache oficialdata-app-test-1 \
  sh -c './vendor/bin/pint app/Http/Controllers/Dashboard/ParticipanteController.php app/Http/Controllers/Dashboard/ConsultaController.php'

git add app/Http/Controllers/Dashboard/ParticipanteController.php \
        app/Http/Controllers/Dashboard/ConsultaController.php \
        resources/views/autenticado/monitoramento/participantes-importados.blade.php \
        tests/Feature/Identidade/PapelNasPortasTest.php
git commit -m "feat(identidade): papel filtra e aparece na lista, e o badge de relação para de disputar o nome"
```

---

### Task 5: `participantes:auditar-papel` — reporta, nunca corrige

**Files:**
- Create: `app/Console/Commands/AuditarPapelParticipantes.php`
- Test: `tests/Feature/Identidade/PapelNasPortasTest.php` (acrescentar)

**Interfaces:**
- Consumes: `PapelParticipante::derivar()` e `rotulo()` (Task 1).
- Produces: comando `participantes:auditar-papel {--user=}` e o método público
  `auditar(?int $userId): array<int, array{id:int, documento:string, declarado:string, observado:string, tem_nota:bool, tem_processo:bool, tipo:string}>`
  — `tipo` é `'divergente'` ou `'multiplo'`.

- [ ] **Step 1: Escrever os testes que falham**

Acrescentar a `tests/Feature/Identidade/PapelNasPortasTest.php`:

```php
it('a auditoria acusa quem declarou investigado tendo nota, e não corrige', function () {
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    $p = Participante::create([
        'user_id' => $user->id, 'cliente_id' => $empresa->id,
        'documento' => '11444777000161', 'tipo_documento' => 'PJ',
        'papel' => PapelParticipante::INVESTIGADO,
    ]);

    criarNotaEfd($user, $p, 'entrada', '2024-01-15', 1000.0);

    $achados = app(\App\Console\Commands\AuditarPapelParticipantes::class)->auditar($user->id);

    expect($achados)->toHaveCount(1);
    expect($achados[0]['tipo'])->toBe('divergente');
    expect($achados[0]['declarado'])->toBe(PapelParticipante::INVESTIGADO);
    expect($achados[0]['observado'])->toBe(PapelParticipante::CONTRAPARTE_COMERCIAL);

    // Regra dura: reporta, não corrige (Felipe, decisão nº 4).
    expect($p->fresh()->papel)->toBe(PapelParticipante::INVESTIGADO);
});

it('a auditoria reporta o fato múltiplo mesmo quando a precedência bate', function () {
    // O caso da USINA: declarado parte_processual (correto pela precedência) mas com 1.078 notas.
    // Não é divergência — é informação que o usuário deve poder ver.
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    $p = Participante::create([
        'user_id' => $user->id, 'cliente_id' => $empresa->id,
        'documento' => '07298800000180', 'tipo_documento' => 'PJ',
        'papel' => PapelParticipante::PARTE_PROCESSUAL,
    ]);

    criarNotaEfd($user, $p, 'entrada', '2024-01-15', 1000.0);
    \Illuminate\Support\Facades\DB::table('processos')->insert([
        'user_id' => $user->id, 'participante_id' => $p->id,
        'numero_cnj' => '0000001-00.2024.8.26.0100',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $achados = app(\App\Console\Commands\AuditarPapelParticipantes::class)->auditar($user->id);

    expect($achados)->toHaveCount(1);
    expect($achados[0]['tipo'])->toBe('multiplo');
    expect($achados[0]['declarado'])->toBe(PapelParticipante::PARTE_PROCESSUAL);
});

it('a auditoria fica quieta quando declarado e observado batem', function () {
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    Participante::create([
        'user_id' => $user->id, 'cliente_id' => $empresa->id,
        'documento' => '97551165000193', 'tipo_documento' => 'PJ',
        'papel' => PapelParticipante::INVESTIGADO,
    ]);

    expect(app(\App\Console\Commands\AuditarPapelParticipantes::class)->auditar($user->id))
        ->toBeEmpty();
});
```

- [ ] **Step 2: Rodar e confirmar a falha**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/PapelNasPortasTest.php'
```

Esperado: FAIL — `Class "App\Console\Commands\AuditarPapelParticipantes" not found`.

- [ ] **Step 3: Criar `app/Console/Commands/AuditarPapelParticipantes.php`**

```php
<?php

namespace App\Console\Commands;

use App\Support\PapelParticipante;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Confere o papel DECLARADO contra o movimento OBSERVADO. Reporta, nunca corrige.
 *
 * O declarado é o modelo escolhido em F2 justamente porque derivar custa `EXISTS` em três tabelas
 * por linha em toda listagem. O preço do declarado é o drift, e o remédio do drift é torná-lo
 * VISÍVEL — não corrigi-lo em silêncio, que reintroduziria o derivado pela porta dos fundos e
 * apagaria declarações legítimas do usuário. Mesmo padrão de `efd:auditar-itens-catalogo`.
 *
 * Dois achados, de gravidades diferentes:
 *  - `divergente`: a precedência aponta outro papel. A declaração contradiz o observado.
 *  - `multiplo`:   a declaração está certa pela precedência, mas o participante carrega mais de um
 *                  fato (nota E processo). Não é erro — é o caso que a precedência resolve, e o
 *                  usuário merece saber que existe.
 */
class AuditarPapelParticipantes extends Command
{
    protected $signature = 'participantes:auditar-papel {--user= : Restringe a um user_id}';

    protected $description = 'Reporta divergência entre o papel declarado e o movimento observado (não corrige)';

    public function handle(): int
    {
        $userId = $this->option('user') !== null ? (int) $this->option('user') : null;
        $achados = $this->auditar($userId);

        if ($achados === []) {
            $this->info('✅ Nenhuma divergência entre papel declarado e movimento observado.');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Documento', 'Declarado', 'Observado', 'Nota', 'Processo', 'Achado'],
            array_map(fn (array $a) => [
                $a['id'],
                $a['documento'],
                PapelParticipante::rotulo($a['declarado']),
                PapelParticipante::rotulo($a['observado']),
                $a['tem_nota'] ? 'sim' : '—',
                $a['tem_processo'] ? 'sim' : '—',
                $a['tipo'] === 'divergente' ? '🔴 divergente' : 'ℹ️  múltiplo',
            ], $achados)
        );

        $divergentes = count(array_filter($achados, fn (array $a) => $a['tipo'] === 'divergente'));

        if ($divergentes > 0) {
            $this->warn("⚠️  {$divergentes} participante(s) com papel que contraria o movimento observado.");
            $this->line('Nada foi alterado: papel é DECLARADO. Corrigir é decisão de quem cadastrou.');
        } else {
            $this->info('Nenhuma divergência dura — só participantes que carregam mais de um fato.');
        }

        return self::SUCCESS;
    }

    /**
     * @return array<int, array{id:int, documento:string, declarado:string, observado:string, tem_nota:bool, tem_processo:bool, tipo:string}>
     */
    public function auditar(?int $userId = null): array
    {
        $linhas = DB::select('
            SELECT p.id,
                   p.documento,
                   p.papel AS declarado,
                   EXISTS (SELECT 1 FROM processos pr WHERE pr.participante_id = p.id) AS tem_processo,
                   (
                       EXISTS (SELECT 1 FROM efd_notas n WHERE n.participante_id = p.id)
                       OR EXISTS (
                           SELECT 1 FROM xml_notas x
                            WHERE x.emit_participante_id = p.id
                               OR x.dest_participante_id = p.id
                       )
                   ) AS tem_nota
              FROM participantes p
             WHERE p.papel IS NOT NULL
               AND (?::bigint IS NULL OR p.user_id = ?)
             ORDER BY p.id
        ', [$userId, $userId]);

        $achados = [];

        foreach ($linhas as $linha) {
            $temNota = (bool) $linha->tem_nota;
            $temProcesso = (bool) $linha->tem_processo;
            $observado = PapelParticipante::derivar($temProcesso, $temNota);

            $tipo = match (true) {
                $observado !== $linha->declarado => 'divergente',
                $temNota && $temProcesso => 'multiplo',
                default => null,
            };

            if ($tipo === null) {
                continue;
            }

            $achados[] = [
                'id' => (int) $linha->id,
                'documento' => (string) $linha->documento,
                'declarado' => (string) $linha->declarado,
                'observado' => $observado,
                'tem_nota' => $temNota,
                'tem_processo' => $temProcesso,
                'tipo' => $tipo,
            ];
        }

        return $achados;
    }
}
```

- [ ] **Step 4: Rodar os testes e confirmar que passam**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/PapelNasPortasTest.php'
```

Esperado: PASS (16 testes).

- [ ] **Step 5: Rodar contra a produção**

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan participantes:auditar-papel
```

Esperado logo após o backfill da Task 3: **zero divergentes** (o backfill usa a mesma `derivar()`),
e **1 achado `múltiplo`** — a USINA CONQUISTA DO PONTAL. Divergente > 0 aqui significa que backfill
e auditoria discordaram, o que só é possível se alguém duplicou a precedência em vez de chamar
`derivar()`. Investigar antes de seguir.

- [ ] **Step 6: Lint e commit**

```bash
docker exec -u www-data -e TMPDIR=/var/www/html/storage/framework/cache oficialdata-app-test-1 \
  sh -c './vendor/bin/pint app/Console/Commands/AuditarPapelParticipantes.php'

git add app/Console/Commands/AuditarPapelParticipantes.php tests/Feature/Identidade/PapelNasPortasTest.php
git commit -m "feat(identidade): auditoria de papel mostra o drift sem decidir por ninguém"
```

---

### Task 6: fechar a trava — `NOT NULL`, `DEFAULT` e `CHECK`

**Files:**
- Modify: `database/migrations/2026_01_14_000001_create_participantes_table.php`
- Test: `tests/Feature/Identidade/PapelNasPortasTest.php` (acrescentar)

**Interfaces:**
- Consumes: `PapelParticipante::valores()` e `PADRAO` (Task 1).
- Produces: nada novo em PHP — a garantia passa a ser do banco.

**Pré-requisito obrigatório:** Tasks 2 e 3 concluídas **e aplicadas em produção**. Subir a trava
antes derruba importação XML, clearance, monitoramento avulso e consulta.

- [ ] **Step 1: Escrever os testes que falham**

Acrescentar a `tests/Feature/Identidade/PapelNasPortasTest.php`:

```php
it('o banco recusa papel fora do enum', function () {
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    expect(fn () => \Illuminate\Support\Facades\DB::table('participantes')->insert([
        'user_id' => $user->id,
        'cliente_id' => $empresa->id,
        'documento' => '97551165000193',
        'tipo_documento' => 'PJ',
        'papel' => 'dono_do_mundo',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(\Illuminate\Database\QueryException::class);
});

it('o banco dá papel padrão a quem nasce sem declaração', function () {
    // Escritor futuro que esquecer de declarar não cria linha inválida — cai em `investigado`,
    // que é o valor que a auditoria denuncia se o participante tiver movimento.
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    \Illuminate\Support\Facades\DB::table('participantes')->insert([
        'user_id' => $user->id,
        'cliente_id' => $empresa->id,
        'documento' => '97551165000193',
        'tipo_documento' => 'PJ',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(Participante::where('documento', '97551165000193')->firstOrFail()->papel)
        ->toBe(PapelParticipante::PADRAO);
});
```

- [ ] **Step 2: Rodar e confirmar a falha**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/PapelNasPortasTest.php'
```

Esperado: FAIL nos dois — o insert com lixo passa e o sem papel devolve `null`.

- [ ] **Step 3: Fechar a coluna na migration**

Em `database/migrations/2026_01_14_000001_create_participantes_table.php`, substituir a linha
adicionada na Task 1 por:

```php
            // Papel na carteira: DECLARADO por cada porta de entrada, nunca derivado na leitura
            // (docs/identidade/README.md §F2). NOT NULL + DEFAULT + CHECK são trava de BANCO, não
            // só de app — mesma lição de `cliente_id` em F1: os estados inválidos que apareceram
            // em produção vieram de caminhos de CÓDIGO, e validação de app não impede o próximo.
            // O default é `investigado` de propósito: um escritor que esquecer de declarar fica
            // com o rótulo que a auditoria denuncia, não com o que passa despercebido.
            $table->string('papel', 30)->default(\App\Support\PapelParticipante::PADRAO);
```

E, **depois** do `Schema::create('participantes', ...)` fechar, acrescentar:

```php
        // O enum vive em PapelParticipante; o CHECK é a cópia que o banco sabe cobrar.
        DB::statement(sprintf(
            "ALTER TABLE participantes ADD CONSTRAINT participantes_papel_check CHECK (papel IN ('%s'))",
            implode("','", \App\Support\PapelParticipante::valores())
        ));
```

- [ ] **Step 4: Rodar os testes e confirmar que passam**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/'
```

Esperado: PASS (todos, incluindo os 19 da F1).

- [ ] **Step 5: Confirmar que não sobrou `papel IS NULL` em produção**

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tinker --execute="
print_r(DB::select('SELECT count(*) AS nulos FROM participantes WHERE papel IS NULL'));
print_r(DB::select('SELECT papel, count(*) FROM participantes GROUP BY papel ORDER BY 2 DESC'));
"
```

**`nulos` tem de ser 0.** Se não for, a Task 3 não rodou em produção — rodar antes de seguir. O
`ALTER ... SET NOT NULL` falha com linha nula e a mensagem não é óbvia.

- [ ] **Step 6: Aplicar o delta em PRODUÇÃO**

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tinker --execute="
DB::statement(\"ALTER TABLE participantes ALTER COLUMN papel SET DEFAULT 'investigado'\");
DB::statement('ALTER TABLE participantes ALTER COLUMN papel SET NOT NULL');
DB::statement(\"ALTER TABLE participantes ADD CONSTRAINT participantes_papel_check CHECK (papel IN ('contraparte_comercial','parte_processual','investigado'))\");
echo 'ok';
"
```

Conferir:

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tinker --execute="
print_r(DB::select(\"SELECT column_name, is_nullable, column_default FROM information_schema.columns WHERE table_name='participantes' AND column_name='papel'\"));
print_r(DB::select(\"SELECT conname FROM pg_constraint WHERE conname='participantes_papel_check'\"));
"
```

Esperado: `is_nullable = NO`, `column_default` com `'investigado'`, e a constraint listada.

- [ ] **Step 7: Smoke em produção — as portas continuam de pé**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/ tests/Feature/Clearance/ tests/Unit/Participantes/'
```

E, na tela: cadastrar um participante pelo formulário, adicionar um CNPJ avulso no monitoramento, e
abrir a tela de uma importação XML antiga (`XmlImportacaoController::show` dispara
`autoDefinirSeClienteExistente` num **GET** — é o gatilho traiçoeiro que já custou 3 correções em
F1; confirmar que ele não estoura com a coluna travada).

- [ ] **Step 8: Lint e commit**

```bash
docker exec -u www-data -e TMPDIR=/var/www/html/storage/framework/cache oficialdata-app-test-1 \
  sh -c './vendor/bin/pint database/migrations/2026_01_14_000001_create_participantes_table.php'

git add database/migrations/2026_01_14_000001_create_participantes_table.php \
        tests/Feature/Identidade/PapelNasPortasTest.php
git commit -m "feat(identidade): papel vira invariante de banco, não promessa de formulário"
```

---

## Fechamento

- [ ] Rodar a suíte inteira e comparar com a linha de base conhecida

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest'
```

Falhas aceitáveis (pré-existentes, nenhuma desta feature): `CertidoesRegistroTest`,
`XmlImportarControllerTest` (5), `ProcessarXmlImportacaoJobTest` (9). Qualquer outra é regressão.

- [ ] Atualizar `docs/identidade/README.md`: marcar F2 como ✅ com a data, os commits, os números
      reais do backfill e a saída da auditoria. **Não commitar** — `docs/` fica fora do git.
- [ ] Atualizar a memória `project_identidade_alvo_portas_papel_rebaixamento`: F2 concluída, a
      precedência confirmada, a decisão "porta infere o papel", e o aviso de que **escritor novo de
      `participantes` precisa declarar `papel`** (do contrário herda `investigado` e aparece na
      auditoria).
- [ ] `git log --oneline` para conferir que só os arquivos nomeados entraram — outras sessões estão
      na mesma árvore.
