<?php

namespace App\Services\Patrimonio;

use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Contracts\FontePrecoDinamico;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\PesquisaPreviaBensFonte;
use App\Services\Consultas\FranquiaCota;
use App\Support\Documento;
use App\Support\Uf;

/**
 * O que ainda dá para procurar sobre UM documento — a recomendação por ALVO.
 *
 * Irmã de `OfertasPatrimonio`, e de propósito separada dela: aquela responde "e agora, com ESTE bem
 * na mão?" (matrícula, certidão, detalhe da parcela) e por isso é por BEM; esta responde "onde mais
 * dá para procurar por ESTE CPF/CNPJ?" e por isso é por DOCUMENTO. Misturar as duas devolveria
 * oferta de matrícula para um alvo sem imóvel nenhum.
 *
 * 🔴 **Nada aqui cobra, e nada aqui é kit.** Cada linha é uma fonte à la carte, com o preço que o
 * catálogo resolve, e o botão monta `/app/consultas?fonte=a,b,c&documento=X`. O kit
 * `busca-de-bens` continuava existindo como atalho, mas vendia as quatro fontes juntas mesmo
 * quando três já tinham sido pagas — e escondia qual base seria consultada, que é a decisão que o
 * comprador precisa tomar.
 *
 * 🔴 **A UF da Pesquisa Prévia NUNCA vem preenchida.** Ela é a UF da BUSCA, não a do cadastro do
 * alvo: quem mora em MS pode ter imóvel em SP, e responder pelo usuário protocola a pesquisa no
 * estado errado — emolumento pago no ONR não volta. Mesma decisão do painel do nó no canvas de
 * investigação (`InvestigacaoController::IDENTIDADE_PF_CONHECIVEL`, que deixa `uf` de fora).
 *
 * Spec: docs/produtos/busca-de-bens/estado-atual.md
 */
class RecomendacoesBusca
{
    public function __construct(
        private CatalogoFontesAvulsas $catalogo,
        private PatrimonioService $patrimonio,
        private FonteRegistry $registry,
    ) {}

    /**
     * As portas de descoberta patrimonial deste alvo, cada uma com preço, estado e o que já rodou.
     *
     * @return array{fontes: list<array<string, mixed>>, previa: array<string, mixed>|null, total_recomendado: float}
     */
    public function paraAlvo(int $userId, string $alvoTipo, string $documento, string $tipoPessoa): array
    {
        $documento = Documento::normalizar($documento) ?? '';
        $buscas = $documento === '' ? [] : $this->patrimonio->buscasPorFonte($userId, $alvoTipo, $documento);
        $catalogoPorChave = $this->catalogoPorChave($tipoPessoa, $userId);

        $fontes = [];
        $celulas = [];

        foreach (PatrimonioService::FONTES_BUSCA_PATRIMONIAL as $chave) {
            // A prévia sai da lista simples: ela cobra por ESTADO, e uma linha com preço único
            // anunciaria R$ 8,00 (SP) para quem vai pedir o Rio a R$ 128,51.
            if ($chave === PesquisaPreviaBensFonte::CHAVE) {
                continue;
            }

            $meta = $catalogoPorChave[$chave] ?? null;

            // Fonte que o catálogo não lista para este tipo de pessoa não é "indisponível": ela não
            // existe para este alvo. Anunciá-la com tarja ensinaria o usuário a ignorar as tarjas.
            if ($meta === null) {
                continue;
            }

            $jaConsultada = isset($buscas[$chave]);
            // Recomendada = nunca rodou E dá para comprar agora. Já consultada continua na tela,
            // desmarcada: refazer é decisão do usuário (a base da Receita é mensal, a do INPI muda),
            // mas cobra de novo — e marcar por padrão o que já foi pago é vender duas vezes.
            $recomendada = ! $jaConsultada && $meta['selecionavel'];

            if ($recomendada && $meta['cota'] !== null && $meta['preco'] > 0) {
                $celulas[] = ['alvo' => $documento, 'fonte' => $chave];
            }

            $fontes[] = $meta + [
                'ja_consultada' => $jaConsultada,
                'consultado_em' => $buscas[$chave]['consultado_em'] ?? null,
                'recomendada' => $recomendada,
            ];
        }

        // Nunca consultadas primeiro: é a lista que o usuário veio decidir. Dentro de cada metade,
        // a ordem do catálogo — ela é editada no admin e é a mesma da vitrine de `/app/consultas`.
        usort($fontes, fn (array $a, array $b) => ($a['ja_consultada'] <=> $b['ja_consultada'])
            ?: ($b['recomendada'] <=> $a['recomendada']));

        $previa = $this->previa($userId, $documento, $buscas, $catalogoPorChave);
        // As recomendações disputam a mesma cota, na ordem da seleção inicial.
        $usuario = $celulas !== [] ? User::find($userId) : null;
        $cobertas = $usuario ? app(FranquiaCota::class)->alocar($usuario, $celulas) : [];
        $total = collect($fontes)->where('recomendada', true)->sum(
            fn ($f) => ($cobertas[$documento.'|'.$f['chave']] ?? false) ? 0 : $f['preco']
        );

        return [
            'fontes' => $fontes,
            'previa' => $previa,
            // Soma das que já nascem marcadas. Existe para o rodapé do painel sair CERTO no HTML,
            // antes de o JS rodar: total que aparece só depois do primeiro clique é botão de compra
            // sem preço enquanto a página carrega.
            'total_recomendado' => round($total, 2),
        ];
    }

    /**
     * A Pesquisa Prévia do ONR, com uma linha por UF vendável.
     *
     * O emolumento varia 16x entre estados (SP R$ 7,62 · RJ R$ 122,39, medidos na origem), então o
     * preço só existe depois de escolhida a UF — e UF sem emolumento medido não entra na lista, pelo
     * mesmo motivo de `precoPara()` devolver `null`: zero não é grátis, é desconhecido, e o checkout
     * recusaria a venda depois de a tela tê-la anunciado.
     *
     * @param  array<string, array<string, mixed>>  $buscas
     * @param  array<string, array<string, mixed>>  $catalogoPorChave
     * @return array<string, mixed>|null
     */
    private function previa(
        int $userId,
        string $documento,
        array $buscas,
        array $catalogoPorChave,
    ): ?array {
        $meta = $catalogoPorChave[PesquisaPreviaBensFonte::CHAVE] ?? null;

        if ($meta === null) {
            return null;
        }

        $fonte = $this->registry->get(PesquisaPreviaBensFonte::CHAVE);
        $alvo = ['documento' => $documento, 'user_id' => $userId];
        // A prévia é o único ato nessa lista. A cota dispensa só a taxa de serviço.
        if (isset($meta['cota']) && ! $meta['cota']['cheia']) {
            $alvo['_cota_onr'] = [PesquisaPreviaBensFonte::CHAVE];
        }
        $precos = $fonte instanceof PesquisaPreviaBensFonte
            ? $fonte->precosPorUf($alvo)
            : [];

        $jaBuscadas = (array) ($buscas[PesquisaPreviaBensFonte::CHAVE]['ufs'] ?? []);
        $cobertura = (array) config('rpa.onr.cobertura_por_uf', []);

        $ufs = [];
        foreach ($precos as $uf => $preco) {
            $ufs[] = [
                'uf' => $uf,
                'nome' => Uf::nome($uf),
                'preco' => $preco,
                'cartorios' => (int) ($cobertura[$uf]['cartorios'] ?? 0),
                'ja_buscada' => isset($jaBuscadas[$uf]),
                'consultado_em' => $jaBuscadas[$uf]['consultado_em'] ?? null,
                'registros' => (int) ($jaBuscadas[$uf]['registros'] ?? 0),
            ];
        }

        usort($ufs, fn (array $a, array $b) => strnatcasecmp($a['nome'], $b['nome']));

        // 🔴 UF já pesquisada que saiu do mapa de preços (emolumento deixou de ser medido) continua
        // aparecendo no histórico. Ela não é vendável — mas apagar a memória de uma busca PAGA faria
        // a tela oferecer o estado como se nunca tivesse sido procurado.
        $historico = [];
        foreach ($jaBuscadas as $uf => $dados) {
            $historico[] = [
                'uf' => (string) $uf,
                'nome' => Uf::nome((string) $uf),
                'consultado_em' => $dados['consultado_em'] ?? null,
                'registros' => (int) ($dados['registros'] ?? 0),
            ];
        }

        usort($historico, fn (array $a, array $b) => strnatcasecmp($a['nome'], $b['nome']));

        return $meta + [
            'ufs' => $ufs,
            'historico' => $historico,
            // Nenhuma UF sugerida, de propósito — ver o docblock da classe.
            'nunca_buscada' => $historico === [],
        ];
    }

    /**
     * O catálogo público achatado por chave: nome, descrição, preço já com o plano do comprador,
     * estado e motivo da manutenção.
     *
     * 🔴 Sai de `CatalogoFontesAvulsas::grupos()` e não de lista escrita aqui. A vitrine de
     * `/app/consultas` lê de lá, e é para lá que o botão manda o usuário — duas listas divergem na
     * primeira fonte que o admin desativa, e o dossiê passaria a oferecer o que o checkout recusa.
     *
     * @return array<string, array<string, mixed>>
     */
    private function catalogoPorChave(string $tipoPessoa, int $userId): array
    {
        $porChave = [];

        foreach ($this->catalogo->grupos($tipoPessoa, $userId) as $grupo) {
            foreach ($grupo['fontes'] as $fonte) {
                if (! in_array($fonte['chave'], PatrimonioService::FONTES_BUSCA_PATRIMONIAL, true)) {
                    continue;
                }

                $porChave[$fonte['chave']] = [
                    'chave' => $fonte['chave'],
                    'nome' => $fonte['nome'],
                    'descricao' => $fonte['descricao'],
                    'preco' => (float) $fonte['preco'],
                    'cota' => $fonte['selecionavel'] ? ($fonte['cota'] ?? $fonte['cota_cartorio'] ?? null) : null,
                    // Repasse de cartório: o número é PISO de vitrine, e a tela tem de dizer
                    // "a partir de". Anunciar como preço fechado foi o que fez um cliente pagar o
                    // piso de Belo Horizonte por um documento nunca pedido (lote 297).
                    'preco_a_partir_de' => (bool) $fonte['preco_a_partir_de'],
                    'incluso_no_plano' => (bool) $fonte['incluso_no_plano'],
                    'selecionavel' => (bool) $fonte['selecionavel'],
                    'estado_label' => $fonte['estado_label'],
                    'motivo_manutencao' => $fonte['motivo_manutencao'],
                    'sensivel' => (bool) $fonte['sensivel'],
                    'orgao_nome' => $fonte['orgao_nome'],
                    'orgao_logo' => $fonte['orgao_logo'],
                    'orgao_logo_fundo' => $fonte['orgao_logo_fundo'],
                    // Repasse não recebe desconto de plano — o piso já é o mais barato que existe.
                    'preco_dinamico' => $this->registry->get($fonte['chave']) instanceof FontePrecoDinamico,
                ];
            }
        }

        return $porChave;
    }
}
