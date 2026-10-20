<?php

use App\Services\Rpa\AutorizacaoAtoPago;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

/**
 * 20/10/2026: a suíte de testes protocolou 3 atos pagos no ONR (R$ 177,04). Regra do Felipe: ato pago
 * só com pedido de usuário ou aprovação dele. O robô exige o arquivo que esta classe escreve.
 */
beforeEach(function () {
    // O Pest.php libera a autorização para os fluxos; aqui se prova a classe real.
    app()->forgetInstance(AutorizacaoAtoPago::class);
    File::deleteDirectory(AutorizacaoAtoPago::diretorio());
});

function aapArquivo(string $chave): ?array
{
    $p = AutorizacaoAtoPago::diretorio().'/'.$chave.'.json';

    return is_file($p) ? json_decode((string) file_get_contents($p), true) : null;
}

it('autoriza o ato de um lote real de usuário, com rota, valor e validade curta', function () {
    [$loteId, , $userId] = montarLoteParticipante();
    DB::table('consulta_lotes')->where('id', $loteId)->update(['origem' => 'api']);
    $chave = '2d0a6852-47d7-4727-af84-3947a31cc786';

    expect(app(AutorizacaoAtoPago::class)->autorizar('certidao', $chave, $loteId, 76.98))->toBeTrue();

    $a = aapArquivo($chave);
    expect($a['rota'])->toBe('certidao')->and($a['lote_id'])->toBe($loteId)->and($a['user_id'])->toBe($userId)
        ->and($a['valor_maximo'])->toBe(76.98)
        ->and(now()->diffInMinutes(\Illuminate\Support\Carbon::parse($a['expira_em'])))->toBeLessThanOrEqual(30.0);
});

it('🔴 recusa ato sem lote, com lote inexistente ou de origem interna sem aprovação', function () {
    $servico = app(AutorizacaoAtoPago::class);
    [$loteId] = montarLoteParticipante();

    expect($servico->autorizar('vm', 'aaaaaaaa-0000-0000-0000-000000000001', null, 23.08))->toBeFalse()
        ->and($servico->autorizar('vm', 'aaaaaaaa-0000-0000-0000-000000000002', 999999, 23.08))->toBeFalse();

    DB::table('consulta_lotes')->where('id', $loteId)->update(['origem' => 'smoke']);
    expect($servico->autorizar('vm', 'aaaaaaaa-0000-0000-0000-000000000003', $loteId, 23.08))->toBeFalse()
        ->and(File::isDirectory(AutorizacaoAtoPago::diretorio()) ? File::files(AutorizacaoAtoPago::diretorio()) : [])->toBe([]);

    // Com o ok do Felipe para AQUELE lote, passa.
    test()->artisan('onr:aprovar-ato', ['lote' => $loteId])->assertSuccessful();
    expect($servico->autorizar('vm', 'aaaaaaaa-0000-0000-0000-000000000004', $loteId, 23.08))->toBeTrue();
});

it('chave com caminho nunca vira arquivo', function () {
    [$loteId] = montarLoteParticipante();

    expect(app(AutorizacaoAtoPago::class)->autorizar('certidao', '../../escapou', $loteId, 10.0))->toBeFalse();
});
