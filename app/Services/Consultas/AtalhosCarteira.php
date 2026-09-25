<?php

namespace App\Services\Consultas;

use App\Models\Certidao;
use App\Models\Cliente;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * "Da sua carteira, quem pede atenção" — etapa 1 da consulta pelo alvo. Só lê.
 *
 * - vencendo: a certidão MAIS RECENTE de cada (alvo, tipo) vence em [hoje, hoje+15] (datas do PHP,
 *   em São Paulo — nunca CURRENT_DATE do banco, que carimba em SP numa coluna naive).
 * - com_apontamento: a mais recente de algum tipo é "Positiva" exata (com efeitos de negativa não
 *   é apontamento).
 * - nunca_consultados: cliente (sem a empresa própria) sem nenhuma linha em consulta_resultados.
 *   Participante fica de fora de propósito: a maioria vem do SPED e nunca foi alvo de ninguém.
 */
class AtalhosCarteira
{
    public const JANELA_DIAS = 15;

    public const LIMITE_REFS = 50;

    public function montar(int $userId, CarbonImmutable $hojeSp): array
    {
        $ultimas = $this->ultimasPorAlvoETipo($userId);

        $fim = $hojeSp->addDays(self::JANELA_DIAS)->toDateString();
        $hoje = $hojeSp->toDateString();

        $vencendo = $ultimas->filter(fn ($c) => $c->valida_ate !== null && $c->valida_ate >= $hoje && $c->valida_ate <= $fim)
            ->sortBy('valida_ate');
        $apontamento = $ultimas->filter(fn ($c) => mb_strtolower(trim((string) $c->status)) === 'positiva');

        $diasMaisProximo = $vencendo->isEmpty()
            ? null
            : (int) $hojeSp->diffInDays(CarbonImmutable::parse($vencendo->first()->valida_ate));

        return [
            'vencendo' => $this->conjunto($vencendo->map(fn ($c) => $this->ref($c))) + ['dias_mais_proximo' => $diasMaisProximo],
            'com_apontamento' => $this->conjunto($apontamento->map(fn ($c) => $this->ref($c))),
            'nunca_consultados' => $this->conjunto($this->clientesNuncaConsultados($userId)),
        ];
    }

    /** Uma linha por (alvo, tipo): a de maior `valida_ate`, desempatada por id. */
    private function ultimasPorAlvoETipo(int $userId)
    {
        return Certidao::query()
            ->where('certidoes.user_id', $userId)
            ->where(fn ($q) => $q->whereNotNull('cliente_id')->orWhereNotNull('participante_id'))
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('certidoes as mais_nova')
                    ->whereColumn('mais_nova.user_id', 'certidoes.user_id')
                    ->whereColumn('mais_nova.alvo_tipo', 'certidoes.alvo_tipo')
                    ->whereColumn('mais_nova.tipo', 'certidoes.tipo')
                    ->whereRaw('coalesce(mais_nova.cliente_id, 0) = coalesce(certidoes.cliente_id, 0)')
                    ->whereRaw('coalesce(mais_nova.participante_id, 0) = coalesce(certidoes.participante_id, 0)')
                    ->whereRaw("(coalesce(mais_nova.valida_ate, '1900-01-01'), mais_nova.id) > (coalesce(certidoes.valida_ate, '1900-01-01'), certidoes.id)");
            })
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('clientes')
                    ->whereColumn('clientes.id', 'certidoes.cliente_id')
                    ->where('clientes.is_empresa_propria', true);
            })
            ->get(['certidoes.id', 'alvo_tipo', 'cliente_id', 'participante_id', 'tipo', 'status', 'valida_ate'])
            ->each(fn ($c) => $c->valida_ate = $c->valida_ate ? CarbonImmutable::parse($c->valida_ate)->toDateString() : null);
    }

    private function clientesNuncaConsultados(int $userId)
    {
        return Cliente::where('user_id', $userId)
            ->where(fn ($q) => $q->where('is_empresa_propria', false)->orWhereNull('is_empresa_propria'))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('consulta_resultados')->whereColumn('consulta_resultados.cliente_id', 'clientes.id'))
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => "cliente:{$id}");
    }

    private function ref($c): string
    {
        return $c->cliente_id ? "cliente:{$c->cliente_id}" : "participante:{$c->participante_id}";
    }

    private function conjunto($refs): array
    {
        $unicos = $refs->unique()->values();

        return ['total' => $unicos->count(), 'refs' => $unicos->take(self::LIMITE_REFS)->all()];
    }
}
