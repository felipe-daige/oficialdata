<?php

namespace App\Services\Relatorios;

use App\Jobs\Relatorios\GerarDossieJudicialJob;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PedidoDossieJudicial
{
    public function __construct(private DossieJudicial $composicao, private SaldoService $saldo, private AlvoRelatorio $alvos) {}

    public function orcar(User $owner, User $ator, array $dados): array
    {
        abort_unless($ator->is_admin, 403);
        $oferta = $this->composicao->compor($owner, $dados);
        $token = (string) Str::uuid();
        Cache::put('dossie-judicial:'.$token, ['owner' => $owner->id, 'ator' => $ator->id, 'dados' => $dados,
            'hash' => hash('sha256', json_encode($oferta)), 'oferta' => $oferta], now()->addMinutes(15));

        return $oferta + ['orcamento_id' => $token, 'expira_em' => now()->addMinutes(15)->toIso8601String()];
    }

    public function contratar(User $owner, User $ator, string $token): RelatorioPedido
    {
        abort_unless($ator->is_admin, 403);

        return DB::transaction(function () use ($owner, $ator, $token) {
            $owner = User::whereKey($owner->id)->lockForUpdate()->firstOrFail();
            // A confirmação é idempotente, inclusive depois de o orçamento expirar.
            if ($pedido = RelatorioPedido::where('user_id', $owner->id)->where('composicao->judicial->orcamento_id', $token)->first()) {
                abort_unless((int) $pedido->ator_user_id === (int) $ator->id, 403);

                return $pedido;
            }
            $cache = Cache::get('dossie-judicial:'.$token);
            abort_unless($cache && $cache['owner'] === $owner->id && $cache['ator'] === $ator->id, 422, 'Orçamento expirado. Revise novamente.');
            $oferta = $this->composicao->compor($owner, $cache['dados']);
            if (! hash_equals($cache['hash'], hash('sha256', json_encode($oferta)))) {
                throw ValidationException::withMessages(['orcamento_id' => 'A cobertura ou o preço mudou. Revise o orçamento antes de contratar.']);
            }
            if ($oferta['fontes'] === []) {
                throw ValidationException::withMessages(['fontes' => 'Nenhuma fonte aplicável nesta seleção.']);
            }
            if ($motivo = $this->saldo->motivoIndisponibilidade($owner, $oferta['preco']['total'])) {
                throw ValidationException::withMessages(['saldo' => $motivo]);
            }
            $dados = $cache['dados'];
            $alvo = $this->alvos->resolver($owner, $dados['documento'], $oferta['tipo_pessoa'], $dados['nome'], $dados['finalidade']);
            $pedido = RelatorioPedido::create(['user_id' => $owner->id, 'account_id' => app(\App\Support\AccountContext::class)->account()->id,
                'ator_user_id' => $ator->id, 'tipo' => DossieJudicial::tipo($oferta['classe']), 'documento' => $dados['documento'],
                'tipo_pessoa' => $oferta['tipo_pessoa'], 'nome_informado' => $dados['nome'], 'ufs' => $dados['ufs'],
                'finalidade' => $dados['finalidade'], 'alvo_tipo' => $alvo['tipo'], 'alvo_id' => $alvo['id'],
                'dados_identificacao' => array_intersect_key($dados, array_flip(['nome', 'nascimento_iso', 'nome_mae', 'nome_pai', 'rg', 'rg_digito', 'cin_expedicao', 'genero', 'municipio'])),
                'preco_cobrado' => $oferta['preco']['total'],
                'composicao' => ['judicial' => $oferta + ['orcamento_id' => $token], 'preco' => $oferta['preco']]]);
            $debito = $this->saldo->debitar($owner, $oferta['preco']['total'], RelatorioPedidoService::TIPO_LANCAMENTO,
                'Dossiê judicial · '.$oferta['nome'].' · #'.$pedido->id, $pedido);
            if ($debito === false) {
                throw ValidationException::withMessages(['saldo' => 'Não foi possível debitar o saldo.']);
            }
            $pedido->update(['saldo_transacao_id' => is_object($debito) ? $debito->id : null]);
            // Preço único (10/11/2026): a cota coberta no orçamento é reservada na mesma transação
            // do débito, e os ids do ledger ficam no pedido para o estorno devolver a unidade.
            if (($cobertas = (array) ($oferta['cota'] ?? [])) !== []) {
                $alvoCota = 'relatorio:'.$pedido->id;
                $franquia = app(\App\Services\Consultas\FranquiaCota::class);
                $franquia->reservar($owner, 0, array_map(fn (string $f) => ['alvo' => $alvoCota, 'fonte' => $f], $cobertas));
                $composicao = (array) $pedido->composicao;
                $composicao['judicial']['franquia_ids'] = \App\Models\FranquiaConsumoRegistro::where('alvo_chave', $alvoCota)->pluck('id')->all();
                $pedido->update(['composicao' => $composicao]);
            }
            GerarDossieJudicialJob::dispatch($pedido->id)->afterCommit();

            return $pedido;
        });
    }
}
