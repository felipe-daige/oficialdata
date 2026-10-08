<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Banco Central — Valores a Receber, direto da consulta PÚBLICA do SVR
 * (`valoresareceber.bcb.gov.br/publico`), no lugar da revenda InfoSimples (`bcb/valores-receber`,
 * R$ 0,15 por chamada). Contrato: `docs/provedores/banco-central/bcb-valores-receber.md`.
 *
 * A consulta pública NÃO exige gov.br (só a área logada, que mostra saldo e instituição, exige o
 * gov.br do próprio titular). Ela diz apenas SE existem valores — exatamente o que a revenda
 * entregava. Três chamadas REST, sem sessão:
 *
 *  1. `GET /publico/rest/captcha` → `{imagemBase64, hash}` (captcha próprio, 5 caracteres).
 *  2. OCR da imagem pelo 2Captcha — custo NOSSO.
 *  3. `GET /publico/rest/valoresAReceber/{doc}/{dataISO}/{hash}/{resposta}` → `{temValorAReceber}`.
 *     `412` = captcha errado: pede outro desafio, até `tentativas_captcha`.
 *
 * 🔴 **OCR: 2Captcha, não CapSolver.** Medido em 2026-09-30: CapSolver 0/6, 2Captcha 3/4 (~5,6 s).
 *
 * 🔴 **Data errada responde `false`, igual a "sem valores".** Medido: Petrobras com a data de abertura
 * certa → `true`; com um dia a mais → `false`. A origem não distingue as duas coisas, e por isso a
 * mensagem do negativo fala em "documento e data informados" — nunca "o titular não tem valores".
 *
 * 🔴 **Documento só com dígitos.** Com a máscara (`33.000.167/0001-01`) as barras viram segmentos do
 * path e a origem responde `404`.
 *
 * `price` = tentativas de OCR × `custo_captcha`, em R$ — o que a consulta custou do nosso caixa,
 * NUNCA o preço de venda da fonte. Captcha não resolvido é falha nossa → `retry`, sem cobrar.
 */
class BcbSvrProvider implements ConsultaProvider
{
    public function __construct(private TwoCaptcha $ocr = new TwoCaptcha) {}

    public function nome(): string
    {
        return 'bcb_svr';
    }

    /**
     * @param  array{cpf?:string, cnpj?:string, documento?:string, data_nascimento?:string, data_abertura_empresa?:string}  $params
     */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $documento = preg_replace('/\D/', '', (string) ($params['cnpj'] ?? $params['cpf'] ?? $params['documento'] ?? '')) ?? '';
        $data = trim((string) ($params['data_nascimento'] ?? $params['data_abertura_empresa'] ?? ''));

        if ((strlen($documento) !== 11 && strlen($documento) !== 14) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) !== 1) {
            return new RespostaProvider('fatal', 422, ['_faltando' => 'documento_ou_data'],
                'A consulta ao Banco Central não foi feita: faltou o CPF/CNPJ ou a data. O valor volta ao seu saldo.',
                billable: false, price: 0.0);
        }

        $base = rtrim((string) config('consultas.providers.bcb_svr.base_url'), '/');
        $tentativas = max(1, (int) config('consultas.providers.bcb_svr.tentativas_captcha', 3));
        $custo = (float) config('consultas.providers.bcb_svr.custo_captcha', 0.01);
        $gasto = 0.0;

        for ($i = 1; $i <= $tentativas; $i++) {
            try {
                $desafio = $this->cliente()->get("{$base}/captcha");
            } catch (\Throwable $e) {
                return $this->falha('O Banco Central não respondeu: '.$e->getMessage(), $gasto);
            }

            $imagem = (string) ($desafio->json('imagemBase64') ?? '');
            $hash = (string) ($desafio->json('hash') ?? '');

            if (! $desafio->successful() || $imagem === '' || $hash === '') {
                return $this->falha('O Banco Central não entregou o captcha da consulta.', $gasto);
            }

            $resposta = $this->ocr->resolverImagem($imagem, ['case' => true]);
            $gasto += $custo;

            if ($resposta === null || $resposta === '') {
                continue;
            }

            try {
                $consulta = $this->cliente()->get(
                    "{$base}/valoresAReceber/{$documento}/{$data}/".rawurlencode($hash).'/'.rawurlencode($resposta),
                );
            } catch (\Throwable $e) {
                return $this->falha('O Banco Central não respondeu à consulta: '.$e->getMessage(), $gasto);
            }

            if ($consulta->status() === 412) {
                continue;
            }

            $tem = $consulta->json('temValorAReceber');

            if (! $consulta->successful() || ! is_bool($tem)) {
                return $this->falha("O Banco Central respondeu a consulta fora do formato esperado (HTTP {$consulta->status()}).", $gasto);
            }

            if ($tem) {
                $mensagem = 'O Banco Central informa que existem valores a receber para este documento.';

                return new RespostaProvider('sucesso', 200,
                    $this->envelope(200, [['possui_valores_receber' => true, 'mensagem' => $mensagem]]),
                    billable: false, price: round($gasto, 4), origemRespondeu: true);
            }

            $mensagem = 'Não foram encontrados valores a receber no Banco Central para o documento e a data informados.';

            return new RespostaProvider('nao_encontrado', 200, $this->envelope(612, [], $mensagem), $mensagem,
                billable: false, price: round($gasto, 4), origemRespondeu: true);
        }

        return $this->falha("O captcha do Banco Central não foi resolvido em {$tentativas} tentativas.", $gasto);
    }

    /** Envelope no formato da InfoSimples — `code`, `data`, `header.requested_at`. */
    private function envelope(int $code, array $data, ?string $mensagem = null): array
    {
        return array_filter([
            'code' => $code,
            'code_message' => $mensagem,
            'data' => $data,
            'header' => ['requested_at' => Carbon::now()->toIso8601String()],
        ], fn ($v) => $v !== null);
    }

    private function cliente()
    {
        return Http::timeout((int) config('consultas.providers.bcb_svr.timeout', 30))
            ->acceptJson()
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36',
                'Referer' => 'https://valoresareceber.bcb.gov.br/publico/',
            ]);
    }

    private function falha(string $mensagem, float $gasto): RespostaProvider
    {
        return new RespostaProvider('retry', 0, [], $mensagem, billable: false, price: round($gasto, 4));
    }
}
