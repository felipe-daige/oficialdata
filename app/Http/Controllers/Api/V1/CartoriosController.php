<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CartorioServentia;
use App\Services\Consultas\Cartorio\CatalogoServentias;
use App\Support\Api\RespostaApi;
use App\Support\Consultas\Cnm;
use App\Support\Uf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * `GET /v1/cartorios` — "quais serventias existem aqui e o que envio para endereçar uma?".
 *
 * Existe porque o pedido de cartório exige o ordinal, o município DA SERVENTIA (não do imóvel) e a
 * grafia exata, e emolumento errado não volta. Lê só a tabela já carregada: não chama origem e não
 * cobra, como o `GET /v1/token`.
 *
 * 🔴 `params_pedido` é o ponto do endpoint: `imovel_municipio` é o `opcao_cidade` literal, porque em
 * Niterói dois "2º RI" só se separam pelo sufixo da circunscrição. Serventia sem ordinal publicado
 * não é endereçável — vai com `motivo`, nunca com um `1` inventado.
 *
 * `data` é lista de um item (contrato do envelope), que leva a lista em `cartorios`.
 */
class CartoriosController extends Controller
{
    public function __construct(private readonly CatalogoServentias $catalogo) {}

    public function __invoke(Request $request): JsonResponse
    {
        $v = $request->validate([
            'uf' => ['nullable', 'string', Uf::regra('UF')],
            'municipio' => ['nullable', 'string', 'max:80'],
            'cns' => ['nullable', 'string', 'max:20'],
            'matricula' => ['nullable', 'string', 'max:40'],
            'termo' => ['nullable', 'string', 'max:80'],
            'servico' => ['nullable', 'in:matricula,certidao'],
        ]);

        $uf = ! empty($v['uf']) ? strtoupper($v['uf']) : null;
        $servico = $v['servico'] ?? null;
        $municipio = $v['municipio'] ?? null;
        $termo = $v['termo'] ?? null;
        $cns = $v['cns'] ?? null;
        $matricula = $v['matricula'] ?? null;

        if (! $municipio && ! $termo && ! $cns && ! $matricula) {
            throw ValidationException::withMessages([
                'municipio' => 'Informe ao menos um de: municipio, cns, matricula ou termo.',
            ]);
        }

        if (($municipio || $termo) && $uf === null) {
            throw ValidationException::withMessages([
                'uf' => 'O campo uf é obrigatório na busca por municipio ou termo.',
            ]);
        }

        // Matrícula só localiza pelo CNM (que carrega o CNS do cartório). Número solto não diz de
        // qual cartório é: tratá-lo como CNS apontaria para a serventia errada em silêncio.
        if ($matricula) {
            $cnm = Cnm::de($matricula);
            if ($cnm === null) {
                throw ValidationException::withMessages([
                    'matricula' => 'Informe o CNM completo (CCCCCC.L.NNNNNNN-DD); um número de matrícula sozinho não identifica o cartório.',
                ]);
            }
            $cns = $cnm['cns'];
        }

        if ($cns) {
            $lista = $this->catalogo->porCns($cns, $servico);
        } elseif ($municipio) {
            $lista = $this->catalogo->porCidade($uf, $municipio, $servico);
        } else {
            $lista = $this->catalogo->porTermo($uf, $termo, $servico);
        }

        // UF não medida responde `null` — diferente de UF medida sem serventia na cidade.
        $medidoEm = $uf !== null
            ? $this->catalogo->medidoEm($uf, $servico)
            : $lista->map(fn (CartorioServentia $s) => $s->medido_em?->toDateString())->filter()->max();

        $eco = array_filter([
            'uf' => $uf,
            'servico' => $servico,
            'municipio' => $municipio,
            'cns' => $v['cns'] ?? null,
            'matricula' => $matricula,
            'termo' => $termo,
        ], fn ($valor) => $valor !== null && $valor !== '');

        return RespostaApi::sucessoSemCobranca([[
            ...$eco,
            'medido_em' => $medidoEm,
            'cartorios' => $lista->map(fn (CartorioServentia $s) => $this->item($s))->values()->all(),
        ]], $request);
    }

    /** @return array<string, mixed> */
    private function item(CartorioServentia $s): array
    {
        $item = [
            'servico' => $s->servico,
            'cns' => $s->cns,
            'ordinal' => $s->ordinal,
            'nome' => $s->nome,
            'municipio' => $s->municipio,
            'uf' => $s->uf,
            'atende' => (bool) $s->atende,
            'enderecavel' => (bool) $s->enderecavel,
            'medido_em' => $s->medido_em?->toDateString(),
        ];

        if ($s->enderecavel && $s->ordinal !== null) {
            $item['params_pedido'] = [
                'imovel_cartorio' => (string) $s->ordinal,
                'imovel_municipio' => $s->opcao_cidade,
                'imovel_uf' => $s->uf,
            ];
        } else {
            $item['params_pedido'] = null;
            $item['motivo'] = 'Esta serventia não publica número de ordem; não há como endereçá-la por ordinal e município.';
        }

        return $item;
    }
}
