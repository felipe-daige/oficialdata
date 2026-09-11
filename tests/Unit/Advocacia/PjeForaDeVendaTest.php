<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Monitoramento\TribunalRouter;

/**
 * PJe fora de venda — decisão do Felipe em 2026-09-11: "prefiro não vender do que vender algo
 * incompleto".
 *
 * A consulta pública do PJe exibe no máximo 30 processos por busca de documento — os mais antigos —
 * e a relação não é paginável (8 medições, 5 tribunais, INSS inclusive). Vender a pesquisa, a
 * vigilância da parte ou o monitoramento por esses tribunais é vender cobertura que a origem não
 * entrega.
 *
 * 🔴 A trava tem de valer nos TRÊS canais. `advocacia.fontes_em_manutencao` sozinha só barrava a
 * consulta avulsa: monitoramento e vigilância decidem pelo `TribunalRouter`, que olhava apenas o
 * `pronta()` — e o PJe continua `pronta`, de propósito, para o kit de conferência seguir rodando.
 */
function chavesPjeForaDeVenda(): array
{
    return ['tjmg_pje_processos', 'tjma_pje_processos', 'tjpe_pje_processos', 'trf1_pje_processos', 'trf6_pje_processos'];
}

test('as cinco fontes PJe estao em manutencao comercial', function () {
    foreach (chavesPjeForaDeVenda() as $chave) {
        expect(CatalogoFontesAvulsas::emManutencao($chave))->toBeTrue($chave);
    }
});

test('monitoramento por numero nao vende tribunal do PJe, e diz o motivo verdadeiro', function () {
    $router = app(TribunalRouter::class);

    // Números reais, lidos das próprias fontes em 2026-09-11 (TJMG, TJMA e TRF1).
    foreach (['4991852-26.1988.8.13.0024', '0853072-75.2021.8.10.0001', '0000284-04.1968.4.01.3900'] as $numero) {
        expect($router->cobre($numero))->toBeFalse($numero)
            // Não é "indisponível na origem": a origem responde. Quem decidiu não vender fomos nós.
            ->and($router->motivoNaoCobre($numero))->toContain('fora de venda');
    }
});

test('vigilancia da parte nao oferece tribunal do PJe', function () {
    $router = app(TribunalRouter::class);

    $vendaveis = array_map(fn ($f) => $f->chave(), $router->fontesVendaveis());
    $porDocumento = array_map(fn ($f) => $f->chave(), $router->fontesPorDocumento());
    $segmentos = array_column($router->coberturaPorDocumento(), 'segmento');

    foreach (chavesPjeForaDeVenda() as $chave) {
        expect($vendaveis)->not->toContain($chave)
            ->and($porDocumento)->not->toContain($chave);
    }

    // TJMG, TJMA, TJPE e TRF1 só têm o PJe: saem da vitrine da vigilância inteiros.
    expect($segmentos)->not->toContain('8.13')
        ->and($segmentos)->not->toContain('8.10')
        ->and($segmentos)->not->toContain('8.17')
        ->and($segmentos)->not->toContain('4.01');
});

/**
 * ⚠️ Consequência registrada, não decidida aqui: o TRF6 tem uma segunda fonte, o eproc, que já
 * estava à venda e não entrou na decisão. Sem o PJe, é ela que atende o TRF6 — e ela nunca rodou
 * em produção. Travar em teste é o que impede essa troca de passar despercebida.
 */
test('TRF6 segue atendido pelo eproc, que nao entrou na decisao', function () {
    expect(app(TribunalRouter::class)->fonteDoDestino('4.06', 1)?->chave())->toBe('trf6_eproc_processos');
});

/**
 * O card precisa DIZER o que falta. Sem `motivo_manutencao` ele cai no texto genérico e o cliente
 * lê "indisponível" sobre uma origem que responde — que é a mentira que esta decisão desfaz.
 */
test('o card de cada fonte PJe explica por que esta fora de venda', function () {
    foreach (chavesPjeForaDeVenda() as $chave) {
        $motivo = (string) config("advocacia.catalogo_fontes.{$chave}.motivo_manutencao");

        // ⚠️ Sem o `$chave` como 2º argumento: no Pest ele vira OUTRA agulha, não mensagem de falha.
        expect($motivo)->toContain('30 processos')
            ->and($motivo)->toContain('Fora de venda');
    }
});
