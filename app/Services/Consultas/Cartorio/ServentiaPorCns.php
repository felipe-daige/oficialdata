<?php

namespace App\Services\Consultas\Cartorio;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * O cartório de registro de imóveis de um CNS: quem é, em que cidade, e com que número o pedido de matrícula o endereça.
 *
 * O SIGEF do Incra diz o CNS do cartório de cada parcela, e o pedido de matrícula precisa do número do cartório e da cidade
 * dele, que costuma ser outra (parcela de Jaborandi/BA registrada no Ofício único de Coribe). A CNJ publica o CNS no
 * Justiça Aberta, por uma API pública sem login (`GET {base}/{cns}` e `{base}/{cns}/localizacao`, CNS só com dígitos); o
 * número sai do nosso catálogo do ONR (`cartorio_serventias`), pela cidade. Cidade com um cartório só fecha o número; com
 * vários, só o número escrito no nome da CNJ ("2º Ofício...") fecha. Sem isso, devolve a cidade sem número: quem pede
 * completa, e nada é adivinhado para um ato de emolumento que não volta.
 *
 * Cache de 30 dias por CNS (CNS desconhecido, 1 dia). Falha de rede devolve nulo, sem cache.
 */
class ServentiaPorCns
{
    public function __construct(private CatalogoServentias $catalogo) {}

    /** @return array{cns: string, nome: string, cidade: string, uf: string, cartorio: ?int}|null */
    public function resolver(string $cns, bool $rede = true): ?array
    {
        $digitos = (string) preg_replace('/\D/', '', $cns);
        if (strlen($digitos) !== 6) {
            return null;
        }
        $cnj = Cache::get($chave = 'serventia-cnj:'.$digitos);
        if ($cnj === null) {
            $cnj = $rede ? $this->daCnj($digitos) : null;
            if ($cnj === null) {
                return null;
            }
            Cache::put($chave, $cnj, now()->addDays($cnj === [] ? 1 : (int) config('cartorio.cnj_serventias.cache_dias', 30)));
        }
        if ($cnj === [] || ! str_contains(mb_strtolower($cnj['atribuicoes']), 'registro de imóveis')) {
            return null;
        }

        // A cidade vai como a CNJ escreve ("Coribe"): o pedido de matrícula casa pelo mesmo slug do catálogo.
        return ['cns' => substr($digitos, 0, 2).'.'.substr($digitos, 2, 3).'-'.substr($digitos, 5), 'nome' => $cnj['nome'],
            'cidade' => $cnj['cidade'], 'uf' => $cnj['uf'], 'cartorio' => $this->numero($cnj['uf'], $cnj['cidade'], $cnj['nome'])];
    }

    /** @return array{nome: string, atribuicoes: string, cidade: string, uf: string}|array{}|null vazio = CNS sem cartório; nulo = rede */
    private function daCnj(string $cns): ?array
    {
        $base = rtrim((string) config('cartorio.cnj_serventias.base_url'), '/');
        $http = fn () => Http::acceptJson()->timeout((int) config('cartorio.cnj_serventias.timeout_s', 6));
        try {
            $dados = $http()->get($base.'/'.$cns);
            if ($dados->status() === 404) {
                return [];
            }
            $local = $http()->get($base.'/'.$cns.'/localizacao');
            if (! $dados->ok() || ! $local->ok()) {
                return null;
            }
        } catch (Throwable) {
            return null;
        }
        $cidade = trim((string) $local->json('cidade.nome'));
        $uf = strtoupper(trim((string) ($local->json('cidade.uf') ?? $local->json('uf'))));
        if ($cidade === '' || strlen($uf) !== 2) {
            return [];
        }
        $nome = trim((string) ($dados->json('denominacao_fantasia') ?: $dados->json('denominacao_padrao')));

        return ['nome' => self::nomeLegivel($nome, $cidade), 'atribuicoes' => (string) $dados->json('atribuicoes'), 'cidade' => $cidade, 'uf' => $uf];
    }

    /** O número do cartório no catálogo do ONR: o único da cidade, ou o que o nome da CNJ escreve. */
    private function numero(string $uf, string $cidade, string $nome): ?int
    {
        $ordinais = $this->catalogo->porCidade($uf, $cidade, 'matricula')
            ->filter(fn ($l) => $l->enderecavel && $l->ordinal !== null)->pluck('ordinal')->map(fn ($o) => (int) $o)->unique()->values();
        if ($ordinais->count() === 1) {
            return $ordinais[0];
        }
        $escrito = self::ordinalDoNome($nome);

        return $ordinais->contains($escrito) ? $escrito : null;
    }

    /** O número escrito no nome. Com dois diferentes ("1º serviço notarial da 2ª circunscrição"), nenhum é certo: nulo. */
    public static function ordinalDoNome(?string $nome): ?int
    {
        preg_match_all('/(?<!\d)0*(\d{1,2})\s*[ºª°]/u', (string) $nome, $m);
        $numeros = array_unique(array_map(intval(...), $m[1]));

        return count($numeros) === 1 ? reset($numeros) : null;
    }

    /** "SERVENTIA EXTRAJUDICIAL DE OFICIO ÚNICO" vira "Ofício único de Coribe"; nome próprio fica como a CNJ escreveu. */
    private static function nomeLegivel(string $nome, string $cidade): string
    {
        $limpo = trim((string) preg_replace('/^SERVENTIA\s+EXTRAJUDICIAL\s+(DE\s+)?/iu', '', $nome));
        $limpo = Str::ucfirst(mb_strtolower(str_ireplace('oficio', 'ofício', $limpo)));
        if ($limpo === '') {
            return 'Cartório de '.$cidade;
        }

        return str_contains(mb_strtolower($limpo), mb_strtolower($cidade)) ? $limpo : $limpo.' de '.$cidade;
    }
}
