<?php

namespace App\Console\Commands;

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Cndt\CndtOrigem;
use App\Services\Consultas\Cndt\CndtPdf;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Smoke da CNDT/TST: emite UMA certidão real, mede o OCR e a latência ponta a ponta, e
 * (com --fixtures) captura o PDF para `assets-privados/referencias/cndt/`.
 *
 * 🔴 EMITE DE VERDADE. A origem é gratuita, mas isto automatiza um sistema de tribunal e gasta o
 * OCR nosso (~US$ 0,001 no CapSolver, ~R$ 0,015 no 2Captcha). Só rodar com autorização explícita.
 *
 * NÃO cobra saldo, NÃO cria lote, NÃO persiste snapshot, NÃO abre nem fecha o disjuntor da fonte —
 * fala com a origem pelo {@see CndtOrigem}, abaixo do provider. Por isso também **não respeita a
 * trava `rpa.cndt.permitir_emissao`**: o smoke é o caminho de operador, rodado à mão, e existe
 * justamente para provar a origem enquanto a trava do produto está fechada (molde do
 * `clearance:smoke`).
 *
 * ⚠️ Reescrito em 2026-09-05: o TST trocou o JSF por uma API JSON stateless e a emissão deixou de
 * passar pelo contêiner de RPA. Não há mais `--dump-captcha` vindo de sessão pendurada nem
 * `descartar` — cada desafio é independente.
 *
 * Ex: php artisan cndt:smoke 19131243000197 --fixtures
 *
 * 🔴 Salve a saída em arquivo ANTES de rodar (`> smoke.txt 2>&1`) e registre o resultado em
 * `docs/provedores/tst/cndt-smokes.md` — data, alvo, classe, tentativas de OCR, latência, custo.
 */
class CndtSmokeCommand extends Command
{
    protected $signature = 'cndt:smoke
        {documento : CPF (11) ou CNPJ (14) de um alvo conhecido}
        {--tentativas= : máximo de desafios de captcha (default: rpa.cndt.tentativas_captcha)}
        {--fixtures : copia o PDF emitido para assets-privados/referencias/cndt/pdf-<classe>.pdf}
        {--so-desafio : para antes do OCR — valida a origem sem gastar solve nem emitir (R$ 0)}
        {--dump-captcha= : salva a imagem do captcha neste caminho (ex.: storage/app/cndt-captcha.jpg)}
        {--ocr= : solver do captcha — capsolver | 2captcha (default: rpa.cndt.ocr_provider)}';

    protected $description = 'Emite 1 CNDT real direto no TST e mede OCR + latência — sem cobrar nem persistir';

    public function handle(CapSolver $capsolver, \App\Services\Captcha\TwoCaptcha $twocaptcha, CndtOrigem $origem, CndtPdf $leitor): int
    {
        $documento = preg_replace('/\D/', '', (string) $this->argument('documento'));

        if (strlen($documento) !== 11 && strlen($documento) !== 14) {
            $this->error("Documento inválido ({$documento}): precisa de 11 (CPF) ou 14 (CNPJ) dígitos.");

            return self::FAILURE;
        }

        $soDesafio = (bool) $this->option('so-desafio');
        $ocrNome = (string) ($this->option('ocr') ?: config('rpa.cndt.ocr_provider', 'capsolver'));
        $ocr = $ocrNome === '2captcha' ? $twocaptcha : $capsolver;

        if (! $soDesafio && ! $ocr->configurado()) {
            $this->error("Solver {$ocrNome} sem chave configurada — o OCR não roda.");

            return self::FAILURE;
        }

        $tentativas = (int) ($this->option('tentativas') ?: config('rpa.cndt.tentativas_captcha', 4));

        $this->warn('⚠️  Isto EMITE 1 CNDT real e gasta OCR. Não cobra saldo nem persiste.');
        $this->line("Alvo: {$documento} | OCR: {$ocrNome} | tentativas: {$tentativas} | origem: HTTP direto (sem contêiner)");
        $this->newLine();

        $t0 = microtime(true);
        $ocrOk = 0;
        $ocrFalho = 0;
        $latenciasDesafio = [];
        $latenciasOcr = [];
        $latenciasEmissao = [];
        $pdf = null;

        for ($i = 1; $i <= $tentativas; $i++) {
            $this->line("── tentativa {$i}/{$tentativas} ──");

            $td = microtime(true);
            $desafio = $origem->desafio();
            $latenciasDesafio[] = round((microtime(true) - $td) * 1000);

            if (($desafio['estado'] ?? '') !== 'SUCESSO') {
                $this->error('  GET /api/captcha falhou: '.($desafio['codigo'] ?? '?').' — '.($desafio['mensagem'] ?? ''));

                return self::FAILURE;
            }

            $imagem = (string) ($desafio['imagemBase64'] ?? '');

            $this->line('  desafio ok · token='.strlen((string) $desafio['token']).' chars · imagem='
                .strlen($imagem).' b64 · '.end($latenciasDesafio).'ms');

            if ($this->option('dump-captcha') && $i === 1) {
                $destino = base_path((string) $this->option('dump-captcha'));
                File::ensureDirectoryExists(dirname($destino));
                File::put($destino, base64_decode($imagem, true) ?: '');
                $this->line("  captcha salvo: {$destino} (".filesize($destino).' bytes)');
            }

            if ($soDesafio) {
                $this->newLine();
                $this->info('✓ --so-desafio: a origem responde e serve captcha. Nenhum OCR gasto, nada emitido.');

                return self::SUCCESS;
            }

            $to = microtime(true);
            $resposta = $ocr->resolverImagem($imagem, ['case' => false]);
            $latenciasOcr[] = round((microtime(true) - $to) * 1000);

            if ($resposta === null) {
                $ocrFalho++;
                $this->warn('  OCR não leu ('.end($latenciasOcr).'ms) — pegando outro desafio');

                continue;
            }

            $ocrOk++;
            $this->line("  OCR leu \"{$resposta}\" (".end($latenciasOcr).'ms)');

            $te = microtime(true);
            $emissao = $origem->emitir($documento, (string) $desafio['token'], $resposta);
            $latenciasEmissao[] = round((microtime(true) - $te) * 1000);

            if (($emissao['estado'] ?? '') === 'SUCESSO') {
                $pdf = (string) $emissao['pdf'];
                $this->line('  emitiu · '.strlen($pdf).' bytes · '.end($latenciasEmissao).'ms');
                break;
            }

            $codigo = (string) ($emissao['codigo'] ?? '');

            if ($codigo === 'CAPTCHA_RECUSADO') {
                $this->warn('  origem recusou o captcha ('.($emissao['mensagem'] ?? '').') — outro desafio');

                continue;
            }

            $this->error("  POST /api/certidao falhou: {$codigo} — ".($emissao['mensagem'] ?? ''));

            return self::FAILURE;
        }

        $latenciaTotal = round((microtime(true) - $t0) * 1000);

        if ($pdf === null) {
            $this->newLine();
            $this->error("✗ Não emitiu em {$tentativas} tentativas. OCR: {$ocrOk} ok / {$ocrFalho} falho.");

            return self::FAILURE;
        }

        $texto = $leitor->texto($pdf);
        $classe = $leitor->classe($texto);
        $numero = (new \App\Services\Consultas\Fontes\CndtFonte)->codigoValidador($texto);

        $this->newLine();
        $this->table(['Campo', 'Valor'], [
            ['classe', $classe?->value ?? '🔴 NULA (o PDF não classificou — provider devolveria fatal)'],
            ['regular', $classe === null ? '—' : ($classe->regular() ? 'sim' : 'NÃO')],
            ['certidao_codigo', $numero ?? '—'],
            ['pdf', strlen($pdf).' bytes'],
            ['OCR 1ª tentativa', $ocrFalho === 0 ? 'ACERTOU' : "errou {$ocrFalho}x antes de acertar"],
            ['OCR ok/falho', "{$ocrOk} / {$ocrFalho}"],
            ['latência desafio (ms)', implode(', ', $latenciasDesafio)],
            ['latência OCR (ms)', implode(', ', $latenciasOcr)],
            ['latência emissão (ms)', implode(', ', $latenciasEmissao)],
            ['latência total (ms)', $latenciaTotal],
        ]);

        $this->newLine();
        $this->line('Trecho do PDF: '.mb_substr($texto, 0, 200));

        if ($this->option('fixtures')) {
            $this->capturarFixture($pdf, $classe?->value ?? 'indefinida');
        }

        $this->newLine();
        $this->info('✓ Smoke concluído. Registre em docs/provedores/tst/cndt-smokes.md.');

        return self::SUCCESS;
    }

    /** Guarda o PDF emitido como referência da classe — binário nunca entra em `docs/`. */
    private function capturarFixture(string $pdf, string $classe): void
    {
        $destino = base_path('assets-privados/referencias/cndt/pdf-'.mb_strtolower($classe).'.pdf');

        File::ensureDirectoryExists(dirname($destino));
        File::put($destino, $pdf);

        $this->line('fixture: '.$destino.' ('.strlen($pdf).' bytes)');
    }
}
