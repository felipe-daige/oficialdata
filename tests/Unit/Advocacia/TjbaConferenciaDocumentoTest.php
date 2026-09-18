<?php

use App\Services\Consultas\Tjba\ConferenciaDocumentoTjba;

/**
 * Os textos em `tests/Fixtures/Tjba/` são o `pdftotext -layout` de PDFs OFICIAIS reais, baixados do
 * portal do TJBA em 2026-09-18 pelo robô (`docker/rpa/src/tjba/documento.js`). Só PJ de empresas
 * cujas certidões são públicas — nenhum texto de pessoa física entra no repositório.
 */
if (! function_exists('textoTjba')) {
    function textoTjba(string $nome): string
    {
        return (string) file_get_contents(base_path("tests/Fixtures/Tjba/{$nome}.txt"));
    }
}

/** @return array{numero: string, documento: string, situacao: string, natureza: string} */
function esperadoTjba(array $extra = []): array
{
    return $extra + ['numero' => '01385492E', 'documento' => '51093616000195', 'situacao' => '0',
        'natureza' => '/A..ES C.VEIS\s*.\s*1. GRAU/u'];
}

$naturezas = [
    'civel' => '/A..ES C.VEIS\s*.\s*1. GRAU/u',
    'criminal' => '/CRIMINAIS\s*.\s*1. GRAU/u',
    'falencia' => '/CONCORDATA, FAL.NCIA/u',
    'criminal_2g' => '/2. GRAU\s+A..ES CRIMINAIS/u',
    'juizado_civel' => '/A..ES C.VEIS\s*.\s*JUIZADOS ESPECIAIS/u',
    'juizado_criminal' => '/A..ES CRIMINAIS\s*.\s*JUIZADOS ESPECIAIS/u',
    'eleitoral_2g' => '/PARA FINS ELEITORAIS/u',
];

// [fixture, natureza certa, número, documento, situação]
$casos = [
    'cível 1º grau, negativa' => ['civel-negativa-pj', 'civel', '01385492E', '51093616000195', '0'],
    'criminal 1º grau, negativa' => ['criminal-negativa-pj', 'criminal', '01385494E', '51093616000195', '0'],
    'falência, POSITIVA' => ['falencia-positiva-pj', 'falencia', '01385497E', '15139629000194', '1'],
    'criminal 2º grau, negativa' => ['criminal2g-negativa-pj', 'criminal_2g', '00144691E', '51093616000195', '0'],
    '2º grau "FORAM APONTADOS"' => ['criminal2g-positiva-pj', 'criminal_2g', '00144694E', '15139629000194', '1'],
    'juizado cível, negativa' => ['juizado-civel-negativa-pj', 'juizado_civel', '00050593', '51093616000195', '0'],
];

it('aceita o PDF oficial real quando ele confere com a API', function (string $fixture, string $natureza, string $numero, string $doc, string $sit) use ($naturezas) {
    expect((new ConferenciaDocumentoTjba)->conferir(textoTjba($fixture), [
        'numero' => $numero, 'documento' => $doc, 'situacao' => $sit, 'natureza' => $naturezas[$natureza],
    ]))->toBeNull();
})->with($casos);

it('🔴 recusa o PDF de OUTRA natureza — a trava contra a origem que responde outra coisa', function (string $fixture, string $natureza, string $numero, string $doc, string $sit) use ($naturezas) {
    // É o defeito medido no juizado de PJ: pede-se a criminal, vem o acervo cível. Cada PDF real
    // precisa ser recusado por TODAS as naturezas que não são a dele.
    foreach ($naturezas as $outra => $regex) {
        if ($outra === $natureza) {
            continue;
        }

        expect((new ConferenciaDocumentoTjba)->conferir(textoTjba($fixture), [
            'numero' => $numero, 'documento' => $doc, 'situacao' => $sit, 'natureza' => $regex,
        ]))->toContain('outra natureza');
    }
})->with($casos);

it('recusa quando o PDF contradiz o veredito da API', function (string $fixture, string $natureza, string $numero, string $doc, string $sit) use ($naturezas) {
    $invertido = $sit === '0' ? '1' : '0';

    expect((new ConferenciaDocumentoTjba)->conferir(textoTjba($fixture), [
        'numero' => $numero, 'documento' => $doc, 'situacao' => $invertido, 'natureza' => $naturezas[$natureza],
    ]))->toContain('o PDF oficial não diz o mesmo');
})->with($casos);

it('🔴 o título é PLURAL para empresa e SINGULAR para pessoa — as duas passam', function () {
    // Pego em produção em 2026-09-18, no primeiro smoke com o documento ligado: a criminal de PF
    // saía DIVERGENTE porque a regex só conhecia "CRIMINAIS". Documento bom, recusado por nós.
    $regex = (new ReflectionMethod(App\Services\Consultas\Fontes\Advocacia\TjbaCriminalFonte::class, 'naturezaDocumento'));
    $regex->setAccessible(true);
    $natureza = $regex->invoke(new App\Services\Consultas\Fontes\Advocacia\TjbaCriminalFonte, true);

    expect(textoTjba('criminal-negativa-pf'))->toContain('CRIMINAL - 1º GRAU')
        ->and(textoTjba('criminal-negativa-pj'))->toContain('CRIMINAIS - 1º GRAU')
        ->and((new ConferenciaDocumentoTjba)->conferir(textoTjba('criminal-negativa-pf'), [
            'numero' => '04084381E', 'documento' => '11144477735', 'situacao' => '0', 'natureza' => $natureza,
        ]))->toBeNull()
        ->and((new ConferenciaDocumentoTjba)->conferir(textoTjba('criminal-negativa-pj'), [
            'numero' => '01385494E', 'documento' => '51093616000195', 'situacao' => '0', 'natureza' => $natureza,
        ]))->toBeNull();
});

it('recusa o PDF emitido em nome de outro documento', function () {
    expect((new ConferenciaDocumentoTjba)->conferir(textoTjba('civel-negativa-pj'), esperadoTjba(['documento' => '11222333000181'])))
        ->toContain('outro documento');
});

it('recusa o PDF sem o número da certidão', function () {
    expect((new ConferenciaDocumentoTjba)->conferir(textoTjba('civel-negativa-pj'), esperadoTjba(['numero' => '09999999E'])))
        ->toContain('número da certidão');
});

it('não anexa documento que ninguém conseguiu ler', function () {
    expect((new ConferenciaDocumentoTjba)->conferir('', esperadoTjba()))->toContain('sem texto legível')
        ->and((new ConferenciaDocumentoTjba)->conferir(null, esperadoTjba()))->toContain('sem texto legível');
});

it('lê "NADA CONSTAR" quebrado em duas linhas, como o PDF real o imprime', function () {
    // O 2º grau quebra o veredito na virada da linha ("…verifiquei NADA\nCONSTAR em nome de:").
    expect(textoTjba('criminal2g-negativa-pj'))->toMatch('/NADA\s*\n\s*CONSTAR/u');
});

it('🔴 "quando constar" em minúsculas NÃO é veredito positivo', function () {
    // A negativa criminal de 2º grau cita a res. 121/2010 do CNJ: "impede emissão de certidão
    // positiva quando constar a distribuição…". Comparação sem caixa acusaria o alvo.
    $texto = textoTjba('criminal2g-negativa-pj');

    expect($texto)->toContain('quando constar')
        ->and((new ConferenciaDocumentoTjba)->conferir($texto, [
            'numero' => '00144691E', 'documento' => '51093616000195', 'situacao' => '0',
            'natureza' => '/2. GRAU\s+A..ES CRIMINAIS/u',
        ]))->toBeNull();
});

it('confere CNPJ alfanumérico pela máscara que o tribunal imprime', function () {
    $texto = str_replace('51.093.616/0001-95', '12.ABC.345/01DE-35', textoTjba('civel-negativa-pj'));

    expect((new ConferenciaDocumentoTjba)->conferir($texto, esperadoTjba(['documento' => '12ABC34501DE35'])))->toBeNull();
});
