<?php

namespace App\Jobs;

use App\Models\ConsultaResultado;
use App\Services\Consultas\CertidaoRegistro;
use App\Services\Consultas\ComprovanteArquivador;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrfDiretaFonteBase;
use App\Services\Consultas\ProviderResolver;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Repede ao CJF SÓ as regiões que a Certidão Unificada não emitiu, e junta as folhas novas ao
 * MESMO PDF que o cliente já tem.
 *
 * 🔴 **Por que horas depois, e não na hora.** O repedido imediato foi medido 6 vezes em
 * 2026-09-27/28 e não entregou nenhuma região: o CJF responde "não foi possível gerar" em 3 s. Mas
 * a recusa é intermitente — o criminal do CNPJ próprio saiu 5/5 às 23:32 e sem o TRF4 às 00:21.
 * Esperar é o que tem chance.
 *
 * É seguro repetir: a certidão é gratuita na origem, o cliente já pagou uma vez e NÃO paga de novo,
 * e pedir certidão de distribuição não é ato jurídico. Cada tentativa é um job novo (`tries = 1`),
 * com a próxima agendada por ele mesmo — assim o intervalo cresce sem depender do `backoff`.
 */
class ComplementarCertidaoCjfJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Espera antes de cada tentativa, em minutos: meia hora, 3 horas, 12 horas. */
    public const ESPERAS_MIN = [30, 180, 720];

    public int $tries = 1;

    public int $timeout = 240;

    public function __construct(
        public int $loteId,
        public string $alvoTipo,
        public int $alvoId,
        public int $userId,
        public string $chave,
        public string $documento,
        public int $tentativa = 1,
    ) {}

    /** Agenda a tentativa `$tentativa` (1-based), ou nada se já passou da última. */
    public static function agendar(int $loteId, string $alvoTipo, int $alvoId, int $userId, string $chave, string $documento, int $tentativa = 1): bool
    {
        $espera = self::ESPERAS_MIN[$tentativa - 1] ?? null;

        if ($espera === null) {
            return false;
        }

        self::dispatch($loteId, $alvoTipo, $alvoId, $userId, $chave, $documento, $tentativa)
            ->delay(now()->addMinutes($espera))
            ->onQueue('rpa');

        return true;
    }

    public function handle(FonteRegistry $registry, ProviderResolver $providers, ComprovanteArquivador $arquivador): void
    {
        $bloco = $this->bloco();
        $fonte = $registry->get($this->chave);

        if ($bloco === null || ! $fonte instanceof CertidaoTrfDiretaFonteBase || empty($bloco['complemento']['pendente'])) {
            return; // outra tentativa já fechou, ou o resultado sumiu
        }

        $faltantes = array_values((array) ($bloco['regioes_indisponiveis'] ?? []));
        if ($faltantes === []) {
            $this->gravar(fn (array $b) => ['complemento' => ['pendente' => false] + (array) ($b['complemento'] ?? [])] + $b);

            return;
        }

        $alvo = ['documento' => $this->documento];
        $params = $fonte->params($alvo) + [
            'orgaos' => array_map(fn ($s) => 'TRF-'.substr((string) $s, 3), $faltantes),
            'anexar_a' => $this->relativoAoVolume((string) ($bloco['comprovante_arquivo'] ?? $bloco['arquivo_path'] ?? '')),
        ];

        $resp = $providers->resolver($fonte->provider())->consultar($fonte->slugPara($alvo), $params);
        $novo = $resp->status === 'sucesso' && ($resp->raw['pdf'] ?? false)
            ? (array) ($fonte->normalizar($resp->raw, 'sucesso')[$this->chave] ?? [])
            : null;

        // Só aceita a leitura nova se ela AVANÇOU: o PDF juntado tem de conter pelo menos as regiões
        // que o cliente já tinha. Recuo aqui é defeito de junção, e o documento antigo segue valendo.
        if ($novo !== null && count((array) ($novo['regioes_indisponiveis'] ?? [])) < count($faltantes)) {
            $adotado = filled($novo['arquivo_rpa'] ?? null)
                ? $arquivador->adotarArquivoDoRpa($this->userId, $this->chave, (string) $novo['arquivo_rpa'])
                : null;

            if ($adotado !== null && filled($adotado['path'] ?? null)) {
                $bloco = $this->gravar(function (array $b) use ($novo, $adotado): array {
                    $anteriores = array_values(array_filter(array_merge(
                        (array) ($b['comprovantes_anteriores'] ?? []),
                        [$b['comprovante_arquivo'] ?? null],
                    )));

                    return array_merge($b, array_intersect_key($novo, array_flip([
                        'status', 'regioes', 'tribunais_com_feitos', 'regioes_indisponiveis', 'mensagem',
                    ])), [
                        'arquivo_path' => $adotado['path'],
                        'comprovante_arquivo' => $adotado['path'],
                        'comprovante_arquivado_em' => $adotado['arquivado_em'] ?? null,
                        'comprovantes_anteriores' => $anteriores,
                        'arquivo_rpa' => null,
                    ]);
                });

                Log::info('cjf: reconsulta completou regiões', [
                    'lote' => $this->loteId, 'fonte' => $this->chave, 'tentativa' => $this->tentativa,
                    'faltavam' => $faltantes, 'faltam' => $bloco['regioes_indisponiveis'] ?? [],
                ]);
            }
        }

        $aindaFaltam = (array) ($bloco['regioes_indisponiveis'] ?? []);
        $completa = $aindaFaltam === [] || ($bloco['status'] ?? null) === 'Positiva';

        if ($completa) {
            $this->gravar(fn (array $b) => array_merge($b, ['complemento' => [
                'pendente' => false, 'tentativas' => $this->tentativa, 'concluido_em' => now()->toIso8601String(),
            ]]));
            $this->registrarCertidao($fonte);

            return;
        }

        $proxima = self::agendar($this->loteId, $this->alvoTipo, $this->alvoId, $this->userId, $this->chave, $this->documento, $this->tentativa + 1);

        $this->gravar(fn (array $b) => array_merge($b, ['complemento' => array_filter([
            'pendente' => $proxima,
            'tentativas' => $this->tentativa,
            'proxima_em' => $proxima ? now()->addMinutes(self::ESPERAS_MIN[$this->tentativa])->toIso8601String() : null,
            'encerrado_em' => $proxima ? null : now()->toIso8601String(),
        ], fn ($v) => $v !== null)]));
    }

    /** Completou para veredito: agora sim é documento vigente, com alerta de vencimento. */
    private function registrarCertidao(CertidaoTrfDiretaFonteBase $fonte): void
    {
        try {
            app(CertidaoRegistro::class)->registrar(
                $this->chave,
                $fonte->blocoCertidao((array) $this->bloco()),
                $this->userId,
                $this->alvoTipo,
                $this->alvoId,
                $this->documento,
                $this->loteId,
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** `comprovantes/…` no disco `local` → caminho relativo a `storage/app`, que é o que o RPA enxerga. */
    private function relativoAoVolume(string $path): ?string
    {
        if ($path === '' || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        $absoluto = Storage::disk('local')->path($path);
        $raiz = rtrim(storage_path('app'), '/').'/';

        return str_starts_with($absoluto, $raiz) ? substr($absoluto, strlen($raiz)) : null;
    }

    private function bloco(): ?array
    {
        $resultado = $this->resultado();

        return $resultado === null ? null : (array) (((array) $resultado->resultado_dados)[$this->chave] ?? []);
    }

    /**
     * Relê ANTES de gravar: outras fontes do mesmo lote escrevem no `resultado_dados` enquanto este
     * job espera, e gravar a cópia antiga apagaria o trabalho delas.
     */
    private function gravar(callable $mudanca): array
    {
        $resultado = $this->resultado();

        if ($resultado === null) {
            return [];
        }

        $dados = (array) $resultado->resultado_dados;
        $dados[$this->chave] = $mudanca((array) ($dados[$this->chave] ?? []));
        $resultado->resultado_dados = $dados;
        $resultado->save();

        return $dados[$this->chave];
    }

    private function resultado(): ?ConsultaResultado
    {
        $escopo = $this->alvoTipo === 'cliente' ? 'cliente_id' : 'participante_id';

        return ConsultaResultado::where('consulta_lote_id', $this->loteId)
            ->where($escopo, $this->alvoId)
            ->first();
    }
}
