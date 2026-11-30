<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\RetryConsultaService;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * A tela do lote não pode virar beco: erro anunciado, motivo escondido, nenhuma ação.
 *
 * 🔴 Era o estado do lote **#354** (2026-08-21). A fonte de cartório é `FonteNaoIdempotente`, então:
 *
 * | Caminho | Por que sumia |
 * |---|---|
 * | ↻ Reconsultar | condicionado a `alvos` (elegíveis) — inelegível não conta |
 * | Comunicar com o suporte | exigia `tentativas >= 1`, e essa fonte NUNCA acumula tentativa |
 * | Consultar novamente | a matriz recusa por `falta_dado` (lote sem `imovel_*` no contexto) |
 *
 * Os três desligados ao mesmo tempo. O modal com a explicação estava montado no HTML e nenhum
 * clique chegava nele. E "não repetimos SOZINHO" — regra que existe para o cliente não pagar dois
 * emolumentos — foi lido pela UI como "você não pode repetir", contra o próprio texto da fonte, que
 * termina em *"pode pedir de novo quando quiser"*.
 */
uses(RefreshDatabase::class);

function loteSoComFalhaDeCartorio(): ConsultaLote
{
    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 43.0, 'fontes_selecionadas' => ['registradores_matricula'],
    ]);
    $cliente = Cliente::create([
        'user_id' => $user->id, 'documento' => '11444777000161', 'razao_social' => 'ALVO LTDA', 'ativo' => true,
    ]);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente->id,
        'status' => 'erro',
        'resultado_dados' => ['_fontes_erro' => ['registradores_matricula' => [
            'origem' => 'integracao', 'status' => 'retry', 'codigo' => 605,
            // 🔴 ZERO, e vai continuar zero para sempre: o sistema não retenta esta fonte.
            'tentativas' => 0,
        ]]],
        'consultado_em' => now(),
    ]);

    return $lote;
}

it('oferece o suporte mesmo sem nenhuma reconsulta anterior', function () {
    $pend = app(RetryConsultaService::class)->pendentesRetry(loteSoComFalhaDeCartorio());

    // Sem isto o cliente fica sem UM caminho sequer: não pode reconsultar (por design) e não vê
    // como falar com alguém.
    expect($pend['suporte'])->not->toBeNull()
        // O nome da fonte na tela passou a ser "Visualização da matrícula".
        ->and($pend['suporte']['contexto'])->toContain('Visualização da matrícula')
        // "após a reconsulta" seria mentira num pedido que nunca foi reconsultado.
        ->and($pend['suporte']['mensagem'])->not->toContain('após a reconsulta')
        ->and($pend['suporte']['mensagem'])->toContain('não podem ser repetidas automaticamente');
});

it('a fonte de cartório segue fora da reconsulta com desconto', function () {
    $pend = app(RetryConsultaService::class)->pendentesRetry(loteSoComFalhaDeCartorio());

    // O suporte passou a aparecer, mas a trava de dinheiro continua: repetir com 50% off
    // protocolaria outro ato pago sem o cliente entender que é uma compra nova.
    expect($pend['elegiveis'])->toBeEmpty()
        ->and($pend['alvos'])->toBeEmpty()
        ->and($pend['inelegiveis'])->toHaveCount(1)
        ->and($pend['inelegiveis'][0]['motivo'])->toBe('nao_idempotente');
});

it('o motivo e a saída ficam NO RESULTADO, sem modal e sem clique extra', function () {
    $lote = loteSoComFalhaDeCartorio();

    $html = $this->actingAs($lote->user)
        ->get(route('app.consulta.lote.show', ['id' => $lote->id]))
        ->assertOk()
        ->getContent();

    $semScripts = preg_replace('#<script.*?</script>#s', '', $html);

    expect($semScripts)
        // 🔴 Motivo de falha não se esconde atrás de um clique. A caixa âmbar do card já traz a
        // explicação e a ação — um botão "ver por que" abriria um modal repetindo o que está na
        // tela, e foi assim que a informação acabou num modal que nenhum botão abria.
        ->not->toContain('Ver por que')
        // Modal de COMPRA não é montado quando não há o que comprar: sem isso sobra markup órfão e,
        // com porta, um "Confirmar reconsulta" que o backend recusa com 422.
        ->not->toContain("modal-retry-{$lote->id}")
        ->not->toContain('Confirmar reconsulta')
        // O que precisa estar à vista: o que houve com o dinheiro, e o caminho para falar com gente.
        ->toContain('devolvido')
        ->toContain('Comunicar com o suporte')
        // 🔴 O card NÃO repete a ação de refazer. "Consultar novamente" já existe no cabeçalho do
        // lote e é o único lugar dela — um segundo controle para a mesma compra, noutro ponto da
        // tela, é como as duas variantes divergem depois.
        ->not->toContain('Pedir de novo');
});

it('o backend continua recusando reconsulta sem elegível — a trava não virou de UI só', function () {
    $lote = loteSoComFalhaDeCartorio();

    // O botão sumiu da tela, mas a rota é pública para quem tem sessão: a garantia de dinheiro
    // não pode depender do markup.
    $this->actingAs($lote->user)
        ->post(route('app.consulta.lote.retry', ['id' => $lote->id]))
        ->assertStatus(422);
});

it('fonte de instabilidade comum mantém o botão de desconto, não o de "ver por quê"', function () {
    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 2.0, 'fontes_selecionadas' => ['cnd_federal'],
    ]);
    $cliente = Cliente::create([
        'user_id' => $user->id, 'documento' => '11444777000161', 'razao_social' => 'X LTDA', 'ativo' => true,
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'cliente_id' => $cliente->id, 'status' => 'erro',
        'resultado_dados' => ['_fontes_erro' => ['cnd_federal' => [
            'origem' => 'integracao', 'status' => 'retry', 'codigo' => 615, 'tentativas' => 0,
        ]]],
        'consultado_em' => now(),
    ]);

    $pend = app(RetryConsultaService::class)->pendentesRetry($lote);

    // Elegível: o caminho normal segue intacto, e o suporte continua guardado para depois da
    // primeira tentativa — não faz sentido acionar gente antes de tentar o que é automático.
    expect($pend['elegiveis'])->toHaveCount(1)
        ->and($pend['suporte'])->toBeNull();

    $html = $this->actingAs($user)
        ->get(route('app.consulta.lote.show', ['id' => $lote->id]))
        ->assertOk()
        ->getContent();

    // O modal de compra segue montado onde há o que comprar.
    expect($html)->toContain('Reconsultar')
        ->toContain("modal-retry-{$lote->id}")
        ->toContain('Confirmar reconsulta');
});
