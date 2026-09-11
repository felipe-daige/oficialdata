<?php

namespace App\Services\Consultas\PortalTransparencia;

use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Log;

/**
 * Acha, no PORTAL, a página de detalhe da sanção que a API já nos deu.
 *
 * 🔴 **A API e o portal não compartilham identificador.** A API de dados abertos devolve
 * `id`/`pessoa.id` (ex.: `141911`, `5709897`); a página de detalhe mora em
 * `/sancoes/consulta/{skSancao}` (ex.: `272075`). Não há como converter um no outro — a ponte é o
 * PAR (nome do sancionado, CPF mascarado), que os dois lados publicam igual.
 *
 * E é ponte honesta: no CEAF a origem mascara o CPF dos dois lados (`***.435.151-**`), e nós temos
 * o CPF INTEIRO porque foi o que o cliente pediu. Comparar o nome mais os 6 dígitos do miolo é
 * mais forte que o nome sozinho, que casaria homônimo.
 *
 * Contrato do portal, medido ao vivo em 2026-09-05 espionando os pedidos que a própria página faz:
 *
 *   GET /sancoes/consulta/resultado
 *       ?paginacaoSimples=true&tamanhoPagina=N&offset=0
 *       &direcaoOrdenacao=asc&colunaOrdenacao=nomeSancionado
 *       &colunasSelecionadas=linkDetalhamento,cadastro,cpfCnpj,nomeSancionado,…
 *       &cadastro={1..5}&nomeSancionado={texto}
 *
 * ⚠️ **`colunaOrdenacao` errado devolve linha VAZIA com `200`** — foi o que fez um recon anterior
 * concluir que o filtro não funcionava. O valor certo é `nomeSancionado`, e o campo de documento
 * chama-se `cpfCnpj` (não `termo`, que a página ignora em silêncio).
 */
class PortalSancaoLocalizador
{
    /** Códigos do filtro `cadastro`, lidos de `/criterios/sancoes/cadastros` em 2026-09-05. */
    public const CADASTRO = [
        'ceis' => 1,
        'cnep' => 2,
        'ceaf' => 3,
        'leniencia' => 4,
        'cepim' => 5,
    ];

    private const COLUNAS = 'linkDetalhamento,cadastro,cpfCnpj,nomeSancionado,ufSancionado,orgao,categoriaSancao,dataPublicacao,valorMulta,quantidade';

    private const BASE = 'https://portaldatransparencia.gov.br';

    public function __construct(private ?PortalWafToken $waf = null, private ?RpaClient $rpa = null) {}

    /**
     * URL absoluta da página de detalhe da sanção do alvo, ou `null` quando o portal não confirma
     * o par (nome, miolo do CPF).
     *
     * @param  string  $cadastro  chave de `self::CADASTRO`
     * @param  string  $nome  nome do sancionado, como a API o publicou
     * @param  string  $documento  CPF/CNPJ INTEIRO do alvo (só dígitos)
     */
    public function detalhe(string $cadastro, string $nome, string $documento): ?string
    {
        $codigo = self::CADASTRO[$cadastro] ?? null;
        $nome = trim($nome);

        if ($codigo === null || $nome === '') {
            return null;
        }

        $linhas = $this->buscar([
            'cadastro' => $codigo,
            'nomeSancionado' => $nome,
        ]);

        foreach ($linhas as $linha) {
            if (! is_array($linha)) {
                continue;
            }

            // O portal devolve `nomeSancionado` com marcação HTML de destaque do termo buscado.
            $nomeLinha = trim(strip_tags((string) ($linha['nomeSancionado'] ?? '')));

            if ($this->mesmoAlvo($nomeLinha, (string) ($linha['cpfCnpj'] ?? ''), $nome, $documento)) {
                $link = trim((string) ($linha['linkDetalhamento'] ?? ''));

                if ($link !== '') {
                    return str_starts_with($link, 'http') ? $link : self::BASE.'/'.ltrim($link, '/');
                }
            }
        }

        return null;
    }

    /**
     * Uma página de resultados do portal, lida PELO NAVEGADOR do contêiner de RPA.
     *
     * 🔴 **Não é `Http::get`, e não é preferência.** Medido em 2026-09-05, com o MESMO cookie
     * `aws-waf-token`: o cliente HTTP do Laravel leva `405` (a página do desafio) e o chromium leva
     * `200`. O AWS WAF pontua a impressão digital do cliente — TLS, ordem de cabeçalhos — além do
     * cookie, então quem passa é quem tem as duas coisas.
     *
     * O `409 CAPTCHA_VISIVEL` do contêiner é token vencido: uma renovação, uma repetição. Mais que
     * isso vira insistência contra um WAF, que é exatamente o que aproxima o bloqueio.
     *
     * @param  array<string,mixed>  $filtros
     * @return list<mixed>
     */
    private function buscar(array $filtros): array
    {
        $url = self::BASE.'/sancoes/consulta/resultado?'.http_build_query([
            'paginacaoSimples' => 'true',
            'tamanhoPagina' => max(1, (int) config('consultas.providers.portal_transparencia.comprovante_max_linhas', 30)),
            'offset' => 0,
            'direcaoOrdenacao' => 'asc',
            // 🔴 `colunaOrdenacao` errado devolve linha VAZIA com `200` — a origem não reclama, só
            // entrega nada. Foi o que fez um recon anterior concluir que o filtro não funcionava.
            'colunaOrdenacao' => 'nomeSancionado',
            'colunasSelecionadas' => self::COLUNAS,
        ] + $filtros + ['_' => (int) (microtime(true) * 1000)]);

        foreach ([false, true] as $renovando) {
            $token = $renovando ? $this->waf()->renovar() : $this->waf()->token();

            if ($token === null) {
                return [];
            }

            try {
                $resposta = $this->rpa()->portalTransparenciaBuscar($url, $token);
            } catch (\Throwable $e) {
                Log::warning('portal da transparência: busca inalcançável', ['erro' => $e->getMessage()]);

                return [];
            }

            $http = (int) ($resposta['http'] ?? 0);

            // 🔴 `202` e `405` são o WAF, não a origem recusando a busca — o token venceu ou gastou
            // o orçamento. Tratar como resposta faria o comprovante sumir por um cookie velho.
            if (($resposta['codigo'] ?? null) === 'CAPTCHA_VISIVEL' || in_array($http, [202, 405], true)) {
                continue;
            }

            if ($http !== 200) {
                Log::warning('portal da transparência: busca recusada', ['http' => $http]);

                return [];
            }

            $corpo = json_decode((string) ($resposta['corpo'] ?? ''), true);

            return is_array($corpo) ? array_values((array) ($corpo['data'] ?? [])) : [];
        }

        Log::warning('portal da transparência: WAF barrou mesmo com token novo');

        return [];
    }

    /**
     * O par (nome, documento) da linha bate com o alvo?
     *
     * O nome é comparado sem acento e sem caixa (a busca do portal já o encontrou; aqui é só para
     * descartar homônimo aproximado). O documento é comparado pelo MIOLO quando a origem mascara
     * — no CEAF ela mascara sempre — e inteiro quando não mascara.
     */
    private function mesmoAlvo(string $nomeLinha, string $documentoLinha, string $nomeAlvo, string $documentoAlvo): bool
    {
        if ($this->dobrar($nomeLinha) !== $this->dobrar($nomeAlvo)) {
            return false;
        }

        $digitos = preg_replace('/\D/', '', $documentoLinha);

        // Máscara do CEAF: sobram os 6 dígitos do miolo do CPF (posições 4-9). Mesma regra do
        // `PortalTransparenciaProvider::miolosCpfBatem`, que guarda o dado que vira veredito.
        if (strlen($digitos) === 6) {
            return strlen($documentoAlvo) === 11 && substr($documentoAlvo, 3, 6) === $digitos;
        }

        return $digitos !== '' && $digitos === $documentoAlvo;
    }

    private function dobrar(string $texto): string
    {
        $sem = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texto);

        return preg_replace('/\s+/', ' ', trim(mb_strtolower((string) $sem)));
    }

    private function waf(): PortalWafToken
    {
        return $this->waf ??= app(PortalWafToken::class);
    }

    private function rpa(): RpaClient
    {
        return $this->rpa ??= app(RpaClient::class);
    }
}
