<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\CertidaoPedido;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Consultas\Cartorio\PesquisaQualificada as Q;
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
 * Pesquisa qualificada pela API pública (08/12/2026). O orçamento abre a cotação dos cartórios no robô (R$ 0); o GET do
 * pedido mostra o preço e depois a situação das respostas (lida pelo robô na listagem do ONR); o pedido com `pedido` +
 * `versao` confirma pela MESMA regra da tela ({@see Q::confirmar()}): débito único, lote de origem `api`. A cotação nasce
 * `canal = api`; a da tela nunca aparece aqui. Contrato na spec {@see \App\Services\Api\EspecificacaoPesquisaQualificada}.
 */
class PesquisaQualificadaApiController extends Controller
{
    public const SLUG = 'pesquisa-qualificada';

    public function __construct(
        private readonly CatalogoApisProprias $catalogo,
        private readonly Q $pedidos,
    ) {}

    public function orcar(Request $request): JsonResponse
    {
        if (($fechada = $this->fechada($request)) !== null) {
            return $fechada;
        }
        $v = Validator::make($request->all(), [
            'cpf_cnpj' => ['required', 'string', 'max:20'],
            'imovel_uf' => ['required', 'string', 'size:2'],
            'imovel_municipio' => ['required', 'string', 'max:120'],
            'cartorios' => ['required', 'array', 'min:1', 'max:30'],
            'cartorios.*' => ['integer', 'min:1'],
        ]);
        if ($v->fails()) {
            return RespostaApi::erroTransporte(422, 'Orçamento recusado.', array_values($v->errors()->all()), $request);
        }
        $d = $v->validated();
        try {
            $p = $this->pedidos->pedirCotacao($this->conta()->owner, ['documento' => $d['cpf_cnpj'], 'uf' => $d['imovel_uf'],
                'municipio' => $d['imovel_municipio'], 'cartorios' => $d['cartorios']], MargemOnrResolver::CANAL_API);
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
            return RespostaApi::erroTransporte(404, 'Pedido não encontrado.', ["Nenhuma pesquisa qualificada sua com o número `{$request->input('pedido')}`."], $request);
        }
        $dono = $this->conta()->owner;
        if (! isset($p->correlacao['confirmado_em']) && $p->estado === Q::COTADA) {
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
            return RespostaApi::erroTransporte(404, 'Pedido não encontrado.', ["Nenhuma pesquisa qualificada sua com o número `{$id}`."], $request);
        }
        $dados = $this->projetar($p);
        $andando = in_array($dados['status'], ['cotando', 'enviando', 'aguardando'], true);

        return RespostaApi::json($andando ? 202 : 200, RespostaApi::envelope(code: $andando ? 202 : 200,
            codeMessage: $andando ? 'Em andamento.' : 'OK', data: [$dados], billable: false, price: 0.0, request: $request), $request);
    }

    /**
     * O pedido como o integrador o vê, da cotação às respostas dos cartórios.
     *
     * @return array<string, mixed>
     */
    private function projetar(CertidaoPedido $p): array
    {
        $ctx = (array) $p->alvo_contexto;
        $c = (array) $p->correlacao;
        $base = ['pedido' => $p->id, 'consultar_em' => '/v1/consultas/'.self::SLUG.'/'.$p->id];
        $pago = ['total' => round((float) ($ctx['preco']['total'] ?? 0), 2), 'protocolo_onr' => $c['numero_pedido'] ?? null];
        // Protocolo feito e nenhuma leitura da listagem ainda: os cartórios estão buscando.
        $situacao = isset($c['status_onr']) ? Q::situacao($c['status_onr']) : 'processando';
        $onr = ['situacao' => $situacao, 'status_onr' => $c['status_onr'] ?? null];
        $prazo = Q::PRAZO_DIAS_UTEIS.' dias úteis';

        return match (true) {
            $p->estado === Q::COTANDO => $base + ['status' => 'cotando', 'intervalo_consulta_segundos' => 10,
                'mensagem' => 'Cotando os cartórios no ONR. O preço sai em alguns minutos; nada é cobrado.'],
            $p->estado === Q::COTADA && ! $this->pedidos->vencida($p) => $base + [
                'status' => 'cotada',
                'orcamento' => [
                    'emolumento' => round((float) $ctx['preco']['emolumento'], 2),
                    'taxa' => round((float) $ctx['preco']['total'] - (float) $ctx['preco']['emolumento'], 2),
                    'total' => round((float) $ctx['preco']['total'], 2),
                    'cartorios' => array_map(fn ($x) => ['numero' => (int) $x['numero'], 'nome' => (string) $x['nome'], 'valor' => round((float) $x['total'], 2)],
                        (array) ($ctx['cotacao']['cartorios'] ?? [])),
                    'versao' => (string) $c['versao'],
                    'vence_em' => Carbon::parse((string) $ctx['cotada_em'])->addMinutes(Q::validadeMinutos())->toIso8601String(),
                ],
                'pedir_em' => '/v1/consultas/'.self::SLUG,
                'mensagem' => 'Cartórios cotados. Confirme com `pedido` e `versao` antes do vencimento.',
            ],
            $p->estado === Q::COTADA, $p->estado === Q::CANCELADA => $base + ['status' => 'vencida',
                'mensagem' => 'A cotação venceu sem pedido. Peça outro orçamento para ver o valor atualizado. Nada foi cobrado.'],
            $p->estado === Q::ENVIANDO => $base + ['status' => 'enviando'] + $pago + ['intervalo_consulta_segundos' => 30,
                'mensagem' => ($c['qualif_conferencia_humana'] ?? false)
                    ? 'Pedido pago e em conferência pela equipe: o ONR pode ter recebido a pesquisa. Nada a fazer por enquanto.'
                    : 'Pedido pago. Enviando a pesquisa ao ONR.'],
            $p->estado === Q::AGUARDA && ($c['qualif_final'] ?? false) => $base + ['status' => 'respondida'] + $pago + $onr + [
                'mensagem' => $situacao === 'sem_ocorrencias'
                    ? 'Nenhum cartório encontrou imóvel ou ônus para este CPF ou CNPJ.'
                    : 'Todos os cartórios responderam. A nossa equipe confere as respostas e envia o resultado.'],
            $p->estado === Q::AGUARDA => $base + ['status' => 'aguardando'] + $pago + $onr + [
                'mensagem' => match ($situacao) {
                    'com_respostas' => "Parte dos cartórios já respondeu; os outros têm até {$prazo}.",
                    'nao_enviado' => 'O ONR ainda não repassou a pesquisa aos cartórios. A nossa equipe acompanha.',
                    default => "Pesquisa enviada ao ONR. Os cartórios respondem em até {$prazo}.",
                }],
            default => $base + ['status' => 'falhou', 'devolvido' => (bool) ($c['qualif_estornado'] ?? false),
                'mensagem' => (string) ($p->erro ?: 'Não foi possível cotar os cartórios no ONR. Nada foi cobrado.')],
        };
    }

    /** Pedidos desta conta abertos pela API pública: o da tela nunca entra aqui. */
    private function daConta(): Builder
    {
        return CertidaoPedido::where('user_id', (int) $this->conta()->owner_user_id)->where('tipo', Q::TIPO)
            ->where('correlacao->canal', MargemOnrResolver::CANAL_API);
    }

    private function fechada(Request $request): ?JsonResponse
    {
        $spec = $this->catalogo->porSlug(self::SLUG);

        return $spec !== null && $this->catalogo->abertaPara($spec, $this->conta()) && $this->conta()->owner !== null ? null
            : RespostaApi::erroTransporte(404, 'Consulta ainda não integrável.', ['A pesquisa qualificada ainda não está aberta pela API.'], $request);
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
