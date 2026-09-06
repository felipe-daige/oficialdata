<?php

namespace App\Services\Consultas\Cndt;

use App\Services\Consultas\Dto\CndtClasse;

/**
 * Lê o PDF que o TST devolve e diz a que CLASSE a certidão pertence.
 *
 * 🔴 **Só o veredito sai daqui.** Não é extrator de PDF genérico: colhe os literais dos operadores
 * de texto e casa as três frases legais. Se nada casar, devolve `null` — e o provider trata como
 * `fatal`, nunca "negativa" por omissão. Certidão que não sabemos ler é certidão que não vale.
 *
 * Portado do `textoDoPdf`/`classePeloTexto` do contêiner (`docker/rpa/src/cndt/emissao.js`), que
 * saiu de cena quando a origem virou API JSON e o navegador deixou de ser necessário.
 *
 * Duas armadilhas medidas no PDF real de 2026-09-05 (BANCO DO BRASIL, `74662334/2026`):
 *
 *  1. 🔴 **O texto sai em BYTE ÚNICO (WinAnsi), não UTF-8.** `CERTIDÃO` chega como `CERTID\xC3O`,
 *     que não é UTF-8 válido: comparar direto contra a frase acentuada NÃO casa, e o texto ainda
 *     estoura um `json_encode` do `resultado_dados` (jsonb) mais adiante. Converter é obrigatório,
 *     não cosmético.
 *  2. 🔴 **A frase é "COM EFEITO DE NEGATIVA", no SINGULAR**, e vem quebrada da linha do título.
 *     O contrato antigo registrava "COM EFEITOS DE NEGATIVA" (plural, com um "EM NOME DO(A)" no
 *     meio) — grafia que não existe no documento. Com o plural, a busca falhava, a execução caía
 *     no ramo "CERTIDÃO POSITIVA DE DÉBITOS TRABALHISTAS" e uma empresa REGULAR (débito garantido
 *     ou com exigibilidade suspensa) era acusada de "consta". Ambas as grafias ficam aceitas: a
 *     singular é a medida, a plural é barata de manter e cobre a volta atrás da origem.
 */
class CndtPdf
{
    /** Streams a inflar por PDF. Teto de sanidade: certidão positiva tem centenas de processos. */
    private const MAX_STREAMS = 400;

    /** Teto do texto guardado. O suficiente para o título, o número e a identificação do alvo. */
    private const MAX_TEXTO = 20000;

    /**
     * 🔴 A ORDEM É O CONTRATO, não estilo: "COM EFEITO DE NEGATIVA" tem de ser testada ANTES de
     * "CERTIDÃO POSITIVA DE DÉBITOS TRABALHISTAS", porque o título da regular CONTÉM o da irregular
     * inteiro. Invertendo, toda positiva-com-efeito-de-negativa é lida como positiva pura.
     *
     * @var list<array{0: CndtClasse, 1: list<string>}>
     */
    private const FRASES = [
        [CndtClasse::POSITIVA_COM_EFEITO_NEGATIVA, ['COM EFEITO DE NEGATIVA', 'COM EFEITOS DE NEGATIVA']],
        [CndtClasse::NEGATIVA, ['CERTIDÃO NEGATIVA']],
        [CndtClasse::POSITIVA, ['CERTIDÃO POSITIVA DE DÉBITOS TRABALHISTAS']],
    ];

    /** A que classe o PDF pertence. `null` = o texto não permite concluir — quem chama trata como falha. */
    public function classe(string $texto): ?CndtClasse
    {
        foreach (self::FRASES as [$classe, $frases]) {
            foreach ($frases as $frase) {
                if (mb_stripos($texto, $frase) !== false) {
                    return $classe;
                }
            }
        }

        return null;
    }

    /**
     * Texto legível do PDF, já em UTF-8.
     *
     * O conteúdo da CNDT vive em streams `FlateDecode`; o brasão é um JPEG num stream que NÃO
     * infla e cujo binário está cheio de `(...)` de ruído. Por isso só os streams inflados entram
     * quando existe algum, e o cru fica de fallback para o caso de o TST parar de comprimir.
     *
     * As duas junções existem porque a origem quebra a frase entre operadores: `join(' ')` recompõe
     * "CERTIDÃO POSITIVA … COM EFEITO DE NEGATIVA" e "Certidão nº: 74662334/2026"; `join('')` pega
     * o que foi partido sem espaço entre os operadores.
     */
    public function texto(string $pdf): string
    {
        if ($pdf === '') {
            return '';
        }

        $inflados = [];

        if (preg_match_all('~stream\r?\n(.*?)endstream~s', $pdf, $m) > 0) {
            foreach (array_slice($m[1], 0, self::MAX_STREAMS) as $stream) {
                // O `@` é deliberado: stream não-inflável (imagem, fonte) é o caso NORMAL, e deixar
                // o warning subir encheria o log a cada certidão entregue.
                $texto = @gzuncompress(trim($stream, "\r\n"));

                if (is_string($texto) && $texto !== '') {
                    $inflados[] = $texto;
                }
            }
        }

        $literais = [];

        foreach ($inflados !== [] ? $inflados : [$pdf] as $fonte) {
            if (preg_match_all('/\((?:\\\\.|[^()\\\\])*\)/', $fonte, $achados) > 0) {
                foreach ($achados[0] as $literal) {
                    $literais[] = preg_replace('/\\\\([()\\\\])/', '$1', substr($literal, 1, -1));
                }
            }
        }

        $bruto = implode(' ', $literais).' '.implode('', $literais);

        return mb_substr(trim((string) preg_replace('/\s+/', ' ', $this->paraUtf8($bruto))), 0, self::MAX_TEXTO);
    }

    /**
     * Bytes do PDF (WinAnsi/Latin-1) para UTF-8.
     *
     * ⚠️ Só converte o que NÃO é UTF-8 válido. Reconverter texto já correto transforma cada
     * acento em mojibake (`Ã§`), e a frase deixa de casar do mesmo jeito — só que ao contrário.
     */
    private function paraUtf8(string $bruto): string
    {
        return mb_check_encoding($bruto, 'UTF-8')
            ? $bruto
            : (string) mb_convert_encoding($bruto, 'UTF-8', 'Windows-1252');
    }
}
