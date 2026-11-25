<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\ConsultaLote;
use App\Services\Api\BuscaNacional\PainelBuscaNacional;
use App\Services\Api\BuscaNacional\RelatorioBuscaNacional;
use App\Services\Api\BuscaNacional\ResultadoBuscaNacional;
use App\Support\CsvExport;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Lista paginada e planilha do resultado da busca processual nacional. O PDF sai pelo download do lote. */
class BuscaNacionalResultadoController extends Controller
{
    private const POR_PAGINA = 100;

    public function __construct(private readonly RelatorioBuscaNacional $relatorio) {}

    /** Processos de UM tribunal, 100 por vez: a página não carrega dezenas de milhares de uma vez. */
    public function processos(Request $request, int $id, ResultadoBuscaNacional $resultado): Response
    {
        $lote = $this->lote($id);
        $tribunal = (string) $request->query('tribunal');
        $pagina = max(1, (int) $request->query('pagina', 1));
        $todos = array_values(array_filter($this->relatorio->ordenados($resultado->montar($lote)), fn (array $p) => $p['sigla'] === $tribunal));
        $processos = array_slice($todos, ($pagina - 1) * self::POR_PAGINA, self::POR_PAGINA);
        $restam = max(0, count($todos) - $pagina * self::POR_PAGINA);

        return response(view('autenticado.consulta.partials.busca-nacional-lista', [
            'processos' => $processos,
            'restam' => $restam,
            'proxima' => $restam > 0 ? route('app.consulta.lote.busca-nacional.processos', ['id' => $lote->id, 'tribunal' => $tribunal, 'pagina' => $pagina + 1], false) : null,
        ])->render())->header('Content-Type', 'text/html');
    }

    public function planilha(int $id): StreamedResponse
    {
        $lote = $this->lote($id);
        [$colunas, $linhas] = $this->relatorio->planilha($lote);

        return CsvExport::download("busca_nacional_{$lote->id}.csv", $colunas, $linhas);
    }

    private function lote(int $id): ConsultaLote
    {
        $lote = ConsultaLote::where('id', $id)->where('user_id', Auth::id())->first();
        abort_if($lote === null || ! PainelBuscaNacional::ehBuscaNacional($lote) || ! $lote->isFinalizado(), 404);

        return $lote;
    }
}
