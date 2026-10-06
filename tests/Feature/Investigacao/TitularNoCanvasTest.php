<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Investigacao\GrafoService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Pacote D (2026-10-06): o telefone pesquisado aparece no canvas do TITULAR, não só no do alvo
 * para quem a busca foi feita. No canvas do titular a ligação é "titular da linha" — sem a aresta
 * de proveniência, porque a consulta não partiu dele. docs/produtos/consulta-cnpj/titular-automatico.md
 */
it('o canvas do titular mostra o telefone em que ele foi apontado como titular', function () {
    $user = User::factory()->create();
    $alvo = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '11144477735', 'razao_social' => 'ALVO']);
    Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '52998224725', 'razao_social' => 'MARIA TITULAR']);
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $alvo->id, 'alvo_documento' => '11144477735',
        'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now(),
        'resultado_dados' => ['titular_telefone' => [
            'status' => 'OK', 'telefone' => '67981625058', 'titular_nome' => 'MARIA T', 'titular_documento' => '529.982.247-25',
        ]],
    ]);

    $rede = app(GrafoService::class)->derivarLocal($user->id, '52998224725');

    $tel = collect($rede['nos'])->first(fn ($n) => ($n['tipo_informacao'] ?? null) === 'telefone');
    expect($tel)->not->toBeNull();

    $titularidade = collect($rede['arestas'])->first(fn ($a) => $a['de'] === $tel['id'] && $a['para'] === 'pf_52998224725');
    expect($titularidade)->not->toBeNull()
        ->and($titularidade['vinculo'])->toBe('titular_da_linha');

    // A consulta não partiu do titular: nada de proveniência saindo dele para o número.
    expect(collect($rede['arestas'])->first(fn ($a) => $a['de'] === 'pf_52998224725' && $a['para'] === $tel['id']))->toBeNull();
});
