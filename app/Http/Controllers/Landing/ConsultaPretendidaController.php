<?php

namespace App\Http\Controllers\Landing;

use App\Http\Controllers\Controller;
use App\Support\Landing\ResumoFontesPublicas;
use App\Support\Marca;
use App\Support\Publico\ConsultaPretendida;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Porta pública de quem digitou um CPF ou uma matrícula: mostra o que existe e quanto custa
 * ANTES de pedir cadastro (opção A de 20/11/2026 — nenhum dado do titular, nenhuma chamada de
 * origem, custo zero). O valor entra por POST e mora na sessão; `GET /consultar` não o carrega
 * na URL. CNPJ não passa por aqui: tem o dossiê grátis em `/consulta/{cnpj}`.
 */
class ConsultaPretendidaController extends Controller
{
    /** Fontes endereçadas pela matrícula, na ordem em que a pessoa decide (ver antes de certificar). */
    private const FONTES_MATRICULA = ['registradores_matricula', 'registradores_certidao'];

    public function registrar(Request $request)
    {
        $bruto = is_string($request->input('documento')) ? $request->input('documento') : '';

        if ($request->input('tipo') === ConsultaPretendida::MATRICULA || ConsultaPretendida::pareceMatricula($bruto)) {
            $matricula = ConsultaPretendida::guardarMatricula($bruto);
            if ($matricula === null) {
                return redirect()->route('consulta');
            }

            return $this->seguir($request, ConsultaPretendida::destinoParaMatricula($matricula));
        }

        $documento = ConsultaPretendida::guardar($bruto);

        if ($documento === null) {
            return redirect()->route('consulta');
        }

        if (strlen($documento) === 14) {
            return redirect()->route('consulta.show', ['cnpj' => $documento]);
        }

        return $this->seguir($request, ConsultaPretendida::destinoPara($documento));
    }

    public function mostrar(Request $request)
    {
        $matricula = ConsultaPretendida::matricula();
        $documento = ConsultaPretendida::documento();
        if ($matricula === null && ($documento === null || strlen($documento) !== 11)) {
            return redirect()->route('consulta');
        }

        if (Auth::check()) {
            return redirect(ConsultaPretendida::consumirDestino());
        }

        $seo = [
            'canonical' => Marca::url('/consulta'),
            'robots' => 'noindex,nofollow',
        ];

        if ($matricula !== null) {
            $porChave = array_column(ResumoFontesPublicas::catalogoPublico(), null, 'chave');
            $fontes = array_values(array_filter(array_map(fn ($c) => $porChave[$c] ?? null, self::FONTES_MATRICULA)));

            return $this->pagina($request, $seo + [
                'title' => 'Consultar a matrícula '.$matricula.' — '.Marca::nome(),
                'description' => 'Visualização e certidão de inteiro teor da matrícula, com preço por cartório.',
            ], [
                'modo' => 'matricula',
                'matricula' => $matricula,
                'fontesMatricula' => $fontes,
            ]);
        }

        $fontes = ResumoFontesPublicas::catalogoPublico('PF');

        return $this->pagina($request, $seo + [
            'title' => 'Consultas disponíveis para este CPF — '.Marca::nome(),
            'description' => 'Fontes oficiais que aceitam CPF, com preço por consulta.',
        ], [
            'modo' => 'cpf',
            'documentoMascarado' => ConsultaPretendida::mascarado($documento),
            'catalogoFontes' => $fontes,
            'totalPf' => count($fontes),
            // A lista desta página é só a de CPF; o filtro "CNPJ" conta dentro dela.
            'totalPj' => count(array_filter($fontes, fn (array $f) => in_array('PJ', $f['tipos_pessoa'], true))),
            'menorPreco' => collect($fontes)->pluck('preco')->filter(fn ($p) => $p > 0)->min(),
        ]);
    }

    /** Logado segue direto; anônimo vê a prévia. Login a partir dela volta para a consulta. */
    private function seguir(Request $request, string $destino)
    {
        if (Auth::check()) {
            return redirect(ConsultaPretendida::consumirDestino());
        }

        $request->session()->put('url.intended', $destino);

        return redirect()->route('consultar');
    }

    private function pagina(Request $request, array $seo, array $dados)
    {
        if ($request->ajax()) {
            return response()->view('landing_page.paginas.consultar', array_merge($dados, ['seo' => $seo]));
        }

        return response()->view('landing_page.layouts.public', array_merge([
            'initialView' => 'paginas.consultar',
            'themeClass' => 'theme-default',
            'seo' => $seo,
        ], $dados));
    }
}
