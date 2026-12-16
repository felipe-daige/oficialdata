<?php

namespace App\Services\Relatorios;

use App\Models\RelatorioPedido;
use App\Services\Consultas\Cartorio\DocumentoSemRequerente;
use App\Support\NomeFonte;
use App\Support\PdfReport;
use App\Support\Relatorios\TextoVigia;
use App\Support\Reports\AnexosPdf;
use App\Support\Reports\ParecerPdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/**
 * Relatório final do Vigia até a escritura: a linha do tempo das rodadas, os avisos, a comparação da
 * matrícula e o que não foi conferido; a matrícula (da véspera, ou a do início) vai juntada, sem o
 * requerente. Sem semáforo: é acompanhamento, não parecer.
 */
class MontarRelatorioVigia
{
    public const AVISO = 'Este relatório acompanha o vendedor. A busca de processos por CPF ou CNPJ é amostragem: alcança o TJ do estado do imóvel e a Justiça Federal da região.';

    private const TZ = 'America/Sao_Paulo';

    public function gerar(RelatorioPedido $pedido): void
    {
        $inicio = MedicaoRelatorio::iniciar();
        [$bytes, $dados] = $this->pdf($pedido);

        $path = "arquivos/{$pedido->user_id}/vigia-escritura-{$pedido->id}.pdf";
        if (! Storage::disk('local')->put($path, $bytes)) {
            throw new \RuntimeException('Não foi possível arquivar o relatório final do vigia.');
        }

        $v = (array) data_get($pedido->composicao, 'vigia', []);
        $pedido->update([
            'status' => RelatorioPedido::STATUS_PRONTO,
            'semaforo' => null,
            'achados' => ['vigia' => ['alertas' => array_values((array) ($v['alertas'] ?? [])), 'rodadas' => count((array) ($v['rodadas'] ?? [])),
                'matricula' => $dados['matricula']]],
            'arquivo_path' => $path,
            'hash_doc' => $dados['hashDoc'],
            'paginas' => AnexosPdf::contar($bytes) ?: null,
            'concluido_em' => now(),
            'erro' => null,
        ]);
        MedicaoRelatorio::registrar($pedido, $inicio, ['medicao' => ['solicitada' => false]]);
        app(RetencaoRelatorio::class)->registrar($pedido);
        app(CoberturaRelatorio::class)->compensar($pedido);
    }

    /**
     * Os bytes do PDF e os dados que o montaram, sem gravar nada no pedido: o `gerar` grava, e o "Gerar com a minha marca"
     * da Ficha (`RelatorioComMarca`, 16/12/2026) monta de novo com a marca da imobiliária.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function pdf(RelatorioPedido $pedido): array
    {
        $dados = $this->dados($pedido);

        $caminho = AnexosPdf::caminho((string) $dados['anexo'], (int) $pedido->user_id);
        $copia = $caminho !== null ? app(DocumentoSemRequerente::class)->paraEntrega($caminho, 'registradores_matricula') : null;
        if ($copia === null) {
            // A matrícula nunca vai com o requerente: sem a cópia limpa, tenta de novo na próxima passada.
            throw new \RuntimeException('A matrícula não pôde entrar no relatório final do vigia (arquivo ou cópia sem o requerente).');
        }
        // Os documentos que os órgãos emitiram na última rodada de consultas (Felipe, 16/12/2026).
        $oficiais = app(ComprovantesOficiais::class)->dosLotes(self::ultimaRodada($pedido), (int) $pedido->user_id);
        $dados['comprovantesOficiais'] = count($oficiais);
        try {
            $bytes = AnexosPdf::juntar(ParecerPdf::render('reports.relatorio.vigia', $dados, (int) (AnexosPdf::paginas($copia) ?? 0) + array_sum(array_column($oficiais, 'paginas'))),
                [$copia, ...array_column($oficiais, 'caminho')]);
        } finally {
            if ($copia !== $caminho) {
                DocumentoSemRequerente::descartar($copia, $caminho);
            }
        }

        return [$bytes, $dados];
    }

    /** @return list<int> os lotes da consulta final; sem ela, os da última semanal; sem nenhuma, os do começo */
    private static function ultimaRodada(RelatorioPedido $pedido): array
    {
        if (($final = $pedido->lotesDa('vigia-final')) !== []) {
            return $final;
        }
        $semanais = array_values(array_filter(array_keys((array) $pedido->lotes), fn ($e) => preg_match('/^vigia-r\d+$/', (string) $e) === 1));
        natsort($semanais);

        return $semanais !== [] ? $pedido->lotesDa((string) end($semanais)) : $pedido->todosLotes();
    }

    /** O payload do PDF. Público para teste. */
    public function dados(RelatorioPedido $pedido): array
    {
        $comp = (array) ($pedido->composicao ?? []);
        $v = (array) ($comp['vigia'] ?? []);
        $m = (array) ($v['matricula'] ?? []);
        $comVespera = in_array($m['situacao'] ?? null, ['ok', 'ok_sem_leitura'], true) && filled($m['path'] ?? null);

        return [
            'comCapa' => false,
            'pedido' => $pedido,
            'imovel' => (array) data_get($comp, 'opcoes.imovel', []),
            'vendedores' => array_values(array_filter(array_map(fn ($x) => (string) ($x['nome'] ?? ''), (array) data_get($comp, 'opcoes.vendedores', [])))),
            'escrituraEm' => TextoVigia::data((string) ($v['escritura_em'] ?? '')),
            'inicioEm' => $this->dia($v['inicio_em'] ?? null),
            'encerradoEm' => $this->dia($v['encerrado_em'] ?? null),
            'rodadas' => array_map(fn (array $r) => [
                'data' => $this->dia($r['data'] ?? null),
                'rotulo' => (int) ($r['n'] ?? 0) === 0 ? 'Primeira consulta' : (! empty($r['final']) ? 'Consulta final' : 'Consulta semanal'),
                'situacao' => ($r['situacao'] ?? '') === 'parcial' ? 'Parcial' : 'Completa',
                'nao_conferidas' => array_map(fn ($f) => NomeFonte::de((string) $f), (array) ($r['nao_conferidas'] ?? [])),
            ], (array) ($v['rodadas'] ?? [])),
            'alertas' => array_map(fn (array $a) => ['data' => $this->dia($a['data'] ?? null), 'texto' => (string) $a['texto']], (array) ($v['alertas'] ?? [])),
            'matricula' => ['situacao' => $m['situacao'] ?? null, 'texto' => $this->textoMatricula($m, $comVespera)],
            // Pessoas da matrícula (14/12/2026): quem foi acompanhado no começo e na véspera, quem ficou de fora,
            // e o processo de cada ônus com a situação da última leitura.
            'acompanhados' => array_map(fn ($a) => trim((string) ($a['nome'] ?? '')).(filled($a['vinculo'] ?? null) ? ', '.$a['vinculo'] : ''), (array) ($v['pessoas_matricula'] ?? [])),
            'pessoasFora' => array_map(fn ($f) => $f + ['motivo_texto' => PessoasDaMatricula::motivoTexto($f['motivo'] ?? null)], (array) ($comp['pessoas_fora'] ?? [])),
            'processosOnus' => MontarRelatorioImovel::processosOnus(array_map(
                fn ($po) => array_replace($po, array_intersect_key((array) data_get($v, 'vistos.processos_onus.'.($po['numero'] ?? ''), []), array_flip(['situacao', 'ultima_movimentacao']))),
                (array) ($comp['processos_onus'] ?? []))),
            'anexo' => $comVespera ? (string) $m['path'] : (string) data_get($comp, 'documento.path', ''),
            'aviso' => self::AVISO,
            'corResumo' => '#1e4679',
            'hashDoc' => PdfReport::hashDocumento('relatorio', $pedido->id, $pedido->documento),
            'emitidoEm' => \App\Support\HoraBr::agora(),
            'marcaDagua' => false,
            'marcaPdf' => \App\Support\Reports\MarcaPdf::de($pedido),
        ];
    }

    private function textoMatricula(array $m, bool $comVespera): string
    {
        $inicio = ' Vale a matrícula do início, juntada a este relatório.';

        return match ($m['situacao'] ?? null) {
            'ok' => 'Matrícula conferida de novo em '.$this->dia($m['conferida_em'] ?? null).': '
                .((int) ($m['atos_novos'] ?? 0) === 0 ? 'nenhum ato novo desde a primeira consulta.' : (int) $m['atos_novos'].' ato(s) novo(s) desde a primeira consulta, nos avisos acima.')
                .' A matrícula da véspera está juntada a este relatório.',
            'ok_sem_leitura' => 'A matrícula da véspera está juntada a este relatório, mas a leitura automática não saiu: confira os atos à mão.',
            'sem_vespera' => 'A escritura ficou a menos de 7 dias do início: o cartório não aceita outro pedido da mesma matrícula nesse prazo, então vale a matrícula do início, juntada a este relatório.',
            'bloqueada' => 'A matrícula da véspera não pôde ser pedida: o cartório tinha outro pedido vigente desta matrícula. O valor dela voltou ao seu saldo.'.$inicio,
            'nao_entregue' => 'O cartório não entregou a matrícula da véspera. O valor dela voltou ao seu saldo.'.$inicio,
            'conferencia' => 'O cartório recebeu o pedido da matrícula da véspera e ainda não a entregou: ela está em conferência.'.$inicio,
            'encerrado' => 'Acompanhamento encerrado antes da véspera, a pedido. A matrícula da véspera não foi pedida e, se estava paga, o valor dela voltou ao seu saldo.'.$inicio,
            default => $comVespera ? 'A matrícula da véspera está juntada a este relatório.' : trim($inicio),
        };
    }

    private function dia(?string $iso): ?string
    {
        return filled($iso) ? CarbonImmutable::parse($iso)->setTimezone(self::TZ)->format('d/m/Y') : null;
    }
}
