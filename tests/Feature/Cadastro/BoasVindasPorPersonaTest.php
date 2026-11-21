<?php

use App\Models\User;
use App\Notifications\BoasVindasNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * O roteiro de primeiros passos é da VERTICAL declarada no cadastro.
 *
 * 🔴 Até 2026-11-09 todo mundo recebia o roteiro do contador ("importe um SPED"), o que errava o
 * caso de 13 advogados e 8 imobiliárias da base e invertia a ordem de comunicação do produto.
 */
function corpoBoasVindas(?string $persona): string
{
    $user = User::factory()->create(['name' => 'joana prado', 'persona' => $persona]);

    return (new BoasVindasNotification)->toMail($user)->render()->toHtml();
}

it('manda o roteiro do advogado para quem declarou advogado, sem SPED', function () {
    $html = corpoBoasVindas('advogado');

    // 🔴 `SPED` sozinho não serve de asserção: o parágrafo aberto do fim CITA SPED de propósito,
    // para todas as personas. Quem não pode trazer SPED é o PASSO e o atalho.
    expect($html)->toContain('pela sua OAB')
        ->toContain('/app/processos')
        ->toContain('/app/prazos')
        ->not->toContain('Importe um SPED')
        ->not->toContain('/app/importacao/efd');
});

it('manda o roteiro da imobiliária com matrícula, sem SPED', function () {
    $html = corpoBoasVindas('imobiliaria');

    expect($html)->toContain('matrícula')
        ->toContain('inteiro teor')
        ->not->toContain('Importe um SPED')
        ->not->toContain('/app/importacao/efd');
});

it('o contador continua recebendo SPED, clearance e BI', function () {
    $html = corpoBoasVindas('contador');

    expect($html)->toContain('Importe um SPED')
        ->toContain('/app/importacao/efd')
        ->toContain('/app/clearance/buscar');
});

it('persona ausente cai no roteiro genérico, que não presume vertical', function () {
    $html = corpoBoasVindas(null);

    expect($html)->toContain('/app/consultas')
        ->toContain('/app/processos')
        ->not->toContain('Importe um SPED')
        ->not->toContain('pela sua OAB')
        ->not->toContain('inteiro teor');
});

it('a pergunta final é aberta e pede a fonte que falta', function () {
    $html = corpoBoasVindas('advogado');

    // A pergunta velha fechava a porta nas consultas; o catálogo é maior que isso.
    expect($html)->not->toContain('Não sabe qual consulta usar')
        ->toContain('Responda este e-mail')
        ->toContain('não achou')
        ->toContain('gente, não robô');
});

it('capitaliza o nome que o cadastro trouxe em caixa baixa', function () {
    expect(corpoBoasVindas('advogado'))->toContain('Bem-vindo, Joana Prado.')
        ->not->toContain('joana prado');
});
