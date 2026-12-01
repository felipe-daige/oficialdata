<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Pdf\TextoPdf;
use App\Services\Consultas\Providers\Concerns\ColetaPaginasDaOrigem;
use App\Services\Consultas\WebCidadao\CertidaoPdfParser;
use Carbon\CarbonImmutable;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

/**
 * Portal do cidadão da Conam (`portal.cidadao.conam.com.br/{cidade}`): certidão negativa de
 * tributos imobiliários pela inscrição imobiliária ou pelo código do cadastro.
 *
 * Origem pública e gratuita, PHP simples, sem login e (na maioria) sem captcha. Uma pasta por
 * prefeitura no mesmo host: cidade nova = uma linha do mapa com a `base_url` da pasta. Medido em
 * 30/11/2026 (`docs/provedores/prefeituras/conam-cidadao.md`), numa sessão:
 *
 *  1. GET `{base}/` e o link da certidão (`certidao_imobiliario.php` ou `…_soap.php`, varia).
 *  2. GET da página: form `formulario` com `frm_inscricao_imobiliaria` e/ou
 *     `frm_codigo_imobiliario` (7 casas). Praia Grande põe reCAPTCHA Enterprise: não atendida.
 *  3. POST com `comportamento` vazio (pesquisar) → "Nenhum registro encontrado.", o imóvel com
 *     o botão "Visualizar/Imprimir", ou o imóvel com "Existem débitos/Consta Débito para este
 *     cadastro" sem o botão (a prefeitura não emite a positiva).
 *  4. POST do form do resultado como veio (`comportamento=imprimir`, `dados`, `frm_situacao`) →
 *     o PDF. Caieiras imprime até a positiva.
 */
class ConamCidadaoProvider implements ConsultaProvider
{
    use ColetaPaginasDaOrigem;

    public function nome(): string
    {
        return 'conam_cidadao';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->zerarPaginas();

        $inscricao = trim(preg_replace('/\s+/', ' ', (string) ($params['inscricao'] ?? '')) ?? '');
        $base = rtrim(trim((string) ($params['base_url'] ?? '')), '/');
        $municipio = trim((string) ($params['municipio'] ?? ''));
        $uf = strtoupper(trim((string) ($params['uf'] ?? '')));
        $contexto = ['inscricao' => $inscricao, 'municipio' => $municipio, 'uf' => $uf];

        if ($inscricao === '' || $base === '') {
            return $this->falha('fatal', 400, 'Consulta sem a inscrição do imóvel ou sem o município atendido.');
        }

        $host = $this->host($base);
        $timeout = (int) config('consultas.providers.conam_cidadao.timeout', 45);
        $cookies = new CookieJar;

        // 1) A home da prefeitura diz qual página da certidão ela usa.
        $home = $this->pedir('GET', $base.'/', [], $cookies, $timeout);

        if ($home === null || $home->status() >= 400) {
            return $this->falha('retry', $home?->status() ?? 0, 'O portal do cidadão da prefeitura não abriu.');
        }

        if (! preg_match('/href=["\'](certidao_imobiliario(?:_soap)?\.php)["\']/i', $this->utf8($home->body()), $pagina)) {
            return $this->falha('retry', $home->status(), 'O portal do cidadão da prefeitura não mostra a certidão negativa do imóvel.');
        }

        // 2) O formulário.
        $telaUrl = $base.'/'.$pagina[1];
        $tela = $this->pedir('GET', $telaUrl, [], $cookies, $timeout, $base.'/');

        if ($tela === null || $tela->status() >= 400) {
            return $this->falha('retry', $tela?->status() ?? 0, 'O portal do cidadão não abriu a tela da certidão do imóvel.');
        }

        $telaHtml = $this->utf8($tela->body());
        $this->coletarPagina('Formulário da certidão do imóvel', 'GET', $telaUrl, [], $tela, principal: false);

        if (preg_match('/g-recaptcha|recaptcha\/(?:api|enterprise)\.js/i', $telaHtml) === 1) {
            return $this->falha('fatal', $tela->status(), 'A prefeitura protege a certidão do imóvel com reCAPTCHA, ainda não atendido por este caminho.', origemRespondeu: true);
        }

        $temInscricao = preg_match('/name=["\']frm_inscricao_imobiliaria["\']/i', $telaHtml) === 1;
        $temCodigo = preg_match('/name=["\']frm_codigo_imobiliario["\']/i', $telaHtml) === 1;

        if (! $temInscricao && ! $temCodigo) {
            return $this->falha('retry', $tela->status(), 'A tela da certidão do imóvel mudou de formato e não foi reconhecida.');
        }

        // 3) Pesquisa: pela inscrição; com até 7 dígitos, também pelo código do cadastro.
        $digitos = preg_replace('/\D/', '', $inscricao) ?? '';
        $tentativas = [];

        if ($temInscricao) {
            $tentativas[] = ['frm_inscricao_imobiliaria' => $inscricao];
        }

        if ($temCodigo && $digitos !== '' && strlen($digitos) <= 7 && $digitos === preg_replace('/\s/', '', $inscricao)) {
            $tentativas[] = ['frm_codigo_imobiliario' => str_pad($digitos, 7, '0', STR_PAD_LEFT)];
        }

        if ($tentativas === []) {
            return $this->falha('fatal', $tela->status(), "A Prefeitura de {$municipio} pede o código do cadastro do imóvel (até 7 dígitos, no carnê do IPTU).", origemRespondeu: true);
        }

        $resultado = null;
        $resposta = null;
        $pedido = [];

        foreach ($tentativas as $pedido) {
            $resposta = $this->pedir('POST', $telaUrl, ['comportamento' => '', 'frm_id_boleto' => '', 'frm_pagina' => ''] + $pedido, $cookies, $timeout, $telaUrl);

            if ($resposta === null || $resposta->status() >= 400) {
                return $this->falha('retry', $resposta?->status() ?? 0, 'O portal do cidadão não respondeu à pesquisa do imóvel.');
            }

            $html = $this->utf8($resposta->body());

            if (preg_match('/Nenhum registro encontrado/iu', $html) === 1) {
                continue;
            }

            $resultado = $html;
            break;
        }

        if ($resultado === null) {
            $this->coletarPagina('Resultado da pesquisa', 'POST', $telaUrl, ['inscricao' => $inscricao], $resposta);

            return new RespostaProvider(
                'nao_encontrado',
                $resposta?->status() ?? 200,
                $contexto + ['mensagem' => 'Nenhum registro encontrado.'],
                'Nenhum registro encontrado.',
                billable: false,
                price: 0.0,
                paginas: $this->paginasColetadas(),
                origemRespondeu: true,
            );
        }

        $this->coletarPagina('Resultado da pesquisa', 'POST', $telaUrl, ['inscricao' => $inscricao], $resposta, principal: false);

        $codigo = $this->campoDoResultado($resultado, 'C[óo]digo Imobili[áa]rio');
        $achada = $this->campoDoResultado($resultado, 'Inscri[çc][ãa]o Imobili[áa]ria');

        // 🔴 Imóvel diferente do pedido nunca é impresso: a certidão seria a do vizinho.
        $pedidoPorCodigo = isset($pedido['frm_codigo_imobiliario']);
        $confere = $pedidoPorCodigo
            ? $codigo !== null && ltrim($codigo, '0') === ltrim($digitos, '0')
            : $achada !== null && ltrim(preg_replace('/\D/', '', $achada) ?? '', '0') === ltrim($digitos, '0');

        if (! $confere) {
            return $this->falha('retry', $resposta->status(), 'O portal do cidadão devolveu um imóvel diferente do pedido.');
        }

        $contexto['inscricao'] = $achada ?? $inscricao;

        $debito = preg_match('/(Existem d[ée]bitos[^.<]*|Consta d[ée]bito[^.<]*)/iu', strip_tags($resultado), $frase) === 1
            ? trim(preg_replace('/\s+/', ' ', $frase[1]) ?? '')
            : null;

        // A página de débito traz o mesmo form de impressão, só sem o botão: quem decide é ele. Barra
        // Bonita escreve "Imprimir", as outras "Visualizar/Imprimir".
        if (! $this->temBotaoImprimir($resultado)) {
            if ($debito !== null) {
                return new RespostaProvider(
                    'sucesso',
                    $resposta->status(),
                    $contexto + ['emitida' => false, 'status' => 'Positiva', 'codigo_imovel' => $codigo, 'mensagem' => $debito],
                    $debito,
                    billable: false,
                    price: 0.0,
                    paginas: $this->paginasColetadas(),
                    origemRespondeu: true,
                );
            }

            return $this->falha('fatal', $resposta->status(), 'O portal do cidadão achou o imóvel, mas não liberou a certidão.', $contexto, origemRespondeu: true);
        }

        // 4) Imprimir: o form do resultado como veio.
        $impressao = $this->formularioDeImpressao($resultado);

        if ($impressao === null) {
            return $this->falha('retry', $resposta->status(), 'O resultado da pesquisa mudou de formato e não foi reconhecido.');
        }

        $documento = $this->pedir('POST', $this->absoluta($impressao['action'], $host, $base), $impressao['campos'], $cookies, $timeout, $telaUrl);
        $bytes = $documento?->body() ?? '';

        if (! str_starts_with($bytes, '%PDF')) {
            $this->coletarPagina('Documento da certidão (não veio PDF)', 'POST', $impressao['action'], [], $documento);

            return $this->falha('retry', $documento?->status() ?? 0, 'A certidão do imóvel foi pedida, mas o arquivo não veio do portal.');
        }

        // Cada prefeitura gera o PDF de um jeito: Ferraz e Poá com fonte simples, Caieiras em PDF 1.7
        // com fonte sem `ToUnicode`, que o leitor nativo devolve como "????" (mais de 200 deles, então
        // o `melhorEsforco` nem tenta o poppler). Sem o título legível, lê de novo pelo `pdftotext`.
        $texto = TextoPdf::melhorEsforco($bytes, true);

        if (preg_match('/CERTID[ÃA]O/iu', $texto) !== 1) {
            $texto = $this->pdftotext($bytes) ?? $texto;
        }

        // Último recurso: o leitor de literais `(…) Tj`, que lê PDF de objetos mínimos.
        if (preg_match('/CERTID[ÃA]O/iu', $texto) !== 1) {
            $texto = (new CertidaoPdfParser)->texto($bytes) ?: $texto;
        }

        if (! $this->textoTemImovel($texto, (string) $contexto['inscricao'], $codigo)) {
            Log::warning('conam_cidadao: certidão sem o imóvel pedido', ['inscricao' => $contexto['inscricao'], 'municipio' => $municipio]);

            return $this->falha('retry', 200, 'A certidão devolvida pela prefeitura não traz a inscrição pedida.');
        }

        $emissao = $this->capturar($texto, '/(\d{2}\/\d{2}\/\d{4})\s+(?:às|as)\s+\d{2}:\d{2}/u')
            ?? $this->capturar($texto, '/(?:EMITIDA|emitida) NO DIA (\d{2}\/\d{2}\/\d{4})/u')
            ?? $this->dataPorExtenso($texto);

        return new RespostaProvider(
            'sucesso',
            200,
            $contexto + [
                'emitida' => true,
                'status' => $this->statusDoTexto($texto),
                'codigo_imovel' => $codigo,
                'numero_certidao' => ($n = $this->capturar($texto, '/(?:Nro|N\.?\s*[ºo°])\s*[:.]?\s*(\d{1,10}\s*\/\s*\d{4})/u')
                    // Igaraçu: "Nº CERTIDÃO 809/2026". Porto Ferreira: "Número: 12745" no cabeçalho, antes do
                    // "CERTIFICA" (depois dele o número pode ser o da rua).
                    ?? $this->capturar($texto, '/N[º°]\s*CERTID[ÃA]O\s+(\d{1,10}\s*\/\s*\d{4})/iu')
                    ?? $this->capturar($texto, '/N[úu]mero\s*:\s*(\d{1,12})\b(?=.*?CERTIFICA)/isu')) !== null
                    ? preg_replace('/\s+/', '', $n) : null,
                'emissao_data' => $emissao,
                'data_validade' => $this->validade($texto, $emissao),
                'codigo_autenticidade' => $this->capturar($texto, '/N[úu]mero de controle\s*:?\s*([A-Za-z0-9]{8,64})\b/iu')
                    ?? $this->capturar($texto, '/Veracidade:\s*https?:\/\/\S+\/([0-9a-f-]{16,64})\b/iu'),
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

    /** Valor do `<h6>` logo depois do rótulo do resultado ("Código Imobiliário", "Inscrição Imobiliária"). */
    private function campoDoResultado(string $html, string $rotulo): ?string
    {
        return preg_match('/'.$rotulo.'\s*<\/small>\s*<h6[^>]*>\s*([^<]+?)\s*<\/h6>/iu', $html, $m) === 1 ? html_entity_decode($m[1]) : null;
    }

    /** O botão de imprimir dentro do form da certidão (não em outro lugar da página). */
    private function temBotaoImprimir(string $html): bool
    {
        return preg_match('/<form\b[^>]*target=["\']?blanck["\']?[^>]*>.*?<\/form>/is', $html, $form) === 1
            && preg_match('/<button\b[^>]*type=["\']?submit["\']?[^>]*>\s*(?:Visualizar\/)?Imprimir\s*<\/button>/i', $form[0]) === 1;
    }

    /** @return array{action: string, campos: array<string, string>}|null */
    private function formularioDeImpressao(string $html): ?array
    {
        if (! preg_match('/<form\b[^>]*target=["\']?blanck["\']?[^>]*>.*?<\/form>/is', $html, $form)
            || ! preg_match('/\baction=["\']([^"\']+)["\']/i', $form[0], $acao)) {
            return null;
        }

        preg_match_all('/<input\b[^>]*>/i', $form[0], $tags);
        $campos = [];

        foreach ($tags[0] as $tag) {
            if (! preg_match('/\bname=["\']([^"\']+)["\']/i', $tag, $nome) || preg_match('/\btype=["\'](submit|button|image)["\']/i', $tag)) {
                continue;
            }

            preg_match('/\bvalue=["\']([^"\']*)["\']/i', $tag, $valor);
            $campos[$nome[1]] = html_entity_decode($valor[1] ?? '');
        }

        return ($campos['comportamento'] ?? '') === 'imprimir' ? ['action' => html_entity_decode($acao[1]), 'campos' => $campos] : null;
    }

    /** A inscrição (dígitos, com qualquer pontuação entre eles) ou o código do cadastro no texto. */
    private function textoTemImovel(string $texto, string $inscricao, ?string $codigo): bool
    {
        $digitos = ltrim(preg_replace('/\D/', '', $inscricao) ?? '', '0');

        if ($digitos !== '' && preg_match('/(?<!\d)0*'.implode('[.\s\/-]*', str_split($digitos)).'(?!\d)/u', $texto) === 1) {
            return true;
        }

        return $codigo !== null && $codigo !== '' && preg_match('/(?:Controle|Registro)\s*:?\s*0*'.preg_quote(ltrim($codigo, '0'), '/').'(?!\d)/u', $texto) === 1;
    }

    private function statusDoTexto(string $texto): ?string
    {
        $t = mb_strtoupper($texto);

        return match (true) {
            preg_match('/POSITIVA COM EFEITOS? DE NEGATIVA/u', $t) === 1 => 'Positiva com efeito de negativa',
            str_contains($t, 'CERTIDÃO POSITIVA') || str_contains($t, 'CERTIDAO POSITIVA') => 'Positiva',
            str_contains($t, 'CERTIDÃO NEGATIVA') || str_contains($t, 'CERTIDAO NEGATIVA') => 'Negativa',
            default => null,
        };
    }

    /**
     * "sua validade é de 180 dias" / "30 (trinta) dias" / "tem validade de 06 (seis) meses" (Itapeva) /
     * "Validade da Certidão: 30 (trinta) dias" (Porto Ferreira) / "Valido até 90 (noventa) dias" (Santa
     * Rita) a partir da emissão, ou a data pronta, "Válido até 31/12/2026" (Igaraçu); validade
     * condicional fica nula.
     */
    private function validade(string $texto, ?string $emissao): ?string
    {
        if (preg_match('/v[áa]lid[oa]\s+at[ée]\s+(\d{2}\/\d{2}\/\d{4})/iu', $texto, $pronta) === 1) {
            return $pronta[1];
        }

        if ($emissao === null || preg_match('/(?:validade\s+(?:(?:é|e)\s+)?de|validade\s+da\s+certid[ãa]o\s*:|v[áa]lid[oa]\s+at[ée])\s+(\d{1,3})\s*(?:\([^)]*\)\s*)?(dias|meses)/iu', $texto, $m) !== 1) {
            return null;
        }

        $data = CarbonImmutable::createFromFormat('!d/m/Y', $emissao);

        return (mb_strtolower($m[2]) === 'meses' ? $data->addMonthsNoOverflow((int) $m[1]) : $data->addDays((int) $m[1]))
            ->format('d/m/Y');
    }

    /** "Caieiras, 30 de Novembro de 2026" → 30/11/2026. */
    private function dataPorExtenso(string $texto): ?string
    {
        $meses = ['janeiro' => 1, 'fevereiro' => 2, 'março' => 3, 'marco' => 3, 'abril' => 4, 'maio' => 5, 'junho' => 6,
            'julho' => 7, 'agosto' => 8, 'setembro' => 9, 'outubro' => 10, 'novembro' => 11, 'dezembro' => 12];

        if (preg_match('/\b(\d{1,2}) de ([A-Za-zçÇ]+) de (\d{4})\b/u', $texto, $m) !== 1 || ! isset($meses[mb_strtolower($m[2])])) {
            return null;
        }

        return sprintf('%02d/%02d/%s', (int) $m[1], $meses[mb_strtolower($m[2])], $m[3]);
    }

    /** `pdftotext -layout` pelo stdin; sem o binário ou com erro, `null`. */
    private function pdftotext(string $pdf): ?string
    {
        try {
            $processo = new Process(['pdftotext', '-layout', '-', '-']);
            $processo->setInput($pdf)->setTimeout(15)->run();

            return $processo->isSuccessful() && trim($processo->getOutput()) !== '' ? $processo->getOutput() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function capturar(string $texto, string $regex): ?string
    {
        return preg_match($regex, $texto, $m) === 1 ? trim($m[1]) : null;
    }

    private function host(string $base): string
    {
        $partes = parse_url($base);

        return ($partes['scheme'] ?? 'https').'://'.($partes['host'] ?? '').(isset($partes['port']) ? ':'.$partes['port'] : '');
    }

    private function absoluta(string $caminho, string $host, string $base): string
    {
        if (preg_match('#^https?://#i', $caminho)) {
            return $caminho;
        }

        return str_starts_with($caminho, '/') ? $host.$caminho : $base.'/'.$caminho;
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
                        'consultas.providers.conam_cidadao.user_agent',
                        'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                    ),
                    'Accept-Language' => 'pt-BR,pt;q=0.9',
                    'Referer' => $referer,
                ]));

            return $metodo === 'POST' ? $requisicao->asForm()->post($url, $corpo) : $requisicao->get($url);
        } catch (\Throwable $e) {
            Log::warning('conam_cidadao falhou', ['url' => $url, 'metodo' => $metodo, 'erro' => $e->getMessage()]);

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
