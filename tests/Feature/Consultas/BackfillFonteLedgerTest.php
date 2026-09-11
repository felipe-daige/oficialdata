<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\ProvedorCusto;
use App\Models\User;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjalEsajSegundoGrauFonte;
use App\Services\Consultas\Providers\EsajProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * 🔴 O gasto da RE-EXECUÇÃO tem de cair no lote que a motivou. Medido em 2026-09-10 no lote 622: o
 * backfill do `ceat_trt` queimou R$ 0,24 faturados e a linha nasceu com `consulta_lote_id` NULO e
 * `origem` NULA, porque só o `ProcessarConsultaJob` marcava o contexto do `RegistroCustoProvedor`.
 * Consequência na trilha do operador: a linha da fonte mostrava "—" no custo e a soma do lote
 * subestimava o que a InfoSimples faturou — e num lote em que o produto já tinha sido estornado,
 * era exatamente o número que diria que a casa pagou duas vezes pela mesma fonte.
 *
 * `origem = 'backfill'` é o que separa este gasto do da consulta original: sem ela, o ledger
 * mostraria duas chamadas iguais e nada diria que uma foi conserto da outra.
 */
class EsajProviderFaturado implements ConsultaProvider
{
    public function nome(): string
    {
        return 'esaj';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        return new RespostaProvider(
            status: 'sucesso', httpCode: 200, raw: [], mensagem: null, billable: true, price: 0.24,
            paginas: [['url' => 'https://esaj.tjal.jus.br/cposg5/search.do', 'html' => '<html>ficha</html>']],
        );
    }
}

class TjalSegundoGrauEntregue extends TjalEsajSegundoGrauFonte
{
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        return [$this->chave() => [
            'status' => 'Negativa',
            'status_consulta' => 'SUCESSO',
            'mensagem' => 'Nada consta.',
            'registros' => [],
            'total_registros' => 0,
            'nada_consta' => true,
        ]];
    }
}

it('o custo da re-execução entra no LOTE que a motivou, marcado como backfill', function () {
    Storage::fake(config('consultas.comprovantes.disco', 'local'));

    app()->bind(EsajProvider::class, fn () => new EsajProviderFaturado);
    app()->singleton(FonteRegistry::class, fn () => new FonteRegistry([new TjalSegundoGrauEntregue]));

    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'status' => 'concluido',
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'fontes_selecionadas' => ['tjal_esaj_segundo_grau'],
    ]);

    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'status' => 'sucesso',
        'resultado_dados' => [
            '_alvo_contexto' => ['documento' => '23927194468', 'tipo_pessoa' => 'PF'],
            'tjal_esaj_segundo_grau' => ['status' => 'INDETERMINADO', 'mensagem' => 'sem veredito'],
        ],
    ]);

    Artisan::call('consultas:backfill-fonte', [
        'chave' => 'tjal_esaj_segundo_grau',
        '--status' => 'INDETERMINADO',
        '--lote' => [$lote->id],
        '--no-interaction' => true,
    ]);

    $custo = ProvedorCusto::latest('id')->first();

    expect($custo)->not->toBeNull()
        ->and((float) $custo->custo_reais)->toBe(0.24)
        // As duas colunas que estavam nulas: sem elas o gasto fica órfão do pedido.
        ->and($custo->consulta_lote_id)->toBe($lote->id)
        ->and($custo->origem)->toBe('backfill')
        // A fonte também: é o que põe o número na LINHA da trilha, não só no total do lote.
        ->and($custo->fonte_chave)->toBe('tjal_esaj_segundo_grau');

    // E o bloco foi entregue de fato — o contexto do ledger não pode ter atrapalhado a entrega.
    expect(ConsultaResultado::find($resultado->id)->resultado_dados['tjal_esaj_segundo_grau']['status'])
        ->toBe('Negativa');
});

it('o contexto do ledger não vaza para a chamada seguinte', function () {
    Storage::fake(config('consultas.comprovantes.disco', 'local'));

    app()->bind(EsajProvider::class, fn () => new EsajProviderFaturado);
    app()->singleton(FonteRegistry::class, fn () => new FonteRegistry([new TjalSegundoGrauEntregue]));

    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'status' => 'concluido',
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'fontes_selecionadas' => ['tjal_esaj_segundo_grau'],
    ]);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'status' => 'sucesso',
        'resultado_dados' => [
            '_alvo_contexto' => ['documento' => '23927194468', 'tipo_pessoa' => 'PF'],
            'tjal_esaj_segundo_grau' => ['status' => 'INDETERMINADO', 'mensagem' => 'sem veredito'],
        ],
    ]);

    Artisan::call('consultas:backfill-fonte', [
        'chave' => 'tjal_esaj_segundo_grau',
        '--status' => 'INDETERMINADO',
        '--lote' => [$lote->id],
        '--no-interaction' => true,
    ]);

    // Chamada AVULSA depois do comando, como faria um smoke no mesmo processo: não pode herdar o
    // lote nem a origem do backfill — atribuir gasto ao pedido errado é pior que não atribuir.
    app(\App\Services\Consultas\ProviderResolver::class)->resolver('esaj')
        ->consultar('esaj/qualquer', ['cpf' => '23927194468']);

    $ultimo = ProvedorCusto::latest('id')->first();

    expect($ultimo->consulta_lote_id)->toBeNull()
        ->and($ultimo->origem)->toBeNull();
});
