<?php

namespace App\Console\Commands;

use App\Services\Consultas\Tjgo\CertidaoTjgoConsulta;
use App\Services\Consultas\Tjgo\CertidaoTjgoTransporte;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Sem solver pago. A identidade e eventual token vêm de arquivos privados, nunca argumentos. */
class TjgoCertidaoSmoke extends Command
{
    protected $signature = 'tjgo:certidao-smoke
        {--entrada= : JSON privado com pessoa, grau, tipo e alvo}
        {--token-arquivo= : Token Turnstile obtido com autorização específica; sem ele executa somente GET}';

    protected $description = 'Confere formulário TJGO e preserva resposta de emissão em área privada; nunca homologa ou cobra clientes';

    public function handle(CertidaoTjgoTransporte $transporte): int
    {
        try {
            $arquivo = $this->option('entrada');
            if (! is_string($arquivo) || ! is_file($arquivo) || filesize($arquivo) > 16384) {
                throw new \InvalidArgumentException('Informe --entrada com JSON privado de até 16 KB.');
            }
            $dados = json_decode(file_get_contents($arquivo), true, flags: JSON_THROW_ON_ERROR);
            $entrada = new CertidaoTjgoConsulta((string) ($dados['pessoa'] ?? ''), (int) ($dados['grau'] ?? 0),
                (string) ($dados['tipo'] ?? ''), (array) ($dados['alvo'] ?? []));
            $resolver = null;
            if ($caminho = $this->option('token-arquivo')) {
                if (! is_file($caminho) || filesize($caminho) > 16384) {
                    throw new \InvalidArgumentException('Arquivo de token ausente ou maior que 16 KB.');
                }
                $token = trim(file_get_contents($caminho));
                if ($token === '') {
                    throw new \InvalidArgumentException('Token vazio.');
                }
                $resolver = static fn () => $token;
            }
            $resultado = $transporte->sondar($entrada, $resolver);
            $diretorio = 'smokes/tjgo-certidoes/'.Str::uuid();
            $disco = Storage::disk('local');
            $manifest = ['data_utc' => gmdate('c'), 'pessoa' => $entrada->pessoa, 'grau' => $entrada->grau,
                'tipo' => $entrada->tipo, 'motivo' => $resultado['motivo'], 'homologada' => false,
                'solver_acionado' => false, 'paginas' => []];
            foreach ($resultado['paginas'] as $pagina) {
                $nome = $pagina['etapa'].($pagina['pdf'] ? '.pdf' : '.html');
                // O servidor pode ecoar o token na resposta; não preservar credencial descartável.
                $bytes = isset($token) ? str_replace($token, '[TOKEN_REMOVIDO]', $pagina['bytes']) : $pagina['bytes'];
                $disco->put($diretorio.'/'.$nome, $bytes, 'private');
                $manifest['paginas'][] = ['arquivo' => $nome, 'http' => $pagina['http'], 'pdf' => $pagina['pdf'],
                    'sha256' => hash('sha256', $bytes), 'tamanho' => strlen($bytes)];
            }
            $disco->put($diretorio.'/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), 'private');
            $this->info($resultado['motivo'].' — evidência privada: '.$disco->path($diretorio));
            $this->warn('Sem certidão homologada, cobrança a cliente ou declaração de nada consta.');

            return $resultado['motivo'] === 'FORMULARIO_CONFERIDO' ? self::SUCCESS : self::FAILURE;
        } catch (\InvalidArgumentException|\JsonException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
