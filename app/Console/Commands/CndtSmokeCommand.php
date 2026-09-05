<?php

namespace App\Console\Commands;

use App\Services\Captcha\CapSolver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

/**
 * Smoke da CNDT/TST pelo contêiner de RPA: emite UMA certidão real, mede o OCR e a latência ponta a
 * ponta, e (com --fixtures) captura o PDF para `assets-privados/referencias/cndt/`.
 *
 * 🔴 EMITE DE VERDADE. A origem é gratuita, mas isto dirige um robô num sistema de tribunal e gasta
 * ~US$ 0,001 de OCR nosso. Só rodar com autorização explícita do Felipe, e com o contêiner subido
 * com `RPA_CNDT_PERMITIR_EMISSAO=true` (a trava dele; sem ela o `/cndt/emitir` recusa antes de
 * clicar). Desligar a env e recriar o contêiner depois.
 *
 * NÃO cobra saldo, NÃO cria lote, NÃO persiste snapshot. Fala HTTP direto com o contêiner — de
 * propósito bypassa a trava do LARAVEL (`RpaClient::cndtEmitirCertidao`), para que só o contêiner
 * precise da env ligada durante o smoke (molde do `clearance:smoke`).
 *
 * Ex: php artisan cndt:smoke 19131243000197 --fixtures
 *
 * Registrar o resultado em `docs/provedores/cndt-tst/smokes.md` — data, alvo, classe, tentativas de
 * OCR, latência, custo do solve.
 */
class CndtSmokeCommand extends Command
{
    protected $signature = 'cndt:smoke
        {documento : CPF (11) ou CNPJ (14) de um alvo conhecido REGULAR}
        {--tentativas= : máximo de desafios de captcha (default: rpa.cndt.tentativas_captcha)}
        {--fixtures : copia o PDF emitido para assets-privados/referencias/cndt/pdf-<classe>.pdf}
        {--so-desafio : para antes do OCR — valida contêiner/alvo sem gastar solve nem emitir (R$ 0)}
        {--dump-captcha= : salva a imagem do captcha neste caminho (ex.: storage/app/cndt-captcha.jpg) e imprime o b64}
        {--ocr= : solver do captcha — capsolver | 2captcha (default: rpa.cndt.ocr_provider)}';

    protected $description = 'Emite 1 CNDT real pelo RPA e mede OCR + latência — sem cobrar nem persistir';

    public function handle(CapSolver $capsolver, \App\Services\Captcha\TwoCaptcha $twocaptcha): int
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
        $this->line("Alvo: {$documento} | OCR: {$ocrNome} | tentativas: {$tentativas} | contêiner: ".config('rpa.base_url'));
        $this->newLine();

        $t0 = microtime(true);
        $ocrOk = 0;
        $ocrFalho = 0;
        $latenciasDesafio = [];
        $latenciasOcr = [];
        $emissao = null;

        for ($i = 1; $i <= $tentativas; $i++) {
            $this->line("── tentativa {$i}/{$tentativas} ──");

            $td = microtime(true);
            $desafio = $this->post('/cndt/desafio', ['documento' => $documento]);
            $latenciasDesafio[] = round((microtime(true) - $td) * 1000);

            if (($desafio['estado'] ?? '') !== 'SUCESSO' || empty($desafio['sessao'])) {
                $this->error('  /cndt/desafio falhou: '.($desafio['codigo'] ?? '?').' — '.($desafio['mensagem'] ?? ''));

                return self::FAILURE;
            }

            $this->line('  desafio ok · ramo='.($desafio['ramoCaptcha'] ?? '?')
                .' · imagem='.strlen((string) ($desafio['imagemBase64'] ?? '')).' b64 · '
                .end($latenciasDesafio).'ms');

            if ($this->option('dump-captcha') && $i === 1) {
                $destino = base_path((string) $this->option('dump-captcha'));
                File::ensureDirectoryExists(dirname($destino));
                File::put($destino, base64_decode((string) ($desafio['imagemBase64'] ?? ''), true) ?: '');
                $this->line("  captcha salvo: {$destino} (".filesize($destino).' bytes) · mime='.($desafio['imagemMime'] ?? '?'));
            }

            if ($soDesafio) {
                $this->post('/cndt/descartar', ['sessao' => $desafio['sessao']]);
                $this->newLine();
                $this->info('✓ --so-desafio: contêiner e alvo respondem. Nenhum OCR gasto, nada emitido.');

                return self::SUCCESS;
            }

            $to = microtime(true);
            $resposta = $ocr->resolverImagem((string) ($desafio['imagemBase64'] ?? ''), ['case' => false]);
            $latenciasOcr[] = round((microtime(true) - $to) * 1000);

            if ($resposta === null) {
                $ocrFalho++;
                $this->warn('  OCR não leu ('.end($latenciasOcr).'ms) — descartando e tentando outro desafio');
                $this->post('/cndt/descartar', ['sessao' => $desafio['sessao']]);

                continue;
            }

            $ocrOk++;
            $this->line("  OCR leu \"{$resposta}\" (".end($latenciasOcr).'ms)');

            $emissao = $this->post('/cndt/emitir', ['sessao' => $desafio['sessao'], 'resposta' => $resposta]);
            $codigo = (string) ($emissao['codigo'] ?? '');

            if (($emissao['estado'] ?? '') === 'SUCESSO') {
                break;
            }

            if (in_array($codigo, ['CAPTCHA_RECUSADO', 'SESSAO_EXPIRADA'], true)) {
                $this->warn("  origem recusou ({$codigo}: ".($emissao['mensagem'] ?? '').') — outro desafio');
                $emissao = null;

                continue;
            }

            $this->error("  /cndt/emitir falhou: {$codigo} — ".($emissao['mensagem'] ?? ''));

            return self::FAILURE;
        }

        $latenciaTotal = round((microtime(true) - $t0) * 1000);

        if ($emissao === null || ($emissao['estado'] ?? '') !== 'SUCESSO') {
            $this->newLine();
            $this->error("✗ Não emitiu em {$tentativas} tentativas. OCR: {$ocrOk} ok / {$ocrFalho} falho.");

            return self::FAILURE;
        }

        $r = (array) ($emissao['resultado'] ?? []);
        $classe = $r['classe'] ?? null;

        $this->newLine();
        $this->table(['Campo', 'Valor'], [
            ['classe', $classe ?? '🔴 NULA (o PDF não classificou — provider devolveria fatal)'],
            ['regular', ($r['regular'] ?? null) === null ? '—' : (($r['regular'] ? 'sim' : 'NÃO'))],
            ['certidao_codigo', $r['certidaoCodigo'] ?? '—'],
            ['pdf (volume)', $r['pdfCaminhoLaravel'] ?? '—'],
            ['OCR 1ª tentativa', $ocrFalho === 0 ? 'ACERTOU' : "errou {$ocrFalho}x antes de acertar"],
            ['OCR ok/falho', "{$ocrOk} / {$ocrFalho}"],
            ['latência desafio (ms)', implode(', ', $latenciasDesafio)],
            ['latência OCR (ms)', implode(', ', $latenciasOcr)],
            ['latência total (ms)', $latenciaTotal],
        ]);

        if ($this->option('fixtures') && ! empty($r['pdfCaminhoLaravel'])) {
            $this->capturarFixture((string) $r['pdfCaminhoLaravel'], (string) ($classe ?? 'indefinida'));
        }

        $this->newLine();
        $this->info('✓ Smoke concluído. Registre em docs/provedores/cndt-tst/smokes.md e DESLIGUE RPA_CNDT_PERMITIR_EMISSAO.');

        return self::SUCCESS;
    }

    /** @return array<string, mixed> */
    private function post(string $rota, array $corpo): array
    {
        try {
            $resp = Http::baseUrl((string) config('rpa.base_url'))
                ->withToken((string) config('rpa.token'))
                ->timeout((int) config('rpa.timeout', 180))
                ->acceptJson()
                ->post($rota, $corpo);

            return is_array($resp->json()) ? $resp->json() : ['estado' => 'FALHA', 'codigo' => 'RESPOSTA_ILEGIVEL'];
        } catch (\Throwable $e) {
            return ['estado' => 'FALHA', 'codigo' => 'RPA_INALCANCAVEL', 'mensagem' => $e->getMessage()];
        }
    }

    private function capturarFixture(string $caminhoRpa, string $classe): void
    {
        $origem = storage_path('app/'.ltrim($caminhoRpa, '/'));

        if (! is_file($origem)) {
            $this->warn("  fixture: não achei o PDF em {$origem} (o contêiner monta o volume, o Laravel também?)");

            return;
        }

        $mapa = [
            'NEGATIVA' => 'pdf-negativa.pdf',
            'POSITIVA_COM_EFEITO_NEGATIVA' => 'pdf-positiva-efeito.pdf',
            'POSITIVA' => 'pdf-positiva.pdf',
        ];
        $nome = $mapa[strtoupper($classe)] ?? 'pdf-'.strtolower($classe).'.pdf';
        $destinoDir = base_path('assets-privados/referencias/cndt');
        File::ensureDirectoryExists($destinoDir);
        File::copy($origem, $destinoDir.'/'.$nome);

        $this->line("  fixture salva: assets-privados/referencias/cndt/{$nome} (".filesize($origem).' bytes)');
    }
}
