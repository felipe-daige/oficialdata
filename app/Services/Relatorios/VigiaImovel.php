<?php

namespace App\Services\Relatorios;

use App\Jobs\EnviarAvisoWhatsappJob;
use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaResultado;
use App\Models\MatriculaLeitura;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Cartorio\LeituraMatriculaService;
use App\Services\Consultas\FonteRegistry;
use App\Support\Relatorios\AgendaVigia;
use App\Support\Relatorios\TextoVigia;
use App\Support\Whatsapp\AvisoWhatsapp;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Vigia até a escritura (modo `vigia` do relatório do imóvel; spec local 2026-12-08-vigia-escritura-design.md).
 *
 * O início é o pipeline do R2 (matrícula, leitura, lotes do vendedor); a montagem vira a BASE e o pedido
 * fica `vigiando`, etapa `vigia`. Daí em diante {@see andar()} faz as rodadas semanais, a véspera e o PDF.
 *
 * Estado em `composicao.vigia`:
 * - `base` e `vistos`: por vendedor, `processos` (número CNJ em dígitos => dados) e `protestos` (chave =>
 *   dados com `quantidade`); e `atos` da matrícula. `vistos` é a união de tudo que já apareceu: nada
 *   dali vira alerta de novo.
 * - `rodadas[]`: `{n, data, situacao (base|ok|parcial), nao_conferidas}`; `alertas[]`: `{id, tipo,
 *   vendedor, texto, data}`, nunca com CPF/CNPJ.
 */
class VigiaImovel
{
    private const TZ = 'America/Sao_Paulo';

    /** Motivos de estorno da matrícula da véspera: `cartorio_reembolso_*` volta inteiro ao cliente do parceiro. */
    public const ESTORNO_VESPERA = 'cartorio_reembolso_vigia_vespera';

    public const ESTORNO_DIFERENCA = 'cartorio_reembolso_vigia_diferenca';

    public function __construct(
        private ChavesVigia $chaves,
        private LoteRelatorio $lotes,
        private ComposicaoImovel $composicao,
        private PedidoRelatorioImovel $pedidos,
    ) {}

    public function iniciar(RelatorioPedido $pedido): void
    {
        $comp = (array) ($pedido->composicao ?? []);
        $opcoes = (array) ($comp['opcoes'] ?? []);

        $vendedores = [];
        $nao = [];
        foreach ((array) ($comp['pessoas'] ?? []) as $p) {
            if (($p['papel'] ?? null) !== 'vendedor') {
                continue;
            }
            $r = $this->consultaDaPessoa((array) ($p['lotes'] ?? []), $this->fontesDe($p));
            $vendedores[(int) ($p['indice'] ?? count($vendedores))] = ['nome' => (string) ($p['nome'] ?? ''), 'processos' => $r['processos'], 'protestos' => $r['protestos']];
            $nao = array_merge($nao, $r['nao_conferidas']);
        }

        $leitura = ! empty($comp['leitura_id']) ? MatriculaLeitura::find($comp['leitura_id']) : null;
        $base = ['vendedores' => $vendedores, 'atos' => $leitura?->concluida() ? $this->chaves->atos((array) $leitura->leitura) : []];

        $inicio = CarbonImmutable::parse($pedido->created_at ?? now())->utc();
        $vespera = AgendaVigia::vespera(CarbonImmutable::parse((string) $opcoes['escritura_em']));

        $comp['vigia'] = [
            'inicio_em' => $inicio->toIso8601String(),
            'escritura_em' => (string) $opcoes['escritura_em'],
            'vespera_em' => $vespera->toIso8601String(),
            'proxima_rodada' => AgendaVigia::proximaRodada($inicio, $vespera)?->toIso8601String(),
            'tentativas' => 0,
            'base' => $base,
            'vistos' => $base,
            'rodadas' => [['n' => 0, 'data' => now()->toIso8601String(), 'situacao' => 'base', 'nao_conferidas' => array_values(array_unique($nao))]],
            'alertas' => [],
            'seq' => 0,
        ];
        $pedido->update([
            'composicao' => $comp,
            'status' => RelatorioPedido::STATUS_VIGIANDO,
            'etapa' => RelatorioPedido::ETAPA_VIGIA,
            'etapa_iniciada_em' => now(),
            'erro' => null,
        ]);
    }

    /**
     * Rodadas semanais, véspera e relatório final. Um passo por chamada; quem acorda é o
     * `relatorios:vigiar` (de hora em hora) e a própria espera dos lotes.
     *
     * 🔴 Trava por pedido: o job da espera e o da agenda podem chegar juntos, e duas rodadas abertas
     * pagariam o protesto duas vezes.
     */
    public function andar(RelatorioPedido $pedido): void
    {
        Cache::lock('relatorio-vigia:'.$pedido->id, 300)->get(function () use ($pedido) {
            $pedido = $pedido->fresh();
            if ($pedido === null || $pedido->status !== RelatorioPedido::STATUS_VIGIANDO) {
                return;
            }
            $v = (array) data_get($pedido->composicao, 'vigia', []);

            if (! empty($v['aberta'])) {
                if (! $this->lotes->fechados($pedido->lotesDa((string) $v['aberta']['etapa']))) {
                    $this->esperar($pedido, 60);

                    return;
                }
                $this->apurar($pedido);
                if (! empty($v['aberta']['final'])) {
                    $this->esperar($pedido, 5);
                }

                return;
            }

            if (CarbonImmutable::parse((string) $v['vespera_em'])->lte(now())) {
                $this->vespera($pedido);

                return;
            }

            $proxima = $v['proxima_rodada'] ?? null;
            if ($proxima !== null && CarbonImmutable::parse($proxima)->lte(now())) {
                $this->abrirRodada($pedido, count((array) ($v['rodadas'] ?? [])));
            }
        });
    }

    /**
     * Véspera: rodada final e matrícula de novo (fora da janela do cartório); com as duas resolvidas,
     * o relatório final.
     */
    private function vespera(RelatorioPedido $pedido): void
    {
        $v = (array) data_get($pedido->composicao, 'vigia', []);
        if (! collect((array) ($v['rodadas'] ?? []))->contains(fn ($r) => ! empty($r['final']))) {
            $this->abrirRodada($pedido, count((array) ($v['rodadas'] ?? [])), final: true);
            $this->pedirMatriculaDaVespera($pedido->fresh());

            return;
        }
        // A abertura da matrícula caiu depois da rodada final (exceção no meio): pede agora, nunca pula para o PDF
        // com o emolumento da véspera cobrado e sem uso.
        if (data_get($v, 'matricula') === null) {
            $this->pedirMatriculaDaVespera($pedido);
            $this->esperar($pedido, 30);

            return;
        }
        if (in_array(data_get($v, 'matricula.situacao'), ['pedida', 'lendo'], true)) {
            $this->acompanharMatricula($pedido);

            return;
        }

        app(MontarRelatorioVigia::class)->gerar($pedido);
        $this->avisarFinal($pedido->fresh());
    }

    private function pedirMatriculaDaVespera(RelatorioPedido $pedido): void
    {
        $opcoes = (array) data_get($pedido->composicao, 'opcoes', []);
        if (empty($opcoes['matricula_vespera'])) {
            $this->gravarMatricula($pedido, ['situacao' => 'sem_vespera']);

            return;
        }
        $imovel = (array) $opcoes['imovel'];
        $alvoImovel = $this->pedidos->alvoImovel($imovel) + ['user_id' => $pedido->user_id];
        $cobrado = (float) ($opcoes['emolumento_vespera'] ?? 0);

        // Outro pedido vigente da mesma matrícula (pode ser de outro cliente): o cartório recusaria.
        $fonte = app(FonteRegistry::class)->get('registradores_matricula');
        $motivo = $fonte !== null && method_exists($fonte, 'motivoVendaBloqueada') ? $fonte->motivoVendaBloqueada($alvoImovel) : null;
        if ($motivo !== null) {
            $this->pedidos->estornarParcial($pedido, self::ESTORNO_VESPERA, $cobrado, 'matrícula da véspera recusada pelo cartório (pedido vigente)');
            $this->gravarMatricula($pedido, ['situacao' => 'bloqueada']);

            return;
        }
        $cotado = $this->pedidos->emolumento($imovel);
        if ($cotado !== null && $cotado < $cobrado) {
            $this->pedidos->estornarParcial($pedido, self::ESTORNO_DIFERENCA, round($cobrado - $cotado, 2), 'matrícula da véspera saiu mais barata no cartório');
        }

        $vendedor = (array) (($opcoes['vendedores'] ?? [])[0] ?? []);
        $this->lotes->abrir($pedido->fresh(), $this->pedidos->alvoPessoa($pedido, $vendedor, (string) $imovel['uf'], $alvoImovel), ['registradores_matricula'], 'vigia-matricula');
        $this->gravarMatricula($pedido, ['situacao' => 'pedida', 'pedida_em' => now()->toIso8601String()]);
    }

    /** A matrícula da véspera: espera o cartório, lê e compara os atos com tudo que já apareceu. */
    private function acompanharMatricula(RelatorioPedido $pedido): void
    {
        $comp = (array) $pedido->composicao;
        $m = (array) data_get($comp, 'vigia.matricula', []);

        if ($m['situacao'] === 'pedida') {
            $ids = $pedido->lotesDa('vigia-matricula');
            $resultado = ConsultaResultado::whereIn('consulta_lote_id', $ids)->latest('id')->first();
            $documento = $resultado !== null ? LeituraMatriculaService::documentoDoResultado($resultado) : null;
            if ($documento !== null) {
                $leitura = null;
                try {
                    $leitura = app(LeituraMatriculaService::class)->pedir(User::findOrFail($pedido->user_id), null, 'relatorio', $documento['path'],
                        relatorioViaApi: isset($comp['referencia_parceiro']));
                } catch (\Throwable $e) {
                    Log::warning('vigia: leitura da matrícula da véspera não pôde ser pedida', ['pedido' => $pedido->id, 'erro' => $e->getMessage()]);
                }
                $this->gravarMatricula($pedido, ['situacao' => 'lendo', 'path' => $documento['path'], 'resultado_id' => (int) $resultado->id, 'leitura_id' => $leitura?->id]);
                $this->esperar($pedido, 30);

                return;
            }

            $bloco = (array) data_get($resultado?->resultado_dados, 'registradores_matricula', []);
            $aCaminho = ($bloco['status_consulta'] ?? null) === 'EM_EMISSAO' || ! empty($bloco['comprovante_pendente']);
            $teto = max(1, (int) config('relatorios.imovel.timeout_documento_min', 60));
            $estourou = CarbonImmutable::parse((string) ($m['pedida_em'] ?? now()))->lt(now()->subMinutes($teto));
            if (! $estourou && ($aCaminho || ! $this->lotes->fechados($ids))) {
                $this->esperar($pedido, 120);

                return;
            }
            if (app(PagamentoCartorioRelatorio::class)->naoFoiPagoNosLotes($ids)) {
                $jaDevolvido = (float) data_get($comp, 'estornos_ufs.'.self::ESTORNO_DIFERENCA, 0);
                $this->pedidos->estornarParcial($pedido, self::ESTORNO_VESPERA, round((float) data_get($comp, 'opcoes.emolumento_vespera', 0) - $jaDevolvido, 2),
                    'o cartório não entregou a matrícula da véspera');
                $this->gravarMatricula($pedido, ['situacao' => 'nao_entregue']);
            } else {
                // Pago e sem documento: fica em conferência, como no R2; o relatório final diz isso.
                $this->gravarMatricula($pedido, ['situacao' => 'conferencia']);
            }
            $this->esperar($pedido, 5);

            return;
        }

        $leitura = ! empty($m['leitura_id']) ? MatriculaLeitura::find($m['leitura_id']) : null;
        if ($leitura !== null && $leitura->emAndamento() && ! $leitura->updated_at?->lt(now()->subMinutes(15))) {
            $this->esperar($pedido, 30);

            return;
        }
        if ($leitura?->concluida()) {
            $v = (array) $comp['vigia'];
            $novos = [];
            foreach ($this->chaves->atos((array) $leitura->leitura) as $ato => $tipo) {
                if (! isset($v['vistos']['atos'][$ato])) {
                    $novos[] = ['tipo' => 'matricula', 'dados' => ['ato' => $ato, 'tipo_ato' => $tipo]];
                    $v['vistos']['atos'][$ato] = $tipo;
                }
            }
            $criados = $this->registrarAlertas($v, $novos);
            $v['matricula'] = array_merge($m, ['situacao' => 'ok', 'atos_novos' => count($novos), 'conferida_em' => now()->toIso8601String()]);
            $comp['vigia'] = $v;
            $pedido->update(['composicao' => $comp]);
            $this->avisar($pedido, $criados);
        } else {
            $this->gravarMatricula($pedido, ['situacao' => 'ok_sem_leitura', 'conferida_em' => now()->toIso8601String()]);
        }
        $this->esperar($pedido, 5);
    }

    /** Suporte: encerra antes da véspera e entrega o relatório do que houve. */
    public function encerrar(RelatorioPedido $pedido): void
    {
        $pedido = $pedido->fresh();
        if ($pedido->status !== RelatorioPedido::STATUS_VIGIANDO || data_get($pedido->composicao, 'vigia.matricula') !== null) {
            throw new RuntimeException('Este vigia não está em andamento antes da véspera.');
        }
        if (! empty(data_get($pedido->composicao, 'opcoes.matricula_vespera'))) {
            $this->pedidos->estornarParcial($pedido, self::ESTORNO_VESPERA, (float) data_get($pedido->composicao, 'opcoes.emolumento_vespera', 0),
                'acompanhamento encerrado antes da véspera');
        }
        $this->gravarMatricula($pedido, ['situacao' => 'encerrado']);
        $comp = (array) $pedido->fresh()->composicao;
        $comp['vigia']['encerrado_em'] = now()->toIso8601String();
        $pedido->update(['composicao' => $comp]);

        app(MontarRelatorioVigia::class)->gerar($pedido->fresh());
        $this->avisarFinal($pedido->fresh());
    }

    /** Suporte: nova data da escritura, até 60 dias do início. Sem folga de 7 dias, a matrícula da véspera sai e o valor volta. */
    public function reprogramar(RelatorioPedido $pedido, string $data): void
    {
        $pedido = $pedido->fresh();
        $comp = (array) $pedido->composicao;
        $v = (array) ($comp['vigia'] ?? []);
        if ($pedido->status !== RelatorioPedido::STATUS_VIGIANDO || isset($v['matricula'])) {
            throw new RuntimeException('Este vigia não está em andamento antes da véspera.');
        }
        $inicio = CarbonImmutable::parse((string) $v['inicio_em']);
        $dia = preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) ? CarbonImmutable::createFromFormat('!Y-m-d', $data, self::TZ) : null;
        $min = CarbonImmutable::now(self::TZ)->startOfDay()->addDay();
        $max = AgendaVigia::limites($inicio)['max'];
        if ($dia === null || $dia->format('Y-m-d') !== $data || $dia->lt($min) || $dia->gt($max)) {
            throw new RuntimeException('A data da escritura precisa estar entre '.$min->format('d/m/Y').' e '.$max->format('d/m/Y').'.');
        }

        $vespera = AgendaVigia::vespera($dia);
        $antes = ! empty($comp['opcoes']['matricula_vespera']);
        $agora = $antes && AgendaVigia::matriculaNaVespera($inicio, $dia);
        if ($antes && ! $agora) {
            $this->pedidos->estornarParcial($pedido, self::ESTORNO_VESPERA, (float) ($comp['opcoes']['emolumento_vespera'] ?? 0),
                'escritura antecipada: sem matrícula na véspera');
            $comp = (array) $pedido->fresh()->composicao;
            $v = (array) $comp['vigia'];
        }
        $ultima = CarbonImmutable::parse((string) (end($v['rodadas'])['data'] ?? $v['inicio_em']));
        $comp['opcoes']['escritura_em'] = $data;
        $comp['opcoes']['matricula_vespera'] = $agora;
        $v['escritura_em'] = $data;
        $v['vespera_em'] = $vespera->toIso8601String();
        $v['proxima_rodada'] = AgendaVigia::proximaRodada($ultima, $vespera)?->toIso8601String();
        $comp['vigia'] = $v;
        $pedido->update(['composicao' => $comp]);
    }

    /** @param  array<string, mixed>  $dados */
    private function gravarMatricula(RelatorioPedido $pedido, array $dados): void
    {
        $comp = (array) $pedido->fresh()->composicao;
        $comp['vigia']['matricula'] = array_merge((array) ($comp['vigia']['matricula'] ?? []), $dados);
        $pedido->update(['composicao' => $comp]);
    }

    /** Abre os lotes de uma rodada, um por vendedor e UF, com as fontes do vigia. */
    private function abrirRodada(RelatorioPedido $pedido, int $n, bool $final = false): void
    {
        $opcoes = (array) data_get($pedido->composicao, 'opcoes', []);
        $uf = (string) data_get($opcoes, 'imovel.uf');
        $etapa = $final ? 'vigia-final' : 'vigia-r'.$n;

        $pessoas = [];
        foreach ((array) ($opcoes['vendedores'] ?? []) as $i => $vendedor) {
            $mapa = $this->composicao->pessoa('vigia', (string) $vendedor['tipo_pessoa'], $uf);
            $ids = [];
            foreach ($mapa as $ufLote => $fontes) {
                $ids[] = $this->lotes->abrir($pedido, $this->pedidos->alvoPessoa($pedido, $vendedor, (string) $ufLote), $fontes, $etapa)->id;
                $pedido->refresh();
            }
            $pessoas[$i] = ['lotes' => $ids, 'fontes' => $this->fontesDe(['fontes' => $mapa])];
        }

        $comp = (array) $pedido->fresh()->composicao;
        $comp['vigia']['aberta'] = ['n' => $n, 'etapa' => $etapa, 'final' => $final, 'pessoas' => $pessoas, 'aberta_em' => now()->toIso8601String()];
        $pedido->update(['composicao' => $comp]);
        $this->esperar($pedido, 60);
    }

    /** Compara a rodada fechada com tudo que já apareceu; o que é novo vira alerta (e WhatsApp). */
    private function apurar(RelatorioPedido $pedido): void
    {
        $comp = (array) $pedido->composicao;
        $v = (array) $comp['vigia'];
        $aberta = (array) $v['aberta'];
        $vendedores = (array) data_get($comp, 'opcoes.vendedores', []);

        $novos = [];
        $nao = [];
        foreach ((array) $aberta['pessoas'] as $i => $p) {
            $nome = (string) ($vendedores[$i]['nome'] ?? '');
            $r = $this->consultaDaPessoa((array) $p['lotes'], (array) $p['fontes']);
            $vistos = (array) ($v['vistos']['vendedores'][$i] ?? ['nome' => $nome, 'processos' => [], 'protestos' => []]);
            foreach ($r['processos'] as $chave => $processo) {
                if (! isset($vistos['processos'][$chave])) {
                    $novos[] = ['tipo' => 'processo', 'vendedor' => $nome, 'dados' => $processo];
                    $vistos['processos'][$chave] = $processo;
                }
            }
            foreach ($r['protestos'] as $chave => $protesto) {
                $antes = (int) ($vistos['protestos'][$chave]['quantidade'] ?? 0);
                if ((int) $protesto['quantidade'] > $antes) {
                    $novos[] = ['tipo' => 'protesto', 'vendedor' => $nome, 'dados' => $protesto + ['antes' => $antes]];
                    $vistos['protestos'][$chave] = $protesto;
                }
            }
            $v['vistos']['vendedores'][$i] = $vistos;
            $nao = array_merge($nao, $r['nao_conferidas']);
        }

        $criados = $this->registrarAlertas($v, $novos);
        $nao = array_values(array_unique($nao));
        $v['rodadas'][] = ['n' => (int) $aberta['n'], 'data' => now()->toIso8601String(), 'situacao' => $nao === [] ? 'ok' : 'parcial',
            'nao_conferidas' => $nao, 'final' => (bool) $aberta['final']];
        unset($v['aberta']);

        if (! $aberta['final']) {
            $vespera = CarbonImmutable::parse((string) $v['vespera_em']);
            if ($nao !== [] && (int) ($v['tentativas'] ?? 0) < (int) config('relatorios.imovel.vigia.repeticoes_falha', 2)) {
                $v['tentativas'] = (int) ($v['tentativas'] ?? 0) + 1;
                $amanha = CarbonImmutable::now(self::TZ)->addDay()->setTime((int) config('relatorios.imovel.vigia.hora_vespera', 7), 0)->utc();
                $v['proxima_rodada'] = $amanha->lt($vespera) ? $amanha->toIso8601String() : null;
            } else {
                $v['tentativas'] = 0;
                $v['proxima_rodada'] = AgendaVigia::proximaRodada(CarbonImmutable::now(), $vespera)?->toIso8601String();
            }
        }

        $comp['vigia'] = $v;
        $pedido->update(['composicao' => $comp]);
        $this->avisar($pedido, $criados);
    }

    /**
     * @param  array<string, mixed>  $v  o estado do vigia, alterado aqui
     * @param  list<array{tipo: string, vendedor?: string, dados: array<string, mixed>}>  $novos
     * @return list<array<string, mixed>> os alertas criados
     */
    private function registrarAlertas(array &$v, array $novos): array
    {
        $criados = [];
        foreach ($novos as $novo) {
            $v['seq'] = (int) ($v['seq'] ?? 0) + 1;
            $alerta = ['id' => 'a'.$v['seq'], 'tipo' => $novo['tipo'], 'vendedor' => $novo['vendedor'] ?? null,
                'texto' => TextoVigia::alerta($novo), 'data' => now()->toIso8601String()];
            $v['alertas'][] = $alerta;
            $criados[] = $alerta;
        }

        return $criados;
    }

    /** WhatsApp de cada alerta novo, se o pedido deu celular. A chave do aviso segura o envio repetido. */
    private function avisar(RelatorioPedido $pedido, array $alertas): void
    {
        $telefone = data_get($pedido->composicao, 'opcoes.aviso.telefone');
        if (! filled($telefone)) {
            return;
        }
        foreach ($alertas as $a) {
            EnviarAvisoWhatsappJob::dispatch((int) $pedido->user_id, (string) $telefone,
                new AvisoWhatsapp('vigia-'.$pedido->id.'-'.$a['id'], TextoVigia::whatsapp($pedido, $a)));
        }
    }

    /** WhatsApp do relatório final, com o PDF (a matrícula dentro dele já vai sem o requerente). */
    private function avisarFinal(RelatorioPedido $pedido): void
    {
        $telefone = data_get($pedido->composicao, 'opcoes.aviso.telefone');
        if (! filled($telefone) || ! $pedido->pronto()) {
            return;
        }
        EnviarAvisoWhatsappJob::dispatch((int) $pedido->user_id, (string) $telefone, new AvisoWhatsapp('vigia-'.$pedido->id.'-final',
            TextoVigia::final($pedido), arquivoPath: $pedido->arquivo_path, nomeArquivo: 'vigia-ate-a-escritura.pdf'));
    }

    private function esperar(RelatorioPedido $pedido, int $segundos): void
    {
        GerarRelatorioJob::dispatch($pedido->id)->delay(now()->addSeconds($segundos));
    }

    /**
     * O que os lotes de uma pessoa trouxeram, já em chaves.
     *
     * @param  list<int>  $lotes
     * @param  list<string>  $fontes
     * @return array{processos: array<string, array<string, mixed>>, protestos: array<string, array<string, mixed>>, nao_conferidas: list<string>}
     */
    private function consultaDaPessoa(array $lotes, array $fontes): array
    {
        $dados = GerarRelatorioJob::dadosDosLotes($lotes);
        $processos = $this->chaves->processos($dados, $fontes);
        $protestos = in_array('protestos', $fontes, true) ? $this->chaves->protestos($dados) : ['chaves' => [], 'respondeu' => true];

        return [
            'processos' => $processos['chaves'],
            'protestos' => $protestos['chaves'],
            'nao_conferidas' => array_merge($processos['nao_responderam'], $protestos['respondeu'] ? [] : ['protestos']),
        ];
    }

    /** @return list<string> */
    private function fontesDe(array $pessoa): array
    {
        return array_values(array_unique(array_merge(...array_values(array_map(fn ($f) => (array) $f, (array) ($pessoa['fontes'] ?? []))) ?: [[]])));
    }
}
