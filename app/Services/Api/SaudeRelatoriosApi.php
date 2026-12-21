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
        return Cache::remember('api:relatorios:saude:v2', 60, $this->montar(...));
    }

    private function montar(): array
    {
        $agora = CarbonImmutable::now('UTC');
        $composicao = $this->composicao->produtos();
        $chaves = array_values(array_unique(array_merge(...array_column($composicao, 'fontes'))));
        $integracoes = $this->integracoes->listarDependencias($chaves)->keyBy('chave');
        $estados = $integracoes->pluck('status', 'chave')->all();
        $medidas = $this->tempos->ultimas24h($chaves, $agora);
        $cadeias = $this->composicao->cadeiasDeReserva();
        $produtos = [];
        foreach ($composicao as $chave => $produto) {
            $cobertas = $this->cobertasPorReserva($cadeias, $estados, $produto['fontes']);
            if ($chave === 'documento:'.DocumentosPessoaApi::NACIONAL) {
                $cobertas += $this->composicao->cobertasNaBuscaNacional($produto['fontes'], $estados);
            }
            $cobertas = array_diff_key($cobertas, array_flip($produto['essenciais']));
            $produtos[] = [
                'chave' => $chave,
                'fontes_cobertas' => array_keys($cobertas),
            ] + $this->situacao($produto, $estados, $cobertas) + $produto;
        }
        $fontes = $integracoes->sortKeys()->map(function (IntegracaoStatus $linha) use ($medidas) {
            $medida = $medidas[$linha->chave] ?? ['total' => 0, 'ok' => 0, 'falhas' => 0, 'tempo_mediano_s' => null];
            // A recuperação automática pode deixar a mensagem de uma intervenção anterior.
            // Sem essa mensagem, as datas ainda podem descrever o estado atual.
            $incidenteEncerrado = $linha->status === IntegracaoStatus::STATUS_OPERACIONAL
                && $linha->origem === IntegracaoStatus::ORIGEM_AUTO
                && filled($linha->mensagem);

            return [
                'chave' => $linha->chave,
                'nome' => $this->texto($linha->nome),
                'status' => $linha->status,
                'mensagem' => $incidenteEncerrado ? null : $this->texto($linha->mensagem),
                'desde' => $incidenteEncerrado ? null : $linha->detectado_em?->toIso8601ZuluString(),
                'previsao' => $incidenteEncerrado ? null : $linha->previsao_disponibilidade_em?->toDateString(),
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

    /**
     * `fora` quando uma trava cai para PF e para PJ; trava de um tipo só (a CND federal do vendedor PJ
     * no kit) deixa o produto `degradado` e diz em `fora_para` para quem ele não sai.
     *
     * @return array{status: string, fora_para: list<string>}
     */
    private function situacao(array $produto, array $estados, array $cobertas = []): array
    {
        $caidas = fn (array $chaves) => array_filter($chaves, fn (string $chave) => in_array($estados[$chave] ?? null,
            [IntegracaoStatus::STATUS_FORA, IntegracaoStatus::STATUS_MANUTENCAO], true));
        $foraPara = array_keys(array_filter($produto['essenciais_por_pessoa'], fn (array $chaves) => $caidas($chaves) !== []));
        if ($foraPara !== [] && count($foraPara) === count($produto['essenciais_por_pessoa'])) {
            return ['status' => IntegracaoStatus::STATUS_FORA, 'fora_para' => $foraPara];
        }
        foreach ($produto['fontes'] as $chave) {
            if (($estados[$chave] ?? null) !== IntegracaoStatus::STATUS_OPERACIONAL && ! isset($cobertas[$chave])) {
                return ['status' => IntegracaoStatus::STATUS_DEGRADADO, 'fora_para' => $foraPara];
            }
        }

        return ['status' => IntegracaoStatus::STATUS_OPERACIONAL, 'fora_para' => $foraPara];
    }

    /**
     * Reserva parada com outra fonte da mesma cadeia operacional não degrada o produto: a composição
     * pega a primeira disponível. A fonte continua listada em `fontes[]` com o status real.
     *
     * @param  list<list<string>>  $cadeias
     * @param  list<string>  $fontes
     * @return array<string, true>
     */
    private function cobertasPorReserva(array $cadeias, array $estados, array $fontes): array
    {
        $cobertas = [];
        foreach ($cadeias as $cadeia) {
            // A consulta avulsa de protestos, por exemplo, não usa a reserva estadual dos relatórios.
            $cadeia = array_intersect($cadeia, $fontes);
            $operacionais = array_filter($cadeia, fn (string $chave) => ($estados[$chave] ?? null) === IntegracaoStatus::STATUS_OPERACIONAL);
            if ($operacionais !== []) {
                $cobertas += array_fill_keys(array_diff($cadeia, $operacionais), true);
            }
        }

        return $cobertas;
    }
}
