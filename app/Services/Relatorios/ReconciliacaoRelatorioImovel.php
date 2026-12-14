<?php

namespace App\Services\Relatorios;

use App\Models\CertidaoPedido;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Cartorio\LeituraMatriculaService;
use App\Support\Reports\AnexosPdf;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Reconcilia evidências já arquivadas. Nunca consulta provedor, emite ou repete ato pago. */
class ReconciliacaoRelatorioImovel
{
    /** Confirmação administrativa de reembolso REAL da origem, com comprovante arquivado. */
    public function registrarReembolso(RelatorioPedido $pedido, User $admin, float $valor, string $comprovante): void
    {
        abort_unless($admin->is_admin, 403);
        $path = AnexosPdf::caminho($comprovante, (int) $pedido->user_id);
        if ($path === null || file_get_contents($path, false, null, 0, 5) !== '%PDF-') {
            throw new RuntimeException('Comprovante PDF do reembolso ausente ou fora da conta.');
        }
        $hash = hash_file('sha256', $path);
        DB::transaction(function () use ($pedido, $admin, $valor, $comprovante, $hash) {
            $linha = RelatorioPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $comp = (array) $linha->composicao;
            if ($linha->tipo !== 'imovel' || $linha->status !== RelatorioPedido::STATUS_FALHOU
                || ! isset($comp['estorno_reconciliacao'], $comp['preco']['emolumento'])) {
                throw new RuntimeException('Pedido sem emolumento identificado pendente de reconciliação.');
            }
            $valor = round($valor, 2);
            if (isset($comp['reembolsos_cartorio'][$hash])) {
                if ((float) $comp['reembolsos_cartorio'][$hash]['valor'] !== $valor) {
                    throw new RuntimeException('Este comprovante já foi registrado com outro valor.');
                }

                return;
            }
            $jaRegistrado = array_sum(array_column((array) ($comp['reembolsos_cartorio'] ?? []), 'valor'));
            $jaDevolvido = array_sum((array) ($comp['estornos_ufs'] ?? [])) + array_sum((array) ($comp['estornos_parciais'] ?? []));
            if (! is_finite($valor) || $valor <= 0 || $valor > round((float) $comp['preco']['emolumento'] - $jaRegistrado, 2)
                || $valor > round((float) $linha->preco_cobrado - $jaDevolvido, 2)) {
                throw new RuntimeException('Valor excede o emolumento pendente ou o saldo ainda não devolvido.');
            }
            $comp['reembolsos_cartorio'][$hash] = ['valor' => $valor, 'comprovante' => $comprovante,
                'sha256' => $hash, 'confirmado_por' => (int) $admin->id, 'confirmado_em' => now()->toIso8601String()];
            // Persistência e devolução fazem parte da mesma transação e trava do pedido.
            $linha->update(['composicao' => $comp]);
            app(PedidoRelatorioImovel::class)->estornarParcial($linha, 'cartorio_reembolso_'.$hash, $valor, 'reembolso do emolumento comprovado na origem');
            $comp = (array) $linha->fresh()->composicao;
            $devolvido = array_sum((array) ($comp['estornos_ufs'] ?? [])) + array_sum((array) ($comp['estornos_parciais'] ?? []));
            $integral = round($devolvido, 2) >= round((float) $linha->preco_cobrado, 2);
            $comp['cartorio_reconciliacao'] = $integral ? 'reembolsado' : 'reembolso_parcial';
            if ($integral) {
                $comp['cartorio_reconciliado_em'] = now()->toIso8601String();
            }
            $linha->update(['composicao' => $comp, 'estornado_em' => $integral ? now() : null,
                'erro' => $integral ? 'O reembolso do cartório foi confirmado e o valor restante foi devolvido ao saldo.'
                    : 'O reembolso parcial do cartório foi devolvido ao saldo; o valor restante segue em conferência.']);
        });
    }

    /** Lotes que pediram a matrícula: a do imóvel no R2, a do imóvel do fiador no R4. */
    private function lotesCartorio(RelatorioPedido $pedido): ?array
    {
        return match ($pedido->tipo) {
            'imovel' => $pedido->lotesDa(RelatorioPedido::ETAPA_IDENTIFICACAO),
            'inquilino' => $pedido->lotesDa(ExecutarFiadorLocacao::LOTES_MATRICULA),
            default => null,
        };
    }

    public function documento(RelatorioPedido $pedido): ?array
    {
        if (($lotes = $this->lotesCartorio($pedido)) === null) {
            return null;
        }
        $resultados = ConsultaResultado::whereIn('consulta_lote_id', $lotes)
            ->whereHas('lote', fn ($q) => $q->where('user_id', $pedido->user_id))->latest('id')->get();
        foreach ($resultados as $resultado) {
            $doc = LeituraMatriculaService::documentoDoResultado($resultado);
            if ($doc && ($path = AnexosPdf::caminho($doc['path'], (int) $pedido->user_id)) !== null) {
                $inicio = file_get_contents($path, false, null, 0, 5);
                if ($inicio === '%PDF-') {
                    return $doc + ['resultado_id' => (int) $resultado->id];
                }
            }
        }

        return null;
    }

    public function reconciliar(RelatorioPedido $pedido): string
    {
        return DB::transaction(function () use ($pedido) {
            $linha = RelatorioPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $comp = (array) $linha->composicao;
            $cartorio = in_array($linha->tipo, ['imovel', 'inquilino'], true);
            if ($cartorio && $linha->estornado_em !== null && isset($comp['estorno_reconciliacao'])
                && ! isset($comp['documento_tardio']) && ($doc = $this->documento($linha)) !== null) {
                $comp['documento_tardio'] = $doc;
                $comp['cartorio_reconciliacao'] = 'documento_apos_estorno';
                $comp['cartorio_reconciliado_em'] = now()->toIso8601String();
                $linha->update(['composicao' => $comp, 'erro' => 'A matrícula chegou após o estorno e está disponível para baixar. Nenhum valor foi recobrado.']);

                return 'documento_apos_estorno';
            }
            if (! $cartorio || ! isset($comp['estorno_reconciliacao'])
                || $linha->estornado_em !== null || isset($comp['cartorio_reconciliado_em'])) {
                return 'sem_pendencia';
            }
            if (app(PagamentoCartorioRelatorio::class)->naoFoiPago($linha)) {
                app(RelatorioPedidoService::class)->estornarTotal($linha, 'cartório: não pagamento comprovado na reconciliação');
                $comp = (array) $linha->fresh()->composicao;
                $comp['cartorio_reconciliacao'] = 'nao_pago';
                $comp['cartorio_reconciliado_em'] = now()->toIso8601String();
                $linha->update(['composicao' => $comp, 'erro' => 'O pedido do cartório não foi pago. O valor restante foi devolvido ao saldo.']);

                return 'estornado';
            }
            if (($doc = $this->documento($linha)) !== null) {
                // O relatório falhou e o serviço foi devolvido: entrega só o documento já pago.
                // Não retoma consultas de vendedores nem recobra o serviço automaticamente.
                $comp['documento_tardio'] = $doc;
                $comp['cartorio_reconciliacao'] = 'documento_entregue';
                if (data_get($comp, 'preco.emolumento', data_get($comp, 'preco.emolumentos')) !== null) {
                    $comp['cartorio_reconciliado_em'] = now()->toIso8601String();
                } else {
                    $comp['cartorio_reconciliacao'] = 'intervencao';
                }
                $linha->update(['composicao' => $comp, 'erro' => 'A matrícula foi entregue e está disponível para baixar. '
                    .'O relatório não foi concluído; '.(data_get($comp, 'estornos_parciais.servico_imovel', 0) > 0
                        ? 'a parte do serviço foi devolvida ao saldo. ' : 'a parte do serviço exige conferência do preço original. ')
                    .'O emolumento que não foi reembolsado corresponde ao documento entregue.']);

                return 'documento_entregue';
            }
            $intervencao = CertidaoPedido::whereIn('consulta_lote_id', $this->lotesCartorio($linha) ?? [])
                ->where('tipo', 'registradores_matricula')->where('estado', CertidaoPedido::FALHOU)->exists();
            $comp['cartorio_reconciliacao'] = $intervencao ? 'intervencao' : 'aguardando_evidencia';
            $linha->update(['composicao' => $comp]);

            return $comp['cartorio_reconciliacao'];
        });
    }
}
