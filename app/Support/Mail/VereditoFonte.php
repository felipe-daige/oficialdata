<?php

namespace App\Support\Mail;

use App\Support\CertidaoBadge;
use App\Support\FonteSemVeredito;
use App\Support\NomeFonte;
use App\Support\RessalvaDeLeitura;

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

    /**
     * A linha com a marca de ressalva, quando o desfecho tem uma.
     *
     * "· ver ressalva" e não um ícone: sobrevive a cliente de e-mail em texto puro e a print, que é
     * como a linha circula depois — e diz o que fazer, em vez de só sinalizar.
     */
    public static function linhaComRessalva(string $chave, ?string $status): string
    {
        $linha = self::linha($chave, $status);

        // Espaço INSEPARÁVEL em "· ver ressalva": a coluna do nome da fonte é `nowrap` e empurra a
        // do veredito para uma quebra, que caía em "Negativa · ver / ressalva" (visto no render de
        // 2026-09-16). Assim quebra como "Negativa / · ver ressalva", e a marca não se parte.
        return RessalvaDeLeitura::paraDesfecho($chave, $status) === []
            ? $linha
            : $linha." ·\u{00A0}ver\u{00A0}ressalva";
    }

    /**
     * As ressalvas de um conjunto de desfechos, agrupadas por NOME da fonte e sem repetir fonte —
     * o mesmo alcance da cível do TJMG não se explica duas vezes num lote de seis alvos.
     *
     * @param  iterable<array{0: string, 1: ?string}>  $desfechos  [chave, status]
     * @return array<string, list<string>>
     */
    public static function ressalvas(iterable $desfechos): array
    {
        $porFonte = [];

        foreach ($desfechos as [$chave, $status]) {
            $frases = RessalvaDeLeitura::paraDesfecho((string) $chave, $status);

            if ($frases !== []) {
                $porFonte[NomeFonte::de((string) $chave)] = $frases;
            }
        }

        return $porFonte;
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
