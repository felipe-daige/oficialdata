<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\Contracts\FonteBloqueioReembolsavel;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * REGRESSÃO de dinheiro dos lotes #298 e #299 (2026-08-11).
 *
 * O usuário pediu a matrícula 21916 do 1º RI de Taquaritinga/SP duas vezes. Nas duas o ONR recusou
 * — "A matrícula já foi solicitada para o cartório selecionado." — porque o smoke da manhã
 * (`VM030132758`) ainda estava vigente na nossa conta do portal. R$ 44,00 saíram do saldo em cada
 * tentativa e nenhum centavo voltou: R$ 88,00 por dois documentos que nunca foram protocolados.
 *
 * A causa é de classificação, não de cobrança. A recusa vem como `620` faturado, que
 * `ClassificadorCodigo` mapeia para `erro_participante` — e `erro_participante` não está em
 * `ResultadoFonte::ehFalhaEstornavel()` (só `fatal` e `retry` estão). O motor concluiu que o
 * cliente tinha recebido algo.
 *
 * O agravante desta fonte: R$ 23,08 dos R$ 44,00 são emolumento repassado ao cartório. A resposta
 * do ONR diz textualmente que não houve desconto de créditos na nossa conta — reter o valor é
 * embolsar um emolumento que ninguém pagou.
 */
beforeEach(function () {
    Http::preventStrayRequests();
    Cache::flush();

    [$this->loteId, $this->participanteId, $userId] = montarLoteParticipante();
    $this->user = User::findOrFail($userId);

    config()->set('advocacia.fontes_publicas_liberadas', ['registradores_matricula']);
    config()->set('consultas.registradores.login', 'teste@oficialdata.test');
    config()->set('consultas.registradores.senha', 'segredo-de-teste');
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');

    // A cotação real é uma cascata de 5 postbacks; aqui só interessa que a fonte TEM preço.
    $this->mock(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class)
        ->shouldReceive('emolumento')->andReturn(23.08)
        ->shouldReceive('municipios')->andReturn([]);
});

/** A resposta exata medida em produção nos lotes #298 e #299. */
function respostaJaSolicitada(): array
{
    return [
        'code' => 620,
        'code_message' => 'O site ou aplicativo de origem emitiu um erro que provavelmente não mudará '
            .'em breve para esta consulta. Leia-o para saber mais.',
        'header' => ['billable' => true, 'price' => '0.28'],
        'errors' => [
            'A matrícula já foi solicitada para o cartório selecionado.',
            'Não ocorreu nenhum desconto de créditos da sua conta do Registradores/ONR nesta operação.',
        ],
        'data' => [],
    ];
}

function alvoImovelDedup(int $participanteId): array
{
    return [
        'tipo' => 'participante',
        'id' => $participanteId,
        'tipo_pessoa' => 'PF',
        'documento' => '44227304873',
        'imovel_matricula' => '21916',
        'imovel_cartorio' => '1',
        'imovel_municipio' => 'Taquaritinga',
        'imovel_uf' => 'SP',
    ];
}

it('reconhece a recusa do ONR como bloqueio reembolsável', function () {
    $bloco = (new RegistradoresMatriculaFonte)->blocoDedupReembolsavel(respostaJaSolicitada());

    expect($bloco)->not->toBeNull();
    // `status_consulta`, o vocabulário da FONTE DE DADO. A chave `status` (do irmão de certidão)
    // passava neste teste e sumia no card: o presenter lê `status_consulta`, então o bloco do
    // estorno renderizava sem item nenhum e a análise do lote o jogava em "sem fontes de
    // regularidade" — o mesmo defeito de apresentação corrigido para o caminho de sucesso.
    expect($bloco['registradores_matricula']['status_consulta'])->toBe('INDISPONIVEL')
        ->and($bloco['registradores_matricula'])->not->toHaveKey('status');
});

it('não confunde a recusa com o 620 de portal sem saldo', function () {
    // Mesmo código, desfecho oposto: sem saldo o pedido é REPRESADO na fila de crédito e sai quando
    // o admin depositar. Tratar como bloqueio reembolsável mataria o pedido do cliente.
    $semSaldo = respostaJaSolicitada();
    $semSaldo['errors'] = [
        'Não há saldo suficiente para completar essa operação.',
        'Não ocorreu nenhum desconto de créditos da sua conta do Registradores/ONR nesta operação.',
    ];

    expect((new RegistradoresMatriculaFonte)->blocoDedupReembolsavel($semSaldo))->toBeNull();
});

it('estorna os R$ 44,00 quando o cartório recusa por pedido já existente', function () {
    Http::fake(['api.infosimples.com/*' => Http::response(respostaJaSolicitada(), 200)]);

    $lote = ConsultaLote::create([
        'user_id' => $this->user->id,
        'fontes_selecionadas' => ['registradores_matricula'],
        'status' => ConsultaLote::STATUS_PROCESSANDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 44.00,
        'tab_id' => 'tab-ja-solicitada',
    ]);
    $lote->participantes()->attach($this->participanteId);

    \App\Jobs\ProcessarConsultaJob::dispatchSync(
        loteId: $lote->id,
        alvoTipo: 'participante',
        alvoId: $this->participanteId,
        userId: (int) $this->user->id,
        tabId: 'tab-ja-solicitada',
        consultasIncluidas: ['registradores_matricula'],
        alvo: alvoImovelDedup($this->participanteId),
        etapas: [],
        alvoIndice: 1,
        totalAlvos: 1,
        precosVenda: ['registradores_matricula' => 44.00],
    );

    expect((float) Cache::get("consulta_estorno:{$lote->id}:participante:{$this->participanteId}"))
        ->toBe(44.00);

    // Sai de `_fontes_erro` como `fatal` (o status FINAL), não com o `erro_participante` cru:
    // gravar o cru fazia a reconsulta ser oferecida e cobrada (lote 751). A origem RESPONDEU —
    // sem a marca, a trilha do admin pintava "falha permanente" (lote #951). A mensagem é da
    // fonte, porque `error_message` é uma coluna só para o alvo inteiro (lote #949).
    $erro = ConsultaResultado::where('consulta_lote_id', $lote->id)->first()->resultado_dados['_fontes_erro']['registradores_matricula'] ?? [];
    expect($erro['status'] ?? null)->toBe('fatal')
        ->and($erro['origem_respondeu'] ?? null)->toBeTrue()
        ->and($erro['mensagem'] ?? null)->not->toBeEmpty();

    $saldoAntes = app(\App\Services\SaldoService::class)->getBalance($this->user->fresh());
    app(\App\Services\Consultas\FecharLoteService::class)->fechar($lote->id, resumo: []);

    expect(app(\App\Services\SaldoService::class)->getBalance($this->user->fresh()))
        ->toBe(round($saldoAntes + 44.00, 2));
});

it('explica o bloqueio em vez de repetir o jargão do provedor', function () {
    Http::fake(['api.infosimples.com/*' => Http::response(respostaJaSolicitada(), 200)]);

    $lote = ConsultaLote::create([
        'user_id' => $this->user->id,
        'fontes_selecionadas' => ['registradores_matricula'],
        'status' => ConsultaLote::STATUS_PROCESSANDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 44.00,
        'tab_id' => 'tab-mensagem',
    ]);
    $lote->participantes()->attach($this->participanteId);

    \App\Jobs\ProcessarConsultaJob::dispatchSync(
        loteId: $lote->id,
        alvoTipo: 'participante',
        alvoId: $this->participanteId,
        userId: (int) $this->user->id,
        tabId: 'tab-mensagem',
        consultasIncluidas: ['registradores_matricula'],
        alvo: alvoImovelDedup($this->participanteId),
        etapas: [],
        alvoIndice: 1,
        totalAlvos: 1,
        precosVenda: ['registradores_matricula' => 44.00],
    );

    $dados = (array) ConsultaResultado::where('consulta_lote_id', $lote->id)->first()->resultado_dados;
    $mensagem = (string) ($dados['registradores_matricula']['mensagem'] ?? '');

    // O que o lote #299 mostrou ao usuário: "O site ou aplicativo de origem emitiu um erro que
    // provavelmente não mudará em breve para esta consulta. Leia-o para saber mais." Isso não é
    // informação, é o provedor pedindo desculpa por si mesmo.
    expect($mensagem)->not->toContain('site ou aplicativo de origem');

    // Precisa dizer as três coisas que evitam o cliente tentar de novo e pagar de novo.
    expect($mensagem)->toContain('já foi pedida')
        ->and($mensagem)->toContain('Nada foi protocolado')
        ->and($mensagem)->toContain('voltou integralmente');
});

/**
 * O gatilho é a declaração de "não houve desconto de créditos", não a frase do duplicado. Uma
 * matrícula que não existe recusa com outro texto e não protocola nada — cobrar por ela seria o
 * mesmo defeito dos lotes #298/#299 com outra roupa.
 */
it('estorna qualquer recusa em que o ONR declara não ter debitado', function () {
    $inexistente = respostaJaSolicitada();
    $inexistente['errors'] = [
        'Matrícula não localizada no cartório selecionado.',
        'Não ocorreu nenhum desconto de créditos da sua conta do Registradores/ONR nesta operação.',
    ];

    $bloco = (new RegistradoresMatriculaFonte)->blocoDedupReembolsavel($inexistente);

    expect($bloco)->not->toBeNull();

    $mensagem = $bloco['registradores_matricula']['mensagem'];
    // Repassa o motivo do cartório em vez de inventar um genérico.
    expect($mensagem)->toContain('Matrícula não localizada')
        ->and($mensagem)->toContain('voltou integralmente');
});

it('não trata como recusa o erro que o ONR não declarou grátis', function () {
    // Sem a declaração de "não houve desconto", não dá para afirmar que o emolumento não saiu —
    // e estornar às cegas seria devolver ao cliente um valor que o cartório cobrou de nós.
    $ambiguo = respostaJaSolicitada();
    $ambiguo['errors'] = ['O cartório está temporariamente indisponível.'];

    expect((new RegistradoresMatriculaFonte)->blocoDedupReembolsavel($ambiguo))->toBeNull();
});

it('a base de certidões continua sob o mesmo contrato — o dedup do TJRJ não pode regredir', function () {
    // O contrato nasceu generalizando o caminho que já existia para certidão; se a base sair dele,
    // o TJRJ volta a cobrar 30 dias de bloqueio sem estornar.
    expect(is_subclass_of(
        \App\Services\Consultas\Fontes\FonteCertidaoInfoSimples::class,
        FonteBloqueioReembolsavel::class,
    ))->toBeTrue();
});
