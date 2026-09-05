<?php

namespace App\Services\Consultas;

use App\Services\Consultas\Cartorio\ExpedienteCartorio;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Janela de ATENDIMENTO do portal oficial que uma fonte consulta — o horário em que a origem
 * responde de verdade.
 *
 * 🔴 Nasceu do comprovante da SEFAZ-SP arquivado em 2026-08-25 (lote 382), cujo rodapé diz
 * "Sistema disponível em dias úteis das 06:00 às 21:00 hrs". Fora dessa faixa a chamada sai,
 * o provedor cobra e volta sem certidão: é o mesmo dinheiro fora que o `ExpedienteCartorio`
 * já tinha eliminado do lado do RI Digital, só que aqui na PORTA de entrada em vez do backoff.
 *
 * Declarativo de propósito: a janela mora em `config('consultas.janelas_portal')`, keyed por
 * `{chave-da-fonte}.{UF}` (ou `*` para a fonte inteira). Fonte nova com portal de horário
 * comercial ganha o guard com uma linha de config e uma de `aplicavelPara()` — não com uma
 * regra nova escondida dentro da fonte, que é como esse tipo de erro volta.
 *
 * Sem janela declarada devolve `null`, e `null` NÃO bloqueia nada: o default é o comportamento
 * de hoje, e só quem foi medido entra na lista.
 *
 * O relógio é o `ExpedienteCartorio` — mesma matemática de dias úteis, feriados e fuso já
 * coberta por teste. Duplicá-la aqui só criaria uma segunda versão para divergir.
 */
class JanelaPortal
{
    private function __construct(
        private readonly string $origem,
        private readonly ExpedienteCartorio $relogio,
    ) {}

    /**
     * A janela declarada para (fonte, UF) — ou `null` quando não há nenhuma, que é o caso da
     * maioria das fontes.
     */
    public static function para(string $chaveFonte, ?string $uf = null): ?self
    {
        // Kill-switch operacional (env CONSULTAS_JANELAS_PORTAL). Portal que muda de horário sem
        // avisar não pode exigir deploy para voltar a vender — e os testes o desligam para não
        // depender da hora em que a suíte roda.
        if (! config('consultas.janelas_portal_ativas', true)) {
            return null;
        }

        $porFonte = (array) config('consultas.janelas_portal.'.$chaveFonte, []);

        if ($porFonte === []) {
            return null;
        }

        $janela = (array) ($porFonte[strtoupper(trim((string) $uf))] ?? $porFonte['*'] ?? []);

        // `inicio`/`fim` explícitos são obrigatórios: o `ExpedienteCartorio` tem default 9h–16h
        // (o do cartório paulista), e herdá-lo por descuido fecharia um portal 24h das 16h às 9h.
        if (($janela['inicio'] ?? null) === null || ($janela['fim'] ?? null) === null) {
            return null;
        }

        return new self(
            (string) ($janela['origem'] ?? 'A origem oficial'),
            ExpedienteCartorio::de($janela),
        );
    }

    public function aberta(?CarbonInterface $momento = null): bool
    {
        return $this->relogio->aberto($momento ?? CarbonImmutable::now());
    }

    /**
     * O texto que vai à tela quando o portal está fechado. Diz as três coisas que evitam o
     * pedido repetido: que horas a origem atende, que nada foi cobrado e quando dá para tentar
     * de novo — sem o "quando", o usuário refaz o pedido no minuto seguinte.
     */
    public function motivoFechada(?CarbonInterface $momento = null): string
    {
        $agora = $momento ?? CarbonImmutable::now();
        $abertura = CarbonImmutable::instance($this->relogio->proximaAbertura($agora))
            ->setTimezone($this->relogio->timezone());

        return $this->origem.' atende '.$this->relogio->rotulo().' (horário de Brasília) e está fora '
            .'do horário agora. Nada foi cobrado — refaça o pedido a partir de '
            .$abertura->format('d/m/Y H\hi').'.';
    }

    /** Rótulo humano da janela ("seg a sex, 6h às 21h"), para vitrine e catálogo. */
    public function rotulo(): string
    {
        return $this->relogio->rotulo();
    }
}
