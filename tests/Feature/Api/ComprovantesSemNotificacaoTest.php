<?php

use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Api\WebhookApiService;
use App\Services\Consultas\CertidaoPedidoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(DatabaseTransactions::class);

it('entrega documentos da API sem notificar por e-mail ou WhatsApp', function (int $quantidade) {
    Http::preventStrayRequests();
    Http::fake();
    Storage::fake('local');
    Notification::fake();

    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    ConsultaLote::whereKey($loteId)->update([
        'origem' => ConsultaLote::ORIGEM_API,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
    ]);
    // Preferências habilitadas não sobrepõem a regra do canal API.
    User::findOrFail($userId)->forceFill([
        'email_consulta_concluida' => true,
        'whatsapp_avisos' => true,
    ])->save();

    $tipos = array_slice(['certidao_trf', 'certidao_tjms_criminal'], 0, $quantidade);
    ConsultaResultado::create([
        'consulta_lote_id' => $loteId,
        'participante_id' => $participanteId,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => array_fill_keys($tipos, ['status' => 'Em andamento']),
    ]);

    $pedidos = collect($tipos)->map(fn (string $tipo) => CertidaoPedido::create([
        'user_id' => $userId,
        'participante_id' => $participanteId,
        'alvo_tipo' => 'participante',
        'alvo_documento' => '19131243000197',
        'tipo' => $tipo,
        'entrega' => CertidaoPedido::ENTREGA_EMAIL,
        'estado' => CertidaoPedido::SOLICITADA,
        'consulta_lote_id' => $loteId,
        'solicitado_em' => now(),
    ]));

    $this->mock(WebhookApiService::class)
        ->shouldReceive('notificarConclusao')
        ->times($quantidade)
        ->withArgs(fn (?ConsultaLote $lote) => $lote?->id === $loteId);

    foreach ($pedidos as $pedido) {
        app(CertidaoPedidoService::class)->finalizarPorEmail(
            $pedido,
            ['status' => 'Negativa', 'certidao_codigo' => 'API-'.$pedido->id],
            '%PDF-1.7 documento da API',
        );

        $pedido->refresh();
        expect($pedido->estado)->toBe(CertidaoPedido::BAIXADA);
        Storage::disk('local')->assertExists($pedido->arquivo_path);

        $bloco = ConsultaResultado::where('consulta_lote_id', $loteId)->firstOrFail()
            ->resultado_dados[$pedido->tipo];
        expect($bloco['status'])->toBe('Negativa')
            ->and($bloco['comprovante_arquivo'])->toBe($pedido->arquivo_path);

        Notification::assertNothingSent();
    }

    Http::assertNothingSent();
})->with(['certidão individual' => 1, 'lote de certidões' => 2]);
