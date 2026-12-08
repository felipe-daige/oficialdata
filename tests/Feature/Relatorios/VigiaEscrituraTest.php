<?php

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use App\Services\Relatorios\ComposicaoImovel;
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
