<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Eproc\ParteConsultada;
use App\Support\Documento;
use App\Support\Egresso\Egresso;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * eproc do TJSP por CPF/CNPJ, pela consulta avançada PÚBLICA (`tjsp@consulta_publica_eproc`), sem login.
 *
 * É o botão "Consulta avançada: EPROC" da consulta unificada. Até 01/12/2026 a documentação dizia que o
 * eproc do TJSP só aceitava número; esta tela busca por número, nome, CPF/CNPJ e OAB.
 *
 * ## O fluxo, como a própria tela faz (medido em 01/12/2026, docs/provedores/tjsp/smokes.md)
 *
 * 1. GET do formulário. Dele saem o sitekey do Turnstile, a ação ASSINADA da busca por documento
 *    (`data-acaoConsultaAssinada` da opção `CP`, com `hash`) e os órgãos (`retornaOrgaosConsulta()`).
 * 2. Turnstile resolvido pela MESMA saída residencial do resto da conversa (o token é amarrado ao IP).
 * 3. POST `validar_captcha` → `{"Status":"Ok"}`. Recusa vem em XML (`<erro descricao="Captcha Inválido">`).
 * 4. Um POST da ação assinada por órgão (`SP`, `EF`, `CR` no 1º grau; `TJSP` no 2º), cada um com JSON
 *    `{resultados: [...]}`. Um captcha vale para todos.
 *
 * ## Limites medidos
 *
 * - **Teto de 1.000 linhas por órgão**, sem paginação e sem total declarado: o INSS devolveu 995 em SP e
 *   1.000 na EF, contra 2.061 e 8.538 só no nosso índice de distribuição desde jul/2025. Órgão que chega
 *   a `limite_corte` marca a relação como limitada.
 * - A busca casa o documento EXATO do cadastro. Ente com muitos estabelecimentos pode vir incompleto
 *   (USP: 22 dos 46 do índice); empresa de CNPJ único e CPF bateram em laço fechado.
 * - Agente `GuzzleHttp/7`: o host do 1º grau corta navegador declarado (`EsajProvider::AGENTE_EPROC`).
 *
 * A linha traz o último evento, não a trilha: `leitura_rasa`. A trilha completa vem pela porta por
 * número do `EsajProvider`, quando o processo é monitorado.
 */
class TjspEprocPublicoProvider implements ConsultaProvider
{
    /** Ponto de egresso: o mesmo da porta por número do eproc do TJSP, que já exige a residencial. */
    private const PONTO = 'tjsp_esaj_porta_eproc';

    public function __construct(private ?CapSolver $capsolver = null) {}

    public function nome(): string
    {
        return 'tjsp_eproc';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $grau = explode('/', trim($slug, '/'))[1] ?? '';
        $base = (string) config("consultas.providers.tjsp_eproc.hosts.{$grau}", '');
        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));

        if ($base === '') {
            return $this->recusa('Grau sem consulta avançada do eproc do TJSP.');
        }
        if (($params['processo'] ?? '') !== '' && $documento === '') {
            return $this->recusa('Esta fonte busca por CPF/CNPJ; o processo por número é lido pela porta do e-SAJ.');
        }
        if (! Documento::valido($documento)) {
            return $this->recusa('Informe um CPF ou CNPJ válido.');
        }

        $saida = Egresso::para(self::PONTO, Str::random(10));
        if ($saida->recusa() || $saida->url() === null) {
            return $this->retry('Sem saída residencial para o eproc do TJSP.', 0.0);
        }

        $jar = new CookieJar;
        $cliente = fn (): PendingRequest => $saida->aplicar(Http::withOptions(['cookies' => $jar])
            ->timeout((int) config('consultas.providers.tjsp_eproc.timeout', 90))
            ->withHeaders(['User-Agent' => EsajProvider::AGENTE_EPROC, 'Accept-Encoding' => 'gzip, deflate']));
        $formularioUrl = $base.'/externo_controlador.php?acao=tjsp@consulta_publica_eproc/consultar';

        try {
            $formulario = $this->texto($cliente()->get($formularioUrl));
        } catch (\Throwable $e) {
            return $this->retry('O formulário do eproc do TJSP não respondeu: '.Str::limit($e->getMessage(), 120), 0.0);
        }

        if (! preg_match('/data-sitekey="([^"]+)"/', $formulario, $sitekey)
            || ! preg_match('/data-acaoConsultaAssinada="([^"]*consultar_processos_por_documento_parte[^"]*)"/', $formulario, $acao)) {
            return $this->retry('O formulário do eproc do TJSP mudou: sem captcha ou sem a busca por documento.', 0.0);
        }

        $orgaos = preg_match('/function retornaOrgaosConsulta\(\)\s*\{\s*return (\[[^\]]*\])/', $formulario, $o)
            ? array_values(array_filter((array) json_decode($o[1], true), 'is_string'))
            : [];
        if ($orgaos === []) {
            return $this->retry('O formulário do eproc do TJSP não declarou os órgãos da busca.', 0.0);
        }

        $token = ($this->capsolver ??= app(CapSolver::class))->resolverTurnstile($sitekey[1], $formularioUrl, (array) $saida->campos());
        if ($token === null) {
            return $this->retry('Captcha do eproc do TJSP não resolvido.', 0.0);
        }

        $custo = (float) config('consultas.providers.tjsp_eproc.custo_captcha', 0.01);
        $campos = [
            'hdnInfraTipoPagina' => '1', 'acao_origem' => '', 'acao_retorno' => '',
            'acao' => 'tjsp@consulta_publica_eproc/consultar', 'tipoPesquisa' => 'CP',
            'numNrProcesso' => '', 'strNomeParte' => '', 'strDocParte' => (string) Documento::formatar($documento),
            'numNumOab' => '', 'strChave' => '', 'chkNomeParte' => 'true', 'chkExibirBaixados' => 'on',
            'cf-turnstile-response' => $token, 'hdnInfraCaptcha' => '0',
        ];
        $ajax = fn (): PendingRequest => $cliente()->asForm()->withHeaders([
            'Referer' => $formularioUrl, 'X-Requested-With' => 'XMLHttpRequest',
            'Accept' => 'application/json, text/javascript, */*; q=0.01',
        ]);

        try {
            $validacao = $ajax()->post($base.'/externo_controlador.php?acao=tjsp@consulta_publica_eproc/validar_captcha', $campos);
        } catch (\Throwable $e) {
            return $this->retry('A validação do captcha do eproc do TJSP não respondeu.', $custo);
        }

        if (($validacao->json('Status') ?? null) !== 'Ok') {
            return $this->retry('O eproc do TJSP recusou o captcha: '.($this->erroDeclarado($this->texto($validacao)) ?? 'resposta inesperada').'.', $custo);
        }

        $acaoUrl = $base.'/'.ltrim(html_entity_decode($acao[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), '/');
        $processos = [];
        $acervos = [];
        $limitada = false;
        $corte = (int) config('consultas.providers.tjsp_eproc.limite_corte', 990);

        foreach ($orgaos as $i => $orgao) {
            if ($i > 0) {
                usleep(max(0, (int) config('consultas.providers.tjsp_eproc.pausa_ms', 300)) * 1000);
            }

            try {
                $resposta = $ajax()->post($acaoUrl, $campos + ['orgao' => $orgao]);
            } catch (\Throwable) {
                return $this->retry("O órgão {$orgao} do eproc do TJSP não respondeu; a consulta não afirma nada.", $custo);
            }

            $json = json_decode($this->texto($resposta), true);
            if (! $resposta->successful() || ! is_array($json) || ! is_array($json['resultados'] ?? null)) {
                $erro = $this->erroDeclarado($this->texto($resposta));

                return $this->retry("O órgão {$orgao} do eproc do TJSP não devolveu a relação".($erro ? ": {$erro}" : '').'; a consulta não afirma nada.', $custo);
            }

            $acervos[$orgao] = count($json['resultados']);
            $limitada = $limitada || $acervos[$orgao] >= $corte;

            foreach ($json['resultados'] as $linha) {
                if (is_array($linha) && ($item = $this->processo($linha, $orgao)) !== null) {
                    $processos[$item['processo']] ??= $item;
                }
            }
        }

        // Em que polo está o alvo: a linha não estampa o documento consultado, só os nomes.
        $alvoNome = trim((string) ($params['alvo_nome'] ?? ''));
        if ($alvoNome !== '') {
            foreach ($processos as &$processo) {
                if (($achado = (new ParteConsultada)->resolver($processo, $alvoNome)) !== null) {
                    [$processo['parte_consultada'], $processo['parte_consultada_polo']] = $achado;
                }
            }
            unset($processo);
        }

        $data = [
            'processos' => array_values($processos), 'pagina_atual' => 1, 'paginas' => 1,
            'total_encontrado' => count($processos), 'acervos' => $acervos, 'relacao_limitada' => $limitada,
        ];

        if ($processos === []) {
            return new RespostaProvider('nao_encontrado', 200, ['data' => [$data]],
                'Nenhum processo com este documento no eproc do TJSP.', billable: false, price: $custo, origemRespondeu: true);
        }

        return new RespostaProvider('sucesso', 200, ['data' => [$data]], billable: false, price: $custo, origemRespondeu: true);
    }

    /**
     * Uma linha da relação no shape `processos[]` do e-SAJ/eproc.
     *
     * @param  array<string, mixed>  $linha
     * @return array<string, mixed>|null
     */
    private function processo(array $linha, string $orgao): ?array
    {
        $numero = preg_replace('/\D/', '', (string) ($linha['nr_processo'] ?? '')) ?? '';
        if (strlen($numero) !== 20) {
            return null;
        }

        $evento = $this->limpo($linha['ultimo_evento'] ?? '');
        $movimento = preg_match('/^(\d{2}\/\d{2}\/\d{4})(?:\s+\d{2}:\d{2}(?::\d{2})?)?\s*-\s*(.+)$/u', $evento, $e)
            ? [['data' => $e[1], 'movimento' => trim($e[2])]]
            : [];

        $polos = array_filter(['autor' => $this->partes($linha['autor'] ?? ''), 'reu' => $this->partes($linha['reu'] ?? '')]);

        return array_filter([
            'processo' => preg_replace('/^(\d{7})(\d{2})(\d{4})(\d)(\d{2})(\d{4})$/', '$1-$2.$3.$4.$5.$6', $numero),
            'distribuicao' => preg_match('/^(\d{2}\/\d{2}\/\d{4})/', (string) ($linha['autuacao'] ?? ''), $d) ? $d[1] : null,
            'vara' => $this->limpo($linha['des_orgao_juizo'] ?? ''),
            'classe' => $this->limpo($linha['classe'] ?? ''),
            'assunto' => $this->limpo($linha['des_assuntos'] ?? ''),
            'competencia' => $this->limpo($linha['des_competencia'] ?? ''),
            ...$polos,
            // Contrato do `FichaParser`: quais chaves são polo. Lido pelo `ParteConsultada` e pelos polos do acervo.
            'partes_rotulos' => array_keys($polos),
            'ultimas_movimentacoes' => $movimento,
            'acervo' => $orgao,
            'ficha_url' => html_entity_decode((string) ($linha['linkProcessoAssinado'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'leitura_rasa' => true,
        ], fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    /** Partes do mesmo polo vêm separadas por `<br>`; o documento das partes não vem nesta tela. */
    private function partes(mixed $celula): string
    {
        $nomes = array_filter(array_map(fn (string $p) => $this->limpo($p), preg_split('/<br\s*\/?>/i', (string) $celula) ?: []));

        return implode(' | ', $nomes);
    }

    private function limpo(mixed $valor): string
    {
        $texto = html_entity_decode(strip_tags((string) $valor), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $texto) ?? $texto);
    }

    /** `<erro descricao="…">` das respostas de erro do eproc. */
    private function erroDeclarado(string $corpo): ?string
    {
        return preg_match('/<erro[^>]*descricao="([^"]*)"/i', $corpo, $m) ? html_entity_decode($m[1], ENT_QUOTES, 'UTF-8') : null;
    }

    /** O eproc do TJSP entrega latin-1; o que já é UTF-8 não se toca. */
    private function texto(Response $resposta): string
    {
        $corpo = $resposta->body();

        return mb_check_encoding($corpo, 'UTF-8') ? $corpo : mb_convert_encoding($corpo, 'UTF-8', 'ISO-8859-1');
    }

    private function recusa(string $mensagem): RespostaProvider
    {
        return new RespostaProvider('erro_participante', 0, [], $mensagem, billable: false, price: 0.0);
    }

    private function retry(string $mensagem, float $custo): RespostaProvider
    {
        return new RespostaProvider('retry', 200, [], $mensagem, billable: false, price: $custo);
    }
}
