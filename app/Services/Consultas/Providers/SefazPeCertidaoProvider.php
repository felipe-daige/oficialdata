<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Pdf\TextoPdf;
use App\Services\Consultas\SefazPe\CertidaoPeDocumento;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;

/** Portal PE autenticado. Homologação própria limitada; gate comercial fechado. */
class SefazPeCertidaoProvider implements ConsultaProvider
{
    public function __construct(private ?RpaClient $rpa = null) {}

    public function nome(): string
    {
        return 'sefaz_pe_certidao';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $documento = Documento::normalizar((string) ($params['documento'] ?? '')) ?? '';
        // Ato real só da própria empresa: não generalizar para terceiros antes de medir.
        if (($params['tipo'] ?? 'cnpj') !== 'cnpj' || $documento !== '63112970000107') {
            return $this->falha('fatal', 'O caminho próprio PE está homologado apenas para o CNPJ próprio medido; terceiros e outros tipos ainda não foram homologados.');
        }

        $r = ($this->rpa ??= app(RpaClient::class))->sefazPeCertidao($documento);
        $respondeu = isset($r['origem_respondeu']) ? (bool) $r['origem_respondeu'] : null;
        $pdf = base64_decode((string) ($r['pdf_base64'] ?? ''), true);
        if (($r['estado'] ?? '') !== 'SUCESSO' || ! is_string($pdf)
            || ! str_starts_with($pdf, '%PDF-') || strlen($pdf) > 5 * 1024 * 1024
            || ! is_string($r['sha256'] ?? null) || ! hash_equals($r['sha256'], hash('sha256', $pdf))) {
            return $this->falha('retry', 'A SEFAZ-PE não entregou PDF original conferível. Não repetimos a emissão automaticamente.', $respondeu);
        }

        $dados = CertidaoPeDocumento::deTexto(TextoPdf::melhorEsforco($pdf, true), $documento);
        if ($dados === null) {
            return $this->falha('retry', 'O PDF PE não corresponde ao alvo ou ao escopo negativo medido. Nenhum veredito foi atribuído.', true);
        }

        return new RespostaProvider('sucesso', 200, $dados + [
            'tipo_consulta' => 'cnpj',
            'certidao_pdf_base64' => base64_encode($pdf),
            'certidao_pdf_sha256' => hash('sha256', $pdf),
        ], billable: false, price: 0.0, origemRespondeu: true);
    }

    private function falha(string $status, string $mensagem, ?bool $respondeu = null): RespostaProvider
    {
        return new RespostaProvider($status, 0, ['errors' => [$mensagem]], $mensagem,
            billable: false, price: 0.0, origemRespondeu: $respondeu);
    }
}
