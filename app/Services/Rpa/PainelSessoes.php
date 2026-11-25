<?php

namespace App\Services\Rpa;

use App\Models\IntegracaoStatus;
use App\Support\Rpa\CatalogoSessoes;
use Illuminate\Support\Carbon;

/**
 * Monta o painel `/app/admin/sessoes`: o que precisa de ação agora, cada sessão do catálogo com o
 * estado dos seus sinais, as fontes à venda que dependem dela, os Chromes e o religador.
 *
 * Só LÊ: `JuntasSessaoVigia::verificar(false)` não grava nem avisa. Docs:
 * docs/plataforma/rpa/sessoes-logadas.md.
 */
class PainelSessoes
{
    public function __construct(
        private readonly JuntasSessaoVigia $vigia,
        private readonly InventarioChromes $inventario,
    ) {}

    public function montar(): array
    {
        $estados = $this->vigia->estados();
        $problemas = $this->vigia->verificar(false);
        $mapa = $this->vigia->mapaVenda();
        $statusFontes = IntegracaoStatus::whereIn('chave', array_keys($mapa))->pluck('status', 'chave');
        $inventario = $this->inventario->ler();
        $chromesVivos = collect($inventario['chromes'])->keyBy('perfil');
        $nomes = JuntasSessaoVigia::catalogo();

        $acoes = [];
        $sessoes = [];
        foreach (CatalogoSessoes::sessoes() as $chave => $sessao) {
            $sinais = array_map(fn (string $alvo) => [
                'alvo' => $alvo,
                'nome' => $nomes[$alvo] ?? $alvo,
                'estado' => $estados[$alvo]['estado'] ?? null,
                'motivo' => $problemas[$alvo] ?? null,
                'vivo_em' => $estados[$alvo]['vivo_em'] ?? null,
                'detectado_em' => $estados[$alvo]['falha_desde'] ?? null,
                'caiu_em' => $estados[$alvo]['incidente']['desde'] ?? $estados[$alvo]['vivo_em'] ?? null,
                'ultima_queda' => $estados[$alvo]['ultima_queda'] ?? null,
            ], $sessao['sinais']);

            $comProblema = array_values(array_filter($sinais, fn ($s) => $s['motivo'] !== null));
            $inscritos = array_filter($sinais, fn ($s) => $s['estado'] !== null);
            $estado = match (true) {
                $sessao['experimental'] => 'experimental',
                $comProblema !== [] => 'problema',
                $sinais === [] => 'nao_vigiado',
                $inscritos === [] => 'sem_sinal',
                default => 'ok',
            };

            $fontes = [];
            foreach ($mapa as $fonte => $dependencias) {
                if (array_intersect($dependencias, $sessao['sinais']) !== []) {
                    $fontes[] = ['chave' => $fonte, 'status' => $statusFontes[$fonte] ?? 'sem registro'];
                }
            }

            $chrome = null;
            if ($sessao['chrome'] !== null) {
                $definicao = CatalogoSessoes::chromes()[$sessao['chrome']];
                $chrome = $definicao + ['vivo' => $chromesVivos[$definicao['perfil']] ?? null];
            }

            $quedas = array_filter(array_column($sinais, 'ultima_queda'));
            usort($quedas, fn ($a, $b) => strcmp((string) ($b['ate'] ?? ''), (string) ($a['ate'] ?? '')));

            // Os campos montados aqui vêm PRIMEIRO: na união de arrays vence a chave da esquerda, e o
            // catálogo também tem `sinais` e `chrome` (crus).
            $sessoes[] = compact('chave', 'sinais', 'estado', 'fontes', 'chrome') + ['ultima_queda' => $quedas[0] ?? null] + $sessao;

            if ($comProblema !== []) {
                $primeiro = $comProblema[0];
                $acoes[] = [
                    'sessao' => $chave,
                    'nome' => $sessao['nome'],
                    'alvos' => array_map(fn ($s) => $s['nome'].' ('.$s['motivo'].')', $comProblema),
                    'motivo' => $primeiro['motivo'],
                    'caiu_em' => $primeiro['caiu_em'],
                    'detectado_em' => $primeiro['detectado_em'],
                    'passo' => CatalogoSessoes::passo($chave, $primeiro['motivo']),
                    'fontes_fora' => array_values(array_filter($fontes, fn ($f) => $f['status'] === IntegracaoStatus::STATUS_FORA)),
                ];
            }
        }

        $catalogados = collect(CatalogoSessoes::chromes())->keyBy('perfil');
        $chromes = collect($inventario['chromes'])->map(fn ($c) => $c + ['catalogo' => $catalogados[$c['perfil']] ?? null])->values()->all();

        return [
            'acoes' => $acoes,
            'sessoes' => $sessoes,
            'chromes' => $chromes,
            'vnc' => $inventario['vnc'],
            'inventario' => ['gerado_em' => $inventario['gerado_em'], 'atrasado' => $inventario['atrasado']],
            'religador' => $this->inventario->religador(),
        ];
    }

    /** Horário de São Paulo para a tela; os dados guardam ISO em UTC. */
    public static function hora(?string $iso): string
    {
        if ($iso === null || $iso === '' || strtotime($iso) === false) {
            return '-';
        }

        return Carbon::parse($iso)->timezone('America/Sao_Paulo')->format('d/m H:i');
    }

    /** Passo do catálogo com `comando` em código, já escapado. */
    public static function passoHtml(string $passo): string
    {
        return preg_replace('/`([^`]+)`/', '<code>$1</code>', e($passo));
    }
}
