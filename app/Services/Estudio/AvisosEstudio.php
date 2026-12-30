<?php

namespace App\Services\Estudio;

use App\Models\OabMonitorada;
use App\Models\ProcessoAvisoPreferencia;
use App\Models\ProcessoAvisoRegra;
use App\Models\User;
use App\Models\VigilanciaParte;
use App\Services\Monitoramento\CategoriaAvisoProcessual;
use App\Services\Monitoramento\ResolverRegraAvisoProcessual;
use App\Support\AccountContext;
use App\Support\TelefoneBr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AvisosEstudio
{
    private const CANAIS = ['email', 'whatsapp'];

    public function __construct(private ResolverRegraAvisoProcessual $resolver) {}

    public function ler(int $conta, AccountContext $contexto): array
    {
        return $this->dados($conta, $contexto, $contexto->actor()->refresh());
    }

    public function salvar(int $conta, AccountContext $contexto, array $dados): array
    {
        return DB::transaction(function () use ($conta, $contexto, $dados) {
            $ator = User::whereKey($contexto->actor()->id)->lockForUpdate()->firstOrFail();
            $whatsapp = $dados['whatsapp_ligado'] ?? null;
            $email = $dados['email_ligado'] ?? null;
            $frequencia = $dados['frequencia_monitoramento'] ?? null;
            if ($whatsapp && ! $this->confirmado($ator)) {
                throw ValidationException::withMessages(['whatsapp_ligado' => 'Confirme seu celular para ativar os avisos por WhatsApp.']);
            }

            if (in_array($frequencia, User::CADENCIAS_MONITORAMENTO, true)) {
                $ator->alertas_monitoramento_cadencia = $frequencia;
            }
            if ($email !== null || ($frequencia !== null && $frequencia !== 'personalizado')) {
                // O e-mail de monitoramento e a cadência compartilham o mesmo interruptor.
                $ator->alertas_monitoramento = ($email ?? true) && $frequencia !== 'desligado';
            }
            if ($whatsapp !== null) {
                $ator->whatsapp_avisos = (bool) $whatsapp;
            }
            if ($ator->isDirty()) {
                $ator->save();
            }

            if ($contexto->permits('processos')) {
                $this->salvarProcessos($ator, $dados);
            }

            return $this->dados($conta, $contexto, $ator);
        });
    }

    private function dados(int $conta, AccountContext $contexto, User $ator): array
    {
        $permitido = $contexto->permits('processos');
        $preferencia = ProcessoAvisoPreferencia::find($ator->id);
        $confirmado = $this->confirmado($ator);
        $oabs = [];
        $partes = ['pessoas' => 0, 'tribunais' => 0];
        $processos = null;

        if ($permitido) {
            $oabs = OabMonitorada::where('user_id', $conta)->orderBy('uf')->orderBy('numero')->orderBy('id')
                ->get(['numero', 'uf', 'complemento'])
                ->map(fn (OabMonitorada $oab) => $oab->uf.' '.$oab->numero.$oab->complemento)->all();
            $vigilancias = VigilanciaParte::where('user_id', $conta)->where('status', '!=', VigilanciaParte::STATUS_CANCELADA)
                ->with(['cliente' => fn ($q) => $q->where('user_id', $conta)->select('id', 'documento'),
                    'participante' => fn ($q) => $q->where('user_id', $conta)->select('id', 'documento')])
                ->get(['cliente_id', 'participante_id', 'tribunal']);
            $partes = [
                'pessoas' => $vigilancias->map(fn (VigilanciaParte $v) => $v->documento())->filter()->unique()->count(),
                'tribunais' => $vigilancias->pluck('tribunal')->filter()->unique()->count(),
            ];
            $regras = ProcessoAvisoRegra::where('user_id', $ator->id)->where('escopo', 'padrao')->where('escopo_id', 0)
                ->whereIn('canal', self::CANAIS)->get()->keyBy(fn ($r) => $r->categoria.':'.$r->canal);
            $processos = [];
            foreach ($this->categorias() as $grupo => $categorias) {
                $frequencias = [];
                foreach ($categorias as $categoria) {
                    foreach (self::CANAIS as $canal) {
                        $frequencias[] = $regras->get($categoria.':'.$canal)?->frequencia
                            ?? $this->resolver->automatico($ator, $categoria, $canal);
                    }
                }
                $processos[$grupo] = count(array_unique($frequencias)) === 1 ? $frequencias[0] : 'personalizado';
            }
            $processos['hora'] = $preferencia?->diario_hora ?? '18:00';
            $processos['silencio'] = $preferencia?->silencio_inicio && $preferencia?->silencio_fim
                ? ['inicio' => $preferencia->silencio_inicio, 'fim' => $preferencia->silencio_fim] : null;
        }

        return [
            'email' => ['endereco' => $ator->email, 'ligado' => (bool) $ator->alertas_monitoramento && (! $permitido || (bool) $preferencia?->ativo)],
            'whatsapp' => [
                'numero' => $ator->telefone ?: null,
                'confirmado' => $confirmado,
                'ligado' => $confirmado && $ator->whatsapp_avisos && (bool) $preferencia?->whatsapp_optin && (bool) $preferencia?->ativo,
                'disponivel' => (bool) config('services.evolution.avisos_ativo'),
            ],
            'processos' => $processos,
            'monitoramento' => ['frequencia' => $ator->alertas_monitoramento ? $ator->cadenciaMonitoramento() : 'desligado'],
            'oabs' => $oabs,
            'partes' => $partes,
            'pode_editar' => ! $contexto->isReadOnly(),
        ];
    }

    private function salvarProcessos(User $ator, array $dados): void
    {
        $preferencia = [];
        if (! empty($dados['email_ligado']) || ! empty($dados['whatsapp_ligado'])) {
            $preferencia['ativo'] = true;
        }
        if (array_key_exists('whatsapp_ligado', $dados)) {
            $preferencia['whatsapp_optin'] = $dados['whatsapp_ligado'];
        }
        if (isset($dados['hora'])) {
            $preferencia['diario_hora'] = $dados['hora'];
        }
        if (array_key_exists('silencio', $dados)) {
            $preferencia['silencio_inicio'] = $dados['silencio']['inicio'] ?? null;
            $preferencia['silencio_fim'] = $dados['silencio']['fim'] ?? null;
        }
        if ($preferencia !== []) {
            ProcessoAvisoPreferencia::updateOrCreate(['user_id' => $ator->id], $preferencia);
        }

        $regras = [];
        foreach ($this->categorias() as $grupo => $categorias) {
            $frequencia = $dados[$grupo] ?? 'personalizado';
            if ($frequencia === 'personalizado') {
                continue;
            }
            foreach ($categorias as $categoria) {
                foreach (self::CANAIS as $canal) {
                    $regras[] = ['user_id' => $ator->id, 'escopo' => 'padrao', 'escopo_id' => 0,
                        'categoria' => $categoria, 'canal' => $canal, 'frequencia' => $frequencia];
                }
            }
        }
        if ($regras !== []) {
            ProcessoAvisoRegra::upsert($regras, ['user_id', 'escopo', 'escopo_id', 'categoria', 'canal'], ['frequencia']);
        }
    }

    private function confirmado(User $ator): bool
    {
        return $ator->telefone_verificado_em !== null && TelefoneBr::ehCelular($ator->telefone);
    }

    private function categorias(): array
    {
        $urgentes = ResolverRegraAvisoProcessual::CATEGORIAS_URGENTES;

        return ['urgentes' => $urgentes, 'outras' => array_diff(array_keys(CategoriaAvisoProcessual::ROTULOS), $urgentes)];
    }
}
