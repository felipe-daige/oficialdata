<?php

use App\Models\User;
use App\Services\Auth\CodigoCelularService;
use App\Services\Auth\VerificacaoCelularException;
use App\Services\Whatsapp\EnvioWhatsappException;
use App\Services\Whatsapp\EvolutionWhatsappService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

/** Evolution falsa: guarda os envios e devolve o código da última mensagem. */
function evolutionFalsaCelular(bool $falhar = false): object
{
    $fake = new class($falhar) extends EvolutionWhatsappService
    {
        public array $enviados = [];

        public function __construct(public bool $falhar) {}

        public function enviarTexto(string $numero, string $texto): array
        {
            if ($this->falhar) {
                throw new EnvioWhatsappException('fora do ar');
            }
            $this->enviados[] = ['numero' => $numero, 'texto' => $texto];

            return ['ok' => true];
        }

        public function ultimoCodigo(): string
        {
            preg_match('/\b(\d{6})\b/', end($this->enviados)['texto'], $m);

            return $m[1];
        }
    };
    app()->instance(EvolutionWhatsappService::class, $fake);

    return $fake;
}

function usuarioCelular(string $telefone = '67999998888'): User
{
    return User::factory()->celularNaoConfirmado()->create(['telefone' => $telefone]);
}

test('envia e confere', function () {
    $fake = evolutionFalsaCelular();
    $user = usuarioCelular();
    $servico = app(CodigoCelularService::class);

    $servico->enviar($user);

    expect($fake->enviados)->toHaveCount(1)
        ->and($fake->enviados[0]['texto'])->toBe('Código OficialData: '.$fake->ultimoCodigo().' (vale 10 min)')
        ->and($servico->conferir($user, $fake->ultimoCodigo()))->toBeTrue()
        ->and($user->fresh()->telefone_verificado_em)->not->toBeNull();
});

test('codigo errado nao confirma', function () {
    $fake = evolutionFalsaCelular();
    $user = usuarioCelular();
    $servico = app(CodigoCelularService::class);
    $servico->enviar($user);
    $errado = $fake->ultimoCodigo() === '000000' ? '111111' : '000000';

    expect($servico->conferir($user, $errado))->toBeFalse()
        ->and($user->fresh()->telefone_verificado_em)->toBeNull();
});

test('quinta tentativa errada invalida o codigo', function () {
    $fake = evolutionFalsaCelular();
    $user = usuarioCelular();
    $servico = app(CodigoCelularService::class);
    $servico->enviar($user);
    $certo = $fake->ultimoCodigo();
    $errado = $certo === '000000' ? '111111' : '000000';

    foreach (range(1, 5) as $_) {
        $servico->conferir($user, $errado);
    }

    expect($servico->conferir($user, $certo))->toBeFalse();
});

test('reenvio antes de 60s lanca', function () {
    evolutionFalsaCelular();
    $user = usuarioCelular();
    $servico = app(CodigoCelularService::class);
    $servico->enviar($user);

    expect(fn () => $servico->enviar($user))->toThrow(VerificacaoCelularException::class);
    expect($servico->segundosParaReenvio($user))->toBeGreaterThan(0);
});

test('sexto envio na hora lanca', function () {
    evolutionFalsaCelular();
    $user = usuarioCelular();
    $servico = app(CodigoCelularService::class);

    foreach (range(1, 5) as $i) {
        Carbon::setTestNow(now()->addSeconds(61));
        $servico->enviar($user);
    }
    Carbon::setTestNow(now()->addSeconds(61));

    expect(fn () => $servico->enviar($user))->toThrow(VerificacaoCelularException::class);
});

test('teto por numero vale entre usuarios', function () {
    evolutionFalsaCelular();
    $servico = app(CodigoCelularService::class);

    foreach (range(1, 5) as $_) {
        $servico->enviar(usuarioCelular());
    }

    expect(fn () => $servico->enviar(usuarioCelular()))->toThrow(VerificacaoCelularException::class);
});

test('codigo nao vale se telefone mudou', function () {
    $fake = evolutionFalsaCelular();
    $user = usuarioCelular();
    $servico = app(CodigoCelularService::class);
    $servico->enviar($user);
    $codigo = $fake->ultimoCodigo();

    $user->forceFill(['telefone' => '67988887777'])->save();

    expect($servico->conferir($user, $codigo))->toBeFalse();
});

test('falha da evolution nao grava codigo nem conta envio', function () {
    evolutionFalsaCelular(falhar: true);
    $user = usuarioCelular();
    $servico = app(CodigoCelularService::class);

    expect(fn () => $servico->enviar($user))->toThrow(VerificacaoCelularException::class);
    expect($servico->segundosParaReenvio($user))->toBe(0);

    $fake = evolutionFalsaCelular();
    $servico = app(CodigoCelularService::class);
    $servico->enviar($user);
    expect($fake->enviados)->toHaveCount(1);
});

test('telefone fixo lanca sem chamar evolution', function () {
    $fake = evolutionFalsaCelular();
    $user = usuarioCelular('6733334444');

    expect(fn () => app(CodigoCelularService::class)->enviar($user))->toThrow(VerificacaoCelularException::class);
    expect($fake->enviados)->toBeEmpty();
});

test('evolution inalcancavel vira mensagem e nao erro 500', function () {
    $fake = new class extends EvolutionWhatsappService
    {
        public function __construct() {}

        public function enviarTexto(string $numero, string $texto): array
        {
            throw new \Illuminate\Http\Client\ConnectionException('cURL error 7: Failed to connect');
        }
    };
    app()->instance(EvolutionWhatsappService::class, $fake);
    $user = usuarioCelular();
    $servico = app(CodigoCelularService::class);

    expect(fn () => $servico->enviar($user))->toThrow(VerificacaoCelularException::class);
    expect($servico->segundosParaReenvio($user))->toBe(0);
});
