<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\ResultadoDetalhePresenter;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Render do card das fontes de imóvel, conferido em chromium headless em 2026-07-30. O que estes
 * testes travam saiu de OLHAR o PNG, não de ler código:
 *
 * - objeto aninhado da origem saía serializado cru ("situacao: Aprovada; area legal declarada:
 *   467.28") justamente na linha mais cara do card;
 * - `consultado_em` saía em ISO 8601 (`2026-07-30T15:52:00.000-03:00`);
 * - área saía `817.4817`, que um leitor brasileiro lê como "817 mil".
 */
function blocoCarDemonstrativo(array $dados = []): array
{
    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null, 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 1.0,
        'fontes_selecionadas' => ['car_demonstrativo'],
    ]);

    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => null, 'cliente_id' => null, 'status' => 'sucesso',
        'resultado_dados' => ['car_demonstrativo' => array_merge([
            'identificadores' => ['car' => 'PA-1506807-E7F0AE51202E42E4889D8C1F6A3D68F1'],
            'dados' => $dados,
            'status_consulta' => 'SUCESSO',
            'consultado_em' => '2026-07-30T15:52:00.000-03:00',
        ], [])],
    ]);

    $blocos = app(ResultadoDetalhePresenter::class)->blocos($resultado, ['car_demonstrativo']);
    $bloco = collect($blocos)->firstWhere('chave', 'car_demonstrativo');

    return collect($bloco['itens'] ?? [])->pluck('valor', 'label')->all();
}

test('áreas do CAR saem em hectare no formato brasileiro', function () {
    $itens = blocoCarDemonstrativo([
        'area' => 817.4817,
        'modulos_fiscais' => 11.68,
        'area_preservacao_permanente' => 8.6712,
        'reserva_legal_declarada' => 467.28,
    ]);

    expect($itens['Área do imóvel'])->toBe('817,48 ha')
        ->and($itens['APP'])->toBe('8,67 ha')
        ->and($itens['Reserva legal declarada'])->toBe('467,28 ha')
        // Módulo fiscal não é área: número puro, sem unidade inventada.
        ->and($itens['Módulos fiscais'])->toBe('11,68');
});

/**
 * O SICAR manda POSITIVO para excedente e NEGATIVO para passivo — é como o próprio site exibe
 * (`getAreaFormatadaPassivoExcedente`), e o demonstrativo real de Araçuaí/MG (RL mínima 135,91 ha,
 * declarada 0) veio `-135,91`. Até 2026-10-20 este teste trancava a convenção INVERTIDA.
 */
test('passivo de reserva legal é traduzido, com o sinal preservado', function () {
    expect(blocoCarDemonstrativo(['passivo_reserva_legal' => -135.9059])['Passivo de reserva legal'])
        ->toBe('Déficit de 135,91 ha');

    expect(blocoCarDemonstrativo(['passivo_reserva_legal' => 42.5])['Passivo de reserva legal'])
        ->toBe('Excedente de 42,50 ha');

    expect(blocoCarDemonstrativo(['passivo_reserva_legal' => 0])['Passivo de reserva legal'])
        ->toBe('Sem passivo');
});

test('a situação da reserva legal vira linha própria, nunca objeto serializado', function () {
    $itens = blocoCarDemonstrativo([
        'reserva_legal_situacao' => 'Aprovada',
        'reserva_legal_declarada' => 467.28,
    ]);

    expect($itens['Reserva legal'])->toBe('Aprovada')
        // O defeito original: chave da origem vazando no valor.
        ->and(implode(' ', array_values($itens)))->not->toContain('situacao:')
        ->not->toContain('area_legal_declarada');
});

/**
 * As origens divergem: o CAR manda ISO 8601 e o CAFIR manda `d/m/Y H:i:s`. Passar os dois pelo
 * `Carbon::parse` cru leria "30/07" como MÊS 30 — o bug que já produziu "risco crítico" falso.
 */
test('consultado em aceita ISO e formato brasileiro sem trocar dia por mês', function () {
    expect(blocoCarDemonstrativo(['area' => 1])['Consultado em'])->toBe('30/07/2026 15:52');

    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null, 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 1.0,
        'fontes_selecionadas' => ['cafir_imovel'],
    ]);
    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => null, 'cliente_id' => null,
        'status' => 'sucesso',
        'resultado_dados' => ['cafir_imovel' => [
            'identificadores' => ['nirf' => '25163728'],
            'dados' => ['nome_imovel' => 'FAZENDA CAPIM ROXO'],
            'status_consulta' => 'SUCESSO',
            // Formato do CAFIR: dia 30, mês 07. Nunca pode virar 07 de trinta.
            'consultado_em' => '30/07/2026 15:12:35',
        ]],
    ]);

    $bloco = collect(app(ResultadoDetalhePresenter::class)->blocos($resultado, ['cafir_imovel']))
        ->firstWhere('chave', 'cafir_imovel');
    $itens = collect($bloco['itens'] ?? [])->pluck('valor', 'label')->all();

    expect($itens['Consultado em'])->toBe('30/07/2026 15:12');
});

/**
 * Coerência entre o TEXTO do card e o BOTÃO ao lado dele. O override do NIRF afirma que repetir a
 * consulta "devolve a mesma resposta"; sem declarar `reconsulta_util: false` o botão "Reconsultar"
 * continuava sendo oferecido logo abaixo dessa frase — e cada clique custa R$ 0,26 pelo mesmo erro.
 *
 * É a ÚNICA fonte que declara o eixo hoje, porque é a única com evidência paga de que a repetição
 * é inútil. As demais seguem no comportamento global, intocado.
 */
test('o veto de reconsulta do NIRF acompanha o texto do card, e não vaza para outras fontes', function () {
    $retry = app(\App\Services\Consultas\RetryConsultaService::class);
    $resolver = app(\App\Services\Consultas\DiagnosticoFonteResolver::class);

    $override = $resolver->override('nirf_imovel', 620);

    expect($override['reconsulta_util'])->toBeFalse()
        // O texto e o veto têm de contar a mesma história.
        ->and($override['texto'])->toContain('devolve a mesma resposta')
        ->and($retry->reconsultaUtil(620, 'nirf_imovel'))->toBeFalse()
        // Fonte que NÃO declara o eixo não é afetada por esta mudança.
        ->and($resolver->override('cnd_federal', 620)['reconsulta_util'] ?? null)->toBeNull()
        // E em código que a fonte não reinterpreta, o override nem existe.
        ->and($resolver->override('nirf_imovel', 615))->toBeNull();
});
