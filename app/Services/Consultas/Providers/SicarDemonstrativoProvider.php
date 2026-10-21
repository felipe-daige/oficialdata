<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\RecaptchaV2Cascata;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * CAR — demonstrativo da situação do imóvel pela consulta pública do `car.gov.br`, no lugar da
 * revenda InfoSimples (`car/demonstrativo`, R$ 0,24 por chamada).
 *
 * HTTP puro + reCAPTCHA v2 comprado ({@see RecaptchaV2Cascata}), sem navegador — a mesma receita
 * do CNJ improbidade. Medido em 2026-10-20 (`docs/provedores/sicar/smokes.md`):
 *  1. `GET /` — abre a sessão (`SICARCOOKIE_*`).
 *  2. `GET /recaptcha` — sitekey público, lido a cada consulta (o site pode trocá-lo).
 *  3. token do reCAPTCHA v2 para `https://car.gov.br/#/consultar`.
 *  4. `GET /imovel/demonstrativo/{car}/gerarComRecaptcha?recaptchaResponse=` — JSON
 *     `{status, mensagem, dados{cabecalho, areas, restricoes, temTI, temTQ}}`.
 *
 * 🔴 **Token vale UMA chamada.** O PDF (`/pdf/demonstrativo/...`) com o mesmo token voltou
 * "erro ao validar o reCAPTCHA". O PDF OFICIAL ("Demonstrativo da Situação das Informações
 * Declaradas no CAR", 3 páginas) sai com um SEGUNDO token — provado em 2026-10-21 (token 27 s, PDF
 * 21 s). Vai em `pdf_base64` e vira o comprovante (`comprovante_bytes_base64`); se falhar, o
 * demonstrativo é entregue igual e o comprovante volta a ser o nosso. Liga/desliga em
 * `consultas.providers.sicar_demonstrativo.pdf_oficial`.
 *
 * 🔴 **O site trata todo `status != "s"` como "CAR não encontrado" — inclusive o captcha recusado.**
 * Aqui não: o "não encontrado" vem ANTES, de graça, pelo WFS ({@see SicarWfsProvider}), e só quem
 * existe lá gasta captcha. Resposta que não é `s` depois disso é `retry`, nunca veredito.
 *
 * A saída imita o `data[0]` da InfoSimples (`situacao`, `condicao_cadastro`, `imovel{}`,
 * `reserva{}`, `regularidade_ambiental{}`, `solo{}`, `restricoes`), mais o que a revenda não dava
 * (Reserva Legal mínima exigida, sobreposições), para a `CarDemonstrativoFonte` normalizar.
 */
class SicarDemonstrativoProvider implements ConsultaProvider
{
    public function __construct(
        private ?RecaptchaV2Cascata $solver = null,
        private ?SicarWfsProvider $wfs = null,
    ) {}

    public function nome(): string
    {
        return 'sicar_demonstrativo';
    }

    /**
     * @param  array{car?:string}  $params
     */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $car = SicarWfsProvider::normalizarCar((string) ($params['car'] ?? ''));

        if ($car === null) {
            return new RespostaProvider('fatal', 422, ['_faltando' => 'car'],
                'O número do CAR não está no formato do SICAR (UF-código do município-código do imóvel). O valor volta ao seu saldo.',
                billable: false, price: 0.0);
        }

        // Existência de graça antes de comprar captcha. WFS fora do ar não decide nada: segue.
        $existe = ($this->wfs ?? app(SicarWfsProvider::class))->consultar('car/imovel', ['car' => $car]);
        if ($existe->status === 'nao_encontrado') {
            return $existe;
        }

        $cfg = (array) config('consultas.providers.sicar_demonstrativo', []);
        $base = rtrim((string) ($cfg['base_url'] ?? 'https://car.gov.br'), '/');
        $jar = new CookieJar;

        try {
            $this->cliente($jar, $base)->get($base.'/');
            $sitekey = (string) ($this->cliente($jar, $base)->get($base.'/recaptcha')->json('recaptcha') ?? '');
        } catch (\Throwable $e) {
            return $this->falha(0, 'O site do CAR não respondeu: '.$e->getMessage());
        }

        if ($sitekey === '') {
            return $this->falha(0, 'O site do CAR não informou a chave do reCAPTCHA.');
        }

        $token = ($this->solver ?? app(RecaptchaV2Cascata::class))->resolver(
            $sitekey,
            $base.'/#/consultar',
            null,
            (int) ($cfg['teto_captcha_segundos'] ?? 150),
        );

        if ($token === null) {
            return $this->falha(0, 'O reCAPTCHA do site do CAR não foi resolvido a tempo.');
        }

        try {
            $resposta = $this->cliente($jar, $base)
                ->withHeaders(['Accept' => 'application/json, text/plain, */*'])
                ->get("{$base}/imovel/demonstrativo/{$car}/gerarComRecaptcha", ['recaptchaResponse' => $token]);
        } catch (\Throwable $e) {
            return $this->falha(0, 'O demonstrativo do CAR não respondeu: '.$e->getMessage());
        }

        $json = $resposta->status() === 200 ? $resposta->json() : null;

        if (! is_array($json) || ($json['status'] ?? null) !== 's' || ! is_array($json['dados']['cabecalho'] ?? null)) {
            $mensagem = is_array($json) ? trim((string) ($json['mensagem'] ?? '')) : '';

            return $this->falha($resposta->status(), 'O site do CAR recusou o demonstrativo'.($mensagem !== '' ? ": {$mensagem}" : ' (HTTP '.$resposta->status().').'));
        }

        $data = $this->dataDe((array) $json['dados']);

        if ((bool) ($cfg['pdf_oficial'] ?? true)) {
            $pdf = $this->pdfOficial($jar, $base, $car, $sitekey, (int) ($cfg['teto_captcha_segundos'] ?? 150));
            if ($pdf !== null) {
                $data['pdf_base64'] = base64_encode($pdf);
            }
        }

        return new RespostaProvider('sucesso', 200, $this->envelope([$data]),
            billable: false, price: 0.0, origemRespondeu: true);
    }

    /**
     * O PDF oficial do demonstrativo, com um token NOVO (o da consulta já foi gasto). Qualquer
     * falha devolve `null`: o dado já foi entregue, e um documento que não veio não desfaz a consulta.
     */
    private function pdfOficial(CookieJar $jar, string $base, string $car, string $sitekey, int $teto): ?string
    {
        $token = ($this->solver ?? app(RecaptchaV2Cascata::class))->resolver($sitekey, $base.'/#/consultar', null, $teto);

        if ($token === null) {
            return null;
        }

        try {
            $resposta = $this->cliente($jar, $base)
                ->timeout((int) config('consultas.providers.sicar_demonstrativo.timeout_pdf', 60))
                ->get("{$base}/pdf/demonstrativo/{$car}/gerarComRecaptcha", ['recaptchaResponse' => $token]);
        } catch (\Throwable) {
            return null;
        }

        $corpo = $resposta->body();

        return $resposta->status() === 200 && str_starts_with($corpo, '%PDF') ? $corpo : null;
    }

    /** @return array<string, mixed> */
    private function dataDe(array $dados): array
    {
        $c = (array) ($dados['cabecalho'] ?? []);
        $a = (array) ($dados['areas'] ?? []);

        return [
            'car' => $c['codigo'] ?? null,
            'situacao' => $c['statusImovel'] ?? null,
            'condicao_cadastro' => $c['condicaoAnalise'] ?? null,
            'area_preservacao_permanente' => $a['areaAPP'] ?? null,
            'area_preservacao_permanente_area_remanescente_vegetacao_nativa' => $a['areaAPPSobrepostaRVN'] ?? null,
            'area_preservacao_permanente_area_rural_consolidada' => $a['areaAPPEmAC'] ?? null,
            'area_uso_restrito' => $a['areaUsoRestrito'] ?? null,
            'imovel' => [
                'area' => $c['area'] ?? null,
                'modulos_fiscais' => $c['modulosFiscais'] ?? null,
                'endereco_municipio' => $c['municipio'] ?? null,
                'endereco_uf' => $c['estado'] ?? null,
                'registro_data' => $c['dataRegistro'] ?? null,
                'retificacao_data' => $c['dataRetificacao'] ?? null,
                'analise_data' => $c['dataAnalise'] ?? null,
            ],
            'reserva' => [
                'situacao' => $a['situacaoRL'] ?? null,
                'area_minima_lei' => $a['areaRLMinimaExigidaLei'] ?? null,
                'area_legal_declarada' => $a['areaRLDeclarada'] ?? null,
                'area_legal_proposta' => $a['areaRLP'] ?? null,
                'area_averbada' => $a['areaRLA'] ?? null,
                'area_nao_averbada' => $a['areaRLANA'] ?? null,
            ],
            'regularidade_ambiental' => [
                // Sinal do SICAR: positivo = excedente, negativo = passivo.
                'passivo_excedente_reserva_legal' => $a['areaRLExcedentePassivo'] ?? null,
                'area_reserva_legal_recompor' => $a['areaRLRecompor'] ?? null,
                'area_preservacao_permanente_recompor' => $a['areaAPPRecompor'] ?? null,
            ],
            'solo' => [
                'area_nativa' => $a['areaRVN'] ?? null,
                'area_uso' => $a['areaUsoConsolidado'] ?? null,
                'area_servidao_administrativa' => $a['areaServidaoAdministrativa'] ?? null,
            ],
            'sobreposicoes' => [
                'outros_imoveis' => $a['areaSobreposicaoOutrosImoveis'] ?? null,
                'terra_indigena' => $a['areaSobreposicaoTI'] ?? null,
                'unidade_conservacao' => $a['areaSobreposicaoUC'] ?? null,
                'assentamento' => $a['areaSobreposicaoAssentamento'] ?? null,
            ],
            'restricoes' => is_array($dados['restricoes'] ?? null) ? $dados['restricoes'] : [],
            'data_demonstrativo' => $c['dataDemonstrativo'] ?? null,
        ];
    }

    /** Envelope no formato da InfoSimples — `code`, `data`, `header.requested_at`. */
    private function envelope(array $data): array
    {
        return [
            'code' => 200,
            'data' => $data,
            'header' => ['requested_at' => Carbon::now()->toIso8601String()],
        ];
    }

    private function cliente(CookieJar $jar, string $base)
    {
        return Http::timeout((int) config('consultas.providers.sicar_demonstrativo.timeout', 30))
            ->withOptions(['cookies' => $jar])
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36',
                'Referer' => $base.'/',
            ]);
    }

    private function falha(int $code, string $mensagem): RespostaProvider
    {
        return new RespostaProvider('retry', $code, [], $mensagem, billable: false, price: 0.0);
    }
}
