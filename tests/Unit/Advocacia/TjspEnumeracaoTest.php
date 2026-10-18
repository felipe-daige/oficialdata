<?php

use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Esaj\EnumerarRelacaoTjsp;
use App\Services\Consultas\Providers\EsajProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Http::preventStrayRequests();
    Notification::fake();
});

function respostaRelacaoTjsp(int $pagina, int $total = 26, bool $repetir = false): RespostaProvider
{
    $itens = [];
    $inicio = $repetir ? 1 : ($pagina - 1) * 25 + 1;
    if ($pagina <= (int) ceil($total / 25)) {
        for ($n = $inicio; $n <= min($inicio + 24, $total); $n++) {
            $itens[] = ['processo' => str_pad((string) $n, 20, '0', STR_PAD_LEFT), 'codigo' => (string) $n, 'foro' => '1'];
        }
    }

    return new RespostaProvider($itens === [] ? 'nao_encontrado' : 'sucesso', 200, ['data' => [[
        'processos' => $itens, 'total_encontrado' => $total, 'paginas' => (int) ceil($total / 25),
    ]]], billable: false, price: 0.0);
}

it('retoma após orçamento e reconcilia duas passagens incluindo página além do fim', function () {
    $provider = Mockery::mock(EsajProvider::class);
    $pedidas = [];
    $provider->shouldReceive('consultar')->times(6)->andReturnUsing(function ($slug, $params) use (&$pedidas) {
        expect($params['acervo'])->toBe('cposgcr')->and($params['sem_custo'])->toBeTrue()
            ->and($params['somente_relacao'])->toBeTrue();
        $pedidas[] = $params['pagina'];

        return respostaRelacaoTjsp($params['pagina']);
    });
    $servico = new EnumerarRelacaoTjsp($provider);
    $salvos = [];
    $salvar = function ($estado) use (&$salvos) {
        $salvos[] = $estado;
    };
    $estado = $servico->executar('29979036000140', 'cposgcr', 1, checkpoint: $salvar);
    expect($estado['status'])->toBe('pendente')->and($estado['pagina'])->toBe(2);
    $estado = $servico->executar('29979036000140', 'cposgcr', 5, $estado, $salvar);
    expect($estado['status'])->toBe('concluida')->and($estado['numeros'])->toHaveCount(26)
        ->and($estado['cobertura_integral'])->toBeFalse()->and($estado['teto'])->toBeNull()
        ->and($pedidas)->toBe([1, 2, 3, 1, 2, 3])->and($salvos)->toHaveCount(6);
});

it('falha preserva cursor e não conclui; retomada consulta a mesma página', function () {
    $provider = Mockery::mock(EsajProvider::class);
    $provider->shouldReceive('consultar')->once()->andReturn(new RespostaProvider('retry', 503, []));
    $servico = new EnumerarRelacaoTjsp($provider);
    $estado = $servico->executar('29979036000140', 'cposg', 3);
    expect($estado['status'])->toBe('indisponivel')->and($estado['pagina'])->toBe(1)->and($estado['chamadas'])->toBe(1);
    $provider->shouldReceive('consultar')->once()->withArgs(fn ($slug, $params) => $params['pagina'] === 1)
        ->andReturn(respostaRelacaoTjsp(1));
    $estado = $servico->executar('29979036000140', 'cposg', 1, $estado);
    expect($estado['status'])->toBe('pendente')->and($estado['pagina'])->toBe(2);
});

it('não aceita checkpoint de outro documento ou acervo', function () {
    $servico = new EnumerarRelacaoTjsp(Mockery::mock(EsajProvider::class));
    $servico->executar('29979036000140', 'cposg', 1, ['versao' => 1, 'alvo' => 'outro']);
})->throws(InvalidArgumentException::class);

it('página repetida interrompe ciclo como parcial', function () {
    $provider = Mockery::mock(EsajProvider::class);
    $provider->shouldReceive('consultar')->twice()->andReturnUsing(fn ($slug, $params) => respostaRelacaoTjsp($params['pagina'], repetir: true));
    $estado = (new EnumerarRelacaoTjsp($provider))->executar('29979036000140', 'cposg', 10);
    expect($estado['status'])->toBe('parcial')->and($estado['problemas'])->toContain('pagina_repetida');
});

it('mudança de ordenação na segunda passagem impede conclusão estável', function () {
    $provider = Mockery::mock(EsajProvider::class);
    $chamadas = 0;
    $provider->shouldReceive('consultar')->times(4)->andReturnUsing(function ($slug, $params) use (&$chamadas) {
        $r = respostaRelacaoTjsp($params['pagina'], 2);
        if (++$chamadas === 3) {
            $raw = $r->raw;
            $raw['data'][0]['processos'] = array_reverse($raw['data'][0]['processos']);

            return new RespostaProvider('sucesso', 200, $raw);
        }

        return $r;
    });
    $estado = (new EnumerarRelacaoTjsp($provider))->executar('29979036000140', 'cposg', 4);
    expect($estado['status'])->toBe('parcial')->and($estado['problemas'])->toContain('relacao_instavel_entre_passagens');
});

it('documento não indexado em HTTP200 não avança nem prova negativo', function () {
    $provider = Mockery::mock(EsajProvider::class);
    $provider->shouldReceive('consultar')->once()->andReturn(new RespostaProvider('sucesso', 200, ['data' => [['documento_nao_indexado' => true]]]));
    $estado = (new EnumerarRelacaoTjsp($provider))->executar('00000000000191', 'cposg', 3);
    expect($estado['status'])->toBe('indisponivel')->and($estado['pagina'])->toBe(1)
        ->and($estado['motivo'])->toBe('documento_nao_indexado');
});

it('reconhece somente clamp explícito e idêntico à última página, conforme medição real USP', function () {
    $provider = Mockery::mock(EsajProvider::class);
    $provider->shouldReceive('consultar')->times(4)->andReturnUsing(function ($slug, $params) {
        $r = respostaRelacaoTjsp(1, 2);
        $raw = $r->raw;
        $raw['data'][0]['pagina_publicada'] = 1;

        return new RespostaProvider('sucesso', 200, $raw);
    });
    $estado = (new EnumerarRelacaoTjsp($provider))->executar('63025530000104', 'cposgcr', 4);
    expect($estado['status'])->toBe('concluida')->and($estado['fim_publicado'])->toBe('repete_ultima_pagina')
        ->and($estado['cobertura_integral'])->toBeFalse();
});

it('página além do fim com registros diferentes continua parcial', function () {
    $provider = Mockery::mock(EsajProvider::class);
    $provider->shouldReceive('consultar')->times(4)->andReturnUsing(function ($slug, $params) {
        $raw = respostaRelacaoTjsp(1, 2)->raw;
        $raw['data'][0]['pagina_publicada'] = 1;
        if ($params['pagina'] > 1) {
            $raw['data'][0]['processos'][0]['codigo'] = 'outro';
        }

        return new RespostaProvider('sucesso', 200, $raw);
    });
    $estado = (new EnumerarRelacaoTjsp($provider))->executar('63025530000104', 'cposgcr', 4);
    expect($estado['status'])->toBe('parcial')->and($estado['problemas'])->toContain('pagina_alem_do_fim_nao_vazia');
});

it('isola checkpoint do foro comprovado, retoma páginas e mantém ressalva de alcance', function () {
    $provider = Mockery::mock(EsajProvider::class);
    $provider->shouldReceive('consultar')->times(6)->withArgs(fn ($slug, $p) => $p['foro_relacao'] === 506)
        ->andReturnUsing(fn ($slug, $p) => respostaRelacaoTjsp($p['pagina']));
    $servico = new EnumerarRelacaoTjsp($provider);
    $estado = $servico->executar('29979036000140', 'cpopg', 1, foro: 506);
    expect($estado['pagina'])->toBe(2)->and($estado['foro'])->toBe(506);
    expect(fn () => $servico->executar('29979036000140', 'cpopg', 1, $estado))->toThrow(InvalidArgumentException::class);
    $estado = $servico->executar('29979036000140', 'cpopg', 5, $estado, foro: 506);
    expect($estado['status'])->toBe('concluida')->and($estado['numeros'])->toHaveCount(26)
        ->and($estado['cobertura_integral'])->toBeFalse()->and($estado['alcance'])->toBe('particao_por_foro')
        ->and($estado['ressalva'])->toContain('demais foros');
});

it('recusa partição ainda não comprovada antes de consultar', function (string $acervo, int $foro) {
    $provider = Mockery::mock(EsajProvider::class);
    $provider->shouldNotReceive('consultar');
    expect(fn () => (new EnumerarRelacaoTjsp($provider))->executar('29979036000140', $acervo, 1, foro: $foro))
        ->toThrow(InvalidArgumentException::class);
})->with([['cpopg', 53], ['cposg', 506], ['cpopg', 999]]);
