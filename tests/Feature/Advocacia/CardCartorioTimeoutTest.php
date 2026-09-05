<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use App\Services\Consultas\ResultadoDetalhePresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * O que o lote **#354** mostrava na tela em 2026-08-21, e por que cada frase estava errada.
 *
 * O motor tinha feito a coisa certa (cobrou, falhou, estornou) e a tela contava outra história —
 * três textos diferentes sobre o MESMO evento, dois deles falsos e nenhum concordando com o outro:
 *
 * | Onde | Dizia | Verdade |
 * |---|---|---|
 * | Card da fonte | "Órgão fora do ar · já tentamos algumas vezes automaticamente" | portal respondeu; ninguém retentou (é proibido) |
 * | Linha da tabela | "Ocorreu uma instabilidade interna... fale com o suporte" | instabilidade foi do cartório, e o valor voltou |
 * | Tile de resumo | "Custo R$ 43,00 · total cobrado" | custo real R$ 0,00 — estornado no mesmo minuto |
 */
uses(RefreshDatabase::class);

function resultadoTimeoutCartorio(bool $reconciliado): ConsultaResultado
{
    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 43.0, 'fontes_selecionadas' => ['registradores_matricula'],
    ]);
    $cliente = Cliente::create([
        'user_id' => $user->id, 'documento' => '11444777000161', 'razao_social' => 'ALVO LTDA', 'ativo' => true,
    ]);

    $erro = ['origem' => 'integracao', 'status' => 'retry', 'codigo' => 605, 'tentativas' => 0];
    if ($reconciliado) {
        $erro['reconciliado'] = true;
    }

    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente->id,
        'status' => 'erro',
        'resultado_dados' => ['_fontes_erro' => ['registradores_matricula' => $erro]],
        'error_message' => 'O cartório não respondeu a tempo e o valor foi devolvido ao seu saldo.',
        'consultado_em' => now(),
    ]);
}

it('o card do 605 não diz "órgão fora do ar" nem promete reteste que não existe', function () {
    $presenter = app(ResultadoDetalhePresenter::class);
    $bloco = $presenter->blocos(
        resultadoTimeoutCartorio(reconciliado: false),
        $presenter->esperadasDoPlano(['registradores_matricula']),
    )[0];

    expect($bloco['badge']['label'])->toBe('Cartório não respondeu a tempo')
        // As duas afirmações falsas do texto global de `status = retry`.
        ->and($bloco['mensagem'])->not->toContain('fora do ar')
        ->and($bloco['mensagem'])->not->toContain('automaticamente sem retorno')
        // E a explicação sobre o dinheiro, que antes só existia em `error_message`.
        ->and($bloco['mensagem'])->toContain('devolvido');
});

it('depois da reconciliação o card afirma que nada foi cobrado pelo cartório', function () {
    $presenter = app(ResultadoDetalhePresenter::class);
    $bloco = $presenter->blocos(
        resultadoTimeoutCartorio(reconciliado: true),
        $presenter->esperadasDoPlano(['registradores_matricula']),
    )[0];

    expect($bloco['badge']['label'])->toBe('Nada foi protocolado')
        ->and($bloco['mensagem'])->toContain('nenhum emolumento foi cobrado');
});

it('a certidão de inteiro teor NUNCA afirma que nada foi cobrado — não existe certid/lista', function () {
    // A irmã tem `matric/lista` para conferir; esta não tem rota de reconciliação nenhuma. Afirmar
    // "nada foi cobrado" aqui seria inventar sobre R$ 76,98 de emolumento.
    $d = (new RegistradoresCertidaoFonte)->diagnosticoDe(605);

    expect($d['rotulo'])->toBe('Cartório não respondeu a tempo')
        ->and($d['texto'])->not->toContain('Conferimos')
        ->and((new RegistradoresCertidaoFonte)->diagnosticoDe(620))->toBeNull();
});

it('a linha da tabela mostra a mensagem da fonte, não "instabilidade interna"', function () {
    $resultado = resultadoTimeoutCartorio(reconciliado: true);

    // `publicErrorMessage` descartava a mensagem e devolvia o genérico de exceção nossa — o texto
    // mais visível da linha, contradizendo o card ao lado.
    expect($resultado->publicErrorMessage())
        ->toContain('cartório')
        ->not->toContain('instabilidade interna');
});

it('mensagem vazia continua caindo no genérico — card vazio seria pior', function () {
    $resultado = resultadoTimeoutCartorio(reconciliado: false);
    $resultado->error_message = null;
    $resultado->save();

    expect($resultado->publicErrorMessage())->toContain('instabilidade interna');
});

it('o custo do lote desconta o estorno', function () {
    $resultado = resultadoTimeoutCartorio(reconciliado: true);
    $lote = $resultado->lote;

    expect($lote->custoLiquido())->toBe(43.0); // ainda sem estorno lançado

    SaldoTransacao::create([
        'user_id' => $lote->user_id, 'amount' => 43.0, 'balance_after' => 43.0,
        'type' => 'consulta_refund', 'description' => 'Estorno',
        'source_type' => ConsultaLote::class, 'source_id' => $lote->id,
    ]);

    expect($lote->totalEstornado())->toBe(43.0)
        ->and($lote->custoLiquido())->toBe(0.0);
});

it('a análise não promete reconsulta numa fonte que o sistema recusa reconsultar', function () {
    $presenter = app(ResultadoDetalhePresenter::class);
    $resultado = resultadoTimeoutCartorio(reconciliado: true);

    $analise = $presenter->analiseLote([[
        'detalhe_blocos' => $presenter->blocos($resultado, $presenter->esperadasDoPlano(['registradores_matricula'])),
    ]]);

    // O painel de reconsulta da MESMA tela lista esta fonte como inelegível ("Não repetimos
    // sozinho"): prometer o contrário aqui era a tela se contradizendo.
    expect($analise['falhas'])->toBe(1)
        ->and($analise['texto'])->not->toContain('podem ser reconsultadas')
        ->and($analise['texto'])->toContain('devolvido ao saldo');
});

it('fonte comum mantém o texto de sempre — instabilidade É reconsultável', function () {
    expect((new RegistradoresMatriculaFonte)->diagnosticoDe(620))->toBeNull();

    $presenter = app(ResultadoDetalhePresenter::class);
    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 2.0, 'fontes_selecionadas' => ['cnd_federal'],
    ]);
    $cliente = Cliente::create([
        'user_id' => $user->id, 'documento' => '11444777000161', 'razao_social' => 'X LTDA', 'ativo' => true,
    ]);
    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'cliente_id' => $cliente->id, 'status' => 'erro',
        'resultado_dados' => ['_fontes_erro' => ['cnd_federal' => [
            'origem' => 'integracao', 'status' => 'retry', 'codigo' => 615, 'tentativas' => 2,
        ]]],
        'consultado_em' => now(),
    ]);

    $analise = $presenter->analiseLote([[
        'detalhe_blocos' => $presenter->blocos($resultado, $presenter->esperadasDoPlano(['cnd_federal'])),
    ]]);

    expect($analise['texto'])->toContain('podem ser reconsultadas');
});
