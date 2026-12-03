<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Services\Api\DocumentosApi;
use App\Services\Relatorios\ComposicaoEssencial;
use App\Support\Api\RespostaApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * `/v1/orcamento/documento/{doc}` e `/v1/documentos`: documentos do ONR para parceiro isento.
 * Contrato em docs/plataforma/api/relatorios.md ("Documentos"). Fora do catálogo de APIs, como os relatórios.
 */
class DocumentosApiController extends Controller
{
    public function __construct(private DocumentosApi $documentos) {}

    public function orcar(Request $request, string $doc): JsonResponse
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $dados = $this->validar($request, $doc, false);

        try {
            return RespostaApi::sucessoSemCobranca([$this->documentos->orcar($this->conta(), $doc, $dados)], $request);
        } catch (RuntimeException $e) {
            return RespostaApi::erroTransporte(422, 'Orçamento recusado.', [$e->getMessage()], $request);
        }
    }

    private function porta(Request $request): ?JsonResponse
    {
        return $this->documentos->podeUsar($this->conta())
            ? null : RespostaApi::erroTransporte(403, 'Documentos não liberados.', ['Esta conta não tem acesso aos documentos pela API.'], $request);
    }

    private function conta(): Account
    {
        return Auth::guard('sanctum')->user();
    }

    /** @return array<string, mixed> */
    private function validar(Request $request, string $doc, bool $pedido): array
    {
        $comum = $pedido ? ['referencia' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9._-]+$/'], 'emolumento_max' => ['required', 'numeric', 'min:0']] : [];

        return $request->validate($comum + ($doc === 'pesquisa-previa' ? [
            'documento' => ['required', 'string', 'max:20'],
            'nome' => ['required', 'string', 'min:3', 'max:200'],
            'uf' => ['required', Rule::in(ComposicaoEssencial::UFS)],
            'finalidade' => ['required', 'string', 'min:'.(int) config('advocacia.sensivel.finalidade_min', 10), 'max:500'],
        ] : [
            'imovel.matricula' => ['required', 'string', 'max:30'],
            'imovel.cartorio' => ['required', 'string', 'max:10'],
            'imovel.municipio' => ['required', 'string', 'max:100'],
            'imovel.uf' => ['required', Rule::in(ComposicaoEssencial::UFS)],
            'solicitante.documento' => ['required', 'string', 'max:20'],
            'solicitante.nome' => ['required', 'string', 'min:3', 'max:200'],
        ]));
    }
}
