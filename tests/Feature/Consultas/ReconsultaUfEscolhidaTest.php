<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\Persistencia\PersistenciaCnpj;
use App\Services\Consultas\RetryConsultaService;
use App\Support\EscopoConsulta;
use Illuminate\Support\Facades\DB;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Lugar ESCOLHIDO vence o cadastro também na reconsulta (10/12/2026).
 *
 * Lote 1535: CND estadual pedida para o MT num cliente de Campinas/SP. O anti-robô do MT bloqueou,
 * o reteste montou o alvo pelo cadastro e emitiu a certidão de SP no card do MT.
 */
function loteReconsultaUf(array $contexto, ?array $resumo = null): array
{
    $user = User::factory()->create();
    $clienteId = DB::table('clientes')->insertGetId([
        'user_id' => $user->id, 'razao_social' => 'EMP CAMPINAS', 'documento' => '31121237000154',
        'uf' => 'SP', 'municipio' => 'CAMPINAS', 'is_empresa_propria' => false,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $loteId = DB::table('consulta_lotes')->insertGetId([
        'user_id' => $user->id, 'cliente_id' => $clienteId, 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'tab-uf',
        'fontes_selecionadas' => json_encode(['cnd_estadual']),
        'resultado_resumo' => $resumo === null ? null : json_encode($resumo),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $loteId, 'cliente_id' => $clienteId, 'status' => 'erro',
        'alvo_tipo' => 'cliente', 'alvo_documento' => '31121237000154',
        'resultado_dados' => ['_alvo_contexto' => $contexto + ['documento' => '31121237000154', 'tipo_pessoa' => 'PJ']],
    ]);

    return [ConsultaLote::find($loteId), $clienteId];
}

test('🔴 UF escolhida no contexto vence a UF do cadastro na reconsulta', function () {
    [$lote, $clienteId] = loteReconsultaUf(['uf' => 'MT', EscopoConsulta::CHAVE_ESCOLHIDOS => ['uf']]);

    $alvo = app(RetryConsultaService::class)->montarJob($lote, 'cliente', $clienteId, ['cnd_estadual'])->alvo;

    expect($alvo['uf'])->toBe('MT')
        ->and($alvo['municipio'])->toBeNull()
        ->and(EscopoConsulta::foiEscolhido($alvo, 'uf'))->toBeTrue();
});

test('🔴 lote da CND em várias UFs fixa a UF mesmo com contexto já reescrito pelo cadastro', function () {
    [$lote, $clienteId] = loteReconsultaUf(['uf' => 'SP'], ['cnd_multiuf' => ['grupo' => 'g', 'uf' => 'MT']]);

    $alvo = app(RetryConsultaService::class)->montarJob($lote, 'cliente', $clienteId, ['cnd_estadual'])->alvo;

    expect($alvo['uf'])->toBe('MT')
        ->and($alvo['municipio'])->toBeNull();
});

test('grupo "outras" da CND em várias UFs não fixa UF', function () {
    [$lote, $clienteId] = loteReconsultaUf(['uf' => 'SP'], ['cnd_multiuf' => ['grupo' => 'g', 'uf' => 'outras']]);

    $alvo = app(RetryConsultaService::class)->montarJob($lote, 'cliente', $clienteId, ['cnd_estadual'])->alvo;

    expect($alvo['uf'])->toBe('SP')
        ->and($alvo['municipio'])->toBe('CAMPINAS');
});

test('sem escolha, o cadastro segue vencendo o contexto', function () {
    [$lote, $clienteId] = loteReconsultaUf(['uf' => 'MS']);

    $alvo = app(RetryConsultaService::class)->montarJob($lote, 'cliente', $clienteId, ['cnd_estadual'])->alvo;

    expect($alvo['uf'])->toBe('SP')
        ->and($alvo['municipio'])->toBe('CAMPINAS');
});

test('município escolhido volta junto da UF escolhida', function () {
    [$lote, $clienteId] = loteReconsultaUf([
        'uf' => 'RJ', 'municipio' => 'NITEROI', EscopoConsulta::CHAVE_ESCOLHIDOS => ['uf', 'municipio'],
    ]);

    $alvo = app(RetryConsultaService::class)->montarJob($lote, 'cliente', $clienteId, ['cnd_estadual'])->alvo;

    expect($alvo['uf'])->toBe('RJ')
        ->and($alvo['municipio'])->toBe('NITEROI');
});

test('contexto gravado guarda a lista do que foi escolhido', function () {
    [$lote, $clienteId] = loteReconsultaUf([]);

    app(PersistenciaCnpj::class)->gravarContextoAlvo($lote->id, 'cliente', $clienteId, [
        'documento' => '31121237000154', 'tipo_pessoa' => 'PJ', 'uf' => 'MT',
        EscopoConsulta::CHAVE_ESCOLHIDOS => ['uf'],
    ]);

    $contexto = ConsultaResultado::where('consulta_lote_id', $lote->id)->value('resultado_dados')['_alvo_contexto'];

    expect($contexto['uf'])->toBe('MT')
        ->and($contexto[EscopoConsulta::CHAVE_ESCOLHIDOS])->toBe(['uf']);
});
