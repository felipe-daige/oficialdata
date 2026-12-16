<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\ComprovanteArquivador;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\SefazPe\CertidaoPeDocumento;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class SefazPeCertidaoProvider implements ConsultaProvider
{
    public const NOME = 'sefaz_pe_regularidade';

    public function nome(): string
    {
        return self::NOME;
    }

    public static function documentoAceito(string $documento): bool
    {
        return preg_match('/^(?:\d{11}|\d{14})$/D', $documento) === 1 && Documento::valido($documento);
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $doc = preg_replace('/[.\/-]/', '', trim((string) ($params['documento'] ?? ''))) ?? '';
        $responsavel = (string) ($params['responsavel_api_id'] ?? '');
        $pedido = (string) ($params['pedido_id'] ?? '');
        if (! self::documentoAceito($doc) || ! preg_match('/^[1-9]\d{0,15}$/D', $responsavel)
            || ! Str::isUuid($pedido)) {
            return $this->falha('Informe um CPF ou CNPJ válido e um pedido vinculado ao responsável.');
        }

        return $this->conferirEntrega(app(RpaClient::class)->sefazPeCertidao($doc, $pedido), $doc, (int) $responsavel);
    }

    public function conferirEntrega(array $r, string $doc, int $responsavel): RespostaProvider
    {
        if (($r['codigo'] ?? null) === 'SESSAO_SP_VIVA_PE_SEM_LOGIN') {
            return $this->falha('O portal da SEFAZ-PE solicitou login durante uma sessão válida do SP.',
                raw: ['codigo' => $r['codigo']], httpCode: 503);
        }

        if (($r['codigo'] ?? null) === 'ORIGEM_INDISPONIVEL' || ($r['origem_status'] ?? null) === 500
            || ($r['origem_http'] ?? null) === 500) {
            return $this->falha('O serviço de Certidão de Regularidade Fiscal da SEFAZ-PE está indisponível.', httpCode: 503);
        }

        $protocolo = is_string($r['protocolo'] ?? null) && strlen($r['protocolo']) <= 120 ? trim($r['protocolo']) : '';
        $irregularidades = is_array($r['irregularidades'] ?? null) ? $r['irregularidades'] : [];
        if (($r['estado'] ?? null) === 'IRREGULARIDADES_SEM_PDF' && $irregularidades !== []) {
            return $this->falha('A SEFAZ-PE informou irregularidades e não disponibilizou a certidão.', true, [
                'desfecho' => 'IRREGULARIDADES_SEM_PDF',
                'protocolo' => $protocolo ?: null,
                'irregularidades' => $irregularidades,
            ]);
        }

        $pdf = base64_decode((string) ($r['pdf_base64'] ?? ''), true);
        if ($responsavel < 1 || ! self::documentoAceito($doc) || ($r['estado'] ?? null) !== 'SUCESSO'
            || ($r['formato_original'] ?? null) !== 'PDF' || ($r['pdf_tipo'] ?? null) !== 'ORIGINAL'
            || $protocolo === '' || ! is_string($pdf) || ! str_starts_with($pdf, '%PDF-')
            || strlen($pdf) > 5 * 1024 * 1024 || ! hash_equals((string) ($r['sha256'] ?? ''), hash('sha256', $pdf))) {
            // O motivo do robô não vai ao cliente; fica no log para conferência (16/12/2026).
            $codigo = $r['codigo'] ?? null;
            Log::warning('sefaz_pe.sem_pdf', [
                'estado' => is_string($r['estado'] ?? null) ? Str::limit($r['estado'], 40, '') : null,
                'codigo' => is_string($codigo) && preg_match('/^[A-Z0-9_]{1,80}$/D', $codigo) ? $codigo : null,
                'relogins' => (int) ($r['relogins'] ?? 0),
                'custo_estimado_brl' => (float) ($r['custo_estimado_brl'] ?? 0),
            ]);

            return $this->falha('A SEFAZ-PE não entregou um PDF original conferível para este pedido.');
        }

        $dados = CertidaoPeDocumento::dePdf($pdf, $doc);
        if ($dados === null || $dados['situacao'] !== ($r['situacao'] ?? null)) {
            return $this->falha('O texto do PDF da SEFAZ-PE não permitiu conferir o alvo e a situação da certidão.', true);
        }

        $arquivo = app(ComprovanteArquivador::class)->arquivarBytes($pdf, $responsavel, 'pdf', 'Certidão de Regularidade Fiscal PE '.$doc);
        if (empty($arquivo['path'])) {
            return $this->falha('Não foi possível arquivar o PDF da SEFAZ-PE para este pedido.', true);
        }

        $custo = (float) ($r['custo_estimado_brl'] ?? 0);

        return new RespostaProvider('sucesso', 200, $dados + [
            'documento' => $doc,
            'tipo_consulta' => strlen($doc) === 11 ? 'cpf' : 'cnpj',
            'protocolo' => $protocolo,
            'irregularidades' => $irregularidades,
            'certidao_pdf_arquivo' => $arquivo['path'],
            'certidao_pdf_arquivado_em' => $arquivo['arquivado_em'],
            'certidao_pdf_sha256' => hash('sha256', $pdf),
        ], billable: false, price: $custo, origemRespondeu: true);
    }

    private function falha(string $mensagem, bool $origemRespondeu = false, array $raw = [], int $httpCode = 0): RespostaProvider
    {
        return new RespostaProvider('fatal', $httpCode, $raw, $mensagem,
            billable: false, price: 0.0, origemRespondeu: $origemRespondeu, semRetentativa: true);
    }
}
