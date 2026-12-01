<?php

use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Notifications\CertidaoProntaNotification;
use App\Notifications\DocumentoProvisorioRetidoAdmin;
use App\Services\Consultas\CertidaoPedidoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Documento PROVISÓRIO devolvido pela etapa 2 nunca é entregue como a certidão.
 *
 * 🔴 Pedido #85 (2026-10-08, lote 888, 1º RI de Dourados/MS): 31 min depois do protocolo o cartório
 * anexou ao pedido no ONR o próprio recibo ("Pedido de Certidão", 1 página). O `certid/download`
 * deixou de responder `612 Em Aberto` e passou a responder `200` com esse recibo no `site_receipt`
 * — e o motor, que tomava qualquer `site_receipt` por certidão, marcou BAIXADA, parou de conferir
 * e mandou o recibo por e-mail e WhatsApp como "sua certidão ficou pronta".
 *
 * A prova de que o PDF é a certidão é o link do validador de assinatura do ONR, que a certidão
 * verdadeira traz em toda página e o recibo não traz. Sem ele, o pedido segue em emissão.
 */
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    // A conferência de cartório só roda no expediente da origem (`ExpedienteCartorio`): fora dele
    // o pedido é reagendado sem chamada. O CI roda de madrugada; o relógio fica num dia útil às 14h.
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-03 14:00', 'America/Sao_Paulo'));
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.base_url', 'https://api.infosimples.com/api/v2/consultas');
    config()->set('consultas.providers.infosimples.token', 'tok');
    config()->set('consultas.registradores.login', 'conta@exemplo.com');
    config()->set('consultas.registradores.senha', 'segredo');
    Storage::fake('local');
});

afterEach(function () {
    // O teste do prazo congela o relógio; uma asserção que falhe no meio não pode deixá-lo parado.
    \Illuminate\Support\Carbon::setTestNow();
    \Carbon\CarbonImmutable::setTestNow();
});

/** O recibo de Dourados: texto do cartório, nenhum link do validador. */
function pdfReciboDoCartorio(): string
{
    $conteudo = gzcompress('BT (1 Registro de Imoveis de Dourados) Tj (Pedido de Certidao) Tj '
        .'(Verifique a situacao do seu pedido) Tj (Codigo: 97.246 | Senha: 95232758) Tj ET');

    return "%PDF-1.4\n1 0 obj\n<< /Length ".strlen($conteudo)." /Filter /FlateDecode >>\nstream\n"
        .$conteudo."\nendstream\nendobj\n%%EOF";
}

/** @return array{0: CertidaoPedido, 1: int, 2: int} pedido, lote, user */
function pedidoDeInteiroTeor(): array
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    ConsultaResultado::create([
        'consulta_lote_id' => $loteId,
        'participante_id' => $participanteId,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['registradores_certidao' => [
            'status_consulta' => 'EM_EMISSAO',
            'identificadores' => ['numero_pedido' => 'P26100250427D'],
            'previsao_entrega_em' => now()->addHours(4)->toIso8601String(),
        ]],
    ]);

    $pedido = CertidaoPedido::create([
        'user_id' => $userId,
        'participante_id' => $participanteId,
        'alvo_tipo' => 'participante',
        'alvo_documento' => '19131243000197',
        'tipo' => 'registradores_certidao',
        'slug_obter' => 'registradores/certid/download',
        'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => ['numero_pedido' => 'P26100250427D'],
        'alvo_contexto' => ['matricula' => '19097', 'cartorio' => '1', 'municipio' => 'DOURADOS', 'uf' => 'MS'],
        'tentativas' => 0,
        'consulta_lote_id' => $loteId,
        'solicitado_em' => now()->subMinutes(31),
        'proxima_verificacao_em' => now()->subMinute(),
    ]);

    return [$pedido, $loteId, $userId];
}

/** A origem responde `200` com o PDF dado no `site_receipt` — como respondeu no pedido #85. */
function origemDevolvePdf(string ...$pdfs): void
{
    $sequencia = Http::sequence();
    foreach ($pdfs as $pdf) {
        $sequencia->push($pdf, 200, ['Content-Type' => 'application/pdf']);
    }

    Http::fake([
        'api.infosimples.com/*' => Http::response([
            'code' => 200,
            'code_message' => 'A requisição foi processada com sucesso.',
            'header' => ['billable' => true, 'price' => '0.2', 'requested_at' => now()->toIso8601String()],
            'errors' => null,
            'data' => [['site_receipt' => 'https://exemplo.test/certid.pdf']],
        ], 200),
        'exemplo.test/*' => $sequencia,
        // A conferência do código no ONR: fora do ar aqui, o que a deixa "não conferida" sem
        // segurar a entrega — e sem chamada real saindo do teste.
        'assinador-web.onr.org.br/*' => Http::response('', 503),
    ]);
}

function conferirDeNovo(CertidaoPedido $pedido): void
{
    $pedido->refresh()->update(['proxima_verificacao_em' => now()->subMinute()]);
    app(CertidaoPedidoService::class)->verificar($pedido->refresh());
}

it('o recibo do pedido não é entregue como certidão — o pedido segue em emissão', function () {
    Notification::fake();
    [$pedido, $loteId, $userId] = pedidoDeInteiroTeor();
    origemDevolvePdf(pdfReciboDoCartorio());

    app(CertidaoPedidoService::class)->verificar($pedido);

    $pedido->refresh();
    expect($pedido->estado)->toBe(CertidaoPedido::PROCESSANDO)
        ->and($pedido->arquivo_path)->toBeNull()
        ->and($pedido->status_certidao)->toBeNull()
        ->and($pedido->concluido_em)->toBeNull()
        ->and($pedido->proxima_verificacao_em->isFuture())->toBeTrue();

    // O card, a API e o webhook leem daqui: ele continua dizendo "em emissão", sem arquivo.
    $bloco = ConsultaResultado::where('consulta_lote_id', $loteId)->first()->resultado_dados['registradores_certidao'];
    expect($bloco['status_consulta'])->toBe('EM_EMISSAO')
        ->and($bloco)->not->toHaveKey('comprovante_arquivo')
        ->and($bloco)->not->toHaveKey('comprovante');

    // Nem aviso de "pronta", nem registro canônico com vencimento de um documento que não existe.
    Notification::assertNotSentTo(User::find($userId), CertidaoProntaNotification::class);
    expect(DB::table('certidoes')->count())->toBe(0);
});

it('o recibo retido sai da pasta do cliente e fica guardado para auditoria', function () {
    Notification::fake();
    [$pedido, , $userId] = pedidoDeInteiroTeor();
    origemDevolvePdf(pdfReciboDoCartorio());

    app(CertidaoPedidoService::class)->verificar($pedido);

    // Meus Arquivos lista `comprovantes/{user}`: o recibo ali seria lido como a certidão paga.
    expect(Storage::disk('local')->allFiles("comprovantes/{$userId}"))->toBe([])
        ->and(Storage::disk('local')->allFiles("retidos/{$pedido->id}"))->toHaveCount(1);
});

it('quando a certidão verdadeira chega, entrega normalmente e avisa uma vez', function () {
    Notification::fake();
    [$pedido, $loteId, $userId] = pedidoDeInteiroTeor();
    origemDevolvePdf(pdfReciboDoCartorio(), pdfComValidador('GP4MD-3MDPV-HEDY6-L6XHN'));

    app(CertidaoPedidoService::class)->verificar($pedido);
    conferirDeNovo($pedido);

    $pedido->refresh();
    expect($pedido->estado)->toBe(CertidaoPedido::BAIXADA)
        ->and($pedido->certidao_codigo)->toBe('GP4MD-3MDPV-HEDY6-L6XHN')
        ->and($pedido->arquivo_path)->toStartWith("comprovantes/{$userId}/")
        ->and($pedido->erro)->toBeNull();

    $bloco = ConsultaResultado::where('consulta_lote_id', $loteId)->first()->resultado_dados['registradores_certidao'];
    expect($bloco['status_consulta'])->toBe('SUCESSO');

    Notification::assertSentToTimes(User::find($userId), CertidaoProntaNotification::class, 1);
});

it('avisa a equipe uma vez por pedido, mesmo com várias conferências retidas', function () {
    Notification::fake();
    $admin = User::factory()->create(['is_admin' => true]);
    [$pedido] = pedidoDeInteiroTeor();
    origemDevolvePdf(pdfReciboDoCartorio(), pdfReciboDoCartorio());

    app(CertidaoPedidoService::class)->verificar($pedido);
    conferirDeNovo($pedido);

    expect($pedido->refresh()->estado)->toBe(CertidaoPedido::PROCESSANDO);
    Notification::assertSentToTimes($admin, DocumentoProvisorioRetidoAdmin::class, 1);
});

it('pedido da API: o recibo não dispara o webhook de conclusão; a certidão verdadeira dispara', function () {
    Notification::fake();
    // O envio do webhook é desligado na suíte (`WebhookApiService::ativo()`, ver WebhookApiTest):
    // o que este teste prova é QUANDO a conclusão é avisada, então ele observa o serviço.
    $webhook = Mockery::spy(\App\Services\Api\WebhookApiService::class);
    app()->instance(\App\Services\Api\WebhookApiService::class, $webhook);
    [$pedido, $loteId, $userId] = pedidoDeInteiroTeor();
    ConsultaLote::whereKey($loteId)->update(['origem' => ConsultaLote::ORIGEM_API]);
    origemDevolvePdf(pdfReciboDoCartorio(), pdfComValidador('GP4MD-3MDPV-HEDY6-L6XHN'));

    app(CertidaoPedidoService::class)->verificar($pedido);
    $webhook->shouldNotHaveReceived('notificarConclusao');

    conferirDeNovo($pedido);
    $webhook->shouldHaveReceived('notificarConclusao')->once();
});

// ---------------------------------------------------------------------------------------------
// Entrega manual — a saída quando a origem não alcança o documento (pedido #85: o cartório emitiu
// e a InfoSimples seguiu devolvendo o recibo). O operador baixa no portal e entrega por aqui, pelo
// MESMO caminho da entrega automática — e com a MESMA prova.

function pedidoRetido(): array
{
    [$pedido, $loteId, $userId] = pedidoDeInteiroTeor();
    $pedido->update([
        'estado' => CertidaoPedido::PROCESSANDO,
        'tentativas' => 7,
        'erro' => CertidaoPedidoService::ERRO_DOCUMENTO_PROVISORIO,
    ]);
    Http::fake(['assinador-web.onr.org.br/*' => Http::response('', 503)]);

    return [$pedido->refresh(), $loteId, $userId];
}

it('entrega manual com a certidão verdadeira conclui pelo caminho de sempre', function () {
    Notification::fake();
    [$pedido, $loteId, $userId] = pedidoRetido();

    app(CertidaoPedidoService::class)->entregarManualmente($pedido, pdfComValidador('GP4MD-3MDPV-HEDY6-L6XHN'));

    $pedido->refresh();
    expect($pedido->estado)->toBe(CertidaoPedido::BAIXADA)
        ->and($pedido->certidao_codigo)->toBe('GP4MD-3MDPV-HEDY6-L6XHN')
        ->and($pedido->arquivo_path)->toStartWith("comprovantes/{$userId}/")
        ->and($pedido->erro)->toBeNull();

    $bloco = ConsultaResultado::where('consulta_lote_id', $loteId)->first()->resultado_dados['registradores_certidao'];
    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['identificadores']['codigo_validador'])->toBe('GP4MD-3MDPV-HEDY6-L6XHN')
        ->and($bloco['identificadores']['numero_pedido'])->toBe('P26100250427D');

    expect(DB::table('certidoes')->count())->toBe(1);
    Notification::assertSentToTimes(User::find($userId), CertidaoProntaNotification::class, 1);
});

it('entrega manual recusa o recibo — a mesma prova da entrega automática', function () {
    Notification::fake();
    [$pedido, , $userId] = pedidoRetido();

    expect(fn () => app(CertidaoPedidoService::class)->entregarManualmente($pedido, pdfReciboDoCartorio()))
        ->toThrow(RuntimeException::class, 'código do validador');

    expect($pedido->refresh()->estado)->toBe(CertidaoPedido::PROCESSANDO)
        ->and(Storage::disk('local')->allFiles("comprovantes/{$userId}"))->toBe([]);
    Notification::assertNothingSent();
});

it('sem exigir o código, o operador assume: entrega o PDF que conferiu', function () {
    // A saída para o trade-off de `FonteExigeCodigoNoPdf`: certidão verdadeira cujo link o
    // extrator não acha. Só um humano que abriu o PDF decide isto.
    Notification::fake();
    [$pedido] = pedidoRetido();

    app(CertidaoPedidoService::class)->entregarManualmente($pedido, "%PDF-1.4\nescaneada sem camada de texto\n%%EOF", exigirCodigo: false);

    expect($pedido->refresh()->estado)->toBe(CertidaoPedido::BAIXADA)
        ->and($pedido->certidao_codigo)->toBeNull();
});

it('entrega manual não reentrega pedido já baixado nem aceita o que não é PDF', function () {
    Notification::fake();
    [$pedido] = pedidoRetido();
    $servico = app(CertidaoPedidoService::class);

    expect(fn () => $servico->entregarManualmente($pedido, 'não é pdf'))
        ->toThrow(RuntimeException::class, 'PDF');

    $pedido->update(['estado' => CertidaoPedido::BAIXADA]);
    expect(fn () => $servico->entregarManualmente($pedido->refresh(), pdfComValidador('GP4MD-3MDPV-HEDY6-L6XHN')))
        ->toThrow(RuntimeException::class, 'baixada');

    Notification::assertNothingSent();
});

it('o comando lê o PDF do disco e entrega; com o recibo, falha sem tocar no pedido', function () {
    Notification::fake();
    [$pedido] = pedidoRetido();
    Storage::disk('local')->put('arquivos/1/recibo.pdf', pdfReciboDoCartorio());
    Storage::disk('local')->put('arquivos/1/certidao.pdf', pdfComValidador('GP4MD-3MDPV-HEDY6-L6XHN'));

    $this->artisan('certidoes:entregar-manual', ['pedido' => $pedido->id, 'arquivo' => 'arquivos/1/recibo.pdf', '--force' => true])
        ->assertFailed();
    expect($pedido->refresh()->estado)->toBe(CertidaoPedido::PROCESSANDO);

    $this->artisan('certidoes:entregar-manual', ['pedido' => $pedido->id, 'arquivo' => 'arquivos/1/certidao.pdf', '--force' => true])
        ->assertSuccessful();
    expect($pedido->refresh()->estado)->toBe(CertidaoPedido::BAIXADA);
});

// ---------------------------------------------------------------------------------------------
// Rede de segurança: prazo do cartório vencido e a origem ainda só com o provisório. Sem este
// segundo aviso, o pedido #85 terminaria sozinho em estorno com a certidão emitida no ONR.

it('vencido o prazo do cartório com só o recibo, avisa de novo pedindo a entrega manual', function () {
    config()->set('consultas.registradores.expediente', [
        'timezone' => 'America/Sao_Paulo', 'inicio' => '09:00', 'fim' => '16:00',
        'dias' => [1, 2, 3, 4, 5], 'feriados' => [],
    ]);
    // Quarta 10h: protocolado 09h29, prazo de 4 h úteis vence 13h29.
    $relogio = fn (string $quando) => tap(\Carbon\CarbonImmutable::parse($quando, 'America/Sao_Paulo'), function ($t) {
        \Illuminate\Support\Carbon::setTestNow($t);
        \Carbon\CarbonImmutable::setTestNow($t);
    });
    $relogio('2026-08-12 10:00');

    Notification::fake();
    $admin = User::factory()->create(['is_admin' => true]);
    [$pedido] = pedidoDeInteiroTeor();
    origemDevolvePdf(pdfReciboDoCartorio(), pdfReciboDoCartorio(), pdfReciboDoCartorio());

    app(CertidaoPedidoService::class)->verificar($pedido);
    Notification::assertSentTo($admin, DocumentoProvisorioRetidoAdmin::class, fn ($n) => $n->prazoVencido === false);

    $relogio('2026-08-12 14:00');
    conferirDeNovo($pedido);
    $relogio('2026-08-12 15:00');
    conferirDeNovo($pedido);

    // Um aviso de retenção + UM de prazo vencido, não um por conferência.
    Notification::assertSentToTimes($admin, DocumentoProvisorioRetidoAdmin::class, 2);
    Notification::assertSentTo($admin, DocumentoProvisorioRetidoAdmin::class, fn ($n) => $n->prazoVencido === true
        && str_contains($n->toMail($admin)->render(), 'certidoes:entregar-manual '.$pedido->id));
});
