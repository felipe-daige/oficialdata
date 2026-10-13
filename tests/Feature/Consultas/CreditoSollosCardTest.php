<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\ResultadoDetalhePresenter;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Card das fontes de crédito da Sollos: "Situação informada: Positiva" é vocabulário de certidão e
 * aqui confunde — no score "Positiva" é TER negativação; no Quod e na renda é só "achou". O card diz
 * o fato (quantas negativações) em vez do código.
 */
beforeEach(function () {
    config()->set('consultas.sollos_ativo', true);
    config()->set('consultas.providers.sollos.token', 'sk_teste');
});

/** @return array<string, string> rótulo => valor dos itens do card */
function credSollosItensCard(string $chave, string $fixture, string $tipoPessoa): array
{
    $raw = json_decode((string) file_get_contents(base_path("tests/Fixtures/Sollos/{$fixture}.json")), true);
    $dados = app(FonteRegistry::class)->get($chave)->normalizar($raw, 'sucesso');

    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null, 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 1.0, 'fontes_selecionadas' => [$chave],
    ]);
    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => null, 'cliente_id' => null, 'status' => 'sucesso',
        'resultado_dados' => $dados + ['_alvo_contexto' => ['documento' => '52998224725', 'tipo_pessoa' => $tipoPessoa]],
    ]);

    $bloco = collect(app(ResultadoDetalhePresenter::class)->blocos($resultado, [$chave]))->firstWhere('chave', $chave);

    return collect($bloco['itens'] ?? [])->filter(fn ($i) => ($i['valor'] ?? '') !== '' && ($i['valor'] ?? null) !== null)
        ->mapWithKeys(fn ($i) => [$i['label'] ?? $i['rotulo'] ?? '' => (string) $i['valor']])->all();
}

dataset('cred_sollos_cards', [
    'score PJ com débito' => ['credito_score_pj', 'credito_88_pj_com_debito', 'PJ'],
    'score PF sem débito' => ['credito_score_pf', 'credito_49_pf_sem_debito', 'PF'],
    'Quod PF' => ['cadastro_quod', 'quod_118_pf', 'PF'],
    'renda com dado' => ['renda_presumida', 'renda_83_pf_com_dado', 'PF'],
]);

test('o card de crédito não mostra o código Positiva/Negativa', function (string $chave, string $fixture, string $tipo) {
    $itens = credSollosItensCard($chave, $fixture, $tipo);

    expect($itens)->not->toBe([])
        ->and($itens)->not->toHaveKey('Situação informada')
        ->and(array_values($itens))->not->toContain('Positiva')
        ->and(array_values($itens))->not->toContain('Negativa');
})->with('cred_sollos_cards');

test('o score diz quantas negativações, inclusive nenhuma', function () {
    expect(credSollosItensCard('credito_score_pj', 'credito_88_pj_com_debito', 'PJ')['Negativações'] ?? null)->toBe('1')
        ->and(credSollosItensCard('credito_score_pf', 'credito_49_pf_sem_debito', 'PF')['Negativações'] ?? null)->toBe('Nenhuma');
});
