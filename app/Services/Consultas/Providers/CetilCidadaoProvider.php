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
 * Cetil, Portal do Cidadão (`…/cidadao/servlet/br.com.cetil.ar.jvlle.*`), certidão de débitos do imóvel
 * pelo número do CADASTRO imobiliário, na área pública.
 *
 * Origem pública e gratuita, GeneXus, sem login e (na maioria) sem captcha. Uma instalação por
 * prefeitura, mesmo formulário: cidade nova = uma linha do mapa com a `base_url` (até `/cidadao`).
 * Medido em Araruama em 30/11/2026 (`docs/provedores/prefeituras/cetil-cidadao.md`):
 *
 *  1. GET `{base}/servlet/br.com.cetil.ar.jvlle.hatendimento` abre a sessão.
 *  2. GET `…hcertidao`: form com `_TIPOCERTIDAO` (Contribuinte/Cadastro), `_TIPOCADASTRO`
 *     (Imobiliário/Urbano…) e as finalidades por tipo no JavaScript (`finalidade1 = ["rótulo","valor"]`).
 *     Cidade sem cadastro imobiliário só emite pelo CPF/CNPJ do dono (São Roque, Arcos): não atendida.
 *     A que põe `_SEQUENCIAEM` (São Pedro) também não.
 *  3. POST com `_EventName=EENTER.` → a mensagem no `TXT_MENSAGEM` ("Cadastro inexistente na base de
 *     dados."), ou a página de download.
 *  4. GET `{base}/download.jsp` → o PDF (negativa e positiva saem).
 *
 * O "Nome do requerente" só vai quando o próprio portal o exige (`nomeresponsavel{tipo}` com "S"), e vai
 * genérico: dado do usuário ou do cliente nunca sai daqui.
 */
class CetilCidadaoProvider implements ConsultaProvider
{
    use ColetaPaginasDaOrigem;

    private const SERVLET = '/servlet/br.com.cetil.ar.jvlle.';

    public function nome(): string
    {
        return 'cetil_cidadao';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->zerarPaginas();

        $cadastro = trim((string) ($params['inscricao'] ?? ''));
        $base = rtrim(trim((string) ($params['base_url'] ?? '')), '/');
        $municipio = trim((string) ($params['municipio'] ?? ''));
        $uf = strtoupper(trim((string) ($params['uf'] ?? '')));
        $contexto = ['inscricao' => $cadastro, 'municipio' => $municipio, 'uf' => $uf];

        if ($cadastro === '' || $base === '') {
            return $this->falha('fatal', 400, 'Consulta sem o número do cadastro do imóvel ou sem o município atendido.');
        }

        $timeout = (int) config('consultas.providers.cetil_cidadao.timeout', 45);
        $cookies = new CookieJar;
        $cidade = $municipio !== '' ? $municipio : 'do município';

        // 1 e 2) A sessão e o formulário da certidão.
        $entrada = $base.self::SERVLET.'hatendimento';
        $inicio = $this->pedir('GET', $entrada, [], $cookies, $timeout);

        if ($inicio === null || $inicio->status() >= 400) {
            return $this->falha('retry', $inicio?->status() ?? 0, 'O portal da prefeitura não abriu.');
        }

        $telaUrl = $base.self::SERVLET.'hcertidao';
        $tela = $this->pedir('GET', $telaUrl, [], $cookies, $timeout, $entrada);

        if ($tela === null || $tela->status() >= 400) {
            return $this->falha('retry', $tela?->status() ?? 0, 'O portal da prefeitura não abriu a tela da certidão.');
        }

        $telaHtml = $this->utf8($tela->body());
        $this->coletarPagina('Formulário da certidão do imóvel', 'GET', $telaUrl, [], $tela, principal: false);

        if (! str_contains($telaHtml, 'name="_CADASTROS"')) {
            return $this->falha('retry', $tela->status(), 'A tela da certidão mudou de formato e não foi reconhecida.');
        }

        if (preg_match('/name="_SEQUENCIAEM"/', $telaHtml) === 1) {
            return $this->falha('fatal', $tela->status(), "O portal de {$cidade} pede uma sequência numérica para emitir a certidão, o que ainda não é atendido.", origemRespondeu: true);
        }

        $tipoCadastro = $this->opcao($telaHtml, '_TIPOCADASTRO', '/^(?:Imobili|Urbano)/iu');
        $finalidade = $tipoCadastro === null ? null : $this->finalidade($telaHtml, $tipoCadastro);

        if ($tipoCadastro === null || $finalidade === null) {
            return $this->falha(
                'fatal',
                $tela->status(),
                "A Prefeitura de {$cidade} só emite a certidão pelo CPF ou CNPJ do proprietário, e não pelo cadastro do imóvel.",
                origemRespondeu: true,
            );
        }

        // Sem o seletor "Tipo de Certidão" o portal já trabalha só com o cadastro.
        $tipoCertidao = $this->opcao($telaHtml, '_TIPOCERTIDAO', '/^Cadastro/iu') ?? '1';

        // 3) O pedido.
        $corpo = [
            '_EventName' => 'EENTER.',
            '_TIPOCERTIDAO' => $tipoCertidao,
            '_TIPOCADASTRO' => $tipoCadastro,
            '_CADASTRO' => $cadastro,
            '_CADASTROS' => $cadastro,
            '_CONTRIBUINTE' => '',
            '_FINALIDADE' => $finalidade,
            '_NOMEREQUERENTE' => $this->exigeRequerente($telaHtml, $tipoCadastro, $finalidade) ? 'INTERESSADO' : '',
            'sCallerURL' => '',
            'BTN_CONFIRMAR' => 'Gerar certidão',
        ];

        $resposta = $this->pedir('POST', $telaUrl, $corpo, $cookies, $timeout, $telaUrl);

        if ($resposta === null || $resposta->status() >= 400) {
            return $this->falha('retry', $resposta?->status() ?? 0, 'O portal da prefeitura não respondeu ao pedido da certidão.');
        }

        $respostaHtml = $this->utf8($resposta->body());
        $this->coletarPagina('Resposta do pedido da certidão', 'POST', $telaUrl, ['cadastro' => $cadastro], $resposta);

        if (! str_contains($respostaHtml, 'download.jsp')) {
            $mensagem = $this->mensagem($respostaHtml);

            if ($mensagem !== null && preg_match('/inexistente|n[ãa]o\s+(?:foi\s+)?encontrad|n[ãa]o\s+localizad|n[ãa]o\s+cadastrad/iu', $mensagem) === 1) {
                return new RespostaProvider(
                    'nao_encontrado',
                    $resposta->status(),
                    $contexto + ['mensagem' => $mensagem],
                    $mensagem,
                    billable: false,
                    price: 0.0,
                    paginas: $this->paginasColetadas(),
                    origemRespondeu: true,
                );
            }

            return $mensagem !== null
                ? $this->falha('fatal', $resposta->status(), $mensagem, $contexto, origemRespondeu: true)
                : $this->falha('retry', $resposta->status(), 'A resposta do portal da prefeitura não foi reconhecida.');
        }

        // 4) O PDF.
        $documentoUrl = $base.'/download.jsp';
        $documento = $this->pedir('GET', $documentoUrl, [], $cookies, $timeout, $base.self::SERVLET.'hdownload');
        $bytes = $documento?->body() ?? '';

        if (! str_starts_with($bytes, '%PDF')) {
            $this->coletarPagina('Documento da certidão (não veio PDF)', 'GET', $documentoUrl, [], $documento);

            return $this->falha('retry', $documento?->status() ?? 0, 'A certidão do imóvel foi gerada, mas o arquivo não veio do portal.');
        }

        $texto = TextoPdf::melhorEsforco($bytes, true);

        if (preg_match('/CADASTRO/iu', $texto) !== 1) {
            $texto = (new CertidaoPdfParser)->texto($bytes) ?: $texto;
        }

        // 🔴 Certidão de outro cadastro nunca é entregue.
        if (! $this->textoTemCadastro($texto, $cadastro)) {
            Log::warning('cetil_cidadao: certidão sem o cadastro pedido', ['municipio' => $municipio]);

            return $this->falha('retry', 200, 'A certidão devolvida pela prefeitura não traz o cadastro pedido.');
        }

        // Araruama: "NUMERO: 2026 / 346155". Montes Claros: "CERTIDÃO Nº 252214/2026".
        $numero = $this->capturar($texto, '/NUMERO\s*:?\s*(\d{4})\s*\/\s*\d{1,10}/u');
        $sequencia = $this->capturar($texto, '/NUMERO\s*:?\s*\d{4}\s*\/\s*(\d{1,10})/u');
        $numeroCertidao = $numero !== null && $sequencia !== null
            ? $sequencia.'/'.$numero
            : $this->capturar($texto, '/CERTID[ÃA]O\s+N[ºo°]?\s*(\d{1,10}\/\d{4})/iu');

        return new RespostaProvider(
            'sucesso',
            200,
            $contexto + [
                'emitida' => true,
                'status' => $this->statusDoTexto($texto),
                'numero_certidao' => $numeroCertidao,
                'emissao_data' => $this->capturar($texto, '/EMISS[ÃA]O\s*:?\s*(\d{2}\/\d{2}\/\d{4})/iu')
                    ?? $this->capturar($texto, '/no\s+dia\s+(\d{2}\/\d{2}\/\d{4})/iu'),
                'data_validade' => $this->capturar($texto, '/VALIDADE\s*:?\s*(\d{2}\/\d{2}\/\d{4})/iu')
                    ?? $this->capturar($texto, '/v[áa]lida at[ée]\s*\.?\s*:?\s*(\d{2}\/\d{2}\/\d{4})/iu'),
                'codigo_autenticidade' => $this->capturar($texto, '/C[ÓO]DIGO DE CONTROLE\s*:?\s*(\d{6,40})\b/u')
                    ?? $this->capturar($texto, '/\b(\d{12,20})\s*C[ÓO]DIGO (?:DE CONTROLE|AUTENTICIDADE)/iu'),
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

    /** Valor da opção do `<select>` cujo rótulo casa com o padrão. */
    private function opcao(string $html, string $nome, string $padrao): ?string
    {
        if (preg_match('/<select\b[^>]*name="'.$nome.'"[^>]*>(.*?)<\/select>/is', $html, $select) !== 1) {
            return null;
        }

        preg_match_all('/<option\b[^>]*value="([^"]*)"[^>]*>\s*([^<]*)/i', $select[1], $opcoes, PREG_SET_ORDER);

        foreach ($opcoes as $opcao) {
            $rotulo = trim(html_entity_decode($opcao[2]));

            if ($opcao[1] !== '0' && preg_match($padrao, $rotulo) === 1) {
                return $opcao[1];
            }
        }

        return null;
    }

    /** A finalidade do tipo de cadastro (`finalidade1 = ["rótulo","valor",…]`): a de débito, senão a primeira. */
    private function finalidade(string $html, string $tipoCadastro): ?string
    {
        $pares = $this->pares($html, 'finalidade'.$tipoCadastro);

        foreach ($pares as [$rotulo, $valor]) {
            if (preg_match('/negativa|d[ée]bito|nada consta/iu', $rotulo) === 1) {
                return $valor;
            }
        }

        return $pares[0][1] ?? null;
    }

    private function exigeRequerente(string $html, string $tipoCadastro, string $finalidade): bool
    {
        foreach ($this->pares($html, 'nomeresponsavel'.$tipoCadastro) as [$valor, $exige]) {
            if ($valor === $finalidade) {
                return $exige === 'S';
            }
        }

        return false;
    }

    /** @return list<array{0: string, 1: string}> */
    private function pares(string $html, string $variavel): array
    {
        if (preg_match('/var\s+'.$variavel.'\s*=\s*\[(.*?)\];/s', $html, $lista) !== 1) {
            return [];
        }

        preg_match_all('/"([^"]*)"/', $lista[1], $valores);

        return array_values(array_filter(array_chunk($valores[1], 2), fn (array $p) => count($p) === 2));
    }

    /** O texto do `TXT_MENSAGEM`; vazio ou o marcador padrão não é mensagem. */
    private function mensagem(string $html): ?string
    {
        if (preg_match('/id="TXT_MENSAGEM"[^>]*>(.*?)<\/span>/is', $html, $m) !== 1) {
            return null;
        }

        $texto = trim(html_entity_decode(strip_tags($m[1])));

        return $texto === '' || strcasecmp($texto, 'txt_mensagem') === 0 ? null : $texto;
    }

    /**
     * O cadastro no PDF: "Nº CADASTRO : 106964-0" (Araruama, dígito depois do hífen) ou "Número de
     * Cadastro....: 14601880" (Montes Claros, com o zero final que o formulário manda omitir). Só o zero
     * final é aceito a mais: outro dígito é outro imóvel.
     */
    private function textoTemCadastro(string $texto, string $cadastro): bool
    {
        $pedido = ltrim($cadastro, '0');

        foreach (['/N[ºo°]?\s*CADASTRO\s*:?\s*([\d.]+)(?:\s*-\s*\d)?/iu', '/N[úu]mero\s+de\s+Cadastro\.*\s*:\s*(\d+)/iu'] as $padrao) {
            if (preg_match($padrao, $texto, $doPdf) === 1) {
                $achado = ltrim(preg_replace('/\D/', '', $doPdf[1]) ?? '', '0');

                return $achado !== '' && ($achado === $pedido || $achado === $pedido.'0');
            }
        }

        return false;
    }

    /** "constatamos NÃO EXISTIR débitos" / "constatamos A EXISTÊNCIA de débitos" / "NÃO HÁ DÉBITOS", ou o título. */
    private function statusDoTexto(string $texto): ?string
    {
        $t = mb_strtoupper(preg_replace('/\s+/', ' ', $texto) ?? '');

        return match (true) {
            preg_match('/POSITIVA COM EFEITOS? DE NEGATIVA/u', $t) === 1 => 'Positiva com efeito de negativa',
            preg_match('/N[ÃA]O (?:EXISTIR|H[ÁA]|CONSTA[MR]?) D[ÉE]BITOS|CERTID[ÃA]O NEGATIVA/u', $t) === 1 => 'Negativa',
            preg_match('/A EXIST[ÊE]NCIA DE D[ÉE]BITOS|CONSTATAMOS QUE (?:H[ÁA]|CONSTAM?|EXISTEM?) D[ÉE]BITOS|CERTID[ÃA]O POSITIVA/u', $t) === 1 => 'Positiva',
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
                        'consultas.providers.cetil_cidadao.user_agent',
                        'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                    ),
                    'Accept-Language' => 'pt-BR,pt;q=0.9',
                    'Referer' => $referer,
                ]));

            return $metodo === 'POST' ? $requisicao->asForm()->post($url, $corpo) : $requisicao->get($url);
        } catch (\Throwable $e) {
            Log::warning('cetil_cidadao falhou', ['url' => $url, 'metodo' => $metodo, 'erro' => $e->getMessage()]);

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
