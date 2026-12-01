<?php

use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Os dois defeitos de dinheiro do lote 297, cada um com seu teste.
 *
 * O que aconteceu lá: o município foi digitado "Taquatiringa" (o certo é Taquaritinga). A cotação
 * não achou a cidade, a fonte ficou indisponível — e mesmo assim R$ 31 saíram do cliente e não
 * voltaram. Duas falhas independentes, ambas invisíveis para uma suíte que nunca executou o lote
 * com a cotação falhando:
 *
 *   1. COBRANÇA: `precoDe()` cai no `precoReferencia()` quando não consegue cotar — um piso de
 *      vitrine (o cartório mais barato do país). Cobrar por ele é cobrar um chute.
 *   2. ESTORNO: o job pulava a fonte inaplicável sem devolver nada, porque o comentário original
 *      ("sem chamar nem cobrar") valia no lote de plano, onde o débito é por fonte executada.
 *      No lote avulso o cliente paga adiantado.
 */
beforeEach(function () {
    // Sem `Bus::fake()` aqui de propósito: ele intercepta também o `dispatchSync`, e os testes de
    // estorno precisam que o job RODE de verdade. Quem despacha em lote fake o Bus localmente.
    Http::preventStrayRequests();
    Cache::flush();

    [$this->loteId, $this->participanteId, $userId] = montarLoteParticipante();
    $this->user = User::findOrFail($userId);

    config()->set('advocacia.fontes_publicas_liberadas', ['registradores_matricula']);
    config()->set('consultas.registradores.login', 'teste@oficialdata.test');
    config()->set('consultas.registradores.senha', 'segredo-de-teste');
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
});

/** Cotação impossível de fazer: sem ela, a fonte não tem preço real. */
function semCotacao(): void
{
    // A página pública é WebForms puro; devolver corpo vazio faz a cascata parar no primeiro passo,
    // que é exatamente o desfecho de "não deu para cotar".
    Http::fake(['ridigital.org.br/*' => Http::response('', 200)]);
}

it('não debita quando não foi possível cotar o cartório', function () {
    Bus::fake();
    semCotacao();

    $saldoAntes = app(\App\Services\SaldoService::class)->getBalance($this->user);

    $resposta = $this->actingAs($this->user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$this->participanteId],
        'fontes' => ['registradores_matricula'],
        'tab_id' => 'tab-sem-cotacao',
        'dados_pf' => [[
            'tipo' => 'participante',
            'id' => $this->participanteId,
            'imovel_matricula' => '21916',
            'imovel_cartorio' => '1',
            'imovel_municipio' => 'Taquatiringa',
            'imovel_uf' => 'SP',
        ]],
    ])->assertStatus(422);

    expect($resposta->json('fontes_sem_preco'))->toBe(['registradores_matricula']);

    // O que não pode acontecer de jeito nenhum: cobrar o piso da vitrine por um documento cujo
    // custo real ninguém conferiu.
    expect(app(\App\Services\SaldoService::class)->getBalance($this->user))->toBe($saldoAntes);
    expect(ConsultaLote::where('tab_id', 'tab-sem-cotacao')->exists())->toBeFalse();
});

it('estorna o valor cobrado quando a fonte fica inaplicável no meio do lote', function () {
    // O lote já foi cobrado (é o que o `executar` faz antes de despachar os jobs). Aqui exercitamos
    // o job: fonte inaplicável tem que devolver o que o cliente pagou por ela.
    semCotacao();

    $lote = ConsultaLote::create([
        'user_id' => $this->user->id,
        'fontes_selecionadas' => ['registradores_matricula'],
        'status' => ConsultaLote::STATUS_PROCESSANDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 44.00,
        'tab_id' => 'tab-estorno',
    ]);
    $lote->participantes()->attach($this->participanteId);

    \App\Jobs\ProcessarConsultaJob::dispatchSync(
        loteId: $lote->id,
        alvoTipo: 'participante',
        alvoId: $this->participanteId,
        userId: (int) $this->user->id,
        tabId: 'tab-estorno',
        consultasIncluidas: ['registradores_matricula'],
        alvo: [
            'tipo' => 'participante',
            'id' => $this->participanteId,
            'tipo_pessoa' => 'PF',
            'documento' => '44227304873',
            'imovel_matricula' => '21916',
            'imovel_cartorio' => '1',
            'imovel_municipio' => 'Taquatiringa',
            'imovel_uf' => 'SP',
        ],
        etapas: [],
        alvoIndice: 1,
        totalAlvos: 1,
        precosVenda: ['registradores_matricula' => 44.00],
    );

    // O job não estorna sozinho: acumula o valor e o FecharLoteService devolve ao fechar.
    expect((float) Cache::get("consulta_estorno:{$lote->id}:participante:{$this->participanteId}"))
        ->toBe(44.00);

    $saldoAntes = app(\App\Services\SaldoService::class)->getBalance($this->user->fresh());
    app(\App\Services\Consultas\FecharLoteService::class)->fechar($lote->id, resumo: []);

    expect(app(\App\Services\SaldoService::class)->getBalance($this->user->fresh()))
        ->toBe(round($saldoAntes + 44.00, 2));
});

it('lote de plano segue sem estorno — lá o débito é por fonte executada', function () {
    semCotacao();

    $lote = ConsultaLote::create([
        'user_id' => $this->user->id,
        'fontes_selecionadas' => ['registradores_matricula'],
        'status' => ConsultaLote::STATUS_PROCESSANDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'tab_id' => 'tab-plano',
    ]);
    $lote->participantes()->attach($this->participanteId);

    \App\Jobs\ProcessarConsultaJob::dispatchSync(
        loteId: $lote->id,
        alvoTipo: 'participante',
        alvoId: $this->participanteId,
        userId: (int) $this->user->id,
        tabId: 'tab-plano',
        consultasIncluidas: ['registradores_matricula'],
        alvo: [
            'tipo' => 'participante',
            'id' => $this->participanteId,
            'tipo_pessoa' => 'PF',
            'documento' => '44227304873',
            'imovel_matricula' => '21916',
            'imovel_cartorio' => '1',
            'imovel_municipio' => 'Taquatiringa',
            'imovel_uf' => 'SP',
        ],
        etapas: [],
        alvoIndice: 1,
        totalAlvos: 1,
        precosVenda: null,
    );

    expect((float) Cache::get("consulta_estorno:{$lote->id}:participante:{$this->participanteId}", 0))
        ->toBe(0.0);
});

it('aponta o município digitado errado e sugere o certo', function () {
    // A lista do portal chega pela mesma página; aqui ela é fixa para o teste não depender da rede.
    foreach (\App\Services\Consultas\Cartorio\CotacaoRiDigital::SERVICOS_MEDIDOS as $servico) {
        Cache::put(\App\Services\Consultas\Cartorio\CotacaoRiDigital::chaveCacheMunicipios('SP', $servico), ['TAQUARITINGA', 'SÃO PAULO', 'CAMPINAS'], now()->addHour());
    }
    Http::fake(['ridigital.org.br/*' => Http::response('', 200)]);

    $fonte = app(\App\Services\Consultas\FonteRegistry::class)->get('registradores_matricula');

    $motivo = $fonte->motivoIndisponivel([
        'imovel_matricula' => '21916',
        'imovel_cartorio' => '1',
        'imovel_municipio' => 'Taquatiringa',
        'imovel_uf' => 'SP',
    ]);

    // Na tela o ONR virou "serviço de registro de imóveis" (12/11/2026).
    expect($motivo)->toContain('não existe no cadastro de cartórios do serviço de registro de imóveis')
        ->and($motivo)->toContain('Você quis dizer "TAQUARITINGA"?');
});

it('não sugere município parecido quando a diferença é grande demais', function () {
    // "Santos" contra "Salto" é distância 2 em 6 letras: perto o bastante para o Levenshtein cru,
    // longe demais para ser um palpite honesto. Sugestão errada faz comprar do cartório errado.
    foreach (\App\Services\Consultas\Cartorio\CotacaoRiDigital::SERVICOS_MEDIDOS as $servico) {
        Cache::put(\App\Services\Consultas\Cartorio\CotacaoRiDigital::chaveCacheMunicipios('SP', $servico), ['SALTO', 'CAMPINAS'], now()->addHour());
    }

    expect(app(CotacaoRiDigital::class)->municipioParecido('SP', 'Santos'))->toBeNull();
});
