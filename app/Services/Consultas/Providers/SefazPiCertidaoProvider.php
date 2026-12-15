<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\ComprovanteArquivador;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\SefazPi\CertidaoPiDocumento;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;
use Illuminate\Support\Str;

final class SefazPiCertidaoProvider implements ConsultaProvider
{
    public function nome(): string
    {
        return 'sefaz_pi_certidao';
    }

    public static function documentoAceito(string $doc): bool
    {
        return preg_match('/^(\d{11}|\d{14})$/', $doc) === 1 && Documento::valido($doc);
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $doc = Documento::normalizar((string) ($params['documento'] ?? '')) ?? '';
        $responsavel = (string) ($params['responsavel_api_id'] ?? '');
        $pedido = (string) ($params['pedido_id'] ?? '');
        if (! self::documentoAceito($doc) || ! preg_match('/^[1-9]\d{0,15}$/', $responsavel) || ! Str::isUuid($pedido)) {
            return $this->falha('Informe um CPF ou CNPJ válido e uma intenção vinculada ao responsável.');
        }

        $r = app(RpaClient::class)->sefazPiCertidao($doc, $pedido, $responsavel);

        return $this->conferirEntrega($r, $doc, (int) $responsavel);
    }

    public function conferirEntrega(array $r, string $doc, int $responsavel): RespostaProvider
    {
        $id = (string) ($r['id'] ?? '');
        if (($r['codigo'] ?? '') === 'NAO_EMITIU_AUTOMATICA' && preg_match('/^\d{8,20}$/', $id)) {
            return $this->falha("O pedido nº {$id} ficou em análise na SEFAZ-PI.", true);
        }

        $pdf = base64_decode((string) ($r['pdf_base64'] ?? ''), true);
        if ($responsavel < 1 || ! self::documentoAceito($doc) || ($r['estado'] ?? '') !== 'SUCESSO'
            || ($r['formato_original'] ?? '') !== 'PDF' || ($r['pdf_tipo'] ?? '') !== 'ORIGINAL'
            || ! preg_match('/^\d{8,20}$/', $id)
            || ! is_string($pdf) || ! str_starts_with($pdf, '%PDF-') || strlen($pdf) > 5 * 1024 * 1024
            || ! hash_equals((string) ($r['sha256'] ?? ''), hash('sha256', $pdf))) {
            return $this->falha('A SEFAZ-PI não entregou um PDF conferível para este pedido.');
        }

        $dados = CertidaoPiDocumento::dePdf($pdf, $doc);
        if (! $dados['identidade_pdf_conferida']) {
            return $this->falha('O PDF da SEFAZ-PI não permitiu conferir a identificação do contribuinte.', true);
        }

        $arquivo = app(ComprovanteArquivador::class)->arquivarBytes($pdf, $responsavel, 'pdf', 'CND Estadual PI '.$doc);
        if (empty($arquivo['path'])) {
            return $this->falha('Não foi possível arquivar o PDF da SEFAZ-PI para este pedido.', true);
        }

        return new RespostaProvider('sucesso', 200, $dados + [
            'documento' => $doc,
            'tipo_consulta' => strlen($doc) === 11 ? 'cpf' : 'cnpj',
            'numero_solicitacao' => $id,
            'reemissao_vigente' => ($r['reemissao_vigente'] ?? false) === true,
            'tipo_solicitacao' => $r['tipoSolicitacao'] ?? null,
            'escopo' => 'debitos_estaduais',
            'certidao_pdf_arquivo' => $arquivo['path'],
            'certidao_pdf_arquivado_em' => $arquivo['arquivado_em'],
            'certidao_pdf_sha256' => hash('sha256', $pdf),
        ], billable: false, price: 0.0, origemRespondeu: true);
    }

    private function falha(string $mensagem, ?bool $origemRespondeu = null): RespostaProvider
    {
        return new RespostaProvider('fatal', 0, ['situacao' => 'INDETERMINADO'], $mensagem,
            billable: false, price: 0.0, origemRespondeu: $origemRespondeu, semRetentativa: true);
    }
}
