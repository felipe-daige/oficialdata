<?php

use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Modo;
use App\Services\Rpa\SessaoEprocGovbr;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
 * Linhas da API por tribunal que vendem o CAMINHO PRÓPRIO (`certidao_tjms_direta`,
 * `certidao_tjsp_civel_direta`, `certidao_trf6_civel_direta`...). A chave direta não tem card, então
 * não está em `chavesDisponiveis()`, e a matriz devolvia `602` "indisponível no momento" em toda
 * chamada: achado em 24/11/2026, com 9 dessas APIs abertas e nenhuma chamada de cliente ainda.
 * Vale a chave comercial à venda, mais o `pronta()` e a pausa da própria direta.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'consultas.saude.ativo' => false,
        'consultas.fontes_pausadas' => [],
        'consultas.infosimples_ativo' => true,
        'consultas.providers.infosimples.token' => 'x',
        'advocacia.email_solicitante' => 'certidoes@exemplo.test',
        'consultas.providers.eproc_certidoes.protocolo_direto' => true,
        'consultas.providers.eproc_certidoes.portais.tjms' => 'https://certidoes.tjms.jus.br',
    ]);
    SessaoEprocGovbr::registrarViva('tjms', now()->addHours(2)->toIso8601String());
});

function alvoMatrizTjms(): array
{
    return ['documento' => '63112970000107', 'cnpj' => '63112970000107', 'tipo_pessoa' => 'PJ',
        'razao_social' => 'F. D. D. SERVICOS LTDA', 'uf' => 'MS', 'municipio' => 'Dourados'];
}

function rodaNaMatriz(string $chave): array
{
    $matriz = app(AplicabilidadeMatriz::class)->montar([$chave], [alvoMatrizTjms()], Modo::EXECUCAO);

    return [in_array($chave, $matriz->fontesDe(alvoMatrizTjms()), true), (string) ($matriz->exclusoesDe(alvoMatrizTjms())[$chave]['detalhe'] ?? '')];
}

it('a chave do caminho próprio roda quando a comercial está à venda e a direta, pronta', function () {
    expect(app(App\Services\Advocacia\CatalogoFontesAvulsas::class)->chavesDisponiveis())->toContain('certidao_tjms')
        ->not->toContain('certidao_tjms_direta');

    [$roda, $motivo] = rodaNaMatriz('certidao_tjms_direta');

    expect($roda)->toBeTrue($motivo);
});

it('a direta pausada, em manutenção ou sem a comercial à venda não roda', function (array $cfg) {
    config($cfg);
    [$roda, $motivo] = rodaNaMatriz('certidao_tjms_direta');

    expect($roda)->toBeFalse()->and($motivo)->toContain('indisponível');
})->with([
    'direta pausada' => [['consultas.fontes_pausadas' => ['certidao_tjms_direta']]],
    'direta em manutenção' => [['advocacia.fontes_em_manutencao' => ['certidao_tjms_direta']]],
    'comercial em manutenção' => [['advocacia.fontes_em_manutencao' => ['certidao_tjms']]],
    'direta sem liberação' => [['advocacia.fontes_publicas_liberadas' => ['certidao_tjms']]],
]);

it('chave que não é caminho direto de ninguém segue exigindo o catálogo', function () {
    [$roda] = rodaNaMatriz('certidao_tjms_civel_eproc_direta');

    expect($roda)->toBeFalse();
});
