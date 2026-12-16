<?php

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\RelatorioPedido;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Relatorios\FiadorLocacao;
use App\Services\Relatorios\PedidoRelatorioImovel;
use App\Services\Relatorios\PrecoRelatorioInquilino;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Support\Consultas\ExigeDeposito;
use Illuminate\Support\Facades\Bus;
use Tests\Support\FiadorTeste;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * R4 com fiador, Task 1: entrada e preço (docs/produtos/relatorios/r4-inquilino.md). Sem chamada
 * paga: catálogo e fonte de matrícula são falsos, e o job não roda.
 */

beforeEach(function () {
    Bus::fake([GerarRelatorioJob::class]);
    config()->set('relatorios.inquilino.fiador.liberado_para', 'todos');
    config()->set('advocacia.fontes_exigem_deposito', []);
    FiadorTeste::catalogo();
    FiadorTeste::matricula();
});

if (! function_exists('fiadorDono')) {
    function fiadorDono(float $saldo = 500): User
    {
        return User::factory()->create(['is_admin' => true, 'credits' => $saldo]);
    }
}

it('fiador soma R$ 39 ao inquilino e o cartório sem desconto', function () {
    $fiador = app(FiadorLocacao::class)->normalizar(FiadorTeste::fiador(), FiadorTeste::INQUILINO, fiadorDono());
    $p = app(PrecoRelatorioInquilino::class)->precificar(fiadorDono(), 'PF', ['MS'], $fiador, FiadorTeste::EMOLUMENTO);

    expect($p['bruto'])->toBe(68.0)
        ->and($p['fiador_bruto'])->toBe(39.0)
        ->and($p['nosso'])->toBe(68.0)
        ->and($p['emolumentos'])->toBe(22.95)
        ->and($p['total'])->toBe(90.95);
});

it('o custo estimado do fiador soma o pior caso de quem a matrícula mostra, sem mudar o preço', function () {
    $fiador = app(FiadorLocacao::class)->normalizar(FiadorTeste::fiador(), FiadorTeste::INQUILINO, fiadorDono());
    $com = app(PrecoRelatorioInquilino::class)->precificar(fiadorDono(), 'PF', ['MS'], $fiador, FiadorTeste::EMOLUMENTO);
    config()->set('relatorios.imovel.pessoas_matricula_max', 0);
    config()->set('relatorios.imovel.processos_onus_max', 0);
    $sem = app(PrecoRelatorioInquilino::class)->precificar(fiadorDono(), 'PF', ['MS'], $fiador, FiadorTeste::EMOLUMENTO);
    $pessoa = App\Services\Relatorios\CustoRelatorio::somar(array_merge(...array_values(app(App\Services\Relatorios\ComposicaoImovel::class)->pessoa('compra', 'PF', 'MS'))));

    expect($pessoa)->toBeGreaterThan(0.0)
        ->and($com['custo_estimado'])->toBe(round($sem['custo_estimado'] + 3 * $pessoa + 5 * 0.30, 2))
        ->and($com['bruto'])->toBe($sem['bruto']);
});

it('sem fiador o preço do R4 não muda', function () {
    $p = app(PrecoRelatorioInquilino::class)->precificar(fiadorDono(), 'PF', ['MS']);

    expect($p['total'])->toBe(29.0)->and($p['nosso'])->toBe(29.0)
        ->and($p['emolumentos'])->toBe(0.0)->and($p['fiador_bruto'])->toBe(0.0);
});

it('desconto do plano não toca o emolumento do fiador', function () {
    $ent = Mockery::mock(App\Services\Entitlements\EntitlementService::class)->makePartial();
    $ent->shouldReceive('margemRelatorios')->andReturn(['tipo' => 'desconto', 'valor' => 30]);
    app()->instance(App\Services\Entitlements\EntitlementService::class, $ent);

    $fiador = app(FiadorLocacao::class)->normalizar(FiadorTeste::fiador(), FiadorTeste::INQUILINO, fiadorDono());
    $p = app(PrecoRelatorioInquilino::class)->precificar(fiadorDono(), 'PF', ['MS'], $fiador, FiadorTeste::EMOLUMENTO);

    expect($p['nosso'])->toBe(round(max(47.6, $p['custo_estimado']), 2))
        ->and($p['emolumentos'])->toBe(22.95)
        ->and($p['total'])->toBe(round($p['nosso'] + 22.95, 2));
});

it('recusa fiador inválido, igual ao inquilino, sem nome ou sem matrícula antes de cobrar', function (array $troca, string $mensagem) {
    $dono = fiadorDono();

    expect(fn () => app(RelatorioPedidoService::class)->abrir($dono, $dono, FiadorTeste::pedido(FiadorTeste::fiador($troca))))
        ->toThrow(RuntimeException::class, $mensagem);
    expect(RelatorioPedido::count())->toBe(0)
        ->and((float) $dono->fresh()->credits)->toBe(500.0);
})->with([
    'documento inválido' => [['documento' => '12345678900'], 'CPF/CNPJ do fiador inválido.'],
    'o próprio inquilino' => [['documento' => FiadorTeste::INQUILINO], 'O fiador não pode ser o próprio inquilino.'],
    'sem nome' => [['nome' => ' '], 'Informe o nome do fiador.'],
    'sem matrícula' => [['imovel' => ['matricula' => '']], 'Informe o número da matrícula do imóvel do fiador.'],
    'sem cartório' => [['imovel' => ['cartorio' => '']], 'Informe o número do cartório do imóvel do fiador.'],
    'sem município' => [['imovel' => ['municipio' => '']], 'Informe o município do imóvel do fiador.'],
    'UF inválida' => [['imovel' => ['uf' => 'XX']], 'Informe a UF do imóvel do fiador.'],
]);

it('portão fechado recusa o fiador antes de cobrar', function () {
    config()->set('relatorios.liberado_para', 'todos');
    config()->set('relatorios.inquilino.liberado_para', 'todos');
    config()->set('relatorios.inquilino.fiador.liberado_para', 'admin');
    $cliente = User::factory()->create(['credits' => 500]);

    expect(FiadorLocacao::liberadoPara($cliente))->toBeFalse()
        ->and(FiadorLocacao::liberadoPara(fiadorDono()))->toBeTrue()
        ->and(FiadorLocacao::habilitado())->toBeFalse();
    expect(fn () => app(RelatorioPedidoService::class)->abrir($cliente, $cliente, FiadorTeste::pedido(FiadorTeste::fiador())))
        ->toThrow(RuntimeException::class, 'O relatório com fiador ainda não está à venda.');
    expect(RelatorioPedido::count())->toBe(0)
        ->and((float) $cliente->fresh()->credits)->toBe(500.0);
});

it('cartório sem cotação ou venda bloqueada recusa antes do débito', function (?float $emolumento, ?string $bloqueio, array $exigem, string $mensagem) {
    FiadorTeste::matricula($emolumento, $bloqueio);
    config()->set('advocacia.fontes_exigem_deposito', $exigem);
    $dono = User::factory()->create(['credits' => 500]);
    config()->set('relatorios.liberado_para', 'todos');
    config()->set('relatorios.inquilino.liberado_para', 'todos');

    expect(fn () => app(RelatorioPedidoService::class)->abrir($dono, $dono, FiadorTeste::pedido(FiadorTeste::fiador())))
        ->toThrow(RuntimeException::class, $mensagem);
    expect(RelatorioPedido::count())->toBe(0)
        ->and((float) $dono->fresh()->credits)->toBe(500.0);
})->with([
    'sem cotação' => [null, null, [], PedidoRelatorioImovel::SEM_COTACAO],
    'matrícula já pedida' => [FiadorTeste::EMOLUMENTO, 'Esta matrícula já foi pedida nesta plataforma.', [], 'Esta matrícula já foi pedida nesta plataforma.'],
    'sem primeiro depósito' => [FiadorTeste::EMOLUMENTO, null, ['registradores_matricula'], ExigeDeposito::MOTIVO],
]);

it('pedido com fiador debita o total uma vez e guarda o fiador', function () {
    $dono = fiadorDono();

    $pedido = app(RelatorioPedidoService::class)->abrir($dono, $dono, FiadorTeste::pedido(FiadorTeste::fiador()));

    expect(data_get($pedido->composicao, 'opcoes.fiador.imovel.matricula'))->toBe('555')
        ->and(data_get($pedido->composicao, 'opcoes.fiador.documento'))->toBe(FiadorTeste::FIADOR)
        ->and(data_get($pedido->composicao, 'opcoes.fiador.tipo_pessoa'))->toBe('PF')
        ->and(data_get($pedido->composicao, 'opcoes.fiador.emolumento'))->toBe(22.95)
        ->and(data_get($pedido->composicao, 'preco.emolumentos'))->toBe(22.95)
        ->and((float) $pedido->preco_cobrado)->toBe(90.95)
        ->and((float) $dono->fresh()->credits)->toBe(409.05)
        ->and(SaldoTransacao::where('user_id', $dono->id)->latest('id')->value('description'))->toContain('fiador, matrícula 555, inclui emolumento R$ 22,95');
    Bus::assertDispatchedTimes(GerarRelatorioJob::class, 1);
});

it('segundo clique com outro fiador devolve o pedido aberto sem novo débito', function () {
    $dono = fiadorDono();
    $servico = app(RelatorioPedidoService::class);

    $primeiro = $servico->abrir($dono, $dono, FiadorTeste::pedido(FiadorTeste::fiador()));
    $segundo = $servico->abrir($dono, $dono, FiadorTeste::pedido(FiadorTeste::fiador(['documento' => FiadorTeste::CONJUGE, 'imovel' => ['matricula' => '999']])));

    expect($segundo->id)->toBe($primeiro->id)
        ->and(RelatorioPedido::count())->toBe(1)
        ->and(data_get($segundo->composicao, 'opcoes.fiador.imovel.matricula'))->toBe('555')
        ->and((float) $dono->fresh()->credits)->toBe(409.05);
    Bus::assertDispatchedTimes(GerarRelatorioJob::class, 1);
});

it('matrícula fora do catálogo recusa o fiador antes de cobrar', function () {
    FiadorTeste::catalogo(sem: ['registradores_matricula']);
    $admin = User::factory()->create(['is_admin' => true, 'credits' => 500]);

    expect(fn () => app(App\Services\Relatorios\RelatorioPedidoService::class)->abrir($admin, $admin, FiadorTeste::pedido(FiadorTeste::fiador())))
        ->toThrow(RuntimeException::class, App\Services\Relatorios\FiadorLocacao::INDISPONIVEL);
    expect(App\Models\RelatorioPedido::count())->toBe(0)->and((float) $admin->fresh()->credits)->toBe(500.0);
});
