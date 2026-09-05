<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\CertidaoPedido;
use App\Models\ConsultaResultado;
use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use Illuminate\Support\Facades\Http;

/**
 * O prazo é do CARTÓRIO, não da nossa config.
 *
 * A tela prometia "4 horas úteis" fixo para todo pedido. Os 4 h são a linha do inteiro teor **por
 * matrícula** em Taquaritinga/SP: a mesma tabela do mesmo cartório publica `5 DIA(S) ÚTIL(EIS)`
 * para `Documento Arquivado`, para `Transcrição` e para o próprio inteiro teor pedido por endereço
 * (medido 2026-08-13, 49 linhas).
 *
 * 🔴 O erro custa dinheiro nos dois sentidos:
 *  - prometer 4 h num pedido de 5 dias faz o cliente concluir no dia seguinte que travou e pedir de
 *    novo — segundo emolumento de R$ 76,98, que o cartório não estorna;
 *  - a mesma promessa dimensiona a agenda: o backoff denso termina onde o prazo publicado vence, e
 *    a janela de conferências é o que decide quando o motor desiste e estorna o cliente com o
 *    emolumento já gasto.
 *
 * O prazo é cotado na MESMA linha e na MESMA cascata do preço (nenhuma requisição a mais) e fica
 * CONGELADO em `certidao_pedidos.alvo_contexto` — a etapa 2 roda horas depois, num processo que não
 * tem mais o alvo em mãos.
 */
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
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
});

afterEach(function () {
    \Illuminate\Support\Carbon::setTestNow();
    \Carbon\Carbon::setTestNow();
    \Carbon\CarbonImmutable::setTestNow();
});

/** Protocola um pedido real com o prazo que o cartório publicaria na tabela. */
function protocolarComPrazo(string $prazoPublicado, string $agoraBrt = '2026-08-12 10:00'): array
{
    $agora = \Carbon\CarbonImmutable::parse($agoraBrt, 'America/Sao_Paulo');
    \Illuminate\Support\Carbon::setTestNow($agora);
    \Carbon\Carbon::setTestNow($agora);
    \Carbon\CarbonImmutable::setTestNow($agora);

    test()->mock(CotacaoRiDigital::class)
        ->shouldReceive('emolumento')->andReturn(76.98)
        ->shouldReceive('prazoTexto')->andReturn($prazoPublicado)
        ->shouldReceive('municipios')->andReturn(['Taquaritinga']);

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

    $pedido = CertidaoPedido::where('tipo', 'registradores_certidao')->latest('id')->first();
    $bloco = (array) ((array) ConsultaResultado::where('consulta_lote_id', $loteId)->first()->resultado_dados)['registradores_certidao'];

    return [$pedido, $bloco];
}

it('promete o prazo em DIAS quando é isso que o cartório publica', function () {
    [$pedido, $bloco] = protocolarComPrazo('5 DIA(S) ÚTIL(EIS)');

    // 5 dias úteis num expediente de 9h–16h = 5 × 420 minutos. Contar em relógio corrido cairia num
    // sábado; contar em hora e chamar de "35 horas úteis" está certo e ninguém entende.
    expect($pedido->alvo_contexto['prazo_minutos'])->toBe(2100);

    expect($bloco['mensagem'])->toContain('5 dias ÚTEIS')
        ->and($bloco['mensagem'])->not->toContain('4 horas');

    // Quarta 10h + 5 dias úteis = quarta seguinte, 10h. É a data que o card congela e o cliente lê.
    expect(\Carbon\CarbonImmutable::parse($bloco['previsao_entrega_em'])->setTimezone('America/Sao_Paulo')->format('D d/m H:i'))
        ->toBe('Wed 19/08 10:00');
});

it('continua prometendo 4 horas onde o cartório publica 4 horas', function () {
    [$pedido, $bloco] = protocolarComPrazo('4 HORA(S) ÚTIL(EIS)');

    expect($pedido->alvo_contexto['prazo_minutos'])->toBe(240)
        ->and($bloco['mensagem'])->toContain('4 horas ÚTEIS');

    expect(\Carbon\CarbonImmutable::parse($bloco['previsao_entrega_em'])->setTimezone('America/Sao_Paulo')->format('D d/m H:i'))
        ->toBe('Wed 12/08 14:00');
});

it('cai no prazo publicado em config quando a linha do cartório não traz prazo', function () {
    // Medido: há linhas na tabela sem célula de prazo. Sem prazo cotado, vale o publicado em config
    // — e nada é congelado no pedido, para o dia em que a tabela passar a trazer.
    [$pedido, $bloco] = protocolarComPrazo('');

    expect($pedido->alvo_contexto)->not->toHaveKey('prazo_minutos')
        ->and($bloco['mensagem'])->toContain('4 horas ÚTEIS');
});

it('a agenda da etapa 2 usa o prazo congelado, não o de config', function () {
    // O backoff é denso enquanto a promessa da origem está de pé e largo depois dela. Com 5 dias
    // publicados, a 8ª conferência ainda está DENTRO do prazo — com os 240 de config, ela já teria
    // caído no degrau longo e o documento apareceria na tela uma hora depois de existir.
    [$pedido] = protocolarComPrazo('5 DIA(S) ÚTIL(EIS)');

    $fonte = app(\App\Services\Consultas\FonteRegistry::class)->get('registradores_certidao');
    $fonte->usarPrazoEntregaMinutos($pedido->alvo_contexto['prazo_minutos']);

    expect($fonte->intervaloVerificacaoMinutos(8))->toBe(30);

    // E sem o congelado, a mesma 8ª conferência já é a do degrau longo.
    $fonte->usarPrazoEntregaMinutos(null);
    expect($fonte->intervaloVerificacaoMinutos(8))->toBe(60);
});

it('não deixa o prazo de um pedido vazar para o seguinte', function () {
    // 🔴 A fonte é UMA instância no FonteRegistry, compartilhada pelo processo do worker. Sem
    // gravar antes de ler, o pedido de 5 dias ditaria a previsão do pedido de 4 h do cliente
    // seguinte — e a data errada é sobre dinheiro que já saiu.
    $fonte = app(\App\Services\Consultas\FonteRegistry::class)->get('registradores_certidao');

    $fonte->usarPrazoEntregaMinutos(2100);
    expect($fonte->prazoEntregaMinutos())->toBe(2100);

    $fonte->usarPrazoEntregaMinutos(null);
    expect($fonte->prazoEntregaMinutos())->toBe(240);
});
