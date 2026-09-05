<?php

use App\Services\Consultas\Dto\ResultadoFonte;

/**
 * 🔴 AUTORIZAÇÃO PENDENTE é falha NOSSA — logo, estorna.
 *
 * Medido no lote 433 (2026-08-28, `sefaz/mg/certidao-debitos`): o cliente pagou **R$ 0,40** e
 * recebeu *"Autorize uma vez o acesso"* — nenhum estorno. O `620` chega como `erro_participante`,
 * e a regra geral (certa) é que `erro_participante` NÃO estorna: significa que alguém respondeu
 * recusando os DADOS DO ALVO, e aí cobrar é justo.
 *
 * Só que este caso não é isso. O alvo não tem defeito nenhum — quem não foi autorizada no portal do
 * órgão é a NOSSA credencial. Mesmo princípio do captcha não resolvido no `RpaTjmgProvider`: falha
 * nossa devolve o dinheiro e nunca vira veredito sobre o alvo. Vale igual para o SIGEF, que tem o
 * mesmo `620`.
 */
// Nome específico da fonte: `resultado()` já é declarado por
// `tests/Feature/Consultas/PendenciaRetencaoTest.php`, e duas funções globais homônimas fazem a
// suíte INTEIRA morrer em "Cannot redeclare resultado()" antes do primeiro teste.
function resultadoCndEstadual(string $status, array $bloco, ?int $codigo = null, ?bool $billable = null): ResultadoFonte
{
    return new ResultadoFonte(
        chave: 'cnd_estadual',
        dados: ['cnd_estadual' => $bloco],
        status: $status,
        custoCreditos: 0.40,
        codigo: $codigo,
        billable: $billable,
    );
}

it('620 de autorizacao pendente estorna, apesar de erro_participante', function () {
    $r = resultadoCndEstadual('erro_participante', [
        'status' => 'AUTORIZACAO_PENDENTE',
        'url_autorizacao' => 'https://cdt.fazenda.mg.gov.br',
    ], codigo: 620, billable: true);

    expect($r->ehFalhaEstornavel())->toBeTrue()
        ->and($r->autorizacaoPendente())->toBeTrue();
});

it('erro_participante comum segue SEM estorno — a regra geral nao muda', function () {
    // O alvo é que tem problema: recusa legítima da origem sobre os dados dele.
    $r = resultadoCndEstadual('erro_participante', [
        'status' => 'Indeterminada',
        'mensagem' => 'Contribuinte não encontrado na base da SEFAZ.',
    ], codigo: 620, billable: true);

    expect($r->ehFalhaEstornavel())->toBeFalse();
});

it('autorizacao pendente NAO fica pendurada — sonda nao cura', function () {
    // Só o titular do login resolve, no portal do órgão. Pendurar queimaria R$ 0,28 por rodada
    // para sempre sem nunca mudar de resposta.
    $r = resultadoCndEstadual('erro_participante', ['status' => 'AUTORIZACAO_PENDENTE'], codigo: 620, billable: false);

    expect($r->ehPenduravel())->toBeFalse()
        ->and($r->ehFalhaEstornavel())->toBeTrue();
});

it('fatal e retry seguem estornaveis como sempre', function () {
    expect(resultadoCndEstadual('fatal', ['status' => 'Indeterminada'], codigo: 606)->ehFalhaEstornavel())->toBeTrue()
        ->and(resultadoCndEstadual('retry', ['status' => 'Indeterminada'], codigo: 600)->ehFalhaEstornavel())->toBeTrue();
});

it('sucesso nunca estorna', function () {
    expect(resultadoCndEstadual('sucesso', ['status' => 'Negativa'])->ehFalhaEstornavel())->toBeFalse();
});
