<?php

use App\Support\LogoPdf;
use App\Support\LogoTribunal;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Logo do tribunal no PDF da busca nacional (25/11/2026). O GD da imagem não lê WEBP, então a
 * miniatura da tela não serve: cada logo tem um JPEG pequeno em `images/orgaos/pdf/`.
 */
function resultadoPdfBusca(array $siglas, array $extra = []): array
{
    $trib = array_map(fn (string $s) => ['sigla' => $s, 'n' => 1, 'origens' => ['1º grau'], 'incompleto' => false, 'esfera' => 'estadual', 'uf' => null], $siglas);

    return array_replace([
        'alvo' => ['nome' => 'ALVO', 'documento' => '19.131.243/0001-97', 'tipo' => 'CNPJ'],
        'total' => count($siglas), 'com_processo' => count($siglas), 'tribunais_total' => 62, 'sem_resposta' => [], 'sem_processo' => [],
        'inconclusivos' => [], 'nao_listados' => 0, 'consultado_em' => now(), 'pesquisas' => ['respondidas' => 1, 'previstas' => 1],
        'esferas' => [], 'avisos' => [], 'anos' => [], 'ufs' => [], 'fora_do_mapa' => [], 'bndt' => 0, 'tribunais' => $trib,
    ], $extra);
}

function htmlPdfBusca(array $r): string
{
    $lote = App\Models\ConsultaLote::create(['user_id' => App\Models\User::factory()->create()->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 0, 'tab_id' => 't', 'origem' => 'consulta', 'fontes_selecionadas' => []]);

    return view('reports.busca-nacional', ['lote' => $lote, 'r' => $r, 'cortados' => 0, 'semDetalhe' => 0, 'mapa' => '', 'rotulos' => [], 'emitente' => 'Teste', 'gerado_em' => 'x',
        'grupos' => array_map(fn (array $t) => ['tribunal' => $t, 'classe' => [], 'orgao' => [], 'numero' => ['0000001-00.2020.8.05.0001']], $r['tribunais'])])->render();
}

it('todo tribunal da busca que tem logo na tela tem JPEG para o PDF', function () {
    $siglas = array_unique([...array_column(app(App\Services\Api\BuscaNacional\CoberturaBuscaNacional::class)->montar()['linhas'], 'tribunal'),
        'TJBA', 'TJSE', 'TJSP', 'TJMG', 'TJPR', 'TRT1', 'TRT20', 'TRF1', 'TRF5', 'TRF6', 'STJ', 'TSE']);
    $faltam = array_values(array_filter($siglas, fn (string $s) => LogoTribunal::para($s) !== null && LogoPdf::dataUri($s) === null));

    expect($faltam)->toBe([]);
});

it('o logo é JPEG pequeno, o único formato que o PDF embute sem decodificar', function () {
    $bin = base64_decode(substr((string) LogoPdf::dataUri('TJBA'), strlen('data:image/jpeg;base64,')));

    expect(LogoPdf::dataUri('TJBA'))->toStartWith('data:image/jpeg;base64,')
        ->and(getimagesizefromstring($bin)[2])->toBe(IMAGETYPE_JPEG)
        ->and(strlen($bin))->toBeLessThan(12_000);
});

it('sem logo devolve nulo, e a seção sai sem imagem', function () {
    expect(LogoPdf::dataUri('TJMMG'))->toBeNull()->and(LogoPdf::dataUri(null))->toBeNull();

    $html = htmlPdfBusca(resultadoPdfBusca(['TJMMG']));
    expect($html)->toContain('TJMMG')->and($html)->not->toContain('data:image/jpeg');
});

it('o relatório traz o logo no título da seção, na tabela por tribunal e no aviso', function () {
    $html = htmlPdfBusca(resultadoPdfBusca(['TJBA'], ['avisos' => [['sigla' => 'TRT12', 'origem' => '', 'texto' => 'Não respondeu.']]]));

    expect(substr_count($html, LogoPdf::dataUri('TJBA')))->toBe(2)
        ->and(substr_count($html, LogoPdf::dataUri('TRT12')))->toBe(1);
});
