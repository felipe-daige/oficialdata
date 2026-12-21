<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\ComprovanteArquivador;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Pdf\TextoPdf;
use App\Services\Consultas\SefazAm\CertidaoAmDocumento;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;
use Symfony\Component\Process\Process;

/** AM: HTML original preservado e PDF derivado. Nova tentativa só com zero envios confirmados. */
class SefazAmCertidaoProvider implements ConsultaProvider
{
    public function nome(): string
    {
        return 'sefaz_am_certidao';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $doc = Documento::normalizar((string) ($params['documento'] ?? '')) ?? '';
        $owner = (string) ($params['responsavel_api_id'] ?? '');
        // Qualquer CNPJ desde 08/12/2026 (antes, só os dois do piloto). `CertidaoAmDocumento` só
        // aceita negativa do próprio alvo: outro desfecho não vira veredito, vira `retry` com estorno.
        if (($params['tipo'] ?? 'cnpj') !== 'cnpj' || ! preg_match('/^\d{14}$/', $doc)
            || ! preg_match('/^[1-9]\d{0,15}$/', $owner) || ! \Illuminate\Support\Str::isUuid($params['pedido_id'] ?? '')) {
            return $this->falha('fatal', 'AM exige CNPJ e intenção vinculada ao responsável; nenhum ato foi enviado.');
        }
        $r = app(RpaClient::class)->sefazAmCertidao($doc, $params['pedido_id'], $owner);

        if (($r['estado'] ?? null) === 'FALHA' && ($r['codigo'] ?? null) === 'AM_NADA_ENVIADO'
            && ($r['posts'] ?? null) === 0) {
            return $this->falha('retry', 'Nenhum pedido foi enviado à SEFAZ-AM. Pode tentar novamente.');
        }

        return $this->conferirEntrega($r, $doc, (int) $owner);
    }

    public function conferirEntrega(array $r, string $doc, int $responsavel): RespostaProvider
    {
        $falha = fn () => $this->falha('retry', 'AM não entregou original e impressão conferíveis; confira o pedido anterior. Não repetimos nem usamos revenda.',
            semRetentativa: true);
        $html = base64_decode((string) ($r['html_base64'] ?? ''), true);
        $pdf = base64_decode((string) ($r['pdf_base64'] ?? ''), true);
        if ($responsavel < 1 || ! preg_match('/^\d{14}$/', $doc)
            || ($r['estado'] ?? '') !== 'SUCESSO' || ($r['posts'] ?? null) !== 1
            || ($r['formato_original'] ?? '') !== 'HTML' || ($r['pdf_tipo'] ?? '') !== 'IMPRESSAO_DERIVADA'
            || ($r['html_content_type'] ?? '') !== 'text/html;charset=ISO-8859-1'
            || ! is_string($html) || $html === '' || strlen($html) > 2_000_000
            || ! is_string($pdf) || ! str_starts_with($pdf, '%PDF-') || strlen($pdf) > 5 * 1024 * 1024
            || ! hash_equals((string) ($r['html_sha256'] ?? ''), hash('sha256', $html))
            || ! hash_equals((string) ($r['sha256'] ?? ''), hash('sha256', $pdf))) {
            return $falha();
        }
        $dados = CertidaoAmDocumento::deHtml($html, $doc);
        if ($dados === null || ! $this->impressaoConfere($pdf, $doc, $dados)) {
            return $falha();
        }
        $original = app(ComprovanteArquivador::class)->arquivarPaginaOrigem($html, $responsavel,
            'CND Estadual AM '.$doc.' original', 'html');
        if (empty($original['path'])) {
            return $falha();
        }
        $impressao = app(ComprovanteArquivador::class)->arquivarBytes($pdf, $responsavel, 'pdf',
            'CND Estadual AM '.$doc.' impressão derivada');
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

    private function falha(string $status, string $mensagem, bool $semRetentativa = false): RespostaProvider
    {
        return new RespostaProvider($status, 0, [], $mensagem, billable: false, price: 0.0, semRetentativa: $semRetentativa);
    }

    private function impressaoConfere(string $pdf, string $documento, array $original): bool
    {
        if (CertidaoAmDocumento::deTexto(TextoPdf::melhorEsforco($pdf, true), $documento) === $original) {
            return true;
        }
        // Um texto longo do extrator nativo pode não representar corretamente o layout do Skia.
        // A segunda leitura continua sobre os mesmos bytes e precisa concordar com todo o HTML.
        try {
            $processo = new Process(['pdftotext', '-layout', '-', '-']);
            $processo->setInput($pdf)->setTimeout(10)->run();

            return $processo->isSuccessful()
                && CertidaoAmDocumento::deTexto($processo->getOutput(), $documento) === $original;
        } catch (\Throwable) {
            return false;
        }
    }
}
