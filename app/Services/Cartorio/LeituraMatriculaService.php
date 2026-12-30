<?php

namespace App\Services\Cartorio;

use App\Jobs\LerMatriculaJob;
use App\Models\ConsultaResultado;
use App\Models\MatriculaLeitura;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\SaldoService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Compra da leitura da matrícula: autorização, reuso, débito, despacho e estorno.
 * Spec: docs/produtos/leitura-matricula.md §6.
 *
 * 🔴 Guarda de ESTADO, não lock: `UNIQUE (account_id, arquivo_sha256)` é quem garante que o mesmo
 * documento na mesma conta não é lido nem cobrado duas vezes — inclusive no segundo clique que
 * chega depois do primeiro terminar. Entre contas não se reusa: o documento é de quem pagou o
 * emolumento.
 */
class LeituraMatriculaService
{
    public const TIPO_LANCAMENTO = 'leitura_matricula';

    public const TIPO_ESTORNO = 'leitura_matricula_refund';

    public const FONTES = ['registradores_matricula', 'registradores_certidao'];

    public const MENSAGEM_ESTORNO = 'Não conseguimos ler este documento com segurança. O valor voltou para o seu saldo.';

    /**
     * Falha do nosso lado (serviço de IA fora, sem crédito, sem chave, erro interno) — não do
     * documento. O `motivo` gravado é técnico e fica só no banco: o cliente lê uma frase de gente e
     * recebe o caminho do suporte, sem nome de fornecedor nem detalhe de conta.
     */
    public const MENSAGEM_FALHA = 'A leitura não pôde ser feita agora por uma instabilidade na integração com o serviço de leitura. O valor voltou integralmente para o seu saldo. Tente de novo em alguns minutos e, se continuar, fale com a gente pelo WhatsApp.';

    public function __construct(
        private SaldoService $saldo,
        private LeituraMatricula $leitor,
        private AccountService $contas,
    ) {}

    public static function liberadoPara(?User $ator): bool
    {
        if ($ator === null) {
            return false;
        }

        return config('cartorio.leitura_matricula.liberado_para', 'admin') === 'todos' || (bool) $ator->is_admin;
    }

    public static function preco(): float
    {
        return round((float) config('cartorio.leitura_matricula.preco', 14.90), 2);
    }

    /**
     * O documento de matrícula/certidão arquivado no resultado, ou null quando não há o que ler.
     *
     * @return array{fonte: string, path: string}|null
     */
    public static function documentoDoResultado(ConsultaResultado $resultado): ?array
    {
        // Alguns lotes guardaram a visualização pela chave executada. Não trocar o
        // documento de resultados antigos que já tinham uma das fontes comerciais.
        foreach ([...self::FONTES, 'registradores_matricula_direta'] as $fonte) {
            $bloco = data_get($resultado->resultado_dados, $fonte);
            $path = is_array($bloco) ? (string) ($bloco['comprovante_arquivo'] ?? '') : '';
            // Em emissão o documento vendido ainda não existe: o arquivo do bloco é provisório
            // (print do portal, recibo do cartório). Mesma regra do download da API.
            $emEmissao = is_array($bloco) && strtoupper(trim((string) ($bloco['status_consulta'] ?? ''))) === 'EM_EMISSAO';
            if ($path !== '' && ! $emEmissao && empty($bloco['comprovante_excluido_em']) && ! str_contains($path, '..')) {
                return ['fonte' => $fonte, 'path' => $path];
            }
        }

        return null;
    }

    /**
     * A leitura já pedida para este arquivo nesta conta — pelo conteúdo (sha256), não pelo
     * resultado: o mesmo PDF lido a partir de outro resultado ou da tela é a mesma leitura.
     */
    public static function leituraDoArquivo(int $accountId, string $arquivoPath): ?MatriculaLeitura
    {
        if (! Storage::disk('local')->exists($arquivoPath)) {
            return null;
        }

        $sha = hash('sha256', (string) Storage::disk('local')->get($arquivoPath));

        // Apagada no prazo: o mesmo PDF enviado de novo é lido outra vez ({@see self::pedir}).
        return MatriculaLeitura::where('account_id', $accountId)->where('arquivo_sha256', $sha)
            ->where('status', '!=', MatriculaLeitura::STATUS_APAGADA)->first();
    }

    /**
     * Pede a leitura. Devolve a linha nova ou a existente (reuso a R$ 0).
     *
     * @throws HttpException 403 (resultado de outra conta / gate) · 404 (sem documento) · 402 (sem saldo)
     */
    public function pedir(User $ator, ?int $resultadoId, string $origem = 'resultado', ?string $arquivoPath = null, bool $relatorioViaApi = false): MatriculaLeitura
    {
        abort_unless(in_array($origem, MatriculaLeitura::ORIGENS, true), 422);
        // O relatório (R2) chama por dentro, já pago; o gate de produto é do botão avulso. A API
        // tem gate próprio (liberação da conta + `api.leitura_matricula.ativa`), conferido antes.
        // `documento`: inclusa na matrícula que o parceiro pediu com `leitura: true` (LeituraDocumentoApi).
        if (! in_array($origem, ['relatorio', 'api', 'documento'], true)) {
            abort_unless(self::liberadoPara($ator), 403);
        }

        $owner = $ator->accountOwner();
        $accountId = (int) $this->contas->ensureForOwner($owner)->account_id;

        if ($resultadoId !== null) {
            $resultado = ConsultaResultado::with('lote')->find($resultadoId);
            // Mesma regra do botão "Ver matrícula (PDF)": o lote é do dono da conta.
            abort_unless($resultado !== null && (int) $resultado->lote?->user_id === (int) $owner->id, 403);
            $documento = self::documentoDoResultado($resultado);
            abort_if($documento === null, 404, 'Este resultado não tem matrícula arquivada.');
            $arquivoPath = $documento['path'];
        }

        abort_if($arquivoPath === null || $arquivoPath === '', 404);
        // O disco é por dono: `comprovantes/{user_id}/...`. Path de outra conta não se lê.
        abort_unless(str_starts_with($arquivoPath, 'comprovantes/'.$owner->id.'/') && ! str_contains($arquivoPath, '..'), 403);
        abort_unless(Storage::disk('local')->exists($arquivoPath), 404, 'O documento arquivado não foi encontrado.');

        $sha = hash('sha256', (string) Storage::disk('local')->get($arquivoPath));

        $existente = MatriculaLeitura::where('account_id', $accountId)->where('arquivo_sha256', $sha)->first();
        if ($existente !== null && ! $existente->semLeitura() && ! $existente->apagada()) {
            return $existente;
        }

        $valor = match ($origem) {
            'relatorio', 'documento' => 0.0,
            'api' => \App\Support\Api\PrecoLeituraApi::para($owner),
            default => self::preco(),
        };

        if ($valor > 0 && ! $this->saldo->hasEnough($owner, $valor)) {
            abort(402, 'Saldo insuficiente para a leitura da matrícula.');
        }

        try {
            $leitura = DB::transaction(function () use ($existente, $accountId, $ator, $resultadoId, $arquivoPath, $sha, $valor, $origem, $owner) {
                $dados = [
                    'account_id' => $accountId,
                    'user_id' => $ator->id,
                    'consulta_resultado_id' => $resultadoId,
                    'arquivo_path' => $arquivoPath,
                    'arquivo_sha256' => $sha,
                    'status' => MatriculaLeitura::STATUS_PENDENTE,
                    'leitura' => null,
                    'alertas' => null,
                    'recusados' => 0,
                    'motivo' => null,
                    'valor_cobrado' => $valor,
                    'saldo_transacao_id' => null,
                    'estornado_em' => null,
                    'origem' => $origem,
                ];

                // Tentativa anterior ilegível/falhou (já estornada) ou apagada no prazo: a mesma linha recomeça.
                $leitura = $existente !== null
                    ? tap(MatriculaLeitura::whereKey($existente->id)->lockForUpdate()->first())->update($dados)
                    : MatriculaLeitura::create($dados);

                if ($valor > 0) {
                    $debito = $this->saldo->debitar($owner, $valor, self::TIPO_LANCAMENTO, 'Leitura da matrícula'.$this->rotuloArquivo($leitura), $leitura);
                    if ($debito === false) {
                        abort(402, 'Saldo insuficiente para a leitura da matrícula.');
                    }
                    $leitura->update(['saldo_transacao_id' => $debito instanceof SaldoTransacao ? $debito->id : null]);
                }

                return $leitura;
            });
        } catch (UniqueConstraintViolationException) {
            // Corrida de dois cliques: o outro venceu e cobrou. Este devolve a linha dele, R$ 0.
            return MatriculaLeitura::where('account_id', $accountId)->where('arquivo_sha256', $sha)->firstOrFail();
        }

        if ($origem === 'relatorio') {
            // O R2 espera o resultado dentro do próprio job.
            $this->processar($leitura, $relatorioViaApi);

            return $leitura->refresh();
        }

        LerMatriculaJob::dispatch($leitura->id)->onQueue($origem === 'documento' ? config('api.relatorios.fila') : null);

        return $leitura;
    }

    /** Executa a leitura (no job, ou direto para o R2) e estorna o que não entregou. */
    public function processar(MatriculaLeitura $leitura, bool $relatorioViaApi = false): void
    {
        $linha = DB::transaction(function () use ($leitura) {
            $linha = MatriculaLeitura::whereKey($leitura->id)->lockForUpdate()->first();
            if ($linha === null || $linha->status !== MatriculaLeitura::STATUS_PENDENTE) {
                return null;
            }
            $linha->update(['status' => MatriculaLeitura::STATUS_PROCESSANDO]);

            return $linha;
        });

        if ($linha === null) {
            return;
        }

        try {
            $origemCusto = match ($linha->origem) {
                'relatorio' => $relatorioViaApi ? 'relatorio_imovel_api' : 'relatorio_imovel',
                'api', 'documento' => 'leitura_matricula_api',
                default => 'leitura_matricula',
            };
            $saida = $this->leitor->paraConta((int) $linha->account_id, $origemCusto)
                ->ler($linha->arquivo_path);
        } catch (\Throwable $e) {
            report($e);
            $saida = ['status' => LeituraMatricula::STATUS_FALHOU, 'leitura' => null, 'recusados' => 0, 'motivo' => 'Erro interno na leitura.', 'medicao' => []];
        }

        $m = (array) $saida['medicao'];
        $leituraConcluida = $saida['leitura'];
        if ($saida['status'] === LeituraMatricula::STATUS_CONCLUIDA) {
            $leituraConcluida['lida_em'] = now()->toISOString();
        }
        $linha->update([
            'status' => $saida['status'],
            'leitura' => $leituraConcluida,
            'alertas' => $saida['leitura'] !== null ? $this->leitor->alertas($saida['leitura']) : null,
            'recusados' => (int) $saida['recusados'],
            'motivo' => $saida['motivo'],
            'modelo' => $m['modelo'] ?? null,
            'tokens_entrada' => $m['tokens_entrada'] ?? null,
            'tokens_saida' => $m['tokens_saida'] ?? null,
            'custo_reais' => $m['custo_reais'] ?? null,
            'segundos' => $m['segundos'] ?? null,
        ]);

        if ($linha->semLeitura()) {
            $this->estornar($linha);
        }

        // Ônus lidos entram no eixo Imóvel do Score de Risco do alvo. Best-effort: a leitura já
        // foi entregue e cobrada; falha aqui não pode virar falha da leitura.
        if ($linha->concluida()) {
            try {
                app(\App\Services\RiskScoreService::class)->aplicarLeituraMatricula($linha);
            } catch (\Throwable $e) {
                report($e);
            }

            try {
                $dono = $linha->account?->owner;
                if ($dono?->is_admin && self::liberadoPara($linha->ator)) {
                    $resultado = $linha->resultado;
                    if ($resultado === null || (int) $resultado->lote?->user_id === $dono->id) {
                        app(\App\Services\Investigacao\MatriculaExplicada::class)->registrar($dono->id, $resultado, $linha);
                    }
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * Leitura do acervo feita num esquema anterior (sem cônjuge, estado civil e regime de bens) é relida
     * para o relatório que precisa deles. 🔴 Sem cobrar de novo: valor, transação de saldo, estorno e origem
     * ficam como estão, e o custo da IA vai ao ledger de provedores como o da leitura do relatório. A
     * releitura que não sai concluída não apaga nada: a leitura antiga continua valendo.
     */
    public function atualizarEsquema(MatriculaLeitura $leitura, bool $relatorioViaApi = false, int $minimo = LeituraMatricula::VERSAO_ESQUEMA): MatriculaLeitura
    {
        if (! $leitura->concluida() || (int) data_get($leitura->leitura, 'versao_esquema', 1) >= $minimo) {
            return $leitura;
        }

        try {
            $saida = $this->leitor->paraConta((int) $leitura->account_id, $relatorioViaApi ? 'relatorio_imovel_api' : 'relatorio_imovel')
                ->ler($leitura->arquivo_path);
        } catch (\Throwable $e) {
            report($e);

            return $leitura;
        }

        if (($saida['status'] ?? null) !== LeituraMatricula::STATUS_CONCLUIDA || ! is_array($saida['leitura'] ?? null)) {
            return $leitura;
        }

        $leitura->update([
            'leitura' => array_intersect_key($leitura->leitura, ['lida_em' => true]) + $saida['leitura'],
            'alertas' => $this->leitor->alertas($saida['leitura']),
            'recusados' => (int) $saida['recusados'],
        ]);

        return $leitura;
    }

    /** Estorno integral, uma vez só (`estornado_em` é a trava). Leitura parcial nunca fica cobrada. */
    public function estornar(MatriculaLeitura $leitura): void
    {
        DB::transaction(function () use ($leitura) {
            $linha = MatriculaLeitura::whereKey($leitura->id)->lockForUpdate()->first();
            if ($linha === null || $linha->estornado_em !== null) {
                return;
            }

            $valor = (float) $linha->valor_cobrado;
            if ($valor > 0 && ($owner = User::find($linha->account?->owner_user_id)) !== null) {
                $this->saldo->add($owner, $valor, type: self::TIPO_ESTORNO,
                    description: 'Estorno da leitura da matrícula #'.$linha->id.': documento não lido com segurança',
                    source: $linha);
            }

            $linha->update(['estornado_em' => now()]);
        });
    }

    private function rotuloArquivo(MatriculaLeitura $leitura): string
    {
        $nome = pathinfo($leitura->arquivo_path, PATHINFO_FILENAME);

        return preg_match('/Matricula\s+(\d+)/i', $nome, $m) ? ' '.$m[1] : ' #'.$leitura->id;
    }
}
