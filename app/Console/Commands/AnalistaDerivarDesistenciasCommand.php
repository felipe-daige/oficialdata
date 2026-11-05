<?php

namespace App\Console\Commands;

use App\Models\ConsultaLote;
use App\Models\EventoUso;
use App\Services\Analista\RegistrarEventoUso;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Deriva "viu o preço e foi embora": uma sessão (user + aba) com `custo_calculado`, sem lote criado
 * depois do primeiro cálculo, vira UM evento `custo_calculado_sem_executar` com as fontes da última
 * tentativa. É intenção com preço — o sinal que o analista de uso existe para pegar.
 *
 * 🔴 Uma desistência por SESSÃO, nunca por evento: o recálculo emite `custo_calculado` a cada
 * clique de checkbox, e contar por evento transformaria o agregado por fonte em contagem de clique.
 *
 * 🔴 A quietude de 30 min conta a partir do ÚLTIMO cálculo da sessão, não do primeiro (o brief
 * original dizia "mais velho que 30 min"): sessão que ainda recalcula no minuto 29 não desistiu.
 *
 * 🔴 A data de corte é calculada no PHP. O PostgreSQL daqui roda em America/Sao_Paulo e as colunas
 * são `timestamp` sem fuso gravadas em UTC; comparar com `now()` do SQL erraria 3 horas.
 */
class AnalistaDerivarDesistenciasCommand extends Command
{
    protected $signature = 'analista:derivar-desistencias';

    protected $description = 'Grava custo_calculado_sem_executar por sessão que calculou o preço e não executou';

    /**
     * Quietude exigida da sessão antes de declará-la desistente: 30 min cobre quem confere o saldo,
     * pede ok ao sócio ou volta do café; antes disso ainda pode executar e viraria falso positivo.
     */
    public const JANELA_MINUTOS = 30;

    public function handle(RegistrarEventoUso $registrar): int
    {
        $corte = now()->subMinutes(self::JANELA_MINUTOS);
        $gravadas = 0;

        // Última atividade da sessão antes do corte: sessão que ainda recalcula não desistiu.
        $sessoes = EventoUso::query()
            ->where('tipo', EventoUso::CUSTO_CALCULADO)
            ->whereNotNull('user_id')->whereNotNull('sessao_id')
            ->groupBy('user_id', 'sessao_id')
            ->havingRaw('max(criado_em) < ?', [$corte])
            ->select('user_id', 'sessao_id', DB::raw('min(criado_em) as primeiro'), DB::raw('max(id) as ultimo_id'))
            ->get();

        foreach ($sessoes as $s) {
            $jaGravada = EventoUso::where('tipo', EventoUso::CUSTO_SEM_EXECUTAR)
                ->where('user_id', $s->user_id)->where('sessao_id', $s->sessao_id)->exists();
            if ($jaGravada) {
                continue;
            }

            // O lote pertence à sessão pelo tab_id (o sessao_id do cálculo É o tab_id da aba): quem
            // precifica uma combinação cara numa aba e roda uma barata em outra abandonou a cara.
            // Só lote SEM tab_id (antigo/API) cai na regra frouxa de usuário + tempo.
            $executou = ConsultaLote::where('user_id', $s->user_id)
                ->where(fn ($q) => $q->where('tab_id', $s->sessao_id)
                    ->orWhere(fn ($q2) => $q2->whereNull('tab_id')->where('created_at', '>=', $s->primeiro)))
                ->exists();
            if ($executou) {
                continue;
            }

            $ultimo = EventoUso::find($s->ultimo_id);
            $registrar->registrar(
                $ultimo->user,
                EventoUso::CUSTO_SEM_EXECUTAR,
                ['fontes' => $ultimo->contexto['fontes'] ?? [], 'quantidade' => $ultimo->contexto['quantidade'] ?? null]
                    + array_filter(['valor_exibido' => $ultimo->contexto['valor_exibido'] ?? null], fn ($v) => $v !== null),
                null,
                $s->sessao_id,
            );
            $gravadas++;
        }

        $this->info("Desistências derivadas: {$gravadas}");

        return self::SUCCESS;
    }
}
