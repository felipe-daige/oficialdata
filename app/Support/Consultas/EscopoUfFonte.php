<?php

namespace App\Support\Consultas;

use App\Support\Uf;

/**
 * Em que estados uma fonte ENTREGA — a pergunta que decide se vale oferecê-la para um alvo.
 *
 * Existe porque a resposta mora em três lugares diferentes e nenhum deles sozinho cobre o
 * catálogo: a declaração comercial (`uf_escopo` no catálogo, 121 fontes), o mapa que a própria
 * fonte publica (`CoberturaUf`, que resolve revenda por plano e processual por segmento CNJ) e a
 * ausência das duas, que é o caso da fonte NACIONAL ou da que recebe a UF como parâmetro.
 *
 * 🔴 `null` significa "sem recorte por estado" — nacional ou parametrizada — e nunca "não sei".
 * Fonte que atende as 27 também devolve `null`: ela não restringe nada, e tratá-la como estadual
 * faria o filtro esconder o SINTEGRA de quem pediu um estado.
 */
final class EscopoUfFonte
{
    /**
     * UFs atendidas, ou `null` quando a fonte não tem recorte por estado.
     *
     * `$declarado` é o `uf_escopo` que o chamador já tem em mãos (o catálogo do assistente passa a
     * linha da fonte): respeitado antes da config, para o teste poder montar catálogo de mentira
     * sem publicar fonte nova.
     *
     * @return list<string>|null
     */
    public static function ufsDe(string $chave, mixed $declarado = null): ?array
    {
        $ufs = self::normalizar((array) ($declarado ?? config("advocacia.catalogo_fontes.{$chave}.uf_escopo", [])));
        if ($ufs === []) {
            $mapa = CoberturaUf::de($chave);
            $ufs = $mapa === null ? [] : self::normalizar(array_keys(array_filter(
                $mapa, fn ($linha) => ($linha['estado'] ?? '') === 'disponivel',
            )));
        }

        // Cobertura completa não é recorte: quem atende as 27 serve a qualquer alvo.
        return $ufs === [] || count($ufs) >= count(Uf::TODAS) ? null : $ufs;
    }

    /** A fonte serve um alvo deste estado? Fonte sem recorte serve sempre. */
    public static function atende(string $chave, ?string $uf, mixed $declarado = null): bool
    {
        $ufs = self::ufsDe($chave, $declarado);
        $alvo = Uf::normalizar($uf);

        return $ufs === null || $alvo === '' || in_array($alvo, $ufs, true);
    }

    /** @return list<string> */
    private static function normalizar(array $ufs): array
    {
        $saida = [];
        foreach ($ufs as $uf) {
            $limpo = Uf::normalizar(is_string($uf) ? $uf : '');
            if ($limpo !== '' && ! in_array($limpo, $saida, true)) {
                $saida[] = $limpo;
            }
        }

        return $saida;
    }
}
