<?php

namespace App\Services\Monitoramento;

use App\Models\Processo;
use App\Models\ProcessoAlteracao;
use App\Services\AlertaCentralService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Converte alterações cadastrais detectadas em alerta.
 *
 * A trilha `processo_alteracoes` existe porque a fonte devolve só o ESTADO ATUAL: quando o feito
 * muda de vara, troca de juiz ou tem o valor retificado, o `UPDATE` apagava a evidência. Detectar
 * e não avisar resolve metade do problema — **redistribuição de competência é fato processual e o
 * e-SAJ frequentemente NÃO publica movimentação correspondente**, então este é o único canal por
 * onde o usuário fica sabendo.
 *
 * Mesma granularidade do `NotificadorMovimentacoes`: **um alerta por PROCESSO**, com o card
 * levando à timeline daquele processo.
 *
 * Spec: docs/verticais/advocacia/feats/digest-e-alertas.md
 */
class NotificadorAlteracoes
{
    public function __construct(
        private AlertaCentralService $alertas,
        private AgendarAvisosProcessuais $avisosPersonalizados,
    ) {}

    /**
     * Notifica as alterações ainda não avisadas de UM processo.
     *
     * @return int quantas alterações entraram no aviso
     */
    public function notificarProcesso(Processo $processo): int
    {
        $pendentes = $processo->alteracoes()
            ->whereNull('notificada_em')
            ->get();

        if ($pendentes->isEmpty()) {
            return 0;
        }

        $urgentes = $pendentes->filter(fn (ProcessoAlteracao $a) => $a->severidade() === 'alta');

        $avisosAtivos = $this->avisosPersonalizados->ativoPara($processo->user);
        $registrar = function () use ($processo, $pendentes, $urgentes, $avisosAtivos) {
            $alerta = $this->alertas->registrarAlertaMonitoramento([
                'user_id' => $processo->user_id,
                'tipo' => $urgentes->isNotEmpty() ? 'processo_competencia_alterada' : 'processo_dados_alterados',
                // Competência acorda; o resto espera o digest do dia.
                'severidade' => $urgentes->isNotEmpty() ? 'alta' : 'baixa',
                'titulo' => $this->titulo($processo, $urgentes),
                'descricao' => $this->descricao($processo, $pendentes),
                'participante_id' => $processo->participante_id,
                'cliente_id' => $processo->cliente_id,
                // Endereço do aviso: o e-mail abre a linha do tempo DESTE processo, onde o diff está.
                'processo_id' => $processo->id,
                // O ID da maior alteração entra na chave de propósito: sem ele, a SEGUNDA mudança do
                // mesmo processo casaria no hash da primeira, o upsert acharia `notificado_em` já
                // preenchido e engoliria o aviso — perda silenciosa, que é o modo de falha que o
                // monitoramento existe para evitar. Mesmo cuidado do `dedup_extra` das movimentações.
                'dedup_extra' => 'alteracao:'.$processo->id.':'.$pendentes->max('id'),
                'detalhes_extra' => $avisosAtivos ? ['avisos_personalizados' => true] : [],
            ]);
            $this->avisosPersonalizados->registrar($processo, $alerta, $pendentes, 'alteracao');
            ProcessoAlteracao::whereIn('id', $pendentes->pluck('id'))->update(['notificada_em' => now()]);
        };
        DB::transaction($registrar);

        return $pendentes->count();
    }

    /** @param  Collection<int, ProcessoAlteracao>  $urgentes */
    private function titulo(Processo $processo, Collection $urgentes): string
    {
        $numero = $processo->numero_formatado ?: $processo->numero_cnj;

        if ($urgentes->isEmpty()) {
            return "Dados do processo {$numero} mudaram";
        }

        // O que mudou vai no título, não no corpo: "mudou de vara" é a informação, e o advogado
        // decide se abre o e-mail por ela.
        $campos = $urgentes->map(fn (ProcessoAlteracao $a) => mb_strtolower($a->rotulo()))
            ->unique()
            ->implode(' e ');

        return "Mudança de {$campos} — processo {$numero}";
    }

    /** @param  Collection<int, ProcessoAlteracao>  $alteracoes */
    private function descricao(Processo $processo, Collection $alteracoes): string
    {
        $texto = $alteracoes->map(fn (ProcessoAlteracao $a) => $a->resumo())->implode("\n");

        // A data é a da DETECÇÃO, não a do ato. Dizer isso é o que impede o usuário de tratar o
        // dia do e-mail como marco processual — quando o tribunal mudou é inobservável por esta
        // fonte, e fingir precisão aqui seria pior que a imprecisão declarada.
        return $texto."\n\nDetectado na verificação de "
            .$alteracoes->max('detectada_em')?->format('d/m/Y')
            .'. O tribunal não informa a data da mudança.';
    }
}
