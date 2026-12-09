<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\ComprovanteArquivador;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Pdf\TextoPdf;
use App\Services\Consultas\SefazSc\CertidaoScDocumento;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

/** SC em manutenção: entrega do job nativo ou recuperação, sem revenda. */
class SefazScCertidaoProvider implements ConsultaProvider
{
    public function nome(): string
    {
        return 'sefaz_sc_certidao';
    }

    /** CNPJ numérico com DV válido. Até 09/12/2026 só o CNPJ da casa (piloto). */
    public static function documentoAceito(string $doc): bool
    {
        return preg_match('/^\d{14}$/', $doc) === 1 && Documento::valido($doc);
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $doc = Documento::normalizar((string) ($params['documento'] ?? '')) ?? '';
        $owner = (string) ($params['responsavel_api_id'] ?? '');
        if (! self::documentoAceito($doc) || ! Str::isUuid($params['pedido_id'] ?? '') || ! preg_match('/^[1-9]\d{0,15}$/', $owner)) {
            return $this->falha('fatal', 'SC exige CNPJ válido e intenção vinculada ao responsável.');
        }

        return $this->conferirEntrega(app(RpaClient::class)->sefazScCertidao($doc, $params['pedido_id'], $owner), $doc, (int) $owner);
    }

    public function conferirEntrega(array $r, string $doc, int $owner): RespostaProvider
    {
        $pdf = base64_decode((string) ($r['pdf_base64'] ?? ''), true);
        if ($owner < 1 || ! self::documentoAceito($doc) || ($r['estado'] ?? '') !== 'SUCESSO'
            || ! is_string($pdf) || ! str_starts_with($pdf, '%PDF-') || strlen($pdf) > 5 * 1024 * 1024
            || ! hash_equals((string) ($r['sha256'] ?? ''), hash('sha256', $pdf))) {
            return $this->falha('retry', 'SC não entregou original conferível. Confira a intenção anterior; não reenviamos nem usamos revenda.');
        }
        $dados = CertidaoScDocumento::deTexto(TextoPdf::melhorEsforco($pdf, true), $doc);
        if ($dados === null) {
            try {
                $p = new Process(['pdftotext', '-layout', '-', '-']);
                $p->setInput($pdf)->setTimeout(10)->run();
                $dados = $p->isSuccessful() ? CertidaoScDocumento::deTexto($p->getOutput(), $doc) : null;
            } catch (\Throwable) {
            }
        }
        if ($dados === null) {
            return $this->falha('retry', 'SC: identidade, datas ou escopo do PDF não conferem.');
        }
        $arquivo = app(ComprovanteArquivador::class)->arquivarBytes($pdf, $owner, 'pdf', 'CND Estadual SC '.$doc.' original');
        if (empty($arquivo['path'])) {
            return $this->falha('retry', 'SC: original ainda não arquivado; recuperar sem emitir novamente.');
        }

        return new RespostaProvider('sucesso', 200, $dados + ['identidade_pdf_conferida' => true,
            'certidao_pdf_arquivo' => $arquivo['path'], 'certidao_pdf_arquivado_em' => $arquivo['arquivado_em'],
            'certidao_pdf_sha256' => hash('sha256', $pdf)], billable: false, price: 0.0, origemRespondeu: true);
    }

    private function falha(string $status, string $mensagem): RespostaProvider
    {
        return new RespostaProvider($status, 0, [], $mensagem, billable: false, price: 0.0);
    }
}
