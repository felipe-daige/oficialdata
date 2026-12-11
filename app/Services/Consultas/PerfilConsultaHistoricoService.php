<?php

namespace App\Services\Consultas;

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Support\Cnpj;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Read-side das últimas consultas de um CNPJ nos perfis de Cliente/Participante.
 *
 * Lista os lotes de consulta (lote + resultado) do documento. Os snapshots de Clearance
 * NF-e/CT-e saíram com a área fiscal em 10/12/2026.
 */
class PerfilConsultaHistoricoService
{
    private const ITENS_POR_PAGINA = 5;

    private const NOME_PAGINA = 'consultas_page';

    public function paraCliente(
        Cliente $cliente,
        int $porPagina = self::ITENS_POR_PAGINA,
        ?int $pagina = null,
    ): LengthAwarePaginator {
        return $this->montar(
            (int) $cliente->user_id,
            Cnpj::digitos((string) $cliente->documento),
            (int) $cliente->id,
            $porPagina,
            $pagina,
        );
    }

    public function paraParticipante(
        Participante $participante,
        int $porPagina = self::ITENS_POR_PAGINA,
        ?int $pagina = null,
    ): LengthAwarePaginator {
        return $this->montar(
            (int) $participante->user_id,
            Cnpj::digitos((string) $participante->documento),
            null,
            $porPagina,
            $pagina,
        );
    }

    private function montar(
        int $userId,
        string $documento,
        ?int $clienteId,
        int $porPagina,
        ?int $pagina,
    ): LengthAwarePaginator {
        $porPagina = max(1, min($porPagina, 20));
        $pagina = max(1, $pagina ?? LengthAwarePaginator::resolveCurrentPage(self::NOME_PAGINA));
        $quantidadeNecessaria = $pagina * $porPagina;

        [$historicoCnpj, $total] = $this->consultasCnpj($userId, $documento, $quantidadeNecessaria);
        $ultimaPagina = max(1, (int) ceil($total / $porPagina));
        $pagina = min($pagina, $ultimaPagina);

        $itens = $historicoCnpj
            ->sortByDesc(fn (array $item) => $item['consultado_em']?->getTimestamp() ?? 0)
            ->slice(($pagina - 1) * $porPagina, $porPagina)
            ->values();

        return (new LengthAwarePaginator(
            $itens,
            $total,
            $porPagina,
            $pagina,
            [
                'path' => request()->url(),
                'pageName' => self::NOME_PAGINA,
            ],
        ))->withQueryString()->fragment('historico-consultas-perfil');
    }

    /**
     * Consulta de alvo (CNPJ ou CPF). Aceita 11 dígitos: as fontes PF são consultadas e
     * gravadas no mesmo lote/resultado, e travar em 14 escondia o histórico inteiro de todo
     * perfil de pessoa física.
     *
     * @return array{0: Collection, 1: int}
     */
    private function consultasCnpj(int $userId, string $documento, int $limite): array
    {
        if (! in_array(strlen($documento), [11, 14], true)) {
            return [collect(), 0];
        }

        $participanteIds = Participante::query()
            ->where('user_id', $userId)
            ->where('documento', $documento)
            ->pluck('id');
        $clienteIds = Cliente::query()
            ->where('user_id', $userId)
            ->where('documento', $documento)
            ->pluck('id');

        $query = ConsultaLote::query()
            ->where('user_id', $userId)
            ->where(function ($query) use ($participanteIds, $clienteIds) {
                $query->whereHas('resultados', function ($resultados) use ($participanteIds, $clienteIds) {
                    $resultados->where(function ($alvos) use ($participanteIds, $clienteIds) {
                        if ($participanteIds->isNotEmpty()) {
                            $alvos->whereIn('participante_id', $participanteIds);
                        }
                        if ($clienteIds->isNotEmpty()) {
                            $metodo = $participanteIds->isNotEmpty() ? 'orWhereIn' : 'whereIn';
                            $alvos->{$metodo}('cliente_id', $clienteIds);
                        }
                    });
                });

                // Preserva consultas do participante que ainda não produziram a primeira fonte.
                if ($participanteIds->isNotEmpty()) {
                    $query->orWhereHas('participantes', fn ($participantes) => $participantes->whereIn('participantes.id', $participanteIds));
                }
            });

        $total = (clone $query)->count();
        $lotes = $query
            ->with([
                'plano:id,nome,codigo',
                'resultados' => function ($resultados) use ($participanteIds, $clienteIds) {
                    $resultados->where(function ($alvos) use ($participanteIds, $clienteIds) {
                        if ($participanteIds->isNotEmpty()) {
                            $alvos->whereIn('participante_id', $participanteIds);
                        }
                        if ($clienteIds->isNotEmpty()) {
                            $metodo = $participanteIds->isNotEmpty() ? 'orWhereIn' : 'whereIn';
                            $alvos->{$metodo}('cliente_id', $clienteIds);
                        }
                    })->orderByDesc('consultado_em');
                },
            ])
            ->orderByDesc('created_at')
            ->limit($limite)
            ->get();

        $itens = $lotes->map(function (ConsultaLote $lote) {
            /** @var ConsultaResultado|null $resultado */
            $resultado = $lote->resultados->first();
            $statusLote = ConsultaLote::normalizeStatus($lote->status);
            $status = in_array($statusLote, [ConsultaLote::STATUS_PROCESSANDO, ConsultaLote::STATUS_ERRO], true)
                ? $statusLote
                : ($resultado?->status ?? $statusLote);
            $statusMeta = $this->statusCnpj($status);
            $plano = $lote->plano?->nome;

            return [
                'tipo' => 'cnpj',
                'origem_label' => 'Consulta CNPJ',
                'origem_hex' => '#4338ca',
                'titulo' => $plano ?: 'Regularidade cadastral e fiscal',
                'descricao' => 'Lote #'.$lote->id,
                'identificador' => null,
                'status_label' => $statusMeta['label'],
                'status_hex' => $statusMeta['hex'],
                'consultado_em' => $resultado?->consultado_em ?? $lote->processado_em ?? $lote->created_at,
                'url' => '/app/consulta/lote/'.$lote->id,
            ];
        });

        return [$itens, $total];
    }

    private function statusCnpj(string $status): array
    {
        return match ($status) {
            ConsultaResultado::STATUS_SUCESSO, ConsultaLote::STATUS_FINALIZADO, ConsultaLote::STATUS_CONCLUIDO => ['label' => 'Concluída', 'hex' => '#047857'],
            ConsultaResultado::STATUS_ERRO, ConsultaResultado::STATUS_TIMEOUT => ['label' => $status === ConsultaResultado::STATUS_TIMEOUT ? 'Timeout' : 'Erro', 'hex' => '#dc2626'],
            ConsultaLote::STATUS_PROCESSANDO => ['label' => 'Em andamento', 'hex' => '#4338ca'],
            default => ['label' => 'Pendente', 'hex' => '#6b7280'],
        };
    }

}
