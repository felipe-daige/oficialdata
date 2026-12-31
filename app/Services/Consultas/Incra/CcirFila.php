<?php

namespace App\Services\Consultas\Incra;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * CCIR do Incra pela tela pública do SNCR, no atendente do rpa-1 (`docker/rpa/ferramentas/ccir-atendente.mjs`).
 *
 * Fila de arquivo, como a das certidões da Receita ({@see \App\Services\Consultas\Rfb\CertidoesFila}): o
 * Laravel deixa o pedido no storage compartilhado e espera a resposta. O atendente abre um Chrome honesto
 * novo por pedido (o hCaptcha da tela libera sem desafio nele) e devolve os dados da página, o texto do PDF
 * e o caminho do PDF no volume. Uma emissão leva ~35 s.
 * Doc: docs/provedores/incra/ccir.md.
 */
class CcirFila
{
    private const RAIZ = 'rpa/ccir';

    /** O atendente grava batimento a cada 30 s; 90 s sem batimento = ele parou. */
    private const BATIMENTO_MAX_SEGUNDOS = 90;

    /** Chaves da resposta que seguem para o provider. */
    private const CHAVES = ['status', 'tela', 'texto', 'arquivo', 'mensagem', 'rodadas'];

    /**
     * @param  array{codigo: string, uf: string, municipio: string, documento: string, natureza?: ?string}  $pedido
     * @return array<string, mixed>
     */
    public function emitir(array $pedido, ?int $esperaSegundos = null): array
    {
        if (! $this->atendenteVivo()) {
            return ['status' => 'indisponivel', 'mensagem' => 'O atendente do CCIR está parado.'];
        }

        $disco = Storage::disk('local');
        $id = (string) Str::uuid();
        $arquivoPedido = self::RAIZ."/pedidos/{$id}.json";
        $arquivoResposta = self::RAIZ."/respostas/{$id}.json";

        // Escrita atômica: o atendente só enxerga `*.json`, então o `.tmp` nunca é lido pela metade.
        $disco->put("{$arquivoPedido}.tmp", json_encode($this->pedidoPara($id, $pedido), JSON_THROW_ON_ERROR));
        $disco->move("{$arquivoPedido}.tmp", $arquivoPedido);

        $limite = microtime(true) + ($esperaSegundos ?? (int) config('rpa.ccir.espera', 170));
        while (microtime(true) < $limite) {
            if ($disco->exists($arquivoResposta)) {
                $dados = (array) json_decode((string) $disco->get($arquivoResposta), true);
                $disco->delete($arquivoResposta);
                $saida = array_intersect_key($dados, array_flip(self::CHAVES));

                return isset($saida['status']) ? $saida : ['status' => 'erro', 'mensagem' => 'O atendente devolveu uma resposta ilegível.'];
            }
            $this->aguardar();
        }

        // Desistiu: tira o pedido da fila para o atendente não emitir para ninguém.
        $disco->delete($arquivoPedido);

        return ['status' => 'erro', 'mensagem' => 'O Incra não respondeu a tempo.'];
    }

    /** @return array<string, string> */
    public function pedidoPara(string $id, array $pedido): array
    {
        $documento = (string) preg_replace('/\D/', '', (string) ($pedido['documento'] ?? ''));

        return array_filter([
            'id' => $id,
            'codigo' => (string) preg_replace('/\D/', '', (string) ($pedido['codigo'] ?? '')),
            'uf' => strtoupper(trim((string) ($pedido['uf'] ?? ''))),
            'municipio' => trim((string) preg_replace('/\s+/', ' ', (string) ($pedido['municipio'] ?? ''))),
            'documento' => $documento,
            'natureza' => strlen($documento) === 14 ? trim((string) ($pedido['natureza'] ?? '')) : null,
            'criado_em' => now()->toIso8601String(),
        ], fn ($v) => $v !== null && $v !== '');
    }

    public function atendenteVivo(): bool
    {
        $disco = Storage::disk('local');
        $arquivo = self::RAIZ.'/status.json';
        if (! $disco->exists($arquivo)) {
            return false;
        }
        $ts = ((array) json_decode((string) $disco->get($arquivo), true))['ts'] ?? null;

        return is_string($ts) && Carbon::parse($ts)->diffInSeconds(now(), true) <= self::BATIMENTO_MAX_SEGUNDOS;
    }

    /** Intervalo do polling; separado para o teste fazer o papel do atendente. */
    protected function aguardar(): void
    {
        usleep(250_000);
    }
}
