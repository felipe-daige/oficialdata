<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Support\Egresso\CadeiaIncompleta;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Situação fiscal do imóvel no "Cidadão Online" da Prescon (Oracle APEX), por HTTP. Primeira
 * prefeitura: Itapecerica da Serra (07/12/2026). Sem captcha e sem senha: o portal "loga" pela
 * inscrição imobiliária.
 *
 * Fluxo medido com o navegador e reproduzido aqui (`docs/provedores/prefeituras/prescon.md`):
 *
 *  1. `GET f?p={app}:1` → link "Segunda Via de IPTU" (página 3), com a sessão APEX na URL.
 *  2. `GET` desse link → a página 101 (login por inscrição), com sal, checksums e itens ocultos.
 *  3. `POST wwv_flow.accept` com `p_request=LOGIN` e `p_json`. 🔴 O rádio "Tipo de Inscrição"
 *     (`P101_TIPO_INSCRICAO`) chega VAZIO do servidor (a lista de opções não carrega) e o navegador
 *     erra o envio; aqui ele vai direto como `I` (imobiliária), que é o valor do próprio link.
 *  4. Página 3: tabela dos débitos do exercício em aberto (`td headers="EXERCICIO"` etc.).
 *  5. `GET f?p={app}:25:{sessão}` → "Consulta Débitos em Dívida Ativa" do mesmo imóvel.
 *
 * 🔴 As duas páginas mostram nome, CPF e endereço de entrega do dono. Nada disso sai daqui: o
 * resultado leva só exercício, tributo e valor.
 *
 * Dívida ativa sem a frase "Não existem débitos pendentes" e sem tabela legível é `retry`: dizer
 * "sem débitos" a partir de uma página que não entendemos seria afirmar regularidade sem prova.
 */
class PresconSituacaoProvider implements ConsultaProvider
{
    private const SEM_DIVIDA = 'Não existem débitos pendentes';

    public function nome(): string
    {
        return 'prescon_situacao';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $inscricao = self::mascarar((string) ($params['inscricao'] ?? ''));
        if ($inscricao === null) {
            return new RespostaProvider('nao_encontrado', 200, $this->identificacao($params, null),
                'A inscrição imobiliária de Itapecerica da Serra tem 18 dígitos (99999.99.99.9999.99.999). Confira o número no carnê do IPTU.',
                billable: false, price: 0.0, origemRespondeu: true);
        }

        $base = rtrim((string) ($params['base_url'] ?? ''), '/').'/';
        $app = preg_replace('/\D/', '', (string) ($params['app'] ?? '')) ?: '1679';
        $http = $this->cliente(new CookieJar);

        try {
            $inicio = $http->get($base."f?p={$app}:1::::::");
            if (! $inicio->successful()
                || preg_match('/f\?p='.$app.':3:\d+:[^"\'\s<>]*P101_TIPO_INSCRICAO[^"\'\s<>]*/', (string) $inicio->body(), $link) !== 1) {
                return $this->falha('O portal da prefeitura não abriu a página de IPTU.', $params);
            }

            $login = (string) $http->get($base.html_entity_decode($link[0]))->body();
            $form = $this->formulario($login);
            if ($form === null) {
                return $this->falha('O portal da prefeitura não abriu o acesso pela inscrição.', $params);
            }

            $pagina3 = $http->asForm()->post($base.$form['acao'], $form['campos'] + [
                'p_json' => json_encode($form['json']($inscricao), JSON_UNESCAPED_UNICODE),
            ]);
            if (! $pagina3->successful()) {
                return $this->falha('O portal da prefeitura não respondeu à consulta da inscrição.', $params);
            }
            $html3 = (string) $pagina3->body();

            if (preg_match('/O N[º°o] da Inscri[çc][ãa]o Imobili[áa]ria est[áa] incorreta/u', $html3) === 1) {
                return new RespostaProvider('nao_encontrado', 200, $this->identificacao($params, $inscricao),
                    'A Prefeitura de Itapecerica da Serra não reconheceu esta inscrição imobiliária. Confira o número no carnê do IPTU.',
                    billable: false, price: 0.0, origemRespondeu: true);
            }

            $iptu = $this->linhas($html3);
            if ($iptu === null) {
                return $this->falha('A página de IPTU da prefeitura veio num formato que não reconhecemos.', $params);
            }

            $pagina25 = $http->get($base."f?p={$app}:25:{$form['instancia']}:::25");
            if (! $pagina25->successful()) {
                return $this->falha('A consulta de dívida ativa da prefeitura não respondeu.', $params);
            }
            $html25 = (string) $pagina25->body();
            $divida = str_contains(html_entity_decode($html25), self::SEM_DIVIDA) ? [] : $this->linhas($html25);
            if ($divida === null || ($divida === [] && ! str_contains(html_entity_decode($html25), self::SEM_DIVIDA))) {
                return $this->falha('A página de dívida ativa da prefeitura veio num formato que não reconhecemos.', $params);
            }
        } catch (\Throwable $e) {
            return $this->falha('O portal da prefeitura não respondeu: '.class_basename($e).'.', $params);
        }

        $totalIptu = round(array_sum(array_column($iptu, 'total')), 2);
        $totalDivida = round(array_sum(array_column($divida, 'total')), 2);

        return new RespostaProvider('sucesso', 200, $this->identificacao($params, $inscricao) + [
            'iptu_em_aberto' => $iptu,
            'total_iptu' => $totalIptu,
            'divida_ativa' => $divida,
            'total_divida' => $totalDivida,
            'tem_debito' => $iptu !== [] || $divida !== [],
        ], null, billable: false, price: 0.0, origemRespondeu: true);
    }

    /** `99999.99.99.9999.99.999`, a máscara do portal; `null` quando não há 18 dígitos. */
    public static function mascarar(string $inscricao): ?string
    {
        $digitos = preg_replace('/\D/', '', $inscricao) ?? '';

        return strlen($digitos) === 18
            ? preg_replace('/^(\d{5})(\d{2})(\d{2})(\d{4})(\d{2})(\d{3})$/', '$1.$2.$3.$4.$5.$6', $digitos)
            : null;
    }

    /**
     * Ação, campos do POST e o montador do `p_json` da página de login por inscrição.
     *
     * @return array{acao: string, instancia: string, campos: array<string, string>, json: \Closure}|null
     */
    private function formulario(string $html): ?array
    {
        $valor = function (string $id) use ($html): ?string {
            if (preg_match('/<input[^>]*\bid="'.preg_quote($id, '/').'"[^>]*>/', $html, $tag) !== 1) {
                return null;
            }

            return preg_match('/\bvalue="([^"]*)"/', $tag[0], $v) === 1 ? html_entity_decode($v[1], ENT_QUOTES | ENT_HTML5) : '';
        };

        if (preg_match('/<form[^>]*action="([^"]*wwv_flow\.accept[^"]*)"/', $html, $acao) !== 1
            || ($instancia = $valor('pInstance')) === null || $instancia === ''
            || ($sal = $valor('pSalt')) === null
            || ($protegido = $valor('pPageItemsProtected')) === null
            || ! str_contains($html, 'P101_IMOB_ID')) {
            return null;
        }

        $itens = [];
        preg_match_all('/<input type="hidden" name="(P\d+_[A-Z0-9_]+)" id="\1"[^>]*value="([^"]*)"/', $html, $ocultos, PREG_SET_ORDER);
        foreach ($ocultos as [, $nome, $v]) {
            if (in_array($nome, ['P101_TIPO_INSCRICAO', 'P101_IMOB_ID'], true)) {
                continue;
            }
            $item = ['n' => $nome, 'v' => html_entity_decode($v, ENT_QUOTES | ENT_HTML5)];
            if (preg_match('/<input type="hidden" data-for="'.$nome.'" value="([^"]*)"/', $html, $ck) === 1) {
                $item['ck'] = html_entity_decode($ck[1], ENT_QUOTES | ENT_HTML5);
            }
            $itens[] = $item;
        }

        return [
            'acao' => html_entity_decode($acao[1], ENT_QUOTES | ENT_HTML5),
            'instancia' => $instancia,
            'campos' => [
                'p_flow_id' => (string) $valor('pFlowId'),
                'p_flow_step_id' => (string) $valor('pFlowStepId'),
                'p_instance' => $instancia,
                'p_debug' => '',
                'p_request' => 'LOGIN',
                'p_reload_on_submit' => 'A',
                'p_page_submission_id' => (string) $valor('pPageSubmissionId'),
            ],
            'json' => fn (string $inscricao) => [
                'salt' => $sal,
                'pageItems' => [
                    'itemsToSubmit' => [...$itens,
                        ['n' => 'P101_TIPO_INSCRICAO', 'v' => 'I'],
                        ['n' => 'P101_IMOB_ID', 'v' => $inscricao],
                    ],
                    'protected' => $protegido,
                    'rowVersion' => '',
                    'formRegionChecksums' => [],
                ],
            ],
        ];
    }

    /**
     * Linhas de débito de um relatório APEX (`td headers="..."`): exercício, tributo e total. Lista
     * vazia quando a página tem o relatório sem linhas; `null` quando não há relatório reconhecível.
     *
     * @return list<array{exercicio: string, tributo: string, total: float}>|null
     */
    private function linhas(string $html): ?array
    {
        if (! str_contains($html, 'headers="EXERCICIO"') && ! str_contains($html, 'id="EXERCICIO"')) {
            return null;
        }

        $linhas = [];
        preg_match_all('/<tr[^>]*>(.*?)<\/tr>/s', $html, $trs);
        foreach ($trs[1] as $tr) {
            if (! str_contains($tr, 'headers="EXERCICIO"')) {
                continue;
            }
            $celula = function (array $nomes) use ($tr): string {
                foreach ($nomes as $nome) {
                    if (preg_match('/<td[^>]*headers="'.$nome.'"[^>]*>(.*?)<\/td>/su', $tr, $m) === 1) {
                        return trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5));
                    }
                }

                return '';
            };
            $total = $celula(['TOTAL', 'VALOR_TOTAL', 'VLR_TOTAL']);
            $linhas[] = [
                'exercicio' => $celula(['EXERCICIO']),
                'tributo' => $celula(['DES_TRIBUTO', 'TRIBUTO']),
                'total' => (float) str_replace(['.', ','], ['', '.'], preg_replace('/[^\d.,]/', '', $total) ?? '0'),
            ];
        }

        return $linhas;
    }

    /** @return array<string, string|null> */
    private function identificacao(array $params, ?string $inscricao): array
    {
        return [
            'municipio' => (string) ($params['municipio'] ?? 'Itapecerica da Serra'),
            'uf' => strtoupper((string) ($params['uf'] ?? 'SP')),
            'inscricao' => $inscricao ?? trim((string) ($params['inscricao'] ?? '')),
        ];
    }

    private function falha(string $mensagem, array $params): RespostaProvider
    {
        return new RespostaProvider('retry', 0, $this->identificacao($params, null), $mensagem,
            billable: false, price: 0.0);
    }

    private function cliente(CookieJar $jar): PendingRequest
    {
        $opcoes = ['cookies' => $jar];
        if (($bundle = CadeiaIncompleta::bundle('prescon')) !== null) {
            $opcoes['verify'] = $bundle;
        }

        return Http::timeout((int) config('consultas.providers.prescon_situacao.timeout', 40))
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36',
                'Accept' => 'text/html,application/xhtml+xml',
            ])
            ->withOptions($opcoes);
    }
}
