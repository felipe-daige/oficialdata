<?php

namespace App\Services\Relatorios;

use App\Models\Processo;
use App\Services\Monitoramento\ConsultaPorNumero;
use App\Services\Monitoramento\TribunalRouter;
use Illuminate\Support\Str;

/**
 * O processo de um ônus judicial da matrícula (penhora, arresto, indisponibilidade...), lido uma vez
 * pelo número, pelo mesmo caminho da varredura do monitoramento (`ConsultaPorNumero`). Não cria processo
 * no acervo, não monitora e não cobra a conta: o custo de origem vai ao ledger de provedores e entra no
 * preço do relatório (opção A do Felipe, 14/12/2026). O tribunal não informa a situação: ela é lida da
 * movimentação mais nova (`situacao()`), e a tela diz isso.
 */
final class ProcessoDoOnus
{
    public function __construct(
        private TribunalRouter $router,
        private ConsultaPorNumero $consulta,
    ) {}

    /**
     * @return array{numero: string, tribunal: ?string, consultado: bool, motivo: ?string,
     *   classe: ?string, situacao: ?string, valor: ?float, partes: list<string>,
     *   ultima_movimentacao: ?array{data: string, texto: string}}
     */
    public function consultar(string $numeroCnj): array
    {
        $saida = ['numero' => $numeroCnj, 'tribunal' => Processo::tribunalDoNumero($numeroCnj), 'consultado' => false, 'motivo' => null,
            'classe' => null, 'situacao' => null, 'valor' => null, 'partes' => [], 'ultima_movimentacao' => null];

        $fonte = $this->router->resolver($numeroCnj);
        if ($fonte === null || ! $fonte->aceitaNumeroProcesso()) {
            return ['motivo' => 'tribunal_nao_atendido'] + $saida;
        }

        $raw = $this->consulta->consultar($fonte, ['documento' => null, 'processo' => $numeroCnj]);
        $registro = $raw === null ? null : ($fonte->registrosDe($raw)[0] ?? null);
        if (! is_array($registro)) {
            return ['motivo' => 'sem_resposta'] + $saida;
        }

        $dados = $fonte->dadosProcessoDe($registro);
        $movs = array_values(array_filter($fonte->movimentacoesDe($registro), fn ($m) => is_array($m) && trim((string) ($m['texto'] ?? '')) !== ''));
        usort($movs, fn ($a, $b) => strcmp((string) ($b['data'] ?? ''), (string) ($a['data'] ?? '')));
        $ultima = $movs[0] ?? null;

        return [
            'consultado' => true,
            'classe' => is_string($dados['classe'] ?? null) ? $dados['classe'] : null,
            'situacao' => self::situacao($movs),
            'valor' => is_numeric($dados['valor_acao'] ?? null) ? (float) $dados['valor_acao'] : null,
            'partes' => self::nomes((array) ($dados['polos'] ?? [])),
            'ultima_movimentacao' => $ultima === null ? null : ['data' => (string) ($ultima['data'] ?? ''), 'texto' => trim((string) $ultima['texto'])],
        ] + $saida;
    }

    /**
     * 'arquivado' | 'suspenso' | 'em_andamento' | null, pela movimentação mais nova (a primeira da lista).
     *
     * @param  list<array{data?: ?string, texto?: ?string}>  $movimentacoes
     */
    public static function situacao(array $movimentacoes): ?string
    {
        if ($movimentacoes === []) {
            return null;
        }
        $texto = Str::lower(Str::ascii((string) ($movimentacoes[0]['texto'] ?? '')));

        return match (true) {
            str_contains($texto, 'arquiv') || str_contains($texto, 'baixa definitiva') || str_contains($texto, 'extin') => 'arquivado',
            str_contains($texto, 'suspens') || str_contains($texto, 'sobrest') => 'suspenso',
            default => 'em_andamento',
        };
    }

    /**
     * Polos achatados em nomes, sem repetir: a origem manda texto, lista de textos ou lista de partes.
     *
     * @param  array<string,mixed>  $polos
     * @return list<string>
     */
    private static function nomes(array $polos): array
    {
        $nomes = [];
        foreach ($polos as $valor) {
            foreach (is_array($valor) && array_is_list($valor) ? $valor : [$valor] as $parte) {
                $nome = is_array($parte) ? ($parte['nome'] ?? $parte['parte'] ?? null) : $parte;
                if (is_string($nome) && trim($nome) !== '') {
                    $nomes[] = trim($nome);
                }
            }
        }

        return array_values(array_unique($nomes));
    }
}
