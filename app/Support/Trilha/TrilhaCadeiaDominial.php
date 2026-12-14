<?php

namespace App\Support\Trilha;

use App\Models\CertidaoPedido;
use App\Services\Consultas\Cartorio\OrcamentoCadeiaDominial as O;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCadeiaDominialFonte as Fonte;
use App\Support\Dinheiro;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * A cadeia dominial na trilha do admin (/app/admin/consultas). O lote nasce concluído e quem conta o
 * andamento é o pedido: orçamento do cartório, aprovação, pagamento ao cartório, emissão. Sem isto o
 * pedido #181 (Limeira, 06/12/2026, o primeiro real) não aparecia na trilha, e o orçamento do cartório
 * só seria visto abrindo o banco.
 */
final class TrilhaCadeiaDominial
{
    /** Status da linha (SQL da trilha) enquanto o pedido não virou emissão. */
    public const EM_ORCAMENTO = 'em_orcamento';

    public const CANCELADO = 'cancelado';

    /** Rótulo do cabeçalho do pedido; `null` quando a cadeia já está na trilha comum da emissão. */
    public static function rotulo(?string $estado): ?string
    {
        return match ($estado) {
            O::COTANDO => 'Aguardando orçamento do cartório',
            O::AGUARDA => 'Orçamento recebido, aguarda aprovação',
            O::QUITANDO => 'Aprovado, pagando o cartório',
            O::CANCELADO => 'Cancelado',
            default => null,
        };
    }

    /**
     * Uma linha por pedido com o que o admin precisa ver do orçamento: protocolo, valor, prazo, pagamento.
     * Mensagem de admin, não de cliente: aqui o emolumento e a taxa aparecem separados.
     *
     * @param  Collection<int, object>  $linhas
     * @return Collection<int, object>
     */
    public static function detalhar(Collection $linhas): Collection
    {
        $ids = $linhas->where('fonte_chave', Fonte::CHAVE)->pluck('pedido_id')->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return $linhas;
        }
        $pedidos = CertidaoPedido::whereIn('id', $ids)->get(['id', 'estado', 'correlacao', 'alvo_contexto'])->keyBy('id');

        return $linhas->each(function (object $linha) use ($pedidos) {
            $p = $linha->fonte_chave === Fonte::CHAVE ? $pedidos->get($linha->pedido_id) : null;
            if ($p !== null) {
                $linha->detalhe = self::detalhe($p);
            }
        });
    }

    public static function detalhe(CertidaoPedido $p): string
    {
        $c = (array) $p->correlacao;
        $o = (array) ($c['orcamento'] ?? []);
        $i = (array) (((array) $p->alvo_contexto)['imovel'] ?? []);
        $partes = [trim('Matrícula '.($i['matricula'] ?? '?').', '.($i['cartorio'] ?? '?').'º RI de '.($i['municipio'] ?? '?').'/'.($i['uf'] ?? '?'))];
        $partes[] = isset($c['numero_pedido']) ? 'protocolo ONR '.$c['numero_pedido'] : 'pedido ainda não registrado no ONR';
        if ($o !== []) {
            $partes[] = 'orçamento '.Dinheiro::brl((float) ($o['emolumento'] ?? 0)).' + taxa '.Dinheiro::brl((float) ($o['taxa'] ?? 0))
                .' = '.Dinheiro::brl((float) ($o['total'] ?? 0));
            $partes[] = 'orçado em '.self::hora($o['orcado_em'] ?? null);
            if ($p->estado === O::AGUARDA) {
                $partes[] = 'aprovar até '.self::hora($o['vence_em'] ?? null);
            }
        }
        if (isset($c['aprovado_em'])) {
            $partes[] = 'aprovado em '.self::hora($c['aprovado_em']);
        }
        if ($c['cadeia_conferencia_humana'] ?? false) {
            $partes[] = 'pagamento ao cartório EM CONFERÊNCIA HUMANA';
        } elseif (($c['quitacao']['estado'] ?? null) === 'QUITADO') {
            $partes[] = 'emolumento pago em '.self::hora($c['quitacao']['em'] ?? null);
        } elseif (isset($c['quitar_ultimo_motivo']) && $p->estado === O::QUITANDO) {
            $partes[] = 'pagamento ao cartório aguardando: '.$c['quitar_ultimo_motivo'];
        }

        return implode(' · ', $partes);
    }

    private static function hora(?string $iso): string
    {
        return $iso ? Carbon::parse($iso)->timezone('America/Sao_Paulo')->format('d/m H:i') : '?';
    }
}
