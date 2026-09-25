<?php

use App\Services\Consultas\Contracts\FonteLeComprovante;
use App\Services\Consultas\Fontes\Advocacia\CeatTrtFonte;

/**
 * 🔴 CEAT positiva do TRT15 sem a lista de processos (lote 763, 2026-09-24).
 *
 * Medido com chamada paga no mesmo dia: a resposta da InfoSimples para o TRT15 traz só
 * `conseguiu_emitir_certidao_negativa: false`, código e validade — NENHUM campo com os processos.
 * Eles existem apenas no documento da certidão. O cliente via "Irregular" sem saber de quais ações;
 * a lista é lida do comprovante já arquivado.
 */
function textoCertidaoTrt15Positiva(): string
{
    return "Certidão Nº 1234567/2026\n CERTIFICA-SE que, após consulta eletrônica ao banco de dados de processos\n"
        ."pesquisando-se os termos digitados - EMPRESA TESTE LTDA - foram\nencontrados os seguintes processos:\n"
        ."Nome: EMPRESA TESTE LTDA\nLIQ2 - Jundiaí\n"
        ." Código verificador: 5-89070-00002-90273-42017-70909\n Certidão válida até: 24/10/2026\n"
        ."0000001-11.2024.5.15.0060 ATSum-PJe 0000002-22.2024.5.15.0060 ATOrd-PJe\n"
        ."Lei nº 12.440/2011\n";
}

it('CEAT declara que lê o comprovante', function () {
    expect(new CeatTrtFonte)->toBeInstanceOf(FonteLeComprovante::class);
});

it('extrai os números CNJ do texto da certidão, sem repetir e sem pegar outros números', function () {
    expect(CeatTrtFonte::processosDoTexto(textoCertidaoTrt15Positiva()))
        ->toBe(['0000001-11.2024.5.15.0060', '0000002-22.2024.5.15.0060']);
});

it('positiva com lista vazia é completada a partir do PDF arquivado', function () {
    $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML('<pre>'.e(textoCertidaoTrt15Positiva()).'</pre>')->output();
    $caminho = tempnam(sys_get_temp_dir(), 'ceat').'.pdf';
    file_put_contents($caminho, $pdf);

    $bloco = (new CeatTrtFonte)->completarComComprovante([
        'status' => 'Positiva',
        'processos_cnpj' => [],
        'total_processos' => null,
        'processos_cnpj_quantidade' => null,
    ], $caminho);

    @unlink($caminho);

    expect($bloco['processos_cnpj'])->toBe(['0000001-11.2024.5.15.0060', '0000002-22.2024.5.15.0060'])
        ->and($bloco['total_processos'])->toBe(2)
        ->and($bloco['processos_cnpj_quantidade'])->toBe(2)
        ->and($bloco['processos_lidos_do_comprovante'])->toBeTrue();
});

it('não mexe em negativa nem em lista que a origem já mandou', function () {
    $caminho = tempnam(sys_get_temp_dir(), 'ceat').'.pdf';
    file_put_contents($caminho, \Barryvdh\DomPDF\Facade\Pdf::loadHTML('<pre>'.e(textoCertidaoTrt15Positiva()).'</pre>')->output());

    $negativa = ['status' => 'Negativa', 'processos_cnpj' => []];
    $jaPreenchida = ['status' => 'Positiva', 'processos_cnpj' => ['9999999-99.2024.5.02.0001']];

    expect((new CeatTrtFonte)->completarComComprovante($negativa, $caminho))->toBe($negativa)
        ->and((new CeatTrtFonte)->completarComComprovante($jaPreenchida, $caminho))->toBe($jaPreenchida);

    @unlink($caminho);
});

it('arquivo ilegível ou ausente devolve o bloco como veio', function () {
    $bloco = ['status' => 'Positiva', 'processos_cnpj' => []];

    expect((new CeatTrtFonte)->completarComComprovante($bloco, '/nao/existe.pdf'))->toBe($bloco);
});
