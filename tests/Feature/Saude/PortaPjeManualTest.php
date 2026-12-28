<?php

use App\Jobs\VerificarFonteManualJob;
use App\Models\FonteSaudeEvento;
use App\Models\ProvedorCusto;
use App\Models\User;
use App\Services\Consultas\Saude\PortaManual;
use App\Services\Consultas\Saude\VerificacaoManual;
use App\Services\Rpa\CanariosHttpPublicos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/**
 * Botão "Testar porta" das 44 fontes PJe da Justiça do Trabalho (decisão de 20/10/2026): só manual,
 * só admin, confirmação antes do proxy pago, limite por dia, registro de consumo e de quem pediu.
 * Nenhuma chamada sai daqui: o proxy e as origens são falsos.
 */
beforeEach(function () {
    Cache::flush();
    Http::preventStrayRequests();
    config([
        'rpa.proxy_residencial' => ['ativo' => true, 'host' => 'res.test', 'porta' => 12321, 'usuario' => 'u', 'senha' => 'p',
            'tipo' => 'http', 'pais' => 'country-br', 'sessao_ttl' => 'lifetime-30m'],
        'egresso.sobrepor' => '',
        'consultas.providers.pje_consulta_api.portais.trt2' => ['url' => 'https://trt2.test', 'via_proxy_residencial' => true],
        'consultas.providers.pje_consulta_api.portais.trt9' => ['url' => 'https://trt9.test', 'via_proxy_residencial' => false],
    ]);
    $this->admin = User::factory()->create(['is_admin' => true, 'name' => 'Felipe']);
});

function respostaArq033(): \GuzzleHttp\Promise\PromiseInterface
{
    return Http::response(['identificadorRequisicao' => 'x', 'codigoErro' => 'ARQ-033',
        'mensagem' => 'Número do processo com o dígitos verificadores inválidos'], 400);
}

it('residencial pede confirmação e mostra o custo; saída direta é grátis', function () {
    $v = app(VerificacaoManual::class);
    $pago = $v->opcao('trt2_pje_consulta_api_primeiro_grau');
    $direto = $v->opcao('trt9_pje_consulta_api_segundo_grau');

    expect($pago)->toMatchArray(['comando' => 'saude:porta-pje', 'pago' => true, 'tipo' => 'porta',
        'argumentos' => ['--fonte=trt2_pje_consulta_api_primeiro_grau']])
        ->and($pago['custo'])->toBeGreaterThan(0)->toBeLessThan(0.01)
        ->and($direto)->toMatchArray(['comando' => 'saude:porta-pje', 'pago' => false, 'custo' => 0.0, 'custo_rotulo' => 'grátis (saída direta)']);
});

it('nunca roda sozinho: fora do agendamento e do canário automático', function () {
    $agendados = array_filter(app(\Illuminate\Console\Scheduling\Schedule::class)->events(),
        fn ($e) => str_contains($e->command ?? '', 'porta-pje'));

    expect($agendados)->toBe([])
        ->and(array_filter(CanariosHttpPublicos::catalogo(), fn ($s) => $s['provider'] === 'pje_consulta_api'))->toBe([]);
});

it('proxy pago exige confirmação, trava clique duplo e respeita o limite do dia', function () {
    Queue::fake();
    $v = app(VerificacaoManual::class);

    expect($v->pedir('trt2_pje_consulta_api_primeiro_grau', $this->admin->id))->toContain('confirme');
    Queue::assertNothingPushed();

    expect($v->pedir('trt2_pje_consulta_api_primeiro_grau', $this->admin->id, true))->toBeNull()
        ->and($v->pedir('trt2_pje_consulta_api_primeiro_grau', $this->admin->id, true))->toContain('há menos de 5 minutos');
    Queue::assertPushed(VerificarFonteManualJob::class, fn ($j) => $j->comando === 'saude:porta-pje' && $j->por === $this->admin->id
        && $j->argumentos === ['--fonte=trt2_pje_consulta_api_primeiro_grau', '--por='.$this->admin->id]);

    Cache::forever('saude:verificacao-manual:pagos:'.now('America/Sao_Paulo')->format('Y-m-d'), VerificacaoManual::LIMITE_PAGOS_DIA);
    expect($v->pedir('trt2_pje_consulta_api_segundo_grau', $this->admin->id, true))->toContain('Limite');
    Queue::assertPushed(VerificarFonteManualJob::class, 1);

    // Saída direta não gasta nada: sem diálogo e fora do limite.
    expect($v->pedir('trt9_pje_consulta_api_primeiro_grau', $this->admin->id))->toBeNull();
});

it('o teste é um GET sem captcha pela saída da consulta e registra resultado, consumo e quem pediu', function () {
    $pedidos = [];
    Http::fake(function ($request, $options) use (&$pedidos) {
        $pedidos[] = ['url' => $request->url(), 'metodo' => $request->method(), 'proxy' => $options['proxy'] ?? null,
            'grau' => $request->header('X-Grau-Instancia')[0] ?? null];

        return respostaArq033();
    });

    $this->artisan('saude:porta-pje --fonte=trt2_pje_consulta_api_segundo_grau --por='.$this->admin->id)->assertSuccessful();

    expect($pedidos)->toHaveCount(1)
        ->and($pedidos[0]['metodo'])->toBe('GET')
        ->and($pedidos[0]['url'])->toBe('https://trt2.test/pje-consulta-api/api/processos/dadosbasicos/0000000-00.0000.5.02.0000')
        ->and($pedidos[0]['grau'])->toBe('2')
        ->and($pedidos[0]['proxy'])->toContain('res.test');

    $evento = FonteSaudeEvento::where('chave', 'trt2_pje_consulta_api_segundo_grau')->sole();
    expect($evento->tipo)->toBe('verificacao')
        ->and($evento->motivo)->toContain('não é consulta')->toContain('PORTA_OK')->toContain('residencial')->toContain('Felipe (#'.$this->admin->id.')');

    $custo = ProvedorCusto::where('fonte_chave', 'trt2_pje_consulta_api_segundo_grau')->sole();
    expect($custo->origem)->toBe('canario')->and($custo->provedor)->toBe('pje_consulta_api')->and($custo->status)->toBe('PORTA_OK');

    expect(PortaManual::ultimo('trt2_pje_consulta_api_segundo_grau'))->toMatchArray(['estado' => 'PORTA_OK', 'ok' => true, 'via' => 'residencial']);
});

it('saída direta não lança custo, e recusa da borda não aprova a porta', function () {
    Http::fake(['*' => Http::response('<html>403</html>', 403)]);

    $this->artisan('saude:porta-pje --fonte=trt9_pje_consulta_api_primeiro_grau')->assertFailed();

    expect(ProvedorCusto::count())->toBe(0)
        ->and(PortaManual::ultimo('trt9_pje_consulta_api_primeiro_grau'))->toMatchArray(['estado' => 'BLOQUEADO', 'ok' => false, 'via' => 'direto']);
});

it('número aceito ou rota sumida é contrato alterado, nunca porta ok', function (int $http, array $corpo) {
    Http::fake(['*' => Http::response($corpo, $http)]);

    $this->artisan('saude:porta-pje --fonte=trt9_pje_consulta_api_primeiro_grau')->assertFailed();
    expect(PortaManual::ultimo('trt9_pje_consulta_api_primeiro_grau')['estado'])->toBe('CONTRATO_ALTERADO');
})->with([
    'número aceito' => [200, [['id' => 1]]],
    'rota sumida' => [404, ['codigoErro' => 'ARQ-013']],
    'outro erro de validação' => [400, ['codigoErro' => 'ARQ-999']],
]);

it('na tela: só admin, e o pago sem confirmação não roda', function () {
    Queue::fake();

    $this->actingAs(User::factory()->create(['is_admin' => false]))
        ->post('/app/admin/sessoes/fontes/trt2_pje_consulta_api_primeiro_grau/verificar', ['confirmado' => '1'])->assertForbidden();

    $this->actingAs($this->admin)->post('/app/admin/sessoes/fontes/trt2_pje_consulta_api_primeiro_grau/verificar')
        ->assertRedirect()->assertSessionHas('erro');
    Queue::assertNothingPushed();

    $this->actingAs($this->admin)->post('/app/admin/sessoes/fontes/trt2_pje_consulta_api_primeiro_grau/verificar', ['confirmado' => '1'])
        ->assertRedirect()->assertSessionHas('sucesso');
    Queue::assertPushed(VerificarFonteManualJob::class, fn ($j) => $j->por === $this->admin->id);
});

it('a linha da PJe mostra o botão de porta com custo e o aviso de que não é consulta', function () {
    $this->actingAs($this->admin)->get(route('app.admin.fontes', ['ver' => 'proprias']))->assertOk()
        ->assertSee('/app/admin/sessoes/fontes/trt2_pje_consulta_api_primeiro_grau/verificar', false)
        ->assertSee('Testar Porta')->assertSee('proxy pago, menos de R$ 0,01')->assertSee('não prova consulta')
        ->assertSee('Testar a porta agora?', false);
});
