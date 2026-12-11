<?php

use App\Services\Ficha\PedidoFichaService;
use App\Services\Relatorios\ComposicaoImovel;
use App\Support\Ficha\ConsultasPessoaFicha;
use App\Support\Ficha\ProdutosFicha;

uses(Tests\TestCase::class);

/** Tudo o que a composição da ficha pode consultar, lido do config, numa UF com TJ e TRF por documento (MG). */
function fontesDaFicha(string $slug): array
{
    $c = fn (string $k) => (array) config($k, []);
    $uf = 'MG';
    $simb = array_keys(array_filter([
        'tj_processos' => $c("relatorios.tj.$uf.processos") !== [],
        'tj_certidao_civel' => ($c("relatorios.tj.$uf.certidoes")['civel'] ?? []) !== [],
        'trf_processos' => $c("relatorios.trf_processos.$uf") !== [],
    ]));
    $ambos = fn (string $k) => array_merge($c("$k.PF"), $c("$k.PJ"));

    return array_merge($simb, match (PedidoFichaService::PRODUTOS[$slug]) {
        'compra' => array_merge($ambos('relatorios.composicao.federais'), $ambos('relatorios.composicao.estaduais'),
            $ambos('relatorios.composicao.dividas'), $ambos('relatorios.composicao.sancoes'), $c('relatorios.composicao.protestos'),
            $ambos('relatorios.imovel.vendedor_extras'), ['protestos_resumo']),
        'anunciar' => ['protestos_resumo'],
        'escritura' => array_merge(ComposicaoImovel::ESCRITURA_VENDEDOR, ['cnd_federal']),
        'vigia' => ['protestos'],
        'locacao' => array_merge($ambos('relatorios.inquilino.composicao.identificacao'), $ambos('relatorios.inquilino.composicao.credito'),
            $c('relatorios.inquilino.composicao.dividas'), $ambos('relatorios.inquilino.composicao.trabalhista'),
            $c('relatorios.composicao.protestos'), ['registradores_matricula']),
        'bens' => array_merge($c('relatorios.bens.fontes'), ['pesquisa_previa_bens']),
    });
}

it('toda ficha do catálogo declara o que confere no CPF/CNPJ, e nenhuma a mais', function () {
    expect(array_keys(ConsultasPessoaFicha::todas()))->toEqualCanonicalizing(array_column(ProdutosFicha::todos(), 'slug'));
});

it('cada item promete só fonte que a composição da ficha consulta', function () {
    foreach (ConsultasPessoaFicha::todas() as $slug => $grupos) {
        $pode = fontesDaFicha($slug);
        foreach ($grupos as $g) {
            expect($g['quem'])->not->toBe('')->and($g['itens'])->not->toBeEmpty();
            foreach ($g['itens'] as $item) {
                expect($item['fontes'])->not->toBeEmpty();
                foreach ($item['fontes'] as $f) {
                    expect(in_array($f, $pode, true))->toBeTrue("{$slug}: \"{$item['texto']}\" promete {$f}");
                }
            }
        }
    }
});

it('todo item com processo na Justiça Federal diz "nos estados atendidos"', function () {
    foreach (ConsultasPessoaFicha::todas() as $grupos) {
        foreach (array_merge(...array_column($grupos, 'itens')) as $item) {
            if (in_array('trf_processos', $item['fontes'], true)) {
                expect($item['texto'])->toContain('nos estados atendidos');
            }
        }
    }
});

it('CND Federal do kit avisa que é só para empresa', function () {
    $itens = array_merge(...array_column(ConsultasPessoaFicha::de('kit-da-escritura'), 'itens'));
    $cnd = array_values(array_filter($itens, fn ($i) => in_array('cnd_federal', $i['fontes'], true)));

    expect($cnd)->toHaveCount(1)->and($cnd[0]['texto'])->toContain('se for empresa');
});

it('sem travessão e slug desconhecido devolve vazio', function () {
    expect(json_encode(ConsultasPessoaFicha::todas(), JSON_UNESCAPED_UNICODE))->not->toContain('—')
        ->and(ConsultasPessoaFicha::NOTA)->not->toContain('—')
        ->and(ConsultasPessoaFicha::de('leilao'))->toBe([]);
});
