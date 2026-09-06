<?php

namespace App\Console\Commands;

use App\Services\Consultas\Providers\TcuCertidoesProvider;
use Illuminate\Console\Command;

/**
 * Recon do provider nativo do TCU — delega ao {@see TcuCertidoesProvider} real e imprime o
 * envelope traduzido, sem tocar em saldo nem em banco. Serve para o e2e manual (comparar contra
 * o resultado da revenda InfoSimples) antes de ligar o flip em produção.
 *
 * A chamada é REAL, mas GRATUITA e SEM CHAVE (origem pública, sem autenticação, custo R$ 0). Ver
 * `docs/plataforma/camada-consultas/fontes-sancao-caminho-proprio.md`.
 */
class TcuCertidoesSmokeCommand extends Command
{
    protected $signature = 'tcu:smoke {tipo : consolidada|inidoneo|inabilitado} {documento : CPF (11) ou CNPJ (14), só números}'
        .' {--salvar= : grava o PDF oficial neste caminho, para conferir a peça que o cliente receberia}';

    protected $description = 'Recon gratuito: chama o provider nativo do TCU sem cobrar saldo nem persistir.';

    public function handle(): int
    {
        $this->warn('Smoke: NÃO cobra saldo, NÃO persiste. Chama a API pública do TCU direto (sem chave, custo R$ 0).');

        $tipo = (string) $this->argument('tipo');
        $doc = preg_replace('/\D/', '', (string) $this->argument('documento'));

        [$slug, $params] = match ($tipo) {
            'consolidada' => ['tcu/consolidada-pj', ['cnpj' => $doc]],
            'inidoneo' => ['tcu/cni', (strlen($doc) === 14 ? ['cnpj' => $doc] : ['cpf' => $doc]) + ['tipo_relacao' => 1]],
            'inabilitado' => ['tcu/cni', ['cpf' => $doc, 'tipo_relacao' => 2]],
            default => [null, null],
        };

        if ($slug === null) {
            $this->error("tipo desconhecido: {$tipo} (use consolidada|inidoneo|inabilitado)");

            return self::FAILURE;
        }

        $t0 = microtime(true);
        $resp = app(TcuCertidoesProvider::class)->consultar($slug, $params);
        $dt = round(microtime(true) - $t0, 1);

        $this->line("status: {$resp->status}  http: {$resp->httpCode}  billable: ".var_export($resp->billable, true)
            .'  price: '.var_export($resp->price, true)."  ({$dt}s)");

        if ($resp->mensagem) {
            $this->line('mensagem: '.$resp->mensagem);
        }

        $data0 = (array) ($resp->raw['data'][0] ?? []);

        // O PDF oficial sai do dump: são dezenas de KB de base64 que rolariam o terminal inteiro.
        // O que interessa é se ele veio, quanto pesa e — com `--salvar` — como ele é.
        $pdf = (string) ($data0['certidao_pdf_base64'] ?? '');
        unset($data0['certidao_pdf_base64']);

        $this->line(json_encode($data0, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        if ($pdf === '') {
            $this->warn('certidão oficial: NÃO veio (a consulta sairia com o comprovante sintético)');
        } else {
            $bytes = strlen((string) base64_decode($pdf, true));
            $this->info("certidão oficial: {$bytes} bytes de PDF");

            $destino = (string) $this->option('salvar');
            if ($destino !== '') {
                file_put_contents($destino, (string) base64_decode($pdf, true));
                $this->line("gravado em {$destino}");
            }
        }

        return in_array($resp->status, ['retry', 'fatal'], true) ? self::FAILURE : self::SUCCESS;
    }
}
