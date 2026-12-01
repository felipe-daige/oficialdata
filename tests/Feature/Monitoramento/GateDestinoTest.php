<?php

use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;
use App\Models\Participante;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Support\Monitoramento\RenovacaoCertidao;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

// Classifica, nunca executa: nenhum teste aqui chama provedor.

beforeEach(function () {
    config()->set('monitoramento_processos.vigilancia_parte.habilitada', true);
    // Sem isto toda fonte cai em `indisponivel` e o teste nao exercita a classificacao.
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
    config()->set('advocacia.fontes_publicas_liberadas', array_values(array_unique(array_merge(
        (array) config('advocacia.fontes_publicas_liberadas', []),
        ['cetesb_cnd', 'tjmg_eproc_primeiro_grau'],
    ))));
});

function participanteDoGateDestino(User $user): Participante
{
    return Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '11222333000181', 'uf' => 'SP', 'razao_social' => 'ACME',
    ]);
}

it('a recusa processual devolve 422 com destino, nao beco sem saida', function () {
    $user = User::factory()->create();
    $p = participanteDoGateDestino($user);

    actingAs($user)->postJson('/app/monitoramento/assinatura', [
        'participante_id' => $p->id, 'fontes' => ['tjmg_eproc_primeiro_grau'], 'frequencia' => 'semanal',
    ])->assertStatus(422)
        ->assertJsonPath('fontes_barradas.tjmg_eproc_primeiro_grau.motivo', 'tem_vigilancia')
        ->assertJsonPath('fontes_barradas.tjmg_eproc_primeiro_grau.destino_url', '/app/vigilancia')
        ->assertJsonPath('fontes_barradas.tjmg_eproc_primeiro_grau.destino_label', 'Abrir a Vigilância');
});

it('so tem_vigilancia aponta destino; os demais motivos vem sem', function () {
    $itens = collect(app(CatalogoFontesAvulsas::class)->descreverNaoMonitoraveis([
        'tjmg_eproc_primeiro_grau' => 'tem_vigilancia',
        'cetesb_cnd' => 'repasse',
        'qualquer' => 'requer_dados',
    ]))->keyBy('chave');

    expect($itens['tjmg_eproc_primeiro_grau']['destino_url'])->toBe('/app/vigilancia')
        ->and($itens['cetesb_cnd']['destino_url'])->toBeNull()
        ->and($itens['cetesb_cnd']['destino_label'])->toBeNull()
        ->and($itens['qualquer']['destino_url'])->toBeNull();
});

it('a lista de excecao em config reabre uma fonte barrada, MENOS repasse', function () {
    config()->set('monitoramento.gate.excecoes', ['cetesb_cnd', 'tjmg_eproc_primeiro_grau']);
    $c = app(CatalogoFontesAvulsas::class);

    expect($c->motivoNaoMonitoravel('tjmg_eproc_primeiro_grau', null, false, 'frequencia'))->toBeNull()
        ->and($c->motivoNaoMonitoravel('cetesb_cnd', null, false, 'frequencia'))->toBe('repasse');
});

it('a excecao NAO reabre sensivel nem requer_dados', function () {
    // As sensíveis de verdade (crédito, antecedentes, mandado) abrem por credencial ou flag do
    // `.env` de produção, ausentes no CI. A `cndt` marcada como sensível exercita a mesma trava.
    config()->set('advocacia.fontes_sensiveis.cndt', true);
    $c = app(CatalogoFontesAvulsas::class);
    $sensivel = collect($c->chavesDisponiveis())->first(fn ($k) => $c->motivoNaoMonitoravel($k, null, false, 'frequencia') === 'sensivel');
    $requer = collect($c->chavesDisponiveis())->first(fn ($k) => $c->motivoNaoMonitoravel($k, null, false, 'frequencia') === 'requer_dados');
    expect($sensivel)->not->toBeNull('sem fonte sensivel disponivel: o guard nao esta sendo exercitado')
        ->and($requer)->not->toBeNull('sem fonte requer_dados disponivel: o guard nao esta sendo exercitado');

    config()->set('monitoramento.gate.excecoes', [$sensivel, $requer]);
    $c = app(CatalogoFontesAvulsas::class);

    expect($c->motivoNaoMonitoravel($sensivel, null, false, 'frequencia'))->toBe('sensivel')
        ->and($c->motivoNaoMonitoravel($requer, null, false, 'frequencia'))->toBe('requer_dados');
});

it('sem a chave na lista, a processual segue barrada', function () {
    config()->set('monitoramento.gate.excecoes', []);

    expect(app(CatalogoFontesAvulsas::class)->motivoNaoMonitoravel('tjmg_eproc_primeiro_grau', null, false, 'frequencia'))->toBe('tem_vigilancia');
});

it('certidao renovavel NAO e barrada da frequencia — regra 3 e oferta', function (string $chave) {
    expect(app(CatalogoFontesAvulsas::class)->motivoNaoMonitoravel($chave, 'PJ', false, 'frequencia'))->toBeNull();
})->with(['cnd_estadual', 'cnd_municipal', 'crf_fgts', 'cndt']);

it('a sugestao de renovacao nomeia so as certidoes renovaveis e nunca barra', function () {
    $c = app(CatalogoFontesAvulsas::class);
    $sugestoes = $c->sugerirRenovacao(['cndt', 'cnd_estadual', 'cetesb_cnd', 'tjmg_eproc_primeiro_grau']);

    expect(array_column($sugestoes, 'chave'))->toContain('cndt', 'cnd_estadual')
        ->and(array_column($sugestoes, 'chave'))->not->toContain('tjmg_eproc_primeiro_grau')
        ->and($sugestoes[0])->toHaveKeys(['chave', 'nome'])
        ->and(RenovacaoCertidao::fonteEmiteCertidao('cndt'))->toBeTrue();
});

it('assinatura viva de fonte barrada nao e derrubada pelo gate', function () {
    Bus::fake();
    $user = User::factory()->create(['credits' => 100]);
    $p = participanteDoGateDestino($user);
    $a = MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'plano_id' => null,
        'fontes' => ['tjmg_eproc_primeiro_grau'], 'status' => 'ativo', 'frequencia_dias' => 7,
        'proxima_execucao_em' => now()->subDay(),
    ]);

    // O gate agora barra essa fonte na criacao...
    expect(app(CatalogoFontesAvulsas::class)->motivoNaoMonitoravel('tjmg_eproc_primeiro_grau', null, false, 'frequencia'))
        ->toBe('tem_vigilancia');

    // ...mas o ciclo da assinatura existente segue intacto.
    $this->artisan('monitoramento:executar-pendentes')->assertSuccessful();

    expect($a->fresh()->isAtiva())->toBeTrue()
        ->and($a->fresh()->fontesSelecionadas())->toBe(['tjmg_eproc_primeiro_grau'])
        ->and(MonitoramentoConsulta::where('assinatura_id', $a->id)->count())->toBe(1);
});
