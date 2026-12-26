<?php

namespace App\Support;

/**
 * Texto que a origem GRITOU — caixa alta de sistema legado — devolvido em forma de gente.
 *
 * ## Por que isto existe
 *
 * Origem pública brasileira escreve em caixa alta e sem acento porque o cadastro nasceu num
 * terminal de largura fixa. A CGU manda `MINISTERIO PUBLICO DA UNIAO` e `BANCO DO NORDESTE DO
 * BRASIL S.A.`; a mesma tela recebe `Ministério do Meio Ambiente e Mudança do Clima` já correto do
 * campo vizinho. Sem um lugar só, cada fonte inventa o seu `ucwords()` — foi assim que o regime
 * tributário saiu `Isento Do Irpj` (preposição em maiúscula e sigla destruída, `5fee6948`).
 *
 * ## As três regras
 *
 * 1. **Só age em texto GRITADO.** Se já houver uma letra minúscula, o valor passa intacto. É o que
 *    torna seguro aplicar isto em campo compartilhado por dezenas de fontes: quem já vem bem
 *    escrito nunca é reprocessado, e a função é idempotente por construção.
 * 2. **Acento só por dicionário MEDIDO.** `uniao` → União porque "união" tem uma grafia só em
 *    português. `MAZAGAO`, `CAMAIPI` e `PIQUIAZAL` ficam como vieram: são nomes próprios, e chutar
 *    acento neles é inventar dado num produto de compliance. Mesma regra do desconhecido do
 *    {@see Parentesco}.
 * 3. **Sigla e sufixo societário não viram Nome.** `S.A.`, `LTDA`, `EIRELI`, `TCU`, `CGU` seguem em
 *    caixa alta; `de/do/da/e/em` ficam minúsculos no MEIO da frase e maiúsculos quando abrem.
 *
 * Não normaliza NADA na gravação: o `resultado_dados` guarda o que a origem disse, e isto roda na
 * LEITURA. Assim consulta já paga se conserta sozinha, sem regravar registro comprado — a mesma
 * decisão do `grau_parentesco` no `ResultadoDetalhePresenter`.
 */
final class TextoOficial
{
    /** Ligações que ficam minúsculas no MEIO da frase. */
    private const LIGACOES = [
        'de', 'do', 'da', 'dos', 'das', 'e', 'em', 'no', 'na', 'nos', 'nas',
        'a', 'o', 'as', 'os', 'ao', 'aos', 'à', 'às', 'com', 'para', 'por', 'sob', 'sobre',
    ];

    /**
     * Fica em CAIXA ALTA sempre: sufixo societário, sigla de órgão e sigla legal vistas nos campos
     * da CGU, do TCE-SP e do CEIS/CNEP. Chave comparada sem pontuação.
     */
    private const SIGLAS = [
        // Forma societária
        'SA', 'ME', 'EPP', 'EIRELI', 'LTDA', 'MEI', 'CIA', 'SS', 'SPE',
        // Órgão e ente
        'CGU', 'TCU', 'AGU', 'MPU', 'MPF', 'STF', 'STJ', 'TST', 'TRF', 'INCRA', 'IBAMA',
        'FUNAI', 'ANVISA', 'ANEEL', 'ANATEL', 'ANTT', 'ANAC', 'INSS', 'FNDE', 'FNMA', 'CNPQ',
        'CAPES', 'IBGE', 'INEP', 'DNIT', 'SUDAM', 'SUDENE', 'EMBRAPA', 'FIOCRUZ', 'BNDES',
        'CEF', 'BB', 'BNB', 'SEBRAE', 'SESI', 'SENAI', 'SESC', 'SENAC', 'UFMG', 'USP', 'UNB',
        // Documento e norma
        'CNPJ', 'CPF', 'CEP', 'UF', 'CV', 'TCE', 'PGE', 'PGFN', 'RFB', 'SEFAZ', 'DF', 'SR',
        // Tributo — vieram do `CadastroFonte::humanizarRegime`, que delegou para cá em 2026-09-04.
        // São as siglas MEDIDAS no campo `forma_de_tributacao` da RFB; `ucwords` as destruía
        // ("IRPJ" → "Irpj", commit `5fee6948`).
        'IRPJ', 'CSLL', 'IRRF', 'PIS', 'COFINS', 'ICMS', 'IPI', 'ISS', 'INSS', 'FGTS',
    ];

    /**
     * Acento restituído por DICIONÁRIO, nunca por heurística. Só substantivo comum de nome
     * institucional — palavra que em português tem uma grafia acentuada só. Nome próprio (cidade,
     * rio, assentamento) fica de fora de propósito: ver a regra 2 do docblock da classe.
     *
     * @var array<string, string>
     */
    private const ACENTOS = [
        'ministerio' => 'ministério', 'publico' => 'público', 'publica' => 'pública',
        'uniao' => 'união', 'servico' => 'serviço', 'servicos' => 'serviços',
        'saude' => 'saúde', 'educacao' => 'educação', 'municipio' => 'município',
        'orgao' => 'órgão', 'orgaos' => 'órgãos', 'ciencia' => 'ciência',
        'tecnologia' => 'tecnologia', 'industria' => 'indústria', 'comercio' => 'comércio',
        'agencia' => 'agência', 'fundacao' => 'fundação', 'associacao' => 'associação',
        'instituicao' => 'instituição', 'administracao' => 'administração',
        'gestao' => 'gestão', 'producao' => 'produção', 'distribuicao' => 'distribuição',
        'construcao' => 'construção', 'participacoes' => 'participações',
        'financas' => 'finanças', 'justica' => 'justiça', 'seguranca' => 'segurança',
        'previdencia' => 'previdência', 'assistencia' => 'assistência',
        'integracao' => 'integração', 'comunicacao' => 'comunicação',
        'comunicacoes' => 'comunicações', 'informacao' => 'informação',
        'agropecuaria' => 'agropecuária', 'agricola' => 'agrícola', 'hidrico' => 'hídrico',
        'hidricos' => 'hídricos', 'energetica' => 'energética', 'eletrica' => 'elétrica',
        'economia' => 'economia', 'economico' => 'econômico', 'economica' => 'econômica',
        'juridica' => 'jurídica', 'juridico' => 'jurídico', 'tecnica' => 'técnica',
        'tecnico' => 'técnico', 'basica' => 'básica', 'basico' => 'básico',
        'exercito' => 'exército', 'aeronautica' => 'aeronáutica', 'policia' => 'polícia',
        'patrimonio' => 'patrimônio', 'territorio' => 'território', 'regiao' => 'região',
        'inclusao' => 'inclusão', 'habitacao' => 'habitação', 'reabilitacao' => 'reabilitação',
        'protecao' => 'proteção', 'preservacao' => 'preservação', 'conservacao' => 'conservação',
        'pesquisa' => 'pesquisa', 'inovacao' => 'inovação', 'capacitacao' => 'capacitação',
        'solidaria' => 'solidária', 'familiar' => 'familiar', 'agrario' => 'agrário',
        'agraria' => 'agrária', 'ambiental' => 'ambiental', 'nacional' => 'nacional',
        'recuperacao' => 'recuperação', 'liquidacao' => 'liquidação', 'judicial' => 'judicial',
        'extrajudicial' => 'extrajudicial', 'sociedade' => 'sociedade', 'anonima' => 'anônima',
        'imoveis' => 'imóveis', 'imobiliaria' => 'imobiliária', 'imobiliarios' => 'imobiliários',
        'quimica' => 'química', 'quimicos' => 'químicos', 'logistica' => 'logística',
        'sanitaria' => 'sanitária', 'veterinaria' => 'veterinária', 'farmaceutica' => 'farmacêutica',
        'eletronica' => 'eletrônica', 'mecanica' => 'mecânica', 'automoveis' => 'automóveis',
        'combustiveis' => 'combustíveis', 'oleo' => 'óleo', 'agua' => 'água',
        'gestora' => 'gestora', 'holding' => 'holding', 'comercial' => 'comercial',
    ];

    /** Preserva a grafia da razão social. Sem documento ou tipo, vale a regra anterior. */
    public static function nomeEntidade(?string $bruto, ?string $documentoOuTipo = null): ?string
    {
        $tipo = strtoupper(trim((string) $documentoOuTipo));
        if (in_array($tipo, ['PJ', 'CNPJ', 'RAZAO_SOCIAL'], true) || str_starts_with($tipo, 'PJ_')
            || (! str_starts_with($tipo, 'PF_') && Documento::ehCnpj($tipo))) {
            return self::transcricao($bruto);
        }
        if (in_array($tipo, ['PF', 'CPF'], true) || str_starts_with($tipo, 'PF_') || Documento::ehCpf($tipo)) {
            return self::nomePessoa($bruto);
        }

        return self::nomeProprio($bruto);
    }

    /**
     * Nome de gente, empresa ou órgão. Devolve `null` para vazio — nunca `''`, que o presenter
     * imprimiria como rótulo órfão.
     */
    public static function nomeProprio(?string $bruto): ?string
    {
        $texto = trim(preg_replace('/\s+/u', ' ', (string) $bruto) ?? '');

        if ($texto === '' || ! self::gritado($texto)) {
            return $texto === '' ? null : $texto;
        }

        // O separador tem de sobreviver: `NOVONOR S.A - EM RECUPERACAO JUDICIAL; OEC S.A.` é uma
        // lista, e `A - EM` no meio de uma delas não é uma ligação.
        $palavras = explode(' ', $texto);

        return implode(' ', array_map(
            fn (string $p, int $i) => self::palavra($p, $i, $palavras),
            $palavras,
            array_keys($palavras),
        ));
    }

    /**
     * Nome de GENTE digitado pela própria pessoa, normalizado para exibição: `isaac da silva` e
     * `ISAAC DA SILVA` saem os dois como `Isaac da Silva`.
     *
     * ## Por que não é o {@see nomeProprio}
     *
     * Aquele só age em texto GRITADO — por construção, para ser seguro em campo alimentado por
     * dezenas de origens públicas, onde reprocessar quem já veio bem escrito é que seria o erro.
     * Quem digita o próprio nome no cadastro escreve em caixa baixa, e aquele portão deixa passar
     * intacto: era por isso que a abordagem saía "Olá, isaac!".
     *
     * ## E por que não reusa o pipeline inteiro
     *
     * `nomeProprio()` aplica sigla e UF, que servem a razão social e endereço: `SA` vira `S.A.` e
     * `BA` vira `BA`. Em nome de pessoa isso é dano — alguém chamado Sá ou com sobrenome de duas
     * letras viraria sigla. Aqui só a regra que vale para gente: cada palavra capitalizada, e as
     * ligações (`de`, `da`, `dos`, `e`…) minúsculas no meio, reusando a MESMA lista, que é a razão
     * de esta classe existir — sem um lugar só, cada tela inventa o seu `ucwords()`.
     *
     * Roda na LEITURA. Não regrava o cadastro: o que a pessoa digitou continua no banco, e
     * cadastro antigo se conserta sozinho na tela.
     */
    public static function nomePessoa(?string $bruto): ?string
    {
        $texto = trim(preg_replace('/\s+/u', ' ', (string) $bruto) ?? '');

        if ($texto === '') {
            return null;
        }

        $palavras = explode(' ', $texto);

        return implode(' ', array_map(function (string $p, int $i) {
            $minuscula = mb_strtolower($p);

            // Ligação é minúscula só no MEIO: "Silva E Souza" está errado, "E Silva" abrindo o
            // nome não existe, mas se vier, capitaliza — a posição 0 nunca é ligação de verdade.
            if ($i > 0 && in_array($minuscula, self::LIGACOES, true)) {
                return $minuscula;
            }

            // Hífen capitaliza dos dois lados: `ana-maria` vira `Ana-Maria`.
            return implode('-', array_map(
                fn (string $parte) => self::capitalizar($parte),
                explode('-', $minuscula),
            ));
        }, $palavras, array_keys($palavras)));
    }

    /**
     * Nome sem as aspas que a origem pôs EM VOLTA dele. A Receita publica algumas razões sociais
     * assim (`'' SISTAL - ALIMENTACAO DE COLETIVIDADE LTDA.''`, medido em 2026-10-19), e a ficha
     * copiava o texto cru. Devolve `null` para vazio.
     */
    public static function semAspasDeBorda(?string $bruto): ?string
    {
        $texto = trim(preg_replace('/\s+/u', ' ', (string) $bruto) ?? '');

        // Só o par que ENVOLVE o nome inteiro sai. Apóstrofo interno (D'AVILA) é grafia, e aspa
        // no miolo (`"ABC" COMERCIO`) marca uma parte do nome — tirar só a da ponta a quebraria.
        if (preg_match('/^[\'"“”‘’`]+\s*(.*?)\s*[\'"“”‘’`]+$/u', $texto, $m)
            && ! preg_match('/["“”]|\'\'/u', $m[1])) {
            $texto = $m[1];
        }

        return trim($texto, " '\"“”‘’`") === '' ? null : $texto;
    }

    /**
     * Frase corrida (motivo, situação, descrição curta): primeira letra maiúscula, resto minúsculo,
     * siglas preservadas. `NAO APRESENTACAO DE DOCUMENTACAO COMPLEMENTAR` sem dicionário sairia
     * "Nao apresentacao..." — por isso o dicionário de acentos vale aqui também.
     */
    public static function sentenca(?string $bruto): ?string
    {
        $texto = trim(preg_replace('/\s+/u', ' ', (string) $bruto) ?? '');

        if ($texto === '' || ! self::gritado($texto)) {
            return $texto === '' ? null : $texto;
        }

        $palavras = explode(' ', $texto);
        $saida = array_map(fn (string $p) => self::ehSigla($p) ? $p : self::acentuar(mb_strtolower($p)), $palavras);
        $saida[0] = self::ehSigla($saida[0]) ? $saida[0] : self::capitalizar($saida[0]);

        return implode(' ', $saida);
    }

    /**
     * Texto LONGO da origem (objeto de convênio, fundamentação legal): só colapsa espaço repetido
     * e apara as pontas. A grafia NÃO é tocada — é transcrição de registro público, com quebra de
     * linha de campo de largura fixa dentro (`RELEVAN-TES`, `PANCADADO CAMAIPI`) que não tem
     * original recuperável. Reescrever seria editorializar o que um órgão federal publicou.
     */
    public static function transcricao(?string $bruto): ?string
    {
        $texto = trim(preg_replace('/\s+/u', ' ', (string) $bruto) ?? '');

        return $texto === '' ? null : $texto;
    }

    /** O texto foi GRITADO pela origem? Uma minúscula em qualquer lugar já responde que não. */
    public static function gritado(string $texto): bool
    {
        return preg_match('/\p{Lu}/u', $texto) === 1 && preg_match('/\p{Ll}/u', $texto) !== 1;
    }

    /** @param list<string> $palavras a frase inteira — a posição decide UF e abertura de oração */
    private static function palavra(string $p, int $i, array $palavras): string
    {
        if (self::ehSigla($p) || self::ehUf($p, $i, count($palavras), $palavras)) {
            return mb_strtoupper($p);
        }

        $minuscula = mb_strtolower($p);

        // A ligação só é minúscula no MEIO de uma oração. Depois de travessão ou ponto-e-vírgula
        // começa outra: `NOVONOR S.A - EM RECUPERAÇÃO` é "- Em Recuperação", não "- em".
        if (! self::abreOracao($i, $palavras) && in_array($minuscula, self::LIGACOES, true)) {
            return $minuscula;
        }

        // Composto com hífen capitaliza dos DOIS lados: `CONTROLADORIA-GERAL` vira
        // "Controladoria-Geral", não "Controladoria-geral".
        return implode('-', array_map(
            fn (string $parte) => self::capitalizar(self::acentuar($parte)),
            explode('-', $minuscula),
        ));
    }

    /** @param list<string> $palavras */
    private static function abreOracao(int $i, array $palavras): bool
    {
        if ($i === 0) {
            return true;
        }

        $anterior = trim($palavras[$i - 1]);

        return $anterior === '-' || $anterior === '–' || str_ends_with($anterior, ';') || str_ends_with($anterior, ':');
    }

    /**
     * As 27 UFs. NÃO entram em `SIGLAS`: `SE` (Sergipe) e `PA` (Pará) colidem com palavra comum, e
     * uma lista solta transformaria qualquer `SE` do meio de uma razão social em sigla. Só valem
     * na posição em que UF de fato aparece — ver `ehUf()`.
     */
    private const UFS = [
        'AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA',
        'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO',
    ];

    /** UF só é UF no FIM do nome ou logo depois de um travessão — o padrão "Cidade - PR". */
    private static function ehUf(string $p, int $i, int $total, array $palavras): bool
    {
        if (! in_array(mb_strtoupper($p), self::UFS, true)) {
            return false;
        }

        return $i === $total - 1 || ($i > 0 && trim($palavras[$i - 1]) === '-');
    }

    /** Sigla ou sufixo societário, comparado sem pontuação (`S.A.` e `S/A` caem em `SA`). */
    private static function ehSigla(string $p): bool
    {
        $nu = preg_replace('/[^\p{L}\p{N}]/u', '', $p) ?? '';

        return $nu !== '' && in_array(mb_strtoupper($nu), self::SIGLAS, true);
    }

    /** Acento por dicionário. Palavra fora do mapa passa INTACTA — ver a regra 2. */
    private static function acentuar(string $minuscula): string
    {
        return self::ACENTOS[$minuscula] ?? $minuscula;
    }

    /** Maiúscula só na 1ª letra, preservando o que vier depois (`d'ávila`, `são-carlos`). */
    private static function capitalizar(string $p): string
    {
        return $p === '' ? $p : mb_strtoupper(mb_substr($p, 0, 1)).mb_substr($p, 1);
    }
}
