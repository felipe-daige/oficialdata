<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\ComprovanteArquivador;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Pdf\TextoPdf;
use App\Services\Consultas\SefazRo\CertidaoRoDocumento;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;

/**
 * SEFIN-RO pelo robô próprio (09/12/2026): captcha de imagem por OCR pago, um envio por pedido, HTML
 * oficial preservado e PDF de impressão. CNPJ e CPF. Sem retry automático nem revenda por baixo.
 */
class SefazRoCertidaoProvider implements ConsultaProvider
{
    public function nome(): string
    {
        return 'sefaz_ro_certidao';
    }

    public static function documentoAceito(string $doc): bool
    {
        return preg_match('/^(\d{11}|\d{14})$/', $doc) === 1 && Documento::valido($doc);
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $doc = Documento::normalizar((string) ($params['documento'] ?? '')) ?? '';
        $owner = (string) ($params['responsavel_api_id'] ?? '');
        if (! self::documentoAceito($doc) || ! preg_match('/^[1-9]\d{0,15}$/', $owner)
            || ! \Illuminate\Support\Str::isUuid($params['pedido_id'] ?? '')) {
            return $this->falha('fatal', 'RO exige CNPJ ou CPF válido e intenção vinculada ao responsável; nenhum ato foi enviado.');
        }

        return $this->conferirEntrega(app(RpaClient::class)->sefazRoCertidao($doc, $params['pedido_id'], $owner), $doc, (int) $owner);
    }

    public function conferirEntrega(array $r, string $doc, int $responsavel): RespostaProvider
    {
        $falha = fn () => $this->falha('retry', 'RO não entregou certidão conferível. Não repetimos o envio nem usamos revenda.');
        $html = base64_decode((string) ($r['html_base64'] ?? ''), true);
        $pdf = base64_decode((string) ($r['pdf_base64'] ?? ''), true);
        if ($responsavel < 1 || ! self::documentoAceito($doc) || ($r['estado'] ?? '') !== 'SUCESSO'
            || ($r['formato_original'] ?? '') !== 'HTML' || ($r['pdf_tipo'] ?? '') !== 'IMPRESSAO_DERIVADA'
            || ! is_string($html) || $html === '' || strlen($html) > 2_000_000
            || ! is_string($pdf) || ! str_starts_with($pdf, '%PDF-') || strlen($pdf) > 5 * 1024 * 1024
            || ! hash_equals((string) ($r['html_sha256'] ?? ''), hash('sha256', $html))
            || ! hash_equals((string) ($r['sha256'] ?? ''), hash('sha256', $pdf))) {
            return $falha();
        }
        $dados = CertidaoRoDocumento::deHtml($html, $doc);
        if ($dados === null || ! $this->impressaoConfere($pdf, $doc, $dados)) {
            return $falha();
        }
        $arquivador = app(ComprovanteArquivador::class);
        $original = $arquivador->arquivarPaginaOrigem($html, $responsavel, 'CND Estadual RO '.$doc.' original', 'html');
        $impressao = $arquivador->arquivarBytes($pdf, $responsavel, 'pdf', 'CND Estadual RO '.$doc.' impressão derivada');
        if (empty($original['path']) || empty($impressao['path'])) {
            return $falha();
        }

        return new RespostaProvider('sucesso', 200, $dados + ['identidade_pdf_conferida' => true,
            'tipo_consulta' => strlen($doc) === 11 ? 'cpf' : 'cnpj',
            'certidao_pdf_arquivo' => $impressao['path'], 'certidao_pdf_arquivado_em' => $impressao['arquivado_em'],
            'certidao_pdf_sha256' => hash('sha256', $pdf),
            'documento_original_arquivo' => $original['path'], 'documento_original_sha256' => hash('sha256', $html),
            'documento_formato_original' => 'html', 'documento_pdf_tipo' => 'impressao_derivada'],
            billable: false, price: 0.0, origemRespondeu: true);
    }

    /**
     * A impressão do Chrome sai com letras espaçadas e o CNPJ partido no texto extraído ("631 12970000107",
     * medido em 10/12/2026). Compara sem espaços: título, "não constam", número da certidão e documento.
     */
    private function impressaoConfere(string $pdf, string $doc, array $dados): bool
    {
        $t = strtoupper(preg_replace('/\s+/u', '', \Illuminate\Support\Str::ascii(TextoPdf::melhorEsforco($pdf, true))) ?? '');

        return str_contains($t, 'CERTIDAONEGATIVADETRIBUTOSESTADUAIS') && str_contains($t, 'NAOCONSTAM')
            && str_contains($t, $dados['certidao_codigo']) && str_contains($t, $doc);
    }

    private function falha(string $status, string $mensagem): RespostaProvider
    {
        return new RespostaProvider($status, 0, [], $mensagem, billable: false, price: 0.0);
    }
}
