<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\CertidaoPedido;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\EspecificacaoCertidaoRiTipo as Spec;
use App\Services\Consultas\Cartorio\CertidaoRiTipoPedido;
use App\Services\SaldoService;
use App\Support\Api\EscoposApi;
use App\Support\Api\RespostaApi;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Onr\CertidoesRiTipo;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Certidões por tipo do RI Digital pela API pública (05/12/2026). Orçamento abre a cotação no robô (R$ 0); a
 * cotação é lida por id; o pedido com `cotacao` + `versao` confirma pela MESMA regra da tela
 * ({@see CertidaoRiTipoPedido::confirmar()}): débito único, protocolo = lote de origem `api`, acompanhado pelo GET
 * comum. A cotação nasce marcada `canal = api`: preço do canal API, e a da tela nunca é adotada aqui.
 */
class CertidoesRiTipoApiController extends Controller
{
    public function __construct(
        private readonly CatalogoApisProprias $catalogo,
        private readonly CertidaoRiTipoPedido $pedidos,
        private readonly EscoposApi $escopos,
    ) {}

    public function cotar(Request $request, string $slug): JsonResponse
    {
        if (($spec = $this->spec($slug)) === null) {
            return $this->fechada($request);
        }
        $dados = $request->validate([
            'imovel_uf' => ['required', 'string', 'size:2'],
            'imovel_municipio' => ['required', 'string', 'max:120'],
            'imovel_cartorio' => ['required', 'integer', 'min:1'],
            'pedido_por' => ['nullable', 'string', 'max:4'],
            'campos' => ['required', 'array'],
            // Texto de até 1.500 em cada campo; `anexos` é o mapa caixa → código de `POST /v1/anexos` (usucapião).
            'campos.*' => [function (string $atributo, mixed $valor, \Closure $falhar) {
                if ($atributo !== 'campos.anexos' && $valor !== null && (! is_string($valor) || mb_strlen($valor) > 1500)) {
                    $falhar("O campo `{$atributo}` deve ser texto de até 1.500 caracteres.");
                }
            }],
            'campos.anexos' => ['sometimes', 'array', 'min:1'],
            'campos.anexos.*' => ['string', 'uuid'],
            'imovel_finalidade' => ['nullable', 'string', 'in:1,2,3,4,5'],
            'cpf_cnpj' => ['nullable', 'string', 'max:20'],
        ]);
        $dono = $this->conta()->owner;
        if ($dono === null) {
            return RespostaApi::resultado6xx(601, 'Conta sem titular.', ['Esta conta não tem titular resolvível. Fale com o suporte.'], $request);
        }
        $chave = (string) $spec->chaveFonte();
        try {
            $p = $this->pedidos->pedirCotacao($dono, [
                'produto' => $chave, 'uf' => $dados['imovel_uf'], 'municipio' => $dados['imovel_municipio'], 'cartorio' => $dados['imovel_cartorio'],
                'pedido_por' => $dados['pedido_por'] ?? (string) array_key_first(CertidoesRiTipo::pedidosDe($chave)),
                'campos' => (array) $dados['campos'], 'finalidade' => $dados['imovel_finalidade'] ?? '2',
            ], MargemOnrResolver::CANAL_API, ($dados['cpf_cnpj'] ?? '') !== '' ? (string) $dados['cpf_cnpj'] : null);
        } catch (ValidationException $e) {
            return RespostaApi::erroTransporte(422, 'Cotação recusada.', $this->mensagens($e), $request);
        }

        return RespostaApi::json(202, RespostaApi::envelope(code: 202, codeMessage: 'Cotação aberta. Nada foi cobrado.',
            data: [$this->projetarCotacao($p->fresh())], billable: false, price: 0.0, request: $request), $request);
    }

    public function cotacao(Request $request, string $id): JsonResponse
    {
        $p = $this->daConta()->whereKey((int) $id)->first();
        $slug = $p === null ? null : Spec::slugDa($p->tipo);
        if ($p === null || $slug === null || $this->spec($slug) === null) {
            return RespostaApi::erroTransporte(404, 'Cotação não encontrada.', ["Nenhuma cotação de certidão sua com o id `{$id}`."], $request);
        }
        if (! $this->escopos->permite($this->conta()->currentAccessToken(), $slug)) {
            return RespostaApi::erroTransporte(403, 'Escopo insuficiente.', ["Este token não tem o escopo `{$this->escopos->paraSlug($slug)}`."], $request);
        }

        return RespostaApi::sucessoSemCobranca([$this->projetarCotacao($p)], $request);
    }

    public function pedir(Request $request, string $slug): JsonResponse
    {
        if (($spec = $this->spec($slug)) === null) {
            return $this->fechada($request);
        }
        $dados = $request->validate(['cotacao' => ['required', 'integer', 'min:1'], 'versao' => ['required', 'string', 'max:64']]);
        $p = $this->daConta()->whereKey((int) $dados['cotacao'])->where('tipo', (string) $spec->chaveFonte())->first();
        if ($p === null) {
            return RespostaApi::erroTransporte(404, 'Cotação não encontrada.', ["Nenhuma cotação de {$spec->nome()} sua com o id `{$dados['cotacao']}`."], $request);
        }
        $dono = $p->user->accountOwner();
        if (! isset($p->correlacao['confirmado_em']) && $p->estado === CertidaoRiTipoPedido::COTADA) {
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
            $p = $this->pedidos->confirmar($p, $dono, (string) $dados['versao']);
        } catch (ValidationException $e) {
            return RespostaApi::erroTransporte(409, 'Pedido recusado.', $this->mensagens($e), $request);
        }
        $p->refresh();
        $total = (float) ($p->alvo_contexto['preco']['total'] ?? 0);

        return RespostaApi::json(202, RespostaApi::envelope(code: 202, codeMessage: 'Pedido aceito.', data: [$this->projetarPedido($p)],
            billable: true, price: round($total, 2), request: $request), $request);
    }

    /**
     * A cotação como o integrador a vê.
     *
     * @return array<string, mixed>
     */
    private function projetarCotacao(CertidaoPedido $p): array
    {
        $ctx = (array) $p->alvo_contexto;
        $c = (array) $p->correlacao;
        if (isset($c['confirmado_em']) && $p->consulta_lote_id !== null) {
            return ['cotacao' => $p->id, 'status' => 'pedida'] + $this->projetarPedido($p);
        }
        $slug = Spec::slugDa($p->tipo);
        $base = ['cotacao' => $p->id, 'certidao' => $slug, 'consultar_em' => "/v1/orcamento/cotacoes/{$p->id}"];

        return match (true) {
            $p->estado === CertidaoRiTipoPedido::COTANDO => $base + ['status' => 'cotando',
                'intervalo_consulta_segundos' => 10, 'mensagem' => 'Cotando no cartório. O preço sai em cerca de um minuto; nada é cobrado.'],
            $p->estado === CertidaoRiTipoPedido::COTADA && ! $this->pedidos->vencida($p) => $base + [
                'status' => 'cotada',
                'orcamento' => [
                    'emolumento' => round((float) $ctx['preco']['emolumento'], 2),
                    'taxa' => round((float) $ctx['preco']['total'] - (float) $ctx['preco']['emolumento'], 2),
                    'total' => round((float) $ctx['preco']['total'], 2),
                    'prazo' => CertidaoRiTipoPedido::prazoTexto((string) ($ctx['cotacao']['prazo'] ?? '')),
                    'versao' => (string) $c['versao'],
                    'vence_em' => Carbon::parse((string) $ctx['cotada_em'])
                        ->addMinutes((int) config('consultas.registradores.certidoes_tipo.validade_cotacao_minutos', 60))->toIso8601String(),
                ],
                'pedir_em' => "/v1/consultas/{$slug}",
                'mensagem' => 'Preço do cartório pronto. Confirme com `cotacao` e `versao` antes do vencimento.',
            ],
            $p->estado === CertidaoRiTipoPedido::COTADA, $p->estado === CertidaoRiTipoPedido::CANCELADA => $base + ['status' => 'vencida',
                'mensagem' => 'A cotação venceu sem pedido. Abra outra para ver o valor atualizado. Nada foi cobrado.'],
            default => $base + ['status' => 'falhou',
                'mensagem' => (string) ($p->erro ?: 'Não foi possível cotar esta certidão. Nada foi cobrado.')],
        };
    }

    /** @return array<string, mixed> */
    private function projetarPedido(CertidaoPedido $p): array
    {
        $lote = (string) $p->consulta_lote_id;

        return array_filter([
            'protocolo' => $lote,
            'estado' => 'enviando',
            'status_consulta' => 'ENVIANDO',
            'identificadores' => isset($p->correlacao['numero_pedido']) ? ['numero_pedido' => $p->correlacao['numero_pedido']] : null,
            'consultar_em' => "/v1/consultas/{$lote}",
            'intervalo_consulta_segundos' => 10,
            'mensagem' => 'Pedido pago. Enviando ao cartório; a certidão chega em até '
                .\App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoTipoFonte::PRAZO_DIAS_UTEIS.' dias úteis depois do protocolo.',
        ], fn ($v) => $v !== null);
    }

    /** A spec aberta para esta conta, ou `null`. */
    private function spec(string $slug): ?Spec
    {
        $spec = $this->catalogo->porSlug($slug);

        return $spec instanceof Spec && $this->catalogo->abertaPara($spec, $this->conta()) ? $spec : null;
    }

    private function fechada(Request $request): JsonResponse
    {
        return RespostaApi::erroTransporte(404, 'Consulta ainda não integrável.', ['Esta certidão ainda não está aberta pela API.'], $request);
    }

    /** Cotações desta conta abertas pela API pública: a da tela e a do parceiro nunca entram aqui. */
    private function daConta(): \Illuminate\Database\Eloquent\Builder
    {
        return CertidaoPedido::where('user_id', (int) $this->conta()->owner_user_id)->whereIn('tipo', CertidaoRiTipoPedido::tipos())
            ->where('correlacao->canal', MargemOnrResolver::CANAL_API);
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
