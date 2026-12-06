<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Pdf\TextoPdf;
use App\Services\Consultas\SefazSp\CertidaoSpDocumento;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;

/** Piloto SIDEB com alvos autorizados; sem CPF/CPEN ou fallback até medição. */
class SefazSpCertidaoProvider implements ConsultaProvider
{
    public const CNPJS_PILOTO = ['63112970000107', '44230464000160'];

    public function __construct(private ?RpaClient $rpa = null) {}

    public static function documentoAutorizado(string $documento): bool
    {
        return in_array($documento, self::CNPJS_PILOTO, true)
            || hash('sha256', $documento) === 'dd4f748a94ea83796adfc55680b09076e92b3282dbf437590bfe055564f93d46';
    }

    public function nome(): string
    {
        return 'sefaz_sp_certidao';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $documento = Documento::normalizar((string) ($params['documento'] ?? '')) ?? '';
        if (($params['tipo'] ?? 'cnpj') !== 'cnpj' || ! self::documentoAutorizado($documento)) {
            return $this->falha('fatal', 'O piloto SP aceita somente os CNPJs autorizados; demais alvos e desfechos não estão homologados.');
        }

        $r = ($this->rpa ??= app(RpaClient::class))->sefazSpCertidao($documento, $params['pedido_id'] ?? null);
        $respondeu = isset($r['origem_respondeu']) ? (bool) $r['origem_respondeu'] : null;
        $pdf = base64_decode((string) ($r['pdf_base64'] ?? ''), true);
        if (($r['estado'] ?? '') !== 'SUCESSO' || ! is_string($pdf) || ! str_starts_with($pdf, '%PDF-')
            || strlen($pdf) > 5 * 1024 * 1024 || ! is_string($r['sha256'] ?? null)
            || ! hash_equals($r['sha256'], hash('sha256', $pdf))) {
            return $this->falha('retry', 'SP não entregou PDF original conferível; não repetimos a emissão automaticamente.', $respondeu);
        }

        $dados = CertidaoSpDocumento::deTexto(TextoPdf::melhorEsforco($pdf, true), $documento, $r);
        if ($dados === null) {
            return $this->falha('retry', 'O PDF SP, o alvo, o escopo ou a data do link da origem não conferem. Nenhum veredito ou vencimento foi atribuído.', true);
        }

        return new RespostaProvider('sucesso', 200, $dados + [
            'tipo_consulta' => 'cnpj', 'certidao_pdf_base64' => base64_encode($pdf),
            'certidao_pdf_sha256' => hash('sha256', $pdf),
        ], billable: false, price: 0.0, origemRespondeu: true);
    }

    private function falha(string $status, string $mensagem, ?bool $respondeu = null): RespostaProvider
    {
        return new RespostaProvider($status, 0, ['errors' => [$mensagem]], $mensagem,
            billable: false, price: 0.0, origemRespondeu: $respondeu);
    }
}
