<?php

namespace App\Services\Monitoramento;

use App\Models\Account;
use App\Models\User;
use App\Models\VigilanciaParte;
use App\Services\SaldoService;
use App\Support\Documento;
use App\Support\Monitoramento\TribunalCnj;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Revisão da contratação: uma parte no acervo, ou o lote da tela de vigilância (partes × destinos,
 * até `VigilanciaPartes::LOTE_MAX`). Só a confirmação escreve assinaturas.
 */
final class PreviaVigilancia
{
    public function __construct(private VigilanciaPartes $servico, private FranquiaPartes $franquia) {}

    public function calcular(User $user, array $entrada): array
    {
        if (! $this->servico->habilitada()) {
            throw new \RuntimeException('A vigilância de partes ainda não está disponível.');
        }
        $dias = $this->servico->cadenciaValida($entrada['frequencia_dias'] ?? null);
        // Mesma ordem e deduplicação de `assinarEmLote` (parte por parte, destino por destino): é
        // essa ordem que decide quais combinações ocupam as vagas semanais restantes.
        $alvos = array_values(array_unique($entrada['alvos']));
        $destinos = array_values(array_unique($entrada['destinos']));
        if (count($alvos) * count($destinos) > VigilanciaPartes::LOTE_MAX) {
            throw new \RuntimeException('São '.(count($alvos) * count($destinos)).' combinações de uma vez — o limite por lote é '
                .VigilanciaPartes::LOTE_MAX.'. Faça em levas menores.');
        }
        $limite = $this->franquia->limite($user);
        $restante = $this->franquia->restante($user);
        $vagas = $restante;
        $account = $user->accountOwner()->ownedAccount;
        $linhas = [];
        $identidades = [];
        foreach ($alvos as $alvo) {
            [$tipo, $id] = explode(':', $alvo);
            foreach ($destinos as $destino) {
                [$tribunal, $grau] = explode('|', $destino);
                try {
                    $parte = $this->servico->validarParteDestino($user, ['tipo' => $tipo, 'id' => (int) $id], $tribunal, (int) $grau);
                    $documento = Documento::normalizar((string) $parte->documento);
                    $identidades[$alvo] = ['chave' => $alvo, 'nome' => $parte instanceof \App\Models\Cliente ? $parte->nomeExibicao() : ($parte->razao_social ?: $documento), 'documento' => Documento::formatar($documento)];
                    $existente = VigilanciaParte::where('user_id', $user->id)
                        ->where($tipo === 'cliente' ? 'cliente_id' : 'participante_id', $id)
                        ->where('tribunal', $tribunal)->where('grau', $grau)
                        ->where('status', '!=', VigilanciaParte::STATUS_CANCELADA)->first();
                    $inclusa = ! $existente && $account && $vagas > 0
                        && $this->franquia->destinoElegivel($user, $tribunal, (int) $grau, $dias, $documento);
                    if ($inclusa) {
                        $vagas--;
                    }
                    $linhas[] = ['alvo' => $alvo, 'destino' => $destino, 'rotulo' => TribunalCnj::sigla($tribunal).' · '.$grau.'º grau',
                        'estado' => $existente ? 'existente' : 'nova', 'inclusa' => (bool) $inclusa,
                        'mensal' => $existente || $inclusa ? 0.0 : $this->servico->precoMensal($dias, $user, $tribunal, (int) $grau, $documento),
                        'por_verificacao' => $this->servico->novaCobrancaPorVerificacao() && ! str_starts_with($tribunal, 'TRT'),
                        'preco_verificacao' => $existente || $inclusa || (! $this->servico->novaCobrancaPorVerificacao() || str_starts_with($tribunal, 'TRT')) ? 0.0
                            : $this->servico->precoPorVerificacao($user, $tribunal, (int) $grau, $documento)];
                } catch (\RuntimeException $e) {
                    $linhas[] = ['alvo' => $alvo, 'destino' => $destino, 'rotulo' => TribunalCnj::sigla($tribunal).' · '.$grau.'º grau', 'estado' => 'recusada', 'motivo' => $e->getMessage(), 'mensal' => 0.0, 'inclusa' => false];
                }
            }
        }
        $mensal = round(array_sum(array_column($linhas, 'mensal')), 2);
        // `parte` continua sendo a identidade da entrada de parte única (acervo); o lote lê `partes`.
        $identidade = count($alvos) === 1 ? ($identidades[$alvos[0]] ?? null) : null;

        $porVerificacao = $this->servico->novaCobrancaPorVerificacao()
            && collect($linhas)->contains(fn ($l) => $l['por_verificacao'] ?? false);
        $mensalContratado = array_sum(array_map(fn ($l) => ($l['por_verificacao'] ?? false) ? 0.0 : $l['mensal'], $linhas));
        $unitario = round(array_sum(array_column($linhas, 'preco_verificacao')), 2);

        return ['parte' => $identidade, 'partes' => array_values($identidades), 'linhas' => $linhas, 'frequencia_dias' => $dias,
            'por_verificacao' => $porVerificacao, 'preco_verificacao' => $unitario,
            'cadencia' => $this->servico->rotuloCadencia($dias), 'mensal_novo' => $mensal,
            'primeiro_ciclo' => round($unitario + $mensalContratado, 2), 'incluidas' => $restante - $vagas,
            'novas' => count(array_filter($linhas, fn ($l) => $l['estado'] === 'nova')),
            'existentes' => count(array_filter($linhas, fn ($l) => $l['estado'] === 'existente')),
            'recusadas' => count(array_filter($linhas, fn ($l) => $l['estado'] === 'recusada')),
            'cota' => ['limite' => $limite, 'disponiveis' => $restante],
            'saldo' => (float) app(SaldoService::class)->getBalance($user)];
    }

    public function emitir(User $user, array $entrada): array
    {
        $previa = $this->calcular($user, $entrada);
        $token = (string) Str::uuid();
        Cache::put($this->chave($user, $token), ['entrada' => $entrada, 'previa' => $previa], now()->addMinutes(15));

        return $previa + ['token' => $token];
    }

    public function recibo(User $user, string $token): ?array
    {
        return Cache::get($this->chave($user, $token).':resultado');
    }

    public function confirmar(User $user, string $token, array $entrada): array
    {
        return DB::transaction(function () use ($user, $token, $entrada) {
            // Mesma trava de FranquiaPartes/assinarUma, inclusive quando membros disputam a cota.
            $account = $user->accountOwner()->ownedAccount;
            if ($account) {
                Account::whereKey($account->id)->lockForUpdate()->firstOrFail();
            }
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($resultado = $this->recibo($user, $token)) {
                return $resultado;
            }
            $salva = Cache::get($this->chave($user, $token));
            if (! $salva || $salva['entrada'] !== $entrada || $salva['previa'] !== $this->calcular($user, $entrada)) {
                throw new \RuntimeException('A revisão expirou ou as condições mudaram. Confira novamente antes de ativar.', 409);
            }
            if ($salva['previa']['novas'] === 0) {
                throw new \RuntimeException('Não há combinações novas disponíveis para ativar.', 422);
            }
            $alvos = array_map(function ($a) {
                [$tipo, $id] = explode(':', $a);

                return ['tipo' => $tipo, 'id' => (int) $id];
            }, $entrada['alvos']);
            $destinos = array_map(function ($d) {
                [$tribunal, $grau] = explode('|', $d);

                return ['tribunal' => $tribunal, 'grau' => (int) $grau];
            }, $entrada['destinos']);
            $resultado = $this->servico->assinarEmLote($user, $alvos, $destinos, $entrada['frequencia_dias'], 'vig-'.Str::random(16));
            // A resposta perdida pode ser reconciliada sem criar nova assinatura ou disparar job.
            DB::afterCommit(fn () => Cache::put($this->chave($user, $token).':resultado', $resultado, now()->addDay()));

            return $resultado;
        });
    }

    private function chave(User $user, string $token): string
    {
        return 'vigilancia:previa:'.$user->id.':'.$token;
    }
}
