<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Pdf\TextoPdf;
use App\Support\Documento;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Certidão Negativa de Débitos Tributários da SEFAZ-BA (DSCRE), pedida DIRETO no portal público.
 *
 * Origem pública, sem login e sem captcha: o módulo `/Modulos/Publico/` do DSCRE. ASP.NET WebForms
 * clássico — `__VIEWSTATE` + `__EVENTVALIDATION` do GET, postback em `__EVENTTARGET`. Contrato
 * medido em 2026-10-30 por GET público, R$ 0: `docs/provedores/sefaz-ba/certidao-debitos.md`.
 *
 * 🔴 **O documento é um PDF do Crystal Reports (`RelCertidaoNegativa.rpt`)** e traz, medido num
 * documento público real (UNEB, 27/01/2025): "Certidão Negativa de Débitos Tributários", `Certidão
 * Nº:`, razão social, CNPJ e "Emitida em dd/mm/aaaa, conforme Portaria nº 918/99, sendo válida por
 * 60 dias". **A validade não vem como data** — é calculada da emissão + os dias que o próprio
 * documento declara, nunca um prazo fixo no código.
 *
 * ⚠️ **Nenhuma EMISSÃO foi feita ainda.** Mapeados estão o formulário, os campos e o transporte; o
 * desfecho e o PDF da nossa própria emissão seguem por medir. Por isso só PDF vira veredito: tela
 * desconhecida é `retry`, jamais "nada consta".
 *
 * 🔴 **O documento vai MASCARADO.** `MascaraCNPJ`/`MascaraCPF` formatam o campo na tela
 * (`00.000.000/0000-00`, `000.000.000-00`) e os `maxlength` 18/14 são o tamanho COM máscara: é isso
 * que o navegador envia, e é isso que mandamos. O campo de CNPJ aceita LETRA (`somenteNumerosLetras`),
 * o que acomoda o CNPJ alfanumérico.
 */
class SefazBaDscreProvider implements ConsultaProvider
{
    /** O botão "Imprimir" é um `__doPostBack`, não um submit: sem este alvo o postback não emite. */
    private const BOTAO = 'ctl00$PHConteudo$btnImprimir';

    public function nome(): string
    {
        return 'sefaz_ba_dscre';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $tipo = strtolower(trim((string) ($params['tipo'] ?? 'cnpj')));
        $documento = Documento::normalizar((string) ($params['documento'] ?? '')) ?? '';
        $mascarado = $this->mascarar($tipo, $documento);

        if ($mascarado === null) {
            return $this->falha('fatal', 400, 'A certidão da SEFAZ-BA precisa de CNPJ ou CPF.');
        }

        $url = $this->url('formulario_url', 'https://servicos.sefaz.ba.gov.br/sistemas/DSCRE/Modulos/Publico/EmissaoCertidao.aspx');
        $cliente = $this->cliente(new CookieJar, $url);

        try {
            $formulario = $cliente->get($url);
        } catch (\Throwable $e) {
            report($e);

            return $this->falha('retry', 0, 'O portal da SEFAZ-BA não respondeu.');
        }

        $ocultos = $this->camposOcultos($formulario->body());

        if (! isset($ocultos['__VIEWSTATE'])) {
            return $this->falha('retry', $formulario->status(), 'O formulário da SEFAZ-BA veio sem o estado do WebForms.');
        }

        $campos = array_merge($ocultos, [
            '__EVENTTARGET' => self::BOTAO,
            '__EVENTARGUMENT' => '',
            'ctl00$PHConteudo$TxtNumInscricaoEstadual' => (string) ($params['inscricao_estadual'] ?? ''),
            'ctl00$PHConteudo$TxtNumCNPJ' => $tipo === 'cnpj' ? $mascarado : '',
            'ctl00$PHConteudo$TxtNumCPF' => $tipo === 'cpf' ? $mascarado : '',
        ]);

        try {
            $resposta = $cliente->asForm()->post($url, $campos);
        } catch (\Throwable $e) {
            report($e);

            return $this->falha('retry', 0, 'A SEFAZ-BA não respondeu ao pedido da certidão.');
        }

        $corpo = $resposta->body();

        if (str_starts_with($corpo, '%PDF') || str_contains((string) $resposta->header('Content-Type'), 'application/pdf')) {
            return new RespostaProvider('sucesso', $resposta->status(), $this->rawPdf($corpo, $tipo, $documento),
                billable: false, price: 0.0, origemRespondeu: true);
        }

        $mensagem = $this->mensagem($corpo);

        if ($mensagem === '') {
            return $this->falha('retry', $resposta->status(),
                'O portal da SEFAZ-BA respondeu num formato não reconhecido.', origemRespondeu: true);
        }

        $restrita = (string) config('consultas.providers.sefaz_ba.restrita_regex', '');

        if ($restrita !== '' && preg_match($restrita, $mensagem) === 1) {
            return new RespostaProvider('sucesso', $resposta->status(), [
                'tipo_consulta' => $tipo,
                'documento' => $documento,
                'restrita_contribuinte' => true,
                'mensagem_origem' => $mensagem,
            ], billable: false, price: 0.0, origemRespondeu: true);
        }

        // A origem falou e não entregou: pode ser dado do alvo, pode ser instabilidade. Enquanto
        // não houver desfecho medido, é `retry` — nunca débito, nunca "nada consta".
        return $this->falha('retry', $resposta->status(), $mensagem, origemRespondeu: true);
    }

    /**
     * O PDF É a certidão. A validade sai do prazo que o próprio documento declara ("válida por N
     * dias"), somado à emissão — a SEFAZ-BA não imprime "válida até".
     */
    private function rawPdf(string $pdf, string $tipo, string $documento): array
    {
        $texto = preg_replace('/\s+/u', ' ', TextoPdf::identityH($pdf, true)) ?? '';
        $emissao = $this->casar('/Emitida\s+em\s+(\d{2}\/\d{2}\/\d{4})/iu', $texto)
            ?: $this->casar('/Emiss.o:\s*(\d{2}\/\d{2}\/\d{4})/iu', $texto);

        return array_filter([
            'tipo_consulta' => $tipo,
            'documento' => $documento,
            'situacao' => $this->casar('/Certid.o\s+(Negativa|Positiva(?:\s+com\s+Efeito\s+de\s+Negativa)?)\s+de\s+D.bitos/iu', $texto),
            'certidao_codigo' => $this->casar('/Certid.o\s+N[º°.:]*\s*(\d+)/iu', $texto),
            'razao_social' => $this->casar('/RAZ.O\s+SOCIAL\s+(.+?)\s+INSCRI..O\s+ESTADUAL/iu', $texto),
            'data_emissao' => $emissao,
            'data_validade' => $this->validade($emissao, $texto),
            'validade_dias' => $this->casar('/v.lida\s+por\s+(\d+)\s+dias/iu', $texto),
            'certidao_pdf_base64' => base64_encode($pdf),
            'certidao_pdf_sha256' => hash('sha256', $pdf),
        ], fn ($v) => $v !== null && $v !== '');
    }

    /** Emissão + os dias declarados no documento. Sem um dos dois, fica vazio — não se inventa prazo. */
    private function validade(string $emissao, string $texto): string
    {
        $dias = (int) $this->casar('/v.lida\s+por\s+(\d+)\s+dias/iu', $texto);

        if ($emissao === '' || $dias <= 0) {
            return '';
        }

        try {
            return Carbon::createFromFormat('d/m/Y', $emissao)->addDays($dias)->format('d/m/Y');
        } catch (\Throwable) {
            return '';
        }
    }

    /** A mensagem que o portal escreve na própria tela (`PHConteudo_div_mensagem`) ou no modal de erro. */
    private function mensagem(string $html): string
    {
        foreach (['PHConteudo_div_mensagem', 'ASModal_Erro_Conteudo', 'updPanel'] as $id) {
            if (preg_match('/<div[^>]*id="'.preg_quote($id, '/').'"[^>]*>(.*?)<\/div>/is', $html, $m) === 1) {
                $texto = $this->limpar($m[1]);

                if ($texto !== '') {
                    return $texto;
                }
            }
        }

        return '';
    }

    /** O documento com a máscara que o formulário monta na tela. */
    private function mascarar(string $tipo, string $documento): ?string
    {
        if ($tipo === 'cnpj' && strlen($documento) === 14) {
            return vsprintf('%s.%s.%s/%s-%s', [
                substr($documento, 0, 2), substr($documento, 2, 3), substr($documento, 5, 3),
                substr($documento, 8, 4), substr($documento, 12),
            ]);
        }

        if ($tipo === 'cpf' && strlen($documento) === 11) {
            return vsprintf('%s.%s.%s-%s', [
                substr($documento, 0, 3), substr($documento, 3, 3), substr($documento, 6, 3), substr($documento, 9),
            ]);
        }

        return null;
    }

    /** @return array<string, string> */
    private function camposOcultos(string $html): array
    {
        preg_match_all('/<input[^>]*>/i', $html, $tags);
        $campos = [];

        foreach ($tags[0] as $tag) {
            if (preg_match('/type="?hidden/i', $tag) !== 1 || preg_match('/name="([^"]+)"/i', $tag, $nome) !== 1) {
                continue;
            }

            $campos[html_entity_decode($nome[1])] = preg_match('/value="([^"]*)"/i', $tag, $valor) === 1
                ? html_entity_decode($valor[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')
                : '';
        }

        return $campos;
    }

    private function limpar(string $html): string
    {
        $semScript = preg_replace('#<(script|style)[^>]*>.*?</\1>#si', ' ', $html) ?? $html;

        return trim((string) preg_replace('/\s+/u', ' ',
            html_entity_decode(strip_tags($semScript), ENT_QUOTES | ENT_HTML5, 'UTF-8')), " \u{a0}");
    }

    private function casar(string $regex, string $texto): string
    {
        return preg_match($regex, $texto, $m) ? trim($m[1]) : '';
    }

    private function cliente(CookieJar $jar, string $url): PendingRequest
    {
        return Http::timeout($this->timeout())
            ->withHeaders([
                'User-Agent' => $this->userAgent(),
                'Accept' => 'text/html,application/xhtml+xml,application/pdf',
                'Referer' => $url,
            ])
            ->withOptions(['cookies' => $jar]);
    }

    private function url(string $chave, string $padrao): string
    {
        return (string) config("consultas.providers.sefaz_ba.{$chave}", $padrao);
    }

    private function timeout(): int
    {
        return (int) config('consultas.providers.sefaz_ba.timeout', 60);
    }

    private function userAgent(): string
    {
        return (string) config('consultas.providers.sefaz_ba.user_agent',
            'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36');
    }

    private function falha(string $status, int $http, string $mensagem, ?bool $origemRespondeu = null): RespostaProvider
    {
        return new RespostaProvider($status, $http, [], $mensagem, billable: false, price: 0.0, origemRespondeu: $origemRespondeu);
    }
}
