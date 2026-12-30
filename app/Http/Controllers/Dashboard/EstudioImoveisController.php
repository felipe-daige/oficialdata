<?php

namespace App\Http\Controllers\Dashboard;

use App\Models\MatriculaLeitura;
use App\Services\Cartorio\LeituraMatriculaService;
use App\Services\Investigacao\ImovelEstudio;
use App\Services\Investigacao\MatriculaExplicada;
use App\Services\Investigacao\MatriculaLoteEstudio;
use App\Support\AccountContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class EstudioImoveisController
{
    public function __construct(
        private MatriculaExplicada $matriculas,
        private ImovelEstudio $imoveis,
    ) {}

    public function matricula(int $resultado): JsonResponse
    {
        $linha = MatriculaExplicada::resultado($this->usuario(), $resultado);
        abort_unless(LeituraMatriculaService::liberadoPara($this->conta()->actor()), 403);

        return $this->responder($this->matriculas->ler($linha, $this->conta()));
    }

    public function pessoa(Request $request, MatriculaLoteEstudio $lote, int $resultado): JsonResponse
    {
        $usuario = $this->usuario();
        $linha = MatriculaExplicada::resultado($usuario, $resultado);
        abort_if($this->conta()->isReadOnly() || ! LeituraMatriculaService::liberadoPara($this->conta()->actor()), 403);
        $dados = $request->validate(['chave' => ['required', 'string', 'max:64'], 'documento' => ['nullable', 'string', 'max:32']]);
        $leitura = null;
        abort_unless($lote->ler($linha, $this->conta(), $leitura, inteiroTeor: true) !== null && $leitura instanceof MatriculaLeitura && $leitura->concluida(), 404);

        return $this->responder($this->matriculas->registrar($usuario, $linha, $leitura, $dados['chave'], $dados['documento'] ?? null));
    }

    public function imovel(int $bem): JsonResponse
    {
        return $this->responder($this->imoveis->pagina($this->conta(), $this->imoveis->localizar($this->usuario(), $bem)));
    }

    public function salvar(Request $request, int $bem): JsonResponse
    {
        $this->imoveis->localizar($this->usuario(), $bem);
        abort_if($this->conta()->isReadOnly(), 403);
        $dados = $request->validate([
            'campo' => ['required', 'in:cib,codigo_incra,inscricao_iptu,car'], 'valor' => ['required', 'string', 'max:80'],
        ]);

        return $this->responder($this->imoveis->salvar($this->conta(), $bem, $dados['campo'], $dados['valor']));
    }

    // Lido a cada pedido: o Laravel guarda o controlador na rota.
    private function conta(): AccountContext
    {
        return app(AccountContext::class);
    }

    private function usuario(): int
    {
        abort_unless(EstudioController::liberado(), 403);

        return $this->conta()->owner()->id;
    }

    private function responder(array $dados): JsonResponse
    {
        return response()->json($dados, 200, ['Cache-Control' => 'private, no-store']);
    }
}
