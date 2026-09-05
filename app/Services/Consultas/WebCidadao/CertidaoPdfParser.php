<?php

namespace App\Services\Consultas\WebCidadao;

/**
 * Lê a certidão que o WebCidadão devolve em PDF.
 *
 * 🔴 **Extração feita à mão, de propósito.** Não há parser de PDF no `vendor/`, e `vendor/` vem da
 * IMAGEM: `composer require` publicaria a chamada em produção (bind-mount de `app/`) sem o pacote
 * dentro do contêiner, derrubando a área logada em 500 — ver [[feedback-dependencia-nova-quebra-prod]].
 * O que se faz aqui é o mínimo que resolve: inflar os streams com o zlib que o PHP já tem e ler os
 * literais de texto. Serve para ESTE gerador (JasperReports, texto não-tokenizado); não vira
 * utilitário genérico de PDF.
 *
 * O texto do documento é a única fonte dos campos da certidão — a tela HTML do portal só embute o
 * PDF num `<object>` e não repete número, chave nem validade.
 */
class CertidaoPdfParser
{
    /**
     * @return array{
     *     tipo: string|null, status: string|null, numero_controle: string|null,
     *     chave_autenticidade: string|null, validade_dias: int|null, emissao_data: string|null,
     *     contribuinte: string|null, documento: string|null, endereco: string|null,
     *     url_validacao: string|null, texto: string
     * }
     */
    public function extrair(string $pdf): array
    {
        $texto = $this->texto($pdf);

        return [
            'tipo' => $this->tipo($texto),
            'status' => $this->status($texto),
            'numero_controle' => $this->capturar($texto, '/N[úu]mero de Controle:\s*([A-Z0-9.\/-]{1,40})/iu'),
            'chave_autenticidade' => $this->capturar($texto, '/Chave de Autenticidade:\s*([A-Z0-9]{8,80})/iu'),
            'validade_dias' => $this->validadeDias($texto),
            'emissao_data' => $this->emissao($texto),
            'contribuinte' => $this->contribuinte($texto),
            'documento' => $this->capturar($texto, '/(\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2}|\d{3}\.\d{3}\.\d{3}-\d{2})/'),
            'endereco' => $this->capturar($texto, '/Endere[çc]o:\s*(.+?)(?:Qualquer rasura|INFORMA[ÇC]|Validade do documento)/su'),
            // ⚠️ Terminador SEM `i`: "Não informado" (que o portal grava no complemento) casava
            // com o rótulo `INFORMAÇÕES` e cortava o endereço na terceira palavra.
            'url_validacao' => $this->urlValidacao($texto),
            'texto' => $texto,
        ];
    }

    /**
     * Texto corrido do PDF. Os streams de IMAGEM também inflam e devolvem lixo binário — por isso
     * só entram os pedaços com uma proporção decente de caracteres legíveis.
     */
    public function texto(string $pdf): string
    {
        if (! preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $blocos)) {
            return '';
        }

        $partes = [];

        foreach ($blocos[1] as $stream) {
            $plano = $this->inflar($stream);

            if ($plano === null || ! preg_match_all('/\((?:\\\\.|[^()\\\\])*\)/s', $plano, $literais)) {
                continue;
            }

            $trecho = '';

            foreach ($literais[0] as $literal) {
                $trecho .= $this->decodificar(substr($literal, 1, -1)).' ';
            }

            // Stream de imagem inflado produz literais aleatórios: quase nenhuma letra e muito
            // byte de controle. O corte separa a página de texto do ruído binário.
            if ($this->pareceTexto($trecho)) {
                $partes[] = $trecho;
            }
        }

        return trim(preg_replace('/[ \t]{2,}/', ' ', implode(' ', $partes)) ?? '');
    }

    private function inflar(string $stream): ?string
    {
        foreach ([fn () => @gzuncompress($stream), fn () => @gzinflate(substr($stream, 2)), fn () => @gzinflate($stream)] as $tentativa) {
            $plano = $tentativa();

            if (is_string($plano) && $plano !== '') {
                return $plano;
            }
        }

        return null;
    }

    /** Literal do PDF: escapes octais e as três fugas de barra invertida, depois CP1252 → UTF-8. */
    private function decodificar(string $literal): string
    {
        $texto = preg_replace_callback('/\\\\([0-7]{1,3})/', fn ($o) => chr(octdec($o[1])), $literal) ?? $literal;
        $texto = str_replace(['\\(', '\\)', '\\\\', '\\n', '\\r', '\\t'], ['(', ')', '\\', ' ', ' ', ' '], $texto);

        return mb_convert_encoding($texto, 'UTF-8', 'Windows-1252');
    }

    private function pareceTexto(string $trecho): bool
    {
        $limpo = preg_replace('/\s+/', '', $trecho) ?? '';

        if (mb_strlen($limpo) < 8) {
            return false;
        }

        $legiveis = preg_match_all('/[\p{L}\p{N}\p{P} ]/u', $limpo);

        return $legiveis / max(1, mb_strlen($limpo)) >= 0.75;
    }

    /** "Certidão Negativa de Débitos" / "Certidão Positiva…" — a frase-título do documento. */
    private function tipo(string $texto): ?string
    {
        return $this->capturar($texto, '/(Certid[ãa]o\s+(?:Negativa|Positiva)(?:\s+com\s+Efeito[s]?\s+de\s+Negativa)?\s+de\s+D[ée]bitos)/iu');
    }

    /**
     * Veredito, na taxonomia da plataforma.
     *
     * 🔴 A frase do CORPO vence o título. "Positiva com efeito de negativa" é regularidade — quem
     * lê só a primeira palavra carimba de devedor quem está em dia, que é o bug do `certidao_tcu`
     * de 2026-07-29 com o sinal invertido. E documento que não anuncia o tipo NÃO vira veredito:
     * fica INDETERMINADO, porque afirmar débito por omissão é pior que não responder.
     */
    private function status(string $texto): ?string
    {
        $corpo = mb_strtolower($texto);

        if (str_contains($corpo, 'efeito de negativa') || str_contains($corpo, 'efeitos de negativa')) {
            return 'Positiva com efeito de negativa';
        }

        foreach (['não possui débito', 'nao possui debito', 'não constam débitos', 'nada consta', 'inexistir débitos'] as $agulha) {
            if (str_contains($corpo, $this->semAcento($agulha)) || str_contains($this->semAcento($corpo), $this->semAcento($agulha))) {
                return 'Negativa';
            }
        }

        foreach (['possui débito', 'constam débitos', 'existem débitos', 'em aberto', 'dívida ativa'] as $agulha) {
            if (str_contains($this->semAcento($corpo), $this->semAcento($agulha))) {
                return 'Positiva';
            }
        }

        return preg_match('/certid[ãa]o\s+negativa/iu', $texto) === 1 ? 'Negativa' : null;
    }

    private function validadeDias(string $texto): ?int
    {
        $dias = $this->capturar($texto, '/Validade do documento:\s*(\d{1,4})\s*DIAS?/iu');

        return $dias !== null ? (int) $dias : null;
    }

    /** "Prefeitura Municipal de Piumhi, Quinta-feira, 27 de Agosto de 2026" → 27/08/2026. */
    private function emissao(string $texto): ?string
    {
        if (! preg_match('/(\d{1,2})\s+de\s+([A-Za-zçÇãÃéÉ]+)\s+de\s+(\d{4})/u', $texto, $m)) {
            return $this->capturar($texto, '/(\d{2}\/\d{2}\/\d{4})/');
        }

        $meses = [
            'janeiro' => '01', 'fevereiro' => '02', 'marco' => '03', 'abril' => '04',
            'maio' => '05', 'junho' => '06', 'julho' => '07', 'agosto' => '08',
            'setembro' => '09', 'outubro' => '10', 'novembro' => '11', 'dezembro' => '12',
        ];

        $mes = $meses[$this->semAcento(mb_strtolower($m[2]))] ?? null;

        return $mes !== null ? sprintf('%02d/%s/%s', (int) $m[1], $mes, $m[3]) : null;
    }

    /**
     * 🔴 **Os RÓTULOS saem antes dos VALORES, em bloco.** O gerador emite a coluna inteira de
     * rótulos ("Nome/Razão Social:", "CNPJ/CPF:", "Endereço:") e só então os conteúdos, então
     * casar "o que vem depois do rótulo do nome" devolve o rótulo seguinte — foi o que aconteceu
     * na primeira versão, que trouxe "INFORMAÇÔES DO CONTRIBUINTE" como razão social.
     *
     * O que ancora de verdade é o DOCUMENTO: o nome é o que está imediatamente antes dele.
     */
    private function contribuinte(string $texto): ?string
    {
        foreach ([
            '/CNPJ\/CPF:\s*(.+?)\s+(?:\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2}|\d{3}\.\d{3}\.\d{3}-\d{2})/u',
            '/([A-ZÁÉÍÓÚÂÊÔÃÕÇ][^:]{3,120}?)\s+(?:\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2}|\d{3}\.\d{3}\.\d{3}-\d{2})/u',
        ] as $padrao) {
            $achado = $this->capturar($texto, $padrao);

            if ($achado !== null && $achado !== '' && ! preg_match('/INFORMA|CONTRIBUINTE|CERTID/iu', $achado)) {
                return $achado;
            }
        }

        return null;
    }

    /**
     * O gerador QUEBRA a URL no meio ("…/web-cidadao- web/login?…") para caber na largura, e a
     * quebra vira espaço no texto extraído. Por isso a captura é por janela até o código de
     * autenticação, com os espaços removidos depois — regex "sem espaços" devolvia null.
     */
    private function urlValidacao(string $texto): ?string
    {
        if (! preg_match('/(https?:\/\/[\s\S]{0,200}?codigoAutenticacao=[A-Z0-9]+)/i', $texto, $m)) {
            return null;
        }

        return preg_replace('/\s+/', '', $m[1]) ?: null;
    }

    private function capturar(string $texto, string $padrao): ?string
    {
        return preg_match($padrao, $texto, $m) === 1 ? trim($m[1]) : null;
    }

    private function semAcento(string $texto): string
    {
        return strtr(mb_strtolower($texto), [
            'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'é' => 'e', 'ê' => 'e',
            'í' => 'i', 'ó' => 'o', 'õ' => 'o', 'ô' => 'o', 'ú' => 'u', 'ç' => 'c',
        ]);
    }
}
