<?php

namespace App\Console\Commands;

use App\Services\Consultas\Providers\ProjudiPublicoProvider;
use Illuminate\Console\Command;

/**
 * Smoke da consulta pública do Projudi (TJPR) SEM cobrar saldo nem persistir — bate no provider
 * real (residencial + reCAPTCHA Enterprise) e imprime a relação. Custa um token de captcha.
 *
 *   php artisan projudi:smoke 76483817000120 --grau=1
 *   php artisan projudi:smoke --processo=0000001-26.2011.8.16.0083 --grau=1
 *   php artisan projudi:smoke --nome="FULANO DE TAL" --grau=2
 */
class ProjudiSmokeCommand extends Command
{
    protected $signature = 'projudi:smoke {documento? : CPF/CNPJ da parte} {--grau=1} {--processo=} {--nome=} {--alvo-nome=} {--pagina=1 : Página da relação (N>1 = caminho da expansão paga)}';

    protected $description = 'Smoke da consulta pública do Projudi (TJPR) — sem cobrança nem persistência.';

    public function handle(ProjudiPublicoProvider $provider): int
    {
        $grau = (int) $this->option('grau') === 2 ? 2 : 1;
        $caderno = $grau === 2 ? 'segundo-grau' : 'primeiro-grau';
        $slug = "projudi/tjpr/{$caderno}";

        // O smoke homologa o fluxo REAL mesmo com o gate de deploy desligado (como clearance:smoke).
        // Não cobra saldo nem persiste — só bate no provider.
        config(["consultas.providers.projudi.portais.tjpr.{$caderno}.habilitado" => true]);

        $params = array_filter([
            'documento' => (string) $this->argument('documento'),
            'processo' => (string) $this->option('processo'),
            'nome_parte' => (string) $this->option('nome'),
            'alvo_nome' => (string) $this->option('alvo-nome'),
        ], fn ($v) => $v !== '');
        if (($pagina = (int) $this->option('pagina')) > 1) {
            $params['pagina'] = $pagina;
        }

        if ($params === []) {
            $this->error('Informe um documento, --processo ou --nome.');

            return self::FAILURE;
        }

        $this->info("Consultando {$slug} ".json_encode($params, JSON_UNESCAPED_UNICODE).' ...');
        $t0 = microtime(true);
        $r = $provider->consultar($slug, $params);
        $s = round(microtime(true) - $t0, 1);

        $this->line("status={$r->status} http={$r->httpCode} price=".json_encode($r->price)." ({$s}s)");
        if ($r->mensagem) {
            $this->line('mensagem: '.$r->mensagem);
        }

        $processos = $r->raw['data'][0]['processos'] ?? [];
        $dados = $r->raw['data'][0] ?? [];
        $this->line('processos='.count($processos).' total='.json_encode($dados['total_encontrado'] ?? null)
            .' pagina='.json_encode($dados['pagina_atual'] ?? null).'/'.json_encode($dados['paginas'] ?? null));

        foreach (array_slice($processos, 0, 5) as $p) {
            $this->line(sprintf(
                "  • %s | %s%s | dist=%s\n      ativo: %s\n      passivo: %s%s",
                $p['processo'] ?? '?',
                $p['classe'] ?? '?',
                isset($p['assunto']) ? ' ('.$p['assunto'].')' : '',
                $p['distribuicao'] ?? '?',
                $p['polo_ativo'] ?? '-',
                $p['polo_passivo'] ?? '-',
                isset($p['parte_consultada']) ? "\n      parte consultada: {$p['parte_consultada']} ({$p['parte_consultada_polo']})" : '',
            ));
        }

        return $r->status === 'sucesso' ? self::SUCCESS : self::FAILURE;
    }
}
