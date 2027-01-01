<?php

namespace App\Services\Relatorios;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FonteRegistry;
use App\Services\Investigacao\CreditoReunido;
use App\Support\Consultas\ProtestosNoAcordo;
use App\Support\FonteSensivel;
use App\Support\JanelaFonte;

/** Recorte do bureau já arquivado. Não consulta origem nem entrega contatos à IA/PDF. */
class CreditoRelatorio
{
    public const INDISPONIVEL = 'Crédito Completo pausado no momento.';

    public function __construct(private LeitorResultados $leitor) {}

    public function ler(array $dados, string $tipoPessoa, array $previstas = []): array
    {
        $chave = $tipoPessoa === 'PF' ? 'credito_score_pf' : 'credito_score_pj';
        $credito = $this->recortar($dados, $chave, ['score', 'score_faixa', 'total_registros', 'valor_total']);
        $b = $this->leitor->bloco($dados, $chave) ?? [];
        $credito['negativacoes'] = match (mb_strtolower((string) ($b['status'] ?? ''))) {
            'positiva' => 'Apontamentos informados',
            'negativa' => 'Sem negativações na base consultada',
            default => 'Indeterminado: negativações não informadas',
        };
        $credito['registros'] = array_values(array_map(
            fn ($r) => array_intersect_key((array) $r, array_flip(['informante', 'data_debito', 'data_disponibilizacao', 'praca', 'uf', 'valor'])),
            (array) ($b['registros'] ?? []),
        ));
        $renda = $tipoPessoa === 'PF' ? $this->recortar($dados, 'renda_presumida', ['renda_presumida', 'renda_familiar', 'classe_economica']) : null;
        if ($renda !== null) {
            if (in_array(strtoupper((string) ($renda['classe_economica'] ?? '')), ['', 'X'], true)) {
                $renda['classe_economica'] = null;
            }
            foreach (['renda_presumida', 'renda_familiar'] as $campo) {
                if (in_array(trim((string) ($renda[$campo] ?? '')), ['', '0', '0.00', '0,00', 'R$ 0,00'], true)) {
                    $renda[$campo] = null;
                }
            }
        }

        return [
            'score' => $credito,
            'renda' => $renda,
            'cadastro' => $this->recortar($dados, 'cadastro_quod', ['nome', 'data_nascimento', 'data_abertura', 'situacao_origem']),
        ] + ($previstas !== [] || isset($dados['serasa']) || isset($dados['quod_restritivo_acoes'])
            || $this->leitor->erroDe($dados, 'serasa') !== null || $this->leitor->erroDe($dados, 'quod_restritivo_acoes') !== null
            ? ['reunido' => $this->reunir($dados, $tipoPessoa, $previstas)] : []);
    }

    public static function contaParceiraLiberada(?int $conta): bool
    {
        return in_array($conta, (array) config('api.relatorios.credito_completo_contas', []), true);
    }

    public static function autorizar(?User $ator, ?int $contaParceira = null): void
    {
        abort_unless($contaParceira === null
            ? FonteSensivel::liberadaPara($ator, 'serasa')
            : self::contaParceiraLiberada($contaParceira), 403);
    }

    public static function fontes(string $tipo): array
    {
        return [$tipo === 'PF' ? 'credito_score_pf' : 'credito_score_pj', ...config('relatorios.credito_completo.fontes')];
    }

    public static function fonteDisponivel(string $chave, string $tipo): bool
    {
        $registro = app(FonteRegistry::class);

        return $registro->aceitaTipo($chave, $tipo)
            && $registro->get($chave)?->pronta() === true && ! $registro->indisponivel($chave)
            && ! app(CatalogoFontesAvulsas::class)->desativadaNoAdmin($chave)
            && ! CatalogoFontesAvulsas::emManutencao($chave) && ! JanelaFonte::emJanelaFechada($chave);
    }

    /** Rateio congelado no pedido, só das fontes ausentes do pacote original. */
    public static function cotar(User $owner, string $tipo, array $previstas, bool $isento = false): array
    {
        $catalogo = app(CatalogoFontesAvulsas::class);
        $rateio = [];
        foreach (array_diff(self::fontes($tipo), $previstas) as $chave) {
            if (! self::fonteDisponivel($chave, $tipo)) {
                throw new \RuntimeException(self::INDISPONIVEL);
            }
            if (! $isento && ProtestosNoAcordo::fechada($chave, (int) $owner->id)) {
                throw new \RuntimeException(ProtestosNoAcordo::MOTIVO);
            }
            $rateio[$chave] = round($catalogo->precoDe($chave, ['tipo_pessoa' => $tipo], (int) $owner->id), 2);
        }

        return $rateio;
    }

    public static function acrescentarPreco(array $preco, array $porAlvo): array
    {
        $valor = round(array_sum(array_map('array_sum', $porAlvo)), 2);
        foreach (['total', 'bruto', 'nosso'] as $campo) {
            if (isset($preco[$campo])) {
                $preco[$campo] = round($preco[$campo] + $valor, 2);
            }
        }

        return $preco + ['credito_completo' => $valor, 'credito_por_alvo' => $porAlvo];
    }

    public static function acrescentarFontes(array $mapa, array $rateio, string $uf): array
    {
        $novas = array_diff(array_keys($rateio), array_merge(...array_values($mapa)));
        if ($novas !== []) {
            $mapa[$uf] = array_values(array_merge($mapa[$uf] ?? [], $novas));
        }

        return $mapa;
    }

    public function estornar(RelatorioPedido $pedido): void
    {
        $porAlvo = (array) data_get($pedido->composicao, 'preco.credito_por_alvo', []);
        foreach ($porAlvo as $indice => $rateio) {
            if ($rateio === []) {
                continue;
            }
            $lotes = $pedido->lotesDa(RelatorioPedido::ETAPA_PRINCIPAL);
            $tipo = $pedido->tipo_pessoa;
            if ($pedido->tipo === 'imovel') {
                $pessoa = collect($pedido->composicao['pessoas'] ?? [])->first(fn (array $p) => ($p['indice'] ?? null) === $indice);
                $lotes = (array) ($pessoa['lotes'] ?? []);
                $tipo = $pessoa['tipo_pessoa'] ?? $tipo;
            }
            $dados = GerarRelatorioJob::dadosDosLotes($lotes);
            $leitura = $this->reunir($dados, $tipo, array_keys($rateio));
            foreach ($rateio as $chave => $valor) {
                if (! self::respondeu($leitura, $chave)) {
                    app(PedidoRelatorioImovel::class)->estornarParcial($pedido, "credito_completo_{$indice}_{$chave}", $valor, 'Fonte de Crédito Completo sem resposta');
                }
            }
        }
    }

    public static function respondeu(array $leitura, string $fonte): bool
    {
        return match ($fonte) {
            'protestos' => $leitura['consulta_protestos']['respondeu'] ?? false,
            'serasa' => $leitura['bases'][1]['respondeu'],
            'quod_restritivo_acoes' => $leitura['bases'][2]['respondeu'],
            default => $leitura['bases'][0]['respondeu'],
        };
    }

    public function reunir(array $dados, string $tipo, array $previstas = []): array
    {
        $entradas = [];
        foreach (self::fontes($tipo) as $chave) {
            $bloco = $this->leitor->bloco($dados, $chave);
            $erro = $this->leitor->erroDe($dados, $chave);
            if ($bloco !== null || $erro !== null || in_array($chave, $previstas, true)) {
                $entradas[$chave] = [
                    'bloco' => $erro !== null || $bloco === null ? ['status' => 'INDISPONIVEL'] : $bloco,
                    'data' => $this->leitor->metaDe($dados, $chave)['em'] ?? null,
                ];
            }
        }

        return CreditoReunido::montar($entradas, incluirSemBases: true);
    }

    public static function frase(array $r): string
    {
        if ($r['quantidade'] > 0 || max(array_column($r['bases'], 'quantidade')) > 0 || ($r['protestos']['quantidade'] ?? 0) > 0) {
            return 'Há registros de dívida ou protesto nas bases consultadas.';
        }
        if ($r['nada'] && ! in_array(false, array_column($r['bases'], 'respondeu'), true)
            && ($r['consulta_protestos']['respondeu'] ?? false)) {
            return 'As bases consultadas não informaram dívidas nem protestos.';
        }

        return 'As respostas disponíveis não permitem concluir se paga em dia.';
    }

    private function recortar(array $dados, string $chave, array $campos): array
    {
        return [
            'chave' => $chave,
            'origem' => 'Bureau de crédito · base privada',
            'em' => $this->leitor->metaDe($dados, $chave)['em'] ?? null,
            'situacao' => $this->leitor->situacao($dados, $chave),
        ] + array_intersect_key($this->leitor->bloco($dados, $chave) ?? [], array_flip($campos));
    }
}
