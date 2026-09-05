<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\ResultadoDetalhePresenter;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Texto que o usuário LEIGO lê quando a certidão de 2 etapas não é emitida (render conferido em
 * chromium em 2026-07-31).
 *
 * A certidão de 2 etapas quebra a expectativa do produto: é a única que não responde na hora. O
 * usuário paga, espera dias e — se o tribunal não emitir — recebe o valor de volta. Com o estorno
 * implementado no mesmo dia, o silêncio virou risco NOVO: crédito aparecendo no extrato sem
 * explicação confunde mais do que não receber nada.
 */
function blocoCertidaoDeChave(string $chave, array $bloco): array
{
    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null, 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 2.0,
        'fontes_selecionadas' => [$chave],
    ]);

    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => null, 'cliente_id' => null, 'status' => 'sucesso',
        'resultado_dados' => [$chave => $bloco],
    ]);

    $blocos = app(ResultadoDetalhePresenter::class)->blocos($resultado, [$chave]);

    return collect($blocos)->firstWhere('chave', $chave) ?? [];
}

test('certidão judicial não emitida fala de tribunal e do estorno, não de imposto', function () {
    $bloco = blocoCertidaoDeChave('certidao_tjsc', [
        'status' => 'INDETERMINADO',
        'mensagem' => 'O TJSC não conseguiu emitir a certidão para este pedido.',
    ]);

    $nota = (string) ($bloco['nota'] ?? '');

    expect($nota)->toContain('devolvido ao seu saldo')
        ->and($nota)->toContain('não afirma nem nega')
        // O texto genérico é de certidão FISCAL: falava em irregularidade fiscal e mandava o
        // usuário ao atendimento presencial, por um problema que não é dele.
        ->and($nota)->not->toContain('irregularidade fiscal')
        ->and($nota)->not->toContain('presencial');
});

test('a primeira linha do card não usa vocabulário fiscal na certidão judicial', function () {
    $bloco = blocoCertidaoDeChave('certidao_tjsc', [
        'status' => 'INDETERMINADO',
        'mensagem' => 'O TJSC não conseguiu emitir a certidão.',
    ]);

    $itens = collect($bloco['itens'] ?? [])->pluck('valor', 'label')->all();

    expect($itens['Situação informada'])->toBe('Não emitida pelo tribunal');
});

test('certidão FISCAL indeterminada mantém o texto e o rótulo próprios', function () {
    // Guarda o outro lado: a mudança não pode vazar para as certidões fiscais, onde "sem emissão
    // online" é o fato correto e existe algo que o contribuinte resolve.
    $bloco = blocoCertidaoDeChave('cnd_federal', [
        'status' => 'INDETERMINADO',
        'mensagem' => 'Não foi possível emitir a certidão.',
    ]);

    $itens = collect($bloco['itens'] ?? [])->pluck('valor', 'label')->all();

    expect($itens['Situação informada'])->toBe('Sem emissão online')
        ->and((string) ($bloco['nota'] ?? ''))->toContain('e-CAC')
        ->and((string) ($bloco['nota'] ?? ''))->not->toContain('devolvido ao seu saldo');
});
