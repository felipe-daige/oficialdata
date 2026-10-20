<?php

use App\Models\FonteChamada;
use App\Models\IntegracaoStatus;
use App\Services\Consultas\Saude\PainelFontesProprias;
use App\Services\Consultas\Saude\ProvaDeVida;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * Uma linha por fonte própria com a melhor prova de vida grátis que já existe
 * (docs/plataforma/camada-consultas/monitor-fontes-proprias.md, etapa 1).
 */
beforeEach(function () {
    Cache::flush();
    Storage::fake('local');
    config([
        'rpa.vigilancia.raiz_app' => Storage::disk('local')->path('raiz-app'),
        'consultas.certificado_a1.caminho' => '', 'consultas.certificado_a1.senha' => '',
    ]);
    $this->travelTo('2026-10-20 12:00:00');
});

function linhaDoPainel(string $chave): ?array
{
    return collect(app(PainelFontesProprias::class)->montar()['linhas'])->firstWhere('chave', $chave);
}

function chamadaDe(string $chave, string $status, string $quando): void
{
    FonteChamada::create(['provedor' => 'x', 'slug' => 'x', 'fonte_chave' => $chave, 'status' => $status,
        'duracao_ms' => 10, 'created_at' => now()->modify($quando)]);
}

function sinalDoVigia(string $alvo, string $estado, ?string $vivoEm): void
{
    Cache::forever("rpa:juntas:estado:{$alvo}", ['estado' => $estado, 'em' => now()->toIso8601String(), 'vivo_em' => $vivoEm]);
}

it('lista só fontes próprias', function () {
    expect(linhaDoPainel('cnd_federal'))->toBeNull()
        ->and(linhaDoPainel('obito_registro'))->toBeNull()
        ->and(linhaDoPainel('analise_fiscal'))->toBeNull()
        ->and(linhaDoPainel('ceis')['portal'])->toBe('portal_transparencia');
});

it('consulta real boa nas últimas 12 h é funciona', function () {
    chamadaDe('ceis', 'sucesso', '-11 hours');

    expect(linhaDoPainel('ceis'))->toMatchArray(['estado' => 'funciona', 'como' => 'consulta', 'desde' => null]);
});

it('só falha não prova nada', function () {
    chamadaDe('ceis', 'retry', '-1 hour');

    expect(linhaDoPainel('ceis'))->toMatchArray(['estado' => 'sem_prova', 'ultima_prova' => null, 'como' => null]);
});

it('prova vencida vira sem prova desde a última', function () {
    chamadaDe('ceis', 'nao_encontrado', '-13 hours');

    expect(linhaDoPainel('ceis'))->toMatchArray([
        'estado' => 'sem_prova', 'desde' => '2026-10-19T23:00:00+00:00', 'ultima_prova' => '2026-10-19T23:00:00+00:00',
    ]);
});

it('fora da venda vence a prova recente', function () {
    IntegracaoStatus::create(['chave' => 'ceis', 'nome' => 'CEIS', 'grupo' => 'consultas',
        'status' => IntegracaoStatus::STATUS_FORA, 'origem' => 'auto', 'detectado_em' => now()->subHours(2)]);
    chamadaDe('ceis', 'sucesso', '-1 hour');

    expect(linhaDoPainel('ceis'))->toMatchArray([
        'estado' => 'fora', 'publicado' => 'fora', 'nome' => 'CEIS', 'desde' => '2026-10-20T10:00:00+00:00',
    ]);
});

it('fonte sem linha de status aparece como sem prova', function () {
    expect(linhaDoPainel('ceis'))->toMatchArray(['estado' => 'sem_prova', 'publicado' => null, 'nome' => 'ceis']);
});

it('canário mais novo que a consulta vence', function () {
    chamadaDe('ceis', 'sucesso', '-5 hours');
    ProvaDeVida::registrarCanario('ceis');

    expect(linhaDoPainel('ceis'))->toMatchArray(['como' => 'canario', 'ultima_prova' => '2026-10-20T12:00:00+00:00']);
});

it('alvo HP vivo prova a fonte que ele cobre', function () {
    sinalDoVigia('http_spu', 'VIVO', now()->toIso8601String());

    expect(linhaDoPainel('spu_dados_imoveis'))->toMatchArray(['estado' => 'funciona', 'como' => 'canario']);
});

it('sinal do vigia que falha agora não prova o presente, mas guarda a última vez', function () {
    sinalDoVigia('http_spu', 'ERRO_REDE', now()->subHour()->toIso8601String());

    expect(linhaDoPainel('spu_dados_imoveis'))->toMatchArray([
        'estado' => 'sem_prova', 'ultima_prova' => '2026-10-20T11:00:00+00:00',
    ]);
});

it('sessão só prova com todas as dependências vivas', function () {
    sinalDoVigia('ccc', 'VIVO', now()->toIso8601String());

    expect(linhaDoPainel('ccc_ie')['como'])->not->toBe('sessao');

    Storage::disk('local')->put('rpa/ccc/status.json', json_encode(['ts' => now()->subSeconds(30)->toIso8601String()]));
    sinalDoVigia('ccc', 'VIVO', now()->subHours(3)->toIso8601String());

    expect(linhaDoPainel('ccc_ie'))->toMatchArray([
        'estado' => 'funciona', 'como' => 'sessao', 'ultima_prova' => '2026-10-20T09:00:00+00:00',
    ]);
});

it('contadores somam as linhas', function () {
    chamadaDe('ceis', 'sucesso', '-1 hour');
    $painel = app(PainelFontesProprias::class)->montar();
    $c = $painel['contadores'];

    expect($c['funciona'] + $c['fora'] + $c['sem_prova'] + $c['em_confirmacao'])->toBe($c['total'])
        ->and($c['total'])->toBe(count($painel['linhas']))
        ->and($c['funciona'])->toBeGreaterThanOrEqual(1);
});

it('ordena fora, depois sem prova, depois funciona', function () {
    chamadaDe('ceis', 'sucesso', '-1 hour');
    IntegracaoStatus::create(['chave' => 'cepim', 'nome' => 'CEPIM', 'grupo' => 'consultas', 'status' => 'fora', 'origem' => 'auto']);
    $estados = array_column(app(PainelFontesProprias::class)->montar()['linhas'], 'estado');

    expect($estados[0])->toBe('fora')
        ->and(end($estados))->toBe('funciona')
        ->and(array_search('sem_prova', $estados, true))->toBeLessThan(array_search('funciona', $estados, true));
});

it('timestamp ilegível do vigia não quebra', function () {
    sinalDoVigia('http_spu', 'VIVO', 'lixo');

    expect(linhaDoPainel('spu_dados_imoveis'))->toMatchArray(['estado' => 'sem_prova']);
});

it('primeira falha do teste de porta aparece como em confirmação, desde a falha', function () {
    sinalDoVigia('http_spu', 'VIVO', now()->toIso8601String());
    Cache::forever(App\Services\Consultas\Saude\PortaDeVenda::PREFIXO.'http_spu', now()->subMinutes(5)->toIso8601String());

    expect(linhaDoPainel('spu_dados_imoveis'))->toMatchArray(['estado' => 'em_confirmacao', 'desde' => '2026-10-20T11:55:00+00:00']);

    IntegracaoStatus::create(['chave' => 'spu_dados_imoveis', 'nome' => 'SPU', 'grupo' => 'consultas', 'status' => 'fora', 'origem' => 'auto']);
    expect(linhaDoPainel('spu_dados_imoveis')['estado'])->toBe('fora');
});
