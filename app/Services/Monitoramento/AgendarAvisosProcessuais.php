<?php

namespace App\Services\Monitoramento;

use App\Models\Account;
use App\Models\AccountMember;
use App\Models\Alerta;
use App\Models\Processo;
use App\Models\ProcessoAvisoEntrega;
use App\Models\ProcessoAvisoEvento;
use App\Models\ProcessoAvisoPreferencia;
use App\Models\ProcessoAvisoRegra;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\AlertaCentralService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/** Agenda intenções duráveis. O coletor nunca chama transporte externo. */
class AgendarAvisosProcessuais
{
    public function __construct(
        private CategoriaAvisoProcessual $categorias,
        private ResolverRegraAvisoProcessual $regras,
        private AlertaCentralService $alertas,
    ) {}

    public function ativoPara(User $usuario): bool
    {
        if (! Schema::hasTable('processo_aviso_preferencias')
            || ! Schema::hasTable('processo_aviso_eventos')
            || ! Schema::hasTable('processo_aviso_entregas')
            || ! ProcessoAvisoPreferencia::whereKey($usuario->id)->where('ativo', true)->exists()) {
            return false;
        }
        $conta = Account::where('owner_user_id', $usuario->id)->first();

        return $conta && AccountMember::where('account_id', $conta->id)->where('user_id', $usuario->id)->exists();
    }

    /** @param Collection $movimentacoes Atos agrupados ou alterações cadastrais. */
    public function registrar(Processo $processo, Alerta $alerta, Collection $movimentacoes, string $origemTipo = 'movimentacao'): void
    {
        if (! Schema::hasTable('processo_aviso_eventos') || $movimentacoes->isEmpty()) {
            return;
        }
        $conta = Account::where('owner_user_id', $processo->user_id)->first();
        if (! $conta) {
            return;
        }
        $membros = AccountMember::with('user')->where('account_id', $conta->id)->get()
            ->filter(fn ($m) => $m->permits('processos') && $m->user
                && ! $m->user->bloqueado_em && ! $m->user->anonimizado_em);
        $preferencias = ProcessoAvisoPreferencia::whereIn('user_id', $membros->pluck('user_id'))
            ->where('ativo', true)->get()->keyBy('user_id');
        if ($preferencias->isEmpty()) {
            return;
        }
        $processo->loadMissing('pastas');
        $regras = ProcessoAvisoRegra::whereIn('user_id', $preferencias->keys())->get()->groupBy('user_id');
        foreach ($movimentacoes as $movimentacao) {
            $categoria = $origemTipo === 'movimentacao'
                ? $this->categorias->daMovimentacao($movimentacao) : 'demais_novidades';
            $evento = ProcessoAvisoEvento::firstOrCreate(
                ['processo_id' => $processo->id, 'origem_tipo' => $origemTipo, 'origem_id' => $movimentacao->id],
                ['alerta_id' => $alerta->id, 'categoria' => $categoria,
                    'tier' => $origemTipo === 'movimentacao'
                        ? ($movimentacao->tier ?: ProcessoMovimentacao::TIER_RELEVANTE)
                        : ($movimentacao->severidade() === 'alta' ? 'CRITICO' : 'RELEVANTE'),
                    'detectado_em' => $movimentacao->detectada_em ?: now()],
            );
            foreach ($membros as $membro) {
                $usuario = $membro->user;
                $preferencia = $preferencias->get($usuario->id);
                if (! $preferencia) {
                    continue;
                }
                if ((int) $usuario->id !== (int) $processo->user_id) {
                    $this->alertas->registrarAlertaMonitoramento([
                        'user_id' => $usuario->id,
                        'tipo' => $alerta->tipo,
                        'severidade' => $alerta->severidade,
                        'titulo' => $alerta->titulo,
                        'descricao' => $alerta->descricao,
                        'participante_id' => $processo->participante_id,
                        'cliente_id' => $processo->cliente_id,
                        'processo_id' => $processo->id,
                        'dedup_extra' => 'processo:'.$processo->id.':'.$origemTipo.':'.$movimentacao->id,
                        'detalhes_extra' => ['avisos_personalizados' => true, 'categoria_interesse' => $categoria],
                    ]);
                }
                foreach (ResolverRegraAvisoProcessual::CANAIS as $canal) {
                    $regra = $canal === 'sistema'
                        ? ['frequencia' => 'imediato', 'origem' => 'trilha_persistente', 'conflito_pastas' => false, 'regra_id' => null]
                        : $this->regras->resolver($usuario, $processo, $categoria, $canal,
                            $regras->get($usuario->id, collect()), $evento->tier);
                    $frequencia = $regra['frequencia'];
                    if ($canal === 'email' && ! $usuario->alertas_monitoramento) {
                        $frequencia = 'desligado';
                    }
                    if ($canal === 'whatsapp' && (! $preferencia->whatsapp_optin || ! $usuario->whatsapp_avisos)) {
                        $frequencia = 'desligado';
                    }
                    ProcessoAvisoEntrega::firstOrCreate(
                        ['evento_id' => $evento->id, 'user_id' => $usuario->id, 'canal' => $canal],
                        ['frequencia' => $frequencia,
                            'estado' => $frequencia === 'desligado' ? 'suprimido' : ($canal === 'sistema' ? 'aceito' : 'pendente'),
                            'disponivel_em' => $frequencia === 'desligado' ? null : $this->disponivelEm($frequencia, $preferencia),
                            'aceito_em' => $canal === 'sistema' && $frequencia !== 'desligado' ? now() : null,
                            'regra_aplicada' => $regra],
                    );
                }
            }
        }
    }

    private function disponivelEm(string $frequencia, ProcessoAvisoPreferencia $preferencia): CarbonImmutable
    {
        $agora = CarbonImmutable::now('America/Sao_Paulo');
        if ($frequencia === 'imediato') {
            if ($preferencia->silencio_inicio && $preferencia->silencio_fim) {
                $inicio = $agora->setTimeFromTimeString($preferencia->silencio_inicio);
                $fim = $agora->setTimeFromTimeString($preferencia->silencio_fim);
                if ($fim <= $inicio) {
                    $fim = $fim->addDay();
                    if ($agora < $inicio) {
                        $inicio = $inicio->subDay();
                        $fim = $fim->subDay();
                    }
                }
                if ($agora >= $inicio && $agora < $fim) {
                    return $fim->utc();
                }
            }

            return $agora->utc();
        }
        $data = $agora->setTimeFromTimeString($preferencia->diario_hora ?: '18:00');
        if ($data <= $agora) {
            $data = $data->addDay();
        }
        if ($frequencia === 'semanal') {
            while ($data->dayOfWeek !== CarbonImmutable::MONDAY) {
                $data = $data->addDay();
            }
        }

        return $data->utc();
    }
}
