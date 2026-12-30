<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Relatorios\PedidoRelatorioImovel;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Support\AccountContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * R2 — relatório de compra de imóvel (docs/produtos/relatorios/r2-compra-imovel.md §3 e §8).
 *
 * Controller próprio, ao lado do `RelatoriosController`: a vitrine, o histórico e o download são os
 * de sempre (`/app/relatorios`); aqui ficam só o orçamento e o pedido, cujo formulário é outro
 * (imóvel + vendedores em vez de um documento). Gate de produto: só admin no lançamento.
 */
class RelatorioImovelController extends Controller
{
    public function __construct(private PedidoRelatorioImovel $pedidos, private RelatorioPedidoService $relatorios) {}

    public function orcamento(Request $request): JsonResponse
    {
        abort_unless(PedidoRelatorioImovel::liberadoPara($this->ator()), 403);
        $dados = $this->validar($request, aceite: false);

        try {
            $orc = $this->pedidos->orcar($this->owner(), $dados, $this->ator());
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 422);
        }

        $brl = fn (float $v) => 'R$ '.number_format($v, 2, ',', '.');
        $p = $orc['preco'];

        return response()->json([
            'success' => true,
            'preco' => $p,
            'cobertura_prometida' => $orc['cobertura_prometida'],
            'preco_label' => $brl($p['total']),
            'nosso_label' => $brl($p['nosso'] - ($p['credito_completo'] ?? 0)),
            'emolumento_label' => $p['emolumento'] > 0 ? $brl($p['emolumento']) : null,
            'acervo' => $orc['acervo'] !== null,
            'prefeitura' => $orc['prefeitura'],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(PedidoRelatorioImovel::liberadoPara($this->ator()), 403);
        $dados = $this->validar($request, aceite: true);

        try {
            $pedido = $this->pedidos->abrir($this->owner(), $this->ator(), $dados);
        } catch (\App\Services\Relatorios\Conhecer\PrecoMudou $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage(), 'recalcular' => true], 422);
        } catch (\RuntimeException $e) {
            $saldo = $e->getMessage() === 'saldo_insuficiente';

            return response()->json([
                'success' => false,
                'error' => $saldo ? 'Saldo insuficiente para este relatório. Recarregue o saldo e tente de novo.' : $e->getMessage(),
                'recarregar_url' => $saldo ? '/app/saldo' : null,
            ], 422);
        }

        return response()->json(['success' => true, 'pedido' => $this->relatorios->paraTela($pedido)]);
    }

    /** @return array<string,mixed> */
    private function validar(Request $request, bool $aceite): array
    {
        $max = 1 + (int) config('relatorios.imovel.vendedores_extra_max', 3);

        return $request->validate([
            'credito_completo' => 'nullable|boolean',
            'preco_confirmado' => 'required_if:credito_completo,true,1|nullable|numeric|min:0',
            'acervo_resultado_id' => 'nullable|integer',
            'imovel' => 'nullable|array',
            'imovel.matricula' => 'nullable|string|max:30',
            'imovel.cartorio' => 'nullable|string|max:10',
            'imovel.municipio' => 'nullable|string|max:100',
            'imovel.uf' => 'nullable|string|size:2',
            'sql' => 'nullable|string|max:20',
            // Certidão de IPTU do imóvel: cidade só da lista das abertas; inscrição como no carnê.
            'iptu_prefeitura' => ['nullable', 'string', 'max:60', \Illuminate\Validation\Rule::in(array_column(\App\Services\Consultas\Fontes\Advocacia\CndImovelMunicipalFonte::opcoesPrefeitura(), 'valor'))],
            'iptu_inscricao' => 'nullable|string|max:40',
            // CIB do imóvel (22/12/2026): o código, ou a inscrição; obrigatório no "Meu imóvel está regular?".
            'cib' => 'nullable|string|max:12',
            'cib_inscricao' => 'nullable|string|max:40',
            'vendedores' => "required|array|min:1|max:{$max}",
            'vendedores.*.documento' => 'required|string|max:20',
            'vendedores.*.nome' => 'required|string|min:3|max:200',
            'vendedores.*.nascimento' => 'nullable|date_format:Y-m-d|before:today',
            'vendedores.*.uf' => 'nullable|string|size:2',
            'aceite' => $aceite ? 'accepted' : 'nullable',
        ], [
            'aceite.accepted' => 'Confirme o legítimo interesse na compra deste imóvel.',
            'vendedores.*.nome.required' => 'Informe o nome do vendedor.',
        ]);
    }

    private function owner(): User
    {
        return app()->bound(AccountContext::class) ? app(AccountContext::class)->owner() : Auth::user()->accountOwner();
    }

    private function ator(): ?User
    {
        return app()->bound(AccountContext::class) ? app(AccountContext::class)->actor() : Auth::user();
    }
}
