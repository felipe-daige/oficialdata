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
        // Qualquer CNPJ desde 08/12/2026 (antes, só os dois do piloto). O parser só aceita negativa
        // REGULAR do próprio alvo: outro desfecho não vira veredito, vira `retry` com estorno.
        if (($params['tipo'] ?? 'cnpj') !== 'cnpj' || ! preg_match('/^\d{14}$/', $doc)) {
            return $this->falha('fatal', 'A SEFAZ-PB emite por CNPJ; informe um CNPJ válido.');
        }
        $r = ($this->rpa ??= app(RpaClient::class))->sefazPbCertidao($doc, $params['pedido_id'] ?? null);
        if (($r['estado'] ?? '') !== 'SUCESSO') {
            $mensagem = match ($r['codigo'] ?? '') {
                'PEDIDO_INVALIDO' => 'O atendente PB recusou o identificador ou corpo do pedido antes da fila; nenhum ato foi iniciado.',
                'CAPTCHA_HUMANO_NECESSARIO' => 'PB apresentou desafio interativo no captcha oficial. É necessária resolução humana coordenada; não repetimos o ato.',
                'PEDIDO_JA_RECEBIDO_CONFERIR_RESULTADO', 'PEDIDO_ID_CONFLITANTE' => 'O identificador PB já foi recebido ou pertence a outro alvo. Confira o pedido anterior; nenhuma nova emissão foi iniciada.',
                default => 'O atendimento PB não concluiu documento conferível. A causa requer diagnóstico; não repetimos o ato nem usamos revenda.',
            };

            return $this->falha('retry', $mensagem, $r['origem_respondeu'] ?? null);
        }
        $pdf = base64_decode((string) ($r['pdf_base64'] ?? ''), true);
        if (($r['estado'] ?? '') !== 'SUCESSO' || ($r['posts_atf'] ?? null) !== 1
            || ! is_string($pdf) || ! str_starts_with($pdf, '%PDF-') || strlen($pdf) > 5 * 1024 * 1024
            || ! is_string($r['sha256'] ?? null) || ! hash_equals($r['sha256'], hash('sha256', $pdf))) {
            return $this->falha('retry', 'PB não entregou PDF original com hash e contagem conferíveis; não repetimos o ato nem usamos revenda.', $r['origem_respondeu'] ?? null);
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
