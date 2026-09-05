<?php

namespace App\Http\Controllers\Landing;

use App\Http\Controllers\Controller;
use App\Support\Documento\Conferencia;

/**
 * Página pública que o QR do rodapé dos PDFs abre.
 *
 * É deliberadamente pobre em dados: confirma que o código é autêntico, de que tipo de relatório
 * ele é e quando foi emitido — nada sobre o alvo consultado. O PDF circula fora do produto (o
 * contador entrega ao cliente final), então a página não pode virar um vazamento de carteira para
 * quem escaneia um documento que achou.
 */
final class ConferenciaDocumentoController extends Controller
{
    public function __invoke(string $codigo)
    {
        $documento = Conferencia::verificar($codigo);

        // Não passa pelo `renderLanding()` do LandingPageController de propósito: aquele helper
        // manda quem está logado para `/app/dashboard`, e o contador que escaneia o QR do próprio
        // relatório cairia no painel em vez da conferência.
        return response()
            ->view('landing_page.layouts.public', [
                'initialView' => 'paginas.conferencia',
                'themeClass' => '',
                'seo' => [
                    'title' => $documento === null
                        ? 'Código não confere'
                        : 'Documento conferido · '.$documento['rotulo'],
                    'description' => 'Conferência de autenticidade de relatório emitido pela plataforma.',
                    'noindex' => true,
                ],
                'codigo' => $codigo,
                'documento' => $documento,
            ])
            // Documento conferido não deve ser indexado nem ficar em cache de CDN.
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store, private');
    }
}
