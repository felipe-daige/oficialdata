<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Consultas\FonteRegistry;
use App\Services\Relatorios\ComposicaoEssencial;
use App\Services\Relatorios\ComposicaoImovel;
use App\Services\Relatorios\ComposicaoInquilino;
use App\Support\Planos\EscadaPlanos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

// Arquivo à parte: as composições leem o banco do app, e o `ListasPepUeUkTest` não pode usar
// RefreshDatabase (a conexão `rfb` não enxerga a transação da `pgsql`).
uses(RefreshDatabase::class);

it('as três ficam fora da venda, da API e dos relatórios', function (string $chave, string $lista) {
    Cache::put("listas-publicas:disponivel:{$lista}", true, 60);          // como se a lista estivesse no ar

    expect(app(FonteRegistry::class)->get($chave))->not->toBeNull()
        ->and(app(FonteRegistry::class)->get($chave)->pronta())->toBeFalse()
        ->and(app(CatalogoFontesAvulsas::class)->chavesDisponiveis())->not->toContain($chave)
        ->and(EscadaPlanos::ordinaria($chave))->toBeFalse()
        ->and(collect(config('advocacia.grupos'))->pluck('fontes')->flatten()->all())->not->toContain($chave)
        ->and(collect(config('advocacia.perguntas_compostas'))->pluck('fontes')->flatten()->all())->not->toContain($chave)
        ->and(json_encode(config('relatorios')))->not->toContain($chave)
        ->and(array_map(fn ($spec) => $spec->chaveFonte(), app(CatalogoApisProprias::class)->todas()))->not->toContain($chave);

    foreach (['PF', 'PJ'] as $pessoa) {
        foreach (['essencial', 'completo'] as $tipo) {
            expect(app(ComposicaoEssencial::class)->todasDoPedido($pessoa, 'SP', ['SP'], $tipo))
                ->not->toBeEmpty()->not->toContain($chave);
        }
        expect(app(ComposicaoInquilino::class)->todasDoPedido($pessoa, ['SP']))->not->toContain($chave)
            ->and(app(ComposicaoImovel::class)->todasDoPedido([['tipo_pessoa' => $pessoa]], 'SP', true))->not->toContain($chave);
    }
})->with([['pep_cgu', 'pep'], ['ue_sancoes', 'ue'], ['uk_sancoes', 'uk']]);
