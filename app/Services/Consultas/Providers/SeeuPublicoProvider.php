<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Seeu\SeeuPublicoParser;
use App\Support\Egresso\Egresso;
use App\Support\Monitoramento\NumeroCnj;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Cookie\SetCookie;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use UnexpectedValueException;

/** Ficha e AJAX imediatamente na mesma sessão; não usa SSO/PDPJ ou acesso interno. */
class SeeuPublicoProvider implements ConsultaProvider
{
    private const BASE = 'https://seeu-consulta-pub.pje.jus.br';

    public function __construct(private SeeuPublicoParser $parser, private CapSolver $solver) {}

    public function nome(): string
    {
        return 'seeu_publico';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $digitos = preg_replace('/\D/', '', (string) ($params['numero_processo'] ?? ''));
        if (! NumeroCnj::dvValido($digitos)) {
            return $this->falha('Informe um número CNJ completo e válido.', 'erro_participante');
        }
        if (! config('consultas.providers.seeu_publico.habilitado', false)) {
            return $this->falha('A consulta pública do SEEU não está habilitada.');
        }
        $saida = Egresso::para('seeu_publico', Str::random(10));
        if ($saida->recusa() || ! $saida->campos()) {
            return $this->falha('A consulta pública do SEEU exige a saída homologada.');
        }
        $cnj = substr($digitos, 0, 7).'-'.substr($digitos, 7, 2).'.'.substr($digitos, 9, 4).'.'.$digitos[13].'.'.substr($digitos, 14, 2).'.'.substr($digitos, 16, 4);
        $jar = new CookieJar;
        $http = $saida->aplicar(Http::withOptions(['cookies' => $jar, 'allow_redirects' => false]))
            ->connectTimeout(25)->timeout(60);
        $url = self::BASE.'/seeu/processo/consultaPublica.do?actionType=iniciar';
        try {
            $r = $http->get($url);
            if ($r->status() === 405 && str_contains($r->body(), 'Human Verification')) {
                $token = $this->solver->resolverAwsWaf($url, $saida->campos());
                if (! $token) {
                    return $this->falha('Não foi possível concluir a verificação pública do SEEU.');
                }
                $jar->setCookie(new SetCookie(['Name' => 'aws-waf-token', 'Value' => $token,
                    'Domain' => 'seeu-consulta-pub.pje.jus.br', 'Path' => '/', 'Secure' => true]));
                $r = $http->get($url);
            }
            if (! $r->successful()) {
                return $this->falha('O SEEU não confirmou o formulário público.');
            }
            $html = $this->utf8($r->body());
            $xp = $this->parser->dom($html);
            $form = $xp->query('//form[@id="buscaProcessoForm"]')->item(0);
            if (! $form || ! preg_match('/document\.getElementById\("buscaProcessoForm"\)\.action\s*=\s*\x27([^\x27]+)\x27/', $html, $a)) {
                return $this->falha('O SEEU não confirmou o contrato do formulário público.');
            }
            $action = $this->urlDaSessao($a[1], $url, '/seeu/processo/consultaPublica.do');
            $entrada = [];
            foreach ($xp->query('.//input[@name]', $form) as $el) {
                $tipo = $el->getAttribute('type');
                if (in_array($tipo, ['button', 'submit', 'file'], true)
                    || (in_array($tipo, ['radio', 'checkbox'], true) && ! $el->hasAttribute('checked'))) {
                    continue;
                }
                $entrada[$el->getAttribute('name')] = $el->getAttribute('value');
            }
            foreach ($xp->query('.//select[@name]', $form) as $el) {
                $op = $xp->query('.//option[@selected]', $el)->item(0) ?? $xp->query('.//option', $el)->item(0);
                $entrada[$el->getAttribute('name')] = $op?->getAttribute('value') ?? '';
            }
            if (! array_key_exists('numeroProcesso', $entrada)) {
                return $this->falha('O SEEU não confirmou o campo de número do processo.');
            }
            $entrada['numeroProcesso'] = $cnj;
            $entrada['processoPageNumber'] = '1';
            $r = $http->asForm()->replaceHeaders(['Referer' => $url, 'Origin' => self::BASE])->post($action, $entrada);
            if (! $r->successful()) {
                return $this->falha('O SEEU não confirmou a consulta pública.');
            }
            $html = $this->utf8($r->body());
            $ficha = $this->parser->ficha($html, $cnj);
            $provas = [$this->prova($html, '/seeu/processo/consultaPublica.do', $r->status(), 'Ficha pública SEEU')];
            if (! preg_match('~var varAjaxMovimentacoesmov1Grau1 = new AjaxJspTag.HtmlContent\(\s*"(/seeu/ajaxUtils\.do\?_tj=[a-f0-9]+)"~', $html, $ajax)) {
                return $this->falha('O SEEU não confirmou o carregamento das movimentações.');
            }
            // Não consultar outro número entre a ficha e este AJAX: o contexto é da sessão.
            $ajaxUrl = $this->urlDaSessao($ajax[1], $action, '/seeu/ajaxUtils.do');
            $r = $http->asForm()->replaceHeaders(['Referer' => $action, 'Origin' => self::BASE,
                'X-Requested-With' => 'XMLHttpRequest'])->post($ajaxUrl, ['dummy' => 'true']);
            if (! $r->successful()) {
                return $this->falha('O SEEU não confirmou as movimentações públicas.');
            }
            $html = $this->utf8($r->body());
            $ficha['movimentacoes'] = $this->parser->movimentacoes($html);
            $ficha['origem_publica_conferida'] = true;
            $provas[] = $this->prova($html, '/seeu/ajaxUtils.do', $r->status(), 'Movimentações públicas SEEU');

            return new RespostaProvider('sucesso', 200, ['data' => [[
                'processos_encontrados' => [$ficha], 'primeiro_processo' => $ficha,
            ]]], billable: false, paginas: $provas, origemRespondeu: true);
        } catch (UnexpectedValueException $e) {
            return $this->falha($e->getMessage());
        } catch (\Throwable) {
            return $this->falha('Não foi possível concluir a consulta pública do SEEU.');
        }
    }

    private function urlDaSessao(string $alvo, string $atual, string $caminho): string
    {
        $uri = UriResolver::resolve(new Uri($atual), new Uri(html_entity_decode($alvo, ENT_QUOTES)));
        if ($uri->getScheme() !== 'https' || $uri->getHost() !== 'seeu-consulta-pub.pje.jus.br'
            || $uri->getUserInfo() !== '' || $uri->getPort() !== null
            || ! preg_match('~^'.preg_quote($caminho, '~').'(?:;jsessionid=[A-Za-z0-9_.-]+)?$~', $uri->getPath())) {
            throw new UnexpectedValueException('O SEEU não confirmou um destino público da própria sessão.');
        }

        return (string) $uri;
    }

    private function utf8(string $html): string
    {
        return mb_check_encoding($html, 'UTF-8') ? $html : mb_convert_encoding($html, 'UTF-8', 'ISO-8859-1');
    }

    private function prova(string $html, string $path, int $http, string $titulo): array
    {
        // Comprovante nunca conserva cookies, token de sessão, campos ocultos ou JS executável.
        $xp = $this->parser->dom($html);
        foreach (iterator_to_array($xp->query('//script | //input | //iframe')) as $node) {
            $node->parentNode->removeChild($node);
        }
        foreach ($xp->query('//*[@href or @action or @onclick or @onsubmit]') as $node) {
            foreach (['href', 'action', 'onclick', 'onsubmit'] as $attr) {
                $node->removeAttribute($attr);
            }
        }
        $limpo = $xp->document->saveHTML();

        return ['sigla' => 'SEEU', 'titulo' => $titulo, 'url' => self::BASE.$path,
            'metodo' => 'POST', 'http' => $http, 'bytes' => strlen($limpo),
            'sha256' => hash('sha256', $limpo), 'html' => $limpo];
    }

    private function falha(string $mensagem, string $status = 'retry'): RespostaProvider
    {
        return new RespostaProvider($status, 0, [], $mensagem, billable: false);
    }
}
