<?php

namespace App\Support\Mapas;

/**
 * Endereço em UMA linha de texto → as partes que o geocodificador entende.
 *
 * Existe porque as duas origens de endereço do canvas falam formatos diferentes:
 *
 * | Origem | O que entrega |
 * |---|---|
 * | ficha da RFB (`FichaCadastralPublica::paraGrafo`) | as partes cruas, em `endereco_partes` |
 * | Fonte Investigativa (`/cpf3`) | só a linha montada, `R HAYEL BON FAKER, 2277 -  - JD S PEDRO, DOURADOS-MS 79810050` |
 *
 * 🔴 Sem as partes NÃO existe prévia: `PreviaLocalizacao::preparar()` recebe
 * `logradouro/numero/bairro/municipio/uf/cep`, e o nó que chega só com a linha nasce sem token —
 * ou seja, nunca pede imagem nenhuma. Era por isso que o card de "Endereço cadastral" mostrava a
 * fachada e os seis endereços da ficha investigativa, no mesmo quadro, mostravam texto.
 *
 * ⚠️ **Desmontar linha com regex erra**, e o docblock de `FichaCadastralPublica` avisa disso — por
 * isso quem TEM as partes continua passando as partes. Aqui o alvo é um formato só, fixo e medido
 * na origem (12 endereços de 2 fichas reais, 2026-08-26); o que não casar devolve `null` e o nó
 * volta a ser texto, exatamente como é hoje. Nada regride por endereço estranho.
 *
 * A segunda função é DEDUP: `R PONTA PORA, 615 -  - JD AMERICA, DOURADOS-MS 79824130` (ficha
 * investigativa) e `RUA PONTA PORA, 615, JARDIM AMERICA — DOURADOS/MS — 79824130` (RFB) são o
 * mesmo lugar, e viravam dois cards no quadro porque o id do nó é hash do TEXTO. `canonico()`
 * expande a abreviatura e devolve a mesma chave para os dois.
 */
class EnderecoTexto
{
    /**
     * Tipo de logradouro e de bairro, como a base agregada abrevia.
     *
     * Só o PRIMEIRO token é trocado: "R DA PAZ" vira "Rua da Paz", e uma rua chamada "R. R" não
     * existe. Expandir no meio do nome ("AV BR AV") quebraria nome próprio.
     */
    private const ABREVIATURAS = [
        'R' => 'Rua',
        'RUA' => 'Rua',
        'AV' => 'Avenida',
        'AVE' => 'Avenida',
        'AVN' => 'Avenida',
        'AVENIDA' => 'Avenida',
        'TV' => 'Travessa',
        'TRV' => 'Travessa',
        'AL' => 'Alameda',
        'PC' => 'Praça',
        'PCA' => 'Praça',
        'PRACA' => 'Praça',
        'ROD' => 'Rodovia',
        'EST' => 'Estrada',
        'ESTR' => 'Estrada',
        'LGO' => 'Largo',
        'LT' => 'Loteamento',
        'JD' => 'Jardim',
        'JRD' => 'Jardim',
        'VL' => 'Vila',
        'CH' => 'Chácara',
        'PQ' => 'Parque',
        'CJ' => 'Conjunto',
        'CJTO' => 'Conjunto',
        'RES' => 'Residencial',
        'DIST' => 'Distrito',
        'SIT' => 'Sítio',
        'FAZ' => 'Fazenda',
        'NSA' => 'Nossa',
        'SRA' => 'Senhora',
    ];

    /**
     * `LOGRADOURO, NÚMERO - COMPLEMENTO - BAIRRO, MUNICÍPIO-UF CEP`
     *
     * Número, complemento e bairro chegam vazios com frequência (`SIT SHIROTA BARREIRAO,  - KM 9 1
     * CORREIO INDAPOLIS - , INDAPOLIS-MS 79868000`), e vazio é parte válida — o que não pode é a
     * ausência derrubar a leitura do resto.
     *
     * @return array{logradouro:string, numero:string, complemento:string, bairro:string, municipio:string, uf:string, cep:string}|null
     */
    public static function partes(string $linha): ?array
    {
        $texto = trim((string) preg_replace('/\s+/u', ' ', $linha));

        if ($texto === '') {
            return null;
        }

        if (preg_match('/ [—·] /u', $texto)) {
            return self::partesDaLinhaFormatada($texto);
        }

        // Ancorar pela DIREITA: `-UF CEP` é o único trecho com forma garantida. Ler da esquerda
        // esbarraria em logradouro com vírgula e em complemento com hífen.
        if (! preg_match('/^(?<resto>.+),\s*(?<municipio>[^,]+?)\s*[-\/]\s*(?<uf>[A-Za-z]{2})\s*[,\s]\s*(?<cep>\d{5}-?\d{3})$/u', $texto, $m)) {
            return null;
        }

        $resto = trim($m['resto']);
        $numero = $complemento = $bairro = '';

        if (preg_match('/^(?<log>[^,]+),\s*(?<num>[^-]*)-(?<compl>.*)-(?<bairro>[^-]*)$/u', $resto, $p)) {
            // `compl` é ganancioso de propósito: o hífen que separa o bairro é o ÚLTIMO, e
            // complemento com hífen no meio ("KM 9 - RURAL") é comum na base rural.
            $logradouro = trim($p['log']);
            $numero = trim($p['num']);
            $complemento = trim($p['compl']);
            $bairro = trim($p['bairro']);
        } elseif (preg_match('/^(?<log>[^,]+),\s*(?<num>.+)$/u', $resto, $p)) {
            $logradouro = trim($p['log']);
            $numero = trim($p['num']);
        } else {
            $logradouro = $resto;
        }

        if ($logradouro === '') {
            return null;
        }

        return [
            'logradouro' => self::expandir($logradouro),
            // Só dígito e letra de apartamento: `numero` decide a ordem do geocodificador
            // (`Geocodificador::resolver`), e "S/N" ali faria o Google ser chamado à toa.
            'numero' => preg_match('/^\d/', $numero) === 1 ? $numero : '',
            // Complemento fica como a origem escreveu. Ele é designador, não nome próprio:
            // "BL B AP 22" capitulado vira "Bl B Ap 22", que lê pior — e, ao contrário do
            // logradouro, ninguém precisa reconhecê-lo de longe.
            'complemento' => $complemento,
            'bairro' => self::expandir($bairro),
            'municipio' => self::titulo(trim($m['municipio'])),
            'uf' => mb_strtoupper(trim($m['uf'])),
            'cep' => (string) preg_replace('/\D/', '', $m['cep']),
        ];
    }

    /**
     * As partes só para mostrar na tela. Entende também `RUA X, S/N - BAIRRO - CIDADE/UF - CEP 00000-000`.
     *
     * Fica fora de `partes()` de propósito: `canonico()` usa aquela leitura na identidade do endereço, e
     * mudar a identidade soltaria as marcações já feitas na ficha. Aqui o "S/N" também é preservado.
     *
     * @return array{logradouro:string, numero:string, complemento:string, bairro:string, municipio:string, uf:string, cep:string}|null
     */
    public static function partesDeLeitura(string $linha): ?array
    {
        if ($partes = self::partes($linha)) {
            return $partes;
        }

        $texto = trim((string) preg_replace('/\s+/u', ' ', $linha));
        if (preg_match('#^(?<resto>.+) - (?<municipio>[^/]+?)/(?<uf>[A-Za-z]{2}) - CEP:? ?(?<cep>\d{5}-?\d{3})$#iu', $texto, $m) !== 1) {
            return null;
        }

        // O hífen com espaços separa as partes: a primeira é a rua, a última é o bairro e o meio é o complemento.
        $blocos = array_values(array_filter(array_map('trim', explode(' - ', $m['resto'])), fn ($b) => $b !== ''));
        $rua = array_shift($blocos) ?? '';
        $bairro = $blocos !== [] ? (string) array_pop($blocos) : '';
        $numero = '';
        if (preg_match('#^(?<rua>.+?),\s*(?<numero>\d[^,]*|S/?N)(?:,\s*(?<resto>.+))?$#iu', $rua, $p) === 1) {
            $rua = $p['rua'];
            $numero = preg_match('/^\d/', $p['numero']) === 1 ? trim($p['numero']) : 'S/N';
            if (($p['resto'] ?? '') !== '') {
                array_unshift($blocos, $p['resto']);
            }
        }

        return $rua === '' ? null : [
            'logradouro' => self::expandir($rua),
            'numero' => $numero,
            'complemento' => implode(', ', $blocos),
            'bairro' => self::expandir($bairro),
            'municipio' => self::titulo($m['municipio']),
            'uf' => mb_strtoupper($m['uf']),
            'cep' => (string) preg_replace('/\D/', '', $m['cep']),
        ];
    }

    /**
     * A volta de `formatar()`: `Logradouro, nº, compl, bairro — Município/UF — CEP`.
     *
     * É o formato que a RFB já escreve nos cards, e ele precisa ser lido de volta por UM motivo:
     * `canonico()` é quem faz o endereço da ficha da Receita e o da ficha investigativa virarem o
     * mesmo nó. Sem esta volta, a fusão só valeria para um dos dois lados.
     *
     * @return array{logradouro:string, numero:string, complemento:string, bairro:string, municipio:string, uf:string, cep:string}|null
     */
    private static function partesDaLinhaFormatada(string $texto): ?array
    {
        $blocos = array_map('trim', preg_split('/ [—·] /u', $texto));
        $campos = array_map('trim', explode(',', array_shift($blocos) ?? ''));
        $logradouro = array_shift($campos) ?? '';

        if ($logradouro === '') {
            return null;
        }

        $cep = '';
        $municipio = '';
        $uf = '';

        foreach ($blocos as $bloco) {
            if (preg_match('/^\d{5}-?\d{3}$/', $bloco) === 1) {
                $cep = (string) preg_replace('/\D/', '', $bloco);

                continue;
            }

            if (preg_match('#^(?<municipio>.+)/(?<uf>[A-Za-z]{2})$#u', $bloco, $m) === 1) {
                $municipio = trim($m['municipio']);
                $uf = mb_strtoupper($m['uf']);
            }
        }

        // O primeiro campo depois do logradouro é o número quando começa por dígito; o último é o
        // bairro. O que sobra no meio é complemento — a mesma leitura que `formatar()` escreve.
        $numero = ($campos !== [] && preg_match('/^\d/', $campos[0]) === 1) ? array_shift($campos) : '';
        $bairro = $campos !== [] ? (string) array_pop($campos) : '';

        return [
            'logradouro' => self::expandir($logradouro),
            'numero' => $numero,
            'complemento' => implode(', ', $campos),
            'bairro' => self::expandir($bairro),
            'municipio' => self::titulo($municipio),
            'uf' => $uf,
            'cep' => $cep,
        ];
    }

    /**
     * A linha legível, no MESMO formato que `FichaCadastralPublica::endereco()` monta para a RFB.
     *
     * Duas origens escrevendo o mesmo lugar de dois jeitos é o que fazia o quadro parecer ter dois
     * endereços onde há um.
     */
    public static function formatar(array $partes): string
    {
        $linha = implode(', ', array_filter([
            $partes['logradouro'] ?? null,
            $partes['numero'] ?? null,
            $partes['complemento'] ?? null,
            $partes['bairro'] ?? null,
        ], fn ($valor) => is_string($valor) && trim($valor) !== ''));

        $cidade = implode('/', array_filter([
            $partes['municipio'] ?? null,
            $partes['uf'] ?? null,
        ], fn ($valor) => is_string($valor) && trim($valor) !== ''));

        return implode(' · ', array_filter([$linha, $cidade, $partes['cep'] ?? null]));
    }

    /**
     * Chave de identidade do lugar: é ela que faz o nó da RFB e o da ficha investigativa serem UM.
     *
     * CEP + número + núcleo do logradouro. Sem acento, sem abreviatura e sem pontuação — as três
     * coisas em que as duas origens divergem escrevendo o mesmo endereço.
     *
     * @param  array<string,mixed>|string  $endereco
     */
    public static function canonico(array|string $endereco): ?string
    {
        $partes = is_string($endereco) ? self::partes($endereco) : $endereco;

        if (! is_array($partes)) {
            return null;
        }

        $logradouro = self::esqueleto(trim(implode(' ', array_filter([
            $partes['tipo_logradouro'] ?? null,
            $partes['logradouro'] ?? null,
        ], fn ($v) => is_string($v) && trim($v) !== ''))));

        $cep = (string) preg_replace('/\D/', '', (string) ($partes['cep'] ?? ''));
        $numero = (string) preg_replace('/\D/', '', (string) ($partes['numero'] ?? ''));

        if ($logradouro === '' && $cep === '') {
            return null;
        }

        // Município entra só quando não há CEP: sem ele, "RUA DAS FLORES 100" existe em toda
        // cidade do país e fundir os dois seria pior do que duplicar.
        $municipio = $cep === ''
            ? self::esqueleto((string) ($partes['municipio'] ?? '')).'|'.mb_strtoupper((string) ($partes['uf'] ?? ''))
            : '';

        return implode('|', [$cep, $numero, $logradouro, $municipio]);
    }

    /** Primeiro token abreviado vira palavra inteira; o resto vira Capitulado. */
    private static function expandir(string $texto): string
    {
        $texto = trim($texto);

        if ($texto === '') {
            return '';
        }

        $tokens = preg_split('/\s+/u', $texto) ?: [];
        $primeiro = mb_strtoupper(rtrim($tokens[0], '.'));

        if (isset(self::ABREVIATURAS[$primeiro])) {
            $tokens[0] = self::ABREVIATURAS[$primeiro];

            return self::titulo(implode(' ', $tokens), 1);
        }

        return self::titulo(implode(' ', $tokens));
    }

    /** Caixa de título com as preposições em minúsculo — a base agregada entrega tudo em caixa alta. */
    private static function titulo(string $texto, int $aPartirDe = 0): string
    {
        $tokens = preg_split('/\s+/u', trim($texto)) ?: [];
        $minusculas = ['DA', 'DE', 'DI', 'DO', 'DAS', 'DOS', 'E', 'D'];

        foreach ($tokens as $i => $token) {
            if ($i < $aPartirDe) {
                continue;
            }

            $alto = mb_strtoupper($token);

            // Sigla de 2 letras (KM, SP) e número com letra (5630A) ficam como estão.
            if (in_array($alto, $minusculas, true) && $i > 0) {
                $tokens[$i] = mb_strtolower($token);

                continue;
            }

            $tokens[$i] = preg_match('/\d/', $token) === 1
                ? $alto
                : mb_convert_case($token, MB_CASE_TITLE, 'UTF-8');
        }

        return implode(' ', $tokens);
    }

    /** Só as letras e os dígitos, sem acento, com a abreviatura já resolvida. */
    private static function esqueleto(string $texto): string
    {
        $expandido = self::expandir($texto);
        $semAcento = (string) preg_replace(
            '/[^A-Z0-9]/',
            '',
            mb_strtoupper((string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $expandido)),
        );

        return $semAcento;
    }
}
