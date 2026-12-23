<?php

namespace App\Services\Relatorios;

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Contracts\FonteProcessual;

/**
 * Quais fontes cada etapa do Essencial roda, para um tipo de pessoa e um conjunto de UFs.
 *
 * Lê `config/relatorios.php` e corta pelo que o catálogo diz estar DISPONÍVEL agora: fonte
 * pausada, despublicada ou fora do ar sai do pedido e é devolvida em `indisponiveis()` — o PDF a
 * lista como "não consultada" e ela não acende o semáforo (não é culpa do alvo, nem resposta).
 *
 * 🔴 Uma regra só para quem compõe e quem precifica: o custo estimado do orçamento e o lote que o
 * job abre saem daqui, então o número mostrado e o trabalho feito não divergem.
 */
class ComposicaoEssencial
{
    /** @var list<string>|null */
    private ?array $disponiveis = null;

    /** @var array<string, true> */
    private array $cortadas = [];

    public function __construct(private CatalogoFontesAvulsas $catalogo) {}

    /** Para teste e para fixar a vitrine num instante: as chaves que contam como disponíveis. */
    public function comDisponiveis(array $chaves): static
    {
        $this->disponiveis = array_values(array_map('strval', $chaves));

        return $this;
    }

    /** @return list<string> */
    public function identificacao(string $tipoPessoa, string $tipo = 'essencial'): array
    {
        return $this->filtrar(array_merge(
            (array) config("relatorios.composicao.identificacao.{$tipoPessoa}", []),
            $tipo === 'completo' ? (array) config("relatorios.completo.composicao.identificacao.{$tipoPessoa}", []) : [],
        ), $tipoPessoa);
    }

    /** @return list<string> */
    public function confirmacaoPf(): array
    {
        return $this->filtrar((array) config('relatorios.composicao.confirmacao_pf', []), 'PF');
    }

    /** A consulta de protesto COM datas, quando disponível — roda só se o resumo deu positivo. */
    public function protestosComDatas(string $tipoPessoa): ?string
    {
        $chave = (string) config('relatorios.composicao.protestos_datas', '');

        return $chave !== '' && $this->filtrar([$chave], $tipoPessoa) !== [] ? $chave : null;
    }

    public function buscaPorNome(): ?string
    {
        $chave = (string) config('relatorios.composicao.busca_por_nome', '');

        return $chave !== '' && $this->filtrar([$chave], 'PF') !== [] ? $chave : null;
    }

    /**
     * Lote por UF da etapa principal. A UF BASE leva tudo (federais, estaduais da sede, dívidas,
     * sanções) mais as certidões do TJ dela; as outras levam só o TJ. Um lote por UF porque o motor
     * grava um resultado por alvo por lote, e a UF é atributo do alvo.
     *
     * @param  list<string>  $ufs
     * @return array<string, list<string>> UF => fontes
     */
    public function principal(string $tipoPessoa, string $ufBase, array $ufs, string $tipo = 'essencial'): array
    {
        $ufBase = strtoupper($ufBase);
        $base = array_merge(
            (array) config("relatorios.composicao.federais.{$tipoPessoa}", []),
            (array) config("relatorios.composicao.estaduais.{$tipoPessoa}", []),
            (array) config("relatorios.composicao.dividas.{$tipoPessoa}", []),
            $this->protestoCandidato($tipoPessoa),
            $tipo === 'completo' ? (array) config("relatorios.completo.composicao.credito.{$tipoPessoa}", []) : [],
            (array) config("relatorios.composicao.sancoes.{$tipoPessoa}", []),
        );

        $lotes = [];
        $ufs = $this->normalizarUfs($ufs);

        $lotes[$ufBase] = $this->filtrar(array_merge(
            $base,
            in_array($ufBase, $ufs, true) ? $this->certidoesTjCruas($ufBase, $tipoPessoa) : [],
        ), $tipoPessoa);

        foreach ($ufs as $uf) {
            if ($uf === $ufBase) {
                continue;
            }
            $fontes = $this->filtrar($this->certidoesTjCruas($uf, $tipoPessoa), $tipoPessoa);
            if ($fontes !== []) {
                $lotes[$uf] = $fontes;
            }
        }

        return $lotes;
    }

    /**
     * Certidões do TJ da UF, por natureza (cível, criminal, falência), já filtradas.
     *
     * @return array<string, list<string>>
     */
    public function certidoesTj(string $uf, string $tipoPessoa): array
    {
        $porNatureza = (array) config('relatorios.tj.'.strtoupper($uf).'.certidoes', []);
        $saida = [];
        foreach (['civel', 'criminal', 'falencia'] as $natureza) {
            if (! $this->naturezaSeAplica($natureza, $tipoPessoa)) {
                continue;
            }
            $saida[$natureza] = $this->filtrar($this->semAsSoPj((array) ($porNatureza[$natureza] ?? []), $tipoPessoa), $tipoPessoa);
        }

        return $saida;
    }

    /** @return list<string> */
    public function processosDaUf(string $uf, string $tipoPessoa): array
    {
        return $this->processosPorDocumento((array) config('relatorios.tj.'.strtoupper($uf).'.processos', []), $tipoPessoa);
    }

    /** @return list<string> */
    public function processosFederais(string $uf, string $tipoPessoa): array
    {
        return $this->processosPorDocumento((array) config('relatorios.trf_processos.'.strtoupper($uf), []), $tipoPessoa);
    }

    private function processosPorDocumento(array $chaves, string $tipoPessoa): array
    {
        return array_values(array_filter($this->filtrar($chaves, $tipoPessoa), function (string $chave) {
            $fonte = $this->catalogo->fonteDe($chave);

            // Consulta por número continua disponível no catálogo, mas não descobre a parte do relatório.
            return ! ($fonte instanceof FonteProcessual) || $fonte->aceitaBuscaPorDocumento();
        }));
    }

    /**
     * O que a UF oferece online agora. A tela avisa ANTES do pagamento; o PDF repete.
     *
     * @return array{certidoes: bool, processos: bool}
     */
    public function cobertura(string $uf, string $tipoPessoa): array
    {
        $certidoes = array_merge(...array_values($this->certidoesTj($uf, $tipoPessoa) ?: [[]]));

        return [
            'certidoes' => $certidoes !== [],
            'processos' => $this->processosDaUf($uf, $tipoPessoa) !== [],
        ];
    }

    /**
     * @param  list<string>  $ufs
     * @return list<string>
     */
    public function ufsSemCobertura(array $ufs, string $tipoPessoa): array
    {
        return array_values(array_filter(
            $this->normalizarUfs($ufs),
            fn (string $uf) => ! in_array(true, $this->cobertura($uf, $tipoPessoa), true),
        ));
    }

    /**
     * Toda fonte que o pedido PODE rodar (processos inclusos, no pior caso) — base do custo estimado.
     *
     * @param  list<string>  $ufs
     * @return list<string>
     */
    public function todasDoPedido(string $tipoPessoa, string $ufBase, array $ufs, string $tipo = 'essencial'): array
    {
        $todas = array_merge(
            $this->identificacao($tipoPessoa, $tipo),
            $tipoPessoa === 'PF' ? $this->confirmacaoPf() : [],
            ...array_values($this->principal($tipoPessoa, $ufBase, $ufs, $tipo)),
        );
        foreach ($this->normalizarUfs($ufs) as $uf) {
            $todas = array_merge($todas, $this->processosDaUf($uf, $tipoPessoa), $this->processosFederais($uf, $tipoPessoa));
        }

        return array_values(array_unique($todas));
    }

    public function scoreDisponivel(string $tipoPessoa): bool
    {
        return $this->disponivel($tipoPessoa === 'PF' ? 'credito_score_pf' : 'credito_score_pj', $tipoPessoa);
    }

    /**
     * Fontes da configuração que ficaram de fora por indisponibilidade em alguma chamada anterior.
     *
     * @return list<string>
     */
    public function indisponiveis(): array
    {
        return array_keys($this->cortadas);
    }

    /** @return list<string> */
    public function normalizarUfs(array $ufs): array
    {
        return array_values(array_unique(array_filter(
            array_map(fn ($uf) => strtoupper(trim((string) $uf)), $ufs),
            fn (string $uf) => in_array($uf, self::UFS, true),
        )));
    }

    public const UFS = [
        'AC', 'AL', 'AM', 'AP', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA', 'PB', 'PE',
        'PI', 'PR', 'RJ', 'RN', 'RO', 'RR', 'RS', 'SC', 'SE', 'SP', 'TO',
    ];

    /** @return list<string> */
    private function certidoesTjCruas(string $uf, string $tipoPessoa): array
    {
        $porNatureza = (array) config('relatorios.tj.'.strtoupper($uf).'.certidoes', []);
        $saida = [];
        foreach (['civel', 'criminal', 'falencia'] as $natureza) {
            if ($this->naturezaSeAplica($natureza, $tipoPessoa)) {
                $saida = array_merge($saida, (array) ($porNatureza[$natureza] ?? []));
            }
        }

        return $this->semAsSoPj($saida, $tipoPessoa);
    }

    /**
     * Certidão que a fonte já emite para CPF e os relatórios ainda pedem só para CNPJ
     * (`relatorios.tj_certidoes_so_pj`). Sai antes do filtro: não é indisponível, não se aplica.
     *
     * @param  list<string>  $chaves
     * @return list<string>
     */
    private function semAsSoPj(array $chaves, string $tipoPessoa): array
    {
        return $tipoPessoa === 'PF'
            ? array_values(array_diff($chaves, (array) config('relatorios.tj_certidoes_so_pj', [])))
            : $chaves;
    }

    /** §4.2: criminal só para pessoa; falência só para empresa. */
    private function naturezaSeAplica(string $natureza, string $tipoPessoa): bool
    {
        return match ($natureza) {
            'criminal' => $tipoPessoa === 'PF',
            'falencia' => $tipoPessoa === 'PJ',
            default => true,
        };
    }

    /** A primeira fonte de protesto disponível para o tipo (as outras ficam de reserva). */
    private function protestoCandidato(string $tipoPessoa): array
    {
        $candidatas = (array) config('relatorios.composicao.protestos', []);
        foreach ($candidatas as $chave) {
            if ($this->disponivel((string) $chave, $tipoPessoa)) {
                return [(string) $chave];
            }
        }

        // Nenhuma de pé: o PDF precisa dizer que protesto não foi consultado, não omitir o tema.
        if ($candidatas !== []) {
            $this->cortadas[(string) $candidatas[0]] = true;
        }

        return [];
    }

    /**
     * @param  list<string>  $chaves
     * @return list<string>
     */
    private function filtrar(array $chaves, string $tipoPessoa): array
    {
        $saida = [];
        foreach (array_values(array_unique(array_map('strval', $chaves))) as $chave) {
            if ($this->disponivel($chave, $tipoPessoa)) {
                $saida[] = $chave;
            } elseif ($this->cabeNoTipo($chave, $tipoPessoa)) {
                $this->cortadas[$chave] = true;
            }
        }

        return $saida;
    }

    private function disponivel(string $chave, string $tipoPessoa): bool
    {
        $this->disponiveis ??= $this->catalogo->chavesDisponiveis();

        return in_array($chave, $this->disponiveis, true) && $this->catalogo->aceitaTipo($chave, $tipoPessoa);
    }

    /**
     * Só fonte do tipo certo conta como "cortada": a de PJ não é indisponível para CPF, ela não se
     * aplica. Fonte fora do registry (pausada e desregistrada) conta — ela deveria rodar e não roda.
     */
    private function cabeNoTipo(string $chave, string $tipoPessoa): bool
    {
        return $this->catalogo->fonteDe($chave) === null || $this->catalogo->aceitaTipo($chave, $tipoPessoa);
    }
}
