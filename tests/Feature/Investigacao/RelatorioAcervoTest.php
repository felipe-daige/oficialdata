<?php

use App\Models\BemEncontrado;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Investigacao\RelatorioAcervo;
use App\Support\Bem;
use Symfony\Component\Process\Process;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O relatório do acervo — a prestação de contas que antes só existia como print de tela.
 *
 * O que estes testes protegem:
 * 1. **a janela é janela** — o que está fora do período não entra, nem no gasto;
 * 2. **o custo é rateio** — lote que cobriu dois alvos entra pela metade, e a linha diz isso;
 * 3. **o acervo é da conta** — o de outro usuário nunca aparece.
 */
function contaComAcervo(): User
{
    return User::factory()->create(['is_admin' => true]);
}

function clienteComBem(User $user, string $documento, string $nome, string $quando): Cliente
{
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'nome' => $nome,
        'documento' => $documento,
        'tipo_pessoa' => strlen($documento) === 11 ? 'PF' : 'PJ',
    ]);

    BemEncontrado::create([
        'user_id' => $user->id,
        'cliente_id' => $cliente->id,
        'alvo_tipo' => BemEncontrado::ALVO_CLIENTE,
        'alvo_documento' => $documento,
        'tipo' => Bem::TIPO_IMOVEL_URBANO,
        'identificador' => 'Matrícula 74922',
        'confianca' => 'INDICIO',
        'fonte' => 'pesquisa_previa_bens',
        'consultado_em' => $quando,
    ]);

    return $cliente;
}

function execucaoDe(User $user, Cliente $cliente, string $quando, float $creditos, int $participantes = 1): ConsultaResultado
{
    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'status' => 'concluido',
        'total_participantes' => $participantes,
        'creditos_cobrados' => $creditos,
        'fontes_selecionadas' => ['pesquisa_previa_bens'],
    ]);

    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente->id,
        'status' => 'sucesso',
        'consultado_em' => $quando,
        'resultado_dados' => [],
    ]);
}

/** O texto do PDF, com espaços e quebras reduzidos a um espaço. */
function textoAcervo(string $pdf): string
{
    return (string) preg_replace('/\s+/u', ' ', (new Process(['pdftotext', '-raw', '-', '-']))->setInput($pdf)->mustRun()->getOutput());
}

it('conta só o que está dentro da janela', function () {
    $user = contaComAcervo();
    $cliente = clienteComBem($user, '01073199185', 'FULANO', '2026-08-10 10:00:00');
    clienteComBem($user, '26407350000160', 'ACME LTDA', '2026-01-05 10:00:00');

    execucaoDe($user, $cliente, '2026-08-10 10:00:00', 3.60);
    execucaoDe($user, $cliente, '2026-01-05 10:00:00', 99.00);

    $texto = textoAcervo(app(RelatorioAcervo::class)->pdf($user, '2026-08-01', '2026-08-31'));

    // 🔴 O gasto do topo tem de sair da MESMA folha que a página lista. Somar fora da janela
    // faria o resumo afirmar um número que a folha não sustenta.
    expect($texto)->toContain('2 Registros', 'R$ 3,60 gastos em 1 consulta', 'Titular 010.731.991-85')
        ->and($texto)->not->toContain('26.407.350/0001-60', '99,00');
});

// ⚠️ O custo mora em `consulta_lotes.creditos_cobrados` e o lote pode cobrir vários alvos. Atribuir
// o valor inteiro a um deles super-contaria o gasto do período.
it('rateia o custo do lote que cobriu mais de um alvo, e declara o rateio', function () {
    $user = contaComAcervo();
    $cliente = clienteComBem($user, '01073199185', 'FULANO', '2026-08-10 10:00:00');

    execucaoDe($user, $cliente, '2026-08-11 10:00:00', 10.00, participantes: 4);

    $texto = textoAcervo(app(RelatorioAcervo::class)->pdf($user, '2026-08-01', '2026-08-31'));

    expect($texto)->toContain('R$ 2,50 gastos em 1 consulta', '2,50*', 'Valor com * é o rateio');
});

it('nunca mistura o acervo de outra conta', function () {
    $user = contaComAcervo();
    $outro = contaComAcervo();

    $cliente = clienteComBem($user, '01073199185', 'FULANO', '2026-08-10 10:00:00');
    $doOutro = clienteComBem($outro, '78738733153', 'SICRANO', '2026-08-10 10:00:00');

    execucaoDe($user, $cliente, '2026-08-10 10:00:00', 3.60);
    execucaoDe($outro, $doOutro, '2026-08-10 10:00:00', 50.00);

    $texto = textoAcervo(app(RelatorioAcervo::class)->pdf($user, '2026-08-01', '2026-08-31'));

    expect($texto)->toContain('2 Registros', 'R$ 3,60 gastos em 1 consulta')
        ->and($texto)->not->toContain('787.387.331-53', '50,00');
});

it('devolve a linha do tempo de um alvo com a proveniência junto', function () {
    $user = contaComAcervo();
    $cliente = clienteComBem($user, '01073199185', 'FULANO', '2026-08-10 10:00:00');
    execucaoDe($user, $cliente, '2026-08-10 10:00:00', 3.60);

    $texto = textoAcervo(app(RelatorioAcervo::class)->pdfDoAlvo($user, '010.731.991-85', 'FULANO'));

    // 🔴 Bem listado sem dizer que consulta o trouxe é o despejo de painel que o produto inteiro
    // existe para não ser: a execução entra na mesma linha do tempo.
    expect($texto)->toContain('Ficha do Alvo', 'FULANO', '010.731.991-85', 'Matrícula 74922', 'Consultou', 'AC-');
});
