<?php

use App\Models\Certidao;
use Illuminate\Support\Facades\Cache;

/**
 * A certidão de inteiro teor passa a existir no registro canônico e a avisar antes de vencer.
 *
 * Era a maior lacuna funcional do produto: o cliente pagava R$ 98,00 por um documento de fé pública,
 * recebia, e **nunca era avisado do vencimento** — o dossiê envelhecia calado. O bloqueio era não
 * saber até quando o documento vale; a conferência pública do ONR resolveu isso
 * ({@see \App\Services\Consultas\Cartorio\ConferenciaOnr}).
 *
 * 🔴 O `status` que faz a certidão entrar no registro é `Emitida`, e não um veredito: inteiro teor é
 * CONTEÚDO, não julga regularidade. Qualquer coisa diferente de `Positiva` entra no alerta de prazo.
 */
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    // A conferência de cartório só roda no expediente da origem (`ExpedienteCartorio`): fora dele
    // o pedido é reagendado sem chamada. O CI roda de madrugada; o relógio fica num dia útil às 14h.
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-03 14:00', 'America/Sao_Paulo'));
    Cache::flush();
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.base_url', 'https://api.infosimples.com/api/v2/consultas');
    config()->set('consultas.providers.infosimples.token', 'tok');
    config()->set('consultas.registradores.login', 'conta@exemplo.com');
    config()->set('consultas.registradores.senha', 'segredo');
});

it('registra a certidão entregue com a validade publicada pelo ONR', function () {
    $pedido = pedidoConferivel();

    entregarComOnr($pedido, respostaOnr());

    $certidao = Certidao::where('tipo', 'registradores_certidao')->first();

    expect($certidao)->not->toBeNull()
        ->and($certidao->emitida_em->format('d/m/Y'))->toBe('13/08/2026')
        // 🔴 Validade da ORIGEM, não de regra nossa: é o que separa avisar na data certa de avisar
        // por chute num documento de fé pública.
        ->and($certidao->valida_ate->format('d/m/Y'))->toBe('12/09/2026')
        ->and($certidao->validade_origem)->toBe('resposta')
        ->and($certidao->certidao_codigo)->toBe('GP4MD-3MDPV-HEDY6-L6XHN')
        ->and($certidao->orgao)->toContain('Registro de Imóveis')
        // Não é veredito de regularidade — e por isso não pode ser 'Positiva', que o alerta lê
        // como irregular e exclui da janela de prazo.
        ->and($certidao->status)->toBe('Emitida')
        ->and($certidao->arquivo_path)->not->toBeNull();
});

it('cai para a regra de 30 dias quando a conferência não respondeu', function () {
    $pedido = pedidoConferivel();

    entregarComOnr($pedido, null, 503);

    $certidao = Certidao::where('tipo', 'registradores_certidao')->first();

    // Sem resposta da origem não há validade publicada; o documento ainda entra no registro (senão
    // o vencimento não seria acompanhado), mas a data vem da regra e fica marcada como tal.
    expect($certidao)->not->toBeNull()
        ->and($certidao->validade_origem)->toBe('regra_orgao')
        ->and($certidao->valida_ate->format('d/m/Y'))
        ->toBe(now()->startOfDay()->addDays(30)->format('d/m/Y'));
});

it('entra no alerta de vencimento, sem prometer re-emissão em 1 clique', function () {
    $pedido = pedidoConferivel();

    // Certidão emitida há 25 dias: dentro da faixa de aviso de 15 dias antes do vencimento.
    $resposta = respostaOnr();
    $resposta['signers'][0]['signingTime'] = now()->subDays(25)->toIso8601String();
    $resposta['document']['metadata']['validade'] = [now()->addDays(5)->format('Y-m-d')];

    entregarComOnr($pedido, $resposta);

    app(\App\Services\AlertaCentralService::class)->recalcular($pedido->user_id);

    $alerta = \App\Models\Alerta::where('tipo', 'certidao_vencendo')
        ->where('participante_id', $pedido->participante_id)
        ->first();

    expect($alerta)->not->toBeNull()
        ->and($alerta->titulo)->toContain('de inteiro teor do imóvel')
        ->and($alerta->titulo)->toContain('vence em 5 dias')
        // 🔴 A frase de "1 clique" mente nesta fonte: ela é pedida por matrícula + cartório, que não
        // estão no registro canônico. O clique levaria a um formulário vazio — e cada tentativa
        // custa emolumento de cartório, que não é estornável.
        ->and($alerta->descricao)->not->toContain('1 clique')
        ->and($alerta->descricao)->toContain('matrícula');
});
