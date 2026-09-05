<?php

use App\Models\ConsultaResultado;
use App\Services\Consultas\ResultadoDetalhePresenter;

/**
 * 🔴 Lote 372 (2026-08-24): a primeira consulta real do SIAM/MG entregou **54 processos** e a tela
 * anunciou o oposto — chip CINZA na fita, coluna **N/Consult. = 1** e o resumo dizendo
 * *"1 sem fontes de regularidade"*.
 *
 * A causa: as duas ambientais estaduais (CETESB e SIAM) estavam em `SIGLAS`, a lista das fontes de
 * REGULARIDADE, e ganhavam badge de `CertidaoBadge`. Só que não há veredito a classificar — o bloco
 * não tem `status`, e o cinza é a cor de "nunca rodou". São fontes de DADO: licenciar e ter processo
 * ambiental é o NORMAL de quem opera atividade regulada.
 */
beforeEach(function () {
    $this->presenter = app(ResultadoDetalhePresenter::class);
});

function resultadoSiam(int $processos, string $status = 'SUCESSO'): ConsultaResultado
{
    return new ConsultaResultado(['resultado_dados' => [
        'siam_processos' => [
            'status_consulta' => $status,
            'total_empreendedores' => $processos > 0 ? 1 : 0,
            'total_processos' => $processos,
            'mensagem' => "{$processos} processos ambientais no SIAM/MG.",
            'registros' => array_map(fn ($i) => [
                'papel' => 'Empreendedor',
                'processo' => "1080{$i}/2012",
                'empreendedor' => 'VALE S.A',
                'empreendimento' => 'VALE S.A',
                'municipio' => 'NOVA LIMA',
            ], range(1, max(0, $processos))),
        ],
    ]]);
}

it('a fita mostra a CONTAGEM, não o cinza de não consultada', function () {
    $strip = collect($this->presenter->certidoes(resultadoSiam(54)))->keyBy('chave');

    expect($strip)->toHaveKey('siam_processos')
        ->and($strip['siam_processos']['label'])->toBe('54 processos')
        // #9ca3af é a cor de "esta consulta ainda não foi realizada" — o oposto do que houve aqui.
        ->and($strip['siam_processos']['hex'])->toBe('#0f766e')
        ->and($strip['siam_processos']['sigla'])->toBe('SIAM-MG');
});

it('sem registro nenhum a fonte continua CONSULTADA, sem virar veredito', function () {
    $strip = collect($this->presenter->certidoes(resultadoSiam(0, 'NAO_ENCONTRADO')))->keyBy('chave');

    // Nem verde de "regular" nem vermelho de "irregular": não achar processo ambiental não é
    // atestado de nada. A consulta terminou, e é isso que a cor diz.
    expect($strip['siam_processos']['label'])->toBe('Nenhum registro')
        ->and($strip['siam_processos']['hex'])->toBe('#0f766e');
});

it('o card não carimba badge de certidão sobre fonte de dado', function () {
    $bloco = collect($this->presenter->blocos(resultadoSiam(54)))->firstWhere('chave', 'siam_processos');

    expect($bloco)->not->toBeNull()
        // Com badge, `CertidaoBadge` classificava um bloco sem `status` e devolvia o cinza do
        // "não sei" — e `analiseLote` contava a fonte como não consultada por causa dele.
        ->and($bloco['badge'])->toBeNull()
        // É o `status_consulta` do BLOCO que faz a análise cair no bucket certo.
        ->and($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['listas'][0]['linhas'])->toHaveCount(54);
});

it('a análise conta a fonte em Consultada, não em N/Consult', function () {
    $linhas = [[
        'detalhe_blocos' => $this->presenter->blocos(resultadoSiam(54)),
    ]];

    $analise = $this->presenter->analiseLote($linhas);
    $porFonte = collect($analise['por_fonte'])->keyBy('chave');

    expect($porFonte['siam_processos']['dados'])->toBe(1)
        ->and($porFonte['siam_processos']['neutro'])->toBe(0)
        // 🔴 A frase que o cliente leu no lote 372, sobre uma consulta paga que respondeu.
        ->and($analise['texto'])->not->toContain('sem fontes de regularidade');
});

it('INDISPONIVEL não vira consulta entregue', function () {
    $linhas = [[
        'detalhe_blocos' => $this->presenter->blocos(new ConsultaResultado(['resultado_dados' => [
            'siam_processos' => ['status_consulta' => 'INDISPONIVEL', 'mensagem' => 'Falta o documento.'],
        ]])),
    ]];

    $porFonte = collect(app(ResultadoDetalhePresenter::class)->analiseLote($linhas)['por_fonte'])->keyBy('chave');

    // Gate de saúde/aplicabilidade: não rodou e não cobrou. Contar como "Consultada" venderia
    // como entrega o que nem chamou a origem.
    expect($porFonte['siam_processos']['neutro'] ?? 0)->toBe(1)
        ->and($porFonte['siam_processos']['dados'] ?? 0)->toBe(0);
});
