<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteCertidaoDireta;
use App\Services\Consultas\Providers\RpaRiDigitalCertidaoProvider;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Caminho próprio da certidão de inteiro teor do RI Digital — HOJE só a CONFERÊNCIA (etapa 2).
 *
 * O `CaminhoDiretoResolver` usa `pronta()` para escolher quem CONFERE e `protocoloPronto()` para
 * quem PROTOCOLA. Liberada, esta fonte confere todo pedido de certidão — inclusive os protocolados
 * pela revenda (mesma conta PJ) — e escolhe o anexo pela prova. O protocolo segue na revenda até o
 * plano F4. docs/provedores/onr/robos-matricula-certidao.md
 *
 * Estende a vendida para herdar mapeamento, prazo do cartório, expediente, validador e a trava
 * `FonteExigeCodigoNoPdf` do motor. Nada testa `instanceof RegistradoresCertidaoFonte` (conferido
 * em 2026-10-08).
 */
class RegistradoresCertidaoDiretaFonte extends RegistradoresCertidaoFonte implements FonteCertidaoDireta
{
    /** Conferir é grátis no robô: denso no começo — no #85 o cartório emitiu 1,5 min depois do protocolo. */
    private const CADENCIA = [2, 5, 10, 15, 30];

    public function chave(): string
    {
        return 'registradores_certidao_direta';
    }

    public function provider(): string
    {
        return 'rpa_ridigital_certidao';
    }

    public function pronta(): bool
    {
        // Falha de transporte não autoriza voltar à conferência paga.
        return in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    /** O pedido próprio é o plano F4. Até lá quem protocola é a revenda. */
    public function protocoloPronto(): bool
    {
        return false;
    }

    public function slugObter(array $alvo): string
    {
        return RpaRiDigitalCertidaoProvider::SLUG_CONFERIR;
    }

    public function paramsObter(array $alvo, array $correlacao): array
    {
        return ['protocolo' => (string) ($correlacao['numero_pedido'] ?? '')];
    }

    public function prazoInicialMinutos(): int
    {
        return self::CADENCIA[0];
    }

    public function intervaloVerificacaoMinutos(int $tentativa): int
    {
        if (isset(self::CADENCIA[$tentativa])) {
            return self::CADENCIA[$tentativa];
        }

        $denso = max(1, (int) config('consultas.registradores.certidao_prazo_inicial_minutos', 30));

        return $tentativa - count(self::CADENCIA) < $this->prazoEntregaMinutos() / $denso
            ? $denso
            : (int) config('consultas.registradores.certidao_intervalo_longo_minutos', 60);
    }

    /** A janela continua a da revenda; as conferências densas do começo são a mais. */
    public function maxVerificacoes(): int
    {
        return parent::maxVerificacoes() + count(self::CADENCIA);
    }

    public function mapearObter(array $data): array
    {
        $arquivo = (string) ($data['arquivo'] ?? '');
        $protocolo = strtoupper(trim((string) ($data['numero_pedido'] ?? '')));
        $caminhoValido = preg_match('/^[A-Z]{1,2}\d{6,}[A-Z]?$/D', $protocolo) === 1
            && preg_match('~^rpa/ridigital/certidao/'.preg_quote($protocolo, '~').'/[A-Za-z0-9]{6,20}\.pdf$~D', $arquivo) === 1;

        if (! $caminhoValido || ! Storage::disk('local')->exists($arquivo)) {
            Log::warning('Certidão própria: arquivo ausente ou fora do pedido', ['protocolo' => $protocolo]);

            return ['pronta' => false, 'bloco' => []];
        }

        $bytes = (string) Storage::disk('local')->get($arquivo);
        $sha256 = $data['sha256'] ?? null;
        if (! str_starts_with($bytes, '%PDF-')
            || ($sha256 !== null && (! is_string($sha256) || ! hash_equals(hash('sha256', $bytes), $sha256)))) {
            Log::warning('Certidão própria: integridade do PDF inválida', ['protocolo' => $protocolo]);

            return ['pronta' => false, 'bloco' => []];
        }

        $bloco = $this->mapearSucesso(['numero_pedido' => $data['numero_pedido'] ?? null]);
        unset($bloco['comprovante']);
        $bloco['comprovante_bytes_base64'] = base64_encode($bytes);

        return ['pronta' => true, 'bloco' => $bloco];
    }

    public function etapa2AindaProcessando(array $raw): bool
    {
        $erros = implode(' ', array_map('strval', (array) ($raw['errors'] ?? [])));

        return str_contains($erros, RpaRiDigitalCertidaoProvider::EM_ABERTO) || parent::etapa2AindaProcessando($raw);
    }
}
