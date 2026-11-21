<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Base das consultas PROCESSUAIS sobre o **PJe Consulta Pública 2.x**, lidas por HTTP da API REST.
 *
 * ## Por que herda da base do e-SAJ
 *
 * Pelo mesmo motivo do eproc: o CONTRATO do `raw` é o mesmo. O `PjeConsultaPublicaProvider` monta
 * `data[0].processos[]` no shape que o `EsajProvider` já produz, então `ProcessosDeRelacaoSimples`,
 * `PersistenciaProcessos`, o `TribunalRouter` e o `FonteTetoDeRelacao` funcionam sem uma linha nova.
 * O que muda é só o que está aqui.
 *
 * ## O que muda em relação ao e-SAJ
 *
 * | | e-SAJ | PJe 2.x |
 * |---|---|---|
 * | config | `providers.esaj.portais.{tribunal}` (um host, caderno no caminho) | `providers.pje_consulta_publica.portais.{tribunal}.{caderno}` (um host de API por grau) |
 * | página | 25 registros | **não pagina**: pede `size` alto e traz tudo numa passagem |
 * | teto | `teto_relacao.{caderno}` no tribunal | `teto_relacao` no próprio grau — **por busca**, e a janela de data passa por cima dele |
 *
 * 🔴 **O teto não se herda entre instalações desta família.** O TJDFT entrega 2.000 por busca; no
 * TRF3 o mesmo software corta em 30. Presumir o número de Brasília lá faria a fonte chamar de
 * completa uma relação que o tribunal cortou — o defeito que tirou o PJe 1.x de venda, só que com
 * a nossa assinatura em vez da dele.
 *
 * Nasceu em 2026-09-19, com o TJDFT. Ficha: `docs/plataforma/rpa/pje-consulta-publica-v2.md`.
 */
abstract class PjeConsultaPublicaProcessosFonteBase extends EsajProcessosFonteBase
{
    public function provider(): string
    {
        return 'pje_consulta_publica';
    }

    public function slug(): string
    {
        return sprintf('pje-consulta-publica/%s/%s', $this->tribunal(), $this->caderno());
    }

    /**
     * Pronta quando o portal DESTE grau está configurado e a chave foi liberada.
     *
     * Sobrescreve a base porque aqui cada grau tem host de API próprio, e porque instalação atrás
     * de bot manager (o Akamai do TRF3) não responde a HTTP: enquanto `via_navegador` estiver
     * marcado, a fonte não nasce — tribunal "coberto" que só sabe dar `retry` é pior que tribunal
     * descoberto. Mesma trava do `-cp` do TJRJ e das 44 do `pjekz`.
     */
    public function pronta(): bool
    {
        $portal = $this->portal();

        // Atrás de bot manager (Akamai do TRF3) a fonte só nasce com a ponte do navegador de pé
        // (16/11/2026); sem ela só saberia dar `retry`.
        if (($portal['via_navegador'] ?? false) === true
            && ! app(\App\Services\Consultas\PjeLegado\PonteNavegadorPje::class)->disponivel()) {
            return false;
        }

        return (string) ($portal['url'] ?? '') !== ''
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    /** O teto MEDIDO deste grau, ou `null` quando ninguém mediu. */
    public function tetoDaRelacao(): ?int
    {
        $teto = (int) ($this->portal()['teto_relacao'] ?? 0);

        return $teto > 0 ? $teto : null;
    }

    /**
     * Tudo numa passagem: o `size` alto da busca substitui a paginação.
     *
     * ⚠️ O default da origem é 30, e foi ele que criou a lenda do "teto de 30" na família 1.x.
     * `size` é limite, não enchimento — alvo com 2 processos devolve 2.
     */
    public function paginasPorChamada(): int
    {
        return (int) ($this->portal()['tamanho_busca'] ?? config('consultas.providers.pje_consulta_publica.tamanho_busca', 2000));
    }

    /**
     * Reescreve a frase do teto quando a busca precisou da SEGUNDA janela.
     *
     * 🔴 A frase da base ("este tribunal limita a busca a N processos por consulta") fica FALSA
     * depois da soma: `N` passa a ser o que reunimos (3.892 no alvo medido), não o corte da origem
     * (2.000). Dizer ao cliente que o tribunal corta em 3.892 seria inventar um número do tribunal
     * — e é o tipo exato de afirmação que esta família existe para não fazer.
     */
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $bloco = parent::normalizar($raw, $status);
        $janela = ($raw['data'][0] ?? [])['janela_recente'] ?? null;

        if ($status !== 'sucesso' || ! is_array($janela) || ! isset($bloco[$this->chave()])) {
            return $bloco;
        }

        $dados = $bloco[$this->chave()];
        $dados['janela_recente'] = $janela;
        $dados['mensagem'] = sprintf(
            'Este tribunal devolve no máximo %d processos por busca e começa sempre pelos mais antigos, '
            .'e este alvo passou desse limite. Para o recente não ficar de fora, a busca foi refeita '
            .'filtrando as autuações desde %s (%d meses), e os conjuntos foram somados: %d processos '
            .'distintos, %d deles vindos dessa passagem. %s',
            (int) ($janela['teto_por_busca'] ?? 0),
            \App\Support\DataBr::formatar((string) ($janela['desde'] ?? '')) ?? (string) ($janela['desde'] ?? ''),
            (int) ($janela['meses'] ?? 0),
            (int) ($dados['total_registros'] ?? 0),
            (int) ($janela['acrescentados'] ?? 0),
            // 🔴 Duas frases DIFERENTES, porque são duas situações diferentes para quem decide:
            // com a janela cabendo, o período recente está COMPLETO e só o passado remoto falta;
            // sem caber, falta processo recente também — e isso não pode sair no mesmo tom.
            ($janela['acervo_excede'] ?? false)
                ? 'Mesmo assim a origem cortou: há processos recentes que ela não entrega nesta consulta, '
                    .'e o acervo do alvo neste tribunal é MAIOR que o listado.'
                : 'O período recente veio completo; o que falta é acervo antigo, além do corte da origem.',
        );

        $bloco[$this->chave()] = $dados;

        return $bloco;
    }

    /**
     * A origem nomeia os POLOS, não os papéis processuais — e é assim que os polos entram em
     * `dadosProcessoDe()`. Traduzir "polo ativo" para "autor" inventaria o papel numa execução,
     * num cumprimento de sentença ou num recurso, onde ele é outro.
     */
    protected function chavesPolo(): array
    {
        return ['polo ativo', 'polo passivo'];
    }

    /**
     * `classe_sigla` é dado da linha; `colegiado` é o nome da câmara no 2º grau — nenhum dos dois
     * tem coluna própria, e os dois são o que o advogado reconhece.
     */
    protected function chavesExtras(): array
    {
        return array_merge(parent::chavesExtras(), [
            'classe_sigla', 'colegiado',
            // Advogados com OAB e as peças públicas do processo — dado que a ficha entrega de
            // graça e que o resumo descartaria.
            'advogados_ativo', 'advogados_passivo', 'documentos',
        ]);
    }

    /** @return array<string, mixed> */
    private function portal(): array
    {
        $portal = config('consultas.providers.pje_consulta_publica.portais.'.$this->tribunal().'.'.$this->caderno());

        return is_array($portal) ? $portal : [];
    }
}
