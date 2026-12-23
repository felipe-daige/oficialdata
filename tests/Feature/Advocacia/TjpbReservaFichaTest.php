<?php

use App\Models\IntegracaoStatus;
use App\Services\Api\DocumentosPessoaApi;
use App\Services\Api\FontesRelatoriosParceiro;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Pdpj\PdpjTransporte;
use App\Services\Consultas\PjeLegado\PonteNavegadorPje;
use App\Services\Consultas\Providers\PdpjProvider;
use App\Services\Monitoramento\ComposicaoVarreduraJudicial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'consultas.providers.pdpj.habilitado' => true,
        'consultas.providers.pje_legado.portais.tjpb.habilitado' => true,
        'consultas.providers.pje_legado.portais.tjpb.busca_documento' => true,
        'consultas.fontes_pausadas' => [],
    ]);
    app()->instance(PonteNavegadorPje::class, Mockery::mock(PonteNavegadorPje::class, ['disponivel' => true]));
});

it('usa a mesma cobertura do TJPB no orçamento da Ficha, no plano nacional e nos alertas', function (
    string $direta, string $reserva, bool $sessao, bool $troca, ?bool $disponivel = null
) {
    app()->instance(PdpjTransporte::class, Mockery::mock(PdpjTransporte::class, ['sessaoValida' => $sessao, 'disponivel' => $disponivel ?? $sessao]));
    $estados = [
        'tjpb_pje_primeiro_grau' => $direta, 'pdpj_processos_tjpb_g1' => 'operacional',
        'pdpj_processos_tjpb_g2' => 'operacional', 'pdpj_processos_tjpb' => $reserva,
    ];
    foreach ($estados as $chave => $status) {
        IntegracaoStatus::create(['chave' => $chave, 'grupo' => IntegracaoStatus::GRUPO_CONSULTAS, 'status' => $status, 'nome' => $chave]);
    }
    $ficha = app(DocumentosPessoaApi::class);
    $plano = app(ComposicaoVarreduraJudicial::class)->paraPessoa('PJ', 0);
    $esperado = [$troca ? 'pdpj_processos_tjpb' : 'tjpb_pje_primeiro_grau'];
    if ($sessao && ! $troca) {
        $esperado[] = 'pdpj_processos_tjpb_g2';
    }
    $pb = fn (array $fontes) => array_values(preg_grep('/tjpb/', $fontes));
    $cobertas = app(FontesRelatoriosParceiro::class)->cobertasNaBuscaNacional(array_keys($estados), $estados);

    expect($pb($ficha->chaves('processos', 'PJ', '')))->toEqualCanonicalizing($esperado)
        ->and($pb($plano['fontes']))->toEqualCanonicalizing($esperado)
        ->and($pb(array_column($plano['cobertura'], 'chave')))->toEqualCanonicalizing($esperado)
        ->and($pb($ficha->chaves('processos', 'PF', '')))->toBe($sessao ? ['pdpj_processos_tjpb'] : [])
        ->and(isset($cobertas['tjpb_pje_primeiro_grau']))->toBe($troca)
        ->and(IntegracaoStatus::where('chave', 'tjpb_pje_primeiro_grau')->value('status'))->toBe($direta);
})->with([
    'PJe degradado, reserva confirmada' => ['degradado', 'operacional', true, true],
    'PJe recuperado' => ['operacional', 'operacional', true, false],
    'reserva também instável' => ['degradado', 'degradado', true, false],
    'sem sessão' => ['degradado', 'operacional', false, false],
    'sessão válida com sonda 503' => ['degradado', 'operacional', true, false, false],
]);

it('preserva o PJe do TJPB quando a combinada foi excluída da busca nacional', function () {
    app()->instance(PdpjTransporte::class, Mockery::mock(PdpjTransporte::class, ['sessaoValida' => true, 'disponivel' => true]));
    $estados = ['tjpb_pje_primeiro_grau' => 'degradado', 'pdpj_processos_tjpb' => 'operacional'];
    foreach ($estados as $chave => $status) {
        IntegracaoStatus::create(['chave' => $chave, 'grupo' => IntegracaoStatus::GRUPO_CONSULTAS, 'status' => $status, 'nome' => $chave]);
    }
    $plano = app(ComposicaoVarreduraJudicial::class)->paraPessoa('PJ', 0, ['pdpj_processos_tjpb']);
    $cobertas = app(FontesRelatoriosParceiro::class)->cobertasNaBuscaNacional(['tjpb_pje_primeiro_grau'], $estados);
    expect($plano['fontes'])->toContain('tjpb_pje_primeiro_grau')->not->toContain('pdpj_processos_tjpb')
        ->and($cobertas)->not->toHaveKey('tjpb_pje_primeiro_grau');
});

it('aceita apenas uma negativa coerente do PDPJ da Paraíba', function (array $corpo, string $esperado) {
    $transporte = Mockery::mock(PdpjTransporte::class);
    $transporte->shouldReceive('buscar')->once()->andReturn(['http' => 404, 'corpo' => ['message' => 'Não foram encontrados registros'] + $corpo]);
    $r = (new PdpjProvider($transporte))->consultar('pdpj/processos/tjpb', ['documento' => '11111111111111']);
    expect($r->status)->toBe($esperado)->and($r->billable)->toBeFalse();
})->with([
    'nenhum registro' => [[], 'nao_encontrado'],
    'total positivo' => [['total' => 1], 'retry'],
    'registros devolvidos' => [['content' => [['numeroProcesso' => '0000001-11.2026.8.15.0001']]], 'retry'],
]);

it('consulta os dois graus da Paraíba uma só vez e informa o recorte em cada CNJ', function () {
    $transporte = Mockery::mock(PdpjTransporte::class, ['sessaoValida' => true, 'disponivel' => true]);
    $linha = [
        'numeroProcesso' => '0000001-11.2026.8.15.0001', 'siglaTribunal' => 'TJPB',
        'tramitacoes' => array_map(fn ($g) => ['tribunal' => ['sigla' => 'TJPB'], 'grau' => ['numero' => $g]], [1, 2]),
    ];
    $transporte->shouldReceive('buscar')->once()->with('11111111111111', '815', null)
        ->andReturn(['http' => 200, 'corpo' => ['content' => [$linha], 'total' => 10]]);
    $f = app(FonteRegistry::class)->get('pdpj_processos_tjpb');
    $r = (new PdpjProvider($transporte))->consultar($f->slug(), ['documento' => '11111111111111']);
    $bloco = $f->normalizar($r->raw, $r->status)[$f->chave()];

    expect($r->status)->toBe('sucesso')->and($r->billable)->toBeFalse()->and($r->price)->toEqual(0)
        ->and($bloco)->toMatchArray([
            'origem_por_grau' => 'TJPB, 1º e 2º graus pelo PDPJ (CNJ)', 'relacao_parcial' => true,
            'nada_consta' => false, 'total_registros' => 10,
        ])->and($bloco['registros'])->toHaveCount(1)
        ->and($r->raw['data'][0]['processos'][0]['graus'])->toEqualCanonicalizing([1, 2]);
});

it('não conclui ausência no TJPB com resposta vazia que declara processos ou com grau desconhecido', function (array $content) {
    $transporte = Mockery::mock(PdpjTransporte::class);
    $transporte->shouldReceive('buscar')->once()->andReturn(['http' => 200, 'corpo' => ['content' => $content, 'total' => 1]]);
    $r = (new PdpjProvider($transporte))->consultar('pdpj/processos/tjpb', ['documento' => '11111111111111']);

    expect($r->status)->toBe('retry');
})->with([
    'página incompleta' => [[]],
    'sem grau' => [[['numeroProcesso' => '0000001-11.2026.8.15.0001', 'siglaTribunal' => 'TJPB',
        'tramitacoes' => [['tribunal' => ['sigla' => 'TJPB']]]]]],
]);

it('distingue uma busca parcial do TJPB de uma negativa de primeiro grau', function () {
    $transporte = Mockery::mock(PdpjTransporte::class, ['sessaoValida' => true, 'disponivel' => true]);
    $linha = fn (int $grau) => [
        'numeroProcesso' => '0000001-11.2026.8.15.0001', 'siglaTribunal' => 'TJPB',
        'tramitacoes' => [['ativo' => true, 'tribunal' => ['sigla' => 'TJPB'], 'grau' => ['numero' => $grau]]],
    ];
    $pagina = fn (int $grau) => ['http' => 200, 'corpo' => ['content' => [$linha($grau)], 'total' => 12]];
    $transporte->shouldReceive('buscar')->with('11111111111111', '815', null)->twice()->andReturn($pagina(2), $pagina(1));
    $provider = new PdpjProvider($transporte);
    $chamar = fn () => $provider->consultar('pdpj/processos/tjpb/g1', ['documento' => '11111111111111']);
    expect($chamar()->status)->toBe('retry');

    $r = $chamar();
    $f = app(FonteRegistry::class)->get('pdpj_processos_tjpb_g1');
    $bloco = $f->normalizar($r->raw, $r->status)[$f->chave()];
    expect($r->status)->toBe('sucesso')
        ->and($bloco)->toMatchArray([
            'origem_por_grau' => 'TJPB, 1º grau pelo PDPJ (CNJ)', 'relacao_parcial' => true,
            'relacao_limitada' => true, 'nada_consta' => false, 'total_registros' => 1,
        ]);
});
