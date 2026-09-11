<?php

use App\Models\ConsultaResultado;
use App\Models\ProvedorPedidoRepresado;
use App\Models\User;
use App\Notifications\EmissaoRepresadaNotification;
use App\Services\Consultas\Credito\FilaCreditoService;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte;
use Illuminate\Support\Facades\Notification;

/**
 * A espera precisa DIZER o motivo e oferecer saída — senão o cliente refaz o pedido.
 *
 * O card do lote 305 (teste manual de 2026-08-13) mostrou o problema no pior formato: "aguardando
 * resultado", sem motivo, sem prazo e sem ninguém para perguntar. Quem acabou de pagar R$ 98,00 e
 * lê isso conclui que deu errado e pede de novo — e um segundo pedido da mesma matrícula é recusado
 * pelo cartório, com a recusa FATURADA.
 *
 * O motivo real é nosso e só nós resolvemos: o crédito da conta no portal do registro de imóveis
 * acabou. Esconder isso não protege ninguém.
 *
 * O atalho de contato é um GUARDRAIL deliberado (decisão do sócio, 2026-08-13): a mensagem do
 * cliente é o segundo aviso de que o caixa acabou. O primeiro é o e-mail automático ao admin, que
 * pode passar batido numa caixa cheia.
 */
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    // Pedido parado é ATENDIMENTO, não defeito: o atalho fala com o canal comercial.
    config()->set('support.comercial_whatsapp_url', 'https://wa.me/551151042175');
});

it('o card diz por que parou, que ninguém foi cobrado e que não se deve refazer', function () {
    $bloco = (new RegistradoresCertidaoFonte)->blocoRepresado();

    expect($bloco['mensagem'])
        // O motivo, em vez de "aguardando".
        ->toContain('conta')
        ->and($bloco['mensagem'])->toContain('recarregada')
        // Não refazer: é a ação errada que a espera silenciosa provoca, e custa emolumento.
        ->and($bloco['mensagem'])->toContain('Não refaça')
        // E o dinheiro, que é a pergunta que ninguém faz em voz alta.
        ->and($bloco['mensagem'])->toContain('volta integralmente');
});

it('o e-mail do cliente carrega o canal direto', function () {
    Notification::fake();

    $user = User::factory()->create();
    $pedido = ProvedorPedidoRepresado::create([
        'provedor' => ProvedorPedidoRepresado::PROVEDOR_RI_DIGITAL,
        'operacao' => 'registradores/certid/pedido',
        'user_id' => $user->id,
        'payload' => [],
        'descricao' => 'Certidão de inteiro teor — matrícula 21916',
        'custo_estimado' => 98.0,
        'status' => ProvedorPedidoRepresado::STATUS_AGUARDANDO,
    ]);

    $mail = (new EmissaoRepresadaNotification($pedido->descricao))->toMail($user);
    $texto = implode(' ', array_map(fn ($l) => is_string($l) ? $l : '', $mail->introLines + $mail->outroLines));

    expect($texto)->toContain('wa.me/551151042175');
});

it('sem WhatsApp configurado, o e-mail não inventa um link quebrado', function () {
    config()->set('support.comercial_whatsapp_url', '');

    $user = User::factory()->create();
    $mail = (new EmissaoRepresadaNotification('Certidão'))->toMail($user);
    $texto = implode(' ', array_map(fn ($l) => is_string($l) ? $l : '', $mail->introLines + $mail->outroLines));

    expect($texto)->not->toContain('Se for urgente');
});

it('a tela do lote mostra o atalho de contato durante a espera', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    ConsultaResultado::create([
        'consulta_lote_id' => $loteId,
        'participante_id' => $participanteId,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'consultas_realizadas' => ['registradores_certidao'],
            'registradores_certidao' => (new RegistradoresCertidaoFonte)->blocoRepresado(),
        ],
    ]);

    $lote = \App\Models\ConsultaLote::find($loteId);
    $lote->participantes()->attach([$participanteId]);
    // 🔴 `fontes_selecionadas` é o que marca o lote como AVULSO POR FONTES. Sem isso, `plano_id`
    // null faz o controller tratá-lo como clearance e redirecionar para outra tela — o card nem
    // chega a ser renderizado.
    $lote->update(['status' => 'concluido', 'fontes_selecionadas' => ['registradores_certidao']]);

    $this->actingAs(User::find($userId))
        ->get('/app/consulta/lote/'.$loteId)
        ->assertOk()
        ->assertSee('wa.me/551151042175', escape: false)
        ->assertSee('Falar com a gente')
        // 🔴 Quem emite certidão de imóvel é o CARTÓRIO. A garantia de estorno nesta caixa dizia
        // "se o tribunal não emitir" — herança das certidões judiciais, que ela também serve. Falar
        // em tribunal logo abaixo do valor pago, num documento de registro de imóveis, é o mesmo
        // erro que o e-mail já teve (2cd446fc).
        ->assertDontSee('se o tribunal não emitir')
        ->assertSee('se o documento não for emitido');
});

it('o admin continua sendo avisado — o cliente é o segundo aviso, não o único', function () {
    Notification::fake();

    $admin = User::factory()->create(['is_admin' => true]);
    $cliente = User::factory()->create();

    app(FilaCreditoService::class)->represar(
        ProvedorPedidoRepresado::PROVEDOR_RI_DIGITAL,
        'registradores/certid/pedido',
        $cliente,
        [],
        'Certidão de inteiro teor — matrícula 21916',
        98.0,
    );

    Notification::assertSentTo($admin, \App\Notifications\SaldoProvedorEsgotadoAdmin::class);
    Notification::assertSentTo($cliente, EmissaoRepresadaNotification::class);
});
