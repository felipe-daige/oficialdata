<?php

use App\Services\Ficha\Motor\MotorRelatorios;
use App\Support\Ficha\CoberturaFicha;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('matrícula atende os 27 estados', function () {
    expect(CoberturaFicha::de('matricula'))
        ->modo->toBe('mapa')->atende->toHaveCount(27)->resumo->toBe('Os 27 estados');
});

it('inteiro teor atende 23, fora AC CE MA RR', function () {
    expect(CoberturaFicha::de('inteiro-teor')['atende'])
        ->toHaveCount(23)->not->toContain('AC')->not->toContain('CE')->not->toContain('MA')->not->toContain('RR');
});

it('MA fora da pesquisa prévia e da nacional', function () {
    foreach (['pesquisa-previa', 'pesquisa-nacional'] as $s) {
        expect(CoberturaFicha::de($s)['atende'])->toHaveCount(26)->not->toContain('MA');
    }
});

it('ônus: 14 com valor e AC CE MA RR sob orçamento, com aviso de amostra', function () {
    expect(CoberturaFicha::de('certidao-onus'))
        ->atende->toHaveCount(14)->orcamento->toEqualCanonicalizing(['AC', 'CE', 'MA', 'RR'])->resumo->toBe('18 estados')
        ->nota->toContain('um cartório por estado');
});

it('propriedade: 19 com valor e 8 sob orçamento', function () {
    expect(CoberturaFicha::de('certidao-propriedade'))
        ->atende->toHaveCount(19)->orcamento->toHaveCount(8)->resumo->toBe('27 estados');
});

it('qualificada: 26 com valor', function () {
    expect(CoberturaFicha::de('pesquisa-qualificada')['atende'])->toHaveCount(26)->not->toContain('MA');
});

it('monitor e e-Protocolo batem com a lista do robô', function () {
    $ufs = function (string $arquivo, string $constante): array {
        $js = file_get_contents(base_path($arquivo));
        if (! preg_match('/'.$constante.' = Object\.freeze\(([\s\S]+?)\);/', $js, $m)) {
            return [];
        }
        preg_match_all('/\b([A-Z]{2})\b/', $m[1], $u);

        return array_values(array_unique($u[1]));
    };

    expect(CoberturaFicha::UFS_MONITOR)->toEqualCanonicalizing($ufs('docker/rpa-onr/src/onr/ridigital/mr-pedido.js', 'UFS_MR'))
        ->and(CoberturaFicha::UFS_EPROTOCOLO)->toEqualCanonicalizing($ufs('docker/rpa-onr/src/onr/ridigital/ep-pedido.js', 'UFS_EP'))
        ->and(CoberturaFicha::de('monitor-registral')['atende'])->toHaveCount(15)
        ->and(CoberturaFicha::de('protocolo-eletronico')['atende'])->toHaveCount(23);
});

it('IPTU: cidades contadas por estado, sem estado inteiro', function () {
    $c = CoberturaFicha::de('certidao-iptu');
    $total = count(app(MotorRelatorios::class)->opcoes()['cidades_iptu']);

    expect($c['atende'])->toBe([])->and(array_sum($c['cidades']))->toBe($total)
        ->and($c['resumo'])->toBe($total.' cidades');
});

it('outras certidões e quem foi dono: conforme o cartório', function () {
    foreach (['outras-certidoes', 'quem-foi-dono'] as $s) {
        expect(CoberturaFicha::de($s))->modo->toBe('cotacao')->resumo->toBe('Conforme o cartório');
    }
});

it('a grade tem as 27 UFs sem casas repetidas', function () {
    expect(CoberturaFicha::GRADE)->toHaveCount(27)
        ->and(array_unique(array_map(fn ($p) => $p[0].'-'.$p[1], CoberturaFicha::GRADE)))->toHaveCount(27);
});
