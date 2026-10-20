<?php

namespace App\Services\Admin;

use App\Services\Monitoramento\RegistroExecucaoMonitoramento as Execucao;
use App\Support\NomeFonte;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * A metade da trilha admin (`/app/admin/consultas`) que não é lote: as execuções do monitoramento
 * de processo, da vigilância de parte e da varredura de OAB (`monitoramento_execucoes`).
 *
 * Mora fora da `TrilhaConsultasService` porque a unidade é outra — lá é o PEDIDO, com fontes dentro;
 * aqui é UMA verificação automática, sem pedido, sem autor e sem débito próprio no lote.
 */
class TrilhaMonitoramentoService
{
    public const PAGINA = 'pagina_monitoramento';

    /**
     * Lote, resultado e código são vocabulário do lote de consulta. Com algum deles marcado o
     * operador está atrás de um pedido, e misturar varreduras na resposta só atrapalharia.
     */
    public function aplicavel(array $filtros): bool
    {
        return ! filled($filtros['lote'] ?? null)
            && ! filled($filtros['status'] ?? null)
            && ! filled($filtros['codigo'] ?? null);
    }

    /** @param  array<string, mixed>  $filtros  user, fonte, de, ate, q — os mesmos da trilha */
    public function execucoes(array $filtros, int $porPagina = 25): LengthAwarePaginator
    {
        $q = DB::table('monitoramento_execucoes as e')
            ->join('users as u', 'u.id', '=', 'e.user_id')
            ->select('e.*', 'u.name as user_nome', 'u.email as user_email');

        if (filled($filtros['user'] ?? null)) {
            // O monitoramento é da CONTA e roda sozinho: não há assento que tenha "apertado". Por
            // isso o recorte é o mesmo nos dois escopos — o dono do caixa a que a pessoa pertence.
            $user = (int) $filtros['user'];
            $q->where(fn ($w) => $w->where('e.user_id', $user)
                ->orWhereIn('e.user_id', DB::table('accounts as conta')
                    ->join('account_members as vinculo', 'vinculo.account_id', '=', 'conta.id')
                    ->where('vinculo.user_id', $user)
                    ->select('conta.owner_user_id')));
        }
        if (filled($filtros['fonte'] ?? null)) {
            $q->where('e.fonte_chave', (string) $filtros['fonte']);
        }
        if (filled($filtros['de'] ?? null)) {
            $q->where('e.created_at', '>=', $filtros['de'].' 00:00:00');
        }
        if (filled($filtros['ate'] ?? null)) {
            $q->where('e.created_at', '<=', $filtros['ate'].' 23:59:59');
        }
        if (filled($filtros['q'] ?? null)) {
            $termo = (string) $filtros['q'];
            $digitos = (string) preg_replace('/\D/', '', $termo);
            $q->where(fn ($w) => $w->where('e.alvo_rotulo', 'ilike', '%'.$termo.'%')
                ->orWhere('u.email', 'ilike', '%'.$termo.'%')
                // O número CNJ é gravado formatado; o operador cola só os dígitos.
                ->when(strlen($digitos) >= 5, fn ($w) => $w->orWhereRaw(
                    "regexp_replace(coalesce(e.alvo_rotulo, ''), '[^0-9]', '', 'g') LIKE ?", ['%'.$digitos.'%'])));
        }

        return $q->orderByDesc('e.created_at')->orderByDesc('e.id')
            ->paginate($porPagina, ['*'], self::PAGINA)
            ->through(fn (object $r) => $this->montar($r));
    }

    /** @return \Illuminate\Support\Collection<string, string> chave → nome, para o filtro de fonte */
    public function fontes(): \Illuminate\Support\Collection
    {
        return DB::table('monitoramento_execucoes')->whereNotNull('fonte_chave')->distinct()->pluck('fonte_chave')
            ->mapWithKeys(fn (string $chave) => [$chave => $this->nomeFonte($chave)]);
    }

    private function montar(object $r): object
    {
        $detalhes = json_decode((string) $r->detalhes, true) ?: [];
        $r->detalhes = $detalhes;
        $r->tipo_rotulo = match ($r->tipo) {
            Execucao::TIPO_PROCESSO => ($detalhes['monitorado'] ?? true) ? 'Processo monitorado' : 'Consulta de processo',
            Execucao::TIPO_PARTE => 'Parte monitorada',
            Execucao::TIPO_OAB => 'OAB monitorada',
            default => $r->tipo,
        };
        $r->fonte_nome = $r->fonte_chave ? $this->nomeFonte($r->fonte_chave) : '—';
        $r->desfecho_rotulo = $this->rotuloDesfecho($r->tipo, $r->desfecho, (int) $r->novidades, $detalhes);

        return $r;
    }

    private function nomeFonte(string $chave): string
    {
        return $chave === 'djen' ? 'DJEN (comunicações processuais)' : NomeFonte::de($chave);
    }

    private function rotuloDesfecho(string $tipo, string $desfecho, int $novidades, array $detalhes): string
    {
        $novas = match ($tipo) {
            Execucao::TIPO_PARTE => $novidades === 1 ? '1 processo novo' : "{$novidades} processos novos",
            Execucao::TIPO_OAB => $novidades === 1 ? '1 comunicação nova' : "{$novidades} comunicações novas",
            default => $novidades === 1 ? '1 movimentação nova' : "{$novidades} movimentações novas",
        };

        return match ($desfecho) {
            Execucao::NOVIDADE => $novas,
            Execucao::SEM_NOVIDADE => 'sem novidade',
            Execucao::NAO_LOCALIZADO => 'não localizado no tribunal',
            Execucao::SEM_RESPOSTA => ($tipo === Execucao::TIPO_OAB ? 'DJEN não respondeu' : 'tribunal não respondeu')
                .($novidades > 0 ? " · {$novas} antes da falha" : ''),
            Execucao::INDISPONIVEL => 'tribunal fora do ar · adiado',
            Execucao::SEM_PROCESSOS => 'nenhum processo retornado',
            Execucao::NAO_EXECUTADA => 'não executada · '.match ($detalhes['motivo'] ?? null) {
                'cobertura' => 'tribunal fora do ar',
                'documento' => 'documento inválido',
                default => 'sem cota ou sem documento',
            },
            default => $desfecho,
        };
    }
}
