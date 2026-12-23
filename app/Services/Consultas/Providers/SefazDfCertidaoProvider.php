<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Pdf\TextoPdf;
use App\Services\Consultas\SefazDf\CertidaoDfDocumento;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;

/** DF permite nova tentativa apenas quando o atendente confirmou que nada foi enviado. */
class SefazDfCertidaoProvider implements ConsultaProvider
{
    public function __construct(private ?RpaClient $rpa = null) {}

    public function nome(): string
    {
        return 'sefaz_df_certidao';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $doc = Documento::normalizar((string) ($params['documento'] ?? '')) ?? '';
        // Qualquer CNPJ desde 08/12/2026 (antes, só os dois do piloto). `CertidaoDfDocumento` só
        // aceita negativa do próprio alvo: outro desfecho não vira veredito, vira `retry` com estorno.
        if (($params['tipo'] ?? 'cnpj') !== 'cnpj' || ! preg_match('/^\d{14}$/', $doc)) {
            return $this->falha('fatal', 'A Receita do DF emite por CNPJ nesta fonte; informe um CNPJ válido.');
        }
        $r = ($this->rpa ??= app(RpaClient::class))->sefazDfCertidao($doc, $params['pedido_id'] ?? null);
        if (($r['estado'] ?? null) === 'FALHA' && ($r['codigo'] ?? null) === 'DF_NADA_ENVIADO'
            && ($r['posts'] ?? null) === 0) {
            return $this->falha('retry', 'Nenhum pedido foi enviado à Receita do DF. Pode tentar novamente.');
        }
        if (($r['estado'] ?? '') !== 'SUCESSO') {
            return $this->falha('retry', 'DF não concluiu documento conferível. Por favor, confira a operação e a verificação nativa.', semRetentativa: true);
        }
        $pdf = base64_decode((string) ($r['pdf_base64'] ?? ''), true);
        if (($r['posts'] ?? null) !== 1 || ($r['relatorios'] ?? null) !== 1
            || ! is_string($pdf) || ! str_starts_with($pdf, '%PDF-') || strlen($pdf) > 5 * 1024 * 1024
            || ! is_string($r['sha256'] ?? null) || ! hash_equals($r['sha256'], hash('sha256', $pdf))) {
            return $this->falha('retry', 'DF não entregou original com hash e contagens conferíveis. Não repetimos.', semRetentativa: true);
        }
        $dados = CertidaoDfDocumento::deTexto(TextoPdf::melhorEsforco($pdf, true), $doc);
        if ($dados === null) {
            return $this->falha('retry', 'PDF DF não confere alvo, escopo, finalidade ou datas. Nenhum veredito foi atribuído.', semRetentativa: true);
        }

        return new RespostaProvider('sucesso', 200, $dados + ['tipo_consulta' => 'cnpj',
            'certidao_pdf_base64' => base64_encode($pdf), 'certidao_pdf_sha256' => hash('sha256', $pdf)],
            billable: false, price: 0.0, origemRespondeu: true);
    }

    private function falha(string $status, string $mensagem, bool $semRetentativa = false): RespostaProvider
    {
        return new RespostaProvider($status, 0, [], $mensagem, billable: false, price: 0.0, semRetentativa: $semRetentativa);
    }
}
