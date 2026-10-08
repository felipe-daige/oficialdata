<?php

namespace App\Console\Commands;

use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Services\Consultas\TitularAutomatico;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Roda o titular automático (pacote D) nas buscas de telefone e placa feitas ANTES dele existir.
 * Mesma regra do job — `TitularAutomatico::aposResultado` —, então pula API, PF sem finalidade,
 * próprio alvo e e-mail igual. docs/produtos/consulta-cnpj/titular-automatico.md
 *
 * Sem --aplicar é ENSAIO: roda dentro de uma transação desfeita e só lista quem criaria.
 *
 *   php artisan titular:retroativo
 *   php artisan titular:retroativo --aplicar
 */
class TitularRetroativoCommand extends Command
{
    protected $signature = 'titular:retroativo'
        .' {--user= : restringe a um usuário (dono da conta)}'
        .' {--aplicar : grava (sem isto é ENSAIO, só mostra o que faria)}';

    protected $description = 'Guarda como participante o titular do telefone / dono da placa das buscas antigas';

    public function handle(TitularAutomatico $automatico): int
    {
        $aplicar = (bool) $this->option('aplicar');
        $fontes = ['titular_telefone', 'confirmacao_veicular'];

        $resultados = ConsultaResultado::query()
            ->with('lote:id,user_id')
            ->where('status', ConsultaResultado::STATUS_SUCESSO)
            ->where(fn ($q) => $q->whereRaw("jsonb_exists(resultado_dados, 'titular_telefone')")
                ->orWhereRaw("jsonb_exists(resultado_dados, 'confirmacao_veicular')"))
            ->when($this->option('user'), fn ($q, $u) => $q->whereHas('lote', fn ($l) => $l->where('user_id', (int) $u)))
            ->orderBy('id')
            ->get();

        DB::beginTransaction();
        $antes = Participante::max('id') ?? 0;

        foreach ($resultados as $r) {
            $alvoTipo = $r->participante_id ? 'participante' : 'cliente';
            $alvoId = (int) ($r->participante_id ?: $r->cliente_id);
            if ($alvoId <= 0) {
                continue;
            }
            foreach ($fontes as $fonte) {
                if (! is_array($r->resultado_dados[$fonte] ?? null)) {
                    continue;
                }
                // Formato do job: [chave => bloco].
                $automatico->aposResultado((int) $r->consulta_lote_id, $alvoTipo, $alvoId,
                    new ResultadoFonte($fonte, [$fonte => $r->resultado_dados[$fonte]], ConsultaResultado::STATUS_SUCESSO));
            }
        }

        $criados = Participante::where('id', '>', $antes)->orderBy('id')->get(['id', 'user_id', 'cliente_id', 'documento', 'razao_social']);
        foreach ($criados as $p) {
            $this->line(sprintf('user %d · %s · %s → cliente #%d', $p->user_id, $p->documento, $p->razao_social, $p->cliente_id));
        }

        $aplicar ? DB::commit() : DB::rollBack();
        $this->info(($aplicar ? 'Criados: ' : 'Seriam criados (ensaio): ').$criados->count().' de '.$resultados->count().' buscas lidas.');

        return self::SUCCESS;
    }
}
