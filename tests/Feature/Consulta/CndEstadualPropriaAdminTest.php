<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\Account;
use App\Models\AccountMember;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FecharLoteService;
use App\Services\SaldoService;
use App\Support\AccountContext;
use App\Support\Consultas\CndEstadualAdministrativa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Bus::fake();
    Http::preventStrayRequests();
    Storage::fake('local');
    config(['consulta_alvo.publico' => true, 'consultas.infosimples_ativo' => true,
        'consultas.providers.infosimples.token' => 'teste', 'consultas.janelas_portal' => [],
        'advocacia.fontes_publicas_liberadas' => [], 'advocacia.fontes_em_manutencao' => []]);
    $this->user = User::factory()->create(['is_admin' => true]);
    Account::firstOrCreate(['owner_user_id' => $this->user->id], ['nome' => 'Teste CND própria']);
    $this->alvo = Cliente::forceCreate(['user_id' => $this->user->id, 'documento' => '63112970000107',
        'nome' => 'OficialData', 'razao_social' => 'OficialData', 'tipo_pessoa' => 'PJ', 'uf' => 'GO']);
    app(SaldoService::class)->add($this->user, 100, type: 'manual_add');
    $this->actingAs($this->user);
    // Reserva durável em diretório exclusivo da suíte, sem tocar intenções de produção.
    app()->instance(App\Services\Api\IntencaoCndEstadual::class,
        new App\Services\Api\IntencaoCndEstadual(sys_get_temp_dir().'/estadual-admin-'.Illuminate\Support\Str::uuid()));
});

function pedidoEstadualAdmin(Cliente $alvo, string $uf = 'GO'): array
{
    return ['fontes' => [CndEstadualAdministrativa::CHAVE], 'cliente_ids' => [$alvo->id],
        'participante_ids' => [], 'quantidade' => 1, 'tipos_pessoa' => ['PJ'], 'fluxo' => 'alvos',
        'frequencia' => 'uma_vez', 'tab_id' => (string) Illuminate\Support\Str::uuid(),
        'dados_pf' => [['tipo' => 'cliente', 'id' => $alvo->id, 'documento' => $alvo->documento,
            'tipo_pessoa' => 'PJ', 'uf' => $uf]]];
}

function jobEstadualAdmin(): ProcessarConsultaJob
{
    $job = null;
    Bus::assertBatched(function ($batch) use (&$job) {
        $job = collect($batch->jobs)->first(fn ($j) => $j instanceof ProcessarConsultaJob);

        return $job !== null;
    });

    return $job;
}

function rodarJobEstadualAdmin(ProcessarConsultaJob $job): void
{
    Auth::forgetGuards();
    app()->forgetInstance(AccountContext::class);
    app(Illuminate\Pipeline\Pipeline::class)->send($job)->through($job->middleware())
        ->then(fn ($j) => app()->call([$j, 'handle']));
    app(FecharLoteService::class)->fechar($job->loteId);
}

it('renderiza ambos cards somente para admin e conserva o campo de UF no catálogo real', function () {
    foreach (['admin' => true, 'comum' => false] as $nome => $admin) {
        $this->user->update(['is_admin' => $admin]);
        $this->actingAs($this->user);
        $response = $this->get('/app/consultas?fluxo=alvos&alvo=cliente:'.$this->alvo->id);
        expect($response->status())->toBe(200, (string) $response->headers->get('Location'));
        $html = $response->getContent();
        expect($html)->toContain('value="cnd_estadual"');
        if ($admin) {
            expect($html)->toContain('value="cnd_estadual_propria"', 'CND Estadual — própria');
        } else {
            expect($html)->not->toContain('value="cnd_estadual_propria"');
        }
        if ($dir = getenv('CND_ESTADUAL_VISUAL_DIR')) {
            if (! is_dir($dir)) {
                mkdir($dir, 0700, true);
            }
            file_put_contents($dir.'/'.$nome.'.html', $html);
            chmod($dir.'/'.$nome.'.html', 0600);
        }
    }
});

it('preserva o card comum e oculta a própria sem ator ou para usuário comum inclusive POST forjado', function () {
    $this->user->update(['is_admin' => false]);
    $catalogo = app(CatalogoFontesAvulsas::class);
    $chaves = collect($catalogo->grupos(userId: $this->user->id))->pluck('fontes')->flatten(1)->pluck('chave');
    expect($chaves)->toContain('cnd_estadual')->not->toContain(CndEstadualAdministrativa::CHAVE);
    $saldo = app(SaldoService::class)->getBalance($this->user);
    foreach (['calcular-custo', 'executar'] as $acao) {
        $this->postJson('/app/consulta/nova/fontes/'.$acao, pedidoEstadualAdmin($this->alvo))->assertUnprocessable();
    }
    expect(ConsultaLote::count())->toBe(0)->and(app(SaldoService::class)->getBalance($this->user))->toBe($saldo);
    Bus::assertNothingBatched();
    Http::assertNothingSent();
    Auth::forgetGuards();
    app()->forgetInstance(AccountContext::class);
    expect(app(CatalogoFontesAvulsas::class)->chavesDisponiveis())->not->toContain(CndEstadualAdministrativa::CHAVE);
});

it('mede acesso pelo ator e não pelo dono da conta usando a mesma instância de catálogo', function () {
    $comum = User::factory()->create(['is_admin' => false]);
    $admin = $this->user;
    $account = Account::where('owner_user_id', $admin->id)->firstOrFail();
    $member = new AccountMember(['papel' => 'admin']);
    $catalogo = app(CatalogoFontesAvulsas::class);
    app()->instance(AccountContext::class, new AccountContext($comum, $admin, $account, $member));
    expect($catalogo->chavesDisponiveis())->not->toContain(CndEstadualAdministrativa::CHAVE);
    app()->instance(AccountContext::class, new AccountContext($admin, $comum, $account, $member));
    Auth::setUser($comum);
    expect($catalogo->chavesDisponiveis())->toContain('cnd_estadual', CndEstadualAdministrativa::CHAVE);
});

it('recusa UF sem caminho próprio ou tecnicamente pendente antes da cobrança', function (string $uf) {
    $saldo = app(SaldoService::class)->getBalance($this->user);
    $this->postJson('/app/consulta/nova/fontes/executar', pedidoEstadualAdmin($this->alvo, $uf))->assertUnprocessable();
    expect(ConsultaLote::count())->toBe(0)->and(app(SaldoService::class)->getBalance($this->user))->toBe($saldo);
    Bus::assertNothingBatched();
    Http::assertNothingSent();
})->with(['', 'PE', 'SP', 'AL', 'SC', 'RR', 'RO', 'ZZ']);

it('RR só fica disponível no piloto com configuração local explícita sem reutilizar limite pago', function (array $parcial) {
    config(['rpa.sefaz_rr.base_url' => 'http://rr-admin.test', 'rpa.token' => 'token-local-rr',
        'rpa.sefaz_rr.piloto_admin' => true, 'rpa.sefaz_rr.piloto_ocr' => 'local']);
    config($parcial);
    $fonte = new App\Services\Consultas\Fontes\CndEstadualPropriaFonte;
    expect($fonte->coberturaPorUf()['RR']['estado'])->toBe($fonte::HOMOLOGACAO);
    $this->postJson('/app/consulta/nova/fontes/executar', pedidoEstadualAdmin($this->alvo, 'RR'))->assertUnprocessable();
    Http::assertNothingSent();
    Bus::assertNothingBatched();
})->with([
    'sem URL' => [['rpa.sefaz_rr.base_url' => '']],
    'sem token' => [['rpa.token' => '']],
    'sem habilitação' => [['rpa.sefaz_rr.piloto_admin' => false]],
    'OCR ausente' => [['rpa.sefaz_rr.piloto_ocr' => '']],
    '2Captcha consumido' => [['rpa.sefaz_rr.piloto_ocr' => '2captcha']],
]);

it('RR integra card administrativo e worker com arquivo isolado sem abrir gate público, transporte simulado', function () {
    config(['rpa.sefaz_rr.base_url' => 'http://rr-admin.test', 'rpa.token' => 'token-local-rr',
        'rpa.sefaz_rr.piloto_admin' => true, 'rpa.sefaz_rr.piloto_ocr' => 'local', 'consultas.comprovantes.arquivar' => true]);
    $fonte = new App\Services\Consultas\Fontes\CndEstadualPropriaFonte;
    expect($fonte->coberturaPorUf()['RR']['estado'])->toBe($fonte::DISPONIVEL)
        ->and((new App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaRrFonte)->pronta())->toBeFalse();
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazRr/negativa-original.pdf'));
    Http::fake(['rr-admin.test/sefaz-rr/certidao' => Http::response([
        'estado' => 'SUCESSO', 'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf),
    ])]);
    $pedido = pedidoEstadualAdmin($this->alvo, 'RR');
    $quote = $this->postJson('/app/consulta/nova/fontes/calcular-custo', $pedido)->assertOk()->json();
    $this->postJson('/app/consulta/nova/fontes/executar', $pedido + ['total_confirmado' => $quote['custo_total_reais']])->assertOk();
    $job = jobEstadualAdmin();
    rodarJobEstadualAdmin($job);
    $resultado = ConsultaResultado::where('consulta_lote_id', $job->loteId)->firstOrFail();
    $bloco = $resultado->resultado_dados[CndEstadualAdministrativa::CHAVE];
    expect($bloco['uf'])->toBe('RR')->and($bloco['certidao_codigo'])->toBe('0170E6')
        ->and($resultado->resultado_dados)->not->toHaveKey('cnd_estadual')
        ->and(Storage::disk('local')->get($bloco['comprovante_arquivo']))->toBe($pdf)
        ->and(config('advocacia.fontes_publicas_liberadas'))->toBe([]);
    rodarJobEstadualAdmin($job);
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r['responsavel_id'] === (string) $this->user->id
        && Illuminate\Support\Str::isUuid($r['pedido_id']));
    $url = '/app/consulta/resultado/'.$resultado->id.'/comprovante/'.CndEstadualAdministrativa::CHAVE;
    $this->actingAs($this->user)->get($url)->assertOk();
    $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
    $this->postJson('/app/consulta/nova/fontes/executar', $pedido)->assertUnprocessable();
    Http::assertSentCount(1);
});

it('admin compra pelo fluxo web e worker sem sessão entrega arquivo GO com chave isolada e sem gate público', function () {
    $pedido = pedidoEstadualAdmin($this->alvo);
    $quote = $this->postJson('/app/consulta/nova/fontes/calcular-custo', $pedido)->assertOk()->json();
    $this->postJson('/app/consulta/nova/fontes/executar', $pedido + ['total_confirmado' => $quote['custo_total_reais']])->assertOk();
    $job = jobEstadualAdmin();
    expect($job->atorEstadualAdminId)->toBe($this->user->id)
        ->and($job->somenteFontes)->toBe([CndEstadualAdministrativa::CHAVE])
        ->and($job->alvo['uf'])->toBe('GO');
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazGo/negativa.pdf'));
    Http::fake([
        'www.sefaz.go.gov.br/Certidao/Emissao/' => Http::response('<html>formulario</html>'),
        'www.sefaz.go.gov.br/Certidao/Emissao/certidao.asp' => Http::response($pdf, 200, ['Content-Type' => 'application/pdf']),
    ]);
    rodarJobEstadualAdmin($job);
    $resultado = ConsultaResultado::where('consulta_lote_id', $job->loteId)->firstOrFail();
    $bloco = $resultado->resultado_dados[CndEstadualAdministrativa::CHAVE] ?? [];
    expect($bloco['status'] ?? null)->toBe('Negativa')->and($bloco['uf'] ?? null)->toBe('GO')
        ->and($resultado->resultado_dados)->not->toHaveKey('cnd_estadual')
        ->and(config('advocacia.fontes_publicas_liberadas'))->toBe([]);
    expect($bloco['comprovante_arquivo'] ?? null)->not->toBeNull();
    Storage::disk('local')->assertExists($bloco['comprovante_arquivo']);
    expect(Storage::disk('local')->get($bloco['comprovante_arquivo']))->toBe($pdf);
    Http::assertSentCount(2);
    $this->actingAs($this->user)->get('/app/consulta/resultado/'.$resultado->id.'/comprovante/'.CndEstadualAdministrativa::CHAVE)->assertOk();
    $this->actingAs(User::factory()->create())->get('/app/consulta/resultado/'.$resultado->id.'/comprovante/'.CndEstadualAdministrativa::CHAVE)->assertNotFound();
});

it('worker recusa ator ausente ou privilégio revogado sem retentar a origem', function (bool $ausente) {
    $pedido = pedidoEstadualAdmin($this->alvo);
    $this->postJson('/app/consulta/nova/fontes/executar', $pedido)->assertOk();
    $job = jobEstadualAdmin();
    if ($ausente) {
        $job->atorEstadualAdminId = null;
    } else {
        $this->user->update(['is_admin' => false]);
    }
    rodarJobEstadualAdmin($job);
    $resultado = ConsultaResultado::where('consulta_lote_id', $job->loteId)->firstOrFail();
    expect($resultado->resultado_dados[CndEstadualAdministrativa::CHAVE]['status'] ?? null)->toBe('INDISPONIVEL');
    Http::assertNothingSent();
})->with([true, false]);

it('mantém preço e cota iguais aos da CND atual sem inserir a própria em kits', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);
    expect($catalogo->precoDe(CndEstadualAdministrativa::CHAVE, [], $this->user->id))->toBe($catalogo->precoDe('cnd_estadual', [], $this->user->id))
        ->and(App\Support\Consultas\EixoFranquia::de(CndEstadualAdministrativa::CHAVE))->toBe(App\Support\Consultas\EixoFranquia::de('cnd_estadual'))
        ->and(App\Support\Planos\EscadaPlanos::ordinaria(CndEstadualAdministrativa::CHAVE))->toBe(App\Support\Planos\EscadaPlanos::ordinaria('cnd_estadual'));
    foreach ((array) config('advocacia.kits', []) as $kit) {
        expect($kit['fontes'] ?? [])->not->toContain(CndEstadualAdministrativa::CHAVE);
    }
});

/**
 * O seletor de estados da CND Estadual passou a valer também para a própria: o lote é fatiado por
 * UF e cada fatia leva a fonte. Sem isto o card existia e a UF vinha do ENDEREÇO do alvo — um alvo
 * sediado em GO não tinha como pedir a certidão de outro estado, que é o pedido inteiro da fonte.
 */
function pedidoEstadualAdminPorSeletor(Cliente $alvo, array $ufs, array $fontes = [CndEstadualAdministrativa::CHAVE]): array
{
    return ['fontes' => $fontes, 'cliente_ids' => [$alvo->id], 'participante_ids' => [],
        'quantidade' => 1, 'tipos_pessoa' => ['PJ'], 'fluxo' => 'alvos', 'frequencia' => 'uma_vez',
        'tab_id' => (string) Illuminate\Support\Str::uuid(),
        // Sem `uf` de propósito: quem responde "em quais estados?" é o seletor.
        'dados_pf' => [['tipo' => 'cliente', 'id' => $alvo->id, 'documento' => $alvo->documento,
            'tipo_pessoa' => 'PJ', 'cnd_estadual_ufs' => $ufs]]];
}

it('executa pela seleção de estados sem exigir a UF da sede do alvo', function () {
    $pedido = pedidoEstadualAdminPorSeletor($this->alvo, ['GO']);
    $quote = $this->postJson('/app/consulta/nova/fontes/calcular-custo', $pedido)->assertOk()->json();
    $this->postJson('/app/consulta/nova/fontes/executar', $pedido + ['total_confirmado' => $quote['custo_total_reais']])->assertOk();
    $job = jobEstadualAdmin();
    expect($job->alvo['uf'])->toBe('GO')
        ->and($job->somenteFontes)->toBe([CndEstadualAdministrativa::CHAVE])
        ->and($job->atorEstadualAdminId)->toBe($this->user->id);
    expect(ConsultaLote::firstOrFail()->resultado_resumo['cnd_multiuf']['uf'] ?? null)->toBe('GO');
    Http::assertNothingSent();
});

it('fatia a seleção em um lote por estado, cada um com a sua UF', function () {
    $pedido = pedidoEstadualAdminPorSeletor($this->alvo, ['GO', 'BA']);
    $quote = $this->postJson('/app/consulta/nova/fontes/calcular-custo', $pedido)->assertOk()->json();
    $this->postJson('/app/consulta/nova/fontes/executar', $pedido + ['total_confirmado' => $quote['custo_total_reais']])->assertOk();
    $ufs = ConsultaLote::all()->map(fn ($l) => $l->resultado_resumo['cnd_multiuf']['uf'] ?? null)->sort()->values()->all();
    expect($ufs)->toBe(['BA', 'GO']);
    // Um grupo só: as duas fatias são o mesmo pedido, e o estorno/cota não se multiplica por UF.
    expect(ConsultaLote::all()->pluck('resultado_resumo.cnd_multiuf.grupo')->unique())->toHaveCount(1);
    Http::assertNothingSent();
});

it('recusa no seletor o estado sem caminho próprio, antes de cobrar', function (array $ufs) {
    $saldo = app(SaldoService::class)->getBalance($this->user);
    $this->postJson('/app/consulta/nova/fontes/executar', pedidoEstadualAdminPorSeletor($this->alvo, $ufs))->assertUnprocessable();
    expect(ConsultaLote::count())->toBe(0)->and(app(SaldoService::class)->getBalance($this->user))->toBe($saldo);
    Bus::assertNothingBatched();
    Http::assertNothingSent();
})->with([[['RO']], [['SP']], [['AL']], [['ZZ']], [[]]]);

it('deixa a revenda rodar no estado em que a própria não tem caminho, sem derrubar as duas', function () {
    $pedido = pedidoEstadualAdminPorSeletor($this->alvo, ['RO'], ['cnd_estadual', CndEstadualAdministrativa::CHAVE]);
    $quote = $this->postJson('/app/consulta/nova/fontes/calcular-custo', $pedido)->assertOk()->json();
    $this->postJson('/app/consulta/nova/fontes/executar', $pedido + ['total_confirmado' => $quote['custo_total_reais']])->assertOk();
    $job = jobEstadualAdmin();
    expect($job->alvo['uf'])->toBe('RO')
        ->and($job->somenteFontes)->toBe(['cnd_estadual']);
});

/**
 * 🔴 A trava do mapa. `UFS_COM_CAMINHO` existe para o card pintar o Brasil sem consultar origem
 * nenhuma, e é uma SEGUNDA escrita da tabela que o `CaminhoDiretoResolver` usa para executar. Duas
 * listas escritas à mão divergem no primeiro estado novo, e a divergência é silenciosa e cara:
 * mapa verde num estado que o gate recusa é promessa de entrega que não acontece.
 */
it('mantém a tabela do mapa idêntica à que o resolver usa para trocar a origem', function () {
    $resolver = app(App\Services\Consultas\CaminhoDiretoResolver::class);
    $fonte = new App\Services\Consultas\Fontes\CndEstadualPropriaFonte;
    $trocou = [];
    foreach (App\Support\Uf::TODAS as $uf) {
        if ($resolver->efetiva($fonte, ['uf' => $uf]) !== $fonte) {
            $trocou[] = $uf;
        }
    }
    sort($trocou);
    $declaradas = CndEstadualAdministrativa::UFS_COM_CAMINHO;
    sort($declaradas);
    expect($trocou)->toBe($declaradas);
    // Estado em homologação não pode estar também declarado como caminho pronto: o mapa teria
    // duas respostas para a mesma UF e a precedência decidiria por acidente.
    expect(array_intersect(array_keys(CndEstadualAdministrativa::UFS_EM_HOMOLOGACAO), $declaradas))->toBe([]);
});

it('não pinta de disponível nenhum estado que a execução recusaria', function () {
    $resolver = app(App\Services\Consultas\CaminhoDiretoResolver::class);
    $fonte = new App\Services\Consultas\Fontes\CndEstadualPropriaFonte;
    App\Support\Consultas\CoberturaUf::esquecer();
    foreach (App\Support\Consultas\CoberturaUf::de(CndEstadualAdministrativa::CHAVE) as $uf => $linha) {
        $efetiva = $resolver->efetiva($fonte, ['uf' => $uf]);
        $executaria = $efetiva !== $fonte && $efetiva->pronta();
        expect($linha['estado'] === App\Services\Consultas\Contracts\FonteCoberturaUf::DISPONIVEL)
            ->toBe($executaria, "UF {$uf}: mapa e gate discordam.");
    }
    // Todas as 27 linhas, sempre: estado ausente seria buraco sem cor no mapa.
    expect(App\Support\Consultas\CoberturaUf::de(CndEstadualAdministrativa::CHAVE))->toHaveCount(27);
});

it('devolve mapa só para fonte com recorte por estado', function () {
    App\Support\Consultas\CoberturaUf::esquecer();
    expect(App\Support\Consultas\CoberturaUf::de('cnd_estadual'))->toHaveCount(27)
        ->and(App\Support\Consultas\CoberturaUf::de('cnd_municipal'))->toBeNull()
        ->and(App\Support\Consultas\CoberturaUf::de('cadastro'))->toBeNull();
});

/**
 * O seletor de estados monta a lista a partir da tabela de cobertura que a página publica
 * (`#mapa-uf-cobertura`). Sem ela o JS cai no fallback das 27 UFs e volta a oferecer estado que o
 * backend recusa — que é justamente o que esta lista veio consertar.
 */
it('publica na página a cobertura por estado que o seletor de UFs consome', function () {
    $html = $this->get('/app/consultas?fluxo=alvos&alvo=cliente:'.$this->alvo->id)->assertOk()->getContent();
    expect($html)->toContain('id="mapa-uf-cobertura"');
    preg_match('/id="mapa-uf-cobertura">(.*?)<\/script>/s', $html, $m);
    $tabela = json_decode($m[1] ?? '{}', true);
    expect($tabela)->toHaveKey(CndEstadualAdministrativa::CHAVE)->toHaveKey('cnd_estadual');

    // A lista oferecida é exatamente a dos estados que a execução aceita — nem um a mais.
    $oferecidas = array_keys(array_filter(
        $tabela[CndEstadualAdministrativa::CHAVE]['ufs'],
        fn ($linha) => ($linha['e'] ?? null) === 'd',
    ));
    $resolver = app(App\Services\Consultas\CaminhoDiretoResolver::class);
    $fonte = new App\Services\Consultas\Fontes\CndEstadualPropriaFonte;
    $executaveis = array_values(array_filter(App\Support\Uf::TODAS, function ($uf) use ($resolver, $fonte) {
        $efetiva = $resolver->efetiva($fonte, ['uf' => $uf]);

        return $efetiva !== $fonte && $efetiva->pronta();
    }));
    sort($oferecidas);
    sort($executaveis);
    expect($oferecidas)->toBe($executaveis)->not->toBeEmpty();
});

it('não publica a cobertura da própria para quem não é admin', function () {
    $this->user->update(['is_admin' => false]);
    App\Support\Consultas\CoberturaUf::esquecer();
    $html = $this->actingAs($this->user)->get('/app/consultas?fluxo=alvos&alvo=cliente:'.$this->alvo->id)->assertOk()->getContent();
    preg_match('/id="mapa-uf-cobertura">(.*?)<\/script>/s', $html, $m);
    expect(json_decode($m[1] ?? '{}', true))->not->toHaveKey(CndEstadualAdministrativa::CHAVE)->toHaveKey('cnd_estadual');
});
