<?php

namespace App\Services\Consultas\Inbox;

use App\Services\Consultas\Pdf\TextoPdf;

/**
 * Leitura do PDF da certidão que chega por e-mail — as chaves que o e-mail não dá.
 *
 * 🔴 Existe para a distribuição ser AUTOMÁTICA. O PDF do CJF não traz CPF nem CNPJ (medido em
 * 2026-09-03 e reconferido em 2026-09-09 nos 19 da fila), mas traz três coisas que decidem sozinhas:
 *   - **código de validação** (`FO9V.XM2T.U705.610G.MV6G`) — âncora exata do documento. É o que prova
 *     que um e-mail é CÓPIA de certidão já entregue: o código está gravado no
 *     `consulta_resultados.resultado_dados` da consulta síncrona. Foi assim que se provou que as 19
 *     linhas paradas na quarentena eram todas duplicata, nenhuma pendência real;
 *   - **titular** (nome, nunca documento);
 *   - **classe** (cível/criminal), que desempata os dois pedidos do mesmo alvo — `certidao_trf` e
 *     `certidao_trf_criminal` são fontes distintas e chegam no MESMO assunto genérico.
 *
 * Sem dependência nova de propósito: `gzuncompress` é do core e `vendor/` vem da IMAGEM — pacote
 * novo em código de ingestão derruba a produção antes do rebuild (ver
 * [[feedback-dependencia-nova-quebra-prod]]). O extrator lê os streams `FlateDecode` e concatena os
 * literais de texto; não é um parser de PDF, e não precisa ser — o que se procura são padrões
 * ancorados (código, "contra:", "classes ...").
 *
 * Acentos: o CJF escreve o texto caractere a caractere com fonte embutida, então o que sai é a
 * palavra SEM acento (`CVEIS`, `certido`). Todo padrão aqui é tolerante a isso — nunca casar por
 * string acentuada.
 */
final class CertidaoPdf
{
    private string $texto;

    private function __construct(string $bytes)
    {
        $texto = self::extrair($bytes);

        // 🔴 **Vazio aqui não é "PDF sem texto": quase sempre é `Identity-H`.** O extrator abaixo lê
        // literais entre parênteses, e um PDF cujas fontes são `Type0` escreve cada caractere como
        // GLIFO de 2 bytes em string hexadecimal — nada entre parênteses, nada extraído. O sintoma é
        // mudo: quem consome recebe '' e devolve INDETERMINADO sobre uma certidão perfeitamente
        // legível. Foi o que as certidões do eproc do TJSP fizeram em 2026-09-18 (0 char nos três
        // PDFs reais) e o que o CJE do TJRJ já fazia. O caminho caro só roda quando o barato não
        // achou NADA, então nenhum PDF que hoje é lido muda de resultado.
        $this->texto = $texto !== '' ? $texto : trim((string) preg_replace('/\s+/u', ' ', TextoPdf::identityH($bytes)));
    }

    public static function de(string $bytes): self
    {
        return new self($bytes);
    }

    public function texto(): string
    {
        return $this->texto;
    }

    /** Código de validação da certidão (`XXXX.XXXX.XXXX.XXXX.XXXX`), ou '' se não achou. */
    public function codigoValidacao(): string
    {
        // Vem sempre na URL de conferência; o padrão solto também aparece no rodapé.
        if (preg_match('#validacao-certidao/([A-Z0-9]{4}(?:\.[A-Z0-9]{4}){3,4})#', $this->texto, $m)) {
            return $m[1];
        }

        return preg_match('/\b([A-Z0-9]{4}(?:\.[A-Z0-9]{4}){4})\b/', $this->texto, $m) ? $m[1] : '';
    }

    /**
     * Nome do titular, ou ''. Os dois layouts do CJF: "NÃO CONSTAM contra: NOME." (negativa) e
     * "CERTIFICAMOS NOME OU" (a variante sem a linha de veredito no corpo).
     */
    public function titular(): string
    {
        // Âncora = `OUa`, o começo da nota de pé ("a) A autenticidade..."), case-sensitive: o nome
        // é MAIÚSCULO, então um "OU" dentro dele (SOUZA, LOURDES) nunca é seguido de `a` minúsculo.
        // Sem essa âncora, `SOUZA` fecha o casamento no meio do nome ("JOSE S" + "OUZA").
        foreach (['/contra:\s*(.{3,90}?)\s*\.?\s*OUa/', '/CERTIFICAMOS\s*([A-Z][^,]{3,89}?)\s*\.?\s*OUa/'] as $padrao) {
            if (preg_match($padrao, $this->texto, $m)) {
                $nome = trim(preg_replace('/\s+/', ' ', $m[1]), " .\t");
                // O layout 1 casa também o miolo do texto legal quando não há nome; exige cara de nome.
                if ($nome !== '' && preg_match('/^[A-Z0-9]/', $nome) && ! str_contains($nome, ',')) {
                    return $nome;
                }
            }
        }

        return '';
    }

    /**
     * Classe da certidão: `civel`, `criminal` ou null quando o PDF não diz.
     *
     * null é resposta legítima e NÃO deve virar palpite: só desempata quem tem certeza. A grafia sai
     * sem acento do extrator (`classes CVEIS`).
     */
    public function classe(): ?string
    {
        return match (true) {
            (bool) preg_match('/classes\s+C[IÍ]?VEIS/i', $this->texto) => 'civel',
            (bool) preg_match('/classes\s+CRIMINAIS|\bCRIMINAL\b/i', $this->texto) => 'criminal',
            default => null,
        };
    }

    /**
     * Texto visível do PDF. Inflaciona os streams `FlateDecode` e concatena os literais entre
     * parênteses dos operadores de texto — na ordem em que aparecem, que é a ordem de leitura.
     */
    private static function extrair(string $bruto): string
    {
        if (! str_starts_with($bruto, '%PDF')) {
            return '';
        }

        $partes = [];
        $pos = 0;
        while (($ini = strpos($bruto, 'stream', $pos)) !== false) {
            $ini += 6;
            $ini += strspn(substr($bruto, $ini, 2), "\r\n");
            $fim = strpos($bruto, 'endstream', $ini);
            if ($fim === false) {
                break;
            }
            $pos = $fim + 9;

            $inflado = @gzuncompress(substr($bruto, $ini, $fim - $ini));

            // Stream que não é texto (fonte, imagem, XML de metadado) não interessa.
            //
            // 🔴 **`BT` é o crivo, e `Tj` sozinho não era.** O programa da fonte embutida é um
            // TrueType comprimido: ele infla, e os bytes dele contêm `Tj`/`TJ` e trechos entre
            // parênteses por acaso. Nas certidões do eproc do TJSP isso devolvia 1.747 bytes de
            // binário como se fossem o texto da certidão (medido em 2026-09-18) — e, pior que o
            // lixo em si, aquilo NÃO era vazio, então o desvio para o leitor `Identity-H` abaixo
            // nunca acontecia. Só o conteúdo de página abre bloco de texto com `BT`.
            if ($inflado === false
                || ! str_contains($inflado, 'BT')
                || (! str_contains($inflado, 'Tj') && ! str_contains($inflado, 'TJ'))) {
                continue;
            }

            if (preg_match_all('/\((?:\\\\.|[^\\\\()])*\)/s', $inflado, $m)) {
                $partes[] = implode('', array_map(
                    // Literal de PDF escapa parêntese e barra: desfaz, senão o texto sai com `\)`.
                    fn (string $s) => strtr(substr($s, 1, -1), ['\\(' => '(', '\\)' => ')', '\\\\' => '\\']),
                    $m[0],
                ));
            }
        }

        return trim((string) preg_replace('/\s+/', ' ', implode(' ', $partes)));
    }
}
