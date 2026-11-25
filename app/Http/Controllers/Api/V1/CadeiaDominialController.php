<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\CertidaoPedido;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\EspecificacaoRegistradoresCadeiaDominial as Spec;
use App\Services\Consultas\Cartorio\OrcamentoCadeiaDominial;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCadeiaDominialFonte as Fonte;
use App\Services\SaldoService;
use App\Support\Api\RespostaApi;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Consultas\PrecoOnr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * API BETA da cadeia dominial (docs/provedores/onr/cadeia-dominial.md): orçamento sem custo, pedido
 * a R$ 0, aprovação com débito único e cancelamento antes dela. O acompanhamento é o GET comum
 * (`ConsultaProtocoloController`), que projeta o pedido por {@see self::projetar()}.
 */
class CadeiaDominialController extends Controller
{
    public function __construct(private readonly CatalogoApisProprias $catalogo, private readonly OrcamentoCadeiaDominial $orcamento) {}

    /** Não chama robô nem cartório: o valor só existe depois do pedido. */
    public function orcar(Request $request): JsonResponse
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $this->validarImovel($request);
        $conta = $this->conta();
        $taxa = PrecoOnr::detalhar('registradores_certidao', 0.0,
            (float) app(\App\Services\Admin\ComercialParametroService::class)->valor('custo_api_repasse_cartorio', 0.48),
            ['user_id' => (int) $conta->owner_user_id, 'canal' => MargemOnrResolver::CANAL_API])['total'];

        return RespostaApi::sucessoSemCobranca([[
            'slug' => Spec::SLUG, 'preco_sob_orcamento' => true, 'total' => null, 'emolumento' => null,
            'taxa' => $taxa, 'prazo_orcamento_dias_uteis' => 3, 'prazo_emissao_dias_uteis' => Fonte::PRAZO_DIAS_UTEIS,
            'mensagem' => 'O pedido é gratuito. O cartório informa o emolumento e você aprova o total antes de qualquer cobrança.',
        ]], $request);
    }

    public function pedir(Request $request): JsonResponse
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $dados = $this->validarImovel($request);
        $dono = $this->conta()->owner;
        if ($dono === null) {
            return RespostaApi::resultado6xx(601, 'Conta sem titular.', ['Esta conta não tem titular resolvível. Fale com o suporte.'], $request);
        }
        try {
            $p = $this->orcamento->solicitar($dono, $dados, 'api');
        } catch (ValidationException $e) {
            return RespostaApi::erroTransporte(422, 'Pedido recusado.', array_values(array_map('strval', \Illuminate\Support\Arr::flatten($e->errors()))), $request);
        }

        return RespostaApi::json(202, RespostaApi::envelope(code: 202, codeMessage: 'Pedido aceito. Aguardando o orçamento do cartório.',
            data: [self::projetar($p->fresh())], request: $request), $request);
    }

    public function aprovar(Request $request, string $protocolo): JsonResponse
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $versao = (string) $request->validate(['versao' => ['required', 'string', 'max:64']])['versao'];
        $p = $this->pedidoDa($protocolo);
        if ($p === null) {
            return RespostaApi::erroTransporte(404, 'Protocolo não encontrado.', ["Nenhum pedido de cadeia dominial seu com o protocolo `{$protocolo}`."], $request);
        }
        $dono = $p->user->accountOwner();
        $total = (float) ($p->correlacao['orcamento']['total'] ?? 0);
        $saldo = app(SaldoService::class);
        if (! isset($p->correlacao['aprovado_em']) && $p->estado === OrcamentoCadeiaDominial::AGUARDA && ! $saldo->hasEnough($dono, $total)) {
            return RespostaApi::erroTransporte(402, 'Saldo insuficiente.', [
                $saldo->motivoIndisponibilidade($dono, $total) ?? 'Saldo insuficiente para aprovar este orçamento. Nada foi cobrado.',
            ], $request);
        }
        try {
            $p = $this->orcamento->aprovar($p, $dono, $versao);
        } catch (ValidationException $e) {
            return RespostaApi::erroTransporte(409, 'Aprovação recusada.', array_values(array_map('strval', \Illuminate\Support\Arr::flatten($e->errors()))), $request);
        }
        $p->refresh();

        return RespostaApi::json(200, RespostaApi::envelope(code: 200, codeMessage: 'Orçamento aprovado.', data: [self::projetar($p)],
            billable: true, price: (float) ($p->alvo_contexto['preco']['total'] ?? 0), request: $request), $request);
    }

    public function cancelar(Request $request, string $protocolo): JsonResponse
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $p = $this->pedidoDa($protocolo);
        if ($p === null) {
            return RespostaApi::erroTransporte(404, 'Protocolo não encontrado.', ["Nenhum pedido de cadeia dominial seu com o protocolo `{$protocolo}`."], $request);
        }
        try {
            $this->orcamento->cancelar($p, $p->user->accountOwner());
        } catch (ValidationException $e) {
            return RespostaApi::erroTransporte(409, 'Cancelamento recusado.', array_values(array_map('strval', \Illuminate\Support\Arr::flatten($e->errors()))), $request);
        }

        return RespostaApi::sucessoSemCobranca([self::projetar($p->fresh())], $request);
    }

    /**
     * O pedido como o integrador o vê, antes da emissão. Lido também pelo GET de acompanhamento.
     *
     * @return array<string, mixed>
     */
    public static function projetar(CertidaoPedido $p): array
    {
        $c = (array) $p->correlacao;
        $o = $c['orcamento'] ?? null;
        [$estado, $status, $mensagem] = match (true) {
            $p->estado === OrcamentoCadeiaDominial::CANCELADO => ['cancelado', 'CANCELADO', 'Pedido encerrado sem cobrança.'],
            $p->estado === OrcamentoCadeiaDominial::COTANDO => ['aguardando_orcamento', 'AGUARDANDO_ORCAMENTO',
                'Pedido enviado ao cartório. Ele informa o valor em geral em até 3 dias úteis; nada é cobrado antes da sua aprovação.'],
            $p->estado === OrcamentoCadeiaDominial::AGUARDA => ['aguardando_aprovacao', 'AGUARDANDO_APROVACAO',
                'O cartório informou o valor. Aprove até a data de vencimento para seguir com a emissão.'],
            default => ['em_emissao', 'EM_EMISSAO', 'Orçamento aprovado. A certidão sai em até '.Fonte::PRAZO_DIAS_UTEIS.' dias úteis depois do pagamento ao cartório.'],
        };
        $lote = (string) $p->consulta_lote_id;

        return array_filter([
            'protocolo' => $lote,
            'estado' => $estado,
            'status_consulta' => $status,
            'preco_sob_orcamento' => true,
            'orcamento' => is_array($o) ? ['emolumento' => $o['emolumento'], 'taxa' => $o['taxa'], 'total' => $o['total'],
                'versao' => $o['versao'], 'vence_em' => $o['vence_em']] : null,
            'aprovar_em' => $p->estado === OrcamentoCadeiaDominial::AGUARDA ? "/v1/consultas/{$lote}/aprovar" : null,
            'identificadores' => isset($c['numero_pedido']) ? ['numero_pedido' => $c['numero_pedido']] : null,
            'consultar_em' => "/v1/consultas/{$lote}",
            'mensagem' => $mensagem,
        ], fn ($v, $k) => $v !== null || $k === 'orcamento', ARRAY_FILTER_USE_BOTH);
    }

    private function porta(Request $request): ?JsonResponse
    {
        $spec = $this->catalogo->porSlug(Spec::SLUG);
        if ($spec === null || ! $this->catalogo->abertaPara($spec, $this->conta())) {
            return RespostaApi::erroTransporte(404, 'Consulta ainda não integrável.', ['A cadeia dominial ainda não está aberta nesta conta.'], $request);
        }

        return null;
    }

    private function conta(): Account
    {
        return Auth::guard('sanctum')->user();
    }

    private function pedidoDa(string $protocolo): ?CertidaoPedido
    {
        return CertidaoPedido::where('consulta_lote_id', (int) $protocolo)->where('tipo', Fonte::CHAVE)
            ->where('user_id', (int) $this->conta()->owner_user_id)->first();
    }

    /** @return array<string, mixed> */
    private function validarImovel(Request $request): array
    {
        return $request->validate([
            'imovel_uf' => ['required', 'string', 'size:2'],
            'imovel_municipio' => ['required', 'string', 'max:120'],
            'imovel_cartorio' => ['required', 'integer', 'min:1'],
            'imovel_matricula' => ['required', 'string', 'max:20'],
            'imovel_finalidade' => ['sometimes', 'integer', 'in:1,2,3'],
        ]);
    }
}
