<?php

namespace App\Console\Commands;

use App\Models\ConsultaPendencia;
use App\Models\FonteSaudeEvento;
use App\Models\IntegracaoStatus;
use App\Models\User;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Saude\FonteSaudeService;
use App\Services\Consultas\Saude\PendenciaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * ENSAIO da saúde das fontes: exercita a cadeia inteira em produção, com falha SINTÉTICA e
 * ZERO chamada externa. Spec: docs/plataforma/camada-consultas/saude-fontes.md.
 *
 * Existe porque a validação honesta desta feature depende de uma origem oficial cair — e não dá
 * para encomendar isso. O smoke pago de 2026-08-05 pegou um `615` real, mas a origem voltou antes
 * do segundo alvo, então o caminho pendura → sonda → entrega nunca rodou de ponta a ponta.
 *
 * O ensaio injeta os MESMOS objetos que o provedor real produziria (`RespostaProvider` com
 * `billable=false`) no serviço de verdade, e confere o efeito em cada etapa. Não é mock: o
 * breaker, o banco, o cache, a fila e o e-mail são os de produção. O que é sintético é só o
 * "a origem não respondeu".
 *
 * Por padrão DESFAZ tudo ao final (`--manter` preserva para inspeção na tela).
 */
class EnsaioSaudeFonteCommand extends Command
{
    protected $signature = 'saude:ensaio
                            {fonte=cnd_federal : chave da fonte usada no ensaio}
                            {--manter : não desfaz o estado ao final (para conferir nas telas)}
                            {--com-pendencia : também cria uma pendência sintética e testa o ciclo do dinheiro}';

    protected $description = 'Ensaia o breaker de saúde com falha sintética, sem chamada externa nem custo';

    private array $passos = [];

    public function handle(FonteSaudeService $saude, FonteRegistry $registry, PendenciaService $pendencias): int
    {
        $chave = (string) $this->argument('fonte');
        $linha = IntegracaoStatus::where('chave', $chave)->first();

        if ($linha === null) {
            $this->error("Fonte '{$chave}' não tem linha em integracao_statuses — o breaker a ignoraria.");

            return self::FAILURE;
        }

        $estadoOriginal = $linha->only(['status', 'origem', 'motivo_auto', 'detectado_em', 'fixado_ate']);
        $this->info("Ensaio em {$linha->nome} ({$chave}) — nenhuma chamada externa, custo R$ 0,00");
        $this->newLine();

        // Estado limpo para o ensaio ser determinístico.
        $saude->zerarVotos($chave);
        $linha->forceFill(['status' => IntegracaoStatus::STATUS_OPERACIONAL, 'origem' => IntegracaoStatus::ORIGEM_AUTO])->save();
        Cache::forget(IntegracaoStatus::CACHE_KEY_ESTADOS);

        $this->cenarioFalhaFaturadaNaoVota($saude, $chave);
        $this->cenarioSpamNaoDerruba($saude, $chave);
        $this->cenarioAlvosDistintosAbrem($saude, $registry, $chave);
        $this->cenarioSucessoReabre($saude, $registry, $chave);

        if ($this->option('com-pendencia')) {
            $this->cenarioPendura($pendencias, $chave);
        }

        $this->newLine();
        $this->tabela();

        if (! $this->option('manter')) {
            $linha->forceFill($estadoOriginal)->save();
            $saude->zerarVotos($chave);
            FonteSaudeEvento::where('chave', $chave)->where('created_at', '>=', now()->subMinutes(5))->delete();
            Cache::forget(IntegracaoStatus::CACHE_KEY_ESTADOS);
            $this->comment('Estado restaurado (use --manter para inspecionar nas telas).');
        }

        return collect($this->passos)->every(fn ($p) => $p['ok']) ? self::SUCCESS : self::FAILURE;
    }

    /** Falha que o provedor FATUROU: alguém respondeu, o problema é do alvo — não pode votar. */
    private function cenarioFalhaFaturadaNaoVota(FonteSaudeService $saude, string $chave): void
    {
        foreach (['11111111000191', '22222222000191', '33333333000191'] as $doc) {
            $saude->registrar($chave, new RespostaProvider('erro_participante', 608, [], 'dados do alvo', billable: true), $doc);
        }

        $this->passo(
            'Falha FATURADA (608) não vota',
            $this->statusDe($chave) === IntegracaoStatus::STATUS_OPERACIONAL,
            'a origem respondeu recusando o dado — retestar queimaria dinheiro sem mudar de resposta',
        );
    }

    /** Mesmo alvo insistindo não pode derrubar a fonte para a base inteira. */
    private function cenarioSpamNaoDerruba(FonteSaudeService $saude, string $chave): void
    {
        $saude->zerarVotos($chave);

        for ($i = 0; $i < 20; $i++) {
            $saude->registrar($chave, $this->falhaDeOrigem(), '11111111000191');
        }

        $this->passo(
            '20 tentativas do MESMO alvo não abrem o breaker',
            $this->statusDe($chave) !== IntegracaoStatus::STATUS_FORA,
            'dedup por (fonte, alvo): spam vale 1 voto — chegou a "'.$this->statusDe($chave).'"',
        );
    }

    /** O que abre é a diversidade de alvos. */
    private function cenarioAlvosDistintosAbrem(FonteSaudeService $saude, FonteRegistry $registry, string $chave): void
    {
        $saude->zerarVotos($chave);

        foreach (['11111111000191', '22222222000191', '33333333000191'] as $doc) {
            $saude->registrar($chave, $this->falhaDeOrigem(), $doc);
        }

        $fora = $this->statusDe($chave) === IntegracaoStatus::STATUS_FORA;
        $this->passo('3 alvos DISTINTOS abrem o breaker', $fora, 'evidência de que a origem caiu para todos');
        $this->passo(
            'a fonte sai da VENDA',
            $registry->indisponivel($chave),
            'não entra no plano, não roda, não cobra',
        );
        $this->passo(
            'a trilha registra a transição com evidência',
            FonteSaudeEvento::transicoes()->where('chave', $chave)->exists(),
            'o operador consegue explicar o status',
        );
    }

    private function cenarioSucessoReabre(FonteSaudeService $saude, FonteRegistry $registry, string $chave): void
    {
        $saude->registrar($chave, new RespostaProvider('sucesso', 200, ['code' => 200], null, billable: true), '44444444000191');

        $this->passo(
            'o primeiro sucesso reabre a fonte',
            $this->statusDe($chave) === IntegracaoStatus::STATUS_OPERACIONAL && ! $registry->indisponivel($chave),
            'volta a vender sozinha, sem intervenção',
        );
    }

    /** Ciclo do dinheiro: retém, retesta, e devolve se não entregar. */
    private function cenarioPendura(PendenciaService $pendencias, string $chave): void
    {
        $user = User::where('is_admin', true)->first() ?? User::first();
        if ($user === null) {
            $this->passo('ciclo da pendura', false, 'nenhum usuário disponível para o ensaio');

            return;
        }

        $p = $pendencias->pendurar(
            userId: $user->id, loteId: 0, fonte: $chave,
            alvoTipo: 'participante', alvoId: 999999, alvoDocumento: '11111111000191',
            valorRetido: 1.23, codigo: 615, mensagem: 'ensaio',
        );

        $this->passo(
            'a falha de origem RETÉM o valor (não estorna na hora)',
            $p->status === ConsultaPendencia::STATUS_AGUARDANDO && (float) $p->valor_retido === 1.23,
            'o dinheiro espera a entrega em vez de ir e voltar',
        );

        $saldoAntes = app(\App\Services\SaldoService::class)->getBalance($user);
        $pendencias->estornar($p, 'Ensaio: falha conclusiva simulada.');
        $devolveu = app(\App\Services\SaldoService::class)->getBalance($user->fresh()) - $saldoAntes;

        $this->passo(
            'falha conclusiva devolve exatamente o retido',
            abs($devolveu - 1.23) < 0.001,
            'devolvido R$ '.number_format($devolveu, 2, ',', '.'),
        );

        $pendencias->estornar($p->fresh(), 'Ensaio: segunda tentativa de estorno.');
        $this->passo(
            'estorno duplo não paga em dobro',
            abs((app(\App\Services\SaldoService::class)->getBalance($user->fresh()) - $saldoAntes) - 1.23) < 0.001,
            'guarda de idempotência no estorno',
        );

        $p->forceDelete();
    }

    private function falhaDeOrigem(): RespostaProvider
    {
        // Exatamente o que o provedor real devolveu no incidente de 2026-08-05.
        return new RespostaProvider('retry', 615, [], 'O site ou aplicativo de origem parece estar indisponível.', billable: false);
    }

    private function statusDe(string $chave): string
    {
        Cache::forget(IntegracaoStatus::CACHE_KEY_ESTADOS);

        return (string) IntegracaoStatus::where('chave', $chave)->value('status');
    }

    private function passo(string $titulo, bool $ok, string $porque): void
    {
        $this->passos[] = ['titulo' => $titulo, 'ok' => $ok, 'porque' => $porque];
        $this->line(($ok ? '<info>  ✔</info> ' : '<error>  ✘</error> ').$titulo.' <fg=gray>— '.$porque.'</>');
    }

    private function tabela(): void
    {
        $falhas = collect($this->passos)->where('ok', false);

        if ($falhas->isEmpty()) {
            $this->info('Ensaio COMPLETO: '.count($this->passos).' verificações, todas passaram.');

            return;
        }

        $this->error("Ensaio FALHOU em {$falhas->count()} de ".count($this->passos).' verificações:');
        foreach ($falhas as $f) {
            $this->error("  - {$f['titulo']}");
        }
    }
}
