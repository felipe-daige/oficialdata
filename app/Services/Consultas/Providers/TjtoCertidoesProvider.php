<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Dto\TjtoCertidaoConsultaV1;
use App\Services\Consultas\Eproc\TjtoTransporte;
use App\Services\Consultas\Tjto\CertidaoTjtoDocumento;
use App\Services\Consultas\Tjto\PaginaTjto;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Facades\Http;

/**
 * Emissor de certidões do TJTO (eproc, `acao=cj_online`).
 *
 * 🔴 Desde 23/11/2026 o emissor redireciona para o login gov.br do tribunal
 * (`acao=tjto@md_tjto_logar_com_govbr/paginaLogin`). Com `via_sessao` ligado (desligado por padrão), cada página
 * vem pela aba LOGADA do `tjto-atendente.mjs` (`TjtoTransporte::pagina`), a mesma sessão dos
 * processos; o HTTP direto, com cookie isolado por operação, fica para quando o emissor voltar a
 * ser público. A leitura das páginas é a mesma nos dois caminhos ({@see PaginaTjto}).
 */
class TjtoCertidoesProvider implements ConsultaProvider
{
    public const COMPETENCIAS = ['geral' => 1, 'civel' => 2, 'criminal' => 3, 'falencia' => 4, 'execucao_fiscal' => 5, 'tutela_curatela' => 6];

    private int $grau = 0;

    private string $base = '';

    public function __construct(private ?TjtoTransporte $transporte = null) {}

    public function nome(): string
    {
        return 'tjto_certidoes';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        if (! preg_match('#^tjto-certidoes/([12])/(geral|civel|criminal|falencia|execucao_fiscal|tutela_curatela)/emitir$#', $slug, $m)) {
            return $this->falha('fatal', 'Modalidade do TJTO não reconhecida.');
        }
        $grau = (int) $m[1];
        $tipo = $m[2];
        $entrada = TjtoCertidaoConsultaV1::de($params);
        if (! $entrada->valida() || ! config("consultas.providers.tjto_certidoes.capacidades.{$grau}.{$tipo}.".$entrada->tipoPessoa(), false)) {
            return $this->falha('fatal', 'Esta modalidade do TJTO não está homologada para o alvo, ou faltam documento e nome reais.');
        }
        // Custas e grau sem formulário nunca são tentados por alteração acidental de gate.
        if (($grau === 2 && self::COMPETENCIAS[$tipo] > 3)
            || ($entrada->tipoPessoa() === 'PJ' && in_array($tipo, ['falencia', 'execucao_fiscal'], true))) {
            return $this->falha('fatal', 'Modalidade sujeita a requerimento/custas ainda não homologados.');
        }
        $base = "https://eproc{$grau}.tjto.jus.br/eprocV2_prod_{$grau}grau/";
        [$this->grau, $this->base] = [$grau, $base];
        if ($this->viaSessao() && ! $this->transporte()->disponivel($grau)) {
            return $this->falha('retry', 'A sessão gov.br do TJTO não está disponível; nada foi emitido.');
        }
        if ($this->viaSessao() && ! $this->transporte()->garantirSessao($grau)) {
            return $this->falha('retry', 'A sessão gov.br do TJTO não voltou a tempo; nada foi emitido.');
        }
        $jar = new CookieJar;
        $form = $this->chamar($base.'externo_controlador.php?acao=cj_online', $jar);
        if ($form?->login) {
            return $this->falha('retry', 'A sessão gov.br do TJTO caiu; nada foi emitido. O atendente refaz o login.');
        }
        $html = $this->html($form);
        if ($html === null || ! str_contains($html, 'name="txtCpfCnpj"')
            || ! preg_match('/name="competencia"[^>]*value="'.self::COMPETENCIAS[$tipo].'"/', $html)) {
            return $this->falha('retry', 'O TJTO não entregou o formulário da modalidade solicitada.');
        }
        $campos = ['hdnInfraTipoPagina' => '1', 'txtCpfCnpj' => $entrada->documento,
            'competencia' => (string) self::COMPETENCIAS[$tipo], 'sbmNovo' => 'Consultar'];
        $r = $this->chamar($base.'externo_controlador.php?acao=cj_online&acao_origem=&acao_retorno=cj_online', $jar, $campos);
        // Medido: CNJ indisponível responde 302 para o formulário local, não HTML.
        // Seguir só esse caminho relativo; nunca login, outro host ou URL arbitrária.
        if ($r?->status() === 302
            && preg_match('/^externo_controlador\.php\?acao=cj_online_off(?:&mensagem=S)?$/', $r->header('Location'))) {
            $r = $this->chamar($base.$r->header('Location'), $jar);
        }
        $html = $this->html($r);
        if ($html !== null && $this->pdfNaPagina($html) === null
            && ! str_contains($html, 'Não foi possível a emissão de certidão de forma automática pelo sistema EPROC.')
            && str_contains($html, 'name="txtStrParte"') && str_contains($html, 'acao=cj_online_off')) {
            $r = $this->chamar($base.'externo_controlador.php?acao=cj_online_off&acao_origem=&acao_retorno=cj_online_off', $jar, $campos + ['txtStrParte' => $entrada->nome]);
            $html = $this->html($r);
        }
        if ($r?->login) {
            return $this->falha('retry', 'O TJTO devolveu a tela de login no envio; nada foi emitido.');
        }
        if ($html === null) {
            return $this->falha('retry', 'O TJTO não respondeu à emissão; nenhuma certidão foi confirmada.');
        }
        if (str_contains($html, 'Não foi possível a emissão de certidão de forma automática pelo sistema EPROC.')) {
            return $this->falha('fatal', 'O TJTO encaminhou o alvo ao requerimento manual. Não há veredito nem protocolo criado; a emissão manual ainda não está homologada. O valor da consulta será devolvido.', true, 'REQUERIMENTO_MANUAL');
        }
        $caminho = $this->pdfNaPagina($html);
        if ($caminho === null) {
            return $this->falha('retry', 'O TJTO não entregou um documento reconhecido; página vazia ou de login não é certidão.');
        }
        // O link do PDF leva `hash` e abre sem sessão (medido em 15/12/2026, 200 em 1,8 s). Pela aba
        // logada, a sessão que caísse entre o envio e o PDF perdia uma certidão já emitida.
        $pdf = $this->viaSessao() ? $this->direto($base.$caminho, $jar) : $this->chamar($base.$caminho, $jar);
        if (! $pdf?->successful() || ! str_starts_with($pdf->body(), '%PDF-') || strlen($pdf->body()) > 10 * 1024 * 1024) {
            return $this->falha('retry', 'O TJTO não entregou o PDF oficial.');
        }
        $doc = CertidaoTjtoDocumento::de($pdf->body());
        parse_str((string) parse_url($caminho, PHP_URL_QUERY), $query);
        if ($doc->documento !== $entrada->documento || $doc->grau !== $grau || $doc->tipo !== $tipo
            || $doc->codigo !== $query['idCertidao'] || $doc->veredito === null) {
            return $this->falha('fatal', 'O PDF do TJTO não confirmou alvo, modalidade, grau, identificador e veredito; o valor será devolvido.', true, 'DOCUMENTO_DIVERGENTE');
        }
        $paginaVerificador = $this->chamar($base.'externo_controlador.php?acao=cj&acao_origem=&acao_retorno=cj', $jar,
            ['hdnInfraTipoPagina' => '1', 'txtCertidao' => $doc->codigo, 'sbmNovo' => 'Consultar']);
        // O verificador exige a sessão gov.br. Sessão caída depois da emissão não é dúvida sobre o
        // documento, que já foi conferido acima: `retry` emitiria outra certidão no mesmo alvo.
        $semVerificador = $this->viaSessao() && ($paginaVerificador === null || $paginaVerificador->login);
        $verificacao = $this->html($paginaVerificador);
        $confirmado = $verificacao === null ? null : $this->pdfNaPagina($verificacao);
        if (! $semVerificador && ($confirmado === null || ! str_contains($verificacao, 'Consulta de certidão realizada com sucesso.')
            || ! str_contains($confirmado, 'idCertidao='.$doc->codigo))) {
            return $this->falha('retry', 'O verificador oficial do TJTO não confirmou o documento emitido.');
        }

        return new RespostaProvider('sucesso', 200, ['code' => 200, 'data' => [$doc->paraArray() + [
            'documento_consultado' => $entrada->documento, 'verificada' => ! $semVerificador,
            'verificador' => $base.'externo_controlador.php?acao=cj',
            'comprovante_bytes_base64' => base64_encode($pdf->body()),
        ]]], billable: false, price: 0.0, origemRespondeu: true);
    }

    private function chamar(string $url, CookieJar $jar, ?array $campos = null): ?PaginaTjto
    {
        if ($this->viaSessao()) {
            // Só caminhos do emissor deste grau; o atendente repete a allowlist do lado dele.
            if (! str_starts_with($url, $this->base)) {
                return null;
            }

            return PaginaTjto::doAtendente($this->transporte()->pagina(
                $this->grau, $campos === null ? 'GET' : 'POST', substr($url, strlen($this->base)), $campos ?? [],
            ), $this->grau);
        }

        try {
            $http = Http::withOptions(['cookies' => $jar, 'allow_redirects' => false])
                ->withUserAgent('Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/153.0.0.0 Safari/537.36')
                ->connectTimeout(10)->timeout(60);

            return PaginaTjto::daResposta($campos === null ? $http->get($url) : $http->asForm()->post($url, $campos));
        } catch (\Throwable) {
            return null;
        }
    }

    /** Só o PDF do emissor deste grau, por HTTP direto: o caminho já passou por {@see pdfNaPagina()}. */
    private function direto(string $url, CookieJar $jar): ?PaginaTjto
    {
        if (! str_starts_with($url, $this->base)) {
            return null;
        }

        try {
            return PaginaTjto::daResposta(Http::withOptions(['cookies' => $jar, 'allow_redirects' => false])
                ->withUserAgent('Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/153.0.0.0 Safari/537.36')
                ->connectTimeout(10)->timeout(60)->get($url));
        } catch (\Throwable) {
            return null;
        }
    }

    private function viaSessao(): bool
    {
        return (bool) config('consultas.providers.tjto_certidoes.via_sessao', false);
    }

    private function transporte(): TjtoTransporte
    {
        return $this->transporte ??= app(TjtoTransporte::class);
    }

    private function html(?PaginaTjto $r): ?string
    {
        if (! $r?->successful() || $r->login || strlen($r->body()) > 5 * 1024 * 1024) {
            return null;
        }

        return mb_check_encoding($r->body(), 'UTF-8') ? $r->body() : mb_convert_encoding($r->body(), 'UTF-8', 'Windows-1252');
    }

    private function pdfNaPagina(string $html): ?string
    {
        return preg_match("#window_certidao\\s*=\\s*window\\.open\\('((?:externo_controlador\\.php)\\?acao=visualizar_pdf_certidao_judicial&idCertidao=[a-f0-9]{8}(?:&hash=[a-f0-9]{32})?)'#", html_entity_decode($html), $m)
            ? $m[1] : null;
    }

    private function falha(string $status, string $mensagem, bool $origem = false, ?string $motivo = null): RespostaProvider
    {
        return new RespostaProvider($status, $status === 'retry' ? 503 : 422,
            ['errors' => [$mensagem], 'motivo' => $motivo], $mensagem, false, 0.0, origemRespondeu: $origem ? true : null);
    }
}
