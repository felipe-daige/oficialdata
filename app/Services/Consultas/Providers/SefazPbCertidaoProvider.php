<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Pdf\TextoPdf;
use App\Services\Consultas\SefazPb\CertidaoPbDocumento;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;

/** PB visitante, contrato próprio, gate fechado. Sem solver, fallback ou retry. */
class SefazPbCertidaoProvider implements ConsultaProvider
{
    public function __construct(private ?RpaClient $rpa = null) {}

    public function nome(): string
    {
        return 'sefaz_pb_certidao';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $doc = Documento::normalizar((string) ($params['documento'] ?? '')) ?? '';
        if (($params['tipo'] ?? 'cnpj') !== 'cnpj' || ! in_array($doc, ['63112970000107', '44230464000160'], true)) {
            return $this->falha('fatal', 'O piloto PB aceita somente os dois CNPJs autorizados; demais alvos e tipos não estão homologados.');
        }
        $r = ($this->rpa ??= app(RpaClient::class))->sefazPbCertidao($doc);
        $pdf = base64_decode((string) ($r['pdf_base64'] ?? ''), true);
        if (($r['estado'] ?? '') !== 'SUCESSO' || ($r['posts_atf'] ?? null) !== 1
            || ! is_string($pdf) || ! str_starts_with($pdf, '%PDF-') || strlen($pdf) > 5 * 1024 * 1024
            || ! is_string($r['sha256'] ?? null) || ! hash_equals($r['sha256'], hash('sha256', $pdf))) {
            return $this->falha('retry', 'PB não entregou PDF original conferível. Pode exigir resolução humana do captcha; não repetimos o ato nem usamos revenda.', $r['origem_respondeu'] ?? null);
        }
        $dados = CertidaoPbDocumento::deTexto(TextoPdf::melhorEsforco($pdf, true), $doc);
        if ($dados === null) {
            return $this->falha('retry', 'O PDF PB, alvo, escopo, ressalvas ou datas não conferem; nenhum veredito foi atribuído.', true);
        }

        return new RespostaProvider('sucesso', 200, $dados + ['tipo_consulta' => 'cnpj',
            'certidao_pdf_base64' => base64_encode($pdf), 'certidao_pdf_sha256' => hash('sha256', $pdf)],
            billable: false, price: 0.0, origemRespondeu: true);
    }

    private function falha(string $status, string $mensagem, ?bool $respondeu = null): RespostaProvider
    {
        return new RespostaProvider($status, 0, ['errors' => [$mensagem]], $mensagem,
            billable: false, price: 0.0, origemRespondeu: $respondeu);
    }
}
