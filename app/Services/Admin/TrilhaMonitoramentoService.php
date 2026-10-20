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

    /** Situação do alvo AGORA, não na hora da verificação (`monitoramento_situacao`). */
    public const SITUACOES = ['ativo', 'pausado', 'encerrado'];

    /**
     * Se o alvo daquela linha ainda é acompanhado. A linha é história e fica (a verificação
     * aconteceu, e pode ter cobrado); sem isto a trilha seguia dizendo "OAB monitorada" para a OAB
     * que o cliente já tinha removido (20/10/2026).
     *
     * Cada tipo para de um jeito: a OAB é APAGADA, o processo desliga `monitorado` (ou é arquivado
     * ou excluído), a vigilância vira `cancelada`. Alvo que sumiu da tabela também é encerrado.
     * Pausa é o que volta sozinho: processo sem saldo (segue `monitorado`) e vigilância `pausada`.
     * Consulta única de processo (`detalhes.monitorado = false`) nunca foi monitoramento: NULL.
     */
    private const SITUACAO_SQL = "CASE
        WHEN e.tipo = 'oab' THEN CASE WHEN EXISTS (SELECT 1 FROM oabs_monitoradas o WHERE o.id = e.alvo_id)
            THEN 'ativo' ELSE 'encerrado' END
        WHEN e.tipo = 'parte' THEN coalesce((SELECT CASE v.status WHEN 'ativa' THEN 'ativo' WHEN 'pausada' THEN 'pausado'
            ELSE 'encerrado' END FROM vigilancias_parte v WHERE v.id = e.alvo_id), 'encerrado')
        WHEN e.tipo = 'processo' AND e.detalhes->>'monitorado' = 'false' THEN NULL
        WHEN e.tipo = 'processo' THEN coalesce((SELECT CASE
            WHEN p.arquivado_em IS NOT NULL OR p.excluido_em IS NOT NULL OR NOT p.monitorado THEN 'encerrado'
            WHEN p.monitoramento_pausado_motivo = 'saldo' THEN 'pausado'
            ELSE 'ativo' END FROM processos p WHERE p.id = e.alvo_id), 'encerrado')
    END";

    /**
     * Quando o processo parou. `monitorado_ate` só vale se for posterior à última ativação
     * (`monitorado_desde` renasce a cada ativação, `monitorado_ate` não é limpo); arquivar não o
     * carimba, então a data cai no arquivamento. A OAB apagada e a vigilância cancelada não
     * guardam a hora: sem data, em vez de chutar.
     */
    private const ENCERRADO_EM_SQL = "CASE WHEN e.tipo = 'processo' THEN (SELECT CASE
            WHEN p.monitorado AND p.arquivado_em IS NULL AND p.excluido_em IS NULL THEN NULL
            WHEN p.monitorado_ate >= coalesce(p.monitorado_desde, p.monitorado_ate) THEN p.monitorado_ate
            ELSE coalesce(p.excluido_em, p.arquivado_em) END FROM processos p WHERE p.id = e.alvo_id)
    END";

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

    /** @param  array<string, mixed>  $filtros  user, fonte, de, ate, q (os da trilha), monitoramento_tipo e monitoramento_situacao */
    public function execucoes(array $filtros, int $porPagina = 25): LengthAwarePaginator
    {
        return $this->base($filtros)
            ->select('e.*', 'u.name as user_nome', 'u.email as user_email')
            ->selectRaw(self::SITUACAO_SQL.' AS situacao_alvo')
            ->selectRaw(self::ENCERRADO_EM_SQL.' AS encerrado_em')
            ->orderByDesc('e.created_at')->orderByDesc('e.id')
            ->paginate($porPagina, ['*'], self::PAGINA)
            ->through(fn (object $r) => $this->montar($r));
    }

    /**
     * Os números do período, sobre o MESMO recorte da lista — um total que ignorasse o filtro de
     * pessoa contaria o escritório errado.
     */
    public function resumo(array $filtros): object
    {
        $r = $this->base($filtros)->selectRaw("
            count(*) AS verificacoes,
            count(*) FILTER (WHERE e.desfecho = 'novidade') AS com_novidade,
            count(*) FILTER (WHERE e.desfecho IN ('sem_resposta', 'indisponivel', 'nao_executada')) AS sem_resposta,
            coalesce(sum(e.valor_cobrado), 0) AS cobrado,
            coalesce(sum(e.valor_estornado), 0) AS estornado,
            count(*) FILTER (WHERE e.valor_cobrado IS NULL) AS sem_valor
        ")->first();

        $r->liquido = round((float) $r->cobrado - (float) $r->estornado, 2);

        // Alvos distintos do recorte, pela situação de agora: a OAB removida com 12 verificações
        // é UM alvo encerrado.
        $alvos = DB::query()->fromSub(
            $this->base($filtros)->selectRaw(self::SITUACAO_SQL.' AS situacao')->distinct()->addSelect('e.tipo', 'e.alvo_id'),
            'a'
        )->selectRaw("
            count(*) FILTER (WHERE situacao = 'ativo') AS ativos,
            count(*) FILTER (WHERE situacao = 'pausado') AS pausados,
            count(*) FILTER (WHERE situacao = 'encerrado') AS encerrados
        ")->first();
        $r->alvos_ativos = (int) $alvos->ativos;
        $r->alvos_pausados = (int) $alvos->pausados;
        $r->alvos_encerrados = (int) $alvos->encerrados;

        return $r;
    }

    private function base(array $filtros): \Illuminate\Database\Query\Builder
    {
        $q = DB::table('monitoramento_execucoes as e')->join('users as u', 'u.id', '=', 'e.user_id');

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
        if (filled($filtros['monitoramento_tipo'] ?? null)) {
            $q->where('e.tipo', (string) $filtros['monitoramento_tipo']);
        }
        if (in_array($filtros['monitoramento_situacao'] ?? null, self::SITUACOES, true)) {
            $q->whereRaw(self::SITUACAO_SQL.' = ?', [$filtros['monitoramento_situacao']]);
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

        return $q;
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
        $r->valor_cobrado = $r->valor_cobrado !== null ? (float) $r->valor_cobrado : null;
        $r->valor_estornado = (float) $r->valor_estornado;
        $r->cobranca_rotulo = match ($r->cobranca) {
            Execucao::COBRANCA_VERIFICACAO => 'por verificação',
            Execucao::COBRANCA_FRANQUIA => 'franquia do plano',
            Execucao::COBRANCA_MENSALIDADE => 'mensalidade de 30 dias',
            Execucao::COBRANCA_MENSALIDADE_VIGENTE => 'mês já pago',
            Execucao::COBRANCA_SEM_CUSTO => 'preço zero',
            Execucao::COBRANCA_CONSULTA_UNICA => 'consulta única',
            Execucao::COBRANCA_COTA_PLANO => 'incluso no plano',
            Execucao::COBRANCA_CONTINUACAO => 'continuação já paga',
            // Linha anterior à anotação, ou débito que expirou antes de a varredura terminar.
            default => 'valor não registrado',
        };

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
