<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\BemEncontrado;
use App\Models\ConsultaResultado;
use App\Services\Consultas\FecharLoteService;
use App\Services\Patrimonio\PatrimonioService;
use App\Support\Bem;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

it('card mostra a ficha completa com registro não confirmado e documentos mascarados', function () {
    $rpa = json_decode(file_get_contents(base_path('tests/Fixtures/Sigef/detalhes-rpa.json')), true);
    $dto = App\Services\Consultas\Dto\SigefDetalhesResultadoV1::deRpa($rpa, $rpa['codigo_parcela_consultado']);
    $dados = (new App\Services\Consultas\Fontes\Advocacia\SigefDetalhesParcelaFonte)
        ->normalizar(['code' => 200, 'data' => [$dto->paraProvider()]], 'sucesso');
    $r = new ConsultaResultado(['status' => 'sucesso', 'resultado_dados' => $dados]);
    $b = collect((new App\Services\Consultas\ResultadoDetalhePresenter)->blocos($r))->firstWhere('chave', 'sigef_detalhes_parcela');
    $itens = collect($b['itens'])->pluck('valor', 'label');
    expect($itens['Matrícula'])->toBe('4528')->and($itens['Situação do registro'])->toBe('Não confirmado')
        ->and($itens['CNS'])->toBe('06.354-5')->and($itens['Município'])->toBe('Itiquira')
        ->and($itens['UF'])->toBe('MT')->and($itens['Área da parcela'])->toBe('175,6627 ha')
        ->and($itens['Código do imóvel no SNCR'])->toBe('0000357789400')
        ->and($itens)->toHaveKeys(['Denominação da parcela', 'Código da parcela', 'Situação da parcela',
            'Cartório', 'Natureza', 'Entrada no SIGEF', 'Responsável técnico', 'Documento do responsável técnico'])
        ->and($b['listas'][0]['linhas'][0])->toContain('**.*72.350/0001**')
        ->and($b['badge'])->toBeNull()->and($b['nota'])->toContain('não comprova propriedade');
    $dados['sigef_detalhes_parcela']['registro_situacao'] = null;
    $dados['sigef_detalhes_parcela']['registro_confirmado'] = null;
    $dados['sigef_detalhes_parcela']['uf'] = null;
    $r->resultado_dados = $dados;
    $b = collect((new App\Services\Consultas\ResultadoDetalhePresenter)->blocos($r))->firstWhere('chave', 'sigef_detalhes_parcela');
    expect(collect($b['itens'])->pluck('label')->all())->not->toContain('Situação do registro', 'UF');
});

it('admin distingue custo do captcha base comercial e preço de venda das duas fontes próprias', function () {
    config(['sigef.provider' => 'rpa_sigef_parcelas', 'sigef.habilitado' => true,
        'sigef.detalhes.provider' => 'rpa_sigef_detalhes', 'sigef.detalhes.habilitado' => true,
        'rpa.token' => 'teste', 'rpa.ativo' => true]);
    $admin = App\Models\User::factory()->create(['is_admin' => true]);
    foreach (['sigef_parcelas', 'sigef_detalhes_parcela'] as $chave) {
        $this->actingAs($admin)->get(route('app.admin.fontes', ['fonte' => $chave]))->assertOk()
            ->assertSee('Fonte própria OficialData')->assertSee('USD 0.006')->assertSee('USD 0.024')
            ->assertSee('Base comercial para cobrança ao custo')->assertSee('R$ 0,00')
            ->assertSee('Falhas também podem consumir tarefas');
        expect(App\Support\Consultas\CustoFonte::de($chave))->toBe(0.0)
            ->and(app(App\Services\Advocacia\CatalogoFontesAvulsas::class)->precoDe($chave))->toBe(2.99);
    }
    config(['sigef.provider' => 'infosimples', 'sigef.detalhes.provider' => 'infosimples']);
    foreach (['sigef_parcelas', 'sigef_detalhes_parcela'] as $chave) {
        $this->actingAs($admin)->get(route('app.admin.fontes', ['fonte' => $chave]))->assertOk()
            ->assertDontSee('Fonte própria OficialData');
    }
});

it('alvos de parcelas e detalhes aguardam a mesma sessão antes de chamar a origem', function () {
    // Locks usam autocommit como nos workers: uma colisão de chave no PostgreSQL
    // não pode abortar a transação que o RefreshDatabase mantém para o teste.
    config(['database.connections.sigef_lock_test' => config('database.connections.pgsql'),
        'cache.stores.database.lock_connection' => 'sigef_lock_test',
        'cache.default' => 'database', 'sigef.provider' => 'rpa_sigef_parcelas',
        'sigef.habilitado' => true, 'sigef.detalhes.provider' => 'rpa_sigef_detalhes',
        'sigef.detalhes.habilitado' => true]);
    Http::preventStrayRequests();
    $criar = fn ($fontes) => new ProcessarConsultaJob(loteId: 1, alvoTipo: 'participante',
        alvoId: 1, userId: 1, tabId: 'fila-sigef', consultasIncluidas: $fontes, alvo: [], etapas: []);
    $parcelas = $criar(['sigef_parcelas' => true]);
    $detalhes = $criar(['sigef_detalhes_parcela']);
    $middleware = fn ($job) => collect($job->middleware())
        ->first(fn ($m) => $m instanceof Illuminate\Queue\Middleware\WithoutOverlapping);
    $mp = $middleware($parcelas);
    $md = $middleware($detalhes);
    $fila = Mockery::mock(Illuminate\Contracts\Queue\Job::class);
    $fila->shouldReceive('release')->once()->with(30);
    $fila->shouldReceive('payload')->andReturn(['uuid' => (string) Illuminate\Support\Str::uuid()]);
    $fila->shouldReceive('attempts')->andReturn(8);
    $detalhes->setJob($fila);
    $executados = [];
    $mp->handle($parcelas, function () use ($md, $detalhes, &$executados) {
        $executados[] = 'parcelas';
        $md->handle($detalhes, function () use (&$executados) {
            $executados[] = 'detalhes';
        });
    });
    expect($executados)->toBe(['parcelas']);
    $rodar = fn ($job, $next) => app(Illuminate\Pipeline\Pipeline::class)->send($job)
        ->through(array_slice($job->middleware(), 1))->then($next);
    $rodar($detalhes, function ($job) use (&$executados) {
        $executados[] = 'detalhes';
        expect($job->attempts())->toBe(1);
    });
    expect($executados)->toBe(['parcelas', 'detalhes']);
    try {
        $rodar($detalhes, function ($job) {
            expect($job->attempts())->toBe(2);
            throw new RuntimeException('Falha após adquirir sessão');
        });
    } catch (RuntimeException $e) {
        expect($e->getMessage())->toBe('Falha após adquirir sessão');
    }
    $rodar($detalhes, function ($job) {
        expect($job->attempts())->toBe(3);
    });
    Http::assertNothingSent();
});

it('espera SIGEF tem prazo fixo serializado e não muda tentativas de fontes sem robô', function () {
    config(['sigef.provider' => 'rpa_sigef_parcelas', 'sigef.habilitado' => true,
        'sigef.detalhes.provider' => 'rpa_sigef_detalhes', 'sigef.detalhes.habilitado' => true,
        'consultas.lote.stale_minutos' => 20]);
    $criar = fn ($fontes, $somente = null) => new ProcessarConsultaJob(loteId: 1, alvoTipo: 'participante',
        alvoId: 1, userId: 1, tabId: 'fila-sigef', consultasIncluidas: $fontes, alvo: [], etapas: [], somenteFontes: $somente);
    $this->freezeTime();
    $job = $criar(['sigef_parcelas', 'sigef_detalhes_parcela']);
    $prazo = $job->retryUntil()->getTimestamp();
    expect($prazo)->toBe(now()->addMinutes(20)->getTimestamp())->and($job->maxExceptions)->toBe(3);
    $this->travel(5)->minutes();
    expect(unserialize(serialize($job))->retryUntil()->getTimestamp())->toBe($prazo);
    foreach ([$criar(['cadastro']), $criar(['sigef_parcelas'], ['cadastro'])] as $outro) {
        expect($outro->retryUntil())->toBeNull()->and($outro->tries)->toBe(3)
            ->and(count($outro->middleware()))->toBe(1);
    }
    config(['sigef.provider' => 'infosimples', 'sigef.detalhes.provider' => 'infosimples']);
    $legado = $criar(['sigef_parcelas', 'sigef_detalhes_parcela']);
    expect($legado->retryUntil())->toBeNull()->and(count($legado->middleware()))->toBe(1);
});

it('custo próprio preço público API e exceção do acordo continuam independentes', function () {
    $this->seed([Database\Seeders\SubscriptionPlanSeeder::class, Database\Seeders\PlanoPersonalizadoSeeder::class]);
    config(['sigef.detalhes.provider' => 'rpa_sigef_detalhes', 'sigef.detalhes.habilitado' => true,
        'rpa.token' => 'teste', 'rpa.ativo' => true,
        'advocacia.fontes_publicas_liberadas' => ['sigef_detalhes_parcela']]);
    $user = App\Models\User::factory()->create(['trial_used' => true, 'trial_expires_at' => now()->subDay()]);
    $chave = 'sigef_detalhes_parcela';
    $codigo = json_decode(file_get_contents(base_path('tests/Fixtures/Sigef/detalhes-rpa.json')), true)['codigo_parcela_consultado'];
    expect(App\Support\Consultas\CustoFonte::de($chave))->toBe(0.0)
        ->and(app(App\Services\Advocacia\CatalogoFontesAvulsas::class)->precoDe($chave, [], $user->id))->toBeGreaterThan(0.0);
    App\Models\AccountSubscription::create(['user_id' => $user->id,
        'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', 'enterprise')->value('id'),
        'status' => 'ativa', 'ciclo' => 'mensal']);
    foreach ([[], ['canal' => 'api']] as $canal) {
        expect(app(App\Services\Advocacia\CatalogoFontesAvulsas::class)->precoDe($chave, $canal + ['parcela_codigo' => $codigo], $user->id))->toBe(0.0);
    }
    $admin = App\Models\User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin)->post('/app/admin/usuarios/'.$user->id.'/assinatura', [
        'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', 'personalizado')->value('id'),
        'status' => 'ativa', 'ciclo' => 'mensal', 'iniciada_em' => now()->toDateTimeString(),
        'termina_em' => now()->addDays(30)->toDateTimeString(),
        'motivo' => 'Teste de preço da fonte própria SIGEF',
        'condicoes' => ['modo_consultas' => 'custo', 'cenprot_liberado' => false,
            'fontes' => [$chave => ['modo' => 'fixo', 'valor' => 0.55]]],
    ])->assertSessionHasNoErrors()->assertRedirect();
    foreach ([[], ['canal' => 'api']] as $canal) {
        expect(app(App\Services\Advocacia\CatalogoFontesAvulsas::class)->precoDe($chave, $canal + ['parcela_codigo' => $codigo], $user->id))->toBe(0.55);
    }
});

it('smoke real opt-in de detalhes arquiva PDF novo e persiste patrimônio', function () {
    config(['sigef.detalhes.provider' => 'rpa_sigef_detalhes', 'sigef.detalhes.habilitado' => true,
        'advocacia.fontes_publicas_liberadas' => ['sigef_detalhes_parcela'],
        'consultas.comprovantes.arquivar' => true]);
    expect(config('database.connections.pgsql.database'))->toBe('oficialdata_test');
    [$loteId, $pid, $userId] = montarLoteParticipante();
    $codigo = 'dca4a53a-236c-439e-aaa6-d2bb66a5e179';
    App\Models\Participante::findOrFail($pid)->update(['documento' => '14972350000124']);
    ProcessarConsultaJob::dispatchSync(loteId: $loteId, alvoTipo: 'participante', alvoId: $pid, userId: $userId,
        tabId: 'sigef-smoke-real', consultasIncluidas: ['sigef_detalhes_parcela'],
        alvo: ['documento' => '14972350000124', 'tipo_pessoa' => 'PJ', 'parcela_codigo' => $codigo],
        etapas: [], somenteFontes: ['sigef_detalhes_parcela'], precosVenda: ['sigef_detalhes_parcela' => 0]);
    app(FecharLoteService::class)->fechar($loteId);
    $resultado = ConsultaResultado::where('consulta_lote_id', $loteId)->firstOrFail();
    $bloco = $resultado->resultado_dados['sigef_detalhes_parcela'];
    $evidencias = getenv('SIGEF_EVIDENCIAS_DIR') ?: '/tmp';
    file_put_contents($evidencias.'/sigef-detalhes-job-real.json', json_encode($bloco, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['codigo_parcela'])->toBe($codigo)->and($bloco['matricula'])->toBe('4528')
        ->and($bloco['registro_confirmado'])->toBeFalse();
    $pdf = Storage::disk('local')->get($bloco['comprovante_arquivo']);
    expect($pdf)->toStartWith('%PDF-');
    file_put_contents($evidencias.'/sigef-detalhes-job-real.pdf', $pdf);
    $bem = BemEncontrado::where('user_id', $userId)->sole();
    expect($bem->identificador)->toBe($codigo)->and($bem->vinculo)->toBe(Bem::VINCULO_DETENTOR)
        ->and($bem->detalhes['registro_confirmado'])->toBeFalse();
})->skip(getenv('SIGEF_DETALHES_SMOKE_REAL') !== '1', 'Exige preparação paga no ledger e origem disponível.');

it('job arquiva PDF próprio e enriquece patrimônio sem promover vínculo ou repetir a descoberta', function () {
    config(['sigef.detalhes.provider' => 'rpa_sigef_detalhes', 'sigef.detalhes.habilitado' => true,
        'rpa.token' => 'teste', 'rpa.ativo' => true, 'sigef.base_url' => 'http://sigef-teste:3000',
        'advocacia.fontes_publicas_liberadas' => ['sigef_detalhes_parcela'],
        'consultas.comprovantes.arquivar' => true]);
    Storage::fake('local');
    $r = json_decode(file_get_contents(base_path('tests/Fixtures/Sigef/detalhes-rpa.json')), true);
    $codigo = $r['codigo_parcela_consultado'];
    $nomePdf = 'rpa/sigef/teste-job-'.Illuminate\Support\Str::uuid().'.pdf';
    $r['arquivo'] = $nomePdf;
    $path = storage_path('app/'.$nomePdf);
    Illuminate\Support\Facades\File::ensureDirectoryExists(dirname($path));
    $pdf = "%PDF-1.4\n%fixture sem chamada real\n%%EOF\n";
    file_put_contents($path, $pdf);
    [$loteId, $pid, $userId] = montarLoteParticipante();
    $avisoDuranteChamada = null;
    Http::fake(['sigef-teste:3000/sigef/parcelas/detalhes' => function () use ($r, $userId, &$avisoDuranteChamada) {
        $snapshot = Illuminate\Support\Facades\Cache::get("progresso:{$userId}:tab-test");
        $avisoDuranteChamada = $snapshot['fonte_aviso_lento'] ?? null;

        return Http::response($r);
    }]);
    Http::preventStrayRequests();
    try {
        // A descoberta anterior já criou esse bem; detalhe deve enriquecer a mesma chave.
        $anterior = ConsultaResultado::create(['consulta_lote_id' => $loteId, 'participante_id' => $pid,
            'user_id' => $userId, 'consultado_em' => now(), 'resultado_dados' => ['sigef_parcelas' => [
                'status' => 'Positiva', 'parcelas' => [['codigo_parcela' => $codigo,
                    'nome' => 'Fazenda', 'matricula' => '4528 (1 de 12)', 'cns' => '06.354-5']],
            ]]]);
        app(PatrimonioService::class)->persistir($anterior);
        ProcessarConsultaJob::dispatchSync(loteId: $loteId, alvoTipo: 'participante', alvoId: $pid, userId: $userId,
            tabId: 'tab-test', consultasIncluidas: ['sigef_detalhes_parcela'],
            alvo: ['documento' => '19131243000197', 'tipo_pessoa' => 'PJ', 'parcela_codigo' => $codigo],
            etapas: [], somenteFontes: ['sigef_detalhes_parcela'], precosVenda: ['sigef_detalhes_parcela' => 0]);
        // O aviso próprio já precisa estar visível enquanto a origem é chamada,
        // sem herdar os 1–2 minutos da revenda nem esperar o fim para avisar.
        expect($avisoDuranteChamada)->toContain('2 segundos', '30 a 89 segundos', 'fila')
            ->not->toContain('1–2 minutos');
        app(FecharLoteService::class)->fechar($loteId);
        $resultado = ConsultaResultado::where('consulta_lote_id', $loteId)->first();
        $b = $resultado->resultado_dados['sigef_detalhes_parcela'];
        expect($b['matricula'])->toBe('4528')->and($b['registro_confirmado'])->toBeFalse()
            ->and($b['comprovante_arquivo'])->toStartWith('comprovantes/'.$userId.'/');
        Storage::disk('local')->assertExists($b['comprovante_arquivo']);
        expect(Storage::disk('local')->get($b['comprovante_arquivo']))->toBe($pdf);
        $bens = BemEncontrado::where('user_id', $userId)->get();
        expect($bens)->toHaveCount(1)->and($bens[0]->identificador)->toBe($codigo)
            ->and($bens[0]->confianca)->toBe(Bem::CONFIANCA_REGISTRO_OFICIAL)
            ->and($bens[0]->vinculo)->toBe(Bem::VINCULO_DETENTOR)
            ->and($bens[0]->detalhes['matricula'])->toBe('4528')
            ->and($bens[0]->detalhes['registro_confirmado'])->toBeFalse()
            ->and($bens[0]->detalhes['codigo_imovel'])->toBe('0000357789400');
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r->data() === ['codigo_parcela' => $codigo]);
    } finally {
        unlink($path);
    }
});
