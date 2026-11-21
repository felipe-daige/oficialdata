<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Assistente\CestaConsulta;
use App\Services\Consultas\TentarNovamenteLote;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * "Tentar novamente" da falha NOSSA já estornada (lote #1155, 20/11/2026): CNDT emitida e mal lida do
 * nosso lado (`fatal` 502). A reconsulta com desconto não cobre `fatal`, e o único caminho era a tela
 * de seleção. Agora: modal com o preço e lote NOVO pela porta da tela; e o cartão da Clara prepara o
 * pedido de novo para o Confirmar.
 */
uses(DatabaseTransactions::class);

/** Helpers com prefixo próprio: helper de Pest é global e colide entre arquivos da suíte. */
function tnDono(float $saldo = 10.0): User
{
    $user = User::factory()->create();
    $user->forceFill(['credits' => $saldo])->save();

    return $user->fresh();
}

function tnParticipante(User $user, string $documento = '19131243000197'): int
{
    return DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => $documento,
        'razao_social' => 'ALVO TENTAR', 'uf' => 'SP', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** @param  array<int, array<string, array<string, mixed>>>  $errosPorAlvo  participante_id => _fontes_erro */
function tnLote(User $dono, array $errosPorAlvo, array $fontes = ['cndt'], array $extra = []): ConsultaLote
{
    $lote = ConsultaLote::create(array_merge(['user_id' => $dono->id, 'fontes_selecionadas' => $fontes,
        'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => count($errosPorAlvo),
        'creditos_cobrados' => 0, 'tab_id' => (string) Str::uuid()], $extra));
    foreach ($errosPorAlvo as $pid => $erros) {
        ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'participante_id' => $pid,
            'alvo_tipo' => 'participante', 'alvo_documento' => '19131243000197', 'status' => 'erro',
            'resultado_dados' => [
                '_alvo_contexto' => ['nome' => 'ALVO TENTAR', 'documento' => '19131243000197', 'tipo_pessoa' => 'PJ'],
                '_fontes_erro' => $erros,
            ]]);
    }

    return $lote;
}

function tnFatal(int $codigo = 502): array
{
    return ['origem' => 'integracao', 'status' => 'fatal', 'codigo' => $codigo, 'tentativas' => 0,
        'mensagem' => 'A CNDT foi emitida, mas o resultado não pôde ser classificado. O valor voltou ao seu saldo.'];
}

beforeEach(function () {
    config(['cache.default' => 'array']);
    config()->set('advocacia.preco_gratuito_por_categoria', ['investigacao' => 1.0, 'certidoes' => 1.0, 'processos' => 1.0, 'simples' => 1.0]);
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    // Nenhuma origem externa pode ser tocada: o lote novo é aberto com a fila falsa e ninguém o processa.
    Http::preventStrayRequests();
    Bus::fake();
    // O banco de teste é compartilhado entre sessões e já amanheceu com `cndt = fora` gravado por outra
    // suíte (20/11/2026). Saúde da fonte não é o que se mede aqui: a transação desfaz no fim.
    DB::table('integracao_statuses')->whereIn('chave', ['cndt', 'cnd_federal'])->delete();
});

it('oferece a fonte que falhou do nosso lado, com o alvo e os dados com que o lote saiu', function () {
    $dono = tnDono();
    $pid = tnParticipante($dono);
    $lote = tnLote($dono, [$pid => ['cndt' => tnFatal()]]);

    $oferta = app(TentarNovamenteLote::class)->oferta($lote, $dono->id);

    expect($oferta['fontes'])->toBe(['cndt'])
        ->and($oferta['alvos'])->toHaveCount(1)
        ->and($oferta['alvos'][0])->toMatchArray(['tipo' => 'participante', 'id' => $pid, 'documento' => '19131243000197', 'tipo_pessoa' => 'PJ'])
        ->and($oferta['dados_pf'][0])->toMatchArray(['tipo' => 'participante', 'id' => $pid]);
});

it('não oferece o que repetir não muda, o que a reconsulta com desconto cobre nem o que está fora do ar', function (array $erro) {
    $dono = tnDono();
    $pid = tnParticipante($dono);
    $lote = tnLote($dono, [$pid => ['cndt' => $erro]]);

    expect(app(TentarNovamenteLote::class)->oferta($lote, $dono->id))->toBeNull();
})->with([
    // 601 = configuração NOSSA no provedor: falharia idêntico, e o cliente pagaria a mesma falha.
    'fatal 601 (reconsulta inútil)' => [['origem' => 'integracao', 'status' => 'fatal', 'codigo' => 601, 'tentativas' => 0]],
    // `retry` tem o próprio botão, com desconto — oferecer os dois cobraria cheio o que sai pela metade.
    'retry (reconsulta com desconto)' => [['origem' => 'integracao', 'status' => 'retry', 'codigo' => 600, 'tentativas' => 0]],
]);

it('não oferece fonte que saiu do catálogo agora (disjuntor aberto)', function () {
    $dono = tnDono();
    $pid = tnParticipante($dono);
    $lote = tnLote($dono, [$pid => ['cndt' => tnFatal()]]);
    DB::table('integracao_statuses')->insert(['chave' => 'cndt', 'nome' => 'CNDT', 'grupo' => 'consultas', 'ordem' => 1,
        'status' => 'fora', 'origem' => 'auto', 'created_at' => now(), 'updated_at' => now()]);

    expect(app(TentarNovamenteLote::class)->oferta($lote, $dono->id))->toBeNull();
});

it('não oferece lote da API, lote em andamento nem lote de outra conta', function () {
    $dono = tnDono();
    $pid = tnParticipante($dono);
    $servico = app(TentarNovamenteLote::class);

    expect($servico->oferta(tnLote($dono, [$pid => ['cndt' => tnFatal()]], extra: ['origem' => ConsultaLote::ORIGEM_API]), $dono->id))->toBeNull()
        ->and($servico->oferta(tnLote($dono, [$pid => ['cndt' => tnFatal()]], extra: ['status' => ConsultaLote::STATUS_PROCESSANDO]), $dono->id))->toBeNull()
        ->and($servico->oferta(tnLote($dono, [$pid => ['cndt' => tnFatal()]]), tnDono()->id))->toBeNull();
});

it('alvos que falharam em fontes diferentes não ganham o atalho: a união refaria o que deu certo', function () {
    $dono = tnDono();
    $a = tnParticipante($dono, '19131243000197');
    $b = tnParticipante($dono, '11222333000181');
    $lote = tnLote($dono, [$a => ['cndt' => tnFatal()], $b => ['cnd_federal' => tnFatal()]], ['cndt', 'cnd_federal']);

    expect(app(TentarNovamenteLote::class)->oferta($lote, $dono->id))->toBeNull();
});

it('modal cota sem cobrar e o clique abre lote NOVO pela porta da tela, uma vez só por pedido', function () {
    $dono = tnDono(10.0);
    $pid = tnParticipante($dono);
    $lote = tnLote($dono, [$pid => ['cndt' => tnFatal()]]);
    $http = fn () => $this->actingAs($dono)->withHeader('referer', url('/app/consulta/lote/'.$lote->id));

    $http()->getJson('/app/consulta/lote/'.$lote->id.'/tentar-novamente')->assertOk()
        ->assertJson(['custo_total_reais' => 1.0, 'saldo_suficiente' => true, 'fontes' => ['CNDT (débitos trabalhistas)']]);
    expect((float) $dono->fresh()->credits)->toBe(10.0);

    $pedido = (string) Str::uuid();
    $ok = $http()->postJson('/app/consulta/lote/'.$lote->id.'/tentar-novamente', ['pedido' => $pedido])->assertOk()->json();
    $novo = ConsultaLote::findOrFail($ok['lote_id']);

    expect($novo->id)->not->toBe($lote->id)
        ->and($novo->tab_id)->toBe($pedido)
        ->and($novo->fontes_selecionadas)->toBe(['cndt'])
        ->and($novo->origem)->toBe('consultas')
        ->and($ok['url'])->toBe('/app/consulta/lote/'.$novo->id)
        ->and((float) $dono->fresh()->credits)->toBe(9.0);

    // Clique duplo / rede que reenvia: o mesmo lote, sem debitar de novo.
    $replay = $http()->postJson('/app/consulta/lote/'.$lote->id.'/tentar-novamente', ['pedido' => $pedido])->assertOk()->json();
    expect($replay['lote_id'])->toBe($novo->id)
        ->and((float) $dono->fresh()->credits)->toBe(9.0)
        ->and(ConsultaLote::where('user_id', $dono->id)->where('tab_id', $pedido)->count())->toBe(1);
});

it('lote de outra conta não cota nem executa', function () {
    $dono = tnDono();
    $pid = tnParticipante($dono);
    $lote = tnLote($dono, [$pid => ['cndt' => tnFatal()]]);
    $outro = tnDono();

    $this->actingAs($outro)->getJson('/app/consulta/lote/'.$lote->id.'/tentar-novamente')->assertNotFound();
    $this->actingAs($outro)->postJson('/app/consulta/lote/'.$lote->id.'/tentar-novamente', ['pedido' => (string) Str::uuid()])->assertNotFound();
    expect(ConsultaLote::where('user_id', $outro->id)->count())->toBe(0);
});

it('sem falha a tentar de novo, o clique é recusado sem abrir lote', function () {
    $dono = tnDono();
    $pid = tnParticipante($dono);
    $lote = tnLote($dono, [$pid => ['cndt' => ['origem' => 'integracao', 'status' => 'fatal', 'codigo' => 601, 'tentativas' => 0]]]);

    $this->actingAs($dono)->postJson('/app/consulta/lote/'.$lote->id.'/tentar-novamente', ['pedido' => (string) Str::uuid()])->assertStatus(409);
    expect(ConsultaLote::where('user_id', $dono->id)->count())->toBe(1);
});

it('a situação do cartão da Clara traz o pedido de refazer, que o preparar transforma em cartão com Confirmar', function () {
    $dono = tnDono();
    $pid = tnParticipante($dono);
    $lote = tnLote($dono, [$pid => ['cndt' => tnFatal()]], extra: ['origem' => 'assistente']);
    ConsultaResultado::where('consulta_lote_id', $lote->id)->first()->forceFill(['resultado_dados' => array_merge(
        ConsultaResultado::where('consulta_lote_id', $lote->id)->first()->resultado_dados,
        ['_rede_execucao' => ['tab_id' => $lote->tab_id, 'iniciado_em' => now()->subMinute()->toIso8601String(),
            'fontes' => [['chave' => 'cndt', 'executada' => 'cndt', 'nome' => 'CNDT', 'atributos' => ['cndt']]]],
            '_fontes_meta' => ['cndt' => ['status' => 'fatal', 'codigo' => 502, 'em' => now()->toIso8601String()]]],
    )])->save();

    $cesta = app(CestaConsulta::class);
    $s = $cesta->situacao($dono, $lote->tab_id);

    expect(array_column($s['fontes'], 'estado'))->toBe(['falha'])
        ->and($s['refazer'])->toMatchArray(['alvo_tipo' => 'participante', 'alvo_id' => $pid, 'fontes' => ['cndt']])
        ->and($s['reconsulta_desconto'])->toBeFalse();

    $cartao = $cesta->preparar($s['refazer'], $dono, app(App\Services\Assistente\HistoricoConversa::class)->abrir($dono));
    expect($cartao['estado'])->toBe('pronta')
        ->and(array_column($cartao['fontes'], 'chave'))->toBe(['cndt'])
        ->and($cartao['confirmacao'])->toHaveLength(48)
        ->and(ConsultaLote::where('user_id', $dono->id)->count())->toBe(1);
});
