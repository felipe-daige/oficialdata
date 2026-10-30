<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Pdf\TextoPdf;
use App\Support\Documento;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Certidão de Débitos da SEFAZ-GO (dívida ativa), pedida DIRETO no portal público.
 *
 * Origem pública, gratuita na origem (IS GSF 001/1994 veda taxa) e sem login nem captcha. ASP
 * clássico: um formulário, dois passos. Contrato medido em 2026-10-30 por GET público, R$ 0:
 * `docs/provedores/sefaz-go/certidao-debitos.md`.
 *
 * 🔴 **São DOIS passos, e o primeiro NÃO emite.** O passo 1 devolve uma tela de confirmação
 * ("Confirma o Nome do Contribuinte: X?") com os campos ocultos ecoados; a emissão só acontece no
 * passo 2, com `Certidao.ConfirmaNomeContribuinte=Sim`. É por isso que o contrato inteiro — campos,
 * ordem de validação, envelope de erro e até o nome do contribuinte — pôde ser medido sem emitir
 * nada. Quem mexer aqui preserva a separação: o passo 1 é de graça, o passo 2 é ato.
 *
 * ⚠️ **Nenhum desfecho de EMISSÃO foi medido ainda** (nunca houve POST de confirmação). O que está
 * mapeado é o envelope de erro `<nws>` e a tela de confirmação. Por isso toda resposta que não for
 * PDF nem erro conhecido é `retry`: afirmar "nada consta" numa tela não reconhecida é o falso
 * negativo que o `certidao_tcu` cometeu em 2026-07-29.
 *
 * Envelope de erro: XML `<nws>` com `<Code>` HTTP e `<Description>` no formato
 * `OCORREU O ERRO:{n} {texto}`. Códigos medidos: **1** = tipo de documento inválido (erro NOSSO,
 * `fatal`); **7** = emissão suspensa para este tipo de certidão (origem não emitindo, `retry`).
 *
 * 🔴 **Cookie é obrigatório.** O portal está atrás de um F5 ASM: sem os cookies `TS*` da primeira
 * visita ao formulário, pedidos subsequentes voltam "Acesso Negado" (medido no próprio bundle JS).
 * Por isso cada tentativa abre o formulário antes de pedir.
 */
class SefazGoCertidaoProvider implements ConsultaProvider
{
    /** Tela de confirmação do passo 1 — é ela que separa a medição gratuita do ato. */
    private const CONFIRMA_NOME = '/Confirma\s+o\s+Nome\s+do\s+Contribuinte:\s*<strong>(.*?)<\/strong>/is';

    public function nome(): string
    {
        return 'sefaz_go_certidao';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $tipo = strtolower(trim((string) ($params['tipo'] ?? 'cnpj')));
        $documento = Documento::normalizar((string) ($params['documento'] ?? '')) ?? '';

        if (! in_array($tipo, ['cnpj', 'cpf'], true) || $documento === '') {
            return $this->falha('fatal', 400, 'A certidão da SEFAZ-GO precisa de CNPJ ou CPF.');
        }

        $jar = new CookieJar;
        $cliente = $this->cliente($jar);

        try {
            $cliente->get($this->url('formulario_url', 'https://www.sefaz.go.gov.br/Certidao/Emissao/'));
        } catch (\Throwable $e) {
            report($e);

            return $this->falha('retry', 0, 'O portal da SEFAZ-GO não respondeu.');
        }

        $pedido = $this->url('pedido_url', 'https://www.sefaz.go.gov.br/Certidao/Emissao/certidao.asp');
        $campos = $this->camposDoPedido($tipo, $documento);

        // Passo 1 — confirmação do nome. NÃO emite.
        $confirmacao = $this->postar($cliente, $pedido, $campos);
        if ($confirmacao === null) {
            return $this->falha('retry', 0, 'O portal da SEFAZ-GO não respondeu ao pedido da certidão.');
        }

        $corpo = $this->texto($confirmacao);

        if (($erro = $this->erro($corpo)) !== null) {
            return $this->desfechoDoErro($erro, $tipo, $documento, $confirmacao->status());
        }

        if (preg_match(self::CONFIRMA_NOME, $corpo, $nome) !== 1) {
            return $this->pdfOuRetry($confirmacao, $tipo, $documento, null);
        }

        // Passo 2 — a EMISSÃO. Os ocultos vão como a própria tela os devolveu.
        $emissao = $this->postar($cliente, $pedido, array_merge(
            $this->camposOcultos($corpo) ?: $campos,
            ['Certidao.ConfirmaNomeContribuinte' => 'Sim'],
        ));

        if ($emissao === null) {
            return $this->falha('retry', 0, 'O portal da SEFAZ-GO não respondeu à confirmação do nome.');
        }

        $contribuinte = $this->limpar($nome[1]);
        $corpoEmissao = $this->texto($emissao);

        if (($erro = $this->erro($corpoEmissao)) !== null) {
            return $this->desfechoDoErro($erro, $tipo, $documento, $emissao->status(), $contribuinte);
        }

        return $this->pdfOuRetry($emissao, $tipo, $documento, $contribuinte);
    }

    /**
     * Campos do formulário, com a GRAFIA EXATA do portal (os pontos fazem parte do nome). O
     * `Certidao.NumeroDocumento` oculto vai vazio, como o navegador manda, e só o campo da porta
     * escolhida leva o documento — o outro é `disabled` na tela e não é enviado.
     *
     * @return array<string, string>
     */
    private function camposDoPedido(string $tipo, string $documento): array
    {
        return [
            'Certidao.Tipo' => (string) config('consultas.providers.sefaz_go.tipo_certidao', '01'),
            'Certidao.TipoDocumento' => $tipo === 'cpf' ? '1' : '2',
            'Certidao.NumeroDocumento' => '',
            $tipo === 'cpf' ? 'Certidao.NumeroDocumentoCPF' : 'Certidao.NumeroDocumentoCNPJ' => $documento,
            'Certidao.Espolio' => 'N',
        ];
    }

    /** PDF é a certidão; qualquer outra tela é instabilidade, nunca veredito. */
    private function pdfOuRetry(Response $resposta, string $tipo, string $documento, ?string $contribuinte): RespostaProvider
    {
        $pdf = $resposta->body();

        if (str_starts_with($pdf, '%PDF') || str_contains((string) $resposta->header('Content-Type'), 'application/pdf')) {
            return new RespostaProvider('sucesso', $resposta->status(),
                $this->rawPdf($pdf, $tipo, $documento, $contribuinte),
                billable: false, price: 0.0, origemRespondeu: true);
        }

        return $this->falha('retry', $resposta->status(),
            'O portal da SEFAZ-GO respondeu num formato não reconhecido.', origemRespondeu: true);
    }

    /**
     * O erro da origem → desfecho. Só o que foi MEDIDO decide; o resto é `retry`.
     *
     * 🔴 O restritivo (a origem responde sobre o alvo, mas não entrega o documento a terceiro) é o
     * terceiro desfecho obrigatório de toda UF, e **nunca** é débito nem veredito negativo. O padrão
     * que o reconhece em GO é HIPÓTESE até o primeiro ato: vive em
     * `consultas.providers.sefaz_go.restrita_regex` para mudar sem deploy.
     *
     * @param  array{codigo: ?int, descricao: string}  $erro
     */
    private function desfechoDoErro(array $erro, string $tipo, string $documento, int $http, ?string $contribuinte = null): RespostaProvider
    {
        $descricao = $erro['descricao'];

        if ($erro['codigo'] === 1) {
            // Tipo de documento inválido: erro de quem chamou, não da origem.
            return $this->falha('fatal', $http, $descricao, origemRespondeu: true);
        }

        $restrita = (string) config('consultas.providers.sefaz_go.restrita_regex', '');

        if ($restrita !== '' && preg_match($restrita, $descricao) === 1) {
            return new RespostaProvider('sucesso', $http, array_filter([
                'tipo_consulta' => $tipo,
                'documento' => $documento,
                'contribuinte' => $contribuinte,
                'restrita_contribuinte' => true,
                'mensagem_origem' => $descricao,
            ], fn ($v) => $v !== null), billable: false, price: 0.0, origemRespondeu: true);
        }

        return $this->falha('retry', $http, $descricao, origemRespondeu: true);
    }

    /**
     * O PDF É a certidão: situação, número e datas saem do texto dele. Campo que não casar fica
     * vazio, e a fonte trata situação ilegível como INDETERMINADO, com o documento anexado.
     *
     * ⚠️ As expressões são as da família (RS/BA) e seguem **por conferir** contra o PDF real de GO —
     * ajustar no mesmo commit do primeiro ato, com o documento na mão.
     */
    private function rawPdf(string $pdf, string $tipo, string $documento, ?string $contribuinte): array
    {
        $texto = preg_replace('/\s+/u', ' ', TextoPdf::identityH($pdf, true)) ?? '';

        return array_filter([
            'tipo_consulta' => $tipo,
            'documento' => $documento,
            'contribuinte' => $contribuinte,
            'situacao' => $this->casar('/CERTID.O\s+(NEGATIVA|POSITIVA(?:\s+COM\s+EFEITO\s+DE\s+NEGATIVA)?)/iu', $texto),
            'certidao_codigo' => $this->casar('/Certid.o\s+n[º°.:]*\s*([\d.\/-]+)/iu', $texto),
            'autenticacao' => $this->casar('/C.digo\s+de\s+controle[^\d]*([\w.-]+)/iu', $texto),
            'data_emissao' => $this->casar('/Emitida?\s+(?:em|.s\s+\d{2}:\d{2}:\d{2}\s+do\s+dia)\s+(\d{2}\/\d{2}\/\d{4})/iu', $texto),
            'data_validade' => $this->casar('/V.lida\s+at.\s+(\d{2}\/\d{2}\/\d{4})/iu', $texto),
            'certidao_pdf_base64' => base64_encode($pdf),
            'certidao_pdf_sha256' => hash('sha256', $pdf),
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * O envelope de erro do portal: XML `<nws>` com `OCORREU O ERRO:{n} {texto}`.
     *
     * @return array{codigo: ?int, descricao: string}|null
     */
    private function erro(string $corpo): ?array
    {
        if (preg_match('/<Description>(.*?)<\/Description>/is', $corpo, $m) !== 1) {
            return null;
        }

        $descricao = $this->limpar($m[1]);

        if ($descricao === '') {
            return null;
        }

        return [
            'codigo' => preg_match('/OCORREU\s+O\s+ERRO:\s*(\d+)/i', $descricao, $codigo) === 1 ? (int) $codigo[1] : null,
            'descricao' => $descricao,
        ];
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

    private function postar(PendingRequest $cliente, string $url, array $campos): ?Response
    {
        try {
            return $cliente->asForm()->post($url, $campos);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /** O portal responde em ISO-8859-1; sem isto o nome do contribuinte vem com lixo. */
    private function texto(Response $resposta): string
    {
        $corpo = $resposta->body();

        if (str_starts_with($corpo, '%PDF')) {
            return '';
        }

        return mb_check_encoding($corpo, 'UTF-8') ? $corpo : mb_convert_encoding($corpo, 'UTF-8', 'ISO-8859-1');
    }

    private function limpar(string $html): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private function casar(string $regex, string $texto): string
    {
        return preg_match($regex, $texto, $m) ? trim($m[1]) : '';
    }

    private function cliente(CookieJar $jar): PendingRequest
    {
        return Http::timeout($this->timeout())
            ->withHeaders([
                'User-Agent' => $this->userAgent(),
                'Accept' => 'text/html,application/xhtml+xml,application/pdf',
                'Referer' => $this->url('formulario_url', 'https://www.sefaz.go.gov.br/Certidao/Emissao/'),
            ])
            ->withOptions(['cookies' => $jar]);
    }

    private function url(string $chave, string $padrao): string
    {
        return (string) config("consultas.providers.sefaz_go.{$chave}", $padrao);
    }

    private function timeout(): int
    {
        return (int) config('consultas.providers.sefaz_go.timeout', 45);
    }

    private function userAgent(): string
    {
        return (string) config('consultas.providers.sefaz_go.user_agent',
            'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36');
    }

    private function falha(string $status, int $http, string $mensagem, ?bool $origemRespondeu = null): RespostaProvider
    {
        return new RespostaProvider($status, $http, [], $mensagem, billable: false, price: 0.0, origemRespondeu: $origemRespondeu);
    }
}
