<?php

namespace App\Services\Consultas\Tjgo;

use App\Services\Consultas\Projudi\ProjudiTjgoResultadoParser;
use App\Support\Egresso\Egresso;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Facades\Http;

/** Links reais da ficha pública; acesso revalidado a cada download, sem captcha/fallback. */
final class DocumentosPublicosTjgo
{
    public function movimentos(string $numero): ?array
    {
        return $this->baixar($numero, '0', '0', 'movimentos');
    }

    public function arquivos(string $numero, string $movimento): ?array
    {
        return $this->baixar($numero, $movimento, '0', 'lista');
    }

    public function baixar(string $numero, string $movimento, string $arquivo, string $formato = 'pdf'): ?array
    {
        $digitos = preg_replace('/\D/', '', $numero);
        if (! preg_match('/^[\d.\s-]+$/', $numero) || strlen($digitos) !== 20
            || substr($digitos, 13, 3) !== '809' || ! preg_match('/^\d{1,40}$/', $movimento)
            || ! preg_match('/^\d{1,40}$/', $arquivo) || ! in_array($formato, ['pdf', 'html', 'recibo', 'lista', 'movimentos'], true)) {
            throw new \InvalidArgumentException('Informe um documento público do TJGO.');
        }
        $numero = preg_replace('/^(\d{7})(\d{2})(\d{4})(\d)(\d{2})(\d{4})$/', '$1-$2.$3.$4.$5.$6', $digitos);
        $saida = Egresso::para('tjgo_ficha_publica_numero');
        if ($saida->recusa() || $saida->url() !== null) {
            return null;
        }
        $base = rtrim((string) config('consultas.providers.projudi_tjgo.url'), '/');
        $http = $saida->aplicar(Http::withOptions(['cookies' => new CookieJar, 'allow_redirects' => false]))
            ->timeout(25)->withHeaders(['User-Agent' => (string) config('consultas.providers.projudi_tjgo.user_agent')]);
        try {
            $r = $http->get($base.'/BuscaProcesso', ['PaginaAtual' => '2', 'ProcessoNumero' => $numero]);
            if (! $r->successful()) {
                return null;
            }
            $html = mb_convert_encoding($r->body(), 'UTF-8', 'ISO-8859-1');
            $ficha = (new ProjudiTjgoResultadoParser)->ficha($html);
            if (($ficha['processo'] ?? '') !== $numero || ($ficha['segredo_justica'] ?? '') !== 'Não'
                || empty($ficha['situacao'])) {
                return null;
            }
            preg_match_all("/buscarArquivosMovimentacaoJSON\('([0-9]+)',\s*'BuscaProcesso',\s*'Id_MovimentacaoArquivo',\s*6,\s*'false'\)/", $html, $links);
            if ($formato === 'movimentos') {
                $movimentos = [];
                preg_match_all('/<tr\b[^>]*>.*?<\/tr>/si', $html, $linhas);
                foreach ($linhas[0] as $linha) {
                    if (! preg_match("/buscarArquivosMovimentacaoJSON\('([0-9]+)'/", $linha, $link)
                        || ! in_array($link[1], $links[1], true)
                        || ! preg_match('/<td\b[^>]*>\s*(\d+)\s*<\/td>/si', $linha, $evento)
                        || ! preg_match('/<span[^>]*class=["\x27]filtro_tipo_movimentacao["\x27][^>]*>(.*?)<\/span>/si', $linha, $titulo)) {
                        continue;
                    }
                    $movimentos[] = ['id' => $link[1], 'evento' => $evento[1],
                        'titulo' => trim(html_entity_decode(strip_tags($titulo[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'))];
                }

                return ['movimentos' => $movimentos, 'custo_provedor' => 0.0];
            }
            if (! in_array($movimento, $links[1], true)) {
                return null;
            }
            $r = $http->get($base.'/MovimentacaoArquivo', ['AJAX' => 'ajax', 'PaginaAtual' => '8', 'Id_Movimentacao' => $movimento]);
            if (! $r->successful()) {
                return null;
            }
            $body = mb_check_encoding($r->body(), 'UTF-8') ? $r->body() : mb_convert_encoding($r->body(), 'UTF-8', 'ISO-8859-1');
            $lista = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($lista) || ! array_is_list($lista)) {
                return null;
            }
            if ($formato === 'lista') {
                $documentos = [];
                foreach ($lista as $d) {
                    if (! is_array($d) || ! ctype_digit((string) ($d['id'] ?? ''))
                        || (string) ($d['AcessoArquivo'] ?? '') !== '1'
                        || ! ctype_digit((string) ($d['AcessoUsuario'] ?? '')) || (int) $d['AcessoUsuario'] < 1
                        || ($d['valido'] ?? '') !== 'true' || empty($d['hash'])) {
                        continue;
                    }
                    $selado = ($d['recibo'] ?? '') === 'true' && in_array($d['codigo_temp'] ?? null, ['', 0, '0'], true);
                    $originalHtml = str_ends_with(strtolower((string) ($d['nome_arquivo'] ?? '')), '.html');
                    $documentos[] = ['id' => (string) $d['id'], 'nome' => (string) ($d['nome_arquivo'] ?? 'Documento público'),
                        'tipo' => (string) ($d['arquivo_tipo'] ?? ''), 'formatos' => $selado ? ['pdf', 'html', 'recibo'] : ($originalHtml ? ['html'] : [])];
                }

                return ['documentos' => $documentos, 'custo_provedor' => 0.0];
            }
            $selecionados = array_filter($lista, fn ($d) => is_array($d) && (string) ($d['id'] ?? '') === $arquivo);
            if (count($selecionados) !== 1) {
                return null;
            }
            $d = reset($selecionados);
            if ((string) ($d['AcessoArquivo'] ?? '') !== '1' || ! ctype_digit((string) ($d['AcessoUsuario'] ?? ''))
                || (int) $d['AcessoUsuario'] < 1 || ($d['valido'] ?? '') !== 'true'
                || ! is_string($d['hash'] ?? null) || $d['hash'] === '') {
                return null;
            }
            $params = ['PaginaAtual' => '6', 'Id_MovimentacaoArquivo' => $arquivo, 'hash' => $d['hash']];
            if ($formato === 'html') {
                $params['id_proc'] = 'undefined';
            } else {
                if (($d['recibo'] ?? '') !== 'true' || ! in_array($d['codigo_temp'] ?? null, ['', 0, '0'], true)) {
                    return null;
                }
                $params += $formato === 'pdf'
                    ? ['CodigoVerificacao' => 'true', 'numero_arquivo' => (string) (array_search($d, $lista, true) + 1)]
                    : ['recibo' => 'true'];
            }
            $r = $http->get($base.'/BuscaProcesso', $params);
            if ($formato === 'html' && $r->status() === 302) {
                $url = (string) $r->header('Location');
                $destino = parse_url($url);
                if (($destino['scheme'] ?? '') !== 'https'
                    || ! preg_match('/^projudi-\d{4}-prd\.s3\.tjgo\.jus\.br$/', $destino['host'] ?? '')
                    || isset($destino['user']) || isset($destino['pass']) || isset($destino['port'])
                    || ! preg_match('~^/\d{8}/\d{4}/id_\d+_online\.html$~', $destino['path'] ?? '')) {
                    return null;
                }
                $r = $http->get($url);
            }
            $body = $r->body();
            $tipo = strtolower(explode(';', $r->header('Content-Type'))[0]);
            if (! $r->successful() || $body === '' || strlen($body) > 20 * 1024 * 1024) {
                return null;
            }
            if ($formato === 'pdf' && ($tipo !== 'application/pdf' || ! str_starts_with($body, '%PDF-'))) {
                return null;
            }
            if ($formato === 'recibo' && ($tipo !== 'recibo/projudi' || ord($body[0]) !== 48)) {
                return null;
            }
            if ($formato === 'html' && ($tipo !== 'text/html' || ! preg_match('/<(?:p|div|html|!doctype)\b/i', $body)
                || ! str_contains($body, $numero)
                || preg_match('/name=["\x27](?:Formulario|formLogin)["\x27]/i', $body))) {
                return null;
            }

            return ['conteudo' => $body, 'content_type' => $tipo, 'formato' => $formato,
                'sha256' => hash('sha256', $body), 'custo_provedor' => 0.0];
        } catch (\Throwable) {
            return null;
        }
    }
}
