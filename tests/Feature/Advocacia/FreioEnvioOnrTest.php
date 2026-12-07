<?php

use App\Models\CertidaoPedido;
use App\Models\User;
use App\Services\Consultas\Cartorio\CertidaoRiTipoPedido;
use App\Support\Consultas\FreioEnvioOnr;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * 🔴 O freio das certidões por tipo e da qualificada conta só envio TRAVADO (07/12/2026, decisão do
 * Felipe): uma rajada normal de 11 pedidos recusava o 11º sem defeito nenhum.
 */
function envioCtipo(int $userId, array $correlacao, string $estado = CertidaoRiTipoPedido::ENVIANDO): CertidaoPedido
{
    return CertidaoPedido::create([
        'user_id' => $userId,
        'alvo_tipo' => 'cliente',
        'alvo_documento' => '63112970000107',
        'tipo' => CertidaoRiTipoPedido::tipos()[0],
        'slug_obter' => 'onr/certidao-tipo',
        'estado' => $estado,
        'correlacao' => $correlacao,
        'tentativas' => 0,
        'solicitado_em' => now(),
    ]);
}

it('conta só o envio parado além do tempo, em conferência humana ou sem data', function () {
    $u = User::factory()->create();
    envioCtipo($u->id, ['confirmado_em' => now()->toIso8601String()]);
    envioCtipo($u->id, ['confirmado_em' => now()->subMinutes(10)->toIso8601String()]);
    envioCtipo($u->id, ['confirmado_em' => now()->subMinutes(31)->toIso8601String()]);
    envioCtipo($u->id, ['confirmado_em' => now()->toIso8601String(), 'ctipo_conferencia_humana' => true]);
    envioCtipo($u->id, []);
    // Protocolado não é envio: fora da conta.
    envioCtipo($u->id, ['confirmado_em' => now()->subDays(2)->toIso8601String()], 'ctipo_aguarda');

    expect(FreioEnvioOnr::travados(CertidaoRiTipoPedido::tipos(), CertidaoRiTipoPedido::ENVIANDO, 'ctipo_conferencia_humana', 30))
        ->toBe(3);
});
