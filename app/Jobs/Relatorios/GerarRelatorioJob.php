<?php

namespace App\Jobs\Relatorios;

use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Services\Consultas\Contracts\FontePaginada;
use App\Services\Consultas\FonteRegistry;
use App\Services\Relatorios\AlvoRelatorio;
use App\Services\Relatorios\ComposicaoEssencial;
use App\Services\Relatorios\LeitorResultados;
use App\Services\Relatorios\LoteRelatorio;
use App\Services\Relatorios\MontarRelatorio;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Support\Cpf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * A máquina de etapas do relatório (§5.2): identificação → principal → processos → montagem.
 *
 * Cada execução faz UM passo e, se precisa esperar lotes, se re-agenda (`espera_segundos`). Não
 * segura worker esperando: os lotes do motor rodam nos mesmos workers, e um job parado esperando
 * outro job na mesma fila é o jeito clássico de travar a fila inteira.
 *
 * 🔴 Estado mora no PEDIDO (`etapa`, `lotes`, `dados_identificacao`, `composicao`), nunca na
 * instância do job: o job é descartável e re-despachado a cada passo, e um worker reiniciado no
 * meio retoma de onde a linha diz.
 */
class GerarRelatorioJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    /**
     * Tipos com etapas próprias depois da identificação (que é comum a todos). O R1 segue nas
     * etapas deste job; tipo novo = uma estratégia com `executar(RelatorioPedido)`.
     */
    private const ESTRATEGIAS = [
        'bens' => \App\Services\Relatorios\ExecutarRelatorioBens::class,
        'inquilino' => \App\Services\Relatorios\ExecutarRelatorioInquilino::class,
        'imovel' => \App\Services\Relatorios\ExecutarRelatorioImovel::class,
    ];

    public function __construct(public int $pedidoId) {}

    public static function despachar(RelatorioPedido $pedido): \Illuminate\Foundation\Bus\PendingDispatch
    {
        return self::dispatch($pedido->id)->onQueue($pedido->filaParceiro());
    }

    public function handle(
        LoteRelatorio $lotes,
        ComposicaoEssencial $composicao,
        AlvoRelatorio $alvos,
        LeitorResultados $leitor,
        RelatorioPedidoService $pedidos,
        FonteRegistry $registry,
    ): void {
        $pedido = RelatorioPedido::find($this->pedidoId);
        if ($pedido !== null && $pedido->tipo === 'bens' && $pedido->status === RelatorioPedido::STATUS_PRONTO) {
            app(\App\Services\Relatorios\ExecutarRelatorioBens::class)->reconciliarUfs($pedido);

            return;
        }
        if ($pedido === null || isset($pedido->composicao['espera_teto']) || ! in_array($pedido->status, [RelatorioPedido::STATUS_FILA, RelatorioPedido::STATUS_PROCESSANDO, RelatorioPedido::STATUS_VIGIANDO], true)) {
            return;
        }

        if ($pedido->status === RelatorioPedido::STATUS_FILA && ! $this->vezDoGrupo($pedido)) {
            $this->esperar(60);

            return;
        }

        if ($pedido->status === RelatorioPedido::STATUS_FILA || $pedido->etapa_iniciada_em === null) {
            $pedido->update(['status' => RelatorioPedido::STATUS_PROCESSANDO, 'etapa_iniciada_em' => $pedido->etapa_iniciada_em ?? now()]);
        }

        // Inclusive pedidos que avançaram com o limite antigo: nenhum PDF sai com entrega ativa.
        if ($pedido->etapa === RelatorioPedido::ETAPA_MONTAGEM && ! $lotes->fechados($pedido->todosLotes())) {
            $this->esperar();

            return;
        }

        // O Conhecer guarda `tipo = essencial`: quem o separa do R1 é a composição, lida antes do mapa por tipo.
        if ($pedido->conhecer() && $pedido->etapa !== RelatorioPedido::ETAPA_IDENTIFICACAO) {
            app(\App\Services\Relatorios\Conhecer\ExecutarRelatorioConhecer::class)->executar($pedido);

            return;
        }

        // O R2 não identifica pessoa: a etapa 1 dele é o documento do imóvel (estratégia própria).
        if (isset(self::ESTRATEGIAS[$pedido->tipo]) && ($pedido->etapa !== RelatorioPedido::ETAPA_IDENTIFICACAO || $pedido->tipo === 'imovel')) {
            app(self::ESTRATEGIAS[$pedido->tipo])->executar($pedido);

            return;
        }

        match ($pedido->etapa) {
            RelatorioPedido::ETAPA_IDENTIFICACAO => $this->identificacao($pedido, $lotes, $composicao, $alvos, $leitor, $pedidos),
            RelatorioPedido::ETAPA_PRINCIPAL => $this->principal($pedido, $lotes, $composicao, $alvos),
            RelatorioPedido::ETAPA_PROCESSOS => $this->processos($pedido, $lotes, $composicao, $alvos, $leitor, $registry),
            RelatorioPedido::ETAPA_MONTAGEM => $this->montagem($pedido),
            default => null,
        };
    }

    /** Falha definitiva do job (três exceções seguidas): nada foi entregue, devolve tudo. */
    public function failed(\Throwable $e): void
    {
        $pedido = RelatorioPedido::find($this->pedidoId);
        if ($pedido === null || ! $pedido->aberto()) {
            return;
        }
        // Vigia: a base e as rodadas já foram entregues; uma rodada que falha volta na próxima passada
        // do `relatorios:vigiar`. Devolver tudo aqui apagaria semanas de acompanhamento.
        if ($pedido->status === RelatorioPedido::STATUS_VIGIANDO) {
            Log::warning('relatorio: rodada do vigia falhou', ['pedido' => $pedido->id, 'erro' => $e->getMessage()]);

            return;
        }

        Log::error('relatorio: job falhou', ['pedido' => $pedido->id, 'etapa' => $pedido->etapa, 'erro' => $e->getMessage()]);

        $pedido->update([
            'status' => RelatorioPedido::STATUS_FALHOU,
            'erro' => 'Falha interna ao montar o relatório. O valor foi devolvido ao seu saldo.',
            'concluido_em' => now(),
        ]);
        app(RelatorioPedidoService::class)->estornarTotal($pedido, 'falha interna');
        $this->avisarGrupo($pedido);
    }

    /** Pedido de vários alvos começa por ordem de chegada, poucos por vez. O avulso não espera. */
    private function vezDoGrupo(RelatorioPedido $pedido): bool
    {
        if (! isset($pedido->composicao['grupo'])) {
            return true;
        }

        return RelatorioPedido::whereNotNull('composicao->grupo')
            ->where(fn ($q) => $q->where('status', RelatorioPedido::STATUS_PROCESSANDO)
                ->orWhere(fn ($f) => $f->where('status', RelatorioPedido::STATUS_FILA)->where('id', '<', $pedido->id)))
            ->count() < max(1, (int) config('relatorios.conhecer.grupo_em_andamento', 4));
    }

    /** O último do grupo pode ser o que falhou: o e-mail sai do mesmo jeito. */
    private function avisarGrupo(RelatorioPedido $pedido): void
    {
        if (isset($pedido->composicao['grupo'])) {
            app(\App\Services\Relatorios\MontarRelatorio::class)->avisarQuemPediu($pedido);
        }
    }

    // ── Etapa 1 ─────────────────────────────────────────────────────────────────────────────────

    private function identificacao(
        RelatorioPedido $pedido,
        LoteRelatorio $lotes,
        ComposicaoEssencial $composicao,
        AlvoRelatorio $alvos,
        LeitorResultados $leitor,
        RelatorioPedidoService $pedidos,
    ): void {
        $ident = (array) ($pedido->dados_identificacao ?? []);
        $ids = $pedido->lotesDa(RelatorioPedido::ETAPA_IDENTIFICACAO);

        if ($ids === []) {
            $fontes = $pedido->tipo === 'inquilino'
                ? app(\App\Services\Relatorios\ComposicaoInquilino::class)->identificacao($pedido->tipo_pessoa)
                : $composicao->identificacao($pedido->tipo_pessoa, $pedido->tipo);
            if ($pedido->tipo_pessoa === 'PJ' && (int) data_get($pedido->composicao, 'opcoes.aprofundar_empresas', 0) > 0) {
                $fontes[] = 'participacao_societaria';
            }
            if ($pedido->tipo_pessoa === 'PF' && ! $this->reservarBasePrivada($fontes)) {
                $this->esperar(300);

                return;
            }
            $comp = (array) ($pedido->composicao ?? []);
            $comp['identificacao'] = $fontes;
            $comp['indisponiveis'] = array_values(array_unique(array_merge((array) ($comp['indisponiveis'] ?? []), $composicao->indisponiveis())));
            $pedido->update(['composicao' => $comp]);
            $lotes->abrir($pedido, $alvos->montar($pedido, (string) ($ident['uf'] ?? '')), $fontes, RelatorioPedido::ETAPA_IDENTIFICACAO);
            $this->esperar();

            return;
        }

        if (! $lotes->fechados($ids)) {
            $this->esperar();

            return;
        }

        $dados = $this->dadosDosLotes($ids, $pedido);

        if ($pedido->tipo_pessoa === 'PJ') {
            $this->identificarPj($pedido, $dados, $pedidos);

            return;
        }

        $this->identificarPf($pedido, $dados, $lotes, $composicao, $alvos, $leitor, $pedidos);
    }

    private function identificarPj(RelatorioPedido $pedido, array $dados, RelatorioPedidoService $pedidos): void
    {
        $razao = trim((string) ($dados['razao_social'] ?? ''));
        if ($razao === '') {
            $this->falhar($pedido, $pedidos, 'A Receita Federal não devolveu este CNPJ. Confira o número; o valor foi devolvido ao seu saldo.');

            return;
        }

        $endereco = (array) ($dados['endereco'] ?? []);
        $uf = strtoupper(trim((string) ($endereco['uf'] ?? $dados['uf'] ?? '')));
        $municipio = trim((string) ($endereco['municipio'] ?? $dados['municipio'] ?? ''));

        $ident = array_merge((array) ($pedido->dados_identificacao ?? []), [
            'nome' => $razao,
            'uf' => $uf !== '' ? $uf : ((array) $pedido->dados_identificacao)['uf'] ?? null,
            'municipio' => $municipio !== '' ? $municipio : (((array) $pedido->dados_identificacao)['municipio'] ?? null),
            'situacao' => $dados['situacao_cadastral'] ?? null,
            'data_inicio_atividade' => $dados['data_inicio_atividade'] ?? null,
        ]);

        $ufs = $pedido->tipo === 'bens' ? (array) $pedido->ufs : ($pedido->ufs ?: array_filter([$ident['uf'] ?? null]));
        $this->avancar($pedido, RelatorioPedido::ETAPA_PRINCIPAL, ['dados_identificacao' => $ident, 'ufs' => array_values($ufs)]);
    }

    private function identificarPf(
        RelatorioPedido $pedido,
        array $dados,
        LoteRelatorio $lotes,
        ComposicaoEssencial $composicao,
        AlvoRelatorio $alvos,
        LeitorResultados $leitor,
        RelatorioPedidoService $pedidos,
    ): void {
        $ident = (array) ($pedido->dados_identificacao ?? []);
        $privada = (array) ($leitor->bloco($dados, 'investigativa_cpf') ?? []);
        $nomeSocio = data_get($pedido->composicao, 'socio_anexo.nome');
        if ($nomeSocio !== null) {
            // Data escolhida no modal é sugestão para a Receita; nunca confirmação oficial.
            $ident['nascimento_iso'] = $ident['nascimento_iso'] ?? $this->dataIso((string) data_get($pedido->composicao, 'socio_anexo.nascimento_sugerido', ''));
            foreach ([$privada['nome'] ?? null, data_get($leitor->bloco($dados, 'cadastro_pf') ?? [], 'nome')] as $nomeRetornado) {
                if (filled($nomeRetornado) && \App\Services\Rfb\NomeCanonico::normalizar($nomeRetornado) !== \App\Services\Rfb\NomeCanonico::normalizar($nomeSocio)) {
                    $this->falhar($pedido, $pedidos, 'A identificação retornada diverge do sócio escolhido. Pesquisa patrimonial não iniciada.');

                    return;
                }
            }
        }

        // R4: o cadastro do bureau licenciado (Quod) faz o papel da base privada — nome, nascimento
        // e endereços para chegar à Receita. Telefone não sai daqui.
        $quod = (array) ($leitor->bloco($dados, 'cadastro_quod') ?? []);
        if (trim((string) ($privada['nome'] ?? '')) === '' && trim((string) ($quod['nome'] ?? '')) !== '') {
            $privada = [
                'nome' => $quod['nome'],
                'nascimento' => (string) ($quod['data_nascimento'] ?? ''),
                'enderecos' => array_values(array_map(fn ($r) => (string) ($r['contato'] ?? ''), array_filter(
                    (array) ($quod['registros'] ?? []), fn ($r) => is_array($r) && ($r['tipo'] ?? '') === 'Endereço',
                ))),
            ];
        }

        // O que a base privada sabe da pessoa — indício, só para chegar à Receita.
        if ($privada !== [] && ! isset($ident['privada_lida'])) {
            $ident['privada_lida'] = true;
            $ident['nome'] = $ident['nome'] ?? (trim((string) ($privada['nome'] ?? '')) ?: null);
            $ident['nascimento_iso'] = $ident['nascimento_iso'] ?? $this->dataIso((string) ($privada['nascimento'] ?? ''));
            $ident['uf_privada'] = $this->ufDoEndereco((array) ($privada['enderecos'] ?? []));
        }

        // Sem data pela CPF: tenta pelo nome que o cliente informou, uma vez.
        $buscaNome = $composicao->buscaPorNome();
        if ($nomeSocio === null && empty($ident['nascimento_iso']) && filled($pedido->nome_informado) && $buscaNome !== null && empty($ident['busca_nome_feita'])) {
            if (! $this->reservarBasePrivada([$buscaNome])) {
                $this->esperar(300);

                return;
            }
            $ident['busca_nome_feita'] = true;
            $pedido->update(['dados_identificacao' => $ident]);
            $lotes->abrir($pedido, $alvos->montar($pedido, '', ['nome_busca' => $pedido->nome_informado]), [$buscaNome], RelatorioPedido::ETAPA_IDENTIFICACAO);
            $this->esperar();

            return;
        }

        if (empty($ident['nascimento_iso']) && ! empty($ident['busca_nome_feita'])) {
            foreach ((array) (($leitor->bloco($dados, (string) $buscaNome) ?? [])['candidatos'] ?? []) as $candidato) {
                if (Cpf::digitos((string) ($candidato['cpf'] ?? '')) === $pedido->documento) {
                    $ident['nascimento_iso'] = $this->dataIso((string) ($candidato['nascimento'] ?? ''));
                }
            }
        }

        $cadastroPf = (array) ($leitor->bloco($dados, 'cadastro_pf') ?? []);
        $confirmada = trim((string) ($cadastroPf['nome'] ?? '')) !== '';

        if ($confirmada) {
            $ident['nome'] = trim((string) $cadastroPf['nome']);
            $ident['situacao'] = $cadastroPf['situacao_cadastral'] ?? $cadastroPf['status'] ?? null;
            $ident['falecido'] = (bool) ($cadastroPf['falecido'] ?? false);
            $ident['nascimento_confirmado'] = true;
            $ufs = $pedido->tipo === 'bens' ? (array) $pedido->ufs : ($pedido->ufs ?: array_filter([$ident['uf_privada'] ?? null]));
            $ident['uf'] = $ufs[0] ?? null;
            $this->avancar($pedido, RelatorioPedido::ETAPA_PRINCIPAL, ['dados_identificacao' => $ident, 'ufs' => array_values($ufs)]);

            return;
        }

        $tentativas = (int) ($ident['confirmacoes'] ?? 0);
        $confirmacao = $composicao->confirmacaoPf();

        if (! empty($ident['nascimento_iso']) && $confirmacao !== [] && $tentativas < (int) ($ident['confirmacoes_permitidas'] ?? 1)) {
            $ident['confirmacoes'] = $tentativas + 1;
            $pedido->update(['dados_identificacao' => $ident]);
            $lotes->abrir($pedido, $alvos->montar($pedido, '', ['birthdate' => $ident['nascimento_iso']]), $confirmacao, RelatorioPedido::ETAPA_IDENTIFICACAO);
            $this->esperar();

            return;
        }

        // Sem confirmação possível: a Receita fora do ar não pode travar o relatório inteiro — se a
        // base privada achou a pessoa, segue com a identificação marcada como não confirmada.
        if ($confirmacao === [] && ($ident['nome'] ?? null)) {
            $ufs = $pedido->tipo === 'bens' ? (array) $pedido->ufs : ($pedido->ufs ?: array_filter([$ident['uf_privada'] ?? null]));
            $ident['uf'] = $ufs[0] ?? null;
            $ident['nascimento_confirmado'] = false;
            $this->avancar($pedido, RelatorioPedido::ETAPA_PRINCIPAL, ['dados_identificacao' => $ident, 'ufs' => array_values($ufs)]);

            return;
        }

        if ($pedido->tipo === 'bens') {
            $ident['nascimento_confirmado'] = false;
            $ident['uf'] = $ident['uf_privada'] ?? null;
            $this->avancar($pedido, RelatorioPedido::ETAPA_PRINCIPAL, ['dados_identificacao' => $ident]);

            return;
        }

        // Pedido de parceiro pela API (o R4 da Ficha): não há tela para responder, e parar prenderia o
        // pedido pago. Segue com a identificação marcada como não confirmada, como a busca de bens. O
        // Conhecer também segue: o que a Receita não confirmou sai na parte do cadastro.
        if (data_get($pedido->composicao, 'referencia_parceiro') !== null || $pedido->conhecer()) {
            $ufs = $pedido->ufs ?: array_filter([$ident['uf_privada'] ?? null]);
            $ident['uf'] = $ufs[0] ?? null;
            $ident['nascimento_confirmado'] = false;
            $this->avancar($pedido, RelatorioPedido::ETAPA_PRINCIPAL, ['dados_identificacao' => $ident, 'ufs' => array_values($ufs)]);

            return;
        }

        // §5.3: a Receita recusou (ou não há data) — pede a data na tela, sem cobrança extra.
        $pedido->update([
            'dados_identificacao' => $ident,
            'status' => RelatorioPedido::STATUS_AGUARDANDO_DADOS,
            'erro' => empty($ident['nascimento_iso'])
                ? 'Não encontramos a data de nascimento deste CPF. Informe a data para continuar.'
                : 'A Receita Federal não confirmou a data de nascimento encontrada. Informe a data correta para continuar.',
        ]);
    }

    // ── Etapa 2 ─────────────────────────────────────────────────────────────────────────────────

    private function principal(RelatorioPedido $pedido, LoteRelatorio $lotes, ComposicaoEssencial $composicao, AlvoRelatorio $alvos): void
    {
        $ids = $pedido->lotesDa(RelatorioPedido::ETAPA_PRINCIPAL);

        if ($ids === []) {
            $ident = (array) ($pedido->dados_identificacao ?? []);
            $ufBase = (string) ($ident['uf'] ?? ($pedido->ufs[0] ?? ''));
            $mapa = $composicao->principal($pedido->tipo_pessoa, $ufBase, (array) $pedido->ufs, $pedido->tipo);

            $comp = (array) ($pedido->composicao ?? []);
            $comp['principal'] = $mapa = \App\Services\Relatorios\CreditoRelatorio::acrescentarFontes($mapa,
                (array) data_get($comp, 'preco.credito_por_alvo.0', []), $ufBase);
            $comp['indisponiveis'] = array_values(array_unique(array_merge((array) ($comp['indisponiveis'] ?? []), $composicao->indisponiveis())));
            $comp['ufs_sem_cobertura'] = $composicao->ufsSemCobertura((array) $pedido->ufs, $pedido->tipo_pessoa);
            $pedido->update(['composicao' => $comp]);

            foreach ($mapa as $uf => $fontes) {
                $lotes->abrir($pedido, $alvos->montar($pedido, (string) $uf), $fontes, RelatorioPedido::ETAPA_PRINCIPAL);
            }
            $this->esperar();

            return;
        }

        if (! $lotes->fechados($ids)) {
            $this->esperar();

            return;
        }

        $this->avancar($pedido, RelatorioPedido::ETAPA_PROCESSOS);
    }

    // ── Etapa 3 ─────────────────────────────────────────────────────────────────────────────────

    private function processos(
        RelatorioPedido $pedido,
        LoteRelatorio $lotes,
        ComposicaoEssencial $composicao,
        AlvoRelatorio $alvos,
        LeitorResultados $leitor,
        FonteRegistry $registry,
    ): void {
        $comp = (array) ($pedido->composicao ?? []);

        if (! array_key_exists('processos', $comp)) {
            $dados = $this->dadosDosLotes($pedido->lotesDa(RelatorioPedido::ETAPA_PRINCIPAL), $pedido);
            ['mapa' => $mapa, 'motivo' => $motivo] = $this->processosAPedir($pedido, $dados, $composicao, $leitor);

            $comp['processos'] = $mapa;
            // Lido pela trilha do passo 4: o cliente vê POR QUE a etapa cresceu.
            $comp['processos_motivo'] = $motivo;
            $pedido->update(['composicao' => $comp]);

            foreach ($mapa as $uf => $fontes) {
                $lotes->abrir($pedido, $alvos->montar($pedido, (string) $uf), $fontes, RelatorioPedido::ETAPA_PROCESSOS);
            }
            if ($mapa === []) {
                $this->avancar($pedido, RelatorioPedido::ETAPA_MONTAGEM);

                return;
            }
            $this->esperar();

            return;
        }

        $ids = $pedido->lotesDa(RelatorioPedido::ETAPA_PROCESSOS);
        if (! $lotes->fechados($ids)) {
            $this->esperar();

            return;
        }

        // Paginação: até `paginas_max_por_tribunal` por fonte, a R$ 0 (o pedido já pagou).
        if (! array_key_exists('paginacao', $comp)) {
            $comp['paginacao'] = self::expandirPaginas($pedido, $ids, $lotes, $registry);
            $pedido->update(['composicao' => $comp]);
            if ($pedido->lotesDa('expansao') !== []) {
                $this->esperar();

                return;
            }
        }

        if (! $lotes->fechados($pedido->lotesDa('expansao'))) {
            $this->esperar();

            return;
        }

        $this->avancar($pedido, RelatorioPedido::ETAPA_MONTAGEM);
    }

    /**
     * §4.3: processos só onde a certidão do tribunal não saiu negativa — e nas UFs que não têm
     * certidão no relatório, onde a pesquisa processual É a evidência.
     *
     * O motivo de cada abertura sai junto, para a trilha do passo 4. Só registra o que de fato
     * abriu lote; `situacoes` guarda o que o leitor disse, porque "não saiu negativa" inclui "não
     * respondeu" e a frase na tela precisa dizer qual foi.
     *
     * @return array{mapa: array<string, list<string>>, motivo: list<array<string, mixed>>}
     */
    private function processosAPedir(RelatorioPedido $pedido, array $dados, ComposicaoEssencial $composicao, LeitorResultados $leitor): array
    {
        $tipo = $pedido->tipo_pessoa;
        $mapa = [];
        $motivo = [];
        $ufs = (array) $pedido->ufs;

        foreach ($ufs as $uf) {
            $certidoes = array_merge(...array_values($composicao->certidoesTj($uf, $tipo) ?: [[]]));
            $naoNegativas = [];
            foreach ($certidoes as $chave) {
                $situacao = $leitor->situacao($dados, $chave);
                if ($situacao !== LeitorResultados::NEGATIVA) {
                    $naoNegativas[$chave] = $situacao;
                }
            }
            $rodar = $certidoes === [] || $naoNegativas !== [];
            if ($rodar && ($fontes = $composicao->processosDaUf($uf, $tipo)) !== []) {
                $mapa[$uf] = $fontes;
                $motivo[] = $certidoes === []
                    ? ['uf' => $uf, 'tipo' => 'sem_certidao']
                    : ['uf' => $uf, 'tipo' => 'certidao', 'fontes' => array_keys($naoNegativas), 'situacoes' => array_values($naoNegativas)];
            }
        }

        // Justiça Federal: certidão do CJF não negativa → processos do TRF das UFs marcadas.
        if ($this->algumLoteTem($pedido, 'certidao_trf')) {
            $situacaoTrf = $leitor->situacao($dados, 'certidao_trf');
            if ($situacaoTrf !== LeitorResultados::NEGATIVA) {
                $jaPedidas = [];
                foreach ($ufs as $uf) {
                    $federais = array_values(array_diff($composicao->processosFederais($uf, $tipo), $jaPedidas));
                    if ($federais !== []) {
                        $mapa[$uf] = array_values(array_unique(array_merge($mapa[$uf] ?? [], $federais)));
                        $jaPedidas = array_merge($jaPedidas, $federais);
                    }
                }
                if ($jaPedidas !== []) {
                    $motivo[] = ['uf' => null, 'tipo' => 'federal', 'fontes' => ['certidao_trf'], 'situacoes' => [$situacaoTrf]];
                }
            }
        }

        return ['mapa' => $mapa, 'motivo' => $motivo];
    }

    private function algumLoteTem(RelatorioPedido $pedido, string $chave): bool
    {
        foreach ((array) data_get($pedido->composicao, 'principal', []) as $fontes) {
            if (in_array($chave, (array) $fontes, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<int>  $ids  lotes da etapa de processos
     * @return array<string, array{total_paginas: int, buscadas_ate: int, restantes: int}>
     */
    public static function expandirPaginas(RelatorioPedido $pedido, array $ids, LoteRelatorio $lotes, FonteRegistry $registry, ?int $teto = null, bool $soSemCusto = false): array
    {
        $teto = max(1, $teto ?? (int) config('relatorios.paginas_max_por_tribunal', 20));
        $saida = [];

        foreach (ConsultaResultado::whereIn('consulta_lote_id', $ids)->get() as $resultado) {
            $dados = (array) $resultado->resultado_dados;
            foreach ($dados as $chave => $bloco) {
                if (! is_array($bloco) || str_starts_with((string) $chave, '_')) {
                    continue;
                }
                $fonte = $registry->get((string) $chave);
                $total = (int) ($bloco['total_paginas'] ?? 0);
                if (! $fonte instanceof FontePaginada || $total < 2) {
                    continue;
                }

                $ate = min($total, $teto, $fonte->paginaMaximaConsultavel() ?? $total);
                $coletadas = array_map('intval', array_merge([(int) ($bloco['pagina_atual'] ?? 1)], (array) ($bloco['paginas_coletadas'] ?? [])));
                if ($soSemCusto && (float) \App\Support\Consultas\CustoFonte::de((string) $chave) > 0) {
                    $ate = min($total, max($coletadas));
                }
                $faltam = array_values(array_diff(range(1, $ate), $coletadas));

                $saida[(string) $chave] = [
                    'total_paginas' => $total,
                    'buscadas_ate' => $ate,
                    'restantes' => max(0, $total - $ate),
                    'resultado_id' => (int) $resultado->id,
                ];

                if ($faltam !== []) {
                    $lotes->expandir($pedido, $resultado, (string) $chave, $faltam);
                    $pedido->refresh();
                }
            }
        }

        return $saida;
    }

    // ── Etapa 4 ─────────────────────────────────────────────────────────────────────────────────

    private function montagem(RelatorioPedido $pedido): void
    {
        if (! app(\App\Services\Relatorios\AprofundamentoEmpresas::class)->executar($pedido)) {
            $this->esperar();

            return;
        }
        app(MontarRelatorio::class)->gerar($pedido);
    }

    // ── Apoio ───────────────────────────────────────────────────────────────────────────────────

    /**
     * O `resultado_dados` do alvo somado entre os lotes listados. Chaves comuns de controle
     * (`_fontes_meta`, `_fontes_erro`, `_fontes_excluidas`) são unidas, não sobrescritas.
     */
    public static function dadosDosLotes(array $ids, ?RelatorioPedido $pedido = null): array
    {
        $soma = [];
        $resultados = ConsultaResultado::whereIn('consulta_lote_id', $ids)->orderBy('id')->get();

        foreach ($resultados as $resultado) {
            foreach ((array) $resultado->resultado_dados as $chave => $valor) {
                if (in_array($chave, ['_fontes_meta', '_fontes_erro', '_fontes_excluidas'], true)) {
                    $soma[$chave] = array_replace((array) ($soma[$chave] ?? []), (array) $valor);

                    continue;
                }
                $soma[$chave] = $valor;
            }
        }

        return $soma;
    }

    private function avancar(RelatorioPedido $pedido, string $etapa, array $extra = []): void
    {
        $pedido->update(array_merge($extra, ['etapa' => $etapa, 'etapa_iniciada_em' => now(), 'erro' => null]));
        self::despachar($pedido);
    }

    private function esperar(?int $segundos = null): void
    {
        self::dispatch($this->pedidoId)->onQueue($this->queue)->delay(now()->addSeconds($segundos ?? max(1, (int) config('relatorios.espera_segundos', 15))));
    }

    private function falhar(RelatorioPedido $pedido, RelatorioPedidoService $pedidos, string $mensagem): void
    {
        $pedido->update(['status' => RelatorioPedido::STATUS_FALHOU, 'erro' => $mensagem, 'concluido_em' => now()]);
        $pedidos->estornarTotal($pedido, 'identificação não concluída');
        $this->avisarGrupo($pedido);
    }

    /** Teto por hora da base privada, contado no sistema inteiro (§5.4). */
    private function reservarBasePrivada(array $fontes): bool
    {
        $privadas = array_intersect($fontes, ['investigativa_cpf', 'busca_cpf_por_nome']);
        if ($privadas === []) {
            return true;
        }

        $chave = 'relatorios:base_privada:'.now()->format('YmdH');
        $limite = max(1, (int) config('relatorios.skynet_por_hora', 20));
        $usados = (int) Cache::get($chave, 0);
        if ($usados + count($privadas) > $limite) {
            return false;
        }
        Cache::put($chave, $usados + count($privadas), now()->addHours(2));

        return true;
    }

    private function dataIso(string $data): ?string
    {
        $data = trim($data);
        if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $data, $m)) {
            return checkdate((int) $m[2], (int) $m[1], (int) $m[3]) ? "{$m[3]}-{$m[2]}-{$m[1]}" : null;
        }
        if (preg_match('#^\d{4}-\d{2}-\d{2}$#', $data)) {
            return $data;
        }

        return null;
    }

    /** "…, CAMPO GRANDE-MS 79040040" → MS. */
    private function ufDoEndereco(array $enderecos): ?string
    {
        foreach ($enderecos as $endereco) {
            $texto = is_array($endereco) ? implode(' ', array_map('strval', $endereco)) : (string) $endereco;
            if (preg_match('/[-\/\s]([A-Z]{2})\s*\d{5}-?\d{3}\b/', $texto, $m) && in_array($m[1], ComposicaoEssencial::UFS, true)) {
                return $m[1];
            }
            if (preg_match('/-([A-Z]{2})\b/', $texto, $m) && in_array($m[1], ComposicaoEssencial::UFS, true)) {
                return $m[1];
            }
            // Quod: "RUA A, 10 - CENTRO - CAMPO GRANDE/MS - CEP 79000000".
            if (preg_match('#/([A-Z]{2})\b#', $texto, $m) && in_array($m[1], ComposicaoEssencial::UFS, true)) {
                return $m[1];
            }
        }

        return null;
    }
}
