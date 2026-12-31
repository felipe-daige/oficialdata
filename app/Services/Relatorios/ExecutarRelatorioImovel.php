<?php

namespace App\Services\Relatorios;

use App\Jobs\Relatorios\ConsultarProcessosOnusJob;
use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaResultado;
use App\Models\MatriculaLeitura;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Cartorio\LeituraMatricula;
use App\Services\Cartorio\LeituraMatriculaService;
use Illuminate\Support\Facades\Log;

/**
 * Estratégia do R2 — compra de imóvel (docs/produtos/relatorios/r2-compra-imovel.md §4). Estado no
 * pedido, nunca no job: cada passo se re-agenda sem segurar worker.
 *
 *   identificacao (Matrícula) → documento: acervo ou lote R$ 0 da `registradores_matricula`, e a
 *                                espera pelo PDF (duas etapas no portal);
 *   principal (Leitura)       → `LeituraMatriculaService` com `origem = relatorio` (sem débito),
 *                                conferência vendedor × matrícula e abertura dos lotes de pessoas
 *                                e prefeitura;
 *   processos (Vendedores)    → espera os lotes;
 *   montagem                  → `MontarRelatorioImovel`.
 *
 * 🔴 Sem matrícula não há R2: atraso ou pagamento incerto exige acompanhamento. Leitura que falha não derruba o
 * relatório: ele sai sem a seção da leitura e devolve os R$ 14,90 dela.
 */
class ExecutarRelatorioImovel
{
    public const MOTIVO_ESTORNO_LEITURA = 'leitura';

    public function __construct(
        private LoteRelatorio $lotes,
        private ComposicaoImovel $composicao,
        private ConferenciaVendedor $conferencia,
        private PedidoRelatorioImovel $pedidos,
        private RelatorioPedidoService $relatorios,
    ) {}

    public function executar(RelatorioPedido $pedido): void
    {
        match ($pedido->etapa) {
            RelatorioPedido::ETAPA_IDENTIFICACAO => $this->documento($pedido),
            RelatorioPedido::ETAPA_PRINCIPAL => $this->leitura($pedido),
            RelatorioPedido::ETAPA_PROCESSOS => $this->esperarPessoas($pedido),
            RelatorioPedido::ETAPA_MONTAGEM => match (data_get($pedido->composicao, 'opcoes.modo')) {
                'escritura' => app(MontarRelatorioEscritura::class)->gerar($pedido),
                'vigia' => app(VigiaImovel::class)->iniciar($pedido),
                default => app(MontarRelatorioImovel::class)->gerar($pedido),
            },
            RelatorioPedido::ETAPA_VIGIA => app(VigiaImovel::class)->andar($pedido),
            default => null,
        };
    }

    // ── 4.1 Documento ──────────────────────────────────────────────────────────────────────────

    private function documento(RelatorioPedido $pedido): void
    {
        $comp = (array) ($pedido->composicao ?? []);
        $opcoes = (array) ($comp['opcoes'] ?? []);
        $modo = (string) ($opcoes['modo'] ?? 'compra');
        $escritura = $modo === 'escritura';
        $chave = $escritura ? 'registradores_certidao' : 'registradores_matricula';

        if (! $escritura && ! empty($opcoes['acervo']['path'])) {
            $comp['documento'] = ['path' => $opcoes['acervo']['path'], 'resultado_id' => (int) $opcoes['acervo']['resultado_id'], 'origem' => 'acervo'];
            $pedido->update(['composicao' => $comp]);
            $this->avancar($pedido, RelatorioPedido::ETAPA_PRINCIPAL);

            return;
        }

        $ids = $pedido->lotesDa(RelatorioPedido::ETAPA_IDENTIFICACAO);
        if ($ids === []) {
            $imovel = (array) ($opcoes['imovel'] ?? []);
            $vendedor = (array) (($opcoes['vendedores'] ?? [])[0] ?? []);
            $alvo = $this->pedidos->alvoPessoa($pedido, $vendedor, (string) $imovel['uf'], $this->pedidos->alvoImovel($imovel) + ['user_id' => $pedido->user_id]);
            $fontes = $escritura ? array_values(array_filter(['registradores_certidao', ! empty($opcoes['onus']) ? 'registradores_certidao_onus' : null]))
                : ['registradores_matricula'];
            $this->lotes->abrir($pedido, $alvo, $fontes, RelatorioPedido::ETAPA_IDENTIFICACAO);
            // Kit: as certidões do vendedor e o IPTU não dependem da matrícula; saem já, em paralelo.
            if ($escritura) {
                $this->abrirPessoas($pedido->fresh(), $modo, ['consultar' => [], 'sem_documento' => []]);
            }
            $this->esperar($pedido, 30);

            return;
        }

        $resultado = ConsultaResultado::whereIn('consulta_lote_id', $ids)->latest('id')->first();
        $documento = $resultado !== null ? LeituraMatriculaService::documentoDoResultado($resultado) : null;
        $onus = (array) data_get($resultado?->resultado_dados, 'registradores_certidao_onus', []);
        $onusAcaminho = $escritura && ! empty($opcoes['onus'])
            && (($onus['status_consulta'] ?? null) === 'EM_EMISSAO' || ! empty($onus['comprovante_pendente']));
        if ($documento !== null && (! $onusAcaminho || $this->escrituraEstourou($pedido))) {
            $comp['documento'] = ['path' => $documento['path'], 'resultado_id' => (int) $resultado->id, 'origem' => 'pedido'];
            $pedido->update(['composicao' => $comp]);
            $this->avancar($pedido, RelatorioPedido::ETAPA_PRINCIPAL);

            return;
        }

        $bloco = (array) data_get($resultado?->resultado_dados, $chave, []);
        $aCaminho = ($bloco['status_consulta'] ?? null) === 'EM_EMISSAO' || ! empty($bloco['comprovante_pendente']);
        $loteFechado = $this->lotes->fechados($ids);
        $teto = max(1, (int) config('relatorios.imovel.timeout_documento_min', 60));
        $estourou = $escritura ? $this->escrituraEstourou($pedido) : ($pedido->etapa_iniciada_em?->lt(now()->subMinutes($teto)) ?? false);
        // Kit: o inteiro teor leva horas (duas etapas no portal) e o lote fecha em emissão. Enquanto
        // estiver a caminho e dentro do teto, é espera normal, não conferência.
        if ($escritura && ($aCaminho || $onusAcaminho) && ! $estourou) {
            $this->esperar($pedido, 300);

            return;
        }

        $semPagamento = app(PagamentoCartorioRelatorio::class)->naoFoiPago($pedido);
        if (($estourou || $loteFechado) && ! $semPagamento) {
            $comp['documento_reconciliacao'] = true;
            $pedido->update(['composicao' => $comp]);
            $this->esperar($pedido, 900);

            return;
        }

        if ($semPagamento && ($estourou || ($loteFechado && ! $aCaminho))) {
            $pedido->update([
                'status' => RelatorioPedido::STATUS_FALHOU,
                'erro' => ($escritura ? 'O cartório não entregou a certidão de inteiro teor' : 'O cartório não entregou a matrícula')
                    .(filled($bloco['mensagem'] ?? null) ? ': '.$bloco['mensagem'] : '.')
                    .($escritura ? ' Sem ela não há kit' : ' Sem a matrícula não há relatório').'; o valor foi devolvido ao seu saldo.',
                'concluido_em' => now(),
            ]);
            $this->relatorios->estornarTotal($pedido, 'matrícula não entregue');
            Log::warning('relatorio imovel: matrícula não entregue', ['pedido' => $pedido->id, 'lote' => $ids, 'estourou' => $estourou]);

            return;
        }

        $this->esperar($pedido, 60);
    }

    // ── 4.2 Leitura + abertura das pessoas ─────────────────────────────────────────────────────

    private function leitura(RelatorioPedido $pedido): void
    {
        $comp = (array) ($pedido->composicao ?? []);
        $opcoes = (array) ($comp['opcoes'] ?? []);

        if (! array_key_exists('leitura_id', $comp)) {
            $owner = User::findOrFail($pedido->user_id);
            $leitura = null;
            try {
                $leitura = app(LeituraMatriculaService::class)->pedir($owner, null, 'relatorio', (string) $comp['documento']['path'],
                    relatorioViaApi: isset($pedido->composicao['referencia_parceiro']));
            } catch (\Throwable $e) {
                Log::warning('relatorio imovel: leitura não pôde ser pedida', ['pedido' => $pedido->id, 'erro' => $e->getMessage()]);
            }
            // Leitura reaproveitada que ficou presa (worker morto no meio): não espera para sempre.
            if ($leitura !== null && $leitura->emAndamento() && $leitura->updated_at?->lt(now()->subMinutes(15))) {
                $leitura->update(['status' => MatriculaLeitura::STATUS_FALHOU, 'motivo' => 'A leitura não terminou.']);
            }
            if ($leitura !== null && $leitura->emAndamento()) {
                $this->esperar($pedido, 30);

                return;
            }
            if ($leitura !== null && $leitura->consulta_resultado_id === null && ! empty($comp['documento']['resultado_id'])) {
                $leitura->update(['consulta_resultado_id' => (int) $comp['documento']['resultado_id']]);
            }
            $comp['leitura_id'] = $leitura?->id;
            $pedido->update(['composicao' => $comp]);

            // O kit e o vigia não cobram a leitura à parte: sem ela, não há o que devolver.
            if (($leitura === null || ! $leitura->concluida()) && ! in_array($opcoes['modo'] ?? null, ['escritura', 'vigia'], true)) {
                $this->pedidos->estornarParcial($pedido, self::MOTIVO_ESTORNO_LEITURA, LeituraMatriculaService::preco(),
                    'leitura da matrícula não saiu com segurança (o relatório segue sem ela)');
                $comp = (array) $pedido->fresh()->composicao;
            }
        }

        $leitura = ! empty($comp['leitura_id']) ? MatriculaLeitura::find($comp['leitura_id']) : null;
        $vendedores = (array) ($opcoes['vendedores'] ?? []);
        $imovel = (array) ($opcoes['imovel'] ?? []);
        $uf = (string) $imovel['uf'];
        $modo = (string) ($opcoes['modo'] ?? 'compra');

        // Todos os modos (Posso comprar?, Pronto para anunciar, Kit e Vigia) consultam quem a matrícula mostra
        // (co-dono, cônjuge) e leem o processo da penhora. Leitura do acervo de antes do cônjuge é relida,
        // sem cobrar de novo.
        $plano = null;
        if ($leitura?->concluida()) {
            // Meu imóvel está regular? relê a leitura antiga também (as áreas do esquema 3), mas não consulta ninguém.
            $leitura = app(LeituraMatriculaService::class)->atualizarEsquema($leitura, isset($comp['referencia_parceiro']),
                $modo === 'regular' ? LeituraMatricula::VERSAO_ATUAL : LeituraMatricula::VERSAO_ESQUEMA);
            $plano = $modo === 'regular' ? null : app(PessoasDaMatricula::class)->planejar((array) $leitura->leitura, $vendedores, $modo);
        }
        $dadosLeitura = $leitura?->concluida() ? (array) $leitura->leitura : [];

        $conf = $this->conferencia->conferir($vendedores, (array) ($dadosLeitura['proprietarios_atuais'] ?? []));
        // Quem já é consultado como vendedor, co-dono ou cônjuge não entra de novo como dono anterior.
        $jaConsultados = array_merge(array_column($vendedores, 'documento'), array_column((array) ($plano['pessoas'] ?? []), 'documento'));
        // Pronto para anunciar, o kit e o vigia não consultam donos anteriores (o kit já abriu as pessoas).
        $donos = in_array($modo, ['anunciar', 'escritura', 'vigia', 'regular', ...ComposicaoImovel::MODOS_COM_PROPRIETARIOS], true) ? ['consultar' => [], 'sem_documento' => []]
            : $this->composicao->donosAnteriores($dadosLeitura, $jaConsultados);

        if ($modo !== 'escritura') {
            if (! in_array($modo, ComposicaoImovel::MODOS_RURAIS, true) || ! array_key_exists('pessoas', (array) $pedido->composicao)) {
                $this->abrirPessoas($pedido, $modo, $donos, $plano);
            }
        } elseif ($plano !== null) {
            $this->abrirAchadosDoKit($pedido, $plano, $uf);
        }
        $this->abrirCib($pedido);
        if (in_array($modo, ComposicaoImovel::MODOS_RURAIS, true)) {
            $this->abrirRural($pedido, $opcoes, $vendedores[0], $uf);
        }

        $comp = (array) $pedido->fresh()->composicao;
        $comp['conferencia'] = $conf;
        $pedido->update(['composicao' => $comp]);

        // Depois da última gravação da composição aqui: o job grava nela também.
        if (($comp['processos_onus_status'] ?? null) === 'pendente') {
            ConsultarProcessosOnusJob::dispatch($pedido->id)->onQueue($pedido->filaParceiro());
        }

        $this->avancar($pedido, RelatorioPedido::ETAPA_PROCESSOS);
    }

    /**
     * Abre um lote por pessoa que a matrícula mostrou, com o pacote do modo (o do vendedor), na UF do imóvel.
     *
     * @return list<array<string,mixed>>
     */
    private function pessoasDoPlano(RelatorioPedido $pedido, string $modoPacote, array $planoPessoas, string $uf): array
    {
        $pessoas = [];
        foreach ($planoPessoas as $p) {
            $mapa = $this->composicao->pessoa($modoPacote, $p['tipo_pessoa'], $uf);
            $lotes = [];
            foreach ($mapa as $ufLote => $fontes) {
                $lotes[] = $this->lotes->abrir($pedido, $this->pedidos->alvoPessoa($pedido, $p, (string) $ufLote), $fontes, RelatorioPedido::ETAPA_PROCESSOS)->id;
                $pedido->refresh();
            }
            $pessoas[] = ['papel' => $p['papel'], 'origem' => 'matricula', 'vinculo' => $p['vinculo'], 'ato' => $p['ato'], 'documento' => $p['documento'],
                'nome' => $p['nome'], 'tipo_pessoa' => $p['tipo_pessoa'], 'fontes' => $mapa, 'lotes' => $lotes];
        }

        return $pessoas;
    }

    /**
     * Kit: os vendedores já abriram no primeiro passo (junto do inteiro teor); depois da leitura entram os
     * achados, com o pacote do vendedor do Kit, e os processos dos ônus. A pessoa achada não é cobrada.
     */
    private function abrirAchadosDoKit(RelatorioPedido $pedido, array $plano, string $uf): void
    {
        $achados = $this->pessoasDoPlano($pedido, 'escritura', (array) $plano['pessoas'], $uf);
        $comp = (array) $pedido->fresh()->composicao;
        $comp['pessoas'] = array_merge((array) ($comp['pessoas'] ?? []), $achados);
        $comp['pessoas_fora'] = $plano['fora'];
        [$comp['processos_onus'], $comp['processos_onus_status']] = PessoasDaMatricula::processosParaGravar($plano);
        $pedido->update(['composicao' => $comp]);
    }

    /**
     * Abre os lotes das pessoas (vendedores e donos anteriores) e o da prefeitura, e grava no pedido.
     * No R2 roda depois da leitura (os donos anteriores saem dela); no kit, junto do inteiro teor.
     *
     * Com o plano da matrícula (só no Posso comprar?), abre também o co-dono e o cônjuge, com a
     * composição de vendedor e só na UF do imóvel, e grava quem ficou de fora e os processos dos ônus.
     *
     * @param  array{consultar: list<array<string,mixed>>, sem_documento: list<array<string,mixed>>}  $donos
     * @param  array{pessoas: list<array<string,mixed>>, fora: list<array<string,mixed>>, processos: list<array<string,mixed>>, processos_fora: list<array<string,mixed>>}|null  $plano
     */
    private function abrirPessoas(RelatorioPedido $pedido, string $modo, array $donos, ?array $plano = null): void
    {
        $opcoes = (array) data_get($pedido->composicao, 'opcoes', []);
        $vendedores = (array) ($opcoes['vendedores'] ?? []);
        $uf = (string) data_get($opcoes, 'imovel.uf');

        $pessoas = [];
        foreach ($vendedores as $i => $v) {
            $mapa = $this->composicao->pessoa($modo, $v['tipo_pessoa'], $uf, $v['uf'] ?? null, $v);
            $dadosKit = $modo === 'escritura' ? PedidoRelatorioImovel::alvoDadosKit($v, $uf) : [];
            $mapa = CreditoRelatorio::acrescentarFontes($mapa, (array) data_get($pedido->composicao, "preco.credito_por_alvo.{$i}", []), $uf);
            $lotes = [];
            foreach ($mapa as $ufLote => $fontes) {
                $lotes[] = $this->lotes->abrir($pedido, $this->pedidos->alvoPessoa($pedido, $v, (string) $ufLote, $dadosKit), $fontes, RelatorioPedido::ETAPA_PROCESSOS)->id;
                $pedido->refresh();
            }
            $pessoas[] = ['papel' => 'vendedor', 'origem' => 'informado', 'indice' => $i, 'documento' => $v['documento'], 'nome' => $v['nome'], 'tipo_pessoa' => $v['tipo_pessoa'], 'fontes' => $mapa, 'lotes' => $lotes];
        }
        // Vigia e anunciar: o pacote do próprio modo (o vigia repete no começo e na véspera).
        $pessoas = array_merge($pessoas, $this->pessoasDoPlano($pedido, in_array($modo, ['vigia', 'anunciar', ...ComposicaoImovel::MODOS_RURAIS], true) ? $modo : 'compra', (array) ($plano['pessoas'] ?? []), $uf));
        foreach ($donos['consultar'] as $d) {
            $fontes = $this->composicao->donoAnterior($d['tipo_pessoa'], $uf);
            $lotes = $fontes === [] ? [] : [$this->lotes->abrir($pedido, $this->pedidos->alvoPessoa($pedido, $d, $uf), $fontes, RelatorioPedido::ETAPA_PROCESSOS)->id];
            $pedido->refresh();
            $pessoas[] = ['papel' => 'dono_anterior', 'documento' => $d['documento'], 'nome' => $d['nome'], 'tipo_pessoa' => $d['tipo_pessoa'],
                'data_transmissao' => $d['data'], 'ato' => $d['ato'], 'fontes' => [$uf => $fontes], 'lotes' => $lotes];
        }

        // Prefeitura num lote só: o bloco de SP (pelo SQL) e a certidão de IPTU (cidade e inscrição).
        $prefeitura = ['fontes' => [], 'lotes' => []];
        $fontesPrefeitura = [];
        $extra = [];
        if (! empty($opcoes['prefeitura']) && ($fontes = $this->composicao->prefeitura($uf, 'São Paulo', (string) ($opcoes['sql'] ?? ''))) !== []) {
            $fontesPrefeitura = $fontes;
            $extra = ['sql' => (string) $opcoes['sql'], 'municipio' => 'São Paulo'];
        }
        if (($iptu = $this->composicao->iptu($opcoes)) !== []) {
            $fontesPrefeitura = array_merge($fontesPrefeitura, $iptu);
            $extra += ['imovel_prefeitura' => (string) $opcoes['iptu']['prefeitura'], 'inscricao_imobiliaria' => (string) $opcoes['iptu']['inscricao']];
        }
        if ($fontesPrefeitura !== []) {
            $alvo = $this->pedidos->alvoPessoa($pedido, $vendedores[0], $uf, $extra);
            $prefeitura = ['fontes' => $fontesPrefeitura, 'lotes' => [$this->lotes->abrir($pedido, $alvo, $fontesPrefeitura, RelatorioPedido::ETAPA_PROCESSOS)->id]];
            $pedido->refresh();
        }

        $comp = (array) $pedido->composicao;
        $comp['donos_sem_documento'] = $donos['sem_documento'];
        $comp['pessoas'] = $pessoas;
        $comp['prefeitura_lotes'] = $prefeitura;
        if ($plano !== null) {
            $comp['pessoas_fora'] = $plano['fora'];
            [$comp['processos_onus'], $comp['processos_onus_status']] = PessoasDaMatricula::processosParaGravar($plano);
        }
        $pedido->update(['composicao' => $comp]);
    }

    /**
     * CIB do imóvel num lote próprio (22/12/2026): o alvo dele (código, ou cidade e inscrição) não se mistura
     * com o da prefeitura, que usa a inscrição do IPTU no formato da cidade.
     */
    private function abrirCib(RelatorioPedido $pedido): void
    {
        $comp = (array) $pedido->composicao;
        $opcoes = (array) ($comp['opcoes'] ?? []);
        if (! empty($comp['cib_lotes']['lotes']) || ($fontes = $this->composicao->cib($opcoes)) === []) {
            return;
        }
        $vendedores = (array) ($opcoes['vendedores'] ?? []);
        $alvo = $this->pedidos->alvoPessoa($pedido, $vendedores[0], (string) data_get($opcoes, 'imovel.uf'), ComposicaoImovel::alvoCib((array) $opcoes['cib']));
        $lote = $this->lotes->abrir($pedido, $alvo, $fontes, RelatorioPedido::ETAPA_PROCESSOS);
        $pedido->refresh();
        $comp = (array) $pedido->composicao;
        $comp['cib_lotes'] = ['fontes' => $fontes, 'lotes' => [$lote->id]];
        $pedido->update(['composicao' => $comp]);
    }

    private function abrirRural(RelatorioPedido $pedido, array $opcoes, array $vendedor, string $uf): void
    {
        foreach ($this->composicao->alvosTerra($opcoes, $vendedor['tipo_pessoa']) as $chave => $consulta) {
            $pedido->refresh();
            if (data_get($pedido->composicao, 'terra_lotes.'.$chave) !== null) {
                continue;
            }

            \Illuminate\Support\Facades\DB::transaction(function () use ($pedido, $vendedor, $uf, $chave, $consulta) {
                $campos = $consulta['campos'];
                if ($chave === ComposicaoImovel::CCIR && data_get($pedido->composicao, 'opcoes.modo') !== 'terra') {
                    $campos['imovel_uf'] = $campos['uf_sede'];
                }
                $alvo = $this->pedidos->alvoPessoa($pedido, $vendedor, $uf, $campos);
                $lote = $this->lotes->abrir($pedido, $alvo, $consulta['fontes'], RelatorioPedido::ETAPA_PROCESSOS);
                $comp = (array) $pedido->fresh()->composicao;
                $comp['terra_lotes'][$chave] = $lote->id;
                $pedido->update(['composicao' => $comp]);
            });
        }
    }

    // ── 4.4 a 4.6 Espera ───────────────────────────────────────────────────────────────────────

    private function esperarPessoas(RelatorioPedido $pedido): void
    {
        $processosPendentes = data_get($pedido->composicao, 'processos_onus_status') === 'pendente';
        $teto = max(1, (int) config('relatorios.imovel.processos_onus_timeout_min', 20));
        if ($processosPendentes && ($pedido->etapa_iniciada_em?->lt(now()->subMinutes($teto)) ?? false)) {
            $this->fecharProcessosSemResposta($pedido);
            $pedido->refresh();
            $processosPendentes = false;
        }

        if ($processosPendentes || ! $this->lotes->fechados($pedido->lotesDa(RelatorioPedido::ETAPA_PROCESSOS))) {
            $this->esperar($pedido);

            return;
        }
        $this->avancar($pedido, RelatorioPedido::ETAPA_MONTAGEM);
    }

    /** O job dos processos não terminou no teto: o que faltou sai como sem resposta e o relatório segue. */
    private function fecharProcessosSemResposta(RelatorioPedido $pedido): void
    {
        ConsultarProcessosOnusJob::fecharSemResposta($pedido->id);
        Log::warning('relatorio imovel: processos dos ônus sem resposta no teto', ['pedido' => $pedido->id]);
    }

    /** Kit: passou o teto de espera do inteiro teor (`relatorios.imovel.escritura.timeout_documento_horas`). */
    private function escrituraEstourou(RelatorioPedido $pedido): bool
    {
        $horas = max(1, (int) config('relatorios.imovel.escritura.timeout_documento_horas', 72));

        return $pedido->etapa_iniciada_em?->lt(now()->subHours($horas)) ?? false;
    }

    private function esperar(RelatorioPedido $pedido, ?int $segundos = null): void
    {
        GerarRelatorioJob::despachar($pedido)->delay(now()->addSeconds($segundos ?? max(1, (int) config('relatorios.espera_segundos', 15))));
    }

    private function avancar(RelatorioPedido $pedido, string $etapa): void
    {
        $pedido->update(['etapa' => $etapa, 'etapa_iniciada_em' => now(), 'erro' => null]);
        GerarRelatorioJob::despachar($pedido);
    }
}
