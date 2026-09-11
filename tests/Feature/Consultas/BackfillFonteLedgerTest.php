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
use App\Support\Dinheiro;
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

/**
 * O código que falhou tem de sobreviver à entrega. `_fontes_erro` é apagado quando a fonte passa a
 * entregar (senão a linha seguiria contando como falha), então o `607` que motivou o conserto
 * sumiria junto — e com ele a evidência de que a requisição saiu errada daqui.
 */
it('o backfill guarda o código que a origem devolveu antes', function () {
    Storage::fake(config('consultas.comprovantes.disco', 'local'));

    app()->bind(EsajProvider::class, fn () => new EsajProviderFaturado);
    app()->singleton(FonteRegistry::class, fn () => new FonteRegistry([new TjalSegundoGrauEntregue]));

    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 0, 'fontes_selecionadas' => ['tjal_esaj_segundo_grau'],
    ]);

    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'status' => 'sucesso',
        'resultado_dados' => [
            '_alvo_contexto' => ['documento' => '23927194468', 'tipo_pessoa' => 'PF'],
            // O estado real do lote 622: erro fatal registrado e nenhum bloco entregue.
            '_fontes_erro' => ['tjal_esaj_segundo_grau' => ['codigo' => 607, 'status' => 'fatal', 'origem' => 'integracao']],
            '_fontes_meta' => ['tjal_esaj_segundo_grau' => ['codigo' => 607, 'status' => 'fatal', 'billable' => true]],
        ],
    ]);

    Artisan::call('consultas:backfill-fonte', [
        'chave' => 'tjal_esaj_segundo_grau',
        '--status' => 'AUSENTE',
        '--lote' => [$lote->id],
        '--no-interaction' => true,
    ]);

    $meta = ConsultaResultado::find($resultado->id)->resultado_dados['_fontes_meta']['tjal_esaj_segundo_grau'];

    expect($meta['codigo'])->toBe(200)
        ->and($meta['backfill']['codigo_anterior'])->toBe(607)
        ->and($meta['backfill']['status_anterior'])->toBe('AUSENTE');
});

/**
 * 🔴 O aviso é OPT-IN. Re-executar fonte é rotina de operação (lote antigo, SEM_PROCEDENCIA, linha
 * já entregue por outro caminho); avisar em toda passagem encheria a caixa do cliente de mensagens
 * sobre consultas que ele nem lembra. Sem a flag, ninguém recebe nada — que é o comportamento que o
 * comando sempre teve.
 */
it('só avisa o cliente quando pedem, e o aviso diz que o estorno continua com ele', function () {
    Storage::fake(config('consultas.comprovantes.disco', 'local'));
    Illuminate\Support\Facades\Notification::fake();

    app()->bind(EsajProvider::class, fn () => new EsajProviderFaturado);
    app()->singleton(FonteRegistry::class, fn () => new FonteRegistry([new TjalSegundoGrauEntregue]));

    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 0, 'fontes_selecionadas' => ['tjal_esaj_segundo_grau'],
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'status' => 'sucesso',
        'resultado_dados' => [
            '_alvo_contexto' => ['documento' => '23927194468', 'tipo_pessoa' => 'PF'],
            'tjal_esaj_segundo_grau' => ['status' => 'INDETERMINADO', 'mensagem' => 'sem veredito'],
        ],
    ]);
    // O estorno que o cliente recebeu quando a fonte falhou.
    App\Models\SaldoTransacao::create([
        'user_id' => $user->id, 'amount' => 1.00, 'balance_after' => 11.00, 'type' => 'consulta_refund',
        'source_type' => ConsultaLote::class, 'source_id' => $lote->id,
    ]);

    $comuns = ['chave' => 'tjal_esaj_segundo_grau', '--status' => 'INDETERMINADO',
        '--lote' => [$lote->id], '--no-interaction' => true];

    Artisan::call('consultas:backfill-fonte', $comuns);
    Illuminate\Support\Facades\Notification::assertNothingSent();

    // Segunda passagem, agora pedindo o aviso. O bloco já está entregue, então forçamos o estado
    // de furo de novo para a linha voltar a ser elegível.
    $r = ConsultaResultado::where('consulta_lote_id', $lote->id)->first();
    $dados = $r->resultado_dados;
    $dados['tjal_esaj_segundo_grau'] = ['status' => 'INDETERMINADO', 'mensagem' => 'sem veredito'];
    $r->update(['resultado_dados' => $dados]);

    Artisan::call('consultas:backfill-fonte', $comuns + ['--avisar-cliente' => true]);

    Illuminate\Support\Facades\Notification::assertSentTo($user,
        App\Notifications\ConsultaReexecutadaNotification::class,
        function ($n) use ($lote, $user) {
            $mail = $n->toMail($user);
            $corpo = implode(' ', array_map('strval', array_merge($mail->introLines, $mail->outroLines)));

            return $n->loteId === $lote->id
                && $n->estornado === 1.0
                && count($n->itens) === 1
                // A causa dita com honestidade: o furo foi NOSSO, não do órgão. É o que separa
                // este e-mail do da pendura, que culpa (corretamente, lá) a origem fora do ar.
                && str_contains($corpo, 'falha **nossa**')
                && ! str_contains($corpo, 'fora do ar')
                // O dinheiro: o estorno continua com ele e esta entrega não foi cobrada.
                // ⚠️ `Dinheiro::brl` usa NBSP entre "R$" e o número — procurar com espaço comum
                // aqui daria vermelho sobre um e-mail correto.
                && str_contains($corpo, Dinheiro::brl(1.00))
                && str_contains($corpo, 'não pagou por esta entrega')
                // O documento do alvo sai formatado — quem lê é o dono dele.
                && str_contains($corpo, '239.271.944-68');
        });
});
