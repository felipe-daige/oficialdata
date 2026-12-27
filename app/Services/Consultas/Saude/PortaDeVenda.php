<?php

namespace App\Services\Consultas\Saude;

use App\Jobs\AvisarPortaAdminJob;
use App\Models\IntegracaoStatus;
use App\Services\Rpa\PainelSessoes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Teste de porta que falha duas vezes seguidas tira a fonte da venda; o primeiro `VIVO` a devolve.
 *
 * Decisão do Felipe em 20/10/2026. A 2ª falha precisa vir pelo menos 10 min depois da 1ª — é o
 * reteste do canário em falha, e é o que separa "piscou" de "quebrou" sem precisar de sonda nova.
 * Derruba e reabre pelo caminho do canário (`MOTIVO_CANARIO`): falha paga real não volta por aqui.
 * Uma mensagem de WhatsApp por rodada, só quando algo mudou. Docs:
 * docs/plataforma/camada-consultas/monitor-fontes-proprias.md.
 */
class PortaDeVenda
{
    public const CONFIRMAR_MINUTOS = 10;

    public const PREFIXO = 'saude:porta:falha:';

    /** Alvo que derrubou a fonte, por fonte — é quem pode devolvê-la. */
    public const PREFIXO_ALVO = 'saude:porta:alvo:';

    /** @var list<string> */
    private array $sairam = [];

    /** @var list<string> */
    private array $voltaram = [];

    public function __construct(private readonly FonteSaudeService $saude) {}

    /**
     * @param  list<string>  $fontes
     * @param  bool  $jaPassou  o alvo já teve um `VIVO` alguma vez. Porta que nunca passou é, até prova em
     *                          contrário, configuração NOSSA (alvo novo, campo errado): fica em confirmação
     *                          e não derruba nada — foi o caso do e-SAJ e do STJ em 20/10, com o form
     *                          identificado por `name` e o canário comparando `id`.
     * @param  array<string, list<string>>|null  $cobertura  alvo → fontes de TODOS os alvos da rodada. Com ela,
     *                                                       fonte derrubada por um alvo que deixou de cobri-la
     *                                                       volta com o VIVO de quem a cobre.
     */
    public function registrar(string $alvo, string $rotulo, array $fontes, string $estado, bool $jaPassou = true, ?array $cobertura = null): void
    {
        if ($estado === 'VIVO') {
            Cache::forget(self::PREFIXO.$alvo);
            foreach ($fontes as $fonte) {
                $derrubada = $this->derrubadaPeloCanario($fonte);
                // 🔴 Só reabre o que ESTE alvo derrubou. Dois alvos podem cobrir a mesma fonte (no
                // GeoSampa o lote compartilhado cobre os 9 slugs e passa a cada 6 h, enquanto o alvo
                // da camada falha a cada 10 min): o VIVO de um não desmente a falha do outro. Sem
                // o corte a fonte oscilou fora↔operacional 16×/dia de 29/10 a 11/11/2026, e cada
                // volta avisou o operador. Fonte derrubada por outro alvo fica como está.
                if ($derrubada && ! $this->derrubadaPorEsteAlvo($fonte, $alvo, $cobertura)) {
                    continue;
                }
                $this->saude->reabrirSeDerrubadaPeloCanario($fonte);
                if ($derrubada && ! $this->derrubadaPeloCanario($fonte)) {
                    $this->voltaram[] = "{$fonte} voltou à venda ({$rotulo})";
                }
            }

            return;
        }

        $primeira = Cache::get(self::PREFIXO.$alvo);
        if (! is_string($primeira) || strtotime($primeira) === false) {
            Cache::forever(self::PREFIXO.$alvo, now()->utc()->toIso8601String());

            return;
        }
        if (! $jaPassou || Carbon::parse($primeira)->diffInMinutes(now(), true) < self::CONFIRMAR_MINUTOS) {
            return;
        }

        foreach ($fontes as $fonte) {
            if (IntegracaoStatus::where('chave', $fonte)->value('status') === IntegracaoStatus::STATUS_FORA) {
                continue; // já fora: a falha seguinte não repete o aviso
            }
            $this->saude->marcarFormaQuebrada($fonte, "teste de porta {$rotulo}: {$estado} desde ".PainelSessoes::hora($primeira));
            Cache::forever(self::PREFIXO_ALVO.$fonte, $alvo);
            $this->sairam[] = "{$fonte} saiu da venda ({$rotulo}: {$estado})";
        }
    }

    /** ISO em UTC da 1ª falha ainda não desfeita por um `VIVO`. */
    public function emConfirmacao(string $alvo): ?string
    {
        $primeira = Cache::get(self::PREFIXO.$alvo);

        return is_string($primeira) && strtotime($primeira) !== false ? $primeira : null;
    }

    public function avisar(): void
    {
        if ($this->sairam === [] && $this->voltaram === []) {
            return;
        }

        $linhas = array_map(fn ($l) => '- '.$l, [...$this->sairam, ...$this->voltaram]);
        AvisarPortaAdminJob::dispatch("OficialData: teste de porta das fontes próprias.\n".implode("\n", $linhas)
            ."\nPainel: ".route('app.admin.fontes', ['ver' => 'atencao']));
        $this->sairam = $this->voltaram = [];
    }

    /**
     * Pelo id do alvo, não pelo rótulo: o caminho das sessões muda o rótulo conforme o sinal culpado
     * ("sessão MTE …" na queda, "sessão sessão" no VIVO) e o id `sessao:{fonte}` é o que se repete.
     * Queda anterior a esta marca (sem alvo gravado) reabre como antes.
     */
    /** @param  array<string, list<string>>|null  $cobertura */
    private function derrubadaPorEsteAlvo(string $fonte, string $alvo, ?array $cobertura = null): bool
    {
        $gravado = Cache::get(self::PREFIXO_ALVO.$fonte);

        // O alvo que derrubou não responde mais por esta fonte (o mapa mudou): ninguém mais a devolveria.
        // Só vale para alvo que está na cobertura: o de outra família (sessões) segue intocado.
        $orfa = is_string($gravado) && $cobertura !== null && array_key_exists($gravado, $cobertura)
            && ! in_array($fonte, (array) $cobertura[$gravado], true);

        return ! is_string($gravado) || $gravado === $alvo || $orfa;
    }

    private function derrubadaPeloCanario(string $fonte): bool
    {
        $linha = IntegracaoStatus::where('chave', $fonte)->first(['status', 'motivo_auto']);

        return $linha?->status === IntegracaoStatus::STATUS_FORA
            && str_starts_with((string) $linha->motivo_auto, FonteSaudeService::MOTIVO_CANARIO);
    }
}
