<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Certidão de IPTU do imóvel vendida avulsa (28/11/2026): card em "Registro de imóveis", cidade
 * numa lista fechada (só as abertas) e inscrição do carnê. Cidade fora da lista nunca é cobrada.
 */
beforeEach(function () {
    // A lista da tela é a união com a situação fiscal do imóvel (07/12/2026); aqui se mede só a certidão.
    config()->set('consultas.situacao_fiscal_imovel.municipios', []);
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_imovel_municipal']);
    config()->set('consultas.cnd_imovel_municipal.municipios', [
        'es:vila-velha' => ['nome' => 'Vila Velha', 'uf' => 'ES', 'sistema' => 'tributos_web', 'base_url' => 'https://tributacao.vv.test/tbw'],
        'es:cariacica' => ['nome' => 'Cariacica', 'uf' => 'ES', 'sistema' => 'tributos_web', 'base_url' => 'https://cariacica.test/tbw', 'ativo' => false],
        'mg:belo-horizonte' => ['nome' => 'Belo Horizonte', 'uf' => 'MG', 'sistema' => 'pbh_cnd_online', 'base_url' => 'https://cnd.pbh.test/CNDOnline', 'ativo' => true],
    ]);
});

function iptuVitrineAlvo(float $saldo = 50.0): array
{
    $user = User::factory()->create(['credits' => $saldo]);
    $pid = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '19131243000197', 'razao_social' => 'PART',
        'uf' => 'MG', 'created_at' => now(), 'updated_at' => now(),
    ]);

    return [$user, $pid];
}

it('a vitrine vende a certidão de IPTU em Registro de imóveis, para PF e PJ, a R$ 4,90', function () {
    foreach (['PF', 'PJ'] as $tipo) {
        $fontes = collect(app(CatalogoFontesAvulsas::class)->grupos($tipo)['imoveis_registro']['fontes'] ?? []);
        $card = $fontes->firstWhere('chave', 'cnd_imovel_municipal');

        expect($card)->not->toBeNull()
            ->and((float) ($card['preco'] ?? 0))->toBe(4.90);
    }
});

it('a tela leva a lista de cidades abertas', function () {
    [$user] = iptuVitrineAlvo();

    $html = $this->actingAs($user)->get('/app/consultas')->assertOk()->getContent();

    expect($html)->toContain('"imovel_prefeitura":[{"valor":"mg:belo-horizonte","label":"Belo Horizonte\/MG"},{"valor":"es:vila-velha","label":"Vila Velha\/ES"}]');
});

it('cidade fechada ou de rascunho velho é recusada sem cobrar', function () {
    Bus::fake();
    Http::preventStrayRequests();
    [$user, $pid] = iptuVitrineAlvo();

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cnd_imovel_municipal'],
        'tab_id' => 'tab-iptu',
        'dados_pf' => [['tipo' => 'participante', 'id' => $pid, 'imovel_prefeitura' => 'es:cariacica', 'inscricao_imobiliaria' => '0123456']],
    ])->assertStatus(422)->assertJsonValidationErrors(['dados_pf.0.imovel_prefeitura']);

    Bus::assertNothingDispatched();
    expect((float) $user->fresh()->credits)->toBe(50.0);
});

it('cidade aberta chega ao alvo com a inscrição', function () {
    Bus::fake();
    Http::fake();
    [$user, $pid] = iptuVitrineAlvo();

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cnd_imovel_municipal'],
        'tab_id' => 'tab-iptu',
        'dados_pf' => [['tipo' => 'participante', 'id' => $pid, 'imovel_prefeitura' => 'mg:belo-horizonte', 'inscricao_imobiliaria' => '122085 005 0018']],
    ])->assertOk();

    $alvo = [];
    Bus::assertBatched(function ($batch) use (&$alvo) {
        $alvo = collect($batch->jobs)->first(fn ($j) => $j instanceof ProcessarConsultaJob)?->alvo ?? [];

        return true;
    });

    expect($alvo)->toMatchArray(['imovel_prefeitura' => 'mg:belo-horizonte', 'inscricao_imobiliaria' => '122085 005 0018']);
});
