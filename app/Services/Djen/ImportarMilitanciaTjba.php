<?php

namespace App\Services\Djen;

use App\Models\OabMonitorada;
use App\Models\Processo;
use App\Services\Monitoramento\ParteDoProcesso;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use UnexpectedValueException;

/** Retoma o acervo da Militância no mesmo job da carteira. Só importa depois da validação integral. */
final class ImportarMilitanciaTjba
{
    private const TTL = 4 * 3600;

    public function __construct(private TjbaMilitanciaCarteira $leitor, private ParteDoProcesso $partes) {}

    /** @return array{geracao: string, novos: int, continuar: bool, nome?: string, andamento?: string}|null */
    public function executar(OabMonitorada $oab, ?string $retomar, float $inicio): ?array
    {
        $estado = Cache::get($this->chave($oab));
        $alvo = $oab->assinaturaCarteira();
        if ($retomar !== null && (($estado['geracao'] ?? null) !== $retomar || $estado['alvo'] !== $alvo)) {
            return null;
        }
        if (! $this->vigente($oab)) {
            return null;
        }
        if (($estado['alvo'] ?? null) !== $alvo) {
            $estado = ['alvo' => $alvo, 'geracao' => (string) Str::uuid(),
                'inicio' => '01/01/1900', 'fim' => now('America/Sao_Paulo')->format('d/m/Y'), 'bloco' => 0];
        }
        $this->salvar($oab, $estado);
        $geracao = $estado['geracao'];
        $novos = 0;

        if (! isset($estado['blocos'])) {
            try {
                $dados = $this->leitor->consultar($oab->oab()->paraDjen(), $estado['inicio'], $estado['fim'], null, $geracao, $inicio + 300);
            } catch (UnexpectedValueException $e) {
                return $this->recuperar($oab, $estado, $novos, $e);
            }
            if (($dados['relacao_integral'] ?? null) === false) {
                return ['geracao' => $geracao, 'novos' => 0, 'continuar' => true,
                    'andamento' => 'TJBA Militância ('.$dados['paginas_lidas'].' de '.$dados['paginas'].' páginas lidas)'];
            }
            if (($dados['relacao_integral'] ?? false) !== true
                || (! is_array($dados['processos'] ?? null) && (! is_int($dados['blocos'] ?? null) || $dados['blocos'] < 1))) {
                throw new RuntimeException('A Militância não confirmou a coleção completa.');
            }

            $estado['nome'] = Crypt::encryptString(trim((string) ($dados['nome_pje'] ?? $dados['nome'] ?? '')));
            $estado['blocos'] = $dados['blocos'] ?? 0;
            // Até 500 CNJs em uma página não precisam de armazenamento intermediário.
            if (isset($dados['processos'])) {
                $novos += $this->vincular($oab, $dados['processos'], $estado);
            }
            $this->salvar($oab, $estado);
        }

        // No máximo mil CNJs por job. O cursor só avança depois do commit e o vínculo é idempotente.
        $fim = min($estado['blocos'], $estado['bloco'] + 2);
        while ($estado['bloco'] < $fim && microtime(true) < $inicio + 360) {
            try {
                $processos = $this->leitor->lerBloco($geracao, $estado['bloco']);
            } catch (UnexpectedValueException $e) {
                return $this->recuperar($oab, $estado, $novos, $e);
            }
            $novos += $this->vincular($oab, $processos, $estado);
            $estado['bloco']++;
            $this->salvar($oab, $estado);
        }
        if ($estado['bloco'] < $estado['blocos']) {
            return ['geracao' => $geracao, 'novos' => $novos, 'continuar' => true,
                'andamento' => 'TJBA Militância ('.$estado['bloco'].' de '.$estado['blocos'].' lotes vinculados)'];
        }
        if ($estado['blocos'] > 0) {
            $this->leitor->limpar($geracao);
            $estado['blocos'] = 0;
            $this->salvar($oab, $estado);
        }
        // Nova passagem gratuita pelo cursor para dar aos dois graus o tempo integral do job.
        if (microtime(true) >= $inicio + 60) {
            return ['geracao' => $geracao, 'novos' => $novos, 'continuar' => true, 'andamento' => 'TJBA Militância concluída'];
        }

        return ['geracao' => $geracao, 'novos' => $novos, 'continuar' => false, 'nome' => Crypt::decryptString($estado['nome'])];
    }

    /** Um cursor pode sobreviver às páginas ou aos blocos. Refaça apenas a fase gratuita, uma vez. */
    private function recuperar(OabMonitorada $oab, array $estado, int $novos, UnexpectedValueException $erro): ?array
    {
        if ((Cache::get($this->chave($oab))['geracao'] ?? null) !== $estado['geracao'] || ! $this->vigente($oab)) {
            return null;
        }
        if (isset($estado['parcial'])) {
            throw $erro;
        }
        $this->leitor->limpar($estado['geracao']);
        if ($estado['reiniciada'] ?? false) {
            $this->encerrar($oab, $estado['geracao']);

            throw $erro;
        }

        $geracao = (string) Str::uuid();
        $this->salvar($oab, ['alvo' => $estado['alvo'], 'geracao' => $geracao, 'reiniciada' => true,
            'inicio' => $estado['inicio'], 'fim' => $estado['fim'], 'bloco' => 0]);

        return ['geracao' => $geracao, 'novos' => $novos, 'continuar' => true,
            'andamento' => 'TJBA Militância (revalidando a relação)'];
    }

    /** Uma queda depois de encomendar o captcha deixa o grau parcial, sem comprá-lo de novo. */
    public function consultarGrau(OabMonitorada $oab, string $geracao, int $grau, callable $consultar): array
    {
        $estado = Cache::get($this->chave($oab));
        if (($estado['geracao'] ?? null) !== $geracao || ($estado['blocos'] ?? null) !== 0
            || $estado['alvo'] !== $oab->assinaturaCarteira() || ! $this->vigente($oab)) {
            return [0, true];
        }
        if (isset($estado['parcial'][$grau])) {
            return [0, $estado['parcial'][$grau]];
        }
        $estado['parcial'][$grau] = true;
        $this->salvar($oab, $estado);
        [$novos, $parcial] = $consultar();
        if ((Cache::get($this->chave($oab))['geracao'] ?? null) !== $geracao) {
            return [$novos, true];
        }
        $estado['parcial'][$grau] = $parcial;
        $this->salvar($oab, $estado);

        return [$novos, $parcial];
    }

    public function encerrar(OabMonitorada $oab, string $geracao): void
    {
        $chave = $this->chave($oab);
        if ((Cache::get($chave)['geracao'] ?? null) === $geracao) {
            Cache::forget($chave);
        }
    }

    private function vincular(OabMonitorada $oab, array $processos, array $estado): int
    {
        return DB::transaction(function () use ($oab, $processos, $estado) {
            if (! $this->vigente($oab, bloquear: true)) {
                throw new RuntimeException('A inscrição ou os estados mudaram durante a leitura da Militância.');
            }
            $novos = 0;
            foreach ($processos as $item) {
                $p = Processo::withoutGlobalScopes()->firstOrCreate(
                    ['user_id' => $oab->user_id, 'numero_cnj' => $item['processo']],
                    ['tribunal' => '8.05', 'monitorado' => false, 'primeira_vez_em' => now(), 'ultima_vez_visto_em' => now()],
                );
                $this->partes->herdarNaCarteiraOab($p);
                $extras = $p->extras ?? [];
                $extras['tjba_militancia'][$oab->uf.$oab->numero] = ['inicio' => $estado['inicio'], 'fim' => $estado['fim'], 'atuacoes' => $item['atuacoes']];
                $p->update(['extras' => $extras]);
                $novo = ! DB::table('oab_processos')->where('oab_monitorada_id', $oab->id)->where('processo_id', $p->id)->exists();
                $oab->vincular($p->id, 'tribunal');
                $novos += $novo ? 1 : 0;
            }

            return $novos;
        });
    }

    public function vigente(OabMonitorada $oab, bool $bloquear = false): bool
    {
        $atual = OabMonitorada::query()->when($bloquear, fn ($q) => $q->lockForUpdate())->find($oab->id);

        return $atual && $atual->status === 'ativa' && $atual->assinaturaCarteira() === $oab->assinaturaCarteira();
    }

    private function chave(OabMonitorada $oab): string
    {
        return 'oab:'.$oab->id.':tjba:importacao';
    }

    private function salvar(OabMonitorada $oab, array $estado): void
    {
        if (! Cache::put($this->chave($oab), $estado, self::TTL)) {
            throw new RuntimeException('Não foi possível registrar a etapa da carteira do TJBA.');
        }
    }
}
