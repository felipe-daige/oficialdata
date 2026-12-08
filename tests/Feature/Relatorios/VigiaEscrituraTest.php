<?php

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MatriculaLeitura;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use App\Services\Relatorios\ComposicaoImovel;
use App\Services\Relatorios\ExecutarRelatorioImovel;
use App\Services\Relatorios\PedidoRelatorioImovel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Bus;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * Vigia até a escritura: modo `vigia` do relatório do imóvel (spec local 2026-12-08-vigia-escritura-design.md).
 * Sem chamada paga: catálogo, fontes, leitor e lotes são falsos.
 */

require_once __DIR__.'/../../Support/RelatorioImovelHelpers.php';

if (! function_exists('vigiaMatricula')) {
    /** Matrícula falsa: cotada em `$emolumento`; `$bloqueios` é a sequência de `motivoVendaBloqueada`. */
    function vigiaMatricula(?float $emolumento = 30.00, array $bloqueios = [null]): RegistradoresMatriculaFonte
    {
        $fonte = Mockery::mock(RegistradoresMatriculaFonte::class);
        $fonte->shouldReceive('contextoPedido')->andReturn($emolumento === null ? [] : ['preco' => ['emolumento' => $emolumento]]);
        $fonte->shouldReceive('motivoVendaBloqueada')->andReturn(...$bloqueios);
        $original = app(FonteRegistry::class);
        $reg = Mockery::mock(FonteRegistry::class);
        $reg->shouldReceive('get')->andReturnUsing(fn ($c) => $c === 'registradores_matricula' ? $fonte : $original->get($c));
        app()->instance(FonteRegistry::class, $reg);

        return $fonte;
    }

    function vigiaDados(string $escrituraEm, array $sobrepor = []): array
    {
        return array_replace(r2Dados(['modo' => 'vigia', 'escritura_em' => $escrituraEm,
            'imovel' => ['matricula' => '48213', 'cartorio' => '4', 'municipio' => 'Belo Horizonte', 'uf' => 'MG']]), $sobrepor);
    }
}

if (! function_exists('vigiaLote')) {
    /** Lote fechado com um resultado: `$dados` = resultado_dados, por chave de fonte. */
    function vigiaLote(User $dono, array $dados, array $fontes = ['tjmg_eproc_primeiro_grau', 'trf6_eproc_processos', 'protestos']): int
    {
        $lote = ConsultaLote::create(['user_id' => $dono->id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1,
            'creditos_cobrados' => 0, 'tab_id' => 'vigia-'.uniqid(), 'fontes_selecionadas' => $fontes]);
        ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'status' => ConsultaResultado::STATUS_SUCESSO, 'resultado_dados' => $dados]);

        return $lote->id;
    }

    function vigiaRodadaDados(array $processos = [], array $protestos = [], bool $trfFora = false): array
    {
        return array_filter([
            'tjmg_eproc_primeiro_grau' => ['status' => 'sucesso', 'registros' => array_map(fn ($n) => ['processo' => $n, 'classe' => 'Execução', 'distribuicao' => '01/12/2026'], $processos)],
            'trf6_eproc_processos' => $trfFora ? null : ['status' => 'sucesso', 'registros' => []],
            'protestos' => ['status' => 'sucesso', 'registros' => $protestos],
        ]);
    }

    /** Pedido do vigia já pago, numa etapa; `$comp` sobrepõe a composição. */
    function vigiaPedido(User $dono, string $etapa, array $comp = [], string $status = RelatorioPedido::STATUS_PROCESSANDO): RelatorioPedido
    {
        return RelatorioPedido::create(['user_id' => $dono->id, 'tipo' => 'imovel', 'documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'finalidade' => 'x',
            'status' => $status, 'etapa' => $etapa, 'etapa_iniciada_em' => now(), 'preco_cobrado' => 109.00,
            'composicao' => array_replace_recursive(['preco' => ['emolumento' => 60.0, 'total' => 109.0], 'opcoes' => ['modo' => 'vigia', 'escritura_em' => '2026-12-28',
                'aviso' => ['telefone' => '67999844366'], 'matricula_vespera' => true, 'emolumento_vespera' => 30.0,
                'imovel' => ['matricula' => '48213', 'cartorio' => '4', 'municipio' => 'Belo Horizonte', 'uf' => 'MG'],
                'vendedores' => [['documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'nome' => 'MARIA DA SILVA', 'uf' => null]]]], $comp)]);
    }
}

const VIGIA_FONTES_MG = ['tjmg_eproc_primeiro_grau', 'tjmg_eproc_segundo_grau', 'trf6_eproc_processos', 'trf6_eproc_segundo_grau',
    'protestos', 'cndt', 'certidao_trf', 'registradores_matricula'];

it('vigia consulta só processos do TJ e da Justiça Federal da UF do imóvel e protestos', function () {
    r2Catalogo(VIGIA_FONTES_MG);
    $f = app(ComposicaoImovel::class)->pessoa('vigia', 'PF', 'MG');

    expect(array_keys($f))->toBe(['MG'])
        ->and($f['MG'])->toContain('protestos', 'tjmg_eproc_primeiro_grau', 'trf6_eproc_processos')
        ->and(array_values(array_intersect($f['MG'], ['cndt', 'certidao_trf', 'registradores_matricula'])))->toBe([]);
});

it('mapa do vigia acende só onde há matrícula, processos do TJ e protestos', function () {
    r2Catalogo(VIGIA_FONTES_MG);
    $c = app(ComposicaoImovel::class);
    expect($c->vigiaAcesa('MG'))->toBeTrue()
        ->and($c->mapaVigia()['MG'])->toBe(['acesa' => true]);

    r2Catalogo(array_values(array_diff(VIGIA_FONTES_MG, ['protestos'])));
    expect(app(ComposicaoImovel::class)->vigiaAcesa('MG'))->toBeFalse();
});

it('orça o vigia: 49 + 19 por vendedor extra + as duas matrículas', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    r2Catalogo(VIGIA_FONTES_MG);
    vigiaMatricula(30.00);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);

    $orc = app(PedidoRelatorioImovel::class)->orcar($dono, vigiaDados('2026-12-28', [
        'vendedores' => [['documento' => R2_CPF, 'nome' => 'MARIA DA SILVA'], ['documento' => R2_CPF2, 'nome' => 'JOSE DA SILVA']],
        'aviso' => ['telefone' => '(67) 99984-4366'],
    ]));

    expect($orc['preco']['nosso'])->toBe(68.0)
        ->and($orc['preco']['emolumento'])->toBe(60.0)
        ->and($orc['matricula_vespera'])->toBeTrue()
        ->and($orc['emolumento_vespera'])->toBe(30.0)
        ->and($orc['escritura_em'])->toBe('2026-12-28')
        ->and($orc['aviso'])->toBe(['telefone' => '67999844366']);
});

it('escritura a menos de 7 dias da véspera cobra uma matrícula só', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    r2Catalogo(VIGIA_FONTES_MG);
    vigiaMatricula(30.00);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);

    $orc = app(PedidoRelatorioImovel::class)->orcar($dono, vigiaDados('2026-12-13', ['aviso' => ['telefone' => '123']]));

    expect($orc['preco']['emolumento'])->toBe(30.0)
        ->and($orc['matricula_vespera'])->toBeFalse()
        ->and($orc['emolumento_vespera'])->toBe(0.0)
        ->and($orc['aviso'])->toBe(['telefone' => null]);
});

it('recusa data fora da janela e estado apagado, antes de qualquer débito', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    r2Catalogo(VIGIA_FONTES_MG);
    vigiaMatricula(30.00);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);
    $pedidos = app(PedidoRelatorioImovel::class);

    foreach (['2026-12-10', '2027-02-07', 'amanhã', null] as $data) {
        expect(fn () => $pedidos->abrir($dono, $dono, vigiaDados((string) $data)))
            ->toThrow(RuntimeException::class, 'A data da escritura precisa estar entre 11/12/2026 e 06/02/2027.');
    }
    $sp = vigiaDados('2026-12-28', ['imovel' => ['matricula' => '1', 'cartorio' => '1', 'municipio' => 'São Paulo', 'uf' => 'SP']]);
    expect(fn () => $pedidos->abrir($dono, $dono, $sp))->toThrow(RuntimeException::class, 'Ainda não vigiamos imóveis neste estado.');
    expect((float) $dono->fresh()->credits)->toBe(500.0)->and(RelatorioPedido::count())->toBe(0);
});

it('abre o vigia uma vez: mesmo imóvel, vendedor e modo devolvem o pedido aberto', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    Bus::fake([GerarRelatorioJob::class]);
    r2Catalogo(VIGIA_FONTES_MG);
    vigiaMatricula(30.00);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);
    $pedidos = app(PedidoRelatorioImovel::class);

    $a = $pedidos->abrir($dono, $dono, vigiaDados('2026-12-28', ['aviso' => ['telefone' => '67999844366']]));
    $b = $pedidos->abrir($dono, $dono, vigiaDados('2026-12-28'));

    expect($b->id)->toBe($a->id)
        ->and((float) $dono->fresh()->credits)->toBe(391.0)
        ->and($a->finalidade)->toBe(config('relatorios.imovel.finalidade_vigia'))
        ->and(data_get($a->composicao, 'opcoes'))->toMatchArray(['modo' => 'vigia', 'escritura_em' => '2026-12-28',
            'aviso' => ['telefone' => '67999844366'], 'matricula_vespera' => true, 'emolumento_vespera' => 30.0]);
    Bus::assertDispatchedTimes(GerarRelatorioJob::class, 1);
});

it('início: matrícula, leitura e rodada zero viram a base e o pedido fica vigiando', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:00'));
    r2Catalogo(VIGIA_FONTES_MG);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $leitura = MatriculaLeitura::create(['user_id' => $dono->id, 'account_id' => app(App\Services\Accounts\AccountService::class)->ensureForOwner($dono)->account_id, 'status' => MatriculaLeitura::STATUS_CONCLUIDA, 'arquivo_path' => 'x.pdf', 'arquivo_sha256' => str_repeat('a', 64),
        'leitura' => ['cadeia' => [['ato' => 'R-3']], 'onus_vigentes' => [], 'onus_cancelados' => []]]);
    $lote = vigiaLote($dono, vigiaRodadaDados(['5001234-56.2026.8.13.0024'], [['uf' => 'MG', 'cidade' => 'Belo Horizonte', 'data_protesto' => '2026-11-30', 'valor_protestado' => 100]], trfFora: true));
    $pedido = vigiaPedido($dono, RelatorioPedido::ETAPA_MONTAGEM, ['leitura_id' => $leitura->id,
        'pessoas' => [['papel' => 'vendedor', 'indice' => 0, 'nome' => 'MARIA DA SILVA', 'documento' => R2_CPF, 'tipo_pessoa' => 'PF',
            'fontes' => ['MG' => ['tjmg_eproc_primeiro_grau', 'trf6_eproc_processos', 'protestos']], 'lotes' => [$lote]]]]);

    app(ExecutarRelatorioImovel::class)->executar($pedido);

    $pedido->refresh();
    $v = (array) data_get($pedido->composicao, 'vigia');
    expect($pedido->status)->toBe(RelatorioPedido::STATUS_VIGIANDO)
        ->and($pedido->etapa)->toBe(RelatorioPedido::ETAPA_VIGIA)
        ->and($pedido->aberto())->toBeTrue()
        ->and(array_keys($v['base']['vendedores'][0]['processos']))->toBe(['50012345620268130024'])
        ->and($v['base']['vendedores'][0]['protestos'])->toHaveCount(1)
        ->and($v['base']['atos'])->toBe(['R-3' => 'transmissao'])
        ->and($v['vistos'])->toBe($v['base'])
        ->and($v['alertas'])->toBe([])
        ->and($v['rodadas'][0])->toMatchArray(['n' => 0, 'situacao' => 'base', 'nao_conferidas' => ['trf6_eproc_processos']])
        ->and($v['escritura_em'])->toBe('2026-12-28')
        ->and(CarbonImmutable::parse($v['vespera_em'])->setTimezone('America/Sao_Paulo')->format('Y-m-d H:i'))->toBe('2026-12-24 07:00')
        ->and(CarbonImmutable::parse($v['proxima_rodada'])->toDateString())->toBe('2026-12-15');
});

it('pedido vigiando segue com o vigia no job, e a falha do job não devolve o que já foi feito', function () {
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $pedido = vigiaPedido($dono, RelatorioPedido::ETAPA_VIGIA, ['vigia' => ['alertas' => []]], RelatorioPedido::STATUS_VIGIANDO);
    $vigia = Mockery::mock(App\Services\Relatorios\VigiaImovel::class);
    $vigia->shouldReceive('andar')->once();
    app()->instance(App\Services\Relatorios\VigiaImovel::class, $vigia);

    app()->call([new GerarRelatorioJob($pedido->id), 'handle']);
    (new GerarRelatorioJob($pedido->id))->failed(new RuntimeException('x'));

    expect($pedido->fresh()->status)->toBe(RelatorioPedido::STATUS_VIGIANDO)
        ->and((float) $dono->fresh()->credits)->toBe(0.0);
});
