<?php

namespace App\Services\Consultas\Mte;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Certidão de Débitos Trabalhistas do MTE pela aba logada do Chrome do login humano.
 *
 * Emitir exige sessão gov.br, e o POST leva um token do Turnstile invisível que só a página ganha.
 * Por isso este serviço não fala HTTP: deixa um pedido em arquivo no storage compartilhado e o
 * `docker/rpa/ferramentas/mte-atendente.mjs` emite NA PRÓPRIA ABA logada, devolvendo o caminho do
 * PDF no volume e o texto dele. Mesmo molde do `CccConsultaService` — ver o docblock de lá para o
 * porquê de não haver rota HTTP no `rpa-1`. Doc: docs/provedores/mte/mte-certidao.md.
 */
class MteCertidaoService
{
    private const RAIZ = 'rpa/mte';

    /** O atendente grava batimento a cada 30 s; 90 s sem batimento = ele parou. */
    private const BATIMENTO_MAX_SEGUNDOS = 90;

    /**
     * @return array{status: string, arquivo?: ?string, texto?: string, mensagem: ?string}
     *                                                                                     `status`: sucesso · documento_recusado · sessao_expirada · indisponivel · erro
     */
    public function emitir(string $documento, int $esperaSegundos = 90): array
    {
        if (! $this->atendenteVivo()) {
            return $this->falha('indisponivel', 'A emissão da certidão do MTE está fora do ar agora.');
        }

        $disco = Storage::disk('local');
        $id = (string) Str::uuid();
        $pedido = self::RAIZ."/pedidos/{$id}.json";
        $resposta = self::RAIZ."/respostas/{$id}.json";

        // Escrita atômica: o atendente só enxerga `*.json`, então o `.tmp` nunca é lido pela metade.
        $disco->put("{$pedido}.tmp", json_encode([
            'id' => $id,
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
                    'arquivo' => isset($dados['arquivo']) ? (string) $dados['arquivo'] : null,
                    'texto' => (string) ($dados['texto'] ?? ''),
                    'mensagem' => $dados['mensagem'] ?? null,
                ];
            }
            usleep(250_000);
        }

        // Desistiu: tira o pedido da fila para o atendente não emitir por ninguém.
        $disco->delete($pedido);

        return $this->falha('erro', 'O MTE não respondeu a tempo.');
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

    /** @return array{status: string, mensagem: string} */
    private function falha(string $status, string $mensagem): array
    {
        return ['status' => $status, 'mensagem' => $mensagem];
    }
}
