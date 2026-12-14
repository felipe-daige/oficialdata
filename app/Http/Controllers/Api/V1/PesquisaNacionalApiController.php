<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\CertidaoPedido;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Consultas\Cartorio\PesquisaNacional;
use App\Services\SaldoService;
use App\Support\Api\RespostaApi;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Documento;
use App\Support\Uf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pesquisa Prévia NACIONAL pela API pública (05/12/2026). O orçamento responde na hora (valor de cada estado é tabela);
 * o pedido confirma pela MESMA regra da tela ({@see PesquisaNacional::confirmar()}, canal API): débito único, um lote da
 * prévia por estado; o acompanhamento lê o pedido e aponta o protocolo de cada estado. Contrato na spec
 * {@see \App\Services\Api\EspecificacaoPesquisaPreviaNacional}.
 */
class PesquisaNacionalApiController extends Controller
{
    public const SLUG = 'pesquisa-previa-nacional';

    public function __construct(
        private readonly CatalogoApisProprias $catalogo,
        private readonly PesquisaNacional $pesquisas,
    ) {}

    public function orcar(Request $request): JsonResponse
    {
        if (($fechada = $this->fechada($request)) !== null) {
            return $fechada;
        }
        $v = Validator::make($request->all(), ['ufs' => ['sometimes', 'array', 'min:1', 'max:27'], 'ufs.*' => ['string', 'size:2']]);
        if ($v->fails()) {
            return RespostaApi::erroTransporte(422, 'Orçamento recusado.', array_values($v->errors()->all()), $request);
        }
        $precos = $this->pesquisas->precos($this->conta()->owner, MargemOnrResolver::CANAL_API);
        $ufs = $this->ufs($request, $precos);
        if (($fora = array_diff($ufs, array_keys($precos['ufs']))) !== []) {
            return RespostaApi::erroTransporte(422, 'Orçamento recusado.', ['Sem valor de cartório conhecido: '.implode(', ', $fora).'. Tire estes estados do pedido.'], $request);
        }

        return RespostaApi::sucessoSemCobranca([[
            'taxa' => round($precos['taxa'], 2),
            'estados' => array_map(fn ($uf) => ['uf' => $uf, 'nome' => Uf::nome($uf), 'valor' => round((float) $precos['ufs'][$uf], 2)], $ufs),
            'total' => PesquisaNacional::total($precos, $ufs),
            'versao' => $precos['versao'],
            'pedir_em' => '/v1/consultas/'.self::SLUG,
            'mensagem' => 'Orçamento pronto. Faça o pedido com a `versao`; nada foi cobrado.',
        ]], $request);
    }

    public function pedir(Request $request): JsonResponse
    {
        if (($fechada = $this->fechada($request)) !== null) {
            return $fechada;
        }
        $v = Validator::make($request->all(), [
            'cpf_cnpj' => ['required', 'string', 'max:20'],
            'nome' => ['nullable', 'string', 'max:150'],
            'ufs' => ['sometimes', 'array', 'min:1', 'max:27'], 'ufs.*' => ['string', 'size:2'],
            'versao' => ['required', 'string', 'max:64'],
        ]);
        if ($v->fails()) {
            return RespostaApi::erroTransporte(422, 'Pedido recusado.', array_values($v->errors()->all()), $request);
        }
        $documento = (string) Documento::normalizar((string) $request->input('cpf_cnpj'));
        if ($documento === '' || ! Documento::valido($documento)) {
            return RespostaApi::erroTransporte(422, 'Pedido recusado.', ['Informe um CPF ou CNPJ válido em `cpf_cnpj`.'], $request);
        }
        $nome = trim((string) $request->input('nome', ''));
        if (strlen($documento) === 11 && $nome === '') {
            return RespostaApi::erroTransporte(422, 'Pedido recusado.', ['Para CPF, mande o `nome` do pesquisado: o cartório não aceita o pedido sem ele.'], $request);
        }
        $dono = $this->conta()->owner;
        $precos = $this->pesquisas->precos($dono, MargemOnrResolver::CANAL_API);
        $ufs = $this->ufs($request, $precos);
        // Pré-checagem do saldo só quando o pedido seria aceito (estados e versão certos): o resto o serviço recusa.
        if (array_diff($ufs, array_keys($precos['ufs'])) === [] && hash_equals($precos['versao'], (string) $request->input('versao'))) {
            $total = PesquisaNacional::total($precos, $ufs);
            $emolumentos = round(array_sum(array_map(fn ($uf) => (float) config('rpa.onr.cobertura_por_uf.'.$uf.'.valor', 0), $ufs)), 2);
            $saldo = app(SaldoService::class);
            if (! $saldo->hasEnough($dono, $total) || ! $saldo->saldoProprioSuficiente($dono, $total, $emolumentos)) {
                return RespostaApi::erroTransporte(402, 'Saldo insuficiente.', [
                    $saldo->motivoIndisponibilidade($dono, $total) ?? $saldo->motivoSaldoProprio() ?? 'Saldo insuficiente para este pedido. Nada foi cobrado.',
                ], $request);
            }
        }
        try {
            $p = $this->pesquisas->confirmar($dono, ['documento' => $documento, 'nome' => $nome, 'ufs' => $ufs,
                'versao' => (string) $request->input('versao'), 'chave' => (string) Str::uuid()], MargemOnrResolver::CANAL_API);
        } catch (ValidationException $e) {
            return RespostaApi::erroTransporte(409, 'Pedido recusado.', array_values(array_map('strval', Arr::flatten($e->errors()))), $request);
        }

        return RespostaApi::json(202, RespostaApi::envelope(code: 202, codeMessage: 'Pedido aceito.', data: [$this->projetar($p->fresh())],
            billable: true, price: round((float) ($p->alvo_contexto['preco']['total'] ?? 0), 2), request: $request), $request);
    }

    public function ver(Request $request, string $id): JsonResponse
    {
        $p = CertidaoPedido::where('user_id', (int) $this->conta()->owner_user_id)->where('tipo', PesquisaNacional::TIPO)
            ->where('correlacao->canal', MargemOnrResolver::CANAL_API)->whereKey((int) $id)->first();
        if ($p === null) {
            return RespostaApi::erroTransporte(404, 'Pedido não encontrado.', ["Nenhuma pesquisa nacional sua com o número `{$id}`."], $request);
        }
        $dados = $this->projetar($p);
        $pronto = $dados['status'] === 'concluida';

        return RespostaApi::json($pronto ? 200 : 202, RespostaApi::envelope(code: $pronto ? 200 : 202,
            codeMessage: $pronto ? 'OK' : 'Pesquisa em andamento.', data: [$dados], billable: false, price: 0.0, request: $request), $request);
    }

    /** @return array<string, mixed> */
    private function projetar(CertidaoPedido $p): array
    {
        $estados = array_map(function (array $l) {
            $situacao = match ($l['rotulo']) {
                'Pronta' => 'pronta',
                'Não pesquisado, valor devolvido' => 'devolvida',
                default => 'em_andamento',
            };

            return ['uf' => $l['uf'], 'nome' => $l['nome'], 'valor' => round((float) $l['valor'], 2), 'situacao' => $situacao,
                'protocolo' => $l['lote'] === null ? null : (string) $l['lote'],
                'consultar_em' => $l['lote'] === null || $situacao === 'devolvida' ? null : '/v1/consultas/'.$l['lote']];
        }, PesquisaNacional::andamento($p));
        $c = (array) $p->correlacao;
        $concluida = $p->estado === PesquisaNacional::CONCLUIDA;

        return [
            'pedido' => $p->id,
            'status' => $concluida ? 'concluida' : 'processando',
            'total' => round((float) ($p->alvo_contexto['preco']['total'] ?? 0), 2),
            'devolvido' => round(array_sum(array_map('floatval', (array) ($c['estornos'] ?? []))) + (float) ($c['taxa_devolvida'] ?? 0), 2),
            'estados' => $estados,
            'consultar_em' => '/v1/consultas/'.self::SLUG.'/'.$p->id,
            'mensagem' => $concluida
                ? 'Todos os estados terminaram. Leia cada um no `consultar_em` dele.'
                : 'Pedido aceito. Cada estado é pesquisado à parte; o valor de quem não puder ser pesquisado volta ao saldo.',
        ];
    }

    /** @return list<string> os estados pedidos, ou todos com valor conhecido */
    private function ufs(Request $request, array $precos): array
    {
        $ufs = $request->has('ufs')
            ? array_values(array_unique(array_map(fn ($u) => Uf::normalizar((string) $u), (array) $request->input('ufs'))))
            : array_keys($precos['ufs']);
        sort($ufs);

        return $ufs;
    }

    private function fechada(Request $request): ?JsonResponse
    {
        $spec = $this->catalogo->porSlug(self::SLUG);

        return $spec !== null && $this->catalogo->abertaPara($spec, $this->conta()) && $this->conta()->owner !== null ? null
            : RespostaApi::erroTransporte(404, 'Consulta ainda não integrável.', ['A pesquisa nacional ainda não está aberta pela API.'], $request);
    }

    private function conta(): Account
    {
        return Auth::guard('sanctum')->user();
    }
}
