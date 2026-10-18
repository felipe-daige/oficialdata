<?php

namespace App\Services\Consultas;

use App\Models\ConsultaLote;
use App\Support\Consultas\MarcaCnd;
use App\Support\Uf;

/** Estado de todos os lotes da compra; leitura local, sempre limitada ao dono do lote. */
class CndEstadualMultiUfPresenter
{
    public function snapshot(ConsultaLote $lote): array
    {
        $grupo = $lote->resultado_resumo['cnd_multiuf'] ?? null;
        if (! is_array($grupo) || empty($grupo['grupo'])) {
            return ['itens' => [], 'pendente' => false];
        }
        $lotes = ConsultaLote::where('user_id', $lote->user_id)
            ->where('resultado_resumo->cnd_multiuf->grupo', $grupo['grupo'])
            ->withCount(['resultados as processados' => fn ($q) => $q->whereIn('status', ['sucesso', 'erro', 'timeout'])])
            ->orderBy('id')->get()->keyBy(fn ($l) => $l->resultado_resumo['cnd_multiuf']['uf']);
        $itens = [];
        foreach ($grupo['linhas'] ?? [] as $linha) {
            $uf = $linha['uf'];
            $atual = $lotes->get($uf);
            $status = $atual ? ConsultaLote::normalizeStatus($atual->status) : 'indisponivel';
            $estado = match ($status) {
                'finalizado' => 'concluido', 'erro', 'timeout' => 'erro',
                'processando' => 'processando', 'pendente' => 'pendente', default => 'indisponivel',
            };
            $itens[] = [
                'uf' => $uf, 'nome' => $uf === 'outras' ? 'Demais fontes' : Uf::nome($uf),
                'marca' => MarcaCnd::para('cnd_estadual', ['uf' => $uf]),
                'estado' => $estado,
                'label' => match ($estado) {
                    'concluido' => 'Consulta concluída', 'erro' => 'Falha na consulta',
                    'processando' => 'Em processamento', 'pendente' => 'Na fila', default => 'Não consultada',
                },
                'total' => (int) ($atual?->total_participantes ?? 0),
                'processados' => min((int) ($atual?->processados ?? 0), (int) ($atual?->total_participantes ?? 0)),
                'detalhe' => $atual ? null : implode(' ', $linha['exclusoes'] ?? []).' Sem cobrança.',
                'url' => $atual ? route('app.consulta.lote.show', $atual->id) : null,
                'atual' => $atual?->id === $lote->id,
            ];
        }

        return ['itens' => $itens, 'pendente' => collect($itens)->contains(fn ($i) => in_array($i['estado'], ['processando', 'pendente'], true))];
    }
}
