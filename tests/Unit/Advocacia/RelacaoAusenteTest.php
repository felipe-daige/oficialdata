<?php

use App\Services\Consultas\Fontes\Advocacia\CeisFonte;
use App\Services\Consultas\Fontes\Advocacia\CepimFonte;
use App\Services\Consultas\Fontes\Advocacia\CnjSeeuProcessosFonte;
use App\Services\Consultas\Fontes\Advocacia\CvmProcessoAdministrativoFonte;
use App\Services\Consultas\Fontes\Advocacia\IbamaAutuacoesFonte;
use App\Services\Consultas\Fontes\Advocacia\IcijOffshoreLeaksFonte;
use App\Services\Consultas\Fontes\Advocacia\InpiMarcasTitularFonte;
use App\Services\Consultas\Fontes\Advocacia\MpSpInqueritoCivilFonte;
use App\Services\Consultas\Fontes\Advocacia\OfacSancoesFonte;
use App\Services\Consultas\Fontes\Advocacia\OnuSancoesFonte;
use App\Services\Consultas\Fontes\Advocacia\PgeSpDividaAtivaFonte;
use App\Services\Consultas\Fontes\Advocacia\PgfnDevedoresFonte;
use App\Services\Consultas\Fontes\Advocacia\PrefSpCadinFonte;
use App\Services\Consultas\Fontes\Advocacia\PrefSpDividaAtivaFonte;
use App\Services\Consultas\Fontes\Advocacia\ProtestosFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspPrimeiroGrauFonte;

/**
 * Regressão do FALSO "nada consta": `200` sem a relação de registros não pode virar Negativa.
 *
 * Espelha o bug do `certidao_tcu` (2026-07-29): lá a base contava base verificada como
 * apontamento e acusava todo alvo; aqui a chave ausente zera a contagem e ABSOLVE todo alvo.
 * Numa fonte paga o segundo é pior — o cliente recebe certidão verde sobre quem tem apontamento.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
});

dataset('relacao_ausente', [
    // [fonte, chave do bloco, data[0] SEM a relação, data[0] COM a relação vazia]
    // Exemplar do shape clássico (relação DENTRO do data[0]). Era o CEIS até 2026-09-02, quando o
    // smoke pago mostrou que ele e o CNEP trazem a relação no `data[]` do topo — ver o teste do
    // topo no fim deste arquivo e `Concerns\RelacaoSancaoCgu`.
    'base de lista (CEPIM)' => [CepimFonte::class, 'cepim', ['outra_coisa' => 'x'], ['sancoes' => []]],
    'PGFN devedores' => [PgfnDevedoresFonte::class, 'pgfn_devedores', [], ['naturezas_debitos' => []]],
    'ONU sanções' => [OnuSancoesFonte::class, 'onu_sancoes', [], ['resultados' => []]],
    'ICIJ Offshore Leaks' => [IcijOffshoreLeaksFonte::class, 'icij_offshore_leaks', [], ['entidades' => []]],
    'MP-SP inquérito civil' => [MpSpInqueritoCivilFonte::class, 'mp_sp_inquerito_civil', [], ['procedimentos' => []]],
    'IBAMA autuações' => [IbamaAutuacoesFonte::class, 'ibama_autuacoes', [], ['infracoes' => []]],
    'CNJ SEEU' => [CnjSeeuProcessosFonte::class, 'cnj_seeu_processos', [], ['processos_encontrados' => []]],
    'CADIN municipal SP' => [PrefSpCadinFonte::class, 'pref_sp_cadin', [], ['pendencias' => []]],
    'TJSP 1º grau' => [TjspPrimeiroGrauFonte::class, 'tjsp_primeiro_grau', [], ['processos' => []]],
    'OFAC sanções' => [OfacSancoesFonte::class, 'ofac_sancoes', [], ['resultados' => []]],
    'CVM processo administrativo' => [CvmProcessoAdministrativoFonte::class, 'cvm_processo_administrativo', [], ['lista_processos' => []]],
    'INPI marcas por titular' => [InpiMarcasTitularFonte::class, 'inpi_marcas_titular', [], ['processos' => []]],
    'PGE-SP dívida ativa' => [PgeSpDividaAtivaFonte::class, 'pge_sp_divida_ativa', [], ['cdas_lista' => []]],
    'Dívida ativa municipal SP' => [PrefSpDividaAtivaFonte::class, 'pref_sp_divida_ativa', [], ['dividas' => []]],
]);

test('200 sem a relação de registros fica INDETERMINADO, nunca Negativa', function (
    string $classe,
    string $chave,
    array $semRelacao,
) {
    $resultado = (new $classe)->normalizar(['data' => [$semRelacao]], 'sucesso')[$chave];

    expect($resultado['status'])->toBe('INDETERMINADO')
        ->and($resultado['nada_consta'] ?? null)->not->toBeTrue()
        ->and($resultado['mensagem'])->toContain('sem a relação de registros');
})->with('relacao_ausente');

test('relação presente e VAZIA continua sendo nada consta', function (
    string $classe,
    string $chave,
    array $semRelacao,
    array $relacaoVazia,
) {
    $resultado = (new $classe)->normalizar(['data' => [$relacaoVazia]], 'sucesso')[$chave];

    expect($resultado['status'])->toBe('Negativa')
        ->and($resultado['nada_consta'])->toBeTrue()
        ->and($resultado['total_registros'])->toBe(0);
})->with('relacao_ausente');

test('campo de contagem da origem já é resposta, mesmo com a relação ausente', function () {
    // `total_infracoes = 0` é a origem afirmando "zero"; não há o que indeterminar.
    $comContagem = (new IbamaAutuacoesFonte)->normalizar([
        'data' => [['total_infracoes' => 0]],
    ], 'sucesso')['ibama_autuacoes'];

    expect($comContagem['status'])->toBe('Negativa')
        ->and($comContagem['nada_consta'])->toBeTrue();
});

test('sinal é PRESENÇA do campo, não valor numérico', function () {
    // `total_divida: "0,00"` é string pt-BR: is_numeric reprovaria e indeterminaria um alvo que a
    // PGFN respondeu. `possui_inqueritos: false` é resposta legítima de alvo limpo.
    $pgfn = (new PgfnDevedoresFonte)->normalizar([
        'data' => [['nome' => 'ACME LTDA', 'total_divida' => '0,00']],
    ], 'sucesso')['pgfn_devedores'];

    $mpsp = (new MpSpInqueritoCivilFonte)->normalizar([
        'data' => [['possui_inqueritos' => false]],
    ], 'sucesso')['mp_sp_inquerito_civil'];

    expect($pgfn['status'])->toBe('Negativa')
        ->and($mpsp['status'])->toBe('Negativa');
});

test('CADIN aceita o "nada consta" da própria mensagem como resposta', function () {
    $fonte = new PrefSpCadinFonte;

    $limpo = $fonte->normalizar([
        'data' => [['mensagem' => 'NADA CONSTA em nome do contribuinte pesquisado.']],
    ], 'sucesso')['pref_sp_cadin'];

    // Mensagem que não é reconhecidamente limpa NÃO absolve: `mensagem` chega nos dois casos,
    // então a presença dela não discrimina nada.
    $desconhecido = $fonte->normalizar([
        'data' => [['mensagem' => 'Sistema em manutenção.']],
    ], 'sucesso')['pref_sp_cadin'];

    expect($limpo['status'])->toBe('Negativa')
        ->and($limpo['nada_consta'])->toBeTrue()
        ->and($desconhecido['status'])->toBe('INDETERMINADO');
});

test('TJSP: 200 sem relação mas com paginação segue como página vazia', function () {
    // Página além do acervo devolve paginação preenchida e nenhum processo — é resposta.
    $resultado = (new TjspPrimeiroGrauFonte)->normalizar([
        'data' => [['pagina_atual' => 3, 'paginas' => 2]],
    ], 'sucesso')['tjsp_primeiro_grau'];

    expect($resultado['status'])->toBe('Negativa')
        ->and($resultado['total_registros'])->toBe(0);
});

/**
 * `protestos` migrou para a Direct Data em 2026-08-27 (`ProtestosOnline`), mas a regra desta suíte
 * é a MESMA e vale para o outro envelope: relação ausente no sucesso não é relação vazia. Lá os
 * sinais chamam `constamProtestos` / `numeroTotalProtestos` / `protestos[]`.
 */
test('protestos: contagem de títulos da origem é sinal; sem ela e sem cartórios, indetermina', function () {
    $fonte = new ProtestosFonte;

    $comContagem = $fonte->normalizar([
        'retorno' => ['numeroTotalProtestos' => 0],
    ], 'sucesso')['protestos'];

    $vazio = $fonte->normalizar(['retorno' => []], 'sucesso')['protestos'];

    expect($comContagem['status'])->toBe('Negativa')
        ->and($comContagem['total_titulos'])->toBe(0)
        ->and($vazio['status'])->toBe('INDETERMINADO');
});

test('o comprovante do 200 indeterminado é preservado', function () {
    $resultado = (new CepimFonte)->normalizar([
        'data' => [['nada_reconhecivel' => true]],
        'site_receipts' => ['https://example.test/cepim.html'],
    ], 'sucesso')['cepim'];

    expect($resultado['status'])->toBe('INDETERMINADO')
        ->and($resultado['comprovante'])->toBe('https://example.test/cepim.html');
});

/**
 * Mesma família do falso "nada consta", achada pelo smoke pago do TCE-SP em 2026-07-30: as chaves de
 * `chavesLista()` são nomes ALTERNATIVOS da mesma relação, e a base parava na primeira **presente**.
 * Quando a origem devolve TODAS as chaves e enche só uma, a vazia vencia e o apontamento sumia — a
 * fonte paga absolvia quem tem registro. Vale para as 9 fontes com `chavesLista()` multi-chave.
 */
test('chave vazia não vence chave preenchida em fonte multi-chave', function () {
    $resultado = (new CepimFonte)->normalizar([
        'data' => [[
            'sancoes' => [],
            'registros' => [['nome' => 'ACME LTDA', 'orgao_sancionador' => 'CGU']],
        ]],
    ], 'sucesso')['cepim'];

    expect($resultado['status'])->toBe('Positiva')
        ->and($resultado['total_registros'])->toBe(1);
});

test('todas as chaves presentes e vazias seguem Negativa — relação respondida não é ausente', function () {
    $resultado = (new CepimFonte)->normalizar([
        'data' => [['sancoes' => [], 'registros' => [], 'ocorrencias' => []]],
    ], 'sucesso')['cepim'];

    expect($resultado['status'])->toBe('Negativa')
        ->and($resultado['total_registros'])->toBe(0);
});

/**
 * Mesma doutrina, outro envelope: CEIS e CNEP trazem a relação no `data[]` do TOPO, uma sanção por
 * item (smoke pago de 2026-09-02). Ali o sinal de "a origem respondeu" é o próprio `data` ser
 * array — sem ele, `200` NÃO pode virar "nada consta".
 */
test('CEIS: 200 sem o data[] do topo indetermina, e data[] vazio é nada consta', function () {
    $semData = (new CeisFonte)->normalizar(['code' => 200, 'data_count' => 0], 'sucesso')['ceis'];
    $vazio = (new CeisFonte)->normalizar(['code' => 200, 'data' => [], 'data_count' => 0], 'sucesso')['ceis'];

    expect($semData['status'])->toBe('INDETERMINADO')
        ->and($semData['nada_consta'] ?? null)->not->toBeTrue()
        ->and($semData['mensagem'])->toContain('sem a relação de registros')
        ->and($vazio['status'])->toBe('Negativa')
        ->and($vazio['nada_consta'])->toBeTrue();
});
