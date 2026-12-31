<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Rffp\RelatorioRffp;
use App\Support\PdfTexto;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Receita Federal: Representações Fiscais para Fins Penais encaminhadas ao MPF (serviço RFFP do
 * portal `servicos.receitafederal.gov.br/servico/rffp/`). Público, sem captcha e sem login.
 * Contrato: docs/provedores/receita-federal/rffp.md (recon de 22/12/2026, R$ 0).
 *
 * Duas chamadas na mesma sessão:
 *  1. `GET /servico/rffp/`: a página entrega o cookie do balanceador (`TS...`). 🔴 Sem ele a
 *     consulta não responde: medido, 60 s sem resposta e depois `504`.
 *  2. `GET /servico/rffp/rffp?cpf=<11>` ou `?cnpj=<8>`. Para empresa vai a RAIZ, como a própria
 *     tela faz por padrão: o relatório cobre matriz e filiais.
 *
 * Três respostas:
 *  - `text/plain` com `nenhum_registro_encontrado`: nada consta (`612`).
 *  - `application/pdf`: o relatório, lido pelo `pdftotext` e por `RelatorioRffp`. Os bytes seguem
 *    no envelope (`comprovante_bytes_base64`) e viram o comprovante da consulta.
 *  - `text/html` (a tela trata como "tempo excedido"), `5xx` ou nada: falha nossa de transporte,
 *    `retry` sem cobrar. Nunca vira "nada consta".
 *
 * PDF que não se deixa ler não absolve ninguém: a Receita só gera o PDF quando há representação,
 * então ele vira UM registro que manda ler o documento.
 */
class RfbRffpProvider implements ConsultaProvider
{
    public const NENHUM = 'nenhum_registro_encontrado';

    public function __construct(private PdfTexto $pdfTexto = new PdfTexto) {}

    public function nome(): string
    {
        return 'rfb_rffp';
    }

    /** @param array{cpf?:string, cnpj?:string, documento?:string} $params */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $cpf = preg_replace('/\D/', '', (string) ($params['cpf'] ?? '')) ?? '';
        $cnpj = preg_replace('/\D/', '', (string) ($params['cnpj'] ?? '')) ?? '';

        if (strlen($cpf) === 11) {
            $consulta = ['cpf' => $cpf];
            $pedido = $cpf;
        } elseif (strlen($cnpj) === 14 || strlen($cnpj) === 8) {
            $consulta = ['cnpj' => substr($cnpj, 0, 8)];
            $pedido = substr($cnpj, 0, 8);
        } else {
            return new RespostaProvider('fatal', 422, ['_faltando' => 'documento'],
                'A consulta à Receita Federal não foi feita: faltou o CPF ou o CNPJ. O valor volta ao seu saldo.',
                billable: false, price: 0.0);
        }

        $base = rtrim((string) config('consultas.providers.rfb_rffp.base_url'), '/');
        $jar = new CookieJar;

        try {
            $pagina = $this->cliente($jar, $base)->get($base.'/');
        } catch (\Throwable $e) {
            return $this->falha('A Receita Federal não respondeu: '.$e->getMessage());
        }

        if (! $pagina->successful()) {
            return $this->falha("A página da Receita Federal respondeu HTTP {$pagina->status()}.");
        }

        try {
            $resposta = $this->cliente($jar, $base)->get($base.'/rffp', $consulta);
        } catch (\Throwable $e) {
            return $this->falha('A Receita Federal não respondeu à consulta a tempo: '.$e->getMessage());
        }

        $tipo = strtolower((string) $resposta->header('Content-Type'));
        $corpo = $resposta->body();

        if ($resposta->successful() && str_starts_with($tipo, 'text/plain') && trim($corpo) === self::NENHUM) {
            $mensagem = 'A Receita Federal não tem representação fiscal para fins penais encaminhada ao MPF para este documento.';

            return new RespostaProvider('nao_encontrado', 200, $this->envelope(612, [], $mensagem), $mensagem,
                billable: false, price: 0.0, origemRespondeu: true);
        }

        if (! $resposta->successful() || ! str_starts_with($corpo, '%PDF')) {
            return $this->falha(str_starts_with($tipo, 'text/html')
                ? 'A Receita Federal não terminou o relatório a tempo.'
                : "A Receita Federal respondeu fora do formato esperado (HTTP {$resposta->status()}).");
        }

        $relatorio = RelatorioRffp::ler($this->pdfTexto->extrair($corpo));

        if (! RelatorioRffp::documentoConfere($relatorio['pesquisa'], $pedido)) {
            return $this->falha('A Receita Federal devolveu o relatório de outro documento.');
        }

        $registros = $relatorio['registros'] !== [] ? $relatorio['registros'] : [[
            'descricao' => 'A Receita Federal devolveu o relatório de representações para este documento, mas as '
                .'linhas não puderam ser lidas. Leia o documento anexo.',
        ]];

        return new RespostaProvider('sucesso', 200, $this->envelope(200, $registros) + array_filter([
            'data_count' => count($registros),
            'pesquisa' => $relatorio['pesquisa'],
            'periodo' => $relatorio['periodo'],
            'emitido_em' => $relatorio['emitido_em'],
            'comprovante_bytes_base64' => base64_encode($corpo),
        ]), billable: false, price: 0.0, origemRespondeu: true);
    }

    /** Envelope no formato da InfoSimples: `code`, `data`, `header.requested_at`. */
    private function envelope(int $code, array $data, ?string $mensagem = null): array
    {
        return array_filter([
            'code' => $code,
            'code_message' => $mensagem,
            'data' => $data,
            'header' => ['requested_at' => Carbon::now()->toIso8601String()],
        ], fn ($v) => $v !== null);
    }

    private function cliente(CookieJar $jar, string $base)
    {
        return Http::timeout((int) config('consultas.providers.rfb_rffp.timeout', 60))
            ->withOptions(['cookies' => $jar])
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36',
                'Referer' => $base.'/',
            ]);
    }

    private function falha(string $mensagem): RespostaProvider
    {
        return new RespostaProvider('retry', 0, [], $mensagem, billable: false, price: 0.0);
    }
}
