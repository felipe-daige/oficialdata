<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\ComprovanteArquivador;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Pdf\TextoPdf;
use App\Services\Consultas\SefazTo\CertidaoToDocumento;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;

/**
 * SEFAZ-TO pelo robô próprio (10/12/2026): token do reCAPTCHA v2 pago, um "Confirmar" por pedido e o PDF
 * oficial da origem. CNPJ e CPF. Sem retry automático nem revenda por baixo.
 */
class SefazToCertidaoProvider implements ConsultaProvider
{
    public function nome(): string
    {
        return 'sefaz_to_certidao';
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
            return $this->falha('fatal', 'TO exige CNPJ ou CPF válido e intenção vinculada ao responsável; nenhum ato foi enviado.');
        }

        return $this->conferirEntrega(app(RpaClient::class)->sefazToCertidao($doc, $params['pedido_id'], $owner), $doc, (int) $owner);
    }

    public function conferirEntrega(array $r, string $doc, int $responsavel): RespostaProvider
    {
        $falha = fn () => $this->falha('retry', 'TO não entregou certidão conferível. Não repetimos o envio nem usamos revenda.');
        $pdf = base64_decode((string) ($r['pdf_base64'] ?? ''), true);
        if ($responsavel < 1 || ! self::documentoAceito($doc) || ($r['estado'] ?? '') !== 'SUCESSO'
            || ($r['formato_original'] ?? '') !== 'PDF' || ($r['pdf_tipo'] ?? '') !== 'ORIGINAL'
            || ! is_string($pdf) || ! str_starts_with($pdf, '%PDF-') || strlen($pdf) > 5 * 1024 * 1024
            || ! hash_equals((string) ($r['sha256'] ?? ''), hash('sha256', $pdf))) {
            return $falha();
        }
        // O veredito sai dos bytes do PDF da origem; o número que o robô leu precisa ser o mesmo.
        $dados = CertidaoToDocumento::deTexto(TextoPdf::melhorEsforco($pdf, true), $doc);
        if ($dados === null || (string) ($r['certidao_numero'] ?? '') !== $dados['certidao_codigo']) {
            return $falha();
        }
        $arquivo = app(ComprovanteArquivador::class)->arquivarBytes($pdf, $responsavel, 'pdf', 'CND Estadual TO '.$doc);
        if (empty($arquivo['path'])) {
            return $falha();
        }

        return new RespostaProvider('sucesso', 200, $dados + ['identidade_pdf_conferida' => true,
            'tipo_consulta' => strlen($doc) === 11 ? 'cpf' : 'cnpj',
            'certidao_pdf_arquivo' => $arquivo['path'], 'certidao_pdf_arquivado_em' => $arquivo['arquivado_em'],
            'certidao_pdf_sha256' => hash('sha256', $pdf)],
            billable: false, price: 0.0, origemRespondeu: true);
    }

    private function falha(string $status, string $mensagem): RespostaProvider
    {
        return new RespostaProvider($status, 0, [], $mensagem, billable: false, price: 0.0);
    }
}
