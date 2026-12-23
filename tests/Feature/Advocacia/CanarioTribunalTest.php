<?php

use App\Console\Commands\CanarioTribunalCommand;
use App\Models\AdminPendencia;
use App\Models\IntegracaoStatus;
use App\Models\ProvedorCusto;
use App\Models\User;
use App\Notifications\CanarioTribunalQuebrouAdmin;
use App\Services\Captcha\CapSolver;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\EsajProcessosFonteBase;
use App\Services\Consultas\Providers\EsajProvider;
use App\Services\Consultas\Saude\FonteSaudeService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Canário de tribunal — `consulta:canario-tribunal`.
 *
 * 🔴 Por que existe: em 2026-09-12 o TJSP ficou DOIS DIAS sem entregar e nada no sistema soube. A
 * última consulta de cliente tinha sido em 10/09, e o desfecho honesto (`retry`) não vira alarme
 * sozinho. Spec: `docs/verticais/advocacia/conferencia-tribunais.md`, seção "Vivacidade".
 *
 * Os invariantes que a spec fixou, e que estes testes travam:
 *
 *   • 2 a 3 alvos por fonte, e o alarme só quando TODOS falham — a lição do Bradesco, que sumiu do
 *     2º grau de TJAL e TJMS enquanto o Itaú respondia nos mesmos portais;
 *   • nunca assertar contagem — "devolveu acervo", não "devolveu 495";
 *   • forma quebrada tira da venda na PRIMEIRA; origem sem resposta só na TERCEIRA seguida (a lição
 *     da CNDT, em que nó ruim de proxy tirava a fonte do catálogo com o portal intacto).
 */
const CANARIO_ITAU = '60701190000104';
const CANARIO_INSS = '29979036000140';

beforeEach(function () {
    Cache::flush();
    Notification::fake();
    Http::preventStrayRequests();
    User::factory()->create(['is_admin' => true]);

    config([
        'advocacia.fontes_publicas_liberadas' => ['tjsp_esaj_segundo_grau'],
        'consultas.providers.esaj.portais.tjsp' => [
            'url' => 'https://esaj.test',
            'cadernos' => ['segundo-grau' => 'cposg'],
        ],
        'consultas.providers.esaj.pausa_ms' => 0,
        'consultas.saude.ativo' => true,
        'consultas.canario_tribunal.ativo' => true,
        'consultas.canario_tribunal.alvos' => ['tjsp_esaj_segundo_grau' => [CANARIO_ITAU, CANARIO_INSS]],
    ]);

    // O portal falso é registrado UMA vez e lê o estado daqui. `Http::fake` EMPILHA stubs e o
    // primeiro que responde vence — re-fakear no meio do teste não trocaria o portal.
    $GLOBALS['canario_portal'] = [];
    $GLOBALS['canario_http'] = null;
    $fixture = fn (string $nome) => file_get_contents(base_path("tests/Fixtures/Esaj/{$nome}"));

    Http::fake(function (Request $request) use ($fixture) {
        // Gancho para o teste que precisa de OUTRO portal (o do captcha): stubs empilhados não se
        // substituem, então quem quer outro comportamento entrega um handler aqui.
        if ($GLOBALS['canario_http'] !== null) {
            return ($GLOBALS['canario_http'])($request);
        }

        $url = $request->url();

        if (str_contains($url, '/show.do')) {
            return Http::response($fixture('tjsp_cposg_ficha.html'));
        }

        if (str_contains($url, 'carregarMovimentacoesAjax.do')) {
            return Http::response($fixture('tjsp_cposg_movimentacoes.html'));
        }

        foreach ($GLOBALS['canario_portal'] as $documento => $desfecho) {
            if (str_contains($url, 'dePesquisa='.$documento)) {
                return match ($desfecho) {
                    'acervo' => Http::response($fixture('tjsp_cposg_relacao_documento.html')),
                    'vazio' => Http::response($fixture('tjsp_cposg_sem_resultado.html')),
                    'forma' => Http::response('<html><body><h1>Portal renovado</h1></body></html>'),
                    'fora' => Http::response('', 503),
                };
            }
        }

        return Http::response('', 404);
    });

    IntegracaoStatus::updateOrCreate(['chave' => 'tjsp_esaj_segundo_grau'], [
        'nome' => 'TJSP 2º grau',
        'grupo' => 'processual',
        'status' => IntegracaoStatus::STATUS_OPERACIONAL,
        'origem' => IntegracaoStatus::ORIGEM_AUTO,
    ]);
});

/**
 * O portal do TJSP responde conforme o DOCUMENTO buscado.
 *
 * @param  array<string, 'acervo'|'vazio'|'forma'|'ocupado'|'fora'>  $porDocumento
 */
function portalTjspCanario(array $porDocumento): void
{
    $GLOBALS['canario_portal'] = $porDocumento;
}

function buscasDoCanario(): int
{
    return collect(Http::recorded())->filter(fn ($par) => str_contains($par[0]->url(), '/search.do'))->count();
}

function statusTjspSegundoGrau(): IntegracaoStatus
{
    return IntegracaoStatus::where('chave', 'tjsp_esaj_segundo_grau')->sole();
}

/** A fonte continua À VENDA? É o que o canário promete não mexer antes da hora. */
function tjspSegundoGrauVendendo(): bool
{
    return ! app(FonteRegistry::class)->indisponivel('tjsp_esaj_segundo_grau');
}

it('passa com acervo no PRIMEIRO alvo e não gasta o segundo', function () {
    portalTjspCanario([CANARIO_ITAU => 'acervo', CANARIO_INSS => 'acervo']);

    $this->artisan('consulta:canario-tribunal')->assertExitCode(0);

    expect(buscasDoCanario())->toBe(1)
        ->and(statusTjspSegundoGrau()->status)->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
});

it('🔴 um alvo vazio NÃO acusa — basta um alvo com acervo (a lição do Bradesco)', function () {
    portalTjspCanario([CANARIO_ITAU => 'vazio', CANARIO_INSS => 'acervo']);

    $this->artisan('consulta:canario-tribunal')->assertExitCode(0);

    expect(statusTjspSegundoGrau()->status)->toBe(IntegracaoStatus::STATUS_OPERACIONAL)
        ->and(AdminPendencia::count())->toBe(0);
    Notification::assertNothingSent();
});

it('todos os alvos vazios tiram a fonte da venda na PRIMEIRA corrida', function () {
    portalTjspCanario([CANARIO_ITAU => 'vazio', CANARIO_INSS => 'vazio']);

    $this->artisan('consulta:canario-tribunal')->assertExitCode(1);

    $linha = statusTjspSegundoGrau();

    expect($linha->status)->toBe(IntegracaoStatus::STATUS_FORA)
        ->and($linha->motivo_auto)->toStartWith(FonteSaudeService::MOTIVO_CANARIO)
        ->and($linha->motivo_auto)->toContain(CanarioTribunalCommand::RELACAO_VAZIA);
});

it('página que o leitor não reconhece tira a fonte da venda na PRIMEIRA', function () {
    portalTjspCanario([CANARIO_ITAU => 'forma', CANARIO_INSS => 'forma']);

    $this->artisan('consulta:canario-tribunal')->assertExitCode(1);

    expect(statusTjspSegundoGrau()->status)->toBe(IntegracaoStatus::STATUS_FORA)
        ->and(statusTjspSegundoGrau()->motivo_auto)->toContain(CanarioTribunalCommand::FORMA_INESPERADA);
});

it('🔴 origem sem resposta NÃO derruba na primeira nem na segunda — só na TERCEIRA seguida', function () {
    portalTjspCanario([CANARIO_ITAU => 'fora', CANARIO_INSS => 'fora']);

    $this->artisan('consulta:canario-tribunal')->assertExitCode(1);
    expect(tjspSegundoGrauVendendo())->toBeTrue();

    $this->artisan('consulta:canario-tribunal')->assertExitCode(1);
    expect(tjspSegundoGrauVendendo())->toBeTrue();

    $this->artisan('consulta:canario-tribunal')->assertExitCode(1);
    expect(statusTjspSegundoGrau()->status)->toBe(IntegracaoStatus::STATUS_FORA)
        ->and(statusTjspSegundoGrau()->motivo_auto)->toContain(CanarioTribunalCommand::ORIGEM_SEM_RESPOSTA);
});

it('🔴 TRÊS alvos sem resposta numa corrida só NÃO derrubam — o canário não vota no breaker', function () {
    // O `fora` do breaker pede 3 alvos DISTINTOS em 10 min. O canário tenta 3 alvos em ~90 s por
    // construção: se votasse, toda corrida de rede ruim derrubaria a fonte na PRIMEIRA, e a regra das
    // 3 corridas seguidas seria código morto justamente no TJSP, que tem 3 alvos.
    config()->set('consultas.canario_tribunal.alvos.tjsp_esaj_segundo_grau', [CANARIO_ITAU, CANARIO_INSS, '90400888000142']);
    portalTjspCanario([CANARIO_ITAU => 'fora', CANARIO_INSS => 'fora', '90400888000142' => 'fora']);

    $this->artisan('consulta:canario-tribunal')->assertExitCode(1);

    expect(tjspSegundoGrauVendendo())->toBeTrue();
});

it('corrida verde ZERA a contagem de falhas de rede — as 3 precisam ser seguidas', function () {
    portalTjspCanario([CANARIO_ITAU => 'fora', CANARIO_INSS => 'fora']);
    $this->artisan('consulta:canario-tribunal');
    $this->artisan('consulta:canario-tribunal');

    portalTjspCanario([CANARIO_ITAU => 'acervo']);
    $this->artisan('consulta:canario-tribunal')->assertExitCode(0);

    portalTjspCanario([CANARIO_ITAU => 'fora', CANARIO_INSS => 'fora']);
    $this->artisan('consulta:canario-tribunal');
    $this->artisan('consulta:canario-tribunal');

    expect(tjspSegundoGrauVendendo())->toBeTrue();
});

it('alvo vazio + alvo sem resposta é REDE, não forma — não derruba na primeira', function () {
    // Só um alvo respondeu, e respondeu vazio: não está provado que o portal parou de achar.
    portalTjspCanario([CANARIO_ITAU => 'vazio', CANARIO_INSS => 'fora']);

    $this->artisan('consulta:canario-tribunal')->assertExitCode(1);

    expect(tjspSegundoGrauVendendo())->toBeTrue();
});

it('a corrida verde reabre o que o canário derrubou', function () {
    portalTjspCanario([CANARIO_ITAU => 'forma', CANARIO_INSS => 'forma']);
    $this->artisan('consulta:canario-tribunal');
    expect(statusTjspSegundoGrau()->status)->toBe(IntegracaoStatus::STATUS_FORA);

    portalTjspCanario([CANARIO_ITAU => 'acervo']);
    $this->artisan('consulta:canario-tribunal')->assertExitCode(0);

    expect(statusTjspSegundoGrau()->status)->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
});

it('quando a fonte sai do catálogo: UMA pendência no kanban e UM aviso ao admin', function () {
    portalTjspCanario([CANARIO_ITAU => 'forma', CANARIO_INSS => 'forma']);

    $this->artisan('consulta:canario-tribunal');
    $this->artisan('consulta:canario-tribunal');

    expect(AdminPendencia::count())->toBe(1)
        ->and(AdminPendencia::sole()->titulo)->toContain('TJSP');
    Notification::assertSentTimes(CanarioTribunalQuebrouAdmin::class, 1);
});

/**
 * 🔴 O canário não vota no breaker, mas PAGA como qualquer um — e o que paga tem de aparecer.
 *
 * O 1º grau do TJMS exige reCAPTCHA e queima ~R$ 0,01 de solve por busca. Sem esta linha o gasto
 * some do ledger, e a margem daquela fonte mostra custo zero (foi o buraco achado no e-2-e de
 * 2026-09-12, que valia também para consulta de cliente).
 *
 * O caminho é o REAL, com captcha resolvido — `price` só nasce > 0 quando o solve acontece de fato.
 */
it('🔴 o solve que a corrida gastar entra em provedor_custos, marcado como canário', function () {
    config([
        'advocacia.fontes_publicas_liberadas' => ['tjms_esaj_primeiro_grau'],
        'consultas.providers.esaj.portais.tjms' => [
            'url' => 'https://tjms.test',
            'captcha_pronto' => true,
            'custo_captcha' => 0.01,
            'cadernos' => ['primeiro-grau' => 'cpopg5'],
        ],
        'consultas.canario_tribunal.alvos' => ['tjms_esaj_primeiro_grau' => [CANARIO_ITAU, CANARIO_INSS]],
    ]);

    IntegracaoStatus::updateOrCreate(['chave' => 'tjms_esaj_primeiro_grau'], [
        'nome' => 'TJMS 1º grau', 'grupo' => 'processual',
        'status' => IntegracaoStatus::STATUS_OPERACIONAL, 'origem' => IntegracaoStatus::ORIGEM_AUTO,
    ]);

    $formulario = '<html><body><form id="formConsulta" method="GET" action="/cpopg5/search.do">'
        .'<input type="hidden" name="_csrf" value="TOKEN-CSRF"/><input type="hidden" name="uuidCaptcha" value=""/>'
        .'<input type="hidden" name="recaptcha_response_token" id="id_recaptcha_response_token"/></form>'
        ."<script>grecaptcha.execute('SITEKEY', {action: 'consulta'}).then(function (t) {});</script></body></html>";

    $GLOBALS['canario_http'] = function ($request) use ($formulario) {
        $url = urldecode($request->url());

        return match (true) {
            str_contains($url, 'captchaControleAcesso.do') => Http::response('{"uuidCaptcha":"uuid-teste"}'),
            str_contains($url, 'search.do') && str_contains($url, 'recaptcha_response_token=TOKEN') => Http::response(file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cpopg_relacao.html'))),
            str_contains($url, 'show.do') => Http::response(file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cpopg_ficha.html'))),
            default => Http::response($formulario),
        };
    };

    app()->instance(EsajProvider::class, new EsajProvider(capsolver: new class extends CapSolver
    {
        public function resolverRecaptchaV3(string $siteKey, string $pageUrl, string $pageAction = 'submit', ?float $scoreMinimo = null): ?string
        {
            return 'TOKEN';
        }
    }));

    $this->artisan('consulta:canario-tribunal --tribunal=tjms')->assertExitCode(0);

    $linha = ProvedorCusto::where('fonte_chave', 'tjms_esaj_primeiro_grau')->first();

    expect($linha)->not->toBeNull()
        ->and((float) $linha->custo_reais)->toBe(0.01)
        ->and($linha->provedor)->toBe('esaj')
        ->and($linha->origem)->toBe('canario');
});

it('corrida que não gastou solve não escreve linha no ledger', function () {
    portalTjspCanario([CANARIO_ITAU => 'acervo']);

    $this->artisan('consulta:canario-tribunal')->assertExitCode(0);

    expect(ProvedorCusto::count())->toBe(0);
});

it('🔴 não detalha a relação inteira: no máximo UMA ficha por corrida', function () {
    // Portal público e gratuito. O motor abre 25 fichas por relação; um canário que fizesse o
    // mesmo a cada hora, em 12 portais, seria a rajada que faz tribunal ganhar WAF.
    config()->set('consultas.providers.esaj.max_fichas', 25);
    portalTjspCanario([CANARIO_ITAU => 'acervo']);

    $this->artisan('consulta:canario-tribunal')->assertExitCode(0);

    $fichas = collect(Http::recorded())->filter(fn ($par) => str_contains($par[0]->url(), '/show.do'))->count();

    expect($fichas)->toBeLessThanOrEqual(1);
});

/**
 * 🔴 Corrida que PASSA também deixa rastro — e é o que responde "o canário rodou mesmo?".
 *
 * Sem isto só a falha aparecia no log: a corrida de 6 h dos outros 11 tribunais era indistinguível
 * de uma corrida que nunca aconteceu. E o total declarado, que é o instrumento para medir a deriva
 * do TJSP em dia útil, se perdia a cada hora.
 */
it('toda corrida registra o desfecho no log, inclusive a que passou', function () {
    Log::spy();
    portalTjspCanario([CANARIO_ITAU => 'acervo']);

    $this->artisan('consulta:canario-tribunal')->assertExitCode(0);

    Log::shouldHaveReceived('info')->withArgs(fn ($msg, $ctx = []) => $msg === 'Canário de tribunal'
        && ($ctx['fonte'] ?? '') === 'tjsp_esaj_segundo_grau'
        && ($ctx['veredito'] ?? '') === 'PASSOU'
        && array_key_exists('total_declarado', $ctx))->once();
});

it('--tribunal e --exceto recortam as fontes vigiadas', function () {
    portalTjspCanario([CANARIO_ITAU => 'acervo']);

    $this->artisan('consulta:canario-tribunal --exceto=tjsp')->assertExitCode(0);
    expect(buscasDoCanario())->toBe(0);

    $this->artisan('consulta:canario-tribunal --tribunal=tjsp')->assertExitCode(0);
    expect(buscasDoCanario())->toBe(1);
});

it('o eproc do TRF6 fica fora — herda a base e-SAJ, mas cada busca paga captcha', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['trf6_eproc_processos']);

    $this->artisan('consulta:canario-tribunal')->assertExitCode(0);

    expect(Http::recorded())->toBeEmpty();
});

it('fonte que não está pronta (não liberada) não é vigiada', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);
    portalTjspCanario([CANARIO_ITAU => 'forma']);

    $this->artisan('consulta:canario-tribunal')->assertExitCode(0);

    expect(buscasDoCanario())->toBe(0);
});

/**
 * 🔴 A garantia para as fontes FUTURAS. Fonte e-SAJ nova sem alvo declarado recebe vermelho, não
 * silêncio — foi a fiação faltando que deixou a Pesquisa Prévia vendendo com o ONR quebrado.
 */
it('toda fonte e-SAJ registrada declara 2+ alvos, e nenhum começa com zero', function () {
    $alvos = (array) require base_path('config/consultas.php');
    $alvos = $alvos['canario_tribunal']['alvos'];

    $esaj = collect(app(FonteRegistry::class)->todas())
        // O `trf6_eproc_processos` herda a base mas fala com o eproc (captcha pago): fora do canário.
        ->filter(fn ($fonte) => $fonte instanceof EsajProcessosFonteBase && $fonte->provider() === 'esaj')
        ->map(fn ($fonte) => $fonte->chave())
        ->values();

    expect($esaj)->toHaveCount(12);

    foreach ($esaj as $chave) {
        expect(count($alvos[$chave] ?? []))->toBeGreaterThanOrEqual(2, "A fonte `{$chave}` não declara 2 alvos para o canário.");

        foreach ($alvos[$chave] as $documento) {
            // O 2º grau de TJSP, TJAL e TJMS é cego para documento começado em zero: um alvo
            // assim voltaria vazio com o portal saudável.
            expect($documento)->not->toStartWith('0', "Alvo `{$documento}` da fonte `{$chave}` começa com zero.");
        }
    }
});

it('agenda: TJSP de hora em hora, os demais tribunais a cada 6 h', function () {
    $eventos = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())
        ->filter(fn ($e) => str_contains($e->command ?? '', 'consulta:canario-tribunal'))
        ->mapWithKeys(fn ($e) => [trim(substr($e->command, strpos($e->command, 'consulta:canario-tribunal'))) => $e->expression]);

    expect($eventos->all())->toBe([
        'consulta:canario-tribunal --tribunal=tjsp' => '27 * * * *',
        'consulta:canario-tribunal --exceto=tjsp' => '44 */6 * * *',
    ]);
});

/**
 * 🔴 Fonte JÁ fora de venda por decisão nossa: o canário mede, registra e para aí.
 *
 * `advocacia.fontes_em_manutencao` é o quarto jeito de "não vender" e o único que o
 * `FonteRegistry::indisponivel()` não enxerga — ele lê `fontes_pausadas` + breaker, e manutenção
 * comercial mora noutra lista. Sem esta parada o canário seguia "tirando da venda" o que já não
 * vende e abrindo pendência a cada queda: o TJSP 1º grau, posto em manutenção em 2026-09-13 por
 * ser intermitente, teria aberto 15 pendências em 24 h (foi assim que nasceram a #24 e a #26).
 *
 * ⚠️ Mas ele CONTINUA medindo, e é a metade que importa: a série de `veredito`/`segundos` no log é
 * o único instrumento que dirá quando a origem estabilizou e a fonte pode voltar à venda.
 */
it('🔴 fonte em manutenção comercial: continua medindo, para de derrubar e de avisar', function () {
    config()->set('advocacia.fontes_em_manutencao', ['tjsp_esaj_segundo_grau']);
    Log::spy();
    // `forma` é o desfecho mais severo — derrubaria na PRIMEIRA corrida se a fonte estivesse à venda.
    portalTjspCanario([CANARIO_ITAU => 'forma', CANARIO_INSS => 'forma']);

    // Exit 0: a corrida está certa, a fonte é que não está à venda. Marcar falha de hora em hora
    // transformaria o código de saída num alarme permanente — o mesmo ruído da pendência repetida.
    $this->artisan('consulta:canario-tribunal')->assertExitCode(0);

    expect(statusTjspSegundoGrau()->status)->toBe(IntegracaoStatus::STATUS_OPERACIONAL)
        ->and(AdminPendencia::count())->toBe(0);
    Notification::assertNothingSent();

    // A medição aconteceu: a busca saiu e o veredito foi para o log.
    expect(buscasDoCanario())->toBe(2);
    Log::shouldHaveReceived('info')->withArgs(fn ($msg, $ctx = []) => $msg === 'Canário de tribunal'
        && ($ctx['fonte'] ?? '') === 'tjsp_esaj_segundo_grau'
        && ($ctx['veredito'] ?? '') === CanarioTribunalCommand::FORMA_INESPERADA)->once();
});

it('fonte em manutenção comercial não acumula streak de rede — nada a derrubar', function () {
    config()->set('advocacia.fontes_em_manutencao', ['tjsp_esaj_segundo_grau']);
    portalTjspCanario([CANARIO_ITAU => 'fora', CANARIO_INSS => 'fora']);

    // Três corridas seguidas sem resposta derrubariam uma fonte à venda. Esta não vende.
    $this->artisan('consulta:canario-tribunal')->assertExitCode(0);
    $this->artisan('consulta:canario-tribunal')->assertExitCode(0);
    $this->artisan('consulta:canario-tribunal')->assertExitCode(0);

    expect(statusTjspSegundoGrau()->status)->toBe(IntegracaoStatus::STATUS_OPERACIONAL)
        ->and(AdminPendencia::count())->toBe(0);
});

it('corrida verde deixa a prova de vida do tribunal', function () {
    portalTjspCanario([CANARIO_ITAU => 'acervo', CANARIO_INSS => 'acervo']);

    $this->artisan('consulta:canario-tribunal')->assertExitCode(0);

    expect(App\Services\Consultas\Saude\ProvaDeVida::canario('tjsp_esaj_segundo_grau'))->not->toBeNull();
});

it('relação vazia não deixa prova de vida do tribunal', function () {
    portalTjspCanario([CANARIO_ITAU => 'vazio', CANARIO_INSS => 'vazio']);

    $this->artisan('consulta:canario-tribunal')->assertExitCode(1);

    expect(App\Services\Consultas\Saude\ProvaDeVida::canario('tjsp_esaj_segundo_grau'))->toBeNull();
});
