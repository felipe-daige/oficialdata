<?php

use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\FonteChamada;
use App\Models\User;
use App\Services\Admin\TemposFontesService;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Providers\ProviderObservado;
use App\Services\Consultas\Saude\FonteSaudeService;
use App\Services\Provedores\RegistroCustoProvedor;
use App\Services\Provedores\RegistroTempoChamada;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Tempo por fonte (2026-09-25). Até aqui nenhuma duração era guardada: "quanto demora a matrícula?"
 * foi respondido reconstruindo datas de lote à mão, com UM caso bom de amostra.
 */
uses(RefreshDatabase::class);

function providerQueDemora(?RespostaProvider $resposta, ?Throwable $erro = null): ConsultaProvider
{
    return new class($resposta, $erro) implements ConsultaProvider
    {
        public function __construct(private ?RespostaProvider $resposta, private ?Throwable $erro) {}

        public function nome(): string
        {
            return 'infosimples';
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            usleep(20_000);

            if ($this->erro !== null) {
                throw $this->erro;
            }

            return $this->resposta;
        }
    };
}

function observado(ConsultaProvider $interno): ProviderObservado
{
    return new ProviderObservado(
        $interno,
        app(FonteSaudeService::class),
        app(FonteRegistry::class),
        app(RegistroCustoProvedor::class),
        app(RegistroTempoChamada::class),
    );
}

function loteDeTempo(): ConsultaLote
{
    return ConsultaLote::create([
        'user_id' => User::factory()->create()->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 22.4, 'fontes_selecionadas' => ['registradores_matricula'],
    ]);
}

it('grava a duração de toda chamada, com a fonte e o lote do contexto', function () {
    $lote = loteDeTempo();
    $ledger = app(RegistroCustoProvedor::class);
    $ledger->contexto('consulta', $lote->id);
    $ledger->fonte('registradores_matricula');

    observado(providerQueDemora(new RespostaProvider('sucesso', 200, ['code' => 200])))
        ->consultar('registradores/matric/pedido', []);

    $ledger->esquecerContexto();

    $linha = FonteChamada::sole();
    expect($linha->fonte_chave)->toBe('registradores_matricula')
        ->and($linha->consulta_lote_id)->toBe($lote->id)
        ->and($linha->status)->toBe('sucesso')
        ->and($linha->code)->toBe(200)
        ->and($linha->origem)->toBe('consulta')
        ->and($linha->duracao_ms)->toBeGreaterThanOrEqual(20);
});

it('grava também a chamada que estourou em exceção — e a exceção segue viva', function () {
    $chamada = fn () => observado(providerQueDemora(null, new RuntimeException('cURL error 28')))
        ->consultar('registradores/matric/pedido', []);

    expect($chamada)->toThrow(RuntimeException::class, 'cURL error 28');

    expect(FonteChamada::sole()->status)->toBe('excecao')
        ->and(FonteChamada::sole()->duracao_ms)->toBeGreaterThanOrEqual(20);
});

it('calcula mediana, média, p95 e máximo por fonte só sobre as respondidas', function () {
    foreach ([1000, 2000, 3000, 4000, 100000] as $ms) {
        FonteChamada::create([
            'provedor' => 'infosimples', 'slug' => 'registradores/matric/pedido', 'fonte_chave' => 'registradores_matricula',
            'status' => 'sucesso', 'code' => 200, 'duracao_ms' => $ms, 'created_at' => now()->subDay(),
        ]);
    }
    // Falha não entra na conta das respondidas: um timeout de 9 min distorceria a mediana de quem respondeu.
    FonteChamada::create([
        'provedor' => 'infosimples', 'slug' => 'registradores/matric/pedido', 'fonte_chave' => 'registradores_matricula',
        'status' => 'retry', 'code' => 605, 'duracao_ms' => 540000, 'created_at' => now()->subDay(),
    ]);
    // Fora do período.
    FonteChamada::create([
        'provedor' => 'infosimples', 'slug' => 'registradores/matric/pedido', 'fonte_chave' => 'registradores_matricula',
        'status' => 'sucesso', 'code' => 200, 'duracao_ms' => 1, 'created_at' => now()->subDays(40),
    ]);

    $linha = collect(app(TemposFontesService::class)->porFonte(30))->firstWhere('fonte', 'registradores_matricula');

    expect($linha['chamadas'])->toBe(6)
        ->and($linha['respondidas'])->toBe(5)
        ->and($linha['mediana_ms'])->toBe(3000)
        ->and($linha['media_ms'])->toBe(22000)
        ->and($linha['max_ms'])->toBe(100000)
        ->and($linha['falhas'])->toBe(1)
        ->and($linha['falhas_media_ms'])->toBe(540000);
});

it('mede a entrega das fontes de duas etapas, do pedido ao documento', function () {
    $user = User::factory()->create();
    foreach ([2, 48] as $minutos) {
        CertidaoPedido::create([
            'user_id' => $user->id, 'alvo_tipo' => 'cliente', 'alvo_documento' => '01540022838',
            'tipo' => 'registradores_matricula', 'slug_obter' => 'registradores/matric/download',
            'estado' => CertidaoPedido::BAIXADA, 'correlacao' => ['numero_pedido' => 'VM'.$minutos],
            'tentativas' => 1, 'solicitado_em' => now()->subHours(3),
            'concluido_em' => now()->subHours(3)->addMinutes($minutos),
        ]);
    }

    $linha = collect(app(TemposFontesService::class)->entregas(30))->firstWhere('fonte', 'registradores_matricula');

    expect($linha['entregues'])->toBe(2)
        ->and($linha['mediana_s'])->toBe(25 * 60)
        ->and($linha['max_s'])->toBe(48 * 60);
});

it('a tela de tempos abre para admin e fecha para quem não é', function () {
    FonteChamada::create([
        'provedor' => 'infosimples', 'slug' => 'registradores/matric/pedido', 'fonte_chave' => 'registradores_matricula',
        'status' => 'sucesso', 'code' => 200, 'duracao_ms' => 125000, 'created_at' => now(),
    ]);

    $admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin)->get(route('app.admin.fontes', ['ver' => 'tempos']))
        ->assertOk()
        ->assertSee('Tempo por fonte')
        ->assertSee('Visualização da matrícula')
        ->assertSee('2 min 5 s');

    $this->actingAs(User::factory()->create(['is_admin' => false]))
        ->get('/app/admin/fontes/tempos')
        ->assertForbidden();
});

/**
 * Matrículas por UF (2026-11-13): "quanto demora a resposta das 3 APIs de matrícula no estado X?"
 * — pergunta recorrente de cliente. Histórico inteiro, falha e dado sujo fora.
 */
function pedidoMatriculaUf(User $user, string $tipo, ?string $uf, int $minutos, string $estado = CertidaoPedido::BAIXADA, string $inicio = '2026-11-10 13:00:00'): void
{
    CertidaoPedido::create([
        'user_id' => $user->id, 'alvo_tipo' => 'cliente', 'alvo_documento' => '01540022838',
        'tipo' => $tipo, 'slug_obter' => 'x', 'estado' => $estado, 'tentativas' => 1,
        'correlacao' => ['numero_pedido' => uniqid()], 'alvo_contexto' => $uf === null ? [] : ['uf' => $uf],
        'solicitado_em' => $inicio, 'concluido_em' => \Carbon\Carbon::parse($inicio)->addMinutes($minutos),
    ]);
}

it('agrupa a entrega das matrículas por UF e serviço', function () {
    $user = User::factory()->create();
    pedidoMatriculaUf($user, 'registradores_matricula', 'MT', 2);
    pedidoMatriculaUf($user, 'registradores_matricula', ' mt ', 4);
    pedidoMatriculaUf($user, 'registradores_matricula', 'MT', 60, CertidaoPedido::FALHOU);
    pedidoMatriculaUf($user, 'registradores_certidao', 'SC', 240);   // ter 10/11, 10h → 14h BRT
    pedidoMatriculaUf($user, 'registradores_matricula', null, 3);
    pedidoMatriculaUf($user, 'obito_registro', 'MT', 1);
    pedidoMatriculaUf($user, 'registradores_matricula', 'RJ', -5);   // sujo: descartado

    $linhas = collect(app(TemposFontesService::class)->matriculasPorUf());
    $mt = $linhas->firstWhere('uf', 'MT');

    expect($mt['servicos']['registradores_matricula']['entregues'])->toBe(2)
        ->and($mt['servicos']['registradores_matricula']['mediana_s'])->toBe(180)
        ->and($mt['servicos']['registradores_matricula']['p90_s'])->toBe(228)
        ->and($mt['servicos']['registradores_matricula']['mediana_uteis_min'])->toBeNull()
        ->and($mt['servicos']['registradores_certidao'])->toBeNull()
        ->and($linhas->firstWhere('uf', 'SC')['servicos']['registradores_certidao']['mediana_uteis_min'])->toBe(240)
        ->and($linhas->firstWhere('uf', 'RJ'))->toBeNull()
        ->and($linhas->last()['uf'])->toBe('-');
});

it('esconde o serviço da UF abaixo da amostra mínima', function () {
    $user = User::factory()->create();
    pedidoMatriculaUf($user, 'registradores_matricula', 'MT', 2);
    \App\Models\PesquisaPreviaPedido::create([
        'user_id' => $user->id, 'documento' => '01540022838', 'uf' => 'MT',
        'estado' => \App\Models\PesquisaPreviaPedido::RESPONDIDO,
        'enfileirado_em' => '2026-11-10 13:00:00', 'respondido_em' => '2026-11-10 13:01:30',
    ]);

    $tudo = collect(app(TemposFontesService::class)->matriculasPorUf())->firstWhere('uf', 'MT');
    $corte = collect(app(TemposFontesService::class)->matriculasPorUf(2))->firstWhere('uf', 'MT');

    expect($tudo['servicos']['pesquisa_previa_bens']['mediana_s'])->toBe(90)
        ->and($tudo['total'])->toBe(2)
        ->and($corte)->not->toBeNull()
        ->and($corte['servicos'])->each->toBeNull();
});

it('a tela mostra o bloco de matrículas por UF', function () {
    pedidoMatriculaUf(User::factory()->create(), 'registradores_matricula', 'MT', 0, CertidaoPedido::BAIXADA, '2026-11-10 13:00:00');
    CertidaoPedido::query()->update(['concluido_em' => '2026-11-10 13:02:05']);

    $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('app.admin.fontes', ['ver' => 'tempos']))
        ->assertOk()
        ->assertSee('Matrículas por UF')
        ->assertSee('MT, Visualização')
        ->assertSee('2 min 5 s')
        ->assertSee('Última em 10/11/2026');
});

it('UF fora do formato de duas letras cai em sem UF', function () {
    pedidoMatriculaUf(User::factory()->create(), 'registradores_matricula', 'Mato Grosso', 2);

    $linhas = collect(app(TemposFontesService::class)->matriculasPorUf());

    expect($linhas->pluck('uf')->all())->toBe([TemposFontesService::SEM_UF]);
});
