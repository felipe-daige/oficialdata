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
 *
 * `medido_em` segue a regra única de frescor ({@see CatalogoServentias::medidoEmDe}): a data mais
 * antiga do conjunto. Com `uf` ele descreve a UF (null = UF nunca medida); em busca por CNS/CNM,
 * que é nacional e ignora `uf`, descreve só as linhas achadas — sem achado não há o que datar, e o
 * `aviso` diz que o CNS é que não está no catálogo, para não se confundir com UF não medida.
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
        // Busca por CNS é nacional: `uf` não filtra (`porCns` o ignora), então não o ecoamos nem o
        // usamos para datar — senão a resposta sugeriria um filtro que não houve.
        $porCns = $cns !== null && $cns !== '';
        $medidoEm = $porCns || $uf === null
            ? $this->catalogo->medidoEmDe($lista)
            : $this->catalogo->medidoEm($uf, $servico);

        $eco = array_filter([
            'uf' => $porCns ? null : $uf,
            'servico' => $servico,
            'municipio' => $municipio,
            'cns' => $v['cns'] ?? null,
            'matricula' => $matricula,
            'termo' => $termo,
        ], fn ($valor) => $valor !== null && $valor !== '');

        return RespostaApi::sucessoSemCobranca([[
            ...$eco,
            'medido_em' => $medidoEm,
            ...($porCns && $lista->isEmpty() ? ['aviso' => 'Este CNS não está no catálogo medido de serventias. Não significa UF não medida: a busca por CNS é nacional e não usa uf.'] : []),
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

        // Mesma regra do `ResolvedorEnderecoImovel`: ordinal, enderecável E atende. `atende` falso é
        // a origem dizendo que não faz o serviço — copiar os params pagaria emolumento sem retorno.
        if ($s->ordinal !== null && $s->enderecavel && $s->atende) {
            $item['params_pedido'] = [
                'imovel_cartorio' => (string) $s->ordinal,
                'imovel_municipio' => $s->opcao_cidade,
                'imovel_uf' => $s->uf,
            ];
        } else {
            $item['params_pedido'] = null;
            $item['motivo'] = ! $s->atende
                ? 'Esta serventia foi medida como quem não atende este serviço no portal do ONR. Não há pedido a montar para ela.'
                : 'Esta serventia não publica número de ordem no portal do ONR, então não há como endereçá-la por ordinal e município.';
        }

        return $item;
    }
}
