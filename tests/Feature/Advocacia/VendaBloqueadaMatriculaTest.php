<?php

use App\Models\CartorioDocumentoPedido;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Cartorio\RegistroPedidosCartorio;
use App\Services\Consultas\CertidaoPedidoService;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * REGRESSÃO do laço mais caro do vertical (lotes #298, #299 e #300 — R$ 132,00 em três rodadas).
 *
 * O RI Digital recusa um segundo pedido da mesma matrícula no mesmo cartório enquanto o anterior
 * está vigente, e o bloqueio vale para a NOSSA conta PJ inteira — não por cliente. A recusa vem
 * `620` **faturada**: o cliente pagava, apanhava da origem e era estornado sem receber documento.
 *
 * O estorno automático (`FonteBloqueioReembolsavel`) conserta o dinheiro e não conserta o laço:
 * nada impedia a mesma venda de acontecer de novo no minuto seguinte. Estes testes cobrem o gate
 * que recusa ANTES de debitar.
 */
beforeEach(function () {
    Http::preventStrayRequests();
    Cache::flush();

    config()->set('consultas.registradores.login', 'conta@oficialdata.test');
    config()->set('consultas.registradores.senha', 'segredo');
    config()->set('consultas.registradores.janela_bloqueio_dias', 7);

    $this->fonte = new RegistradoresMatriculaFonte;
});

function alvoImovelBloqueio(array $extra = []): array
{
    return array_merge([
        'tipo_pessoa' => 'PF',
        'documento' => '44227304873',
        'imovel_matricula' => '21916',
        'imovel_cartorio' => '1',
        'imovel_municipio' => 'Taquaritinga',
        'imovel_uf' => 'SP',
    ], $extra);
}

function registrarPedidoVigente(array $extra = []): CartorioDocumentoPedido
{
    return CartorioDocumentoPedido::create(array_merge([
        'documento' => 'registradores_matricula',
        'user_id' => User::factory()->create()->id,
        'uf' => 'SP',
        'municipio' => 'Taquaritinga',
        'municipio_slug' => 'taquaritinga',
        'cartorio' => 1,
        'matricula' => '21916',
        'origem' => CartorioDocumentoPedido::ORIGEM_PROTOCOLO,
        'numero_pedido' => 'VM030132758',
        'observado_em' => now()->subDay(),
    ], $extra));
}

it('libera a venda quando o imóvel não tem pedido vigente', function () {
    expect($this->fonte->motivoVendaBloqueada(alvoImovelBloqueio()))->toBeNull();
});

it('recusa a venda do imóvel com pedido vigente', function () {
    registrarPedidoVigente();

    $motivo = $this->fonte->motivoVendaBloqueada(alvoImovelBloqueio());

    expect($motivo)->not->toBeNull()
        // Data do pedido e data em que libera: sem elas o usuário só sabe que "não pode", tenta de
        // novo amanhã e recebe a mesma recusa.
        ->and($motivo)->toContain(now()->subDay()->format('d/m/Y'))
        ->and($motivo)->toContain(now()->subDay()->addDays(7)->format('d/m/Y'))
        ->and($motivo)->toContain('Meus Arquivos')
        // 🔴 O pedido anterior pode ser de OUTRO cliente da conta PJ: dizer quem pediu vazaria a
        // carteira de um usuário para outro.
        ->and(mb_strtolower($motivo))->not->toContain('cliente ')
        ->and($motivo)->not->toContain('VM030132758');
});

it('para de bloquear quando a janela vence', function () {
    registrarPedidoVigente(['observado_em' => now()->subDays(8)]);

    expect($this->fonte->motivoVendaBloqueada(alvoImovelBloqueio()))->toBeNull();
});

/**
 * O bloqueio é por imóvel, não por cartório nem por município: barrar demais recusaria venda
 * legítima do vizinho.
 */
it('não confunde imóveis diferentes', function () {
    registrarPedidoVigente();

    expect($this->fonte->motivoVendaBloqueada(alvoImovelBloqueio(['imovel_matricula' => '21917'])))->toBeNull()
        ->and($this->fonte->motivoVendaBloqueada(alvoImovelBloqueio(['imovel_cartorio' => '2'])))->toBeNull()
        ->and($this->fonte->motivoVendaBloqueada(alvoImovelBloqueio(['imovel_municipio' => 'Ribeirão Preto'])))->toBeNull()
        ->and($this->fonte->motivoVendaBloqueada(alvoImovelBloqueio(['imovel_uf' => 'MG'])))->toBeNull();
});

/**
 * O município é digitado à mão e o cartório chega como "1", "01" ou "1º" dependendo da tela. Um
 * espaço a mais reabriria o laço inteiro.
 */
it('casa o imóvel apesar de grafia e zeros à esquerda', function () {
    registrarPedidoVigente();

    expect($this->fonte->motivoVendaBloqueada(alvoImovelBloqueio([
        'imovel_municipio' => '  TAQUARITINGA ',
        'imovel_cartorio' => '01',
        'imovel_uf' => 'sp',
    ])))->not->toBeNull();
});

/**
 * 🔴 A validação do POST aceita `.`, `-` e `/` na matrícula (fazem parte da grafia de outros
 * identificadores de imóvel). Sem normalizar, o usuário barrado redigita "21.916" ou "021916",
 * passa pelo gate, e o ONR devolve o mesmo `620` FATURADO — o ciclo cobrar-recusar-estornar
 * reaberto por um ponto.
 */
it('não deixa a pontuação da matrícula furar o bloqueio', function () {
    registrarPedidoVigente();

    foreach (['21.916', '021916', '21-916', ' 21916 '] as $grafia) {
        expect($this->fonte->motivoVendaBloqueada(alvoImovelBloqueio(['imovel_matricula' => $grafia])))
            ->not->toBeNull("grafia {$grafia} deveria bater no bloqueio");
    }
});

/** A normalização não pode colidir imóveis distintos: 21916 e 219160 seguem separados. */
it('normaliza sem fundir matrículas diferentes', function () {
    registrarPedidoVigente();

    expect($this->fonte->motivoVendaBloqueada(alvoImovelBloqueio(['imovel_matricula' => '219160'])))->toBeNull()
        ->and($this->fonte->motivoVendaBloqueada(alvoImovelBloqueio(['imovel_matricula' => '2191'])))->toBeNull();
});

it('some do motor: fonte bloqueada não é aplicável ao alvo', function () {
    // Sem cotação a fonte já seria inaplicável por outro motivo — o mock garante que o teste mede
    // o BLOQUEIO, não a falta de preço.
    $this->mock(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class)
        ->shouldReceive('emolumento')->andReturn(23.08)
        ->shouldReceive('municipios')->andReturn(['Taquaritinga']);

    expect($this->fonte->aplicavelPara(alvoImovelBloqueio()))->toBeTrue();

    registrarPedidoVigente();

    expect($this->fonte->aplicavelPara(alvoImovelBloqueio()))->toBeFalse()
        ->and($this->fonte->motivoIndisponivel(alvoImovelBloqueio()))->toContain('já foi pedida');
});

/**
 * O gate do catálogo é o que a tela de venda consulta. Só fonte que declara `FonteVendaBloqueada`
 * responde: usar `aplicavelPara()` genérico aqui recusaria a CND Municipal, que só recebe a
 * inscrição municipal dentro do job.
 */
it('o catálogo devolve a fonte bloqueada com o motivo', function () {
    registrarPedidoVigente();

    $bloqueadas = app(CatalogoFontesAvulsas::class)
        ->fontesComVendaBloqueada(['registradores_matricula', 'cnd_municipal'], alvoImovelBloqueio());

    expect(array_keys($bloqueadas))->toBe(['registradores_matricula'])
        ->and($bloqueadas['registradores_matricula'])->toContain('já foi pedida');
});

it('protocolo aceito passa a bloquear a próxima venda do mesmo imóvel', function () {
    $this->mock(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class)
        ->shouldReceive('emolumento')->andReturn(23.08)
        ->shouldReceive('municipios')->andReturn(['Taquaritinga']);

    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    expect($this->fonte->motivoVendaBloqueada(alvoImovelBloqueio()))->toBeNull();

    app(CertidaoPedidoService::class)->criar(
        $this->fonte,
        alvoImovelBloqueio(['tipo' => 'participante', 'id' => $participanteId]),
        ['numero_pedido' => 'VM030158741'],
        $userId,
        'participante',
        $participanteId,
        '44227304873',
        $loteId,
    );

    $registro = app(RegistroPedidosCartorio::class)->vigente('registradores_matricula', [
        'matricula' => '21916', 'cartorio' => '1', 'municipio' => 'Taquaritinga', 'uf' => 'SP',
    ]);

    expect($registro)->not->toBeNull()
        ->and($registro->origem)->toBe(CartorioDocumentoPedido::ORIGEM_PROTOCOLO)
        ->and($registro->numero_pedido)->toBe('VM030158741')
        ->and($registro->consulta_lote_id)->toBe($loteId)
        ->and($this->fonte->motivoVendaBloqueada(alvoImovelBloqueio()))->not->toBeNull();
});

/**
 * O outro lado do laço: quando a origem RECUSA por duplicidade, ela acabou de declarar que o
 * documento está vigente na nossa conta. Sem gravar isso, o estorno acontece e a mesma venda pode
 * ser feita de novo amanhã — que é exatamente o que houve nos lotes #299 e #300.
 */
it('a recusa da origem passa a bloquear a próxima venda', function () {
    Http::fake(['api.infosimples.com/*' => Http::response([
        'code' => 620,
        'header' => ['billable' => true, 'price' => '0.28'],
        'errors' => [
            'A matrícula já foi solicitada para o cartório selecionado.',
            'Não ocorreu nenhum desconto de créditos da sua conta do Registradores/ONR nesta operação.',
        ],
        'data' => [],
    ], 200)]);

    $this->mock(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class)
        ->shouldReceive('emolumento')->andReturn(23.08)
        ->shouldReceive('municipios')->andReturn(['Taquaritinga']);

    config()->set('advocacia.fontes_publicas_liberadas', ['registradores_matricula']);
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');

    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    \App\Jobs\ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-recusa',
        consultasIncluidas: ['registradores_matricula'],
        alvo: alvoImovelBloqueio(['tipo' => 'participante', 'id' => $participanteId]),
        etapas: [],
        alvoIndice: 1,
        totalAlvos: 1,
        precosVenda: ['registradores_matricula' => 44.00],
    );

    $registro = app(RegistroPedidosCartorio::class)->vigente('registradores_matricula', [
        'matricula' => '21916', 'cartorio' => '1', 'municipio' => 'Taquaritinga', 'uf' => 'SP',
    ]);

    // `recusa`, não `protocolo`: a origem não cobrou emolumento e não há protocolo a acompanhar —
    // mas bloqueia a venda seguinte do mesmo jeito.
    expect($registro)->not->toBeNull()
        ->and($registro->origem)->toBe(CartorioDocumentoPedido::ORIGEM_RECUSA)
        ->and($registro->numero_pedido)->toBeNull()
        ->and($this->fonte->motivoVendaBloqueada(alvoImovelBloqueio()))->not->toBeNull();
});

/**
 * Registrar não pode derrubar um pedido pago: o dinheiro já se moveu quando esta linha roda. O pior
 * caso aceitável é voltar ao laço antigo (cobrar e estornar), nunca perder o pedido.
 */
it('não quebra quando o imóvel do contexto está incompleto', function () {
    $registro = app(RegistroPedidosCartorio::class)->registrar(
        'registradores_matricula',
        ['matricula' => '21916'], // sem cartório/município/UF
        User::factory()->create()->id,
        CartorioDocumentoPedido::ORIGEM_PROTOCOLO,
    );

    expect($registro)->toBeNull()
        ->and(CartorioDocumentoPedido::count())->toBe(0);
});
