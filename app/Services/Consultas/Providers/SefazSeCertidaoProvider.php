<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\ComprovanteArquivador;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Pdf\TextoPdf;
use App\Services\Consultas\SefazSe\CertidaoSeDocumento;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

/**
 * CND estadual de SE pelo robô próprio, para qualquer CNPJ ou CPF (aberta em 09/12/2026).
 *
 * O robô entra no portal com o A1 da casa e emite para o documento pedido; nenhuma revenda. O PDF é o
 * original do report fazendário, conferido (alvo, número, datas, autenticação) antes de arquivar.
 * Até 09/12/2026 só aceitava o CNPJ da casa (piloto).
 */
class SefazSeCertidaoProvider implements ConsultaProvider
{
    public function nome(): string
    {
        return 'sefaz_se_certidao';
    }

    /** CNPJ ou CPF numérico com DV válido. */
    public static function documentoAceito(string $doc): bool
    {
        return preg_match('/^(\d{11}|\d{14})$/', $doc) === 1 && Documento::valido($doc);
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $doc = Documento::normalizar((string) ($params['documento'] ?? '')) ?? '';
        $owner = (string) ($params['responsavel_api_id'] ?? '');
        if (! self::documentoAceito($doc) || ! Str::isUuid($params['pedido_id'] ?? '') || ! preg_match('/^[1-9]\d{0,15}$/', $owner)) {
            return $this->falha('fatal', 'SE exige CNPJ ou CPF válido e pedido vinculado ao responsável; nada foi enviado ao portal.');
        }

        $r = app(RpaClient::class)->sefazSeCertidao($doc, $params['pedido_id'], $owner);
        if (($r['codigo'] ?? '') === 'SE_NAO_EMITIU') {
            $msg = trim((string) ($r['mensagem_origem'] ?? ''));

            return $this->falha('fatal', 'A SEFAZ-SE não emitiu a certidão'.($msg !== '' ? ': '.Str::limit($msg, 300) : '.'), true);
        }

        return $this->conferirEntrega($r, $doc, (int) $owner);
    }

    public function conferirEntrega(array $r, string $doc, int $owner): RespostaProvider
    {
        $pdf = base64_decode((string) ($r['pdf_base64'] ?? ''), true);
        if ($owner < 1 || ($r['estado'] ?? '') !== 'SUCESSO' || ! is_string($pdf) || ! str_starts_with($pdf, '%PDF-')
            || strlen($pdf) > 5 * 1024 * 1024 || ! hash_equals((string) ($r['sha256'] ?? ''), hash('sha256', $pdf))) {
            return $this->falha('retry', 'SE não entregou o PDF da certidão; a consulta será refeita sem revenda.');
        }
        $dados = CertidaoSeDocumento::deTexto(TextoPdf::melhorEsforco($pdf, true), $doc);
        if ($dados === null) {
            try {
                $p = new Process(['pdftotext', '-layout', '-', '-']);
                $p->setInput($pdf)->setTimeout(10)->run();
                $dados = $p->isSuccessful() ? CertidaoSeDocumento::deTexto($p->getOutput(), $doc) : null;
            } catch (\Throwable) {
            }
        }
        if ($dados === null) {
            return $this->falha('retry', 'SE: identidade, escopo ou datas do original não conferem.', true);
        }
        $arquivo = app(ComprovanteArquivador::class)->arquivarBytes($pdf, $owner, 'pdf', 'CND Estadual SE '.$doc.' original');
        if (empty($arquivo['path'])) {
            return $this->falha('retry', 'SE: arquivamento pendente, recuperar sem emitir novamente.', true);
        }

        return new RespostaProvider('sucesso', 200, $dados + ['identidade_pdf_conferida' => true,
            'certidao_pdf_arquivo' => $arquivo['path'], 'certidao_pdf_arquivado_em' => $arquivo['arquivado_em'],
            'certidao_pdf_sha256' => hash('sha256', $pdf)], billable: false, price: 0.0, origemRespondeu: true);
    }

    private function falha(string $status, string $mensagem, ?bool $respondeu = null): RespostaProvider
    {
        return new RespostaProvider($status, 0, ['errors' => [$mensagem]], $mensagem,
            billable: false, price: 0.0, origemRespondeu: $respondeu);
    }
}
