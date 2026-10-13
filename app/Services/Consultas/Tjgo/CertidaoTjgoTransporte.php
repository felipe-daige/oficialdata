<?php

namespace App\Services\Consultas\Tjgo;

use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Transporte exclusivo de certidões. Evidência crua não é certidão homologada. */
class CertidaoTjgoTransporte
{
    public const BASE = 'https://projudi.tjgo.jus.br/';

    /** Saída opcional do smoke; mesmo IP do solver, sem alterar o conector de processos. */
    public function __construct(private ?string $proxyUrl = null) {}

    /** Duas tarefas no máximo (emissão + localizador); chamada exclusiva da modalidade medida. */
    public function emitirValidada(CertidaoTjgoConsulta $entrada, callable $resolverCaptcha): array
    {
        $resultado = $this->sondar($entrada, $resolverCaptcha);
        $pagina = $resultado['paginas'][1] ?? null;
        if ($resultado['motivo'] === 'REQUERIMENTO_MANUAL' || ! $pagina || ! $pagina['pdf']) {
            return ['motivo' => $resultado['motivo']];
        }
        $doc = CertidaoTjgoDocumento::de($pagina['bytes']);
        if ($doc === null || $doc['documento_certidao'] !== $entrada->documento()
            || $doc['tipo'] !== $entrada->tipo || $doc['grau'] !== $entrada->grau || $doc['tipo_pessoa'] !== $entrada->pessoa
            || mb_strtoupper($doc['nome_certidao']) !== mb_strtoupper($entrada->nome())
            || ($entrada->pessoa === 'PF' && ($doc['nascimento_certidao'] !== $entrada->nascimento()
                || mb_strtoupper($doc['nome_mae_certidao']) !== mb_strtoupper(trim($entrada->alvo['nome_mae']))))) {
            return ['motivo' => 'DOCUMENTO_DIVERGENTE'];
        }
        $url = self::BASE.'CertidaoPublica';
        $jar = new CookieJar;
        $formulario = $this->html($this->chamar($url, $jar));
        if ($formulario === null || ! preg_match('/<form\b(?=[^>]*\baction="CertidaoPublica")(?=[^>]*\bmethod="post")[^>]*>/i', $formulario)
            || ! str_contains($formulario, 'name="codCertidao"')
            || ! preg_match('/sitekey\s*:\s*"(0x[a-zA-Z0-9_-]+)"/', $formulario, $sk)) {
            return ['motivo' => 'VERIFICADOR_INDISPONIVEL'];
        }
        $token = $resolverCaptcha($sk[1], $url);
        if (! is_string($token) || trim($token) === '') {
            return ['motivo' => 'CAPTCHA_NAO_RESOLVIDO'];
        }
        $verificacao = $this->chamar($url, $jar, ['PaginaAtual' => '3', 'PaginaAnterior' => 'null',
            'codCertidao' => $doc['certidao_codigo'], 'g-recaptcha-response' => $token, 'cf-turnstile-response' => $token]);
        if (! $verificacao?->successful() || CertidaoTjgoDocumento::de($verificacao->body()) !== $doc) {
            return ['motivo' => 'VERIFICADOR_DIVERGENTE'];
        }

        return ['motivo' => 'PDF_VALIDADO', 'dados' => $doc + ['verificada' => true, 'verificador' => $url,
            'comprovante_bytes_base64' => base64_encode($pagina['bytes'])]];
    }

    /** O callback só é chamado após identidade e formulário confirmados. Não há solver implícito. */
    public function sondar(CertidaoTjgoConsulta $entrada, ?callable $resolverCaptcha = null): array
    {
        if ($entrada->faltantes() !== []) {
            throw new \InvalidArgumentException('Dados ausentes/inválidos: '.implode(', ', $entrada->faltantes()));
        }
        $url = self::BASE.$entrada->endpoint();
        $pagina = $url.'?PaginaAtual=1'.($entrada->grau === 1 ? '&TipoArea='.$entrada->campos()['TipoArea'] : '');
        $jar = new CookieJar;
        $form = $this->chamar($pagina, $jar);
        $paginas = [$this->evidencia('formulario', $form)];
        $html = $this->html($form);
        if ($html === null) {
            return ['motivo' => 'ORIGEM_INDISPONIVEL', 'paginas' => $paginas];
        }
        $sitekey = $html === null ? null : $this->conferirFormulario($html, $entrada);
        if ($sitekey === null) {
            return ['motivo' => 'FORMULARIO_DIVERGENTE', 'paginas' => $paginas];
        }
        if ($resolverCaptcha === null) {
            return ['motivo' => 'FORMULARIO_CONFERIDO', 'paginas' => $paginas];
        }
        $token = $resolverCaptcha($sitekey, $pagina);
        if (! is_string($token) || trim($token) === '') {
            return ['motivo' => 'CAPTCHA_NAO_RESOLVIDO', 'paginas' => $paginas];
        }
        $resposta = $this->chamar($url, $jar, $entrada->campos() + ['g-recaptcha-response' => $token, 'cf-turnstile-response' => $token]);
        $paginas[] = $this->evidencia('emissao', $resposta);

        $resultadoHtml = $this->html($resposta);
        // Medido no CNPJ do Banco do Brasil em 08/10/2026. A mensagem dinâmica é
        // encaminhamento ao distribuidor, não prova de positiva ou de custas.
        if ($entrada->grau === 2 && $entrada->pessoa === 'PJ' && $resultadoHtml !== null
            && preg_match('/var\s+mensagemErro\s*=\s*\x27([^\x27]*)\x27\s*;/', $resultadoHtml, $erro)
            && str_contains($erro[1], 'Essa certidão não pode ser emitida de forma automática.')
            && str_contains($erro[1], 'Favor entrar em contato com o Distribuidor do 2º Grau:')) {
            return ['motivo' => 'REQUERIMENTO_MANUAL', 'paginas' => $paginas];
        }

        // Sem amostra real não se inventa URL de download, parser ou protocolo manual.
        // A resposta é preservada SOMENTE pelo smoke privado, nunca pelo motor de consultas.
        return ['motivo' => $resposta?->successful() ? 'RESPOSTA_NAO_HOMOLOGADA' : 'ORIGEM_INDISPONIVEL', 'paginas' => $paginas];
    }

    public function conferirFormulario(string $html, CertidaoTjgoConsulta $entrada): ?string
    {
        $dom = new \DOMDocument;
        $anterior = libxml_use_internal_errors(true);
        try {
            $dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($anterior);
        }
        $xpath = new \DOMXPath($dom);
        $form = $xpath->query('//form[@id="Formulario"]')->item(0);
        if (! $form instanceof \DOMElement || $form->getAttribute('action') !== $entrada->endpoint()
            || strtolower($form->getAttribute('method')) !== 'post') {
            return null;
        }
        foreach (array_keys($entrada->campos() + ['g-recaptcha-response' => '']) as $nome) {
            if ($xpath->query('.//input[@name="'.$nome.'"]', $form)->length === 0) {
                return null;
            }
        }
        if ($xpath->query('.//input[@name="TipoArea"][@value="'.$entrada->campos()['TipoArea'].'"]', $form)->length === 0) {
            return null;
        }

        $script = $dom->saveHTML($form);

        return str_contains($script, 'turnstile.render') && preg_match('/sitekey\s*:\s*["\'](0x[a-zA-Z0-9_-]+)["\']/', $script, $m) ? $m[1] : null;
    }

    private function chamar(string $url, CookieJar $jar, ?array $campos = null): ?Response
    {
        try {
            $http = Http::withOptions(['cookies' => $jar, 'allow_redirects' => false]
                + ($this->proxyUrl === null ? [] : ['proxy' => $this->proxyUrl]))
                ->withUserAgent('Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36')
                ->connectTimeout(10)->timeout(60);

            return $campos === null ? $http->get($url) : $http->asForm()->post($url, $campos);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            return null;
        }
    }

    private function html(?Response $resposta): ?string
    {
        if (! $resposta?->successful() || strlen($resposta->body()) > 5 * 1024 * 1024 || str_starts_with($resposta->body(), '%PDF-')) {
            return null;
        }

        return mb_check_encoding($resposta->body(), 'UTF-8') ? $resposta->body() : mb_convert_encoding($resposta->body(), 'UTF-8', 'Windows-1252');
    }

    private function evidencia(string $etapa, ?Response $resposta): array
    {
        $bytes = $resposta?->body() ?? '';

        // Páginas brutas podem conter PII. Não registrar cookies, headers ou token em manifest.
        return ['etapa' => $etapa, 'http' => $resposta?->status(), 'sha256' => hash('sha256', $bytes),
            'bytes' => $bytes, 'pdf' => str_starts_with($bytes, '%PDF-')];
    }
}
