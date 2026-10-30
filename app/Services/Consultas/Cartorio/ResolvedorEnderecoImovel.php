<?php

namespace App\Services\Consultas\Cartorio;

use App\Models\CartorioServentia;
use App\Support\Consultas\Cnm;
use Illuminate\Support\Collection;
use Throwable;

/**
 * De QUEM é o pedido registral: decide a serventia a partir do que quem chamou enviou.
 *
 * 🔴 **O emolumento é dinheiro de terceiro, pago pela nossa conta, e ato registral NÃO ESTORNA.**
 * Pedir à serventia errada não é um retrabalho: é um ato pago que não serve para nada e que o
 * cliente não deve. Por isso aqui não existe "a primeira da lista", não existe ordinal 1 por
 * omissão e não existe tentar duas serventias até a matrícula aparecer — quando a resposta não é
 * certa, a saída honesta é a RECUSA com motivo e com os candidatos que o cliente pode copiar.
 *
 * Precedência (a primeira que se aplica decide):
 *
 * 1. `imovel_cartorio` preenchido → o alvo volta INTOCADO. O contrato publicado é mais antigo que
 *    esta tabela, então medição velha (`atende`/`enderecavel` falsos, ou serventia que a base nem
 *    conhece) não veta integração que já funciona.
 * 2. `imovel_cns` → a serventia daquele CNS. 🔴 Busca NACIONAL (o CNS não tem UF): se o alvo também
 *    trouxer `imovel_uf` ou `imovel_municipio` e algum deles discordar da serventia achada, é
 *    CONTRADIÇÃO e se recusa (`contradiz()`) — `enderecar()` sobrescreveria os dois em silêncio, e
 *    um dígito trocado que caia numa serventia real de outro estado pagaria lá, por tabela de
 *    emolumento diferente, contra o que o cliente escreveu.
 * 3. CNM em `imovel_matricula` → a serventia do CNS do próprio código, e `imovel_matricula` passa
 *    a ser a matrícula curta que o CNM carrega.
 * 4. `imovel_municipio` + `imovel_uf` → só quando o município tem EXATAMENTE uma serventia
 *    endereçável no serviço pedido.
 *
 * 🔴 **O município da serventia não é o do imóvel.** Um imóvel em Fernando Prestes é registrado no
 * RI de Taquaritinga, e o catálogo é indexado pela cidade da SERVENTIA. Município sem serventia
 * medida não autoriza alargar a busca para o vizinho: o caminho que fecha esse caso é a Pesquisa
 * Prévia de Bens, que devolve o CNS e a matrícula — e é para ela que o motivo aponta.
 */
final class ResolvedorEnderecoImovel
{
    /** Chave que a recusa acrescenta ao alvo. Quem lê o alvo depois compara com esta constante. */
    public const CHAVE_INDEFINIDA = '_serventia_indefinida';

    private const MOTIVO_SEM_ENDERECAMENTO = 'O pedido não diz a qual serventia se dirige. Envie imovel_cns, ou um CNM em imovel_matricula, ou imovel_cartorio com imovel_municipio e imovel_uf.';

    private const MOTIVO_CNS_DESCONHECIDO = 'O CNS informado não corresponde a nenhuma serventia de registro de imóveis medida para este serviço. Confira o código no Justiça Aberta do CNJ, ou envie imovel_cartorio, imovel_municipio e imovel_uf.';

    private const MOTIVO_CNS_NAO_ATENDE = 'A serventia do CNS informado está na base, mas foi medida como quem não atende este serviço no portal do ONR. Não há pedido a montar para ela.';

    private const MOTIVO_CNS_SEM_NUMERO = 'A serventia do CNS informado não publica número de ordem no portal do ONR, então não há como endereçar o pedido por CNS. Envie imovel_cartorio, imovel_municipio e imovel_uf.';

    private const MOTIVO_CNS_AMBIGUO = 'O CNS informado casa com mais de uma opção de cidade do portal do ONR, e o endereçamento não se adivinha. Copie imovel_cartorio, imovel_municipio e imovel_uf de um dos candidatos.';

    private const MOTIVO_CNS_OUTRA_UF = 'O CNS informado é de uma serventia em %s, e o imovel_uf enviado é %s: o pedido seria pago em outro estado, com emolumento de tabela diferente e sem estorno. Confira o CNS, ou envie imovel_cartorio, imovel_municipio e imovel_uf da serventia que você quer.';

    private const MOTIVO_CNS_OUTRO_MUNICIPIO = 'O CNS informado é da serventia de %s/%s, e o imovel_municipio enviado é "%s": os dois não são a mesma serventia, e nós não escolhemos entre eles — o ato seria pago onde você não pediu, sem estorno. Envie só o imovel_cns, ou só imovel_cartorio com imovel_municipio e imovel_uf.';

    private const MOTIVO_CIDADE_NAO_MEDIDA = 'Não há serventia de registro de imóveis medida em %s/%s para este serviço. O município do imóvel pode não ser o da serventia (imóvel em Fernando Prestes é registrado no RI de Taquaritinga), e nós não alargamos a busca para o município vizinho: use a fonte Pesquisa Prévia de Bens, que devolve o CNS e a matrícula do imóvel, ou envie imovel_cartorio, imovel_municipio e imovel_uf.';

    private const MOTIVO_CIDADE_SEM_NUMERO = 'Nenhuma serventia de %s/%s pode ser endereçada neste serviço: o que a base mediu não publica número de ordem no portal do ONR. Veja os candidatos e envie imovel_cartorio, imovel_municipio e imovel_uf, ou use a fonte Pesquisa Prévia de Bens.';

    private const MOTIVO_CIDADE_AMBIGUA = '%s/%s tem %d serventias endereçáveis neste serviço, e escolher por você seria chutar um ato que não estorna. Copie imovel_cartorio, imovel_municipio e imovel_uf de um dos candidatos — a grafia exata de imovel_municipio é o que separa serventias de mesmo número.';

    private const MOTIVO_FALHA = 'Não foi possível decidir a serventia agora: a leitura do catálogo medido falhou. Nenhum ato foi pedido. Tente de novo, ou envie imovel_cartorio, imovel_municipio e imovel_uf.';

    public function __construct(private readonly CatalogoServentias $catalogo) {}

    /**
     * Devolve o alvo endereçado, ou o alvo acrescido de `_serventia_indefinida`.
     *
     * 🔴 Não lança NUNCA: roda no caminho de requisição de endpoint que tem de responder, e
     * exceção aqui viraria 500 para quem só errou o nome da cidade.
     *
     * @param  array<string, mixed>  $alvo
     * @param  string  $servico  `matricula` | `certidao` (chaves de `CoberturaOnr::SERVICOS`)
     * @return array<string, mixed>
     */
    public function resolver(array $alvo, string $servico): array
    {
        try {
            return $this->decidir($alvo, $servico);
        } catch (Throwable) {
            return $this->indefinida($alvo, self::MOTIVO_FALHA, collect());
        }
    }

    /**
     * @param  array<string, mixed>  $alvo
     * @return array<string, mixed>
     */
    private function decidir(array $alvo, string $servico): array
    {
        // (1) `CamposDeAlvo::daRequisicao()` materializa TODO campo publicado como string, vazia
        // quando ausente — `isset()` seria sempre verdadeiro. O teste é de conteúdo.
        if ($this->valor($alvo, 'imovel_cartorio') !== '') {
            return $alvo;
        }

        if (($cns = $this->valor($alvo, 'imovel_cns')) !== '') {
            return $this->pelaCns($alvo, $cns, $servico, null);
        }

        if (($cnm = Cnm::de($this->valor($alvo, 'imovel_matricula'))) !== null) {
            return $this->pelaCns($alvo, $cnm['cns'], $servico, $cnm['matricula']);
        }

        $municipio = $this->valor($alvo, 'imovel_municipio');
        $uf = $this->valor($alvo, 'imovel_uf');

        if ($municipio !== '' && $uf !== '') {
            return $this->pelaCidade($alvo, $municipio, $uf, $servico);
        }

        return $this->indefinida($alvo, self::MOTIVO_SEM_ENDERECAMENTO, collect());
    }

    /**
     * Precedências 2 e 3. `$matriculaCurta` só vem do CNM — e só é escrita quando a serventia
     * resolve: reescrever a matrícula de um alvo que vai ser recusado deixaria o cliente com um
     * campo pela metade, sem endereçamento nenhum.
     *
     * @param  array<string, mixed>  $alvo
     * @return array<string, mixed>
     */
    private function pelaCns(array $alvo, string $cns, string $servico, ?string $matriculaCurta): array
    {
        $linhas = $this->catalogo->porCns($cns, $servico);

        if ($linhas->isEmpty()) {
            return $this->indefinida($alvo, self::MOTIVO_CNS_DESCONHECIDO, collect());
        }

        $enderecaveis = $this->enderecaveis($linhas);

        if ($enderecaveis->count() === 1) {
            $serventia = $enderecaveis->first();

            if (($contradicao = $this->contradiz($alvo, $serventia)) !== null) {
                return $this->indefinida($alvo, $contradicao, $linhas);
            }

            return $this->enderecar($alvo, $serventia, $matriculaCurta);
        }

        if ($enderecaveis->isEmpty()) {
            // Dizer QUAL dos dois impedimentos é: "não atende" é a origem fora do ar, "não publica
            // número" é serventia sem ordinal — as duas se resolvem de maneira diferente.
            $motivo = $linhas->contains(fn (CartorioServentia $s) => (bool) $s->atende)
                ? self::MOTIVO_CNS_SEM_NUMERO
                : self::MOTIVO_CNS_NAO_ATENDE;

            return $this->indefinida($alvo, $motivo, $linhas);
        }

        return $this->indefinida($alvo, self::MOTIVO_CNS_AMBIGUO, $linhas);
    }

    /**
     * Precedência 4. Os candidatos saem de `porCidade()` INTEIROS, inclusive os não endereçáveis:
     * quem chamou vê o que foi medido, não uma lista filtrada que esconde o motivo.
     *
     * @param  array<string, mixed>  $alvo
     * @return array<string, mixed>
     */
    private function pelaCidade(array $alvo, string $municipio, string $uf, string $servico): array
    {
        $linhas = $this->catalogo->porCidade($uf, $municipio, $servico);
        $rotulo = [$municipio, strtoupper($uf)];

        if ($linhas->isEmpty()) {
            return $this->indefinida($alvo, vsprintf(self::MOTIVO_CIDADE_NAO_MEDIDA, $rotulo), collect());
        }

        $enderecaveis = $this->enderecaveis($linhas);

        if ($enderecaveis->count() === 1) {
            return $this->enderecar($alvo, $enderecaveis->first(), null);
        }

        if ($enderecaveis->isEmpty()) {
            return $this->indefinida($alvo, vsprintf(self::MOTIVO_CIDADE_SEM_NUMERO, $rotulo), $linhas);
        }

        return $this->indefinida(
            $alvo,
            vsprintf(self::MOTIVO_CIDADE_AMBIGUA, [...$rotulo, $enderecaveis->count()]),
            $linhas,
        );
    }

    /**
     * O que o cliente escreveu DISCORDA da serventia que o CNS achou?
     *
     * 🔴 `enderecar()` SOBRESCREVE `imovel_municipio` e `imovel_uf` com os da serventia. Isso é
     * certo quando o CNS é o endereçamento e os outros campos vieram vazios; é perigoso quando o
     * cliente escreveu outra coisa, porque aí a troca é silenciosa e o ato sai pago em lugar
     * nenhum parecido com o que ele pediu. `porCns()` nem filtra UF: um dígito trocado que caia
     * numa serventia real de outro estado pagaria lá, por tabela de emolumento diferente.
     *
     * Mesma classe das outras duas contradições (CNM × CNS e CNS × cartório): discordância não é
     * preferência, e o desfecho honesto é a recusa de graça. Campo VAZIO não contradiz nada — é o
     * caso normal de quem endereça só pelo CNS.
     *
     * O município casa contra `opcao_cidade` **ou** `municipio` (o mesmo OU de `porCidade()`):
     * quem copiou a grafia composta do `GET /v1/cartorios` e quem digitou o nome simples da cidade
     * estão os dois certos.
     *
     * @param  array<string, mixed>  $alvo
     */
    private function contradiz(array $alvo, CartorioServentia $serventia): ?string
    {
        $ufPedida = strtoupper($this->valor($alvo, 'imovel_uf'));

        if ($ufPedida !== '' && $ufPedida !== strtoupper((string) $serventia->uf)) {
            return sprintf(self::MOTIVO_CNS_OUTRA_UF, strtoupper((string) $serventia->uf), $ufPedida);
        }

        $municipioPedido = $this->valor($alvo, 'imovel_municipio');

        if ($municipioPedido === '') {
            return null;
        }

        $slug = CatalogoServentias::slug($municipioPedido);
        $casa = $slug === CatalogoServentias::slug((string) $serventia->opcao_cidade)
            || $slug === CatalogoServentias::slug((string) $serventia->municipio);

        return $casa ? null : sprintf(
            self::MOTIVO_CNS_OUTRO_MUNICIPIO,
            (string) $serventia->opcao_cidade,
            strtoupper((string) $serventia->uf),
            $municipioPedido,
        );
    }

    /**
     * 🔴 `imovel_municipio` é sempre a `opcao_cidade` MEDIDA, nunca o nome puro do município: em
     * Niterói duas serventias são "2º RI" e só a grafia composta as separa.
     *
     * @param  array<string, mixed>  $alvo
     * @return array<string, mixed>
     */
    private function enderecar(array $alvo, CartorioServentia $serventia, ?string $matriculaCurta): array
    {
        $alvo['imovel_cartorio'] = (string) $serventia->ordinal;
        $alvo['imovel_municipio'] = (string) $serventia->opcao_cidade;
        $alvo['imovel_uf'] = (string) $serventia->uf;

        if ($matriculaCurta !== null) {
            $alvo['imovel_matricula'] = $matriculaCurta;
        }

        return $alvo;
    }

    /**
     * Recusa: acrescenta o diagnóstico e NÃO mexe em mais nada do alvo.
     *
     * @param  array<string, mixed>  $alvo
     * @param  Collection<int, CartorioServentia>  $candidatos
     * @return array<string, mixed>
     */
    private function indefinida(array $alvo, string $motivo, Collection $candidatos): array
    {
        $alvo[self::CHAVE_INDEFINIDA] = [
            'motivo' => $motivo,
            'candidatos' => $candidatos->map(fn (CartorioServentia $s) => $this->candidato($s))->values()->all(),
        ];

        return $alvo;
    }

    /**
     * `params_pedido` é o payload pronto para a próxima chamada; nulo quando a serventia não é
     * endereçável, para não publicar um pedido que não pode ser montado.
     *
     * @return array{cns: ?string, ordinal: ?int, nome: string, municipio: string, uf: string, atende: bool, enderecavel: bool, params_pedido: ?array<string, string>}
     */
    private function candidato(CartorioServentia $serventia): array
    {
        return [
            'cns' => $serventia->cns,
            'ordinal' => $serventia->ordinal,
            'nome' => (string) $serventia->nome,
            'municipio' => (string) $serventia->municipio,
            'uf' => (string) $serventia->uf,
            'atende' => (bool) $serventia->atende,
            'enderecavel' => (bool) $serventia->enderecavel,
            'params_pedido' => $this->podeEnderecar($serventia) ? [
                'imovel_cartorio' => (string) $serventia->ordinal,
                'imovel_municipio' => (string) $serventia->opcao_cidade,
                'imovel_uf' => (string) $serventia->uf,
            ] : null,
        ];
    }

    /**
     * @param  Collection<int, CartorioServentia>  $linhas
     * @return Collection<int, CartorioServentia>
     */
    private function enderecaveis(Collection $linhas): Collection
    {
        return $linhas->filter(fn (CartorioServentia $s) => $this->podeEnderecar($s))->values();
    }

    /** Ordinal nulo não vira pedido, e `atende` falso é a origem dizendo que não faz este serviço. */
    private function podeEnderecar(CartorioServentia $serventia): bool
    {
        return $serventia->ordinal !== null && (bool) $serventia->enderecavel && (bool) $serventia->atende;
    }

    /** @param array<string, mixed> $alvo */
    private function valor(array $alvo, string $campo): string
    {
        return trim((string) ($alvo[$campo] ?? ''));
    }
}
