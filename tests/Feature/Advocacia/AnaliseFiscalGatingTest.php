<?php

use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FonteRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * 2026-09-03: a Análise Fiscal deixou de ser produto separado. O regime tributário, o histórico no
 * Simples, o MEI e o parecer saem da MESMA chamada minhareceita que a ficha cadastral grátis — o
 * split existia só para cobrar a descoberta do regime, e a decisão comercial foi revertida.
 *
 * Este arquivo era o teste do PAYWALL; virou o teste de que o paywall não existe mais e de que a
 * chave legada continua inofensiva (registrada, grátis, fora da vitrine).
 */
uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
});

function cadastroRawSimples(): array
{
    // Resposta minhareceita de empresa optante do Simples (regime = "Simples Nacional").
    return [
        'razao_social' => 'EMPRESA TESTE LTDA',
        'descricao_situacao_cadastral' => 'ATIVA',
        'uf' => 'SP', 'municipio' => 'SAO PAULO',
        'opcao_pelo_simples' => true,
        'data_opcao_pelo_simples' => '2020-01-01',
        'identificador_matriz_filial' => 1,
    ];
}

function alvoParticipanteAnalise(User $user): int
{
    return DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '19131243000197', 'razao_social' => 'PART',
        'uf' => 'SP', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('analise_fiscal continua registrada, gratis e sem atributo proprio (chave legada)', function () {
    $registry = app(FonteRegistry::class);
    $fonte = $registry->get('analise_fiscal');

    // Continua no registry: 5 lotes, 3 kits e os presets carregam a chave, e chave sem fonte é o
    // furo que some sem bloco e sem estorno (`atributosSemFonteDe`, lote 518).
    expect($fonte)->not->toBeNull()
        ->and($fonte->provider())->toBe('derivado')
        ->and($fonte->custoCreditos())->toBe(0.0)
        // Vazio de propósito: quem fornece o regime agora é o cadastro, e declarar os dois faz
        // `porAtributo` sobrescrever em silêncio.
        ->and($fonte->fornece())->toBe([]);

    // Grátis: sem a linha em `advocacia.precos` cairia no default de R$ 1,00 e cobraria por nada.
    expect(app(CatalogoFontesAvulsas::class)->precoDe('analise_fiscal'))->toBe(0.00);
});

it('analise_fiscal saiu da vitrine — o card e a Situacao Cadastral', function () {
    $fontesDoGrupo = (array) config('advocacia.grupos.fiscal.fontes', []);

    expect($fontesDoGrupo)->toContain('cadastro')
        ->and($fontesDoGrupo)->not->toContain('analise_fiscal');

    // E o cadastro é quem declara o raio-X tributário.
    expect(app(FonteRegistry::class)->get('cadastro')->fornece())
        ->toContain('regime_tributario')
        ->toContain('historico_simples')
        ->toContain('parecer_fiscal');
});

it('consulta cadastral GRATIS ja persiste regime tributario e Simples', function () {
    Http::fake(['minhareceita.org/*' => Http::response(cadastroRawSimples(), 200)]);

    $user = User::factory()->create(['credits' => 10.0]);
    $pid = alvoParticipanteAnalise($user);

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cadastro'],
        'tab_id' => 'tab-free',
    ])->assertOk();

    $r = ConsultaResultado::whereHas('lote', fn ($q) => $q->where('user_id', $user->id))->first();
    $dados = $r->resultado_dados;

    // Identidade/endereço/situação.
    expect($dados['razao_social'])->toBe('EMPRESA TESTE LTDA')
        ->and($dados['situacao_cadastral'])->toBe('ATIVA')
        ->and($dados['endereco']['uf'])->toBe('SP');

    // Raio-X tributário: mesma chamada, sem paywall e sem débito.
    expect($dados['regime_tributario'])->toBe('Simples Nacional')
        ->and($dados['simples_nacional'])->toBeTrue()
        ->and((float) $user->fresh()->credits)->toBe(10.00);
});

it('cadastro gratis so faz UMA chamada minhareceita', function () {
    $chamadas = 0;
    Http::fake(function () use (&$chamadas) {
        $chamadas++;

        return Http::response(cadastroRawSimples(), 200);
    });

    $user = User::factory()->create(['credits' => 10.0]);
    $pid = alvoParticipanteAnalise($user);

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cadastro'],
        'tab_id' => 'tab-1call',
    ])->assertOk();

    // Matriz (identificador_matriz_filial=1) → sem 2ª chamada de matriz.
    expect($chamadas)->toBe(1);
});
