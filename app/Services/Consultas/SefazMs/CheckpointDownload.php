<?php

namespace App\Services\Consultas\SefazMs;

use Illuminate\Support\Facades\Crypt;

/** Contexto privado opt-in do piloto MS; nunca exposto por parâmetro de consulta/API. */
final class CheckpointDownload
{
    private mixed $trava = null;

    private string $arquivo;

    private string $vinculo;

    public function __construct(private string $diretorio, string $intencao, string $responsavel)
    {
        if ($intencao === '' || $responsavel === '' || ! str_starts_with($diretorio, '/')) {
            throw new \RuntimeException('CHECKPOINT_MS_INVALIDO');
        }
        $this->arquivo = $diretorio.'/'.hash('sha256', $intencao).'.enc';
        $this->vinculo = hash('sha256', json_encode([$intencao, $responsavel], JSON_THROW_ON_ERROR));
    }

    /** Trava mantida por toda operação; falha de armazenamento impede qualquer transmissão. */
    public function exclusivo(\Closure $acao): mixed
    {
        if ($this->trava !== null || realpath($this->diretorio) !== $this->diretorio
            || ! is_dir($this->diretorio) || (fileperms($this->diretorio) & 0077) !== 0) {
            throw new \RuntimeException('CHECKPOINT_MS_DIRETORIO_OU_TRAVA_INVALIDO');
        }
        $lock = $this->arquivo.'.lock';
        $this->conferirArquivo($lock);
        $trava = fopen($lock, 'c+b');
        if ($trava === false) {
            throw new \RuntimeException('CHECKPOINT_MS_TRAVA_INDISPONIVEL');
        }
        chmod($lock, 0600);
        if (! flock($trava, LOCK_EX | LOCK_NB)) {
            fclose($trava);
            throw new \RuntimeException('CHECKPOINT_MS_EM_USO');
        }
        $this->trava = $trava;
        try {
            return $acao($this->ler());
        } finally {
            flock($trava, LOCK_UN);
            fclose($trava);
            $this->trava = null;
        }
    }

    public function salvar(array $estado): void
    {
        if ($this->trava === null) {
            throw new \RuntimeException('CHECKPOINT_MS_SEM_TRAVA');
        }
        $this->conferirArquivo($this->arquivo);
        $bytes = Crypt::encryptString(json_encode([
            'versao' => 1, 'vinculo' => $this->vinculo, 'estado' => $estado,
        ], JSON_THROW_ON_ERROR));
        $temporario = $this->arquivo.'.'.bin2hex(random_bytes(12)).'.tmp';
        $handle = fopen($temporario, 'x+b');
        if ($handle === false) {
            throw new \RuntimeException('CHECKPOINT_MS_GRAVACAO_FALHOU');
        }
        try {
            if (! chmod($temporario, 0600) || fwrite($handle, $bytes) !== strlen($bytes)
                || ! fflush($handle) || ! fsync($handle)) {
                throw new \RuntimeException('CHECKPOINT_MS_GRAVACAO_FALHOU');
            }
            fclose($handle);
            $handle = null;
            if (! rename($temporario, $this->arquivo)) {
                throw new \RuntimeException('CHECKPOINT_MS_GRAVACAO_FALHOU');
            }
            $pasta = fopen($this->diretorio, 'r');
            if ($pasta === false) {
                throw new \RuntimeException('CHECKPOINT_MS_DIRETORIO_NAO_SINCRONIZADO');
            }
            try {
                if (! fsync($pasta)) {
                    throw new \RuntimeException('CHECKPOINT_MS_DIRETORIO_NAO_SINCRONIZADO');
                }
            } finally {
                fclose($pasta);
            }
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
            if (is_file($temporario)) {
                unlink($temporario);
            }
        }
    }

    private function ler(): ?array
    {
        $this->conferirArquivo($this->arquivo);
        if (! file_exists($this->arquivo)) {
            return null;
        }
        $conteudo = json_decode(Crypt::decryptString(file_get_contents($this->arquivo)), true, flags: JSON_THROW_ON_ERROR);
        if (($conteudo['versao'] ?? null) !== 1 || ! hash_equals($this->vinculo, $conteudo['vinculo'] ?? '')
            || ! is_array($conteudo['estado'] ?? null)) {
            throw new \RuntimeException('CHECKPOINT_MS_VINCULO_INVALIDO');
        }

        return $conteudo['estado'];
    }

    private function conferirArquivo(string $path): void
    {
        clearstatcache(true, $path);
        if (is_link($path) || (file_exists($path) && (! is_file($path)
            || (fileperms($path) & 0077) !== 0 || filesize($path) > 12 * 1024 * 1024))) {
            throw new \RuntimeException('CHECKPOINT_MS_ARQUIVO_INVALIDO');
        }
    }
}
