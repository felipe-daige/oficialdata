<?php

namespace App\Models;

use App\Services\RiskScoreService;
use App\Support\SystemCriticalError;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsultaResultado extends Model
{
    protected $table = 'consulta_resultados';

    public const STATUS_PENDENTE = 'pendente';

    public const STATUS_SUCESSO = 'sucesso';

    public const STATUS_ERRO = 'erro';

    public const STATUS_TIMEOUT = 'timeout';

    protected $fillable = [
        'consulta_lote_id',
        'participante_id',
        'cliente_id',
        'alvo_tipo',
        'alvo_documento',
        'resultado_dados',
        'status',
        'error_message',
        'consultado_em',
    ];

    protected $casts = [
        'resultado_dados' => 'array',
        'consultado_em' => 'datetime',
    ];

    /**
     * Resultados cujo cadastro de origem foi excluído — a FK virou NULL e só `alvo_documento`
     * diz de quem eram. A entrega paga sobrevive à exclusão (nullOnDelete desde 2026-09-07);
     * sem este recorte ela sobreviveria inalcançável.
     */
    public function scopeOrfaos($query)
    {
        return $query->whereNull('participante_id')->whereNull('cliente_id');
    }

    /**
     * Lote ao qual este resultado pertence.
     */
    public function lote(): BelongsTo
    {
        return $this->belongsTo(ConsultaLote::class, 'consulta_lote_id');
    }

    public function pessoa(): BelongsTo
    {
        return $this->belongsTo(Pessoa::class);
    }

    /**
     * Participante consultado.
     */
    public function participante(): BelongsTo
    {
        return $this->belongsTo(Participante::class);
    }

    /**
     * Cliente consultado (escopo "clientes" — resultado sem participante_id).
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    /**
     * Retorna se a consulta foi bem sucedida.
     */
    public function isSucesso(): bool
    {
        return $this->status === self::STATUS_SUCESSO;
    }

    /**
     * Alguma fonte deste resultado deixou um documento PAGO e ainda em fila na origem?
     *
     * O `status` da linha continua `sucesso` de propósito — a etapa 1 deu certo, o pedido foi
     * aceito e cobrado, e é isso que a cobrança e o estorno leem. Mas a TELA não pode carimbar
     * "Sucesso" verde sobre um lote cujo documento ainda não existe: o cliente que acabou de pagar
     * R$ 98,00 procura o download, não acha, e conclui que quebrou (ou pede de novo e paga outro
     * emolumento não estornável).
     */
    public function temDocumentoEmEmissao(): bool
    {
        foreach ((array) ($this->resultado_dados ?? []) as $bloco) {
            if (is_array($bloco) && ($bloco['status_consulta'] ?? null) === 'EM_EMISSAO') {
                return true;
            }
        }

        return false;
    }

    /**
     * Retorna se a consulta falhou.
     */
    public function isErro(): bool
    {
        return in_array($this->status, [self::STATUS_ERRO, self::STATUS_TIMEOUT]);
    }

    /**
     * Retorna se ainda está pendente.
     */
    public function isPendente(): bool
    {
        return $this->status === self::STATUS_PENDENTE;
    }

    /**
     * Calcula o score de risco on-demand usando RiskScoreService.
     *
     * @return array{scores: array, eixos: array, cobertura: array, a_favor: list<string>, score_total: ?int, classificacao: string}
     */
    public function calcularScore(): array
    {
        if (empty($this->resultado_dados)) {
            return [
                'scores' => [],
                'eixos' => [],
                'cobertura' => [],
                'a_favor' => [],
                'score_total' => null,
                'classificacao' => 'nao_avaliado',
            ];
        }

        $service = app(RiskScoreService::class);
        $dados = $service->comLeituraMatricula((array) $this->resultado_dados, [(int) $this->id]);
        $avaliacao = $service->avaliar($dados);

        return [
            // Subscores legados das 5 certidões — ainda lidos por alertas e cruzamentos.
            'scores' => $service->calcularScores($dados),
            'eixos' => $avaliacao['eixos'],
            'cobertura' => $avaliacao['cobertura'],
            'a_favor' => $avaliacao['a_favor'],
            'score_total' => $avaliacao['score_total'],
            'classificacao' => $avaliacao['classificacao'],
        ];
    }

    /**
     * Retorna lista de consultas realizadas.
     */
    public function getConsultasRealizadas(): array
    {
        return $this->resultado_dados['consultas_realizadas'] ?? [];
    }

    /**
     * Retorna um dado específico do resultado.
     */
    public function getDado(string $key, mixed $default = null): mixed
    {
        return $this->resultado_dados[$key] ?? $default;
    }

    /**
     * Retorna a mensagem operacional mais útil para exibição na interface.
     */
    public function getMensagemExibivel(): ?string
    {
        $payload = is_array($this->resultado_dados) ? $this->resultado_dados : [];
        $mensagemRaiz = $this->normalizeMensagemExibivel($payload['mensagem'] ?? null);

        $mensagemBloco = null;
        foreach ($this->getMensagemExibivelFallbackBlocks() as $block) {
            if (! array_key_exists($block, $payload)) {
                continue;
            }

            $mensagemBloco = $this->extractMensagemExibivelFromPayload($payload[$block]);

            if ($mensagemBloco !== null) {
                break;
            }
        }

        if ($this->isErro()) {
            // Quando a fonte deixou uma mensagem pública estruturada, ela explica melhor o
            // desfecho do que o fallback de erro crítico. O lote #425 tinha exatamente esse
            // estado: a linha dizia só "Erro", embora o bloco soubesse que a consulta não foi
            // concluída e o ledger já tivesse devolvido o valor integral.
            //
            // `error_message` continua vencendo quando existe: ele passa por
            // `SystemCriticalError`, que neutraliza detalhes internos antes de expor.
            if (blank($this->error_message)) {
                $mensagemPayload = $mensagemRaiz ?? $mensagemBloco;

                if ($mensagemPayload !== null) {
                    return $mensagemPayload;
                }
            }

            $publicError = $this->normalizeMensagemExibivel($this->publicErrorMessage());

            if ($publicError !== null) {
                return $publicError;
            }
        }

        return $mensagemRaiz ?? $mensagemBloco;
    }

    /**
     * A fonte respondeu de forma terminal, mas não localizou correspondências.
     *
     * Isso é serviço entregue e não falha técnica. O status legado da linha pode continuar
     * `erro` (resultado gravado antes da correção da persistência), então a tela precisa ler o
     * desfecho do bloco para não carimbar "Erro" sobre um nada-consta válido.
     *
     * 🔴 **Certidão EMITIDA nunca é "sem resultado", mesmo com `nada_consta = true`.** Nas fontes
     * de LISTA (óbito, participação societária, pesquisa de bens) esse `true` significa "a relação
     * veio vazia" — nenhuma correspondência, que é o que esta função procura. Na CERTIDÃO ele
     * significa **Negativa**: o documento limpo foi emitido, e é exatamente o produto que o cliente
     * comprou. Enquanto os dois casos eram um só, o lote #432 — TJMG cível e criminal, negativas,
     * pagas — anunciava *"a fonte não localizou correspondências para os dados informados"* em cima
     * das duas certidões que tinha acabado de entregar (medido em 2026-08-30).
     *
     * O que separa é o DADO, não uma lista de fontes que envelheceria a cada fonte nova: certidão
     * emitida traz `certidao_codigo`; lista traz `total_registros`.
     */
    public function temRespostaSemResultado(): bool
    {
        $avaliaveis = 0;
        $vazias = 0;

        foreach ((array) ($this->resultado_dados ?? []) as $chave => $bloco) {
            if (str_starts_with((string) $chave, '_') || ! is_array($bloco)) {
                continue;
            }

            $temCodigo = trim((string) ($bloco['certidao_codigo'] ?? '')) !== '';
            $statusConsulta = strtoupper(trim((string) ($bloco['status_consulta'] ?? '')));
            $temNadaConsta = array_key_exists('nada_consta', $bloco);

            // Só fonte que fala o vocabulário de DESFECHO entra na conta. Bloco cadastral (`qsa`,
            // `cnaes`, `email`) não diz nada sobre ter achado ou não, e contá-lo tornaria a
            // resposta sempre "teve resultado".
            if (! $temCodigo && ! $temNadaConsta && $statusConsulta === '') {
                continue;
            }

            $avaliaveis++;

            // Documento emitido: a fonte entregou o que foi comprado.
            if ($temCodigo) {
                continue;
            }

            if (in_array($statusConsulta, ['NAO_ENCONTRADO', 'NAO_ENCONTRADA'], true)
                || $this->isTruthyFlag($bloco['nada_consta'] ?? null)) {
                $vazias++;
            }
        }

        // 🔴 TODAS têm de estar vazias. Enquanto bastava UMA, o lote #432 — 4 fontes, das quais
        // duas entregaram certidão do TJMG — anunciava "não localizou correspondências" porque o
        // CADIN da SEFAZ-MG, corretamente, não tinha o CNPJ. Uma fonte sem achado é informação
        // sobre aquela fonte, nunca o veredito do alvo inteiro.
        return $avaliaveis > 0 && $vazias === $avaliaveis;
    }

    /**
     * Resolve o regime tributário legível a partir do payload ou do CRT cadastrado.
     */
    public function getRegimeTributarioLabel(): ?string
    {
        $regimePayload = $this->normalizeRegimeTributario($this->getDado('regime_tributario'));

        if ($regimePayload !== null) {
            return $regimePayload;
        }

        if ($this->isTruthyFlag($this->getDado('mei'))) {
            return 'MEI';
        }

        if ($this->isTruthyFlag($this->getDado('simples_nacional'))) {
            return 'Simples Nacional';
        }

        $regimeParticipante = $this->normalizeRegimeTributario($this->participante?->regime_tributario);

        if ($regimeParticipante !== null) {
            return $regimeParticipante;
        }

        $crtResultado = $this->parseCrt($this->getDado('crt'));

        if ($crtResultado !== null) {
            return $this->formatCrt($crtResultado);
        }

        $crtParticipante = $this->parseCrt($this->participante?->crt);

        if ($crtParticipante !== null) {
            return $this->formatCrt($crtParticipante);
        }

        return null;
    }

    /**
     * Documento/nome/UF do alvo quando a consulta é avulsa e nunca virou `Participante` nem
     * `Cliente` (alvo digitado, resolvido só na hora — ver `_alvo_contexto`, gravado por quem
     * resolveu o alvo e consumido hoje só por `RetryConsultaService`/retry de pendências). Sem
     * este fallback, relatório e tela liam `participante?->documento`/`cliente?->documento`
     * (ambos null pra esse caso) e saíam com NOME/documento/situação cadastral vazios — e
     * `is_cpf` sempre `false` (documento nulo não é CPF nem CNPJ), reintroduzindo pro alvo avulso
     * exatamente o bug que a hibridização CPF/CNPJ corrigiu pro alvo vinculado.
     *
     * @return array{documento: ?string, nome: ?string, uf: ?string}
     */
    public function alvoContexto(): array
    {
        $contexto = (array) $this->getDado('_alvo_contexto', []);

        return [
            'documento' => $contexto['documento'] ?? null,
            'nome' => $contexto['nome'] ?? null,
            'uf' => $contexto['uf'] ?? null,
        ];
    }

    /**
     * Situação cadastral do alvo: campo raiz da consulta (CNPJ, minhareceita) ou, na ausência,
     * a situação da fonte nativa `cadastro_pf` — CPF não grava `situacao_cadastral` solto na
     * raiz, só dentro do bloco `cadastro_pf` (CadastroPfFonte::normalizar). Sem este fallback,
     * um CPF com `cadastro_pf` consultado com sucesso ainda aparecia como "não consultada".
     */
    public function getSituacaoCadastralLabel(): ?string
    {
        $situacao = trim((string) $this->getDado('situacao_cadastral'));

        if ($situacao !== '') {
            return $situacao;
        }

        $cadastroPf = is_array($this->getDado('cadastro_pf')) ? $this->getDado('cadastro_pf') : [];
        $situacaoPf = trim((string) ($cadastroPf['situacao_cadastral'] ?? $cadastroPf['status'] ?? ''));

        return $situacaoPf !== '' ? $situacaoPf : null;
    }

    /**
     * Retorna o payload enriquecido para geração de parecer fiscal.
     *
     * @return array<string, mixed>
     */
    public function getParecerFiscalPayload(): array
    {
        $payload = is_array($this->resultado_dados) ? $this->resultado_dados : [];

        $regime = $this->getRegimeTributarioLabel();
        $regimePayload = trim((string) ($payload['regime_tributario'] ?? ''));

        if ($regimePayload === '' && $regime !== null) {
            $payload['regime_tributario'] = $regime;
        }

        return $payload;
    }

    /**
     * Retorna a situação cadastral.
     */
    public function getSituacaoCadastral(): ?string
    {
        return $this->getDado('situacao_cadastral');
    }

    /**
     * Retorna se é optante do Simples Nacional.
     */
    public function isSimples(): ?bool
    {
        return $this->getDado('simples_nacional');
    }

    /**
     * Retorna se é MEI.
     */
    public function isMei(): ?bool
    {
        return $this->getDado('mei');
    }

    /**
     * Retorna dados do SINTEGRA.
     */
    public function getSintegra(): ?array
    {
        return $this->getDado('sintegra');
    }

    /**
     * Retorna dados da CND Federal.
     */
    public function getCndFederal(): ?array
    {
        return $this->getDado('cnd_federal');
    }

    /**
     * Retorna dados do CRF (FGTS).
     */
    public function getCrfFgts(): ?array
    {
        return $this->getDado('crf_fgts');
    }

    /**
     * Retorna dados da CND Estadual.
     */
    public function getCndEstadual(): ?array
    {
        return $this->getDado('cnd_estadual');
    }

    /**
     * Retorna dados da CNDT.
     */
    public function getCndt(): ?array
    {
        return $this->getDado('cndt');
    }

    /**
     * @return array<int, string>
     */
    private function getMensagemExibivelFallbackBlocks(): array
    {
        return [
            // Buscas investigativas da ponte Telegram. São blocos públicos normalizados pelas
            // fontes; sem elas, a linha cai no texto genérico mesmo quando a fonte explica o que
            // ocorreu (foi o caso do lote #425).
            'busca_cpf_por_nome',
            'titular_telefone',
            'titular_email',
            'investigativa_cpf',
            'confirmacao_veicular',
            'cnd_federal',
            'cnd_estadual',
            'crf_fgts',
            'cndt',
            'sintegra',
            'nfe_clearance',
            'cte_clearance',
        ];
    }

    private function extractMensagemExibivelFromPayload(mixed $payload): ?string
    {
        if (! is_array($payload)) {
            return null;
        }

        $mensagem = $this->normalizeMensagemExibivel($payload['mensagem'] ?? null);

        if ($mensagem !== null) {
            return $mensagem;
        }

        if (! empty($payload['errors']) && is_array($payload['errors'])) {
            foreach ($payload['errors'] as $error) {
                $mensagemErro = $this->normalizeMensagemExibivel($error);

                if ($mensagemErro !== null) {
                    return $mensagemErro;
                }
            }
        }

        foreach ($payload as $nestedValue) {
            $mensagemNested = $this->extractMensagemExibivelFromPayload($nestedValue);

            if ($mensagemNested !== null) {
                return $mensagemNested;
            }
        }

        return null;
    }

    private function normalizeMensagemExibivel(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        // Neutraliza referência ao provedor terceirizado em qualquer mensagem exibida.
        $message = trim((string) \App\Support\MensagemPublica::neutralizar((string) $value));

        return $message !== '' ? $message : null;
    }

    private function parseCrt(mixed $value): ?int
    {
        return \App\Support\Crt::valido($value);
    }

    private function formatCrt(int $crt): string
    {
        return \App\Support\Crt::LABELS[$crt];
    }

    private function normalizeRegimeTributario(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $regime = trim((string) $value);

        if ($regime === '') {
            return null;
        }

        return match (mb_strtolower($regime)) {
            'lucro presumido/real',
            'lucro presumido / real' => 'Regime Normal',
            default => $regime,
        };
    }

    private function isTruthyFlag(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (! is_scalar($value) || $value === '') {
            return false;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 'true', 'sim', 'yes'], true);
    }

    /**
     * Retorna o erro pronto para exibição pública.
     *
     * @return array<string, string>
     */
    public function publicErrorUi(array $context = []): array
    {
        if (! $this->isErro() && blank($this->error_message)) {
            return [];
        }

        $defaultContext = [
            'context' => 'consulta-resultado',
            'reference' => $this->lote?->id ? 'Lote #'.$this->lote->id : null,
        ];

        // `forPublicFailure`, não `forAsyncFailure`: nesta tabela o único escritor de
        // `error_message` é `PersistenciaCnpj::gravar()`, com a `mensagem` da FONTE — texto de
        // cliente, não exceção nossa. Descartá-lo fazia a linha do lote #354 dizer "instabilidade
        // interna, fale com o suporte" ao lado de um card que dizia "conferimos, nada foi cobrado".
        return app(SystemCriticalError::class)->forPublicFailure(
            $this->error_message,
            array_merge($defaultContext, $context)
        );
    }

    public function publicErrorMessage(array $context = []): string
    {
        return $this->publicErrorUi($context)['message'] ?? '';
    }
}
