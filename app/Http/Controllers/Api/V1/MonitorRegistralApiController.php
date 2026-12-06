<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\CertidaoPedido;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Consultas\Cartorio\MonitorRegistral as M;
use App\Services\SaldoService;
use App\Support\Api\RespostaApi;
use App\Support\Consultas\MargemOnrResolver;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Monitor Registral pela API pública (06/12/2026). O orçamento abre a cotação no robô (R$ 0); o GET do pedido mostra o
 * preço e depois o monitoramento; o pedido com `pedido` + `versao` confirma pela MESMA regra da tela
 * ({@see M::confirmar()}): débito único, lote de origem `api`. A cotação nasce `canal = api`: preço do canal API, e a da
 * tela nunca aparece aqui. Contrato na spec {@see \App\Services\Api\EspecificacaoMonitorRegistral}.
 */
class MonitorRegistralApiController extends Controller
{
    public const SLUG = 'monitor-registral';

    public function __construct(
        private readonly CatalogoApisProprias $catalogo,
        private readonly M $monitores,
    ) {}

    public function orcar(Request $request): JsonResponse
    {
        if (($fechada = $this->fechada($request)) !== null) {
            return $fechada;
        }
        $dados = $request->all();
        if (is_int($dados['imovel_matricula'] ?? null)) {
            $dados['imovel_matricula'] = (string) $dados['imovel_matricula'];
        }
        $v = Validator::make($dados, [
            'imovel_uf' => ['required', 'string', 'size:2'],
            'imovel_municipio' => ['required', 'string', 'max:120'],
            'imovel_cartorio' => ['required', 'integer', 'min:1', 'max:99'],
            'imovel_matricula' => ['required', 'string', 'max:20'],
        ]);
        if ($v->fails()) {
            return RespostaApi::erroTransporte(422, 'Orçamento recusado.', array_values($v->errors()->all()), $request);
        }
        try {
            $p = $this->monitores->pedirCotacao($this->conta()->owner, ['uf' => $dados['imovel_uf'], 'municipio' => $dados['imovel_municipio'],
                'cartorio' => $dados['imovel_cartorio'], 'matricula' => $dados['imovel_matricula']], MargemOnrResolver::CANAL_API);
        } catch (ValidationException $e) {
            return RespostaApi::erroTransporte(422, 'Orçamento recusado.', $this->mensagens($e), $request);
        }

        return RespostaApi::json(202, RespostaApi::envelope(code: 202, codeMessage: 'Cotação aberta. Nada foi cobrado.',
            data: [$this->projetar($p->fresh())], billable: false, price: 0.0, request: $request), $request);
    }

    public function pedir(Request $request): JsonResponse
    {
        if (($fechada = $this->fechada($request)) !== null) {
            return $fechada;
        }
        $v = Validator::make($request->all(), ['pedido' => ['required', 'integer', 'min:1'], 'versao' => ['required', 'string', 'max:64']]);
        if ($v->fails()) {
            return RespostaApi::erroTransporte(422, 'Pedido recusado.', array_values($v->errors()->all()), $request);
        }
        $p = $this->daConta()->whereKey((int) $request->input('pedido'))->first();
        if ($p === null) {
            return RespostaApi::erroTransporte(404, 'Pedido não encontrado.', ["Nenhum monitor registral seu com o número `{$request->input('pedido')}`."], $request);
        }
        $dono = $this->conta()->owner;
        if (! isset($p->correlacao['confirmado_em']) && $p->estado === M::COTADA) {
            $total = (float) ($p->alvo_contexto['preco']['total'] ?? 0);
            $emolumento = (float) ($p->alvo_contexto['preco']['emolumento'] ?? 0);
            $saldo = app(SaldoService::class);
            if (! $saldo->hasEnough($dono, $total) || ! $saldo->saldoProprioSuficiente($dono, $total, $emolumento)) {
                return RespostaApi::erroTransporte(402, 'Saldo insuficiente.', [
                    $saldo->motivoIndisponibilidade($dono, $total) ?? $saldo->motivoSaldoProprio() ?? 'Saldo insuficiente para este pedido. Nada foi cobrado.',
                ], $request);
            }
        }
        try {
            $p = $this->monitores->confirmar($p, $dono, (string) $request->input('versao'));
        } catch (ValidationException $e) {
            return RespostaApi::erroTransporte(409, 'Pedido recusado.', $this->mensagens($e), $request);
        }
        $p->refresh();

        return RespostaApi::json(202, RespostaApi::envelope(code: 202, codeMessage: 'Pedido aceito.', data: [$this->projetar($p)],
            billable: true, price: round((float) ($p->alvo_contexto['preco']['total'] ?? 0), 2), request: $request), $request);
    }

    public function ver(Request $request, string $id): JsonResponse
    {
        $p = $this->daConta()->whereKey((int) $id)->first();
        if ($p === null) {
            return RespostaApi::erroTransporte(404, 'Pedido não encontrado.', ["Nenhum monitor registral seu com o número `{$id}`."], $request);
        }
        $dados = $this->projetar($p);
        $andando = in_array($dados['status'], ['cotando', 'enviando', 'monitorando'], true);

        return RespostaApi::json($andando ? 202 : 200, RespostaApi::envelope(code: $andando ? 202 : 200,
            codeMessage: $andando ? 'Em andamento.' : 'OK', data: [$dados], billable: false, price: 0.0, request: $request), $request);
    }

    /**
     * O pedido como o integrador o vê, da cotação ao fim do monitoramento.
     *
     * @return array<string, mixed>
     */
    private function projetar(CertidaoPedido $p): array
    {
        $ctx = (array) $p->alvo_contexto;
        $c = (array) $p->correlacao;
        $base = [
            'pedido' => $p->id,
            'imovel' => ['uf' => $ctx['uf'] ?? null, 'municipio' => $ctx['municipio'] ?? null, 'cartorio' => $ctx['cartorio'] ?? null,
                'matricula' => $ctx['matricula'] ?? null],
            'consultar_em' => '/v1/consultas/'.self::SLUG.'/'.$p->id,
        ];
        $periodo = ['inicio' => self::data($ctx['cotacao']['inicio'] ?? null), 'termino' => self::data($ctx['cotacao']['termino'] ?? null)];
        $pago = ['total' => round((float) ($ctx['preco']['total'] ?? 0), 2), 'protocolo_onr' => $c['numero_pedido'] ?? null] + $periodo;
        $motivo = self::motivo($c);

        return match (true) {
            $p->estado === M::COTANDO => $base + ['status' => 'cotando', 'intervalo_consulta_segundos' => 10,
                'mensagem' => 'Cotando no cartório. O preço sai em cerca de um minuto; nada é cobrado.'],
            $p->estado === M::COTADA && ! $this->monitores->vencida($p) => $base + [
                'status' => 'cotada',
                'orcamento' => [
                    'emolumento' => round((float) $ctx['preco']['emolumento'], 2),
                    'taxa' => round((float) $ctx['preco']['total'] - (float) $ctx['preco']['emolumento'], 2),
                    'total' => round((float) $ctx['preco']['total'], 2),
                    ...$periodo,
                    'versao' => (string) $c['versao'],
                    'vence_em' => Carbon::parse((string) $ctx['cotada_em'])->addMinutes(M::VALIDADE_COTACAO_MIN)->toIso8601String(),
                ],
                'pedir_em' => '/v1/consultas/'.self::SLUG,
                'mensagem' => 'Preço do cartório pronto. Confirme com `pedido` e `versao` antes do vencimento.',
            ],
            $p->estado === M::COTADA, $p->estado === M::CANCELADA => $base + ['status' => 'vencida',
                'mensagem' => 'A cotação venceu sem pedido. Peça outro orçamento para ver o valor atualizado. Nada foi cobrado.'],
            $p->estado === M::ENVIANDO => $base + ['status' => 'enviando'] + $pago + ['intervalo_consulta_segundos' => 30,
                'mensagem' => ($c['mr_conferencia_humana'] ?? false)
                    ? 'Pedido pago e em conferência pela equipe: o cartório pode ter recebido o pedido. Nada a fazer por enquanto.'
                    : 'Pedido pago. Enviando ao cartório.'],
            $p->estado === M::ATIVO => $base + ['status' => 'monitorando'] + $pago + [
                'mensagem' => 'O cartório está vigiando a matrícula. Se entrar registro ou averbação, este pedido muda para `encerrado`.'],
            $p->estado === M::ENCERRADO => $base + ['status' => 'encerrado', 'motivo' => $motivo] + $pago + [
                'mensagem' => match ($motivo) {
                    'ocorrencia' => 'O cartório registrou uma mudança nesta matrícula antes do fim do período. Peça a visualização da matrícula para ver o que mudou.',
                    'cancelado' => 'O cartório cancelou o monitoramento. Fale com o suporte.',
                    default => 'Período de monitoramento encerrado.',
                }],
            default => $base + ['status' => 'falhou', 'devolvido' => (bool) ($c['mr_estornado'] ?? false),
                'mensagem' => (string) ($p->erro ?: 'Não foi possível cotar o monitoramento. Nada foi cobrado.')],
        };
    }

    private static function motivo(array $c): string
    {
        return preg_match('/cancel/i', (string) ($c['status_onr'] ?? '')) === 1 ? 'cancelado' : (string) ($c['mr_encerramento'] ?? 'prazo');
    }

    /** `dd/mm/aaaa` do ONR em `aaaa-mm-dd`. */
    private static function data(?string $br): ?string
    {
        return $br !== null && preg_match('#^\d{2}/\d{2}/\d{4}$#', $br) === 1 ? Carbon::createFromFormat('d/m/Y', $br)->format('Y-m-d') : null;
    }

    /** Pedidos desta conta abertos pela API pública: o da tela nunca entra aqui. */
    private function daConta(): Builder
    {
        return CertidaoPedido::where('user_id', (int) $this->conta()->owner_user_id)->where('tipo', M::TIPO)
            ->where('correlacao->canal', MargemOnrResolver::CANAL_API);
    }

    private function fechada(Request $request): ?JsonResponse
    {
        $spec = $this->catalogo->porSlug(self::SLUG);

        return $spec !== null && $this->catalogo->abertaPara($spec, $this->conta()) && $this->conta()->owner !== null ? null
            : RespostaApi::erroTransporte(404, 'Consulta ainda não integrável.', ['O monitor registral ainda não está aberto pela API.'], $request);
    }

    private function conta(): Account
    {
        return Auth::guard('sanctum')->user();
    }

    /** @return list<string> */
    private function mensagens(ValidationException $e): array
    {
        return array_values(array_map('strval', Arr::flatten($e->errors())));
    }
}
