<?php

namespace App\Services\Relatorios;

use App\Models\ConsultaResultado;
use App\Models\MatriculaLeitura;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Cartorio\LeituraMatriculaService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * O fiador DENTRO do pedido do R4 (docs/produtos/relatorios/r4-inquilino.md, seção "Fiador").
 * Estado em `composicao.fiador`; lotes em `lotes.fiador_matricula` e `lotes.fiador`, fora das
 * `ETAPAS`, então o PDF do inquilino (`todosLotes()`) nunca mistura os resultados dos dois.
 *
 *   documento → visualização da matrícula do imóvel do fiador (as peças do R2);
 *   leitura   → leitura por IA, incluída no preço;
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
        $fontes = [];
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
            && ($this->lotes->fechados($pedido->lotesDa(self::LOTES_PESSOA)) || $this->estourou($pedido));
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
                round((float) data_get($pedido->composicao, 'opcoes.fiador.emolumento', 0) + LeituraMatriculaService::preco(), 2),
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
            $leitura = app(LeituraMatriculaService::class)->pedir(User::findOrFail($pedido->user_id), null, 'relatorio', (string) $doc['path']);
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
            $this->pedidos->estornarParcial($pedido, self::MOTIVO_LEITURA, LeituraMatriculaService::preco(),
                'leitura da matrícula do fiador não saiu com segurança (o relatório segue sem ela)');
            $pedido->refresh();
        }
        $this->gravar($pedido, ['estado' => self::ESTADO_PRONTO, 'leitura_id' => $leitura?->id]);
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
