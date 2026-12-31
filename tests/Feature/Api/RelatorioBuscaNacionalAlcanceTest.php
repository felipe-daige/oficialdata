<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Api\BuscaNacional\AlcanceBuscaNacional;
use App\Services\Monitoramento\ComposicaoVarreduraJudicial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * Alcance da busca nacional (25/11/2026): o que a busca NÃO alcança. "Em 44 tribunais não há processo"
 * incluía tribunais com parte do acervo fora da busca (TJRJ DCP, TJSP eproc).
 */
function loteAlcanceBusca(array $fontes, array $dados = []): ConsultaLote
{
    $owner = User::factory()->create();
    $p = Participante::firstOrCreate(['user_id' => $owner->id, 'documento' => '19131243000197'],
        ['cliente_id' => donoTeste($owner->id), 'tipo_documento' => 'PJ', 'razao_social' => 'ALVO ALCANCE']);
    $lote = ConsultaLote::create(['user_id' => $owner->id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1,
        'creditos_cobrados' => 0, 'tab_id' => (string) Str::uuid(), 'fontes_selecionadas' => $fontes, 'origem' => 'consulta',
        'resultado_resumo' => ['api_slug' => 'busca-processual-nacional', 'busca_nacional' => [
            'documento' => '19131243000197', 'fontes' => $fontes, 'precos' => [], 'fatias' => 1]]]);
    ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'participante_id' => $p->id, 'consultado_em' => now(),
        'resultado_dados' => $dados + ['tjsc_eproc_primeiro_grau' => ['status' => 'Negativa', 'total_registros' => 0, 'registros' => []]]]);

    return $lote->refresh();
}

function composicaoAlcanceFalsa(array $pendencias, array $fontes = [], array $fora = []): void
{
    config(['api.busca_nacional.fontes_fora' => $fora]);
    $falsa = Mockery::mock(ComposicaoVarreduraJudicial::class);
    $falsa->shouldReceive('paraPessoa')->andReturn(['tipo_pessoa' => 'PJ', 'fontes' => $fontes, 'cobertura' => [], 'pendencias' => $pendencias]);
    app()->instance(ComposicaoVarreduraJudicial::class, $falsa);
}

it('lista o sistema que a busca não pesquisou e diz por quê', function () {
    composicaoAlcanceFalsa([
        ['chave' => 'tjsp_eproc_distribuicao', 'motivo' => 'prova_pendente'],
        ['chave' => 'tjrj_dcp_processos', 'motivo' => 'sem_descoberta_documental'],
    ]);

    $lacunas = app(AlcanceBuscaNacional::class)->lacunas(loteAlcanceBusca(['tjsp_esaj_primeiro_grau', 'tjsc_eproc_primeiro_grau']));

    expect(array_column($lacunas, 'sigla'))->toBe(['TJRJ', 'TJSP'])
        ->and($lacunas[0]['sistema'])->toContain('DCP')
        ->and($lacunas[0]['motivo'])->toContain('número do processo')
        ->and($lacunas[1]['sistema'])->toBe('eproc');
});

it('não acusa lacuna onde o mesmo sistema do tribunal rodou, nem TRT, CNJ ou caminho pago', function () {
    composicaoAlcanceFalsa([
        ['chave' => 'tjrj_eproc_processos', 'motivo' => 'prova_pendente'],
        ['chave' => 'trt2_pje_consulta_api_primeiro_grau', 'motivo' => 'sem_descoberta_documental'],
        ['chave' => 'pdpj_processos_tjsp', 'motivo' => 'prova_pendente'],
        ['chave' => 'tjsp_primeiro_grau', 'motivo' => 'prova_pendente'],
        ['chave' => 'tjms_esaj_primeiro_grau', 'motivo' => 'prova_pendente'],
    ]);

    $lacunas = app(AlcanceBuscaNacional::class)->lacunas(loteAlcanceBusca(['tjrj_eproc_primeiro_grau', 'tjms_esaj_segundo_grau']));

    expect($lacunas)->toHaveCount(1)
        ->and($lacunas[0]['sigla'])->toBe('TJMS')
        ->and($lacunas[0]['grau'])->toBe(1);
});

it('diz quando a base nacional do CNJ cobriu o tribunal', function () {
    composicaoAlcanceFalsa([['chave' => 'tjrs_eproc_primeiro_grau', 'motivo' => 'prova_pendente']]);

    $lacunas = app(AlcanceBuscaNacional::class)->lacunas(loteAlcanceBusca(['pdpj_processos_tjrs', 'tjsc_eproc_primeiro_grau']));

    expect($lacunas[0]['cnj'])->toBeTrue();
});

it('tribunal tirado da busca até ser consertado entra como desligado', function () {
    composicaoAlcanceFalsa([], [], ['tjpr_projudi_primeiro_grau']);

    $lacunas = app(AlcanceBuscaNacional::class)->lacunas(loteAlcanceBusca(['tjpr_eproc_primeiro_grau']));

    expect($lacunas)->toHaveCount(1)
        ->and($lacunas[0]['sistema'])->toBe('Projudi')
        ->and($lacunas[0]['motivo'])->toContain('desligada');
});
