<?php

use App\Console\Commands\EgressoTabelaCommand;
use App\Support\Egresso\Egresso;
use Symfony\Component\Finder\Finder;

it('ninguém em app/ monta proxy fora do App\Support\Egresso', function () {
    // Proibido MONTAR saída ou LER config de proxy fora da peça. Aplicar uma URL que veio dela
    // (`withOptions(['proxy' => $saida->url()])`) é permitido.
    $proibidos = ['ProxyResidencial::url(', 'ProxyResidencial::campos(', "config('rpa.proxy')", "config('rpa.proxy.",
        "config('rpa.proxy_residencial", "config('rpa.proxy_mobile", "config('rpa.proxy_isp", "(array) config('rpa.proxy"];
    $infratores = [];

    foreach ((new Finder)->files()->in(app_path())->name('*.php') as $arquivo) {
        $caminho = $arquivo->getRelativePathname();
        if (str_starts_with($caminho, 'Support/Egresso/') || $caminho === 'Support/ProxyResidencial.php') {
            continue;
        }
        foreach ($proibidos as $trecho) {
            if (str_contains($arquivo->getContents(), $trecho)) {
                $infratores[] = "{$caminho}: {$trecho}";
            }
        }
    }

    expect($infratores)->toBe([]);
});

/** O contexto do baseline de produção (2026-09-28): a §1.1 descreve PRODUÇÃO, não o .env de teste. */
function arqContextoProducao(): void
{
    config()->set('rpa.proxy_residencial', ['ativo' => true, 'host' => 'geo.iproyal.com', 'porta' => 12321, 'usuario' => 'u', 'senha' => 's', 'tipo' => 'http', 'pais' => 'country-br', 'sessao_ttl' => 'lifetime-30m']);
    config()->set('rpa.proxy', ['ativo' => false, 'host' => '147.15.13.82', 'porta' => 44311, 'usuario' => 'o', 'senha' => 'p', 'tipo' => 'http']);
    config()->set('rpa.proxy_isp', ['ativo' => true, 'host' => '85.120.13.46', 'porta' => 12323, 'usuario' => 'i', 'senha' => 'j', 'tipo' => 'http']);
    config()->set('rpa.cndt.via_proxy_residencial', true);
    config()->set('consultas.providers.tjrj_certidoes.via_proxy', false);
    config()->set('egresso.sobrepor', '');
}

it('a §1.1 é a saída de egresso:tabela --markdown', function () {
    arqContextoProducao();
    $doc = file_get_contents(base_path('docs/plataforma/egresso-e-proxies.md'));
    preg_match('/<!-- egresso:tabela -->\n(.*?)\n<!-- \/egresso:tabela -->/s', $doc, $m);

    expect($m[1] ?? null)->toBe(EgressoTabelaCommand::markdown(Egresso::tabela()));
})->skip(fn () => ! is_file(base_path('docs/plataforma/egresso-e-proxies.md')), 'docs/ não montado');

it('crf_fgts declarado ISP bate com o compose', function () {
    $compose = file_get_contents(base_path('docker-compose.yml'));

    expect($compose)->toContain('RPA_CRF_PROXY_SERVIDOR: ${RPA_PROXY_ISP_HOST');
})->skip(fn () => ! is_file(base_path('docker-compose.yml')), 'compose não montado');
