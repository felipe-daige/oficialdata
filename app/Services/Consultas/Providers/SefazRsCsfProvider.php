<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Pdf\TextoPdf;
use App\Support\Documento;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * CSF — Certidão de Situação Fiscal da SEFAZ-RS, pedida DIRETO no portal público.
 *
 * Origem pública e gratuita, sem login: um desafio ALTCHA (prova de trabalho, resolvida aqui, sem
 * solver pago) e um POST de formulário. Contrato e desfechos medidos em 2026-10-19:
 * `docs/provedores/sefaz-rs/certidao-situacao-fiscal.md`.
 *
 * 🔴 **Existe porque a InfoSimples não entregava RS.** Os únicos usos da base (lotes 1018/1028)
 * voltaram `620` cobrado: era a página "CERTIDÃO EM PROCESSAMENTO", que o portal mostra até a
 * certidão sair (à noite, horas). Aqui o mesmo pedido é repetido algumas vezes; se ainda não
 * terminou, `retry` — estorna e deixa a consulta voltar depois, nunca veredito.
 *
 * Três desfechos medidos:
 *  - `application/pdf` → certidão emitida (para terceiro, só sai a Negativa);
 *  - "disponíveis apenas para o sujeito da certidão" → Positiva ou Positiva com efeito de
 *    negativa, entregue só ao próprio contribuinte: resposta sobre o alvo, sem documento;
 *  - "CERTIDÃO EM PROCESSAMENTO" → repetir.
 */
class SefazRsCsfProvider implements ConsultaProvider
{
    public function nome(): string
    {
        return 'sefaz_rs_csf';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $tipo = strtolower(trim((string) ($params['tipo'] ?? 'cnpj')));
        $documento = Documento::normalizar((string) ($params['documento'] ?? '')) ?? '';

        if (! in_array($tipo, ['cnpj', 'cpf'], true) || $documento === '') {
            return $this->falha('fatal', 400, 'A certidão da SEFAZ-RS precisa de CNPJ ou CPF.');
        }

        $tentativas = ($params['somente_um_ato'] ?? false) === true ? 1
            : max(1, (int) config('consultas.providers.sefaz_rs.tentativas_processamento', 4));

        for ($tentativa = 1; $tentativa <= $tentativas; $tentativa++) {
            if ($tentativa > 1) {
                Sleep::for((int) config('consultas.providers.sefaz_rs.espera_processamento_s', 15))->seconds();
            }

            $altcha = $this->resolverDesafio();
            if ($altcha === null) {
                return $this->falha('retry', 0, 'Não foi possível obter o desafio de segurança do portal da SEFAZ-RS.');
            }

            $resposta = $this->pedir($tipo, $documento, $altcha);
            if ($resposta === null) {
                return $this->falha('retry', 0, 'O portal da SEFAZ-RS não respondeu.');
            }

            $corpo = $resposta->body();

            if (str_starts_with($corpo, '%PDF') || str_contains((string) $resposta->header('Content-Type'), 'application/pdf')) {
                return new RespostaProvider('sucesso', $resposta->status(), $this->rawPdf($corpo, $tipo, $documento), billable: false, price: 0.0);
            }

            $texto = $this->textoHtml($corpo);

            if (preg_match('/dispon[ií]veis?\s+apenas\s+para\s+o\s+sujeito/iu', $texto)) {
                return new RespostaProvider('sucesso', $resposta->status(), [
                    'tipo_consulta' => $tipo,
                    'documento' => $documento,
                    'restrita_contribuinte' => true,
                ], billable: false, price: 0.0);
            }

            if (! preg_match('/CERTID[ÃA]O\s+EM\s+PROCESSAMENTO/iu', $texto)) {
                // Página que não reconhecemos: instabilidade, nunca "nada consta".
                return $this->falha('retry', $resposta->status(), 'O portal da SEFAZ-RS respondeu num formato não reconhecido.');
            }
        }

        return $this->falha('retry', 200, 'A SEFAZ-RS ainda está processando a certidão. '
            .'No período noturno o processamento pode levar algumas horas.');
    }

    /**
     * ALTCHA: achar `n` em `0..maxnumber` com `sha256(salt.n) === challenge`. Devolve o payload
     * pronto para o campo `altcha` (base64 do JSON), ou null se o desafio não veio ou não fecha.
     */
    private function resolverDesafio(): ?string
    {
        try {
            $desafio = (array) Http::timeout($this->timeout())
                ->withHeaders(['User-Agent' => $this->userAgent()])
                ->get($this->url('captcha_url', 'https://api2.sefaz.rs.gov.br/captcha/api/altcha/challenge'))
                ->json();
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        $salt = (string) ($desafio['salt'] ?? '');
        $alvo = (string) ($desafio['challenge'] ?? '');
        $teto = (int) ($desafio['maxnumber'] ?? $desafio['maxNumber'] ?? 1000000);

        if ($salt === '' || $alvo === '' || ($desafio['algorithm'] ?? 'SHA-256') !== 'SHA-256') {
            return null;
        }

        for ($n = 0; $n <= $teto; $n++) {
            if (hash('sha256', $salt.$n) === $alvo) {
                return base64_encode((string) json_encode([
                    'algorithm' => 'SHA-256',
                    'challenge' => $alvo,
                    'number' => $n,
                    'salt' => $salt,
                    'signature' => (string) ($desafio['signature'] ?? ''),
                ]));
            }
        }

        return null;
    }

    private function pedir(string $tipo, string $documento, string $altcha): ?Response
    {
        try {
            return Http::asForm()
                ->timeout($this->timeout())
                ->withHeaders([
                    'User-Agent' => $this->userAgent(),
                    'Referer' => $this->url('formulario_url', 'https://www.sefaz.rs.gov.br/sat/CertidaoSitFiscalSolic.aspx'),
                ])
                ->post($this->url('pedido_url', 'https://www.sefaz.rs.gov.br/sat/CertidaoSitFiscalSolic_result.aspx'), [
                    'campoCpf' => $tipo === 'cpf' ? $documento : '',
                    'campoCnpj' => $tipo === 'cnpj' ? $documento : '',
                    'altcha' => $altcha,
                ]);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * O PDF É a certidão. Situação, número, autenticação e validade saem do texto dele — o
     * portal não manda esses dados em outro lugar. Campo que não casar fica vazio, e a fonte
     * trata situação ilegível como INDETERMINADO (o documento segue anexado).
     */
    private function rawPdf(string $pdf, string $tipo, string $documento): array
    {
        $texto = preg_replace('/\s+/u', ' ', TextoPdf::identityH($pdf, true)) ?? '';

        return [
            'tipo_consulta' => $tipo,
            'documento' => $documento,
            // A observação pode vir no topo. O rodapé também cita certidão negativa.
            'situacao' => $this->casar('/seguinte\s+situa..o:\s*(CERTID.O\s+(?:POSITIVA COM EFEITOS? DE NEGATIVA|NEGATIVA|POSITIVA))\b/u', $texto),
            'certidao_codigo' => $this->casar('/Certid.o\s+n.:\s*(\d+)/u', $texto),
            'autenticacao' => $this->casar('/Autentica..o:\s*(\d+)/u', $texto),
            'data_validade' => $this->validade($texto),
            'data_emissao' => $this->emissao($texto),
            'certidao_pdf_base64' => base64_encode($pdf),
            'certidao_pdf_sha256' => hash('sha256', $pdf),
        ];
    }

    private function validade(string $texto): string
    {
        if (! preg_match('~v.lida\s+at.\s+(\d{1,2})/(\d{1,2})/(\d{4})\b~u', $texto, $m)
            || ! checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return '';
        }

        return sprintf('%02d/%02d/%s', $m[1], $m[2], $m[3]);
    }

    /** "aos 19 dias do mês de OUTUBRO do ano de 2026" → 19/10/2026. */
    private function emissao(string $texto): string
    {
        if (! preg_match('/aos\s+(\d{1,2})\s+dias\s+do\s+m.s\s+de\s+([A-Z]+)\s+do\s+ano\s+de\s+(\d{4})/u', $texto, $m)) {
            return '';
        }

        $meses = ['JANEIRO', 'FEVEREIRO', 'MARCO', 'ABRIL', 'MAIO', 'JUNHO', 'JULHO', 'AGOSTO', 'SETEMBRO', 'OUTUBRO', 'NOVEMBRO', 'DEZEMBRO'];
        $mes = array_search(str_replace('?', 'C', $m[2]), $meses, true);

        return $mes === false ? '' : sprintf('%02d/%02d/%s', (int) $m[1], $mes + 1, $m[3]);
    }

    private function casar(string $regex, string $texto): string
    {
        return preg_match($regex, $texto, $m) ? trim($m[1]) : '';
    }

    private function textoHtml(string $html): string
    {
        $semScript = preg_replace('#<(script|style)[^>]*>.*?</\1>#si', ' ', $html) ?? $html;

        return html_entity_decode(strip_tags($semScript), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private function url(string $chave, string $padrao): string
    {
        return (string) config("consultas.providers.sefaz_rs.{$chave}", $padrao);
    }

    private function timeout(): int
    {
        return (int) config('consultas.providers.sefaz_rs.timeout', 45);
    }

    private function userAgent(): string
    {
        return (string) config('consultas.providers.sefaz_rs.user_agent',
            'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36');
    }

    private function falha(string $status, int $http, string $mensagem): RespostaProvider
    {
        return new RespostaProvider($status, $http, [], $mensagem, billable: false, price: 0.0);
    }
}
