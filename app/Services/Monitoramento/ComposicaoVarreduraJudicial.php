<?php

namespace App\Services\Monitoramento;

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte;
use App\Services\Consultas\Pdpj\ReservaTjpb;
use InvalidArgumentException;

/** Seleção inicial do kit. Orçamento e execução permanecem no fluxo de consultas por fontes. */
class ComposicaoVarreduraJudicial
{
    public function __construct(
        private FonteRegistry $registry,
        private CatalogoFontesAvulsas $catalogo,
        private ElegibilidadeVarreduraJudicial $elegibilidade,
    ) {}

    /**
     * `$fora`: chaves que o chamador vai tirar do plano (`api.busca_nacional.fontes_fora`). Não
     * contam como cobertura própria, então o PDPJ de reserva assume o tribunal delas.
     *
     * @param  list<string>  $fora
     */
    public function paraPessoa(string $tipoPessoa, int $userId, array $fora = [], bool $todasReservas = false): array
    {
        $tipoPessoa = strtoupper($tipoPessoa);
        if (! in_array($tipoPessoa, ['PF', 'PJ'], true)) {
            throw new InvalidArgumentException('Informe PF ou PJ para compor a varredura.');
        }

        $disponiveis = $this->catalogo->chavesDisponiveis($tipoPessoa, $userId);
        $incluidas = [];
        $pendencias = [];
        foreach ($this->registry->todas() as $fonte) {
            if (! $fonte instanceof FonteProcessual) {
                if (in_array($fonte->chave(), ['trf2_processos', 'trf5_processos', 'tjmg_processos', 'tse_processos'], true)) {
                    $pendencias[] = ['chave' => $fonte->chave(), 'motivo' => 'relacao_fora_roteador',
                        'detalhe' => config('varredura_judicial.pendencias.'.$fonte->chave())];
                }

                continue;
            }

            $prova = $this->elegibilidade->evidencia($fonte, $tipoPessoa);
            $motivo = match (true) {
                ! in_array($tipoPessoa, config('varredura_judicial.pessoas_lancamento', ['PJ']), true) => 'etapa_posterior',
                ! in_array($tipoPessoa, $fonte->aceitaPessoa(), true) => 'tipo_nao_atendido',
                ! $fonte->aceitaBuscaPorDocumento() => 'sem_descoberta_documental',
                $prova === null => 'prova_pendente',
                ! in_array($fonte->chave(), $disponiveis, true) => 'indisponivel_no_catalogo',
                default => null,
            };
            if ($motivo !== null) {
                $pendencias[] = [
                    'chave' => $fonte->chave(),
                    'motivo' => $motivo,
                    'detalhe' => config('varredura_judicial.pendencias.'.$fonte->chave())
                        ?? match ($motivo) {
                            'etapa_posterior' => 'CPF será tratado após a etapa CNPJ.',
                            'tipo_nao_atendido' => 'Esta fonte não atende o tipo de documento informado.',
                            'sem_descoberta_documental' => 'Não declara descoberta por documento; leitura por número não substitui a busca da parte.',
                            'indisponivel_no_catalogo' => 'Há prova histórica, mas a fonte não está disponível no catálogo desta conta.',
                            default => 'Conferir contrato, artefatos e prova positiva para este tipo de documento antes de incluir.',
                        },
                ];

                continue;
            }

            $incluidas[] = [
                'chave' => $fonte->chave(),
                'tribunais' => $fonte->tribunaisAtendidos(),
                'graus' => $fonte->grausAtendidos(),
                'limite' => $prova['limite'],
                'evidencia' => $prova['evidencia'],
                'reserva' => $fonte instanceof PdpjProcessosFonte && $fonte->reserva(),
                'fonte_reserva' => $fonte instanceof PdpjProcessosFonte ? $fonte : null,
            ];
        }

        // Se o PJe da PB degrada, retire a própria antes de calcular os graus. Assim a
        // regra normal seleciona a combinada uma só vez, inclusive no orçamento da Ficha.
        if ($tipoPessoa === 'PJ' && ! $todasReservas
            && ReservaTjpb::cobre(array_values(array_diff(array_column($incluidas, 'chave'), $fora)))) {
            $incluidas = array_filter($incluidas, fn (array $l) => $l['chave'] !== ReservaTjpb::DIRETA);
        }

        // PDPJ de reserva (18/11/2026, decisão do Felipe): só onde nenhuma fonte própria incluída —
        // já pronta, liberada, com prova para este tipo de pessoa e fora de `$fora` — cobre o
        // tribunal. Fonte própria caída sai do catálogo antes daqui, e a reserva assume sozinha.
        // Tribunal sem fonte própria: a reserva inteira. Com fonte própria num grau só: a variante
        // `_gN` do grau que falta (TRF5 só 2º grau → `pdpj_processos_trf5_g1`). No TJMG a combinada entra
        // junto com a própria (`advocacia.pdpj_ao_lado_da_propria`, 03/12/2026).
        $graus = [];
        foreach ($incluidas as $linha) {
            if (! $linha['reserva'] && ! in_array($linha['chave'], $fora, true)) {
                foreach ($linha['tribunais'] as $segmento) {
                    $graus[$segmento] = array_merge($graus[$segmento] ?? [], array_map('intval', $linha['graus']));
                }
            }
        }
        $incluidas = array_values(array_map(
            function (array $linha) {
                unset($linha['reserva'], $linha['fonte_reserva']);

                return $linha;
            },
            array_filter($incluidas, function (array $l) use ($graus, $todasReservas) {
                if (! $l['reserva'] || $todasReservas) {
                    return true;
                }
                foreach ($l['tribunais'] as $segmento) {
                    if ($l['fonte_reserva']->cabeComoReserva($graus[$segmento] ?? null)) {
                        return true;
                    }
                }

                return false;
            }),
        ));

        return [
            'tipo_pessoa' => $tipoPessoa,
            'fontes' => array_column($incluidas, 'chave'),
            'cobertura' => $incluidas,
            'pendencias' => $pendencias,
            'criminal_integral' => false,
        ];
    }
}
