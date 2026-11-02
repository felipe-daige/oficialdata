<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Pdf\TextoPdf;
use App\Services\Consultas\SefazAp\CertidaoApDocumento;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;

/**
 * AP por Chromium no RPA existente. Contrato: docs/provedores/sefaz-ap/certidao-debitos.md.
 * Um POST emissor; sem solver, fallback pago ou retentativa. Gate comercial nasce fechado.
 */
class SefazApCertidaoProvider implements ConsultaProvider
{
    public function __construct(private ?RpaClient $rpa = null) {}

    public function nome(): string
    {
        return 'sefaz_ap_certidao';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $documento = Documento::normalizar((string) ($params['documento'] ?? '')) ?? '';
        if (($params['tipo'] ?? 'cnpj') !== 'cnpj' || ! preg_match('/^\d{14}$/', $documento) || ! Documento::valido($documento)) {
            return $this->falha('fatal', 'O caminho próprio AP está medido apenas para CNPJ numérico válido.');
        }

        $r = ($this->rpa ??= app(RpaClient::class))->sefazApCertidao($documento, $params['pedido_id'] ?? null);
        $origemRespondeu = isset($r['origem_http']) && (int) $r['origem_http'] > 0;
        $pdf = base64_decode((string) ($r['pdf_base64'] ?? ''), true);
        if (($r['estado'] ?? '') !== 'SUCESSO' || ($r['origem_http'] ?? null) !== 200
            || ! is_string($pdf) || ! str_starts_with($pdf, '%PDF-') || strlen($pdf) > 5 * 1024 * 1024
            || (($r['sha256'] ?? null) !== null && ! hash_equals((string) $r['sha256'], hash('sha256', $pdf)))) {
            return $this->falha('retry', 'A SEFAZ-AP não entregou PDF original conferível. Não repetimos a emissão automaticamente.', $origemRespondeu);
        }

        $dados = CertidaoApDocumento::deTexto(TextoPdf::melhorEsforco($pdf, true), $documento);
        if ($dados === null) {
            return $this->falha('retry', 'O documento AP não corresponde ao alvo ou ao contrato medido. Nenhum veredito foi atribuído.', true);
        }

        return new RespostaProvider('sucesso', 200, $dados + [
            'tipo_consulta' => 'cnpj',
            'certidao_pdf_base64' => base64_encode($pdf),
            'certidao_pdf_sha256' => hash('sha256', $pdf),
        ], billable: false, price: 0.0, origemRespondeu: true);
    }

    private function falha(string $status, string $mensagem, ?bool $origemRespondeu = null): RespostaProvider
    {
        return new RespostaProvider($status, 0, ['errors' => [$mensagem]], $mensagem,
            billable: false, price: 0.0, origemRespondeu: $origemRespondeu);
    }
}
