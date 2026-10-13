<?php

namespace App\Services\Relatorios;

use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Política de retenção do PDF consolidado; originais e trilha financeira permanecem. */
class RetencaoRelatorio
{
    public function expirar(RelatorioPedido $pedido): bool
    {
        // Registra a intenção antes do delete; uma falha de disco deixa evidência e permite retry.
        $path = DB::transaction(function () use ($pedido) {
            $linha = RelatorioPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $dados = $this->avaliar($linha);
            if ($linha->status !== RelatorioPedido::STATUS_PRONTO || ! $linha->arquivo_path
                || $dados['expira_em'] === null || ! CarbonImmutable::parse($dados['expira_em'])->isPast()) {
                return null;
            }
            $path = $linha->arquivo_path;
            if (! str_starts_with($path, 'arquivos/'.$linha->user_id.'/') || str_contains($path, '..')
                || strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'pdf'
                || RelatorioPedido::where('arquivo_path', $path)->whereKeyNot($linha->id)->exists()) {
                throw new RuntimeException('Arquivo do relatório fora do escopo seguro de retenção.');
            }
            $dados['exclusao_iniciada_em'] ??= now()->toIso8601String();
            $dados['arquivo_original'] = $path;
            $comp = (array) $linha->composicao;
            $comp['retencao'] = $dados;
            $linha->update(['composicao' => $comp]);

            return $path;
        });
        if ($path === null) {
            return false;
        }

        return DB::transaction(function () use ($pedido, $path) {
            $linha = RelatorioPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $dados = $this->avaliar($linha);
            if ($linha->arquivo_path !== $path || $dados['expira_em'] === null
                || ! CarbonImmutable::parse($dados['expira_em'])->isPast()) {
                return false;
            }
            $disk = Storage::disk('local');
            if ($disk->exists($path) && ! $disk->delete($path)) {
                throw new RuntimeException('Não foi possível excluir o PDF vencido; intenção preservada para nova tentativa.');
            }
            $dados['excluido_em'] = now()->toIso8601String();
            $comp = (array) $linha->composicao;
            $comp['retencao'] = $dados;
            $linha->update(['arquivo_path' => null, 'composicao' => $comp]);

            return true;
        });
    }

    public function registrar(RelatorioPedido $pedido): array
    {
        return DB::transaction(function () use ($pedido) {
            $linha = RelatorioPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $dados = $this->avaliar($linha);
            $comp = (array) $linha->composicao;
            $comp['retencao'] = $dados;
            $linha->update(['composicao' => $comp]);

            return $dados;
        });
    }

    public function avaliar(RelatorioPedido $pedido, ?CarbonImmutable $agora = null): array
    {
        $agora ??= CarbonImmutable::now();
        $anterior = (array) data_get($pedido->composicao, 'retencao', []);
        $inicio = isset($anterior['iniciada_em']) ? CarbonImmutable::parse($anterior['iniciada_em']) : $agora;
        $plano = app(EntitlementService::class)->planoContratado(User::findOrFail($pedido->user_id));
        $pago = $plano->codigo !== 'free';
        $dados = $anterior + ['versao' => 1, 'iniciada_em' => $inicio->toIso8601String()];
        $dados['plano_observado'] = $plano->codigo;
        if ($pago) {
            $dados['assinatura_paga_observada'] = true;
            $dados['expira_em'] = null;
            unset($dados['gratuito_observado_em']);
        } else {
            $expira = $inicio->addMonthsNoOverflow(6);
            if ($anterior['assinatura_paga_observada'] ?? false) {
                $gratuito = isset($anterior['gratuito_observado_em'])
                    ? CarbonImmutable::parse($anterior['gratuito_observado_em']) : $agora;
                $dados['gratuito_observado_em'] = $gratuito->toIso8601String();
                $expira = $expira->max($gratuito->addDays(90));
            }
            $dados['expira_em'] = $expira->toIso8601String();
        }

        return $dados;
    }
}
