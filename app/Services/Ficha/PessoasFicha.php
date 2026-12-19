<?php

namespace App\Services\Ficha;

use App\Models\FichaPedido;
use App\Models\FichaPessoa;
use App\Models\FichaPessoaPedido;
use App\Models\User;
use App\Support\Documento;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Página Pessoas da Ficha (docs/superpowers/specs/2026-12-15-pessoas-pagina-design.md, local): recolhe de cada pedido
 * quem entrou nele, pelo que o cliente digitou (`dados`) e pelo que a OficialData devolveu (`motor.resultado.pessoas`
 * e `motor.resultado.fiador.pessoas`, com as consultas). Só a conta do pedido vê.
 */
class PessoasFicha
{
    public function cadastrar(User $user, string $documento, string $nome, ?string $nascimento): FichaPessoa
    {
        return DB::transaction(function () use ($user, $documento, $nome, $nascimento) {
            $dados = compact('nome', 'nascimento');
            // O índice único resolve inserções simultâneas. Bloquear a linha antes de completar lacunas.
            $pessoa = FichaPessoa::query()->lockForUpdate()->firstOrCreate(
                ['user_id' => $user->accountOwner()->id, 'documento' => $documento],
                ['tipo' => Documento::ehCpf($documento) ? 'PF' : 'PJ'] + $dados
            );
            if (! $pessoa->wasRecentlyCreated) {
                $pessoa->fill(array_filter($dados, fn ($valor, $campo) => filled($valor) && blank($pessoa->$campo), ARRAY_FILTER_USE_BOTH));
                if ($pessoa->isDirty()) {
                    $pessoa->save();
                }
            }

            return $pessoa;
        });
    }

    /** Recolhe na primeira vez e quando as pessoas do resultado mudam; a marca em `dados` é um hash, sem dado pessoal. */
    public function recolherSeMudou(FichaPedido $p): void
    {
        $dados = (array) $p->dados;
        $marca = md5((string) json_encode([data_get($dados, 'motor.resultado.pessoas'), data_get($dados, 'motor.resultado.fiador.pessoas'),
            data_get($dados, 'motor.leitura.donos'), data_get($dados, 'motor.leitura.donos_anteriores')]));
        if (($dados['pessoas_recolhidas'] ?? null) === $marca) {
            return;
        }
        $this->recolher($p);
        $p->alterarDados(fn (array $atual) => array_replace($atual, ['pessoas_recolhidas' => $marca]));
    }

    /**
     * Guarda (Felipe, 11/12/2026): plano vigente = fica (`guardar_ate` nulo); sem plano = último pedido (ou cadastro sem pedido) + 6 meses; o plano
     * acabou = 6 meses a partir de quando a Ficha percebe. O prazo só cresce. Vencida, a pessoa é apagada com o que foi
     * guardado dela. Conta apagada leva tudo pela chave estrangeira.
     *
     * @return int pessoas apagadas
     */
    public function guardar(): int
    {
        if (! Schema::hasTable('ficha_pessoas')) {
            return 0;
        }
        $apagadas = 0;
        foreach (FichaPessoa::query()->distinct()->pluck('user_id') as $conta) {
            $dono = User::find($conta);
            if ($dono === null) {
                continue;
            }
            $sub = app(AssinaturaFicha::class)->assinatura($dono);
            if ($sub?->vigente()) {
                FichaPessoa::where('user_id', $conta)->whereNotNull('guardar_ate')->update(['guardar_ate' => null]);

                continue;
            }
            $ultimo = FichaPedido::selectRaw('max(ficha_pedidos.created_at)')
                ->join('ficha_pessoa_pedidos', 'ficha_pessoa_pedidos.ficha_pedido_id', '=', 'ficha_pedidos.id')
                ->whereColumn('ficha_pessoa_pedidos.ficha_pessoa_id', 'ficha_pessoas.id');
            FichaPessoa::where('user_id', $conta)->addSelect(['ficha_pessoas.*', 'ultimo_pedido' => $ultimo])
                ->chunkById(200, function ($pessoas) use ($sub, &$apagadas) {
                    foreach ($pessoas as $p) {
                        $prazos = array_filter([
                            \Carbon\CarbonImmutable::parse($p->ultimo_pedido ?? $p->created_at)->addMonthsNoOverflow(PedidoFichaService::MESES_DADOS),
                            $p->guardar_ate?->toImmutable(),
                            // Estava guardada pelo plano, que acabou: 6 meses a partir de agora.
                            $sub !== null && $p->guardar_ate === null ? now()->toImmutable()->addMonthsNoOverflow(PedidoFichaService::MESES_DADOS) : null,
                        ]);
                        $ate = $prazos === [] ? null : max($prazos);
                        if ($ate === null || $ate->isPast()) {
                            $p->delete();
                            $apagadas++;
                        } elseif ($p->guardar_ate === null || ! $p->guardar_ate->equalTo($ate)) {
                            $p->update(['guardar_ate' => $ate]);
                        }
                    }
                }, 'ficha_pessoas.id', 'id');
        }

        return $apagadas;
    }

    /** @return int quantas aparições (pessoa e papel) o pedido tem depois da recolha */
    public function recolher(FichaPedido $p): int
    {
        $itens = $this->itens($p);
        if ($itens === []) {
            return 0;
        }

        DB::transaction(function () use ($p, $itens) {
            foreach ($itens as $i) {
                $pessoa = FichaPessoa::firstOrCreate(['user_id' => $p->user_id, 'documento' => $i['documento']],
                    ['tipo' => strlen($i['documento']) === 11 ? 'PF' : 'PJ', 'nome' => $i['nome'], 'nascimento' => $i['nascimento']]);
                $faltam = array_filter(['nome' => $pessoa->nome ? null : $i['nome'], 'nascimento' => $pessoa->nascimento ? null : $i['nascimento']]);
                if ($faltam !== []) {
                    $pessoa->update($faltam);
                }
                FichaPessoaPedido::updateOrCreate(['ficha_pessoa_id' => $pessoa->id, 'ficha_pedido_id' => $p->id, 'papel' => $i['papel']],
                    ['origem' => $i['origem'], 'vinculo' => $i['vinculo']] + ($i['consultas'] !== null ? ['consultas' => $i['consultas']] : []));
            }
        });

        return count($itens);
    }

    /** Agrupa apenas a identificação, sem repassar os resultados individuais para a tela. */
    public function participantes(FichaPedido $pedido): \Illuminate\Support\Collection
    {
        $itens = collect($this->itens($pedido));
        if (data_get($pedido->dados, 'pessoa.documento') && PedidoFichaService::modoDe($pedido->produto) !== 'locacao') {
            $doc = Documento::normalizar(data_get($pedido->dados, 'pessoa.documento'));
            $itens = $itens->whereStrict('documento', $doc);
        }

        return $itens->map(fn ($item) => array_intersect_key($item, array_flip(['documento', 'nome', 'papel'])))->groupBy('documento');
    }

    /**
     * Quem entrou no pedido, por documento e papel. O resultado da API vem primeiro (traz as consultas); o digitado
     * completa nome, nascimento e quem a API ainda não devolveu (pedido em produção ou relatório antigo).
     *
     * @return list<array{documento: string, nome: ?string, nascimento: ?string, papel: string, origem: string, vinculo: ?string, consultas: ?array}>
     */
    private function itens(FichaPedido $p): array
    {
        $dados = (array) $p->dados;
        $lista = [];
        $juntar = function (?string $doc, ?string $nome, string $papel, string $origem, ?string $vinculo, ?array $consultas, ?string $nascimento) use (&$lista) {
            $doc = Documento::normalizar((string) $doc);
            if (! Documento::valido($doc) || $papel === '') {
                return;
            }
            $chave = $doc.'|'.$papel;
            $nome = trim((string) $nome) ?: null;
            $nascimento = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $nascimento) ? (string) $nascimento : null;
            if (isset($lista[$chave])) {
                $lista[$chave]['nome'] ??= $nome;
                $lista[$chave]['nascimento'] ??= $nascimento;

                return;
            }
            $lista[$chave] = ['documento' => $doc, 'nome' => $nome, 'nascimento' => $nascimento, 'papel' => $papel, 'origem' => $origem,
                'vinculo' => $vinculo, 'consultas' => $consultas];
        };

        $resultado = (array) data_get($dados, 'motor.resultado', []);
        foreach ([(array) ($resultado['pessoas'] ?? []), (array) data_get($resultado, 'fiador.pessoas', [])] as $grupo) {
            foreach ($grupo as $r) {
                $r = (array) $r;
                $consultas = ($r['consultada'] ?? false) ? ['fontes' => array_values((array) ($r['fontes'] ?? [])),
                    'processos' => array_values((array) ($r['processos'] ?? [])), 'protestos' => array_values((array) ($r['protestos'] ?? []))] : null;
                $juntar($r['documento'] ?? null, $r['nome'] ?? null, (string) ($r['papel'] ?? ''), (string) ($r['origem'] ?? 'informado'),
                    $r['vinculo'] ?? null, $consultas, null);
            }
        }

        // Matrícula avulsa com a leitura inclusa: quem ela mostra, sem consulta nenhuma.
        foreach ((array) data_get($dados, 'motor.leitura.donos', []) as $d) {
            $fracao = trim((string) ($d['fracao'] ?? ''));
            $juntar($d['documento'] ?? null, $d['nome'] ?? null, 'dono', 'matricula', $fracao === '' ? null : mb_substr($fracao, 0, 40).(str_contains(mb_strtolower($fracao), 'imóvel') ? '' : ' do imóvel'), null, null);
            $juntar(data_get($d, 'conjuge.documento'), data_get($d, 'conjuge.nome'), 'conjuge', 'matricula', mb_substr('cônjuge de '.($d['nome'] ?? 'um dos donos'), 0, 255), null, null);
        }

        foreach ((array) data_get($dados, 'motor.leitura.donos_anteriores', []) as $d) {
            $juntar($d['documento'] ?? null, $d['nome'] ?? null, 'dono_anterior', 'matricula', filled($d['ate'] ?? null) ? 'até '.$d['ate'] : null, null, null);
        }

        foreach ((array) ($dados['vendedores'] ?? []) as $v) {
            $juntar($v['documento'] ?? null, $v['nome'] ?? null, 'vendedor', 'informado', null, null, $v['nascimento'] ?? null);
        }
        if (is_array($dados['pessoa'] ?? null)) {
            $papel = PedidoFichaService::modoDe($p->produto) === 'locacao' ? 'inquilino' : 'pessoa';
            $juntar($dados['pessoa']['documento'] ?? null, $dados['pessoa']['nome'] ?? null, $papel, 'informado', null, null, $dados['pessoa']['nascimento'] ?? null);
        }
        if (is_array($dados['fiador'] ?? null)) {
            $juntar($dados['fiador']['documento'] ?? null, $dados['fiador']['nome'] ?? null, 'fiador', 'informado', null, null, $dados['fiador']['nascimento'] ?? null);
        }

        return array_values($lista);
    }
}
