<?php

namespace App\Services\Relatorios;

use App\Services\Advocacia\CatalogoFontesAvulsas;

/**
 * Fontes do R4 (relatório do inquilino) por etapa e tipo de pessoa — §4 de
 * docs/produtos/relatorios/r4-inquilino.md.
 *
 * Mesmo contrato do `ComposicaoEssencial`: o que o catálogo não diz DISPONÍVEL agora sai do pedido e
 * volta em `indisponiveis()`, para o PDF listar como "não consultada". Em 2026-10-07 isso vale para
 * `cheque_sem_fundo` e `restricoes_socios_pj` (smokes da Sollos reprovados).
 *
 * TJ: só a certidão CÍVEL (criminal fica fora — §4.3) e a de falência para CNPJ (gatilho do §5);
 * processos de toda UF marcada SEMPRE, porque despejo é o achado central e a certidão não diz classe.
 */
class ComposicaoInquilino
{
    /** @var array<string, true> */
    private array $cortadas = [];

    public function __construct(private CatalogoFontesAvulsas $catalogo, private ComposicaoEssencial $essencial) {}

    /** Quod primeiro; sem Quod no ar, o fluxo do R1 (base privada + Receita). */
    public function identificacao(string $tipoPessoa): array
    {
        $fontes = $this->filtrar((array) config("relatorios.inquilino.composicao.identificacao.{$tipoPessoa}", []), $tipoPessoa);
        if ($tipoPessoa === 'PF' && ! in_array('cadastro_quod', $fontes, true)) {
            return $this->essencial->identificacao('PF');
        }

        return $fontes;
    }

    /**
     * Um lote por UF. A 1ª UF (a do imóvel) leva crédito, protesto, dívida e trabalhista; toda UF
     * leva o TJ cível (e falência no CNPJ).
     *
     * @param  list<string>  $ufs
     * @return array<string, list<string>>
     */
    public function principal(string $tipoPessoa, array $ufs): array
    {
        $ufs = $this->essencial->normalizarUfs($ufs);
        $base = array_merge(
            (array) config("relatorios.inquilino.composicao.credito.{$tipoPessoa}", []),
            $this->protesto($tipoPessoa),
            (array) config('relatorios.inquilino.composicao.dividas', []),
            (array) config("relatorios.inquilino.composicao.trabalhista.{$tipoPessoa}", []),
        );

        $mapa = [];
        foreach ($ufs as $i => $uf) {
            $fontes = $this->filtrar(array_merge($i === 0 ? $base : [], $this->certidoesTj($uf, $tipoPessoa)), $tipoPessoa);
            if ($fontes !== []) {
                $mapa[$uf] = $fontes;
            }
        }

        return $mapa;
    }

    /** @return array<string, list<string>> UF => fontes processuais do TJ */
    public function processos(string $tipoPessoa, array $ufs): array
    {
        $mapa = [];
        foreach ($this->essencial->normalizarUfs($ufs) as $uf) {
            $fontes = $this->essencial->processosDaUf($uf, $tipoPessoa);
            if ($fontes !== []) {
                $mapa[$uf] = $fontes;
            }
        }

        return $mapa;
    }

    public function protestosComDatas(string $tipoPessoa): ?string
    {
        $chave = (string) config('relatorios.composicao.protestos_datas', '');

        return $chave !== '' && $this->filtrar([$chave], $tipoPessoa) !== [] ? $chave : null;
    }

    /** UFs sem certidão cível nem processo online — a tela avisa antes de pagar. */
    public function ufsSemCobertura(array $ufs, string $tipoPessoa): array
    {
        return array_values(array_filter($this->essencial->normalizarUfs($ufs),
            fn (string $uf) => ! in_array(true, $this->cobertura($uf, $tipoPessoa), true)));
    }

    public function cobertura(string $uf, string $tipoPessoa): array
    {
        return [
            'certidoes' => $this->filtrar($this->certidoesTj($uf, $tipoPessoa), $tipoPessoa) !== [],
            'processos' => $this->essencial->processosDaUf($uf, $tipoPessoa) !== [],
        ];
    }

    /** Pior caso (protesto com datas incluso) — base do custo estimado e do piso de preço. */
    public function todasDoPedido(string $tipoPessoa, array $ufs): array
    {
        $todas = array_merge(
            $this->identificacao($tipoPessoa),
            $tipoPessoa === 'PF' ? $this->essencial->confirmacaoPf() : [],
            ...array_values($this->principal($tipoPessoa, $ufs)),
            ...array_values($this->processos($tipoPessoa, $ufs)),
        );
        if (($datas = $this->protestosComDatas($tipoPessoa)) !== null) {
            $todas[] = $datas;
        }

        return array_values(array_unique($todas));
    }

    /** @return list<string> */
    public function indisponiveis(): array
    {
        return array_keys($this->cortadas);
    }

    private function certidoesTj(string $uf, string $tipoPessoa): array
    {
        $certidoes = $this->essencial->certidoesTj($uf, $tipoPessoa);

        return array_merge((array) ($certidoes['civel'] ?? []), $tipoPessoa === 'PJ' ? (array) ($certidoes['falencia'] ?? []) : []);
    }

    /** Primeira fonte de protesto disponível (resumo nacional; a de SP fica de reserva). */
    private function protesto(string $tipoPessoa): array
    {
        $candidatas = (array) config('relatorios.composicao.protestos', []);
        foreach ($candidatas as $chave) {
            if ($this->disponivel((string) $chave, $tipoPessoa)) {
                return [(string) $chave];
            }
        }
        if ($candidatas !== []) {
            $this->cortadas[(string) $candidatas[0]] = true;
        }

        return [];
    }

    private function filtrar(array $chaves, string $tipoPessoa): array
    {
        $saida = [];
        foreach (array_values(array_unique(array_map('strval', $chaves))) as $chave) {
            if ($this->disponivel($chave, $tipoPessoa)) {
                $saida[] = $chave;
            } elseif ($this->catalogo->fonteDe($chave) === null || $this->catalogo->aceitaTipo($chave, $tipoPessoa)) {
                $this->cortadas[$chave] = true;
            }
        }

        return $saida;
    }

    private function disponivel(string $chave, string $tipoPessoa): bool
    {
        return in_array($chave, $this->catalogo->chavesDisponiveis(), true) && $this->catalogo->aceitaTipo($chave, $tipoPessoa);
    }
}
