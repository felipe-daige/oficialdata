<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Pdf\TextoPdf;
use App\Services\Consultas\Providers\Concerns\ColetaPaginasDaOrigem;
use App\Services\Consultas\WebCidadao\CertidaoPdfParser;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Portal SIAT da DSF (`dsf_sod_gtm`), certidão negativa imobiliária pela inscrição. Primeira cidade:
 * Sorocaba (766 mil hab.). Gratuito, sem login e sem captcha. Medido em 01/12/2026
 * (`docs/provedores/prefeituras/dsf-siat.md`):
 *
 *  1. GET `{base}/dsf_sod_gtm/por/emitircertidaoportalcon.do?evento=x&modoJanelaPlc=popup&TIPO=I`: o form
 *     `emitircertidaoportalForm`, com a sessão no `action`.
 *  2. POST `{action}?evento=pesquisaCadastro` com o form inteiro, `cadastroTipoCadastro=I` e
 *     `cadastroCodigoPesquisa` = inscrição: volta a tela com `cadastroDescricao` (endereço) preenchido, ou o
 *     aviso vermelho "Cadastro Imobiliário não encontrado."
 *  3. POST `{action}?evento=Emitir%20Certid%E3o` (o `escape()` do botão escreve o ã em latin-1; em UTF-8 o
 *     servidor responde "missing resource"), com `tipoCertidaoImo` = a opção "CERTIDÃO NEGATIVA IMOBILIÁRIO",
 *     lida da lista, e `responsavelEmissao_cpfCnpj`: quem emite é a casa, nunca o cliente. Resposta: o PDF,
 *     ou a tela com "Certidão Negada … Não é possível emitir a certidão de forma automática", sem motivo.
 *     Sem motivo dito, não se afirma débito: `fatal` com a frase, sem cobrar.
 */
class DsfSiatImovelProvider implements ConsultaProvider
{
    use ColetaPaginasDaOrigem;

    public function __construct(
        private CertidaoPdfParser $pdf = new CertidaoPdfParser,
    ) {}

    public function nome(): string
    {
        return 'dsf_siat';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->zerarPaginas();

        $inscricao = trim((string) ($params['inscricao'] ?? ''));
        $base = rtrim(trim((string) ($params['base_url'] ?? '')), '/');
        $contexto = [
            'inscricao' => $inscricao,
            'municipio' => trim((string) ($params['municipio'] ?? '')),
            'uf' => strtoupper(trim((string) ($params['uf'] ?? ''))),
        ];
        $responsavel = preg_replace('/\D/', '', (string) config('consultas.providers.dsf_siat.responsavel_emissao', '')) ?? '';

        if ($inscricao === '' || $base === '') {
            return $this->falha('fatal', 400, 'Consulta sem a inscrição do imóvel ou sem o município atendido.');
        }

        if (! in_array(strlen($responsavel), [11, 14], true)) {
            return $this->falha('fatal', 0, 'O CPF/CNPJ de quem emite a certidão não está configurado para esta prefeitura.');
        }

        $timeout = (int) config('consultas.providers.dsf_siat.timeout', 60);
        $cookies = new CookieJar;

        // 1) O formulário (a sessão vem no action).
        $telaUrl = $base.'/dsf_sod_gtm/por/emitircertidaoportalcon.do?evento=x&modoJanelaPlc=popup&TIPO=I';
        $tela = $this->pedir('GET', $telaUrl, [], $cookies, $timeout);

        if ($tela === null || $tela->status() >= 400) {
            return $this->falha('retry', $tela?->status() ?? 0, 'O portal da prefeitura não abriu a tela da certidão do imóvel.');
        }

        $form = $this->formulario($tela->body(), $base);
        $this->coletarPagina('Formulário da certidão do imóvel', 'GET', $telaUrl, [], $tela, principal: false);

        if ($form === null) {
            return $this->falha('retry', $tela->status(), 'A tela da certidão do imóvel mudou de formato e não foi reconhecida.');
        }

        // 2) A pesquisa do imóvel.
        $campos = ['cadastroTipoCadastro' => 'I', 'cadastroCodigoPesquisa' => $inscricao] + $form['campos'];
        $pesquisaUrl = $form['action'].(str_contains($form['action'], '?') ? '&' : '?').'evento=pesquisaCadastro';
        $pesquisa = $this->pedir('POST', $pesquisaUrl, $campos, $cookies, $timeout, $telaUrl);

        if ($pesquisa === null || $pesquisa->status() >= 400) {
            return $this->falha('retry', $pesquisa?->status() ?? 0, 'O portal da prefeitura não respondeu à busca do imóvel.');
        }

        $this->coletarPagina('Busca do imóvel', 'POST', $pesquisaUrl, ['cadastroCodigoPesquisa' => $inscricao], $pesquisa, principal: false);
        $achado = $this->formulario($pesquisa->body(), $base);
        $aviso = $this->avisoVermelho($pesquisa->body());

        if ($aviso !== null && preg_match('/n[ãa]o\s+encontrad/iu', $aviso) === 1) {
            return new RespostaProvider('nao_encontrado', $pesquisa->status(), $contexto + ['mensagem' => $aviso], $aviso,
                billable: false, price: 0.0, paginas: $this->paginasColetadas(), origemRespondeu: true);
        }

        if ($achado === null || trim($achado['campos']['cadastroDescricao'] ?? '') === ''
            || preg_replace('/\D/', '', $achado['campos']['cadastroCodigoPesquisa'] ?? '') !== preg_replace('/\D/', '', $inscricao)) {
            return $this->falha('retry', $pesquisa->status(), $aviso ?? 'A resposta da busca do imóvel no portal da prefeitura não foi reconhecida.');
        }

        $tipo = $achado['negativa'];

        if ($tipo === null) {
            return $this->falha('retry', $pesquisa->status(), 'O portal da prefeitura não oferece a certidão negativa imobiliária.');
        }

        // 3) A emissão.
        $campos = array_merge($achado['campos'], ['tipoCertidaoImo' => $tipo, 'responsavelEmissao_cpfCnpj' => $responsavel]);
        $emitirUrl = $achado['action'].(str_contains($achado['action'], '?') ? '&' : '?').'evento=Emitir%20Certid%E3o';
        $emissao = $this->pedir('POST', $emitirUrl, $campos, $cookies, $timeout, $pesquisaUrl);

        if ($emissao === null || $emissao->status() >= 400) {
            return $this->falha('retry', $emissao?->status() ?? 0, 'O portal da prefeitura não respondeu ao pedido da certidão.');
        }

        $bytes = $emissao->body();

        if (! str_starts_with($bytes, '%PDF')) {
            $this->coletarPagina('Resposta do pedido da certidão', 'POST', $emitirUrl, ['cadastroCodigoPesquisa' => $inscricao], $emissao);
            $texto = $this->texto($bytes);

            if (preg_match('/N[ãa]o\s+[ée]\s+poss[íi]vel\s+emitir\s+a\s+certid[ãa]o[^.|]*\.(?:\s*Favor[^.|]*\.)?/iu', $texto, $frase) === 1) {
                return $this->falha('fatal', $emissao->status(), trim($frase[0]), $contexto, origemRespondeu: true);
            }

            return $this->falha('retry', $emissao->status(), $this->avisoVermelho($bytes) ?? 'A certidão do imóvel foi pedida, mas o arquivo não veio do portal.');
        }

        $texto = TextoPdf::melhorEsforco($bytes, true);

        // O iText do portal embute a fonte sem mapa de caracteres: o texto nativo passa do mínimo do
        // `melhorEsforco` com os valores em `?`. Sem a inscrição legível, vale o poppler.
        if (preg_match('/Inscri[çc][ãa]o\s+Imobili[áa]ria\s*:?\s*\d/iu', $texto) !== 1) {
            $poppler = TextoPdf::poppler($bytes);
            $texto = trim($poppler) !== '' ? $poppler : ($this->pdf->texto($bytes) ?: $texto);
        }

        // 🔴 Certidão de outro imóvel nunca é entregue.
        if (preg_match('/Inscri[çc][ãa]o\s+Imobili[áa]ria\s*:?\s*([\d.\-\/]{6,30}\d)/iu', $texto, $doPdf) !== 1
            || preg_replace('/\D/', '', $doPdf[1]) !== preg_replace('/\D/', '', $inscricao)) {
            Log::warning('dsf_siat: certidão sem a inscrição pedida', ['municipio' => $contexto['municipio']]);

            return $this->falha('retry', 200, 'A certidão devolvida pela prefeitura não traz a inscrição pedida.');
        }

        return new RespostaProvider(
            'sucesso',
            200,
            $contexto + [
                'emitida' => true,
                'status' => $this->statusDoTexto($texto),
                'numero_certidao' => $this->capturar($texto, '/CERTID[ÃA]O\s+N[ºo°]\s*:?\s*([\d.\/\-]{4,30}\d)/iu'),
                'emissao_data' => $this->capturar($texto, '/emitida\s+[^0-9]{0,40}?(?:\d{2}:\d{2}:\d{2}\s*h,?\s*do\s+dia\s+)?(\d{2}\/\d{2}\/\d{4})/iu'),
                'data_validade' => $this->capturar($texto, '/V[áa]lida\s+at[ée]\s+(\d{2}\/\d{2}\/\d{4})/iu'),
                'codigo_autenticidade' => $this->capturar($texto, '/C[óo]digo\s+de\s+autenticidade\s*:?\s*([0-9A-Z]{8,40})/iu'),
                'mensagem' => null,
                // Sobe base64 e é ARQUIVADO pelo job, que apaga a chave em seguida.
                'certidao_pdf_base64' => base64_encode($bytes),
                'certidao_pdf_sha256' => hash('sha256', $bytes),
                'certidao_texto' => $texto,
            ],
            billable: false,
            price: 0.0,
            paginas: $this->paginasColetadas(),
            origemRespondeu: true,
        );
    }

    /**
     * Campos do `emitircertidaoportalForm` (o primeiro valor de cada nome, como o navegador mandaria a
     * caixa visível), o `action` absoluto e o valor da opção de certidão negativa imobiliária.
     *
     * @return array{action: string, campos: array<string, string>, negativa: ?string}|null
     */
    private function formulario(string $html, string $base): ?array
    {
        $html = $this->utf8($html);

        if (preg_match('/<form\b[^>]*name="emitircertidaoportalForm"[^>]*action="([^"]+)"[^>]*>(.*?)<\/form>/is', $html, $form) !== 1
            || ! str_contains($form[2], 'name="cadastroCodigoPesquisa"')) {
            return null;
        }

        $action = html_entity_decode($form[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if (! str_starts_with($action, '/dsf_sod_gtm/')) {
            return null;
        }

        $campos = [];

        foreach ([...$this->tags($form[2], 'input')] as $atributos) {
            $nome = $atributos['name'] ?? null;

            if ($nome === null || in_array(strtolower($atributos['type'] ?? 'text'), ['button', 'submit', 'image'], true) || array_key_exists($nome, $campos)) {
                continue;
            }

            $campos[$nome] = $atributos['value'] ?? '';
        }

        foreach (['tipoCertidaoImo', 'tipoCertidaoMob', 'tipoCertidaoPes'] as $select) {
            $campos[$select] = '';
        }

        $negativa = null;

        if (preg_match('/<select\b[^>]*name="tipoCertidaoImo"[^>]*>(.*?)<\/select>/is', $form[2], $lista) === 1
            && preg_match_all('/<option\b[^>]*value="(\d+)"[^>]*>([^<]*)/i', $lista[1], $opcoes, PREG_SET_ORDER) > 0) {
            foreach ($opcoes as [, $valor, $rotulo]) {
                if (preg_match('/CERTID[ÃA]O\s+NEGATIVA\s+IMOBILI[ÁA]RI/iu', html_entity_decode($rotulo, ENT_QUOTES | ENT_HTML5, 'UTF-8')) === 1) {
                    $negativa = $valor;
                    break;
                }
            }
        }

        return ['action' => $base.$action, 'campos' => $campos, 'negativa' => $negativa];
    }

    /** @return iterable<array<string, string>> */
    private function tags(string $html, string $tag): iterable
    {
        preg_match_all('/<'.$tag.'\b([^>]*)>/i', $html, $m);

        foreach ($m[1] as $atributos) {
            preg_match_all('/([a-zA-Z_:\-]+)="([^"]*)"/', $atributos, $pares, PREG_SET_ORDER);
            $lidos = [];

            foreach ($pares as [, $chave, $valor]) {
                $lidos[strtolower($chave)] ??= html_entity_decode($valor, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }

            yield ['name' => $lidos['name'] ?? null, 'type' => $lidos['type'] ?? 'text', 'value' => $lidos['value'] ?? ''] + $lidos;
        }
    }

    /** O aviso que a tela EXIBE (caixa vermelha com `display:block`); os modelos escondidos ficam de fora. */
    private function avisoVermelho(string $html): ?string
    {
        if (preg_match('/id="msgVermelho"\s+style="display:\s*block"[^>]*>(.*?)<\/div>\s*<\/div>/is', $this->utf8($html), $m) !== 1) {
            return null;
        }

        $texto = trim($this->texto($m[1]));

        return $texto !== '' ? $texto : null;
    }

    private function texto(string $html): string
    {
        $html = (string) preg_replace('/<(script|style)\b.*?<\/\1>/is', ' ', $this->utf8($html));

        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode((string) preg_replace('/<[^>]+>/', ' ', $html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private function statusDoTexto(string $texto): ?string
    {
        $t = mb_strtoupper($texto);

        return match (true) {
            preg_match('/POSITIVA COM EFEITOS? DE NEGATIVA/u', $t) === 1 => 'Positiva com efeito de negativa',
            preg_match('/CERTID[ÃA]O POSITIVA/u', $t) === 1 => 'Positiva',
            preg_match('/CERTID[ÃA]O NEGATIVA/u', $t) === 1 => 'Negativa',
            default => null,
        };
    }

    private function capturar(string $texto, string $regex): ?string
    {
        return preg_match($regex, $texto, $m) === 1 ? trim($m[1]) : null;
    }

    private function utf8(string $corpo): string
    {
        return mb_check_encoding($corpo, 'UTF-8') ? $corpo : mb_convert_encoding($corpo, 'UTF-8', 'ISO-8859-1');
    }

    /** @param array<string, string> $corpo */
    private function pedir(string $metodo, string $url, array $corpo, CookieJar $cookies, int $timeout, ?string $referer = null): ?Response
    {
        try {
            $requisicao = Http::withOptions(['cookies' => $cookies, 'allow_redirects' => true])
                ->timeout($timeout)
                ->withHeaders(array_filter([
                    'User-Agent' => (string) config(
                        'consultas.providers.dsf_siat.user_agent',
                        'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                    ),
                    'Accept-Language' => 'pt-BR,pt;q=0.9',
                    'Referer' => $referer,
                ]));

            return $metodo === 'POST' ? $requisicao->asForm()->post($url, $corpo) : $requisicao->get($url);
        } catch (\Throwable $e) {
            Log::warning('dsf_siat falhou', ['url' => preg_replace('/[;?].*/', '', $url), 'metodo' => $metodo, 'erro' => $e->getMessage()]);

            return null;
        }
    }

    /** @param array<string, mixed> $contexto */
    private function falha(string $status, int $http, string $mensagem, array $contexto = [], bool $origemRespondeu = false): RespostaProvider
    {
        return new RespostaProvider(
            $status,
            $http,
            $contexto + ['mensagem' => $mensagem],
            $mensagem,
            billable: false,
            price: 0.0,
            paginas: $this->paginasColetadas(),
            origemRespondeu: $origemRespondeu,
        );
    }
}
