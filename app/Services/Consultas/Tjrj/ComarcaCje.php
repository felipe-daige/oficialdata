<?php

namespace App\Services\Consultas\Tjrj;

/**
 * Onde o CJE vai procurar — a comarca do TJRJ que responde pela sede do alvo.
 *
 * 🔴 **A certidão do TJRJ é POR COMARCA, não estadual.** A ficha de reconhecimento afirmava
 * "cobre todas as comarcas do estado num pedido só", mas isso veio de matéria de imprensa: o
 * formulário tem UM `<select name="Comarca">` e uma comarca por requerimento. Medido em
 * 2026-09-17 andando o assistente até o Resumo, que imprime *"Local: Comarca de Petrópolis"*.
 *
 * 🔴 **E o portal tem DOIS ramos, com contratos diferentes** (medido no mesmo dia):
 *
 * | Ramo | Endereço | Comarca | Finalidades |
 * |---|---|---|---|
 * | {@see self::RAMO_CAPITAL} | `solicitarCapital?comarca=Capital\|Niteroi\|Campos` | já escolhida pela porta | lista GRANDE só na Capital — ver {@see self::usaFinalidadeDaCapital()} |
 * | {@see self::RAMO_INTERIOR} | `solicitar` → `acoes` | 78 comarcas num `<select>`, por id numérico | lista do interior |
 *
 * Entrar direto em `/solicitar` cai no ramo do INTERIOR, e é por isso que a Capital parecia não
 * existir — ela não está no select. As três grafias (`Capital`, `Niteroi`, `Campos`, sem acento)
 * são exatamente as que a revenda InfoSimples exige no param `comarca`: os dois caminhos falam com
 * o mesmo tribunal.
 *
 * ⚠️ **Município não é comarca.** O RJ tem 92 municípios e 78 comarcas de interior: várias
 * respondem por mais de um município, e o próprio portal escreve isso no rótulo
 * (`Comarca de Nova Iguaçu / Mesquita`, `Comarca Italva / Cardoso Moreira`,
 * `Comarca de Porto Real - Quatis`). Este resolvedor lê esses rótulos compostos, e o que sobrar vai
 * no mapa `advocacia.tjrj.comarca_por_municipio` — o MESMO mapa que a revenda já usava
 * ([[feedback-fonte-unica-entre-features]]).
 *
 * 🔴 **Município fora do mapa devolve `null`, e a fonte fica INDISPONÍVEL sem cobrar** — nunca se
 * chuta a comarca vizinha. Chutar protocolaria um ato no tribunal errado: a certidão sairia
 * "nada consta" de uma comarca onde o alvo nunca teve processo, que é o falso negativo mais caro
 * que esta família pode produzir ([[project-falso-nada-consta-lista]]).
 */
final class ComarcaCje
{
    public const RAMO_CAPITAL = 'capital';

    public const RAMO_INTERIOR = 'interior';

    /**
     * As três comarcas com PORTA PRÓPRIA: os nomes que resolvem nela => a grafia que o portal
     * aceita no query string (sem acento) + como se escreve para o cliente.
     *
     * 🔴 Cada porta aceita o MUNICÍPIO e a COMARCA, porque as duas grafias chegam aqui: o
     * `municipio` da minhareceita traz "RIO DE JANEIRO", e o mapa legado
     * `advocacia.tjrj.comarca_por_municipio` — que a revenda já usava — traduz esse mesmo município
     * para "Capital". Sem as duas na tabela, a Capital resolvia pelo mapa e caía fora logo em
     * seguida, que é justamente a comarca que motivou este produto.
     */
    private const PORTA_PROPRIA = [
        'RIO DE JANEIRO' => ['Capital', 'Capital'],
        'CAPITAL' => ['Capital', 'Capital'],
        'NITEROI' => ['Niteroi', 'Niterói'],
        'CAMPOS DOS GOYTACAZES' => ['Campos', 'Campos dos Goytacazes'],
        'CAMPOS' => ['Campos', 'Campos dos Goytacazes'],
    ];

    private function __construct(
        public readonly string $ramo,
        /** Grafia do portal: `Capital`/`Niteroi`/`Campos` no ramo próprio, nome da comarca no interior. */
        public readonly string $comarca,
        /** Id do `<select name="Comarca">`; `null` no ramo da Capital, onde a porta já escolheu. */
        public readonly ?int $id,
        /** Como a comarca se escreve para o cliente, com acento. */
        public readonly string $rotulo,
    ) {}

    /**
     * Esta comarca usa a lista GRANDE de finalidades (67 itens, com "Auditoria")?
     *
     * 🔴 **Só a Capital propriamente dita.** Niterói e Campos entram pela MESMA porta própria e
     * caem na mesma tela (`/finalidadePessoa`), mas o seletor delas traz a lista do INTERIOR — 7 na
     * cível, 43 na criminal, 13 na fazendária. Medido em 2026-09-18, depois de a primeira certidão
     * de Niterói falhar com *"Favor selecionar a finalidade para iniciar o requerimento"*: o id
     * `172` (Auditoria) não existe lá.
     *
     * Ou seja, **porta e lista de finalidade são coisas independentes** — o ramo diz só que a
     * comarca já vem escolhida no endereço. Tratar as três como "Capital" quebrava a cível, a
     * criminal e a fazendária de Niterói e Campos, em silêncio e sem cobrar.
     */
    public function usaFinalidadeDaCapital(): bool
    {
        return $this->ramo === self::RAMO_CAPITAL && $this->comarca === 'Capital';
    }

    /** O destino do alvo, ou `null` quando o município não resolve numa comarca do TJRJ. */
    public static function de(array $alvo): ?self
    {
        return self::porMunicipio(
            (string) ($alvo['municipio'] ?? ''),
            (string) ($alvo['uf'] ?? ''),
        );
    }

    /**
     * 🔴 A UF é parte da chave. Sem ela, "Campos" de outro estado entraria na porta da comarca
     * fluminense de Campos dos Goytacazes e o pedido sairia no tribunal errado — a mesma classe de
     * erro que [[project-fonte-sem-documento-casa-por-nome]] descreve para nome de pessoa.
     */
    public static function porMunicipio(string $municipio, string $uf): ?self
    {
        if (strtoupper(trim($uf)) !== 'RJ') {
            return null;
        }

        $chave = self::normalizar($municipio);

        if ($chave === '') {
            return null;
        }

        // O mapa de exceções vem primeiro: é ele que cobre município que não é sede de comarca, e
        // é onde se conserta um caso novo sem tocar em código.
        $chave = self::normalizar(self::doMapa($chave) ?? $municipio);

        if (isset(self::PORTA_PROPRIA[$chave])) {
            [$grafia, $rotulo] = self::PORTA_PROPRIA[$chave];

            return new self(self::RAMO_CAPITAL, $grafia, null, $rotulo);
        }

        foreach ((array) config('advocacia.tjrj.comarcas', []) as $nome => $id) {
            if (in_array($chave, self::municipiosDa((string) $nome), true)) {
                return new self(self::RAMO_INTERIOR, (string) $nome, (int) $id, (string) $nome);
            }
        }

        return null;
    }

    /** A comarca que o mapa de exceções dá a este município, ou `null`. */
    private static function doMapa(string $chaveNormalizada): ?string
    {
        foreach ((array) config('advocacia.tjrj.comarca_por_municipio', []) as $municipio => $comarca) {
            if (self::normalizar((string) $municipio) === $chaveNormalizada) {
                return (string) $comarca;
            }
        }

        return null;
    }

    /**
     * Os municípios que um rótulo de comarca declara.
     *
     * `Nova Iguaçu / Mesquita` são dois; `Porto Real - Quatis` também. O hífen só separa quando vem
     * CERCADO DE ESPAÇOS — senão partiria nomes como `Trajano de Moraes` se um dia o portal
     * escrevesse com hífen.
     *
     * @return list<string>
     */
    private static function municipiosDa(string $comarca): array
    {
        $partes = preg_split('#\s*/\s*|\s+-\s+#u', $comarca) ?: [];

        return array_values(array_filter(array_map(self::normalizar(...), $partes)));
    }

    /** CAIXA ALTA, sem acento e sem espaço duplo — a grafia do `municipio` da minhareceita. */
    private static function normalizar(string $texto): string
    {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT', trim($texto));
        $ascii = $ascii !== false ? $ascii : trim($texto);

        return (string) preg_replace('/\s+/u', ' ', mb_strtoupper(trim($ascii)));
    }
}
