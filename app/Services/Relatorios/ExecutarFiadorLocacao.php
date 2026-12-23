<?php

namespace App\Services\Relatorios;

use App\Jobs\Relatorios\ConsultarProcessosOnusJob;
use App\Models\ConsultaResultado;
use App\Models\MatriculaLeitura;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Cartorio\LeituraMatriculaService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * O fiador DENTRO do pedido do R4 (docs/produtos/relatorios/r4-inquilino.md, seção "Fiador").
 * Estado em `composicao.fiador`; lotes em `lotes.fiador_matricula` e `lotes.fiador`, fora das
 * `ETAPAS`, então o PDF do inquilino (`todosLotes()`) nunca mistura os resultados dos dois.
 *
 *   documento → visualização da matrícula do imóvel do fiador (as peças do R2);
 *   leitura   → leitura por IA, incluída no preço; concluída, o cônjuge do fiador e os outros donos que
 *               ela mostra são consultados (`fiador.pessoas`, lotes `fiador_pessoas`, pacote do vendedor
 *               do R2) e o processo de cada ônus judicial é lido pelo número (`fiador.processos_onus`);
 *   pronto | sem_matricula | conferencia → finais.
 *
 * 🔴 O relatório nunca espera o fiador além do teto (`relatorios.inquilino.fiador.timeout_documento_min`).
 * Sem matrícula e sem prova de pagamento: devolve emolumento + leitura. Pagamento incerto: não
 * devolve, fica "em conferência" para a equipe. Leitura que falha: devolve só a leitura.
 */
class ExecutarFiadorLocacao
{
    public const LOTES_MATRICULA = 'fiador_matricula';

    public const LOTES_PESSOA = 'fiador';

    /** Cônjuge do fiador e outros donos que a leitura achou (14/12/2026). */
    public const LOTES_PESSOAS_MATRICULA = 'fiador_pessoas';

    public const CAMINHO_PROCESSOS = 'fiador.processos_onus';

    public const ESTADO_DOCUMENTO = 'documento';

    public const ESTADO_LEITURA = 'leitura';

    public const ESTADO_PRONTO = 'pronto';

    public const ESTADO_SEM_MATRICULA = 'sem_matricula';

    public const ESTADO_CONFERENCIA = 'conferencia';

    public const FINAIS = [self::ESTADO_PRONTO, self::ESTADO_SEM_MATRICULA, self::ESTADO_CONFERENCIA];

    public const MOTIVO_MATRICULA = 'fiador_matricula';

    public const MOTIVO_LEITURA = 'fiador_leitura';

    public function __construct(
        private LoteRelatorio $lotes,
        private ComposicaoInquilino $composicao,
        private PedidoRelatorioImovel $pedidos,
        private PagamentoCartorioRelatorio $pagamento,
        private ComposicaoImovel $composicaoImovel,
    ) {}

    /** Abre a matrícula e as consultas da pessoa do fiador, uma vez só. */
    public function iniciar(RelatorioPedido $pedido): void
    {
        $comp = (array) ($pedido->composicao ?? []);
        $fiador = (array) data_get($comp, 'opcoes.fiador', []);
        if ($fiador === [] || isset($comp['fiador'])) {
            return;
        }

        $imovel = (array) $fiador['imovel'];
        $uf = (string) $imovel['uf'];
        // A identificação (Quod) vai junto: o preço já a cobra e o PDF confere o fiador pelo nome dela.
        $fontes = [$uf => $this->composicao->identificacao($fiador['tipo_pessoa'])];
        foreach ([$this->composicao->principal($fiador['tipo_pessoa'], [$uf]), $this->composicao->processos($fiador['tipo_pessoa'], [$uf])] as $mapa) {
            foreach ($mapa as $ufMapa => $lista) {
                $fontes[$ufMapa] = array_values(array_unique(array_merge($fontes[$ufMapa] ?? [], $lista)));
            }
        }

        // Estado gravado ANTES de abrir: o job re-executado não abre os lotes de novo.
        $comp['fiador'] = ['estado' => self::ESTADO_DOCUMENTO, 'iniciado_em' => now()->toIso8601String(), 'fontes' => $fontes];
        $pedido->update(['composicao' => $comp]);

        $this->lotes->abrir($pedido, $this->pedidos->alvoPessoa($pedido, $fiador, $uf, $this->pedidos->alvoImovel($imovel) + ['user_id' => $pedido->user_id]),
            ['registradores_matricula'], self::LOTES_MATRICULA);
        foreach ($fontes as $ufFontes => $lista) {
            $this->lotes->abrir($pedido, $this->pedidos->alvoPessoa($pedido, $fiador, (string) $ufFontes), $lista, self::LOTES_PESSOA);
        }
    }

    /** `true` quando a montagem pode seguir: sem fiador, ou fiador num estado final e a pessoa dele pronta (ou o teto). */
    public function avancar(RelatorioPedido $pedido): bool
    {
        if (data_get($pedido->composicao, 'opcoes.fiador') === null) {
            return true;
        }
        if (data_get($pedido->composicao, 'fiador') === null) {
            $this->iniciar($pedido);

            return false;
        }

        if (data_get($pedido->composicao, 'fiador.estado') === self::ESTADO_DOCUMENTO) {
            $this->documento($pedido);
        }
        if (data_get($pedido->composicao, 'fiador.estado') === self::ESTADO_LEITURA) {
            $this->leitura($pedido);
        }

        return in_array(data_get($pedido->composicao, 'fiador.estado'), self::FINAIS, true)
            && ($this->lotes->fechados($pedido->lotesDa(self::LOTES_PESSOA)) || $this->estourou($pedido))
            && $this->pessoasProntas($pedido);
    }

    /**
     * Pessoas achadas e processos dos ônus: espera até `relatorios.imovel.processos_onus_timeout_min`
     * contados de quando abriram; no teto, o processo pendente sai "sem resposta" e a montagem segue.
     */
    private function pessoasProntas(RelatorioPedido $pedido): bool
    {
        $inicio = data_get($pedido->composicao, 'fiador.pessoas_iniciado_em');
        if ($inicio === null) {
            return true;
        }
        $processosPendentes = data_get($pedido->composicao, 'fiador.processos_onus_status') === 'pendente';
        if (! $processosPendentes && $this->lotes->fechados($pedido->lotesDa(self::LOTES_PESSOAS_MATRICULA))) {
            return true;
        }
        $teto = max(1, (int) config('relatorios.imovel.processos_onus_timeout_min', 20));
        if (CarbonImmutable::parse($inicio)->gt(now()->subMinutes($teto))) {
            return false;
        }
        if ($processosPendentes) {
            ConsultarProcessosOnusJob::fecharSemResposta($pedido->id, self::CAMINHO_PROCESSOS);
            $pedido->refresh();
            Log::warning('relatorio inquilino: processos dos ônus do fiador sem resposta no teto', ['pedido' => $pedido->id]);
        }

        return true;
    }

    private function documento(RelatorioPedido $pedido): void
    {
        $ids = $pedido->lotesDa(self::LOTES_MATRICULA);
        $resultado = ConsultaResultado::whereIn('consulta_lote_id', $ids)->latest('id')->first();
        $documento = $resultado !== null ? LeituraMatriculaService::documentoDoResultado($resultado) : null;
        if ($documento !== null) {
            $this->gravar($pedido, ['estado' => self::ESTADO_LEITURA, 'documento' => ['path' => $documento['path'], 'resultado_id' => (int) $resultado->id]]);

            return;
        }

        $bloco = (array) data_get($resultado?->resultado_dados, 'registradores_matricula', []);
        $aCaminho = ($bloco['status_consulta'] ?? null) === 'EM_EMISSAO' || ! empty($bloco['comprovante_pendente']);
        if (! $this->estourou($pedido) && ($aCaminho || ! $this->lotes->fechados($ids))) {
            return;
        }

        if ($this->pagamento->naoFoiPagoNosLotes($ids)) {
            $this->pedidos->estornarParcial($pedido, self::MOTIVO_MATRICULA,
                round((float) data_get($pedido->composicao, 'opcoes.fiador.emolumento', 0) + $this->valorLeitura($pedido), 2),
                'o cartório não entregou a matrícula do imóvel do fiador (o relatório segue sem ela)');
            $this->gravar($pedido->refresh(), ['estado' => self::ESTADO_SEM_MATRICULA, 'mensagem' => $bloco['mensagem'] ?? null]);

            return;
        }

        $this->gravar($pedido, ['estado' => self::ESTADO_CONFERENCIA]);
        Log::warning('relatorio inquilino: matrícula do fiador em conferência', ['pedido' => $pedido->id, 'lotes' => $ids]);
    }

    /** Mesma regra do R2: em andamento espera; presa há 15 min falhou; não concluída devolve a leitura. */
    private function leitura(RelatorioPedido $pedido): void
    {
        $doc = (array) data_get($pedido->composicao, 'fiador.documento', []);
        $leitura = null;
        try {
            $leitura = app(LeituraMatriculaService::class)->pedir(User::findOrFail($pedido->user_id), null, 'relatorio', (string) $doc['path'],
                relatorioViaApi: isset($pedido->composicao['referencia_parceiro']));
        } catch (\Throwable $e) {
            Log::warning('relatorio inquilino: leitura da matrícula do fiador não pôde ser pedida', ['pedido' => $pedido->id, 'erro' => $e->getMessage()]);
        }
        if ($leitura !== null && $leitura->emAndamento() && $leitura->updated_at?->lt(now()->subMinutes(15))) {
            $leitura->update(['status' => MatriculaLeitura::STATUS_FALHOU, 'motivo' => 'A leitura não terminou.']);
        }
        if ($leitura !== null && $leitura->emAndamento()) {
            return;
        }
        if ($leitura !== null && $leitura->consulta_resultado_id === null && ! empty($doc['resultado_id'])) {
            $leitura->update(['consulta_resultado_id' => (int) $doc['resultado_id']]);
        }
        if ($leitura === null || ! $leitura->concluida()) {
            $this->pedidos->estornarParcial($pedido, self::MOTIVO_LEITURA, $this->valorLeitura($pedido),
                'leitura da matrícula do fiador não saiu com segurança (o relatório segue sem ela)');
            $pedido->refresh();
            $this->gravar($pedido, ['estado' => self::ESTADO_PRONTO, 'leitura_id' => $leitura?->id]);

            return;
        }

        // Leitura do acervo de antes do cônjuge é relida, sem cobrar de novo.
        $leitura = app(LeituraMatriculaService::class)->atualizarEsquema($leitura, isset($pedido->composicao['referencia_parceiro']));
        $pessoas = $this->abrirPessoasDaMatricula($pedido, (array) $leitura->leitura);
        $this->gravar($pedido->refresh(), ['estado' => self::ESTADO_PRONTO, 'leitura_id' => $leitura->id] + $pessoas);
        if ($pessoas['processos_onus_status'] === 'pendente') {
            ConsultarProcessosOnusJob::dispatch($pedido->id, self::CAMINHO_PROCESSOS)->onQueue($pedido->filaParceiro());
        }
    }

    /**
     * Cônjuge do fiador e outros donos do imóvel (até `relatorios.imovel.pessoas_matricula_max`), com o
     * pacote do vendedor do R2 no estado do imóvel, e os processos dos ônus judiciais.
     *
     * @return array{pessoas: list<array<string,mixed>>, pessoas_fora: list<array<string,mixed>>, processos_onus: list<array<string,mixed>>, processos_onus_status: string, pessoas_iniciado_em: string}
     */
    private function abrirPessoasDaMatricula(RelatorioPedido $pedido, array $leitura): array
    {
        $fiador = (array) data_get($pedido->composicao, 'opcoes.fiador', []);
        $uf = (string) data_get($fiador, 'imovel.uf');
        $plano = app(PessoasDaMatricula::class)->planejar($leitura,
            [['documento' => (string) ($fiador['documento'] ?? ''), 'nome' => (string) ($fiador['nome'] ?? '')]], 'fiador');

        $pessoas = [];
        foreach ($plano['pessoas'] as $p) {
            $mapa = $this->composicaoImovel->pessoa('compra', $p['tipo_pessoa'], $uf);
            $lotes = [];
            foreach ($mapa as $ufLote => $fontes) {
                if ($fontes === []) {
                    continue;
                }
                $lotes[] = $this->lotes->abrir($pedido, $this->pedidos->alvoPessoa($pedido, $p, (string) $ufLote), $fontes, self::LOTES_PESSOAS_MATRICULA)->id;
                $pedido->refresh();
            }
            $pessoas[] = ['papel' => $p['papel'], 'origem' => 'matricula', 'vinculo' => $p['vinculo'], 'ato' => $p['ato'], 'documento' => $p['documento'],
                'nome' => $p['nome'], 'tipo_pessoa' => $p['tipo_pessoa'], 'fontes' => $mapa, 'lotes' => $lotes];
        }
        [$processos, $status] = PessoasDaMatricula::processosParaGravar($plano);

        return ['pessoas' => $pessoas, 'pessoas_fora' => $plano['fora'], 'processos_onus' => $processos, 'processos_onus_status' => $status,
            'pessoas_iniciado_em' => now()->toIso8601String()];
    }

    /**
     * Fiador "em conferência" num R4 já entregue (`relatorios:reconciliar-cartorio`). Só evidência
     * local, nunca chama provedor: não pagamento comprovado devolve matrícula e leitura; matrícula
     * que chegou depois fica para baixar no pedido e devolve só a leitura, que não foi feita.
     */
    public function reconciliar(RelatorioPedido $pedido): string
    {
        return DB::transaction(function () use ($pedido) {
            $linha = RelatorioPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            if ($linha->status !== RelatorioPedido::STATUS_PRONTO || data_get($linha->composicao, 'fiador.estado') !== self::ESTADO_CONFERENCIA
                || data_get($linha->composicao, 'fiador.reconciliado_em') !== null) {
                return 'sem_pendencia';
            }
            if ($this->pagamento->naoFoiPagoNosLotes($linha->lotesDa(self::LOTES_MATRICULA))) {
                $this->pedidos->estornarParcial($linha, self::MOTIVO_MATRICULA,
                    round((float) data_get($linha->composicao, 'opcoes.fiador.emolumento', 0) + $this->valorLeitura($linha), 2),
                    'o cartório não entregou a matrícula do imóvel do fiador');
                $this->gravar($linha->refresh(), ['reconciliacao' => 'nao_pago', 'reconciliado_em' => now()->toIso8601String()]);

                return 'fiador_nao_pago';
            }
            if (($doc = app(ReconciliacaoRelatorioImovel::class)->documento($linha)) !== null) {
                $this->pedidos->estornarParcial($linha, self::MOTIVO_LEITURA, $this->valorLeitura($linha),
                    'a matrícula do fiador chegou depois do relatório, sem leitura');
                $this->gravar($linha->refresh(), ['reconciliacao' => 'documento_entregue', 'reconciliado_em' => now()->toIso8601String(), 'documento_tardio' => $doc]);

                return 'fiador_documento_entregue';
            }

            return 'aguardando_evidencia';
        });
    }

    /** A leitura dentro do preço do fiador, com o desconto do plano que o pedido levou (nosso ÷ bruto). */
    public function valorLeitura(RelatorioPedido $pedido): float
    {
        $bruto = (float) data_get($pedido->composicao, 'preco.bruto', 0);
        $nosso = (float) data_get($pedido->composicao, 'preco.nosso', 0);
        $fator = $bruto > 0 && $nosso > 0 ? min(1.0, $nosso / $bruto) : 1.0;

        return round(LeituraMatriculaService::preco() * $fator, 2);
    }

    private function estourou(RelatorioPedido $pedido): bool
    {
        $inicio = data_get($pedido->composicao, 'fiador.iniciado_em');
        $teto = max(1, (int) config('relatorios.inquilino.fiador.timeout_documento_min', 60));

        return $inicio !== null && CarbonImmutable::parse($inicio)->lt(now()->subMinutes($teto));
    }

    private function gravar(RelatorioPedido $pedido, array $mudanca): void
    {
        $comp = (array) $pedido->composicao;
        $comp['fiador'] = array_merge((array) ($comp['fiador'] ?? []), $mudanca);
        $pedido->update(['composicao' => $comp]);
    }
}
