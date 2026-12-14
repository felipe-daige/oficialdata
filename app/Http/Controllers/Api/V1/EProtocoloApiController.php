<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\CertidaoPedido;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Consultas\Cartorio\EProtocolo as E;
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
 * e-Protocolo pela API pública (07/12/2026). O título sobe antes em `POST /v1/anexos`; o orçamento abre a cotação no
 * robô (R$ 0, prenotação); o GET do pedido mostra o preço e depois a situação no cartório (lida pelo robô na listagem
 * do ONR); o pedido com `pedido` + `versao` confirma pela MESMA regra da tela ({@see E::confirmar()}): débito único, lote
 * de origem `api`. A cotação nasce `canal = api`; a da tela nunca aparece aqui. Contrato na spec
 * {@see \App\Services\Api\EspecificacaoProtocoloEletronico}.
 */
class EProtocoloApiController extends Controller
{
    public const SLUG = 'protocolo-eletronico';

    public function __construct(
        private readonly CatalogoApisProprias $catalogo,
        private readonly E $pedidos,
    ) {}

    public function orcar(Request $request): JsonResponse
    {
        if (($fechada = $this->fechada($request)) !== null) {
            return $fechada;
        }
        $v = Validator::make($request->all(), [
            'imovel_uf' => ['required', 'string', 'size:2'],
            'imovel_municipio' => ['required', 'string', 'max:120'],
            'imovel_cartorio' => ['required', 'integer', 'min:1', 'max:99'],
            'servico' => ['required', 'string', 'max:2'],
            'tipo_documento' => ['required', 'string', 'max:3'],
            'data_titulo' => ['required', 'string', 'max:10'],
            'livro' => ['nullable', 'string', 'max:20'],
            'folhas' => ['nullable', 'string', 'max:20'],
            'titulo' => ['required', 'uuid'],
            'outorgantes' => ['nullable', 'array', 'max:20'],
            'outorgantes.*.documento' => ['required', 'string', 'max:20'],
            'outorgantes.*.nome' => ['required', 'string', 'max:150'],
            'outorgados' => ['nullable', 'array', 'max:20'],
            'outorgados.*.documento' => ['required', 'string', 'max:20'],
            'outorgados.*.nome' => ['required', 'string', 'max:150'],
            'tabeliao' => ['nullable', 'array'],
            'tabeliao.*' => ['nullable', 'string', 'max:100'],
        ]);
        if ($v->fails()) {
            return RespostaApi::erroTransporte(422, 'Orçamento recusado.', array_values($v->errors()->all()), $request);
        }
        $d = $v->validated();
        try {
            $p = $this->pedidos->pedirCotacao($this->conta()->owner, [
                'uf' => $d['imovel_uf'], 'municipio' => $d['imovel_municipio'], 'cartorio' => $d['imovel_cartorio'], 'servico' => $d['servico'],
                'tipo_documento' => $d['tipo_documento'], 'data_titulo' => $d['data_titulo'], 'livro' => $d['livro'] ?? '', 'folhas' => $d['folhas'] ?? '',
                'titulo' => $d['titulo'], 'outorgantes' => $d['outorgantes'] ?? [], 'outorgados' => $d['outorgados'] ?? [], 'tabeliao' => $d['tabeliao'] ?? null,
            ], MargemOnrResolver::CANAL_API);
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
            return RespostaApi::erroTransporte(404, 'Pedido não encontrado.', ["Nenhum protocolo eletrônico seu com o número `{$request->input('pedido')}`."], $request);
        }
        $dono = $this->conta()->owner;
        if (! isset($p->correlacao['confirmado_em']) && $p->estado === E::COTADA) {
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
            $p = $this->pedidos->confirmar($p, $dono, (string) $request->input('versao'));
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
            return RespostaApi::erroTransporte(404, 'Pedido não encontrado.', ["Nenhum protocolo eletrônico seu com o número `{$id}`."], $request);
        }
        $dados = $this->projetar($p);
        $andando = in_array($dados['status'], ['cotando', 'enviando', 'protocolado'], true);

        return RespostaApi::json($andando ? 202 : 200, RespostaApi::envelope(code: $andando ? 202 : 200,
            codeMessage: $andando ? 'Em andamento.' : 'OK', data: [$dados], billable: false, price: 0.0, request: $request), $request);
    }

    /**
     * O pedido como o integrador o vê, da cotação à situação no cartório.
     *
     * @return array<string, mixed>
     */
    private function projetar(CertidaoPedido $p): array
    {
        $ctx = (array) $p->alvo_contexto;
        $c = (array) $p->correlacao;
        $base = ['pedido' => $p->id, 'consultar_em' => '/v1/consultas/'.self::SLUG.'/'.$p->id];
        $pago = ['total' => round((float) ($ctx['preco']['total'] ?? 0), 2), 'protocolo_onr' => $c['numero_pedido'] ?? null];
        $situacao = E::situacao($c['status_onr'] ?? null);
        $cartorio = ['situacao' => $situacao, 'status_cartorio' => $c['status_onr'] ?? null];

        return match (true) {
            $p->estado === E::COTANDO => $base + ['status' => 'cotando', 'intervalo_consulta_segundos' => 10,
                'mensagem' => 'Preparando o título no registro de imóveis. A prenotação sai em alguns minutos; nada é cobrado.'],
            $p->estado === E::COTADA && ! $this->pedidos->vencida($p) => $base + [
                'status' => 'cotada',
                'orcamento' => [
                    'prenotacao' => round((float) $ctx['preco']['emolumento'], 2),
                    'taxa' => round((float) $ctx['preco']['total'] - (float) $ctx['preco']['emolumento'], 2),
                    'total' => round((float) $ctx['preco']['total'], 2),
                    'versao' => (string) $c['versao'],
                    'vence_em' => Carbon::parse((string) $ctx['cotada_em'])->addMinutes(E::VALIDADE_COTACAO_MIN)->toIso8601String(),
                ],
                'pedir_em' => '/v1/consultas/'.self::SLUG,
                'mensagem' => 'Prenotação cotada. Confirme com `pedido` e `versao` antes do vencimento.',
            ],
            $p->estado === E::COTADA, $p->estado === E::CANCELADA => $base + ['status' => 'vencida',
                'mensagem' => 'A cotação venceu sem pedido. Peça outro orçamento para ver o valor atualizado. Nada foi cobrado.'],
            $p->estado === E::ENVIANDO => $base + ['status' => 'enviando'] + $pago + ['intervalo_consulta_segundos' => 30,
                'mensagem' => ($c['ep_conferencia_humana'] ?? false)
                    ? 'Pedido pago e em conferência pela equipe: o cartório pode ter recebido o título. Nada a fazer por enquanto.'
                    : 'Pedido pago. Apresentando o título ao cartório.'],
            $p->estado === E::PROTOCOLADO && $situacao === 'registrado' => $base + ['status' => 'registrado'] + $pago + $cartorio + [
                'mensagem' => 'Registro concluído no cartório.'],
            $p->estado === E::PROTOCOLADO && $situacao === 'cancelado' => $base + ['status' => 'cancelado'] + $pago + $cartorio + [
                'mensagem' => 'A prenotação foi cancelada e o cartório encerrou sem registrar. A nossa equipe fala com você.'],
            $p->estado === E::PROTOCOLADO => $base + ['status' => 'protocolado'] + $pago + $cartorio + [
                'mensagem' => match ($situacao) {
                    'exigencia' => 'O cartório emitiu nota de exigência: é preciso corrigir ou completar o título. A nossa equipe fala com você.',
                    'pagamento' => 'O cartório calculou as custas do registro e aguarda o pagamento. A nossa equipe fala com você.',
                    'devolvido' => 'O cartório devolveu o título. A nossa equipe fala com você.',
                    default => 'Título prenotado no cartório. Acompanhe a situação por este GET.',
                }],
            default => $base + ['status' => 'falhou', 'devolvido' => (bool) ($c['ep_estornado'] ?? false),
                'mensagem' => (string) ($p->erro ?: 'Não foi possível preparar o título no registro de imóveis. Nada foi cobrado.')],
        };
    }

    /** Pedidos desta conta abertos pela API pública: o da tela nunca entra aqui. */
    private function daConta(): Builder
    {
        return CertidaoPedido::where('user_id', (int) $this->conta()->owner_user_id)->where('tipo', E::TIPO)
            ->where('correlacao->canal', MargemOnrResolver::CANAL_API);
    }

    private function fechada(Request $request): ?JsonResponse
    {
        $spec = $this->catalogo->porSlug(self::SLUG);

        return $spec !== null && $this->catalogo->abertaPara($spec, $this->conta()) && $this->conta()->owner !== null ? null
            : RespostaApi::erroTransporte(404, 'Consulta ainda não integrável.', ['O protocolo eletrônico ainda não está aberto pela API.'], $request);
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
