<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Cib\CibConsultaService;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use Illuminate\Support\Facades\Log;

/**
 * Cadastro Imobiliário Brasileiro (CIB), da LC 214/2025, pela tela "Consultar e Gerir Imóveis" da Receita.
 *
 * Não fala HTTP: delega ao {@see CibConsultaService}, que entrega o pedido ao atendente no Chrome
 * logado do `rpa-1` (docs/provedores/receita-federal/cib.md). A origem é gratuita; o único custo é o
 * captcha do login do portal, pago pelo freio próprio do atendente.
 *
 * 🔴 Sem fallback e sem `nao_encontrado` de fachada: atendente parado, sessão caída ou freio estourado
 * é `fatal` sem cobrar. "Fora do ar" nunca pode virar "o imóvel não tem CIB".
 */
class CibImovelProvider implements ConsultaProvider
{
    public const FORA_DO_AR = 'A consulta do CIB está fora do ar agora. Isso não diz nada sobre o imóvel. Nada foi cobrado.';

    public function __construct(private ?CibConsultaService $cib = null) {}

    public function nome(): string
    {
        return 'receita_cib';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $r = ($this->cib ??= app(CibConsultaService::class))->consultar($params);
        $status = (string) ($r['status'] ?? 'erro');
        $agora = now()->toIso8601String();

        if ($status === 'aguardando') {
            return new RespostaProvider('aguardando', 202, [], billable: false, price: 0.0);
        }
        if ($status === 'expirado') {
            return $this->falha('fatal', 'A Receita não respondeu a tempo.');
        }

        if ($status === 'sucesso' && is_array($r['imovel'] ?? null)) {
            return new RespostaProvider('sucesso', 200, [
                'header' => ['requested_at' => $agora],
                'data' => [$r['imovel'] + ['municipio_ibge' => $r['municipio_ibge'] ?? null]],
            ], null, billable: false, price: 0.0, origemRespondeu: true);
        }

        // A origem respondeu que não há CIB (ou a cidade ainda não está no cadastro): é resposta.
        if ($status === 'nao_encontrado' || $status === 'cidade_sem_cib') {
            $mensagem = trim((string) ($r['mensagem'] ?? '')) ?: 'Nenhum CIB foi localizado para este imóvel.';

            return new RespostaProvider('nao_encontrado', 200, [
                'header' => ['requested_at' => $agora],
                'errors' => [$mensagem],
                'data' => [],
            ], $mensagem, billable: false, price: 0.0, origemRespondeu: true);
        }

        if ($status === 'indisponivel') {
            Log::warning('cib: consulta sem atendente ou sem sessão', ['mensagem' => $r['mensagem'] ?? null]);

            return $this->falha('fatal', self::FORA_DO_AR);
        }

        return $this->falha('retry', trim((string) ($r['mensagem'] ?? '')) ?: 'O atendente do CIB não concluiu.');
    }

    private function falha(string $status, string $mensagem): RespostaProvider
    {
        return new RespostaProvider($status, 0, ['errors' => [$mensagem], 'data' => []], $mensagem, billable: false, price: 0.0);
    }
}
