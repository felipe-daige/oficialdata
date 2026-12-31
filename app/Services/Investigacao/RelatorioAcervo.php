<?php

namespace App\Services\Investigacao;

use App\Models\BemEncontrado;
use App\Models\Certidao;
use App\Models\Cliente;
use App\Models\Participante;
use App\Models\Processo;
use App\Models\User;
use App\Support\Bem;
use App\Support\CsvExport;
use App\Support\Dinheiro;
use App\Support\Documento;
use App\Support\HoraBr;
use App\Support\NomeFonte;
use App\Support\Pdf\Exportacao;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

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
    public function __construct(private GrafoService $grafo) {}

    /** O recorte por PERÍODO: o que a conta encontrou e executou numa janela (padrão: 90 dias). */
    public function pdf(User $user, ?string $de = null, ?string $ate = null): string
    {
        [$inicio, $fim] = $this->janela($de, $ate);
        $periodo = $inicio->format('d/m/Y').' a '.$fim->format('d/m/Y');
        $bens = BemEncontrado::doUsuario($user->id)->whereBetween('consultado_em', [$inicio, $fim])->get();

        return $this->documento($user, [
            'titulo' => 'Relatório do Acervo',
            'chave' => 'acervo|'.$user->id.'|'.$inicio->format('Ymd').$fim->format('Ymd'),
            'recorte' => ['Conta' => $this->nome($user), 'Período' => $periodo, 'Alvos' => number_format($bens->pluck('alvo_documento')->unique()->count(), 0, ',', '.')],
            'lembrete' => ['Conta' => $this->nome($user), 'Período' => $periodo],
            'inicio' => $inicio->format('Y-m-d'),
        ], $bens,
            Certidao::where('user_id', $user->id)->whereBetween('created_at', [$inicio, $fim])->get(),
            Processo::where('user_id', $user->id)->whereBetween('created_at', [$inicio, $fim])->get(),
            $this->grafo->provenienciaDaConta($user->id, $inicio, $fim),
        );
    }

    /** O recorte por ALVO: tudo o que a conta guardou sobre um CPF ou CNPJ, sem precisar montar caso. */
    public function pdfDoAlvo(User $user, string $documento, string $nome): string
    {
        $documento = Documento::normalizar($documento) ?? '';
        $chave = fn (string $coluna) => Documento::sqlChave($coluna).' = ?';
        $clientes = Cliente::where('user_id', $user->id)->whereRaw($chave('documento'), [$documento])->pluck('id')->all();
        $participantes = Participante::where('user_id', $user->id)->whereRaw($chave('documento'), [$documento])->pluck('id')->all();
        $formatado = $this->grafo->documentoFormatado($documento);

        return $this->documento($user, [
            'titulo' => 'Ficha do Alvo',
            'chave' => 'acervo-alvo|'.$user->id.'|'.$documento,
            'recorte' => ['Alvo' => $nome, 'Documento' => $formatado, 'Período' => 'Todo o Acervo'],
            'lembrete' => ['Alvo' => $nome, 'Documento' => $formatado],
        ], BemEncontrado::doUsuario($user->id)->where('alvo_documento', $documento)->get(),
            Certidao::where('user_id', $user->id)->whereRaw($chave('alvo_documento'), [$documento])->get(),
            $clientes === [] && $participantes === [] ? collect() : Processo::where('user_id', $user->id)
                ->where(fn ($q) => $q->whereIn('cliente_id', $clientes)->orWhereIn('participante_id', $participantes))->get(),
            $this->grafo->provenienciaDoDocumento($user->id, $documento),
        );
    }

    /** As execuções do período em CSV: prestação de contas costuma virar planilha. */
    public function csv(User $user, ?string $de = null, ?string $ate = null): string
    {
        $linhas = [];
        foreach ($this->grafo->provenienciaDaConta($user->id, ...$this->janela($de, $ate)) as $execucao) {
            $linhas[] = [
                $execucao['consultado_em'],
                $execucao['protocolo'],
                $execucao['alvo'] ?? '',
                implode(', ', $execucao['fontes']),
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
     * Uma linha do tempo só, do mais recente ao mais antigo: consultas executadas, bens localizados, certidões e
     * processos que entraram no acervo. O gasto é o rateio do pedido entre os alvos; a execução com erro foi tentada
     * e não respondida, e abre o documento em "Pedem Atenção".
     *
     * @param  array<string, mixed>  $doc
     * @param  list<array<string, mixed>>  $execucoes
     */
    private function documento(User $user, array $doc, Collection $bens, Collection $certidoes, Collection $processos, array $execucoes): string
    {
        $data = fn (?string $data) => $data ? CarbonImmutable::parse($data, 'UTC') : null;
        $linhas = collect($execucoes)->map(fn (array $e) => ['instante' => $data($e['consultado_em'])] + Exportacao::quando($data($e['consultado_em'])) + [
            'icone' => 'lupa',
            'acao' => count($e['fontes']) === 1 ? 'Consultou '.$e['fontes'][0] : 'Consultou '.count($e['fontes']).' Fontes',
            'descricao' => implode(', ', array_filter([$e['alvo'] ?? null, 'Protocolo '.$e['protocolo'],
                count($e['fontes']) > 1 ? implode(', ', $e['fontes']) : null,
                $e['erro'] ? 'Tentada e não respondida: '.Str::limit((string) $e['erro'], 120) : null])),
            'valor' => number_format($e['custo'], 2, ',', '.').($e['rateado'] ? '*' : ''),
            'alerta' => (bool) $e['erro'],
        ])->concat($bens->map(fn (BemEncontrado $bem) => ['instante' => $bem->consultado_em] + Exportacao::quando($bem->consultado_em) + [
            'icone' => in_array($bem->tipo, [Bem::TIPO_EMPRESA, Bem::TIPO_POSTO], true) ? 'predio' : ($bem->tipo === Bem::TIPO_VEICULO ? 'chave' : 'casa'),
            'acao' => 'Localizou '.Bem::rotuloTipo($bem->tipo),
            'descricao' => implode(', ', array_filter([$bem->identificador ?: $bem->descricao,
                'Titular '.$this->grafo->documentoFormatado((string) $bem->alvo_documento),
                'Confiança '.Bem::rotuloConfianca($bem->confianca), NomeFonte::de((string) $bem->fonte) ?? $bem->fonte])),
        ]))->concat($certidoes->map(fn (Certidao $certidao) => ['instante' => $certidao->created_at] + Exportacao::quando($certidao->created_at) + [
            'icone' => 'certificado',
            'acao' => 'Certidão '.($certidao->orgao ?: $certidao->tipo),
            'descricao' => implode(', ', array_filter([$this->grafo->documentoFormatado((string) $certidao->alvo_documento),
                $certidao->emitida_em ? 'emitida em '.$certidao->emitida_em->format('d/m/Y') : null,
                $certidao->valida_ate ? 'válida até '.$certidao->valida_ate->format('d/m/Y') : null,
                $certidao->certidao_codigo ? 'código '.$certidao->certidao_codigo : null])),
        ]))->concat($processos->map(fn (Processo $processo) => ['instante' => $processo->created_at] + Exportacao::quando($processo->created_at) + [
            'icone' => 'balanca',
            'acao' => 'Processo no Acervo',
            'descricao' => implode(', ', array_filter([$processo->numero_formatado ?: $processo->numero_cnj, $processo->tribunal, $processo->classe,
                $processo->distribuicao_em ? 'distribuído em '.$processo->distribuicao_em->format('d/m/Y') : null,
                $processo->valor_acao > 0 ? 'valor da causa '.Dinheiro::brl((float) $processo->valor_acao) : null])),
        ]))->sortByDesc(fn (array $linha) => $linha['instante']?->getTimestamp() ?? 0)->values();
        $erros = $linhas->where('alerta', true);
        $gasto = round(array_sum(array_column($execucoes, 'custo')), 2);

        return Exportacao::pdf($doc + [
            'prefixo' => 'AC',
            'unidade' => ['Registro', 'Registros'],
            'colunas' => ['hora' => 'Hora', 'valor' => 'Valor em R$'],
            'complemento' => Dinheiro::brl($gasto).' gastos em '.number_format(count($execucoes), 0, ',', '.')
                .(count($execucoes) === 1 ? ' consulta' : ' consultas'),
            'porTipo' => array_values(array_filter([
                ['icone' => 'lupa', 'rotulo' => 'Consultas', 'n' => count($execucoes)],
                ['icone' => 'casa', 'rotulo' => 'Bens Localizados', 'n' => $bens->count()],
                ['icone' => 'certificado', 'rotulo' => 'Certidões', 'n' => $certidoes->count()],
                ['icone' => 'balanca', 'rotulo' => 'Processos', 'n' => $processos->count()],
            ], fn (array $tipo) => $tipo['n'] > 0)),
            'atencao' => ['rotulo' => ['Consulta Não Respondida', 'Consultas Não Respondidas'], 'total' => $erros->count(),
                'linhas' => $erros->take(5)->map(fn (array $linha) => ['quando' => HoraBr::de($linha['instante'], 'd/m/Y H:i')] + $linha)->all()],
            'restante' => 'ficam no acervo, na plataforma',
            'nota' => 'Não é certidão e não prova titularidade: bem localizado por busca de titular é apontamento da origem, não ato registral. '
                .'Valor com * é o rateio de um pedido que cobriu mais de um alvo. Consulta com erro foi tentada e não respondida, e não é resultado negativo.',
            'procedencia' => ['Gerado por' => $this->nome($user), 'Conta' => $this->nome($user)],
        ], $linhas, $linhas->count());
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    private function janela(?string $de, ?string $ate): array
    {
        return [$this->data($de) ?? CarbonImmutable::now()->subDays(90)->startOfDay(), ($this->data($ate) ?? CarbonImmutable::now())->endOfDay()];
    }

    private function nome(User $user): string
    {
        return trim($user->name.' '.($user->sobrenome ?? ''));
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
}
