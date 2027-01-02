<?php

namespace App\Support;

/**
 * Esfera do órgão que emite o dado — o eixo do filtro que fica ACIMA das categorias na vitrine de
 * consultas.
 *
 * Existe porque categoria e esfera respondem perguntas diferentes. A categoria diz "que assunto?"
 * (judicial, ambiental, integridade); a esfera diz **quem manda nisso**, que é como uma due
 * diligence é montada de verdade: regularidade fiscal federal, estadual e municipal são três
 * documentos independentes, emitidos por três órgãos, e faltar um é o furo mais comum de um
 * dossiê. Sem este recorte, quem queria "as certidões estaduais deste CNPJ" tinha de conhecer o
 * nome de cada fonte antes de conseguir achá-la.
 *
 * 🔴 O mapa (`config('advocacia.esferas')`) é EXPLÍCITO, nunca derivado do slug do provedor. A
 * SPU atende em `sefaz/spu/...` e é federal (Secretaria de Patrimônio da União): derivar por
 * prefixo a poria como estadual e o filtro mentiria para quem monta o dossiê.
 * `EsferaFonteCompletaTest` trava a cobertura — fonte nova sem esfera quebra o teste, não a tela.
 */
final class EsferaFonte
{
    public const FEDERAL = 'federal';

    public const ESTADUAL = 'estadual';

    public const MUNICIPAL = 'municipal';

    /**
     * Registro público delegado (protesto, matrícula de imóvel). Não é "governo municipal" nem
     * estadual: o cartório é serventia extrajudicial, e quem compra uma certidão de protesto não
     * está comprando um documento da prefeitura.
     */
    public const CARTORIO = 'cartorio';

    /** OFAC (Tesouro dos EUA), listas da ONU, vazamentos do ICIJ. Nenhum é governo brasileiro. */
    public const INTERNACIONAL = 'internacional';

    /** Bases agregadas por empresa privada, sem órgão público emissor. */
    public const PRIVADA = 'privada';

    /** Boa Vista, Serasa e Quod: empresas reguladas e conhecidas do cliente, com nome na tela. */
    public const BUREAU = 'bureau';

    /**
     * Ordem de exibição no filtro: as três esferas da federação primeiro, porque são o recorte que
     * o usuário procura; os dois buckets que não são governo brasileiro vêm depois.
     *
     * @var array<string, string>
     */
    public const LABELS = [
        self::FEDERAL => 'Federais',
        self::ESTADUAL => 'Estaduais',
        self::MUNICIPAL => 'Municipais',
        self::CARTORIO => 'Cartórios e registros',
        self::INTERNACIONAL => 'Internacionais',
        self::BUREAU => 'Bureaus de Crédito',
        self::PRIVADA => 'Bases privadas',
    ];

    /** Esfera da fonte, ou `null` quando a chave não está mapeada (fonte recém-criada). */
    public static function de(string $chave): ?string
    {
        $esfera = config('advocacia.esferas.'.$chave);

        return is_string($esfera) && isset(self::LABELS[$esfera]) ? $esfera : null;
    }

    /** Bases privadas e bureaus de crédito são internos: não entram em páginas ou documentação públicas. */
    public static function publicavel(string $chave): bool
    {
        return ! in_array(self::de($chave), [self::PRIVADA, self::BUREAU], true);
    }

    /** Rótulo humano, no plural — é assim que aparece no `<option>` e no chip do card. */
    public static function label(?string $esfera): ?string
    {
        return $esfera !== null ? (self::LABELS[$esfera] ?? null) : null;
    }

    /**
     * Rótulo no SINGULAR, para quando o texto fala de UMA fonte ("Certidão federal").
     * Só o adjetivo muda; `Cartórios e registros` não tem singular útil e vira `Cartório`.
     */
    public static function labelSingular(?string $esfera): ?string
    {
        return match ($esfera) {
            self::FEDERAL => 'Federal',
            self::ESTADUAL => 'Estadual',
            self::MUNICIPAL => 'Municipal',
            self::CARTORIO => 'Cartório',
            self::INTERNACIONAL => 'Internacional',
            self::BUREAU => 'Bureau de Crédito',
            self::PRIVADA => 'Base privada',
            default => null,
        };
    }

    /**
     * Opções do `<select>` do filtro, na ordem de `LABELS`.
     *
     * @return list<array{valor: string, label: string}>
     */
    public static function opcoes(): array
    {
        return array_map(
            static fn (string $valor, string $label) => ['valor' => $valor, 'label' => $label],
            array_keys(self::LABELS),
            array_values(self::LABELS),
        );
    }
}
