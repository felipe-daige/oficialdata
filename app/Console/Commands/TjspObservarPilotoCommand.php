<?php

namespace App\Console\Commands;

use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Esaj\EnumerarRelacaoTjsp;
use Illuminate\Console\Command;

/** Observações limitadas de controle público. Não executa o motor de clientes nem alertas. */
class TjspObservarPilotoCommand extends Command
{
    protected $signature = 'tjsp:observar-piloto {--executar : até dez leituras gratuitas do Colégio/USP, uma tentativa por data autorizada}';

    protected $description = 'Observa a relação pública do controle USP em 18, 19 e 20/10/2026; expira automaticamente, sem solver ou aviso';

    public function handle(EnumerarRelacaoTjsp $enumerador): int
    {
        $dia = now('America/Sao_Paulo')->toDateString();
        if (! in_array($dia, ['2026-10-18', '2026-10-19', '2026-10-20'], true)) {
            $this->line('Fora das três datas autorizadas do piloto; nenhuma leitura.');

            return self::SUCCESS;
        }
        $this->line('Controle USP/cposgcr; até dez leituras diretas, custo máximo R$ 0,00; sem ficha, assinatura ou alerta.');
        if (! $this->option('executar')) {
            return self::SUCCESS;
        }
        $raiz = config('monitoramento_processos.tjsp_piloto_diretorio', storage_path('app/private/tjsp-piloto-20261018'));
        $diretorio = $raiz.'/'.$dia;
        if (! is_dir($diretorio) && ! mkdir($diretorio, 0700, true) && ! is_dir($diretorio)) {
            throw new \RuntimeException('Não foi possível criar diretório privado do piloto.');
        }
        // Reserva exclusiva ANTES da rede: interrupção não autoriza outras dez chamadas.
        $reserva = @fopen($diretorio.'/tentativa.json', 'x');
        if ($reserva === false) {
            if (! is_file($diretorio.'/tentativa.json')) {
                throw new \RuntimeException('Não foi possível reservar a observação; nenhuma leitura realizada.');
            }
            $this->line('Data já reservada; nenhuma nova leitura, mesmo após interrupção.');

            return self::SUCCESS;
        }
        $gravada = fwrite($reserva, json_encode(['iniciada_em' => now()->toIso8601String(), 'max_leituras' => 10, 'max_custo' => 0], JSON_THROW_ON_ERROR));
        fclose($reserva);
        chmod($diretorio.'/tentativa.json', 0600);
        if ($gravada === false) {
            throw new \RuntimeException('Reserva não gravada; nenhuma leitura realizada.');
        }
        $inicio = microtime(true);
        try {
            $estado = $enumerador->executar('63025530000104', 'cposgcr', 10, [], function (array $estado, RespostaProvider $r) use ($diretorio) {
                $this->gravar($diretorio.'/estado.json', $estado);
                $this->gravar($diretorio.'/leitura-'.$estado['chamadas'].'.json', [
                    'coletada_em' => now()->toIso8601String(), 'status' => $r->status, 'http' => $r->httpCode,
                    'custo' => $r->price, 'sha256_resposta' => hash('sha256', json_encode($r->raw, JSON_THROW_ON_ERROR)),
                    'pagina' => $r->raw['data'][0]['pagina_atual'] ?? null,
                    'total' => $r->raw['data'][0]['total_encontrado'] ?? null,
                    'numeros' => array_map(fn ($p) => preg_replace('/\D/', '', (string) ($p['processo'] ?? '')), $r->raw['data'][0]['processos'] ?? []),
                ]);
            });
            $conferida = $estado['status'] === 'concluida';
            $anteriores = glob($raiz.'/*/observacao.json') ?: [];
            rsort($anteriores);
            $anterior = null;
            foreach ($anteriores as $arquivo) {
                if (basename(dirname($arquivo)) < $dia) {
                    $candidato = json_decode(file_get_contents($arquivo), true, flags: JSON_THROW_ON_ERROR);
                    if ($candidato['relacao_conferida'] ?? false) {
                        $anterior = $candidato;
                        break;
                    }
                }
            }
            $numeros = $conferida ? $estado['numeros'] : [];
            $observacao = ['observada_em' => now()->toIso8601String(), 'status' => $estado['status'],
                'relacao_conferida' => $conferida, 'cobertura_integral' => false,
                'chamadas' => $estado['chamadas'], 'custo' => 0, 'duracao_s' => round(microtime(true) - $inicio, 3),
                'numeros' => $numeros, 'comparada_com' => $anterior['observada_em'] ?? null,
                'novos_na_relacao' => $conferida && $anterior ? array_values(array_diff($numeros, $anterior['numeros'])) : null,
                'novas_distribuicoes_comprovadas' => null, 'latencia_publicacao_ate_aviso_s' => null,
                'aviso_externo' => false, 'identidade_polo_ficha' => 'fora_desta_observacao'];
            $this->gravar($diretorio.'/observacao.json', $observacao);
            $this->line(json_encode(array_diff_key($observacao, ['numeros' => true]), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

            return $conferida ? self::SUCCESS : self::FAILURE;
        } catch (\Throwable $e) {
            $this->gravar($diretorio.'/falha.json', ['observada_em' => now()->toIso8601String(), 'status' => 'falha', 'classe' => $e::class]);
            report($e);

            return self::FAILURE;
        }
    }

    private function gravar(string $arquivo, array $dados): void
    {
        $tmp = $arquivo.'.tmp';
        if (file_put_contents($tmp, json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), LOCK_EX) === false) {
            throw new \RuntimeException('Falha ao guardar observação.');
        }
        chmod($tmp, 0600);
        if (! rename($tmp, $arquivo)) {
            throw new \RuntimeException('Falha ao publicar observação.');
        }
    }
}
