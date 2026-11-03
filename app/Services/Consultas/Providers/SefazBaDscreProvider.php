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
 * 🔴 **São TRÊS passos, e o postback NÃO devolve o documento.** Medido no 1º ato (30/10/2026): o
 * postback responde a página de novo e manda abrir outra janela — `window.open('../../Relatorios/
 * Relatorio.aspx')` —, e é esse `GET`, na MESMA sessão, que entrega o PDF. Quem para no postback lê
 * uma tela em branco e conclui "formato não reconhecido" com a certidão já emitida do outro lado.
 *
 * 🔴 **O documento é um PDF do Crystal Reports (`RelCertidaoNegativa.rpt`) que o `TextoPdf::identityH`
 * NÃO lê** (fluxo de objetos: 0 caracteres) — por isso aqui se usa `TextoPdf::melhorEsforco()`, que
 * cai no poppler. Medido na certidão 20265414051: "Certidão Negativa de Débitos Tributários",
 * `Certidão Nº:`, CNPJ e "Emitida em 30/10/2026, conforme Portaria nº 918/99, sendo válida por 60
 * dias". **A validade não vem como data** — é calculada da emissão + os dias que o próprio documento
 * declara, nunca um prazo fixo no código.
 *
 * Só PDF vira veredito: tela desconhecida é `retry`, jamais "nada consta".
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

        if ($this->ehPdf($resposta->header('Content-Type'), $corpo)) {
            return $this->documento($corpo, $resposta->status(), $tipo, $documento, ($params['somente_um_ato'] ?? false) === true);
        }

        // Passo 3: o postback manda ABRIR o relatório noutra janela, e é lá que o PDF está.
        if (($relatorio = $this->urlDoRelatorio($corpo, $url)) !== null) {
            try {
                $pdf = $cliente->get($relatorio);
            } catch (\Throwable $e) {
                report($e);

                return $this->falha('retry', 0, 'A SEFAZ-BA emitiu a certidão, mas o download não respondeu.', origemRespondeu: true);
            }

            if ($this->ehPdf($pdf->header('Content-Type'), $pdf->body())) {
                return $this->documento($pdf->body(), $pdf->status(), $tipo, $documento, ($params['somente_um_ato'] ?? false) === true);
            }

            // A origem abriu a janela e não entregou o arquivo: instabilidade, nunca veredito.
            return $this->falha('retry', $pdf->status(),
                'A SEFAZ-BA mandou abrir a certidão, mas o arquivo não veio.', origemRespondeu: true);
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

    private function ehPdf(?string $contentType, string $corpo): bool
    {
        return str_starts_with($corpo, '%PDF') || str_contains((string) $contentType, 'application/pdf');
    }

    private function documento(string $pdf, int $http, string $tipo, string $documento, bool $api = false): RespostaProvider
    {
        if ($api) {
            return \App\Services\Consultas\Pdf\DocumentoEstadualApi::conferir('BA', $pdf, $documento,
                $this->rawPdf($pdf, $tipo, $documento), $http);
        }

        return new RespostaProvider('sucesso', $http, $this->rawPdf($pdf, $tipo, $documento),
            billable: false, price: 0.0, origemRespondeu: true);
    }

    /**
     * A janela que o postback manda abrir — `window.open('../../Relatorios/Relatorio.aspx')` —,
     * resolvida contra a URL do formulário. Serve tanto para o postback cheio quanto para o delta
     * do UpdatePanel, que traz o mesmo script em `scriptBlock|ScriptContentNoTags`.
     */
    private function urlDoRelatorio(string $corpo, string $formulario): ?string
    {
        if (preg_match('/window\.open\(\s*[\'"]([^\'"]+)[\'"]/i', $corpo, $m) !== 1) {
            return null;
        }

        $destino = html_entity_decode(trim($m[1]));

        if (str_starts_with($destino, 'http')) {
            return $destino;
        }

        // Relativo ao DIRETÓRIO do formulário, e cada `../` sobe um nível a partir dele. Contar
        // errado aqui manda o GET para uma pasta que não existe, e o desfecho vira `retry` com a
        // certidão já emitida do outro lado — foi o que o teste pegou antes de ir para produção.
        $base = dirname($formulario);

        while (str_starts_with($destino, '../')) {
            $pai = dirname($base);
            $destino = substr($destino, 3);

            if ($pai === $base) {
                break;
            }

            $base = $pai;
        }

        return rtrim($base, '/').'/'.ltrim($destino, '/');
    }

    /**
     * O PDF É a certidão. A validade sai do prazo que o próprio documento declara ("válida por N
     * dias"), somado à emissão — a SEFAZ-BA não imprime "válida até".
     *
     * 🔴 `melhorEsforco`, não `identityH`: este PDF usa fluxo de objetos e o leitor nativo devolve
     * ZERO (medido em 30/10/2026). Sem o fallback do poppler, toda certidão da BA sairia
     * INDETERMINADA com o documento certinho anexado.
     */
    private function rawPdf(string $pdf, string $tipo, string $documento): array
    {
        return array_filter([
            'tipo_consulta' => $tipo,
            'documento' => $documento,
            'certidao_pdf_base64' => base64_encode($pdf),
            'certidao_pdf_sha256' => hash('sha256', $pdf),
        ] + $this->camposDoTexto(TextoPdf::melhorEsforco($pdf, true)), fn ($v) => $v !== null && $v !== '');
    }

    /** Os campos lidos do TEXTO do documento — separado do PDF para ser testável sem poppler. */
    private function camposDoTexto(string $bruto): array
    {
        $texto = preg_replace('/\s+/u', ' ', $bruto) ?? '';
        $emissao = $this->casar('/Emitida\s+em\s+(\d{2}\/\d{2}\/\d{4})/iu', $texto)
            ?: $this->casar('/Emiss.o:\s*(\d{2}\/\d{2}\/\d{4})/iu', $texto);

        return [
            'situacao' => $this->casar('/Certid.o\s+(Negativa|Positiva(?:\s+com\s+Efeito\s+de\s+Negativa)?)\s+de\s+D.bitos/iu', $texto),
            'certidao_codigo' => $this->casar('/Certid.o\s+N[º°o.:]*\s*(\d+)/iu', $texto),
            'razao_social' => $this->razaoSocial($texto),
            'data_emissao' => $emissao,
            'data_validade' => $this->validade($emissao, $texto),
            'validade_dias' => $this->casar('/v.lida\s+por\s+(\d+)\s+dias/iu', $texto),
        ];
    }

    /**
     * A razão social impressa — vazia quando a origem a MASCARA.
     *
     * Medido em 30/10/2026: para alvo sem inscrição estadual na BA o campo vem como uma fileira de
     * `X`. Devolver isso como nome do consultado seria pior que não ter nome.
     */
    private function razaoSocial(string $texto): string
    {
        $nome = $this->casar('/RAZ.O\s+SOCIAL\s+(.+?)\s+INSCRI..O\s+ESTADUAL/iu', $texto);

        return preg_match('/^X+$/i', str_replace(' ', '', $nome)) === 1 ? '' : $nome;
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
