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
    $this->actingAs($admin)->get('/app/admin/fontes/tempos')
        ->assertOk()
        ->assertSee('Tempo por fonte')
        ->assertSee('Matrícula do imóvel')
        ->assertSee('2 min 5 s');

    $this->actingAs(User::factory()->create(['is_admin' => false]))
        ->get('/app/admin/fontes/tempos')
        ->assertForbidden();
});
