<?php

namespace App\Services\Investigacao;

use App\Models\BemEncontrado;
use App\Models\Certidao;
use App\Models\Processo;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\Entitlements\EntitlementService;
use App\Support\CsvExport;
use App\Support\Documento;
use App\Support\PdfReport;
use Carbon\CarbonImmutable;

/**
 * O relatório do ACERVO — o que esta conta já encontrou e consultou, fora de qualquer investigação.
 *
 * 🔴 **Por que existe separado do dossiê.** O dossiê responde "o que sabemos sobre este caso"; ele
 * nasce de um quadro montado à mão no canvas. Um escritório que nunca abriu o canvas também tem
 * acervo — bens localizados por `/app/bens`, certidões pedidas, processos monitorados, consultas
 * pagas — e não tinha como levar isso para fora do sistema em peça nenhuma. Sem este relatório, o
 * único jeito de prestar contas do que foi gasto e do que foi achado era print de tela.
 *
 * Dois recortes, o mesmo motor:
 *
 * - **por período** — o que aconteceu numa janela de datas, com o gasto somado. É a prestação de
 *   contas: o advogado mostra ao cliente o que foi feito no mês;
 * - **por alvo** — a ficha completa de um CPF/CNPJ, com bens, processos, certidões, correlações,
 *   proveniência e cobertura declarada. É o dossiê de UM documento, sem precisar montar caso.
 *
 * 🔴 Orçamento ZERO de chamada paga, como todo export deste produto: é `select` no acervo.
 */
final class RelatorioAcervo
{
    public function __construct(
        private DossieDoNo $dossie,
        private GrafoService $grafo,
    ) {}

    /**
     * O recorte por PERÍODO.
     *
     * @return array<string,mixed>
     */
    public function porPeriodo(User $user, ?string $de = null, ?string $ate = null): array
    {
        // Janela padrão: 90 dias. Um relatório de acervo sem recorte traria a conta inteira e a
        // primeira página já seria ilegível numa conta com meses de uso.
        $inicio = $this->data($de) ?? CarbonImmutable::now()->subDays(90)->startOfDay();
        $fim = ($this->data($ate) ?? CarbonImmutable::now())->endOfDay();

        $bens = BemEncontrado::doUsuario($user->id)
            ->whereBetween('consultado_em', [$inicio, $fim])
            ->orderByDesc('consultado_em')
            ->get();

        $certidoes = Certidao::where('user_id', $user->id)
            ->whereBetween('created_at', [$inicio, $fim])
            ->orderByDesc('emitida_em')
            ->get();

        $processos = Processo::where('user_id', $user->id)
            ->whereBetween('created_at', [$inicio, $fim])
            ->orderByDesc('distribuicao_em')
            ->get();

        // A proveniência do período é a mesma folha do dossiê, só que por CONTA: toda execução de
        // consulta, com fonte, protocolo e custo rateado.
        $execucoes = $this->grafo->provenienciaDaConta($user->id, $inicio, $fim);

        return [
            'user' => $user,
            'periodo' => ['de' => $inicio->format('d/m/Y'), 'ate' => $fim->format('d/m/Y')],
            'bens' => $this->bensPorAlvo($bens),
            'certidoes' => $certidoes,
            'processos' => $processos,
            'execucoes' => $execucoes,
            'totais' => [
                'bens' => $bens->count(),
                'alvos' => $bens->pluck('alvo_documento')->unique()->count(),
                'certidoes' => $certidoes->count(),
                'processos' => $processos->count(),
                'execucoes' => count($execucoes),
                'gasto' => round(array_sum(array_column($execucoes, 'custo')), 2),
            ],
            'marcaDagua' => $this->marcaDagua($user),
            'emitidoEm' => now()->setTimezone('America/Sao_Paulo')->format('d/m/Y H:i'),
            'hashDoc' => PdfReport::hashDocumento('acervo', $user->id, $inicio->format('Ymd').$fim->format('Ymd')),
        ];
    }

    /**
     * O recorte por ALVO — a ficha do Caderno B, sozinha.
     *
     * 🔴 Reusa `DossieDoNo` com `comTetos: false`, a mesma montagem do drawer do canvas. Escrever
     * uma segunda montagem daria duas verdades sobre o mesmo documento, e a que ninguém olha é a
     * que fica errada.
     *
     * @return array<string,mixed>
     */
    public function porAlvo(User $user, string $documento, string $nome): array
    {
        $documento = Documento::normalizar($documento) ?? '';

        $ficha = $this->dossie->paraDocumento($user->id, $documento, comTetos: false);
        $ficha['documento'] = $documento;
        $ficha['rotulo'] = $nome;
        $ficha['numero'] = 1;
        $ficha['raiz'] = true;
        $ficha['peso'] = 'completa';
        $ficha['imagens'] = [];
        $ficha['ramo'] = null;
        $ficha['proveniencia'] = $this->grafo->provenienciaDoDocumento($user->id, $documento);

        return [
            'user' => $user,
            'ficha' => $ficha,
            'marcaDagua' => $this->marcaDagua($user),
            'emitidoEm' => now()->setTimezone('America/Sao_Paulo')->format('d/m/Y H:i'),
            'hashDoc' => PdfReport::hashDocumento('acervo-alvo', $user->id, $documento),
        ];
    }

    /**
     * O mesmo período em CSV — porque prestação de contas costuma virar planilha.
     *
     * @param  array<string,mixed>  $dados  saída de `porPeriodo()`
     */
    public function csv(array $dados): string
    {
        $linhas = [];

        foreach ($dados['execucoes'] as $execucao) {
            $linhas[] = [
                $execucao['consultado_em'],
                $execucao['protocolo'],
                $execucao['alvo'] ?? '',
                implode(' · ', $execucao['fontes']),
                $execucao['status'],
                number_format($execucao['custo'], 2, ',', '.'),
                $execucao['rateado'] ? 'sim' : 'nao',
            ];
        }

        return CsvExport::build(
            ['consultado_em', 'protocolo', 'alvo', 'fontes', 'status', 'custo_rateado', 'rateado'],
            $linhas,
        );
    }

    /**
     * @param  \Illuminate\Support\Collection<int,BemEncontrado>  $bens
     * @return array<string,mixed>
     */
    private function bensPorAlvo($bens): array
    {
        return $bens->groupBy('alvo_documento')->map(fn ($doDoAlvo) => [
            'documento' => $this->grafo->documentoFormatado((string) $doDoAlvo->first()->alvo_documento),
            'itens' => $doDoAlvo,
        ])->all();
    }

    private function data(?string $valor): ?CarbonImmutable
    {
        if (! is_string($valor) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('Y-m-d', $valor)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /** A mesma regra global do dossiê — e pelo mesmo motivo: aqui também pode não haver sessão. */
    private function marcaDagua(User $user): bool
    {
        return in_array(
            app(EntitlementService::class)->planFor($user)->codigo,
            AppServiceProvider::TIERS_COM_MARCA_DAGUA,
            true,
        ) && ! $user->hasActiveTrial();
    }
}
