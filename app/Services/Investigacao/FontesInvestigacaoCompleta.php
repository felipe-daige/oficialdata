<?php

namespace App\Services\Investigacao;

use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Support\Api\PrecoBuscaNacional;
use Illuminate\Support\Collection;

/**
 * Resolve o conjunto de fontes que a "Investigação completa" (Raio-X) dispara em lote sobre um alvo.
 *
 * Regra num LUGAR só e FAIL-CLOSED: a porta é a allowlist `config('investigacao.raio_x_fontes')`
 * (por tipo de pessoa); chave fora dela nunca entra, mesmo que o catálogo a tenha. Dentro da
 * allowlist, só sai o que a conta pode mesmo disparar agora — `selecionavel` do
 * `CatalogoFontesAvulsas::grupos()`, que já resolve tipo de pessoa, 1º depósito e pausa. O preço, o
 * "incluso no plano" e o "sensível" vêm prontos do catálogo, para a tela não recalcular cota.
 *
 * Não recebe o documento de propósito: a elegibilidade e o preço deste conjunto dependem da conta e
 * do tipo de pessoa, não do CPF/CNPJ específico. A execução (e a cobrança) continua no executor
 * canônico `ConsultaController::executarFontes`.
 */
class FontesInvestigacaoCompleta
{
    public function __construct(private readonly CatalogoFontesAvulsas $catalogo) {}

    /**
     * Conjunto BASE do raio-x: a allowlist, na ordem dela, só o que a conta pode disparar agora.
     *
     * @return list<array{chave: string, titulo: string, preco: float, cota: ?array, incluso_no_plano: bool, sensivel: bool}>
     */
    public function para(User $user, string $tipoPessoa, bool $comRestritas = false): array
    {
        $permitidas = $this->allowlist($tipoPessoa);

        if ($permitidas === []) {
            return [];
        }

        $disponiveis = $this->catalogoPorChave($user, $tipoPessoa);

        $plano = [];

        foreach ($permitidas as $chave) {
            $fonte = $disponiveis->get($chave);

            if (! is_array($fonte) || (! ($fonte['selecionavel'] ?? false) && ! ($comRestritas && ($fonte['estado'] ?? null) === 'restrita'))) {
                continue;
            }

            $plano[] = $this->mapa($chave, $fonte);
        }

        return $plano;
    }

    /**
     * Extras blast-safe que o usuário pode MARCAR para complementar o raio-x (processos, protestos
     * etc.). FAIL-CLOSED pela mesma allowlist: sem raio-x configurado, não há "fora da base" a
     * oferecer. Entra a fonte selecionável que está FORA da allowlist, não pede dado além do
     * documento (`requisitos_pf`/`requisitos_alvo` vazios), não é cartório/emolumento
     * (`preco_a_partir_de`) e não é orçamento sob consulta (`preco_sob_consulta`). Ordem = catálogo.
     *
     * @return list<array{chave: string, titulo: string, preco: float, cota: ?array, incluso_no_plano: bool, sensivel: bool}>
     */
    public function opcionais(User $user, string $tipoPessoa, bool $comRestritas = false): array
    {
        // Curadoria: a lista e a ORDEM vêm da allowlist `raio_x_opcionais` (fail-closed). Sem isto,
        // `opcionais()` devolvia TODO o catálogo blast-safe (116 fontes) — um despejo. O filtro
        // blast-safe continua, para que uma chave curada que passe a pedir dado/emolumento não entre.
        $curadas = array_values((array) config('investigacao.raio_x_opcionais.'.$tipoPessoa, []));

        if ($curadas === []) {
            return [];
        }

        $disponiveis = $this->catalogoPorChave($user, $tipoPessoa);
        $extras = [];

        foreach ($curadas as $chave) {
            $fonte = $disponiveis->get($chave);

            if (! is_array($fonte) || (! ($fonte['selecionavel'] ?? false) && ! ($comRestritas && ($fonte['estado'] ?? null) === 'restrita'))) {
                continue;
            }

            if (($fonte['requisitos_pf'] ?? []) !== [] || ($fonte['requisitos_alvo'] ?? []) !== []) {
                continue; // pede dado além do documento — o lote não tem
            }

            if (($fonte['preco_a_partir_de'] ?? false) || ($fonte['preco_sob_consulta'] ?? false)) {
                continue; // cartório/emolumento ou orçamento — fora do lote
            }

            $extras[] = $this->mapa((string) $chave, $fonte);
        }

        return $extras;
    }

    /**
     * Item SINTÉTICO "Busca processual nacional" para o grupo "Adicionar mais". Não vem do catálogo
     * por-fonte (é multi-tribunal, preço único); o gate (admin/user 1) é aplicado por quem chama,
     * sobre o ATOR — aqui só o preço, que é da CONTA (`$dono`), via {@see PrecoBuscaNacional}.
     *
     * @return array{chave: string, titulo: string, descricao: string, preco: float, cota: ?array, incluso_no_plano: bool, sensivel: bool, especial: true}
     */
    public function ofertaBuscaNacional(User $dono): ?array
    {
        $ator = \App\Support\FonteSensivel::ator();
        if ($ator === null) {
            return null;
        }
        $chave = \App\Support\FonteSensivel::BUSCA_NACIONAL;
        if (! \App\Support\FonteSensivel::restrita($chave)) {
            return $this->itemBuscaNacional($dono);
        }
        $conta = $dono->ownedAccount?->id;
        if (isset(\App\Support\Api\CortesiaBuscaNacional::mapa()[$conta])) {
            return null;
        }

        return \App\Support\FonteSensivel::ofertaRestrita('Busca Processual Nacional') + [
            'chave' => $chave, 'titulo' => 'Busca Processual Nacional',
            'descricao' => 'Processos em todos os tribunais pelo CPF ou CNPJ.',
            'tipos_pessoa' => ['PF', 'PJ'], 'selecionavel' => false,
        ];
    }

    public function itemBuscaNacional(User $dono): array
    {
        $cotacao = PrecoBuscaNacional::cotar($dono, [PrecoBuscaNacional::CHAVE_COTA]);

        return [
            'chave' => 'busca_processual_nacional',
            'titulo' => 'Busca processual nacional',
            'descricao' => 'Processos em todos os tribunais pelo CPF ou CNPJ.',
            'preco' => $cotacao['coberta'] ? 0.0 : (float) $cotacao['total'],
            'incluso_no_plano' => (bool) $cotacao['coberta'],
            // Fora da cota: o card do catálogo o mostra riscado ao lado do "R$ 0,00 na cota".
            'preco_tabela' => PrecoBuscaNacional::precoForaDaCota($dono),
            // Acordo de cota mensal: o card mostra o contador da cota, como as outras (16/12/2026).
            'cota' => $cotacao['motivo'] !== 'cortesia' && app(\App\Services\Consultas\FranquiaCota::class)->buscaUsaCota($dono)
                ? \App\Support\Consultas\ContadorCota::de($dono, \App\Support\Consultas\EixoFranquia::CONSULTAS, 1, PrecoBuscaNacional::precoForaDaCota($dono))
                : null,
            'sensivel' => true,
            'especial' => true,
        ];
    }

    /** @return list<string> */
    private function allowlist(string $tipoPessoa): array
    {
        return array_values((array) config('investigacao.raio_x_fontes.'.$tipoPessoa, []));
    }

    /** @return Collection<string, array<string, mixed>> */
    private function catalogoPorChave(User $user, string $tipoPessoa): Collection
    {
        return (new Collection($this->catalogo->grupos($tipoPessoa, $user->id)))
            ->flatMap(fn (array $grupo): array => $grupo['fontes'] ?? [])
            ->keyBy('chave');
    }

    /**
     * @param  array<string, mixed>  $fonte
     * @return array{chave: string, titulo: string, preco: float, cota: ?array, incluso_no_plano: bool, sensivel: bool}
     */
    private function mapa(string $chave, array $fonte): array
    {
        if (($fonte['estado'] ?? null) === 'restrita') {
            return array_intersect_key($fonte, array_flip(['chave', 'estado', 'estado_label', 'pedir_acesso_url']))
                + ['titulo' => $fonte['nome']];
        }

        return [
            'chave' => $chave,
            'titulo' => (string) ($fonte['nome'] ?? $chave),
            'preco' => (float) ($fonte['preco'] ?? 0.0),
            'cota' => $fonte['cota'] ?? null,
            'incluso_no_plano' => (bool) ($fonte['incluso_no_plano'] ?? false),
            'sensivel' => (bool) ($fonte['sensivel'] ?? false),
        ];
    }
}
