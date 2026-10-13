<?php

namespace App\Services\Colaboracao;

use App\Models\ColaboracaoAssunto;
use App\Support\AccountContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Estado persistido no histórico JSON existente; nenhuma escrita por segundo. */
class ProdutividadeTarefa
{
    public function __construct(private ColaboracaoService $colaboracao) {}

    public function estado(ColaboracaoAssunto $assunto): array
    {
        $dados = $assunto->registros()->where('tipo', 'produtividade')->latest('id')->value('dados') ?? [];

        return array_replace([
            'etapas' => [], 'estimativa_minutos' => null, 'segundos' => 0,
            'iniciado_em' => null, 'iniciado_por' => null, 'sessoes' => 0,
        ], $dados);
    }

    public function podeExecutar(AccountContext $contexto, ColaboracaoAssunto $assunto): bool
    {
        return $assunto->tipo === 'tarefa' && ! $contexto->isReadOnly()
            && ($assunto->responsavel_id === $contexto->actor()->id || $this->colaboracao->podeGerir($contexto, $assunto));
    }

    public function salvar(AccountContext $contexto, ColaboracaoAssunto $assunto, array $estado, string $texto): void
    {
        $this->colaboracao->registrar($contexto, $assunto, 'produtividade', $texto, $estado);
    }

    public function pausar(AccountContext $contexto, ColaboracaoAssunto $assunto): void
    {
        $estado = $this->estado($assunto);
        if ($estado['iniciado_em']) {
            $estado['segundos'] += max(0, (int) CarbonImmutable::parse($estado['iniciado_em'])->diffInSeconds(now(), false));
            $estado['iniciado_em'] = $estado['iniciado_por'] = null;
            $this->salvar($contexto, $assunto, $estado, 'Pausou o cronômetro.');
        }
    }

    public function iniciar(AccountContext $contexto, ColaboracaoAssunto $assunto): void
    {
        $estado = $this->estado($assunto);
        if (! $estado['iniciado_em']) {
            $estado['iniciado_em'] = now()->toIso8601String();
            $estado['iniciado_por'] = $contexto->actor()->id;
            $estado['sessoes']++;
            $this->salvar($contexto, $assunto, $estado, 'Iniciou o cronômetro.');
        }
    }

    public function planejar(AccountContext $contexto, ColaboracaoAssunto $assunto, string $texto, ?int $estimativa): void
    {
        $titulos = array_values(array_filter(array_map('trim', preg_split('/\R/u', $texto)), fn ($titulo) => $titulo !== ''));
        if (count($titulos) > 30 || collect($titulos)->contains(fn ($titulo) => mb_strlen($titulo) > 200)) {
            throw ValidationException::withMessages(['etapas' => 'Use até 30 etapas, com até 200 caracteres em cada uma.']);
        }
        $estado = $this->estado($assunto);
        $anteriores = collect($estado['etapas']);
        $estado['etapas'] = array_map(function ($titulo) use (&$anteriores) {
            $indice = $anteriores->search(fn ($etapa) => $etapa['titulo'] === $titulo);
            if ($indice !== false) {
                $etapa = $anteriores->get($indice);
                $anteriores->forget($indice);

                return $etapa;
            }

            return ['id' => (string) Str::uuid(), 'titulo' => $titulo, 'concluida' => false];
        }, $titulos);
        $estado['estimativa_minutos'] = $estimativa;
        if ($estado !== $this->estado($assunto)) {
            $this->salvar($contexto, $assunto, $estado, 'Atualizou as etapas e a estimativa de trabalho.');
        }
    }

    public function marcar(AccountContext $contexto, ColaboracaoAssunto $assunto, string $id): void
    {
        $estado = $this->estado($assunto);
        $indice = collect($estado['etapas'])->search(fn ($etapa) => $etapa['id'] === $id);
        abort_if($indice === false, 404);
        $etapa = &$estado['etapas'][$indice];
        $etapa['concluida'] = ! $etapa['concluida'];
        $etapa['concluida_por'] = $etapa['concluida'] ? $contexto->actor()->id : null;
        $etapa['concluida_em'] = $etapa['concluida'] ? now()->toIso8601String() : null;
        $this->salvar($contexto, $assunto, $estado, ($etapa['concluida'] ? 'Concluiu a etapa: ' : 'Reabriu a etapa: ').$etapa['titulo']);
    }
}
