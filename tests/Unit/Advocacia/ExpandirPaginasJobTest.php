<?php

use App\Jobs\ExpandirPaginasJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\ThrottleProvider;
use App\Services\SaldoService;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.paginacao.preco_pagina_adicional', 0.50);
    config()->set('advocacia.paginacao.paginas_por_execucao', 8);
    config()->set('consultas.govbr', ['login_cpf' => '11111111111', 'login_senha' => 'teste']);

    // Throttle real dorme 1s por chamada — irrelevante para a lógica testada aqui.
    app()->bind(ThrottleProvider::class, fn () => new class extends ThrottleProvider
    {
        public function aguardar(string $provider): void {}
    });
});

/** Provider que devolve 1 processo por página, com o número derivado da página pedida. */
function providerDePaginas(array $falhasNasPaginas = []): void
{
    $fake = new class($falhasNasPaginas) implements ConsultaProvider
    {
        public function __construct(private array $falhas) {}

        public function nome(): string
        {
            return 'infosimples';
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            $pagina = (int) ($params['pagina'] ?? 1);

            if (in_array($pagina, $this->falhas, true)) {
                return new RespostaProvider('retry', 615, ['code' => 615], 'origem fora do ar');
            }

            return new RespostaProvider('sucesso', 200, ['data' => [[
                'processos' => [[
                    'processo' => "100000{$pagina}-11.2024.8.26.0100",
                    'classe' => 'Execução Fiscal',
                ]],
                'pagina_atual' => $pagina,
                'paginas' => 4,
            ]]]);
        }
    };

    app()->bind(ProviderResolver::class, fn () => new class($fake) extends ProviderResolver
    {
        public function __construct(private ConsultaProvider $fake) {}

        public function resolver(string $nome, ?\App\Services\Provedores\RegistroCustoProvedor $contextoTecnico = null): ConsultaProvider
        {
            return $this->fake;
        }
    });
}

/** Provider SIGEF: uma parcela identificável por página, sem chamada externa real. */
function providerDePaginasSigef(): void
{
    $fake = new class implements ConsultaProvider
    {
        public function nome(): string
        {
            return 'infosimples';
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            $pagina = (int) ($params['pagina'] ?? 1);

            return new RespostaProvider('sucesso', 200, ['data' => [[
                'resultados' => 94,
                'paginas' => 10,
                'paginas_retornadas' => 1,
                'parcelas' => [[
                    'codigo_parcela' => "uuid-{$pagina}",
                    'nome' => "Fazenda {$pagina}",
                    'pagina' => $pagina,
                ]],
            ]]]);
        }
    };

    app()->bind(ProviderResolver::class, fn () => new class($fake) extends ProviderResolver
    {
        public function __construct(private ConsultaProvider $fake) {}

        public function resolver(string $nome, ?\App\Services\Provedores\RegistroCustoProvedor $contextoTecnico = null): ConsultaProvider
        {
            return $this->fake;
        }
    });
}

function cenarioExpansao(User $user, array $paginas): array
{
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null, 'status' => 'processando',
        'total_participantes' => 1, 'creditos_cobrados' => count($paginas) * 0.5,
        'fontes_selecionadas' => ['tjsp_primeiro_grau'],
        'resultado_resumo' => ['modo' => 'expansao_paginas', 'paginas' => $paginas, 'paginas_concluidas' => 0],
    ]);

    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'status' => 'sucesso',
        'resultado_dados' => [
            '_alvo_contexto' => ['documento' => '02558157000162', 'tipo_pessoa' => 'PJ'],
            'tjsp_primeiro_grau' => [
                'status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 1,
                'registros' => [['processo' => '1000001-11.2024.8.26.0100', 'classe' => 'Execução Fiscal']],
                'pagina_atual' => 1, 'total_paginas' => 4, 'tem_mais_paginas' => true,
            ],
        ],
    ]);

    return [$lote, $resultado];
}

function cenarioExpansaoSigef(User $user): array
{
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null, 'status' => 'processando',
        'total_participantes' => 1, 'creditos_cobrados' => 2.0,
        'fontes_selecionadas' => ['sigef_parcelas'],
        'resultado_resumo' => ['modo' => 'expansao_paginas', 'paginas' => [2, 3, 4, 5], 'paginas_concluidas' => 0],
    ]);

    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'status' => 'sucesso',
        'resultado_dados' => [
            '_alvo_contexto' => ['documento' => '02558157000162', 'tipo_pessoa' => 'PJ'],
            'sigef_parcelas' => [
                'status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 94,
                'parcelas' => [['codigo_parcela' => 'uuid-1', 'nome' => 'Fazenda 1', 'pagina' => 1]],
                'pagina_atual' => 1, 'total_paginas' => 10, 'tem_mais_paginas' => true,
            ],
        ],
    ]);

    return [$lote, $resultado];
}

test('mescla as paginas no resultado original e fecha a relacao', function () {
    providerDePaginas();
    $user = User::factory()->create();
    [$lote, $resultado] = cenarioExpansao($user, [2, 3, 4]);

    (new ExpandirPaginasJob($lote->id, $resultado->id, 'tjsp_primeiro_grau', [2, 3, 4], $user->id, 0.5))
        ->handle(app(App\Services\Consultas\FonteRegistry::class), app(ProviderResolver::class), app(ThrottleProvider::class), app(SaldoService::class));

    $bloco = $resultado->fresh()->resultado_dados['tjsp_primeiro_grau'];

    expect($bloco['total_registros'])->toBe(4)
        ->and($bloco['registros'])->toHaveCount(4)
        ->and($bloco['paginas_coletadas'])->toBe([1, 2, 3, 4])
        // Relação completa: some o "pelo menos" e o aviso de páginas adicionais.
        ->and($bloco['tem_mais_paginas'])->toBeFalse()
        ->and($bloco['mensagem'])->toContain('relação completa')
        ->and($lote->fresh()->status)->toBe('concluido');
});

test('pagina ja coletada nao volta a ser buscada nem duplica registro', function () {
    providerDePaginas();
    $user = User::factory()->create();
    [$lote, $resultado] = cenarioExpansao($user, [2]);

    $job = new ExpandirPaginasJob($lote->id, $resultado->id, 'tjsp_primeiro_grau', [2], $user->id, 0.5);
    $job->handle(app(App\Services\Consultas\FonteRegistry::class), app(ProviderResolver::class), app(ThrottleProvider::class), app(SaldoService::class));
    // Re-execução acidental do worker (retry_after estourado): não pode gastar nem duplicar.
    $job->handle(app(App\Services\Consultas\FonteRegistry::class), app(ProviderResolver::class), app(ThrottleProvider::class), app(SaldoService::class));

    $bloco = $resultado->fresh()->resultado_dados['tjsp_primeiro_grau'];

    expect($bloco['registros'])->toHaveCount(2)
        ->and($bloco['paginas_coletadas'])->toBe([1, 2]);
});

test('SIGEF mescla parcelas por UUID e para no limite oficial de cinco paginas', function () {
    providerDePaginasSigef();
    $user = User::factory()->create();
    [$lote, $resultado] = cenarioExpansaoSigef($user);

    (new ExpandirPaginasJob($lote->id, $resultado->id, 'sigef_parcelas', [2, 3, 4, 5], $user->id, 0.5))
        ->handle(app(App\Services\Consultas\FonteRegistry::class), app(ProviderResolver::class), app(ThrottleProvider::class), app(SaldoService::class));

    $bloco = $resultado->fresh()->resultado_dados['sigef_parcelas'];

    expect($bloco['parcelas'])->toHaveCount(5)
        ->and(array_column($bloco['parcelas'], 'codigo_parcela'))->toBe(['uuid-1', 'uuid-2', 'uuid-3', 'uuid-4', 'uuid-5'])
        ->and($bloco['total_registros'])->toBe(94)
        ->and($bloco['total_recebidos'])->toBe(5)
        ->and($bloco['paginas_coletadas'])->toBe([1, 2, 3, 4, 5])
        // Ainda há páginas na origem, mas nenhuma acima da quinta pode ser vendida.
        ->and($bloco['tem_mais_paginas'])->toBeTrue()
        ->and($bloco['mensagem'])->toContain('API permite coletar somente as 5 primeiras páginas')
        ->and($lote->fresh()->status)->toBe('concluido');
});

test('pagina que a origem nao entrega e estornada, o resto permanece cobrado', function () {
    providerDePaginas(falhasNasPaginas: [3]);
    $user = User::factory()->create();
    app(SaldoService::class)->add($user, 10.0, 'manual_add', 'saldo de teste');
    [$lote, $resultado] = cenarioExpansao($user, [2, 3, 4]);

    (new ExpandirPaginasJob($lote->id, $resultado->id, 'tjsp_primeiro_grau', [2, 3, 4], $user->id, 0.5))
        ->handle(app(App\Services\Consultas\FonteRegistry::class), app(ProviderResolver::class), app(ThrottleProvider::class), app(SaldoService::class));

    $bloco = $resultado->fresh()->resultado_dados['tjsp_primeiro_grau'];

    expect($bloco['paginas_coletadas'])->toBe([1, 2, 4])
        ->and($bloco['tem_mais_paginas'])->toBeTrue()
        ->and($lote->fresh()->resultado_resumo['paginas_falhas'])->toBe(1)
        // R$ 0,50 de volta — só a página não entregue. `refresh()` porque o job creditou noutra
        // instância do User (getBalance lê o model em memória).
        ->and(app(SaldoService::class)->getBalance($user->refresh()))->toBe(10.5);
});

test('chunk maior que o teto por execucao re-despacha o restante', function () {
    Illuminate\Support\Facades\Queue::fake();
    config()->set('advocacia.paginacao.paginas_por_execucao', 2);
    providerDePaginas();

    $user = User::factory()->create();
    [$lote, $resultado] = cenarioExpansao($user, [2, 3, 4]);

    (new ExpandirPaginasJob($lote->id, $resultado->id, 'tjsp_primeiro_grau', [2, 3, 4], $user->id, 0.5))
        ->handle(app(App\Services\Consultas\FonteRegistry::class), app(ProviderResolver::class), app(ThrottleProvider::class), app(SaldoService::class));

    // Lote segue aberto: quem fecha é a última execução da cadeia.
    expect($lote->fresh()->status)->toBe('processando')
        ->and($lote->fresh()->resultado_resumo['paginas_concluidas'])->toBe(2);

    Illuminate\Support\Facades\Queue::assertPushed(
        ExpandirPaginasJob::class,
        fn (ExpandirPaginasJob $j) => $j->paginas === [4],
    );
});

test('pagina comprada entra no ACERVO, ligada ao mesmo alvo da consulta de origem', function () {
    // 🔴 Antes a expansão só mesclava a página no card da consulta: `/app/processos` e a tela da
    // busca (que leem o acervo) nunca mostravam o que o cliente pagou para ver.
    providerDePaginas();
    $user = User::factory()->create();
    $cliente = App\Models\Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'documento' => '02558157000162', 'razao_social' => 'Alvo']);
    [$lote, $resultado] = cenarioExpansao($user, [2, 3]);
    $resultado->update(['cliente_id' => $cliente->id]);

    (new ExpandirPaginasJob($lote->id, $resultado->id, 'tjsp_primeiro_grau', [2, 3], $user->id, 0.5))
        ->handle(app(App\Services\Consultas\FonteRegistry::class), app(ProviderResolver::class), app(ThrottleProvider::class), app(SaldoService::class));

    $numeros = App\Models\Processo::where('user_id', $user->id)->where('cliente_id', $cliente->id)
        ->pluck('numero_formatado')->sort()->values()->all();

    expect($numeros)->toBe(['1000002-11.2024.8.26.0100', '1000003-11.2024.8.26.0100']);
});

test('fonte LENTA tem teto próprio de páginas por execução — senão o worker morre no meio', function () {
    // TJGO: cada página = busca + 15 fichas + 15 "Responsáveis", ~45 s em faixas paralelas (eram
    // ~2 min em fila). O teto geral de 8 é pensado para páginas de ~1,5 s; o worker mata em 600 s.
    config()->set('advocacia.paginacao.paginas_por_execucao_por_fonte', ['tjsp_primeiro_grau' => 1]);
    Illuminate\Support\Facades\Bus::fake([ExpandirPaginasJob::class]);
    providerDePaginas();
    $user = User::factory()->create();
    [$lote, $resultado] = cenarioExpansao($user, [2, 3, 4]);

    (new ExpandirPaginasJob($lote->id, $resultado->id, 'tjsp_primeiro_grau', [2, 3, 4], $user->id, 0.5))
        ->handle(app(App\Services\Consultas\FonteRegistry::class), app(ProviderResolver::class), app(ThrottleProvider::class), app(SaldoService::class));

    expect($resultado->fresh()->resultado_dados['tjsp_primeiro_grau']['paginas_coletadas'] ?? [])->toBe([1, 2]);
    Illuminate\Support\Facades\Bus::assertDispatched(ExpandirPaginasJob::class, fn ($j) => $j->paginas === [3, 4]);
});

test('a expansão roda na fila `expansao`, abaixo das consultas — inclusive a fatia re-despachada', function () {
    // Compra de páginas é trabalho longo (TJGO ~30 s/página) e nunca pode atrasar a consulta de
    // outro cliente: os workers escutam `rpa,telegram,default,expansao`, nessa prioridade.
    Illuminate\Support\Facades\Bus::fake([ExpandirPaginasJob::class]);
    config()->set('advocacia.paginacao.paginas_por_execucao', 1);
    providerDePaginas();
    $user = User::factory()->create();
    [$lote, $resultado] = cenarioExpansao($user, [2, 3]);

    expect((new ExpandirPaginasJob($lote->id, $resultado->id, 'tjsp_primeiro_grau', [2, 3], $user->id, 0.5))->queue)
        ->toBe('expansao');

    (new ExpandirPaginasJob($lote->id, $resultado->id, 'tjsp_primeiro_grau', [2, 3], $user->id, 0.5))
        ->handle(app(App\Services\Consultas\FonteRegistry::class), app(ProviderResolver::class), app(ThrottleProvider::class), app(SaldoService::class));

    Illuminate\Support\Facades\Bus::assertDispatched(ExpandirPaginasJob::class, fn ($j) => $j->paginas === [3] && $j->queue === 'expansao');
});

test('orçamento de TEMPO esgotado re-despacha o resto antes de o worker matar o job', function () {
    // Pedido #3 (2026-10-07): o portal do e-SAJ segurou ~90 s por página, 8 páginas por execução
    // passaram dos 600 s do worker, o job morreu sem retentativa e o relatório ficou com 2 de 26.
    // Orçamento zero = depois da 1ª página o tempo já acabou.
    Illuminate\Support\Facades\Queue::fake();
    config()->set('advocacia.paginacao.segundos_por_execucao', 0);
    providerDePaginas();

    $user = User::factory()->create();
    [$lote, $resultado] = cenarioExpansao($user, [2, 3, 4]);

    (new ExpandirPaginasJob($lote->id, $resultado->id, 'tjsp_primeiro_grau', [2, 3, 4], $user->id, 0.5))
        ->handle(app(App\Services\Consultas\FonteRegistry::class), app(ProviderResolver::class), app(ThrottleProvider::class), app(SaldoService::class));

    expect($lote->fresh()->status)->toBe('processando')
        ->and($lote->fresh()->resultado_resumo['paginas_concluidas'])->toBe(1);

    Illuminate\Support\Facades\Queue::assertPushed(
        ExpandirPaginasJob::class,
        fn (ExpandirPaginasJob $j) => $j->paginas === [3, 4],
    );
});
