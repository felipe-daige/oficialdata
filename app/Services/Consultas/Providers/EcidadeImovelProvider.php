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

/**
 * e-Cidade (DBSeller), certidão de débitos do imóvel pela MATRÍCULA municipal (o número do cadastro no
 * carnê), emitida no portal da prefeitura. Primeira cidade: Niterói (517 mil hab.).
 *
 * Origem pública e gratuita, sem login e sem captcha. Medido em 30/11/2026
 * (`docs/provedores/prefeituras/ecidade-imovel.md`), numa sessão:
 *
 *  1. GET `{base}/certidaoimovel003.php`: form com `matricula1` (só dígitos; com hífen a prefeitura diz
 *     que não confere) e `var parmdbpref = "f"`. Com `"t"` a prefeitura exige CPF/CNPJ junto, o que
 *     este driver não manda.
 *  2. POST `{base}/opcoescertidao.php` (`matricula1`, `pesquisa`, `opcao=m`): `<script>location.href=…
 *     ?{base64 de "erroscripts=Aviso: …"}` quando não confere, ou a página com o link
 *     `cai3_certidao.php?matricula={n}`. 🔴 Essa página mostra o CPF/CNPJ do dono sem máscara: ela não
 *     entra nas páginas coletadas.
 *  3. GET `{base}/cai3_certidao.php?matricula={n}`: lista as certidões (`js_certidao(tipo,'MATRICULA',n,
 *     indconj,'cai2_emitecnd001.php')`), `tipo` 2 negativa, 1 positiva, 0 positiva com efeito de negativa.
 *  4. GET `{base}/cai2_emitecnd001.php?titulo=MATRICULA&origem={n}&tipo={t}&indconj={i}` → o PDF, um por
 *     tipo, com matrícula, validade de 30 dias e código de autenticidade.
 */
class EcidadeImovelProvider implements ConsultaProvider
{
    use ColetaPaginasDaOrigem;

    public function nome(): string
    {
        return 'ecidade_matricula';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->zerarPaginas();

        $matricula = trim((string) ($params['inscricao'] ?? ''));
        $base = rtrim(trim((string) ($params['base_url'] ?? '')), '/');
        $municipio = trim((string) ($params['municipio'] ?? ''));
        $uf = strtoupper(trim((string) ($params['uf'] ?? '')));
        $contexto = ['inscricao' => $matricula, 'municipio' => $municipio, 'uf' => $uf];

        if ($matricula === '' || $base === '') {
            return $this->falha('fatal', 400, 'Consulta sem a matrícula do imóvel ou sem o município atendido.');
        }

        $timeout = (int) config('consultas.providers.ecidade_matricula.timeout', 45);
        $cookies = new CookieJar;

        // 1) O formulário abre a sessão.
        $telaUrl = $base.'/certidaoimovel003.php';
        $tela = $this->pedir('GET', $telaUrl, [], $cookies, $timeout);

        if ($tela === null || $tela->status() >= 400) {
            return $this->falha('retry', $tela?->status() ?? 0, 'O portal da prefeitura não abriu a tela da certidão do imóvel.');
        }

        $telaHtml = $this->utf8($tela->body());
        $this->coletarPagina('Formulário da certidão do imóvel', 'GET', $telaUrl, [], $tela, principal: false);

        if (! str_contains($telaHtml, 'name="matricula1"')) {
            return $this->falha('retry', $tela->status(), 'A tela da certidão do imóvel mudou de formato e não foi reconhecida.');
        }

        // O JavaScript da tela diz se a prefeitura confere o CPF/CNPJ do dono junto da matrícula.
        if (preg_match('/parmdbpref\s*=\s*["\']t["\']/', $telaHtml) === 1) {
            return $this->falha(
                'fatal',
                $tela->status(),
                'Esta prefeitura só emite a certidão do imóvel com o CPF/CNPJ do proprietário junto da matrícula.',
                origemRespondeu: true,
            );
        }

        // 2) A busca.
        $opcoesUrl = $base.'/opcoescertidao.php';
        $opcoes = $this->pedir('POST', $opcoesUrl, ['matricula1' => $matricula, 'pesquisa' => 'Pesquisa', 'opcao' => 'm'], $cookies, $timeout, $telaUrl);

        if ($opcoes === null || $opcoes->status() >= 400) {
            return $this->falha('retry', $opcoes?->status() ?? 0, 'O portal da prefeitura não respondeu à busca do imóvel.');
        }

        $opcoesHtml = $this->utf8($opcoes->body());
        $aviso = $this->aviso($opcoesHtml);

        if ($aviso !== null) {
            if (preg_match('/n[ãa]o\s+conferem/iu', $aviso) === 1) {
                return new RespostaProvider(
                    'nao_encontrado',
                    $opcoes->status(),
                    $contexto + ['mensagem' => $aviso],
                    $aviso,
                    billable: false,
                    price: 0.0,
                    paginas: $this->paginasColetadas(),
                    origemRespondeu: true,
                );
            }

            return $this->falha('fatal', $opcoes->status(), $aviso, $contexto, origemRespondeu: true);
        }

        if (preg_match('/cai3_certidao\.php\?matricula=(\d+)/', $opcoesHtml, $link) !== 1) {
            return $this->falha('retry', $opcoes->status(), 'A resposta da busca do imóvel no portal da prefeitura não foi reconhecida.');
        }

        // 🔴 Imóvel diferente do pedido nunca é emitido: a certidão seria a do vizinho.
        if (! $this->mesmaMatricula($link[1], $matricula)) {
            return $this->falha('retry', $opcoes->status(), 'O portal da prefeitura devolveu um imóvel diferente do pedido.');
        }

        // 3) A certidão que a prefeitura libera para este imóvel.
        $listaUrl = $base.'/cai3_certidao.php?matricula='.$link[1];
        $lista = $this->pedir('GET', $listaUrl, [], $cookies, $timeout, $opcoesUrl);

        if ($lista === null || $lista->status() >= 400) {
            return $this->falha('retry', $lista?->status() ?? 0, 'O portal da prefeitura não listou a certidão do imóvel.');
        }

        $this->coletarPagina('Certidão liberada para o imóvel', 'GET', $listaUrl, [], $lista, principal: false);

        if (preg_match("/js_certidao\\(\\s*(\\d+)\\s*,\\s*'MATRICULA'\\s*,\\s*'(\\d+)'\\s*,\\s*'(\\d+)'\\s*,\\s*'(cai2_[a-z0-9_]+\\.php)'\\s*\\)/i", $this->utf8($lista->body()), $certidao) !== 1) {
            return $this->falha('fatal', $lista->status(), 'O portal da prefeitura achou o imóvel, mas não liberou a certidão.', $contexto, origemRespondeu: true);
        }

        if (! $this->mesmaMatricula($certidao[2], $matricula)) {
            return $this->falha('retry', $lista->status(), 'O portal da prefeitura devolveu um imóvel diferente do pedido.');
        }

        // 4) O PDF.
        $documentoUrl = $base.'/'.$certidao[4].'?'.http_build_query([
            'titulo' => 'MATRICULA', 'origem' => $certidao[2], 'tipo' => $certidao[1], 'indconj' => $certidao[3],
        ]);
        $documento = $this->pedir('GET', $documentoUrl, [], $cookies, $timeout, $listaUrl);
        $bytes = $documento?->body() ?? '';

        if (! str_starts_with($bytes, '%PDF')) {
            $this->coletarPagina('Documento da certidão (não veio PDF)', 'GET', $documentoUrl, [], $documento);

            return $this->falha('retry', $documento?->status() ?? 0, 'A certidão do imóvel foi pedida, mas o arquivo não veio do portal.');
        }

        $texto = TextoPdf::melhorEsforco($bytes, true);

        if (preg_match('/CERTID[ÃA]O/iu', $texto) !== 1) {
            $texto = (new CertidaoPdfParser)->texto($bytes) ?: $texto;
        }

        // 🔴 Certidão de outra matrícula nunca é entregue.
        if (preg_match('/Matr[íi]cula\s*:?\s*(\d+)/iu', $texto, $doPdf) !== 1 || ! $this->mesmaMatricula($doPdf[1], $matricula)) {
            Log::warning('ecidade_matricula: certidão sem a matrícula pedida', ['municipio' => $municipio]);

            return $this->falha('retry', 200, 'A certidão devolvida pela prefeitura não traz a matrícula pedida.');
        }

        $emissao = $this->dataPorExtenso($texto) ?? $this->capturar($texto, '/Data:\s*(\d{2}-\d{2}-\d{4})/');

        return new RespostaProvider(
            'sucesso',
            200,
            $contexto + [
                'emitida' => true,
                'status' => $this->statusDoTexto($texto),
                'numero_certidao' => null,
                'emissao_data' => $emissao === null ? null : str_replace('-', '/', $emissao),
                'data_validade' => $this->validade($texto, $emissao),
                'codigo_autenticidade' => $this->capturar($texto, '/C[óo]digo de Autenticidade da Certid[ãa]o\s*:?\s*(\d{10,60})\b/iu'),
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

    /** A frase do `erroscripts` (base64 na URL da volta para a busca), sem o rótulo "Aviso:". */
    private function aviso(string $html): ?string
    {
        if (preg_match("/location\\.href\\s*=\\s*['\"]certidaoimovel003\\.php\\?([A-Za-z0-9+\\/=]+)['\"]/", $html, $m) !== 1) {
            return null;
        }

        $texto = $this->utf8((string) base64_decode($m[1], true));
        parse_str($texto, $partes);
        $frase = trim((string) ($partes['erroscripts'] ?? $texto));

        return trim((string) preg_replace('/^Aviso:\s*/iu', '', $frase)) ?: 'A prefeitura recusou a consulta do imóvel.';
    }

    private function mesmaMatricula(string $a, string $b): bool
    {
        $limpa = static fn (string $v): string => ltrim(preg_replace('/\D/', '', $v) ?? '', '0');

        return $limpa($a) !== '' && $limpa($a) === $limpa($b);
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

    /** "VALIDADE por 30 (trinta) dias a partir da data de emissão". */
    private function validade(string $texto, ?string $emissao): ?string
    {
        if ($emissao === null || preg_match('/VALIDADE\s+por\s+(\d{1,3})\s*(?:\([^)]*\)\s*)?dias/iu', $texto, $m) !== 1) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!d/m/Y', str_replace('-', '/', $emissao))->addDays((int) $m[1])->format('d/m/Y');
    }

    /** "Niterói, 30 de novembro de 2026" → 30/11/2026. */
    private function dataPorExtenso(string $texto): ?string
    {
        $meses = ['janeiro' => 1, 'fevereiro' => 2, 'março' => 3, 'marco' => 3, 'abril' => 4, 'maio' => 5, 'junho' => 6,
            'julho' => 7, 'agosto' => 8, 'setembro' => 9, 'outubro' => 10, 'novembro' => 11, 'dezembro' => 12];

        if (preg_match('/\b(\d{1,2}) de ([A-Za-zçÇ]+) de (\d{4})\b/u', $texto, $m) !== 1 || ! isset($meses[mb_strtolower($m[2])])) {
            return null;
        }

        return sprintf('%02d/%02d/%s', (int) $m[1], $meses[mb_strtolower($m[2])], $m[3]);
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
                        'consultas.providers.ecidade_matricula.user_agent',
                        'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                    ),
                    'Accept-Language' => 'pt-BR,pt;q=0.9',
                    'Referer' => $referer,
                ]));

            return $metodo === 'POST' ? $requisicao->asForm()->post($url, $corpo) : $requisicao->get($url);
        } catch (\Throwable $e) {
            Log::warning('ecidade_matricula falhou', ['url' => preg_replace('/\?.*/', '', $url), 'metodo' => $metodo, 'erro' => $e->getMessage()]);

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
