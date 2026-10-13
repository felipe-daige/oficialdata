<?php

namespace App\Console\Commands;

use App\Services\Rpa\EstadoLeitura;
use App\Services\Rpa\RpaClient;
use App\Services\Rpa\SessaoEprocGovbr;
use Illuminate\Console\Command;

/** @see docs/verticais/advocacia/certidoes-govbr-eproc.md §3.4 */
class TjspEprocSessaoImportarCommand extends Command
{
    protected $signature = 'tjsp-eproc:sessao-importar
                            {--tribunal=tjsp : tjsp, tjsc ou tjms; cada portal tem sessão própria}
                            {--porta= : Porta CDP local do Chrome no container RPA, após login humano via VNC}
                            {--arquivo= : Jar JSON Puppeteer/CDP; sem arquivo ou porta, lê JSON de STDIN}';

    protected $description = 'Importa e confere a sessão humana gov.br do portal de certidões TJSP/TJSC/TJMS';

    public function handle(RpaClient $rpa): int
    {
        $tribunal = $this->option('tribunal');
        if (! in_array($tribunal, ['tjsp', 'tjsc', 'tjms'], true)) {
            $this->error('Tribunal deve ser tjsp, tjsc ou tjms.');

            return self::FAILURE;
        }
        if (! $rpa->configurado()) {
            $this->error('RPA_TOKEN ausente no .env.');

            return self::FAILURE;
        }

        $porta = $this->option('porta');
        $arquivo = $this->option('arquivo');
        $cookies = null;
        if ($porta !== null) {
            if ($arquivo !== null || filter_var($porta, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1024, 'max_range' => 65535],
            ]) === false) {
                $this->error('Informe somente --porta (1024–65535) ou --arquivo.');

                return self::FAILURE;
            }
        } else {
            if ($arquivo !== null && (! is_file($arquivo) || ! is_readable($arquivo))) {
                $this->error('Não consegui ler o arquivo informado.');

                return self::FAILURE;
            }
            // Segredo não entra em argumento, histórico, saída ou log. Limite igual ao servidor.
            if ($arquivo === null) {
                $this->comment('Cole o jar JSON de uma sessão NOVA e finalize com Ctrl+D:');
            }
            $bruto = $arquivo === null
                ? stream_get_contents(STDIN, 65537)
                : file_get_contents($arquivo, false, null, 0, 65537);
            $dados = is_string($bruto) && strlen($bruto) <= 60000 ? json_decode($bruto, true) : null;
            $cookies = is_array($dados) ? ($dados['cookies'] ?? $dados) : null;
            if (! is_array($cookies) || ! array_is_list($cookies) || $cookies === []) {
                $this->error('Jar inválido: informe um array de cookies ou um objeto com cookies (até 60 KB).');

                return self::FAILURE;
            }
        }

        $r = $rpa->importarSessaoEproc($tribunal, $cookies, $porta === null ? null : (int) $porta);
        if (EstadoLeitura::de($r['estado'] ?? null) !== EstadoLeitura::SUCESSO) {
            $this->error('Sessão não importada ('.($r['codigo'] ?? 'FALHA').').');
            $this->line('Confira o login humano no portal do tribunal e a porta CDP ou o jar novo.');

            return self::FAILURE;
        }

        // Já libera o protocolo direto — sem isto a revenda seguiria pedindo até a próxima manutenção.
        SessaoEprocGovbr::registrarViva($tribunal, $r['sessao']['expiraEm'] ?? null);
        $this->info('Sessão importada e conferida: '.strtoupper($tribunal).'.');
        $this->line('Vence em: '.($r['sessao']['expiraEm'] ?? '?').'. Manutenção agendada a cada 20 minutos.');

        return self::SUCCESS;
    }
}
