<?php

use App\Models\ConsultaResultado;
use App\Services\Consultas\ResultadoDetalhePresenter;

/** Monta um resultado onde a fonte pedida falhou com o código informado. */
function resultadoComErro(int $codigo, string $status = 'fatal', string $chave = 'cnd_federal'): ConsultaResultado
{
    $r = new ConsultaResultado;
    $r->resultado_dados = [
        '_fontes_erro' => [
            $chave => ['origem' => 'infosimples', 'codigo' => $codigo, 'status' => $status, 'tentativas' => 1],
        ],
    ];

    return $r;
}

function blocoDaFonte(ConsultaResultado $r, string $chave = 'cnd_federal'): array
{
    $blocos = app(ResultadoDetalhePresenter::class)->blocos($r, [$chave]);

    return collect($blocos)->firstWhere('chave', $chave) ?? [];
}

test('erro de configuracao nossa nao manda o usuario repetir', function () {
    // 601/602/603/604 são problema do OficialData. Mandar "refaça" faria o usuário pagar de novo
    // por algo que nenhuma ação dele resolve.
    foreach ([601, 602, 603, 604] as $codigo) {
        $bloco = blocoDaFonte(resultadoComErro($codigo));

        expect($bloco['mensagem'] ?? '')->not->toContain('Refaça')
            ->and($bloco['mensagem'] ?? '')->not->toContain('refaça');
    }
});

test('codigos cobrados avisam que repetir custa de novo', function () {
    // 606/607/619/620 são BILLABLE e falham igual enquanto a causa não muda.
    foreach ([606, 607, 619, 620] as $codigo) {
        $bloco = blocoDaFonte(resultadoComErro($codigo));

        expect($bloco['mensagem'] ?? '')->toContain('cobrado');
    }
});

test('cada codigo tratado tem rotulo proprio, nao o generico', function () {
    $generico = 'Erro com o site de consultas do provedor';

    foreach ([601, 602, 603, 604, 606, 607, 617, 619, 620, 621, 622] as $codigo) {
        $bloco = blocoDaFonte(resultadoComErro($codigo));

        expect($bloco['badge']['label'] ?? '')->not->toBe($generico)
            ->and($bloco['badge']['label'] ?? '')->not->toBe('');
    }
});

test('origem fora do ar continua sugerindo repetir mais tarde', function () {
    // Aqui repetir É a orientação certa: a falha é transitória e não foi cobrada.
    $bloco = blocoDaFonte(resultadoComErro(615, 'retry'));

    expect($bloco['badge']['label'] ?? '')->toBe('Órgão fora do ar')
        ->and($bloco['mensagem'] ?? '')->toContain('mais tarde');
});

test('608 mantem a orientacao de corrigir a ficha do alvo', function () {
    $bloco = blocoDaFonte(resultadoComErro(608, 'erro_participante', 'antecedentes_pf'), 'antecedentes_pf');

    expect($bloco['badge']['label'] ?? '')->toBe('Dados recusados pela origem')
        ->and($bloco['mensagem'] ?? '')->toContain('nome da mãe');
});

test('codigo desconhecido cai no fallback generico sem quebrar', function () {
    $bloco = blocoDaFonte(resultadoComErro(616));

    expect($bloco['badge']['label'] ?? '')->toBe('Erro com o site de consultas do provedor');
});
