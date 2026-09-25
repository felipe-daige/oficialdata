<?php

namespace App\Services\Patrimonio;

use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte;

/**
 * Município e número do RI de uma matrícula da Pesquisa Prévia — os dois campos que faltam para
 * cotar e pedir visualização ou inteiro teor naquele cartório.
 *
 * A prévia devolve só UF, CNS e o NOME da serventia. O CNS não resolve local (não há tabela
 * CNS → município no produto; a da CNJ é paga) e o nome resolve na prática: nos 13 cartórios reais
 * da base em 2026-09-24 ele traz a comarca e, quando há mais de um RI, o ordinal:
 *
 *   "14º OFICIAL DE REGISTRO DE IMÓVEIS DA COMARCA DE SÃO PAULO - SP"
 *   "DOURADOS - REGISTRO DE IMÓVEIS DA 1° CIRCUNSCRIÇÃO"
 *   "OFICIAL DE REGISTRO DE IMÓVEIS DA COMARCA DE AVARÉ - SP"        (RI único)
 *
 * 🔴 O que o nome sugere só vale depois de CONFERIDO na lista de cartórios do próprio RI Digital
 * (`CotacaoRiDigital::cartorios`) — é de lá que sai o ordinal que o pedido usa. Número que não está
 * na lista, ou nome sem número num município com mais de um RI, fica INDEFINIDO: chutar protocola no
 * cartório errado, e emolumento pago não volta.
 */
class CartorioDaPrevia
{
    public const RESOLVIDO = 'resolvido';

    /** A lista do município ainda não está em cache — quem pode ir à origem é a fila. */
    public const PENDENTE = 'pendente';

    public const INDEFINIDO = 'indefinido';

    public function __construct(private CotacaoRiDigital $cotacao) {}

    /**
     * O que o nome diz, sem conferir nada.
     *
     * @return array{municipio: ?string, numero: ?int}
     */
    public static function ler(string $nome, string $uf = ''): array
    {
        $nome = trim((string) preg_replace('/\s+/u', ' ', $nome));
        $uf = strtoupper(trim($uf));

        $numero = preg_match('/(?:^|\s)0*(\d{1,3})\s*[º°ª]/u', $nome, $m) === 1 ? (int) $m[1] : null;

        $municipio = null;
        if (preg_match('/COMARCA DE (.+?)(?:\s*-\s*[A-Z]{2})?$/iu', $nome, $m) === 1) {
            $municipio = $m[1];
        } elseif (preg_match('/^(.+?)\s+-\s+(?:\d+\s*[º°ª]\s*)?(?:OFICIAL|REGISTRO|SERVIÇO|CARTÓRIO)/iu', $nome, $m) === 1) {
            $municipio = $m[1];
        }

        $municipio = $municipio !== null ? trim($municipio, " -\t") : null;
        if ($municipio !== null && $uf !== '' && mb_strtoupper($municipio) === $uf) {
            $municipio = null;
        }

        return [
            'municipio' => $municipio === '' ? null : $municipio,
            'numero' => $numero !== null && $numero > 0 ? $numero : null,
        ];
    }

    /**
     * Município e ordinal CONFERIDOS na lista do RI Digital.
     *
     * `$podeBuscar = false` é o modo da tela: lê só o cache e devolve PENDENTE quando a lista não
     * está lá. A fila chama com `true`.
     *
     * @return array{estado: string, municipio: ?string, numero: ?int}
     */
    public function resolver(string $uf, string $nome, bool $podeBuscar = false): array
    {
        $uf = strtoupper(trim($uf));
        $lido = self::ler($nome, $uf);
        $indefinido = ['estado' => self::INDEFINIDO, 'municipio' => null, 'numero' => null];

        if ($uf === '' || $lido['municipio'] === null) {
            return $indefinido;
        }

        // 1º o snapshot versionado (`onr:medir-cartorios`, os 3.369 municípios): sem rede, e é a
        // lista da CERTIDÃO, que alcança mais municípios que a da visualização (3.347 × 3.090,
        // medido em 2026-08-14) — o ordinal de um RI é o mesmo nos dois serviços.
        [$municipio, $numeros] = $this->doSnapshot($uf, $lido['municipio']) ?? [$lido['municipio'], null];

        if ($numeros === null) {
            $lista = $podeBuscar
                ? $this->cotacao->cartorios($uf, $lido['municipio'], CotacaoRiDigital::SERVICO_CERTIDAO)
                : $this->cotacao->cartoriosEmCache($uf, $lido['municipio'], CotacaoRiDigital::SERVICO_CERTIDAO);

            if ($lista === null) {
                return ['estado' => self::PENDENTE, 'municipio' => null, 'numero' => null];
            }

            $numeros = array_map(fn (array $c) => (int) $c['numero'], $lista);
        }

        $numero = match (true) {
            $lido['numero'] !== null => in_array($lido['numero'], $numeros, true) ? $lido['numero'] : null,
            // Nome sem ordinal só é inequívoco onde o município tem UM registro de imóveis.
            count($numeros) === 1 => $numeros[0],
            default => null,
        };

        return $numero === null
            ? $indefinido
            : ['estado' => self::RESOLVIDO, 'municipio' => $municipio, 'numero' => $numero];
    }

    /**
     * Ordinais do município no snapshot, com o nome GRAFADO como o portal grafa (é o que a cotação
     * casa). `null` quando a UF não foi medida — aí quem responde é o portal. UF medida sem o
     * município devolve lista vazia: o ONR não tem cartório ali, e o resultado é indefinido.
     *
     * @return array{0: string, 1: list<int>}|null
     */
    private function doSnapshot(string $uf, string $municipio): ?array
    {
        $daUf = \App\Services\Consultas\Cartorio\CoberturaOnr::cartoriosDaUf($uf);
        if ($daUf === []) {
            return null;
        }

        $chave = fn (string $nome) => mb_strtoupper(\Illuminate\Support\Str::ascii(trim($nome)));
        $procurado = $chave($municipio);

        foreach ($daUf as $nome => $rotulos) {
            if ($chave((string) $nome) !== $procurado) {
                continue;
            }

            $numeros = [];
            foreach ((array) $rotulos as $rotulo) {
                if (preg_match('/^\s*0*(\d+)\s*º/u', (string) $rotulo, $m) === 1 && (int) $m[1] > 0) {
                    $numeros[] = (int) $m[1];
                }
            }

            return [(string) $nome, $numeros];
        }

        return [$municipio, []];
    }

    /**
     * Os dois serviços que o atalho vende, com o tipo que a cotação precisa.
     *
     * @return array<string, array{servico: string, tipo: ?string}>
     */
    public static function servicos(): array
    {
        return [
            'registradores_matricula' => ['servico' => CotacaoRiDigital::SERVICO_VISUALIZACAO, 'tipo' => null],
            'registradores_certidao' => [
                'servico' => CotacaoRiDigital::SERVICO_CERTIDAO,
                'tipo' => RegistradoresCertidaoFonte::TIPO_INTEIRO_TEOR,
            ],
        ];
    }
}
