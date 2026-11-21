<?php

namespace App\Services\Admin;

use App\Support\TelaOrigemConsulta;
use Illuminate\Support\Facades\DB;

/** Contagens por registro persistido, em lote para todas as contas da página. */
class UsoContas
{
    public function porTitulares(array $titulares): array
    {
        if ($titulares === []) {
            return [];
        }
        $usuarios = [];
        foreach ($titulares as $id) {
            $usuarios[$id] = $id;
        }
        foreach (DB::table('account_members as m')->join('accounts as a', 'a.id', '=', 'm.account_id')
            ->whereIn('a.owner_user_id', $titulares)->get(['m.user_id', 'a.owner_user_id']) as $membro) {
            $usuarios[$membro->user_id] = $membro->owner_user_id;
        }
        $origens = ['consultas', 'api', 'investigacao', 'processos', 'patrimonio', 'monitoramento_cnpj',
            'monitoramento_auto', 'vigilancia', 'renovacao_certidao', 'clearance', 'cadastros',
            'dashboard', 'assistente', 'relatorio', 'suporte', 'outra', 'sem_origem'];
        $rotulos = fn ($origem) => match ($origem) {
            'relatorio' => 'Etapas de relatórios',
            'sem_origem' => 'Origem não registrada',
            default => TelaOrigemConsulta::rotulo($origem),
        };
        $resultado = [];
        foreach ($titulares as $id) {
            $resultado[$id] = [
                'consultas' => array_fill_keys($origens, 0),
                'verificacoes' => ['oab' => 0, 'processo' => 0, 'parte' => 0],
                'criados' => [],
            ];
        }
        // Lotes pertencem ao caixa do titular; não somar outra vez os membros.
        foreach (DB::table('consulta_lotes')->whereIn('user_id', $titulares)
            ->where('created_at', '>=', now()->subDays(30))
            ->selectRaw("user_id, COALESCE(NULLIF(origem, ''), 'sem_origem') as origem, count(*) as total")
            ->groupByRaw("user_id, COALESCE(NULLIF(origem, ''), 'sem_origem')")->get() as $linha) {
            $resultado[$linha->user_id]['consultas'][$linha->origem] = (int) $linha->total;
        }
        foreach (DB::table('monitoramento_execucoes')->whereIn('user_id', array_keys($usuarios))
            ->where('created_at', '>=', now()->subDays(30))->where('desfecho', '<>', 'nao_executada')
            ->selectRaw('user_id, tipo, count(*) as total')->groupBy('user_id', 'tipo')->get() as $linha) {
            $dono = $usuarios[$linha->user_id];
            $resultado[$dono]['verificacoes'][$linha->tipo] = ($resultado[$dono]['verificacoes'][$linha->tipo] ?? 0) + (int) $linha->total;
        }
        foreach ([
            'investigacoes' => 'Investigações criadas',
            'relatorio_pedidos' => 'Relatórios pedidos',
            'matricula_leituras' => 'Leituras de matrícula pedidas',
            'efd_importacoes' => 'Importações EFD',
            'xml_importacoes' => 'Importações XML',
            'calculos_atualizacao' => 'Cálculos de atualização salvos',
            'calculos_custo_processo' => 'Cálculos de custo salvos',
        ] as $tabela => $rotulo) {
            foreach ($titulares as $id) {
                $resultado[$id]['criados'][$rotulo] = 0;
            }
            foreach (DB::table($tabela)->whereIn('user_id', array_keys($usuarios))
                ->where('created_at', '>=', now()->subDays(30))->selectRaw('user_id, count(*) as total')
                ->groupBy('user_id')->get() as $linha) {
                $resultado[$usuarios[$linha->user_id]]['criados'][$rotulo] += (int) $linha->total;
            }
        }
        foreach ($resultado as &$uso) {
            $uso['total'] = array_sum($uso['consultas']) + array_sum($uso['verificacoes']);
            $uso['consultas'] = collect($uso['consultas'])->mapWithKeys(fn ($n, $chave) => [$rotulos($chave) => $n])->all();
            $uso['verificacoes'] = collect($uso['verificacoes'])->mapWithKeys(fn ($n, $chave) => [match ($chave) {
                'oab' => 'Varreduras de OAB', 'processo' => 'Verificações de processos',
                'parte' => 'Vigilância de partes', default => $chave,
            } => $n])->all();
        }

        return $resultado;
    }
}
