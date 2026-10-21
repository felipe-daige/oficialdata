<?php

use App\Services\Consultas\Ccc\CccConsultaService;
use Illuminate\Support\Facades\Storage;

it('recusa consulta sem evidência positiva mesmo com heartbeat recente', function (string $sessao) {
    Storage::fake('local');
    Storage::disk('local')->put('rpa/ccc/status.json', json_encode([
        'ts' => now()->toIso8601String(), 'sessao' => $sessao,
    ]));
    $servico = app(CccConsultaService::class);
    expect($servico->atendenteVivo())->toBeFalse()
        ->and($servico->consultar('SP', '61301776000136', 0)['status'])->toBe('indisponivel')
        ->and(Storage::disk('local')->allFiles('rpa/ccc/pedidos'))->toBe([]);
})->with(['SEM_CONEXAO', 'DESCONHECIDA', 'EXPIRADA', 'AGUARDANDO_INTERVENCAO_HUMANA']);

it('exige heartbeat recente além da sessão positiva', function () {
    Storage::fake('local');
    foreach ([0 => true, 91 => false] as $idade => $esperado) {
        Storage::disk('local')->put('rpa/ccc/status.json', json_encode([
            'ts' => now()->subSeconds($idade)->toIso8601String(), 'sessao' => 'VIVA',
        ]));
        expect(app(CccConsultaService::class)->atendenteVivo())->toBe($esperado);
    }
});
