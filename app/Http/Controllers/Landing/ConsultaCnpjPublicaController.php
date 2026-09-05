<?php

namespace App\Http\Controllers\Landing;

use App\Http\Controllers\Controller;
use App\Services\Publico\ConsultaCnpjPublicaService;
use App\Support\Cnpj;
use App\Support\CsvExport;
use App\Support\HoraBr;
use App\Support\Marca;
use App\Support\PdfReport;
use Illuminate\Http\Request;

/**
 * Consulta CNPJ pública. Diferente das outras páginas da landing, esta NÃO redireciona quem está
 * logado para o dashboard: é uma ferramenta, não uma página de venda, e mandar o usuário embora no
 * meio de uma consulta é perder a consulta.
 */
class ConsultaCnpjPublicaController extends Controller
{
    private const THEME = 'theme-default';

    public function __construct(private readonly ConsultaCnpjPublicaService $service) {}

    /**
     * Formulário. `?cnpj=` vira redirect para a URL canônica — o resultado precisa de endereço
     * próprio para ser compartilhável, indexável e recarregável.
     */
    public function index(Request $request)
    {
        $bruto = $request->query('cnpj');
        $bruto = is_string($bruto) ? trim($bruto) : '';
        $informado = Cnpj::digitos($bruto);

        if ($informado !== '' && Cnpj::valido($informado)) {
            return redirect()->route('consulta.show', ['cnpj' => $informado]);
        }

        return $this->pagina('paginas.consulta', [
            'title' => 'Consulta CNPJ grátis | Cartão CNPJ, sócios e regime tributário — '.Marca::nome(),
            'description' => 'Consulte qualquer CNPJ do Brasil de graça: razão social, situação cadastral, CNAEs, quadro societário, regime tributário e histórico do Simples. Exporte em PDF, CSV ou JSON.',
            'canonical' => Marca::url('/consulta'),
        ], [
            // Gate no valor BRUTO, não no só-dígitos: `Cnpj::digitos('empresa xyz')` é `''`, e
            // gatilhado pelo filtrado a página recarregava com o campo limpo e nenhuma mensagem —
            // quem digitou nome em vez de número não fazia ideia do que aconteceu.
            'erro' => $bruto !== '' ? 'CNPJ inválido. Informe os 14 dígitos.' : null,
            'cnpjInformado' => $informado,
        ]);
    }

    public function show(Request $request, string $cnpj)
    {
        $resultado = $this->service->consultar($cnpj);

        if ($resultado['status'] === 'nao_encontrado') {
            return $this->pagina('paginas.consulta', [
                'title' => 'CNPJ '.Cnpj::formatar($cnpj).' não encontrado — '.Marca::nome(),
                'description' => 'A base da Receita Federal não tem registro para este CNPJ.',
                'canonical' => Marca::url('/consulta'),
                // Página sem conteúdo não entra no índice: 60 milhões de URLs possíveis, e só as
                // que existem de fato merecem ser rastreadas.
                'robots' => 'noindex,follow',
            ], [
                'erro' => 'A Receita Federal não tem registro para o CNPJ '.Cnpj::formatar($cnpj).'.',
                'cnpjInformado' => $cnpj,
            ], status: 404);
        }

        if ($resultado['status'] === 'indisponivel') {
            return $this->pagina('paginas.consulta', [
                'title' => 'Consulta CNPJ temporariamente indisponível — '.Marca::nome(),
                'description' => 'A origem da Receita Federal não respondeu.',
                'canonical' => Marca::url('/consulta'),
                'robots' => 'noindex,follow',
            ], [
                // "Não respondeu" não é "nada consta". Dizer que a empresa não existe porque a
                // origem caiu é o erro que produz decisão errada do outro lado da tela.
                'erro' => 'A base da Receita Federal não respondeu agora. Tente de novo em alguns minutos — o CNPJ não foi descartado.',
                'cnpjInformado' => $cnpj,
            ], status: 503);
        }

        $dados = $this->service->paraVisitante($resultado['dados']);
        $nome = $dados['razao_social'] ?? Cnpj::formatar($cnpj);

        return $this->pagina('paginas.consulta', [
            'title' => $nome.' — CNPJ '.Cnpj::formatar($cnpj).' | '.Marca::nome(),
            'description' => $this->resumo($dados),
            'canonical' => Marca::url('/consulta/'.$cnpj),
            'og_type' => 'article',
        ], [
            'dados' => $dados,
            'consultadoEm' => $resultado['consultado_em'],
            'cnpjInformado' => $cnpj,
        ]);
    }

    /**
     * Export livre, sem cadastro. É o que separa esta página de um cartão CNPJ que só se lê na
     * tela: quem consulta precisa anexar ao processo, ao dossiê ou à planilha.
     */
    public function exportar(Request $request, string $cnpj, string $formato)
    {
        $resultado = $this->service->consultar($cnpj);

        if ($resultado['status'] !== 'sucesso') {
            abort($resultado['status'] === 'indisponivel' ? 503 : 404);
        }

        $dados = $this->service->paraVisitante($resultado['dados']);
        $base = 'cnpj-'.$cnpj;

        return match ($formato) {
            'json' => response()->json([
                'cnpj' => $cnpj,
                'consultado_em' => $resultado['consultado_em'],
                'origem' => 'Receita Federal (dados abertos) via minhareceita.org',
                'dados' => $dados,
            ], 200, [
                'Content-Disposition' => 'attachment; filename="'.$base.'.json"',
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),

            'csv' => CsvExport::download(
                $base.'.csv',
                ['Bloco', 'Campo', 'Valor'],
                $this->service->linhasExport($dados),
            ),

            'pdf' => PdfReport::render('reports.consulta-cnpj-publica', [
                'dados' => $dados,
                'cnpj' => $cnpj,
                'cnpjFormatado' => Cnpj::formatar($cnpj),
                'emitidoEm' => HoraBr::agora(),
                'hashDoc' => PdfReport::hashDocumento('consulta-cnpj-publica', $cnpj, $resultado['consultado_em']),
            ])->download($base.'.pdf'),

            default => abort(404),
        };
    }

    /**
     * Meta description do resultado. Montada do dado real (não de template genérico) porque é ela
     * que aparece no buscador — e uma descrição igual em toda página é uma página só para o Google.
     */
    private function resumo(array $dados): string
    {
        $partes = array_filter([
            $dados['razao_social'] ?? null,
            $dados['situacao_cadastral'] ?? null,
            ($dados['endereco']['municipio'] ?? null) && ($dados['endereco']['uf'] ?? null)
                ? $dados['endereco']['municipio'].'/'.$dados['endereco']['uf']
                : null,
            $dados['regime_tributario'] ?? null,
            ($dados['cnaes'][0]['descricao'] ?? null),
        ]);

        return \Illuminate\Support\Str::limit(implode(' · ', $partes), 155);
    }

    /**
     * Navegação do SPA (`spa.js`) faz `app.innerHTML = resposta`, então o que ela pede precisa vir
     * só com o miolo. Devolvendo o layout inteiro, o documento completo — header, footer e tudo —
     * entrava DENTRO do `<main id="app">` que já existia: era daí que saíam os dois headers e os
     * dois rodapés depois de navegar para uma consulta. Mesmo contrato do `renderLanding()` da
     * `LandingPageController`.
     */
    private function pagina(string $view, array $seo, array $dados = [], int $status = 200)
    {
        if (request()->ajax()) {
            // `$seo` vai junto porque no swap parcial não existe `<head>` novo: sem isso o título
            // da aba e o canonical continuam os do CNPJ anterior depois de um Voltar. A view
            // emite os dois num elemento oculto e o `spa.js` aplica.
            return response()->view("landing_page.$view", array_merge($dados, ['seo' => $seo]), $status);
        }

        return response()->view('landing_page.layouts.public', array_merge([
            'initialView' => $view,
            'themeClass' => self::THEME,
            'seo' => $seo,
        ], $dados), $status);
    }
}
