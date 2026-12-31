<?php

use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\EspecificacaoBuscaProcessualNacional;
use App\Services\Api\ResolvedorAlvoApi;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Matriz;
use App\Services\Consultas\ExecutarLoteAvulsoService;
use App\Services\Investigacao\DispararBuscaNacionalWeb;
use Illuminate\Http\Request;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

function svcBuscaNacional(array &$capturado, ConsultaLote $lote): DispararBuscaNacionalWeb
{
    $spec = Mockery::mock(EspecificacaoBuscaProcessualNacional::class);
    $spec->shouldReceive('slug')->andReturn('busca-processual-nacional');
    $spec->shouldReceive('chaveFonte')->andReturn(null);
    $spec->shouldReceive('fontesPara')->andReturn(['trt1', 'trt2']);

    $catalogo = Mockery::mock(CatalogoApisProprias::class);
    $catalogo->shouldReceive('porSlug')->andReturn($spec);

    $resolvedor = Mockery::mock(ResolvedorAlvoApi::class);
    $resolvedor->shouldReceive('clienteDoAlvo')->andReturn(10);
    $resolvedor->shouldReceive('alvoExistente')->andReturn(['tipo' => 'participante', 'id' => 7, 'nome' => 'Alvo']);
    $resolvedor->shouldReceive('resolverAlvo')->andReturn(['tipo' => 'participante', 'id' => 7, 'nome' => 'Alvo']);
    $alvo = ['tipo' => 'participante', 'id' => 7, 'documento' => '11144477735', 'tipo_pessoa' => 'PF'];
    $resolvedor->shouldReceive('montarAlvo')->andReturn($alvo);
    $resolvedor->shouldReceive('comNomeDoCadastro')->andReturnUsing(fn ($a) => $a);

    $chave = Matriz::chaveDe($alvo);
    $matrizReal = new Matriz(['trt1', 'trt2'], [$chave => ['alvo' => $alvo, 'aplicaveis' => ['trt1', 'trt2'], 'exclusoes' => []]], [$chave]);
    $matriz = Mockery::mock(AplicabilidadeMatriz::class);
    $matriz->shouldReceive('montar')->andReturn($matrizReal);

    $executor = Mockery::mock(ExecutarLoteAvulsoService::class);
    $executor->shouldReceive('executar')->andReturnUsing(function ($user, $m, $opcoes) use (&$capturado, $lote) {
        $capturado = $opcoes;

        return ['lote' => $lote, 'custo_total' => 0.0];
    });

    return new DispararBuscaNacionalWeb($catalogo, $matriz, $executor, $resolvedor);
}

it('recusa quando a busca volta a ser restrita, e exige o motivo em toda porta', function () {
    $comum = User::factory()->create(['is_admin' => false]);
    $cap = [];
    $svc = svcBuscaNacional($cap, ConsultaLote::create(['user_id' => $comum->id, 'status' => 'processando', 'total_participantes' => 1]));

    $pedir = fn (?string $motivo) => $svc->disparar($comum, Request::create('/', 'POST'), '11144477735', 'PF', null, $motivo);

    expect(fn () => $pedir(null))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class, 'Informe o motivo');
    config(['advocacia.fontes_liberacao_por_conta' => ['busca_processual_nacional']]);
    expect(fn () => $pedir('Diligência de localização.'))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class, 'indisponível');
    expect($cap)->toBe([]);
});

it('CNPJ dispensa o motivo e o lote não ganha base legal', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $cap = [];
    $svc = svcBuscaNacional($cap, ConsultaLote::create(['user_id' => $admin->id, 'status' => 'processando', 'total_participantes' => 1]));

    $svc->disparar($admin, Request::create('/', 'POST'), '11222333000181', 'PJ', null, '');

    expect($cap['busca_nacional'])->toBeTrue()->and($cap['finalidade_sensivel'])->toBeNull();
});

it('entrega ao executor com busca_nacional, fatias, finalidade e origem', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $lote = ConsultaLote::create(['user_id' => $admin->id, 'status' => 'processando', 'total_participantes' => 1]);
    $cap = [];
    $svc = svcBuscaNacional($cap, $lote);

    $retorno = $svc->disparar($admin, Request::create('/', 'POST'), '11144477735', 'PF', null, 'Diligência de localização.', 'investigacao');

    expect($retorno->id)->toBe($lote->id)
        ->and($cap['busca_nacional'])->toBeTrue()
        ->and($cap['finalidade_sensivel'])->toBe('Diligência de localização.')
        ->and($cap['origem'])->toBe('investigacao')
        ->and($cap['fatias'])->not->toBeEmpty()
        ->and($cap['modo'])->toBe('web');
});
