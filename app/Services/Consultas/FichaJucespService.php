<?php

namespace App\Services\Consultas;

use App\Jobs\EmitirFichaJucespJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\SaldoService;
use Illuminate\Support\Facades\DB;

/**
 * Emissão da ficha da JUCESP a partir de um NIRE, depois do aceite pago do usuário.
 *
 * A ordem é imposta pela origem, não por escolha de produto. O smoke de 2026-07-30 provou:
 * consultar `junta-comercial/sp/ficha` por **CNPJ** faz uma BUSCA e devolve os NIREs encontrados;
 * só a consulta por **NIRE** emite a ficha (capital, objeto social, endereço, quadro societário).
 * Medido em 4 CNPJs, apenas 1 entregou a ficha direto — nos outros 3 a busca trouxe 2 NIREs.
 *
 * Duas razões para a 2ª chamada ser uma AÇÃO EXPLÍCITA, e não um fan-out automático:
 * - é chamada paga, e o contrato de `Fonte` é uma chamada (mesma regra da paginação sob demanda);
 * - quando a busca devolve 2 NIREs, **quem escolhe tem de ser o usuário** — na L.LOPES são dois
 *   registros da mesma empresa (antigo e novo), e emitir a ficha do registro errado é pior do que
 *   pedir um clique.
 *
 * Spec: `docs/verticais/advocacia/expansao-endpoints-sp-brasil.md` §F3.
 */
class FichaJucespService
{
    /**
     * Fonte que a 2ª chamada EMITE. Passou a ser a COMPLETA em 2026-07-30, quando a ficha simples
     * saiu da vitrine: mesmo custo de origem (R$ 0,26) e entrega a mais (histórico de atos,
     * procuradores). Emitir a simples seria pagar o mesmo por menos.
     */
    public const FONTE = 'jucesp_completa';

    /**
     * Blocos que podem conter a BUSCA que originou a oferta. A simples continua aqui porque os
     * resultados JÁ COMPRADOS antes de 2026-07-30 têm o bloco `jucesp_ficha` — tirá-la faria o botão
     * sumir de consulta que o cliente pagou e ainda não emitiu.
     */
    public const FONTES_ORIGEM = ['jucesp_completa', 'jucesp_ficha'];

    private const MODO = 'emissao_ficha_jucesp';

    public function __construct(
        private FonteRegistry $registry,
        private SaldoService $saldo,
    ) {}

    /**
     * Quais NIREs este resultado permite emitir e quanto custa cada emissão. Null quando não há o
     * que emitir — a ficha já veio na consulta, ou a busca não devolveu NIRE nenhum.
     *
     * @return array{nires: list<array{nire: string, nome: string|null}>, preco: float, preco_label: string, url: string}|null
     */
    public function orcamento(ConsultaResultado $resultado, ?string $nire = null): ?array
    {
        $bloco = $this->blocoDeOrigem((array) $resultado->resultado_dados);
        if ($bloco === [] || $this->temFicha($bloco)) {
            return null;
        }

        $nires = $this->niresDisponiveis($bloco);
        if ($nire !== null) {
            $nire = preg_replace('/\D/', '', $nire);
            $nires = array_values(array_filter($nires, fn (array $n) => $n['nire'] === $nire));
        }

        if ($nires === []) {
            return null;
        }

        $preco = \App\Support\Consultas\ConsumoPlano::valor((int) $resultado->lote->user_id, (float) config('advocacia.jucesp.preco_ficha_nire', 0.50));

        return [
            'nires' => $nires,
            'preco' => round($preco, 2),
            'preco_label' => 'R$ '.number_format($preco, 2, ',', '.'),
            'url' => route('app.consulta.ficha-jucesp.emitir', ['resultado' => $resultado->getKey()]),
        ];
    }

    /**
     * Debita o preço da emissão e enfileira a chamada por NIRE.
     *
     * @throws \RuntimeException quando o NIRE não pertence ao resultado, já há emissão em curso ou
     *                           falta saldo — nenhuma chamada externa acontece nesses casos.
     */
    public function iniciar(User $user, ConsultaResultado $resultado, string $nire): ConsultaLote
    {
        $nire = preg_replace('/\D/', '', $nire);
        $orcamento = $this->orcamento($resultado, $nire);

        if ($orcamento === null) {
            throw new \RuntimeException('Este NIRE não está entre os encontrados nesta consulta.');
        }

        if ($this->emAndamento($resultado)) {
            throw new \RuntimeException('Já existe uma emissão de ficha em andamento para esta consulta.');
        }

        if (! $this->saldo->hasEnough($user, $orcamento['preco'])) {
            throw new \RuntimeException('Saldo insuficiente para emitir a ficha.');
        }

        return DB::transaction(function () use ($user, $resultado, $nire, $orcamento) {
            $descricao = "Ficha cadastral JUCESP — NIRE {$nire}";

            if (($debito = $this->saldo->debitar($user, $orcamento['preco'], 'consulta_lote', $descricao)) === false) {
                throw new \RuntimeException('Falha ao debitar o saldo. Tente novamente.');
            }

            $lote = ConsultaLote::create([
                'user_id' => $user->id,
                'plano_id' => null,
                'status' => 'processando',
                'total_participantes' => 1,
                'creditos_cobrados' => $orcamento['preco'],
                'fontes_selecionadas' => [self::FONTE],
                'resultado_resumo' => [
                    'modo' => self::MODO,
                    'engine' => 'laravel',
                    'resultado_origem_id' => $resultado->getKey(),
                    'fonte' => self::FONTE,
                    'nire' => $nire,
                ],
            ]);

            // Débito órfão: o lote é o comprovante e nasce depois do dinheiro sair. Amarrar aqui
            // é o que deixa a trilha do admin dizer QUAL membro pediu, e o que faz o estorno
            // herdar o ator e devolver cota a quem gastou.
            $this->saldo->vincularOrigem($debito, $lote);

            EmitirFichaJucespJob::dispatch(
                loteId: (int) $lote->getKey(),
                resultadoId: (int) $resultado->getKey(),
                nire: $nire,
                userId: (int) $user->id,
                preco: $orcamento['preco'],
            );

            return $lote;
        });
    }

    /** Emissão viva para o mesmo resultado — trava o clique duplo e o débito duplo. */
    public function emAndamento(ConsultaResultado $resultado): bool
    {
        return ConsultaLote::query()
            ->where('status', 'processando')
            ->whereJsonContains('resultado_resumo->modo', self::MODO)
            ->whereJsonContains('resultado_resumo->resultado_origem_id', $resultado->getKey())
            ->exists();
    }

    /**
     * O bloco JUCESP deste resultado, olhando a completa primeiro e a simples depois (ver
     * `FONTES_ORIGEM`). Quando as duas existirem no mesmo resultado — possível em lote antigo
     * reconsultado —, a completa vence: é a que a emissão vai produzir.
     *
     * @return array<string,mixed>
     */
    private function blocoDeOrigem(array $dados): array
    {
        foreach (self::FONTES_ORIGEM as $chave) {
            $bloco = (array) ($dados[$chave] ?? []);
            if ($bloco !== []) {
                return $bloco;
            }
        }

        return [];
    }

    /**
     * NIREs que a busca devolveu: o principal (`identificadores.nire`) mais os de
     * `outras_empresas[]`. Deduplicado preservando a ordem — o primeiro é o que a origem listou
     * primeiro, não necessariamente o "certo", e por isso a tela mostra o nome ao lado.
     *
     * @return list<array{nire: string, nome: string|null}>
     */
    public function niresDisponiveis(array $bloco): array
    {
        $candidatos = [[
            'nire' => (string) (((array) ($bloco['identificadores'] ?? []))['nire'] ?? ''),
            'nome' => ((array) ($bloco['identificadores'] ?? []))['nome'] ?? null,
        ]];

        foreach ((array) ($bloco['outras_empresas'] ?? []) as $outra) {
            $candidatos[] = [
                'nire' => (string) (is_array($outra) ? ($outra['nire'] ?? '') : ''),
                'nome' => is_array($outra) ? ($outra['nome'] ?? null) : null,
            ];
        }

        $nires = [];
        foreach ($candidatos as $candidato) {
            $digitos = preg_replace('/\D/', '', $candidato['nire']);
            if ($digitos === '' || isset($nires[$digitos])) {
                continue;
            }

            $nires[$digitos] = ['nire' => $digitos, 'nome' => $candidato['nome']];
        }

        return array_values($nires);
    }

    /**
     * A ficha já está no bloco? `nire`+`nome` sozinhos são o resultado da BUSCA — o que caracteriza
     * a ficha emitida é o dado societário. Mesmo critério de `JucespFichaFonte::temFicha()`, aqui
     * aplicado ao bloco JÁ normalizado (o de lá olha o `data[0]` cru).
     */
    private function temFicha(array $bloco): bool
    {
        $dados = (array) ($bloco['dados'] ?? []);
        $documentos = (array) ($bloco['documentos'] ?? []);

        return $dados !== [] || $documentos !== [] || ($bloco['participantes'] ?? []) !== [];
    }
}
