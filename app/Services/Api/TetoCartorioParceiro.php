<?php

namespace App\Services\Api;

use App\Jobs\AndarCertidaoRiTipoJob;
use App\Jobs\AndarEProtocoloJob;
use App\Jobs\AndarMonitorRegistralJob;
use App\Jobs\AndarPesquisaQualificadaJob;
use App\Jobs\QuitarCadeiaDominialJob;
use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\Account;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Notifications\TetoParceiroAdmin;
use App\Services\Relatorios\LoteRelatorio;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** A admissão e a retomada usam a mesma trava por conta dos pedidos da API. */
class TetoCartorioParceiro
{
    private const FUSO = 'America/Sao_Paulo';

    private function dia(): string
    {
        return now(self::FUSO)->toDateString();
    }

    public function adicionar(float $valor): void
    {
        Cache::lock('api:teto-extra', 10)->block(5, function () use ($valor) {
            $hoje = now(self::FUSO);
            $chave = 'api:teto-extra:'.$hoje->toDateString();
            Cache::put($chave, round(Cache::get($chave, 0) + $valor, 2), $hoje->addDay()->startOfDay());
        });
    }

    private function limite(): float
    {
        return round((float) config('api.relatorios.isentas_teto_dia') + Cache::get('api:teto-extra:'.$this->dia(), 0), 2);
    }

    public function cabe(Account $conta, float $emolumento): bool
    {
        return $emolumento <= 0 || round($this->liberadoHoje($conta) + $emolumento, 2) <= $this->limite();
    }

    public function liberadoHoje(Account $conta): float
    {
        $inicio = now(self::FUSO)->startOfDay()->utc();
        $dia = $this->dia();
        $hoje = fn ($q, $campo) => $q->where($campo, $dia)
            ->orWhere(fn ($q) => $q->whereNull($campo)->whereBetween('created_at', [$inicio, $inicio->copy()->addDay()->subSecond()]));
        $relatorios = RelatorioPedido::where('user_id', $conta->owner_user_id)->where('composicao->isento', true)
            ->whereNull('composicao->espera_teto')->where(fn ($q) => $hoje($q, 'composicao->dia_cartorio'))
            ->get(['composicao'])->sum(fn ($p) => (float) (data_get($p->composicao, 'preco.emolumentos') ?? data_get($p->composicao, 'preco.emolumento', 0)));

        $documentos = ConsultaLote::where('user_id', $conta->owner_user_id)->where('origem', ConsultaLote::ORIGEM_PARCEIRO)
            ->whereNull('resultado_resumo->espera_teto')->whereNull('resultado_resumo->documento_parceiro->nacional')
            ->whereNull('resultado_resumo->documento_parceiro->aguarda_aprovacao')
            ->where(fn ($q) => $hoje($q, 'resultado_resumo->documento_parceiro->dia_cartorio'))
            ->get(['resultado_resumo'])->sum(fn ($l) => (float) data_get($l->resultado_resumo, 'documento_parceiro.preco.emolumento', 0));

        return round($relatorios + $documentos, 2);
    }

    private function fila(Account $conta): Collection
    {
        $lotes = ConsultaLote::where('user_id', $conta->owner_user_id)->where('origem', ConsultaLote::ORIGEM_PARCEIRO)
            ->whereNotNull('resultado_resumo->espera_teto')->orderBy('id')->get();
        $pedidos = RelatorioPedido::where('user_id', $conta->owner_user_id)->whereNotNull('composicao->espera_teto')->orderBy('id')->get();

        return $lotes->toBase()->concat($pedidos)->sortBy(fn ($item) => $this->espera($item)['desde']);
    }

    private function espera(ConsultaLote|RelatorioPedido $item): array
    {
        return ($item instanceof ConsultaLote ? $item->resultado_resumo : $item->composicao)['espera_teto'];
    }

    public function reservar(Account $conta, float $valor): array
    {
        if ($valor <= 0) {
            return [];
        }
        if ($this->cabe($conta, $valor) && $this->fila($conta)->isEmpty()) {
            return [];
        }

        return ['espera_teto' => ['desde' => now()->toISOString(), 'emolumento' => $valor]];
    }

    public function cartorio(Account $conta, CertidaoPedido $p, float $valor, string $job): bool
    {
        if (! in_array((int) $conta->id, config('api.relatorios.isentas', []), true)) {
            return false;
        }
        $lote = ConsultaLote::findOrFail($p->consulta_lote_id);
        $r = $lote->resultado_resumo;
        unset($r['documento_parceiro']['aguarda_aprovacao']);
        $reserva = $this->reservar($conta, $valor);
        if ($reserva) {
            $reserva['espera_teto'] += ['pedido' => $p->id, 'estado' => $p->estado, 'job' => $job];
            $p->update(['estado' => 'espera_teto', 'correlacao' => $reserva + $p->correlacao]);
        } else {
            $r['documento_parceiro']['dia_cartorio'] = $this->dia();
        }
        $lote->update(['resultado_resumo' => $reserva + $r]);
        $this->avisar($conta);

        return $reserva !== [];
    }

    public function retomar(Account $conta): void
    {
        Cache::lock('relatorios-api:'.$conta->id, 120)->block(20, function () use ($conta) {
            $fila = $this->fila($conta);
            $limite = $this->limite();
            $inicio = now(self::FUSO)->startOfDay();
            // O primeiro pedido de ontem que não cabe nem sozinho precisa do dia inteiro.
            $prioridade = $fila->first(function ($item) use ($limite, $inicio) {
                $espera = $this->espera($item);

                return $espera['emolumento'] > $limite && Carbon::parse($espera['desde'])->lt($inicio);
            });
            if ($prioridade && $this->liberadoHoje($conta) === 0.0) {
                $fila = $fila->reject(fn ($item) => $item === $prioridade)->prepend($prioridade);
            }
            foreach ($fila as $item) {
                $espera = $this->espera($item);
                $valor = $espera['emolumento'];
                $excecao = $item === $prioridade && $this->liberadoHoje($conta) === 0.0;
                if (! $excecao && ! $this->cabe($conta, $valor)) {
                    break;
                }
                DB::transaction(function () use ($conta, $item, $espera) {
                    $atual = $item->newQuery()->lockForUpdate()->findOrFail($item->id);
                    if (isset(($atual instanceof ConsultaLote ? $atual->resultado_resumo : $atual->composicao)['espera_teto'])) {
                        $this->liberar($conta, $atual, $espera);
                    }
                });
                if ($excecao) {
                    $this->notificar($conta, 'excecao', "O primeiro pedido do dia foi liberado acima do teto, por R$ {$valor}.");
                }
            }
            $this->avisar($conta);
        });
    }

    private function liberar(Account $conta, ConsultaLote|RelatorioPedido $item, array $espera): void
    {
        if ($item instanceof RelatorioPedido) {
            $c = $item->composicao;
            unset($c['espera_teto']);
            $c['dia_cartorio'] = $this->dia();
            $item->update(['composicao' => $c]);
            GerarRelatorioJob::despachar($item);

            return;
        }
        $r = $item->resultado_resumo;
        unset($r['espera_teto']);
        $r['documento_parceiro']['dia_cartorio'] = $this->dia();
        $r['documento_parceiro']['liberado_em'] = now()->toISOString();
        $item->update(['resultado_resumo' => $r]);
        if (isset($espera['pedido'])) {
            $p = CertidaoPedido::where('consulta_lote_id', $item->id)->where('estado', 'espera_teto')->findOrFail($espera['pedido']);
            $c = $p->correlacao;
            unset($c['espera_teto']);
            $p->update(['estado' => $espera['estado'], 'correlacao' => $c]);
            $job = match ($espera['job']) {
                AndarCertidaoRiTipoJob::class => new AndarCertidaoRiTipoJob($p->id, 'enviar'),
                AndarEProtocoloJob::class => new AndarEProtocoloJob($p->id, 'enviar'),
                AndarMonitorRegistralJob::class => new AndarMonitorRegistralJob($p->id, 'enviar'),
                AndarPesquisaQualificadaJob::class => new AndarPesquisaQualificadaJob($p->id, 'enviar'),
                QuitarCadeiaDominialJob::class => new QuitarCadeiaDominialJob($p->id),
            };
            dispatch($job)->onQueue($p->filaParceiro());
        } elseif (isset($r['documento_parceiro']['nacional'])) {
            app(DocumentosApi::class)->abrirEstados($conta, $item, decrypt($espera['dados']));
        } else {
            [$alvo, $tipo] = decrypt($espera['dados']);
            $item->update(['status' => ConsultaLote::STATUS_PROCESSANDO]);
            app(LoteRelatorio::class)->despacharLote($item, $alvo, $tipo, fila: $item->filaParceiro());
        }
    }

    public function avisar(Account $conta): void
    {
        rescue(function () use ($conta) {
            $total = $this->liberadoHoje($conta);
            if ($total > 0 && $total >= 0.8 * $this->limite()) {
                $this->notificar($conta, 'consumo', "O gasto com cartório atingiu 80% ou mais do teto de hoje. Total liberado de R$ {$total}.");
            }
            $fila = $this->fila($conta);
            if ($fila->isEmpty()) {
                return;
            }
            $soma = number_format($fila->sum(fn ($item) => $this->espera($item)['emolumento']), 2, ',', '.');
            $texto = "{$fila->count()} pedido(s) aguardando cartório, no total de R$ {$soma}. Para aumentar o teto de hoje, use php artisan parceiro:liberar-teto {valor}.";
            $this->notificar($conta, 'fila', $texto);
            if (Carbon::parse($this->espera($fila->first())['desde'])->lt(now()->subHours(2))) {
                $this->notificar($conta, 'demora', 'Há pedido esperando há mais de duas horas. '.$texto);
            }
        });
    }

    private function notificar(Account $conta, string $tipo, string $texto): void
    {
        $chave = "api:teto-aviso:{$conta->id}:{$tipo}";
        $hora = $tipo === 'demora';
        if (Cache::add($hora ? $chave : $chave.':'.$this->dia(), true, $hora ? 3600 : 86400)) {
            Notification::send(User::where('is_admin', true)->get(), new TetoParceiroAdmin($tipo, "Conta {$conta->id}. ".$texto));
        }
    }
}
