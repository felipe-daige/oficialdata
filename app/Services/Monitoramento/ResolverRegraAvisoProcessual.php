<?php

namespace App\Services\Monitoramento;

use App\Models\Processo;
use App\Models\ProcessoAvisoRegra;
use App\Models\User;
use Illuminate\Support\Collection;

/** Uma escolha por categoria/canal. Regra de outro usuário nunca participa da resolução. */
class ResolverRegraAvisoProcessual
{
    public const CANAIS = ['sistema', 'email', 'whatsapp'];

    public const FREQUENCIAS = ['imediato', 'diario', 'semanal', 'desligado'];

    /** @return array{frequencia:string, origem:string, conflito_pastas:bool, regra_id:?int} */
    public function resolver(User $usuario, Processo $processo, string $categoria, string $canal, ?Collection $regras = null, ?string $tier = null): array
    {
        $regras ??= ProcessoAvisoRegra::query()
            ->where('user_id', $usuario->id)->where('categoria', $categoria)->where('canal', $canal)->get();
        $regras = $regras->filter(fn ($r) => (int) $r->user_id === (int) $usuario->id
            && $r->categoria === $categoria && $r->canal === $canal);
        $escolher = fn (string $escopo, int $id) => $regras->first(fn ($regra) => $regra->escopo === $escopo && (int) $regra->escopo_id === $id);

        $regra = $escolher('processo', (int) $processo->id);
        if ($regra) {
            return $this->resultado($regra, 'processo');
        }
        if ($processo->cliente_id) {
            $regra = $escolher('cliente', (int) $processo->cliente_id);
            if ($regra) {
                return $this->resultado($regra, 'cliente');
            }
        }

        $idsPastas = ($processo->relationLoaded('pastas')
            ? $processo->pastas->pluck('id')
            : $processo->pastas()->pluck('processo_pastas.id'))
            ->map(fn ($id) => (int) $id)->all();
        $pastas = $regras->filter(fn ($r) => $r->escopo === 'pasta' && in_array((int) $r->escopo_id, $idsPastas, true));
        if ($pastas->isNotEmpty()) {
            if ($pastas->pluck('frequencia')->unique()->count() === 1) {
                return $this->resultado($pastas->first(), 'pasta');
            }

            return $this->padrao($usuario, $canal, $escolher('padrao', 0), true, $tier, $categoria);
        }

        return $this->padrao($usuario, $canal, $escolher('padrao', 0), false, $tier, $categoria);
    }

    private function resultado(ProcessoAvisoRegra $regra, string $origem, bool $conflito = false): array
    {
        return [
            'frequencia' => $regra->frequencia,
            'origem' => $origem,
            'conflito_pastas' => $conflito,
            'regra_id' => $regra->id,
        ];
    }

    /**
     * Categorias que mexem com prazo, direito ou dinheiro do cliente: sem regra escrita, saem NA HORA.
     * Encerramentos e demais novidades ficam no resumo — avisar tudo na hora ensina a ignorar o aviso.
     */
    public const CATEGORIAS_URGENTES = ['intimacoes_prazos', 'decisoes_sentencas', 'audiencias_pericias', 'constricoes_pagamentos'];

    /**
     * O que "Automático" faz naquela célula, sem regra escrita. Fonte única: a tela de avisos mostra
     * este valor entre parênteses, então o rótulo nunca diverge do envio.
     */
    public function automatico(User $usuario, string $categoria, string $canal, ?string $tier = null): string
    {
        $urgente = in_array($categoria, self::CATEGORIAS_URGENTES, true) || $tier === 'CRITICO';
        if ($canal === 'sistema') {
            return 'imediato';
        }
        if ($canal === 'email') {
            if (! $usuario->alertas_monitoramento) {
                return 'desligado';
            }
            $cadencia = $usuario->cadenciaMonitoramento();

            // Quem pediu "tudo uma vez por dia/semana" nas preferências gerais continua atendido.
            return $cadencia === 'imediato' ? ($urgente ? 'imediato' : 'diario') : $cadencia;
        }

        // WhatsApp: só o urgente, e só chega a sair com a autorização separada do canal.
        return in_array($categoria, self::CATEGORIAS_URGENTES, true) ? 'imediato' : 'desligado';
    }

    private function padrao(User $usuario, string $canal, ?ProcessoAvisoRegra $regra, bool $conflito, ?string $tier, string $categoria = 'demais_novidades'): array
    {
        if ($regra) {
            return $this->resultado($regra, 'padrao', $conflito);
        }

        return [
            'frequencia' => $this->automatico($usuario, $categoria, $canal, $tier),
            'origem' => 'preferencia_atual',
            'conflito_pastas' => $conflito,
            'regra_id' => null,
        ];
    }
}
