<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\ComprovanteArquivador;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Pdf\TextoPdf;
use App\Services\Consultas\SefazCe\CertidaoCeDocumento;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;
use Symfony\Component\Process\Process;

/** CE piloto: HTML original preservado e PDF derivado, sem retry ou fallback. */
class SefazCeCertidaoProvider implements ConsultaProvider
{
    public function nome(): string
    {
        return 'sefaz_ce_certidao';
    }

    /** CNPJ numérico com DV válido. Piloto de 2 CNPJs até 09/12/2026 (Felipe: cobertura própria das UFs). */
    public static function documentoAceito(string $doc): bool
    {
        return preg_match('/^\d{14}$/', $doc) === 1 && Documento::valido($doc);
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $doc = Documento::normalizar((string) ($params['documento'] ?? '')) ?? '';
        $owner = (string) ($params['responsavel_api_id'] ?? '');
        if (($params['tipo'] ?? 'cnpj') !== 'cnpj' || ! self::documentoAceito($doc)
            || ! preg_match('/^[1-9]\d{0,15}$/', $owner) || ! \Illuminate\Support\Str::isUuid($params['pedido_id'] ?? '')) {
            return $this->falha('fatal', 'CE exige CNPJ válido e intenção vinculada ao responsável; nenhum ato foi enviado.');
        }
        $r = app(RpaClient::class)->sefazCeCertidao($doc, $params['pedido_id'], $owner);

        return $this->conferirEntrega($r, $doc, (int) $owner);
    }

    public function conferirEntrega(array $r, string $doc, int $responsavel): RespostaProvider
    {
        $falha = fn () => $this->falha('retry', 'CE não entregou original e impressão conferíveis; confira o pedido anterior. Não repetimos nem usamos revenda.');
        $html = base64_decode((string) ($r['html_base64'] ?? ''), true);
        $pdf = base64_decode((string) ($r['pdf_base64'] ?? ''), true);
        if ($responsavel < 1 || ! self::documentoAceito($doc)
            || ($r['estado'] ?? '') !== 'SUCESSO' || ($r['posts'] ?? null) !== 1
            || ($r['formato_original'] ?? '') !== 'HTML' || ($r['pdf_tipo'] ?? '') !== 'IMPRESSAO_DERIVADA'
            || ($r['html_content_type'] ?? '') !== 'text/html;charset=UTF-8'
            || ! is_string($html) || $html === '' || strlen($html) > 2_000_000
            || ! is_string($pdf) || ! str_starts_with($pdf, '%PDF-') || strlen($pdf) > 5 * 1024 * 1024
            || ! hash_equals((string) ($r['html_sha256'] ?? ''), hash('sha256', $html))
            || ! hash_equals((string) ($r['sha256'] ?? ''), hash('sha256', $pdf))) {
            return $falha();
        }
        $dados = CertidaoCeDocumento::deHtml($html, $doc);
        if ($dados === null || ! $this->impressaoConfere($pdf, $doc, $dados)) {
            return $falha();
        }
        $original = app(ComprovanteArquivador::class)->arquivarPaginaOrigem($html, $responsavel,
            'CND Estadual CE '.$doc.' original', 'html');
        if (empty($original['path'])) {
            return $falha();
        }
        $impressao = app(ComprovanteArquivador::class)->arquivarBytes($pdf, $responsavel, 'pdf',
            'CND Estadual CE '.$doc.' impressão derivada');
        if (empty($impressao['path'])) {
            return $falha();
        }

        return new RespostaProvider('sucesso', 200, $dados + ['identidade_pdf_conferida' => true,
            'certidao_pdf_arquivo' => $impressao['path'], 'certidao_pdf_arquivado_em' => $impressao['arquivado_em'],
            'certidao_pdf_sha256' => hash('sha256', $pdf),
            'documento_original_arquivo' => $original['path'], 'documento_original_sha256' => hash('sha256', $html),
            'documento_formato_original' => 'html', 'documento_pdf_tipo' => 'impressao_derivada'],
            billable: false, price: 0.0, origemRespondeu: true);
    }

    private function falha(string $status, string $mensagem): RespostaProvider
    {
        return new RespostaProvider($status, 0, [], $mensagem, billable: false, price: 0.0);
    }

    private function impressaoConfere(string $pdf, string $documento, array $original): bool
    {
        if (CertidaoCeDocumento::deTexto(TextoPdf::melhorEsforco($pdf, true), $documento) === $original) {
            return true;
        }
        // Um texto longo do extrator nativo pode não representar corretamente o layout do Skia.
        // A segunda leitura continua sobre os mesmos bytes e precisa concordar com todo o HTML.
        try {
            $processo = new Process(['pdftotext', '-layout', '-', '-']);
            $processo->setInput($pdf)->setTimeout(10)->run();

            return $processo->isSuccessful()
                && CertidaoCeDocumento::deTexto($processo->getOutput(), $documento) === $original;
        } catch (\Throwable) {
            return false;
        }
    }
}
