<?php

use App\Services\Consultas\ComprovanteArquivador;

uses(Tests\TestCase::class);

/**
 * O recibo do SIGEF `612` traz o design system do gov.br (`dsgov`), que leva o dompdf acima de
 * 256 MB — erro FATAL que matava o worker (lotes 756 e 807). A folha sai antes de renderizar; as
 * demais ficam, senão o comprovante perderia o layout do órgão à toa.
 */
it('tira do comprovante só as folhas bloqueadas (dsgov) e mantém as outras', function () {
    config()->set('consultas.comprovantes.css_bloqueado', ['dsgov']);

    $html = '<head><base href="https://sigef.incra.gov.br/consultar/parcelas/">'
        .'<link rel="stylesheet" type="text/css" href="/static/bootstrap-2.2.2/css/bootstrap.min.css"/>'
        .'<link rel="stylesheet" href="https://cdn.dsgovserprodesign.estaleiro.serpro.gov.br/design-system/fonts/rawline/css/rawline.css"/>'
        .'<link rel="stylesheet" href="/static/dsgov/dist/dsgov.min.css"/>'
        .'<link rel="stylesheet" href="/static/css/base.css?v=13"/>'
        .'</head><body>Não foram encontradas parcelas.</body>';

    $limpo = ComprovanteArquivador::semFolhasBloqueadas($html);

    expect($limpo)->not->toContain('dsgov')
        ->and($limpo)->toContain('bootstrap.min.css')
        ->and($limpo)->toContain('base.css')
        ->and($limpo)->toContain('Não foram encontradas parcelas.');
});

it('lista vazia não mexe no HTML', function () {
    config()->set('consultas.comprovantes.css_bloqueado', []);
    $html = '<link rel="stylesheet" href="/static/dsgov/dist/dsgov.min.css"/>';

    expect(ComprovanteArquivador::semFolhasBloqueadas($html))->toBe($html);
});
