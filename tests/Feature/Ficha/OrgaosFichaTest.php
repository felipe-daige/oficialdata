<?php

use App\Services\Ficha\PedidoFichaService;
use App\Support\Ficha\DocumentosFicha;
use App\Support\Ficha\OrgaosFicha;

it('dá logo a todo documento à venda e a toda ficha, com arquivo que existe', function () {
    foreach (DocumentosFicha::produtos() as $produto) {
        $slug = substr($produto, strlen(DocumentosFicha::PREFIXO));
        expect(OrgaosFicha::doDocumento($slug))->not->toBeEmpty("{$slug} sem logo")
            ->and(OrgaosFicha::emissor($slug))->not->toBeNull();
    }
    foreach (array_keys(PedidoFichaService::PRODUTOS) as $ficha) {
        expect(OrgaosFicha::daFicha($ficha))->not->toBeEmpty("{$ficha} sem logo");
    }
    // Toda marca escrita no mapa existe no config e tem arquivo: nenhuma some em silêncio.
    $marcas = array_unique(array_merge(...array_values(OrgaosFicha::DOCUMENTOS), ...array_values(OrgaosFicha::FICHAS)));
    foreach ($marcas as $marca) {
        expect(OrgaosFicha::logos([$marca]))->toHaveCount(1, "marca {$marca} sem arquivo");
    }
});

it('usa a marca da fonte no admin e as iniciais quando ela não tem marca', function () {
    expect(OrgaosFicha::daFonte('cnd_federal', 'CND Federal')['src'])->toContain('receita-federal')
        ->and(OrgaosFicha::daFonte('fonte_sem_marca_teste', 'CND Municipal'))->toMatchArray(['src' => null, 'iniciais' => 'CM'])
        ->and(OrgaosFicha::emissor('matricula'))->toBe('Cartório de imóveis (ONR)')
        ->and(OrgaosFicha::emissor('certidao-civel-tj'))->toBe('Tribunal de Justiça do estado');
});
