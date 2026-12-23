<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FonteRegistry;
use App\Services\Relatorios\ComposicaoBens;
use App\Services\Relatorios\ComposicaoEssencial;
use App\Services\Relatorios\ComposicaoImovel;
use App\Services\Relatorios\ComposicaoInquilino;
use App\Support\Ficha\ConsultasPessoaFicha;
use App\Support\Ficha\ProdutosFicha;

uses(Tests\TestCase::class);

/**
 * Catálogo em que toda fonte citada no config está no ar, com o filtro de CPF/CNPJ real: o teste
 * mede o que a composição pede, não o que está no ar hoje (fonte fora do ar sai "não consultada").
 */
function cpfCatalogoTudoNoAr(): CatalogoFontesAvulsas
{
    $chaves = ['protestos', 'registradores_matricula', 'registradores_certidao', 'pesquisa_previa_bens'];
    $config = config('relatorios');
    array_walk_recursive($config, function ($valor) use (&$chaves) {
        if (is_string($valor) && preg_match('/^[a-z][a-z0-9_]+$/', $valor)) {
            $chaves[] = $valor;
        }
    });

    return new class(app(FonteRegistry::class), array_values(array_unique($chaves))) extends CatalogoFontesAvulsas
    {
        public function __construct(FonteRegistry $registry, private array $todas)
        {
            parent::__construct($registry);
        }

        public function chavesDisponiveis(?string $tipoPessoa = null, ?int $userId = null): array
        {
            return $this->todas;
        }
    };
}

/**
 * Por ficha: os estados em que ela é vendida (como o SiteFichaController) e, por pessoa, o que a
 * composição real consulta para um tipo (PF/PJ) e um estado. A Ficha não manda o estado do
 * domicílio no Posso comprar? (PedidoFichaService::dadosR2), por isso ele fica de fora.
 */
function cpfComposicoes(): array
{
    $catalogo = cpfCatalogoTudoNoAr();
    // O CPF de cada fonte com ramo PF abre por env em produção (ADVOCACIA_FONTES_PF_LIBERADAS), que o
    // runner de teste zera: aqui todo ramo PF que existe no código conta como aberto.
    config(['advocacia.fontes_pf_liberadas' => $catalogo->chavesDisponiveis()]);
    app()->instance(CatalogoFontesAvulsas::class, $catalogo);
    $imovel = app(ComposicaoImovel::class);
    $essencial = app(ComposicaoEssencial::class);
    $inquilino = app(ComposicaoInquilino::class);
    $bens = app(ComposicaoBens::class);
    $plano = fn (array $mapa) => array_values(array_unique(array_merge([], ...array_values($mapa))));
    $todos = ComposicaoEssencial::UFS;
    $locacao = fn (string $t, string $uf) => $inquilino->todasDoPedido($t, [$uf]);

    return [
        'posso-comprar' => ['ufs' => $todos, 'grupos' => [
            'O vendedor' => fn ($t, $uf) => $plano($imovel->pessoa('compra', $t, $uf)),
            // Co-dono e cônjuge achados na matrícula: a mesma composição do vendedor, só na UF do imóvel.
            'Outros donos e o cônjuge que a matrícula mostrar, até 3' => fn ($t, $uf) => $plano($imovel->pessoa('compra', $t, $uf)),
            'Donos dos últimos 5 anos, até 2' => fn ($t, $uf) => $imovel->donoAnterior($t, $uf),
        ]],
        // Vendedor empresa só onde o kit o vende (`PedidoRelatorioImovel` recusa os outros): o SEC do TJMT
        // é só pessoa física, e MT não acende para CNPJ (20/12/2026).
        'kit-da-escritura' => ['ufs' => array_values(array_filter($todos, fn ($uf) => $imovel->escrituraAcesa($uf))),
            'ufs_pj' => array_values(array_filter($todos, fn ($uf) => $imovel->escrituraAcesa($uf, 'PJ'))), 'grupos' => [
                'Cada vendedor' => fn ($t, $uf) => $plano($imovel->pessoa('escritura', $t, $uf)),
                'Outros donos e o cônjuge que a matrícula mostrar, até 3' => fn ($t, $uf) => $plano($imovel->pessoa('escritura', $t, $uf)),
            ]],
        'posso-alugar' => ['ufs' => $todos, 'grupos' => [
            'O inquilino' => $locacao,
            'O fiador, se houver' => fn ($t, $uf) => [...$locacao($t, $uf), 'registradores_matricula'],
            'O cônjuge do fiador e os outros donos do imóvel dele, até 3' => fn ($t, $uf) => $plano($imovel->pessoa('compra', $t, $uf)),
        ]],
        'pronto-para-anunciar' => ['ufs' => $todos, 'grupos' => [
            'O dono' => fn ($t, $uf) => $plano($imovel->pessoa('anunciar', $t, $uf)),
            'Outros donos e o cônjuge que a matrícula mostrar, até 3' => fn ($t, $uf) => $plano($imovel->pessoa('anunciar', $t, $uf)),
        ]],
        'imoveis-da-pessoa' => ['ufs' => array_values(array_filter($todos, fn ($uf) => (float) config("rpa.onr.cobertura_por_uf.$uf.valor", 0) > 0)), 'grupos' => [
            'A pessoa' => fn ($t, $uf) => array_merge($essencial->identificacao($t), $plano($bens->patrimonio($t, [$uf]))),
        ]],
        'vigia-ate-a-escritura' => ['ufs' => array_values(array_filter($todos, fn ($uf) => $imovel->vigiaAcesa($uf))), 'grupos' => [
            'O vendedor, toda semana' => fn ($t, $uf) => $plano($imovel->pessoa('vigia', $t, $uf)),
            'Outros donos e o cônjuge que a matrícula mostrar, até 3, no começo e na véspera' => fn ($t, $uf) => $plano($imovel->pessoa('vigia', $t, $uf)),
        ]],
    ];
}

/** O elemento do item (chave, símbolo por estado ou lista de alternativas) está entre as chaves consultadas? */
function cpfTem(string|array $elemento, array $chaves, string $uf): bool
{
    foreach ((array) $elemento as $f) {
        $doEstado = match ($f) {
            // Com o mapa próprio do Vigia (20/12/2026), que só ele lê.
            'tj_processos' => [...(array) data_get(config('relatorios.tj'), "$uf.processos", []), ...(array) config("relatorios.imovel.vigia.processos.$uf", [])],
            // A cível do TJ da UF: a dos relatórios mais a que só o Kit da escritura soma (MT e DF, 20/12/2026).
            'tj_certidao_civel' => array_merge((array) data_get(config('relatorios.tj'), "$uf.certidoes.civel", []),
                (array) config("relatorios.imovel.escritura.civel.$uf", [])),
            'trf_processos' => [...(array) config("relatorios.trf_processos.$uf", []), ...(array) config("relatorios.imovel.vigia.trf_processos.$uf", [])],
            default => [$f],
        };
        if (array_intersect($doEstado, $chaves) !== []) {
            return true;
        }
    }

    return false;
}

it('toda ficha do catálogo declara o que confere no CPF/CNPJ, e nenhuma a mais', function () {
    expect(array_keys(ConsultasPessoaFicha::todas()))->toEqualCanonicalizing(array_column(ProdutosFicha::todos(), 'slug'));
});

it('cada item é o que a composição real consulta, e avisa quando não vale para todo tipo de pessoa ou estado', function () {
    $erros = [];
    foreach (cpfComposicoes() as $slug => $composicao) {
        ['ufs' => $ufs, 'grupos' => $grupos] = $composicao;
        $declarados = ConsultasPessoaFicha::de($slug);
        expect(array_column($declarados, 'quem'))->toBe(array_keys($grupos), "{$slug}: as pessoas da lista não são as da composição");
        foreach ($declarados as $g) {
            $consulta = [];
            foreach (['PF', 'PJ'] as $t) {
                foreach ($t === 'PJ' ? ($composicao['ufs_pj'] ?? $ufs) : $ufs as $uf) {
                    $consulta[$t][$uf] = $grupos[$g['quem']]($t, $uf);
                }
            }
            foreach ($g['itens'] as $item) {
                expect($item['fontes'])->not->toBeEmpty();
                foreach ($item['fontes'] as $elemento) {
                    $onde = "{$slug} / {$g['quem']} / \"{$item['texto']}\" / ".implode('|', (array) $elemento);
                    $tem = [];
                    foreach ($consulta as $t => $porUf) {
                        foreach ($porUf as $uf => $chaves) {
                            $tem[$t][$uf] = cpfTem($elemento, $chaves, $uf);
                        }
                    }
                    $tipos = array_keys(array_filter($tem, fn (array $u) => in_array(true, $u, true)));
                    if ($tipos === []) {
                        $erros[] = "{$onde}: a composição não consulta";

                        continue;
                    }
                    if ($tipos === ['PJ'] && ! str_contains($item['texto'], 'se for empresa')) {
                        $erros[] = "{$onde}: só empresa, falta \"se for empresa\"";
                    }
                    if ($tipos === ['PF'] && ! str_contains($item['texto'], 'se for pessoa física')) {
                        $erros[] = "{$onde}: só pessoa física, falta \"se for pessoa física\"";
                    }
                    $emParte = array_filter($tipos, fn (string $t) => in_array(false, $tem[$t], true));
                    if ($emParte !== [] && ! str_contains($item['texto'], 'nos estados atendidos')) {
                        $erros[] = "{$onde}: falta em parte dos estados vendidos, falta \"nos estados atendidos\"";
                    }
                }
            }
        }
    }

    expect($erros)->toBe([]);
});

it('donos anteriores e o anunciar conferem protestos com datas, nunca o resumo', function () {
    // Felipe, 13/12/2026: protesto só com datas (R$ 1,80 medido); o resumo saiu da Sollos em 11/11/2026.
    app()->instance(CatalogoFontesAvulsas::class, cpfCatalogoTudoNoAr());
    $composicao = app(ComposicaoImovel::class);
    expect($composicao->donoAnterior('PF', 'MG'))->toContain('protestos')->not->toContain('protestos_resumo');
    expect(json_encode(ConsultasPessoaFicha::todas()))->not->toContain('protestos_resumo');

    $itens = fn (string $slug, string $quem) => array_merge(...array_map(fn (array $i) => (array) $i['fontes'],
        collect(ConsultasPessoaFicha::de($slug))->firstWhere('quem', $quem)['itens']));
    expect($itens('posso-comprar', 'Donos dos últimos 5 anos, até 2'))->toContain('protestos')
        ->and($itens('pronto-para-anunciar', 'O dono'))->toContain('protestos');
});

it('o Posso comprar? não promete o estado do domicílio, que o pedido da Ficha não pergunta', function () {
    expect(json_encode(ConsultasPessoaFicha::de('posso-comprar'), JSON_UNESCAPED_UNICODE))->not->toContain('domicílio');
});

it('sem travessão e slug desconhecido devolve vazio', function () {
    expect(json_encode(ConsultasPessoaFicha::todas(), JSON_UNESCAPED_UNICODE))->not->toContain('—')
        ->and(ConsultasPessoaFicha::NOTA)->not->toContain('—')
        ->and(ConsultasPessoaFicha::de('leilao'))->toBe([]);
});
