<?php

namespace App\Support\Mail;

use App\Support\CertidaoBadge;
use App\Support\FonteSemVeredito;

/**
 * Como o desfecho de UMA fonte é escrito na ficha de um e-mail.
 *
 * 🔴 Fonte única entre os avisos de entrega (imediata e diferida): as duas mensagens falam do mesmo
 * resultado para o mesmo cliente, e divergir na leitura seria contar duas versões do mesmo fato.
 *
 * 🔴 `FonteSemVeredito` é a MESMA lista que a tela usa, e existe porque o `CertidaoBadge` inverte o
 * sinal nessas fontes: `status: "Positiva"` ali significa "encontrei", não "há dívida". Sem essa
 * guarda o e-mail carimbava *"Positiva (Irregular)"* sobre a ficha de contatos de um CPF — o achado
 * que o cliente pagou para receber, entregue como se fosse um problema dele.
 */
class VereditoFonte
{
    /**
     * O veredito da fonte — ou `null` quando ela não emite veredito nenhum.
     *
     * @return array{label: string, hex: string}|null
     */
    public static function badge(string $chave, ?string $status): ?array
    {
        if (FonteSemVeredito::inclui(trim($chave))) {
            return null;
        }

        return CertidaoBadge::classificar($status);
    }

    /**
     * O texto da linha: o status CRU é o que o órgão respondeu ("Negativa"); a leitura do badge é o
     * que ele SIGNIFICA ("Regular"). A leitura só entra quando ACRESCENTA — "Positiva (Irregular)"
     * desfaz a armadilha da palavra, porque certidão positiva é a RUIM e quem lê rápido lê
     * "positiva" como boa notícia. "Negativa (Regular)" em 162 linhas é só ruído, e ruído em toda
     * linha faz o olho pular justamente a que importa.
     */
    public static function linha(string $chave, ?string $status): string
    {
        $status = trim((string) $status);
        $leitura = self::badge($chave, $status !== '' ? $status : null)['label'] ?? null;

        if ($leitura === null) {
            return FonteSemVeredito::leitura($status) ?? ($status !== '' ? $status : 'Consultada');
        }

        $valor = $status !== '' ? $status : $leitura;

        if ($leitura === 'Irregular' && ! self::mesmaPalavra($valor, $leitura)) {
            $valor .= ' ('.$leitura.')';
        }

        return $valor;
    }

    /** "INDETERMINADO" e "Indeterminada" são a mesma palavra — repetir uma da outra não informa. */
    public static function mesmaPalavra(string $a, string $b): bool
    {
        $normalizar = static fn (string $t) => mb_substr(
            preg_replace('/[^a-z]/', '', mb_strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $t) ?: $t)) ?? '',
            0, 8,
        );

        return $normalizar($a) !== '' && $normalizar($a) === $normalizar($b);
    }
}
