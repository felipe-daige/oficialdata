---
status: concluido
atualizado: 2026-08-03
owner: OficialData
tags: [plataforma, identidade, plano-f1-portas]
---

# F1 — Fechar as portas de entrada de CPF/CNPJ · Plano de implementação

> **Para workers agênticos:** SUB-SKILL OBRIGATÓRIA: use `superpowers:subagent-driven-development`
> (recomendado) ou `superpowers:executing-plans` para executar tarefa a tarefa. Os passos usam
> checkbox (`- [ ]`) para rastreio.


> ✅ **Plano EXECUTADO — as caixas abaixo nunca foram marcadas (nota de 2026-08-15).** A fase está
> declarada entregue no [`README.md`](README.md) da feature, com os commits, e o banco confirma:
> `participantes` tem as colunas `cliente_id` e `papel`. Leia os passos como **registro do que foi
> feito**, não como trabalho pendente — checkbox vazio aqui não significa tarefa aberta.

**Goal:** Toda criação de participante passa a ter um cliente dono explícito, e as 4 portas de
entrada de CPF/CNPJ fazem a mesma pergunta com os mesmos rótulos.

**Architecture:** Uma classe `App\Support\VinculoParticipante` vira fonte única dos rótulos das 3
opções de vínculo e da resolução do dono padrão. Os 3 pontos de código que hoje gravam
`cliente_id` nulo passam a resolver o dono por ela; o formulário perde a opção "Não associar"; os
2 órfãos existentes são backfillados; e só no fim a coluna vira `NOT NULL`.

**Tech Stack:** PHP 8.3 / Laravel 12 / PostgreSQL / Pest / Pint (PSR-12) / Blade.

**Spec:** [`README.md`](README.md) §F1.

## Global Constraints

- **NUNCA criar migration nova** — editar a existente `2026_01_14_000001_create_participantes_table.php`. Delta em produção via ALTER manual.
- **`/var/www/html` no host é PRODUÇÃO.** Editar arquivo em `app/`, `resources/`, `config/`, `database/`, `public/js|css` é deploy ao vivo (bind-mount + OPcache `validate_timestamps=1`).
- **🔴 NUNCA `docker cp` PARA caminho montado.** `docker cp <DIR> <container>:<mount>` **APAGA o diretório no host** — foi assim que 583 arquivos de `tests/` sumiram em 2026-08-01.
- **`tests/` É bind-mount no `app-test`** (`/var/www/html/tests -> /var/www/html/tests`, verificado 2026-08-02). Editar no host **basta** — nunca copiar.
- **Testes rodam em `oficialdata-app-test-1`**, sempre como `www-data`.
- **Pint precisa de TMPDIR gravável:** `-e TMPDIR=/var/www/html/storage/framework/cache`.
- **Artisan em `oficialdata-app-1` sempre com `-u www-data`** (root polui `storage/framework/views` → 500). Adicionar `-e HOME=/tmp` para `tinker`.
- **Domínio em português, framework em inglês.** PSR-12 via Pint.
- **Nunca confiar no frontend** — toda regra vale no backend.
- **Design System DANFE:** nunca classe Tailwind de cor para background de badge; sempre `style="background-color: #hex"` inline.
- **Rota nova exige `php artisan route:cache`** em `oficialdata-app-1`. Este plano **não** cria rota.
- **NÃO commitar docs** (`docs/**`) — regra do projeto.

### Comandos de referência

```bash
# Testes — tests/ é montado, editar no host basta
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/<Arquivo>.php'

# Lint
docker exec -u www-data -e TMPDIR=/var/www/html/storage/framework/cache oficialdata-app-test-1 \
  sh -c './vendor/bin/pint <arquivos>'

# Consulta ao banco de produção (leitura)
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tinker --execute="..."
```

---

## Estrutura de arquivos

| Arquivo | Responsabilidade |
|---|---|
| `app/Support/VinculoParticipante.php` | **Criar.** Fonte única: os 3 valores de vínculo, seus rótulos, e `donoPadrao(User)`. Segue o padrão de `App\Support\ParticipanteOrigem`. |
| `app/Http/Controllers/Dashboard/MonitoramentoController.php` | Modificar `~454`: CNPJs avulsos passam a nascer com dono. |
| `app/Http/Controllers/Dashboard/XmlImportacaoController.php` | Modificar `~1385`: classificação de CNPJ do XML passa a gravar dono. |
| `app/Http/Controllers/Dashboard/ConsultaController.php` | Modificar `~2653`: `cliente_id` nulo cai no dono padrão. Modificar `~1243`: validação de `associacao` passa a vir de `VinculoParticipante::regraValidacao()`. |
| `app/Http/Controllers/Dashboard/ParticipanteController.php` | Modificar `store` (~123) e `update` (~306): `cliente_id` obrigatório. |
| `resources/views/autenticado/monitoramento/novo-participante.blade.php` | Modificar `~236-251`: remover "Não associar", rótulo único, empresa própria no topo. |
| `resources/views/autenticado/consulta/fontes.blade.php` | Modificar `~245-273`: rótulos vindos de `VinculoParticipante`. |
| `resources/views/autenticado/processos/index.blade.php` | Modificar `~593-597`: idem. |
| `database/migrations/2026_01_14_000001_create_participantes_table.php` | Modificar: `cliente_id` vira `NOT NULL`. |
| `app/Console/Commands/BackfillParticipantesSemDono.php` | **Criar.** Backfill dos órfãos, idempotente. |
| `tests/Feature/Identidade/PortasDeEntradaTest.php` | **Criar.** Cobre as 4 portas + backfill. |
| `tests/Unit/VinculoParticipanteTest.php` | **Criar.** Rótulos e dono padrão. |

**Ordem é obrigatória.** A Task 8 (`NOT NULL`) derruba a importação XML e a adição de CNPJ avulso
em produção se rodar antes das Tasks 2-4.

---

### Task 1: `VinculoParticipante` — fonte única de vínculo e rótulos

**Files:**
- Create: `app/Support/VinculoParticipante.php`
- Test: `tests/Unit/VinculoParticipanteTest.php`

**Interfaces:**
- Consumes: `App\Models\User::empresaPropria(): ?Cliente` (já existe, `app/Models/User.php:246`).
- Produces:
  - `VinculoParticipante::PROPRIA = 'propria'`, `::CLIENTE = 'cliente'`, `::NOVO_CLIENTE = 'novo_cliente'`
  - `VinculoParticipante::valores(): array<int,string>`
  - `VinculoParticipante::opcoes(): array<int,array{valor:string,titulo:string,ajuda:string}>`
  - `VinculoParticipante::tituloCampo(): string`
  - `VinculoParticipante::donoPadrao(User $user): ?int`
  - `VinculoParticipante::regraValidacao(): string`

- [ ] **Step 1: Escrever o teste que falha**

Criar `tests/Unit/VinculoParticipanteTest.php`:

```php
<?php

use App\Models\Cliente;
use App\Models\User;
use App\Support\VinculoParticipante;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('expõe os três vínculos na ordem em que as telas devem exibir', function () {
    expect(VinculoParticipante::valores())
        ->toBe(['propria', 'cliente', 'novo_cliente']);
});

it('cada opção tem título e ajuda preenchidos — tela sem texto vira caixa muda', function () {
    $opcoes = VinculoParticipante::opcoes();

    expect($opcoes)->toHaveCount(3);

    foreach ($opcoes as $opcao) {
        expect($opcao['valor'])->toBeIn(VinculoParticipante::valores())
            ->and(trim($opcao['titulo']))->not->toBe('')
            ->and(trim($opcao['ajuda']))->not->toBe('');
    }
});

it('a regra de validação aceita exatamente os três vínculos', function () {
    expect(VinculoParticipante::regraValidacao())
        ->toBe('in:propria,cliente,novo_cliente');
});

it('o dono padrão é a empresa própria do usuário', function () {
    $user = User::factory()->create();

    $empresa = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '44373108000600',
        'razao_social' => 'Minha empresa',
        'is_empresa_propria' => true,
    ]);

    expect(VinculoParticipante::donoPadrao($user))->toBe($empresa->id);
});

it('sem empresa própria o dono padrão é nulo, nunca um cliente qualquer', function () {
    $user = User::factory()->create();

    Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '97551165000193',
        'razao_social' => 'Cliente comum',
        'is_empresa_propria' => false,
    ]);

    expect(VinculoParticipante::donoPadrao($user))->toBeNull();
});
```

- [ ] **Step 2: Rodar e ver falhar**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Unit/VinculoParticipanteTest.php'
```

Esperado: FAIL com `Class "App\Support\VinculoParticipante" not found`.

- [ ] **Step 3: Implementar o mínimo**

Criar `app/Support/VinculoParticipante.php`:

```php
<?php

namespace App\Support;

use App\Models\User;

/**
 * Fonte única do vínculo de um participante com um cliente.
 *
 * Existe porque as quatro portas de entrada de CPF/CNPJ (form de participante, form de cliente,
 * modal de consulta e modal de processos) faziam a mesma pergunta com textos escritos à mão —
 * `/app/consultas` dizia "Só consultar (guardar no meu histórico)" e `/app/processos` dizia "Parte
 * relacionada à minha empresa" para o MESMO valor `propria`, semânticas opostas.
 *
 * Participante existe no CONTEXTO de um cliente; cliente existe no contexto do usuário (é o
 * `user_id`). Por isso só participante tem dono — ver docs/identidade/README.md.
 */
final class VinculoParticipante
{
    /** Participante da empresa do próprio usuário. */
    public const PROPRIA = 'propria';

    /** Participante de um cliente da carteira. */
    public const CLIENTE = 'cliente';

    /** O documento não é participante: vira Cliente. */
    public const NOVO_CLIENTE = 'novo_cliente';

    /**
     * @return array<int, string>
     */
    public static function valores(): array
    {
        return [self::PROPRIA, self::CLIENTE, self::NOVO_CLIENTE];
    }

    public static function tituloCampo(): string
    {
        return 'Como guardar este documento';
    }

    /**
     * @return array<int, array{valor: string, titulo: string, ajuda: string}>
     */
    public static function opcoes(): array
    {
        return [
            [
                'valor' => self::PROPRIA,
                'titulo' => 'Parte relacionada à minha empresa',
                'ajuda' => 'Fornecedor, cliente ou contraparte da sua própria empresa.',
            ],
            [
                'valor' => self::CLIENTE,
                'titulo' => 'Parte relacionada a um cliente meu',
                'ajuda' => 'Arquiva sob um cliente que você gerencia.',
            ],
            [
                'valor' => self::NOVO_CLIENTE,
                'titulo' => 'Cadastrar como Cliente',
                'ajuda' => 'Empresa ou pessoa que você passa a gerenciar na carteira.',
            ],
        ];
    }

    public static function regraValidacao(): string
    {
        return 'in:'.implode(',', self::valores());
    }

    /**
     * Dono padrão de um participante criado por decisão de CÓDIGO (importação, lote, automação),
     * onde não há usuário escolhendo. Nunca chuta um cliente qualquer: sem empresa própria,
     * devolve null e quem chamou decide se recusa.
     */
    public static function donoPadrao(User $user): ?int
    {
        return $user->empresaPropria()?->id;
    }
}
```

- [ ] **Step 4: Rodar e ver passar**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Unit/VinculoParticipanteTest.php'
```

Esperado: PASS, 5 testes.

- [ ] **Step 5: Lint e commit**

```bash
docker exec -u www-data -e TMPDIR=/var/www/html/storage/framework/cache oficialdata-app-test-1 \
  sh -c './vendor/bin/pint app/Support/VinculoParticipante.php tests/Unit/VinculoParticipanteTest.php'

git add app/Support/VinculoParticipante.php tests/Unit/VinculoParticipanteTest.php
git commit -m "feat(identidade): VinculoParticipante vira fonte única do vínculo e dos rótulos"
```

---

### Task 2: CNPJs avulsos do monitoramento nascem com dono

`MonitoramentoController` cria participante em lote a partir de CNPJs colados pelo usuário e **nem
passa `cliente_id`** — todo participante criado por ali nasce órfão. São contrapartes que o usuário
quer monitorar em nome da própria empresa.

**Files:**
- Modify: `app/Http/Controllers/Dashboard/MonitoramentoController.php:454`
- Test: `tests/Feature/Identidade/PortasDeEntradaTest.php` (criar)

**Interfaces:**
- Consumes: `VinculoParticipante::donoPadrao(User): ?int` (Task 1).

- [ ] **Step 1: Escrever o teste que falha**

Criar `tests/Feature/Identidade/PortasDeEntradaTest.php`:

```php
<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function usuarioComEmpresaPropria(): array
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

it('CNPJ avulso do monitoramento nasce vinculado à empresa própria, nunca órfão', function () {
    [$user, $empresa] = usuarioComEmpresaPropria();

    $this->actingAs($user)
        ->postJson(route('app.monitoramento.adicionar-cnpj'), ['cnpjs' => "97551165000193\n"])
        ->assertOk();

    $participante = Participante::where('user_id', $user->id)
        ->where('documento', '97551165000193')
        ->firstOrFail();

    expect($participante->cliente_id)->toBe($empresa->id);
});
```

- [ ] **Step 2: Rodar e ver falhar**

```bash
mkdir -p tests/Feature/Identidade
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/PortasDeEntradaTest.php'
```

Esperado: FAIL com `Failed asserting that null is identical to <id>`.

- [ ] **Step 3: Implementar o mínimo**

Em `MonitoramentoController.php`, antes do `try { DB::beginTransaction();` (perto da linha 433,
junto do `$documentosClientes`), resolver o dono uma vez só:

```php
$donoPadrao = \App\Support\VinculoParticipante::donoPadrao($user);

if ($donoPadrao === null) {
    return response()->json([
        'success' => false,
        'message' => 'Empresa própria não encontrada. Complete o cadastro da sua empresa antes de adicionar CNPJs.',
    ], Response::HTTP_UNPROCESSABLE_ENTITY);
}
```

E no `Participante::create` da linha ~454:

```php
Participante::create([
    'user_id' => $user->id,
    'cliente_id' => $donoPadrao,
    'documento' => $cnpj,
    'origem_tipo' => 'MANUAL',
]);
```

- [ ] **Step 4: Rodar e ver passar**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/PortasDeEntradaTest.php tests/Feature/Monitoramento'
```

Esperado: PASS. A suíte de monitoramento inteira roda junto para pegar regressão.

- [ ] **Step 5: Lint e commit**

```bash
docker exec -u www-data -e TMPDIR=/var/www/html/storage/framework/cache oficialdata-app-test-1 \
  sh -c './vendor/bin/pint app/Http/Controllers/Dashboard/MonitoramentoController.php'

git add app/Http/Controllers/Dashboard/MonitoramentoController.php tests/Feature/Identidade/PortasDeEntradaTest.php
git commit -m "fix(identidade): CNPJ avulso do monitoramento nasce com cliente dono"
```

---

### Task 3: Classificação de CNPJ do XML grava o dono

Na tela de classificação da importação XML o usuário escolhe, por CNPJ, `salvar_como:
participante|cliente`. Quando escolhe `participante`, `$clienteId` fica `null` e o
`updateOrCreate` (linha ~1385) não passa o campo — participante órfão.

O dono correto é o cliente da importação (`xml_importacoes.cliente_id`), porque a contraparte
apareceu nas notas daquele cliente. Quando a importação não tem cliente (lote multi-cliente), cai
na empresa própria.

**Files:**
- Modify: `app/Http/Controllers/Dashboard/XmlImportacaoController.php:1385`
- Test: `tests/Feature/Identidade/PortasDeEntradaTest.php`

**Interfaces:**
- Consumes: `VinculoParticipante::donoPadrao(User): ?int` (Task 1).

- [ ] **Step 1: Escrever o teste que falha**

Acrescentar ao mesmo arquivo de teste:

```php
it('CNPJ classificado como participante no XML herda o cliente da importação', function () {
    [$user, $empresa] = usuarioComEmpresaPropria();

    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11444777000161',
        'razao_social' => 'Cliente da importação',
    ]);

    $importacaoId = DB::table('xml_importacoes')->insertGetId([
        'user_id' => $user->id,
        'cliente_id' => $cliente->id,
        'tipo_documento' => 'NFE',
        'status' => 'concluido',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($user)
        ->postJson(route('app.importacao.xml.importacao.salvar-cnpjs', $importacaoId), [
            'cnpjs' => [[
                'cnpj' => '97551165000193',
                'salvar_como' => 'participante',
                'razao_social' => 'Contraparte',
            ]],
        ])
        ->assertOk();

    $participante = Participante::where('user_id', $user->id)
        ->where('documento', '97551165000193')
        ->firstOrFail();

    expect($participante->cliente_id)->toBe($cliente->id);
});

it('XML sem cliente na importação cai na empresa própria', function () {
    [$user, $empresa] = usuarioComEmpresaPropria();

    $importacaoId = DB::table('xml_importacoes')->insertGetId([
        'user_id' => $user->id,
        'cliente_id' => null,
        'tipo_documento' => 'NFE',
        'status' => 'concluido',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($user)
        ->postJson(route('app.importacao.xml.importacao.salvar-cnpjs', $importacaoId), [
            'cnpjs' => [[
                'cnpj' => '97551165000193',
                'salvar_como' => 'participante',
            ]],
        ])
        ->assertOk();

    expect(Participante::where('user_id', $user->id)->where('documento', '97551165000193')->value('cliente_id'))
        ->toBe($empresa->id);
});
```

Acrescentar `use Illuminate\Support\Facades\DB;` no topo do arquivo de teste.

- [ ] **Step 2: Rodar e ver falhar**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/PortasDeEntradaTest.php'
```

Esperado: FAIL nos dois casos novos, `null` no lugar do id esperado.

- [ ] **Step 3: Implementar o mínimo**

Em `XmlImportacaoController.php`, logo após o `$validated = $request->validate([...])` (linha
~1347), resolver o dono uma vez:

```php
$donoParticipante = $importacao->cliente_id
    ?? \App\Support\VinculoParticipante::donoPadrao($user);

if ($donoParticipante === null) {
    return response()->json([
        'success' => false,
        'error' => 'Empresa própria não encontrada. Complete o cadastro da sua empresa antes de classificar os CNPJs.',
    ], Response::HTTP_UNPROCESSABLE_ENTITY);
}
```

> Se a variável `$user` não estiver no escopo do método, usar `Auth::user()` — o `$userId` já é
> usado ali e vem do mesmo lugar.

No `Participante::updateOrCreate` da linha ~1385, adicionar ao array de atributos (o **segundo**
array, o de valores — não o de busca):

```php
'cliente_id' => $donoParticipante,
```

- [ ] **Step 4: Rodar e ver passar**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/PortasDeEntradaTest.php'
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest --filter=Xml'
```

Esperado: PASS nos dois, e a suíte de XML sem regressão.

- [ ] **Step 5: Lint e commit**

```bash
docker exec -u www-data -e TMPDIR=/var/www/html/storage/framework/cache oficialdata-app-test-1 \
  sh -c './vendor/bin/pint app/Http/Controllers/Dashboard/XmlImportacaoController.php'

git add app/Http/Controllers/Dashboard/XmlImportacaoController.php tests/Feature/Identidade/PortasDeEntradaTest.php
git commit -m "fix(identidade): CNPJ do XML classificado como participante herda o cliente da importação"
```

---

### Task 4: `ConsultaController` sem `cliente_id` cai no dono padrão

Em `ConsultaController` (linha ~2652) o `cliente_id` é opcional; quando não vem, o
`firstOrCreate` da linha ~2670 grava `null`.

**Files:**
- Modify: `app/Http/Controllers/Dashboard/ConsultaController.php:2652-2678`
- Test: `tests/Feature/Identidade/PortasDeEntradaTest.php`

**Interfaces:**
- Consumes: `VinculoParticipante::donoPadrao(User): ?int` (Task 1).

- [ ] **Step 1: Escrever o teste que falha**

O método é `ConsultaController::adicionarCnpj` (linha 2620), rota
`app.consulta.nova.adicionar-cnpj`. Acrescentar ao arquivo de teste:

```php
it('participante criado pela consulta sem cliente_id informado cai na empresa própria', function () {
    [$user, $empresa] = usuarioComEmpresaPropria();

    $this->actingAs($user)
        ->postJson(route('app.consulta.nova.adicionar-cnpj'), ['cnpj' => '97551165000193'])
        ->assertOk();

    expect(Participante::where('user_id', $user->id)->where('documento', '97551165000193')->value('cliente_id'))
        ->toBe($empresa->id);
});

it('cliente_id informado explicitamente vence o padrão', function () {
    [$user, $empresa] = usuarioComEmpresaPropria();

    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11444777000161',
        'razao_social' => 'Cliente escolhido',
    ]);

    $this->actingAs($user)
        ->postJson(route('app.consulta.nova.adicionar-cnpj'), [
            'cnpj' => '97551165000193',
            'cliente_id' => $cliente->id,
        ])
        ->assertOk();

    expect(Participante::where('user_id', $user->id)->where('documento', '97551165000193')->value('cliente_id'))
        ->toBe($cliente->id);
});
```

- [ ] **Step 2: Rodar e ver falhar**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/PortasDeEntradaTest.php'
```

Esperado: o primeiro caso FALHA (`null` no lugar do id da empresa própria); o segundo já passa.

- [ ] **Step 3: Implementar o mínimo**

Em `ConsultaController.php`, substituir a inicialização da linha ~2653:

```php
// Associação opcional a cliente existente
$clienteId = null;
```

por:

```php
// Associação a cliente. Sem escolha explícita, o dono é a empresa própria — participante
// nunca nasce órfão (docs/identidade/README.md §F1).
$clienteId = \App\Support\VinculoParticipante::donoPadrao($user);
```

O bloco `if ($clienteIdInput) { ... }` logo abaixo continua igual: quando o usuário informa um
cliente, ele sobrescreve o padrão; quando informa um cliente inválido, o 400 permanece.

- [ ] **Step 4: Rodar e ver passar**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/PortasDeEntradaTest.php'
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Consultas tests/Feature/Advocacia'
```

Esperado: PASS em tudo.

- [ ] **Step 5: Lint e commit**

```bash
docker exec -u www-data -e TMPDIR=/var/www/html/storage/framework/cache oficialdata-app-test-1 \
  sh -c './vendor/bin/pint app/Http/Controllers/Dashboard/ConsultaController.php'

git add app/Http/Controllers/Dashboard/ConsultaController.php tests/Feature/Identidade/PortasDeEntradaTest.php
git commit -m "fix(identidade): consulta sem cliente_id informado cai na empresa própria"
```

---

### Task 5: Backend do formulário exige `cliente_id`

**Files:**
- Modify: `app/Http/Controllers/Dashboard/ParticipanteController.php:123` (`store`) e `:306` (`update`)
- Test: `tests/Feature/Identidade/PortasDeEntradaTest.php`

**Interfaces:**
- Produces: `store`/`update` devolvem `422` com `errors.cliente_id` quando o campo falta.

- [ ] **Step 1: Escrever o teste que falha**

```php
it('o formulário recusa participante sem cliente dono', function () {
    [$user] = usuarioComEmpresaPropria();

    $this->actingAs($user)
        ->postJson(route('app.participante.novo.store'), [
            'tipo_documento' => 'PJ',
            'cnpj' => '97551165000193',
            'razao_social' => 'Contraparte',
        ])
        ->assertStatus(422)
        ->assertJsonPath('errors.cliente_id.0', 'Escolha onde guardar este documento.');

    expect(Participante::where('user_id', $user->id)->count())->toBe(0);
});

it('o formulário aceita quando o cliente dono é informado', function () {
    [$user, $empresa] = usuarioComEmpresaPropria();

    $this->actingAs($user)
        ->postJson(route('app.participante.novo.store'), [
            'tipo_documento' => 'PJ',
            'cnpj' => '97551165000193',
            'razao_social' => 'Contraparte',
            'cliente_id' => $empresa->id,
        ])
        ->assertOk();

    expect(Participante::where('user_id', $user->id)->value('cliente_id'))->toBe($empresa->id);
});
```

- [ ] **Step 2: Rodar e ver falhar**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/PortasDeEntradaTest.php'
```

Esperado: o primeiro caso FALHA com `200` no lugar de `422`.

- [ ] **Step 3: Implementar o mínimo**

Em `ParticipanteController::store` (linha ~123) e `::update` (linha ~306), trocar a regra:

```php
'cliente_id' => 'nullable|integer',
```

por:

```php
'cliente_id' => 'required|integer',
```

E no array de mensagens de cada um dos dois `validate` (o terceiro argumento, que já existe com
`razao_social.required` e `nome_fantasia.required`), acrescentar:

```php
'cliente_id.required' => 'Escolha onde guardar este documento.',
```

A checagem de posse que já existe logo abaixo (`Cliente::where('id', $clienteId)->where('user_id',
$user->id)`) continua valendo — ela agora nunca recebe `null`.

- [ ] **Step 4: Rodar e ver passar**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/PortasDeEntradaTest.php'
```

Esperado: PASS.

- [ ] **Step 5: Lint e commit**

```bash
docker exec -u www-data -e TMPDIR=/var/www/html/storage/framework/cache oficialdata-app-test-1 \
  sh -c './vendor/bin/pint app/Http/Controllers/Dashboard/ParticipanteController.php'

git add app/Http/Controllers/Dashboard/ParticipanteController.php tests/Feature/Identidade/PortasDeEntradaTest.php
git commit -m "fix(identidade): formulário de participante exige o cliente dono"
```

---

### Task 6: Formulário perde a escotilha "Não associar"

O campo sempre existiu. O que criava órfão era a primeira opção do select.

**Files:**
- Modify: `resources/views/autenticado/monitoramento/novo-participante.blade.php:235-251`
- Modify: `app/Http/Controllers/Dashboard/ParticipanteController.php:75` (ordenar clientes com a empresa própria no topo)
- Test: `tests/Feature/Identidade/PortasDeEntradaTest.php`

**Interfaces:**
- Consumes: `VinculoParticipante::tituloCampo(): string` (Task 1).

- [ ] **Step 1: Escrever o teste que falha**

```php
it('o formulário não oferece mais a opção de não associar', function () {
    [$user] = usuarioComEmpresaPropria();

    $this->actingAs($user)
        ->get(route('app.participante.novo'))
        ->assertOk()
        ->assertDontSee('Não associar')
        ->assertSee('Como guardar este documento');
});
```

- [ ] **Step 2: Rodar e ver falhar**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/PortasDeEntradaTest.php'
```

Esperado: FAIL — a página ainda contém "Não associar".

- [ ] **Step 3: Implementar o mínimo**

Em `novo-participante.blade.php`, substituir o bloco das linhas 235-251 por:

```blade
{{-- Cliente dono. Participante existe no CONTEXTO de um cliente — nunca órfão.
     A opção "Não associar" foi removida em F1: era por ali que saíam os órfãos.
     Sem pré-seleção de propósito: select pré-preenchido não é lido, e errar aqui
     arquiva dado pago no lugar errado. Ver docs/identidade/README.md §F1. --}}
<div>
    <label for="np_cliente_id" class="block text-sm font-medium text-gray-700 mb-1">
        {{ \App\Support\VinculoParticipante::tituloCampo() }}
        <span class="text-red-600">*</span>
    </label>
    <select
        id="np_cliente_id"
        name="cliente_id"
        required
        class="w-full px-3 py-2 border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400"
    >
        @php $clienteIdVal = old('cliente_id', $isEditing ? $participante->cliente_id : ''); @endphp
        <option value="">Selecione…</option>
        @foreach($clientes as $cliente)
            <option value="{{ $cliente->id }}" {{ $clienteIdVal == $cliente->id ? 'selected' : '' }}>
                {{ $cliente->razao_social ?? $cliente->nome }} ({{ $cliente->documento }}){{ $cliente->is_empresa_propria ? ' — minha empresa' : '' }}
            </option>
        @endforeach
    </select>
    <p class="mt-1 text-xs text-gray-500">
        Contraparte da sua empresa ou de um cliente que você gerencia.
    </p>
</div>
```

Em `ParticipanteController::create` (linha ~75), colocar a empresa própria no topo da lista:

```php
$clientes = Cliente::where('user_id', $userId)
    ->where('ativo', true)
    ->orderByDesc('is_empresa_propria')
    ->orderBy('razao_social')
    ->get();
```

Aplicar a mesma ordenação no método de edição, se ele montar `$clientes` separadamente (procurar
por `->where('ativo', true)` no arquivo).

- [ ] **Step 4: Rodar e ver passar**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/PortasDeEntradaTest.php'
```

Verificar que o Blade compila (memory: `@endif@if` colados e diretiva dentro de comentário quebram
o compile):

```bash
docker exec -u www-data oficialdata-app-1 php artisan view:clear
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tinker \
  --execute="echo strlen(view('autenticado.monitoramento.novo-participante', ['clientes'=>collect(), 'isEditing'=>false, 'participante'=>null])->render()) > 0 ? 'OK' : 'VAZIO';" 2>&1 | tail -3
```

> Se o render exigir mais variáveis, o teste HTTP do Step 1 já cobre — nesse caso basta ele passar.

- [ ] **Step 5: Commit**

```bash
git add resources/views/autenticado/monitoramento/novo-participante.blade.php \
        app/Http/Controllers/Dashboard/ParticipanteController.php \
        tests/Feature/Identidade/PortasDeEntradaTest.php
git commit -m "fix(identidade): formulário de participante perde a opção Não associar"
```

---

### Task 7: Rótulos únicos nos dois modais

Hoje `/app/consultas` e `/app/processos` chamam o **mesmo** endpoint com o **mesmo** valor
`propria` e mostram textos opostos: *"Só consultar (guardar no meu histórico)"* contra *"Parte
relacionada à minha empresa"*.

**Files:**
- Modify: `resources/views/autenticado/consulta/fontes.blade.php:245-273`
- Modify: `resources/views/autenticado/processos/index.blade.php:593-597`
- Test: `tests/Feature/Identidade/PortasDeEntradaTest.php`

**Interfaces:**
- Consumes: `VinculoParticipante::opcoes()`, `::tituloCampo()` (Task 1).

- [ ] **Step 1: Escrever o teste que falha**

```php
it('as duas telas mostram o mesmo rótulo para o mesmo vínculo', function () {
    [$user] = usuarioComEmpresaPropria();

    $titulo = collect(\App\Support\VinculoParticipante::opcoes())
        ->firstWhere('valor', 'propria')['titulo'];

    $this->actingAs($user)->get('/app/consultas')->assertOk()->assertSee($titulo);
    $this->actingAs($user)->get('/app/processos')->assertOk()->assertSee($titulo);
});
```

> Se `/app/consultas` ou `/app/processos` redirecionarem, usar o path real —
> `docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan route:list --path=processos`.

- [ ] **Step 2: Rodar e ver falhar**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/PortasDeEntradaTest.php'
```

Esperado: FAIL em pelo menos uma das duas telas.

- [ ] **Step 3: Implementar o mínimo**

Em `fontes.blade.php`, substituir o `<div id="alvo-assoc-opcoes">` (linhas ~244-273) por um laço.
O `value` de cada radio **não muda** — o JS (`consulta-fontes.js:1484`) compara contra `propria` e
`novo_cliente`, e o `<select id="alvo-assoc-cliente">` continua dentro da opção `cliente`:

```blade
<div id="alvo-assoc-opcoes" class="space-y-2">
    <p class="text-[11px] font-semibold text-gray-600">{{ \App\Support\VinculoParticipante::tituloCampo() }}</p>

    @foreach(\App\Support\VinculoParticipante::opcoes() as $opcao)
        <label class="flex items-start gap-2.5 rounded border border-gray-300 p-2.5 cursor-pointer hover:bg-gray-50">
            <input type="radio" name="alvo-assoc" value="{{ $opcao['valor'] }}" class="mt-0.5">
            <span class="min-w-0 flex-1">
                <span class="block text-[13px] font-semibold text-gray-900">{{ $opcao['titulo'] }}</span>
                <span class="block text-[11px] text-gray-500">{{ $opcao['ajuda'] }}</span>
                @if($opcao['valor'] === \App\Support\VinculoParticipante::CLIENTE)
                    <select id="alvo-assoc-cliente" class="mt-2 hidden w-full border border-gray-300 rounded text-[13px] px-2 py-1.5 focus:ring-1 focus:ring-gray-400 focus:outline-none">
                        <option value="">Selecione o cliente…</option>
                    </select>
                @endif
            </span>
        </label>
    @endforeach
</div>
```

Em `processos/index.blade.php`, substituir as 3 `<option>` hardcoded (linhas ~595-597) e o label
(linha ~589-592):

```blade
<label for="select-associacao-busca"
       class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">
    {{ \App\Support\VinculoParticipante::tituloCampo() }}
</label>
<select id="select-associacao-busca"
        class="w-full text-sm border border-gray-300 rounded py-2.5 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
    @foreach(\App\Support\VinculoParticipante::opcoes() as $opcao)
        <option value="{{ $opcao['valor'] }}">{{ $opcao['titulo'] }}</option>
    @endforeach
</select>
```

> **Atenção à ordem:** o select de processos hoje lista `novo_cliente` primeiro. Passar a usar
> `VinculoParticipante::opcoes()` torna `propria` a primeira — e, num `<select>` sem opção vazia, a
> primeira é a **pré-selecionada**. Acrescentar `<option value="">Selecione…</option>` como
> primeira opção e `required` no select, pelo mesmo motivo do formulário: pré-seleção silenciosa
> arquiva dado pago no lugar errado. Conferir em `public/js/processos.js:787` que
> `corpo.associacao = selAssoc.value` não é enviado com string vazia — se for, adicionar o guard
> no JS **e** manter a validação do backend (`resolverAlvo` já recusa sem associação).

- [ ] **Step 4: Rodar e ver passar**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/PortasDeEntradaTest.php tests/Feature/Monitoramento tests/Feature/Advocacia'
docker exec -u www-data oficialdata-app-1 php artisan view:clear
```

Esperado: PASS em tudo.

- [ ] **Step 5: Ligar a validação do backend à mesma fonte**

`ConsultaController::resolverAlvo` (linha ~1243) repete os três valores à mão:

```php
'associacao' => 'nullable|string|in:propria,cliente,novo_cliente',
```

Trocar por:

```php
'associacao' => 'nullable|string|'.\App\Support\VinculoParticipante::regraValidacao(),
```

É o consumidor de `regraValidacao()`: sem isto, acrescentar um vínculo no futuro exigiria lembrar
de editar a lista hardcoded, e o sintoma seria um 422 sem explicação.

Rodar a suíte que cobre o endpoint:

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Consultas/ResolverAlvoAvulsoTest.php'
```

Esperado: PASS, sem mudança de comportamento (a string gerada é idêntica à hardcoded).

- [ ] **Step 6: Commit**

```bash
docker exec -u www-data -e TMPDIR=/var/www/html/storage/framework/cache oficialdata-app-test-1 \
  sh -c './vendor/bin/pint app/Http/Controllers/Dashboard/ConsultaController.php'

git add resources/views/autenticado/consulta/fontes.blade.php \
        resources/views/autenticado/processos/index.blade.php \
        app/Http/Controllers/Dashboard/ConsultaController.php \
        tests/Feature/Identidade/PortasDeEntradaTest.php
git commit -m "fix(identidade): os dois modais de alvo passam a usar os mesmos rótulos"
```

---

### Task 8: Backfill, reatribuição na exclusão de cliente e `NOT NULL`

**Só rodar depois das Tasks 2-7.** Subir a trava antes derruba a importação XML e a adição de CNPJ
avulso em produção.

**Files:**
- Create: `app/Console/Commands/BackfillParticipantesSemDono.php`
- Modify: `database/migrations/2026_01_14_000001_create_participantes_table.php`
- Test: `tests/Feature/Identidade/PortasDeEntradaTest.php`

**Interfaces:**
- Consumes: `VinculoParticipante::donoPadrao(User): ?int` (Task 1).
- Produces: comando artisan `participantes:backfill-sem-dono`.

- [ ] **Step 1: Escrever o teste que falha**

```php
it('o backfill adota os órfãos na empresa própria e é idempotente', function () {
    [$user, $empresa] = usuarioComEmpresaPropria();

    $orfaoId = DB::table('participantes')->insertGetId([
        'user_id' => $user->id,
        'cliente_id' => null,
        'documento' => '97551165000193',
        'tipo_documento' => 'PJ',
        'razao_social' => 'Órfão',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $comDono = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $empresa->id,
        'documento' => '11444777000161',
        'tipo_documento' => 'PJ',
        'razao_social' => 'Já tem dono',
    ]);

    $this->artisan('participantes:backfill-sem-dono')->assertExitCode(0);

    expect(DB::table('participantes')->where('id', $orfaoId)->value('cliente_id'))->toBe($empresa->id)
        ->and($comDono->fresh()->cliente_id)->toBe($empresa->id);

    // Segunda passada não muda nada nem estoura.
    $this->artisan('participantes:backfill-sem-dono')->assertExitCode(0);

    expect(DB::table('participantes')->whereNull('cliente_id')->count())->toBe(0);
});
```

- [ ] **Step 2: Rodar e ver falhar**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/PortasDeEntradaTest.php'
```

Esperado: FAIL com `The command "participantes:backfill-sem-dono" does not exist.`

- [ ] **Step 3: Implementar o mínimo**

Criar `app/Console/Commands/BackfillParticipantesSemDono.php`:

```php
<?php

namespace App\Console\Commands;

use App\Models\Participante;
use App\Models\User;
use App\Support\VinculoParticipante;
use Illuminate\Console\Command;

/**
 * Adota os participantes que ficaram sem cliente dono antes de F1 fechar as portas.
 *
 * Idempotente: só toca linha com `cliente_id` nulo. Participante de usuário sem empresa própria é
 * REPORTADO, nunca chutado em um cliente qualquer — ver docs/identidade/README.md §F1.
 */
class BackfillParticipantesSemDono extends Command
{
    protected $signature = 'participantes:backfill-sem-dono {--dry-run : Apenas relata, não altera}';

    protected $description = 'Vincula à empresa própria os participantes sem cliente dono';

    public function handle(): int
    {
        $orfaos = Participante::whereNull('cliente_id')->get(['id', 'user_id', 'documento']);

        if ($orfaos->isEmpty()) {
            $this->info('Nenhum participante sem dono.');

            return self::SUCCESS;
        }

        $adotados = 0;
        $semEmpresa = [];

        foreach ($orfaos->groupBy('user_id') as $userId => $doUsuario) {
            $user = User::find($userId);
            $donoId = $user ? VinculoParticipante::donoPadrao($user) : null;

            if ($donoId === null) {
                foreach ($doUsuario as $p) {
                    $semEmpresa[] = "user {$userId} · participante {$p->id} · {$p->documento}";
                }

                continue;
            }

            if ($this->option('dry-run')) {
                $adotados += $doUsuario->count();

                continue;
            }

            $adotados += Participante::whereIn('id', $doUsuario->pluck('id'))
                ->update(['cliente_id' => $donoId]);
        }

        $this->info(($this->option('dry-run') ? '[dry-run] ' : '')."Adotados: {$adotados}");

        if ($semEmpresa !== []) {
            $this->warn('Sem empresa própria (não alterados):');
            foreach ($semEmpresa as $linha) {
                $this->warn("  {$linha}");
            }
        }

        return self::SUCCESS;
    }
}
```

- [ ] **Step 4: Rodar e ver passar**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/PortasDeEntradaTest.php'
```

Esperado: PASS.

- [ ] **Step 5: Rodar em produção, primeiro em dry-run**

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan participantes:backfill-sem-dono --dry-run
```

Esperado: `Adotados: 2` e nenhuma linha em "Sem empresa própria". **Se aparecer alguma**, parar e
reportar — significa que existe usuário sem empresa própria e o `NOT NULL` do Step 7 vai falhar.

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan participantes:backfill-sem-dono
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tinker \
  --execute="echo 'orfaos restantes: '.DB::table('participantes')->whereNull('cliente_id')->count();"
```

Esperado: `orfaos restantes: 0`.

- [ ] **Step 6: Escrever o teste que falha — excluir cliente reatribui, não órfã**

Hoje `ClienteController::destroy` (linha ~476) faz `$cliente->delete()` **sem tratar
participantes**: com a FK `set null` eles viram órfãos em silêncio — o defeito que o F1 existe para
matar. Decisão do Felipe (2026-08-03): reatribuir à empresa própria, com a proveniência VISÍVEL.

Acrescentar a `tests/Feature/Identidade/PortasDeEntradaTest.php`:

```php
it('excluir cliente reatribui os participantes dele à empresa própria, com a origem registrada', function () {
    [$user, $empresa] = usuarioComEmpresaPropria();

    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11444777000161',
        'razao_social' => 'Cliente que será excluído',
    ]);

    $participante = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $cliente->id,
        'documento' => '97551165000193',
        'tipo_documento' => 'PJ',
        'razao_social' => 'Contraparte',
    ]);

    $this->actingAs($user)
        ->deleteJson(route('app.cliente.destroy', $cliente->id))
        ->assertOk();

    $participante->refresh();

    expect($participante->cliente_id)->toBe($empresa->id)
        ->and(data_get($participante->origem_ref, 'reatribuicao.de_cliente_nome'))->toBe('Cliente que será excluído')
        ->and(data_get($participante->origem_ref, 'reatribuicao.motivo'))->toBe('cliente_excluido')
        ->and(data_get($participante->origem_ref, 'reatribuicao.em'))->not->toBeNull();
});

it('cliente sem empresa própria para acolher os participantes não é excluído', function () {
    $user = User::factory()->create();

    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11444777000161',
        'razao_social' => 'Cliente sem destino',
    ]);

    Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $cliente->id,
        'documento' => '97551165000193',
        'tipo_documento' => 'PJ',
        'razao_social' => 'Contraparte',
    ]);

    $this->actingAs($user)
        ->deleteJson(route('app.cliente.destroy', $cliente->id))
        ->assertStatus(422);

    expect(Cliente::whereKey($cliente->id)->exists())->toBeTrue();
});
```

Rodar e ver falhar:

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/PortasDeEntradaTest.php'
```

Esperado: o primeiro caso FALHA — `cliente_id` fica `null` (FK `set null`), não vira o id da
empresa própria.

- [ ] **Step 7: Implementar a reatribuição com proveniência**

Em `ClienteController::destroy`, dentro do `try`, ANTES de `$cliente->delete()`:

```php
$participantes = Participante::where('user_id', $user->id)
    ->where('cliente_id', $cliente->id)
    ->get();

if ($participantes->isNotEmpty()) {
    // Participante existe no CONTEXTO de um cliente: sem dono ele some das telas sem erro
    // nenhum. A empresa própria acolhe (docs/identidade/README.md §F1), e a proveniência fica
    // registrada — participante que troca de dono em silêncio aparece na empresa do usuário
    // sem que ele saiba de onde veio.
    $destino = VinculoParticipante::donoPadrao($user);

    if ($destino === null) {
        return response()->json([
            'success' => false,
            'message' => 'Este cliente tem participantes e não há empresa própria para acolhê-los. Complete o cadastro da sua empresa antes de excluir.',
        ], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    foreach ($participantes as $participante) {
        $participante->cliente_id = $destino;
        $participante->origem_ref = array_merge((array) $participante->origem_ref, [
            'reatribuicao' => [
                'motivo' => 'cliente_excluido',
                'de_cliente_id' => $cliente->id,
                'de_cliente_nome' => $cliente->razao_social ?? $cliente->nome,
                'em' => now()->toIso8601String(),
            ],
        ]);
        $participante->save();
    }
}
```

Confirmar que `App\Support\VinculoParticipante`, `App\Models\Participante` e
`Symfony\Component\HttpFoundation\Response` estão importados no topo do arquivo; adicionar o que
faltar.

Rodar e ver passar:

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Identidade/PortasDeEntradaTest.php'
```

- [ ] **Step 8: Mostrar a reatribuição na tela do participante**

O dado registrado no Step 7 precisa aparecer, senão o usuário segue sem saber de onde veio o
participante. Localizar a view do perfil/ficha do participante:

```bash
grep -rln "ParticipanteOrigem\|origem_ref" resources/views/autenticado/ | head
```

Na view que exibe a origem do participante, acrescentar um aviso quando
`data_get($participante->origem_ref, 'reatribuicao')` existir, no padrão visual já usado no arquivo:

```blade
@php $reatribuicao = data_get($participante->origem_ref, 'reatribuicao'); @endphp
@if($reatribuicao)
    <p class="text-[11px] text-gray-500 mt-1">
        Veio do cliente <strong>{{ $reatribuicao['de_cliente_nome'] }}</strong>, excluído em
        {{ \Carbon\Carbon::parse($reatribuicao['em'])->format('d/m/Y') }}.
    </p>
@endif
```

**Não invente classe Tailwind** — reuse as que já estão no arquivo. Se o padrão de exibição de
origem ali for um componente (`<x-...>`), siga o componente em vez de HTML solto.

Confirmar que a view compila:

```bash
docker exec -u www-data oficialdata-app-1 php artisan view:clear
```

E que a tela do participante ainda abre — se houver teste de smoke cobrindo essa rota, rode-o;
senão, acrescente uma asserção ao teste do Step 6 fazendo `GET` na ficha do participante
reatribuído e conferindo que o texto aparece.

- [ ] **Step 9: Editar a migration existente**

Em `database/migrations/2026_01_14_000001_create_participantes_table.php`, localizar `cliente_id`:

```php
// antes
$table->foreignId('cliente_id')->nullable()->constrained('clientes')->onDelete('set null');

// depois — participante existe no CONTEXTO de um cliente (docs/identidade/README.md §F1).
// `restrict` é REDE, não caminho: o destroy do ClienteController reatribui antes de apagar.
// `cascade` foi descartado (apagaria consultas, certidões, score e assinaturas pagas junto);
// `set null` vira contradição com NOT NULL.
$table->foreignId('cliente_id')->constrained('clientes')->onDelete('restrict');
```

- [ ] **Step 10: Aplicar o delta em produção**

Dois ALTERs. Conferir antes que não sobrou órfão (o Step 5 já rodou o backfill):

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tinker --execute="
echo 'orfaos: '.DB::table('participantes')->whereNull('cliente_id')->count();
echo ' | constraint atual: '.DB::selectOne(\"SELECT confdeltype FROM pg_constraint WHERE conname='participantes_cliente_id_foreign'\")->confdeltype;
"
```

Esperado: `orfaos: 0` e `confdeltype: n` (= set null).

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tinker --execute="
DB::statement('ALTER TABLE participantes ALTER COLUMN cliente_id SET NOT NULL');
DB::statement('ALTER TABLE participantes DROP CONSTRAINT participantes_cliente_id_foreign');
DB::statement('ALTER TABLE participantes ADD CONSTRAINT participantes_cliente_id_foreign FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE RESTRICT');
echo 'nullable? '.DB::selectOne(\"SELECT is_nullable FROM information_schema.columns WHERE table_name='participantes' AND column_name='cliente_id'\")->is_nullable;
echo ' | confdeltype: '.DB::selectOne(\"SELECT confdeltype FROM pg_constraint WHERE conname='participantes_cliente_id_foreign'\")->confdeltype;
"
```

Esperado: `nullable? NO` e `confdeltype: r` (= restrict).

> Se o nome da constraint diferir, descobrir com:
> `SELECT conname FROM pg_constraint WHERE conrelid='participantes'::regclass AND contype='f'`.

- [ ] **Step 11: Suíte completa e commit**

```bash
docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest'
docker exec -u www-data -e TMPDIR=/var/www/html/storage/framework/cache oficialdata-app-test-1 \
  sh -c './vendor/bin/pint app/Console/Commands/BackfillParticipantesSemDono.php app/Http/Controllers/Dashboard/ClienteController.php'
```

Commit nomeando explicitamente os arquivos tocados (nunca `-A`, `.` ou `-a`; nada de `docs/`):

```bash
git commit -m "feat(identidade): participante sempre tem dono — backfill, reatribuição na exclusão e NOT NULL"
```

---

## Fechamento

- [ ] Suíte completa verde: `docker exec -u www-data oficialdata-app-test-1 sh -c './vendor/bin/pest'`
- [ ] `docker exec -u www-data oficialdata-app-1 php artisan view:clear`
- [ ] Marcar os checkboxes de F1 em [`README.md`](README.md) e atualizar a linha em `docs/backlog.md`
- [ ] Verificação manual: criar participante pelo formulário sem escolher o dono (deve recusar);
      colar um CNPJ avulso no monitoramento e conferir que nasce sob a empresa própria; abrir os
      dois modais e conferir que o texto do vínculo `propria` é idêntico
- [ ] **Não commitar `docs/`**
