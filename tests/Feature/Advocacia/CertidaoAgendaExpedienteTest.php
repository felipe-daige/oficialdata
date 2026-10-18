<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\CertidaoPedido;
use App\Models\ConsultaResultado;
use Illuminate\Support\Facades\Http;

/**
 * REGRESSÃO do lote 303 (2026-08-12): protocolo às 18h36 BRT e o backoff de RELÓGIO agendava a 1ª
 * conferência às 22h36, com o cartório fechado — e mais seis madrugada adentro.
 *
 * Cada conferência é uma chamada PAGA (R$ 0,20 no `certid/download`, inclusive no `612` de fila) e
 * consome uma das `maxVerificacoes()`. Sete delas com o cartório fechado é R$ 1,40 gastos sem
 * nenhuma chance de resposta, e a janela de conferências encurtada à toa — a mesma janela cujo
 * esgotamento faz o motor estornar o cliente com o emolumento de R$ 76,98 já perdido.
 *
 * Que o prazo corre só no expediente é da ORIGEM: a tabela pública do portal diz
 * `4 HORA(S) ÚTIL(EIS)` e o Provimento 149/CNJ/2023 art. 327 fala em horas úteis.
 */
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    // Esta regressão mede a trilha paga. O piloto próprio de produção não pode trocar seu provider.
    config()->set('consultas.registradores.direta.protocolo.certidao', false);
    config()->set('consultas.registradores.certidao_prazo_inicial_minutos', 30);
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.base_url', 'https://api.infosimples.com/api/v2/consultas');
    config()->set('consultas.providers.infosimples.token', 'tok');
    config()->set('consultas.registradores.login', 'conta@exemplo.com');
    config()->set('consultas.registradores.senha', 'segredo');
    config()->set('advocacia.fontes_publicas_liberadas', ['registradores_certidao']);
    config()->set('consultas.registradores.expediente', [
        'timezone' => 'America/Sao_Paulo',
        'inicio' => '09:00',
        'fim' => '16:00',
        'dias' => [1, 2, 3, 4, 5],
        'feriados' => [],
    ]);

    $this->mock(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class)
        ->shouldReceive('emolumento')->andReturn(76.98)
        // O prazo sai da MESMA linha da tabela que o preço — a fonte pede os dois.
        ->shouldReceive('prazoTexto')->andReturn('4 HORA(S) ÚTIL(EIS)');
});

afterEach(function () {
    \Illuminate\Support\Carbon::setTestNow();
    \Carbon\Carbon::setTestNow();
    \Carbon\CarbonImmutable::setTestNow();
});

function protocolarCertidao(string $agoraBrt): array
{
    // Quarta-feira 18h36 BRT = o momento exato do lote 303.
    $agora = \Carbon\CarbonImmutable::parse($agoraBrt, 'America/Sao_Paulo');
    \Illuminate\Support\Carbon::setTestNow($agora);
    \Carbon\Carbon::setTestNow($agora);
    \Carbon\CarbonImmutable::setTestNow($agora);

    Http::fake(['api.infosimples.com/*' => Http::response([
        'code' => 200,
        'code_message' => 'A requisição foi processada com sucesso.',
        'header' => [
            'billable' => true,
            'price' => '0.28',
            'requested_at' => now()->setTimezone('America/Sao_Paulo')->toIso8601String(),
        ],
        'errors' => null,
        'data' => [['numero_pedido' => 'P26080508027D']],
    ], 200)]);

    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['registradores_certidao'],
        alvo: [
            'cnpj' => '19131243000197', 'documento' => '19131243000197',
            'imovel_matricula' => '21916', 'imovel_cartorio' => '1',
            'imovel_municipio' => 'Taquaritinga', 'imovel_uf' => 'SP',
        ],
        etapas: ['Preparando consulta', 'Certidão de inteiro teor'],
    );

    return [$loteId, CertidaoPedido::where('tipo', 'registradores_certidao')->latest('id')->first()];
}

it('não agenda conferência com o cartório fechado', function () {
    [, $pedido] = protocolarCertidao('2026-08-12 18:36');

    expect($pedido)->not->toBeNull();

    // 30 minutos ÚTEIS depois das 18h36 de quarta é 9h30 de quinta — não 19h06 do mesmo dia.
    expect($pedido->proxima_verificacao_em->setTimezone('America/Sao_Paulo')->format('D d/m H:i'))
        ->toBe('Thu 13/08 09:30');
});

it('mostra ao cliente a previsão de entrega em hora útil, não em hora de relógio', function () {
    [$loteId] = protocolarCertidao('2026-08-12 18:36');

    $dados = (array) ConsultaResultado::where('consulta_lote_id', $loteId)->first()->resultado_dados;
    $bloco = $dados['registradores_certidao'] ?? [];

    expect($bloco['status_consulta'] ?? null)->toBe('EM_EMISSAO');

    // 4 h úteis a partir de quarta 18h36 = quinta 13h. Sem isto a tela diz "em até 4 horas úteis" e
    // o cliente lê "hoje à noite".
    expect(\Carbon\CarbonImmutable::parse($bloco['previsao_entrega_em'])->setTimezone('America/Sao_Paulo')->format('D d/m H:i'))
        ->toBe('Thu 13/08 13:00');

    // E a mensagem carrega a data, não só a promessa abstrata.
    expect($bloco['mensagem'] ?? '')->toContain('13/08/2026 às 13h00')
        ->and($bloco['mensagem'])->toContain('horas ÚTEIS');
});

it('o retry rápido de falha técnica não pula para fora do expediente', function () {
    // 🔴 Uma falha às 15h59m50s reagendava para 16h00m05s: chamada paga (R$ 0,20) com o cartório
    // fechado. O retry técnico é imediato DENTRO do expediente — fora dele, espera abrir.
    //
    // O cooldown é FIXADO aqui de propósito: o `phpunit.xml` força `CONSULTAS_AUTO_RETRY_COOLDOWN=0`
    // para o resto da suíte não dormir, e com 0 o retry cai no próprio instante da falha — que
    // ainda está dentro do expediente, e o cenário desta regressão deixa de existir. Herdando o
    // valor do ambiente, este teste passava só enquanto a config estivesse cacheada com outro
    // número (foi assim que ele passou até 2026-08-13).
    config()->set('consultas.retry.auto.cooldown_segundos', 15);
    $agora = \Carbon\CarbonImmutable::parse('2026-08-13 15:59:50', 'America/Sao_Paulo');
    \Illuminate\Support\Carbon::setTestNow($agora);
    \Carbon\Carbon::setTestNow($agora);
    \Carbon\CarbonImmutable::setTestNow($agora);

    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    $pedido = \App\Models\CertidaoPedido::create([
        'user_id' => $userId,
        'participante_id' => $participanteId,
        'alvo_tipo' => 'participante',
        'alvo_documento' => '19131243000197',
        'tipo' => 'registradores_certidao',
        'slug_obter' => 'registradores/certid/download',
        'estado' => \App\Models\CertidaoPedido::SOLICITADA,
        'correlacao' => ['numero_pedido' => 'P26080508027D'],
        'tentativas' => 0,
        'consulta_lote_id' => $loteId,
        'solicitado_em' => now()->subHours(4),
        'proxima_verificacao_em' => now()->subMinute(),
    ]);

    // Login recusado = falha transitória → retry técnico.
    Http::fake(['api.infosimples.com/*' => Http::response([
        'code' => 608,
        'code_message' => 'Os parâmetros foram recusados pelo site ou aplicativo de origem.',
        'header' => ['billable' => true, 'price' => '0.2'],
        'errors' => ['Não foi possível realizar o login.'],
        'data' => [],
    ], 200)]);

    app(\App\Services\Consultas\CertidaoPedidoService::class)->verificar($pedido);

    expect($pedido->refresh()->proxima_verificacao_em->setTimezone('America/Sao_Paulo')->format('D d/m H:i'))
        ->toBe('Fri 14/08 09:00');
});

it('pedido de sexta à noite só é conferido na segunda', function () {
    [, $pedido] = protocolarCertidao('2026-08-14 18:00');

    expect($pedido->proxima_verificacao_em->setTimezone('America/Sao_Paulo')->format('D d/m H:i'))
        ->toBe('Mon 17/08 09:30');
});
