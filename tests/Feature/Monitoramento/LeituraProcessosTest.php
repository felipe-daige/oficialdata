<?php

use App\Models\Account;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Support\Consultas\FranquiaConsumo;
use App\Support\Monitoramento\LeituraProcessos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
});

test('leituras aninhadas e valores nulos sao reaproveitados somente na mesma request', function () {
    app()->instance('request', Request::create('/app/processos/acervo'));
    $vezes = 0;
    $resolver = function () use (&$vezes) {
        $vezes++;

        return null;
    };
    LeituraProcessos::lembrar('externa', fn () => LeituraProcessos::lembrar('interna', $resolver));
    LeituraProcessos::lembrar('interna', $resolver);
    expect($vezes)->toBe(1);

    app()->instance('request', Request::create('/app/processos/acervo'));
    LeituraProcessos::lembrar('interna', $resolver);
    expect($vezes)->toBe(2);
});

test('escritas e outros produtos sempre releem o estado atual', function (string $metodo, string $url) {
    app()->instance('request', Request::create($url, $metodo));
    $vezes = 0;
    $resolver = function () use (&$vezes) {
        return ++$vezes;
    };
    expect(LeituraProcessos::lembrar('x', $resolver))->toBe(1)
        ->and(LeituraProcessos::lembrar('x', $resolver))->toBe(2);
})->with([
    ['POST', '/app/processos/monitorar'],
    ['POST', '/app/consulta/nova/fontes/calcular-custo'],
    ['POST', '/app/consultas'],
    ['GET', '/app/consultas/cadeia-dominial'],
    ['GET', '/app/relatorios'],
    ['GET', '/'],
]);

test('conta plano e cota nao crescem em queries a cada tribunal nem misturam usuarios', function () {
    $user = usuarioNoPlano('essencial');
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta teste']);
    $outro = usuarioNoPlano('profissional');
    app()->instance('request', Request::create('/app/processos'));
    $ent = app(EntitlementService::class);
    $primeiro = $ent->planFor($user);
    $contratado = $ent->planoContratado($user);
    $cota = FranquiaConsumo::paraUsuario($user->id);
    DB::enableQueryLog();
    DB::flushQueryLog();
    for ($i = 0; $i < 30; $i++) {
        expect($user->accountOwner()->id)->toBe($user->id)
            ->and($ent->planFor($user)->codigo)->toBe($primeiro->codigo)
            ->and($ent->planoContratado($user)->codigo)->toBe($contratado->codigo)
            ->and(FranquiaConsumo::paraUsuario($user->id))->toBe($cota);
    }
    expect(DB::getQueryLog())->toBeEmpty();
    DB::disableQueryLog();
    expect($ent->planFor($outro)->codigo)->toBe('profissional')
        ->and($ent->planFor($user)->codigo)->toBe('essencial');
});

test('uma nova navegacao e o POST veem a troca do plano e da cota', function () {
    $user = usuarioNoPlano('essencial');
    app()->instance('request', Request::create('/app/processos'));
    $ent = app(EntitlementService::class);
    expect($ent->planFor($user)->codigo)->toBe('essencial');
    $plano = SubscriptionPlan::where('codigo', 'profissional')->firstOrFail();
    DB::table('account_subscriptions')->where('user_id', $user->id)->update(['subscription_plan_id' => $plano->id]);
    app()->instance('request', Request::create('/app/processos/acervo'));
    expect($ent->planFor($user->fresh())->codigo)->toBe('profissional')
        ->and(FranquiaConsumo::paraUsuario($user->id)['consultas']['limite'])->toBe((int) $plano->capability('consultas_inclusas_dia'));
    DB::table('account_subscriptions')->where('user_id', $user->id)->update(['status' => 'cancelada']);
    app()->instance('request', Request::create('/app/processos/monitorar', 'POST'));
    expect($ent->planoContratado($user->fresh())->codigo)->toBe('free');
});

test('painel e acervo renderizam sem milhares de consultas repetidas', function (string $url) {
    $user = usuarioNoPlano('essencial');
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'teste');
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau']);
    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->actingAs($user)->get($url)->assertOk();
    $queries = DB::getQueryLog();
    DB::disableQueryLog();
    expect(count($queries))->toBeLessThan(250);
    Http::assertNothingSent();
})->with(['/app/processos', '/app/processos/acervo', '/app/consultas']);

test('campos internos e relacoes de uma pagina nao consultam o acordo por item do acervo', function () {
    $user = User::factory()->create();
    $lote = \App\Models\ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 0]);
    $resultado = \App\Models\ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'status' => 'sucesso', 'resultado_dados' => ['tjsp_primeiro_grau' => ['total_paginas' => 1]]]);
    $resultado->setRelation('lote', $lote);
    $expansao = app(\App\Services\Consultas\ExpansaoPaginasService::class);
    DB::enableQueryLog();
    DB::flushQueryLog();
    for ($i = 0; $i < 20; $i++) {
        expect($expansao->oferta($resultado, '_fontes_meta'))->toBeNull()
            ->and($expansao->oferta($resultado, 'tjsp_primeiro_grau'))->toBeNull();
    }
    expect(DB::getQueryLog())->toBeEmpty();
    DB::disableQueryLog();
});

test('a tela de consultas mostra o mesmo catalogo e preco que o calculo sem reaproveitamento', function (string $plano) {
    $user = usuarioNoPlano($plano);
    $tela = $this->actingAs($user)->get('/app/consultas?roadmap=1')->assertOk();

    // Depois da tela, porque é a 1ª requisição que cria a conta. Fora das telas reaproveitadas cada
    // preço relê conta e plano.
    app()->instance('request', Request::create(request()->getSchemeAndHttpHost().'/app/relatorios'));
    $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);

    expect(json_encode($tela->viewData('gruposFontes')))->toBe(json_encode($catalogo->grupos(null, $user->id)))
        ->and(json_encode($tela->viewData('kits')))->toBe(json_encode($catalogo->kits($user->id)));
})->with(['free', 'essencial', 'escritorio']);

test('durante() reaproveita só dentro da chamada, em qualquer rota, e zera ao sair', function () {
    app()->instance('request', Request::create('/app/consultas/orcamento', 'POST'));
    $vezes = 0;
    $resolver = function () use (&$vezes) {
        return ++$vezes;
    };

    $dentro = LeituraProcessos::durante(fn () => [
        LeituraProcessos::lembrar('x', $resolver),
        LeituraProcessos::durante(fn () => LeituraProcessos::lembrar('x', $resolver)),
        LeituraProcessos::lembrar('x', $resolver),
    ]);

    expect($dentro)->toBe([1, 1, 1])
        // Fora do escopo, num POST, volta a reler: o memo não sobreviveu à chamada.
        ->and(LeituraProcessos::lembrar('x', $resolver))->toBe(2)
        ->and(LeituraProcessos::durante(fn () => LeituraProcessos::lembrar('x', $resolver)))->toBe(3);
});

test('durante() zera o memo mesmo quando a operação lança', function () {
    $vezes = 0;
    $resolver = function () use (&$vezes) {
        return ++$vezes;
    };

    try {
        LeituraProcessos::durante(function () use ($resolver) {
            LeituraProcessos::lembrar('y', $resolver);
            throw new RuntimeException('falhou');
        });
    } catch (RuntimeException) {
    }

    expect(LeituraProcessos::durante(fn () => LeituraProcessos::lembrar('y', $resolver)))->toBe(2);
});
