<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\ListasPublicas\BuscaListasPublicas;
use App\Services\Relatorios\CoberturaRelatorio;
use App\Services\Relatorios\ComposicaoEssencial;
use App\Services\Relatorios\Conhecer\ComposicaoConhecer;
use App\Services\Relatorios\Conhecer\ListasConhecer;
use App\Services\Relatorios\CustoRelatorio;
use App\Services\Relatorios\LeitorResultados;
use App\Services\Relatorios\PrecoConhecer;
use Illuminate\Support\Facades\Exceptions;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O que o Conhecer consulta. Nada aqui lê o banco `rfb` (no contêiner de teste ele é o de PRODUÇÃO): a
 * busca é um dublê. As listas com dados de verdade estão em `ListasPepUeUkTest`.
 */
const CONHECER_PRINCIPAL = [
    'PJ' => ['pgfn_devedores', 'cadin_nacional', 'cndt', 'ceis', 'cnep', 'cepim', 'leniencia', 'improbidade', 'tcu_cnp',
        'tcu_cni_inidoneo', 'tcu_contas_irregulares', 'sit_trabalho_escravo', 'ofac_sancoes', 'onu_sancoes', 'icij_offshore_leaks'],
    'PF' => ['pgfn_devedores', 'cadin_nacional', 'cndt', 'ceis', 'cnep', 'improbidade', 'ceaf', 'tcu_cnp', 'tcu_cni_inidoneo',
        'tcu_cni_inabilitado', 'tcu_contas_irregulares', 'sit_trabalho_escravo', 'ofac_sancoes', 'onu_sancoes', 'icij_offshore_leaks'],
];

/** Toda chave que o Conhecer pode pedir, fora a base local. */
function conhecerTodasAsChaves(): array
{
    $chaves = [...CONHECER_PRINCIPAL['PJ'], ...CONHECER_PRINCIPAL['PF'], 'cadastro', 'investigativa_cpf', 'participacao_societaria',
        'cadastro_pf', 'busca_cpf_por_nome', 'credito_score_pf', 'credito_score_pj', 'renda_presumida'];
    $mapas = [...array_column(config('relatorios.tj'), 'processos'), ...array_values(config('relatorios.trf_processos')),
        ...array_values(config('relatorios.imovel.vigia.processos')), ...array_values(config('relatorios.imovel.vigia.trf_processos'))];

    return array_values(array_unique(array_merge($chaves, ...$mapas)));
}

/** Fixa o que está no ar, no contêiner: a composição e o preço resolvem daqui. */
function conhecerNoAr(?array $disponiveis = null): ComposicaoConhecer
{
    $catalogo = Mockery::mock(CatalogoFontesAvulsas::class);
    $catalogo->shouldReceive('aceitaTipo')->andReturnTrue();
    $catalogo->shouldReceive('fonteDe')->andReturnNull();
    app()->instance(ComposicaoEssencial::class, (new ComposicaoEssencial($catalogo))->comDisponiveis($disponiveis ?? conhecerTodasAsChaves()));

    return app(ComposicaoConhecer::class);
}

function conhecerFederal(string $fonte): bool
{
    return str_starts_with($fonte, 'trf') || str_starts_with($fonte, 'pdpj_processos_trf');
}

it('a etapa principal é a da tabela, por tipo de pessoa', function (string $tipo) {
    expect(conhecerNoAr()->principal($tipo, false))->toEqualCanonicalizing(CONHECER_PRINCIPAL[$tipo]);
})->with(['PJ', 'PF']);

it('crédito só entra quando pedido', function () {
    $c = conhecerNoAr();

    expect($c->principal('PF', true))->toEqualCanonicalizing([...CONHECER_PRINCIPAL['PF'], 'credito_score_pf', 'renda_presumida'])
        ->and($c->principal('PJ', true))->toEqualCanonicalizing([...CONHECER_PRINCIPAL['PJ'], 'credito_score_pj']);
});

it('processos trazem tribunal estadual e federal da UF', function (string $uf, string $tipo) {
    $fontes = conhecerNoAr()->processos($uf, $tipo);
    $federais = array_filter($fontes, conhecerFederal(...));

    expect($federais)->not->toBeEmpty()
        ->and(array_diff($fontes, $federais))->not->toBeEmpty()
        ->and($fontes)->toBe(array_values(array_unique($fontes)));
})->with(['AP', 'SP'])->with(['PJ', 'PF']);

it('procura no Brasil todo, e o estado só põe os tribunais dele na frente', function (?string $uf) {
    $todos = conhecerNoAr()->processos(null, 'PF');
    $daUf = conhecerNoAr()->processos($uf, 'PF');

    expect($daUf)->toEqualCanonicalizing($todos)
        ->and(array_unique(array_filter(array_map(ComposicaoConhecer::tribunal(...), $todos))))->toContain('tjsp', 'tjmg', 'tjac', 'trf1')
        ->and(array_filter($todos, fn (string $f) => ComposicaoConhecer::tribunal($f) === null))->toBe([])
        ->and(ComposicaoConhecer::tribunal($daUf[0]))->toBe($uf === 'MG' ? 'tjmg' : ComposicaoConhecer::tribunal($todos[0]));
})->with([null, '', 'XX', 'MG']);

it('divide os tribunais em dois lotes sem perder nenhum nem pôr o mesmo sistema nos dois', function () {
    $c = conhecerNoAr();
    $todos = $c->processos('SP', 'PJ');
    $lotes = $c->dividir($todos);
    $sistemas = array_map(fn (array $l) => array_unique(array_map(fn (string $f) => app(App\Services\Consultas\FonteRegistry::class)->get($f)?->provider() ?? $f, $l)), $lotes);

    expect($lotes)->toHaveCount(2)->and(array_merge(...$lotes))->toEqualCanonicalizing($todos)
        ->and(array_intersect($sistemas[0], $sistemas[1]))->toBe([])
        ->and($c->dividir([]))->toBe([])->and($c->dividir(['tjsp_esaj_primeiro_grau']))->toBe([['tjsp_esaj_primeiro_grau']]);
});

it('diz o que a busca não alcança em palavras de cliente', function () {
    $c = conhecerNoAr();
    $fora = $c->foraDoAlcance($c->processos(null, 'PJ'), 'PJ', 0);

    expect($fora)->not->toBeEmpty()->and(implode(' ', $fora))->toContain('Só pesquisam pelo número do processo')->not->toContain('homologad', '—');
});

it('fonte indisponível sai da lista e entra em indisponiveis', function () {
    $c = conhecerNoAr(array_values(array_diff(conhecerTodasAsChaves(), ['cndt', 'renda_presumida'])));

    expect($c->principal('PF', true))->not->toContain('cndt', 'renda_presumida')->toContain('credito_score_pf')
        ->and($c->indisponiveis())->toEqualCanonicalizing(['cndt', 'renda_presumida']);
});

it('todas soma principal, processos e a base local, sem certidão além da CNDT', function (string $tipo, array $local) {
    $c = conhecerNoAr();
    $todas = $c->todas($tipo, true);

    expect($todas)->toEqualCanonicalizing([...$c->principal($tipo, true), ...$c->processos('SP', $tipo), ...$local])
        ->and(array_values(array_filter($todas, fn (string $f) => str_starts_with($f, 'certidao') || str_starts_with($f, 'cnd'))))
        ->toBe(['cndt'])
        ->and($todas)->toContain(...$local);
})->with([
    'empresa' => ['PJ', ['ue_sancoes', 'uk_sancoes']],
    'pessoa' => ['PF', ['pep_cgu', 'ue_sancoes', 'uk_sancoes']],
]);

const CONHECER_PARTES = [
    'participacao_societaria' => 'vinculos',
    'pgfn_devedores' => 'dividas', 'cadin_nacional' => 'dividas', 'credito_score_pf' => 'dividas',
    'credito_score_pj' => 'dividas', 'renda_presumida' => 'dividas',
    'tcu_cnp' => 'processos',
    'cndt' => 'trabalhista',
    'ceis' => 'integridade', 'cnep' => 'integridade', 'cepim' => 'integridade', 'leniencia' => 'integridade',
    'improbidade' => 'integridade', 'ceaf' => 'integridade', 'tcu_cni_inidoneo' => 'integridade',
    'tcu_cni_inabilitado' => 'integridade', 'tcu_contas_irregulares' => 'integridade', 'sit_trabalho_escravo' => 'integridade',
    'ofac_sancoes' => 'integridade', 'onu_sancoes' => 'integridade', 'icij_offshore_leaks' => 'integridade',
    'pep_cgu' => 'integridade', 'ue_sancoes' => 'integridade', 'uk_sancoes' => 'integridade',
];

it('cada fonte do relatório, nos 27 estados, cai na parte certa', function (string $tipo, bool $credito) {
    $c = conhecerNoAr();

    foreach (ComposicaoEssencial::UFS as $uf) {
        $processos = array_fill_keys($c->processos($uf, $tipo), 'processos');
        foreach ($c->todas($tipo, $uf, $credito) as $chave) {
            expect([$chave, $c->parteDe($chave)])->toBe([$chave, CONHECER_PARTES[$chave] ?? $processos[$chave] ?? null]);
        }
    }
})->with(['PJ', 'PF'])->with([false, true]);

it('a identificação cai em identidade', function (string $chave) {
    expect(conhecerNoAr()->parteDe($chave))->toBe('identidade');
})->with(['cadastro', 'cadastro_pf', 'investigativa_cpf', 'busca_cpf_por_nome']);

it('fonte sem parte definida não vira identidade em silêncio', function (string $chave) {
    conhecerNoAr()->parteDe($chave);
})->with(['fonte_inventada', 'protestos', 'cnd_federal'])->throws(InvalidArgumentException::class);

it('lista não carregada não vira nada consta', function () {
    $busca = Mockery::mock(BuscaListasPublicas::class)->makePartial();
    $busca->shouldReceive('disponivel')->andReturnFalse();
    app()->instance(BuscaListasPublicas::class, $busca);
    $dados = app(ListasConhecer::class)->doAlvo('PF', '00099124300', 'Aarão Fictício Neto');

    foreach (['pep_cgu', 'ue_sancoes', 'uk_sancoes'] as $chave) {
        expect($dados)->not->toHaveKey($chave)
            ->and(app(LeitorResultados::class)->situacao($dados, $chave))->toBe(LeitorResultados::NAO_RESPONDEU);
    }
    expect(app(ListasConhecer::class)->dosSocios([['nome' => 'Aarão Fictício Neto', 'mascara' => '***991243**']]))
        ->toBe(['achados' => [], 'sem_resposta' => ['pep', 'ofac', 'onu', 'ue', 'uk'], 'nao_procurados' => []]);
});

it('lista que falha não vira nada consta', function () {
    $busca = Mockery::mock(BuscaListasPublicas::class);
    $busca->shouldReceive('disponivel')->andThrow(new RuntimeException('conexão recusada'));
    $busca->shouldReceive('versao')->andThrow(new RuntimeException('conexão recusada'));
    app()->instance(BuscaListasPublicas::class, $busca);
    $listas = app(ListasConhecer::class);

    expect(app(LeitorResultados::class)->situacao($listas->doAlvo('PJ', '00000000000191', 'Empresa Imaginaria'), 'ue_sancoes'))
        ->toBe(LeitorResultados::NAO_RESPONDEU)
        ->and($listas->versoes())->toBe(array_fill_keys(['ofac', 'onu', 'icij', 'mte_escravo', 'pep', 'ue', 'uk'], null));
});

it('erro na consulta não para as outras listas nem joga fora o que já achou', function () {
    Exceptions::fake();
    $busca = Mockery::mock(BuscaListasPublicas::class)->makePartial();
    $busca->shouldReceive('disponivel')->andReturnTrue();
    $busca->shouldReceive('versao')->andReturn('2026-12-01');
    $busca->shouldReceive('porCpfMascarado')->andReturn([]);
    $busca->shouldReceive('porNome')->andReturnUsing(function (string $lista, string $nome) {
        if ($lista === 'ofac' && $nome === 'Segundo Inventado') {
            throw new RuntimeException('consulta cancelada');
        }

        return in_array($lista, ['ofac', 'uk'], true) ? [['score' => 90, 'nome_casado' => $nome, 'dados' => ['name' => $nome]]] : [];
    });
    app()->instance(BuscaListasPublicas::class, $busca);

    $r = app(ListasConhecer::class)->dosSocios([
        ['nome' => 'Primeiro Inventado', 'mascara' => '***111111**'],
        ['nome' => 'Segundo Inventado', 'mascara' => '***222222**'],
    ]);

    expect(array_map(fn (array $a) => [$a['nome'], $a['lista']], $r['achados']))->toBe([
        ['Primeiro Inventado', 'ofac'], ['Primeiro Inventado', 'uk'], ['Segundo Inventado', 'uk'],
    ])->and($r['sem_resposta'])->toBe(['ofac'])
        ->and($r['nao_procurados'])->toBe([]);
    Exceptions::assertReported(RuntimeException::class);
});

it('a exclusão diz qual dado falta', function (string $documento, string $nome, array $campos) {
    $busca = Mockery::mock(BuscaListasPublicas::class)->makePartial();
    $busca->shouldReceive('disponivel')->andReturnFalse();
    app()->instance(BuscaListasPublicas::class, $busca);

    expect(app(ListasConhecer::class)->doAlvo('PF', $documento, $nome)['_fontes_excluidas']['pep_cgu']['campos'])->toBe($campos);
})->with([
    'sem nome' => ['00099124300', '', ['nome']],
    'sem CPF' => ['', 'Aarão Fictício Neto', ['cpf']],
    'sem os dois' => ['', '', ['cpf', 'nome']],
]);

it('sem nome não consulta as listas e sai como não consultada', function (string $nome) {
    $busca = Mockery::mock(BuscaListasPublicas::class);
    $busca->shouldNotReceive('disponivel', 'porNome', 'porCpfMascarado');
    app()->instance(BuscaListasPublicas::class, $busca);
    $dados = app(ListasConhecer::class)->doAlvo('PF', '00099124300', $nome);

    foreach (['pep_cgu', 'ue_sancoes', 'uk_sancoes'] as $chave) {
        expect(app(LeitorResultados::class)->situacao($dados, $chave))->toBe(LeitorResultados::NAO_CONSULTADA)
            ->and($dados['_fontes_excluidas'][$chave]['detalhe'])->toContain('obrigatório');
    }
})->with(['vazio' => [''], 'só partículas' => ['de da']]);

it('a promessa de cobertura do Conhecer usa a composição dele', function () {
    conhecerNoAr();
    $blocos = app(CoberturaRelatorio::class)->planejar('essencial', 'PJ', ['SP'], 'SP', '00000000000191',
        ['modelo' => 'conhecer', 'relacao' => 'cliente', 'credito' => true])['blocos'];
    $fontes = array_merge(...array_column($blocos, 'fontes'));

    // Sem identificação (fora da cobertura) e sem a base local, que não entra nos lotes.
    expect($fontes)->toEqualCanonicalizing([...app(ComposicaoConhecer::class)->principal('PJ', true),
        ...app(ComposicaoConhecer::class)->processos('SP', 'PJ')])
        ->not->toContain('cnd_federal', 'certidao_tjsp_civel', 'protestos', 'ue_sancoes');
});

it('o piso do preço conta a busca por nome e os processos do Brasil todo', function () {
    // No teste a busca por nome custa zero: um valor fixo mostra que ela entra na conta.
    config()->set('advocacia.custo_proprio.busca_cpf_por_nome', 0.5);
    $c = conhecerNoAr();
    $user = App\Models\User::factory()->create();
    $fontes = array_merge(['investigativa_cpf', 'participacao_societaria', 'cadastro_pf', 'busca_cpf_por_nome'], $c->principal('PF', false), $c->processos(null, 'PF'));

    expect(app(PrecoConhecer::class)->precificar($user, 'PF', false))->toMatchArray(['total' => 39.0, 'custo_estimado' => CustoRelatorio::somar($fontes)]);
});
