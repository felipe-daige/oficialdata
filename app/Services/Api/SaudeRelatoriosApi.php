<?php

namespace App\Services\Api;

use App\Models\IntegracaoStatus;
use App\Services\Admin\TemposFontesService;
use App\Services\Consultas\StatusIntegracoesService;
use App\Support\MensagemPublica;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

class SaudeRelatoriosApi
{
    public function __construct(
        private FontesRelatoriosParceiro $composicao,
        private StatusIntegracoesService $integracoes,
        private TemposFontesService $tempos,
    ) {}

    public function ler(): array
    {
        return Cache::remember('api:relatorios:saude:v1', 60, $this->montar(...));
    }

    private function montar(): array
    {
        $agora = CarbonImmutable::now('UTC');
        $composicao = $this->composicao->produtos();
        $chaves = array_values(array_unique(array_merge(...array_column($composicao, 'fontes'))));
        $integracoes = $this->integracoes->listar($chaves)->whereIn('chave', $chaves)->keyBy('chave');
        $estados = $integracoes->pluck('status', 'chave')->all();
        $medidas = $this->tempos->ultimas24h($chaves, $agora);
        $produtos = [];
        foreach ($composicao as $chave => $produto) {
            $produtos[] = ['chave' => $chave, 'status' => $this->situacao($produto, $estados)] + $produto;
        }
        $fontes = $integracoes->sortKeys()->map(function (IntegracaoStatus $linha) use ($medidas) {
            $medida = $medidas[$linha->chave] ?? ['total' => 0, 'ok' => 0, 'falhas' => 0, 'tempo_mediano_s' => null];

            return [
                'chave' => $linha->chave,
                'nome' => $this->texto($linha->nome),
                'status' => $linha->status,
                'mensagem' => $this->texto($linha->mensagem),
                'desde' => $linha->detectado_em?->toIso8601ZuluString(),
                'previsao' => $linha->previsao_disponibilidade_em?->toDateString(),
                'ultimas_24h' => $medidas === null ? null : array_intersect_key($medida, array_flip(['total', 'ok', 'falhas'])),
                'tempo_mediano_s' => $medida['tempo_mediano_s'],
            ];
        })->values()->all();

        return ['gerado_em' => $agora->toIso8601ZuluString(), 'produtos' => $produtos, 'fontes' => $fontes];
    }

    private function texto(?string $texto): ?string
    {
        return $texto === null ? null : MensagemPublica::neutralizar(preg_replace('/[ \t]*—[ \t]*/u', ', ', $texto));
    }

    private function situacao(array $produto, array $estados): string
    {
        foreach ($produto['essenciais'] as $chave) {
            if (in_array($estados[$chave], [IntegracaoStatus::STATUS_FORA, IntegracaoStatus::STATUS_MANUTENCAO], true)) {
                return IntegracaoStatus::STATUS_FORA;
            }
        }
        foreach ($produto['fontes'] as $chave) {
            if ($estados[$chave] !== IntegracaoStatus::STATUS_OPERACIONAL) {
                return IntegracaoStatus::STATUS_DEGRADADO;
            }
        }

        return IntegracaoStatus::STATUS_OPERACIONAL;
    }
}
