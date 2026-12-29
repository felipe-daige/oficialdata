<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte;
use App\Services\Consultas\Pdpj\PdpjTransporte;
use App\Services\Consultas\Providers\PdpjProvider;
use App\Services\Monitoramento\ComposicaoVarreduraJudicial;

/*
 * PDPJ separado por grau na vitrine (Felipe, 01/12/2026: consultas sempre separadas em 1º e 2º grau,
 * cada uma cobrada). Os 8 tribunais de card com dois graus (TJES, TJPI, TJRS, TJAM, TJPR e os três
 * TJMs) ganham as variantes `_g1`/`_g2`, que já existiam para as reservas. STJ e TSE ficam como estão
 * (grau 3). A busca nacional continua com a combinada: o tribunal responde os dois graus numa chamada
 * e o preço da busca é fixo, separar ali só dobraria a carga no CNJ.
 */

const PDPJ_VITRINE_POR_GRAU = ['tjes', 'tjpi', 'tjrs', 'tjam', 'tjpr', 'tjmsp', 'tjmmg', 'tjmrs'];

if (! function_exists('pdpjGrauTransporte')) {
    function pdpjGrauTransporte(array $respostas, bool $vivo = true): object
    {
        $falso = new class($respostas, $vivo) extends PdpjTransporte
        {
            public array $chamadas = [];

            public function __construct(private array $respostas, private bool $vivo) {}

            public function disponivel(): bool
            {
                return $this->vivo;
            }

            public function sessaoValida(): bool
            {
                return $this->vivo;
            }

            public function buscar(string $documento, string $jtr, ?string $searchAfter = null): ?array
            {
                $this->chamadas[] = [$documento, $jtr, $searchAfter];

                return array_shift($this->respostas);
            }
        };
        app()->instance(PdpjTransporte::class, $falso);

        return $falso;
    }
}

if (! function_exists('pdpjGrauItem')) {
    function pdpjGrauItem(int $i, array $graus, string $sigla = 'TJES'): array
    {
        return [
            'numeroProcesso' => sprintf('5%06d-11.2025.8.08.0024', $i), 'nivelSigilo' => 0, 'siglaTribunal' => $sigla,
            'tramitacoes' => array_map(fn (int $g) => [
                'ativo' => true, 'nivelSigilo' => 0, 'tribunal' => ['sigla' => $sigla],
                'grau' => ['sigla' => 'G'.$g, 'nome' => "{$g}º grau", 'numero' => $g],
                'classe' => [['codigo' => 7, 'descricao' => 'PROCEDIMENTO COMUM CÍVEL']],
                'orgaoJulgador' => ['id' => $g, 'nome' => "Órgão do {$g}º grau"],
                'ultimoMovimento' => ['dataHora' => '2026-11-10T12:00:00.000', 'descricao' => 'Juntada de Petição'],
                'partes' => [['polo' => 'PASSIVO', 'tipoParte' => 'RÉU', 'nome' => 'EMPRESA ALVO LTDA', 'sigilosa' => false,
                    'documentosPrincipais' => [['numero' => '63112970000107', 'tipo' => 'CNPJ']], 'representantes' => []]],
            ], $graus),
        ];
    }
}

beforeEach(function () {
    config(['consultas.providers.pdpj.habilitado' => true]);
});

it('os 8 tribunais de card com dois graus têm uma fonte por grau; STJ e TSE não', function () {
    $registro = app(FonteRegistry::class);

    expect(PdpjProcessosFonte::VITRINE_POR_GRAU)->toBe(PDPJ_VITRINE_POR_GRAU);

    foreach (PDPJ_VITRINE_POR_GRAU as $s) {
        foreach ([1, 2] as $g) {
            $f = $registro->get("pdpj_processos_{$s}_g{$g}");
            expect($f)->toBeInstanceOf(PdpjProcessosFonte::class)
                ->and($f->reserva())->toBeFalse()
                ->and($f->grausAtendidos())->toBe([$g])
                ->and($f->slug())->toBe("pdpj/processos/{$s}/g{$g}");
        }
    }

    expect($registro->get('pdpj_processos_stj_g1'))->toBeNull()
        ->and($registro->get('pdpj_processos_tse_g1'))->toBeNull()
        // As reservas por grau seguem reservas.
        ->and($registro->get('pdpj_processos_trf5_g1')->reserva())->toBeTrue();
});

it('a consulta de um grau da vitrine traz todos os processos do grau que a varredura achou', function () {
    $pagina1 = array_map(fn (int $i) => pdpjGrauItem($i, $i % 3 === 0 ? [2] : [1, 2]), range(1, 100));
    $pagina2 = array_map(fn (int $i) => pdpjGrauItem($i, [1]), range(101, 160));
    $t = pdpjGrauTransporte([
        ['http' => 200, 'corpo' => ['total' => 160, 'searchAfter' => ['1', '2'], 'content' => $pagina1]],
        ['http' => 200, 'corpo' => ['total' => 160, 'content' => $pagina2]],
    ]);

    $r = app(PdpjProvider::class)->consultar('pdpj/processos/tjes/g1', ['documento' => '63112970000107']);
    $d = $r->raw['data'][0];

    // 67 da página 1 (os que têm 1º grau) + 60 da página 2: as 127 vêm na resposta, não só 100.
    expect($r->status)->toBe('sucesso')
        ->and(count($t->chamadas))->toBe(2)
        ->and($d['processos'])->toHaveCount(127)
        ->and($d['total_encontrado'])->toBe(127)
        ->and(array_unique(array_merge(...array_column($d['processos'], 'graus'))))->toBe([1]);
});

it('a reserva por grau continua mostrando as 100 primeiras e contando todas', function () {
    $pagina1 = array_map(fn (int $i) => pdpjGrauItem($i, [1], 'TRF5'), range(1, 100));
    $pagina2 = array_map(fn (int $i) => pdpjGrauItem($i, [1], 'TRF5'), range(101, 130));
    pdpjGrauTransporte([
        ['http' => 200, 'corpo' => ['total' => 130, 'searchAfter' => ['1', '2'], 'content' => $pagina1]],
        ['http' => 200, 'corpo' => ['total' => 130, 'content' => $pagina2]],
    ]);

    $d = app(PdpjProvider::class)->consultar('pdpj/processos/trf5/g1', ['documento' => '63112970000107'])->raw['data'][0];

    expect($d['processos'])->toHaveCount(100)->and($d['total_encontrado'])->toBe(130);
});

it('a varredura cortada fica marcada no bloco, sem mexer no que os outros produtos leem', function (string $chave) {
    $fonte = app(FonteRegistry::class)->get($chave);
    $bloco = fn (bool $cortada) => $fonte->normalizar(['data' => [['processos' => [['processo' => '5000001-11.2025.8.08.0024', 'numero_processo' => '5000001-11.2025.8.08.0024']],
        'total_encontrado' => 1, 'pagina_atual' => 1, 'paginas' => 1, 'relacao_parcial' => $cortada]]], 'sucesso')[$chave];

    $cortado = $bloco(true);
    expect($bloco(false))->not->toHaveKey('varredura_cortada')
        ->and($cortado['varredura_cortada'])->toBeTrue()
        ->and($cortado['relacao_parcial'])->toBeFalse();

    // A tela mostra o mesmo com ou sem a chave nova.
    $tela = fn (array $b) => app(\App\Services\Consultas\ResultadoDetalhePresenter::class)->blocos(new \App\Models\ConsultaResultado(['resultado_dados' => [$chave => $b]]));
    expect(json_encode($tela($cortado)))->toBe(json_encode($tela(array_diff_key($cortado, ['varredura_cortada' => 1]))));
})->with(['pdpj_processos_tjal_g1', 'pdpj_processos_tjes_g1']);

it('o card de um grau da vitrine diz que o outro grau é outra consulta, não a fonte própria', function () {
    pdpjGrauTransporte([['http' => 200, 'corpo' => ['total' => 1, 'content' => [pdpjGrauItem(1, [2], 'TJPR')]]]]);
    $r = app(PdpjProvider::class)->consultar('pdpj/processos/tjpr/g2', ['documento' => '63112970000107']);

    $bloco = app(FonteRegistry::class)->get('pdpj_processos_tjpr_g2')->normalizar($r->raw, $r->status)['pdpj_processos_tjpr_g2'];

    expect($bloco['mensagem'])->toContain('2º grau')->toContain('1º grau é outra consulta')->not->toContain('fonte própria');
});

it('está à venda por grau na vitrine, com nome, preço, esfera, órgão e UF', function () {
    $ufs = ['tjes' => 'ES', 'tjpi' => 'PI', 'tjrs' => 'RS', 'tjam' => 'AM', 'tjpr' => 'PR', 'tjmsp' => 'SP', 'tjmmg' => 'MG', 'tjmrs' => 'RS'];
    $vitrine = (array) config('advocacia.grupos.processual.fontes');

    foreach (PDPJ_VITRINE_POR_GRAU as $s) {
        expect($vitrine)->not->toContain("pdpj_processos_{$s}");

        foreach ([1, 2] as $g) {
            $chave = "pdpj_processos_{$s}_g{$g}";
            expect($vitrine)->toContain($chave)
                ->and(config('advocacia.fontes_publicas_liberadas'))->toContain($chave)
                ->and(config("advocacia.catalogo_fontes.{$chave}.uf_escopo"))->toBe([$ufs[$s]])
                ->and(config("advocacia.catalogo_fontes.{$chave}.descricao"))->toContain("{$g}º grau")
                ->and(config("advocacia.esferas.{$chave}"))->toBe('estadual')
                ->and(config("advocacia.precos_por_plano.{$chave}.essencial"))->toBe(0.60)
                ->and(config("consultas.fonte_nome.{$chave}"))->toContain("{$g}º grau")
                // TJMs: marca do CNJ, como as combinadas deles.
                ->and(config("orgaos.por_fonte.{$chave}"))->toBe(str_starts_with($s, 'tjm') && strlen($s) === 5 ? 'cnj' : $s);
        }
    }

    expect($vitrine)->toContain('pdpj_processos_stj', 'pdpj_processos_tse');
});

it('a busca nacional segue com a combinada, numa chamada por tribunal; as por grau explicam por quê', function () {
    foreach (PDPJ_VITRINE_POR_GRAU as $s) {
        expect(config("varredura_judicial.fontes.pdpj_processos_{$s}"))->toBeArray()
            ->and(config('advocacia.fontes_internas_busca_nacional'))->toContain("pdpj_processos_{$s}");

        foreach ([1, 2] as $g) {
            expect(config("varredura_judicial.fontes.pdpj_processos_{$s}_g{$g}"))->toBeNull()
                ->and(config("varredura_judicial.pendencias.pdpj_processos_{$s}_g{$g}"))->toContain('uma chamada');
        }
    }

    // TJMT: mesma regra (corrige o PR #114, que pôs as duas por grau na busca nacional).
    expect(config('varredura_judicial.fontes.tjmt_processos'))->toBeArray()
        ->and(config('advocacia.fontes_internas_busca_nacional'))->toContain('tjmt_processos')
        ->and(config('varredura_judicial.fontes.tjmt_processos_primeiro_grau'))->toBeNull()
        ->and(config('varredura_judicial.pendencias.tjmt_processos_segundo_grau'))->toContain('uma chamada');
});

it('a composição da busca nacional escolhe a combinada e deixa as por grau de fora', function () {
    pdpjGrauTransporte([]);
    $chaves = app(CatalogoFontesAvulsas::class)->chavesDisponiveis('PJ');

    expect($chaves)->toContain('pdpj_processos_tjes', 'tjmt_processos', 'pdpj_processos_tjes_g1');

    $fontes = app(ComposicaoVarreduraJudicial::class)->paraPessoa('PJ', 0)['fontes'];

    expect($fontes)->toContain('pdpj_processos_tjes', 'pdpj_processos_tjmsp', 'tjmt_processos')
        ->not->toContain('pdpj_processos_tjes_g1', 'pdpj_processos_tjes_g2', 'tjmt_processos_primeiro_grau', 'tjmt_processos_segundo_grau');
});
