<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Incra\CcirDocumento;
use App\Services\Consultas\Incra\CcirFila;
use Illuminate\Support\Facades\Log;

/**
 * CCIR do Incra pela tela pública do SNCR, por robô próprio (25/12/2026). A origem é gratuita e o hCaptcha
 * libera sem desafio no Chrome honesto; quando abre desafio, o atendente paga centavos de classificação.
 *
 * Não fala HTTP: delega à {@see CcirFila}. O `data[0]` sai no formato da revenda ({@see CcirDocumento}), e a
 * `SncrCcirFonte` mapeia igual.
 *
 * 🔴 Sem fallback para a revenda e nada cobrado fora do sucesso: atendente parado é `fatal`; a origem
 * recusando (titular que não confere, imóvel inativo, código que não existe) é `fatal` com
 * `origemRespondeu` (o recado do Incra vai ao cliente, sem voto no breaker); silêncio é `retry`.
 */
class IncraCcirProvider implements ConsultaProvider
{
    public const FORA_DO_AR = 'A emissão do CCIR está fora do ar agora. Isso não diz nada sobre o imóvel. Nada foi cobrado.';

    public function __construct(private ?CcirFila $fila = null) {}

    public function nome(): string
    {
        return 'incra_ccir';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $documento = (string) ($params['cpf_titular'] ?? $params['cnpj_titular'] ?? '');
        $r = ($this->fila ??= app(CcirFila::class))->emitir([
            'codigo' => (string) ($params['codigo_imovel'] ?? ''),
            'uf' => (string) ($params['uf_sede'] ?? ''),
            'municipio' => (string) ($params['municipio_sede'] ?? ''),
            'documento' => $documento,
            'natureza' => $params['natureza_juridica'] ?? null,
        ]);
        $status = (string) ($r['status'] ?? 'erro');

        if ($status === 'indisponivel') {
            Log::warning('ccir: atendente parado');

            return $this->falha('fatal', self::FORA_DO_AR);
        }

        if (in_array($status, ['dados_divergentes', 'imovel_inativo', 'nao_encontrado', 'recusado'], true)) {
            $recado = trim((string) ($r['mensagem'] ?? ''));

            return $this->falha('fatal', 'O Incra não emitiu o CCIR'.($recado !== '' ? ': "'.rtrim($recado, '. ').'"' : '').'. Nada foi cobrado.', origemRespondeu: true);
        }

        if ($status !== 'sucesso') {
            return $this->falha('retry', trim((string) ($r['mensagem'] ?? '')) ?: 'O atendente do CCIR não concluiu.');
        }

        $data = CcirDocumento::ler((string) ($r['texto'] ?? ''), (array) ($r['tela'] ?? []));
        if (! isset($data['codigo_imovel'])) {
            return $this->falha('retry', 'O Incra entregou um CCIR que não pôde ser lido.');
        }

        return new RespostaProvider('sucesso', 200, [
            'header' => ['requested_at' => now()->toIso8601String()],
            // Relativo a `storage/app`; o job adota via `SncrCcirDiretaFonte::arquivoDoRpa()`.
            'data' => [$data + ['arquivo_rpa' => $r['arquivo'] ?? null, 'rodadas_captcha' => (int) ($r['rodadas'] ?? 0)]],
        ], null, billable: false, price: 0.0, origemRespondeu: true);
    }

    private function falha(string $status, string $mensagem, ?bool $origemRespondeu = null): RespostaProvider
    {
        return new RespostaProvider($status, 0, ['errors' => [$mensagem], 'data' => []], $mensagem,
            billable: false, price: 0.0, origemRespondeu: $origemRespondeu);
    }
}
