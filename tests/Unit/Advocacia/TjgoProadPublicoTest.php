<?php

use App\Services\Consultas\Tjgo\ProadPublicoTjgoParser;
use App\Services\Consultas\Tjgo\ProadPublicoTjgoTransporte;
use Illuminate\Support\Facades\Http;

function tjgoProadFixture(): string
{
    return file_get_contents(base_path('tests/Fixtures/TjgoProad/publico-arquivado.html'));
}

it('separa 21 andamentos datados do marco de arquivamento sem fabricar uma data', function () {
    $r = app(ProadPublicoTjgoParser::class)->parse(tjgoProadFixture(), '202402000485357');
    expect($r['status'])->toBe('confirmado')->and($r['assunto'])->toBe('PORTARIA (CGJ)')
        ->and($r['situacao_publicada'])->toBe('Arquivado')->and($r['andamentos'])->toHaveCount(21)
        ->and($r['marco_arquivamento_origem'])->toBe('Arquivado por SECRETARIA-EXECUTIVA DA CGJ.')
        ->and(array_sum(array_map(fn ($a) => count($a['documentos']), $r['andamentos'])))->toBe(25)
        ->and($r['originais_obtidos'])->toBeFalse()->and($r['integralidade_comprovada'])->toBeFalse();
});

it('mantém inconclusivo formulário, identidade divergente ou marcação incompleta', function ($tipo) {
    $html = match ($tipo) {
        'formulario' => '<form>consulta</form>',
        'cnj' => str_replace('202402000485357', '202402000485358', tjgoProadFixture()),
        'assunto' => str_replace('PORTARIA (CGJ)', '', tjgoProadFixture()),
        'data' => str_replace('2024-02-08 16:19:27.771', '2024-02-30 16:19:27.771', tjgoProadFixture()),
        'marco-sem-icone' => str_replace('fa fa-archive', 'fa fa-outro', tjgoProadFixture()),
        'link' => str_replace('ANEXO (2024-02-08', '<a href="privado">ANEXO</a> (2024-02-08', tjgoProadFixture()),
    };
    $r = app(ProadPublicoTjgoParser::class)->parse($html, '202402000485357');
    expect($r['status'])->toBe('inconclusivo')->and($r['andamentos'])->toBe([]);
})->with(['formulario', 'cnj', 'assunto', 'data', 'marco-sem-icone', 'link']);

it('consulta somente número administrativo com código vazio por GET direto sem custo', function () {
    config(['egresso.sobrepor' => '']);
    Http::preventStrayRequests();
    Http::fake(['*detalhesProcessoCodigoNumero*' => Http::response(tjgoProadFixture())]);
    $r = app(ProadPublicoTjgoTransporte::class)->consultar('202402000485357');
    expect($r['status'])->toBe('confirmado')->and($r['custo_provedor'])->toBe(0.0);
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r->method() === 'GET' && $r['numeroProcesso'] === '202402000485357' && $r['codigoAcesso'] === '');
});

it('não sai à rede com egresso bloqueado ou proxy pago', function ($saida) {
    config(['egresso.sobrepor' => 'tjgo_proad_publico='.$saida]);
    Http::preventStrayRequests();
    expect(app(ProadPublicoTjgoTransporte::class)->consultar('202402000485357')['status'])->toBe('inconclusivo');
    Http::assertNothingSent();
})->with(['bloqueado', 'residencial']);

it('recusa número CNJ e não transforma HTTP 403 em negativa', function () {
    config(['egresso.sobrepor' => '']);
    expect(fn () => app(ProadPublicoTjgoTransporte::class)->consultar('52552793320218090035'))->toThrow(InvalidArgumentException::class);
    Http::fake(['*' => Http::response('restrito', 403)]);
    $r = app(ProadPublicoTjgoTransporte::class)->consultar('202402000485357');
    expect($r['status'])->toBe('inconclusivo')->and($r['andamentos'])->toBe([]);
});
