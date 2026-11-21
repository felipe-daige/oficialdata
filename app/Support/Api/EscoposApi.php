<?php

namespace App\Support\Api;

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\Contracts\EspecificacaoApi;

/**
 * O que um token de API pode receber como escopo.
 *
 * 🔴 **Desde 2026-10-16 todo token nasce com UM escopo só, `consultas:todas`** (decisão do Felipe):
 * ele chama toda API aberta, inclusive as que abrirem depois, sem o cliente escolher. O escopo por
 * fonte limitava pouco o estrago de um token vazado — saldo pré-pago, revogação, teto de consultas
 * em andamento e a liberação de fonte sensível POR CONTA (na execução) seguem valendo — e custava
 * reemitir ou editar token a cada API nova. Token antigo, com escopo de uma fonte, continua aceito
 * para ela. A pergunta "este token chama esta API?" é {@see permite()}, num lugar só.
 *
 * O texto abaixo é o desenho anterior, que segue valendo para a lista de APIs do catálogo.
 *
 * 🔴 Escopo é POR FONTE (`consultas:pesquisa-previa-bens`), nunca por conta inteira. Cliente
 * que integrou uma consulta não ganha, de brinde, acesso às outras 87 — que é o que uma chave
 * "de conta" faria, e é exatamente por isso que a Stripe criou restricted keys e o GitHub o
 * fine-grained PAT.
 *
 * 🔴 A lista NÃO é mantida aqui. Ela deriva do {@see CatalogoApisProprias}, que já é a fonte
 * única do marketplace e da documentação. Uma segunda tabela "escopos que existem" divergiria
 * do catálogo na semana em que alguém publicasse uma API nova e esquecesse deste arquivo —
 * e o sintoma seria o pior possível: token emitido para um escopo que nenhuma rota lê.
 *
 * Ver §1.1 de docs/plataforma/api/padrao-de-implementacao.md.
 */
class EscoposApi
{
    public function __construct(
        private readonly CatalogoApisProprias $catalogo,
        private readonly CatalogoFontesAvulsas $fontes,
    ) {}

    public function prefixo(): string
    {
        return (string) config('api.tokens.escopo_prefixo', 'consultas:');
    }

    /** O escopo de todo token emitido desde 2026-10-16: toda API aberta. Não é curinga `*`. */
    public function todas(): string
    {
        return $this->prefixo().'todas';
    }

    /**
     * Este token chama esta API? `consultas:todas` ou o escopo daquela fonte (token antigo).
     * Lido pela porta (`api.escopo`), pelo acompanhamento e pelo download do documento.
     */
    public function permite(?\Laravel\Sanctum\Contracts\HasAbilities $token, string $slug): bool
    {
        return $token !== null && ($token->can($this->todas()) || $token->can($this->paraSlug($slug)));
    }

    /** `pesquisa-previa-bens` → `consultas:pesquisa-previa-bens`. */
    public function paraSlug(string $slug): string
    {
        return $this->prefixo().$slug;
    }

    /**
     * Escopos que uma conta PODE receber, indexados pelo escopo.
     *
     * 🔴 **Fonte sensível APARECE, e vem marcada.** Até 2026-08-28 ela era omitida daqui, e a
     * ausência era o mecanismo: dado pessoal sensível (LGPD art. 11) exigia finalidade declarada
     * por consulta, e um cabeçalho `Bearer` não declara finalidade nenhuma. A decisão de produto
     * de 2026-08-28 foi vender essas fontes por API, e o controle mudou de lugar em vez de sumir:
     * `finalidade` passou a ser parâmetro obrigatório nesses slugs.
     *
     * 🔴 **Em 2026-11-09 esse parâmetro foi retirado da API inteira** (decisão do Felipe), e com
     * ele o `422` que o guardava. Sobra UM controle para fonte sensível, e ele é de acesso, não de
     * propósito: a liberação por conta ({@see \App\Support\FonteSensivel::liberadaPara}), que
     * recusa com `403` antes de qualquer efeito. É por isso que `sensivel` continua voltando no
     * payload — a tela de emissão precisa avisar o que aquele token alcança.
     *
     * Omitir o escopo aqui, agora, seria pior que o gate antigo: o card estaria publicado no
     * marketplace e o cliente não conseguiria emitir token para ele — porta anunciada e trancada.
     * `sensivel` volta no payload para a tela de emissão poder avisar o que aquele token carrega.
     *
     * Estado da API (`em-construcao`) NÃO exclui: o token é credencial, não rota. Quem decide
     * se há o que chamar é a existência do endpoint — e a tela mostra o estado para que ninguém
     * emita achando que já pode integrar.
     *
     * @return array<string, array{slug: string, nome: string, estado: string, chave_fonte: string|null, sensivel: bool}>
     */
    public function emissiveis(): array
    {
        $sensiveis = $this->fontes->chavesSensiveis();

        $out = [];
        foreach ($this->catalogo->todas() as $slug => $spec) {
            /** @var EspecificacaoApi $spec */
            $chaveFonte = $spec->chaveFonte();

            $out[$this->paraSlug($slug)] = [
                'slug' => $slug,
                'nome' => $spec->nome(),
                'estado' => $spec->estado(),
                'chave_fonte' => $chaveFonte,
                'sensivel' => $chaveFonte !== null && in_array($chaveFonte, $sensiveis, true),
                // A pergunta é ROTEAMENTO ("existe endpoint?"), não publicação: é `integravel()`
                // que liga a rota, e `estado()` é só o que o card promete ao comprador.
                'disponivel' => $spec->integravel(),
            ];
        }

        return $out;
    }

    /**
     * Escopos que uma emissão NOVA pode receber — só os que têm endpoint atendendo hoje.
     *
     * Separado de `emissiveis()` de propósito: aquele é o CATÁLOGO que a tela desenha (inclusive o
     * que está em construção, desabilitado); este é a regra que o servidor aplica. A tela pode
     * mentir — um `disabled` some com um F12 —, então quem recusa é aqui.
     *
     * @return list<string>
     */
    public function chavesEmissiveis(): array
    {
        return array_keys(array_filter(
            $this->emissiveis(),
            fn (array $meta): bool => (bool) ($meta['disponivel'] ?? false),
        ));
    }

    public function emissivel(string $escopo): bool
    {
        return array_key_exists($escopo, $this->emissiveis());
    }

    /**
     * Separa o que veio da tela em (válidos, recusados). Devolver os dois é o que permite a
     * mensagem dizer QUAL escopo não existe — "seleção inválida" manda o usuário adivinhar.
     *
     * @param  list<string>  $escopos
     * @return array{validos: list<string>, recusados: list<string>}
     */
    public function separar(array $escopos): array
    {
        $emissiveis = $this->chavesEmissiveis();
        $limpos = array_values(array_unique(array_filter(array_map(
            fn ($e) => is_string($e) ? trim($e) : '',
            $escopos,
        ))));

        return [
            'validos' => array_values(array_intersect($limpos, $emissiveis)),
            'recusados' => array_values(array_diff($limpos, $emissiveis)),
        ];
    }
}
