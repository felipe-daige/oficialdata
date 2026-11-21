<?php

namespace App\Services\Api;

/**
 * Base das APIs de CONSULTA PROCESSUAL sobre o **eproc** — a relação de processos de uma parte,
 * lida direto do portal público do tribunal.
 *
 * ## Por que herda da base do e-SAJ em vez de repeti-la
 *
 * Porque a camada de fonte faz o mesmo: `EprocProcessosFonteBase extends EsajProcessosFonteBase`.
 * O envelope entregue é o MESMO (`status_consulta`, `total_processos`, `processos[]` com partes e
 * movimentações, `janela_movimentacoes`), e um segundo texto descrevendo o mesmo contrato só
 * criaria dois lugares para ele divergir. O que esta classe acrescenta é o que o eproc tem a mais.
 *
 * ## O que o eproc entrega a mais, e por que ele é a porta certa em MG
 *
 * Medido em 2026-09-14 (TJMG) e 2026-09-02 (TRF6), contra as outras portas do mesmo tribunal:
 *
 * | | PJe 1.x | **eproc** | `www4` clássico |
 * |---|---|---|---|
 * | busca por CPF/CNPJ | para em **30**, os mais ANTIGOS | **sim, e por OAB** | não — só comarca + número |
 * | movimentações | janela declarada | **a trilha inteira** | — |
 * | prazo | ❌ | **escrito no evento** (início e fim) | — |
 *
 * 🔴 **A linha do prazo é a que mais importa comercialmente:** até então a detecção de prazo só
 * funcionava no e-SAJ. No eproc a própria origem declara início e fim da contagem.
 *
 * ## Custo, e por que não é R$ 0 como as e-SAJ
 *
 * Um token de captcha por consulta (~R$ 0,015), regra da família em
 * {@see \App\Services\Consultas\Fontes\Advocacia\EprocProcessosFonteBase}. Continua caminho NOSSO:
 * não há provedor de dados na frente, e por isso a faixa de preço é a própria
 * ({@see \App\Support\Api\FaixaPrecoApi}).
 *
 * ## `chaveFonte()` é declarada, não derivada
 *
 * A base do e-SAJ monta a chave como `{tribunal}_esaj_{grau}_grau`. No eproc o padrão é
 * `{tribunal}_eproc_{grau}_grau`, mas há exceção viva: o 1º grau do TRF6 é `trf6_eproc_processos`,
 * nome anterior à existência da fonte de 2º grau. Derivar com um `str_replace` acertaria a maioria
 * e erraria essa — e o erro seria silencioso (spec publicada apontando para fonte que não existe,
 * `null` no `FonteRegistry`). Cada classe declara a sua.
 */
abstract class EspecificacaoEprocProcessos extends EspecificacaoEsajProcessos
{
    /**
     * 🔴 **Toda subclasse DECLARA a sua `chaveFonte()`** — ver o cabeçalho.
     *
     * Não dá para marcá-la `abstract` aqui: ela já é concreta na base do e-SAJ, e PHP recusa
     * reabstratar método herdado (`Cannot make non abstract method … abstract`). Quem esquecer o
     * override herda `{tribunal}_esaj_{grau}_grau`, que não existe para nenhum eproc — e aí o
     * `FonteRegistry` devolve `null`. O teste `publica specs coerentes: slug estável, fonte real e
     * estado válido` (`CatalogoApisPropriasTest`) é o que pega isso, e pega na primeira execução.
     */
    public function estado(): string
    {
        return self::BETA;
    }

    /**
     * 🔴 Nasce `false` como manda a base: publicar a spec publica o CARD. Quem abre a porta é a
     * subclasse, depois do smoke que prova a porta — não este arquivo.
     */
    public function integravel(): bool
    {
        return false;
    }

    public function resumo(): string
    {
        return sprintf(
            'Relação de processos de um CPF/CNPJ no %dº grau do %s, com partes, andamento, teor dos atos e o prazo declarado pela origem.',
            $this->grau(),
            strtoupper($this->tribunal()),
        );
    }

    /**
     * As notas comuns do eproc. A subclasse acrescenta as do tribunal com `array_merge`.
     *
     * @return list<array{titulo: string, nivel: string, paragrafos: list<string>}>
     */
    protected function notasDoEproc(): array
    {
        $teto = app(\App\Services\Consultas\FonteRegistry::class)
            ->get((string) $this->chaveFonte())?->tetoDaRelacao();

        $notas = [
            [
                'titulo' => 'O prazo vem escrito no evento',
                'nivel' => 'info',
                'paragrafos' => [
                    'Quando o ato tem prazo, o texto do evento declara a data inicial e a final da '
                        .'contagem, e elas vêm dentro de `processos[].movimentacoes[]`. Não é cálculo nosso: '
                        .'é o que o tribunal escreveu.',
                    'Isso não dispensa a sua conferência. A origem publica o prazo do ato; feriado local, '
                        .'suspensão e segredo de justiça continuam sendo leitura de quem acompanha o feito.',
                ],
            ],
        ];

        if ($teto !== null) {
            $notas[] = [
                'titulo' => 'A relação tem teto, e o teto é da ORIGEM',
                'nivel' => 'critico',
                'paragrafos' => [
                    sprintf(
                        'O portal lista no máximo %s processos por documento e ESCREVE esse limite na '
                            .'própria página. Documento de parte muito grande bate no teto, e o que ficou de '
                            .'fora não existe para esta consulta — não é página a mais para pedir.',
                        number_format($teto, 0, ',', '.'),
                    ),
                    'Compare `total_processos` com o teto antes de concluir que a relação é completa. Bater '
                        .'no número exato é sinal de corte, não de coincidência.',
                ],
            ];
        }

        return $notas;
    }
}
