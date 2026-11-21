<?php

use App\Models\Processo;
use App\Models\User;
use App\Services\Monitoramento\CobrancaMonitoramento;
use App\Services\Monitoramento\PrecoMonitoramento;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Preço por VARREDURA — docs/produtos/monitoramento-processos/README.md §Cobrança.
 *
 * A escada de volume (R$ 15/14/13/12 por processo/mês) morreu em 2026-08-18. Os testes que a
 * cobriam foram substituídos pelos invariantes do modelo novo: projeção que segue a cadência real,
 * e nenhum débito sem verificação do outro lado.
 *
 * **Preço por USUÁRIO virou escada FIXA por plano em 2026-08-22** (3ª aplicação do padrão de
 * `preco_avulsa_infosimples`/`margem_onr_pct`) — `porVarreduraDe()` não lê mais `porVarredura()`
 * nem `desconto_pct`. Sem assinatura (Free) o piso é R$ 1,00, não mais o preço de tabela R$ 0,60.
 */
beforeEach(function () {
    // Motor de cobrança POR VERIFICAÇÃO: o Gratuito virou mensal em 2026-10-08 (ver o helper).
    gratuitoPorVerificacao();
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_primeiro_grau', 'tjsp_segundo_grau']);
    $this->user = User::factory()->create();
    // A pasta virou obrigatória: processo não nasce sem cliente/participante
    // (`ParteDoProcesso`). O helper dá um dono válido sem inflar a carteira — quem TESTA o
    // vínculo passa o id explícito.
    donoTeste($this->user->id);
    $this->precos = app(PrecoMonitoramento::class);
});

function monitorar(User $u, int $qtd, int $frequenciaDias = 1): void
{
    for ($i = 0; $i < $qtd; $i++) {
        Processo::create([
            'user_id' => $u->id,
            // Número CNJ sintético, único por índice. Os 7 primeiros dígitos carregam o índice e o
            // resto é fixo: a coluna é varchar(20), e o esquema antigo (índice nas duas pontas)
            // estourava o limite a partir do centésimo processo.
            'numero_cnj' => str_pad((string) $i, 7, '0', STR_PAD_LEFT).'1120268260099',
            'tribunal' => '8.26',
            'monitorado' => true,
            'frequencia_dias' => $frequenciaDias,
            // Sem isto o processo nunca é varrido — e, desde que a cobrança virou por varredura,
            // nunca é cobrado. `MonitorarProcessoService::ligar` sempre preenche esta data.
            'proxima_varredura_em' => now()->subMinute(),
        ]);
    }
}

test('o preco é R$ 1,00 (piso Free) por verificacao, igual para qualquer carteira', function () {
    monitorar($this->user, 1);
    expect($this->precos->porVarreduraDe($this->user))->toBe(1.00);

    // O ponto do teste: a carteira NÃO entra na conta. Quem reintroduzir escada de volume derruba
    // esta asserção, e é isso que ela existe para pegar.
    Processo::query()->delete();
    monitorar($this->user, 200);
    expect($this->precos->porVarreduraDe($this->user))->toBe(1.00);
});

test('a projecao mensal segue a frequencia real de cada processo', function () {
    // 30/1 = 30 verificações; 30/3 = 10. Multiplicar tudo pelo ritmo diário mostraria uma conta
    // que o cliente nunca vai pagar.
    monitorar($this->user, 2, frequenciaDias: 1);

    Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '99999991120268260099',
        'tribunal' => '8.26',
        'monitorado' => true,
        'frequencia_dias' => 3,
    ]);

    // (30 + 30 + 10) × 1,00 (piso Free — escada fixa por plano desde 2026-08-22)
    expect($this->precos->mensalEstimadoDe($this->user))->toBe(70.00);
});

test('a projecao de um processo arredonda as verificacoes para baixo', function () {
    // 30/7 = 4,28 → 4 verificações. Errar a favor do cliente é o lado seguro de uma estimativa
    // que ele lê ANTES de decidir.
    expect($this->precos->varredurasPorMes(7))->toBe(4)
        ->and($this->precos->mensalEstimadoPorProcesso($this->user, 7))->toBe(4.00)
        ->and($this->precos->mensalEstimadoPorProcesso($this->user, 1))->toBe(30.00);
});

test('frequencia nula ou zero cai no ritmo diario, nunca em divisao por zero', function () {
    expect($this->precos->varredurasPorMes(null))->toBe(30)
        ->and($this->precos->varredurasPorMes(0))->toBe(30);
});

test('carteira vazia projeta zero mas o preco unitario continua de pé', function () {
    expect($this->precos->mensalEstimadoDe($this->user))->toBe(0.00)
        ->and($this->precos->porVarreduraDe($this->user))->toBe(1.00);
});

test('o preco de tabela vem do config, mas o preco por usuario NAO segue mais ele', function () {
    // Desde 2026-08-22 `porVarreduraDe()` lê a escada fixa por plano (capability
    // `preco_varredura_processo`), não o config `por_varredura` — os dois divergem de propósito.
    config()->set('monitoramento_processos.preco.por_varredura', 0.85);

    expect($this->precos->porVarredura())->toBe(0.85)
        ->and($this->precos->porVarreduraDe($this->user))->toBe(1.00);
});

test('a varredura cobra por processo verificado, nao um mes adiantado', function () {
    monitorar($this->user, 10);
    app(SaldoService::class)->add($this->user, 500, 'manual_add');

    // O ConsultaProvider é uma interface sem binding default (o lote real escolhe entre
    // minhareceita e InfoSimples). Aqui só a cobrança importa — a varredura não deve sair.
    app()->instance(\App\Services\Consultas\Contracts\ConsultaProvider::class, new class implements \App\Services\Consultas\Contracts\ConsultaProvider
    {
        public function nome(): string
        {
            return 'fake';
        }

        public function consultar(string $slug, array $params): \App\Services\Consultas\Dto\RespostaProvider
        {
            return new \App\Services\Consultas\Dto\RespostaProvider('fatal', 500, []);
        }
    });

    $this->artisan('monitoramento:varrer-processos')->assertSuccessful();

    // 10 × preço unitário debitados, e os mesmos 10 × devolvidos: o provider não respondeu, e
    // varredura cobrada sem resposta é serviço não prestado. O líquido tem de fechar em zero,
    // qualquer que seja o preço unitário vigente.
    expect(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe(500.00);

    expect(\App\Models\SaldoTransacao::where('type', 'monitoramento_processo')->count())->toBe(10)
        ->and(\App\Models\SaldoTransacao::where('type', 'monitoramento_processo_refund')->count())->toBe(10);
});

test('job imediato e scheduler nao cobram duas vezes a mesma varredura', function () {
    monitorar($this->user, 1);
    app(SaldoService::class)->add($this->user, 100, 'manual_add');
    $processo = Processo::firstOrFail();
    $cobranca = app(CobrancaMonitoramento::class);

    $primeira = $cobranca->cobrarProcesso($processo);
    $segunda = $cobranca->cobrarProcesso($processo->fresh());

    // A reserva em `proxima_varredura_em` é o que trava o segundo: ele encontra data no futuro e
    // devolve AGENDADA, sem debitar e sem autorizar consulta.
    expect($primeira)->toBe(CobrancaMonitoramento::COBRADO)
        ->and($segunda)->toBe(CobrancaMonitoramento::AGENDADA)
        ->and(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe(99.00);
});

test('a tela anuncia o preco por tribunal, o gasto real e a projecao do ritmo atual', function () {
    monitorar($this->user, 8);

    // `Dinheiro::brl` e não a string crua: o painel passou a formatar por ele (NBSP entre "R$" e o
    // número, para o valor não quebrar linha), e comparar contra um espaço comum falharia por um
    // caractere invisível.
    $this->actingAs($this->user)->get('/app/processos')
        ->assertOk()
        // 🔴 O unitário saiu da faixa em 2026-09-02: com a escada por fonte não existe UM preço por
        // verificação, e imprimi-lo ao lado de uma projeção calculada por tribunal punha dois
        // números que se desmentem na mesma linha. Quem tem o preço certo agora é a cobertura.
        ->assertSee('preço por tribunal')
        ->assertSee(\App\Support\Dinheiro::brl(1.00), false)
        // 8 processos diários × 30 × 1,00 (piso Free) — marcado como estimativa, nunca como fatura.
        ->assertSee(\App\Support\Dinheiro::brl(240))
        ->assertSee('no ritmo atual')
        // O que JÁ saiu do caixa, ao lado da projeção: a pergunta "quanto estou pagando" não tinha
        // resposta na tela, só "quanto deve custar".
        ->assertSee('Monitoramento em 30 dias')
        // A escada de volume não pode voltar pela porta da copy.
        ->assertDontSee('para o preço cair');
});

// ── Preço fixo por plano (escada de 2026-08-22, substitui desconto_pct) ────────

function assinarTier(User $user, string $codigo): void
{
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    App\Models\AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', $codigo)->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);
    // 🔴 O seeder acima restaura `preco_mensal_processo` em TODA a escada (2026-10-31). Este
    // arquivo prova o caminho por VERIFICAÇÃO, então a mensalidade volta a sair daqui — senão o
    // processo dentro da cota do plano sai R$ 0 e nenhuma asserção de preço unitário se sustenta.
    gratuitoPorVerificacao();
}

/**
 * Tira a cota de processos inclusos do plano assinado.
 *
 * A cota entrou em 2026-10-31 (5/15/40/100) e dentro dela a verificação sai R$ 0 — correto para o
 * produto, e fatal para um teste de PREÇO que monitora um processo só: ele mediria o incluso. Quem
 * exercita a cota é `MensalidadePorProcessoTest`; aqui o alvo é sempre o excedente.
 */
function semCotaDeProcessos(): void
{
    $plano = \App\Models\SubscriptionPlan::whereIn('id', \App\Models\AccountSubscription::pluck('subscription_plan_id'))->get();

    foreach ($plano as $p) {
        $p->update(['capabilities' => array_replace((array) $p->capabilities, ['processos_monitorados_inclusos' => 0])]);
    }
}

test('o plano assinado tem preco fixo por verificacao, nao mais um desconto sobre a tabela', function () {
    assinarTier($this->user, 'profissional'); // R$ 0,80 por verificação
    monitorar($this->user, 10);

    // Tabela crua continua intacta em 0,60; o preço DESTE usuário vem da escada fixa (0,80), não
    // mais de 0,60 × fator de desconto. O tier é o Profissional porque `escritorio` desceu para
    // R$ 0,60 na renomeação dos planos — o comentário antigo ("escritorio = Equipe → R$0,80")
    // descrevia a escada anterior e deixava esta asserção vermelha.
    expect($this->precos->porVarredura())->toBe(0.60)
        ->and($this->precos->porVarreduraDe($this->user))->toBe(0.80);
});

test('a cobranca debita o preco fixo do plano, sem desconto por cima', function () {
    // Plano fora da lista AO CUSTO: continua no preço fixo da capability (R$ 0,80), que é o ponto
    // deste teste — o desconto do tier não entra por cima dele.
    assinarTier($this->user, 'profissional'); // R$ 0,80 por verificação
    semCotaDeProcessos();
    monitorar($this->user, 1);
    app(SaldoService::class)->add($this->user, 100, 'manual_add');

    expect(app(CobrancaMonitoramento::class)->cobrarProcesso(Processo::firstOrFail()))
        ->toBe(CobrancaMonitoramento::COBRADO);

    expect(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe(99.20);
});

test('no Corporativo a cobranca debita o CUSTO da fonte, nao o preco fixo', function () {
    assinarTier($this->user, 'enterprise'); // codigo enterprise = Corporativo, AO CUSTO
    semCotaDeProcessos();
    monitorar($this->user, 1);
    app(SaldoService::class)->add($this->user, 100, 'manual_add');

    expect(app(CobrancaMonitoramento::class)->cobrarProcesso(Processo::firstOrFail()))
        ->toBe(CobrancaMonitoramento::COBRADO);

    // R$ 0,20, o `header.price` medido desta fonte — não os R$ 0,40 da capability. É a mesma conta
    // que a vigilância da parte faz para o mesmo tribunal: um preço só, medido, nos dois produtos.
    expect(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe(99.80);
});

test('sem custo medido o Corporativo volta ao preco fixo, nunca a zero', function () {
    config(['advocacia.custo_provedor' => []]);
    assinarTier($this->user, 'enterprise');
    semCotaDeProcessos();

    // 🔴 O invariante é "custo desconhecido cai no PREÇO FIXO do plano", nunca em R$ 0 por
    // acidente. Provar isso exige um fixo diferente de zero, e o Corporativo declara
    // `preco_varredura_processo => 0.00` de propósito (ele paga ao custo, e no robô próprio o custo
    // é zero). Com o fixo real do plano o teste media 0 contra 0 e passaria mesmo se o fallback
    // tivesse sido removido — vermelho que não era regressão. R$ 0,40 é o fixo do Comercial.
    App\Models\SubscriptionPlan::where('codigo', 'enterprise')->first()
        ->update(['capabilities' => array_replace(
            (array) App\Models\SubscriptionPlan::where('codigo', 'enterprise')->first()->capabilities,
            ['preco_varredura_processo' => 0.40],
        )]);

    monitorar($this->user, 1);
    app(SaldoService::class)->add($this->user, 100, 'manual_add');

    expect(app(CobrancaMonitoramento::class)->cobrarProcesso(Processo::firstOrFail()))
        ->toBe(CobrancaMonitoramento::COBRADO);

    expect(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe(99.60);
});

test('sem assinatura o preco é o piso da escada fixa (R$1,00), diferente do preco de tabela', function () {
    monitorar($this->user, 1);

    // Free cai no default de `EntitlementService::precoVarreduraProcesso()` (R$1,00) — que desde
    // 2026-08-22 NÃO é mais igual ao preço de tabela (`porVarredura()`, R$0,60). Os dois eixos
    // divergem de propósito: o de tabela é só referência.
    expect($this->precos->porVarredura())->toBe(0.60)
        ->and($this->precos->porVarreduraDe($this->user))->toBe(1.00);
});
