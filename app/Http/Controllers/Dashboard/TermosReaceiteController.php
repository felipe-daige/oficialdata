<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Lgpd\AceiteDocumentoService;
use App\Support\Api\PortalApi;
use App\Support\DocumentoLegal;
use Illuminate\Http\Request;

/**
 * LGPD fase 2.2 — interstitial de re-aceite dos documentos legais.
 *
 * Página standalone (sem sidebar/SPA, de propósito): o titular fica "preso" aqui até
 * re-aceitar a versão vigente. O aceite re-carimba a versão e grava na trilha
 * `consent_logs` (via AceiteDocumentoService).
 *
 * Desde 2026-08-08 a leitura acontece AQUI DENTRO, no leitor em modal: o link para a
 * página pública tirava o titular do app (rota fora de /app/ = full-load) e o aceite
 * passou a ser POR DOCUMENTO — cada checkbox só destrava depois que o texto daquele
 * documento foi aberto e rolado até o fim.
 */
class TermosReaceiteController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();
        $pendentes = DocumentoLegal::desatualizados($user);

        // Já está em dia? Não há o que re-aceitar — volta pro app.
        if ($pendentes === []) {
            return redirect(PortalApi::entradaAposPendencia($request->session()->pull('url.intended')) ?? '/app/dashboard');
        }

        return view('autenticado.privacidade.reaceite', [
            'user' => $user,
            'pendentes' => $pendentes,
        ]);
    }

    public function aceitar(Request $request, AceiteDocumentoService $aceite)
    {
        $user = $request->user();
        $pendentes = DocumentoLegal::desatualizados($user);

        $confirmados = array_filter(
            (array) $request->input('documentos', []),
            fn ($slug) => is_string($slug) && DocumentoLegal::existe($slug),
        );

        // Aceite parcial não vale: o gate exige a versão vigente dos DOIS documentos, e
        // deixar passar meio aceite devolveria o titular ao interstitial no clique seguinte.
        $faltando = array_diff($pendentes, $confirmados);

        if ($faltando !== []) {
            $rotulos = implode(' e ', array_map(fn ($slug) => DocumentoLegal::titulo($slug), $faltando));

            return back()->withErrors([
                'documentos' => 'Confirme a leitura de: '.$rotulos.'.',
            ]);
        }

        $aceite->aceitarVarios($user, $pendentes, $request->ip(), $request->userAgent());

        return redirect(PortalApi::entradaAposPendencia($request->session()->pull('url.intended')) ?? '/app/dashboard')
            ->with('success', 'Obrigado! Seu aceite foi registrado.');
    }
}
