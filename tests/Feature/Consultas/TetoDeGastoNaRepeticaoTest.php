<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Providers\PjeConsultaPublicaProvider;
use Illuminate\Support\Facades\DB;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Lote 1170 (23/11/2026): a repetição automática multiplicou o teto POR CHAMADA do PJe do TJBA
 * (R$ 1,60) e o 2º grau custou R$ 8,96. Na refação a 1ª chamada falhou (R$ 1,48) e a 2ª trouxe 188
 * processos (R$ 1,56): o teto de gasto tem que deixar UMA repetição cara e barrar a seguinte.
 */
function falhaDoTjba(float $preco): RespostaProvider
{
    return new RespostaProvider('retry', 200, [], 'O PJe TJBA não confirmou uma pesquisa completa.', false, $preco);
}

function rodarTjbaComRespostas(object $teste, array $respostas, int $chamadas): void
{
    config([
        'consultas.providers.tjba_pje.habilitado' => true, 'consultas.providers.tjba_pje.busca_partes_habilitada' => true,
        'services.twocaptcha.key' => 'teste', 'consultas.retry.auto.max_tentativas' => 2, 'consultas.retry.auto.cooldown_segundos' => 0,
        'advocacia.fontes_publicas_liberadas' => ['tjba_pje_segundo_grau'],
        // Aqui só o teto por fonte: o orçamento da consulta tem teste próprio (OrcamentoCustoConsultaTest).
        'consultas.orcamento_custo.fontes' => [],
    ]);
    \Pest\Laravel\partialMock(PjeConsultaPublicaProvider::class)->shouldReceive('consultar')->times($chamadas)->andReturn(...$respostas);

    ProcessarConsultaJob::dispatchSync(
        loteId: $teste->loteId, alvoTipo: 'participante', alvoId: $teste->participanteId, userId: $teste->userId, tabId: 'tab-test',
        consultasIncluidas: ['tjba_pje_segundo_grau'], alvo: ['cnpj' => '19131243000197', 'documento' => '19131243000197'],
        etapas: ['Preparando', 'Processos'], precosVenda: ['tjba_pje_segundo_grau' => 1.0],
    );
}

beforeEach(function () {
    [$this->loteId, $this->participanteId, $this->userId] = montarLoteParticipante();
    DB::table('consulta_lotes')->where('id', $this->loteId)->update(['status' => 'processando']);
    $this->dados = fn () => (array) ConsultaResultado::where('consulta_lote_id', $this->loteId)->first()->resultado_dados;
});

it('repete enquanto a fonte que falhou não gastou o teto, e para depois', function (float $preco, float $teto, int $chamadas) {
    config(['consultas.retry.auto.teto_gasto_reais' => $teto]);

    rodarTjbaComRespostas($this, [falhaDoTjba($preco)], $chamadas);

    expect(($this->dados)()['_fontes_erro']['tjba_pje_segundo_grau']['status'])->toBe('retry');
})->with([
    'busca comum, R$ 0,04: as duas repetições' => [0.04, 2.0, 3],
    'busca cara: uma repetição, e a segunda é barrada' => [1.56, 2.0, 2],
    'uma chamada acima do teto: nenhuma repetição' => [2.10, 2.0, 1],
    'teto zero desliga a regra' => [1.56, 0.0, 3],
]);

it('a repetição cara que dá certo entrega o resultado (lote 1170)', function () {
    $resposta = new RespostaProvider('nao_encontrado', 200, ['data' => [[
        'processos' => [], 'pagina_atual' => 1, 'paginas' => 1, 'total_encontrado' => 0,
    ]]], null, false, 1.56);

    rodarTjbaComRespostas($this, [falhaDoTjba(1.48), $resposta], 2);

    $dados = ($this->dados)();
    expect($dados)->toHaveKey('tjba_pje_segundo_grau')
        ->and($dados['_fontes_erro'] ?? [])->not->toHaveKey('tjba_pje_segundo_grau');
});

it('o teto de produção deixa uma repetição da busca mais cara do TJBA e barra a segunda', function () {
    $teto = (float) config('consultas.retry.auto.teto_gasto_reais');
    $maisCara = config('consultas.providers.tjba_pje.max_buscas_particao') * config('consultas.providers.tjba_pje.custo_captcha');

    expect($teto)->toBeGreaterThan($maisCara)->toBeLessThan(2 * $maisCara);
});
