<?php

namespace App\Services\Consultas\Ccc;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Inscrição estadual pelo CCC (Cadastro Centralizado de Contribuinte, SVRS) — IE de qualquer UF.
 *
 * O CCC só abre com sessão gov.br, e essa sessão vive no Chrome do login humano dentro do `rpa-1`.
 * O cookie NUNCA sai de lá: este serviço deixa um pedido em arquivo no storage compartilhado e o
 * `docker/rpa/ferramentas/ccc-atendente.mjs` consulta na própria aba logada, devolvendo só o
 * resultado. Não há rota HTTP no `rpa-1` porque ela exigiria rebuild e restart do contêiner — o que
 * derruba a sessão do eproc. Contexto e medições: docs/provedores/sefaz-rs/sintegra.md (2026-09-24).
 *
 * Grátis na origem (nenhum provedor no meio), por isso ninguém é cobrado aqui.
 */
class CccConsultaService
{
    private const RAIZ = 'rpa/ccc';

    /** O atendente grava batimento a cada 30 s; 90 s sem batimento = ele parou. */
    private const BATIMENTO_MAX_SEGUNDOS = 90;

    /**
     * @return array{status: string, registros: list<array<string, string>>, mensagem: ?string}
     *                                                                                          `status`: sucesso · nao_encontrado · sessao_expirada · indisponivel · erro
     */
    public function consultar(string $uf, string $documento, int $esperaSegundos = 40): array
    {
        if (! $this->atendenteVivo()) {
            return $this->falha('indisponivel', 'A consulta ao CCC está fora do ar agora.');
        }

        $disco = Storage::disk('local');
        $id = (string) Str::uuid();
        $pedido = self::RAIZ."/pedidos/{$id}.json";
        $resposta = self::RAIZ."/respostas/{$id}.json";

        // Escrita atômica: o atendente só enxerga `*.json`, então o `.tmp` nunca é lido pela metade.
        $disco->put("{$pedido}.tmp", json_encode([
            'id' => $id,
            'uf' => strtoupper($uf),
            'documento' => preg_replace('/\D/', '', $documento),
            'criado_em' => now()->toIso8601String(),
        ]));
        $disco->move("{$pedido}.tmp", $pedido);

        $limite = microtime(true) + $esperaSegundos;
        while (microtime(true) < $limite) {
            if ($disco->exists($resposta)) {
                $dados = json_decode((string) $disco->get($resposta), true);
                $disco->delete($resposta);

                return [
                    'status' => (string) ($dados['status'] ?? 'erro'),
                    'registros' => array_values((array) ($dados['registros'] ?? [])),
                    'mensagem' => $dados['mensagem'] ?? null,
                ];
            }
            usleep(250_000);
        }

        // Desistiu: tira o pedido da fila para o atendente não gastar a origem por ninguém.
        $disco->delete($pedido);

        return $this->falha('indisponivel', 'O CCC não respondeu a tempo. Tente de novo em instantes.');
    }

    public function atendenteVivo(): bool
    {
        $disco = Storage::disk('local');
        $arquivo = self::RAIZ.'/status.json';
        if (! $disco->exists($arquivo)) {
            return false;
        }

        $status = json_decode((string) $disco->get($arquivo), true);
        $ts = $status['ts'] ?? null;
        if (! is_string($ts) || ($status['sessao'] ?? null) === 'EXPIRADA') {
            return false;
        }

        return Carbon::parse($ts)->diffInSeconds(now(), true) <= self::BATIMENTO_MAX_SEGUNDOS;
    }

    /**
     * Registro que vale como "a IE" do alvo. Habilitada antes de não habilitada; por tipo, Normal >
     * Produtor Rural > demais > Substituto Tributário. A de ST é inscrição AUXILIAR (só para as
     * obrigações de substituição) — no lote 764 ela empatou com a de produtor rural e, por ser a
     * primeira da tabela, virou "a IE" da filial. Ordem estável: empate mantém a ordem da origem.
     *
     * @param  list<array<string, string>>  $registros
     * @return array<string, string>|null
     */
    public static function principal(array $registros): ?array
    {
        usort($registros, fn (array $a, array $b) => self::peso($b) <=> self::peso($a)); // usort é estável no PHP 8

        return $registros[0] ?? null;
    }

    /**
     * A IE que pode ir para o cadastro SEM ninguém escolher — ou `null` quando é ambíguo.
     *
     * Inequívoca: uma só IE habilitada; ou, entre várias habilitadas, uma só "IE Normal". Qualquer
     * outro caso (produtor rural + substituto tributário, duas normais…) é decisão de quem conhece o
     * caso: nada é gravado e todas ficam à vista para escolher. Foi o lote 764 — o sistema escolheu a
     * de ST por desempate e gravou no cadastro. Sem nenhuma habilitada, vale só a IE única.
     *
     * @param  list<array<string, string>>  $registros
     * @return array<string, string>|null
     */
    public static function inequivoca(array $registros): ?array
    {
        $habilitadas = array_values(array_filter($registros, fn (array $r) => stripos($r['situacao_ie'] ?? '', 'habilitad') === 0));

        if ($habilitadas === []) {
            return count($registros) === 1 ? $registros[0] : null;
        }
        if (count($habilitadas) === 1) {
            return $habilitadas[0];
        }

        $normais = array_values(array_filter($habilitadas, fn (array $r) => stripos($r['tipo_ie'] ?? '', 'normal') !== false));

        return count($normais) === 1 ? $normais[0] : null;
    }

    /**
     * Todas, na ordem de preferência de `principal()`.
     *
     * @param  list<array<string, string>>  $registros
     * @return list<array<string, string>>
     */
    public static function ordenadas(array $registros): array
    {
        usort($registros, fn (array $a, array $b) => self::peso($b) <=> self::peso($a));

        return $registros;
    }

    /** @param array<string, string> $r */
    private static function peso(array $r): int
    {
        $tipo = mb_strtolower($r['tipo_ie'] ?? '');
        $porTipo = match (true) {
            str_contains($tipo, 'normal') => 3,
            str_contains($tipo, 'produtor') => 2,
            str_contains($tipo, 'substitut') => 0,
            default => 1,
        };

        return (stripos($r['situacao_ie'] ?? '', 'habilitad') === 0 ? 10 : 0) + $porTipo;
    }

    /** @return array{status: string, registros: list<array<string, string>>, mensagem: string} */
    private function falha(string $status, string $mensagem): array
    {
        return ['status' => $status, 'registros' => [], 'mensagem' => $mensagem];
    }
}
