<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Support\Documento;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;

class MinhaReceitaProvider implements ConsultaProvider
{
    /**
     * Quantas fichas o lote busca ao MESMO tempo.
     *
     * Casado com o teto por montagem do canvas (`rfb.enriquecimento_max`, 8): assim o orçamento
     * inteiro cabe numa onda e o tempo de parede vira o de UMA ficha, não o de oito. Medido em
     * 2026-08-29 contra a origem real: 4 fichas em série levam 4,8 s, as mesmas 4 em paralelo,
     * 2,0 s. Não subir daqui sem motivo — a origem é gratuita e sem contrato de vazão, e o teto
     * de chamadas por montagem é o que impede o canvas de virar um cliente abusivo dela.
     */
    private const PARALELAS = 8;

    public function nome(): string
    {
        return 'minhareceita';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $cnpj = Documento::normalizar((string) ($params['cnpj'] ?? ''));

        try {
            $resp = Http::timeout($this->timeout())->acceptJson()->get($this->url($cnpj));
            $resposta = $this->resposta($resp->status(), $resp->json());
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            // Timeout/DNS/recusa: sem reserva, relança como sempre (o chamador já trata).
            if (! $this->usaReserva($params)) {
                throw $e;
            }
            $resposta = $this->resposta(503, null);
        }

        if ($resposta->status !== 'retry' || ! $this->usaReserva($params)) {
            return $resposta;
        }

        return $this->reserva($cnpj) ?? $resposta;
    }

    /**
     * Reserva pela CNPJ.ws quando a minhareceita falha de ORIGEM (5xx/sem conexão). 404 e 4xx não
     * passam por aqui: "CNPJ não existe" é resposta, não queda. Ver `CnpjWsCadastro`.
     *
     * `params['reserva'] = false` desliga por chamada — a página pública de CNPJ usa, porque o
     * tráfego de robô de busca esgotaria a cota de 3/min da reserva que o lote do cliente precisa.
     */
    private function usaReserva(array $params): bool
    {
        return ($params['reserva'] ?? true) !== false
            && (bool) config('consultas.providers.cnpjws.reserva_do_cadastro', true);
    }

    private function reserva(string $cnpj): ?RespostaProvider
    {
        try {
            [$code, $raw] = app(CnpjWsCadastro::class)->consultar($cnpj);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Cadastro: minhareceita e reserva CNPJ.ws falharam', [
                'cnpj' => $cnpj, 'erro' => $e->getMessage(),
            ]);

            return null;
        }

        \Illuminate\Support\Facades\Log::warning('Cadastro: minhareceita fora, usada a reserva CNPJ.ws', [
            'cnpj' => $cnpj, 'code' => $code,
        ]);

        return match (true) {
            $raw !== null => $this->resposta(200, $raw),
            $code === 404 => $this->resposta(404, []),
            default => null, // 429 (cota) ou queda também da reserva: fica o `retry` original
        };
    }

    /**
     * As mesmas fichas, buscadas EM PARALELO.
     *
     * Existe pelo canvas de investigação: a montagem do grafo completa até `rfb.enriquecimento_max`
     * empresas por vez, e em série isso era o tempo de abertura inteiro da tela — 8 idas de ~600 ms
     * viravam ~5 s de tela vazia num quadro de 120 nós (medido em 2026-08-29, investigação 20).
     * Cada ida continua sendo a MESMA requisição de `consultar()`; o que muda é só esperar por
     * todas juntas em vez de uma depois da outra.
     *
     * ⚠️ Falha de rede em UM cnpj não pode derrubar o lote: `Http::pool` devolve a exceção NO LUGAR
     * da resposta, e por isso cada item é conferido antes de virar `RespostaProvider`. Quem falhou
     * simplesmente não aparece no retorno — o chamador trata ausência como "não deu para ler",
     * exatamente como trata o `catch` do caminho de uma ficha só.
     *
     * @param  list<string>  $cnpjs  já normalizados a dígitos pelo chamador
     * @return array<string, RespostaProvider> indexado pelo CNPJ; ausente = falha de rede
     */
    public function consultarMuitos(array $cnpjs): array
    {
        $cnpjs = array_values(array_unique(array_filter(array_map(
            static fn ($cnpj) => preg_replace('/[^0-9]/', '', (string) $cnpj),
            $cnpjs,
        ))));

        if ($cnpjs === []) {
            return [];
        }

        $timeout = $this->timeout();
        $respostas = [];

        foreach (array_chunk($cnpjs, self::PARALELAS) as $bloco) {
            $lote = Http::pool(fn (Pool $pool) => array_map(
                fn (string $cnpj) => $pool->as($cnpj)->timeout($timeout)->acceptJson()->get($this->url($cnpj)),
                $bloco,
            ));

            foreach ($bloco as $cnpj) {
                $resp = $lote[$cnpj] ?? null;

                if (! $resp instanceof \Illuminate\Http\Client\Response) {
                    continue;
                }

                $respostas[$cnpj] = $this->resposta($resp->status(), $resp->json());
            }
        }

        return $respostas;
    }

    private function url(string $cnpj): string
    {
        $base = rtrim((string) config('consultas.providers.minhareceita.base_url'), '/');

        return "{$base}/{$cnpj}";
    }

    private function timeout(): int
    {
        return (int) config('consultas.providers.minhareceita.timeout', 20);
    }

    /** Classificação única do retorno: os dois caminhos (uma ficha e o lote) leem igual. */
    private function resposta(int $code, mixed $raw): RespostaProvider
    {
        $raw = is_array($raw) ? $raw : [];

        $status = match (true) {
            $code === 200 || $code === 201 => 'sucesso',
            $code === 404 => 'nao_encontrado',
            $code >= 500 => 'retry',
            default => 'erro_participante',
        };

        return new RespostaProvider(
            $status,
            $code,
            $raw,
            is_scalar($raw['message'] ?? null) ? (string) $raw['message'] : null,
            // Provedor gratuito: nenhuma chamada é faturada. Explícito (e não `null`) porque a
            // origem existe e pode cair — a falha dele VOTA na saúde da fonte igual às pagas,
            // só não tem dinheiro envolvido.
            billable: false,
            price: 0.0,
        );
    }
}
