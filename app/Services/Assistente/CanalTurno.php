<?php

namespace App\Services\Assistente;

use Illuminate\Support\Facades\Cache;

/**
 * Canal append-only de um turno, lido pelo navegador por offset. Texto e etapas só crescem; o leitor
 * guarda o `offset` devolvido (em caracteres do texto) e pede só o que veio depois. As etapas são
 * poucas e voltam inteiras a cada leitura.
 */
class CanalTurno
{
    public function __construct(private readonly int $conversaId, private readonly string $turnoId) {}

    /**
     * Grava o estado vazio ANTES de despachar o job: assim o canal só some por expiração/limpeza de cache,
     * e o stream distingue "turno que nunca existiu ou expirou" (chave ausente) de "rodando, em silêncio".
     */
    public function abrir(): void
    {
        $this->gravar($this->estado());
    }

    public function existe(): bool
    {
        return Cache::has($this->chave());
    }

    public function anexarTexto(string $pedaco): void
    {
        if ($pedaco === '') {
            return;
        }
        $e = $this->estado();
        $e['texto'] .= $pedaco;
        $this->gravar($e);
    }

    public function registrarEtapa(array $etapa): void
    {
        $e = $this->estado();
        $e['etapas'][] = $etapa;
        $this->gravar($e);
    }

    /** @return array{offset:int, texto:string, etapas:array, encerrado:bool, erro:?string} */
    public function ler(int $offset): array
    {
        $e = $this->estado();
        $offset = max(0, $offset);

        return ['offset' => mb_strlen($e['texto']), 'texto' => mb_substr($e['texto'], $offset),
            'etapas' => $e['etapas'], 'encerrado' => $e['encerrado'], 'erro' => $e['erro']];
    }

    public function encerrar(array $resultado): void
    {
        $e = $this->estado();
        $e['encerrado'] = true;
        $e['resultado'] = $resultado;
        $this->gravar($e);
    }

    public function falhar(string $motivo): void
    {
        $e = $this->estado();
        $e['encerrado'] = true;
        $e['erro'] = $motivo;
        $this->gravar($e);
    }

    /** Resultado final do turno (mensagem e resultados das ferramentas); nulo até encerrar com sucesso. */
    public function resultado(): ?array
    {
        return $this->estado()['resultado'];
    }

    private function chave(): string
    {
        return 'assistente:turno:'.$this->conversaId.':'.$this->turnoId;
    }

    private function estado(): array
    {
        return Cache::get($this->chave()) ?? ['texto' => '', 'etapas' => [], 'encerrado' => false, 'erro' => null, 'resultado' => null];
    }

    private function gravar(array $estado): void
    {
        Cache::put($this->chave(), $estado, (int) config('assistente.turno_ttl', 900));
    }
}
