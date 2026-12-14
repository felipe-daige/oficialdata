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
        // `ceis` e `improbidade` só são fontes PRÓPRIAS com estas chaves, que são do `.env` de produção.
        // Sem elas o painel não as lista, e "contadores somam as linhas" só passava no CI porque a
        // chamada gravada por outro teste contava como "funciona" (30/11/2026). Credencial falsa: o
        // painel só lê o que já está gravado, não chama origem.
        'consultas.ceis_provider' => 'portal_transparencia',
        'consultas.providers.portal_transparencia.api_key' => 'chave-de-teste',
        'consultas.improbidade_provider' => 'cnj_improbidade',
        'services.twocaptcha.key' => 'chave-de-teste',
        'consultas.cndt_provider' => 'rpa_cndt',
        'rpa.ativo' => true,
        'rpa.proxy_residencial.ativo' => true,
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

it('consulta real boa nas últimas 24 h é funciona', function () {
    chamadaDe('ceis', 'sucesso', '-23 hours');

    expect(linhaDoPainel('ceis'))->toMatchArray(['estado' => 'funciona', 'desde' => null, 'venda' => 'a_venda'])
        ->and(linhaDoPainel('ceis')['consulta'])->toBe(['em' => '2026-10-19T13:00:00+00:00', 'como' => 'consulta', 'recente' => true]);
});

it('só falha não prova nada', function () {
    chamadaDe('ceis', 'retry', '-1 hour');

    expect(linhaDoPainel('ceis'))->toMatchArray(['estado' => 'sem_prova', 'desde' => null])
        ->and(linhaDoPainel('ceis')['consulta']['em'])->toBeNull();
});

it('consulta vencida vira sem prova desde a última', function () {
    chamadaDe('ceis', 'nao_encontrado', '-25 hours');

    expect(linhaDoPainel('ceis'))->toMatchArray(['estado' => 'sem_prova', 'desde' => '2026-10-19T11:00:00+00:00'])
        ->and(linhaDoPainel('ceis')['consulta']['recente'])->toBeFalse();
});

it('fora da venda vence a prova recente', function () {
    IntegracaoStatus::create(['chave' => 'ceis', 'nome' => 'CEIS', 'grupo' => 'consultas',
        'status' => IntegracaoStatus::STATUS_FORA, 'origem' => 'auto', 'detectado_em' => now()->subHours(2)]);
    chamadaDe('ceis', 'sucesso', '-1 hour');

    expect(linhaDoPainel('ceis'))->toMatchArray([
        'estado' => 'fora', 'venda' => 'fora', 'publicado' => 'fora', 'nome' => 'CEIS', 'desde' => '2026-10-20T10:00:00+00:00',
    ])->and(linhaDoPainel('ceis')['saude']['estado'])->toBe('falha');
});

it('suspensão à mão aparece como suspensa, com o motivo', function () {
    // A certidão cível do TJTO precisa estar ligada para a suspensão manual ser o que manda; o
    // phpunit trava as capacidades do TJTO desligadas (05/12/2026), e aí o painel diria "desligada".
    config(['consultas.providers.tjto_certidoes.capacidades.1.civel' => ['PF' => true, 'PJ' => true]]);
    $linha = IntegracaoStatus::create(['chave' => 'certidao_tjto_civel_1g', 'nome' => 'TJTO', 'grupo' => 'consultas',
        'status' => 'operacional', 'origem' => 'auto']);
    app(App\Services\Admin\IntegracaoStatusEditor::class)->definir($linha, 'fora', 'Exige login gov.br.', 0,
        App\Models\User::factory()->create(['is_admin' => true])->id);

    expect(linhaDoPainel('certidao_tjto_civel_1g'))->toMatchArray(['estado' => 'fora', 'venda' => 'suspensa', 'mensagem' => 'Exige login gov.br.']);
});

it('fonte sem linha de status aparece como sem prova', function () {
    expect(linhaDoPainel('ceis'))->toMatchArray(['estado' => 'sem_prova', 'publicado' => null, 'nome' => 'ceis'])
        ->and(linhaDoPainel('ceis')['saude'])->toBe(['estado' => 'ok', 'como' => 'breaker']);
});

it('canário de consulta mais novo que a consulta real vence e prova a consulta', function () {
    chamadaDe('tjsp_esaj_segundo_grau', 'sucesso', '-5 hours');
    ProvaDeVida::registrarCanario('tjsp_esaj_segundo_grau');

    expect(linhaDoPainel('tjsp_esaj_segundo_grau')['consulta'])->toBe(['em' => '2026-10-20T12:00:00+00:00', 'como' => 'canario', 'recente' => true]);
});

it('canário que só confere a tela (rpa:canario) é porta, nunca consulta', function () {
    ProvaDeVida::registrarCanario('cndt');

    expect(linhaDoPainel('cndt'))->toMatchArray(['estado' => 'acessivel'])
        ->and(linhaDoPainel('cndt')['porta'])->toBe(['estado' => 'ok', 'em' => '2026-10-20T12:00:00+00:00', 'como' => 'tela'])
        ->and(linhaDoPainel('cndt')['consulta']['em'])->toBeNull();
});

it('porta HP respondendo é só acessível — HTTP 200 não prova consulta', function () {
    sinalDoVigia('http_cnj_improbidade', 'VIVO', now()->toIso8601String());

    expect(linhaDoPainel('improbidade'))->toMatchArray(['estado' => 'acessivel'])
        ->and(linhaDoPainel('improbidade')['porta'])->toBe(['estado' => 'ok', 'em' => '2026-10-20T12:00:00+00:00', 'como' => 'automatico']);

    chamadaDe('improbidade', 'sucesso', '-2 hours');
    expect(linhaDoPainel('improbidade')['estado'])->toBe('funciona');
});

it('porta que falha agora é falha técnica e guarda a última vez que respondeu', function () {
    sinalDoVigia('http_cnj_improbidade', 'ERRO_REDE', now()->subHour()->toIso8601String());
    chamadaDe('improbidade', 'sucesso', '-2 hours');

    expect(linhaDoPainel('improbidade'))->toMatchArray(['estado' => 'com_falha'])
        ->and(linhaDoPainel('improbidade')['porta'])->toMatchArray(['estado' => 'falha', 'em' => '2026-10-20T11:00:00+00:00']);
});

it('sessão viva é saúde técnica, não consulta', function () {
    Storage::disk('local')->put('rpa/ccc/status.json', json_encode(['ts' => now()->subSeconds(30)->toIso8601String()]));
    sinalDoVigia('ccc', 'VIVO', now()->subHours(3)->toIso8601String());
    sinalDoVigia('ccc_atendente', 'VIVO', now()->toIso8601String());

    expect(linhaDoPainel('ccc_ie')['saude'])->toBe(['estado' => 'ok', 'como' => 'sessao'])
        ->and(linhaDoPainel('ccc_ie')['consulta']['em'])->toBeNull();
});

it('sessão caída é falha técnica', function () {
    sinalDoVigia('ccc', 'ERRO_REDE', now()->subHours(3)->toIso8601String());

    expect(linhaDoPainel('ccc_ie')['saude'])->toBe(['estado' => 'falha', 'como' => 'sessao']);
});

it('fonte não habilitada é desligada, fora da contagem de atenção', function () {
    $desligadas = array_filter(app(PainelFontesProprias::class)->montar()['linhas'], fn ($l) => $l['venda'] === 'desligada');

    expect($desligadas)->not->toBeEmpty()
        ->and(array_unique(array_column($desligadas, 'estado')))->toBe(['desligada']);
});

it('contadores somam as linhas', function () {
    chamadaDe('ceis', 'sucesso', '-1 hour');
    $painel = app(PainelFontesProprias::class)->montar();
    $c = $painel['contadores'];

    expect(array_sum(array_intersect_key($c, array_flip(PainelFontesProprias::ESTADOS))))->toBe($c['total'])
        ->and($c['total'])->toBe(count($painel['linhas']))
        ->and($c['funciona'])->toBeGreaterThanOrEqual(1);
});

it('ordena fora, depois sem prova, depois funciona', function () {
    chamadaDe('improbidade', 'sucesso', '-1 hour');
    IntegracaoStatus::create(['chave' => 'ceis', 'nome' => 'CEIS', 'grupo' => 'consultas', 'status' => 'fora', 'origem' => 'auto']);
    $estados = array_column(app(PainelFontesProprias::class)->montar()['linhas'], 'estado');

    expect($estados[0])->toBe('fora')
        ->and(array_search('sem_prova', $estados, true))->toBeLessThan(array_search('funciona', $estados, true));
});

it('timestamp ilegível do vigia não quebra', function () {
    sinalDoVigia('http_cnj_improbidade', 'VIVO', 'lixo');

    expect(linhaDoPainel('improbidade'))->toMatchArray(['estado' => 'sem_prova']);
});

it('primeira falha do teste de porta aparece como em confirmação, desde a falha', function () {
    sinalDoVigia('http_cnj_improbidade', 'VIVO', now()->toIso8601String());
    Cache::forever(App\Services\Consultas\Saude\PortaDeVenda::PREFIXO.'http_cnj_improbidade', now()->subMinutes(5)->toIso8601String());

    expect(linhaDoPainel('improbidade'))->toMatchArray(['estado' => 'em_confirmacao', 'desde' => '2026-10-20T11:55:00+00:00']);

    IntegracaoStatus::create(['chave' => 'improbidade', 'nome' => 'CNJ', 'grupo' => 'consultas', 'status' => 'fora', 'origem' => 'auto']);
    expect(linhaDoPainel('improbidade')['estado'])->toBe('fora');
});

it('teste de porta manual conta como porta e falha mais nova que o último ok é falha', function () {
    App\Services\Consultas\Saude\PortaManual::registrar('trt2_pje_consulta_api_primeiro_grau',
        ['estado' => 'PORTA_OK', 'http' => 400, 'bytes' => 6000, 'via' => 'residencial', 'custo' => 0.0003, 'por' => 1]);

    expect(linhaDoPainel('trt2_pje_consulta_api_primeiro_grau'))->toMatchArray(['estado' => 'acessivel'])
        ->and(linhaDoPainel('trt2_pje_consulta_api_primeiro_grau')['porta']['como'])->toBe('manual');

    $this->travel(1)->hour();
    App\Services\Consultas\Saude\PortaManual::registrar('trt2_pje_consulta_api_primeiro_grau',
        ['estado' => 'BLOQUEADO', 'http' => 403, 'bytes' => 900, 'via' => 'residencial', 'custo' => 0.0, 'por' => 1]);

    expect(linhaDoPainel('trt2_pje_consulta_api_primeiro_grau'))->toMatchArray(['estado' => 'com_falha']);
});
