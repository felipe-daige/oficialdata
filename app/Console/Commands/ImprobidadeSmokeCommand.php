<?php

namespace App\Console\Commands;

use App\Services\Consultas\Providers\CnjImprobidadeProvider;
use Illuminate\Console\Command;

/**
 * Recon PAGO do provider nativo do CNJ improbidade — delega ao {@see CnjImprobidadeProvider} real
 * e imprime o desfecho, sem tocar em saldo nem em banco.
 *
 * 🔴 NÃO cobra saldo do cliente. NÃO persiste em `consulta_lotes` / `consulta_resultados`. Mas a
 *    chamada ao provider é REAL: usa `services.twocaptcha.key` de verdade e consome um token do
 *    2Captcha (~R$ 0,01) a cada execução contra a origem. É recon, e recon aqui custa dinheiro —
 *    rodar só com documento conhecido, anotando o resultado em `docs/provedores/cnj-improbidade/smokes.md`.
 *
 * O PDF da Certidão oficial, quando emitido, é gravado pelo próprio provider em
 * `storage/app/rpa/improbidade/…`; este comando só reporta o caminho (e o tamanho, com `--salvar-pdf`).
 */
class ImprobidadeSmokeCommand extends Command
{
    protected $signature = 'improbidade:smoke {documento : CPF (11) ou CNPJ (14), só números} {--salvar-pdf : reporta tamanho do PDF arquivado pelo provider}';

    protected $description = 'Recon pago: chama o provider nativo do CNJ improbidade sem cobrar saldo nem persistir.';

    public function handle(): int
    {
        $this->warn('Smoke: NÃO cobra saldo, NÃO persiste em consulta_lotes/consulta_resultados. Chama o provider nativo direto (consome ~R$ 0,01 de 2Captcha).');

        $doc = preg_replace('/\D/', '', (string) $this->argument('documento'));

        if (strlen($doc) !== 11 && strlen($doc) !== 14) {
            $this->error('documento deve ter 11 (CPF) ou 14 (CNPJ) dígitos.');

            return self::FAILURE;
        }

        $t0 = microtime(true);
        $resp = app(CnjImprobidadeProvider::class)
            ->consultar('cnj/improbidade', ['documento' => $doc]);
        $dt = round(microtime(true) - $t0, 1);

        $this->line("status: {$resp->status}  http: {$resp->httpCode}  billable: ".var_export($resp->billable, true).'  price: '.var_export($resp->price, true)."  ({$dt}s)");

        if ($resp->mensagem) {
            $this->line('mensagem: '.$resp->mensagem);
        }

        $d0 = $resp->raw['data'][0] ?? null;

        if (is_array($d0)) {
            $veredito = ($d0['certidao_negativa'] ?? false)
                ? 'NEGATIVA'
                : (($d0['certidao_positiva'] ?? false) ? 'POSITIVA' : '—');

            $this->line('veredito: '.$veredito
                .'  registros: '.($d0['registros'] ?? '—')
                .'  certidao_codigo: '.($d0['certidao_codigo'] ?? 'null')
                .'  provider_efetivo: '.($d0['_provider_efetivo'] ?? 'cnj')
                .'  certidao_oficial: '.var_export($d0['_certidao_oficial'] ?? null, true));

            foreach (($d0['registros_lista'] ?? []) as $i => $r) {
                $this->line("  [$i] ".json_encode($r, JSON_UNESCAPED_UNICODE));

                if ($i >= 4) {
                    $this->line('  …');
                    break;
                }
            }

            $arq = $d0['arquivo_rpa'] ?? null;

            if ($arq && $this->option('salvar-pdf')) {
                // O provider grava via `file_put_contents(storage_path('app/'.$path))`, NÃO no
                // disco `local` (raiz em `storage/app/private` no Laravel 11). Checar o fs direto.
                $absoluto = storage_path('app/'.$arq);

                if (file_exists($absoluto)) {
                    $this->info('PDF arquivado: '.$arq.'  ('.filesize($absoluto).' bytes)');
                } else {
                    $this->line("arquivo não encontrado em storage/app/{$arq}");
                }
            } elseif ($arq) {
                $this->line('arquivo_rpa: '.$arq);
            }
        }

        return self::SUCCESS;
    }
}
