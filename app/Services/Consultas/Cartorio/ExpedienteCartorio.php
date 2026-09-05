<?php

namespace App\Services\Consultas\Cartorio;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Relógio de EXPEDIENTE de uma origem que promete prazo em horas ÚTEIS.
 *
 * 🔴 Existe porque o prazo do RI Digital é em hora útil e o nosso relógio é corrido. Medido em
 * 2026-08-12 (lote 303): pedido protocolado 18h36, o backoff de relógio agendava conferências às
 * 22h36, 23h36, 00h36, 01h36, 03h36, 05h36 e 07h36 — sete chamadas PAGAS (R$ 0,20 cada) com o
 * cartório fechado, sete das vinte conferências da janela queimadas antes de existir qualquer
 * chance de resposta, e a 1ª conferência com o cartório ABERTO só às 13h36 do dia seguinte.
 *
 * Que o prazo corre só no expediente é da origem, não suposição nossa:
 *  - a tabela pública do portal (`ConsultaTaxas`) diz `4 HORA(S) ÚTIL(EIS)`;
 *  - o próprio portal: "O Registro de Imóveis tem até 24 horas, **dentro do expediente
 *    cartorário**, para comunicar ao solicitante";
 *  - Provimento 149/CNJ/2023, art. 327: prazo em horas úteis, pedido "no horário de expediente".
 *
 * O que NÃO está medido é se a emissão em si acontece fora do expediente (o portal é digital e
 * poderia gerar sozinho de madrugada). As fontes acima falam do PRAZO, não do momento da emissão —
 * por isso a janela é configurável e não constante.
 */
class ExpedienteCartorio
{
    /**
     * @param  array{timezone?: string, inicio?: string, fim?: string, dias?: array<int, int>, feriados?: array<int, string>}  $janela
     */
    public function __construct(private array $janela = []) {}

    public static function de(array $janela): self
    {
        return new self($janela);
    }

    public function aberto(CarbonInterface $momento): bool
    {
        $local = $this->local($momento);

        if (! in_array($local->dayOfWeekIso, $this->dias(), true) || $this->ehFeriado($local)) {
            return false;
        }

        $minutos = $local->hour * 60 + $local->minute;

        return $minutos >= $this->inicioMin() && $minutos < $this->fimMin();
    }

    /**
     * O próprio momento se o cartório estiver aberto; senão a abertura seguinte. Sempre em UTC:
     * o Eloquent grava o Carbon COMO ESTÁ (`fromDateTime` não converte fuso), então devolver um
     * horário de Brasília gravaria 13h no lugar de 16h e o sweep dispararia 3 h adiantado.
     */
    public function proximaAbertura(CarbonInterface $momento): CarbonImmutable
    {
        $local = $this->local($momento);

        if ($this->aberto($local)) {
            return $local->utc();
        }

        $abertura = $local->setTime(intdiv($this->inicioMin(), 60), $this->inicioMin() % 60);

        // Já passou da abertura de hoje (fechado = depois do expediente, ou dia não útil): candidato
        // é a abertura de amanhã.
        if ($local->greaterThanOrEqualTo($abertura)) {
            $abertura = $abertura->addDay();
        }

        // Teto de 30 dias: uma janela mal configurada (dias vazios, fim antes do início) faria laço
        // infinito dentro do sweep. Estourando, devolve o momento cru — conferir cedo demais custa
        // R$ 0,20; travar o worker custa a fila inteira.
        for ($i = 0; $i < 30; $i++) {
            if (in_array($abertura->dayOfWeekIso, $this->dias(), true) && ! $this->ehFeriado($abertura)) {
                return $abertura->utc();
            }

            $abertura = $abertura->addDay();
        }

        return $local->utc();
    }

    /**
     * Soma minutos ÚTEIS: o relógio só anda com o cartório aberto. É o que transforma
     * "30 minutos" em "30 minutos de expediente" e "4 horas" na promessa real de entrega.
     */
    public function somarMinutosUteis(CarbonInterface $inicio, int $minutos): CarbonImmutable
    {
        $atual = $this->local($this->proximaAbertura($inicio));
        $restante = max(0, $minutos);

        for ($i = 0; $i < 400 && $restante > 0; $i++) {
            $fecha = $atual->setTime(intdiv($this->fimMin(), 60), $this->fimMin() % 60);
            // Diferença por timestamp: `diffInMinutes` mudou de sinal e de tipo entre Carbon 2 e 3,
            // e um sinal invertido aqui viraria agendamento no passado (sweep em laço).
            $disponivel = intdiv($fecha->getTimestamp() - $atual->getTimestamp(), 60);

            if ($restante <= $disponivel) {
                return $atual->addMinutes($restante)->utc();
            }

            $restante -= $disponivel;
            $atual = $this->local($this->proximaAbertura($fecha->addMinute()));
        }

        return $atual->utc();
    }

    /**
     * Minutos de expediente em UM dia útil. É o câmbio entre as duas unidades em que a origem
     * publica prazo na mesma tabela: `4 HORA(S) ÚTIL(EIS)` e `5 DIA(S) ÚTIL(EIS)`. Sem ele, "5 dias
     * úteis" viraria 7.200 minutos de relógio e a previsão cairia num sábado.
     */
    public function minutosPorDiaUtil(): int
    {
        return max(1, $this->fimMin() - $this->inicioMin());
    }

    /**
     * O prazo em palavras de cliente. Dias quando fecha em dias inteiros de expediente, horas no
     * resto — "35 horas úteis" é a mesma espera que "5 dias úteis" e ninguém lê a primeira.
     */
    public function rotuloPrazo(int $minutos): string
    {
        $dia = $this->minutosPorDiaUtil();

        if ($minutos >= $dia && $minutos % $dia === 0) {
            $dias = intdiv($minutos, $dia);

            return $dias.($dias === 1 ? ' dia útil' : ' dias úteis');
        }

        // Comparação em MINUTOS: `60 / 60` devolve `int(1)` em PHP, e um `=== 1.0` aqui nunca casa.
        $texto = rtrim(rtrim(number_format($minutos / 60, 1, ',', ''), '0'), ',');

        return $texto.($minutos === 60 ? ' hora útil' : ' horas úteis');
    }

    /** Instante em que o expediente do dia termina — null se já está fechado. */
    public function fechamentoDe(CarbonInterface $momento): ?CarbonImmutable
    {
        if (! $this->aberto($momento)) {
            return null;
        }

        return $this->local($momento)
            ->setTime(intdiv($this->fimMin(), 60), $this->fimMin() % 60)
            ->utc();
    }

    /**
     * Quantos minutos de EXPEDIENTE existem entre dois instantes. É o número que o cliente entende
     * quando a origem promete "4 horas úteis": contar no relógio de parede devolve 17 h para a
     * mesma espera e parece defeito da tela.
     */
    public function minutosUteisEntre(CarbonInterface $de, CarbonInterface $ate): int
    {
        if ($ate->lessThanOrEqualTo($de)) {
            return 0;
        }

        $atual = $this->local($this->proximaAbertura($de));
        $fim = $this->local($ate);
        $total = 0;

        for ($i = 0; $i < 400 && $atual->lessThan($fim); $i++) {
            $fecha = $atual->setTime(intdiv($this->fimMin(), 60), $this->fimMin() % 60);
            $corte = $fecha->lessThan($fim) ? $fecha : $fim;

            $total += max(0, intdiv($corte->getTimestamp() - $atual->getTimestamp(), 60));
            $atual = $this->local($this->proximaAbertura($fecha->addMinute()));
        }

        return $total;
    }

    // ------------------------------------------------------------------ interno

    private function local(CarbonInterface $momento): CarbonImmutable
    {
        return CarbonImmutable::instance($momento)->setTimezone($this->timezone());
    }

    /**
     * Fuso da janela. PÚBLICO porque é o default da casa: quem precisa do fuso da origem pergunta
     * aqui em vez de repetir 'America/Sao_Paulo' — o literal já estava em quatro lugares, e mudar
     * um deixava os outros mentindo.
     */
    public function timezone(): string
    {
        return (string) ($this->janela['timezone'] ?? 'America/Sao_Paulo');
    }

    /** Rótulo humano da janela: "seg a sex, 9h às 16h". */
    public function rotulo(): string
    {
        $nomes = [1 => 'seg', 2 => 'ter', 3 => 'qua', 4 => 'qui', 5 => 'sex', 6 => 'sáb', 7 => 'dom'];
        $dias = $this->dias();

        $faixa = $dias === [1, 2, 3, 4, 5]
            ? 'seg a sex'
            : implode(', ', array_map(fn ($d) => $nomes[$d] ?? (string) $d, $dias));

        return $faixa.', '.$this->hora($this->inicioMin()).' às '.$this->hora($this->fimMin());
    }

    /**
     * "9h" para hora cheia, "9h30" quando tem minuto. Por `intdiv`, não por manipulação de string:
     * o `str_replace(':00','h')` + `ltrim('0')` de antes transformava '00:30' em ':30' e '00:00'
     * em 'h' no rótulo mostrado ao cliente.
     */
    private function hora(int $minutos): string
    {
        $h = intdiv($minutos, 60);
        $m = $minutos % 60;

        return $m === 0 ? $h.'h' : sprintf('%dh%02d', $h, $m);
    }

    /**
     * @var array<int, array<int, string>> feriados móveis já derivados, por ano
     *
     * 🔴 `ehFeriado()` roda até 30× dentro de `proximaAbertura()`, que roda a cada volta dos laços
     * de `somarMinutosUteis()`/`minutosUteisEntre()`. Sem memória, uma única chamada refazia o
     * algoritmo gregoriano milhares de vezes e instanciava outras tantas `CarbonImmutable` com
     * fuso — dentro de um sweep que roda a cada minuto.
     */
    private array $moveisPorAno = [];

    private ?int $inicioMin = null;

    private ?int $fimMin = null;

    /** @return array<int, int> ISO: 1 = segunda … 7 = domingo. */
    private function dias(): array
    {
        $dias = array_map('intval', (array) ($this->janela['dias'] ?? [1, 2, 3, 4, 5]));

        return $dias === [] ? [1, 2, 3, 4, 5] : $dias;
    }

    private function inicioMin(): int
    {
        return $this->inicioMin ??= $this->minutosDe($this->janela['inicio'] ?? '09:00', 9 * 60);
    }

    private function fimMin(): int
    {
        if ($this->fimMin !== null) {
            return $this->fimMin;
        }

        $fim = $this->minutosDe($this->janela['fim'] ?? '16:00', 16 * 60);

        return $this->fimMin = $fim > $this->inicioMin() ? $fim : $this->inicioMin() + 60;
    }

    private function minutosDe(string $hhmm, int $padrao): int
    {
        if (! preg_match('/^(\d{1,2}):(\d{2})$/', trim($hhmm), $m)) {
            return $padrao;
        }

        return min(24 * 60, (int) $m[1] * 60 + (int) $m[2]);
    }

    /**
     * Feriado NACIONAL (as serventias não funcionam neles) mais os extras da config. Feriado
     * estadual/municipal fica de fora de propósito: errar para menos custa R$ 0,20 de conferência
     * inútil, errar para mais atrasa a entrega de um documento que já está pronto.
     */
    private function ehFeriado(CarbonImmutable $local): bool
    {
        $data = $local->format('Y-m-d');

        if (in_array($data, array_map('strval', (array) ($this->janela['feriados'] ?? [])), true)) {
            return true;
        }

        if (in_array($local->format('m-d'), self::FIXOS, true)) {
            return true;
        }

        return in_array($data, $this->moveis((int) $local->year), true);
    }

    /** @var array<int, string> */
    private const FIXOS = ['01-01', '04-21', '05-01', '09-07', '10-12', '11-02', '11-15', '11-20', '12-25'];

    /**
     * Carnaval, Sexta-feira Santa e Corpus Christi — derivados da Páscoa (algoritmo gregoriano
     * anônimo; a extensão `calendar`/`easter_date` não está instalada no container).
     *
     * @return array<int, string>
     */
    private function moveis(int $ano): array
    {
        if (isset($this->moveisPorAno[$ano])) {
            return $this->moveisPorAno[$ano];
        }

        $a = $ano % 19;
        $b = intdiv($ano, 100);
        $c = $ano % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $mes = intdiv($h + $l - 7 * $m + 114, 31);
        $dia = (($h + $l - 7 * $m + 114) % 31) + 1;

        $pascoa = CarbonImmutable::create($ano, $mes, $dia, 0, 0, 0, $this->timezone());

        return $this->moveisPorAno[$ano] = [
            $pascoa->subDays(48)->format('Y-m-d'), // segunda de carnaval
            $pascoa->subDays(47)->format('Y-m-d'), // terça de carnaval
            $pascoa->subDays(2)->format('Y-m-d'),  // sexta-feira santa
            $pascoa->addDays(60)->format('Y-m-d'), // corpus christi
        ];
    }
}
